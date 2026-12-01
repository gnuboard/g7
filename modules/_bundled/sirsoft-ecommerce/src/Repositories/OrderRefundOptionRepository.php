<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Models\OrderRefund;
use Modules\Sirsoft\Ecommerce\Models\OrderRefundOption;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderRefundOptionRepositoryInterface;

/**
 * 주문 환불 옵션 리포지토리 구현체
 */
class OrderRefundOptionRepository implements OrderRefundOptionRepositoryInterface
{
    /**
     * @param  OrderRefundOption  $model  주문 환불 옵션 모델
     */
    public function __construct(
        protected OrderRefundOption $model
    ) {}

    /**
     * {@inheritDoc}
     */
    public function create(array $data): OrderRefundOption
    {
        return $this->model->create($data);
    }

    /**
     * {@inheritDoc}
     */
    public function update(OrderRefundOption $option, array $data): OrderRefundOption
    {
        $option->update($data);

        return $option->refresh();
    }

    /**
     * {@inheritDoc}
     */
    public function save(OrderRefundOption $option): OrderRefundOption
    {
        $option->save();

        return $option;
    }

    /**
     * {@inheritDoc}
     */
    public function bulkUpdateStatus(
        int $refundId,
        string $status,
        ?int $processedBy = null,
        ?Carbon $completedAt = null,
        array $optionIds = []
    ): int {
        $updates = [
            'option_status' => $status,
            'updated_at' => now(),
        ];

        // 처리자·완료 시각은 값이 주어졌을 때만 기입한다 — 원값을 무조건 덮어쓰면
        // 처리자 미상 호출이 이미 기록된 상세 행의 처리자를 NULL 로 지운다.
        if ($processedBy !== null) {
            $updates['processed_by'] = $processedBy;
        }

        if ($completedAt !== null) {
            $updates['completed_at'] = $completedAt;
        }

        return $this->model->newQuery()
            ->where('order_refund_id', $refundId)
            // 대상이 주어지면 그 행만 바꾼다 — 상품 단위로 판단이 갈린 신청서에서 전건을
            // 덮으면 반려 안내를 받은 상품이 고객 화면에 환불완료로 보인다.
            ->when($optionIds !== [], fn ($query) => $query->whereIn('id', $optionIds))
            ->update($updates);
    }

    /**
     * {@inheritDoc}
     */
    public function listByRefundId(int $refundId): Collection
    {
        return $this->model->newQuery()
            ->where('order_refund_id', $refundId)
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function updateRefundAmount(OrderRefundOption $option, float $refundAmount): OrderRefundOption
    {
        $option->update(['refund_amount' => $refundAmount]);

        return $option->refresh();
    }

    /**
     * 주문에 딸린 환불 상품 행을 모두 삭제합니다. (개인정보 보유기간 삭제)
     *
     * @param  int  $orderId  주문 ID
     * @return int 삭제된 행 수
     */
    public function deleteByOrderId(int $orderId): int
    {
        return $this->model->newQuery()->where('order_id', $orderId)->delete();
    }

    /**
     * 그 주문의 환불신청서에 딸린 환불 상품 행을 모두 삭제합니다. (신청서 헤더의 주문 ID 기준)
     *
     * @param  int  $orderId  주문 ID
     * @return int 삭제된 행 수
     */
    public function deleteByClaimsOfOrder(int $orderId): int
    {
        // 환불신청서 헤더는 읽기만 한다(서브쿼리) — 헤더 행 삭제는 그 전용 저장소가 맡는다.
        $refundIds = OrderRefund::query()->where('order_id', $orderId)->select('id');

        return $this->model->newQuery()->whereIn('order_refund_id', $refundIds)->delete();
    }
}
