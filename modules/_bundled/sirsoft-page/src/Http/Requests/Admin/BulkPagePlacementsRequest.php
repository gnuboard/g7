<?php

namespace Modules\Sirsoft\Page\Http\Requests\Admin;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Page\Models\PagePlacement;
use Modules\Sirsoft\Page\Services\PagePlacementService;

/**
 * 고른 화면 노출 항목 일괄 변경 요청 — 켜기, 끄기, 빼기.
 */
class BulkPagePlacementsRequest extends FormRequest
{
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
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer', 'distinct', Rule::exists(PagePlacement::class, 'id')],
            'action' => ['required', 'string', Rule::in(PagePlacementService::BULK_ACTIONS)],
        ];

        return HookManager::applyFilters('sirsoft-page.placement.bulk_validation_rules', $rules, $this);
    }

    /**
     * 검증 오류 메시지
     *
     * @return array<string, string> 메시지
     */
    public function messages(): array
    {
        return [
            'ids.required' => __('sirsoft-page::validation.placement.ids_required'),
            'ids.array' => __('sirsoft-page::validation.placement.ids_required'),
            'ids.min' => __('sirsoft-page::validation.placement.ids_required'),
            'ids.max' => __('sirsoft-page::validation.placement.ids_max', ['max' => 200]),
            'ids.*.integer' => __('sirsoft-page::validation.placement.ids_exists'),
            'ids.*.distinct' => __('sirsoft-page::validation.placement.ids_exists'),
            'ids.*.exists' => __('sirsoft-page::validation.placement.ids_exists'),
            'action.required' => __('sirsoft-page::validation.placement.action_in'),
            'action.in' => __('sirsoft-page::validation.placement.action_in'),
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
            'ids' => __('sirsoft-page::validation.attributes.placement.ids'),
            'ids.*' => __('sirsoft-page::validation.attributes.placement.ids'),
            'action' => __('sirsoft-page::validation.attributes.placement.action'),
        ];
    }
}
