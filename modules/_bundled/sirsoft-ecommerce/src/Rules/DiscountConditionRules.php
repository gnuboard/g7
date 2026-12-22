<?php

namespace Modules\Sirsoft\Ecommerce\Rules;

use Illuminate\Validation\Rule;
use Modules\Sirsoft\Ecommerce\Models\Brand;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;
use Modules\Sirsoft\Ecommerce\Services\PaymentMethodResolver;

/**
 * 공통 조건 `DiscountConditionSet` 저장 검증 규칙 묶음.
 *
 * 타임세일·기획전 할인·쿠폰·등급 상시할인 FormRequest 가 같은 묶음을 쓴다 — ID 존재·범위·형식. 형식이 깨진 값(예: 날짜가
 * 아닌 기간)이 저장되면 계산 때 평가기가 예외를 내므로 저장 단계에서 막는다.
 */
final class DiscountConditionRules
{
    /** 기기 값 */
    public const DEVICES = ['desktop', 'mobile', 'tablet'];

    /** 반복 종류 */
    public const RECURRENCE_TYPES = ['none', 'monthly_days', 'weekdays'];

    /**
     * 조건 묶음 검증 규칙을 반환합니다.
     *
     * @param  string  $prefix  조건 필드 경로 (예: `conditions`, `discount_rules.*.conditions`, `sections.*.discount.conditions`)
     * @return array<string, mixed> 규칙
     */
    public static function rules(string $prefix = 'conditions'): array
    {
        $amountMax = (float) config('sirsoft-ecommerce.limits.amount_max', 999999999);
        $idList = ['nullable', 'array', 'max:500'];

        return [
            $prefix => ['nullable', 'array'],
            $prefix.'.targets' => ['nullable', 'array'],
            $prefix.'.targets.product_ids' => $idList,
            $prefix.'.targets.product_ids.*' => ['integer', Rule::exists(Product::class, 'id')],
            $prefix.'.targets.category_ids' => $idList,
            $prefix.'.targets.category_ids.*' => ['integer', Rule::exists(Category::class, 'id')],
            $prefix.'.targets.exhibition_ids' => $idList,
            $prefix.'.targets.exhibition_ids.*' => ['integer', Rule::exists(Exhibition::class, 'id')],
            $prefix.'.targets.brand_ids' => $idList,
            $prefix.'.targets.brand_ids.*' => ['integer', Rule::exists(Brand::class, 'id')],
            $prefix.'.targets.label_ids' => $idList,
            $prefix.'.targets.label_ids.*' => ['integer', Rule::exists(ProductLabel::class, 'id')],
            $prefix.'.excludes' => ['nullable', 'array'],
            $prefix.'.excludes.product_ids' => $idList,
            $prefix.'.excludes.product_ids.*' => ['integer', Rule::exists(Product::class, 'id')],
            $prefix.'.excludes.category_ids' => $idList,
            $prefix.'.excludes.category_ids.*' => ['integer', Rule::exists(Category::class, 'id')],
            $prefix.'.excludes.brand_ids' => $idList,
            $prefix.'.excludes.brand_ids.*' => ['integer', Rule::exists(Brand::class, 'id')],
            $prefix.'.exclude_already_discounted' => ['nullable', 'boolean'],
            $prefix.'.period' => ['nullable', 'array'],
            $prefix.'.period.from' => ['nullable', 'date'],
            $prefix.'.period.to' => ['nullable', 'date', 'after_or_equal:'.$prefix.'.period.from'],
            $prefix.'.recurrence' => ['nullable', 'array'],
            $prefix.'.recurrence.type' => ['nullable', 'string', Rule::in(self::RECURRENCE_TYPES)],
            $prefix.'.recurrence.days' => ['nullable', 'array', 'max:31'],
            $prefix.'.recurrence.days.*' => ['integer', 'min:1', 'max:31'],
            $prefix.'.time_window' => ['nullable', 'array'],
            $prefix.'.time_window.from' => ['nullable', 'date_format:H:i'],
            $prefix.'.time_window.to' => ['nullable', 'date_format:H:i'],
            $prefix.'.birthday_month' => ['nullable', 'boolean'],
            $prefix.'.min_amount' => ['nullable', 'numeric', 'min:0', 'max:'.$amountMax],
            $prefix.'.min_quantity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            $prefix.'.max_discount_per_order' => ['nullable', 'numeric', 'min:0', 'max:'.$amountMax],
            $prefix.'.max_discount_per_member_month' => ['nullable', 'numeric', 'min:0', 'max:'.$amountMax],
            $prefix.'.payment_methods' => ['nullable', 'array', 'max:50'],
            $prefix.'.payment_methods.*' => ['string', Rule::in(app(PaymentMethodResolver::class)->allValidIds())],
            $prefix.'.shipping_countries' => ['nullable', 'array', 'max:300'],
            $prefix.'.shipping_countries.*' => ['string', 'regex:/^[A-Za-z]{2}$/'],
            $prefix.'.devices' => ['nullable', 'array', 'max:3'],
            $prefix.'.devices.*' => ['string', Rule::in(self::DEVICES)],
        ];
    }

    /**
     * 조건 묶음 칸의 표시 이름을 반환합니다 — rules() 와 같은 키 (validation.md 「트레이트로 규칙을 나눠 쓸 때」).
     *
     * 요청의 attributes() 는 자기 키 배열에 `+ DiscountConditionRules::attributes($prefix)` 로 합친다(요청 고유 키가 앞선다).
     *
     * @param  string  $prefix  조건 필드 경로 (rules() 와 같은 값)
     * @return array<string, string> 필드 키 → 표시 이름
     */
    public static function attributes(string $prefix = 'conditions'): array
    {
        $paths = [
            '' => 'conditions',
            '.targets' => 'targets',
            '.targets.product_ids' => 'target_product_ids',
            '.targets.product_ids.*' => 'target_product_ids',
            '.targets.category_ids' => 'target_category_ids',
            '.targets.category_ids.*' => 'target_category_ids',
            '.targets.exhibition_ids' => 'target_exhibition_ids',
            '.targets.exhibition_ids.*' => 'target_exhibition_ids',
            '.targets.brand_ids' => 'target_brand_ids',
            '.targets.brand_ids.*' => 'target_brand_ids',
            '.targets.label_ids' => 'target_label_ids',
            '.targets.label_ids.*' => 'target_label_ids',
            '.excludes' => 'excludes',
            '.excludes.product_ids' => 'exclude_product_ids',
            '.excludes.product_ids.*' => 'exclude_product_ids',
            '.excludes.category_ids' => 'exclude_category_ids',
            '.excludes.category_ids.*' => 'exclude_category_ids',
            '.excludes.brand_ids' => 'exclude_brand_ids',
            '.excludes.brand_ids.*' => 'exclude_brand_ids',
            '.exclude_already_discounted' => 'exclude_already_discounted',
            '.period' => 'period',
            '.period.from' => 'period_from',
            '.period.to' => 'period_to',
            '.recurrence' => 'recurrence',
            '.recurrence.type' => 'recurrence_type',
            '.recurrence.days' => 'recurrence_days',
            '.recurrence.days.*' => 'recurrence_days',
            '.time_window' => 'time_window',
            '.time_window.from' => 'time_window_from',
            '.time_window.to' => 'time_window_to',
            '.birthday_month' => 'birthday_month',
            '.min_amount' => 'min_amount',
            '.min_quantity' => 'min_quantity',
            '.max_discount_per_order' => 'max_discount_per_order',
            '.max_discount_per_member_month' => 'max_discount_per_member_month',
            '.payment_methods' => 'payment_methods',
            '.payment_methods.*' => 'payment_methods',
            '.shipping_countries' => 'shipping_countries',
            '.shipping_countries.*' => 'shipping_countries',
            '.devices' => 'devices',
            '.devices.*' => 'devices',
        ];

        $attributes = [];
        foreach ($paths as $path => $key) {
            $attributes[$prefix.$path] = __('sirsoft-ecommerce::validation.attributes.discount_condition.'.$key);
        }

        return $attributes;
    }
}
