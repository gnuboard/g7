<?php

namespace Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;

/**
 * 게시판 그룹 목록 요청 검증
 */
class IndexBoardGroupRequest extends FormRequest
{
    use ProvidesFallbackRuleMessages;

    /**
     * 요청 권한을 확인합니다 (라우트 미들웨어가 판정).
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙을 정의합니다.
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
            'use_access_restriction' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * 검증 항목 표시 이름을 반환합니다.
     *
     * @return array<string, string> 필드 → 표시 이름
     */
    public function attributes(): array
    {
        return [
            'search' => __('sirsoft-board::validation.attributes.board_group.search'),
            'is_active' => __('sirsoft-board::validation.attributes.board_group.is_active'),
            'use_access_restriction' => __('sirsoft-board::validation.attributes.board_group.use_access_restriction'),
        ];
    }
}
