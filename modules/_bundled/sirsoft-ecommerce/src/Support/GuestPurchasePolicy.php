<?php

namespace Modules\Sirsoft\Ecommerce\Support;

use App\Support\LocalizedValue;
use Illuminate\Support\Str;

/**
 * 비회원 장바구니와 비회원 구매를 허용하는지 판정하는 한 곳.
 *
 * 서버 가드·장바구니 응답·주문서가 모두 여기를 거친다. 화면은 같은 설정 값을 공개 설정으로 받아 요청을 보내기 전에 가른다.
 *
 * @since 1.4.3
 */
class GuestPurchasePolicy
{
    /**
     * 비회원이 장바구니에 담을 수 있는지 반환합니다.
     *
     * @return bool 「비회원 장바구니 허용」이 켜져 있으면 true
     */
    public static function cartAllowed(): bool
    {
        return (bool) module_setting('sirsoft-ecommerce', 'order_settings.guest_cart_enabled', true);
    }

    /**
     * 비회원이 주문할 수 있는지 반환합니다.
     *
     * @return bool 「비회원 구매 허용」과 「비회원 장바구니 허용」이 모두 켜져 있으면 true
     */
    public static function checkoutAllowed(): bool
    {
        return self::cartAllowed()
            && (bool) module_setting('sirsoft-ecommerce', 'order_settings.guest_checkout_enabled', true);
    }

    /**
     * 비회원 주문에서 동의를 받을 개인정보 수집·이용 문구를 반환합니다 (요청 언어).
     *
     * @return string|null 문구 (운영자가 적지 않았으면 null — 동의를 받지 않는다)
     */
    public static function privacyConsentText(): ?string
    {
        $texts = module_setting('sirsoft-ecommerce', 'order_settings.guest_privacy_consent', []);
        // 요청 값과 같은 방식으로 앞뒤 공백을 걷는다 — 붙여 넣은 글 끝의 보이지 않는 공백 때문에 같은 글이 다르다고 거절된다
        $text = is_array($texts) ? Str::trim((string) (LocalizedValue::pick($texts) ?? '')) : '';

        return $text !== '' ? $text : null;
    }
}
