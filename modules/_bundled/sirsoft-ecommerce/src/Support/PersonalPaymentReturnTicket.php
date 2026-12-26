<?php

declare(strict_types=1);

namespace Modules\Sirsoft\Ecommerce\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * 개인결제 「복귀 표」 — 결제를 시작한 브라우저임을 증명하는 짧은 쿠키입니다.
 *
 * PG 복귀·결제창 닫힘 보고 중 서명이 없는 경로(토스 실패 GET, 플러그인 공용 닫힘 보고 등)는 결제 번호만 받는다.
 * 개인결제 번호는 날짜 기반이라 짐작할 수 있으므로, 번호만으로 결제 링크(토큰이 든 주소)로 돌려보내거나 진행 중 시도를
 * 닫으면 남의 링크 토큰이 새고 남의 결제가 끊긴다. 그래서 결제 시작 응답(토큰을 아는 브라우저만 부를 수 있다)이 이 표를
 * 심고, 번호만 받는 경로는 표가 그 번호와 맞을 때만 링크 주소로 돌려보내거나 시도를 닫는다.
 *
 * 값은 앱 키로 암호화한 `{번호, 토큰, 만료}` 이고 HttpOnly·Secure·SameSite=None 이다 — PG 결제창은 다른 사이트에서
 * POST 로 돌아오므로 Lax 로는 실리지 않는다. 코어 쿠키 암호화 미들웨어가 값을 다시 풀지 않도록 모듈 제공자가
 * `EncryptCookies::except` 에 이름을 등록한다.
 */
final class PersonalPaymentReturnTicket
{
    /** 쿠키 이름 */
    public const COOKIE = 'g7_pp_return';

    /** 유효 시간(분) — 결제창을 열어 두는 시간을 넉넉히 덮는다 */
    public const TTL_MINUTES = 60;

    /**
     * 결제 시작 응답에 실을 표를 만듭니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  string  $token  링크 토큰 (원문)
     * @return Cookie 쿠키
     */
    public static function issue(PersonalPayment $payment, string $token): Cookie
    {
        $value = Crypt::encryptString(json_encode([
            'n' => (string) $payment->payment_number,
            't' => $token,
            'e' => now()->addMinutes(self::TTL_MINUTES)->getTimestamp(),
        ]));

        return Cookie::create(self::COOKIE, $value)
            ->withExpires(now()->addMinutes(self::TTL_MINUTES)->getTimestamp())
            ->withPath('/')
            ->withSecure(true)
            ->withHttpOnly(true)
            ->withSameSite(Cookie::SAMESITE_NONE);
    }

    /**
     * 지금 요청의 표가 이 결제 번호의 것이면 링크 토큰을 돌려줍니다.
     *
     * @param  string  $paymentNumber  결제 번호
     * @param  Request|null  $request  요청 (기본: 현재 요청)
     * @return string|null 링크 토큰 (표가 없거나 다른 번호·만료면 null)
     */
    public static function tokenFor(string $paymentNumber, ?Request $request = null): ?string
    {
        $raw = ($request ?? request())->cookies->get(self::COOKIE);

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        try {
            $data = json_decode(Crypt::decryptString($raw), true);
        } catch (\Throwable) {
            return null;
        }

        if (! is_array($data) || ($data['n'] ?? null) !== $paymentNumber || (int) ($data['e'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        return is_string($data['t'] ?? null) && $data['t'] !== '' ? $data['t'] : null;
    }

    /**
     * 지금 요청이 이 결제 번호의 표를 가졌는지 확인합니다.
     *
     * @param  string  $paymentNumber  결제 번호
     * @param  Request|null  $request  요청 (기본: 현재 요청)
     * @return bool 표가 맞으면 true
     */
    public static function matches(string $paymentNumber, ?Request $request = null): bool
    {
        return self::tokenFor($paymentNumber, $request) !== null;
    }
}
