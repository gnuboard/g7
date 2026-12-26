<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueCondition;
use Modules\Sirsoft\Ecommerce\Http\Resources\Traits\HasMultiCurrencyPrices;
use Modules\Sirsoft\Ecommerce\Services\BirthdayFieldResolver;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Support\MemberDisplayName;

/**
 * 쿠폰 API 리소스
 */
class CouponResource extends BaseApiResource
{
    use HasMultiCurrencyPrices;

    /**
     * 등록자 이름 칸(`created_by_name`)과 실명 보조 칸을 만듭니다.
     *
     * @param  Request  $request  요청
     * @return array<string, string> `created_by_name` (없으면 `-`) 과, 실을 수 있을 때만 `created_by_real_name`
     */
    private function creatorNameFields($request): array
    {
        $creator = $this->created_by && $this->resource->relationLoaded('creator') ? $this->resource->creator : null;
        $fields = MemberDisplayName::staffFields($creator, $request, 'created_by_name');
        $fields['created_by_name'] ??= '-';

        return $fields;
    }

    /**
     * 생일 항목이 지정되어 있는지 반환합니다. (항목 정의는 코어 레지스트리가 캐시한다)
     *
     * @return bool 지정되어 있으면 true
     */
    private static function birthdayFieldConfigured(): bool
    {
        return app(BirthdayFieldResolver::class)->isConfigured();
    }

    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array<string, mixed> 쿠폰 리소스 배열 (다통화 환산 필드 포함)
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'localized_name' => $this->getLocalizedName(),
            'description' => $this->description,
            'localized_description' => $this->getLocalizedDescription(),

            // 적용 대상
            'target_type' => $this->target_type?->value,
            'target_type_label' => $this->target_type?->label(),
            'target_type_badge_color' => $this->target_type?->badgeColor(),

            // 할인 정보
            'discount_type' => $this->discount_type?->value,
            'discount_type_label' => $this->discount_type?->label(),
            // 정액 할인은 통화 금액이므로 기본 통화 자릿수로 정규화 (정률은 % 값이라 그대로)
            'discount_value' => $this->discount_type === CouponDiscountType::FIXED
                ? $this->roundToBaseCurrency($this->discount_value)
                : $this->discount_value,
            'discount_max_amount' => $this->discount_max_amount !== null
                ? $this->roundToBaseCurrency($this->discount_max_amount) : null,
            'min_order_amount' => $this->min_order_amount !== null
                ? $this->roundToBaseCurrency($this->min_order_amount) : null,
            'benefit_formatted' => $this->benefit_formatted,

            // 다통화 환산 (A1-④) — 정액(fixed)만 환산, 정률(rate)은 통화 무관 → null
            'multi_currency_discount_value' => $this->discount_type === CouponDiscountType::FIXED
                ? $this->buildMultiCurrencyPrices($this->discount_value ?? 0)
                : null,
            'multi_currency_min_order_amount' => ($this->min_order_amount ?? 0) > 0
                ? $this->buildMultiCurrencyPrices($this->min_order_amount)
                : null,
            'multi_currency_discount_max_amount' => ($this->discount_max_amount ?? 0) > 0
                ? $this->buildMultiCurrencyPrices($this->discount_max_amount)
                : null,

            // 발급 설정
            'issue_method' => $this->issue_method?->value,
            'issue_method_label' => $this->issue_method?->label(),
            'issue_method_badge_color' => $this->issue_method?->badgeColor(),
            'issue_condition' => $this->issue_condition?->value,
            'issue_condition_label' => $this->issue_condition?->label(),
            'issue_condition_badge_color' => $this->issue_condition?->badgeColor(),
            'issue_status' => $this->issue_status?->value,
            'issue_status_label' => $this->issue_status?->label(),
            'issue_status_badge_color' => $this->issue_status?->badgeColor(),

            // 발급 수량
            'total_quantity' => $this->total_quantity,
            'issued_count' => $this->issued_count,
            'per_user_limit' => $this->per_user_limit,
            'issue_count_formatted' => $this->issue_count_formatted,

            // 유효기간
            'valid_type' => $this->valid_type,
            'valid_days' => $this->valid_days,
            'valid_from' => $this->formatDateStringForSite($this->valid_from),
            'valid_to' => $this->formatDateStringForSite($this->valid_to),
            'valid_period_formatted' => $this->valid_period_formatted,

            // 발급기간 (datetime-local 입력 호환)
            'issue_from' => $this->formatDateTimeLocalStringForSite($this->issue_from),
            'issue_to' => $this->formatDateTimeLocalStringForSite($this->issue_to),
            'issue_period_formatted' => $this->issue_period_formatted,

            // 기타 설정
            'is_combinable' => $this->is_combinable,
            // 대상 등급·공통 조건·판매가 할인 상품 허용·정기 주기
            'target_grade_ids' => $this->target_grade_ids ?? [],
            'target_grade_badges' => app(MemberGradeService::class)->badgesOf($this->target_grade_ids),
            'conditions' => $this->conditions,
            'allow_on_sale_discounted' => (bool) ($this->allow_on_sale_discounted ?? true),
            'show_in_product_price' => (bool) ($this->show_in_product_price ?? true),
            'periodic_cycle' => $this->periodic_cycle,
            'target_scope' => $this->target_scope?->value,
            'target_scope_label' => $this->target_scope?->label(),

            // 자동발급·발급 알림 — 모델은 이 세 칸을 직렬화에서 숨기고, 관리자 응답만 여기서 싣는다
            'first_purchase_trigger_status' => $this->issue_condition === CouponIssueCondition::FIRST_PURCHASE
                ? $this->resource->firstPurchaseTrigger()->value
                : null,
            'first_purchase_trigger_label' => $this->issue_condition === CouponIssueCondition::FIRST_PURCHASE
                ? $this->resource->firstPurchaseTrigger()->label()
                : null,
            'notify_enabled' => (bool) $this->notify_enabled,
            'notify_marketing_only' => (bool) $this->notify_marketing_only,
            'notification_type' => $this->id ? $this->resource->notificationType() : null,
            // 「생일로 쓸 회원 항목」 지정 여부 — 폼 경고(조건을 생일로 바꿀 때도)·목록 배지(생일 쿠폰만) 근거
            'birthday_field_configured' => self::birthdayFieldConfigured(),

            // 상태
            'is_issuable' => $this->isIssuable(),

            // 날짜
            'created_at' => $this->formatDateTimeStringForUser($this->created_at),
            'updated_at' => $this->formatDateTimeStringForUser($this->updated_at),

            // 등록자 정보 (플랫 필드 — 레이아웃에서 등록자 컬럼 표시용)
            'created_by' => $this->created_by ? $this->whenLoaded('creator', fn () => $this->creator->uuid) : null,
            // 등록자 이름은 표시 이름이다(관리자 화면은 이커머스 관리자 영역). 실명은 회원 조회 권한이 있는 관리자에게만
            // `created_by_real_name` 으로 더해진다. 등록자가 없거나 보일 이름이 없으면 종전처럼 `-` 다.
            ...$this->creatorNameFields($request),
            'created_by_email' => $this->created_by ? $this->whenLoaded('creator', fn () => $this->creator->email) : null,

            // 관계
            'creator' => $this->whenLoaded('creator', function () use ($request) {
                return [
                    'uuid' => $this->creator->uuid,
                    ...MemberDisplayName::staffFields($this->creator, $request),
                ];
            }),

            // 적용 상품/카테고리
            'included_products' => $this->whenLoaded('includedProducts', function () {
                return $this->includedProducts->map(fn ($product) => [
                    'id' => $product->id,
                    'product_code' => $product->product_code,
                    'name' => $product->getLocalizedName(),
                    'name_localized' => $product->getLocalizedName(),
                    'selling_price_formatted' => $this->formatBaseCurrency($product->selling_price ?? 0),
                ]);
            }),
            'excluded_products' => $this->whenLoaded('excludedProducts', function () {
                return $this->excludedProducts->map(fn ($product) => [
                    'id' => $product->id,
                    'product_code' => $product->product_code,
                    'name' => $product->getLocalizedName(),
                    'name_localized' => $product->getLocalizedName(),
                    'selling_price_formatted' => $this->formatBaseCurrency($product->selling_price ?? 0),
                ]);
            }),
            'included_categories' => $this->whenLoaded('includedCategories', function () {
                return $this->includedCategories->map(fn ($category) => [
                    'id' => $category->id,
                    'name' => $category->getLocalizedName(),
                    'path' => $category->getLocalizedBreadcrumbString(separator: ' › '),
                    'products_count' => $category->products_count ?? 0,
                ]);
            }),
            'excluded_categories' => $this->whenLoaded('excludedCategories', function () {
                return $this->excludedCategories->map(fn ($category) => [
                    'id' => $category->id,
                    'name' => $category->getLocalizedName(),
                    'path' => $category->getLocalizedBreadcrumbString(separator: ' › '),
                    'products_count' => $category->products_count ?? 0,
                ]);
            }),

            // 통계
            'issues_count' => $this->issues_count ?? null,

            ...$this->resourceMeta($request),
        ];
    }

    /**
     * 리소스별 권한 매핑을 반환합니다.
     *
     * @return array<string, string>
     */
    protected function abilityMap(): array
    {
        return [
            'can_create' => 'sirsoft-ecommerce.promotion-coupon.create',
            'can_update' => 'sirsoft-ecommerce.promotion-coupon.update',
            'can_delete' => 'sirsoft-ecommerce.promotion-coupon.delete',
            'can_auto_apply' => 'sirsoft-ecommerce.promotion-coupon.auto-apply',
        ];
    }
}
