<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Unit\Controllers;

use App\Http\Controllers\Api\Base\AdminBaseController;
use App\Services\PluginSettingsService;
use Illuminate\Support\Facades\Http;
use Plugins\Sirsoft\PayNhnkcp\Controllers\HealthCheckController;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;

require_once dirname(__DIR__, 3).'/src/Controllers/HealthCheckController.php';

class HealthCheckControllerTest extends PluginTestCase
{
    /**
     * 점검 문구가 플러그인 번역(`sirsoft-pay_nhnkcp::messages.health.*`)을 거치므로 _bundled 의 lang 을 등록합니다.
     * 기반 클래스(PluginTestCase)도 같은 등록을 하지만, 이 시험이 기대는 전제라 여기서도 분명히 둔다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->app['translator']->addNamespace('sirsoft-pay_nhnkcp', dirname(__DIR__, 3).'/lang');
    }

    /**
     * 공인 송신 IP 조회가 되면 결제서버 IP 로 그 주소와 출처 「공인 송신 IP」 를 알려 줍니다.
     *
     * @scenario case=c01
     *
     * @effects health_check_summary_localized
     *
     * @return void 반환값 없음
     */
    public function test_health_summary_exposes_public_cancel_server_ip(): void
    {
        Http::fake([
            'api.ipify.org*' => Http::response(['ip' => '203.0.113.45']),
        ]);

        $response = app(HealthCheckController::class)->check();
        $payload = $response->getData(true);

        $this->assertSame('203.0.113.45', data_get($payload, 'data.summary.cancel_server_ip.address'));
        $this->assertSame('public_outbound', data_get($payload, 'data.summary.cancel_server_ip.source'));
        $this->assertSame('공인 송신 IP', data_get($payload, 'data.summary.cancel_server_ip.source_label'));
    }

    /**
     * 공인 IP 조회가 실패하면 서버 변수의 주소를 「서버 IP 후보」 로 알려 줍니다.
     *
     * @scenario case=c02
     *
     * @effects health_check_summary_localized
     *
     * @return void 반환값 없음
     */
    public function test_health_summary_falls_back_to_server_addr_when_public_ip_lookup_fails(): void
    {
        Http::fake([
            'api.ipify.org*' => Http::response([], 500),
        ]);

        $this->app['request']->server->set('SERVER_ADDR', '198.51.100.7');
        $_SERVER['SERVER_ADDR'] = '198.51.100.7';

        $response = app(HealthCheckController::class)->check();
        $payload = $response->getData(true);

        $this->assertSame('198.51.100.7', data_get($payload, 'data.summary.cancel_server_ip.address'));
        $this->assertSame('server_variable', data_get($payload, 'data.summary.cancel_server_ip.source'));
        $this->assertSame('서버 IP 후보', data_get($payload, 'data.summary.cancel_server_ip.source_label'));
    }

    /**
     * 영어로 보는 관리자에게는 시스템 점검 항목(이름·결과·조치 안내)과 결제서버 IP 출처도 영어로 나간다.
     *
     * 카드 제목·건수·결제 경로 줄은 화면 번역 키로 이미 바뀌지만, 항목 줄은 서버가 문구를 만들어 보내므로
     * 서버 번역을 거치지 않으면 영어 화면에 한국어 줄이 섞인다(2026-10-07 실측: 「PHP exec() 함수」·「파일 존재」).
     *
     * @return void 반환값 없음
     *
     * @scenario case=c03
     *
     * @effects health_check_summary_localized
     */
    public function test_health_check_rows_follow_the_request_locale(): void
    {
        Http::fake([
            'api.ipify.org*' => Http::response(['ip' => '203.0.113.45']),
        ]);
        app()->setLocale('en');

        $payload = app(HealthCheckController::class)->check()->getData(true);

        $checks = data_get($payload, 'data.checks', []);
        $this->assertNotEmpty($checks);
        foreach ($checks as $check) {
            foreach (['label', 'detail', 'remediation'] as $field) {
                $text = (string) ($check[$field] ?? '');
                $this->assertDoesNotMatchRegularExpression('/[\x{AC00}-\x{D7A3}]/u', $text, "{$check['id']}.{$field}: {$text}");
            }
        }
        $this->assertSame('Public outbound IP', data_get($payload, 'data.summary.cancel_server_ip.source_label'));
    }

    /**
     * 점검 컨트롤러는 다른 관리자 컨트롤러와 같은 기반(AdminBaseController)과 응답 헬퍼(ResponseHelper)를 쓴다.
     *
     * 응답은 `success`·`message`·`data` 를 갖고, 화면이 읽는 `data.summary`·`data.checks` 형태는 그대로다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=c04
     *
     * @effects health_check_summary_localized
     */
    public function test_health_check_uses_admin_base_and_response_helper_envelope(): void
    {
        Http::fake([
            'api.ipify.org*' => Http::response(['ip' => '203.0.113.45']),
        ]);

        $controller = app(HealthCheckController::class);
        $this->assertInstanceOf(AdminBaseController::class, $controller);

        $payload = $controller->check()->getData(true);

        $this->assertTrue($payload['success']);
        $this->assertSame('시스템 점검을 마쳤습니다.', $payload['message'] ?? null);
        $this->assertIsArray(data_get($payload, 'data.summary'));
        $this->assertIsArray(data_get($payload, 'data.checks'));
    }

    /**
     * 플러그인 설정 수정 권한이 없는 관리자에게는 실행 권한 자동 복구를 하지 않고, 「복구 실패」가 아니라
     * 「권한이 없어 자동 복구를 하지 않았다」고 알린다. 파일 권한은 그대로 둔다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=c05
     *
     * @effects health_check_cli_recovery_skipped_without_permission
     */
    public function test_cli_binary_without_permission_reports_recovery_skipped_not_failed(): void
    {
        $dir = sys_get_temp_dir().'/nhnkcp_health_'.uniqid();
        mkdir($dir);
        $file = $dir.'/test_cli';
        file_put_contents($file, '');
        @chmod($file, 0644);
        $beforeMode = substr(sprintf('%o', fileperms($file)), -4);

        try {
            $controller = app(HealthCheckController::class);
            $binDir = new \ReflectionProperty(HealthCheckController::class, 'binDir');
            $binDir->setAccessible(true);
            $binDir->setValue($controller, $dir);
            $check = new \ReflectionMethod(HealthCheckController::class, 'checkCliBinary');
            $check->setAccessible(true);

            // 로그인하지 않았다 → core.plugins.update 판정이 거짓
            $row = $check->invoke($controller, 'test_cli', 'linux');

            $this->assertSame('error', $row['status']);
            $this->assertSame(
                __('sirsoft-pay_nhnkcp::messages.health.cli.not_executable_no_permission', ['before' => $beforeMode]),
                $row['detail']
            );
            $this->assertStringNotContainsString('자동 복구 실패', $row['detail']);
            $this->assertNotEmpty($row['remediation'] ?? '');
            $this->assertSame($beforeMode, substr(sprintf('%o', fileperms($file)), -4), '권한이 없으면 파일 권한을 바꾸지 않는다');
        } finally {
            @unlink($file);
            @rmdir($dir);
        }
    }

    /**
     * 통신 방식을 설정 서비스로 바꿔 끼운다.
     *
     * @param  array<string, mixed>  $settings  플러그인 설정
     * @return void 반환값 없음
     */
    private function useSettings(array $settings): void
    {
        $mock = $this->createMock(PluginSettingsService::class);
        $mock->method('get')->willReturn($settings);
        $this->app->instance(PluginSettingsService::class, $mock);
    }

    /**
     * REST 모드는 cURL·OpenSSL·인증 자료만 점검하고, 인증서 요약에는 원문·개인키를 싣지 않는다.
     *
     * @scenario case=c06
     *
     * @effects health_check_rest_mode_checks_rest_prerequisites
     *
     * @return void 반환값 없음
     */
    public function test_rest_mode_checks_rest_prerequisites_and_summarizes_certificate(): void
    {
        Http::fake(['api.ipify.org*' => Http::response(['ip' => '203.0.113.45'])]);
        $private = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $csr = openssl_csr_new(['commonName' => 'G7TEST'], $private, ['digest_alg' => 'sha256']);
        openssl_x509_export(openssl_csr_sign($csr, null, $private, 20, ['digest_alg' => 'sha256']), $cert);
        openssl_pkey_export($private, $key, 'pw');
        $this->useSettings([
            'api_mode' => 'rest',
            'is_test_mode' => true,
            'test_cert_pem' => $cert,
            'test_private_key_pem' => $key,
            'test_private_key_password' => 'pw',
        ]);

        $payload = app(HealthCheckController::class)->check()->getData(true);

        $this->assertSame(['curl_extension', 'openssl_extension', 'rest_credentials'], array_column(data_get($payload, 'data.checks'), 'id'));
        $this->assertSame('rest', data_get($payload, 'data.summary.api_mode'));
        $this->assertTrue(data_get($payload, 'data.summary.pc_payment_ready'));
        // 20일 남은 인증서 — 쓸 수 있되 만료 임박 경고
        $this->assertSame('warning', data_get($payload, 'data.checks.2.status'));
        $this->assertSame('G7TEST', data_get($payload, 'data.summary.rest_credentials.subject'));
        $this->assertSame('test', data_get($payload, 'data.summary.rest_credentials.mode'));
        $this->assertNotNull(data_get($payload, 'data.summary.cancel_server_ip'));
        $json = json_encode($payload);
        $this->assertStringNotContainsString('BEGIN', $json);
        $this->assertStringNotContainsString('PRIVATE KEY', $json);
    }

    /**
     * REST 테스트 모드에서 테스트 인증 자료를 넣지 않았으면 동봉한 KCP 공개 테스트 인증서로 점검을 통과하고,
     * 요약과 점검 줄이 「KCP 공개 테스트 인증서 사용 중」임을 알린다.
     *
     * @scenario case=c06
     *
     * @effects health_check_rest_test_mode_reports_public_test_credentials
     *
     * @return void 반환값 없음
     */
    public function test_rest_test_mode_without_credentials_reports_the_public_test_set(): void
    {
        Http::fake(['api.ipify.org*' => Http::response(['ip' => '203.0.113.45'])]);
        $this->useSettings(['api_mode' => 'rest', 'is_test_mode' => true]);

        $payload = app(HealthCheckController::class)->check()->getData(true);

        $this->assertSame('ok', data_get($payload, 'data.checks.2.status'));
        $this->assertTrue(data_get($payload, 'data.summary.pc_payment_ready'));
        $this->assertSame('public_test', data_get($payload, 'data.summary.rest_credentials.source'));
        $this->assertSame('2021062910000024', data_get($payload, 'data.summary.rest_credentials.subject'));
        $this->assertStringContainsString(
            (string) __('sirsoft-pay_nhnkcp::messages.health.rest_credentials.public_test_label'),
            (string) data_get($payload, 'data.checks.2.detail'),
        );
    }

    /**
     * 기존 방식은 지금 점검 항목에 「2.0.0 에서 제거」 경고를 더한다(결제 준비 여부는 바꾸지 않는다).
     *
     * @scenario case=c07
     *
     * @effects health_check_legacy_mode_warns_removal_in_2_0_0
     *
     * @return void 반환값 없음
     */
    public function test_legacy_mode_adds_removal_warning(): void
    {
        Http::fake(['api.ipify.org*' => Http::response(['ip' => '203.0.113.45'])]);
        $this->useSettings(['api_mode' => 'legacy', 'is_test_mode' => true]);

        $payload = app(HealthCheckController::class)->check()->getData(true);
        $notice = collect(data_get($payload, 'data.checks'))->firstWhere('id', 'legacy_api_mode');

        $this->assertSame('legacy', data_get($payload, 'data.summary.api_mode'));
        $this->assertSame('warning', $notice['status'] ?? null);
        $this->assertStringContainsString('2.0.0', $notice['detail'] ?? '');
    }
}
