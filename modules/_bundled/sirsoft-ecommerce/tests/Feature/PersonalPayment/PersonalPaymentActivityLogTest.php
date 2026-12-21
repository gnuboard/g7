<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Extension\HookManager;
use App\Models\ActivityLog;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCheckoutService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 개인결제 활동 로그(S21) — 13개 행위(생성·수정·링크 재발급·발송·취소·삭제·결제 시작·결제 완료·입금 확인·환불·현금영수증 발급·
 * 현금영수증 취소·메모 수정)마다 리스너가 그 행위의 행을 하나씩 남긴다
 *
 * 시나리오 매니페스트: `tests/scenarios/admin-personal-payment.yaml`
 */
class PersonalPaymentActivityLogTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    private const ADMIN = '/api/modules/sirsoft-ecommerce/admin/personal-payments';

    private const PUBLIC = '/api/modules/sirsoft-ecommerce/personal-payments/';

    /**
     * 설정·PG 승인/환불 흉내를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings();
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.approve', fn (array $d, $p, PersonalPaymentTransaction $t) => array_merge($d, ['handled' => true, 'success' => true, 'status' => 'paid', 'transaction_id' => 'TX-'.$p->id, 'paid_amount' => (int) $t->pg_amount]));
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.refund', fn () => ['handled' => true, 'success' => true, 'transaction_id' => 'CN-LOG']);
    }

    /**
     * 이 개인결제의 활동 로그 행위 목록(순서대로)을 돌려줍니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return array<int, string> 행위
     */
    private function actions(PersonalPayment $payment): array
    {
        return ActivityLog::where('loggable_type', $payment->getMorphClass())->where('loggable_id', $payment->id)->orderBy('id')->pluck('action')->all();
    }

    /**
     * 행위별 행이 정확히 하나이고 설명 키·번호가 맞는지 확인합니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<int, string>  $events  행위 (personal_payment. 뒤)
     * @return void 반환값 없음
     */
    private function assertOneRowEach(PersonalPayment $payment, array $events): void
    {
        $actions = array_count_values($this->actions($payment));

        foreach ($events as $event) {
            $this->assertSame(1, $actions['personal_payment.'.$event] ?? 0, $event.' 행이 하나가 아니다');
            $row = ActivityLog::where('loggable_id', $payment->id)->where('loggable_type', $payment->getMorphClass())->where('action', 'personal_payment.'.$event)->first();
            $this->assertSame('sirsoft-ecommerce::activity_log.description.personal_payment_'.$event, $row->description_key);
            $this->assertSame($payment->payment_number, $row->properties['payment_number']);
        }
    }

    /**
     * 관리자 행위 7종 — 생성·수정·메모 수정·링크 재발급·발송·취소·삭제 (S21)
     *
     * @scenario activity_log=create|update|memo_update|regenerate_link|send|cancel|delete
     *
     * @effects activity_log_rows_per_admin_action
     *
     * @return void 반환값 없음
     */
    public function test_admin_actions(): void
    {
        $this->actingAs($this->personalPaymentAdmin());
        $number = $this->postJson(self::ADMIN, $this->personalPaymentInput(['recipient_email' => 'log930@example.com']))->assertStatus(201)->json('data.payment_number');
        $payment = PersonalPayment::where('payment_number', $number)->firstOrFail();
        $raw = $this->getJson(self::ADMIN.'/'.$number)->json('data.updated_at_raw');
        $this->putJson(self::ADMIN.'/'.$number, $this->personalPaymentInput(['recipient_email' => 'log930@example.com', 'amount' => 6000, 'expected_updated_at' => $raw]))->assertOk();
        $this->patchJson(self::ADMIN.'/'.$number.'/memo', ['admin_memo' => '메모'])->assertOk();
        $this->patchJson(self::ADMIN.'/'.$number.'/memo', ['admin_memo' => '메모'])->assertOk(); // 같은 값 — 기록 없음
        $this->postJson(self::ADMIN.'/'.$number.'/regenerate-link')->assertOk();
        $this->postJson(self::ADMIN.'/'.$number.'/send', ['channels' => ['mail']])->assertOk();
        $this->postJson(self::ADMIN.'/'.$number.'/cancel')->assertOk();
        $this->deleteJson(self::ADMIN.'/'.$number)->assertOk();

        $this->assertSame(
            ['personal_payment.create', 'personal_payment.update', 'personal_payment.memo_update', 'personal_payment.regenerate_link', 'personal_payment.send', 'personal_payment.cancel', 'personal_payment.delete'],
            $this->actions($payment),
        );
        $this->assertOneRowEach($payment, ['create', 'update', 'memo_update', 'regenerate_link', 'send', 'cancel', 'delete']);
        $send = ActivityLog::where('loggable_id', $payment->id)->where('action', 'personal_payment.send')->first();
        $this->assertSame('mail', $send->properties['results'][0]['channel']);
    }

    /**
     * 결제 행위 3종 — 결제 시작·결제 완료(카드), 무통장 입금 확인 (S21)
     *
     * @scenario activity_log=payment_start|paid|deposit_confirm
     *
     * @effects activity_log_rows_per_payment_action
     *
     * @return void 반환값 없음
     */
    public function test_payment_actions(): void
    {
        [$card, $cardToken] = $this->makePersonalPayment();
        $this->postJson(self::PUBLIC.$cardToken.'/pay', ['payment_method' => 'card', 'expected_amount' => 5000])->assertOk();
        app(PersonalPaymentCheckoutService::class)->approve($card->fresh(), ['paymentKey' => 'TX-'.$card->id]);
        $this->assertOneRowEach($card, ['create', 'payment_start', 'paid']);
        $paid = ActivityLog::where('loggable_id', $card->id)->where('action', 'personal_payment.paid')->first();
        $this->assertSame('card', $paid->properties['payment_method']);
        $this->assertSame('TX-'.$card->id, $paid->properties['transaction_id']);

        [$dbank, $dbankToken] = $this->makePersonalPayment();
        $this->postJson(self::PUBLIC.$dbankToken.'/pay', ['payment_method' => 'dbank', 'expected_amount' => 5000])->assertOk();
        $this->actingAs($this->personalPaymentAdmin())->postJson(self::ADMIN.'/'.$dbank->payment_number.'/confirm-deposit', ['amount' => 5000, 'depositor_name' => '홍길동'])->assertOk();
        $this->assertOneRowEach($dbank, ['payment_start', 'deposit_awaiting', 'paid', 'deposit_confirm']);
        $this->assertSame('홍길동', ActivityLog::where('loggable_id', $dbank->id)->where('action', 'personal_payment.deposit_confirm')->first()->properties['depositor_name']);
    }

    /**
     * 사후 행위 3종 — 환불·현금영수증 발급·현금영수증 취소 (S21)
     *
     * @scenario activity_log=refund|cash_receipt_issue|cash_receipt_cancel
     *
     * @effects activity_log_rows_per_after_payment_action
     *
     * @return void 반환값 없음
     */
    public function test_refund_and_cash_receipt_actions(): void
    {
        HookManager::addFilter('sirsoft-ecommerce.cash_receipt.registered_providers', fn (array $p) => [...$p, ['id' => 'testcr', 'name' => 'Test CR']]);
        $settings = app(EcommerceSettingsService::class);
        $order = $settings->getSettings('order_settings');
        $order['cash_receipt_provider'] = 'testcr';
        $settings->saveSettings(['order_settings' => $order]);
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.cash_receipt_issue', fn () => ['success' => true, 'receipt_key' => 'RK-LOG', 'receipt_url' => 'https://example.test/r', 'issue_number' => 'N1']);
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.cash_receipt_cancel', fn () => ['success' => true]);

        [$payment, $token] = $this->makePersonalPayment();
        $this->postJson(self::PUBLIC.$token.'/pay', ['payment_method' => 'bank', 'expected_amount' => 5000])->assertOk();
        app(PersonalPaymentCheckoutService::class)->approve($payment->fresh(), ['paymentKey' => 'TX-'.$payment->id]);
        $this->actingAs($this->personalPaymentAdmin());
        $this->postJson(self::ADMIN.'/'.$payment->payment_number.'/cash-receipt', ['type' => 'income', 'identifier' => '01012345678', 'identifier_type' => 'phone'])->assertOk();
        $this->deleteJson(self::ADMIN.'/'.$payment->payment_number.'/cash-receipt')->assertOk();
        $this->postJson(self::ADMIN.'/'.$payment->payment_number.'/refunds', ['amount' => 5000])->assertStatus(201);

        $this->assertOneRowEach($payment, ['cash_receipt_issue', 'cash_receipt_cancel', 'refund']);
        $issue = ActivityLog::where('loggable_id', $payment->id)->where('action', 'personal_payment.cash_receipt_issue')->first();
        $this->assertSame('testcr', $issue->properties['provider']);
        $this->assertSame(5000.0, (float) ActivityLog::where('loggable_id', $payment->id)->where('action', 'personal_payment.refund')->first()->properties['amount']);
    }
}
