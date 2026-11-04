<?php

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Unit\Services;

use App\Services\PluginSettingsService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Group;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\NhnKcpApiException;
use Plugins\Sirsoft\PayNhnkcp\Services\KcpCredentialService;
use Plugins\Sirsoft\PayNhnkcp\Services\KcpSoapService;
use Plugins\Sirsoft\PayNhnkcp\Services\NhnKcpApiService;
use Plugins\Sirsoft\PayNhnkcp\Services\RestKcpTransport;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;

/**
 * 통신 방식이 REST 일 때 승인·취소·에스크로 배송등록·모바일 승인키가 REST API 로 가고, 기존 방식 코드로 넘어가지 않는지 검증한다.
 *
 * KCP 서버는 Http::fake 로 대신한다. REST 모드에서 CLI 가 돌았다면 HTTP 요청이 0건이고 결과도 Http::fake 의 값이 아니다.
 *
 * 시나리오 매니페스트: `tests/scenarios/kcp-rest-mode-routing.yaml`
 */
#[Group('payment')]
class NhnKcpRestModeServiceTest extends PluginTestCase
{
    private const APPROVE_URL = 'https://stg-spl.kcp.co.kr/gw/enc/v1/payment';

    private const MODIFY_URL = 'https://stg-spl.kcp.co.kr/gw/mod/v1/cancel';

    private const REGISTER_URL = 'https://testsmpay.kcp.co.kr/trade/register.do';

    private const TNO = '26110300000001';

    /**
     * REST 모드 설정(임시 인증 자료 포함)을 돌려주는 설정 서비스 목을 만든다.
     *
     * @param  array<string, mixed>  $overrides  덮어쓸 설정
     * @return PluginSettingsService 설정 서비스 목
     */
    private function settings(array $overrides = []): PluginSettingsService
    {
        $private = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $csr = openssl_csr_new(['commonName' => 'G7TEST'], $private, ['digest_alg' => 'sha256']);
        openssl_x509_export(openssl_csr_sign($csr, null, $private, 30, ['digest_alg' => 'sha256']), $cert);
        openssl_pkey_export($private, $key, 'pw');

        $mock = $this->createMock(PluginSettingsService::class);
        $mock->method('get')->willReturn(array_merge([
            'is_test_mode' => true,
            'api_mode' => 'rest',
            'test_site_cd' => 'T0000',
            'escrow_test_site_cd' => 'T0007',
            'test_cert_pem' => $cert,
            'test_private_key_pem' => $key,
            'test_private_key_password' => 'pw',
        ], $overrides));

        return $mock;
    }

    /**
     * 설정으로 API 서비스를 만든다.
     *
     * @param  PluginSettingsService  $settings  설정 서비스
     * @return NhnKcpApiService API 서비스
     */
    private function apiService(PluginSettingsService $settings): NhnKcpApiService
    {
        return new NhnKcpApiService($settings, new RestKcpTransport(new KcpCredentialService($settings)));
    }

    /**
     * REST 모드 승인은 저장된 결제수단으로 pay_type 을 정하고 결제창 tran_cd 를 실어 승인 API 로 보낸다.
     *
     * @scenario case=approve
     *
     * @effects rest_mode_approval_uses_stored_payment_method_and_tran_cd, rest_mode_never_reaches_legacy_transport
     *
     * @return void 반환값 없음
     */
    public function test_approval_goes_to_rest_with_stored_method_and_tran_cd(): void
    {
        Http::fake([self::APPROVE_URL => Http::response(['res_cd' => '0000', 'tno' => self::TNO, 'amount' => '5000', 'pay_method' => 'PABK'])]);
        $service = $this->apiService($this->settings());

        $result = $service->approvePayment('ENC', 'INFO', 'ORD20261103001', '203.0.113.1', 5000, '00100000', 'bank');

        $this->assertSame('rest', $service->getApiMode());
        $this->assertSame(self::TNO, $result['tno']);
        Http::assertSent(fn (Request $request) => $request->url() === self::APPROVE_URL
            && $request['pay_type'] === 'PABK'
            && $request['tran_cd'] === '00100000'
            && $request['ordr_mony'] === '5000');
        Http::assertSentCount(1);
    }

    /**
     * 저장된 결제수단을 KCP 로 승인할 수 없으면 요청을 보내지 않는다.
     *
     * @scenario case=approve_unsupported_method
     *
     * @effects rest_mode_unsupported_method_is_not_sent
     *
     * @return void 반환값 없음
     */
    public function test_approval_with_unsupported_stored_method_is_not_sent(): void
    {
        Http::fake();

        try {
            $this->apiService($this->settings())->approvePayment('ENC', 'INFO', 'ORD20261103001', '203.0.113.1', 5000, '00100000', 'dbank');
            $this->fail('거절되어야 한다');
        } catch (NhnKcpApiException) {
            Http::assertNothingSent();
        }
    }

    /**
     * 전체취소는 STSC, 부분취소는 RN07 대신 STPC 로 취소 가능액·복합과세 금액과 함께 보낸다.
     *
     * @scenario case=cancel
     *
     * @effects rest_mode_cancel_maps_partial_to_stpc
     *
     * @return void 반환값 없음
     */
    public function test_full_and_partial_cancel_use_rest_mod_types(): void
    {
        // KCP 「거래취소 API 전문」: 부분취소 응답은 취소액과 취소 후 남은 금액을 싣는다
        Http::fake([self::MODIFY_URL => Http::sequence()
            ->push(['res_cd' => '0000', 'tno' => self::TNO])
            ->push(['res_cd' => '0000', 'tno' => self::TNO, 'mod_mny' => '1100', 'rem_mny' => '3900'])]);
        $service = $this->apiService($this->settings());

        $service->cancelPayment(self::TNO, 'ORD20261103001', 5000, '고객 요청');
        $service->cancelPayment(self::TNO, 'ORD20261103001', 1100, '부분 환불', true, 5000, null, [
            'tax_flag' => 'TG03', 'mod_tax_mny' => '900', 'mod_vat_mny' => '90', 'mod_free_mny' => '110',
        ]);

        $sent = Http::recorded()->map(fn (array $pair) => $pair[0]);
        $this->assertSame('STSC', $sent[0]['mod_type']);
        $this->assertArrayNotHasKey('rem_mny', $sent[0]->data());
        $this->assertSame('STPC', $sent[1]['mod_type']);
        $this->assertSame('1100', $sent[1]['mod_mny']);
        $this->assertSame('5000', $sent[1]['rem_mny']);
        $this->assertSame('TG03', $sent[1]['tax_flag']);
    }

    /**
     * 환불계좌가 섞인 취소는 REST 로 보내지 않는다 — 입금된 가상계좌 환불은 계좌 환불로 처리한다.
     *
     * @scenario case=cancel_with_refund_account
     *
     * @effects rest_mode_refund_account_cancel_is_rejected
     *
     * @return void 반환값 없음
     */
    public function test_cancel_with_refund_account_is_rejected(): void
    {
        Http::fake();

        $this->expectException(NhnKcpApiException::class);

        try {
            $this->apiService($this->settings())->cancelPayment(self::TNO, 'ORD20261103001', 5000, '환불', false, 0, [
                'bank_code' => 'BK03', 'account_number' => '01234567890123', 'holder' => '홍길동',
            ]);
        } finally {
            Http::assertNothingSent();
        }
    }

    /**
     * 취소 응답이 실패 코드면 기존 방식과 같이 예외로 알리고, 오류 로그에 통신 방식을 남긴다.
     *
     * 실측(2026-11-03): REST 취소 실패가 「KCP CLI cancel failed」로 남아 기존 방식 장애로 읽혔다.
     *
     * @scenario case=cancel_rejected
     *
     * @effects rest_mode_failed_cancel_throws, rest_mode_failure_log_names_api_mode
     *
     * @return void 반환값 없음
     */
    public function test_failed_cancel_response_throws(): void
    {
        Http::fake([self::MODIFY_URL => Http::response(['res_cd' => '8061', 'res_msg' => '원거래없음'])]);
        Log::spy();

        try {
            $this->apiService($this->settings())->cancelPayment(self::TNO, 'ORD20261103001', 5000, '고객 요청');
            $this->fail('NhnKcpApiException 이 발생해야 합니다.');
        } catch (NhnKcpApiException $e) {
            $this->assertSame('원거래없음', $e->getMessage());
        }

        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context) => $message === 'KCP cancel failed'
            && ($context['api_mode'] ?? null) === 'rest'
            && ($context['res_cd'] ?? null) === '8061');
    }

    /**
     * 에스크로 배송등록 실패도 오류 로그에 통신 방식을 남긴다.
     *
     * @scenario case=escrow_delivery_rejected
     *
     * @effects rest_mode_failure_log_names_api_mode
     *
     * @return void 반환값 없음
     */
    public function test_failed_escrow_delivery_logs_api_mode(): void
    {
        Http::fake([self::MODIFY_URL => Http::response(['res_cd' => '8061', 'res_msg' => '원거래없음'])]);
        Log::spy();

        try {
            $this->apiService($this->settings())->registerEscrowDelivery(self::TNO, 'ORD20261103001', '123456789', 'CJ대한통운');
            $this->fail('NhnKcpApiException 이 발생해야 합니다.');
        } catch (NhnKcpApiException) {
        }

        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context) => $message === 'KCP escrow delivery register failed'
            && ($context['api_mode'] ?? null) === 'rest');
    }

    /**
     * 에스크로 배송 시작은 에스크로 사이트 코드로 서명해 STE1 로 보낸다.
     *
     * @scenario case=escrow_delivery
     *
     * @effects rest_mode_escrow_delivery_uses_escrow_site_cd
     *
     * @return void 반환값 없음
     */
    public function test_escrow_delivery_uses_escrow_site_code(): void
    {
        Http::fake([self::MODIFY_URL => Http::response(['res_cd' => '0000', 'tno' => self::TNO])]);

        $this->apiService($this->settings())->registerEscrowDelivery(self::TNO, 'ORD20261103001', '123456789', 'CJ대한통운');

        Http::assertSent(fn (Request $request) => $request['site_cd'] === 'T0007'
            && $request['mod_type'] === 'STE1'
            && $request['deli_numb'] === '123456789');
    }

    /**
     * 모바일 승인키는 REST 거래등록으로 받고, PAYCO 도 REST 테스트 모드에서는 일반 테스트 사이트 코드를 쓴다.
     *
     * @scenario case=mobile_approval_key
     *
     * @effects rest_mode_mobile_approval_key_uses_trade_registration, rest_mode_payco_test_uses_regular_site_cd
     *
     * @return void 반환값 없음
     */
    public function test_mobile_approval_key_uses_rest_registration_and_regular_site_for_payco(): void
    {
        Http::fake([self::REGISTER_URL => Http::response(['Code' => '0000', 'approvalKey' => 'KEY', 'PayUrl' => 'https://testsmpay.kcp.co.kr/pay/mobileGW.kcp'])]);
        $settings = $this->settings();
        $soap = new KcpSoapService($settings, new RestKcpTransport(new KcpCredentialService($settings)));

        $result = $soap->getApprovalKey('ORD20261103001', '운동화', 1004, 'CARD', 'https://shop.test/return', 'nhnkcp_payco');

        $this->assertSame(['approval_key' => 'KEY', 'pay_url' => 'https://testsmpay.kcp.co.kr/pay/mobileGW.kcp'], $result);
        $this->assertSame('T0000', $soap->getSiteCd('nhnkcp_payco'));
        Http::assertSent(fn (Request $request) => $request['site_cd'] === 'T0000' && $request['pay_method'] === 'CARD');
    }

    /**
     * 거래등록이 거절되면 결과 코드·메시지를 담아 알린다.
     *
     * @scenario case=mobile_approval_key_rejected
     *
     * @effects rest_mode_rejected_trade_registration_throws
     *
     * @return void 반환값 없음
     */
    public function test_rejected_trade_registration_throws(): void
    {
        Http::fake([self::REGISTER_URL => Http::response(['Code' => 'M021', 'Message' => '사용 가능 가맹점이 아닙니다.'])]);
        $settings = $this->settings();

        $this->expectException(NhnKcpApiException::class);

        (new KcpSoapService($settings, new RestKcpTransport(new KcpCredentialService($settings))))
            ->getApprovalKey('ORD20261103001', '운동화', 1004, 'CARD', 'https://shop.test/return');
    }

    /**
     * 통신 방식 값이 없거나 기존 방식이면 PAYCO 테스트는 지금처럼 전용 사이트 코드(S6729)를 쓴다.
     *
     * @scenario case=legacy_mode
     *
     * @effects legacy_mode_keeps_payco_test_site_cd
     *
     * @return void 반환값 없음
     */
    public function test_legacy_mode_keeps_payco_test_site_code(): void
    {
        $soap = new KcpSoapService($this->settings(['api_mode' => null]));
        $api = new NhnKcpApiService($this->settings(['api_mode' => 'legacy']));

        $this->assertSame('S6729', $soap->getSiteCd('nhnkcp_payco'));
        $this->assertSame('legacy', $api->getApiMode());
    }
}
