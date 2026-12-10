<?php

namespace Plugins\Sirsoft\Marketing\Tests\Feature\Listeners;

use App\Extension\HookListenerRegistrar;
use App\Extension\HookManager;
use App\Models\User;
use App\Services\PluginSettingsService;
use App\Support\ScreenUrl;
use Illuminate\Support\Facades\Schema;
use Plugins\Sirsoft\Marketing\Listeners\UnsubscribeUrlListener;
use Plugins\Sirsoft\Marketing\Repositories\MarketingConsentRepository;
use Plugins\Sirsoft\Marketing\Services\MarketingConsentService;
use Plugins\Sirsoft\Marketing\Support\UnsubscribeSignature;
use Plugins\Sirsoft\Marketing\Tests\PluginTestCase;

/**
 * 광고 메일 수신거부 주소 발급 리스너 (1.1.6)
 *
 * 코어 필터 `core.mail.filter_unsubscribe_url(?array $urls, User $user, string $type, array $data)` 에 `{header, page}` 로 답한다.
 * header 는 이 플러그인 공개 API(사이트 주소 기준), page 는 사용자 화면 `/unsubscribe`(「사용자 화면 URL」 설정과
 * `core.screen_url.filter_path` 를 따른다). 이메일 수신 채널이 꺼져 있으면 답하지 않는다.
 * 훅은 mock 없이 운영과 같은 등록기로 붙여 실제 필터 체인으로 잰다.
 */
class UnsubscribeUrlListenerTest extends PluginTestCase
{
    /**
     * 동의 테이블이 있으면 테스트 DB 재생성 없이 트랜잭션으로 격리합니다.
     *
     * @return void 반환값 없음
     */
    public function refreshDatabase(): void
    {
        if (! Schema::hasTable('user_marketing_consents')) {
            parent::refreshDatabase();

            return;
        }

        $this->beginDatabaseTransaction();
    }

    /**
     * 사이트 주소를 고정합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'https://site.example.test',
            'core.public_link_url' => null,
            'g7_settings.core.general.user_screen_url' => '',
        ]);
    }

    /**
     * 이메일 수신 채널의 사용 여부를 정한 동의 서비스로 리스너를 운영과 같은 등록기로 붙입니다.
     *
     * @param  bool  $emailEnabled  이메일 수신 채널 사용 여부
     * @return void 반환값 없음
     */
    private function registerListener(bool $emailEnabled): void
    {
        $channels = [[
            'key' => 'email_subscription',
            'label' => ['ko' => '광고성 이메일 수신', 'en' => 'Email Marketing'],
            'page_slug' => '',
            'enabled' => $emailEnabled,
            'is_system' => true,
        ]];

        $settings = $this->createMock(PluginSettingsService::class);
        $settings->method('get')->willReturnCallback(
            static fn (string $id, string $key, mixed $default = null) => $key === 'channels' ? json_encode($channels) : ($default ?? true)
        );

        $this->app->instance(MarketingConsentService::class, new MarketingConsentService(new MarketingConsentRepository, $settings));
        $this->app->forgetInstance(UnsubscribeUrlListener::class);
        HookListenerRegistrar::register(UnsubscribeUrlListener::class, 'sirsoft-marketing');
    }

    /**
     * 코어가 부르는 모양 그대로 필터를 부릅니다.
     *
     * @param  User  $user  수신 회원
     * @return mixed 필터 결과
     */
    private function ask(User $user): mixed
    {
        return HookManager::applyFilters('core.mail.filter_unsubscribe_url', null, $user, 'coupon_issued.1', ['_marketing' => true]);
    }

    /**
     * 답은 `{header, page}` 두 절대 주소이고, 두 주소의 쿼리는 같은 서명된 u, c, sig 다.
     *
     * @scenario case=shape
     *
     * @effects unsubscribe_urls_shape
     *
     * @return void 반환값 없음
     */
    public function test_returns_header_and_page_urls(): void
    {
        $this->registerListener(true);
        $user = User::factory()->create();

        $urls = $this->ask($user);

        $this->assertIsArray($urls);
        $this->assertSame(['header', 'page'], array_keys($urls));
        $this->assertStringStartsWith('https://site.example.test/api/plugins/sirsoft-marketing/unsubscribe?', $urls['header']);
        $this->assertStringStartsWith('https://site.example.test/unsubscribe?', $urls['page']);

        foreach (['header', 'page'] as $kind) {
            parse_str((string) parse_url($urls[$kind], PHP_URL_QUERY), $query);
            $this->assertSame((string) $user->uuid, $query['u'] ?? null, $kind);
            $this->assertSame('email_subscription', $query['c'] ?? null, $kind);
            $this->assertTrue(UnsubscribeSignature::verify($query['u'], $query['c'], (string) ($query['sig'] ?? '')), $kind);
        }
    }

    /**
     * 본문 링크는 「사용자 화면 URL」 설정과 화면 주소 필터를 따르고, 헤더 주소(이 서버가 받는 API)는 따르지 않는다.
     *
     * @scenario case=user_screen_url
     *
     * @effects unsubscribe_page_follows_screen_url
     *
     * @return void 반환값 없음
     */
    public function test_page_url_follows_user_screen_url_and_filter(): void
    {
        $this->registerListener(true);
        $user = User::factory()->create();

        config(['g7_settings.core.general.user_screen_url' => 'https://front.example.test']);
        $urls = $this->ask($user);
        $this->assertStringStartsWith('https://front.example.test/unsubscribe?', $urls['page']);
        $this->assertStringStartsWith('https://site.example.test/api/plugins/sirsoft-marketing/unsubscribe?', $urls['header']);

        $filter = static fn (string $path, string $key) => $key === 'marketing.unsubscribe' ? str_replace('/unsubscribe', '/email/stop', $path) : $path;
        HookManager::addFilter(ScreenUrl::FILTER, $filter);
        try {
            $this->assertStringStartsWith('https://front.example.test/email/stop?', $this->ask($user)['page']);
        } finally {
            HookManager::removeFilter(ScreenUrl::FILTER, $filter);
        }
    }

    /**
     * 공개 링크 주소(`G7_PUBLIC_LINK_URL`)를 정했으면 헤더 주소도 그 주소를 쓴다(메일에 싣는 링크).
     *
     * @scenario case=public_link_url
     *
     * @effects unsubscribe_urls_shape
     *
     * @return void 반환값 없음
     */
    public function test_header_url_uses_public_link_base(): void
    {
        $this->registerListener(true);
        config(['core.public_link_url' => 'https://public.example.test']);

        $urls = $this->ask(User::factory()->create());

        $this->assertStringStartsWith('https://public.example.test/api/plugins/sirsoft-marketing/unsubscribe?', $urls['header']);
    }

    /**
     * 이메일 수신 채널이 꺼져 있으면 답하지 않는다(null) — 코어가 헤더와 안내를 붙이지 않는다.
     *
     * @scenario case=channel_disabled
     *
     * @effects unsubscribe_urls_null_when_channel_disabled
     *
     * @return void 반환값 없음
     */
    public function test_returns_null_when_email_channel_disabled(): void
    {
        $this->registerListener(false);

        $this->assertNull($this->ask(User::factory()->create()));
    }
}
