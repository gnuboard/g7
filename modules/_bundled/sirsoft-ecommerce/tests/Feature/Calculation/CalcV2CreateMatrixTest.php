<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Calculation;

use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\CalcInvariantAssertions;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v2 새 주문 계산 매트릭스 — 「B 6 대표 × C 10 × D 5 = 300」, 불변식 INV-1~5.
 *
 * 판매가 할인(B) 대표 6종 × 쿠폰·적립금(C) 10종 × 과세 구성(D) 5종. 줄 2개(23,000 × 2 · 17,500 × 1),
 * 조건부 무료(3,000 / 100,000 이상 무료) 배송, 골드 회원. 케이스 이름 = `v2|B|C|D`.
 */
class CalcV2CreateMatrixTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;
    use CalcInvariantAssertions;

    /** B 대표 6종 */
    public const B = ['none', 'timesale_grade', 'exhibition_grade', 'grade_rate', 'stack', 'order_cap'];

    /** C 10종 */
    public const C = ['none', 'product_coupon', 'order_coupon', 'shipping_coupon', 'auto_all', 'auto_and_manual', 'coupon_excludes_sale', 'coupon_blocked_sale', 'points_partial', 'points_over_products'];

    /** D 5종 — [줄0 과세, 줄1 과세] */
    public const D = [
        'taxable' => ['taxable', 'taxable'],
        'tax_free' => ['tax_free', 'tax_free'],
        'zero_rated' => ['zero_rated', 'zero_rated'],
        'taxable+tax_free' => ['taxable', 'tax_free'],
        'taxable+tax_free+zero_rated' => ['taxable', 'tax_free', 'zero_rated'],
    ];

    /**
     * 등급·통화·적립금 정책을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
    }

    /**
     * B × C × D 케이스.
     *
     * @return array<string, array{0: string, 1: string, 2: string}> 이름 → [B, C, D]
     */
    public static function cases(): array
    {
        $cases = [];
        foreach (self::B as $b) {
            foreach (self::C as $c) {
                foreach (array_keys(self::D) as $d) {
                    $cases["v2|{$b}|{$c}|{$d}"] = [$b, $c, $d];
                }
            }
        }

        return $cases;
    }

    #[DataProvider('cases')]
    /**
     * v2 새 주문 계산이 판매가 할인·쿠폰·적립금·과세 구성의 모든 조합에서 INV-1~5 를 지키고, 쿠폰 차단 줄에는 상품쿠폰이
     * 붙지 않으며 적립금이 상품 합을 넘으면 넘은 몫이 배송비 과세분에서 빠지는지 확인한다.
     *
     * @scenario case=v2_create_matrix_keeps_invariants
     *
     * @effects v2_create_matrix_keeps_invariants
     *
     * @param  string  $b  판매가 할인 차원
     * @param  string  $c  쿠폰·적립금 차원
     * @param  string  $d  과세 구성 차원
     * @return void 반환값 없음
     */
    public function test_v2_create_matrix_keeps_invariants(string $b, string $c, string $d): void
    {
        $case = "v2|{$b}|{$c}|{$d}";
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::CONDITIONAL_FREE, 3000, 100000);
        $taxes = self::D[$d];
        $specs = [[23000, 2], [17500, 1], [9900, 3]];
        $products = $options = $lines = [];
        foreach ($taxes as $i => $tax) {
            [$products[$i], $options[$i]] = $this->scenarioProduct($specs[$i][0], $tax, 0, $policy);
            $lines[] = [$options[$i], $specs[$i][1]];
        }
        $member = $this->scenarioMember();
        $this->applySaleKind($b, $products, $member->id);

        $coupons = [];
        $points = 0;
        $blockedLine = null;
        match ($c) {
            'none' => null,
            'product_coupon' => $coupons['item'] = [$options[0]->id => [$this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'rate', 10)->id]],
            'order_coupon' => $coupons['order'] = $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, 'fixed', 7000)->id,
            'shipping_coupon' => $coupons['shipping'] = $this->scenarioCoupon($member, CouponTargetType::SHIPPING_FEE, 'fixed', 2500)->id,
            'auto_all' => [
                $this->scenarioCoupon(null, CouponTargetType::PRODUCT_AMOUNT, 'fixed', 1000, ['issue_method' => CouponIssueMethod::AUTO_APPLY]),
                $this->scenarioCoupon(null, CouponTargetType::ORDER_AMOUNT, 'rate', 5, ['issue_method' => CouponIssueMethod::AUTO_APPLY]),
                $this->scenarioCoupon(null, CouponTargetType::SHIPPING_FEE, 'fixed', 3000, ['issue_method' => CouponIssueMethod::AUTO_APPLY]),
            ],
            'auto_and_manual' => [
                $this->scenarioCoupon(null, CouponTargetType::ORDER_AMOUNT, 'fixed', 3000, ['issue_method' => CouponIssueMethod::AUTO_APPLY]),
                $coupons['order'] = $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, 'fixed', 5000)->id,
            ],
            'coupon_excludes_sale' => $coupons['item'] = [
                $options[0]->id => [$this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'rate', 10, ['allow_on_sale_discounted' => false])->id],
                $options[1]->id => [$this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'rate', 10, ['allow_on_sale_discounted' => false])->id],
            ],
            'coupon_blocked_sale' => (function () use ($products, $options, $member, &$coupons, &$blockedLine) {
                $sale = TimeSale::create(['name' => ['ko' => '쿠폰불가'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'is_visible' => true, 'coupon_blocked' => true]);
                TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $products[0]->id, 'discount_rate' => 30]);
                $blockedLine = $options[0]->id;
                $coupons['item'] = [$options[0]->id => [$this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'fixed', 2000)->id]];
            })(),
            'points_partial' => $points = 4321,
            'points_over_products' => $points = 10_000_000,
        };
        if ($points > 0) {
            $this->scenarioPoints($member->id, $points);
        }

        $input = $this->scenarioInput($lines, $member->id, $coupons, $points);
        $result = $this->scenarioCalc($input);

        $this->assertSame(2, $result->metadata['calculation_version'] ?? null, "[{$case}] 계산 판");
        $this->assertCalcInvariants($result, $case);

        // 차원이 실제로 걸렸는지 — 걸리지 않은 조합은 불변식이 공허하게 통과한다
        $s = $result->summary;
        if ($b !== 'none') {
            $this->assertGreaterThan(0, $s->saleDiscount, "[{$case}] 판매가 할인 차원 {$b} 이 적용되지 않음");
        }
        match ($c) {
            'order_coupon', 'auto_and_manual' => $this->assertGreaterThan(0, $s->orderCouponDiscount, "[{$case}] 주문쿠폰 미적용"),
            'shipping_coupon' => $this->assertGreaterThan(0, $s->shippingDiscount, "[{$case}] 배송비쿠폰 미적용"),
            'auto_all' => $this->assertGreaterThan(0, $s->autoCouponDiscount, "[{$case}] 자동 적용 쿠폰 미적용"),
            'points_partial' => $this->assertSame(4321, $s->pointsUsed, "[{$case}] 적립금 일부"),
            'product_coupon' => $this->assertGreaterThan(0, $s->productCouponDiscount, "[{$case}] 상품쿠폰 미적용"),
            default => null,
        };
        // 판매가 할인 받은 줄에만 걸 수 있는 쿠폰은 「대상 아님」으로만 빠진다 — 그 밖의 검증 오류는 없다
        $errors = array_map(fn ($e) => $e->toArray()['code'], $result->validationErrors);
        if (in_array($c, ['coupon_excludes_sale', 'coupon_blocked_sale'], true)) {
            $errors = array_values(array_diff($errors, ['invalid_target']));
        }
        $this->assertSame([], $errors, "[{$case}] 검증 오류");

        $byOption = collect($result->items)->keyBy('productOptionId');
        if ($c === 'coupon_excludes_sale') {
            foreach ($result->items as $item) {
                if ($item->saleDiscountAmount > 0) {
                    $this->assertSame(0, $item->productCouponDiscountAmount, "[{$case}] 판매가 할인 받은 줄에 「판매가 할인 상품 제외」 쿠폰이 붙음");
                }
            }
        }
        if ($blockedLine !== null && $byOption[$blockedLine]->couponBlocked) {
            $this->assertSame(0, $byOption[$blockedLine]->productCouponDiscountAmount, "[{$case}] 쿠폰 사용 불가 줄에 상품쿠폰이 붙음");
        }
        if ($c === 'points_over_products') {
            $s = $result->summary;
            $this->assertSame(0, $s->finalAmount, "[{$case}] 적립금 전액 결제");
            $this->assertSame(0, $s->taxableAmount + $s->taxFreeAmount, "[{$case}] 적립금이 상품 합을 넘으면 배송비 과세분도 0");
        }
        if ($b === 'none' && in_array($c, ['none', 'shipping_coupon'], true)) {
            $this->assertSame(0, $result->summary->saleDiscount, "[{$case}] 할인 없음");
        }
    }
}
