<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Enums\ReturnStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\OrderReturn;
use Modules\Sirsoft\Ecommerce\Models\OrderReturnOption;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderReturnOptionRepositoryInterface;

/**
 * 반품 신청 상품 리포지토리 구현체
 */
class OrderReturnOptionRepository implements OrderReturnOptionRepositoryInterface
{
    /**
     * @param  OrderReturnOption  $model  반품 신청 상품 모델
     */
    public function __construct(
        protected OrderReturnOption $model
    ) {}

    /**
     * {@inheritDoc}
     */
    public function create(array $data): OrderReturnOption
    {
        return $this->model->create($data);
    }

    /**
     * {@inheritDoc}
     */
    public function update(OrderReturnOption $option, array $data): OrderReturnOption
    {
        $option->update($data);

        return $option->refresh();
    }

    /**
     * {@inheritDoc}
     */
    public function save(OrderReturnOption $option): OrderReturnOption
    {
        $option->save();

        return $option;
    }

    /**
     * {@inheritDoc}
     */
    public function findById(int $id, array $relations = []): ?OrderReturnOption
    {
        return $this->model->newQuery()
            ->with($relations)
            ->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function listByReturnId(int $returnId, array $relations = []): Collection
    {
        return $this->model->newQuery()
            ->with($relations)
            ->where('order_return_id', $returnId)
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function listCompletedByOrderId(int $orderId, ?int $excludeReturnId = null): Collection
    {
        // 신청 상품 행이 `order_id` 를 직접 들고 있어 조인 없이 주문 단위로 모을 수 있다.
        return $this->model->newQuery()
            ->where('order_id', $orderId)
            ->where('option_status', ReturnStatusEnum::COMPLETED)
            ->when(
                $excludeReturnId !== null,
                fn ($query) => $query->where('order_return_id', '!=', $excludeReturnId)
            )
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function listOptionIdsByReturnIds(array $returnIds): array
    {
        if ($returnIds === []) {
            return [];
        }

        $map = [];

        // 소속 판정에 필요한 두 컬럼만 읽는다 — 결과 크기가 요청에 실린 신청서 수에 묶인다.
        foreach ($this->model->newQuery()->whereIn('order_return_id', $returnIds)->get(['id', 'order_return_id']) as $row) {
            $map[(int) $row->order_return_id][] = (int) $row->id;
        }

        return $map;
    }

    /**
     * {@inheritDoc}
     */
    public function bulkUpdateStatus(int $returnId, string $status, array $optionIds = []): int
    {
        $query = $this->model->newQuery()
            ->where('order_return_id', $returnId);

        if ($optionIds !== []) {
            $query->whereIn('id', $optionIds);
        }

        return $query->update([
            'option_status' => $status,
            'updated_at' => now(),
        ]);
    }

    /**
     * 주문에 딸린 반품 상품 행을 모두 삭제합니다. (개인정보 보유기간 삭제)
     *
     * @param  int  $orderId  주문 ID
     * @return int 삭제된 행 수
     */
    public function deleteByOrderId(int $orderId): int
    {
        return $this->model->newQuery()->where('order_id', $orderId)->delete();
    }

    /**
     * 그 주문의 반품신청서에 딸린 반품 상품 행을 모두 삭제합니다. (신청서 헤더의 주문 ID 기준)
     *
     * @param  int  $orderId  주문 ID
     * @return int 삭제된 행 수
     */
    public function deleteByClaimsOfOrder(int $orderId): int
    {
        // 반품신청서 헤더는 읽기만 한다(서브쿼리) — 헤더 행 삭제는 그 전용 저장소가 맡는다.
        $returnIds = OrderReturn::query()->where('order_id', $orderId)->select('id');

        return $this->model->newQuery()->whereIn('order_return_id', $returnIds)->delete();
    }
}
