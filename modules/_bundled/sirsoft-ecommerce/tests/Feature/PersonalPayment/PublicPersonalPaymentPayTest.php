<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\PaymentMethodResolver;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 결제 시작(C·S4·S8·S16) — 상태 409·그사이 꺼진 수단 422·최소 주문 금액 미달 수단 제외·같은 건 연속 시작
 *
 * 시나리오 매니페스트: `tests/scenarios/personal-payment-checkout.yaml`
 */
class PublicPersonalPaymentPayTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    private const PUBLIC = '/api/modules/sirsoft-ecommerce/personal-payments/';

    /**
     * 설정을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings();
    }

    /**
     * 주문 결제수단 한 줄의 값을 바꿉니다.
     *
     * @param  string  $id  수단 id
     * @param  array<string, mixed>  $values  덮어쓸 값
     * @return void 반환값 없음
     */
    private function setMethod(string $id, array $values): void
    {
        $settings = app(EcommerceSettingsService::class);
        $order = $settings->getSettings('order_settings');
        foreach ($order['payment_methods'] as $i => $row) {
            if ($row['id'] === $id) {
                $order['payment_methods'][$i] = array_merge($row, $values);
            }
        }
        $settings->saveSettings(['order_settings' => $order]);
        app(PaymentMethodResolver::class)->flushCache();
    }

    /**
     * 결제를 시작합니다.
     *
     * @param  string  $token  링크 토큰
     * @param  string  $method  수단
     * @return TestResponse 응답
     */
    private function pay(string $token, string $method = 'card'): TestResponse
    {
        return $this->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => $method, 'expected_amount' => 5000]);
    }

    /**
     * 결제 완료·입금 대기·취소 건에 결제를 시작하면 409 (S16) — 거래 행이 생기지 않는다
     *
     * @scenario pay_guard=status_paid|status_waiting_deposit|status_cancelled
     *
     * @effects pay_start_rejects_closed_status
     *
     * @return void 반환값 없음
     */
    public function test_status_409(): void
    {
        $cases = [
            [PersonalPaymentStatusEnum::PAID, 'already_paid'],
            [PersonalPaymentStatusEnum::WAITING_DEPOSIT, 'not_payable'],
            [PersonalPaymentStatusEnum::CANCELLED, 'not_payable'],
        ];

        foreach ($cases as [$status, $code]) {
            [$payment, $token] = $this->makePersonalPayment();
            $payment->forceFill(['status' => $status])->save();

            $this->pay($token)->assertStatus(409)->assertJsonPath('data.code', $code);
            $this->assertSame(0, $payment->transactions()->count(), $status->value);
        }
    }

    /**
     * 링크를 연 뒤 주문 결제수단에서 그 수단이 꺼지면 결제 시작이 422 이고 조회 목록에서도 빠진다 (S8)
     *
     * @scenario pay_guard=method_turned_off
     *
     * @effects pay_start_rejects_method_turned_off
     *
     * @return void 반환값 없음
     */
    public function test_method_turned_off_meanwhile(): void
    {
        [$payment, $token] = $this->makePersonalPayment();
        $this->assertContains('card', array_column($this->getJson(self::PUBLIC.$token)->json('data.payment_methods'), 'id'));

        $this->setMethod('card', ['is_active' => false]);

        $this->pay($token)->assertStatus(422)->assertJsonPath('data.code', 'payment_method_not_allowed');
        $this->assertNotContains('card', array_column($this->getJson(self::PUBLIC.$token)->json('data.payment_methods'), 'id'));
        $this->assertSame(0, $payment->transactions()->count());
        $this->pay($token, 'bank')->assertOk();
    }

    /**
     * 고른 입금 계좌를 그 사이 상점이 지웠으면 다른 계좌로 바꿔 접수하지 않고 422 로 거절한다 — 주문서와 같다 (7.2.3 실측 X1-D5)
     *
     * @scenario pay_guard=bank_account_removed
     *
     * @effects pay_start_rejects_removed_bank_account
     *
     * @return void 반환값 없음
     */
    public function test_bank_account_removed_meanwhile(): void
    {
        [$payment, $token] = $this->makePersonalPayment();
        $body = ['payment_method' => 'dbank', 'expected_amount' => 5000];

        $response = $this->postJson(self::PUBLIC.$token.'/pay', $body + ['bank_account' => '999-999-999'])
            ->assertStatus(422)
            ->assertJsonPath('data.code', 'bank_account_not_available');
        $this->assertSame(__('sirsoft-ecommerce::validation.order.dbank_account_not_registered'), $response->json('errors.bank_account.0'));
        $this->assertSame(0, $payment->transactions()->count());
        $this->assertSame(PersonalPaymentStatusEnum::PENDING, $payment->refresh()->status);

        // 고르지 않았으면(빈 값) 종전처럼 기본 계좌다
        $this->postJson(self::PUBLIC.$token.'/pay', $body + ['bank_account' => ''])->assertOk();
        $this->assertSame('123-456-789', $payment->transactions()->first()->deposit_bank_account['account_number']);
    }

    /**
     * 최소 주문 금액에 못 미치는 수단은 조회 목록에서 빠지고 그 수단으로 시작하면 422 (S8)
     *
     * @scenario pay_guard=below_min_order_amount
     *
     * @effects pay_methods_exclude_below_min_amount
     *
     * @return void 반환값 없음
     */
    public function test_method_below_min_order_amount_is_excluded(): void
    {
        $this->setMethod('card', ['min_order_amount' => 10000]);
        [, $token] = $this->makePersonalPayment(['amount' => 5000]);
        [, $bigToken] = $this->makePersonalPayment(['amount' => 12000]);

        $methods = array_column($this->getJson(self::PUBLIC.$token)->assertOk()->json('data.payment_methods'), 'id');
        $this->assertNotContains('card', $methods);
        $this->assertContains('bank', $methods);
        $this->pay($token)->assertStatus(422)->assertJsonPath('data.code', 'payment_method_not_allowed');

        $this->assertContains('card', array_column($this->getJson(self::PUBLIC.$bigToken)->json('data.payment_methods'), 'id'), '금액이 넘으면 보인다');
    }

    /**
     * 같은 건을 연속해서 시작하면(결제창을 열어 둔 채 다시 시작) 앞 시도는 취소되고 진행 중 시도는 하나만 남는다 (S16 — 행 잠금 직렬화)
     *
     * @scenario pay_guard=concurrent_start
     *
     * @effects pay_start_supersedes_previous_attempt
     *
     * @return void 반환값 없음
     */
    public function test_second_start_supersedes_first(): void
    {
        [$payment, $token] = $this->makePersonalPayment();

        $this->pay($token)->assertOk();
        $this->pay($token, 'bank')->assertOk();

        $transactions = $payment->transactions()->orderBy('id')->get();
        $this->assertCount(2, $transactions);
        $this->assertSame(PersonalPaymentTransactionStatusEnum::CANCELLED, $transactions[0]->status);
        $this->assertSame('card', $transactions[0]->payment_method);
        $this->assertSame(PersonalPaymentTransactionStatusEnum::IN_PROGRESS, $transactions[1]->status);
        $this->assertSame('bank', $transactions[1]->payment_method);
        $this->assertSame(1, $payment->transactions()->where('status', 'in_progress')->count());
        $this->assertSame(PersonalPaymentStatusEnum::PENDING, $payment->fresh()->status);
        $this->assertNotNull($payment->fresh()->payment_started_at);
    }
}
