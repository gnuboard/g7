<?php

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Feature\Controllers;

use Illuminate\Testing\TestResponse;
use Mockery;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentGatewayBridge;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\PayNhnkcp\Http\Middleware\RestrictKcpIp;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;
use ReflectionClassConstant;

/**
 * 개인결제(PP 채번) 가상계좌 입금 통보 기능 테스트
 *
 * KCP 공통 통보(TX00)의 주문번호 자리에 PP 번호가 오면 주문 조회 없이 `recordPersonalPaymentDeposit` 으로
 * 넘기는지(발급 거래번호·입금액 그대로), 망취소(op_cd=13)는 기록하지 않는지, 실제 개인결제 행이 결제 완료로
 * 바뀌는지 확인한다. 통보는 KCP 발신 IP 로 보낸다(RestrictKcpIp).
 */
class PersonalPaymentVbankWebhookTest extends PluginTestCase
{
    /**
     * KCP 발신 IP 로 입금 통보를 보냅니다.
     *
     * @param  string  $orderNo  통보 주문번호
     * @param  string  $tno  통보 거래번호
     * @param  int  $amount  입금액
     * @param  string  $opCd  통보 구분
     * @return TestResponse 응답
     */
    private function postNotify(string $orderNo, string $tno, int $amount, string $opCd = '50'): TestResponse
    {
        // 미들웨어의 허용 목록에서 읽는다 — 목록이 바뀌어도 시험이 따라간다
        $allowedIps = (new ReflectionClassConstant(RestrictKcpIp::class, 'KCP_NOTIFY_IPS'))->getValue();

        return $this->withServerVariables(['REMOTE_ADDR' => $allowedIps[0]])
            ->post('/plugins/sirsoft-pay_nhnkcp/payment/vbank-notify', [
                'site_cd' => 'T0000',
                'tno' => $tno,
                'order_no' => $orderNo,
                'tx_cd' => 'TX00',
                'tx_tm' => now()->format('YmdHis'),
                'op_cd' => $opCd,
                'ipgm_mnyx' => $amount,
                'ipgm_name' => '홍길동',
                'remitter' => '홍길동',
                'bank_code' => 'BK04',
                'account' => 'T1234567890',
                'noti_id' => uniqid('NOTI_'),
            ]);
    }

    /**
     * PP 번호의 입금 통보는 주문 조회 없이 발급 거래번호·입금액 그대로 `recordPersonalPaymentDeposit` 으로 간다.
     *
     * @scenario case=vbank_notify_deposit
     *
     * @effects kcp_pp_vbank_notify_records_personal_payment_deposit
     *
     * @return void 반환값 없음
     */
    public function test_deposit_notify_is_sent_to_record_personal_payment_deposit(): void
    {
        $bridge = Mockery::mock(PaymentGatewayBridge::class);
        $bridge->shouldReceive('isPersonalPaymentNumber')->with('PP20261220000002')->andReturn(true);
        $bridge->shouldReceive('isClaimPaymentNumber')->andReturn(false);
        $bridge->shouldNotReceive('findOrderByNumber');
        $bridge->shouldNotReceive('completePayment');
        $bridge->shouldReceive('recordPersonalPaymentDeposit')->once()
            ->with('PP20261220000002', 'nhnkcp', 5000.0, 'KCP-VBANK-TNO-1', null)
            ->andReturn(true);
        $this->app->instance(PaymentGatewayBridge::class, $bridge);

        $response = $this->postNotify('PP20261220000002', 'KCP-VBANK-TNO-1', 5000);

        $response->assertOk();
        $this->assertStringContainsString('0000', (string) $response->getContent());
    }

    /**
     * 망취소(op_cd=13) 통보는 개인결제 입금으로 기록하지 않는다.
     *
     * @scenario case=vbank_notify_cancel
     *
     * @effects kcp_pp_vbank_notify_records_personal_payment_deposit
     *
     * @return void 반환값 없음
     */
    public function test_deposit_cancel_notify_is_not_recorded(): void
    {
        $bridge = Mockery::mock(PaymentGatewayBridge::class);
        $bridge->shouldReceive('isPersonalPaymentNumber')->andReturn(true);
        $bridge->shouldReceive('isClaimPaymentNumber')->andReturn(false);
        $bridge->shouldNotReceive('recordPersonalPaymentDeposit');
        $bridge->shouldNotReceive('findOrderByNumber');
        $this->app->instance(PaymentGatewayBridge::class, $bridge);

        $this->postNotify('PP20261220000003', 'KCP-VBANK-TNO-2', 5000, '13')->assertOk();
    }

    /**
     * 실제 입금 대기 개인결제에 통보가 오면 결제 완료가 되고, 같은 통보의 재전송은 멱등이다.
     *
     * @scenario case=vbank_notify_deposit
     *
     * @effects kcp_pp_vbank_notify_records_personal_payment_deposit
     *
     * @return void 반환값 없음
     */
    public function test_deposit_notify_completes_a_waiting_personal_payment(): void
    {
        $payment = PersonalPayment::factory()->create(['amount' => 5000]);
        $tx = PersonalPaymentTransaction::factory()->create([
            'personal_payment_id' => $payment->id, 'payment_method' => 'vbank', 'pg_provider' => 'nhnkcp',
            'status' => PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT, 'amount' => 5000, 'pg_amount' => 5000,
            'transaction_id' => 'KCP-VBANK-TNO-3',
        ]);

        $this->postNotify($payment->payment_number, 'KCP-VBANK-TNO-3', 5000)->assertOk();
        $this->postNotify($payment->payment_number, 'KCP-VBANK-TNO-3', 5000)->assertOk();

        $this->assertSame(PersonalPaymentStatusEnum::PAID, $payment->fresh()->status);
        $this->assertSame(PersonalPaymentTransactionStatusEnum::PAID, $tx->fresh()->status);
        $this->assertSame(1, PersonalPaymentTransaction::query()->where('personal_payment_id', $payment->id)->where('status', 'paid')->count());
    }
}
