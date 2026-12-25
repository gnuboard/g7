<?php

namespace Modules\Sirsoft\Board\Http\Controllers\User;

use App\Enums\PermissionType;
use App\Exceptions\ContentMediaLimitExceededException;
use App\Http\Controllers\Api\Base\PublicBaseController;
use App\Models\User;
use App\Support\Query\PaginationLimits;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Enums\SecretMode;
use Modules\Sirsoft\Board\Exceptions\AttachmentLimitExceededException;
use Modules\Sirsoft\Board\Exceptions\BoardNotFoundException;
use Modules\Sirsoft\Board\Exceptions\PostCommentLockedException;
use Modules\Sirsoft\Board\Exceptions\PostHasRepliesException;
use Modules\Sirsoft\Board\Exceptions\PostNotFoundException;
use Modules\Sirsoft\Board\Http\Controllers\Concerns\GuardsUnavailablePosts;
use Modules\Sirsoft\Board\Http\Controllers\Concerns\RespondsToExpiredSession;
use Modules\Sirsoft\Board\Http\Requests\User\DestroyPostRequest;
use Modules\Sirsoft\Board\Http\Requests\User\PostIndexRequest;
use Modules\Sirsoft\Board\Http\Requests\User\StorePostRequest;
use Modules\Sirsoft\Board\Http\Requests\User\UpdatePostRequest;
use Modules\Sirsoft\Board\Http\Requests\User\UserPostsStatsRequest;
use Modules\Sirsoft\Board\Http\Requests\User\VerifyGuestPasswordRequest;
use Modules\Sirsoft\Board\Http\Requests\User\VerifyThreadPasswordRequest;
use Modules\Sirsoft\Board\Http\Resources\BoardResource;
use Modules\Sirsoft\Board\Http\Resources\PostCollection;
use Modules\Sirsoft\Board\Http\Resources\PostResource;
use Modules\Sirsoft\Board\Http\Resources\PostTemplateResource;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Rules\ParentPostValidationRule;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Services\CommentService;
use Modules\Sirsoft\Board\Services\PostContentMediaService;
use Modules\Sirsoft\Board\Services\PostRelocationService;
use Modules\Sirsoft\Board\Services\PostService;
use Modules\Sirsoft\Board\Services\PostTemplateService;
use Modules\Sirsoft\Board\Services\ReactionService;
use Modules\Sirsoft\Board\Services\ReportService;
use Modules\Sirsoft\Board\Services\SecretViewTokenService;
use Modules\Sirsoft\Board\Support\BoardReadGate;
use Modules\Sirsoft\Board\Support\PostBodyHtml;
use Modules\Sirsoft\Board\Support\PostContentGate;
use Modules\Sirsoft\Board\Support\PostModifyGate;
use Modules\Sirsoft\Board\Support\SecretContentGate;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 사용자용 게시글 컨트롤러
 *
 * 게시판 게시글의 CRUD 기능을 제공합니다.
 * - 비로그인 사용자도 목록/상세 조회 가능 (게시판 설정에 따름)
 * - 비밀글은 권한 체크 후 조회
 * - 회원/비회원 모두 게시글 작성 가능 (게시판 설정에 따름)
 * - 수정/삭제는 작성자 본인 또는 비회원 비밀번호 확인 필요
 */
class PostController extends PublicBaseController
{
    use ChecksBoardPermission;
    use GuardsUnavailablePosts;
    use RespondsToExpiredSession;

    /**
     * PostController 생성자
     *
     * @param  PostService  $postService  게시글 서비스
     * @param  BoardService  $boardService  게시판 서비스
     * @param  CommentService  $commentService  댓글 서비스
     * @param  ReportService  $reportService  신고 서비스
     * @param  SecretViewTokenService  $secretViewTokens  비밀글 열람 토큰 서비스
     * @param  PostContentMediaService  $contentMediaService  본문 미디어 서비스 (폼 메타의 업로드 계약)
     * @param  ReactionService  $reactionService  반응 서비스 (내 댓글 반응 일괄 조회)
     */
    public function __construct(
        private PostService $postService,
        private BoardService $boardService,
        private CommentService $commentService,
        private ReportService $reportService,
        private SecretViewTokenService $secretViewTokens,
        private PostContentMediaService $contentMediaService,
        private ReactionService $reactionService
    ) {}

    /**
     * 게시글 목록을 조회합니다.
     *
     * @param  PostIndexRequest  $request  목록 조회 요청 (search_field 검증)
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse 게시글 목록 응답
     */
    public function index(PostIndexRequest $request, string $slug): JsonResponse
    {
        try {
            // 게시판 조회 및 활성화 확인
            $board = $this->boardService->getBoardBySlug($slug, checkScope: false);
            if (! $board || ! $board->is_active) {
                throw new BoardNotFoundException($slug);
            }

            // 목록 조회 파라미터 빌드 (필터 + perPage)
            $listParams = $this->postService->buildListParams($request->all(), [
                'context' => 'user',
                'board' => $board,
                'userAgent' => $request->header('User-Agent'),
            ]);

            // 삭제된 게시글 포함 여부 (manager 권한 + 토글 ON 시에만 포함)
            $canViewDeleted = $this->checkBoardPermission($slug, 'manager', PermissionType::User);
            $withTrashed = $canViewDeleted && $request->boolean('del');

            // 게시글 목록 조회 (simplePaginate — COUNT 쿼리 제거)
            // board 객체 전달로 Service/Repository의 중복 Board 조회 방지
            $posts = $this->postService->getPosts($slug, $listParams['filters'], $listParams['perPage'], withTrashed: $withTrashed, context: 'user', board: $board);

            // board 관계 수동 주입 (목록 Repository는 board를 eager load하지 않음)
            // Post::isNew()가 게시판 new_display_hours 설정을 사용하려면 board 관계가 필요하다.
            // 이미 조회한 단일 $board 인스턴스를 공유 주입하므로 추가 쿼리는 없다.
            foreach ($posts as $post) {
                $post->setRelation('board', $board);
            }

            // 일반 게시글 총 건수는 캐시에서 조회 (simplePaginate는 total 미제공)
            $totalNormalPosts = $this->postService->getCachedNormalPostCount($slug, $board->id, $listParams['filters'], $withTrashed, 'user');

            // PostCollection 구성
            $collection = new PostCollection($posts);
            $collection->setTotalNormalPosts($totalNormalPosts);
            $collection->setOrderDirection($listParams['filters']['order_direction']);

            // BoardResource로 boardInfo 생성
            $boardResource = new BoardResource($board);

            return $this->success(
                'sirsoft-board::messages.posts.fetch_success',
                $collection->withBoardInfo($boardResource->toBoardInfoForUser())
            );
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.fetch_failed', 500, $e->getMessage());
        }
    }

    /**
     * 게시글 상세 정보를 조회합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  string  $slug  게시판 슬러그
     * @param  string|int  $id  게시글 ID
     * @return JsonResponse 게시글 상세 정보 응답
     */
    // audit:allow controller-base-request-injection reason: GET 상세 조회. 쿼리 파라미터만 read-only 참조 (검증 불필요)
    public function show(Request $request, string $slug, string|int $id): JsonResponse
    {
        $id = (int) $id;

        try {
            // 게시판 정보 조회
            $board = $this->boardService->getBoardBySlug($slug, checkScope: false);
            if (! $board || ! $board->is_active) {
                throw new BoardNotFoundException($slug);
            }

            // 게시글 조회 (댓글/첨부파일/답글 관계 + 스코프 접근 검사).
            // 권한 판정과 응답 조립이 같은 인스턴스를 공유해 같은 행을 다시 읽지 않는다.
            // 이미 조회한 Board 를 넘겨 게시판 재조회와 board 관계 적재도 함께 생략한다.
            $post = $this->postService->getPostWithCounts($slug, $id, board: $board, context: 'user');

            // 삭제된 게시글은 manager 권한 필요
            if ($post->trashed()) {
                if (! $this->checkBoardPermission($slug, 'manager', PermissionType::User)) {
                    throw new PostNotFoundException($id);
                }
            }

            // 조회수 증가 (캐시 기반 중복 방지). 권한 확인을 통과하고 본문을 실제로 받는 열람만 센다 —
            // 잠긴 비밀글·블라인드·삭제 안내문만 본 요청은 세지 않는다(본문 게이트는 PostContentGate 하나).
            // 비밀번호로 연 비회원 비밀글은 verifyPassword 성공 응답에서 센다.
            // 증가분은 이미 조회한 인스턴스에 반영해 조회수 하나 때문에 글을 다시 읽지 않는다.
            if (app(PostContentGate::class)->canReadBody($post, $request, $slug)
                && $this->postService->incrementViewCountOnce($slug, $id, $board->id)) {
                $post->view_count = (int) $post->view_count + 1;
            }

            $this->attachComments($request, $post, $board, $slug, $id);

            // 비밀글 권한 체크 및 content 필터링은 PostResource에서 처리
            return $this->successWithResource(
                'sirsoft-board::messages.posts.fetch_success',
                new PostResource($post)
            );
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        } catch (ModelNotFoundException $e) {
            // 다른 게시판으로 옮겨진 글이면 새 주소를 알려 준다 — 화면이 그 주소로 넘어간다
            $moved = app(PostRelocationService::class)->resolveMovedLocation($slug, $id, PostRelocationService::CONTEXT_USER);
            if ($moved !== null) {
                return $this->error('sirsoft-board::messages.posts.error_404', 404, ['redirect_to' => $moved['url']]);
            }

            throw new PostNotFoundException($id);
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.fetch_failed', 500, $e->getMessage());
        }
    }

    /**
     * 게시글의 이전/다음 네비게이션 정보를 조회합니다.
     *
     * 상세 API에서 분리하여 비동기 로딩 지원.
     * 게시판 정렬 설정에 따라 이전/다음글을 반환합니다.
     *
     * 공지글·존재하지 않는 글·내부 조회 실패 등 어떤 상황에서도 500 대신
     * `{prev: null, next: null}` 을 반환합니다. Board 조회 실패만 404로 처리합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  string  $slug  게시판 슬러그
     * @param  string|int  $id  게시글 ID
     * @return JsonResponse 이전/다음 게시글 정보
     */
    // audit:allow controller-base-request-injection reason: GET 이전/다음 글 조회. 경로 파라미터(slug/id)만 사용 (검증 불필요)
    public function navigation(Request $request, string $slug, string|int $id): JsonResponse
    {
        $id = (int) $id;

        $board = $this->boardService->getBoardBySlug($slug, checkScope: false);
        if (! $board || ! $board->is_active) {
            throw new BoardNotFoundException($slug);
        }

        $empty = ['prev' => null, 'next' => null];

        // 이전/다음 글 제목은 목록 판정이다 — 글은 읽을 수 있어도 목록 보기 권한이 없으면 빈 쌍(1.3.4, S7)
        if (! BoardReadGate::canList($board)) {
            return $this->success('sirsoft-board::messages.posts.fetch_success', $empty);
        }

        // 공지글·존재하지 않는 글은 옆 글 없음으로 응답
        $isNotice = $this->postService->isPostNotice($slug, $id, $board->id);
        if ($isNotice === null || $isNotice === true) {
            return $this->success('sirsoft-board::messages.posts.fetch_success', $empty);
        }

        // navigation 판별용 메타(카테고리·부모 ID) 경량 조회
        $meta = $this->postService->getPostNavigationMeta($id, $board->id);

        // 답글(parent_id != null)은 원글 후보 쿼리에서 제외되므로 옆 글 없음으로 응답 (47-4)
        // 답글 상세 상단의 원글 인용 블록이 원글 이동 안내를 담당한다.
        if (($meta['parent_id'] ?? null) !== null) {
            return $this->success('sirsoft-board::messages.posts.fetch_success', $empty);
        }

        // manager 권한 + del=1 시 삭제된 게시글 포함
        $canViewDeleted = $this->checkBoardPermission($slug, 'manager', PermissionType::User);
        $withTrashed = $canViewDeleted && $request->boolean('del');

        try {
            $navigation = $this->postService->getAdjacentPosts($slug, $id, filters: [
                'order_by' => $board->order_by instanceof \BackedEnum ? $board->order_by->value : $board->order_by,
                'order_direction' => $board->order_direction instanceof \BackedEnum ? $board->order_direction->value : $board->order_direction,
                // 현재 글과 동일 카테고리 글만 이전/다음 후보로 제한 (47-1).
                // 미분류(null)면 getAdjacentPosts 의 when($category) 가 미적용 → 전체 원글 순회.
                'category' => $meta['category'] ?? null,
            ], withTrashed: $withTrashed, board: $board, context: 'user');
        } catch (\Throwable $e) {
            // 내부 예외는 로그만 남기고 옆 글 없음으로 degrade
            Log::warning('Post navigation fetch failed, returning empty result', [
                'slug' => $slug,
                'post_id' => $id,
                'error' => $e->getMessage(),
            ]);
            $navigation = $empty;
        }

        return $this->success('sirsoft-board::messages.posts.fetch_success', $navigation);
    }

    /**
     * 게시글을 생성합니다.
     *
     * @param  StorePostRequest  $request  게시글 생성 요청
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse 생성된 게시글 응답
     */
    public function store(StorePostRequest $request, string $slug): JsonResponse
    {
        try {
            // 게시판 정보 조회
            $board = $this->boardService->getBoardBySlug($slug, checkScope: false);
            if (! $board || ! $board->is_active) {
                throw new BoardNotFoundException($slug);
            }

            // 파일 업로드 허용 여부 확인
            if ($request->hasFile('files')) {
                // 게시판에서 파일 업로드를 비활성화한 경우
                if (! $board->use_file_upload) {
                    return $this->error('sirsoft-board::messages.posts.file_upload_not_allowed', 403);
                }

                // 파일 업로드 권한 확인
                if (! $this->checkBoardPermission($slug, 'attachments.upload', PermissionType::User)) {
                    return $this->forbidden('sirsoft-board::messages.permission.attachments_upload_denied');
                }
            }

            // 요청 데이터 준비
            $data = $request->validated();

            // 공지 지정은 게시판 관리 권한 또는 공지 등록 권한 보유자만 가능하다.
            // 화면은 권한자에게만 옵션을 노출하지만 UI 은닉일 뿐이므로 서버가 판정한다.
            if (! empty($data['is_notice']) && ! $this->canSetNotice($slug)) {
                return $this->forbidden('sirsoft-board::messages.permission.notice_denied');
            }

            // 링크·첨부 설명은 게시판 설정과 입력 권한이 있을 때만 받는다 — 아니면 조용히 버린다(S3).
            // 권한 판정은 여기서, 키 정리는 서비스가 한다
            $data = $this->postService->stripUnavailableLinkInput(
                $data,
                $board,
                canWriteLink: $this->canWriteLink($slug),
                canWriteDescription: $this->checkBoardPermission($slug, 'attachments.upload', PermissionType::User),
            );

            // user_id 설정 (인증 필수)
            $data['user_id'] = Auth::id();

            // 회원 글의 작성자명은 계정 이름이 SSoT — 요청값을 저장하면 작성자 검색·정렬이 오염된다.
            if (Auth::check()) {
                unset($data['author_name']);
            }

            // IP 주소 설정
            $data['ip_address'] = $request->ip();

            // secret_mode에 따른 비밀글 설정 검증
            if ($board->secret_mode === SecretMode::Disabled) {
                // 비밀글 기능 비활성화된 경우 is_secret=true 요청 거부
                if (! empty($data['is_secret'])) {
                    return $this->error('sirsoft-board::messages.posts.secret_post_not_allowed', 403);
                }
            } elseif ($board->secret_mode === SecretMode::Always) {
                // 비밀글 필수인 경우 자동으로 is_secret=true 설정
                $data['is_secret'] = true;
            }
            // secret_mode='enabled'인 경우 사용자 선택에 따름 (별도 처리 불필요)

            // 게시글 생성
            // `files[]` 를 Service 로 넘기지 않으면 검증·권한 확인은 통과하고 첨부만 조용히
            // 사라진다 (201 + 첨부 0 건). 위에서 이미 `hasFile('files')` 로 업로드 권한을
            // 확인하고 있으므로 이 경로가 파일을 받는다는 의도는 명확하다.
            $files = $request->file('files');

            // `attachment_ids` 도 같은 이유로 넘긴다 — 종전에는 검증만 하고 넘기지 않아 201 이어도 첨부가 이어지지 않았다
            // (사용자 수정·관리자 경로는 넘김). 번호로 잇는 경로도 서비스가 소유 규칙(본인 업로드만)으로 거른다
            $attachmentIds = $data['attachment_ids'] ?? [];
            unset($data['attachment_ids']);

            $post = $this->postService->createPost($slug, $data, is_array($files) ? $files : [], is_array($attachmentIds) ? $attachmentIds : []);

            // 쿨다운 캐시 기록 (게시글 생성 성공 후)
            $spamSecurity = g7_module_settings('sirsoft-board', 'spam_security', []);
            $cooldown = (int) ($spamSecurity['post_cooldown_seconds'] ?? 0);
            if ($cooldown > 0) {
                $identifier = Auth::id() ?? $request->ip();
                $this->postService->recordPostCooldown($slug, $identifier, $cooldown);
            }

            // board 관계 수동 설정
            $post->setRelation('board', $board);

            return $this->successWithResource(
                'sirsoft-board::messages.posts.create_success',
                new PostResource($post),
                201
            );
        } catch (ContentMediaLimitExceededException $e) {
            // 본문 미디어 문서당 최대 개수 초과 — 저장 전체가 되돌아갔다
            return $this->error(
                $e->getMessageKey(),
                422,
                ['code' => 'content_media_limit_exceeded', 'content' => [$e->getMessage()]],
                $e->getMessageParams()
            );
        } catch (AttachmentLimitExceededException $e) {
            // 게시판 첨부 개수 상한 초과 — generic 500 이 아닌 422 명시 차단
            return $this->error(
                $e->getMessageKey(),
                422,
                ['code' => 'attachment_limit_exceeded'],
                $e->getMessageParams()
            );
        } catch (BoardNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.create_failed', 500, $e->getMessage());
        }
    }

    /**
     * 게시글을 수정합니다.
     *
     * @param  UpdatePostRequest  $request  게시글 수정 요청
     * @param  string  $slug  게시판 슬러그
     * @param  string|int  $id  게시글 ID
     * @return JsonResponse 수정된 게시글 응답
     */
    public function update(UpdatePostRequest $request, string $slug, string|int $id): JsonResponse
    {
        $id = (int) $id;

        try {
            // 게시판 정보 조회
            $board = $this->boardService->getBoardBySlug($slug, checkScope: false);
            if (! $board || ! $board->is_active) {
                throw new BoardNotFoundException($slug);
            }

            // 게시글 조회
            $post = $this->postService->getPost($slug, $id, context: 'user');

            // 지워진 글·블라인드 글은 사용자 경로에서 「없는 글」이다 — 상세 조회와 같은 404
            $this->assertPostAvailableForUser($post, $slug);

            // 수정 권한 확인
            if (! $this->canModifyPost($post, $request, PostModifyGate::ACTION_MODIFY)) {
                // 만료 토큰 회원이면 세션 만료(401)
                return $this->ownershipDenied($request, $this->ownershipDeniedKey(
                    $request,
                    ! $post->user_id && $post->password,
                    'sirsoft-board::messages.posts.password_incorrect',
                    'sirsoft-board::messages.posts.modify_permission_denied'
                ));
            }

            // 게시글 수정
            // password / verification_token 은 본인 확인용 자격증명이므로 저장 데이터에서 제거한다.
            // 그대로 넘기면 검증에 쓰인 평문이 기존 bcrypt 해시를 덮어써, 비밀번호가 평문으로
            // 남고 이후 본인 확인이 "bcrypt 가 아니다" 예외로 끝나 본인이 자기 글을 수정·삭제할
            // 수 없게 된다. 댓글 수정 경로(CommentController::update)와 같은 규칙이다.
            $data = collect($request->validated())->except(['password', 'verification_token'])->toArray();

            // 링크·첨부 설명은 게시판 설정과 입력 권한이 있을 때만 받는다 — 권한 없는 사람이 고쳐도 운영자가 넣은
            // 링크가 사라지지 않게 키를 지워 저장된 값을 보존한다(S3). 권한 판정은 여기서, 키 정리는 서비스가 한다
            $data = $this->postService->stripUnavailableLinkInput(
                $data,
                $board,
                canWriteLink: $this->canWriteLink($slug),
                canWriteDescription: $this->checkBoardPermission($slug, 'attachments.upload', PermissionType::User),
            );

            // 공지 등록·해제는 게시판 관리 권한 또는 공지 등록 권한 보유자만 가능하다.
            // 수정 폼은 서버가 준 기존 값을 통째로 되돌려 보내므로, 값이 바뀔 때만 판정한다 —
            // 권한자가 공지로 지정한 글을 작성자가 고칠 때 같은 값이 다시 오는 것은 막지 않는다.
            if (array_key_exists('is_notice', $data)
                && (bool) $data['is_notice'] !== (bool) $post->is_notice
                && ! $this->canSetNotice($slug)) {
                return $this->forbidden('sirsoft-board::messages.permission.notice_denied');
            }

            // secret_mode 에 따른 비밀글 설정 검증 (작성 경로와 같은 규칙)
            if (array_key_exists('is_secret', $data)) {
                if ($board->secret_mode === SecretMode::Disabled) {
                    // 비밀글 기능이 꺼진 게시판에서 일반글을 비밀글로 바꾸는 요청은 거부한다.
                    // 기능을 끄기 전에 쓴 비밀글이 같은 값으로 다시 오는 것은 전환이 아니므로 통과시킨다.
                    if (! empty($data['is_secret']) && ! $post->is_secret) {
                        return $this->error('sirsoft-board::messages.posts.secret_post_not_allowed', 403);
                    }
                } elseif ($board->secret_mode === SecretMode::Always) {
                    // 비밀글 필수 게시판에서는 비밀글 해제를 허용하지 않는다.
                    $data['is_secret'] = true;
                }
            }

            // `attachment_ids` 를 Service 로 넘기지 않으면 검증(형식·개수 상한 합산)은 통과하고
            // 첨부만 조용히 연결되지 않는다 (200 + 첨부 0 건). 관리자 경로는 넘기고 있으므로
            // 같은 요청이 화면에 따라 다르게 동작했다.
            $attachmentIds = $data['attachment_ids'] ?? [];
            unset($data['attachment_ids']);

            $post = $this->postService->updatePost($slug, $id, $data, $attachmentIds);

            // board 관계 수동 설정
            $post->setRelation('board', $board);

            return $this->successWithResource(
                'sirsoft-board::messages.posts.update_success',
                new PostResource($post)
            );
        } catch (PostCommentLockedException $e) {
            // 댓글 수 잠금: 권한이 아니라 대상 글의 상태 때문이라 422
            return $this->error(
                $e->getMessageKey(),
                422,
                ['code' => 'comment_locked'],
                $e->getMessageParams()
            );
        } catch (ContentMediaLimitExceededException $e) {
            // 본문 미디어 문서당 최대 개수 초과 — 저장 전체가 되돌아갔다
            return $this->error(
                $e->getMessageKey(),
                422,
                ['code' => 'content_media_limit_exceeded', 'content' => [$e->getMessage()]],
                $e->getMessageParams()
            );
        } catch (AttachmentLimitExceededException $e) {
            // 게시판 첨부 개수 상한 초과 — generic 500 이 아닌 422 명시 차단
            return $this->error(
                $e->getMessageKey(),
                422,
                ['code' => 'attachment_limit_exceeded'],
                $e->getMessageParams()
            );
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        } catch (ModelNotFoundException $e) {
            throw new PostNotFoundException($id);
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.update_failed', 500, $e->getMessage());
        }
    }

    /**
     * 게시글을 삭제합니다.
     *
     * 비회원 소유권 확인용 password/verification_token 형식 검증은 DestroyPostRequest 가
     * 담당한다 (배열 주입 422 차단). 소유권 판정 자체는 canModifyPost 가 수행한다.
     *
     * @param  DestroyPostRequest  $request  게시글 삭제 요청
     * @param  string  $slug  게시판 슬러그
     * @param  string|int  $id  게시글 ID
     * @return JsonResponse 삭제 결과 응답
     */
    public function destroy(DestroyPostRequest $request, string $slug, string|int $id): JsonResponse
    {
        $id = (int) $id;

        try {
            // 게시판 정보 조회
            $board = $this->boardService->getBoardBySlug($slug, checkScope: false);
            if (! $board || ! $board->is_active) {
                throw new BoardNotFoundException($slug);
            }

            // 게시글 조회
            $post = $this->postService->getPost($slug, $id, context: 'user');

            // 지워진 글·블라인드 글은 사용자 경로에서 「없는 글」이다 — 상세 조회와 같은 404
            $this->assertPostAvailableForUser($post, $slug);

            // 삭제 권한 확인
            if (! $this->canModifyPost($post, $request, PostModifyGate::ACTION_DELETE)) {
                return $this->ownershipDenied($request, $this->ownershipDeniedKey(
                    $request,
                    ! $post->user_id && $post->password,
                    'sirsoft-board::messages.posts.password_incorrect',
                    'sirsoft-board::messages.posts.delete_permission_denied'
                ));
            }

            // 게시글 삭제 (소프트 삭제)
            $this->postService->deletePost($slug, $id, 'user');

            return $this->success('sirsoft-board::messages.posts.delete_success');
        } catch (PostCommentLockedException $e) {
            // 댓글 수 잠금: 권한이 아니라 대상 글의 상태 때문이라 422
            return $this->error($e->getMessageKey(), 422, ['code' => 'comment_locked'], $e->getMessageParams());
        } catch (PostHasRepliesException $e) {
            // 답글 삭제 정책(block): 살아있는 답글이 있어 삭제 거부 — 입력(대상 선택) 문제이므로 422
            return $this->error($e->getMessageKey(), 422);
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        } catch (ModelNotFoundException $e) {
            throw new PostNotFoundException($id);
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.delete_failed', 500, $e->getMessage());
        }
    }

    /**
     * 비밀글 조회를 위한 비밀번호를 검증합니다.
     *
     * 비밀글의 내용을 조회할 때 사용합니다. (posts.read 권한 필요)
     * 검증 성공 시 게시글 내용과 첨부파일을 포함하여 반환합니다.
     *
     * @param  VerifyGuestPasswordRequest  $request  비밀번호 검증 요청
     * @param  string  $slug  게시판 슬러그
     * @param  string|int  $id  게시글 ID
     * @return JsonResponse 검증 결과 응답 (content, attachments 포함)
     */
    public function verifyPassword(VerifyGuestPasswordRequest $request, string $slug, string|int $id): JsonResponse
    {
        $id = (int) $id;

        try {
            // 게시판 정보 조회
            $board = $this->boardService->getBoardBySlug($slug, checkScope: false);
            if (! $board || ! $board->is_active) {
                throw new BoardNotFoundException($slug);
            }

            // 게시글 조회 (첨부파일 포함). 이미 조회한 Board 를 넘겨 재조회를 막는다.
            // context 는 상세 조회와 같은 값을 넘긴다 — 라우트의 {id} 는 Model 로 resolve
            // 되지 않아 미들웨어 스코프 검사가 건너뛰므로, 서비스 계층이 유일한 스코프 관문이다.
            $post = $this->postService->getPostWithCounts($slug, $id, board: $board, context: 'user');

            // 삭제된 게시글은 상세 조회와 동일하게 manager 권한을 요구한다. 이 판정이 없으면
            // 목록에서 사라진 글의 원문이 주소를 아는 쪽에만 열려 형제 경로로 새어나간다.
            if ($post->trashed() && ! $this->checkBoardPermission($slug, 'manager', PermissionType::User)) {
                throw new PostNotFoundException($id);
            }

            // 비밀번호 검증 (Service 사용)
            $password = $request->validated('password');
            $verifyResult = $this->postService->verifyPassword($post, $password);

            if (! $verifyResult['success']) {
                return $this->error($verifyResult['error_key'], $verifyResult['error_code']);
            }

            // 검증 성공 - password_verified 플래그 설정하여 PostResource에서 content 포함
            $post->password_verified = true;

            // 이 플래그는 이 응답 안에서만 산다. 화면은 원문이 열린 사람에게 댓글·답글·신고를
            // 내주는데 그 요청들은 각각 별개라, 같은 사실을 넘길 토큰에 이 글의 grant 를 더한다.
            // 댓글을 싣기 **전에** grant 를 걸어야 같은 응답의 답변(자손)·원글(조상)·댓글이
            // 새 grant 로 판정된다. FormRequest 와 전역 request() 는 다른 인스턴스라 둘 다에 건다.
            $viewToken = $this->secretViewTokens->grant($request, $slug, $id);
            $this->secretViewTokens->useForRequest($viewToken['token'], $request, request());

            // 비밀번호로 원문을 연 열람은 조회수로 센다 — 잠긴 상세 조회는 세지 않았다.
            // 블라인드 글은 비밀번호로 열리지 않으므로 같은 본문 게이트를 지날 때만 센다.
            if (app(PostContentGate::class)->canReadBody($post, $request, $slug)
                && $this->postService->incrementViewCountOnce($slug, $id, $board->id)) {
                $post->view_count = (int) $post->view_count + 1;
            }

            // 상세 조회와 같은 스키마를 돌려준다. 화면은 이 응답으로 게시글 데이터소스를
            // 통째로 교체하므로, 댓글을 싣지 않으면 목록이 사라진 채 "댓글 N" 헤더만 남는다.
            $this->attachComments($request, $post, $board, $slug, $id);

            // successWithResource 사용: $this->when() 조건부 필드가 올바르게 직렬화됨
            // (toArray 직접 호출 시 MissingValue 객체가 반환되는 문제 방지)
            return $this->successWithResource(
                'sirsoft-board::messages.posts.password_verified',
                (new PostResource($post))->additional([
                    'secret_view_token' => $viewToken['token'],
                    'secret_view_expires_at' => $viewToken['expires_at'],
                ])
            );
        } catch (AccessDeniedHttpException $e) {
            // 글 읽기 범위 밖(본인 글만·소유역할) — 서버 오류(500)가 아니라 상세와 같은 403 이다
            return $this->error('auth.scope_denied', 403);
        } catch (ModelNotFoundException $e) {
            throw new PostNotFoundException($id);
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.password_verify_failed', 500, $e->getMessage());
        }
    }

    /**
     * 답변 화면에서 스레드 조상(비회원 글)의 비밀번호로 답변을 엽니다.
     *
     * 비회원이 쓴 글에 달린 비밀 답변 주소로 바로 들어오면 열 원글 비밀번호 폼이 없어 「로그인 후 확인」만
     * 보였다. 이 엔드포인트는 가까운 조상부터 비회원·비밀번호 있음·살아 있는 글을 후보로 비밀번호를
     * 맞춰 보고, 처음 맞은 조상에 grant 를 더한다 — 이후 경로 규칙으로 그 조상의 하위가 열린다.
     * 응답에 조상 ID 를 싣지 않는다(어떤 조상이 맞았는지 노출하지 않음).
     *
     * @param  VerifyThreadPasswordRequest  $request  스레드 비밀번호 검증 요청
     * @param  string  $slug  게시판 슬러그
     * @param  string|int  $id  열려는 답변 게시글 ID
     * @return JsonResponse 검증 결과 응답 (상세와 같은 스키마 + 열람 토큰)
     */
    public function verifyThreadPassword(VerifyThreadPasswordRequest $request, string $slug, string|int $id): JsonResponse
    {
        $id = (int) $id;

        try {
            $board = $this->boardService->getBoardBySlug($slug, checkScope: false);
            if (! $board || ! $board->is_active) {
                throw new BoardNotFoundException($slug);
            }

            // 상세 조회·verify-password 와 같은 스코프 관문 (라우트 {id} 는 Model 로 resolve 되지 않는다)
            $post = $this->postService->getPostWithCounts($slug, $id, board: $board, context: 'user');

            if ($post->trashed() && ! $this->checkBoardPermission($slug, 'manager', PermissionType::User)) {
                throw new PostNotFoundException($id);
            }

            // 원글(루트)·공개 답변은 이 폼이 뜰 일이 없다 — 원글은 verify-password 로 연다
            if (! $post->parent_id || ! $post->is_secret) {
                return $this->error('sirsoft-board::messages.posts.thread_password_not_applicable', 400);
            }

            $result = $this->postService->verifyThreadPassword($post, $request->validated('password'), $request);
            if (! $result['success']) {
                return $this->error($result['error_key'], $result['error_code']);
            }

            // 맞힌 조상에 grant 를 더하고, 댓글을 싣기 전에 이 응답의 판정에 쓰이게 건다
            $viewToken = $this->secretViewTokens->grant($request, $slug, (int) $result['anchor_id']);
            $this->secretViewTokens->useForRequest($viewToken['token'], $request, request());

            $this->attachComments($request, $post, $board, $slug, $id);

            return $this->successWithResource(
                'sirsoft-board::messages.posts.thread_password_verified',
                (new PostResource($post))->additional([
                    'secret_view_token' => $viewToken['token'],
                    'secret_view_expires_at' => $viewToken['expires_at'],
                ])
            );
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        } catch (ModelNotFoundException $e) {
            throw new PostNotFoundException($id);
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.password_verify_failed', 500, $e->getMessage());
        }
    }

    /**
     * 수정/삭제를 위한 비밀번호를 검증합니다.
     *
     * 게시글 수정 또는 삭제 전 권한 확인용입니다. (권한은 수정·삭제와 같다 — EnsurePostWriteOrReply)
     * 검증 성공 시 임시 토큰을 반환합니다.
     *
     * @param  VerifyGuestPasswordRequest  $request  비밀번호 검증 요청
     * @param  string  $slug  게시판 슬러그
     * @param  string|int  $id  게시글 ID
     * @return JsonResponse 검증 결과 응답 (verification_token 포함)
     */
    public function verifyPasswordForModify(VerifyGuestPasswordRequest $request, string $slug, string|int $id): JsonResponse
    {
        $id = (int) $id;

        try {
            // 게시판 정보 조회
            $board = $this->boardService->getBoardBySlug($slug, checkScope: false);
            if (! $board || ! $board->is_active) {
                throw new BoardNotFoundException($slug);
            }

            // 게시글 조회
            $post = $this->postService->getPost($slug, $id, context: 'user');

            // 비밀번호 검증 (Service 사용)
            $password = $request->validated('password');
            $verifyResult = $this->postService->verifyPassword($post, $password);

            if (! $verifyResult['success']) {
                return $this->error($verifyResult['error_key'], $verifyResult['error_code']);
            }

            // 검증 성공 시 임시 토큰 생성 및 캐시 저장
            $verificationToken = Str::random(32);
            $tokenResult = $this->postService->storeDeleteVerifyToken($slug, $id, $verificationToken);

            return $this->success(
                'sirsoft-board::messages.posts.password_verified',
                [
                    'verified' => true,
                    'post_id' => $id,
                    'verification_token' => $tokenResult['token'],
                    'expires_at' => $tokenResult['expires_at'],
                ]
            );
        } catch (AccessDeniedHttpException $e) {
            // 글 읽기 범위 밖(본인 글만·소유역할) — 서버 오류(500)가 아니라 상세와 같은 403 이다
            return $this->error('auth.scope_denied', 403);
        } catch (ModelNotFoundException $e) {
            throw new PostNotFoundException($id);
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.password_verify_failed', 500, $e->getMessage());
        }
    }

    /**
     * 게시글 폼 메타 데이터를 반환합니다.
     *
     * 게시판 설정 정보, 파일 업로드 설정, 카테고리 목록 등 폼 렌더링에 필요한 메타 정보를 반환합니다.
     * 수정 모드 시 기존 첨부파일 정보, 답글 모드 시 원글 정보를 포함합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse 폼 메타 데이터 응답
     */
    // audit:allow controller-base-request-injection reason: GET 작성 폼 메타 조회. 경로 파라미터(slug)만 사용 (검증 불필요)
    public function getFormMeta(Request $request, string $slug): JsonResponse
    {
        try {
            $board = $this->boardService->getBoardBySlug($slug, checkScope: false);
            if (! $board || ! $board->is_active) {
                throw new BoardNotFoundException($slug);
            }

            // 권한 — 새 글은 글쓰기, 답변은 답변 권한 또는 회원 원글 작성자 예외, 수정은 저장(PUT)과 같은 판정(계획 D4·S12)
            if ($denial = $this->formDenial($request, $slug)) {
                return $denial;
            }

            // 공개 모양(toPublicArray)을 쓴다 — 관리자 설정 키(권한 역할 표·관리자 명단·금지어·알림 설정)는
            // 글쓰기 화면이 읽지 않고 비회원에게도 열리는 응답이라 싣지 않는다
            // user_abilities 포함을 위해 include_user_abilities 파라미터 설정
            $request->merge(['include_user_abilities' => true]);
            $boardResource = new BoardResource($board);
            $boardData = $boardResource->toPublicArray($request);

            // 게시글 폼에서는 게시판 이름을 로컬라이즈된 문자열로 반환
            $boardData['name'] = $board->getLocalizedName();

            // 최대 파일 크기가 비어 있으면(기본값 따름) 업로드 검증과 같은 게시판 기본값을 내려 준다 —
            // 업로더 안내·클라이언트 용량 차단이 서버 상한과 어긋나지 않도록
            $boardData['max_file_size'] = $board->max_file_size
                ?? g7_module_settings('sirsoft-board', 'basic_defaults.max_file_size')
                ?? 10;

            // 비회원 칸(이름, 비밀번호의 필수 여부와 게시판이 켠 항목) — 화면이 이 값으로 칸을 그린다
            $boardData['guest_fields'] = $this->boardService->guestFieldsFor($board);

            $metaData = [
                // 로그인한 회원이 이 게시판에서 어떤 이름으로 보이는지 (작성자 자리의 안내 줄). 비회원이면 모두 null
                ...$this->boardService->authorDisplayFor($board, Auth::user()),
                'board' => $boardData,
                // 편집기 본문 미디어 업로드 계약 — 이 게시판 업로드 권한이 있고 받는 종류가 있을 때만. 「파일 첨부 사용」과
                // 무관하다(D26). 이 값을 읽지 않는 복제 템플릿은 현행 동작(관리자만 편집기 자체 업로드).
                // 표준 계약 엔드포인트 `GET boards/{slug}/content-media/target`과 같은 값 — 옛 화면 호환으로 계속 싣는다(폐기 예정)
                'content_media' => $this->checkBoardPermission($slug, 'attachments.upload', PermissionType::User)
                    ? $this->contentMediaService->uploadTarget($board, admin: false)
                    : null,
            ];

            // 수정 모드: 작성자 정보, 작성일, 첨부파일 정보 포함
            if ($request->filled('post_id') && $request->get('post_id') !== 'undefined' && $request->get('post_id') !== '') {
                $postId = (int) $request->get('post_id');
                $post = $this->postService->getPost($slug, $postId, context: 'user');

                // 지워진 글·블라인드 글은 사용자 경로에서 「없는 글」이다 — 상세 조회·수정 저장과 같은 404 (첨부 목록도 싣지 않는다)
                $this->assertPostAvailableForUser($post, $slug);

                // 회원 게시글이고 본인이 아닌 경우 권한 에러
                if ($post->user_id && Auth::id() !== $post->user_id) {
                    if (! $this->hasBoardManagePermission($slug)) {
                        return $this->ownershipDenied($request, 'sirsoft-board::messages.posts.modify_permission_denied');
                    }
                }

                // 비회원 게시글인 경우 비밀번호 확인 필요
                $requiresPassword = ! $post->user_id && $post->password;

                // verification_token이 유효하면 비밀번호 확인 불필요
                $token = $this->verificationTokenFrom($request);
                if ($requiresPassword && $token !== '' && $this->verificationTokenMatches($slug, $postId, $token)) {
                    $requiresPassword = false;
                    // 비밀번호를 맞힌 작성자 — 비밀글 첨부 목록을 받게 form-data 와 같이 검증 완료로 표시
                    $post->password_verified = true;
                }

                $metaData['requires_password'] = $requiresPassword;
                $metaData['is_guest_post'] = ! $post->user_id;

                // 첨부파일 관계 로드
                $post->load('attachments');

                // 폼용 경량 변환 (abilities/IP/신고 등 불필요한 권한 체크 생략)
                $postResource = new PostResource($post);
                $postData = $postResource->toEditFormArray($request);

                $metaData['author'] = $postData['author'] ?? null;
                $metaData['created_at'] = $postData['created_at'] ?? null;
                $metaData['attachments'] = $postData['attachments'] ?? [];

                // 수정 시 원글 정보가 있으면 포함
                // 단, 부모글이 블라인드/삭제 상태이면 원문(제목/본문) 노출을 차단
                // — 답글 작성 후 부모가 블라인드/삭제된 경우, 답글 수정 폼에 부모 원문이 새지 않도록 함
                if (! empty($postData['parent']) && ! $this->isParentBlindedOrDeleted($post)) {
                    $metaData['parent_post'] = $postData['parent'];
                }
            }
            // 답변글 모드: 원글 정보 포함
            elseif ($request->filled('parent_id') && $request->get('parent_id') !== 'undefined' && $request->get('parent_id') !== '') {
                $parentId = (int) $request->get('parent_id');

                if (! $board->use_reply) {
                    return $this->error('sirsoft-board::validation.post.reply_not_allowed', 403);
                }

                // 읽기 범위는 위 권한 판정이 이미 봤다 — 자기 글 묶음 안의 남의 답변은 범위 밖이어도 열린다
                $parentPost = $this->postService->getPost($slug, $parentId, context: 'user', checkScope: false);

                // 블라인드/삭제된 부모글에는 답글 폼 진입 자체를 차단
                // 제출 단계(ParentPostValidationRule)뿐 아니라 폼 진입 단계에서도 막아
                // 부모글 원문(제목/본문)이 답글 폼에 노출되지 않도록 함
                $this->assertParentReplyable($parentPost, $parentId);

                // 공지·깊이 한도도 저장 검증과 같게 폼 진입에서 막는다(결함 ④)
                if ($reason = ParentPostValidationRule::replyBlockReason($board, $parentPost)) {
                    return $this->error($reason, 403);
                }

                $parentPostResource = new PostResource($parentPost);
                // 원글 본문은 글 읽기 권한·범위가 있을 때만 싣는다 — 답변 진입은 읽기를 요구하지 않는다
                $metaData['parent_post'] = $parentPostResource->toReplyParentFormArray($request);
            }

            return $this->success('sirsoft-board::messages.posts.form_meta_retrieved', $metaData);
        } catch (AccessDeniedHttpException $e) {
            // 글 읽기 범위 밖(본인 글만·소유역할) — 서버 오류(500)가 아니라 상세와 같은 403 이다
            return $this->error('auth.scope_denied', 403);
        } catch (ModelNotFoundException $e) {
            throw new PostNotFoundException((int) ($request->get('post_id') ?? $request->get('parent_id') ?? 0));
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.form_meta_failed', 500, $e->getMessage());
        }
    }

    /**
     * 게시글 폼 화면용 데이터를 반환합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse 폼 데이터 응답
     */
    // audit:allow controller-base-request-injection reason: GET 수정 폼 데이터 조회. 경로 파라미터(slug) + 쿼리만 read-only 참조 (검증 불필요)
    public function getFormData(Request $request, string $slug): JsonResponse
    {
        try {
            $board = $this->boardService->getBoardBySlug($slug, checkScope: false);
            if (! $board || ! $board->is_active) {
                throw new BoardNotFoundException($slug);
            }

            // 권한 — 새 글은 글쓰기, 답변은 답변 권한 또는 회원 원글 작성자 예외, 수정은 저장(PUT)과 같은 판정(계획 D4·S12)
            if ($denial = $this->formDenial($request, $slug)) {
                return $denial;
            }

            $formData = [];

            // 수정 모드
            if ($request->filled('post_id') && $request->get('post_id') !== 'undefined' && $request->get('post_id') !== '') {
                $postId = (int) $request->get('post_id');
                $post = $this->postService->getPost($slug, $postId, context: 'user');

                // 지워진 글·블라인드 글은 사용자 경로에서 「없는 글」이다 — 수정·삭제와 같은 404.
                // 수정 폼을 열 수 있으면 화면이 저장을 시도하게 되므로 입구에서 같이 막는다.
                $this->assertPostAvailableForUser($post, $slug);

                // 회원 게시글이고 본인이 아니거나, 관리자도 아닌 경우 권한 에러
                if ($post->user_id && Auth::id() !== $post->user_id) {
                    if (! $this->hasBoardManagePermission($slug)) {
                        return $this->ownershipDenied($request, 'sirsoft-board::messages.posts.modify_permission_denied');
                    }
                }

                // 비밀글 또는 비회원 글의 검증 처리
                // 1. verification_token으로 검증 (권장 - 비밀번호 재전송 불필요)
                // 2. password로 검증 (fallback)
                $token = $this->verificationTokenFrom($request);
                if ($token !== '') {
                    if ($this->verificationTokenMatches($slug, $postId, $token)) {
                        $post->password_verified = true;
                    }
                } elseif ($request->filled('password') && $post->password) {
                    $password = $request->get('password');
                    if (Hash::check($password, $post->password)) {
                        $post->password_verified = true;
                    }
                }

                // 링크는 수정 폼 칸을 채운다 — 원문을 받는 사람에게만(toFormArray 의 본문 판정)
                $post->load('links');

                // 폼용 경량 변환 (abilities/IP/신고 등 불필요한 권한 체크 생략)
                $postResource = new PostResource($post);
                $postData = $postResource->toEditFormArray($request);

                $formData = [
                    'id' => $postData['id'] ?? null,
                    'title' => $postData['title'] ?? '',
                    'content' => $postData['content'] ?? '',
                    'content_mode' => $postData['content_mode'] ?? 'text',
                    'category' => $postData['category'] ?? null,
                    'is_notice' => $postData['is_notice'] ?? false,
                    'is_secret' => $postData['is_secret'] ?? false,
                    'parent_id' => $postData['parent_id'] ?? null,
                    'attachments' => $postData['attachments'] ?? [],
                    // 링크 — 수정 본문이 id 를 실어 되돌려 보내 같은 링크의 클릭 수를 지킨다(S16)
                    'links' => $postData['links'] ?? [],
                    // 글 추가 항목의 저장값과, 본인 확인을 마친 비회원의 작성자 항목 저장값(그 밖의 사람이면 null)
                    'post_field_values' => $postData['post_field_values'],
                    'guest_field_values' => $postData['guest_field_values'],
                    // 비회원 글 수정 시 verification_token 유지 (PUT 요청에 필요)
                    'verification_token' => $this->verificationTokenFrom($request),
                ];
            }
            // 답변글 모드
            elseif ($request->filled('parent_id') && $request->get('parent_id') !== 'undefined' && $request->get('parent_id') !== '') {
                $parentId = (int) $request->get('parent_id');

                if (! $board->use_reply) {
                    return $this->error('sirsoft-board::validation.post.reply_not_allowed', 403);
                }
                // 읽기 범위는 위 권한 판정이 이미 봤다 — 자기 글 묶음 안의 남의 답변은 범위 밖이어도 열린다
                $parentPost = $this->postService->getPost($slug, $parentId, context: 'user', checkScope: false);

                // 블라인드/삭제된 부모글에는 답글 폼 진입 자체를 차단
                $this->assertParentReplyable($parentPost, $parentId);

                // 공지·깊이 한도도 저장 검증과 같게 폼 진입에서 막는다(결함 ④)
                if ($reason = ParentPostValidationRule::replyBlockReason($board, $parentPost)) {
                    return $this->error($reason, 403);
                }

                // 기본 양식을 본문에 미리 깐다 — 새 글과 답변글 모두 적용한다
                $default = app(PostTemplateService::class)->defaultContentFor($board);

                // 원글을 목록에서 볼 수 없는 회원에게는 제목과 분류를 채우지 않는다
                $titleVisible = $this->canSeeReplyParentTitle($parentPost);

                $formData = [
                    'title' => $titleVisible ? 'Re: '.$parentPost->title : 'Re:',
                    'content' => $default['content'],
                    'content_mode' => $default['content_mode'],
                    'category' => $titleVisible ? $parentPost->category : null,
                    'is_notice' => false,
                    'is_secret' => $parentPost->is_secret ?? false,
                    'parent_id' => $parentId,
                ];
            }
            // 생성 모드
            else {
                $default = app(PostTemplateService::class)->defaultContentFor($board);

                $formData = [
                    'title' => '',
                    'content' => $default['content'],
                    'content_mode' => $default['content_mode'],
                    'category' => null,
                    'is_notice' => false,
                    'is_secret' => $board->secret_mode->value === 'always',
                    'parent_id' => null,
                ];
            }

            // 글쓰기 양식 드롭다운에 쓸 목록 — 「회원이 양식을 골라 부를 수 있음」을 켠 게시판에서만
            // 활성 양식 전량을 싣고, 꺼진 게시판에는 빈 배열이다(기본 양식은 이미 content 에 들어 있다).
            // 꺼 둔 게시판의 양식 글자가 사용자 응답으로 새지 않게 한다. 수정 모드에는 싣지 않는다 —
            // 쓰던 글을 양식으로 덮지 않는다(화면도 드롭다운을 숨긴다).
            $formData['post_templates'] = $this->userPostTemplates($board, isEditMode: isset($formData['id']));

            // HTML 사용 권한이 없으면 글자 편집기로 내린다(D5·D6) — html 양식·기존 html 글을 태그를 뗀 글자로 바꿔 깐다.
            // 수정 모드의 html 글이면 화면이 경고 띠를 그리도록 html_downgraded 를 싣는다. 저장하면 text 글이 된다
            if (! $this->canUseHtml($slug)) {
                $formData = PostBodyHtml::downgradeFormData($formData);
            }

            return $this->success('sirsoft-board::messages.posts.form_data_retrieved', $formData);
        } catch (AccessDeniedHttpException $e) {
            // 글 읽기 범위 밖(본인 글만·소유역할) — 서버 오류(500)가 아니라 상세와 같은 403 이다
            return $this->error('auth.scope_denied', 403);
        } catch (ModelNotFoundException $e) {
            throw new PostNotFoundException((int) ($request->get('post_id') ?? $request->get('parent_id') ?? 0));
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.form_data_failed', 500, $e->getMessage());
        }
    }

    /**
     * 글쓰기 폼(폼 데이터·폼 메타)의 권한을 판정하고, 막히면 거부 응답을 돌려줍니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse|null 거부 응답, 통과하면 null
     */
    private function formDenial(Request $request, string $slug): ?JsonResponse
    {
        $postId = $request->get('post_id');

        if ($request->filled('post_id') && (int) $postId > 0) {
            return $this->modifyDenial($slug, (int) $postId);
        }

        return $this->writeOrReplyDenial($slug, $request->filled('post_id') ? null : $request->get('parent_id'));
    }

    /**
     * 사용자 글쓰기 응답에 실을 양식 목록을 반환합니다.
     *
     * 「회원 양식 고르기」 설정은 회원에게 거는 값이다. 운영자(그 게시판의 관리 권한자)는 관리자 글쓰기와 같이
     * 설정과 무관하게 사용 중인 양식을 전량 받는다 — 화면은 이 목록이 있을 때만 고르기 칸을 그린다.
     *
     * @param  Board  $board  게시판
     * @param  bool  $isEditMode  수정 모드인지 (수정 모드는 빈 배열 — 쓰던 글을 양식으로 덮지 않는다)
     * @return array<int, array<string, mixed>> 양식 목록
     */
    private function userPostTemplates(Board $board, bool $isEditMode): array
    {
        if ($isEditMode) {
            return [];
        }

        if (! $board->allow_post_template_choice && ! $this->hasBoardManagePermission($board->slug)) {
            return [];
        }

        return app(PostTemplateService::class)
            ->listFor($board, onlyActive: true)
            ->map(fn ($template) => (new PostTemplateResource($template))->toUserArray())
            ->values()
            ->all();
    }

    /**
     * 부모 게시글이 답글 작성 가능한 상태인지 검증합니다.
     *
     * 블라인드/삭제된 부모글에는 답글 폼 진입 단계에서 차단하여,
     * 부모글 원문(제목/본문)이 답글 폼에 노출되지 않도록 합니다.
     * 차단은 PostNotFoundException(404)으로 처리하여 부모글의 존재 자체를 숨깁니다.
     * (제출 단계 차단은 ParentPostValidationRule 이 별도로 수행)
     *
     * 부모글이 비밀글이면 열람 권한이 있는 요청만, 부모의 비밀 조상이 있으면 그 조상을 모두 열 수 있는
     * 요청만 통과합니다(SecretContentGate::canWriteReply).
     * 답글 폼은 부모 원문을 함께 싣기 때문에, 폼 진입이 곧 비밀글 읽기가 되던 결함(KVE-2026-2375)을
     * 막습니다. 제출 단계 ParentPostValidationRule 과 같은 판정입니다.
     *
     * @param  Post  $parentPost  부모 게시글 모델
     * @param  int  $parentId  부모 게시글 ID (예외 메시지용)
     * @return void 반환값 없음
     *
     * @throws PostNotFoundException 부모글이 블라인드/삭제 상태이거나, 열람할 수 없는 비밀글인 경우
     */
    private function assertParentReplyable(Post $parentPost, int $parentId): void
    {
        if ($parentPost->status === PostStatus::Blinded
            || $parentPost->status === PostStatus::Deleted
            || $parentPost->deleted_at !== null) {
            throw new PostNotFoundException($parentId);
        }

        // 답변은 앵커가 되어 조상 경로를 열므로, 부모의 모든 비밀 조상을 지금 열 수 있어야 한다
        // (canWriteChild 에 더한 경로 규칙 권한 상승 차단 — 제출 단계 ParentPostValidationRule 과 같은 판정).
        if (! app(SecretContentGate::class)->canWriteReply($parentPost)) {
            throw new PostNotFoundException($parentId);
        }
    }

    /**
     * 답글의 부모 게시글이 블라인드/삭제 상태인지 확인합니다.
     *
     * 답글 수정 폼에서 부모 원문 노출을 차단할지 판단하는 데 사용합니다.
     * parent 관계가 로드되지 않았거나 부모가 없으면 false 를 반환합니다.
     *
     * @param  Post  $post  답글 게시글 모델
     * @return bool 부모가 블라인드/삭제 상태인지 여부
     */
    private function isParentBlindedOrDeleted(Post $post): bool
    {
        $parent = $post->parent;

        if (! $parent) {
            return false;
        }

        return $parent->status === PostStatus::Blinded
            || $parent->status === PostStatus::Deleted
            || $parent->deleted_at !== null;
    }

    /**
     * 게시글 수정/삭제 권한을 확인합니다.
     *
     * 다음 조건 중 하나라도 만족하면 수정/삭제 가능:
     * - 작성자 본인 (로그인 사용자의 user_id 일치)
     * - 비회원 게시글인 경우 비밀번호 확인
     * - 게시판 관리자 (admin.manage 또는 사용자 페이지 manager 권한)
     * - 시스템 관리자 (Super Admin 역할)
     *
     * @param  Post  $post  게시글 모델
     * @param  Request  $request  HTTP 요청
     * @param  string  $action  댓글 수 잠금 판정에 쓸 동작 (modify|delete|attach)
     * @return bool 수정/삭제 가능 여부
     */
    private function canModifyPost($post, Request $request, string $action = PostModifyGate::ACTION_MODIFY): bool
    {
        // 판정은 첨부 업로드(`post_id`)와 같은 곳에 둔다 — 상태를 바꾸는 수정·삭제라 검증 토큰을 소비한다.
        // 댓글 수 잠금에 걸리면 false 가 아니라 PostCommentLockedException 이 올라온다(422 와 403 구분).
        return app(PostModifyGate::class)->allows($post, $request, consume: true, action: $action);
    }

    // =========================================================================
    // Verification Token 헬퍼 메서드
    // =========================================================================

    /**
     * 요청에서 게시글 검증 토큰을 꺼냅니다.
     *
     * 헤더를 먼저 본다 — 자격증명이 주소에 실리면 웹서버 접근 기록과 Referer 에 남는다.
     * 폼 조회(GET)는 헤더로만 보내도록 바꿨지만, 저장·삭제는 이미 본문으로 보내고 있고
     * 외부에서 그 형태로 호출하는 쪽이 있을 수 있어 기존 경로도 계속 받는다.
     *
     * @param  Request  $request  HTTP 요청
     * @return string 검증 토큰 (없으면 빈 문자열)
     */
    private function verificationTokenFrom(Request $request): string
    {
        return app(PostModifyGate::class)->verificationTokenFrom($request);
    }

    /**
     * verification_token 이 유효한지 확인만 합니다 (소비하지 않음).
     *
     * 수정 화면은 「비밀번호 확인 → 폼 조회 → 저장」 순으로 같은 토큰을 여러 번 제시한다.
     * 폼 조회가 토큰을 써 버리면 저장 시점에 남지 않아, 비밀번호를 정확히 넣고 본문까지 본
     * 사용자가 「수정 권한이 없습니다」로 거부된다 — 토큰을 다시 받을 방법이 화면에 없어
     * 그 글은 수정 자체가 불가능해진다. 그래서 읽기는 이 확인만 쓴다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @param  string  $token  검증 토큰
     * @return bool 토큰 유효 여부
     */
    private function verificationTokenMatches(string $slug, int $postId, string $token): bool
    {
        return $this->postService->hasValidDeleteVerifyToken($slug, $postId, $token);
    }

    // =========================================================================
    // 사용자 공개 게시글 조회 메서드 (공개 프로필용)
    // =========================================================================

    /**
     * 특정 사용자의 공개 게시글 목록을 조회합니다.
     *
     * 게시판 슬러그 없이 모든 게시판에서 해당 사용자의 공개 게시글을 조회합니다.
     * 비밀글은 제외됩니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  User  $user  사용자 모델 (Route Model Binding, uuid 기반)
     * @return JsonResponse 게시글 목록 (페이지네이션)
     */
    // audit:allow controller-base-request-injection reason: GET 사용자별 글 목록. per_page/sort 페이징 파라미터만 input()으로 읽음 (검증 불필요)
    public function userPosts(Request $request, User $user): JsonResponse
    {
        if ($denied = $this->denyPrivateProfile($request, $user)) {
            return $denied;
        }

        try {
            $perPage = (int) $request->input('per_page', 20);
            $perPage = min(max($perPage, 1), 100);

            $filters = [
                'sort' => $request->input('sort', 'latest'),
            ];

            $result = $this->postService->getUserPublicPosts($user->id, $filters, $perPage);

            return $this->success('sirsoft-board::messages.posts.fetch_success', $result);
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.fetch_failed', 500, $e->getMessage());
        }
    }

    /**
     * 특정 사용자의 게시글/댓글 통계를 조회합니다.
     *
     * 공개 프로필 페이지에서 사용됩니다.
     * status=published인 게시글/댓글만 카운트합니다.
     *
     * @param  UserPostsStatsRequest  $request  HTTP 요청 (토큰이 있으면 보는 사람)
     * @param  User  $user  사용자 모델 (Route Model Binding, uuid 기반)
     * @return JsonResponse 통계 정보
     */
    public function userPostsStats(UserPostsStatsRequest $request, User $user): JsonResponse
    {
        if ($denied = $this->denyPrivateProfile($request, $user)) {
            return $denied;
        }

        try {
            $stats = $this->postService->getUserPublicStats($user->id);

            return $this->success('common.success', $stats);
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.fetch_failed', 500, $e->getMessage());
        }
    }

    /**
     * 회원이 프로필을 비공개로 골랐고 보는 사람이 본인이 아니면 403 응답을 반환합니다 (코어 7.2.2).
     *
     * 작성 글 모아보기와 통계는 공개 프로필의 일부라 같은 공개 여부를 따른다. 404 로 돌려주면 「회원 없음」과
     * 섞이므로 403 과 코드 `profile_private` 로 구분한다. 관리자도 공개 화면에서는 남과 같이 본다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  User  $user  대상 회원
     * @return JsonResponse|null 막으면 403 응답, 통과면 null
     */
    private function denyPrivateProfile(Request $request, User $user): ?JsonResponse
    {
        $viewer = $request->user();

        if ($user->isProfileVisibleTo($viewer instanceof User ? $viewer : null)) {
            return null;
        }

        return $this->error('sirsoft-board::messages.users.profile_private', 403, ['code' => 'profile_private']);
    }

    /**
     * 댓글 페이지네이션 요청 여부와 값을 해석합니다.
     *
     * `comment_page` 또는 `comment_per_page` 중 하나라도 오면 페이지네이션 경로를 씁니다.
     * 상한은 페이지네이션 공통 상한(max_page)과 한 페이지 100건을 따릅니다.
     *
     * @param  Request  $request  HTTP 요청
     * @return array{page: int, per_page: int}|null 페이지 정보 (미요청 시 null)
     */
    private function resolveCommentPage(Request $request): ?array
    {
        if (! $request->has('comment_page') && ! $request->has('comment_per_page')) {
            return null;
        }

        $page = max(1, (int) $request->input('comment_page', 1));
        $maxPage = PaginationLimits::maxPage('board.comments');

        if ($maxPage !== null) {
            $page = min($page, $maxPage);
        }

        $perPage = (int) $request->input('comment_per_page', 20);
        $perPage = max(1, min($perPage, 100));

        return ['page' => $page, 'per_page' => $perPage];
    }

    /**
     * 게시글에 댓글 목록과 그 메타를 적재합니다.
     *
     * 상세 조회와 비밀번호 검증이 같은 응답 스키마를 약속하므로(문서: "GET 상세와 동일
     * 스키마") 적재 규칙을 한 곳에 둔다. 검증 응답에서 이 적재가 빠지면 화면이 그 응답으로
     * 게시글 데이터소스를 통째로 교체하는 순간 댓글 목록이 사라지는데, 댓글 수는 집계
     * 컬럼이라 그대로 남아 "댓글 N" 아래가 비어 보인다 — 오류도 경고도 남지 않는다.
     *
     * @param  Request  $request  HTTP 요청 (del_cmt / comment_page 파라미터 해석)
     * @param  Post  $post  대상 게시글 (comments 관계와 메타가 이 인스턴스에 설정된다)
     * @param  Board  $board  이미 조회한 게시판 (재조회 방지)
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @return void 반환값 없음
     */
    private function attachComments(Request $request, Post $post, Board $board, string $slug, int $id): void
    {
        // 댓글 열람 권한(comments.read)이 없으면 댓글을 싣지 않는다 — 화면은 can_read_comments 로 가렸지만 응답에는
        // 원문이 그대로 실렸다. 전량·comment_page 두 경로 모두 여기서 막는다.
        if (! $this->checkBoardPermission($slug, 'comments.read', PermissionType::User)) {
            $post->setRelation('comments', new Collection);

            return;
        }

        // 못 보는 비밀글이면 댓글도 싣지 않는다 — 본문만 가리면 누가 언제 댓글을 달았는지가 응답에 남는다.
        // 댓글 목록 API 와 같은 규칙이고, 비밀번호로 연 요청은 이 자리 전에 열람 허가가 걸려 통과한다.
        if ($post->is_secret && ! PostResource::canViewSecretForPost($post, $request)) {
            $post->setRelation('comments', new Collection);

            return;
        }

        // manager 권한 체크 (삭제 게시글/댓글 포함 여부 결정)
        $canViewDeleted = $this->checkBoardPermission($slug, 'manager', PermissionType::User);

        // 댓글 로드 (게시판 comment_order 설정 적용, manager 권한 + 토글 ON 시 삭제 댓글 포함)
        $withTrashedComments = $canViewDeleted && $request->boolean('del_cmt');

        // comment_page 가 오면 원댓글 기준 페이지네이션 경로를 쓴다. 댓글이 상한을 넘는
        // 글에서도 뒤쪽 댓글에 도달할 수 있어야 하기 때문이다. 파라미터가 없으면
        // 종전대로 상한까지 전량을 싣는다(기존 화면 응답 형태 불변).
        $commentPage = $this->resolveCommentPage($request);
        $commentPagination = null;

        if ($commentPage !== null) {
            $paginated = $this->commentService->paginateCommentsByPostId(
                $slug,
                $id,
                perPage: $commentPage['per_page'],
                page: $commentPage['page'],
                context: 'user',
                withTrashed: $withTrashedComments,
                boardId: $board->id,
                board: $board,
            );

            $comments = $paginated->getCollection();
            $commentPagination = [
                'current_page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'last_page' => $paginated->lastPage(),
                'has_more_pages' => $paginated->hasMorePages(),
                'total_relation' => $paginated->totalRelation()->value,
                'total_is_exact' => $paginated->totalRelation()->isExact(),
                'result_cap' => $paginated->resultCap(),
            ];
        } else {
            $comments = $this->commentService->getCommentsByPostId($slug, $id, context: 'user', withTrashed: $withTrashedComments, boardId: $board->id, board: $board);
        }

        // 신고 여부 일괄 조회 (N+1 방지: 댓글별 개별 쿼리 → 1회 일괄 쿼리)
        $user = $request->user();
        if ($user) {
            $commentIds = $comments->pluck('id')->all();
            $reportedCommentIds = $this->reportService
                ->getReportedTargetIds($user->id, $board->id, 'comment', $commentIds);

            // 내 댓글 반응도 같은 이유로 일괄 조회한다 (댓글 수와 무관하게 쿼리 1회).
            $myCommentReactions = $this->reactionService
                ->getUserReactionTypeIdsByTargets($user->id, ReactionService::TARGET_COMMENT, $commentIds);

            foreach ($comments as $comment) {
                $comment->is_already_reported_preloaded = in_array($comment->id, $reportedCommentIds);
                // 정당한 null("반응 없음")과 "프리로드 안 됨"을 구분하려면 키 자체가 있어야 한다.
                $comment->my_reaction_type_id_preloaded = $myCommentReactions[$comment->id] ?? null;
                $comment->setRelation('post', $post);
            }
        } else {
            // 비로그인: 신고·반응 불가이므로 모두 false/null
            foreach ($comments as $comment) {
                $comment->is_already_reported_preloaded = false;
                $comment->my_reaction_type_id_preloaded = null;
                $comment->setRelation('post', $post);
            }
        }

        // 비밀 대댓글 판정에 쓰는 부모 댓글 작성자 — 댓글마다 조회하지 않게 목록에서 미리 싣는다
        SecretContentGate::preloadParentCommentOwners($comments);

        // 정렬된 댓글을 post에 설정
        $post->setRelation('comments', $comments);

        // 댓글 목록은 상한에서 끊길 수 있다. 끊겼다면 그 사실을 화면에 알린다 —
        // 조용히 잘라내면 사용자에게는 "댓글이 그만큼뿐" 으로 보인다.
        // 상한 이하면 이미 전량을 받았으므로 세는 쿼리를 추가하지 않는다.
        $commentCap = PaginationLimits::resultCap('board.comments');

        if ($commentPagination !== null) {
            // 페이지네이션 경로는 잘림 여부를 페이지 메타가 그대로 알린다.
            $post->comments_pagination = $commentPagination;
            $post->comments_total = $commentPagination['total'];
            $post->comments_total_is_exact = $commentPagination['total_is_exact'];
        } elseif ($commentCap !== null && $comments->count() >= $commentCap) {
            $commentTotal = $this->commentService->countCommentsByPostId(
                $slug,
                $id,
                $withTrashedComments,
                $board->id
            );

            $post->comments_truncated = true;
            $post->comments_total = $commentTotal->total;
            $post->comments_total_is_exact = $commentTotal->totalRelation()->isExact();
        }

    }
}
