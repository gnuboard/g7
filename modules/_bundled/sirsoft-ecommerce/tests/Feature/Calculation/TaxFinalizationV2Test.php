<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Calculation;

use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Support\VatCalculator;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\CalcInvariantAssertions;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v2 과세 확정(7-b) — 과세·면세·영세 3종 섞인 주문 × (판매가 할인·상품쿠폰·주문쿠폰·적립금 각각/전부) →
 * Σ과세+면세+영세+배송 과세분 = 결제액, 부가세 = 줄별 합. 적립금이 상품 합을 넘을 때 배송비 과세분 차감. 등급 기능 미사용·
 * 주문쿠폰·적립금 없는 주문은 수정 전(v1)과 같은 값.
 */
class TaxFinalizationV2Test extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;
    use CalcInvariantAssertions;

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
     * 공제 조합.
     *
     * @return array<string, array{0: array<int, string>}> 이름 → [공제]
     */
    public static function deductions(): array
    {
        return [
            'none' => [[]],
            'sale_discount' => [['sale']],
            'product_coupon' => [['product_coupon']],
            'order_coupon' => [['order_coupon']],
            'points' => [['points']],
            'all' => [['sale', 'product_coupon', 'order_coupon', 'points']],
        ];
    }

    /**
     * 과세·면세·영세 섞인 주문을 공제와 함께 계산한다(고정 배송비 3,000).
     *
     * @param  array<int, string>  $with  공제
     * @param  int  $points  적립금
     * @return OrderCalculationResult 결과
     */
    private function mixed(array $with, int $points = 3333): OrderCalculationResult
    {
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED, 3000, null);
        [$pt, $ot] = $this->scenarioProduct(23000, 'taxable', 0, $policy);
        [$pf, $of] = $this->scenarioProduct(17500, 'tax_free', 0, $policy);
        [$pz, $oz] = $this->scenarioProduct(9900, 'zero_rated', 0, $policy);
        $member = $this->scenarioMember();
        if (in_array('sale', $with, true)) {
            $this->applySaleKind('grade_rate', [$pt, $pf, $pz]);
        }
        $coupons = [];
        if (in_array('product_coupon', $with, true)) {
            $coupons['item'] = [$ot->id => [$this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'rate', 15)->id], $oz->id => [$this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'fixed', 777)->id]];
        }
        if (in_array('order_coupon', $with, true)) {
            $coupons['order'] = $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, 'fixed', 5001)->id;
        }
        $use = in_array('points', $with, true) ? $points : 0;
        if ($use > 0) {
            $this->scenarioPoints($member->id, $use);
        }

        return $this->scenarioCalc($this->scenarioInput([[$ot, 2], [$of, 1], [$oz, 3]], $member->id, $coupons, $use));
    }

    #[DataProvider('deductions')]
    /**
     * 3종 섞인 주문에 공제를 각각·전부 걸어도 Σ과세+면세+영세+배송 과세분 = 결제액이고 부가세가 줄별 부가세의 합(+ 배송 과세분 부가세)과
     * 같은지 확인한다.
     *
     * @scenario case=tax_columns_sum_to_payment_and_vat_is_line_sum
     *
     * @effects tax_columns_sum_to_payment_and_vat_is_line_sum
     *
     * @param  array<int, string>  $with  공제
     * @return void 반환값 없음
     */
    public function test_tax_columns_sum_to_payment_and_vat_is_line_sum(array $with): void
    {
        $r = $this->mixed($with);
        $s = $r->summary;
        $lineTaxable = $lineZero = $lineFree = $lineVat = 0;
        foreach ($r->items as $item) {
            $lineTaxable += $item->taxableAmount - $item->zeroRatedAmount;
            $lineZero += $item->zeroRatedAmount;
            $lineFree += $item->taxFreeAmount;
            $lineVat += $item->taxStatus === 'taxable' ? VatCalculator::fromTaxableAmount($item->taxableAmount) : 0;
        }
        $shipTaxable = ($s->taxableAmount - $s->zeroRatedAmount) - $lineTaxable;
        $shipOther = ($s->taxFreeAmount - $lineFree) + ($s->zeroRatedAmount - $lineZero);

        // Σ과세+면세+영세+배송 과세분 = 결제액
        $this->assertSame($s->finalAmount, $lineTaxable + $lineFree + $lineZero + $shipTaxable + $shipOther);
        // 부가세 = 줄별 합 (+ 배송 과세분 부가세)
        $this->assertSame($lineVat + VatCalculator::fromTaxableAmount($shipTaxable), $s->vatAmount);
        $this->assertGreaterThan(0, $lineZero, '영세 줄이 있다');
        $this->assertCalcInvariants($r, 'tax|'.implode('+', $with ?: ['none']));
    }

    /**
     * 적립금이 상품 합(남은 금액)을 넘으면 넘은 몫이 배송비에서 낸 것으로 보아 배송비 과세분에서 빠지는지 확인한다.
     *
     * @scenario case=points_beyond_products_reduce_shipping_taxable
     *
     * @effects points_beyond_products_reduce_shipping_taxable
     *
     * @return void 반환값 없음
     */
    public function test_points_beyond_products_reduce_shipping_taxable(): void
    {
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED, 3000, null);
        [, $o] = $this->scenarioProduct(10000, 'taxable', 0, $policy);
        $member = $this->scenarioMember();
        $this->scenarioPoints($member->id, 11000);

        $r = $this->scenarioCalc($this->scenarioInput([[$o, 1]], $member->id, [], 11000));

        // 상품 10,000 은 적립금 10,000 으로, 배송비 3,000 중 1,000 은 적립금 → 배송 과세분 2,000
        $this->assertSame(10000, $r->items[0]->pointsUsedShare);
        $this->assertSame(0, $r->items[0]->taxableAmount);
        $this->assertSame(2000, $r->summary->finalAmount);
        $this->assertSame(2000, $r->summary->taxableAmount, '배송비 과세분에서 적립금 몫 1,000 이 빠진다');
        $this->assertSame(VatCalculator::fromTaxableAmount(2000), $r->summary->vatAmount);
    }

    /**
     * 등급 기능을 쓰지 않고 주문쿠폰·적립금이 없는 주문은 v2 과세 칸이 수정 전(v1) 계산과 줄·합계 모두 같은지(스냅샷 비교) 확인한다.
     *
     * @scenario case=v2_equals_v1_without_grade_order_coupon_points
     *
     * @effects v2_equals_v1_without_grade_order_coupon_points
     *
     * @return void 반환값 없음
     */
    public function test_v2_equals_v1_without_grade_order_coupon_and_points(): void
    {
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED, 3000, null);
        [, $ot] = $this->scenarioProduct(23000, 'taxable', 0, $policy);
        [, $of] = $this->scenarioProduct(17500, 'tax_free', 0, $policy);
        [, $oz] = $this->scenarioProduct(9900, 'zero_rated', 0, $policy);
        $user = $this->createUser();
        $coupons = ['item' => [$ot->id => [$this->scenarioCoupon($user, CouponTargetType::PRODUCT_AMOUNT, 'rate', 15)->id]],
            'shipping' => $this->scenarioCoupon($user, CouponTargetType::SHIPPING_FEE, 'fixed', 1000)->id];
        $input = $this->scenarioInput([[$ot, 2], [$of, 1], [$oz, 3]], $user->id, $coupons);
        $v1Input = new CalculationInput(items: $input->items, couponIssueIds: $input->couponIssueIds, itemCoupons: $input->itemCoupons,
            shippingAddress: $input->shippingAddress, userId: $user->id, metadata: ['calculation_version' => 1]);

        $v2 = $this->scenarioCalc($input);
        $v1 = $this->scenarioCalc($v1Input);

        $pick = fn (OrderCalculationResult $r) => [
            'items' => array_map(fn ($i) => [$i->productOptionId, $i->taxableAmount, $i->taxFreeAmount, $i->zeroRatedAmount, $i->finalAmount, $i->productCouponDiscountAmount], $r->items),
            'summary' => [$r->summary->taxableAmount, $r->summary->taxFreeAmount, $r->summary->zeroRatedAmount, $r->summary->vatAmount, $r->summary->finalAmount, $r->summary->shippingDiscount],
        ];
        $this->assertSame(1, $v1->metadata['calculation_version']);
        $this->assertSame(2, $v2->metadata['calculation_version']);
        $this->assertSame($pick($v1), $pick($v2));
    }
}
