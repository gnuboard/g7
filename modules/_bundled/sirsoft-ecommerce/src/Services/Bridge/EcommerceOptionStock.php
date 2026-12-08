<?php

namespace Modules\Sirsoft\Ecommerce\Services\Bridge;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Sirsoft\Ecommerce\Contracts\Catalog\Data\OptionStockAdjustment;
use Modules\Sirsoft\Ecommerce\Contracts\Catalog\Data\OptionStockSnapshot;
use Modules\Sirsoft\Ecommerce\Contracts\Catalog\OptionStock;
use Modules\Sirsoft\Ecommerce\Enums\StockChangeReason;
use Modules\Sirsoft\Ecommerce\Exceptions\InsufficientStockException;
use Modules\Sirsoft\Ecommerce\Exceptions\OptionStockMismatchException;
use Modules\Sirsoft\Ecommerce\Models\OptionStockAdjustment as AdjustmentRecord;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OptionStockAdjustmentRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\Stock\StockChangeRecorder;

/**
 * 옵션 재고 공개 계약 구현 (`OptionStock`)
 *
 * `adjust()` 는 한 트랜잭션에서 ① 멱등 기록 조회 ② 옵션 잠금 ③ 기대 SKU 대조 ④ 음수 거부 ⑤ 멱등 기록 삽입
 * ⑥ 재고 증감 ⑦ 상품 재고 동기화 ⑧ `stock.after_change`(external_adjust) 순으로 한다. 기록을 재고보다 먼저 남기므로,
 * 같은 키가 동시에 들어와 UNIQUE 에 걸린 쪽은 재고를 건드리지 않고 이긴 쪽 결과를 돌려준다.
 */
class EcommerceOptionStock implements OptionStock
{
    /** 사유 최대 길이 (컬럼 길이와 같다) */
    private const REASON_MAX = 100;

    /** 멱등 키 최대 길이 (컬럼 길이와 같다) */
    private const KEY_MAX = 191;

    /**
     * @param  ProductOptionRepositoryInterface  $optionRepository  상품 옵션 저장소
     * @param  ProductRepositoryInterface  $productRepository  상품 저장소 (상품 재고 합 동기화)
     * @param  OptionStockAdjustmentRepositoryInterface  $adjustmentRepository  멱등 기록 저장소
     */
    public function __construct(
        protected ProductOptionRepositoryInterface $optionRepository,
        protected ProductRepositoryInterface $productRepository,
        protected OptionStockAdjustmentRepositoryInterface $adjustmentRepository,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function get(int $optionId): ?OptionStockSnapshot
    {
        $option = $this->optionRepository->findById($optionId);

        if (! $option) {
            return null;
        }

        return new OptionStockSnapshot(
            optionId: (int) $option->id,
            productId: (int) $option->product_id,
            sku: $this->sku($option->sku),
            stockQuantity: (int) $option->stock_quantity,
            isActive: (bool) $option->is_active,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function adjust(int $optionId, int $delta, string $idempotencyKey, string $reason, ?string $expectedSku = null): OptionStockAdjustment
    {
        if ($idempotencyKey === '' || mb_strlen($idempotencyKey) > self::KEY_MAX) {
            throw new InvalidArgumentException('Option stock idempotency key must be 1..'.self::KEY_MAX.' characters.');
        }
        if (trim($reason) === '' || mb_strlen($reason) > self::REASON_MAX) {
            throw new InvalidArgumentException('Option stock adjustment reason must be 1..'.self::REASON_MAX.' characters.');
        }

        return DB::transaction(function () use ($optionId, $delta, $idempotencyKey, $reason, $expectedSku) {
            // ① 같은 키가 이미 있으면 첫 결과
            $existing = $this->adjustmentRepository->findByKey($idempotencyKey);
            if ($existing !== null) {
                return $this->replay($existing);
            }

            // ② 옵션 잠금
            $option = $this->optionRepository->findWithLock($optionId);
            if (! $option) {
                throw new InvalidArgumentException("Product option not found: {$optionId}");
            }

            // ③ 기대 SKU 대조
            $sku = $this->sku($option->sku);
            if ($expectedSku !== null && $expectedSku !== $sku) {
                throw new OptionStockMismatchException($optionId, $expectedSku, $sku);
            }

            // ④ 음수 거부
            $before = (int) $option->stock_quantity;
            $after = $before + $delta;
            if ($after < 0) {
                throw new InsufficientStockException(__('sirsoft-ecommerce::messages.stock.insufficient', [
                    'product_name' => $option->product?->getLocalizedName() ?? '',
                    'option_name' => $option->getLocalizedOptionName(),
                    'available' => $before,
                    'requested' => -$delta,
                ]));
            }

            // ⑤ 멱등 기록 — 재고보다 먼저. 동시에 같은 키가 이기면 재고를 건드리지 않고 그 결과를 돌려준다
            try {
                $this->adjustmentRepository->create([
                    'idempotency_key' => $idempotencyKey,
                    'product_option_id' => $optionId,
                    'delta' => $delta,
                    'reason' => $reason,
                    'stock_after' => $after,
                ]);
            } catch (UniqueConstraintViolationException) {
                // 잠금 읽기로 다시 본다 — ①의 일반 조회가 이 트랜잭션 스냅샷을 열어, 일반 조회로는 이긴 쪽 행이 안 보인다
                $winner = $this->adjustmentRepository->findByKeyForUpdate($idempotencyKey);
                if ($winner !== null) {
                    return $this->replay($winner);
                }

                throw new InvalidArgumentException('Option stock idempotency key conflict: '.$idempotencyKey);
            }

            // ⑥~⑧ 증감 → 상품 재고 동기화 → stock.after_change(external_adjust, 멱등 키 = 줄 eventKey)
            $recorder = app(StockChangeRecorder::class);
            $recorder->capture(StockChangeReason::EXTERNAL_ADJUST, null, function () use ($option, $optionId, $delta, $after, $sku, $idempotencyKey, $recorder) {
                if ($delta > 0) {
                    $this->optionRepository->incrementStock($optionId, $delta);
                } elseif ($delta < 0) {
                    $this->optionRepository->decrementStock($optionId, -$delta);
                }
                $this->productRepository->syncStockFromOptions((int) $option->product_id);
                $recorder->recordSet($optionId, (int) $option->product_id, $sku, $delta, $after, StockChangeReason::EXTERNAL_ADJUST, $idempotencyKey);
            }, context: ['externalReason' => $reason]);

            return new OptionStockAdjustment(
                optionId: $optionId,
                productId: (int) $option->product_id,
                sku: $sku,
                delta: $delta,
                stockAfter: $after,
                replayed: false,
            );
        });
    }

    /**
     * 남은 멱등 기록으로 재호출 결과를 만듭니다.
     *
     * @param  AdjustmentRecord  $record  멱등 기록
     * @return OptionStockAdjustment 결과 (replayed = true)
     */
    protected function replay(AdjustmentRecord $record): OptionStockAdjustment
    {
        $option = $this->optionRepository->findById((int) $record->product_option_id);

        return new OptionStockAdjustment(
            optionId: (int) $record->product_option_id,
            productId: (int) ($option?->product_id ?? 0),
            sku: $this->sku($option?->sku),
            delta: (int) $record->delta,
            stockAfter: (int) $record->stock_after,
            replayed: true,
        );
    }

    /**
     * 빈 SKU 를 null 로 맞춥니다.
     *
     * @param  mixed  $sku  저장된 SKU
     * @return string|null SKU (없으면 null)
     */
    protected function sku(mixed $sku): ?string
    {
        return is_string($sku) && $sku !== '' ? $sku : null;
    }
}
