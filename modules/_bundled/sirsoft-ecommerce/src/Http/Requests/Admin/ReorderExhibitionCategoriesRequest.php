<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionCategory;

/**
 * 기획전 분류 순서 저장 요청 — 본문 `{ids: [..]}`, 배열 순서가 탭 순서
 */
class ReorderExhibitionCategoriesRequest extends FormRequest
{
    /**
     * 권한은 라우트의 permission 미들웨어가 확인합니다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙을 반환합니다.
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $rules = [
            'ids' => ['required', 'array', 'max:200'],
            'ids.*' => ['integer', 'distinct', Rule::exists(ExhibitionCategory::class, 'id')],
        ];

        return HookManager::applyFilters('sirsoft-ecommerce.exhibition_category.reorder_validation_rules', $rules, $this);
    }

    /**
     * 검증 속성 이름을 반환합니다.
     *
     * @return array<string, string> 속성 이름
     */
    public function attributes(): array
    {
        $a = fn (string $key) => __('sirsoft-ecommerce::validation.exhibition.attributes.'.$key);

        return [
            'ids' => $a('category_order'),
            'ids.*' => $a('category_order'),
        ];
    }
}
