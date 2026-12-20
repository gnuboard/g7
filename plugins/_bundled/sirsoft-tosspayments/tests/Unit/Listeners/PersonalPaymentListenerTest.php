<?php

namespace Plugins\Sirsoft\Tosspayments\Tests\Unit\Listeners;

use App\Services\PluginSettingsService;
use Illuminate\Support\Facades\Http;
use Modules\Sirsoft\Ecommerce\Models\OrderPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\Tosspayments\Listeners\PaymentRefundListener;
use Plugins\Sirsoft\Tosspayments\Listeners\PersonalPaymentListener;
use Plugins\Sirsoft\Tosspayments\Tests\PluginTestCase;

/**
 * 개인결제(PP) 토스페이먼츠 리스너 단위 테스트
 *
 * 승인 전 금액·번호 대조, 가상계좌 발급의 입금 대기 결과, 부분/전액 환불 금액, 가상계좌 닫기, 휴대폰 부분 취소 판정을 고정한다.
 */
class PersonalPaymentListenerTest extends PluginTestCase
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
        $settings->method('get')->willReturn(['is_test_mode' => true, 'test_secret_key' => 'test_sk_mock_key']);
        $this->app->instance(PluginSettingsService::class, $settings);
    }

    /**
     * 토스 시도가 붙은 개인결제를 만듭니다.
     *
     * @param  string  $method  결제수단
     * @param  string  $status  시도 상태
     * @return array{0: PersonalPayment, 1: PersonalPaymentTransaction} [개인결제, 시도]
     */
    private function payment(string $method = 'card', string $status = 'in_progress'): array
    {
        $payment = PersonalPayment::factory()->create(['amount' => 5000]);
        $tx = PersonalPaymentTransaction::factory()->create([
            'personal_payment_id' => $payment->id, 'payment_method' => $method, 'pg_provider' => 'tosspayments',
            'status' => $status, 'amount' => 5000, 'pg_amount' => 5000,
        ]);

        return [$payment, $tx];
    }

    /**
     * 기본 필터 값
     *
     * @return array 필터 값
     */
    private function defaults(): array
    {
        return ['handled' => false, 'success' => false];
    }

    /**
     * 구독 훅 — 개인결제 필터 5개
     *
     * @effects pp_listener_subscribes_filters
     *
     * @return void 반환값 없음
     */
    public function test_subscribes_personal_payment_filters(): void
    {
        $hooks = PersonalPaymentListener::getSubscribedHooks();

        foreach (['approve', 'void_approval', 'refund', 'close_vbank', 'supports_partial_cancel'] as $name) {
            $this->assertSame('filter', $hooks['sirsoft-ecommerce.personal_payment.'.$name]['type']);
        }
    }

    /**
     * 다른 PG 시도는 건드리지 않고, 번호·금액이 다르면 Confirm 전에 거절한다
     *
     * @effects pp_approval_guards_before_confirm
     *
     * @return void 반환값 없음
     */
    public function test_guards_before_confirm(): void
    {
        Http::fake();
        [$payment, $tx] = $this->payment();
        $listener = app(PersonalPaymentListener::class);

        $tx->pg_provider = 'kginicis';
        $this->assertFalse($listener->processApprove($this->defaults(), $payment, $tx, [])['handled']);
        $tx->pg_provider = 'tosspayments';

        $this->assertSame('ORDER_ID_MISMATCH', $listener->processApprove($this->defaults(), $payment, $tx, ['paymentKey' => 'pk', 'orderId' => 'PP0', 'amount' => 5000])['error_code']);
        $this->assertSame('AMOUNT_MISMATCH', $listener->processApprove($this->defaults(), $payment, $tx, ['paymentKey' => 'pk', 'orderId' => $payment->payment_number, 'amount' => 4000])['error_code']);
        Http::assertNothingSent();
    }

    /**
     * 카드 승인은 결제 완료, 가상계좌 승인은 입금 대기와 계좌 정보를 돌려준다
     *
     * @scenario case=card, case=vbank
     *
     * @effects pp_approval_paid_or_waiting_deposit
     *
     * @return void 반환값 없음
     */
    public function test_approval_results(): void
    {
        [$payment, $tx] = $this->payment();
        [$vPayment, $vTx] = $this->payment('vbank');
        // Http::fake 는 먼저 등록한 응답이 이기므로 결제 키로 응답을 가른다
        Http::fake(['api.tosspayments.com/v1/payments/confirm' => fn ($request) => $request['paymentKey'] === 'pkv'
            ? Http::response([
                'paymentKey' => 'pkv', 'orderId' => $vPayment->payment_number, 'totalAmount' => 5000, 'status' => 'WAITING_FOR_DEPOSIT',
                'virtualAccount' => ['bank' => '국민', 'accountNumber' => '9990001', 'customerName' => '홍길동', 'dueDate' => '2026-12-27T23:59:59+09:00'],
            ])
            : Http::response([
                'paymentKey' => 'pk1', 'orderId' => $payment->payment_number, 'totalAmount' => 5000, 'status' => 'DONE',
                'card' => ['approveNo' => '12345678', 'number' => '1234****', 'installmentPlanMonths' => 0], 'receipt' => ['url' => 'https://receipt.test/1'],
            ])]);

        $paid = app(PersonalPaymentListener::class)->processApprove($this->defaults(), $payment, $tx, ['paymentKey' => 'pk1', 'orderId' => $payment->payment_number, 'amount' => 5000]);
        $this->assertTrue($paid['success']);
        $this->assertSame('paid', $paid['status']);
        $this->assertSame(5000, $paid['paid_amount']);
        $this->assertSame('https://receipt.test/1', $paid['receipt_url']);

        $waiting = app(PersonalPaymentListener::class)->processApprove($this->defaults(), $vPayment, $vTx, ['paymentKey' => 'pkv', 'orderId' => $vPayment->payment_number, 'amount' => 5000]);
        $this->assertSame('waiting_deposit', $waiting['status']);
        $this->assertSame('9990001', $waiting['vbank']['account_number']);
        $this->assertSame('2026-12-27T14:59:59+00:00', $waiting['vbank']['due_at']);
    }

    /**
     * 환불 — 첫 부분 환불은 금액을 싣고, 전액은 금액 없이(토스 전액 취소), 멱등 키를 넘긴다
     *
     * @effects pp_refund_amount_and_idempotency
     *
     * @return void 반환값 없음
     */
    public function test_refund_requests(): void
    {
        [$payment, $tx] = $this->payment('card', 'paid');
        $tx->forceFill(['transaction_id' => 'pk-r'])->save();
        Http::fake(['api.tosspayments.com/v1/payments/pk-r/cancel' => Http::response(['cancels' => [['transactionKey' => 'ck1']]])]);

        $partial = app(PersonalPaymentListener::class)->processRefund($this->defaults(), $payment, $tx, 2000, '부분', 'RF1');
        $this->assertTrue($partial['success']);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/cancel') && ($r['cancelAmount'] ?? null) === 2000 && $r->header('Idempotency-Key')[0] === 'RF1');

        $full = app(PersonalPaymentListener::class)->processRefund($this->defaults(), $payment, $tx, 5000, null, 'RF2');
        $this->assertTrue($full['success']);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/cancel') && ! isset($r['cancelAmount']) && $r->header('Idempotency-Key')[0] === 'RF2');
    }

    /**
     * 가상계좌 닫기·휴대폰 부분 취소 판정 (결제한 달에만)
     *
     * @scenario case=vbank, case=phone
     *
     * @effects pp_close_vbank_and_partial_cancel_rule
     *
     * @return void 반환값 없음
     */
    public function test_close_vbank_and_partial_rule(): void
    {
        [$payment, $tx] = $this->payment('vbank', 'waiting_deposit');
        $tx->forceFill(['transaction_id' => 'pk-v'])->save();
        Http::fake(['api.tosspayments.com/v1/payments/pk-v/cancel' => Http::response(['status' => 'CANCELED'])]);
        $this->assertTrue(app(PersonalPaymentListener::class)->closeVbank($this->defaults(), $payment, $tx)['success']);

        [, $phone] = $this->payment('phone', 'paid');
        $phone->paid_at = now();
        $this->assertTrue(app(PersonalPaymentListener::class)->supportsPartialCancel(false, $phone));
        $phone->paid_at = now()->subMonths(2);
        $this->assertFalse(app(PersonalPaymentListener::class)->supportsPartialCancel(true, $phone));
    }

    /**
     * 부분 취소 판정 — 수단별로 주문 결제 판정(`PaymentRefundListener::supportsPartialCancel`)과 같은 답을 낸다 (D-11)
     *
     * 입금된 가상계좌·당월 휴대폰·카드는 가능, 달이 바뀐 휴대폰은 불가. 같은 수단·결제 시각의 주문 결제행 판정과 하나하나 대조한다.
     *
     * @scenario case=card, case=vbank, case=phone
     *
     * @effects pp_partial_cancel_matches_order_rule
     *
     * @return void 반환값 없음
     */
    public function test_partial_cancel_matches_order_rule(): void
    {
        $pp = app(PersonalPaymentListener::class);
        $order = app(PaymentRefundListener::class);
        $cases = [
            'vbank 입금됨' => ['vbank', now(), true],
            'phone 당월' => ['phone', now(), true],
            'phone 전월' => ['phone', now('Asia/Seoul')->subMonthNoOverflow()->startOfMonth()->addDays(2), false],
            'card' => ['card', now(), true],
        ];

        foreach ($cases as $label => [$method, $paidAt, $expected]) {
            [, $tx] = $this->payment($method, 'paid');
            $tx->paid_at = $paidAt;
            $this->assertSame($expected, $pp->supportsPartialCancel(! $expected, $tx), $label.' (개인결제)');

            $row = (new OrderPayment)->forceFill(['pg_provider' => 'tosspayments', 'payment_method' => $method, 'paid_at' => $paidAt, 'is_escrow' => false]);
            $this->assertSame($expected, $order->supportsPartialCancel(true, $row), $label.' (주문 — 같은 규칙)');
        }
    }

    /**
     * 결제창이 스스로 발급한 현금영수증 — 승인 결과의 `cash_receipt` 에 영수증 키·번호·주소를 싣고, 발급이 없으면 null (4-F)
     *
     * @scenario case=bank, case=card
     *
     * @effects pp_approval_carries_pg_issued_cash_receipt
     *
     * @return void 반환값 없음
     */
    public function test_approval_carries_pg_issued_cash_receipt(): void
    {
        [$payment, $tx] = $this->payment('bank');
        [$cardPayment, $cardTx] = $this->payment('card');
        Http::fake(['api.tosspayments.com/v1/payments/confirm' => fn ($request) => $request['paymentKey'] === 'pkb'
            ? Http::response([
                'paymentKey' => 'pkb', 'orderId' => $payment->payment_number, 'totalAmount' => 5000, 'status' => 'DONE',
                'cashReceipt' => ['type' => '소득공제', 'receiptKey' => 'rk_pg_1', 'issueNumber' => '123456789', 'receiptUrl' => 'https://receipt.test/cash', 'amount' => 5000, 'taxFreeAmount' => 0],
            ])
            : Http::response(['paymentKey' => 'pkc', 'orderId' => $cardPayment->payment_number, 'totalAmount' => 5000, 'status' => 'DONE', 'cashReceipt' => null])]);

        $bank = app(PersonalPaymentListener::class)->processApprove($this->defaults(), $payment, $tx, ['paymentKey' => 'pkb', 'orderId' => $payment->payment_number, 'amount' => 5000]);
        $this->assertTrue($bank['success']);
        $this->assertSame([
            'issued_by_pg' => true, 'provider' => 'tosspayments', 'type' => '소득공제', 'receipt_key' => 'rk_pg_1', 'issue_number' => '123456789',
            'receipt_url' => 'https://receipt.test/cash', 'amount' => 5000, 'tax_free_amount' => 0,
        ], $bank['cash_receipt']);

        $card = app(PersonalPaymentListener::class)->processApprove($this->defaults(), $cardPayment, $cardTx, ['paymentKey' => 'pkc', 'orderId' => $cardPayment->payment_number, 'amount' => 5000]);
        $this->assertTrue($card['success']);
        $this->assertNull($card['cash_receipt']);
    }
}
