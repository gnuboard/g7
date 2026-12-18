<?php

namespace Modules\Sirsoft\Board\Repositories;

use App\Repositories\Concerns\FiltersByDateRange;
use App\Support\Query\BoundedCount;
use App\Support\Query\BoundedPage;
use App\Support\Query\BoundedPaginator;
use App\Support\Query\PaginationLimits;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\BoardNew;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Concerns\AppliesCrossBoardReadScope;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardNewRepositoryInterface;
use Modules\Sirsoft\Board\Support\PostQueryExtensions;

/**
 * 새글 모음 집계 테이블(board_new) 데이터 접근
 *
 * 쪽나눔 상한의 컨텍스트 이름은 `board.new` 다 — 검색 상한을 그대로 쓰면 둘 중 하나를 조정할 때
 * 다른 쪽이 끌려간다.
 */
class BoardNewRepository implements BoardNewRepositoryInterface
{
    use AppliesCrossBoardReadScope;
    use FiltersByDateRange;

    /**
     * 쪽나눔 상한 컨텍스트 이름 (확장이 `core.pagination.filter_*` 로 조정할 때 쓰는 키)
     */
    public const PAGINATION_CONTEXT = 'board.new';

    /**
     * {@inheritDoc}
     */
    public function record(string $newableType, int $newableId, int $boardId, ?int $userId, DateTimeInterface|string|null $createdAt): void
    {
        BoardNew::query()->firstOrCreate(
            ['newable_type' => $newableType, 'newable_id' => $newableId],
            ['board_id' => $boardId, 'user_id' => $userId, 'created_at' => $createdAt ?? now()],
        );
    }

    /**
     * {@inheritDoc}
     */
    public function deleteByBoard(int $boardId): int
    {
        return BoardNew::query()->where('board_id', $boardId)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function getNewList(
        array $boardIds,
        array $filters,
        int $perPage,
        int $page,
        array $readScope,
        array $secretHiddenBoardIds,
        ?PostQueryExtensions $extensions = null
    ): BoundedPage {
        $query = $this->buildListQuery($boardIds, $filters, $readScope, $secretHiddenBoardIds, $extensions)
            // 대상과 그 게시판·부모 글을 유형별로 필요한 것만 같이 읽는다
            // 작성자 이름과 부모 글 제목까지 함께 읽는다 — 빠뜨리면 항목마다 쿼리가 더 나간다(N+1)
            ->with(['newable' => fn (MorphTo $m) => $m->morphWith([
                Post::class => ['board', 'user'],
                Comment::class => ['board', 'user', 'post'],
            ])])
            // 정렬 마지막이 id 라 전순서가 보장된다 — 동률 구간에서 행이 겹치거나 빠지지 않는다
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        return BoundedPaginator::paginate(
            query: $query,
            perPage: $perPage,
            page: $page,
            resultCap: PaginationLimits::resultCap(self::PAGINATION_CONTEXT),
            // 컬럼 프루닝 — 화면이 실제로 읽는 것만
            columns: ['id', 'board_id', 'newable_type', 'newable_id', 'user_id', 'created_at'],
        );
    }

    /**
     * {@inheritDoc}
     */
    public function countNewList(
        array $boardIds,
        array $filters,
        array $readScope,
        array $secretHiddenBoardIds,
        ?PostQueryExtensions $extensions = null
    ): BoundedCount {
        return BoundedPaginator::count(
            $this->buildListQuery($boardIds, $filters, $readScope, $secretHiddenBoardIds, $extensions),
            PaginationLimits::resultCap(self::PAGINATION_CONTEXT),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function pruneOlderThan(DateTimeInterface|string $before, int $chunkSize = 500): int
    {
        $deleted = 0;

        do {
            $ids = BoardNew::query()
                ->where('created_at', '<', $before)
                ->orderBy('id')
                ->limit($chunkSize)
                ->pluck('id')
                ->all();

            if ($ids === []) {
                break;
            }

            $deleted += BoardNew::query()->whereIn('id', $ids)->delete();
        } while (count($ids) === $chunkSize);

        return $deleted;
    }

    /**
     * {@inheritDoc}
     */
    public function pruneOrphans(int $chunkSize = 500): int
    {
        $deleted = 0;
        $lastId = 0;

        do {
            $rows = BoardNew::query()
                ->where('id', '>', $lastId)
                ->orderBy('id')
                ->limit($chunkSize)
                ->get(['id', 'newable_type', 'newable_id']);

            if ($rows->isEmpty()) {
                break;
            }

            $lastId = (int) $rows->last()->id;
            $orphanIds = [];

            foreach ($rows->groupBy('newable_type') as $type => $group) {
                $ids = $group->pluck('newable_id')->map(fn ($id) => (int) $id)->all();
                $alive = $this->aliveIds((string) $type, $ids);

                foreach ($group as $row) {
                    if (! in_array((int) $row->newable_id, $alive, true)) {
                        $orphanIds[] = (int) $row->id;
                    }
                }
            }

            if ($orphanIds !== []) {
                $deleted += BoardNew::query()->whereIn('id', $orphanIds)->delete();
            }
        } while ($rows->count() === $chunkSize);

        return $deleted;
    }

    /**
     * {@inheritDoc}
     */
    public function countRows(?string $newableType = null): int
    {
        return BoardNew::query()
            ->when($newableType !== null, fn (Builder $q) => $q->where('newable_type', $newableType))
            ->count();
    }

    /**
     * 주어진 대상 유형에서 **아직 행이 남아 있는** ID 를 돌려줍니다 (소프트 삭제 포함).
     *
     * 소프트 삭제는 고아가 아니다 — 복구되면 다시 보여야 하므로 `withTrashed()` 로 센다.
     *
     * @param  string  $newableType  대상 모델 클래스
     * @param  array<int, int>  $ids  확인할 대상 ID
     * @return array<int, int> 살아 있는(행이 존재하는) ID
     */
    private function aliveIds(string $newableType, array $ids): array
    {
        $model = match ($newableType) {
            Post::class => Post::class,
            Comment::class => Comment::class,
            default => null,
        };

        // 모르는 유형은 고아로 보지 않는다 — 확장이 새 대상 유형을 넣었을 수 있고, 모르는 것을
        // 지우면 그 확장의 데이터를 말없이 파기한다(fail-safe).
        if ($model === null) {
            return $ids;
        }

        return $model::withTrashed()
            ->whereIn('id', $ids)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * 목록과 총 건수가 **같이 쓰는** 조건을 조립합니다.
     *
     * 목록과 건수가 다른 조건을 쓰면 「총 12건」인데 페이지에는 8건만 나오는 어긋남이 생긴다 —
     * 한 곳에서 만들어 둘 다 그것을 쓴다.
     *
     * @param  array<int, int>  $boardIds  열람 가능한 게시판 ID 집합
     * @param  array<string, mixed>  $filters  목록 필터
     * @param  array<string, mixed>  $readScope  읽기 스코프 명세
     * @param  array<int, int>  $secretHiddenBoardIds  비밀글을 목록에서 빼는 게시판 ID 집합
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건
     * @return Builder<BoardNew> 조건이 걸린 쿼리
     */
    private function buildListQuery(
        array $boardIds,
        array $filters,
        array $readScope,
        array $secretHiddenBoardIds,
        ?PostQueryExtensions $extensions = null
    ): Builder {
        $query = BoardNew::query()
            // 열람 가능한 게시판 집합을 쿼리에 밀어넣는다 — 빈 집합이면 결과도 비어야 한다
            ->whereIn('board_id', $boardIds);

        if (($filters['board_id'] ?? null) !== null) {
            $query->where('board_id', (int) $filters['board_id']);
        }

        if (($filters['user_id'] ?? null) !== null) {
            $query->where('user_id', (int) $filters['user_id']);
        }

        $typeFilter = $this->typeForView($filters['view'] ?? 'all');
        if ($typeFilter !== null) {
            $query->where('newable_type', $typeFilter);
        }

        $this->applyPeriodFilter($query, $filters['from'] ?? null, $filters['to'] ?? null);

        // 게시판별 읽기 스코프(본인만·소유역할)를 통합검색과 **같은 의미**로 건다
        $this->applyCrossBoardReadScope($query, $readScope);

        // 원본의 상태를 EXISTS 서브쿼리로 판정한다 — 집계 행에 상태를 복제하지 않는 설계의 핵심.
        // `$type` 은 `morphTo` 의 유형별 콜백 인자로, 글·댓글 각각에 조건이 따로 걸린다.
        $query->whereHasMorph('newable', [Post::class, Comment::class], function (Builder $q, string $type) use ($secretHiddenBoardIds) {
            $q->whereNull('deleted_at')
                ->where('status', PostStatus::Published->value);

            // 비밀글을 「목록에서 제외」로 설정한 게시판은 **열람자와 무관하게** 행 자체를 뺀다.
            // 열람자마다 달라지면 같은 주소의 총 건수와 페이지 경계가 사람마다 갈려 쪽나눔이 깨진다.
            if ($secretHiddenBoardIds !== []) {
                $q->where(fn (Builder $w) => $w->where('is_secret', false)
                    ->orWhereNotIn('board_id', $secretHiddenBoardIds));
            }

            // 댓글은 **부모 글도 함께 판정**한다. 댓글 행은 부모 글의 제목을 싣고 링크도 그 글로 가므로,
            // 부모를 보지 않으면 목록에서 뺀 글(블라인드·삭제·숨김 설정 비밀글)의 제목이 그 글의 댓글을
            // 통해 되돌아 들어오고, 링크는 열 수 없는 글을 가리킨다(2026-12-01 라이브 실측으로 발견).
            if ($type === Comment::class) {
                $q->whereExists(function ($sub) use ($secretHiddenBoardIds) {
                    $sub->selectRaw('1')
                        ->from((new Post)->getTable())
                        ->whereColumn('board_posts.id', 'board_comments.post_id')
                        ->whereNull('board_posts.deleted_at')
                        ->where('board_posts.status', PostStatus::Published->value);

                    if ($secretHiddenBoardIds !== []) {
                        $sub->where(fn ($w) => $w->where('board_posts.is_secret', false)
                            ->orWhereNotIn('board_posts.board_id', $secretHiddenBoardIds));
                    }
                });
            }
        });

        $extensions?->apply('board_new', $query);

        return $query;
    }

    /**
     * 기간 필터(`from`·`to`)를 겁니다.
     *
     * 화면(날짜 칸·빠른 단추)은 **날짜만** 보낸다. 날짜만 온 값은 보는 사람 시간대의 하루로 풀어, 시작일은
     * 그날 0시부터·종료일은 그날 끝까지 포함한다 — 날짜 문자열을 그대로 비교하면 `<= '2026-10-06'` 이
     * 그날 0시까지만 잡아 종료일 하루가 통째로 빠지고, 저장값이 UTC 라 한국 시간 새벽 글은 전날로 걸린다.
     * 시각까지 적은 값은 그 일시 그대로(저장값과 같은 UTC) 비교한다.
     *
     * @param  Builder<BoardNew>  $query  대상 쿼리
     * @param  mixed  $from  시작 (날짜 또는 일시, 없으면 null)
     * @param  mixed  $to  종료 (날짜 또는 일시, 없으면 null)
     * @return void 반환값 없음
     */
    private function applyPeriodFilter(Builder $query, mixed $from, mixed $to): void
    {
        $isDateOnly = static fn (mixed $value): bool => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) === 1;

        if ($from !== null && $from !== '') {
            $isDateOnly($from)
                ? $this->applyViewerDateRangeFilter($query, 'created_at', trim($from), null)
                : $query->where('created_at', '>=', $from);
        }

        if ($to !== null && $to !== '') {
            $isDateOnly($to)
                ? $this->applyViewerDateRangeFilter($query, 'created_at', null, trim($to))
                : $query->where('created_at', '<=', $to);
        }
    }

    /**
     * 화면 필터 `view` 를 대상 유형으로 바꿉니다.
     *
     * `posts` 는 **원글과 답글을 모두** 뜻한다 — 그누보드5 `new.php` 가 답글도 「새 글」로 세고,
     * 원글만 실으면 답변형 게시판에서 새 글이 보이지 않는다.
     *
     * @param  string  $view  `all`·`posts`·`comments`
     * @return class-string|null 대상 모델 클래스 (전체면 null)
     */
    private function typeForView(string $view): ?string
    {
        return match ($view) {
            'posts' => Post::class,
            'comments' => Comment::class,
            default => null,
        };
    }

    /**
     * {@inheritDoc}
     */
    public function updateBoardIdFor(string $newableType, array $newableIds, int $boardId): int
    {
        return $newableIds === []
            ? 0
            : BoardNew::query()->where('newable_type', $newableType)->whereIn('newable_id', $newableIds)->update(['board_id' => $boardId]);
    }
}
