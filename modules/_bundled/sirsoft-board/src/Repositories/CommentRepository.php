<?php

namespace Modules\Sirsoft\Board\Repositories;

use App\Helpers\PermissionHelper;
use App\Helpers\TimezoneHelper;
use App\Repositories\Concerns\PaginatesWithDeferredJoin;
use App\Support\Query\BoundedCount;
use App\Support\Query\BoundedPage;
use App\Support\Query\BoundedPaginator;
use App\Support\Query\PaginationLimits;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Enums\TriggerType;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\CommentRepositoryInterface;
use Modules\Sirsoft\Board\Support\PostContentGate;
use Modules\Sirsoft\Board\Traits\FormatsBoardDate;

/**
 * 댓글 Repository
 *
 * 댓글 데이터 접근 계층을 담당합니다.
 */
class CommentRepository implements CommentRepositoryInterface
{
    use FormatsBoardDate;
    use PaginatesWithDeferredJoin;

    /**
     * 특정 게시글의 댓글 목록을 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @param  bool  $withTrashed  삭제된 댓글 포함 여부 (기본값: false)
     * @param  string  $orderDirection  정렬 방향 (ASC 또는 DESC, 기본값: DESC)
     * @param  string|null  $scopePermission  권한 스코프 식별자 (Service에서 컨텍스트 기반 전달)
     * @param  int|null  $boardId  게시판 ID (전달 시 Board 재조회 생략)
     * @return Collection 부모-자식 관계로 정렬된 댓글 컬렉션
     */
    public function getByPostId(string $slug, int $postId, bool $withTrashed = false, string $orderDirection = 'DESC', ?string $scopePermission = null, ?int $boardId = null): Collection
    {
        // boardId가 전달되면 Board 모델 재조회 없이 직접 사용
        $resolvedBoardId = $boardId ?? Board::where('slug', $slug)->first()?->id;

        // 정렬 방향 정규화 (대소문자 무관하게 처리)
        $orderDirection = strtoupper($orderDirection) === 'ASC' ? 'asc' : 'desc';

        $query = Comment::query()
            ->where('board_id', $resolvedBoardId)
            // parent 는 eager load 하지 않는다 — 부모 댓글도 같은 글의 댓글이라 이 결과셋에
            // 이미 들어 있다. 관계로 다시 부르면 같은 집합을 한 번 더 가져온다.
            ->with(['user', 'user.avatarAttachment'])
            ->where('post_id', $postId);

        // 권한 스코프 필터링 (Service에서 컨텍스트 기반으로 전달)
        $permission = $scopePermission ?? "sirsoft-board.{$slug}.admin.comments.read";
        PermissionHelper::applyPermissionScope($query, $permission);

        // 삭제된 댓글 포함 여부
        if ($withTrashed) {
            // 토글 ON(관리자/매니저): 사용자 직접 삭제분 포함 전부 노출
            $query->withTrashed();
        } else {
            // 토글 OFF: 게시글 삭제로 함께 숨겨진(cascade) 댓글은 사용자가 지운 것이 아니므로
            // 항상 노출한다 (살아있는 것 + cascade). 사용자 직접 삭제분(user 등)은 제외.
            $query->withTrashed()
                ->where(function ($q) {
                    $q->whereNull('deleted_at')
                        ->orWhere('trigger_type', TriggerType::Cascade->value);
                });
        }

        // 한 글의 댓글 전량을 무제한으로 읽지 않는다. 상한을 넘으면 그 지점에서 끊고,
        // 화면은 더 있다는 사실을 총 건수로 알 수 있다({@see self::countByPostId()}).
        $commentCap = PaginationLimits::resultCap('board.comments');

        $comments = $query
            ->orderBy('created_at', $orderDirection)
            ->orderBy('id', $orderDirection)
            ->when($commentCap !== null, fn ($q) => $q->limit($commentCap))
            ->get();

        // 일반 조회(withTrashed=false)에서 부모가 삭제되어 빠진 경우,
        // 살아있는 자식이 트리에서 통째로 누락된다.
        // 살아있는 자식이 있는 삭제 부모만 tombstone 으로 복구해 트리를 유지한다.
        // withTrashed=true(manager 토글 ON)는 이미 삭제 부모를 모두 포함하므로 건너뛴다.
        if (! $withTrashed && $resolvedBoardId) {
            $comments = $this->restoreTombstoneParents($comments, $resolvedBoardId, $postId);
        }

        // 부모-자식 관계로 정렬 (부모 댓글 다음에 답글이 오도록)
        $sorted = $this->sortByParentChild($comments, $orderDirection);

        // replies_count를 전체 하위 자손 수로 재계산
        $this->recalculateDescendantCounts($sorted);

        return $sorted;
    }

    /**
     * 살아있는 자식이 있으나 부모가 삭제되어 결과셋에서 빠진 경우,
     * 해당 삭제 부모를 tombstone 노드로 복구해 컬렉션에 추가합니다.
     *
     * 고아 부모 ID 를 모아 1회 IN 조회로 가져오며(N+1 회피), 복구 대상이 없으면
     * 추가 쿼리 없이 원본 컬렉션을 그대로 반환합니다.
     * 자식 없는 삭제 부모는 고아 자식이 존재하지 않으므로 자연히 제외됩니다.
     *
     * @param  Collection  $comments  현재 조회된(삭제 부모 제외) 댓글 컬렉션
     * @param  int  $boardId  게시판 ID
     * @param  int  $postId  게시글 ID
     * @return Collection tombstone 부모가 보강된 댓글 컬렉션
     */
    private function restoreTombstoneParents(Collection $comments, int $boardId, int $postId): Collection
    {
        $presentIds = $comments->pluck('id')->all();

        // 부모가 결과셋에 없는 자식(고아)의 parent_id 수집
        $orphanParentIds = $comments
            ->filter(fn (Comment $c) => $c->parent_id !== null && ! in_array($c->parent_id, $presentIds, true))
            ->pluck('parent_id')
            ->unique()
            ->values()
            ->all();

        if (empty($orphanParentIds)) {
            return $comments;
        }

        // 고아의 조상 체인을 따라 올라가며 누락된 삭제 부모를 모두 복구
        // (다단계: 부모·자식이 연쇄 삭제되고 손자만 살아있는 경우 포함)
        $restored = collect();
        $knownIds = $presentIds;
        $pendingIds = $orphanParentIds;

        while (! empty($pendingIds)) {
            $tombstones = Comment::query()
                ->where('board_id', $boardId)
                ->where('post_id', $postId)
                ->withTrashed()
                ->with(['user', 'user.avatarAttachment', 'parent'])
                ->whereIn('id', $pendingIds)
                ->get();

            if ($tombstones->isEmpty()) {
                break;
            }

            $restored = $restored->merge($tombstones);
            $knownIds = array_merge($knownIds, $tombstones->pluck('id')->all());

            // 복구된 tombstone 의 부모도 결과셋에 없으면 다음 라운드에서 복구
            $pendingIds = $tombstones
                ->filter(fn (Comment $c) => $c->parent_id !== null && ! in_array($c->parent_id, $knownIds, true))
                ->pluck('parent_id')
                ->unique()
                ->values()
                ->all();
        }

        return $comments->merge($restored);
    }

    /**
     * 댓글 목록을 부모-자식 관계로 정렬합니다.
     *
     * 부모 댓글 바로 다음에 해당 부모의 모든 답글이 오도록 정렬합니다.
     * 각 그룹(부모 및 답글) 내에서는 생성 시간순으로 유지됩니다.
     *
     * @param  Collection  $comments  정렬할 댓글 컬렉션
     * @param  string  $orderDirection  정렬 방향 (asc 또는 desc)
     * @return Collection 정렬된 댓글 컬렉션
     */
    private function sortByParentChild(Collection $comments, string $orderDirection = 'desc'): Collection
    {
        $result = [];
        $grouped = $comments->groupBy('parent_id');

        // parent_id가 null인 최상위 댓글들을 먼저 처리
        foreach ($grouped->get(null, collect()) as $parent) {
            $result[] = $parent;

            // 해당 부모의 답글들을 바로 다음에 추가
            // 답글은 항상 오름차순 (오래된 순)으로 표시하여 대화 흐름 유지
            $this->addRepliesRecursively($result, $grouped, $parent->id);
        }

        // Eloquent Collection으로 변환하여 모델 속성 유지
        return $comments->make($result);
    }

    /**
     * 재귀적으로 답글들을 결과 배열에 추가합니다.
     *
     * @param  array  &$result  결과 배열 (참조)
     * @param  Collection  $grouped  parent_id로 그룹화된 댓글 컬렉션
     * @param  int  $parentId  부모 댓글 ID
     * @param  array<int, true>  $seen  이미 결과에 넣은 댓글 ID — `parent_id` 순환이 저장돼 있어도 끝나도록 (재귀 내부용)
     * @return void
     */
    private function addRepliesRecursively(array &$result, Collection $grouped, int $parentId, array &$seen = []): void
    {
        // 해당 parent_id를 가진 답글들 가져오기
        $replies = $grouped->get($parentId, collect());

        foreach ($replies as $reply) {
            // 게시판 공개 조회 경로다 — DB 에 순환(서로를 부모로 가리킴)이 있으면 같은 댓글을 끝없이 다시 넣었다.
            if (isset($seen[(int) $reply->id])) {
                continue;
            }
            $seen[(int) $reply->id] = true;

            $result[] = $reply;

            // 답글의 답글도 재귀적으로 추가
            $this->addRepliesRecursively($result, $grouped, $reply->id, $seen);
        }
    }

    /**
     * replies_count를 전체 하위 자손 수로 재계산합니다.
     *
     * withCount('replies')는 직접 자식만 카운트하므로,
     * 모든 하위 자손(depth 2+)을 포함한 전체 답글 수로 재계산합니다.
     *
     * @param  Collection  $comments  정렬된 댓글 컬렉션
     * @return void
     */
    private function recalculateDescendantCounts(Collection $comments): void
    {
        $grouped = $comments->groupBy('parent_id');

        foreach ($comments as $comment) {
            $comment->replies_count = $this->countDescendants($grouped, $comment->id);
        }
    }

    /**
     * 재귀적으로 모든 하위 자손 수를 계산합니다.
     *
     * tombstone(삭제) 댓글은 트리 구조 유지를 위해 노드로는 남기지만,
     * "답글 N" 집계 모수에서는 제외한다(확정 정책). 단, 삭제 댓글의
     * 살아있는 하위 자손은 계속 카운트해 누락되지 않게 한다.
     *
     * @param  Collection  $grouped  parent_id로 그룹화된 댓글 컬렉션
     * @param  int  $parentId  부모 댓글 ID
     * @return int 전체 하위 자손 수 (tombstone 제외)
     */
    private function countDescendants(Collection $grouped, int $parentId): int
    {
        $children = $grouped->get($parentId, collect());

        // 삭제되지 않은 자식만 카운트 (tombstone 은 모수 제외)
        $count = $children->filter(fn (Comment $child) => $child->deleted_at === null)->count();

        foreach ($children as $child) {
            $count += $this->countDescendants($grouped, $child->id);
        }

        return $count;
    }

    /**
     * {@inheritDoc}
     */
    public function paginateRootsByPostId(
        string $slug,
        int $postId,
        int $perPage,
        int $page = 1,
        bool $withTrashed = false,
        string $orderDirection = 'DESC',
        ?string $scopePermission = null,
        ?int $boardId = null
    ): BoundedPage {
        $resolvedBoardId = $boardId ?? Board::where('slug', $slug)->value('id');
        $orderDirection = strtoupper($orderDirection) === 'ASC' ? 'asc' : 'desc';

        // 원댓글(최상위)만 페이지네이션한다. 답글은 그 원댓글에 딸린 것이라 페이지 경계로
        // 갈라 놓으면 트리가 끊긴다 — 이번 페이지 원댓글의 자손은 아래에서 통째로 읽는다.
        $rootQuery = $this->buildVisibleCommentQuery($resolvedBoardId, $postId, $withTrashed, $slug, $scopePermission)
            ->whereNull('parent_id')
            ->with(['user', 'user.avatarAttachment'])
            ->orderBy('created_at', $orderDirection)
            // 전순서 보장 — created_at 은 초 단위라 동률에서 페이지 경계가 흔들린다
            ->orderBy('id', $orderDirection);

        $rootPage = BoundedPaginator::paginate(
            $rootQuery,
            perPage: $perPage,
            page: $page,
            resultCap: PaginationLimits::resultCap('board.comments'),
        );

        $rootIds = collect($rootPage->items())->pluck('id')->all();

        if (empty($rootIds)) {
            return $rootPage;
        }

        $descendants = $this->loadDescendantsOfRoots($resolvedBoardId, $postId, $rootIds, $withTrashed, $slug, $scopePermission);

        // Eloquent 컬렉션으로 묶는다 — 아래 보강·정렬 메서드가 Eloquent 컬렉션을 받는다(collect() 로 묶으면 TypeError 500)
        $comments = (new Collection($rootPage->items()))->concat($descendants);

        if (! $withTrashed && $resolvedBoardId) {
            $comments = $this->restoreTombstoneParents($comments, $resolvedBoardId, $postId);
        }

        $sorted = $this->sortByParentChild($comments, $orderDirection);
        $this->recalculateDescendantCounts($sorted);

        $rootPage->setCollection($sorted);

        return $rootPage;
    }

    /**
     * 이번 페이지 원댓글들의 모든 자손 댓글을 깊이별로 읽습니다.
     *
     * 상한을 두어 답글이 많은 글에서도 한 페이지를 여는 비용이 고정됩니다.
     *
     * @param  int|null  $boardId  게시판 ID
     * @param  int  $postId  게시글 ID
     * @param  array<int, int>  $rootIds  이번 페이지 원댓글 ID
     * @param  bool  $withTrashed  삭제 포함 여부
     * @param  string  $slug  게시판 슬러그
     * @param  string|null  $scopePermission  권한 스코프 식별자
     * @return Collection 자손 댓글 컬렉션
     */
    private function loadDescendantsOfRoots(?int $boardId, int $postId, array $rootIds, bool $withTrashed, string $slug, ?string $scopePermission): Collection
    {
        $cap = PaginationLimits::resultCap('board.comments');
        $collected = new Collection;
        $currentLevel = $rootIds;
        $seen = array_flip($rootIds);

        while (! empty($currentLevel)) {
            $remaining = $cap === null ? null : max(0, $cap - $collected->count());

            if ($remaining === 0) {
                break;
            }

            $level = $this->buildVisibleCommentQuery($boardId, $postId, $withTrashed, $slug, $scopePermission)
                ->whereIn('parent_id', $currentLevel)
                ->with(['user', 'user.avatarAttachment'])
                ->orderBy('id', 'asc')
                ->when($remaining !== null, fn ($q) => $q->limit($remaining))
                ->get();

            if ($level->isEmpty()) {
                break;
            }

            $collected = $collected->concat($level);

            // 방문 집합으로 유한 종료를 보장한다 (오염된 parent_id 가 순환을 만들어도 멈춘다)
            $currentLevel = $level->pluck('id')
                ->reject(fn ($id) => isset($seen[$id]))
                ->each(fn ($id) => $seen[$id] = true)
                ->all();
        }

        return $collected;
    }

    /**
     * 노출 대상 댓글 쿼리를 구성합니다 (권한 스코프 + 삭제 표시 규칙 공통).
     *
     * @param  int|null  $boardId  게시판 ID
     * @param  int  $postId  게시글 ID
     * @param  bool  $withTrashed  삭제 포함 여부
     * @param  string  $slug  게시판 슬러그
     * @param  string|null  $scopePermission  권한 스코프 식별자
     * @return Builder 구성된 쿼리
     */
    private function buildVisibleCommentQuery(?int $boardId, int $postId, bool $withTrashed, string $slug, ?string $scopePermission)
    {
        $query = Comment::query()
            ->where('board_id', $boardId)
            ->where('post_id', $postId);

        PermissionHelper::applyPermissionScope($query, $scopePermission ?? "sirsoft-board.{$slug}.admin.comments.read");

        if ($withTrashed) {
            $query->withTrashed();
        } else {
            // 게시글 삭제로 함께 숨겨진(cascade) 댓글은 사용자가 지운 것이 아니므로 노출한다.
            $query->withTrashed()
                ->where(function ($q) {
                    $q->whereNull('deleted_at')
                        ->orWhere('trigger_type', TriggerType::Cascade->value);
                });
        }

        return $query;
    }

    /**
     * {@inheritDoc}
     */
    public function countByPostId(string $slug, int $postId, bool $withTrashed = false, ?int $boardId = null): BoundedCount
    {
        $resolvedBoardId = $boardId ?? Board::where('slug', $slug)->value('id');

        $query = Comment::query()
            ->where('board_id', $resolvedBoardId)
            ->where('post_id', $postId);

        if ($withTrashed) {
            $query->withTrashed();
        } else {
            $query->withTrashed()
                ->where(function ($q) {
                    $q->whereNull('deleted_at')
                        ->orWhere('trigger_type', TriggerType::Cascade->value);
                });
        }

        return BoundedPaginator::count($query, PaginationLimits::resultCap('board.comments'));
    }

    /**
     * 댓글을 생성합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array  $data  댓글 생성 데이터
     * @return Comment 생성된 댓글 모델
     */
    public function create(string $slug, array $data): Comment
    {
        return Comment::create($data);
    }

    /**
     * ID로 댓글을 조회합니다.
     *
     * $postId 를 전달하면 해당 게시글에 속한 댓글만 조회합니다 (교차 게시글 접근 차단).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  댓글 ID
     * @param  int|null  $postId  상위 게시글 ID (null 이면 게시판 범위 전체)
     * @return Comment|null 댓글 또는 null
     */
    public function find(string $slug, int $id, ?int $postId = null): ?Comment
    {
        $board = Board::where('slug', $slug)->first();

        return Comment::query()
            ->where('board_id', $board?->id)
            ->when($postId !== null, fn ($query) => $query->where('post_id', $postId))
            ->withTrashed()
            ->with(['user'])
            ->find($id);
    }

    /**
     * ID로 댓글을 조회하며, 없으면 예외를 발생시킵니다.
     *
     * $postId 를 전달하면 해당 게시글에 속한 댓글만 조회합니다 (교차 게시글 접근 차단).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  댓글 ID
     * @param  int|null  $postId  상위 게시글 ID (null 이면 게시판 범위 전체)
     * @return Comment 댓글 모델
     *
     * @throws ModelNotFoundException
     */
    public function findOrFail(string $slug, int $id, ?int $postId = null): Comment
    {
        $board = Board::where('slug', $slug)->firstOrFail();

        return Comment::query()
            ->where('board_id', $board->id)
            ->when($postId !== null, fn ($query) => $query->where('post_id', $postId))
            ->withTrashed()
            ->with(['user'])
            ->findOrFail($id);
    }

    /**
     * 댓글을 수정합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  댓글 ID
     * @param  array  $data  수정할 데이터
     * @return Comment 수정된 댓글 모델
     *
     * @throws ModelNotFoundException
     */
    public function update(string $slug, int $id, array $data): Comment
    {
        $comment = $this->findOrFail($slug, $id);
        $comment->update($data);
        $comment->refresh();

        return $comment;
    }

    /**
     * 댓글을 삭제합니다 (소프트 삭제).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  댓글 ID
     * @return bool 삭제 성공 여부
     *
     * @throws ModelNotFoundException
     */
    public function delete(string $slug, int $id): bool
    {
        $comment = $this->findOrFail($slug, $id);

        return $comment->delete();
    }

    /**
     * 댓글을 영구 삭제합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  댓글 ID
     * @return bool 삭제 성공 여부
     *
     * @throws ModelNotFoundException
     */
    public function forceDelete(string $slug, int $id): bool
    {
        $comment = $this->findOrFail($slug, $id);

        return $comment->forceDelete();
    }

    /**
     * 댓글 상태를 변경합니다 (블라인드/삭제/복원).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  댓글 ID
     * @param  string  $status  변경할 상태 (published/blinded/deleted)
     * @param  array  $actionLog  작업 이력 데이터
     * @param  string|null  $triggerType  트리거 유형 (admin/user/report 등, 지정 시 함께 갱신)
     * @return Comment 수정된 댓글 모델
     *
     * @throws ModelNotFoundException
     */
    public function updateStatus(string $slug, int $id, string $status, array $actionLog, ?string $triggerType = null): Comment
    {
        $comment = $this->findOrFail($slug, $id);

        // 기존 작업 이력 가져오기
        $actionLogs = $comment->action_logs ?? [];
        $actionLogs[] = $actionLog;

        $updateData = [
            'status' => $status,
            'action_logs' => $actionLogs,
        ];

        // trigger_type이 지정된 경우 함께 업데이트
        if ($triggerType !== null) {
            $updateData['trigger_type'] = $triggerType;
        }

        $comment->update($updateData);

        // deleted → published 또는 deleted → blinded 변경 시 deleted_at 복원
        if ($status !== 'deleted' && $comment->trashed()) {
            $comment->restore();
        }

        $comment->refresh();

        return $comment;
    }

    /**
     * 신고 처리를 위한 댓글 상태를 일괄 업데이트합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  댓글 ID
     * @param  array  $updates  업데이트할 데이터 (status, trigger_type, deleted_at, action_log)
     * @return Comment 수정된 댓글
     *
     * @throws ModelNotFoundException
     */
    public function updateStatusBulk(string $slug, int $id, array $updates): Comment
    {
        $board = Board::where('slug', $slug)->firstOrFail();

        $comment = Comment::query()
            ->where('board_id', $board->id)
            ->withTrashed()
            ->findOrFail($id);

        // action_log가 있으면 기존 이력에 추가
        if (isset($updates['action_log'])) {
            $actionLogs = $comment->action_logs ?? [];
            $actionLogs[] = $updates['action_log'];
            $updates['action_logs'] = $actionLogs;
            unset($updates['action_log']);
        }

        // deleted_at 처리 (SoftDeletes)
        $shouldDelete = isset($updates['deleted_at']) && $updates['deleted_at'] !== null;
        $shouldRestore = isset($updates['deleted_at']) && $updates['deleted_at'] === null;

        // deleted_at은 update에서 제외 (별도 처리)
        unset($updates['deleted_at']);

        // 상태 및 기타 필드 업데이트
        $comment->update($updates);

        // SoftDelete 처리
        if ($shouldDelete && ! $comment->trashed()) {
            $comment->delete();
        } elseif ($shouldRestore && $comment->trashed()) {
            $comment->restore();
        }

        return $comment->fresh();
    }

    /**
     * 게시판 ID와 댓글 ID로 댓글을 조회합니다 (삭제 포함).
     *
     * @param  int  $boardId  게시판 ID
     * @param  int  $id  댓글 ID
     * @return Comment|null 댓글 또는 null
     */
    public function findByBoardId(int $boardId, int $id): ?Comment
    {
        return Comment::query()
            ->where('board_id', $boardId)
            ->withTrashed()
            ->with(['user'])
            ->find($id);
    }

    /**
     * 게시판 ID 기준으로 댓글을 일괄 영구 삭제합니다.
     *
     * 게시판 영구 삭제(deleteBoard) 시 사용합니다. 소프트 삭제와 달리
     * deleted_at 마킹이 아니라 레코드를 물리적으로 제거합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return int 삭제된 댓글 수
     */
    public function forceDeleteByBoardId(int $boardId): int
    {
        return Comment::where('board_id', $boardId)->forceDelete();
    }

    /**
     * {@inheritDoc}
     */
    public function getIdsWithTrashedByPostIds(int $boardId, array $postIds): array
    {
        if ($postIds === []) {
            return [];
        }

        return Comment::withTrashed()
            ->where('board_id', $boardId)
            ->whereIn('post_id', $postIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function forceDeleteByPostIds(int $boardId, array $postIds): int
    {
        if ($postIds === []) {
            return 0;
        }

        return (int) Comment::withTrashed()->where('board_id', $boardId)->whereIn('post_id', $postIds)->forceDelete();
    }

    /**
     * {@inheritDoc}
     */
    public function eachGuestIdChunkByBoardId(int $boardId, int $size, callable $callback): void
    {
        Comment::withTrashed()
            ->where('board_id', $boardId)
            ->whereNull('user_id')
            ->select('id')
            ->chunkById($size, function ($comments) use ($callback) {
                $callback($comments->pluck('id')->all());
            });
    }

    /**
     * 게시판 ID 기준으로 댓글을 일괄 소프트 삭제합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return int 삭제된 댓글 수
     */
    public function softDeleteByBoardId(int $boardId): int
    {
        return Comment::where('board_id', $boardId)->delete();
    }

    /**
     * 게시글 ID 기준으로 살아있는 댓글을 cascade 로 일괄 소프트 삭제합니다.
     *
     * 게시글 삭제 연쇄로 지워졌음을 trigger_type='cascade' 로 마킹합니다.
     * 이미 삭제된(trashed) 댓글은 Eloquent 기본 스코프가 제외하므로,
     * 사용자가 먼저 지운 댓글(trigger_type='user')은 영향을 받지 않습니다.
     * trigger_type 마킹과 deleted_at 을 단일 쿼리로 처리해 정합성을 보장합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @return int 삭제된 댓글 수
     */
    public function softDeleteByPostId(string $slug, int $postId): int
    {
        $board = Board::where('slug', $slug)->first();

        return Comment::where('board_id', $board?->id)
            ->where('post_id', $postId)
            ->update([
                'trigger_type' => TriggerType::Cascade->value,
                'deleted_at' => now(),
            ]);
    }

    /**
     * 게시글 ID 기준으로 cascade 로 지워진 댓글만 복원합니다.
     *
     * 게시글 복원 시, 게시글 삭제 연쇄로 지워진(trigger_type='cascade') 댓글만
     * 되살립니다. 사용자가 직접 지운(trigger_type='user') 댓글은 trashed 로 유지됩니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @return int 복원된 댓글 수
     */
    public function restoreCascadedByPostId(string $slug, int $postId): int
    {
        $board = Board::where('slug', $slug)->first();

        return Comment::onlyTrashed()
            ->where('board_id', $board?->id)
            ->where('post_id', $postId)
            ->where('trigger_type', TriggerType::Cascade->value)
            ->update([
                'deleted_at' => null,
            ]);
    }

    /**
     * 여러 게시글의 살아있는 댓글을 cascade 로 일괄 소프트 삭제합니다.
     *
     * 답글 트리 연쇄 삭제(softDeleteCascadeByParentId)로 지워지는 자손 게시글들의
     * 댓글 정리용입니다. 단건 softDeleteByPostId 와 동일한 쿼리를 whereIn 으로 확장했습니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array<int>  $postIds  게시글 ID 배열
     * @return int 삭제된 댓글 수
     */
    public function softDeleteByPostIds(string $slug, array $postIds): int
    {
        if ($postIds === []) {
            return 0;
        }

        $board = Board::where('slug', $slug)->first();

        return Comment::where('board_id', $board?->id)
            ->whereIn('post_id', $postIds)
            ->update([
                'trigger_type' => TriggerType::Cascade->value,
                'deleted_at' => now(),
            ]);
    }

    /**
     * 여러 게시글의 cascade 로 지워진 댓글만 일괄 복원합니다.
     *
     * 답글 트리 연쇄 복원(restoreCascadedByParentId)으로 되살아난 자손 게시글들의
     * 댓글 복원용입니다. 사용자가 직접 지운 댓글(trigger_type='user')은 유지됩니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array<int>  $postIds  게시글 ID 배열
     * @return int 복원된 댓글 수
     */
    public function restoreCascadedByPostIds(string $slug, array $postIds): int
    {
        if ($postIds === []) {
            return 0;
        }

        $board = Board::where('slug', $slug)->first();

        return Comment::onlyTrashed()
            ->where('board_id', $board?->id)
            ->whereIn('post_id', $postIds)
            ->where('trigger_type', TriggerType::Cascade->value)
            ->update([
                'deleted_at' => null,
            ]);
    }

    /**
     * 사용자가 작성한 댓글 목록을 페이지네이션하여 조회합니다.
     *
     * 댓글과 연결된 게시글(post) 및 게시판(board) 정보를 함께 로드합니다.
     * 삭제된 댓글은 제외합니다.
     *
     * @param  int  $userId  사용자 ID
     * @param  array  $filters  필터 조건 (board_slug, search, sort)
     * @param  int  $perPage  페이지당 항목 수
     * @return LengthAwarePaginator 댓글 목록
     */
    public function getUserComments(int $userId, array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $boardSlugFilter = $filters['board_slug'] ?? null;
        $search = $filters['search'] ?? null;
        // 검색 대상 (content 기본 / post_title). 모르는 값은 기본값으로 떨어뜨린다 —
        // 허용값 게이트는 컨트롤러가 담당하고, 저장소는 닫힌 분기만 유지한다.
        $searchField = $filters['search_field'] ?? 'content';
        $sort = $filters['sort'] ?? 'latest';
        $cachedTotal = $filters['cached_total'] ?? null;

        $orderDirection = $sort === 'oldest' ? 'asc' : 'desc';

        // 관계/정렬은 지연 조인이 담당한다 (inner 는 키 컬럼만 조회)
        $query = $this->userCommentsBaseQuery($userId);

        // 게시판 필터: board_slug → board_id 조회
        if ($boardSlugFilter) {
            $boardId = Board::where('slug', $boardSlugFilter)->value('id');
            if ($boardId) {
                $query->where('board_comments.board_id', $boardId);
            }
        }

        // 열람자가 읽을 수 없는 게시판(읽기 권한·그룹 접근 제한, 서비스가 판정해 넘김)의 댓글은 빼고 센다(계획 D7)
        if (! empty($filters['exclude_board_ids'])) {
            $query->whereNotIn('board_comments.board_id', array_map('intval', (array) $filters['exclude_board_ids']));
        }

        // 검색 (댓글 내용 / 게시글 제목)
        if ($search) {
            $keyword = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

            if ($searchField === 'post_title') {
                // 원글 제목 매칭. 위의 whereExists 가 이미 삭제글을 걸렀지만, 이 조건은
                // 별개의 목적(검색)이라 같은 서브쿼리에 얹지 않고 독립 조건으로 둔다 —
                // 한쪽을 고칠 때 다른 쪽 의미가 딸려 바뀌는 것을 막는다.
                // 블라인드된 남의 글 제목은 행에서 비우므로(아래 through) 검색어로도 맞혀 볼 수 없게 뺀다
                $managedBoardIds = $this->boardsWithVisibleBlindedPosts($userId);
                $query->whereExists(function ($q) use ($keyword, $managedBoardIds) {
                    $q->select(DB::raw(1))
                        ->from((new Post)->getTable())
                        ->whereColumn('board_posts.id', 'board_comments.post_id')
                        ->whereNull('board_posts.deleted_at')
                        ->where('board_posts.title', 'like', $keyword)
                        ->where(function ($visible) use ($managedBoardIds) {
                            $visible->where('board_posts.status', '!=', PostStatus::Blinded->value)
                                ->orWhereIn('board_posts.board_id', $managedBoardIds);
                            if (Auth::id() !== null) {
                                $visible->orWhere('board_posts.user_id', Auth::id());
                            }
                        });
                });
            } else {
                $query->where('board_comments.content', 'like', $keyword);
            }
        }

        // 캐시된 total 이 있으면 COUNT 를 건너뛴다. 검색/게시판 필터가 걸린 조회는 캐시를
        // 쓰지 않으므로 이때는 trait 이 직접 COUNT 한다.
        //
        // 목록 컬럼은 아래 through() 가 실제로 읽는 것만 남긴다 (post_id 는 post 관계 FK).
        // 넓은 컬럼인 content 는 화면에 표시하므로 유지하되, 지연 조인으로 읽는 행 수가
        // 페이지 크기에 고정된다.
        $paginator = $this->paginateWithDeferredJoin(
            query: $query,
            columns: [
                'board_comments.id',
                'board_comments.post_id',
                'board_comments.content',
                'board_comments.created_at',
                // 상태·작성자는 블라인드 열람 판정(PostContentGate)에 필요하다 — 종전에는 두 컬럼이
                // 없어 목록이 블라인드 여부를 알지 못했고, 응답에도 상태가 실리지 않아 화면이 블라인드
                // 댓글을 일반 댓글처럼 그렸다(전수조사 ③).
                'board_comments.status',
                'board_comments.user_id',
            ],
            sort: [['column' => 'board_comments.created_at', 'direction' => $orderDirection]],
            perPage: $perPage,
            relations: ['post.board'],
            total: $cachedTotal,
        );

        // paginate 후 현재 페이지 항목에만 PHP 가공 적용
        $paginator->through(function (Comment $comment) {
            $post = $comment->post;
            $board = $post?->board;

            // 블라인드 댓글의 원문은 상세 화면과 **같은 판정**을 받는다 — 판정의 단일 출처는
            // `Support\PostContentGate` 이고(작성자 본인 또는 게시판 관리자), 종전에는 이 목록이
            // 게이트를 거치지 않아 원문을 그대로 실었다(전수조사 ③). 상태도 함께 실어
            // 화면이 「숨김 처리된 댓글」로 표시할 수 있게 한다.
            $isBlinded = $comment->status === PostStatus::Blinded;
            $gate = app(PostContentGate::class);
            $canViewBlinded = ! $isBlinded || $gate->canViewBlinded(
                $comment->user_id !== null ? (int) $comment->user_id : null,
                request(),
                $board?->slug
            );

            // **원글 제목도 같은 판정을 받는다.** 댓글 본문만 막으면 블라인드 처리된 남의 글 제목이
            // 그 글에 댓글을 단 사람 모두에게 그대로 간다 — 관리자 대시보드 최신글의 결함과 같은
            // 종류다(한 경로만 막으면 형제 경로로 샌다. 2026-12-01 라이브 실측으로 발견).
            $parentBlinded = $post !== null && $post->status === PostStatus::Blinded;
            $canViewParentTitle = ! $parentBlinded || $gate->canViewBlinded(
                $post?->user_id !== null ? (int) $post->user_id : null,
                request(),
                $board?->slug
            );

            return [
                'id' => $comment->id,
                'board_slug' => $board?->slug ?? '',
                'board_name' => $board?->getLocalizedName() ?? '',
                'post_title' => $canViewParentTitle ? ($post?->title ?? '') : '',
                'post_id_val' => $post?->id,
                'status' => $comment->status instanceof PostStatus ? $comment->status->value : (string) $comment->status,
                'is_blinded' => $isBlinded,
                'content' => $canViewBlinded ? $comment->content : '',
                'created_at' => $this->formatCreatedAt($comment->created_at),
                'created_at_formatted' => $this->formatCreatedAtFormat($comment->created_at, g7_module_settings('sirsoft-board', 'display.date_display_format', 'standard')),
            ];
        });

        return $paginator;
    }

    /**
     * {@inheritDoc}
     */
    public function countUserComments(int $userId, array $excludeBoardIds = []): int
    {
        $query = $this->userCommentsBaseQuery($userId);

        // 「내 댓글」 목록과 같은 기준으로 열람자가 읽을 수 없는 게시판의 댓글을 빼고 센다(계획 D7)
        if ($excludeBoardIds !== []) {
            $query->whereNotIn('board_comments.board_id', array_map('intval', $excludeBoardIds));
        }

        return $query->count();
    }

    /**
     * 회원이 댓글을 단 블라인드 글이 있는 게시판 중, 열람자가 블라인드 글을 볼 수 있는 게시판 ID 를 반환합니다.
     *
     * @param  int  $userId  댓글 작성자 ID
     * @return array<int, int> 게시판 ID
     */
    private function boardsWithVisibleBlindedPosts(int $userId): array
    {
        $gate = app(PostContentGate::class);

        // audit:allow query-unbounded-get reason: 게시판은 운영자가 만든 수만큼만 존재한다 (글·댓글 수와 무관)
        return Board::query()
            ->whereIn('id', $this->userCommentsBaseQuery($userId)
                ->join((new Post)->getTable().' as blinded', 'blinded.id', '=', 'board_comments.post_id')
                ->where('blinded.status', PostStatus::Blinded->value)
                ->distinct()
                ->pluck('board_comments.board_id'))
            ->get(['id', 'slug'])
            ->filter(fn (Board $board) => $gate->canViewBlinded(null, request(), $board->slug))
            ->pluck('id')
            ->all();
    }

    /**
     * 「내가 쓴 댓글」 목록과 그 건수가 함께 쓰는 기본 조건을 만듭니다.
     *
     * 삭제된 글의 댓글, 비활성 게시판과 댓글 기능을 끈 게시판의 댓글은 뺀다 — 원글 화면에서 더 이상
     * 보이지 않는 댓글이라 목록에도 통계에도 남기지 않는다. 목록과 통계가 같은 조건을 쓰도록 한곳에 둔다.
     *
     * @param  int  $userId  사용자 ID
     * @return Builder<Comment> 댓글 쿼리
     */
    private function userCommentsBaseQuery(int $userId)
    {
        // 비활성 게시판 + 댓글 기능을 끈 게시판 제외 — JOIN 대신 whereNotIn으로 인덱스 활용.
        // use_comment 를 끈 게시판의 기존 댓글은 원글에서 더 이상 보이지 않으므로
        // 마이페이지 "내 댓글" 에도 남기지 않는다 (게시판 비활성과 같은 기준).
        // audit:allow query-unbounded-get reason: 게시판은 운영자가 만든 수만큼만 존재한다 (글·댓글 수와 무관)
        $excludedBoardIds = Board::where('is_active', false)
            ->orWhere('use_comment', false)
            ->pluck('id')
            ->all();

        $query = Comment::query()
            ->where('board_comments.user_id', $userId)
            // 삭제된 게시글 제외 — whereExists로 JOIN 대체
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from((new Post)->getTable())
                    ->whereColumn('board_posts.id', 'board_comments.post_id')
                    ->whereNull('board_posts.deleted_at');
            });

        // 비활성·댓글 비활성 게시판 제외
        if (! empty($excludedBoardIds)) {
            $query->whereNotIn('board_comments.board_id', $excludedBoardIds);
        }

        return $query;
    }

    /**
     * 부모 댓글의 replies_count 컬럼을 활성 대댓글 수로 재계산해 갱신합니다.
     *
     * @param  int  $parentCommentId  부모 댓글 ID
     * @return int 갱신된 카운트 값
     */
    public function recalculateRepliesCount(int $parentCommentId): int
    {
        $count = Comment::where('parent_id', $parentCommentId)->whereNull('deleted_at')->count();
        Comment::where('id', $parentCommentId)->update(['replies_count' => $count]);

        return $count;
    }

    /**
     * 특정 날짜에 작성된 전체 게시판의 댓글 수를 조회합니다 (대시보드 집계용).
     *
     * 날짜는 사이트 표준시의 하루로 풀어 UTC 범위로 센다(게시글 집계와 같은 경계 — 7.1.0).
     *
     * @param  string  $date  집계 기준 날짜 (Y-m-d, 사이트 표준시)
     * @return int 해당 날짜 작성 댓글 수
     */
    public function countCreatedOnDate(string $date): int
    {
        $siteDay = CarbonImmutable::parse($date, TimezoneHelper::getSiteTimezone() ?: 'UTC')->startOfDay();
        $start = $siteDay->utc();
        $end = $siteDay->addDay()->utc();

        return Comment::query()
            ->whereNull('deleted_at')
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->count();
    }

    /**
     * {@inheritDoc}
     */
    public function moveToBoardByPostIds(array $postIds, int $boardId): int
    {
        return $postIds === [] ? 0 : Comment::withTrashed()->whereIn('post_id', $postIds)->toBase()->update(['board_id' => $boardId]);
    }

    /**
     * {@inheritDoc}
     */
    public function getWithTrashedByPostIds(array $postIds): Collection
    {
        return $postIds === []
            ? new Collection
            : Comment::withTrashed()->whereIn('post_id', $postIds)->orderBy('id')->get();
    }

    /**
     * {@inheritDoc}
     */
    public function duplicate(Comment $source, array $overrides): Comment
    {
        $copy = $source->replicate();
        $copy->timestamps = false;
        $copy->forceFill(['created_at' => $source->created_at, 'updated_at' => $source->updated_at, ...$overrides])->save();

        return $copy;
    }

    /**
     * {@inheritDoc}
     */
    public function updateColumnsQuietly(int $id, array $columns): int
    {
        return $columns === [] ? 0 : Comment::withTrashed()->whereKey($id)->toBase()->update($columns);
    }

    /**
     * {@inheritDoc}
     */
    public function countLiveByBoardId(int $boardId): int
    {
        $comments = (new Comment)->getTable();
        $posts = (new Post)->getTable();

        return (int) Comment::query()
            ->where("{$comments}.board_id", $boardId)
            ->whereNull("{$comments}.deleted_at")
            ->whereExists(fn ($q) => $q->selectRaw('1')->from($posts)
                ->whereColumn("{$posts}.id", "{$comments}.post_id")
                ->whereNull("{$posts}.deleted_at"))
            ->count();
    }
}
