<?php

namespace Plugins\Sirsoft\Sso\Support;

use App\Support\OutboundUrlValidator;
use Plugins\Sirsoft\Sso\Models\IdentityProvider;

/**
 * IdP 주소가 서버의 outbound 목적지로 쓰여도 되는지 판정하는 공통 지점.
 *
 * 이 플러그인은 관리자가 넣은 주소(디스커버리·SAML 메타데이터)와 **IdP 가 응답으로 준 주소**
 * (`jwks_uri`)로 서버가 직접 요청을 보낸다. 판정이 드라이버마다 흩어지면 한 곳만 고치고 나머지를
 * 빠뜨린다 — 저장 시점과 호출 직전이 같은 규칙을 쓰도록 한 곳에 모은다.
 *
 * 기본값은 「공개 주소만」이고, 사내 IdP 를 쓰는 운영은 코어 환경설정의 「내부 주소 허용」
 * (`security.allow_internal_outbound_urls`)으로 풀 수 있다. 모의 IdP 는 이 사이트 자신(루프백)이라
 * 내부망 차단에서 빼고 구조 위조(userinfo·비 HTTP scheme·제어문자)만 본다.
 *
 * @since 1.0.2
 */
final class SsoOutboundUrl
{
    /** 이 플러그인이 IdP 로 보낼 때 허용하는 scheme (사내 IdP 는 http 인 경우가 있다) */
    private const SCHEMES = ['http', 'https'];

    /**
     * 저장 검증에서 쓸 오류 메시지 키를 돌려줍니다 (문제 없으면 null).
     *
     * 코어 `PublicOutboundUrl` 규칙과 **같은 판정·같은 문구 키**를 쓴다. 규칙 객체를 직접 부르지 않는
     * 이유는 이 드라이버 계약이 번역문이 아니라 **메시지 키**를 돌려주도록 돼 있기 때문이다
     * (`IdpAdminService::translate()` 는 키가 아닌 문장을 받으면 빈 문자열로 떨어뜨린다).
     *
     * @param  string  $url  저장하려는 주소
     * @return string|null 오류 메시지 키, 허용되면 null
     */
    public static function storeError(string $url): ?string
    {
        $options = ['schemes' => self::SCHEMES];

        if ((bool) g7_core_settings('security.allow_internal_outbound_urls', false)) {
            return OutboundUrlValidator::isStructurallySafeUrl($url, $options)
                ? null
                : 'validation.outbound_url.invalid';
        }

        return OutboundUrlValidator::isPublicHttpUrl($url, $options)
            ? null
            : 'validation.outbound_url.internal_not_allowed';
    }

    /**
     * 이 IdP 로 실제 요청을 보내도 되는 주소인지 판정합니다 (최초 주소·리다이렉트 목적지 공통).
     *
     * @param  IdentityProvider  $idp  IdP
     * @param  string  $url  검사할 주소
     * @return bool 보낼 수 있으면 true
     */
    public static function isAllowed(IdentityProvider $idp, string $url): bool
    {
        $options = ['schemes' => self::SCHEMES];

        if ($idp->isMock() || (bool) g7_core_settings('security.allow_internal_outbound_urls', false)) {
            return OutboundUrlValidator::isStructurallySafeUrl($url, $options);
        }

        return OutboundUrlValidator::isPublicHttpUrl($url, $options);
    }
}
