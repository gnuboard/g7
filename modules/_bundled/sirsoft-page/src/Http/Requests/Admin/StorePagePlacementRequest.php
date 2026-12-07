<?php

namespace Modules\Sirsoft\Page\Http\Requests\Admin;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Page\Http\Requests\Concerns\PlacementOptionRules;
use Modules\Sirsoft\Page\Models\Page;
use Modules\Sirsoft\Page\Rules\PlacementLimitRule;

/**
 * 자리에 페이지 올리기 요청
 */
class StorePagePlacementRequest extends FormRequest
{
    use PlacementOptionRules;

    /**
     * 권한 체크는 라우트의 permission 미들웨어에서 수행됩니다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 요청에 적용할 검증 규칙
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        $rules = [
            'page_id' => ['bail', 'required', 'integer', Rule::exists(Page::class, 'id')],
            // 페이지가 정해진 뒤에 본다 — 상한과 중복 판정에 페이지가 필요하다
            'position' => ['bail', 'required', 'string', 'max:50', new PlacementLimitRule],
            ...$this->placementOptionRules(),
        ];

        return HookManager::applyFilters('sirsoft-page.placement.store_validation_rules', $rules, $this);
    }

    /**
     * 검증 오류 메시지
     *
     * @return array<string, string> 메시지
     */
    public function messages(): array
    {
        return [
            'page_id.required' => __('sirsoft-page::validation.placement.page_required'),
            'page_id.integer' => __('sirsoft-page::validation.placement.page_exists'),
            'page_id.exists' => __('sirsoft-page::validation.placement.page_exists'),
            'position.required' => __('sirsoft-page::validation.placement.position_required'),
            ...$this->placementOptionMessages(),
        ];
    }

    /**
     * 검증 오류에 사용할 사용자 친화적 필드명
     *
     * @return array<string, string> 필드명 → 표시 이름
     */
    public function attributes(): array
    {
        return [
            'page_id' => __('sirsoft-page::validation.attributes.placement.page_id'),
            'position' => __('sirsoft-page::validation.attributes.placement.position'),
            'is_active' => __('sirsoft-page::validation.attributes.placement.is_active'),
            'show_title' => __('sirsoft-page::validation.attributes.placement.show_title'),
            'show_more_link' => __('sirsoft-page::validation.attributes.placement.show_more_link'),
            'max_height' => __('sirsoft-page::validation.attributes.placement.max_height'),
            'empty_locale' => __('sirsoft-page::validation.attributes.placement.empty_locale'),
        ];
    }
}
