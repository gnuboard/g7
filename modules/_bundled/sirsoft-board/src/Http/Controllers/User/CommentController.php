<?php

namespace Modules\Sirsoft\Board\Http\Controllers\User;

use App\Enums\PermissionType;
use App\Http\Controllers\Api\Base\PublicBaseController;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Sirsoft\Board\Exceptions\CommentDepthExceededException;
use Modules\Sirsoft\Board\Exceptions\PostNotCommentableException;
use Modules\Sirsoft\Board\Http\Controllers\Concerns\RespondsToExpiredSession;
use Modules\Sirsoft\Board\Http\Requests\DestroyCommentRequest;
use Modules\Sirsoft\Board\Http\Requests\StoreCommentRequest;
use Modules\Sirsoft\Board\Http\Requests\UpdateCommentRequest;
use Modules\Sirsoft\Board\Http\Requests\VerifyCommentPasswordRequest;
use Modules\Sirsoft\Board\Http\Resources\CommentResource;
use Modules\Sirsoft\Board\Http\Resources\PostResource;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Services\CommentService;
use Modules\Sirsoft\Board\Services\PostService;
use Modules\Sirsoft\Board\Services\ReactionService;
use Modules\Sirsoft\Board\Support\BoardReadGate;
use Modules\Sirsoft\Board\Support\SecretContentGate;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;

/**
 * 사용자용 댓글 컨트롤러
 *
 * 회원/비회원 모두 댓글 생성, 수정, 삭제 기능을 제공합니다.
 */
class CommentController extends PublicBaseController
{
    use ChecksBoardPermission;
    use RespondsToExpiredSession;

    /**
     * CommentController 생성자
     *
     * @param  CommentService  $commentService  댓글 서비스
     * @param  BoardService  $boardService  게시판 서비스
     * @param  PostService  $postService  게시글 서비스 (부모 글 조회)
     * @param  ReactionService  $reactionService  반응 서비스 (내 댓글 반응 일괄 조회)
     */
    public function __construct(
        private CommentService $commentService,
        private BoardService $boardService,
        private PostService $postService,
        private ReactionService $reactionService,
    ) {
        parent::__construct();
    }

    /**
     * 게시글의 댓글 목록을 조회합니다.
     *
     * @param  string  $slug  게시판 slug
     * @param  int  $postId  게시글 ID
     * @return JsonResponse 댓글 목록 응답
     */
    public function index(string $slug, int $postId): JsonResponse
    {
        try {
            $board = $this->boardService->getBoardBySlug($slug, checkScope: false);

            // 「사용 안 함」으로 끈 게시판은 글 상세처럼 없는 게시판이다
            if (! $board || ! $board->is_active) {
                return $this->error('sirsoft-board::messages.boards.not_found', 404);
            }

            if (! $board->use_comment) {
                return $this->error('sirsoft-board::messages.comments.comments_disabled', 403);
            }

            // 비밀글 댓글 게이팅(KVE-2026-1914): 부모 게시글이 비밀글이면 열람 권한이 없는
            // 요청에는 댓글 목록을 노출하지 않는다(게시글 상세와 동일 정책, SecretContentGate SSoT).
            $post = $this->postService->findPostForGate($slug, $postId);

            // 부모 글을 못 읽으면 막는다(fail-closed). `find` 는 슬러그로 게시판을 먼저 찾는데
            // 그 게시판이 없으면 null 을 돌려주므로, 통과시키면 비밀 게이트가 있어야 할 자리에서
            // 무게이트로 댓글 목록이 나간다.
            if (! $post) {
                return $this->error('sirsoft-board::messages.post.not_found', 404);
            }

            // 글 읽기 범위 — 읽기 범위가 본인 글만·소유역할이면 열 수 없는 글의 댓글도 받지 못한다
            // (상세·첨부와 같은 범위 판정, 1.3.3 B-3 「댓글 = 글 읽기」)
            if (! BoardReadGate::canOpen($board, $post)) {
                return $this->error('auth.scope_denied', 403);
            }

            if ($post->is_secret && ! PostResource::canViewSecretForPost($post)) {
                return $this->success(
                    'sirsoft-board::messages.comments.index_success',
                    CommentResource::collection([])
                );
            }

            // 이미 조회한 부모 post 를 CommentResource 로 전달한다(KVE-2026-1914 이중 방어 A-4b).
            // Resource 는 이 인스턴스를 재사용해 (a) 2차 비밀 게이트를 댓글당 lazy-load 없이
            // 재확인하고 (b) toArray 의 slug 도출도 재사용한다 — 목록의 댓글당 board_posts
            // 조회(N+1)를 제거한다. 컨트롤러가 SSoT 로 부모 post 를 쥐고 있으므로 추가 쿼리 0.
            if ($post) {
                request()->attributes->set('sirsoft_board_parent_post', $post);
            }

            // 상세 화면 댓글과 같은 규칙으로 부른다 — 맥락을 빼면 기본값 'admin' 이 돼 댓글 범위 권한을
            // 관리자용 admin.comments.read 로 판정했고(「본인만」 회원에게 남의 댓글이 나감), 매니저에게는
            // del_cmt 없이도 삭제 댓글이 나갔다(공개 #142).
            $canViewDeleted = $this->checkBoardPermission($slug, 'manager', PermissionType::User);
            $comments = $this->commentService->getCommentsByPostId(
                $slug,
                $postId,
                context: 'user',
                withTrashed: $canViewDeleted && request()->boolean('del_cmt'),
                boardId: $board->id,
                board: $board,
            );

            // 내 댓글 반응 일괄 조회 — 프리로드 키가 없으면 Resource 가 댓글마다
            // 개별 조회로 퇴화한다(정당한 null 과 미프리로드를 키 존재로 구분한다).
            $user = request()->user();
            $myCommentReactions = $user
                ? $this->reactionService->getUserReactionTypeIdsByTargets(
                    $user->id,
                    ReactionService::TARGET_COMMENT,
                    $comments->pluck('id')->all(),
                )
                : [];

            foreach ($comments as $comment) {
                $comment->my_reaction_type_id_preloaded = $myCommentReactions[$comment->id] ?? null;
            }

            // 비밀 대댓글 판정에 쓰는 부모 댓글 작성자 — 댓글마다 조회하지 않게 목록에서 미리 싣는다
            SecretContentGate::preloadParentCommentOwners($comments);

            return $this->success(
                'sirsoft-board::messages.comments.index_success',
                CommentResource::collection($comments)
            );
        } catch (ModelNotFoundException) {
            return $this->error('sirsoft-board::messages.boards.not_found', 404);
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.comments.index_failed', 500);
        }
    }

    /**
     * 댓글을 생성합니다.
     *
     * @param  StoreCommentRequest  $request  댓글 생성 요청
     * @param  string  $slug  게시판 slug
     * @param  int  $postId  게시글 ID
     * @return JsonResponse 댓글 생성 결과 응답
     */
    public function store(StoreCommentRequest $request, string $slug, int $postId): JsonResponse
    {
        try {
            $board = $this->boardService->getBoardBySlug($slug, checkScope: false);

            if (! $board) {
                return $this->error('sirsoft-board::messages.boards.not_found', 404);
            }

            if (! $board->use_comment) {
                return $this->error('sirsoft-board::messages.comments.comments_disabled', 403);
            }

            $data = $request->validated();
            // 경로의 게시글을 SSoT 로 고정 (요청 본문 값이 경로와 갈라지지 않도록)
            $data['post_id'] = $postId;
            $data['ip_address'] = $request->ip();

            // user_id 설정 (인증 필수)
            $data['user_id'] = Auth::id();

            $comment = $this->commentService->createComment($slug, $data);

            // 쿨다운 캐시 기록 (댓글 생성 성공 후)
            $spamSecurity = g7_module_settings('sirsoft-board', 'spam_security', []);
            $cooldown = (int) ($spamSecurity['comment_cooldown_seconds'] ?? 0);
            if ($cooldown > 0) {
                $identifier = Auth::id() ?? $request->ip();
                $this->commentService->recordCommentCooldown($slug, $identifier, $cooldown);
            }

            return $this->successWithResource(
                'sirsoft-board::messages.comment.create_success',
                new CommentResource($comment),
                201
            );
        } catch (ModelNotFoundException) {
            return $this->error('sirsoft-board::messages.boards.not_found', 404);
        } catch (CommentDepthExceededException $e) {
            // 요청 단계 검증을 우회해 Service 관문에 걸린 경우 — 사용자 입력 문제이므로 422
            return $this->error($e->getMessageKey(), 422, null, $e->getMessageParams());
        } catch (PostNotCommentableException $e) {
            // 블라인드·삭제된 게시글 — 서버 오류가 아니라 게시글 상태 문제이므로 422 + 사유 전달
            return $this->error($e->getMessageKey(), 422, null, $e->getMessageParams());
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.comment.create_failed', 500);
        }
    }

    /**
     * 댓글을 수정합니다.
     *
     * @param  UpdateCommentRequest  $request  댓글 수정 요청
     * @param  string  $slug  게시판 slug
     * @param  int  $postId  게시글 ID
     * @param  int  $commentId  댓글 ID
     * @return JsonResponse 댓글 수정 결과 응답
     */
    public function update(UpdateCommentRequest $request, string $slug, int $postId, int $commentId): JsonResponse
    {
        try {
            $board = $this->boardService->getBoardBySlug($slug, checkScope: false);

            if (! $board) {
                return $this->error('sirsoft-board::messages.boards.not_found', 404);
            }

            if (! $board->use_comment) {
                return $this->error('sirsoft-board::messages.comments.comments_disabled', 403);
            }

            // 경로의 게시글에 속한 댓글만 조회 (교차 게시글 접근 차단)
            $comment = $this->commentService->getComment($slug, $commentId, $postId);

            // 권한 확인 (Service에서 처리)
            $canUpdate = $this->commentService->canUpdate(
                $comment,
                Auth::id(),
                $request->input('password'),
                $slug
            );

            // 비회원 댓글: 평문 비밀번호 재전송 대신 검증 토큰으로도 본인 확인 (게시글과 동형)
            if (! $canUpdate && $request->filled('verification_token')) {
                $canUpdate = $this->commentService->consumeCommentVerifyToken(
                    $slug,
                    $commentId,
                    (string) $request->input('verification_token')
                );
            }

            if (! $canUpdate) {
                return $this->ownershipDenied($request, $this->ownershipDeniedKey(
                    $request,
                    ! $comment->user_id && $comment->password,
                    'sirsoft-board::messages.comment.invalid_password',
                    'sirsoft-board::messages.comment.update_forbidden'
                ));
            }

            // 검증된 필드만 반영 (미검증 입력의 대량 할당 차단).
            // password/verification_token 은 본인 확인용이므로 저장 데이터에서 제거
            $data = collect($request->validated())->except(['password', 'verification_token'])->toArray();
            $updatedComment = $this->commentService->updateComment($slug, $commentId, $data, $postId);

            return $this->successWithResource(
                'sirsoft-board::messages.comment.update_success',
                new CommentResource($updatedComment)
            );
        } catch (ModelNotFoundException) {
            return $this->error('sirsoft-board::messages.comment.not_found', 404);
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.comment.update_failed', 500);
        }
    }

    /**
     * 댓글을 삭제합니다.
     *
     * @param  DestroyCommentRequest  $request  댓글 삭제 요청 (비회원 password 형식 검증)
     * @param  string  $slug  게시판 slug
     * @param  int  $postId  게시글 ID
     * @param  int  $commentId  댓글 ID
     * @return JsonResponse 댓글 삭제 결과 응답
     */
    public function destroy(DestroyCommentRequest $request, string $slug, int $postId, int $commentId): JsonResponse
    {
        try {
            $board = $this->boardService->getBoardBySlug($slug, checkScope: false);

            if (! $board) {
                return $this->error('sirsoft-board::messages.boards.not_found', 404);
            }

            if (! $board->use_comment) {
                return $this->error('sirsoft-board::messages.comments.comments_disabled', 403);
            }

            // 경로의 게시글에 속한 댓글만 조회 (교차 게시글 접근 차단)
            $comment = $this->commentService->getComment($slug, $commentId, $postId);

            // 비회원인 경우 password 파라미터 필요 (형식 검증은 DestroyCommentRequest — 배열 주입 422 차단)
            $password = $request->validated('password');

            // 권한 확인 (Service에서 처리)
            $canDelete = $this->commentService->canDelete(
                $comment,
                Auth::id(),
                $password,
                $slug
            );

            // 비회원 댓글: 평문 비밀번호 재전송 대신 검증 토큰으로도 본인 확인 (게시글과 동형)
            $verificationToken = $request->validated('verification_token');
            if (! $canDelete && ! empty($verificationToken)) {
                $canDelete = $this->commentService->consumeCommentVerifyToken(
                    $slug,
                    $commentId,
                    $verificationToken
                );
            }

            if (! $canDelete) {
                return $this->ownershipDenied($request, $this->ownershipDeniedKey(
                    $request,
                    ! $comment->user_id && $comment->password,
                    'sirsoft-board::messages.comment.invalid_password',
                    'sirsoft-board::messages.comment.delete_forbidden'
                ));
            }

            $this->commentService->deleteComment($slug, $commentId, 'user', $postId);

            return $this->success(
                'sirsoft-board::messages.comment.delete_success'
            );
        } catch (ModelNotFoundException) {
            return $this->error('sirsoft-board::messages.comment.not_found', 404);
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.comment.delete_failed', 500);
        }
    }

    /**
     * 비회원 댓글 비밀번호를 검증합니다.
     *
     * @param  VerifyCommentPasswordRequest  $request  비밀번호 확인 요청
     * @param  string  $slug  게시판 slug
     * @param  int  $commentId  댓글 ID
     * @return JsonResponse 비밀번호 검증 결과 응답
     */
    public function verifyPassword(VerifyCommentPasswordRequest $request, string $slug, int $commentId): JsonResponse
    {
        try {
            if (! $this->boardService->getBoardBySlug($slug, checkScope: false)?->is_active) {
                return $this->error('sirsoft-board::messages.boards.not_found', 404);
            }

            $comment = $this->commentService->getComment($slug, $commentId);

            if (! $comment) {
                return $this->error('sirsoft-board::messages.comment.not_found', 404);
            }

            // 비회원 댓글 확인
            if ($comment->user_id !== null) {
                return $this->error('sirsoft-board::messages.comment.not_guest_comment', 400);
            }

            $result = Hash::check($request->password, $comment->password);

            // 비밀번호 검증
            if (! $result) {
                return $this->error('sirsoft-board::messages.comment.invalid_password', 401);
            }

            // 검증 성공 시 1회용 토큰을 발급하고 캐시에 저장한다.
            // (게시글과 동형 — update/destroy 가 이 토큰을 소비해 평문 비밀번호 재전송을 대체)
            $verificationToken = Str::random(32);
            $tokenResult = $this->commentService->storeCommentVerifyToken($slug, $commentId, $verificationToken);

            return $this->success(
                'sirsoft-board::messages.comment.password_verified',
                [
                    'verified' => true,
                    'comment_id' => $commentId,
                    'verification_token' => $tokenResult['token'],
                    'expires_at' => $tokenResult['expires_at'],
                    // 수정 칸을 채울 비회원 작성자 항목의 저장값 — 방금 비밀번호를 맞힌 작성자에게만 싣는다
                    'guest_field_values' => $this->commentService->guestFieldValuesForEdit($slug, $comment),
                ]
            );
        } catch (ModelNotFoundException) {
            return $this->error('sirsoft-board::messages.comment.not_found', 404);
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.comment.verify_password_failed', 500);
        }
    }
}
