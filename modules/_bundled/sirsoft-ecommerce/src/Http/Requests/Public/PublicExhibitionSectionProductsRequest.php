<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Public;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 기획전 상품 묶음 「더보기」 요청 — limit 기본 20·최대 60
 */
class PublicExhibitionSectionProductsRequest extends FormRequest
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
            'offset' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:60'],
        ];

        return HookManager::applyFilters('sirsoft-ecommerce.exhibition.section_products_validation_rules', $rules, $this);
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
            'offset' => $a('offset'),
            'limit' => $a('limit'),
        ];
    }
}
