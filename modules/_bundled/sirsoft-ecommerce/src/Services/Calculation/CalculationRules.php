<?php

namespace Modules\Sirsoft\Ecommerce\Services\Calculation;

/**
 * 계산 판(calculation_version)별 규칙 묶음.
 *
 * 계산기 본문에 `if ($version === 1)` 를 흩지 않고 이 값 객체 하나에 모은다.
 *
 * - v1 (1.5.0 이전 주문의 재계산): 판매가 할인·등급 배송비 단계를 건너뛰고, 주문쿠폰·적립금을 원 소계 비율로 안분하며,
 *   과세 금액은 2-b 분류 값(상품쿠폰 뒤 금액) 그대로다. 옛 주문을 새 규칙으로 부분취소하면 PG 승인 때 등록한 면세
 *   금액과 취소 면세 금액이 어긋나므로 바꾸지 않는다.
 * - v2 (1.5.0 이후 새 주문): 판매가 할인(1-b)·등급 배송비 혜택(3-b)·남은 금액 기준 안분(S9)·과세 확정(7-b, S8).
 */
final class CalculationRules
{
    /**
     * @param  int  $version  계산 판 (1 또는 2)
     */
    private function __construct(public readonly int $version) {}

    /**
     * 판 번호로 규칙을 만듭니다.
     *
     * @param  int  $version  계산 판 (2 이상이면 v2)
     * @return self 규칙
     */
    public static function forVersion(int $version): self
    {
        return new self($version >= 2 ? 2 : 1);
    }

    /**
     * 판매가 할인 단계(1-b)를 도는가.
     *
     * @return bool v2 이면 true
     */
    public function hasSaleDiscountStep(): bool
    {
        return $this->version >= 2;
    }

    /**
     * 등급 배송비 혜택 단계(3-b)를 도는가.
     *
     * @return bool v2 이면 true
     */
    public function hasGradeShippingBenefit(): bool
    {
        return $this->version >= 2;
    }

    /**
     * 모든 공제 뒤 금액으로 과세를 확정하는가 (7-b, S8).
     *
     * @return bool v2 이면 true
     */
    public function finalizesTaxAfterDeductions(): bool
    {
        return $this->version >= 2;
    }

    /**
     * 주문쿠폰·적립금 안분 방식.
     *
     * @return string `remaining`(v2 — 앞 단계 할인을 뺀 남은 금액 비율, 내림 + 큰 나머지) 또는 `subtotal`(v1 — 원 소계 비율)
     */
    public function apportioner(): string
    {
        return $this->version >= 2 ? 'remaining' : 'subtotal';
    }
}
