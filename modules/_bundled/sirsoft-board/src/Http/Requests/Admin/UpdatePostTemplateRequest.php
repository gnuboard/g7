<?php

namespace Modules\Sirsoft\Board\Http\Requests\Admin;

use App\Rules\LocaleRequiredTranslatable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Board\Enums\PostTemplateContentMode;

/**
 * 게시판 글쓰기 양식 수정 요청 검증
 *
 * 등록 요청과 **대칭**입니다 — 보내지 않은 키는 바꾸지 않고(`sometimes`), 보낸 키는 등록과 같은
 * 규칙을 받습니다. 한쪽만 느슨하면 수정 경로로 등록이 막는 값이 들어옵니다.
 *
 * 권한 체크는 라우트의 permission 미들웨어(`sirsoft-board.boards.update`)에서 수행합니다.
 */
class UpdatePostTemplateRequest extends FormRequest
{
    /**
     * 사용자가 이 요청을 수행할 권한이 있는지 확인
     *
     * @return bool 항상 true (권한은 미들웨어에서 검증)
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 전 데이터 전처리
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $data = $this->all();

        foreach (['is_default', 'is_active'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = filter_var($data[$field], FILTER_VALIDATE_BOOLEAN);
            }
        }

        $this->merge($data);
    }

    /**
     * 요청에 적용할 검증 규칙
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'array', new LocaleRequiredTranslatable(maxLength: 100)],
            'content' => ['sometimes', 'required', 'string', 'max:65535'],
            'content_mode' => ['sometimes', 'nullable', 'string', Rule::in(PostTemplateContentMode::values())],
            'is_default' => ['sometimes', 'nullable', 'boolean'],
            'is_active' => ['sometimes', 'nullable', 'boolean'],
            'sort_order' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }

    /**
     * 검증할 필드의 표시명
     *
     * @return array<string, string> 필드명 → 표시명
     */
    public function attributes(): array
    {
        return [
            'name' => __('sirsoft-board::validation.post_template_attributes.name'),
            'content' => __('sirsoft-board::validation.post_template_attributes.content'),
            'content_mode' => __('sirsoft-board::validation.post_template_attributes.content_mode'),
            'is_default' => __('sirsoft-board::validation.post_template_attributes.is_default'),
            'is_active' => __('sirsoft-board::validation.post_template_attributes.is_active'),
            'sort_order' => __('sirsoft-board::validation.post_template_attributes.sort_order'),
        ];
    }
}
