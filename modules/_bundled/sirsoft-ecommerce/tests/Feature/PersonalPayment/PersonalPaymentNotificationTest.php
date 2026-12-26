<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Extension\Helpers\NotificationSyncHelper;
use App\Extension\HookListenerRegistrar;
use App\Extension\HookManager;
use App\Listeners\NotificationHookListener;
use App\Models\NotificationDefinition;
use App\Models\NotificationTemplate;
use App\Models\Role;
use App\Models\User;
use App\Notifications\GenericNotification;
use App\Notifications\GuestNotifiable;
use App\Services\NotificationDefinitionService;
use Illuminate\Support\Facades\Notification;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Listeners\EcommerceNotificationDataListener;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCheckoutService;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentNotificationData;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Tests\Helpers\MocksChannelReadiness;

/**
 * 개인결제 알림(S17·S18·D5) — 만료 알림 발송 1회·재실행 중복 없음·운영자 취소 건 미발송·운영진 만료 알림(켜면 발송)·
 * 발송 창 SMS 잠금·비회원 휴대폰만 SMS 발송 시도·환불 알림 링크 없음·정의 7종 변수·채널
 *
 * 시나리오 매니페스트: `tests/scenarios/admin-personal-payment.yaml`
 */
class PersonalPaymentNotificationTest extends ModuleTestCase
{
    use BuildsPersonalPayments;
    use MocksChannelReadiness;

    private const TYPES = [
        'personal_payment_requested', 'personal_payment_awaiting_deposit', 'personal_payment_paid', 'personal_payment_paid_admin',
        'personal_payment_refunded', 'personal_payment_expired', 'personal_payment_expired_admin',
    ];

    /**
     * 설정·알림 정의 7종·리스너·운영진 회원을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings();
        $this->mockAllChannelsReady();

        $helper = app(NotificationSyncHelper::class);
        foreach (collect((new Module)->getNotificationDefinitions())->whereIn('type', self::TYPES) as $data) {
            $definition = $helper->syncDefinition($data + ['extension_type' => 'module', 'extension_identifier' => 'sirsoft-ecommerce']);
            foreach ($data['templates'] as $template) {
                $helper->syncTemplate($definition->id, $template);
            }
        }
        app(NotificationDefinitionService::class)->invalidateAllCache();
        HookListenerRegistrar::register(EcommerceNotificationDataListener::class, 'sirsoft-ecommerce');
        app(NotificationHookListener::class)->registerDynamicHooks();
        Notification::fake();
    }

    /**
     * 그 회원에게 간 이 유형 알림 수를 셉니다.
     *
     * @param  User  $user  회원
     * @param  string  $type  알림 유형
     * @param  string|null  $paymentNumber  개인결제 번호 (null 이면 전부)
     * @return int 건수
     */
    private function sentCount(User $user, string $type, ?string $paymentNumber = null): int
    {
        return Notification::sent($user, GenericNotification::class)
            ->filter(fn (GenericNotification $n) => $n->getType() === $type && ($paymentNumber === null || ($n->getData()['payment_number'] ?? null) === $paymentNumber))
            ->count();
    }

    /**
     * 기한이 지난 회원 건을 만듭니다.
     *
     * @param  User  $member  회원
     * @return PersonalPayment 개인결제
     */
    private function pastDueFor(User $member): PersonalPayment
    {
        [$payment] = $this->makePersonalPayment(['recipient_type' => 'member', 'user_uuid' => $member->uuid]);
        $payment->forceFill(['expires_at' => now()->subMinute()])->save();

        return $payment->fresh();
    }

    /**
     * 만료 알림 — 만료 명령이 고객에게 실제로 보내고(켜진 템플릿 수만큼, 한 번의 발송), 명령을 다시 돌려도 늘지 않는다.
     * 운영자가 취소한 건은 기한이 지나도 만료 알림이 없다 (S18)
     *
     * @scenario notification=expired_sent_once|expired_rerun|cancelled_no_expired
     *
     * @effects personal_payment_expired_notification_sent_once
     *
     * @return void 반환값 없음
     */
    public function test_expired_notification_once_and_not_for_cancelled(): void
    {
        $member = User::factory()->create();
        $due = $this->pastDueFor($member);
        $cancelled = $this->pastDueFor($member);
        $this->actingAs($this->personalPaymentAdmin())->postJson('/api/modules/sirsoft-ecommerce/admin/personal-payments/'.$cancelled->payment_number.'/cancel')->assertOk();
        $this->app['auth']->forgetGuards();
        $active = NotificationTemplate::query()->whereHas('definition', fn ($q) => $q->where('type', 'personal_payment_expired'))->where('is_active', true)->count();

        $this->artisan('sirsoft-ecommerce:expire-personal-payments')->assertSuccessful();
        $first = $this->sentCount($member, 'personal_payment_expired', $due->payment_number);
        $this->artisan('sirsoft-ecommerce:expire-personal-payments')->assertSuccessful();

        $this->assertGreaterThan(0, $first, '만료 알림이 나가지 않았다');
        $this->assertSame($active, $first, '한 번의 발송(켜진 템플릿 채널마다 1)');
        $this->assertSame($first, $this->sentCount($member, 'personal_payment_expired', $due->payment_number), '재실행에 중복 발송');
        $this->assertSame(0, $this->sentCount($member, 'personal_payment_expired', $cancelled->payment_number), '운영자 취소 건에 만료 알림');
        $this->assertSame(PersonalPaymentStatusEnum::CANCELLED, $cancelled->fresh()->status);
    }

    /**
     * 운영진 만료 알림 — 기본 꺼짐이라 발송 0, 템플릿을 켜면 다음 만료 건부터 발송 (S18)
     *
     * @scenario notification=staff_expired_off|staff_expired_on
     *
     * @effects personal_payment_staff_expired_notification_opt_in
     *
     * @return void 반환값 없음
     */
    public function test_staff_expired_notification_is_opt_in(): void
    {
        $staff = User::factory()->create();
        $staff->roles()->attach(Role::firstOrCreate(['identifier' => 'admin'], ['name' => ['ko' => '관리자', 'en' => 'Administrator']])->id);
        $member = User::factory()->create();

        $off = $this->pastDueFor($member);
        $this->artisan('sirsoft-ecommerce:expire-personal-payments')->assertSuccessful();
        $this->assertSame(PersonalPaymentStatusEnum::EXPIRED, $off->fresh()->status);
        $this->assertSame(0, $this->sentCount($staff, 'personal_payment_expired_admin'), '기본 꺼짐인데 나갔다');

        $definition = NotificationDefinition::query()->where('type', 'personal_payment_expired_admin')->firstOrFail();
        NotificationTemplate::query()->where('definition_id', $definition->id)->update(['is_active' => true]);
        app(NotificationDefinitionService::class)->invalidateAllCache();

        $on = $this->pastDueFor($member);
        $this->artisan('sirsoft-ecommerce:expire-personal-payments')->assertSuccessful();
        $this->assertGreaterThan(0, $this->sentCount($staff, 'personal_payment_expired_admin', $on->payment_number));
        $this->assertSame(0, $this->sentCount($staff, 'personal_payment_expired_admin', $off->payment_number));
    }

    /**
     * 발송 창 — 문자 채널(비즈뿌리오)이 없거나 꺼졌으면 SMS·알림톡 잠금(channel_unavailable), 채널이 생기면 그 사유가 풀린다 (S17)
     *
     * @scenario send=sms_channel_unavailable
     *
     * @effects send_channels_lock_sms_without_provider
     *
     * @return void 반환값 없음
     */
    public function test_sms_locked_without_sms_provider(): void
    {
        [$payment] = $this->makePersonalPayment();
        $admin = $this->personalPaymentAdmin();
        $url = '/api/modules/sirsoft-ecommerce/admin/personal-payments/'.$payment->payment_number.'/send-channels';

        $locked = collect($this->actingAs($admin)->getJson($url)->assertOk()->json('data.channels'))->keyBy('channel');
        $this->assertFalse($locked['sms']['available']);
        $this->assertSame('channel_unavailable', $locked['sms']['reason']);
        $this->assertSame('channel_unavailable', $locked['alimtalk']['reason']);
        $this->assertSame('010-****-5678', $locked['sms']['address'], '주소는 있는데 채널 때문에 잠김');

        HookManager::addFilter('core.notification.filter_available_channels', fn (array $channels) => [...$channels, ['id' => 'sms', 'name' => 'SMS', 'allow_guest' => true]]);
        $unlocked = collect($this->getJson($url)->assertOk()->json('data.channels'))->keyBy('channel');
        $this->assertNotSame('channel_unavailable', $unlocked['sms']['reason']);
    }

    /**
     * 비회원 휴대폰만 있는 건에 문자로 링크를 보내면 휴대폰 수신자로 발송을 시도한다(가짜 문자 채널) (D5·S17)
     *
     * @scenario send=guest_phone_only_sms
     *
     * @effects send_sms_to_guest_phone_only
     *
     * @return void 반환값 없음
     */
    public function test_guest_phone_only_sms_send_attempt(): void
    {
        HookManager::addFilter('core.notification.filter_available_channels', fn (array $channels) => [...$channels, ['id' => 'sms', 'name' => 'SMS', 'allow_guest' => true]]);
        $definition = NotificationDefinition::query()->where('type', 'personal_payment_requested')->firstOrFail();
        NotificationTemplate::create([
            'definition_id' => $definition->id, 'channel' => 'sms',
            'subject' => ['ko' => '결제 요청'], 'body' => ['ko' => '{title} {amount} {payment_link}'],
            'recipients' => [['type' => 'trigger_user']], 'is_active' => true, 'is_default' => true,
        ]);
        app(NotificationDefinitionService::class)->invalidateAllCache();
        [$payment] = $this->makePersonalPayment(['recipient_email' => null]);

        $response = $this->actingAs($this->personalPaymentAdmin())
            ->postJson('/api/modules/sirsoft-ecommerce/admin/personal-payments/'.$payment->payment_number.'/send', ['channels' => ['sms']])->assertOk();

        $this->assertSame('sms', $response->json('data.results.0.channel'));
        $this->assertNotSame('no_recipient_sms', $response->json('data.results.0.reason'));
        $guest = new GuestNotifiable(null, '홍길동', $payment->recipient_locale, '01012345678');
        Notification::assertSentTo($guest, GenericNotification::class, fn (GenericNotification $n) => $n->getType() === 'personal_payment_requested'
            && ($n->getData()['_recipient_phone'] ?? null) === '01012345678'
            && str_contains((string) ($n->getData()['payment_link'] ?? ''), '/personal-payment/'));
    }

    /**
     * 환불·완료 알림에는 결제 링크가 없다 — 템플릿에 {payment_link} 가 없고 실제 발송 데이터의 링크도 비어 있다 (S18)
     *
     * @scenario notification=refund_without_link
     *
     * @effects personal_payment_refund_notification_has_no_link
     *
     * @return void 반환값 없음
     */
    public function test_refund_notification_has_no_link(): void
    {
        foreach (['personal_payment_refunded', 'personal_payment_paid'] as $type) {
            $templates = NotificationTemplate::query()->whereHas('definition', fn ($q) => $q->where('type', $type))->get();
            $this->assertNotEmpty($templates);
            $this->assertStringNotContainsString('{payment_link}', json_encode($templates->map->only(['subject', 'body', 'click_url'])->all(), JSON_UNESCAPED_UNICODE), $type);
        }

        $member = User::factory()->create();
        [$payment, $token] = $this->makePersonalPayment(['recipient_type' => 'member', 'user_uuid' => $member->uuid]);
        $this->postJson('/api/modules/sirsoft-ecommerce/personal-payments/'.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => 5000])->assertOk();
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.approve', fn (array $d, $p, PersonalPaymentTransaction $t) => array_merge($d, ['handled' => true, 'success' => true, 'status' => 'paid', 'transaction_id' => 'TX-N', 'paid_amount' => (int) $t->pg_amount]));
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.refund', fn () => ['handled' => true, 'success' => true, 'transaction_id' => 'CN-N']);
        app(PersonalPaymentCheckoutService::class)->approve($payment->fresh(), ['paymentKey' => 'TX-N']);
        $this->actingAs($this->personalPaymentAdmin())->postJson('/api/modules/sirsoft-ecommerce/admin/personal-payments/'.$payment->payment_number.'/refunds', ['amount' => 2000])->assertStatus(201);

        $refunded = Notification::sent($member, GenericNotification::class)->filter(fn (GenericNotification $n) => $n->getType() === 'personal_payment_refunded');
        $this->assertNotEmpty($refunded, '환불 알림이 나가지 않았다');
        foreach ($refunded as $n) {
            $this->assertSame('', $n->getData()['payment_link'] ?? '');
            $this->assertStringContainsString('2,000', (string) $n->getData()['refund_amount']);
        }
    }

    /**
     * 정의 7종의 변수·채널 — 선언한 변수는 데이터 빌더가 전부 채우고, 채널은 메일·사이트 알림이다 (S18)
     *
     * @scenario notification=definition_variables
     *
     * @effects personal_payment_notification_variables_declared_and_built
     *
     * @return void 반환값 없음
     */
    public function test_definition_variables_and_channels(): void
    {
        $common = ['name', 'app_name', 'site_name', 'payment_number', 'title', 'amount', 'expires_at', 'recipient_name'];
        $expected = [
            'personal_payment_requested' => ['is_updated', 'updated_notice', 'payment_link'],
            'personal_payment_awaiting_deposit' => ['deposit_amount', 'vbank_name', 'vbank_number', 'vbank_holder', 'vbank_due_at', 'payment_link'],
            'personal_payment_paid' => ['payment_method', 'paid_at', 'mileage_earned', 'mypage_link'],
            'personal_payment_paid_admin' => ['payment_method', 'paid_at', 'deposit_after_close', 'admin_link'],
            'personal_payment_refunded' => ['refund_amount', 'refunded_total', 'mileage_reclaimed', 'mypage_link'],
            'personal_payment_expired' => ['mypage_link'],
            'personal_payment_expired_admin' => ['payment_method', 'paid_at', 'deposit_after_close', 'admin_link'],
        ];
        $definitions = collect((new Module)->getNotificationDefinitions())->keyBy('type');
        [$payment] = $this->makePersonalPayment();
        $builder = app(PersonalPaymentNotificationData::class);

        foreach ($expected as $type => $extra) {
            $this->assertTrue($definitions->has($type), $type);
            $declared = array_column($definitions[$type]['variables'], 'key');
            $this->assertEqualsCanonicalizing(array_merge($common, $extra), $declared, $type.' 변수 목록');
            $this->assertSame(['mail', 'database'], $definitions[$type]['channels'], $type.' 채널');
            $this->assertEqualsCanonicalizing(['mail', 'database'], array_column($definitions[$type]['templates'], 'channel'), $type.' 템플릿 채널');

            $built = $builder->build($type, $payment);
            foreach ($declared as $key) {
                $this->assertArrayHasKey($key, $built, $type.' 선언 변수 '.$key.' 를 빌더가 채우지 않는다');
            }
        }
    }
}
