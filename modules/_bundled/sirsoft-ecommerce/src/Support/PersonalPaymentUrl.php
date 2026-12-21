<?php

declare(strict_types=1);

namespace Modules\Sirsoft\Ecommerce\Support;

use App\Support\ScreenUrl;

/**
 * 개인결제 화면 주소 (단일 출처)
 *
 * 결제 링크(`{shop}/personal-payment/{token}`)·마이페이지 개인결제 탭·관리자 상세 주소를 한 곳에서 만든다.
 * 결제 플러그인 4종의 콜백 리다이렉트(`PersonalPaymentRedirect`)와 알림·관리자 상세가 같은 주소를 쓴다.
 */
final class PersonalPaymentUrl
{
    /**
     * 결제 링크 화면 주소 — `{shop}/personal-payment/{token}`.
     *
     * @param  string  $token  링크 토큰 원문
     * @param  bool  $absolute  절대 주소 여부
     * @return string 주소
     */
    public static function link(string $token, bool $absolute = false): string
    {
        $default = ShopPathResolver::path('personal-payment/{token}');

        return $absolute
            ? ScreenUrl::absoluteForLinks('ecommerce.personal_payment', $default, ['token' => $token])
            : ScreenUrl::path('ecommerce.personal_payment', $default, ['token' => $token]);
    }

    /**
     * 마이페이지 개인결제 탭 — `/mypage/personal-payments`.
     *
     * @param  bool  $absolute  절대 주소 여부
     * @return string 주소
     */
    public static function mypage(bool $absolute = false): string
    {
        return $absolute
            ? ScreenUrl::absoluteForLinks('mypage.personal_payments', '/mypage/personal-payments')
            : ScreenUrl::path('mypage.personal_payments', '/mypage/personal-payments');
    }

    /**
     * 관리자 상세 — `/admin/ecommerce/personal-payment/{number}`.
     *
     * @param  string  $paymentNumber  개인결제 번호
     * @param  bool  $absolute  절대 주소 여부
     * @return string 주소
     */
    public static function adminDetail(string $paymentNumber, bool $absolute = false): string
    {
        $path = '/admin/ecommerce/personal-payment/'.rawurlencode($paymentNumber);

        return $absolute ? ScreenUrl::toAbsoluteForLinks($path, ScreenUrl::SCOPE_ADMIN) : $path;
    }
}
