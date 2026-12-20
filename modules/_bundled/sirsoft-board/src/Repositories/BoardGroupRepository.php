<?php

namespace Modules\Sirsoft\Board\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardGroupRepositoryInterface;

/**
 * 게시판 그룹 저장소
 */
class BoardGroupRepository implements BoardGroupRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function query(): Builder
    {
        return BoardGroup::query();
    }

    /**
     * {@inheritDoc}
     */
    public function findById(int $id): ?BoardGroup
    {
        return BoardGroup::find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function findBySlug(string $slug): ?BoardGroup
    {
        return BoardGroup::where('slug', $slug)->first();
    }

    /**
     * {@inheritDoc}
     */
    public function findByIds(array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        return BoardGroup::whereIn('id', array_values(array_unique(array_map('intval', $ids))))->get()->keyBy('id');
    }

    /**
     * {@inheritDoc}
     */
    public function allOrdered(): Collection
    {
        return BoardGroup::orderBy('display_order')->orderBy('id')->get();
    }

    /**
     * {@inheritDoc}
     */
    public function activeOrdered(): Collection
    {
        return BoardGroup::where('is_active', true)->orderBy('display_order')->orderBy('id')->get();
    }

    /**
     * {@inheritDoc}
     */
    public function paginateForAdmin(Builder $query, array $filters): LengthAwarePaginator
    {
        if (! empty($filters['search'])) {
            $search = (string) $filters['search'];
            $locales = config('app.translatable_locales', ['ko', 'en']);
            $query->where(function (Builder $q) use ($search, $locales): void {
                $q->where('slug', 'like', "%{$search}%");
                foreach ($locales as $locale) {
                    $q->orWhere("name->{$locale}", 'like', "%{$search}%");
                }
            });
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        if (array_key_exists('use_access_restriction', $filters) && $filters['use_access_restriction'] !== null && $filters['use_access_restriction'] !== '') {
            $query->where('use_access_restriction', filter_var($filters['use_access_restriction'], FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 200);

        // 목록 응답(BoardGroupResource)과 범위 판정(checkScopeAccess 의 소유자 created_by)이 쓰는 컬럼만
        $table = $query->getModel()->getTable();
        $columns = array_map(fn (string $column) => "{$table}.{$column}", ['id', 'slug', 'name', 'description', 'display_order', 'is_active', 'use_access_restriction', 'created_by', 'created_at', 'updated_at']);

        // select 를 먼저 둔다 — withCount 는 컬럼이 비어 있으면 `*` 를 채우므로 paginate 의 컬럼 인자만으로는 줄지 않는다
        return $query->select($columns)
            ->withCount('boards')
            ->withCount('accessEntries')
            ->orderBy('display_order')
            ->orderBy('id')
            ->paginate($perPage, $columns);
    }

    /**
     * {@inheritDoc}
     */
    public function create(array $data): BoardGroup
    {
        return BoardGroup::create($data);
    }

    /**
     * {@inheritDoc}
     */
    public function update(BoardGroup $group, array $data): BoardGroup
    {
        $group->fill($data)->save();

        return $group->refresh();
    }

    /**
     * {@inheritDoc}
     */
    public function delete(BoardGroup $group): void
    {
        $group->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function reorder(array $ids): void
    {
        foreach (array_values($ids) as $index => $id) {
            DB::table((new BoardGroup)->getTable())->where('id', (int) $id)->update(['display_order' => $index + 1, 'updated_at' => now()]);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function nextDisplayOrder(): int
    {
        return ((int) BoardGroup::max('display_order')) + 1;
    }

    /**
     * {@inheritDoc}
     */
    public function allSlugs(): array
    {
        return BoardGroup::query()->pluck('slug')->map(fn ($s) => (string) $s)->all();
    }

    /**
     * {@inheritDoc}
     */
    public function restrictedSlugsById(): array
    {
        return BoardGroup::query()
            ->where('use_access_restriction', true)
            ->pluck('slug', 'id')
            ->mapWithKeys(fn ($slug, $id) => [(int) $id => (string) $slug])
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function boardRowsInGroups(array $groupIds): \Illuminate\Support\Collection
    {
        if ($groupIds === []) {
            return collect();
        }

        return DB::table('boards')
            ->whereIn('board_group_id', array_map('intval', $groupIds))
            ->get(['id', 'slug', 'board_group_id']);
    }

    /**
     * {@inheritDoc}
     */
    public function idsBySlugs(array $slugs): array
    {
        if ($slugs === []) {
            return [];
        }

        return BoardGroup::query()->whereIn('slug', $slugs)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
