<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\DTO\ConfirmContext;
use Modules\Sirsoft\Ecommerce\Enums\ConfirmSource;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Exceptions\OrderOptionNotConfirmableException;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderShippingRepositoryInterface;

/**
 * 구매확정 단일 경로.
 *
 * 고객·비회원 확정(`OrderService::confirmOption()` 위임)과 자동 구매확정 명령이 같은 본문을 탄다: 재검증 →
 * `before_confirm` → 상태·`confirmed_at`·`confirm_source` → 주문 헤더 동기화 → `after_confirm`(네 번째 인자 문맥) →
 * 커밋 뒤 `after_purchase_confirmed`. 관리자 상품 단위·주문 단위 확정은 `OrderOptionService::changeStatusWithQuantity()` 가
 * 같은 훅을 낸다.
 */
class PurchaseConfirmationService
{
    /**
     * 주문상품 하나를 구매확정합니다.
     *
     * @param  Order  $order  주문
     * @param  OrderOption  $option  주문상품
     * @param  ConfirmContext  $context  확정 문맥
     * @param  bool  $ownTransaction  자체 트랜잭션을 여는가 (자동 확정은 주문 단위 트랜잭션 안에서 부른다)
     * @return OrderOption 확정된 주문상품
     *
     * @throws OrderOptionNotConfirmableException 이미 확정했거나 확정할 수 없는 상태
     */
    public function confirm(Order $order, OrderOption $option, ConfirmContext $context, bool $ownTransaction = true): OrderOption
    {
        // 상태 게이트를 서비스 자체에 내장한다 — 호출자(회원 FormRequest / 비회원 컨트롤러 / 자동 확정 / 훅)와
        // 무관하게 동일 강도로 강제한다.
        if ($option->option_status === OrderStatusEnum::CONFIRMED) {
            throw new OrderOptionNotConfirmableException('order_option_already_confirmed');
        }

        // 자동 확정은 배송완료 행만 대상이다(명령이 고른다) — 고객 확정 가능 상태 설정과 무관
        $confirmableStatuses = $context->source === ConfirmSource::AUTO
            ? [OrderStatusEnum::DELIVERED->value]
            : module_setting('sirsoft-ecommerce', 'order_settings.confirmable_statuses', ['shipping', 'delivered']);

        if (! in_array($option->option_status->value, (array) $confirmableStatuses, true)) {
            throw new OrderOptionNotConfirmableException('order_option_not_confirmable');
        }

        $previousStatus = $order->order_status?->value;
        $purchaseConfirmed = false;

        // 변경 전 상품 속성 — 구매확정 줄의 "변경 전 → 변경 후" 표가 읽는 근거다(§7-1 D).
        $confirmSnapshot = $option->toArray();

        $body = function () use ($order, $option, $previousStatus, $confirmSnapshot, $context, &$purchaseConfirmed) {
            HookManager::doAction('sirsoft-ecommerce.order-option.before_confirm', $order, $option);

            $option->update([
                'option_status' => OrderStatusEnum::CONFIRMED,
                'confirmed_at' => now(),
                'confirm_source' => $context->source->value,
            ]);

            // 배송 기록도 배송완료로 올린다 — 관리자 일괄 변경과 같은 대응표·같은 시각(확정 시각). 배송중에서
            // 바로 확정한 상품이 회원 주문 상세 「배송 현황」 에 배송중으로 남지 않게 한다. 이미 찍힌 완료 시각은 저장소가 덮지 않는다.
            $shippingState = app(OrderOptionService::class)->shippingRecordStateFor(OrderStatusEnum::CONFIRMED);
            if ($shippingState !== []) {
                app(OrderShippingRepositoryInterface::class)->updateProgressByOrderOptionId((int) $option->id, $shippingState);
            }

            // 모든 비취소 옵션이 확정되면 주문도 CONFIRMED로 전환
            // 취소 옵션 제외 집합은 OrderStatusEnum::syncExcludedValues() SSoT 를 따른다.
            $hasUnconfirmed = $order->options()
                ->whereNotIn('option_status', array_merge(
                    OrderStatusEnum::syncExcludedValues(),
                    [OrderStatusEnum::CONFIRMED->value],
                ))
                ->exists();

            $orderTransitioned = false;
            if (! $hasUnconfirmed) {
                $orderUpdate = ['order_status' => OrderStatusEnum::CONFIRMED];
                // 멱등: 최초 확정 시점을 보존한다 (OrderOptionService::transitionOrderStatus 와 대칭).
                $purchaseConfirmed = $order->confirmed_at === null;
                if ($purchaseConfirmed) {
                    $orderUpdate['confirmed_at'] = now();
                }
                $order->update($orderUpdate);
                $orderTransitioned = true;
            }

            // 마일리지 적립·등급 즉시 승급용 훅 — 네 번째 인자 확정 문맥(source·actor_id). 인자 3개만 받는 구독자도 동작한다.
            $confirmContext = $context->toArray();
            HookManager::doAction('sirsoft-ecommerce.order-option.after_confirm', $order, $option, $confirmSnapshot, $confirmContext);

            // 주문 전체가 CONFIRMED 로 전이된 경우 구매확정 알림 발화 (A36/D10).
            if ($orderTransitioned && $previousStatus !== OrderStatusEnum::CONFIRMED->value) {
                HookManager::doAction(
                    'sirsoft-ecommerce.order.after_status_change',
                    $order->fresh(),
                    $previousStatus,
                    OrderStatusEnum::CONFIRMED->value,
                    ['confirm_source' => $context->source->value]
                );

                HookManager::doAction(
                    'sirsoft-ecommerce.order.after_status_sync',
                    $order->fresh(),
                    $previousStatus,
                    OrderStatusEnum::CONFIRMED->value
                );
            }

            return $option->fresh();
        };

        $result = $ownTransaction ? DB::transaction($body) : $body();

        // 구매확정 훅 — order.confirmed_at 이 최초로 세팅된 순간에만 1회 발화(멱등). 커밋 이후에 발화한다.
        // 자동 확정(주문 단위 트랜잭션)은 명령이 커밋 뒤에 부른다 — 여기서는 표시만 돌려준다.
        if ($purchaseConfirmed && $ownTransaction) {
            HookManager::doAction('sirsoft-ecommerce.order.after_purchase_confirmed', $order->fresh());
        }
        if ($purchaseConfirmed && ! $ownTransaction) {
            $result->setAttribute('_purchase_confirmed', true);
        }

        return $result;
    }
}
