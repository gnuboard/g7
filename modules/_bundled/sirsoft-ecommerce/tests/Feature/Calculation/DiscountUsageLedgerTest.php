<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Calculation;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CalculationItem;
use Modules\Sirsoft\Ecommerce\Exceptions\TimeSaleLimitExceededException;
use Modules\Sirsoft\Ecommerce\Models\DiscountUsage;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Services\DiscountUsageService;
use Modules\Sirsoft\Ecommerce\Services\OrderCalculationService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 판매가 할인 사용 원장 — 한정 수량·1인 한도 재확인, 취소 때 풀기, 소진 뒤 세일 종료.
 */
class DiscountUsageLedgerTest extends ModuleTestCase
{
    protected ProductOption $option;

    protected TimeSale $sale;

    /**
     * 테스트마다 1인 한도 2·한정 수량 3·소진 시 종료 설정의 타임세일과 대상 상품 옵션을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $product = ProductFactory::new()->create(['selling_price' => 10000, 'list_price' => 10000, 'tax_status' => 'taxable']);
        $this->option = ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true]);
        $this->sale = TimeSale::create([
            'name' => ['ko' => '한정 세일'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'is_visible' => true,
            'quota_mode' => 'limited', 'sold_out_action' => 'end_sale', 'per_user_limit' => 2, 'allow_guest' => true, 'exclusive' => true,
        ]);
        TimeSaleProduct::create(['time_sale_id' => $this->sale->id, 'product_id' => $product->id, 'sale_price' => 8000, 'quota' => 3]);
    }

    /**
     * 계산.
     *
     * @param  int  $quantity  수량
     * @param  int|null  $userId  회원
     * @return \Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult 결과
     */
    protected function calc(int $quantity, ?int $userId)
    {
        return app(OrderCalculationService::class)->calculate(new CalculationInput(
            items: [new CalculationItem(productId: $this->option->product_id, productOptionId: $this->option->id, quantity: $quantity)],
            userId: $userId,
        ));
    }

    /**
     * 주문 기록 시 1인 한도와 한정 수량이 다시 확인되어 초과하면 막히고, 주문 취소로 원장이 풀리면 다시 살 수 있는지 확인한다.
     *
     * @scenario case=per_user_limit_and_quota_are_rechecked_and_released
     *
     * @effects per_user_limit_and_quota_are_rechecked_and_released
     *
     * @return void 반환값 없음
     */
    public function test_per_user_limit_and_quota_are_rechecked_and_released(): void
    {
        $ledger = app(DiscountUsageService::class);
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $first = $this->calc(2, $alice->id);
        $this->assertSame(4000, $first->summary->saleDiscount);
        $ledger->recordForOrder(9001, $first, [], $alice->id, null);
        $this->assertSame(2, DiscountUsage::where('order_id', 9001)->count(), '한정 수량 + 1인 한도 행');

        // 같은 회원이 또 사면 1인 한도(2) 초과
        try {
            $ledger->recordForOrder(9002, $this->calc(1, $alice->id), [], $alice->id, null);
            $this->fail('1인 한도 초과가 막히지 않았다');
        } catch (TimeSaleLimitExceededException $e) {
            $this->assertSame('per_user', $e->getLimitType());
        }

        // 다른 회원 2개는 한정 수량(남은 1) 초과
        try {
            $ledger->recordForOrder(9003, $this->calc(2, $bob->id), [], $bob->id, null);
            $this->fail('한정 수량 초과가 막히지 않았다');
        } catch (TimeSaleLimitExceededException $e) {
            $this->assertSame('quota', $e->getLimitType());
            $this->assertSame(1, $e->getLimit());
        }

        // 첫 주문 취소 → 원장 풀림 → 다시 살 수 있다
        $ledger->release(9001);
        $this->assertSame(0, DiscountUsage::where('order_id', 9001)->where('status', 'active')->count());
        $ledger->recordForOrder(9004, $this->calc(2, $bob->id), [], $bob->id, null);
        $this->assertSame(2, DiscountUsage::where('order_id', 9004)->where('status', 'active')->count());
    }

    /**
     * 비회원 사용 원장 키가 소문자 이메일의 sha256 해시로 남고, 한정 수량이 소진되면 세일이 끝나 정가로 계산되는지 확인한다.
     *
     * @scenario case=sold_out_sale_ends_for_product_and_guest_key_is_hashed_email
     *
     * @effects sold_out_sale_ends_for_product_and_guest_key_is_hashed_email
     *
     * @return void 반환값 없음
     */
    public function test_sold_out_sale_ends_for_product_and_guest_key_is_hashed_email(): void
    {
        $ledger = app(DiscountUsageService::class);
        $ledger->recordForOrder(9101, $this->calc(2, null), [], null, 'Guest@Example.com');
        $this->assertSame(hash('sha256', 'guest@example.com'), DiscountUsage::where('order_id', 9101)->where('kind', 'timesale_per_user')->value('guest_key'));

        $ledger->recordForOrder(9102, $this->calc(1, User::factory()->create()->id), [], null, 'other@example.com');

        // 한정 수량 3 소진 → 세일 종료(end_sale): 이제 정가
        $this->assertSame(0, $this->calc(1, null)->summary->saleDiscount);
    }

    /**
     * 같은 회원의 두 주문이 원장 기록 전에 함께 계산돼 둘 다 월 한도 안이라고 판정돼도, 주문 생성 트랜잭션의 잠금 재확인이
     * 두 번째 주문을 금액 변동(422 amount_changed)으로 막는지 확인한다(S13, A-04).
     *
     * @scenario case=member_month_cap_is_rechecked_with_lock
     *
     * @effects member_month_cap_is_rechecked_with_lock
     *
     * @return void 반환값 없음
     */
    public function test_member_month_cap_is_rechecked_with_lock(): void
    {
        \Modules\Sirsoft\Ecommerce\Models\MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => (int) \Modules\Sirsoft\Ecommerce\Models\MemberGrade::max('rank') + 1, 'is_signup_default' => ! \Modules\Sirsoft\Ecommerce\Models\MemberGrade::query()->where('is_signup_default', true)->exists()]);
        $gold = \Modules\Sirsoft\Ecommerce\Models\MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => (int) \Modules\Sirsoft\Ecommerce\Models\MemberGrade::max('rank') + 1]);
        $user = User::factory()->create();
        \Modules\Sirsoft\Ecommerce\Models\UserGrade::create(['user_id' => $user->id, 'grade_id' => $gold->id, 'assigned_at' => now()]);
        $product = ProductFactory::new()->create(['selling_price' => 10000, 'list_price' => 10000, 'tax_status' => 'taxable']);
        $option = ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true]);
        \Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule::create(['grade_id' => $gold->id, 'name' => ['ko' => '골드 10%'], 'discount_type' => 'rate', 'discount_value' => 10,
            'conditions' => ['max_discount_per_member_month' => 1500]]);
        $calc = fn () => app(OrderCalculationService::class)->calculate(new CalculationInput(
            items: [new CalculationItem(productId: $product->id, productOptionId: $option->id, quantity: 1)],
            userId: $user->id,
        ));

        // 두 주문서가 원장 기록 전에 함께 계산 — 둘 다 1,000 할인
        $first = $calc();
        $second = $calc();
        $this->assertSame(1000, $first->summary->saleDiscount);
        $this->assertSame(1000, $second->summary->saleDiscount);

        $ledger = app(DiscountUsageService::class);
        $ledger->recordForOrder(9201, $first, [], $user->id, null);
        $this->expectException(\Modules\Sirsoft\Ecommerce\Exceptions\OrderAmountChangedException::class);
        $ledger->recordForOrder(9202, $second, [], $user->id, null);
    }
}
