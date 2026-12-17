<?php

namespace Modules\Sirsoft\Board\Http\Requests\Concerns;

use Illuminate\Database\Eloquent\Model;
use Modules\Sirsoft\Board\Fields\GuestAuthorFields;
use Modules\Sirsoft\Board\Models\Board;

/**
 * 비회원이 자기 글이나 댓글을 고칠 때 작성자 항목(이메일 등)도 함께 고칠 수 있게 규칙을 더합니다.
 *
 * 작성자 항목은 작성자의 개인정보라 비밀번호로 본인임을 확인한 비회원만 고친다. 회원 글, 관리자 화면, 게시판 관리 권한자의
 * 요청에는 규칙을 더하지 않으므로 `guest_fields` 를 보내도 검증 결과에서 빠져 저장되지 않는다. 묶음을 보내지 않은 요청(작성자
 * 항목을 그리지 않는 화면)은 종전처럼 저장된 값을 그대로 둔다.
 *
 * 쓰는 클래스는 `ChecksBoardPermission` 을 함께 쓴다.
 */
trait ValidatesGuestFieldUpdates
{
    /**
     * 비회원 작성자 항목의 수정 규칙을 반환합니다.
     *
     * @param  Board  $board  게시판
     * @param  Model|null  $owner  수정하는 글 또는 댓글
     * @param  string  $surface  표면 (GuestAuthorFields::SURFACE_*)
     * @return array<string, array<int, mixed>> 검증 규칙
     */
    protected function guestFieldUpdateRules(Board $board, ?Model $owner, string $surface): array
    {
        if ($owner === null
            || $owner->getAttribute('user_id') !== null
            || ! $this->has(GuestAuthorFields::BUNDLE)
            || $this->isAdminRequest($this)
            || $this->hasBoardManagePermission($board->slug)) {
            return [];
        }

        return app(GuestAuthorFields::class)->rules($board, $surface, $owner);
    }

    /**
     * 비회원 작성자 항목의 검증 문구(속성 이름 또는 형식 오류 문구)를 반환합니다.
     *
     * @param  string  $kind  attributes | messages
     * @param  Board|null  $board  게시판
     * @param  string  $surface  표면
     * @return array<string, string> 요청 속성 경로 => 문구 (묶음을 보내지 않았으면 빈 배열)
     */
    protected function guestFieldUpdateTexts(string $kind, ?Board $board, string $surface): array
    {
        if ($board === null || ! $this->has(GuestAuthorFields::BUNDLE)) {
            return [];
        }

        $fields = app(GuestAuthorFields::class);

        return $kind === 'messages' ? $fields->messages($board, $surface) : $fields->attributes($board, $surface);
    }
}
