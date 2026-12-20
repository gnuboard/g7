<?php

namespace Plugins\Sirsoft\PayNicepayments\Tests\Unit\Listeners;

use Illuminate\Support\Facades\Http;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\PayNicepayments\Listeners\PersonalPaymentApproveListener;
use Plugins\Sirsoft\PayNicepayments\Listeners\PersonalPaymentListener;
use Plugins\Sirsoft\PayNicepayments\Tests\PluginTestCase;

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
    private function payment(string $method = 'card', string $provider = 'nicepayments'): array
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
        Http::assertNothingSent();
    }

    /**
     * 휴대폰 결제는 결제한 달에만 부분 취소, 그 밖의 수단은 기본값을 그대로 둔다
     *
     * @scenario case=partial_cancel_card, case=partial_cancel_phone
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
     * 부분 취소 판정이 주문 판정(PaymentRefundListener)과 같은 본문을 쓴다 — 가상계좌는 전액만(관리자 가상계좌 환불은
     * 전액취소 전용), 휴대폰은 결제한 달에만, 카드는 가능. 다른 PG 거래는 앞선 판정을 그대로 둔다.
     *
     * @scenario case=partial_cancel_vbank, case=partial_cancel_phone, case=partial_cancel_card
     *
     * @effects pp_partial_cancel_matches_order_rule
     *
     * @return void 반환값 없음
     */
    public function test_partial_cancel_matches_order_rule(): void
    {
        $listener = app(PersonalPaymentListener::class);

        [, $vbank] = $this->payment('vbank');
        $vbank->paid_at = now();
        $this->assertFalse($listener->supportsPartialCancel(true, $vbank));

        [, $phone] = $this->payment('phone');
        $phone->paid_at = now();
        $this->assertTrue($listener->supportsPartialCancel(false, $phone));
        $phone->paid_at = now()->subMonthNoOverflow()->startOfMonth()->addDays(2);
        $this->assertFalse($listener->supportsPartialCancel(true, $phone));

        [, $card] = $this->payment('card');
        $card->paid_at = now();
        $this->assertTrue($listener->supportsPartialCancel(true, $card));

        [, $foreign] = $this->payment('vbank', 'tosspayments');
        $this->assertTrue($listener->supportsPartialCancel(true, $foreign));
    }
}
