<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Calculation;

use App\Helpers\TimezoneHelper;
use App\Models\User;
use Carbon\CarbonImmutable;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CalculationItem;
use Modules\Sirsoft\Ecommerce\DTO\ItemCalculation;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\DTO\ShippingAddress;
use Modules\Sirsoft\Ecommerce\DTO\Summary;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueRecordStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\DiscountUsage;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\ShippingPolicy;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\OrderCalculationService;
use Modules\Sirsoft\Ecommerce\Services\OrderProcessingService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 계산기 v2 판매가 할인 단계(1-b)·남은 금액 안분(S9)·과세 확정(7-b) 테스트.
 */
class SaleDiscountLayerTest extends ModuleTestCase
{
    protected OrderCalculationService $calculator;

    protected MemberGrade $basic;

    protected MemberGrade $gold;

    /**
     * 테스트마다 계산기와 일반(가입 기본)·골드 등급을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = app(OrderCalculationService::class);
        $this->basic = MemberGrade::create(['name' => ['ko' => '일반', 'en' => 'Basic'], 'rank' => 1, 'is_signup_default' => true]);
        $this->gold = MemberGrade::create(['name' => ['ko' => '골드', 'en' => 'Gold'], 'rank' => 2]);
    }

    /**
     * 과세 상품과 옵션 하나를 만든다.
     *
     * @param  int  $price  판매가
     * @param  string  $taxStatus  과세 종류
     * @return array{0: Product, 1: ProductOption} [상품, 기본 옵션]
     */
    protected function product(int $price, string $taxStatus = 'taxable'): array
    {
        $product = ProductFactory::new()->create(['tax_status' => $taxStatus, 'selling_price' => $price, 'list_price' => $price]);
        $option = ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true]);

        return [$product, $option];
    }

    /**
     * 골드 등급 회원을 만든다.
     *
     * @return User 회원
     */
    protected function goldMember(): User
    {
        $user = User::factory()->create();
        UserGrade::create(['user_id' => $user->id, 'grade_id' => $this->gold->id, 'assigned_at' => now()]);

        return $user;
    }

    /**
     * 계산을 돌린다.
     *
     * @param  array<int, array{0: ProductOption, 1: int}>  $lines  [옵션, 수량]
     * @param  int|null  $userId  회원
     * @param  int  $usePoints  사용 적립금
     * @return OrderCalculationResult 결과
     */
    protected function calc(array $lines, ?int $userId = null, int $usePoints = 0)
    {
        return $this->calculator->calculate(new CalculationInput(
            items: array_map(fn ($l) => new CalculationItem(productId: $l[0]->product_id, productOptionId: $l[0]->id, quantity: $l[1]), $lines),
            usePoints: $usePoints,
            userId: $userId,
        ));
    }

    /**
     * 골드 등급 정률 할인이 결제액을 낮추고, 줄마다 등급 할인 내역·계산 버전 2·등급 스냅샷이 기록되는지 확인한다.
     *
     * @scenario case=grade_rate_discount_lowers_payment_and_is_recorded_per_line
     *
     * @effects grade_rate_discount_lowers_payment_and_is_recorded_per_line
     *
     * @return void 반환값 없음
     */
    public function test_grade_rate_discount_lowers_payment_and_is_recorded_per_line(): void
    {
        [, $option] = $this->product(50000);
        GradeDiscountRule::create(['grade_id' => $this->gold->id, 'name' => ['ko' => '골드 10%'], 'discount_type' => 'rate', 'discount_value' => 10]);

        $result = $this->calc([[$option, 1]], $this->goldMember()->id);

        $this->assertSame(5000, $result->items[0]->gradeDiscountAmount);
        $this->assertSame(5000, $result->items[0]->saleDiscountAmount);
        $this->assertSame(5000, $result->summary->saleDiscount);
        $this->assertSame(45000, $result->summary->paymentAmount);
        $this->assertSame(45000, $result->items[0]->finalAmount);
        $this->assertSame('grade', $result->items[0]->saleDiscounts[0]['kind']);
        $this->assertSame(2, $result->metadata['calculation_version']);
        $this->assertSame($this->gold->id, $result->metadata['user_grade_snapshot']['id']);
    }

    /**
     * 비회원 주문에는 등급 할인이 붙지 않아 정가로 결제되는지 확인한다.
     *
     * @scenario case=guest_gets_no_grade_discount
     *
     * @effects guest_gets_no_grade_discount
     *
     * @return void 반환값 없음
     */
    public function test_guest_gets_no_grade_discount(): void
    {
        [, $option] = $this->product(50000);
        GradeDiscountRule::create(['grade_id' => $this->gold->id, 'name' => ['ko' => '골드 10%'], 'discount_type' => 'rate', 'discount_value' => 10]);

        $result = $this->calc([[$option, 1]]);

        $this->assertSame(0, $result->summary->saleDiscount);
        $this->assertSame(50000, $result->summary->paymentAmount);
    }

    /**
     * 타임세일가와 등급 추가율이 먼저 빠지고, 남은 금액에 등급 할인 규칙이 겹쳐 적용되는지 확인한다.
     *
     * @scenario case=timesale_price_with_grade_extra_rate_stacks_with_grade_rule
     *
     * @effects timesale_price_with_grade_extra_rate_stacks_with_grade_rule
     *
     * @return void 반환값 없음
     */
    public function test_timesale_price_with_grade_extra_rate_stacks_with_grade_rule(): void
    {
        [$product, $option] = $this->product(50000);
        $sale = TimeSale::create([
            'name' => ['ko' => '타임세일'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'is_visible' => true,
            'grade_rates' => [['grade_id' => $this->gold->id, 'rate' => 5]], 'exclusive' => true,
        ]);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id, 'sale_price' => 40000]);
        GradeDiscountRule::create(['grade_id' => $this->gold->id, 'name' => ['ko' => '골드 10%'], 'discount_type' => 'rate', 'discount_value' => 10]);

        $result = $this->calc([[$option, 1]], $this->goldMember()->id);

        // 세일가 10,000 + 세일가 뒤 5%(2,000) = 12,000 → 남은 38,000 에 등급 10% = 3,800
        $this->assertSame(12000, $result->items[0]->timesaleDiscountAmount);
        $this->assertSame(3800, $result->items[0]->gradeDiscountAmount);
        $this->assertSame(34200, $result->summary->paymentAmount);
    }

    /**
     * 중복 정책이 best_one 이면 타임세일과 등급 할인 중 가장 큰 할인 하나만 적용되는지 확인한다.
     *
     * @scenario case=best_one_policy_picks_the_largest_single_discount
     *
     * @effects best_one_policy_picks_the_largest_single_discount
     *
     * @return void 반환값 없음
     */
    public function test_best_one_policy_picks_the_largest_single_discount(): void
    {
        app(EcommerceSettingsService::class)->setSetting('promotion.sale_discount_stack_policy', 'best_one');
        [$product, $option] = $this->product(50000);
        $sale = TimeSale::create(['name' => ['ko' => '타임세일'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'is_visible' => true]);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id, 'sale_price' => 45000]);
        GradeDiscountRule::create(['grade_id' => $this->gold->id, 'name' => ['ko' => '골드 20%'], 'discount_type' => 'rate', 'discount_value' => 20]);

        $result = $this->calc([[$option, 1]], $this->goldMember()->id);

        $this->assertSame(0, $result->items[0]->timesaleDiscountAmount);
        $this->assertSame(10000, $result->items[0]->gradeDiscountAmount);
    }

    /**
     * 적립금이 판매가 할인 뒤 남은 금액 비율로 줄마다 나뉘고, 모든 차감 뒤에 과세·면세 금액이 확정되어 합이 최종 결제액과 같은지 확인한다.
     *
     * @scenario case=points_are_apportioned_by_remaining_amount_and_tax_is_finalized_after_all_deductions
     *
     * @effects points_are_apportioned_by_remaining_amount_and_tax_is_finalized_after_all_deductions
     *
     * @return void 반환값 없음
     */
    public function test_points_are_apportioned_by_remaining_amount_and_tax_is_finalized_after_all_deductions(): void
    {
        [$productA, $optionA] = $this->product(30000);
        [, $optionB] = $this->product(30000, 'tax_free');
        GradeDiscountRule::create([
            'grade_id' => $this->gold->id, 'name' => ['ko' => 'A 만 10%'], 'discount_type' => 'rate', 'discount_value' => 10,
            'conditions' => ['targets' => ['product_ids' => [$productA->id]]],
        ]);

        $result = $this->calc([[$optionA, 1], [$optionB, 1]], $this->goldMember()->id, 5700);

        // 남은 금액 A 27,000 · B 30,000 → 적립금 5,700 을 27:30 으로 (2,700 · 3,000)
        $byOption = collect($result->items)->keyBy('productOptionId');
        $this->assertSame(2700, $byOption[$optionA->id]->pointsUsedShare);
        $this->assertSame(3000, $byOption[$optionB->id]->pointsUsedShare);
        // 7-b: 과세 = 27,000 − 2,700, 면세 = 30,000 − 3,000
        $this->assertSame(24300, $byOption[$optionA->id]->taxableAmount);
        $this->assertSame(27000, $byOption[$optionB->id]->taxFreeAmount);
        // 불변식: 과세 + 면세 = 최종 결제액 (배송비 0)
        $this->assertSame($result->summary->finalAmount, $result->summary->taxableAmount + $result->summary->taxFreeAmount);
    }

    /**
     * 쿠폰 사용 불가 타임세일이 걸린 줄에 쿠폰 차단 표식이 붙고 세일 할인은 그대로 적용되는지 확인한다.
     *
     * @scenario case=coupon_blocked_timesale_line_rejects_product_coupon_target_flag
     *
     * @effects coupon_blocked_timesale_line_rejects_product_coupon_target_flag
     *
     * @return void 반환값 없음
     */
    public function test_coupon_blocked_timesale_line_rejects_product_coupon_target_flag(): void
    {
        [$product, $option] = $this->product(50000);
        $sale = TimeSale::create(['name' => ['ko' => '쿠폰불가 세일'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'is_visible' => true, 'coupon_blocked' => true]);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id, 'discount_rate' => 10]);

        $result = $this->calc([[$option, 2]]);

        $this->assertTrue($result->items[0]->couponBlocked);
        $this->assertSame(10000, $result->items[0]->timesaleDiscountAmount);
    }

    /**
     * 계산 버전이 없는 스냅샷 재계산(기존 주문)은 판매가 할인 단계를 건너뛰고 버전 1로 계산되는지 확인한다.
     *
     * @scenario case=snapshot_recalc_without_version_skips_sale_discount_step
     *
     * @effects snapshot_recalc_without_version_skips_sale_discount_step
     *
     * @return void 반환값 없음
     */
    public function test_snapshot_recalc_without_version_skips_sale_discount_step(): void
    {
        [$product, $option] = $this->product(50000);
        GradeDiscountRule::create(['grade_id' => $this->gold->id, 'name' => ['ko' => '골드 10%'], 'discount_type' => 'rate', 'discount_value' => 10]);
        $user = $this->goldMember();

        $result = $this->calculator->calculate(new CalculationInput(
            items: [new CalculationItem(
                productId: $product->id, productOptionId: $option->id, quantity: 1,
                productSnapshot: $product->toSnapshotArray(), optionSnapshot: $option->toSnapshotArray(),
            )],
            metadata: ['snapshot_mode' => true],
            userId: $user->id,
        ));

        $this->assertSame(0, $result->summary->saleDiscount);
        $this->assertSame(1, $result->metadata['calculation_version']);
    }

    /**
     * 버전 2 스냅샷 재계산은 규칙이 지워진 뒤에도 동결된 규칙을 다시 적용해 판매가 할인을 계산하는지 확인한다.
     *
     * @scenario case=snapshot_recalc_v2_reapplies_frozen_rule_even_after_rule_is_deleted
     *
     * @effects snapshot_recalc_v2_reapplies_frozen_rule_even_after_rule_is_deleted
     *
     * @return void 반환값 없음
     */
    public function test_snapshot_recalc_v2_reapplies_frozen_rule_even_after_rule_is_deleted(): void
    {
        [$product, $option] = $this->product(50000);
        $rule = GradeDiscountRule::create(['grade_id' => $this->gold->id, 'name' => ['ko' => '골드 10%'], 'discount_type' => 'rate', 'discount_value' => 10]);
        $user = $this->goldMember();
        $live = $this->calc([[$option, 2]], $user->id);
        $rule->delete();

        $result = $this->calculator->calculate(new CalculationInput(
            items: [new CalculationItem(
                productId: $product->id, productOptionId: $option->id, quantity: 1,
                productSnapshot: $product->toSnapshotArray(), optionSnapshot: $option->toSnapshotArray(),
            )],
            metadata: ['snapshot_mode' => true, 'calculation_version' => 2],
            userId: $user->id,
            saleDiscountContext: [
                'snapshot' => [
                    'rules' => collect($live->metadata['sale_discount_rules'])->keyBy(fn ($r) => $r['kind'].':'.$r['rule_id'])->all(),
                    'stack_policy' => 'stack',
                    'lines' => [$option->id => $live->items[0]->saleDiscounts],
                ],
                'grade_snapshot' => $live->metadata['user_grade_snapshot'],
            ],
        ));

        $this->assertSame(10000, $live->summary->saleDiscount);
        $this->assertSame(5000, $result->summary->saleDiscount);
        $this->assertSame(2, $result->metadata['calculation_version']);
    }

    /**
     * 회원 월 한도로 줄어든 판매가 할인이 부분취소(스냅샷 재계산)에서 원래 율 전액으로 되살아나지 않고,
     * 주문 당시 월 한도 잔여(member_month_cap)로 다시 잘리는지 확인한다(S12·S13, C-02).
     *
     * @scenario case=member_month_cap_is_frozen_for_snapshot_recalc
     *
     * @effects member_month_cap_is_frozen_for_snapshot_recalc
     *
     * @return void 반환값 없음
     */
    public function test_member_month_cap_is_frozen_for_snapshot_recalc(): void
    {
        [$productA, $optionA] = $this->product(50000);
        [, $optionB] = $this->product(50000);
        $rule = GradeDiscountRule::create([
            'grade_id' => $this->gold->id, 'name' => ['ko' => '골드 10%'], 'discount_type' => 'rate', 'discount_value' => 10,
            'conditions' => ['max_discount_per_member_month' => 7000],
        ]);
        $user = $this->goldMember();
        // 이번 달에 이미 5,000 을 썼다 → 잔여 2,000
        DiscountUsage::create([
            'kind' => 'member_month_cap', 'rule_type' => 'grade', 'rule_id' => $rule->id, 'user_id' => $user->id,
            'period_key' => CarbonImmutable::now(TimezoneHelper::getSiteTimezone())->format('Y-m'),
            'order_id' => 0, 'quantity' => 1, 'amount' => 5000, 'status' => 'active',
        ]);

        $live = $this->calc([[$optionA, 1], [$optionB, 1]], $user->id);
        $this->assertSame(2000, $live->summary->saleDiscount, '주문 당시 월 잔여 2,000 으로 잘린다');
        $frozen = collect($live->metadata['sale_discount_rules'])->firstWhere('rule_id', $rule->id);
        $this->assertSame(2000, $frozen['member_month_cap']);

        // B 를 취소하고 A 만 남은 스냅샷 재계산 — 월 잔여를 다시 읽지 않고(원장을 비워도) 동결 값 2,000 으로 자른다
        DiscountUsage::query()->delete();
        $lineA = collect($live->items)->firstWhere('productOptionId', $optionA->id);
        $result = $this->calculator->calculate(new CalculationInput(
            items: [new CalculationItem(
                productId: $productA->id, productOptionId: $optionA->id, quantity: 1,
                productSnapshot: $productA->toSnapshotArray(), optionSnapshot: $optionA->toSnapshotArray(),
            )],
            metadata: ['snapshot_mode' => true, 'calculation_version' => 2],
            userId: $user->id,
            saleDiscountContext: [
                'snapshot' => [
                    'rules' => collect($live->metadata['sale_discount_rules'])->keyBy(fn ($r) => $r['kind'].':'.$r['rule_id'])->all(),
                    'stack_policy' => 'stack',
                    'lines' => [$optionA->id => $lineA->saleDiscounts],
                ],
                'grade_snapshot' => $live->metadata['user_grade_snapshot'],
            ],
        ));

        $this->assertSame(2000, $result->summary->saleDiscount, '원래 율 전액(5,000)으로 되살아나지 않는다');
    }

    /**
     * 등급 무료배송 혜택(3-b)이 요약의 총 할인(totalDiscount)에 들고, 결제액은 한 번만 빠지는지 확인한다(4-H-3, A-03).
     *
     * @scenario case=grade_shipping_discount_is_part_of_total_discount
     *
     * @effects grade_shipping_discount_is_part_of_total_discount
     *
     * @return void 반환값 없음
     */
    public function test_grade_shipping_discount_is_part_of_total_discount(): void
    {
        $this->gold->update(['shipping_benefit_type' => 'free']);
        $policy = ShippingPolicy::create(['name' => ['ko' => '시험 배송'], 'is_default' => false, 'is_active' => true]);
        $policy->countrySettings()->create([
            'country_code' => 'KR', 'shipping_method' => 'parcel', 'currency_code' => 'KRW', 'charge_policy' => ChargePolicyEnum::FIXED,
            'base_fee' => 3000, 'free_threshold' => null, 'extra_fee_enabled' => false, 'is_active' => true,
        ]);
        $product = ProductFactory::new()->create(['tax_status' => 'taxable', 'selling_price' => 20000, 'list_price' => 20000, 'shipping_policy_id' => $policy->id]);
        $option = ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true]);

        $result = $this->calculator->calculate(new CalculationInput(
            items: [new CalculationItem(productId: $product->id, productOptionId: $option->id, quantity: 1)],
            shippingAddress: new ShippingAddress(countryCode: 'KR', zipcode: '06236'),
            userId: $this->goldMember()->id,
        ));

        $this->assertSame(3000, $result->summary->gradeShippingDiscount);
        $this->assertSame(3000, $result->summary->totalDiscount, '총 할인에 등급 배송비 할인이 든다');
        $this->assertSame(20000, $result->summary->paymentAmount, '결제액에서는 한 번만 빠진다');
        $this->assertSame($result->summary->paymentAmount, $result->summary->calculatePaymentAmount());
    }

    /**
     * 판매가 할인 규칙에 비기준통화 끝자리(USD 1 단위 내림)가 있으면 주문상품·주문의 mc_ 할인액에 그 통화 단위·방식이
     * 한 번 더 적용되고, 규칙에 그 통화 항목이 없으면 종전 변환 그대로인지 확인한다(4-D-3 ③ D35, A-06).
     *
     * @scenario case=foreign_currency_rule_rounding_applies_to_mc_amounts
     *
     * @effects foreign_currency_rule_rounding_applies_to_mc_amounts
     *
     * @return void 반환값 없음
     */
    public function test_foreign_currency_rule_rounding_applies_to_mc_amounts(): void
    {
        $snapshot = ['base_currency' => 'KRW', 'base_unit' => 1000, 'exchange_rates' => [
            'KRW' => ['rate' => 1000, 'rounding_unit' => '1', 'rounding_method' => 'floor'],
            'USD' => ['rate' => 0.75, 'rounding_unit' => '0.01', 'rounding_method' => 'round'],
        ]];
        $entry = ['kind' => 'grade', 'rule_id' => 7, 'amount' => 4990];
        $item = new ItemCalculation(productOptionId: 1, gradeDiscountAmount: 4990, saleDiscountAmount: 4990, saleDiscounts: [$entry]);
        $processing = app(OrderProcessingService::class);
        $option = new \ReflectionMethod($processing, 'buildOptionMultiCurrency');
        $order = new \ReflectionMethod($processing, 'buildOrderMultiCurrency');

        // 규칙에 USD 끝자리(1 단위 내림) — 4,990원 × 0.75/1000 = 3.7425 → 통화 반올림 3.74 → 규칙 내림 3
        $rules = [['kind' => 'grade', 'rule_id' => 7, 'rounding' => ['USD' => ['unit' => '1', 'method' => 'floor']]]];
        $mc = $option->invoke($processing, $item, $snapshot, $rules);
        $this->assertEquals(3, $mc['mc_grade_discount_amount']['USD']);
        $this->assertEquals(3, $mc['mc_sale_discount_amount']['USD']);
        $this->assertEquals(4990, $mc['mc_grade_discount_amount']['KRW']);
        $summary = new Summary(gradeDiscount: 4990, saleDiscount: 4990);
        $this->assertEquals(3, $order->invoke($processing, $summary, $snapshot, [$item], $rules)['mc_total_sale_discount_amount']['USD']);

        // 규칙에 그 통화 항목이 없으면 종전 변환
        $plain = $option->invoke($processing, $item, $snapshot, [['kind' => 'grade', 'rule_id' => 7, 'rounding' => ['KRW' => ['unit' => '10', 'method' => 'floor']]]]);
        $this->assertEquals(3.74, $plain['mc_grade_discount_amount']['USD']);
    }

    /**
     * 회원에게 쿠폰 하나를 발급한다(BuildsSaleDiscountScenarios::scenarioCoupon 과 같은 기본값).
     *
     * @param  User  $user  회원
     * @param  CouponTargetType  $target  대상
     * @param  string  $type  할인 방식(fixed·rate)
     * @param  float  $value  값
     * @param  int  $minOrderAmount  최소 주문금액
     * @return CouponIssue 발급 행
     */
    protected function issueCoupon(User $user, CouponTargetType $target, string $type, float $value, int $minOrderAmount = 0): CouponIssue
    {
        $coupon = Coupon::create([
            'name' => ['ko' => '시험 쿠폰', 'en' => 'Test coupon'], 'description' => ['ko' => '', 'en' => ''],
            'target_type' => $target, 'discount_type' => CouponDiscountType::from($type), 'discount_value' => $value,
            'discount_max_amount' => null, 'min_order_amount' => $minOrderAmount, 'target_scope' => CouponTargetScope::ALL,
            'is_combinable' => true, 'valid_from' => now()->subDay(), 'valid_to' => now()->addDays(30),
            'issue_status' => CouponIssueStatus::ISSUING, 'issue_from' => now()->subDay(), 'issue_to' => now()->addDays(30),
            'per_user_limit' => 0, 'total_quantity' => null,
        ]);

        return CouponIssue::create([
            'coupon_id' => $coupon->id, 'user_id' => $user->id, 'coupon_code' => 'T'.uniqid(),
            'status' => CouponIssueRecordStatus::AVAILABLE, 'issued_at' => now(), 'expired_at' => now()->addDays(30),
        ]);
    }

    /**
     * 국내(KR) 배송정책 하나를 만든다.
     *
     * @param  ChargePolicyEnum  $charge  부과 정책
     * @param  int  $baseFee  기본 배송비
     * @param  int|null  $threshold  조건부 무료 기준
     * @param  int  $remoteFee  도서산간 추가비(63000-63644)
     * @return ShippingPolicy 배송정책
     */
    protected function shippingPolicy(ChargePolicyEnum $charge, int $baseFee, ?int $threshold = null, int $remoteFee = 0): ShippingPolicy
    {
        $policy = ShippingPolicy::create(['name' => ['ko' => '시험 배송', 'en' => 'Test shipping'], 'is_default' => false, 'is_active' => true]);
        $policy->countrySettings()->create([
            'country_code' => 'KR', 'shipping_method' => 'parcel', 'currency_code' => 'KRW', 'charge_policy' => $charge,
            'base_fee' => $baseFee, 'free_threshold' => $threshold, 'extra_fee_enabled' => $remoteFee > 0,
            'extra_fee_settings' => $remoteFee > 0 ? [['zipcode' => '63000-63644', 'fee' => $remoteFee, 'region' => '제주']] : null,
            'is_active' => true,
        ]);

        return $policy;
    }

    /**
     * 배송정책이 걸린 과세 상품의 기본 옵션을 만든다.
     *
     * @param  int  $price  판매가
     * @param  ShippingPolicy  $policy  배송정책
     * @return ProductOption 기본 옵션
     */
    protected function shippedOption(int $price, ShippingPolicy $policy): ProductOption
    {
        $product = ProductFactory::new()->create(['tax_status' => 'taxable', 'selling_price' => $price, 'list_price' => $price, 'shipping_policy_id' => $policy->id]);

        return ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true]);
    }

    /**
     * 쿠폰·배송지를 넣어 계산을 돌린다.
     *
     * @param  ProductOption  $option  옵션(수량 1)
     * @param  int  $userId  회원
     * @param  array<int, int>  $couponIssueIds  쿠폰 발급 ID
     * @param  string  $zipcode  우편번호
     * @return OrderCalculationResult 결과
     */
    protected function calcWithCoupons(ProductOption $option, int $userId, array $couponIssueIds = [], string $zipcode = '06236')
    {
        return $this->calculator->calculate(new CalculationInput(
            items: [new CalculationItem(productId: $option->product_id, productOptionId: $option->id, quantity: 1)],
            couponIssueIds: $couponIssueIds,
            shippingAddress: new ShippingAddress(countryCode: 'KR', zipcode: $zipcode),
            userId: $userId,
        ));
    }

    /**
     * 계산 순서 ① — 정률 상품쿠폰은 판매가 할인 뒤 금액에 적용된다: 50,000 − 등급 10%(5,000) = 45,000 의 10% = 4,500
     * (할인 전 금액 기준이면 5,000). 계획 8절 SaleDiscountLayerTest 「판매가 할인 → 상품쿠폰 기준」.
     *
     * @scenario case=rate_product_coupon_applies_to_amount_after_sale_discount
     *
     * @effects rate_product_coupon_applies_to_amount_after_sale_discount
     *
     * @return void 반환값 없음
     */
    public function test_rate_product_coupon_applies_to_amount_after_sale_discount(): void
    {
        [, $option] = $this->product(50000);
        GradeDiscountRule::create(['grade_id' => $this->gold->id, 'name' => ['ko' => '골드 10%'], 'discount_type' => 'rate', 'discount_value' => 10]);
        $user = $this->goldMember();
        $issue = $this->issueCoupon($user, CouponTargetType::PRODUCT_AMOUNT, 'rate', 10);

        $result = $this->calcWithCoupons($option, $user->id, [$issue->id]);

        $this->assertSame(5000, $result->summary->saleDiscount);
        $this->assertSame(4500, $result->summary->productCouponDiscount, '판매가 할인 뒤 45,000 의 10%');
        $this->assertSame(4500, $result->items[0]->productCouponDiscountAmount);
        $this->assertSame(40500, $result->summary->paymentAmount);
    }

    /**
     * 계산 순서 ② — 주문쿠폰 최소 주문금액은 판매가 할인 뒤 금액(45,000)으로 판정한다: 최소 48,000 쿠폰은 할인 전(50,000)이면
     * 충족이지만 할인 뒤라 미충족(적용 0·검증 오류), 최소 45,000 쿠폰은 경계에서 충족(3,000 적용).
     *
     * @scenario case=order_coupon_min_amount_uses_amount_after_sale_discount
     *
     * @effects order_coupon_min_amount_uses_amount_after_sale_discount
     *
     * @return void 반환값 없음
     */
    public function test_order_coupon_min_amount_uses_amount_after_sale_discount(): void
    {
        [, $option] = $this->product(50000);
        GradeDiscountRule::create(['grade_id' => $this->gold->id, 'name' => ['ko' => '골드 10%'], 'discount_type' => 'rate', 'discount_value' => 10]);
        $user = $this->goldMember();
        $above = $this->issueCoupon($user, CouponTargetType::ORDER_AMOUNT, 'fixed', 3000, 48000);
        $boundary = $this->issueCoupon($user, CouponTargetType::ORDER_AMOUNT, 'fixed', 3000, 45000);

        $missed = $this->calcWithCoupons($option, $user->id, [$above->id]);
        $this->assertSame(5000, $missed->summary->saleDiscount);
        $this->assertSame(0, $missed->summary->orderCouponDiscount, '할인 뒤 45,000 < 최소 48,000');
        $this->assertNotNull($missed->getValidationError($above->coupon_id), '최소 금액 미충족 오류');
        $this->assertSame(45000, $missed->summary->paymentAmount);

        $met = $this->calcWithCoupons($option, $user->id, [$boundary->id]);
        $this->assertSame(3000, $met->summary->orderCouponDiscount, '할인 뒤 45,000 = 최소 45,000 은 충족');
        $this->assertNull($met->getValidationError($boundary->coupon_id));
        $this->assertSame(42000, $met->summary->paymentAmount);
    }

    /**
     * 계산 순서 ③ — 조건부 무료배송 기준은 판매가 할인 뒤 금액(45,000)이다: 기준 48,000 정책은 할인 전(50,000)이면 무료지만
     * 할인 뒤라 기본 배송비 3,000 이 붙고, 기준 45,000 정책은 경계에서 무료(0).
     *
     * @scenario case=conditional_free_shipping_threshold_uses_amount_after_sale_discount
     *
     * @effects conditional_free_shipping_threshold_uses_amount_after_sale_discount
     *
     * @return void 반환값 없음
     */
    public function test_conditional_free_shipping_threshold_uses_amount_after_sale_discount(): void
    {
        GradeDiscountRule::create(['grade_id' => $this->gold->id, 'name' => ['ko' => '골드 10%'], 'discount_type' => 'rate', 'discount_value' => 10]);
        $user = $this->goldMember();
        $missedOption = $this->shippedOption(50000, $this->shippingPolicy(ChargePolicyEnum::CONDITIONAL_FREE, 3000, 48000));
        $boundaryOption = $this->shippedOption(50000, $this->shippingPolicy(ChargePolicyEnum::CONDITIONAL_FREE, 3000, 45000));

        $missed = $this->calcWithCoupons($missedOption, $user->id);
        $this->assertSame(5000, $missed->summary->saleDiscount);
        $this->assertSame(3000, $missed->summary->totalShipping, '할인 뒤 45,000 < 기준 48,000 → 배송비 부과');
        $this->assertSame(48000, $missed->summary->paymentAmount);

        $met = $this->calcWithCoupons($boundaryOption, $user->id);
        $this->assertSame(0, $met->summary->totalShipping, '할인 뒤 45,000 = 기준 45,000 → 무료');
        $this->assertSame(45000, $met->summary->paymentAmount);
    }

    /**
     * 계산 순서 ④(S25) — 배송비쿠폰의 기준은 「배송비 − 등급 배송비 할인」이다: 기본 3,000 + 도서산간 3,000 = 6,000 에서
     * 골드 무료배송이 기본 3,000 을 빼므로 100% 배송비쿠폰은 남은 3,000 만 깎는다(6,000 기준이면 결제액이 상품가보다 작아진다).
     *
     * @scenario case=shipping_coupon_base_is_shipping_minus_grade_shipping_discount
     *
     * @effects shipping_coupon_base_is_shipping_minus_grade_shipping_discount
     *
     * @return void 반환값 없음
     */
    public function test_shipping_coupon_base_is_shipping_minus_grade_shipping_discount(): void
    {
        $this->gold->update(['shipping_benefit_type' => 'free']);
        $option = $this->shippedOption(20000, $this->shippingPolicy(ChargePolicyEnum::FIXED, 3000, null, 3000));
        $user = $this->goldMember();
        $issue = $this->issueCoupon($user, CouponTargetType::SHIPPING_FEE, 'rate', 100);

        $result = $this->calcWithCoupons($option, $user->id, [$issue->id], '63100');

        $this->assertSame(6000, $result->summary->totalShipping, '기본 3,000 + 도서산간 3,000');
        $this->assertSame(3000, $result->summary->gradeShippingDiscount, '등급 무료배송은 기본 배송비만');
        $this->assertSame(3000, $result->summary->shippingDiscount, '배송비쿠폰 기준 = 6,000 − 3,000');
        $this->assertSame(20000, $result->summary->paymentAmount, '배송비가 음수가 되어 상품가를 깎지 않는다');
    }
}
