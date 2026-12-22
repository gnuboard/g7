<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Payment;

use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentLookup;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\CalcInvariantAssertions;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v2 주문의 PG 과세 분할 — `pgTaxSplit` 의 면세 + 과세 = 청구액(부분취소 뒤에는 남은 청구액)이고
 * 면세분 ≤ 청구액이다.
 *
 * 계획의 「PG 4」 축은 이 분할이 결제사와 무관하게 주문 칸(`pgTaxFreeAmount`·`pgTaxableAmount`) 한 곳에서 나오므로
 * 결제사 이름만 바꾸는 반복 대신 한 번으로 접었다(보고서 이탈 기록). 케이스 이름 = `과세구성|범위|공제`.
 */
class PgTaxSplitV2Test extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;
    use CalcInvariantAssertions;

    /** 과세 구성 4종 — 줄별 과세 구분 */
    public const COMPOSITIONS = [
        'taxable_only' => ['taxable', 'taxable', 'taxable'],
        'tax_free_only' => ['tax_free', 'tax_free', 'tax_free'],
        'taxable_tax_free' => ['taxable', 'tax_free', 'taxable'],
        'taxable_tax_free_zero' => ['taxable', 'tax_free', 'zero_rated'],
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
     * 케이스.
     *
     * @return array<string, array{0: string, 1: bool, 2: bool}> 이름 → [구성, 부분취소, 주문쿠폰·적립금]
     */
    public static function cases(): array
    {
        $cases = [];
        foreach (array_keys(self::COMPOSITIONS) as $composition) {
            foreach ([false, true] as $partial) {
                foreach ([false, true] as $deductions) {
                    $cases["{$composition}|".($partial ? 'partial_cancel' : 'full_order').'|'.($deductions ? 'order_coupon_points' : 'plain')] = [$composition, $partial, $deductions];
                }
            }
        }

        return $cases;
    }

    #[DataProvider('cases')]
    /**
     * 과세 구성 × 전체/부분취소 × 주문쿠폰·적립금 유무마다 `pgTaxSplit` 면세 + 과세 = 청구액(부분취소 뒤 = 재계산 청구액),
     * 면세 ≤ 청구액, 부가세 = 주문 부가세인지 확인한다.
     *
     * @scenario case=pg_tax_split_v2
     *
     * @effects pg_tax_split_v2
     *
     * @param  string  $composition  과세 구성
     * @param  bool  $partial  부분취소 뒤
     * @param  bool  $deductions  주문쿠폰·적립금
     * @return void 반환값 없음
     */
    public function test_pg_tax_split_sums_to_charged_amount(string $composition, bool $partial, bool $deductions): void
    {
        $case = "{$composition}|".($partial ? 'partial' : 'full').'|'.($deductions ? 'deductions' : 'plain');
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED, 3000, null);
        $prices = [23000, 17500, 9900];
        $lines = [];
        foreach (self::COMPOSITIONS[$composition] as $i => $tax) {
            [$product, $option] = $this->scenarioProduct($prices[$i], $tax, 0, $policy);
            $lines[] = [$option, $i === 0 ? 2 : 1];
            $products[] = $product;
        }
        $member = $this->scenarioMember();
        $this->applySaleKind('grade_rate', $products);
        $coupons = [];
        $points = 0;
        if ($deductions) {
            $coupons['order'] = $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, 'fixed', 5001)->id;
            $points = 3333;
            $this->scenarioPoints($member->id, $points);
        }
        $order = $this->placeScenarioOrder($this->scenarioInput($lines, $member->id, $coupons, $points));
        $charged = (float) $order->total_paid_amount; // 결제 완료 뒤 total_due_amount 는 0(미결제 잔액)

        if ($partial) {
            $row = $order->options->firstWhere('product_option_id', $lines[0][0]->id);
            $preview = $this->cancelScenarioLines($order, [['order_option_id' => $row->id, 'cancel_quantity' => 1]]);
            $order = $order->fresh(['options', 'shippings', 'payment']);
            $charged = (float) $preview->recalculated->summary->finalAmount;
        }

        $split = app(PaymentLookup::class)->pgTaxSplit($order);
        $this->assertEquals($charged, $split->taxFree + $split->taxable, "[{$case}] 면세 + 과세 = 청구액");
        $this->assertLessThanOrEqual($charged, $split->taxFree, "[{$case}] 면세 ≤ 청구액");
        $this->assertEquals((float) $order->total_vat_amount, $split->vat, "[{$case}] 부가세");
        if (! in_array('taxable', self::COMPOSITIONS[$composition], true)) {
            // 과세 줄이 없어도 배송비 과세분은 과세로 간다
            $this->assertGreaterThanOrEqual(0, $split->taxable, "[{$case}] 과세");
        }
        $this->assertStoredOrderInvariants($order, $case);
    }
}
