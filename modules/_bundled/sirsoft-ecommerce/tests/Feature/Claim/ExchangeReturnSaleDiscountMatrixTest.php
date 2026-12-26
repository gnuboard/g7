<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Claim;

use Modules\Sirsoft\Ecommerce\DTO\ClaimCompletionOptions;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\ClaimChargeMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\ExchangeStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\DiscountUsage;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Services\CurrencyConversionService;
use Modules\Sirsoft\Ecommerce\Services\DiscountUsageService;
use Modules\Sirsoft\Ecommerce\Services\OrderExchangeService;
use Modules\Sirsoft\Ecommerce\Services\OrderReturnService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsClaimFlowOrders;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\CalcInvariantAssertions;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 교환·반품 × 판매가 할인 매트릭스 — 「G(교환·반품 6종) × B 4 × 회수비 처리 2 × 통화 2 = 96」, INV-5·6.
 *
 * 배송완료 주문(줄 1: 20,000 × 2 — 같은 상품에 같은 값·+5,000·−4,000 옵션, 줄 2: 15,000 × 1)에 고객 귀책 교환·반품을
 * 미리보기한다(반품 편도 3,000 · 교환 왕복 6,000). 교환 차액은 원래 줄의 판매가 할인 규칙을 새 옵션에 그대로 적용한 값이다
 * (4-H-6 「교환 차액도 같은 스냅샷」). 케이스 이름 = `G|B|회수비|통화`.
 *
 * 계획 G 의 「교환 후 반품」은 교환 접수·재발송·완료로 후속 행을 만드는 흐름이 필요해 이 미리보기 매트릭스에서는
 * 「두 줄 반품」으로 대신했다(보고서 이탈 기록).
 */
class ExchangeReturnSaleDiscountMatrixTest extends ModuleTestCase
{
    use BuildsClaimFlowOrders;
    use BuildsSaleDiscountScenarios;
    use CalcInvariantAssertions;

    /** G 6종 */
    public const G = ['exchange_same_price', 'exchange_pricier', 'exchange_cheaper', 'return_partial_qty', 'return_whole_line', 'return_two_lines'];

    /** B 4종 */
    public const B = ['none', 'grade_rate', 'timesale_price', 'grade_fixed'];

    /**
     * 케이스.
     *
     * @return array<string, array{0: string, 1: string, 2: bool, 3: string}> 이름 → [G, B, 환불 차감, 통화]
     */
    public static function cases(): array
    {
        $cases = [];
        foreach (self::G as $g) {
            foreach (self::B as $b) {
                foreach ([true, false] as $deduct) {
                    foreach (['KRW', 'USD'] as $currency) {
                        $cases["{$g}|{$b}|".($deduct ? 'deduct_from_refund' : 'pay_separately')."|{$currency}"] = [$g, $b, $deduct, $currency];
                    }
                }
            }
        }

        return $cases;
    }

    /**
     * 원래 줄 규칙을 새 옵션 단가에 그대로 적용한 1개당 할인.
     *
     * @param  string  $b  판매가 할인 차원
     * @param  int  $unit  옵션 단가
     * @return int 할인
     */
    private function unitDiscount(string $b, int $unit): int
    {
        return match ($b) {
            'grade_rate' => (int) floor($unit * 10 / 100),
            // 세일가 기반 = 세일가 + 새 옵션 조정 → 할인액은 (판매가 − 세일가) 그대로
            'timesale_price' => 20000 - 16000,
            'grade_fixed' => 1500,
            default => 0,
        };
    }

    #[DataProvider('cases')]
    /**
     * 교환 3종·반품 3종 × 판매가 할인 4종 × 회수비 환불 차감/별도 × KRW/USD 마다 교환 차액이 원래 줄 규칙을 새 옵션에 적용한
     * 순차액이고, 교환 후 표시 금액의 할인이 같은 규칙이며, 환불액이 「직전 − 재계산 − 추가비용」이고(INV-6), 환불 mc 가
     * 주문 당시 환율인지(INV-5) 확인한다.
     *
     * @scenario case=exchange_return_sale_discount_matrix
     *
     * @effects exchange_return_sale_discount_matrix
     *
     * @param  string  $g  교환·반품 차원
     * @param  string  $b  판매가 할인 차원
     * @param  bool  $deduct  회수비 환불 차감
     * @param  string  $currency  결제 통화
     * @return void 반환값 없음
     */
    public function test_exchange_return_sale_discount_matrix(string $g, string $b, bool $deduct, string $currency): void
    {
        $case = "{$g}|{$b}|".($deduct ? 'deduct' : 'separate')."|{$currency}";
        $this->bootSaleScenario();
        $this->seedClaimReasons();
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED, 3000, null);
        $policy->countrySettings()->where('country_code', 'KR')->update(['claim_fee_mode' => 'fixed', 'return_fixed_fee' => 3000, 'exchange_fixed_fee' => 6000]);
        [$p1, $o1] = $this->scenarioProduct(20000, 'taxable', 0, $policy);
        $targets = ['exchange_same_price' => $this->scenarioExtraOption($p1, 0), 'exchange_pricier' => $this->scenarioExtraOption($p1, 5000), 'exchange_cheaper' => $this->scenarioExtraOption($p1, -4000)];
        [$p2, $o2] = $this->scenarioProduct(15000, 'tax_free', 0, $policy);
        $member = $this->scenarioMember();
        $this->applySaleKind($b, [$p1, $p2]);
        request()->headers->set('X-Currency', $currency);
        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 2], [$o2, 1]], $member->id));
        $order = $this->moveOrderTo($order, OrderStatusEnum::DELIVERED);
        $rows = $order->options->keyBy('product_option_id');
        $charge = $deduct ? ClaimChargeMethodEnum::DEDUCT_FROM_REFUND : ClaimChargeMethodEnum::PAY_ON_REQUEST;
        $paid = (float) $order->total_paid_amount + (float) $order->total_points_used_amount;

        if (str_starts_with($g, 'exchange')) {
            $target = $targets[$g];
            $preview = app(OrderExchangeService::class)->previewExchange($order, [[
                'order_option_id' => $rows[$o1->id]->id, 'quantity' => 1, 'new_product_option_id' => $target->id,
            ]], 'changed_mind', $charge);
            $newUnit = 20000 + (int) $target->price_adjustment;
            $expectedDiff = ($newUnit - $this->unitDiscount($b, $newUnit)) - (20000 - $this->unitDiscount($b, 20000));

            $this->assertEquals($expectedDiff, $preview['price_difference'], "[{$case}] 교환 차액 = 원래 줄 규칙을 새 옵션에 적용한 순차액");
            $adj = $preview['adjustment'];
            $fee = (float) $preview['shipping_fee']->fee;
            $this->assertRefundInvariant($adj, $paid, ($deduct ? $fee : 0) + (int) round($preview['price_difference']), $adj->refundAmount + $adj->refundPointsAmount, $paid, $case);
            // 교환 후 표시(패스 B): 할인 합 = 원 할인 − 옛 1개 할인 + 새 1개 할인
            $expectedDiscount = (float) $order->total_sale_discount_amount - $this->unitDiscount($b, 20000) + $this->unitDiscount($b, $newUnit);
            $this->assertEquals($expectedDiscount, $adj->recalculatedSnapshot['total_discount_amount'], "[{$case}] 교환 후 할인 = 같은 규칙");
        } else {
            $items = match ($g) {
                'return_partial_qty' => [['order_option_id' => $rows[$o1->id]->id, 'quantity' => 1]],
                'return_whole_line' => [['order_option_id' => $rows[$o2->id]->id, 'quantity' => 1]],
                'return_two_lines' => [['order_option_id' => $rows[$o1->id]->id, 'quantity' => 1], ['order_option_id' => $rows[$o2->id]->id, 'quantity' => 1]],
            };
            $preview = app(OrderReturnService::class)->previewReturn($order, $items, 'changed_mind', $charge);
            $adj = $preview['adjustment'];
            $fee = (float) $preview['shipping_fee']->fee;
            $this->assertGreaterThan(0, $fee, "[{$case}] 고객 귀책 반품 회수비");
            $this->assertEquals($deduct ? $fee : 0.0, (float) $preview['deducted_shipping_fee'], "[{$case}] 환불 차감 회수비");
            $this->assertRefundInvariant($adj, $paid, $deduct ? $fee : 0, $adj->refundAmount + $adj->refundPointsAmount, $paid, $case);
            $this->assertCalcInvariants($adj->recalculated, $case);
            // 남은 줄 판매가 할인 = 원래 규칙 그대로(1개당)
            $remainingUnits = [$o1->id => 2, $o2->id => 1];
            foreach ($items as $it) {
                $remainingUnits[$order->options->firstWhere('id', $it['order_option_id'])->product_option_id] -= $it['quantity'];
            }
            foreach ($adj->recalculated->items as $item) {
                $unit = $item->productOptionId === $o1->id ? 20000 : 15000;
                $qty = $remainingUnits[$item->productOptionId];
                $expected = match ($b) {
                    'grade_rate' => (int) floor($unit * $qty * 10 / 100),
                    'timesale_price' => ($unit - (int) round($unit * 0.8)) * $qty,
                    'grade_fixed' => min(1500 * $qty, $unit * $qty),
                    default => 0,
                };
                $this->assertSame($expected, $item->saleDiscountAmount, "[{$case}] 남은 줄 {$item->productOptionId} 할인 = 원래 규칙");
            }
        }

        // INV-5: 환불 mc = 주문 당시 환율
        if ($adj->refundAmount > 0) {
            $expectedMc = app(CurrencyConversionService::class)->convertToMultiCurrencyWithSnapshot((int) round($adj->refundAmount), $order->currency_snapshot);
            $this->assertEquals($expectedMc[$currency] ?? null, $adj->mcRefundAmount[$currency] ?? null, "[{$case}] INV-5 환불 mc");
        }
    }

    /**
     * 교환을 완료하면 교환된 수량의 판매가 할인 원장이 교환품(후속 주문상품)으로 옮겨 가고, 교환품을 반품·취소하면 그 원장이
     * 풀린다 — 원장이 교환완료 행에 남아 교환품의 반품·취소가 0행을 풀던 결함(계획 516 「교환은 해제하지 않는다(같은 상품이
     * 다시 간다)」·878 G 「교환 후 반품」·891 INV-9).
     *
     * @scenario case=partial_cancel_releases_ledger_rows
     *
     * @effects exchange_successor_carries_ledger
     *
     * @return void 반환값 없음
     */
    public function test_exchange_moves_ledger_to_successor_and_its_return_releases_it(): void
    {
        $this->bootSaleScenario();
        $this->seedClaimReasons();
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED, 3000, null);
        [$p1, $o1] = $this->scenarioProduct(20000, 'taxable', 0, $policy);
        $same = $this->scenarioExtraOption($p1, 0);
        [$p2, $o2] = $this->scenarioProduct(15000, 'taxable', 0, $policy);
        $member = $this->scenarioMember();
        $this->applySaleKind('month_cap', [$p1, $p2]);
        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 2], [$o2, 1]], $member->id));
        $order = $this->moveOrderTo($order, OrderStatusEnum::DELIVERED);
        $line = $order->options->firstWhere('product_option_id', $o1->id);
        $this->assertSame(2, (int) DiscountUsage::where('order_option_id', $line->id)->where('status', 'active')->sum('quantity'));

        $service = app(OrderExchangeService::class);
        $exchange = $service->requestExchange($order, [
            'items' => [['order_option_id' => $line->id, 'quantity' => 1, 'new_product_option_id' => $same->id]],
            'reason_code' => 'size_mismatch',
            'charge_method' => ClaimChargeMethodEnum::DEDUCT_FROM_REFUND,
        ]);
        foreach ([ExchangeStatusEnum::APPROVED, ExchangeStatusEnum::COLLECTION_READY, ExchangeStatusEnum::COLLECTING, ExchangeStatusEnum::COLLECTED,
            ExchangeStatusEnum::REDELIVERY_READY, ExchangeStatusEnum::REDELIVERING, ExchangeStatusEnum::REDELIVERED] as $step) {
            $exchange = $service->transition($exchange, $step, $this->claimTrackingFor($step));
        }
        $service->completeExchange($exchange->fresh(['exchangeOptions']), [], new ClaimCompletionOptions(restoreStockByItem: [], createRefundRequest: false));

        $successorId = (int) $exchange->fresh(['exchangeOptions'])->exchangeOptions->first()->new_order_option_id;
        $this->assertGreaterThan(0, $successorId);
        $order = $order->fresh(['options']);
        $exchanged = $order->options->where('option_status', OrderStatusEnum::EXCHANGED);
        $this->assertSame(0, (int) DiscountUsage::whereIn('order_option_id', $exchanged->pluck('id'))->where('status', 'active')->sum('quantity'), '교환완료 행에 활성 원장이 남지 않는다');
        $this->assertSame(1, (int) DiscountUsage::where('order_option_id', $successorId)->where('status', 'active')->sum('quantity'), '교환품이 교환 수량만큼 원장을 갖는다');
        $this->assertSame(3, (int) DiscountUsage::where('order_id', $order->id)->where('status', 'active')->sum('quantity'), '교환은 원장을 풀지 않는다(같은 상품이 다시 간다)');

        // 교환품 반품 완료(ORS 는 반품완료 행 ID 로 푼다) → 그 원장이 풀린다. 같은 주문에 산 줄이 남아 있어도.
        app(DiscountUsageService::class)->release((int) $order->id, [$successorId => 1]);
        $this->assertSame(0, (int) DiscountUsage::where('order_option_id', $successorId)->where('status', 'active')->count(), '교환품 반품·취소가 원장을 푼다');
        $this->assertSame(2, (int) DiscountUsage::where('order_id', $order->id)->where('status', 'active')->sum('quantity'));
    }

    /**
     * 방식이 섞인 타임세일(정액 줄·정율 줄·세일가 줄) 주문을 다른 옵션으로 교환하면 줄마다 그 줄 방식으로 새 옵션 값을 다시 깎아 차액을 낸다.
     *
     * 20,000 → +5,000 옵션: 정액 2,000 줄 차액 5,000, 정율 10% 줄 차액 4,500, 세일가 16,000 줄(−4,000 그대로) 차액 5,000.
     * 주문 뒤 세일을 바꿔도 같다.
     *
     * @scenario case=exchange_mixed_time_sale_line_types
     *
     * @effects exchange_return_sale_discount_matrix
     *
     * @return void 반환값 없음
     */
    public function test_exchange_in_mixed_time_sale_uses_each_line_type(): void
    {
        $this->bootSaleScenario();
        $this->seedClaimReasons();
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED, 3000, null);
        $sale = TimeSale::create([
            'name' => ['ko' => '혼합 세일', 'en' => 'Mixed sale'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addDays(2),
            'is_visible' => true, 'discount_type' => 'rate',
        ]);
        // 줄 방식 → [줄 값, 1개 할인(20,000), 기대 차액]. 정액·세일가 줄에도 세일 방식(정율) 칸을 채워 두어 세일 방식으로 새면 드러난다
        $lines = [
            'fixed' => [['discount_type' => 'fixed', 'discount_amount' => 2000, 'discount_rate' => 50], 2000, 5000],
            'rate' => [['discount_type' => null, 'discount_rate' => 10, 'discount_amount' => 9000], 2000, 4500],
            'price' => [['discount_type' => 'price', 'sale_price' => 16000, 'discount_rate' => 50], 4000, 5000],
        ];
        $options = [];
        $targets = [];
        foreach ($lines as $type => [$row]) {
            [$product, $options[$type]] = $this->scenarioProduct(20000, 'taxable', 0, $policy);
            $targets[$type] = $this->scenarioExtraOption($product, 5000);
            TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id] + $row);
        }
        $order = $this->placeScenarioOrder($this->scenarioInput(array_map(fn ($o) => [$o, 1], array_values($options)), $this->scenarioMember()->id));
        $order = $this->moveOrderTo($order, OrderStatusEnum::DELIVERED);
        $sale->update(['discount_type' => 'fixed']);
        TimeSaleProduct::query()->where('time_sale_id', $sale->id)->update(['discount_type' => 'rate', 'discount_rate' => 1]);
        $rows = $order->options->keyBy('product_option_id');

        foreach ($lines as $type => [, $discount, $expected]) {
            $this->assertEquals($discount, (float) $rows[$options[$type]->id]->timesale_discount_amount, "{$type} 줄 주문 때 할인");
            $preview = app(OrderExchangeService::class)->previewExchange($order->fresh(['options', 'shippings', 'payment']), [[
                'order_option_id' => $rows[$options[$type]->id]->id, 'quantity' => 1, 'new_product_option_id' => $targets[$type]->id,
            ]], 'changed_mind', ClaimChargeMethodEnum::PAY_ON_REQUEST);
            $this->assertEquals($expected, $preview['price_difference'], "{$type} 줄 교환 차액");
        }
    }
}
