<?php

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Unit\Services;

use App\Services\PluginSettingsService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use Plugins\Sirsoft\PayNhnkcp\Services\KcpCredentialService;
use Plugins\Sirsoft\PayNhnkcp\Services\NhnKcpApiService;
use Plugins\Sirsoft\PayNhnkcp\Services\RestKcpTransport;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;

/**
 * 에스크로 결제창으로 인증한 거래는 에스크로 site_cd 로 승인한다.
 *
 * 에스크로 결제창은 에스크로 site_cd(테스트 T0007)로 열린다. 승인을 일반 site_cd(T0000)로 보내면 KCP 가
 * 「[8014] 에스크로 거래 불가 가맹점」으로 거절한다(2026-12-19 실측: 같은 인증값을 T0000 승인 → 8014,
 * T0007 승인 → V000 발급). 결제창이 돌려준 site_cd 는 브라우저 값이므로 설정의 에스크로 site_cd 와 같을 때만
 * 따르고, 그 밖의 값은 일반 site_cd 로 승인한다.
 *
 * 시나리오 매니페스트: `tests/scenarios/kcp-escrow-approval-site-code.yaml`
 */
#[Group('payment')]
class EscrowApprovalSiteCodeTest extends PluginTestCase
{
    private const APPROVE_URL = 'https://stg-spl.kcp.co.kr/gw/enc/v1/payment';

    /**
     * 설정으로 API 서비스를 만든다.
     *
     * @param  string  $apiMode  연동 방식 (rest·legacy)
     * @return NhnKcpApiService API 서비스
     */
    private function apiService(string $apiMode): NhnKcpApiService
    {
        $settings = $this->createMock(PluginSettingsService::class);
        $settings->method('get')->willReturn([
            'is_test_mode' => true,
            'api_mode' => $apiMode,
            'test_site_cd' => 'T0000',
            'test_site_key' => 'TEST_SITE_KEY_0000',
            'escrow_test_site_cd' => 'T0007',
            'live_site_cd' => '',
            'live_site_key' => '',
        ]);

        return new NhnKcpApiService($settings, new RestKcpTransport(new KcpCredentialService($settings)));
    }

    /**
     * REST 승인: 에스크로 결제창(site_cd=T0007)으로 인증한 거래는 T0007 로 승인한다.
     *
     * @scenario mode=rest, window=escrow
     *
     * @effects escrow_window_is_approved_with_escrow_site_cd
     *
     * @return void 반환값 없음
     */
    public function test_rest_approval_of_an_escrow_window_uses_the_escrow_site_cd(): void
    {
        Http::fake([self::APPROVE_URL => Http::response(['res_cd' => 'V000', 'tno' => '26603090399845', 'amount' => '1000', 'pay_method' => 'PAVC', 'escw_yn' => 'Y'])]);

        $this->apiService('rest')->approvePayment('ENC', 'INFO', '20261219-1405128367', '203.0.113.1', 1000, '00100000', 'vbank', 'T0007');

        Http::assertSent(fn (Request $request) => $request->url() === self::APPROVE_URL && $request['site_cd'] === 'T0007');
    }

    /**
     * REST 승인: 일반 결제창(site_cd=T0000)이나 site_cd 가 없는 콜백은 지금처럼 일반 site_cd 로 승인한다.
     *
     * @scenario mode=rest, window=regular
     *
     * @effects regular_window_keeps_regular_site_cd
     *
     * @return void 반환값 없음
     */
    public function test_rest_approval_of_a_regular_window_keeps_the_regular_site_cd(): void
    {
        Http::fake([self::APPROVE_URL => Http::response(['res_cd' => '0000', 'tno' => '26603090300001', 'amount' => '1000', 'pay_method' => 'PACA'])]);
        $service = $this->apiService('rest');

        $service->approvePayment('ENC', 'INFO', 'ORD-REG-1', '203.0.113.1', 1000, '00100000', 'card', 'T0000');
        $service->approvePayment('ENC', 'INFO', 'ORD-REG-2', '203.0.113.1', 1000, '00100000', 'card');

        Http::assertSentCount(2);
        Http::assertNotSent(fn (Request $request) => $request['site_cd'] !== 'T0000');
    }

    /**
     * REST 승인: 설정에 없는 site_cd 는 따르지 않는다 — 브라우저가 보낸 값으로 다른 상점 코드를 고를 수 없다.
     *
     * @scenario mode=rest, window=unknown
     *
     * @effects unknown_window_site_cd_is_not_followed
     *
     * @return void 반환값 없음
     */
    public function test_rest_approval_ignores_a_site_cd_that_is_not_configured(): void
    {
        Http::fake([self::APPROVE_URL => Http::response(['res_cd' => '0000', 'tno' => '26603090300002', 'amount' => '1000', 'pay_method' => 'PACA'])]);

        $this->apiService('rest')->approvePayment('ENC', 'INFO', 'ORD-UNK-1', '203.0.113.1', 1000, '00100000', 'card', 'A9999');

        Http::assertSent(fn (Request $request) => $request['site_cd'] === 'T0000');
    }

    /**
     * 에스크로 미입금 가상계좌 닫기는 발급계좌해지(STE5)를 거래의 상점 코드로 보낸다.
     *
     * @scenario mode=rest, window=escrow
     *
     * @effects unpaid_escrow_vbank_is_closed_with_ste5
     *
     * @return void 반환값 없음
     */
    public function test_rest_escrow_account_close_sends_ste5_with_the_stored_escrow_site_cd(): void
    {
        Http::fake(['https://stg-spl.kcp.co.kr/gw/mod/v1/cancel' => Http::response(['res_cd' => '0000', 'res_msg' => '정상처리'])]);
        $service = $this->apiService('rest');
        $service->useStoredCredentials(true, 'T0007');

        $result = $service->closeEscrowAccount('26603090400062', '20261219-1417085275', '입금 전 주문 취소');

        $this->assertSame('0000', $result['res_cd']);
        Http::assertSent(fn (Request $request) => $request['mod_type'] === 'STE5' && $request['site_cd'] === 'T0007' && $request['tno'] === '26603090400062');
    }

    /**
     * 기존 방식(CLI) 승인: 에스크로 결제창으로 인증한 거래는 CLI 인수의 site_cd 도 T0007 이다.
     *
     * @scenario mode=legacy, window=escrow
     *
     * @effects escrow_window_is_approved_with_escrow_site_cd
     *
     * @return void 반환값 없음
     */
    public function test_legacy_cli_approval_of_an_escrow_window_uses_the_escrow_site_cd(): void
    {
        $this->assertStringContainsString('site_cd=T0007,', $this->legacyCliApprovalArgs('T0007'));
    }

    /**
     * 기존 방식(CLI) 승인: 일반 결제창이나 site_cd 가 없는 콜백은 CLI 인수의 site_cd 가 일반 site_cd 다.
     *
     * @scenario mode=legacy, window=regular
     *
     * @effects regular_window_keeps_regular_site_cd
     *
     * @return void 반환값 없음
     */
    public function test_legacy_cli_approval_of_a_regular_window_keeps_the_regular_site_cd(): void
    {
        $this->assertStringContainsString('site_cd=T0000,', $this->legacyCliApprovalArgs('T0000'));
        $this->assertStringContainsString('site_cd=T0000,', $this->legacyCliApprovalArgs(''));
    }

    /**
     * 기존 방식(CLI) 승인: 설정에 없는 site_cd 는 CLI 인수에도 싣지 않는다.
     *
     * @scenario mode=legacy, window=unknown
     *
     * @effects unknown_window_site_cd_is_not_followed
     *
     * @return void 반환값 없음
     */
    public function test_legacy_cli_approval_ignores_a_site_cd_that_is_not_configured(): void
    {
        $args = $this->legacyCliApprovalArgs('A9999');

        $this->assertStringContainsString('site_cd=T0000,', $args);
        $this->assertStringNotContainsString('A9999', $args);
    }

    /**
     * 기존 방식(CLI) 테스트 모드: PAYCO 결제창(전용 site_cd S6729)으로 인증한 거래는 CLI 인수의 site_cd 도 S6729 다.
     *
     * @scenario mode=legacy, window=payco
     *
     * @effects payco_window_is_approved_with_the_payco_site_cd
     *
     * @return void 반환값 없음
     */
    public function test_legacy_cli_approval_of_a_payco_window_uses_the_payco_site_cd(): void
    {
        $this->assertStringContainsString('site_cd=S6729,', $this->legacyCliApprovalArgs('S6729'));
    }

    /**
     * REST 는 S6729 를 받지 않는다 — PAYCO 결제창도 일반 site_cd 로 열리므로 S6729 가 와도 따르지 않는다.
     *
     * @scenario mode=rest, window=payco
     *
     * @effects payco_site_cd_is_not_followed_in_rest
     *
     * @return void 반환값 없음
     */
    public function test_rest_approval_does_not_follow_the_legacy_payco_site_cd(): void
    {
        Http::fake([self::APPROVE_URL => Http::response(['res_cd' => '0000', 'tno' => '26603090300003', 'amount' => '1000', 'pay_method' => 'PACA'])]);

        $this->apiService('rest')->approvePayment('ENC', 'INFO', 'ORD-PAYCO-1', '203.0.113.1', 1000, '00100000', 'nhnkcp_payco', 'S6729');

        Http::assertSent(fn (Request $request) => $request['site_cd'] === 'T0000');
    }

    /**
     * 인수를 기록하는 CLI 스텁으로 기존 방식 승인을 실행하고 CLI 에 넘긴 결제 인수를 돌려준다.
     *
     * @param  string  $windowSiteCd  결제창 콜백의 site_cd
     * @return string CLI 결제 인수 문자열
     */
    private function legacyCliApprovalArgs(string $windowSiteCd): string
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('Linux CLI 스텁 기반 테스트');
        }

        $service = $this->apiService('legacy');
        $dir = sys_get_temp_dir().'/nhnkcp_cli_escrow_'.uniqid('', true);
        $this->assertTrue(mkdir($dir), '임시 CLI 디렉터리 생성 실패');
        $log = $dir.'/argv.log';
        $script = "#!/bin/sh\nprintf '%s\\n' \"\$@\" > ".escapeshellarg($log)."\nprintf 'res_cd=V000'\n";

        foreach (['pp_cli', 'pp_cli_x64'] as $binName) {
            file_put_contents($dir.'/'.$binName, $script);
            chmod($dir.'/'.$binName, 0755);
        }

        $property = (new \ReflectionClass($service))->getProperty('binDir');
        $property->setAccessible(true);
        $property->setValue($service, $dir);

        try {
            $service->approvePayment('ENCDATA', 'ENCINFO', 'ORD-ESC-CLI', '127.0.0.1', 1000, '', '', $windowSiteCd);

            return (string) (file($log, FILE_IGNORE_NEW_LINES)[1] ?? '');
        } finally {
            foreach (glob($dir.'/*') ?: [] as $path) {
                @unlink($path);
            }
            @rmdir($dir);
        }
    }
}
