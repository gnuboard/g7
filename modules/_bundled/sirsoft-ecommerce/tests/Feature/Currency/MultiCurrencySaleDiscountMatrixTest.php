<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Currency;

use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Services\CurrencyConversionService;
use Modules\Sirsoft\Ecommerce\Services\OrderCancellationService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\CalcInvariantAssertions;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 다통화 판매가 할인 매트릭스 — 「E 5 × B 4 × G 3 × 환율 변경 전후 = 120」, INV-5·6·10.
 *
 * E: 결제 통화 KRW·USD(소수 2)·JPY(소수 0)·KRW 10원 버림·USD + KRW 10원 버림. 환율 변경 케이스는 취소 전에 환율을 바꾸고
 * 바꾸기 전 미리보기와 환불액·환불 mc 가 같은지 본다. 케이스 이름 = `E|B|G|rate`.
 */
class MultiCurrencySaleDiscountMatrixTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;
    use CalcInvariantAssertions;

    /** E 5종 — [결제 통화, KRW 끝자리 단위] */
    public const E = ['KRW' => ['KRW', '1'], 'USD' => ['USD', '1'], 'JPY' => ['JPY', '1'], 'KRW_floor10' => ['KRW', '10'], 'USD_floor10' => ['USD', '10']];

    /** B 4종 */
    public const B = ['none', 'timesale_grade', 'exhibition_grade', 'grade_rate'];

    /** G 3종 */
    public const G = ['partial_qty', 'whole_line', 'full'];

    /**
     * 케이스.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: bool}> 이름 → [E, B, G, 환율 변경]
     */
    public static function cases(): array
    {
        $cases = [];
        foreach (array_keys(self::E) as $e) {
            foreach (self::B as $b) {
                foreach (self::G as $g) {
                    foreach ([false, true] as $changed) {
                        $cases["{$e}|{$b}|{$g}|".($changed ? 'rate_changed' : 'rate_same')] = [$e, $b, $g, $changed];
                    }
                }
            }
        }

        return $cases;
    }

    #[DataProvider('cases')]
    /**
     * 결제 통화·끝자리 × 판매가 할인 × 취소 모양 × 환율 변경마다 저장 mc 칸이 주문 통화 스냅샷 재변환과 같고(INV-5), 환불 mc 가
     * 주문 당시 환율로 계산되며(INV-5), 환불액이 「직전 − 재계산」이고(INV-6), 환율을 바꿔도 환불액·환불 mc 가 그대로인지(INV-10)
     * 확인한다. 10원 버림이면 판매가 할인도 10원 단위다.
     *
     * @scenario case=multi_currency_sale_discount_matrix
     *
     * @effects multi_currency_sale_discount_matrix
     *
     * @param  string  $e  통화 차원
     * @param  string  $b  판매가 할인 차원
     * @param  string  $g  취소 모양
     * @param  bool  $changed  환율 변경
     * @return void 반환값 없음
     */
    public function test_multi_currency_sale_discount_matrix(string $e, string $b, string $g, bool $changed): void
    {
        $case = "{$e}|{$b}|{$g}|".($changed ? 'rate_changed' : 'rate_same');
        [$currency, $krwUnit] = self::E[$e];
        $this->bootSaleScenario(0.75, 110.0, $krwUnit);
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED, 3000, null);
        [$p1, $o1] = $this->scenarioProduct(23333, 'taxable', 0, $policy);
        [$p2, $o2] = $this->scenarioProduct(17777, 'tax_free', 0, $policy);
        $member = $this->scenarioMember();
        $this->applySaleKind($b, [$p1, $p2], $member->id);
        request()->headers->set('X-Currency', $currency);

        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 3], [$o2, 1]], $member->id));
        $this->assertSame($currency, $order->currency_snapshot['order_currency'] ?? null, "[{$case}] 결제 통화");
        $this->assertStoredOrderInvariants($order, "{$case}|placed");
        if ($b !== 'none') {
            $this->assertGreaterThan(0, (float) $order->total_sale_discount_amount, "[{$case}] 판매가 할인 미적용");
        }
        // 율 할인만 10원 단위로 버린다 — 세일가(정가 23,333 − 세일가) 차액은 정가 끝자리를 그대로 가진다
        if ($krwUnit === '10' && ! str_starts_with($b, 'timesale')) {
            foreach ($order->options as $row) {
                $this->assertSame(0, ((int) $row->sale_discount_amount) % 10, "[{$case}] 10원 버림 — 판매가 할인 끝자리");
            }
        }

        $rows = $order->options->keyBy('product_option_id');
        $items = match ($g) {
            'partial_qty' => [['order_option_id' => $rows[$o1->id]->id, 'cancel_quantity' => 1]],
            'whole_line' => [['order_option_id' => $rows[$o2->id]->id, 'cancel_quantity' => 1]],
            'full' => [['order_option_id' => $rows[$o1->id]->id, 'cancel_quantity' => 3], ['order_option_id' => $rows[$o2->id]->id, 'cancel_quantity' => 1]],
        };
        $service = app(OrderCancellationService::class);
        $before = $service->previewRefund($order->fresh(['options', 'shippings', 'payment']), $items);
        if ($changed) {
            $this->setScenarioCurrencies(1.5, 200.0, $krwUnit);
            request()->headers->set('X-Currency', $currency);
        }
        $paid = (float) $order->total_paid_amount + (float) $order->total_points_used_amount;
        $preview = $this->cancelScenarioLines($order, $items);

        $this->assertEquals([$before->refundAmount, $before->refundPointsAmount, $before->mcRefundAmount], [$preview->refundAmount, $preview->refundPointsAmount, $preview->mcRefundAmount], "[{$case}] INV-10 환율 변경 뒤 환불 그대로");
        $this->assertRefundInvariant($preview, $paid, 0, $preview->refundAmount + $preview->refundPointsAmount, $paid, $case);
        $expectedMc = app(CurrencyConversionService::class)->convertToMultiCurrencyWithSnapshot((int) round($preview->refundAmount), $order->currency_snapshot);
        $this->assertEquals($expectedMc[$currency] ?? null, $preview->mcRefundAmount[$currency] ?? null, "[{$case}] INV-5 환불 mc = 주문 당시 환율");
        if ($preview->recalculated !== null) {
            $this->assertCalcInvariants($preview->recalculated, $case);
        }
        $this->assertStoredOrderInvariants($order->fresh('options'), "{$case}|cancelled");
    }
}
