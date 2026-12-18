<?php

namespace Modules\Sirsoft\Board\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Board\Enums\RelocationAction;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesPostRelocation;

/**
 * 게시글 이동·복사 사전 점검 요청 검증 (관리자·사용자 공용)
 *
 * 글 번호에 exists 규칙을 두지 않는다 — 없는 글은 서비스가 건너뛰고 사유를 응답에 싣는다.
 * 대상 게시판의 유무와 권한은 서비스가 같은 거절(403)로 답한다.
 *
 * @since 1.3.3
 */
class RelocatePreflightRequest extends FormRequest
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
            'target_board_ids' => ['required', 'array', ...$this->targetCountRules()],
            'target_board_ids.*' => ['required', 'integer', 'distinct', $this->notSourceBoardRule()],
        ];
    }

    /**
     * 검증 실패 메시지
     *
     * @return array<string, string> 규칙별 문구
     */
    public function messages(): array
    {
        return $this->relocationMessages('target_board_ids', 'target_board_ids.*');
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
            'target_board_ids' => __('sirsoft-board::validation.attributes.post_relocate.targets'),
            'target_board_ids.*' => __('sirsoft-board::validation.attributes.post_relocate.targets'),
        ];
    }
}
