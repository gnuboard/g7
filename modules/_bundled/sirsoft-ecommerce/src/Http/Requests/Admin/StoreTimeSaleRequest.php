<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use App\Rules\LocaleRequiredTranslatable;
use App\Rules\TranslatableField;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Sirsoft\Ecommerce\Http\Requests\Concerns\NormalizesUnlimitedDiscountCap;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Rules\DiscountConditionRules;

/**
 * 타임세일 생성 요청
 *
 * 상품 줄은 세일가 또는 할인율 중 하나. 기간이 겹치는 다른 세일과 같은 상품은 서비스가 422 로 막는다.
 */
class StoreTimeSaleRequest extends FormRequest
{
    use NormalizesUnlimitedDiscountCap;

    /** 한 세일의 최대 상품 수 */
    public const MAX_PRODUCTS = 500;

    /**
     * 권한 판정은 라우트 미들웨어가 한다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 최대 할인액 0 은 빈칸(무제한)으로 저장합니다.
     *
     * @return void 반환값 없음
     */
    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (['grade_rates', 'products', 'conditions'] as $key) {
            if (is_array($this->input($key))) {
                $merge[$key] = $this->withUnlimitedCaps($this->input($key));
            }
        }
        $this->merge($merge);
    }

    /**
     * 검증 규칙
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        $amountMax = (float) config('sirsoft-ecommerce.limits.amount_max', 999999999);
        $rules = [
            'name' => ['required', 'array', new LocaleRequiredTranslatable(maxLength: 100)],
            'description' => ['nullable', 'array', new TranslatableField(maxLength: 500)],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'is_visible' => ['boolean'],
            // 세일 기본 방식: 세일가·정율·1개당 정액. 상품 줄 방식이 비면 이 방식을 따른다
            'discount_type' => ['required', 'string', Rule::in(['rate', 'price', 'fixed'])],
            'grade_rates' => ['nullable', 'array', 'max:20'],
            'grade_rates.*.grade_id' => ['required', 'integer', Rule::exists(MemberGrade::class, 'id')],
            // 등급 줄마다 율·1개당 정액을 섞는다. 최대 할인액은 줄마다 추가 할인의 상한(비우면 무제한)
            'grade_rates.*.discount_type' => ['nullable', 'string', Rule::in(['rate', 'fixed'])],
            'grade_rates.*.rate' => ['required_unless:grade_rates.*.discount_type,fixed', 'nullable', 'numeric', 'min:0', 'max:100'],
            'grade_rates.*.amount' => ['required_if:grade_rates.*.discount_type,fixed', 'nullable', 'numeric', 'min:0', 'max:'.$amountMax],
            'grade_rates.*.max_discount_amount' => ['nullable', 'numeric', 'min:0', 'max:'.$amountMax],
            'exclusive' => ['boolean'],
            'coupon_blocked' => ['boolean'],
            'quota_mode' => ['required', 'string', Rule::in(['none', 'limited'])],
            'sold_out_action' => ['required', 'string', Rule::in(['end_sale', 'regular_price'])],
            'per_user_limit' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'allow_guest' => ['boolean'],
            'badge_text' => ['nullable', 'array', new TranslatableField(maxLength: 20)],
            'notify_enabled' => ['boolean'],
            'rounding' => ['nullable', 'array'],
            'rounding.*.unit' => ['nullable', 'string', 'max:10'],
            'rounding.*.method' => ['nullable', 'string', Rule::in(['floor', 'round', 'ceil'])],
            'products' => ['required', 'array', 'min:1', 'max:'.self::MAX_PRODUCTS],
            'products.*.product_id' => ['required', 'integer', 'distinct', Rule::exists(Product::class, 'id')->whereNull('deleted_at')],
            // 상품 줄 할인 방식 — 줄마다 세일가·정율·정액을 고른다. 비우면 세일 방식
            'products.*.discount_type' => ['nullable', 'string', Rule::in(['rate', 'price', 'fixed'])],
            'products.*.sale_price' => ['nullable', 'numeric', 'min:0'],
            'products.*.discount_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'products.*.discount_amount' => ['nullable', 'numeric', 'min:0', 'max:'.$amountMax],
            'products.*.max_discount_amount' => ['nullable', 'numeric', 'min:0', 'max:'.$amountMax],
            'products.*.quota' => ['nullable', 'integer', 'min:1', 'required_if:quota_mode,limited'],
            'products.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ];
        // 공통 조건 — ID 존재·범위·형식
        $rules += DiscountConditionRules::rules('conditions');

        return HookManager::applyFilters('sirsoft-ecommerce.time_sale.store_validation_rules', $rules, $this);
    }

    /**
     * 상품 줄마다 그 줄 방식(없으면 세일 방식)의 값이 있어야 한다 — 세일가·정율·1개당 정액.
     *
     * @param  Validator  $validator  검증기
     * @return void 반환값 없음
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $saleType = $this->input('discount_type');
            foreach ((array) $this->input('products', []) as $i => $row) {
                $lineType = $row['discount_type'] ?? null;
                $type = is_string($lineType) && in_array($lineType, ['rate', 'price', 'fixed'], true) ? $lineType : $saleType;
                $hasPrice = isset($row['sale_price']) && $row['sale_price'] !== '';
                $hasRate = isset($row['discount_rate']) && $row['discount_rate'] !== '' && (float) $row['discount_rate'] > 0;
                $hasAmount = isset($row['discount_amount']) && $row['discount_amount'] !== '' && (float) $row['discount_amount'] > 0;
                $field = match ($type) {
                    'price' => $hasPrice ? null : 'sale_price',
                    'fixed' => $hasAmount ? null : 'discount_amount',
                    default => $hasRate ? null : 'discount_rate',
                };
                if ($field !== null) {
                    $v->errors()->add("products.$i.".$field, __('sirsoft-ecommerce::validation.time_sale.product_value_required'));
                }
            }
        });
    }

    /**
     * 서비스에 넘길 값 — 화면은 기간을 사이트 시간대(datetime-local)로 보내므로 UTC 로 바꾼다(기획전 요청과 같은 규칙).
     * 바꾸지 않으면 저장할 때마다 사이트 시간대 차만큼 기간이 밀린다.
     *
     * @return array<string, mixed> 저장 값
     */
    public function toServiceData(): array
    {
        $data = $this->validated();
        foreach (['starts_at', 'ends_at'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = $data[$key] === null ? null : TimezoneHelper::fromSiteDateTime((string) $data[$key]);
            }
        }

        return $data;
    }

    /**
     * 조건부 필수 안내 — 기본 문구는 고른 값의 내부 이름(limited·member …)을 그대로 보인다.
     *
     * @return array<string, string> 문구
     */
    public function messages(): array
    {
        return [
            'products.*.quota.required_if' => __('sirsoft-ecommerce::validation.time_sale.quota_required'),
            'grade_rates.*.amount.required_if' => __('sirsoft-ecommerce::validation.time_sale.grade_amount_required'),
            'grade_rates.*.rate.required_unless' => __('sirsoft-ecommerce::validation.time_sale.grade_rate_required'),
        ];
    }

    /**
     * 속성 이름
     *
     * @return array<string, string> 이름
     */
    public function attributes(): array
    {
        $a = fn (string $key) => __('sirsoft-ecommerce::validation.attributes.time_sale.'.$key);

        return [
            'name' => $a('name'),
            'starts_at' => $a('starts_at'),
            'ends_at' => $a('ends_at'),
            'discount_type' => $a('discount_type'),
            'quota_mode' => $a('quota_mode'),
            'sold_out_action' => $a('sold_out_action'),
            'per_user_limit' => $a('per_user_limit'),
            'products' => $a('products'),
            'products.*.product_id' => $a('product'),
            'products.*.discount_type' => $a('product_discount_type'),
            'products.*.sale_price' => $a('sale_price'),
            'products.*.discount_rate' => $a('discount_rate'),
            'products.*.discount_amount' => $a('discount_amount'),
            'products.*.max_discount_amount' => $a('max_discount_amount'),
            'products.*.quota' => $a('quota'),
            'is_visible' => $a('is_visible'),
            'grade_rates' => $a('grade_rates'),
            'grade_rates.*.grade_id' => $a('grade_rate_grade'),
            'grade_rates.*.rate' => $a('grade_rate'),
            'grade_rates.*.discount_type' => $a('grade_rate_type'),
            'grade_rates.*.amount' => $a('grade_rate_amount'),
            'grade_rates.*.max_discount_amount' => $a('grade_rate_max'),
            'conditions' => $a('conditions'),
            'exclusive' => $a('exclusive'),
            'coupon_blocked' => $a('coupon_blocked'),
            'allow_guest' => $a('allow_guest'),
            'badge_text' => $a('badge_text'),
            'notify_enabled' => $a('notify_enabled'),
            'rounding' => $a('rounding'),
            'rounding.*.unit' => $a('rounding_unit'),
            'rounding.*.method' => $a('rounding_method'),
            'products.*.sort_order' => $a('sort_order'),
        ] + DiscountConditionRules::attributes('conditions');
    }
}
