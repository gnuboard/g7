<?php

namespace Plugins\Sirsoft\PayNicepayments\Tests\Feature\PersonalPayment;

use App\Services\PluginSettingsService;
use Illuminate\Support\Facades\Http;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\PayNicepayments\Listeners\PersonalPaymentListener;
use Plugins\Sirsoft\PayNicepayments\Tests\PluginTestCase;

/**
 * 개인결제(PP 채번) 나이스 환불 리스너 기능 테스트
 *
 * `personal_payment.refund` 가 결제 시도의 PG 몫 기준으로 전액(PartialCancelCode 0)·부분(1)을 가르고, 거래번호·결제번호·금액을
 * 나이스 취소 API 에 싣는지, PG 거절은 실패 결과(문구 포함)로 돌려주는지 확인한다. 나이스 API 는 Http fake 다.
 */
class PersonalPaymentRefundListenerTest extends PluginTestCase
{
    private const CANCEL_URL = 'pg-api.nicepay.co.kr/webapi/cancel_process.jsp';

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
            'test_mid' => 'nicepay00m',
            'test_merchant_key' => 'test-merchant-key-for-signature',
        ]);
        $this->app->instance(PluginSettingsService::class, $settings);
    }

    /**
     * 나이스로 결제 완료된 개인결제와 그 거래
     *
     * @return array{0: PersonalPayment, 1: PersonalPaymentTransaction} [개인결제, 거래]
     */
    private function paidPayment(): array
    {
        $payment = PersonalPayment::factory()->create([
            'amount' => 5000, 'status' => PersonalPaymentStatusEnum::PAID, 'paid_amount' => 5000, 'paid_at' => now(),
        ]);
        $tx = PersonalPaymentTransaction::factory()->create([
            'personal_payment_id' => $payment->id, 'payment_method' => 'card', 'pg_provider' => 'nicepayments',
            'status' => PersonalPaymentTransactionStatusEnum::PAID, 'amount' => 5000, 'pg_amount' => 5000,
            'transaction_id' => 'nicepay00m01012612200000000088', 'paid_at' => now(),
            'raw_response' => ['mid' => 'nicepay00m', 'is_test_mode' => true],
        ]);

        return [$payment, $tx];
    }

    /**
     * 나이스 취소 API 응답을 세운다.
     *
     * @param  string  $resultCode  결과 코드
     * @return void 반환값 없음
     */
    private function fakeCancel(string $resultCode = '2001'): void
    {
        Http::fake([self::CANCEL_URL => Http::response(json_encode([
            'ResultCode' => $resultCode,
            'ResultMsg' => $resultCode === '2001' ? 'OK' : 'REJECTED',
            'TID' => 'nicepay00m01012612200000000088',
            'CancelAmt' => '5000',
        ]), 200)]);
    }

    /**
     * PG 몫 전액 환불은 전체 취소(PartialCancelCode 0)로 나간다
     *
     * @scenario case=refund_full
     *
     * @effects pp_nice_refund_full_cancel
     *
     * @return void 반환값 없음
     */
    public function test_full_refund_sends_a_full_cancel(): void
    {
        [$payment, $tx] = $this->paidPayment();
        $this->fakeCancel();

        $result = app(PersonalPaymentListener::class)->processRefund(['handled' => false], $payment, $tx, 5000.0, '고객 요청', 'PPR-1');

        $this->assertTrue($result['handled']);
        $this->assertTrue($result['success']);
        $this->assertSame('nicepay00m01012612200000000088', $result['transaction_id']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'cancel_process')
            && $request['TID'] === 'nicepay00m01012612200000000088'
            && $request['Moid'] === $payment->payment_number
            && (int) $request['CancelAmt'] === 5000
            && (int) $request['PartialCancelCode'] === 0);
    }

    /**
     * PG 몫보다 적은 환불은 부분 취소(PartialCancelCode 1)로 나간다
     *
     * @scenario case=refund_partial
     *
     * @effects pp_nice_refund_partial_cancel
     *
     * @return void 반환값 없음
     */
    public function test_partial_refund_sends_a_partial_cancel(): void
    {
        [$payment, $tx] = $this->paidPayment();
        $this->fakeCancel();

        $result = app(PersonalPaymentListener::class)->processRefund(['handled' => false], $payment, $tx, 2000.0, null, 'PPR-2');

        $this->assertTrue($result['success']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'cancel_process')
            && (int) $request['CancelAmt'] === 2000
            && (int) $request['PartialCancelCode'] === 1);
    }

    /**
     * PG 거절은 실패 결과(오류 코드·문구)로 돌려주고, 다른 PG 거래는 손대지 않는다
     *
     * @scenario case=refund_rejected
     *
     * @effects pp_nice_refund_rejection_is_reported
     *
     * @return void 반환값 없음
     */
    public function test_rejection_is_reported_and_foreign_transactions_pass_through(): void
    {
        [$payment, $tx] = $this->paidPayment();
        $this->fakeCancel('2013');

        $result = app(PersonalPaymentListener::class)->processRefund(['handled' => false], $payment, $tx, 5000.0, null, 'PPR-3');

        $this->assertTrue($result['handled']);
        $this->assertFalse($result['success']);
        $this->assertSame('PG_API_ERROR', $result['error_code']);
        $this->assertNotEmpty($result['error_message']);

        $tx->pg_provider = 'tosspayments';
        $this->assertSame(['handled' => false], app(PersonalPaymentListener::class)->processRefund(['handled' => false], $payment, $tx, 5000.0, null, 'PPR-4'));
    }
}
