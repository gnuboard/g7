<?php

namespace Tests\Feature\Notifications;

use App\Extension\HookManager;
use App\Listeners\NotificationHookListener;
use App\Models\NotificationDefinition;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Notifications\DeliveryReport;
use App\Notifications\GenericNotification;
use App\Notifications\GuestNotifiable;
use App\Services\NotificationDefinitionService;
use App\Services\NotificationDeliveryGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Helpers\MocksChannelReadiness;
use Tests\TestCase;

/**
 * 휴대폰만 있는 비회원 알림 수신자 (7.2.3 — 개인결제)
 *
 * 이메일이 없어도 휴대폰이 있으면 비회원 수신자가 만들어지고, 메일 채널만 「건너뜀」으로 남고 다른 채널은 계속 간다.
 * 이메일만 있는 기존 비회원 경로는 그대로다.
 */
class GuestPhoneOnlyRecipientTest extends TestCase
{
    use MocksChannelReadiness;
    use RefreshDatabase;

    /**
     * 메일 채널을 준비 완료로 고정하고 알림을 가짜로 바꿉니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->enableMailChannelReadiness();
        $this->mockAllChannelsReady();
    }

    /**
     * 휴대폰만 있는 컨텍스트로 수신자가 만들어진다.
     *
     * @scenario contact=phone_only
     *
     * @effects guest_recipient_created_from_phone_only
     *
     * @return void 반환값 없음
     */
    public function test_phone_only_context_creates_recipient(): void
    {
        $guest = GuestNotifiable::fromContext(['email' => '', 'phone' => '010-1234-5678', 'name' => '홍길동', 'locale' => 'ko']);

        $this->assertNotNull($guest);
        $this->assertNull($guest->email);
        $this->assertSame('01012345678', $guest->phone);
        $this->assertFalse($guest->hasEmail());
        $this->assertNull($guest->routeNotificationForMail());
        $this->assertSame('guest:phone:'.sha1('01012345678'), $guest->getKey());
    }

    /**
     * 이메일·휴대폰이 모두 없으면 수신자를 만들지 않는다.
     *
     * @scenario contact=none
     *
     * @effects guest_recipient_not_created_without_contact
     *
     * @return void 반환값 없음
     */
    public function test_no_contact_creates_nothing(): void
    {
        $this->assertNull(GuestNotifiable::fromContext(['email' => '', 'phone' => '']));
        $this->assertNull(GuestNotifiable::fromContext(['email' => 'not-an-email', 'phone' => '12']));
    }

    /**
     * 이메일만 있는 기존 경로는 그대로다 (키·메일 라우팅·왕복).
     *
     * @scenario contact=email_only
     *
     * @effects email_only_guest_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_email_only_guest_is_unchanged(): void
    {
        $guest = GuestNotifiable::fromContext(['email' => 'Guest@Example.com', 'name' => '손님']);

        $this->assertNotNull($guest);
        $this->assertNull($guest->phone);
        $this->assertSame('guest:'.sha1('guest@example.com'), $guest->getKey());
        $this->assertSame(['Guest@Example.com' => '손님'], $guest->routeNotificationForMail());
    }

    /**
     * toContext ↔ fromContext 가 휴대폰까지 왕복한다(대량 발송 자식 잡의 수신자 직렬화).
     *
     * @scenario contact=phone_only
     *
     * @effects guest_context_round_trips_phone
     *
     * @return void 반환값 없음
     */
    public function test_context_round_trip_keeps_phone(): void
    {
        $guest = new GuestNotifiable(null, '홍길동', 'en', '01099998888');
        $restored = GuestNotifiable::fromContext($guest->toContext());

        $this->assertNotNull($restored);
        $this->assertSame('01099998888', $restored->phone);
        $this->assertSame($guest->getKey(), $restored->getKey());
    }

    /**
     * 중복 발송 방지 키가 이메일 없는 비회원에게는 휴대폰 해시다.
     *
     * @scenario contact=phone_only
     *
     * @effects delivery_guard_key_uses_phone_hash
     *
     * @return void 반환값 없음
     */
    public function test_delivery_guard_key_uses_phone_hash(): void
    {
        $guest = new GuestNotifiable(null, null, null, '01011112222');

        $this->assertSame('guest:phone:'.sha1('01011112222'), app(NotificationDeliveryGuard::class)->recipientKey($guest));
    }

    /**
     * 메일 채널은 이메일 없는 비회원을 건너뛰고 그 사유를 남긴다.
     *
     * @scenario contact=phone_only
     *
     * @effects mail_channel_skipped_for_phone_only_guest
     *
     * @return void 반환값 없음
     */
    public function test_mail_channel_is_skipped_for_phone_only_guest(): void
    {
        $report = new DeliveryReport;
        $notification = (new GenericNotification('test_phone_only', 'core.test', [], 'core', 'core', 'mail'))->withDeliveryReport($report);

        $channels = $notification->via(new GuestNotifiable(null, '홍길동', 'ko', '01012345678'));

        $this->assertSame([], $channels);
        $this->assertSame(DeliveryReport::SKIPPED, $report->statusFor('mail'));
        $this->assertSame(__('notification.channel_guest_email_empty'), $report->reasonFor('mail'));
    }

    /**
     * 휴대폰만 있는 비회원에게 훅으로 보내면 메일은 건너뜀으로 남고 다른 채널(가짜 문자 채널)은 발송을 시도한다.
     *
     * 문자 채널을 제공하는 플러그인 대신, 비회원 발송을 허용하는 가짜 채널 `fake_sms` 를 사용 가능 채널로 붙인다.
     *
     * @scenario contact=phone_only
     *
     * @effects mail_channel_skipped_for_phone_only_guest
     *
     * @return void 반환값 없음
     */
    public function test_phone_only_guest_skips_mail_but_sends_other_channel(): void
    {
        Notification::fake();

        HookManager::addFilter('core.notification.filter_available_channels', function (array $channels) {
            $channels[] = ['id' => 'fake_sms', 'name' => 'Fake SMS', 'icon' => 'comment', 'allow_guest' => true];

            return $channels;
        }, priority: 20);

        $definition = NotificationDefinition::create([
            'type' => 'test_phone_only_multi',
            'hook_prefix' => 'core.test',
            'extension_type' => 'core',
            'extension_identifier' => 'core',
            'name' => ['ko' => 'test_phone_only_multi'],
            'variables' => [],
            'channels' => ['mail', 'fake_sms'],
            'hooks' => ['core.test.after_phone_only_multi'],
            'is_active' => true,
            'is_default' => true,
        ]);
        foreach (['mail', 'fake_sms'] as $channel) {
            NotificationTemplate::create([
                'definition_id' => $definition->id,
                'channel' => $channel,
                'subject' => ['ko' => '결제 요청'],
                'body' => ['ko' => '{name}님 결제 요청입니다'],
                'recipients' => [['type' => 'trigger_user']],
                'is_active' => true,
                'is_default' => true,
            ]);
        }

        HookManager::addFilter('core.test.notification.extract_data', function ($default) {
            return array_merge($default, [
                'data' => ['name' => '홍길동'],
                'context' => [
                    'trigger_user_id' => null,
                    'guest_recipient' => ['email' => '', 'phone' => '010-1234-5678', 'name' => '홍길동', 'locale' => 'ko'],
                ],
            ]);
        }, priority: 20);

        app(NotificationDefinitionService::class)->invalidateAllCache();
        app(NotificationHookListener::class)->registerDynamicHooks();
        HookManager::doAction('core.test.after_phone_only_multi', null);

        $guest = new GuestNotifiable(null, '홍길동', 'ko', '01012345678');

        // 다른 채널은 그 휴대폰 수신자에게 발송을 시도한다.
        Notification::assertSentTo(
            $guest,
            GenericNotification::class,
            fn (GenericNotification $notification, array $channels) => $channels === ['fake_sms'],
        );
        // 메일은 어느 알림에서도 채널로 남지 않는다.
        Notification::assertNotSentTo(
            $guest,
            GenericNotification::class,
            fn (GenericNotification $notification, array $channels) => in_array('mail', $channels, true),
        );

        // 메일은 「건너뜀」으로 사유와 함께 기록된다.
        $mailLog = NotificationLog::query()
            ->where('notification_type', 'test_phone_only_multi')
            ->where('channel', 'mail')
            ->first();
        $this->assertNotNull($mailLog);
        $this->assertSame(__('notification.channel_guest_email_empty'), (string) $mailLog->error_message);
    }

    /**
     * 이메일·휴대폰 키를 실은 컨텍스트인데 둘 다 비었으면 사유가 guest_contact_empty 다 (휴대폰 키가 없는 옛 컨텍스트는 guest_email_empty 그대로).
     *
     * @scenario contact=none
     *
     * @effects zero_recipient_reason_guest_contact_empty
     *
     * @return void 반환값 없음
     */
    public function test_zero_recipient_reason_is_guest_contact_empty(): void
    {
        Notification::fake();

        $definition = NotificationDefinition::create([
            'type' => 'test_phone_zero',
            'hook_prefix' => 'core.test',
            'extension_type' => 'core',
            'extension_identifier' => 'core',
            'name' => ['ko' => 'test_phone_zero'],
            'variables' => [],
            'channels' => ['database'],
            'hooks' => ['core.test.after_phone_zero'],
            'is_active' => true,
            'is_default' => true,
        ]);
        NotificationTemplate::create([
            'definition_id' => $definition->id,
            'channel' => 'database',
            'subject' => ['ko' => '테스트'],
            'body' => ['ko' => '본문'],
            'recipients' => [['type' => 'trigger_user']],
            'is_active' => true,
            'is_default' => true,
        ]);

        HookManager::addFilter('core.test.notification.extract_data', function ($default) {
            return array_merge($default, [
                'data' => ['name' => 'x'],
                'context' => ['trigger_user_id' => null, 'guest_recipient' => ['email' => '', 'phone' => '']],
            ]);
        }, priority: 20);

        app(NotificationDefinitionService::class)->invalidateAllCache();
        app(NotificationHookListener::class)->registerDynamicHooks();
        HookManager::doAction('core.test.after_phone_zero', null);

        $log = NotificationLog::query()->where('notification_type', 'test_phone_zero')->first();
        $this->assertNotNull($log);
        $this->assertSame(__('notification.skipped.guest_contact_empty', ['rules' => 'trigger_user']), (string) $log->error_message);
    }
}
