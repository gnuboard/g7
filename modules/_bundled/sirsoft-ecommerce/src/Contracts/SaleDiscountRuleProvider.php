<?php

namespace Modules\Sirsoft\Ecommerce\Contracts;

use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\SaleDiscountRule;

/**
 * 판매가 할인 규칙 공급자.
 *
 * 타임세일·기획전·등급 상시할인이 구현한다. 다른 확장은 필터 훅 `sirsoft-ecommerce.sale_discount.providers` 로
 * 공급자를 더할 수 있다.
 */
interface SaleDiscountRuleProvider
{
    /**
     * 공급자가 내는 규칙 종류를 반환합니다.
     *
     * @return string 종류 (timesale·exhibition·grade 또는 확장 고유 값)
     */
    public function kind(): string;

    /**
     * 상품별 적용 후보 규칙을 한 번에 모읍니다 (요청당 일괄 — N+1 없이).
     *
     * 대상·제외·기간·반복·시간대 같은 「상품과 시각」 조건까지는 공급자가 거른다. 주문 맥락 조건(최소 금액·수량·결제수단·
     * 배송 국가·기기·생일 달)은 엔진이 평가기로 판정한다.
     *
     * @param  array<int, int>  $productIds  상품 ID 목록
     * @param  DiscountContext  $context  할인 맥락
     * @return array<int, array<int, SaleDiscountRule>> 상품 ID → 후보 규칙
     */
    public function candidatesFor(array $productIds, DiscountContext $context): array;
}
