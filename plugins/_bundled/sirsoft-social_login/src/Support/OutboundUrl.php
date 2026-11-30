<?php

namespace Plugins\Sirsoft\SocialLogin\Support;

use App\Support\OutboundUrlValidator;

/**
 * 제공자 주소가 서버의 outbound 목적지로 쓰여도 되는지 판정하는 공통 지점.
 *
 * 이 플러그인은 관리자가 넣은 주소(discovery·token·userinfo·jwks)와 **제공자가 응답으로 준 주소**
 * (`jwks_uri`)로 서버가 직접 요청을 보낸다. 특히 `jwks_uri` 는 저장 시점 검증이 닿지 않으므로
 * 호출 직전 검사가 유일한 방어선이고, 관리자 권한 없이 로그인 흐름만으로 유발된다.
 *
 * 판정이 드라이버·서비스마다 흩어지면 한 곳만 고치고 나머지를 빠뜨린다 — 저장 시점과 호출 직전이
 * 같은 규칙을 쓰도록 한 곳에 모은다.
 *
 * 모의 제공자는 이 사이트 자신(루프백)이라 내부망 차단에서 빼고 구조 위조(userinfo·비 HTTP
 * scheme·제어문자)만 본다. 그 밖에는 공개 주소만 받되, 사내 제공자를 쓰는 운영은 코어 환경설정의
 * 「내부 주소 허용」(`security.allow_internal_outbound_urls`)으로 풀 수 있다.
 *
 * @since 1.0.2
 */
final class OutboundUrl
{
    /** 허용 scheme (사내 제공자는 http 인 경우가 있다) */
    private const SCHEMES = ['http', 'https'];

    /**
     * 요청을 보내도 되는 주소인지 판정합니다 (최초 주소·리다이렉트 목적지 공통).
     *
     * @param  string  $url  검사할 주소
     * @param  bool  $isMock  모의 제공자인지 (이 사이트 자신을 부른다)
     * @return bool 보낼 수 있으면 true
     */
    public static function isAllowed(string $url, bool $isMock = false): bool
    {
        $options = ['schemes' => self::SCHEMES];

        if ($isMock || (bool) g7_core_settings('security.allow_internal_outbound_urls', false)) {
            return OutboundUrlValidator::isStructurallySafeUrl($url, $options);
        }

        return OutboundUrlValidator::isPublicHttpUrl($url, $options);
    }
}
