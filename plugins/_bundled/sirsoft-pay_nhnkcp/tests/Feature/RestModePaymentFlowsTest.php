<?php

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Feature;

use App\Extension\HookListenerRegistrar;
use App\Models\User;
use App\Services\PluginSettingsService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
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
use Modules\Sirsoft\Ecommerce\Models\Order;
use PHPUnit\Framework\Attributes\Group;
use Plugins\Sirsoft\PayNhnkcp\Listeners\ClaimPaymentApproveListener;
use Plugins\Sirsoft\PayNhnkcp\Listeners\ClaimPaymentRefundListener;
use Plugins\Sirsoft\PayNhnkcp\Listeners\PaymentRefundListener;
use Plugins\Sirsoft\PayNhnkcp\Services\KcpCredentialService;
use Plugins\Sirsoft\PayNhnkcp\Services\KcpSoapService;
use Plugins\Sirsoft\PayNhnkcp\Services\NhnKcpApiService;
use Plugins\Sirsoft\PayNhnkcp\Services\RestKcpTransport;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;

/**
 * 통신 방식이 REST 일 때 주문 승인·자동취소·부분취소·가상계좌 사용중지·클레임 승인·에스크로 배송등록이
 * 호출부(콜백 컨트롤러·환불 리스너·클레임 리스너·관리자 컨트롤러)부터 KCP REST API 까지 이어지는지 검증한다.
 *
 * 다른 기능 테스트는 NhnKcpApiService 를 목으로 바꿔 끼워 통신 방식과 무관하다(기존 방식 몫). 여기서는 실제 서비스와
 * RestKcpTransport 를 쓰고 KCP 서버만 Http::fake 로 대신한다 — 기존 방식으로 새면 HTTP 요청이 0건이라 실패한다.
 *
 * 시나리오 매니페스트: `tests/scenarios/kcp-rest-mode-flows.yaml`
 */
#[Group('payment')]
class RestModePaymentFlowsTest extends PluginTestCase
{
    private const APPROVE_URL = 'https://stg-spl.kcp.co.kr/gw/enc/v1/payment';

    private const MODIFY_URL = 'https://stg-spl.kcp.co.kr/gw/mod/v1/cancel';

    private const CALLBACK_URL = '/plugins/sirsoft-pay_nhnkcp/payment/callback';

    private const TNO = '26110400000001';

    /**
     * REST 모드 설정(임시 인증 자료)을 바인딩하고, 통신 객체를 새 설정으로 다시 만들게 한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $settings = $this->createMock(PluginSettingsService::class);
        $settings->method('get')->willReturn([
            'api_mode' => 'rest',
            'is_test_mode' => true,
            'test_site_cd' => 'T0000',
            'test_site_key' => '',
            'escrow_test_site_cd' => 'T0007',
            'live_site_cd' => '',
            'live_site_key' => '',
            'redirect_success_url' => '/shop/orders/{orderId}/complete',
            'redirect_fail_url' => '/shop/checkout',
        ]);
        $this->app->instance(PluginSettingsService::class, $settings);

        foreach ([NhnKcpApiService::class, KcpSoapService::class, RestKcpTransport::class, KcpCredentialService::class] as $service) {
            $this->app->forgetInstance($service);
        }
    }

    /**
     * 결제대기 카드 주문을 만든다.
     *
     * @param  int  $amount  청구액
     * @return Order 주문
     */
    private function pendingCardOrder(int $amount): Order
    {
        $order = OrderFactory::new()->create([
            'user_id' => User::factory()->create()->id,
            'order_number' => 'ORD-REST-'.random_int(10000, 99999),
            'order_status' => OrderStatusEnum::PENDING_ORDER,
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
            'total_tax_amount' => $amount,
            'total_vat_amount' => (int) round($amount * 10 / 110),
            'total_tax_free_amount' => 0,
            'currency' => 'KRW',
            'currency_snapshot' => [
                'base_currency' => 'KRW',
                'order_currency' => 'KRW',
                'base_unit' => 1,
                'exchange_rates' => ['KRW' => ['rate' => 1, 'rounding_unit' => '1', 'rounding_method' => 'round', 'decimal_places' => 0, 'base_unit' => 1]],
            ],
        ]);

        OrderPaymentFactory::new()->create([
            'order_id' => $order->id,
            'payment_status' => PaymentStatusEnum::READY,
            'payment_method' => PaymentMethodEnum::CARD,
            'pg_provider' => 'nhnkcp',
            'paid_amount_local' => 0,
            'paid_at' => null,
            'transaction_id' => null,
        ]);

        return $order;
    }

    /**
     * KCP 결제완료(또는 취소된 미입금 가상계좌) 주문을 만든다.
     *
     * @param  array<string, mixed>  $paymentOverrides  결제행 덮어쓰기
     * @param  array<string, mixed>  $orderOverrides  주문 덮어쓰기
     * @return Order 주문
     */
    private function settledOrder(array $paymentOverrides = [], array $orderOverrides = []): Order
    {
        $order = OrderFactory::new()->create(array_merge([
            'user_id' => User::factory()->create()->id,
            'order_number' => 'ORD-REST-'.random_int(10000, 99999),
            'order_status' => OrderStatusEnum::PAYMENT_COMPLETE,
            'currency' => 'KRW',
            'total_amount' => 30000,
            'total_paid_amount' => 30000,
            'total_tax_amount' => 30000,
            'total_vat_amount' => 2727,
            'total_tax_free_amount' => 0,
        ], $orderOverrides));

        OrderPaymentFactory::new()->create(array_merge([
            'order_id' => $order->id,
            'payment_status' => PaymentStatusEnum::PAID,
            'payment_method' => PaymentMethodEnum::CARD,
            'pg_provider' => 'nhnkcp',
            'transaction_id' => self::TNO,
            'paid_amount_local' => 30000,
            'paid_amount_base' => 30000,
            'cancelled_amount' => 0,
            'currency' => 'KRW',
            'is_escrow' => false,
            'vbank_number' => null,
            'paid_at' => now(),
            'payment_meta' => ['site_cd' => 'T0000', 'is_test_mode' => true],
        ], $paymentOverrides));

        return $order->fresh(['payment']);
    }

    /**
     * 결제창 콜백 파라미터 (PC 카드 — 결제창이 돌려준 tran_cd 포함).
     *
     * @param  string  $orderNumber  주문번호
     * @return array<string, string> 콜백 파라미터
     */
    private function callbackParams(string $orderNumber): array
    {
        return [
            'res_cd' => '0000',
            'res_msg' => '정상처리',
            'ordr_idxx' => $orderNumber,
            'enc_data' => base64_encode('encrypted_payment_data'),
            'enc_info' => base64_encode('encrypted_info'),
            'tran_cd' => '00100000',
            'use_pay_method' => 'CARD',
        ];
    }

    /**
     * 주문 승인은 REST 승인 API 로 저장 결제수단(PACA)·결제창 tran_cd·청구액을 보내고, 응답 금액으로 결제완료를 확정한다.
     *
     * @scenario flow=order_approval
     *
     * @effects rest_flow_order_approval_confirms_through_rest
     *
     * @return void 반환값 없음
     */
    public function test_order_approval_goes_to_rest_and_confirms_the_order(): void
    {
        $order = $this->pendingCardOrder(50000);
        Http::fake([self::APPROVE_URL => Http::response([
            'res_cd' => '0000', 'res_msg' => '정상처리', 'tno' => self::TNO, 'amount' => 50000, 'pay_method' => 'PACA',
            'app_no' => 'APP-REST-1', 'card_name' => '신한카드', 'quota' => '00', 'app_time' => now()->format('YmdHis'),
        ])]);

        $response = $this->post(self::CALLBACK_URL, $this->callbackParams($order->order_number));

        $response->assertRedirect("/shop/orders/{$order->order_number}/complete");
        Http::assertSent(fn (Request $request) => $request->url() === self::APPROVE_URL
            && $request['pay_type'] === 'PACA'
            && $request['tran_cd'] === '00100000'
            && $request['ordr_mony'] === '50000');
        Http::assertSentCount(1);

        $payment = $order->fresh()->payment;
        $this->assertSame(PaymentStatusEnum::PAID, $payment->payment_status);
        $this->assertSame(self::TNO, $payment->transaction_id);
        $this->assertEquals(50000, (int) $payment->paid_amount_local);
    }

    /**
     * 승인 응답 금액이 청구액과 다르면 기존 방식과 같이 승인분을 취소한다 — 그 취소도 REST 전체취소(STSC)로 간다.
     *
     * @scenario flow=order_approval_amount_mismatch
     *
     * @effects rest_flow_amount_mismatch_cancels_through_rest
     *
     * @return void 반환값 없음
     */
    public function test_approval_amount_mismatch_cancels_the_approval_through_rest(): void
    {
        $order = $this->pendingCardOrder(50000);
        Http::fake([
            self::APPROVE_URL => Http::response(['res_cd' => '0000', 'tno' => self::TNO, 'amount' => 40000, 'pay_method' => 'PACA']),
            self::MODIFY_URL => Http::response(['res_cd' => '0000', 'tno' => self::TNO]),
        ]);

        $this->post(self::CALLBACK_URL, $this->callbackParams($order->order_number));

        Http::assertSent(fn (Request $request) => $request->url() === self::MODIFY_URL
            && $request['tno'] === self::TNO
            && $request['mod_type'] === 'STSC');
        $this->assertNotEquals(PaymentStatusEnum::PAID, $order->fresh()->payment->payment_status);
    }

    /**
     * 복합과세 주문의 부분환불은 REST 부분취소(STPC)로 취소 가능액·과세 분리를 싣고, 응답 금액이 맞으면 성공이다.
     *
     * @scenario flow=partial_refund
     *
     * @effects rest_flow_partial_refund_sends_stpc_with_tax_split
     *
     * @return void 반환값 없음
     */
    public function test_partial_refund_sends_stpc_with_the_tax_split(): void
    {
        $order = $this->settledOrder([], ['total_tax_amount' => 20000, 'total_vat_amount' => 1818, 'total_tax_free_amount' => 10000]);
        Http::fake([self::MODIFY_URL => Http::response([
            'res_cd' => '0000', 'tno' => self::TNO, 'mod_mny' => '15000', 'rem_mny' => '15000', 'mod_pcan_seq_no' => '26110400000002',
        ])]);

        $result = app(PaymentRefundListener::class)->processRefund(['success' => false], $order, $order->payment, 15000.0, '부분');

        $this->assertTrue($result['success']);
        Http::assertSent(fn (Request $request) => $request['mod_type'] === 'STPC'
            && $request['mod_mny'] === '15000'
            && $request['rem_mny'] === '30000'
            && $request['tax_flag'] === 'TG03'
            && $request['mod_free_mny'] === '5000');
    }

    /**
     * 입금 전에 취소된 가상계좌는 REST 전체취소(STSC)로 사용중지하고, 요청 IP 를 싣는다.
     *
     * @scenario flow=close_unpaid_vbank
     *
     * @effects rest_flow_unpaid_vbank_is_closed_through_rest
     *
     * @return void 반환값 없음
     */
    public function test_unpaid_vbank_is_closed_through_rest(): void
    {
        $order = $this->settledOrder([
            'payment_status' => PaymentStatusEnum::CANCELLED,
            'payment_method' => PaymentMethodEnum::VBANK,
            'paid_at' => null,
            'paid_amount_local' => 0,
            'vbank_number' => 'T1234567890',
        ], ['order_status' => OrderStatusEnum::CANCELLED, 'total_paid_amount' => 0]);
        Http::fake([self::MODIFY_URL => Http::response(['res_cd' => '0000', 'tno' => self::TNO])]);

        $result = app(PaymentRefundListener::class)->closeVbank(['handled' => false, 'success' => false], $order, $order->payment, 30000);

        $this->assertTrue($result['handled']);
        $this->assertTrue($result['success']);
        Http::assertSent(fn (Request $request) => $request->url() === self::MODIFY_URL
            && $request['mod_type'] === 'STSC'
            && filter_var($request['mod_ip'], FILTER_VALIDATE_IP) !== false);
    }

    /**
     * 클레임 추가결제 승인도 REST 승인 API 로 클레임 결제 건의 결제수단·tran_cd 를 싣고 결제 건을 확정한다.
     *
     * @scenario flow=claim_approval
     *
     * @effects rest_flow_claim_approval_confirms_through_rest
     *
     * @return void 반환값 없음
     */
    public function test_claim_payment_approval_goes_to_rest(): void
    {
        HookListenerRegistrar::clear();
        HookListenerRegistrar::register(ClaimPaymentApproveListener::class, 'sirsoft-pay_nhnkcp');

        $order = OrderFactory::new()->create([
            'user_id' => User::factory()->create()->id,
            'order_number' => 'ORD-REST-CLAIM-'.random_int(10000, 99999),
            'currency' => 'KRW',
            'currency_snapshot' => [
                'base_currency' => 'KRW',
                'order_currency' => 'KRW',
                'exchange_rates' => ['KRW' => ['rate' => 1.0, 'decimal_places' => 0, 'rounding_unit' => '1', 'rounding_method' => 'round']],
            ],
        ]);
        $return = OrderReturnFactory::new()->create([
            'order_id' => $order->id,
            'return_number' => 'RT-REST-'.random_int(10000, 99999),
            'return_status' => ReturnStatusEnum::PAYMENT_PENDING,
            'charge_method' => ClaimChargeMethodEnum::PAY_ON_REQUEST,
            'total_charge_amount' => 3000,
        ]);
        $payment = ClaimPaymentFactory::new()->create([
            'payable_type' => ClaimTypeEnum::RETURN->value,
            'payable_id' => $return->id,
            'order_id' => $order->id,
            'payment_number' => 'CP-REST-'.random_int(10000, 99999),
            'pg_provider' => 'nhnkcp',
            'payment_method' => 'card',
            'payment_status' => ClaimPaymentStatusEnum::PENDING,
            'amount' => 3000,
        ]);
        Http::fake([self::APPROVE_URL => Http::response(['res_cd' => '0000', 'tno' => self::TNO, 'amount' => 3000, 'pay_method' => 'PACA'])]);

        $this->post(self::CALLBACK_URL, [
            'res_cd' => '0000',
            'enc_data' => 'enc-data',
            'enc_info' => 'enc-info',
            'ordr_idxx' => $payment->payment_number,
            'tran_cd' => '00100000',
            'good_mny' => 3000,
        ]);

        Http::assertSent(fn (Request $request) => $request->url() === self::APPROVE_URL
            && $request['pay_type'] === 'PACA'
            && $request['tran_cd'] === '00100000'
            && $request['ordr_mony'] === '3000');
        $fresh = $payment->fresh();
        $this->assertSame(ClaimPaymentStatusEnum::PAID, $fresh->payment_status);
        $this->assertSame(self::TNO, $fresh->transaction_id);
    }

    /**
     * 관리자 에스크로 배송등록은 REST 상태변경(STE1)으로 에스크로 사이트 코드·운송장·요청 IP 를 싣는다.
     *
     * @scenario flow=escrow_delivery
     *
     * @effects rest_flow_escrow_delivery_registers_through_rest
     *
     * @return void 반환값 없음
     */
    public function test_escrow_delivery_registers_through_rest(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.orders.update']);
        $order = $this->settledOrder(['is_escrow' => true, 'payment_meta' => ['site_cd' => 'T0000', 'is_test_mode' => true, 'escw_yn' => 'Y']]);
        Http::fake([self::MODIFY_URL => Http::response(['res_cd' => '0000', 'res_msg' => '정상처리'])]);

        $response = $this->actingAs($admin)
            ->withHeaders(['Accept-Language' => 'ko'])
            ->postJson("/api/plugins/sirsoft-pay_nhnkcp/admin/orders/{$order->order_number}/escrow-delivery", [
                'deli_numb' => '1234567890',
                'deli_corp' => '04',
            ]);

        $response->assertOk()->assertJsonPath('success', true);
        Http::assertSent(fn (Request $request) => $request->url() === self::MODIFY_URL
            && $request['site_cd'] === 'T0007'
            && $request['mod_type'] === 'STE1'
            && $request['deli_numb'] === '1234567890'
            && filter_var($request['mod_ip'], FILTER_VALIDATE_IP) !== false);
    }

    /**
     * 배송 전 에스크로 환불은 일반 전체취소(STSC)가 아니라 상태변경 즉시취소(STE2)로 보낸다 — 승인 상점 코드(T0007)로 서명한다.
     *
     * @scenario flow=escrow_refund
     *
     * @effects rest_flow_escrow_refund_before_delivery_sends_ste2
     *
     * @return void 반환값 없음
     */
    public function test_escrow_refund_before_delivery_sends_ste2(): void
    {
        $order = $this->settledOrder([
            'payment_method' => PaymentMethodEnum::BANK,
            'is_escrow' => true,
            'payment_meta' => ['site_cd' => 'T0007', 'is_test_mode' => true, 'escw_yn' => 'Y'],
        ]);
        Http::fake([self::MODIFY_URL => Http::response(['res_cd' => '0000', 'res_msg' => '정상처리', 'tno' => self::TNO])]);

        $result = app(PaymentRefundListener::class)->processRefund(['success' => false], $order, $order->payment, 30000.0, '단순변심');

        $this->assertTrue($result['success']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['mod_type'] === 'STE2'
            && $request['site_cd'] === 'T0007'
            && $request['tno'] === self::TNO
            && $request['mod_desc'] === '단순변심');
    }

    /**
     * 배송 등록(STE1) 뒤 에스크로 환불은 정산보류(STE3) 뒤 취소(STE4)로 보낸다. 다시 시도해 정산보류가 거절돼도 취소 결과로 판정한다.
     *
     * @scenario flow=escrow_refund
     *
     * @effects rest_flow_escrow_refund_after_delivery_holds_then_cancels
     *
     * @return void 반환값 없음
     */
    public function test_escrow_refund_after_delivery_holds_then_cancels(): void
    {
        $order = $this->settledOrder([
            'payment_method' => PaymentMethodEnum::BANK,
            'is_escrow' => true,
            'payment_meta' => [
                'site_cd' => 'T0007', 'is_test_mode' => true, 'escw_yn' => 'Y',
                'escrow_delivery' => ['registered_at' => '2026-12-19 10:00:00', 'deli_numb' => '1234', 'deli_corp' => '04'],
            ],
        ]);
        Http::fakeSequence(self::MODIFY_URL)
            ->push(['res_cd' => '8XXX', 'res_msg' => '이미 정산보류된 거래'])
            ->push(['res_cd' => '0000', 'res_msg' => '정상처리', 'tno' => self::TNO]);

        $result = app(PaymentRefundListener::class)->processRefund(['success' => false], $order, $order->payment, 30000.0, '반품');

        $this->assertTrue($result['success']);
        $sent = collect(Http::recorded())->map(fn ($pair) => $pair[0]['mod_type'])->all();
        $this->assertSame(['STE3', 'STE4'], $sent);
    }

    /**
     * 에스크로로 승인된 클레임 추가결제 환불도 상태변경 즉시취소(STE2)로 보낸다.
     *
     * @scenario flow=escrow_refund
     *
     * @effects rest_flow_escrow_claim_refund_sends_ste2
     *
     * @return void 반환값 없음
     */
    public function test_escrow_claim_payment_refund_sends_ste2(): void
    {
        $payment = ClaimPaymentFactory::new()->create([
            'pg_provider' => 'nhnkcp',
            'payment_status' => ClaimPaymentStatusEnum::PAID,
            'transaction_id' => self::TNO,
            'amount' => 3000,
            'paid_at' => now(),
            'raw_response' => ['site_cd' => 'T0007', 'is_test_mode' => true, 'escw_yn' => 'Y'],
        ]);
        Http::fake([self::MODIFY_URL => Http::response(['res_cd' => '0000', 'res_msg' => '정상처리', 'tno' => self::TNO])]);

        $result = app(ClaimPaymentRefundListener::class)
            ->processRefund(['success' => false, 'handled' => false], $payment, 3000.0, null, 'g7-claimpay-1-0-3000');

        $this->assertTrue($result['success'], (string) ($result['error_message'] ?? ''));
        Http::assertSent(fn (Request $request) => $request['mod_type'] === 'STE2' && $request['site_cd'] === 'T0007');
    }
}
