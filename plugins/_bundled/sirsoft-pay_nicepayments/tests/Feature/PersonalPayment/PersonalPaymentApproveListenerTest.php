<?php

namespace Plugins\Sirsoft\PayNicepayments\Tests\Feature\PersonalPayment;

use App\Services\PluginSettingsService;
use Illuminate\Support\Facades\Http;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\PayNicepayments\Listeners\PersonalPaymentApproveListener;
use Plugins\Sirsoft\PayNicepayments\Tests\PluginTestCase;

/**
 * 개인결제(PP 채번) 나이스 승인 리스너 기능 테스트
 *
 * 승인 전 서명 금액 ↔ 청구액 대조(어긋나면 PG 호출 없음), 승인 응답 금액 대조(어긋나면 망취소), 정상 승인 결과,
 * 모듈이 승인 뒤 거절했을 때의 `void_approval`(취소 API)을 확인한다. 나이스 API 는 Http fake 다.
 */
class PersonalPaymentApproveListenerTest extends PluginTestCase
{
    private const TEST_MID = 'nicepay00m';

    private const TEST_MERCHANT_KEY = 'test-merchant-key-for-signature';

    private const NEXT_APP_URL = 'https://webapi.nicepay.co.kr/webapi/pay_process.jsp';

    private const NET_CANCEL_URL = 'https://webapi.nicepay.co.kr/webapi/cancel_process.jsp';

    /**
     * 테스트 MID·MerchantKey 설정을 주입한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $settings = $this->createMock(PluginSettingsService::class);
        $settings->method('get')->willReturn([
            'is_test_mode' => true,
            'test_mid' => self::TEST_MID,
            'test_merchant_key' => self::TEST_MERCHANT_KEY,
        ]);
        $this->app->instance(PluginSettingsService::class, $settings);
    }

    /**
     * 결제창 진행 중인 나이스 시도가 붙은 개인결제 (청구액 5,000원)
     *
     * @return array{0: PersonalPayment, 1: PersonalPaymentTransaction} [개인결제, 시도]
     */
    private function attempt(): array
    {
        $payment = PersonalPayment::factory()->create(['amount' => 5000]);
        $tx = PersonalPaymentTransaction::factory()->create([
            'personal_payment_id' => $payment->id, 'payment_method' => 'card', 'pg_provider' => 'nicepayments',
            'status' => PersonalPaymentTransactionStatusEnum::IN_PROGRESS, 'amount' => 5000, 'pg_amount' => 5000,
        ]);

        return [$payment, $tx];
    }

    /**
     * 서명한 인증 콜백 값
     *
     * @param  string  $moid  결제번호
     * @param  int  $amt  금액
     * @return array<string, mixed> 콜백 값
     */
    private function signedCallback(string $moid, int $amt): array
    {
        $authToken = 'nice-pp-approve-token';

        return [
            'AuthResultCode' => '0000',
            'NextAppURL' => self::NEXT_APP_URL,
            'TxTid' => 'nicepay00m01012612200000000099',
            'AuthToken' => $authToken,
            'MID' => self::TEST_MID,
            'Moid' => $moid,
            'Amt' => $amt,
            'NetCancelURL' => self::NET_CANCEL_URL,
            'Signature' => bin2hex(hash('sha256', $authToken.self::TEST_MID.(string) $amt.self::TEST_MERCHANT_KEY, true)),
        ];
    }

    /**
     * 승인 응답
     *
     * @param  string  $moid  결제번호
     * @param  string  $amt  승인 금액
     * @return void 반환값 없음
     */
    private function fakeAuthorize(string $moid, string $amt): void
    {
        Http::fake([
            self::NEXT_APP_URL => Http::response(json_encode([
                'ResultCode' => '3001', 'ResultMsg' => 'OK', 'TID' => 'NICE-PP-TID-1', 'Moid' => $moid,
                'Amt' => $amt, 'PayMethod' => 'CARD', 'AuthCode' => '12345678', 'CardName' => '신한',
            ]), 200),
            self::NET_CANCEL_URL => Http::response('OK', 200),
        ]);
    }

    /**
     * 승인 금액이 청구액과 같으면 결제 완료 결과(거래번호·금액·영수증·자격증명)를 돌려준다
     *
     * @scenario case=approve_matched
     *
     * @effects pp_nice_approve_success
     *
     * @return void 반환값 없음
     */
    public function test_matching_approval_succeeds(): void
    {
        [$payment, $tx] = $this->attempt();
        $this->fakeAuthorize($payment->payment_number, '5000');

        $result = app(PersonalPaymentApproveListener::class)->processApprove(['handled' => false], $payment, $tx, $this->signedCallback($payment->payment_number, 5000));

        $this->assertTrue($result['success']);
        $this->assertSame('paid', $result['status']);
        $this->assertSame('NICE-PP-TID-1', $result['transaction_id']);
        $this->assertSame(5000, $result['paid_amount']);
        $this->assertStringContainsString('NICE-PP-TID-1', (string) $result['receipt_url']);
        $this->assertSame(self::TEST_MID, $result['raw_response']['mid']);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'cancel_process'));
    }

    /**
     * 서명 금액이 청구액과 다르면 PG 승인을 부르지 않고 거절한다
     *
     * @scenario case=approve_callback_amount_mismatch
     *
     * @effects pp_nice_approve_rejects_amount_mismatch_before_pg
     *
     * @return void 반환값 없음
     */
    public function test_callback_amount_mismatch_is_rejected_before_authorization(): void
    {
        [$payment, $tx] = $this->attempt();
        Http::fake();

        $result = app(PersonalPaymentApproveListener::class)->processApprove(['handled' => false], $payment, $tx, $this->signedCallback($payment->payment_number, 4000));

        $this->assertFalse($result['success']);
        $this->assertSame('AMOUNT_MISMATCH', $result['error_code']);
        Http::assertNothingSent();
    }

    /**
     * 승인 응답 금액이 서명 금액과 다르면 망취소하고 거절한다
     *
     * @scenario case=approve_response_amount_mismatch
     *
     * @effects pp_nice_approve_net_cancels_response_mismatch
     *
     * @return void 반환값 없음
     */
    public function test_response_amount_mismatch_is_net_cancelled(): void
    {
        [$payment, $tx] = $this->attempt();
        $this->fakeAuthorize($payment->payment_number, '4000');

        $result = app(PersonalPaymentApproveListener::class)->processApprove(['handled' => false], $payment, $tx, $this->signedCallback($payment->payment_number, 5000));

        $this->assertFalse($result['success']);
        $this->assertSame('AMOUNT_MISMATCH', $result['error_code']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'cancel_process') && (int) ($request['NetCancel'] ?? 0) === 1);
    }

    /**
     * 모듈이 승인 뒤 거절하면 void_approval 이 승인 거래를 취소 API 로 되돌린다
     *
     * @scenario case=approve_void
     *
     * @effects pp_nice_void_approval_cancels
     *
     * @return void 반환값 없음
     */
    public function test_void_approval_cancels_the_approved_transaction(): void
    {
        [$payment, $tx] = $this->attempt();
        Http::fake(['pg-api.nicepay.co.kr/webapi/cancel_process.jsp' => Http::response(json_encode(['ResultCode' => '2001', 'TID' => 'NICE-PP-TID-1']), 200)]);

        $result = app(PersonalPaymentApproveListener::class)->voidApproval(
            ['handled' => false], $payment, $tx, $this->signedCallback($payment->payment_number, 5000),
            ['transaction_id' => 'NICE-PP-TID-1', 'paid_amount' => 5000],
        );

        $this->assertTrue($result['success']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'pg-api.nicepay.co.kr/webapi/cancel_process')
            && $request['TID'] === 'NICE-PP-TID-1'
            && (int) $request['CancelAmt'] === 5000
            && $request['Moid'] === $payment->payment_number);
    }
}
