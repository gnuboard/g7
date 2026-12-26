<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Concerns;

use Modules\Sirsoft\Ecommerce\DTO\AdjustmentResult;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\DiscountUsage;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Services\CurrencyConversionService;
use Modules\Sirsoft\Ecommerce\Support\VatCalculator;

/**
 * 계산·클레임 공통 불변식 INV-1~10.
 *
 * 매트릭스 시험이 케이스마다 부른다. 단언 메시지 첫머리에 케이스 이름(차원값을 이은 문자열)과 불변식 번호를 붙여
 * 실패한 조합이 이름만으로 보이게 한다.
 *
 * - INV-1 Σ주문상품 결제액(+ 배송 순액 − 배송비로 낸 적립금) = 주문 결제액
 * - INV-2 Σ과세(영세 포함)+면세(상품) + 배송 과세분 = 결제액(v2 — 적립금 뺀 값), 부가세 = 줄별 합 + 배송 부가세
 * - INV-3 판매가 할인 종류별 합 = 판매가 할인, 주문 합계 칸 = Σ주문상품 칸
 * - INV-4 어느 줄도 0 미만이 아니고, 할인·안분 몫 합 ≤ 줄 소계
 * - INV-5 mc_* 는 주문 currency_snapshot 으로 다시 변환한 값과 같다(환율이 바뀌어도)
 * - INV-6 부분취소 환불액 = 직전 결제액 − 재계산 결제액 − 추가비용, 누적 환불 ≤ 결제액
 * - INV-7 쿠폰 발급 행 상태 전이 (반환 available · 자동 적용 cancelled · 회수 안 된 쿠폰 used)
 * - INV-8 적립 예정 = 남은 줄 기준 재계산 값
 * - INV-9 원장 active 합 = 남은 수량·금액
 * - INV-10 사후 변경이 있어도 환불액·과세 칸이 변경 없음 판과 같다
 */
trait CalcInvariantAssertions
{
    /**
     * 계산 결과 하나에 INV-1~5 를 건다.
     *
     * @param  OrderCalculationResult  $r  계산 결과
     * @param  string  $case  케이스 이름
     * @param  bool  $v2  v2 과세 확정 판인가(INV-2 의 식이 다르다)
     * @return void 반환값 없음
     */
    protected function assertCalcInvariants(OrderCalculationResult $r, string $case, bool $v2 = true): void
    {
        $s = $r->summary;
        $this->assertNotNull($s, "[{$case}] 계산 결과 없음");
        $sumFinal = $sumPoints = $sumSale = $sumTs = $sumEx = $sumGr = $sumPc = $sumOc = $sumTaxable = $sumFree = $sumZero = $sumSub = $lineVat = 0;

        foreach ($r->items as $item) {
            $o = $item->productOptionId;
            // INV-4: 음수 없음, 공제 합 ≤ 소계
            foreach (['subtotal', 'saleDiscountAmount', 'productCouponDiscountAmount', 'orderCouponDiscountShare', 'pointsUsedShare', 'finalAmount', 'taxableAmount', 'taxFreeAmount', 'zeroRatedAmount', 'pointsEarning'] as $field) {
                $this->assertGreaterThanOrEqual(0, $item->{$field}, "[{$case}] INV-4 줄 {$o} {$field} 음수");
            }
            $deductions = $item->saleDiscountAmount + $item->productCouponDiscountAmount + $item->orderCouponDiscountShare + $item->pointsUsedShare;
            $this->assertLessThanOrEqual($item->subtotal, $deductions, "[{$case}] INV-4 줄 {$o} 공제 합이 소계를 넘음");
            // INV-3: 판매가 할인 종류별 합
            $this->assertSame($item->saleDiscountAmount, $item->timesaleDiscountAmount + $item->exhibitionDiscountAmount + $item->gradeDiscountAmount, "[{$case}] INV-3 줄 {$o} 종류별 합 ≠ 판매가 할인");
            $this->assertSame($item->saleDiscountAmount, (int) array_sum(array_column($item->saleDiscounts, 'amount')), "[{$case}] INV-3 줄 {$o} sale_discounts 합 ≠ 판매가 할인");
            // 줄 결제액 = 소계 − 공제
            $this->assertSame($item->subtotal - $deductions, $item->finalAmount, "[{$case}] INV-1 줄 {$o} 결제액 ≠ 소계 − 공제");
            if ($v2) {
                // INV-2 줄: 과세(영세 포함) + 면세 = 줄 결제액
                $this->assertSame($item->finalAmount, $item->taxableAmount + $item->taxFreeAmount, "[{$case}] INV-2 줄 {$o} 과세+면세 ≠ 줄 결제액");
                $this->assertLessThanOrEqual($item->taxableAmount, $item->zeroRatedAmount, "[{$case}] INV-2 줄 {$o} 영세 > 과세표준");
                if ($item->taxStatus === 'taxable') {
                    $lineVat += VatCalculator::fromTaxableAmount($item->taxableAmount);
                }
            }
            $sumFinal += $item->finalAmount;
            $sumPoints += $item->pointsUsedShare;
            $sumSale += $item->saleDiscountAmount;
            $sumTs += $item->timesaleDiscountAmount;
            $sumEx += $item->exhibitionDiscountAmount;
            $sumGr += $item->gradeDiscountAmount;
            $sumPc += $item->productCouponDiscountAmount;
            $sumOc += $item->orderCouponDiscountShare;
            $sumTaxable += $item->taxableAmount;
            $sumFree += $item->taxFreeAmount;
            $sumZero += $item->zeroRatedAmount;
            $sumSub += $item->subtotal;
        }

        // INV-3: 합계 칸 = Σ줄
        $this->assertSame($sumSub, $s->subtotal, "[{$case}] INV-3 소계 합");
        $this->assertSame($sumSale, $s->saleDiscount, "[{$case}] INV-3 판매가 할인 합");
        $this->assertSame($s->saleDiscount, $s->timesaleDiscount + $s->exhibitionDiscount + $s->gradeDiscount, "[{$case}] INV-3 합계 종류별 합");
        $this->assertSame($sumTs, $s->timesaleDiscount, "[{$case}] INV-3 타임세일 합");
        $this->assertSame($sumEx, $s->exhibitionDiscount, "[{$case}] INV-3 기획전 합");
        $this->assertSame($sumGr, $s->gradeDiscount, "[{$case}] INV-3 등급 합");
        $this->assertSame($sumPc, $s->productCouponDiscount, "[{$case}] INV-3 상품쿠폰 합");
        $this->assertSame($sumOc, $s->orderCouponDiscount, "[{$case}] INV-3 주문쿠폰 합");
        // 총 할인 = 판매가 + 상품쿠폰 + 주문쿠폰 + 등급 배송비 할인
        $this->assertSame($s->saleDiscount + $s->productCouponDiscount + $s->orderCouponDiscount + $s->gradeShippingDiscount, $s->totalDiscount, "[{$case}] INV-3 총 할인");

        // INV-1: Σ줄 결제액 + 배송 순액 − 배송비로 낸 적립금 = 최종 결제액
        $netShipping = $s->totalShipping - $s->shippingDiscount - $s->gradeShippingDiscount;
        $this->assertGreaterThanOrEqual(0, $netShipping, "[{$case}] INV-4 배송 순액 음수");
        $this->assertLessThanOrEqual($s->pointsUsed, $sumPoints, "[{$case}] INV-4 줄 적립금 몫 합 > 사용 적립금");
        $this->assertSame($s->finalAmount, $sumFinal + $netShipping - ($s->pointsUsed - $sumPoints), "[{$case}] INV-1 Σ줄 + 배송 ≠ 결제액");
        $this->assertSame($s->finalAmount, $s->paymentAmount - $s->pointsUsed, "[{$case}] INV-1 결제액 = 결제 전 금액 − 적립금");

        if ($v2) {
            // INV-2: Σ과세(영세 포함)+면세 + 배송 과세분 = 결제액(적립금 뺀 값)
            $this->assertSame($s->finalAmount, $s->taxableAmount + $s->taxFreeAmount, "[{$case}] INV-2 과세+면세(+배송) ≠ 결제액");
            $shipTaxable = ($s->taxableAmount - $sumTaxable) - ($s->zeroRatedAmount - $sumZero);
            $this->assertGreaterThanOrEqual(0, $shipTaxable, "[{$case}] INV-2 배송 과세분 음수");
            $this->assertLessThanOrEqual(max(0, $netShipping - ($s->pointsUsed - $sumPoints)), ($s->taxableAmount - $sumTaxable) + ($s->taxFreeAmount - $sumFree), "[{$case}] INV-2 배송 과세분 > 배송 순액");
            // 부가세 = 줄별 합 + 배송 과세분 부가세
            $this->assertSame($lineVat + VatCalculator::fromTaxableAmount($shipTaxable), $s->vatAmount, "[{$case}] INV-2 부가세 ≠ 줄별 합");
        }

        // INV-5(계산): 다통화 칸 = 현재 환율 변환
        $conv = app(CurrencyConversionService::class);
        foreach ($r->items as $item) {
            $expected = $conv->convertMultipleAmounts(['final_amount' => $item->finalAmount, 'sale_discount_amount' => $item->saleDiscountAmount]);
            foreach ($expected as $code => $row) {
                $this->assertEquals($row['final_amount'], $item->multiCurrency?->currencies[$code]['final_amount'] ?? null, "[{$case}] INV-5 줄 mc {$code} final");
                $this->assertEquals($row['sale_discount_amount'], $item->multiCurrency?->currencies[$code]['sale_discount_amount'] ?? null, "[{$case}] INV-5 줄 mc {$code} sale");
            }
        }
    }

    /**
     * 저장된 주문에 INV-1·3·4·5 를 건다(주문 합계 칸 = Σ주문상품 칸, mc 칸 = 스냅샷 재변환).
     *
     * @param  Order  $order  주문(options 로드)
     * @param  string  $case  케이스 이름
     * @return void 반환값 없음
     */
    protected function assertStoredOrderInvariants(Order $order, string $case): void
    {
        $order->loadMissing('options');
        $live = $order->options->filter(fn ($o) => $o->option_status !== OrderStatusEnum::CANCELLED);
        $sum = fn (string $col) => round((float) $live->sum(fn ($o) => (float) $o->{$col}), 2);

        // INV-3: 주문 합계 칸 = Σ주문상품 칸
        foreach ([
            'total_sale_discount_amount' => 'sale_discount_amount',
            'total_timesale_discount_amount' => 'timesale_discount_amount',
            'total_exhibition_discount_amount' => 'exhibition_discount_amount',
            'total_grade_discount_amount' => 'grade_discount_amount',
            'total_product_coupon_discount_amount' => 'product_coupon_discount_amount',
            'total_order_coupon_discount_amount' => 'order_coupon_discount_amount',
        ] as $orderCol => $optionCol) {
            $this->assertEquals($sum($optionCol), round((float) $order->{$orderCol}, 2), "[{$case}] INV-3 {$orderCol} ≠ Σ{$optionCol}");
        }
        foreach ($live as $o) {
            $this->assertEquals(
                round((float) $o->sale_discount_amount, 2),
                round((float) $o->timesale_discount_amount + (float) $o->exhibition_discount_amount + (float) $o->grade_discount_amount, 2),
                "[{$case}] INV-3 주문상품 {$o->id} 종류별 합"
            );
            $this->assertGreaterThanOrEqual(0, (float) $o->subtotal_paid_amount, "[{$case}] INV-4 주문상품 {$o->id} 결제액 음수");
        }

        // INV-5: mc 칸 = 주문 currency_snapshot 재변환
        $snapshot = (array) ($order->currency_snapshot ?? []);
        if ($snapshot !== []) {
            $conv = app(CurrencyConversionService::class);
            foreach ($live as $o) {
                foreach (['sale_discount_amount', 'timesale_discount_amount', 'grade_discount_amount', 'subtotal_tax_amount'] as $col) {
                    $mc = (array) ($o->{'mc_'.$col} ?? []);
                    if ($mc === []) {
                        continue;
                    }
                    $expected = $conv->convertToMultiCurrencyWithSnapshot((int) round((float) $o->{$col}), $snapshot);
                    foreach ($expected as $code => $value) {
                        $this->assertEquals(
                            round((float) (is_array($value) ? ($value['amount'] ?? 0) : $value), 2),
                            round((float) (is_array($mc[$code] ?? null) ? ($mc[$code]['amount'] ?? 0) : ($mc[$code] ?? 0)), 2),
                            "[{$case}] INV-5 주문상품 {$o->id} mc_{$col} {$code}"
                        );
                    }
                }
            }
        }
    }

    /**
     * INV-6: 이번 환불액 = 직전 결제액 − 재계산 결제액 − 추가비용(0 미만 0), 누적 환불 ≤ 결제액.
     *
     * @param  AdjustmentResult  $adj  조정 결과
     * @param  float  $baseline  직전 결제액(결제 + 적립금)
     * @param  float  $charges  추가비용(환불에서 차감)
     * @param  float  $cumulativeRefund  이번 포함 누적 환불(현금 + 적립금)
     * @param  float  $paidTotal  주문 결제 합(현금 + 적립금)
     * @param  string  $case  케이스 이름
     * @return void 반환값 없음
     */
    protected function assertRefundInvariant(AdjustmentResult $adj, float $baseline, float $charges, float $cumulativeRefund, float $paidTotal, string $case): void
    {
        $recalc = $adj->recalculated !== null
            ? (float) $adj->recalculated->summary->finalAmount + (float) $adj->recalculated->summary->pointsUsed
            : 0.0;
        $expected = max(0.0, $baseline - $recalc - $charges);
        $this->assertEqualsWithDelta($expected, $adj->refundAmount + $adj->refundPointsAmount, 0.001, "[{$case}] INV-6 환불액 ≠ 직전 − 재계산 − 추가비용");
        $this->assertLessThanOrEqual($paidTotal + 0.001, $cumulativeRefund, "[{$case}] INV-6 누적 환불 > 결제액");
        $this->assertGreaterThanOrEqual(0, $adj->refundAmount, "[{$case}] INV-6 환불 음수");
    }

    /**
     * INV-7: 쿠폰 발급 행 상태가 기대와 같다.
     *
     * @param  array<int, string>  $expected  발급 ID → available·used·cancelled
     * @param  string  $case  케이스 이름
     * @return void 반환값 없음
     */
    protected function assertCouponIssueStates(array $expected, string $case): void
    {
        foreach ($expected as $issueId => $status) {
            $issue = CouponIssue::find($issueId);
            $this->assertNotNull($issue, "[{$case}] INV-7 발급 행 {$issueId} 없음");
            $this->assertSame($status, $issue->status->value, "[{$case}] INV-7 발급 행 {$issueId} 상태");
        }
    }

    /**
     * INV-8: 남은 줄의 적립 예정 = 재계산 적립 값.
     *
     * @param  Order  $order  주문(취소 반영 뒤)
     * @param  OrderCalculationResult  $recalc  남은 줄 재계산
     * @param  string  $case  케이스 이름
     * @return void 반환값 없음
     */
    protected function assertEarnMatchesRecalc(Order $order, OrderCalculationResult $recalc, string $case): void
    {
        $order->load('options');
        $byOption = collect($recalc->items)->keyBy('productOptionId');
        foreach ($order->options as $o) {
            if ($o->option_status === OrderStatusEnum::CANCELLED || ! $byOption->has($o->product_option_id)) {
                continue;
            }
            $this->assertEquals((float) $byOption[$o->product_option_id]->pointsEarning, (float) $o->subtotal_earned_points_amount, "[{$case}] INV-8 주문상품 {$o->id} 적립 예정");
        }
    }

    /**
     * INV-9: 원장 active 합 = 남은 수량·금액.
     *
     * @param  Order  $order  주문
     * @param  string  $case  케이스 이름
     * @return void 반환값 없음
     */
    protected function assertLedgerMatchesRemaining(Order $order, string $case): void
    {
        $order->load('options');
        $live = $order->options->filter(fn ($o) => $o->option_status !== OrderStatusEnum::CANCELLED);
        $rows = DiscountUsage::query()->where('order_id', $order->id)->where('status', DiscountUsage::STATUS_ACTIVE)->get();
        $quota = $rows->where('kind', 'timesale_quota');
        if ($quota->isNotEmpty()) {
            $this->assertSame((int) $live->sum('quantity'), (int) $quota->sum('quantity'), "[{$case}] INV-9 한정 수량 원장 ≠ 남은 수량");
        }
        // 월 한도 행은 주문상품 × 규칙 종류마다 하나 — 그 줄의 같은 종류 할인액과 같아야 하고, 닫힌 줄의 행은 active 가 아니다
        $byId = $order->options->keyBy('id');
        foreach ($rows->where('kind', 'member_month_cap') as $row) {
            $option = $byId[$row->order_option_id] ?? null;
            $this->assertNotNull($option, "[{$case}] INV-9 월 한도 원장 행의 주문상품 없음");
            $this->assertNotSame(OrderStatusEnum::CANCELLED, $option->option_status, "[{$case}] INV-9 취소된 줄 {$option->id} 의 월 한도 원장이 active");
            $this->assertEqualsWithDelta((float) $option->{$row->rule_type.'_discount_amount'}, (float) $row->amount, 0.01, "[{$case}] INV-9 줄 {$option->id} 월 한도 원장 ≠ 남은 {$row->rule_type} 할인");
        }
    }
}
