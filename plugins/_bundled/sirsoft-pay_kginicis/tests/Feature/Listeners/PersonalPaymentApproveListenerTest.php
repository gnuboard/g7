<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Tests\Feature\Listeners;

use App\Services\PluginSettingsService;
use Illuminate\Support\Facades\Http;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\PayKginicis\Listeners\PersonalPaymentApproveListener;
use Plugins\Sirsoft\PayKginicis\Services\KgInicisApiService;
use Plugins\Sirsoft\PayKginicis\Tests\PluginTestCase;

/**
 * 개인결제(PP) 승인 리스너 테스트 (`personal_payment.approve`·`void_approval`)
 *
 * PG 승인 응답의 금액·주문번호를 시도의 청구액과 대조해 어긋나면 되돌리고(PC 망취소 / 모바일 취소 API) 거절하는지,
 * 맞으면 승인 금액·거래번호를 돌려주는지, 결제창이 스스로 발급한 현금영수증 정보를 기록용으로 싣는지, 이중 승인 보상이
 * 취소 API 를 부르는지 검증한다.
 */
class PersonalPaymentApproveListenerTest extends PluginTestCase
{
    private const PC_AUTH_URL = 'https://fcstdpay.inicis.com/api/payAuth';

    private const PC_NET_CANCEL_URL = 'https://fcstdpay.inicis.com/api/netCancel';

    /**
     * KG 테스트 자격증명을 주입합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $settings = $this->createMock(PluginSettingsService::class);
        $settings->method('get')->willReturn([
            'is_test_mode' => true,
            'test_mid' => 'INIpayTest',
            'test_sign_key' => 'SU5JTElURV9UUklQTEVERVNfS0VZU1RS',
            'test_iniapi_key' => 'ItEQKi3rY7uvDS8l',
            'test_iniapi_iv' => 'HYb3yQ4f65QL89==',
        ]);

        $this->app->instance(PluginSettingsService::class, $settings);
        $this->app->forgetInstance(KgInicisApiService::class);
    }

    /**
     * 승인 대기(결제 진행 중) 개인결제와 시도를 만듭니다.
     *
     * @param  string  $method  결제수단
     * @return array{0: PersonalPayment, 1: PersonalPaymentTransaction} [개인결제, 시도]
     */
    private function pending(string $method = 'card'): array
    {
        $payment = PersonalPayment::factory()->create(['amount' => 5000]);
        $tx = PersonalPaymentTransaction::factory()->create([
            'personal_payment_id' => $payment->id,
            'payment_method' => $method,
            'pg_provider' => 'kginicis',
            'status' => 'in_progress',
            'amount' => 5000,
            'pg_amount' => 5000,
        ]);

        return [$payment, $tx];
    }

    /**
     * PC 결제창 인증 콜백
     *
     * @return array<string, string> 콜백 값
     */
    private function pcCallback(): array
    {
        return ['resultCode' => '0000', 'authToken' => 'auth-token-pp', 'authUrl' => self::PC_AUTH_URL, 'idc_name' => 'fc'];
    }

    /**
     * 모바일 화이트리스트 승인 URL
     *
     * @return string 승인 URL
     */
    private function mobileAuthUrl(): string
    {
        return (new \ReflectionClass(KgInicisApiService::class))->getConstant('IDC_MOBILE_AUTH_URLS')['fc'];
    }

    /**
     * PC 승인 응답 금액이 청구액과 같으면 승인 금액·거래번호·매출전표 주소를 돌려준다
     *
     * @scenario approve=pc_match
     *
     * @effects pp_approve_pc_amount_match_returns_paid
     *
     * @return void 반환값 없음
     */
    public function test_pc_approval_with_matching_amount_is_paid(): void
    {
        [$payment, $tx] = $this->pending();
        Http::fake([self::PC_AUTH_URL => Http::response([
            'resultCode' => '0000', 'tid' => 'PP-INI-TID-1', 'payMethod' => 'Card', 'TotPrice' => '5000',
            'MOID' => $payment->payment_number, 'mid' => 'INIpayTest', 'applNum' => '12345678',
        ], 200)]);

        $result = app(PersonalPaymentApproveListener::class)->processApprove([], $payment, $tx, $this->pcCallback());

        $this->assertTrue($result['success']);
        $this->assertSame('paid', $result['status']);
        $this->assertSame(5000, $result['paid_amount']);
        $this->assertSame('PP-INI-TID-1', $result['transaction_id']);
        $this->assertStringContainsString('noTid=PP-INI-TID-1', (string) $result['receipt_url']);
        $this->assertNull($result['cash_receipt'], '결제창이 발급하지 않았으면 현금영수증 기록이 없다');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/netCancel'));
    }

    /**
     * PC 결제창이 스스로 발급한 현금영수증(실시간 계좌이체)은 승인 결과에 기록용으로 싣는다 (4-F)
     *
     * @scenario approve=pc_window_cash_receipt
     *
     * @effects pp_approve_carries_window_issued_cash_receipt
     *
     * @return void 반환값 없음
     */
    public function test_pc_approval_carries_window_issued_cash_receipt(): void
    {
        [$payment, $tx] = $this->pending('bank');
        Http::fake([self::PC_AUTH_URL => Http::response([
            'resultCode' => '0000', 'tid' => 'PP-INI-TID-BANK', 'payMethod' => 'DirectBank', 'TotPrice' => '5000',
            'MOID' => $payment->payment_number, 'CSHR_ResultCode' => '0000', 'CSHR_Type' => '1',
        ], 200)]);

        $result = app(PersonalPaymentApproveListener::class)->processApprove([], $payment, $tx, $this->pcCallback());

        $this->assertTrue($result['success']);
        $this->assertSame(['issued_by_pg' => true, 'provider' => 'kginicis', 'result_code' => '0000', 'type' => 'expense'], $result['cash_receipt']);
        $this->assertSame('0000', $result['raw_response']['CSHR_ResultCode'] ?? null);
    }

    /**
     * PC 승인 응답 금액이 청구액과 다르면 망취소하고 AMOUNT_MISMATCH 로 거절한다
     *
     * @scenario approve=pc_amount_mismatch
     *
     * @effects pp_approve_pc_amount_mismatch_net_cancels
     *
     * @return void 반환값 없음
     */
    public function test_pc_amount_mismatch_is_net_cancelled(): void
    {
        [$payment, $tx] = $this->pending();
        Http::fake([
            self::PC_AUTH_URL => Http::response([
                'resultCode' => '0000', 'tid' => 'PP-INI-TID-2', 'payMethod' => 'Card', 'TotPrice' => '1000', 'MOID' => $payment->payment_number,
            ], 200),
            self::PC_NET_CANCEL_URL => Http::response('OK', 200),
        ]);

        $result = app(PersonalPaymentApproveListener::class)->processApprove([], $payment, $tx, $this->pcCallback());

        $this->assertFalse($result['success']);
        $this->assertSame('AMOUNT_MISMATCH', $result['error_code']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/netCancel'));
    }

    /**
     * 모바일 승인 응답 금액이 청구액과 다르면 취소 API 로 되돌리고 거절한다
     *
     * @scenario approve=mobile_amount_mismatch
     *
     * @effects pp_approve_mobile_amount_mismatch_cancels
     *
     * @return void 반환값 없음
     */
    public function test_mobile_amount_mismatch_is_cancelled(): void
    {
        [$payment, $tx] = $this->pending();
        $reqUrl = $this->mobileAuthUrl();
        Http::fake([
            $reqUrl => Http::response(http_build_query([
                'P_STATUS' => '00', 'P_TID' => 'PP-INIMX-TID', 'P_AMT' => '4000', 'P_TYPE' => 'CARD', 'P_OID' => $payment->payment_number,
            ]), 200),
            '*/v2/pg/refund' => Http::response(['resultCode' => '00', 'resultMsg' => '정상'], 200),
        ]);

        $result = app(PersonalPaymentApproveListener::class)->processApprove([], $payment, $tx, [
            'P_STATUS' => '00', 'P_TID' => 'PP-INIMX-TID', 'P_REQ_URL' => $reqUrl, 'idc_name' => 'fc',
        ]);

        $this->assertFalse($result['success']);
        $this->assertSame('AMOUNT_MISMATCH', $result['error_code']);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v2/pg/refund')
            && ($request->data()['data']['tid'] ?? null) === 'PP-INIMX-TID');
    }

    /**
     * 이중 승인 보상(`void_approval`)은 승인 거래를 취소 API 로 되돌리고, 다른 PG 시도는 넘긴다
     *
     * @scenario approve=void
     *
     * @effects pp_void_approval_cancels_the_approved_tid
     *
     * @return void 반환값 없음
     */
    public function test_void_approval_cancels_the_approved_transaction(): void
    {
        [$payment, $tx] = $this->pending();
        Http::fake(['*/v2/pg/refund' => Http::response(['resultCode' => '00', 'resultMsg' => '정상'], 200)]);
        $listener = app(PersonalPaymentApproveListener::class);

        $void = $listener->voidApproval(['handled' => false], $payment, $tx, [], ['transaction_id' => 'PP-INI-TID-DUP']);

        $this->assertTrue($void['handled']);
        $this->assertTrue($void['success']);
        Http::assertSent(fn ($request) => ($request->data()['data']['tid'] ?? null) === 'PP-INI-TID-DUP');

        $foreign = PersonalPaymentTransaction::factory()->create(['personal_payment_id' => $payment->id, 'pg_provider' => 'tosspayments']);
        $this->assertSame(['handled' => false], $listener->voidApproval(['handled' => false], $payment, $foreign, [], ['transaction_id' => 'X']));
    }
}
