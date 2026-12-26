<?php

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Feature\Controllers;

use App\Extension\HookListenerRegistrar;
use Mockery;
use Mockery\MockInterface;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentGatewayBridge;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\PayNhnkcp\Listeners\PersonalPaymentApproveListener;
use Plugins\Sirsoft\PayNhnkcp\Services\KcpSoapService;
use Plugins\Sirsoft\PayNhnkcp\Services\NhnKcpApiService;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;

/**
 * 개인결제(PP 채번) 콜백 분기 기능 테스트
 *
 * PG 콜백의 주문번호 자리에 PP 번호가 실려 오면 주문 분기를 타지 않고 개인결제 쪽으로 보내는지 확인한다 —
 * 승인 성공은 모듈 공용 흐름(`PersonalPaymentCallback`)과 이 플러그인의 승인 리스너로, 결제창 실패·사용자 취소·
 * 닫힘 보고는 브리지 기록 메서드(`markPersonalPaymentWindowClosed`)로, 모바일 승인키는 PP 청구액 대조로 간다.
 * 브리지 경로는 `PaymentGatewayBridge` 를 mock 해 호출과 인자를 단언하고(주문 조회가 없어야 한다), 승인 성공·
 * 모바일 승인키는 실제 개인결제 행과 KCP 서비스 대역으로 끝까지 돌린다.
 */
class PersonalPaymentCallbackTest extends PluginTestCase
{
    /**
     * 테스트마다 이 플러그인의 개인결제 승인 리스너를 훅에 다시 겁니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        // PluginTestCase 는 플러그인 훅 리스너를 자동 등록하지 않는다(ClaimPaymentCallbackTest 와 같은 준비).
        HookListenerRegistrar::clear();
        HookListenerRegistrar::register(PersonalPaymentApproveListener::class, 'sirsoft-pay_nhnkcp');
    }

    /**
     * 이 PG 의 진행 중 시도가 붙은 결제 대기 개인결제를 만듭니다.
     *
     * @param  string  $method  결제수단
     * @return array{0: PersonalPayment, 1: PersonalPaymentTransaction} [개인결제, 시도]
     */
    private function pendingPersonalPayment(string $method = 'card'): array
    {
        $payment = PersonalPayment::factory()->create(['amount' => 5000]);
        $tx = PersonalPaymentTransaction::factory()->create([
            'personal_payment_id' => $payment->id, 'payment_method' => $method, 'pg_provider' => 'nhnkcp',
            'status' => PersonalPaymentTransactionStatusEnum::IN_PROGRESS, 'amount' => 5000, 'pg_amount' => 5000,
        ]);

        return [$payment, $tx];
    }

    /**
     * PP 번호로 판별하는 결제 계약 mock 을 컨테이너에 끼웁니다. (주문 조회는 일어나면 안 된다)
     *
     * @return MockInterface 결제 계약 mock
     */
    private function personalBridge(): MockInterface
    {
        $bridge = Mockery::mock(PaymentGatewayBridge::class);
        $bridge->shouldReceive('isPersonalPaymentNumber')->andReturn(true);
        $bridge->shouldReceive('isClaimPaymentNumber')->andReturn(false);
        $bridge->shouldNotReceive('findOrderByNumber');
        $bridge->shouldNotReceive('failPayment');
        $bridge->shouldNotReceive('markPaymentWindowClosed');

        $this->app->instance(PaymentGatewayBridge::class, $bridge);

        return $bridge;
    }

    /**
     * PP 번호의 승인 성공 콜백은 모듈 공용 흐름과 이 플러그인 승인 리스너로 개인결제를 결제 완료로 바꾼다.
     *
     * @scenario case=callback_success
     *
     * @effects kcp_pp_success_callback_approves_through_personal_payment_callback
     *
     * @return void 반환값 없음
     */
    public function test_success_callback_approves_the_personal_payment(): void
    {
        [$payment, $tx] = $this->pendingPersonalPayment();

        $api = $this->createMock(NhnKcpApiService::class);
        $api->method('isTestMode')->willReturn(true);
        $api->expects($this->once())->method('approvePayment')
            ->with('enc-data', 'enc-info', $payment->payment_number, $this->anything(), 5000)
            ->willReturn(['res_cd' => '0000', 'res_msg' => 'OK', 'tno' => 'KCP-PP-TNO-1', 'amount' => '5000', 'use_pay_method' => '100000000000', 'app_no' => 'A1']);
        $api->expects($this->never())->method('cancelPayment');
        $this->app->instance(NhnKcpApiService::class, $api);

        $response = $this->post('/plugins/sirsoft-pay_nhnkcp/payment/callback', [
            'res_cd' => '0000',
            'enc_data' => 'enc-data',
            'enc_info' => 'enc-info',
            'ordr_idxx' => $payment->payment_number,
            'good_mny' => 5000,
        ]);

        $response->assertRedirect();
        $this->assertStringContainsString('pp_result=success', (string) $response->headers->get('Location'));
        $this->assertSame(PersonalPaymentStatusEnum::PAID, $payment->fresh()->status);
        $this->assertSame('KCP-PP-TNO-1', $tx->fresh()->transaction_id);
        $this->assertSame(PersonalPaymentTransactionStatusEnum::PAID, $tx->fresh()->status);
    }

    /**
     * PP 번호의 결제창 실패 콜백은 브리지로 그 시도를 닫고 실패 코드를 싣고 개인결제 화면으로 돌려보낸다.
     *
     * @scenario case=callback_failure
     *
     * @effects kcp_pp_window_failure_is_recorded_through_the_bridge
     *
     * @return void 반환값 없음
     */
    public function test_failure_callback_closes_the_attempt_through_the_bridge(): void
    {
        [$payment] = $this->pendingPersonalPayment();
        $bridge = $this->personalBridge();
        $bridge->shouldReceive('findPersonalPaymentModel')->with($payment->payment_number, 'nhnkcp')->andReturn($payment);
        $bridge->shouldReceive('markPersonalPaymentWindowClosed')->once()->with($payment->payment_number, 'nhnkcp', '8128')->andReturn(true);

        $response = $this->post('/plugins/sirsoft-pay_nhnkcp/payment/callback', [
            'res_cd' => '8128',
            'res_msg' => '인증 실패',
            'ordr_idxx' => $payment->payment_number,
        ]);

        $location = (string) $response->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('pp_result=failed', $location);
        $this->assertStringContainsString('error=8128', $location);
    }

    /**
     * PP 번호의 사용자 취소 콜백은 브리지로 시도를 닫고(USER_CANCEL) 취소 결과로 돌려보낸다.
     *
     * @scenario case=callback_user_cancel
     *
     * @effects kcp_pp_window_failure_is_recorded_through_the_bridge
     *
     * @return void 반환값 없음
     */
    public function test_user_cancel_callback_closes_the_attempt_through_the_bridge(): void
    {
        [$payment] = $this->pendingPersonalPayment();
        $bridge = $this->personalBridge();
        $bridge->shouldReceive('findPersonalPaymentModel')->with($payment->payment_number, 'nhnkcp')->andReturn($payment);
        $bridge->shouldReceive('markPersonalPaymentWindowClosed')->once()->with($payment->payment_number, 'nhnkcp', 'USER_CANCEL')->andReturn(true);

        $response = $this->post('/plugins/sirsoft-pay_nhnkcp/payment/callback', [
            'res_cd' => '3001',
            'res_msg' => '사용자 취소',
            'ordr_idxx' => $payment->payment_number,
        ]);

        $this->assertStringContainsString('pp_result=cancelled', (string) $response->assertRedirect()->headers->get('Location'));
    }

    /**
     * PP 번호의 결제창 닫힘 보고는 주문 조회 없이 브리지로 그 시도만 닫는다.
     *
     * @scenario case=close_report
     *
     * @effects kcp_pp_close_report_is_recorded_through_the_bridge
     *
     * @return void 반환값 없음
     */
    public function test_close_report_closes_the_attempt_through_the_bridge(): void
    {
        $bridge = $this->personalBridge();
        $bridge->shouldReceive('markPersonalPaymentWindowClosed')->once()->with('PP20261220000001', 'nhnkcp', 'USER_CANCEL')->andReturn(true);

        $this->postJson('/api/plugins/sirsoft-pay_nhnkcp/payment/close-report', [
            'oid' => 'PP20261220000001',
            'price' => 5000,
            'payment_method' => 'card',
            'reason' => 'kcp-window-closed',
        ])->assertOk()
            ->assertJsonPath('data.recorded', true)
            ->assertJsonPath('data.reason', 'personal_payment');
    }

    /**
     * PP 번호의 모바일 승인키 요청은 시도 청구액과 맞을 때만 발급하고, 다르면 SOAP 호출 없이 422 로 거절한다.
     *
     * @scenario case=mobile_approval_key
     *
     * @effects kcp_pp_mobile_approval_key_is_gated_by_the_personal_payment_charge
     *
     * @return void 반환값 없음
     */
    public function test_mobile_approval_key_is_gated_by_the_personal_payment_charge(): void
    {
        [$payment] = $this->pendingPersonalPayment();

        $soap = $this->createMock(KcpSoapService::class);
        $soap->expects($this->once())->method('getApprovalKey')->willReturn([
            'approval_key' => 'APPROVAL-KEY-PP',
            'pay_url' => 'https://smpay.kcp.co.kr/pay/mobile',
        ]);
        $soap->method('getSiteCd')->willReturn('T0000');
        $this->app->instance(KcpSoapService::class, $soap);

        $payload = ['order_number' => $payment->payment_number, 'good_name' => '개인결제', 'pay_method' => 'card', 'currency' => 'KRW'];

        $this->postJson('/api/plugins/sirsoft-pay_nhnkcp/mobile/approval-key', $payload + ['amount' => 4000])
            ->assertStatus(422);

        $this->postJson('/api/plugins/sirsoft-pay_nhnkcp/mobile/approval-key', $payload + ['amount' => 5000])
            ->assertOk()
            ->assertJsonPath('data.fields.ordr_idxx', $payment->payment_number)
            ->assertJsonPath('data.fields.good_mny', '5000');
    }

    /**
     * 모바일 가상계좌(PP) — 승인키 발급이 결제번호 단위 1회용 nonce 를 param_opt_2 로 싣고, 같은 nonce 가 되돌아온
     * 평문 발급 콜백만 입금 대기로 받는다(주문이 없어 500 으로 끊기던 결함, 검증 3회차 실측). 다른 nonce 는 상태를 바꾸지 않는다.
     *
     * @scenario case=mobile_approval_key
     *
     * @effects kcp_pp_mobile_approval_key_is_gated_by_the_personal_payment_charge
     *
     * @return void 반환값 없음
     */
    public function test_mobile_vbank_issues_state_and_accepts_only_the_echoed_state(): void
    {
        $soap = $this->createMock(KcpSoapService::class);
        $soap->method('getApprovalKey')->willReturn(['approval_key' => 'APPROVAL-KEY-PP', 'pay_url' => 'https://smpay.kcp.co.kr/pay/mobile']);
        $soap->method('getSiteCd')->willReturn('T0000');
        $this->app->instance(KcpSoapService::class, $soap);

        $api = $this->createMock(NhnKcpApiService::class);
        $api->expects($this->never())->method('approvePayment');
        $this->app->instance(NhnKcpApiService::class, $api);

        $issue = function (PersonalPayment $payment): string {
            $key = $this->postJson('/api/plugins/sirsoft-pay_nhnkcp/mobile/approval-key', [
                'order_number' => $payment->payment_number, 'good_name' => '개인결제', 'pay_method' => 'vbank', 'currency' => 'KRW', 'amount' => 5000,
            ]);
            $key->assertOk();

            return (string) $key->json('data.fields.param_opt_2');
        };
        $plain = fn (PersonalPayment $payment, string $state) => [
            'res_cd' => '0000', 'ordr_idxx' => $payment->payment_number, 'good_mny' => 5000, 'tno' => 'KCP-PP-MVB-1',
            'bankname' => '국민은행', 'account' => 'T0001234', 'depositor' => 'NHN KCP', 'va_date' => '20261231235959', 'param_opt_2' => $state,
        ];

        // 위조 — 다른 값이 되돌아오면 상태를 바꾸지 않는다
        [$forgedPayment] = $this->pendingPersonalPayment('vbank');
        $this->assertNotSame('', $issue($forgedPayment));
        $forged = $this->post('/plugins/sirsoft-pay_nhnkcp/payment/callback', $plain($forgedPayment, 'not-the-nonce'));
        $this->assertStringContainsString('pp_result=failed', (string) $forged->headers->get('Location'));
        $this->assertSame(PersonalPaymentStatusEnum::PENDING, $forgedPayment->fresh()->status);

        // 정상 — 발급한 nonce 가 되돌아오면 입금 대기
        [$payment, $tx] = $this->pendingPersonalPayment('vbank');
        $ok = $this->post('/plugins/sirsoft-pay_nhnkcp/payment/callback', $plain($payment, $issue($payment)));
        $this->assertStringContainsString('pp_result=success', (string) $ok->headers->get('Location'));
        $this->assertSame(PersonalPaymentStatusEnum::WAITING_DEPOSIT, $payment->fresh()->status);
        $this->assertSame('T0001234', $tx->fresh()->vbank_number);
        $this->assertSame('KCP-PP-MVB-1', $tx->fresh()->transaction_id);
    }
}
