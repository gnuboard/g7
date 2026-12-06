<?php

namespace Modules\Sirsoft\Board\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Modules\Sirsoft\Board\Exceptions\PostCommentLockedException;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Services\PostService;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;

/**
 * 사용자 화면에서 이 요청이 게시글을 수정·삭제할 수 있는지 판정합니다.
 *
 * 글 수정·삭제(`User\PostController`)와 기존 글에 첨부를 더하는 업로드(`User\AttachmentController::upload` 의 `post_id`)가
 * 같은 판정을 쓴다. 종전에는 업로드가 이 판정을 거치지 않아, 업로드 권한만 있으면 남의 글 번호로 파일을 붙일 수 있었다.
 *
 * 다음 중 하나면 통과한다.
 * - 게시판 관리 권한(admin.manage 또는 사용자 manager)
 * - 회원 글의 작성자 본인
 * - 비회원 글: 비밀번호 확인 뒤 받은 검증 토큰(헤더 `X-Board-Post-Verify-Token` 또는 본문 `verification_token`), 없으면 비밀번호
 *
 * 신분이 확인된 글쓴이라도 게시판의 **댓글 수 잠금**(`comment_lock_modify_count`·
 * `comment_lock_delete_count`)에 걸리면 `PostCommentLockedException` 을 던진다 — 권한이 없는 것이
 * 아니라 대상 글의 상태 때문이라, 호출자가 403(권한 없음)과 422(대상 상태)를 구분할 수 있게
 * `false` 가 아니라 예외다. 관리 권한자는 잠금과 무관하게 통과한다.
 */
class PostModifyGate
{
    use ChecksBoardPermission;

    /**
     * 댓글 수 잠금 판정에서 삭제 임계값을 쓰는 동작
     */
    public const ACTION_DELETE = 'delete';

    /**
     * 댓글 수 잠금 판정에서 수정 임계값을 쓰는 동작 (글 수정)
     */
    public const ACTION_MODIFY = 'modify';

    /**
     * 댓글 수 잠금 판정에서 수정 임계값을 쓰는 동작 (기존 글에 첨부·본문 미디어 추가)
     */
    public const ACTION_ATTACH = 'attach';

    /**
     * @param  PostService  $postService  게시글 서비스 (검증 토큰 조회·소비)
     */
    public function __construct(private PostService $postService) {}

    /**
     * 이 요청이 게시글을 수정·삭제할 수 있는지 판정합니다.
     *
     * 검증 토큰은 상태를 바꾸는 요청(수정·삭제)에서만 소비한다. 첨부 업로드처럼 같은 화면에서 저장(PUT) 전에 오는
     * 요청은 `consume: false` 로 확인만 한다 — 여기서 쓰면 저장 시점에 토큰이 남지 않아 수정이 거부된다.
     *
     * @param  Post  $post  대상 게시글
     * @param  Request  $request  HTTP 요청
     * @param  bool  $consume  검증 토큰을 소비할지 여부
     * @param  string  $action  댓글 수 잠금 판정에 쓸 동작 (modify|delete|attach)
     * @return bool 수정·삭제 가능 여부
     *
     * @throws PostCommentLockedException 신분은 확인됐지만 댓글 수 잠금에 걸린 경우
     */
    public function allows(Post $post, Request $request, bool $consume, string $action = self::ACTION_MODIFY): bool
    {
        $slug = $post->board->slug;

        // 1. 게시판 관리 권한 확인 (admin.manage 또는 manager) — 댓글 수 잠금을 받지 않는다
        if ($this->hasBoardManagePermission($slug)) {
            return true;
        }

        // 2. 작성자 본인 확인 (회원 게시글)
        if (Auth::check() && $post->user_id && Auth::id() === $post->user_id) {
            $this->assertNotCommentLocked($post, $action);

            return true;
        }

        // 3. 비회원 게시글인 경우 verification_token 또는 비밀번호로 확인
        if (! $post->user_id && $post->password) {
            // 3-1. verification_token 확인 (권장)
            $token = $this->verificationTokenFrom($request);
            if ($token !== '') {
                $valid = $consume
                    ? $this->postService->consumeDeleteVerifyToken($slug, $post->id, $token)
                    : $this->postService->hasValidDeleteVerifyToken($slug, $post->id, $token);

                if ($valid) {
                    $this->assertNotCommentLocked($post, $action);

                    return true;
                }
            }

            // 3-2. 비밀번호 확인 (fallback)
            $password = $request->input('password');
            if (is_string($password) && $password !== '' && Hash::check($password, $post->password)) {
                $this->assertNotCommentLocked($post, $action);

                return true;
            }
        }

        return false;
    }

    /**
     * 댓글 수 잠금에 걸렸으면 예외를 던집니다.
     *
     * @param  Post  $post  대상 게시글
     * @param  string  $action  동작 (modify|delete|attach)
     * @return void
     *
     * @throws PostCommentLockedException 잠금에 걸린 경우
     */
    private function assertNotCommentLocked(Post $post, string $action): void
    {
        $threshold = $this->commentLockThreshold($post, $action);

        if ($threshold <= 0) {
            return;
        }

        $count = (int) $post->comments_count;

        if ($count >= $threshold) {
            throw new PostCommentLockedException($count, $threshold, $action);
        }
    }

    /**
     * 이 요청이 댓글 수 잠금에 걸리는지 판정합니다.
     *
     * 화면이 버튼을 감추고 안내를 그릴 수 있도록 응답에서도 같은 판정을 쓰려면
     * 예외를 던지지 않는 이 메서드를 부른다.
     *
     * @param  Post  $post  대상 게시글
     * @param  string  $action  동작 (modify|delete|attach)
     * @return bool 잠금에 걸리면 true
     */
    public function commentLockDenies(Post $post, string $action = self::ACTION_MODIFY): bool
    {
        $threshold = $this->commentLockThreshold($post, $action);

        return $threshold > 0 && (int) $post->comments_count >= $threshold;
    }

    /**
     * 동작에 해당하는 게시판 임계값을 반환합니다.
     *
     * 첨부·본문 미디어 추가(attach)는 글 수정의 일부이므로 **수정 임계값**을 씁니다.
     * 임계값 0 은 「제한 없음」이라 판정 자체를 건너뜁니다.
     *
     * 세는 값은 비정규화 컬럼 `board_posts.comments_count` 다 — 댓글 생성·삭제·복구 훅이 동기로
     * 재계산하므로 추가 쿼리가 없고, 소프트 삭제된 댓글만 빠진 「살아 있는 댓글 전부」(대댓글·
     * 블라인드 댓글 포함)와 같다.
     *
     * @param  Post  $post  대상 게시글
     * @param  string  $action  동작 (modify|delete|attach)
     * @return int 임계값 (0 이면 제한 없음)
     */
    private function commentLockThreshold(Post $post, string $action): int
    {
        $board = $post->board;

        if (! $board) {
            return 0;
        }

        return $action === self::ACTION_DELETE
            ? (int) $board->comment_lock_delete_count
            : (int) $board->comment_lock_modify_count;
    }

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
    public function verificationTokenFrom(Request $request): string
    {
        $header = $request->header(PostService::VERIFY_TOKEN_HEADER);

        if (is_string($header) && $header !== '') {
            return $header;
        }

        $value = $request->input('verification_token');

        return is_string($value) ? $value : '';
    }
}
