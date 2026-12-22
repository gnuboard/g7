<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Calculation;

use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CalculationItem;
use Modules\Sirsoft\Ecommerce\DTO\ShippingAddress;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Services\PriceQuoteService;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 목록·상세 표시가 = 기본 옵션 1개만 사는 주문의 상품 금액.
 *
 * 기대값은 손으로 적은 금액과 주문 계산기 결과 두 가지로 대조한다 — 견적과 계산기가 같은 방향으로 함께 틀리는 것을 막는다.
 */
class StandalonePriceQuoteTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;

    private const DESKTOP_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';

    /**
     * 등급·통화·적립 설정과 데스크톱 접속 환경을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
        request()->headers->set('User-Agent', self::DESKTOP_AGENT);
    }

    /**
     * 단독 구매 조건 경우.
     *
     * @return array<string, array{0: array<string, mixed>, 1: int}> 조건, 20,000원 상품의 기대 표시가
     */
    public static function conditionCases(): array
    {
        return [
            'min_amount_met' => [['min_amount' => 10000], 18000],
            'min_amount_equal' => [['min_amount' => 20000], 18000],
            'min_amount_not_met' => [['min_amount' => 20001], 20000],
            'min_quantity_one' => [['min_quantity' => 1], 18000],
            'min_quantity_two' => [['min_quantity' => 2], 20000],
            'device_hit' => [['devices' => ['desktop']], 18000],
            'device_miss' => [['devices' => ['mobile']], 20000],
            'country_hit' => [['shipping_countries' => ['KR']], 18000],
            'country_miss' => [['shipping_countries' => ['US']], 20000],
            'payment_method_never_in_price' => [['payment_methods' => ['dbank']], 20000],
            'all_met' => [['min_amount' => 10000, 'devices' => ['desktop'], 'shipping_countries' => ['KR']], 18000],
            'one_of_all_missed' => [['min_amount' => 10000, 'devices' => ['mobile'], 'shipping_countries' => ['KR']], 20000],
        ];
    }

    /**
     * 1개만 사도 충족되는 조건은 표시가에 들어가고, 충족되지 않는 조건과 결제수단 조건은 들어가지 않는다.
     *
     * @scenario case=standalone_quote_conditions
     *
     * @effects standalone_quote_matches_single_order
     *
     * @param  array<string, mixed>  $conditions  등급 할인 조건
     * @param  int  $expected  기대 표시가
     * @return void 반환값 없음
     */
    #[DataProvider('conditionCases')]
    public function test_conditions_met_by_single_purchase_are_in_the_price(array $conditions, int $expected): void
    {
        $member = $this->scenarioMember();
        $this->goldRule($conditions);
        [$product, $option] = $this->scenarioProduct(20000);

        $this->assertSame($expected, $this->quoteOf([$product], (int) $member->id)[$product->id]);
        $this->assertSame($expected, $this->singleOrderAmount($option, (int) $member->id), '단독 구매 주문 금액');
    }

    /**
     * 최소 금액은 상품마다 따로 본다 — 목록에 함께 나온 다른 상품의 금액을 더하지 않는다.
     *
     * @scenario case=standalone_quote_min_amount_per_product
     *
     * @effects standalone_quote_matches_single_order
     *
     * @return void 반환값 없음
     */
    public function test_min_amount_is_judged_per_product_in_a_list(): void
    {
        $member = $this->scenarioMember();
        $this->goldRule(['min_amount' => 10000]);
        [$low, $lowOption] = $this->scenarioProduct(6000);
        [$other] = $this->scenarioProduct(7000);
        [$high, $highOption] = $this->scenarioProduct(20000);

        $quote = $this->quoteOf([$low, $other, $high], (int) $member->id);

        $this->assertSame([6000, 7000, 18000], [$quote[$low->id], $quote[$other->id], $quote[$high->id]]);
        $this->assertSame(6000, $this->singleOrderAmount($lowOption, (int) $member->id));
        $this->assertSame(18000, $this->singleOrderAmount($highOption, (int) $member->id));
    }

    /**
     * 표시가는 기본 옵션의 추가금을 포함한다 — 최소 금액 판정도 기본 옵션 금액으로 한다.
     *
     * @scenario case=standalone_quote_default_option
     *
     * @effects standalone_quote_matches_single_order
     *
     * @return void 반환값 없음
     */
    public function test_default_option_adjustment_is_in_the_price(): void
    {
        $member = $this->scenarioMember();
        $this->goldRule(['min_amount' => 21000]);
        [$product, $option] = $this->scenarioProduct(20000, adjustment: 2000);
        $this->scenarioExtraOption($product, 9000);

        $this->assertSame(19800, $this->quoteOf([$product], (int) $member->id)[$product->id]);
        $this->assertSame(19800, $this->singleOrderAmount($option, (int) $member->id));
        $this->assertSame(22000, (int) $product->price_quote['base_price'], '할인 전 금액도 기본 옵션 기준');
    }

    /**
     * 골드 10% 등급 할인을 만든다.
     *
     * @param  array<string, mixed>  $conditions  조건
     * @return GradeDiscountRule 규칙
     */
    private function goldRule(array $conditions): GradeDiscountRule
    {
        return GradeDiscountRule::create([
            'grade_id' => $this->goldGrade->id, 'name' => ['ko' => '골드 10%', 'en' => 'Gold 10%'],
            'discount_type' => 'rate', 'discount_value' => 10, 'conditions' => $conditions,
        ]);
    }

    /**
     * 표시가를 읽는다.
     *
     * @param  array<int, Product>  $products  상품
     * @param  int|null  $viewerId  보는 회원
     * @return array<int, int> 상품 ID → 표시가
     */
    private function quoteOf(array $products, ?int $viewerId): array
    {
        app(PriceQuoteService::class)->attach(collect($products), $viewerId);

        return collect($products)->mapWithKeys(fn (Product $p) => [$p->id => (int) $p->price_quote['sale_price']])->all();
    }

    /**
     * 그 옵션 1개만 사는 주문의 상품 금액(판매가 할인 뒤).
     *
     * @param  ProductOption  $option  옵션
     * @param  int|null  $userId  회원
     * @return int 금액
     */
    private function singleOrderAmount(ProductOption $option, ?int $userId): int
    {
        $summary = $this->scenarioCalc(new CalculationInput(
            items: [new CalculationItem(productId: $option->product_id, productOptionId: $option->id, quantity: 1)],
            shippingAddress: new ShippingAddress(countryCode: 'KR', zipcode: '06236'),
            userId: $userId,
            device: DiscountContext::requestDevice(),
        ))->summary;

        return (int) ($summary->subtotal - $summary->saleDiscount);
    }
}
