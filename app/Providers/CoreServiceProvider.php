<?php

namespace App\Providers;

use App\Benchmark\Axes\BatchAxisRunner;
use App\Benchmark\Axes\BootAxisRunner;
use App\Benchmark\Axes\ListAxisRunner;
use App\Benchmark\Axes\ScreenAxisRunner;
use App\Benchmark\Axes\WriteAxisRunner;
use App\Console\Commands\BenchCommand;
use App\Console\RuntimeRoleCommandGuard;
use App\Contracts\Analytics\ConversionRecorderInterface as AnalyticsConversionRecorderInterface;
use App\Contracts\Analytics\DimensionRegistryInterface as AnalyticsDimensionRegistryInterface;
use App\Contracts\Analytics\GoalRegistryInterface as AnalyticsGoalRegistryInterface;
use App\Contracts\Extension\CacheInterface;
use App\Contracts\Extension\ExtensionMiddlewareRegistryInterface;
use App\Contracts\Extension\HookListenerInterface;
use App\Contracts\Extension\StorageInterface;
use App\Contracts\Extension\TemplateManagerInterface;
use App\Contracts\Repositories\ActivityLogRepositoryInterface;
use App\Contracts\Repositories\Analytics\ActionNameRepositoryInterface as AnalyticsActionNameRepositoryInterface;
use App\Contracts\Repositories\Analytics\ActionRepositoryInterface as AnalyticsActionRepositoryInterface;
use App\Contracts\Repositories\Analytics\ArchiveRunRepositoryInterface as AnalyticsArchiveRunRepositoryInterface;
use App\Contracts\Repositories\Analytics\BotHitRepositoryInterface as AnalyticsBotHitRepositoryInterface;
use App\Contracts\Repositories\Analytics\CollectFailureRepositoryInterface as AnalyticsCollectFailureRepositoryInterface;
use App\Contracts\Repositories\Analytics\ConversionRepositoryInterface as AnalyticsConversionRepositoryInterface;
use App\Contracts\Repositories\Analytics\QueueStatsRepositoryInterface as AnalyticsQueueStatsRepositoryInterface;
use App\Contracts\Repositories\Analytics\SaltRepositoryInterface as AnalyticsSaltRepositoryInterface;
use App\Contracts\Repositories\Analytics\StatsRepositoryInterface as AnalyticsStatsRepositoryInterface;
use App\Contracts\Repositories\Analytics\TableStatsRepositoryInterface as AnalyticsTableStatsRepositoryInterface;
use App\Contracts\Repositories\Analytics\VisitRepositoryInterface as AnalyticsVisitRepositoryInterface;
use App\Contracts\Repositories\AttachmentRepositoryInterface;
use App\Contracts\Repositories\ConfigRepositoryInterface;
use App\Contracts\Repositories\ExtensionDeferredCleanupRepositoryInterface;
use App\Contracts\Repositories\ExtensionTrustKeyRepositoryInterface;
use App\Contracts\Repositories\ExtensionUpdateJournalRepositoryInterface;
use App\Contracts\Repositories\FieldDefinitionRepositoryInterface;
use App\Contracts\Repositories\FieldValueRepositoryInterface;
use App\Contracts\Repositories\IdentityPolicyRepositoryInterface;
use App\Contracts\Repositories\IdentityVerificationLogRepositoryInterface;
use App\Contracts\Repositories\JobQueueRepositoryInterface;
use App\Contracts\Repositories\LayoutExtensionRepositoryInterface;
use App\Contracts\Repositories\LayoutExtensionVersionRepositoryInterface;
use App\Contracts\Repositories\LayoutPreviewRepositoryInterface;
use App\Contracts\Repositories\LayoutRepositoryInterface;
use App\Contracts\Repositories\LayoutVersionRepositoryInterface;
use App\Contracts\Repositories\MemberNotificationRepositoryInterface;
use App\Contracts\Repositories\MenuRepositoryInterface;
use App\Contracts\Repositories\ModuleRepositoryInterface;
use App\Contracts\Repositories\NotificationDefinitionRepositoryInterface;
use App\Contracts\Repositories\NotificationDeliveryRepositoryInterface;
use App\Contracts\Repositories\NotificationLogRepositoryInterface;
use App\Contracts\Repositories\NotificationRepositoryInterface;
use App\Contracts\Repositories\NotificationTemplateRepositoryInterface;
use App\Contracts\Repositories\PasswordResetTokenRepositoryInterface;
use App\Contracts\Repositories\PermissionRepositoryInterface;
use App\Contracts\Repositories\PluginRepositoryInterface;
use App\Contracts\Repositories\PrivacyManualRunRepositoryInterface;
use App\Contracts\Repositories\QueueJobLogRepositoryInterface;
use App\Contracts\Repositories\RoleRepositoryInterface;
use App\Contracts\Repositories\ScheduleHistoryRepositoryInterface;
use App\Contracts\Repositories\ScheduleRepositoryInterface;
use App\Contracts\Repositories\SeoCacheStatRepositoryInterface;
use App\Contracts\Repositories\StageLayoutTableRepositoryInterface;
use App\Contracts\Repositories\SystemConfigRepositoryInterface;
use App\Contracts\Repositories\TemplateCustomTranslationRepositoryInterface;
use App\Contracts\Repositories\TemplateLayoutAttachmentRepositoryInterface;
use App\Contracts\Repositories\TemplateRepositoryInterface;
use App\Contracts\Repositories\UpgradeStepRunRepositoryInterface;
use App\Contracts\Repositories\UserConsentRepositoryInterface;
use App\Contracts\Repositories\UserPasswordHistoryRepositoryInterface;
use App\Contracts\Repositories\UserRepositoryInterface;
use App\Contracts\Repositories\UserSearchHistoryRepositoryInterface;
use App\Contracts\UniqueIdServiceInterface;
use App\DisplayName\DisplayNameAreaRegistry;
use App\DisplayName\DisplayNameFieldValues;
use App\DisplayName\DisplayNameKindRegistry;
use App\DisplayName\DisplayNameResolver;
use App\DisplayName\DisplayNameSettings;
use App\DisplayName\MemberNamePresenter;
use App\DisplayName\NicknameRequirement;
use App\Extension\Auth\CredentialVerifierManager;
use App\Extension\Cache\CacheDriverFactory;
use App\Extension\Cache\CoreCacheDriver;
use App\Extension\Consent\ConsentManager;
use App\Extension\CoreVersionChecker;
use App\Extension\ExtensionManager;
use App\Extension\ExtensionMiddlewareRegistry;
use App\Extension\HookCacheManager;
use App\Extension\HookListenerRegistrar;
use App\Extension\HookManager;
use App\Extension\IdentityVerification\IdentityVerificationManager;
use App\Extension\IdentityVerification\Providers\MailIdentityProvider;
use App\Extension\IncompatibleExtensionDeactivator;
use App\Extension\Integrity\BuiltinTrustKeys;
use App\Extension\Integrity\PackageSignatureVerifier;
use App\Extension\Integrity\SignatureBackend;
use App\Extension\Integrity\UnsignedPackagePolicy;
use App\Extension\Layout\LayoutRowSynchronizer;
use App\Extension\ModuleManager;
use App\Extension\PluginManager;
use App\Extension\ScheduleCommandCacheManager;
use App\Extension\Storage\CoreStorageDriver;
use App\Extension\Storage\StorageTransactionJournal;
use App\Extension\Support\ExtensionStatusMemo;
use App\Extension\Support\IntegrationReverseIndex;
use App\Extension\Support\LifecycleWarnings;
use App\Extension\TemplateManager;
use App\Fields\FieldRegistry;
use App\Fields\FieldSetRegistry;
use App\Fields\FieldTypeRegistry;
use App\Identity\IdentityCheckpointRegistry;
use App\Listeners\ExtensionCompatibilityAlertListener;
use App\Listeners\Identity\EnforceIdentityPolicyListener;
use App\Models\User;
use App\Notifications\MemberVariables;
use App\Notifications\RecipientDisplayName;
use App\Repositories\ActivityLogRepository;
use App\Repositories\Analytics\ActionNameRepository as AnalyticsActionNameRepository;
use App\Repositories\Analytics\ActionRepository as AnalyticsActionRepository;
use App\Repositories\Analytics\ArchiveRunRepository as AnalyticsArchiveRunRepository;
use App\Repositories\Analytics\BotHitRepository as AnalyticsBotHitRepository;
use App\Repositories\Analytics\CollectFailureRepository as AnalyticsCollectFailureRepository;
use App\Repositories\Analytics\ConversionRepository as AnalyticsConversionRepository;
use App\Repositories\Analytics\QueueStatsRepository as AnalyticsQueueStatsRepository;
use App\Repositories\Analytics\SaltRepository as AnalyticsSaltRepository;
use App\Repositories\Analytics\StatsRepository as AnalyticsStatsRepository;
use App\Repositories\Analytics\TableStatsRepository as AnalyticsTableStatsRepository;
use App\Repositories\Analytics\VisitRepository as AnalyticsVisitRepository;
use App\Repositories\AttachmentRepository;
use App\Repositories\ExtensionDeferredCleanupRepository;
use App\Repositories\ExtensionTrustKeyRepository;
use App\Repositories\ExtensionUpdateJournalRepository;
use App\Repositories\FieldDefinitionRepository;
use App\Repositories\FieldValueRepository;
use App\Repositories\IdentityPolicyRepository;
use App\Repositories\IdentityVerificationLogRepository;
use App\Repositories\JobQueueRepository;
use App\Repositories\JsonConfigRepository;
use App\Repositories\LayoutExtensionRepository;
use App\Repositories\LayoutExtensionVersionRepository;
use App\Repositories\LayoutPreviewRepository;
use App\Repositories\LayoutRepository;
use App\Repositories\LayoutVersionRepository;
use App\Repositories\MemberNotificationRepository;
use App\Repositories\MenuRepository;
use App\Repositories\ModuleRepository;
use App\Repositories\NotificationDefinitionRepository;
use App\Repositories\NotificationDeliveryRepository;
use App\Repositories\NotificationLogRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\NotificationTemplateRepository;
use App\Repositories\PasswordResetTokenRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\PluginRepository;
use App\Repositories\PrivacyManualRunRepository;
use App\Repositories\QueueJobLogRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ScheduleHistoryRepository;
use App\Repositories\ScheduleRepository;
use App\Repositories\SeoCacheStatRepository;
use App\Repositories\StageLayoutTableRepository;
use App\Repositories\SystemConfigRepository;
use App\Repositories\TemplateCustomTranslationRepository;
use App\Repositories\TemplateLayoutAttachmentRepository;
use App\Repositories\TemplateRepository;
use App\Repositories\UpgradeStepRunRepository;
use App\Repositories\UserConsentRepository;
use App\Repositories\UserPasswordHistoryRepository;
use App\Repositories\UserRepository;
use App\Repositories\UserSearchHistoryRepository;
use App\Services\Analytics\ConversionRecorder as AnalyticsConversionRecorder;
use App\Services\Analytics\DimensionRegistry as AnalyticsDimensionRegistry;
use App\Services\Analytics\GoalRegistry as AnalyticsGoalRegistry;
use App\Services\AttachmentService;
use App\Services\DriverRegistryService;
use App\Services\LayoutExtensionService;
use App\Services\NotificationRecipientCapability;
use App\Services\PluginSettingsService;
use App\Services\RequiredFieldsChecker;
use App\Services\Schedule\ScheduleSecurityPolicy;
use App\Services\TemplateLayoutAttachmentService;
use App\Services\TemplateService;
use App\Services\UniqueIdService;
use App\Support\CacheSelfHeal;
use App\Support\ConfigCacheHelper;
use App\Support\Content\MediaSourceRoutes;
use App\Support\CoreUpdateContext;
use App\Support\ExtensionSettingsMirror;
use App\Support\InstallerResidual;
use App\Support\PrivateAttachmentDisk;
use App\Support\PrivilegedDatabaseAccounts;
use App\Support\RootOwnedEntryReclaimer;
use App\Support\RouteCacheHelper;
use App\Support\RuntimeRole;
use App\Support\TemplateCompat\ActiveTemplateRoutes;
use App\Thumbnails\ImageProcessorResolver;
use App\Thumbnails\ThumbnailPresetRegistry;
use App\Thumbnails\ThumbnailPurgeBuffer;
use App\Thumbnails\ThumbnailResponder;
use App\Thumbnails\ThumbnailSourceProviders;
use App\Thumbnails\ThumbnailStore;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Application as ArtisanApplication;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Console\Commands\PruneExpired;

class CoreServiceProvider extends ServiceProvider
{
    /**
     * registerDynamicHooks() 메서드를 가진 리스너 클래스 목록.
     * boot 후반부(DB 접근 가능 시점)에서 일괄 실행됩니다.
     *
     * @var array<string>
     */
    private array $deferredDynamicListeners = [];

    /**
     * 이번 부팅의 자동 비활성화 서비스 (모듈·플러그인·템플릿 공용).
     */
    private ?IncompatibleExtensionDeactivator $incompatibleExtensionDeactivator = null;

    /**
     * 코어 서비스들을 등록합니다.
     *
     * @return void 반환값 없음
     */
    public function register(): void
    {
        // Extension autoload 등록 (진입점에서 누락된 경우를 대비)
        $this->registerExtensionAutoload();

        $this->registerRepositoryBindings();
        $this->registerExtensionManagers();
        $this->registerBenchmarkAxes();
        $this->registerThumbnailServices();

        // 확장 오토로드 캐시 파일이 아예 없으면 지금(등록 단계) 다시 만든다. 뒤따르는 ModuleServiceProvider ·
        // PluginServiceProvider 가 등록 단계에서 확장의 서비스 공급자를 올리는데, 그때 확장 클래스를 찾지 못하면
        // 바인딩이 빠진 채 부팅돼 그 요청이 500 이 된다 — 부팅 단계의 복구로는 늦다 (7.1.6).
        $this->healMissingExtensionAutoloadBeforeExtensionProviders();
        // ActivityLogManager 제거됨 — Monolog 채널(config/logging.php 'activity')로 대체
    }

    /**
     * 썸네일 서비스(규격·저장소·퍼지 묶음·엔진 해석기)를 요청 단위 싱글턴으로 등록합니다.
     *
     * 퍼지 묶음은 요청 하나 동안 모은 접두를 끝에 한 번 발화해야 하므로 싱글턴이어야 한다.
     *
     * @return void 반환값 없음
     */
    private function registerThumbnailServices(): void
    {
        $this->app->singleton(ThumbnailPurgeBuffer::class);
        $this->app->singleton(ThumbnailPresetRegistry::class);
        $this->app->singleton(ThumbnailSourceProviders::class);
        $this->app->singleton(ThumbnailStore::class);
        $this->app->singleton(ImageProcessorResolver::class);
    }

    /**
     * `php artisan about` 에 패키지 무결성 구획을 더합니다.
     *
     * 내장 신뢰 키 수·sodium 확장·미서명 차단 스위치를 보이고, 내장 키가 비어 있으면 그 줄에 경고를 붙인다(공식 서명
     * 패키지도 「신뢰하지 않는 키」가 되는 상태). 값은 about 이 구획을 그릴 때만 계산하고, 설정을 읽지 못하면(설치 전)
     * 그 줄만 「알 수 없음」으로 둔다.
     *
     * @return void 반환값 없음
     */
    private function registerPackageIntegrityAbout(): void
    {
        AboutCommand::add(__('extension_integrity.about.section'), function (): array {
            // 쓸 수 있는(폐기 아닌) 내장 키 수 — core:check-updates·extension:trust-key list 와 같은 판정
            $builtin = BuiltinTrustKeys::hasUsableKey()
                ? (string) BuiltinTrustKeys::usableCount()
                : '<fg=yellow;options=bold>0</> — '.__('extensions.commands.trust_key.builtin_empty');

            try {
                $blocks = $this->app->make(UnsignedPackagePolicy::class)->blocksUnsigned();
                $block = $blocks ? __('extension_integrity.about.on') : __('extension_integrity.about.off');
            } catch (\Throwable) {
                $block = __('extension_integrity.about.unknown');
            }

            return [
                __('extension_integrity.about.builtin_keys') => $builtin,
                __('extension_integrity.about.sodium') => SignatureBackend::nativeAvailable()
                    ? __('extension_integrity.about.available')
                    : '<fg=yellow;options=bold>'.__('extension_integrity.about.missing').'</>',
                __('extension_integrity.about.signature_backend') => ($backend = $this->app->make(PackageSignatureVerifier::class)->backend()) === SignatureBackend::None
                    ? '<fg=yellow;options=bold>'.$backend->label().'</>'
                    : $backend->label(),
                __('extension_integrity.about.block_unsigned') => $block,
            ];
        });
    }

    /**
     * 썸네일 퍼지 묶음의 비우는 시점과 생성 제한을 겁니다.
     *
     * HTTP 는 응답 뒤(`terminating`), 큐는 작업 하나가 끝날 때마다 비운다. 콘솔·테스트는 묶음이 즉시 비운다.
     *
     * @return void 반환값 없음
     */
    private function bootThumbnailServices(): void
    {
        $this->app->terminating(function () {
            $this->app->make(ThumbnailPurgeBuffer::class)->flush();
        });

        Event::listen(JobProcessing::class, fn () => $this->app->make(ThumbnailPurgeBuffer::class)->setProcessingJob(true));

        foreach ([JobProcessed::class, JobFailed::class] as $event) {
            Event::listen($event, function () {
                $buffer = $this->app->make(ThumbnailPurgeBuffer::class);
                $buffer->setProcessingJob(false);
                $buffer->flush();
            });
        }

        // 미생성 썸네일 주소를 대량으로 찍어 CPU 를 쓰게 하는 요청 제한 (IP 단위, 분당)
        RateLimiter::for(ThumbnailResponder::RATE_LIMITER, fn (Request $request) => Limit::perMinute(
            max(1, (int) config('core.thumbnail.generate_per_minute', 120))
        )->by($request->ip() ?? 'unknown'));
    }

    /**
     * 확장 오토로드 캐시 파일이 없을 때, 확장 서비스 공급자가 등록되기 전에 다시 만듭니다.
     *
     * 파일이 있으면 아무것도 하지 않습니다(낡은 캐시 판정은 부팅 단계가 한다). 시험 환경·설치 전에는 하지 않습니다.
     * 다시 만들려면 설치된 확장 목록을 DB 에서 읽어야 하므로, 실패하면(접속 불가 등) 조용히 넘어가 부팅 단계의
     * 폴백에 맡깁니다.
     *
     * @return void 반환값 없음
     */
    private function healMissingExtensionAutoloadBeforeExtensionProviders(): void
    {
        if ($this->app->environment('testing')) {
            return;
        }

        if (file_exists(base_path('bootstrap/cache/autoload-extensions.php'))) {
            return;
        }

        if (! InstallerResidual::isInstallCompleted(base_path())) {
            return;
        }

        try {
            // 설치된 확장 목록은 모델로 읽는다. 모델의 DB 연결 해석기는 프레임워크가 부팅 단계에서 걸어 주므로,
            // 등록 단계인 지금은 아직 비어 있다 — 부팅 단계가 할 일을 같은 값으로 먼저 해 둔다(다시 걸려도 같은 값이다).
            if (Model::getConnectionResolver() === null) {
                Model::setConnectionResolver($this->app['db']);
            }

            $this->app->make(ExtensionManager::class)->healStaleAutoload();
        } catch (\Throwable $e) {
            Log::warning('확장 오토로드 캐시 자기 복구 실패(등록 단계) — 부팅 단계가 폴백으로 이어 갑니다', ['error' => $e->getMessage()]);
        }
    }

    /**
     * 성능 계측 축 실행기를 등록합니다.
     *
     * 축이 늘어날 때 `g7:bench` 커맨드를 고치지 않고 여기에 실행기만 추가하면 되도록
     * 태그로 묶어 주입합니다. 실행기는 CLI 계측 시점에만 해석되므로 웹 요청 비용은 없습니다.
     *
     * @return void 반환값 없음
     */
    private function registerBenchmarkAxes(): void
    {
        $this->app->tag([
            ListAxisRunner::class,
            ScreenAxisRunner::class,
            WriteAxisRunner::class,
            BatchAxisRunner::class,
            BootAxisRunner::class,
        ], 'benchmark.axes');

        $this->app->when(BenchCommand::class)
            ->needs('$runners')
            ->giveTagged('benchmark.axes');
    }

    /**
     * Extension(모듈/플러그인) PSR-4 오토로드를 등록합니다.
     *
     * index.php 또는 artisan에서 이미 등록된 경우 스킵합니다.
     * 진입점에서 등록되지 않은 부팅(기본 진입점을 거치지 않는 실행 스크립트 등)에서만 실행됩니다.
     *
     * @return void 반환값 없음
     */
    private function registerExtensionAutoload(): void
    {
        $extensionAutoloadFile = base_path('bootstrap/cache/autoload-extensions.php');

        if (! file_exists($extensionAutoloadFile)) {
            return;
        }

        // 진입점(index.php, artisan)이 이미 등록했어도 지문은 기억한다 — 확장 파일만 교체했을 때의 자기 복구
        // (ExtensionManager::healStaleAutoload)가 이것을 기준으로 판정한다 (7.1.3)
        $extensionAutoloads = require $extensionAutoloadFile;
        ExtensionManager::rememberRegisteredAutoload(is_array($extensionAutoloads) ? $extensionAutoloads : []);

        // 이미 진입점(index.php, artisan)에서 등록된 경우 등록은 스킵
        if (defined('G7_EXTENSION_AUTOLOAD_REGISTERED')) {
            return;
        }

        // 진입점과 같은 등록 함수에 맡긴다 — PSR-4·소스 classmap·진입 파일·files 에 더해 확장 vendor(제3자 패키지)와
        // 그 중복 선언 가드까지 같은 경로를 탄다. 직접 등록하던 사본은 vendor_autoloads 를 빠뜨렸다 (공개 #159).
        ExtensionManager::registerExtensionAutoload(require base_path('vendor/autoload.php'), $extensionAutoloadFile);
    }

    /**
     * Repository 인터페이스 바인딩을 등록합니다.
     *
     * @return void 반환값 없음
     */
    private function registerRepositoryBindings(): void
    {
        $this->app->bind(ActivityLogRepositoryInterface::class, ActivityLogRepository::class);
        $this->app->bind(AttachmentRepositoryInterface::class, AttachmentRepository::class);
        $this->app->bind(PasswordResetTokenRepositoryInterface::class, PasswordResetTokenRepository::class);
        $this->app->bind(LayoutExtensionRepositoryInterface::class, LayoutExtensionRepository::class);
        $this->app->bind(LayoutExtensionVersionRepositoryInterface::class, LayoutExtensionVersionRepository::class);
        $this->app->singleton(ConfigRepositoryInterface::class, JsonConfigRepository::class);
        // 확장 업데이트 진행 기록 — 파일 기반, 끊긴 업데이트가 못 끝낸 업그레이드 스텝만 이어 돌게 한다
        $this->app->bind(ExtensionUpdateJournalRepositoryInterface::class, ExtensionUpdateJournalRepository::class);
        // 확장 신뢰 키(제작자 공개키) — 패키지 서명 검증이 내장 키 다음으로 찾는다(7.2.0)
        $this->app->bind(ExtensionTrustKeyRepositoryInterface::class, ExtensionTrustKeyRepository::class);
        $this->app->bind(UpgradeStepRunRepositoryInterface::class, UpgradeStepRunRepository::class);
        $this->app->bind(StageLayoutTableRepositoryInterface::class, StageLayoutTableRepository::class);
        $this->app->bind(ExtensionDeferredCleanupRepositoryInterface::class, ExtensionDeferredCleanupRepository::class);
        $this->app->bind(LayoutPreviewRepositoryInterface::class, LayoutPreviewRepository::class);
        $this->app->bind(LayoutRepositoryInterface::class, LayoutRepository::class);
        $this->app->bind(LayoutVersionRepositoryInterface::class, LayoutVersionRepository::class);
        $this->app->bind(MenuRepositoryInterface::class, MenuRepository::class);
        $this->app->bind(ModuleRepositoryInterface::class, ModuleRepository::class);
        $this->app->bind(PermissionRepositoryInterface::class, PermissionRepository::class);
        $this->app->bind(PluginRepositoryInterface::class, PluginRepository::class);
        $this->app->bind(PrivacyManualRunRepositoryInterface::class, PrivacyManualRunRepository::class);
        $this->app->bind(RoleRepositoryInterface::class, RoleRepository::class);
        $this->app->bind(ScheduleHistoryRepositoryInterface::class, ScheduleHistoryRepository::class);
        $this->app->bind(ScheduleRepositoryInterface::class, ScheduleRepository::class);
        // 큐 운영(대기·실패·처리 기록)
        $this->app->bind(JobQueueRepositoryInterface::class, JobQueueRepository::class);
        $this->app->bind(QueueJobLogRepositoryInterface::class, QueueJobLogRepository::class);
        $this->app->bind(SystemConfigRepositoryInterface::class, SystemConfigRepository::class);
        $this->app->bind(TemplateRepositoryInterface::class, TemplateRepository::class);
        $this->app->bind(TemplateCustomTranslationRepositoryInterface::class, TemplateCustomTranslationRepository::class);
        $this->app->bind(TemplateLayoutAttachmentRepositoryInterface::class, TemplateLayoutAttachmentRepository::class);
        $this->app->bind(UserConsentRepositoryInterface::class, UserConsentRepository::class);
        $this->app->bind(UserRepositoryInterface::class, UserRepository::class);
        $this->app->bind(UserPasswordHistoryRepositoryInterface::class, UserPasswordHistoryRepository::class);
        $this->app->bind(UserSearchHistoryRepositoryInterface::class, UserSearchHistoryRepository::class);
        $this->app->bind(NotificationDefinitionRepositoryInterface::class, NotificationDefinitionRepository::class);
        $this->app->bind(NotificationLogRepositoryInterface::class, NotificationLogRepository::class);
        // 알림 수신자별 발송 기록 — 재시도·재예약 시 이미 보낸 수신자 건너뛰기 (공개 #139)
        $this->app->bind(NotificationDeliveryRepositoryInterface::class, NotificationDeliveryRepository::class);
        $this->app->bind(NotificationRepositoryInterface::class, NotificationRepository::class);
        // 회원 알림함(관리자 전 회원 조회)은 사용자 스코프 저장소와 목적이 달라 별도 계약이다
        $this->app->bind(MemberNotificationRepositoryInterface::class, MemberNotificationRepository::class);
        $this->app->bind(NotificationTemplateRepositoryInterface::class, NotificationTemplateRepository::class);

        // SEO Repository 바인딩
        $this->app->bind(SeoCacheStatRepositoryInterface::class, SeoCacheStatRepository::class);

        // 방문자 통계 Repository 바인딩
        // 솔트 저장소는 싱글톤이다 — 익명 모드에서 방문마다 그날 솔트를 찾는데,
        // 요청 안에서 인스턴스가 새로 생기면 캐시가 매번 비어 DB 를 다시 읽는다.
        $this->app->bind(AnalyticsActionNameRepositoryInterface::class, AnalyticsActionNameRepository::class);
        $this->app->bind(AnalyticsVisitRepositoryInterface::class, AnalyticsVisitRepository::class);
        $this->app->bind(AnalyticsActionRepositoryInterface::class, AnalyticsActionRepository::class);
        $this->app->bind(AnalyticsConversionRepositoryInterface::class, AnalyticsConversionRepository::class);
        $this->app->bind(AnalyticsBotHitRepositoryInterface::class, AnalyticsBotHitRepository::class);
        $this->app->bind(AnalyticsStatsRepositoryInterface::class, AnalyticsStatsRepository::class);
        $this->app->bind(AnalyticsTableStatsRepositoryInterface::class, AnalyticsTableStatsRepository::class);
        $this->app->bind(AnalyticsQueueStatsRepositoryInterface::class, AnalyticsQueueStatsRepository::class);
        $this->app->bind(AnalyticsArchiveRunRepositoryInterface::class, AnalyticsArchiveRunRepository::class);
        $this->app->bind(AnalyticsCollectFailureRepositoryInterface::class, AnalyticsCollectFailureRepository::class);
        $this->app->singleton(AnalyticsSaltRepositoryInterface::class, AnalyticsSaltRepository::class);

        // 방문자 통계 확장 선언 등록부 — 요청(잡) 수명 동안 한 번만 모은다. 싱글톤으로 두면
        // 큐 워커처럼 오래 사는 프로세스가 확장 활성·비활성 뒤에도 옛 선언을 계속 쓴다.
        $this->app->scoped(AnalyticsGoalRegistryInterface::class, AnalyticsGoalRegistry::class);
        $this->app->scoped(AnalyticsDimensionRegistryInterface::class, AnalyticsDimensionRegistry::class);
        $this->app->bind(AnalyticsConversionRecorderInterface::class, AnalyticsConversionRecorder::class);

        // IdentityVerification Repository 바인딩
        $this->app->bind(IdentityVerificationLogRepositoryInterface::class, IdentityVerificationLogRepository::class);
        $this->app->bind(IdentityPolicyRepositoryInterface::class, IdentityPolicyRepository::class);

        // 항목 집합 엔진 — 정의 저장소는 요청 안에서 항목 목록을 메모하므로 요청 단위(scoped)로 둔다.
        // 등록소도 확장 활성 상태를 반영해야 해서 요청 단위다.
        $this->app->scoped(FieldDefinitionRepositoryInterface::class, FieldDefinitionRepository::class);
        $this->app->bind(FieldValueRepositoryInterface::class, FieldValueRepository::class);
        $this->app->scoped(FieldSetRegistry::class);
        // 활성 템플릿 화면 유무 판정 — 요청(큐 작업) 안에서만 기억한다
        $this->app->scoped(ActiveTemplateRoutes::class);
        $this->app->scoped(FieldTypeRegistry::class);
        $this->app->scoped(FieldRegistry::class);
        // 본인인증 「사용자 지정」 확장 지점 — 활성 확장 선언을 요청 단위로 한 번만 모은다 (7.2.1)
        $this->app->scoped(IdentityCheckpointRegistry::class);

        // 표시 이름 — 종류와 영역 등록소는 확장 활성 상태를, 계산기와 값 메모는 요청 안에서 읽어 둔 값을 가지므로 요청 단위다.
        $this->app->scoped(DisplayNameKindRegistry::class);
        $this->app->scoped(DisplayNameAreaRegistry::class);
        $this->app->scoped(DisplayNameSettings::class);
        $this->app->scoped(DisplayNameFieldValues::class);
        $this->app->scoped(DisplayNameResolver::class);
        $this->app->scoped(MemberNamePresenter::class);
        // 알림의 받는 사람 이름과 회원 항목 변수 — 읽어 둔 값을 가지므로 요청(큐 작업) 단위다.
        $this->app->scoped(RecipientDisplayName::class);
        $this->app->scoped(MemberVariables::class);
        $this->app->scoped(NicknameRequirement::class);

        // IdentityVerification Manager + 기본 MailProvider 등록
        $this->app->singleton(IdentityVerificationManager::class, function ($app) {
            $manager = new IdentityVerificationManager;
            $manager->register($app->make(MailIdentityProvider::class));

            return $manager;
        });

        // 동의 제공자 매니저 — 확장은 `core.consent.registered_providers` 필터로 제공자를 등록한다
        $this->app->scoped(ConsentManager::class);

        // 외부 자격 증명 검증자 레지스트리 — 확장은 `core.auth.registered_credential_verifiers` 필터로 검증자를 등록한다 (7.2.0)
        $this->app->singleton(CredentialVerifierManager::class);

        // 스케줄 보안 유효 정책 해석기 — 저장 검증·실행기·조회 API 가 같은 인스턴스(파일 해석 메모)를 쓴다
        $this->app->singleton(ScheduleSecurityPolicy::class);

        // UniqueIdService 바인딩
        $this->app->singleton(UniqueIdServiceInterface::class, UniqueIdService::class);

        // AttachmentService용 CoreStorageDriver 바인딩 — 코어 첨부는 비공개 원본이라 관리자가 고른
        // 「비공개 첨부 저장소」를 따른다. ATTACHMENT_DISK env 명시가 우선, 「기본」이면 종전 규칙.
        $this->app->when(AttachmentService::class)
            ->needs(StorageInterface::class)
            ->give(function () {
                return new CoreStorageDriver(PrivateAttachmentDisk::forCore());
            });

        // TemplateLayoutAttachmentService용 CoreStorageDriver 바인딩 — 레이아웃 배경 이미지는 공개 화면 자산이라
        // 비공개 첨부 저장소를 따르지 않는다(공개 자산 디스크 → 꺼져 있으면 종전 디스크)
        $this->app->when(TemplateLayoutAttachmentService::class)
            ->needs(StorageInterface::class)
            ->give(function () {
                return new CoreStorageDriver(config('attachment.disk', 'attachments'));
            });

        // 코어 서비스용 CoreCacheDriver 바인딩
        // Phase 7(이관)에서 각 서비스에 CacheInterface DI 추가 시 when() 목록 확대 예정
        $this->app->bind(CacheInterface::class, function () {
            return CacheDriverFactory::core();
        });

        // 확장 선언 미들웨어 self-gate 인덱스 — 요청 내 인덱스 1회 빌드. scoped 라서 인덱스·해석 메모가
        // 요청·큐 잡이 끝나면 버려진다(프로세스 수명이면 워커가 옛 인덱스를 붙잡는다)
        $this->app->scoped(ExtensionMiddlewareRegistryInterface::class, ExtensionMiddlewareRegistry::class);

        // 알림 수신자 권한 판정 (수신자 수만큼 같은 권한을 재조회하지 않도록 요청·잡 수명 메모 → scoped).
        // singleton 이면 큐 워커가 재시작될 때까지 메모가 남아, 권한을 뺏긴 사람도 관리자 링크를 계속
        // 받는다. scoped 는 요청과 큐 잡이 끝날 때마다 비워진다.
        $this->app->scoped(NotificationRecipientCapability::class);
    }

    /**
     * 확장 매니저들을 등록합니다.
     *
     * @return void 반환값 없음
     */
    private function registerExtensionManagers(): void
    {
        // 생명주기 부분 실패 경고 수집기 — 요청·명령 단위로 하나 (결과 warnings·CLI 종료코드 1·관리자 결과 창)
        $this->app->scoped(LifecycleWarnings::class);

        // 선택 연동 역맵 — 목록 행마다 「연동 중인 확장」을 실을 때 켜진 확장 조회를 요청·작업당 한 번으로 줄인다(7.1.4)
        $this->app->scoped(IntegrationReverseIndex::class);

        // 활성·설치 확장 목록 메모 — 부팅 경로가 요청마다 수십 번 읽는 목록을 저장소 조회 한 번으로 줄인다
        $this->app->scoped(ExtensionStatusMemo::class);

        // 플러그인 설정 서비스 — 요청 단위로 하나. 소비자마다 새로 만들면 같은 요청에서 설정 파일을 여러 번 읽고,
        // 한 소비자가 저장한 값을 먼저 읽어 둔 다른 소비자가 모른다. scoped 라 큐 잡마다 새로 읽는다
        $this->app->scoped(PluginSettingsService::class);

        // 확장 매니저 등록 (모듈/플러그인 공통 기능)
        $this->app->singleton(ExtensionManager::class, function ($app) {
            return new ExtensionManager(
                $app->make(ModuleRepositoryInterface::class),
                $app->make(PluginRepositoryInterface::class)
            );
        });

        // 모듈 매니저 등록
        $this->app->singleton(ModuleManager::class, function ($app) {
            return new ModuleManager(
                $app->make(ExtensionManager::class),
                $app->make(ModuleRepositoryInterface::class),
                $app->make(PermissionRepositoryInterface::class),
                $app->make(RoleRepositoryInterface::class),
                $app->make(MenuRepositoryInterface::class),
                $app->make(TemplateRepositoryInterface::class),
                $app->make(PluginRepositoryInterface::class),
                $app->make(LayoutRepositoryInterface::class),
                $app->make(LayoutExtensionService::class),
                $app->make(LayoutRowSynchronizer::class),
                $app->make(LayoutExtensionRepositoryInterface::class)
            );
        });

        // 플러그인 매니저 등록
        $this->app->singleton(PluginManager::class, function ($app) {
            return new PluginManager(
                $app->make(ExtensionManager::class),
                $app->make(PluginRepositoryInterface::class),
                $app->make(PermissionRepositoryInterface::class),
                $app->make(RoleRepositoryInterface::class),
                $app->make(TemplateRepositoryInterface::class),
                $app->make(ModuleRepositoryInterface::class),
                $app->make(LayoutRepositoryInterface::class),
                $app->make(LayoutExtensionService::class),
                $app->make(LayoutRowSynchronizer::class),
                $app->make(LayoutExtensionRepositoryInterface::class)
            );
        });

        // 템플릿 매니저 등록
        $this->app->singleton(TemplateManager::class, function ($app) {
            return new TemplateManager(
                $app->make(ExtensionManager::class),
                $app->make(TemplateRepositoryInterface::class),
                $app->make(LayoutRepositoryInterface::class),
                $app->make(ModuleRepositoryInterface::class),
                $app->make(PluginRepositoryInterface::class),
                $app->make(LayoutExtensionService::class),
                $app->make(LayoutRowSynchronizer::class),
                $app->make(LayoutExtensionRepositoryInterface::class)
            );
        });

        // 템플릿 매니저 인터페이스 바인딩
        $this->app->singleton(TemplateManagerInterface::class, function ($app) {
            return $app->make(TemplateManager::class);
        });

        // 템플릿 서비스도 공유 인스턴스로 등록한다.
        // 미등록 상태에서는 주입 지점마다 새로 만들어지고, 그 생성자가 매번 템플릿
        // 디렉토리를 재스캔했다. 요청 단위 상태는 라우트 병합 열화 플래그 하나뿐이며
        // 그 플래그는 병합 진입 시 재설정되므로 공유해도 안전하다.
        $this->app->singleton(TemplateService::class);

        // 트랜잭션 파일 보상 저널 (StorageTransaction) — 한 요청·잡 안의 트랜잭션 항목을 공유해야 롤백 때 되돌린다
        $this->app->singleton(StorageTransactionJournal::class);

        // 본문 미디어 서빙 라우트 레지스트리 — 확장 어댑터가 부팅 때 서빙 라우트 이름을 등록하고, 미디어 출처 허용 패턴이 이를 읽는다.
        // 등록은 부팅 때 한 번이라 프로세스 수명(singleton)이어야 큐 워커·다음 요청에서도 남는다
        $this->app->singleton(MediaSourceRoutes::class);
    }

    /**
     * 코어 서비스들을 부트스트랩합니다.
     *
     * @return void 반환값 없음
     */
    public function boot(): void
    {
        // 트랜잭션 파일 보상 — 롤백·커밋 이벤트로 저널을 정리한다 (환경 무관, .env 없는 설치 전에도 무해)
        Event::listen(TransactionRolledBack::class, fn (TransactionRolledBack $event) => $this->app->make(StorageTransactionJournal::class)->handleRolledBack($event));
        Event::listen(TransactionCommitted::class, fn (TransactionCommitted $event) => $this->app->make(StorageTransactionJournal::class)->handleCommitted($event));

        // 코어 훅 리스너 자동 발견 및 등록 (환경 무관)
        $this->registerCoreHookListeners();

        // 실행 역할 값은 부팅 때 검증한다(live|stage 외 값이면 예외) — 잘못 적은 값이 조용히 live 로 동작하지 않게
        RuntimeRole::current();

        // 운영 전용 명령(스케줄·큐 워커·재시작 신호·확장 수명주기)을 실행 역할·서버별 스케줄 스위치로 막는다
        if ($this->app->runningInConsole()) {
            Event::listen(CommandStarting::class, [RuntimeRoleCommandGuard::class, 'handle']);

            // root 로 돈 업데이트·설치 계열 명령이 끝나면 설치 트리에 새로 생긴 root 소유 폴더·파일을 상위 폴더 소유·그룹
            // 권한으로 되돌린다 — 업데이트 전 스냅샷에 없던 새 경로가 root 로 남아 웹서버가 못 쓰던 결함(7.2.0 검수)
            Event::listen(CommandStarting::class, [RootOwnedEntryReclaimer::class, 'handleCommandStarting']);
        }

        // 회원 행이 바뀌면 비어 있는 필수 항목 판정 캐시를 버린다 — 회원 서비스를 거치지 않는 저장(외부 인증의 속성 동기화,
        // 건너뛴 표시 변경)도 다음 요청에서 다시 판정되게 한다. 판정 캐시가 회원 저장을 막지 않도록 실패는 삼킨다.
        User::saved(function (User $user): void {
            if (! $user->wasChanged()) {
                return;
            }

            try {
                $this->app->make(RequiredFieldsChecker::class)->forget($user);
            } catch (\Throwable) {
                // 설치 전처럼 항목 정의를 읽을 수 없는 구간 — 캐시가 없으므로 지울 것도 없다
            }
        });

        // 확장이 선언한 예약 커맨드를 실행 방식과 무관하게 등록 (D42)
        $this->registerExtensionScheduleCommands();

        // 시스템 라우트 주입 (프리뷰 등 코어 전역 라우트)
        $this->registerSystemRouteFilters();

        // 썸네일 퍼지 묶음 비우기 시점·생성 제한 (DB 무관)
        $this->bootThumbnailServices();

        // `php artisan about` 에 패키지 무결성 구획 (내장 신뢰 키가 비면 경고) — 값은 about 실행 때만 계산한다
        if ($this->app->runningInConsole()) {
            $this->registerPackageIntegrityAbout();
        }

        // .env 파일이 없으면 스킵 (인스톨러 실행 전)
        if (! File::exists(base_path('.env'))) {
            return;
        }

        // DB 연결 유효성 검증 (최고권한 계정 접속 방지)
        if (! $this->isDatabaseConnectionValid()) {
            Log::error('Database connection invalid: using a privileged database account or missing credentials. Skipping extension loading.');

            return;
        }

        // 확장 파일만 교체했으면(설치 절차 없이) 확장 오토로드 캐시가 낡는다 — 지문이 다르면 Composer 없이 다시 만든다 (7.1.3)
        if (! $this->app->environment('testing')) {
            try {
                $this->app->make(ExtensionManager::class)->healStaleAutoload();
            } catch (\Throwable $e) {
                Log::warning('확장 오토로드 캐시 자기 복구 실패 — 다음 요청이 다시 시도합니다', ['error' => $e->getMessage()]);
            }

            // 설정·라우트 캐시 파일이 없으면(서버 이전·배포 도구가 비움) 운영 중인 사이트의 웹 요청이 응답 뒤에 다시 만든다 (7.1.6)
            try {
                CacheSelfHeal::scheduleMissingConfigAndRouteCaches($this->app);
            } catch (\Throwable $e) {
                Log::warning('설정·라우트 캐시 자기 복구 예약 실패 — 다음 요청이 다시 시도합니다', ['error' => $e->getMessage()]);
            }
        }

        // 콘솔 환경에서는 템플릿 로딩 건너뛰기 (성능 최적화)
        $skipTemplateLoading = $this->app->runningInConsole() &&
                              ! in_array(request()->server('argv')[1] ?? '', ['serve', 'test']);

        // 비호환 확장 자동 비활성화가 종류(모듈·플러그인·템플릿)와 재시도마다 따로 굽기를 합치면 한 요청에서 설정 캐시를
        // 최대 4번, 라우트 캐시를 3번 굽는다 — 굽기마다 일회용 앱이 회수되지 않고 쌓인다. 부팅 구간 전체를 한 범위로
        // 묶어 캐시마다 한 번만 굽는다(연쇄 설치와 같은 장치). 꺼질 확장이 없는 정상 요청은 굽기 요청이 없어 비용 0.
        ConfigCacheHelper::beginDeferral();
        RouteCacheHelper::beginDeferral();
        try {
            // 모듈 로드 및 버전 검증
            $moduleManager = $this->app->make(ModuleManager::class);
            $moduleManager->loadModules();
            $this->validateAndDeactivateIncompatibleExtensions($moduleManager, 'modules');
            // 코어 업그레이드 후 재호환된 모듈 감지 (자동 재활성화 없음, 알림만 저장)
            $this->detectRecoveredExtensions('modules');

            // 모듈 환경설정 로딩 (활성화된 모듈만)
            $this->loadModuleSettingsToConfig($moduleManager);

            // 플러그인 로드 및 버전 검증
            $pluginManager = $this->app->make(PluginManager::class);
            $pluginManager->loadPlugins();
            $this->validateAndDeactivateIncompatibleExtensions($pluginManager, 'plugins');
            $this->detectRecoveredExtensions('plugins');

            // 플러그인 환경설정 로딩 (활성화된 플러그인만)
            $this->loadPluginSettingsToConfig($pluginManager);

            // 확장 드라이버 Config 적용: 유효성 검증 + 폴백 + 훅 발행
            $this->applyExtensionDriverConfigs();

            // 템플릿 로드 (콘솔 환경에서는 조건부 실행)
            if (! $skipTemplateLoading) {
                $templateManager = $this->app->make(TemplateManager::class);
                $templateManager->loadTemplates();
                $this->validateAndDeactivateIncompatibleTemplates($templateManager);
                $this->detectRecoveredExtensions('templates');
            }

            // 종류별 처리에서 의존 확장 때문에 막혔던 비호환 확장을 같은 부팅에서 다시 끈다(공개 #153 — 예: 이커머스와 결제 플러그인이
            // 함께 비호환이면 이커머스는 플러그인을 끈 뒤에야 끌 수 있다). 부팅 순서는 그대로 둔다.
            $this->retryBlockedIncompatibleExtensions();
        } finally {
            RouteCacheHelper::endDeferral();
            ConfigCacheHelper::endDeferral();
        }

        // 동적 훅 리스너 일괄 실행 (registerDynamicHooks 메서드를 가진 리스너)
        $this->registerDeferredDynamicHooks();

        // 활성 모듈/플러그인이 선언한 IDV purpose 를 Manager 레지스트리에 수집
        // (DB 저장 없음 — 런타임 계약)
        $this->collectDeclaredIdentityPurposes($moduleManager, $pluginManager);

        // 모듈/플러그인 로드가 끝나 모듈 IDV 정책이 모두 identity_policies 에 적재된 뒤,
        // hook scope 정책 target 에 enforce 구독을 멱등 (재)바인딩한다.
        // 코어 리스너 자동발견(registerCoreHookListeners, boot 전반부)은 모듈 로드보다 먼저
        // 일어나므로, 모듈 hook target(예: 결제 직전 가드)이 그 시점엔 누락될 수 있다.
        // 이 호출이 누락분을 보충한다(이미 바인딩된 target 은 멱등 스킵 — 이중 enforce 없음).
        EnforceIdentityPolicyListener::syncDynamicHookSubscriptions();
    }

    /**
     * 활성 모듈·플러그인이 `getIdentityPurposes()` 로 선언한 purpose 들을
     * `IdentityVerificationManager` 에 일괄 등록합니다.
     *
     * DB 에 저장되지 않으며, 매 요청 부팅 시 수집됩니다 (코드 계약).
     *
     * @param  ModuleManager  $moduleManager  활성 모듈 관리자
     * @param  PluginManager  $pluginManager  활성 플러그인 관리자
     * @return void 반환값 없음
     */
    private function collectDeclaredIdentityPurposes(ModuleManager $moduleManager, PluginManager $pluginManager): void
    {
        try {
            $manager = $this->app->make(IdentityVerificationManager::class);
        } catch (\Throwable) {
            return;
        }

        // 코어 purpose 메타데이터: config/core.php 가 SSoT
        $corePurposes = config('core.identity_purposes', []);
        if (is_array($corePurposes) && ! empty($corePurposes)) {
            $manager->registerDeclaredPurposes($corePurposes, 'core', 'core');
        }

        foreach ($moduleManager->getActiveModules() as $module) {
            if (method_exists($module, 'getIdentityPurposes')) {
                $purposes = $module->getIdentityPurposes();
                if (is_array($purposes) && ! empty($purposes)) {
                    $manager->registerDeclaredPurposes(
                        $purposes,
                        'module',
                        method_exists($module, 'getIdentifier') ? $module->getIdentifier() : null,
                    );
                }
            }
        }

        foreach ($pluginManager->getActivePlugins() as $plugin) {
            if (method_exists($plugin, 'getIdentityPurposes')) {
                $purposes = $plugin->getIdentityPurposes();
                if (is_array($purposes) && ! empty($purposes)) {
                    $manager->registerDeclaredPurposes(
                        $purposes,
                        'plugin',
                        method_exists($plugin, 'getIdentifier') ? $plugin->getIdentifier() : null,
                    );
                }
            }
        }
    }

    /**
     * 데이터베이스 연결이 유효한지 검증합니다.
     *
     * DB 최고권한 계정으로 접속하거나 사용자명이 비어 있는 경우를 감지하여
     * 잘못된 설정으로 인한 접속 오류를 방지합니다.
     * 계정 판정은 `PrivilegedDatabaseAccounts` 가 SSoT 입니다.
     *
     * @return bool 연결이 유효하면 true
     */
    protected function isDatabaseConnectionValid(): bool
    {
        try {
            // read/write 분리 설정의 우선순위 규칙까지 PrivilegedDatabaseAccounts 가 소유한다.
            // 호출처마다 규칙이 달라지면 같은 설정에 서로 다른 판정이 나온다.
            $username = PrivilegedDatabaseAccounts::resolveUsername(DB::connection()->getConfig());

            return PrivilegedDatabaseAccounts::isUsable($username);
        } catch (\Throwable $e) {
            Log::error('Database configuration check failed: '.$e->getMessage());

            return false;
        }
    }

    /**
     * 호환되지 않는 확장(모듈/플러그인)을 자동 비활성화합니다.
     *
     * 판정·비활성화·결과 처리는 `IncompatibleExtensionDeactivator` 가 소유한다(공개 #145 — 디스크보다 낮은 현재 버전 안전망,
     * 끄지 못한 확장의 알림 제외, 캐시 재생성 묶기). 이 메서드는 업데이트 트리 가드 뒤 위임만 한다.
     *
     * @param  ModuleManager|PluginManager  $manager  확장 매니저
     * @param  string  $type  확장 타입 (modules, plugins)
     * @return void 반환값 없음
     */
    protected function validateAndDeactivateIncompatibleExtensions($manager, string $type): void
    {
        // 코어 업데이트 진행 중에는 자동 비활성화 스킵.
        //
        // 업데이트는 다음 순서로 진행된다:
        //   1. 코어 파일 교체 (디스크)
        //   2. 업그레이드 스텝 실행 (spawn 프로세스)
        //   3. 번들 확장 일괄 업데이트 (spawn 내부, 파일 교체 + DB sync)
        //   4. .env APP_VERSION 갱신
        //
        // 3단계 동안 spawn 프로세스가 부팅될 때, 코어는 이미 신버전이지만 확장의 manifest 는
        // 아직 구버전이거나 그 반대. 버전 기반 호환성 판정을 수행하면 일시적 불일치로 전 확장이
        // 자동 비활성화되며, updateModule 이 `previousStatus` 를 잘못 캡처해 영구 비활성 상태로
        // 복원된다. 업데이트 중에는 판정 자체가 의미 없으므로 전면 skip 한다.
        //
        // `G7_UPDATE_IN_PROGRESS` 는 CoreUpdateCommand 가 시작 시 설정하고 spawn 의 `$env` 로
        // 전파된다. 업데이트가 종료되면 부모 프로세스 종료와 함께 env 도 소멸.
        if (self::isCoreUpdateInProgress()) {
            return;
        }

        $this->incompatibleExtensionDeactivator()->deactivateIncompatibleExtensions($manager, $type);
    }

    /**
     * 의존 확장 때문에 막혔던 비호환 확장을 같은 부팅에서 다시 끕니다 — 업데이트 진행 중에는 건너뛴다(판정과 같은 정책).
     *
     * @return void 반환값 없음
     */
    protected function retryBlockedIncompatibleExtensions(): void
    {
        if (self::isCoreUpdateInProgress()) {
            return;
        }

        $this->incompatibleExtensionDeactivator()->retryBlocked();
    }

    /**
     * 이번 부팅에서 쓸 자동 비활성화 서비스를 반환합니다 (모듈·플러그인·템플릿이 같은 인스턴스를 써 안전망 경고가 한 번만 남는다).
     *
     * @return IncompatibleExtensionDeactivator 자동 비활성화 서비스
     */
    protected function incompatibleExtensionDeactivator(): IncompatibleExtensionDeactivator
    {
        return $this->incompatibleExtensionDeactivator ??= $this->app->make(IncompatibleExtensionDeactivator::class);
    }

    /**
     * 코어 업그레이드 후 재호환된 자동 비활성화 확장을 감지합니다.
     *
     * 자동 재활성화는 수행하지 않습니다 — 사용자 명시적 복구 (recover 엔드포인트) 만 허용.
     * 결과는 `ext.recovery_check.{type}.{coreVersion}` 캐시에 저장되어
     * `ExtensionCompatibilityAlertListener` 가 대시보드 알림으로 표시합니다.
     *
     * @param  string  $type  확장 타입 (modules|plugins|templates)
     * @return void 반환값 없음
     */
    protected function detectRecoveredExtensions(string $type): void
    {
        // 코어 업데이트 진행 중에는 스킵 (validateAndDeactivate 와 동일 정책)
        if (self::isCoreUpdateInProgress()) {
            return;
        }

        $cache = $this->app->make(CacheInterface::class);
        $cacheKey = ExtensionCompatibilityAlertListener::RECOVERY_CACHE_PREFIX
            .$type.'.'.CoreVersionChecker::getCoreVersion();

        // 이미 감지된 결과가 있으면 재계산 스킵 (TTL 1시간 + 코어 버전 변경 시 키 자체가 바뀜)
        if ($cache->has($cacheKey)) {
            return;
        }

        $repo = match ($type) {
            'modules' => $this->app->make(ModuleRepositoryInterface::class),
            'plugins' => $this->app->make(PluginRepositoryInterface::class),
            'templates' => $this->app->make(TemplateRepositoryInterface::class),
            default => null,
        };

        if (! $repo) {
            return;
        }

        $recovered = [];
        foreach ($repo->findAutoDeactivated() as $record) {
            $required = $record->incompatible_required_version;
            if ($required && CoreVersionChecker::isCompatible($required)) {
                $recovered[] = [
                    'identifier' => $record->identifier,
                    'previously_required' => $required,
                    'deactivated_at' => $record->deactivated_at,
                ];
            }
        }

        $cache->put($cacheKey, $recovered, CoreVersionChecker::getCacheTtl());
    }

    /**
     * 현재 프로세스가 코어 업데이트 중인지 판정합니다.
     *
     * 판정은 `App\Support\CoreUpdateContext::isInProgress()` 가 단독으로 소유한다 — 같은
     * 플래그가 확장 자동 비활성화 스킵 · 코어 버전의 env 우선 판독 · `bootstrap/app.php` 의
     * 패키지 매니페스트 자가 치유를 함께 게이트하므로, 판정이 갈라지면 한 경로만 조용히
     * 다르게 동작한다. 이 메서드는 기존 호출처(각 Manager)를 위한 위임으로 남는다.
     *
     * @return bool 업데이트 트리 안이면 true (version-based 자동 비활성화 스킵)
     */
    public static function isCoreUpdateInProgress(): bool
    {
        return CoreUpdateContext::isInProgress();
    }

    /**
     * 호환되지 않는 템플릿을 자동 비활성화합니다.
     *
     * 판정·비활성화·결과 처리는 `IncompatibleExtensionDeactivator` 가 소유한다. 이 메서드는 업데이트 트리 가드 뒤 위임만 한다.
     *
     * @param  TemplateManager  $templateManager  템플릿 매니저
     * @return void 반환값 없음
     */
    protected function validateAndDeactivateIncompatibleTemplates(TemplateManager $templateManager): void
    {
        // 업데이트 중 자동 비활성화 스킵 (validateAndDeactivateIncompatibleExtensions 와 동일 사유)
        if (self::isCoreUpdateInProgress()) {
            return;
        }

        $this->incompatibleExtensionDeactivator()->deactivateIncompatibleTemplates($templateManager);
    }

    /**
     * 활성화된 모듈의 환경설정을 Config에 로드합니다.
     *
     * ModuleSettingsInterface를 구현한 서비스가 바인딩된 모듈의 경우
     * getAllSettings()를 호출하여 g7_settings.modules.{identifier}에 저장합니다.
     *
     * @param  ModuleManager  $moduleManager  모듈 매니저
     * @return void 반환값 없음
     */
    protected function loadModuleSettingsToConfig(ModuleManager $moduleManager): void
    {
        // 미러 채움 로직은 ExtensionSettingsMirror 가 단일 소유한다 (공개이슈 #109).
        app(ExtensionSettingsMirror::class)->refreshAllModules();
    }

    /**
     * 활성화된 플러그인의 환경설정을 Config에 로드합니다.
     *
     * storage/app/plugins/{identifier}/settings/setting.json 파일을 읽어
     * g7_settings.plugins.{identifier}에 저장합니다.
     *
     * @param  PluginManager  $pluginManager  플러그인 매니저
     * @return void 반환값 없음
     */
    protected function loadPluginSettingsToConfig(PluginManager $pluginManager): void
    {
        // 종전에는 setting.json 을 raw 로 읽어 defaults 병합·정규화가 빠지고 암호문이 그대로
        // 실렸다 — 값의 형태가 전용 게터와 달랐다. 이제 미러 소유자에 위임한다 (공개이슈 #109).
        app(ExtensionSettingsMirror::class)->refreshAllPlugins();
    }

    /**
     * 확장 드라이버 Config을 적용합니다.
     *
     * 플러그인이 필터 훅으로 등록한 드라이버의 유효성을 검증하고,
     * 사용 가능하면 액션 훅을 발행하여 Config을 적용합니다.
     * 사용 불가능하면 기본 드라이버로 안전하게 폴백합니다.
     *
     * SettingsServiceProvider::register()에서 코어 드라이버 Config은 이미 적용된 상태이므로,
     * 여기서는 플러그인 드라이버만 처리합니다.
     *
     * @return void 반환값 없음
     */
    protected function applyExtensionDriverConfigs(): void
    {
        try {
            $driverRegistry = $this->app->make(DriverRegistryService::class);
            // 코어 설정 저장소 싱글톤이 같은 구현이면 그것을 쓴다 — 새로 만들면 설정 파일을 다시 읽는다.
            // 구현 클래스를 직접 바인딩해 둔 경우(교체·시험)는 그 바인딩을 따른다.
            $configRepository = $this->app->bound(JsonConfigRepository::class)
                ? $this->app->make(JsonConfigRepository::class)
                : $this->app->make(ConfigRepositoryInterface::class);
            if (! $configRepository instanceof JsonConfigRepository) {
                $configRepository = $this->app->make(JsonConfigRepository::class);
            }

            foreach ($driverRegistry->getCategories() as $category) {
                $settingsKey = $driverRegistry->getSettingsKey($category);

                if ($settingsKey === null) {
                    continue;
                }

                $settings = $configRepository->getCategory($settingsKey['category']);
                $selectedDriver = $settings[$settingsKey['key']] ?? '';

                if (empty($selectedDriver)) {
                    continue;
                }

                // 코어 드라이버는 SettingsServiceProvider::register()에서 이미 적용됨
                if ($driverRegistry->isCoreDriver($category, $selectedDriver)) {
                    continue;
                }

                $available = $driverRegistry->isDriverAvailable($category, $selectedDriver);

                // 디스크 카테고리는 쓰는 시점에 해석한다 — 플러그인 디스크는 booted 에서 정의돼 지금은 카탈로그에 없을 수 있다.
                // 여기서 기본값으로 덮으면 저장된 선택이 모든 요청에서 사라진다. 고아 디스크는 해석기가 거른다.
                if (! $available && $driverRegistry->isRuntimeResolved($category)) {
                    continue;
                }

                // 플러그인 드라이버: 사용 가능 여부 확인
                if ($available) {
                    // 플러그인이 Config을 직접 적용하도록 액션 훅 발행. 리스너 단위로 격리한다 — 플러그인 하나가 던져도
                    // 그 분류의 다른 플러그인과 남은 분류의 적용은 이어진다(공개 #170). 실패는 HookManager 가 훅·확장
                    // 식별자와 함께 경고로 남긴다. 바깥 try 는 남긴다: 레지스트리·설정 저장소 실패는 통째로 건너뛴다.
                    HookManager::doActionIsolated(
                        'core.settings.apply_driver_config',
                        [$category, $selectedDriver, $settings]
                    );
                } else {
                    // 플러그인 드라이버가 사용 불가 → 기본 드라이버로 폴백
                    $defaultDriver = $driverRegistry->getDefaultDriver($category);
                    $configKey = $driverRegistry->getConfigKey($category);

                    if ($configKey && $defaultDriver) {
                        // log 카테고리의 적용 키(stack.channels)는 배열형 — 형태 변환은 레지스트리가 담당
                        Config::set($configKey, $driverRegistry->getConfigValueForDriver($category, $defaultDriver));
                    }

                    Log::warning("플러그인 드라이버 '{$selectedDriver}'가 '{$category}' 카테고리에서 사용 불가능합니다. 기본 드라이버 '{$defaultDriver}'로 폴백합니다.");
                }
            }
        } catch (\Throwable $e) {
            Log::warning('확장 드라이버 Config 적용 실패', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    // registerActivityLogManager() 제거됨 — Monolog 채널(config/logging.php 'activity')로 대체

    /**
     * 확장이 선언한 예약 커맨드를 Artisan 부팅 시점에 등록합니다.
     *
     * 확장은 관례대로 `runningInConsole()` 안에서만 자기 커맨드를 등록하는데(Laravel 표준),
     * 무CLI 호스팅의 웹 크론은 웹 요청 안에서 `Artisan::call()` 로 실행하므로 그 조건이 거짓이라
     * 커맨드가 등록되지 않고 예약 작업이 매번 「그런 커맨드가 없다」로 실패한다
     * (G8 실측 2026-09-02 · 계획서 §9.11.3 F4 · D42). 확장 소스는 고치지 않고 코어가 보장한다 —
     * 그 게이트는 Laravel 관례라 제3자 확장은 관례대로 쓸 것이기 때문이다.
     *
     * 등록 범위는 확장이 `getSchedules()` 로 **선언한 것뿐**이다.
     *
     * 웹 요청 비용은 없다 — `Artisan::starting()` 은 콜백만 담아 두고, 그 콜백은 콘솔 커널이
     * 실제로 뜰 때(= `Artisan::call` 또는 CLI)만 실행된다.
     *
     * @return void 반환값 없음
     */
    private function registerExtensionScheduleCommands(): void
    {
        ArtisanApplication::starting(function ($artisan): void {
            foreach ($this->resolveExtensionScheduleCommandClasses() as $class) {
                try {
                    // 한 건씩 등록한다. `resolveCommands()` 로 묶어 넘기면 커맨드 하나가
                    // 생성에 실패할 때 **Artisan 부팅 전체가 죽는다** — 확장의 바인딩이
                    // 갖춰지지 않은 환경(부분 부팅·깨진 확장)에서 그 확장 하나 때문에
                    // 모든 커맨드가 사라지는 것은 지금 고치는 결함보다 나쁘다.
                    $artisan->resolve($class);
                } catch (\Throwable $e) {
                    Log::warning('확장 예약 커맨드를 등록하지 못했습니다 — 해당 커맨드만 제외', [
                        'command_class' => $class,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        });
    }

    /**
     * 등록할 예약 커맨드 클래스 목록을 해석합니다.
     *
     * 캐시(bootstrap/cache/extension-schedule-commands.php)가 있으면 그것을 쓰고, 없으면
     * 활성 확장에서 라이브로 해석한다(훅 캐시와 같은 폴백 규약).
     *
     * @return array<int, class-string> 등록할 커맨드 클래스 목록
     */
    private function resolveExtensionScheduleCommandClasses(): array
    {
        $classes = [];

        try {
            $manager = $this->app->make(ScheduleCommandCacheManager::class);
            $cache = $manager->read();

            if ($cache === null && File::exists(base_path('.env'))) {
                $cache = $manager->resolveLive(
                    $this->app->make(ModuleManager::class),
                    $this->app->make(PluginManager::class)
                );
            }

            $classes = $cache === null ? [] : array_values($cache['commands']);
        } catch (\Throwable $e) {
            // 등록 실패가 요청을 죽이면 안 된다 — 예약 작업만 종전처럼 실패한다.
            Log::warning('확장 예약 커맨드 등록 실패', ['error' => $e->getMessage()]);
        }

        // Sanctum 은 확장이 아니라 외부 라이브러리라 위 경로에 잡히지 않는다. 코어가
        // `routes/console.php` 에서 `sanctum:prune-expired` 를 예약하므로 그 커맨드의
        // 등록도 코어가 진다 — 벤더 소스는 고칠 수 없다.
        if (class_exists(PruneExpired::class)) {
            $classes[] = PruneExpired::class;
        }

        return $classes;
    }

    /**
     * 코어 훅 리스너를 일괄 등록합니다.
     *
     * 캐시(bootstrap/cache/hooks.php)가 있으면 스캔 없이 등록하고, 없으면 디렉터리를 훑는다.
     *
     * @return void 반환값 없음
     */
    private function registerCoreHookListeners(): void
    {
        // 캐시 우선: bootstrap/cache/hooks.php 가 있으면 스캔·리플렉션 없이 등록.
        // 테스트 환경은 매 setUp 스캔이 정확·격리 우선이므로 캐시 미사용(항상 스캔).
        if (! $this->app->environment('testing') && $this->registerCoreHookListenersFromCache()) {
            return;
        }

        $listenersPath = app_path('Listeners');

        if (! is_dir($listenersPath)) {
            return;
        }

        // 재귀적으로 모든 PHP 파일 스캔
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($listenersPath, \RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            // 파일 경로에서 클래스명 추출
            $relativePath = str_replace($listenersPath.DIRECTORY_SEPARATOR, '', $file->getPathname());
            $relativePath = str_replace('.php', '', $relativePath);
            $relativePath = str_replace(DIRECTORY_SEPARATOR, '\\', $relativePath);
            $listenerClass = 'App\\Listeners\\'.$relativePath;

            // 클래스 존재 여부 확인
            if (! class_exists($listenerClass)) {
                Log::warning("코어 훅 리스너 클래스를 찾을 수 없습니다: {$listenerClass}");

                continue;
            }

            // HookListenerInterface 구현 여부 확인
            if (! in_array(HookListenerInterface::class, class_implements($listenerClass))) {
                continue;
            }

            $this->registerCoreHookListener($listenerClass);
        }
    }

    /**
     * 훅 캐시에서 코어 리스너를 등록합니다.
     *
     * 캐시 파일(bootstrap/cache/hooks.php)이 존재하면 디렉토리 스캔·class_implements
     * 리플렉션·getSubscribedHooks() 클래스 로딩 없이 사전 계산 매핑으로 등록한다.
     * 동적 훅(registerDynamicHooks) 보유 리스너는 스캔 경로와 동일하게 boot 후반부 실행을 위해 지연 목록에 담는다.
     *
     * @return bool 캐시로 등록했으면 true, 캐시 부재/손상 시 false (스캔 폴백)
     */
    private function registerCoreHookListenersFromCache(): bool
    {
        $cache = $this->app->make(HookCacheManager::class)->read();

        if ($cache === null) {
            return false;
        }

        foreach ($cache['core'] as $entry) {
            try {
                HookListenerRegistrar::registerFromCache($entry['listener'], $entry['hooks'], 'core');

                if (! empty($entry['dynamic'])) {
                    $this->deferredDynamicListeners[] = $entry['listener'];
                }
            } catch (\Throwable $e) {
                Log::error('코어 훅 리스너 캐시 등록 중 오류 발생', [
                    'listener' => $entry['listener'] ?? null,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return true;
    }

    /**
     * 단일 코어 리스너를 HookManager에 등록합니다.
     *
     * @param  string  $listenerClass  리스너 클래스명
     * @return void 반환값 없음
     */
    private function registerCoreHookListener(string $listenerClass): void
    {
        try {
            HookListenerRegistrar::register($listenerClass, 'core');

            // registerDynamicHooks() 메서드를 가진 리스너는 boot 후반부에서 실행
            if (method_exists($listenerClass, 'registerDynamicHooks')) {
                $this->deferredDynamicListeners[] = $listenerClass;
            }
        } catch (\Exception $e) {
            Log::error('코어 훅 리스너 등록 중 오류 발생', [
                'listener' => $listenerClass,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }

    /**
     * registerDynamicHooks() 메서드를 가진 리스너들의 동적 훅을 일괄 등록합니다.
     *
     * DB 접근이 필요하므로 boot() 후반부(DB 유효성 검증 후)에서 호출됩니다.
     *
     * @return void 반환값 없음
     */
    private function registerDeferredDynamicHooks(): void
    {
        foreach ($this->deferredDynamicListeners as $listenerClass) {
            try {
                $listener = app($listenerClass);
                $listener->registerDynamicHooks();

                // 등록 성공은 로그로 남기지 않는다 — 요청마다 부팅되는 경로다. 실패만 아래에 남긴다.
            } catch (\Throwable $e) {
                Log::warning('동적 훅 리스너 등록 실패', [
                    'listener' => $listenerClass,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * 시스템 전역 라우트를 주입하는 필터를 등록합니다.
     *
     * core.routes.filter_merged 필터를 통해 프리뷰 등 코어 시스템 라우트를
     * 모든 템플릿의 routes.json 응답에 자동 주입합니다.
     *
     * @return void 반환값 없음
     */
    private function registerSystemRouteFilters(): void
    {
        HookManager::addFilter('core.routes.filter_merged', function (array $routes, string $templateType, string $identifier) {
            $basePath = $templateType === 'admin' ? '*/admin' : '*';

            $routes[] = [
                'path' => "{$basePath}/preview/:token",
                'layout' => '__preview__',
                'auth_required' => false,
                'meta' => [
                    'title' => 'Preview',
                    'is_system_route' => true,
                ],
            ];

            return $routes;
        }, 100);
    }
}
