<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Contracts;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\Data\RetryRestoreRequest;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\Exceptions\InvalidPaymentTransition;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentLifecycle;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderOptionFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderPaymentFactory;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueRecordStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\DiscountUsage;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Services\OrderProcessingService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 결제 실패 쿠폰 복원과 재결제 복구 재사용 테스트 (1.4.2)
 *
 * 결제 실패는 정식 취소를 거치지 않아 주문에 쓴 쿠폰이 「사용됨」으로 고착됐다. 이제 실패 처리에서 쿠폰을 「사용 가능」으로 돌려주고,
 * 재결제 복구 때 같은 트랜잭션에서 다시 사용 처리한다. 다시 쓸 수 없으면(만료·회수·다른 주문 사용) 복구 자체를 막는다
 * (`coupon_unavailable`).
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/payment-failure-coupon-retry.yaml
 */
class PaymentFailureCouponRetryTest extends ModuleTestCase
{
    /**
     * 쿠폰을 쓴 주문을 결제 대기로 만들고 결제 실패·창 닫힘까지 처리합니다(재결제 복구 대상 상태).
     *
     * @param  CouponIssue  $issue  주문에 쓴 쿠폰 발급
     * @return Order 결제 실패로 취소된 주문
     */
    private function failedOrderWithCoupon(CouponIssue $issue): Order
    {
        $order = OrderFactory::new()->create([
            'order_status' => OrderStatusEnum::PENDING_ORDER,
            'paid_at' => null,
            'promotions_applied_snapshot' => ['coupon_issue_ids' => [$issue->id]],
        ]);
        OrderOptionFactory::new()->forOrder($order)->create(['option_status' => OrderStatusEnum::PENDING_ORDER, 'cancelled_quantity' => 0]);
        OrderPaymentFactory::new()->forOrder($order)->create([
            'pg_provider' => 'nhnkcp',
            'payment_status' => PaymentStatusEnum::READY,
            'paid_at' => null,
            'cancelled_at' => null,
            'cancelled_amount' => 0,
            'mc_cancelled_amount' => null,
        ]);
        $issue->update(['status' => CouponIssueRecordStatus::USED, 'used_at' => now(), 'order_id' => $order->id]);

        $service = app(OrderProcessingService::class);
        $order = $service->failPayment($order->fresh(['payment']), 'USER_CANCEL', '결제창 닫힘');

        return $service->recordPaymentCancellation($order->fresh(['payment']), 'USER_CANCEL', '닫힘 사유');
    }

    /**
     * 쿠폰 발급을 만듭니다(사용 가능).
     *
     * @return CouponIssue 쿠폰 발급
     */
    private function makeIssue(): CouponIssue
    {
        $coupon = Coupon::create([
            'name' => ['ko' => '테스트 쿠폰', 'en' => 'Test coupon'],
            'description' => ['ko' => '테스트', 'en' => 'Test'],
            'target_type' => CouponTargetType::ORDER_AMOUNT,
            'discount_type' => CouponDiscountType::FIXED,
            'discount_value' => 1000,
            'discount_max_amount' => null,
            'min_order_amount' => 0,
            'target_scope' => CouponTargetScope::ALL,
            'is_combinable' => true,
            'valid_from' => now()->subDay(),
            'valid_to' => now()->addDays(30),
        ]);

        return CouponIssue::create([
            'coupon_id' => $coupon->id,
            'user_id' => User::factory()->create()->id,
            'coupon_code' => 'PF'.uniqid(),
            'status' => CouponIssueRecordStatus::AVAILABLE,
            'issued_at' => now(),
            'expired_at' => now()->addDays(30),
        ]);
    }

    /**
     * 결제 실패 → 쿠폰 사용 가능, 재결제 복구 → 다시 이 주문의 사용됨.
     *
     * @scenario case=fail_then_retry
     *
     * @effects failed_payment_returns_coupon_and_retry_reuses_it
     *
     * @return void 반환값 없음
     */
    public function test_failure_returns_coupon_and_retry_reuses_it(): void
    {
        $issue = $this->makeIssue();
        $order = $this->failedOrderWithCoupon($issue);

        $this->assertSame(CouponIssueRecordStatus::AVAILABLE, $issue->fresh()->status, '결제 실패는 쿠폰을 돌려준다');

        $result = app(PaymentLifecycle::class)->restoreForRetry($order->order_number, 'nhnkcp', new RetryRestoreRequest('nhnkcp', null, true, true));

        $this->assertTrue($result->restored);
        $issue->refresh();
        $this->assertSame(CouponIssueRecordStatus::USED, $issue->status, '재결제 복구는 쿠폰을 다시 사용 처리한다');
        $this->assertSame((int) $order->id, (int) $issue->order_id);
    }

    /**
     * 실패 뒤 쿠폰이 만료되면 재결제 복구를 막는다(coupon_unavailable) — 주문은 그대로 취소 상태다.
     *
     * @scenario case=coupon_expired_blocks_retry
     *
     * @effects retry_blocked_when_coupon_unusable
     *
     * @return void 반환값 없음
     */
    public function test_retry_blocked_when_coupon_expired(): void
    {
        $issue = $this->makeIssue();
        $order = $this->failedOrderWithCoupon($issue);
        $issue->update(['status' => CouponIssueRecordStatus::EXPIRED]);

        try {
            app(PaymentLifecycle::class)->restoreForRetry($order->order_number, 'nhnkcp', new RetryRestoreRequest('nhnkcp', null, true, true));
            $this->fail('만료 쿠폰인데 복구가 통과했다');
        } catch (InvalidPaymentTransition $e) {
            $this->assertSame(InvalidPaymentTransition::COUPON_UNAVAILABLE, $e->reason);
            $this->assertStringNotContainsString('coupon_unavailable', $e->getMessage(), '문구에는 사람이 읽는 사유');
        }

        $this->assertSame(OrderStatusEnum::CANCELLED, $order->fresh()->order_status);
    }

    /**
     * 상태는 「사용 가능」이지만 유효기간이 지난 쿠폰도 재결제 복구를 막는다 — 만료는 날짜로 판정하고
     * 상태를 EXPIRED 로 바꾸는 배치는 없어서, 실제 만료는 늘 이 모양이다. 쿠폰은 사용 처리되지 않는다.
     *
     * @scenario case=coupon_expired_blocks_retry
     *
     * @effects retry_blocked_when_coupon_unusable
     *
     * @return void 반환값 없음
     */
    public function test_retry_blocked_when_coupon_validity_date_passed(): void
    {
        $issue = $this->makeIssue();
        $order = $this->failedOrderWithCoupon($issue);
        $this->assertSame(CouponIssueRecordStatus::AVAILABLE, $issue->fresh()->status);
        $issue->update(['expired_at' => now()->subMinute()]);

        try {
            app(PaymentLifecycle::class)->restoreForRetry($order->order_number, 'nhnkcp', new RetryRestoreRequest('nhnkcp', null, true, true));
            $this->fail('유효기간이 지난 쿠폰인데 복구가 통과했다');
        } catch (InvalidPaymentTransition $e) {
            $this->assertSame(InvalidPaymentTransition::COUPON_UNAVAILABLE, $e->reason);
        }

        $this->assertSame(OrderStatusEnum::CANCELLED, $order->fresh()->order_status);
        $this->assertSame(CouponIssueRecordStatus::AVAILABLE, $issue->fresh()->status, '막힌 복구는 쿠폰을 쓰지 않는다');
    }

    /**
     * 1.4.2 전에 실패해 쿠폰이 이 주문의 「사용됨」으로 남은 주문은 그대로 복구된다(막지 않는다).
     *
     * @scenario case=legacy_used_by_same_order
     *
     * @effects retry_allows_legacy_coupon_still_used_by_same_order
     *
     * @return void 반환값 없음
     */
    public function test_legacy_failed_order_with_coupon_still_used_is_restorable(): void
    {
        $issue = $this->makeIssue();
        $order = $this->failedOrderWithCoupon($issue);
        // 옛 동작 재현 — 실패 처리가 쿠폰을 돌려주지 않았다
        $issue->update(['status' => CouponIssueRecordStatus::USED, 'order_id' => $order->id]);

        $result = app(PaymentLifecycle::class)->restoreForRetry($order->order_number, 'nhnkcp', new RetryRestoreRequest('nhnkcp', null, true, true));

        $this->assertTrue($result->restored);
        $this->assertSame(CouponIssueRecordStatus::USED, $issue->fresh()->status);
    }

    /**
     * 결제 실패(결제창 닫힘)가 주문 때 잡은 판매가 할인 원장(한정 수량)을 풀고, 재결제 복구가 한도 안에서 다시 잡는다.
     * 결제 실패 주문은 이미 취소라 결제대기 자동취소가 집지 않으므로 여기서 풀지 않으면 한정 수량이 영구히 쓴 것으로 남는다.
     *
     * @scenario case=fail_releases_sale_ledger
     *
     * @effects failed_payment_releases_sale_ledger_and_retry_retakes_it
     *
     * @return void 반환값 없음
     */
    public function test_failure_releases_sale_ledger_and_retry_retakes_it(): void
    {
        $issue = $this->makeIssue();
        $order = OrderFactory::new()->create([
            'order_status' => OrderStatusEnum::PENDING_ORDER,
            'paid_at' => null,
            'promotions_applied_snapshot' => ['coupon_issue_ids' => [$issue->id]],
        ]);
        $row = OrderOptionFactory::new()->forOrder($order)->create(['option_status' => OrderStatusEnum::PENDING_ORDER, 'cancelled_quantity' => 0, 'quantity' => 1]);
        OrderPaymentFactory::new()->forOrder($order)->create([
            'pg_provider' => 'nhnkcp', 'payment_status' => PaymentStatusEnum::READY, 'paid_at' => null,
            'cancelled_at' => null, 'cancelled_amount' => 0, 'mc_cancelled_amount' => null,
        ]);
        $issue->update(['status' => CouponIssueRecordStatus::USED, 'used_at' => now(), 'order_id' => $order->id]);
        $sale = TimeSale::create([
            'name' => ['ko' => '타임세일', 'en' => 'Time sale'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addDay(),
            'is_visible' => true, 'quota_mode' => 'limited',
        ]);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $row->product_id, 'sale_price' => 5000, 'quota' => 1]);
        DiscountUsage::create([
            'kind' => 'timesale_quota', 'rule_type' => 'timesale', 'rule_id' => $sale->id, 'product_id' => $row->product_id,
            'user_id' => $order->user_id, 'guest_key' => $order->user_id === null ? 'g' : null, 'order_id' => $order->id,
            'order_option_id' => $row->id, 'quantity' => 1, 'amount' => 0, 'status' => 'active',
        ]);

        $service = app(OrderProcessingService::class);
        $order = $service->failPayment($order->fresh(['payment']), 'USER_CANCEL', '결제창 닫힘');
        $order = $service->recordPaymentCancellation($order->fresh(['payment']), 'USER_CANCEL', '닫힘 사유');

        $this->assertSame('released', DiscountUsage::where('order_id', $order->id)->value('status'), '결제 실패는 원장을 푼다');

        $result = app(PaymentLifecycle::class)->restoreForRetry($order->order_number, 'nhnkcp', new RetryRestoreRequest('nhnkcp', null, true, true));

        $this->assertTrue($result->restored);
        $this->assertSame('active', DiscountUsage::where('order_id', $order->id)->value('status'), '재결제 복구는 한도가 남으면 원장을 다시 잡는다');
        $this->assertSame(1, (int) DiscountUsage::where('rule_id', $sale->id)->where('status', 'active')->sum('quantity'), '한정 수량을 넘지 않는다');
    }

    /**
     * 결제 실패가 한정 수량을 푼 사이 다른 주문이 그 수량을 가져가 한도가 모자라면 재결제 복구를 막는다(6차
     * 부채 「재결제 복구 때 한도 부족」을 결함으로 올림). 할인가로 다시 결제되지 않고, 고객에게는 일반가 재주문 안내가 간다.
     * 주문은 취소 그대로, 원장은 풀린 그대로, 다른 주문의 원장은 손대지 않는다.
     *
     * @scenario case=retry_blocked_when_sale_limit_exhausted
     *
     * @effects retry_blocked_when_sale_limit_exhausted
     *
     * @return void 반환값 없음
     */
    public function test_retry_blocked_when_sale_limit_exhausted(): void
    {
        $order = OrderFactory::new()->create([
            'order_status' => OrderStatusEnum::PENDING_ORDER,
            'paid_at' => null,
        ]);
        $row = OrderOptionFactory::new()->forOrder($order)->create(['option_status' => OrderStatusEnum::PENDING_ORDER, 'cancelled_quantity' => 0, 'quantity' => 1]);
        OrderPaymentFactory::new()->forOrder($order)->create([
            'pg_provider' => 'nhnkcp', 'payment_status' => PaymentStatusEnum::READY, 'paid_at' => null,
            'cancelled_at' => null, 'cancelled_amount' => 0, 'mc_cancelled_amount' => null,
        ]);
        $sale = TimeSale::create([
            'name' => ['ko' => '타임세일', 'en' => 'Time sale'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addDay(),
            'is_visible' => true, 'quota_mode' => 'limited',
        ]);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $row->product_id, 'sale_price' => 5000, 'quota' => 1]);
        DiscountUsage::create([
            'kind' => 'timesale_quota', 'rule_type' => 'timesale', 'rule_id' => $sale->id, 'product_id' => $row->product_id,
            'user_id' => $order->user_id, 'guest_key' => $order->user_id === null ? 'g' : null, 'order_id' => $order->id,
            'order_option_id' => $row->id, 'quantity' => 1, 'amount' => 0, 'status' => 'active',
        ]);

        $service = app(OrderProcessingService::class);
        $order = $service->failPayment($order->fresh(['payment']), 'USER_CANCEL', '결제창 닫힘');
        $order = $service->recordPaymentCancellation($order->fresh(['payment']), 'USER_CANCEL', '닫힘 사유');

        // 풀린 사이 다른 주문이 남은 한정 수량 1개를 가져갔다
        $other = OrderFactory::new()->create();
        DiscountUsage::create([
            'kind' => 'timesale_quota', 'rule_type' => 'timesale', 'rule_id' => $sale->id, 'product_id' => $row->product_id,
            'user_id' => null, 'guest_key' => 'other', 'order_id' => $other->id,
            'order_option_id' => null, 'quantity' => 1, 'amount' => 0, 'status' => 'active',
        ]);

        try {
            app(PaymentLifecycle::class)->restoreForRetry($order->order_number, 'nhnkcp', new RetryRestoreRequest('nhnkcp', null, true, true));
            $this->fail('한정 수량이 소진됐는데 재결제 복구가 통과했다');
        } catch (InvalidPaymentTransition $e) {
            $this->assertSame(InvalidPaymentTransition::DISCOUNT_LIMIT_EXHAUSTED, $e->reason);
            $this->assertNotNull($e->customerMessage(), '고객에게 보일 안내 문구가 있다');
            $this->assertStringNotContainsString('customer_messages', (string) $e->customerMessage(), '번역된 안내 문구');
        }

        $this->assertSame(OrderStatusEnum::CANCELLED, $order->fresh()->order_status, '주문은 취소 그대로');
        $this->assertSame('released', DiscountUsage::where('order_id', $order->id)->value('status'), '원장은 풀린 그대로');
        $this->assertSame(1, (int) DiscountUsage::where('rule_id', $sale->id)->where('status', 'active')->sum('quantity'), '한정 수량을 넘지 않는다');
    }
}
