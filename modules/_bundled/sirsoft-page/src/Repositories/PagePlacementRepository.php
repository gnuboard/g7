<?php

namespace Modules\Sirsoft\Page\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Sirsoft\Page\Models\PagePlacement;
use Modules\Sirsoft\Page\Repositories\Contracts\PagePlacementRepositoryInterface;

/**
 * 페이지 화면 노출 배치 Repository
 */
class PagePlacementRepository implements PagePlacementRepositoryInterface
{
    /**
     * 관리 화면이 페이지에서 읽는 컬럼 — 본문은 읽지 않는다
     */
    private const PAGE_LIST_COLUMNS = 'page:id,slug,title,published,created_by';

    /**
     * ID 로 배치를 조회합니다(페이지 포함).
     *
     * @param  int  $id  배치 ID
     * @return PagePlacement 배치
     *
     * @throws ModelNotFoundException 없을 때
     */
    public function findOrFail(int $id): PagePlacement
    {
        return PagePlacement::with(self::PAGE_LIST_COLUMNS)->findOrFail($id);
    }

    /**
     * ID 목록의 배치를 조회합니다(페이지 포함).
     *
     * @param  array<int, int>  $ids  배치 ID 목록
     * @return Collection<int, PagePlacement> 배치 목록
     */
    public function findMany(array $ids): Collection
    {
        return PagePlacement::with(self::PAGE_LIST_COLUMNS)->whereIn('id', $ids)->get();
    }

    /**
     * 자리에 올린 배치를 순서대로 조회합니다(페이지 포함, 관리 화면용).
     *
     * @param  string  $position  자리 키
     * @return Collection<int, PagePlacement> 배치 목록
     */
    public function forPosition(string $position): Collection
    {
        return PagePlacement::with(self::PAGE_LIST_COLUMNS)
            ->where('position', $position)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * 자리에서 사이트에 나갈 후보를 순서대로 조회합니다 — 켜져 있고 페이지가 발행된 것만.
     *
     * @param  string  $position  자리 키
     * @return Collection<int, PagePlacement> 배치 목록(페이지 포함)
     */
    public function exposedForPosition(string $position): Collection
    {
        return PagePlacement::with('page')
            ->where('position', $position)
            ->where('is_active', true)
            ->whereHas('page', fn ($query) => $query->where('published', true))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * 페이지가 올라가 있는 배치를 조회합니다.
     *
     * @param  int  $pageId  페이지 ID
     * @return Collection<int, PagePlacement> 배치 목록
     */
    public function forPage(int $pageId): Collection
    {
        return PagePlacement::with(self::PAGE_LIST_COLUMNS)->where('page_id', $pageId)->orderBy('id')->get();
    }

    /**
     * 자리에 올린 항목 수를 반환합니다.
     *
     * @param  string  $position  자리 키
     * @return int 항목 수
     */
    public function countForPosition(string $position): int
    {
        return PagePlacement::where('position', $position)->count();
    }

    /**
     * 자리별 올린 항목 수와 켜진 항목 수를 반환합니다.
     *
     * @return array<string, array{total: int, active: int}> 자리 키 => 수
     */
    public function countsByPosition(): array
    {
        $counts = [];
        $rows = PagePlacement::query()
            // boolean 을 숫자와 비교하지 않는다 — 바인딩 값으로 넘겨 DB 별 boolean 표현을 드라이버가 맞추게 한다
            ->selectRaw('position, COUNT(*) as total, SUM(CASE WHEN is_active = ? THEN 1 ELSE 0 END) as active', [true])
            ->groupBy('position')
            ->get();
        foreach ($rows as $row) {
            $counts[(string) $row->position] = ['total' => (int) $row->total, 'active' => (int) $row->active];
        }

        return $counts;
    }

    /**
     * 그 페이지가 그 자리에 이미 올라가 있는지 반환합니다.
     *
     * @param  string  $position  자리 키
     * @param  int  $pageId  페이지 ID
     * @return bool 올라가 있으면 true
     */
    public function existsFor(string $position, int $pageId): bool
    {
        return PagePlacement::where('position', $position)->where('page_id', $pageId)->exists();
    }

    /**
     * 자리의 마지막 순서 값을 반환합니다.
     *
     * @param  string  $position  자리 키
     * @return int 마지막 순서 (없으면 0)
     */
    public function maxSortOrder(string $position): int
    {
        return (int) PagePlacement::where('position', $position)->max('sort_order');
    }

    /**
     * 배치를 만듭니다.
     *
     * @param  array<string, mixed>  $data  배치 값
     * @return PagePlacement 만든 배치
     */
    public function create(array $data): PagePlacement
    {
        return PagePlacement::create($data)->load(self::PAGE_LIST_COLUMNS);
    }

    /**
     * 배치를 고칩니다.
     *
     * @param  PagePlacement  $placement  배치
     * @param  array<string, mixed>  $data  바꿀 값
     * @return PagePlacement 고친 배치
     */
    public function update(PagePlacement $placement, array $data): PagePlacement
    {
        $placement->update($data);

        return $placement;
    }

    /**
     * 배치를 지웁니다.
     *
     * @param  PagePlacement  $placement  배치
     * @return bool 지웠으면 true
     */
    public function delete(PagePlacement $placement): bool
    {
        return (bool) $placement->delete();
    }

    /**
     * 페이지의 배치를 모두 지웁니다.
     *
     * @param  int  $pageId  페이지 ID
     * @return int 지운 행 수
     */
    public function deleteByPageId(int $pageId): int
    {
        return PagePlacement::where('page_id', $pageId)->delete();
    }

    /**
     * 자리 안 순서를 받은 순서대로 다시 매깁니다 — 받지 않은 항목은 그 뒤에 원래 순서대로 둔다.
     *
     * @param  string  $position  자리 키
     * @param  array<int, int>  $ids  새 순서의 배치 ID
     * @return void 반환값 없음
     */
    public function reorder(string $position, array $ids): void
    {
        $existing = PagePlacement::where('position', $position)->orderBy('sort_order')->orderBy('id')->pluck('id')->all();
        $ordered = array_values(array_unique(array_map('intval', $ids)));
        $ordered = [...array_intersect($ordered, $existing), ...array_diff($existing, $ordered)];

        foreach (array_values($ordered) as $index => $id) {
            PagePlacement::where('id', $id)->where('position', $position)->update(['sort_order' => $index + 1]);
        }
    }

    /**
     * 배치가 한 건이라도 있는 자리 키 목록을 반환합니다.
     *
     * @return array<int, string> 자리 키
     */
    public function positionKeys(): array
    {
        return PagePlacement::query()->distinct()->orderBy('position')->pluck('position')->all();
    }
}
