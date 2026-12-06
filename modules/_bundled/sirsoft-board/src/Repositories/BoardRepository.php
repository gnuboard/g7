<?php

namespace Modules\Sirsoft\Board\Repositories;

use App\Enums\UserStatus;
use App\Helpers\PermissionHelper;
use App\Helpers\TimezoneHelper;
use App\Models\Attachment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Http\Resources\BoardResource;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Support\PostQueryExtensions;
use Modules\Sirsoft\Board\Support\PostThumbnailUrl;
use Modules\Sirsoft\Board\Traits\FormatsBoardDate;

/**
 * 게시판 Repository
 *
 * 게시판 데이터 접근 계층을 담당합니다.
 */
class BoardRepository implements BoardRepositoryInterface
{
    use FormatsBoardDate;

    /**
     * 최근글의 게시판별 열람 권한 필터로 줄어들 몫을 메우는 뽑기 배수
     */
    private const RECENT_PERMISSION_FILL_FACTOR = 3;

    /**
     * 그 뽑기 수의 상한 — 묶음 요청(게시판 20 × limit 50)이 쿼리 비용을 키우지 않게 한다
     */
    private const RECENT_PERMISSION_FILL_CAP = 150;

    /**
     * 게시판을 생성합니다.
     *
     * @param  array  $data  게시판 생성 데이터
     * @return Board 생성된 게시판 모델
     */
    public function create(array $data): Board
    {
        $board = new Board;
        $board->fill($data);

        // created_by/updated_by는 guarded이므로 직접 할당
        if (Auth::check()) {
            $board->created_by = Auth::id();
            $board->updated_by = Auth::id();
        }

        $board->save();

        return $board;
    }

    /**
     * ID로 게시판을 조회합니다.
     *
     * @param  int  $id  게시판 ID
     * @return Board|null 게시판 모델 또는 null
     */
    public function find(int $id): ?Board
    {
        return Board::find($id);
    }

    /**
     * ID로 게시판을 조회하며, 없으면 예외를 발생시킵니다.
     *
     * @param  int  $id  게시판 ID
     * @return Board 게시판 모델
     *
     * @throws ModelNotFoundException
     */
    public function findOrFail(int $id): Board
    {
        return Board::findOrFail($id);
    }

    /**
     * 슬러그로 게시판을 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return Board|null 게시판 모델 또는 null
     */
    public function findBySlug(string $slug): ?Board
    {
        return Board::where('slug', $slug)->first();
    }

    /**
     * 슬러그의 게시판이 있는지 확인합니다(행을 읽지 않는 존재 확인).
     *
     * @param  string  $slug  게시판 슬러그
     * @return bool 게시판 존재 여부
     */
    public function existsBySlug(string $slug): bool
    {
        return Board::where('slug', $slug)->exists();
    }

    /**
     * 게시판을 수정합니다.
     *
     * @param  int  $id  게시판 ID
     * @param  array  $data  수정할 데이터
     * @return Board 수정된 게시판 모델
     *
     * @throws ModelNotFoundException
     */
    public function update(int $id, array $data): Board
    {
        $board = $this->findOrFail($id);

        // updated_by를 현재 인증된 사용자로 자동 설정
        if (Auth::check()) {
            $board->updated_by = Auth::id();
        }

        // slug 필드가 있으면 제거 (수정 불가)
        unset($data['slug']);

        $board->update($data);

        return $board->fresh();
    }

    /**
     * 게시판을 삭제합니다.
     *
     * @param  int  $id  게시판 ID
     * @return bool 삭제 성공 여부
     *
     * @throws ModelNotFoundException
     */
    public function delete(int $id): bool
    {
        $board = $this->findOrFail($id);

        return $board->delete();
    }

    /**
     * 게시판을 영구 삭제합니다.
     *
     * @param  int  $id  게시판 ID
     * @return bool 삭제 성공 여부
     *
     * @throws ModelNotFoundException
     */
    public function forceDelete(int $id): bool
    {
        $board = $this->findOrFail($id);

        return (bool) $board->forceDelete();
    }

    /**
     * 모든 게시판을 조회합니다.
     *
     * @return Collection 게시판 컬렉션
     */
    public function all(): Collection
    {
        return Board::all();
    }

    /**
     * 게시판 목록을 페이지네이션하여 조회합니다.
     *
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator 페이지네이션된 게시판 목록
     */
    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        // 정렬 마지막의 기본키는 전순서 보장용이다 (created_at 동률에서 페이지 경계 흔들림 방지)
        $query = Board::orderBy('created_at', 'desc')->orderBy('id', 'desc');

        // 권한 스코프 필터링
        PermissionHelper::applyPermissionScope($query, 'sirsoft-board.boards.read');

        // audit:allow repository-paginate-column-pruning reason: 게시판 정의 테이블 —
        // 행 수가 운영자가 만든 게시판 수에 묶이고(글이 아니라 게시판), 넓은 컬럼이 없다
        return $query->paginate($perPage);
    }

    /**
     * 키워드로 게시판을 검색합니다. (name, slug 대상)
     *
     * @param  string  $keyword  검색 키워드
     * @return Collection 검색 결과 컬렉션
     */
    public function search(string $keyword): Collection
    {
        $query = Board::where('slug', 'like', "%{$keyword}%");

        foreach (config('app.translatable_locales', ['ko', 'en']) as $locale) {
            $query->orWhere("name->{$locale}", 'like', "%{$keyword}%");
        }

        return $query->get();
    }

    /**
     * 타입으로 게시판을 필터링합니다.
     *
     * @param  string  $type  게시판 타입
     * @return Collection 필터링된 게시판 컬렉션
     */
    public function filterByType(string $type): Collection
    {
        // audit:allow query-unbounded-get reason: boards 는 운영자 등록 설정성 테이블 — 행 수가 운영자 행위에 묶여 데이터 증가에 비례하지 않는다
        return Board::where('type', $type)->get();
    }

    /**
     * 쿼리 빌더를 반환합니다. (체이닝 가능)
     *
     * @return Builder<Board>
     */
    public function query()
    {
        return Board::query();
    }

    /**
     * 최근 게시글을 조회합니다. (여러 게시판 통합 또는 게시판별 묶음)
     *
     * board_posts 단일 테이블에서 활성 게시판의 최근 게시글을 조회합니다.
     * `$boardIds` 를 주면 그 게시판만, 주지 않으면 활성 게시판 전체를 본다.
     *
     * 게시판별 열람 권한은 {@see BoardService::getCachedRecentPosts()}
     * 가 응답 시점에 적용하므로(캐시 오염 회피), 여기서는 그 필터로 줄어들 몫을 메우려
     * **요청 개수의 3배(최대 150건)** 를 뽑는다. 종전에는 limit 을 적용한 뒤 필터해서
     * 「10건을 요청했는데 4건만 보이는」 상태였다.
     *
     * @param  int  $limit  조회 개수 (묶음일 때는 게시판마다 이 수)
     * @param  array<int, int>|null  $boardIds  조회 대상 게시판 ID (null 이면 활성 게시판 전체)
     * @param  bool  $group  true 면 게시판별 묶음 구조로 돌려준다
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 recent — 게시판별 하위 쿼리마다)
     * @return array<int, array<string, mixed>> 통합은 글 목록, 묶음은 `[{board, posts}]`
     */
    public function getRecentPosts(
        int $limit,
        ?array $boardIds = null,
        bool $group = false,
        ?PostQueryExtensions $extensions = null
    ): array {
        // audit:allow query-unbounded-get reason: boards 는 운영자 등록 설정성 테이블 — 행 수가 운영자 행위에 묶여 데이터 증가에 비례하지 않는다
        $boards = Board::where('is_active', true)
            ->when($boardIds !== null, fn ($q) => $q->whereIn('id', $boardIds))
            ->orderBy('display_order')
            ->orderBy('id')
            ->get(['id', 'slug', 'name', 'use_reaction', 'active_reaction_types']);

        if ($boards->isEmpty()) {
            return [];
        }

        // 권한 필터로 줄어들 몫을 메우는 뽑기 수 — 상한을 두어 묶음 요청이 쿼리 비용을 키우지 않게 한다
        $fetchLimit = min($limit * self::RECENT_PERMISSION_FILL_FACTOR, self::RECENT_PERMISSION_FILL_CAP);

        if ($group) {
            return $boards->map(fn ($board) => [
                'board' => ['slug' => $board->slug, 'name' => $board->getLocalizedName()],
                'posts' => $this->mapRecentPosts(
                    $this->fetchRecentPostModels([(int) $board->id], $fetchLimit, $fetchLimit, $extensions)
                ),
            ])->values()->all();
        }

        return $this->mapRecentPosts(
            $this->fetchRecentPostModels($boards->pluck('id')->map(fn ($id) => (int) $id)->all(), $fetchLimit, $fetchLimit, $extensions)
        );
    }

    /**
     * 최근 게시글 모델을 게시판별 하위 쿼리 UNION 으로 뽑습니다.
     *
     * `board_id IN (...)` 한 쿼리로 바꾸면 횡단 정렬 인덱스가 `board_id` 를 선두에 두지 않아
     * 정렬이 filesort 로 떨어진다 — 게시판별 하위 쿼리(인덱스 활용) 뒤 UNION ALL 을 유지한다.
     *
     * @param  array<int, int>  $boardIds  대상 게시판 ID
     * @param  int  $perBoardLimit  게시판별 하위 쿼리에서 뽑을 개수
     * @param  int  $totalLimit  합친 뒤 남길 개수
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건
     * @return \Illuminate\Support\Collection<int, Post> 게시글 모델 컬렉션 (최신순)
     */
    private function fetchRecentPostModels(array $boardIds, int $perBoardLimit, int $totalLimit, ?PostQueryExtensions $extensions)
    {
        // 반응 합계는 이 캐시 컬럼에서 나온다 — 빼면 위젯에서만 반응이 항상 0/누락된다.
        // status·content_thumbnail_url 은 썸네일 판정에 쓴다.
        $columns = ['id', 'board_id', 'user_id', 'title', 'author_name', 'created_at', 'view_count', 'is_secret', 'status', 'content_thumbnail_url', 'comments_count', 'reaction_counts'];

        $subQueries = collect($boardIds)->map(
            fn ($boardId) => Post::query()
                ->select($columns)
                ->where('board_id', $boardId)
                ->whereNull('deleted_at')
                ->whereNull('parent_id')
                ->where('status', 'published')
                // 비밀글도 제목은 공개한다(본문만 보호) — 2026-02-04 확정 정책. 목록/검색/홈과 동일.
                // 확장 조건은 합치기(unionAll) 전 게시판별 하위 쿼리에 건다 — 걸러진 뒤의 최신 N건을 고른다.
                ->tap(fn ($q) => $extensions?->apply('recent', $q))
                ->orderBy('created_at', 'desc')
                ->limit($perBoardLimit)
        );

        $unionQuery = $subQueries->shift();
        foreach ($subQueries as $sub) {
            $unionQuery = $unionQuery->unionAll($sub);
        }

        $postIds = DB::query()
            ->fromSub($unionQuery, 'sub')
            ->orderBy('created_at', 'desc')
            ->limit($totalLimit)
            ->pluck('id');

        return Post::query()
            // 반응 게이트 판정에 use_reaction/active_reaction_types 가 필요하다
            ->with(['board:id,slug,name,use_reaction,active_reaction_types', 'thumbnailAttachment:id,post_id,hash,mime_type,collection,order'])
            ->select($columns)
            ->whereIn('id', $postIds)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * 최근 게시글 모델을 캐시에 담을 배열로 바꿉니다.
     *
     * 썸네일은 **URL 을 담지 않는다** — 보호 글(비밀글) 썸네일은 30분 한시 서명 URL 이라 24시간
     * 공용 캐시에 앉으면 만료되고 비열람자에게도 샌다. 첨부 해시와 보호 여부만 담고
     * URL 은 응답 시점에 {@see PostThumbnailUrl} 가 만든다.
     *
     * @param  \Illuminate\Support\Collection<int, Post>  $posts  게시글 모델 컬렉션
     * @return array<int, array<string, mixed>> 캐시용 항목 목록
     */
    private function mapRecentPosts($posts): array
    {
        $newHours = g7_module_settings('sirsoft-board', 'basic_defaults.new_display_hours', 24);
        $dateFormat = g7_module_settings('sirsoft-board', 'display.date_display_format', 'standard');

        return $posts->map(fn ($post) => [
            'id' => $post->id,
            'board_slug' => $post->board?->slug,
            'board_name' => $post->board?->getLocalizedName(),
            'title' => $post->title,
            // 회원 글의 작성자 이름은 여기서 정하지 않는다. 이 배열은 캐시에 저장되어 모든 요청이 같은 값을 받으므로,
            // 서비스가 캐시에서 꺼낸 뒤 `_author` 로 그 시점의 표시 이름을 계산해 채운다(비회원 글은 입력한 이름).
            'author_name' => $post->user_id === null ? $post->author_name : null,
            '_author' => $this->authorMarker($post, (int) $post->board_id),
            'created_at' => $this->formatCreatedAt($post->created_at),
            'created_at_formatted' => $this->formatCreatedAtFormat($post->created_at, $dateFormat),
            'view_count' => $post->view_count,
            'comment_count' => $post->comments_count ?? 0,
            ...$this->reactionTotalFor($post, $post->board),
            'is_secret' => (bool) $post->is_secret,
            'is_new' => $post->created_at && $post->created_at->diffInHours(now()) < $newHours,
            // 캐시에서 꺼낼 때 보는 사람의 시간대·지금 시각으로 날짜 표기와 New 를 다시 계산하는 원본(UTC) — 응답 전에 뺀다
            '_created_at' => $post->created_at?->toIso8601String(),
            // 읽기 스코프(본인만·소유역할) 판정용 작성자 ID — 응답 전에 뺀다
            '_owner_id' => $post->user_id !== null ? (int) $post->user_id : null,
            // 썸네일 조립 재료 — 응답 전에 빼고 thumbnail_url 로 바꾼다
            '_thumbnail' => [
                'hash' => $post->thumbnailAttachment?->hash,
                'content_url' => $post->content_thumbnail_url,
                'protected' => (bool) $post->is_secret || $post->status === PostStatus::Blinded,
            ],
        ])->toArray();
    }

    /**
     * 특정 게시판의 최근 게시물을 조회합니다.
     *
     * board_posts 단일 테이블에서 board_id 기반으로 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $limit  조회 개수
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 board_recent)
     * @return array<int, array<string, mixed>>
     */
    public function getBoardRecentPosts(string $slug, int $limit, ?PostQueryExtensions $extensions = null): array
    {
        $board = Board::where('slug', $slug)->first();

        if (! $board) {
            return [];
        }

        $posts = Post::query()
            ->select([
                'id',
                'user_id',
                'title',
                'author_name',
                'created_at',
                'view_count',
                'category',
                'is_notice',
                'is_secret',
                'comments_count',
                'reaction_counts',
            ])
            ->where('board_id', $board->id)
            ->whereNull('deleted_at')
            ->whereNull('parent_id')
            ->where('status', 'published')
            // 짝 메서드(getBoardRecentPostsById)와 **같은** 읽기 스코프(본인만·소유역할)를 건다.
            // 종전에는 이 판본에만 스코프가 빠져 있어, 다음 코드가 slug 판본을 집으면 범위가 조용히
            // 사라졌다(전수조사 ⑤).
            ->when($board->slug, fn ($q, $slug) => PermissionHelper::applyPermissionScope($q, "sirsoft-board.{$slug}.posts.read"))
            ->tap(fn ($q) => $extensions?->apply('board_recent', $q))
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();

        $newHours = g7_module_settings('sirsoft-board', 'basic_defaults.new_display_hours', 24);

        return $posts->map(fn ($post) => [
            'id' => $post->id,
            'title' => $post->title,
            // 회원 글의 작성자 이름은 서비스가 `_author` 로 표시 이름을 계산해 채운다(비회원 글은 입력한 이름)
            'author_name' => $post->user_id === null ? $post->author_name : null,
            '_author' => $this->authorMarker($post, (int) $board->id),
            'created_at' => $this->formatCreatedAt($post->created_at),
            'created_at_formatted' => $this->formatCreatedAtFormat($post->created_at, g7_module_settings('sirsoft-board', 'display.date_display_format', 'standard')),
            'view_count' => $post->view_count,
            'comment_count' => $post->comments_count ?? 0,
            'category' => $post->category,
            ...$this->reactionTotalFor($post, $board),
            'is_notice' => $post->is_notice,
            'is_secret' => (bool) $post->is_secret,
            'is_new' => $post->created_at && $post->created_at->diffInHours(now()) < $newHours,
        ])->toArray();
    }

    /**
     * 게시판 ID로 최근 게시물을 조회합니다 (slug 재조회 없음).
     *
     * @param  int  $boardId  게시판 ID
     * @param  int  $limit  조회 개수
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 board_recent)
     * @return array<int, array<string, mixed>>
     */
    public function getBoardRecentPostsById(int $boardId, int $limit, ?PostQueryExtensions $extensions = null): array
    {
        // 반응 게이트 판정용 설정 두 칸 + 읽기 스코프 판정용 슬러그
        $board = Board::select(['id', 'slug', 'use_reaction', 'active_reaction_types'])->find($boardId);

        $posts = Post::query()
            ->select([
                'id',
                'user_id',
                'title',
                'author_name',
                'created_at',
                'view_count',
                'category',
                'is_notice',
                'is_secret',
                'comments_count',
                'reaction_counts',
            ])
            ->where('board_id', $boardId)
            ->whereNull('deleted_at')
            ->whereNull('parent_id')
            ->where('status', 'published')
            // 게시판 디렉터리의 내장 최근글도 목록과 같은 읽기 스코프(본인만·소유역할)를 건다
            ->when($board?->slug, fn ($q, $slug) => PermissionHelper::applyPermissionScope($q, "sirsoft-board.{$slug}.posts.read"))
            ->tap(fn ($q) => $extensions?->apply('board_recent', $q))
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();

        $newHours = g7_module_settings('sirsoft-board', 'basic_defaults.new_display_hours', 24);

        return $posts->map(fn ($post) => [
            'id' => $post->id,
            'title' => $post->title,
            // 회원 글의 작성자 이름은 서비스가 `_author` 로 표시 이름을 계산해 채운다(비회원 글은 입력한 이름)
            'author_name' => $post->user_id === null ? $post->author_name : null,
            '_author' => $this->authorMarker($post, (int) $boardId),
            'created_at' => $this->formatCreatedAt($post->created_at),
            'created_at_formatted' => $this->formatCreatedAtFormat($post->created_at, g7_module_settings('sirsoft-board', 'display.date_display_format', 'standard')),
            'view_count' => $post->view_count,
            'comment_count' => $post->comments_count ?? 0,
            'category' => $post->category,
            ...$this->reactionTotalFor($post, $board),
            'is_notice' => $post->is_notice,
            'is_secret' => (bool) $post->is_secret,
            'is_new' => $post->created_at && $post->created_at->diffInHours(now()) < $newHours,
        ])->toArray();
    }

    /**
     * 작성자 표시 이름을 나중에 계산할 때 쓸 표식을 만듭니다.
     *
     * 최근글과 인기글 배열은 캐시에 저장된다. 회원 이름을 구워 넣으면 회원이 이름을 바꾸거나 표시 이름 설정이
     * 바뀌어도 캐시가 살아 있는 동안 옛 이름이 나간다. 그래서 회원 번호와 비회원 이름, 게시판만 담아 두고
     * 이름은 서비스가 캐시에서 꺼낸 뒤 계산한다(응답 전에 이 표식을 뺀다).
     *
     * @param  Post  $post  게시글 (`user_id`, `author_name`)
     * @param  int  $boardId  게시판 ID
     * @return array{user_id: int|null, guest_name: string|null, board_id: int} 표식
     */
    private function authorMarker($post, int $boardId): array
    {
        return [
            'user_id' => $post->user_id !== null ? (int) $post->user_id : null,
            'guest_name' => $post->author_name,
            'board_id' => $boardId,
        ];
    }

    /**
     * 최신글 위젯 한 줄에 실을 반응 합계를 만듭니다.
     *
     * 게시판이 반응을 껐거나 활성 유형이 없으면 **빈 배열**을 돌려 `reaction_total`
     * 키 자체가 payload 에 실리지 않게 한다(2026-09-16 결정). 켜져 있으면 활성
     * 유형의 카운트만 더한다 — 비활성으로 돌린 유형의 잔여 카운트는 제외해야
     * 목록·상세(PostResource)와 같은 수가 나온다.
     *
     * @param  Post  $post  게시글
     * @param  Board|null  $board  게시판 (반응 설정 보유)
     * @return array<string, int> `reaction_total` 한 칸 또는 빈 배열
     */
    private function reactionTotalFor($post, $board): array
    {
        if (! BoardResource::reactionsEnabled($board)) {
            return [];
        }

        $stored = $post->reaction_counts ?? [];
        $total = 0;

        foreach (BoardResource::buildReactionTypeOptions($board->active_reaction_types ?? []) as $option) {
            $total += (int) ($stored[(string) $option['id']] ?? 0);
        }

        return ['reaction_total' => $total];
    }

    /**
     * 게시판의 게시글 개수를 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return int 게시글 개수
     */
    public function getBoardPostsCount(string $slug): int
    {
        $board = Board::where('slug', $slug)->first();

        if (! $board) {
            return 0;
        }

        return Post::query()
            ->where('board_id', $board->id)
            ->whereNull('deleted_at')
            ->count();
    }

    /**
     * 전체 게시판의 게시글 개수를 집계합니다.
     *
     * board_posts 단일 테이블에서 활성 게시판 board_id 기반 단일 쿼리로 집계합니다.
     *
     * @return int 전체 게시글 개수
     */
    public function getTotalPostsCount(): int
    {
        return (int) Board::where('is_active', true)->sum('posts_count');
    }

    /**
     * 전체 게시판의 댓글 개수를 집계합니다.
     *
     * board_comments 단일 테이블에서 활성 게시판 board_id 기반 단일 쿼리로 집계합니다.
     *
     * @return int 전체 댓글 개수
     */
    public function getTotalCommentsCount(): int
    {
        // audit:allow query-unbounded-get reason: boards 는 운영자 등록 설정성 테이블 — 행 수가 운영자 행위에 묶여 데이터 증가에 비례하지 않는다
        $activeBoardIds = Board::where('is_active', true)->pluck('id');

        return Comment::query()
            ->whereIn('board_id', $activeBoardIds)
            ->whereNull('deleted_at')
            ->count();
    }

    /**
     * 인기 게시글을 조회합니다. (조회수 > 댓글 수 기준, 기간별 필터링)
     *
     * board_posts 단일 테이블에서 활성 게시판의 인기 게시글을 조회합니다.
     * - 정렬: 조회수 내림차순, 동일 조회수 시 댓글 수 내림차순
     * - 기간별 필터링 (today, week, month, year)
     * - idx_board_posts_board_status_created 인덱스로 기간 범위를 먼저 좁힌 후 filesort
     * - today/week: 수천 건 이내로 1회차부터 빠름
     * - month/year: 수만 건 이상이나 캐시(getCachedPopularPosts)가 커버
     *
     * @param  string  $period  기간 필터 (today, week, month, year)
     * @param  int  $limit  조회 개수
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 popular — 작성자·첨부 조인이 있어 조건은 컬럼을 한정해야 한다)
     * @return array<int, array<string, mixed>>
     */
    public function getPopularPosts(string $period, int $limit, ?PostQueryExtensions $extensions = null): array
    {
        // audit:allow query-unbounded-get reason: boards 는 운영자 등록 설정성 테이블 — 행 수가 운영자 행위에 묶여 데이터 증가에 비례하지 않는다
        $activeBoardIds = Board::where('is_active', true)->pluck('id');

        if ($activeBoardIds->isEmpty()) {
            return [];
        }

        // 기간별 날짜 필터 계산
        $dateFilter = match ($period) {
            // 인기글은 기간별 공용 캐시라 보는 사람마다 경계를 달리할 수 없다 — 사이트 표준시 자정(7.1.0)
            'today' => Carbon::now(TimezoneHelper::getSiteTimezone() ?: 'UTC')->startOfDay()->utc(),
            'week' => now()->subWeek(),
            'month' => now()->subMonth(),
            'year' => now()->subYear(),
            default => now()->subYear(),
        };

        // 테이블명은 모델에서 얻는다 (문자열 하드코딩 금지). LEFT() 는 빌더에 대응 표현이
        // 없는 표준 SQL 함수라 이 컬럼 하나만 raw 로 두고, 프리픽스는 연결 설정에서 읽는다.
        $postsTable = (new Post)->getTable();
        $usersTable = (new User)->getTable();
        $attachmentsTable = (new Attachment)->getTable();
        $prefixedPostsTable = DB::getTablePrefix().$postsTable;

        $query = Post::query()
            ->with('board:id,slug,name')
            ->leftJoin($usersTable, "{$postsTable}.user_id", '=', "{$usersTable}.id")
            ->leftJoin($attachmentsTable, function ($join) use ($usersTable, $attachmentsTable) {
                $join->on("{$attachmentsTable}.attachmentable_id", '=', "{$usersTable}.id")
                    ->where("{$attachmentsTable}.attachmentable_type", '=', User::class)
                    ->where("{$attachmentsTable}.collection", '=', 'avatar');
            })
            ->select([
                'board_posts.id',
                'board_posts.board_id',
                'board_posts.title',
                DB::raw("LEFT(`{$prefixedPostsTable}`.`content`, 300) as content_raw"),
                'board_posts.user_id',
                'board_posts.author_name as guest_author_name',
                "{$usersTable}.status as user_status",
                "{$attachmentsTable}.hash as attachment_hash",
                'board_posts.view_count',
                'board_posts.comments_count',
                'board_posts.created_at',
            ])
            ->whereIn('board_posts.board_id', $activeBoardIds)
            ->whereNull('board_posts.deleted_at')
            ->whereNull('board_posts.parent_id')
            ->where('board_posts.status', 'published')
            ->where('board_posts.is_secret', false)
            ->where('board_posts.created_at', '>=', $dateFilter);

        $extensions?->apply('popular', $query);

        $posts = $query
            ->orderBy('board_posts.view_count', 'desc')
            ->orderBy('board_posts.comments_count', 'desc')
            ->limit($limit)
            ->get();

        return $posts->map(function ($post) {
            $viewCount = $post->view_count ?? 0;
            $commentCount = $post->comments_count ?? 0;

            // Avatar URL 결정 — 코어 첨부 URL 조립은 코어 모델 단일 지점에 위임
            $avatarUrl = null;
            if ($post->user_id && $post->attachment_hash) {
                $avatarUrl = Attachment::urlForHash($post->attachment_hash);
            }

            // 사용자 상태 처리 (탈퇴한 사용자는 익명화)
            $userStatus = $post->user_id ? UserStatus::tryFrom($post->user_status) : null;
            $isWithdrawn = $userStatus === UserStatus::Withdrawn;
            // 회원 글의 작성자 이름은 여기서 정하지 않는다. 이 배열은 캐시에 저장되어 모든 요청이 같은 값을 받으므로,
            // 서비스가 캐시에서 꺼낸 뒤 `_author` 로 그 시점의 표시 이름을 계산해 채운다(비회원 글은 입력한 이름).
            $authorName = $post->user_id ? null : $post->guest_author_name;

            return [
                'id' => $post->id,
                'board_slug' => $post->board?->slug,
                'board_name' => $post->board?->getLocalizedName(),
                'title' => $post->title,
                'excerpt' => mb_substr(strip_tags((string) ($post->content_raw ?? '')), 0, 100),
                'author' => [
                    'id' => $post->user_id,
                    'name' => $authorName,
                    // 이메일은 싣지 않는다 — 이 배열은 호출자 권한과 무관하게 캐시에 저장되어 모든 요청이
                    // 같은 값을 받으므로 응답 시점 게이트가 닿지 않는다. 키는 응답 구조 호환을 위해 유지한다.
                    'email' => null,
                    'is_guest' => ! $post->user_id,
                    'avatar' => $isWithdrawn ? null : $avatarUrl,
                    'status' => $post->user_status,
                    'status_label' => $userStatus?->label() ?? $post->user_status,
                ],
                '_author' => [
                    'user_id' => $post->user_id !== null ? (int) $post->user_id : null,
                    'guest_name' => $post->guest_author_name,
                    'board_id' => (int) $post->board_id,
                ],
                'view_count' => $viewCount,
                'comment_count' => $commentCount,
                'created_at' => $this->formatCreatedAt(Carbon::parse($post->created_at)),
                'created_at_formatted' => $this->formatCreatedAtFormat($post->created_at, g7_module_settings('sirsoft-board', 'display.date_display_format', 'standard')),
                // 캐시에서 꺼낼 때 날짜 표기·New 를 다시 계산하는 원본(UTC) — 응답 전에 뺀다
                '_created_at' => $post->created_at ? Carbon::parse($post->created_at)->toIso8601String() : null,
            ];
        })->toArray();
    }

    /**
     * 활성화된 게시판 목록을 조회합니다.
     *
     * @param  string|null  $slug  특정 게시판 슬러그 (null이면 전체)
     * @return Collection 활성 게시판 컬렉션
     */
    public function getActiveBoards(?string $slug = null): Collection
    {
        $query = Board::where('is_active', true);

        if (! empty($slug)) {
            $query->where('slug', $slug);
        }

        return $query->get();
    }

    /**
     * Sitemap 생성용으로 활성 게시판을 순회자로 조회합니다.
     *
     * @param  int  $chunkSize  청크 크기
     * @return iterable<Board> 활성 게시판 순회자 (id, slug, updated_at 만 조회)
     */
    public function streamActiveForSitemap(int $chunkSize = 500): iterable
    {
        return Board::where('is_active', true)
            ->select(['id', 'slug', 'updated_at'])
            ->orderBy('id')
            ->lazyById($chunkSize);
    }

    /**
     * 필터용 전체 활성 게시판 목록을 반환합니다.
     *
     * 관리자가 정한 표시 순서(`display_order`)를 따르고, 같은 순서는 만든 순서·id 로 정한다.
     *
     * @return Collection 활성 게시판 컬렉션 (표시 순서)
     */
    public function getActiveBoardsList(): Collection
    {
        // audit:allow query-unbounded-get reason: boards 는 운영자 등록 설정성 테이블 — 행 수가 운영자 행위에 묶여 데이터 증가에 비례하지 않는다
        return Board::where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * 게시판을 일괄 업데이트합니다.
     *
     * @param  array<string, mixed>  $data  업데이트할 데이터
     * @param  bool  $applyAll  전체 적용 여부
     * @param  array<int>  $boardIds  특정 게시판 ID 목록 (applyAll=false일 때 사용)
     * @return int 업데이트된 게시판 수
     */
    public function bulkUpdate(array $data, bool $applyAll = true, array $boardIds = []): int
    {
        $query = Board::query();

        if (! $applyAll && ! empty($boardIds)) {
            $query->whereIn('id', $boardIds);
        }

        // query()->update()는 Eloquent 캐스트를 적용하지 않으므로
        // array 캐스트 필드는 JSON으로 직렬화하여 전달해야 함
        $arrayCastFields = array_keys(array_filter(
            (new Board)->getCasts(),
            fn (string $cast) => $cast === 'array'
        ));
        foreach ($arrayCastFields as $field) {
            if (isset($data[$field]) && is_array($data[$field])) {
                $data[$field] = json_encode($data[$field]);
            }
        }

        return $query->update($data);
    }

    /**
     * 게시판 ID 목록별 게시글 개수를 조회합니다.
     *
     * @param  array<int>  $boardIds  게시판 ID 목록
     * @return array<int, int> board_id => count 매핑
     */
    public function getPostsCountByBoardIds(array $boardIds): array
    {
        return Post::whereIn('board_id', $boardIds)
            ->groupBy('board_id')
            ->selectRaw('board_id, COUNT(*) as count')
            ->pluck('count', 'board_id')
            ->toArray();
    }

    /**
     * 활성화된 게시판 목록을 정렬 옵션과 함께 조회합니다.
     *
     * @param  string  $orderBy  정렬 기준 컬럼
     * @param  string  $orderDirection  정렬 방향 (asc/desc)
     * @return Collection 활성 게시판 컬렉션
     */
    public function getActiveBoardsOrdered(string $orderBy = 'created_at', string $orderDirection = 'desc'): Collection
    {
        // audit:allow query-unbounded-get reason: boards 는 운영자 등록 설정성 테이블 — 행 수가 운영자 행위에 묶여 데이터 증가에 비례하지 않는다
        $query = Board::where('is_active', true)
            ->orderBy($orderBy, $orderDirection);

        // 동점 구간에서도 순서를 하나로 정한다 — 같은 초에 만든 게시판이 요청마다 다른 순서로 나오지 않게.
        // 표시 순서 정렬은 「같은 순서면 만든 순서」라 created_at·id 를 오름차순으로 붙인다.
        if ($orderBy === 'display_order') {
            $query->orderBy('created_at')->orderBy('id');
        } else {
            $query->orderBy('id', $orderDirection);
        }

        return $query->get();
    }

    /**
     * 활성 게시판의 통계를 조회합니다 (게시판 수, 게시글 수, 댓글 수).
     *
     * boards 테이블의 카운팅 컬럼을 SUM하여 단일 쿼리로 집계합니다.
     *
     * @return object{boards_count: int, posts_total: int, comments_total: int}
     */
    public function getActiveBoardStats(): object
    {
        return Board::where('is_active', true)
            ->selectRaw('COUNT(*) as boards_count, COALESCE(SUM(posts_count), 0) as posts_total, COALESCE(SUM(comments_count), 0) as comments_total')
            ->first();
    }

    /**
     * 메뉴용 경량 게시판 목록을 조회합니다.
     *
     * 메뉴 렌더링·결과 훅 리스너에 필요한 최소 컬럼만 조회합니다. 순서는 관리자가 정한 표시 순서이고,
     * 같은 순서는 만든 순서·id 로 정합니다(같은 초에 만든 게시판의 순서가 요청마다 바뀌지 않게).
     *
     * @return Collection 활성 게시판 컬렉션 (id, name, slug, display_order, created_at)
     */
    public function getActiveBoardsForMenu(): Collection
    {
        // audit:allow query-unbounded-get reason: boards 는 운영자 등록 설정성 테이블 — 행 수가 운영자 행위에 묶여 데이터 증가에 비례하지 않는다
        return Board::where('is_active', true)
            ->select(['id', 'name', 'slug', 'display_order', 'created_at'])
            ->orderBy('display_order')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * 새 게시판에 매길 표시 순서를 반환합니다 (현재 최댓값 + 1 — 맨 끝).
     *
     * 순서를 한 번도 정하지 않은 사이트는 최댓값이 0 이라 1 이 되고, 0 들의 뒤인 맨 끝에 붙는다.
     *
     * @return int 다음 표시 순서
     */
    public function nextDisplayOrder(): int
    {
        return (int) Board::max('display_order') + 1;
    }

    /**
     * 게시판 표시 순서를 한 번의 UPDATE 로 일괄 갱신합니다.
     *
     * @param  array<int, int>  $idToOrder  게시판 id => 표시 순서
     * @return void 반환값 없음
     */
    public function updateDisplayOrders(array $idToOrder): void
    {
        if ($idToOrder === []) {
            return;
        }

        // id·순서를 정수로 강제해 식에 직접 넣는다 — update() 의 원시 식에는 바인딩을 따로 줄 수 없다
        $cases = [];
        foreach ($idToOrder as $id => $order) {
            $cases[] = sprintf('WHEN %d THEN %d', (int) $id, (int) $order);
        }

        Board::whereIn('id', array_keys($idToOrder))->update([
            'display_order' => DB::raw('CASE id '.implode(' ', $cases).' END'),
        ]);
    }

    /**
     * 게시판 id => 표시 순서 맵을 반환합니다 (모든 게시판, 활성·비활성 포함).
     *
     * @return array<int, int> 게시판 id => 표시 순서
     */
    public function getDisplayOrderMap(): array
    {
        return Board::orderBy('id')->pluck('display_order', 'id')
            ->map(fn ($order) => (int) $order)
            ->all();
    }

    /**
     * 모든 게시판의 id 목록을 반환합니다 (활성·비활성 포함, id 오름차순).
     *
     * @return array<int, int> 게시판 id 목록
     */
    public function getAllIds(): array
    {
        return Board::orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * 특정 유형의 게시판 개수를 반환합니다.
     *
     * @param  string  $type  게시판 유형 slug
     * @return int 해당 유형의 게시판 개수
     */
    public function countByType(string $type): int
    {
        return Board::where('type', $type)->count();
    }

    /**
     * 게시판의 posts_count 컬럼을 **공개 원글 수**로 재계산해 갱신합니다.
     *
     * 기준: `status = published` AND `deleted_at IS NULL` AND `parent_id IS NULL`.
     * 비밀글은 **센다** — 제목이 보이는 정책이라(2026-02-04) 목록 건수와 맞아야 한다.
     *
     * 종전에는 `deleted_at IS NULL` 만 보아 블라인드 글과 답글까지 세, 게시판 목록의 글 수와 인기
     * 게시판 순위가 「그 게시판 목록 화면에서 셀 수 있는 수」와 달랐다(전수조사 ⑥).
     * 이 변경으로 기존 사이트의 보이는 숫자가 줄어든다 — 업그레이드에서 전 게시판을 재집계하고
     * CHANGELOG `### Changed` 에 그 사실을 적는다.
     *
     * @param  int  $boardId  게시판 ID
     * @return int 갱신된 카운트 값
     */
    public function recalculatePostsCount(int $boardId): int
    {
        $count = Post::where('board_id', $boardId)
            ->whereNull('deleted_at')
            ->whereNull('parent_id')
            ->where('status', PostStatus::Published->value)
            ->count();
        Board::where('id', $boardId)->update(['posts_count' => $count]);

        return $count;
    }

    /**
     * 게시판의 comments_count 컬럼을 **공개 댓글 수**로 재계산해 갱신합니다.
     *
     * 기준: `status = published` AND `deleted_at IS NULL`. 대댓글은 **센다** — 글의 답글과 달리
     * 댓글 영역에 그대로 보이는 항목이라 목록 건수에 포함되는 것이 맞다. 비밀 댓글도 센다.
     *
     * @param  int  $boardId  게시판 ID
     * @return int 갱신된 카운트 값
     */
    public function recalculateCommentsCount(int $boardId): int
    {
        $count = Comment::where('board_id', $boardId)
            ->whereNull('deleted_at')
            ->where('status', PostStatus::Published->value)
            ->count();
        Board::where('id', $boardId)->update(['comments_count' => $count]);

        return $count;
    }

    /**
     * {@inheritDoc}
     */
    public function stripReactionCodes(array $codes): int
    {
        if ($codes === []) {
            return 0;
        }

        // active_reaction_types 는 JSON 컬럼이 아니라 TEXT + array 캐스트라 JSON 함수로
        // 거를 수 없다 — LIKE 로 후보를 좁힌 뒤 PHP 에서 정확히 거른다.
        $query = Board::query()->where(function ($q) use ($codes) {
            foreach ($codes as $code) {
                $q->orWhere('active_reaction_types', 'like', '%"'.$code.'"%');
            }
        });

        $updated = 0;

        foreach ($query->get() as $board) {
            $current = $board->active_reaction_types ?? [];
            $next = array_values(array_diff($current, $codes));

            if ($next !== $current) {
                $board->active_reaction_types = $next;
                $board->save();
                $updated++;
            }
        }

        return $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function getBoardsWithDisplayNameSetting(): Collection
    {
        // audit:allow query-unbounded-get reason: boards 는 운영자 등록 설정성 테이블 — 행 수가 운영자 행위에 묶여 데이터 증가에 비례하지 않는다
        return Board::query()
            ->whereNotNull('display_name_setting')
            ->get(['id', 'slug', 'name', 'display_name_setting']);
    }
    /**
     * {@inheritDoc}
     */
    public function hasFeedEnabledBoard(): bool
    {
        return Board::query()->where('use_rss', true)->exists();
    }
}
