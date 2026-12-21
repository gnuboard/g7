<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Extension\HookManager;
use App\Models\ActivityLog;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PersonalPaymentLookup;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Exceptions\PersonalPaymentException;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCheckoutService;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentService;
use Modules\Sirsoft\Ecommerce\Services\UserMileageService;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentRedirect;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentReturnTicket;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 개인결제 고객 결제 흐름 — 링크 화면·결제 시작·승인·입금·무통장 확인·이중 승인·만료·마일리지
 *
 * 시나리오 매니페스트: `tests/scenarios/personal-payment-checkout.yaml`
 */
class PersonalPaymentCheckoutTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    private const PUBLIC = '/api/modules/sirsoft-ecommerce/personal-payments/';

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
     * @return void 반환값 없음
     */
    private function fakeApprove(array $result = []): void
    {
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.approve', function (array $default, PersonalPayment $p, PersonalPaymentTransaction $t, array $callback) use ($result) {
            return array_merge($default, ['handled' => true, 'success' => true, 'status' => 'paid', 'transaction_id' => $callback['paymentKey'] ?? 'TX1', 'paid_amount' => (int) $t->pg_amount], $result);
        });
    }

    /**
     * 링크 화면 데이터는 가린 이름만 싣고 휴대폰·이메일·메모·원 주문 번호는 싣지 않는다. 무효 토큰은 404 (S13·S2)
     *
     * @scenario view=valid|invalid|deleted
     *
     * @effects public_view_hides_personal_data
     *
     * @return void 반환값 없음
     */
    public function test_public_view_hides_personal_data(): void
    {
        [$payment, $token] = $this->makePersonalPayment(['recipient_email' => 'hong@example.com', 'admin_memo' => '비밀 메모']);

        $response = $this->getJson(self::PUBLIC.$token)->assertOk();
        $body = json_encode($response->json('data'), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('01012345678', $body);
        $this->assertStringNotContainsString('hong@example.com', $body);
        $this->assertStringNotContainsString('비밀 메모', $body);
        $this->assertSame('홍*동', $response->json('data.recipient_name_masked'));
        $this->assertTrue($response->json('data.can_pay'));
        $this->assertContains('card', array_column($response->json('data.payment_methods'), 'id'));

        $this->getJson(self::PUBLIC.substr($token, 0, -1).'x')->assertNotFound();
        $payment->delete();
        $this->getJson(self::PUBLIC.$token)->assertNotFound();
    }

    /**
     * 링크 화면의 수단 행은 주문서 결제수단 카드와 같은 표시 정보(아이콘·브랜드 마크·설명)를 싣는다
     *
     * 주문서는 공개 결제 설정의 `_cached_icon`·`_cached_brand_mark`·`_cached_description` 으로 카드를 그린다 — 개인결제
     * 결제 화면이 이름만 받으면 같은 수단이 두 화면에서 다른 모양이 된다.
     *
     * @scenario view=method_display
     *
     * @effects public_view_method_cards_match_checkout
     *
     * @return void 반환값 없음
     */
    public function test_public_view_method_cards_match_checkout(): void
    {
        [, $token] = $this->makePersonalPayment();

        $rows = $this->getJson(self::PUBLIC.$token)->assertOk()->json('data.payment_methods');
        $public = collect(app(EcommerceSettingsService::class)->getPublicPaymentSettings()['payment_methods'] ?? [])->keyBy('id');

        $this->assertNotEmpty($rows);
        foreach ($rows as $row) {
            $this->assertArrayHasKey('icon', $row);
            $this->assertArrayHasKey('brand_mark', $row);
            $this->assertArrayHasKey('description', $row);
            $this->assertSame($public[$row['id']]['_cached_icon'] ?? 'circle-question', $row['icon']);
            $this->assertSame($public[$row['id']]['_cached_description'] ?? null, $row['description']);
            $this->assertSame($public[$row['id']]['_cached_brand_mark'] ?? null, $row['brand_mark']);
            // iOS 전용 수단 표시 — 주문서가 iOS 가 아닌 기기에서 빼는 값과 같아야 결제 화면도 같은 수단을 뺀다
            $this->assertArrayHasKey('requires_ios', $row);
            $this->assertSame((bool) ($public[$row['id']]['requires_ios'] ?? false), $row['requires_ios']);
        }
    }

    /**
     * 비회원 개인결제는 비회원 주문처럼 개인정보 수집·이용에 동의해야 결제를 시작한다 — 운영자가 문구를 적은 상점만.
     * 동의 없음·거부·보인 글과 지금 문구가 다름은 422(칸 오류 guest_privacy_agreed), 동의하면 시작되고 활동 로그에 글의 해시가 남는다.
     * 회원 개인결제는 묻지 않고(화면 값 null) 동의 없이 시작된다. 문구가 없는 상점은 비회원도 묻지 않는다.
     *
     * @scenario pay_guard=guest_privacy_consent
     *
     * @effects guest_personal_payment_requires_privacy_consent
     *
     * @return void 반환값 없음
     */
    public function test_guest_personal_payment_requires_privacy_consent(): void
    {
        [, $plain] = $this->makePersonalPayment();
        $this->assertNull($this->getJson(self::PUBLIC.$plain)->assertOk()->json('data.guest_privacy_consent'), '문구가 없는 상점은 묻지 않는다');
        $this->postJson(self::PUBLIC.$plain.'/pay', ['payment_method' => 'card', 'expected_amount' => 5000])->assertOk();

        $text = '수집 항목: 이름, 휴대폰';
        app(EcommerceSettingsService::class)->setSetting('order_settings.guest_privacy_consent', ['ko' => $text, 'en' => '']);

        [$guest, $token] = $this->makePersonalPayment();
        $this->assertSame(['required' => true, 'text' => $text], $this->getJson(self::PUBLIC.$token)->assertOk()->json('data.guest_privacy_consent'));

        $body = ['payment_method' => 'card', 'expected_amount' => 5000];
        $this->postJson(self::PUBLIC.$token.'/pay', $body)->assertStatus(422)->assertJsonValidationErrors(['guest_privacy_agreed']);
        $this->postJson(self::PUBLIC.$token.'/pay', $body + ['guest_privacy_agreed' => false, 'guest_privacy_text' => $text])->assertStatus(422)->assertJsonValidationErrors(['guest_privacy_agreed']);
        $this->postJson(self::PUBLIC.$token.'/pay', $body + ['guest_privacy_agreed' => true, 'guest_privacy_text' => '옛 문구'])->assertStatus(422)->assertJsonValidationErrors(['guest_privacy_agreed']);
        $this->assertSame(0, $guest->transactions()->count(), '거절된 요청은 시도를 만들지 않는다');

        $this->postJson(self::PUBLIC.$token.'/pay', $body + ['guest_privacy_agreed' => true, 'guest_privacy_text' => $text])->assertOk();
        $log = ActivityLog::where('loggable_id', $guest->id)->where('loggable_type', $guest->getMorphClass())->where('action', 'personal_payment.payment_start')->latest('id')->firstOrFail();
        $this->assertSame(hash('sha256', $text), $log->properties['guest_privacy_consent']['text_hash']);

        $member = User::factory()->create();
        [$memberPayment, $memberToken] = $this->makePersonalPayment(['recipient_type' => 'member', 'user_uuid' => $member->uuid]);
        $this->assertNull($this->getJson(self::PUBLIC.$memberToken)->assertOk()->json('data.guest_privacy_consent'), '회원 개인결제는 묻지 않는다');
        $this->postJson(self::PUBLIC.$memberToken.'/pay', $body)->assertOk();
        $memberLog = ActivityLog::where('loggable_id', $memberPayment->id)->where('loggable_type', $memberPayment->getMorphClass())->where('action', 'personal_payment.payment_start')->firstOrFail();
        $this->assertArrayNotHasKey('guest_privacy_consent', (array) $memberLog->properties);
    }

    /**
     * PG 수단 결제 시작 — 결제창 데이터 키, PP 번호, 거래 행 진행 중 (C)
     *
     * @scenario method=card
     *
     * @effects pay_start_returns_pg_payment_data
     *
     * @return void 반환값 없음
     */
    public function test_pay_start_returns_pg_payment_data(): void
    {
        [$payment, $token] = $this->makePersonalPayment();

        $response = $this->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 5000])->assertOk();

        $this->assertTrue($response->json('data.requires_pg_payment'));
        $this->assertSame('sirsoft-'.$this->pg, $response->json('data.pg_provider'));
        $data = $response->json('data.pg_payment_data');
        foreach (['order_number', 'order_name', 'amount', 'currency', 'customer_name', 'customer_phone', 'customer_key', 'payment_method', 'payment_context', 'return_url', 'close_report_url'] as $key) {
            $this->assertArrayHasKey($key, $data, $key);
        }
        $this->assertSame($payment->payment_number, $data['order_number']);
        $this->assertSame('personal_payment', $data['payment_context']);
        $this->assertSame(5000, $data['amount']);
        $this->assertSame(PersonalPaymentTransactionStatusEnum::IN_PROGRESS, $payment->transactions()->first()->status);
    }

    /**
     * 기한 지남 410(스케줄 전에도) · 금액 바뀜 409 · 허용 안 된 수단 422 · 설정에서 뺀 수단 422 (S6·S4·S8 ③)
     *
     * @scenario pay_guard=past_due|amount_changed|method_not_allowed|method_removed_from_settings
     *
     * @effects pay_start_guards
     *
     * @return void 반환값 없음
     */
    public function test_pay_start_guards(): void
    {
        [$expired, $tokenA] = $this->makePersonalPayment();
        $expired->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->postJson(self::PUBLIC.$tokenA.'/pay', ['payment_method' => 'card', 'expected_amount' => 5000])->assertStatus(410)->assertJsonPath('data.code', 'expired');
        $this->assertTrue($this->getJson(self::PUBLIC.$tokenA)->json('data.is_expired'));

        [, $tokenB] = $this->makePersonalPayment();
        $this->postJson(self::PUBLIC.$tokenB.'/pay', ['payment_method' => 'card', 'expected_amount' => 4000])->assertStatus(409)->assertJsonPath('data.code', 'amount_changed');
        $this->postJson(self::PUBLIC.$tokenB.'/pay', ['payment_method' => 'point', 'expected_amount' => 5000])->assertStatus(422)->assertJsonPath('data.code', 'payment_method_not_allowed');

        // 링크를 만든 뒤 설정에서 휴대폰을 빼면 조회 목록에서 빠지고 결제도 막힌다(S8 ③)
        $this->setUpPersonalPaymentSettings(['card', 'bank', 'vbank', 'dbank'], mileageEnabled: true);
        $this->assertNotContains('phone', array_column($this->getJson(self::PUBLIC.$tokenB)->json('data.payment_methods'), 'id'));
        $this->postJson(self::PUBLIC.$tokenB.'/pay', ['payment_method' => 'phone', 'expected_amount' => 5000])->assertStatus(422);
    }

    /**
     * 무통장 — 입금 대기 + 계좌 안내 → 관리자 입금 확인(금액 다르면 422) → 결제 완료, 알림 훅 1회 (D2·T10-c)
     *
     * @scenario method=dbank
     *
     * @effects dbank_waiting_then_confirm_deposit
     *
     * @return void 반환값 없음
     */
    public function test_dbank_flow(): void
    {
        [$payment, $token] = $this->makePersonalPayment();
        $completed = 0;
        HookManager::addAction('sirsoft-ecommerce.personal_payment.after_payment_complete', function () use (&$completed) {
            $completed++;
        });

        $response = $this->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'dbank', 'expected_amount' => 5000, 'depositor_name' => '홍길동'])->assertOk();
        $this->assertSame('waiting_deposit', $response->json('data.status'));
        $this->assertSame('123-456-789', $response->json('data.deposit.account_number'));
        $this->assertSame(PersonalPaymentStatusEnum::WAITING_DEPOSIT, $payment->fresh()->status);

        $admin = $this->personalPaymentAdmin();
        $url = '/api/modules/sirsoft-ecommerce/admin/personal-payments/'.$payment->payment_number.'/confirm-deposit';
        $this->actingAs($admin)->postJson($url, ['amount' => 4999])->assertStatus(422)->assertJsonPath('data.code', 'deposit_amount_mismatch');
        $this->actingAs($admin)->postJson($url, ['amount' => 5000, 'depositor_name' => '홍길동'])->assertOk();

        $this->assertSame(PersonalPaymentStatusEnum::PAID, $payment->fresh()->status);
        $this->assertSame(1, $completed);
    }

    /**
     * PG 승인 — 결제 완료, 재고·쿠폰·주문 훅 미발화, 같은 승인 재전송 멱등, 다른 승인은 void (S16·D1)
     *
     * @scenario approve=paid|replay|double
     *
     * @effects approve_completes_without_order_side_effects
     *
     * @return void 반환값 없음
     */
    public function test_approve_paid_and_double_approval(): void
    {
        [$payment, $token] = $this->makePersonalPayment();
        $this->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 5000])->assertOk();
        $this->fakeApprove();
        $orderHooks = 0;
        HookManager::addAction('sirsoft-ecommerce.order.after_payment_complete', function () use (&$orderHooks) {
            $orderHooks++;
        });
        $voids = [];
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.void_approval', function ($default, $p, $t, $callback, $approve) use (&$voids) {
            $voids[] = $approve['transaction_id'] ?? null;

            return ['handled' => true, 'success' => true];
        });

        $checkout = app(PersonalPaymentCheckoutService::class);
        $paid = $checkout->approve($payment->fresh(), ['paymentKey' => 'TX-A']);
        $this->assertSame(PersonalPaymentStatusEnum::PAID, $paid->status);
        $this->assertSame('TX-A', $paid->transactions()->where('status', 'paid')->value('transaction_id'));
        $this->assertSame(0, $orderHooks, '주문 훅이 개인결제에서 발화하면 안 된다');

        // 같은 승인의 재전송은 그대로 성공
        $this->assertSame(PersonalPaymentStatusEnum::PAID, $checkout->approve($payment->fresh(), ['paymentKey' => 'TX-A'])->status);

        // 다른 승인이 오면 void
        try {
            $checkout->approve($payment->fresh(), ['paymentKey' => 'TX-B']);
            $this->fail('이중 승인이 통과했다');
        } catch (PersonalPaymentException $e) {
            $this->assertSame('already_paid', $e->getErrorCode());
        }
    }

    /**
     * 승인 금액이 시도의 청구액과 다르면 void 하고 실패, 결제 대기로 남는다
     *
     * @scenario approve=amount_mismatch
     *
     * @effects approve_amount_mismatch_voids
     *
     * @return void 반환값 없음
     */
    public function test_approve_amount_mismatch_voids(): void
    {
        [$payment, $token] = $this->makePersonalPayment();
        $this->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 5000])->assertOk();
        $this->fakeApprove(['paid_amount' => 4000]);
        $voided = false;
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.void_approval', function () use (&$voided) {
            $voided = true;

            return ['handled' => true, 'success' => true];
        });

        $this->expectException(PersonalPaymentException::class);
        try {
            app(PersonalPaymentCheckoutService::class)->approve($payment->fresh(), ['paymentKey' => 'TX-M']);
        } finally {
            $this->assertTrue($voided);
            $this->assertSame(PersonalPaymentStatusEnum::PENDING, $payment->fresh()->status);
        }
    }

    /**
     * 가상계좌 — 승인 결과가 입금 대기 → 입금 통보로 결제 완료, 재통보 멱등, 닫힌 건 입금은 「기한 후 입금」 훅 (D2·S7)
     *
     * @scenario method=vbank
     *
     * @effects vbank_deposit_notification
     *
     * @return void 반환값 없음
     */
    public function test_vbank_flow(): void
    {
        [$payment, $token] = $this->makePersonalPayment();
        $pay = $this->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'vbank', 'expected_amount' => 5000])->assertOk();
        $this->assertArrayHasKey('vbank_due_at', $pay->json('data.pg_payment_data'));
        $this->fakeApprove(['status' => 'waiting_deposit', 'transaction_id' => 'VB-1', 'vbank' => ['bank_name' => '국민', 'account_number' => '999', 'account_holder' => '상점', 'due_at' => now()->addDay()->toIso8601String()]]);

        $result = app(PersonalPaymentCheckoutService::class)->approve($payment->fresh(), ['paymentKey' => 'VB-1']);
        $this->assertSame(PersonalPaymentStatusEnum::WAITING_DEPOSIT, $result->status);
        $this->assertSame('999', $this->getJson(self::PUBLIC.$token)->json('data.deposit.account_number'));

        $checkout = app(PersonalPaymentCheckoutService::class);
        $this->assertFalse($checkout->recordDeposit($payment->payment_number, $this->pg, 4000, 'VB-1', null), '금액이 다르면 반영하지 않는다');
        $this->assertTrue($checkout->recordDeposit($payment->payment_number, $this->pg, 5000, 'VB-1', '홍길동'));
        $this->assertSame(PersonalPaymentStatusEnum::PAID, $payment->fresh()->status);
        $this->assertTrue($checkout->recordDeposit($payment->payment_number, $this->pg, 5000, 'VB-1', null), '재통보는 변화 없이 성공');

        [$closed] = $this->makePersonalPayment();
        $closed->forceFill(['status' => PersonalPaymentStatusEnum::EXPIRED])->save();
        $after = 0;
        HookManager::addAction('sirsoft-ecommerce.personal_payment.after_deposit_after_close', function () use (&$after) {
            $after++;
        });
        $this->assertTrue($checkout->recordDeposit($closed->payment_number, $this->pg, 5000, 'VB-X', null));
        $this->assertSame(1, $after);
        $this->assertSame(PersonalPaymentStatusEnum::EXPIRED, $closed->fresh()->status);
    }

    /**
     * 만료 명령 — 기한 지난 결제 대기 → 만료, 진행 중은 미룸, 재실행 안전, 만료 훅 건마다 1회 (K·S18)
     *
     * @scenario expire=pending|in_progress|rerun
     *
     * @effects expire_command_transitions_once
     *
     * @return void 반환값 없음
     */
    public function test_expire_command(): void
    {
        [$due] = $this->makePersonalPayment();
        [$busy] = $this->makePersonalPayment();
        $due->forceFill(['expires_at' => now()->subMinute()])->save();
        $busy->forceFill(['expires_at' => now()->subMinute(), 'payment_started_at' => now()])->save();
        $fired = [];
        HookManager::addAction('sirsoft-ecommerce.personal_payment.after_expire', function (PersonalPayment $p) use (&$fired) {
            $fired[] = $p->payment_number;
        });

        $this->artisan('sirsoft-ecommerce:expire-personal-payments')->assertSuccessful();
        $this->artisan('sirsoft-ecommerce:expire-personal-payments')->assertSuccessful();

        $this->assertSame(PersonalPaymentStatusEnum::EXPIRED, $due->fresh()->status);
        $this->assertSame(PersonalPaymentStatusEnum::PENDING, $busy->fresh()->status);
        $this->assertSame([$due->payment_number], $fired);
    }

    /**
     * 마일리지 사용 — 비로그인·다른 회원 403, 본인 보류 차감 → 창 닫힘 복원 → 다시 결제 → 적립 (D13·D14)
     *
     * @scenario mileage=guest_viewer|other_member|owner
     *
     * @effects mileage_use_hold_restore_and_earn
     *
     * @return void 반환값 없음
     */
    public function test_mileage_use_and_earn(): void
    {
        $member = User::factory()->create();
        app(UserMileageService::class)->systemEarn($member->id, MileageTransactionTypeEnum::ADMIN_EARN, 10000, 'test');
        [$payment, $token] = $this->makePersonalPayment([
            'recipient_type' => 'member', 'user_uuid' => $member->uuid, 'amount' => 8000, 'allow_mileage_use' => true, 'mileage_earn_amount' => 80,
        ]);

        $this->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 8000, 'mileage_amount' => 3000])->assertStatus(403);
        $other = User::factory()->create();
        $this->actingAs($other)->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 8000, 'mileage_amount' => 3000])->assertStatus(403);
        $this->assertTrue($this->actingAs($other)->getJson(self::PUBLIC.$token)->json('data.mileage.other_account'));

        // 같은 앱 인스턴스에서 회원을 바꾸므로 가드가 붙든 앞 회원을 비운다(실제 요청은 요청마다 새 가드다)
        $this->app['auth']->forgetGuards();
        $view = $this->actingAs($member)->getJson(self::PUBLIC.$token)->assertOk();
        $this->assertSame(10000, $view->json('data.mileage.balance'));

        $pay = $this->actingAs($member)->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 8000, 'mileage_amount' => 3000])->assertOk();
        $this->assertSame(5000, $pay->json('data.pg_payment_data.amount'));
        $this->assertSame(3000.0, (float) abs(MileageTransaction::where('personal_payment_id', $payment->id)->where('type', 'personal_payment_use')->sum('amount')));

        // 결제창을 닫으면 보류를 돌려준다(토큰 범위 보고)
        $this->postJson(self::PUBLIC.$token.'/window-closed', ['code' => 'USER_CANCEL'])->assertOk()->assertJsonPath('data.closed', true);
        $this->assertSame(3000.0, (float) MileageTransaction::where('personal_payment_id', $payment->id)->where('type', 'personal_payment_use_restore')->sum('amount'));

        // 다시 결제 → 승인 → 적립 80
        $this->actingAs($member)->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 8000, 'mileage_amount' => 3000])->assertOk();
        $this->fakeApprove();
        app(PersonalPaymentCheckoutService::class)->approve($payment->fresh(), ['paymentKey' => 'TX-MIL']);

        $this->assertSame(80.0, (float) MileageTransaction::where('personal_payment_id', $payment->id)->where('type', 'personal_payment_earn')->sum('amount'));
        $this->assertSame(10000 - 3000 + 80, app(UserMileageService::class)->availableBalance($member->id));
        $this->assertSame(0, MileageTransaction::where('personal_payment_id', $payment->id)->whereNotNull('order_id')->count(), '주문 마일리지 경로를 타지 않는다');
    }

    /**
     * 마일리지로 전액 결제 — PG 없이 바로 결제 완료 (D14)
     *
     * @scenario mileage=full
     *
     * @effects full_mileage_payment_completes_without_pg
     *
     * @return void 반환값 없음
     */
    public function test_full_mileage_payment(): void
    {
        $member = User::factory()->create();
        app(UserMileageService::class)->systemEarn($member->id, MileageTransactionTypeEnum::ADMIN_EARN, 10000, 'test');
        $settings = app(EcommerceSettingsService::class);
        $mileage = $settings->getSettings('mileage');
        $mileage['currency_rules'][0]['max_use_type'] = 'fixed';
        $mileage['currency_rules'][0]['max_use_value'] = 100000;
        $settings->saveSettings(['mileage' => $mileage]);
        [$payment, $token] = $this->makePersonalPayment(['recipient_type' => 'member', 'user_uuid' => $member->uuid, 'amount' => 6000, 'allow_mileage_use' => true]);

        $response = $this->actingAs($member)->postJson(self::PUBLIC.$token.'/pay', ['expected_amount' => 6000, 'mileage_amount' => 6000])->assertOk();

        $this->assertFalse($response->json('data.requires_pg_payment'));
        $this->assertSame('paid', $response->json('data.status'));
        $this->assertSame('mileage', $payment->transactions()->where('status', 'paid')->value('payment_method'));
    }

    /**
     * 받는 사람을 다른 회원으로 바꾸면 마일리지 두 값을 초기화한다 (4-N 공통)
     *
     * @scenario mileage=recipient_change
     *
     * @effects recipient_change_resets_mileage
     *
     * @return void 반환값 없음
     */
    public function test_recipient_change_resets_mileage(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        [$payment] = $this->makePersonalPayment(['recipient_type' => 'member', 'user_uuid' => $a->uuid, 'allow_mileage_use' => true, 'mileage_earn_amount' => 50]);

        app(PersonalPaymentService::class)->update($payment, $this->personalPaymentInput([
            'recipient_type' => 'member', 'user_uuid' => $b->uuid, 'allow_mileage_use' => true, 'mileage_earn_amount' => 50,
        ]), null);

        $fresh = $payment->fresh();
        $this->assertFalse($fresh->allow_mileage_use);
        $this->assertSame(0.0, (float) $fresh->mileage_earn_amount);
    }

    /**
     * 복귀 표 — 결제를 시작한 브라우저만 서명 없는 경로로 시도를 닫거나 링크 주소를 받는다 (보안: 번호만으로 토큰 유출·남의 시도 닫기 차단)
     *
     * @scenario view=valid
     *
     * @effects unsigned_return_paths_require_return_ticket
     *
     * @return void 반환값 없음
     */
    public function test_unsigned_return_paths_require_return_ticket(): void
    {
        [$payment, $token] = $this->makePersonalPayment();
        $response = $this->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 5000])->assertOk();
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === PersonalPaymentReturnTicket::COOKIE);
        $this->assertNotNull($cookie, '결제 시작 응답이 복귀 표를 심는다');
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('none', strtolower((string) $cookie->getSameSite()));

        $bridge = app(PersonalPaymentLookup::class);
        $fresh = $payment->fresh();

        // 표 없는 요청(번호만 아는 제3자): 시도를 닫지 못하고, 실패 복귀 주소에 링크 토큰이 실리지 않는다
        $this->app['request']->cookies->remove(PersonalPaymentReturnTicket::COOKIE);
        $this->assertFalse($bridge->markPersonalPaymentWindowClosed($payment->payment_number, $this->pg, 'USER_CANCEL'));
        $this->assertSame(PersonalPaymentTransactionStatusEnum::IN_PROGRESS, $payment->transactions()->latest('id')->first()->status);
        $this->assertStringNotContainsString($token, PersonalPaymentRedirect::fail($fresh, 'X'));
        $this->assertStringNotContainsString($token, PersonalPaymentRedirect::cancelled($fresh));

        // 다른 번호의 표도 통하지 않는다
        [$other, $otherToken] = $this->makePersonalPayment();
        $this->app['request']->cookies->set(PersonalPaymentReturnTicket::COOKIE, PersonalPaymentReturnTicket::issue($other, $otherToken)->getValue());
        $this->assertFalse($bridge->markPersonalPaymentWindowClosed($payment->payment_number, $this->pg, 'USER_CANCEL'));

        // 결제를 시작한 브라우저(표 보유): 시도를 닫고 결제 링크로 돌아간다
        $this->app['request']->cookies->set(PersonalPaymentReturnTicket::COOKIE, $cookie->getValue());
        $this->assertStringContainsString($token, PersonalPaymentRedirect::fail($fresh, 'X'));
        $this->assertTrue($bridge->markPersonalPaymentWindowClosed($payment->payment_number, $this->pg, 'USER_CANCEL'));
    }
}
