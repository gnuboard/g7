<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Extension\HookManager;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 만료 명령(K·S7) — 만료 3갈래(결제 대기·가상계좌 입금 대기·무통장 입금 대기)와 가상계좌 닫기 필터 호출
 *
 * 시나리오 매니페스트: `tests/scenarios/personal-payment-checkout.yaml`
 */
class PersonalPaymentExpireCommandTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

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
     * 기한이 지난 입금 대기 건을 만듭니다.
     *
     * @param  string  $method  결제수단 (vbank·dbank)
     * @return PersonalPayment 개인결제
     */
    private function waitingPastDue(string $method): PersonalPayment
    {
        [$payment] = $this->makePersonalPayment();
        PersonalPaymentTransaction::create([
            'personal_payment_id' => $payment->id, 'payment_method' => $method, 'pg_provider' => $method === 'vbank' ? $this->pg : 'manual',
            'status' => PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT, 'amount' => 5000, 'pg_amount' => 5000,
            'transaction_id' => $method === 'vbank' ? 'VB-'.$payment->id : null,
        ]);
        $payment->forceFill(['status' => PersonalPaymentStatusEnum::WAITING_DEPOSIT, 'expires_at' => now()->subMinute()])->save();

        return $payment->fresh();
    }

    /**
     * 만료 3갈래 — 결제 대기 → 만료, 가상계좌 입금 대기 → 닫기 필터 호출 후 만료, 무통장 입금 대기 → 닫기 필터 없이 만료.
     * 열린 거래는 모두 expired 로 닫힌다 (K·S7)
     *
     * @scenario expire=pending|vbank_waiting|dbank_waiting
     *
     * @effects expire_command_three_branches
     *
     * @return void 반환값 없음
     */
    public function test_three_branches(): void
    {
        [$pending] = $this->makePersonalPayment();
        $pending->forceFill(['expires_at' => now()->subMinute()])->save();
        $vbank = $this->waitingPastDue('vbank');
        $dbank = $this->waitingPastDue('dbank');
        $closeCalls = [];
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.close_vbank', function (array $default, PersonalPayment $p, PersonalPaymentTransaction $t) use (&$closeCalls) {
            $closeCalls[] = [$p->payment_number, $t->transaction_id];

            return ['handled' => true, 'success' => true];
        });

        $this->artisan('sirsoft-ecommerce:expire-personal-payments')->assertSuccessful();

        foreach ([$pending, $vbank, $dbank] as $payment) {
            $fresh = $payment->fresh();
            $this->assertSame(PersonalPaymentStatusEnum::EXPIRED, $fresh->status, $payment->payment_number);
            $this->assertNotNull($fresh->expired_at_marked);
        }
        $this->assertSame([[$vbank->payment_number, 'VB-'.$vbank->id]], $closeCalls, '가상계좌만 PG 계좌를 닫는다');
        $this->assertSame(PersonalPaymentTransactionStatusEnum::EXPIRED, $vbank->transactions()->first()->status);
        $this->assertSame(PersonalPaymentTransactionStatusEnum::EXPIRED, $dbank->transactions()->first()->status);
    }

    /**
     * 가상계좌 닫기에 실패하면 그 건은 입금 대기로 남고(다음 회차에 다시) 다른 건은 만료된다 (S7)
     *
     * @scenario expire=vbank_close_failed
     *
     * @effects expire_command_keeps_vbank_when_close_fails
     *
     * @return void 반환값 없음
     */
    public function test_vbank_close_failure_keeps_waiting(): void
    {
        $vbank = $this->waitingPastDue('vbank');
        [$pending] = $this->makePersonalPayment();
        $pending->forceFill(['expires_at' => now()->subMinute()])->save();
        $calls = 0;
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.close_vbank', function () use (&$calls) {
            $calls++;

            return ['handled' => true, 'success' => false, 'error_code' => 'PG_DOWN'];
        });

        // 실패 건이 있으면 종료 코드 1 (스케줄 로그에 남는다)
        $this->artisan('sirsoft-ecommerce:expire-personal-payments')->assertFailed();

        $this->assertSame(1, $calls);
        $this->assertSame(PersonalPaymentStatusEnum::WAITING_DEPOSIT, $vbank->fresh()->status);
        $this->assertSame(PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT, $vbank->transactions()->first()->status);
        $this->assertSame(PersonalPaymentStatusEnum::EXPIRED, $pending->fresh()->status);
    }
}
