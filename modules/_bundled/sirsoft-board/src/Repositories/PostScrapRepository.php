<?php

namespace Modules\Sirsoft\Board\Repositories;

use App\Helpers\PermissionHelper;
use App\Models\User;
use App\Repositories\Concerns\FiltersByDateRange;
use App\Repositories\Concerns\PaginatesWithDeferredJoin;
use App\Search\KeywordSearch;
use App\Support\Query\PaginationLimits;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Board\DisplayName\BoardDisplayNames;
use Modules\Sirsoft\Board\Models\PostScrap;
use Modules\Sirsoft\Board\Repositories\Contracts\PostScrapRepositoryInterface;
use Modules\Sirsoft\Board\Support\PostBodySearchScope;

/**
 * 게시글 스크랩 Repository 구현체
 */
class PostScrapRepository implements PostScrapRepositoryInterface
{
    use FiltersByDateRange;
    use PaginatesWithDeferredJoin;

    /**
     * 관리자 스크랩 목록의 스코프 기준 권한 식별자
     */
    private const ADMIN_VIEW_PERMISSION = 'sirsoft-board.scraps.view';

    /**
     * PostScrapRepository 생성자
     *
     * @param  PostScrap  $model  스크랩 모델
     */
    public function __construct(
        protected PostScrap $model
    ) {}

    /**
     * {@inheritDoc}
     */
    public function toggle(int $userId, int $postId, ?int $boardId = null): array
    {
        $existing = $this->model
            ->where('user_id', $userId)
            ->where('post_id', $postId)
            ->first();

        if ($existing) {
            $existing->delete();

            return ['added' => false, 'scrap' => null];
        }

        $scrap = $this->model->create([
            'user_id' => $userId,
            'post_id' => $postId,
            'board_id' => $boardId,
        ]);

        return ['added' => true, 'scrap' => $scrap];
    }

    /**
     * {@inheritDoc}
     */
    public function deleteByIdAndUser(int $id, int $userId): ?PostScrap
    {
        $scrap = $this->model
            ->where('id', $id)
            ->where('user_id', $userId)
            ->first();

        if (! $scrap) {
            return null;
        }

        $scrap->delete();

        return $scrap;
    }

    /**
     * {@inheritDoc}
     */
    public function isScraped(int $userId, int $postId): bool
    {
        return $this->model
            ->where('user_id', $userId)
            ->where('post_id', $postId)
            ->exists();
    }

    /**
     * {@inheritDoc}
     */
    public function paginateByUser(
        int $userId,
        int $perPage = 20,
        ?string $search = null,
        string $searchField = self::SEARCH_FIELD_DEFAULT,
        array $excludedBoardIds = [],
        ?PostBodySearchScope $bodyScope = null
    ): LengthAwarePaginator {
        $query = $this->model
            ->where('user_id', $userId)
            // 원글이 소프트 삭제돼도 카드를 "삭제된 게시글" 로 표시하므로 withTrashed 로 함께 싣는다.
            ->with([
                'post' => fn ($q) => $q->withTrashed(),
                'post.user',
                'board',
            ]);

        $this->applyBoardVisibility($query, $excludedBoardIds);

        if ($search !== null && trim($search) !== '') {
            $keyword = $this->escapeLikeKeyword(trim($search));
            $columns = match ($searchField) {
                'title' => ['title'],
                'content' => ['content'],
                default => ['title', 'content'],
            };

            // whereHas 는 기본적으로 소프트 삭제된 원글을 제외한다 — 삭제된 원글은 응답에서
            // title 자체가 노출되지 않으므로(PostScrapResource), 검색 대상에서도 자연스럽게 빠진다.
            // board_posts 에는 (title, content) 복합 FULLTEXT 만 있어 단일 컬럼 MATCH 가 불가능하므로
            // LIKE 로 매칭한다 — where(user_id) 로 한 회원의 스크랩까지 이미 좁혀진 집합이라 충분하다.
            // 담은 뒤 글이 비밀·블라인드가 될 수 있으므로, 본문으로는 볼 수 있는 글만 걸린다(KVE-2026-3719).
            $bodyScope ??= new PostBodySearchScope($userId);
            $query->whereHas('post', fn (Builder $p) => $p->where(function (Builder $w) use ($columns, $keyword, $bodyScope) {
                foreach ($columns as $column) {
                    $w->orWhere(function (Builder $c) use ($column, $keyword, $bodyScope) {
                        $c->where($column, 'like', "%{$keyword}%");
                        if ($column === 'content') {
                            $bodyScope->whereReadable($c);
                        }
                    });
                }
            }));

            // 검색 결과에서는 스크랩이 중지된 게시판(use_scrap=false)도 제외한다.
            // 기본 목록에서는 배지로 구분해 남기지만, 검색은 "지금 유효한 스크랩" 을 찾는
            // 행위이므로 중지된 게시판의 글을 결과에 넣지 않는다.
            // is_active 와 읽기 권한은 applyBoardVisibility() 가 검색 여부와 무관하게 건다.
            $query->whereHas('board', fn (Builder $b) => $b->where('use_scrap', true));
        }

        return $query
            ->orderByDesc('created_at')
            // 전순서 보장 — 한 번에 여러 건을 담았을 때의 created_at 동률 대비
            ->orderByDesc('id')
            // audit:allow repository-paginate-column-pruning reason: 사용자 1명에 종속된 스크랩 목록 —
            // where(user_id) 로 이미 좁혀지고, 피벗 성격의 테이블이라 넓은 컬럼이 없다
            ->paginate($perPage);
    }

    /**
     * 스크랩 목록 쿼리에 게시판 가시성 조건을 겁니다.
     *
     * 비활성 게시판과 읽기 권한을 잃은 게시판의 스크랩을 뺀다. 게시판이 삭제돼
     * `board_id` 가 NULL 인 행은 **보존한다** — 그 행은 「삭제된 게시글」 카드로 남아야 하고,
     * SQL 에서 `NULL NOT IN (...)` 은 NULL 이라 `whereNotIn` 만 쓰면 함께 사라진다.
     *
     * @param  Builder  $query  대상 쿼리
     * @param  array<int, int>  $excludedBoardIds  제외할 게시판 ID
     * @return void 반환값 없음
     */
    private function applyBoardVisibility(Builder $query, array $excludedBoardIds): void
    {
        $query->where(function (Builder $outer) use ($excludedBoardIds) {
            $outer->whereNull('board_id')
                ->orWhere(function (Builder $inner) use ($excludedBoardIds) {
                    $inner->whereHas('board', fn (Builder $b) => $b->where('is_active', true));

                    if ($excludedBoardIds !== []) {
                        $inner->whereNotIn('board_id', $excludedBoardIds);
                    }
                });
        });
    }

    /**
     * {@inheritDoc}
     */
    public function deleteManyByIdsAndUser(array $ids, int $userId): Collection
    {
        $scraps = $this->model
            ->where('user_id', $userId)
            ->whereIn('id', $ids)
            ->get(['id', 'user_id', 'post_id', 'board_id']);

        if ($scraps->isEmpty()) {
            return $scraps;
        }

        $this->model->whereIn('id', $scraps->pluck('id')->all())->delete();

        return $scraps;
    }

    /**
     * {@inheritDoc}
     */
    public function paginateForAdmin(array $filters, int $perPage = 20, ?PostBodySearchScope $bodyScope = null): Paginator
    {
        $table = $this->model->getTable();
        $query = $this->model->newQuery();

        if (! empty($filters['user_id'])) {
            $query->where("{$table}.user_id", (int) $filters['user_id']);
        }

        if (! empty($filters['board_id'])) {
            $query->where("{$table}.board_id", (int) $filters['board_id']);
        }

        // 목록은 스크랩일을 보는 사람의 시간대로 그린다 — 같은 하루로 자른다.
        $this->applyViewerDateRangeFilter(
            $query,
            "{$table}.created_at",
            $filters['scrapped_at_from'] ?? null,
            $filters['scrapped_at_to'] ?? null
        );

        // 스크랩 조회 권한만으로 볼 수 없는 글이 본문으로 걸리지 않게 한다(KVE-2026-3719)
        $this->applyAdminSearch($query, (string) ($filters['search_field'] ?? 'all'), $filters['search'] ?? null, $bodyScope ?? new PostBodySearchScope(null));

        // 스크랩 조회 권한의 스코프(본인만·소유역할)를 목록에 건다 — 라우트에 모델이 없어 미들웨어가 걸러 주지 않는다
        PermissionHelper::applyPermissionScope($query, self::ADMIN_VIEW_PERMISSION);

        $direction = strtolower((string) ($filters['sort_order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        return $this->paginateWithDeferredJoin(
            query: $query,
            columns: ["{$table}.*"],
            sort: [['column' => 'created_at', 'direction' => $direction]],
            perPage: $perPage,
            relations: [
                'user:'.User::displayColumns(),
                'board:id,slug,name,is_active,use_scrap',
                'post' => fn ($p) => $p->withTrashed()->select(['id', 'board_id', 'user_id', 'title', 'status', 'author_name', 'deleted_at']),
                'post.user:'.User::displayColumns(),
            ],
            resultCap: PaginationLimits::resultCap('admin.scraps'),
        );
    }

    /**
     * 관리자 목록의 검색 조건을 적용합니다.
     *
     * all 은 게시글 제목·내용 + 게시판명 + 회원(이름·이메일) + 작성자명을 OR 로 묶는다.
     * 단일 컬럼 분기는 board_posts 에 단일 컬럼 FULLTEXT 가 없어 LIKE 로 처리한다
     * (KeywordSearch 는 복합 FULLTEXT 가 있는 2컬럼 호출에만 쓴다).
     *
     * @param  Builder  $query  대상 쿼리
     * @param  string  $field  검색 대상 (IndexScrapRequest::SEARCH_FIELDS)
     * @param  string|null  $search  검색어
     * @param  PostBodySearchScope  $bodyScope  본문으로 걸려도 되는 범위
     * @return void
     */
    private function applyAdminSearch(Builder $query, string $field, ?string $search, PostBodySearchScope $bodyScope): void
    {
        if ($search === null || trim($search) === '') {
            return;
        }

        $raw = trim($search);
        $keyword = $this->escapeLikeKeyword($raw);

        match ($field) {
            'post_title' => $query->whereHas(
                'post',
                fn (Builder $p) => $p->withTrashed()->where('title', 'like', "%{$keyword}%")
            ),
            'post_content' => $query->whereHas(
                'post',
                function (Builder $p) use ($keyword, $bodyScope) {
                    $p->withTrashed()->where('content', 'like', "%{$keyword}%");
                    $bodyScope->whereReadable($p);
                }
            ),
            // 게시판명은 로케일별 JSON 컬럼이라 LIKE 로 로케일 무관 매칭한다.
            'board_name' => $query->whereHas(
                'board',
                fn (Builder $b) => $b->where('name', 'like', "%{$keyword}%")
            ),
            // 스크랩한 회원: 이름, 닉네임, 이메일
            'member' => $query->whereHas('user', fn (Builder $u) => $this->whereMemberMatches($u, $raw, $keyword)),
            // 원글 작성자: 비회원은 입력한 이름, 회원은 이름과 닉네임
            'author_name' => $query->whereHas('post', fn (Builder $p) => $p->withTrashed()->where(
                fn (Builder $w) => $this->whereAuthorMatches($w, $raw)
            )),
            default => $query->where(function (Builder $outer) use ($raw, $keyword, $bodyScope) {
                $outer->whereHas('post', fn (Builder $p) => $p->withTrashed()->where(
                    function (Builder $w) use ($raw, $keyword, $bodyScope) {
                        // 볼 수 있는 글은 제목·본문으로, 나머지는 제목으로만 걸린다
                        $w->where(function (Builder $readable) use ($raw, $bodyScope) {
                            $bodyScope->whereReadable($readable);
                            KeywordSearch::apply($readable, ['title', 'content'], $raw, 'and');
                        });
                        if (! $bodyScope->isUnrestricted()) {
                            $w->orWhere('title', 'like', "%{$keyword}%");
                        }
                    }
                ))
                    ->orWhereHas('board', fn (Builder $b) => $b->where('name', 'like', "%{$keyword}%"))
                    ->orWhereHas('user', fn (Builder $u) => $this->whereMemberMatches($u, $raw, $keyword))
                    ->orWhereHas('post', fn (Builder $p) => $p->withTrashed()->where(
                        fn (Builder $w) => $this->whereAuthorMatches($w, $raw)
                    ));
            }),
        };
    }

    /**
     * 회원 쿼리에 「이름, 닉네임, 이메일 가운데 하나가 검색어를 포함」 조건을 겁니다 (관리자 목록의 회원 검색).
     *
     * @param  Builder  $users  회원 쿼리
     * @param  string  $raw  원 검색어
     * @param  string  $keyword  LIKE 이스케이프한 검색어
     * @return Builder 조건을 건 쿼리
     */
    private function whereMemberMatches(Builder $users, string $raw, string $keyword): Builder
    {
        return $users->where(function (Builder $w) use ($raw, $keyword) {
            app(BoardDisplayNames::class)->constrainUsersForAdmin($w, $raw);
            $w->orWhere('email', 'like', "%{$keyword}%");
        });
    }

    /**
     * 글 쿼리에 「작성자가 검색어를 포함」 조건을 겁니다 (관리자 목록의 원글 작성자 검색).
     *
     * 비회원 글은 입력한 이름을, 회원 글은 회원의 이름과 닉네임을 찾는다.
     *
     * @param  Builder  $posts  글 쿼리의 조건 묶음
     * @param  string  $raw  원 검색어
     * @return Builder 조건을 건 쿼리
     */
    private function whereAuthorMatches(Builder $posts, string $raw): Builder
    {
        return app(BoardDisplayNames::class)->applyAdminSearch($posts, $raw, ['guest_column' => 'author_name']);
    }

    /**
     * {@inheritDoc}
     */
    public function findById(int $id): ?PostScrap
    {
        return $this->model->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function findManyByIds(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return $this->model->whereIn('id', $ids)->get(['id', 'user_id', 'post_id', 'board_id']);
    }

    /**
     * {@inheritDoc}
     */
    public function deleteById(int $id): ?PostScrap
    {
        $scrap = $this->model->find($id);

        if (! $scrap) {
            return null;
        }

        $scrap->delete();

        return $scrap;
    }

    /**
     * {@inheritDoc}
     */
    public function deleteManyByIds(array $ids): Collection
    {
        $scraps = $this->model
            ->whereIn('id', $ids)
            ->get(['id', 'user_id', 'post_id', 'board_id']);

        if ($scraps->isEmpty()) {
            return $scraps;
        }

        $this->model->whereIn('id', $scraps->pluck('id')->all())->delete();

        return $scraps;
    }

    /**
     * {@inheritDoc}
     */
    public function deleteByPostIds(array $postIds): int
    {
        if ($postIds === []) {
            return 0;
        }

        return $this->model->newQuery()->whereIn('post_id', $postIds)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteByUser(int $userId): Collection
    {
        // audit:allow query-unbounded-get reason: 삭제되는 회원 한 명의 스크랩만 고른다 — 행 수가 그 회원의 스크랩 행위에 묶이고 네 열만 읽는다
        $scraps = $this->model
            ->where('user_id', $userId)
            ->get(['id', 'user_id', 'post_id', 'board_id']);

        if ($scraps->isEmpty()) {
            return $scraps;
        }

        // 읽은 행만 지운다 — 조회 뒤에 생긴 행까지 지우면 반환 목록에 없어 scrap_count 재계산에서 빠진다
        foreach ($scraps->pluck('id')->chunk(1000) as $ids) {
            $this->model->whereIn('id', $ids->all())->delete();
        }

        return $scraps;
    }

    /**
     * {@inheritDoc}
     */
    public function summaryByUser(int $userId): array
    {
        $row = $this->model
            ->where('user_id', $userId)
            ->selectRaw('COUNT(*) as aggregate_count, MAX(created_at) as latest_scrapped_at')
            ->first();

        return [
            'count' => (int) ($row->aggregate_count ?? 0),
            'latest_scrapped_at' => $row?->latest_scrapped_at
                ? Carbon::parse($row->latest_scrapped_at)
                : null,
        ];
    }

    /**
     * LIKE 쿼리용 키워드를 이스케이프합니다.
     * MySQL LIKE 와일드카드 문자(%, _)를 이스케이프하여 특수문자 검색을 가능하게 합니다.
     *
     * @param  string  $keyword  검색 키워드
     * @return string 이스케이프된 키워드
     */
    private function escapeLikeKeyword(string $keyword): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword);
    }

    /**
     * {@inheritDoc}
     */
    public function moveToBoardByPostIds(array $postIds, int $boardId): int
    {
        return $postIds === [] ? 0 : $this->model->newQuery()->whereIn('post_id', $postIds)->toBase()->update(['board_id' => $boardId]);
    }
}
