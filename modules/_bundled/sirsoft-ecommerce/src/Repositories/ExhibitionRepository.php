<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use App\Helpers\PermissionHelper;
use App\Helpers\TimezoneHelper;
use App\Repositories\Concerns\FiltersByDateRange;
use App\Support\Query\BoundedPaginator;
use App\Support\Query\PaginationLimits;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Enums\ExhibitionStatus;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionProduct;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionRepositoryInterface;

/**
 * 기획전 Repository 구현체
 */
class ExhibitionRepository implements ExhibitionRepositoryInterface
{
    use FiltersByDateRange;

    /** 관리자 목록 정렬 화이트리스트 */
    private const SORTABLE = ['created_at', 'starts_at', 'ends_at', 'view_count'];

    /** 관리자 목록 기간 필터 기준 칸 화이트리스트 */
    private const DATE_COLUMNS = ['created_at', 'starts_at', 'ends_at'];

    /**
     * ExhibitionRepository 생성자
     *
     * @param  Exhibition  $model  기획전 모델
     */
    public function __construct(
        protected Exhibition $model
    ) {}

    /**
     * {@inheritDoc}
     */
    public function paginateForAdmin(array $filters, int $perPage): LengthAwarePaginator
    {
        $table = $this->model->getTable();
        $now = now();

        $query = $this->model->newQuery()
            ->with(['category', 'images'])
            ->withCount(['sections', 'productLinks']);

        // 권한 범위(본인 등록만 등) — 쿠폰·상품 목록과 같은 방식
        PermissionHelper::applyPermissionScope($query, 'sirsoft-ecommerce.exhibitions.read');

        match ($filters['status'] ?? null) {
            ExhibitionStatus::SCHEDULED->value => $query->whereNotNull($table.'.starts_at')->where($table.'.starts_at', '>', $now),
            ExhibitionStatus::ENDED->value => $query->whereNotNull($table.'.ends_at')->where($table.'.ends_at', '<', $now),
            ExhibitionStatus::ONGOING->value => $query->ongoing(),
            default => null,
        };

        if (array_key_exists('is_visible', $filters) && $filters['is_visible'] !== null && $filters['is_visible'] !== '') {
            $query->where($table.'.is_visible', filter_var($filters['is_visible'], FILTER_VALIDATE_BOOLEAN));
        }

        if (! empty($filters['exhibition_category_id'])) {
            $query->where($table.'.exhibition_category_id', (int) $filters['exhibition_category_id']);
        }

        if (! empty($filters['after_end'])) {
            $query->where($table.'.after_end', (string) $filters['after_end']);
        }

        // 검색 대상 — all(기본)은 제목·주소 이름 둘 다. 제목은 다국어 JSON 글이라 칸 전체에서 찾는다
        if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
            $like = '%'.trim((string) $filters['search']).'%';
            match ($filters['search_field'] ?? 'all') {
                'title' => $query->where($table.'.title', 'like', $like),
                'slug' => $query->where($table.'.slug', 'like', $like),
                default => $query->where(fn ($q) => $q->where($table.'.title', 'like', $like)->orWhere($table.'.slug', 'like', $like)),
            };
        }

        // 기간 — 목록이 등록일·시작/종료 일시를 모두 사이트 시간대로 그리므로 그 하루로 자른다(보이는 날짜와 맞게)
        $dateColumn = in_array($filters['date_type'] ?? null, self::DATE_COLUMNS, true) ? $filters['date_type'] : 'created_at';
        $this->applyDateRangeFilterInTimezone(
            $query,
            $table.'.'.$dateColumn,
            $filters['start_date'] ?? null,
            $filters['end_date'] ?? null,
            TimezoneHelper::getSiteTimezone(),
        );

        $sortBy = in_array($filters['sort_by'] ?? null, self::SORTABLE, true) ? $filters['sort_by'] : 'created_at';
        $direction = ($filters['sort_order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($table.'.'.$sortBy, $direction)->orderBy($table.'.id', $direction);

        // audit:allow repository-paginate-column-pruning reason: 기획전 관리 목록은 운영자가 만든 수십~수백 건이라 OFFSET 이 깊어지지 않는다
        return BoundedPaginator::paginate($query, perPage: $perPage, resultCap: PaginationLimits::resultCap('admin.exhibitions'));
    }

    /**
     * {@inheritDoc}
     */
    public function findById(int $id, array $relations = []): ?Exhibition
    {
        return $this->model->newQuery()->with($relations)->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function findByIds(array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        return $this->model->newQuery()->whereKey($ids)->get();
    }

    /**
     * {@inheritDoc}
     */
    public function updateVisibility(array $ids, bool $isVisible): int
    {
        if ($ids === []) {
            return 0;
        }

        // 이미 같은 값인 행은 건드리지 않는다 — 수정 시각·활동 로그가 바뀌지 않은 행까지 번지지 않게
        return $this->model->newQuery()->whereKey($ids)->where('is_visible', '!=', $isVisible)->update(['is_visible' => $isVisible]);
    }

    /**
     * {@inheritDoc}
     */
    public function findPublicBySlug(string $slug): ?Exhibition
    {
        return $this->model->newQuery()->with(['category', 'images', 'tabs'])->publiclyVisible()->where('slug', $slug)->first();
    }

    /**
     * {@inheritDoc}
     */
    public function paginatePublic(?int $categoryId, int $perPage): LengthAwarePaginator
    {
        $table = $this->model->getTable();
        $now = now();
        $grammar = $this->model->newQuery()->getQuery()->getGrammar();
        $endsAt = $grammar->wrap($table.'.ends_at');
        $startsAt = $grammar->wrap($table.'.starts_at');

        $query = $this->model->newQuery()
            ->with(['images'])
            ->publiclyVisible()
            ->when($categoryId !== null, fn ($q) => $q->where($table.'.exhibition_category_id', $categoryId))
            // 진행 중 먼저(종료일이 없거나 지나지 않음) → 진행 중은 시작일 최근순 → 종료는 종료일 최근순
            ->orderByRaw('CASE WHEN '.$endsAt.' IS NULL OR '.$endsAt.' >= ? THEN 0 ELSE 1 END', [$now])
            ->orderByRaw('CASE WHEN '.$endsAt.' IS NULL OR '.$endsAt.' >= ? THEN COALESCE('.$startsAt.', '.$grammar->wrap($table.'.created_at').') END DESC', [$now])
            ->orderByDesc($table.'.ends_at')
            ->orderByDesc($table.'.id');

        // audit:allow repository-paginate-column-pruning reason: 사용자 기획전 목록은 보이는 기획전(수십 건)만이라 OFFSET 이 깊어지지 않는다
        return BoundedPaginator::paginate($query, perPage: $perPage, resultCap: PaginationLimits::resultCap('shop.exhibitions'));
    }

    /**
     * {@inheritDoc}
     */
    public function create(array $data): Exhibition
    {
        return $this->model->newQuery()->create($data);
    }

    /**
     * {@inheritDoc}
     */
    public function update(Exhibition $exhibition, array $data): Exhibition
    {
        $exhibition->fill($data)->save();

        return $exhibition;
    }

    /**
     * {@inheritDoc}
     */
    public function delete(Exhibition $exhibition): bool
    {
        return (bool) $exhibition->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function incrementViewCount(int $id): void
    {
        // increment 는 updated_at 을 함께 바꾼다 — 조회는 기획전 수정이 아니므로 칸 하나만 올린다
        $this->model->newQuery()->whereKey($id)->toBase()->increment('view_count');
    }

    /**
     * {@inheritDoc}
     */
    public function clearCategory(int $categoryId): int
    {
        return $this->model->newQuery()->where('exhibition_category_id', $categoryId)->update(['exhibition_category_id' => null]);
    }

    /**
     * {@inheritDoc}
     */
    public function ongoingExhibitionIdsByProduct(array $productIds): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        if ($productIds === []) {
            return [];
        }

        // 진행 중 기획전 ID 를 전부 꺼내지 않고 하위 질의로 건다 — 결과 행은 넘겨받은 상품 ID 의 연결 줄로 묶인다
        $ongoing = $this->model->newQuery()->select('id')->where('is_visible', true)->ongoing();

        $map = [];
        foreach (ExhibitionProduct::query()->whereIn('product_id', $productIds)->whereIn('exhibition_id', $ongoing)
            ->orderBy('exhibition_id')->get(['product_id', 'exhibition_id']) as $row) {
            $map[(int) $row->product_id] ??= [];
            if (! in_array((int) $row->exhibition_id, $map[(int) $row->product_id], true)) {
                $map[(int) $row->product_id][] = (int) $row->exhibition_id;
            }
        }

        return $map;
    }

    /**
     * {@inheritDoc}
     */
    public function streamPublicForSitemap(): iterable
    {
        return $this->model->newQuery()->publiclyVisible()->select(['id', 'slug', 'updated_at', 'is_visible', 'starts_at', 'ends_at', 'after_end'])
            ->orderBy('id')->lazyById(200);
    }
}
