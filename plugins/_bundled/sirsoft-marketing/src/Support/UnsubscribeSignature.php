<?php

namespace Plugins\Sirsoft\Marketing\Support;

/**
 * 메일 수신거부 링크의 서명 도구.
 *
 * 서명은 만료가 없는 HMAC-SHA256 이다. 광고 메일은 몇 주 뒤에도 열리므로 기한 때문에 수신거부가 실패하면
 * 법정 수신거부 수단이 사라진다. 링크가 새어도 할 수 있는 일은 「그 회원의 광고 메일 거부」뿐이다.
 *
 * - 서명 대상: 회원 uuid 와 채널 키를 세로막대 한 글자로 이은 문자열(`{uuid}|{channel}`).
 * - 키: `app.key` 에서 용도 문자열로 파생한다 — 같은 앱 키로 만든 다른 서명과 섞이지 않는다.
 *   앱 키를 바꾸면 이미 보낸 메일의 링크는 모두 무효가 된다(회원은 로그인 뒤 내 정보 수정에서 철회한다).
 * - 비교: `hash_equals`(시간 일정 비교).
 *
 * @since 1.1.6
 */
final class UnsubscribeSignature
{
    /** 키 파생에 쓰는 용도 문자열 */
    public const KEY_PURPOSE = 'sirsoft-marketing.unsubscribe';

    /**
     * 서명을 만듭니다.
     *
     * @param  string  $uuid  회원 uuid
     * @param  string  $channel  채널 키 (예: email_subscription)
     * @return string 64자 소문자 hex 서명
     */
    public static function sign(string $uuid, string $channel): string
    {
        return hash_hmac('sha256', $uuid.'|'.$channel, self::key());
    }

    /**
     * 서명을 검증합니다.
     *
     * @param  string  $uuid  회원 uuid
     * @param  string  $channel  채널 키
     * @param  string  $sig  받은 서명
     * @return bool 일치하면 true
     */
    public static function verify(string $uuid, string $channel, string $sig): bool
    {
        if ($uuid === '' || $channel === '' || $sig === '') {
            return false;
        }

        return hash_equals(self::sign($uuid, $channel), strtolower($sig));
    }

    /**
     * 앱 키에서 수신거부 서명 키를 파생합니다.
     *
     * @return string 파생 키 (hex)
     */
    public static function key(): string
    {
        return hash_hmac('sha256', self::KEY_PURPOSE, (string) config('app.key'));
    }
}
