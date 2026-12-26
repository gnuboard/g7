<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Claims;

use App\Extension\HookManager;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\DTO\CancellationAdjustment;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\ClaimChargeMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Http\Resources\ClaimItemResource;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderCancelOption;
use Modules\Sirsoft\Ecommerce\Models\OrderRefundOption;
use Modules\Sirsoft\Ecommerce\Models\ProductAdditionalOption;
use Modules\Sirsoft\Ecommerce\Services\OrderAdjustmentService;
use Modules\Sirsoft\Ecommerce\Services\OrderReturnService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsClaimFlowOrders;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 취소·반품 신청 상세의 상품 금액은 추가옵션을 포함한다
 *
 * 2,000원 상품에 +3,000원·+5,000원 추가옵션을 붙인 두 줄을 실제 주문·취소·반품 경로로 만든다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/claim-item-additional-option-amount.yaml
 */
class ClaimItemAdditionalOptionAmountTest extends ModuleTestCase
{
    use BuildsClaimFlowOrders;
    use BuildsSaleDiscountScenarios;

    /**
     * 통화·사유를 심고 주문 환불을 성공으로 대신합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
        $this->seedClaimReasons();
        HookManager::addFilter('sirsoft-ecommerce.payment.refund', fn (array $default) => array_merge($default, ['success' => true, 'transaction_id' => 'ORDER-RTXN']));
    }

    /**
     * 추가옵션 값이 다른 두 줄 주문을 만듭니다.
     *
     * @param  int  $quantity  줄마다 수량
     * @return Order 결제완료 주문 (배송비 없음)
     */
    private function order(int $quantity = 1): Order
    {
        [$product, $option] = $this->scenarioProduct(2000, policy: $this->scenarioShippingPolicy(ChargePolicyEnum::FREE, 0, null));
        $group = ProductAdditionalOption::create(['product_id' => $product->id, 'name' => ['ko' => '추가', 'en' => 'Extra'], 'is_required' => false, 'sort_order' => 0]);
        $input = $this->scenarioInput([[$option, $quantity], [$option, $quantity]], $this->scenarioMember()->id);
        foreach ([3000, 5000] as $line => $price) {
            $value = $group->values()->create(['name' => ['ko' => "추가{$line}", 'en' => "Extra{$line}"], 'price_adjustment' => $price, 'is_default' => false, 'is_active' => true, 'sort_order' => $line]);
            $input->items[$line]->additionalOptionSelections = [['additional_option_id' => $group->id, 'value_id' => $value->id]];
        }

        return $this->moveOrderTo($this->placeScenarioOrder($input), OrderStatusEnum::PAYMENT_COMPLETE);
    }

    /**
     * 신청 상품 행을 화면 응답으로 바꿉니다.
     *
     * @param  iterable<int, mixed>  $rows  신청 상품 행
     * @return array<int, array<string, mixed>> 응답 행
     */
    private function resolved(iterable $rows): array
    {
        return array_map(fn ($row) => (new ClaimItemResource($row->load('orderOption.order')))->resolve(Request::create('/')), collect($rows)->all());
    }

    /**
     * 두 줄을 모두 취소하면 취소·환불 행의 단가가 5,000원·7,000원이고, 소계 합이 환불액과 같으며, 보조 통화도 같은 금액이다.
     *
     * @scenario case=cancel_rows_include_additional_option
     *
     * @effects cancel_and_refund_rows_include_additional_option, refund_total_unchanged, secondary_currency_matches_base_amount
     *
     * @return void 반환값 없음
     */
    public function test_cancel_and_refund_rows_include_additional_option(): void
    {
        $order = $this->order(2);
        $preview = $this->cancelScenarioLines($order, $order->options->map(fn ($row) => ['order_option_id' => $row->id, 'cancel_quantity' => 2])->all());

        $this->assertEquals([10000, 14000], array_column($preview->adjustedItems, 'cancel_amount'));
        $this->assertEquals(24000, (float) $preview->refundAmount);
        foreach ([OrderCancelOption::class, OrderRefundOption::class] as $model) {
            $rows = $model::query()->whereIn('order_option_id', $order->options->pluck('id'))->orderBy('order_option_id')->get();
            $this->assertEquals([5000, 7000], $rows->map(fn ($row) => (float) $row->unit_price)->all(), $model);
            $this->assertEquals([10000, 14000], $rows->map(fn ($row) => (float) $row->subtotal_amount)->all(), $model);
            foreach ($this->resolved($rows) as $i => $row) {
                $this->assertEquals([5000, 7000][$i], $row['mc_unit_price']['KRW']['amount'], $model);
                $this->assertEquals([10000, 14000][$i], $row['mc_subtotal_amount']['KRW']['amount'], $model);
                $this->assertEquals([3.75, 5.25][$i], $row['mc_unit_price']['USD']['amount'], $model);
            }
        }
    }

    /**
     * 한 줄만 취소하는 미리보기도 추가옵션을 포함한 금액을 적는다.
     *
     * @scenario case=cancel_rows_include_additional_option
     *
     * @effects cancel_and_refund_rows_include_additional_option
     *
     * @return void 반환값 없음
     */
    public function test_partial_cancel_ledger_includes_additional_option(): void
    {
        $order = $this->order(2);
        $result = app(OrderAdjustmentService::class)->calculate(
            $order->fresh(['options', 'shippings', 'payment']),
            CancellationAdjustment::fromArray([['order_option_id' => $order->options[1]->id, 'cancel_quantity' => 1]]),
        );

        $this->assertEquals([7000], array_column($result->adjustedItems, 'cancel_amount'));
        $this->assertEquals(7000, $result->getTotalRefundAmount());
    }

    /**
     * 반품 신청 행도 추가옵션을 포함한 단가를 적는다.
     *
     * @scenario case=return_rows_include_additional_option
     *
     * @effects return_rows_include_additional_option
     *
     * @return void 반환값 없음
     */
    public function test_return_rows_include_additional_option(): void
    {
        $order = $this->moveOrderTo($this->order(), OrderStatusEnum::DELIVERED);
        $return = app(OrderReturnService::class)->requestReturn($order->load(['options', 'shippings', 'payment']), [
            'items' => $order->options->map(fn ($row) => ['order_option_id' => $row->id, 'quantity' => 1])->all(),
            'reason_code' => 'changed_mind',
            'charge_method' => ClaimChargeMethodEnum::DEDUCT_FROM_REFUND,
        ]);

        $rows = $this->resolved($return->returnOptions()->orderBy('order_option_id')->get());

        $this->assertEquals([5000, 7000], array_column($rows, 'unit_price'));
        $this->assertEquals([5000, 7000], array_map(fn (array $row) => $row['mc_unit_price']['KRW']['amount'], $rows));
    }

    /**
     * 차액을 돌려준 교환품은 저장된 추가옵션이 아니라 회계 금액으로 센다.
     *
     * @scenario case=exchanged_item_uses_accounting_additional_option
     *
     * @effects exchanged_item_uses_accounting_additional_option
     *
     * @return void 반환값 없음
     */
    public function test_accounting_amount_wins_over_stored_additional_option(): void
    {
        $row = $this->order()->options[0];
        $service = app(OrderAdjustmentService::class);
        $total = new \ReflectionMethod($service, 'ledgerUnitTotal');

        $this->assertEquals(5000, $total->invoke($service, $row, []));
        $this->assertEquals(2500, $total->invoke($service, $row, [$row->id => ['unit_price' => 1500.0, 'additional_options_total' => 1000.0]]));
    }

    /**
     * 추가옵션을 빼고 접수된 과거 행은 저장된 단가와 같은 보조 통화를 보인다.
     *
     * @scenario case=rows_filed_before_keep_their_amount
     *
     * @effects rows_filed_before_keep_their_amount
     *
     * @return void 반환값 없음
     */
    public function test_rows_filed_before_keep_their_amount(): void
    {
        $order = $this->order();
        $this->cancelScenarioLines($order, $order->options->map(fn ($row) => ['order_option_id' => $row->id, 'cancel_quantity' => 1])->all());
        $row = OrderCancelOption::query()->where('order_option_id', $order->options[0]->id)->firstOrFail();
        $row->forceFill(['unit_price' => 2000, 'subtotal_amount' => 2000])->save();

        [$resolved] = $this->resolved([$row]);

        $this->assertEquals([2000, 2000], [$resolved['unit_price'], $resolved['mc_unit_price']['KRW']['amount']]);
    }
}
