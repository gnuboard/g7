<?php

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Unit\Services;

use App\Services\PluginSettingsService;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\Group;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\NhnKcpApiException;
use Plugins\Sirsoft\PayNhnkcp\Services\KcpCredentialService;
use Plugins\Sirsoft\PayNhnkcp\Support\KcpPublicTestCredentials;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;

/**
 * KCP REST 인증 자료(서비스 인증서·PKCS8 개인키·비밀번호) 검사와 요청용 값 생성을 검증한다.
 *
 * 검사 대상 인증서와 키는 테스트 안에서 임시로 만든다. 플러그인에 동봉한 KCP 공개 테스트 인증 자료(빈 테스트 칸의 대체값)는
 * 그 파일 그대로 검증한다 — KCP 가 재발급하면 이 테스트가 만료일·발급 대상으로 알린다.
 *
 * 시나리오 매니페스트: `tests/scenarios/kcp-rest-credentials.yaml`
 */
#[Group('payment')]
class KcpCredentialServiceTest extends PluginTestCase
{
    private const PASSWORD = 'test-pass';

    /**
     * 임시 RSA 키쌍과 자기 서명 인증서를 만든다.
     *
     * @param  int  $days  인증서 유효 일수
     * @return array{cert: string, key: string, private: OpenSSLAsymmetricKey} 인증서 PEM·암호화 PKCS8 키 PEM·키 리소스
     */
    private function makeCredential(int $days = 365): array
    {
        $private = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $csr = openssl_csr_new(['commonName' => 'G7TEST'], $private, ['digest_alg' => 'sha256']);
        $x509 = openssl_csr_sign($csr, null, $private, $days, ['digest_alg' => 'sha256']);

        openssl_x509_export($x509, $cert);
        openssl_pkey_export($private, $key, self::PASSWORD);

        return ['cert' => $cert, 'key' => $key, 'private' => $private];
    }

    /**
     * 주어진 인증 자료를 돌려주는 설정으로 서비스를 만든다.
     *
     * @param  array<string, string>  $settings  플러그인 설정값
     * @return KcpCredentialService 서비스
     */
    private function makeService(array $settings): KcpCredentialService
    {
        $settingsMock = $this->createMock(PluginSettingsService::class);
        $settingsMock->method('get')->willReturn($settings);

        return new KcpCredentialService($settingsMock);
    }

    /**
     * 라이브 모드 인증 자료 설정 배열.
     *
     * @param  array{cert: string, key: string}  $credential  인증 자료
     * @param  string  $password  개인키 비밀번호
     * @return array<string, string> 설정값
     */
    private function storedSettings(array $credential, string $password = self::PASSWORD): array
    {
        return [
            'live_cert_pem' => $credential['cert'],
            'live_private_key_pem' => $credential['key'],
            'live_private_key_password' => $password,
        ];
    }

    /**
     * 짝이 맞는 유효 인증서·RSA 키는 통과하고, 대상·유효기간·지문·남은 일수를 요약한다.
     *
     * @scenario credential=valid
     *
     * @effects kcp_credentials_valid_pair_passes_inspection, kcp_credentials_report_subject_validity_and_fingerprint
     *
     * @return void 반환값 없음
     */
    public function test_valid_pair_passes_and_reports_certificate_summary(): void
    {
        $credential = $this->makeCredential(365);

        $result = $this->makeService([])->inspect($credential['cert'], $credential['key'], self::PASSWORD);

        $this->assertTrue($result['ok']);
        $this->assertSame([], $result['errors']);
        $this->assertSame([], $result['warnings']);
        $this->assertSame('G7TEST', $result['subject']);
        $this->assertNotNull($result['valid_to']);
        $this->assertGreaterThanOrEqual(363, $result['days_left']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $result['fingerprint']);
    }

    /**
     * 인증서·개인키가 비어 있으면 각각 누락 오류로 보고한다.
     *
     * @scenario credential=missing
     *
     * @effects kcp_credentials_missing_cert_or_key_is_reported
     *
     * @return void 반환값 없음
     */
    public function test_missing_cert_and_key_are_reported(): void
    {
        $result = $this->makeService([])->inspect('', '  ', self::PASSWORD);

        $this->assertFalse($result['ok']);
        $this->assertSame(['cert_missing', 'key_missing'], $result['errors']);
    }

    /**
     * 개인키 비밀번호가 틀리면 키를 열 수 없는 오류로 보고한다.
     *
     * @scenario credential=wrong_password
     *
     * @effects kcp_credentials_wrong_password_is_key_invalid
     *
     * @return void 반환값 없음
     */
    public function test_wrong_password_is_reported_as_invalid_key(): void
    {
        $credential = $this->makeCredential();

        $result = $this->makeService([])->inspect($credential['cert'], $credential['key'], 'wrong');

        $this->assertFalse($result['ok']);
        $this->assertSame(['key_invalid'], $result['errors']);
    }

    /**
     * 다른 키쌍의 인증서와 개인키 조합은 짝 불일치로 거절한다.
     *
     * @scenario credential=mismatch
     *
     * @effects kcp_credentials_mismatched_pair_is_rejected
     *
     * @return void 반환값 없음
     */
    public function test_certificate_of_another_key_pair_is_rejected(): void
    {
        $first = $this->makeCredential();
        $second = $this->makeCredential();

        $result = $this->makeService([])->inspect($first['cert'], $second['key'], self::PASSWORD);

        $this->assertFalse($result['ok']);
        $this->assertSame(['key_mismatch'], $result['errors']);
    }

    /**
     * RSA 가 아닌(EC) 개인키는 SHA256withRSA 서명에 쓸 수 없어 거절한다.
     *
     * @scenario credential=non_rsa
     *
     * @effects kcp_credentials_non_rsa_key_is_rejected
     *
     * @return void 반환값 없음
     */
    public function test_non_rsa_key_is_rejected(): void
    {
        $credential = $this->makeCredential();
        $ec = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($ec, $ecKey, self::PASSWORD);

        $result = $this->makeService([])->inspect($credential['cert'], $ecKey, self::PASSWORD);

        $this->assertFalse($result['ok']);
        $this->assertSame(['key_not_rsa'], $result['errors']);
    }

    /**
     * 만료된 인증서는 거절하고, 인증 자료가 없으면 사용 가능 확인이 예외를 던진다.
     *
     * @scenario credential=expired
     *
     * @effects kcp_credentials_expired_cert_is_rejected
     *
     * @return void 반환값 없음
     */
    public function test_expired_certificate_is_rejected_and_unusable(): void
    {
        $credential = $this->makeCredential(1);
        $service = $this->makeService($this->storedSettings($credential));

        $result = $service->inspect($credential['cert'], $credential['key'], self::PASSWORD, time() + 3 * 86400);

        $this->assertFalse($result['ok']);
        $this->assertSame(['cert_expired'], $result['errors']);

        // 저장된 값 검사는 현재 시각 기준이라 이 인증서는 아직 유효하다 — 만료 판정은 위 기준 시각으로 고정했다.
        $service->assertUsable(false);
        $this->expectException(NhnKcpApiException::class);
        // 빈 라이브 인증 자료는 쓸 수 없다 (라이브에는 대체값이 없다)
        $this->makeService([])->assertUsable(false);
    }

    /**
     * 30일 안에 만료되는 인증서는 쓸 수 있되 만료 임박 경고를 붙인다.
     *
     * @scenario credential=expiring
     *
     * @effects kcp_credentials_expiring_cert_warns_within_30_days
     *
     * @return void 반환값 없음
     */
    public function test_certificate_expiring_within_30_days_only_warns(): void
    {
        $credential = $this->makeCredential(20);

        $result = $this->makeService([])->inspect($credential['cert'], $credential['key'], self::PASSWORD);

        $this->assertTrue($result['ok']);
        $this->assertSame(['cert_expiring_soon'], $result['warnings']);
    }

    /**
     * 저장된 인증서는 줄바꿈 없이 직렬화되고, 서명은 인증서 공개키로 같은 대상 문자열만 검증된다.
     *
     * @scenario credential=valid
     *
     * @effects kcp_cert_info_strips_line_breaks, kcp_sign_data_verifies_with_the_cert_public_key
     *
     * @return void 반환값 없음
     */
    public function test_cert_info_and_signature_are_built_from_stored_credentials(): void
    {
        $credential = $this->makeCredential();
        $service = $this->makeService($this->storedSettings($credential));

        $certInfo = $service->certInfo(false);
        $this->assertStringStartsWith('-----BEGIN CERTIFICATE-----', $certInfo);
        $this->assertStringNotContainsString("\n", $certInfo);
        $this->assertStringNotContainsString("\r", $certInfo);

        $signature = base64_decode($service->sign(false, 'T0000', '20261103000000', 'STSC'), true);
        $this->assertNotFalse($signature);

        $publicKey = openssl_pkey_get_public($credential['cert']);
        $this->assertSame(1, openssl_verify('T0000^20261103000000^STSC', $signature, $publicKey, OPENSSL_ALGO_SHA256));
        $this->assertSame(0, openssl_verify('T0000^20261103000000^STPC', $signature, $publicKey, OPENSSL_ALGO_SHA256));
    }

    /**
     * 테스트 모드에서 테스트 인증서·개인키가 둘 다 비어 있으면 동봉한 KCP 공개 테스트 인증 자료를 쓴다 —
     * KCP 발급(spl.kcp.co.kr) 인증서, 2031-06-28 만료, 서명은 그 인증서 공개키로 검증된다.
     *
     * @scenario credential=public_test
     *
     * @effects kcp_credentials_test_mode_uses_bundled_public_test_set
     *
     * @return void 반환값 없음
     */
    public function test_test_mode_uses_the_bundled_kcp_public_test_set(): void
    {
        $service = $this->makeService([]);

        $result = $service->inspectStored(true);

        $this->assertTrue($result['ok'], implode(',', $result['errors']));
        $this->assertSame('public_test', $result['source']);
        $this->assertSame('2021062910000024', $result['subject']);
        $this->assertStringStartsWith('2031-06-28', (string) $result['valid_to']);

        $signature = base64_decode($service->sign(true, 'T0000', '26110400000001', 'STSC'), true);
        $this->assertSame(1, openssl_verify('T0000^26110400000001^STSC', $signature, openssl_pkey_get_public(KcpPublicTestCredentials::certPem()), OPENSSL_ALGO_SHA256));
        $this->assertSame(str_replace(["\r", "\n"], '', trim(KcpPublicTestCredentials::certPem())), $service->certInfo(true));
    }

    /**
     * 테스트 모드는 설정에 남은 값과 무관하게 공개 테스트 자료를 쓰고, 라이브는 저장값만 쓴다.
     *
     * @scenario credential=public_test
     *
     * @effects kcp_credentials_public_test_set_never_overrides_or_fills_live
     *
     * @return void 반환값 없음
     */
    public function test_test_mode_ignores_stored_values_and_live_uses_only_stored_values(): void
    {
        $credential = $this->makeCredential();
        $service = $this->makeService($this->storedSettings($credential) + [
            'test_cert_pem' => $credential['cert'],
            'test_private_key_pem' => $credential['key'],
            'test_private_key_password' => self::PASSWORD,
        ]);

        $test = $service->inspectStored(true);
        $this->assertSame('public_test', $test['source']);
        $this->assertSame('2021062910000024', $test['subject']);

        $live = $service->inspectStored(false);
        $this->assertSame('stored', $live['source']);
        $this->assertSame('G7TEST', $live['subject']);

        $empty = $this->makeService([])->inspectStored(false);
        $this->assertSame('stored', $empty['source']);
        $this->assertSame(['cert_missing', 'key_missing'], $empty['errors']);
    }

    /**
     * 검사 결과와 서명 실패 예외에 PEM 원문·비밀번호가 담기지 않는다.
     *
     * @scenario credential=wrong_password
     *
     * @effects kcp_credentials_errors_never_include_secrets
     *
     * @return void 반환값 없음
     */
    public function test_inspection_and_exceptions_never_carry_secrets(): void
    {
        $credential = $this->makeCredential();
        $service = $this->makeService($this->storedSettings($credential, 'wrong-secret-pw'));

        $result = $service->inspectStored(true);
        $serialized = json_encode($result);
        $this->assertStringNotContainsString('PRIVATE KEY', $serialized);
        $this->assertStringNotContainsString('BEGIN CERTIFICATE', $serialized);
        $this->assertStringNotContainsString('wrong-secret-pw', $serialized);

        try {
            $service->sign(false, 'T0000', '20261103000000', 'STSC');
            $this->fail('서명이 실패해야 한다');
        } catch (NhnKcpApiException $e) {
            $this->assertStringNotContainsString('wrong-secret-pw', $e->getMessage());
            $this->assertStringNotContainsString('PRIVATE KEY', $e->getMessage());
            // 원인은 오류 코드가 아니라 설정 화면과 같은 번역 문구로 보인다(관리자 실패 안내에 그대로 노출)
            $this->assertStringContainsString(__('sirsoft-pay_nhnkcp::messages.settings.credential_errors.key_invalid'), $e->getMessage());
        }
    }
}
