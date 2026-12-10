<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Sirsoft\Ecommerce\Models\OptionStockAdjustment;

/**
 * 옵션 재고 외부 조정 멱등 기록 저장소
 */
interface OptionStockAdjustmentRepositoryInterface
{
    /**
     * 멱등 키로 기록을 찾습니다.
     *
     * @param  string  $idempotencyKey  멱등 키
     * @return OptionStockAdjustment|null 없으면 null
     */
    public function findByKey(string $idempotencyKey): ?OptionStockAdjustment;

    /**
     * 멱등 키로 기록을 잠금 읽기로 찾습니다 — 트랜잭션 스냅샷이 아니라 커밋된 최신 행을 본다.
     *
     * 같은 키 동시 호출에서 진 쪽은 이미 스냅샷을 연 뒤라 일반 조회로는 이긴 쪽 행이 보이지 않는다.
     *
     * @param  string  $idempotencyKey  멱등 키
     * @return OptionStockAdjustment|null 없으면 null
     */
    public function findByKeyForUpdate(string $idempotencyKey): ?OptionStockAdjustment;

    /**
     * 기록을 남깁니다.
     *
     * @param  array{idempotency_key: string, product_option_id: int, delta: int, reason: string, stock_after: int}  $data  기록 값
     * @return OptionStockAdjustment 만든 기록
     *
     * @throws UniqueConstraintViolationException 같은 키가 이미 있을 때
     */
    public function create(array $data): OptionStockAdjustment;
}
