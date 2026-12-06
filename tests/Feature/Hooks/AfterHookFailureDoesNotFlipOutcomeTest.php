<?php

namespace Tests\Feature\Hooks;

use App\Contracts\Extension\CacheInterface;
use App\Contracts\Repositories\ConfigRepositoryInterface;
use App\Contracts\Repositories\SitemapUrlRepositoryInterface;
use App\Enums\Analytics\ArchiveRunStatus;
use App\Enums\ExtensionOwnerType;
use App\Enums\NotificationDeliveryStatus;
use App\Extension\HookContextCapture;
use App\Extension\HookListenerRegistrar;
use App\Extension\HookManager;
use App\Extension\Storage\CoreStorageDriver;
use App\Listeners\NotificationHookListener;
use App\Mail\DbTemplateMail;
use App\Models\NotificationDefinition;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Notifications\DeliveryReport;
use App\Notifications\GenericNotification;
use App\Seo\SitemapGenerator;
use App\Seo\SitemapManager;
use App\Seo\SitemapProgress;
use App\Services\Analytics\AnonymizeService;
use App\Services\SettingsService;
use Illuminate\Contracts\Mail\Mailer as MailerContract;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\Support\Hooks\ThrowingHookListener;
use Tests\TestCase;

/**
 * after 훅이 끝난 작업의 성공 판정을 뒤집지 못한다 (공개 #170).
 *
 * 사이트맵 재생성·메일 발송·알림 채널 발송·알림 수신자 발송은 결과를 확정한 뒤 `after_*` 훅을 같은 `try` 안에서
 * 불렀다. 그 훅의 리스너 하나가 던지면 catch 가 「실패」로 처리해 — 만든 사이트맵이 실패로 보고되고, 보낸 메일이
 * 발송 실패로 기록되고, 보낸 알림 수신자가 실패로 집계됐다(같은 훅의 뒤 리스너는 불리지 않았다). 실패 상대역(`*_failed`)
 * 훅에서 리스너가 던지면 진짜 실패 원인이 그 예외로 덮였다.
 *
 * 고친 뒤: after 훅은 성공/실패를 가르는 `try` 밖에서 리스너 단위로 격리해 부르고, 실패 훅도 격리한다.
 */
class AfterHookFailureDoesNotFlipOutcomeTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * 사이트맵 재생성은 after 훅 리스너가 던져도 성공으로 보고된다.
     *
     * @scenario site_kind=after_action, listeners=one_throws, driver=inline
     *
     * @effects sitemap_success_survives_throwing_after_listener
     *
     * @return void 반환값 없음
     */
    public function test_sitemap_success_survives_throwing_after_hook_listeners(): void
    {
        $this->throwOn('core.seo.sitemap.after_regenerate');

        [$manager, $progress] = $this->makeSitemapManager();
        $result = $manager->regenerate();

        $this->assertTrue($result['success'], '만든 사이트맵이 실패로 보고됐다');
        $this->assertSame('updated', $result['status']);
        $this->assertSame('completed', $progress->get()['status'] ?? null);
    }

    /**
     * 소급 익명화는 완료 알림 리스너가 던져도 성공으로 남고, 같은 훅의 뒤 리스너도 알림을 받는다.
     *
     * 익명화 실행은 방문 기록을 모두 고친 뒤 실행 이력을 「성공」으로 적고 `core.analytics.anonymized` 를 불렀다. 그 호출이
     * 같은 `try` 안이라 리스너 하나가 던지면 catch 가 이력을 「실패」로 덮어썼다 — 운영자는 끝난 익명화를 다시 돌리게 된다.
     * (공개 #170 과 같은 결함군 — 비격리 훅 호출 전수 조사에서 찾은 자리.)
     *
     * @scenario site_kind=after_action, listeners=one_throws, driver=inline
     *
     * @effects anonymize_run_success_survives_throwing_completion_listener
     *
     * @return void 반환값 없음
     */
    public function test_anonymize_run_stays_success_when_completion_listener_throws(): void
    {
        $this->throwOn('core.analytics.anonymized');
        $spy = $this->hookSpy('core.analytics.anonymized', 10);

        $run = app(AnonymizeService::class)->anonymize(['mask_octets' => 2]);

        $this->assertSame(ArchiveRunStatus::Success, $run->refresh()->status, '끝난 익명화가 실패로 기록됐다');
        $this->assertCount(1, $spy(), '앞 리스너가 던져 뒤 리스너가 완료 알림을 받지 못했다');
    }

    /**
     * 보낸 메일은 after_send 리스너가 던져도 발송 실패로 기록되지 않는다.
     *
     * @scenario site_kind=after_action, listeners=one_throws, driver=inline
     *
     * @effects sent_mail_not_recorded_as_failed
     *
     * @return void 반환값 없음
     */
    public function test_sent_mail_is_not_recorded_as_failed_when_after_send_throws(): void
    {
        $failed = $this->hookSpy('core.mail.send_failed');
        $this->throwOn('core.mail.after_send');

        Config::set('mail.default', 'array');
        $transport = app('mail.manager')->mailer('array')->getSymfonyTransport();
        $transport->flush();

        $sent = Mail::mailer('array')->send(new DbTemplateMail('제목', '<p>본문</p>', 'to@example.com', 'probe', ExtensionOwnerType::Core, 'core'));

        $this->assertNotNull($sent);
        $this->assertCount(1, $transport->messages(), '메일 한 통이 나갔어야 한다');
        $this->assertSame([], $failed(), '보낸 메일이 발송 실패로 기록됐다');
    }

    /**
     * 시험 메일은 after_send 리스너가 던져도 성공으로 보고된다.
     *
     * @scenario site_kind=after_action, listeners=one_throws, driver=inline
     *
     * @effects test_mail_reports_success
     *
     * @return void 반환값 없음
     */
    public function test_test_mail_reports_success_when_after_send_throws(): void
    {
        $failed = $this->hookSpy('core.mail.send_failed');
        $this->throwOn('core.mail.after_send');

        $result = app(SettingsService::class)->sendTestMail('to@example.com', ['mailer' => 'array', 'from_address' => 'from@example.com']);

        $this->assertTrue($result['success'], '보낸 시험 메일이 실패로 보고됐다: '.($result['error'] ?? ''));
        $this->assertSame([], $failed());
    }

    /**
     * 채널 발송은 after_channel_send 리스너가 던져도 실패로 바뀌지 않는다.
     *
     * @scenario site_kind=after_action, listeners=one_throws, driver=inline
     *
     * @effects channel_send_not_marked_failed
     *
     * @return void 반환값 없음
     */
    public function test_channel_send_is_not_marked_failed_when_after_channel_send_throws(): void
    {
        $failed = $this->hookSpy('core.notification.channel_send_failed');
        $this->throwOn('core.notification.after_channel_send');

        $user = User::factory()->create();
        $definition = $this->createDefinition('issue170_channel', [$user->uuid]);
        $report = new DeliveryReport;

        $user->notify((new GenericNotification(
            type: $definition->type,
            hookPrefix: $definition->hook_prefix,
            data: [],
            channel: 'database',
        ))->withDeliveryReport($report));

        $this->assertSame(DeliveryReport::SENT, $report->statusFor('database'), '보낸 채널이 실패로 바뀌었다');
        $this->assertSame([], $failed(), '보낸 채널이 발송 실패 훅을 탔다');
        $this->assertSame(1, $this->notificationCount($user->id));
    }

    /**
     * 보낸 수신자는 after_send 리스너가 던져도 「보냄」으로 집계되고 발송 실패 오류가 남지 않는다.
     *
     * 수정 전에는 after_send 가 같은 try 안에서 불려, 리스너가 던지면 catch 가 그 수신자를 실패로 세고
     * 「알림 발송 실패」 오류 로그를 남겼다 — 보낸 알림이 진단·발송 집계에 실패로 잡혔다.
     *
     * @scenario site_kind=after_action, listeners=one_throws, driver=inline
     *
     * @effects recipient_send_counted_as_sent
     *
     * @return void 반환값 없음
     */
    public function test_recipient_send_is_counted_as_sent_when_after_send_throws(): void
    {
        Log::spy();
        $this->throwOn('core.notification.after_send');

        $user = User::factory()->create();
        $definition = $this->createDefinition('issue170_tally', [$user->uuid]);
        $this->app->instance(HookContextCapture::EVENT_ID_BINDING, 'issue170-tally-'.$user->id);

        app(NotificationHookListener::class)->dispatchForDefinition($definition);

        $this->assertSame(1, $this->notificationCount($user->id));
        Log::shouldHaveReceived('info')
            ->withArgs(fn (string $message, array $context = []): bool => $message === '알림 발송 완료' && ($context['sent'] ?? null) === 1 && ($context['failed'] ?? null) === 0)
            ->once();
        Log::shouldNotHaveReceived('error', [Mockery::on(fn ($message): bool => $message === 'NotificationHookListener: 알림 발송 실패'), Mockery::any()]);
    }

    /**
     * 같은 이벤트를 두 번 실행해도, after_send 리스너가 던지는 상황에서 수신자에게 간 알림은 정확히 1건이다.
     *
     * 잠금 시험 — 선점 해제(`release()`)는 「보내는 중」 행만 지우므로 이미 「보냄」으로 확정된 선점은 남는다.
     * after 훅을 try 밖으로 옮긴 뒤에도 이 성질이 유지되는지 지킨다.
     *
     * @scenario site_kind=after_action, listeners=one_throws, driver=inline
     *
     * @effects duplicate_guard_claim_kept
     *
     * @return void 반환값 없음
     */
    public function test_duplicate_guard_claim_is_kept_when_after_send_throws(): void
    {
        $this->throwOn('core.notification.after_send');

        $user = User::factory()->create();
        $definition = $this->createDefinition('issue170_dedupe', [$user->uuid]);
        $eventId = 'issue170-event-'.$user->id;
        $this->app->instance(HookContextCapture::EVENT_ID_BINDING, $eventId);

        $listener = app(NotificationHookListener::class);
        $listener->dispatchForDefinition($definition);
        $listener->dispatchForDefinition($definition);

        $this->assertSame(1, $this->notificationCount($user->id), '같은 이벤트의 재실행이 같은 수신자에게 다시 보냈다');
        $this->assertSame(
            NotificationDeliveryStatus::Sent->value,
            DB::table('notification_deliveries')->where('event_id', $eventId)->value('status'),
            '선점이 보냄으로 확정되지 않았다',
        );
    }

    /**
     * after·failed 훅에서 던지는 리스너가 같은 훅의 뒤 리스너를 막지 않는다.
     *
     * @scenario site_kind=after_action, listeners=one_throws, driver=inline
     *
     * @effects throwing_after_listener_does_not_block_next
     *
     * @return void 반환값 없음
     */
    public function test_a_throwing_after_listener_does_not_block_the_next_listener(): void
    {
        $hooks = [
            'core.seo.sitemap.after_regenerate',
            'core.seo.sitemap.after_regenerate_failed',
            'core.mail.after_send',
            'core.mail.send_failed',
            'core.notification.after_channel_send',
            'core.notification.channel_send_failed',
            'core.notification.after_send',
        ];
        $spies = [];
        foreach ($hooks as $hook) {
            $this->throwOn($hook);
            $spies[$hook] = $this->hookSpy($hook, 10);
        }

        // 사이트맵 — 성공 1회
        [$manager] = $this->makeSitemapManager();
        $manager->regenerate();

        // 사이트맵 — 실패 1회(저장소가 던진다)
        $broken = Mockery::mock(SitemapUrlRepositoryInterface::class);
        $broken->shouldReceive('countVisible')->andThrow(new \RuntimeException('저장소 장애'));
        [$failingManager] = $this->makeSitemapManager($broken);
        $failed = $failingManager->regenerate();
        $this->assertStringContainsString('저장소 장애', $failed['message'] ?? '', '실패 훅 리스너의 예외가 진짜 실패 원인을 덮었다');

        // 메일 — 성공 1회, 실패 1회
        Config::set('mail.default', 'array');
        Mail::mailer('array')->send(new DbTemplateMail('제목', '본문', 'to@example.com'));
        $mailer = Mockery::mock(MailerContract::class);
        $mailer->shouldReceive('send')->andThrow(new \RuntimeException('SMTP 장애'));

        try {
            (new DbTemplateMail('제목', '본문', 'to@example.com'))->send($mailer);
            $this->fail('발송 실패가 호출부로 전달되지 않았다');
        } catch (\RuntimeException $e) {
            $this->assertSame('SMTP 장애', $e->getMessage(), '실패 훅 리스너의 예외가 진짜 실패 원인을 덮었다');
        }

        // 알림 — 채널 성공(+ 수신자 발송 성공) 1회, 채널 실패 1회
        $user = User::factory()->create();
        $definition = $this->createDefinition('issue170_spy', [$user->uuid]);
        $this->app->instance(HookContextCapture::EVENT_ID_BINDING, 'issue170-spy-'.$user->id);
        app(NotificationHookListener::class)->dispatchForDefinition($definition);
        $user->notify(new FailingDatabaseNotification);

        foreach ($spies as $hook => $calls) {
            $this->assertCount(1, $calls(), "{$hook}: 앞 리스너가 던져 뒤 리스너가 불리지 않았다");
        }
    }

    /**
     * 큐로 구독한 리스너가 sync 드라이버에서 던져도, 격리를 켠 호출부까지 올라오지 않는다.
     *
     * sync 드라이버는 잡 예외를 되던진다(`SyncQueue::handleException`). 큐 구독 콜백 안에서 터지므로 격리 루프가 받는다.
     *
     * @scenario site_kind=after_action, listeners=one_throws, driver=sync_queue
     *
     * @effects queued_listener_failure_on_sync_driver_is_isolated
     *
     * @return void 반환값 없음
     */
    public function test_queued_listener_failure_on_sync_driver_does_not_reach_the_call_site(): void
    {
        $this->assertSame('sync', config('queue.default'), '이 시험은 sync 드라이버에서만 의미가 있다');

        HookListenerRegistrar::registerFromCache(ThrowingHookListener::class, [
            'core.seo.sitemap.after_regenerate' => ['method' => 'action', 'priority' => 5],
        ], 'vendor-queued');
        $calls = $this->hookSpy('core.seo.sitemap.after_regenerate', 10);

        [$manager] = $this->makeSitemapManager();
        $result = $manager->regenerate();

        $this->assertTrue($result['success'], 'sync 큐가 되던진 리스너 예외가 성공을 실패로 뒤집었다');
        $this->assertCount(1, $calls(), '큐 리스너의 예외가 뒤 리스너를 막았다');
    }

    /**
     * 큐로 구독한 리스너가 전부 sync 드라이버에서 던져도 성공 판정은 그대로다.
     *
     * @scenario site_kind=after_action, listeners=all_throw, driver=sync_queue
     *
     * @effects queued_listener_failure_on_sync_driver_is_isolated
     *
     * @return void 반환값 없음
     */
    public function test_all_queued_listeners_throwing_on_sync_driver_keep_the_success(): void
    {
        foreach (['vendor-queued-a', 'vendor-queued-b'] as $index => $source) {
            HookListenerRegistrar::registerFromCache(ThrowingHookListener::class, [
                'core.seo.sitemap.after_regenerate' => ['method' => 'action', 'priority' => 5 + $index],
            ], $source);
        }

        [$manager, $progress] = $this->makeSitemapManager();
        $result = $manager->regenerate();

        $this->assertTrue($result['success'], '모든 after 리스너가 던지자 성공이 실패로 뒤집혔다');
        $this->assertSame('completed', $progress->get()['status'] ?? null);
    }

    /**
     * 훅에 던지는 확장 리스너(우선순위 5, 동기)를 답니다.
     *
     * @param  string  $hook  훅 이름
     * @return void 반환값 없음
     */
    private function throwOn(string $hook): void
    {
        HookManager::addAction($hook, function (): never {
            throw new \RuntimeException(ThrowingHookListener::MESSAGE);
        }, 5);
    }

    /**
     * 훅 호출 인자를 모으는 스파이를 답니다.
     *
     * @param  string  $hook  훅 이름
     * @param  int  $priority  우선순위
     * @return \Closure(): array<int, array<int, mixed>> 지금까지의 호출 인자 목록을 돌려주는 함수
     */
    private function hookSpy(string $hook, int $priority = 1): \Closure
    {
        $calls = [];
        HookManager::addAction($hook, function (...$args) use (&$calls): void {
            $calls[] = $args;
        }, $priority);

        return function () use (&$calls): array {
            return $calls;
        };
    }

    /**
     * 시험용 사이트맵 매니저를 만듭니다.
     *
     * @param  SitemapUrlRepositoryInterface|null  $repository  저장소 (null 이면 실제 저장소)
     * @return array{0: SitemapManager, 1: SitemapProgress} 매니저와 진행률
     */
    private function makeSitemapManager(?SitemapUrlRepositoryInterface $repository = null): array
    {
        Config::set('g7_settings.core.seo.sitemap_enabled', true);
        Storage::fake('local');
        $progress = $this->app->make(SitemapProgress::class);

        return [new SitemapManager(
            $this->app->make(SitemapGenerator::class),
            Mockery::spy(CacheInterface::class),
            Mockery::spy(ConfigRepositoryInterface::class),
            new CoreStorageDriver('local'),
            $repository ?? $this->app->make(SitemapUrlRepositoryInterface::class),
            $progress,
        ), $progress];
    }

    /**
     * database 채널 템플릿 하나와 특정 회원 수신자 규칙을 가진 알림 정의를 만듭니다.
     *
     * @param  string  $type  알림 타입
     * @param  array<int, string>  $uuids  수신자 회원 UUID
     * @return NotificationDefinition 알림 정의
     */
    private function createDefinition(string $type, array $uuids): NotificationDefinition
    {
        $definition = NotificationDefinition::create([
            'type' => $type,
            'hook_prefix' => 'core.test',
            'extension_type' => 'core',
            'extension_identifier' => 'core',
            'name' => ['ko' => $type],
            'variables' => [],
            'channels' => ['database'],
            'hooks' => [],
            'is_active' => true,
            'is_default' => true,
        ]);

        NotificationTemplate::create([
            'definition_id' => $definition->id,
            'channel' => 'database',
            'subject' => ['ko' => '격리 회귀'],
            'body' => ['ko' => '본문'],
            'recipients' => [['type' => 'specific_users', 'value' => $uuids]],
            'is_active' => true,
            'is_default' => true,
        ]);

        return $definition;
    }

    /**
     * 회원이 받은 알림함 행 수를 셉니다.
     *
     * @param  int  $userId  회원 ID
     * @return int 행 수
     */
    private function notificationCount(int $userId): int
    {
        return DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $userId)->count();
    }
}

/**
 * database 채널 발송 중에 던지는 알림 — 채널 실패 경로를 태운다.
 */
class FailingDatabaseNotification extends Notification
{
    /**
     * 발송 채널.
     *
     * @param  mixed  $notifiable  수신자
     * @return array<int, string> 채널 목록
     */
    public function via(mixed $notifiable): array
    {
        return ['database'];
    }

    /**
     * database 채널 본문 — 던진다.
     *
     * @param  mixed  $notifiable  수신자
     * @return array<string, mixed> 돌려주지 않음
     *
     * @throws \RuntimeException 항상
     */
    public function toArray(mixed $notifiable): array
    {
        throw new \RuntimeException('채널 장애');
    }
}
