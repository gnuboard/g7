<?php

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Feature;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderPaymentFactory;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderRefund;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\KcpResultUnknownException;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\NhnKcpApiException;
use Plugins\Sirsoft\PayNhnkcp\Listeners\PaymentRefundListener;
use Plugins\Sirsoft\PayNhnkcp\Services\NhnKcpApiService;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;

/**
 * NHN KCP 취소 요청을 공개 사양에 맞춘다
 *
 * - P-D7: 부분취소를 거절당할 결제(에스크로, 달이 바뀐 휴대폰, 입금된 가상계좌)는 접수 단계에서 먼저 알린다.
 * - P-D8: 복합과세(TG03)로 승인된 결제의 부분취소는 과세·부가세·비과세 취소 금액을 함께 보낸다(합 = 취소 금액).
 * - P-D9: 입금된 가상계좌 환불은 플러그인이 보내던 계좌 필드가 공개 사양 어디와도 맞지 않아, 결제사로 보내지 않고 계좌 환불로 안내한다.
 * - P-D11: 부분취소 응답의 `tno` 는 원거래 번호다 — 회차는 `mod_pcan_seq_no`(부분취소 일련번호)로 구분한다.
 *
 * 시나리오 매니페스트: `tests/scenarios/refund-spec-conformance.yaml`
 */
class RefundSpecConformanceTest extends PluginTestCase
{
    /**
     * KCP 결제완료 주문을 만듭니다.
     *
     * @param  array<string, mixed>  $paymentOverrides  결제행 덮어쓰기
     * @param  array<string, mixed>  $orderOverrides  주문 덮어쓰기
     * @return Order 주문
     */
    private function paidOrder(array $paymentOverrides = [], array $orderOverrides = []): Order
    {
        $order = OrderFactory::new()->create(array_merge([
            'user_id' => User::factory()->create()->id,
            'order_number' => 'ORD-KCPC8-'.random_int(10000, 99999),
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
            'payment_method' => 'card',
            'pg_provider' => 'nhnkcp',
            'transaction_id' => '2099123'.str_pad((string) $order->id, 7, '0', STR_PAD_LEFT),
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
     * 에스크로·지난달 휴대폰·입금된 가상계좌는 부분취소를 지원하지 않고, 카드·이번 달 휴대폰은 지원한다.
     *
     * @scenario method=escrow
     *
     * @effects partial_cancel_support_follows_kcp_constraints
     *
     * @return void 반환값 없음
     */
    public function test_partial_cancel_support_follows_kcp_constraints(): void
    {
        $listener = app(PaymentRefundListener::class);

        $this->assertTrue($listener->supportsPartialCancel(true, $this->paidOrder()->payment));
        $this->assertFalse($listener->supportsPartialCancel(true, $this->paidOrder(['is_escrow' => true])->payment), '에스크로 부분취소는 막는다');
        $this->assertFalse($listener->supportsPartialCancel(true, $this->paidOrder(['payment_method' => 'phone', 'paid_at' => now('Asia/Seoul')->subMonthNoOverflow()->startOfMonth()->addDays(2)])->payment), '당월 거래만 취소된다');
        $this->assertTrue($listener->supportsPartialCancel(true, $this->paidOrder(['payment_method' => 'phone', 'paid_at' => now()])->payment));
        $this->assertFalse($listener->supportsPartialCancel(true, $this->paidOrder(['payment_method' => 'vbank', 'vbank_number' => '1234567890'])->payment), '입금된 가상계좌는 자동 환불하지 않는다');
        $this->assertTrue($listener->supportsPartialCancel(true, $this->paidOrder(['pg_provider' => 'other_pg', 'is_escrow' => true])->payment), '다른 PG 결제는 판정하지 않는다');
        $this->assertFalse($listener->supportsPartialCancel(false, $this->paidOrder()->payment));
    }

    /**
     * 복합과세 주문(비과세 10,000 · 과세 20,000 중 부가세 1,818)을 15,000 부분취소하면
     * 비과세 5,000 · 과세 공급가 9,091 · 부가세 909 를 함께 보낸다(합 15,000).
     *
     * @scenario method=card
     *
     * @effects tg03_partial_cancel_sends_tax_split
     *
     * @return void 반환값 없음
     */
    public function test_tg03_partial_cancel_sends_tax_split(): void
    {
        $order = $this->paidOrder([], ['total_tax_amount' => 20000, 'total_vat_amount' => 1818, 'total_tax_free_amount' => 10000]);
        $api = $this->createMock(NhnKcpApiService::class);
        $api->expects($this->once())->method('cancelPayment')
            ->with($this->anything(), $this->anything(), 15000, $this->anything(), true, 30000, null, [
                'tax_flag' => 'TG03',
                'mod_tax_mny' => '9091',
                'mod_vat_mny' => '909',
                'mod_free_mny' => '5000',
            ])
            ->willReturn(['res_cd' => '0000', 'tno' => $order->payment->transaction_id]);
        $this->app->instance(NhnKcpApiService::class, $api);

        $result = app(PaymentRefundListener::class)->processRefund(['success' => false], $order, $order->payment, 15000.0, '부분');

        $this->assertTrue($result['success']);
    }

    /**
     * 영세 금액은 승인 때처럼 비과세로 나눈다 — 과세 30,000 중 영세 10,000·부가세 1,818 을 15,000 부분취소하면
     * 비과세 5,000 · 과세 공급가 9,091 · 부가세 909 (이커머스 1.3.3).
     *
     * @scenario method=card
     *
     * @effects tg03_partial_cancel_sends_tax_split
     *
     * @return void 반환값 없음
     */
    public function test_tg03_partial_cancel_treats_zero_rated_as_free(): void
    {
        $order = $this->paidOrder([], ['total_tax_amount' => 30000, 'total_zero_rated_amount' => 10000, 'total_vat_amount' => 1818, 'total_tax_free_amount' => 0]);
        $api = $this->createMock(NhnKcpApiService::class);
        $api->expects($this->once())->method('cancelPayment')
            ->with($this->anything(), $this->anything(), 15000, $this->anything(), true, 30000, null, [
                'tax_flag' => 'TG03',
                'mod_tax_mny' => '9091',
                'mod_vat_mny' => '909',
                'mod_free_mny' => '5000',
            ])
            ->willReturn(['res_cd' => '0000', 'tno' => $order->payment->transaction_id]);
        $this->app->instance(NhnKcpApiService::class, $api);

        $result = app(PaymentRefundListener::class)->processRefund(['success' => false], $order, $order->payment, 15000.0, '부분');

        $this->assertTrue($result['success']);
    }

    /**
     * 영세만 든 주문(과세 30,000 전부 영세·부가세 0)을 15,000 부분취소하면 전부 비과세로 보낸다 —
     * 공급가 0 · 부가세 0 · 비과세 15,000 (이커머스 1.3.3).
     *
     * 승인 때 전액을 비과세로 넘겼으므로(TG03) 취소도 같은 분류여야 한다. 영세를 과세로 보면 비과세 몫이 0 이라
     * 과세 분리를 싣지 않아, KCP 가 15,000 을 과세 취소로 받아 승인 비과세 잔액과 어긋난다.
     *
     * @scenario method=card
     *
     * @effects tg03_partial_cancel_sends_tax_split
     *
     * @return void 반환값 없음
     */
    public function test_tg03_partial_cancel_of_zero_rated_only_order_is_all_free(): void
    {
        $order = $this->paidOrder([], ['total_tax_amount' => 30000, 'total_zero_rated_amount' => 30000, 'total_vat_amount' => 0, 'total_tax_free_amount' => 0]);
        $api = $this->createMock(NhnKcpApiService::class);
        $api->expects($this->once())->method('cancelPayment')
            ->with($this->anything(), $this->anything(), 15000, $this->anything(), true, 30000, null, [
                'tax_flag' => 'TG03',
                'mod_tax_mny' => '0',
                'mod_vat_mny' => '0',
                'mod_free_mny' => '15000',
            ])
            ->willReturn(['res_cd' => '0000', 'tno' => $order->payment->transaction_id]);
        $this->app->instance(NhnKcpApiService::class, $api);

        $result = app(PaymentRefundListener::class)->processRefund(['success' => false], $order, $order->payment, 15000.0, '부분');

        $this->assertTrue($result['success']);
    }

    /**
     * 복합과세 주문에서 과세 상품만 취소하면 그 상품의 과세 금액을 보낸다 — 주문 비율로 나누지 않는다.
     *
     * 이커머스는 세금 컬럼을 잔여값으로 줄인 뒤 주문을 다시 읽어 환불 훅을 부른다. 잔여값으로 나누면 과세 1,000 취소가
     * 비과세 1,000 으로 나갔다(KCP 실측 주문 118, 2026-11-04).
     *
     * @scenario method=card
     *
     * @effects tg03_partial_cancel_follows_cancelled_items
     *
     * @return void 반환값 없음
     */
    public function test_tg03_partial_cancel_of_taxable_item_sends_its_tax(): void
    {
        $order = $this->paidOrder(
            ['paid_amount_local' => 16000, 'paid_amount_base' => 16000, 'cancelled_amount' => 1000],
            ['total_tax_amount' => 0, 'total_vat_amount' => 0, 'total_tax_free_amount' => 15000],
        );
        $refund = $this->refundOf($order, ['tax' => 1000, 'vat' => 91, 'free' => 15000], ['tax' => 0, 'vat' => 0, 'free' => 15000]);

        $this->assertSplitSent($order, $refund, 1000, 16000, ['909', '91', '0']);
    }

    /**
     * 복합과세 주문에서 면세 상품만 취소하면 과세만 남아도 비과세 금액을 보낸다.
     *
     * @scenario method=card
     *
     * @effects tg03_partial_cancel_follows_cancelled_items
     *
     * @return void 반환값 없음
     */
    public function test_tg03_partial_cancel_of_free_item_sends_free_amount(): void
    {
        $order = $this->paidOrder(
            ['paid_amount_local' => 16000, 'paid_amount_base' => 16000, 'cancelled_amount' => 15000],
            ['total_tax_amount' => 1000, 'total_vat_amount' => 91, 'total_tax_free_amount' => 0],
        );
        $refund = $this->refundOf($order, ['tax' => 1000, 'vat' => 91, 'free' => 15000], ['tax' => 1000, 'vat' => 91, 'free' => 0]);

        $this->assertSplitSent($order, $refund, 15000, 16000, ['0', '0', '15000']);
    }

    /**
     * 교환 차액 환불이 먼저 있어도 복합과세 판정은 세금 값을 담은 환불 기록으로 한다 — 교환 차액 환불 기록은 세금 값을
     * 싣지 않아, 그것을 첫 기록으로 읽으면 면세분이 0 으로 보여 과세 분리 없이 나갔다.
     *
     * @scenario method=card
     *
     * @effects tg03_partial_cancel_follows_cancelled_items
     *
     * @return void 반환값 없음
     */
    public function test_tg03_kept_when_exchange_difference_refund_came_first(): void
    {
        $order = $this->paidOrder(
            ['paid_amount_local' => 16000, 'paid_amount_base' => 16000, 'cancelled_amount' => 15500],
            ['total_tax_amount' => 1000, 'total_vat_amount' => 91, 'total_tax_free_amount' => 0],
        );
        $this->exchangeDifferenceRefundOf($order, 500);
        $refund = $this->refundOf($order, ['tax' => 1000, 'vat' => 91, 'free' => 15000], ['tax' => 1000, 'vat' => 91, 'free' => 0]);

        $this->assertSplitSent($order, $refund, 15000, 15500, ['0', '0', '15000']);
    }

    /**
     * 승인 때 남긴 과세 구분(payment_meta.kcp_mixed_tax)이 있으면 환불 기록보다 그 값을 따른다.
     *
     * @scenario method=card
     *
     * @effects tg03_partial_cancel_follows_cancelled_items
     *
     * @return void 반환값 없음
     */
    public function test_recorded_approval_tax_flag_decides_tg03(): void
    {
        $meta = ['site_cd' => 'T0000', 'is_test_mode' => true, 'kcp_mixed_tax' => true];
        $order = $this->paidOrder(
            ['paid_amount_local' => 16000, 'paid_amount_base' => 16000, 'cancelled_amount' => 1000, 'payment_meta' => $meta],
            ['total_tax_amount' => 0, 'total_vat_amount' => 0, 'total_tax_free_amount' => 15000],
        );
        $this->exchangeDifferenceRefundOf($order, 0);
        $refund = $this->refundOf($order, ['tax' => 1000, 'vat' => 91, 'free' => 0], ['tax' => 0, 'vat' => 0, 'free' => 0]);

        $this->assertSplitSent($order, $refund, 1000, 16000, ['909', '91', '0']);

        $order = $this->paidOrder(
            ['cancelled_amount' => 10000, 'payment_meta' => ['site_cd' => 'T0000', 'is_test_mode' => true, 'kcp_mixed_tax' => false]],
            ['total_tax_amount' => 20000, 'total_vat_amount' => 1818],
        );
        $refund = $this->refundOf($order, ['tax' => 20000, 'vat' => 1818, 'free' => 10000], ['tax' => 20000, 'vat' => 1818, 'free' => 0]);

        $api = $this->createMock(NhnKcpApiService::class);
        $api->expects($this->once())->method('cancelPayment')
            ->with($this->anything(), $this->anything(), 10000, $this->anything(), true, 30000, null, [])
            ->willReturn(['res_cd' => '0000', 'tno' => 'TNO']);
        $this->app->instance(NhnKcpApiService::class, $api);

        app(PaymentRefundListener::class)->processRefund(['success' => false], $order, $order->payment, 10000.0, '부분', $refund);
    }

    /**
     * 면세분을 먼저 취소한 결제의 다음 회차도 TG03 으로 보낸다 — 승인 때 분류는 첫 환불의 취소 전 값이 정한다.
     *
     * @scenario method=card
     *
     * @effects tg03_partial_cancel_follows_cancelled_items
     *
     * @return void 반환값 없음
     */
    public function test_tg03_stays_for_later_round_after_free_part_is_gone(): void
    {
        $order = $this->paidOrder(
            ['paid_amount_local' => 16000, 'paid_amount_base' => 16000, 'cancelled_amount' => 16000],
            ['total_tax_amount' => 0, 'total_vat_amount' => 0, 'total_tax_free_amount' => 0],
        );
        $this->refundOf($order, ['tax' => 1000, 'vat' => 91, 'free' => 15000], ['tax' => 1000, 'vat' => 91, 'free' => 0]);
        $refund = $this->refundOf($order, ['tax' => 1000, 'vat' => 91, 'free' => 0], ['tax' => 0, 'vat' => 0, 'free' => 0]);

        $this->assertSplitSent($order, $refund, 1000, 1000, ['909', '91', '0']);
    }

    /**
     * 운영자가 환불 금액을 줄이면 취소 상품의 과세 구성비로 나눈다 — 세 금액의 합은 취소 금액이다.
     *
     * @scenario method=card
     *
     * @effects tg03_partial_cancel_follows_cancelled_items
     *
     * @return void 반환값 없음
     */
    public function test_tg03_partial_cancel_scales_when_amount_differs_from_items(): void
    {
        $order = $this->paidOrder(
            ['paid_amount_local' => 16000, 'paid_amount_base' => 16000, 'cancelled_amount' => 500],
            ['total_tax_amount' => 0, 'total_vat_amount' => 0, 'total_tax_free_amount' => 15000],
        );
        $refund = $this->refundOf($order, ['tax' => 1000, 'vat' => 91, 'free' => 15000], ['tax' => 0, 'vat' => 0, 'free' => 15000]);

        $this->assertSplitSent($order, $refund, 500, 16000, ['454', '46', '0']);
    }

    /**
     * 영세 상품만 취소하면 승인 때 분류대로 비과세로 보낸다 (이커머스 1.3.3, #612).
     *
     * @scenario method=card
     *
     * @effects tg03_partial_cancel_follows_cancelled_items
     *
     * @return void 반환값 없음
     */
    public function test_tg03_partial_cancel_of_zero_rated_item_is_free(): void
    {
        $order = $this->paidOrder(
            ['cancelled_amount' => 10000],
            ['total_tax_amount' => 20000, 'total_vat_amount' => 1818, 'total_tax_free_amount' => 0],
        );
        $refund = $this->refundOf(
            $order,
            ['tax' => 30000, 'vat' => 1818, 'free' => 0, 'zero' => 10000],
            ['tax' => 20000, 'vat' => 1818, 'free' => 0, 'zero' => 0],
        );

        $this->assertSplitSent($order, $refund, 10000, 30000, ['0', '0', '10000']);
    }

    /**
     * 과세만 있는 결제는 환불 기록이 있어도 과세 분리를 싣지 않는다.
     *
     * @scenario method=card
     *
     * @effects non_tg03_or_full_cancel_omits_tax_split
     *
     * @return void 반환값 없음
     */
    public function test_tax_split_is_omitted_for_taxable_only_order_with_refund_snapshots(): void
    {
        $order = $this->paidOrder(['cancelled_amount' => 10000], ['total_tax_amount' => 20000, 'total_vat_amount' => 1818]);
        $refund = $this->refundOf($order, ['tax' => 30000, 'vat' => 2727, 'free' => 0], ['tax' => 20000, 'vat' => 1818, 'free' => 0]);

        $api = $this->createMock(NhnKcpApiService::class);
        $api->expects($this->once())->method('cancelPayment')
            ->with($this->anything(), $this->anything(), 10000, $this->anything(), true, 30000, null, [])
            ->willReturn(['res_cd' => '0000', 'tno' => 'TNO']);
        $this->app->instance(NhnKcpApiService::class, $api);

        app(PaymentRefundListener::class)->processRefund(['success' => false], $order, $order->payment, 10000.0, '부분', $refund);
    }

    /**
     * 취소 전후 세금 값을 담은 환불 기록을 만듭니다.
     *
     * @param  Order  $order  주문
     * @param  array{tax: int, vat: int, free: int, zero?: int}  $before  취소 전 세금 값
     * @param  array{tax: int, vat: int, free: int, zero?: int}  $after  취소 후 세금 값
     * @return OrderRefund 환불 기록
     */
    private function refundOf(Order $order, array $before, array $after): OrderRefund
    {
        $snapshot = fn (array $tax) => [
            'total_tax_amount' => $tax['tax'],
            'total_vat_amount' => $tax['vat'],
            'total_tax_free_amount' => $tax['free'],
            'total_zero_rated_amount' => $tax['zero'] ?? 0,
        ];

        return OrderRefund::query()->forceCreate([
            'order_id' => $order->id,
            'refund_number' => 'RF-KCPC8-'.random_int(100000, 999999),
            'refund_status' => 'processing',
            'refund_method' => 'pg',
            'refund_source_type' => 'admin',
            'refund_amount' => 0,
            'original_calculation_snapshot' => $snapshot($before),
            'recalculated_snapshot' => $snapshot($after),
        ]);
    }

    /**
     * KCP 결과를 알 수 없는 취소(시간 초과·응답 대조 불일치)는 결과 불명 코드로 알리고 결제 정보에 기록을 남긴다 —
     * 이커머스 실패 로그에 코드가 남고, 관리자 KCP 거래 조회가 기록을 낸다. 일반 실패는 종전 코드 그대로, 기록도 없다.
     *
     * @scenario method=card
     *
     * @effects refund_result_unknown_is_reported_to_ecommerce
     *
     * @return void 반환값 없음
     */
    public function test_unknown_kcp_result_is_reported_as_pg_result_unknown(): void
    {
        foreach ([
            'PG_RESULT_UNKNOWN' => new KcpResultUnknownException('result unknown'),
            'PG_API_ERROR' => new NhnKcpApiException('rejected'),
        ] as $code => $exception) {
            $order = $this->paidOrder();
            $api = $this->createMock(NhnKcpApiService::class);
            $api->method('cancelPayment')->willThrowException($exception);
            $this->app->instance(NhnKcpApiService::class, $api);

            $result = app(PaymentRefundListener::class)->processRefund(['success' => false], $order, $order->payment, 30000.0, '전액');

            $this->assertFalse($result['success']);
            $this->assertSame($code, $result['error_code']);
            $this->assertSame(
                $code === 'PG_RESULT_UNKNOWN',
                isset($order->payment->fresh()->payment_meta['kcp_refund_result_unknown']),
                $code,
            );
        }
    }

    /**
     * 교환 차액 환불 기록을 만듭니다. (이커머스 교환 완료가 남기는 모양 — 세금 값 없음)
     *
     * @param  Order  $order  주문
     * @param  int  $amount  환불 금액
     * @return OrderRefund 환불 기록
     */
    private function exchangeDifferenceRefundOf(Order $order, int $amount): OrderRefund
    {
        return OrderRefund::query()->forceCreate([
            'order_id' => $order->id,
            'refund_number' => 'RF-KCPEX-'.random_int(100000, 999999),
            'refund_status' => 'completed',
            'refund_method' => 'pg',
            'refund_source_type' => 'admin',
            'refund_amount' => $amount,
            'original_calculation_snapshot' => [
                'exchange_id' => 1,
                'exchange_number' => 'EX-KCP-1',
                'refund_product_amount' => $amount,
                'offset_by_higher_priced_items' => 0,
                'deducted_shipping_fee' => 0,
                'exchange_option_ids' => [],
            ],
            'recalculated_snapshot' => null,
        ]);
    }

    /**
     * 부분취소가 기대한 과세 분리 금액으로 나가는지 확인합니다.
     *
     * @param  Order  $order  주문
     * @param  OrderRefund  $refund  환불 기록
     * @param  int  $cancelAmt  취소 금액
     * @param  int  $remaining  부분취소 가능 금액
     * @param  array{0: string, 1: string, 2: string}  $split  공급가·부가세·비과세
     * @return void 반환값 없음
     */
    private function assertSplitSent(Order $order, OrderRefund $refund, int $cancelAmt, int $remaining, array $split): void
    {
        $api = $this->createMock(NhnKcpApiService::class);
        $api->expects($this->once())->method('cancelPayment')
            ->with($this->anything(), $this->anything(), $cancelAmt, $this->anything(), true, $remaining, null, [
                'tax_flag' => 'TG03',
                'mod_tax_mny' => $split[0],
                'mod_vat_mny' => $split[1],
                'mod_free_mny' => $split[2],
            ])
            ->willReturn(['res_cd' => '0000', 'tno' => $order->payment->transaction_id]);
        $this->app->instance(NhnKcpApiService::class, $api);

        $result = app(PaymentRefundListener::class)->processRefund(['success' => false], $order, $order->payment, (float) $cancelAmt, '부분', $refund);

        $this->assertTrue($result['success']);
    }

    /**
     * 과세만 있는 주문의 부분취소, 복합과세 주문의 전액취소에는 과세 분리를 싣지 않는다.
     *
     * @scenario method=card
     *
     * @effects non_tg03_or_full_cancel_omits_tax_split
     *
     * @return void 반환값 없음
     */
    public function test_tax_split_is_omitted_for_taxable_only_or_full_cancel(): void
    {
        $api = $this->createMock(NhnKcpApiService::class);
        $api->expects($this->exactly(2))->method('cancelPayment')
            ->with($this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything(), null, [])
            ->willReturn(['res_cd' => '0000', 'tno' => 'TNO']);
        $this->app->instance(NhnKcpApiService::class, $api);
        $listener = app(PaymentRefundListener::class);

        $taxable = $this->paidOrder();
        $listener->processRefund(['success' => false], $taxable, $taxable->payment, 10000.0, '부분');

        $mixed = $this->paidOrder([], ['total_tax_amount' => 20000, 'total_vat_amount' => 1818, 'total_tax_free_amount' => 10000]);
        $listener->processRefund(['success' => false], $mixed, $mixed->payment, 30000.0, '전액');
    }

    /**
     * 입금된 가상계좌 환불은 결제사를 부르지 않고 계좌 환불로 처리하라고 돌려준다.
     *
     * @scenario method=vbank
     *
     * @effects settled_vbank_refund_is_declined_without_pg_call
     *
     * @return void 반환값 없음
     */
    public function test_settled_vbank_refund_is_declined_without_pg_call(): void
    {
        $api = $this->createMock(NhnKcpApiService::class);
        $api->expects($this->never())->method('cancelPayment');
        $this->app->instance(NhnKcpApiService::class, $api);
        $order = $this->paidOrder(['payment_method' => 'vbank', 'vbank_number' => '1234567890', 'refund_bank_code' => '04', 'refund_bank_account' => '1234567890123', 'refund_bank_holder' => '홍길동']);

        $result = app(PaymentRefundListener::class)->processRefund(['success' => false], $order, $order->payment, 30000.0, '환불');

        $this->assertFalse($result['success']);
        $this->assertTrue($result['handled']);
        $this->assertSame('VBANK_REQUIRES_BANK_TRANSFER', $result['error_code']);
        $this->assertSame(__('sirsoft-pay_nhnkcp::messages.refund.vbank_requires_bank_transfer'), $result['error_message']);
    }

    /**
     * 부분취소 결과의 거래 ID 에 부분취소 일련번호를 붙인다. 전액취소는 응답 `tno` 그대로다.
     *
     * @scenario method=card
     *
     * @effects partial_cancel_transaction_id_carries_sequence_number
     *
     * @return void 반환값 없음
     */
    public function test_partial_cancel_transaction_id_carries_sequence_number(): void
    {
        $order = $this->paidOrder();
        $tno = $order->payment->transaction_id;
        $api = $this->createMock(NhnKcpApiService::class);
        $api->method('cancelPayment')->willReturnOnConsecutiveCalls(
            ['res_cd' => '0000', 'tno' => $tno, 'mod_pcan_seq_no' => '2'],
            ['res_cd' => '0000', 'tno' => $tno],
        );
        $this->app->instance(NhnKcpApiService::class, $api);
        $listener = app(PaymentRefundListener::class);

        $partial = $listener->processRefund(['success' => false], $order, $order->payment, 10000.0, '부분');
        $this->assertSame($tno.'-2', $partial['transaction_id']);

        $full = $this->paidOrder();
        $whole = $listener->processRefund(['success' => false], $full, $full->payment, 30000.0, '전액');
        $this->assertSame($tno, $whole['transaction_id']);
    }
}
