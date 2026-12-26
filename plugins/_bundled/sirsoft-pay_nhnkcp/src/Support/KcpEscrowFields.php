<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Support;

use Modules\Sirsoft\Ecommerce\Contracts\Payment\Data\ShippingAddress;

/**
 * 에스크로 결제창 파라미터를 만든다 (KCP 「에스크로 파라미터」 — PC·모바일 공용).
 *
 * KCP 는 `pay_mod`(Y 에스크로 / N 일반)와 `deli_term`(예상 배송 소요일 2자리)을 PC·Mobile 필수로 정한다. 종전 PC 결제창은
 * `pay_mod='O'` 를 보내고 `deli_term` 을 빠뜨려 에스크로 결제가 결제창 단계에서 8014 「에스크로 거래 불가 가맹점」으로
 * 끝났다(2026-11-03 실측). 모바일은 `escw_used` 만 보냈다. 장바구니(`bask_cntx`·`good_info`)와 수취인(`rcvr_*`)은 선택이지만
 * 에스크로 거래의 배송·구매확인 화면에 쓰이므로 함께 싣는다.
 *
 * 결제 데이터에는 주문 상품 목록이 없어 장바구니는 주문 한 건을 상품 하나로 요약한다(상품명 = 결제창 상품명, 수량 1,
 * 금액 = 결제 금액). 수취인은 이커머스 공개 계약(`OrderAccess::getShippingAddress`)의 배송지다 — 클레임 추가결제처럼
 * 배송지가 없으면 수취인 칸을 비운다.
 */
final class KcpEscrowFields
{
    /** 예상 배송 소요일 — KCP 견본값(가맹점별 설정은 두지 않는다) */
    public const DELIVERY_TERM = '03';

    /** good_info 항목 구분자 (chr31) */
    private const FIELD_SEPARATOR = "\x1F";

    /**
     * 에스크로 결제창 파라미터를 만든다.
     *
     * @param  string  $orderNumber  주문번호(또는 결제번호)
     * @param  string  $goodName  결제창 상품명
     * @param  int  $amount  결제 금액
     * @param  ShippingAddress|null  $address  배송지 (없으면 수취인 칸을 비움)
     * @return array<string, string> 결제창에 더할 파라미터
     */
    public static function build(string $orderNumber, string $goodName, int $amount, ?ShippingAddress $address): array
    {
        $goodInfo = implode(self::FIELD_SEPARATOR, [
            'seq=1',
            'ordr_numb='.KcpText::clean($orderNumber, 70),
            'good_name='.KcpText::goodName($goodName),
            'good_cntx=1',
            'good_amtx='.$amount,
        ]);

        $phone = KcpText::clean((string) ($address?->recipientPhone ?? ''), 20);

        return [
            'escw_used' => 'Y',
            'pay_mod' => 'Y',
            'deli_term' => self::DELIVERY_TERM,
            'bask_cntx' => '1',
            // 상품이 하나라 상품 구분자(chr30)는 쓰지 않는다 — 값 안의 제어문자는 KcpText::clean 이 지운다.
            'good_info' => $goodInfo,
            'rcvr_name' => KcpText::clean((string) ($address?->recipientName ?? ''), 30),
            'rcvr_tel1' => $phone,
            'rcvr_tel2' => $phone,
            'rcvr_zipx' => KcpText::clean((string) ($address?->zipcode ?? ''), 6),
            'rcvr_add1' => KcpText::clean((string) ($address?->address ?? ''), 100),
            'rcvr_add2' => KcpText::clean((string) ($address?->addressDetail ?? ''), 100),
        ];
    }
}
