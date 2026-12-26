<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\CategoryProductOrder;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CategoryProductOrderRepositoryInterface;

/**
 * 분류 안 상품 수동 정렬 Repository 구현체
 */
class CategoryProductOrderRepository implements CategoryProductOrderRepositoryInterface
{
    /**
     * CategoryProductOrderRepository 생성자
     *
     * @param  CategoryProductOrder  $model  분류 상품 순서 모델
     */
    public function __construct(
        protected CategoryProductOrder $model
    ) {}

    /**
     * {@inheritDoc}
     */
    public function getForCategory(int $categoryId): Collection
    {
        $scopeIds = Category::selfAndDescendantIds($categoryId);

        // 분류를 옮긴 상품의 줄은 남아 있을 수 있다 — 지금 그 분류 범위에 속한 상품만 돌려준다
        return $this->model->newQuery()
            ->with(['product.images'])
            ->where('category_id', $categoryId)
            ->whereHas('product', fn ($q) => $q->whereHas(
                'categories',
                fn ($c) => $c->whereIn('ecommerce_product_categories.category_id', $scopeIds)
            ))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function replaceForCategory(int $categoryId, array $productIds): void
    {
        $this->model->newQuery()->where('category_id', $categoryId)->delete();

        $now = now();
        $rows = [];
        foreach (array_values(array_unique(array_map('intval', $productIds))) as $index => $productId) {
            $rows[] = [
                'category_id' => $categoryId,
                'product_id' => $productId,
                'sort_order' => $index,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            $this->model->newQuery()->insert($rows);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function hasAny(int $categoryId): bool
    {
        return $this->model->newQuery()->where('category_id', $categoryId)->exists();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteByProductId(int $productId): int
    {
        return $this->model->newQuery()->where('product_id', $productId)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteByCategoryId(int $categoryId): int
    {
        return $this->model->newQuery()->where('category_id', $categoryId)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function tableName(): string
    {
        return $this->model->getTable();
    }
}
