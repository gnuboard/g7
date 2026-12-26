<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

/**
 * 종결 주문 개인정보 보유기간 처리 Repository 인터페이스
 *
 * 주문 옵션 ID 조회(`optionIds()`)만 맡습니다. 각 표의 쓰기는 서비스가 그 표의 전용 저장소
 * 인터페이스로 하고(전용 저장소가 없는 주문 배송지·세금계산서는 부모인 `OrderRepositoryInterface`), 무엇을(컬럼·테이블
 * 전수)·언제·어떤 순서로 하는지는 서비스가 정합니다.
 */
interface OrderPrivacyRetentionRepositoryInterface
{
    /**
     * 주문의 주문 옵션 ID 목록을 반환합니다.
     *
     * @param  int  $orderId  주문 ID
     * @return array<int, int> 주문 옵션 ID 목록
     */
    public function optionIds(int $orderId): array;
}
