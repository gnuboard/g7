<?php

namespace Plugins\Sirsoft\Tosspayments\Tests\Feature\Controllers;

use App\Services\PluginSettingsService;
use Mockery;
use Mockery\MockInterface;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentGatewayBridge;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCheckoutService;
use Plugins\Sirsoft\Tosspayments\Support\ShopRedirectUrl;
use Plugins\Sirsoft\Tosspayments\Tests\PluginTestCase;

/**
 * 개인결제(PP 채번) 콜백 분기 테스트
 *
 * 성공 콜백·실패 콜백(결제창 닫힘 포함)·결제창 닫힘 보고가 PP 번호를 주문 조회로 보내지 않고, 승인은 모듈 공개 Support
 * (`PersonalPaymentCallback` → `PersonalPaymentCheckoutService::approve`)로, 닫힘은 브리지 `markPersonalPaymentWindowClosed`
 * 로 넘기는지 고정한다. 토스에는 모바일 전용 승인 표면이 없다(성공 콜백 하나로 PC·모바일을 받는다).
 */
class PersonalPaymentCallbackTest extends PluginTestCase
{
    /**
     * 플러그인 설정을 테스트 모드로 고정합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $settings = $this->createMock(PluginSettingsService::class);
        $settings->method('get')->willReturn([
            'is_test_mode' => true,
            'test_secret_key' => 'test_sk_mock_key',
            'redirect_success_url' => ShopRedirectUrl::DEFAULT_SUCCESS_URL,
            'redirect_fail_url' => ShopRedirectUrl::DEFAULT_FAIL_URL,
        ]);
        $this->app->instance(PluginSettingsService::class, $settings);
    }

    /**
     * PP 번호를 알아보는 결제 계약 mock 을 끼웁니다. (주문·클레임 결제 조회는 일어나면 안 된다)
     *
     * @param  PersonalPayment  $payment  돌려줄 개인결제
     * @return MockInterface 결제 계약 mock
     */
    private function bridgeFor(PersonalPayment $payment): MockInterface
    {
        $bridge = Mockery::mock(PaymentGatewayBridge::class);
        $bridge->shouldReceive('isPersonalPaymentNumber')->with($payment->payment_number)->andReturn(true);
        $bridge->shouldReceive('isClaimPaymentNumber')->andReturn(false);
        $bridge->shouldNotReceive('findOrderByNumber');
        $bridge->shouldNotReceive('findClaimPaymentModel');
        $bridge->shouldReceive('findPersonalPaymentModel')->with($payment->payment_number, 'tosspayments')->andReturn($payment);

        $this->app->instance(PaymentGatewayBridge::class, $bridge);

        return $bridge;
    }

    /**
     * 성공 콜백 — PP 번호는 모듈 승인(Support)으로 가고 결제 링크의 성공 화면으로 돌아간다
     *
     * @scenario case=success_callback
     *
     * @effects pp_success_callback_routes_to_personal_payment_callback
     *
     * @return void 반환값 없음
     */
    public function test_success_callback_hands_personal_payment_to_module_approval(): void
    {
        $payment = PersonalPayment::factory()->create();
        $this->bridgeFor($payment);

        $checkout = Mockery::mock(PersonalPaymentCheckoutService::class);
        $checkout->shouldReceive('approve')->once()->with(
            Mockery::on(fn ($p) => $p instanceof PersonalPayment && $p->is($payment)),
            Mockery::on(fn (array $cb) => ($cb['paymentKey'] ?? null) === 'pk_pp_1' && ($cb['orderId'] ?? null) === $payment->payment_number && (int) ($cb['amount'] ?? 0) === 5000),
        )->andReturn($payment);
        $this->app->instance(PersonalPaymentCheckoutService::class, $checkout);

        $response = $this->get('/plugins/sirsoft-tosspayments/payment/success?'.http_build_query([
            'paymentKey' => 'pk_pp_1', 'orderId' => $payment->payment_number, 'amount' => 5000,
        ]));

        $response->assertRedirect();
        $this->assertStringContainsString('pp_result=success', (string) $response->headers->get('Location'));
    }

    /**
     * 실패 콜백 — 사용자가 결제창을 닫으면 그 시도만 닫고(브리지) 취소 복귀, 그 밖의 실패는 실패 복귀
     *
     * @scenario case=fail_callback_cancelled, case=fail_callback_rejected
     *
     * @effects pp_fail_callback_closes_attempt_via_bridge
     *
     * @return void 반환값 없음
     */
    public function test_fail_callback_closes_personal_payment_attempt(): void
    {
        $payment = PersonalPayment::factory()->create();
        $bridge = $this->bridgeFor($payment);
        $bridge->shouldReceive('markPersonalPaymentWindowClosed')->once()->with($payment->payment_number, 'tosspayments', 'PAY_PROCESS_CANCELED')->andReturn(true);
        $bridge->shouldReceive('markPersonalPaymentWindowClosed')->once()->with($payment->payment_number, 'tosspayments', 'REJECT_CARD_COMPANY')->andReturn(true);

        $cancelled = $this->get('/plugins/sirsoft-tosspayments/payment/fail?'.http_build_query(['code' => 'PAY_PROCESS_CANCELED', 'orderId' => $payment->payment_number]));
        $cancelled->assertRedirect();
        $this->assertStringContainsString('pp_result=cancelled', (string) $cancelled->headers->get('Location'));

        $failed = $this->get('/plugins/sirsoft-tosspayments/payment/fail?'.http_build_query(['code' => 'REJECT_CARD_COMPANY', 'orderId' => $payment->payment_number]));
        $failed->assertRedirect();
        $this->assertStringContainsString('pp_result=failed', (string) $failed->headers->get('Location'));
    }

    /**
     * 결제창 닫힘 보고 — PP 번호는 주문 조회·소유 확인 없이 브리지로 시도만 닫는다
     *
     * @scenario case=close_report
     *
     * @effects pp_close_report_closes_attempt_via_bridge
     *
     * @return void 반환값 없음
     */
    public function test_close_report_closes_personal_payment_attempt(): void
    {
        $payment = PersonalPayment::factory()->create();
        $bridge = $this->bridgeFor($payment);
        $bridge->shouldReceive('markPersonalPaymentWindowClosed')->once()->with($payment->payment_number, 'tosspayments', 'USER_CANCEL')->andReturn(true);

        $this->postJson('/api/plugins/sirsoft-tosspayments/payment/close-report', [
            'orderId' => $payment->payment_number, 'amount' => 5000, 'code' => 'USER_CANCEL',
        ])->assertOk()->assertJsonPath('data.status', 'recorded');
    }
}
