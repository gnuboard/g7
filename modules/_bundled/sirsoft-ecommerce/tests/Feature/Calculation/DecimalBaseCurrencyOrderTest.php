<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Calculation;

use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderOptionFactory;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\ClaimReasonFaultTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\ClaimTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Http\Resources\OrderOptionResource;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\ProductAdditionalOption;
use Modules\Sirsoft\Ecommerce\Models\ProductAdditionalOptionValue;
use Modules\Sirsoft\Ecommerce\Services\AutoCouponResolver;
use Modules\Sirsoft\Ecommerce\Services\ClaimShippingFeeService;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\OrderCalculationService;
use Modules\Sirsoft\Ecommerce\Services\OrderExchangeService;
use Modules\Sirsoft\Ecommerce\Services\ProductService;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountConditionEvaluator;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 소수 기준 통화 주문 — 달러 기준 상점의 계산·주문 저장·결제 금액 검증·부분취소 재계산이 센트까지 맞고,
 * 1 미만 금액이 0원 주문으로 처리되지 않으며, 1.5.0 이전 주문은 정수 계산을 유지하는지 잰다.
 */
class DecimalBaseCurrencyOrderTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;

    /**
     * 등급·적립금 정책을 준비하고 기준 통화를 달러로 바꾼다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
        $this->useDollarBaseCurrency();
    }

    /**
     * 상품가·정액 할인·쿠폰·배송비·부가세가 센트까지 계산되는지 확인한다.
     *
     * @scenario case=dollar_base_calculates_to_cents
     *
     * @effects dollar_base_calculates_to_cents
     *
     * @return void 반환값 없음
     */
    public function test_calculates_to_cents(): void
    {
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED);
        $policy->countrySettings()->update(['base_fee' => 3.5, 'currency_code' => 'USD']);
        [$product, $option] = $this->scenarioProduct(19.99, 'taxable', 0, $policy);
        $this->applySaleKind('exhibition_base', [$product]);
        ExhibitionDiscount::query()->latest('id')->firstOrFail()->update(['rates' => [['grade_id' => null, 'discount_type' => 'fixed', 'amount' => 1.55]]]);
        $member = $this->scenarioMember();
        $coupon = $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, 'rate', 10);

        $summary = $this->scenarioCalc($this->scenarioInput([[$option, 3]], $member->id, ['order' => $coupon->id]))->summary;

        $this->assertSame(59.97, $summary->subtotal);
        $this->assertSame(4.65, $summary->exhibitionDiscount, '1.55 × 3');
        $this->assertSame(5.53, $summary->orderCouponDiscount, '55.32 의 10% = 5.532');
        $this->assertSame(3.5, $summary->totalShipping);
        $this->assertSame(53.29, $summary->finalAmount, '59.97 − 4.65 − 5.53 + 3.50');
    }

    /**
     * 주문이 센트 금액으로 저장·결제되고, 부분취소 뒤 남은 금액과 환불액의 합이 결제액과 같은지 확인한다.
     *
     * @scenario case=dollar_base_order_and_partial_cancel_balance
     *
     * @effects dollar_base_order_and_partial_cancel_balance
     *
     * @return void 반환값 없음
     */
    public function test_order_and_partial_cancel_balance_to_the_cent(): void
    {
        [$first, $firstOption] = $this->scenarioProduct(19.99);
        [$second, $secondOption] = $this->scenarioProduct(7.35);
        $this->applySaleKind('grade_rate', [$first, $second]);
        $member = $this->scenarioMember();
        $coupon = $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, 'rate', 7);

        $order = $this->placeScenarioOrder($this->scenarioInput([[$firstOption, 3], [$secondOption, 2]], $member->id, ['order' => $coupon->id]));
        $paid = (float) $order->total_paid_amount;

        $this->assertSame(74.67, (float) $order->subtotal_amount);
        $this->assertNotSame(floor($paid), $paid, '결제액에 센트가 남는다');
        $this->assertSame((float) $order->total_amount, $paid);
        $this->assertSame(
            round((float) $order->total_order_coupon_discount_amount, 2),
            round((float) $order->options->sum(fn ($o) => (float) $o->order_coupon_discount_amount), 2),
            '주문 쿠폰을 줄에 나눈 합이 센트까지 같다',
        );

        $line = $order->options->firstWhere('product_option_id', $firstOption->id);
        $preview = $this->cancelScenarioLines($order, [['order_option_id' => $line->id, 'cancel_quantity' => 1]]);
        $after = $order->fresh();

        $this->assertGreaterThan(0, $preview->refundAmount);
        $this->assertSame(round($paid, 2), round((float) $after->total_amount + (float) $preview->refundAmount, 2), '남은 금액 + 환불액 = 결제액');
    }

    /**
     * 0.50달러 주문이 0원 주문(결제 완료)으로 처리되지 않는지 확인한다.
     *
     * @scenario case=dollar_base_sub_unit_order_is_not_free
     *
     * @effects dollar_base_sub_unit_order_is_not_free
     *
     * @return void 반환값 없음
     */
    public function test_sub_unit_amount_is_not_a_free_order(): void
    {
        [, $option] = $this->scenarioProduct(0.5);
        $order = $this->placeScenarioOrder($this->scenarioInput([[$option, 1]], $this->scenarioMember()->id), 'dbank', false);

        $this->assertSame(0.5, (float) $order->total_amount);
        $this->assertSame(0.5, (float) $order->total_due_amount);
        $this->assertNotSame(OrderStatusEnum::PAYMENT_COMPLETE, $order->order_status);
        $this->assertNull($order->paid_at);
    }

    /**
     * 계산 판이 없는 1.5.0 이전 주문은 달러 주문이어도 정수 자릿수를 유지하는지 확인한다.
     *
     * @scenario case=dollar_base_legacy_order_keeps_integer_math
     *
     * @effects dollar_base_legacy_order_keeps_integer_math
     *
     * @return void 반환값 없음
     */
    public function test_legacy_order_keeps_integer_math(): void
    {
        $snapshot = ['base_currency' => 'USD', 'exchange_rates' => ['USD' => ['rate' => 1, 'decimal_places' => 2]]];

        $this->assertSame(0, BaseMoney::forOrder(new Order(['currency_snapshot' => $snapshot, 'order_meta' => []]))->scale);
        $this->assertSame(2, BaseMoney::forOrder(new Order(['currency_snapshot' => $snapshot, 'order_meta' => ['calculation_version' => 2]]))->scale);
    }

    /**
     * 세 줄 합이 최소 금액과 같으면(16.99+17.39+15.62 = 50) 주문 쿠폰·쿠폰 공통 조건·자동 적용 추정이 모두 채운 것으로 본다.
     *
     * @scenario case=dollar_base_min_amount_boundary
     *
     * @effects dollar_base_min_amount_boundary
     *
     * @return void 반환값 없음
     */
    public function test_min_amount_boundary_ignores_float_residue(): void
    {
        $lines = array_map(fn ($price) => [$this->scenarioProduct($price)[1], 1], [16.99, 17.39, 15.62]);
        $this->assertLessThan(50, 16.99 + 17.39 + 15.62, '그냥 더하면 이진 잔차로 50 보다 작다');
        $member = $this->scenarioMember();

        foreach ([['min_order_amount' => 50], ['conditions' => ['min_amount' => 50]]] as $overrides) {
            $coupon = $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, 'fixed', 5, $overrides);
            $summary = $this->scenarioCalc($this->scenarioInput($lines, $member->id, ['order' => $coupon->id]))->summary;
            $this->assertSame(5.0, (float) $summary->orderCouponDiscount, json_encode($overrides));
        }

        // 상품 쿠폰의 최소 주문금액 — 주문 단위로 건 쿠폰과 자동 적용 쿠폰 (전체 소계 기준)
        $rate = ['min_order_amount' => 50];
        $coupon = $this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'rate', 10, $rate);
        $this->assertGreaterThan(0, $this->scenarioCalc($this->scenarioInput($lines, $member->id, ['order' => $coupon->id]))->summary->productCouponDiscount, '주문 단위 상품 쿠폰');
        $this->scenarioCoupon(null, CouponTargetType::PRODUCT_AMOUNT, 'rate', 10, $rate + ['issue_method' => CouponIssueMethod::AUTO_APPLY]);
        $this->assertGreaterThan(0, $this->scenarioCalc($this->scenarioInput($lines, $member->id))->summary->productCouponDiscount, '자동 적용 상품 쿠폰');

        $coupon = new Coupon(['discount_type' => 'fixed', 'discount_value' => 5, 'min_order_amount' => 50, 'target_type' => CouponTargetType::ORDER_AMOUNT]);
        $this->assertSame(5.0, app(AutoCouponResolver::class)->estimate($coupon, 16.99 + 17.39 + 15.62));
        $this->assertTrue((new \ReflectionMethod(DiscountConditionEvaluator::class, 'matchesAmount'))->invoke(app(DiscountConditionEvaluator::class), ['min_amount' => 50], 16.99 + 17.39 + 15.62, 3));
    }

    /**
     * 금액 단위당 배송비가 나눗셈의 이진 잔차로 한 단위 더 붙지 않는다 — 29.85 ÷ 9.95 = 3.
     *
     * @scenario case=dollar_base_per_amount_units
     *
     * @effects dollar_base_per_amount_units
     *
     * @return void 반환값 없음
     */
    public function test_per_amount_shipping_units_ignore_float_residue(): void
    {
        $this->assertSame(4.0, ceil(29.85 / 9.95), '그냥 나누면 한 단위가 더 붙는다');
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::PER_AMOUNT);
        $policy->countrySettings()->update(['base_fee' => 1.5, 'currency_code' => 'USD', 'ranges' => json_encode(['unit_value' => 9.95])]);
        [, $option] = $this->scenarioProduct(9.95, 'taxable', 0, $policy->load('countrySettings'));

        $summary = $this->scenarioCalc($this->scenarioInput([[$option, 3]], $this->scenarioMember()->id))->summary;
        $this->assertSame(4.5, (float) $summary->totalShipping);

        $units = (new \ReflectionMethod(OrderCalculationService::class, 'resolveChargeUnits'));
        $calculator = app(OrderCalculationService::class)->usingMoney(BaseMoney::forBaseCurrency());
        $this->assertSame(3, $units->invoke($calculator, $policy->countrySettings->first(), ['total_amount' => 29.85, 'total_quantity' => 3]), '도서산간 배수');
    }

    /**
     * 반품 배송비의 무료 기준은 낱개 금액을 더한 잔차에 흔들리지 않는다 — 16.99 + 17.39 + 15.62 = 50.
     *
     * @scenario case=dollar_base_claim_free_threshold
     *
     * @effects dollar_base_claim_free_threshold
     *
     * @return void 반환값 없음
     */
    public function test_claim_shipping_free_threshold_ignores_float_residue(): void
    {
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::CONDITIONAL_FREE, 3, 50);
        $policy->countrySettings()->update(['currency_code' => 'USD', 'claim_fee_mode' => 'original_policy']);
        $policy->load('countrySettings');
        $lines = array_map(fn ($price) => [$this->scenarioProduct($price, 'taxable', 0, $policy)[1], 1], [16.99, 17.39, 15.62]);
        $order = $this->placeScenarioOrder($this->scenarioInput($lines, $this->scenarioMember()->id));

        $fee = app(ClaimShippingFeeService::class)->calculate(
            $order,
            ClaimTypeEnum::RETURN,
            $order->options->map(fn ($o) => ['order_option_id' => $o->id, 'cancel_quantity' => 1])->all(),
            ClaimReasonFaultTypeEnum::CUSTOMER,
        );

        $this->assertEquals(0, $fee->fee);
    }

    /**
     * 정수 통화 상점에서 도서산간 추가배송비의 소수는 묶음마다 먼저 버려진다(5.5 → 5, 두 상품 10).
     *
     * @scenario case=integer_base_extra_fee_is_floored
     *
     * @effects integer_base_extra_fee_is_floored
     *
     * @return void 반환값 없음
     */
    public function test_integer_currency_floors_extra_shipping_fee(): void
    {
        app(EcommerceSettingsService::class)->setSetting('language_currency.default_currency', 'KRW');
        $this->setScenarioCurrencies(0.75);
        $lines = [];
        foreach ([1, 2] as $i) {
            $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED, 3000, null, 1);
            $policy->countrySettings()->update(['extra_fee_settings' => json_encode([['zipcode' => '63000-63644', 'fee' => 5.5]])]);
            $lines[] = [$this->scenarioProduct(10000, 'taxable', 0, $policy->load('countrySettings'))[1], 1];
        }

        $summary = $this->scenarioCalc($this->scenarioInput($lines, $this->scenarioMember()->id, zipcode: '63100'))->summary;

        $this->assertEquals(6010, $summary->totalShipping, '3000 × 2 + 5 × 2');
    }

    /**
     * 추가옵션 선택지 추가금이 기준 통화 자릿수(센트)까지 저장·계산된다 — 정수 칸이라 1.25 가 1 로 잘리던 것을 고쳤다(N1, PO 최종 결정 7).
     *
     * @scenario case=dollar_base_additional_option_price_keeps_cents
     *
     * @effects dollar_base_additional_option_price_keeps_cents
     *
     * @return void 반환값 없음
     */
    public function test_additional_option_price_keeps_cents(): void
    {
        [, $option] = $this->scenarioProduct(19.99, 'taxable', 0);
        $group = ProductAdditionalOption::create(['product_id' => $option->product_id, 'name' => ['ko' => '포장', 'en' => 'Wrap'], 'is_required' => false, 'sort_order' => 0]);
        $value = ProductAdditionalOptionValue::create(['additional_option_id' => $group->id, 'name' => ['ko' => '선물 포장', 'en' => 'Gift wrap'], 'price_adjustment' => 1.25, 'sort_order' => 0]);

        $this->assertSame(1.25, (float) $value->fresh()->price_adjustment, '저장 칸이 센트를 담는다');
        $this->assertSame(1.25, $value->fresh()->getPriceAdjustment());

        $input = $this->scenarioInput([[$option, 2]], $this->scenarioMember()->id);
        $input->items[0]->additionalOptionSelections = [['additional_option_id' => $group->id, 'value_id' => $value->id]];
        $result = $this->scenarioCalc($input);

        $this->assertSame(1.25, (float) $result->items[0]->additionalOptionsTotal, '1단위 추가금');
        $this->assertSame(42.48, (float) $result->summary->subtotal, '(19.99 + 1.25) × 2');

        // 관리자 저장 경로(상품 수정 — 선택지 새로 만들기·고치기)도 센트를 자르지 않는다
        $product = $option->product;
        $service = app(ProductService::class);
        $service->update($product, ['additional_options' => [[
            'name' => ['ko' => '각인', 'en' => 'Engraving'],
            'values' => [['name' => ['ko' => '각인', 'en' => 'Add'], 'price_adjustment' => 2.75]],
        ]]]);
        $saved = ProductAdditionalOptionValue::query()->whereHas('additionalOption', fn ($q) => $q->where('product_id', $product->id))->latest('id')->firstOrFail();
        $this->assertSame(2.75, $saved->getPriceAdjustment(), '새로 만든 선택지');
        $service->update($product->fresh(), ['additional_options' => [[
            'id' => $saved->additional_option_id,
            'name' => ['ko' => '각인', 'en' => 'Engraving'],
            'values' => [['id' => $saved->id, 'name' => ['ko' => '각인', 'en' => 'Add'], 'price_adjustment' => 3.05]],
        ]]]);
        $this->assertSame(3.05, $saved->fresh()->getPriceAdjustment(), '고친 선택지');
    }

    /**
     * 주문에 동결된 추가옵션 추가금이 주문 화면(OrderOptionResource)과 교환 신청 스냅샷에서도 센트를 지킨다(18차 R18-C3·C4).
     * 정수로 잘라 $1.25 가 +$1.00, $0.50 이 0(줄 숨김)으로 보이거나 교환 새 옵션 합계가 2 로 굳던 것을 막는다.
     *
     * @scenario case=dollar_base_frozen_additional_option_cents
     *
     * @effects dollar_base_frozen_additional_option_cents
     *
     * @return void 반환값 없음
     */
    public function test_frozen_additional_option_cents_survive_order_display_and_exchange_snapshot(): void
    {
        $order = OrderFactory::new()->create();
        OrderOptionFactory::new()->forOrder($order)->create([
            'additional_options_snapshot' => [
                ['additional_option_id' => 1, 'value_id' => 10, 'name' => ['ko' => '선물 포장'], 'price_adjustment' => 1.25],
                ['additional_option_id' => 2, 'value_id' => 20, 'name' => ['ko' => '리본'], 'price_adjustment' => 0.5],
            ],
        ]);
        $rows = (new OrderOptionResource($order->fresh(['options'])->options->first()))->toArray(Request::create('/'))['additional_options'];
        $this->assertSame([1.25, 0.5], array_map(fn ($r) => (float) $r['price_adjustment'], $rows), '주문 화면 줄 추가금');
        $this->assertGreaterThan(0, $rows[1]['price_adjustment'], '50센트 줄이 0 으로 숨지 않는다');

        $service = app(OrderExchangeService::class);
        $build = (fn (array $plan) => $this->buildNewOptionSnapshot($plan))->bindTo($service, $service);
        $snapshot = $build([
            'is_option_change' => false,
            'custom_options' => null,
            'new_additional_options_snapshot' => [['additional_option_id' => 1, 'value_id' => 10, 'name' => ['ko' => '선물 포장'], 'price_adjustment' => 2.5]],
            'new_additional_options_total' => 2.5,
        ]);
        $this->assertSame(2.5, (float) $snapshot['additional_options_total'], '교환 새 옵션 추가옵션 합계');
    }
}
