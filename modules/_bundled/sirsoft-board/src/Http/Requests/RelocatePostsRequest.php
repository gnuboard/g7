<?php

namespace Modules\Sirsoft\Board\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Board\Enums\RelocationAction;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesPostRelocation;

/**
 * 게시글 이동·복사 실행 요청 검증 (관리자·사용자 공용)
 *
 * 이동은 대상이 하나, 복사는 여럿이다. 없는 분류 대신 쓸 분류가 대상 게시판에 있는지는 서비스가 권한을 확인한 뒤 본다 —
 * 여기서 보면 권한 없는 게시판의 분류 이름을 맞혀 볼 수 있다.
 *
 * @since 1.3.3
 */
class RelocatePostsRequest extends FormRequest
{
    use ProvidesFallbackRuleMessages, ValidatesPostRelocation;

    /**
     * 사용자가 이 요청을 수행할 권한이 있는지 확인합니다.
     *
     * @return bool 항상 true (권한은 라우트와 서비스에서 검증)
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 요청에 적용할 검증 규칙
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::enum(RelocationAction::class)],
            ...$this->postIdRules(),
            'targets' => ['required', 'array', ...$this->targetCountRules()],
            'targets.*.board_id' => ['required', 'integer', 'distinct', $this->notSourceBoardRule()],
            'targets.*.missing_category' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * 검증 실패 메시지
     *
     * @return array<string, string> 규칙별 문구
     */
    public function messages(): array
    {
        return $this->relocationMessages('targets', 'targets.*.board_id');
    }

    /**
     * 오류 문구에 쓸 항목 이름
     *
     * @return array<string, string> 항목별 이름
     */
    public function attributes(): array
    {
        return [
            'action' => __('sirsoft-board::validation.attributes.post_relocate.action'),
            'ids' => __('sirsoft-board::validation.attributes.post_relocate.ids'),
            'ids.*' => __('sirsoft-board::validation.attributes.post_relocate.ids'),
            'targets' => __('sirsoft-board::validation.attributes.post_relocate.targets'),
            'targets.*.board_id' => __('sirsoft-board::validation.attributes.post_relocate.targets'),
            'targets.*.missing_category' => __('sirsoft-board::validation.attributes.post_relocate.missing_category'),
        ];
    }
}
