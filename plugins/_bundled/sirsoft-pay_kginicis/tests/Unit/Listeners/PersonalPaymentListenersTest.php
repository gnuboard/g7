<?php

namespace Plugins\Sirsoft\PayKginicis\Tests\Unit\Listeners;

use Illuminate\Support\Facades\Http;
use Modules\Sirsoft\Ecommerce\Models\OrderPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\PayKginicis\Listeners\PaymentRefundListener;
use Plugins\Sirsoft\PayKginicis\Listeners\PersonalPaymentApproveListener;
use Plugins\Sirsoft\PayKginicis\Listeners\PersonalPaymentListener;
use Plugins\Sirsoft\PayKginicis\Tests\PluginTestCase;

/**
 * 개인결제(PP) 리스너 단위 테스트 — 필터 구독, 다른 PG 시도 통과, 승인 전 거절(PG 미호출), 휴대폰 부분 취소 판정.
 */
class PersonalPaymentListenersTest extends PluginTestCase
{
    /**
     * 이 PG 시도가 붙은 개인결제를 만듭니다.
     *
     * @param  string  $method  결제수단
     * @param  string  $provider  PG 식별자
     * @return array{0: PersonalPayment, 1: PersonalPaymentTransaction} [개인결제, 시도]
     */
    private function payment(string $method = 'card', string $provider = 'kginicis'): array
    {
        $payment = PersonalPayment::factory()->create(['amount' => 5000]);
        $tx = PersonalPaymentTransaction::factory()->create([
            'personal_payment_id' => $payment->id, 'payment_method' => $method, 'pg_provider' => $provider,
            'status' => 'in_progress', 'amount' => 5000, 'pg_amount' => 5000,
        ]);

        return [$payment, $tx];
    }

    /**
     * 개인결제 필터 6개를 구독한다
     *
     * @effects pp_listeners_subscribe_filters
     *
     * @return void 반환값 없음
     */
    public function test_subscribes_personal_payment_filters(): void
    {
        $approve = PersonalPaymentApproveListener::getSubscribedHooks();
        $other = PersonalPaymentListener::getSubscribedHooks();

        $this->assertSame('processApprove', $approve['sirsoft-ecommerce.personal_payment.approve']['method']);
        $this->assertArrayHasKey('sirsoft-ecommerce.personal_payment.void_approval', $approve);
        foreach (['refund', 'close_vbank', 'supports_partial_cancel'] as $name) {
            $this->assertSame('filter', $other['sirsoft-ecommerce.personal_payment.'.$name]['type']);
        }
    }

    /**
     * 다른 PG 시도는 그대로 넘기고, 불완전·실패 콜백은 PG 호출 없이 거절한다
     *
     * @effects pp_approval_rejects_before_pg_call
     *
     * @return void 반환값 없음
     */
    public function test_rejects_before_pg_call(): void
    {
        Http::fake();
        [$payment, $foreign] = $this->payment('card', 'tosspayments');
        $default = ['handled' => false, 'success' => false];

        $this->assertSame($default, app(PersonalPaymentApproveListener::class)->processApprove($default, $payment, $foreign, []));

        [$mine, $tx] = $this->payment();
        $result = app(PersonalPaymentApproveListener::class)->processApprove($default, $mine, $tx, []);
        $this->assertTrue($result['handled']);
        $this->assertFalse($result['success']);
        $this->assertNotEmpty($result['error_code']);

        // 해외(CBT·엔화) 결제는 개인결제에서 받지 않는다 (S9)
        $cbt = app(PersonalPaymentApproveListener::class)->processApprove($default, $mine, $tx, ['cbt_sid' => 'sid', 'cbt_token' => 't']);
        $this->assertSame('CBT_NOT_SUPPORTED', $cbt['error_code']);
        Http::assertNothingSent();
    }

    /**
     * 휴대폰 결제는 결제한 달에만 부분 취소, 그 밖의 수단은 기본값을 그대로 둔다
     *
     * @scenario method=card, method=phone
     *
     * @effects pp_partial_cancel_rule
     *
     * @return void 반환값 없음
     */
    public function test_partial_cancel_rule(): void
    {
        [, $phone] = $this->payment('phone');
        $listener = app(PersonalPaymentListener::class);
        $phone->paid_at = now();
        $this->assertTrue($listener->supportsPartialCancel(false, $phone));
        $phone->paid_at = now()->subMonths(2);
        $this->assertFalse($listener->supportsPartialCancel(true, $phone));

        [, $card] = $this->payment('card');
        $this->assertTrue($listener->supportsPartialCancel(true, $card));
    }

    /**
     * 개인결제 부분 취소 판정이 같은 사실의 주문 결제 판정과 같다 (D-11 — 판정 본문 공유)
     *
     * 가상계좌(입금됨)·휴대폰 당월·휴대폰 전월·휴대폰 결제 시각 없음·카드 각각을 주문 `payment.supports_partial_cancel`
     * 판정과 대조한다. 이니시스 주문 판정은 입금된 가상계좌를 막지 않는다(`/vacct` 부분환불).
     *
     * @scenario method=card, method=phone, method=vbank
     *
     * @effects pp_partial_cancel_matches_order_rule
     *
     * @return void 반환값 없음
     */
    public function test_partial_cancel_rule_matches_order_rule(): void
    {
        $pp = app(PersonalPaymentListener::class);
        $order = app(PaymentRefundListener::class);

        $cases = [
            'vbank_paid' => ['vbank', now(), true],
            'phone_this_month' => ['phone', now(), true],
            'phone_last_month' => ['phone', now()->subMonthsNoOverflow(1), false],
            'phone_no_paid_at' => ['phone', null, true],
            'card' => ['card', now()->subMonthsNoOverflow(3), true],
        ];

        foreach ($cases as $label => [$method, $paidAt, $expected]) {
            [, $tx] = $this->payment($method);
            $tx->paid_at = $paidAt;

            $orderPayment = (new OrderPayment)->forceFill([
                'pg_provider' => 'kginicis',
                'payment_method' => $method,
                'paid_at' => $paidAt,
                'is_escrow' => false,
            ]);

            $this->assertSame($expected, $pp->supportsPartialCancel($method !== 'phone', $tx), "PP {$label}");
            $this->assertSame($order->supportsPartialCancel(true, $orderPayment), $pp->supportsPartialCancel($method !== 'phone', $tx), "PP ≠ 주문 {$label}");
        }
    }
}
