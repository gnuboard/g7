<?php

namespace Modules\Sirsoft\Ecommerce\Services\Calculation;

use Modules\Sirsoft\Ecommerce\Enums\ClaimTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\RefundSourceTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\RefundStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderExchangeOption;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ClaimPaymentRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderExchangeOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderRefundRepositoryInterface;

/**
 * 교환으로 받은 상품 1개의 회계 금액을 교환 이력에서 구합니다.
 *
 * 교환품 행은 원 행의 금액을 그대로 이어받아 저장한다 — 교환 뒤 **다른 상품**의 부분취소가 정확하려면 그래야
 * 한다. 그래서 교환품 **자신**을 취소·반품·재교환할 때는 저장된 금액이 아니라 지금까지 오간 차액을 반영한 금액을
 * 봐야 한다. 차액은 방향에 따라 다른 장부에 있다.
 *
 *  - 돌려준 차액: 원 결제에서 나갔다 → 주문 재계산이 보는 금액(`ledger`)이 그만큼 낮아진다
 *  - 더 낸 차액 : 클레임 추가결제 장부에 있다 → 재계산 금액은 그대로 두고(환불은
 *    `ExchangeDifferenceRefundPlanner` 가 그 장부에서 돌려준다), 재교환 때 견줄 금액(`current`)만 높아진다
 *
 * 교환이 거듭되면 처음 교환부터 차례로 반영한다. 교환 뒤 나뉜 조각은 부모(부모가 비어 있으면 원 행의 교환 기록)를
 * 따라 같은 이력을 쓴다. 원 행이 교환완료가 아니거나, 차액 환불이 반려·철회됐거나, 차액을 받지 않은 교환은 돈이
 * 오가지 않았으므로 반영하지 않는다.
 */
class ExchangeAccountingResolver
{
    /**
     * @param  OrderExchangeOptionRepositoryInterface  $exchangeOptionRepository  교환 상품 저장소
     * @param  OrderRefundRepositoryInterface  $refundRepository  환불신청서 저장소
     * @param  ClaimPaymentRepositoryInterface  $claimPaymentRepository  클레임 추가결제 저장소
     */
    public function __construct(
        private OrderExchangeOptionRepositoryInterface $exchangeOptionRepository,
        private OrderRefundRepositoryInterface $refundRepository,
        private ClaimPaymentRepositoryInterface $claimPaymentRepository,
    ) {}

    /**
     * 교환 이력으로 금액이 달라진 행들의 회계 금액을 구합니다.
     *
     * @param  Order  $order  주문 (options 로드됨)
     * @return array<int, array{ledger: array{unit_price: float, additional_total: float, additional_snapshot: array<int, mixed>}|null, current: array{unit_price: float, additional_total: float}, item: OrderExchangeOption|null}> 주문상품 행 ID → 회계 금액 (`ledger` 가 null 이면 저장된 금액 그대로, `item` 은 마지막 교환이 차액을 돌려준 교환일 때 그 기록)
     */
    public function resolve(Order $order): array
    {
        $chains = $this->chains($order, ['orderExchange']);
        if ($chains === []) {
            return [];
        }

        $refunded = [];
        $paidShare = [];
        $result = [];

        foreach ($chains as $rowId => $steps) {
            $row = $order->options->find($rowId);
            $stored = ['unit_price' => (float) $row->unit_price, 'additional_total' => (float) ($row->additional_options_total ?? 0)];
            $ledger = $stored + ['additional_snapshot' => (array) ($row->additional_options_snapshot ?? [])];
            $current = $stored;
            $lastRefunded = null;
            $changed = false;

            foreach ($steps as $item) {
                $difference = (float) $item->price_difference;
                if ($difference == 0.0 || $item->new_unit_price === null) {
                    continue;
                }

                $new = $this->newItemAmounts($item);
                $exchangeId = (int) $item->order_exchange_id;

                if ($difference < 0) {
                    if (! ($refunded[$exchangeId] ??= $this->isDifferenceRefunded($exchangeId))) {
                        continue;
                    }

                    // 추가결제 장부에 쌓인 돈이 없으면 재계산 금액이 곧 새 상품 금액이다. 있으면 그 몫은 장부에
                    // 남아 있으므로 이번에 돌려준 만큼만 낮춘다.
                    if (abs(self::total($ledger) - self::total($current)) < 0.0001) {
                        $ledger = $new;
                    } else {
                        $ledger['unit_price'] -= self::total($current) - self::total($new);
                    }
                    $current = ['unit_price' => $new['unit_price'], 'additional_total' => $new['additional_total']];
                    $lastRefunded = $item;
                    $changed = true;

                    continue;
                }

                $share = $paidShare[$exchangeId] ??= $this->paidShareOf($item);
                if ($share >= 1.0) {
                    $current = ['unit_price' => $new['unit_price'], 'additional_total' => $new['additional_total']];
                } elseif ($share > 0) {
                    $current['unit_price'] += (self::total($new) - self::total($current)) * $share;
                }
                $changed = $changed || $share > 0;
            }

            if ($changed) {
                $result[$rowId] = [
                    'ledger' => $lastRefunded !== null ? $ledger : null,
                    'current' => $current,
                    'item' => $lastRefunded === end($steps) ? $lastRefunded : null,
                ];
            }
        }

        return $result;
    }

    /**
     * 교환으로 생긴 행마다 거쳐 온 교환 기록을 처음 교환부터 차례로 모읍니다.
     *
     * @param  Order  $order  주문 (options 로드됨)
     * @param  array<int, string>  $relations  교환 기록과 함께 읽을 관계
     * @return array<int, array<int, OrderExchangeOption>> 주문상품 행 ID → 교환 기록 목록
     */
    public function chains(Order $order, array $relations = []): array
    {
        $rows = $order->options->keyBy(fn (OrderOption $option) => (int) $option->id);
        $exchangedIds = $rows->filter(fn (OrderOption $option) => $option->isExchanged())->keys()->all(); // audit:allow query-repeated-execution reason: 한 주문의 교환된 상품 행 ID 뿐 — 주문당 행 수에 상한이 있고 검색 매칭이 아니다
        if ($exchangedIds === []) {
            return [];
        }

        $itemsByNew = $this->exchangeOptionRepository->listByNewOrderOptionIds($exchangedIds, $relations)
            ->keyBy(fn (OrderExchangeOption $item) => (int) $item->new_order_option_id);
        $itemsBySource = $itemsByNew->keyBy(fn (OrderExchangeOption $item) => (int) $item->order_option_id);

        $chains = [];
        foreach ($rows as $rowId => $row) {
            $steps = [];
            $visited = [];
            $current = $row;

            while ($current !== null && ! isset($visited[(int) $current->id])) {
                $visited[(int) $current->id] = true;

                if (! $current->isExchanged()) {
                    $current = $current->parent_option_id !== null ? $rows->get((int) $current->parent_option_id) : null;

                    continue;
                }

                $source = $rows->get((int) $current->source_option_id);
                $item = $itemsByNew->get((int) $current->id) ?? $itemsBySource->get((int) $current->source_option_id);
                if ($item !== null && $source?->option_status === OrderStatusEnum::EXCHANGED) {
                    array_unshift($steps, $item);
                }
                $current = $source;
            }

            if ($steps !== []) {
                $chains[(int) $rowId] = $steps;
            }
        }

        return $chains;
    }

    /**
     * 교환으로 보낸 상품 1개의 단가·추가옵션을 읽습니다.
     *
     * 교환에서 추가옵션을 고르지 않았으면 빈 값이다 — 원 행의 추가옵션을 남기면 이미 돌려준 몫이 또 환불된다.
     *
     * @param  OrderExchangeOption  $item  교환 기록
     * @return array{unit_price: float, additional_total: float, additional_snapshot: array<int, mixed>} 새 상품 금액
     */
    private function newItemAmounts(OrderExchangeOption $item): array
    {
        $snapshot = is_array($item->new_option_snapshot) ? $item->new_option_snapshot : [];

        return [
            'unit_price' => (float) $item->new_unit_price,
            'additional_total' => (float) ($snapshot['additional_options_total'] ?? 0),
            'additional_snapshot' => (array) ($snapshot['additional_options_snapshot'] ?? []),
        ];
    }

    /**
     * 교환 차액의 환불신청서가 있고 반려·철회되지 않았는지 확인합니다.
     *
     * @param  int  $exchangeId  교환 신청서 ID
     * @return bool 차액을 돌려줬거나 돌려주는 중이면 true
     */
    private function isDifferenceRefunded(int $exchangeId): bool
    {
        return $this->refundRepository
            ->listBySource(RefundSourceTypeEnum::EXCHANGE->value, $exchangeId)
            ->contains(fn ($refund) => ! in_array($refund->refund_status, [RefundStatusEnum::REJECTED, RefundStatusEnum::WITHDRAWN], true));
    }

    /**
     * 교환의 추가 상품 금액 가운데 실제로 받은 비율을 구합니다.
     *
     * 한 신청서에서 싼 상품으로 바꾼 줄과 상계된 몫과 배송비로 낸 몫은 받은 차액이 아니다. 일부 반품으로 이미
     * 돌려준 금액은 그 수량의 몫이므로 빼지 않는다(1개당 비율은 그대로다).
     *
     * @param  OrderExchangeOption  $item  교환 기록 (orderExchange 로드)
     * @return float 0~1
     */
    private function paidShareOf(OrderExchangeOption $item): float
    {
        $exchangeId = (int) $item->order_exchange_id;
        $paid = (float) $this->claimPaymentRepository->listByPayable(ClaimTypeEnum::EXCHANGE->value, $exchangeId)
            ->filter(fn ($payment) => $payment->isPaid())
            ->sum(fn ($payment) => $payment->getTotalAmount());
        $paid = min($paid, (float) ($item->orderExchange?->additional_product_amount ?? 0));
        if ($paid <= 0) {
            return 0.0;
        }

        $raised = (float) $this->exchangeOptionRepository->listByExchangeId($exchangeId)
            ->sum(fn (OrderExchangeOption $row) => max(0.0, (float) $row->price_difference));

        return $raised > 0 ? min(1.0, $paid / $raised) : 0.0;
    }

    /**
     * 1개 금액의 합(단가 + 추가옵션)을 구합니다.
     *
     * @param  array{unit_price: float, additional_total: float}  $amounts  금액
     * @return float 합
     */
    private static function total(array $amounts): float
    {
        return $amounts['unit_price'] + $amounts['additional_total'];
    }
}
