<?php

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Feature\Listeners;

use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentRefund;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\NhnKcpRejectedException;
use Plugins\Sirsoft\PayNhnkcp\Listeners\PersonalPaymentListener;
use Plugins\Sirsoft\PayNhnkcp\Services\NhnKcpApiService;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;

/**
 * 개인결제(PP) KCP 환불 리스너 기능 테스트
 *
 * `personal_payment.refund` 가 결제 시도의 PG 몫 기준으로 전액(STSC)·부분(RN07)을 가르고, 부분 취소의 rem_mny 에
 * 「지금 부분 취소 가능한 금액」(원거래액 − 앞선 완료 환불의 PG 몫)을 싣는지, KCP 거절을 실패 결과로 돌려주는지 확인한다.
 * KCP 전송은 클레임 환급 리스너 시험과 같이 `NhnKcpApiService` 대역으로 받는다.
 */
class PersonalPaymentRefundListenerTest extends PluginTestCase
{
    /**
     * 이 PG 로 결제 완료된 개인결제를 만듭니다.
     *
     * @param  string  $provider  PG 식별자
     * @param  string  $tno  거래번호
     * @return array{0: PersonalPayment, 1: PersonalPaymentTransaction} [개인결제, 결제 완료 거래]
     */
    private function paidPersonalPayment(string $provider = 'nhnkcp', string $tno = 'KCP-PP-REFUND-TNO'): array
    {
        $payment = PersonalPayment::factory()->paid()->create(['amount' => 5000]);
        $tx = PersonalPaymentTransaction::factory()->paid()->create([
            'personal_payment_id' => $payment->id, 'payment_method' => 'card', 'pg_provider' => $provider,
            'amount' => 5000, 'pg_amount' => 5000, 'transaction_id' => $tno,
            'raw_response' => ['site_cd' => 'T0000', 'is_test_mode' => true],
        ]);

        return [$payment, $tx];
    }

    /**
     * 전액 환불은 부분 취소 표식 없이 결제 금액 전부를 취소한다.
     *
     * @scenario case=refund_full
     *
     * @effects kcp_pp_refund_full_and_partial
     *
     * @return void 반환값 없음
     */
    public function test_full_refund_cancels_the_whole_amount(): void
    {
        [$payment, $tx] = $this->paidPersonalPayment();

        $api = $this->createMock(NhnKcpApiService::class);
        $api->expects($this->once())->method('useStoredCredentials')->with(true, 'T0000');
        $api->expects($this->once())->method('cancelPayment')
            ->with('KCP-PP-REFUND-TNO', $payment->payment_number, 5000, '환불', false, 5000)
            ->willReturn(['res_cd' => '0000', 'tno' => 'KCP-PP-REFUND-TNO']);
        $this->app->instance(NhnKcpApiService::class, $api);

        $result = app(PersonalPaymentListener::class)->processRefund([], $payment, $tx, 5000.0, '환불', 'RF-1');

        $this->assertTrue($result['handled']);
        $this->assertTrue($result['success']);
        $this->assertSame('KCP-PP-REFUND-TNO', $result['transaction_id']);
    }

    /**
     * 첫 부분 환불은 원거래액을, 앞선 완료 환불이 있으면 남은 금액을 rem_mny 로 싣는다.
     *
     * @scenario case=refund_partial
     *
     * @effects kcp_pp_refund_full_and_partial
     *
     * @return void 반환값 없음
     */
    public function test_partial_refund_sends_the_remaining_cancellable_amount(): void
    {
        [$payment, $tx] = $this->paidPersonalPayment();

        $calls = [];
        $api = $this->createMock(NhnKcpApiService::class);
        $api->expects($this->exactly(2))->method('cancelPayment')
            ->willReturnCallback(function (...$args) use (&$calls) {
                $calls[] = $args;

                return ['res_cd' => '0000', 'tno' => 'KCP-PP-REFUND-TNO'];
            });
        $this->app->instance(NhnKcpApiService::class, $api);

        $listener = app(PersonalPaymentListener::class);
        $first = $listener->processRefund([], $payment, $tx, 2000.0, '부분', 'RF-2');

        PersonalPaymentRefund::factory()->create(['personal_payment_id' => $payment->id, 'amount' => 2000, 'pg_amount' => 2000]);
        $second = $listener->processRefund([], $payment, $tx, 1000.0, '부분', 'RF-3');

        $this->assertTrue($first['success']);
        $this->assertTrue($second['success']);
        // [tno, 주문번호, 취소액, 사유, 부분 여부, rem_mny]
        $this->assertSame([2000, true, 5000], [$calls[0][2], $calls[0][4], $calls[0][5]]);
        $this->assertSame([1000, true, 3000], [$calls[1][2], $calls[1][4], $calls[1][5]]);
    }

    /**
     * KCP 가 취소를 거절하면 실패 결과(PG_API_ERROR + 거절 문구)를 돌려주고, 다른 PG 거래는 그대로 넘긴다.
     *
     * @scenario case=refund_rejected
     *
     * @effects kcp_pp_refund_full_and_partial
     *
     * @return void 반환값 없음
     */
    public function test_rejected_refund_and_foreign_provider(): void
    {
        [$payment, $tx] = $this->paidPersonalPayment();

        $api = $this->createMock(NhnKcpApiService::class);
        $api->method('cancelPayment')->willThrowException(new NhnKcpRejectedException('취소 불가 거래'));
        $this->app->instance(NhnKcpApiService::class, $api);

        $result = app(PersonalPaymentListener::class)->processRefund([], $payment, $tx, 5000.0, null, 'RF-4');
        $this->assertTrue($result['handled']);
        $this->assertFalse($result['success']);
        $this->assertSame('PG_API_ERROR', $result['error_code']);
        $this->assertSame('취소 불가 거래', $result['error_message']);

        [$other, $foreign] = $this->paidPersonalPayment('tosspayments', 'toss-other-key');
        $default = ['handled' => false];
        $this->assertSame($default, app(PersonalPaymentListener::class)->processRefund($default, $other, $foreign, 5000.0, null, 'RF-5'));
    }
}
