<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Extension\HookManager;
use App\Rules\LocaleRequiredTranslatable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 기획전 분류 등록·수정 요청
 */
class StoreExhibitionCategoryRequest extends FormRequest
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
     * 검증 규칙을 반환합니다 — 수정(PUT)은 보낸 칸만 검사한다.
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $isUpdate = $this->isMethod('PUT') || $this->isMethod('PATCH');
        $rules = [
            'name' => [$isUpdate ? 'sometimes' : 'required', 'array', new LocaleRequiredTranslatable(maxLength: 50)],
            'is_active' => ['sometimes', 'boolean'],
        ];

        return HookManager::applyFilters('sirsoft-ecommerce.exhibition_category.validation_rules', $rules, $this);
    }

    /**
     * 검증 속성 이름을 반환합니다.
     *
     * @return array<string, string> 속성 이름
     */
    public function attributes(): array
    {
        return ['name' => __('sirsoft-ecommerce::validation.exhibition.attributes.category_name')];
    }
}
