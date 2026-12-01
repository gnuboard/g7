<?php

namespace Modules\Sirsoft\Ecommerce\Privacy;

/**
 * 종결 주문 개인정보 보유기간 익명화가 지우거나 가리는 칸 목록 (단일 출처)
 *
 * 번들 경로(`OrderPrivacyRetentionService`)와 1.5.0 까지 남기는 deprecated 호환 경로
 * (`OrderPrivacyRetentionRepository::anonymizeOrder()`)가 같은 목록을 읽는다 — 칸을 더하면 두 경로에 함께 반영된다.
 *
 * @since 1.4.2
 */
final class OrderPrivacyColumns
{
    /**
     * NOT NULL 이라 치환값을 넣는 주소 칸
     *
     * @var array<int, string>
     */
    public const ADDRESS_MASKED_COLUMNS = [
        'orderer_name', 'orderer_phone', 'recipient_name', 'recipient_phone', 'zipcode', 'address',
    ];

    /**
     * NULL 로 지우는 주소 칸
     *
     * @var array<int, string>
     */
    public const ADDRESS_NULL_COLUMNS = [
        'orderer_email', 'recipient_email', 'recipient_city', 'address_detail', 'address_line_1',
        'address_line_2', 'intl_city', 'intl_state', 'intl_postal_code', 'delivery_memo', 'delivery_memo_label',
    ];

    /**
     * NULL 로 지우는 결제 칸 — 구매자 연락처, 입금·환불 계좌 명의, 현금영수증 식별번호, 카드번호
     * 앞뒤 자리(마스킹본도 카드를 가리키는 파생 식별자다), 접속 환경.
     *
     * 카드 승인번호·카드사명·할부개월은 남긴다 — 결제 대행사와 대사·취소 조회에 쓰는 거래 기록
     * (전자상거래법 §6 대금결제 기록)이고 그것만으로는 사람을 가리키지 않는다.
     *
     * @var array<int, string>
     */
    public const PAYMENT_NULL_COLUMNS = [
        'buyer_name', 'buyer_email', 'buyer_phone', 'depositor_name', 'vbank_number', 'vbank_holder',
        'dbank_account', 'dbank_holder', 'refund_bank_account', 'refund_bank_holder',
        'cash_receipt_identifier', 'cash_receipt_identifier_encrypted', 'card_number_masked', 'user_agent',
    ];

    /**
     * 환불신청서에서 NULL 로 지우는 칸 — 환불 계좌 명의·번호와 상세 사유(교환·반품과 같은 자유 기재 칸).
     *
     * @var array<int, string>
     */
    public const REFUND_NULL_COLUMNS = ['refund_bank_holder', 'refund_bank_account', 'reason_detail'];

    /**
     * 교환·반품 신청서에서 NULL 로 지우는 칸 — 환불 계좌 명의·번호(주문 환불과 같은 기준)와 자유 기재 칸.
     *
     * 상세 사유·관리자 메모는 주문의 배송 메모·관리자 메모처럼 상담 중 받아 적은 연락처·주소가 섞이는 칸이다.
     * 은행 코드·사유 코드·금액·상태·시각은 청약철회 거래 기록이라 남긴다.
     *
     * @var array<int, string>
     */
    public const CLAIM_NULL_COLUMNS = ['refund_bank_holder', 'refund_bank_account', 'reason_detail', 'admin_memo'];

    /**
     * 교환 재배송지 스냅샷에서 치환값을 넣는 키 — 주문 배송지의 NOT NULL 칸(`ADDRESS_MASKED_COLUMNS`)에 대응
     *
     * @var array<int, string>
     */
    public const REDELIVERY_MASKED_KEYS = ['recipient_name', 'phone', 'zipcode', 'address1'];

    /**
     * 교환 재배송지 스냅샷에서 NULL 로 지우는 키 — 주문 배송지의 상세 주소(`address_detail`)와
     * 해외 주소의 도시·주(`intl_city`·`intl_state`)에 대응
     *
     * @var array<int, string>
     */
    public const REDELIVERY_NULL_KEYS = ['address2', 'city', 'state'];

    /**
     * 세금계산서에서 NULL 로 지우는 칸 — 대표자명과 담당자 개인 연락처. 사업자 정보(상호·등록번호·주소)는
     * 세법상 거래 기록이라 둔다. 담당자 이메일은 NOT NULL 이라 치환값(`TAX_INVOICE_MASKED_COLUMNS`).
     *
     * @var array<int, string>
     */
    public const TAX_INVOICE_NULL_COLUMNS = ['ceo_name', 'manager_name', 'manager_phone'];

    /**
     * 세금계산서에서 치환값을 넣는 칸 (NOT NULL)
     *
     * @var array<int, string>
     */
    public const TAX_INVOICE_MASKED_COLUMNS = ['manager_email'];

    /**
     * 주소 칸 익명화 값 — NOT NULL 칸은 치환값, 나머지는 NULL.
     *
     * @param  string  $maskedValue  치환값
     * @return array<string, string|null> 칸 => 값
     */
    public static function addressValues(string $maskedValue): array
    {
        return array_fill_keys(self::ADDRESS_MASKED_COLUMNS, $maskedValue) + array_fill_keys(self::ADDRESS_NULL_COLUMNS, null);
    }

    /**
     * 세금계산서 칸 익명화 값 — NOT NULL 칸은 치환값, 나머지는 NULL.
     *
     * @param  string  $maskedValue  치환값
     * @return array<string, string|null> 칸 => 값
     */
    public static function taxInvoiceValues(string $maskedValue): array
    {
        return array_fill_keys(self::TAX_INVOICE_NULL_COLUMNS, null) + array_fill_keys(self::TAX_INVOICE_MASKED_COLUMNS, $maskedValue);
    }
}
