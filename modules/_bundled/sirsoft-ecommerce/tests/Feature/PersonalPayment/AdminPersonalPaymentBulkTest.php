<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Extension\Helpers\NotificationSyncHelper;
use App\Extension\HookManager;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\NotificationDefinitionService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Tests\Helpers\MocksChannelReadiness;

/**
 * 개인결제 일괄 처리(D10) — 대상만 처리·「처리 + 건너뜀 = 요청 수」·가상계좌 닫기 실패 건만 건너뜀·기한 연장 과거 422·
 * 건마다 활동 로그·일괄 발송 채널별 건너뜀
 *
 * 시나리오 매니페스트: `tests/scenarios/admin-personal-payment.yaml`
 */
class AdminPersonalPaymentBulkTest extends ModuleTestCase
{
    use BuildsPersonalPayments;
    use MocksChannelReadiness;

    private const BASE = '/api/modules/sirsoft-ecommerce/admin/personal-payments/bulk/';

    private User $admin;

    /**
     * 설정·관리자·요청 알림 정의를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings();
        $this->admin = $this->personalPaymentAdmin();
        $this->mockAllChannelsReady();
        $this->syncRequestedDefinition();
        Notification::fake();
    }

    /**
     * 요청 알림 정의·템플릿을 넣습니다. (발송 창 채널 판정이 켜진 템플릿을 본다)
     *
     * @return void 반환값 없음
     */
    private function syncRequestedDefinition(): void
    {
        $data = collect((new Module)->getNotificationDefinitions())->firstWhere('type', 'personal_payment_requested')
            + ['extension_type' => 'module', 'extension_identifier' => 'sirsoft-ecommerce'];
        $helper = app(NotificationSyncHelper::class);
        $definition = $helper->syncDefinition($data);
        foreach ($data['templates'] as $template) {
            $helper->syncTemplate($definition->id, $template);
        }
        app(NotificationDefinitionService::class)->invalidateAllCache();
    }

    /**
     * 상태를 바꾼 개인결제를 만듭니다.
     *
     * @param  PersonalPaymentStatusEnum  $status  상태
     * @param  array<string, mixed>  $overrides  입력
     * @return PersonalPayment 개인결제
     */
    private function payment(PersonalPaymentStatusEnum $status = PersonalPaymentStatusEnum::PENDING, array $overrides = []): PersonalPayment
    {
        [$payment] = $this->makePersonalPayment($overrides);
        if ($status !== PersonalPaymentStatusEnum::PENDING) {
            $payment->forceFill(['status' => $status])->save();
        }

        return $payment->fresh();
    }

    /**
     * 가상계좌 입금 대기 건을 만듭니다.
     *
     * @return PersonalPayment 개인결제
     */
    private function vbankWaiting(): PersonalPayment
    {
        $payment = $this->payment();
        PersonalPaymentTransaction::create([
            'personal_payment_id' => $payment->id, 'payment_method' => 'vbank', 'pg_provider' => $this->pg,
            'status' => PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT, 'amount' => 5000, 'pg_amount' => 5000, 'transaction_id' => 'VB-'.$payment->id,
        ]);
        $payment->forceFill(['status' => PersonalPaymentStatusEnum::WAITING_DEPOSIT])->save();

        return $payment->fresh();
    }

    /**
     * 일괄 요청을 보냅니다.
     *
     * @param  string  $action  동작
     * @param  array<int, string>  $numbers  번호
     * @param  array<string, mixed>  $extra  추가 본문
     * @return TestResponse 응답
     */
    private function bulk(string $action, array $numbers, array $extra = []): TestResponse
    {
        return $this->actingAs($this->admin)->postJson(self::BASE.$action, ['payment_numbers' => $numbers] + $extra);
    }

    /**
     * 처리 수 + 건너뜀 수 = 요청 수 를 확인합니다.
     *
     * @param  TestResponse  $response  응답
     * @param  int  $requested  요청 수
     * @return void 반환값 없음
     */
    private function assertBalanced(TestResponse $response, int $requested): void
    {
        $response->assertOk();
        $this->assertSame($requested, $response->json('data.processed') + count($response->json('data.skipped')), '처리 + 건너뜀 ≠ 요청 수');
    }

    /**
     * 4종 모두 대상만 처리하고 처리 + 건너뜀 = 요청 수 — 발송은 결제 대기만(그 밖 not_pending), 없는 번호는 not_found (D10)
     *
     * @scenario bulk_action=send|cancel|delete|extend
     *
     * @effects personal_payment_bulk_counts_balance
     *
     * @return void 반환값 없음
     */
    public function test_targets_only_and_counts_balance(): void
    {
        // 발송 — 결제 대기만
        $p1 = $this->payment(overrides: ['recipient_email' => 'a@example.com']);
        $p2 = $this->payment(overrides: ['recipient_email' => 'b@example.com']);
        $waiting = $this->payment(PersonalPaymentStatusEnum::WAITING_DEPOSIT, ['recipient_email' => 'c@example.com']);
        $paid = $this->payment(PersonalPaymentStatusEnum::PAID, ['recipient_email' => 'd@example.com']);
        $send = $this->bulk('send', [$p1->payment_number, $p2->payment_number, $waiting->payment_number, $paid->payment_number, 'PP-NO-SUCH'], ['channels' => ['mail']]);
        $this->assertBalanced($send, 5);
        $this->assertSame(2, $send->json('data.processed'));
        $this->assertEqualsCanonicalizing(
            [[$waiting->payment_number, 'not_pending'], [$paid->payment_number, 'not_pending'], ['PP-NO-SUCH', 'not_found']],
            array_map(fn ($s) => [$s['payment_number'], $s['reason']], $send->json('data.skipped')),
        );
        $this->assertSame(2, ActivityLog::where('action', 'personal_payment.send')->count(), '발송 대상 건만 발송 기록');

        // 취소 — 열린 건만
        [$c1, $c2, $c3] = [$this->payment(), $this->payment(PersonalPaymentStatusEnum::EXPIRED), $this->payment(PersonalPaymentStatusEnum::PAID)];
        $cancel = $this->bulk('cancel', [$c1->payment_number, $c2->payment_number, $c3->payment_number]);
        $this->assertBalanced($cancel, 3);
        $this->assertSame(1, $cancel->json('data.processed'));

        // 기한 연장 — 결제 대기만(입금 대기·만료 건너뜀)
        [$e1, $e2, $e3] = [$this->payment(), $this->payment(PersonalPaymentStatusEnum::WAITING_DEPOSIT), $this->payment(PersonalPaymentStatusEnum::EXPIRED)];
        $extend = $this->bulk('extend', [$e1->payment_number, $e2->payment_number, $e3->payment_number], ['expires_at' => now()->addDays(10)->format('Y-m-d H:i')]);
        $this->assertBalanced($extend, 3);
        $this->assertSame(['waiting_deposit', 'expired'], array_column($extend->json('data.skipped'), 'reason'));

        // 삭제 — 결제 기록 없는 건만
        [$d1, $d2] = [$this->payment(PersonalPaymentStatusEnum::CANCELLED), $this->payment(PersonalPaymentStatusEnum::PAID)];
        $delete = $this->bulk('delete', [$d1->payment_number, $d2->payment_number]);
        $this->assertBalanced($delete, 2);
        $this->assertSame([['payment_number' => $d2->payment_number, 'reason' => 'has_payment']], $delete->json('data.skipped'));
        $this->assertSoftDeleted('ecommerce_personal_payments', ['id' => $d1->id]);
    }

    /**
     * 일괄 취소 — 가상계좌 닫기에 실패한 건만 pg_close_failed 로 건너뛰고 그 건은 입금 대기로 남는다, 나머지는 처리 (D10)
     *
     * @scenario bulk_action=cancel_pg_close_failed
     *
     * @effects personal_payment_bulk_cancel_skips_only_close_failure
     *
     * @return void 반환값 없음
     */
    public function test_cancel_skips_only_vbank_close_failure(): void
    {
        $failing = $this->vbankWaiting();
        $closing = $this->vbankWaiting();
        $pending = $this->payment();
        $closed = [];
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.close_vbank', function (array $default, PersonalPayment $p) use ($failing, &$closed) {
            $closed[] = $p->payment_number;

            return $p->id === $failing->id
                ? ['handled' => true, 'success' => false, 'error_code' => 'PG_REJECT', 'error_message' => '거절']
                : ['handled' => true, 'success' => true];
        });

        $result = $this->bulk('cancel', [$failing->payment_number, $closing->payment_number, $pending->payment_number]);

        $this->assertBalanced($result, 3);
        $this->assertSame(2, $result->json('data.processed'));
        $this->assertSame([['payment_number' => $failing->payment_number, 'reason' => 'pg_close_failed']], $result->json('data.skipped'));
        $this->assertEqualsCanonicalizing([$failing->payment_number, $closing->payment_number], $closed);
        $this->assertSame(PersonalPaymentStatusEnum::WAITING_DEPOSIT, $failing->fresh()->status);
        $this->assertSame(PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT, $failing->transactions()->first()->status);
        $this->assertSame(PersonalPaymentStatusEnum::CANCELLED, $closing->fresh()->status);
        $this->assertSame(PersonalPaymentStatusEnum::CANCELLED, $pending->fresh()->status);
    }

    /**
     * 기한 연장 — 지난 시각은 422, 아무것도 바뀌지 않는다 (D10)
     *
     * @scenario bulk_action=extend_past
     *
     * @effects personal_payment_bulk_extend_rejects_past
     *
     * @return void 반환값 없음
     */
    public function test_extend_rejects_past(): void
    {
        $payment = $this->payment();
        $before = $payment->expires_at->toIso8601String();

        $this->bulk('extend', [$payment->payment_number], ['expires_at' => now()->subHour()->format('Y-m-d H:i')])
            ->assertStatus(422)->assertJsonValidationErrors('expires_at');
        $this->bulk('extend', [$payment->payment_number], ['expires_at' => ''])->assertStatus(422);

        $this->assertSame($before, $payment->fresh()->expires_at->toIso8601String());
    }

    /**
     * 건마다 활동 로그 1행 — 일괄 취소는 건마다 cancel, 일괄 기한 연장은 건마다 update(기한 전→후) (D10·S21)
     *
     * @scenario bulk_action=activity_log_per_item
     *
     * @effects personal_payment_bulk_logs_each_item
     *
     * @return void 반환값 없음
     */
    public function test_activity_log_per_item(): void
    {
        $extendTargets = [$this->payment(), $this->payment(), $this->payment()];
        $this->bulk('extend', array_map(fn ($p) => $p->payment_number, $extendTargets), ['expires_at' => now()->addDays(20)->format('Y-m-d H:i')])->assertOk();
        foreach ($extendTargets as $p) {
            $logs = ActivityLog::where('loggable_id', $p->id)->where('loggable_type', $p->getMorphClass())->where('action', 'personal_payment.update')->get();
            $this->assertCount(1, $logs, $p->payment_number);
            $this->assertSame('expires_at', $logs->first()->properties['changes'][0]['field']);
        }

        $cancelTargets = [$this->payment(), $this->payment()];
        $this->bulk('cancel', array_map(fn ($p) => $p->payment_number, $cancelTargets))->assertOk();
        foreach ($cancelTargets as $p) {
            $this->assertSame(1, ActivityLog::where('loggable_id', $p->id)->where('loggable_type', $p->getMorphClass())->where('action', 'personal_payment.cancel')->count(), $p->payment_number);
        }
    }

    /**
     * 일괄 발송의 채널별 건너뜀 — 이메일 없는 비회원 건은 메일 채널만 no_recipient_mail 로 건너뛰고 다른 건은 보낸다 (D10·S17)
     *
     * @scenario bulk_action=send_channel_skip
     *
     * @effects personal_payment_bulk_send_skips_channel_without_address
     *
     * @return void 반환값 없음
     */
    public function test_send_skips_channel_without_address(): void
    {
        $noEmail = $this->payment();
        $withEmail = $this->payment(overrides: ['recipient_email' => 'pp930@example.com']);

        $result = $this->bulk('send', [$noEmail->payment_number, $withEmail->payment_number], ['channels' => ['mail']])->assertOk();

        $this->assertContains(['payment_number' => $noEmail->payment_number, 'reason' => 'no_recipient_mail'], $result->json('data.skipped'));
        $this->assertNotContains($withEmail->payment_number, array_column($result->json('data.skipped'), 'payment_number'));
        $sent = ActivityLog::where('loggable_id', $withEmail->id)->where('action', 'personal_payment.send')->firstOrFail();
        $this->assertSame('mail', $sent->properties['results'][0]['channel']);
        $this->assertNotSame('no_recipient_mail', $sent->properties['results'][0]['reason'], '이메일이 있는 건의 메일은 건너뛰지 않는다');
        $this->assertSame('no_recipient_mail', ActivityLog::where('loggable_id', $noEmail->id)->where('action', 'personal_payment.send')->firstOrFail()->properties['results'][0]['reason']);
        // 고른 채널이 하나도 나가지 않은 건은 「처리」가 아니다 — 건 단위로 「처리 + 건너뜀 = 요청 수」
        $this->assertSame(1, $result->json('data.processed'));
        $this->assertSame(2, $result->json('data.processed') + count($result->json('data.skipped')));
        $this->assertSame([], $result->json('data.channel_skipped'));
    }

    /**
     * 일괄 발송에서 한 채널만 건너뛴 건(다른 채널은 나감)은 처리에 들고 channel_skipped 에 따로 실린다 — 건 단위 등식 유지 (D10)
     *
     * @scenario bulk_action=send_partial_channel_skip
     *
     * @effects personal_payment_bulk_send_skips_channel_without_address
     *
     * @return void 반환값 없음
     */
    public function test_partial_channel_skip_counts_as_processed(): void
    {
        $noEmail = $this->payment();

        // 휴대폰은 있으니 문자 채널은 주소 판정을 통과한다(발송 가능 여부와 무관 — 건너뜀은 주소 없음만 센다)
        $result = $this->bulk('send', [$noEmail->payment_number], ['channels' => ['mail', 'sms']])->assertOk();

        $this->assertSame(1, $result->json('data.processed'));
        $this->assertSame([], $result->json('data.skipped'));
        $this->assertSame([['payment_number' => $noEmail->payment_number, 'channel' => 'mail', 'reason' => 'no_recipient_mail']], $result->json('data.channel_skipped'));
    }
}
