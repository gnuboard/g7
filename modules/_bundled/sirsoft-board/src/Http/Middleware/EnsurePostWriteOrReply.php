<?php

namespace Modules\Sirsoft\Board\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;
use Symfony\Component\HttpFoundation\Response;

/**
 * 사용자 글 저장·수정·삭제 라우트의 권한 판정 (1.3.3 D4·S12)
 *
 * 새 글은 글쓰기 권한(`posts.write`), 답변(`parent_id`)은 답변글 작성 권한(`posts.write-reply`) 또는 회원인 원글 작성자
 * 예외로 연다. 작성자 예외는 권한 식별자로 나타낼 수 없어 `permission:` 미들웨어 문자열 대신 이 미들웨어가 판정한다.
 * 이미 있는 글(`{id}` 라우트)은 글쓰기·게시판 관리 권한으로, 답변글은 답변 권한이나 작성자 예외로도 연다 — 쓸 수 있는 답변을
 * 고치지도 지우지도 못하는 일이 없게 한다. 자기 글인지는 컨트롤러가 이어서 본다.
 * 응답은 권한 미들웨어와 같은 모양이다(비회원 401·회원 403, `required_permissions` 포함).
 */
class EnsurePostWriteOrReply
{
    use ChecksBoardPermission;

    /**
     * 글쓰기·답변 권한이 없으면 401/403 으로 끝냅니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  Closure  $next  다음 미들웨어
     * @return Response HTTP 응답
     */
    public function handle(Request $request, Closure $next): Response
    {
        $slug = (string) $request->route('slug');
        $postId = $request->route('id');

        $denial = $postId !== null
            ? $this->modifyDenial($slug, (int) $postId)
            : $this->writeOrReplyDenial($slug, $request->input('parent_id'));

        return $denial ?? $next($request);
    }
}
