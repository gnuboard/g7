<?php

namespace Modules\Sirsoft\Board\Services;

use App\Contracts\Extension\CacheInterface;
use App\Contracts\Repositories\UserRepositoryInterface;
use App\Enums\TotalRelation;
use App\Extension\HookManager;
use App\Helpers\PermissionHelper;
use App\Search\SearchPagePolicy;
use App\Seo\BotDetector;
use App\Seo\SeoRenderRequest;
use App\Support\Query\BoundedCount;
use App\Support\Query\BoundedPage;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Board\DisplayName\BoardDisplayNames;
use Modules\Sirsoft\Board\Enums\BoardOrderBy;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Enums\ReplyDeletePolicy;
use Modules\Sirsoft\Board\Enums\TriggerType;
use Modules\Sirsoft\Board\Exceptions\DeletedContentBlindException;
use Modules\Sirsoft\Board\Exceptions\PostHasRepliesException;
use Modules\Sirsoft\Board\Fields\GuestAuthorFields;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\AttachmentRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\CommentRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostLinkRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRelocationRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostScrapRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\ReactionRepositoryInterface;
use Modules\Sirsoft\Board\Support\BoardManageScope;
use Modules\Sirsoft\Board\Support\BoardReadGate;
use Modules\Sirsoft\Board\Support\BoardReadScope;
use Modules\Sirsoft\Board\Support\PostBodyHtml;
use Modules\Sirsoft\Board\Support\PostBodySearchScope;
use Modules\Sirsoft\Board\Support\PostContentGate;
use Modules\Sirsoft\Board\Support\PostQueryExtensions;
use Modules\Sirsoft\Board\Support\ReadHookContext;
use Modules\Sirsoft\Board\Support\SecretThreadAccess;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 게시글 관리 서비스 클래스
 *
 * 게시글의 생성, 수정, 삭제 등 비즈니스 로직을 담당하며,
 * 훅 시스템과 작업 이력 관리 기능을 제공합니다.
 */
class PostService
{
    /**
     * 게시글 수정·삭제용 검증 토큰을 싣는 요청 헤더 이름.
     *
     * 이 토큰은 종전에 GET 쿼리 파라미터로만 다녔다 — 자격증명이 주소에 실리면 웹서버
     * 접근 기록과 Referer 에 그대로 남는다. 헤더로 옮기되, 이미 본문으로 보내는 저장·삭제
     * 요청과 외부 연동을 깨지 않도록 기존 경로도 계속 받는다.
     */
    public const VERIFY_TOKEN_HEADER = 'X-Board-Post-Verify-Token';

    /**
     * 검색 정렬 이름 → [실제 컬럼, 방향] 선언
     *
     * 코어({@see SearchPagePolicy})가 이 선언을 읽어 커서 적용 여부를 판정한다.
     * 여기에 없는 정렬 이름(관련도순 등)은 커서로 처리하지 않고 offset 을 유지한다.
     */
    public const SEARCH_SORT_MAP = [
        'latest' => ['created_at', 'desc'],
        'oldest' => ['created_at', 'asc'],
        'views' => ['view_count', 'desc'],
        'popular' => ['view_count', 'desc'],
    ];

    /**
     * 커서(키셋) 경계로 쓸 수 있는 실제 컬럼 선언
     *
     * 커서는 정렬 키를 WHERE 절 경계로 삼으므로 계산값·별칭은 넣을 수 없다.
     */
    public const SEARCH_CURSOR_COLUMNS = ['created_at', 'view_count'];

    /**
     * PostService 생성자
     *
     * @param  PostRepositoryInterface  $postRepository  게시글 Repository
     * @param  BoardService  $boardService  게시판 서비스
     * @param  AttachmentRepositoryInterface  $attachmentRepository  첨부파일 Repository
     * @param  AttachmentService  $attachmentService  첨부파일 서비스
     * @param  CommentRepositoryInterface  $commentRepository  댓글 Repository
     * @param  CommentService  $commentService  댓글 서비스
     * @param  CacheInterface  $cache  모듈 캐시 (목록 총 건수·통계 캐시)
     * @param  PostContentMediaService  $contentMediaService  본문 미디어 서비스
     * @param  PostLinkRepositoryInterface  $postLinkRepository  글 링크 저장소
     * @param  ReactionRepositoryInterface  $reactionRepository  반응 저장소 (영구 삭제 정리)
     * @param  PostScrapRepositoryInterface  $postScrapRepository  스크랩 저장소 (영구 삭제 정리)
     * @param  UserRepositoryInterface  $userRepository  회원 조회 Repository (관리자 목록의 회원 필터)
     */
    public function __construct(
        private PostRepositoryInterface $postRepository,
        private BoardService $boardService,
        private AttachmentRepositoryInterface $attachmentRepository,
        private AttachmentService $attachmentService,
        private CommentRepositoryInterface $commentRepository,
        private CommentService $commentService,
        private CacheInterface $cache,
        private PostContentMediaService $contentMediaService,
        private PostLinkRepositoryInterface $postLinkRepository,
        private ReactionRepositoryInterface $reactionRepository,
        private PostScrapRepositoryInterface $postScrapRepository,
        private UserRepositoryInterface $userRepository
    ) {}

    /**
     * 회원 UUID 를 관리자 목록 필터용 회원 ID 로 해석합니다.
     *
     * 없는 UUID 는 -1 을 돌린다 — 필터를 무시하고 null 을 돌리면 「이 회원의 글」 을 요청한
     * 화면에 전 회원 글이 뜬다. 빈 결과가 올바른 답이다(반응·스크랩 목록과 같은 규칙).
     *
     * @param  string  $uuid  회원 UUID
     * @return int 회원 ID (없으면 -1)
     */
    public function resolveMemberFilterId(string $uuid): int
    {
        return (int) ($this->userRepository->findByUuid($uuid)?->id ?? -1);
    }

    /**
     * 글들의 링크 행을 지웁니다 (개인정보 보유기간 「삭제」 모드 — 작성자가 쓴 링크 주소·표시 이름 파기).
     *
     * @param  array<int, int>  $postIds  게시글 ID 목록
     * @return int 지운 행 수
     */
    public function purgeLinksByPostIds(array $postIds): int
    {
        return $this->postLinkRepository->deleteByPostIds($postIds);
    }

    /**
     * 게시판 안 게시글을 소프트 삭제분까지 범위 검사 없이 조회합니다 (부모 글 비밀 게이트 판정용).
     *
     * 댓글 목록 API 가 부모 글의 비밀글 여부를 보는 데 쓴다 — 없으면 null(호출자가 404 로 닫는다, fail-closed).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @return Post|null 게시글 또는 null
     */
    public function findPostForGate(string $slug, int $id): ?Post
    {
        return $this->postRepository->find($slug, $id);
    }

    /**
     * 게시글들(답변 포함 ID 목록)과 하위 데이터를 영구 삭제합니다 — 이커머스 샘플 재시드 정리 전용.
     *
     * 각 하위 데이터는 자기 리포지토리가 지우고 순서만 여기서 정한다(글 리포지토리가 다른 모델에 쓰지 않는다, 계층 규정).
     * 첨부 파일 본문과 본문 미디어 행은 호출자가 먼저 AttachmentService::purgeByPostIds·purgeContentMediaByPostIds 로
     * 정리한다 — 여기서는 남은 첨부 행만 지운다. 반응(글·댓글) → 스크랩 → 링크 → 첨부 행 → 이동·복사 기록 → 항목 값 → 댓글 → 글 순서, 한 트랜잭션.
     *
     * @param  int  $boardId  게시판 ID (다른 게시판의 같은 ID 는 지우지 않는다)
     * @param  array<int, int>  $postIds  원글과 자손 답글 ID 목록 (PostRepository::collectWithRepliesIds 결과)
     * @return int 삭제된 게시글 수
     */
    public function purgePostsWithReplies(int $boardId, array $postIds): int
    {
        if ($postIds === []) {
            return 0;
        }

        return (int) DB::transaction(function () use ($boardId, $postIds) {
            $commentIds = $this->commentRepository->getIdsWithTrashedByPostIds($boardId, $postIds);

            $this->reactionRepository->deleteByTargets('post', $postIds);
            $this->reactionRepository->deleteByTargets('comment', $commentIds);
            $this->postScrapRepository->deleteByPostIds($postIds);
            $this->postLinkRepository->deleteByPostIds($postIds);
            $this->attachmentRepository->forceDeleteRowsByPostIds($boardId, $postIds);
            app(PostRelocationRepositoryInterface::class)->deleteByPostIds($postIds);
            // 글과 댓글에 딸린 항목 값(글 추가 항목, 비회원 작성자 항목) — 값 테이블은 소유자 ID 로만 찾을 수 있어 행을 지우기 전에 파기한다
            app(PostFields::class)->purgeMany($postIds);
            app(GuestAuthorFields::class)->purgeMany(GuestAuthorFields::OWNER_COMMENT, $commentIds);
            $this->commentRepository->forceDeleteByPostIds($boardId, $postIds);

            return $this->postRepository->forceDeleteRowsByIds($boardId, $postIds);
        });
    }

    /**
     * 목록 검색 필터에 검색어가 본문으로 걸려도 되는 범위를 싣습니다.
     *
     * 남의 비밀글·블라인드 글·삭제된 글은 제목으로만 걸리고, 본문으로는 내 글과 상세에서 그 본문을 볼 수 있는 권한자만 걸린다.
     * 관리자 목록도 같다 — 글 조회 권한만 가진 관리자가 본문 검색으로 비밀글 내용을 맞혀 볼 수 있었다(KVE-2026-3719).
     * 글 추가 항목순 정렬도 같은 범위를 쓴다 — 볼 수 없는 글은 값 없는 글로 놓인다.
     * 검색어도 항목 정렬도 없는 목록은 그대로 둔다. 목록과 총 건수가 같은 조건을 써야 페이지 수가 맞는다.
     *
     * @param  array<string, mixed>  $filters  필터
     * @param  string  $slug  게시판 슬러그
     * @param  string  $context  user | admin
     * @return array<string, mixed> 필터
     */
    private function withBodySearchScope(array $filters, string $slug, string $context): array
    {
        if (empty($filters['search']) && empty($filters['order_field'])) {
            return $filters;
        }

        $gate = app(PostContentGate::class);
        $admin = $context === 'admin';
        $bodyDenied = ! $admin && ! BoardReadGate::canSlug($slug, 'posts.read');

        // 목록 행은 목록 보기 범위로 열리지만 본문 매칭은 글 읽기 범위 안의 글만이다 — 읽기 범위가 더 좁은 역할
        // (목록=전체·읽기=본인 글만)이 남의 글을 본문 검색어로 찾아 본문을 추측하지 못하게 한다(S9·S3)
        $readScope = null;
        if (! $admin && ! $bodyDenied && Auth::check()) {
            $board = $this->boardService->getBoardBySlug($slug, checkScope: false);
            $spec = BoardReadScope::resolve([$board], Auth::user(), 'posts.read');
            $readScope = ($spec['self'] !== [] || $spec['role'] !== []) ? $spec : null;
        }

        $filters['body_search_scope'] = new PostBodySearchScope(
            Auth::id(),
            $gate->canSearchAllSecretBodies($slug, $admin),
            $gate->canSearchAllBlindedBodies($slug, $admin),
            $readScope,
            // 사용자 목록은 목록 보기 권한으로 열린다(1.3.3) — 글 읽기 권한이 없으면 본문·추가 항목으로 찾거나 줄 세우지 못한다(S9)
            bodyDenied: $bodyDenied,
        );

        return $filters;
    }

    /**
     * 게시글 목록을 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array  $filters  필터 조건
     * @param  int  $perPage  페이지당 항목 수
     * @param  bool  $withTrashed  삭제된 게시글 포함 여부
     * @param  string  $context  컨텍스트 (admin 또는 user)
     * @param  Board|null  $board  게시판 모델 (이미 조회된 경우 전달하여 중복 쿼리 방지)
     * @return LengthAwarePaginator 게시글 목록
     *
     * @throws ModelNotFoundException 게시판을 찾을 수 없는 경우
     */
    public function getPosts(string $slug, array $filters = [], int $perPage = 15, bool $withTrashed = false, string $context = 'admin', ?Board $board = null): Paginator
    {
        // 조회 결과 훅은 사용자 맥락에서만 발행한다 — 관리자 목록과 공유하는 메서드라 관리자 조회 동작은 그대로 둔다
        $hookContext = $context === 'user'
            ? ReadHookContext::make(['board' => $board, 'filters' => $filters, 'with_trashed' => $withTrashed])
            : null;

        if ($hookContext !== null) {
            HookManager::doAction('sirsoft-board.post.before_public_list', $hookContext);
        }

        // 게시판 존재성 검증 (board가 전달되지 않은 경우에만)
        if (! $board) {
            $this->validateBoardExists($slug);
        }

        // 컨텍스트 기반 스코프 권한 식별자 설정
        // 사용자 목록은 목록 보기 권한(posts.list, 1.3.3)의 범위로 건다 — 행에 실리는 본문 계열 값은 리소스가 글 읽기로 다시 판정한다
        $scopePermission = $context === 'admin'
            ? "sirsoft-board.{$slug}.admin.posts.read"
            : "sirsoft-board.{$slug}.posts.list";
        $filters['scope_permission'] = $scopePermission;

        $filters = $this->withBodySearchScope($filters, $slug, $context);

        // 확장이 목록을 좁히는 조건(원글·공지·답글 줄). 건수(getTotalNormalPosts 의 count)와 같은 조건이어야 페이지 수가 맞는다
        $extensions = PostQueryExtensions::collect(['list', 'notice', 'reply'], [
            'audience' => $context,
            'board' => $board ?? fn () => $this->boardService->getBoardBySlug($slug, checkScope: false),
        ]);

        $posts = $this->postRepository->paginate($slug, $filters, $perPage, $withTrashed, $board, $extensions);

        if ($hookContext !== null) {
            // 페이지네이터를 받아 페이지네이터로 돌려준다. 항목을 빼도 건수는 그대로다 — 목록을 좁히는 용도가 아니다
            $posts = HookManager::applyFilters('sirsoft-board.post.filter_public_list_result', $posts, $hookContext);

            HookManager::doAction('sirsoft-board.post.after_public_list', $posts, $hookContext);
        }

        return $posts;
    }

    /**
     * 전체 일반 게시글(원글) 수를 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array  $filters  필터 조건
     * @param  bool  $withTrashed  삭제된 게시글 포함 여부
     * @param  string  $context  호출 컨텍스트 (admin/user — 권한 스코프 판정용)
     * @return BoundedCount 일반 게시글 수 + 정확도 (답글, 공지 제외)
     *
     * @throws ModelNotFoundException 게시판을 찾을 수 없는 경우
     */
    public function getTotalNormalPosts(string $slug, array $filters = [], bool $withTrashed = false, string $context = 'admin'): BoundedCount
    {
        // 게시판 존재성 검증
        $this->validateBoardExists($slug);

        // 컨텍스트 기반 스코프 권한 식별자 설정
        // 사용자 목록은 목록 보기 권한(posts.list, 1.3.3)의 범위로 건다 — 행에 실리는 본문 계열 값은 리소스가 글 읽기로 다시 판정한다
        $scopePermission = $context === 'admin'
            ? "sirsoft-board.{$slug}.admin.posts.read"
            : "sirsoft-board.{$slug}.posts.list";
        $filters['scope_permission'] = $scopePermission;
        // 목록과 같은 검색 조건이어야 페이지 수가 맞는다
        $filters = $this->withBodySearchScope($filters, $slug, $context);

        $extensions = PostQueryExtensions::collect(['count', 'reply'], [
            'audience' => $context,
            'board' => fn () => $this->boardService->getBoardBySlug($slug, checkScope: false),
        ]);

        return $this->postRepository->countNormalPosts($slug, $filters, $withTrashed, $extensions);
    }

    /**
     * 일반 게시글(원글) 수를 캐시에서 조회합니다.
     *
     * 필터가 없는 기본 목록은 캐시를 사용하고 (TTL: cache.default_ttl 설정값),
     * 필터(검색/카테고리 등)가 적용된 경우 실제 COUNT를 실행합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $boardId  게시판 ID
     * @param  array  $filters  필터 조건
     * @param  bool  $withTrashed  삭제된 게시글 포함 여부
     * @param  string  $context  컨텍스트 (admin 또는 user)
     * @return BoundedCount 일반 게시글 수 + 정확도
     */
    public function getCachedNormalPostCount(string $slug, int $boardId, array $filters = [], bool $withTrashed = false, string $context = 'admin'): BoundedCount
    {
        // 필터가 적용된 경우 캐시 미사용 — 실제 COUNT 실행
        $hasActiveFilters = ! empty($filters['search'])
            || (isset($filters['category']) && $filters['category'] !== '' && $filters['category'] !== null)
            || ! empty($filters['status'])
            || ! empty($filters['user_id'])
            || ! empty($filters['created_at_from'])
            || ! empty($filters['created_at_to']);

        if ($hasActiveFilters) {
            return $this->getTotalNormalPosts($slug, $filters, $withTrashed, $context);
        }

        // 관리자 목록은 삭제글 포함(withTrashed=true)이 기본이라, 이 조건에서 캐시를 건너뛰면
        // 관리자가 목록을 열 때마다 전체 COUNT 가 실행된다. 포함 여부는 결과가 달라지는
        // 축이므로 캐시를 우회하는 대신 **키를 나눈다** — 두 값이 서로를 덮어쓰지 않는다.
        // 맥락(관리자·사용자 목록)과 읽기 범위도 결과가 달라지는 축이다. 범위가 걸린 열람자(본인만·소유역할)는
        // 사람마다 건수가 달라 자기 키를 쓰고, 전체 범위 사용자·비회원은 공용 키를 쓴다 — 종전에는 먼저 목록을 연
        // 사람의 건수가 다른 사람의 전체 건수·페이지 수로 보였다(공개 #147). 확장 축(filter_list_cache_variant)이 끝에 붙는다.
        $scopePermission = $context === 'admin'
            ? "sirsoft-board.{$slug}.admin.posts.read"
            : "sirsoft-board.{$slug}.posts.list";
        $scope = PermissionHelper::getEffectiveScope($scopePermission);
        $cacheKey = "board_normal_count_{$boardId}"
            .($withTrashed ? '_with_trashed' : '')
            ."_{$context}"
            .($scope !== null ? "_{$scopePermission}_{$scope}_".Auth::id() : '')
            .PostQueryExtensions::cacheSuffix('normal_count', ['board_id' => $boardId, 'audience' => $context]);

        // 캐시에는 값 객체가 아니라 원시 배열을 담는다. 드라이버마다 직렬화 방식이 달라
        // 객체를 그대로 넣으면 복원 시 클래스 정의에 묶이고, 정확도 필드가 하나라도
        // 빠지면 잘린 건수가 정확한 것처럼 되살아난다.
        $cached = $this->cache->remember(
            $cacheKey,
            fn () => $this->getTotalNormalPosts($slug, $filters, $withTrashed, $context)->toArray(),
            (int) g7_core_settings('cache.default_ttl', 86400),
            tags: ['board-stats']
        );

        return new BoundedCount(
            (int) ($cached['total'] ?? 0),
            TotalRelation::tryFrom($cached['total_relation'] ?? '') ?? TotalRelation::Exact,
            $cached['result_cap'] ?? null,
        );
    }

    /**
     * ID로 게시글을 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  string  $context  호출 컨텍스트 (admin/user — 권한 스코프 판정용)
     * @param  bool  $checkScope  읽기 범위 검사 여부 (호출자가 범위를 이미 판정했으면 false)
     * @return Post 게시글 모델
     *
     * @throws ModelNotFoundException 게시판 또는 게시글을 찾을 수 없는 경우
     */
    public function getPost(string $slug, int $id, string $context = 'admin', bool $checkScope = true): Post
    {
        // 게시판 존재성 검증
        $this->validateBoardExists($slug);

        $post = $this->postRepository->findOrFail($slug, $id);

        // 컨텍스트 기반 스코프 접근 검사
        $scopePermission = $context === 'admin'
            ? "sirsoft-board.{$slug}.admin.posts.read"
            : "sirsoft-board.{$slug}.posts.read";

        if ($checkScope && ! PermissionHelper::checkScopeAccess($post, $scopePermission)) {
            throw new AccessDeniedHttpException(__('auth.scope_denied'));
        }

        return $post;
    }

    /**
     * 게시글을 생성합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array  $data  게시글 생성 데이터
     * @param  array<UploadedFile>  $files  업로드할 파일 배열
     * @param  array<int>  $attachmentIds  첨부파일 ID 배열 (업로드 완료된 파일)
     * @param  array  $options  추가 옵션 (예: ['skip_notification' => true])
     * @return Post 생성된 게시글 모델
     *
     * @throws ModelNotFoundException 게시판을 찾을 수 없는 경우
     */
    public function createPost(string $slug, array $data, array $files = [], array $attachmentIds = [], array $options = []): Post
    {
        // 게시판 존재성 검증 및 board_id 설정 (작성은 스코프 체크 불필요)
        $board = $this->boardService->getBoardBySlug($slug, checkScope: false);
        if (! $board) {
            throw new ModelNotFoundException(__('sirsoft-board::messages.errors.board_not_found'));
        }
        $data['board_id'] = $board->id;

        // temp_key 및 attachment_ids 추출
        $tempKey = $data['temp_key'] ?? null;
        unset($data['temp_key']);
        unset($data['attachment_ids']);

        // 비회원 작성자 항목 값(이메일 등)은 글의 컬럼이 아니다 — 글을 만든 뒤 같은 트랜잭션에서 따로 저장한다
        $guestFields = $data[GuestAuthorFields::BUNDLE] ?? null;
        // 글 추가 항목 값도 같은 자리에서 떼어 낸다
        $postFields = $data[PostFields::BUNDLE] ?? null;
        unset($data[GuestAuthorFields::BUNDLE], $data[PostFields::BUNDLE]);

        // 실패하면 정리할 것은 이 요청이 이을 수 있던 임시 첨부뿐이다 — 트랜잭션 전에 고른다
        $rollbackIds = $this->attachmentService->filterLinkableAttachmentIds($attachmentIds, $slug, $tempKey);

        DB::beginTransaction();
        try {
            // 답글인 경우 depth 자동 계산
            if (! empty($data['parent_id'])) {
                $parentPost = $this->postRepository->find($slug, (int) $data['parent_id']);
                $data['depth'] = $parentPost ? ($parentPost->depth + 1) : 1;
                // 원글이 옮겨지는 중이면 끝나기를 기다린다 — 옮겨졌으면 옛 게시판에 주인 없는 답변글을 남기지 않는다
                if ($parentPost && $this->postRepository->lockedBoardId((int) $parentPost->id) !== (int) $board->id) {
                    throw new ModelNotFoundException(__('sirsoft-board::messages.posts.error_404'));
                }
            } else {
                $data['depth'] = 0;
            }

            // 훅: before_create
            HookManager::doAction('sirsoft-board.post.before_create', $slug, $data);

            // 훅: filter_create_data
            $data = HookManager::applyFilters('sirsoft-board.post.filter_create_data', $data, $slug);

            // 링크·첨부 설명은 글의 컬럼이 아니다 — 필터 훅이 본 뒤 떼어 내 글을 만든 다음 같은 트랜잭션에서 저장한다
            [$links, $attachmentDescriptions] = $this->extractLinksAndDescriptions($data);

            // 본문 미디어 서명 주소를 정식 주소로 (편집기가 받은 서명 주소를 그대로 저장하지 않게)
            $data = $this->normalizeContentMedia($data, $slug);

            // HTML 본문은 저장 정책으로 거른다(1.3.3, 결함 ⑧·D13) — 새로 저장·수정하는 html 글에만. 기존 글은 건드리지 않는다
            $data = $this->sanitizeHtmlContent($data);

            // 게시글 생성
            $post = $this->postRepository->create($slug, $data);

            // 비회원 글이면 게시판이 켠 비회원 작성자 항목 값을 저장한다 (회원 글에는 저장하지 않는다)
            app(GuestAuthorFields::class)->store($post, $board, GuestAuthorFields::SURFACE_POST, $guestFields);
            // 게시판이 정한 글 추가 항목 값 (회원, 비회원, 관리자 글 모두)
            app(PostFields::class)->store($post, $board, $postFields, $tempKey);

            // 첨부파일 연결 처리
            $this->linkAttachments($slug, $post->id, $attachmentIds, $tempKey, $files, '생성');

            // 링크·첨부 설명 저장 (첨부 연결 뒤 — 설명은 이 글에 묶인 첨부에만 쓴다)
            $this->saveLinksAndDescriptions($post, $links, $attachmentDescriptions);

            // 본문이 참조한 본문 미디어만 글에 잇는다 — 문서당 최대 개수를 넘으면 422 로 저장 전체를 되돌린다
            // 다른 글 소유 본문 미디어는 이 글 소유로 복제하고 본문 주소를 바꾼다
            $post = $this->applyClonedContentMedia($slug, $post,
                $this->contentMediaService->syncWithContent($slug, $post, $tempKey, $this->contentMediaContext($post)));

            // 훅: before_create_commit — 트랜잭션 안·글 ID 확정·첨부 연결 뒤. 확장이 같은 트랜잭션에서 자기 데이터를
            // 저장하는 자리다(sync 리스너만, 예외는 저장 전체를 되돌린다, 파일은 StorageTransaction).
            HookManager::doAction('sirsoft-board.post.before_create_commit', $post, $slug, $data, $options);

            DB::commit();
        } catch (\Throwable $e) {
            // Error 도 잡는다 — Exception 만 잡으면 Error 가 났을 때 롤백 없이 트랜잭션이 열린 채 남았다
            DB::rollBack();

            // 이 요청이 이을 수 있던 임시 첨부만 정리 (롤백)
            if (! empty($rollbackIds)) {
                $this->attachmentService->rollbackUploadedFiles($slug, $rollbackIds);
            }

            throw $e;
        }

        // 훅: after_create (트랜잭션 외부 실행 — 알림/캐시 실패가 게시글 생성에 영향을 주지 않도록)
        try {
            HookManager::doAction('sirsoft-board.post.after_create', $post, $slug, $options);
        } catch (\Exception $e) {
            Log::error('PostService: after_create 훅 실행 실패 (게시글 생성은 성공)', [
                'post_id' => $post->id,
                'slug' => $slug,
                'error' => $e->getMessage(),
            ]);
        }

        // 캐시 무효화
        try {
            $this->invalidatePostCaches($slug);
        } catch (\Exception $e) {
            Log::error('PostService: 캐시 무효화 실패 (게시글 생성은 성공)', [
                'post_id' => $post->id,
                'slug' => $slug,
                'error' => $e->getMessage(),
            ]);
        }

        return $post;
    }

    /**
     * 게시글을 수정합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  array  $data  수정할 데이터
     * @param  array<int>  $attachmentIds  첨부파일 ID 배열 (새로 업로드된 파일)
     * @return Post 수정된 게시글 모델
     *
     * @throws ModelNotFoundException 게시판 또는 게시글을 찾을 수 없는 경우
     */
    public function updatePost(string $slug, int $id, array $data, array $attachmentIds = []): Post
    {
        // 게시판 존재성 검증
        $this->validateBoardExists($slug);

        $post = $this->postRepository->findOrFail($slug, $id);

        // temp_key 및 attachment_ids 추출
        $tempKey = $data['temp_key'] ?? null;
        unset($data['temp_key']);
        unset($data['attachment_ids']);

        // 항목 값(비회원 작성자 항목, 글 추가 항목)은 글의 컬럼이 아니다 — 보내지 않은 항목의 저장값은 그대로 둔다
        $guestFields = $data[GuestAuthorFields::BUNDLE] ?? null;
        $postFields = $data[PostFields::BUNDLE] ?? null;
        unset($data[GuestAuthorFields::BUNDLE], $data[PostFields::BUNDLE]);

        // 실패하면 정리할 것은 이 요청이 이을 수 있던 임시 첨부뿐이다 — 이미 이 글에 연결된 첨부 번호(수정 화면이 함께
        // 보낸다)까지 지우면 수정 실패 한 번에 기존 첨부가 사라진다
        $rollbackIds = $this->attachmentService->filterLinkableAttachmentIds($attachmentIds, $slug, $tempKey);

        DB::beginTransaction();
        try {
            // 훅: before_update
            HookManager::doAction('sirsoft-board.post.before_update', $post, $data, $slug);

            $snapshot = $post->toArray();

            // 훅: filter_update_data
            $data = HookManager::applyFilters('sirsoft-board.post.filter_update_data', $data, $post, $slug);

            // 링크·첨부 설명은 글의 컬럼이 아니다 — 키가 없으면(입력 권한 없음·기능 꺼짐) 저장된 값을 그대로 둔다
            [$links, $attachmentDescriptions] = $this->extractLinksAndDescriptions($data);

            // 본문 미디어 서명 주소를 정식 주소로
            $data = $this->normalizeContentMedia($data, $slug);

            // HTML 본문은 저장 정책으로 거른다(1.3.3, 결함 ⑧·D13) — 모드를 보내지 않은 수정은 저장된 글의 모드를 따른다
            $data = $this->sanitizeHtmlContent($data, $post->content_mode, (string) $post->content);

            // 게시글 수정
            $updatedPost = $this->postRepository->update($slug, $id, $data);

            if ($guestFields !== null || $postFields !== null || $tempKey) {
                $board = $this->boardService->getBoardBySlug($slug, checkScope: false);
                app(GuestAuthorFields::class)->store($updatedPost, $board, GuestAuthorFields::SURFACE_POST, $guestFields);
                app(PostFields::class)->store($updatedPost, $board, $postFields, $tempKey);
            }

            // 첨부파일 연결 처리
            $this->linkAttachments($slug, $updatedPost->id, $attachmentIds, $tempKey, [], '수정');

            // 링크·첨부 설명 저장 (첨부 연결 뒤)
            $this->saveLinksAndDescriptions($updatedPost, $links, $attachmentDescriptions);

            // 본문 미디어 동기화 — 본문에서 빠진 것은 소프트 삭제, 새로 참조한 임시 본문 미디어는 잇는다
            // 다른 글 소유 본문 미디어는 이 글 소유로 복제하고 본문 주소를 바꾼다
            $updatedPost = $this->applyClonedContentMedia($slug, $updatedPost,
                $this->contentMediaService->syncWithContent($slug, $updatedPost, $tempKey, $this->contentMediaContext($updatedPost)));

            // 훅: before_update_commit — 트랜잭션 안·첨부 연결 뒤 (생성의 before_create_commit 과 같은 규약)
            HookManager::doAction('sirsoft-board.post.before_update_commit', $updatedPost, $slug, $data, $snapshot);

            DB::commit();
        } catch (\Throwable $e) {
            // Error 도 잡는다
            DB::rollBack();

            // 이 요청이 이을 수 있던 임시 첨부만 정리 (롤백)
            if (! empty($rollbackIds)) {
                $this->attachmentService->rollbackUploadedFiles($slug, $rollbackIds);
            }

            throw $e;
        }

        // 훅: after_update (트랜잭션 외부 실행 — 알림/캐시 실패가 게시글 수정에 영향을 주지 않도록)
        try {
            HookManager::doAction('sirsoft-board.post.after_update', $updatedPost, $slug, $snapshot);
        } catch (\Exception $e) {
            Log::error('PostService: after_update 훅 실행 실패 (게시글 수정은 성공)', [
                'post_id' => $updatedPost->id,
                'slug' => $slug,
                'error' => $e->getMessage(),
            ]);
        }

        // 캐시 무효화
        try {
            $this->invalidatePostCaches($slug);
        } catch (\Exception $e) {
            Log::error('PostService: 캐시 무효화 실패 (게시글 수정은 성공)', [
                'post_id' => $updatedPost->id,
                'slug' => $slug,
                'error' => $e->getMessage(),
            ]);
        }

        return $updatedPost;
    }

    /**
     * 게시글을 삭제합니다 (상태를 deleted로 변경).
     *
     * 그누보드7 규정: DB CASCADE 금지 → 하위 데이터 명시적 연쇄 삭제
     * ① 게시글 상태 변경(deleted) + 소프트 삭제
     * ② 살아있는 댓글을 cascade 로 소프트 삭제 (trigger_type='cascade')
     * ③ 살아있는 첨부를 cascade 로 소프트 삭제 (trigger_type='cascade')
     * ④ 살아있는 자손 답글 전체를 cascade 로 소프트 삭제 (+ 그 답글들의 댓글/첨부)
     *
     * 게시판 설정 `reply_delete_policy` 가 'block' 이면 살아있는 직계 답글 존재 시
     * before_delete 훅 발화 전에 차단합니다(부수효과 0). 훅 경유 삭제는
     * `options['cascade_replies']=true` 로 정책을 우회해 cascade 를 고정합니다
     * (문의 답변은 시스템 생성이므로 block 정책에 막히면 안 됨).
     *
     * 이미 사용자가 직접 삭제한 답글/댓글/첨부(trigger_type='user' 등)는 영향을 받지
     * 않으며, 게시글 복원 시 cascade 로 지워진 항목만 선택 복원됩니다.
     * 위 단계는 단일 트랜잭션으로 묶여 부분 실패 시 전체 롤백됩니다.
     * after_delete 훅은 부모 게시글에 대해서만 발화합니다 (자손별 발화 시 알림 폭주).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  string|null  $triggerType  트리거 유형 (admin, report 등)
     * @param  array  $options  옵션 배열 (skip_notification: 알림 발송 SKIP, cascade_replies: 답글 삭제 정책 우회)
     * @return Post 삭제 처리된 게시글
     *
     * @throws ModelNotFoundException 게시판 또는 게시글을 찾을 수 없는 경우
     * @throws PostHasRepliesException block 정책 게시판에서 살아있는 답글이 있는 경우
     */
    public function deletePost(string $slug, int $id, ?string $triggerType = null, array $options = []): Post
    {
        // 게시판 존재성 검증 (정책 판정에 게시판 모델이 필요해 직접 조회)
        $board = $this->boardService->getBoardBySlug($slug, checkScope: false);

        if (! $board) {
            throw new ModelNotFoundException(__('sirsoft-board::messages.errors.board_not_found'));
        }

        $post = $this->postRepository->findOrFail($slug, $id);

        // 답글 삭제 정책 판정 — 훅 경유 삭제(cascade_replies 옵션)는 시스템 생성 답글을
        // 함께 정리해야 하므로 게시판 정책과 무관하게 cascade 고정
        $policy = ($options['cascade_replies'] ?? false)
            ? ReplyDeletePolicy::Cascade
            : ($board->reply_delete_policy ?? ReplyDeletePolicy::Cascade);

        // block 정책: 살아있는 직계 답글이 있으면 before_delete 훅 발화 전에 차단
        // (차단 시 부수효과 0 — 훅 리스너의 외부 정리가 먼저 실행되면 되돌릴 수 없다)
        if ($policy === ReplyDeletePolicy::Block && $this->postRepository->hasAliveReplies($slug, $id)) {
            throw new PostHasRepliesException;
        }

        // 훅: before_delete
        HookManager::doAction('sirsoft-board.post.before_delete', $post, $slug);

        return $this->executeDelete($slug, $id, $options, $triggerType);
    }

    /**
     * 개인정보 보유기간 처리로 게시글을 삭제합니다 (시스템 삭제).
     *
     * 관리자·작성자의 삭제와 같은 실행 본체({@see executeDelete()})를 지나므로 답글·댓글·첨부
     * 연쇄 삭제와 after_delete 리스너(건수 동기화·연동 확장 정리·활동 로그)가 똑같이 돈다.
     * 다른 점은 둘이다.
     *
     * - **항목별 before_delete 를 발화하지 않는다.** 그 훅에는 본인인증(IDV) 정책이 걸릴 수
     *   있는데, 무인 배치에는 인증할 사람이 없어 운영자가 정책을 켜는 순간 법정 파기가 전부
     *   428 로 멈춘다. 일괄 처리 경로(bulkAction)가 항목별 훅을 건너뛰는 것과 같은 판단이다.
     * - **답글 삭제 정책과 무관하게 연쇄 삭제**하고 알림을 보내지 않는다 — 보유기간이 지난
     *   글의 삭제를 작성자·관리자에게 알릴 이유가 없다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @return Post 삭제된 게시글
     */
    public function deleteForRetention(string $slug, int $id): Post
    {
        return $this->executeDelete(
            $slug,
            $id,
            ['skip_notification' => true, 'cascade_replies' => true, 'privacy_retention' => true],
            TriggerType::System->value,
        );
    }

    /**
     * 게시글 삭제의 실행 본체입니다 (훅 검사·정책 판정 없음).
     *
     * 단건 경로(deletePost)와 일괄 경로(bulkAction)가 같은 트랜잭션 짜임을 쓰되,
     * **항목별 before_delete 는 여기서 발화하지 않는다** — 일괄 처리에서 항목마다
     * before 훅을 타면 IDV(본인인증) 정책이 루프 중간에 428 을 던져 앞부분만 지워진
     * 상태로 끝난다. 일괄 경로는 루프 앞에서 일괄 훅을 한 번만 발화한다(신고 일괄 처리 선례).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  array  $options  삭제 옵션 (after_delete 훅으로 전달)
     * @param  string|null  $triggerType  트리거 유형
     * @return Post 삭제된 게시글 모델
     */
    private function executeDelete(string $slug, int $id, array $options = [], ?string $triggerType = null): Post
    {
        // 작업 이력 생성
        $actionLog = $this->buildActionLog('delete', null);

        // 게시글 + 하위 데이터(답글/댓글/첨부) 연쇄 소프트 삭제를 단일 트랜잭션으로 처리
        $deletedPost = DB::transaction(function () use ($slug, $id, $actionLog, $triggerType) {
            // ① 상태 변경 (deleted로 변경하고 소프트 삭제)
            $deletedPost = $this->postRepository->updateStatus($slug, $id, 'deleted', $actionLog, $triggerType);
            $deletedPost->delete();

            // ② 댓글 cascade 소프트 삭제 (사용자가 이미 삭제한 항목은 미영향)
            $this->commentRepository->softDeleteByPostId($slug, $id);

            // ③ 첨부 cascade 소프트 삭제 (사용자가 이미 삭제한 항목은 미영향)
            $this->attachmentRepository->softDeleteByPostId($slug, $id);

            // ④ 살아있는 자손 답글 cascade 소프트 삭제 — block 통과 시에도 실행
            //    (끊긴 체인 밑 과거 고아 답글 스윕. 살아있는 직계가 없어도 고아 자손은 존재 가능)
            $descendantIds = $this->postRepository->softDeleteCascadeByParentId($slug, $id);

            // ⑤ 함께 지워진 자손 답글들의 댓글/첨부도 cascade 소프트 삭제
            if ($descendantIds !== []) {
                $this->commentRepository->softDeleteByPostIds($slug, $descendantIds);
                $this->attachmentRepository->softDeleteByPostIds($slug, $descendantIds);
            }

            return $deletedPost;
        });

        // 훅: after_delete ($options 전달 — skip_notification 등 수신 리스너에서 활용)
        // 자손 답글별로는 발화하지 않는다 — 자손별 발화 시 알림이 폭주하며,
        // 이커머스 문의 피벗은 문의 원글에만 걸려 있어 부모 발화만으로 충분하다.
        HookManager::doAction('sirsoft-board.post.after_delete', $deletedPost, $slug, $options);

        // 캐시 무효화
        $this->invalidatePostCaches($slug);

        return $deletedPost;
    }

    /**
     * 게시글을 블라인드 처리합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  string  $reason  블라인드 사유
     * @param  string|null  $triggerType  트리거 유형 (admin, report 등)
     * @return Post 블라인드 처리된 게시글 모델
     *
     * @throws ModelNotFoundException 게시판 또는 게시글을 찾을 수 없는 경우
     * @throws DeletedContentBlindException 삭제된 게시글인 경우 (먼저 복구해야 한다)
     */
    public function blindPost(string $slug, int $id, string $reason, ?string $triggerType = null): Post
    {
        // 게시판 존재성 검증
        $this->validateBoardExists($slug);

        // 관리자 직접 처리(triggerType 없음)는 게시판 관리 권한의 게시판 스코프를 다시 본다 —
        // 라우트가 {slug} 라 미들웨어 스코프 검사가 돌지 않는다. 신고 처리·자동 블라인드는 reports.manage 관할.
        if ($triggerType === null) {
            BoardManageScope::assert($slug);
        }

        $post = $this->postRepository->findOrFail($slug, $id);

        // 삭제된 글은 블라인드하지 않는다 — 상태 변경이 deleted_at 을 지워 삭제가 풀린다.
        // 되돌리는 길은 명시적인 복구 하나다(관리자 단건, 신고 게시 중단·자동 블라인드 공통).
        if ($post->status === PostStatus::Deleted || $post->trashed()) {
            throw DeletedContentBlindException::post();
        }

        // 멱등성: 이미 블라인드 상태이면 중복 처리 방지
        if ($post->status === PostStatus::Blinded) {
            return $post;
        }

        // 훅: before_blind
        HookManager::doAction('sirsoft-board.post.before_blind', $post, $reason, $slug);

        return $this->executeBlind($slug, $id, $reason, $triggerType);
    }

    /**
     * 게시글 블라인드의 실행 본체입니다 (훅 검사·멱등 판정 없음).
     *
     * executeDelete 와 같은 이유로 항목별 before_blind 를 여기서 발화하지 않는다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  string  $reason  블라인드 사유
     * @param  string|null  $triggerType  트리거 유형
     * @return Post 블라인드 처리된 게시글 모델
     */
    private function executeBlind(string $slug, int $id, string $reason, ?string $triggerType = null): Post
    {
        // 작업 이력 생성
        $actionLog = $this->buildActionLog('blind', $reason);

        // 상태 변경
        $blindedPost = $this->postRepository->updateStatus($slug, $id, 'blinded', $actionLog, $triggerType);

        // 훅: after_blind
        HookManager::doAction('sirsoft-board.post.after_blind', $blindedPost, $slug);

        // 캐시 무효화 — 비우지 않으면 블라인드한 글이 홈 최근·인기 게시글과 이웃 글의 이전/다음에 TTL 동안 남는다(공개 #147).
        // 단건·일괄·신고 처리·자동 숨김이 모두 이 지점을 지난다(executeDelete 와 같은 위치·방식)
        $this->invalidatePostCaches($slug);

        return $blindedPost;
    }

    /**
     * 블라인드 또는 삭제된 게시글을 복원합니다.
     *
     * 게시글 삭제 연쇄(cascade)로 함께 지워졌던 댓글/첨부만 선택적으로 복원합니다.
     * 사용자가 직접 삭제한 항목(trigger_type='user' 등)은 복원되지 않습니다.
     * 게시글 복원과 하위 데이터 복원은 단일 트랜잭션으로 묶입니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  string|null  $reason  복원 사유
     * @param  string|null  $triggerType  트리거 유형 (admin, report 등)
     * @return Post 복원된 게시글
     *
     * @throws ModelNotFoundException
     */
    public function restorePost(string $slug, int $id, ?string $reason = null, ?string $triggerType = null): Post
    {
        // 게시판 존재성 검증
        $this->validateBoardExists($slug);

        // 관리자 직접 처리만 게시판 스코프 재적용 (blindPost 와 같은 이유)
        if ($triggerType === null) {
            BoardManageScope::assert($slug);
        }

        $post = $this->postRepository->findOrFail($slug, $id);

        // 멱등성: 이미 게시됨 상태이면 중복 처리 방지
        if ($post->status === PostStatus::Published) {
            return $post;
        }

        // 훅: before_restore
        HookManager::doAction('sirsoft-board.post.before_restore', $post, $reason, $slug);

        return $this->executeRestore($slug, $id, $reason, $triggerType);
    }

    /**
     * 게시글 복원의 실행 본체입니다 (훅 검사·멱등 판정 없음).
     *
     * executeDelete 와 같은 이유로 항목별 before_restore 를 여기서 발화하지 않는다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  string|null  $reason  복원 사유
     * @param  string|null  $triggerType  트리거 유형
     * @return Post 복원된 게시글
     */
    private function executeRestore(string $slug, int $id, ?string $reason = null, ?string $triggerType = null): Post
    {
        // 작업 이력 생성
        $actionLog = $this->buildActionLog('restore', $reason);

        // 게시글 + cascade 로 지워진 하위 데이터 복원을 단일 트랜잭션으로 처리
        $restoredPost = DB::transaction(function () use ($slug, $id, $actionLog, $triggerType) {
            // ① 상태 변경 (published로 복원 — updateStatus 가 게시글 deleted_at 까지 복원)
            $restoredPost = $this->postRepository->updateStatus($slug, $id, 'published', $actionLog, $triggerType);

            // ② cascade 로 지워진 댓글만 선택 복원
            $this->commentRepository->restoreCascadedByPostId($slug, $id);

            // ③ cascade 로 지워진 첨부만 선택 복원
            $this->attachmentRepository->restoreCascadedByPostId($slug, $id);

            // ④ cascade 로 지워진 자손 답글만 top-down 선택 복원 — 정책값과 무관하게 항상 실행
            //    (trigger_type='cascade' 로 마킹된 것만 복원되므로 안전. 사용자 직접 삭제 답글의
            //    서브트리는 복원되지 않는다)
            $restoredIds = $this->postRepository->restoreCascadedByParentId($slug, $id);

            // ⑤ 되살아난 자손 답글들의 댓글/첨부도 cascade 분만 복원
            if ($restoredIds !== []) {
                $this->commentRepository->restoreCascadedByPostIds($slug, $restoredIds);
                $this->attachmentRepository->restoreCascadedByPostIds($slug, $restoredIds);
            }

            return $restoredPost;
        });

        // 훅: after_restore
        HookManager::doAction('sirsoft-board.post.after_restore', $restoredPost, $slug);

        // 캐시 무효화 — 비우지 않으면 복원한 글이 TTL 동안 최근·인기 게시글과 이전/다음에 돌아오지 않는다(공개 #147)
        $this->invalidatePostCaches($slug);

        return $restoredPost;
    }

    /**
     * 선택한 게시글들을 한 번에 삭제·블라인드·복구합니다 (관리자 일괄 처리).
     *
     * **훅을 루프 앞에서 한 번만 발화한다.** 항목별 `before_delete`/`before_blind` 를 타면
     * IDV(본인인증) 정책이 걸린 경우 그 훅에서 428 이 던져지는데, 루프 중간에 터지면
     * 앞 항목만 처리된 채로 요청이 끝난다. 신고 일괄 처리(`ReportService::bulkUpdateStatus`)가
     * 같은 이유로 이미 이 모양을 쓰고 있다.
     *
     * 처리할 수 없는 항목은 **건너뛰고 사유를 응답에 싣는다** — 하나가 막혔다고 전체를
     * 되돌리면 운영자는 무엇이 걸렸는지 모른 채 같은 요청을 반복하게 된다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  string  $action  처리 종류 (delete|blind|restore)
     * @param  array<int, int>  $ids  대상 게시글 ID 목록
     * @param  string|null  $reason  사유 (블라인드·복구 이력에 남는다)
     * @return array{affected_count: int, affected_ids: array<int, int>, skipped: array<int, array{id: int, reason: string, reason_label: string, title: string|null}>} 처리 결과
     *
     * @throws ModelNotFoundException 게시판을 찾을 수 없는 경우
     */
    public function bulkAction(string $slug, string $action, array $ids, ?string $reason = null): array
    {
        $board = $this->boardService->getBoardBySlug($slug, checkScope: false);

        if (! $board) {
            throw new ModelNotFoundException(__('sirsoft-board::messages.errors.board_not_found'));
        }

        // 게시판 스코프 밖이면 아무 항목도 건드리지 않고 전량 거부한다(항목별 건너뜀 사유가 아니다 —
        // 게시판 단위 스코프라 한 항목이 막히면 전부 막힌다).
        BoardManageScope::assert($slug);

        // 일괄 훅 1회 — IDV 정책은 이 훅을 대상으로 선언돼 있어, 인증이 필요하면
        // 아무 항목도 건드리기 전에 428 로 끝난다(부수효과 0).
        HookManager::doAction('sirsoft-board.post.before_bulk_action', $slug, $action, $ids, $reason);

        $affectedIds = [];
        $skipped = [];

        foreach ($ids as $rawId) {
            $id = (int) $rawId;
            $post = null;

            try {
                $post = $this->postRepository->findOrFail($slug, $id);
            } catch (ModelNotFoundException) {
                // 다른 게시판의 글이거나 없는 번호다 — 처리 중 오류가 아니라 대상이 없다는 사유로 알린다.
                $skipped[] = $this->bulkSkippedEntry($id, 'not_found', null);

                continue;
            }

            try {
                $skipReason = $this->resolveBulkSkipReason($post, $slug, $id, $action, $board);

                if ($skipReason !== null) {
                    $skipped[] = $this->bulkSkippedEntry($id, $skipReason, $post);

                    continue;
                }

                match ($action) {
                    'delete' => $this->executeDelete($slug, $id, ['bulk' => true], 'admin'),
                    'blind' => $this->executeBlind($slug, $id, (string) ($reason ?? ''), 'admin'),
                    'restore' => $this->executeRestore($slug, $id, $reason, 'admin'),
                };

                $affectedIds[] = $id;
            } catch (\Exception $e) {
                // 한 건의 실패가 나머지를 막지 않는다 — 사유만 남기고 계속한다.
                $skipped[] = $this->bulkSkippedEntry($id, 'error', $post);
            }
        }

        HookManager::doAction('sirsoft-board.post.after_bulk_action', $slug, $action, $affectedIds, $skipped);

        return [
            'affected_count' => count($affectedIds),
            'affected_ids' => $affectedIds,
            'skipped' => $skipped,
        ];
    }

    /**
     * 일괄 처리에서 건너뛴 한 항목을 응답 모양으로 만듭니다.
     *
     * 사유 코드만 실으면 화면은 「건너뜀 N개」 개수밖에 알릴 수 없다 — 어느 글이 왜 빠졌는지
     * 운영자가 바로 읽을 수 있게 글 제목과 번역된 사유를 함께 싣는다. 확장이 `after_bulk_action`
     * 훅으로 받는 항목도 같은 모양이며, 기존 키(`id`·`reason`)는 그대로다.
     *
     * @param  int  $id  게시글 ID
     * @param  string  $reason  건너뛴 사유 코드
     * @param  Post|null  $post  조회된 게시글 (조회 전에 실패했으면 null)
     * @return array{id: int, reason: string, reason_label: string, title: string|null} 건너뛴 항목
     */
    private function bulkSkippedEntry(int $id, string $reason, ?Post $post): array
    {
        return [
            'id' => $id,
            'reason' => $reason,
            'reason_label' => __("sirsoft-board::messages.posts_bulk.skip_reasons.{$reason}"),
            'title' => $post?->title,
        ];
    }

    /**
     * 일괄 처리에서 이 항목을 건너뛸 사유를 판정합니다 (없으면 null).
     *
     * @param  Post  $post  대상 게시글
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  string  $action  처리 종류
     * @param  mixed  $board  게시판 모델 (답글 삭제 정책 판정용)
     * @return string|null 건너뛸 사유 (처리 가능하면 null)
     */
    private function resolveBulkSkipReason(Post $post, string $slug, int $id, string $action, $board): ?string
    {
        if ($action === 'delete') {
            if ($post->status === PostStatus::Deleted || $post->trashed()) {
                return 'already_deleted';
            }

            // 답글 삭제 정책이 block 이면 살아있는 답글이 있는 글은 건너뛴다 —
            // 단건 삭제와 같은 판정이라 일괄에서만 규칙이 느슨해지지 않는다.
            $policy = $board->reply_delete_policy ?? ReplyDeletePolicy::Cascade;

            if ($policy === ReplyDeletePolicy::Block && $this->postRepository->hasAliveReplies($slug, $id)) {
                return 'has_replies';
            }

            // 댓글 수 삭제 잠금은 **일괄 삭제에 적용하지 않는다**(2026-12-04 결정).
            // 잠금은 「글쓴이가 못 고치게」 하는 장치이고 관리 권한자는 단건에서 면제된다
            // (PostModifyGate::allows() 의 관리 권한 선통과 · Admin\PostController 의 admin.manage 분기).
            // 일괄 3종은 라우트가 admin.manage 를 요구하므로(src/routes/api.php) 여기에 도달하는 호출자는
            // 전부 면제 대상이다 — 단건은 지워지는데 일괄에서만 건너뛰면 같은 운영자에게 규칙이 어긋난다.
            return null;
        }

        if ($action === 'blind') {
            // 삭제된 글을 블라인드하면 삭제가 풀린다 — 단건 블라인드가 거절하는 것과 같은 판정이다.
            if ($post->status === PostStatus::Deleted || $post->trashed()) {
                return 'already_deleted';
            }

            return $post->status === PostStatus::Blinded ? 'already_blinded' : null;
        }

        if ($action === 'restore') {
            return $post->status === PostStatus::Published && ! $post->trashed() ? 'already_published' : null;
        }

        return 'unknown_action';
    }

    /**
     * 조회수를 증가시킵니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  int|null  $boardId  게시판 ID (전달 시 슬러그 재조회 생략)
     * @return int 증가된 조회수
     */
    public function incrementViewCount(string $slug, int $id, ?int $boardId = null): int
    {
        return $this->postRepository->incrementViewCount($slug, $id, $boardId);
    }

    /**
     * 캐시 기반으로 조회수를 한 번만 증가시킵니다.
     *
     * 로그인 사용자는 user_id, 비로그인은 IP 기반으로 식별하며(API 는 세션이 없는 무상태 요청),
     * 환경설정의 view_count_cache_ttl(기본 86400초) 내 동일 게시글 재조회 시 조회수가 증가하지 않습니다.
     * SEO 렌더러가 서버 자신에게 보내는 내부 호출(글 작성·수정 직후 캐시 재생성, 검색 봇 방문)은
     * 열람이 아니므로 세지 않는다 — 세면 글을 쓰자마자 조회수 1 이 되고 서버 IP 키가 먼저 잡힌다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  int|null  $boardId  게시판 ID (전달 시 슬러그 재조회 생략)
     * @return bool 조회수가 증가했으면 true, 이미 조회한 경우 false
     */
    public function incrementViewCountOnce(string $slug, int $id, ?int $boardId = null): bool
    {
        // 검색 봇 방문도 열람이 아니다 — 세면 크롤링 주기마다 조회수가 오른다. 판정은 배너·링크 집계와 같은 BotDetector.
        if (SeoRenderRequest::matches(request()) || app(BotDetector::class)->isBot(request())) {
            return false;
        }

        $identifier = Auth::id() ?? request()->ip();
        $key = "post_view_{$slug}_{$id}_{$identifier}";

        if ($this->cache->has($key)) {
            return false;
        }

        $this->incrementViewCount($slug, $id, $boardId);
        $ttl = (int) g7_module_settings('sirsoft-board', 'spam_security.view_count_cache_ttl', 86400);
        $this->cache->put($key, true, $ttl);

        return true;
    }

    /**
     * 댓글/첨부파일 카운트를 포함하여 게시글을 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  int|null  $boardId  이미 검증된 게시판 ID (중복 조회 방지용)
     * @param  Board|null  $board  이미 조회한 게시판 모델 (넘기면 관계 적재까지 생략)
     * @param  string|null  $context  스코프 검사 컨텍스트 ('user' | 'admin'). null 이면 검사하지 않는다
     * @return Post 게시글 모델 (카운트 포함)
     *
     * @throws ModelNotFoundException 게시판 또는 게시글을 찾을 수 없는 경우
     * @throws AccessDeniedHttpException 스코프 접근이 거부된 경우 ($context 지정 시)
     */
    public function getPostWithCounts(
        string $slug,
        int $id,
        ?int $boardId = null,
        ?Board $board = null,
        ?string $context = null
    ): Post {
        $boardId = $board?->id ?? $boardId;

        // 사용자 맥락(상세·비밀번호 확인 응답)에서만 조회 결과 훅을 발행한다 — 관리자 상세는 그대로 둔다
        $hookContext = $context === 'user'
            ? ReadHookContext::make(['board' => $board, 'post_id' => $id])
            : null;

        if ($hookContext !== null) {
            HookManager::doAction('sirsoft-board.post.before_public_show', $hookContext);
        }

        // boardId가 전달되면 이미 검증된 것이므로 중복 조회 방지
        if (! $boardId) {
            $this->validateBoardExists($slug);
        }

        // 상세의 답글 스레드도 목록 쿼리 확장 조건(구분값 thread)을 받는다 — 목록에서 숨긴 답글이 상세에서 보이지 않게
        $extensions = PostQueryExtensions::collect(['thread'], [
            'audience' => $context === 'admin' ? 'admin' : 'user',
            'board' => $board ?? fn () => $this->boardService->getBoardBySlug($slug, checkScope: false),
        ]);

        $post = $this->postRepository->findWithCounts($slug, $id, $boardId, $board, $extensions);

        if (! $post) {
            throw new ModelNotFoundException(__('sirsoft-board::messages.errors.post_not_found'));
        }

        // 컨텍스트가 주어지면 스코프 접근 검사를 이 인스턴스로 수행한다.
        // 종전에는 권한 판정 전용으로 같은 행을 한 번 더 읽었다.
        if ($context !== null) {
            $scopePermission = $context === 'admin'
                ? "sirsoft-board.{$slug}.admin.posts.read"
                : "sirsoft-board.{$slug}.posts.read";

            if (! PermissionHelper::checkScopeAccess($post, $scopePermission)) {
                throw new AccessDeniedHttpException(__('auth.scope_denied'));
            }
        }

        if ($hookContext !== null) {
            $post = HookManager::applyFilters('sirsoft-board.post.filter_public_show_result', $post, $hookContext);

            HookManager::doAction('sirsoft-board.post.after_public_show', $post, $hookContext);
        }

        return $post;
    }

    /**
     * 게시글의 공지 여부를 경량 조회합니다.
     *
     * 권한/스코프 체크를 수행하지 않으므로 이전/다음 네비게이션처럼
     * 목록과 동일한 범위의 메타 판별용으로만 사용해야 합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  int  $boardId  게시판 ID
     * @return bool|null 공지 여부 또는 미존재 시 null
     */
    public function isPostNotice(string $slug, int $id, int $boardId): ?bool
    {
        return $this->postRepository->isNotice($id, $boardId);
    }

    /**
     * navigation 판별에 필요한 게시글 메타(카테고리·부모 ID)를 경량 조회합니다.
     *
     * 이전/다음 글의 카테고리 필터(47-1)와 답글 제외(47-4) 판단에 사용합니다.
     * 권한/스코프 체크를 수행하지 않으므로 navigation 메타 판별용으로만 사용해야 합니다.
     *
     * @param  int  $id  게시글 ID
     * @param  int  $boardId  게시판 ID
     * @return array{category: string|null, parent_id: int|null}|null 메타 또는 미존재 시 null
     */
    public function getPostNavigationMeta(int $id, int $boardId): ?array
    {
        return $this->postRepository->getNavigationMeta($id, $boardId);
    }

    /**
     * 이전/다음 게시글을 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  현재 게시글 ID
     * @param  array  $filters  정렬 파라미터 (order_by, order_direction)
     * @param  bool  $withTrashed  삭제된 게시글 포함 여부
     * @param  Board|null  $board  게시판 모델 (전달 시 재조회 방지)
     * @param  string  $context  호출 컨텍스트 ('user' 일 때만 조회 결과 훅 발행)
     * @return array{prev: Post|null, next: Post|null} 이전/다음 게시글
     *
     * @throws ModelNotFoundException 게시판을 찾을 수 없는 경우
     */
    public function getAdjacentPosts(string $slug, int $id, array $filters = [], bool $withTrashed = false, ?Board $board = null, string $context = 'admin'): array
    {
        $hookContext = $context === 'user'
            ? ReadHookContext::make(['board' => $board, 'post_id' => $id, 'filters' => $filters])
            : null;

        if ($hookContext !== null) {
            HookManager::doAction('sirsoft-board.post.before_adjacent', $hookContext);
        }

        // 게시판 존재성 검증 및 조회. 이전/다음 후보에는 목록과 같은 읽기 스코프(본인만·소유역할)를 건다 —
        // 걸지 않으면 목록에서 걸러진 남의 글 제목·ID 가 이전/다음 글로 나간다.
        if (! $board) {
            $board = $this->boardService->getBoardBySlug($slug, checkScope: false);
        }

        if (! $board) {
            throw new ModelNotFoundException(__('sirsoft-board::messages.errors.board_not_found'));
        }

        // 게시판 정렬 설정이 filters에 없으면 게시판 기본값 사용. 게시판 설정 값 `field`(글 추가 항목 정렬)는 어느 항목인지까지
        // 풀어야 하므로 호출부가 설정 값을 그대로 넘긴 경우에도 게시판 기본값으로 다시 구한다
        $fields = app(PostFields::class);
        $orderByValue = ($filters['order_by'] ?? null) instanceof \BackedEnum ? $filters['order_by']->value : ($filters['order_by'] ?? null);
        $boardOrder = $fields->boardOrder($board);
        if (empty($orderByValue) || $orderByValue === BoardOrderBy::Field->value) {
            $filters['order_by'] = $boardOrder['order_by'] ?? 'id';
            if ($orderByValue === BoardOrderBy::Field->value) {
                $filters['order_direction'] = $boardOrder['order_direction'] ?? 'desc';
            }
        }
        if (empty($filters['order_direction'])) {
            $filters['order_direction'] = $boardOrder['order_direction'] ?? 'desc';
        }
        $filters['order_field'] = $fields->sortDefinition($board, $filters['order_by']);
        // 볼 수 없는 글은 값 없는 글로 놓는다 — 목록과 같은 범위여야 순서가 맞는다
        $filters = $this->withBodySearchScope($filters, $slug, $context);

        // 스코프 기준 권한 — 호출부가 정하지 않으면 사용자 목록과 같은 posts.list(1.3.3 — 이전/다음 글은 목록 판정)
        $filters['scope_permission'] ??= "sirsoft-board.{$slug}.posts.list";

        $ttl = (int) g7_core_settings('cache.default_ttl', 86400);
        $category = $filters['category'] ?? null;
        $orderBy = $filters['order_by'] ?? 'id';
        $orderDirection = $filters['order_direction'] ?? 'desc';
        // 스코프가 걸린 열람자는 결과가 사람마다 다르므로 키를 나눈다 — 전체 열람자는 지금처럼 공용 키
        $scope = PermissionHelper::getEffectiveScope($filters['scope_permission']);
        $cacheKey = "adjacent_{$slug}_{$id}"
            .($category ? "_{$category}" : '')
            ."_{$orderBy}_{$orderDirection}"
            .($withTrashed ? '_trashed' : '')
            .($scope !== null ? "_{$filters['scope_permission']}_{$scope}_".Auth::id() : '')
            .PostQueryExtensions::cacheSuffix('adjacent', ['board_id' => $board->id, 'audience' => $context]);

        $extensions = PostQueryExtensions::collect(['adjacent'], ['audience' => $context, 'board' => $board]);

        // 작성자순은 화면에 보이는 이름 순서다 — 관리자 화면과 사용자 화면의 표시 이름 영역이 다르다
        $filters['author_area'] = $context === 'admin' ? BoardDisplayNames::AREA_ADMIN : BoardDisplayNames::AREA_POSTS;
        $compute = fn () => $this->postRepository->getAdjacentPosts($slug, $id, $filters, $withTrashed, $board->id, $extensions);

        // 작성자순의 이전/다음 글은 캐시하지 않는다. 회원이 이름을 바꾸거나 표시 이름 설정이 바뀌면 순서가 달라지는데,
        // 이 캐시는 글이 바뀔 때만 비워지기 때문이다. 글 추가 항목순도 항목 설정(선택지 삭제 등)만으로 순서가 달라져 같다.
        $adjacent = ($orderBy instanceof \BackedEnum ? $orderBy->value : $orderBy) === 'author' || $filters['order_field'] !== null
            ? $compute()
            : $this->cache->remember($cacheKey, $compute, $ttl, tags: ['board-posts']);

        if ($hookContext !== null) {
            // 캐시를 읽은 뒤에 발행한다 — 리스너가 고친 값은 공용 캐시에 남지 않는다
            $adjacent = HookManager::applyFilters('sirsoft-board.post.filter_adjacent_result', $adjacent, $hookContext);

            HookManager::doAction('sirsoft-board.post.after_adjacent', $adjacent, $hookContext);
        }

        return $adjacent;
    }

    /**
     * 게시글 상세 정보를 로드합니다 (관리자용).
     *
     * 조회수 증가, 댓글 로드, 이전/다음 게시글 조회 등 상세 조회에 필요한
     * 비즈니스 로직을 처리합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  bool  $canViewDeleted  삭제된 게시글 조회 가능 여부
     * @param  string  $context  호출 컨텍스트 (admin/user — 권한 스코프 판정용)
     * @return Post 상세 정보가 포함된 게시글 모델
     *
     * @throws ModelNotFoundException 게시판 또는 게시글을 찾을 수 없는 경우
     */
    public function loadPostDetail(string $slug, int $id, bool $canViewDeleted = false, string $context = 'admin'): Post
    {
        // 게시판 정보 조회 (상세 조회는 게시글 레벨에서 스코프 체크)
        $board = $this->boardService->getBoardBySlug($slug, checkScope: false);

        if (! $board) {
            throw new ModelNotFoundException(__('sirsoft-board::messages.errors.board_not_found'));
        }

        // 댓글/첨부파일 카운트 포함하여 게시글 조회 + 컨텍스트 기반 스코프 접근 검사.
        // 이미 조회한 Board 를 넘겨 게시판 재조회와 board 관계 적재를 함께 생략한다.
        $post = $this->getPostWithCounts($slug, $id, board: $board, context: $context);

        // 조회수 증가 (캐시 기반 중복 방지) — 범위 검사를 지난 뒤에 센다. 종전에는 범위 밖(본인만 범위의 관리자가 남의 글)
        // 403 이 나는 조회도 먼저 셌다. 증가분은 이미 조회한 인스턴스에 반영한다
        if ($this->incrementViewCountOnce($slug, $id, $board->id)) {
            $post->view_count = (int) $post->view_count + 1;
        }

        // 댓글 로드 (게시판 comment_order 설정 적용, Board 객체 전달로 중복 조회 방지)
        // 상세와 같은 문맥의 댓글 읽기 범위를 건다 — 문맥을 넘기지 않으면 늘 admin 범위로 조회된다
        $comments = $this->commentService->getCommentsByPostId($slug, $id, context: $context, boardId: $board->id, board: $board);

        // 댓글의 post에 board 관계 수동 설정 (CommentResource의 권한 체크에 필요)
        foreach ($comments as $comment) {
            $comment->setRelation('post', $post);
        }

        // 정렬된 댓글을 post에 설정
        $post->setRelation('comments', $comments);

        // 이전/다음 게시글 조회 (게시판 정렬 설정 반영). 이전/다음 글 제목은 목록 판정이다 — 사용자 화면에서 목록 보기 권한이
        // 없으면 빈 쌍(S7)
        if ($context !== 'admin' && ! BoardReadGate::canList($board)) {
            $post->navigation = ['prev' => null, 'next' => null];

            return $post;
        }

        $post->navigation = $this->getAdjacentPosts($slug, $id, filters: [
            'order_by' => $board->order_by instanceof \BackedEnum ? $board->order_by->value : $board->order_by,
            'order_direction' => $board->order_direction instanceof \BackedEnum ? $board->order_direction->value : $board->order_direction,
            // 상세와 같은 컨텍스트의 읽기 스코프로 이전/다음 후보를 거른다
            'scope_permission' => $context === 'admin'
                ? "sirsoft-board.{$slug}.admin.posts.read"
                : "sirsoft-board.{$slug}.posts.list",
        ], withTrashed: $canViewDeleted, board: $board);

        return $post;
    }

    /**
     * 게시판 존재성을 검증합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return void 반환값 없음
     *
     * @throws ModelNotFoundException 게시판을 찾을 수 없는 경우
     */
    private function validateBoardExists(string $slug): void
    {
        $board = $this->boardService->getBoardBySlug($slug, checkScope: false);

        if (! $board) {
            throw new ModelNotFoundException(__('sirsoft-board::messages.errors.board_not_found'));
        }
    }

    // =========================================================================
    // 첨부파일 처리 메서드
    // =========================================================================

    /**
     * 저장할 HTML 본문을 코어 저장 정책으로 거릅니다 (1.3.3, 결함 ⑧·D13).
     *
     * 실효 모드(요청 `content_mode` ?? 저장된 글의 모드)가 html 이고 본문이 실려 있을 때만 거른다. 표시할 때의 정화는 그대로
     * 돌아 이중 방어가 된다. 정책은 게시판 양식과 같은 곳({@see PostBodyHtml::sanitize})이다.
     *
     * @param  array<string, mixed>  $data  저장 데이터
     * @param  mixed  $storedMode  수정 대상 글의 저장된 모드 (새 글이면 null)
     * @param  string|null  $storedContent  수정 대상 글의 저장된 본문 (새 글이면 null)
     * @return array<string, mixed> 거른 저장 데이터
     */
    private function sanitizeHtmlContent(array $data, mixed $storedMode = null, ?string $storedContent = null): array
    {
        $storedMode = $storedMode instanceof \BackedEnum ? $storedMode->value : $storedMode;
        $mode = $data['content_mode'] ?? $storedMode;
        $mode = $mode instanceof \BackedEnum ? $mode->value : $mode;

        // 본문 없이 모드만 html 로 바꾸는 수정 — 글자 글로 저장돼 거르지 않은 본문이 HTML 글이 되므로 저장된 본문을 거른다
        if ($mode === 'html' && $storedMode !== 'html' && $storedContent !== null && ! isset($data['content'])) {
            $data['content'] = $storedContent;
        }

        if ($mode === 'html' && isset($data['content']) && is_string($data['content'])) {
            $data['content'] = PostBodyHtml::sanitize($data['content']);
        }

        return $data;
    }

    /**
     * 저장할 본문의 본문 미디어 서명 주소를 정식 주소로 되돌립니다.
     *
     * @param  array<string, mixed>  $data  저장 데이터
     * @param  string  $slug  게시판 슬러그
     * @return array<string, mixed> 정규화한 저장 데이터
     */
    private function normalizeContentMedia(array $data, string $slug): array
    {
        if (isset($data['content']) && is_string($data['content'])) {
            $data['content'] = $this->contentMediaService->normalizeContent($data['content'], $slug);
        }

        return $data;
    }

    /**
     * 본문 미디어 동기화가 복제한 해시로 바뀐 본문을 글에 다시 저장합니다 — 저장 트랜잭션 안.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  Post  $post  저장된 글
     * @param  array{cloned?: int, content?: string|null}  $result  `PostContentMediaService::syncWithContent` 결과
     * @return Post 본문을 다시 저장한 글 (복제가 없으면 그대로)
     */
    private function applyClonedContentMedia(string $slug, Post $post, array $result): Post
    {
        if (($result['cloned'] ?? 0) < 1 || ! array_key_exists('content', $result) || $result['content'] === $post->content) {
            return $post;
        }

        return $this->postRepository->update($slug, $post->id, ['content' => $result['content']]);
    }

    /**
     * 본문 미디어 삭제 주체 — 작성자 본인이 고치면 user, 남의 글을 고치면(관리 권한자) admin.
     *
     * @param  Post  $post  게시글
     * @return string user|admin
     */
    private function contentMediaContext(Post $post): string
    {
        $userId = Auth::id();

        return ($userId !== null && $post->user_id !== null && (int) $post->user_id !== (int) $userId) ? 'admin' : 'user';
    }

    /**
     * 저장 본문에서 받을 수 없는 링크·첨부 설명 키를 지웁니다 (사용자·관리자 글 저장·수정 공통).
     *
     * - 링크(`links`): 게시판 링크 사용이 꺼졌거나 링크 입력 권한이 없으면 키째 지운다. 키가 없으면 저장 단계가 저장된
     *   링크를 건드리지 않는다 — 권한 없는 작성자가 글을 고쳐도 운영자가 넣은 링크가 사라지지 않는다(422 로 막지 않음, S3).
     * - 첨부 설명(`attachment_descriptions`): 게시판 파일 설명 사용이 꺼졌거나 첨부 업로드 권한이 없으면 지운다.
     * 권한 판정은 요청 문맥을 아는 컨트롤러가 하고(사용자: canWriteLink·attachments.upload, 관리자: 늘 허용) 결과만 넘긴다.
     *
     * @param  array<string, mixed>  $data  검증된 저장 본문
     * @param  Board|null  $board  게시판 (못 찾으면 null — 두 키를 모두 지운다)
     * @param  bool  $canWriteLink  링크 입력 권한 판정 결과
     * @param  bool  $canWriteDescription  첨부 설명 입력 권한 판정 결과
     * @return array<string, mixed> 정리한 저장 본문
     */
    public function stripUnavailableLinkInput(array $data, ?Board $board, bool $canWriteLink, bool $canWriteDescription): array
    {
        if (array_key_exists('links', $data) && (! $board?->use_link || ! $canWriteLink)) {
            unset($data['links']);
        }

        if (array_key_exists('attachment_descriptions', $data) && (! $board?->use_file_description || ! $canWriteDescription)) {
            unset($data['attachment_descriptions']);
        }

        return $data;
    }

    /**
     * 저장 본문에서 링크(`links`)와 첨부 설명(`attachment_descriptions`)을 떼어 냅니다.
     *
     * 키가 없으면 null 을 돌려준다 — 저장 단계가 그 값을 건드리지 않는다(입력 권한 없음·기능 꺼짐이면 컨트롤러가 키를 지운다).
     *
     * @param  array<string, mixed>  $data  저장 본문 (참조로 받아 두 키를 지운다)
     * @return array{0: array<int, array<string, mixed>>|null, 1: array<int|string, string|null>|null} [링크 목록, 첨부 설명]
     */
    private function extractLinksAndDescriptions(array &$data): array
    {
        $links = array_key_exists('links', $data) ? (is_array($data['links']) ? array_values($data['links']) : []) : null;
        $descriptions = array_key_exists('attachment_descriptions', $data) && is_array($data['attachment_descriptions'])
            ? $data['attachment_descriptions']
            : null;

        unset($data['links'], $data['attachment_descriptions']);

        return [$links, $descriptions];
    }

    /**
     * 글의 링크와 첨부 설명을 저장합니다 (글 저장 트랜잭션 안에서 호출).
     *
     * @param  Post  $post  저장된 게시글
     * @param  array<int, array<string, mixed>>|null  $links  링크 목록 (null 이면 기존 링크 보존)
     * @param  array<int|string, string|null>|null  $descriptions  첨부 ID → 설명 (null 이면 기존 설명 보존)
     * @return void 반환값 없음
     */
    private function saveLinksAndDescriptions(Post $post, ?array $links, ?array $descriptions): void
    {
        if ($links !== null) {
            $this->postLinkRepository->syncForPost($post, $links);
        }

        if ($descriptions !== null && $descriptions !== []) {
            // 이 글에 묶인 일반 첨부만 바꾼다 — 다른 글·남의 임시 첨부 ID 는 저장소가 건너뛴다
            $this->attachmentRepository->updateDescriptionsForPost($post->id, $descriptions);
        }

        if ($links !== null) {
            $post->unsetRelation('links');
        }
        if ($descriptions !== null) {
            $post->unsetRelation('attachments');
        }
    }

    /**
     * 게시글에 첨부파일을 연결합니다.
     *
     * 세 가지 방식으로 첨부파일을 연결합니다:
     * 1. 첨부파일 ID 배열로 직접 연결 (신규 방식)
     * 2. temp_key로 임시 첨부파일 연결 (취소 안전 방식)
     * 3. 파일 직접 업로드 (기존 방식 호환)
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @param  array<int>  $attachmentIds  첨부파일 ID 배열
     * @param  string|null  $tempKey  임시 업로드 키
     * @param  array<UploadedFile>  $files  업로드할 파일 배열
     * @param  string  $context  로그 컨텍스트 (생성/수정)
     * @return void 반환값 없음
     */
    private function linkAttachments(
        string $slug,
        int $postId,
        array $attachmentIds = [],
        ?string $tempKey = null,
        array $files = [],
        string $context = ''
    ): void {
        // 방안 A: 업로드 완료된 첨부파일 ID로 연결 (신규 방식)
        // 남이 올린 임시 첨부·다른 게시판 임시 첨부는 번호로도 잇지 않는다 (임시 키 경로와 같은 소유 기준).
        // 비회원은 번호와 함께 그 첨부를 올릴 때 쓴 임시 키를 가져야 잇는다
        $attachmentIds = $this->attachmentService->filterLinkableAttachmentIds($attachmentIds, $slug, $tempKey);

        if (! empty($attachmentIds)) {
            // 개수 상한 최종 방어선 (기존 연결분과 합산) — Request 는 files[] 만 세므로 여기서 다시 판정한다
            $this->attachmentService->assertAttachmentCountWithin($slug, $postId, count($attachmentIds));

            $linkedCount = $this->attachmentRepository->linkAttachmentsByIds($slug, $attachmentIds, $postId);
            if ($linkedCount > 0) {
                Log::info("{$context} 시 첨부파일 ID로 연결 완료", [
                    'board_slug' => $slug,
                    'post_id' => $postId,
                    'linked_count' => $linkedCount,
                ]);
            }
        }

        // 방안 B: 임시 첨부파일 연결 + 파일 이동 (temp_key 방식)
        if ($tempKey) {
            $linkedCount = $this->attachmentService->linkTempAttachmentsWithMove($slug, $tempKey, $postId);
        }

        // 방안 C: 파일이 함께 전송된 경우 첨부파일 업로드 처리 (기존 방식 호환)
        if (! empty($files)) {
            $uploadedCount = 0;
            foreach ($files as $file) {
                if ($file instanceof UploadedFile && $file->isValid()) {
                    $this->attachmentService->upload(
                        slug: $slug,
                        file: $file,
                        postId: $postId,
                        collection: 'attachments'
                    );
                    $uploadedCount++;
                }
            }

            if ($uploadedCount > 0) {
                Log::info("{$context} 시 첨부파일 업로드 완료", [
                    'board_slug' => $slug,
                    'post_id' => $postId,
                    'uploaded_count' => $uploadedCount,
                ]);
            }
        }
    }

    // =========================================================================
    // 목록 조회 헬퍼 메서드
    // =========================================================================

    /**
     * 게시글 목록 조회 파라미터를 빌드합니다.
     *
     * User/Admin 공통으로 사용하며, 컨텍스트에 따라 필터와 perPage를 구성합니다.
     *
     * @param  array  $requestParams  요청 파라미터 배열
     * @param  array  $options  옵션 배열
     *                          - context: 'user' | 'admin' (기본: 'user')
     *                          - board: 게시판 객체 (user 필수)
     *                          - userAgent: User-Agent 문자열 (user에서 모바일 감지용)
     *                          - defaultPerPage: 기본 페이지당 항목 수 (기본: 20)
     *                          - minPerPage: 최소 페이지당 항목 수 (기본: 1)
     *                          - maxPerPage: 최대 페이지당 항목 수 (기본: 100)
     * @return array{filters: array, perPage: int} 필터와 perPage
     */
    public function buildListParams(array $requestParams, array $options = []): array
    {
        $context = $options['context'] ?? 'user';
        $board = $options['board'] ?? null;
        $userAgent = $options['userAgent'] ?? null;
        $defaultPerPage = $options['defaultPerPage'] ?? ($context === 'admin' ? 15 : 20);
        $minPerPage = $options['minPerPage'] ?? ($context === 'admin' ? 10 : 1);
        $maxPerPage = $options['maxPerPage'] ?? 100;

        // 정렬 파라미터 추출 (게시판 설정을 폴백으로 사용)
        $sortParams = $this->extractSortParams($requestParams, $board);

        // 검색 파라미터 추출 (Admin은 filters 배열 형식)
        if ($context === 'admin') {
            $filtersParam = $requestParams['filters'] ?? [];
            $searchValue = $filtersParam[0]['value'] ?? null;
            $searchField = $filtersParam[0]['field'] ?? 'all';
        } else {
            $searchValue = $requestParams['search'] ?? null;
            // 사용자 목록도 검색 대상을 고를 수 있다 (제목+내용 / 제목 / 내용 / 작성자).
            // 값 검증은 PostIndexRequest 가 닫힌 집합으로 막으므로 여기서는 폴백만 둔다.
            $searchField = $requestParams['search_field'] ?? 'all';
        }

        // 검색 대상이 글 추가 항목(`field:{항목 키}`)이면 그 항목을 찾아 둔다. 이 게시판의 검색 대상 항목이 아니면 기본 검색으로
        // 바꾼다 — 사용자 목록은 요청 검증이 이미 바꿨고, 관리자 목록은 모르는 값을 오류로 되돌리지 않는 종전 규칙을 따른다
        $fields = app(PostFields::class);
        $searchDefinition = $board === null ? null : $fields->searchDefinition($board, $searchField);
        if ($searchDefinition === null && PostFields::queryKey($searchField) !== null) {
            $searchField = $context === 'admin' ? 'all' : 'title_content';
        }

        // 공통 필터 구성
        $filters = [
            'search' => $searchValue === '' ? null : $searchValue,
            'search_field' => $searchField,
            'search_post_field' => $searchDefinition,
            'category' => $requestParams['category'] ?? null,
            'board_categories' => $board ? ($board->categories ?? []) : [],
            'order_by' => $sortParams['order_by'],
            'order_direction' => $sortParams['order_direction'],
            'order_field' => $board === null ? null : $fields->sortDefinition($board, $sortParams['order_by']),
        ];

        // 컨텍스트별 추가 필터
        if ($context === 'admin') {
            $filters['status'] = $requestParams['status'] ?? null;
            $filters['is_notice'] = $requestParams['is_notice'] ?? null;
            // 회원 필터는 번호(user_id)로도, UUID(user_uuid)로도 받는다. 화면이 거는 「이 회원으로 검색」은
            // 목록 응답에 실린 UUID 를 쓴다 — 이름은 겹칠 수 있고 번호는 응답에 싣지 않기 때문이다
            // (반응·스크랩 목록과 같은 규칙).
            $filters['user_id'] = $this->resolveUserFilterId($requestParams);
            $filters['created_at_from'] = $requestParams['created_at_from'] ?? null;
            $filters['created_at_to'] = $requestParams['created_at_to'] ?? null;
            // 작성자 검색이 회원 이메일까지 찾는 것은 이메일을 보여 주는 관리자 목록에서만
            $filters['search_author_email'] = true;
            // 관리자 목록 검색은 답글(제목·내용·작성자)도 찾는다 — 걸린 답글이 달린 원글을 결과로 센다(7.1.0 실측)
            $filters['search_replies'] = true;
        }
        // 사용자 컨텍스트에는 추가 필터가 없다. 예전에는 여기서 `exclude_blinded` 를 세웠지만
        // 저장소가 그 키를 읽지 않아 한 번도 적용되지 않았고, 뒤늦게 배선하면 블라인드 글이
        // 사용자 목록에서 통째로 사라진다 — 이 모듈은 블라인드 글을 **행은 남기고 본문만
        // 가리는** 방식으로 다루며(PostResource::getMaskedContentPreviewForList) 레이아웃도
        // 블라인드 배지를 그린다. 죽은 키를 살리는 대신 제거해 표시만 오해를 주던 상태를 없앤다.

        // 페이지당 항목 수 계산
        $requestedPerPage = isset($requestParams['per_page']) ? (int) $requestParams['per_page'] : null;

        if ($board) {
            // 게시판 설정 적용 (사용자: 모바일 감지 포함, 관리자: PC 설정만)
            $isMobile = ($context === 'user') ? $this->isMobileRequest($userAgent) : false;
            $perPage = $this->calculatePerPage(
                $requestedPerPage,
                $board->per_page ?? $defaultPerPage,
                ($context === 'user') ? $board->per_page_mobile : null,
                $isMobile,
                $minPerPage,
                $maxPerPage
            );
        } else {
            $perPage = $this->calculatePerPage(
                $requestedPerPage,
                $defaultPerPage,
                null,
                false,
                $minPerPage,
                $maxPerPage
            );
        }

        return [
            'filters' => $filters,
            'perPage' => $perPage,
        ];
    }

    /**
     * 관리자 목록 요청의 회원 필터를 회원 ID 로 해석합니다.
     *
     * 번호(user_id)가 오면 그대로 쓰고, 없으면 UUID(user_uuid)를 번호로 바꾼다.
     * 둘 다 없으면 필터를 걸지 않는다(null).
     *
     * @param  array<string, mixed>  $requestParams  요청 파라미터 배열
     * @return int|null 회원 ID (필터 없으면 null)
     */
    private function resolveUserFilterId(array $requestParams): ?int
    {
        $userId = $requestParams['user_id'] ?? null;

        if (! empty($userId)) {
            return (int) $userId;
        }

        $uuid = $requestParams['user_uuid'] ?? null;

        if (empty($uuid)) {
            return null;
        }

        return $this->resolveMemberFilterId((string) $uuid);
    }

    /**
     * 요청에서 정렬 파라미터를 추출합니다.
     *
     * 우선순위: 쿼리 파라미터 (sort_by/sort_order) > 게시판 설정 (order_by/order_direction) > 기본값
     *
     * @param  array  $requestParams  요청 파라미터 배열
     * @param  Board|null  $board  게시판 객체 (설정 폴백용)
     * @return array{order_by: string, order_direction: string} 정렬 파라미터
     */
    public function extractSortParams(array $requestParams, ?Board $board = null): array
    {
        // 게시판 설정값 추출 (글 추가 항목 정렬이면 `field:{항목 키}` 로 푼다 — 그 항목을 쓸 수 없으면 작성일 최신순)
        $boardOrder = $board === null ? null : app(PostFields::class)->boardOrder($board);
        $boardOrderBy = $boardOrder['order_by'] ?? null;
        $boardOrderDirection = $boardOrder['order_direction'] ?? null;

        return [
            'order_by' => $requestParams['sort_by']
                ?? $requestParams['order_by']
                ?? $boardOrderBy
                ?? 'created_at',
            'order_direction' => $requestParams['sort_order']
                ?? $requestParams['order_direction']
                ?? $boardOrderDirection
                ?? 'desc',
        ];
    }

    /**
     * User-Agent를 기반으로 모바일 여부를 감지합니다.
     *
     * @param  string|null  $userAgent  User-Agent 문자열
     * @return bool 모바일 여부
     */
    public function isMobileRequest(?string $userAgent): bool
    {
        if (empty($userAgent)) {
            return false;
        }

        return (bool) preg_match('/Mobile|Android|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i', $userAgent);
    }

    /**
     * 게시판 설정과 요청에 따른 페이지당 항목 수를 계산합니다.
     *
     * @param  int|null  $requestedPerPage  요청된 페이지당 항목 수
     * @param  int  $boardPerPage  게시판 기본 설정
     * @param  int|null  $boardPerPageMobile  게시판 모바일 설정
     * @param  bool  $isMobile  모바일 여부
     * @param  int  $min  최소값 (기본: 1)
     * @param  int  $max  최대값 (기본: 100)
     * @return int 계산된 페이지당 항목 수
     */
    public function calculatePerPage(
        ?int $requestedPerPage,
        int $boardPerPage,
        ?int $boardPerPageMobile = null,
        bool $isMobile = false,
        int $min = 1,
        int $max = 100
    ): int {
        $defaultPerPage = $isMobile
            ? ($boardPerPageMobile ?? $boardPerPage)
            : $boardPerPage;

        $perPage = $requestedPerPage ?? $defaultPerPage;

        return min(max($perPage, $min), $max);
    }

    // =========================================================================
    // 비밀번호 검증 메서드
    // =========================================================================

    /**
     * 비회원 게시글 비밀번호를 검증합니다.
     *
     * 비회원 비밀글 열람 시 사용됩니다.
     * 회원 비밀글은 로그인 후 본인/권한자만 열람 가능하므로 비밀번호 검증 대상이 아닙니다.
     *
     * @param  Post  $post  게시글 모델
     * @param  string  $password  입력된 비밀번호
     * @return array{success: bool, error_key: string|null, error_code: int|null} 검증 결과
     */
    public function verifyPassword(Post $post, string $password): array
    {
        // 회원 게시글은 비밀번호 검증 대상이 아님
        if ($post->user_id) {
            return [
                'success' => false,
                'error_key' => 'sirsoft-board::messages.posts.password_verify_not_allowed',
                'error_code' => 400,
            ];
        }

        // 비회원 게시글: 게시글의 password 필드로 검증
        if (! $post->password) {
            return [
                'success' => false,
                'error_key' => 'sirsoft-board::messages.posts.no_password_set',
                'error_code' => 400,
            ];
        }

        if (! Hash::check($password, $post->password)) {
            return [
                'success' => false,
                'error_key' => 'sirsoft-board::messages.posts.password_incorrect',
                'error_code' => 403,
            ];
        }

        return [
            'success' => true,
            'error_key' => null,
            'error_code' => null,
        ];
    }

    /**
     * 스레드 비밀번호(답변의 비회원 조상 글 비밀번호)를 검증합니다.
     *
     * 비회원이 쓴 글(비밀글이든 공개 질문이든)에 달린 비밀 답변을, 그 비회원이 자기 글 비밀번호로
     * 여는 경로입니다. 후보는 가까운 조상부터 「비회원·비밀번호 있음·살아 있음」인 글
     * (최대 10개)이고, 처음 일치한 조상이 앵커가 됩니다. 해시는 한 번의 조회로 읽습니다.
     * 게시판 설정이 답변마다 따로(per_post)이면 후보가 없어 적용 대상이 아닙니다.
     *
     * @param  Post  $post  열려는 답변 게시글
     * @param  string  $password  입력된 비밀번호
     * @param  Request|null  $request  HTTP 요청 (미지정 시 현재 요청)
     * @return array{success: bool, error_key: string|null, error_code: int|null, anchor_id: int|null} 검증 결과
     */
    public function verifyThreadPassword(Post $post, string $password, ?Request $request = null): array
    {
        $notApplicable = [
            'success' => false,
            'error_key' => 'sirsoft-board::messages.posts.thread_password_not_applicable',
            'error_code' => 400,
            'anchor_id' => null,
        ];

        if (! $post->parent_id) {
            return $notApplicable;
        }

        $candidates = app(SecretThreadAccess::class)->guestPasswordAncestorIds($post, $request ?? request());
        if ($candidates === []) {
            return $notApplicable;
        }

        $hashes = $this->postRepository->findPasswordHashesByIds((int) $post->board_id, $candidates);
        foreach ($candidates as $candidateId) {
            if (isset($hashes[$candidateId]) && Hash::check($password, $hashes[$candidateId])) {
                return [
                    'success' => true,
                    'error_key' => null,
                    'error_code' => null,
                    'anchor_id' => $candidateId,
                ];
            }
        }

        return [
            'success' => false,
            'error_key' => 'sirsoft-board::messages.posts.password_incorrect',
            'error_code' => 403,
            'anchor_id' => null,
        ];
    }

    /**
     * 사용자의 게시글 활동 목록을 조회합니다.
     *
     * 사용자가 작성한 게시글, 댓글을 단 게시글을 통합하여 반환합니다.
     *
     * @param  int  $userId  사용자 ID
     * @param  array  $filters  필터 조건 (board_slug, search, activity_type, sort)
     * @param  int  $perPage  페이지당 항목 수
     * @return LengthAwarePaginator 게시글 활동 목록
     */
    public function getUserActivities(int $userId, array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $hookContext = ReadHookContext::make(['subject_user_id' => $userId, 'filters' => $filters]);

        HookManager::doAction('sirsoft-board.post.before_user_activity_list', $hookContext);

        $activityType = $filters['activity_type'] ?? 'authored';
        $boardSlug = $filters['board_slug'] ?? '';
        $search = $filters['search'] ?? '';

        // 「내가 댓글 단 글」의 행은 **남이 쓴 글**이다. 댓글을 단 뒤 그 게시판의 읽기 권한을
        // 잃었으면(회원전용으로 바뀜 등) 게시판 목록은 403 인데 이 목록이 제목·본문 미리보기를
        // 계속 내주던 우회로였다 — 읽을 수 없는 게시판의 행은 뺀다. 작성글(authored)은 본인 글이라
        // 권한 변화로 내 활동 기록이 사라지지 않게 그대로 둔다.
        // 1.3.3: 행은 목록 판정(posts.list)이고, 목록만 볼 수 있는 게시판 행의 본문 일부는 아래에서 비운다
        $unreadableBoardIds = $activityType === 'commented'
            ? $this->boardService->getUnlistableActiveBoardIds()
            : [];
        $filters['exclude_board_ids'] = $unreadableBoardIds;

        // 필터/검색 없는 기본 조회 시에만 COUNT 캐시 적용.
        // 제외 게시판 집합이 바뀌면 건수도 바뀌므로 그 집합을 키에 싣는다.
        if (empty($boardSlug) && empty($search)) {
            $cacheKey = "user_activities_total_{$userId}_{$activityType}"
                .($unreadableBoardIds === [] ? '' : '_x'.md5(implode(',', $unreadableBoardIds)))
                .PostQueryExtensions::cacheSuffix('user_activities_total');
            $cachedTotal = $this->cache->get($cacheKey);

            if ($cachedTotal !== null) {
                $filters['cached_total'] = (int) $cachedTotal;
            }
        }

        // 본인 활동 화면(`/me/board-activities`)이므로 열람자 = 대상 본인이다.
        // 저장소는 이 값이 없으면 타인 관점으로 보고 비밀글·미발행글을 걸러낸다(fail-closed).
        $filters['viewer_id'] = $userId;

        $extensions = PostQueryExtensions::collect(['user_activity'], ['audience' => 'user', 'subject_user_id' => $userId]);

        $result = $this->postRepository->getUserActivities($userId, $filters, $perPage, $extensions);

        // 남이 쓴 글이 섞이는 「내가 댓글 단 글」은 목록만 볼 수 있는 게시판 행의 본문 일부를 비운다(1.3.3 B-3).
        // 작성글(authored)은 본인 글이라 그대로 둔다
        if ($activityType === 'commented') {
            $this->hideBodyOfListOnlyRows($result);
        }

        // 캐시 미적중 시 paginate 결과의 total을 캐시에 저장
        if (empty($boardSlug) && empty($search) && $cachedTotal === null) {
            $ttl = (int) g7_core_settings('cache.default_ttl', 86400);
            $total = $result->total();
            $this->cache->remember($cacheKey, fn () => $total, $ttl, tags: ['board-stats']);
        }

        $result = HookManager::applyFilters('sirsoft-board.post.filter_user_activity_list_result', $result, $hookContext);

        HookManager::doAction('sirsoft-board.post.after_user_activity_list', $result, $hookContext);

        return $result;
    }

    /**
     * 사용자의 게시판 활동 통계를 조회합니다.
     *
     * 작성한 게시글 수, 작성한 댓글 수, 총 조회수를 반환합니다.
     *
     * @param  int  $userId  사용자 ID
     * @return array{total_posts: int, total_comments: int, total_views: int} 활동 통계
     */
    public function getUserActivityStats(int $userId): array
    {
        $ttl = (int) g7_core_settings('cache.default_ttl', 86400);
        $hookContext = ReadHookContext::make(['subject_user_id' => $userId]);

        HookManager::doAction('sirsoft-board.post.before_user_activity_stats', $hookContext);

        // 「작성한 댓글」은 「내 댓글」 목록과 같이 지금 목록을 볼 수 없는 게시판(목록 보기 권한·그룹 접근 제한)의 댓글을 뺀다(계획 D7).
        // 뺄 게시판이 권한·그룹 명단에 따라 바뀌므로 캐시 키에 그 목록을 넣는다 — 목록 건수 캐시와 같은 방식.
        // 뺄 게시판이 없으면 키는 종전 그대로다(캐시 변형 계약 key_unchanged_without_variant).
        $excluded = app(BoardService::class)->getUnlistableActiveBoardIds();
        sort($excluded);
        $excludedKey = $excluded === [] ? '' : '_x'.md5(implode(',', $excluded));

        $stats = $this->cache->remember(
            "user_activity_stats_{$userId}{$excludedKey}".PostQueryExtensions::cacheSuffix('user_activity_stats'),
            function () use ($userId, $excluded) {
                $stats = $this->postRepository->getUserActivityStats(
                    $userId,
                    PostQueryExtensions::collect(['user_stats'], ['audience' => 'user', 'subject_user_id' => $userId])
                );

                // 「작성한 댓글」은 내가 쓴 댓글 수다 — 내 글들에 달린 댓글 합(받은 댓글)이 아니라
                // 「내가 쓴 댓글」 목록과 같은 조건으로 센다. 두 숫자가 어긋나면 탭 숫자와 목록 건수가 다르게 보인다.
                $stats['total_comments'] = $this->commentRepository->countUserComments($userId, $excluded);

                return $stats;
            },
            $ttl,
            tags: ['board-stats']
        );

        $stats = HookManager::applyFilters('sirsoft-board.post.filter_user_activity_stats_result', $stats, $hookContext);

        HookManager::doAction('sirsoft-board.post.after_user_activity_stats', $stats, $hookContext);

        return $stats;
    }

    /**
     * 사용자의 공개 게시글 목록을 조회합니다 (공개 프로필용).
     *
     * 기존 getUserActivities()를 재사용합니다. 이 목록은 본문 일부(content_plain)를 함께
     * 싣기 때문에, 열람자가 본인이 아니면 비밀글·블라인드 글의 **본문만** 비운다. 행과
     * 제목은 남는다 — 게시판 목록에서 이미 같은 수준으로 보이고(PostResource 의 목록 규칙:
     * 제목은 노출, 본문만 차단) 프로필 UI 가 그 배지를 그리므로, 행을 지우면 결함 차단에
     * 필요한 범위를 넘어 기능이 깎인다.
     * 판정은 저장소가 `viewer_id` 로 수행한다(fail-closed — 값이 없으면 타인 관점).
     *
     * 단, 열람자가 **읽을 수 없는 게시판**의 글은 행째 뺀다(보안). 이 목록은 비로그인에게도
     * 열려 있어, 게시판 목록에서는 401 인 회원전용 게시판의 일반글이 제목·본문 미리보기째 나가던
     * 우회로였다. 본인 프로필은 본인 글이라 제외하지 않는다.
     *
     * @param  int  $userId  사용자 ID
     * @param  array  $filters  필터 옵션 (board_slug, sort 등)
     * @param  int  $perPage  페이지당 항목 수
     * @return LengthAwarePaginator 사용자 게시글 목록
     */
    public function getUserPublicPosts(int $userId, array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $hookContext = ReadHookContext::make(['subject_user_id' => $userId, 'filters' => $filters]);

        HookManager::doAction('sirsoft-board.post.before_user_public_list', $hookContext);

        $viewerId = Auth::id();

        $posts = $this->postRepository->getUserActivities($userId, array_merge($filters, [
            'activity_type' => 'authored',  // 작성글만
            'viewer_id' => $viewerId,       // 비로그인은 null → 타인 관점
            'exclude_board_ids' => $viewerId !== null && $viewerId === $userId
                ? []
                : $this->publicProfileExcludedBoardIds($userId),
        ]), $perPage, PostQueryExtensions::collect(['user_activity'], ['audience' => 'user', 'subject_user_id' => $userId]));

        // 남의 프로필이면 목록만 볼 수 있는 게시판 행의 본문 일부를 비운다(1.3.3 B-3)
        if ($viewerId === null || $viewerId !== $userId) {
            // 글 읽기 범위(본인만·소유역할)가 목록 범위보다 좁아 이 작성자의 글을 열 수 없는 게시판도 본문을 비운다
            $outOfReadScope = $viewerId === null ? [] : $this->boardService->getReadableActiveBoards()
                ->whereIn('id', BoardReadScope::excludedBoardIdsForOwner($this->boardService->getReadableActiveBoards(), $userId))
                ->pluck('slug')->map(fn ($slug) => (string) $slug)->values()->all();
            $this->hideBodyOfListOnlyRows($posts, $outOfReadScope);
        }

        $posts = HookManager::applyFilters('sirsoft-board.post.filter_user_public_list_result', $posts, $hookContext);

        HookManager::doAction('sirsoft-board.post.after_user_public_list', $posts, $hookContext);

        return $posts;
    }

    /**
     * 사용자의 공개 게시글/댓글 통계를 조회합니다 (공개 프로필용).
     *
     * status=published인 게시글과 댓글만 카운트합니다.
     *
     * @param  int  $userId  사용자 ID
     * @return array{posts_count: int, comments_count: int} 공개 게시글/댓글 통계
     */
    public function getUserPublicStats(int $userId): array
    {
        $hookContext = ReadHookContext::make(['subject_user_id' => $userId]);

        HookManager::doAction('sirsoft-board.post.before_user_public_stats', $hookContext);

        // 작성글 목록(getUserPublicPosts)과 같은 기준 — 본인이 아니면 읽을 수 없는 게시판을 뺀다.
        // 보는 사람마다 뺄 게시판이 달라지므로 그 목록을 캐시 키에 넣는다(키를 바꿔 옛 공용 값은 쓰지 않는다).
        $viewerId = Auth::id();
        $excludeBoardIds = $viewerId !== null && $viewerId === $userId
            ? []
            : $this->publicProfileExcludedBoardIds($userId);
        sort($excludeBoardIds);
        $cacheKey = "user_public_stats_v2_{$userId}_".md5(implode(',', $excludeBoardIds))
            .PostQueryExtensions::cacheSuffix('user_public_stats');

        $stats = $this->cache->remember(
            $cacheKey,
            fn () => $this->postRepository->getUserPublicStats(
                $userId,
                $excludeBoardIds,
                PostQueryExtensions::collect(['user_stats'], ['audience' => 'user', 'subject_user_id' => $userId])
            ),
            g7_core_settings('cache.default_ttl', 86400),
            tags: ['board-stats']
        );

        $stats = HookManager::applyFilters('sirsoft-board.post.filter_user_public_stats_result', $stats, $hookContext);

        HookManager::doAction('sirsoft-board.post.after_user_public_stats', $stats, $hookContext);

        return $stats;
    }

    /**
     * 공개 프로필(남의 작성글·통계)에서 뺄 게시판 ID 를 돌려줍니다.
     *
     * 읽을 수 없는 게시판에 더해, 읽기 권한이 「본인만」·「소유역할」이라 그 작성자의 글이 범위 밖인
     * 게시판도 뺀다 — 보유만 보면 상세는 403 인 글의 제목이 프로필 목록으로 나갔다.
     *
     * @param  int  $ownerId  프로필 주인 회원 ID
     * @return array<int, int> 제외할 게시판 ID
     */
    private function publicProfileExcludedBoardIds(int $ownerId): array
    {
        // 행은 목록 판정이다(1.3.3) — 목록을 볼 수 없는 게시판과, 목록 범위(본인만·소유역할) 밖인 게시판을 뺀다
        $excluded = $this->boardService->getUnlistableActiveBoardIds();

        if (! Auth::check()) {
            return $excluded;
        }

        return array_values(array_unique(array_merge(
            $excluded,
            BoardReadScope::excludedBoardIdsForOwner($this->boardService->getListableActiveBoards(), $ownerId, 'posts.list')
        )));
    }

    /**
     * 여러 게시판을 가로지르는 활동 목록에서, 목록만 볼 수 있는(글 읽기 권한이 없는) 게시판 행의 본문 일부를 비웁니다 (1.3.3).
     *
     * @param  LengthAwarePaginator  $paginator  활동 목록 (행은 `board_slug`·`content_plain` 을 가진 배열)
     * @param  array<int, string>  $extraSlugs  더 비울 게시판 slug (읽기 범위 밖 등)
     * @return void 반환값 없음
     */
    private function hideBodyOfListOnlyRows(LengthAwarePaginator $paginator, array $extraSlugs = []): void
    {
        $hidden = array_values(array_unique([...$this->boardService->getBodyHiddenActiveBoardSlugs(), ...$extraSlugs]));

        if ($hidden === []) {
            return;
        }

        $paginator->through(function ($row) use ($hidden) {
            if (is_array($row) && in_array($row['board_slug'] ?? null, $hidden, true) && array_key_exists('content_plain', $row)) {
                $row['content_plain'] = '';
            }

            return $row;
        });
    }

    // =========================================================================
    // 통합 검색 메서드
    // =========================================================================

    /**
     * 정렬 옵션을 DB 컬럼/방향으로 변환합니다.
     *
     * @param  string  $sort  정렬 옵션 (latest, oldest, views, popular, relevance)
     * @return array{0: string, 1: string} [컬럼명, 방향]
     */
    public function resolveSortColumn(string $sort): array
    {
        return match ($sort) {
            'latest' => ['created_at', 'desc'],
            'oldest' => ['created_at', 'asc'],
            'views', 'popular' => ['view_count', 'desc'],
            default => ['created_at', 'desc'],
        };
    }

    /**
     * 여러 게시판에서 키워드로 게시글을 검색합니다 (단일 쿼리, DB 페이지네이션).
     *
     * @param  array  $boardIds  검색 대상 게시판 ID 목록
     * @param  string  $keyword  검색 키워드
     * @param  string  $sort  정렬 옵션
     * @param  int  $perPage  페이지당 항목 수
     * @param  int  $page  페이지 번호
     * @param  array  $readScope  읽기 스코프 명세 (BoardReadScope::resolve() — 비면 스코프 없음)
     * @return BoundedPage 페이지 결과 (총 건수 정확도 포함)
     */
    public function searchAcrossBoards(array $boardIds, string $keyword, string $sort = 'latest', int $perPage = 10, int $page = 1, array $readScope = []): BoundedPage
    {
        [$orderBy, $direction] = $this->resolveSortColumn($sort);

        return $this->postRepository->searchAcrossBoards(
            $boardIds,
            $keyword,
            $orderBy,
            $direction,
            $perPage,
            $page,
            $readScope,
            PostQueryExtensions::collect(['search_across'], ['audience' => 'user', 'board_ids' => $boardIds])
        );
    }

    /**
     * 여러 게시판에서 키워드로 게시글을 커서(키셋)로 검색합니다.
     *
     * 커서 적용 가능 여부는 코어({@see SearchPagePolicy})가 판정한다. 이 서비스는
     * 정렬 선언({@see self::SEARCH_SORT_MAP})만 제공하고 규칙을 다시 쓰지 않는다.
     * 적용할 수 없는 정렬(관련도순 등)이면 null 을 돌려주고 호출자는 offset 경로를 쓴다.
     *
     * @param  array  $boardIds  검색 대상 게시판 ID 목록
     * @param  string  $keyword  검색 키워드
     * @param  string  $sort  정렬 옵션
     * @param  int  $perPage  페이지당 항목 수
     * @param  string|null  $cursor  인코딩된 커서 (첫 페이지면 null)
     * @param  int  $page  요청이 지목한 페이지 번호 (딥링크 판정용, 없으면 1)
     * @param  array  $readScope  읽기 스코프 명세 (BoardReadScope::resolve() — 비면 스코프 없음)
     * @return CursorPaginator|null 커서 페이지 결과 (커서 적용 불가 시 null)
     */
    public function searchAcrossBoardsByCursor(
        array $boardIds,
        string $keyword,
        string $sort = 'latest',
        int $perPage = 10,
        ?string $cursor = null,
        int $page = 1,
        array $readScope = []
    ): ?CursorPaginator {
        $sortKeys = SearchPagePolicy::sortKeys($sort, self::SEARCH_SORT_MAP);

        if (! SearchPagePolicy::usesCursor($cursor, $sortKeys, self::SEARCH_CURSOR_COLUMNS, $page)) {
            return null;
        }

        return $this->postRepository->searchAcrossBoardsByCursor(
            $boardIds,
            $keyword,
            $sortKeys,
            $perPage,
            $cursor,
            $readScope,
            PostQueryExtensions::collect(['search_across'], ['audience' => 'user', 'board_ids' => $boardIds])
        );
    }

    /**
     * 여러 게시판에서 키워드와 일치하는 게시글 수를 조회합니다 (단일 쿼리).
     *
     * @param  array  $boardIds  검색 대상 게시판 ID 목록
     * @param  string  $keyword  검색 키워드
     * @param  array  $readScope  읽기 스코프 명세 (BoardReadScope::resolve() — 비면 스코프 없음)
     * @return BoundedCount 일치하는 게시글 수 (정확도 포함)
     */
    public function countAcrossBoards(array $boardIds, string $keyword, array $readScope = []): BoundedCount
    {
        return $this->postRepository->countAcrossBoards(
            $boardIds,
            $keyword,
            $readScope,
            PostQueryExtensions::collect(['search_across'], ['audience' => 'user', 'board_ids' => $boardIds])
        );
    }

    // =========================================================================
    // 캐시 관리 메서드
    // =========================================================================

    /**
     * 게시글 관련 캐시를 무효화합니다.
     *
     * 게시글 생성/삭제 시 홈페이지 통계 및 최근 게시글 캐시를 무효화합니다.
     *
     * 글 이동·복사는 원·대상 게시판마다 한 번씩 부른다(PostRelocationService).
     *
     * @param  string  $slug  게시판 슬러그
     * @return void 반환값 없음
     */
    public function invalidatePostCaches(string $slug): void
    {
        // 게시판별 게시글 수는 개별 키로 관리 (slug별 독립)
        $this->cache->forget("posts_count_{$slug}");

        // tags 기반 일괄 무효화
        $this->cache->flushTags(['board-stats']);   // 통계 캐시 (getCachedStats)
        $this->cache->flushTags(['board-posts']);   // 최근/인기/이전·다음 게시글 캐시
        $this->cache->flushTags(['board-list']);    // 인기 게시판 캐시
    }

    /**
     * 게시글 작성 쿨다운을 캐시에 기록합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  string|int  $identifier  사용자 ID 또는 IP
     * @param  int  $seconds  쿨다운 시간 (초)
     * @return void 반환값 없음
     */
    public function recordPostCooldown(string $slug, string|int $identifier, int $seconds): void
    {
        // 값은 풀리는 시각(유닉스 초) — CooldownRule 이 남은 시간을 안내할 때 읽는다
        $this->cache->put("post_cooldown_{$slug}_{$identifier}", now()->getTimestamp() + $seconds, $seconds);
    }

    /**
     * 게시글 비밀번호 검증 토큰을 캐시에 저장하고 만료 시각을 반환합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @param  string  $token  검증 토큰
     * @return array{token: string, expires_at: string} 토큰 및 만료 시각
     */
    public function storeDeleteVerifyToken(string $slug, int $postId, string $token): array
    {
        $ttl = (int) g7_core_settings('cache.post_verify_token_ttl', 3600);
        $expiresAt = now()->addSeconds($ttl);
        $this->cache->put("board_post_verify_{$slug}_{$postId}_{$token}", true, $ttl);

        return [
            'token' => $token,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * 게시글 비밀번호 검증 토큰이 유효한지 확인만 합니다 (소비하지 않음).
     *
     * 수정 화면은 「비밀번호 확인 → 폼 조회 → 저장」 순으로 같은 토큰을 여러 번 제시합니다.
     * 폼 조회 단계가 토큰을 소비하면 저장 시점에는 남아 있지 않아, 비밀번호를 정확히 입력한
     * 사용자가 수정 권한 없음으로 거부됩니다. 조회는 이 확인을, 상태를 바꾸는 요청만
     * `consumeDeleteVerifyToken()` 을 씁니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @param  string  $token  검증 토큰
     * @return bool 토큰 유효 여부
     */
    public function hasValidDeleteVerifyToken(string $slug, int $postId, string $token): bool
    {
        if ($token === '') {
            return false;
        }

        return $this->cache->has("board_post_verify_{$slug}_{$postId}_{$token}");
    }

    /**
     * 게시글 비밀번호 검증 토큰의 유효성을 확인하고 소비합니다.
     *
     * 토큰이 유효하면 즉시 삭제하여 재사용을 방지합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @param  string  $token  검증 토큰
     * @return bool 토큰 유효 여부
     */
    public function consumeDeleteVerifyToken(string $slug, int $postId, string $token): bool
    {
        $key = "board_post_verify_{$slug}_{$postId}_{$token}";
        if (! $this->cache->has($key)) {
            return false;
        }
        $this->cache->forget($key);

        return true;
    }

    /**
     * 비밀글 열람 토큰에 이 글의 grant 를 더해 돌려줍니다 (SecretViewTokenService 위임).
     *
     * 비밀번호를 맞혔다는 사실은 그 응답 하나에만 살아 있고 다음 요청으로 이어지지 않습니다
     * (`$post->password_verified` 는 메모리 플래그입니다). 그래서 브라우저 토큰 1개에 글별 grant 를
     * 쌓아 후속 요청(댓글·답글·신고·답변 열람)이 같은 사실을 제시하게 합니다. 요청이 재사용 가능한
     * 토큰을 제시했으면 그 토큰에 grant 만 더합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @param  Request|null  $request  HTTP 요청 (미지정 시 현재 요청)
     * @return array{token: string, expires_at: string} 토큰 및 만료 시각
     */
    public function issueSecretViewToken(string $slug, int $postId, ?Request $request = null): array
    {
        return app(SecretViewTokenService::class)->grant($request ?? request(), $slug, $postId);
    }

    /**
     * 비밀글 열람 토큰이 그 게시글의 살아 있는 grant 를 가졌는지 확인합니다 (SecretViewTokenService 위임).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @param  string|null  $token  제시된 토큰
     * @return bool 유효 여부
     */
    public function hasValidSecretViewToken(string $slug, int $postId, ?string $token): bool
    {
        return app(SecretViewTokenService::class)->tokenHasGrant($token, $slug, $postId);
    }

    /**
     * 관리자 작업 이력 배열을 생성합니다.
     *
     * @param  string  $action  작업 유형 (delete, blind, restore 등)
     * @param  string|null  $reason  작업 사유
     * @return array 작업 이력 배열
     */
    private function buildActionLog(string $action, ?string $reason): array
    {
        return [
            'action' => $action,
            'reason' => $reason,
            'admin_id' => Auth::id(),
            // 기록물이다. 조치한 시점의 관리자 화면 표시 이름을 그대로 남기고, 표시 이름 설정이 바뀌어도 고치지 않는다.
            'admin_name' => app(BoardDisplayNames::class)->name(Auth::user(), null, BoardDisplayNames::AREA_ADMIN) ?? 'Unknown',
            'ip_address' => request()->ip(),
            // audit:allow datetime-display-user-timezone reason: UTC 저장 — 표시 시 Resource 에서 변환
            'created_at' => now()->toDateTimeString(),
        ];
    }
}
