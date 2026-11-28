<?php

namespace Modules\Sirsoft\Board\Http\Requests\Admin;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 게시판 하나의 썸네일 비우기 요청 (게시판 수정 화면 「이 게시판 썸네일 삭제」)
 *
 * 화면은 `next_cursor` 가 null 이 될 때까지 다시 부른다 — 커서는 코어 썸네일 비우기와 같은 `{디스크 순번}:{base64url}` 이다.
 */
class BoardThumbnailPurgeRequest extends FormRequest
{
    /**
     * 권한 확인 — 라우트의 permission 미들웨어가 판정합니다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 유효성 검사 규칙
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $rules = [
            'cursor' => ['nullable', 'string', 'max:2048', 'regex:/^[01]:[A-Za-z0-9_-]*$/'],
        ];

        return HookManager::applyFilters('sirsoft-board.board.thumbnail_purge_validation_rules', $rules, $this);
    }

    /**
     * 검증 필드 라벨
     *
     * @return array<string, string> 필드 => 라벨
     */
    public function attributes(): array
    {
        return [
            'cursor' => __('thumbnail.attributes.cursor'),
        ];
    }
}