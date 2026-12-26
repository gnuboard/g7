<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Ecommerce\Enums\ProductDateType;
use Modules\Sirsoft\Ecommerce\Enums\ProductDisplayStatus;
use Modules\Sirsoft\Ecommerce\Enums\ProductPriceType;
use Modules\Sirsoft\Ecommerce\Enums\ProductSalesStatus;
use Modules\Sirsoft\Ecommerce\Enums\ProductTaxStatus;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;

/**
 * 상품 목록 조회 요청
 */
class ProductListRequest extends FormRequest
{
    /** 라벨 조건으로 한 번에 고를 수 있는 라벨 수 — 사용자 목록의 라벨 칩(최대 10개)과 같다 */
    public const MAX_LABEL_IDS = 10;

    /**
     * 권한 확인
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 전 입력을 정규화합니다.
     *
     * no_category / no_brand / with_options / include_descendants 를 boolean 으로 해석 가능한
     * 문자열('true','1','false','0' 등)로 받아도 실제 boolean 으로 정규화하여 boolean rule 통과 +
     * validated() 가 진짜 boolean 을 반환하도록 합니다. (레이아웃 외 직접 API 호출/북마크 URL ?no_category=true 도 안전 처리)
     *
     * boolean 으로 해석 불가능한 값(예: 'banana')은 정규화하지 않고 원본을 그대로 두어
     * boolean rule 이 거부(422)하도록 합니다.
     *
     * @return void 반환값 없음
     */
    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (['no_category', 'no_brand', 'with_options', 'include_descendants'] as $field) {
            if (! $this->has($field)) {
                continue;
            }

            // FILTER_NULL_ON_FAILURE: boolean 해석 불가 값은 null → 정규화 스킵(원본 유지 → boolean rule 거부)
            $normalized = filter_var(
                $this->input($field),
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE
            );

            if ($normalized !== null) {
                $merge[$field] = $normalized;
            }
        }

        if (! empty($merge)) {
            $this->merge($merge);
        }
    }

    /**
     * 유효성 검사 규칙
     *
     * @return array
     */
    public function rules(): array
    {
        $rules = [
            // 문자열 검색
            'search_field' => ['nullable', 'in:all,name,product_code,sku,barcode'],
            'search_keyword' => ['nullable', 'string', 'max:200'],

            // 카테고리 (다대다 관계)
            'category_id' => ['nullable', 'integer'],
            'no_category' => ['nullable', 'boolean'],
            // 분류 필터에 하위 분류 상품까지 넣는다(분류 「상품 순서」 창의 상품 찾기 — 그 순서 규칙이 하위 분류 상품을 받는다)
            'include_descendants' => ['nullable', 'boolean'],

            // 날짜
            'date_type' => ['nullable', Rule::in(ProductDateType::values())],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],

            // 판매상태 (다중선택)
            'sales_status' => ['nullable', 'array'],
            'sales_status.*' => ['string', Rule::in(ProductSalesStatus::values())],

            // 전시상태
            'display_status' => ['nullable', Rule::in(ProductDisplayStatus::values())],

            // 브랜드
            'brand_id' => ['nullable', 'integer'],
            'no_brand' => ['nullable', 'boolean'],

            // 라벨 (기간·사용 여부와 무관하게 붙어 있는 상품) — 여럿이면 고른 라벨이 모두 붙은 상품(사용자 목록의 라벨 칩과 같은 결합).
            // `label_id` 하나짜리는 예전 주소(라벨 관리 화면의 「붙은 상품 수」 링크·저장된 즐겨찾기)를 위해 그대로 받는다
            'label_id' => ['nullable', 'integer', Rule::exists(ProductLabel::class, 'id')],
            'label_ids' => ['nullable', 'array', 'max:'.self::MAX_LABEL_IDS],
            'label_ids.*' => ['integer', Rule::exists(ProductLabel::class, 'id')],

            // 과세여부
            'tax_status' => ['nullable', Rule::in(ProductTaxStatus::values())],

            // 가격 범위
            'price_type' => ['nullable', Rule::in(ProductPriceType::values())],
            'min_price' => ['nullable', 'integer', 'min:0'],
            'max_price' => ['nullable', 'integer', 'min:0'],

            // 재고 범위
            'min_stock' => ['nullable', 'integer'],
            'max_stock' => ['nullable', 'integer'],

            // 배송정책
            'shipping_policy_id' => ['nullable', 'integer'],

            // 옵션 상세 포함 여부 (기본 false — 목록은 개수/재고합계 집계만 내려준다)
            'with_options' => ['nullable', 'boolean'],

            // 정렬 및 페이지네이션
            'sort_by' => ['nullable', 'in:created_at,updated_at,selling_price,stock_quantity,name,view_count'],
            'sort_order' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];

        // 훅을 통한 validation rules 확장
        return HookManager::applyFilters('sirsoft-ecommerce.product.list_validation_rules', $rules, $this);
    }

    /**
     * 검증 오류 문구에 쓰는 필드 이름 — 라벨 조건
     *
     * @return array<string, string> 필드 이름
     */
    public function attributes(): array
    {
        $label = __('sirsoft-ecommerce::validation.bulk_label_attributes.label_ids');

        return [
            'label_id' => $label,
            'label_ids' => $label,
            'label_ids.*' => $label,
        ];
    }

    /**
     * 검증 오류 메시지 커스터마이징
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = [
            'search_field.in' => __('sirsoft-ecommerce::validation.list.search_field.in'),
            'search_keyword.string' => __('sirsoft-ecommerce::validation.list.search_keyword.string'),
            'search_keyword.max' => __('sirsoft-ecommerce::validation.list.search_keyword.max'),
            'category_id.integer' => __('sirsoft-ecommerce::validation.list.category_id.integer'),
            'no_category.boolean' => __('sirsoft-ecommerce::validation.list.no_category.boolean'),
            'include_descendants.boolean' => __('sirsoft-ecommerce::validation.list.include_descendants.boolean'),
            'date_type.in' => __('sirsoft-ecommerce::validation.list.date_type.in'),
            'start_date.date' => __('sirsoft-ecommerce::validation.list.start_date.date'),
            'end_date.date' => __('sirsoft-ecommerce::validation.list.end_date.date'),
            'end_date.after_or_equal' => __('sirsoft-ecommerce::validation.list.end_date.after_or_equal'),
            'sales_status.array' => __('sirsoft-ecommerce::validation.list.sales_status.array'),
            'sales_status.*.in' => __('sirsoft-ecommerce::validation.list.sales_status.in'),
            'display_status.in' => __('sirsoft-ecommerce::validation.list.display_status.in'),
            'brand_id.integer' => __('sirsoft-ecommerce::validation.list.brand_id.integer'),
            'no_brand.boolean' => __('sirsoft-ecommerce::validation.list.no_brand.boolean'),
            'label_id.integer' => __('sirsoft-ecommerce::validation.list.label_id.integer'),
            'label_id.exists' => __('sirsoft-ecommerce::validation.list.label_id.exists'),
            'label_ids.array' => __('sirsoft-ecommerce::validation.list.label_ids.array'),
            'label_ids.max' => __('sirsoft-ecommerce::validation.list.label_ids.max'),
            'label_ids.*.integer' => __('sirsoft-ecommerce::validation.list.label_ids.integer'),
            'label_ids.*.exists' => __('sirsoft-ecommerce::validation.list.label_ids.exists'),
            'tax_status.in' => __('sirsoft-ecommerce::validation.list.tax_status.in'),
            'price_type.in' => __('sirsoft-ecommerce::validation.list.price_type.in'),
            'min_price.integer' => __('sirsoft-ecommerce::validation.list.min_price.integer'),
            'min_price.min' => __('sirsoft-ecommerce::validation.list.min_price.min'),
            'max_price.integer' => __('sirsoft-ecommerce::validation.list.max_price.integer'),
            'max_price.min' => __('sirsoft-ecommerce::validation.list.max_price.min'),
            'min_stock.integer' => __('sirsoft-ecommerce::validation.list.min_stock.integer'),
            'max_stock.integer' => __('sirsoft-ecommerce::validation.list.max_stock.integer'),
            'shipping_policy_id.integer' => __('sirsoft-ecommerce::validation.list.shipping_policy_id.integer'),
            'with_options.boolean' => __('sirsoft-ecommerce::validation.list.with_options.boolean'),
            'sort_by.in' => __('sirsoft-ecommerce::validation.list.sort_by.in'),
            'sort_order.in' => __('sirsoft-ecommerce::validation.list.sort_order.in'),
            'per_page.integer' => __('sirsoft-ecommerce::validation.list.per_page.integer'),
            'per_page.min' => __('sirsoft-ecommerce::validation.list.per_page.min'),
            'per_page.max' => __('sirsoft-ecommerce::validation.list.per_page.max'),
            'page.integer' => __('sirsoft-ecommerce::validation.list.page.integer'),
            'page.min' => __('sirsoft-ecommerce::validation.list.page.min'),
        ];

        return HookManager::applyFilters('sirsoft-ecommerce.product.list_validation_messages', $messages, $this);
    }
}
