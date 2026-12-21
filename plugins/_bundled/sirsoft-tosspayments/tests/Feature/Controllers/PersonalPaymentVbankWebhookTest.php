<?php

namespace Plugins\Sirsoft\Tosspayments\Tests\Feature\Controllers;

use App\Services\PluginSettingsService;
use Illuminate\Support\Facades\Http;
use Mockery;
use Mockery\MockInterface;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\Data\ChargeAmount;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\Data\PersonalPaymentRecord;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentGatewayBridge;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Plugins\Sirsoft\Tosspayments\Tests\PluginTestCase;

/**
 * 개인결제(PP 채번) 가상계좌 입금 웹훅 테스트
 *
 * 입금통보(deposit)와 결제 상태 변경(payment-status) 웹훅이 PP 번호를 주문 조회로 보내지 않고, 토스 결제 조회로 입금을
 * 확인한 뒤 브리지 `recordPersonalPaymentDeposit` 로 넘기는지 고정한다. 결제 상태 변경 웹훅은 카드 승인에도 DONE 을
 * 보내므로 최근 시도가 가상계좌일 때만 입금으로 다룬다. 컨트롤러는 공개 결제 계약만 부르므로 계약을 mock 한다.
 */
class PersonalPaymentVbankWebhookTest extends PluginTestCase
{
    private const DEPOSIT_URL = '/plugins/sirsoft-tosspayments/webhook/deposit';

    private const PAYMENT_STATUS_URL = '/plugins/sirsoft-tosspayments/webhook/payment-status';

    private const NUMBER = 'PP20261220-000001';

    /**
     * 플러그인 설정을 테스트 모드로 고정합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $settings = $this->createMock(PluginSettingsService::class);
        $settings->method('get')->willReturn(['is_test_mode' => true, 'test_secret_key' => 'test_sk_mock_key', 'webhook_secret_verify' => true]);
        $this->app->instance(PluginSettingsService::class, $settings);
    }

    /**
     * PP 번호를 알아보고 개인결제를 돌려주는 결제 계약 mock 을 컨테이너에 끼웁니다.
     *
     * @param  string  $method  최근 시도의 결제수단
     * @return MockInterface 결제 계약 mock
     */
    private function bridgeForPersonalPayment(string $method = 'vbank'): MockInterface
    {
        $payment = PersonalPayment::factory()->create(['payment_number' => self::NUMBER, 'amount' => 5000]);

        $bridge = Mockery::mock(PaymentGatewayBridge::class);
        $bridge->shouldReceive('isPersonalPaymentNumber')->with(self::NUMBER)->andReturn(true);
        $bridge->shouldReceive('isClaimPaymentNumber')->andReturn(false);
        $bridge->shouldNotReceive('findOrderByNumber');
        $bridge->shouldReceive('findPersonalPaymentModel')->with(self::NUMBER, 'tosspayments')->andReturn($payment);
        $bridge->shouldReceive('describePersonalPayment')->andReturn(new PersonalPaymentRecord(
            id: (int) $payment->id, paymentNumber: self::NUMBER, status: 'waiting_deposit', amount: 5000.0, currency: 'KRW',
            taxType: 'taxable', paidAmount: 0.0, refundedAmount: 0.0, paymentMethod: $method, pgProvider: 'tosspayments',
            transactionId: null, latestTransactionId: 'pk_pp_vbank', pgAmount: 5000.0, pgRefundedAmount: 0.0, isPaid: false, isPending: false,
        ));
        $bridge->shouldReceive('resolvePersonalPaymentCharge')->andReturn(new ChargeAmount(5000, 'KRW', 5000.0));

        $this->app->instance(PaymentGatewayBridge::class, $bridge);

        return $bridge;
    }

    /**
     * 토스 결제 조회 응답을 가짜로 세웁니다.
     *
     * @param  string  $status  조회 결과 상태
     * @return void 반환값 없음
     */
    private function fakeLookup(string $status = 'DONE'): void
    {
        Http::fake(['api.tosspayments.com/v1/payments/pk_pp_vbank' => Http::response([
            'paymentKey' => 'pk_pp_vbank', 'orderId' => self::NUMBER, 'status' => $status, 'totalAmount' => 5000,
        ])]);
    }

    /**
     * 입금통보 DONE — 토스 조회로 입금을 확인한 뒤 PP 입금을 기록한다
     *
     * @scenario case=deposit_confirmed
     *
     * @effects pp_vbank_deposit_webhook_records_deposit
     *
     * @return void 반환값 없음
     */
    public function test_deposit_webhook_records_personal_payment_deposit(): void
    {
        $bridge = $this->bridgeForPersonalPayment();
        $this->fakeLookup();
        $bridge->shouldReceive('recordPersonalPaymentDeposit')->once()->with(self::NUMBER, 'tosspayments', 5000.0, 'pk_pp_vbank', null)->andReturn(true);

        $this->postJson(self::DEPOSIT_URL, ['orderId' => self::NUMBER, 'status' => 'DONE', 'secret' => 'forged'])
            ->assertOk()->assertSee('OK');

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/payments/pk_pp_vbank') && $r->method() === 'GET');
    }

    /**
     * 토스 조회가 입금 완료가 아니면 통보 본문이 DONE 이어도 기록하지 않는다 (위조 통보 차단)
     *
     * @scenario case=deposit_unconfirmed
     *
     * @effects pp_vbank_deposit_webhook_ignores_unconfirmed_deposit
     *
     * @return void 반환값 없음
     */
    public function test_deposit_webhook_ignores_deposit_not_confirmed_by_lookup(): void
    {
        $bridge = $this->bridgeForPersonalPayment();
        $this->fakeLookup('WAITING_FOR_DEPOSIT');
        $bridge->shouldNotReceive('recordPersonalPaymentDeposit');

        $this->postJson(self::DEPOSIT_URL, ['orderId' => self::NUMBER, 'status' => 'DONE'])->assertOk()->assertSee('OK');
    }

    /**
     * 결제 상태 변경 웹훅의 가상계좌 DONE 도 같은 방식(조회 확인 → 입금 기록)으로 반영한다 (A8)
     *
     * @scenario case=payment_status_vbank_done
     *
     * @effects pp_payment_status_webhook_records_vbank_deposit
     *
     * @return void 반환값 없음
     */
    public function test_payment_status_done_records_personal_payment_vbank_deposit(): void
    {
        $bridge = $this->bridgeForPersonalPayment();
        $this->fakeLookup();
        $bridge->shouldReceive('recordPersonalPaymentDeposit')->once()->with(self::NUMBER, 'tosspayments', 5000.0, 'pk_pp_vbank', null)->andReturn(true);

        $this->postJson(self::PAYMENT_STATUS_URL, [
            'eventType' => 'PAYMENT_STATUS_CHANGED',
            'data' => ['orderId' => self::NUMBER, 'status' => 'DONE', 'paymentKey' => 'pk_pp_vbank'],
        ])->assertOk()->assertSee('OK');
    }

    /**
     * 결제 상태 변경 웹훅 — 카드 시도의 DONE·가상계좌의 다른 상태는 입금으로 다루지 않는다
     *
     * @scenario case=payment_status_card_or_not_done
     *
     * @effects pp_payment_status_webhook_skips_non_vbank_or_not_done
     *
     * @return void 반환값 없음
     */
    public function test_payment_status_skips_card_done_and_non_done_status(): void
    {
        $bridge = $this->bridgeForPersonalPayment('card');
        Http::fake();
        $bridge->shouldNotReceive('recordPersonalPaymentDeposit');

        $this->postJson(self::PAYMENT_STATUS_URL, ['data' => ['orderId' => self::NUMBER, 'status' => 'DONE']])->assertOk()->assertSee('OK');
        $this->postJson(self::PAYMENT_STATUS_URL, ['data' => ['orderId' => self::NUMBER, 'status' => 'WAITING_FOR_DEPOSIT']])->assertOk()->assertSee('OK');

        Http::assertNothingSent();
    }
}
