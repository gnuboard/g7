<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Rules\ProductInCategoryScope;

/**
 * 분류 안 상품 순서 저장 요청
 *
 * 본문 `{product_ids: [..]}` 는 전체 교체다 — 배열 순서가 진열 순서이고, 빈 배열이면 순서 지정을 해제한다.
 * 담을 수 있는 상품은 그 분류 또는 하위 분류에 속한 상품이고, 분류당 최대 100개다.
 */
class UpdateCategoryProductOrderRequest extends FormRequest
{
    /** 분류 하나에 순서를 지정할 수 있는 상품 수 상한 */
    public const MAX_PRODUCTS = 100;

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
     * 요청에 적용할 검증 규칙을 반환합니다.
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $category = $this->route('category');
        $categoryId = $category instanceof Category ? (int) $category->id : (int) $category;

        $rules = [
            'product_ids' => ['present', 'array', 'max:'.self::MAX_PRODUCTS],
            'product_ids.*' => [
                'integer',
                'distinct',
                Rule::exists(Product::class, 'id')->whereNull('deleted_at'),
                new ProductInCategoryScope($categoryId),
            ],
        ];

        return HookManager::applyFilters('sirsoft-ecommerce.category.product_order_validation_rules', $rules, $this);
    }

    /**
     * 검증 에러 메시지를 반환합니다.
     *
     * @return array<string, string> 메시지
     */
    public function messages(): array
    {
        return [
            'product_ids.present' => __('sirsoft-ecommerce::validation.category_product_order.product_ids.required'),
            'product_ids.array' => __('sirsoft-ecommerce::validation.category_product_order.product_ids.required'),
            'product_ids.max' => __('sirsoft-ecommerce::validation.category_product_order.product_ids.max'),
            'product_ids.*.integer' => __('sirsoft-ecommerce::validation.category_product_order.product_ids.exists'),
            'product_ids.*.distinct' => __('sirsoft-ecommerce::validation.category_product_order.product_ids.distinct'),
            'product_ids.*.exists' => __('sirsoft-ecommerce::validation.category_product_order.product_ids.exists'),
        ];
    }

    /**
     * 검증 속성 이름을 반환합니다.
     *
     * @return array<string, string> 속성 이름
     */
    public function attributes(): array
    {
        return [
            'product_ids' => __('sirsoft-ecommerce::validation.category_product_order.attributes.product_ids'),
            'product_ids.*' => __('sirsoft-ecommerce::validation.category_product_order.attributes.product_ids'),
        ];
    }
}
