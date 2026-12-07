<?php

namespace Modules\Sirsoft\Page\Http\Requests\Admin;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Sirsoft\Page\Http\Requests\Concerns\PlacementOptionRules;
use Modules\Sirsoft\Page\Rules\PlacementLimitRule;

/**
 * 페이지 수정 화면의 자리 지정 일괄 저장 요청 — 보낸 자리는 올리거나 설정을 고치고, 보내지 않은 등록된 자리에서는 뺀다.
 */
class SavePagePlacementsForPageRequest extends FormRequest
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
        $pageId = is_numeric($this->route('page')) ? (int) $this->route('page') : null;

        $rules = [
            'placements' => ['present', 'array', 'max:50'],
            // 이미 올라가 있는 자리는 설정만 고치는 것이라 상한과 무관하게 통과한다
            'placements.*.position' => ['bail', 'required', 'string', 'max:50', 'distinct', new PlacementLimitRule($pageId, allowExisting: true)],
            ...$this->placementOptionRules('placements.*.'),
        ];

        return HookManager::applyFilters('sirsoft-page.placement.sync_validation_rules', $rules, $this);
    }

    /**
     * 검증 오류 메시지
     *
     * @return array<string, string> 메시지
     */
    public function messages(): array
    {
        return [
            'placements.present' => __('sirsoft-page::validation.placement.placements_required'),
            'placements.array' => __('sirsoft-page::validation.placement.placements_required'),
            'placements.*.position.required' => __('sirsoft-page::validation.placement.position_required'),
            'placements.*.position.distinct' => __('sirsoft-page::validation.placement.duplicate'),
            ...$this->placementOptionMessages('placements.*.'),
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
            'placements' => __('sirsoft-page::validation.attributes.placement.placements'),
            'placements.*.position' => __('sirsoft-page::validation.attributes.placement.position'),
            'placements.*.is_active' => __('sirsoft-page::validation.attributes.placement.is_active'),
            'placements.*.show_title' => __('sirsoft-page::validation.attributes.placement.show_title'),
            'placements.*.show_more_link' => __('sirsoft-page::validation.attributes.placement.show_more_link'),
            'placements.*.max_height' => __('sirsoft-page::validation.attributes.placement.max_height'),
            'placements.*.empty_locale' => __('sirsoft-page::validation.attributes.placement.empty_locale'),
        ];
    }
}
