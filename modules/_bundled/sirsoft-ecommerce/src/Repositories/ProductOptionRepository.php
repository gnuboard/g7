<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductOptionRepositoryInterface;

/**
 * 상품 옵션 Repository 구현체
 */
class ProductOptionRepository implements ProductOptionRepositoryInterface
{
    /**
     * @param  ProductOption  $model  상품 옵션 모델
     */
    public function __construct(
        protected ProductOption $model
    ) {}

    /**
     * {@inheritDoc}
     */
    public function findById(int $id): ?ProductOption
    {
        return $this->model->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function findWithRelations(int $id, array $with = []): ?ProductOption
    {
        return $this->model->with($with)->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function findByIdWithProduct(int $id): ?ProductOption
    {
        return $this->model->with('product')->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function getByProductId(int $productId): Collection
    {
        return $this->model->where('product_id', $productId)->get();
    }

    /**
     * 여러 상품의 옵션을 한 번에 조회해 상품별로 묶어 반환합니다.
     *
     * 항목마다 getByProductId 를 부르면 항목 수만큼 쿼리가 난다. 체크아웃처럼 여러
     * 항목을 한꺼번에 다루는 경로는 이 메서드로 한 번에 읽는다.
     *
     * @param  array<int, int>  $productIds  상품 ID 목록
     * @return SupportCollection<int, Collection> 상품 ID ⇒ 옵션 컬렉션
     */
    public function getByProductIds(array $productIds): SupportCollection
    {
        $productIds = array_values(array_unique(array_filter($productIds)));

        if (empty($productIds)) {
            return new SupportCollection;
        }

        // groupBy 는 Support\Collection 을 돌려준다 (Eloquent\Collection 이 아니다).
        return $this->model
            ->whereIn('product_id', $productIds)
            ->get()
            ->groupBy('product_id');
    }

    /**
     * 옵션 가격 조정액(price_adjustment) 일괄 변경
     *
     * 옵션의 최종 판매가 = 상품 판매가 + price_adjustment
     *
     * @param  array  $optionIds  옵션 ID 배열
     * @param  string  $method  변경 방식 (increase, decrease, fixed)
     * @param  float  $value  변경 값 (소수 통화 대응)
     * @param  string  $unit  단위 (won, percent) - percent는 옵션 판매가(상품 판매가 + 조정액) 기준 비율
     * @return int 업데이트된 레코드 수
     */
    public function bulkUpdatePrice(array $optionIds, string $method, float $value, string $unit): int
    {
        if (empty($optionIds)) {
            return 0;
        }

        // 고정 값으로 설정
        if ($method === 'fixed') {
            if ($unit === 'percent') {
                // 고정 퍼센트는 의미가 없으므로 무시
                return 0;
            }

            return $this->model->whereIn('id', $optionIds)
                ->update(['price_adjustment' => $value]);
        }

        // 개별 레코드 업데이트 (증가/감소)
        $options = $this->model->with('product:id,selling_price')->whereIn('id', $optionIds)->get();
        $updatedCount = 0;

        foreach ($options as $option) {
            $currentValue = $option->price_adjustment ?? 0;

            if ($unit === 'percent') {
                // 퍼센트 계산 — 옵션 판매가(상품 판매가 + 조정액) 기준으로 바꾼 뒤 조정액으로 되돌린다.
                // 조정액에만 곱하면 조정액 0 인 옵션은 비율 변경이 효과가 없다(EC-699).
                $productSellingPrice = (float) ($option->product?->selling_price ?? 0);
                $multiplier = $method === 'increase'
                    ? (1 + $value / 100)
                    : (1 - $value / 100);
                // 소수 통화 대응: 절사 대신 소수 2자리 반올림 보존. 옵션 판매가는 0 아래로 내려가지 않는다.
                $newSellingPrice = max(0.0, ($productSellingPrice + (float) $currentValue) * $multiplier);
                $newValue = round($newSellingPrice - $productSellingPrice, 2);
            } else {
                // 원 단위 계산
                $newValue = $method === 'increase'
                    ? $currentValue + $value
                    : $currentValue - $value;
            }

            $option->price_adjustment = $newValue;
            $option->save();
            $updatedCount++;
        }

        return $updatedCount;
    }

    /**
     * 옵션 재고 일괄 변경
     *
     * @param  array  $optionIds  옵션 ID 배열
     * @param  string  $method  변경 방식 (increase, decrease, set)
     * @param  int  $value  변경 값
     * @return int 업데이트된 레코드 수
     */
    public function bulkUpdateStock(array $optionIds, string $method, int $value): int
    {
        if (empty($optionIds)) {
            return 0;
        }

        // 고정 값으로 설정
        if ($method === 'set') {
            return $this->model->whereIn('id', $optionIds)
                ->update(['stock_quantity' => $value]);
        }

        // 개별 레코드 업데이트 (증가/감소)
        $options = $this->model->whereIn('id', $optionIds)->get();
        $updatedCount = 0;

        foreach ($options as $option) {
            $currentValue = $option->stock_quantity ?? 0;

            if ($method === 'increase') {
                $newValue = $currentValue + $value;
            } else {
                // 감소 시 0 미만으로 내려가지 않도록 처리
                $newValue = max(0, $currentValue - $value);
            }

            $option->stock_quantity = $newValue;
            $option->save();
            $updatedCount++;
        }

        return $updatedCount;
    }

    /**
     * {@inheritDoc}
     */
    public function update(int $id, array $data): ?ProductOption
    {
        $option = $this->model->find($id);

        if (! $option) {
            return null;
        }

        $option->update($data);

        return $option->fresh();
    }

    /**
     * {@inheritDoc}
     */
    public function bulkUpdateFields(array $ids, array $fields): int
    {
        if (empty($ids) || empty($fields)) {
            return 0;
        }

        return $this->model
            ->whereIn('id', $ids)
            ->update($fields);
    }

    /**
     * {@inheritDoc}
     */
    public function findWithLock(int $id): ?ProductOption
    {
        return $this->model->lockForUpdate()->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function decrementStock(int $id, int $quantity): bool
    {
        $affected = $this->model
            ->where('id', $id)
            ->where('stock_quantity', '>=', $quantity)
            ->decrement('stock_quantity', $quantity);

        return $affected > 0;
    }

    /**
     * {@inheritDoc}
     */
    public function incrementStock(int $id, int $quantity): bool
    {
        $affected = $this->model
            ->where('id', $id)
            ->increment('stock_quantity', $quantity);

        return $affected > 0;
    }

    /**
     * {@inheritDoc}
     */
    public function getIdsByProductIds(array $productIds): array
    {
        if (empty($productIds)) {
            return [];
        }

        return $this->model
            ->whereIn('product_id', $productIds)
            ->pluck('id')
            ->toArray();
    }

    /**
     * {@inheritDoc}
     */
    public function findByIds(array $optionIds): Collection
    {
        if (empty($optionIds)) {
            return new Collection;
        }

        return $this->model
            ->whereIn('id', $optionIds)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function findByIdsWithProduct(array $optionIds): Collection
    {
        if (empty($optionIds)) {
            return new Collection;
        }

        return $this->model
            ->with(['product', 'product.images'])
            ->whereIn('id', $optionIds)
            ->get();
    }

    /**
     * ID 목록으로 옵션을 조회하고 ID 키 맵으로 반환합니다 (bulk activity log lookup).
     *
     * @param  array<int, int>  $ids  옵션 ID 목록
     * @return Collection ID 키로 매핑된 옵션 컬렉션
     */
    public function findByIdsKeyed(array $ids): Collection
    {
        if (empty($ids)) {
            return new Collection;
        }

        return $this->model->whereIn('id', $ids)->get()->keyBy('id');
    }

    /**
     * ID 목록으로 옵션의 변경 전 스냅샷(ID 키 배열)을 반환합니다.
     *
     * 일괄 변경 전 활동 로그/after 훅 전달용 스냅샷 캡처에 사용합니다.
     *
     * @param  array<int, int>  $optionIds  옵션 ID 목록
     * @return array<int, array> ID 를 키로 한 옵션 배열 맵
     */
    public function getSnapshotsByIds(array $optionIds): array
    {
        if (empty($optionIds)) {
            return [];
        }

        return $this->model->whereIn('id', $optionIds)
            ->get()->keyBy('id')->map->toArray()->all();
    }

    /**
     * 옵션 ID 목록으로부터 고유 product_id 목록을 추출합니다.
     *
     * @param  array<int, int>  $optionIds  옵션 ID 목록
     * @return array<int, int> 고유 product_id 배열
     */
    public function pluckProductIds(array $optionIds): array
    {
        if (empty($optionIds)) {
            return [];
        }

        return $this->model
            ->whereIn('id', $optionIds)
            ->pluck('product_id')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * 특정 상품의 **활성** 옵션 stock 합계를 반환합니다.
     *
     * 상품 재고 = 활성 옵션 재고 합 — `ProductRepository::syncStockFromOptions()` 와 같은 기준이다(1.4.2 에서 통일,
     * 종전에는 비활성 옵션까지 더해 일괄 재고 변경 뒤 상품 재고가 주문 경로와 다르게 계산됐다).
     *
     * @param  int  $productId  상품 ID
     * @return int 합계 stock
     */
    public function sumStockByProduct(int $productId): int
    {
        return (int) $this->model->where('product_id', $productId)->where('is_active', true)->sum('stock_quantity');
    }

    /**
     * 특정 상품의 **활성** 옵션 stock 합계를 반환하되, 지정한 옵션 ID 들은 제외합니다.
     *
     * @param  int  $productId  상품 ID
     * @param  array<int, int>  $excludedOptionIds  제외할 옵션 ID 목록
     * @return int 합계 stock
     */
    public function sumStockByProductExcluding(int $productId, array $excludedOptionIds): int
    {
        $query = $this->model->where('product_id', $productId)->where('is_active', true);
        if (! empty($excludedOptionIds)) {
            $query->whereNotIn('id', $excludedOptionIds);
        }

        return (int) $query->sum('stock_quantity');
    }

    /**
     * {@inheritDoc}
     */
    public function defaultOptionsByProduct(array $productIds): Collection
    {
        if ($productIds === []) {
            return $this->model->newCollection();
        }

        // audit:allow query-unbounded-get reason: 한 쪽에 보이는 상품들의 활성 옵션만 — 상품 수는 목록 쪽 크기에 묶인다
        return $this->model
            ->whereIn('product_id', $productIds)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->unique('product_id')
            ->keyBy('product_id');
    }

    /**
     * {@inheritDoc}
     */
    public function findByIdsForCalculation(array $ids): Collection
    {
        return $this->model->with(['product.categories', 'product.shippingPolicy'])->whereIn('id', $ids)->get();
    }
}
