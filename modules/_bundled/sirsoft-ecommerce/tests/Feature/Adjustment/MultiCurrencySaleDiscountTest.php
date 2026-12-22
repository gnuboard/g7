<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Adjustment;

use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Services\CurrencyConversionService;
use Modules\Sirsoft\Ecommerce\Services\OrderCancellationService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\CalcInvariantAssertions;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * USD 결제 주문의 판매가 할인 검사 — 주문 저장 mc 칸·부분취소 환불 mc 가 주문 당시 환율로 맞고,
 * 환율이 바뀌어도 그대로다.
 */
class MultiCurrencySaleDiscountTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;
    use CalcInvariantAssertions;

    /**
     * 등급·통화(USD 0.75/1,000원)·적립금 정책을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
    }

    /**
     * USD 로 결제한 판매가 할인 주문의 mc 칸·부분취소 환불 mc 가 주문 당시 환율(0.75)로 계산되고, 환율을 1.5 로 바꾼 뒤에도
     * 저장 칸과 환불 미리보기가 그대로인지 확인한다.
     *
     * @scenario case=usd_order_sale_discount_uses_order_time_rate
     *
     * @effects usd_order_sale_discount_uses_order_time_rate
     *
     * @return void 반환값 없음
     */
    public function test_usd_order_uses_order_time_rate_even_after_rate_change(): void
    {
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED, 3000, null);
        [$p1, $o1] = $this->scenarioProduct(23000, 'taxable', 0, $policy);
        [$p2, $o2] = $this->scenarioProduct(17500, 'tax_free', 0, $policy);
        $member = $this->scenarioMember();
        $this->applySaleKind('timesale_grade', [$p1]);
        $this->applySaleKind('grade_rate', [$p2]);
        request()->headers->set('X-Currency', 'USD');

        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 2], [$o2, 1]], $member->id));

        $this->assertSame('USD', $order->currency_snapshot['order_currency'] ?? $order->currency);
        $this->assertEquals(0.75, (float) $order->currency_snapshot['exchange_rates']['USD']['rate']);
        $ts = $order->options->firstWhere('product_option_id', $o1->id);
        // 9,200 + 5% 1,840 = 11,040원 → $8.28
        $this->assertEquals(11040, (float) $ts->timesale_discount_amount);
        $this->assertEquals(8.28, (float) $ts->mc_timesale_discount_amount['USD']);
        $this->assertStoredOrderInvariants($order, 'usd|placed');
        $cancel = [['order_option_id' => $ts->id, 'cancel_quantity' => 1]];
        $before = app(OrderCancellationService::class)->previewRefund($order->fresh(['options', 'shippings', 'payment']), $cancel);
        $expectedUsd = app(CurrencyConversionService::class)->convertToMultiCurrencyWithSnapshot((int) round($before->refundAmount), $order->currency_snapshot)['USD'];
        $this->assertEquals($expectedUsd, $before->mcRefundAmount['USD'] ?? null, '환불 mc = 주문 당시 환율');

        // 환율 변경
        $this->setScenarioCurrencies(1.5, 200.0);
        $after = app(OrderCancellationService::class)->previewRefund($order->fresh(['options', 'shippings', 'payment']), $cancel);

        $this->assertEquals($before->refundAmount, $after->refundAmount, '환율이 바뀌어도 환불액(기준 통화) 그대로');
        $this->assertEquals($before->mcRefundAmount, $after->mcRefundAmount, '환율이 바뀌어도 환불 mc 그대로');
        $this->assertEquals(8.28, (float) $order->fresh('options')->options->firstWhere('product_option_id', $o1->id)->mc_timesale_discount_amount['USD']);
        $this->assertStoredOrderInvariants($order->fresh('options'), 'usd|rate_changed');

        $this->cancelScenarioLines($order, $cancel);
        $this->assertStoredOrderInvariants($order->fresh('options'), 'usd|cancelled');
    }
}
