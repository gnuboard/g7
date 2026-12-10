<?php

namespace Plugins\Sirsoft\Sso\Tests\Unit\Services;

use Firebase\JWT\JWT;
use Plugins\Sirsoft\Sso\Console\Commands\MockCommand;
use Plugins\Sirsoft\Sso\Drivers\Oidc\IdTokenValidator;
use Plugins\Sirsoft\Sso\Drivers\Oidc\OidcMetadata;
use Plugins\Sirsoft\Sso\Exceptions\SsoException;
use Plugins\Sirsoft\Sso\Mock\Oidc\MockOidcController;
use Plugins\Sirsoft\Sso\Mock\Oidc\MockOidcKeys;
use Plugins\Sirsoft\Sso\Models\IdentityProvider;
use Plugins\Sirsoft\Sso\Tests\PluginTestCase;

/**
 * id_token 검증 — 알고리즘 허용 목록, iss, aud/azp, exp/iat 오차, nonce, at_hash, kid 회전 1회 갱신, back-channel logout_token.
 *
 * @since 1.0.0
 */
class IdTokenValidationTest extends PluginTestCase
{
    /** @var IdentityProvider 모의 IdP */
    private IdentityProvider $idp;

    /**
     * 테스트 환경을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->idp = $this->mockOidcIdp();
    }

    /**
     * 기본 클레임.
     *
     * @param  array<string, mixed>  $override  바꿀 값
     * @return array<string, mixed> 클레임
     */
    private function claims(array $override = []): array
    {
        return array_merge([
            'iss' => MockOidcController::issuer(),
            'aud' => MockCommand::MOCK_CLIENT_ID,
            'sub' => 'emp-1',
            'iat' => time(),
            'exp' => time() + 300,
            'nonce' => 'n-1',
        ], $override);
    }

    /**
     * 검증합니다.
     *
     * @param  string  $jwt  검증할 토큰
     * @param  string|null  $accessToken  같은 응답의 접근 토큰
     * @return array<string, mixed> 클레임
     */
    private function validate(string $jwt, ?string $accessToken = null): array
    {
        return app(IdTokenValidator::class)->validate($this->idp, $jwt, 'n-1', $accessToken);
    }

    /**
     * 실패를 단언합니다.
     *
     * @param  string  $jwt  검증할 토큰
     * @param  string|null  $accessToken  같은 응답의 접근 토큰
     * @return void 반환값 없음
     */
    private function assertInvalid(string $jwt, ?string $accessToken = null): void
    {
        try {
            $this->validate($jwt, $accessToken);
            $this->fail('expected id_token_invalid');
        } catch (SsoException $e) {
            $this->assertSame('id_token_invalid', $e->errorCode);
        }
    }

    /**
     * 정상 id_token 의 클레임을 돌려주는지 확인한다.
     *
     * @scenario token=valid
     *
     * @effects claims_returned
     *
     * @return void 반환값 없음
     */
    public function test_valid_token(): void
    {
        $this->assertSame('emp-1', $this->validate(app(MockOidcKeys::class)->sign($this->claims()))['sub']);
    }

    /**
     * none, HS256 알고리즘 토큰을 거절하는지 확인한다.
     *
     * @scenario alg=none|HS256
     *
     * @effects rejected_before_signature
     *
     * @return void 반환값 없음
     */
    public function test_algorithm_allow_list(): void
    {
        $keys = app(MockOidcKeys::class);
        $this->assertInvalid($keys->unsigned($this->claims()));
        $this->assertInvalid($keys->signHs256WithPublicKey($this->claims()));
    }

    /**
     * 발급자, 수신자, azp 불일치를 거절하는지 확인한다.
     *
     * @scenario claim=iss|aud|azp
     *
     * @effects rejected
     *
     * @return void 반환값 없음
     */
    public function test_issuer_audience_and_azp(): void
    {
        $keys = app(MockOidcKeys::class);
        $this->assertInvalid($keys->sign($this->claims(['iss' => 'https://other.test'])));
        $this->assertInvalid($keys->sign($this->claims(['aud' => 'other'])));
        $this->assertInvalid($keys->sign($this->claims(['aud' => [MockCommand::MOCK_CLIENT_ID, 'other']])));
        $this->assertSame('emp-1', $this->validate($keys->sign($this->claims(['aud' => [MockCommand::MOCK_CLIENT_ID, 'other'], 'azp' => MockCommand::MOCK_CLIENT_ID])))['sub']);
    }

    /**
     * exp, iat 를 허용 오차 안팎으로 판정하는지 확인한다.
     *
     * @scenario claim=exp|iat, leeway=120
     *
     * @effects within_leeway_ok, beyond_rejected
     *
     * @return void 반환값 없음
     */
    public function test_time_claims_with_leeway(): void
    {
        $keys = app(MockOidcKeys::class);
        $this->assertSame('emp-1', $this->validate($keys->sign($this->claims(['exp' => time() - 60])))['sub'], '120초 오차 안');
        $this->assertInvalid($keys->sign($this->claims(['exp' => time() - 300])));
        $this->assertSame('emp-1', $this->validate($keys->sign($this->claims(['iat' => time() + 60])))['sub']);
        $this->assertInvalid($keys->sign($this->claims(['iat' => time() + 600])));
        $this->assertInvalid($keys->sign(array_diff_key($this->claims(), ['exp' => 1])));
    }

    /**
     * nonce, at_hash 불일치를 거절하는지 확인한다.
     *
     * @scenario claim=nonce|at_hash
     *
     * @effects rejected_on_mismatch
     *
     * @return void 반환값 없음
     */
    public function test_nonce_and_at_hash(): void
    {
        $keys = app(MockOidcKeys::class);
        $this->assertInvalid($keys->sign($this->claims(['nonce' => 'other'])));
        $this->assertInvalid($keys->sign(array_diff_key($this->claims(), ['nonce' => 1])));

        $atHash = IdTokenValidator::atHash('access-1', 'RS256');
        $this->assertSame('emp-1', $this->validate($keys->sign($this->claims(['at_hash' => $atHash])), 'access-1')['sub']);
        $this->assertInvalid($keys->sign($this->claims(['at_hash' => $atHash])), 'access-2');
    }

    /**
     * kid 회전 때 JWKS 를 한 번만 다시 받는지 확인한다.
     *
     * @scenario jwks=rotated|unknown_kid
     *
     * @effects jwks_refetched_once
     *
     * @return void 반환값 없음
     */
    public function test_kid_rotation_refetches_jwks_once(): void
    {
        $keys = app(MockOidcKeys::class);
        $this->validate($keys->sign($this->claims()));
        $before = $this->mockCalls['/plugins/sirsoft-sso/mock/oidc/jwks'];

        $this->assertSame('emp-1', $this->validate($keys->sign($this->claims(), rotated: true))['sub']);
        $this->assertSame($before + 1, $this->mockCalls['/plugins/sirsoft-sso/mock/oidc/jwks']);

        // 같은 회전 키는 이제 캐시에 있다 — 더 받지 않는다.
        $this->validate($keys->sign($this->claims(), rotated: true));
        $this->assertSame($before + 1, $this->mockCalls['/plugins/sirsoft-sso/mock/oidc/jwks']);
    }

    /**
     * ES256 id_token 을 받고, 같은 서명을 앞자리 0 으로 늘린 다른 표기(64바이트가 아닌 서명)는 거절하는지 확인한다.
     *
     * 모의 IdP 는 RSA 키만 내므로 JWKS 를 P-256 공개키 하나로 바꿔 끼운다. 늘린 표기는 r·s 를 DER 로 바꾸면 원래 서명과 같아져,
     * 서명 길이를 보지 않는 라이브러리(firebase/php-jwt 7.2.x)는 받아들였다.
     *
     * @scenario ec_signature=raw|zero_padded
     *
     * @effects claims_returned
     * @effects rejected
     *
     * @return void 반환값 없음
     */
    public function test_es256_accepts_raw_signature_and_rejects_padded_form(): void
    {
        // openssl 설정 파일을 못 찾는 PC(Windows 등)는 MockOidcKeys 처럼 플러그인 최소 설정으로 다시 시도한다.
        // 키 길이 칸은 EC 에서 쓰이지 않지만, 설정 파일 기본값이 없으면 PHP 가 0 으로 보고 생성을 거절해 하한(384)을 적어 둔다.
        $options = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'private_key_bits' => 384];
        $pem = null;
        $private = false;
        foreach ([$options, $options + ['config' => dirname(__DIR__, 3).'/resources/openssl/minimal.cnf']] as $attempt) {
            $private = @openssl_pkey_new($attempt);
            if ($private !== false && @openssl_pkey_export($private, $pem, null, $attempt)) {
                break;
            }
        }
        $this->assertNotFalse($private, 'openssl EC 키 생성 실패');
        $this->assertIsString($pem);
        $ec = openssl_pkey_get_details($private)['ec'];
        $jwk = [
            'kty' => 'EC', 'crv' => 'P-256', 'use' => 'sig', 'alg' => 'ES256', 'kid' => 'ec-1',
            'x' => JWT::urlsafeB64Encode(str_pad($ec['x'], 32, "\0", STR_PAD_LEFT)),
            'y' => JWT::urlsafeB64Encode(str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)),
        ];
        // 디스커버리(iss 대조)는 모의 IdP 그대로 두고 서명 키 묶음만 바꿔 끼운다.
        $metadata = \Mockery::mock(app(OidcMetadata::class))->makePartial();
        $metadata->shouldReceive('jwks')->andReturn(['keys' => [$jwk]]);
        $this->app->instance(OidcMetadata::class, $metadata);

        $token = JWT::encode($this->claims(), $pem, 'ES256', 'ec-1');
        $this->assertSame('emp-1', $this->validate($token)['sub']);

        [$head, $body, $sig] = explode('.', $token);
        $raw = JWT::urlsafeB64Decode($sig);
        $this->assertSame(64, strlen($raw));
        $padded = "\0".substr($raw, 0, 32)."\0".substr($raw, 32);
        $this->assertInvalid($head.'.'.$body.'.'.JWT::urlsafeB64Encode($padded));
    }

    /**
     * back-channel logout_token 규칙을 확인한다.
     *
     * @scenario token=logout_token
     *
     * @effects backchannel_claims_checked
     *
     * @return void 반환값 없음
     */
    public function test_logout_token_rules(): void
    {
        $keys = app(MockOidcKeys::class);
        $validator = app(IdTokenValidator::class);
        $base = ['iss' => MockOidcController::issuer(), 'aud' => MockCommand::MOCK_CLIENT_ID, 'iat' => time(), 'jti' => 'j-1', 'sid' => 's-1',
            'events' => [IdTokenValidator::BACKCHANNEL_EVENT => new \stdClass]];

        $this->assertSame('s-1', $validator->validateLogoutToken($this->idp, $keys->sign($base))['sid']);

        foreach ([['events' => []], ['nonce' => 'x'], ['sid' => null], ['jti' => null]] as $change) {
            $claims = array_filter(array_merge($base, $change), static fn ($v) => $v !== null);
            try {
                $validator->validateLogoutToken($this->idp, $keys->sign($claims));
                $this->fail('expected rejection: '.json_encode(array_keys($change)));
            } catch (SsoException $e) {
                $this->assertSame('id_token_invalid', $e->errorCode);
            }
        }
    }
}
