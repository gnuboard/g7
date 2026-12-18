<?php

namespace Plugins\Sirsoft\PayKginicis\Tests\Feature\Controllers;

use App\Extension\HookListenerRegistrar;
use App\Extension\HookManager;
use App\Models\User;
use App\Services\PluginSettingsService;
use Exception;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use Modules\Sirsoft\Ecommerce\Database\Factories\ClaimPaymentFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderPaymentFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderReturnFactory;
use Modules\Sirsoft\Ecommerce\Enums\ClaimChargeMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\ClaimPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\ClaimTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PaymentMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\PaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\ReturnStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\ClaimPayment;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Services\OrderProcessingService;
use PHPUnit\Framework\Attributes\DataProvider;
use Plugins\Sirsoft\PayKginicis\Listeners\ClaimPaymentApproveListener;
use Plugins\Sirsoft\PayKginicis\Support\ProHookPayload;
use Plugins\Sirsoft\PayKginicis\Tests\PluginTestCase;

/**
 * INIpay PRO 콜백이 승인·재처리·되돌림을 주문과 클레임 결제 두 경로에서 올바르게 처리하는지 검증한다.
 *
 * 망취소는 승인 뒤에도 인증 거래번호로 동작하므로, 망취소가 나가면 안 되는 경로를 함께 고정한다.
 *
 * 시나리오 매니페스트: `tests/scenarios/pro-payment-callback.yaml`
 */
class ProPaymentCallbackTest extends PluginTestCase
{
    private const CALLBACK_PATH = '/plugins/sirsoft-pay_kginicis/payment/pro/callback';

    private const APPROVE_URL = 'https://stgpaypro.inicis.com/payment/v1/rest/payAppl.ini';

    private const NET_CANCEL_URL = 'https://stgpaypro.inicis.com/payment/v1/rest/payNetCancel.ini';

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
     * 플러그인 설정을 테스트 모드 고정값으로 대체하고 클레임 승인 리스너를 등록합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        HookListenerRegistrar::clear();
        HookListenerRegistrar::register(ClaimPaymentApproveListener::class, 'sirsoft-pay_kginicis');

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
    }

    /**
     * 결제 대기 주문을 만듭니다.
     *
     * @param  int  $amount  결제 예정액
     * @return Order 주문
     */
    private function createPendingOrder(int $amount): Order
    {
        $order = OrderFactory::new()->create([
            'user_id' => User::factory()->create()->id,
            'order_number' => 'ORD-PRO-'.random_int(100000, 999999).'-'.++self::$sequence,
            'order_status' => OrderStatusEnum::PENDING_ORDER,
            'currency' => 'KRW',
            'currency_snapshot' => self::krwCurrencySnapshot(),
            'subtotal_amount' => $amount,
            'total_discount_amount' => 0,
            'total_coupon_discount_amount' => 0,
            'total_product_coupon_discount_amount' => 0,
            'total_order_coupon_discount_amount' => 0,
            'total_code_discount_amount' => 0,
            'base_shipping_amount' => 0,
            'extra_shipping_amount' => 0,
            'shipping_discount_amount' => 0,
            'total_shipping_amount' => 0,
            'total_amount' => $amount,
            'total_due_amount' => $amount,
            'total_points_used_amount' => 0,
            'total_deposit_used_amount' => 0,
            'total_paid_amount' => 0,
        ]);

        OrderPaymentFactory::new()->create([
            'order_id' => $order->id,
            'payment_status' => PaymentStatusEnum::READY,
            'payment_method' => PaymentMethodEnum::CARD,
            'pg_provider' => 'kginicis',
            'paid_amount_local' => 0,
            'paid_at' => null,
            'transaction_id' => null,
            'card_approval_number' => null,
            'currency' => 'KRW',
        ]);

        return $order->fresh('payment');
    }

    /**
     * 결제 대기 클레임 결제 건을 만듭니다.
     *
     * @return ClaimPayment 결제 건
     */
    private function createPendingClaimPayment(): ClaimPayment
    {
        $sequence = ++self::$sequence;
        $suffix = random_int(100000, 999999).'-'.$sequence;

        $order = OrderFactory::new()->create([
            'user_id' => User::factory()->create()->id,
            'order_number' => 'ORD-PROCLAIM-'.$suffix,
            'currency' => 'KRW',
            'currency_snapshot' => self::krwCurrencySnapshot(),
        ]);

        $return = OrderReturnFactory::new()->create([
            'order_id' => $order->id,
            'return_number' => 'RT-PRO-'.$suffix,
            'return_status' => ReturnStatusEnum::PAYMENT_PENDING,
            'charge_method' => ClaimChargeMethodEnum::PAY_ON_REQUEST,
            'total_charge_amount' => 3000,
        ]);

        return ClaimPaymentFactory::new()->create([
            'payable_type' => ClaimTypeEnum::RETURN->value,
            'payable_id' => $return->id,
            'order_id' => $order->id,
            'payment_number' => 'CP-PRO-'.$suffix,
            'pg_provider' => 'kginicis',
            'payment_status' => ClaimPaymentStatusEnum::PENDING,
            'amount' => 3000,
        ]);
    }

    /**
     * 인증결과 콜백 파라미터를 만듭니다.
     *
     * @param  string  $oid  주문번호
     * @param  int  $amount  콜백이 실어 보낸 금액
     * @param  array<string, string>  $overrides  덮어쓸 값
     * @return array<string, string> 콜백 파라미터
     */
    private function authResult(string $oid, int $amount, array $overrides = []): array
    {
        return array_merge([
            'P_STATUS' => '00',
            'P_RMESG' => '성공',
            'P_MID' => 'INIpayTest',
            'P_AUTH_TID' => 'AUTH-'.$oid,
            'P_OID' => $oid,
            'P_AMT' => (string) $amount,
            'P_IDCNAME' => 'stg',
        ], $overrides);
    }

    /**
     * 승인 성공 응답을 만듭니다.
     *
     * @param  string  $oid  주문번호
     * @param  int  $amount  승인 금액
     * @param  array<string, string>  $overrides  덮어쓸 값
     * @return string key=value 응답 본문
     */
    private function approval(string $oid, int $amount, array $overrides = []): string
    {
        return http_build_query(array_merge([
            'P_STATUS' => '00',
            'P_RMESG' => '정상처리',
            'P_MID' => 'INIpayTest',
            'P_OID' => $oid,
            'P_AUTH_TID' => 'AUTH-'.$oid,
            'P_APPL_TID' => 'APPL-'.$oid,
            'P_APPL_DT' => '20261105',
            'P_APPL_TM' => '101112',
            'P_APPL_NO' => '30001234',
            'P_AMT' => (string) $amount,
            'P_TYPE' => 'CARD',
            'P_CARD_ISSUER_NAME' => '신한',
            'P_CARD_QUOTA' => '03',
        ], $overrides));
    }

    /**
     * 주문이 결제되지 않은 채로 남아 있는지 확인합니다.
     *
     * @param  Order  $order  주문
     * @return void 반환값 없음
     */
    private function assertNotPaid(Order $order): void
    {
        $order->refresh();

        $this->assertEquals(OrderStatusEnum::PENDING_ORDER, $order->order_status);
        $this->assertNotEquals(PaymentStatusEnum::PAID, $order->payment()->first()->payment_status);
    }

    /**
     * 카드 승인이 성공하면 승인 거래번호·승인번호·인증 거래번호로 결제를 확정한다.
     *
     * @scenario path=order, result=approved
     *
     * @effects pro_card_approval_completes_the_order_with_the_approval_tid
     *
     * @return void 반환값 없음
     */
    public function test_pro_card_approval_completes_the_order_with_the_approval_tid(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;

        Http::fake([self::APPROVE_URL => Http::response($this->approval($oid, 50000), 200)]);

        $response = $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $this->assertStringContainsString("/shop/orders/{$oid}/complete", (string) $response->headers->get('Location'));

        $payment = $order->payment()->first();

        $this->assertEquals(PaymentStatusEnum::PAID, $payment->payment_status);
        $this->assertSame('APPL-'.$oid, $payment->transaction_id);
        $this->assertSame('30001234', $payment->card_approval_number);
        $this->assertSame('AUTH-'.$oid, $payment->payment_meta['auth_tid']);
        $this->assertSame('CARD', $payment->payment_meta['pay_method']);
        $this->assertSame('20261105101112', $payment->payment_meta['auth_date']);
    }

    /**
     * 승인 요청 금액은 브라우저를 거친 콜백 값이 아니라 주문에서 계산한 값이다.
     *
     * @scenario path=order, result=approved
     *
     * @effects pro_approval_sends_the_order_amount_not_the_callback_amount
     *
     * @return void 반환값 없음
     */
    public function test_pro_approval_sends_the_order_amount_not_the_callback_amount(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;

        Http::fake([self::APPROVE_URL => Http::response($this->approval($oid, 50000), 200)]);

        $this->post(self::CALLBACK_PATH, $this->authResult($oid, 1));

        Http::assertSent(fn (HttpRequest $request) => $request->url() === self::APPROVE_URL
            && $request['P_AMT'] === '50000'
            && $request['P_AUTH_TID'] === 'AUTH-'.$oid
            && $request['P_MID'] === 'INIpayTest');
    }

    /**
     * 승인 전후 공개 훅이 PC 표준결제와 같은 자리에서 발화한다.
     *
     * @scenario path=order, result=approved
     *
     * @effects pro_approval_fires_the_authorize_hooks
     *
     * @return void 반환값 없음
     */
    public function test_pro_approval_fires_the_authorize_hooks(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;
        $fired = [];

        HookManager::addAction('sirsoft-pay_kginicis.payment.before_authorize', function ($hookOrder, $callback) use (&$fired) {
            $fired['before'] = $callback['P_AUTH_TID'];
        });
        HookManager::addAction('sirsoft-pay_kginicis.payment.after_authorize', function ($hookOrder, $pgResponse) use (&$fired) {
            $fired['after'] = $pgResponse['P_TID'];
        });

        Http::fake([self::APPROVE_URL => Http::response($this->approval($oid, 50000), 200)]);

        $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $this->assertSame(['before' => 'AUTH-'.$oid, 'after' => 'APPL-'.$oid], $fired);
    }

    /**
     * PC 인자를 읽던 공개 훅 구독자가 PRO 결제에서도 같은 키와 값 체계로 읽을 수 있다.
     *
     * @scenario path=order, result=approved
     *
     * @effects pro_authorize_hooks_keep_the_pc_keys
     *
     * @return void 반환값 없음
     */
    public function test_pro_authorize_hooks_keep_the_pc_keys(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;
        $before = [];
        $after = [];

        HookManager::addAction('sirsoft-pay_kginicis.payment.before_authorize', function ($hookOrder, $callback) use (&$before) {
            $before = $callback;
        });
        HookManager::addAction('sirsoft-pay_kginicis.payment.after_authorize', function ($hookOrder, $pgResponse) use (&$after) {
            $after = $pgResponse;
        });

        Http::fake([self::APPROVE_URL => Http::response($this->approval($oid, 50000), 200)]);

        $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $this->assertSame('0000', $before['resultCode']);
        $this->assertSame('성공', $before['resultMsg']);
        $this->assertSame('AUTH-'.$oid, $before['authToken']);
        $this->assertSame('stg', $before['idc_name']);
        $this->assertSame($oid, $before['MOID']);
        $this->assertSame('50000', $before['TotPrice']);
        $this->assertSame('AUTH-'.$oid, $before['P_AUTH_TID']);

        $this->assertSame('0000', $after['resultCode']);
        $this->assertSame('정상처리', $after['resultMsg']);
        $this->assertSame('APPL-'.$oid, $after['tid']);
        $this->assertSame($oid, $after['MOID']);
        $this->assertSame('50000', $after['TotPrice']);
        $this->assertSame('Card', $after['payMethod']);
        $this->assertSame('30001234', $after['applNum']);
        $this->assertSame('20261105101112', $after['applDate']);
        $this->assertSame('신한', $after['cardName']);
        $this->assertSame('03', $after['cardQuota']);
        $this->assertSame('APPL-'.$oid, $after['P_TID']);
    }

    /**
     * PC 키를 덧붙이는 것은 훅 인자뿐이다 — 결제 레코드에 남는 응답은 그대로다.
     *
     * @scenario path=order, result=approved
     *
     * @effects pro_authorize_hooks_keep_the_pc_keys
     *
     * @return void 반환값 없음
     */
    public function test_pro_hook_keys_do_not_reach_the_stored_payment(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;

        Http::fake([self::APPROVE_URL => Http::response($this->approval($oid, 50000), 200)]);

        $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $stored = $order->payment()->first()->payment_meta['pg_raw_response'] ?? [];

        $this->assertArrayHasKey('P_STATUS', $stored);
        $this->assertArrayNotHasKey('resultCode', $stored);
        $this->assertArrayNotHasKey('tid', $stored);
    }

    /**
     * 거절 응답을 PC 성공 코드로 옮기지 않는다 — 구독자가 `0000` 으로 성공을 판정한다.
     *
     * @scenario path=order, result=rejected
     *
     * @effects pro_authorize_hooks_keep_the_pc_keys
     *
     * @return void 반환값 없음
     */
    public function test_pro_rejection_is_not_reported_to_hooks_as_a_pc_success(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;
        $after = [];

        HookManager::addAction('sirsoft-pay_kginicis.payment.after_authorize', function ($hookOrder, $pgResponse) use (&$after) {
            $after = $pgResponse;
        });

        Http::fake([self::APPROVE_URL => Http::response('P_STATUS=01&P_RMESG=FAIL', 200)]);

        $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $this->assertSame('01', $after['resultCode']);
        $this->assertSame('FAIL', $after['resultMsg']);
    }

    /**
     * 가상계좌와 결제수단 값도 PC 구독자가 판정하는 값으로 옮긴다.
     *
     * @scenario path=order, result=vbank_issued
     *
     * @effects pro_authorize_hooks_keep_the_pc_keys
     *
     * @return void 반환값 없음
     */
    public function test_pro_vbank_and_pay_methods_use_the_pc_values(): void
    {
        $vbank = ProHookPayload::authorizeResponse([
            'P_TYPE' => 'VBANK',
            'P_VACT_NUM' => '110123456789',
            'P_VACT_NAME' => '주식회사 예시',
            'P_VACT_BANK_CODE' => '88',
            'P_VACT_BANK_NAME' => '신한은행',
            'P_VACT_DATE' => '20261108',
            'P_VACT_TIME' => '235900',
        ]);

        $this->assertSame('VBank', $vbank['payMethod']);
        $this->assertSame('110123456789', $vbank['VACT_Num']);
        $this->assertSame('주식회사 예시', $vbank['VACT_Name']);
        $this->assertSame('88', $vbank['VACT_BankCode']);
        $this->assertSame('신한은행', $vbank['vactBankName']);
        $this->assertSame('20261108', $vbank['VACT_Date']);
        $this->assertSame('235900', $vbank['VACT_Time']);

        $this->assertSame('DirectBank', ProHookPayload::authorizeResponse(['P_TYPE' => 'BANK'])['payMethod']);
        $this->assertSame('HPP', ProHookPayload::authorizeResponse(['P_TYPE' => 'HPP'])['payMethod']);
        $this->assertSame('Card', ProHookPayload::authorizeResponse(['P_TYPE' => 'card'])['payMethod']);
        $this->assertArrayNotHasKey('resultCode', ProHookPayload::authorizeResponse([]));
    }

    /**
     * 실제 PRO 가상계좌 응답은 은행을 P_FN_* 로 준다 — PC 구독자의 은행 키가 비면 안 된다.
     *
     * @scenario path=order, result=vbank_issued
     *
     * @effects pro_authorize_hooks_keep_the_pc_keys
     *
     * @return void 반환값 없음
     */
    public function test_pro_vbank_bank_comes_from_the_financial_keys(): void
    {
        $vbank = ProHookPayload::authorizeResponse([
            'P_TYPE' => 'VBANK',
            'P_FN_CD1' => '89',
            'P_FN_NM' => '케이뱅크',
            'P_RVACTNM' => '주식회사 예시',
        ]);

        $this->assertSame('89', $vbank['VACT_BankCode']);
        $this->assertSame('케이뱅크', $vbank['vactBankName']);
        $this->assertSame('주식회사 예시', $vbank['VACT_Name']);
    }

    /**
     * 카드의 P_FN_* 는 카드사다 — 가상계좌 은행 키로 옮기면 구독자가 카드 결제를 가상계좌로 읽는다.
     *
     * @scenario path=order, result=approved
     *
     * @effects pro_authorize_hooks_keep_the_pc_keys
     *
     * @return void 반환값 없음
     */
    public function test_pro_card_issuer_is_not_reported_as_a_vbank_bank(): void
    {
        $card = ProHookPayload::authorizeResponse([
            'P_TYPE' => 'CARD',
            'P_FN_CD1' => '03',
            'P_FN_NM' => '롯데카드',
        ]);

        $this->assertArrayNotHasKey('VACT_BankCode', $card);
        $this->assertArrayNotHasKey('vactBankName', $card);
    }

    /**
     * 이미 반영한 콜백이 다시 오면 PG 를 부르지 않고 성공으로 끝낸다 — 망취소가 나가면 정상 결제가 취소된다.
     *
     * @scenario path=order, result=replayed
     *
     * @effects pro_replayed_callback_calls_nothing_at_the_pg
     *
     * @return void 반환값 없음
     */
    public function test_pro_replayed_callback_calls_nothing_at_the_pg(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;

        Http::fake([self::APPROVE_URL => Http::response($this->approval($oid, 50000), 200)]);

        $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));
        Http::assertSentCount(1);

        $response = $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $this->assertStringContainsString("/shop/orders/{$oid}/complete", (string) $response->headers->get('Location'));
        Http::assertSentCount(1);
        $this->assertEquals(PaymentStatusEnum::PAID, $order->payment()->first()->payment_status);
    }

    /**
     * 락을 기다리는 동안 앞선 콜백이 결제를 확정했으면 PG 를 부르지 않는다.
     *
     * 같은 결과 폼이 두 번 제출되면 두 번째 콜백은 락 전에 읽은 낡은 주문을 들고 있다. 그대로 재승인하면 그 실패가
     * 망취소로 번져 정상 결제가 취소된다.
     *
     * @scenario path=order, result=replayed
     *
     * @effects pro_concurrent_callback_rereads_the_order_after_the_lock
     *
     * @return void 반환값 없음
     */
    public function test_pro_concurrent_callback_rereads_the_order_after_the_lock(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;
        $staleOrder = $order->fresh('payment');

        $order->update(['order_status' => OrderStatusEnum::PAYMENT_COMPLETE]);
        $order->payment()->first()->update([
            'payment_status' => PaymentStatusEnum::PAID,
            'payment_meta' => ['auth_tid' => 'AUTH-'.$oid],
        ]);

        // 락 전 첫 조회는 낡은 주문을, 락 뒤 재조회는 앞선 콜백이 확정한 주문을 돌려준다.
        $orderService = Mockery::mock(OrderProcessingService::class);
        $orderService->shouldReceive('findByOrderNumber')->with($oid)->andReturn($staleOrder, $order->fresh('payment'));
        $this->app->instance(OrderProcessingService::class, $orderService);

        Http::fake();

        $response = $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $this->assertStringContainsString("/shop/orders/{$oid}/complete", (string) $response->headers->get('Location'));
        Http::assertNothingSent();
    }

    /**
     * 다른 인증으로 이미 결제된 주문은 승인도 망취소도 보내지 않고 실패로 끝낸다.
     *
     * @scenario path=order, result=not_payable
     *
     * @effects pro_callback_for_a_paid_order_calls_nothing_at_the_pg
     *
     * @return void 반환값 없음
     */
    public function test_pro_callback_for_a_paid_order_calls_nothing_at_the_pg(): void
    {
        $order = $this->createPendingOrder(50000);
        $order->update(['order_status' => OrderStatusEnum::PAYMENT_COMPLETE]);

        Http::fake();

        $response = $this->post(self::CALLBACK_PATH, $this->authResult($order->order_number, 50000));

        $this->assertStringContainsString('error=order_not_payable', (string) $response->headers->get('Location'));
        Http::assertNothingSent();
    }

    /**
     * 승인 요청 동안 주문이 취소되면 PG 결과를 되돌리고 결제완료 화면으로 보내지 않는다.
     *
     * @scenario path=order, result=local_failure
     *
     * @effects pro_approval_is_net_cancelled_if_the_order_is_cancelled_during_approval
     *
     * @param  string  $payType  PG 승인 결과의 결제수단
     * @return void 반환값 없음
     */
    #[DataProvider('proPaymentTypesForCancellation')]
    public function test_pro_approval_is_net_cancelled_if_the_order_is_cancelled_during_approval(string $payType): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;

        Http::preventStrayRequests();
        Http::fake([
            self::APPROVE_URL => function () use ($order, $oid, $payType) {
                $order->fresh()->update(['order_status' => OrderStatusEnum::CANCELLED]);
                $order->payment()->update(['payment_status' => PaymentStatusEnum::CANCELLED]);

                return Http::response($this->approval($oid, 50000, ['P_TYPE' => $payType]), 200);
            },
            self::NET_CANCEL_URL => Http::response('P_STATUS=00', 200),
        ]);

        $response = $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $this->assertStringContainsString('error=order_not_payable', (string) $response->headers->get('Location'));
        $this->assertEquals(OrderStatusEnum::CANCELLED, $order->fresh()->order_status);
        $this->assertEquals(PaymentStatusEnum::CANCELLED, $order->payment()->first()->payment_status);
        $this->assertNull($order->payment()->first()->transaction_id);
        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $request) => $request->url() === self::NET_CANCEL_URL
            && $request['P_AUTH_TID'] === 'AUTH-'.$oid);
    }

    /**
     * 승인과 취소 경합을 확인할 PRO 결제수단을 돌려줍니다.
     *
     * @return array<string, array{string}> 승인 응답의 결제수단
     */
    public static function proPaymentTypesForCancellation(): array
    {
        return [
            '일반 카드 승인' => ['CARD'],
            '가상계좌 발급' => ['VBANK'],
        ];
    }

    /**
     * 이미 반영한 동일 거래가 취소된 경우 승인 결과 복귀에서 망취소를 중복 호출하지 않는다.
     *
     * @scenario path=order, result=local_failure
     *
     * @effects pro_approval_does_not_cancel_a_transaction_already_recorded_and_cancelled
     *
     * @return void 반환값 없음
     */
    public function test_pro_approval_does_not_cancel_a_transaction_already_recorded_and_cancelled(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;

        Http::preventStrayRequests();
        Http::fake([
            self::APPROVE_URL => function () use ($order, $oid) {
                $order->fresh()->update(['order_status' => OrderStatusEnum::CANCELLED]);
                $order->payment()->update([
                    'payment_status' => PaymentStatusEnum::CANCELLED,
                    'transaction_id' => 'APPL-'.$oid,
                ]);

                return Http::response($this->approval($oid, 50000), 200);
            },
        ]);

        $response = $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $this->assertStringContainsString('error=order_not_payable', (string) $response->headers->get('Location'));
        $this->assertEquals(OrderStatusEnum::CANCELLED, $order->fresh()->order_status);
        Http::assertSentCount(1);
    }

    /**
     * 허용 목록에 없는 IDC 코드는 PG 를 부르지 않고 거절한다.
     *
     * @scenario path=order, result=rejected
     *
     * @effects pro_callback_rejects_an_unknown_idc_without_calling_the_pg
     *
     * @return void 반환값 없음
     */
    public function test_pro_callback_rejects_an_unknown_idc_without_calling_the_pg(): void
    {
        $order = $this->createPendingOrder(50000);

        Http::fake();

        $response = $this->post(self::CALLBACK_PATH, $this->authResult($order->order_number, 50000, [
            'P_IDCNAME' => 'evil.example.com/',
        ]));

        $this->assertStringContainsString('error=req_url_invalid', (string) $response->headers->get('Location'));
        Http::assertNothingSent();
        $this->assertNotPaid($order);
    }

    /**
     * 인증 실패 콜백은 승인을 부르지 않고 실패 메시지를 전달한다.
     *
     * @scenario path=order, result=rejected
     *
     * @effects pro_failed_authentication_is_not_approved
     *
     * @return void 반환값 없음
     */
    public function test_pro_failed_authentication_is_not_approved(): void
    {
        $order = $this->createPendingOrder(50000);

        Http::fake();

        $response = $this->post(self::CALLBACK_PATH, [
            'P_STATUS' => '01',
            'P_RMESG' => '인증 실패',
            'P_OID' => $order->order_number,
        ]);

        $location = urldecode((string) $response->headers->get('Location'));

        $this->assertStringContainsString('error=01', $location);
        $this->assertStringContainsString('인증 실패', $location);
        Http::assertNothingSent();
    }

    /**
     * PG 가 승인을 거절하면 되돌릴 거래가 없으므로 망취소를 보내지 않는다.
     *
     * @scenario path=order, result=rejected
     *
     * @effects pro_rejected_approval_is_not_net_cancelled
     *
     * @return void 반환값 없음
     */
    public function test_pro_rejected_approval_is_not_net_cancelled(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;

        Http::fake([self::APPROVE_URL => Http::response('P_STATUS=01&P_RMESG=FAIL', 200)]);

        $response = $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $this->assertStringContainsString('error=01', (string) $response->headers->get('Location'));
        Http::assertSentCount(1);
        $this->assertNotPaid($order);
    }

    /**
     * 승인 응답을 받지 못하면 PG 에서 승인됐을 수 있으므로 인증 거래번호로 망취소한다.
     *
     * @scenario path=order, result=approve_unknown
     *
     * @effects pro_approval_failure_is_net_cancelled_with_the_auth_tid
     *
     * @return void 반환값 없음
     */
    public function test_pro_approval_failure_is_net_cancelled_with_the_auth_tid(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;

        Http::fake([
            self::APPROVE_URL => Http::response(null, 500),
            self::NET_CANCEL_URL => Http::response('P_STATUS=00', 200),
        ]);

        $response = $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $this->assertStringContainsString('error=approve_failed', (string) $response->headers->get('Location'));
        Http::assertSent(fn (HttpRequest $request) => $request->url() === self::NET_CANCEL_URL
            && $request['P_AUTH_TID'] === 'AUTH-'.$oid
            && $request['P_AMT'] === '50000'
            && $request['P_OID'] === $oid);
        $this->assertNotPaid($order);
    }

    /**
     * 승인액이 주문과 다르면 망취소하고 결제를 확정하지 않는다.
     *
     * @scenario path=order, result=approved_mismatch
     *
     * @effects pro_amount_mismatch_is_net_cancelled
     *
     * @return void 반환값 없음
     */
    public function test_pro_amount_mismatch_is_net_cancelled(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;

        Http::fake([
            self::APPROVE_URL => Http::response($this->approval($oid, 10000), 200),
            self::NET_CANCEL_URL => Http::response('P_STATUS=00', 200),
        ]);

        $response = $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $this->assertStringContainsString('error=amount_mismatch', (string) $response->headers->get('Location'));
        Http::assertSent(fn (HttpRequest $request) => $request->url() === self::NET_CANCEL_URL);
        Http::assertNotSent(fn (HttpRequest $request) => str_contains($request->url(), '/v2/pg/refund'));
        $this->assertNotPaid($order);
    }

    /**
     * 승인 응답의 주문번호가 콜백과 다르면 망취소하고 주문을 건드리지 않는다.
     *
     * @scenario path=order, result=approved_mismatch
     *
     * @effects pro_order_mismatch_is_net_cancelled
     *
     * @return void 반환값 없음
     */
    public function test_pro_order_mismatch_is_net_cancelled(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;

        Http::fake([
            self::APPROVE_URL => Http::response($this->approval('OTHER-ORDER', 50000), 200),
            self::NET_CANCEL_URL => Http::response('P_STATUS=00', 200),
        ]);

        $response = $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $this->assertStringContainsString('error=approve_failed', (string) $response->headers->get('Location'));
        Http::assertSent(fn (HttpRequest $request) => $request->url() === self::NET_CANCEL_URL);
        $this->assertNotPaid($order);
    }

    /**
     * 승인 거래번호 없는 성공 응답은 이후 취소가 불가능하므로 망취소하고 실패로 끝낸다.
     *
     * @scenario path=order, result=approved_mismatch
     *
     * @effects pro_approval_without_a_tid_is_net_cancelled
     *
     * @return void 반환값 없음
     */
    public function test_pro_approval_without_a_tid_is_net_cancelled(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;

        Http::fake([
            self::APPROVE_URL => Http::response($this->approval($oid, 50000, ['P_APPL_TID' => '']), 200),
            self::NET_CANCEL_URL => Http::response('P_STATUS=00', 200),
        ]);

        $response = $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $this->assertStringContainsString('error=approve_failed', (string) $response->headers->get('Location'));
        Http::assertSent(fn (HttpRequest $request) => $request->url() === self::NET_CANCEL_URL);
        $this->assertNotPaid($order);
    }

    /**
     * 승인 상태가 없는 응답은 거절이 아니라 승인 여부를 모르는 응답이므로 인증 거래번호로 망취소한다.
     *
     * @scenario path=order, result=approve_unknown
     *
     * @effects pro_approval_without_a_status_is_net_cancelled
     *
     * @param  string  $body  승인 응답 본문
     * @return void 반환값 없음
     */
    #[DataProvider('responsesWithoutAStatus')]
    public function test_pro_approval_without_a_status_is_net_cancelled(string $body): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;

        Http::fake([
            self::APPROVE_URL => Http::response($body, 200),
            self::NET_CANCEL_URL => Http::response('P_STATUS=00', 200),
        ]);

        $response = $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $this->assertStringContainsString('error=approve_failed', (string) $response->headers->get('Location'));
        Http::assertSent(fn (HttpRequest $request) => $request->url() === self::NET_CANCEL_URL
            && $request['P_AUTH_TID'] === 'AUTH-'.$oid);
        $this->assertNotPaid($order);
    }

    /**
     * 승인 상태를 읽을 수 없는 응답 본문을 돌려줍니다.
     *
     * @return array<string, array{0: string}> 응답 본문
     */
    public static function responsesWithoutAStatus(): array
    {
        return [
            '빈 본문' => [''],
            '다른 형식의 본문' => ['<html>gateway</html>'],
            '상태만 빠진 응답' => ['P_APPL_TID=TID-1&P_AMT=50000'],
        ];
    }

    /**
     * 승인 여부를 모르는데 망취소도 실패하면 운영자가 찾을 수 있는 수동 대사 로그를 남긴다.
     *
     * @scenario path=order, result=approve_unknown
     *
     * @effects pro_unresolved_approval_asks_for_manual_reconciliation
     *
     * @return void 반환값 없음
     */
    public function test_pro_unresolved_approval_asks_for_manual_reconciliation(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;
        Log::spy();

        Http::fake([
            self::APPROVE_URL => Http::response(null, 500),
            self::NET_CANCEL_URL => Http::response(null, 500),
        ]);

        $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context = []) => str_contains($message, 'manual reconciliation required')
            && ($context['P_OID'] ?? null) === $oid
            && ($context['auth_tid'] ?? null) === 'AUTH-'.$oid);
    }

    /**
     * 승인 응답에 거래번호가 없으면 브라우저가 보낸 P_TID 로 메우지 않는다.
     *
     * @scenario path=order, result=approved_mismatch
     *
     * @effects pro_approval_ignores_the_tid_sent_by_the_browser
     *
     * @return void 반환값 없음
     */
    public function test_pro_approval_ignores_the_tid_sent_by_the_browser(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;

        Http::fake([
            self::APPROVE_URL => Http::response($this->approval($oid, 50000, ['P_APPL_TID' => '']), 200),
            self::NET_CANCEL_URL => Http::response('P_STATUS=00', 200),
        ]);

        $response = $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000, ['P_TID' => 'FORGED-TID']));

        $this->assertStringContainsString('error=approve_failed', (string) $response->headers->get('Location'));
        Http::assertSent(fn (HttpRequest $request) => $request->url() === self::NET_CANCEL_URL);
        $this->assertNotPaid($order);
    }

    /**
     * 승인 뒤 로컬 처리가 실패하면 망취소하고, 망취소가 거절되면 취소 API 로 넘어간다.
     *
     * @scenario path=order, result=local_failure
     *
     * @effects pro_local_failure_falls_back_to_the_cancel_api_when_net_cancel_fails
     *
     * @return void 반환값 없음
     */
    public function test_pro_local_failure_falls_back_to_the_cancel_api_when_net_cancel_fails(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;

        $orderService = Mockery::mock(OrderProcessingService::class);
        $orderService->shouldReceive('findByOrderNumber')->with($oid)->andReturn($order);
        $orderService->shouldReceive('completePayment')->andThrow(new Exception('로컬 처리 실패'));
        $this->app->instance(OrderProcessingService::class, $orderService);

        Http::fake([
            self::APPROVE_URL => Http::response($this->approval($oid, 50000), 200),
            self::NET_CANCEL_URL => Http::response('P_STATUS=01&P_RMESG=EXPIRED', 200),
            '*' => Http::response(['resultCode' => '00'], 200),
        ]);

        $response = $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $this->assertStringContainsString('error=approve_failed', (string) $response->headers->get('Location'));
        Http::assertSent(fn (HttpRequest $request) => $request->url() === self::NET_CANCEL_URL);
        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), '/v2/pg/refund')
            && str_contains($request->body(), 'APPL-'.$oid));
    }

    /**
     * 가상계좌는 발급 정보만 저장하고 재처리 근거를 남겨 같은 콜백이 다시 승인되지 않게 한다.
     *
     * @scenario path=order, result=vbank_issued
     *
     * @effects pro_vbank_issue_stores_the_account_and_blocks_replay
     *
     * @return void 반환값 없음
     */
    public function test_pro_vbank_issue_stores_the_account_and_blocks_replay(): void
    {
        $order = $this->createPendingOrder(50000);
        $oid = $order->order_number;

        Http::fake([self::APPROVE_URL => Http::response($this->approval($oid, 50000, [
            'P_TYPE' => 'VBANK',
            'P_FN_CD1' => '04',
            'P_FN_NM' => '국민은행',
            'P_VACT_NUM' => '12345678901234',
            'P_VACT_NAME' => '주식회사',
            'P_VACT_DATE' => '20261110',
            'P_VACT_TIME' => '235900',
        ]), 200)]);

        $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        $payment = $order->payment()->first();

        $this->assertEquals(PaymentStatusEnum::WAITING_DEPOSIT, $payment->payment_status);
        $this->assertSame('APPL-'.$oid, $payment->transaction_id);
        $this->assertSame('12345678901234', $payment->vbank_number);
        $this->assertSame('국민은행', $payment->vbank_name);
        $this->assertSame('주식회사', $payment->vbank_holder);
        $this->assertSame('AUTH-'.$oid, $payment->payment_meta['auth_tid']);

        $this->post(self::CALLBACK_PATH, $this->authResult($oid, 50000));

        Http::assertSentCount(1);
    }

    /**
     * 클레임 추가결제도 PRO 승인으로 확정하고 승인 거래번호를 남긴다.
     *
     * @scenario path=claim, result=approved
     *
     * @effects pro_claim_payment_is_approved
     *
     * @return void 반환값 없음
     */
    public function test_pro_claim_payment_is_approved(): void
    {
        $payment = $this->createPendingClaimPayment();
        $number = $payment->payment_number;

        Http::fake([self::APPROVE_URL => Http::response($this->approval($number, 3000), 200)]);

        $this->post(self::CALLBACK_PATH, $this->authResult($number, 3000));

        $payment->refresh();

        $this->assertEquals(ClaimPaymentStatusEnum::PAID, $payment->payment_status);
        $this->assertSame('APPL-'.$number, $payment->transaction_id);
        Http::assertSent(fn (HttpRequest $request) => $request->url() === self::APPROVE_URL
            && $request['P_AMT'] === '3000');
    }

    /**
     * 클레임 승인액이 청구액과 다르면 망취소하고 결제 건을 확정하지 않는다.
     *
     * @scenario path=claim, result=approved_mismatch
     *
     * @effects pro_claim_amount_mismatch_is_net_cancelled
     *
     * @return void 반환값 없음
     */
    public function test_pro_claim_amount_mismatch_is_net_cancelled(): void
    {
        $payment = $this->createPendingClaimPayment();
        $number = $payment->payment_number;

        Http::fake([
            self::APPROVE_URL => Http::response($this->approval($number, 1000), 200),
            self::NET_CANCEL_URL => Http::response('P_STATUS=00', 200),
        ]);

        $this->post(self::CALLBACK_PATH, $this->authResult($number, 3000));

        Http::assertSent(fn (HttpRequest $request) => $request->url() === self::NET_CANCEL_URL
            && $request['P_OID'] === $number);
        $this->assertNotEquals(ClaimPaymentStatusEnum::PAID, $payment->refresh()->payment_status);
    }

    /**
     * 클레임 승인 응답을 받지 못하면 인증 거래번호로 망취소한다.
     *
     * @scenario path=claim, result=approve_unknown
     *
     * @effects pro_claim_approval_failure_is_net_cancelled
     *
     * @return void 반환값 없음
     */
    public function test_pro_claim_approval_failure_is_net_cancelled(): void
    {
        $payment = $this->createPendingClaimPayment();
        $number = $payment->payment_number;

        Http::fake([
            self::APPROVE_URL => Http::response(null, 500),
            self::NET_CANCEL_URL => Http::response('P_STATUS=00', 200),
        ]);

        $this->post(self::CALLBACK_PATH, $this->authResult($number, 3000));

        Http::assertSent(fn (HttpRequest $request) => $request->url() === self::NET_CANCEL_URL
            && $request['P_AUTH_TID'] === 'AUTH-'.$number);
        $this->assertNotEquals(ClaimPaymentStatusEnum::PAID, $payment->refresh()->payment_status);
    }

    /**
     * 이미 확정된 클레임 결제 건의 콜백이 다시 오면 승인도 망취소도 보내지 않는다.
     *
     * @scenario path=claim, result=replayed
     *
     * @effects pro_replayed_claim_callback_calls_nothing_at_the_pg
     *
     * @return void 반환값 없음
     */
    public function test_pro_replayed_claim_callback_calls_nothing_at_the_pg(): void
    {
        $payment = $this->createPendingClaimPayment();
        $number = $payment->payment_number;

        Http::fake([self::APPROVE_URL => Http::response($this->approval($number, 3000), 200)]);

        $this->post(self::CALLBACK_PATH, $this->authResult($number, 3000));
        Http::assertSentCount(1);

        $this->post(self::CALLBACK_PATH, $this->authResult($number, 3000));

        Http::assertSentCount(1);
        $this->assertEquals(ClaimPaymentStatusEnum::PAID, $payment->refresh()->payment_status);
    }

    /**
     * PG 가 클레임 승인을 거절하면 되돌릴 거래가 없으므로 망취소를 보내지 않는다.
     *
     * @scenario path=claim, result=rejected
     *
     * @effects pro_rejected_claim_approval_is_not_net_cancelled
     *
     * @return void 반환값 없음
     */
    public function test_pro_rejected_claim_approval_is_not_net_cancelled(): void
    {
        $payment = $this->createPendingClaimPayment();

        Http::fake([self::APPROVE_URL => Http::response('P_STATUS=01&P_RMESG=FAIL', 200)]);

        $this->post(self::CALLBACK_PATH, $this->authResult($payment->payment_number, 3000));

        Http::assertSentCount(1);
        $this->assertNotEquals(ClaimPaymentStatusEnum::PAID, $payment->refresh()->payment_status);
    }

    /**
     * 클레임 결제도 승인 상태가 없는 응답은 승인 여부를 모르는 응답으로 보고 되돌린다.
     *
     * @scenario path=claim, result=approve_unknown
     *
     * @effects pro_claim_approval_without_a_status_is_net_cancelled
     *
     * @return void 반환값 없음
     */
    public function test_pro_claim_approval_without_a_status_is_net_cancelled(): void
    {
        $payment = $this->createPendingClaimPayment();

        Http::fake([
            self::APPROVE_URL => Http::response('', 200),
            self::NET_CANCEL_URL => Http::response('P_STATUS=00', 200),
        ]);

        $this->post(self::CALLBACK_PATH, $this->authResult($payment->payment_number, 3000));

        Http::assertSent(fn (HttpRequest $request) => $request->url() === self::NET_CANCEL_URL);
        $this->assertNotEquals(ClaimPaymentStatusEnum::PAID, $payment->refresh()->payment_status);
    }

    /**
     * 클레임 결제도 되돌리지 못한 승인은 수동 처리 로그를 남긴다.
     *
     * @scenario path=claim, result=approve_unknown
     *
     * @effects pro_unresolved_approval_asks_for_manual_reconciliation
     *
     * @return void 반환값 없음
     */
    public function test_pro_unresolved_claim_approval_asks_for_manual_cancel(): void
    {
        $payment = $this->createPendingClaimPayment();
        $number = $payment->payment_number;
        Log::spy();

        Http::fake([
            self::APPROVE_URL => Http::response(null, 500),
            self::NET_CANCEL_URL => Http::response(null, 500),
        ]);

        $this->post(self::CALLBACK_PATH, $this->authResult($number, 3000));

        Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context = []) => str_contains($message, 'MANUAL CANCEL REQUIRED')
            && ($context['payment_number'] ?? null) === $number
            && ($context['auth_tid'] ?? null) === 'AUTH-'.$number);
    }

    /**
     * 클레임 결제는 입금 대기 수단을 받지 않으므로 가상계좌 승인은 되돌린다.
     *
     * @scenario path=claim, result=vbank_issued
     *
     * @effects pro_claim_vbank_approval_is_net_cancelled
     *
     * @return void 반환값 없음
     */
    public function test_pro_claim_vbank_approval_is_net_cancelled(): void
    {
        $payment = $this->createPendingClaimPayment();
        $number = $payment->payment_number;

        Http::fake([
            self::APPROVE_URL => Http::response($this->approval($number, 3000, ['P_TYPE' => 'VBANK']), 200),
            self::NET_CANCEL_URL => Http::response('P_STATUS=00', 200),
        ]);

        $this->post(self::CALLBACK_PATH, $this->authResult($number, 3000));

        Http::assertSent(fn (HttpRequest $request) => $request->url() === self::NET_CANCEL_URL);
        $this->assertNotEquals(ClaimPaymentStatusEnum::PAID, $payment->refresh()->payment_status);
    }
}
