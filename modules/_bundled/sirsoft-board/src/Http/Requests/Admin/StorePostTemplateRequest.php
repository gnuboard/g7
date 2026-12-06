<?php

namespace Modules\Sirsoft\Board\Http\Requests\Admin;

use App\Rules\LocaleRequiredTranslatable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Board\Enums\PostTemplateContentMode;

/**
 * 게시판 글쓰기 양식 등록 요청 검증
 *
 * 권한 체크는 라우트의 permission 미들웨어(`sirsoft-board.boards.update`)에서 수행합니다.
 * 게시판당 개수 상한은 행 수를 세야 하므로 서비스가 판정합니다(`PostTemplateService::create`).
 */
class StorePostTemplateRequest extends FormRequest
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
     * Toggle 컴포넌트가 "on"/"off" 문자열을 보낼 수 있어 불리언으로 맞춥니다.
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
            // 양식 이름 — 게시판 이름과 같은 다국어 규약(사이트 기본 언어 값만 필수)
            'name' => ['required', 'array', new LocaleRequiredTranslatable(maxLength: 100)],
            // 본문 — mediumText 상한(65535바이트) 안쪽
            'content' => ['required', 'string', 'max:65535'],
            'content_mode' => ['nullable', 'string', Rule::in(PostTemplateContentMode::values())],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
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
