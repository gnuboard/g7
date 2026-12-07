<?php

namespace Modules\Sirsoft\Page\Http\Requests\Admin;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Sirsoft\Page\Http\Requests\Concerns\PlacementOptionRules;

/**
 * 화면 노출 항목 설정 수정 요청 — 자리와 페이지는 바꾸지 않고 표시 설정만 고친다.
 */
class UpdatePagePlacementRequest extends FormRequest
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
        return HookManager::applyFilters('sirsoft-page.placement.update_validation_rules', $this->placementOptionRules(), $this);
    }

    /**
     * 검증 오류 메시지
     *
     * @return array<string, string> 메시지
     */
    public function messages(): array
    {
        return $this->placementOptionMessages();
    }

    /**
     * 검증 오류에 사용할 사용자 친화적 필드명
     *
     * @return array<string, string> 필드명 → 표시 이름
     */
    public function attributes(): array
    {
        return [
            'is_active' => __('sirsoft-page::validation.attributes.placement.is_active'),
            'show_title' => __('sirsoft-page::validation.attributes.placement.show_title'),
            'show_more_link' => __('sirsoft-page::validation.attributes.placement.show_more_link'),
            'max_height' => __('sirsoft-page::validation.attributes.placement.max_height'),
            'empty_locale' => __('sirsoft-page::validation.attributes.placement.empty_locale'),
        ];
    }
}
