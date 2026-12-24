<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Claims;

use App\Extension\HookManager;
use App\Models\User;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\DTO\ClaimCompletionOptions;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\ClaimChargeMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\RefundSourceTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\RefundStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\ReturnStatusEnum;
use Modules\Sirsoft\Ecommerce\Http\Resources\OrderOptionResource;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderRefund;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\ShippingPolicy;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\OrderRefundRequestService;
use Modules\Sirsoft\Ecommerce\Services\OrderReturnService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsClaimFlowOrders;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 같은 상품을 여러 줄로 담은 주문을 실제 주문 생성·취소·반품 경로로 확인한다
 *
 * 줄 금액의 합이 주문 금액과 같은지, 나눠 돌려받은 돈의 합이 낸 돈과 같은지, 쿠폰이 거듭 할인된 채 저장된 과거
 * 주문도 낸 돈을 넘겨 돌려주지 않는지 본다.
 *
 * 시나리오 매니페스트: `tests/scenarios/duplicate-option-lines.yaml`
 */
class DuplicateOptionLineOrderTest extends ModuleTestCase
{
    use BuildsClaimFlowOrders;
    use BuildsSaleDiscountScenarios;

    private ShippingPolicy $policy;

    private User $member;

    /**
     * 통화·사유와 배송비가 없는 배송정책, 회원을 심습니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
        $this->seedClaimReasons();
        $this->member = $this->scenarioMember();
        $this->policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FREE, 0, null);
        $this->policy->countrySettings()->where('country_code', 'KR')->update(['claim_fee_mode' => 'fixed', 'return_fixed_fee' => 0, 'exchange_fixed_fee' => 0]);
        HookManager::addFilter('sirsoft-ecommerce.payment.refund', fn (array $default) => array_merge($default, ['success' => true, 'transaction_id' => 'ORDER-RTXN']));
    }

    /**
     * 같은 옵션을 1개씩 여러 줄로 담은 주문을 만듭니다 — 10% 자동 적용 상품 쿠폰이 걸린다.
     *
     * @param  ProductOption  $option  상품옵션
     * @param  int  $lines  줄 수
     * @return Order 결제완료 주문
     */
    private function couponOrder(ProductOption $option, int $lines): Order
    {
        $this->scenarioCoupon(null, CouponTargetType::PRODUCT_AMOUNT, 'rate', 10, ['issue_method' => CouponIssueMethod::AUTO_APPLY]);

        return $this->placeScenarioOrder($this->scenarioInput(array_fill(0, $lines, [$option, 1]), $this->member->id));
    }

    /**
     * 주문상품 한 줄을 반품해 환불까지 끝냅니다.
     *
     * @param  int  $orderId  주문 ID
     * @param  int  $rowId  주문상품 ID
     * @return float 지금까지 돌려준 합계
     */
    private function returnRow(int $orderId, int $rowId): float
    {
        $returns = app(OrderReturnService::class);
        $refunds = app(OrderRefundRequestService::class);
        $return = $returns->requestReturn(Order::query()->findOrFail($orderId)->load(['options', 'shippings', 'payment']), [
            'items' => [['order_option_id' => $rowId, 'quantity' => 1]],
            'reason_code' => 'changed_mind',
            'charge_method' => ClaimChargeMethodEnum::DEDUCT_FROM_REFUND,
        ]);
        foreach ([ReturnStatusEnum::APPROVED, ReturnStatusEnum::COLLECTION_READY, ReturnStatusEnum::COLLECTING, ReturnStatusEnum::COLLECTED] as $step) {
            $return = $returns->transition($return->fresh(), $step, $this->claimTrackingFor($step));
        }
        $returns->completeReturn($return->fresh(['returnOptions']), $return->returnOptions()->pluck('id')->all(), new ClaimCompletionOptions(restoreStockByItem: [], createRefundRequest: true));
        $refund = OrderRefund::query()->where('refund_source_type', RefundSourceTypeEnum::RETURN->value)->where('refund_source_id', $return->id)->first();
        if ($refund !== null) {
            $refunds->executeRefund($refunds->transition($refund, RefundStatusEnum::APPROVED)->fresh());
        }

        return (float) Order::query()->findOrFail($orderId)->total_refunded_amount;
    }

    /**
     * 3,000원짜리를 두 줄로 담으면 줄마다 3,000원·적립 30원이고, 합이 주문 금액 6,000원·적립 60원과 같다.
     *
     * @scenario case=order_lines_sum_to_order_total
     *
     * @effects order_lines_sum_to_order_total
     *
     * @return void 반환값 없음
     */
    public function test_line_amounts_and_earnings_sum_to_order_total(): void
    {
        $settings = app(EcommerceSettingsService::class);
        $settings->setSetting('mileage.enabled', true);
        $settings->setSetting('mileage.default_earn_rate', 1);
        [, $option] = $this->scenarioProduct(3000, policy: $this->policy);

        $order = $this->placeScenarioOrder($this->scenarioInput([[$option, 1], [$option, 1]], $this->member->id));

        $this->assertEquals([3000, 3000], $order->options->map(fn ($row) => (float) $row->subtotal_price)->all());
        $this->assertEquals([3000, 3000], $order->options->map(fn ($row) => (float) $row->subtotal_paid_amount)->all());
        $this->assertEquals([30, 30], $order->options->map(fn ($row) => (float) $row->subtotal_earned_points_amount)->all());
        $this->assertEquals([6000, 6000, 60], [(float) $order->subtotal_amount, (float) $order->total_paid_amount, (float) $order->total_earned_points_amount]);
    }

    /**
     * 20,000원의 10% 쿠폰을 두 줄에 쓰면 주문 상세의 쿠폰 이름 옆 금액이 줄마다 1,000원이다 — 옵션 합계 2,000원이 아니다.
     *
     * @scenario case=coupon_label_shows_line_share
     *
     * @effects coupon_label_shows_line_share
     *
     * @return void 반환값 없음
     */
    public function test_order_lines_show_their_own_coupon_share(): void
    {
        [, $option] = $this->scenarioProduct(10000, policy: $this->policy);
        $order = $this->couponOrder($option, 2);

        $rows = OrderOptionResource::collection($order->fresh()->options)->resolve(Request::create('/'));

        $this->assertSame([['1,000원'], ['1,000원']], array_map(fn (array $row) => array_column($row['applied_coupons'], 'discount_amount_formatted'), $rows));
        $this->assertEquals([2000, 2000], array_map(fn (array $row) => $row['promotions_applied_snapshot']['coupons'][0]['total_discount'], $rows), '환불 재계산이 쓰는 기록은 그대로 둔다');
    }

    /**
     * 쿠폰을 쓴 두 줄 주문을 한 줄씩 나눠 반품하면 돌려받은 합이 낸 돈과 같다.
     *
     * @scenario case=split_rows_discounted_once
     *
     * @effects split_return_refunds_exactly_what_was_paid
     *
     * @return void 반환값 없음
     */
    public function test_returning_lines_one_by_one_refunds_exactly_what_was_paid(): void
    {
        [, $option] = $this->scenarioProduct(10000, policy: $this->policy);
        $order = $this->moveOrderTo($this->couponOrder($option, 2), OrderStatusEnum::DELIVERED);
        $this->assertEquals(18000, (float) $order->total_paid_amount, '쿠폰은 한 번만 걸린다');
        $rows = $order->options->pluck('id')->all();

        $this->assertEquals(9000, $this->returnRow($order->id, $rows[0]));
        $this->assertEquals(18000, $this->returnRow($order->id, $rows[1]));
    }

    /**
     * 쿠폰이 줄 수만큼 세 번 걸린 채 저장된 과거 주문(21,000원 결제)은 나눠 반품해도 그때 할인대로 계산해 낸 돈까지만 돌려준다.
     *
     * @scenario case=split_rows_discounted_once
     *
     * @effects past_repeated_discount_reproduced, past_repeated_order_never_refunds_more_than_paid
     *
     * @return void 반환값 없음
     */
    public function test_past_repeatedly_discounted_order_never_refunds_more_than_paid(): void
    {
        [, $option] = $this->scenarioProduct(10000, policy: $this->policy);
        $order = $this->couponOrder($option, 3);

        // 과거 주문 모양 — 30,000원의 10% 할인이 줄 수만큼 세 번 기록됐고 그만큼 덜 냈다
        $snapshot = $order->promotions_applied_snapshot;
        $coupon = &$snapshot['product_promotions']['coupons'][0];
        $this->assertCount(1, $coupon['applied_items']);
        $coupon['applied_items'] = array_fill(0, 3, $coupon['applied_items'][0]);
        $coupon['total_discount'] = 9000;
        unset($coupon);
        $order->forceFill([
            'promotions_applied_snapshot' => $snapshot, 'total_amount' => 21000, 'total_paid_amount' => 21000,
            'total_discount_amount' => 9000, 'total_product_coupon_discount_amount' => 9000,
        ])->save();
        $order->payment->forceFill(['paid_amount_base' => 21000, 'paid_amount_local' => 21000])->save();
        foreach ($order->options as $row) {
            $row->forceFill(['subtotal_discount_amount' => 3000, 'coupon_discount_amount' => 3000, 'subtotal_paid_amount' => 7000])->save();
        }
        $order = $this->moveOrderTo($order->fresh(['options', 'shippings', 'payment']), OrderStatusEnum::DELIVERED);
        $rows = $order->options->pluck('id')->all();

        // 남은 두 줄은 그때처럼 두 번 할인된 16,000원 — 한 번만 할인해 18,000원으로 보면 고객이 2,000원을 덜 받는다
        $this->assertEquals(5000, $this->returnRow($order->id, $rows[0]));
        $this->returnRow($order->id, $rows[1]);
        $this->assertEquals(21000, $this->returnRow($order->id, $rows[2]), '다 돌려받아도 낸 돈까지만');
    }
}
