<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Extension\HookManager;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentCashReceipt;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCheckoutService;
use Modules\Sirsoft\Ecommerce\Services\UserMileageService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 개인결제 환불·현금영수증 (적립 회수·환불 분배 포함)
 *
 * 시나리오 매니페스트: `tests/scenarios/personal-payment-refund.yaml`
 */
class PersonalPaymentRefundTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    private const ADMIN = '/api/modules/sirsoft-ecommerce/admin/personal-payments/';

    /** @var array<int, array<string, mixed>> PG 환불 호출 기록 */
    private array $refundCalls = [];

    /**
     * 설정·PG 환불 흉내를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings(mileageEnabled: true);
        $this->refundCalls = [];
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.refund', function (array $default, PersonalPayment $p, PersonalPaymentTransaction $t, float $amount, ?string $reason, string $key) {
            $this->refundCalls[] = ['amount' => $amount, 'key' => $key];

            return ['handled' => true, 'success' => true, 'transaction_id' => 'CN-'.count($this->refundCalls), 'error_code' => null, 'error_message' => null];
        });
    }

    /**
     * 카드로 결제 완료된 개인결제를 만듭니다.
     *
     * @param  array<string, mixed>  $overrides  입력
     * @param  int  $mileage  사용 마일리지
     * @param  User|null  $member  회원
     * @param  string  $method  결제수단
     * @return PersonalPayment 개인결제
     */
    private function paid(array $overrides = [], int $mileage = 0, ?User $member = null, string $method = 'card'): PersonalPayment
    {
        [$payment, $token] = $this->makePersonalPayment($overrides);
        if ($member !== null) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($member);
        }
        $this->postJson('/api/modules/sirsoft-ecommerce/personal-payments/'.$token.'/pay', ['payment_method' => $method, 'expected_amount' => (float) $payment->amount, 'mileage_amount' => $mileage])->assertOk();
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.approve', fn (array $d, $p, PersonalPaymentTransaction $t) => array_merge($d, ['handled' => true, 'success' => true, 'status' => 'paid', 'transaction_id' => 'TX-'.$p->id, 'paid_amount' => (int) $t->pg_amount]));

        return app(PersonalPaymentCheckoutService::class)->approve($payment->fresh(), ['paymentKey' => 'TX-'.$payment->id]);
    }

    /**
     * 부분 환불 2회 → 부분 환불 → 나머지 → 환불 완료, 초과 422, 멱등 키는 환불 번호 (D3)
     *
     * @scenario refund=partial_twice_then_rest
     *
     * @effects partial_refunds_accumulate_to_refunded
     *
     * @return void 반환값 없음
     */
    public function test_partial_refunds_then_full(): void
    {
        $payment = $this->paid();
        $this->actingAs($this->personalPaymentAdmin());

        $estimate = $this->getJson(self::ADMIN.$payment->payment_number.'/refund-estimate')->assertOk();
        $this->assertSame(5000.0, (float) $estimate->json('data.refundable_amount'));
        $this->assertSame('pg', $estimate->json('data.method'));

        $this->postJson(self::ADMIN.$payment->payment_number.'/refunds', ['amount' => 2000, 'reason' => '부분'])->assertStatus(201)->assertJsonPath('data.status', 'partial_refunded');
        $this->postJson(self::ADMIN.$payment->payment_number.'/refunds', ['amount' => 1000])->assertStatus(201);
        $this->postJson(self::ADMIN.$payment->payment_number.'/refunds', ['amount' => 2001])->assertStatus(422)->assertJsonPath('data.code', 'refund_amount_exceeded');
        $this->postJson(self::ADMIN.$payment->payment_number.'/refunds', ['amount' => 2000])->assertStatus(201)->assertJsonPath('data.status', 'refunded');

        $fresh = $payment->fresh();
        $this->assertSame(PersonalPaymentStatusEnum::REFUNDED, $fresh->status);
        $this->assertSame(5000.0, (float) $fresh->refunded_amount);
        $this->assertSame([2000.0, 1000.0, 2000.0], array_column($this->refundCalls, 'amount'));
        $this->assertCount(3, array_unique(array_column($this->refundCalls, 'key')));
    }

    /**
     * 부분 취소를 못 하는 수단은 전액만 (휴대폰 결제 기본 판정), 무통장은 송금 확인 필요, PG 거절은 실패 기록 + 수동 송금 안내 (E)
     *
     * @scenario refund=phone_full_only|manual_transfer|pg_rejected
     *
     * @effects refund_method_rules
     *
     * @return void 반환값 없음
     */
    public function test_refund_method_rules(): void
    {
        $phone = $this->paid([], 0, null, 'phone');
        $this->actingAs($this->personalPaymentAdmin());
        $this->postJson(self::ADMIN.$phone->payment_number.'/refunds', ['amount' => 1000])->assertStatus(422)->assertJsonPath('data.code', 'partial_refund_not_supported');

        // 무통장: 송금 확인 없으면 422, 있으면 완료(PG 호출 없음)
        [$dbank, $token] = $this->makePersonalPayment();
        $this->postJson('/api/modules/sirsoft-ecommerce/personal-payments/'.$token.'/pay', ['payment_method' => 'dbank', 'expected_amount' => 5000])->assertOk();
        $this->postJson(self::ADMIN.$dbank->payment_number.'/confirm-deposit', ['amount' => 5000])->assertOk();
        $this->assertSame('manual_transfer', $this->getJson(self::ADMIN.$dbank->payment_number.'/refund-estimate')->json('data.method'));
        $this->postJson(self::ADMIN.$dbank->payment_number.'/refunds', ['amount' => 5000])->assertStatus(422)->assertJsonPath('data.code', 'manual_transfer_confirm_required');
        $calls = count($this->refundCalls);
        $this->postJson(self::ADMIN.$dbank->payment_number.'/refunds', ['amount' => 5000, 'confirm_transferred' => true, 'refund_bank_name' => '국민', 'refund_bank_account' => '111', 'refund_bank_holder' => '홍길동'])->assertStatus(201);
        $this->assertSame($calls, count($this->refundCalls));

        // PG 거절
        $card = $this->paid();
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.refund', fn () => ['handled' => true, 'success' => false, 'error_code' => 'REJECT', 'error_message' => '거절'], 20);
        $this->postJson(self::ADMIN.$card->payment_number.'/refunds', ['amount' => 1000])->assertStatus(422)
            ->assertJsonPath('data.code', 'refund_failed')->assertJsonPath('data.can_manual_transfer', true)
            ->assertJsonPath('errors.can_manual_transfer', true);
        $this->assertSame('failed', $card->refunds()->latest('id')->value('status')?->value);
    }

    /**
     * 마일리지를 쓴 결제의 환불 — 기본 분배(PG 먼저), 적립 비율 회수, 전액이면 둘 다 전부 (N-1·N-2)
     *
     * @scenario refund=mileage_split
     *
     * @effects refund_split_restores_mileage_and_reclaims_earn
     *
     * @return void 반환값 없음
     */
    public function test_mileage_refund_distribution_and_reclaim(): void
    {
        $member = User::factory()->create();
        app(UserMileageService::class)->systemEarn($member->id, MileageTransactionTypeEnum::ADMIN_EARN, 10000, 'test');
        $payment = $this->paid(['recipient_type' => 'member', 'user_uuid' => $member->uuid, 'amount' => 8000, 'allow_mileage_use' => true, 'mileage_earn_amount' => 80], 3000, $member);
        $this->assertSame(10000 - 3000 + 80, app(UserMileageService::class)->availableBalance($member->id));

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->personalPaymentAdmin());
        $estimate = $this->getJson(self::ADMIN.$payment->payment_number.'/refund-estimate')->json('data');
        $this->assertSame(5000.0, (float) $estimate['pg_remaining']);
        $this->assertSame(3000.0, (float) $estimate['mileage_remaining']);

        // 4,000 부분 환불 → PG 4,000 · 마일리지 0, 적립 회수 floor(80 × 4000/8000) = 40
        $this->postJson(self::ADMIN.$payment->payment_number.'/refunds', ['amount' => 4000])->assertStatus(201);
        $this->assertSame([4000.0], array_column($this->refundCalls, 'amount'));
        $this->assertSame(40.0, abs((float) MileageTransaction::where('personal_payment_id', $payment->id)->where('type', 'personal_payment_earn_cancel')->sum('amount')));

        // 나머지 4,000 → PG 1,000 + 마일리지 3,000 복원, 적립 남은 40 회수
        $this->postJson(self::ADMIN.$payment->payment_number.'/refunds', ['amount' => 4000])->assertStatus(201);
        $this->assertSame([4000.0, 1000.0], array_column($this->refundCalls, 'amount'));
        $this->assertSame(80.0, abs((float) MileageTransaction::where('personal_payment_id', $payment->id)->where('type', 'personal_payment_earn_cancel')->sum('amount')));
        $this->assertSame(10000, app(UserMileageService::class)->availableBalance($member->id));
        $this->assertSame(PersonalPaymentStatusEnum::REFUNDED, $payment->fresh()->status);
    }

    /**
     * 현금영수증 — 계좌이체 신청 → 결제 완료 때 자동 발급, 부분 환불 뒤 남은 금액으로 재발급, 관리자 취소, 공급자 없으면 신청 칸 숨김 (F)
     *
     * @scenario cash_receipt=auto_issue|partial_refund_reissue|cancel|no_provider
     *
     * @effects cash_receipt_issue_cancel_reissue
     *
     * @return void 반환값 없음
     */
    public function test_cash_receipt_flow(): void
    {
        $settings = app(EcommerceSettingsService::class);
        [$noProvider, $tokenA] = $this->makePersonalPayment();
        $this->assertFalse($this->getJson('/api/modules/sirsoft-ecommerce/personal-payments/'.$tokenA)->json('data.cash_receipt.available'));

        HookManager::addFilter('sirsoft-ecommerce.cash_receipt.registered_providers', fn (array $p) => [...$p, ['id' => 'testcr', 'name' => 'Test CR']]);
        $order = $settings->getSettings('order_settings');
        $order['cash_receipt_provider'] = 'testcr';
        $settings->saveSettings(['order_settings' => $order]);
        $issued = [];
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.cash_receipt_issue', function (array $d, PersonalPayment $p, string $provider, array $payload) use (&$issued) {
            $issued[] = $payload['amount'];

            return ['success' => true, 'receipt_key' => 'RK-'.count($issued), 'receipt_url' => 'https://example.test/r', 'issue_number' => 'N'.count($issued)];
        });
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.cash_receipt_cancel', fn () => ['success' => true]);

        [$payment, $token] = $this->makePersonalPayment();
        $this->assertTrue($this->getJson('/api/modules/sirsoft-ecommerce/personal-payments/'.$token)->json('data.cash_receipt.available'));
        $this->postJson('/api/modules/sirsoft-ecommerce/personal-payments/'.$token.'/pay', [
            'payment_method' => 'bank', 'expected_amount' => 5000,
            'cash_receipt' => ['type' => 'income', 'identifier_type' => 'phone', 'identifier' => '010-1234-5678'],
        ])->assertOk();
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.approve', fn (array $d, $p, PersonalPaymentTransaction $t) => array_merge($d, ['handled' => true, 'success' => true, 'status' => 'paid', 'transaction_id' => 'TX-CR', 'paid_amount' => (int) $t->pg_amount]));
        app(PersonalPaymentCheckoutService::class)->approve($payment->fresh(), ['paymentKey' => 'TX-CR']);

        $this->assertSame([5000], $issued);
        $this->assertSame(1, PersonalPaymentCashReceipt::where('personal_payment_id', $payment->id)->where('issue_status', 'COMPLETED')->whereNull('slot_released_at')->count());
        $this->assertStringNotContainsString('01012345678', json_encode(PersonalPaymentCashReceipt::where('personal_payment_id', $payment->id)->first()->toArray()));

        $this->actingAs($this->personalPaymentAdmin());
        $this->postJson(self::ADMIN.$payment->payment_number.'/refunds', ['amount' => 2000])->assertStatus(201);
        $this->assertSame([5000, 3000], $issued, '부분 환불 뒤 남은 금액으로 다시 발급');

        $this->deleteJson(self::ADMIN.$payment->payment_number.'/cash-receipt')->assertOk();
        $this->assertNull($this->getJson(self::ADMIN.$payment->payment_number)->json('data.cash_receipt.active'));
        $this->postJson(self::ADMIN.$payment->payment_number.'/cash-receipt', ['type' => 'expense', 'identifier' => '1234567890', 'identifier_type' => 'business'])->assertOk();
        $this->assertSame([5000, 3000, 3000], $issued);
    }

    /**
     * 발급된 현금영수증이 없으면(발급 실패만 있음·이미 취소함) 관리자 취소는 422 이고 취소 이력을 남기지 않는다. 화면 취소 버튼 조건도 꺼진다
     *
     * 수정 전 실패 이유: 취소할 것이 없을 때도 성공으로 답해 「취소했습니다」가 나갔다.
     *
     * @scenario cash_receipt=cancel_failed_issue|cancel_twice
     *
     * @effects cash_receipt_cancel_requires_issued_receipt
     *
     * @return void 반환값 없음
     */
    public function test_cash_receipt_cancel_requires_an_issued_receipt(): void
    {
        $settings = app(EcommerceSettingsService::class);
        HookManager::addFilter('sirsoft-ecommerce.cash_receipt.registered_providers', fn (array $p) => [...$p, ['id' => 'testcr', 'name' => 'Test CR']]);
        $order = $settings->getSettings('order_settings');
        $order['cash_receipt_provider'] = 'testcr';
        $settings->saveSettings(['order_settings' => $order]);

        $issueSucceeds = false;
        $cancelCalls = 0;
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.cash_receipt_issue', function () use (&$issueSucceeds) {
            return $issueSucceeds
                ? ['success' => true, 'receipt_key' => 'RK-OK', 'issue_number' => 'N-OK']
                : ['success' => false, 'error_code' => 'ER0102', 'error_message' => 'rejected'];
        });
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.cash_receipt_cancel', function () use (&$cancelCalls) {
            $cancelCalls++;

            return ['success' => true];
        });

        $payment = $this->paid(method: 'bank');
        $url = self::ADMIN.$payment->payment_number;
        $issue = ['type' => 'income', 'identifier' => '01012345678', 'identifier_type' => 'phone'];
        $receipts = fn (string $type): int => PersonalPaymentCashReceipt::where('personal_payment_id', $payment->id)->where('transaction_type', $type)->count();

        // 발급 실패만 있는 건
        $this->actingAs($this->personalPaymentAdmin());
        $this->postJson($url.'/cash-receipt', $issue)->assertStatus(422);
        $this->assertSame(1, $receipts('issue'));
        $this->getJson($url)->assertJsonPath('data.abilities.can_cancel_cash_receipt', false);
        $this->deleteJson($url.'/cash-receipt')->assertStatus(422)
            ->assertJsonPath('errors.code', 'cash_receipt_not_issued')
            ->assertJsonPath('message', __('sirsoft-ecommerce::exceptions.personal_payment.cash_receipt_not_issued'));
        $this->assertSame([0, 0], [$receipts('cancel'), $cancelCalls], '발급된 건이 없으면 취소 이력·공급자 호출이 없다');

        // 발급된 건 — 한 번은 취소되고, 이미 취소한 뒤에는 오류
        $issueSucceeds = true;
        $this->postJson($url.'/cash-receipt', $issue)->assertOk();
        $this->getJson($url)->assertJsonPath('data.abilities.can_cancel_cash_receipt', true);
        $this->deleteJson($url.'/cash-receipt')->assertOk();
        $this->deleteJson($url.'/cash-receipt')->assertStatus(422)->assertJsonPath('errors.code', 'cash_receipt_not_issued');
        $this->assertSame([1, 1], [$receipts('cancel'), $cancelCalls]);
    }
}
