<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Modules\Sirsoft\Ecommerce\Models\OptionStockAdjustment;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OptionStockAdjustmentRepositoryInterface;

/**
 * 옵션 재고 외부 조정 멱등 기록 저장소
 */
class OptionStockAdjustmentRepository implements OptionStockAdjustmentRepositoryInterface
{
    /**
     * @param  OptionStockAdjustment  $model  모델
     */
    public function __construct(
        protected OptionStockAdjustment $model,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function findByKey(string $idempotencyKey): ?OptionStockAdjustment
    {
        return $this->model->newQuery()->where('idempotency_key', $idempotencyKey)->first();
    }

    /**
     * {@inheritDoc}
     */
    public function findByKeyForUpdate(string $idempotencyKey): ?OptionStockAdjustment
    {
        return $this->model->newQuery()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
    }

    /**
     * {@inheritDoc}
     */
    public function create(array $data): OptionStockAdjustment
    {
        return $this->model->newQuery()->create($data);
    }
}
