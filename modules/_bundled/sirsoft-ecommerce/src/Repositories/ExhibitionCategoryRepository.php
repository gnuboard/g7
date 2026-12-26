<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionCategory;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionCategoryRepositoryInterface;

/**
 * 기획전 분류 Repository 구현체
 */
class ExhibitionCategoryRepository implements ExhibitionCategoryRepositoryInterface
{
    /**
     * ExhibitionCategoryRepository 생성자
     *
     * @param  ExhibitionCategory  $model  기획전 분류 모델
     */
    public function __construct(
        protected ExhibitionCategory $model
    ) {}

    /**
     * {@inheritDoc}
     */
    public function all(bool $onlyActive = false): Collection
    {
        return $this->model->newQuery()
            ->when($onlyActive, fn ($q) => $q->where('is_active', true))
            ->withCount('exhibitions')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function findById(int $id): ?ExhibitionCategory
    {
        return $this->model->newQuery()->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function create(array $data): ExhibitionCategory
    {
        $max = $this->model->newQuery()->max('sort_order');
        $data['sort_order'] ??= $max === null ? 0 : ((int) $max) + 1;

        return $this->model->newQuery()->create($data);
    }

    /**
     * {@inheritDoc}
     */
    public function update(ExhibitionCategory $category, array $data): ExhibitionCategory
    {
        $category->fill($data)->save();

        return $category;
    }

    /**
     * {@inheritDoc}
     */
    public function delete(ExhibitionCategory $category): bool
    {
        return (bool) $category->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function reorder(array $ids): void
    {
        foreach (array_values(array_unique(array_map('intval', $ids))) as $index => $id) {
            $this->model->newQuery()->whereKey($id)->update(['sort_order' => $index]);
        }
    }
}
