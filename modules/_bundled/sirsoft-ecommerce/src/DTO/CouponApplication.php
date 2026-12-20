<?php

namespace Modules\Sirsoft\Ecommerce\DTO;

use Modules\Sirsoft\Ecommerce\Support\BaseMoney;

/**
 * 쿠폰 적용 상세 DTO
 */
class CouponApplication
{
    /**
     * @param  int  $couponId  쿠폰 ID
     * @param  int  $couponIssueId  쿠폰 발급 ID
     * @param  string  $name  쿠폰명
     * @param  string  $targetType  적용 대상 (product_amount, order_amount, shipping_fee)
     * @param  string|null  $targetScope  적용 범위 (all, products, categories) - product_amount 시
     * @param  string  $discountType  할인 타입 (fixed, rate)
     * @param  float  $discountValue  할인값 (정액: 금액, 정률: 퍼센트)
     * @param  int|float  $totalDiscount  해당 쿠폰의 총 할인금액
     * @param  string  $totalDiscountFormatted  총 할인금액 포맷된 문자열
     * @param  array|null  $appliedItems  적용 상품 [{product_option_id, discount_amount, discount_amount_formatted}]
     * @param  bool  $isExclusive  중복 불가 쿠폰 여부
     * @param  int|float  $minOrderAmount  최소 주문금액
     * @param  int|float  $maxDiscountAmount  최대 할인금액 (0이면 제한 없음)
     * @param  bool  $autoApplied  자동 적용 쿠폰 (발급 행은 주문 생성 때 만든다, 그 전 couponIssueId = 0)
     * @param  bool  $allowOnSaleDiscounted  판매가 할인 받은 상품에도 적용
     * @param  array|null  $conditions  공통 조건 DiscountConditionSet
     * @param  array|null  $targetGradeIds  대상 등급 ID
     * @param  int|float|null  $memberMonthCap  주문 당시 회원 월 한도 잔여 (재계산은 이 값으로 다시 자른다, 월 한도 없으면 null)
     */
    public function __construct(
        public int $couponId = 0,
        public int $couponIssueId = 0,
        public string $name = '',
        public string $targetType = '',
        public ?string $targetScope = null,
        public string $discountType = '',
        public float $discountValue = 0,
        public int|float $totalDiscount = 0,
        public string $totalDiscountFormatted = '',
        public ?array $appliedItems = null,
        public bool $isExclusive = false,
        public int|float $minOrderAmount = 0,
        public int|float $maxDiscountAmount = 0,
        public bool $autoApplied = false,
        public bool $allowOnSaleDiscounted = true,
        public ?array $conditions = null,
        public ?array $targetGradeIds = null,
        public int|float|null $memberMonthCap = null,
    ) {
        // 정수 금액은 int 로 맞춘다 — 원화 주문의 응답·스냅샷 형식이 종전과 같다
        foreach (['totalDiscount', 'minOrderAmount', 'maxDiscountAmount', 'memberMonthCap'] as $field) {
            $this->{$field} = $this->{$field} === null ? null : BaseMoney::tidy($this->{$field});
        }
    }

    /**
     * 상품금액 할인 쿠폰인지 확인합니다.
     *
     * @return bool 상품금액 할인 쿠폰이면 true
     */
    public function isProductCoupon(): bool
    {
        return $this->targetType === 'product_amount';
    }

    /**
     * 주문금액 할인 쿠폰인지 확인합니다.
     *
     * @return bool 주문금액 할인 쿠폰이면 true
     */
    public function isOrderCoupon(): bool
    {
        return $this->targetType === 'order_amount';
    }

    /**
     * 배송비 할인 쿠폰인지 확인합니다.
     *
     * @return bool 배송비 할인 쿠폰이면 true
     */
    public function isShippingCoupon(): bool
    {
        return $this->targetType === 'shipping_fee';
    }

    /**
     * 정액 할인인지 확인합니다.
     *
     * @return bool 정액 할인이면 true
     */
    public function isFixedDiscount(): bool
    {
        return $this->discountType === 'fixed';
    }

    /**
     * 정률 할인인지 확인합니다.
     *
     * @return bool 정률 할인이면 true
     */
    public function isRateDiscount(): bool
    {
        return $this->discountType === 'rate';
    }

    /**
     * 중복 불가 쿠폰인지 확인합니다.
     *
     * @return bool 중복 불가 쿠폰이면 true
     */
    public function isExclusiveCoupon(): bool
    {
        return $this->isExclusive;
    }

    /**
     * 배열로 변환합니다.
     *
     * @return array<string, mixed> 쿠폰 적용 정보 배열
     */
    public function toArray(): array
    {
        return [
            'coupon_id' => $this->couponId,
            'coupon_issue_id' => $this->couponIssueId,
            'name' => $this->name,
            'target_type' => $this->targetType,
            'target_scope' => $this->targetScope,
            'discount_type' => $this->discountType,
            'discount_value' => $this->discountValue,
            'total_discount' => $this->totalDiscount,
            'total_discount_formatted' => $this->totalDiscountFormatted,
            'applied_items' => $this->appliedItems,
            'is_exclusive' => $this->isExclusive,
            'min_order_amount' => $this->minOrderAmount,
            'max_discount_amount' => $this->maxDiscountAmount,
            'auto_applied' => $this->autoApplied,
            'allow_on_sale_discounted' => $this->allowOnSaleDiscounted,
            'conditions' => $this->conditions,
            'target_grade_ids' => $this->targetGradeIds,
            'member_month_cap' => $this->memberMonthCap,
        ];
    }

    /**
     * 배열에서 DTO를 생성합니다.
     *
     * @param  array  $data  배열 데이터
     * @return self 생성된 DTO
     */
    public static function fromArray(array $data): self
    {
        return new self(
            couponId: $data['coupon_id'] ?? 0,
            couponIssueId: $data['coupon_issue_id'] ?? 0,
            name: $data['name'] ?? '',
            targetType: $data['target_type'] ?? '',
            targetScope: $data['target_scope'] ?? null,
            discountType: $data['discount_type'] ?? '',
            discountValue: $data['discount_value'] ?? 0,
            totalDiscount: $data['total_discount'] ?? 0,
            totalDiscountFormatted: $data['total_discount_formatted'] ?? '',
            appliedItems: $data['applied_items'] ?? null,
            isExclusive: $data['is_exclusive'] ?? false,
            minOrderAmount: $data['min_order_amount'] ?? 0,
            maxDiscountAmount: $data['max_discount_amount'] ?? 0,
            autoApplied: (bool) ($data['auto_applied'] ?? false),
            allowOnSaleDiscounted: (bool) ($data['allow_on_sale_discounted'] ?? true),
            conditions: is_array($data['conditions'] ?? null) ? $data['conditions'] : null,
            targetGradeIds: is_array($data['target_grade_ids'] ?? null) ? $data['target_grade_ids'] : null,
            memberMonthCap: isset($data['member_month_cap']) ? BaseMoney::tidy((float) $data['member_month_cap']) : null,
        );
    }
}
