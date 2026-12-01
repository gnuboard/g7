<?php

namespace Plugins\Sirsoft\Sso\Tests\Unit;

use App\Exceptions\OutboundRedirectBlockedException;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Plugins\Sirsoft\Sso\Drivers\Oidc\OidcDriver;
use Plugins\Sirsoft\Sso\Drivers\Oidc\OidcMetadata;
use Plugins\Sirsoft\Sso\Drivers\Saml\SamlDriver;
use Plugins\Sirsoft\Sso\Drivers\Saml\SamlMetadata;
use Plugins\Sirsoft\Sso\Exceptions\SsoException;
use Plugins\Sirsoft\Sso\Models\IdentityProvider;
use Plugins\Sirsoft\Sso\Support\SsoOutboundUrl;
use Plugins\Sirsoft\Sso\Tests\PluginTestCase;

/**
 * IdP 로 나가는 요청이 내부망을 타격하지 못하는지 검증한다 (SSRF 방어).
 *
 * 세 지점을 함께 본다: ① 저장 시점 검사(`validateConfig`) ② 호출 직전 검사 ③ 리다이렉트 매 홉 재검증.
 * 특히 `jwks_uri` 는 **IdP 응답에서 오므로** 저장 검사가 닿지 않고, 관리자 권한 없이 로그인 흐름만으로
 * 유발된다 — 호출 직전 검사가 유일한 방어선이다.
 *
 * @scenario-manifest tests/scenarios/outbound-redirect-revalidation.yaml
 *
 * @since 1.0.2
 */
class OutboundRedirectRevalidationTest extends PluginTestCase
{
    /**
     * 테스트 준비 — 「내부 주소 허용」을 기본값(끔)으로 고정한다.
     *
     * 개발 PC 에서 관리자 화면으로 켜 두면 부팅 때 설정으로 스며들어 단언이 환경에 따라 뒤집힌다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        Config::set('g7_settings.core.security.allow_internal_outbound_urls', false);
    }

    /**
     * 설정만 다른 IdP (저장하지 않음).
     *
     * @param  array<string, mixed>  $config  IdP 설정 값 (디스커버리 주소 등)
     * @param  string  $key  IdP 키 — `mock_` 접두면 모의 IdP 로 판정된다
     * @param  string  $protocol  프로토콜 키 (oidc·saml)
     * @return IdentityProvider 저장하지 않은 IdP 모델
     */
    private function idp(array $config, string $key = 'corp_oidc', string $protocol = 'oidc'): IdentityProvider
    {
        return new IdentityProvider(['key' => $key, 'protocol' => $protocol, 'config' => $config]);
    }

    /**
     * OIDC IdP 를 저장할 때 내부망 디스커버리 주소를 거절한다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=admin_supplied_endpoint__social_login
     *
     * @effects sso_revalidates_remote_supplied_jwks_uri
     */
    #[Test]
    public function it_refuses_to_store_an_internal_discovery_url(): void
    {
        $errors = app(OidcDriver::class)->validateConfig(
            ['discovery_url' => 'http://169.254.169.254/.well-known/openid-configuration', 'client_id' => 'cid'],
            ['client_secret' => 'secret'],
        );

        $this->assertSame('validation.outbound_url.internal_not_allowed', $errors['discovery_url'] ?? null);
    }

    /**
     * SAML IdP 를 저장할 때 내부망 메타데이터 주소를 거절한다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=admin_supplied_metadata_url__saml
     *
     * @effects saml_metadata_url_is_validated_before_fetch
     */
    #[Test]
    public function it_refuses_to_store_an_internal_saml_metadata_url(): void
    {
        $errors = app(SamlDriver::class)->validateConfig(
            ['idp_metadata_url' => 'http://redis:6379/metadata'],
            [],
        );

        $this->assertSame('validation.outbound_url.internal_not_allowed', $errors['idp_metadata_url'] ?? null);
    }

    /**
     * 공개 주소는 그대로 저장된다 — 차단 방향 과잉의 안전망.
     *
     * @return void 반환값 없음
     *
     * @scenario case=admin_supplied_endpoint__social_login
     *
     * @effects public_redirect_hops_stay_allowed
     */
    #[Test]
    public function it_still_stores_public_urls(): void
    {
        $this->assertNull(SsoOutboundUrl::storeError('https://idp.example.test/.well-known/openid-configuration'));
        $this->assertNull(SsoOutboundUrl::storeError('https://idp.example.test:8443/metadata'));
    }

    /**
     * 「내부 주소 허용」을 켜면 사내 IdP 주소를 저장할 수 있지만 userinfo 위장은 계속 거절한다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=admin_supplied_endpoint__social_login
     *
     * @effects sso_revalidates_remote_supplied_jwks_uri
     */
    #[Test]
    public function the_internal_opt_in_keeps_the_structural_check(): void
    {
        Config::set('g7_settings.core.security.allow_internal_outbound_urls', true);

        $this->assertNull(SsoOutboundUrl::storeError('http://idp.corp.lan/metadata'));
        $this->assertSame(
            'validation.outbound_url.invalid',
            SsoOutboundUrl::storeError('http://idp.example.test@169.254.169.254/'),
        );
    }

    /**
     * 저장 검사를 거치지 않은 디스커버리 주소는 호출 직전에 막는다 — 요청이 나가지 않는다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=remote_supplied_jwks_uri__sso
     *
     * @effects sso_revalidates_remote_supplied_jwks_uri
     */
    #[Test]
    public function it_blocks_an_internal_discovery_url_at_call_time(): void
    {
        Http::fake(['*' => Http::response('{}', 200)]);
        $metadata = app(OidcMetadata::class);

        try {
            $metadata->discovery($this->idp(['discovery_url' => 'http://metadata.goog/computeMetadata/v1/']));
            $this->fail('내부 디스커버리 주소가 호출됐습니다.');
        } catch (SsoException $e) {
            $this->assertSame('token_error', $e->errorCode);
        }

        Http::assertNothingSent();
    }

    /**
     * IdP 응답이 준 `jwks_uri` 가 내부망이면 호출하지 않는다 — 2차 SSRF 차단.
     *
     * @return void 반환값 없음
     *
     * @scenario case=remote_supplied_jwks_uri__sso
     *
     * @effects sso_revalidates_remote_supplied_jwks_uri
     */
    #[Test]
    public function it_blocks_a_remote_supplied_internal_jwks_uri(): void
    {
        $sent = [];
        Http::fake(function ($request) use (&$sent) {
            $sent[] = (string) $request->url();

            return Http::response([
                'issuer' => 'https://idp.example.test',
                'authorization_endpoint' => 'https://idp.example.test/authorize',
                'token_endpoint' => 'https://idp.example.test/token',
                // IdP 가 내부 주소를 돌려준다 — 저장 검사로는 못 막는다.
                'jwks_uri' => 'http://169.254.169.254/latest/meta-data/',
            ], 200);
        });

        $idp = $this->idp(['discovery_url' => 'https://idp.example.test/.well-known/openid-configuration']);

        try {
            app(OidcMetadata::class)->jwks($idp);
            $this->fail('내부 jwks_uri 가 호출됐습니다.');
        } catch (SsoException $e) {
            $this->assertSame('id_token_invalid', $e->errorCode);
        }

        // 디스커버리 1회만 나가고, jwks 요청은 나가지 않아야 한다.
        $this->assertSame(['https://idp.example.test/.well-known/openid-configuration'], $sent);
    }

    /**
     * IdP 로 가는 클라이언트는 매 홉 재검증 옵션을 걸고, 그 판정자가 내부 주소를 거부한다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=remote_supplied_jwks_uri__sso
     *
     * @effects sso_revalidates_remote_supplied_jwks_uri
     */
    #[Test]
    public function the_idp_client_declares_per_hop_revalidation(): void
    {
        $options = [];
        Http::fake(function ($request, array $requestOptions) use (&$options) {
            $options[] = $requestOptions;

            return Http::response([
                'issuer' => 'https://idp.example.test',
                'authorization_endpoint' => 'https://idp.example.test/authorize',
                'token_endpoint' => 'https://idp.example.test/token',
                'jwks_uri' => 'https://idp.example.test/jwks',
            ], 200);
        });

        $idp = $this->idp(['discovery_url' => 'https://idp.example.test/.well-known/openid-configuration']);
        app(OidcMetadata::class)->discovery($idp);

        $this->assertNotSame([], $options, '요청이 전송되지 않았습니다.');
        $allowRedirects = $options[0]['allow_redirects'] ?? null;

        $this->assertIsArray($allowRedirects, '리다이렉트 재검증 옵션이 걸려 있지 않습니다.');
        $this->assertSame(['http', 'https'], $allowRedirects['protocols']);

        $onRedirect = $allowRedirects['on_redirect'];
        $blocked = 'http://instance-data/latest/meta-data/';

        try {
            $onRedirect(
                new GuzzleRequest('GET', 'https://idp.example.test/.well-known/openid-configuration'),
                new GuzzleResponse(302, ['Location' => $blocked]),
                new Uri($blocked),
            );
            $this->fail('차단되어야 하는 리다이렉트 목적지가 통과했습니다.');
        } catch (OutboundRedirectBlockedException $e) {
            $this->assertSame($blocked, $e->url);
        }
    }

    /**
     * SAML IdP 메타데이터 조회도 내부 주소를 호출 직전에 막고, 매 홉 재검증 옵션을 건다.
     *
     * 저장 검증은 IdP 를 **켤 때만** 돌아가므로(꺼진 IdP 는 건너뛴다) 이 호출 직전 검사가
     * 옛 데이터·DB 직접 수정에 대한 마지막 방어선이다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=admin_supplied_metadata_url__saml
     *
     * @effects saml_metadata_url_is_validated_before_fetch
     */
    #[Test]
    public function the_saml_metadata_client_declares_per_hop_revalidation(): void
    {
        Http::fake(['*' => Http::response('<EntityDescriptor/>', 200)]);

        $internal = $this->idp(['idp_metadata_url' => 'http://redis:6379/metadata'], 'corp_saml', 'saml');
        $rawXml = new \ReflectionMethod(SamlMetadata::class, 'rawXml');
        $metadata = app(SamlMetadata::class);

        try {
            $rawXml->invoke($metadata, $internal, true);
            $this->fail('내부 메타데이터 주소로 요청이 나갔습니다.');
        } catch (SsoException $e) {
            $this->assertSame('saml_invalid', $e->errorCode);
        }

        Http::assertNothingSent();

        $options = [];
        Http::fake(function ($request, array $requestOptions) use (&$options) {
            $options[] = $requestOptions;

            return Http::response('<EntityDescriptor/>', 200);
        });

        $public = $this->idp(['idp_metadata_url' => 'https://idp.example.test/metadata'], 'pub_saml', 'saml');
        $rawXml->invoke($metadata, $public, true);

        $onRedirect = $this->assertRedirectGuardDeclared($options);
        $this->assertRedirectHopBlocked($onRedirect, 'http://kubernetes.default.svc/api/v1/');
    }

    /**
     * 리다이렉트 차단은 일반 연결 실패와 구분된 사유로 올라온다.
     *
     * 전용 타입을 광역 catch 뒤에 두면 둘이 한 덩어리가 되어 운영자가 원인을 가릴 수 없다 —
     * 그 순서가 되돌아가면 이 단언이 깨진다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=remote_supplied_jwks_uri__sso
     *
     * @effects sso_revalidates_remote_supplied_jwks_uri
     */
    #[Test]
    public function a_blocked_redirect_is_reported_apart_from_a_connection_failure(): void
    {
        Http::fake(function () {
            throw new OutboundRedirectBlockedException('http://169.254.169.254/latest/meta-data/');
        });

        $idp = $this->idp(['discovery_url' => 'https://idp.example.test/.well-known/openid-configuration']);

        try {
            app(OidcMetadata::class)->discovery($idp, true);
            $this->fail('차단된 리다이렉트가 통과했습니다.');
        } catch (SsoException $e) {
            $this->assertSame('token_error', $e->errorCode);
            $this->assertSame('discovery redirect not allowed', $e->getMessage());
        }
    }

    /**
     * 모의 IdP 는 이 사이트 자신(루프백)이므로 내부망 차단에서 빼되 구조 위조는 계속 거부한다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=remote_supplied_jwks_uri__sso
     *
     * @effects public_redirect_hops_stay_allowed
     */
    #[Test]
    public function mock_idps_may_call_the_site_itself(): void
    {
        $mock = $this->idp([], 'mock_oidc');

        $this->assertTrue(SsoOutboundUrl::isAllowed($mock, 'http://127.0.0.1:8000/sso/mock/openid-configuration'));
        $this->assertFalse(SsoOutboundUrl::isAllowed($mock, 'file:///etc/passwd'));
        $this->assertFalse(SsoOutboundUrl::isAllowed($mock, 'http://example.test@127.0.0.1/'));
    }

    /**
     * 전송 옵션에 매 홉 재검증 가드가 걸려 있는지 확인하고 그 콜백을 돌려줍니다.
     *
     * @param  array<int, array<string, mixed>>  $options  포획한 요청 옵션 목록
     * @return callable 리다이렉트 재검증 콜백
     */
    private function assertRedirectGuardDeclared(array $options): callable
    {
        $this->assertNotSame([], $options, '요청이 전송되지 않아 옵션을 포획하지 못했습니다.');

        $allowRedirects = $options[0]['allow_redirects'] ?? null;

        $this->assertIsArray($allowRedirects, '리다이렉트 재검증 옵션이 걸려 있지 않습니다.');
        $this->assertSame(['http', 'https'], $allowRedirects['protocols']);
        $this->assertIsCallable($allowRedirects['on_redirect']);

        return $allowRedirects['on_redirect'];
    }

    /**
     * 재검증 콜백이 그 주소를 거부하는지 확인합니다.
     *
     * @param  callable  $onRedirect  재검증 콜백
     * @param  string  $url  거부되어야 하는 리다이렉트 목적지
     * @return void 반환값 없음
     */
    private function assertRedirectHopBlocked(callable $onRedirect, string $url): void
    {
        try {
            $onRedirect(
                new GuzzleRequest('GET', 'https://idp.example.test/metadata'),
                new GuzzleResponse(302, ['Location' => $url]),
                new Uri($url),
            );
            $this->fail('차단되어야 하는 리다이렉트 목적지가 통과했습니다.');
        } catch (OutboundRedirectBlockedException $e) {
            $this->assertSame($url, $e->url);
        }
    }
}
