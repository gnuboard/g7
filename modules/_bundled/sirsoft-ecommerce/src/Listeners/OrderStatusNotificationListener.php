<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Extension\HookManager;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Order;

/**
 * 주문 상태전이 알림 매핑 리스너 (A35 / A36 / D9 / D10)
 *
 * 주문 상태를 전이시키는 모든 경로(관리자 단건/일괄 수정, 옵션 동기화, 사용자 구매확정)가
 * 단일 전이 훅 `sirsoft-ecommerce.order.after_status_change` 를 발화하면, 이 리스너가
 * 현재 상태 → 구체 알림 훅으로 매핑 발화한다. 전이 상태가 추가되면 매핑 한 곳만 수정하면 된다.
 *
 * 옵션 레벨의 동일 패턴(order_option.after_status_change → MileageTransactionListener)을
 * 주문 레벨로 올린 것이다. `order.after_*`(마침표) 알림 훅은 알림 추출 필터만 구독하는
 * 순수 알림 훅이므로, 관리자 경로에서 발화시켜도 마일리지/재고 이중실행 위험이 없다.
 *
 * 결제완료(PAYMENT_COMPLETE)는 completePayment/finalizeZeroAmountPayment 가 이미
 * `order.after_confirm` 을 직접 발화한다. 그 경로도 상태 전이 훅을 내지만(1.4.2) 4번째 인자 `['notified' => true]` 를
 * 실어 보내므로 이 리스너는 건너뛴다 — 결제완료 경로는 notified 표시로 이중 알림을 막는다.
 */
class OrderStatusNotificationListener implements HookListenerInterface
{
    /**
     * 구독할 훅 목록 반환
     *
     * @return array<string, array{method: string, priority: int}> 훅 매핑
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'sirsoft-ecommerce.order.after_status_change' => ['method' => 'handleStatusChange', 'priority' => 10],
        ];
    }

    /**
     * 기본 핸들러 (getSubscribedHooks 의 method 매핑 사용)
     *
     * @param  mixed  ...$args  훅 인수
     * @return void 반환값 없음
     */
    public function handle(...$args): void
    {
        // method 매핑(handleStatusChange)을 사용하므로 직접 호출되지 않음
    }

    /**
     * 주문 상태전이 → 구체 알림 훅 매핑 발화.
     *
     * 큐 지연 안전성(N1): 이 리스너는 HookListenerInterface 자동발견으로 큐 디스패치된다
     * (DispatchHookListenerJob). 큐 워커가 잡 실행 시점에 $order 를 PK 로 DB 재조회하므로
     * (HookArgumentSerializer), 큐 적체 지연 중 주문이 또 전이되면 $order->order_status 가
     * "현재값"으로 읽혀 엉뚱한 알림 훅이 발화된다. 따라서 매핑 기준은 재로드된 모델 상태가 아니라
     * 발화 측이 전이 시점에 캡처해 넘긴 $targetStatus(직렬화 안전 스칼라)를 사용한다.
     * $targetStatus 가 null 인 레거시 호출은 모델 상태로 폴백한다.
     *
     * @param  Order  $order  전이된 주문 (데이터 추출용 — 재로드될 수 있음)
     * @param  string|null  $previousStatus  전이 전 order_status 값 (미전이 판정용)
     * @param  string|null  $targetStatus  전이 시점에 캡처한 목표 order_status 값 (알림 매핑 기준)
     * @param  array<string, mixed>  $context  발화 문맥 — `notified: true` 면 발화 측이 알림을 이미 냈다(1.4.2)
     * @return void 반환값 없음
     */
    public function handleStatusChange(Order $order, ?string $previousStatus = null, ?string $targetStatus = null, array $context = []): void
    {
        // 결제완료 경로(PG·무통장·0원)는 after_confirm 을 직접 냈다 — 다시 매핑하면 같은 알림이 두 번 간다
        if (($context['notified'] ?? false) === true) {
            return;
        }

        // 알림 매핑 기준은 전이 시점 목표 상태(스칼라). 큐 재로드된 모델 상태가 아님 (N1).
        $current = $targetStatus ?? $order->order_status?->value;

        // 동일 상태(미전이) 재호출 시 미발화 — 중복 알림 방지
        if ($current === null || $current === $previousStatus) {
            return;
        }

        // 현재 상태 → 구체 알림 훅 매핑 (전이 상태 추가 시 이 한 곳만 수정)
        $hook = match ($current) {
            OrderStatusEnum::PAYMENT_COMPLETE->value => 'sirsoft-ecommerce.order.after_confirm',   // D9 — 결제완료 알림(order_confirmed)
            OrderStatusEnum::SHIPPING->value => 'sirsoft-ecommerce.order.after_ship',               // order_shipped
            OrderStatusEnum::DELIVERED->value => 'sirsoft-ecommerce.order.after_deliver',           // D3 신설 order_delivered
            OrderStatusEnum::CONFIRMED->value => 'sirsoft-ecommerce.order.after_complete',          // A36 order_completed
            default => null,
        };

        if ($hook === null) {
            return;
        }

        // 구매확정 알림에 확정 주체를 싣는다 — 자동 확정이면 고객용 order_completed 를 건너뛰고
        // order_auto_confirmed 가 대신 간다. 운영자용은 confirm_source 문구를 함께 받는다.
        if ($hook === 'sirsoft-ecommerce.order.after_complete' && isset($context['confirm_source'])) {
            $source = (string) $context['confirm_source'];
            HookManager::doAction($hook, $order, ['auto' => $source === 'auto', 'confirm_source' => $source]);

            return;
        }

        HookManager::doAction($hook, $order);
    }
}
