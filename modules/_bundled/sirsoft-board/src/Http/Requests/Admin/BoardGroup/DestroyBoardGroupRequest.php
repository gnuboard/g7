<?php

namespace Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;
use Modules\Sirsoft\Board\Models\BoardGroup;

/**
 * 게시판 그룹 삭제 요청 검증 (D4)
 *
 * `boards_action`: release(그룹 해제) | move(다른 그룹으로 옮기기, `target_group_id` 필수·자기 자신 불가).
 * 권한은 라우트 `permission:admin,sirsoft-board.board_groups.delete`(+ 범위)가 본다.
 */
class DestroyBoardGroupRequest extends FormRequest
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
        $group = $this->route('board_group');

        return [
            'boards_action' => ['required', 'string', Rule::in(['release', 'move'])],
            'target_group_id' => [
                'exclude_unless:boards_action,move',
                'required',
                'integer',
                Rule::exists(BoardGroup::class, 'id'),
                Rule::notIn([$group instanceof BoardGroup ? (int) $group->id : 0]),
            ],
        ];
    }

    /**
     * 검증 메시지를 반환합니다.
     *
     * @return array<string, string> 메시지
     */
    public function messages(): array
    {
        return [
            'boards_action.in' => __('sirsoft-board::validation.board_group.boards_action_invalid'),
            'target_group_id.required' => __('sirsoft-board::validation.board_group.target_group_required'),
            'target_group_id.not_in' => __('sirsoft-board::validation.board_group.target_group_invalid'),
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
            'boards_action' => __('sirsoft-board::validation.attributes.board_group.boards_action'),
            'target_group_id' => __('sirsoft-board::validation.attributes.board_group.target_group_id'),
        ];
    }
}
