<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Public;

use App\Extension\HookManager;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 상품 목록 조회 요청 (공개)
 *
 * 카테고리, 브랜드, 검색어, 정렬, 가격 범위 등 필터링 파라미터를 검증합니다.
 */
class PublicProductListRequest extends FormRequest
{
    /** 한 번에 고를 수 있는 라벨 수 */
    public const MAX_LABELS = 10;

    /** 라벨 주소 이름 하나의 최대 글자 수 */
    private const LABEL_SLUG_MAX = 100;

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
     * 유효성 검사 규칙
     *
     * @return array
     */
    public function rules(): array
    {
        $rules = [
            'category_id' => ['nullable', 'integer'],
            'category_slug' => ['nullable', 'string', 'max:100'],
            'brand_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:200'],
            // default(기본순): 분류에 수동 순서가 있으면 그 순서 먼저, 없으면 latest 와 같다
            'sort' => ['nullable', 'string', 'in:default,latest,sales,reviews,price_asc,price_desc,views'],
            'min_price' => ['nullable', 'integer', 'min:0'],
            'max_price' => ['nullable', 'integer', 'min:0'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            // 품절 제외 (1 이면 판매상태 품절·활성 옵션 재고 전부 0 인 상품을 뺀다)
            'exclude_sold_out' => ['nullable', 'in:0,1'],
            // 라벨 — 주소 이름을 쉼표로 이은 글자. 여러 개면 모두 붙은 상품만(개수·조각 길이는 withValidator)
            'label' => ['nullable', 'string', 'max:1100', 'regex:/^[a-z0-9-]+(,[a-z0-9-]+)*$/'],
        ];

        // 훅을 통한 validation rules 확장
        return HookManager::applyFilters('sirsoft-ecommerce.product.public_list_validation_rules', $rules, $this);
    }

    /**
     * 라벨 개수와 주소 이름 하나의 길이를 확인합니다 (글자 전체 규칙으로는 가를 수 없는 조건).
     *
     * @param  Validator  $validator  검증기
     * @return void 반환값 없음
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->has('label')) {
                return;
            }

            $slugs = $this->labelSlugs();
            if (count($slugs) > self::MAX_LABELS) {
                $validator->errors()->add('label', __('sirsoft-ecommerce::validation.public_product.label.count', ['max' => self::MAX_LABELS]));
            }
            foreach ($slugs as $slug) {
                if (strlen($slug) > self::LABEL_SLUG_MAX) {
                    $validator->errors()->add('label', __('sirsoft-ecommerce::validation.public_product.label.max', ['max' => self::LABEL_SLUG_MAX]));
                    break;
                }
            }
        });
    }

    /**
     * 고른 라벨의 주소 이름을 돌려줍니다 (쉼표로 나눠 중복을 없앤 배열).
     *
     * @return array<int, string> 주소 이름 목록 (고르지 않았으면 빈 배열)
     */
    public function labelSlugs(): array
    {
        $value = $this->input('label');

        return is_string($value) && $value !== '' ? array_values(array_unique(explode(',', $value))) : [];
    }

    /**
     * 검증 필드 라벨
     *
     * @return array<string, string> 필드 라벨
     */
    public function attributes(): array
    {
        return [
            'label' => __('sirsoft-ecommerce::validation.public_list_attributes.label'),
            'exclude_sold_out' => __('sirsoft-ecommerce::validation.public_list_attributes.exclude_sold_out'),
        ];
    }

    /**
     * 검증 에러 메시지 정의
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = [
            'category_id.integer' => __('sirsoft-ecommerce::validation.public_product.category_id.integer'),
            'category_slug.string' => __('sirsoft-ecommerce::validation.public_product.category_slug.string'),
            'category_slug.max' => __('sirsoft-ecommerce::validation.public_product.category_slug.max'),
            'brand_id.integer' => __('sirsoft-ecommerce::validation.public_product.brand_id.integer'),
            'search.string' => __('sirsoft-ecommerce::validation.public_product.search.string'),
            'search.max' => __('sirsoft-ecommerce::validation.public_product.search.max'),
            'sort.in' => __('sirsoft-ecommerce::validation.public_product.sort.in'),
            'label.regex' => __('sirsoft-ecommerce::validation.public_product.label.regex'),
            'min_price.integer' => __('sirsoft-ecommerce::validation.public_product.min_price.integer'),
            'min_price.min' => __('sirsoft-ecommerce::validation.public_product.min_price.min'),
            'max_price.integer' => __('sirsoft-ecommerce::validation.public_product.max_price.integer'),
            'max_price.min' => __('sirsoft-ecommerce::validation.public_product.max_price.min'),
            'per_page.integer' => __('sirsoft-ecommerce::validation.public_product.per_page.integer'),
            'per_page.min' => __('sirsoft-ecommerce::validation.public_product.per_page.min'),
            'per_page.max' => __('sirsoft-ecommerce::validation.public_product.per_page.max'),
        ];

        return HookManager::applyFilters('sirsoft-ecommerce.product.public_list_validation_messages', $messages, $this);
    }
}
