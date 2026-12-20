<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 개인결제 관리자 API — 생성·수정·삭제·취소·링크·목록·일괄·권한
 *
 * 시나리오 매니페스트: `tests/scenarios/admin-personal-payment.yaml`
 */
class AdminPersonalPaymentCrudTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    private const BASE = '/api/modules/sirsoft-ecommerce/admin/personal-payments';

    private User $admin;

    /**
     * 결제수단·개인결제 설정과 관리자를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings();
        $this->admin = $this->personalPaymentAdmin();
    }

    /**
     * 비회원(이름·휴대폰만) 개인결제를 만든다 — PP 번호, 토큰 해시 64자, 이메일 null.
     *
     * @scenario recipient=guest_phone_only, order_link=standalone
     *
     * @effects personal_payment_created_with_pp_number_and_token_hash
     *
     * @return void 반환값 없음
     */
    public function test_create_guest_phone_only(): void
    {
        $response = $this->actingAs($this->admin)->postJson(self::BASE, $this->personalPaymentInput());

        $response->assertStatus(201);
        $number = $response->json('data.payment_number');
        $this->assertStringStartsWith('PP', $number);
        $this->assertStringContainsString('/personal-payment/', (string) $response->json('data.link_url'));

        $payment = PersonalPayment::where('payment_number', $number)->firstOrFail();
        $this->assertSame(PersonalPaymentStatusEnum::PENDING, $payment->status);
        $this->assertSame(64, strlen((string) $payment->link_token_hash));
        $this->assertNull($payment->recipient_email);
        $this->assertSame('01012345678', $payment->recipient_phone);
        $this->assertSame(hash('sha256', (string) $payment->link_token_encrypted), $payment->link_token_hash);
    }

    /**
     * 회원 받는 사람 + 원 주문 연결 (S12·S14·D4)
     *
     * @scenario recipient=member, order_link=linked
     *
     * @effects personal_payment_links_member_and_order
     *
     * @return void 반환값 없음
     */
    public function test_create_member_with_order_link(): void
    {
        $member = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $member->id]);

        $response = $this->actingAs($this->admin)->postJson(self::BASE, $this->personalPaymentInput([
            'recipient_type' => 'member',
            'user_uuid' => $member->uuid,
            'order_number' => $order->order_number,
        ]));

        $response->assertStatus(201);
        $payment = PersonalPayment::where('payment_number', $response->json('data.payment_number'))->firstOrFail();
        $this->assertSame($member->id, $payment->user_id);
        $this->assertSame($order->id, $payment->order_id);
    }

    /**
     * 입력 검증 — 금액 범위, 휴대폰 필수, 이메일 형식, 지난 기한, 허용 안 된 수단, 없는 회원·주문 (S8·S11)
     *
     * @scenario validation=all
     *
     * @effects personal_payment_validation_rejects_bad_input
     *
     * @return void 반환값 없음
     */
    public function test_validation_errors(): void
    {
        $this->actingAs($this->admin);

        $this->postJson(self::BASE, $this->personalPaymentInput(['amount' => 99]))->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->postJson(self::BASE, $this->personalPaymentInput(['amount' => 100000001]))->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->postJson(self::BASE, $this->personalPaymentInput(['recipient_phone' => '']))->assertStatus(422)->assertJsonValidationErrors('recipient_phone');
        $this->postJson(self::BASE, $this->personalPaymentInput(['recipient_email' => 'not-email']))->assertStatus(422)->assertJsonValidationErrors('recipient_email');
        $this->postJson(self::BASE, $this->personalPaymentInput(['expires_at' => now()->subDay()->format('Y-m-d H:i')]))->assertStatus(422)->assertJsonValidationErrors('expires_at');
        $this->postJson(self::BASE, $this->personalPaymentInput(['title' => str_repeat('가', 201)]))->assertStatus(422)->assertJsonValidationErrors('title');

        $this->postJson(self::BASE, $this->personalPaymentInput(['allowed_payment_methods' => ['point']]))
            ->assertStatus(422)->assertJsonPath('data.code', 'payment_method_not_allowed');
        $this->postJson(self::BASE, $this->personalPaymentInput(['recipient_type' => 'member', 'user_uuid' => 'nope']))
            ->assertStatus(422)->assertJsonPath('data.code', 'member_not_found');
        $this->postJson(self::BASE, $this->personalPaymentInput(['order_number' => 'NO-SUCH']))
            ->assertStatus(422)->assertJsonPath('data.code', 'order_not_found');

        $this->postJson(self::BASE, $this->personalPaymentInput(['amount' => 100]))->assertStatus(201);
        $this->postJson(self::BASE, $this->personalPaymentInput(['amount' => 100000000]))->assertStatus(201);
    }

    /**
     * 설정에서 뺀 수단·주문 결제수단에서 꺼진 수단은 고를 수 없고, 작성 가능 수단이 0개면 no_available_payment_method (S8 ②·D11)
     *
     * @scenario method_source=settings_removed|order_inactive|none
     *
     * @effects creatable_methods_follow_settings_and_order_activation
     *
     * @return void 반환값 없음
     */
    public function test_creatable_methods_follow_settings(): void
    {
        $this->setUpPersonalPaymentSettings(['card', 'bank'], ['bank' => false]);
        $this->actingAs($this->admin);

        $this->postJson(self::BASE, $this->personalPaymentInput(['allowed_payment_methods' => ['vbank']]))
            ->assertStatus(422)->assertJsonPath('data.code', 'payment_method_not_allowed');
        $this->postJson(self::BASE, $this->personalPaymentInput(['allowed_payment_methods' => ['bank']]))
            ->assertStatus(422)->assertJsonPath('data.code', 'payment_method_not_allowed');
        $this->postJson(self::BASE, $this->personalPaymentInput(['allowed_payment_methods' => ['card']]))->assertStatus(201);

        $meta = $this->getJson(self::BASE.'/form-meta')->assertOk();
        $this->assertSame(['card'], array_column(array_filter($meta->json('data.payment_methods'), fn ($m) => $m['selectable']), 'id'));

        $this->setUpPersonalPaymentSettings(['bank'], ['bank' => false]);
        $this->postJson(self::BASE, $this->personalPaymentInput(['allowed_payment_methods' => ['bank']]))
            ->assertStatus(422)->assertJsonPath('data.code', 'no_available_payment_method');
        $this->assertSame(0, $this->getJson(self::BASE.'/form-meta')->json('data.creatable_method_count'));
    }

    /**
     * 수정 — 결제 대기만, 바뀐 칸·토큰 불변·낙관적 잠금·빠진 수단 (S4)
     *
     * @scenario edit_state=pending|waiting_deposit|in_progress|stale|dropped_method
     *
     * @effects personal_payment_update_rules
     *
     * @return void 반환값 없음
     */
    public function test_update_rules(): void
    {
        [$payment] = $this->makePersonalPayment();
        $this->actingAs($this->admin);
        $detail = $this->getJson(self::BASE.'/'.$payment->payment_number)->assertOk();
        $hash = $payment->link_token_hash;

        $body = $this->personalPaymentInput([
            'amount' => 7000,
            'allowed_payment_methods' => ['card', 'bank', 'vbank', 'phone'],
            'expected_updated_at' => $detail->json('data.updated_at_raw'),
        ]);
        $response = $this->putJson(self::BASE.'/'.$payment->payment_number, $body)->assertOk();
        $this->assertEqualsCanonicalizing(['amount', 'allowed_payment_methods'], $response->json('data.changed_fields'));
        $this->assertTrue($response->json('data.customer_visible_changed'));
        $this->assertSame($hash, $payment->fresh()->link_token_hash, '수정해도 링크는 그대로');

        // 낡은 화면(옛 updated_at)으로 저장하면 409 stale
        $this->putJson(self::BASE.'/'.$payment->payment_number, $body)->assertStatus(409)->assertJsonPath('data.code', 'stale');

        // 설정에서 빠진 저장 수단은 조용히 빠지고 알린다
        $this->setUpPersonalPaymentSettings(['card', 'bank', 'vbank']);
        $fresh = $this->getJson(self::BASE.'/'.$payment->payment_number)->json('data.updated_at_raw');
        $dropped = $this->putJson(self::BASE.'/'.$payment->payment_number, array_merge($body, [
            'allowed_payment_methods' => ['card', 'bank', 'vbank', 'phone'], 'expected_updated_at' => $fresh,
        ]))->assertOk();
        $this->assertSame(['phone'], $dropped->json('data.meta.dropped_methods'));
        $this->assertSame(['card', 'bank', 'vbank'], $payment->fresh()->allowed_payment_methods);

        // 결제 진행 중(결제 시작 10분 이내)은 409 in_progress
        $payment->forceFill(['payment_started_at' => now()])->save();
        $this->putJson(self::BASE.'/'.$payment->payment_number, $body)->assertStatus(409)
            ->assertJsonPath('data.code', 'not_editable')->assertJsonPath('data.reason', 'in_progress')
            ->assertJsonPath('errors.reason', 'in_progress'); // 화면은 안내 사유를 errors 에서 읽는다

        // 입금 대기는 수정 불가
        $payment->forceFill(['payment_started_at' => null, 'status' => PersonalPaymentStatusEnum::WAITING_DEPOSIT])->save();
        $this->putJson(self::BASE.'/'.$payment->payment_number, $body)->assertStatus(409)
            ->assertJsonPath('data.reason', 'status_waiting_deposit');
    }

    /**
     * 삭제 — 결제 기록 없는 건만 (S5), 취소 — 결제 전만, 링크 재발급 뒤 옛 토큰 404 (S2)
     *
     * @scenario lifecycle=delete|cancel|regenerate
     *
     * @effects personal_payment_delete_cancel_regenerate
     *
     * @return void 반환값 없음
     */
    public function test_delete_cancel_and_regenerate(): void
    {
        $this->actingAs($this->admin);
        [$a, $tokenA] = $this->makePersonalPayment();

        $newLink = $this->postJson(self::BASE.'/'.$a->payment_number.'/regenerate-link')->assertOk()->json('data.link_url');
        $this->assertStringNotContainsString($tokenA, (string) $newLink);
        $this->getJson('/api/modules/sirsoft-ecommerce/personal-payments/'.$tokenA)->assertNotFound();

        $this->postJson(self::BASE.'/'.$a->payment_number.'/cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson(self::BASE.'/'.$a->payment_number.'/cancel')->assertStatus(409);
        $this->deleteJson(self::BASE.'/'.$a->payment_number)->assertOk();
        $this->assertSoftDeleted('ecommerce_personal_payments', ['id' => $a->id]);

        [$b] = $this->makePersonalPayment();
        PersonalPaymentTransaction::create([
            'personal_payment_id' => $b->id, 'payment_method' => 'card', 'pg_provider' => $this->pg,
            'status' => PersonalPaymentTransactionStatusEnum::PAID, 'amount' => 5000, 'pg_amount' => 5000, 'paid_at' => now(),
        ]);
        $b->forceFill(['status' => PersonalPaymentStatusEnum::PAID, 'paid_amount' => 5000, 'paid_at' => now()])->save();
        $this->deleteJson(self::BASE.'/'.$b->payment_number)->assertStatus(409)->assertJsonPath('data.code', 'not_deletable');
    }

    /**
     * 목록 필터·정렬·상태 칩·권한 (D9)
     *
     * @scenario list_filter=status|search|recipient_type|order_link|amount
     *
     * @effects personal_payment_list_filters_and_counts
     *
     * @return void 반환값 없음
     */
    public function test_list_filters_and_status_counts(): void
    {
        $member = User::factory()->create();
        [$a] = $this->makePersonalPayment(['title' => '[pp930] 제주 배송비', 'amount' => 3000]);
        [$b] = $this->makePersonalPayment(['recipient_type' => 'member', 'user_uuid' => $member->uuid, 'amount' => 9000]);
        $b->forceFill(['status' => PersonalPaymentStatusEnum::CANCELLED])->save();
        $this->actingAs($this->admin);

        $all = $this->getJson(self::BASE)->assertOk();
        $this->assertSame(2, $all->json('data.pagination.total'));
        $this->assertSame(1, $all->json('data.meta.status_counts.pending'));
        $this->assertSame(1, $all->json('data.meta.status_counts.cancelled'));
        $this->assertSame(2, $all->json('data.meta.status_counts.all'));

        $this->assertSame([$a->payment_number], array_column($this->getJson(self::BASE.'?status[]=pending')->json('data.data'), 'payment_number'));
        $this->assertSame([$a->payment_number], array_column($this->getJson(self::BASE.'?search_field=title&search_keyword=제주')->json('data.data'), 'payment_number'));
        $this->assertSame([$b->payment_number], array_column($this->getJson(self::BASE.'?recipient_type=member')->json('data.data'), 'payment_number'));
        $this->assertSame([$b->payment_number], array_column($this->getJson(self::BASE.'?user_uuid='.$member->uuid)->json('data.data'), 'payment_number'));
        $this->assertSame([$b->payment_number], array_column($this->getJson(self::BASE.'?min_amount=5000')->json('data.data'), 'payment_number'));
        $this->assertSame([$b->payment_number, $a->payment_number], array_column($this->getJson(self::BASE.'?sort=amount_desc')->json('data.data'), 'payment_number'));
        $this->assertSame(0, $this->getJson(self::BASE.'?order_link=linked')->json('data.pagination.total'));

        $row = $all->json('data.data.0');
        $this->assertArrayNotHasKey('admin_memo', $row);
        $this->assertStringContainsString('****', (string) $row['recipient']['phone_masked']);
    }

    /**
     * 권한 4종 — 조회만 가진 관리자는 쓰기 403, 삭제 권한 없는 관리자는 삭제 403 (D7)
     *
     * @scenario permission=read_only|no_delete|none
     *
     * @effects personal_payment_permissions_enforced
     *
     * @return void 반환값 없음
     */
    public function test_permissions(): void
    {
        [$payment] = $this->makePersonalPayment();

        $readOnly = $this->personalPaymentAdmin(['read']);
        $this->actingAs($readOnly)->getJson(self::BASE)->assertOk();
        $this->actingAs($readOnly)->postJson(self::BASE, $this->personalPaymentInput())->assertForbidden();
        $this->actingAs($readOnly)->postJson(self::BASE.'/'.$payment->payment_number.'/cancel')->assertForbidden();
        $this->actingAs($readOnly)->postJson(self::BASE.'/'.$payment->payment_number.'/refunds', ['amount' => 1000])->assertForbidden();

        $noDelete = $this->personalPaymentAdmin(['read', 'update', 'refund']);
        $this->actingAs($noDelete)->deleteJson(self::BASE.'/'.$payment->payment_number)->assertForbidden();
        $this->actingAs($noDelete)->postJson(self::BASE.'/bulk/delete', ['payment_numbers' => [$payment->payment_number]])->assertForbidden();

        $nobody = $this->createAdminUser([]);
        $this->actingAs($nobody)->getJson(self::BASE)->assertForbidden();
    }

    /**
     * 일괄 처리 — 대상만 처리, 건너뜀 사유, 미리보기, 100건 초과 422, 기한 연장 한계·만료 미부활 (D10)
     *
     * @scenario bulk_action=send|cancel|delete|extend
     *
     * @effects personal_payment_bulk_actions
     *
     * @return void 반환값 없음
     */
    public function test_bulk_actions(): void
    {
        $this->actingAs($this->admin);
        [$a] = $this->makePersonalPayment();
        [$b] = $this->makePersonalPayment();
        [$c] = $this->makePersonalPayment();
        $c->forceFill(['status' => PersonalPaymentStatusEnum::PAID, 'paid_amount' => 5000, 'paid_at' => now()])->save();
        $numbers = [$a->payment_number, $b->payment_number, $c->payment_number];

        $preview = $this->postJson(self::BASE.'/bulk/cancel', ['payment_numbers' => $numbers, 'preview' => true])->assertOk();
        $this->assertSame(2, $preview->json('data.target'));
        $this->assertSame([['payment_number' => $c->payment_number, 'reason' => 'not_cancellable']], $preview->json('data.skipped'));

        $extend = $this->postJson(self::BASE.'/bulk/extend', ['payment_numbers' => $numbers, 'expires_at' => now()->addDays(10)->format('Y-m-d H:i')])->assertOk();
        $this->assertSame(2, $extend->json('data.processed'));
        $this->postJson(self::BASE.'/bulk/extend', ['payment_numbers' => $numbers, 'expires_at' => now()->addDays(120)->format('Y-m-d H:i')])->assertStatus(422);

        $result = $this->postJson(self::BASE.'/bulk/cancel', ['payment_numbers' => $numbers])->assertOk();
        $this->assertSame(2, $result->json('data.processed'));
        $this->assertCount(1, $result->json('data.skipped'));
        $this->assertSame(PersonalPaymentStatusEnum::CANCELLED, $a->fresh()->status);

        // 만료 건은 기한 연장으로 되살리지 않는다
        $a->forceFill(['status' => PersonalPaymentStatusEnum::EXPIRED])->save();
        $again = $this->postJson(self::BASE.'/bulk/extend', ['payment_numbers' => [$a->payment_number], 'expires_at' => now()->addDays(5)->format('Y-m-d H:i')])->assertOk();
        $this->assertSame([['payment_number' => $a->payment_number, 'reason' => 'expired']], $again->json('data.skipped'));

        $delete = $this->postJson(self::BASE.'/bulk/delete', ['payment_numbers' => $numbers])->assertOk();
        $this->assertSame(2, $delete->json('data.processed'));
        $this->assertSame('has_payment', $delete->json('data.skipped.0.reason'));

        $this->postJson(self::BASE.'/bulk/cancel', ['payment_numbers' => array_map(fn ($i) => 'PP'.$i, range(1, 101))])->assertStatus(422);
    }

    /**
     * 설정 저장 검증 (D11) — 1개 이상·없는 id·마일리지/예치금/무료 거절·꺼진 수단 허용·기본 유효 기간 1~90
     *
     * @scenario setting=valid|empty|internal|unknown|inactive|days
     *
     * @effects personal_payment_setting_validation
     *
     * @return void 반환값 없음
     */
    public function test_settings_validation(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.settings.update', 'sirsoft-ecommerce.settings.read']);
        $this->setUpPersonalPaymentSettings(['card'], ['phone' => false]);
        $current = app(EcommerceSettingsService::class)->getSettings('order_settings');
        $save = fn (array $pp) => $this->actingAs($admin)->putJson('/api/modules/sirsoft-ecommerce/admin/settings', [
            '_tab' => 'order_settings',
            'order_settings' => array_merge($current, ['personal_payment' => $pp]),
        ]);

        $save(['payment_methods' => [], 'default_expire_days' => 7])->assertStatus(422);
        $save(['payment_methods' => ['point'], 'default_expire_days' => 7])->assertStatus(422);
        $save(['payment_methods' => ['nope'], 'default_expire_days' => 7])->assertStatus(422);
        $save(['payment_methods' => ['card'], 'default_expire_days' => 91])->assertStatus(422);
        $save(['payment_methods' => ['card', 'phone'], 'default_expire_days' => 14])->assertOk();

        $this->assertSame(['card', 'phone'], app(EcommerceSettingsService::class)->getSetting('order_settings.personal_payment.payment_methods'));
    }

    /**
     * 개인결제 조회 권한만 가진 운영자도 개인결제 목록 화면의 검색 조건을 저장·조회한다 (D9 ①)
     *
     * @scenario list_filter=status
     *
     * @effects personal_payment_list_filters_and_counts
     *
     * @return void 반환값 없음
     */
    public function test_search_presets_for_personal_payments(): void
    {
        $readOnly = $this->personalPaymentAdmin(['read']);
        $url = '/api/modules/sirsoft-ecommerce/admin/presets';

        $this->actingAs($readOnly)->postJson($url, [
            'name' => '[pp930] 결제 대기',
            'target_screen' => 'personal_payments',
            'conditions' => ['status' => ['pending']],
        ])->assertStatus(201);
        $this->actingAs($readOnly)->getJson($url.'?target_screen=personal_payments')
            ->assertOk()->assertJsonPath('data.0.name', '[pp930] 결제 대기');
    }
}
