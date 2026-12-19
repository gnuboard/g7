<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;
use Modules\Sirsoft\Ecommerce\Models\ProductLabelAssignment;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductLabelRepositoryInterface;

/**
 * 상품 라벨 Repository 구현체
 */
class ProductLabelRepository implements ProductLabelRepositoryInterface
{
    /**
     * 생성자
     *
     * @param  ProductLabel  $model  상품 라벨 모델
     */
    public function __construct(
        protected ProductLabel $model
    ) {}

    /**
     * {@inheritDoc}
     */
    public function streamActiveForSitemap(int $chunkSize = 200): iterable
    {
        return $this->model->newQuery()
            ->where('is_active', true)
            ->whereNotNull('slug')
            ->select(['id', 'slug', 'updated_at'])
            ->orderBy('id')
            ->lazyById($chunkSize);
    }

    /**
     * {@inheritDoc}
     */
    public function getAll(array $filters = [], array $with = []): Collection
    {
        $query = $this->model->newQuery();

        // 할당된 상품 수 조회를 위한 withCount
        $query->withCount('assignments');

        // 활성 상태 필터
        if (isset($filters['is_active'])) {
            $query->where('is_active', $filters['is_active']);
        }

        // 검색 키워드
        if (! empty($filters['search'])) {
            $keyword = $filters['search'];
            $locales = config('app.translatable_locales', ['ko', 'en']);
            $query->where(function ($q) use ($keyword, $locales) {
                foreach ($locales as $locale) {
                    $q->orWhere("name->{$locale}", 'like', "%{$keyword}%");
                }
            });
        }

        // 정렬 처리
        $locale = $filters['locale'] ?? app()->getLocale();

        if (! empty($filters['sort'])) {
            switch ($filters['sort']) {
                case 'name_asc':
                    $query->orderBy("name->{$locale}")->orderBy('id');
                    break;
                case 'name_desc':
                    $query->orderBy("name->{$locale}", 'desc')->orderBy('id', 'desc');
                    break;
                case 'created_desc':
                    $query->orderBy('created_at', 'desc')->orderBy('id', 'desc');
                    break;
                case 'created_asc':
                    $query->orderBy('created_at')->orderBy('id');
                    break;
                default:
                    $query->ordered();
            }
        } else {
            // 기본 정렬은 사용자 화면의 뱃지·칩과 같은 라벨 순서다 — 다르면 [순서 저장] 앞뒤로 보이는 순서가 어긋난다
            $query->ordered();
        }

        // Eager loading
        if (! empty($with)) {
            $query->with($with);
        }

        return $query->get();
    }

    /**
     * {@inheritDoc}
     */
    public function findById(int $id, array $with = []): ?ProductLabel
    {
        $query = $this->model->newQuery();

        if (! empty($with)) {
            $query->with($with);
        }

        // 할당 수 카운트 추가
        $query->withCount('assignments');

        return $query->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function create(array $data): ProductLabel
    {
        // 순서를 주지 않은 새 라벨은 맨 끝에 붙인다 — 기본값 0 이면 저장해 둔 순서의 앞으로 끼어든다
        $data['sort_order'] ??= $this->model->newQuery()->exists() ? (int) $this->model->newQuery()->max('sort_order') + 1 : 0;

        return $this->model->create($data);
    }

    /**
     * {@inheritDoc}
     */
    public function update(int $id, array $data): ProductLabel
    {
        $label = $this->findById($id);
        $label->update($data);

        return $label->fresh();
    }

    /**
     * {@inheritDoc}
     */
    public function delete(int $id): bool
    {
        $label = $this->findById($id);

        return $label->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function getProductCount(int $id): int
    {
        $label = $this->findById($id);

        return $label->assignments()->distinct('product_id')->count('product_id');
    }

    /**
     * {@inheritDoc}
     */
    public function getActiveLabels(): Collection
    {
        return $this->model->newQuery()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function findActiveBySlug(string $slug): ?ProductLabel
    {
        return $this->model->newQuery()->active()->bySlug($slug)->first();
    }

    /**
     * {@inheritDoc}
     */
    public function getPublicInUse(): Collection
    {
        return $this->model->newQuery()
            ->active()
            ->whereNotNull('slug')
            ->whereHas('assignments', fn ($assignment) => $assignment
                ->currentlyActive()
                ->whereHas('product', fn ($product) => $product->listable()))
            ->ordered()
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function reorder(array $ids): void
    {
        $ids = array_map('intval', array_values($ids));
        $rest = $this->model->newQuery()->whereNotIn('id', $ids)->ordered()->pluck('id')->all();

        foreach ([...$ids, ...$rest] as $index => $id) {
            $this->model->newQuery()->whereKey($id)->update(['sort_order' => $index]);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function slugExists(string $slug): bool
    {
        return $this->model->newQuery()->bySlug($slug)->exists();
    }

    /**
     * {@inheritDoc}
     */
    public function attachToProducts(array $productIds, array $labelIds, ?string $startDate, ?string $endDate): array
    {
        $period = ['start_date' => $startDate, 'end_date' => $endDate];
        $existing = ProductLabelAssignment::query()
            ->whereIn('product_id', $productIds)
            ->whereIn('label_id', $labelIds)
            ->orderBy('id')
            ->get(['id', 'product_id', 'label_id'])
            ->groupBy(fn (ProductLabelAssignment $row) => $row->product_id.'-'.$row->label_id);

        $keep = $existing->map(fn ($rows) => $rows->first()->id)->values()->all();
        $extra = $existing->flatMap(fn ($rows) => $rows->skip(1)->pluck('id'))->values()->all();

        foreach (array_chunk($extra, 500) as $chunk) {
            ProductLabelAssignment::query()->whereKey($chunk)->delete();
        }
        foreach (array_chunk($keep, 500) as $chunk) {
            ProductLabelAssignment::query()->whereKey($chunk)->update($period);
        }

        $now = now();
        $rows = [];
        foreach (array_unique($productIds) as $productId) {
            foreach (array_unique($labelIds) as $labelId) {
                if (! $existing->has($productId.'-'.$labelId)) {
                    $rows[] = ['product_id' => $productId, 'label_id' => $labelId, ...$period, 'created_at' => $now, 'updated_at' => $now];
                }
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            ProductLabelAssignment::query()->insert($chunk);
        }

        return ['attached' => count($rows), 'updated' => count($keep)];
    }

    /**
     * {@inheritDoc}
     */
    public function detachFromProducts(array $productIds, array $labelIds): int
    {
        $query = ProductLabelAssignment::query()
            ->whereIn('product_id', $productIds)
            ->whereIn('label_id', $labelIds);

        $pairs = (clone $query)->select(['product_id', 'label_id'])->distinct()->get()->count();
        $query->delete();

        return $pairs;
    }

    /**
     * {@inheritDoc}
     */
    public function exists(int $id): bool
    {
        return $this->model->where('id', $id)->exists();
    }
}
