<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Extension\HookManager;
use App\Models\ActivityLog;
use App\Models\User;
use Mockery;
use Mockery\MockInterface;
use Modules\Sirsoft\Ecommerce\DTO\MileageAdminDeductDto;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCheckoutService;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentRefundService;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentService;
use Modules\Sirsoft\Ecommerce\Services\UserMileageService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use ReflectionClass;

/**
 * 개인결제 마일리지(D13·D14) — 작성 칸 무시 조건·기본 적립 미리보기·적립 검증·재통보 멱등·적립 제외 설정·회수 부족분·
 * 사용 거절 코드·사용 규칙 422·환불 분배 운영자 지정·주문 마일리지 경로 미호출
 *
 * 시나리오 매니페스트: `tests/scenarios/personal-payment-checkout.yaml`
 */
class PersonalPaymentMileageTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    private const ADMIN = '/api/modules/sirsoft-ecommerce/admin/personal-payments';

    private const PUBLIC = '/api/modules/sirsoft-ecommerce/personal-payments/';

    /** @var array<int, float> PG 환불 호출 금액 */
    private array $refundCalls = [];

    /**
     * 마일리지를 켠 설정과 PG 승인·환불 흉내를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings(mileageEnabled: true);
        $this->refundCalls = [];
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.approve', fn (array $d, $p, PersonalPaymentTransaction $t, array $c) => array_merge($d, [
            'handled' => true, 'success' => true, 'status' => 'paid', 'transaction_id' => $c['paymentKey'] ?? 'TX', 'paid_amount' => (int) $t->pg_amount,
        ]));
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.refund', function (array $d, $p, $t, float $amount) {
            $this->refundCalls[] = $amount;

            return ['handled' => true, 'success' => true, 'transaction_id' => 'CN-'.count($this->refundCalls), 'error_code' => null, 'error_message' => null];
        });
    }

    /**
     * 마일리지 설정 일부를 바꿉니다.
     *
     * @param  array<string, mixed>  $values  덮어쓸 값
     * @param  array<string, mixed>  $rule  기본 통화 규칙 덮어쓰기
     * @return void 반환값 없음
     */
    private function mileageSettings(array $values, array $rule = []): void
    {
        $settings = app(EcommerceSettingsService::class);
        $mileage = $settings->getSettings('mileage');
        $mileage = array_merge($mileage, $values);
        if ($rule !== []) {
            $mileage['currency_rules'][0] = array_merge($mileage['currency_rules'][0], $rule);
        }
        $settings->saveSettings(['mileage' => $mileage]);
    }

    /**
     * 잔액을 가진 회원을 만듭니다.
     *
     * @param  int  $balance  잔액
     * @return User 회원
     */
    private function member(int $balance = 0): User
    {
        $member = User::factory()->create();
        if ($balance > 0) {
            app(UserMileageService::class)->systemEarn($member->id, MileageTransactionTypeEnum::ADMIN_EARN, $balance, 'test');
        }

        return $member;
    }

    /**
     * 회원 받는 사람 개인결제를 만들고 결제(카드)까지 끝냅니다.
     *
     * @param  User  $member  회원
     * @param  array<string, mixed>  $overrides  입력
     * @param  int  $mileage  사용 마일리지
     * @param  string  $method  결제수단
     * @return PersonalPayment 결제 완료 개인결제
     */
    private function paidBy(User $member, array $overrides, int $mileage = 0, string $method = 'card'): PersonalPayment
    {
        [$payment, $token] = $this->makePersonalPayment(array_merge(['recipient_type' => 'member', 'user_uuid' => $member->uuid], $overrides));
        $this->app['auth']->forgetGuards();
        $this->actingAs($member)->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => $method, 'expected_amount' => (float) $payment->amount, 'mileage_amount' => $mileage])->assertOk();

        return app(PersonalPaymentCheckoutService::class)->approve($payment->fresh(), ['paymentKey' => 'TX-'.$payment->id]);
    }

    /**
     * 이 개인결제의 마일리지 거래 합계(절댓값)를 셉니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  string  $type  거래 유형
     * @return float 합계
     */
    private function ledgerSum(PersonalPayment $payment, string $type): float
    {
        return abs((float) MileageTransaction::where('personal_payment_id', $payment->id)->where('type', $type)->sum('amount'));
    }

    /**
     * 마일리지가 꺼져 있으면 회원 건의 사용 허용·적립 칸을 무시하고, 비회원 건은 켜져 있어도 무시한다 (D13 · 백엔드 강제)
     *
     * @scenario mileage=disabled_fields_ignored|guest_fields_ignored
     *
     * @effects mileage_fields_ignored_when_disabled_or_guest
     *
     * @return void 반환값 없음
     */
    public function test_fields_ignored_when_disabled_or_guest(): void
    {
        $admin = $this->personalPaymentAdmin();
        $member = $this->member();

        // 비회원 건 — 마일리지가 켜져 있어도 두 칸은 저장되지 않는다
        $guest = $this->actingAs($admin)->postJson(self::ADMIN, $this->personalPaymentInput(['allow_mileage_use' => true, 'mileage_earn_amount' => 50]))->assertStatus(201);
        $row = PersonalPayment::where('payment_number', $guest->json('data.payment_number'))->firstOrFail();
        $this->assertFalse((bool) $row->allow_mileage_use);
        $this->assertSame(0.0, (float) $row->mileage_earn_amount);

        // 마일리지 꺼짐 — 회원 건도 두 칸을 무시한다
        $this->mileageSettings(['enabled' => false]);
        $off = $this->postJson(self::ADMIN, $this->personalPaymentInput(['recipient_type' => 'member', 'user_uuid' => $member->uuid, 'allow_mileage_use' => true, 'mileage_earn_amount' => 50]))->assertStatus(201);
        $row = PersonalPayment::where('payment_number', $off->json('data.payment_number'))->firstOrFail();
        $this->assertFalse((bool) $row->allow_mileage_use);
        $this->assertSame(0.0, (float) $row->mileage_earn_amount);

        // 대조: 켜져 있고 회원이면 저장된다
        $this->mileageSettings(['enabled' => true]);
        $on = $this->postJson(self::ADMIN, $this->personalPaymentInput(['recipient_type' => 'member', 'user_uuid' => $member->uuid, 'allow_mileage_use' => true, 'mileage_earn_amount' => 50]))->assertStatus(201);
        $row = PersonalPayment::where('payment_number', $on->json('data.payment_number'))->firstOrFail();
        $this->assertTrue((bool) $row->allow_mileage_use);
        $this->assertSame(50.0, (float) $row->mileage_earn_amount);
    }

    /**
     * 기본 적립 미리보기는 적립률 × 금액을 기본 통화 규칙의 반올림 단위·방식으로 다듬는다 (D13)
     *
     * @scenario mileage=earn_preview
     *
     * @effects mileage_earn_preview_follows_rounding_rule
     *
     * @return void 반환값 없음
     */
    public function test_earn_preview_rounding(): void
    {
        $this->actingAs($this->personalPaymentAdmin());
        $preview = fn () => $this->getJson(self::ADMIN.'/mileage-earn-preview?amount=12345')->assertOk()->json('data.amount');

        // 12,345 × 1.5% = 185.175
        $this->mileageSettings(['default_earn_rate' => 1.5], ['earn_rounding_unit' => '10', 'earn_rounding_method' => 'floor']);
        $this->assertSame(180, $preview());
        $this->mileageSettings([], ['earn_rounding_unit' => '10', 'earn_rounding_method' => 'round']);
        $this->assertSame(190, $preview());
        $this->mileageSettings([], ['earn_rounding_unit' => '100', 'earn_rounding_method' => 'ceil']);
        $this->assertSame(200, $preview());
        $this->mileageSettings([], ['earn_rounding_unit' => '1', 'earn_rounding_method' => 'floor']);
        $this->assertSame(185, $preview());

        $this->mileageSettings(['enabled' => false]);
        $this->assertSame(0, $preview());
        $this->assertFalse($this->getJson(self::ADMIN.'/mileage-earn-preview?amount=12345')->json('data.enabled'));
    }

    /**
     * 적립 마일리지는 0~요청 금액만 받는다 — 음수·금액 초과는 422 (D13)
     *
     * @scenario mileage=earn_validation
     *
     * @effects mileage_earn_amount_validated
     *
     * @return void 반환값 없음
     */
    public function test_earn_amount_validation(): void
    {
        $member = $this->member();
        $this->actingAs($this->personalPaymentAdmin());
        $input = fn (int $earn) => $this->personalPaymentInput(['recipient_type' => 'member', 'user_uuid' => $member->uuid, 'amount' => 5000, 'mileage_earn_amount' => $earn]);

        $this->postJson(self::ADMIN, $input(-1))->assertStatus(422)->assertJsonValidationErrors('mileage_earn_amount');
        $this->postJson(self::ADMIN, $input(5001))->assertStatus(422)->assertJsonValidationErrors('mileage_earn_amount');
        $this->postJson(self::ADMIN, $input(0))->assertStatus(201);
        $this->postJson(self::ADMIN, $input(5000))->assertStatus(201);
    }

    /**
     * 결제 완료 적립은 건당 1회 — 가상계좌 입금 통보가 두 번 와도 적립 행은 하나다 (D13)
     *
     * @scenario mileage=earn_idempotent
     *
     * @effects mileage_earn_once_on_repeated_notification
     *
     * @return void 반환값 없음
     */
    public function test_earn_once_on_repeated_deposit_notification(): void
    {
        $member = $this->member();
        [$payment, $token] = $this->makePersonalPayment(['recipient_type' => 'member', 'user_uuid' => $member->uuid, 'mileage_earn_amount' => 70]);
        $this->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'vbank', 'expected_amount' => 5000])->assertOk();
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.approve', fn (array $d) => array_merge($d, [
            'handled' => true, 'success' => true, 'status' => 'waiting_deposit', 'transaction_id' => 'VB-E', 'paid_amount' => 5000,
            'vbank' => ['bank_name' => '국민', 'account_number' => '999', 'account_holder' => '상점', 'due_at' => now()->addDay()->toIso8601String()],
        ]), 20);
        $checkout = app(PersonalPaymentCheckoutService::class);
        $checkout->approve($payment->fresh(), ['paymentKey' => 'VB-E']);

        $this->assertTrue($checkout->recordDeposit($payment->payment_number, $this->pg, 5000, 'VB-E', null));
        $this->assertTrue($checkout->recordDeposit($payment->payment_number, $this->pg, 5000, 'VB-E', null));

        $this->assertSame(1, MileageTransaction::where('personal_payment_id', $payment->id)->where('type', 'personal_payment_earn')->count());
        $this->assertSame(70.0, $this->ledgerSum($payment, 'personal_payment_earn'));
        $this->assertSame(70, app(UserMileageService::class)->availableBalance($member->id));
    }

    /**
     * 적립 제외 — 제외 수단으로 결제했거나, 「포인트 쓰면 적립 안 함」이 켜졌는데 포인트를 썼으면 적립하지 않는다 (D13)
     *
     * @scenario mileage=no_earn_method|no_earn_points_used
     *
     * @effects mileage_earn_skipped_by_site_rules
     *
     * @return void 반환값 없음
     */
    public function test_earn_skipped_by_site_rules(): void
    {
        $member = $this->member(10000);
        $this->mileageSettings(['no_earn_payment_methods' => ['phone']]);
        $byPhone = $this->paidBy($member, ['mileage_earn_amount' => 50], 0, 'phone');
        $this->assertSame(0, MileageTransaction::where('personal_payment_id', $byPhone->id)->where('type', 'personal_payment_earn')->count());

        $this->mileageSettings(['no_earn_payment_methods' => [], 'no_earn_when_points_used' => true]);
        $withPoints = $this->paidBy($member, ['amount' => 8000, 'allow_mileage_use' => true, 'mileage_earn_amount' => 50], 1000);
        $this->assertSame(0, MileageTransaction::where('personal_payment_id', $withPoints->id)->where('type', 'personal_payment_earn')->count());
        $this->assertSame('points_used', ActivityLog::where('loggable_id', $withPoints->id)->where('action', 'personal_payment.paid')->first()?->properties['mileage_earn_skipped_reason'] ?? null);

        // 대조: 포인트 없이 카드로 결제하면 적립된다
        $plain = $this->paidBy($member, ['mileage_earn_amount' => 50]);
        $this->assertSame(50.0, $this->ledgerSum($plain, 'personal_payment_earn'));
    }

    /**
     * 회수 부족분 — 잔액보다 회수할 양이 크면 잔액까지만 회수하고 잔액은 음수가 되지 않는다 (N-1)
     *
     * @scenario mileage=reclaim_shortfall
     *
     * @effects mileage_reclaim_capped_at_balance
     *
     * @return void 반환값 없음
     */
    public function test_reclaim_shortfall_capped_at_balance(): void
    {
        $member = $this->member();
        $payment = $this->paidBy($member, ['amount' => 8000, 'mileage_earn_amount' => 800]);
        $this->assertSame(800, app(UserMileageService::class)->availableBalance($member->id));

        $admin = $this->personalPaymentAdmin();
        app(UserMileageService::class)->adminDeduct($member->id, new MileageAdminDeductDto(amount: 600, currency: 'KRW', grantedBy: $admin->id, memo: '사용'));
        $this->assertSame(200, app(UserMileageService::class)->availableBalance($member->id));

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->postJson(self::ADMIN.'/'.$payment->payment_number.'/refunds', ['amount' => 8000])->assertStatus(201);

        $this->assertSame(200.0, $this->ledgerSum($payment, 'personal_payment_earn_cancel'));
        $this->assertSame(0, app(UserMileageService::class)->availableBalance($member->id));
        $this->assertSame(200.0, (float) $payment->fresh()->mileage_earn_reclaimed_amount);
        $log = ActivityLog::where('loggable_id', $payment->id)->where('action', 'personal_payment.refund')->firstOrFail();
        $this->assertSame(600.0, (float) $log->properties['mileage_reclaim_shortfall']);
    }

    /**
     * 사용 — 사용 허용 안 된 건은 본인이어도 403 mileage_not_allowed, 최소·단위·최대 위반과 잔액 부족은 422 (D14)
     *
     * @scenario mileage=not_allowed|min_use|use_unit|max_use|insufficient_balance
     *
     * @effects mileage_use_rules_enforced
     *
     * @return void 반환값 없음
     */
    public function test_use_rules(): void
    {
        $member = $this->member(1500);
        [, $closedToken] = $this->makePersonalPayment(['recipient_type' => 'member', 'user_uuid' => $member->uuid, 'amount' => 8000, 'allow_mileage_use' => false]);
        $this->actingAs($member)->postJson(self::PUBLIC.$closedToken.'/pay', ['payment_method' => 'card', 'expected_amount' => 8000, 'mileage_amount' => 1000])
            ->assertStatus(403)->assertJsonPath('data.code', 'mileage_not_allowed');

        // 배포 기본 규칙: 최소 1,000 · 단위 10 · 최대 고정 50,000 → 최대를 1,200 으로 낮춰 상한 위반을 만든다
        $this->mileageSettings([], ['min_use_amount' => 1000, 'use_unit' => 10, 'max_use_type' => 'fixed', 'max_use_value' => 1200]);
        [$payment, $token] = $this->makePersonalPayment(['recipient_type' => 'member', 'user_uuid' => $member->uuid, 'amount' => 8000, 'allow_mileage_use' => true]);
        $pay = fn (int $mileage) => $this->actingAs($member)->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 8000, 'mileage_amount' => $mileage]);

        $pay(500)->assertStatus(422)->assertJsonPath('data.code', 'mileage_invalid');
        $pay(1005)->assertStatus(422)->assertJsonPath('data.code', 'mileage_invalid');
        $pay(1300)->assertStatus(422)->assertJsonPath('data.code', 'mileage_invalid');

        $this->mileageSettings([], ['max_use_value' => 50000]);
        $pay(2000)->assertStatus(422)->assertJsonPath('data.code', 'mileage_invalid');

        $this->assertSame(0, MileageTransaction::where('personal_payment_id', $payment->id)->count(), '거절된 시도는 보류 차감을 남기지 않는다');
        $this->assertSame(1500, app(UserMileageService::class)->availableBalance($member->id));

        // 대조: 규칙 안의 사용은 통과
        $pay(1000)->assertOk();
    }

    /**
     * 환불 분배 운영자 지정 — mileage_restore_amount 로 마일리지 복원 몫을 정하면 나머지만 PG 로 돌려준다, 범위 밖은 422 (N-2)
     *
     * @scenario mileage=refund_split_operator
     *
     * @effects mileage_refund_split_by_operator
     *
     * @return void 반환값 없음
     */
    public function test_refund_split_by_operator(): void
    {
        $member = $this->member(10000);
        $payment = $this->paidBy($member, ['amount' => 8000, 'allow_mileage_use' => true], 3000);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->personalPaymentAdmin());

        $this->postJson(self::ADMIN.'/'.$payment->payment_number.'/refunds', ['amount' => 4000, 'mileage_restore_amount' => 3500])
            ->assertStatus(422)->assertJsonPath('data.code', 'refund_split_invalid');

        $this->postJson(self::ADMIN.'/'.$payment->payment_number.'/refunds', ['amount' => 4000, 'mileage_restore_amount' => 3000])->assertStatus(201);

        $this->assertSame([1000.0], $this->refundCalls, 'PG 몫은 4,000 − 3,000');
        $this->assertSame(3000.0, $this->ledgerSum($payment, 'personal_payment_use_restore'));
        $this->assertSame(10000, app(UserMileageService::class)->availableBalance($member->id));
    }

    /**
     * 주문 마일리지 경로 미호출 — 사용·결제·적립·환불 내내 주문용 메서드는 0회, 개인결제 메서드만 탄다 (D1)
     *
     * @scenario mileage=order_path_untouched
     *
     * @effects mileage_order_paths_never_called
     *
     * @return void 반환값 없음
     */
    public function test_order_mileage_paths_never_called(): void
    {
        $member = $this->member(10000);
        $reflection = new ReflectionClass(UserMileageService::class);
        $args = array_map(fn (\ReflectionParameter $p) => app($p->getType()->getName()), $reflection->getConstructor()->getParameters());
        /** @var UserMileageService&MockInterface $spy */
        $spy = Mockery::mock(UserMileageService::class, $args)->makePartial();
        foreach (['earnForOrderOption', 'deductFifo', 'restoreForCancel', 'restoreForRefund', 'creditForRefund', 'restoreForFailedPayment', 'cancelEarnForOption', 'deductForReactivation', 'deductForClaimPayment', 'restoreForClaimPayment'] as $orderMethod) {
            $spy->shouldNotReceive($orderMethod);
        }
        $spy->shouldReceive('deductForPersonalPayment')->once()->passthru();
        $spy->shouldReceive('earnForPersonalPayment')->once()->passthru();
        $spy->shouldReceive('cancelEarnForPersonalPayment')->once()->passthru();
        $this->app->instance(UserMileageService::class, $spy);
        foreach ([PersonalPaymentService::class, PersonalPaymentCheckoutService::class, PersonalPaymentRefundService::class] as $service) {
            $this->app->forgetInstance($service);
        }

        $payment = $this->paidBy($member, ['amount' => 8000, 'allow_mileage_use' => true, 'mileage_earn_amount' => 80], 3000);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->personalPaymentAdmin())->postJson(self::ADMIN.'/'.$payment->payment_number.'/refunds', ['amount' => 2000])->assertStatus(201);

        $this->assertSame(0, MileageTransaction::where('personal_payment_id', $payment->id)->whereNotNull('order_id')->count());
        $this->assertSame(80.0, $this->ledgerSum($payment, 'personal_payment_earn'));
    }
}
