<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Extension\HookManager;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PersonalPaymentLookup;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Exceptions\PersonalPaymentException;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentCashReceipt;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCheckoutService;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentService;
use Modules\Sirsoft\Ecommerce\Services\UserMileageService;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentCallback;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentRedirect;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentReturnTicket;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentUrl;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 개인결제 검증 라운드 결함 수정 — 첫 시도 복귀 주소·이중 승인 void 와 보류 마일리지 복원·순 사용액·완료 직전 훅·
 * 과세 분할·DTO 받는 사람·현금영수증 팩토리, 그리고 계획서 8절에서 시험이 없던 단언(M18~M21·M24·A4·A6·A7)
 *
 * 시나리오 매니페스트: `tests/scenarios/personal-payment-checkout.yaml`
 */
class PersonalPaymentValidationFixesTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    private const PUBLIC = '/api/modules/sirsoft-ecommerce/personal-payments/';

    private const ADMIN = '/api/modules/sirsoft-ecommerce/admin/personal-payments/';

    /**
     * 결제수단·개인결제 설정을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings(mileageEnabled: true);
    }

    /**
     * PG 승인 필터를 흉내 냅니다.
     *
     * @param  array<string, mixed>  $result  승인 결과 (handled·success 는 기본 true)
     * @param  callable|null  $before  결과를 돌려주기 전에 부를 함수 (경합 흉내)
     * @return void 반환값 없음
     */
    private function fakeApprove(array $result = [], ?callable $before = null): void
    {
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.approve', function (array $default, PersonalPayment $p, PersonalPaymentTransaction $t, array $callback) use ($result, $before) {
            if ($before !== null) {
                $before($p, $t);
            }

            return array_merge($default, ['handled' => true, 'success' => true, 'status' => 'paid', 'transaction_id' => $callback['paymentKey'] ?? 'TX1', 'paid_amount' => (int) $t->pg_amount], $result);
        });
    }

    /**
     * void_approval 필터를 흉내 내고 불린 승인 번호를 모읍니다.
     *
     * @param  array<int, string|null>  $voids  불린 승인 번호 (참조)
     * @return void 반환값 없음
     */
    private function captureVoids(array &$voids): void
    {
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.void_approval', function ($default, $p, $t, $callback, $approve) use (&$voids) {
            $voids[] = $approve['transaction_id'] ?? null;

            return ['handled' => true, 'success' => true];
        });
    }

    /**
     * 마일리지를 가진 회원과 그 회원이 받는 개인결제를 만듭니다.
     *
     * @param  array<string, mixed>  $overrides  입력 덮어쓰기
     * @return array{0: User, 1: PersonalPayment, 2: string} [회원, 개인결제, 토큰]
     */
    private function memberPayment(array $overrides = []): array
    {
        $member = User::factory()->create();
        app(UserMileageService::class)->systemEarn($member->id, MileageTransactionTypeEnum::ADMIN_EARN, 10000, 'test');
        [$payment, $token] = $this->makePersonalPayment(array_merge([
            'recipient_type' => 'member', 'user_uuid' => $member->uuid, 'amount' => 8000, 'allow_mileage_use' => true, 'mileage_earn_amount' => 80,
        ], $overrides));

        return [$member, $payment, $token];
    }

    /**
     * 이 개인결제의 마일리지 거래 합계(절대값)를 유형별로 셉니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  string  $type  유형
     * @return array{0: float, 1: int} [합계, 건수]
     */
    private function ledger(PersonalPayment $payment, string $type): array
    {
        $rows = MileageTransaction::where('personal_payment_id', $payment->id)->where('type', $type);

        return [(float) abs((clone $rows)->sum('amount')), (clone $rows)->count()];
    }

    /**
     * 보류 3,000P 가 한 번만 돌아왔고 사용액(순 사용)이 0 으로 돌아갔는지 확인합니다.
     *
     * @param  User  $member  회원
     * @param  PersonalPayment  $payment  개인결제
     * @return void 반환값 없음
     */
    private function assertHoldRestoredOnce(User $member, PersonalPayment $payment): void
    {
        $this->assertSame([3000.0, 1], $this->ledger($payment, 'personal_payment_use_restore'), '보류는 한 번만 돌려준다');
        $this->assertSame(10000, app(UserMileageService::class)->availableBalance($member->id));
        $this->assertSame(0.0, (float) $payment->fresh()->mileage_used_amount, '돌려준 보류는 사용액에서 빠진다(순 사용)');
        $this->assertSame(0.0, (float) $payment->fresh()->mileage_use_restored_amount, '환불 복원 칸은 건드리지 않는다');
    }

    /**
     * C1 — 쿠키 없는 첫 결제 시작 응답의 return_url 은 결제 링크(?pp_result=cancelled)다. 서명 없는 실패·닫힘 복귀의 표 검사는 그대로다
     *
     * @scenario pay_guard=first_attempt_return_url
     *
     * @effects pay_start_return_url_is_payment_link
     *
     * @return void 반환값 없음
     */
    public function test_first_pay_return_url_is_payment_link_while_unsigned_returns_stay_guarded(): void
    {
        [$payment, $token] = $this->makePersonalPayment();

        $response = $this->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 5000])->assertOk();

        $this->assertSame(PersonalPaymentUrl::link($token).'?pp_result=cancelled', $response->json('data.pg_payment_data.return_url'));

        // 표 없는 제3자(번호만 앎)의 실패·닫힘 복귀는 여전히 링크 토큰을 받지 못한다
        $this->app['request']->cookies->remove(PersonalPaymentReturnTicket::COOKIE);
        $fresh = $payment->fresh();
        $this->assertStringNotContainsString($token, PersonalPaymentRedirect::fail($fresh, 'X'));
        $this->assertStringNotContainsString($token, PersonalPaymentRedirect::cancelled($fresh));
    }

    /**
     * C3·M21·A4 — 이미 결제된 건에 두 번째 승인: void_approval 이 실제로 불리고, 그 시도의 보류 마일리지를 1회 돌려주며 시도를 닫는다.
     * 결제 완료 경합(:478 — 승인 도중 다른 승인이 먼저 끝냄)도 같다
     *
     * @scenario approve=double_void_restore|race_void_restore
     *
     * @effects double_approval_void_restores_held_mileage
     *
     * @return void 반환값 없음
     */
    public function test_double_approval_voids_and_restores_held_mileage_once(): void
    {
        $voids = [];
        $this->captureVoids($voids);
        $checkout = app(PersonalPaymentCheckoutService::class);

        // ① 이미 결제됨(다른 거래 TX-A) + 보류 3,000P 를 든 진행 중 시도 → 두 번째 승인 TX-B
        [$member, $payment, $token] = $this->memberPayment();
        $this->actingAs($member)->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 8000, 'mileage_amount' => 3000])->assertOk();
        $attempt = $payment->transactions()->where('status', 'in_progress')->firstOrFail();
        PersonalPaymentTransaction::factory()->create(['personal_payment_id' => $payment->id, 'status' => PersonalPaymentTransactionStatusEnum::PAID, 'transaction_id' => 'TX-A', 'pg_provider' => $this->pg, 'paid_at' => now()]);
        $payment->forceFill(['status' => PersonalPaymentStatusEnum::PAID, 'paid_at' => now()])->save();

        foreach ([1, 2] as $round) {
            try {
                $checkout->approve($payment->fresh(), ['paymentKey' => 'TX-B']);
                $this->fail('이중 승인이 통과했다');
            } catch (PersonalPaymentException $e) {
                $this->assertSame('already_paid', $e->getErrorCode());
            }
        }

        $this->assertSame(['TX-B'], $voids, 'void_approval 이 두 번째 승인 번호로 불린다(시도를 닫은 뒤 재전송은 다시 부르지 않는다)');
        $this->assertSame(PersonalPaymentTransactionStatusEnum::CANCELLED, $attempt->fresh()->status);
        $this->assertSame([3000.0, 1], $this->ledger($payment, 'personal_payment_use_restore'));
        $this->assertSame('void', MileageTransaction::where('personal_payment_id', $payment->id)->where('type', 'personal_payment_use_restore')->first()->metadata['reason'] ?? null);

        // ② 경합: 승인 필터가 도는 동안 다른 승인이 먼저 결제를 끝냄 → complete 가 null → void + 복원
        $this->app['auth']->forgetGuards();
        $voids = [];
        [$member2, $payment2, $token2] = $this->memberPayment();
        $this->actingAs($member2)->postJson(self::PUBLIC.$token2.'/pay', ['payment_method' => 'card', 'expected_amount' => 8000, 'mileage_amount' => 3000])->assertOk();
        $this->fakeApprove([], function (PersonalPayment $p) {
            PersonalPayment::whereKey($p->id)->update(['status' => PersonalPaymentStatusEnum::PAID->value]);
        });

        try {
            $checkout->approve($payment2->fresh(), ['paymentKey' => 'TX-RACE']);
            $this->fail('경합 승인이 통과했다');
        } catch (PersonalPaymentException $e) {
            $this->assertSame('already_paid', $e->getErrorCode());
        }

        $this->assertSame(['TX-RACE'], $voids);
        $this->assertSame(0, $payment2->transactions()->where('status', 'in_progress')->count());
        $this->assertHoldRestoredOnce($member2, $payment2);
    }

    /**
     * C4 — 3,000P 로 시작 → 창 닫힘 → 마일리지 없이 다시 결제 완료: 상세의 사용 0·복원 0, 「마일리지 사용 시 적립 제외」가 켜져 있어도 적립 80
     *
     * @scenario mileage=window_closed_then_paid_without_mileage
     *
     * @effects restored_hold_is_not_counted_as_used
     *
     * @return void 반환값 없음
     */
    public function test_restored_hold_is_not_counted_as_used_and_does_not_block_earn(): void
    {
        $settings = app(EcommerceSettingsService::class);
        $mileage = $settings->getSettings('mileage');
        $mileage['no_earn_when_points_used'] = true;
        $settings->saveSettings(['mileage' => $mileage]);

        [$member, $payment, $token] = $this->memberPayment();
        $this->actingAs($member)->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 8000, 'mileage_amount' => 3000])->assertOk();
        $this->assertSame(3000.0, (float) $payment->fresh()->mileage_used_amount, '보류 중에는 사용액에 든다');
        $this->postJson(self::PUBLIC.$token.'/window-closed', ['code' => 'USER_CANCEL'])->assertOk()->assertJsonPath('data.closed', true);

        $this->actingAs($member)->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 8000])->assertOk();
        $this->fakeApprove();
        app(PersonalPaymentCheckoutService::class)->approve($payment->fresh(), ['paymentKey' => 'TX-NET']);

        $this->app['auth']->forgetGuards();
        $detail = $this->actingAs($this->personalPaymentAdmin())->getJson(self::ADMIN.$payment->payment_number)->assertOk();
        $this->assertSame(0, (int) $detail->json('data.mileage.used_amount'));
        $this->assertSame(0, (int) $detail->json('data.mileage.use_restored_amount'));
        $this->assertSame(80, (int) $detail->json('data.mileage.earned_amount'));
        $this->assertSame([80.0, 1], $this->ledger($payment, 'personal_payment_earn'));
        $this->assertSame(10000 + 80, app(UserMileageService::class)->availableBalance($member->id));
    }

    /**
     * M18 — 승인 실패 시 보류 복원 1회 (다시 와도 두 번 돌려주지 않는다)
     *
     * @scenario mileage=failed_restore
     *
     * @effects held_mileage_restored_once_per_close_path
     *
     * @return void 반환값 없음
     */
    public function test_failed_approval_restores_held_mileage_once(): void
    {
        [$member, $payment, $token] = $this->memberPayment();
        $this->actingAs($member)->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 8000, 'mileage_amount' => 3000])->assertOk();
        $this->fakeApprove(['success' => false, 'error_code' => 'PG_DECLINED']);
        $checkout = app(PersonalPaymentCheckoutService::class);

        foreach (['payment_failed', 'not_payable'] as $expected) {
            try {
                $checkout->approve($payment->fresh(), ['paymentKey' => 'TX-F']);
                $this->fail('실패 승인이 통과했다');
            } catch (PersonalPaymentException $e) {
                $this->assertSame($expected, $e->getErrorCode());
            }
        }

        $this->assertSame(PersonalPaymentStatusEnum::PENDING, $payment->fresh()->status);
        $this->assertHoldRestoredOnce($member, $payment);
    }

    /**
     * M19 — 입금 대기(무통장)로 보류를 든 채 기한 만료 → 복원 1회 (명령 재실행에도 1회)
     *
     * @scenario mileage=expired_restore
     *
     * @effects held_mileage_restored_once_per_close_path
     *
     * @return void 반환값 없음
     */
    public function test_expire_restores_held_mileage_once(): void
    {
        [$member, $payment, $token] = $this->memberPayment();
        $this->actingAs($member)->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'dbank', 'expected_amount' => 8000, 'mileage_amount' => 3000])->assertOk();
        $this->assertSame(PersonalPaymentStatusEnum::WAITING_DEPOSIT, $payment->fresh()->status);
        PersonalPayment::whereKey($payment->id)->update(['expires_at' => now()->subMinute()]);

        $this->artisan('sirsoft-ecommerce:expire-personal-payments')->assertSuccessful();
        $this->artisan('sirsoft-ecommerce:expire-personal-payments')->assertSuccessful();

        $this->assertSame(PersonalPaymentStatusEnum::EXPIRED, $payment->fresh()->status);
        $this->assertHoldRestoredOnce($member, $payment);
    }

    /**
     * M20 — 입금 대기(무통장)로 보류를 든 채 결제 전 취소 → 복원 1회 (두 번째 취소는 409, 복원 없음)
     *
     * @scenario mileage=cancelled_restore
     *
     * @effects held_mileage_restored_once_per_close_path
     *
     * @return void 반환값 없음
     */
    public function test_cancel_before_payment_restores_held_mileage_once(): void
    {
        [$member, $payment, $token] = $this->memberPayment();
        $this->actingAs($member)->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'dbank', 'expected_amount' => 8000, 'mileage_amount' => 3000])->assertOk();
        $service = app(PersonalPaymentService::class);

        $service->cancel($payment->fresh(), null);
        try {
            $service->cancel($payment->fresh(), null);
            $this->fail('취소된 건을 다시 취소했다');
        } catch (PersonalPaymentException $e) {
            $this->assertSame('not_cancellable', $e->getErrorCode());
        }

        $this->assertSame(PersonalPaymentStatusEnum::CANCELLED, $payment->fresh()->status);
        $this->assertHoldRestoredOnce($member, $payment);
    }

    /**
     * A7·M24 — PG 결제 데이터의 과세 분할: 과세(tax_amount = 부가세 포함 결제액, vat = 결제액/11 버림)·면세(전액 면세)·마일리지 사용(PG 결제분 기준)
     *
     * @scenario tax=taxable|tax_free|taxable_with_mileage
     *
     * @effects pg_payment_data_tax_split
     *
     * @return void 반환값 없음
     */
    public function test_pg_payment_data_tax_split(): void
    {
        [, $taxableToken] = $this->makePersonalPayment(['amount' => 5500]);
        $taxable = $this->postJson(self::PUBLIC.$taxableToken.'/pay', ['payment_method' => 'card', 'expected_amount' => 5500])->assertOk()->json('data.pg_payment_data');
        $this->assertSame([5500, 5500, 500, null], [$taxable['amount'], $taxable['tax_amount'], $taxable['vat_amount'], $taxable['tax_free_amount']]);

        [, $freeToken] = $this->makePersonalPayment(['amount' => 5500, 'tax_type' => 'tax_free']);
        $free = $this->postJson(self::PUBLIC.$freeToken.'/pay', ['payment_method' => 'card', 'expected_amount' => 5500])->assertOk()->json('data.pg_payment_data');
        $this->assertSame([5500, 0, 0, 5500], [$free['amount'], $free['tax_amount'], $free['vat_amount'], $free['tax_free_amount']]);

        [$member, , $token] = $this->memberPayment();
        $withMileage = $this->actingAs($member)->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 8000, 'mileage_amount' => 3000])->assertOk()->json('data.pg_payment_data');
        // 8,000 − 3,000P = 5,000 → 부가세 floor(5000/11) = 454
        $this->assertSame([5000, 5000, 454, null], [$withMileage['amount'], $withMileage['tax_amount'], $withMileage['vat_amount'], $withMileage['tax_free_amount']]);
    }

    /**
     * A4(훅)·A6 — 승인 경로: before_payment_complete 1회(결제 대기 상태에서) → after_payment_complete 1회, 재전송·이중 승인에는 다시 나가지 않는다
     *
     * @scenario approve=paid|replay
     *
     * @effects payment_complete_hooks_fire_once
     *
     * @return void 반환값 없음
     */
    public function test_payment_complete_hooks_fire_once_on_approval(): void
    {
        [$payment, $token] = $this->makePersonalPayment();
        $this->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 5000])->assertOk();
        $this->fakeApprove();
        $voids = [];
        $this->captureVoids($voids);
        $events = [];
        HookManager::addAction('sirsoft-ecommerce.personal_payment.before_payment_complete', function (PersonalPayment $p, PersonalPaymentTransaction $t, array $result) use (&$events) {
            $events[] = ['before', $p->status->value, $t->status->value, $result['transaction_id'] ?? null];
        });
        HookManager::addAction('sirsoft-ecommerce.personal_payment.after_payment_complete', function (PersonalPayment $p) use (&$events) {
            $events[] = ['after', $p->status->value];
        });

        $checkout = app(PersonalPaymentCheckoutService::class);
        $checkout->approve($payment->fresh(), ['paymentKey' => 'TX-H']);
        $checkout->approve($payment->fresh(), ['paymentKey' => 'TX-H']);
        try {
            $checkout->approve($payment->fresh(), ['paymentKey' => 'TX-OTHER']);
        } catch (PersonalPaymentException) {
        }

        $this->assertSame([['before', 'pending', 'in_progress', 'TX-H'], ['after', 'paid']], $events);
    }

    /**
     * A7(리다이렉트) — 승인 콜백 성공은 표 없이도 결제 링크 ?pp_result=success 로 돌아간다(서명된 경로)
     *
     * @scenario approve=paid
     *
     * @effects success_redirect_is_payment_link
     *
     * @return void 반환값 없음
     */
    public function test_success_redirect_goes_to_payment_link(): void
    {
        [$payment, $token] = $this->makePersonalPayment();
        $this->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 5000])->assertOk();
        $this->fakeApprove();
        $this->app['request']->cookies->remove(PersonalPaymentReturnTicket::COOKIE);

        $redirect = PersonalPaymentCallback::approveAndRedirect($payment->fresh(), ['paymentKey' => 'TX-S']);

        $this->assertStringEndsWith(PersonalPaymentUrl::link($token).'?pp_result=success', $redirect->getTargetUrl());
        $this->assertSame(PersonalPaymentStatusEnum::PAID, $payment->fresh()->status);
    }

    /**
     * A15·A5 — 브리지 DTO 에 받는 사람(이름·회원 여부), 현금영수증 팩토리가 모델을 만든다
     *
     * @scenario view=valid
     *
     * @effects bridge_record_carries_recipient
     *
     * @return void 반환값 없음
     */
    public function test_bridge_record_carries_recipient_and_cash_receipt_factory(): void
    {
        $bridge = app(PersonalPaymentLookup::class);
        [$guestPayment] = $this->makePersonalPayment();
        [, $memberPayment] = $this->memberPayment();

        $guest = $bridge->describePersonalPayment($guestPayment);
        $this->assertSame('홍길동', $guest->recipientName);
        $this->assertFalse($guest->recipientIsMember);
        $this->assertTrue($bridge->describePersonalPayment($memberPayment)->recipientIsMember);

        $receipt = PersonalPaymentCashReceipt::factory()->create(['personal_payment_id' => $guestPayment->id]);
        $this->assertSame($guestPayment->id, $receipt->personalPayment->id);
    }

    /**
     * PG 결제창이 스스로 발급한 현금영수증은 이력에 기록만 하고 자동 발급 필터를 부르지 않는다 (4-F — 이중 발급 방지).
     * 대조: 결제창 발급이 없으면 고객 신청분을 자동 발급한다.
     *
     * @scenario cash_receipt=pg_issued_recorded
     *
     * @effects pg_issued_cash_receipt_recorded_without_reissue
     *
     * @return void 반환값 없음
     */
    public function test_pg_issued_cash_receipt_is_recorded_without_auto_issue(): void
    {
        $settings = app(EcommerceSettingsService::class);
        HookManager::addFilter('sirsoft-ecommerce.cash_receipt.registered_providers', fn (array $p) => [...$p, ['id' => 'testcr', 'name' => 'Test CR']]);
        $order = $settings->getSettings('order_settings');
        $order['cash_receipt_provider'] = 'testcr';
        $settings->saveSettings(['order_settings' => $order]);
        $issueCalls = 0;
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.cash_receipt_issue', function (array $d) use (&$issueCalls) {
            $issueCalls++;

            return ['success' => true, 'receipt_key' => 'RK-AUTO', 'receipt_url' => null, 'issue_number' => 'N-AUTO'];
        });

        $pay = fn (string $token) => $this->postJson(self::PUBLIC.$token.'/pay', [
            'payment_method' => 'bank', 'expected_amount' => 5000,
            'cash_receipt' => ['type' => 'income', 'identifier_type' => 'phone', 'identifier' => '010-1234-5678'],
        ])->assertOk();

        // PG 결제창 발급분
        [$payment, $token] = $this->makePersonalPayment();
        $pay($token);
        $this->fakeApprove(['cash_receipt' => ['issued_by_pg' => true, 'provider' => 'testpg', 'type' => '소득공제', 'receipt_key' => 'RK-PG', 'issue_number' => 'N-PG', 'receipt_url' => 'https://example.test/pg', 'amount' => 5000, 'tax_free_amount' => 0]]);
        app(PersonalPaymentCheckoutService::class)->approve($payment->fresh(), ['paymentKey' => 'TX-PGCR']);

        $rows = PersonalPaymentCashReceipt::where('personal_payment_id', $payment->id)->get();
        $this->assertSame(0, $issueCalls, '자동 발급 필터를 부르지 않는다');
        $this->assertCount(1, $rows);
        $this->assertSame('RK-PG', $rows[0]->receipt_key);
        $this->assertSame('income', $rows[0]->receipt_type instanceof \BackedEnum ? $rows[0]->receipt_type->value : (string) $rows[0]->receipt_type);
        $this->assertSame('COMPLETED', $rows[0]->issue_status instanceof \BackedEnum ? $rows[0]->issue_status->value : (string) $rows[0]->issue_status);

        // 대조 — 결제창 발급이 없으면 자동 발급
        [$other, $otherToken] = $this->makePersonalPayment();
        $pay($otherToken);
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.approve', fn (array $d, $p, PersonalPaymentTransaction $t) => array_merge($d, ['cash_receipt' => null]), 20);
        app(PersonalPaymentCheckoutService::class)->approve($other->fresh(), ['paymentKey' => 'TX-AUTO']);
        $this->assertSame(1, $issueCalls);
    }
}
