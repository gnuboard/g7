<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Tests\Feature\Controllers;

use Mockery;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentGatewayBridge;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\PayKginicis\Tests\PluginTestCase;

/**
 * 개인결제(PP 채번) 가상계좌 입금 통보 테스트
 *
 * PC(`vbank-notify`)·모바일(`mobile/vbank-notify`) 입금 통보의 주문번호 자리에 PP 번호가 오면 주문 조회 없이
 * `recordPersonalPaymentDeposit`(번호·PG·입금액·거래번호·입금자)으로 넘기는지, 실제 모듈로는 입금 대기 → 결제 완료와
 * 재통보 멱등이 되는지 검증한다.
 */
class PersonalPaymentVbankWebhookTest extends PluginTestCase
{
    /**
     * PC 입금 통보 픽스처
     *
     * @param  string  $oid  주문번호 자리 (PP 번호)
     * @param  string  $tid  거래번호
     * @param  int  $amount  입금액
     * @return array<string, string> 통보 본문
     */
    private function pcNotify(string $oid, string $tid, int $amount): array
    {
        return [
            'no_tid' => $tid, 'no_oid' => $oid, 'id_merchant' => 'INIpayTest', 'dt_trans' => '20261220', 'tm_trans' => '120000',
            'cd_bank' => '003', 'no_vacct' => '1234567890123', 'amt_input' => (string) $amount, 'nm_inputbank' => '기업은행', 'nm_input' => '김입금',
        ];
    }

    /**
     * PC·모바일 통보는 PP 번호를 주문 조회 없이 recordPersonalPaymentDeposit 으로 넘긴다
     *
     * @scenario surface=vbank_notify_pc, surface=vbank_notify_mobile
     *
     * @effects pp_vbank_notify_calls_record_personal_payment_deposit
     *
     * @return void 반환값 없음
     */
    public function test_notifies_forward_to_record_personal_payment_deposit(): void
    {
        $bridge = Mockery::mock(PaymentGatewayBridge::class);
        $bridge->shouldReceive('isPersonalPaymentNumber')->with('PP20261220000001')->andReturnTrue();
        $bridge->shouldNotReceive('findOrderByNumber');
        $bridge->shouldReceive('recordPersonalPaymentDeposit')
            ->once()->with('PP20261220000001', 'kginicis', 5000.0, 'INI-VB-TID-PC', '김입금')->andReturnTrue();
        $bridge->shouldReceive('recordPersonalPaymentDeposit')
            ->once()->with('PP20261220000001', 'kginicis', 5000.0, 'INI-VB-TID-MX', null)->andReturnTrue();
        $this->app->instance(PaymentGatewayBridge::class, $bridge);

        $pc = $this->post('/plugins/sirsoft-pay_kginicis/payment/vbank-notify', $this->pcNotify('PP20261220000001', 'INI-VB-TID-PC', 5000));
        $pc->assertOk();
        $this->assertSame('OK', $pc->getContent());

        $mobile = $this->post('/plugins/sirsoft-pay_kginicis/payment/mobile/vbank-notify', [
            'P_TID' => 'INI-VB-TID-MX', 'P_MID' => 'INIpayTest', 'P_OID' => 'PP20261220000001', 'P_AMT' => '5000', 'P_STATUS' => '02', 'P_TYPE' => 'VBANK',
        ]);
        $mobile->assertOk();
        $this->assertSame('OK', $mobile->getContent());
    }

    /**
     * 실제 모듈로는 입금 대기 가상계좌가 결제 완료되고, 같은 통보의 재전송은 변화 없이 OK 로 끝난다
     *
     * @scenario surface=vbank_notify_pc, replay=second_arrival
     *
     * @effects pp_vbank_notify_completes_and_is_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_deposit_completes_waiting_payment_and_replay_is_idempotent(): void
    {
        $payment = PersonalPayment::factory()->create(['amount' => 5000, 'status' => PersonalPaymentStatusEnum::WAITING_DEPOSIT]);
        $tx = PersonalPaymentTransaction::factory()->create([
            'personal_payment_id' => $payment->id, 'payment_method' => 'vbank', 'pg_provider' => 'kginicis',
            'status' => PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT, 'amount' => 5000, 'pg_amount' => 5000,
            'transaction_id' => 'INI-VB-TID-REAL',
        ]);
        $payload = $this->pcNotify((string) $payment->payment_number, 'INI-VB-TID-REAL', 5000);

        $this->post('/plugins/sirsoft-pay_kginicis/payment/vbank-notify', $payload)->assertOk();

        $this->assertSame(PersonalPaymentStatusEnum::PAID, $payment->fresh()->status);
        $this->assertSame(PersonalPaymentTransactionStatusEnum::PAID, $tx->fresh()->status);
        $this->assertSame('김입금', $tx->fresh()->depositor_name);
        $paidAt = $payment->fresh()->paid_at;

        $replay = $this->post('/plugins/sirsoft-pay_kginicis/payment/vbank-notify', $payload);
        $replay->assertOk();
        $this->assertSame('OK', $replay->getContent());
        $this->assertEquals($paidAt, $payment->fresh()->paid_at);
        $this->assertSame(1, PersonalPaymentTransaction::query()->where('personal_payment_id', $payment->id)->count());
    }
}
