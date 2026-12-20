<?php

namespace Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardGroupRepositoryInterface;

/**
 * 게시판 그룹 순서 저장 요청 검증 (`ReorderBoardsRequest` 와 같은 계약)
 *
 * 전체 그룹 id 를 새 순서로 받는다. 모달을 연 사이 그룹이 늘거나 줄었으면 거부한다. 전체 범위 판정은 서비스가 한다.
 */
class ReorderBoardGroupsRequest extends FormRequest
{
    use ProvidesFallbackRuleMessages;

    /**
     * 요청 권한을 확인합니다 (라우트 미들웨어 + 서비스가 판정).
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
            'group_ids' => ['required', 'array', 'min:1'],
            'group_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }

    /**
     * 받은 목록이 현재 그룹 집합과 같은지 확인합니다.
     *
     * @return array<int, callable> 추가 검증 콜백
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $received = array_map('intval', (array) $this->input('group_ids', []));
                sort($received);
                $current = app(BoardGroupRepositoryInterface::class)->allOrdered()->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();

                if ($received !== $current) {
                    $validator->errors()->add('group_ids', __('sirsoft-board::validation.board_group.reorder_stale'));
                }
            },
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
            'group_ids' => __('sirsoft-board::validation.attributes.board_group.group_ids'),
            'group_ids.*' => __('sirsoft-board::validation.attributes.board_group.group_ids'),
        ];
    }
}
