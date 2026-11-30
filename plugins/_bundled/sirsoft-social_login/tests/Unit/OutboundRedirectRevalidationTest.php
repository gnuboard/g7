<?php

namespace Plugins\Sirsoft\SocialLogin\Tests\Unit;

use App\Exceptions\OutboundRedirectBlockedException;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Plugins\Sirsoft\SocialLogin\Drivers\OidcDriver;
use Plugins\Sirsoft\SocialLogin\DTO\AuthorizationRequest;
use Plugins\Sirsoft\SocialLogin\Exceptions\ProviderException;
use Plugins\Sirsoft\SocialLogin\Services\IdTokenVerifier;
use Plugins\Sirsoft\SocialLogin\Services\ProviderTestService;
use Plugins\Sirsoft\SocialLogin\Support\OutboundUrl;
use Plugins\Sirsoft\SocialLogin\Tests\PluginTestCase;

/**
 * 제공자로 나가는 요청이 내부망을 타격하지 못하는지 검증한다 (SSRF 방어).
 *
 * `jwks_uri` 는 **제공자 응답에서 오므로** 저장 검사가 닿지 않고, 관리자 권한 없이 로그인 흐름만으로
 * 유발된다 — 호출 직전 검사가 유일한 방어선이다. 관리자 화면의 「주소 자동 확인」은 저장조차 하지 않고
 * 요청 본문의 주소를 바로 호출하므로 가장 악용하기 쉽다.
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
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        Config::set('g7_settings.core.security.allow_internal_outbound_urls', false);
    }

    /**
     * 토큰 교환에 넘길 왕복 시작 정보를 만듭니다.
     *
     * @return AuthorizationRequest 시작 정보
     */
    private function authorizationRequest(): AuthorizationRequest
    {
        return new AuthorizationRequest(
            providerKey: 'custom',
            intent: 'login',
            redirect: '/',
            state: 'state-abc',
            callbackUrl: 'https://site.example.test/social/callback/custom',
            createdAt: time(),
        );
    }

    /**
     * 내부망 주소는 보낼 수 없다고 판정한다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=admin_supplied_endpoint__social_login
     *
     * @effects social_login_validates_admin_supplied_endpoints
     */
    #[Test]
    public function it_refuses_internal_addresses(): void
    {
        $this->assertFalse(OutboundUrl::isAllowed('http://169.254.169.254/latest/meta-data/'));
        $this->assertFalse(OutboundUrl::isAllowed('http://100.100.100.200/latest/meta-data/'));
        $this->assertFalse(OutboundUrl::isAllowed('http://instance-data/latest/meta-data/'));
        $this->assertFalse(OutboundUrl::isAllowed('http://redis:6379/'));
        $this->assertFalse(OutboundUrl::isAllowed('http://kubernetes.default.svc/api/v1/'));
        $this->assertFalse(OutboundUrl::isAllowed('http://127.0.0.1:9200/_cat/indices'));
    }

    /**
     * 공개 제공자 주소는 그대로 허용한다 — 차단 방향 과잉의 안전망.
     *
     * @return void 반환값 없음
     *
     * @scenario case=admin_supplied_endpoint__social_login
     *
     * @effects public_redirect_hops_stay_allowed
     */
    #[Test]
    public function it_still_allows_public_provider_addresses(): void
    {
        $this->assertTrue(OutboundUrl::isAllowed('https://accounts.example.test/.well-known/openid-configuration'));
        $this->assertTrue(OutboundUrl::isAllowed('https://idp.example.test:8443/oauth/token'));
    }

    /**
     * 모의 제공자는 이 사이트 자신(루프백)을 부르되 구조 위조는 계속 거부한다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=admin_supplied_endpoint__social_login
     *
     * @effects public_redirect_hops_stay_allowed
     */
    #[Test]
    public function mock_providers_may_call_the_site_itself(): void
    {
        $this->assertTrue(OutboundUrl::isAllowed('http://127.0.0.1:8000/social/mock/token', isMock: true));
        $this->assertFalse(OutboundUrl::isAllowed('file:///etc/passwd', isMock: true));
        $this->assertFalse(OutboundUrl::isAllowed('http://example.test@127.0.0.1/', isMock: true));
    }

    /**
     * 「내부 주소 허용」을 켜면 사내 제공자를 쓸 수 있다 — 운영 옵트인.
     *
     * @return void 반환값 없음
     *
     * @scenario case=admin_supplied_endpoint__social_login
     *
     * @effects social_login_validates_admin_supplied_endpoints
     */
    #[Test]
    public function the_internal_opt_in_allows_in_house_providers(): void
    {
        Config::set('g7_settings.core.security.allow_internal_outbound_urls', true);

        $this->assertTrue(OutboundUrl::isAllowed('http://sso.corp.lan/oauth/token'));
        $this->assertFalse(OutboundUrl::isAllowed('http://sso.example.test@169.254.169.254/'));
    }

    /**
     * 내부망 discovery 주소는 호출 직전에 막는다 — 요청이 나가지 않는다.
     *
     * 관리자 화면의 「주소 자동 확인」(`ProviderAdminService::discover`)도 이 경로를 지난다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=admin_supplied_endpoint__social_login
     *
     * @effects social_login_validates_admin_supplied_endpoints
     */
    #[Test]
    public function it_blocks_an_internal_discovery_url_at_call_time(): void
    {
        Http::fake(['*' => Http::response('{}', 200)]);

        $driver = (new OidcDriver)->withConfig(['key' => 'custom', 'discovery_url' => 'http://redis:6379/']);

        try {
            $driver->discovery('http://redis:6379/');
            $this->fail('내부 discovery 주소가 호출됐습니다.');
        } catch (ProviderException $e) {
            $this->assertSame('discovery_failed', $e->errorCode);
        }

        Http::assertNothingSent();
    }

    /**
     * 관리자가 넣은 토큰 주소가 내부망이면 토큰 교환 요청이 나가지 않는다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=admin_supplied_endpoint__social_login
     *
     * @effects social_login_validates_admin_supplied_endpoints
     */
    #[Test]
    public function it_blocks_an_internal_token_endpoint(): void
    {
        Http::fake(['*' => Http::response(['access_token' => 'x'], 200)]);

        $driver = (new OidcDriver)->withConfig([
            'key' => 'custom',
            'client_id' => 'cid',
            'authorize_url' => 'https://idp.example.test/authorize',
            'token_url' => 'http://169.254.169.254/token',
            'jwks_url' => 'https://idp.example.test/jwks',
            'issuer' => 'https://idp.example.test',
        ]);

        try {
            $driver->exchangeCode('code-0001', $this->authorizationRequest());
            $this->fail('내부 토큰 주소로 요청이 나갔습니다.');
        } catch (ProviderException $e) {
            $this->assertSame('token_exchange_failed', $e->errorCode);
            $this->assertSame('url_not_allowed', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    /**
     * 제공자로 가는 클라이언트는 매 홉 재검증 옵션을 걸고, 그 판정자가 내부 주소를 거부한다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=remote_supplied_jwks_uri__social_login
     *
     * @effects social_login_revalidates_remote_supplied_jwks_uri
     */
    #[Test]
    public function the_provider_client_declares_per_hop_revalidation(): void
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

        (new OidcDriver)->withConfig(['key' => 'custom'])
            ->discovery('https://idp.example.test/.well-known/openid-configuration');

        $this->assertNotSame([], $options, '요청이 전송되지 않았습니다.');
        $allowRedirects = $options[0]['allow_redirects'] ?? null;

        $this->assertIsArray($allowRedirects, '리다이렉트 재검증 옵션이 걸려 있지 않습니다.');
        $this->assertSame(['http', 'https'], $allowRedirects['protocols']);

        $onRedirect = $allowRedirects['on_redirect'];
        $blocked = 'http://metadata.goog/computeMetadata/v1/';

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
     * 제공자 응답이 준 서명 키 주소가 내부망이면 그 조회 요청이 나가지 않는다.
     *
     * 이 경로가 2차 SSRF 의 유일한 방어선이다 — `jwks_uri` 는 제공자 응답에서 오므로 저장 검사가
     * 닿지 않고, 관리자 권한 없이 로그인 흐름만으로 유발된다. `discovery()` 쪽 단언으로는
     * 이 지점을 재지 못해 따로 잠근다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=remote_supplied_jwks_uri__social_login
     *
     * @effects social_login_revalidates_remote_supplied_jwks_uri
     */
    #[Test]
    public function it_blocks_a_remote_supplied_internal_jwks_uri(): void
    {
        Http::fake(['*' => Http::response(['keys' => [['kid' => 'k1']]], 200)]);

        $method = new \ReflectionMethod(IdTokenVerifier::class, 'findKey');

        try {
            $method->invoke(app(IdTokenVerifier::class), 'http://169.254.169.254/jwks', 'k1', false);
            $this->fail('내부 서명 키 주소로 요청이 나갔습니다.');
        } catch (ProviderException $e) {
            $this->assertSame('jwks_fetch_failed', $e->errorCode);
            $this->assertSame('url_not_allowed', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    /**
     * 서명 키 조회 클라이언트도 매 홉 재검증 옵션을 걸고, 그 판정자가 내부 주소를 거부한다.
     *
     * 공개 주소로 시작한 뒤 302 로 내부를 가리키는 경로가 차단되는지를 이 지점에서 직접 잰다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=remote_supplied_jwks_uri__social_login
     *
     * @effects social_login_revalidates_remote_supplied_jwks_uri
     */
    #[Test]
    public function the_jwks_client_declares_per_hop_revalidation(): void
    {
        $options = [];
        Http::fake(function ($request, array $requestOptions) use (&$options) {
            $options[] = $requestOptions;

            return Http::response(['keys' => [['kid' => 'k1', 'kty' => 'RSA']]], 200);
        });

        $method = new \ReflectionMethod(IdTokenVerifier::class, 'findKey');
        $method->invoke(app(IdTokenVerifier::class), 'https://idp.example.test/jwks', 'k1', true);

        $onRedirect = $this->assertRedirectGuardDeclared($options);
        $this->assertRedirectHopBlocked($onRedirect, 'http://100.100.100.200/latest/meta-data/');
    }

    /**
     * 서명 키 연결 시험도 내부 주소를 거부하고, 그 클라이언트에 매 홉 재검증이 걸려 있다.
     *
     * 이 시험은 「그 주소에 닿는가」를 운영자에게 그대로 알려 주므로 검사 없이 두면 내부망 포트
     * 스캔 오라클이 된다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=admin_supplied_endpoint__social_login
     *
     * @effects social_login_validates_admin_supplied_endpoints
     */
    #[Test]
    public function the_jwks_reachability_test_refuses_internal_addresses(): void
    {
        $driver = (new OidcDriver)->withConfig(['key' => 'custom']);
        $method = new \ReflectionMethod(ProviderTestService::class, 'assertJwksReachable');
        $service = app(ProviderTestService::class);

        Http::fake(['*' => Http::response(['keys' => [['kid' => 'k1']]], 200)]);

        try {
            $method->invoke($service, $driver, 'http://kubernetes.default.svc/jwks');
            $this->fail('내부 주소 연결 시험이 통과했습니다.');
        } catch (ProviderException $e) {
            $this->assertSame('jwks_unreachable', $e->errorCode);
            $this->assertSame('url_not_allowed', $e->getMessage());
        }

        Http::assertNothingSent();

        $options = [];
        Http::fake(function ($request, array $requestOptions) use (&$options) {
            $options[] = $requestOptions;

            return Http::response(['keys' => [['kid' => 'k1', 'kty' => 'RSA']]], 200);
        });

        $method->invoke($service, $driver, 'https://idp.example.test/jwks');

        $onRedirect = $this->assertRedirectGuardDeclared($options);
        $this->assertRedirectHopBlocked($onRedirect, 'http://instance-data/latest/meta-data/');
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
                new GuzzleRequest('GET', 'https://idp.example.test/jwks'),
                new GuzzleResponse(302, ['Location' => $url]),
                new Uri($url),
            );
            $this->fail('차단되어야 하는 리다이렉트 목적지가 통과했습니다.');
        } catch (OutboundRedirectBlockedException $e) {
            $this->assertSame($url, $e->url);
        }
    }
}
