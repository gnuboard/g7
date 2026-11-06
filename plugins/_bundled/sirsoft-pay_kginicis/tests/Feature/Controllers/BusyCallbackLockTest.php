<?php

namespace Plugins\Sirsoft\PayKginicis\Tests\Feature\Controllers;

use App\Models\User;
use App\Services\PluginSettingsService;
use Illuminate\Cookie\CookieJar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Mockery;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderPaymentFactory;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PaymentMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\PaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Plugins\Sirsoft\PayKginicis\Services\KgInicisApiService;
use Plugins\Sirsoft\PayKginicis\Tests\PluginTestCase;

/**
 * 같은 주문의 앞선 콜백이 락을 쥐고 있어 대기 시간을 넘긴 콜백이 구매자에게 실제 결제 상태를 안내하는지 검증한다.
 *
 * 시나리오 매니페스트: `tests/scenarios/callback-lock-busy.yaml`
 */
class BusyCallbackLockTest extends PluginTestCase
{
    private static int $sequence = 0;

    /**
     * 테스트 DB 를 다시 만들지 않고 트랜잭션으로만 격리합니다.
     *
     * @return void 반환값 없음
     */
    public function refreshDatabase(): void
    {
        $this->beginDatabaseTransaction();
    }

    /**
     * 플러그인 설정을 테스트 모드 고정값으로 대체하고, 락 대기가 실제 시간을 쓰지 않게 합니다.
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
            'test_mobile_hash_key' => '3CB8183A4BE283555ACC8363C0360223',
            'redirect_success_url' => '/shop/orders/{orderId}/complete',
            'redirect_fail_url' => '/shop/checkout',
        ]);

        $this->app->instance(PluginSettingsService::class, $settings);

        Http::fake();
        Sleep::fake(syncWithCarbon: true);
    }

    /**
     * 가짜 대기와 고정 시각을 되돌립니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        Sleep::fake(false);
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * 결제 건이 주어진 상태인 주문을 만듭니다.
     *
     * @param  PaymentStatusEnum  $paymentStatus  결제 건 상태
     * @return Order 주문
     */
    private function createOrder(PaymentStatusEnum $paymentStatus): Order
    {
        $order = OrderFactory::new()->create([
            'user_id' => User::factory()->create()->id,
            'order_number' => 'ORD-BUSY-'.random_int(100000, 999999).'-'.++self::$sequence,
            'order_status' => $paymentStatus === PaymentStatusEnum::PAID
                ? OrderStatusEnum::PAYMENT_COMPLETE
                : OrderStatusEnum::PENDING_ORDER,
            'currency' => 'KRW',
            'currency_snapshot' => self::krwCurrencySnapshot(),
            'total_amount' => 50000,
            'total_due_amount' => 50000,
        ]);

        OrderPaymentFactory::new()->create([
            'order_id' => $order->id,
            'payment_status' => $paymentStatus,
            'payment_method' => PaymentMethodEnum::CARD,
            'pg_provider' => 'kginicis',
            'currency' => 'KRW',
        ]);

        return $order;
    }

    /**
     * 앞선 콜백이 락을 쥐고 있는 상태로 만듭니다.
     *
     * @param  string  $context  콜백 문맥
     * @param  string  $orderNumber  주문번호
     * @return void 반환값 없음
     */
    private function holdCallbackLock(string $context, string $orderNumber): void
    {
        Cache::lock('sirsoft-pay_kginicis:callback:'.$context.':'.sha1($orderNumber), 600)->get();
    }

    /**
     * 콜백 경로별 호출을 보냅니다.
     *
     * @param  string  $route  콜백 경로
     * @param  string  $orderNumber  주문번호
     * @return TestResponse 응답
     */
    private function sendCallback(string $route, string $orderNumber): TestResponse
    {
        return match ($route) {
            'pro' => $this->post('/plugins/sirsoft-pay_kginicis/payment/pro/callback', [
                'P_STATUS' => '00',
                'P_RMESG' => '성공',
                'P_MID' => 'INIpayTest',
                'P_AUTH_TID' => 'AUTH-'.$orderNumber,
                'P_OID' => $orderNumber,
                'P_AMT' => '50000',
                'P_IDCNAME' => 'stg',
            ]),
            'pc' => $this->post('/plugins/sirsoft-pay_kginicis/payment/callback', [
                'resultCode' => '0000',
                'resultMsg' => '성공',
                'authToken' => 'AUTH_TOKEN_'.$orderNumber,
                'authUrl' => 'https://fcstdpay.inicis.com/api/payAuth',
                'idc_name' => 'fc',
                'netCancelUrl' => 'https://stginiapi.inicis.com/api/v1/netcancel',
                'MOID' => $orderNumber,
                'TotPrice' => 50000,
            ]),
            'cbt' => $this->get('/plugins/sirsoft-pay_kginicis/payment/cbt/callback?'.http_build_query([
                'oid' => $orderNumber,
                'sid' => 'SID-'.$orderNumber,
                'resultCode' => 'OK',
                'mid' => KgInicisApiService::JAPAN_TEST_MID,
                'paymethod' => 'CARD',
            ])),
        };
    }

    /**
     * CBT 콜백이 PG 를 부르지 않는지 감시하는 API 서비스를 등록합니다.
     *
     * @return void 반환값 없음
     */
    private function watchCbtApi(): void
    {
        $api = Mockery::mock(KgInicisApiService::class);
        $api->shouldReceive('getJapanMid')->andReturn(KgInicisApiService::JAPAN_TEST_MID);
        $api->shouldReceive('isTestMode')->andReturn(true);
        $api->shouldNotReceive('approveCbtPayment');

        $this->app->instance(KgInicisApiService::class, $api);
    }

    /**
     * 앞선 콜백이 결제를 끝낸 주문으로 뒤늦은 콜백을 보내 완료 화면으로 가는지 확인합니다.
     *
     * @param  string  $route  콜백 경로
     * @param  string  $context  락 문맥
     * @return void 반환값 없음
     */
    private function assertBusyCallbackShowsCompletion(string $route, string $context): void
    {
        $order = $this->createOrder(PaymentStatusEnum::PAID);
        $this->holdCallbackLock($context, $order->order_number);
        $this->watchCbtApiFor($route);

        $response = $this->sendCallback($route, $order->order_number);

        $this->assertStringContainsString(
            "/shop/orders/{$order->order_number}/complete",
            (string) $response->headers->get('Location'),
        );
        Http::assertNothingSent();
    }

    /**
     * 처리 중인 주문으로 뒤늦은 콜백을 보내 실패가 아니라 처리 중 안내로 가는지 확인합니다.
     *
     * @param  string  $route  콜백 경로
     * @param  string  $context  락 문맥
     * @return void 반환값 없음
     */
    private function assertBusyCallbackShowsProcessing(string $route, string $context): void
    {
        $order = $this->createOrder(PaymentStatusEnum::READY);
        $this->holdCallbackLock($context, $order->order_number);
        $this->watchCbtApiFor($route);

        $response = $this->sendCallback($route, $order->order_number);

        $location = (string) $response->headers->get('Location');
        $this->assertStringContainsString('error=callback_locked', $location);
        $this->assertStringNotContainsString('approve_failed', $location);
        Http::assertNothingSent();
    }

    /**
     * PRO 콜백: 앞선 콜백이 이미 결제를 끝냈으면 뒤늦은 콜백도 완료 화면으로 보낸다.
     *
     * @scenario route=pro, order=paid
     *
     * @effects busy_callback_shows_the_completed_payment
     *
     * @return void 반환값 없음
     */
    public function test_busy_pro_callback_shows_the_completed_payment(): void
    {
        $this->assertBusyCallbackShowsCompletion('pro', 'mobileAuthCallback');
    }

    /**
     * PRO 콜백: 앞선 콜백이 아직 처리 중이면 실패로 단정하지 않고 결과 확인을 안내한다.
     *
     * @scenario route=pro, order=pending
     *
     * @effects busy_callback_does_not_report_a_failure_while_the_first_one_runs
     *
     * @return void 반환값 없음
     */
    public function test_busy_pro_callback_does_not_report_a_failure_while_the_first_one_runs(): void
    {
        $this->assertBusyCallbackShowsProcessing('pro', 'mobileAuthCallback');
    }

    /**
     * PC 콜백: 앞선 콜백이 이미 결제를 끝냈으면 뒤늦은 콜백도 완료 화면으로 보낸다.
     *
     * @scenario route=pc, order=paid
     *
     * @effects busy_callback_shows_the_completed_payment
     *
     * @return void 반환값 없음
     */
    public function test_busy_pc_callback_shows_the_completed_payment(): void
    {
        $this->assertBusyCallbackShowsCompletion('pc', 'authCallback');
    }

    /**
     * PC 콜백: 앞선 콜백이 아직 처리 중이면 실패로 단정하지 않고 결과 확인을 안내한다.
     *
     * @scenario route=pc, order=pending
     *
     * @effects busy_callback_does_not_report_a_failure_while_the_first_one_runs
     *
     * @return void 반환값 없음
     */
    public function test_busy_pc_callback_does_not_report_a_failure_while_the_first_one_runs(): void
    {
        $this->assertBusyCallbackShowsProcessing('pc', 'authCallback');
    }

    /**
     * CBT 콜백: 앞선 콜백이 이미 결제를 끝냈으면 뒤늦은 콜백도 완료 화면으로 보낸다.
     *
     * @scenario route=cbt, order=paid
     *
     * @effects busy_callback_shows_the_completed_payment
     *
     * @return void 반환값 없음
     */
    public function test_busy_cbt_callback_shows_the_completed_payment(): void
    {
        $this->assertBusyCallbackShowsCompletion('cbt', 'cbtAuthCallback');
    }

    /**
     * CBT 콜백: 앞선 콜백이 아직 처리 중이면 실패로 단정하지 않고 결과 확인을 안내한다.
     *
     * @scenario route=cbt, order=pending
     *
     * @effects busy_callback_does_not_report_a_failure_while_the_first_one_runs
     *
     * @return void 반환값 없음
     */
    public function test_busy_cbt_callback_does_not_report_a_failure_while_the_first_one_runs(): void
    {
        $this->assertBusyCallbackShowsProcessing('cbt', 'cbtAuthCallback');
    }

    /**
     * 뒤늦은 콜백은 비인증 요청이고 PG 검증을 거치지 않으므로 영수증 쿠키를 받지 못한다.
     *
     * @scenario route=pc, order=paid
     *
     * @effects busy_callback_issues_no_receipt_token
     *
     * @return void 반환값 없음
     */
    public function test_busy_callback_issues_no_receipt_token(): void
    {
        $order = $this->createOrder(PaymentStatusEnum::PAID);
        $this->holdCallbackLock('authCallback', $order->order_number);

        $this->sendCallback('pc', $order->order_number);

        $this->assertFalse(app(CookieJar::class)->hasQueued('kginicis_receipt_token'));
    }

    /**
     * CBT 경로면 API 서비스 감시를 켭니다.
     *
     * @param  string  $route  콜백 경로
     * @return void 반환값 없음
     */
    private function watchCbtApiFor(string $route): void
    {
        if ($route === 'cbt') {
            $this->watchCbtApi();
        }
    }
}
