<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Calculation;

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CalculationItem;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\TempOrder;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Services\OrderCalculationService;
use Modules\Sirsoft\Ecommerce\Tests\Feature\Checkout\PlacesCheckoutOrders;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 결제수단에 따라 달라지는 판매가 할인의 재계산.
 */
class PaymentMethodRecalcTest extends ModuleTestCase
{
    use PlacesCheckoutOrders;

    /**
     * 주문서 항목 정의 메모를 비운다 (롤백된 행이 다음 시험에 남지 않게).
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->forgetCheckoutMemo();
        parent::tearDown();
    }

    /**
     * 40,000원 상품 하나가 담긴 주문서를 회원 몫으로 연다. 계산 결과 칸은 PUT 이 다시 채운다.
     *
     * @param  User  $member  회원
     * @return ProductOption 담은 옵션
     */
    private function openMemberCheckout(User $member): ProductOption
    {
        $this->prepareCheckout();
        $product = ProductFactory::new()->onSale()->create(['tax_status' => 'taxable', 'selling_price' => 40000, 'list_price' => 40000, 'shipping_policy_id' => null]);
        $option = ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true, 'is_active' => true]);
        $line = ['product_id' => $product->id, 'product_option_id' => $option->id, 'quantity' => 1];
        TempOrder::create([
            'user_id' => $member->id,
            'cart_key' => $this->cartKey,
            'items' => [$line],
            'calculation_result' => [
                'items' => [$line + ['unit_price' => 40000, 'subtotal' => 40000, 'final_amount' => 40000]],
                'summary' => ['subtotal' => 40000, 'total_discount' => 0, 'total_shipping' => 0, 'payment_amount' => 40000, 'final_amount' => 40000],
            ],
            'expires_at' => now()->addMinutes(30),
        ]);

        return $option;
    }

    /**
     * 무통장 5% 등급 할인을 받는 골드 회원.
     *
     * @param  array<string, mixed>  $conditions  할인 규칙 조건 (빈 배열이면 결제수단 조건 없음)
     * @return User 회원
     */
    private function goldMemberWithRule(array $conditions = ['payment_methods' => ['dbank']]): User
    {
        MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => (int) MemberGrade::max('rank') + 1, 'is_signup_default' => ! MemberGrade::query()->where('is_signup_default', true)->exists()]);
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        GradeDiscountRule::create(['grade_id' => $gold->id, 'name' => ['ko' => '골드 5%'], 'discount_type' => 'rate', 'discount_value' => 5,
            'conditions' => $conditions]);
        $member = $this->createUser();
        UserGrade::create(['user_id' => $member->id, 'grade_id' => $gold->id, 'assigned_at' => now()]);

        return $member;
    }

    /**
     * 주문서 다시 계산(PUT) 요청.
     *
     * @param  User  $member  회원
     * @param  string  $method  결제수단
     * @return TestResponse 응답
     */
    private function putPaymentMethod(User $member, string $method): TestResponse
    {
        return $this->actingAs($member, 'sanctum')->putJson(self::CHECKOUT_URL, ['payment_method' => $method], ['X-Cart-Key' => $this->cartKey]);
    }

    /**
     * 결제수단 조건 할인이 있으면 결제수단을 바꾸는 PUT 마다 금액이 바뀐다 — 카드 40,000 → 무통장 38,000 → 카드 40,000.
     * 무통장일 때만 응답 `payment_method_discount` 가 그 할인 합계(2,000)를 싣는다 (V8 안내 줄).
     *
     * @scenario case=payment_method_put_changes_amount
     *
     * @effects payment_method_put_changes_amount
     *
     * @return void 반환값 없음
     */
    public function test_each_put_with_payment_method_changes_amount(): void
    {
        $member = $this->goldMemberWithRule();
        $this->openMemberCheckout($member);
        $amount = fn (string $method) => (int) $this->putPaymentMethod($member, $method)->assertOk()->json('data.calculation.summary.payment_amount');

        $this->assertSame(40000, $amount('card'));
        $this->assertSame(38000, $amount('dbank'), '무통장으로 바꾸면 5% 빠진다');
        $this->assertSame(40000, $amount('card'), '카드로 돌아가면 할인이 빠진다');
        $dbank = $this->putPaymentMethod($member, 'dbank');
        $this->assertTrue($dbank->json('data.calculation.metadata.payment_method_affects_price'));
        // 결제수단 카드 아래 「무통장입금 결제 시 2,000원 추가 할인」 값 (V8) — 카드면 없다
        $dbank->assertJsonPath('data.payment_method_discount.payment_method', 'dbank')->assertJsonPath('data.payment_method_discount.amount', 2000);
        $this->assertNull($this->putPaymentMethod($member, 'card')->json('data.payment_method_discount'));
    }

    /**
     * 결제수단 조건(무통장)이 걸린 **자동 적용 쿠폰**만 있는 상점에서도 무통장을 고르면 결제수단 카드 아래 안내 금액
     * (`payment_method_discount`, V8)에 그 쿠폰 할인(3,000)이 실린다 — `payment_method_affects_price` 와 같은 모집단(판매가 규칙 + 자동 쿠폰).
     * 결제수단 조건이 없는 자동 쿠폰(1,000)은 수단과 무관하게 붙으므로 안내 금액에 넣지 않는다. 카드면 안내가 없다.
     *
     * @scenario case=payment_method_auto_coupon_discount_notice
     *
     * @effects payment_method_auto_coupon_discount_notice
     *
     * @return void 반환값 없음
     */
    public function test_payment_method_discount_includes_payment_conditioned_auto_coupon(): void
    {
        $this->openMemberCheckout($member = $this->createUser());
        $autoCoupon = fn (int $discount, string $target, array $conditions) => \Modules\Sirsoft\Ecommerce\Models\Coupon::create([
            'name' => ['ko' => '자동 '.$discount, 'en' => 'Auto '.$discount],
            'target_type' => $target,
            'discount_type' => \Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType::FIXED,
            'discount_value' => $discount,
            'min_order_amount' => 0,
            'issue_method' => \Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod::AUTO_APPLY,
            'issue_status' => \Modules\Sirsoft\Ecommerce\Enums\CouponIssueStatus::ISSUING,
            'issue_from' => now()->subDay(),
            'issue_to' => now()->addDay(),
            'total_quantity' => null,
            'per_user_limit' => 0,
            'target_scope' => \Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope::ALL,
            'is_combinable' => true,
            'conditions' => $conditions,
        ]);
        $autoCoupon(3000, 'order_amount', ['payment_methods' => ['dbank']]);
        $autoCoupon(1000, 'product_amount', []);

        $dbank = $this->putPaymentMethod($member, 'dbank')->assertOk();
        $this->assertSame(36000, (int) $dbank->json('data.calculation.summary.payment_amount'), '두 자동 쿠폰이 모두 붙는다');
        $this->assertTrue($dbank->json('data.calculation.metadata.payment_method_affects_price'));
        $dbank->assertJsonPath('data.payment_method_discount.payment_method', 'dbank')->assertJsonPath('data.payment_method_discount.amount', 3000);

        $card = $this->putPaymentMethod($member, 'card')->assertOk();
        $this->assertSame(39000, (int) $card->json('data.calculation.summary.payment_amount'), '카드면 결제수단 조건 쿠폰이 빠진다');
        $this->assertNull($card->json('data.payment_method_discount'));
    }

    /**
     * 주문서가 계산한 결제수단(카드, 40,000)과 다른 수단(무통장, 38,000)으로 주문을 만들면 422 `amount_changed` 로 막고 주문을 만들지 않는다.
     *
     * @scenario case=payment_method_mismatch_on_order_create
     *
     * @effects payment_method_mismatch_on_order_create
     *
     * @return void 반환값 없음
     */
    public function test_order_create_with_different_payment_method_is_rejected_422_amount_changed(): void
    {
        $member = $this->goldMemberWithRule();
        $this->openMemberCheckout($member);
        $this->putPaymentMethod($member, 'card')->assertOk()->assertJsonPath('data.calculation.summary.payment_amount', 40000);
        $before = Order::query()->count();

        $response = $this->placeOrder($member, ['payment_method' => 'dbank', 'expected_total_amount' => 40000]);

        $response->assertStatus(422)->assertJsonPath('errors.code', 'amount_changed');
        $this->assertSame(40000, (int) $response->json('errors.stored_amount'));
        $this->assertSame(38000, (int) $response->json('errors.recalculated_amount'));
        $this->assertSame($before, Order::query()->count(), '주문이 만들어지지 않는다');
    }

    /**
     * 결제수단 조건이 붙은 할인 규칙이 없는 사이트는 `payment_method_affects_price=false` 다 — 화면이 결제수단을 고를 때마다 다시 계산하지 않아도 된다.
     *
     * @scenario case=payment_method_flag_false_without_condition
     *
     * @effects payment_method_flag_false_without_condition
     *
     * @return void 반환값 없음
     */
    public function test_site_without_payment_method_condition_flags_false(): void
    {
        $member = $this->goldMemberWithRule([]);
        $this->openMemberCheckout($member);

        $card = $this->putPaymentMethod($member, 'card')->assertOk();
        $bank = $this->putPaymentMethod($member, 'dbank')->assertOk();

        $this->assertSame(38000, (int) $bank->json('data.calculation.summary.payment_amount'), '조건 없는 등급 할인은 수단과 무관하게 붙는다');
        $this->assertSame((int) $card->json('data.calculation.summary.payment_amount'), (int) $bank->json('data.calculation.summary.payment_amount'));
        $this->assertSame(false, $card->json('data.calculation.metadata.payment_method_affects_price'));
        $this->assertSame(false, $bank->json('data.calculation.metadata.payment_method_affects_price'));
    }

    /**
     * 결제수단 조건이 붙은 등급 할인이 해당 결제수단(무통장)을 골랐을 때만 적용되고, 결제수단이 가격에 영향을 준다는 표식이 남는지 확인한다.
     *
     * @scenario case=payment_method_condition
     *
     * @effects sale_discount_follows_payment_method
     *
     * @return void 반환값 없음
     */
    public function test_rule_limited_to_payment_method_applies_only_for_that_method(): void
    {
        MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => (int) MemberGrade::max('rank') + 1, 'is_signup_default' => ! MemberGrade::query()->where('is_signup_default', true)->exists()]);
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        $product = ProductFactory::new()->create(['tax_status' => 'taxable', 'selling_price' => 40000, 'list_price' => 40000]);
        $option = ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true]);
        GradeDiscountRule::create(['grade_id' => $gold->id, 'name' => ['ko' => '무통장 5%'], 'discount_type' => 'rate', 'discount_value' => 5,
            'conditions' => ['payment_methods' => ['dbank']]]);
        $member = User::factory()->create();
        UserGrade::create(['user_id' => $member->id, 'grade_id' => $gold->id, 'assigned_at' => now()]);
        $calc = fn (?string $method) => app(OrderCalculationService::class)->calculate(new CalculationInput(
            items: [new CalculationItem(productId: $option->product_id, productOptionId: $option->id, quantity: 1)],
            userId: $member->id,
            paymentMethod: $method,
        ));

        $before = $calc(null);
        $card = $calc('card');
        $bank = $calc('dbank');

        $this->assertSame(0, $before->items[0]->gradeDiscountAmount, '결제수단을 고르기 전에는 빠진다');
        $this->assertSame(0, $card->items[0]->gradeDiscountAmount);
        $this->assertSame(2000, $bank->items[0]->gradeDiscountAmount);
        $this->assertSame(38000, $bank->summary->paymentAmount);
        $this->assertTrue((bool) ($bank->metadata['payment_method_affects_price'] ?? false), '결제수단이 가격에 영향을 준다고 알린다');
    }

    /**
     * 기기 조건(모바일)이 붙은 등급 할인이 주문서(임시주문 생성·조회·갱신) 계산에서도 요청 UA 로 판정돼,
     * 주문 생성(같은 UA)과 금액이 어긋나지 않는지 확인한다(4-D-2, C-04).
     *
     * @scenario case=device_condition_checkout
     *
     * @effects sale_discount_follows_payment_method
     *
     * @return void 반환값 없음
     */
    public function test_device_condition_is_judged_in_checkout_like_order_creation(): void
    {
        MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => (int) MemberGrade::max('rank') + 1, 'is_signup_default' => ! MemberGrade::query()->where('is_signup_default', true)->exists()]);
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        $product = ProductFactory::new()->create(['tax_status' => 'taxable', 'selling_price' => 40000, 'list_price' => 40000]);
        $option = ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true]);
        GradeDiscountRule::create(['grade_id' => $gold->id, 'name' => ['ko' => '모바일 5%'], 'discount_type' => 'rate', 'discount_value' => 5,
            'conditions' => ['devices' => ['mobile']]]);
        $member = User::factory()->create();
        UserGrade::create(['user_id' => $member->id, 'grade_id' => $gold->id, 'assigned_at' => now()]);
        $cart = \Modules\Sirsoft\Ecommerce\Database\Factories\CartFactory::new()->forUser($member)
            ->create(['product_id' => $product->id, 'product_option_id' => $option->id, 'quantity' => 1]);
        request()->headers->set('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1');
        $this->assertSame('mobile', \Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext::requestDevice());

        $service = app(\Modules\Sirsoft\Ecommerce\Services\TempOrderService::class);
        $service->createTempOrder(new \Illuminate\Database\Eloquent\Collection([$cart]), $member->id, null);
        $created = $service->getCalculationResult($member->id, null);
        $shown = $service->getTempOrderWithCalculation($member->id, null)['calculation'];
        $service->updateTempOrder($member->id, null, [], 0);
        $updated = $service->getCalculationResult($member->id, null);

        $this->assertSame(2000, $created->summary->gradeDiscount, '임시주문 생성');
        $this->assertSame(2000, $shown->summary->gradeDiscount, '주문서 조회');
        $this->assertSame(2000, $updated->summary->gradeDiscount, '주문서 갱신');
    }
}
