<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Helpers\TimezoneHelper;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 개인결제 수정(S4) — 상태별 수정 불가·받는 사람 전환·원 주문 연결/해제·활동 로그 전→후·복제 데이터
 *
 * 시나리오 매니페스트: `tests/scenarios/admin-personal-payment.yaml`
 */
class AdminPersonalPaymentUpdateTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    private const BASE = '/api/modules/sirsoft-ecommerce/admin/personal-payments/';

    private User $admin;

    /**
     * 설정·관리자를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings(mileageEnabled: true);
        $this->admin = $this->personalPaymentAdmin();
    }

    /**
     * 수정 요청을 보냅니다. (상세 응답의 updated_at_raw 를 낙관적 잠금 값으로 싣는다)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<string, mixed>  $overrides  입력
     * @return TestResponse 응답
     */
    private function updateRequest(PersonalPayment $payment, array $overrides): TestResponse
    {
        $raw = $this->actingAs($this->admin)->getJson(self::BASE.$payment->payment_number)->assertOk()->json('data.updated_at_raw');

        return $this->putJson(self::BASE.$payment->payment_number, $this->personalPaymentInput($overrides + ['expected_updated_at' => $raw]));
    }

    /**
     * 만료·취소·결제 완료 건은 409 not_editable (사유 status_*) — 값은 그대로다 (S4)
     *
     * @scenario edit_state=expired|cancelled|paid
     *
     * @effects personal_payment_update_rules
     *
     * @return void 반환값 없음
     */
    public function test_closed_states_are_not_editable(): void
    {
        foreach ([PersonalPaymentStatusEnum::EXPIRED, PersonalPaymentStatusEnum::CANCELLED, PersonalPaymentStatusEnum::PAID] as $status) {
            [$payment] = $this->makePersonalPayment();
            $payment->forceFill(['status' => $status])->save();

            $this->updateRequest($payment, ['amount' => 9000])->assertStatus(409)
                ->assertJsonPath('data.code', 'not_editable')
                ->assertJsonPath('data.reason', 'status_'.$status->value);
            $this->assertSame(5000.0, (float) $payment->fresh()->amount, $status->value.' 건이 고쳐졌다');
        }
    }

    /**
     * 회원 → 비회원 전환 — 회원 연결이 풀리고 마일리지 두 값이 초기화된다 (S4·4-N 공통)
     *
     * @scenario edit_state=member_to_guest
     *
     * @effects personal_payment_recipient_switch_resets_mileage
     *
     * @return void 반환값 없음
     */
    public function test_member_to_guest_switch(): void
    {
        $member = User::factory()->create();
        [$payment] = $this->makePersonalPayment(['recipient_type' => 'member', 'user_uuid' => $member->uuid, 'allow_mileage_use' => true, 'mileage_earn_amount' => 50]);
        $this->assertTrue((bool) $payment->allow_mileage_use);

        $response = $this->updateRequest($payment, ['recipient_type' => 'guest', 'user_uuid' => null, 'allow_mileage_use' => true, 'mileage_earn_amount' => 50])->assertOk();

        $this->assertTrue($response->json('data.recipient_changed'));
        $this->assertContains('user_id', $response->json('data.changed_fields'));
        $fresh = $payment->fresh();
        $this->assertNull($fresh->user_id);
        $this->assertFalse((bool) $fresh->allow_mileage_use);
        $this->assertSame(0.0, (float) $fresh->mileage_earn_amount);
    }

    /**
     * 원 주문 연결·해제를 수정으로 바꾼다 (S14·D4)
     *
     * @scenario edit_state=order_link|order_unlink
     *
     * @effects personal_payment_update_links_and_unlinks_order
     *
     * @return void 반환값 없음
     */
    public function test_link_and_unlink_order(): void
    {
        $order = Order::factory()->create();
        [$payment] = $this->makePersonalPayment();
        $this->assertNull($payment->order_id);

        $linked = $this->updateRequest($payment, ['order_number' => $order->order_number])->assertOk();
        $this->assertSame(['order_id'], $linked->json('data.changed_fields'));
        $this->assertSame($order->id, $payment->fresh()->order_id);

        $unlinked = $this->updateRequest($payment->fresh(), ['order_number' => null])->assertOk();
        $this->assertSame(['order_id'], $unlinked->json('data.changed_fields'));
        $this->assertNull($payment->fresh()->order_id);
    }

    /**
     * 활동 로그 「수정」 행이 바뀐 칸(금액·기한)의 전→후 값을 남긴다 (S21)
     *
     * @scenario edit_state=activity_log_changes
     *
     * @effects personal_payment_update_log_records_before_after
     *
     * @return void 반환값 없음
     */
    public function test_update_log_records_before_and_after(): void
    {
        [$payment] = $this->makePersonalPayment(['amount' => 5000]);
        $oldExpires = $payment->expires_at->copy()->utc()->format('Y-m-d H:i:s');
        $newExpires = now()->addDays(10)->setTimezone(TimezoneHelper::getSiteTimezone() ?: 'UTC')->format('Y-m-d H:i');

        $this->updateRequest($payment, ['amount' => 7000, 'expires_at' => $newExpires])->assertOk();

        $log = ActivityLog::where('loggable_type', $payment->getMorphClass())->where('loggable_id', $payment->id)
            ->where('action', 'personal_payment.update')->latest('id')->firstOrFail();
        $changes = collect($log->properties['changes'])->keyBy('field');
        $this->assertEqualsCanonicalizing(['amount', 'expires_at'], $changes->keys()->all());
        $this->assertSame(['5000.00', '7000.00'], [$changes['amount']['old'], $changes['amount']['new']]);
        $this->assertSame($oldExpires, $changes['expires_at']['old']);
        $this->assertSame($payment->fresh()->expires_at->copy()->utc()->format('Y-m-d H:i:s'), $changes['expires_at']['new']);
        $this->assertNotSame($changes['expires_at']['old'], $changes['expires_at']['new']);
    }

    /**
     * 복제 `?copy=` 데이터 — 원본 값을 채우되 기한은 기본값(지금 + 기본 유효 기간)으로 둔다 (H 복제)
     *
     * @scenario edit_state=copy_payload
     *
     * @effects personal_payment_copy_payload_resets_expiry
     *
     * @return void 반환값 없음
     */
    public function test_copy_payload_uses_default_expiry(): void
    {
        $order = Order::factory()->create();
        [$source] = $this->makePersonalPayment([
            'title' => '[pp930] 복제 원본', 'amount' => 4321, 'recipient_email' => 'copy@example.com', 'order_number' => $order->order_number,
            'allowed_payment_methods' => ['card', 'dbank'],
            'expires_at' => now()->addDays(30)->setTimezone(TimezoneHelper::getSiteTimezone() ?: 'UTC')->format('Y-m-d H:i'),
        ]);
        $source->forceFill(['status' => PersonalPaymentStatusEnum::EXPIRED])->save();

        $prefill = $this->actingAs($this->admin)->getJson(self::BASE.'form-meta?copy='.$source->payment_number)->assertOk()->json('data.prefill');

        $this->assertSame('[pp930] 복제 원본', $prefill['title']);
        $this->assertSame(4321, $prefill['amount']);
        $this->assertSame('copy@example.com', $prefill['recipient_email']);
        $this->assertSame($order->order_number, $prefill['order_number']);
        $this->assertSame(['card', 'dbank'], $prefill['allowed_payment_methods']);
        $this->assertSame(
            TimezoneHelper::toSiteDateTimeString(app(PersonalPaymentService::class)->defaultExpiresAt()),
            $prefill['expires_at'],
            '기한은 원본(30일 뒤)이 아니라 기본값',
        );
        $this->assertNull($this->getJson(self::BASE.'form-meta?copy=PP-NO-SUCH')->assertOk()->json('data.prefill'));
    }
}
