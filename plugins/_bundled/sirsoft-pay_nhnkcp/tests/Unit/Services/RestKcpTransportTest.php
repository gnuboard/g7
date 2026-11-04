<?php

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Unit\Services;

use App\Services\PluginSettingsService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Group;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\KcpResultUnknownException;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\NhnKcpApiException;
use Plugins\Sirsoft\PayNhnkcp\Services\KcpCredentialService;
use Plugins\Sirsoft\PayNhnkcp\Services\RestKcpTransport;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;

/**
 * KCP REST 통신 — 고정 주소·요청 전문·서명·요청 전 거절·결과 불명 판정을 검증한다.
 *
 * KCP 서버는 Http::fake 로 대신하고, 인증서·개인키는 테스트 안에서 임시로 만든다.
 *
 * 시나리오 매니페스트: `tests/scenarios/kcp-rest-transport.yaml`
 */
#[Group('payment')]
class RestKcpTransportTest extends PluginTestCase
{
    private const APPROVE_URL = 'https://stg-spl.kcp.co.kr/gw/enc/v1/payment';

    private const MODIFY_URL = 'https://stg-spl.kcp.co.kr/gw/mod/v1/cancel';

    private const REGISTER_URL = 'https://testsmpay.kcp.co.kr/trade/register.do';

    private const TNO = '26110300000001';

    /** @var string 임시 인증서 PEM */
    private string $certPem;

    /**
     * 임시 인증 자료가 저장된 설정으로 통신 객체를 만든다.
     *
     * @param  bool  $withCredentials  인증 자료를 저장해 둘지 여부
     * @return RestKcpTransport 통신 객체
     */
    private function makeTransport(bool $withCredentials = true): RestKcpTransport
    {
        $private = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $csr = openssl_csr_new(['commonName' => 'G7TEST'], $private, ['digest_alg' => 'sha256']);
        openssl_x509_export(openssl_csr_sign($csr, null, $private, 30, ['digest_alg' => 'sha256']), $cert);
        openssl_pkey_export($private, $key, 'pw');
        $this->certPem = $cert;

        $settingsMock = $this->createMock(PluginSettingsService::class);
        $settingsMock->method('get')->willReturn($withCredentials ? [
            'test_cert_pem' => $cert,
            'test_private_key_pem' => $key,
            'test_private_key_password' => 'pw',
        ] : []);

        return new RestKcpTransport(new KcpCredentialService($settingsMock));
    }

    /**
     * 승인 요청을 기본값으로 보낸다.
     *
     * @param  RestKcpTransport  $transport  통신 객체
     * @param  string  $tranCd  결제창 요청 코드
     * @param  bool  $isTestMode  테스트 서버 여부 (인증 자료 없음은 라이브로 — 테스트 모드는 KCP 공개 테스트 인증 자료로 메워진다)
     * @return array<string, string> 응답
     */
    private function approve(RestKcpTransport $transport, string $tranCd = '00100000', bool $isTestMode = true): array
    {
        return $transport->approve($isTestMode, 'T0000', 'ORD20261103001', 1004, 'PACA', $tranCd, 'ENC_DATA', 'ENC_INFO');
    }

    /**
     * 승인은 고정 테스트 주소로 인증서·청구액·pay_type·tran_cd 를 싣고 응답을 문자열로 돌려준다.
     *
     * @scenario case=approve_success
     *
     * @effects kcp_rest_approve_posts_fixed_url_with_cert_and_amount, kcp_rest_response_values_are_strings
     *
     * @return void 반환값 없음
     */
    public function test_approve_posts_fixed_url_with_certificate_and_amount(): void
    {
        Http::fake([self::APPROVE_URL => Http::response(['res_cd' => '0000', 'res_msg' => '정상처리', 'tno' => self::TNO, 'amount' => 1004, 'pay_method' => 'PACA'])]);
        $transport = $this->makeTransport();

        $result = $this->approve($transport);

        $this->assertSame('1004', $result['amount']);
        $this->assertSame(self::TNO, $result['tno']);
        Http::assertSent(function (Request $request) {
            return $request->url() === self::APPROVE_URL
                && $request['site_cd'] === 'T0000'
                && $request['ordr_no'] === 'ORD20261103001'
                && $request['ordr_mony'] === '1004'
                && $request['pay_type'] === 'PACA'
                && $request['tran_cd'] === '00100000'
                && $request['enc_data'] === 'ENC_DATA'
                && $request['kcp_cert_info'] === str_replace(["\r", "\n"], '', trim($this->certPem))
                && ! isset($request['kcp_sign_data']);
        });
    }

    /**
     * 가상계좌 발급 승인은 V000 으로 오고, 계좌 키(account·depositor·bankname·va_date)가 문자열로 그대로 돌아온다.
     *
     * 실측(2026-11-03 KCP 테스트 서버): 응답 키 res_cd=V000·tno·amount·bankname·bankcode·va_date·app_time·account·depositor.
     *
     * @scenario case=approve_vbank_issued
     *
     * @effects kcp_rest_vbank_issuance_v000_returns_account_fields
     *
     * @return void 반환값 없음
     */
    public function test_vbank_issuance_v000_returns_account_fields(): void
    {
        Log::spy();
        Http::fake([self::APPROVE_URL => Http::response([
            'res_cd' => 'V000', 'res_msg' => '가상계좌가 발급되었습니다.', 'tno' => self::TNO, 'amount' => 1004, 'pay_method' => 'PAVC',
            'bankname' => '신한은행', 'bankcode' => 'BK26', 'account' => 'T2609260000899', 'depositor' => 'NHN KCP', 'va_date' => '20261107004852',
        ])]);

        $result = $this->makeTransport()->approve(true, 'T0000', 'ORD20261103001', 1004, 'PAVC', '00100000', 'ENC_DATA', 'ENC_INFO');

        $this->assertSame('V000', $result['res_cd']);
        $this->assertSame('T2609260000899', $result['account']);
        $this->assertSame('NHN KCP', $result['depositor']);
        $this->assertSame('20261107004852', $result['va_date']);
        Log::shouldNotHaveReceived('warning');
    }

    /**
     * 결제창 요청 코드가 없거나 인증 자료를 쓸 수 없으면 요청을 보내지 않는다.
     *
     * @scenario case=approve_rejected_before_send
     *
     * @effects kcp_rest_invalid_input_is_rejected_before_send
     *
     * @return void 반환값 없음
     */
    public function test_approve_without_tran_cd_or_credentials_is_not_sent(): void
    {
        Http::fake();

        try {
            $this->approve($this->makeTransport(), '');
            $this->fail('tran_cd 없는 승인은 거절되어야 한다');
        } catch (NhnKcpApiException $e) {
            $this->assertNotInstanceOf(KcpResultUnknownException::class, $e);
        }

        try {
            $this->approve($this->makeTransport(false), '00100000', false);
            $this->fail('인증 자료 없는 승인은 거절되어야 한다');
        } catch (NhnKcpApiException $e) {
            $this->assertNotInstanceOf(KcpResultUnknownException::class, $e);
        }

        Http::assertNothingSent();
    }

    /**
     * 전체취소는 site^tno^STSC 서명을 싣고, 서명은 인증서 공개키로 검증된다.
     *
     * @scenario case=modify_full_cancel
     *
     * @effects kcp_rest_modify_signs_site_tno_mod_type
     *
     * @return void 반환값 없음
     */
    public function test_full_cancel_is_signed_with_site_tno_and_mod_type(): void
    {
        Http::fake([self::MODIFY_URL => Http::response(['res_cd' => '0000', 'tno' => self::TNO])]);
        $transport = $this->makeTransport();

        $transport->modify(true, 'T0000', ['tno' => self::TNO, 'mod_type' => 'STSC', 'mod_desc' => "고객 요청, 취소;\n"]);

        Http::assertSent(function (Request $request) {
            $signature = base64_decode((string) $request['kcp_sign_data'], true);
            $publicKey = openssl_pkey_get_public($this->certPem);

            return $request->url() === self::MODIFY_URL
                && $request['mod_type'] === 'STSC'
                && $request['mod_desc'] === '고객 요청  취소'
                && openssl_verify('T0000^'.self::TNO.'^STSC', $signature, $publicKey, OPENSSL_ALGO_SHA256) === 1;
        });
    }

    /**
     * 부분취소는 취소액·취소 가능액·복합과세 합이 맞을 때만 보낸다.
     *
     * @scenario case=modify_partial_cancel
     *
     * @effects kcp_rest_partial_cancel_amounts_are_checked_before_send
     *
     * @return void 반환값 없음
     */
    public function test_partial_cancel_amounts_are_checked_before_send(): void
    {
        Http::fake([self::MODIFY_URL => Http::response(['res_cd' => '0000', 'tno' => self::TNO, 'mod_mny' => '300', 'rem_mny' => '700'])]);
        $transport = $this->makeTransport();

        $result = $transport->modify(true, 'T0000', [
            'tno' => self::TNO, 'mod_type' => 'STPC', 'mod_mny' => '300', 'rem_mny' => '1000',
            'tax_flag' => 'TG03', 'mod_tax_mny' => '200', 'mod_vat_mny' => '20', 'mod_free_mny' => '80',
        ]);
        $this->assertSame('700', $result['rem_mny']);

        foreach ([
            ['mod_mny' => '1200', 'rem_mny' => '1000'],
            ['mod_mny' => '300', 'rem_mny' => '1000', 'tax_flag' => 'TG03', 'mod_tax_mny' => '200', 'mod_vat_mny' => '20', 'mod_free_mny' => '0'],
            ['mod_mny' => '300'],
        ] as $amounts) {
            try {
                $transport->modify(true, 'T0000', ['tno' => self::TNO, 'mod_type' => 'STPC'] + $amounts);
                $this->fail('금액이 맞지 않는 부분취소는 거절되어야 한다');
            } catch (NhnKcpApiException $e) {
                $this->assertNotInstanceOf(KcpResultUnknownException::class, $e);
            }
        }

        Http::assertSentCount(1);
    }

    /**
     * 취소 성공 응답의 거래번호가 요청과 다르거나 없고, 부분취소 응답의 취소액·남은 금액이 산식(요청 취소 가능액 − 취소액)과 다르면
     * 성공으로 넘기지 않고 결과 불명으로 알린다 — 관리자 화면에 어긋난 취소가 완료로 남지 않게.
     *
     * @scenario case=modify_response_mismatch
     *
     * @effects kcp_rest_cancel_response_must_match_request
     *
     * @return void 반환값 없음
     */
    public function test_cancel_response_that_does_not_match_the_request_is_result_unknown(): void
    {
        Http::fake([self::MODIFY_URL => Http::sequence()
            ->push(['res_cd' => '0000', 'tno' => '26110399999999'])
            ->push(['res_cd' => '0000'])
            ->push(['res_cd' => '0000', 'tno' => self::TNO, 'mod_mny' => '300', 'rem_mny' => '1000'])
            ->push(['res_cd' => '0000', 'tno' => self::TNO, 'mod_mny' => '200', 'rem_mny' => '700'])]);
        $transport = $this->makeTransport();
        $partial = ['tno' => self::TNO, 'mod_type' => 'STPC', 'mod_mny' => '300', 'rem_mny' => '1000'];

        foreach ([
            ['tno' => self::TNO, 'mod_type' => 'STSC'],
            ['tno' => self::TNO, 'mod_type' => 'STSC'],
            $partial,
            $partial,
        ] as $fields) {
            try {
                $transport->modify(true, 'T0000', $fields);
                $this->fail('요청과 맞지 않는 성공 응답은 결과 불명이어야 한다');
            } catch (KcpResultUnknownException) {
                $this->addToAssertionCount(1);
            }
        }

        Http::assertSentCount(4);
    }

    /**
     * 에스크로 상태변경 응답은 거래번호가 올 때만 대조한다 — 와도 다르면 결과 불명, 안 오면 그대로 성공.
     *
     * @scenario case=modify_escrow_response
     *
     * @effects kcp_rest_cancel_response_must_match_request
     *
     * @return void 반환값 없음
     */
    public function test_escrow_status_response_tno_is_checked_only_when_present(): void
    {
        Http::fake([self::MODIFY_URL => Http::sequence()
            ->push(['res_cd' => '0000', 'res_msg' => '정상처리'])
            ->push(['res_cd' => '0000', 'tno' => '26110399999999'])]);
        $transport = $this->makeTransport();
        $fields = ['tno' => self::TNO, 'mod_type' => 'STE1', 'deli_numb' => '123456789', 'deli_corp' => 'CJ대한통운'];

        $this->assertSame('0000', $transport->modify(true, 'T0007', $fields)['res_cd']);

        $this->expectException(KcpResultUnknownException::class);
        $transport->modify(true, 'T0007', $fields);
    }

    /**
     * 상태변경(취소·가상계좌 사용중지·에스크로)은 요청 IP(mod_ip)를 싣는다 — 요청 문맥의 IPv4, 없으면 127.0.0.1.
     *
     * KCP 「가상계좌 사용중지」 요청 예시와 「에스크로 파라미터」(필수)에 있다.
     *
     * @scenario case=modify_full_cancel
     *
     * @effects kcp_rest_modify_sends_request_ip
     *
     * @return void 반환값 없음
     */
    public function test_modify_sends_request_ip(): void
    {
        Http::fake([self::MODIFY_URL => Http::response(['res_cd' => '0000', 'tno' => self::TNO])]);
        $transport = $this->makeTransport();

        $this->app['request']->server->set('REMOTE_ADDR', '203.0.113.7');
        $transport->modify(true, 'T0000', ['tno' => self::TNO, 'mod_type' => 'STSC']);

        $this->app['request']->server->set('REMOTE_ADDR', '2001:db8::1');
        $transport->modify(true, 'T0000', ['tno' => self::TNO, 'mod_type' => 'STSC']);

        $sent = Http::recorded()->map(fn (array $pair) => $pair[0]['mod_ip'] ?? null)->all();
        $this->assertSame(['203.0.113.7', '127.0.0.1'], $sent);
    }

    /**
     * 관리자 환불·배송등록 실패 안내에 그대로 보이는 예외 메시지는 번역 문구다 — 보내기 전 거절, 결과 불명, 인증 자료 오류 모두.
     *
     * @scenario case=messages_are_translated
     *
     * @effects kcp_rest_exception_messages_are_translated
     *
     * @return void 반환값 없음
     */
    public function test_exception_messages_shown_to_operators_are_translated(): void
    {
        Http::fake([self::MODIFY_URL => Http::response('', 500)]);
        app()->setLocale('ko');
        $transport = $this->makeTransport();

        try {
            $transport->modify(true, 'T0000', ['tno' => '123', 'mod_type' => 'STSC']);
            $this->fail('거절되어야 한다');
        } catch (NhnKcpApiException $e) {
            $this->assertSame(__('sirsoft-pay_nhnkcp::messages.errors.rest.request_invalid'), $e->getMessage());
        }

        try {
            $transport->modify(true, 'T0000', ['tno' => self::TNO, 'mod_type' => 'STSC']);
            $this->fail('결과 불명이어야 한다');
        } catch (KcpResultUnknownException $e) {
            $this->assertSame(__('sirsoft-pay_nhnkcp::messages.errors.rest.result_unknown'), $e->getMessage());
        }

        try {
            $this->approve($this->makeTransport(false), '00100000', false);
            $this->fail('인증 자료 없는 승인은 거절되어야 한다');
        } catch (NhnKcpApiException $e) {
            $this->assertStringContainsString(__('sirsoft-pay_nhnkcp::messages.settings.credential_errors.cert_missing'), $e->getMessage());
            $this->assertStringNotContainsString('KCP REST', $e->getMessage());
        }
    }

    /**
     * 허용하지 않는 변경 유형과 형식이 다른 거래번호는 보내지 않는다.
     *
     * @scenario case=modify_unsupported_type
     *
     * @effects kcp_rest_invalid_input_is_rejected_before_send
     *
     * @return void 반환값 없음
     */
    public function test_unsupported_mod_type_and_bad_tno_are_not_sent(): void
    {
        Http::fake();
        $transport = $this->makeTransport();

        foreach ([['tno' => self::TNO, 'mod_type' => 'STHD'], ['tno' => '123', 'mod_type' => 'STSC']] as $fields) {
            try {
                $transport->modify(true, 'T0000', $fields);
                $this->fail('거절되어야 한다');
            } catch (NhnKcpApiException $e) {
                $this->assertNotInstanceOf(KcpResultUnknownException::class, $e);
            }
        }

        Http::assertNothingSent();
    }

    /**
     * 거래등록은 승인키와 KCP 결제창 주소를 돌려주고, 에스크로면 escw_used 를 싣는다.
     *
     * @scenario case=register_success
     *
     * @effects kcp_rest_register_returns_approval_key_and_pay_url
     *
     * @return void 반환값 없음
     */
    public function test_register_returns_approval_key_and_pay_url(): void
    {
        Http::fake([self::REGISTER_URL => Http::response(['Code' => '0000', 'Message' => 'Success', 'approvalKey' => 'KEY+/=', 'PayUrl' => 'https://testsmpay.kcp.co.kr/pay/mobileGW.kcp'])]);

        $result = $this->makeTransport()->registerMobileTrade(true, 'T0007', 'ORD20261103001', '운동화', 1004, 'VCNT', 'https://shop.test/return', 'Mozilla', true);

        $this->assertSame('KEY+/=', $result['approvalKey']);
        Http::assertSent(fn (Request $request) => $request->url() === self::REGISTER_URL
            && $request['pay_method'] === 'VCNT'
            && $request['escw_used'] === 'Y'
            && $request['good_mny'] === '1004');
    }

    /**
     * 거래등록 성공 응답의 결제창 주소가 KCP 호스트가 아니면 쓰지 않는다.
     *
     * @scenario case=register_unexpected_pay_url
     *
     * @effects kcp_rest_register_rejects_foreign_pay_url
     *
     * @return void 반환값 없음
     */
    public function test_register_rejects_pay_url_outside_kcp(): void
    {
        Http::fake([self::REGISTER_URL => Http::response(['Code' => '0000', 'approvalKey' => 'KEY', 'PayUrl' => 'https://testsmpay.kcp.co.kr.evil.invalid/pay'])]);

        $this->expectException(NhnKcpApiException::class);

        $this->makeTransport()->registerMobileTrade(true, 'T0000', 'ORD20261103001', '운동화', 1004, 'CARD', 'https://shop.test/return', 'Mozilla', false);
    }

    /**
     * HTTP 200 이 아니거나(리다이렉트 포함) 본문이 JSON·결과 코드 형식이 아니면 결과 불명이다.
     *
     * @scenario case=result_unknown_response
     *
     * @effects kcp_rest_unexpected_response_is_result_unknown
     *
     * @return void 반환값 없음
     */
    public function test_non_200_redirect_or_invalid_body_is_result_unknown(): void
    {
        Http::fake([self::APPROVE_URL => Http::sequence()
            ->push('', 500)
            ->push('', 302, ['Location' => 'https://elsewhere.invalid/'])
            ->push('<html>not json</html>', 200)
            ->push(['res_cd' => 'ok!'], 200)]);
        $transport = $this->makeTransport();

        for ($i = 0; $i < 4; $i++) {
            try {
                $this->approve($transport);
                $this->fail('결과 불명이어야 한다');
            } catch (KcpResultUnknownException) {
                $this->addToAssertionCount(1);
            }
        }

        Http::assertSentCount(4);
    }

    /**
     * 연결 실패·타임아웃은 결과 불명이고 메시지에 인증 자료가 없다.
     *
     * @scenario case=result_unknown_connection
     *
     * @effects kcp_rest_connection_failure_is_result_unknown
     *
     * @return void 반환값 없음
     */
    public function test_connection_failure_is_result_unknown_without_secrets(): void
    {
        Http::fake([self::APPROVE_URL => Http::failedConnection()]);

        try {
            $this->approve($this->makeTransport());
            $this->fail('결과 불명이어야 한다');
        } catch (KcpResultUnknownException $e) {
            $this->assertStringNotContainsString('BEGIN', $e->getMessage());
            $this->assertStringNotContainsString('ENC_DATA', $e->getMessage());
        }
    }
}
