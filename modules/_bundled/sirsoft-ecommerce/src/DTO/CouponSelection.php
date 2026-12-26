<?php

namespace Modules\Sirsoft\Ecommerce\DTO;

/**
 * 최대 혜택 쿠폰 찾기의 결과.
 */
final class CouponSelection
{
    /**
     * @param  array<int, array<int, int>>  $itemCoupons  상품옵션별 쿠폰 [상품옵션 ID => [발급 ID, ...]]
     * @param  int|null  $orderCouponIssueId  주문 쿠폰 발급 ID
     * @param  int|null  $shippingCouponIssueId  배송비 쿠폰 발급 ID
     * @param  OrderCalculationResult|null  $result  이 쿠폰을 적용한 계산 결과
     */
    public function __construct(
        public readonly array $itemCoupons = [],
        public readonly ?int $orderCouponIssueId = null,
        public readonly ?int $shippingCouponIssueId = null,
        public readonly ?OrderCalculationResult $result = null,
    ) {}

    /**
     * 고른 발급 ID 를 모두 반환합니다.
     *
     * @return array<int, int> 발급 ID
     */
    public function issueIds(): array
    {
        return array_values(array_filter([...array_merge([], ...array_values($this->itemCoupons)), $this->orderCouponIssueId, $this->shippingCouponIssueId]));
    }

    /**
     * 배열로 변환합니다 (임시 주문의 `promotions` 모양).
     *
     * @return array{item_coupons: array<int, array<int, int>>, order_coupon_issue_id: int|null, shipping_coupon_issue_id: int|null} 쿠폰 선택
     */
    public function toArray(): array
    {
        return [
            'item_coupons' => $this->itemCoupons,
            'order_coupon_issue_id' => $this->orderCouponIssueId,
            'shipping_coupon_issue_id' => $this->shippingCouponIssueId,
        ];
    }
}
