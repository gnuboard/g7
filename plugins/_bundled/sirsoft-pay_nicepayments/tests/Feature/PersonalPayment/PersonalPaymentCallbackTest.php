<?php

namespace Plugins\Sirsoft\PayNicepayments\Tests\Feature\PersonalPayment;

use App\Services\PluginSettingsService;
use App\Support\ScreenUrl;
use Mockery;
use Mockery\MockInterface;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentGatewayBridge;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCheckoutService;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentRedirect;
use Plugins\Sirsoft\PayNicepayments\Tests\PluginTestCase;

/**
 * 개인결제(PP 채번) 콜백 분기 기능 테스트
 *
 * 나이스 결제창의 PP 번호가 주문 분기로 흘러가지 않고 인증 성공은 `PersonalPaymentCallback`(모듈 승인 위임)으로,
 * 인증 실패·결제창 닫힘 보고는 `markPersonalPaymentWindowClosed` 로 가는지 확인한다. 나이스에는 모바일 전용 승인
 * 표면이 없다(PC·모바일 모두 같은 인증 콜백). 결제 계약은 Mockery 목으로 끼워 넣는다(주문 조회는 부르지 않아야 한다).
 */
class PersonalPaymentCallbackTest extends PluginTestCase
{
    private const TEST_MID = 'nicepay00m';

    private const TEST_MERCHANT_KEY = 'test-merchant-key-for-signature';

    /**
     * 테스트 MID·MerchantKey 를 담은 플러그인 설정을 주입한다.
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
     * PP 번호를 개인결제로 판정하고 주문 조회는 부르지 않는 결제 계약 목을 끼웁니다.
     *
     * @param  PersonalPayment  $payment  되찾을 개인결제
     * @return MockInterface 결제 계약 목
     */
    private function personalBridge(PersonalPayment $payment): MockInterface
    {
        $bridge = Mockery::mock(PaymentGatewayBridge::class);
        $bridge->shouldReceive('isPersonalPaymentNumber')->with($payment->payment_number)->andReturn(true);
        $bridge->shouldReceive('findPersonalPaymentModel')->with($payment->payment_number, 'nicepayments')->andReturn($payment);
        $bridge->shouldNotReceive('findOrderByNumber');
        $bridge->shouldNotReceive('isClaimPaymentNumber');
        $this->app->instance(PaymentGatewayBridge::class, $bridge);

        return $bridge;
    }

    /**
     * 인증 성공 콜백 값 (서명 포함)
     *
     * @param  string  $moid  결제번호
     * @param  int  $amt  금액
     * @return array<string, mixed> 콜백 값
     */
    private function signedCallback(string $moid, int $amt = 5000): array
    {
        $authToken = 'nice-pp-auth-token';

        return [
            'AuthResultCode' => '0000',
            'NextAppURL' => 'https://webapi.nicepay.co.kr/webapi/pay_process.jsp',
            'TxTid' => 'nicepay00m01012612200000000001',
            'AuthToken' => $authToken,
            'PayMethod' => 'CARD',
            'MID' => self::TEST_MID,
            'Moid' => $moid,
            'Amt' => $amt,
            'NetCancelURL' => 'https://webapi.nicepay.co.kr/webapi/cancel_process.jsp',
            'Signature' => bin2hex(hash('sha256', $authToken.self::TEST_MID.(string) $amt.self::TEST_MERCHANT_KEY, true)),
        ];
    }

    /**
     * 인증 성공 콜백의 PP 번호는 모듈 승인(PersonalPaymentCallback → 체크아웃 서비스 approve)으로 넘어가고 결제 링크로 돌아간다
     *
     * @scenario case=auth_success
     *
     * @effects pp_nice_auth_success_delegates_to_personal_payment_callback
     *
     * @return void 반환값 없음
     */
    public function test_auth_success_hands_the_pp_number_to_personal_payment_callback(): void
    {
        $payment = PersonalPayment::factory()->create(['amount' => 5000]);
        $this->personalBridge($payment);

        $this->mock(PersonalPaymentCheckoutService::class, function (MockInterface $mock) use ($payment): void {
            $mock->shouldReceive('approve')
                ->once()
                ->with(
                    Mockery::on(fn ($p) => $p instanceof PersonalPayment && $p->is($payment)),
                    Mockery::on(fn (array $cb) => $cb['Moid'] === $payment->payment_number && (int) $cb['Amt'] === 5000 && $cb['TxTid'] !== ''),
                )
                ->andReturn($payment);
        });

        $response = $this->post('/plugins/sirsoft-pay_nicepayments/payment/callback', $this->signedCallback($payment->payment_number));

        $response->assertRedirect(ScreenUrl::toAbsolute(PersonalPaymentRedirect::success($payment)));
    }

    /**
     * 인증 단계 실패(결제창 종료)는 그 시도만 닫고 오류 안내 없이 돌아간다 — 주문 실패 주소로 가지 않는다
     *
     * @scenario case=auth_failure
     *
     * @effects pp_nice_auth_failure_marks_window_closed
     *
     * @return void 반환값 없음
     */
    public function test_auth_failure_closes_the_attempt_and_returns_without_an_order(): void
    {
        $payment = PersonalPayment::factory()->create(['amount' => 5000]);
        $bridge = $this->personalBridge($payment);
        $bridge->shouldReceive('markPersonalPaymentWindowClosed')->once()->with($payment->payment_number, 'nicepayments', 'USER_CANCEL')->andReturn(true);

        $this->mock(PersonalPaymentCheckoutService::class, fn (MockInterface $mock) => $mock->shouldNotReceive('approve'));

        $response = $this->post('/plugins/sirsoft-pay_nicepayments/payment/callback', [
            'AuthResultCode' => '0021',
            'AuthResultMsg' => '결제창을 종료하셨습니다',
            'Moid' => $payment->payment_number,
        ]);

        $response->assertRedirect(ScreenUrl::toAbsolute(PersonalPaymentRedirect::cancelled($payment)));
    }

    /**
     * 결제창 닫힘 보고의 PP 번호는 주문 조회 없이 그 시도만 닫는다
     *
     * @scenario case=close_report
     *
     * @effects pp_nice_close_report_marks_window_closed
     *
     * @return void 반환값 없음
     */
    public function test_close_report_closes_the_personal_payment_attempt(): void
    {
        $payment = PersonalPayment::factory()->create(['amount' => 5000]);
        $bridge = Mockery::mock(PaymentGatewayBridge::class);
        $bridge->shouldReceive('isClaimPaymentNumber')->andReturn(false);
        $bridge->shouldReceive('isPersonalPaymentNumber')->with($payment->payment_number)->andReturn(true);
        $bridge->shouldReceive('markPersonalPaymentWindowClosed')->once()->with($payment->payment_number, 'nicepayments', 'USER_CANCEL')->andReturn(true);
        $bridge->shouldNotReceive('findOrderByNumber');
        $this->app->instance(PaymentGatewayBridge::class, $bridge);

        $response = $this->postJson('/api/plugins/sirsoft-pay_nicepayments/payment/close-report', [
            'oid' => $payment->payment_number,
            'price' => 5000,
            'payment_method' => 'card',
            'reason' => 'nice-window-closed',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.recorded', true)
            ->assertJsonPath('data.reason', 'personal_payment');
    }
}
