<?php

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Unit\Listeners;

use App\Services\PluginSettingsService;
use App\Support\SensitiveSettingMask;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Group;
use Plugins\Sirsoft\PayNhnkcp\Listeners\ValidateKcpCredentialSettingsListener;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;

/**
 * 통신 방식을 REST 로 저장할 때 현재 모드의 인증서·개인키 검증을 확인한다.
 *
 * 잘못된 인증 자료로 REST 로 바꾸면 그 순간부터 결제·취소가 막힌다. 저장 전에 막는다. 화면이 마스크를
 * 그대로 돌려보낸 개인키·비밀번호는 저장값으로 판정한다.
 *
 * 시나리오 매니페스트: `tests/scenarios/kcp-rest-settings-validation.yaml`
 */
#[Group('payment')]
class ValidateKcpCredentialSettingsListenerTest extends PluginTestCase
{
    private const IDENTIFIER = 'sirsoft-pay_nhnkcp';

    /**
     * 플러그인 번역 이름공간을 등록해 오류 문구를 실제 문장으로 읽게 합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->app['translator']->addNamespace(self::IDENTIFIER, dirname(__DIR__, 3).'/lang');
    }

    /**
     * 임시 인증서·암호화 개인키 쌍을 만든다.
     *
     * @return array{cert: string, key: string} 인증서 PEM·개인키 PEM (비밀번호 pw)
     */
    private function credential(): array
    {
        $private = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $csr = openssl_csr_new(['commonName' => 'G7TEST'], $private, ['digest_alg' => 'sha256']);
        openssl_x509_export(openssl_csr_sign($csr, null, $private, 30, ['digest_alg' => 'sha256']), $cert);
        openssl_pkey_export($private, $key, 'pw');

        return ['cert' => $cert, 'key' => $key];
    }

    /**
     * 저장된 설정을 컨테이너의 설정 서비스로 바꿔 끼운다.
     *
     * @param  array<string, mixed>  $stored  저장된(복호화된) 설정
     * @return void 반환값 없음
     */
    private function storeSettings(array $stored): void
    {
        $mock = $this->createMock(PluginSettingsService::class);
        $mock->method('get')->willReturn($stored);
        $this->app->instance(PluginSettingsService::class, $mock);
    }

    /**
     * 리스너 규칙으로 입력을 검증해 api_mode 오류 문구를 돌려준다.
     *
     * @param  array<string, mixed>  $input  설정 입력
     * @return string|null api_mode 오류 문구 (통과면 null)
     */
    private function apiModeError(array $input): ?string
    {
        $rules = (new ValidateKcpCredentialSettingsListener)->rules([], self::IDENTIFIER, $input);

        return Validator::make($input, $rules)->errors()->first('api_mode') ?: null;
    }

    /**
     * 짝이 맞는 인증서·개인키를 함께 입력하면 REST 로 저장할 수 있다.
     *
     * @scenario case=rest_with_valid_input
     *
     * @effects rest_save_passes_with_usable_credentials
     *
     * @return void 반환값 없음
     */
    public function test_rest_with_valid_credentials_passes(): void
    {
        $this->storeSettings(['is_test_mode' => true]);
        $credential = $this->credential();

        $this->assertNull($this->apiModeError([
            'api_mode' => 'rest',
            'test_cert_pem' => $credential['cert'],
            'test_private_key_pem' => $credential['key'],
            'test_private_key_password' => 'pw',
        ]));
    }

    /**
     * 인증 자료 없이 REST 로 저장하면 테스트 모드는 동봉한 KCP 공개 테스트 인증 자료로 통과하고,
     * 라이브 모드는 이유를 담아 거절한다. 테스트 인증서·개인키 중 하나만 넣으면 공개 자료로 메우지 않는다.
     *
     * PO 결정(2026-11-04): 테스트 인증 자료는 KCP 공개 고정값이라 입력하게 하지 않는다.
     *
     * @scenario case=rest_without_credentials
     *
     * @effects rest_save_rejected_with_reasons, rest_test_mode_save_uses_public_test_credentials
     *
     * @return void 반환값 없음
     */
    public function test_rest_without_credentials_uses_public_test_set_only_in_test_mode(): void
    {
        $this->storeSettings(['is_test_mode' => true]);
        $this->assertNull($this->apiModeError(['api_mode' => 'rest']), '테스트 모드는 KCP 공개 테스트 인증 자료로 통과한다');

        $this->storeSettings(['is_test_mode' => false]);
        $error = $this->apiModeError(['api_mode' => 'rest']);
        $this->assertNotNull($error, '라이브 인증 자료는 계속 필수다');
        $this->assertStringContainsString('서비스 인증서가 없습니다', $error);
        $this->assertStringContainsString('개인키가 없습니다', $error);

        $this->storeSettings(['is_test_mode' => true]);
        $error = $this->apiModeError(['api_mode' => 'rest', 'test_cert_pem' => $this->credential()['cert']]);
        $this->assertStringContainsString('개인키가 없습니다', (string) $error, '인증서만 넣으면 공개 개인키로 메우지 않는다');
    }

    /**
     * 화면이 마스크를 돌려보낸 개인키·비밀번호는 저장값으로 판정한다.
     *
     * @scenario case=rest_with_masked_secrets
     *
     * @effects rest_save_uses_stored_values_for_masked_secrets
     *
     * @return void 반환값 없음
     */
    public function test_masked_secrets_are_checked_with_stored_values(): void
    {
        $credential = $this->credential();
        $this->storeSettings([
            'is_test_mode' => true,
            'test_cert_pem' => $credential['cert'],
            'test_private_key_pem' => $credential['key'],
            'test_private_key_password' => 'pw',
        ]);

        $this->assertNull($this->apiModeError([
            'api_mode' => 'rest',
            'test_private_key_pem' => SensitiveSettingMask::MASK,
            'test_private_key_password' => SensitiveSettingMask::MASK,
        ]));

        $this->assertNotNull($this->apiModeError([
            'api_mode' => 'rest',
            'test_private_key_password' => 'wrong',
        ]));
    }

    /**
     * 기존 방식으로 저장할 때는 인증 자료를 보지 않는다.
     *
     * @scenario case=legacy_save
     *
     * @effects legacy_save_skips_credential_check
     *
     * @return void 반환값 없음
     */
    public function test_legacy_save_skips_credential_check(): void
    {
        $this->storeSettings([]);

        $this->assertNull($this->apiModeError(['api_mode' => 'legacy']));
    }

    /**
     * 라이브 모드로 저장하면 라이브 인증 자료로 판정한다 — 테스트 인증 자료만 있으면 거절.
     *
     * @scenario case=rest_live_mode
     *
     * @effects rest_save_checks_the_mode_being_saved
     *
     * @return void 반환값 없음
     */
    public function test_live_mode_is_checked_with_live_credentials(): void
    {
        $credential = $this->credential();
        $this->storeSettings([
            'is_test_mode' => true,
            'test_cert_pem' => $credential['cert'],
            'test_private_key_pem' => $credential['key'],
            'test_private_key_password' => 'pw',
        ]);

        $this->assertNotNull($this->apiModeError(['api_mode' => 'rest', 'is_test_mode' => false]));
        $this->assertNull($this->apiModeError(['api_mode' => 'rest', 'is_test_mode' => '1']));
    }

    /**
     * 이미 REST 로 저장돼 있고 인증 자료를 건드리지 않은 저장은 검사하지 않는다 — 새 설치에서 다른 설정을 저장할 수 있게.
     *
     * 인증 자료가 없다는 사실은 시스템 점검 오류로 알린다. 화면은 폼 전체를 보내므로 인증서는 저장값 그대로, 개인키·비밀번호는
     * 마스크로 온다.
     *
     * @scenario case=rest_unchanged_save
     *
     * @effects rest_save_without_credential_change_skips_check
     *
     * @return void 반환값 없음
     */
    public function test_unchanged_rest_save_skips_credential_check(): void
    {
        $this->storeSettings(['api_mode' => 'rest', 'is_test_mode' => true]);

        $this->assertNull($this->apiModeError([
            'api_mode' => 'rest',
            'is_test_mode' => true,
            'live_site_cd' => 'ABCDE',
            'test_cert_pem' => '',
            'test_private_key_pem' => '',
            'test_private_key_password' => '',
        ]));

        $credential = $this->credential();
        $this->storeSettings([
            'api_mode' => 'rest',
            'is_test_mode' => true,
            'test_cert_pem' => $credential['cert'],
            'test_private_key_pem' => $credential['key'],
            'test_private_key_password' => 'wrong-but-stored',
        ]);

        $this->assertNull($this->apiModeError([
            'api_mode' => 'rest',
            'test_cert_pem' => $credential['cert'],
            'test_private_key_pem' => SensitiveSettingMask::MASK,
            'test_private_key_password' => SensitiveSettingMask::MASK,
        ]));
    }

    /**
     * 이미 REST 여도 인증 자료를 새로 넣거나 지우거나 테스트/라이브 모드를 바꾸면 검사한다.
     *
     * @scenario case=rest_stored_with_change
     *
     * @effects rest_save_with_credential_or_mode_change_is_checked
     *
     * @return void 반환값 없음
     */
    public function test_stored_rest_is_checked_when_credentials_or_mode_change(): void
    {
        $credential = $this->credential();
        $this->storeSettings([
            'api_mode' => 'rest',
            'is_test_mode' => true,
            'test_cert_pem' => $credential['cert'],
            'test_private_key_pem' => $credential['key'],
            'test_private_key_password' => 'pw',
        ]);

        $this->assertStringContainsString('비밀번호', (string) $this->apiModeError([
            'api_mode' => 'rest',
            'test_private_key_password' => 'wrong',
        ]));

        $this->assertNotNull($this->apiModeError(['api_mode' => 'rest', 'is_test_mode' => false]));

        $this->assertStringContainsString('서비스 인증서가 없습니다', (string) $this->apiModeError([
            'api_mode' => 'rest',
            'test_cert_pem' => '',
        ]));
    }
}
