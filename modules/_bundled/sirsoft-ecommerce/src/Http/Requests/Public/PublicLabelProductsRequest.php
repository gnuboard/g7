<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Public;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 라벨 상품 묶음 조회 요청 (공개 — 「라벨 상품 진열」 블록)
 *
 * 라벨을 비우거나 없는 라벨을 주면 오류가 아니라 빈 묶음이다(편집기에서 라벨을 정하기 전 상태).
 */
class PublicLabelProductsRequest extends FormRequest
{
    /** 개수를 비웠을 때의 기본값 */
    public const DEFAULT_LIMIT = 8;

    /** 한 번에 싣는 최대 개수 — 넘으면 이 값으로 자른다 */
    public const MAX_LIMIT = 24;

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
            'label' => ['nullable', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'string', 'in:default,latest,sales,reviews,price_asc,price_desc'],
        ];

        return HookManager::applyFilters('sirsoft-ecommerce.product.public_label_products_validation_rules', $rules, $this);
    }

    /**
     * 검증 속성 이름을 반환합니다.
     *
     * @return array<string, string> 속성 이름
     */
    public function attributes(): array
    {
        return [
            'label' => __('sirsoft-ecommerce::validation.public_list_attributes.label'),
            'limit' => __('sirsoft-ecommerce::validation.public_list_attributes.limit'),
            'sort' => __('sirsoft-ecommerce::validation.public_list_attributes.sort'),
        ];
    }

    /**
     * 검증 문구를 반환합니다.
     *
     * @return array<string, string> 검증 문구
     */
    public function messages(): array
    {
        return [
            'label.max' => __('sirsoft-ecommerce::validation.public_product.label.max'),
            'limit.integer' => __('sirsoft-ecommerce::validation.public_product.limit.integer'),
            'limit.min' => __('sirsoft-ecommerce::validation.public_product.limit.min'),
            'sort.in' => __('sirsoft-ecommerce::validation.public_product.sort.in'),
        ];
    }

    /**
     * 조회할 개수를 돌려줍니다 (비우면 8, 24 초과는 24).
     *
     * @return int 개수
     */
    public function limit(): int
    {
        return min((int) ($this->validated('limit') ?? self::DEFAULT_LIMIT), self::MAX_LIMIT);
    }
}
