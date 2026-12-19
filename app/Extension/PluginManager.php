<?php

namespace App\Extension;

use App\Contracts\Extension\HookListenerInterface;
use App\Contracts\Extension\PluginInterface;
use App\Contracts\Extension\PluginManagerInterface;
use App\Contracts\Extension\UpgradeStepInterface;
use App\Contracts\Repositories\LayoutExtensionRepositoryInterface;
use App\Contracts\Repositories\LayoutRepositoryInterface;
use App\Contracts\Repositories\MenuRepositoryInterface;
use App\Contracts\Repositories\ModuleRepositoryInterface;
use App\Contracts\Repositories\PermissionRepositoryInterface;
use App\Contracts\Repositories\PluginRepositoryInterface;
use App\Contracts\Repositories\RoleRepositoryInterface;
use App\Contracts\Repositories\TemplateRepositoryInterface;
use App\Enums\DeactivationReason;
use App\Enums\ExtensionOwnerType;
use App\Enums\ExtensionStatus;
use App\Enums\LayoutSourceType;
use App\Enums\LayoutSyncMode;
use App\Enums\PermissionType;
use App\Exceptions\ExtensionOperationInProgressException;
use App\Exceptions\ExtensionUpdateFailedException;
use App\Exceptions\PackageIntegrityException;
use App\Extension\Concerns\ChecksDependencyVersions;
use App\Extension\Concerns\ResolvesExtensionIcons;
use App\Extension\Concerns\ResolvesExtensionSharedRecords;
use App\Extension\Concerns\ResolvesUpdateCoreCompatibility;
use App\Extension\Concerns\TracksGithubVersionCheckError;
use App\Extension\Exceptions\ExtensionSeederFailedException;
use App\Extension\Helpers\DeclaredExtensionKeys;
use App\Extension\Helpers\DependencyEnricher;
use App\Extension\Helpers\DependencyVersionWarnings;
use App\Extension\Helpers\ExtensionBackupHelper;
use App\Extension\Helpers\ExtensionEntrySource;
use App\Extension\Helpers\ExtensionInstallRollbackHelper;
use App\Extension\Helpers\ExtensionMenuSyncHelper;
use App\Extension\Helpers\ExtensionOperationLock;
use App\Extension\Helpers\ExtensionPendingHelper;
use App\Extension\Helpers\ExtensionProviderRegistrar;
use App\Extension\Helpers\ExtensionRoleSyncHelper;
use App\Extension\Helpers\ExtensionRollbackCacheRepair;
use App\Extension\Helpers\ExtensionScheduleSyncHelper;
use App\Extension\Helpers\ExtensionStatusGuard;
use App\Extension\Helpers\ExtensionUpdateJournal;
use App\Extension\Helpers\ExtensionUpgradeGuardHelper;
use App\Extension\Helpers\FieldDefinitionSyncHelper;
use App\Extension\Helpers\FilePermissionHelper;
use App\Extension\Helpers\GithubHelper;
use App\Extension\Helpers\IdentityMessageDeclarationConverter;
use App\Extension\Helpers\IdentityPolicySyncHelper;
use App\Extension\Helpers\IntegrationNotices;
use App\Extension\Helpers\NotificationSyncHelper;
use App\Extension\Helpers\StuckUpdateRecovery;
use App\Extension\Integrity\ExtensionIntegrityRecorder;
use App\Extension\Integrity\PackageIntegrityOptions;
use App\Extension\Integrity\PackageVerification;
use App\Extension\Layout\BundledLayoutSourceAutoSwitch;
use App\Extension\Layout\DTO\LayoutSyncEntry;
use App\Extension\Layout\LayoutCompileScope;
use App\Extension\Layout\LayoutRowSynchronizer;
use App\Extension\Layout\LayoutSyncOptions;
use App\Extension\Layout\LayoutSyncReport;
use App\Extension\Settings\ExtensionSettingsDeclaration;
use App\Extension\Settings\ExtensionSettingsSynchronizer;
use App\Extension\Support\ComputedSettingKeys;
use App\Extension\Support\ExtensionRemoteStorageCleanup;
use App\Extension\Support\LifecycleWarnings;
use App\Extension\Support\PendingBundledExtensionClass;
use App\Extension\Support\StatusRestore;
use App\Extension\Support\UnusableUpgradeStep;
use App\Extension\Testing\ExtensionTestAllowlist;
use App\Extension\Traits\CollectsFragmentSources;
use App\Extension\Update\ExtensionUpdatePreviewStore;
use App\Extension\Upgrade\UpgradeStepRunLedger;
use App\Extension\Vendor\Exceptions\VendorInstallException;
use App\Extension\Vendor\VendorInstallContext;
use App\Extension\Vendor\VendorInstallResult;
use App\Extension\Vendor\VendorMode;
use App\Extension\Vendor\VendorResolver;
use App\Fields\FieldSet;
use App\Fields\FieldSetRegistry;
use App\Listeners\SeoExtensionCacheListener;
use App\Models\IdentityPolicy;
use App\Models\Module;
use App\Models\Plugin;
use App\Models\Schedule;
use App\Models\Template;
use App\Providers\CoreServiceProvider;
use App\Services\DriverRegistryService;
use App\Services\Layout\LayoutDeletionService;
use App\Services\LayoutExtensionService;
use App\Services\PluginSettingsService;
use App\Support\AssetUrl;
use App\Support\DiskSpace\DiskSpaceGuard;
use App\Support\ExtensionStoragePath;
use App\Support\LocalizedValue;
use App\Support\PhpBinaryResolver;
use App\Support\PublicApiManifest;
use App\Support\RouteCacheHelper;
use App\Support\RuntimeRole;
use App\Thumbnails\ThumbnailStore;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class PluginManager implements PluginManagerInterface
{
    use ChecksDependencyVersions;
    use ResolvesExtensionIcons;
    use ResolvesExtensionSharedRecords;
    use ResolvesUpdateCoreCompatibility;
    use TracksGithubVersionCheckError;
    use Traits\CachesPluginStatus;
    use Traits\ClearsTemplateCaches;
    use Traits\ComputesLayoutContentHash;
    use Traits\InspectsUninstallData;
    use Traits\InvalidatesLayoutCache;
    use Traits\RefreshesLayoutExtensions;
    use Traits\ReloadsChangedExtensionClass;
    use Traits\SynchronizesLayoutRows;
    use Traits\ValidatesLayoutFiles;
    use Traits\ValidatesSeoVariables;
    use Traits\ValidatesStateContracts;
    use Traits\ValidatesTranslationPath;

    /**
     * 아이콘 해석기에 넘길 확장 유형을 반환합니다.
     *
     * @return string 확장 유형 ('plugin')
     */
    protected function extensionIconType(): string
    {
        return 'plugin';
    }

    /** @var int install 프로그레스바 단계 수 */
    public const INSTALL_STEPS = 8;

    /** @var int update 프로그레스바 단계 수 */
    public const UPDATE_STEPS = 11;

    /** @var int uninstall 프로그레스바 단계 수 */
    public const UNINSTALL_STEPS = 5;

    protected array $plugins = [];

    protected string $pluginsPath;

    /**
     * _pending 디렉토리의 플러그인 메타데이터 (identifier => metadata)
     */
    protected array $pendingPlugins = [];

    /**
     * _bundled 디렉토리의 플러그인 메타데이터 (identifier => metadata)
     */
    protected array $bundledPlugins = [];

    /**
     * _pending / _bundled 메타를 이번 로드 주기에 읽었는지 — 처음 읽힐 때까지 미룬다
     */
    protected bool $pendingAndBundledLoaded = false;

    protected string $pendingPluginsPath;

    protected string $bundledPluginsPath;

    /**
     * @param  ExtensionManager  $extensionManager  설치·활성 상태 등 확장 공통 관리
     * @param  PluginRepositoryInterface  $pluginRepository  플러그인 행 조회·저장
     * @param  PermissionRepositoryInterface  $permissionRepository  권한 행 조회·저장 (설치 시 권한 동기화)
     * @param  RoleRepositoryInterface  $roleRepository  역할 행 조회·저장 (설치 시 역할 동기화)
     * @param  TemplateRepositoryInterface  $templateRepository  템플릿 행 조회·저장
     * @param  ModuleRepositoryInterface  $moduleRepository  모듈 행 조회·저장
     * @param  LayoutRepositoryInterface  $layoutRepository  레이아웃 행 조회·저장
     * @param  LayoutExtensionService  $layoutExtensionService  확장 조각 등록·해제 (설치·제거에 동반)
     * @param  LayoutRowSynchronizer  $layoutRowSynchronizer  레이아웃·확장 조각 행 동기화기 (3자 병합·기준 보관)
     * @param  LayoutExtensionRepositoryInterface  $layoutExtensionRepository  확장 조각 행 조회 (수정한 레이아웃 목록)
     * @param  ExtensionRoleSyncHelper  $roleSyncHelper  선언된 역할·권한을 DB 에 반영
     */
    public function __construct(
        protected ExtensionManager $extensionManager,
        protected PluginRepositoryInterface $pluginRepository,
        protected PermissionRepositoryInterface $permissionRepository,
        protected RoleRepositoryInterface $roleRepository,
        protected TemplateRepositoryInterface $templateRepository,
        protected ModuleRepositoryInterface $moduleRepository,
        protected LayoutRepositoryInterface $layoutRepository,
        protected LayoutExtensionService $layoutExtensionService,
        protected LayoutRowSynchronizer $layoutRowSynchronizer,
        protected LayoutExtensionRepositoryInterface $layoutExtensionRepository,
        protected ?ExtensionRoleSyncHelper $roleSyncHelper = null
    ) {
        $this->pluginsPath = base_path('plugins');
        $this->pendingPluginsPath = $this->pluginsPath.DIRECTORY_SEPARATOR.'_pending';
        $this->bundledPluginsPath = $this->pluginsPath.DIRECTORY_SEPARATOR.'_bundled';
    }

    /**
     * ExtensionRoleSyncHelper 인스턴스를 반환합니다.
     *
     * @return ExtensionRoleSyncHelper 역할/권한 동기화 헬퍼
     */
    protected function getRoleSyncHelper(): ExtensionRoleSyncHelper
    {
        if ($this->roleSyncHelper === null) {
            $this->roleSyncHelper = app(ExtensionRoleSyncHelper::class);
        }

        return $this->roleSyncHelper;
    }

    /**
     * 모든 플러그인을 로드하고 초기화합니다.
     *
     * @return void 반환값 없음
     */
    public function loadPlugins(): void
    {
        if (! File::exists($this->pluginsPath)) {
            return;
        }

        $directories = File::directories($this->pluginsPath);

        foreach ($directories as $directory) {
            $pluginName = basename($directory);

            // _bundled, _pending 등 내부 디렉토리 건너뛰기
            if (str_starts_with($pluginName, '_')) {
                continue;
            }

            $pluginFile = $directory.'/plugin.php';
            $pluginJson = $directory.'/plugin.json';

            // 무결성 검사: 활성 디렉토리는 있으나 manifest 누락 감지
            if (! File::exists($pluginFile) || ! File::exists($pluginJson)) {
                Log::warning('플러그인 활성 디렉토리가 불완전합니다 (manifest 누락)', [
                    'plugin' => $pluginName,
                    'directory' => $directory,
                    'plugin_php' => File::exists($pluginFile),
                    'plugin_json' => File::exists($pluginJson),
                    'hint' => __('extensions.incomplete_directory_recovery_hint', ['command' => PhpBinaryResolver::artisanCommand("plugin:install {$pluginName} --force")]),
                ]);
            }

            if (File::exists($pluginFile)) {
                // vendor-plugin 형식을 네임스페이스로 변환
                $namespace = $this->convertDirectoryToNamespace($pluginName);
                $pluginClass = "Plugins\\{$namespace}\\Plugin";

                // 클래스가 아직 로드되지 않은 경우에만 require
                // (_bundled에서 이미 로드된 경우 중복 선언 방지)
                if (! class_exists($pluginClass, false)) {
                    // 오토로드 캐시에 없는 폴더(고아 사본)는 자기 PSR-4 를 먼저 등록한다 — 진입 클래스가 자기 소스를 상속하면 부팅이 죽는다 (공개 #159)
                    ExtensionManager::registerAutoloadIfMissing($directory, 'plugins:'.$pluginName);
                    $hashBeforeLoad = md5_file($pluginFile) ?: null;
                    require_once $pluginFile;
                    $this->rememberLoadedExtensionClassFile($pluginClass, $pluginFile, $hashBeforeLoad);
                }

                if (class_exists($pluginClass)) {
                    // 같은 프로세스에서 진입 파일이 바뀌었으면(업데이트 직후) 새 정의로 만든다 — 구버전 인스턴스의
                    // getHookListeners() 로 훅 캐시를 구우면 새 리스너가 빠진다(mem:hook-cache-misses-last-updated-extension).
                    $plugin = $this->instantiateCurrentExtensionClass(
                        $pluginClass,
                        $pluginFile,
                        fn () => $this->evalFreshPlugin($pluginFile, $pluginClass, $directory)
                    );
                    if ($plugin instanceof PluginInterface) {
                        $this->plugins[$pluginName] = $plugin;

                        // 플러그인 config 파일 로드
                        $this->loadPluginConfig($plugin);

                        // 훅 리스너 자동 등록
                        $this->registerPluginHookListeners($plugin);
                    }
                } else {
                    // 진입 파일은 있는데 클래스가 없다(네임스페이스 오타 등) — 조용히 빠지지 않게 경고 (7.1.3)
                    Log::warning('plugin.php 는 있지만 플러그인 클래스를 찾을 수 없어 로드하지 않았습니다', [
                        'plugin' => $pluginName,
                        'expected_class' => $pluginClass,
                    ]);
                }
            }
        }

        // _pending / _bundled 메타는 관리 목록·업데이트 확인처럼 실제로 쓰는 곳이 처음 읽을 때 로드한다 — 부팅마다
        // 미설치 번들 매니페스트까지 읽지 않게. 다시 load 하면 지연 상태를 처음으로 돌린다.
        $this->pendingPlugins = [];
        $this->bundledPlugins = [];
        $this->pendingAndBundledLoaded = false;
    }

    /**
     * _pending 디렉토리의 플러그인 메타데이터를 로드합니다.
     *
     * 클래스 로드 없이 plugin.json 메타데이터만 읽어 저장합니다.
     * 이미 활성 디렉토리에 로드된 플러그인은 제외합니다.
     *
     * @return void 반환값 없음
     */
    protected function loadPendingPlugins(): void
    {
        $pending = ExtensionPendingHelper::loadPendingExtensions($this->pluginsPath, 'plugin.json');

        foreach ($pending as $identifier => $metadata) {
            // 이미 활성 디렉토리에 로드된 플러그인은 제외
            if (isset($this->plugins[$identifier]) || isset($this->pendingPlugins[$identifier])) {
                continue;
            }

            $this->pendingPlugins[$identifier] = $metadata;
        }
    }

    /**
     * _bundled 디렉토리의 플러그인 메타데이터를 로드합니다.
     *
     * 클래스 로드 없이 plugin.json 메타데이터만 읽어 저장합니다.
     * 이미 활성 디렉토리 또는 _pending에 로드된 플러그인은 제외합니다.
     *
     * @return void 반환값 없음
     */
    protected function loadBundledPlugins(): void
    {
        $bundled = ExtensionPendingHelper::loadBundledExtensions($this->pluginsPath, 'plugin.json');

        foreach ($bundled as $identifier => $metadata) {
            // 이미 활성 디렉토리 또는 pending에 로드된 플러그인은 제외
            if (isset($this->plugins[$identifier]) || isset($this->pendingPlugins[$identifier]) || isset($this->bundledPlugins[$identifier])) {
                continue;
            }

            $this->bundledPlugins[$identifier] = $metadata;
        }
    }

    /**
     * _pending / _bundled 플러그인 메타데이터를 처음 읽힐 때 한 번 로드합니다.
     *
     * 읽는 것은 매니페스트 JSON 뿐이다 — 번들 사본의 진입 클래스를 require 하지 않는다(재선언 Fatal 선례).
     * 이미 메모리에 있는 키는 덮지 않는다(같은 주기에 갱신·재로드된 항목 보존).
     *
     * @return void 반환값 없음
     */
    protected function ensurePendingAndBundledLoaded(): void
    {
        if ($this->pendingAndBundledLoaded) {
            return;
        }

        $this->pendingAndBundledLoaded = true;
        $this->loadPendingPlugins();
        $this->loadBundledPlugins();
    }

    /**
     * _pending 디렉토리의 플러그인 메타데이터를 반환합니다.
     *
     * @return array _pending 플러그인 메타데이터 배열
     */
    public function getPendingPlugins(): array
    {
        $this->ensurePendingAndBundledLoaded();

        return $this->pendingPlugins;
    }

    /**
     * _bundled 디렉토리의 플러그인 메타데이터를 반환합니다.
     *
     * @return array _bundled 플러그인 메타데이터 배열
     */
    public function getBundledPlugins(): array
    {
        $this->ensurePendingAndBundledLoaded();

        return $this->bundledPlugins;
    }

    /**
     * 디렉토리명(vendor-plugin)을 네임스페이스(Vendor\Plugin)로 변환합니다.
     *
     * 하이픈(-)은 네임스페이스 구분자(\)로, 언더스코어(_)는 PascalCase로 변환됩니다.
     * 예: sirsoft-daum_postcode -> Sirsoft\DaumPostcode
     *
     * @param  string  $directoryName  디렉토리명 (예: sirsoft-payment, sirsoft-daum_postcode)
     * @return string 네임스페이스 (예: Sirsoft\Payment, Sirsoft\DaumPostcode)
     */
    protected function convertDirectoryToNamespace(string $directoryName): string
    {
        return ExtensionManager::directoryToNamespace($directoryName);
    }

    /**
     * 이 프로세스가 쓴 진입 정의가 지금 디스크와 다른 플러그인 식별자 목록을 돌려줍니다.
     *
     * 훅 캐시 쓰기 직전에 본다 — 확장 파일 교체 중에 부팅해 옛 진입 클래스를 쥔 프로세스(요청 끝 재생성 등)가 새 선언으로 이미
     * 구운 캐시를 옛 선언(지운 리스너 포함)으로 덮지 않게 한다.
     *
     * @return array<int, string> 옛 정의를 쓴 식별자
     */
    public function staleDeclarationIdentifiers(): array
    {
        $stale = [];
        foreach (array_keys($this->plugins) as $identifier) {
            $class = 'Plugins\\'.$this->convertDirectoryToNamespace((string) $identifier).'\\Plugin';
            $path = $this->pluginsPath.DIRECTORY_SEPARATOR.$identifier.DIRECTORY_SEPARATOR.'plugin.php';
            if (! $this->usedDeclarationIsCurrent($class, $path)) {
                $stale[] = (string) $identifier;
            }
        }

        return $stale;
    }

    /**
     * 활성화된 플러그인들만 반환합니다.
     *
     * @return array 활성화된 플러그인 배열
     */
    public function getActivePlugins(): array
    {
        $activePlugins = [];

        // 캐시된 활성화 플러그인 identifier 목록 활용
        $activeIdentifiers = self::getActivePluginIdentifiers();

        foreach ($this->plugins as $name => $plugin) {
            if (in_array($plugin->getIdentifier(), $activeIdentifiers, true)) {
                $activePlugins[$name] = $plugin;
            }
        }

        return $activePlugins;
    }

    /**
     * 지정된 플러그인을 시스템에 설치합니다.
     *
     * @param  string  $pluginName  설치할 플러그인명
     * @param  \Closure|null  $onProgress  진행 콜백 (?string $step, string $message)
     * @param  VendorMode  $vendorMode  vendor 디렉토리 처리 모드
     * @param  bool  $force  강제 설치 여부
     * @param  string|null  $failureReason  실패 시 사유가 담기는 out 파라미터 (성공 시 null)
     * @return bool 설치 성공 여부
     *
     * @throws \Exception 플러그인을 찾을 수 없거나 의존성 문제 시
     */
    public function installPlugin(
        string $pluginName,
        ?\Closure $onProgress = null,
        VendorMode $vendorMode = VendorMode::Auto,
        bool $force = false,
        ?string &$failureReason = null,
    ): bool {
        // 같은 플러그인의 다른 작업(설치·업데이트·활성화·비활성화·제거)과 겹치지 않게 잠근다 — 직전 훅보다 먼저 잠가 거절된
        // 요청이 훅을 발화하지 않는다. 잠금 저장소 오류면 시작하지 않는다(503). 이 지역 변수가 메서드를 빠져나갈 때 풀린다(공개 #161).
        $operationLock = ExtensionOperationLock::acquire('plugin', $pluginName, 'install');

        // 직전 훅 — CLI·어드민 UI 공통으로 한 번 발화한다(예전에는 Service 에서만 발화해 CLI 가 빠졌다, 공개 #138 후속)
        HookManager::doAction('core.plugins.before_install', $pluginName);

        $failureReason = null;

        // identifier 형식 검증 (내부 호출 방어)
        ExtensionManager::validateIdentifierFormat($pluginName);

        // 상태 가드: 이미 설치된 플러그인의 진행 중 상태 체크
        $existingRecord = $this->pluginRepository->findByIdentifier($pluginName);
        if ($existingRecord) {
            ExtensionStatusGuard::assertNotInProgress(
                ExtensionStatus::from($existingRecord->status),
                $pluginName
            );
        }

        // _pending 감지: 활성 디렉토리 부재 + _pending 존재 시 스테이징 설치 흐름
        $activePath = $this->pluginsPath.DIRECTORY_SEPARATOR.$pluginName;
        $vendorResolved = false;
        $resolvedVendorMode = $vendorMode;

        if (! File::isDirectory($activePath)
            && ExtensionPendingHelper::isPending($this->pluginsPath, $pluginName)) {
            // _pending에서 Vendor 의존성 설치 (활성 디렉토리 이관 전)
            if (! app()->environment('testing')) {
                $pendingPath = ExtensionPendingHelper::getPendingPath($this->pluginsPath, $pluginName);
                if ($this->extensionManager->hasComposerDependenciesAt($pendingPath)) {
                    $onProgress?->__invoke('composer', __('extensions.progress.pending_vendor_install'));
                    try {
                        $vendorResult = $this->installVendorViaResolver(
                            $pluginName,
                            $pendingPath,
                            $vendorMode,
                            'install',
                            null,
                            $onProgress,
                        );
                        $resolvedVendorMode = $vendorResult->modeToRecord();
                        $vendorResolved = true;
                    } catch (VendorInstallException $e) {
                        Log::warning('플러그인 _pending Vendor 의존성 설치 실패', [
                            'plugin' => $pluginName,
                            'error' => $e->getMessage(),
                        ]);
                        LifecycleWarnings::current()->add('composer_install', $pluginName, $e->getMessage());
                    }
                }
            }
        }

        // _pending 또는 _bundled에서 활성 디렉토리로 복사 (미설치 플러그인 설치 시)
        // force=true 시 활성 디렉토리가 있어도 원본으로 덮어씀 (불완전 설치 복구)
        // 검증은 로드된 확장 인스턴스를 요구해 복사보다 뒤에 온다. 그래서 검증이 실패하면
        // 방금 만든 활성 디렉토리가 고아로 남는다 — DB 행이 없어 목록에도 뜨지 않고 오류도
        // 남지 않은 채 디스크만 점유한다. 이번 호출이 만든 것이면 되돌린다.
        $rollbackDirExisted = File::isDirectory($activePath);
        // 설치 실패 되돌림이 「이번 호출이 만든 것」만 지우도록 호출 전 스토리지 존재를 기록한다
        $storageExisted = File::isDirectory(ExtensionStoragePath::plugin($pluginName));
        $installSnapshot = null;
        $plugin = null;

        $onProgress?->__invoke('copy', __('extensions.progress.copy_files'));
        // 무결성 기록용 원본 판별 — `_bundled` 는 번들, `_pending` 은 ZIP·GitHub 설치 서비스가 검증 결과를 적는다 (7.2.0)
        $integritySource = ExtensionIntegrityRecorder::installSourceOf($this->pluginsPath, $pluginName, $force || ! File::isDirectory($this->pluginsPath.DIRECTORY_SEPARATOR.$pluginName));
        $forceCarriedClassFiles = $this->copyFromPendingOrBundled($pluginName, $onProgress, $force);

        // 설치 시점에는 autoload-extensions.php 가 아직 갱신되지 않았다. plugin.php 의
        // getConfigValues()/getSettingsSchema() 등이 자기 src/ 클래스를 호출하면 그 클래스가
        // 해석되지 않아 "Class not found" 로 설치가 중단된다 (업그레이드 경로는 기설치본의
        // 매핑이 이미 있어 재현되지 않는다). 시더 실행 직전이 아니라 진입 파일을 로드하기
        // 전에 그 확장의 PSR-4 매핑을 등록한다.
        ExtensionManager::registerExtensionAutoloadPaths('plugins', $pluginName);

        try {
            // _bundled 소스 설치(웹 인스톨러의 정상 경로)와 force 재설치는 위 _pending 분기를
            // 타지 않는다 — 그 분기는 스테이징 사본이 있을 때만 열린다. 그러면 남는 통로가
            // Phase 4.5 의 raw composer 뿐이라, `--vendor-mode=bundled` 로 요청해도 동봉
            // `vendor-bundle.zip` 이 쓰이지 않고 composer 를 실행할 수 없는 호스팅에서는
            // vendor 가 빈 확장이 「설치 완료」로 남는다(DB 에는 bundled 로 기록되고, 이후
            // 업데이트만 그 모드를 상속해 번들로 채운다 — 설치만 비어 있는 상태).
            //
            // 복사 뒤 활성 디렉토리에 같은 resolver 를 적용한다. zip·manifest 는 함께 복사되므로
            // 그 디렉토리가 곧 유효한 소스이고(docs/extension/vendor-bundle.md §7.1), 원본
            // `_bundled` 는 vendor/ 로 오염되지 않는다. 플러그인 부팅(getPlugin)과 프로바이더 등록
            // 전에 두어야 ServiceProvider·시더가 자기 의존성을 볼 수 있다.
            //
            // 이 단계는 설치를 중단시키지 않는다(VendorInstallException 은 아래에서 잡는다).
            // 그럼에도 rollback try 안에 두는 것은, 그 밖의 Throwable 이 났을 때 방금 만든
            // 활성 디렉토리가 고아로 남지 않게 하기 위함이다.
            if (! $vendorResolved
                && ! app()->environment('testing')
                && $this->extensionManager->hasComposerDependenciesAt($activePath)) {
                $onProgress?->__invoke('composer', __('extensions.progress.vendor_install'));
                try {
                    $vendorResult = $this->installVendorViaResolver(
                        $pluginName,
                        $activePath,
                        $vendorMode,
                        'install',
                        null,
                        $onProgress,
                    );
                    $resolvedVendorMode = $vendorResult->modeToRecord();
                    $vendorResolved = true;
                } catch (VendorInstallException $e) {
                    // 사유를 설치 경고에도 남긴다 — 이 실패는 설치를 멈추지 않으므로, 로그에만
                    // 두면 「vendor 없이 설치 완료」가 조용히 지나간다
                    Log::warning('플러그인 Vendor 의존성 설치 실패', [
                        'plugin' => $pluginName,
                        'source_dir' => $activePath,
                        'error' => $e->getMessage(),
                    ]);
                    LifecycleWarnings::current()->add('composer_install', $pluginName, $e->getMessage());
                }
            }

            // 부팅 뒤에 놓인 디렉터리라 프로바이더($repositories 바인딩)가 등록된 적이 없다 — 시더·install()
            // 이 저장소 인터페이스를 해석하기 전에 부팅 때와 같은 규칙으로 등록한다(7.1.3)
            ExtensionProviderRegistrar::ensureRegistered('plugins', $pluginName);

            // 플러그인이 활성 디렉토리에 있지 않으면 로드 시도
            $plugin = $this->getPlugin($pluginName);
            if (! $plugin) {
                // 복사 후 재로드 시도
                $this->reloadPlugin($pluginName);
                $plugin = $this->getPlugin($pluginName);
            }

            if (! $plugin) {
                throw new \Exception(__('plugins.not_found', ['plugin' => $pluginName]));
            }

            // 그누보드7 코어 버전 호환성 검증
            CoreVersionChecker::validateExtension(
                $plugin->getRequiredCoreVersion(),
                $plugin->getIdentifier(),
                'plugin'
            );

            // 확장이 composer.json require.ext-* 로 선언한 PHP 확장 검증 — 없으면 설치를 막는다(공개 #151)
            $this->extensionManager->assertPhpExtensionRequirements(
                'plugin',
                $plugin->getIdentifier(),
                $this->pluginsPath.DIRECTORY_SEPARATOR.$plugin->getIdentifier(),
                fn () => $plugin->getName(),
            );

            // 의존성 확인 (트랜잭션 외부에서 먼저 검증)
            $this->checkDependencies($plugin);

            // 언어 파일 경로 검증 (lang 경로 필수)
            $this->validateTranslationPath($plugin, 'plugin');

            // SEO 변수명 중복 검증
            $this->validateSeoVariables($plugin, 'plugin');

            // 전역 상태 공개 계약 이름 충돌 검증
            $this->validateStateContracts('plugin:'.$plugin->getIdentifier(), $plugin->getStateContracts());

            // 최근 검색어 범위 선언(search_scopes) 형식 검사 — 틀린 항목은 버리고 경고로만 알린다(설치를 막지 않음, 7.1.5)
            $plugin->getSearchScopes(reportWarnings: true);

            // 플러그인 설치 실행
            $onProgress?->__invoke('validate', __('extensions.progress.validate'));
            $plugin->clearLifecycleFailureReason();
            $result = $plugin->install();

            if (! $result) {
                $failureReason = $plugin->getLifecycleFailureReason() ?? __('plugins.errors.unknown_error');
            }

            if (! $result) {
                return false;
            }

            // 실패 되돌림용 — 호출 전에 이미 있던 마이그레이션 기록·권한·IDV·알림 정의(데이터 보존 제거의 잔존분)
            $installSnapshot = $this->snapshotPluginInstallState($plugin, $storageExisted);

            // Phase 1: 마이그레이션 실행 (DDL - 트랜잭션 외부)
            // MySQL에서 CREATE TABLE 등 DDL 문은 암시적 커밋을 유발하므로 트랜잭션 외부에서 실행
            $onProgress?->__invoke('migration', __('extensions.progress.migration'));
            $this->runMigrations($plugin);

            // Phase 2: 데이터 작업 (DML - 트랜잭션 내부)
            $onProgress?->__invoke('db', __('extensions.progress.db_register'));
            try {
                DB::beginTransaction();

                // GitHub에서 최신 버전 정보 가져오기
                $latestVersion = $this->fetchLatestVersion($plugin);
                $updateAvailable = $latestVersion ? version_compare($latestVersion, $plugin->getVersion(), '>') : false;

                // 다국어 name, description 처리 (역호환성 지원)
                $name = $this->convertToMultilingual($plugin->getName());
                $description = $this->convertToMultilingual($plugin->getDescription());

                // 활성 언어팩의 manifest seed(ja 등)를 name/description 다국어 필드에 주입
                $manifest = HookManager::applyFilters(
                    "plugin.{$plugin->getIdentifier()}.manifest.translations",
                    ['name' => $name, 'description' => $description]
                );
                $name = $manifest['name'] ?? $name;
                $description = $manifest['description'] ?? $description;

                // 데이터베이스에 플러그인 정보 저장
                $this->pluginRepository->updateOrCreate(
                    ['identifier' => $plugin->getIdentifier()],
                    [
                        'vendor' => $plugin->getVendor(),
                        'name' => $name,
                        'version' => $plugin->getVersion(),
                        'latest_version' => $latestVersion,
                        'description' => $description,
                        'github_url' => $plugin->getGithubUrl(),
                        'github_changelog_url' => $this->buildChangelogUrl($plugin->getGithubUrl()),
                        'update_available' => $updateAvailable,
                        'metadata' => $plugin->getMetadata(),
                        'status' => ExtensionStatus::Inactive->value,
                        'vendor_mode' => $resolvedVendorMode->value,
                        'hooks' => $this->normalizeHooksToArray($plugin->getHooks()),
                        'created_by' => Auth::id(),
                        'updated_by' => Auth::id(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );

                // Role 자동 생성
                $this->createPluginRoles($plugin);

                // 권한 자동 생성
                $this->createPluginPermissions($plugin);

                // 권한-Role 연결
                $this->assignPermissionsToRoles($plugin);

                // 관리자 메뉴 자동 생성 (모듈 installModule 과 동일 순서)
                $this->createPluginMenus($plugin);

                // IDV 정책 자동 동기화 (identity_policies 테이블)
                $this->syncPluginIdentityPolicies($plugin);

                // 알림 정의/템플릿 자동 동기화 (notification_definitions / notification_templates)
                $this->syncPluginNotificationDefinitions($plugin);

                // 스케줄 선언 동기화 (schedules — 7.2.0). 비활성으로 설치돼도 행은 만들고 등록기·실행기가 거른다.
                $this->syncPluginSchedules($plugin);

                // 항목 집합과 항목 선언 동기화 (field_definitions — 7.2.0). 설치만 하고 업데이트하지 않은 사이트에도 선언한 칸이 생기게 한다.
                $this->syncPluginFieldDefinitions($plugin);

                DB::commit();

            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

            // Phase 3: 시더 실행 (트랜잭션 외부)
            // 시더 내부에서 별도 트랜잭션을 사용할 수 있으므로 외부에서 실행
            $onProgress?->__invoke('seed', __('extensions.progress.seed'));
            $this->runPluginSeeders($plugin);

            // Phase 4: 기본 설정 파일 생성
            $onProgress?->__invoke('settings', __('extensions.progress.settings_init'));
            $this->initializePluginSettings($plugin);

            // 이 판의 설정 기본값을 3자 병합 기준으로 남긴다 — 다음 업데이트가 "새 판이 더한 항목" 과 "운영자가 지운 항목" 을
            // 가른다. 실패해도 설치는 계속한다(다음 업데이트가 백업에서 기준을 뜬다). 설정 서비스를 거치지 않고 설치 중인 인스턴스로
            // 선언을 바로 읽는다 — 서비스는 매니저 조회로 인스턴스를 다시 찾는데, 기본값 출처는 같은 선언 파일이다.
            try {
                $settingsDeclaration = ExtensionSettingsDeclaration::read($plugin);
                if ($settingsDeclaration !== null) {
                    app(ExtensionSettingsSynchronizer::class)->snapshotOnInstall('plugins', $plugin->getIdentifier(), $settingsDeclaration['defaults']);
                }
            } catch (\Throwable $e) {
                Log::warning('플러그인 설정 기준 스냅샷 생성 실패', ['plugin' => $plugin->getIdentifier(), 'error' => $e->getMessage()]);
            }

            // Phase 4.5: Composer 의존성 설치 (외부 패키지가 있는 경우에만)
            // 위에서 resolver 가 vendor/ 를 구성했으면 스킵 — 남는 것은 resolver 가 실패했거나
            // (번들 무결성 불일치 등) 이 경로가 처음부터 대상이 아니었던 경우뿐이다
            if (! $vendorResolved) {
                $onProgress?->__invoke('composer', __('extensions.progress.composer_install'));
                if (! app()->environment('testing')
                    && $this->extensionManager->hasComposerDependencies('plugins', $pluginName)) {
                    $composerResult = $this->extensionManager->runComposerInstall('plugins', $pluginName);
                    if (! $composerResult) {
                        Log::warning('플러그인 Composer 의존성 설치 실패', ['plugin' => $pluginName]);
                        LifecycleWarnings::current()->add('composer_install', $pluginName, __('extensions.warnings.composer_install_failed'));
                    }
                }
            }

            // Phase 5: 오토로드 병합 실행 (트랜잭션 외부)
            $onProgress?->__invoke('autoload', __('extensions.progress.autoload'));
            $this->extensionManager->updateComposerAutoload();

            // 같은 판 강제 재복사가 남겨 둔 옛 클래스 파일 정리 — 오토로드·훅 캐시를 새 판 기준으로 다시 구운 뒤
            $this->extensionManager->finishCarriedOverClassFiles($this->pluginsPath.DIRECTORY_SEPARATOR.$pluginName, $forceCarriedClassFiles);

            // Phase 6: 플러그인 상태 캐시 무효화
            self::invalidatePluginStatusCache();

            // 확장 캐시 버전 증가 (프론트엔드가 새로운 캐시로 요청하도록)
            $this->incrementExtensionCacheVersion();
            RouteCacheHelper::rebuild();

            // 확장 미들웨어 인덱스 무효화 — 새 플러그인의 미들웨어 선언이 즉시 게이트에 반영.
            ExtensionMiddlewareRegistry::flush();

            // 훅 발행: 플러그인 설치 완료
            // @deprecated 'core.plugins.installed' — identifier 1개만 전달하는 구훅. 정규 훅은 아래
            //   after_install 이다. 구독자(SEO 캐시 등·사외 확장)가 있어 다음 메이저까지 유지한다.
            HookManager::doAction('core.plugins.installed', $pluginName);
        } catch (\Throwable $e) {
            // 새 설치(호출 전 DB 행 없음)면 이번 호출이 만든 행·테이블·설정을 되돌린다.
            // 재설치(--force, 호출 전 DB 행 있음)는 운영 데이터라 아무것도 지우지 않는다.
            if ($existingRecord === null && $plugin !== null && $installSnapshot !== null) {
                $this->rollbackFailedPluginInstall($plugin, $installSnapshot);
            }

            ExtensionInstallRollbackHelper::removeIfCreatedByThisInstall(
                $activePath,
                $rollbackDirExisted,
                $pluginName,
                'plugin',
            );

            throw $e;
        }

        // 정규 훅 — Service 경유 여부와 무관하게 CLI 에서도 리스너(큐 재시작·활동 로그·언어팩)가
        // 돈다(공개 #138). 설치 롤백 try 밖에서 발화해, 리스너 예외가 방금 끝난 설치를 되돌리지 않게 한다.
        app(ExtensionIntegrityRecorder::class)->recordInstallSource('plugin', $pluginName, $integritySource);

        // 번들 자동 전환(7.2.3)이 있었으면 실제로 쓴 설치 소스와 전환 내역을 함께 싣는다 — 활동 로그가 큐로 돌아도 실행 당시 값을 기록한다.
        // 잠금을 쥔 동안(작업 범위 안)이라 이 작업의 전환 기록이 남아 있다. 전환이 없으면 두 칸이 비어 있다.
        HookManager::doAction('core.plugins.after_install', $pluginName, ($this->getPluginInfo($pluginName) ?? []) + BundledLayoutSourceAutoSwitch::resultFields(self::normalizeLayoutInstallSource(config('template.layout_markup.install_source'))));

        // 기존 레코드 위 재설치(--force) — 판·상태가 manifest 값으로 바뀌어 이 확장을 요구하던 활성 의존자가 깨질 수 있다.
        // 막지 않고 깨지는 의존자를 안내로 남긴다(공개 #152 D6)
        if ($existingRecord !== null) {
            DependencyVersionWarnings::noticeDependents('plugin', $pluginName);
        }

        return true;

    }

    /**
     * 지정된 플러그인을 활성화합니다.
     *
     * @param  string  $pluginName  활성화할 플러그인명
     * @param  bool  $force  필요 의존성이 충족되지 않아도 강제 활성화 여부
     * @return array{success: bool, layouts_registered: int, layout_warnings?: array<int, array{file: string, partial: string, reason: string, message: string}>, warning?: bool, missing_modules?: array, missing_plugins?: array, message?: string} 활성화 결과·등록된 레이아웃 개수·빈 자리로 등록한 조각 참조 경고
     */
    public function activatePlugin(string $pluginName, bool $force = false): array
    {
        // 같은 플러그인의 다른 작업(설치·업데이트·활성화·비활성화·제거)과 겹치지 않게 잠근다 — 직전 훅보다 먼저 잠가 거절된
        // 요청이 훅을 발화하지 않는다. 잠금 저장소 오류면 시작하지 않는다(503). 이 지역 변수가 메서드를 빠져나갈 때 풀린다(공개 #161).
        $operationLock = ExtensionOperationLock::acquire('plugin', $pluginName, 'activate');

        // 직전 훅 — CLI·어드민 UI 공통으로 한 번 발화한다(예전에는 Service 에서만 발화해 CLI 가 빠졌다, 공개 #138 후속)
        HookManager::doAction('core.plugins.before_activate', $pluginName);

        $plugin = $this->getPlugin($pluginName);
        if (! $plugin) {
            return [
                'success' => false,
                'layouts_registered' => 0,
                'reason' => __('plugins.errors.not_found', ['plugin' => $pluginName]),
            ];
        }

        // 같은 요청에서 방금 설치(연쇄 설치 포함)된 플러그인이면 프로바이더가 아직 없다 — 활성화 훅·언어팩
        // 시더가 저장소를 해석하기 전에 등록한다(7.1.3). 이미 등록됐으면 아무것도 하지 않는다.
        ExtensionManager::registerExtensionAutoloadPaths('plugins', $pluginName);
        ExtensionProviderRegistrar::ensureRegistered('plugins', $pluginName);

        $plugin->clearLifecycleFailureReason();

        // 상태 가드: 진행 중 상태 체크
        $record = $this->pluginRepository->findByIdentifier($plugin->getIdentifier());
        if ($record) {
            // 멈춘 업데이트(updating 고착)는 활성화가 정리하고 진행한다 — 업데이트 프로세스가 죽은 뒤 빠져나올 길이 없었다(7.1.1 출시 전)
            if (StuckUpdateRecovery::recover('plugin', $plugin->getIdentifier(), $record, fn (array $attributes) => $this->pluginRepository->updateByIdentifier($plugin->getIdentifier(), $attributes), lockHeld: true) !== null) {
                self::invalidatePluginStatusCache();
                $record = $this->pluginRepository->findByIdentifier($plugin->getIdentifier());
            }

            StuckUpdateRecovery::assertNotInProgress($plugin->getIdentifier(), $record);
        }

        // 코어 버전 호환성 사전 검증
        // - force=true 시 우회 (CLI/웹 모두)
        // - 코어 업데이트 spawn 컨텍스트에서는 매니페스트와 코어 버전이 일시적으로
        //   어긋날 수 있어 자동 비활성화 가드와 동일 정책으로 스킵
        if (! $force && ! CoreServiceProvider::isCoreUpdateInProgress()) {
            CoreVersionChecker::validateExtension(
                $plugin->getRequiredCoreVersion(),
                $plugin->getIdentifier(),
                'plugin'
            );
        }

        // 필수 PHP 확장(composer.json require.ext-*) 검증 — 코어 버전 검사와 같은 조건으로 막고,
        // 강제 활성화·코어 업데이트 중에는 경고만 남긴다(공개 #151)
        $phpExtensionPath = $this->pluginsPath.DIRECTORY_SEPARATOR.$plugin->getIdentifier();
        if (! $force && ! CoreServiceProvider::isCoreUpdateInProgress()) {
            $this->extensionManager->assertPhpExtensionRequirements('plugin', $plugin->getIdentifier(), $phpExtensionPath, fn () => $plugin->getName());
        } else {
            $this->extensionManager->warnPhpExtensionRequirements('plugin', $plugin->getIdentifier(), $phpExtensionPath);
        }

        // 전역 상태 공개 계약 이름 충돌 검증 — 꺼져 있던 사이 다른 확장이 같은 이름을 가졌을 수 있다
        $this->validateStateContracts('plugin:'.$plugin->getIdentifier(), $plugin->getStateContracts());

        // 최근 검색어 범위 선언(search_scopes) 형식 검사 — 틀린 항목은 버리고 경고로만 알린다(설치를 막지 않음, 7.1.5)
        $plugin->getSearchScopes(reportWarnings: true);

        // 의존성 검증: 필요한 모듈/플러그인이 활성 상태이고 버전 제약을 충족하는지 확인 (--force 는 우회)
        $unmet = $this->collectUnmetDependencies($plugin->getDependencies());
        $missingModules = $unmet['modules'];
        $missingPlugins = $unmet['plugins'];

        $hasMissingDependencies = ! empty($missingModules) || ! empty($missingPlugins);

        if ($hasMissingDependencies && ! $force) {
            // 필요한 의존성이 충족되지 않고 강제 활성화가 아닌 경우 경고 반환
            return [
                'success' => false,
                'warning' => true,
                'missing_modules' => $missingModules,
                'missing_plugins' => $missingPlugins,
                'message' => __('plugins.warnings.missing_dependencies'),
                'layouts_registered' => 0,
            ];
        }

        // 레이아웃 파일 검증을 상태 쓰기보다 먼저 한다 — 엄격한 검증 실패(데이터 소스 id 중복·layouts 밖 참조·
        // .g7.html 컴파일 오류)면 여기서 예외가 올라가 상태·soft delete 행이 그대로 남는다. 예전에는 active 로 쓴 뒤
        // 등록 단계에서 실패해, 레이아웃이 하나도 없는 활성 플러그인이 남았다. 결과는 등록 단계가 그대로 쓴다.
        $validatedLayouts = $this->validatePluginLayoutFiles($pluginName);

        $result = $plugin->activate();
        $layoutsRegistered = 0;
        $layoutWarnings = [];

        if ($result) {
            // 활성화도 메뉴 동기화를 지난다 — 플러그인의 activate() 가 메뉴를 직접 심는 구현이면
            // 그 경로에는 `plugin.{id}.admin_menus.translations` 필터가 없어 언어팩이 넣어 둔
            // 번역이 원문으로 되돌아간다(실측: 활성화 직후 ja 라벨 소실). 필터를 아는 지점은
            // createPluginMenus 한 곳이므로 그것을 지나게 하고, 각 플러그인이 훅 이름을 사본으로
            // 갖지 않게 한다. helper 가 멱등이라 재호출은 무해하다.
            $this->createPluginMenus($plugin);

            $this->pluginRepository->updateByIdentifier($plugin->getIdentifier(), [
                'status' => ExtensionStatus::Active->value,
                'deactivated_reason' => null,
                'deactivated_at' => null,
                'incompatible_required_version' => null,
                'updated_by' => Auth::id(),
                'updated_at' => now(),
            ]);

            // 플러그인 상태 캐시 무효화 — DB 상태 쓰기 직후에 둔다.
            // 뒤따르는 굽기(RouteCacheHelper::rebuild() 의 route:cache, 훅 캐시 재생성)는
            // 새 애플리케이션을 부팅해 "캐시된" 활성 플러그인 목록을 읽는다. 여기서 비우지 않으면
            // 방금 활성으로 바뀐 이 플러그인이 목록에서 빠진 채 라우트가 박제되고,
            // 라우트 캐시에는 스캔 폴백이 없어 오류·경고 없이 그 엔드포인트만 404 가 된다.
            self::invalidatePluginStatusCache();

            // 관리자 메뉴를 언어팩 번역 필터를 거쳐 다시 동기화한다 — 플러그인 자신의 activate() 가 필터 없이 메뉴를
            // 동기화하면(예: 첨부 이미지 관리) 재활성화 때 언어팩 메뉴 이름(일본어 등)이 ko/en 으로 돌아간다. 멱등 upsert 이고
            // 운영자가 고친 칸(user_overrides)은 보존된다.
            $this->createPluginMenus($plugin);

            // soft deleted된 플러그인 레이아웃 복원 (재활성화 시)
            $this->restorePluginLayouts($plugin->getIdentifier());

            // 플러그인 레이아웃 등록 (새로운 레이아웃 또는 업데이트)
            $layoutsRegistered = $this->registerPluginLayouts($pluginName, $validatedLayouts);

            // 7.0 JSON 레이아웃의 깨진 조각 참조는 빈 자리로 등록됐다 — 결과에 실어 화면·CLI 가 알린다.
            // 검증이 돌지 않았으면(레이아웃 디렉토리 없음) 보관소에 남은 다른 확장의 경고를 싣지 않는다.
            $layoutWarnings = $this->takeLayoutIncludeWarnings();
            if ($validatedLayouts === null) {
                $layoutWarnings = [];
            }

            // 플러그인 레이아웃 확장 복원 (재활성화 시)
            $this->restoreLayoutExtensions($plugin);

            // 플러그인 레이아웃 확장 등록
            $this->registerLayoutExtensions($plugin);

            // 호스트가 나중에 설치된 조각을 메운다 — 전 활성 템플릿에 활성 확장 조각 재등록(멱등).
            $this->reregisterActiveExtensionsToAllTemplates();

            // 플러그인 다국어 데이터가 변경되므로 템플릿 언어 캐시 삭제
            $this->clearAllTemplateLanguageCaches();

            // 플러그인 routes 데이터가 변경되므로 템플릿 routes 캐시 삭제
            $this->clearAllTemplateRoutesCaches();

            // 확장 기능 캐시 버전 증가 (프론트엔드 캐시 무효화)
            $this->incrementExtensionCacheVersion();
            RouteCacheHelper::rebuild();

            // 본인인증 route scope 캐시 무효화 — 재활성화 시 이 플러그인이 선언한 정책이
            // 다시 enforce 대상에 포함되도록 한다 (applyActiveExtensionScope 재평가).
            IdentityPolicy::flushRouteScopeCache();

            // 확장 미들웨어 인덱스 무효화 — 재활성화 시 이 플러그인이 선언한 미들웨어가
            // 게이트 매칭 후보에 다시 포함되도록 한다.
            ExtensionMiddlewareRegistry::flush();
            // 훅 캐시 다시 굽기 — 활성 목록이 바뀌었는데 캐시가 그대로면 켠 확장의 리스너가 빠지거나
            // (스캔 폴백은 캐시에 그 확장 항목이 없을 때만) 끈 확장의 리스너가 남는다 (7.1.3)
            $this->extensionManager->regenerateHookCache();
        }

        // 훅 발행: 플러그인 활성화 완료
        if ($result) {
            // @deprecated 'core.plugins.activated' — identifier 1개만 전달하는 구훅. 정규 훅은 after_activate.
            HookManager::doAction('core.plugins.activated', $pluginName);

            // 정규 훅 — CLI·어드민 UI 공통 단일 발화(공개 #138)
            HookManager::doAction('core.plugins.after_activate', $pluginName, $this->getPluginInfo($pluginName) ?? []);
        }

        if (! $result) {
            // 플러그인이 스스로 활성화를 거부했다. 사유를 남겼으면 그대로 싣고,
            // 남기지 않았으면 일반 문구로 대체한다 — 원인 자리를 비워 두면
            // 관리자 화면에 치환되지 않은 자리표시자가 그대로 노출된다.
            return [
                'success' => false,
                'layouts_registered' => $layoutsRegistered,
                'layout_warnings' => $layoutWarnings,
                'warnings' => LifecycleWarnings::current()->all(),
                'reason' => $plugin->getLifecycleFailureReason() ?? __('plugins.errors.unknown_error'),
            ];
        }

        return ['success' => true, 'layouts_registered' => $layoutsRegistered, 'layout_warnings' => $layoutWarnings, 'warnings' => LifecycleWarnings::current()->all()];
    }

    /**
     * soft deleted된 플러그인 레이아웃을 복원합니다.
     *
     * 플러그인 재활성화 시 이전에 soft delete된 레이아웃을 복원합니다.
     *
     * @param  string  $pluginIdentifier  플러그인 식별자
     * @return void 반환값 없음
     */
    protected function restorePluginLayouts(string $pluginIdentifier): void
    {
        try {
            $restoredCount = $this->layoutRepository->restoreBySource($pluginIdentifier, LayoutSourceType::Plugin);

            if ($restoredCount > 0) {
                Log::info('플러그인 레이아웃 복원 완료', [
                    'plugin' => $pluginIdentifier,
                    'restored_count' => $restoredCount,
                ]);
            }
        } catch (\Exception $e) {
            Log::error("플러그인 레이아웃 복원 실패: {$pluginIdentifier}", [
                'error' => $e->getMessage(),
            ]);

            // 복원 실패가 플러그인 활성화를 중단시키지 않음
        }
    }

    /**
     * 지정된 플러그인을 비활성화합니다.
     *
     * @param  string  $pluginName  비활성화할 플러그인명
     * @param  bool  $force  의존 확장이 있어도 강제 비활성화 여부
     * @param  string  $reason  비활성화 사유 (DeactivationReason enum value: manual|incompatible_core)
     * @param  string|null  $incompatibleRequiredVersion  incompatible_core 사유 시 요구된 코어 버전 제약
     * @return array{success: bool, layouts_deleted: int, warning?: bool, dependent_templates?: array, dependent_modules?: array, dependent_plugins?: array, message?: string} 비활성화 결과 및 삭제된 레이아웃 개수
     */
    public function deactivatePlugin(
        string $pluginName,
        bool $force = false,
        string $reason = DeactivationReason::Manual->value,
        ?string $incompatibleRequiredVersion = null,
    ): array {
        // 같은 플러그인의 다른 작업(설치·업데이트·활성화·비활성화·제거)과 겹치지 않게 잠근다 — 직전 훅보다 먼저 잠가 거절된
        // 요청이 훅을 발화하지 않는다. 잠금 저장소 오류면 시작하지 않는다(503). 이 지역 변수가 메서드를 빠져나갈 때 풀린다(공개 #161).
        $operationLock = ExtensionOperationLock::acquire('plugin', $pluginName, 'deactivate');

        // 직전 훅 — CLI·어드민 UI 공통으로 한 번 발화한다(예전에는 Service 에서만 발화해 CLI 가 빠졌다, 공개 #138 후속)
        HookManager::doAction('core.plugins.before_deactivate', $pluginName);

        $plugin = $this->getPlugin($pluginName);
        if (! $plugin) {
            return [
                'success' => false,
                'layouts_deleted' => 0,
                'reason' => __('plugins.errors.not_found', ['plugin' => $pluginName]),
            ];
        }

        $plugin->clearLifecycleFailureReason();

        // 상태 가드: 진행 중 상태 체크
        $record = $this->pluginRepository->findByIdentifier($plugin->getIdentifier());
        if ($record) {
            ExtensionStatusGuard::assertNotInProgress(
                ExtensionStatus::from($record->status),
                $plugin->getIdentifier()
            );
        }

        // 역의존성 검증: 이 플러그인에 의존하는 활성 템플릿/모듈/플러그인 확인
        $dependentTemplates = $this->templateRepository->findActiveByPluginDependency($pluginName);
        $dependentModules = $this->moduleRepository->findActiveByPluginDependency($pluginName);
        $dependentPlugins = $this->pluginRepository->findActiveByPluginDependency($pluginName);

        $hasDependents = $dependentTemplates->isNotEmpty() ||
                         $dependentModules->isNotEmpty() ||
                         $dependentPlugins->isNotEmpty();

        if ($hasDependents && ! $force) {
            // 의존하는 확장이 있고 강제 비활성화가 아닌 경우 경고 반환
            return [
                'success' => false,
                'warning' => true,
                'dependent_templates' => $dependentTemplates->map(function (Template $template) {
                    return [
                        'identifier' => $template->identifier,
                        'name' => $template->getLocalizedName(),
                        'type' => $template->type,
                    ];
                })->toArray(),
                'dependent_modules' => $dependentModules->map(function (Module $module) {
                    // 경고 창이 의존 확장마다 「v{버전}」 배지를 그린다 — 버전이 없으면 「v」 만 남는다.
                    return [
                        'identifier' => $module->identifier,
                        'name' => $module->getLocalizedName(),
                        'version' => $module->version,
                    ];
                })->toArray(),
                'dependent_plugins' => $dependentPlugins->map(function (Plugin $plugin) {
                    return [
                        'identifier' => $plugin->identifier,
                        'name' => $plugin->getLocalizedName(),
                        'version' => $plugin->version,
                    ];
                })->toArray(),
                'message' => __('plugins.warnings.has_dependents'),
                'layouts_deleted' => 0,
            ];
        }

        // 드라이버 사용 중 경고 확인
        $driverWarnings = $this->checkDriversInUse($plugin->getIdentifier());

        $result = $plugin->deactivate();
        $layoutsDeleted = 0;

        if ($result) {
            $this->pluginRepository->updateByIdentifier($plugin->getIdentifier(), [
                'status' => ExtensionStatus::Inactive->value,
                'deactivated_reason' => $reason,
                'deactivated_at' => now(),
                'incompatible_required_version' => $incompatibleRequiredVersion,
                'updated_by' => Auth::id(),
                'updated_at' => now(),
            ]);

            // 플러그인 상태 캐시 무효화 — DB 상태 쓰기 직후에 둔다.
            // 뒤따르는 RouteCacheHelper::rebuild() 가 캐시된 활성 플러그인 목록을 읽으므로,
            // 여기서 비우지 않으면 방금 비활성으로 바꾼 플러그인의 라우트가 그대로 박제되어
            // 비활성 상태에서도 그 API 가 계속 호출 가능한 상태로 남는다.
            self::invalidatePluginStatusCache();

            // 플러그인 레이아웃 soft delete
            $layoutsDeleted = $this->softDeletePluginLayouts($plugin->getIdentifier());

            // 플러그인 레이아웃 확장 soft delete
            $this->unregisterLayoutExtensions($plugin);

            // 플러그인 다국어 데이터가 변경되므로 템플릿 언어 캐시 삭제
            $this->clearAllTemplateLanguageCaches();

            // 플러그인 routes 데이터가 변경되므로 템플릿 routes 캐시 삭제
            $this->clearAllTemplateRoutesCaches();

            // 확장 기능 캐시 버전 증가 (프론트엔드 캐시 무효화)
            $this->incrementExtensionCacheVersion();
            RouteCacheHelper::rebuild();

            // 플러그인 자체 캐시 전체 정리
            $this->flushPluginCache($plugin);

            // 본인인증 route scope 캐시 무효화 — 비활성 플러그인이 선언한 정책이 enforce
            // 대상에서 즉시 제외되도록 한다. 정책 행은 변경하지 않으므로(enabled 보존)
            // IdentityPolicy 모델 이벤트가 발화하지 않아, 라이프사이클에서 명시적으로 호출한다.
            IdentityPolicy::flushRouteScopeCache();

            // 확장 미들웨어 인덱스 무효화 — 비활성 플러그인의 미들웨어가 게이트 매칭에서 즉시 제외.
            ExtensionMiddlewareRegistry::flush();

            // 훅 캐시 다시 굽기 — 활성 목록이 바뀌었는데 캐시가 그대로면 켠 확장의 리스너가 빠지거나
            // (스캔 폴백은 캐시에 그 확장 항목이 없을 때만) 끈 확장의 리스너가 남는다 (7.1.3)
            $this->extensionManager->regenerateHookCache();

            // 요구사항 6: 비활성화 후 훅 발행 — 언어팩 cascade 등 후속 처리
            HookManager::doAction('core.plugins.after_deactivate', $plugin->getIdentifier());

            // 강제 비활성화 — 의존자 경고(409)를 건너뛰고 끈 경우, 깨지는 의존자를 안내로 남긴다(공개 #152 D6). 종료 코드는 그대로
            if ($hasDependents) {
                DependencyVersionWarnings::noticeDependents('plugin', $plugin->getIdentifier());
            }
        }

        $response = ['success' => $result, 'layouts_deleted' => $layoutsDeleted];

        if (! $result) {
            $response['reason'] = $plugin->getLifecycleFailureReason() ?? __('plugins.errors.unknown_error');
        }

        if (! empty($driverWarnings)) {
            $response['driver_warnings'] = $driverWarnings;
        }

        return $response;
    }

    /**
     * 플러그인이 제공하는 드라이버 중 현재 사용 중인 것이 있는지 확인합니다.
     *
     * @param  string  $pluginIdentifier  플러그인 식별자
     * @return array<array{category: string, driver_id: string}> 사용 중인 드라이버 목록
     */
    private function checkDriversInUse(string $pluginIdentifier): array
    {
        try {
            $driverRegistry = app(DriverRegistryService::class);

            $driversInUse = $driverRegistry->getPluginProvidedDriversInUse($pluginIdentifier);

            if (! empty($driversInUse)) {
                $driverNames = array_map(
                    fn (array $d) => "{$d['category']}:{$d['driver_id']}",
                    $driversInUse
                );

                Log::warning("플러그인 '{$pluginIdentifier}' 비활성화: 사용 중인 드라이버가 기본값으로 전환됩니다.", [
                    'drivers' => $driverNames,
                ]);
            }

            return $driversInUse;
        } catch (\Throwable $e) {
            // 드라이버 확인 실패가 비활성화를 차단해서는 안 됨
            Log::warning("플러그인 드라이버 사용 확인 실패: {$pluginIdentifier}", [
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * 플러그인의 레이아웃을 soft delete합니다.
     *
     * 플러그인 비활성화 시 해당 플러그인의 레이아웃만 선택적으로 soft delete하고
     * 관련 캐시를 무효화합니다.
     *
     * @param  string  $pluginIdentifier  플러그인 식별자
     * @return int 삭제된 레이아웃 개수
     */
    protected function softDeletePluginLayouts(string $pluginIdentifier): int
    {
        try {
            $deletedCount = $this->layoutRepository->softDeleteBySource($pluginIdentifier, LayoutSourceType::Plugin);

            if ($deletedCount === 0) {
                Log::info("플러그인에 삭제할 레이아웃이 없습니다: {$pluginIdentifier}");

                return 0;
            }

            // 레이아웃 캐시 무효화
            $this->invalidateLayoutCache($pluginIdentifier);

            Log::info('플러그인 레이아웃 soft delete 완료', [
                'plugin' => $pluginIdentifier,
                'deleted_count' => $deletedCount,
            ]);

            return $deletedCount;
        } catch (\Exception $e) {
            Log::error("플러그인 레이아웃 soft delete 실패: {$pluginIdentifier}", [
                'error' => $e->getMessage(),
            ]);

            // 레이아웃 삭제 실패가 플러그인 비활성화를 중단시키지 않음
            return 0;
        }
    }

    /**
     * 지정된 플러그인을 시스템에서 제거합니다.
     *
     * @param  string  $pluginName  제거할 플러그인명
     * @param  bool  $deleteData  플러그인 데이터(테이블) 삭제 여부
     * @param  \Closure|null  $onProgress  진행 콜백 (?string $step, string $message)
     * @param  string|null  $failureReason  실패 시 사유가 담기는 out 파라미터 (성공 시 null)
     * @param  array<int, array{directory: string, archive: string}>|null  $preservedBackups  삭제 전에 보관한 운영자 소유 디렉토리(`custom/`)의 사본 경로가 담기는 out 파라미터.
     *                                                                                        운영자에게 "지웠지만 사본은 여기 있다" 를 알리기 위한 것이므로 호출부가 노출해야 한다.
     * @return bool 제거 성공 여부
     *
     * @throws \Exception 플러그인을 찾을 수 없을 때
     */
    public function uninstallPlugin(
        string $pluginName,
        bool $deleteData = false,
        ?\Closure $onProgress = null,
        ?string &$failureReason = null,
        ?array &$preservedBackups = null,
    ): bool {
        // 같은 플러그인의 다른 작업(설치·업데이트·활성화·비활성화·제거)과 겹치지 않게 잠근다 — 직전 훅보다 먼저 잠가 거절된
        // 요청이 훅을 발화하지 않는다. 잠금 저장소 오류면 시작하지 않는다(503). 이 지역 변수가 메서드를 빠져나갈 때 풀린다(공개 #161).
        $operationLock = ExtensionOperationLock::acquire('plugin', $pluginName, 'uninstall');

        // 직전 훅 — CLI·어드민 UI 공통으로 한 번 발화한다(예전에는 Service 에서만 발화해 CLI 가 빠졌다, 공개 #138 후속)
        HookManager::doAction('core.plugins.before_uninstall', $pluginName, $deleteData);

        $failureReason = null;
        $preservedBackups = [];

        // 상태 가드: 진행 중 상태 체크
        $existingRecord = $this->pluginRepository->findByIdentifier($pluginName);
        if ($existingRecord) {
            ExtensionStatusGuard::assertNotInProgress(
                ExtensionStatus::from($existingRecord->status),
                $pluginName
            );
        }

        $plugin = $this->getPlugin($pluginName);
        if (! $plugin) {
            throw new \Exception(__('plugins.not_found', ['plugin' => $pluginName]));
        }

        // 켜진 확장이 의존하면 제거하지 않는다 — 비활성화는 경고 뒤 강제로 진행할 수 있지만 제거는 되돌릴 수 없고,
        // 남은 의존 확장이 필요한 플러그인 없이 켜진 채로 남는다(공개 #138 실측 ①).
        $activeDependents = $this->activeDependentIdentifiers($pluginName);
        if ($activeDependents !== []) {
            throw new \Exception(__('plugins.errors.uninstall_blocked_by_dependents', [
                'plugin' => $pluginName,
                'extensions' => implode(', ', $activeDependents),
            ]));
        }

        // 켜진 플러그인은 비활성화(직전·완료 훅 포함)를 먼저 거친다 — 종전에는 바로 제거해 비활성화 훅이 돌지 않았고,
        // 끌 때 하던 정리(디스크 정의, 캐시, 언어팩 cascade 등)를 구독자가 제거 경로에 따로 들고 있어야 했다.
        // 진행 중 상태 가드와 의존 확장 검사를 지난 뒤에만 끈다(막힌 제거는 켜진 채로 남는다). 비활성화는 아래 제거 트랜잭션
        // 밖에서 끝나므로 제거가 실패해 롤백돼도 플러그인은 꺼진 상태로 남는다.
        if ($existingRecord && $existingRecord->status === ExtensionStatus::Active->value) {
            $deactivation = $this->deactivatePlugin($pluginName);

            if (! ($deactivation['success'] ?? false)) {
                throw new \Exception(__('plugins.deactivation_failed', [
                    'error' => $deactivation['reason'] ?? $deactivation['message'] ?? __('plugins.errors.unknown_error'),
                ]));
            }
        }

        // Phase 1: 데이터 삭제 옵션이 true인 경우 동적 데이터 정리 및 마이그레이션 롤백 (DDL - 트랜잭션 외부)
        // MySQL에서 DROP TABLE 등 DDL 문은 암시적 커밋을 유발하므로 트랜잭션 외부에서 실행
        $onProgress?->__invoke('data_cleanup', __('extensions.progress.data_cleanup'));
        $remoteDisks = [];
        if ($deleteData) {
            // 기본 디스크 밖(비공개 첨부 저장소·공개 자산 디스크)의 플러그인 폴더 — 플러그인 행·설정을 지우기 전에 판정한다
            $remoteDisks = ExtensionRemoteStorageCleanup::resolveDisks($plugin, 'plugin');
            // 동적 데이터 정리 (마이그레이션 롤백 전에 실행해야 메타 테이블 조회 가능)
            $this->cleanupDynamicPluginData($plugin);
            $this->rollbackMigrations($plugin);
        }

        $onProgress?->__invoke('db', __('extensions.progress.db_delete'));
        try {
            DB::beginTransaction();

            // 플러그인 제거 실행
            $plugin->clearLifecycleFailureReason();
            $result = $plugin->uninstall();

            if (! $result) {
                $failureReason = $plugin->getLifecycleFailureReason() ?? __('plugins.errors.unknown_error');
            }

            if ($result) {
                // 권한/역할은 $deleteData=true 시에만 삭제.
                // 운영 정책: "동적 권한은 '데이터도 함께 삭제' 옵션 체크 시에만 삭제"
                if ($deleteData) {
                    $this->removePluginPermissions($plugin);

                    // 메뉴는 「데이터도 함께 삭제」일 때만 지운다 — 종전에는 플러그인이 uninstall() 에서 옵션과 무관하게 지웠다.
                    // 하위 트리 명시 삭제·운영자가 만든 자식 메뉴 보존·운영자 데이터 기록은 헬퍼가 한다.
                    app(ExtensionMenuSyncHelper::class)->cleanupStaleMenus(ExtensionOwnerType::Plugin, $plugin->getIdentifier(), []);

                    // 플러그인이 코어 행에 더한 데이터(알림 채널 템플릿 등) — 데이터 삭제를 고른 제거에서만 부른다.
                    if (method_exists($plugin, 'uninstallData')) {
                        $plugin->uninstallData();
                    }

                    // IDV 정책도 data 옵션 선택 시 제거 (user_overrides 손실 허용)
                    if (Schema::hasTable('identity_policies')) {
                        try {
                            app(IdentityPolicySyncHelper::class)
                                ->cleanupStalePolicies('plugin', $plugin->getIdentifier(), []);
                        } catch (\Throwable $e) {
                            Log::warning('IDV 정책 정리 실패 (uninstall plugin)', [
                                'plugin' => $plugin->getIdentifier(),
                                'error' => $e->getMessage(),
                            ]);
                            LifecycleWarnings::current()->add('cleanup', $plugin->getIdentifier(), $e->getMessage());
                        }
                    }

                    // 항목 선언도 data 옵션 선택 시 제거 (그 항목에 든 값 포함 — 운영자가 만든 항목은 남는다)
                    try {
                        app(FieldDefinitionSyncHelper::class)->removeSource('plugin', $plugin->getIdentifier());
                    } catch (\Throwable $e) {
                        Log::warning('항목 선언 정리 실패 (uninstall)', ['plugin' => $plugin->getIdentifier(), 'error' => $e->getMessage()]);
                        LifecycleWarnings::current()->add('cleanup', $plugin->getIdentifier(), $e->getMessage());
                    }

                    // 알림 정의/템플릿도 data 옵션 선택 시 제거 — 헬퍼가 정의의 템플릿을 명시적으로 지운다(DB CASCADE 비의존)
                    if (Schema::hasTable('notification_definitions')) {
                        try {
                            app(NotificationSyncHelper::class)
                                ->cleanupStaleDefinitions('plugin', $plugin->getIdentifier(), []);
                        } catch (\Throwable $e) {
                            Log::warning('알림 정의 정리 실패 (uninstall plugin)', [
                                'plugin' => $plugin->getIdentifier(),
                                'error' => $e->getMessage(),
                            ]);
                            LifecycleWarnings::current()->add('cleanup', $plugin->getIdentifier(), $e->getMessage());
                        }
                    }

                    // 스케줄도 data 옵션 선택 시 이력과 함께 제거 (7.2.0 — 비활성·데이터 보존 제거는 행을 남긴다)
                    if (Schema::hasTable('schedules')) {
                        try {
                            app(ExtensionScheduleSyncHelper::class)
                                ->cleanupSchedulesForExtension(ExtensionOwnerType::Plugin, $plugin->getIdentifier());
                        } catch (\Throwable $e) {
                            Log::warning('스케줄 정리 실패 (uninstall plugin)', [
                                'plugin' => $plugin->getIdentifier(),
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                }

                // 플러그인 레이아웃 영구 삭제
                $this->deletePluginLayouts($plugin->getIdentifier());

                // 플러그인 레이아웃 확장 영구 삭제
                $this->deleteLayoutExtensions($plugin);

                // 데이터베이스에서 플러그인 정보 제거
                $this->pluginRepository->deleteByIdentifier($plugin->getIdentifier());
            }

            DB::commit();

            // 트랜잭션 외부에서 실행
            if ($result) {
                // 플러그인 상태 캐시 무효화 — DB 에서 플러그인 행을 지운 직후(커밋 직후)에 둔다.
                // 뒤따르는 굽기(오토로드 갱신 내 훅 캐시 재생성, RouteCacheHelper::rebuild())가
                // 캐시된 활성 플러그인 목록을 읽으므로, 여기서 비우지 않으면 이미 제거된
                // 플러그인이 목록에 남은 채로 라우트·훅이 박제된다.
                self::invalidatePluginStatusCache();

                // 플러그인 설정 디렉토리 삭제 (deleteData 옵션이 true인 경우)
                if ($deleteData) {
                    // 플러그인 설정·저장소 폴더 삭제 전후 훅 — 「데이터도 삭제」 제거에서만 난다(설치 실패 롤백은 내지 않는다, 7.2.2)
                    HookManager::doAction('core.plugin_settings.before_delete_directory', $plugin->getIdentifier());
                    // 원격 디스크의 플러그인 폴더 삭제 — 실패는 수명주기 경고로 남기고 제거를 계속한다
                    ExtensionRemoteStorageCleanup::purge($plugin, 'plugin', $remoteDisks);
                    $this->deletePluginSettingsDirectory($plugin);
                    HookManager::doAction('core.plugin_settings.after_delete_directory', $plugin->getIdentifier());
                    // Composer vendor 디렉토리 및 composer.lock 삭제
                    $this->deleteVendorDirectory('plugins', $plugin->getIdentifier());
                }

                // 오토로드 병합 실행
                $onProgress?->__invoke('autoload', __('extensions.progress.autoload'));
                $this->extensionManager->updateComposerAutoload();

                // 플러그인 다국어 데이터가 변경되므로 템플릿 언어 캐시 삭제
                $onProgress?->__invoke('cache', __('extensions.progress.cache_delete'));
                $this->clearAllTemplateLanguageCaches();

                // 플러그인 routes 데이터가 변경되므로 템플릿 routes 캐시 삭제
                $this->clearAllTemplateRoutesCaches();

                // 확장 기능 캐시 버전 증가 (프론트엔드 캐시 무효화)
                $this->incrementExtensionCacheVersion();
                RouteCacheHelper::rebuild();

                // 플러그인 자체 캐시 전체 정리
                $this->flushPluginCache($plugin);

                // 확장 미들웨어 인덱스 무효화 — 제거된 플러그인의 미들웨어가 게이트 매칭에서 즉시 제외.
                ExtensionMiddlewareRegistry::flush();

                // 활성 플러그인 디렉토리 전체 삭제 (_pending/_bundled에 원본 보존되므로 재설치 가능)
                $onProgress?->__invoke('files', __('extensions.progress.delete_files'));
                $preservedBackups = ExtensionPendingHelper::deleteExtensionDirectory(
                    $this->pluginsPath,
                    $plugin->getIdentifier()
                );

                // 메모리에서 플러그인 제거
                unset($this->plugins[$plugin->getIdentifier()]);
            }
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }

        // 정규 훅 — CLI·어드민 UI 공통 단일 발화(공개 #138). 성공 분기 **밖**에서 발화한다: 구독자가
        // 3번째 인자 $result 로 실패도 기록한다(활동 로그). 인자 순서 (id, deleteData, result)는
        // 모듈·템플릿과 다르지만 기존 구독 계약이라 유지한다.
        HookManager::doAction('core.plugins.after_uninstall', $pluginName, $deleteData, $result);

        return $result;
    }

    /**
     * 지정된 이름의 플러그인 인스턴스를 반환합니다.
     *
     * @param  string  $pluginName  플러그인명
     * @return PluginInterface|null 플러그인 인스턴스 또는 null
     */
    public function getPlugin(string $pluginName): ?PluginInterface
    {
        return $this->plugins[$pluginName] ?? null;
    }

    /**
     * 로드된 모든 플러그인 인스턴스들을 반환합니다.
     *
     * @return array 모든 플러그인 배열
     */
    public function getAllPlugins(): array
    {
        return $this->plugins;
    }

    /**
     * 플러그인의 버전을 반환합니다.
     *
     * 설치된 플러그인의 경우 DB에서, 미설치 플러그인의 경우 plugin.php에서 버전을 조회합니다.
     *
     * @param  string  $identifier  플러그인 식별자 (예: sirsoft-payment)
     * @return string|null 버전 문자열 또는 null (플러그인이 없는 경우)
     */
    public function getPluginVersion(string $identifier): ?string
    {
        // 먼저 DB에서 조회 (설치된 플러그인)
        $plugin = $this->pluginRepository->findByIdentifier($identifier);
        if ($plugin) {
            return $plugin->version;
        }

        // DB에 없으면 로드된 플러그인 인스턴스에서 조회
        foreach ($this->plugins as $plugin) {
            if ($plugin->getIdentifier() === $identifier) {
                return $plugin->getVersion();
            }
        }

        return null;
    }

    /**
     * 설치되지 않은 플러그인들을 반환합니다 (목록용 간소화된 정보).
     *
     * 활성 디렉토리, _pending, _bundled의 미설치 플러그인을 모두 포함합니다.
     *
     * @return array 미설치 플러그인 배열
     */
    public function getUninstalledPlugins(): array
    {
        $this->ensurePendingAndBundledLoaded();

        $uninstalledPlugins = [];
        // 캐시된 설치된 플러그인 identifier 목록 활용
        // 진행 중 상태에 멈춘 행도 미설치가 아니다 — 목록에 같은 확장이 두 번 나오지 않게(7.1.1 출시 전)
        $installedPluginIdentifiers = array_values(array_unique([...self::getInstalledPluginIdentifiers(), ...self::getRecordedPluginIdentifiers()]));
        $locale = app()->getLocale();

        // 1. 활성 디렉토리의 미설치 플러그인
        foreach ($this->plugins as $name => $plugin) {
            if (! in_array($plugin->getIdentifier(), $installedPluginIdentifiers)) {
                $identifier = $plugin->getIdentifier();

                // 에셋 정보 수집 (API URL 경로 포함)
                $assets = null;
                if ($plugin->hasAssets()) {
                    $builtPaths = $plugin->getBuiltAssetPaths();
                    $loadingConfig = $plugin->getAssetLoadingConfig();

                    if (isset($builtPaths['js']) || isset($builtPaths['css'])) {
                        $assets = [
                            'js' => isset($builtPaths['js']) ? AssetUrl::pluginAsset($identifier, $builtPaths['js'], $plugin->getVersion()) : null,
                            'css' => isset($builtPaths['css']) ? AssetUrl::pluginAsset($identifier, $builtPaths['css'], $plugin->getVersion()) : null,
                            'priority' => $loadingConfig['priority'] ?? 100,
                        ];
                    }
                }

                $uninstalledPlugins[$name] = [
                    'identifier' => $identifier,
                    'vendor' => $plugin->getVendor(),
                    'name' => $this->getLocalizedValue($plugin->getName(), $locale),
                    'version' => $plugin->getVersion(),
                    'description' => $this->getLocalizedValue($plugin->getDescription(), $locale),
                    'dependencies' => $this->enrichDependencies($plugin->getDependencies()),
                    'integrations' => $this->enrichIntegrations($plugin->getIntegrationConstraints()),
                    // 다른 확장에 공개하는 PHP 표면 — 확장 상세 「공개 API」 칸
                    'public_api' => $plugin->getPublicApi(),
                    'requires_core' => $plugin->getRequiredCoreVersion(),
                    'status' => 'uninstalled',
                    'is_pending' => false,
                    'is_bundled' => false,
                    'hidden' => $plugin->isHidden(),
                    ...$this->resolveIconFields($identifier, $plugin->getVersion()),
                    'has_settings' => $plugin->hasSettings(),
                    'settings_route' => $plugin->getSettingsRoute(),
                    'assets' => $assets,
                ];
            }
        }

        // 2. _pending 디렉토리의 미설치 플러그인
        foreach ($this->pendingPlugins as $identifier => $metadata) {
            if (! in_array($identifier, $installedPluginIdentifiers) && ! isset($uninstalledPlugins[$identifier])) {
                $uninstalledPlugins[$identifier] = [
                    'identifier' => $identifier,
                    'vendor' => $metadata['vendor'] ?? '',
                    'name' => $this->getLocalizedValue($metadata['name'] ?? $identifier, $locale),
                    'version' => $metadata['version'] ?? '0.0.0',
                    'description' => $this->getLocalizedValue($metadata['description'] ?? '', $locale),
                    'dependencies' => $this->enrichDependencies($metadata['dependencies'] ?? []),
                    'integrations' => $this->enrichIntegrations($metadata['integrations'] ?? []),
                    // 다른 확장에 공개하는 PHP 표면 — 확장 상세 「공개 API」 칸
                    'public_api' => PublicApiManifest::normalize($metadata['public_api'] ?? null, 'Plugins\\'.ExtensionManager::directoryToNamespace($identifier)),
                    'requires_core' => $metadata['g7_version'] ?? null,
                    'status' => 'uninstalled',
                    'is_pending' => true,
                    'is_bundled' => false,
                    'hidden' => (bool) ($metadata['hidden'] ?? false),
                    ...$this->resolveIconFields($identifier, $metadata['version'] ?? '0.0.0'),
                    'has_settings' => false,
                    'settings_route' => null,
                    'assets' => null,
                ];
            }
        }

        // 3. _bundled 디렉토리의 미설치 플러그인
        foreach ($this->bundledPlugins as $identifier => $metadata) {
            if (! in_array($identifier, $installedPluginIdentifiers) && ! isset($uninstalledPlugins[$identifier])) {
                $uninstalledPlugins[$identifier] = [
                    'identifier' => $identifier,
                    'vendor' => $metadata['vendor'] ?? '',
                    'name' => $this->getLocalizedValue($metadata['name'] ?? $identifier, $locale),
                    'version' => $metadata['version'] ?? '0.0.0',
                    'description' => $this->getLocalizedValue($metadata['description'] ?? '', $locale),
                    'dependencies' => $this->enrichDependencies($metadata['dependencies'] ?? []),
                    'integrations' => $this->enrichIntegrations($metadata['integrations'] ?? []),
                    // 다른 확장에 공개하는 PHP 표면 — 확장 상세 「공개 API」 칸
                    'public_api' => PublicApiManifest::normalize($metadata['public_api'] ?? null, 'Plugins\\'.ExtensionManager::directoryToNamespace($identifier)),
                    'requires_core' => $metadata['g7_version'] ?? null,
                    'status' => 'uninstalled',
                    'is_pending' => false,
                    'is_bundled' => true,
                    'hidden' => (bool) ($metadata['hidden'] ?? false),
                    ...$this->resolveIconFields($identifier, $metadata['version'] ?? '0.0.0'),
                    'has_settings' => false,
                    'settings_route' => null,
                    'assets' => null,
                ];
            }
        }

        return $uninstalledPlugins;
    }

    /**
     * 설치된 플러그인 정보를 데이터베이스 레코드와 함께 반환합니다 (목록용 간소화된 정보).
     *
     * 업데이트 관련 필드(update_available, latest_version, file_version, github_url)를 포함합니다.
     *
     * @return array 설치된 플러그인 배열
     */
    public function getInstalledPluginsWithDetails(): array
    {
        $this->ensurePendingAndBundledLoaded();

        $installedPlugins = [];
        $pluginRecords = $this->pluginRepository->getAllKeyedByIdentifier();
        $locale = app()->getLocale();

        foreach ($this->plugins as $name => $plugin) {
            $identifier = $plugin->getIdentifier();
            if ($pluginRecords->has($identifier)) {
                $record = $pluginRecords->get($identifier);

                // 에셋 정보 수집 (API URL 경로 포함)
                $assets = null;
                if ($plugin->hasAssets()) {
                    $builtPaths = $plugin->getBuiltAssetPaths();
                    $loadingConfig = $plugin->getAssetLoadingConfig();

                    if (isset($builtPaths['js']) || isset($builtPaths['css'])) {
                        $assets = [
                            'js' => isset($builtPaths['js']) ? AssetUrl::pluginAsset($identifier, $builtPaths['js'], $plugin->getVersion()) : null,
                            'css' => isset($builtPaths['css']) ? AssetUrl::pluginAsset($identifier, $builtPaths['css'], $plugin->getVersion()) : null,
                            'priority' => $loadingConfig['priority'] ?? 100,
                        ];
                    }
                }

                // 업데이트 감지: GitHub URL이 있으면 DB latest_version 비교, 없으면 파일 버전 비교
                $fileVersion = $plugin->getVersion();
                $updateAvailable = $record->update_available ?? false;
                $latestVersion = $record->latest_version ?? null;

                // update_available이 true인데 latest_version이 null이면 _bundled 버전으로 보완
                if ($updateAvailable && $latestVersion === null) {
                    $bundledVersion = $this->bundledPlugins[$identifier]['version'] ?? null;
                    if ($bundledVersion === null) {
                        $bundledMeta = ExtensionPendingHelper::loadBundledExtensions($this->pluginsPath, 'plugin.json');
                        $bundledVersion = $bundledMeta[$identifier]['version'] ?? null;
                    }
                    $latestVersion = $bundledVersion ?? $fileVersion;
                }

                $nameJson = $record->name ?: $plugin->getName();
                $descriptionJson = $record->description ?: $plugin->getDescription();
                $installedPlugins[$name] = [
                    'identifier' => $identifier,
                    'vendor' => $plugin->getVendor(),
                    'name' => $this->getLocalizedValue($nameJson, $locale),
                    'version' => $record->version,
                    'description' => $this->getLocalizedValue($descriptionJson, $locale),
                    'dependencies' => $this->enrichDependencies($plugin->getDependencies()),
                    'integrations' => $this->enrichIntegrations($plugin->getIntegrationConstraints()),
                    // 다른 확장에 공개하는 PHP 표면 — 확장 상세 「공개 API」 칸
                    'public_api' => $plugin->getPublicApi(),
                    'requires_core' => $plugin->getRequiredCoreVersion(),
                    'status' => $record->status,
                    // 멈춘 업데이트(updating 이 10분 넘게 남고 잠금이 빔) — 관리자 카드가 정리·활성화 단추를 보인다
                    'stuck_update' => StuckUpdateRecovery::isStuck('plugin', $identifier, $record),
                    'update_available' => $updateAvailable,
                    'latest_version' => $latestVersion,
                    'file_version' => $fileVersion,
                    'update_source' => $record->update_source ?? null,
                    // 설치·업데이트 때 받은 패키지의 서명 검증 결과 (7.2.0, 이 칸 전 설치는 null)
                    'integrity_status' => $record->integrity_status ?? null,
                    'integrity_key_id' => $record->integrity_key_id ?? null,
                    // 업데이트 대상 버전의 코어 호환 — 업데이트 창의 경고·강제 업데이트 체크가 읽는다(업데이트가 있을 때만).
                    ...($updateAvailable ? $this->buildUpdateCompatibilityFields($this->resolveUpdateTargetRequiredCoreVersion(
                        $record->update_source ?? null,
                        $this->findBundledPluginManifest($identifier),
                        $plugin->getRequiredCoreVersion()
                    )) : []),
                    // 업데이트 대상 판이 요구하는 의존·연동 중 지금 못 미치는 것 — 업데이트 창이 실행 전에 알린다(업데이트가 있을 때만).
                    // 판정은 업데이트 뒤 완료 문구의 경고·안내와 같다. GitHub 출처라 대상 판 manifest 를 모르면 null.
                    ...($updateAvailable ? $this->buildUpdateTargetRequirementFields($this->resolveUpdateTargetManifest(
                        $record->update_source ?? null,
                        $this->findBundledPluginManifest($identifier),
                        $latestVersion
                    )) : []),
                    'github_url' => $plugin->getGithubUrl(),
                    'github_changelog_url' => $record->github_changelog_url ?? null,
                    'hidden' => $plugin->isHidden(),
                    ...$this->resolveIconFields($identifier, $record->version),
                    'has_settings' => $plugin->hasSettings(),
                    'settings_route' => $plugin->getSettingsRoute(),
                    'assets' => $assets,
                ];
            }
        }

        return $installedPlugins;
    }

    /**
     * 플러그인 상세 정보를 반환합니다.
     *
     * @param  string  $pluginName  플러그인명
     * @return array|null 플러그인 정보 배열 또는 null
     */
    public function getPluginInfo(string $pluginName): ?array
    {
        $plugin = $this->getPlugin($pluginName);

        // 활성 디렉토리에 없으면 pending/bundled 메타데이터에서 폴백
        if (! $plugin) {
            return $this->getPluginInfoFromMetadata($pluginName);
        }

        $identifier = $plugin->getIdentifier();
        $pluginRecord = $this->pluginRepository->findByIdentifier($identifier);
        $locale = app()->getLocale();
        $metadata = $plugin->getMetadata();
        $isInstalled = (bool) $pluginRecord;

        // 에셋 정보 수집 (API URL 경로 포함 - 활성화 시 프론트엔드에서 사용)
        $assets = null;
        if ($plugin->hasAssets()) {
            $builtPaths = $plugin->getBuiltAssetPaths();
            $loadingConfig = $plugin->getAssetLoadingConfig();

            if (isset($builtPaths['js']) || isset($builtPaths['css'])) {
                $assets = [
                    'js' => isset($builtPaths['js']) ? AssetUrl::pluginAsset($identifier, $builtPaths['js'], $plugin->getVersion()) : null,
                    'css' => isset($builtPaths['css']) ? AssetUrl::pluginAsset($identifier, $builtPaths['css'], $plugin->getVersion()) : null,
                    'priority' => $loadingConfig['priority'] ?? 100,
                ];
            }
        }

        // 다국어 필드는 DB row(applyExtensionManifests 가 활성 언어팩 ja 등을 주입) 우선,
        // 미설치 시 plugin.json 폴백.
        $pluginRecord = $this->pluginRepository->findByIdentifier($identifier);
        $nameJson = $pluginRecord?->name ?: $plugin->getName();
        $descriptionJson = $pluginRecord?->description ?: $plugin->getDescription();

        return [
            'identifier' => $identifier,
            'vendor' => $plugin->getVendor(),
            'name' => $this->getLocalizedValue($nameJson, $locale),
            // 판은 DB 기록(설치가 끝난 판)을 앞세운다 — 판 전환이 끝나지 않은 확장(파일은 새 판, 정리가 기록 판을 시작 판으로 되돌림)의
            // 활성화 응답이 파일 판을 내면 목록·카드(DB 판 + 「업데이트 있음」)와 어긋났다. 파일 판은 file_version 칸으로 따로 낸다.
            'version' => $pluginRecord?->version ?: $plugin->getVersion(),
            'file_version' => $plugin->getVersion(),
            'update_available' => (bool) ($pluginRecord?->update_available ?? false),
            'latest_version' => $pluginRecord?->latest_version,
            'update_source' => $pluginRecord?->update_source,
            // 설치·업데이트 때 받은 패키지의 서명 검증 결과 (7.2.0, 이 칸 전 설치는 null)
            'integrity_status' => $pluginRecord?->integrity_status,
            'integrity_key_id' => $pluginRecord?->integrity_key_id,
            'description' => $this->getLocalizedValue($descriptionJson, $locale),
            'github_url' => $plugin->getGithubUrl(),
            'metadata' => $metadata,
            'requires_core' => $plugin->getRequiredCoreVersion(),
            'dependencies' => $this->enrichDependencies($plugin->getDependencies()),
            'integrations' => $this->enrichIntegrations($plugin->getIntegrationConstraints()),
            // 다른 확장에 공개하는 PHP 표면 — 확장 상세 「공개 API」 칸
            'public_api' => $plugin->getPublicApi(),
            // 선언은 {name, description, categories} 계층이지만 상세 창은 분류 배열을 그린다 —
            // 모듈 정보(ModuleManager::getModuleInfo)와 같은 모양으로 categories 만 내보낸다.
            'permissions' => $plugin->getPermissions()['categories'] ?? [],
            'roles' => $plugin->getRoles(),
            'config' => $plugin->getConfigValues(),
            'hooks' => $this->normalizeHooksToArray($plugin->getHooks()),
            'license' => $plugin->getLicense(),
            'layouts_count' => $this->countPluginLayoutFiles($pluginName),
            'status' => $pluginRecord ? $pluginRecord->status : 'uninstalled',
            'is_installed' => $isInstalled,
            'has_settings' => $plugin->hasSettings(),
            'settings_route' => $plugin->getSettingsRoute(),
            'assets' => $assets,
            'created_at' => $pluginRecord?->created_at,
            'updated_at' => $pluginRecord?->updated_at,
            ...$this->resolveIconFields($identifier, $plugin->getVersion()),
        ];
    }

    /**
     * 아직 설치되지 않은 플러그인(pending·bundled)의 표시용 정보를 메타데이터에서 읽습니다.
     *
     * 설치 전이라 DB 행이 없어 목록 화면은 이 경로로만 이름·버전·설명을 얻는다. 상세는 PHP 클래스를
     * 임시 로드해야 알 수 있고, 로드가 실패해도 목록이 비지 않도록 축소본을 돌려준다.
     *
     * @param  string  $pluginName  플러그인 식별자
     * @return array<string, mixed>|null 플러그인 정보, pending·bundled 어느 쪽도 아니면 null
     */
    protected function getPluginInfoFromMetadata(string $pluginName): ?array
    {
        $this->ensurePendingAndBundledLoaded();

        // pending/bundled 메타데이터 확인
        $isPending = isset($this->pendingPlugins[$pluginName]);
        $isBundled = isset($this->bundledPlugins[$pluginName]);

        if (! $isPending && ! $isBundled) {
            return null;
        }

        $metadata = $isPending ? $this->pendingPlugins[$pluginName] : $this->bundledPlugins[$pluginName];
        $locale = app()->getLocale();

        // PHP 클래스 임시 로드 시도 (permissions, roles, hooks 등 상세 정보 획득)
        $plugin = $this->tryLoadPluginInstance($pluginName, $isPending);

        if ($plugin) {
            // 인스턴스 기반 상세 정보 반환 (활성 플러그인과 동일 수준)
            $pluginMetadata = $plugin->getMetadata();

            return [
                'identifier' => $plugin->getIdentifier(),
                'vendor' => $plugin->getVendor(),
                'name' => $this->getLocalizedValue($plugin->getName(), $locale),
                'version' => $plugin->getVersion(),
                'description' => $this->getLocalizedValue($plugin->getDescription(), $locale),
                'github_url' => $plugin->getGithubUrl(),
                'metadata' => $pluginMetadata,
                'requires_core' => $plugin->getRequiredCoreVersion(),
                'dependencies' => $this->enrichDependencies($plugin->getDependencies()),
                'integrations' => $this->enrichIntegrations($plugin->getIntegrationConstraints()),
                // 다른 확장에 공개하는 PHP 표면 — 확장 상세 「공개 API」 칸
                'public_api' => $plugin->getPublicApi(),
                'permissions' => $plugin->getPermissions()['categories'] ?? [],
                'roles' => $plugin->getRoles(),
                'config' => $plugin->getConfigValues(),
                'hooks' => $this->normalizeHooksToArray($plugin->getHooks()),
                'license' => $plugin->getLicense() ?? $metadata['license'] ?? null,
                'layouts_count' => 0,
                'status' => 'uninstalled',
                'is_installed' => false,
                'has_settings' => $plugin->hasSettings(),
                'settings_route' => $plugin->getSettingsRoute(),
                'assets' => null,
                'created_at' => null,
                'updated_at' => null,
                ...$this->resolveIconFields($plugin->getIdentifier(), $plugin->getVersion()),
            ];
        }

        // PHP 클래스 로드 실패 시 JSON 메타데이터 기반 폴백
        return $this->buildPluginInfoFromManifest($pluginName, $metadata, $locale);
    }

    /**
     * 설치·의존 판정용 플러그인 정보를 manifest(plugin.json)만으로 반환합니다.
     *
     * 활성 인스턴스가 있으면(부팅 때 PSR-4 가 등록된 설치본) 상세 조회와 같은 값을 돌려준다. 미설치(pending·bundled)
     * 플러그인은 진입 파일(plugin.php)을 실행하지 않는다 — 진입 클래스가 자기 PSR-4 클래스를 상속하면 이 시점엔 부모를
     * 못 찾고, Composer 가 그 실패를 음성 캐시(missingClasses)에 남겨 같은 프로세스의 이어지는 설치가 「Class not found」
     * 로 죽는다(공개 #159). 진입 파일이 자체 vendor 를 부르면 `_bundled` 경로 오토로더를 먼저 선언해 설치 마지막 단계가
     * 「Cannot declare class」 로도 죽는다. 설치 판정이 읽는 이름·버전·의존·연동은 원래 manifest 가 SSoT 다.
     *
     * @param  string  $pluginName  플러그인 식별자
     * @return array<string, mixed>|null 플러그인 정보, 활성·pending·bundled 어디에도 없으면 null
     */
    public function getPluginManifestInfo(string $pluginName): ?array
    {
        if ($this->getPlugin($pluginName)) {
            return $this->getPluginInfo($pluginName);
        }

        $this->ensurePendingAndBundledLoaded();

        $metadata = $this->pendingPlugins[$pluginName] ?? $this->bundledPlugins[$pluginName] ?? null;
        if ($metadata === null) {
            return null;
        }

        return $this->buildPluginInfoFromManifest($pluginName, $metadata, app()->getLocale());
    }

    /**
     * 미설치 플러그인의 manifest 메타데이터로 정보 배열을 만듭니다.
     *
     * @param  string  $pluginName  플러그인 식별자
     * @param  array<string, mixed>  $metadata  plugin.json 메타데이터
     * @param  string  $locale  표시 로케일
     * @return array<string, mixed> 플러그인 정보
     */
    protected function buildPluginInfoFromManifest(string $pluginName, array $metadata, string $locale): array
    {
        return [
            'identifier' => $metadata['identifier'] ?? $pluginName,
            'vendor' => $metadata['vendor'] ?? '',
            'name' => $this->getLocalizedValue($metadata['name'] ?? $pluginName, $locale),
            'version' => $metadata['version'] ?? '0.0.0',
            'description' => $this->getLocalizedValue($metadata['description'] ?? '', $locale),
            'github_url' => $metadata['github_url'] ?? null,
            'metadata' => $metadata,
            'requires_core' => $metadata['g7_version'] ?? null,
            'dependencies' => $this->enrichDependencies($metadata['dependencies'] ?? []),
            'integrations' => $this->enrichIntegrations($metadata['integrations'] ?? []),
            // 다른 확장에 공개하는 PHP 표면 — 확장 상세 「공개 API」 칸
            'public_api' => PublicApiManifest::normalize($metadata['public_api'] ?? null, 'Plugins\\'.ExtensionManager::directoryToNamespace($metadata['identifier'] ?? $pluginName)),
            'permissions' => $metadata['permissions']['categories'] ?? $metadata['permissions'] ?? [],
            'roles' => $metadata['roles'] ?? [],
            'config' => $metadata['config'] ?? [],
            'hooks' => $this->normalizeHooksToArray($metadata['hooks'] ?? []),
            'license' => $metadata['license'] ?? null,
            'layouts_count' => 0,
            'status' => 'uninstalled',
            'is_installed' => false,
            'has_settings' => false,
            'settings_route' => null,
            'assets' => null,
            'created_at' => null,
            'updated_at' => null,
            ...$this->resolveIconFields($metadata['identifier'] ?? $pluginName, $metadata['version'] ?? '0.0.0'),
        ];
    }

    /**
     * 연관 배열(키-값) 형태의 훅 목록을 인덱스 배열로 변환합니다.
     *
     * getHooks()가 ['hook.name' => ['type' => 'action', ...]] 형태를 반환하면
     * 프론트엔드에서 .filter(), .length 등을 사용할 수 있도록
     * [['name' => 'hook.name', 'type' => 'action', ...]] 형태로 변환합니다.
     *
     * @param  array  $hooks  훅 배열 (연관 또는 인덱스)
     * @return array 인덱스 배열로 변환된 훅 목록
     */
    protected function normalizeHooksToArray(array $hooks): array
    {
        if (empty($hooks)) {
            return [];
        }

        // 이미 인덱스 배열이면 그대로 반환
        if (array_is_list($hooks)) {
            return $hooks;
        }

        // 연관 배열 → 인덱스 배열 변환 (키를 'name' 필드로 이동)
        $normalized = [];
        foreach ($hooks as $hookName => $hookData) {
            $normalized[] = array_merge(['name' => $hookName], $hookData);
        }

        return $normalized;
    }

    /**
     * pending/bundled 디렉토리에서 플러그인 PHP 클래스를 임시 로드합니다.
     *
     * 상세 정보 조회 시에만 사용되며, 주 배열($this->plugins)에는 등록하지 않습니다.
     *
     * @param  string  $pluginName  플러그인명
     * @param  bool  $isPending  pending 디렉토리 여부
     * @return PluginInterface|null 플러그인 인스턴스 또는 null
     */
    protected function tryLoadPluginInstance(string $pluginName, bool $isPending): ?PluginInterface
    {
        $subDir = $isPending ? '_pending' : '_bundled';
        $pluginFile = $this->pluginsPath.'/'.$subDir.'/'.$pluginName.'/plugin.php';

        if (! File::exists($pluginFile)) {
            return null;
        }

        $namespace = $this->convertDirectoryToNamespace($pluginName);
        $pluginClass = "Plugins\\{$namespace}\\Plugin";

        try {
            // 같은 플러그인의 활성 디렉토리 사본이 이미 로드돼 있으면 `_bundled`/`_pending`
            // 파일을 그대로 require 할 수 없다 — 같은 FQN 을 두 번 선언하게 되어
            // "Cannot declare class ..., because the name is already in use" 로 죽는다.
            // 이것은 Error 라 아래 catch(\Exception) 에 걸리지 않아 프로세스가 그대로 종료된다.
            //
            // 파일 내용을 임시 클래스명으로 eval 해 번들 쪽 메타데이터를 얻는다.
            if (class_exists($pluginClass, false)) {
                return $this->evalFreshPlugin($pluginFile, $pluginClass, dirname($pluginFile));
            }

            require_once $pluginFile;

            if (class_exists($pluginClass)) {
                $plugin = new $pluginClass;
                if ($plugin instanceof PluginInterface) {
                    return $plugin;
                }
            } else {
                // 진입 파일은 있는데 클래스가 없다(네임스페이스 오타 등) — 번들 목록에서 조용히 빠지지 않게 경고 (7.1.3)
                Log::warning('plugin.php 는 있지만 플러그인 클래스를 찾을 수 없어 번들 정보를 읽지 않았습니다', [
                    'plugin' => $pluginName,
                    'expected_class' => $pluginClass,
                    'pending' => $isPending,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning("Failed to load bundled plugin instance for {$pluginName}: ".$e->getMessage());
        }

        return null;
    }

    /**
     * 다국어 값 추출 헬퍼 메서드
     *
     * @param  mixed  $value  추출할 값 (문자열 또는 배열)
     * @param  string|null  $locale  로케일 (null이면 현재 로케일)
     * @return string 추출된 값
     */
    protected function getLocalizedValue($value, ?string $locale = null): string
    {
        $locale = $locale ?? app()->getLocale();

        // 문자열인 경우 그대로 반환
        if (is_string($value)) {
            return $value;
        }

        // 배열인 경우 로케일에 맞는 값 반환
        if (is_array($value)) {
            // 요청 언어 → 사이트 기본 언어 → 영어 → 첫 번째 값 → 빈 문자열 (공개 #148)
            return LocalizedValue::pick($value, $locale) ?? '';
        }

        return '';
    }

    /**
     * 문자열을 다국어 배열로 변환 (역호환성)
     *
     * @param  mixed  $value  변환할 값 (문자열 또는 배열)
     * @return array 다국어 배열
     */
    protected function convertToMultilingual($value): array
    {
        // 이미 배열인 경우 그대로 반환
        if (is_array($value)) {
            return $value;
        }

        // 문자열인 경우 모든 지원 언어로 변환
        if (is_string($value)) {
            $locales = config('app.translatable_locales', ['ko', 'en']);
            $result = [];
            foreach ($locales as $locale) {
                $result[$locale] = $value;
            }

            return $result;
        }

        // 그 외의 경우 빈 배열
        $locales = config('app.translatable_locales', ['ko', 'en']);
        $result = [];
        foreach ($locales as $locale) {
            $result[$locale] = '';
        }

        return $result;
    }

    /**
     * 플러그인이 선언한 의존성이 모두 충족됐는지 확인하고, 아니면 예외로 세웁니다.
     *
     * 선언은 `['modules' => [...], 'plugins' => [...]]` 중첩 구조라 타입별로 순회한다 — 이름만
     * 보면 같은 식별자를 가진 다른 종류의 확장을 충족으로 오판한다.
     *
     * @param  PluginInterface  $plugin  검사 대상 플러그인
     * @return void 반환값 없음
     *
     * @throws \Exception 충족되지 않은 의존성이 하나라도 있을 때
     */
    protected function checkDependencies(PluginInterface $plugin): void
    {
        // 활성 여부 + 버전 제약까지 본다 (템플릿 의존성 검사와 같은 기준 — ChecksDependencyVersions)
        $unmetDependencies = $this->unmetDependencyMessages($plugin->getDependencies(), 'plugins');

        if (! empty($unmetDependencies)) {
            // 사용자가 고칠 수 있는 설치 거절이다 — \RuntimeException 이라야 서비스가 도메인 실패(422)로 승격한다.
            // 맨 \Exception 은 「수동 설치」 응답을 서버 오류(500)로 만들었다(2차 브라우저 실측 D28).
            throw new \RuntimeException(implode("\n", $unmetDependencies));
        }
    }

    /**
     * 선택 연동 선언(`integrations`)을 화면 표시용으로 보강합니다.
     *
     * @param  mixed  $integrations  manifest 의 integrations 값
     * @return array<int, array<string, mixed>> 보강된 연동 목록
     */
    protected function enrichIntegrations(mixed $integrations): array
    {
        return DependencyEnricher::enrichIntegrations($integrations);
    }

    /**
     * 의존성 배열을 상세 정보로 변환합니다.
     *
     * 단순 문자열 배열을 identifier, name, type 포함 배열로 변환
     *
     * @param  array  $dependencies  의존성 문자열 배열 (모듈/플러그인 identifier)
     * @return array 의존성 상세 정보 배열
     */
    protected function enrichDependencies(array $dependencies): array
    {
        return DependencyEnricher::enrich($dependencies);
    }

    /**
     * 플러그인의 마이그레이션 파일들을 실행합니다.
     *
     * @param  PluginInterface  $plugin  마이그레이션을 실행할 플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function runMigrations(PluginInterface $plugin): void
    {
        $migrations = $plugin->getMigrations();
        $basePath = base_path();

        foreach ($migrations as $migration) {
            // 절대 경로를 상대 경로로 변환 (Laravel migrate는 상대 경로만 지원)
            $relativePath = str_replace($basePath.DIRECTORY_SEPARATOR, '', $migration);
            // Windows 경로 구분자를 Unix 스타일로 변환
            $relativePath = str_replace('\\', '/', $relativePath);

            Artisan::call('migrate', [
                '--path' => $relativePath,
                '--force' => true,
            ]);
        }
    }

    /**
     * 플러그인의 동적 데이터를 정리합니다.
     *
     * 플러그인이 런타임에 생성한 동적 테이블, 파일 등을 삭제합니다.
     * 마이그레이션 롤백 전에 호출되어 메타 테이블이 아직 존재하는 상태에서 실행됩니다.
     * 삭제 실패 시에도 언인스톨 프로세스는 계속 진행됩니다.
     *
     * @param  PluginInterface  $plugin  플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function cleanupDynamicPluginData(PluginInterface $plugin): void
    {
        try {
            $tables = $plugin->getDynamicTables();
        } catch (\Exception $e) {
            Log::error('플러그인 동적 테이블 목록 조회 실패 (언인스톨 계속 진행)', [
                'plugin' => $plugin->getIdentifier(),
                'error' => $e->getMessage(),
            ]);
            LifecycleWarnings::current()->add('cleanup', $plugin->getIdentifier(), $e->getMessage());

            return;
        }

        if (empty($tables)) {
            return;
        }

        $droppedCount = 0;
        $failedCount = 0;

        foreach ($tables as $table) {
            try {
                Schema::dropIfExists($table);
                $droppedCount++;
            } catch (\Exception $e) {
                $failedCount++;
                Log::error('플러그인 동적 테이블 삭제 실패 (계속 진행)', [
                    'plugin' => $plugin->getIdentifier(),
                    'table' => $table,
                    'error' => $e->getMessage(),
                ]);
                LifecycleWarnings::current()->add('cleanup', (string) $table, $e->getMessage());
            }
        }

        Log::info('플러그인 동적 테이블 정리 완료', [
            'plugin' => $plugin->getIdentifier(),
            'total' => count($tables),
            'dropped' => $droppedCount,
            'failed' => $failedCount,
        ]);
    }

    /**
     * 플러그인의 마이그레이션을 롤백합니다 (테이블 삭제).
     *
     * 마이그레이션 디렉토리의 파일명을 기반으로 migrations 테이블에서 해당 마이그레이션을 찾아
     * 역순으로 down() 메서드를 실행하여 테이블을 삭제합니다.
     * FK 제약 조건으로 인한 DROP TABLE 실패를 방지하기 위해 롤백 전후로 FK 체크를 비활성화/활성화합니다.
     *
     * @param  PluginInterface  $plugin  롤백할 플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function rollbackMigrations(PluginInterface $plugin): void
    {
        $migrationPaths = $plugin->getMigrations();

        if (empty($migrationPaths)) {
            Log::info('롤백할 마이그레이션이 없습니다.', [
                'plugin' => $plugin->getIdentifier(),
            ]);

            return;
        }

        foreach ($migrationPaths as $migrationPath) {
            // 디렉토리 내 마이그레이션 파일 목록 (역순으로 정렬 - 최신 것부터 롤백)
            $migrationFiles = ExtensionManager::listDirectoryFiles($migrationPath, '.php');

            if (empty($migrationFiles)) {
                Log::info('롤백할 마이그레이션 파일이 없습니다.', [
                    'plugin' => $plugin->getIdentifier(),
                    'path' => $migrationPath,
                ]);

                continue;
            }

            // 파일명 역순 정렬 (최신 마이그레이션부터 롤백)
            rsort($migrationFiles);

            foreach ($migrationFiles as $filePath) {
                try {
                    $this->rollbackSingleMigration($filePath, $plugin->getIdentifier());
                } catch (\Exception $e) {
                    // 개별 마이그레이션 실패 시 로그 기록 후 다음 마이그레이션 계속 진행
                    Log::error('플러그인 개별 마이그레이션 롤백 실패', [
                        'plugin' => $plugin->getIdentifier(),
                        'migration' => basename($filePath),
                        'error' => $e->getMessage(),
                    ]);
                    LifecycleWarnings::current()->add('cleanup', basename($filePath), $e->getMessage());
                }
            }

            Log::info('플러그인 마이그레이션 롤백 완료', [
                'plugin' => $plugin->getIdentifier(),
                'path' => $migrationPath,
                'migration_count' => count($migrationFiles),
            ]);
        }
    }

    /**
     * 단일 마이그레이션 파일을 롤백합니다.
     *
     * @param  string  $filePath  마이그레이션 파일 경로
     * @param  string  $pluginIdentifier  플러그인 식별자 (로깅용)
     * @return void 반환값 없음
     */
    protected function rollbackSingleMigration(string $filePath, string $pluginIdentifier): void
    {
        // 파일명에서 마이그레이션 이름 추출 (확장자 제외)
        $migrationName = pathinfo($filePath, PATHINFO_FILENAME);

        // migrations 테이블에 해당 마이그레이션이 있는지 확인
        $migrationRecord = DB::table('migrations')
            ->where('migration', $migrationName)
            ->first();

        if (! $migrationRecord) {
            Log::info('마이그레이션이 실행되지 않았거나 이미 롤백됨', [
                'plugin' => $pluginIdentifier,
                'migration' => $migrationName,
            ]);

            return;
        }

        try {
            // 마이그레이션 파일 로드 및 down() 실행
            $migration = require $filePath;

            if (method_exists($migration, 'down')) {
                // 개별 down() 실행 전후로 FK 제약 해제/복원 (DROP TABLE 시 FK 에러 방지)
                Schema::disableForeignKeyConstraints();
                try {
                    $migration->down();
                } finally {
                    Schema::enableForeignKeyConstraints();
                }

                // migrations 테이블에서 기록 삭제
                DB::table('migrations')
                    ->where('migration', $migrationName)
                    ->delete();

                Log::info('마이그레이션 롤백 성공', [
                    'plugin' => $pluginIdentifier,
                    'migration' => $migrationName,
                ]);
            } else {
                Log::warning('down() 메서드가 없는 마이그레이션', [
                    'plugin' => $pluginIdentifier,
                    'migration' => $migrationName,
                ]);
            }
        } catch (\Exception $e) {
            Log::error('마이그레이션 롤백 실패', [
                'plugin' => $pluginIdentifier,
                'migration' => $migrationName,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * 플러그인의 역할을 자동으로 생성/동기화합니다.
     *
     * ExtensionRoleSyncHelper를 통해 사용자 커스터마이징을 보존하면서
     * 역할을 안전하게 동기화합니다.
     *
     * @param  PluginInterface  $plugin  역할을 생성할 플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function createPluginRoles(PluginInterface $plugin): void
    {
        $roles = $plugin->getRoles();

        // 활성 언어팩이 plugin 의 roles 다국어 필드(name/description)에 추가 locale 을
        // 주입할 수 있도록 필터 훅 적용 (LanguagePackSeedInjector::injectExtensionRoles 결선).
        $roles = HookManager::applyFilters(
            "plugin.{$plugin->getIdentifier()}.roles.translations",
            $roles,
        );

        $syncHelper = $this->getRoleSyncHelper();

        foreach ($roles as $role) {
            $syncHelper->syncRole(
                identifier: $role['identifier'],
                newName: $role['name'],
                newDescription: $role['description'],
                extensionType: ExtensionOwnerType::Plugin,
                extensionIdentifier: $plugin->getIdentifier(),
                otherAttributes: ['is_active' => true],
            );
        }
    }

    /**
     * 플러그인의 권한을 자동으로 생성/동기화합니다.
     *
     * ExtensionRoleSyncHelper를 통해 사용자 커스터마이징을 보존하면서
     * 권한을 안전하게 동기화하고, stale 권한을 정리합니다.
     *
     * @param  PluginInterface  $plugin  권한을 생성할 플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function createPluginPermissions(PluginInterface $plugin): void
    {
        $permissionConfig = $plugin->getPermissions();
        $pluginIdentifier = $plugin->getIdentifier();

        // 활성 언어팩이 권한 트리(plugin/categories/permissions 의 name/description) 에 추가
        // locale 을 주입할 수 있도록 필터 훅 적용 (LanguagePackSeedInjector 결선).
        $permissionConfig = HookManager::applyFilters(
            "plugin.{$pluginIdentifier}.permissions.translations",
            $permissionConfig,
        );

        $syncHelper = $this->getRoleSyncHelper();
        $allIdentifiers = [];

        // categories 키가 없으면 권한 없음 (역호환: flat 배열도 무시)
        if (empty($permissionConfig) || ! isset($permissionConfig['categories'])) {
            return;
        }

        // 1레벨: 플러그인 권한 노드 생성
        $pluginName = $permissionConfig['name'] ?? $plugin->getName();
        $pluginDesc = $permissionConfig['description'] ?? $plugin->getDescription();

        if (is_string($pluginName)) {
            $pluginName = array_fill_keys(config('app.translatable_locales', ['ko', 'en']), $pluginName);
        }
        if (is_string($pluginDesc)) {
            $pluginDesc = array_fill_keys(config('app.translatable_locales', ['ko', 'en']), $pluginDesc);
        }

        $pluginNode = $syncHelper->syncPermission(
            identifier: $pluginIdentifier,
            newName: $pluginName,
            newDescription: $pluginDesc,
            extensionType: ExtensionOwnerType::Plugin,
            extensionIdentifier: $pluginIdentifier,
            otherAttributes: [
                'type' => isset($permissionConfig['type'])
                    ? PermissionType::from($permissionConfig['type'])
                    : PermissionType::Admin,
                'order' => 100,
                'parent_id' => null,
            ],
        );
        $allIdentifiers[] = $pluginIdentifier;

        // 2레벨 & 3레벨: 카테고리별 권한 생성
        $categoryOrder = 1;
        foreach ($permissionConfig['categories'] as $categoryData) {
            $categoryIdentifier = $pluginIdentifier.'.'.$categoryData['identifier'];

            $catName = $categoryData['name'];
            $catDesc = $categoryData['description'] ?? $catName;
            if (is_string($catName)) {
                $catName = array_fill_keys(config('app.translatable_locales', ['ko', 'en']), $catName);
            }
            if (is_string($catDesc)) {
                $catDesc = array_fill_keys(config('app.translatable_locales', ['ko', 'en']), $catDesc);
            }

            // 카테고리 type을 하위 권한의 type에서 자동 결정
            $childTypes = collect($categoryData['permissions'] ?? [])
                ->map(fn ($p) => $p['type'] ?? 'admin')
                ->unique();

            $categoryType = ($childTypes->count() === 1 && $childTypes->first() === 'user')
                ? PermissionType::User
                : PermissionType::Admin;

            if (isset($categoryData['type'])) {
                $categoryType = PermissionType::from($categoryData['type']);
            }

            // 2레벨: 카테고리 권한 노드
            $categoryNode = $syncHelper->syncPermission(
                identifier: $categoryIdentifier,
                newName: $catName,
                newDescription: $catDesc,
                extensionType: ExtensionOwnerType::Plugin,
                extensionIdentifier: $pluginIdentifier,
                otherAttributes: [
                    'type' => $categoryType,
                    'order' => $categoryOrder++,
                    'parent_id' => $pluginNode->id,
                ],
            );
            $allIdentifiers[] = $categoryIdentifier;

            // 3레벨: 개별 권한
            $permissionOrder = 1;
            foreach ($categoryData['permissions'] as $permData) {
                $permIdentifier = $categoryIdentifier.'.'.$permData['action'];

                $pName = $permData['name'];
                $pDesc = $permData['description'] ?? $pName;
                if (is_string($pName)) {
                    $pName = array_fill_keys(config('app.translatable_locales', ['ko', 'en']), $pName);
                }
                if (is_string($pDesc)) {
                    $pDesc = array_fill_keys(config('app.translatable_locales', ['ko', 'en']), $pDesc);
                }

                $permissionType = isset($permData['type'])
                    ? PermissionType::from($permData['type'])
                    : PermissionType::Admin;

                $syncHelper->syncPermission(
                    identifier: $permIdentifier,
                    newName: $pName,
                    newDescription: $pDesc,
                    extensionType: ExtensionOwnerType::Plugin,
                    extensionIdentifier: $pluginIdentifier,
                    otherAttributes: [
                        'type' => $permissionType,
                        'order' => $permissionOrder++,
                        'parent_id' => $categoryNode->id,
                    ],
                );
                $allIdentifiers[] = $permIdentifier;
            }
        }

    }

    /**
     * 플러그인의 권한을 지정된 역할에 할당합니다.
     *
     * ExtensionRoleSyncHelper를 통해 이전 할당과 비교하여
     * 제거된 역할 할당만 해제하고, 사용자 수동 추가 할당은 보존합니다.
     *
     * @param  PluginInterface  $plugin  권한을 할당할 플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function assignPermissionsToRoles(PluginInterface $plugin): void
    {
        $permissionConfig = $plugin->getPermissions();
        $pluginIdentifier = $plugin->getIdentifier();

        // 권한→역할 맵 및 전체 권한 식별자 수집
        $permissionRoleMap = [];
        $allPermIdentifiers = [];

        if (isset($permissionConfig['categories'])) {
            // categories 구조: 카테고리별 개별 권한에서 roles 추출
            foreach ($permissionConfig['categories'] as $categoryData) {
                $categoryIdentifier = $pluginIdentifier.'.'.$categoryData['identifier'];

                foreach ($categoryData['permissions'] as $permData) {
                    $permIdentifier = $categoryIdentifier.'.'.$permData['action'];
                    $allPermIdentifiers[] = $permIdentifier;

                    $definedRoles = $permData['roles'] ?? [];
                    if (! empty($definedRoles)) {
                        $permissionRoleMap[$permIdentifier] = $definedRoles;
                    }
                }
            }
        }

        $syncHelper = $this->getRoleSyncHelper();
        $syncHelper->syncAllRoleAssignments(
            permissionRoleMap: $permissionRoleMap,
            allExtensionPermIdentifiers: $allPermIdentifiers,
        );
    }

    /**
     * 플러그인이 선언한 관리자 메뉴를 동기화합니다.
     *
     * 플러그인도 자기 화면을 가질 수 있으므로 `getAdminMenus()` 를 선언할 수 있습니다.
     * 이 동기화가 설치·활성화 시점에만 일어나면, 이미 활성 상태인 사이트가 플러그인을
     * 업데이트해 새 화면을 받아도 메뉴가 만들어지지 않아 그 화면은 주소를 직접 입력해야만
     * 닿을 수 있습니다. 그래서 선언형 산출물 동기화(설치·업데이트 공통 경로)에 포함합니다.
     *
     * helper 의 upsert 패턴을 그대로 쓰므로 재호출은 무해하며(멱등) 운영자 커스터마이징
     * (user_overrides) 도 보존됩니다.
     *
     * @param  PluginInterface  $plugin  메뉴를 동기화할 플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function createPluginMenus(PluginInterface $plugin): void
    {
        if (! method_exists($plugin, 'getAdminMenus')) {
            return;
        }

        $menus = $plugin->getAdminMenus();

        if (empty($menus)) {
            return;
        }

        // 활성 언어팩이 admin_menus 다국어 필드(name 등)에 추가 locale 을 주입할 수 있도록
        // 모듈과 동일한 필터 훅 규약을 적용한다 (LanguagePackSeedInjector 가 결선).
        $menus = HookManager::applyFilters(
            "plugin.{$plugin->getIdentifier()}.admin_menus.translations",
            $menus,
        );

        $helper = app(ExtensionMenuSyncHelper::class);

        foreach ($menus as $menuData) {
            $helper->syncMenuRecursive(
                $menuData,
                ExtensionOwnerType::Plugin,
                $plugin->getIdentifier(),
            );
        }

        // 플러그인이 선언한 역할에 그 역할 권한으로 열 수 있는 메뉴를 붙인다 — 역할·권한 연결 뒤에 돌아야 한다.
        $helper->grantMenusToDeclaredRoles(
            $menus,
            ExtensionOwnerType::Plugin,
            $plugin->getIdentifier(),
            array_column($plugin->getRoles(), 'identifier'),
        );
    }

    /**
     * 플러그인 정의 기준으로 stale 권한·역할을 정리합니다 (완전 동기화 원칙).
     *
     * 메뉴 stale 정리는 비활성화·삭제 시 플러그인 자신이 `cleanupStaleMenus` 로 수행하므로
     * 여기서는 권한·역할만 대상으로 한다.
     * user_overrides 보존 및 `users.role_id` 참조 역할 삭제 차단은 helper 가 담당.
     *
     * @param  PluginInterface  $plugin  정리 기준이 되는 플러그인 정의
     * @return void 반환값 없음
     */
    protected function cleanupStalePluginEntries(PluginInterface $plugin): void
    {
        $roleSyncHelper = $this->getRoleSyncHelper();

        // 1. 권한 stale 정리 (정적 정의 + 동적 식별자 병합)
        //
        // 동적 권한을 보유한 플러그인은 AbstractPlugin::getDynamicPermissionIdentifiers()
        // 를 override 하여 런타임 생성 권한을 보존 대상으로 등록한다.
        // 선언 키는 미리보기(planCleanup)와 같은 함수로 뽑는다 — 판정식 한 벌.
        $expectedPermIds = DeclaredExtensionKeys::permissions($plugin);
        if ($expectedPermIds !== null) {
            $roleSyncHelper->cleanupStalePermissions(
                ExtensionOwnerType::Plugin,
                $plugin->getIdentifier(),
                $expectedPermIds,
            );
        }

        // 2. 역할 stale 정리 (정적 + 동적 병합. 둘 다 비어있으면 skip)
        $declaredRoleIds = DeclaredExtensionKeys::roles($plugin);
        if ($declaredRoleIds !== null) {
            $roleSyncHelper->cleanupStaleRoles(
                ExtensionOwnerType::Plugin,
                $plugin->getIdentifier(),
                $declaredRoleIds,
            );
        }
    }

    /**
     * 플러그인이 선언한 모든 선언형 산출물을 DB 에 동기화합니다.
     *
     * `installPlugin` / `updatePlugin` 트랜잭션 내부에서 호출되어 플러그인 디스크 상태와 DB
     * 를 정합 상태로 유지한다. 외부 진입점으로도 노출되어 코어 업그레이드 사후 보정
     * (`Upgrade_7_0_0_beta_4` 등) 이나 운영자 수동 재시드 도구가 사용 가능.
     *
     * 동기화 대상:
     *   1. 역할 (`getRoles`)
     *   2. 권한 (`getPermissions`)
     *   3. 역할-권한 매핑 (`getRolePermissions`)
     *   4. 관리자 메뉴 (`getAdminMenus`)
     *   5. stale cleanup (현재 선언에 없는 기존 레코드 제거)
     *   6. IDV 정책 (`getIdentityPolicies`)
     *   7. 알림 정의/템플릿 (`getNotificationDefinitions`) — 본인인증 알림 포함.
     *      옛 `getIdentityMessages()` 선언은 7.1.0 부터 여기서 알림 정의로 변환·합류한다(호환층).
     *   8. 예약 작업 (`getSchedules`) — `schedules` 행. 선언에서 빠진 행은 같은 소유 범위에서 정리하되,
     *      선언이 0건이면 정리하지 않는다(데이터 보호). 7.2.0.
     *   9. 항목 집합·항목 선언 (`getFieldSets`·`getFields`) — `field_definitions` 행. 운영자가 만든 항목은 건드리지 않는다. 7.2.0.
     *
     * 각 sync 메서드는 helper 내부의 user_overrides 보존 패턴을 따르므로 정상 환경 재호출
     * 무해 (멱등).
     *
     * @param  PluginInterface  $plugin  대상 플러그인 인스턴스
     * @return void 반환값 없음
     */
    public function syncDeclarativeArtifacts(PluginInterface $plugin): void
    {
        $this->createPluginRoles($plugin);
        $this->createPluginPermissions($plugin);
        $this->assignPermissionsToRoles($plugin);
        $this->createPluginMenus($plugin);
        $this->cleanupStalePluginEntries($plugin);
        $this->syncPluginIdentityPolicies($plugin);
        $this->syncPluginNotificationDefinitions($plugin);
        $this->syncPluginSchedules($plugin);
        $this->syncPluginFieldDefinitions($plugin);
    }

    /**
     * 활성 플러그인 전체를 _bundled 디렉토리에서 fresh-load 하여 declarative sync 를 일괄 호출.
     *
     * 코어 업그레이드 transition 사후 보정용. 이전 코어 버전(예: beta.3)의 활성 dir 에는
     * NEW declaration 인프라(IDV/메시지/알림 등) 가 아직 도입되지 않았으므로 활성 dir
     * fresh-load 는 declaration count 0 을 반환해 시드가 발동하지 않는다. 본 메서드는
     * 새 코어 버전이 _bundled 로 출하한 NEW 코드를 기준으로 declaration 을 재시드해
     * 인프라 초기화 결함을 차단한다.
     *
     * 신규 인프라 도입 시점의 활성 dir 에는 사용자가 거부할 수 있는 OLD declaration 자체가
     * 없으므로 본 보정은 사용자 의지(전역 yes/no/strategy) 와 양립한다. 미래 release 에서
     * 사용자가 플러그인 업데이트를 거부한 케이스는 정상 흐름(ExecuteBundledUpdatesCommand →
     * updatePlugin → syncDeclarativeArtifacts) 이 자동 처리하므로 본 보정의 추가 호출은
     * 무해 (멱등) 하다.
     *
     * _bundled 에 plugin.php 가 부재한 외부 설치 플러그인(GitHub 직접 설치 등) 은 skip.
     *
     * @return array{synced: array<int, string>, skipped: array<int, string>, failed: array<string, string>, deferred: array<string, string>} 동기화 결과 — 성공·건너뜀 식별자, 실패 사유, 새 판에만 있는 클래스 때문에 확장 갱신으로 미룬 식별자 → 클래스
     *
     * @since 7.0.0-beta.4
     */
    public function resyncAllActiveDeclarativeArtifacts(): array
    {
        $synced = [];
        $skipped = [];
        $failed = [];
        $deferred = [];

        foreach (self::getActivePluginIdentifiers() as $identifier) {
            $pluginDir = $this->bundledPluginsPath.DIRECTORY_SEPARATOR.$identifier;
            $pluginFile = $pluginDir.DIRECTORY_SEPARATOR.'plugin.php';

            // _bundled 에 진입점이 없는 외부 설치 플러그인(GitHub 등) 은 skip.
            if (! File::exists($pluginFile)) {
                $skipped[] = $identifier;

                continue;
            }

            try {
                $namespace = $this->convertDirectoryToNamespace($identifier);
                $pluginClass = "Plugins\\{$namespace}\\Plugin";

                if (class_exists($pluginClass, false)) {
                    $plugin = $this->evalFreshPlugin($pluginFile, $pluginClass, $pluginDir);
                } else {
                    require_once $pluginFile;
                    $plugin = class_exists($pluginClass) ? new $pluginClass : null;
                }

                if (! $plugin instanceof PluginInterface) {
                    $failed[$identifier] = 'fresh-load 실패 (클래스 미생성)';

                    continue;
                }

                $this->syncDeclarativeArtifacts($plugin);
                $synced[] = $identifier;
            } catch (\Throwable $e) {
                // 새 판에만 있는 확장 클래스 때문이면 실패가 아니다 — 이어지는 플러그인 갱신이 같은 선언을 새 클래스로 다시 동기화한다
                $pendingClass = PendingBundledExtensionClass::fromMessage(
                    $e->getMessage(),
                    'Plugins',
                    $pluginDir,
                    dirname($this->bundledPluginsPath).DIRECTORY_SEPARATOR.$identifier,
                );

                if ($pendingClass !== null) {
                    $deferred[$identifier] = $pendingClass;
                    Log::channel('upgrade')->info('[resyncAllActiveDeclarativeArtifacts] 플러그인 갱신이 이어서 동기화 — 새 판 클래스가 아직 활성 폴더에 없음', [
                        'plugin' => $identifier,
                        'class' => $pendingClass,
                    ]);

                    continue;
                }

                $failed[$identifier] = $e->getMessage();
                Log::channel('upgrade')->warning('[resyncAllActiveDeclarativeArtifacts] sync 실패', [
                    'plugin' => $identifier,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return ['synced' => $synced, 'skipped' => $skipped, 'failed' => $failed, 'deferred' => $deferred];
    }

    /**
     * 설치·활성 상태인 플러그인 전체의 알림 정의만 다시 동기화합니다 (7.1.0).
     *
     * 알림 채널을 제공하는 확장이 켜지는 순간, 이미 저장된 다른 확장의 알림 정의에도 공통 시딩 훅
     * (`NotificationSyncHelper::SEED_DEFINITIONS_FILTER`)이 다시 발화하도록 하는 공개 진입점이다.
     * 설치본(활성 디렉토리에서 로드된 인스턴스)의 `getNotificationDefinitions()` 만 읽고 `_bundled` 는
     * 읽지 않는다. 역할·권한·메뉴 같은 다른 선언형 산출물은 건드리지 않는다.
     *
     * 동기화는 user_overrides 보존 upsert 이므로 운영자가 고친 제목·본문·수신자는 그대로 남는다.
     * 한 플러그인의 실패는 로그만 남기고 나머지를 계속 처리한다.
     *
     * @return array{synced: array<int, string>, failed: array<string, string>} 동기화한 식별자와 실패 사유
     */
    public function resyncActivePluginNotificationDefinitions(): array
    {
        $synced = [];
        $failed = [];

        foreach ($this->getActivePlugins() as $plugin) {
            $identifier = $plugin->getIdentifier();

            try {
                $this->syncPluginNotificationDefinitions($plugin);
                $synced[] = $identifier;
            } catch (\Throwable $e) {
                $failed[$identifier] = $e->getMessage();
                Log::warning('[resyncActivePluginNotificationDefinitions] 알림 정의 재동기화 실패', [
                    'plugin' => $identifier,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return ['synced' => $synced, 'failed' => $failed];
    }

    /**
     * 플러그인이 선언한 IDV 정책을 `identity_policies` 테이블에 동기화합니다.
     *
     * `AbstractPlugin::getIdentityPolicies()` 결과를 순회하며
     * `IdentityPolicySyncHelper::syncPolicy()` 로 upsert 하고,
     * 현재 선언에 없는 기존 정책은 `cleanupStalePolicies()` 로 제거합니다.
     *
     * 운영자가 관리자 UI 에서 수정한 필드(`enabled` / `grace_minutes` / `provider_id` / `fail_mode`)
     * 는 `user_overrides` JSON 으로 보존됩니다.
     *
     * @param  PluginInterface  $plugin  IDV 정책을 동기화할 플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function syncPluginIdentityPolicies(PluginInterface $plugin): void
    {
        if (! method_exists($plugin, 'getIdentityPolicies')) {
            return;
        }

        if (! Schema::hasTable('identity_policies')) {
            return; // 마이그레이션 미실행 환경 보호
        }

        $policies = $plugin->getIdentityPolicies();

        // 데이터 손실 방어막 — 자세한 배경은 ModuleManager::syncModuleIdentityPolicies 의 동일 가드 주석 참조.
        if (empty($policies)) {
            if ($this->hasExistingIdentityPolicies('plugin', $plugin->getIdentifier())) {
                Log::warning('IDV 정책 cleanup 차단 — declaration 빈 배열인데 DB row 존재 (데이터 손실 방어)', [
                    'plugin' => $plugin->getIdentifier(),
                ]);
            }

            return;
        }

        $helper = app(IdentityPolicySyncHelper::class);
        $definedKeys = [];

        foreach ($policies as $data) {
            $data['source_type'] = 'plugin';
            $data['source_identifier'] = $plugin->getIdentifier();

            $helper->syncPolicy($data);
            $definedKeys[] = $data['key'];
        }

        $helper->cleanupStalePolicies('plugin', $plugin->getIdentifier(), $definedKeys);
    }

    /**
     * (호환층) 확장의 `getIdentityMessages()` 선언을 알림 정의 선언에 합칩니다.
     *
     * 7.1.0 부터 본인인증 메시지는 알림 정의(category=identity)다. 옛 계약으로 선언한 확장도 동작하도록
     * 변환해 합치되, 같은 type 을 `getNotificationDefinitions()` 가 이미 선언했으면 그쪽을 따른다.
     *
     * @deprecated 7.1.0 — 8.0 에서 `getIdentityMessages()` 지원과 함께 제거.
     *
     * @param  PluginInterface  $plugin  대상 플러그인
     * @param  array<int|string, array<string, mixed>>  $definitions  알림 정의 선언
     * @return array<int|string, array<string, mixed>> 본인인증 메시지가 합쳐진 선언
     */
    protected function mergeLegacyIdentityMessages(PluginInterface $plugin, array $definitions): array
    {
        if (! method_exists($plugin, 'getIdentityMessages')) {
            return $definitions;
        }

        $messages = $plugin->getIdentityMessages();
        if (! is_array($messages) || $messages === []) {
            return $definitions;
        }

        $declaredTypes = array_filter(array_map(
            static fn ($d) => is_array($d) ? ($d['type'] ?? null) : null,
            $definitions
        ));

        $converted = app(IdentityMessageDeclarationConverter::class)
            ->convert($messages, 'plugin', $plugin->getIdentifier());

        foreach ($converted as $declaration) {
            if (! in_array($declaration['type'], $declaredTypes, true)) {
                $definitions[] = $declaration;
            }
        }

        return $definitions;
    }

    /**
     * 활성 플러그인 하나의 항목 선언만 다시 동기화합니다.
     *
     * 언어팩을 켜고 끌 때 쓴다 — 항목 이름은 선언 동기화 때 확장 언어 파일과 활성 언어팩을 읽어 DB 행에 저장되므로
     * (`ExtensionLangTexts`), 팩이 바뀌면 행도 다시 맞춰야 새 언어가 보이고 끈 언어가 빠진다.
     *
     * @param  string  $identifier  플러그인 식별자
     * @return bool 플러그인을 찾아 동기화했으면 true
     *
     * @since 7.2.0
     */
    public function resyncFieldDefinitions(string $identifier): bool
    {
        $plugin = $this->getPlugin($identifier);
        if ($plugin === null) {
            return false;
        }
        $this->syncPluginFieldDefinitions($plugin);

        return true;
    }

    /**
     * 플러그인이 선언한 항목 집합과 항목을 `field_definitions` 테이블에 동기화합니다.
     *
     * 자기 집합(`getFieldSets`)을 먼저 등록소에 올린 뒤 항목(`getFields`)을 동기화한다 — 설치 도중에는 아직
     * 활성 목록에 없어 등록소가 이 확장의 집합을 모르기 때문이다. 다른 확장이 가진 집합에 선언한 항목(교차 기여)도
     * 같은 경로로 들어가며, 받을 수 없는 선언은 건너뛰고 사유를 로그에 남긴다.
     * 운영자 수정은 user_overrides 로 보존되고, 운영자가 만든 항목(custom)은 정리 대상이 아니다.
     *
     * @param  PluginInterface  $plugin  항목을 동기화할 plugin 인스턴스
     * @return void 반환값 없음
     *
     * @since 7.2.0
     */
    protected function syncPluginFieldDefinitions(PluginInterface $plugin): void
    {
        if (! Schema::hasTable('field_definitions')) {
            return; // 마이그레이션 미실행 환경 보호
        }

        $identifier = $plugin->getIdentifier();

        try {
            $sets = app(FieldSetRegistry::class);
            $sets->flush();
            if (method_exists($plugin, 'getFieldSets')) {
                foreach ((array) $plugin->getFieldSets() as $data) {
                    if (is_array($data) && isset($data['key']) && ! $sets->has((string) $data['key'])) {
                        $sets->register(FieldSet::fromArray($data, 'plugin', $identifier));
                    }
                }
            }

            $fields = method_exists($plugin, 'getFields') ? (array) $plugin->getFields() : [];
            app(FieldDefinitionSyncHelper::class)->sync('plugin', $identifier, $fields);
        } catch (\Throwable $e) {
            Log::warning('항목 선언 동기화 실패', ['plugin' => $identifier, 'error' => $e->getMessage()]);
            LifecycleWarnings::current()->add('field_definitions', $identifier, $e->getMessage());
        }
    }

    /**
     * Plugin 의 `getSchedules()` 선언을 schedules 테이블로 동기화합니다 (7.2.0).
     *
     * 옛 형식(command·schedule·enabled_config)은 `ExtensionScheduleSyncHelper::normalizeLegacySchedules()` 로
     * 새 스키마로 바꾼 뒤, 언어팩 필터(`seed.{id}.schedules.translations`, matchKey=name)로 로케일 키를 더한다.
     * 운영자 수정은 user_overrides 로 보존되고, 선언에서 빠진 행은 같은 소유 범위에서 정리된다.
     * 비활성 plugin의 행은 지우지 않는다 — 등록기·실행기가 `Schedule::ownerIsActive()` 로 거른다.
     *
     * 선언이 빈 배열인데 DB 행이 있으면 정리를 막는다(알림 정의와 같은 데이터 손실 방어 — fresh-load 가
     * 옛 활성 디렉터리를 읽어 선언 0건을 돌려주는 전이 구간이 있다).
     *
     * @param  PluginInterface  $plugin  스케줄을 동기화할 plugin 인스턴스
     * @return void 반환값 없음
     */
    protected function syncPluginSchedules(PluginInterface $plugin): void
    {
        if (! Schema::hasTable('schedules')) {
            return; // 마이그레이션 미실행 환경 보호
        }

        $helper = app(ExtensionScheduleSyncHelper::class);
        $identifier = $plugin->getIdentifier();

        $definitions = $helper->normalizeLegacySchedules($plugin->getSchedules(), ExtensionOwnerType::Plugin, $identifier);
        $definitions = HookManager::applyFilters("seed.{$identifier}.schedules.translations", $definitions);

        if (empty($definitions)) {
            if (Schedule::ownedBy(ExtensionOwnerType::Plugin, $identifier)->exists()) {
                Log::warning('스케줄 cleanup 차단 — declaration 빈 배열인데 DB row 존재 (데이터 손실 방어)', [
                    'plugin' => $identifier,
                ]);
            }

            return;
        }

        $helper->syncSchedules(ExtensionOwnerType::Plugin, $identifier, is_array($definitions) ? $definitions : []);
    }

    /**
     * 플러그인이 선언한 알림 정의/템플릿을 `notification_definitions` / `notification_templates` 에 동기화합니다.
     *
     * `AbstractPlugin::getNotificationDefinitions()` 결과를 순회하며
     * `NotificationSyncHelper::syncDefinition()` + `syncTemplate()` 으로 upsert 하고,
     * 현재 선언에 없는 기존 정의는 `cleanupStaleDefinitions()` 로 제거합니다.
     *
     * `extension_type='plugin'`, `extension_identifier=$plugin->getIdentifier()` 는 자동 주입.
     * 운영자 user_overrides 보존은 helper 내부 trait 가 처리.
     *
     * 저장 직전 언어팩 필터(`seed.{id}.notifications.translations`) 다음에 공통 시딩 훅
     * (`NotificationSyncHelper::SEED_DEFINITIONS_FILTER`)을 거친다 — 코어 시더와 같은 훅이다.
     *
     * @param  PluginInterface  $plugin  알림 정의를 동기화할 플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function syncPluginNotificationDefinitions(PluginInterface $plugin): void
    {
        if (! method_exists($plugin, 'getNotificationDefinitions')) {
            return;
        }

        if (! Schema::hasTable('notification_definitions')) {
            return; // 마이그레이션 미실행 환경 보호
        }

        $definitions = $plugin->getNotificationDefinitions();

        // (호환층, @deprecated 7.1.0 — 8.0 제거) 7.0.x 계약 `getIdentityMessages()` 로 선언한 본인인증 메시지를
        // 알림 정의(category=identity)로 바꿔 합류시킨다. 언어팩 필터보다 먼저 합쳐야 type 키로 번역이 붙는다.
        $definitions = $this->mergeLegacyIdentityMessages($plugin, $definitions);

        // 언어팩 시스템: 활성 플러그인 언어팩의 seed/notifications.json 으로 다국어 키 병합.
        $definitions = HookManager::applyFilters(
            "seed.{$plugin->getIdentifier()}.notifications.translations",
            $definitions
        );

        // 데이터 손실 방어막 — 자세한 배경은 ModuleManager::syncModuleIdentityPolicies 의 동일 가드 주석 참조.
        if (empty($definitions)) {
            if ($this->hasExistingNotificationDefinitions('plugin', $plugin->getIdentifier())) {
                Log::warning('알림 정의 cleanup 차단 — declaration 빈 배열인데 DB row 존재 (데이터 손실 방어)', [
                    'plugin' => $plugin->getIdentifier(),
                ]);
            }

            return;
        }

        $helper = app(NotificationSyncHelper::class);
        $definedTypes = [];

        // 공통 시딩 훅 — 채널 제공 확장이 소유자와 무관하게 자기 채널 template 을 더한다.
        // 도메인별 훅(seed.{id}.notifications.translations)은 언어팩 병합 전용이다.
        $definitions = $helper->applySeedDefinitionsFilter($definitions, 'plugin', $plugin->getIdentifier());

        foreach ($definitions as $data) {
            $data['extension_type'] = 'plugin';
            $data['extension_identifier'] = $plugin->getIdentifier();

            $definition = $helper->syncDefinition($data);
            $definedTypes[] = $definition->type;

            $definedChannels = [];
            foreach ($data['templates'] ?? [] as $template) {
                $helper->syncTemplate($definition->id, $template);
                $definedChannels[] = $template['channel'];
            }
            $helper->cleanupStaleTemplates($definition->id, $definedChannels);
        }

        $helper->cleanupStaleDefinitions('plugin', $plugin->getIdentifier(), $definedTypes);
    }

    /**
     * 해당 source 가 기존에 등록한 IDV 정책이 있는지 확인합니다.
     *
     * @param  string  $sourceType  정책을 등록한 출처 종류
     * @param  string  $sourceIdentifier  정책을 등록한 출처 식별자
     * @return bool 기존 정책이 하나라도 있으면 true
     */
    protected function hasExistingIdentityPolicies(string $sourceType, string $sourceIdentifier): bool
    {
        try {
            return DB::table('identity_policies')
                ->where('source_type', $sourceType)
                ->where('source_identifier', $sourceIdentifier)
                ->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * 해당 source 가 기존에 등록한 알림 정의가 있는지 확인합니다 (데이터 손실 방어용).
     *
     * @param  string  $extensionType  확장 종류
     * @param  string  $extensionIdentifier  확장 식별자
     * @return bool 기존 알림 정의가 하나라도 있으면 true
     */
    protected function hasExistingNotificationDefinitions(string $extensionType, string $extensionIdentifier): bool
    {
        try {
            return DB::table('notification_definitions')
                ->where('extension_type', $extensionType)
                ->where('extension_identifier', $extensionIdentifier)
                ->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * 플러그인의 시더를 실행합니다.
     *
     * getSeeders()가 비어있지 않으면 해당 목록만 순서대로 실행합니다.
     * 빈 배열이면 database/seeders/ 디렉토리의 모든 시더를 자동 검색하여 실행합니다. (역호환)
     *
     * @param  PluginInterface  $plugin  시더를 실행할 플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function runPluginSeeders(PluginInterface $plugin): void
    {
        // 플러그인 디렉토리명 조회 (오토로드 등록 및 glob 폴백에 필요)
        $pluginDirName = null;
        foreach ($this->plugins as $dirName => $pluginInstance) {
            if ($pluginInstance === $plugin) {
                $pluginDirName = $dirName;
                break;
            }
        }

        if (! $pluginDirName) {
            return;
        }

        // 설치 시점에는 autoload-extensions.php가 아직 갱신되지 않으므로
        // 플러그인의 composer.json에서 PSR-4 매핑을 읽어 동적으로 등록
        ExtensionManager::registerExtensionAutoloadPaths('plugins', $pluginDirName);

        // 플러그인이 명시적으로 시더를 정의한 경우 해당 목록만 실행
        $definedSeeders = $plugin->getSeeders();

        if (! empty($definedSeeders)) {
            foreach ($definedSeeders as $seederClass) {
                if (! class_exists($seederClass)) {
                    throw new ExtensionSeederFailedException($seederClass, __('extensions.errors.seeder_class_not_found'));
                }

                $this->runSeederOrFail($seederClass);
            }

            return;
        }

        // 역호환: getSeeders()가 빈 배열이면 기존 glob 방식으로 자동 검색
        $seederPath = base_path("plugins/{$pluginDirName}/database/seeders");

        if (! File::exists($seederPath)) {
            return;
        }

        // vendor-plugin 형식을 네임스페이스로 변환
        $namespace = $this->convertDirectoryToNamespace($pluginDirName);

        // 시더 파일들을 찾아서 실행
        $seederFiles = ExtensionManager::listDirectoryFiles($seederPath, 'Seeder.php');

        foreach ($seederFiles as $seederFile) {
            $fileName = basename($seederFile, '.php');
            $seederClass = "Plugins\\{$namespace}\\Database\\Seeders\\{$fileName}";

            // 파일은 있는데 추론한 클래스가 없으면(네임스페이스·클래스명 불일치) 경고만 남기고 건너뛴다
            if (! class_exists($seederClass)) {
                $message = __('extensions.warnings.seeder_class_name_mismatch', [
                    'file' => basename($seederFile),
                    'class' => $seederClass,
                ]);
                Log::warning("플러그인 시더 클래스 추론 불일치: {$seederClass}", ['file' => $seederFile]);
                LifecycleWarnings::current()->add('seeder', $pluginDirName, $message);

                continue;
            }

            $this->runSeederOrFail($seederClass);
        }
    }

    /**
     * 시더 하나를 실행하고, 실패하면 설치 실패 예외로 올립니다.
     *
     * @param  string  $seederClass  시더 클래스(FQCN)
     * @return void 반환값 없음
     *
     * @throws ExtensionSeederFailedException 시더 예외 또는 0 이 아닌 종료 코드
     */
    private function runSeederOrFail(string $seederClass): void
    {
        try {
            $exitCode = Artisan::call('db:seed', [
                '--class' => $seederClass,
                '--force' => true,
            ]);
        } catch (\Throwable $e) {
            Log::error("플러그인 시더 실행 실패: {$seederClass}", ['error' => $e->getMessage()]);

            throw new ExtensionSeederFailedException($seederClass, $e->getMessage(), $e);
        }

        if ($exitCode !== 0) {
            $output = trim(Artisan::output());
            Log::error("플러그인 시더 실행 실패: {$seederClass}", ['exit_code' => $exitCode, 'output' => $output]);

            throw new ExtensionSeederFailedException($seederClass, $output !== '' ? $output : "exit code {$exitCode}");
        }

        Log::info("플러그인 시더 실행 완료: {$seederClass}");
    }

    /**
     * 설치 실패 되돌림에 쓸 「호출 전 상태」를 기록합니다.
     *
     * 데이터 보존 제거(--delete-data 없이 제거) 뒤 재설치면 DB 행은 없어도 테이블·마이그레이션 기록·권한·
     * IDV 정책·알림 정의·스토리지가 운영 데이터로 남아 있다. 되돌림은 이 기록에 없던 것만 지운다.
     *
     * @param  PluginInterface  $plugin  설치 중인 플러그인
     * @param  bool  $storageExisted  호출 전 storage/app/plugins/{id} 존재 여부
     * @return array{migrations: array<int, string>, permissions: bool, menus: bool, identity_policies: bool, notification_definitions: bool, storage: bool}
     */
    protected function snapshotPluginInstallState(PluginInterface $plugin, bool $storageExisted): array
    {
        $identifier = $plugin->getIdentifier();
        $migrationNames = [];
        foreach ($plugin->getMigrations() as $migrationPath) {
            foreach (ExtensionManager::listDirectoryFiles($migrationPath, '.php') as $file) {
                $migrationNames[] = pathinfo($file, PATHINFO_FILENAME);
            }
        }

        $recorded = [];
        if ($migrationNames !== [] && Schema::hasTable('migrations')) {
            $recorded = DB::table('migrations')->whereIn('migration', $migrationNames)->pluck('migration')->all();
        }

        return [
            'migrations' => $recorded,
            'permissions' => $this->permissionRepository->getByExtension(ExtensionOwnerType::Plugin, $identifier)->isNotEmpty(),
            'menus' => app(MenuRepositoryInterface::class)->getMenusByExtension(ExtensionOwnerType::Plugin, $identifier)->isNotEmpty(),
            'identity_policies' => Schema::hasTable('identity_policies') && $this->hasExistingIdentityPolicies('plugin', $identifier),
            'notification_definitions' => Schema::hasTable('notification_definitions') && $this->hasExistingNotificationDefinitions('plugin', $identifier),
            'storage' => $storageExisted,
        ];
    }

    /**
     * 새 설치가 실패했을 때 이번 호출이 만든 DB 행·테이블·설정·스토리지를 되돌립니다.
     *
     * 제거 훅(before_uninstall·after_uninstall)은 발화하지 않는다 — 설치되지 않은 것으로 본다.
     * 각 단계는 실패해도 다음 단계를 계속하고, 원래 실패 사유를 가리지 않도록 로그만 남긴다.
     *
     * @param  PluginInterface  $plugin  설치에 실패한 플러그인
     * @param  array{migrations: array<int, string>, permissions: bool, menus: bool, identity_policies: bool, notification_definitions: bool, storage: bool}  $snapshot  snapshotPluginInstallState() 결과
     * @return void 반환값 없음
     */
    protected function rollbackFailedPluginInstall(PluginInterface $plugin, array $snapshot): void
    {
        $identifier = $plugin->getIdentifier();
        $steps = [
            'registrations' => function () use ($plugin, $identifier, $snapshot) {
                if (! $snapshot['permissions']) {
                    $this->removePluginPermissions($plugin);
                }
                if (! $snapshot['menus']) {
                    app(MenuRepositoryInterface::class)->deleteByExtension(ExtensionOwnerType::Plugin, $identifier);
                }
                if (! $snapshot['identity_policies'] && Schema::hasTable('identity_policies')) {
                    app(IdentityPolicySyncHelper::class)->cleanupStalePolicies('plugin', $identifier, []);
                }
                if (! $snapshot['notification_definitions'] && Schema::hasTable('notification_definitions')) {
                    app(NotificationSyncHelper::class)->cleanupStaleDefinitions('plugin', $identifier, []);
                }
            },
            'plugin_row' => fn () => $this->pluginRepository->deleteByIdentifier($identifier),
            'migrations' => function () use ($plugin, $identifier, $snapshot) {
                if ($snapshot['migrations'] === []) {
                    $this->cleanupDynamicPluginData($plugin);
                }
                foreach ($plugin->getMigrations() as $migrationPath) {
                    $files = ExtensionManager::listDirectoryFiles($migrationPath, '.php');
                    rsort($files);
                    foreach ($files as $file) {
                        if (in_array(pathinfo($file, PATHINFO_FILENAME), $snapshot['migrations'], true)) {
                            continue;
                        }
                        $this->rollbackSingleMigration($file, $identifier);
                    }
                }
            },
            'storage' => function () use ($plugin, $snapshot) {
                if (! $snapshot['storage']) {
                    $this->deletePluginSettingsDirectory($plugin);
                }
            },
        ];

        foreach ($steps as $step => $run) {
            try {
                $run();
            } catch (\Throwable $e) {
                Log::error("플러그인 설치 실패 되돌림 단계 실패: {$step}", [
                    'plugin' => $identifier,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        self::invalidatePluginStatusCache();
        unset($this->plugins[$identifier]);

        Log::warning('플러그인 설치 실패 — 이번 설치가 만든 데이터를 되돌렸습니다', ['plugin' => $identifier]);
    }

    /**
     * 플러그인 설정 파일을 초기화합니다.
     *
     * defaults.json의 defaults 섹션을 우선 사용하고,
     * 없으면 getConfigValues()에서 기본값을 가져와
     * storage/app/plugins/{identifier}/settings/setting.json에 저장합니다.
     *
     * @param  PluginInterface  $plugin  설정을 초기화할 플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function initializePluginSettings(PluginInterface $plugin): void
    {
        $identifier = $plugin->getIdentifier();
        $settingsDir = ExtensionStoragePath::plugin($identifier, 'settings');
        $settingsPath = $settingsDir.'/setting.json';

        // 이미 설정 파일이 존재하면 스킵 (재설치 시 기존 설정 유지)
        if (File::exists($settingsPath)) {
            Log::info('플러그인 설정 파일이 이미 존재합니다.', [
                'plugin' => $identifier,
                'path' => $settingsPath,
            ]);

            return;
        }

        // 1순위: defaults.json의 defaults 섹션
        $defaults = $this->loadPluginDefaults($plugin);

        // 2순위: getConfigValues() (하위 호환성) — 설정 스키마에 있는 키만 쓴다(7.1.3).
        // 전체를 쓰면 설치 시점의 고정 기본값·계산값이 파일에 굳어, 이후 기본값 변경·실시간 값을 영원히 덮는다
        // (읽기는 늘 getConfigValues() 위에 파일을 병합하므로 스키마 밖 키는 파일에 없어도 기본값으로 읽힌다).
        if (empty($defaults)) {
            $schemaKeys = array_keys($plugin->getSettingsSchema());
            $defaults = array_intersect_key($plugin->getConfigValues(), array_flip($schemaKeys));
        }

        // 계산값 키는 어느 경로로도 설치 때 쓰지 않는다 (7.1.3)
        $defaults = ComputedSettingKeys::strip($defaults, ComputedSettingKeys::of($plugin));

        // 기본 설정이 없으면 스킵
        if (empty($defaults)) {
            return;
        }

        // 디렉토리 생성 — sudo 코어 업데이트 경로에서 root 로 만들어지면 `storage/app/plugins` 는
        // restore_ownership 제외 경로라 되돌려지지 않는다 → 부모 소유권 상속
        if (! File::isDirectory($settingsDir)) {
            File::makeDirectory($settingsDir, 0755, true);
            FilePermissionHelper::inheritOwnershipFromParent($settingsDir);
        }

        // 기본값 저장
        $content = json_encode($defaults, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        File::put($settingsPath, $content);
        FilePermissionHelper::inheritOwnershipFromParent($settingsPath);

        Log::info('플러그인 기본 설정 파일 생성 완료', [
            'plugin' => $identifier,
            'path' => $settingsPath,
            'source' => $plugin->getSettingsDefaultsPath() ? 'defaults.json' : 'getConfigValues()',
        ]);
    }

    /**
     * 플러그인의 defaults.json에서 defaults 섹션을 로드합니다.
     *
     * @param  PluginInterface  $plugin  플러그인 인스턴스
     * @return array defaults 값 배열 (없으면 빈 배열)
     */
    private function loadPluginDefaults(PluginInterface $plugin): array
    {
        $defaultsPath = $plugin->getSettingsDefaultsPath();

        if ($defaultsPath === null || ! File::exists($defaultsPath)) {
            return [];
        }

        $content = File::get($defaultsPath);
        $data = json_decode($content, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            Log::error('플러그인 defaults.json 파싱 실패', [
                'plugin' => $plugin->getIdentifier(),
                'error' => json_last_error_msg(),
            ]);

            return [];
        }

        return $data['defaults'] ?? [];
    }

    /**
     * 플러그인 설정 디렉토리를 삭제합니다.
     *
     * 플러그인 제거 시 deleteData 옵션이 true인 경우 호출됩니다.
     *
     * @param  PluginInterface  $plugin  설정을 삭제할 플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function deletePluginSettingsDirectory(PluginInterface $plugin): void
    {
        $identifier = $plugin->getIdentifier();
        $pluginStorageDir = ExtensionStoragePath::plugin($identifier);

        // 원본이 원격 디스크에 있거나 로컬 폴더가 이미 없어도 썸네일은 남아 있을 수 있다 — 폴더 검사보다 먼저 지운다.
        // 드라이버를 거치지 않는 삭제라 저장소 계층 무효화가 닿지 않는다.
        app(ThumbnailStore::class)->purgeIdentifier($identifier);

        if (File::isDirectory($pluginStorageDir)) {
            File::deleteDirectory($pluginStorageDir);

            // deleteDirectory 는 파일 권한 등으로 지우지 못해도 예외 없이 true 를 돌려준다 — 남았는지로 판정한다.
            if (File::isDirectory($pluginStorageDir)) {
                Log::error('플러그인 설정 디렉토리를 모두 삭제하지 못했습니다', [
                    'plugin' => $identifier,
                    'path' => $pluginStorageDir,
                ]);
                LifecycleWarnings::current()->add('cleanup', $identifier, __('extensions.warnings.storage_cleanup_incomplete'));

                return;
            }

            Log::info('플러그인 설정 디렉토리 삭제 완료', [
                'plugin' => $identifier,
                'path' => $pluginStorageDir,
            ]);
        }
    }

    /**
     * 플러그인의 캐시를 전체 삭제합니다.
     *
     * 플러그인 비활성화/삭제 시 해당 플러그인의 격리된 캐시를 정리합니다.
     *
     * @param  PluginInterface  $plugin  플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function flushPluginCache(PluginInterface $plugin): void
    {
        try {
            $plugin->getCache()->flush();
        } catch (\Exception $e) {
            Log::warning("플러그인 캐시 정리 실패: {$plugin->getIdentifier()}", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 플러그인 삭제 시 삭제될 데이터 정보를 조회합니다.
     *
     * 정적 테이블(마이그레이션) + 동적 테이블(getDynamicTables) 목록과 용량,
     * 스토리지 디렉토리 1-depth 목록과 용량, 확장 디렉토리 정보를 반환합니다.
     *
     * @param  string  $pluginName  플러그인명
     * @return array|null 삭제 정보 배열 또는 null (플러그인 없음)
     */
    public function getPluginUninstallInfo(string $pluginName): ?array
    {
        $plugin = $this->getPlugin($pluginName);
        if (! $plugin) {
            return null;
        }

        $identifier = $plugin->getIdentifier();

        // 1. 정적 테이블 목록 (마이그레이션 파일에서 추출)
        $staticTables = $this->extractTablesFromMigrations($plugin->getMigrations());

        // 2. 동적 테이블 목록
        $dynamicTables = [];
        try {
            $dynamicTables = $plugin->getDynamicTables();
        } catch (\Exception $e) {
            Log::warning('플러그인 동적 테이블 목록 조회 실패 (삭제 정보 조회)', [
                'plugin' => $identifier,
                'error' => $e->getMessage(),
            ]);
        }

        // 3. 테이블 목록 병합 (중복 제거)
        $allTables = array_unique(array_merge($staticTables, $dynamicTables));

        // 4. 테이블별 용량 조회
        $tablesInfo = $this->getTablesSizeInfo($allTables);

        // 5. 스토리지 디렉토리 1-depth 용량 조회
        $storageInfo = $this->getStorageDirectoriesInfo(
            ExtensionStoragePath::plugin($identifier)
        );

        // 6. Composer vendor 디렉토리 정보 조회
        $vendorInfo = $this->getVendorDirectoryInfo('plugins', $identifier);

        // 7. 확장 설치 디렉토리 정보 조회
        $extensionDirInfo = $this->getExtensionDirectoryInfo('plugins', $identifier);

        $totalTableSize = array_sum(array_column($tablesInfo, 'size_bytes'));
        $totalStorageSize = array_sum(array_column($storageInfo, 'size_bytes'));

        // 코어 공유 테이블에 적재된 이 플러그인의 데이터 (deleteData=true 시 정리 대상)
        $sharedRecords = $this->resolveExtensionSharedRecords('plugin', $identifier);

        return [
            'tables' => $tablesInfo,
            'storage_directories' => $storageInfo,
            'vendor_directory' => $vendorInfo,
            'extension_directory' => $extensionDirInfo,
            'shared_records' => $sharedRecords,
            'total_table_size_bytes' => $totalTableSize,
            'total_table_size_formatted' => $this->formatBytes($totalTableSize),
            'total_storage_size_bytes' => $totalStorageSize,
            'total_storage_size_formatted' => $this->formatBytes($totalStorageSize),
        ];
    }

    /**
     * 미설치 플러그인의 레이아웃 파일 개수를 파일 시스템에서 직접 셉니다.
     *
     * partial 파일(is_partial: true)은 제외합니다.
     *
     * 집계는 모듈과 **같은 구현**을 쓴다 ({@see ValidatesLayoutFiles::countInstallableLayouts()}) —
     * 종전에는 두 매니저가 각자 `.json` 만 훑는 사본을 갖고 있어 마크업 전용 확장이 0건으로 보였다.
     *
     * @param  string  $pluginDirName  플러그인 디렉토리명 (vendor-plugin 형식)
     * @return int 레이아웃 파일 개수
     */
    protected function countPluginLayoutFiles(string $pluginDirName): int
    {
        return $this->countInstallableLayouts(base_path("plugins/{$pluginDirName}/resources/layouts"));
    }

    /**
     * 플러그인의 레이아웃 개수를 반환합니다.
     *
     * @param  string  $pluginIdentifier  플러그인 식별자
     * @return int 레이아웃 개수
     */
    public function getPluginLayoutsCount(string $pluginIdentifier): int
    {
        return $this->layoutRepository->countBySource($pluginIdentifier, LayoutSourceType::Plugin);
    }

    /**
     * 플러그인의 레이아웃을 영구 삭제합니다.
     *
     * @param  string  $pluginIdentifier  플러그인 식별자
     * @return int 삭제된 레이아웃 개수
     */
    protected function deletePluginLayouts(string $pluginIdentifier): int
    {
        try {
            // soft deleted 포함 모든 플러그인 레이아웃 영구 삭제
            // 운영자 데이터(고친 화면)는 지우기 직전 활동 로그에 스냅샷, 버전 이력은 명시 삭제
            $deletedCount = app(LayoutDeletionService::class)->forceDeleteLayoutsBySource($pluginIdentifier, LayoutSourceType::Plugin, 'uninstall');

            // 레이아웃 캐시 무효화
            $this->invalidateLayoutCache($pluginIdentifier);

            Log::info('플러그인 레이아웃 영구 삭제 완료', [
                'plugin' => $pluginIdentifier,
                'deleted_count' => $deletedCount,
            ]);

            return $deletedCount;
        } catch (\Exception $e) {
            Log::error("플러그인 레이아웃 삭제 실패: {$pluginIdentifier}", [
                'error' => $e->getMessage(),
            ]);

            return 0;
        }
    }

    /**
     * 플러그인 제거 시 관련 권한을 삭제합니다.
     *
     * @param  PluginInterface  $plugin  플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function removePluginPermissions(PluginInterface $plugin): void
    {
        $identifier = $plugin->getIdentifier();

        // 권한 하위 트리·역할 부여(role_permissions)·훅 매핑(permission_hooks)을 명시적으로 지운다 — DB CASCADE 에 기대지 않는다.
        app(ExtensionRoleSyncHelper::class)->cleanupStalePermissions(ExtensionOwnerType::Plugin, $identifier, []);

        // 플러그인 역할 삭제
        $this->removePluginRoles($plugin);
    }

    /**
     * 플러그인 제거(데이터까지 삭제) 시 그 플러그인이 소유한 역할을 삭제합니다.
     *
     * 플러그인 소유(extension_type='plugin', extension_identifier=이 플러그인) 역할 전부를 권한·메뉴·회원 연결을 떼고 지운다.
     * 종전에는 역할에 권한이 하나도 없을 때만 지워, 다른 확장이 사용자 권한을 `roles: ['*']`(모든 활성 역할)로 붙이면 역할이 남았다
     * (7.2.0). 다른 확장 소유 역할·권한·회원은 건드리지 않는다. 이 메서드는 「데이터까지 삭제」 갈래에서만 불린다.
     *
     * @param  PluginInterface  $plugin  플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function removePluginRoles(PluginInterface $plugin): void
    {
        $roles = $this->roleRepository->getByExtension(ExtensionOwnerType::Plugin, $plugin->getIdentifier());

        foreach ($roles as $role) {
            $this->roleRepository->deleteWithRelations($role);
        }
    }

    /**
     * 플러그인의 config 파일을 Laravel config 시스템에 로드합니다.
     *
     * @param  PluginInterface  $plugin  플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function loadPluginConfig(PluginInterface $plugin): void
    {
        $configs = $plugin->getConfig();

        foreach ($configs as $key => $path) {
            if (File::exists($path)) {
                try {
                    $configData = require $path;
                    Config::set($key, $configData);

                    Log::debug("플러그인 config 로드 완료: {$key}", [
                        'plugin' => $plugin->getIdentifier(),
                        'path' => $path,
                    ]);
                } catch (\Exception $e) {
                    Log::error("플러그인 config 로드 실패: {$key}", [
                        'plugin' => $plugin->getIdentifier(),
                        'path' => $path,
                        'error' => $e->getMessage(),
                    ]);
                }
            } else {
                Log::warning("플러그인 config 파일을 찾을 수 없음: {$key}", [
                    'plugin' => $plugin->getIdentifier(),
                    'path' => $path,
                ]);
            }
        }
    }

    /**
     * 플러그인이 선언한 훅 리스너를 등록합니다.
     *
     * 모듈 쪽과 같은 이유로 allowlist 를 함께 본다 — ServiceProvider 없이 리스너만 등록하면
     * 훅 발화 시 바인딩을 찾지 못해 컨테이너 해석이 실패한다.
     *
     * @param  PluginInterface  $plugin  대상 플러그인
     * @return void 반환값 없음
     */
    protected function registerPluginHookListeners(PluginInterface $plugin): void
    {
        // 테스트 allowlist 확인 — allowlist 밖 플러그인은 ServiceProvider 가 등록되지 않으므로
        // 리스너만 등록하면 훅 발화 시 의존 바인딩이 없어 컨테이너 해석이 실패한다.
        // (플러그인 등록 행은 테스트 프로세스 간 DB 에 남을 수 있어 활성 판정만으로는 부족하다)
        if (ExtensionTestAllowlist::isActive() && ! ExtensionTestAllowlist::isAllowed('plugin', $plugin->getIdentifier())) {
            return;
        }

        // 플러그인 활성화 상태 확인 (비활성화된 플러그인의 훅은 등록하지 않음)
        $activeIdentifiers = self::getActivePluginIdentifiers();
        if (! in_array($plugin->getIdentifier(), $activeIdentifiers, true)) {
            return;
        }

        // 캐시 우선: 사전 계산된 훅 매핑이 있으면 클래스 로딩 없이 등록.
        if ($this->registerExtensionHookListenersFromCache('plugins', $plugin->getIdentifier())) {
            return;
        }

        $listeners = $plugin->getHookListeners();

        foreach ($listeners as $listenerClass) {
            // 클래스가 존재하는지 확인
            if (! class_exists($listenerClass)) {
                Log::warning("훅 리스너 클래스를 찾을 수 없습니다: {$listenerClass}");

                continue;
            }

            // HookListenerInterface를 구현하는지 확인
            if (! in_array(HookListenerInterface::class, class_implements($listenerClass))) {
                Log::warning("훅 리스너가 HookListenerInterface를 구현하지 않습니다: {$listenerClass}");

                continue;
            }

            try {
                HookListenerRegistrar::register($listenerClass, $plugin->getIdentifier());
            } catch (\Exception $e) {
                Log::error('훅 리스너 등록 중 오류 발생', [
                    'listener' => $listenerClass,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);
            }
        }
    }

    /**
     * 훅 캐시에서 플러그인의 정적 훅 리스너를 등록합니다.
     *
     * 캐시 파일(bootstrap/cache/hooks.php)에 해당 플러그인 식별자의 항목이 있으면
     * getSubscribedHooks() 클래스 로딩·리플렉션 없이 사전 계산 매핑으로 등록한다.
     * 테스트 환경은 매 setUp 스캔이 정확·격리 우선이므로 캐시 미사용(항상 스캔 폴백).
     *
     * @param  string  $bucket  캐시 버킷 ('plugins')
     * @param  string  $identifier  플러그인 식별자
     * @return bool 캐시로 등록했으면 true, 캐시 부재/해당 항목 없음/테스트 환경이면 false (스캔 폴백)
     */
    protected function registerExtensionHookListenersFromCache(string $bucket, string $identifier): bool
    {
        if (app()->environment('testing')) {
            return false;
        }

        $cache = app(HookCacheManager::class)->read();

        if ($cache === null || ! isset($cache[$bucket][$identifier])) {
            return false;
        }

        foreach ($cache[$bucket][$identifier] as $entry) {
            try {
                HookListenerRegistrar::registerFromCache($entry['listener'], $entry['hooks'], $identifier);
            } catch (\Throwable $e) {
                Log::error('확장 훅 리스너 캐시 등록 중 오류 발생', [
                    'listener' => $entry['listener'] ?? null,
                    'identifier' => $identifier,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return true;
    }

    /**
     * GitHub에서 플러그인의 최신 버전을 가져옵니다.
     *
     * 조회에 실패하면(주소 해석 실패·연결 실패·404 가 아닌 실패 응답·예외) null 을 돌려주고 사유를 기록한다 —
     * {@see checkPluginUpdate()} 가 응답의 `check_error` 로 싣는다. 릴리스가 아직 없으면(404) 사유 없이 null 이다.
     *
     * @param  PluginInterface  $plugin  플러그인 인스턴스
     * @return string|null 최신 버전 또는 null
     */
    protected function fetchLatestVersion(PluginInterface $plugin): ?string
    {
        $githubUrl = $plugin->getGithubUrl();

        if (! $githubUrl) {
            return null;
        }

        try {
            [$owner, $repo] = GithubHelper::parseUrl($githubUrl);
        } catch (\RuntimeException $e) {
            $this->recordGithubVersionCheckError($e->getMessage());

            return null;
        }

        try {
            $token = (string) (config('app.update.github_token') ?? '');
            $result = GithubHelper::fetchLatestRelease($owner, $repo, $token);
            $this->recordGithubVersionCheckError($this->githubReleaseCheckError($result));

            return $result['version'];
        } catch (\Exception $e) {
            Log::error('최신 버전 확인 중 오류 발생', [
                'plugin' => $plugin->getName(),
                'error' => $e->getMessage(),
            ]);
            $this->recordGithubVersionCheckError($e->getMessage());

            return null;
        }
    }

    /**
     * GitHub URL로부터 변경 내역 URL을 생성합니다.
     *
     * @param  string|null  $githubUrl  GitHub 저장소 URL
     * @return string|null 변경 내역 URL 또는 null
     */
    protected function buildChangelogUrl(?string $githubUrl): ?string
    {
        if (! $githubUrl) {
            return null;
        }

        // GitHub URL 정규화 (뒤의 .git 제거)
        $githubUrl = rtrim($githubUrl, '/');
        $githubUrl = preg_replace('/\.git$/', '', $githubUrl);

        return $githubUrl.'/releases';
    }

    /**
     * 모든 활성 플러그인의 레이아웃을 활성화된 템플릿에 등록합니다.
     *
     * 새 템플릿 활성화 시 기존 활성 플러그인의 레이아웃을 등록하기 위해 사용됩니다.
     * registerPluginLayouts()는 updateOrCreate를 사용하므로 기존 등록 중복은 안전합니다.
     *
     * 템플릿 활성화는 켜는 템플릿의 종류(`$onlyType`)만 넘긴다 — 그 종류의 화면만 컴파일하고, 한 플러그인의 실패는 그 플러그인만
     * 로그로 남기고 건너뛴다. 종전에는 사용자 템플릿을 켤 때도 관리자 화면까지 검증했고, 무관한 플러그인의 화면 하나가
     * 깨지면 예외가 번져 활성화 트랜잭션 전체가 되돌아갔다. 인자 없는 호출은 종전과 같다(전 종류 · 실패는 예외).
     *
     * @param  string|null  $onlyType  이 종류(`admin`·`user`)의 화면만 등록 — null 이면 전부
     * @param  string|null  $forTemplate  활성화 중인 템플릿 식별자 (실패 로그 문맥)
     * @return int 등록된 레이아웃 총 개수
     */
    public function registerLayoutsForAllActivePlugins(?string $onlyType = null, ?string $forTemplate = null): int
    {
        $totalRegistered = 0;

        foreach ($this->getActivePlugins() as $plugin) {
            if ($onlyType === null) {
                $totalRegistered += $this->registerPluginLayouts($plugin->getIdentifier());

                continue;
            }

            try {
                $totalRegistered += $this->registerPluginLayouts($plugin->getIdentifier(), null, $onlyType);
            } catch (\Throwable $e) {
                Log::error('템플릿 활성화 중 플러그인 레이아웃 등록 실패 — 그 플러그인만 건너뜀', [
                    'template' => $forTemplate,
                    'plugin' => $plugin->getIdentifier(),
                    'error' => $e->getMessage(),
                ]);
                LifecycleWarnings::current()->add('layout_register', $plugin->getIdentifier(), $e->getMessage());
            }
        }

        return $totalRegistered;
    }

    /**
     * 플러그인 레이아웃 파일을 등록 없이 검증합니다.
     *
     * 활성화가 상태를 쓰기 전에 부른다 — 등록 단계와 같은 검증({@see validateLayoutFiles()})이라 결과를
     * {@see registerPluginLayouts()} 에 넘겨 다시 검증하지 않는다. 빈 자리로 등록할 조각 참조 경고도 여기서 쌓인다.
     *
     * @param  string  $pluginName  플러그인 디렉토리명 (vendor-name 형식)
     * @return array<int, array{file: string, data: array<string, mixed>, original: array<string, mixed>, layout_name: string}>|null 검증된 레이아웃, 플러그인이 없거나 레이아웃 디렉토리가 없으면 null
     *
     * @throws \Exception 레이아웃 검증 실패 시
     */
    protected function validatePluginLayoutFiles(string $pluginName): ?array
    {
        $plugin = $this->getPlugin($pluginName);
        $layoutsPath = base_path("plugins/{$pluginName}/resources/layouts");

        if (! $plugin || ! File::exists($layoutsPath)) {
            return null;
        }

        return $this->validateLayoutFiles($layoutsPath, $plugin->getIdentifier(), 'plugin', true);
    }

    /**
     * 플러그인의 레이아웃을 활성화된 admin/user 템플릿에 등록합니다.
     *
     * 레이아웃 파일의 디렉토리 위치에 따라 대상 템플릿 타입이 결정됩니다:
     * 소스 수집은 `ValidatesLayoutFiles::collectLayoutSources()` 가 담당한다 —
     * 소스 SSoT `.g7.html` 우선, 짝 없는 `.json` 만 병존 등록.
     *
     * - layouts/admin/*.{g7.html,json} → admin 타입 템플릿에 등록
     * - layouts/user/*.{g7.html,json} → user 타입 템플릿에 등록
     * - layouts/*.{g7.html,json} (루트) → 스킵 (경고 로그 출력)
     *
     * @param  string  $pluginName  플러그인 디렉토리명 (vendor-plugin 형식)
     * @param  array<int, array{file: string, data: array<string, mixed>, original: array<string, mixed>, layout_name: string}>|null  $validatedLayouts  미리 검증한 결과 ({@see validatePluginLayoutFiles()}) — null 이면 여기서 검증
     * @param  string|null  $onlyType  이 종류(`admin`·`user`)의 화면만 검증·등록 — null 이면 전부 (템플릿 활성화만 넘긴다)
     * @return int 등록된 레이아웃 개수
     *
     * @throws \Exception 레이아웃 검증 실패 시
     */
    protected function registerPluginLayouts(string $pluginName, ?array $validatedLayouts = null, ?string $onlyType = null): int
    {
        $plugin = $this->getPlugin($pluginName);
        if (! $plugin) {
            return 0;
        }

        $layoutsPath = base_path("plugins/{$pluginName}/resources/layouts");

        if (! File::exists($layoutsPath)) {
            Log::info("플러그인에 레이아웃이 없습니다: {$pluginName}");

            return 0;
        }

        // 활성화된 admin/user 타입 템플릿 조회
        $adminTemplates = $this->templateRepository->getActiveByType('admin');
        $userTemplates = $this->templateRepository->getActiveByType('user');

        if ($adminTemplates->isEmpty() && $userTemplates->isEmpty()) {
            Log::warning("활성화된 admin/user 템플릿이 없어 플러그인 레이아웃을 등록할 수 없습니다: {$pluginName}");

            return 0;
        }

        $identifier = $plugin->getIdentifier();

        // 레이아웃 검증 (등록 전 모든 레이아웃 파일 유효성 검사)
        // 공통 Trait 메서드 사용 (recursive=true: 하위 디렉토리 전체 스캔)
        // 종류 필터는 파일 수집 단계에서 건다 — 다른 종류의 화면은 컴파일조차 하지 않는다.
        $this->onlyLayoutTargetType = $onlyType;

        try {
            $validatedLayouts ??= $this->validateLayoutFiles($layoutsPath, $identifier, 'plugin', true);
        } finally {
            $this->onlyLayoutTargetType = null;
        }

        if (empty($validatedLayouts)) {
            Log::info("플러그인에 등록할 레이아웃 파일이 없습니다: {$pluginName}");

            return 0;
        }

        $registeredCount = 0;

        // 검증 통과한 레이아웃만 등록
        foreach ($validatedLayouts as $validatedLayout) {
            try {
                $layoutFile = $validatedLayout['file'];
                $layoutData = $validatedLayout['data'];
                $baseLayoutName = $validatedLayout['layout_name'];

                // 대상 템플릿 타입 판별
                $targetType = $this->getLayoutTargetType($layoutsPath, $layoutFile);
                if ($targetType === null) {
                    continue;  // 루트 파일 스킵
                }

                // 플러그인 식별자를 접두사로 추가하여 고유한 레이아웃 이름 생성
                // 예: admin_payment_index -> sirsoft-payment.admin_payment_index
                $layoutName = $identifier.'.'.$baseLayoutName;

                // 대상 타입에 해당하는 템플릿 선택
                $targetTemplates = ($targetType === 'user') ? $userTemplates : $adminTemplates;

                if ($targetTemplates->isEmpty()) {
                    Log::info("활성화된 {$targetType} 템플릿이 없어 레이아웃 등록 스킵: {$layoutName}");

                    continue;
                }

                // 해당 타입 템플릿에 레이아웃 등록 — 활성화·템플릿 전환은 keep 규칙(D3): 운영자 수정은 보존하고,
                // 파일이 원본과 같으면(버전 변경 없음) 그 원본을 기준으로 삼아 운영자 판을 그대로 둔다.
                foreach ($targetTemplates as $template) {
                    $entry = $this->registerLayoutToTemplate($template, $layoutName, $layoutData, $identifier, $validatedLayout['original']);
                    $this->warnActivationConflict($entry, $identifier);
                    $registeredCount++;
                }

                Log::info("플러그인 레이아웃 등록 완료: {$layoutName}", [
                    'plugin' => $identifier,
                    'target_type' => $targetType,
                    'templates_count' => $targetTemplates->count(),
                ]);
            } catch (\Exception $e) {
                Log::error("플러그인 레이아웃 등록 실패: {$layoutFile}", [
                    'plugin' => $identifier,
                    'error' => $e->getMessage(),
                ]);
                LifecycleWarnings::current()->add('layout_register', basename((string) $layoutFile), $e->getMessage());
            }
        }

        // 레이아웃 캐시 무효화
        $this->invalidateLayoutCache($identifier);

        Log::info('플러그인 레이아웃 전체 등록 완료', [
            'plugin' => $identifier,
            'registered_count' => $registeredCount,
        ]);

        return $registeredCount;
    }

    // `.json` 만 훑던 `scanLayoutFiles()` 는 지웠다 — 유일한 호출처였던 `countPluginLayoutFiles()`
    // 가 설치 경로와 같은 소스 수집 규약(`ValidatesLayoutFiles::countInstallableLayouts()`)으로
    // 옮겨가 호출처가 0 이 됐다. 소스를 보지 못하는 스캐너를 남겨 두면 다음 사람이 그것을 집어
    // 쓰게 되고, 그 자리가 다시 `.json` 전용으로 굳는다(같은 이유로 `resolvePartial` 의 침묵
    // 반환도 함께 지웠다). 재귀 스캔이 필요하면 `ValidatesLayoutFiles::scanLayoutFilesRecursively()`
    // 를 쓴다 — 두 매니저가 공유하는 한 벌이다.

    /**
     * 파일 경로를 기반으로 레이아웃 이름을 생성합니다.
     *
     * 이 메서드는 `.json` 확장자만 제거하므로 **런타임 계약(`.json`) 경로 전용**입니다.
     * 소스 SSoT(`.g7.html`)를 포함한 정본 경로는 {@see ValidatesLayoutFiles::generateLayoutNameFromPath()}
     * 가 담당하며 두 확장자를 모두 제거합니다. 종전 독블록은 예시 입력을 `.g7.html` 로 적어
     * 본문 동작과 정반대였고(그 입력을 넣으면 확장자가 남는다), 호출처가 없어 드러나지 않았습니다.
     *
     * 예시: plugins/sirsoft-payment/resources/layouts/admin/index.json
     *       -> sirsoft-payment_admin_index
     *
     * @param  string  $basePath  레이아웃 기본 경로
     * @param  string  $filePath  레이아웃 파일 경로 (`.json`)
     * @param  string  $identifier  플러그인 식별자
     * @return string 생성된 레이아웃 이름
     */
    protected function generateLayoutName(string $basePath, string $filePath, string $identifier): string
    {
        // 상대 경로 추출 (basePath 기준)
        $relativePath = str_replace($basePath.DIRECTORY_SEPARATOR, '', $filePath);

        // .json 확장자 제거
        $relativePath = preg_replace('/\.json$/i', '', $relativePath);

        // 디렉토리 구분자를 언더스코어로 변환
        $layoutPath = str_replace([DIRECTORY_SEPARATOR, '/'], '_', $relativePath);

        // 레이아웃 이름 생성: {identifier}_{path}
        return $identifier.'_'.$layoutPath;
    }

    /**
     * 레이아웃을 특정 템플릿에 등록합니다 — 행 쓰기는 {@see LayoutRowSynchronizer} 를 지납니다.
     *
     * @param  Template  $template  템플릿 모델
     * @param  string  $layoutName  레이아웃 이름
     * @param  array  $layoutData  레이아웃 데이터 (서비스용)
     * @param  string  $pluginIdentifier  플러그인 식별자
     * @param  array|null  $layoutOriginal  조각 출처 표식이 있는 원본 (없으면 $layoutData)
     * @param  LayoutSyncMode  $mode  동기화 모드 (활성화는 Keep)
     * @param  array|null  $backupOriginal  업데이트 백업을 컴파일한 이전 판 원본
     * @return LayoutSyncEntry 결과
     */
    protected function registerLayoutToTemplate(Template $template, string $layoutName, array $layoutData, string $pluginIdentifier, ?array $layoutOriginal = null, LayoutSyncMode $mode = LayoutSyncMode::Keep, ?array $backupOriginal = null): LayoutSyncEntry
    {
        return $this->layoutSynchronizer()->syncLayout(
            [
                'template_id' => $template->id,
                'template' => (string) $template->identifier,
                'name' => $layoutName,
                'source_type' => LayoutSourceType::Plugin,
                'source_identifier' => $pluginIdentifier,
                'track_extends' => true,
            ],
            $layoutData,
            $layoutOriginal ?? $layoutData,
            $mode,
            $backupOriginal
        );
    }

    /**
     * 플러그인 레이아웃 관련 캐시를 무효화합니다.
     *
     * @param  string  $pluginIdentifier  플러그인 식별자
     * @return void 반환값 없음
     */
    protected function invalidateLayoutCache(string $pluginIdentifier): void
    {
        $this->invalidateExtensionLayoutCache($pluginIdentifier, 'plugin');
    }

    // partial 해석기(resolveAllPartials·resolvePartial·resolvePartialPath 등)는 이 클래스에
    // 한 벌 더 있었으나 지웠다 — `Traits\ValidatesLayoutFiles` 와 같은 일을 하는 복제본이었고,
    // PHP 는 클래스 메서드가 트레이트를 이기므로 트레이트에만 들어간 개선(`partials/…` 를 layouts
    // 루트 기준으로 폴백)이 플러그인 설치 경로에는 닿지 않았다. 규칙이 확장 유형에 따라 갈리던
    // 상태라 한 벌로 합쳤다.

    /**
     * 플러그인의 레이아웃 확장을 등록합니다.
     *
     * 플러그인의 resources/extensions 디렉토리에서 fragment 소스를 읽어
     * 활성화된 모든 템플릿(admin, user)에 확장을 등록합니다 — 붙을 자리가 있는 템플릿에만(컴파일은 템플릿 무관).
     *
     * 소스 선택·읽기는 {@see CollectsFragmentSources::loadFragmentDefinitions()}
     * 가 담당한다 — 종전에는 여기서 `File::get`+`json_decode` 로 직행해 소스(`.g7.html`)을
     * 보지 않았고, 그래서 활성화 경로만 규약 밖에 남아 있었다.
     *
     * @param  PluginInterface  $plugin  플러그인 인스턴스
     * @param  bool  $preserveModified  관리자 수정 보존(병합) 여부 — 활성화는 keep, 업데이트는 그 업데이트의 전략
     * @param  string|null  $backupPath  업데이트 백업 디렉토리 (원본 본문이 없는 조각 행의 비교 기준)
     * @param  LayoutSyncReport|null  $report  결과를 모을 보고
     * @return void 반환값 없음
     */
    protected function registerLayoutExtensions(PluginInterface $plugin, bool $preserveModified = true, ?string $backupPath = null, ?LayoutSyncReport $report = null): void
    {
        $extensionFiles = $plugin->getLayoutExtensions();
        $identifier = $plugin->getIdentifier();

        // 활성화된 모든 템플릿 조회 (admin + user)
        $allTemplates = $this->templateRepository->getActive();

        if ($allTemplates->isEmpty()) {
            Log::warning("활성화된 템플릿이 없어 플러그인 레이아웃 확장을 등록할 수 없습니다: {$identifier}");

            return;
        }

        // 붙을 자리(호스트 레이아웃·확장점)가 없는 템플릿에는 등록하지 않는다 (7.2.0). 종전엔 모든 활성 템플릿에
        // 무조건 등록해 사용자 템플릿에 관리자 대상 조각(죽은 행)이 쌓였다. 조각 컴파일 자체는 템플릿과 무관하다
        // (JSON 과 동일 — 2026-09-28 결정). 호스트가 나중에 설치되는 순서 의존은 호출부가
        // `registerAllActiveExtensionsToTemplate` 재호출로 메운다.
        // 소스 디렉토리에 실재하는 조각 키 — 고아 정리는 이 집합으로 판정한다(컴파일 실패 조각의 행은 보존).
        $liveKeys = $this->fragmentSourceKeys($plugin->getExtensionsPath(), $extensionFiles);

        // 정의·백업 기준은 템플릿과 무관하다(컴파일이 템플릿을 보지 않는다) — 템플릿 루프 밖에서 한 번만 읽는다. 루프 안에서
        // 읽으면 깨진 조각 하나가 활성 템플릿 수만큼 실패 로그를 남기고, 붙지도 않는 템플릿 이름이 원인처럼 찍혔다.
        $definitions = $this->loadFragmentDefinitions($plugin->getExtensionsPath(), $extensionFiles, ['plugin' => $identifier]);
        $backupFragments = $this->layoutSynchronizer()->compileBackupFragments($backupPath, $identifier);

        foreach ($allTemplates as $template) {

            // 등록 + 백필된 옛 키 행 잇기 + 오등록·고아 행 정리를 한 번에 한다 — 등록만 하면 7.0.11 에서
            // 올라온 설치의 옛 키 행과 재활성화가 되살린 행이 새 행과 함께 살아 같은 조각이 두 번 주입된다.
            // 활성화는 keep(운영자 수정 보존), 업데이트는 그 업데이트의 전략(keep/overwrite)을 따르고 백업의 이전 판을 병합 기준으로 쓴다.
            $stats = $this->layoutExtensionService->syncSourceFragmentsToTemplate(
                $definitions,
                $liveKeys,
                LayoutSourceType::Plugin,
                $identifier,
                $template->id,
                $preserveModified,
                $backupFragments,
                $report
            );

            Log::info('플러그인 레이아웃 확장 등록 완료', [
                'plugin' => $identifier,
                'template' => $template->identifier,
                'registered' => $stats['registered'],
                'skipped_no_host' => $stats['inapplicable'],
                'deleted' => $stats['deleted'],
            ]);
        }
    }

    /**
     * 활성 확장 전부의 조각을 모든 활성 템플릿에 다시 등록합니다 (순서 의존 완화, 멱등).
     *
     * 적용 필터는 "호스트 레이아웃이 아직 없으면 건너뜀" 이라, 호스트를 가진 확장이 나중에 설치되면 그 호스트를
     * 겨냥한 다른 확장의 조각이 빠진 채 남는다. 그래서 확장 활성화·업데이트는 자기 등록을 마친 직후 이 메서드로
     * 전 템플릿을 한 번 더 훑는다 — 등록은 `updateOrCreate` 라 여러 번 불러도 같은 결과다.
     *
     * @return void 반환값 없음
     */
    protected function reregisterActiveExtensionsToAllTemplates(): void
    {
        foreach ($this->templateRepository->getActive() as $template) {
            try {
                $this->layoutExtensionService->registerAllActiveExtensionsToTemplate($template->id);
            } catch (\Throwable $e) {
                Log::error('활성 확장 조각 재등록 실패', [
                    'template' => $template->identifier,
                    'error' => $e->getMessage(),
                ]);
                LifecycleWarnings::current()->add('layout_extension_reregister', (string) $template->identifier, $e->getMessage());
            }
        }
    }

    /**
     * 플러그인의 레이아웃 확장을 복원합니다.
     *
     * 플러그인 재활성화 시 soft delete된 확장을 복원합니다.
     *
     * @param  PluginInterface  $plugin  플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function restoreLayoutExtensions(PluginInterface $plugin): void
    {
        try {
            // 소스에 실재하는 조각 키의 행만 되살린다 — 고아 정리가 지운 옛 행까지 살리면 두 번 주입된다.
            // 키 집합은 조각 디렉토리를 규약(CollectsFragmentSources)으로 직접 훑어 얻는다. 목록 밖 행은 뒤따르는
            // 등록이 withTrashed 조회로 필요한 만큼 되살린다.
            $restoredCount = $this->layoutExtensionService->restoreBySource(
                LayoutSourceType::Plugin,
                $plugin->getIdentifier(),
                $this->fragmentSourceKeys($plugin->getExtensionsPath(), [])
            );

            if ($restoredCount > 0) {
                Log::info('플러그인 레이아웃 확장 복원 완료', [
                    'plugin' => $plugin->getIdentifier(),
                    'restored_count' => $restoredCount,
                ]);
            }
        } catch (\Exception $e) {
            Log::error("플러그인 레이아웃 확장 복원 실패: {$plugin->getIdentifier()}", [
                'error' => $e->getMessage(),
            ]);
            LifecycleWarnings::current()->add('layout_extension_restore', $plugin->getIdentifier(), $e->getMessage());

            // 복원 실패가 플러그인 활성화를 중단시키지 않음
        }
    }

    /**
     * 플러그인의 레이아웃 확장을 제거합니다 (soft delete).
     *
     * 플러그인 비활성화 시 해당 플러그인의 확장을 soft delete합니다.
     *
     * @param  PluginInterface  $plugin  플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function unregisterLayoutExtensions(PluginInterface $plugin): void
    {
        try {
            $deletedCount = $this->layoutExtensionService->unregisterBySource(
                LayoutSourceType::Plugin,
                $plugin->getIdentifier()
            );

            if ($deletedCount > 0) {
                Log::info('플러그인 레이아웃 확장 soft delete 완료', [
                    'plugin' => $plugin->getIdentifier(),
                    'deleted_count' => $deletedCount,
                ]);
            }
        } catch (\Exception $e) {
            Log::error("플러그인 레이아웃 확장 soft delete 실패: {$plugin->getIdentifier()}", [
                'error' => $e->getMessage(),
            ]);
            LifecycleWarnings::current()->add('layout_extension_unregister', $plugin->getIdentifier(), $e->getMessage());

            // 확장 삭제 실패가 플러그인 비활성화를 중단시키지 않음
        }
    }

    /**
     * 플러그인의 레이아웃 확장을 영구 삭제합니다.
     *
     * 플러그인 삭제(uninstall) 시 호출됩니다.
     *
     * @param  PluginInterface  $plugin  플러그인 인스턴스
     * @return void 반환값 없음
     */
    protected function deleteLayoutExtensions(PluginInterface $plugin): void
    {
        try {
            $deletedCount = app(LayoutDeletionService::class)->forceDeleteExtensionsBySource(
                LayoutSourceType::Plugin,
                $plugin->getIdentifier(),
                'uninstall'
            );

            if ($deletedCount > 0) {
                Log::info('플러그인 레이아웃 확장 영구 삭제 완료', [
                    'plugin' => $plugin->getIdentifier(),
                    'deleted_count' => $deletedCount,
                ]);
            }
        } catch (\Exception $e) {
            Log::error("플러그인 레이아웃 확장 영구 삭제 실패: {$plugin->getIdentifier()}", [
                'error' => $e->getMessage(),
            ]);
            LifecycleWarnings::current()->add('cleanup', $plugin->getIdentifier(), $e->getMessage());
        }
    }

    /**
     * 플러그인의 레이아웃을 파일에서 다시 읽어 DB에 갱신합니다.
     *
     * 활성화된 플러그인의 레이아웃 파일을 다시 스캔해 admin/user 디렉토리 위치에 맞는 템플릿에 동기화한다. 모든 행 쓰기는
     * {@see LayoutRowSynchronizer} 를 지난다 — keep 이면 운영자가 고친 화면은 조각 단위로 병합하고, 새 버전에서 빠진
     * 화면(layouts 디렉토리째 빠진 경우 포함)이라도 운영자 수정본이면 남긴다(D4). 삭제 후보는 이전 판 파일 목록에 있던
     * 이름뿐이다(W15). overwrite 면 새 판으로 덮는다(수동 「레이아웃 갱신」).
     *
     * @param  string  $pluginName  플러그인명
     * @param  bool|LayoutSyncMode  $preserveModified  동기화 모드 (keep 이 기본 — 운영자가 고친 화면을 병합해 보존, overwrite 면 새 판으로 덮음). bool 은 호환용(true = keep)
     * @param  string|null  $backupPath  업데이트 백업 디렉토리 — 원본 본문이 없는 행의 비교 기준을 만든다
     * @param  LayoutSyncReport|null  $report  결과를 모을 보고 (업데이트 경로가 조각 사전 재등록 결과와 합칠 때)
     * @return array{success: bool, layouts_refreshed: int, created: int, updated: int, deleted: int, unchanged: int, skipped: int, extensions_refreshed?: int, layout_sync: array<string, mixed>, layout_warnings: array<int, array<string, string>>} 갱신 결과 (빈 자리로 등록한 조각 참조 경고 포함)
     *
     * @throws \Exception 플러그인을 찾을 수 없거나 레이아웃 갱신 실패 시
     */
    public function refreshPluginLayouts(string $pluginName, bool|LayoutSyncMode $preserveModified = LayoutSyncMode::Keep, ?string $backupPath = null, ?LayoutSyncReport $report = null): array
    {
        // 레이아웃 갱신은 작업 잠금을 잡지 않는다 — 갱신 한 번을 작업 범위로 열어 검증·확장점 등록이 컴파일 산출과 설치 소스 판정을
        // 나눠 쓰게 하고, 번들 자동 전환(7.2.3)이 있었으면 그 기록을 결과에 싣는다(활동 로그·결과 창). 이미 범위 안(업데이트)이면 그대로 간다.
        if (! LayoutCompileScope::active()) {
            return LayoutCompileScope::run(fn (): array => $this->refreshPluginLayouts($pluginName, $preserveModified, $backupPath, $report)
                + BundledLayoutSourceAutoSwitch::resultFields(self::normalizeLayoutInstallSource(config('template.layout_markup.install_source'))));
        }

        // 업데이트 미리보기는 새 판 디렉토리를 읽는다 — 그 동안 마크업 컴파일의 소유 확장을 이 플러그인으로 고정한다.
        if (LayoutSyncOptions::current()->sourceRoot !== null && $this->compileContextOverride === null) {
            return $this->withLayoutSourceContext($pluginName, fn () => $this->refreshPluginLayouts($pluginName, $preserveModified, $backupPath, $report));
        }

        $plugin = $this->getPlugin($pluginName);

        if (! $plugin) {
            throw new \Exception(__('plugins.errors.plugin_not_found', ['name' => $pluginName]));
        }

        // 플러그인이 활성화 상태인지 확인
        $pluginRecord = $this->pluginRepository->findByIdentifier($pluginName);
        if (! $pluginRecord || $pluginRecord->status !== 'active') {
            throw new \Exception(__('plugins.errors.plugin_not_active', ['name' => $pluginName]));
        }

        $identifier = $plugin->getIdentifier();
        $layoutsPath = $this->layoutSourceRoot('plugins', $pluginName).'/resources/layouts';
        $mode = $preserveModified instanceof LayoutSyncMode ? $preserveModified : LayoutSyncMode::fromPreserve($preserveModified);
        $preserveModified = $mode === LayoutSyncMode::Keep;
        $report ??= new LayoutSyncReport($mode);

        // 활성화된 admin/user 타입 템플릿 조회
        $adminTemplates = $this->templateRepository->getActiveByType('admin');
        $userTemplates = $this->templateRepository->getActiveByType('user');

        if ($adminTemplates->isEmpty() && $userTemplates->isEmpty()) {
            Log::warning("활성화된 admin/user 템플릿이 없어 플러그인 레이아웃을 갱신할 수 없습니다: {$pluginName}");

            return ['success' => true, 'layouts_refreshed' => 0, 'created' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0, 'skipped' => 0, 'layout_sync' => $report->toArray(), 'layout_preview' => $report->toPreviewArray(), 'layout_warnings' => [], 'warnings' => LifecycleWarnings::current()->all()];
        }

        $stats = ['created' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0, 'skipped' => 0];
        $synchronizer = $this->layoutSynchronizer();
        $backupOriginals = $synchronizer->compileBackupOriginals($backupPath, 'plugins', $identifier);
        $previousNames = $backupOriginals !== [] ? array_keys($backupOriginals) : null;

        // 레이아웃 검증 (등록 전 모든 레이아웃 파일 유효성 검사). 디렉토리째 사라진 새 버전이면 빈 목록 —
        // 모든 행이 "새 버전에서 빠진 행" 규칙을 탄다(L17, 종전엔 수정본까지 전부 영구 삭제).
        $validatedLayouts = [];
        $layoutWarnings = [];

        if (File::exists($layoutsPath)) {
            $validatedLayouts = $this->validateLayoutFiles($layoutsPath, $identifier, 'plugin', true);

            // 7.0 JSON 레이아웃의 깨진 조각 참조는 빈 자리로 등록된다 — 결과에 실어 알린다.
            // 검증이 돈 경우에만 꺼낸다 — 디렉토리가 없을 때 꺼내면 다른 확장이 남긴 경고가 섞인다.
            $layoutWarnings = $this->takeLayoutIncludeWarnings();
        }

        // 레이아웃을 타입별로 그룹화
        $layoutsByType = ['admin' => [], 'user' => []];
        foreach ($validatedLayouts as $layout) {
            $targetType = $this->getLayoutTargetType($layoutsPath, $layout['file']);
            if ($targetType === null) {
                continue;  // 루트 파일 스킵
            }
            $layoutsByType[$targetType][] = $layout;
        }

        // 각 타입별로 해당 템플릿에 동기화
        foreach (['admin' => $adminTemplates, 'user' => $userTemplates] as $type => $templates) {
            if ($templates->isEmpty()) {
                continue;
            }

            $typeLayouts = $layoutsByType[$type];
            $typeLayoutNames = array_map(fn ($layout) => $identifier.'.'.$layout['layout_name'], $typeLayouts);

            foreach ($templates as $template) {
                foreach ($typeLayouts as $validatedLayout) {
                    $layoutName = $identifier.'.'.$validatedLayout['layout_name'];

                    try {
                        $entry = $this->registerLayoutToTemplate($template, $layoutName, $validatedLayout['data'], $identifier, $validatedLayout['original'], $mode, $backupOriginals[$layoutName] ?? null);
                        $this->tallyLayoutSync($stats, $entry);
                        $report->add($entry);
                    } catch (\Exception $e) {
                        Log::error("플러그인 레이아웃 동기화 실패: {$validatedLayout['file']}", [
                            'plugin' => $identifier,
                            'error' => $e->getMessage(),
                        ]);
                        LifecycleWarnings::current()->add('layout_refresh', basename((string) $validatedLayout['file']), $e->getMessage());
                    }
                }

                // DB에만 있고 파일에 없는 레이아웃 — 이전 판 파일 목록에 있던 이름만 삭제 후보, 운영자 수정본은 keep 에서 남긴다.
                $existingLayouts = $this->layoutRepository->streamByTemplateIdWithFilter($template->id, 'plugin', $identifier);

                foreach ($existingLayouts as $layout) {
                    if (in_array($layout->name, $typeLayoutNames, true)) {
                        continue;
                    }

                    $entry = $synchronizer->removeMissingLayout(
                        $layout,
                        (string) $template->identifier,
                        $mode,
                        $synchronizer->isRemovalCandidate($layout, $previousNames, $identifier.'.')
                    );
                    $this->tallyLayoutSync($stats, $entry);
                    $report->add($entry);
                }
            }
        }

        // 레이아웃 캐시 무효화
        $this->invalidateLayoutCache($identifier);

        $totalRefreshed = $stats['created'] + $stats['updated'];

        Log::info('플러그인 레이아웃 동기화 완료', [
            'plugin' => $identifier,
            'created' => $stats['created'],
            'updated' => $stats['updated'],
            'deleted' => $stats['deleted'],
            'unchanged' => $stats['unchanged'],
            'skipped' => $stats['skipped'],
        ]);

        // 레이아웃 확장(extension)은 모든 활성 템플릿에 적용될 수 있으므로
        // admin 템플릿뿐만 아니라 모든 활성 템플릿에 대해 갱신
        $allActiveTemplates = $this->templateRepository->getActive();
        $extensionStats = $this->refreshLayoutExtensions($plugin, $allActiveTemplates, $preserveModified, $backupPath, $report);

        // 레이아웃 또는 레이아웃 확장이 실제로 변경된 경우에만 캐시 버전 증가
        $extensionChanged = ($extensionStats['created'] ?? 0) > 0 || ($extensionStats['updated'] ?? 0) > 0;
        if ($totalRefreshed > 0 || $stats['deleted'] > 0 || $extensionChanged) {
            $this->incrementExtensionCacheVersion();

            // 레이아웃 변경 시 routes/language 캐시도 함께 무효화
            $this->clearAllTemplateRoutesCaches();
            $this->clearAllTemplateLanguageCaches();
        }

        return [
            'success' => true,
            'layouts_refreshed' => $totalRefreshed,
            'created' => $stats['created'],
            'updated' => $stats['updated'],
            'deleted' => $stats['deleted'],
            'unchanged' => $stats['unchanged'],
            'skipped' => $stats['skipped'] + ($extensionStats['skipped'] ?? 0),
            'extensions_refreshed' => $extensionStats['refreshed'] ?? 0,
            'layout_sync' => $report->toArray(), 'layout_preview' => $report->toPreviewArray(),
            'layout_warnings' => $layoutWarnings,
            'warnings' => LifecycleWarnings::current()->all(),
        ];
    }

    /**
     * 플러그인의 레이아웃 확장을 파일에서 다시 읽어 DB에 갱신합니다.
     *
     * @param  PluginInterface  $plugin  플러그인 인스턴스
     * @param  Collection  $templates  조각을 동기화할 템플릿 컬렉션
     * @param  bool  $preserveModified  관리자가 편집한 확장을 보존(병합)할지 여부 (--layout-strategy=keep)
     * @param  string|null  $backupPath  업데이트 백업 디렉토리
     * @param  LayoutSyncReport|null  $report  결과를 모을 보고
     * @return array{refreshed: int, created: int, updated: int, deleted: int, skipped: int} 갱신 통계
     */
    protected function refreshLayoutExtensions(PluginInterface $plugin, $templates, bool $preserveModified = false, ?string $backupPath = null, ?LayoutSyncReport $report = null): array
    {
        return $this->refreshExtensionLayoutExtensions($plugin, $templates, LayoutSourceType::Plugin, $preserveModified, $backupPath, $report);
    }

    /**
     * _pending 또는 _bundled에서 활성 디렉토리로 플러그인을 복사합니다.
     *
     * _pending을 우선 확인하고, 없으면 _bundled를 확인합니다.
     * 이미 활성 디렉토리에 존재하면 아무 작업도 하지 않습니다.
     *
     * @param  string  $pluginName  플러그인명 (identifier)
     * @param  \Closure|null  $onProgress  진행 콜백 (?string $step, string $message)
     * @param  bool  $force  true 면 활성 디렉토리가 이미 있어도 원본으로 덮어쓴다
     * @return array<int, string> 강제 재복사가 남긴 옛 클래스 파일 (훅 캐시 재생성 뒤 정리)
     */
    protected function copyFromPendingOrBundled(string $pluginName, ?\Closure $onProgress = null, bool $force = false): array
    {
        $activePath = $this->pluginsPath.DIRECTORY_SEPARATOR.$pluginName;

        // force=false 시 활성 디렉토리 존재하면 스킵.
        // force=true 시 불완전 활성 디렉토리(manifest 누락 등)를 원본으로 덮어씀.
        if (! $force && File::isDirectory($activePath)) {
            return [];
        }

        // _pending 우선 확인
        if (ExtensionPendingHelper::isPending($this->pluginsPath, $pluginName)) {
            $sourcePath = ExtensionPendingHelper::getPendingPath($this->pluginsPath, $pluginName);
            $carried = ExtensionPendingHelper::copyToActive($sourcePath, $activePath, $onProgress, retainRemovedClassFiles: $force);
            Log::info('플러그인을 _pending에서 활성 디렉토리로 복사', ['plugin' => $pluginName, 'force' => $force]);

            return $carried;
        }

        // _bundled 확인
        if (ExtensionPendingHelper::isBundled($this->pluginsPath, $pluginName)) {
            $sourcePath = ExtensionPendingHelper::getBundledPath($this->pluginsPath, $pluginName);
            // 번들 설치는 받는 단계가 없어 복사 전에 공간을 잰다 — ZIP 설치와 같은 판정·같은 문장(P6, 7.2.3 계획 대조 3회차)
            app(DiskSpaceGuard::class)->assertForDirectory($sourcePath, null, $this->pluginsPath);
            $carried = ExtensionPendingHelper::copyToActive($sourcePath, $activePath, $onProgress, retainRemovedClassFiles: $force);
            Log::info('플러그인을 _bundled에서 활성 디렉토리로 복사', ['plugin' => $pluginName, 'force' => $force]);

            return $carried;
        }

        return [];
    }

    /**
     * 활성 디렉토리가 없는 설치 플러그인을 `_pending`·`_bundled` 원본으로 되살리고 메모리에 다시 읽습니다.
     *
     * 활성 디렉토리가 이미 있으면(불완전 디렉토리 포함) 건드리지 않는다 — 그 경우는 `plugin:install --force` 가 맡는다.
     *
     * @param  string  $pluginName  플러그인 식별자
     * @param  \Closure|null  $onProgress  진행 콜백
     * @return void 반환값 없음
     */
    protected function restoreMissingActiveDirectory(string $pluginName, ?\Closure $onProgress = null): void
    {
        $activePath = $this->pluginsPath.DIRECTORY_SEPARATOR.$pluginName;

        if (File::isDirectory($activePath)) {
            return;
        }

        $this->copyFromPendingOrBundled($pluginName, $onProgress);

        if (! File::isDirectory($activePath)) {
            return;
        }

        ExtensionManager::registerExtensionAutoloadPaths('plugins', $pluginName);
        $this->reloadPlugin($pluginName);
        Log::warning('활성 디렉토리가 없는 설치 플러그인을 원본에서 되살렸습니다', ['plugin' => $pluginName]);
    }

    /**
     * 플러그인 인스턴스를 재로드합니다.
     *
     * 업데이트 후 새 파일에서 플러그인을 다시 로드합니다.
     *
     * @param  string  $pluginName  플러그인명
     * @return bool 새 파일의 플러그인 클래스를 읽어 등록했으면 true (진입 파일이 없거나 클래스를 못 찾으면 false)
     */
    protected function reloadPlugin(string $pluginName): bool
    {
        $this->ensurePendingAndBundledLoaded();

        $pluginDir = $this->pluginsPath.DIRECTORY_SEPARATOR.$pluginName;
        $pluginFile = $pluginDir.DIRECTORY_SEPARATOR.'plugin.php';

        if (! File::exists($pluginFile)) {
            return false;
        }

        $namespace = $this->convertDirectoryToNamespace($pluginName);
        $pluginClass = "Plugins\\{$namespace}\\Plugin";

        $plugin = null;

        if (class_exists($pluginClass, false)) {
            // 클래스가 이미 메모리에 있으면 eval로 새 버전 로드
            $plugin = $this->evalFreshPlugin($pluginFile, $pluginClass, $pluginDir);
            if ($plugin !== null) {
                $this->rememberFreshExtensionInstance($pluginClass, $pluginFile, $plugin);
            }
        } else {
            $hashBeforeLoad = md5_file($pluginFile) ?: null;
            require_once $pluginFile;
            $this->rememberLoadedExtensionClassFile($pluginClass, $pluginFile, $hashBeforeLoad);
            if (class_exists($pluginClass)) {
                $plugin = new $pluginClass;
            }
        }

        if ($plugin instanceof PluginInterface) {
            $this->plugins[$pluginName] = $plugin;

            // 플러그인 config 파일 로드
            $this->loadPluginConfig($plugin);

            // 훅 리스너 자동 등록
            $this->registerPluginHookListeners($plugin);

            // pending/bundled 목록에서 제거
            unset($this->pendingPlugins[$pluginName]);
            unset($this->bundledPlugins[$pluginName]);

            // 확장 미들웨어 인덱스 무효화 — 재로드된 플러그인의 갱신된 미들웨어 선언 반영.
            ExtensionMiddlewareRegistry::flush();

            return true;
        }

        // 진입 파일은 있는데 클래스가 없다(네임스페이스 오타 등) — 옛 인스턴스가 남은 채 조용히 넘어가지 않게 경고 (7.1.3)
        Log::warning('plugin.php 는 있지만 플러그인 클래스를 찾을 수 없어 다시 읽지 않았습니다', [
            'plugin' => $pluginName,
            'expected_class' => $pluginClass,
        ]);

        return false;
    }

    /**
     * eval을 사용하여 플러그인 클래스를 새로 로드합니다.
     *
     * PHP는 동일 프로세스에서 클래스 재정의가 불가하므로,
     * 클래스명을 임시 변경하여 eval로 메모리에서 로드합니다.
     * 파일 I/O는 읽기만 수행합니다.
     *
     * @param  string  $pluginFile  plugin.php 파일 경로
     * @param  string  $pluginClass  원본 클래스 FQCN
     * @param  string  $pluginDir  플러그인 디렉토리 경로
     * @return ?PluginInterface 새로 읽은 플러그인 인스턴스(읽지 못하면 null)
     */
    protected function evalFreshPlugin(string $pluginFile, string $pluginClass, string $pluginDir): ?PluginInterface
    {
        $uid = '_fresh_'.uniqid();

        // 클래스명만 변경 (namespace 유지 → use/extends 정상 작동), __DIR__·__FILE__ 은 진입 파일 위치로 (공개 #159)
        $content = ExtensionEntrySource::forEval($pluginFile, 'Plugin', 'Plugin'.$uid);
        if ($content === null) {
            return null;
        }

        eval($content);

        $namespace = substr($pluginClass, 0, strrpos($pluginClass, '\\'));
        $freshClass = $namespace.'\\Plugin'.$uid;

        if (! class_exists($freshClass)) {
            return null;
        }

        $plugin = new $freshClass;

        // pluginPath 수동 설정 (eval 클래스는 ReflectionClass::getFileName()이 비정상)
        $ref = new \ReflectionClass(AbstractPlugin::class);
        $prop = $ref->getProperty('pluginPath');
        $prop->setAccessible(true);
        $prop->setValue($plugin, $pluginDir);

        return $plugin instanceof PluginInterface ? $plugin : null;
    }

    /**
     * 단일 플러그인의 업데이트 가능 여부를 확인합니다.
     *
     * 일반 업데이트 우선순위:
     *   1. GitHub URL 존재 + API 조회 성공
     *      a. 소스 미지정이고 번들 판이 GitHub 최신·현재보다 높음 → 'bundled' 소스 반환 (코어와 함께 배포된 번들이 호환 기준 —
     *         확장 공개 릴리스가 코어 출시보다 늦을 때 「업데이트 없음」으로 끝나던 문제)
     *      b. GitHub 버전 > 현재 → 'github' 소스 반환
     *      c. 그 밖 → "업데이트 없음"
     *   2. GitHub URL 없음 OR API 조회 실패 → _bundled 폴백 (안전망, `github` 지정이면 폴백하지 않음)
     *   `bundled` 지정이면 GitHub 를 보지 않고 번들만 비교한다 (CLI `--source`).
     *
     * --force 업데이트 우선순위는 resolveForceUpdateSource() 참조 (번들 우선).
     *
     * 참고: _pending 디렉토리는 install 경로에서만 사용되며 update 에서는 참조하지 않음.
     *
     * GitHub 조회에 실패하면 응답에 `check_error`(사유)를 더한다 — 번들 대체·「업데이트 없음」 답과 「확인하지 못함」을
     * 가르기 위해서다. 조회에 성공했거나 릴리스가 아직 없으면 키가 없다.
     *
     * @param  string  $identifier  플러그인 식별자
     * @param  string|null  $source  소스 지정 (`bundled`·`github`, null 이면 자동 — GitHub·번들 중 높은 버전)
     * @return array{update_available: bool, update_source: string|null, latest_version: string|null, current_version: string|null, check_error?: string} 업데이트 확인 결과
     */
    public function checkPluginUpdate(string $identifier, ?string $source = null): array
    {
        $this->ensurePendingAndBundledLoaded();

        $record = $this->pluginRepository->findByIdentifier($identifier);
        if (! $record) {
            return $this->buildPluginUpdateResponse(false, null, null, null, null);
        }

        $currentVersion = $record->version;
        $plugin = $this->getPlugin($identifier);
        // 활성 manifest 의 g7_version (github 경로 베스트 이펙트 + 폴백)
        $activeRequiredCoreVersion = $plugin ? $plugin->getRequiredCoreVersion() : null;

        // GitHub 조회에 실패했으면 그 사유 — 아래 모든 응답에 `check_error` 로 싣는다(번들 대체·「없음」과 구분)
        $checkError = null;

        // 1. GitHub URL이 있으면 GitHub에서 최신 버전 확인 (번들 지정이면 건너뜀)
        if ($source !== 'bundled' && $plugin && $plugin->getGithubUrl()) {
            $this->resetGithubVersionCheckError();
            try {
                $latestVersion = $this->fetchLatestVersion($plugin);
            } catch (\Throwable $e) {
                Log::warning('플러그인 GitHub 버전 조회 실패', [
                    'plugin' => $identifier,
                    'url' => $plugin->getGithubUrl(),
                    'error' => $e->getMessage(),
                ]);
                $latestVersion = null;
                $this->recordGithubVersionCheckError($e->getMessage());
            }
            $checkError = $latestVersion === null ? $this->githubVersionCheckError() : null;

            if ($latestVersion !== null) {
                // 소스를 지정하지 않았으면 코어와 함께 배포된 번들이 공개 최신보다 새 판일 때 번들을 후보로 본다 — 확장 공개
                // 릴리스가 코어 출시보다 늦으면 GitHub 결과만 믿어 「업데이트 없음」으로 끝났다(W3 실측: 번들 1.1.0, 공개 1.0.4).
                $bundled = $source === null ? $this->bundledPluginUpdateCandidate($identifier, $activeRequiredCoreVersion) : null;
                if ($bundled !== null
                    && version_compare($bundled['version'], $latestVersion, '>')
                    && version_compare($bundled['version'], $currentVersion, '>')) {
                    return $this->buildPluginUpdateResponse(true, 'bundled', $bundled['version'], $currentVersion, $bundled['required']);
                }

                // GitHub 조회 성공 → GitHub 결과 기준 (위에서 더 높은 번들 판은 이미 후보로 돌려줬다)
                // GitHub 경로는 release manifest 미다운로드 → 현재 활성 manifest 의 g7_version 으로
                // 베스트 이펙트 호환성 판정. 정확한 판정은 staging 단계 (A.1) 에서 수행됨.
                if (version_compare($latestVersion, $currentVersion, '>')) {
                    return $this->buildPluginUpdateResponse(
                        true,
                        'github',
                        $latestVersion,
                        $currentVersion,
                        $activeRequiredCoreVersion
                    );
                }

                return $this->buildPluginUpdateResponse(
                    false,
                    null,
                    $currentVersion,
                    $currentVersion,
                    $activeRequiredCoreVersion
                );
            }

            // GitHub 조회 실패 → _bundled 폴백 안내
            Log::info('플러그인 업데이트 확인: GitHub 조회 실패로 bundled 폴백', [
                'plugin' => $identifier,
            ]);
        }

        // github 지정 — 번들로 폴백하지 않는다(문서: GitHub 단독).
        if ($source === 'github') {
            return $this->withUpdateCheckError(
                $this->buildPluginUpdateResponse(false, null, $currentVersion, $currentVersion, $activeRequiredCoreVersion),
                $checkError,
            );
        }

        // 2. _bundled에서 업데이트 확인 (GitHub URL 없음 OR GitHub 조회 실패)
        if (isset($this->bundledPlugins[$identifier])) {
            $bundledVersion = $this->bundledPlugins[$identifier]['version'] ?? null;
            $bundledRequired = $this->resolveUpdateTargetRequiredCoreVersion('bundled', $this->bundledPlugins[$identifier], $activeRequiredCoreVersion);
            if ($bundledVersion && version_compare($bundledVersion, $currentVersion, '>')) {
                return $this->withUpdateCheckError($this->buildPluginUpdateResponse(
                    true,
                    'bundled',
                    $bundledVersion,
                    $currentVersion,
                    $bundledRequired
                ), $checkError);
            }
        } else {
            $bundledMeta = ExtensionPendingHelper::loadBundledExtensions($this->pluginsPath, 'plugin.json');
            if (isset($bundledMeta[$identifier])) {
                $bundledVersion = $bundledMeta[$identifier]['version'] ?? null;
                $bundledRequired = $this->resolveUpdateTargetRequiredCoreVersion('bundled', $bundledMeta[$identifier], $activeRequiredCoreVersion);
                if ($bundledVersion && version_compare($bundledVersion, $currentVersion, '>')) {
                    return $this->withUpdateCheckError($this->buildPluginUpdateResponse(
                        true,
                        'bundled',
                        $bundledVersion,
                        $currentVersion,
                        $bundledRequired
                    ), $checkError);
                }
            }
        }

        // 4. 업데이트 없음
        return $this->withUpdateCheckError($this->buildPluginUpdateResponse(
            false,
            null,
            $currentVersion,
            $currentVersion,
            $activeRequiredCoreVersion
        ), $checkError);
    }

    /**
     * 번들(`_bundled`) 판 플러그인의 버전과 코어 요구 버전을 돌려줍니다 — 번들에 없으면 null.
     *
     * @param  string  $identifier  플러그인 식별자
     * @param  string|null  $activeRequiredCoreVersion  설치본의 코어 요구 버전 (번들 manifest 에 없을 때의 폴백)
     * @return array{version: string, required: string|null}|null 번들 후보
     */
    private function bundledPluginUpdateCandidate(string $identifier, ?string $activeRequiredCoreVersion): ?array
    {
        $this->ensurePendingAndBundledLoaded();

        $meta = $this->bundledPlugins[$identifier]
            ?? (ExtensionPendingHelper::loadBundledExtensions($this->pluginsPath, 'plugin.json')[$identifier] ?? null);
        $version = is_array($meta) ? ($meta['version'] ?? null) : null;

        if (! is_string($version) || $version === '') {
            return null;
        }

        return ['version' => $version, 'required' => $this->resolveUpdateTargetRequiredCoreVersion('bundled', $meta, $activeRequiredCoreVersion)];
    }

    /**
     * checkPluginUpdate 응답 페이로드 빌더.
     *
     * 호환성 메타 (required_core_version / is_compatible / current_core_version) 을 일관되게 부착합니다.
     *
     * @param  bool  $updateAvailable  업데이트 가용 여부
     * @param  string|null  $updateSource  업데이트 소스 (github|bundled|null)
     * @param  string|null  $latestVersion  최신 버전
     * @param  string|null  $currentVersion  현재 설치된 버전
     * @param  string|null  $requiredCoreVersion  요구 코어 버전 제약 (null 이면 호환으로 간주)
     * @return array{update_available: bool, update_source: ?string, latest_version: ?string, current_version: ?string, required_core_version: ?string, is_compatible: bool, current_core_version: string} 업데이트 확인 응답(코어 호환 필드 포함)
     */
    protected function buildPluginUpdateResponse(
        bool $updateAvailable,
        ?string $updateSource,
        ?string $latestVersion,
        ?string $currentVersion,
        ?string $requiredCoreVersion,
    ): array {
        return [
            'update_available' => $updateAvailable,
            'update_source' => $updateSource,
            'latest_version' => $latestVersion,
            'current_version' => $currentVersion,
            ...$this->buildUpdateCompatibilityFields($requiredCoreVersion),
        ];
    }

    /**
     * 설치된 모든 플러그인의 업데이트를 확인하고 DB를 갱신합니다.
     *
     * GitHub 조회에 실패한 플러그인(`check_error`)은 `failures` 에 사유와 함께 담는다. 그 플러그인의 DB 값(`update_available`·
     * `latest_version`·`update_source`)은 갱신하지 않는다 — 번들 대체 판정이 「업데이트 있음」이어도 결과(`details`)에만 싣는다.
     * 덮으면 지난 확인에서 알아 둔 판 정보가 조회 실패 한 번으로 지워지거나 번들 판으로 바뀐다. 검수 서버(stage)에서는 확인 결과만 돌려주고 DB 는 갱신하지 않는다 —
     * 같은 DB 를 쓰는 운영 서버 관리자 화면의 「업데이트 있음」 표시를 검수 서버의 번들·코드 기준 판정으로 덮지 않게.
     *
     * @return array{updated_count: int, checked_count: int, details: array, failures: list<array{identifier: string, reason: string}>} 갱신 건수와 플러그인별 결과·조회 실패 목록
     */
    public function checkAllPluginsForUpdates(): array
    {
        $pluginRecords = $this->pluginRepository->getAllKeyedByIdentifier();
        $details = [];
        $failures = [];
        $updatedCount = 0;
        $checkedCount = 0;

        // 검수 서버는 공유 DB 의 업데이트 표시를 바꾸지 않는다(결과는 그대로 돌려준다)
        $persist = ! RuntimeRole::isStage();

        foreach ($pluginRecords as $identifier => $record) {
            $result = $this->checkPluginUpdate($identifier);
            $checkedCount++;

            if (isset($result['check_error'])) {
                $failures[] = ['identifier' => (string) $identifier, 'reason' => (string) $result['check_error']];

                if (! $result['update_available']) {
                    continue;
                }
            }

            // DB 갱신
            $updateData = [
                'update_available' => $result['update_available'],
                'latest_version' => $result['latest_version'],
                'update_source' => $result['update_source'],
                'updated_at' => now(),
            ];

            // GitHub 출처인 경우 changelog URL 갱신
            if ($result['update_source'] === 'github') {
                $plugin = $this->getPlugin($identifier);
                if ($plugin) {
                    $updateData['github_changelog_url'] = $this->buildChangelogUrl($plugin->getGithubUrl());
                }
            }

            // 조회에 실패한 확장은 DB 를 덮지 않는다(번들 판은 결과에만 보인다)
            if ($persist && ! isset($result['check_error'])) {
                $this->pluginRepository->updateByIdentifier($identifier, $updateData);
            }

            if ($result['update_available']) {
                $updatedCount++;
                $details[] = [
                    'identifier' => $identifier,
                    'update_available' => true,
                    'current_version' => $result['current_version'],
                    'latest_version' => $result['latest_version'],
                    'update_source' => $result['update_source'],
                ];
            }
        }

        return [
            'updated_count' => $updatedCount,
            'checked_count' => $checkedCount,
            'details' => $details,
            'failures' => $failures,
        ];
    }

    /**
     * 업데이트 미리보기용으로 GitHub 새 판을 내려받아 서명을 검증하고 임시 디렉토리에 풀어 둡니다 — 이어지는 업데이트가 토큰으로 다시 씁니다.
     *
     * 미리보기는 아무것도 바꾸지 않으므로 미서명 패키지도 받아 둔다(「미서명 패키지 차단」이 켜져 있거나 서명 불일치·미신뢰 키면
     * 실패). 미서명 확인은 업데이트가 준비본을 꺼낼 때 그 요청의 선택으로 다시 받는다({@see ExtensionUpdatePreviewStore::claimAcquired()}).
     *
     * @param  string  $identifier  플러그인 식별자
     * @param  string  $version  내려받을 판 번호
     * @return array{temp_dir: string, extracted_dir: string, verification: PackageVerification} 받은 소스 (미리보기가 준비본 표에 등록)
     *
     * @throws PackageIntegrityException 서명 불일치·미신뢰 키·미서명 차단 시
     * @throws \RuntimeException 플러그인이 없거나 다운로드 실패 시
     */
    public function prepareUpdatePreviewSource(string $identifier, string $version): array
    {
        $plugin = $this->getPlugin($identifier);

        if (! $plugin) {
            throw new \RuntimeException(__('plugins.errors.plugin_not_found', ['name' => $identifier]));
        }

        return $this->downloadPluginUpdate($plugin, $version, PackageIntegrityOptions::none()->allowingUnsigned(), false);
    }

    /**
     * GitHub 태그 릴리스에서 플러그인 업데이트를 받아 서명을 검증하고 임시 디렉토리에 풀어 둡니다 (미리보기 준비본이 있으면 그것을 씁니다).
     *
     * 서명 자산(`{identifier}-{version}.zip` + `.sig.json`)이 있으면 그것을, 없으면 미서명 정책이 허락할 때만 태그
     * zipball 을 받는다(7.2.0). 스테이징은 호출부(updatePlugin)가 풀어 둔 디렉토리에서 한다.
     *
     * @param  PluginInterface  $plugin  플러그인 인스턴스
     * @param  string  $version  다운로드할 버전
     * @param  PackageIntegrityOptions  $integrity  패키지 무결성 선택
     * @param  bool  $usePrepared  미리보기 준비본을 먼저 찾을지 (미리보기 자신이 내려받을 때는 false)
     * @return array{temp_dir: string, extracted_dir: string, verification: PackageVerification} 받은 소스 (호출부가 temp_dir 정리)
     *
     * @throws PackageIntegrityException 서명 불일치·미신뢰 키·미서명 확인 필요 시
     * @throws \RuntimeException 다운로드 실패 시
     */
    protected function downloadPluginUpdate(PluginInterface $plugin, string $version, PackageIntegrityOptions $integrity, bool $usePrepared = true): array
    {
        // 업데이트 미리보기가 내려받아 둔 같은 판이 있으면 그것을 쓴다 — 미리보기로 본 파일을 그대로 적용한다.
        // 미서명 확인은 이 요청의 선택으로 다시 판정하고, 확인이 필요하면 준비본을 남겨 둔 채 예외를 던진다(확인 후 재요청이 같은 준비본을 쓴다).
        if ($usePrepared) {
            $prepared = app(ExtensionUpdatePreviewStore::class)->claimAcquired('plugin', $plugin->getIdentifier(), $version, $integrity);
            if ($prepared !== null) {
                return $prepared;
            }
        }

        $githubUrl = $plugin->getGithubUrl();
        if (! $githubUrl) {
            throw new \RuntimeException(__('plugins.errors.invalid_github_url', ['plugin' => $plugin->getIdentifier()]));
        }

        if (! GithubHelper::isGithubRepoUrl($githubUrl)) {
            throw new \RuntimeException(__('plugins.errors.invalid_github_url', ['plugin' => $plugin->getIdentifier()]));
        }

        $acquired = $this->extensionManager->acquireGithubUpdate(
            'plugin', $plugin->getIdentifier(), $githubUrl, $version, 'plugin.json', $integrity, config('app.update.github_token') ?? ''
        );

        Log::info('플러그인 업데이트 다운로드·검증 완료', [
            'plugin' => $plugin->getIdentifier(),
            'version' => $version,
            'integrity' => $acquired['verification']->status->value,
        ]);

        return $acquired;
    }

    /**
     * 버전별 업그레이드 스텝을 순차 실행합니다.
     *
     * $fromVersion 초과 ~ $toVersion 이하 버전의 스텝을 필터링하여 버전순으로 실행합니다.
     *
     * @param  PluginInterface  $plugin  플러그인 인스턴스
     * @param  string  $fromVersion  시작 버전 (이 버전 초과)
     * @param  string  $toVersion  목표 버전 (이 버전 이하)
     * @param  bool  $force  true 시 fromVersion == toVersion이면 해당 버전 스텝도 포함
     * @param  \Closure|null  $onStep  각 step 실행 직전에 호출되는 콜백 (인자: 버전 문자열)
     * @param  ExtensionUpdateJournal|null  $journal  업데이트 진행 기록 — 있으면 그 시작 판부터 고르고, 끝낸 스텝은 건너뛰며, 스텝마다 끝냈다고 적는다
     * @return void 반환값 없음
     *
     * @throws \Exception 스텝 실행 실패 시
     */
    protected function runUpgradeSteps(PluginInterface $plugin, string $fromVersion, string $toVersion, bool $force = false, ?\Closure $onStep = null, ?ExtensionUpdateJournal $journal = null): void
    {
        $allSteps = $plugin->upgrades();

        if (empty($allSteps)) {
            return;
        }

        // 끝나지 않은 앞선 업데이트를 이어받았으면 그 시작 판부터 고른다 — 여러 판을 건너뛴 업데이트(1.1.0 → 1.1.4)가 스텝 도중
        // 끊기면 DB 판은 이미 1.1.4 라 `--force` 재업데이트가 1.1.4 스텝만 돌고 1.1.1~1.1.3 은 다시 돌 길이 없었다.
        if ($journal !== null) {
            $fromVersion = $journal->fromVersion();
        }

        // force + 동일 버전: 해당 버전의 스텝도 포함 (>= 비교)
        $sameVersion = version_compare($fromVersion, $toVersion, '==');

        // $fromVersion 초과 ~ $toVersion 이하 필터링 — 기록에 끝냈다고 적힌 스텝은 다시 돌지 않는다
        $filteredSteps = [];
        foreach ($allSteps as $stepVersion => $step) {
            $included = $force && $sameVersion
                ? version_compare($stepVersion, $toVersion, '==')
                : version_compare($stepVersion, $fromVersion, '>') && version_compare($stepVersion, $toVersion, '<=');

            if ($included && $journal?->hasCompleted((string) $stepVersion)) {
                $included = false;
            }

            if ($included) {
                $filteredSteps[$stepVersion] = $step;
            }
        }

        if (empty($filteredSteps)) {
            return;
        }

        // 버전순 정렬
        uksort($filteredSteps, 'version_compare');

        // 이번 범위의 단계 파일이 쓸 수 없으면(클래스 없음·인터페이스 미구현) 아무 단계도 돌리기 전에 업데이트 실패 (7.1.3)
        UnusableUpgradeStep::assertNoneIn($filteredSteps);

        // 확장 업그레이드는 코어(sudo/root)와 다른 실행 주체(php-fpm/www-data)로 실행되므로
        // 코어 'upgrade' 채널과 로그 파일을 분리한다. 같은 파일 공유 시 root 소유 파일에
        // www-data 가 append 하지 못해 Permission denied 로 실패하던 결함을 원천 차단.
        $context = new UpgradeContext(
            fromVersion: $fromVersion,
            toVersion: $toVersion,
            logChannel: 'extension-upgrade',
        );

        $ledger = app(UpgradeStepRunLedger::class);

        foreach ($filteredSteps as $stepVersion => $step) {
            // 실행 대장 — DB 를 함께 쓰는 다른 서버가 이미 끝낸 스텝은 건너뛰고, 선점은 유니크 삽입으로 한다(7.2.0)
            $ledger->run('plugin', $plugin->getIdentifier(), (string) $stepVersion, UpgradeStepRunLedger::stepKey($step, (string) $stepVersion), $force, function () use ($context, $stepVersion, $step, $onStep, $plugin): void {
                $stepContext = $context->withCurrentStep($stepVersion);

                $onStep?->__invoke((string) $stepVersion);

                $stepContext->logger->info("Upgrading {$plugin->getIdentifier()} step {$stepVersion}...");

                if ($step instanceof UpgradeStepInterface) {
                    $sinceVersion = ExtensionUpgradeGuardHelper::resolveSinceVersion(
                        $plugin->getRequiredCoreVersion(),
                        $plugin->getVersion(),
                    );
                    if ($sinceVersion !== null) {
                        ExtensionUpgradeGuardHelper::assertAbstractInheritance(
                            (string) $stepVersion,
                            $sinceVersion,
                            $step,
                            'plugin',
                            $plugin->getIdentifier(),
                        );
                    }

                    $step->run($stepContext);
                } elseif (is_callable($step)) {
                    $step($stepContext);
                }

                $stepContext->logger->info("Completed {$plugin->getIdentifier()} step {$stepVersion}");
            }, 'extension-upgrade', UpgradeStepRunLedger::fingerprint($step, (string) $stepVersion));

            // 이미 다른 실행이 끝낸 스텝(대장 done)도 이 업데이트 기록에서는 끝난 것으로 본다
            $journal?->markStepCompleted((string) $stepVersion);
        }
    }

    /**
     * 플러그인의 레이아웃 중 사용자가 수정한 것이 있는지 확인합니다.
     *
     * 관리자 UI 업데이트 모달에서 layout_strategy 선택 시 보존 대상 목록 표시에 사용됩니다.
     *
     * @param  string  $identifier  플러그인 식별자
     * @return array{has_modified_layouts: bool, modified_count: int, modified_layouts: array} 수정한 레이아웃 존재 여부·개수·목록
     */
    public function hasModifiedLayouts(string $identifier): array
    {
        // 레이아웃 + 이 플러그인의 확장 조각 수정본을 한 목록으로 (§5.9 — 종전 API 목록에는 조각이 없었다)
        return $this->buildModifiedLayoutsReport(
            $this->layoutRepository->streamBySourceIdentifier($identifier, LayoutSourceType::Plugin),
            $this->layoutExtensionRepository->streamBySource(LayoutSourceType::Plugin, $identifier)
        );
    }

    /**
     * 플러그인을 업데이트합니다.
     *
     * 프로세스: 백업 → updating 상태 → 파일 교체 → 마이그레이션 → DB 갱신 →
     * 레이아웃 갱신 → 업그레이드 스텝 실행 → 상태 복원 → 백업 삭제
     *
     * @param  string  $identifier  플러그인 식별자
     * @param  bool  $force  버전 비교 없이 강제 업데이트
     * @param  \Closure|null  $onProgress  진행 콜백 (?string $step, string $message)
     * @param  VendorMode  $vendorMode  vendor 설치 모드
     * @param  string  $layoutStrategy  레이아웃 전략 ('overwrite' 또는 'keep')
     * @param  \Closure|null  $onUpgradeStep  upgrade step 실행 콜백 (인자: 버전 문자열)
     * @param  string|null  $sourceOverride  업데이트 소스 강제 지정 (auto|bundled|github)
     * @param  string|null  $zipPath  사전 다운로드된 zip 파일 경로
     * @param  PackageIntegrityOptions|null  $integrity  패키지 무결성 선택(미서명 계속·서명 파일) — null 이면 미서명은 409 (7.2.0)
     * @return array{success: bool, from_version: string|null, to_version: string|null, message: string} 업데이트 결과(성공 여부·이전/이후 버전·메시지)
     *
     * @throws \RuntimeException 업데이트 실패 시
     * @throws ExtensionOperationInProgressException 같은 확장의 업데이트가 이미 진행 중일 때 (409)
     * @throws PackageIntegrityException 받은 패키지의 서명이 맞지 않거나·미신뢰 키거나·미서명 확인이 필요할 때 (백업 전)
     */
    public function updatePlugin(
        string $identifier,
        bool $force = false,
        ?\Closure $onProgress = null,
        VendorMode $vendorMode = VendorMode::Auto,
        string $layoutStrategy = 'overwrite',
        ?\Closure $onUpgradeStep = null,
        ?string $sourceOverride = null,
        ?string $zipPath = null,
        ?PackageIntegrityOptions $integrity = null,
    ): array {
        $integrity ??= PackageIntegrityOptions::none();
        // 같은 플러그인의 업데이트는 한 번에 하나만 — 상태 가드(status=updating)가 서기 전 구간에 들어온 두 번째 요청이
        // 함께 통과해 업데이트가 두 번 수행됐다(공개 #138 실측 ② 버튼 더블클릭). 직전 훅보다 먼저 잠그고, 이 지역 변수가
        // 메서드를 빠져나갈 때(정상 반환·예외 모두) 잠금이 풀린다.
        $operationLock = ExtensionOperationLock::acquire('plugin', $identifier);

        // 진행 중 하트비트 — 단계마다(30초 간격) 잠금을 늘리고, `updating` 기록 뒤에는 행 `updated_at` 도 갱신한다. 10분 넘게
        // 걸리는 업데이트가 잠금 만료·`updated_at` 경과로 「멈춘 업데이트」로 오판돼 활성화·정리가 되돌리는 일을 막는다(공개 #161 D4).
        $statusUpdating = false;
        $touch = function () use (&$statusUpdating, $identifier): void {
            if ($statusUpdating) {
                $this->pluginRepository->updateByIdentifier($identifier, ['updated_at' => now()]);
            }
        };
        $onProgress = $operationLock->wrapProgress($onProgress, $touch);
        $onUpgradeStep = function (...$args) use ($operationLock, $touch, $onUpgradeStep) {
            $operationLock->keepAlive($touch, force: true);

            return $onUpgradeStep !== null ? $onUpgradeStep(...$args) : null;
        };

        // 직전 훅 — CLI·어드민 UI 공통으로 한 번 발화한다(예전에는 Service 에서만 발화해 CLI 가 빠졌다, 공개 #138 후속)
        HookManager::doAction('core.plugins.before_update', $identifier);

        $record = $this->pluginRepository->findByIdentifier($identifier);
        if (! $record) {
            throw new \RuntimeException(__('plugins.not_found', ['plugin' => $identifier]));
        }

        // 멈춘 업데이트(updating 고착) — --force 면 정리하고 진행한다(7.1.1 출시 전). 업데이트 잠금은 위에서 이미 잡았다.
        if ($force && StuckUpdateRecovery::recover('plugin', $identifier, $record, fn (array $attributes) => $this->pluginRepository->updateByIdentifier($identifier, $attributes), lockHeld: true) !== null) {
            self::invalidatePluginStatusCache();
            $record = $this->pluginRepository->findByIdentifier($identifier);
        }

        // 상태 가드 (멈춘 업데이트로 보이면 --force 를 안내한다)
        StuckUpdateRecovery::assertNotInProgress($identifier, $record);

        // 행은 있는데 활성 디렉토리만 없으면(파일만 지워진 사이트) 원본(_pending·_bundled)을 복사해 되살린 뒤 업데이트를 잇는다.
        // 종전에는 업데이트는 「찾을 수 없습니다」, 설치는 「이미 설치되어 있습니다」로 막혀 되돌릴 길이 없었다.
        // GitHub·ZIP 소스는 원본 사본이 아니므로 이 복구를 하지 않는다(그 경로는 종전대로 실패한다).
        if (! $this->getPlugin($identifier) && $zipPath === null && $sourceOverride !== 'github') {
            $this->restoreMissingActiveDirectory($identifier, $onProgress);
        }

        $plugin = $this->getPlugin($identifier);
        if (! $plugin) {
            throw new \RuntimeException(__('plugins.not_found', ['plugin' => $identifier]));
        }

        $previousStatus = $record->status;
        $fromVersion = $record->version;
        $updateInfo = $this->checkPluginUpdate($identifier);

        // ZIP 강제 경로: 외부 ZIP 파일을 직접 추출하여 사용. checkPluginUpdate 결과는 무시.
        // zipTempDir / zipExtractedDir 는 staging 단계에서 사용 후 finally 에서 정리.
        $zipTempDir = null;
        $zipExtractedDir = null;
        // 받은 패키지의 무결성 검증 결과 — 끝나면 설치 행에 적는다(번들은 bundled, 7.2.0)
        $integrityVerification = PackageVerification::bundled();
        if ($zipPath !== null) {
            // 서명 검증(해제 전 바이트 + 해제 뒤 manifest) — 미서명 확인(409)·불일치(422)는 아무것도 바꾸기 전에 멈춘다
            $prepared = $this->extensionManager->prepareVerifiedZipSource('plugin', $zipPath, $identifier, 'plugin.json', $integrity);
            $zipTempDir = $prepared['temp_dir'];
            $zipExtractedDir = $prepared['extracted_dir'];
            $integrityVerification = $prepared['verification'];
            $updateSource = 'zip';
            $toVersion = $prepared['to_version'];
        }
        // 번들 강제 경로: 코어 업그레이드 / 일괄 업데이트 컨텍스트에서 GitHub 상태와 무관하게
        // _bundled manifest 버전을 강제 사용.
        elseif ($sourceOverride === 'bundled') {
            $bundled = $this->getBundledVersion($identifier);
            if ($bundled === null) {
                throw new \RuntimeException(
                    __('plugins.errors.force_update_no_source', ['plugin' => $identifier])
                );
            }
            $updateSource = 'bundled';
            $toVersion = $bundled;
        } elseif ($sourceOverride === 'github') {
            // GitHub 강제 경로: _bundled 폴백 없이 GitHub 만 시도.
            if (! $plugin->getGithubUrl()) {
                throw new \RuntimeException(
                    __('plugins.errors.force_update_no_source', ['plugin' => $identifier])
                );
            }
            $updateSource = 'github';
            $toVersion = ($updateInfo['update_source'] === 'github' ? $updateInfo['latest_version'] : null)
                ?? $updateInfo['current_version'];
        } elseif (! $updateInfo['update_available'] && ! $force) {
            $result = [
                'success' => false,
                'from_version' => $fromVersion,
                'to_version' => $fromVersion,
                'message' => __('plugins.no_update_available'),
            ];

            // "업데이트할 것 없음" 도 정규 훅을 발화한다 — 어드민 UI 는 종전부터 이 결과를 활동 로그에
            // 남겨 왔다(Service 발화 시절 동작 보존). 구훅(updated)은 발화하지 않는다.
            HookManager::doAction('core.plugins.after_update', $identifier, $result, $this->getPluginInfo($identifier) ?? []);

            return $result;
        } elseif ($force && ! $updateInfo['update_available']) {
            $updateSource = $this->resolveForceUpdateSource($identifier);

            if ($updateSource === null) {
                throw new \RuntimeException(
                    __('plugins.errors.force_update_no_source', ['plugin' => $identifier])
                );
            }

            // 번들 재설치는 번들 manifest 버전 기준, github 재설치는 현재 버전 기준
            if ($updateSource === 'bundled') {
                $toVersion = $this->getBundledVersion($identifier) ?? $updateInfo['current_version'];
            } else {
                $toVersion = $updateInfo['current_version'];
            }
        } else {
            $toVersion = $updateInfo['latest_version'];
            $updateSource = $updateInfo['update_source'];
        }

        // 다운그레이드 차단 — fromVersion > toVersion 인 경우 force=false 면 차단.
        // force=true 는 의도적 다운그레이드 (장애 롤백 등) 허용. lang pack/모듈과 일관.
        if ($fromVersion && version_compare($toVersion, $fromVersion, '<') && ! $force) {
            // 받아 둔 ZIP 소스 임시 디렉토리 — 이 차단은 바깥 try 앞이라 그 catch 의 정리를 지나지 않는다
            if ($zipTempDir && File::isDirectory($zipTempDir)) {
                File::deleteDirectory($zipTempDir);
            }

            throw new \RuntimeException(__('plugins.errors.downgrade_blocked', [
                'from' => $fromVersion,
                'to' => $toVersion,
            ]));
        }

        // GitHub 소스는 백업·상태 변경 전에 받아 검증한다(7.2.0) — 미서명 확인(409)·서명 불일치(422)·릴리스 없음이
        // 아무것도 바꾸지 않은 채로 끝나게 한다. 받은 소스는 ZIP 경로와 같은 임시 디렉토리로 다루고 finally 에서 정리한다.
        if ($updateSource === 'github') {
            $acquired = $this->downloadPluginUpdate($plugin, $toVersion, $integrity);
            $zipTempDir = $acquired['temp_dir'];
            $zipExtractedDir = $acquired['extracted_dir'];
            $integrityVerification = $acquired['verification'];
        }

        // 번들 소스는 받는 단계가 없다 — 백업(지금 폴더)과 새 파일(번들 폴더) 몫을 상태를 바꾸기 전에 잰다
        // (P6 「설치와 업데이트에도 코어와 같은 검사」, 7.2.3 계획 대조 3회차). 코어 업데이트 뒤 가장 흔한 경로다
        if ($updateSource === 'bundled') {
            app(DiskSpaceGuard::class)->assertForDirectory(
                ExtensionPendingHelper::getBundledPath($this->pluginsPath, $identifier),
                $this->pluginsPath.DIRECTORY_SEPARATOR.$identifier,
                $this->pluginsPath,
            );
        }

        $backupPath = null;
        $layoutSync = null;
        $settingsSync = null;
        $layoutWarnings = [];
        $recordedColumns = [];
        $filesRestored = false;
        $journal = null;
        // 새 판에 없는 옛 클래스 파일 — 교체 전에 새 트리에 싣고 훅 캐시 재생성 뒤 지운다
        $carriedClassFiles = [];

        try {
            // 1. 백업 생성
            $onProgress?->__invoke('backup', __('extensions.progress.backup'));
            $backupPath = ExtensionBackupHelper::createBackup('plugins', $identifier, $onProgress);

            // 진행 기록 — 프로세스가 도중에 죽어도 시작 판·끝낸 스텝이 남아 정리·다음 업데이트가 이어받는다
            $journal = ExtensionUpdateJournal::begin('plugin', $identifier, (string) $fromVersion, (string) $toVersion, $updateSource);

            // 2. 상태 → updating
            $onProgress?->__invoke('status', __('extensions.progress.status_change'));
            // 검수 서버(stage)는 공유 상태 칸에 updating 을 쓰지 않는다 — 운영 서버 화면에서 그 확장이 업데이트 중으로 사라진다.
            // 진행 표식은 서버 로컬 진행 기록(journal)과 작업 잠금만 쓴다
            if (! RuntimeRole::isStage()) {
                $this->pluginRepository->updateByIdentifier($identifier, [
                    'status' => ExtensionStatus::Updating->value,
                    'updated_at' => now(),
                ]);
                $statusUpdating = true;
            }

            // 3. 스테이징 (소스에 따라 분기)
            $onProgress?->__invoke('staging', __('extensions.progress.staging'));
            $stagingPath = null;

            try {
                if ($updateSource === 'bundled') {
                    $sourcePath = ExtensionPendingHelper::getBundledPath($this->pluginsPath, $identifier);
                    $stagingPath = ExtensionPendingHelper::createUpdateStagingPath($this->pluginsPath, $identifier);
                    ExtensionPendingHelper::stageForUpdate($sourcePath, $stagingPath, $onProgress);
                } elseif ($updateSource === 'zip' || $updateSource === 'github') {
                    // GitHub 소스도 위에서 받아 검증하고 풀어 둔 디렉토리에서 스테이징한다
                    $stagingPath = ExtensionPendingHelper::createUpdateStagingPath($this->pluginsPath, $identifier);
                    ExtensionPendingHelper::stageForUpdate($zipExtractedDir, $stagingPath, $onProgress);
                }

                // 3.4. 코어 버전 호환성 사전 검증 (staging manifest 기준)
                // - 백업은 이미 생성됐으므로 비호환 시 finally 에서 staging 정리됨
                // - 외부 ZIP / GitHub / _bundled 모두 staging manifest 가 SSoT
                // - force=true 또는 코어 업데이트 spawn 컨텍스트에서는 스킵
                if ($stagingPath && ! $force && ! CoreServiceProvider::isCoreUpdateInProgress()) {
                    // 확장 manifest 의 g7_version 제약 — vendor-bundle.json 의 g7_version 은 번들을 만든 코어 판이라 쓰지 않는다
                    CoreVersionChecker::validateExtension(
                        ExtensionPendingHelper::readStagedCoreConstraint($stagingPath, 'plugin.json'),
                        $identifier,
                        'plugin'
                    );
                }

                // 3.4.1. 새 버전 composer.json 의 필수 PHP 확장 — 업데이트는 막지 않고 경고만 남긴다(공개 #151 D3).
                // 번들 일괄 업데이트(force)·코어 업데이트 중에도 같은 경고를 남긴다. 기준은 스테이징 composer.json 이다.
                if ($stagingPath) {
                    $this->extensionManager->warnPhpExtensionRequirements('plugin', $identifier, $stagingPath);
                }

                // 3.5. Vendor 설치 (의존성 있는 경우만, 변경 시에만)
                $resolvedVendorMode = $vendorMode;
                if ($stagingPath && $this->extensionManager->hasComposerDependenciesAt($stagingPath)) {
                    $activePath = $this->pluginsPath.DIRECTORY_SEPARATOR.$identifier;
                    $previousMode = $this->getPreviousVendorMode($identifier);

                    if ($vendorMode === VendorMode::Auto
                        && $previousMode !== VendorMode::Bundled
                        && $this->extensionManager->isComposerUnchanged($stagingPath, $activePath)
                    ) {
                        $onProgress?->__invoke('composer', __('extensions.progress.composer_unchanged'));
                        Log::info('플러그인 업데이트: composer 변경 없음, 스킵', ['plugin' => $identifier]);
                        ExtensionPendingHelper::copyVendorFromActive($activePath, $stagingPath, $onProgress);
                        $resolvedVendorMode = $previousMode ?? VendorMode::Auto;
                    } else {
                        $onProgress?->__invoke('composer', __('extensions.progress.vendor_install'));
                        $vendorResult = $this->installVendorViaResolver(
                            $identifier,
                            $stagingPath,
                            $vendorMode,
                            'update',
                            $previousMode,
                            $onProgress,
                        );
                        $resolvedVendorMode = $vendorResult->modeToRecord();
                    }
                }

                // 4. 원자적 적용 (스테이징 → 활성 디렉토리)
                $onProgress?->__invoke('files', __('extensions.progress.replace_files'));
                if ($stagingPath) {
                    $targetPath = $this->pluginsPath.DIRECTORY_SEPARATOR.$identifier;
                    $journal->markFilesTouched();
                    // 새 판이 지운 옛 클래스 파일(훅 리스너 등)을 새 트리에 함께 실어 교체한다 — 교체~훅 캐시 재생성 사이 요청이 옛 훅 캐시·
                    // 옛 소스 classmap 으로 그 파일을 include 해 500 이 나지 않게. 훅 캐시를 다시 구운 뒤 지운다.
                    $carriedClassFiles = ExtensionPendingHelper::carryOverRemovedClassFiles($targetPath, $stagingPath);
                    ExtensionPendingHelper::copyToActive($stagingPath, $targetPath, $onProgress);
                }
            } finally {
                // 스테이징 정리
                if ($stagingPath) {
                    ExtensionPendingHelper::cleanupStaging($stagingPath);
                }
                // ZIP 임시 추출 디렉토리 정리
                if ($zipTempDir && File::isDirectory($zipTempDir)) {
                    File::deleteDirectory($zipTempDir);
                }
            }

            // 플러그인 재로드 (새 파일로)
            $onProgress?->__invoke('reload', __('extensions.progress.reload'));
            if (! $this->reloadPlugin($identifier)) {
                // 새 판 클래스를 못 읽으면 옛 인스턴스로 나머지 단계를 돌고 판만 새로 적게 된다 — 판을 적기 전에 실패 (7.1.3, D10)
                throw new \RuntimeException(__('extensions.errors.entry_class_missing_on_update', [
                    'file' => 'plugin.php',
                    'class' => 'Plugins\\'.$this->convertDirectoryToNamespace($identifier).'\\Plugin',
                ]));
            }
            $plugin = $this->getPlugin($identifier);

            // 4. 마이그레이션 실행
            $onProgress?->__invoke('migration', __('extensions.progress.migration'));
            if ($plugin) {
                $this->runMigrations($plugin);
            }

            // 5. 오토로드 갱신 (DB 트랜잭션 진입 전)
            //
            // 순서 중요: cleanupStalePluginEntries 의 동적 hook(getDynamicPermissionIdentifiers 등)이
            // 플러그인 클래스를 참조할 수 있으므로, 새 파일에 대한 PSR-4 매핑이 현재 프로세스
            // ClassLoader 에 등록되어 있어야 한다. updateComposerAutoload() 가 파일 재기록 +
            // 런타임 ClassLoader 재등록을 동시에 수행한다.
            $onProgress?->__invoke('autoload', __('extensions.progress.autoload'));
            $this->extensionManager->updateComposerAutoload();

            // 6. 트랜잭션: DB 정보 갱신
            $onProgress?->__invoke('db', __('extensions.progress.db_update'));
            DB::beginTransaction();
            try {
                $name = $plugin ? $this->convertToMultilingual($plugin->getName()) : $record->name;
                $description = $plugin ? $this->convertToMultilingual($plugin->getDescription()) : $record->description;

                // 활성 언어팩의 manifest seed(ja 등)를 name/description 다국어 필드에 주입 (install 경로와 동일)
                if ($plugin) {
                    $manifest = HookManager::applyFilters(
                        "plugin.{$identifier}.manifest.translations",
                        ['name' => $name, 'description' => $description]
                    );
                    $name = $manifest['name'] ?? $name;
                    $description = $manifest['description'] ?? $description;
                }

                $recorded = [
                    'version' => $toVersion,
                    'latest_version' => $toVersion,
                    'name' => $name,
                    'description' => $description,
                    'update_available' => false,
                    'update_source' => null,
                    'github_url' => $plugin ? $plugin->getGithubUrl() : $record->github_url,
                    'github_changelog_url' => $plugin ? $this->buildChangelogUrl($plugin->getGithubUrl()) : $record->github_changelog_url,
                    'metadata' => $plugin ? $plugin->getMetadata() : $record->metadata,
                    'vendor_mode' => $resolvedVendorMode->value,
                    'updated_by' => Auth::id(),
                    'updated_at' => now(),
                ];
                $this->pluginRepository->updateByIdentifier($identifier, $recorded);

                // Role/Permission 동기화 (있으면 업데이트) + 완전 동기화 (stale cleanup)
                // 선언형 산출물 (역할/권한/IDV/알림) 일괄 동기화 + stale cleanup
                if ($plugin) {
                    $this->syncDeclarativeArtifacts($plugin);
                }

                DB::commit();
                // 실패 경로가 되돌릴 칸 — 이 배열 하나가 기록·복원의 SSoT 다(갱신 시각은 복원이 새로 찍는다).
                $recordedColumns = array_keys(Arr::except($recorded, ['updated_at']));
            } catch (\Throwable $e) {
                DB::rollBack();
                throw $e;
            }

            // 7. 업그레이드 스텝 실행
            $onProgress?->__invoke('upgrade', __('extensions.progress.upgrade_steps'));
            if ($plugin) {
                $this->runUpgradeSteps($plugin, $fromVersion, $toVersion, $force, $onUpgradeStep, $journal);
            }

            // 8. 상태 복원 (refreshPluginLayouts()가 active 상태를 요구하므로 먼저 복원)
            $onProgress?->__invoke('restore_status', __('extensions.progress.restore_status'));
            $this->pluginRepository->updateByIdentifier($identifier, [
                'status' => $previousStatus,
                'updated_at' => now(),
            ]);
            $statusUpdating = false;

            // 플러그인 상태 캐시 무효화 — 상태 복원 쓰기 직후에 둔다.
            // Updating 전이 직후에는 비우지 않는다: 그러면 Updating 창 안의
            // updateComposerAutoload() 가 DB 를 재조회해 이 플러그인을 비활성으로 판정하고
            // 훅 캐시에서 리스너를 떨군다(지금 없는 결함을 새로 만든다).
            // 복원 직후에 비워야 뒤따르는 굽기(라우트·훅)가 복원된 상태를 읽는다.
            self::invalidatePluginStatusCache();

            // 9. 레이아웃 갱신 (이전 상태가 active였으면)
            // refreshPluginLayouts()는 캐시 무효화 + 캐시 버전 증가를 포함
            $onProgress?->__invoke('layout', __('extensions.progress.layout_update'));
            if ($previousStatus === ExtensionStatus::Active->value && $plugin) {
                $preserveModified = ($layoutStrategy === 'keep');
                // registerPluginLayouts() 를 여기서 호출하지 않는다 — 그 메서드는 전략을
                // 모른 채 모든 레이아웃의 content 와 original_content_hash 를 파일 기준으로
                // 덮어써서, 뒤따르는 refreshPluginLayouts($preserveModified) 가 비교할
                // "사용자 수정본" 을 이미 지워버린다(= keep 전략이 항상 무효화).
                // 신규 레이아웃 생성은 refreshPluginLayouts 의 created 분기가 담당한다.
                // 조각 사전 재등록도 이 업데이트의 전략·백업을 쓴다 — 종전엔 false 고정이라 원본 해시까지 파일로
                // 덮어써 뒤따르는 keep 비교가 늘 "미수정" 이었다(L2). 두 경로가 같은 행을 지나도 보고는 처음 결과를 남긴다.
                $layoutReport = new LayoutSyncReport(LayoutSyncMode::fromPreserve($preserveModified));
                $this->registerLayoutExtensions($plugin, $preserveModified, $backupPath, $layoutReport);
                $this->reregisterActiveExtensionsToAllTemplates();
                $refreshed = $this->refreshPluginLayouts($identifier, $preserveModified, $backupPath, $layoutReport);
                $layoutSync = $refreshed['layout_sync'] ?? null;
                $layoutWarnings = $refreshed['layout_warnings'] ?? [];
            } elseif ($backupPath !== null) {
                // 꺼 둔 채 업데이트(D11) — 레이아웃은 켤 때 갱신되므로, 백업을 지우기 전에 이전 판 원본을 미리 저장해
                // 켤 때 운영자 수정은 두고 새 판을 병합할 수 있게 한다.
                $this->layoutSynchronizer()->stashBaseForInactiveUpdate($backupPath, 'plugins', $identifier);
            }

            // 9.5. 설정 병합 — 새 판 기본값을 운영자가 저장한 설정에 3자 병합한다(기준은 스냅샷, 없으면 이 백업의 이전 판
            // 기본값). 업그레이드 스텝이 설정 파일을 옮긴 뒤, 백업을 지우기 전에 돈다. 레이아웃 전략·활성 여부와 무관하고
            // 실패해도 업데이트는 계속한다.
            try {
                $settingsSync = app(PluginSettingsService::class)->refreshAfterPackageChange($identifier, $backupPath);
            } catch (\Throwable $e) {
                Log::error('플러그인 업데이트 뒤 설정 병합 실패', ['plugin' => $identifier, 'error' => $e->getMessage()]);
                LifecycleWarnings::current()->add('settings_refresh', $identifier, $e->getMessage());
            }

            // 10. 백업 삭제 + 캐시 삭제
            $onProgress?->__invoke('cleanup', __('extensions.progress.cleanup'));
            ExtensionBackupHelper::deleteBackup($backupPath);
            // 진행 기록을 지운다 — 백업을 지운 뒤에는 파일을 되돌리지 않으므로 파일 판·DB 판이 새 판으로 맞고 돌 스텝도 없다. 그 전에
            // 죽거나 실패하면 기록이 남아 정리·다시 시도가 끝낸 스텝을 건너뛴다(레이아웃 갱신에서 실패해도 스텝은 이미 끝났다).
            $journal->finish();
            // 백업을 지운 뒤의 실패(완료 훅·캐시 재생성)는 파일을 되돌릴 수 없다 — 파일이 새 버전이므로 DB 버전 칸도 두어야
            // 둘이 맞는다. catch 가 지워진 백업으로 복원을 시도하지 않게 비운다.
            $backupPath = null;

            // 캐시 무효화
            $this->clearAllTemplateLanguageCaches();
            $this->clearAllTemplateRoutesCaches();
            $this->incrementExtensionCacheVersion();
            RouteCacheHelper::rebuild();

            // 훅 캐시 재생성 — Updating 창 안의 updateComposerAutoload() 가 구운 훅 캐시에는
            // 그 시점 이 플러그인이 Updating(=비활성)으로 판정되어 리스너가 통째로 빠져 있을 수 있다.
            // 훅 캐시 폴백은 파일 부재/손상에만 작동하므로 내용이 stale 한 경우는 조용히 통과한다.
            // 상태를 복원하고 상태 캐시를 비운 지금 다시 구워야 그 누락이 교정된다.
            // updateComposerAutoload() 전체를 재호출하지 않는다 — composer autoload 병합은 이미 끝났고 비싸다.
            $this->extensionManager->regenerateHookCache();

            // 실어 둔 옛 클래스 파일 정리 — 새 판 기준 훅 캐시를 구운 뒤라 이제 지워도 옛 구독이 그 파일을 찾지 않는다
            $this->extensionManager->finishCarriedOverClassFiles($this->pluginsPath.DIRECTORY_SEPARATOR.$identifier, $carriedClassFiles);

            // 훅 발행: 플러그인 업데이트 완료 (Artisan 직접 호출 시에도 리스너 트리거)
            // @deprecated 'core.plugins.updated' — identifier 1개만 전달하는 구훅. 정규 훅은 after_update.
            //   번들 확장은 구독하지 않는다. 이 훅을 아직 구독하는 외부 확장 호환을 위해서만 남긴다.
            HookManager::doAction('core.plugins.updated', $identifier);

            Log::info('플러그인 업데이트 완료', [
                'plugin' => $identifier,
                'from' => $fromVersion,
                'to' => $toVersion,
                'source' => $updateSource,
            ]);

            // 새 판의 최근 검색어 범위 선언(search_scopes) 형식 검사 — 설치·활성화와 같이 틀린 항목은 버리고 경고로만 알린다.
            // 업데이트로 들어온 선언이 틀려도 로그에만 남고 결과 창·CLI 에는 보이지 않았다 (7.1.5)
            $plugin?->getSearchScopes(reportWarnings: true);

            // 새 판이 요구하는 의존 확장 버전 검사 — 모자라면 경고만 하고 갱신은 그대로 둔다(일괄 업데이트처럼 의존 확장이
            // 곧 따라 올라오는 흐름을 막지 않는다). 결과·완료 문구·로그로 알린다.
            $dependencyWarnings = DependencyVersionWarnings::afterUpdate(
                'plugin',
                $identifier,
                $this->pluginsPath.DIRECTORY_SEPARATOR.$identifier.DIRECTORY_SEPARATOR.'plugin.json'
            );

            // 역방향 — 이 확장을 요구하던 활성 의존자가 새 판(강제 업데이트는 더 낮은 판일 수 있다)으로 깨지면 함께 알린다(공개 #152)
            $dependencyWarnings = [...$dependencyWarnings, ...DependencyVersionWarnings::forDependents('plugin', $identifier)];

            // 선택 연동(integrations) 안내 — 막지 않고 결과·완료 문구로만 알린다 (7.1.4 D10)
            $integrationNotices = DependencyVersionWarnings::integrationsAfterUpdate(
                'plugin',
                $identifier,
                $this->pluginsPath.DIRECTORY_SEPARATOR.$identifier.DIRECTORY_SEPARATOR.'plugin.json'
            );

            // 받은 패키지의 무결성 검증 결과를 설치 행에 남긴다 — 확장 상세의 서명 배지 (7.2.0)
            app(ExtensionIntegrityRecorder::class)->record('plugin', $identifier, $integrityVerification);

            $result = [
                'success' => true,
                'from_version' => $fromVersion,
                'to_version' => $toVersion,
                'integrity' => $integrityVerification->toArray(),
                'layout_strategy' => $layoutStrategy,
                // 이번 실행의 레이아웃 설치 소스 — 활동 로그 리스너가 큐로 돌아도 실행 당시 값을 기록하게 결과에 싣는다.
                // 번들 자동 전환(7.2.3)이 있었으면 실제로 쓴 json 과 전환 내역(layout_source_auto)을 싣는다.
                ...BundledLayoutSourceAutoSwitch::resultFields(self::normalizeLayoutInstallSource(config('template.layout_markup.install_source'))),
                'layout_sync' => $layoutSync,
                'settings_sync' => $settingsSync,
                'layout_warnings' => $layoutWarnings,
                'warnings' => LifecycleWarnings::current()->all(),
                'dependency_warnings' => $dependencyWarnings,
                'integration_notices' => $integrationNotices,
                'message' => IntegrationNotices::appendToMessage(DependencyVersionWarnings::appendToMessage(__('plugins.update_success', [
                    'plugin' => $identifier,
                    'version' => $toVersion,
                ]), $dependencyWarnings), $integrationNotices),
            ];
        } catch (\Throwable $e) {
            $statusUpdating = false;

            // 받아 둔 ZIP·GitHub 소스 임시 디렉토리 — 스테이징의 finally 보다 앞(백업 생성·진행 기록·상태 변경)에서 실패하면
            // 여기로 바로 온다. 스테이징을 지났으면 이미 지워져 있다(두 번 지워도 안전).
            if ($zipTempDir && File::isDirectory($zipTempDir)) {
                File::deleteDirectory($zipTempDir);
            }

            // 실패 시: 백업 복원 + 상태 복원
            Log::error('플러그인 업데이트 실패', [
                'plugin' => $identifier,
                'error' => $e->getMessage(),
            ]);

            // 실패 시점에 되돌릴 백업이 있었는지 — 백업을 지운 뒤(마무리 단계) 실패면 새 판이 남는다. 실패 안내가 실제 결과를 말하게 한다.
            $hadBackup = $backupPath !== null;

            if ($backupPath) {
                try {
                    ExtensionBackupHelper::restoreFromBackup('plugins', $identifier, $backupPath, $onProgress);
                    $filesRestored = true;
                    ExtensionBackupHelper::deleteBackup($backupPath);

                    // 플러그인 재로드 (복원된 파일로)
                    $this->reloadPlugin($identifier);
                } catch (\Throwable $restoreError) {
                    Log::error('플러그인 백업 복원 실패', [
                        'plugin' => $identifier,
                        'error' => $restoreError->getMessage(),
                    ]);
                }
            }

            // 진행 기록 — 아무 일도 없던 실패(파일 복원·끝낸 스텝 없음)면 지우고, 끝낸 스텝이 있으면 남겨 다시 시도할 때 건너뛰게 한다
            $journal?->settleAfterFailure($filesRestored);

            // 상태 복원 — 새 버전 기록이 이미 저장된 뒤 실패했고 파일을 백업으로 되돌렸으면 버전 칸도 업데이트 전 값으로
            // 되돌린다. 파일은 옛 버전인데 DB 만 새 버전이면 관리자 화면이 설치되지 않은 버전을 보여 주고, "업데이트 없음" 으로
            // 판정돼 같은 업데이트를 다시 시도할 수도 없다. 파일을 되돌리지 못했으면(백업 삭제 뒤 실패·복원 실패) 새 버전
            // 파일에 맞춰 버전 칸을 그대로 둔다 — 반대 방향 불일치를 만들지 않는다. 업그레이드 스텝은 멱등이 규정이라
            // (upgrade-step-guide 원칙 4) 다시 시도할 때 처음부터 돌아도 안전하다.
            // 이 쓰기가 실패하면(실패 원인이 DB 연결 고갈일 때 흔하다) 확장이 「업데이트 중」에 남고 그 예외가 아래의
            // 원래 실패를 가린다 — 연결을 다시 맺고 한 번 더 시도하고, 그래도 안 되면 기록만 남기고 원래 예외로 넘어간다.
            StatusRestore::run(fn () => $this->pluginRepository->updateByIdentifier($identifier, [
                'status' => $previousStatus,
                'updated_at' => now(),
                ...($filesRestored && $recordedColumns !== [] ? Arr::only($record->getRawOriginal(), $recordedColumns) : []),
            ]), 'plugin', $identifier);

            // 상태 캐시 무효화 (성공 경로와 동일) — updating 창에서 누군가 활성 목록을 읽었다면
            // 그 목록에는 이 플러그인이 빠져 있다. 여기서 비우지 않으면 상태를 되돌려 놓고도
            // 캐시 TTL(기본 하루) 동안 이 플러그인의 화면이 계속 404 로 남는다.
            self::invalidatePluginStatusCache();

            // 검색봇 화면 캐시(seo.page.*·사이트맵)도 비운다 — 「업데이트 중」 창에 렌더된 봇 화면은 이 플러그인이 꺼진 것으로
            // (`_global.activeModules`·`activePlugins` 에 없음, routes `requires` 미충족) 남는다. 성공 경로는 after_update 훅 구독자가
            // 비우지만 실패 경로는 그 훅을 발화하지 않는다. 리스너는 예외를 삼키므로 실패 처리를 깨지 않는다.
            app(SeoExtensionCacheListener::class)->onExtensionChanged($identifier);

            // 업데이트 도중 새 판 기준으로 다시 만든 훅 캐시·확장 autoload 를 지금 디스크(되돌린 판) 기준으로 맞춘다 — 남겨 두면 되돌린
            // 판에 없는 리스너를 부팅 때 불러 사이트 전체가 500 이 된다(W3 리허설). 새 프로세스로 굽고, 못 띄우면 훅 캐시를 지운다.
            ExtensionRollbackCacheRepair::rebuild($this->extensionManager);

            throw ExtensionUpdateFailedException::fromFailure(
                __('plugins.errors.update_failed', [
                    'plugin' => $identifier,
                    'error' => $e->getMessage(),
                ]),
                $filesRestored,
                $hadBackup,
                $recordedColumns !== [],
                $e
            );
        }

        // 정규 훅 — CLI·어드민 UI 공통 단일 발화(공개 #138). 업데이트 롤백(백업 복원) try 밖에서 발화해,
        // 리스너 예외가 이미 끝난 업데이트를 되돌리는 경로로 들어가지 않게 한다.
        HookManager::doAction('core.plugins.after_update', $identifier, $result, $this->getPluginInfo($identifier) ?? []);

        return $result;
    }

    /**
     * --force 시 업데이트 소스를 결정합니다.
     *
     * 운영 정책: --force 시에는 번들이 우선, 번들이 없는 경우에만 GitHub 사용.
     * (일반 업데이트의 GitHub 우선과 반대 — 개발자가 로컬 번들로 되돌리려는 의도 존중)
     *
     * 우선순위:
     *   1. _bundled (메모리 캐시) → 'bundled'
     *   2. _bundled (디스크 재조회) → 'bundled'
     *   3. GitHub URL 존재 → 'github'
     *   4. 둘 다 없음 → null (업데이트 불가)
     *
     * @param  string  $identifier  플러그인 식별자
     * @return string|null 'bundled' | 'github' | null
     */
    private function resolveForceUpdateSource(string $identifier): ?string
    {
        $this->ensurePendingAndBundledLoaded();

        if (isset($this->bundledPlugins[$identifier])) {
            return 'bundled';
        }

        $bundledMeta = ExtensionPendingHelper::loadBundledExtensions($this->pluginsPath, 'plugin.json');
        if (isset($bundledMeta[$identifier])) {
            return 'bundled';
        }

        // 번들 없음 → GitHub URL 확인
        $plugin = $this->getPlugin($identifier);
        if ($plugin && $plugin->getGithubUrl()) {
            return 'github';
        }

        return null;
    }

    /**
     * _bundled 에 등록된 플러그인의 버전을 반환합니다 (force 업데이트용).
     *
     * @param  string  $identifier  플러그인 식별자
     * @return string|null 버전 문자열 또는 null
     */
    private function getBundledVersion(string $identifier): ?string
    {
        $this->ensurePendingAndBundledLoaded();

        if (isset($this->bundledPlugins[$identifier]['version'])) {
            return $this->bundledPlugins[$identifier]['version'];
        }

        $meta = ExtensionPendingHelper::loadBundledExtensions($this->pluginsPath, 'plugin.json');

        return $meta[$identifier]['version'] ?? null;
    }

    /**
     * 같은 식별자의 _bundled plugin 매니페스트를 반환합니다 (업데이트 대상 코어 호환 판정용).
     *
     * @param  string  $identifier  plugin 식별자
     * @return array<string, mixed>|null _bundled 매니페스트 또는 null
     */
    private function findBundledPluginManifest(string $identifier): ?array
    {
        $this->ensurePendingAndBundledLoaded();

        if (isset($this->bundledPlugins[$identifier])) {
            return $this->bundledPlugins[$identifier];
        }

        $meta = ExtensionPendingHelper::loadBundledExtensions($this->pluginsPath, 'plugin.json');

        return $meta[$identifier] ?? null;
    }

    /**
     * VendorResolver 경유로 vendor/ 를 구성합니다 (composer 또는 bundled).
     *
     * @param  string  $identifier  플러그인 식별자
     * @param  string  $sourceDir  composer.json 및 vendor-bundle.zip 위치
     * @param  VendorMode  $mode  요청된 모드
     * @param  string  $operation  'install' | 'update'
     * @param  VendorMode|null  $previousMode  이전 설치 모드 (update 시 상속용)
     * @param  \Closure|null  $onProgress  진행 콜백
     * @return VendorInstallResult vendor 구성 결과
     *
     * @throws VendorInstallException
     */
    private function installVendorViaResolver(
        string $identifier,
        string $sourceDir,
        VendorMode $mode,
        string $operation,
        ?VendorMode $previousMode,
        ?\Closure $onProgress,
    ): VendorInstallResult {
        $resolver = app(VendorResolver::class);

        $context = new VendorInstallContext(
            target: 'plugin',
            identifier: $identifier,
            sourceDir: $sourceDir,
            targetDir: $sourceDir,
            requestedMode: $mode,
            previousMode: $previousMode,
            composerBinaryHint: config('process.composer_binary'),
            operation: $operation,
        );

        $composerExecutor = function (VendorInstallContext $ctx) use ($onProgress): VendorInstallResult {
            $onProgress?->__invoke('composer', __('extensions.progress.composer_install_running'));
            $success = $this->extensionManager->runComposerInstallAt($ctx->sourceDir, true);

            if (! $success) {
                throw new VendorInstallException(
                    errorKey: 'composer_execution_failed',
                    context: ['message' => 'runComposerInstallAt returned false'],
                );
            }

            return new VendorInstallResult(
                mode: VendorMode::Composer,
                strategy: 'composer',
                packageCount: 0,
                details: ['source_dir' => $ctx->sourceDir],
            );
        };

        $result = $resolver->install($context, $composerExecutor);

        // composer 설치가 실패해 번들로 넘어온 경우 — 설치는 끝났지만 운영자가 그 사실과 사유를 알 수 있게 안내로 남긴다
        if ($result->isFallback()) {
            LifecycleWarnings::current()->notice(
                'composer_install',
                $identifier,
                __('extensions.warnings.composer_bundle_fallback', ['reason' => (string) $result->fallbackReason()]),
            );
        }

        return $result;
    }

    /**
     * DB에 기록된 이전 vendor 설치 모드를 조회합니다 (update 시 상속용).
     *
     * @param  string  $identifier  플러그인 식별자
     * @return ?VendorMode 이전 설치 모드(기록이 없거나 알 수 없는 값이면 null)
     */
    private function getPreviousVendorMode(string $identifier): ?VendorMode
    {
        $record = $this->pluginRepository->findByIdentifier($identifier);
        if (! $record) {
            return null;
        }

        $stored = $record->vendor_mode ?? null;
        if ($stored === null) {
            return null;
        }

        return VendorMode::tryFrom((string) $stored);
    }

    /**
     * 이 플러그인에 의존하는 켜진 확장(템플릿·모듈·플러그인) 식별자 목록을 반환합니다.
     *
     * @param  string  $identifier  플러그인 식별자
     * @return array<int, string> 의존 확장 식별자 목록 (없으면 빈 배열)
     */
    private function activeDependentIdentifiers(string $identifier): array
    {
        return array_values(array_unique(array_merge(
            $this->templateRepository->findActiveByPluginDependency($identifier)->pluck('identifier')->all(),
            $this->moduleRepository->findActiveByPluginDependency($identifier)->pluck('identifier')->all(),
            $this->pluginRepository->findActiveByPluginDependency($identifier)->pluck('identifier')->all(),
        )));
    }
}
