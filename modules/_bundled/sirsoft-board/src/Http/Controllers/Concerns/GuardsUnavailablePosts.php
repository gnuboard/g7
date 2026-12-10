<?php

namespace Modules\Sirsoft\Board\Http\Controllers\Concerns;

use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Exceptions\PostNotFoundException;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;

/**
 * 사용자 경로에서 지워진 글·블라인드 글을 「없는 글」로 막습니다.
 *
 * 글 수정·삭제 판정(`PostModifyGate`)은 작성자 신분만 보고 글의 **상태**를 보지 않습니다.
 * 그래서 글 번호를 아는 작성자가 이미 지워진 자기 글이나 운영자가 블라인드한 자기 글을
 * 사용자 API 로 계속 고치고 지울 수 있었습니다 — 상세 조회로는 보이지 않는 글입니다.
 *
 * 판정을 게이트가 아니라 컨트롤러 진입부에 두는 이유: 게이트에 넣으면 「권한 없음(403)」이 되어
 * 상세 조회의 404 와 어긋납니다. 글의 존재를 알려 주지 않는 쪽이 지금 동작과 일관됩니다.
 *
 * 관리 권한자는 통과합니다 — 관리자 화면은 지워진 글·블라인드 글을 다루는 것이 일이고,
 * 관리자 경로는 지금처럼 관리 권한을 따로 요구합니다.
 */
trait GuardsUnavailablePosts
{
    use ChecksBoardPermission;

    /**
     * 사용자 경로에서 다룰 수 없는 글이면 404 예외를 던집니다.
     *
     * 수정·삭제·수정 폼 조회 세 곳이 같은 판정을 쓰도록 한 자리에 둡니다.
     *
     * @param  Post  $post  대상 게시글
     * @param  string  $slug  게시판 슬러그
     * @return void
     *
     * @throws PostNotFoundException 지워졌거나 블라인드된 글을 관리 권한 없이 다루려 한 경우
     */
    protected function assertPostAvailableForUser(Post $post, string $slug): void
    {
        if ($this->hasBoardManagePermission($slug)) {
            return;
        }

        $status = $post->status instanceof PostStatus ? $post->status->value : (string) $post->status;

        if ($post->deleted_at !== null || $status === PostStatus::Blinded->value) {
            throw new PostNotFoundException($post->id);
        }
    }
}
