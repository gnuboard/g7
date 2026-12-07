<?php

namespace Modules\Sirsoft\Page\Http\Requests\Admin;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Page\Models\PagePlacement;
use Modules\Sirsoft\Page\Rules\RegisteredPlacementPosition;

/**
 * 자리 안 순서 변경 요청 — 등록된 자리의, 그 자리에 올라가 있는 항목만 받는다.
 */
class ReorderPagePlacementsRequest extends FormRequest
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
        $position = is_string($this->input('position')) ? $this->input('position') : '';

        $rules = [
            'position' => ['bail', 'required', 'string', 'max:50', new RegisteredPlacementPosition],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct', Rule::exists(PagePlacement::class, 'id')->where('position', $position)],
        ];

        return HookManager::applyFilters('sirsoft-page.placement.reorder_validation_rules', $rules, $this);
    }

    /**
     * 검증 오류 메시지
     *
     * @return array<string, string> 메시지
     */
    public function messages(): array
    {
        return [
            'position.required' => __('sirsoft-page::validation.placement.position_required'),
            'ids.required' => __('sirsoft-page::validation.placement.ids_required'),
            'ids.array' => __('sirsoft-page::validation.placement.ids_required'),
            'ids.min' => __('sirsoft-page::validation.placement.ids_required'),
            'ids.*.integer' => __('sirsoft-page::validation.placement.ids_exists'),
            'ids.*.distinct' => __('sirsoft-page::validation.placement.ids_exists'),
            'ids.*.exists' => __('sirsoft-page::validation.placement.ids_exists'),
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
            'position' => __('sirsoft-page::validation.attributes.placement.position'),
            'ids' => __('sirsoft-page::validation.attributes.placement.ids'),
            'ids.*' => __('sirsoft-page::validation.attributes.placement.ids'),
        ];
    }
}
