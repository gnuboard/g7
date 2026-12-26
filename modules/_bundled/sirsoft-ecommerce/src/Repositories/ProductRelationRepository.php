<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Enums\ProductDisplayStatus;
use Modules\Sirsoft\Ecommerce\Enums\ProductSalesStatus;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductRelation;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRelationRepositoryInterface;

/**
 * 상품 관련상품 수동 지정 Repository 구현체
 */
class ProductRelationRepository implements ProductRelationRepositoryInterface
{
    /**
     * ProductRelationRepository 생성자
     *
     * @param  ProductRelation  $model  관련상품 지정 모델
     */
    public function __construct(
        protected ProductRelation $model
    ) {}

    /**
     * {@inheritDoc}
     */
    public function getForProduct(int $productId): Collection
    {
        return $this->model->newQuery()
            ->with(['relatedProduct.images'])
            ->where('product_id', $productId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function replaceForProduct(int $productId, array $rows): void
    {
        $this->model->newQuery()->where('product_id', $productId)->delete();

        $now = now();
        $insert = [];
        foreach (array_values($rows) as $index => $row) {
            $insert[] = [
                'product_id' => $productId,
                'related_product_id' => (int) $row['product_id'],
                'sort_order' => $index,
                'is_mutual' => (bool) ($row['is_mutual'] ?? false),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($insert !== []) {
            $this->model->newQuery()->insert($insert);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function listableRelatedIds(int $productId): array
    {
        $table = $this->model->getTable();
        $products = (new Product)->getTable();

        return $this->model->newQuery()
            ->select($table.'.related_product_id')
            ->join($products, $products.'.id', '=', $table.'.related_product_id')
            ->where($table.'.product_id', $productId)
            ->whereNull($products.'.deleted_at')
            // 판정은 Product::scopeListable() 과 같다 — 전시 중이고 판매중지가 아님
            ->where($products.'.display_status', ProductDisplayStatus::VISIBLE->value)
            ->where($products.'.sales_status', '!=', ProductSalesStatus::SUSPENDED->value)
            ->orderBy($table.'.sort_order')
            ->orderBy($table.'.id')
            ->pluck($table.'.related_product_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function findPair(int $productId, int $relatedProductId): ?ProductRelation
    {
        return $this->model->newQuery()
            ->where('product_id', $productId)
            ->where('related_product_id', $relatedProductId)
            ->first();
    }

    /**
     * {@inheritDoc}
     */
    public function countForProduct(int $productId): int
    {
        return $this->model->newQuery()->where('product_id', $productId)->count();
    }

    /**
     * {@inheritDoc}
     */
    public function appendForProduct(int $productId, int $relatedProductId, bool $isMutual): void
    {
        $max = $this->model->newQuery()->where('product_id', $productId)->max('sort_order');

        $this->model->newQuery()->create([
            'product_id' => $productId,
            'related_product_id' => $relatedProductId,
            'sort_order' => $max === null ? 0 : ((int) $max) + 1,
            'is_mutual' => $isMutual,
        ]);
    }

    /**
     * {@inheritDoc}
     */
    public function deleteMutualPair(int $productId, int $relatedProductId): int
    {
        return $this->model->newQuery()
            ->where('product_id', $productId)
            ->where('related_product_id', $relatedProductId)
            ->where('is_mutual', true)
            ->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function logSummaryForProduct(int $productId): string
    {
        return $this->model->newQuery()
            ->with(['relatedProduct' => fn ($q) => $q->withTrashed()->select(['id', 'product_code'])])
            ->where('product_id', $productId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (ProductRelation $row) => ($row->relatedProduct?->product_code ?? '#'.$row->related_product_id).($row->is_mutual ? '(↔)' : ''))
            ->implode(', ');
    }

    /**
     * {@inheritDoc}
     */
    public function deleteByProductId(int $productId): int
    {
        return $this->model->newQuery()
            ->where('product_id', $productId)
            ->orWhere('related_product_id', $productId)
            ->delete();
    }
}
