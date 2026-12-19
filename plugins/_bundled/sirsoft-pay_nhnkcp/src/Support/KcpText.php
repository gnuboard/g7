<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Support;

/**
 * KCP 로 보내는 자유 문자열을 표준결제 연동가이드 v1.0.2 규칙에 맞춘다.
 *
 * 가이드는 길이를 바이트로 정하고(상품명 100Byte, `shop_user_id` 20Byte) `< " ' | \ ; & ,` 와 줄바꿈을
 * 오류가 날 수 있는 문자로 꼽는다. 거래등록·결제창·취소 사유가 같은 값을 쓰도록 여기 한 곳에서 정리한다.
 * 화면 쪽 PC 결제창은 `resources/js/handlers/requestPayment.ts` 의 `kcpGoodName()` 이 같은 규칙을 쓴다.
 */
final class KcpText
{
    /** KCP 가 오류로 처리할 수 있는 문자 */
    public const FORBIDDEN_CHARS = [',', '&', ';', "\r", "\n", '\\', '|', "'", '"', '<', '>'];

    /** 상품명 최대 바이트 */
    public const GOOD_NAME_MAX_BYTES = 100;

    /** 회원 식별값 최대 바이트 */
    public const SHOP_USER_ID_MAX_BYTES = 20;

    /**
     * 금지 문자를 공백으로 바꾸고 제어문자를 지운 뒤 UTF-8 글자 경계에서 바이트 수로 자른다.
     *
     * @param  string  $value  원문
     * @param  int  $maxBytes  최대 바이트
     * @return string 정리한 문자열
     */
    public static function clean(string $value, int $maxBytes): string
    {
        $value = str_replace(self::FORBIDDEN_CHARS, ' ', $value);
        $value = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', $value));

        return rtrim(mb_strcut($value, 0, $maxBytes, 'UTF-8'));
    }

    /**
     * 상품명(`good_name`)을 정리한다.
     *
     * @param  string  $value  상품명 원문
     * @return string 100 바이트 이내의 상품명
     */
    public static function goodName(string $value): string
    {
        return self::clean($value, self::GOOD_NAME_MAX_BYTES);
    }

    /**
     * 휴대폰 결제에 필수인 회원 식별값(`shop_user_id`)을 만든다.
     *
     * 결제창 데이터에는 회원 ID 가 없어 주문마다 유일한 주문번호를 쓴다 — 가이드는 유일한 값을 요구한다.
     *
     * @param  string  $orderNumber  주문번호
     * @return string 20 바이트 이내의 식별값
     */
    public static function shopUserId(string $orderNumber): string
    {
        return self::clean($orderNumber, self::SHOP_USER_ID_MAX_BYTES);
    }
}
