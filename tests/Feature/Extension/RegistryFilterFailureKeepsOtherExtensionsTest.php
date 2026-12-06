<?php

namespace Tests\Feature\Extension;

use App\Analytics\AnalyticsConfig;
use App\DisplayName\DisplayNameResolver;
use App\Enums\UserStatus;
use App\Extension\Auth\CredentialVerifierManager;
use App\Extension\Consent\ConsentManager;
use App\Extension\Helpers\ExtensionRoleSyncHelper;
use App\Extension\Helpers\ExtensionScheduleSyncHelper;
use App\Extension\HookListenerRegistrar;
use App\Extension\HookManager;
use App\Extension\IdentityVerification\IdentityVerificationManager;
use App\Extension\Update\PreviewEntryLoader;
use App\Fields\FieldRegistry;
use App\Fields\FieldSet;
use App\Models\User;
use App\Privacy\PrivacyRetentionManager;
use App\Providers\CoreServiceProvider;
use App\Repositories\JsonConfigRepository;
use App\Services\Analytics\StorageStatsService;
use App\Services\Extension\ExtensionDeclarativeCleanupPlanner;
use App\Services\SystemInfoSectionService;
use App\Support\Content\ContentHtmlPolicy;
use App\Support\Content\EmbedProviderRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\Concerns\FakesConsentProviders;
use Tests\Support\Hooks\ThrowingHookListener;
use Tests\TestCase;

/**
 * 등록 필터의 리스너 하나가 던져도 다른 확장의 등록은 남는다 (공개 #170).
 *
 * 등록 필터는 확장마다 자기 항목을 보태는 자리다. 수정 전에는 호출 전체를 감싸 대체값(빈 목록·코어 기본값)으로
 * 넘어갔기 때문에, 확장 하나가 던지면 **다른 확장의 동의 제공자·외부 영상 서비스·미디어 출처·표시 이름 가공·통계 표·
 * 스케줄 번역**이 함께 사라졌다. 래퍼가 아예 없던 자리는 예외로 화면 전체가 죽었다.
 *
 * 고친 뒤: 던진 리스너만 건너뛰고 직전 값으로 이어 간다. 실패 기록은 훅 이름과 확장 식별자를 말한다.
 *
 * 반대로 **로그인 수단·본인인증 제공자·회원 항목 정의·개인정보 보유기간 핸들러** 등록 필터는 격리하지 않는다 —
 * 그 항목이 조용히 사라져 회원이 모르는 것보다 명확한 실패가 낫다. 이 파일의 역방향 시험이 그 계약을 잠근다.
 */
class RegistryFilterFailureKeepsOtherExtensionsTest extends TestCase
{
    use DatabaseTransactions;
    use FakesConsentProviders;

    /**
     * 동의 제공자 — 한 확장이 던져도 다른 확장의 제공자는 남고, 실패는 에러 추적기로 보고된다(등급 ②).
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects consent_providers_survive_throwing_listener
     *
     * @return void 반환값 없음
     */
    public function test_consent_providers_of_other_extensions_survive(): void
    {
        Exceptions::fake();
        $this->resetConsentProviders();
        $this->throwingExtension(ConsentManager::REGISTERED_PROVIDERS_FILTER);
        $this->fakeConsentProvider('alpha');

        $registered = (new ConsentManager)->registered();

        $this->assertArrayHasKey('alpha', $registered, '다른 확장의 동의 제공자가 사라졌다');
        Exceptions::assertReported(fn (\RuntimeException $e): bool => $e->getMessage() === ThrowingHookListener::MESSAGE);
    }

    /**
     * 외부 영상 서비스 — 한 확장이 던져도 다른 확장의 서비스는 남는다(등급 ③).
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects embed_providers_survive_throwing_listener
     *
     * @return void 반환값 없음
     */
    public function test_embed_providers_of_other_extensions_survive(): void
    {
        Log::spy();
        config(['app.url' => 'https://site.test']);
        $this->throwingExtension(EmbedProviderRegistry::FILTER_HOOK);
        HookManager::addFilter(EmbedProviderRegistry::FILTER_HOOK, function (array $providers): array {
            $providers[] = ['extension' => 'vendor-video', 'id' => 'myvideo', 'name' => 'My Video',
                'url_patterns' => ['https://*.myvideo.example/v/{id}'], 'player_url' => 'https://player.myvideo.example/{id}'];

            return $providers;
        });

        $this->assertSame(['ext:vendor-video:myvideo'], array_keys(EmbedProviderRegistry::extensionProviders()));
        $this->assertWarnedWithSource(EmbedProviderRegistry::FILTER_HOOK);
    }

    /**
     * 미디어 출처 패턴 — 한 확장이 던져도 다른 확장의 패턴과 코어 패턴이 남는다(등급 ③).
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects media_source_patterns_survive_throwing_listener
     *
     * @return void 반환값 없음
     */
    public function test_media_source_patterns_of_other_extensions_survive(): void
    {
        Log::spy();
        $core = ContentHtmlPolicy::current()->mediaSourcePatterns();
        $this->throwingExtension(ContentHtmlPolicy::MEDIA_SOURCE_FILTER_HOOK);
        HookManager::addFilter(ContentHtmlPolicy::MEDIA_SOURCE_FILTER_HOOK, fn (array $patterns): array => [...$patterns, '^/vendor-media/[a-z0-9]+$']);

        $patterns = ContentHtmlPolicy::current()->mediaSourcePatterns();

        $this->assertContains('^/vendor-media/[a-z0-9]+$', $patterns, '다른 확장의 미디어 출처가 사라졌다');
        foreach ($core as $pattern) {
            $this->assertContains($pattern, $patterns, '코어 미디어 출처가 사라졌다');
        }
        $this->assertWarnedWithSource(ContentHtmlPolicy::MEDIA_SOURCE_FILTER_HOOK);
    }

    /**
     * 표시 이름 가공 — 한 확장이 던져도 다른 확장의 가공은 남고, 여러 번 그려도 경고는 한 번이다(등급 ③).
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects display_name_filter_survives_throwing_listener
     *
     * @return void 반환값 없음
     */
    public function test_display_name_filter_of_other_extensions_survives_and_warns_once(): void
    {
        Log::spy();
        $this->throwingExtension('core.display_name.filter_resolved');
        HookManager::addFilter('core.display_name.filter_resolved', fn (?string $name): string => $name.' 님');
        $person = (new User)->forceFill(['name' => '홍길동', 'nickname' => '길동이', 'email' => 'gildong@example.com', 'status' => UserStatus::Active->value]);
        $resolver = app(DisplayNameResolver::class);

        // 목록 한 페이지 — 같은 리스너가 여러 번 던진다
        for ($i = 0; $i < 3; $i++) {
            $this->assertStringEndsWith(' 님', $resolver->resolve($person, 'core:site', ['truncate' => false]), '다른 확장의 표시 이름 가공이 사라졌다');
        }

        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context = []): bool => ($context['hook'] ?? null) === 'core.display_name.filter_resolved')
            ->once();
    }

    /**
     * 통계 저장소 표 — 한 확장이 던져도 다른 확장의 표와 코어 표가 남는다(등급 ③).
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects storage_tables_survive_throwing_listener
     *
     * @return void 반환값 없음
     */
    public function test_storage_tables_of_other_extensions_survive(): void
    {
        Log::spy();
        $this->throwingExtension('core.analytics.storage_tables');
        HookManager::addFilter('core.analytics.storage_tables', fn (array $tables): array => [...$tables, 'vendor_shop_stats']);

        $tables = array_column(app(StorageStatsService::class)->stats(AnalyticsConfig::fromSettings())['tables'], 'table');

        $this->assertContains('vendor_shop_stats', $tables, '다른 확장의 통계 표가 사라졌다');
        $this->assertContains('analytics_visits', $tables, '코어 표가 사라졌다');
        $this->assertWarnedWithSource('core.analytics.storage_tables');
    }

    /**
     * 업데이트 미리보기의 스케줄 번역 — 한 리스너가 던져도 다른 리스너의 번역으로 정리 계획을 계산한다(등급 ③).
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects schedule_translations_survive_throwing_listener
     *
     * @return void 반환값 없음
     */
    public function test_schedule_translation_filter_of_other_listeners_survives(): void
    {
        Log::spy();
        $hook = 'seed.vendor-x.schedules.translations';
        $this->throwingExtension($hook);
        HookManager::addFilter($hook, fn (array $definitions): array => array_map(fn (array $d): array => $d + ['description' => '번역됨'], $definitions));

        // 새 판 진입 파일 — 미리보기 로더가 읽는 실제 형태(스케줄 하나를 선언한 모듈)
        $root = storage_path('framework/testing/issue170-preview/vendor-x');
        File::ensureDirectoryExists($root);
        File::put($root.'/module.php', "<?php\n\nnamespace Issue170Preview\\VendorX;\n\nuse App\\Extension\\AbstractModule;\n\nclass Module extends AbstractModule\n{\n    public function getSchedules(): array\n    {\n        return [['name' => 'vendor-x.cleanup', 'command' => 'vendor-x:cleanup']];\n    }\n}\n");

        $roles = Mockery::mock(ExtensionRoleSyncHelper::class);
        $roles->shouldReceive('planCleanup')->andReturn([]);
        $this->app->instance(ExtensionRoleSyncHelper::class, $roles);

        $received = null;
        $schedules = Mockery::mock(ExtensionScheduleSyncHelper::class);
        $schedules->shouldReceive('normalizeLegacySchedules')->andReturnUsing(fn (array $definitions): array => $definitions);
        $schedules->shouldReceive('planCleanup')->andReturnUsing(function ($owner, $identifier, array $definitions) use (&$received): array {
            $received = $definitions;

            return [['type' => 'schedule', 'key' => 'vendor-x.old', 'has_operator_overrides' => false]];
        });
        $this->app->instance(ExtensionScheduleSyncHelper::class, $schedules);

        try {
            $plan = (new ExtensionDeclarativeCleanupPlanner(new PreviewEntryLoader))->plan('module', 'vendor-x', $root);
        } finally {
            File::deleteDirectory(dirname($root));
        }

        $this->assertSame('번역됨', $received[0]['description'] ?? null, '다른 리스너의 스케줄 번역이 사라졌다(또는 정리 계획이 통째로 빠졌다)');
        $this->assertContains('vendor-x.old', array_column($plan, 'key'));
        $this->assertWarnedWithSource($hook);
    }

    /**
     * 시스템 정보 섹션 — 리스너가 모두 던져도 화면은 빈 섹션 목록으로 이어지고, 각 실패가 보고된다.
     *
     * @scenario site_kind=system_info, listeners=all_throw, driver=inline
     *
     * @effects system_info_sections_survive_all_throwing_listeners
     *
     * @return void 반환값 없음
     */
    public function test_system_info_sections_survive_every_listener_throwing(): void
    {
        Exceptions::fake();
        HookManager::clearFilter(SystemInfoSectionService::HOOK);
        foreach (['vendor-a', 'vendor-b'] as $index => $source) {
            HookListenerRegistrar::registerFromCache(ThrowingHookListener::class, [
                SystemInfoSectionService::HOOK => ['method' => 'filter', 'type' => 'filter', 'priority' => 5 + $index],
            ], $source);
        }

        $this->assertSame([], app(SystemInfoSectionService::class)->collect());
        Exceptions::assertReportedCount(2);
    }

    /**
     * 격리하지 않는 등록 필터 — 리스너가 던지면 예외가 호출부로 그대로 올라간다(로그인 수단·본인인증·회원 항목·보유기간).
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects non_isolated_registry_filters_propagate_listener_exception
     *
     * @return void 반환값 없음
     */
    public function test_non_isolated_registry_filters_propagate_the_listener_exception(): void
    {
        $sites = [
            'core.auth.registered_credential_verifiers' => fn () => app(CredentialVerifierManager::class)->all(),
            'core.identity.registered_providers' => fn () => app(IdentityVerificationManager::class)->all(),
            'core.field.filter_definitions' => fn () => app(FieldRegistry::class)->forSet(FieldSet::CORE_USER),
            'core.privacy.retention_handlers' => fn () => app(PrivacyRetentionManager::class)->registered(),
        ];

        foreach ($sites as $hook => $call) {
            HookManager::addFilter($hook, function (): never {
                throw new \RuntimeException(ThrowingHookListener::MESSAGE);
            }, 5);

            try {
                $call();
                $this->fail("{$hook}: 리스너 예외가 삼켜졌다 — 이 훅은 격리하지 않는 것이 계약이다");
            } catch (\RuntimeException $e) {
                $this->assertSame(ThrowingHookListener::MESSAGE, $e->getMessage(), $hook);
            } finally {
                HookManager::clearFilter($hook);
            }
        }
    }

    /**
     * 플러그인 드라이버 설정 적용 — 한 플러그인이 던져도 다른 플러그인의 적용과 뒤 분류의 적용이 이어진다(등급 ③).
     *
     * 부팅 때 저장된 플러그인 드라이버마다 `core.settings.apply_driver_config` 를 부르는 반복 전체가 하나의 `try` 안이라,
     * 리스너 하나가 던지면 그 호출의 뒤 리스너와 **남은 분류 전부**가 적용되지 않은 채 기본 드라이버로 돌았다.
     * (공개 #170 과 같은 결함군 — 비격리 훅 호출 전수 조사에서 찾은 자리.)
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects driver_config_of_other_plugins_survives_throwing_listener
     *
     * @return void 반환값 없음
     */
    public function test_driver_config_of_other_plugins_is_applied_when_one_listener_throws(): void
    {
        Log::spy();
        foreach (['cache' => 'acme_cache', 'mail' => 'acme_mail'] as $category => $driver) {
            HookManager::addFilter("core.settings.available_{$category}_drivers", function (array $drivers) use ($driver): array {
                $drivers[] = ['id' => $driver, 'label' => ['ko' => $driver, 'en' => $driver], 'provider' => 'vendor-good'];

                return $drivers;
            });
        }

        HookListenerRegistrar::registerFromCache(ThrowingHookListener::class, [
            'core.settings.apply_driver_config' => ['method' => 'action', 'type' => 'action', 'priority' => 5, 'sync' => true],
        ], 'vendor-boom');
        $applied = [];
        HookManager::addAction('core.settings.apply_driver_config', function (string $category, string $driver) use (&$applied): void {
            $applied[$category] = $driver;
        }, 10);

        $configRepository = Mockery::mock(JsonConfigRepository::class);
        $configRepository->shouldReceive('getCategory')->andReturnUsing(fn (string $category): array => match ($category) {
            'drivers' => ['cache_driver' => 'acme_cache'],
            'mail' => ['mailer' => 'acme_mail'],
            default => [],
        });
        $this->app->instance(JsonConfigRepository::class, $configRepository);

        $provider = new CoreServiceProvider($this->app);
        (new \ReflectionMethod($provider, 'applyExtensionDriverConfigs'))->invoke($provider);

        $this->assertSame(['cache' => 'acme_cache', 'mail' => 'acme_mail'], $applied, '한 플러그인이 던져 다른 플러그인·뒤 분류의 드라이버 설정이 적용되지 않았다');
        $this->assertWarnedWithSource('core.settings.apply_driver_config');
    }

    /**
     * 출처 `vendor-boom` 으로 등록한, 훅에서 던지는 확장 리스너(우선순위 5)를 답니다.
     *
     * @param  string  $hook  필터 훅 이름
     * @return void 반환값 없음
     */
    private function throwingExtension(string $hook): void
    {
        HookListenerRegistrar::registerFromCache(ThrowingHookListener::class, [
            $hook => ['method' => 'filter', 'type' => 'filter', 'priority' => 5],
        ], 'vendor-boom');
    }

    /**
     * 그 훅의 실패가 확장 식별자와 함께 경고로 남았는지 확인합니다.
     *
     * @param  string  $hook  훅 이름
     * @return void 반환값 없음
     */
    private function assertWarnedWithSource(string $hook): void
    {
        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context = []): bool => ($context['hook'] ?? null) === $hook
                && ($context['source'] ?? null) === 'vendor-boom'
                && str_contains((string) ($context['listener'] ?? ''), 'ThrowingHookListener'))
            ->atLeast()->once();
    }
}
