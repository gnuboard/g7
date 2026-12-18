<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Services\SellerOrderNotifier;

/**
 * 새 주문 판매자 알림 리스너
 *
 * 관리자 신규주문 알림과 같은 시점(무통장은 주문 때, PG 는 결제완료 때)에 그 주문의 판매자들에게 알림 훅을 발화한다.
 * 큐로 돈다(기본) — 주문을 막지 않는다.
 *
 * @since 1.4.3
 */
class NotifySellersOnNewOrderListener implements HookListenerInterface
{
    /**
     * @param  SellerOrderNotifier  $notifier  판매자 주문 알림 발화기
     */
    public function __construct(
        protected SellerOrderNotifier $notifier,
    ) {}

    /**
     * 구독할 훅 목록 반환
     *
     * @return array<string, array{method: string, priority: int}> 훅 매핑
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'sirsoft-ecommerce.order.after_admin_notify' => ['method' => 'handleNewOrder', 'priority' => 30],
        ];
    }

    /**
     * 기본 핸들러 (method 매핑 사용 — 직접 호출되지 않음)
     *
     * @param  mixed  ...$args  훅 인수
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * 새 주문의 판매자들에게 알립니다. 실패해도 주문과 관리자 알림에 영향을 주지 않는다.
     *
     * @param  mixed  $order  새 주문
     * @return void 반환값 없음
     */
    public function handleNewOrder(mixed $order = null): void
    {
        if (! $order instanceof Order) {
            return;
        }

        try {
            $this->notifier->notify($order);
        } catch (\Throwable $e) {
            Log::warning('판매자 주문 알림 발화 실패', ['order_id' => $order->id, 'message' => $e->getMessage()]);
        }
    }
}
