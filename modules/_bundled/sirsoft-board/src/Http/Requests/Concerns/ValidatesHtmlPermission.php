<?php

namespace Modules\Sirsoft\Board\Http\Requests\Concerns;

use Illuminate\Contracts\Validation\Validator;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;

/**
 * 글·답변 본문의 HTML 사용 권한 검증 (계획 D5·S10).
 *
 * 실효 모드(요청 `content_mode` ?? 저장된 글의 모드 ?? text)가 html 인데 HTML 사용 권한이 없으면 422(`content_mode`)다.
 * 화면이 편집기를 바꾸는 것만으로는 API 직접 호출을 막지 못하므로 서버가 다시 본다. 수정에서 본문을 보내지 않는 요청(제목만 등)도
 * 같은 규칙이다 — 권한 없는 사람이 기존 html 글을 고치려면 화면처럼 `content_mode=text` 로 보내야 한다(D6).
 * 판정은 {@see ChecksBoardPermission::canUseHtml} 하나를 쓴다(쓰는 클래스가 그 트레이트를 쓴다).
 */
trait ValidatesHtmlPermission
{
    /**
     * HTML 사용 권한을 검증합니다.
     *
     * @param  Validator  $validator  검증기
     * @param  string  $slug  게시판 슬러그
     * @param  bool  $admin  관리자 화면 요청이면 true (관리 권한도 인정)
     * @param  int|null  $postId  수정 대상 글 ID (새 글이면 null)
     * @return void 반환값 없음
     */
    protected function validateHtmlPermission(Validator $validator, string $slug, bool $admin, ?int $postId = null): void
    {
        $mode = $this->input('content_mode');

        if ($mode === null && $postId !== null) {
            $mode = Post::withTrashed()->whereKey($postId)->value('content_mode');
        }

        if ($mode !== 'html' || $this->canUseHtml($slug, $admin)) {
            return;
        }

        $validator->errors()->add('content_mode', __('sirsoft-board::validation.post.content_mode.html_denied'));
    }
}
