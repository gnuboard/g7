<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

/**
 * 종결 주문 개인정보 보유기간 처리 Repository 인터페이스
 *
 * 번들 코드는 주문 옵션 ID 조회(`optionIds()`)만 이 인터페이스로 한다. 각 표의 쓰기는 서비스가 그 표의 전용 저장소
 * 인터페이스로 하고(전용 저장소가 없는 주문 배송지·세금계산서는 부모인 `OrderRepositoryInterface`), 무엇을(컬럼·테이블
 * 전수)·언제·어떤 순서로 하는지는 서비스가 정합니다. `anonymizeOrder()`·`purgeOrder()` 는 1.4.x 에 출시된 계약이라
 * 1.5.0 까지 deprecated 로 남깁니다.
 */
interface OrderPrivacyRetentionRepositoryInterface
{
    /**
     * 주문 한 건에 딸린 개인정보를 익명화합니다 (수정 시각 보존).
     *
     * 교환·반품·환불 신청서의 환불 계좌 명의·번호와 자유 기재 칸, 교환 재배송지도 같은 기준으로 가린다.
     *
     * @param  int  $orderId  주문 ID
     * @param  array<string, mixed>  $orderMeta  익명화 표지를 더한 주문 메타
     * @param  string  $maskedValue  NOT NULL 칸에 넣는 치환값
     * @return void 반환값 없음
     *
     * @deprecated 1.4.2 — OrderPrivacyRetentionService::anonymize() 를 쓴다. 1.5.0 에서 제거
     */
    public function anonymizeOrder(int $orderId, array $orderMeta, string $maskedValue): void;

    /**
     * 주문의 주문 옵션 ID 목록을 반환합니다.
     *
     * @param  int  $orderId  주문 ID
     * @return array<int, int> 주문 옵션 ID 목록
     */
    public function optionIds(int $orderId): array;

    /**
     * 주문과 그 참조 행을 영구 삭제합니다 (리뷰는 호출자가 먼저 지운다).
     *
     * 쿠폰 발급·마일리지 거래는 행을 남기고 주문 연결만 끊는다. 교환·반품·클레임 결제와 클레임 첨부
     * 행(임시 첨부 포함)도 명시 삭제한다 — 첨부 파일은 호출자가 커밋 뒤에 지운다.
     *
     * @param  int  $orderId  주문 ID
     * @return void 반환값 없음
     *
     * @deprecated 1.4.2 — OrderPrivacyRetentionService::purge() 를 쓴다. 1.5.0 에서 제거
     */
    public function purgeOrder(int $orderId): void;
}
