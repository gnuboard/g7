<?php

namespace Tests\Unit\Services;

use App\Contracts\Repositories\ConfigRepositoryInterface;
use App\Services\ChannelReadinessService;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

/**
 * ChannelReadinessService 단위 테스트
 */
class ChannelReadinessServiceTest extends TestCase
{
    private ConfigRepositoryInterface $configRepo;

    private ChannelReadinessService $service;

    /**
     * `.env` 우선 스위치를 끄고 설정 저장소 목을 만들어 시험 대상 서비스에 주입한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        // 시험 환경의 `.env` 우선 스위치·명시 메일러가 저장값 판정 시험에 섞이지 않게 끈다 — 켠 경로는 시험이 직접 켠다.
        config()->set('env-priority.enabled', false);
        $this->configRepo = Mockery::mock(ConfigRepositoryInterface::class);
        $this->service = new ChannelReadinessService($this->configRepo);
    }

    /**
     * Mockery 기대를 검증하고 닫은 뒤 부모 정리를 실행한다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        try {
            Mockery::close();
        } finally {
            parent::tearDown();
        }
    }

    /**
     * SMTP 설정 완료 시 mail 채널 ready
     *
     * @scenario case=mail_smtp
     *
     * @effects channel_readiness_mail_smtp_ready_when_host_and_sender_configured
     *
     * @return void 반환값 없음
     */
    public function test_mail_smtp_ready_when_configured(): void
    {
        $this->configRepo->shouldReceive('getCategory')
            ->with('mail')
            ->andReturn([
                'mailer' => 'smtp',
                'host' => 'smtp.gmail.com',
                'port' => 587,
                'from_address' => 'test@example.com',
                'from_name' => 'Test',
            ]);

        $result = $this->service->check('mail');
        $this->assertTrue($result['ready']);
        $this->assertNull($result['reason']);
    }

    /**
     * SMTP host 미설정 시 not ready
     *
     * @scenario case=mail_smtp
     *
     * @effects channel_readiness_mail_smtp_not_ready_without_host
     *
     * @return void 반환값 없음
     */
    public function test_mail_smtp_not_ready_when_host_empty(): void
    {
        $this->configRepo->shouldReceive('getCategory')
            ->with('mail')
            ->andReturn([
                'mailer' => 'smtp',
                'host' => '',
                'port' => 587,
                'from_address' => 'test@example.com',
            ]);

        $result = $this->service->check('mail');
        $this->assertFalse($result['ready']);
        $this->assertEquals('notification.readiness.mail_smtp_host_empty', $result['reason']);
    }

    /**
     * from_address 기본값(noreply@example.com) 시 not ready
     *
     * @scenario case=mail_from_address
     *
     * @effects channel_readiness_mail_not_ready_with_default_from_address
     *
     * @return void 반환값 없음
     */
    public function test_mail_not_ready_when_from_address_is_default(): void
    {
        $this->configRepo->shouldReceive('getCategory')
            ->with('mail')
            ->andReturn([
                'mailer' => 'smtp',
                'host' => 'smtp.gmail.com',
                'port' => 587,
                'from_address' => 'noreply@example.com',
            ]);

        $result = $this->service->check('mail');
        $this->assertFalse($result['ready']);
        $this->assertEquals('notification.readiness.mail_from_address_not_configured', $result['reason']);
    }

    /**
     * Mailgun 설정 미완료 시 not ready
     *
     * @scenario case=mail_mailgun
     *
     * @effects channel_readiness_mail_mailgun_not_ready_without_domain
     *
     * @return void 반환값 없음
     */
    public function test_mail_mailgun_not_ready_when_domain_empty(): void
    {
        $this->configRepo->shouldReceive('getCategory')
            ->with('mail')
            ->andReturn([
                'mailer' => 'mailgun',
                'mailgun_domain' => '',
                'mailgun_secret' => 'secret',
                'from_address' => 'test@example.com',
            ]);

        $result = $this->service->check('mail');
        $this->assertFalse($result['ready']);
        $this->assertEquals('notification.readiness.mail_mailgun_domain_empty', $result['reason']);
    }

    /**
     * SES 설정 미완료 시 not ready
     *
     * @scenario case=mail_ses
     *
     * @effects channel_readiness_mail_ses_not_ready_without_key
     *
     * @return void 반환값 없음
     */
    public function test_mail_ses_not_ready_when_key_empty(): void
    {
        $this->configRepo->shouldReceive('getCategory')
            ->with('mail')
            ->andReturn([
                'mailer' => 'ses',
                'ses_key' => '',
                'ses_secret' => 'secret',
                'from_address' => 'test@example.com',
            ]);

        $result = $this->service->check('mail');
        $this->assertFalse($result['ready']);
        $this->assertEquals('notification.readiness.mail_ses_key_empty', $result['reason']);
    }

    /**
     * log mailer는 항상 ready
     *
     * @scenario case=mail_log
     *
     * @effects channel_readiness_mail_log_mailer_always_ready
     *
     * @return void 반환값 없음
     */
    public function test_mail_log_mailer_always_ready(): void
    {
        $this->configRepo->shouldReceive('getCategory')
            ->with('mail')
            ->andReturn([
                'mailer' => 'log',
                'from_address' => 'test@example.com',
            ]);

        $result = $this->service->check('mail');
        $this->assertTrue($result['ready']);
    }

    /**
     * `.env` 우선 모드에서 메일러가 `.env` 로 잠기면 저장값이 아니라 유효 메일러로 판정한다.
     *
     * 저장 JSON 에 옛 `smtp`·빈 호스트가 남아 있어도 실제 메일러가 `log` 면 준비된 것이다 — 저장값으로 판정하면
     * 인증 코드·가입 환영 메일이 「SMTP 호스트가 설정되지 않았습니다」로 모두 건너뛰어진다(브라우저 실측 2026-12-18).
     *
     * @scenario case=mail_env_locked
     *
     * @effects channel_readiness_mail_uses_env_effective_mailer_when_locked
     *
     * @return void 반환값 없음
     */
    public function test_mail_uses_env_effective_mailer_when_locked(): void
    {
        config()->set('env-priority.enabled', true);
        config()->set('env-priority.explicit', ['MAIL_MAILER' => true]);
        config()->set('mail.default', 'log');

        $this->configRepo->shouldReceive('getCategory')
            ->with('mail')
            ->andReturn([
                'mailer' => 'smtp',
                'host' => '',
                'from_address' => 'test@example.com',
            ]);

        $result = $this->service->check('mail');
        $this->assertTrue($result['ready']);
        $this->assertNull($result['reason']);
    }

    /**
     * 반대 방향 — 저장값은 `log` 여도 `.env` 가 SMTP 를 지정했고 `.env` 호스트가 비면 준비되지 않았다.
     *
     * @scenario case=mail_env_locked
     *
     * @effects channel_readiness_mail_env_locked_smtp_checks_effective_host
     *
     * @return void 반환값 없음
     */
    public function test_mail_env_locked_smtp_checks_effective_host(): void
    {
        config()->set('env-priority.enabled', true);
        config()->set('env-priority.explicit', ['MAIL_MAILER' => true, 'MAIL_HOST' => true]);
        config()->set('mail.default', 'smtp');
        config()->set('mail.mailers.smtp.host', '');

        $this->configRepo->shouldReceive('getCategory')
            ->with('mail')
            ->andReturn([
                'mailer' => 'log',
                'host' => 'stale.example.com',
                'port' => 587,
                'from_address' => 'test@example.com',
            ]);

        $result = $this->service->check('mail');
        $this->assertFalse($result['ready']);
        $this->assertSame('notification.readiness.mail_smtp_host_empty', $result['reason']);
    }

    /**
     * database 채널 — notifications 테이블 존재 시 ready
     *
     * @scenario case=database
     *
     * @effects channel_readiness_database_ready_when_notifications_table_exists
     *
     * @return void 반환값 없음
     */
    public function test_database_ready_when_table_exists(): void
    {
        Schema::shouldReceive('hasTable')
            ->with('notifications')
            ->andReturn(true);

        $result = $this->service->check('database');
        $this->assertTrue($result['ready']);
    }

    /**
     * 알 수 없는 채널은 기본 ready
     *
     * @scenario case=unknown_channel
     *
     * @effects channel_readiness_unknown_channel_defaults_to_ready
     *
     * @return void 반환값 없음
     */
    public function test_unknown_channel_defaults_to_ready(): void
    {
        $result = $this->service->check('fcm');
        $this->assertTrue($result['ready']);
    }

    /**
     * isReady() 편의 메서드
     *
     * @scenario case=is_ready_shortcut
     *
     * @effects channel_readiness_is_ready_returns_check_result_as_boolean
     *
     * @return void 반환값 없음
     */
    public function test_is_ready_returns_boolean(): void
    {
        $this->configRepo->shouldReceive('getCategory')
            ->with('mail')
            ->andReturn([
                'mailer' => 'smtp',
                'host' => '',
                'port' => 587,
                'from_address' => 'test@example.com',
            ]);

        $this->assertFalse($this->service->isReady('mail'));
    }

    /**
     * checkAll() 일괄 체크
     *
     * @scenario case=check_all
     *
     * @effects channel_readiness_check_all_returns_result_per_channel
     *
     * @return void 반환값 없음
     */
    public function test_check_all_returns_all_channels(): void
    {
        $this->configRepo->shouldReceive('getCategory')
            ->with('mail')
            ->andReturn([
                'mailer' => 'smtp',
                'host' => 'smtp.gmail.com',
                'port' => 587,
                'from_address' => 'test@example.com',
            ]);

        Schema::shouldReceive('hasTable')
            ->with('notifications')
            ->andReturn(true);

        $results = $this->service->checkAll(['mail', 'database']);
        $this->assertArrayHasKey('mail', $results);
        $this->assertArrayHasKey('database', $results);
        $this->assertTrue($results['mail']['ready']);
        $this->assertTrue($results['database']['ready']);
    }

    /**
     * 프로퍼티 캐시 — 동일 채널 반복 호출 시 1회만 체크
     *
     * @scenario case=instance_cache
     *
     * @effects channel_readiness_result_cached_within_instance
     *
     * @return void 반환값 없음
     */
    public function test_result_is_cached_within_instance(): void
    {
        $this->configRepo->shouldReceive('getCategory')
            ->with('mail')
            ->once()  // 1회만 호출되어야 함
            ->andReturn([
                'mailer' => 'smtp',
                'host' => 'smtp.gmail.com',
                'port' => 587,
                'from_address' => 'test@example.com',
            ]);

        $result1 = $this->service->check('mail');
        $result2 = $this->service->check('mail');
        $result3 = $this->service->isReady('mail');

        $this->assertTrue($result1['ready']);
        $this->assertSame($result1, $result2);
        $this->assertTrue($result3);
    }
}
