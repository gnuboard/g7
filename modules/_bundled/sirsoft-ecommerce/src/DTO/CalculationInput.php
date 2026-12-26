<?php

namespace Modules\Sirsoft\Ecommerce\DTO;

use Modules\Sirsoft\Ecommerce\Services\Calculation\CalculationReads;

/**
 * 주문 계산 입력 DTO
 *
 * 계산 대상 아이템과 옵션을 담습니다.
 */
class CalculationInput
{
    /**
     * @param  CalculationItem[]  $items  계산 대상 아이템 배열
     * @param  int[]  $couponIssueIds  적용할 쿠폰 발급 ID 배열 (주문/배송비 쿠폰)
     * @param  array<int, int[]>  $itemCoupons  상품옵션별 쿠폰 매핑 [상품옵션ID => [쿠폰발급ID, ...]]
     * @param  string|null  $discountCode  적용할 할인코드
     * @param  int  $usePoints  사용할 마일리지
     * @param  ShippingAddress|null  $shippingAddress  배송 주소 정보 (배송비 계산용)
     * @param  string|null  $paymentCurrency  결제 선택 통화 (예: 'USD', 'KRW')
     * @param  array<string, mixed>  $metadata  플러그인 확장용 메타데이터
     *                                          - user_id: 사용자 ID (자동쿠폰 조회, 회원등급 할인 등)
     *                                          - user_grade_id: 회원등급 ID (회원등급 할인 플러그인)
     *                                          - referral_code: 유입경로 코드 (유입경로 할인 플러그인)
     *                                          - campaign_id: 캠페인 ID (프로모션 플러그인)
     * @param  array|null  $shippingPolicySnapshots  배송정책 스냅샷 (환불 재계산용)
     * @param  array|null  $promotionSnapshots  프로모션 스냅샷 (환불 재계산용)
     * @param  int|null  $userId  주문 사용자 ID (per_user_limit 과거 사용 검증용, 비회원은 null)
     * @param  array|null  $mileagePolicySnapshot  마일리지 정책 스냅샷 (환불 재계산 시 적립 절사 기준 고정용)
     * @param  string|null  $paymentMethod  구매자가 고른 결제수단 id (적립 제외 결제수단·할인 결제수단 조건 판정용. 모르면 null)
     * @param  string|null  $device  주문 기기 (desktop·mobile·tablet — 할인 기기 조건 판정용)
     * @param  array<string, array<int, mixed>>  $autoCoupons  자동 적용 쿠폰 [자리(product_amount·order_amount·shipping_fee) => Coupon[]]
     * @param  int[]  $autoCouponOptOuts  고객이 끈 자동 적용 쿠폰 ID
     * @param  array<string, mixed>|null  $saleDiscountContext  판매가 할인 맥락:
     *                                                         - 새 계산: {user_id, grade_id, guest_email, now, mode, without_grade}
     *                                                         - 스냅샷 재계산: {snapshot: {rules, stack_policy, lines: {optionId => sale_discounts[]}}, grade_snapshot}
     * @param  CalculationReads|null  $reads  미리 읽은 자료 보관함 (null 이면 계산마다 새로 읽는다)
     * @param  bool  $priceOnly  상품 금액만 계산 — 배송비 단계를 건너뛴다(목록·상세 가격. 외부 배송비 API 를 부르지 않는다). 결과의 multiCurrency 는 null 이다
     */
    public function __construct(
        public array $items = [],
        public array $couponIssueIds = [],
        public array $itemCoupons = [],
        public ?string $discountCode = null,
        public int $usePoints = 0,
        public ?ShippingAddress $shippingAddress = null,
        public ?string $paymentCurrency = null,
        public array $metadata = [],
        public ?array $shippingPolicySnapshots = null,
        public ?array $promotionSnapshots = null,
        public ?int $userId = null,
        public ?array $mileagePolicySnapshot = null,
        public ?string $paymentMethod = null,
        public ?string $device = null,
        public array $autoCoupons = [],
        public array $autoCouponOptOuts = [],
        public ?array $saleDiscountContext = null,
        public ?CalculationReads $reads = null,
        public bool $priceOnly = false,
    ) {}

    /**
     * 이 계산이 따를 계산 판을 반환합니다.
     *
     * 스냅샷 재계산(부분취소·교환·반품)은 주문의 `order_meta.calculation_version` 을 metadata 로 받는다 — 없으면 1.5.0 이전
     * 주문이므로 v1. 새 계산(장바구니·주문서·주문 생성)은 항상 v2.
     *
     * @return int 계산 판 (1 또는 2)
     */
    public function calculationVersion(): int
    {
        if (isset($this->metadata['calculation_version'])) {
            return (int) $this->metadata['calculation_version'] >= 2 ? 2 : 1;
        }

        return ($this->metadata['snapshot_mode'] ?? false) ? 1 : 2;
    }

    /**
     * 배열에서 DTO를 생성합니다.
     *
     * @param  array  $data  배열 데이터
     * @return self
     */
    public static function fromArray(array $data): self
    {
        $items = array_map(
            fn (array $item) => CalculationItem::fromArray($item),
            $data['items'] ?? []
        );

        $shippingAddress = null;
        if (isset($data['shipping_address']) && is_array($data['shipping_address'])) {
            $shippingAddress = ShippingAddress::fromArray($data['shipping_address']);
        }

        return new self(
            items: $items,
            couponIssueIds: $data['coupon_issue_ids'] ?? [],
            itemCoupons: $data['item_coupons'] ?? [],
            discountCode: $data['discount_code'] ?? null,
            usePoints: $data['use_points'] ?? 0,
            shippingAddress: $shippingAddress,
            paymentCurrency: $data['payment_currency'] ?? null,
            metadata: $data['metadata'] ?? [],
            shippingPolicySnapshots: $data['shipping_policy_snapshots'] ?? null,
            promotionSnapshots: $data['promotion_snapshots'] ?? null,
            userId: $data['user_id'] ?? null,
            mileagePolicySnapshot: $data['mileage_policy_snapshot'] ?? null,
            paymentMethod: $data['payment_method'] ?? null,
            device: $data['device'] ?? null,
            autoCouponOptOuts: array_map('intval', (array) ($data['auto_coupon_opt_outs'] ?? [])),
            saleDiscountContext: $data['sale_discount_context'] ?? null,
        );
    }

    /**
     * 배열로 변환합니다.
     *
     * @return array
     */
    public function toArray(): array
    {
        return [
            'items' => array_map(fn (CalculationItem $item) => $item->toArray(), $this->items),
            'coupon_issue_ids' => $this->couponIssueIds,
            'item_coupons' => $this->itemCoupons,
            'discount_code' => $this->discountCode,
            'use_points' => $this->usePoints,
            'shipping_address' => $this->shippingAddress?->toArray(),
            'payment_currency' => $this->paymentCurrency,
            'metadata' => $this->metadata,
            'shipping_policy_snapshots' => $this->shippingPolicySnapshots,
            'promotion_snapshots' => $this->promotionSnapshots,
            'user_id' => $this->userId,
            'mileage_policy_snapshot' => $this->mileagePolicySnapshot,
            'payment_method' => $this->paymentMethod,
            'device' => $this->device,
            'auto_coupon_opt_outs' => $this->autoCouponOptOuts,
            'sale_discount_context' => $this->saleDiscountContext,
        ];
    }
}
