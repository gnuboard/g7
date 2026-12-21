<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Extension\Helpers\NotificationSyncHelper;
use App\Extension\HookListenerRegistrar;
use App\Listeners\NotificationHookListener;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use App\Notifications\GenericNotification;
use App\Services\NotificationDefinitionService;
use Illuminate\Support\Facades\Notification;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Listeners\EcommerceNotificationDataListener;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCheckoutService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Tests\Helpers\MocksChannelReadiness;

/**
 * 기한 후·닫힌 뒤 입금(S7·S18) — 결제 완료로 바꾸지 않고 기록 행(활동 로그: 거래 번호·금액)을 남기며, 운영진 결제 알림이
 * 「기한 후 입금」 변수(Y)로 나간다
 *
 * 시나리오 매니페스트: `tests/scenarios/personal-payment-checkout.yaml`
 */
class PersonalPaymentDepositTest extends ModuleTestCase
{
    use BuildsPersonalPayments;
    use MocksChannelReadiness;

    private User $staff;

    /**
     * 설정·운영진 결제 알림 정의·관리자 역할 회원을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings();
        $this->mockAllChannelsReady();

        $data = collect((new Module)->getNotificationDefinitions())->firstWhere('type', 'personal_payment_paid_admin')
            + ['extension_type' => 'module', 'extension_identifier' => 'sirsoft-ecommerce'];
        $helper = app(NotificationSyncHelper::class);
        $definition = $helper->syncDefinition($data);
        foreach ($data['templates'] as $template) {
            $helper->syncTemplate($definition->id, $template);
        }
        app(NotificationDefinitionService::class)->invalidateAllCache();
        HookListenerRegistrar::register(EcommerceNotificationDataListener::class, 'sirsoft-ecommerce');
        app(NotificationHookListener::class)->registerDynamicHooks();

        $this->staff = User::factory()->create();
        $this->staff->roles()->attach(Role::firstOrCreate(['identifier' => 'admin'], ['name' => ['ko' => '관리자', 'en' => 'Administrator']])->id);
        Notification::fake();
    }

    /**
     * 가상계좌 입금 대기였다가 닫힌 건을 만듭니다.
     *
     * @param  PersonalPaymentStatusEnum  $closedAs  닫힌 상태 (expired·cancelled)
     * @return PersonalPayment 개인결제
     */
    private function closedVbank(PersonalPaymentStatusEnum $closedAs): PersonalPayment
    {
        [$payment] = $this->makePersonalPayment();
        PersonalPaymentTransaction::create([
            'personal_payment_id' => $payment->id, 'payment_method' => 'vbank', 'pg_provider' => $this->pg,
            'status' => PersonalPaymentTransactionStatusEnum::EXPIRED, 'amount' => 5000, 'pg_amount' => 5000, 'transaction_id' => 'VB-'.$payment->id,
            'cancelled_at' => now(),
        ]);
        $payment->forceFill(['status' => $closedAs, 'expires_at' => now()->subDay()])->save();

        return $payment->fresh();
    }

    /**
     * 기한 지나 만료된 건·운영자가 취소한 건에 입금 통보가 오면 상태는 그대로, 기록 행(거래 번호·금액·입금자) 1건,
     * 운영진 결제 알림이 deposit_after_close=Y 로 1회 나간다 (S7·S18)
     *
     * @scenario method=vbank_deposit_after_expired|vbank_deposit_after_cancelled
     *
     * @effects deposit_after_close_records_and_notifies_staff
     *
     * @return void 반환값 없음
     */
    public function test_deposit_after_close_records_and_notifies(): void
    {
        $checkout = app(PersonalPaymentCheckoutService::class);

        foreach ([PersonalPaymentStatusEnum::EXPIRED, PersonalPaymentStatusEnum::CANCELLED] as $closedAs) {
            $payment = $this->closedVbank($closedAs);

            $this->assertTrue($checkout->recordDeposit($payment->payment_number, $this->pg, 5000, 'VB-'.$payment->id, '홍길동'));

            $this->assertSame($closedAs, $payment->fresh()->status, '결제 완료로 바꾸지 않는다');
            $this->assertSame(0, $payment->transactions()->where('status', 'paid')->count());
            $logs = ActivityLog::where('loggable_type', $payment->getMorphClass())->where('loggable_id', $payment->id)->where('action', 'personal_payment.deposit_after_close')->get();
            $this->assertCount(1, $logs, $closedAs->value);
            $this->assertSame('VB-'.$payment->id, $logs[0]->properties['transaction_id']);
            $this->assertSame(5000.0, (float) $logs[0]->properties['amount']);
            $this->assertSame('홍길동', $logs[0]->properties['depositor_name']);
            $this->assertSame($closedAs->value, $logs[0]->properties['status']);

            Notification::assertSentTo($this->staff, GenericNotification::class, fn (GenericNotification $n) => $n->getType() === 'personal_payment_paid_admin'
                && ($n->getData()['payment_number'] ?? null) === $payment->payment_number
                && ($n->getData()['deposit_after_close'] ?? null) === 'Y');
        }

        // 건마다 한 번의 발송 묶음(정의의 템플릿 채널 수만큼 알림 객체) — 두 건 모두 같은 수
        $perPayment = Notification::sent($this->staff, GenericNotification::class)
            ->countBy(fn (GenericNotification $n) => $n->getData()['payment_number'] ?? '')->values()->all();
        $this->assertCount(2, $perPayment);
        $this->assertSame($perPayment[0], $perPayment[1]);
    }

    /**
     * 대조 — 기한 안에 들어온 정상 입금은 결제 완료가 되고 운영진 알림의 기한 후 입금 변수는 비어 있다 (S18)
     *
     * @scenario method=vbank_deposit_in_time
     *
     * @effects deposit_after_close_records_and_notifies_staff
     *
     * @return void 반환값 없음
     */
    public function test_in_time_deposit_is_not_flagged(): void
    {
        [$payment] = $this->makePersonalPayment();
        PersonalPaymentTransaction::create([
            'personal_payment_id' => $payment->id, 'payment_method' => 'vbank', 'pg_provider' => $this->pg,
            'status' => PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT, 'amount' => 5000, 'pg_amount' => 5000, 'transaction_id' => 'VB-OK',
        ]);
        $payment->forceFill(['status' => PersonalPaymentStatusEnum::WAITING_DEPOSIT])->save();

        $this->assertTrue(app(PersonalPaymentCheckoutService::class)->recordDeposit($payment->payment_number, $this->pg, 5000, 'VB-OK', null));

        $this->assertSame(PersonalPaymentStatusEnum::PAID, $payment->fresh()->status);
        $this->assertSame(0, ActivityLog::where('loggable_id', $payment->id)->where('action', 'personal_payment.deposit_after_close')->count());
        Notification::assertSentTo($this->staff, GenericNotification::class, fn (GenericNotification $n) => $n->getType() === 'personal_payment_paid_admin'
            && ($n->getData()['deposit_after_close'] ?? null) === '');
    }

    /**
     * 기한은 지났는데 만료 명령이 아직 돌지 않은 입금 대기 건 — 상태가 아니라 기한 시각으로 판정해(S6) 기한 후 입금과 같은 길(S7):
     * 결제 완료로 바꾸지 않고 기록 행 1건과 운영진 알림 deposit_after_close=Y
     *
     * @scenario method=vbank_deposit_past_due_before_expire
     *
     * @effects deposit_after_close_records_and_notifies_staff
     *
     * @return void 반환값 없음
     */
    public function test_past_due_deposit_before_expire_command_is_treated_as_after_close(): void
    {
        [$payment] = $this->makePersonalPayment();
        PersonalPaymentTransaction::create([
            'personal_payment_id' => $payment->id, 'payment_method' => 'vbank', 'pg_provider' => $this->pg,
            'status' => PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT, 'amount' => 5000, 'pg_amount' => 5000, 'transaction_id' => 'VB-LATE',
        ]);
        $payment->forceFill(['status' => PersonalPaymentStatusEnum::WAITING_DEPOSIT, 'expires_at' => now()->subMinute()])->save();

        $this->assertTrue(app(PersonalPaymentCheckoutService::class)->recordDeposit($payment->payment_number, $this->pg, 5000, 'VB-LATE', '홍길동'));

        $this->assertSame(PersonalPaymentStatusEnum::WAITING_DEPOSIT, $payment->fresh()->status, '결제 완료로 바꾸지 않는다');
        $this->assertSame(1, ActivityLog::where('loggable_id', $payment->id)->where('action', 'personal_payment.deposit_after_close')->count());
        Notification::assertSentTo($this->staff, GenericNotification::class, fn (GenericNotification $n) => $n->getType() === 'personal_payment_paid_admin'
            && ($n->getData()['deposit_after_close'] ?? null) === 'Y');
    }
}
