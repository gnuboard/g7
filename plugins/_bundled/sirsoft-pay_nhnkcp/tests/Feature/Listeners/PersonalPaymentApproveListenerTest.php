<?php

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Feature\Listeners;

use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\PayNhnkcp\Listeners\PersonalPaymentApproveListener;
use Plugins\Sirsoft\PayNhnkcp\Services\NhnKcpApiService;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;

/**
 * 개인결제(PP) KCP 승인 리스너 기능 테스트
 *
 * `personal_payment.approve` 가 시도 청구액(마일리지를 뺀 PG 몫)과 결제창 금액·KCP 응답 금액을 대조하는지 — 맞으면
 * 결제 완료(가상계좌면 입금 대기) 결과, 결제창 금액이 다르면 KCP 를 부르지 않고 거절, 응답 금액이 다르면 승인분을
 * 그 자리에서 취소하고 거절 — 와 `personal_payment.void_approval` 이 승인 거래를 취소하는지 확인한다.
 * KCP 전송은 `NhnKcpApiService` 대역으로 받는다.
 */
class PersonalPaymentApproveListenerTest extends PluginTestCase
{
    /**
     * 이 PG 의 진행 중 시도가 붙은 개인결제를 만듭니다.
     *
     * @param  string  $method  결제수단
     * @return array{0: PersonalPayment, 1: PersonalPaymentTransaction} [개인결제, 시도]
     */
    private function attempt(string $method = 'card'): array
    {
        $payment = PersonalPayment::factory()->create(['amount' => 5000]);
        $tx = PersonalPaymentTransaction::factory()->create([
            'personal_payment_id' => $payment->id, 'payment_method' => $method, 'pg_provider' => 'nhnkcp',
            'status' => 'in_progress', 'amount' => 5000, 'pg_amount' => 5000,
        ]);

        return [$payment, $tx];
    }

    /**
     * 승인 콜백 파라미터
     *
     * @param  int  $goodMny  결제창 금액
     * @return array<string, mixed> 콜백
     */
    private function approvalCallback(int $goodMny = 5000): array
    {
        return ['res_cd' => '0000', 'enc_data' => 'enc-data', 'enc_info' => 'enc-info', 'good_mny' => $goodMny, 'cust_ip' => '127.0.0.1'];
    }

    /**
     * 청구액과 같은 금액으로 승인되면 결제 완료 결과(거래번호·승인 금액·영수증)를 돌려주고 취소하지 않는다.
     *
     * @scenario case=approve_matched
     *
     * @effects kcp_pp_approve_verifies_amount_and_voids_on_mismatch
     *
     * @return void 반환값 없음
     */
    public function test_matching_approval_returns_paid(): void
    {
        [$payment, $tx] = $this->attempt();

        $api = $this->createMock(NhnKcpApiService::class);
        $api->method('isTestMode')->willReturn(true);
        $api->expects($this->once())->method('approvePayment')
            ->with('enc-data', 'enc-info', $payment->payment_number, '127.0.0.1', 5000)
            ->willReturn(['res_cd' => '0000', 'tno' => 'KCP-PP-OK', 'amount' => '5000', 'use_pay_method' => '100000000000', 'app_no' => 'A1', 'card_name' => '테스트카드']);
        $api->expects($this->never())->method('cancelPayment');
        $this->app->instance(NhnKcpApiService::class, $api);

        $result = app(PersonalPaymentApproveListener::class)->processApprove([], $payment, $tx, $this->approvalCallback());

        $this->assertTrue($result['success']);
        $this->assertSame('paid', $result['status']);
        $this->assertSame('KCP-PP-OK', $result['transaction_id']);
        $this->assertSame(5000, $result['paid_amount']);
        $this->assertStringContainsString('tno=KCP-PP-OK', (string) $result['receipt_url']);
    }

    /**
     * 가상계좌 발급 응답은 입금 대기 결과와 계좌 정보를 돌려준다.
     *
     * @scenario case=approve_vbank_issued
     *
     * @effects kcp_pp_approve_verifies_amount_and_voids_on_mismatch
     *
     * @return void 반환값 없음
     */
    public function test_virtual_account_issue_returns_waiting_deposit(): void
    {
        [$payment, $tx] = $this->attempt('vbank');

        $api = $this->createMock(NhnKcpApiService::class);
        $api->method('approvePayment')->willReturn([
            // 실제 KCP 테스트 서버의 가상계좌 발급 응답 코드는 V000 이다(검증 3회차 실측).
            'res_cd' => 'V000', 'tno' => 'KCP-PP-VBANK', 'amount' => '5000', 'use_pay_method' => '001000000000',
            'bankname' => '국민은행', 'account' => 'T0001234', 'depositor' => '주식회사', 'va_date' => '20261231235959',
        ]);
        $api->expects($this->never())->method('cancelPayment');
        $this->app->instance(NhnKcpApiService::class, $api);

        $result = app(PersonalPaymentApproveListener::class)->processApprove([], $payment, $tx, $this->approvalCallback());

        $this->assertTrue($result['success']);
        $this->assertSame('waiting_deposit', $result['status']);
        $this->assertSame('T0001234', $result['vbank']['account_number']);
        $this->assertNull($result['receipt_url']);
    }

    /**
     * V000 이어도 계좌번호가 없으면 발급 성공으로 보지 않는다(주문 발급 경로와 같은 판정).
     *
     * @scenario case=approve_vbank_issued
     *
     * @effects kcp_pp_approve_verifies_amount_and_voids_on_mismatch
     *
     * @return void 반환값 없음
     */
    public function test_virtual_account_code_without_account_is_rejected(): void
    {
        [$payment, $tx] = $this->attempt('vbank');

        $api = $this->createMock(NhnKcpApiService::class);
        $api->method('approvePayment')->willReturn([
            'res_cd' => 'V000', 'tno' => 'KCP-PP-VBANK', 'amount' => '5000', 'use_pay_method' => '001000000000',
            'bankname' => '국민은행', 'account' => '',
        ]);
        $this->app->instance(NhnKcpApiService::class, $api);

        $result = app(PersonalPaymentApproveListener::class)->processApprove([], $payment, $tx, $this->approvalCallback());

        $this->assertFalse($result['success']);
        $this->assertSame('V000', $result['error_code']);
    }

    /**
     * 결제창 금액이 청구액과 다르면 KCP 승인을 부르지 않고 AMOUNT_MISMATCH 로 거절한다.
     *
     * @scenario case=approve_window_mismatch
     *
     * @effects kcp_pp_approve_verifies_amount_and_voids_on_mismatch
     *
     * @return void 반환값 없음
     */
    public function test_window_amount_mismatch_is_rejected_before_approval(): void
    {
        [$payment, $tx] = $this->attempt();

        $api = $this->createMock(NhnKcpApiService::class);
        $api->expects($this->never())->method('approvePayment');
        $api->expects($this->never())->method('cancelPayment');
        $this->app->instance(NhnKcpApiService::class, $api);

        $result = app(PersonalPaymentApproveListener::class)->processApprove([], $payment, $tx, $this->approvalCallback(4000));

        $this->assertFalse($result['success']);
        $this->assertSame('AMOUNT_MISMATCH', $result['error_code']);
    }

    /**
     * KCP 응답 금액이 청구액과 다르면 그 승인분(응답 금액)을 바로 취소하고 AMOUNT_MISMATCH 로 거절한다.
     *
     * @scenario case=approve_response_mismatch
     *
     * @effects kcp_pp_approve_verifies_amount_and_voids_on_mismatch
     *
     * @return void 반환값 없음
     */
    public function test_response_amount_mismatch_cancels_the_approval(): void
    {
        [$payment, $tx] = $this->attempt();

        $api = $this->createMock(NhnKcpApiService::class);
        $api->method('approvePayment')->willReturn(['res_cd' => '0000', 'tno' => 'KCP-PP-BAD', 'amount' => '4000', 'use_pay_method' => '100000000000']);
        $api->expects($this->once())->method('cancelPayment')
            ->with('KCP-PP-BAD', $payment->payment_number, 4000, $this->isType('string'))
            ->willReturn(['res_cd' => '0000']);
        $this->app->instance(NhnKcpApiService::class, $api);

        $result = app(PersonalPaymentApproveListener::class)->processApprove([], $payment, $tx, $this->approvalCallback());

        $this->assertFalse($result['success']);
        $this->assertSame('AMOUNT_MISMATCH', $result['error_code']);
        $this->assertNull($result['transaction_id']);
    }

    /**
     * 모듈이 승인 뒤 거절한 건은 void_approval 이 승인 거래·승인액으로 취소하고, KCP 가 거절하면 실패로 돌려준다.
     *
     * @scenario case=approve_void
     *
     * @effects kcp_pp_approve_verifies_amount_and_voids_on_mismatch
     *
     * @return void 반환값 없음
     */
    public function test_void_approval_cancels_the_approved_transaction(): void
    {
        [$payment, $tx] = $this->attempt();

        $api = $this->createMock(NhnKcpApiService::class);
        $api->expects($this->exactly(2))->method('cancelPayment')
            ->with('KCP-PP-VOID', $payment->payment_number, 5000, $this->isType('string'))
            ->willReturnOnConsecutiveCalls(['res_cd' => '0000'], ['res_cd' => '8133']);
        $this->app->instance(NhnKcpApiService::class, $api);

        $listener = app(PersonalPaymentApproveListener::class);
        $approve = ['transaction_id' => 'KCP-PP-VOID', 'paid_amount' => 5000];

        $ok = $listener->voidApproval([], $payment, $tx, [], $approve);
        $this->assertTrue($ok['handled']);
        $this->assertTrue($ok['success']);

        $refused = $listener->voidApproval([], $payment, $tx, [], $approve);
        $this->assertFalse($refused['success']);
        $this->assertSame('PG_API_ERROR', $refused['error_code']);

        $tx->pg_provider = 'tosspayments';
        $this->assertSame(['handled' => false], $listener->voidApproval(['handled' => false], $payment, $tx, [], $approve));
    }
}
