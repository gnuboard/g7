<?php

namespace Tests\Feature\Hooks;

use Tests\TestCase;

/**
 * 훅 리스너 격리 센서스 — 격리해야 할 자리와 격리하면 안 되는 자리를 소스에서 함께 잠급니다 (공개 #170).
 *
 * 리스너 하나가 던질 때 같은 훅을 구독한 다른 리스너의 기여가 함께 버려지던 결함(공개 #170)은 훅 호출 하나 단위로
 * `try` 를 두른 자리 전부에 있었다. 이 시험은 그 자리 전수를 (파일, 훅 호출 표현) 쌍으로 들고, 각 자리가 리스너
 * 단위 격리 형태(`HookManager::applyFiltersIsolated` · `doActionIsolated` · `ExtensionFilter::apply`)로만 훅을
 * 부르는지 본다. 비격리 `applyFilters(`/`doAction(` 이 한 군데라도 남으면 빨개진다.
 *
 * 역단언도 같은 자리에 둔다. 예외가 코어 작업을 함께 실패시키는 것이 계약인 훅(설치·갱신 훅, 생성·수정 훅, 로그인
 * 수단·본인인증 제공자·회원 항목 정의·보유기간 핸들러 등록 필터)은 격리 형태를 쓰면 안 된다 — 누군가 「일관성」을
 * 이유로 켜면 빨개진다. 로그인 수단이나 가입폼 항목이 조용히 사라지는 것보다 명확한 실패가 낫다는 결정을 코드로 잠근다.
 *
 * 한계: 정적 검사라 **행동이 아니라 호출 형태**만 본다. 새 확장점을 들이면 아래 목록에 직접 넣어야 덮인다 —
 * 격리 여부를 정하고 `ISOLATED` 나 `NOT_ISOLATED` 에 추가한다(공개 문서 「리스너 실패 계약」 절의 표도 함께).
 */
class ListenerIsolationCensusTest extends TestCase
{
    /**
     * 리스너 단위로 격리해야 하는 자리 — [파일, 훅 호출 첫 인자 표현].
     *
     * 그룹 A(훅 호출 전체를 감싸 대체값으로 넘어가던 자리) · B(after·failed 훅이 끝난 작업의 성공 판정을 뒤집던 자리)
     * · C(기록이 없거나 오분류하던 자리) · D 중 격리하기로 한 자리 · 시스템 정보 섹션.
     *
     * @var array<int, array{0: string, 1: string}>
     */
    private const ISOLATED = [
        // 그룹 A
        ['app/Analytics/ExtensionFilter.php', '$hook'],
        ['app/Analytics/VisitExclusionPipeline.php', "'core.analytics.exclusion_rules'"],
        ['app/Services/Analytics/VisitService.php', "'core.analytics.resolve_dimensions'"],
        ['app/Services/Analytics/VisitService.php', "'core.analytics.after_track'"],
        ['app/Extension/Consent/ConsentManager.php', 'self::REGISTERED_PROVIDERS_FILTER'],
        ['app/Support/Content/ContentHtmlPolicy.php', 'self::MEDIA_SOURCE_FILTER_HOOK'],
        ['app/Support/Content/EmbedProviderRegistry.php', 'self::FILTER_HOOK'],
        ['app/Services/Extension/ExtensionDeclarativeCleanupPlanner.php', '"seed.{$identifier}.schedules.translations"'],
        ['app/Thumbnails/ThumbnailPurgeBuffer.php', "'core.thumbnail.after_purge'"],
        ['app/Privacy/ManualRun/PrivacyManualRunService.php', 'self::QUEUED_HOOK'],
        ['app/Providers/CoreServiceProvider.php', "'core.settings.apply_driver_config'"],
        // 그룹 B — after 훅과 그 실패 상대역
        ['app/Services/Analytics/AnonymizeService.php', "'core.analytics.anonymized'"],
        ['app/Seo/SitemapManager.php', "'core.seo.sitemap.after_regenerate'"],
        ['app/Seo/SitemapManager.php', "'core.seo.sitemap.after_regenerate_failed'"],
        ['app/Mail/DbTemplateMail.php', "'core.mail.after_send'"],
        ['app/Mail/DbTemplateMail.php', "'core.mail.send_failed'"],
        ['app/Services/SettingsService.php', "'core.mail.after_send'"],
        ['app/Services/SettingsService.php', "'core.mail.send_failed'"],
        ['app/Notifications/NotificationDispatcher.php', "'core.notification.after_channel_send'"],
        ['app/Notifications/NotificationDispatcher.php', "'core.notification.channel_send_failed'"],
        ['app/Listeners/NotificationHookListener.php', "'core.notification.after_send'"],
        // 그룹 C
        ['app/Http/Middleware/Analytics/TrackServerVisit.php', "'core.analytics.tracking_request_received'"],
        ['app/Http/Controllers/Api/Public/AnalyticsCollectController.php', "'core.analytics.tracking_request_received'"],
        // 그룹 D 중 격리
        ['app/Analytics/ExclusionCounter.php', "'core.analytics.registered_exclusion_reasons'"],
        ['app/Services/Analytics/StorageStatsService.php', "'core.analytics.storage_tables'"],
        ['app/DisplayName/DisplayNameResolver.php', "'core.display_name.filter_resolved'"],
        // 시스템 정보 섹션 — 재실행 우회로를 걷어내고 격리 메서드로 통일
        ['app/Services/SystemInfoSectionService.php', 'self::HOOK'],
    ];

    /**
     * 격리하면 안 되는 자리 — 리스너 예외가 코어 작업을 함께 실패시키는 것이 계약이다.
     *
     * 그룹 E(롤백 후 다시 던짐·검증 오류로 바꿈·catch 없음) · 그룹 D 중 「그대로」 4자리.
     *
     * @var array<int, array{0: string, 1: string}>
     */
    private const NOT_ISOLATED = [
        // 그룹 D 「그대로」 — 로그인 수단·본인인증 제공자·회원 항목 정의·법정 파기 핸들러
        ['app/Extension/Auth/CredentialVerifierManager.php', "'core.auth.registered_credential_verifiers'"],
        ['app/Extension/IdentityVerification/IdentityVerificationManager.php', "'core.identity.registered_providers'"],
        ['app/Extension/IdentityVerification/IdentityVerificationManager.php', "'core.identity.purposes'"],
        ['app/Fields/FieldRegistry.php', "'core.field.filter_definitions'"],
        ['app/Fields/FieldRegistry.php', "'core.fields.config'"],
        ['app/Privacy/PrivacyRetentionManager.php', 'self::HANDLERS_FILTER'],
        // 그룹 E — 확장 설치·갱신
        ['app/Extension/ModuleManager.php', '"module.{$module->getIdentifier()}.manifest.translations"'],
        ['app/Extension/ModuleManager.php', "'core.modules.installed'"],
        ['app/Extension/ModuleManager.php', "'core.modules.updated'"],
        ['app/Extension/PluginManager.php', '"plugin.{$plugin->getIdentifier()}.manifest.translations"'],
        ['app/Extension/PluginManager.php', "'core.plugins.installed'"],
        ['app/Extension/PluginManager.php', "'core.plugins.updated'"],
        ['app/Extension/TemplateManager.php', '"template.{$templateName}.manifest.translations"'],
        ['app/Extension/TemplateManager.php', "'core.templates.installed'"],
        ['app/Extension/TemplateManager.php', "'core.templates.updated'"],
        // 그룹 E — 검증 오류로 바꾸거나 트랜잭션과 함께 롤백되는 자리
        ['app/Services/ScheduleService.php', "'core.schedule.filter_create_data'"],
        ['app/Services/ScheduleService.php', "'core.schedule.after_create'"],
        ['app/Services/UserService.php', "'core.user.filter_create_data'"],
        ['app/Services/UserService.php', "'core.user.after_create'"],
        ['app/Services/SettingsService.php', "'core.settings.after_save'"],
        ['app/Services/AuthService.php', "'core.auth.registering'"],
        // 그룹 E — catch 조차 없는 자리
        ['app/Services/GeoIpDatabaseService.php', "'core.geoip.database.after_update'"],
    ];

    /**
     * 격리해야 할 자리가 전부 리스너 단위 격리 형태로만 훅을 부른다.
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects isolated_sites_call_hooks_through_isolation_only
     *
     * @return void 반환값 없음
     */
    public function test_isolated_sites_call_hooks_only_through_listener_isolation(): void
    {
        $violations = [];

        foreach (self::ISOLATED as [$file, $expr]) {
            $source = $this->source($file);
            $quoted = preg_quote($expr, '/');

            if (preg_match('/HookManager::(?:applyFilters|doAction)\(\s*'.$quoted.'/', $source) === 1) {
                $violations[] = "{$file} — {$expr}: 비격리 applyFilters/doAction 으로 부른다";
            }

            if (preg_match('/(?:HookManager::(?:applyFiltersIsolated|doActionIsolated)|ExtensionFilter::apply)\(\s*'.$quoted.'/', $source) !== 1) {
                $violations[] = "{$file} — {$expr}: 격리 형태 호출이 없다";
            }
        }

        $this->assertSame([], $violations, "리스너 단위 격리가 빠진 자리:\n".implode("\n", $violations));
    }

    /**
     * 격리하면 안 되는 자리는 격리 형태를 쓰지 않고, 훅은 여전히 비격리로 부른다.
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects non_isolated_sites_keep_propagating_listener_exceptions
     *
     * @return void 반환값 없음
     */
    public function test_non_isolated_sites_keep_plain_hook_calls(): void
    {
        $violations = [];

        foreach (self::NOT_ISOLATED as [$file, $expr]) {
            $source = $this->source($file);
            $quoted = preg_quote($expr, '/');

            if (preg_match('/(?:HookManager::(?:applyFiltersIsolated|doActionIsolated)|ExtensionFilter::apply)\(\s*'.$quoted.'/', $source) === 1) {
                $violations[] = "{$file} — {$expr}: 격리하면 안 되는 자리를 격리했다";
            }

            if (preg_match('/HookManager::(?:applyFilters|doAction)\(\s*'.$quoted.'/', $source) !== 1) {
                $violations[] = "{$file} — {$expr}: 비격리 호출을 찾지 못했다(훅 이름·자리가 바뀌었으면 이 목록을 고친다)";
            }
        }

        $this->assertSame([], $violations, "격리 계약을 벗어난 자리:\n".implode("\n", $violations));
    }

    /**
     * 저장소 기준 경로의 PHP 소스를 읽습니다.
     *
     * @param  string  $relative  저장소 루트 기준 경로
     * @return string 파일 내용
     */
    private function source(string $relative): string
    {
        $path = base_path($relative);
        $this->assertFileExists($path, "센서스 대상 파일이 없다: {$relative}");

        return (string) file_get_contents($path);
    }
}
