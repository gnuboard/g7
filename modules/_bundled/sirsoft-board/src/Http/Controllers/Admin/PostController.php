<?php

namespace Modules\Sirsoft\Board\Http\Controllers\Admin;

use App\Exceptions\ContentMediaLimitExceededException;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Board\Exceptions\AttachmentLimitExceededException;
use Modules\Sirsoft\Board\Exceptions\BoardNotFoundException;
use Modules\Sirsoft\Board\Exceptions\DeletedContentBlindException;
use Modules\Sirsoft\Board\Exceptions\PostHasRepliesException;
use Modules\Sirsoft\Board\Exceptions\PostNotFoundException;
use Modules\Sirsoft\Board\Fields\GuestAuthorFields;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Http\Requests\Admin\BulkPostActionRequest;
use Modules\Sirsoft\Board\Http\Requests\Admin\PostFormDataRequest;
use Modules\Sirsoft\Board\Http\Requests\Admin\PostFormMetaRequest;
use Modules\Sirsoft\Board\Http\Requests\Admin\PostIndexRequest;
use Modules\Sirsoft\Board\Http\Requests\BlindPostRequest;
use Modules\Sirsoft\Board\Http\Requests\RestorePostRequest;
use Modules\Sirsoft\Board\Http\Requests\StorePostRequest;
use Modules\Sirsoft\Board\Http\Requests\UpdatePostRequest;
use Modules\Sirsoft\Board\Http\Resources\BoardResource;
use Modules\Sirsoft\Board\Http\Resources\PostCollection;
use Modules\Sirsoft\Board\Http\Resources\PostResource;
use Modules\Sirsoft\Board\Http\Resources\PostTemplateResource;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Rules\ParentPostValidationRule;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Services\PostContentMediaService;
use Modules\Sirsoft\Board\Services\PostRelocationService;
use Modules\Sirsoft\Board\Services\PostService;
use Modules\Sirsoft\Board\Services\PostTemplateService;
use Modules\Sirsoft\Board\Services\ReactionService;
use Modules\Sirsoft\Board\Services\ReportService;
use Modules\Sirsoft\Board\Support\PostBodyHtml;
use Modules\Sirsoft\Board\Support\PostModifyGate;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 관리자용 게시글 관리 컨트롤러
 *
 * 게시판 게시글의 조회, 생성, 수정, 삭제, 블라인드 처리 등 관리자 전용 기능을 제공합니다.
 */
class PostController extends AdminBaseController
{
    use ChecksBoardPermission;

    /**
     * PostController 생성자
     *
     * @param  PostService  $postService  게시글 서비스
     * @param  BoardService  $boardService  게시판 서비스
     * @param  ReportService  $reportService  신고 서비스
     * @param  PostContentMediaService  $contentMediaService  본문 미디어 서비스 (폼 메타의 업로드 계약)
     * @param  ReactionService  $reactionService  반응 서비스 (내 댓글 반응 일괄 조회)
     */
    public function __construct(
        private PostService $postService,
        private BoardService $boardService,
        private ReportService $reportService,
        private PostContentMediaService $contentMediaService,
        private ReactionService $reactionService
    ) {
        parent::__construct();
    }

    /**
     * 게시글 목록을 조회합니다.
     *
     * @param  PostIndexRequest  $request  검증된 목록 조회 요청
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse 게시글 목록 응답
     */
    public function index(PostIndexRequest $request, string $slug): JsonResponse
    {
        // 권한은 라우트 미들웨어에서 체크됨 (sirsoft-board.{slug}.admin.posts.read)
        try {
            // 게시판 조회
            $board = $this->boardService->getBoardBySlug($slug);
            if (! $board) {
                throw new BoardNotFoundException($slug);
            }

            // 목록 조회 파라미터 빌드 (필터 + perPage, 게시판 설정 적용)
            $listParams = $this->postService->buildListParams($request->all(), [
                'context' => 'admin',
                'board' => $board,
            ]);

            // 삭제된 게시글 포함 여부 (admin.manage 또는 admin.control 권한)
            $canViewDeleted = $this->checkBoardPermission($slug, 'admin.manage');

            // 게시글 목록 조회 (simplePaginate — COUNT 쿼리 제거)
            $posts = $this->postService->getPosts($slug, $listParams['filters'], $listParams['perPage'], withTrashed: $canViewDeleted, board: $board);

            // board 관계 수동 주입 (목록 Repository는 board를 eager load하지 않음) — 사용자 목록과 같다.
            // 빠지면 PostResource 가 반응 설정을 읽지 못해 reaction_total 을 싣지 않고, 화면의 「반응」 열이
            // 반응이 있는 글에서도 늘 0 이 된다. New 배지(is_new)도 이 관계로 게시판의 신규 게시글 표시 기간을 읽어,
            // 빠지면 늘 24시간 기본값으로 판정한다. 이미 조회한 단일 $board 를 공유 주입하므로 게시판 조회는 늘지 않고,
            // 행마다 쓰는 활성 반응 유형은 PostResource 가 요청 안에서 한 번만 조회한다.
            foreach ($posts as $post) {
                $post->setRelation('board', $board);
            }

            // 일반 게시글 총 건수는 캐시에서 조회 (simplePaginate는 total 미제공)
            $totalNormalPosts = $this->postService->getCachedNormalPostCount($slug, $board->id, $listParams['filters'], $canViewDeleted, 'admin');

            // PostCollection 구성
            $collection = new PostCollection($posts);
            $collection->setTotalNormalPosts($totalNormalPosts);
            $collection->setOrderDirection($listParams['filters']['order_direction']);

            // BoardResource로 boardInfo 생성
            $boardResource = new BoardResource($board);

            return $this->success(
                'sirsoft-board::messages.posts.fetch_success',
                $collection->withBoardInfo($boardResource->toBoardInfoForAdmin())
            );
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            throw $e;
        } catch (AccessDeniedHttpException $e) {
            // 게시판 조회 범위(본인만·역할) 밖 — 서버 오류가 아니라 권한 거부다
            return $this->error('auth.scope_denied', 403);
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.fetch_failed', 500, $e->getMessage());
        }
    }

    /**
     * 게시글 상세 정보를 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  string|int  $id  게시글 ID
     * @return JsonResponse 게시글 상세 정보 응답
     */
    public function show(string $slug, string|int $id): JsonResponse
    {
        // 권한은 라우트 미들웨어에서 체크됨 (sirsoft-board.{slug}.admin.posts.read)
        // 문자열로 전달된 ID를 정수로 변환
        $id = (int) $id;

        try {
            // 게시글 조회 (상태 확인을 위해 먼저 조회)
            $post = $this->postService->getPost($slug, $id);

            // 삭제된 게시글은 admin.manage 권한 필요
            if ($post->deleted_at !== null) {
                if (! $this->checkBoardPermission($slug, 'admin.manage')) {
                    return $this->error('sirsoft-board::messages.posts.deleted_post_access_denied', 403);
                }
            }

            // 삭제된 게시글 포함 여부 판단
            $canViewDeleted = $this->checkBoardPermission($slug, 'admin.manage')
                || $this->checkBoardPermission($slug, 'admin.control');

            // 상세 정보 로드 (조회수 증가, 댓글 로드, 이전/다음 게시글 조회)
            $post = $this->postService->loadPostDetail($slug, $id, $canViewDeleted);

            // 댓글 신고 여부 일괄 사전 로드 (N+1 방지: 댓글별 개별 쿼리 → 1회 일괄 쿼리)
            $user = Auth::user();
            if ($user && $post->relationLoaded('comments')) {
                $comments = $post->comments;
                $board = $post->board;
                $commentIds = $comments->pluck('id')->all();
                $reportedCommentIds = ! empty($commentIds)
                    ? $this->reportService->getReportedTargetIds($user->id, $board->id, 'comment', $commentIds)
                    : [];

                // 내 댓글 반응 일괄 조회 (댓글 수와 무관하게 쿼리 1회 — 프리로드 키가 없으면
                // Resource 가 댓글마다 개별 조회로 조용히 퇴화한다).
                $myCommentReactions = ! empty($commentIds)
                    ? $this->reactionService
                        ->getUserReactionTypeIdsByTargets($user->id, ReactionService::TARGET_COMMENT, $commentIds)
                    : [];

                foreach ($comments as $comment) {
                    $comment->is_already_reported_preloaded = in_array($comment->id, $reportedCommentIds);
                    $comment->my_reaction_type_id_preloaded = $myCommentReactions[$comment->id] ?? null;
                }
            }

            // 비회원이 글과 댓글을 쓸 때 낸 항목 값(이메일 등)을 한꺼번에 읽어 둔다 — 리소스는 게시판 관리 권한(admin.manage)이
            // 있을 때만 싣는다(IP 주소와 같은 기준). 댓글마다 따로 읽으면 댓글 수만큼 조회가 늘어난다.
            $guestFields = app(GuestAuthorFields::class);
            $post->guest_field_values_preloaded = $guestFields->valuesFor(collect([$post]))[$post->getKey()] ?? [];
            if ($post->relationLoaded('comments')) {
                $commentValues = $guestFields->valuesFor($post->comments);
                foreach ($post->comments as $comment) {
                    $comment->guest_field_values_preloaded = $commentValues[$comment->getKey()] ?? [];
                }
            }

            return $this->successWithResource(
                'sirsoft-board::messages.posts.fetch_success',
                new PostResource($post)
            );
        } catch (ModelNotFoundException $e) {
            // 다른 게시판으로 옮겨진 글이면 새 주소를 알려 준다 — 화면이 그 주소로 넘어간다
            $moved = app(PostRelocationService::class)->resolveMovedLocation($slug, $id, PostRelocationService::CONTEXT_ADMIN);
            if ($moved !== null) {
                return $this->error('sirsoft-board::messages.posts.error_404', 404, ['redirect_to' => $moved['url']]);
            }

            throw new PostNotFoundException($id);
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            // 404 예외는 그대로 던짐
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.fetch_failed', 500, $e->getMessage());
        }
    }

    /**
     * 게시글을 생성합니다.
     *
     * @param  StorePostRequest  $request  게시글 생성 요청
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse 생성된 게시글 정보 응답
     */
    public function store(StorePostRequest $request, string $slug): JsonResponse
    {
        // 권한은 라우트 미들웨어에서 체크됨 (sirsoft-board.{slug}.admin.posts.write)
        try {
            $validated = $request->validated();

            // 공지 지정은 게시판 관리 권한(admin.manage·manager) 또는 공지 등록 권한(posts.write-notice) 보유자만 —
            // 화면은 체크박스를 잠그지만 본문에 직접 넣으면 공지가 등록됐다. 사용자 경로와 같은 판정(canSetNotice)이다
            if (! empty($validated['is_notice']) && ! $this->canSetNotice($slug)) {
                return $this->forbidden('sirsoft-board::messages.permission.notice_denied');
            }

            // 링크·첨부 설명은 게시판 설정이 켜졌을 때만 받는다 — 관리자 글쓰기(admin.posts.write)는 링크 입력 권한
            // (posts.write-link, 사용자 화면 권한)을 따로 보지 않는다(S3). 첨부 설명은 관리자 첨부 업로드 권한이 있을 때만
            // 받는다 — 첨부를 올리지 못하는 사람은 설명도 바꾸지 못한다(사용자 경로와 같은 기준). 키 정리는 서비스가 한다
            $validated = $this->postService->stripUnavailableLinkInput(
                $validated,
                $this->boardService->getBoardBySlug($slug, checkScope: false),
                canWriteLink: true,
                canWriteDescription: $this->checkBoardPermission($slug, 'admin.attachments.upload'),
            );

            // 작성자 정보 및 IP 주소 자동 설정
            $validated['user_id'] = Auth::id();
            $validated['ip_address'] = $request->ip();

            // 파일은 별도로 전달 (validated에서 제외)
            $files = $request->file('files', []);
            unset($validated['files']);

            // 첨부파일 ID 배열 추출
            $attachmentIds = $validated['attachment_ids'] ?? [];
            unset($validated['attachment_ids']);

            $post = $this->postService->createPost($slug, $validated, $files, $attachmentIds);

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
     * @return JsonResponse 수정된 게시글 정보 응답
     */
    public function update(UpdatePostRequest $request, string $slug, string|int $id): JsonResponse
    {
        // 문자열로 전달된 ID를 정수로 변환
        $id = (int) $id;

        // 게시글 조회 (권한 체크를 위해)
        try {
            $post = $this->postService->getPost($slug, $id);
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        } catch (ModelNotFoundException $e) {
            throw new PostNotFoundException($id);
        }

        // 삭제된 게시글은 admin.manage 권한 필요
        if ($post->deleted_at !== null) {
            if ($response = $this->authorizeOrFail($slug, 'admin.manage')) {
                return $response;
            }
        } else {
            // 일반 게시글: admin.manage (타인 글) 또는 admin.write (본인 글)
            if ($response = $this->authorizePostModification($slug, $post->user_id, $post, PostModifyGate::ACTION_MODIFY)) {
                return $response;
            }
        }

        // 공지 여부를 바꾸는 요청은 공지 지정 권한(canSetNotice — 관리 권한 또는 공지 등록 권한)만 —
        // 같은 값이 다시 오는 평소 저장은 막지 않는다
        if (array_key_exists('is_notice', $request->validated())
            && (bool) $request->validated()['is_notice'] !== (bool) $post->is_notice
            && ! $this->canSetNotice($slug)) {
            return $this->forbidden('sirsoft-board::messages.permission.notice_denied');
        }

        try {
            $validated = $request->validated();

            // 링크·첨부 설명은 게시판 설정이 켜졌을 때만 받는다 — 꺼졌으면 키를 지워 저장된 값을 보존한다(S14).
            // 첨부 설명은 관리자 첨부 업로드 권한이 있을 때만 받는다(없으면 저장된 설명 보존). 키 정리는 서비스가 한다
            $validated = $this->postService->stripUnavailableLinkInput(
                $validated,
                $this->boardService->getBoardBySlug($slug, checkScope: false),
                canWriteLink: true,
                canWriteDescription: $this->checkBoardPermission($slug, 'admin.attachments.upload'),
            );

            // 첨부파일 ID 배열 추출
            $attachmentIds = $validated['attachment_ids'] ?? [];
            unset($validated['attachment_ids']);

            $post = $this->postService->updatePost($slug, $id, $validated, $attachmentIds);

            return $this->successWithResource(
                'sirsoft-board::messages.posts.update_success',
                new PostResource($post)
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
        } catch (ModelNotFoundException $e) {
            throw new PostNotFoundException($id);
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            // 404 예외는 그대로 던짐
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.update_failed', 500, $e->getMessage());
        }
    }

    /**
     * 게시글을 삭제합니다 (소프트 삭제).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  string|int  $id  게시글 ID
     * @return JsonResponse 삭제 결과 응답
     */
    public function destroy(string $slug, string|int $id): JsonResponse
    {
        // 문자열로 전달된 ID를 정수로 변환
        $id = (int) $id;

        // 게시글 조회 (권한 체크를 위해)
        try {
            $post = $this->postService->getPost($slug, $id);
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        } catch (ModelNotFoundException $e) {
            throw new PostNotFoundException($id);
        }

        // 이미 삭제된 게시글은 admin.manage 권한 필요
        if ($post->deleted_at !== null) {
            if ($response = $this->authorizeOrFail($slug, 'admin.manage')) {
                return $response;
            }
        } else {
            // 일반 게시글: admin.manage (타인 글) 또는 admin.write (본인 글)
            if ($response = $this->authorizePostModification($slug, $post->user_id, $post, PostModifyGate::ACTION_DELETE)) {
                return $response;
            }
        }

        try {
            $deletedPost = $this->postService->deletePost($slug, $id, 'admin');

            return $this->successWithResource(
                'sirsoft-board::messages.posts.delete_success',
                new PostResource($deletedPost)
            );
        } catch (PostHasRepliesException $e) {
            // 답글 삭제 정책(block): 살아있는 답글이 있어 삭제 거부 — 입력(대상 선택) 문제이므로 422
            return $this->error($e->getMessageKey(), 422);
        } catch (ModelNotFoundException $e) {
            throw new PostNotFoundException($id);
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            // 404 예외는 그대로 던짐
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.delete_failed', 500, $e->getMessage());
        }
    }

    /**
     * 게시글을 블라인드 처리합니다.
     *
     * @param  BlindPostRequest  $request  블라인드 처리 요청
     * @param  string  $slug  게시판 슬러그
     * @param  string|int  $id  게시글 ID
     * @return JsonResponse 블라인드 처리된 게시글 정보 응답
     */
    public function blind(BlindPostRequest $request, string $slug, string|int $id): JsonResponse
    {
        // 권한은 라우트 미들웨어에서 체크됨 (sirsoft-board.{slug}.admin.manage)
        // 문자열로 전달된 ID를 정수로 변환
        $id = (int) $id;

        try {
            $validated = $request->validated();
            $reason = $validated['reason'] ?? '';

            $post = $this->postService->blindPost($slug, $id, $reason);

            return $this->successWithResource(
                'sirsoft-board::messages.posts.blind_success',
                new PostResource($post)
            );
        } catch (DeletedContentBlindException $e) {
            // 삭제된 글 — 블라인드하면 삭제가 풀린다. 지금 상태와 충돌하므로 409, 먼저 복구하라고 안내한다
            return $this->error($e->getMessageKey(), 409);
        } catch (ModelNotFoundException $e) {
            throw new PostNotFoundException($id);
        } catch (AccessDeniedHttpException $e) {
            // 게시판 관리 권한의 게시판 스코프 밖 — \Exception 이 삼켜 500 이 되지 않게 먼저 받는다
            return $this->error('auth.scope_denied', 403);
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            // 404 예외는 그대로 던짐
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.blind_failed', 500, $e->getMessage());
        }
    }

    /**
     * 블라인드 처리된 게시글을 복원합니다.
     *
     * @param  RestorePostRequest  $request  복원 요청
     * @param  string  $slug  게시판 슬러그
     * @param  string|int  $id  게시글 ID
     * @return JsonResponse 복원된 게시글 정보 응답
     */
    public function restore(RestorePostRequest $request, string $slug, string|int $id): JsonResponse
    {
        // 권한은 라우트 미들웨어에서 체크됨 (sirsoft-board.{slug}.admin.manage)
        // 문자열로 전달된 ID를 정수로 변환
        $id = (int) $id;

        try {
            $validated = $request->validated();
            $reason = $validated['reason'] ?? null;

            $post = $this->postService->restorePost($slug, $id, $reason);

            return $this->successWithResource(
                'sirsoft-board::messages.posts.restore_success',
                new PostResource($post)
            );
        } catch (ModelNotFoundException $e) {
            throw new PostNotFoundException($id);
        } catch (AccessDeniedHttpException $e) {
            // 게시판 관리 권한의 게시판 스코프 밖 — \Exception 이 삼켜 500 이 되지 않게 먼저 받는다
            return $this->error('auth.scope_denied', 403);
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            // 404 예외는 그대로 던짐
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.restore_failed', 500, $e->getMessage());
        }
    }

    /**
     * 게시글 폼 입력용 데이터를 반환합니다. (API 전송용)
     *
     * 생성/수정/답변글 작성 모드에 따라 적절한 폼 데이터를 반환합니다.
     * - 생성 모드: 빈 폼 데이터
     * - 수정 모드: 기존 게시글 데이터
     * - 답변글 모드: 기본값이 설정된 폼 데이터
     *
     * @param  PostFormDataRequest  $request  검증된 폼 데이터 요청
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse 폼 입력 데이터 응답
     */
    public function getFormData(PostFormDataRequest $request, string $slug): JsonResponse
    {
        // 권한은 라우트 미들웨어에서 체크됨 (sirsoft-board.{slug}.admin.posts.write)
        try {
            // 게시판 정보 조회
            $board = $this->boardService->getBoardBySlug($slug);
            if (! $board) {
                throw new BoardNotFoundException($slug);
            }

            $formData = [];

            // 수정 모드: post_id가 있으면 기존 게시글 데이터 로드
            if ($request->filled('post_id')) {
                $postId = (int) $request->get('post_id');
                $post = $this->postService->getPost($slug, $postId);
                // 링크는 수정 폼 칸을 채운다 (관리자 폼은 원문을 받는 경로 — toFormArray 의 관리 권한 판정)
                $post->load('links');

                $postResource = new PostResource($post);
                $postData = $postResource->toArray($request);
                $formArray = $postResource->toFormArray($request);
                $formLinks = $formArray['links'] ?? [];

                // form에 필요한 필드만 추출 (API 전송용)
                $formData = [
                    'id' => $postData['id'] ?? null,
                    'title' => $postData['title'] ?? '',
                    'content' => $postData['content'] ?? '',
                    'content_mode' => $postData['content_mode'] ?? 'text',
                    'category' => $postData['category'] ?? null,
                    'is_notice' => $postData['is_notice'] ?? false,
                    'is_secret' => $postData['is_secret'] ?? false,
                    'parent_id' => $postData['parent_id'] ?? null,
                    // 링크 — 수정 본문이 id 를 실어 되돌려 보내 같은 링크의 클릭 수를 지킨다(S16)
                    'links' => $formLinks,
                    // 글 추가 항목의 저장값 (항목 키 => 원값)
                    'post_field_values' => $formArray['post_field_values'],
                ];
            }
            // 답변글 모드: parent_id가 있으면 기본값 설정
            elseif ($request->filled('parent_id')) {
                // 답글 기능이 비활성화된 경우 접근 차단
                if (! $board->use_reply) {
                    return $this->error('sirsoft-board::validation.post.reply_not_allowed', 404);
                }

                $parentId = (int) $request->get('parent_id');
                $parentPost = $this->postService->getPost($slug, $parentId);

                // 저장 검증(ParentPostValidationRule)과 같은 판정으로 폼 진입을 막는다 — 블라인드·삭제·비밀 조상·공지·깊이(결함 ④)
                if ($reason = ParentPostValidationRule::replyBlockReason($board, $parentPost)) {
                    return $this->error($reason, 403);
                }

                // 답변글 기본값 설정 — 기본 양식을 본문에 미리 깐다
                $default = app(PostTemplateService::class)->defaultContentFor($board);

                $formData = [
                    'title' => 'Re: '.$parentPost->title,
                    'content' => $default['content'],
                    'content_mode' => $default['content_mode'],
                    'category' => $parentPost->category ?? null,
                    'is_notice' => false,
                    'is_secret' => $parentPost->is_secret ?? false,
                    'parent_id' => $parentId,
                ];
            }
            // 생성 모드: 빈 폼 데이터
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

            // 양식 고르기는 **관리자에게 항상 허용**이다 — 회원 선택을 꺼 둔 게시판에서도 운영자는
            // 드롭다운을 본다(제품 결정). 수정 모드에만 싣지 않는다(쓰던 글을 양식으로 덮지 않는다).
            $formData['post_templates'] = $request->filled('post_id')
                ? []
                : app(PostTemplateService::class)
                    ->listFor($board, onlyActive: true)
                    ->map(fn ($template) => (new PostTemplateResource($template))->toUserArray())
                    ->values()
                    ->all();

            // HTML 사용 권한(관리자 화면은 posts.use-html 또는 admin.manage)이 없으면 글자 모드로 내린다(D5·D6·S10)
            if (! $this->canUseHtml($slug, true)) {
                $formData = PostBodyHtml::downgradeFormData($formData);
            }

            return $this->success('sirsoft-board::messages.posts.form_data_retrieved', $formData);
        } catch (ModelNotFoundException $e) {
            throw new PostNotFoundException((int) ($request->get('post_id') ?? $request->get('parent_id') ?? 0));
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.form_data_failed', 500, $e->getMessage());
        }
    }

    /**
     * 게시글 폼 화면 표시용 메타 데이터를 반환합니다. (읽기 전용)
     *
     * 게시판 정보, 원글 정보, 작성자 정보 등 화면 표시에 필요한 데이터를 반환합니다.
     *
     * @param  PostFormMetaRequest  $request  검증된 폼 메타 요청
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse 폼 메타 데이터 응답
     */
    public function getFormMeta(PostFormMetaRequest $request, string $slug): JsonResponse
    {
        // 권한은 라우트 미들웨어에서 체크됨 (sirsoft-board.{slug}.admin.posts.write)
        try {
            // 게시판 정보 조회
            $board = $this->boardService->getBoardBySlug($slug);
            if (! $board) {
                throw new BoardNotFoundException($slug);
            }

            // 관리자 라우트에서는 항상 사용자 권한 정보 포함
            $request->merge(['include_user_abilities' => true]);

            $boardResource = new BoardResource($board);
            $boardData = $boardResource->toArray($request);

            // 게시글 폼에서는 게시판 이름을 로컬라이즈된 문자열로 반환
            $boardData['name'] = $board->getLocalizedName();

            // 최대 파일 크기가 비어 있으면(기본값 따름) 업로드 검증과 같은 게시판 기본값을 내려 준다 —
            // 업로더 안내·클라이언트 용량 차단이 서버 상한과 어긋나지 않도록
            $boardData['max_file_size'] = $board->max_file_size
                ?? g7_module_settings('sirsoft-board', 'basic_defaults.max_file_size')
                ?? 10;

            // 글 추가 항목의 입력 계약 — 항목이 없으면 빈 배열이라 폼이 칸을 그리지 않는다
            $boardData['post_fields'] = app(PostFields::class)->formSchema($board);

            $metaData = [
                'board' => $boardData,
                // 편집기 본문 미디어 업로드 계약 — 관리자 업로드 권한이 있고 받는 종류가 있을 때만.
                // 표준 계약 엔드포인트 `GET admin/board/{slug}/content-media/target`과 같은 값 — 옛 화면 호환으로 계속 싣는다(폐기 예정)
                'content_media' => $this->checkBoardPermission($slug, 'admin.attachments.upload')
                    ? $this->contentMediaService->uploadTarget($board, admin: true)
                    : null,
            ];

            // 수정 모드: 작성자 정보, 작성일, 첨부파일 정보 포함
            if ($request->filled('post_id')) {
                $postId = (int) $request->get('post_id');
                $post = $this->postService->getPost($slug, $postId);

                // 첨부파일 및 원글 관계 로드
                $post->load(['attachments', 'parent']);

                $postResource = new PostResource($post);
                $postData = $postResource->toArray($request);

                $metaData['author'] = $postData['author'] ?? null;
                $metaData['created_at'] = $postData['created_at'] ?? null;
                // 저장(PUT)과 같은 판정 — 남의 글(또는 비회원 글)을 관리 권한 없이 열면 폼을 읽기 전용으로 잠그는 근거
                // 화면이 수정 버튼을 그릴지 — 저장 거절과 같은 판정(댓글 수 잠금 포함)이라
                // 버튼이 보이는데 저장이 422 로 끝나는 어긋남이 생기지 않는다
                $metaData['can_modify'] = $this->authorizePostModification($slug, $post->user_id, $post, PostModifyGate::ACTION_MODIFY) === null;
                $metaData['attachments'] = $postData['attachments'] ?? [];

                // 수정 시 원글 정보가 있으면 포함
                if (! empty($postData['parent'])) {
                    $metaData['parent_post'] = $postData['parent'];
                }
            }
            // 답변글 모드: 원글 정보 포함
            elseif ($request->filled('parent_id')) {
                $parentId = (int) $request->get('parent_id');
                $parentPost = $this->postService->getPost($slug, $parentId);

                // 답글 기능이 꺼진 게시판은 폼 데이터와 같이 막는다
                if (! $board->use_reply) {
                    return $this->error('sirsoft-board::validation.post.reply_not_allowed', 404);
                }

                // 저장 검증(ParentPostValidationRule)과 같은 판정 — 블라인드·삭제·비밀 조상·공지·깊이(결함 ④)
                if ($reason = ParentPostValidationRule::replyBlockReason($board, $parentPost)) {
                    return $this->error($reason, 403);
                }

                $parentPostResource = new PostResource($parentPost);
                $metaData['parent_post'] = $parentPostResource->toArray($request);
            }

            return $this->success('sirsoft-board::messages.posts.form_meta_retrieved', $metaData);
        } catch (ModelNotFoundException $e) {
            throw new PostNotFoundException((int) ($request->get('post_id') ?? $request->get('parent_id') ?? 0));
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        } catch (BoardNotFoundException|PostNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts.form_meta_failed', 500, $e->getMessage());
        }
    }

    /**
     * 현재 사용자가 게시글의 작성자인지 확인합니다.
     *
     * @param  int  $postUserId  게시글 작성자 ID
     * @return bool 본인 여부
     */
    private function isPostOwner(int $postUserId): bool
    {
        return Auth::check() && Auth::id() === $postUserId;
    }

    /**
     * 게시글 수정/삭제 권한을 확인합니다.
     *
     * - admin.manage 권한: 모든 글 수정/삭제 가능 (비회원 글 포함)
     * - admin.write 권한: 본인 글만 수정/삭제 가능
     * - 비회원 게시글: admin.manage 권한 필요
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int|null  $postUserId  게시글 작성자 ID (비회원은 null)
     * @param  Post|null  $post  대상 게시글 (댓글 수 잠금 판정용 — 넘기지 않으면 잠금을 보지 않는다)
     * @param  string  $action  동작 (modify|delete)
     * @return JsonResponse|null 권한이 없으면 JsonResponse, 있으면 null
     */
    private function authorizePostModification(
        string $slug,
        ?int $postUserId,
        ?Post $post = null,
        string $action = PostModifyGate::ACTION_MODIFY
    ): ?JsonResponse {
        // admin.manage 권한이 있으면 모든 글 수정/삭제 가능
        if ($this->checkBoardPermission($slug, 'admin.manage')) {
            return null;
        }

        // 비회원 게시글은 admin.manage 권한 필요 (위에서 통과 안 됨)
        if ($postUserId === null) {
            return $this->forbidden('sirsoft-board::messages.permission.denied');
        }

        // admin.posts.write 권한이 있고 본인 글이면 수정/삭제 가능
        if ($this->checkBoardPermission($slug, 'admin.posts.write') && $this->isPostOwner($postUserId)) {
            // 이 분기는 「관리 권한자」가 아니라 「본인 글을 다루는 작성자」다 — 사용자 경로와 같은
            // 댓글 수 잠금을 받는다(admin.manage 분기는 위에서 이미 통과했다).
            if ($post !== null && $this->commentLockDenies($slug, $post, $action)) {
                return $this->error(
                    $action === PostModifyGate::ACTION_DELETE
                        ? 'sirsoft-board::messages.posts.comment_lock_delete_denied'
                        : 'sirsoft-board::messages.posts.comment_lock_modify_denied',
                    422,
                    ['code' => 'comment_locked'],
                    [
                        'count' => (int) $post->comments_count,
                        'threshold' => $action === PostModifyGate::ACTION_DELETE
                            ? (int) $post->board?->comment_lock_delete_count
                            : (int) $post->board?->comment_lock_modify_count,
                    ]
                );
            }

            return null;
        }

        return $this->forbidden('sirsoft-board::messages.permission.denied');
    }

    /**
     * 관리자 「본인 글」 분기에서 댓글 수 잠금에 걸리는지 판정합니다.
     *
     * 판정식 자체는 사용자 경로와 같은 자리(`PostModifyGate`)를 쓴다 — 두 경로에 베껴 두면
     * 한쪽만 고쳐 다른 쪽이 조용히 느슨해진다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  Post  $post  대상 게시글
     * @param  string  $action  동작 (modify|delete)
     * @return bool 잠금에 걸리면 true
     */
    private function commentLockDenies(string $slug, Post $post, string $action): bool
    {
        if (! $post->relationLoaded('board') && $post->board === null) {
            return false;
        }

        return app(PostModifyGate::class)->commentLockDenies($post, $action);
    }

    /**
     * 선택한 게시글을 일괄 삭제합니다.
     *
     * @param  BulkPostActionRequest  $request  ID 목록 검증 요청
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse 처리 결과 (affected_count, skipped)
     */
    public function bulkDestroy(BulkPostActionRequest $request, string $slug): JsonResponse
    {
        return $this->runBulkAction($request, $slug, 'delete', 'sirsoft-board::messages.posts_bulk.delete_success');
    }

    /**
     * 선택한 게시글을 일괄 블라인드 처리합니다.
     *
     * @param  BulkPostActionRequest  $request  ID 목록 검증 요청
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse 처리 결과 (affected_count, skipped)
     */
    public function bulkBlind(BulkPostActionRequest $request, string $slug): JsonResponse
    {
        return $this->runBulkAction($request, $slug, 'blind', 'sirsoft-board::messages.posts_bulk.blind_success');
    }

    /**
     * 선택한 게시글을 일괄 복구합니다.
     *
     * @param  BulkPostActionRequest  $request  ID 목록 검증 요청
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse 처리 결과 (affected_count, skipped)
     */
    public function bulkRestore(BulkPostActionRequest $request, string $slug): JsonResponse
    {
        return $this->runBulkAction($request, $slug, 'restore', 'sirsoft-board::messages.posts_bulk.restore_success');
    }

    /**
     * 일괄 처리 3종의 공통 실행부입니다.
     *
     * `catch (\Exception)` 만 잡는다 — 본인인증 요구(IdentityVerificationRequiredException)는
     * `\Error` 를 상속하므로 여기서 잡히지 않고 그대로 올라가 428 로 나간다. 그것을 삼키면
     * 프론트 인터셉터가 인증 모달을 열 기회를 잃는다.
     *
     * @param  BulkPostActionRequest  $request  ID 목록 검증 요청
     * @param  string  $slug  게시판 슬러그
     * @param  string  $action  처리 종류 (delete|blind|restore)
     * @param  string  $messageKey  성공 메시지 키
     * @return JsonResponse 처리 결과
     */
    private function runBulkAction(BulkPostActionRequest $request, string $slug, string $action, string $messageKey): JsonResponse
    {
        try {
            $validated = $request->validated();
            $ids = array_map('intval', $validated['ids']);
            $reason = $validated['reason'] ?? null;

            $result = $this->postService->bulkAction($slug, $action, $ids, $reason);

            return $this->success($messageKey, $result, 200, [
                'count' => $result['affected_count'],
                'skipped' => count($result['skipped']),
            ]);
        } catch (ModelNotFoundException $e) {
            throw new BoardNotFoundException($slug);
        } catch (BoardNotFoundException $e) {
            throw $e;
        } catch (AccessDeniedHttpException $e) {
            // 게시판 스코프 밖 — 전량 거부(아무 항목도 처리하지 않음). \Exception 보다 먼저 받아 403 으로 낸다
            return $this->error('auth.scope_denied', 403);
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.posts_bulk.action_failed', 500, $e->getMessage());
        }
    }
}
