<?php

namespace App\Extension;

use App\Console\Helpers\ArtisanCommandRunner;
use App\Contracts\Repositories\ModuleRepositoryInterface;
use App\Contracts\Repositories\PluginRepositoryInterface;
use App\Exceptions\PackageIntegrityException;
use App\Exceptions\PhpExtensionRequirementException;
use App\Extension\Helpers\ExtensionPendingHelper;
use App\Extension\Helpers\GithubHelper;
use App\Extension\Helpers\SafeArchiveExtractor;
use App\Extension\Integrity\PackageAcquirer;
use App\Extension\Integrity\PackageExpectation;
use App\Extension\Integrity\PackageIntegrityOptions;
use App\Extension\Integrity\PackageReleaseNotFoundException;
use App\Extension\Integrity\PackageVerification;
use App\Extension\Support\CarriedClassFileLedger;
use App\Extension\Support\ExtensionFingerprint;
use App\Extension\Support\LifecycleWarnings;
use App\Extension\Vendor\EnvironmentDetector;
use App\Rules\ValidExtensionIdentifier;
use App\Support\AtomicBootstrapCache;
use App\Support\CacheSelfHeal;
use App\Support\ConfigCacheHelper;
use App\Support\DiskSpace\DiskSpaceGuard;
use App\Support\ExecutionEnvironment;
use App\Support\PhpBinaryResolver;
use App\Support\PhpExtensionProbe;
use Closure;
use Composer\Autoload\ClassLoader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

/**
 * 확장(모듈/플러그인) 공통 관리자
 *
 * 모듈과 플러그인에서 공통으로 사용되는 기능을 제공합니다.
 * 런타임 오토로드 방식을 사용하여 composer.json 수정 없이 확장 클래스를 로드합니다.
 */
class ExtensionManager
{
    /**
     * Windows 에서 시스템 TEMP 를 쓸 수 없을 때 composer 에 넘기는 임시 디렉토리
     * (`storage/` 기준 상대 경로).
     *
     * 이 디렉토리는 composer 가 채우고 아무도 비우지 않는다 — 정리 커맨드의 형제 대상군
     * (`storage/app/temp`)과 경로가 달라 그 스캔의 모집단 밖이었다. 회수는
     * `StorageLeftoverPruneService` 의 `storage_temp` 대상군이 맡고, 두 곳이 같은 값을
     * 보도록 여기를 SSoT 로 둔다.
     */
    public const COMPOSER_FALLBACK_TEMP_DIR = 'temp';

    protected string $modulesPath;

    protected string $pluginsPath;

    /**
     * 오토로드 파일 경로
     */
    protected string $autoloadFilePath;

    /**
     * 이 프로세스가 등록한 확장 오토로드의 지문·소스 classmap 키 ({@see rememberRegisteredAutoload()}).
     *
     * @var array{fingerprint: array<string, string>, src_keys: array<int, string>}|null
     */
    private static ?array $registeredAutoloadState = null;

    /**
     * 설치 도중 늦게 등록한 확장 PSR-4 매핑 — 보조 로더({@see loadLateRegisteredExtensionClass()})가 쓴다.
     *
     * @var array<string, array<int, string>> 네임스페이스 접두사(끝 `\` 포함) → 디렉터리 절대 경로 목록
     */
    private static array $lateRegisteredPsr4 = [];

    /**
     * 부팅 오토로드가 실은 진입 파일(`module.php`·`plugin.php`)의 정의 지문 — 싣는 사이 파일이 바뀌었으면 `?`.
     *
     * @var array<string, string> 정규화한 절대 경로 → 지문
     */
    private static array $entryFileLoadHashes = [];

    /**
     * 확장 관리자를 생성합니다.
     *
     * @param  ModuleRepositoryInterface  $moduleRepository  설치된 모듈 조회 리포지토리
     * @param  PluginRepositoryInterface  $pluginRepository  설치된 플러그인 조회 리포지토리
     */
    public function __construct(
        protected ModuleRepositoryInterface $moduleRepository,
        protected PluginRepositoryInterface $pluginRepository
    ) {
        $this->modulesPath = base_path('modules');
        $this->pluginsPath = base_path('plugins');
        $this->autoloadFilePath = base_path('bootstrap/cache/autoload-extensions.php');
    }

    /**
     * 확장 오토로드 파일을 다시 만들고 현재 프로세스·훅 캐시·config 캐시에 반영합니다.
     *
     * @return void 반환값 없음
     */
    public function updateComposerAutoload(): void
    {
        // 테스트 환경에서 오토로드 업데이트 스킵 (성능 최적화)
        // phpunit.xml에서 APP_ENV=testing으로 설정됨
        if (app()->environment('testing')) {
            return;
        }

        $this->generateAutoloadFile();

        // 현재 프로세스의 Composer ClassLoader 에도 갱신된 PSR-4 를 즉시 반영.
        // 파일 쓰기만으로는 다음 요청 부트스트랩 시점부터 적용되므로, 업데이트 실행
        // 흐름(copyToActive → updateComposerAutoload → runUpgradeSteps) 내에서
        // 신규 네임스페이스(beta 업그레이드로 추가된 Seeder/Model 등) 의 autoload 가
        // 실패하지 않도록 런타임 재등록을 수행한다.
        $this->reregisterRuntimeAutoload();

        // 정적 훅 매핑 캐시도 오토로드 캐시와 나란히 재생성.
        // 훅 매핑은 확장 install/activate/deactivate/uninstall/update 시에만 바뀌므로
        // 이 지점에 편승하면 별도 무효화 발굴 없이 오토로드 캐시와 동일 생명주기를 갖는다.
        $this->regenerateHookCache();

        // config 캐시도 함께 재생성. 확장 설치/삭제/업데이트는 활성 확장 목록을 바꾸므로
        // (optimizeSystem 이 config:cache 를 만든 시점의 스냅샷이 stale 해짐), 오토로드/훅
        // 캐시와 동일 생명주기로 config 캐시를 재빌드해 캐시가 비활성 상태로 남지 않게 한다.
        // activate/deactivate 는 이 메서드를 거치지 않는다 — after_activate/after_deactivate 훅의
        // ExtensionConfigCacheListener 가 재생성한다. 여러 건을 한꺼번에 바꾸는 경로는 ConfigCacheHelper::deferRebuilds()
        // 로 감싸 마지막에 한 번만 재생성한다(공개 #145 F6).
        ConfigCacheHelper::rebuild();
    }

    /**
     * 정적 훅 매핑 캐시(bootstrap/cache/hooks.php)를 재생성합니다.
     *
     * 모듈/플러그인 리스너 수집을 위해 각 Manager 를 (재)로드한 뒤 HookCacheManager 에 위임한다.
     * 생성 실패는 부팅 시 스캔 폴백으로 흡수되므로 확장 업데이트 흐름을 중단시키지 않는다.
     *
     * 확장 수명주기에서 상태를 되돌린 뒤 다시 부를 수 있도록 public 이다 —
     * Updating 창 안에서 구워진 훅 캐시는 그 확장의 리스너가 빠진 채 남고,
     * 훅 캐시 폴백은 파일 부재/손상에만 작동해 stale 한 내용은 조용히 통과하기 때문이다.
     *
     * @return void 반환값 없음
     */
    public function regenerateHookCache(): void
    {
        // 시험 환경에서 실 캐시(bootstrap/cache/hooks.php)를 시험 DB 기준 활성 목록으로 덮지 않는다 —
        // 활성화·비활성화도 이 재생성을 부르게 된 뒤(7.1.3) 모의 없이 활성화하는 시험이 많다. 모의 객체를 묶은 시험만 통과.
        $hookCache = app(HookCacheManager::class);
        if (app()->environment('testing') && get_class($hookCache) === HookCacheManager::class) {
            return;
        }

        try {
            $moduleManager = app(ModuleManager::class);
            $moduleManager->loadModules();

            $pluginManager = app(PluginManager::class);
            $pluginManager->loadPlugins();

            $this->regenerateExtensionStaticCaches($moduleManager, $pluginManager);
        } catch (\Throwable $e) {
            // 훅 캐시 생성 실패는 치명적이지 않다 — 부팅 시 스캔 폴백이 안전망.
            Log::warning('훅 매핑 캐시 재생성 실패 (스캔 폴백으로 동작)', [
                'error' => $e->getMessage(),
            ]);
            LifecycleWarnings::current()->add('hook_cache', 'hooks.php', $e->getMessage());
        }
    }

    /**
     * 교체가 남겨 둔 옛 클래스 파일을 정리 대기 목록에 적고, 훅 캐시를 새 프로세스로 다시 굽습니다.
     *
     * 업데이트·같은 판 강제 재적용 끝의 오토로드·훅 캐시 재생성 **뒤에** 부른다. 파일은 바로 지우지 않는다 — 재생성 전에 부팅해
     * 옛 훅 목록·옛 소스 classmap 을 쥔 요청이 지운 뒤에 발화하면 같은 include 실패가 나기 때문이다(부하 시 정리 뒤 수 초 안에 실패).
     * {@see CarriedClassFileLedger} 가 최장 요청 시간보다 충분히 뒤의 안전 지점(예약 `storage:prune-leftovers`, 다음 교체 기록)에서 지운다.
     * 남아 있는 동안은 새 판 선언이 그 클래스를 부르지 않아 무해하다.
     *
     * 훅 캐시는 새 PHP 프로세스(`hooks:cache`)로 다시 굽는다 — 같은 판 강제 재적용은 이 프로세스가 부팅 때 읽은 옛 진입 클래스
     * (같은 FQCN, 지운 리스너를 아직 등록)를 들고 있어, 이 프로세스로 구우면 지운 리스너가 `hooks.php` 에 남았다.
     * 새 프로세스를 띄울 수 없는 호스팅은 이 프로세스로 굽는다(파일이 아직 있어 include 실패는 없다). 실패해도 업데이트는 끝난 것으로
     * 둔다(경고).
     *
     * @param  string  $activePath  새 판 활성 디렉토리
     * @param  array<int, string>  $carried  실어 둔 파일의 상대 경로
     * @return void 반환값 없음
     */
    public function finishCarriedOverClassFiles(string $activePath, array $carried): void
    {
        try {
            $ledger = app(CarriedClassFileLedger::class);
            // 이 확장의 항목을 먼저 새 목록으로 바꾸고(빈 목록이면 지운다 — 새 판이 다시 출하한 파일은 목록에 없다) 그다음 안전 지점이
            // 지난 다른 항목을 정리한다. 순서를 바꾸면 이 확장의 옛 항목이 새 판이 막 설치한 파일까지 지운다.
            $ledger->record($activePath, $carried);
            if ($ledger->sweep() !== []) {
                // 지운 파일의 소스 classmap 항목을 걷는다
                $this->generateAutoloadFile();
            }

            if ($carried === []) {
                return;
            }

            $this->regenerateHookCacheInFreshProcess();

            Log::info('확장 교체: 옛 클래스 파일을 정리 대기 목록에 적음 — 안전 지점에서 지운다', ['active' => $activePath, 'files' => $carried]);
        } catch (\Throwable $e) {
            Log::warning('확장 업데이트: 옛 클래스 파일 정리 실패 (파일이 남아도 동작 영향 없음)', [
                'active' => $activePath,
                'error' => $e->getMessage(),
            ]);
            LifecycleWarnings::current()->add('carried_class_files', basename($activePath), $e->getMessage());
        }
    }

    /**
     * 훅 매핑 캐시를 새 PHP 프로세스(`hooks:cache`)로 다시 굽습니다 — 띄울 수 없으면 이 프로세스로.
     *
     * 시험 환경에서는 실 캐시를 덮지 않도록 실행기를 바꿔 끼운 시험만 새 프로세스 경로를 탄다({@see regenerateHookCache()} 와 같은 원칙).
     *
     * @return void 반환값 없음
     */
    private function regenerateHookCacheInFreshProcess(): void
    {
        $runner = app(ArtisanCommandRunner::class);
        $swapped = get_class($runner) !== ArtisanCommandRunner::class;

        if (app()->environment('testing') && ! $swapped) {
            return;
        }

        if ($swapped || $this->canSpawnProcess()) {
            $result = $runner->runFresh('hooks:cache');
            if ($result['exit_code'] === 0) {
                return;
            }
            Log::warning('훅 캐시를 새 프로세스로 굽지 못해 이 프로세스로 굽습니다', ['output' => mb_substr($result['output'], 0, 500)]);
        }

        $this->regenerateHookCache();
    }

    /**
     * 확장 수명주기에 묶인 정적 캐시를 전부 재생성합니다.
     *
     * **어떤 정적 캐시가 있는지 아는 지점은 여기 하나다.** 재생성을 부르는 곳은 둘이고
     * (이 클래스의 `regenerateHookCache()` 와 `extension:update-autoload` 커맨드), 각자
     * 캐시 목록을 들고 있으면 새 캐시가 추가될 때 한쪽만 갱신된다 — 실제로 예약 커맨드
     * 매핑을 도입할 때 그 상태가 됐고, 커맨드 경로로 돈 사이트에서만 매핑이 비었다.
     *
     * 예외를 삼키지 않는다 — 호출부마다 실패를 다르게 다루기 때문이다(이 클래스는 경고 후
     * 폴백, 커맨드는 실패 종료).
     *
     * @param  ModuleManager  $moduleManager  로드된 모듈 매니저
     * @param  PluginManager  $pluginManager  로드된 플러그인 매니저
     * @return void 반환값 없음
     */
    public function regenerateExtensionStaticCaches(
        ModuleManager $moduleManager,
        PluginManager $pluginManager,
    ): void {
        app(HookCacheManager::class)->generate($moduleManager, $pluginManager);
        app(ScheduleCommandCacheManager::class)->generate($moduleManager, $pluginManager);
    }

    /**
     * 현재 프로세스의 Composer ClassLoader 에 갱신된 PSR-4 매핑을 재등록합니다.
     *
     * `generateAutoloadFile()` 은 autoload-extensions.php 를 디스크에 다시 쓰지만,
     * 이 파일은 CoreServiceProvider::register() / public/index.php 진입점에서만
     * 로드되므로, 동일 프로세스 내부에서 PSR-4 네임스페이스가 추가·변경된 경우
     * 다음 부트스트랩 이전까지 신규 매핑이 반영되지 않는다.
     *
     * 본 메서드는 코어 Composer ClassLoader({@see coreClassLoader()})에 `addPsr4()` 를
     * 다시 호출해 신규 매핑을 즉시 유효화한다. 기존 매핑에 경로가 추가되거나 새
     * 네임스페이스가 등록되며, 동일 매핑은 중복 없이 merge 된다.
     *
     * @return void 반환값 없음
     */
    public function reregisterRuntimeAutoload(): void
    {
        // 시험이 실제 캐시로 재등록하면 src_classmap 이 _bundled PSR-4 를 이겨 설치본을 읽는다(tests/bootstrap.php 가 _bundled 우선으로 이미 등록).
        if ($this->writesRealCacheFileDuringTests()) {
            return;
        }

        if (! class_exists(ClassLoader::class, false)) {
            return;
        }

        if (! file_exists($this->autoloadFilePath)) {
            return;
        }

        $loader = self::coreClassLoader();
        if ($loader === null) {
            return;
        }

        self::registerExtensionAutoload($loader, $this->autoloadFilePath);
    }

    /**
     * 코어(base_path('vendor')) Composer ClassLoader 를 돌려줍니다.
     *
     * `ClassLoader::getRegisteredLoaders()` 의 첫 항목은 코어 로더가 아니다 — Composer 오토로더는 자신을 맨 앞에 넣으므로
     * 확장 자체 vendor 오토로더가 불린 뒤에는 마지막에 불린 확장 vendor 로더가 첫 항목이다(공개 #159). 키(vendorDir)를 정규화해
     * 코어 vendor 와 같은 로더를 고른다. 일치하는 키가 없을 때만 코어 autoload.php 의 싱글턴으로 폴백한다 — 제자리 vendor
     * 교체 뒤 다시 부르면 새 접미어의 루트 로더가 하나 더 등록될 수 있어 1순위로 쓰지 않는다.
     *
     * @return ClassLoader|null 코어 로더 (찾지 못하면 null)
     */
    private static function coreClassLoader(): ?ClassLoader
    {
        $coreVendorDir = realpath(base_path('vendor'));

        if ($coreVendorDir !== false) {
            foreach (ClassLoader::getRegisteredLoaders() as $vendorDir => $loader) {
                if (realpath($vendorDir) === $coreVendorDir) {
                    return $loader;
                }
            }
        }

        $loader = require base_path('vendor/autoload.php');

        return $loader instanceof ClassLoader ? $loader : null;
    }

    /**
     * 오토로드 파일을 생성합니다.
     *
     * bootstrap/cache/autoload-extensions.php 파일에
     * 설치된 모듈/플러그인의 PSR-4 매핑과 classmap을 저장합니다.
     *
     * @return void 반환값 없음
     */
    public function generateAutoloadFile(): void
    {
        // 테스트 환경에서는 실 캐시 파일을 재생성하지 않는다.
        // testing DB 의 활성 확장 구성은 개발 DB 와 다르므로, 어떤 경로로든 실 캐시가
        // 재생성되면 개발 환경 PSR-4 매핑이 testing 기준으로 교체되어 모든 모듈/플러그인
        // 라우트가 500 이 된다. 생성 로직 자체를 검증하는 테스트는 경로를 치환해 사용한다.
        if ($this->writesRealCacheFileDuringTests()) {
            return;
        }

        // 모듈별 오토로드 수집
        $moduleAutoloads = $this->collectModuleAutoloads();

        // 플러그인별 오토로드 수집
        $pluginAutoloads = $this->collectPluginAutoloads();

        // PSR-4 병합
        $psr4 = array_merge(
            $moduleAutoloads['psr4'],
            $pluginAutoloads['psr4']
        );

        // Classmap 병합 (module.php, plugin.php 등)
        $classmap = array_merge(
            $moduleAutoloads['classmap'],
            $pluginAutoloads['classmap']
        );

        // Files 병합 (헬퍼 함수 등)
        $files = array_merge(
            $moduleAutoloads['files'],
            $pluginAutoloads['files']
        );

        // Vendor autoloads 병합 (모듈/플러그인의 composer 의존성)
        $vendorAutoloads = array_merge(
            $moduleAutoloads['vendor_autoloads'],
            $pluginAutoloads['vendor_autoloads']
        );

        // 확장 소스 classmap 생성 (FQCN → 상대경로).
        // 런타임에 ClassLoader::addClassMap() 으로 등록되어 findFile 이 파일시스템 스캔 없이
        // 즉시 경로를 반환하도록 한다(성능). 클래스 로딩은 여전히 lazy — 사용 시점에만 include.
        $srcClassmap = $this->buildSourceClassmap($psr4);

        // 공집합 산출물로 정상 매핑을 덮어쓰지 않는다.
        // 이 매핑은 "DB 설치 목록 × 디스크 활성 디렉토리" 교집합이라, DB 쪽만 일시적으로
        // 비어도(테이블 부재 · 설치 실패로 행 미기록 · 다른 DB 접속) 교집합이 공집합이 된다.
        // 디스크에 설치 형태의 확장 디렉토리가 남아 있는데 매핑이 0건이면 DB 쪽 조회를
        // 신뢰할 수 없다는 뜻이므로, 기존 파일을 보존하고 경고만 남긴다.
        // (정상적인 0건 — 신규 설치 직후 · 마지막 확장 삭제 — 은 디스크도 함께 비어 통과)
        $extensionDirectories = empty($psr4) ? $this->findInstalledExtensionDirectories() : [];

        if (empty($psr4) && ! empty($extensionDirectories)) {
            Log::warning('확장 오토로드 매핑이 0건으로 산출되어 기존 캐시를 보존합니다', [
                'path' => $this->autoloadFilePath,
                'extension_directories' => $extensionDirectories,
                'hint' => '확장 테이블(modules/plugins) 조회 결과가 비어 있습니다. DB 연결·마이그레이션 상태를 확인한 뒤 extension:update-autoload 를 다시 실행하세요.',
            ]);

            return;
        }

        // 파일 내용 생성 — 활성 확장 파일 지문을 함께 기록해 파일만 교체한 확장을 부팅이 알아채게 한다 (7.1.3)
        $content = $this->buildAutoloadFileContent($psr4, $classmap, $files, $vendorAutoloads, $srcClassmap, $this->fingerprintForPsr4($psr4));

        // 디렉토리 확인
        $dir = dirname($this->autoloadFilePath);
        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        // 파일 저장 — 제자리에 덮어쓰지 않는다. 쓰는 사이 다른 요청이 반쯤 쓰인 파일을 읽었다.
        // 임시 파일에 다 쓴 뒤 바꿔 끼운다.
        AtomicBootstrapCache::write($this->autoloadFilePath, $content);

        Log::info('확장 오토로드 파일 생성 완료', [
            'path' => $this->autoloadFilePath,
            'psr4_count' => count($psr4),
            'classmap_count' => count($classmap),
            'src_classmap_count' => count($srcClassmap),
            'files_count' => count($files),
            'vendor_autoloads_count' => count($vendorAutoloads),
        ]);
    }

    /**
     * 확장 오토로드·훅·config 캐시가 지금 다시 구워도 같은지(신선한지) 판정합니다 — 다시 굽는 {@see updateComposerAutoload()} 를 건너뛰어도 되는가.
     *
     * 일괄 업데이트의 항목 프로세스가 시작 때의 재굽기(소스 classmap 을 만들려고 확장 소스 수천 파일을 훑는다)를 건너뛸지
     * 정할 때 쓴다. 그 재굽기는 낡은 매핑으로 뜬 자식이 「Class not found」로 죽던 결함을 막으려고 들어왔으므로 조금이라도
     * 다르면 거짓이다. 모두 맞아야 참이다.
     *  - 오토로드 파일이 있고, `$since` 를 주면 그 시각 이후에 썼다 (묶음 안에서 지금 코드가 구웠다)
     *  - 지문이 있는 지금 형식이다 (7.1.2 이하가 만든 옛 파일은 다시 굽는다)
     *  - 수집 입력(PSR-4·classmap·files·확장 vendor — DB 설치 목록 × 디스크 활성 디렉토리)이 지금과 같다
     *  - 확장 파일 지문(매니페스트·진입 파일·composer.json 수정 시각)이 지금과 같다
     *  - 훅 캐시를 쓸 수 있다 (형식·코어 버전·지문)
     *  - config 캐시가 있으면 오토로드 파일보다 먼저 굽지 않았다 (없으면 부팅이 설정 파일을 직접 읽어 낡을 것이 없다)
     *
     * 소스 classmap 자체는 다시 훑지 않는다 — 그 비용을 아끼려는 판정이다. 확장 소스는 확장 설치·업데이트로만 바뀌고, 그
     * 절차는 파일을 바꾼 뒤 스스로 오토로드를 다시 굽는다. `$since` 는 그 재굽기가 이 묶음 안에서 일어났음을 확인한다.
     *
     * @param  int|null  $since  오토로드 파일이 이 시각(유닉스 초) 이후에 쓰였어야 함 (null 이면 따지지 않음)
     * @return bool 신선하면 true
     */
    public function extensionCachesFreshSince(?int $since): bool
    {
        clearstatcache(true, $this->autoloadFilePath);
        if (! is_file($this->autoloadFilePath)) {
            return false;
        }

        $writtenAt = (int) filemtime($this->autoloadFilePath);
        if ($since !== null && $writtenAt < $since) {
            return false;
        }

        // 같은 프로세스가 방금 바꿔 쓴 파일을 옛 내용으로 읽지 않도록 opcache 를 비우고 읽는다
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($this->autoloadFilePath, true);
        }
        $stored = (static fn (string $path): mixed => require $path)($this->autoloadFilePath);
        if (! is_array($stored) || ! array_key_exists('src_classmap', $stored)) {
            return false;
        }

        $fingerprint = $stored['extensions_fingerprint'] ?? null;
        if (! is_array($fingerprint) || $fingerprint === []) {
            return false;
        }

        $modules = $this->collectModuleAutoloads();
        $plugins = $this->collectPluginAutoloads();
        $psr4 = array_merge($modules['psr4'], $plugins['psr4']);
        $current = [
            'psr4' => $psr4,
            'classmap' => array_merge($modules['classmap'], $plugins['classmap']),
            'files' => array_merge($modules['files'], $plugins['files']),
            'vendor_autoloads' => array_merge($modules['vendor_autoloads'], $plugins['vendor_autoloads']),
        ];
        foreach ($current as $key => $value) {
            if (($stored[$key] ?? null) !== $value) {
                return false;
            }
        }

        if ($this->fingerprintForPsr4($psr4) !== $fingerprint) {
            return false;
        }

        if (app(HookCacheManager::class)->read() === null) {
            return false;
        }

        $configPath = $this->cachedConfigPath();
        clearstatcache(true, $configPath);

        return ! is_file($configPath) || (int) filemtime($configPath) >= $writtenAt;
    }

    /**
     * config 캐시 파일 경로를 돌려줍니다 ({@see extensionCachesFreshSince()} 의 대조 대상).
     *
     * @return string config 캐시 파일 경로
     */
    protected function cachedConfigPath(): string
    {
        return app()->getCachedConfigPath();
    }

    /**
     * 현재 호출이 테스트 환경에서 실 캐시 파일을 건드리는지 판정합니다.
     *
     * 경로가 치환된(임시 경로) 인스턴스는 생성 로직 검증용이므로 통과시킨다.
     *
     * @return bool 테스트 환경에서 실 캐시 파일을 쓰려는 경우 true
     */
    protected function writesRealCacheFileDuringTests(): bool
    {
        return app()->environment('testing')
            && $this->autoloadFilePath === base_path('bootstrap/cache/autoload-extensions.php');
    }

    /**
     * 디스크에서 설치 형태를 갖춘 확장 디렉토리를 찾습니다.
     *
     * `_bundled` / `_pending` 등 내부 디렉토리는 제외하고, composer.json 을 가진
     * 활성 디렉토리만 센다 (설치된 확장이 남긴 흔적).
     *
     * @return array<int, string> 확장 식별자 목록 (예: `modules/sirsoft-board`)
     */
    protected function findInstalledExtensionDirectories(): array
    {
        $found = [];

        foreach (['modules' => $this->modulesPath, 'plugins' => $this->pluginsPath] as $type => $basePath) {
            if (! File::isDirectory($basePath)) {
                continue;
            }

            foreach (File::directories($basePath) as $dir) {
                $name = basename($dir);

                if (str_starts_with($name, '_')) {
                    continue;
                }

                if (File::exists($dir.'/composer.json')) {
                    $found[] = $type.'/'.$name;
                }
            }
        }

        return $found;
    }

    /**
     * 오토로드 파일 내용을 생성합니다.
     *
     * @param  array  $psr4  PSR-4 네임스페이스 매핑
     * @param  array  $classmap  클래스맵 파일 목록
     * @param  array  $files  헬퍼 파일 목록
     * @param  array  $vendorAutoloads  확장 vendor/autoload.php 경로 목록
     * @param  array  $srcClassmap  확장 소스 classmap (FQCN => 상대 경로)
     * @param  array<string, string>  $fingerprint  활성 확장 파일 지문 (ExtensionFingerprint::compute)
     * @return string PHP 파일 내용
     */
    protected function buildAutoloadFileContent(array $psr4, array $classmap, array $files = [], array $vendorAutoloads = [], array $srcClassmap = [], array $fingerprint = []): string
    {
        $fingerprintPhp = var_export($fingerprint, true);
        $generatedAt = now()->toDateTimeString();

        // JSON으로 변환 후 PHP 배열 문법으로 변환 (깔끔한 들여쓰기)
        $psr4Json = json_encode($psr4, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $classmapJson = json_encode($classmap, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $filesJson = json_encode($files, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $vendorAutoloadsJson = json_encode($vendorAutoloads, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $srcClassmapJson = json_encode($srcClassmap, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        // JSON을 PHP 배열 문법으로 변환
        $psr4Php = $this->jsonToPhpArray($psr4Json, 1);
        $classmapPhp = $this->jsonToPhpArray($classmapJson, 1);
        $filesPhp = $this->jsonToPhpArray($filesJson, 1);
        $vendorAutoloadsPhp = $this->jsonToPhpArray($vendorAutoloadsJson, 1);
        $srcClassmapPhp = $this->jsonToPhpArray($srcClassmapJson, 1);

        return <<<PHP
<?php

/**
 * 확장(모듈/플러그인) 오토로드 설정
 *
 * 이 파일은 자동 생성됩니다. 직접 수정하지 마세요.
 * Generated at: {$generatedAt}
 *
 * @see \\App\\Extension\\ExtensionManager::generateAutoloadFile()
 */

return [
    'psr4' => {$psr4Php},
    'classmap' => {$classmapPhp},
    'src_classmap' => {$srcClassmapPhp},
    'files' => {$filesPhp},
    'vendor_autoloads' => {$vendorAutoloadsPhp},
    'extensions_fingerprint' => {$fingerprintPhp},
];

PHP;
    }

    /**
     * PSR-4 매핑이 가리키는 확장들의 파일 지문을 계산합니다.
     *
     * @param  array<string, string|array<int, string>>  $psr4  네임스페이스 => 상대 경로 (modules/{id}/… · plugins/{id}/…)
     * @return array<string, string> 확장 지문 ({@see ExtensionFingerprint::compute()})
     */
    protected function fingerprintForPsr4(array $psr4): array
    {
        $extensions = ['modules' => [], 'plugins' => []];
        foreach ($psr4 as $paths) {
            foreach ((array) $paths as $path) {
                if (preg_match('#^(modules|plugins)/([^/_][^/]*)/#', str_replace('\\', '/', (string) $path), $m)) {
                    $extensions[$m[1]][$m[2]] = $m[2];
                }
            }
        }

        return ExtensionFingerprint::compute(array_values($extensions['modules']), array_values($extensions['plugins']));
    }

    /**
     * 진입점·서비스 공급자가 등록한 오토로드 파일의 지문과 확장 소스 classmap 키를 기억합니다.
     *
     * @param  array<string, mixed>  $autoloads  autoload-extensions.php 반환값
     * @return void 반환값 없음
     */
    public static function rememberRegisteredAutoload(array $autoloads): void
    {
        self::$registeredAutoloadState = [
            'fingerprint' => is_array($autoloads['extensions_fingerprint'] ?? null) ? $autoloads['extensions_fingerprint'] : [],
            'src_keys' => array_keys($autoloads['src_classmap'] ?? []),
        ];
    }

    /**
     * 등록된 확장 오토로드가 낡았으면(확장 파일만 교체) Composer 없이 다시 만들어 현재 프로세스에 반영합니다.
     *
     * 지문(매니페스트·진입 파일·composer.json 수정 시각)이 다르면 PHP 생성부만 다시 돌린다. 새 파일은 실제 파일을
     * 훑어 만들므로 사라진 클래스가 빠지고, 이미 등록된 classmap 에 남은 그 클래스는 null 로 덮어 PSR-4 폴백으로
     * 찾게 한다(Composer ClassLoader 는 classmap 값을 isset 으로 보므로 null 이면 PSR-4 로 넘어간다).
     * 지문이 없는 옛 파일(7.1.2 이하가 만든 것)은 판정하지 않는다 — 코어 업데이트가 다시 만든다.
     *
     * 캐시 파일이 **아예 없으면**(서버 이전·배포 도구가 비움) 등록된 것이 없어 낡았는지 판정할 수 없다. 그대로 두면
     * 확장별 폴백이 PSR-4 만 등록해 확장의 composer 의존성과 헬퍼 파일이 빠진 채 500 이 난다 — 이때도 다시 만든다 (7.1.6).
     *
     * @return bool 다시 만들었으면 true
     */
    public function healStaleAutoload(): bool
    {
        $state = self::$registeredAutoloadState;
        if ($state === null) {
            return $this->healMissingAutoload();
        }
        if ($state['fingerprint'] === [] || ExtensionFingerprint::matches($state['fingerprint'])) {
            return false;
        }

        Log::warning('확장 파일이 바뀌어 확장 오토로드 캐시를 다시 만듭니다', [
            'extensions' => ExtensionFingerprint::changedKeys($state['fingerprint']),
        ]);

        $oldKeys = $state['src_keys'];
        $this->generateAutoloadFile();
        $this->reregisterRuntimeAutoload();
        ExtensionFingerprint::forget();

        $removed = array_values(array_diff($oldKeys, self::$registeredAutoloadState['src_keys'] ?? []));
        if ($removed !== [] && class_exists(ClassLoader::class, false)) {
            self::coreClassLoader()?->addClassMap(array_fill_keys($removed, null));
        }

        return true;
    }

    /**
     * 확장 오토로드 캐시 파일이 없으면 다시 만들어 현재 프로세스에 반영합니다.
     *
     * 다시 만들었는데도 파일이 없을 수 있다(설치된 확장이 0건으로 조회돼 기존 캐시를 보존하는 갈래). 그때 매 요청이
     * 같은 일을 되풀이하지 않도록 표식 파일로 잠시 쉰다. root 프로세스는 만들지 않는다 — root 가 만든 캐시 파일은
     * 웹 서버 사용자가 고쳐 쓰지 못한다.
     *
     * @return bool 다시 만들었으면 true
     */
    protected function healMissingAutoload(): bool
    {
        if (file_exists($this->autoloadFilePath)) {
            return false;
        }

        if (! CacheSelfHeal::claim('autoload-extensions', CacheSelfHeal::EXTENSION_BACKOFF_SECONDS)) {
            return false;
        }

        Log::warning('확장 오토로드 캐시 파일이 없어 다시 만듭니다');

        $this->generateAutoloadFile();

        if (! file_exists($this->autoloadFilePath)) {
            // 만들지 못했다(확장 0건 보존 갈래 등) — 표식이 남아 잠시 뒤에 다시 시도한다
            return false;
        }

        $this->reregisterRuntimeAutoload();
        ExtensionFingerprint::forget();
        CacheSelfHeal::clear('autoload-extensions');

        return true;
    }

    /**
     * JSON 문자열을 PHP 배열 문법으로 변환합니다.
     *
     * @param  string  $json  JSON 문자열
     * @param  int  $baseIndent  기본 들여쓰기 레벨
     * @return string PHP 배열 문자열
     */
    protected function jsonToPhpArray(string $json, int $baseIndent = 0): string
    {
        // JSON을 PHP 배열 문법으로 변환
        $php = str_replace(['{', '}', ':'], ['[', ']', ' =>'], $json);

        // 들여쓰기 조정
        $lines = explode("\n", $php);
        $result = [];
        $indent = str_repeat('    ', $baseIndent);

        foreach ($lines as $i => $line) {
            if ($i === 0) {
                // 첫 줄 (여는 괄호)는 그대로
                $result[] = $line;
            } elseif ($i === count($lines) - 1) {
                // 마지막 줄 (닫는 괄호)
                $result[] = $indent.$line;
            } else {
                // 중간 줄 - JSON의 기본 4칸 들여쓰기에 base 들여쓰기 추가
                $result[] = $indent.$line;
            }
        }

        return implode("\n", $result);
    }

    /**
     * Composer ClassLoader에 확장 오토로드를 등록합니다.
     *
     * public/index.php 및 artisan에서 호출됩니다.
     *
     * @param  ClassLoader  $loader  Composer ClassLoader 인스턴스
     * @param  string|null  $autoloadFile  오토로드 파일 경로 (null 이면 bootstrap/cache/autoload-extensions.php)
     * @return void 반환값 없음
     */
    public static function registerExtensionAutoload($loader, ?string $autoloadFile = null): void
    {
        $autoloadFile ??= base_path('bootstrap/cache/autoload-extensions.php');

        if (! file_exists($autoloadFile)) {
            return;
        }

        $autoloads = require $autoloadFile;
        self::rememberRegisteredAutoload(is_array($autoloads) ? $autoloads : []);

        // PSR-4 네임스페이스 등록
        if (! empty($autoloads['psr4'])) {
            foreach ($autoloads['psr4'] as $namespace => $paths) {
                // 경로가 배열인 경우와 문자열인 경우 모두 처리
                $paths = (array) $paths;
                foreach ($paths as $path) {
                    $absolutePath = base_path($path);
                    if (is_dir($absolutePath)) {
                        $loader->addPsr4($namespace, $absolutePath);
                    }
                }
            }
        }

        // 확장 소스 classmap 등록 (FQCN → 절대경로).
        // findFile 이 파일시스템 스캔 없이 즉시 반환하도록 in-memory 맵에 추가한다(lazy include).
        // PSR-4 등록은 위에서 유지되므로 classmap 에 없는 클래스는 PSR-4 폴백(안전망).
        if (! empty($autoloads['src_classmap'])) {
            $absoluteClassmap = [];
            foreach ($autoloads['src_classmap'] as $fqcn => $relPath) {
                $absoluteClassmap[$fqcn] = base_path($relPath);
            }
            $loader->addClassMap($absoluteClassmap);
        }

        // Classmap 파일 로드 (module.php, plugin.php)
        // 진입 클래스가 이미 선언돼 있으면 건너뛴다 — 다른 경로 사본(_bundled/_pending)에서 먼저 선언됐으면
        // 경로가 달라 require_once 의 중복 제거가 통하지 않아 "Cannot declare class" 로 프로세스가 죽는다.
        if (! empty($autoloads['classmap'])) {
            foreach ($autoloads['classmap'] as $file) {
                $absolutePath = base_path($file);
                if (file_exists($absolutePath) && ! self::isEntryClassDeclared($file)) {
                    // 실은 정의의 지문을 싣기 전·후로 떠 둔다 — 그 사이 파일이 교체되면 실은 정의를 알 수 없다(「알 수 없음」).
                    // 매니저가 이 클래스로 선언(훅 리스너 등)을 모을 때 옛 정의를 지금 정의로 보지 않게 한다.
                    $before = @md5_file($absolutePath);
                    require_once $absolutePath;
                    self::rememberEntryFileLoad($absolutePath, is_string($before) ? $before : null);
                }
            }
        }

        // Files 로드 (헬퍼 함수 등)
        if (! empty($autoloads['files'])) {
            foreach ($autoloads['files'] as $file) {
                $absolutePath = base_path($file);
                if (file_exists($absolutePath)) {
                    require_once $absolutePath;
                }
            }
        }

        // Vendor autoloads 로드 (모듈/플러그인의 composer 의존성)
        // 오토로더 클래스가 이미 선언돼 있으면 건너뛴다 — 진입 파일이 자체 vendor 를 부르는 확장은 설치 전 확인이
        // _bundled 경로 사본으로 같은 이름의 ComposerAutoloaderInit 를 먼저 선언할 수 있고, 경로가 달라 require_once 의
        // 중복 제거가 통하지 않아 "Cannot declare class" 로 프로세스가 죽는다(공개 #159).
        if (! empty($autoloads['vendor_autoloads'])) {
            foreach ($autoloads['vendor_autoloads'] as $vendorAutoload) {
                $absolutePath = base_path($vendorAutoload);
                if (! file_exists($absolutePath)) {
                    continue;
                }

                $declared = self::declaredVendorAutoloaderClass($absolutePath);
                if ($declared !== null) {
                    if (! self::wasIncluded($absolutePath)) {
                        Log::debug('다른 경로 사본에서 이미 선언된 확장 vendor 오토로더를 건너뜁니다', [
                            'path' => $vendorAutoload,
                            'class' => $declared,
                        ]);
                    }

                    continue;
                }

                require_once $absolutePath;
            }
        }
    }

    /**
     * 확장 vendor 의 Composer 오토로더 클래스(`ComposerAutoloaderInit…`)가 이미 선언돼 있는지 확인합니다.
     *
     * 같은 composer.json 으로 만든 vendor 는 `_bundled`·`_pending`·활성 사본이 같은 클래스명을 가진다. 한 사본이 선언된 뒤
     * 다른 경로 사본을 require 하면 치명 오류로 죽으므로 require 전에 거른다. 접미어는 Composer `autoloader-suffix`
     * 설정으로 임의 문자열일 수 있어 16진수로 한정하지 않는다.
     *
     * @param  string  $absoluteAutoloadPath  vendor/autoload.php 절대경로
     * @return bool 이미 선언돼 있으면 true (파일 없음·클래스명 없음이면 false)
     */
    public static function isVendorAutoloaderDeclared(string $absoluteAutoloadPath): bool
    {
        return self::declaredVendorAutoloaderClass($absoluteAutoloadPath) !== null;
    }

    /**
     * vendor/autoload.php 가 부르는 오토로더 클래스가 이미 선언돼 있으면 그 클래스명을 돌려줍니다.
     *
     * @param  string  $absoluteAutoloadPath  vendor/autoload.php 절대경로
     * @return string|null 선언된 클래스명 (없으면 null)
     */
    private static function declaredVendorAutoloaderClass(string $absoluteAutoloadPath): ?string
    {
        if (! is_file($absoluteAutoloadPath)) {
            return null;
        }

        $contents = @file_get_contents($absoluteAutoloadPath);
        if ($contents === false || ! preg_match('/ComposerAutoloaderInit[A-Za-z0-9_]+/', $contents, $matches)) {
            return null;
        }

        return class_exists($matches[0], false) ? $matches[0] : null;
    }

    /**
     * 현재 프로세스가 이미 포함한 파일인지 확인합니다 (경로 구분자·대소문자 차이 무시).
     *
     * @param  string  $absolutePath  절대경로
     * @return bool 포함 여부
     */
    private static function wasIncluded(string $absolutePath): bool
    {
        $target = strtolower(str_replace('\\', '/', realpath($absolutePath) ?: $absolutePath));

        foreach (get_included_files() as $included) {
            if (strtolower(str_replace('\\', '/', $included)) === $target) {
                return true;
            }
        }

        return false;
    }

    /**
     * 설치된 모듈의 오토로드 설정을 수집합니다.
     *
     * @return array ['psr4' => [...], 'classmap' => [...], 'files' => [...]]
     */
    protected function collectModuleAutoloads(): array
    {
        $psr4 = [];
        $classmap = [];
        $files = [];
        $vendorAutoloads = [];

        if (! File::exists($this->modulesPath)) {
            return ['psr4' => $psr4, 'classmap' => $classmap, 'files' => $files, 'vendor_autoloads' => $vendorAutoloads];
        }

        // 데이터베이스 테이블이 존재하지 않으면 빈 배열 반환 (마이그레이션 전)
        if (! Schema::hasTable('modules')) {
            return ['psr4' => $psr4, 'classmap' => $classmap, 'files' => $files, 'vendor_autoloads' => $vendorAutoloads];
        }

        // 설치된 모듈의 identifier 목록 가져오기
        $installedModules = $this->moduleRepository->getAll();
        $installedIdentifiers = $installedModules->pluck('identifier')->toArray();

        $moduleDirs = File::directories($this->modulesPath);

        foreach ($moduleDirs as $moduleDir) {
            $moduleName = basename($moduleDir);

            // _bundled, _pending 등 내부 디렉토리 건너뛰기
            if (str_starts_with($moduleName, '_')) {
                continue;
            }

            $composerFile = $moduleDir.'/composer.json';

            if (File::exists($composerFile)) {
                $moduleComposer = json_decode(File::get($composerFile), true);

                // 디렉토리명이 곧 identifier (예: sirsoft-sample)
                $identifier = $moduleName;

                // 설치된 모듈만 처리
                if (! in_array($identifier, $installedIdentifiers)) {
                    continue;
                }

                // PSR-4 오토로드 추가
                if (isset($moduleComposer['autoload']['psr-4'])) {
                    foreach ($moduleComposer['autoload']['psr-4'] as $namespace => $path) {
                        // 경로가 배열인 경우 처리
                        if (is_array($path)) {
                            $psr4[$namespace] = array_map(
                                fn ($p) => 'modules/'.$moduleName.'/'.$p,
                                $path
                            );
                        } else {
                            $psr4[$namespace] = 'modules/'.$moduleName.'/'.$path;
                        }
                    }
                }

                // module.php를 classmap에 추가
                $moduleFile = $moduleDir.'/module.php';
                if (File::exists($moduleFile)) {
                    $classmap[] = 'modules/'.$moduleName.'/module.php';
                }

                // Files 오토로드 추가 (헬퍼 함수 등)
                if (isset($moduleComposer['autoload']['files'])) {
                    foreach ($moduleComposer['autoload']['files'] as $file) {
                        $files[] = 'modules/'.$moduleName.'/'.$file;
                    }
                }

                // Vendor autoload 추가 (모듈 자체 composer 의존성)
                $vendorAutoloadFile = $moduleDir.'/vendor/autoload.php';
                if (File::exists($vendorAutoloadFile)) {
                    $vendorAutoloads[] = 'modules/'.$moduleName.'/vendor/autoload.php';
                }
            }
        }

        return ['psr4' => $psr4, 'classmap' => $classmap, 'files' => $files, 'vendor_autoloads' => $vendorAutoloads];
    }

    /**
     * 설치된 플러그인의 오토로드 설정을 수집합니다.
     *
     * @return array ['psr4' => [...], 'classmap' => [...], 'files' => [...]]
     */
    protected function collectPluginAutoloads(): array
    {
        $psr4 = [];
        $classmap = [];
        $files = [];
        $vendorAutoloads = [];

        if (! File::exists($this->pluginsPath)) {
            return ['psr4' => $psr4, 'classmap' => $classmap, 'files' => $files, 'vendor_autoloads' => $vendorAutoloads];
        }

        // 데이터베이스 테이블이 존재하지 않으면 빈 배열 반환 (마이그레이션 전)
        if (! Schema::hasTable('plugins')) {
            return ['psr4' => $psr4, 'classmap' => $classmap, 'files' => $files, 'vendor_autoloads' => $vendorAutoloads];
        }

        // 설치된 플러그인의 identifier 목록 가져오기
        $installedPlugins = $this->pluginRepository->getAll();
        $installedIdentifiers = $installedPlugins->pluck('identifier')->toArray();

        $pluginDirs = File::directories($this->pluginsPath);

        foreach ($pluginDirs as $pluginDir) {
            $pluginName = basename($pluginDir);

            // _bundled, _pending 등 내부 디렉토리 건너뛰기
            if (str_starts_with($pluginName, '_')) {
                continue;
            }

            $composerFile = $pluginDir.'/composer.json';

            if (File::exists($composerFile)) {
                $pluginComposer = json_decode(File::get($composerFile), true);

                // 디렉토리명이 곧 identifier (예: sirsoft-payment)
                $identifier = $pluginName;

                // 설치된 플러그인만 처리
                if (! in_array($identifier, $installedIdentifiers)) {
                    continue;
                }

                // PSR-4 오토로드 추가
                if (isset($pluginComposer['autoload']['psr-4'])) {
                    foreach ($pluginComposer['autoload']['psr-4'] as $namespace => $path) {
                        // 경로가 배열인 경우 처리
                        if (is_array($path)) {
                            $psr4[$namespace] = array_map(
                                fn ($p) => 'plugins/'.$pluginName.'/'.$p,
                                $path
                            );
                        } else {
                            $psr4[$namespace] = 'plugins/'.$pluginName.'/'.$path;
                        }
                    }
                }

                // plugin.php를 classmap에 추가
                $pluginFile = $pluginDir.'/plugin.php';
                if (File::exists($pluginFile)) {
                    $classmap[] = 'plugins/'.$pluginName.'/plugin.php';
                }

                // Files 오토로드 추가 (헬퍼 함수 등)
                if (isset($pluginComposer['autoload']['files'])) {
                    foreach ($pluginComposer['autoload']['files'] as $file) {
                        $files[] = 'plugins/'.$pluginName.'/'.$file;
                    }
                }

                // Vendor autoload 추가 (플러그인 자체 composer 의존성)
                $vendorAutoloadFile = $pluginDir.'/vendor/autoload.php';
                if (File::exists($vendorAutoloadFile)) {
                    $vendorAutoloads[] = 'plugins/'.$pluginName.'/vendor/autoload.php';
                }
            }
        }

        return ['psr4' => $psr4, 'classmap' => $classmap, 'files' => $files, 'vendor_autoloads' => $vendorAutoloads];
    }

    /**
     * PSR-4 매핑을 기반으로 확장 소스 클래스의 classmap 을 생성합니다.
     *
     * 각 PSR-4 네임스페이스 디렉토리를 재귀 스캔하여 PHP 파일마다 FQCN → 상대경로 를
     * 산출한다. 이 classmap 은 런타임에 `ClassLoader::addClassMap()` 으로 등록되어
     * `findFile()` 이 파일시스템 스캔 없이 즉시 경로를 반환하도록 한다(성능: cold OPcache /
     * 느린 파일시스템 환경에서 findFile stat 비용 제거). 클래스 로딩은 여전히 지연(lazy)이다.
     *
     * 확장 **소스** 클래스만 대상으로 하며, 확장별 독립 vendor(서드파티)는 각 확장의
     * `vendor/autoload.php`(별도 ClassLoader) 가 담당하므로 여기서 다루지 않는다
     * (vendor 격리 불변조건 보존).
     *
     * @param  array<string, string|array<int, string>>  $psr4  네임스페이스 → base_path 상대경로(들)
     * @return array<string, string> FQCN → base_path 상대경로 (.php 포함)
     */
    protected function buildSourceClassmap(array $psr4): array
    {
        $absolutePsr4 = [];
        foreach ($psr4 as $namespace => $paths) {
            $absolutePsr4[$namespace] = array_map(fn (string $relativePath) => base_path($relativePath), (array) $paths);
        }

        $classmap = [];
        foreach (self::scanPsr4Classes($absolutePsr4) as $fqcn => $absolutePath) {
            // base_path 상대경로로 정규화 (autoload-extensions.php 의 다른 경로와 일관)
            $classmap[$fqcn] = str_replace('\\', '/', substr($absolutePath, strlen(base_path()) + 1));
        }

        ksort($classmap);

        return $classmap;
    }

    /**
     * PSR-4 디렉토리를 재귀 스캔해 FQCN → 절대경로 맵을 만듭니다.
     *
     * 확장 자체 `vendor/`·`node_modules/` 하위는 훑지 않는다 — 번들 플러그인은 PSR-4 가 확장 루트(`./`)도 가리켜
     * 그 아래를 통째로 읽게 되는데, 그곳 파일은 아래 네임스페이스 접두 필터가 어차피 버린다(산출물 동일, 스캔 비용만 절감).
     *
     * @param  array<string, array<int, string>>  $psr4  네임스페이스 → 절대경로 목록
     * @return array<string, string> FQCN → 절대경로 (.php 포함)
     */
    protected static function scanPsr4Classes(array $psr4): array
    {
        $classmap = [];

        foreach ($psr4 as $namespace => $paths) {
            foreach ($paths as $absoluteDir) {
                if (! is_dir($absoluteDir)) {
                    continue;
                }

                $iterator = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
                    new \RecursiveDirectoryIterator($absoluteDir, \RecursiveDirectoryIterator::SKIP_DOTS),
                    fn (\SplFileInfo $entry) => ! ($entry->isDir() && in_array($entry->getFilename(), ['vendor', 'node_modules'], true))
                ));

                foreach ($iterator as $file) {
                    if ($file->getExtension() !== 'php') {
                        continue;
                    }

                    $fqcn = self::extractFqcnFromFile($file->getPathname());
                    if ($fqcn === null) {
                        continue;
                    }

                    // PSR-4 계약상 이 파일의 네임스페이스는 $namespace 로 시작해야 한다.
                    // (다른 네임스페이스 파일은 다른 PSR-4 항목이 담당 — 중복 방지)
                    if (! str_starts_with($fqcn, rtrim($namespace, '\\'))) {
                        continue;
                    }

                    $classmap[$fqcn] = $file->getPathname();
                }
            }
        }

        return $classmap;
    }

    /**
     * PHP 파일에서 FQCN(네임스페이스 + 클래스/인터페이스/트레이트/enum 명)을 추출합니다.
     *
     * 토큰 기반 파싱으로 파일당 최상위 선언 1개의 FQCN 을 반환한다. 선언이 없으면 null.
     *
     * @param  string  $filePath  PHP 파일 절대경로
     * @return string|null FQCN 또는 null
     */
    protected static function extractFqcnFromFile(string $filePath): ?string
    {
        $contents = @file_get_contents($filePath);
        if ($contents === false) {
            return null;
        }

        $tokens = token_get_all($contents);
        $namespace = '';
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (! is_array($token)) {
                continue;
            }

            // 네임스페이스 수집
            if ($token[0] === T_NAMESPACE) {
                $namespace = '';
                for ($j = $i + 1; $j < $count; $j++) {
                    $t = $tokens[$j];
                    if ($t === ';' || $t === '{') {
                        break;
                    }
                    if (is_array($t) && in_array($t[0], [T_STRING, T_NS_SEPARATOR], true)) {
                        $namespace .= $t[1];
                    } elseif (is_array($t) && defined('T_NAME_QUALIFIED') && $t[0] === T_NAME_QUALIFIED) {
                        $namespace .= $t[1];
                    }
                }

                continue;
            }

            // 최상위 선언(class/interface/trait/enum) 감지
            if (in_array($token[0], [T_CLASS, T_INTERFACE, T_TRAIT], true)
                || (defined('T_ENUM') && $token[0] === T_ENUM)) {
                // ::class, new class 등 익명/상수 사용 배제: 다음 유효 토큰이 T_STRING 이어야 함
                for ($j = $i + 1; $j < $count; $j++) {
                    $t = $tokens[$j];
                    if (is_array($t) && $t[0] === T_WHITESPACE) {
                        continue;
                    }
                    if (is_array($t) && $t[0] === T_STRING) {
                        $class = $t[1];

                        return $namespace !== '' ? $namespace.'\\'.$class : $class;
                    }
                    break;
                }
            }
        }

        return null;
    }

    /**
     * 모듈 identifier를 네임스페이스로 변환합니다.
     *
     * 예: 'sirsoft-ecommerce' → 'Modules\Sirsoft\Ecommerce\'
     *
     * @param  string  $identifier  모듈 식별자 (vendor-module 형식)
     * @return string PSR-4 네임스페이스
     */
    public static function moduleIdentifierToNamespace(string $identifier): string
    {
        return self::identifierToNamespace($identifier, 'Modules');
    }

    /**
     * 플러그인 identifier를 네임스페이스로 변환합니다.
     *
     * 예: 'sirsoft-payment' → 'Plugins\Sirsoft\Payment\'
     *
     * @param  string  $identifier  플러그인 식별자 (vendor-plugin 형식)
     * @return string PSR-4 네임스페이스
     */
    public static function pluginIdentifierToNamespace(string $identifier): string
    {
        return self::identifierToNamespace($identifier, 'Plugins');
    }

    /**
     * 확장 identifier를 네임스페이스로 변환합니다.
     *
     * identifier 형식: 'vendor-name' (예: 'sirsoft-ecommerce', 'sirsoft-payment')
     * 변환 결과: '{prefix}\Vendor\Name\' (예: 'Modules\Sirsoft\Ecommerce\')
     *
     * @param  string  $identifier  확장 식별자
     * @param  string  $prefix  네임스페이스 접두어 (Modules 또는 Plugins)
     * @return string PSR-4 네임스페이스
     */
    protected static function identifierToNamespace(string $identifier, string $prefix): string
    {
        // identifier를 '-'로 분리하고 각 부분을 PascalCase로 변환
        // 언더스코어도 단어 구분자로 처리 (예: daum_postcode → DaumPostcode)
        $parts = array_map(
            fn ($part) => str_replace(' ', '', ucwords(str_replace('_', ' ', $part))),
            explode('-', $identifier)
        );

        // 네임스페이스 조합: Prefix\Vendor\Name\
        return $prefix.'\\'.implode('\\', $parts).'\\';
    }

    /**
     * 디렉토리 안의 파일을 이름 순으로 나열합니다 (`glob` 비사용).
     *
     * `glob` 은 일부 하드닝 프로필의 `disable_functions` 목록에 들어간다. 막힌 호스팅에서
     * PHP 8 은 그 함수를 함수 테이블에서 제거하므로 호출이 `Error`(치명)가 되고, `@` 도
     * `?:` 도 그것을 잡지 못한다 — 확장 업그레이드 스텝 발견·레이아웃 확장 로딩이 그
     * 자리에서 죽는다. 이 안이 대상으로 삼는 제약 호스팅이 정확히 그 조합이라 그 경로들은
     * `scandir` 로 나열한다. (`glob` 이 **항상** 막힌다는 뜻은 아니다 — 전역 가드 대상이
     * 아니라는 정적 검사 쪽 판정은 그대로이고, 여기서는 그 판정과 무관하게 값싼 회피를
     * 택했을 뿐이다.)
     *
     * 나열 규칙을 한 곳에 두는 이유: 종전에는 같은 루프가 네 벌이었고 그중 하나만
     * `scandir` 로 옮겨져 있었다 — 옮긴 쪽이 읽히기 **전에** 옮기지 않은 쪽이 죽으므로
     * 그 회피는 도달조차 하지 못했다.
     *
     * `.` 로 시작하는 항목은 배제한다. `glob('*.php')` 가 걸러 주던 에디터 잔해·AppleDouble
     * (`._Foo.php`)이 `require_once` 대상이 되면 정렬상 가장 먼저 로드된다.
     *
     * @param  string  $directory  나열할 디렉토리 절대 경로
     * @param  string  $suffix  파일명 끝 (예: `.php`, `.json`)
     * @param  string  $prefix  파일명 시작 (빈 문자열이면 조건 없음)
     * @return array<int, string> 이름 오름차순 절대 경로 목록
     */
    public static function listDirectoryFiles(string $directory, string $suffix, string $prefix = ''): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        // `scandir` 은 하드닝 프로필의 표준 차단 목록에 있고, PHP 8 은 차단 함수를 함수
        // 테이블에서 지우므로 그 호출은 `Error`(치명)다. 이 두 나열기는 **웹 요청 안에서**
        // 도는 소비처(잔여물 정리 예약 작업 6대상군 · 확장 스캔)가 부르는 공용 지점이라,
        // 여기가 무가드면 그 소비처들이 자기 가드를 갖춰도 이 자리에서 함께 죽는다 —
        // 실제로 프루너는 자기 안을 전부 대칭으로 갖춰 놓고 이 전이 지점을 타고 있었다.
        // 나열할 수 없으면 「없음」이 아니라 **빈 목록**이며,
        // 그 판정은 형제 가드(`StorageLeftoverPruneService`)와 같은 방향이다.
        if (! ExecutionEnvironment::hasFunction('scandir')) {
            return [];
        }

        $files = [];

        foreach (scandir($directory) ?: [] as $entry) {
            if (str_starts_with($entry, '.')) {
                continue;
            }

            if ($prefix !== '' && ! str_starts_with($entry, $prefix)) {
                continue;
            }

            if (! str_ends_with($entry, $suffix)) {
                continue;
            }

            $candidate = $directory.DIRECTORY_SEPARATOR.$entry;

            if (is_file($candidate)) {
                $files[] = $candidate;
            }
        }

        sort($files);

        return $files;
    }

    /**
     * 디렉토리 하위의 **디렉토리** 이름을 오름차순으로 나열합니다.
     *
     * 형제 `listDirectoryFiles()` 의 디렉토리 판본이다 — `glob('*', GLOB_ONLYDIR)` 를
     * 쓰던 자리를 같은 이유로 대체한다. 나열 수단을 한 곳에 두면, 그 회피가 필요한
     * 호스팅에서 「옮긴 지점보다 **먼저** 실행되는 옮기지 않은 지점」이 생기지 않는다.
     *
     * `.` 로 시작하는 항목은 배제한다(`.` `..` 및 에디터·VCS 잔해).
     *
     * @param  string  $directory  나열할 디렉토리 절대 경로
     * @param  string  $prefix  디렉토리명 시작 (빈 문자열이면 조건 없음)
     * @return array<int, string> 이름 오름차순 절대 경로 목록
     */
    public static function listDirectories(string $directory, string $prefix = ''): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        // `scandir` 은 하드닝 프로필의 표준 차단 목록에 있고, PHP 8 은 차단 함수를 함수
        // 테이블에서 지우므로 그 호출은 `Error`(치명)다. 이 두 나열기는 **웹 요청 안에서**
        // 도는 소비처(잔여물 정리 예약 작업 6대상군 · 확장 스캔)가 부르는 공용 지점이라,
        // 여기가 무가드면 그 소비처들이 자기 가드를 갖춰도 이 자리에서 함께 죽는다 —
        // 실제로 프루너는 자기 안을 전부 대칭으로 갖춰 놓고 이 전이 지점을 타고 있었다.
        // 나열할 수 없으면 「없음」이 아니라 **빈 목록**이며,
        // 그 판정은 형제 가드(`StorageLeftoverPruneService`)와 같은 방향이다.
        if (! ExecutionEnvironment::hasFunction('scandir')) {
            return [];
        }

        $directories = [];

        foreach (scandir($directory) ?: [] as $entry) {
            if (str_starts_with($entry, '.')) {
                continue;
            }

            if ($prefix !== '' && ! str_starts_with($entry, $prefix)) {
                continue;
            }

            $candidate = $directory.DIRECTORY_SEPARATOR.$entry;

            if (is_dir($candidate)) {
                $directories[] = $candidate;
            }
        }

        sort($directories);

        return $directories;
    }

    /**
     * 디렉토리명(vendor-name)을 네임스페이스(Vendor\Name)로 변환합니다.
     *
     * 하이픈('-')은 네임스페이스 구분자('\')로, 언더스코어('_')는 PascalCase 단어 경계로 처리됩니다.
     * 예: 'sirsoft-daum_postcode' → 'Sirsoft\DaumPostcode'
     *
     * @param  string  $directoryName  디렉토리명 (예: sirsoft-ecommerce, sirsoft-daum_postcode)
     * @return string 네임스페이스 (예: Sirsoft\Ecommerce, Sirsoft\DaumPostcode)
     */
    public static function directoryToNamespace(string $directoryName): string
    {
        $parts = explode('-', $directoryName);

        $namespace = array_map(function ($part) {
            return str_replace(' ', '', ucwords(str_replace('_', ' ', $part)));
        }, $parts);

        return implode('\\', $namespace);
    }

    /**
     * 오토로드 classmap 의 진입 파일(module.php·plugin.php)이 선언하는 클래스가 이미 메모리에 있는지 확인합니다.
     *
     * ZIP·GitHub 설치는 "이미 설치됐는가" 를 확인하며 `_bundled` 사본의 진입 파일로 진짜 클래스명을 선언하고,
     * 설치 뒤 런타임 오토로드 재등록이 활성 사본의 진입 파일을 다시 읽는다. 두 파일은 경로가 달라
     * `require_once` 가 막지 못하므로, 매니저의 로드({@see ModuleManager::loadModules()})와 같이 클래스 존재로 거른다.
     * 진입 파일이 아닌 경로는 판정하지 않는다(false).
     *
     * @param  string  $relativePath  base_path 기준 진입 파일 경로 (예: modules/sirsoft-board/module.php)
     * @return bool 진입 클래스가 이미 선언돼 있으면 true
     */
    public static function isEntryClassDeclared(string $relativePath): bool
    {
        $normalized = str_replace('\\', '/', $relativePath);

        if (! preg_match('#(?:^|/)([^/]+)/(module|plugin)\.php$#', $normalized, $matches)) {
            return false;
        }

        $class = $matches[2] === 'module'
            ? 'Modules\\'.self::directoryToNamespace($matches[1]).'\\Module'
            : 'Plugins\\'.self::directoryToNamespace($matches[1]).'\\Plugin';

        return class_exists($class, false);
    }

    /**
     * FQCN 으로부터 등록된 확장(모듈/플러그인) 식별자를 추론합니다.
     *
     * `directoryToNamespace()` 의 역변환. PSR-4 prefix `Modules\` / `Plugins\` 의
     * Vendor\Name 두 세그먼트를 kebab-case 식별자로 환원합니다.
     *
     * 예시:
     *   - 'Modules\Sirsoft\Ecommerce\Models\Order' → 'sirsoft-ecommerce'
     *   - 'Plugins\Sirsoft\Payment\Services\PaymentService' → 'sirsoft-payment'
     *   - 'Modules\Sirsoft\DaumPostcode\Models\Address' → 'sirsoft-daum_postcode'
     *   - 'App\Models\User' → null (코어)
     *
     * 등록 여부는 검증하지 않습니다 — 호출 측이 lang 파일 존재 여부로 fallback 처리합니다.
     *
     * @param  string  $fqcn  클래스 FQCN
     * @return string|null 모듈/플러그인 identifier, 코어/미해석 시 null
     */
    public static function resolveExtensionByFqcn(string $fqcn): ?string
    {
        static $cache = [];

        $key = ltrim($fqcn, '\\');
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        $cache[$key] = self::doResolveExtensionByFqcn($key);

        return $cache[$key];
    }

    /**
     * resolveExtensionByFqcn 의 캐시되지 않은 본 구현.
     *
     * @param  string  $fqcn  ltrim 된 FQCN
     * @return string|null 식별자 또는 null
     */
    protected static function doResolveExtensionByFqcn(string $fqcn): ?string
    {
        if ($fqcn === '') {
            return null;
        }

        if (str_starts_with($fqcn, 'Modules\\')) {
            return self::namespaceTailToIdentifier(substr($fqcn, strlen('Modules\\')));
        }

        if (str_starts_with($fqcn, 'Plugins\\')) {
            return self::namespaceTailToIdentifier(substr($fqcn, strlen('Plugins\\')));
        }

        return null;
    }

    /**
     * `Vendor\Name\...` 꼬리에서 `vendor-name` 식별자를 추출합니다.
     *
     * @param  string  $tail  접두 (Modules\ / Plugins\) 제거 후의 FQCN 꼬리
     * @return string|null 식별자 또는 null
     */
    protected static function namespaceTailToIdentifier(string $tail): ?string
    {
        $parts = explode('\\', $tail);
        if (count($parts) < 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        return self::pascalToKebabSegment($parts[0]).'-'.self::pascalToKebabSegment($parts[1]);
    }

    /**
     * 단일 PascalCase 세그먼트를 snake_case (단어 경계 `_` 사용) 로 변환합니다.
     *
     * `directoryToNamespace()` 의 역연산:
     *   - 'Ecommerce' → 'ecommerce'
     *   - 'DaumPostcode' → 'daum_postcode'
     *
     * @param  string  $pascal  PascalCase 단일 세그먼트
     * @return string snake_case 단일 세그먼트
     */
    protected static function pascalToKebabSegment(string $pascal): string
    {
        return strtolower((string) preg_replace('/(?<!^)([A-Z])/', '_$1', $pascal));
    }

    /**
     * 확장 식별자의 형식을 검증합니다.
     *
     * ValidExtensionIdentifier Rule을 직접 호출하여 검증하고,
     * 실패 시 InvalidArgumentException을 throw합니다.
     *
     * @param  string  $identifier  확장 식별자
     * @return void 반환값 없음
     *
     * @throws \InvalidArgumentException 식별자 형식이 올바르지 않을 때
     */
    public static function validateIdentifierFormat(string $identifier): void
    {
        $failed = false;
        $message = '';

        (new ValidExtensionIdentifier)->validate(
            'identifier',
            $identifier,
            function ($msg) use (&$failed, &$message) {
                $failed = true;
                $message = $msg;
            }
        );

        if ($failed) {
            throw new \InvalidArgumentException($message);
        }
    }

    /**
     * 확장(모듈/플러그인)의 composer.json에서 PSR-4 매핑을 읽어 동적으로 오토로드를 등록합니다.
     *
     * 설치 시점에는 autoload-extensions.php가 아직 갱신되지 않으므로,
     * 시더 실행 전에 해당 확장의 네임스페이스를 Composer ClassLoader에 등록해야 합니다.
     *
     * 같은 매핑을 보조 로더에도 둔다. Composer ClassLoader 는 한 번 찾지 못한 클래스를 기억해 두고(이후
     * `addPsr4()` 로 매핑을 더해도 그 클래스는 다시 찾지 않는다), 설치 전부터 활성 디렉토리가 있던 확장은
     * 부팅 등록기(`ModuleServiceProvider::providerClassesIn()`)가 매핑 없이 프로바이더
     * 클래스를 한 번 찾아본다. 앞 설치가 남긴 폴더 위에 다시 설치하면 그 「없음」 기억 때문에 프로바이더를
     * 선등록하지 못해 시더가 저장소 인터페이스를 해석하지 못했다. 보조 로더는 Composer 로더가 놓친 클래스만
     * 받으므로 정상 경로의 해석 순서는 바뀌지 않는다.
     *
     * @param  string  $type  확장 타입 ('modules' 또는 'plugins')
     * @param  string  $dirName  확장 디렉토리명 (예: 'sirsoft-ecommerce')
     * @return void 반환값 없음
     */
    public static function registerExtensionAutoloadPaths(string $type, string $dirName): void
    {
        $composerFile = base_path("{$type}/{$dirName}/composer.json");

        if (! file_exists($composerFile)) {
            return;
        }

        $composerJson = json_decode(file_get_contents($composerFile), true);

        if (empty($composerJson['autoload']['psr-4'])) {
            return;
        }

        $loader = require base_path('vendor/autoload.php');

        foreach ($composerJson['autoload']['psr-4'] as $namespace => $path) {
            $paths = is_array($path) ? $path : [$path];

            foreach ($paths as $p) {
                $absolutePath = base_path("{$type}/{$dirName}/{$p}");
                if (is_dir($absolutePath)) {
                    $loader->addPsr4($namespace, $absolutePath);
                    self::rememberLateRegisteredPsr4((string) $namespace, $absolutePath);
                }
            }
        }

        // PSR-4 만으로는 같은 프로세스의 앞선 실패 조회(설치 전 확인·고아 폴더 부팅 등)가 남긴 음성 캐시를 풀지 못한다 (공개 #159)
        self::registerExtensionClassmapAt(base_path("{$type}/{$dirName}"), $loader);
    }

    /**
     * 늦게 등록한 PSR-4 매핑을 보조 로더에 기록합니다 (보조 로더는 프로세스당 한 번 등록).
     *
     * @param  string  $namespace  네임스페이스 접두사
     * @param  string  $absolutePath  디렉터리 절대 경로
     * @return void 반환값 없음
     */
    private static function rememberLateRegisteredPsr4(string $namespace, string $absolutePath): void
    {
        $prefix = rtrim($namespace, '\\').'\\';
        $directory = rtrim($absolutePath, '/\\');

        if (self::$lateRegisteredPsr4 === []) {
            spl_autoload_register([self::class, 'loadLateRegisteredExtensionClass']);
        }

        if (! in_array($directory, self::$lateRegisteredPsr4[$prefix] ?? [], true)) {
            self::$lateRegisteredPsr4[$prefix][] = $directory;
        }

        // 긴 접두사부터 본다 — `…\Database\Seeders\` 가 `…\` 보다 먼저 맞아야 Composer 와 같은 파일을 고른다
        uksort(self::$lateRegisteredPsr4, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
    }

    /**
     * 진입 파일을 실은 정의의 지문을 기록합니다 — 싣기 전 지문과 실은 뒤 지문이 다르면 `?`(알 수 없음).
     *
     * @param  string  $absolutePath  진입 파일 절대 경로
     * @param  string|null  $hashBeforeLoad  싣기 전 지문
     * @return void 반환값 없음
     */
    public static function rememberEntryFileLoad(string $absolutePath, ?string $hashBeforeLoad): void
    {
        $after = @md5_file($absolutePath);
        if (! is_string($after)) {
            return;
        }

        self::$entryFileLoadHashes[self::normalizeEntryPath($absolutePath)] = ($hashBeforeLoad === $after) ? $after : '?';
    }

    /**
     * 부팅 오토로드가 그 진입 파일을 실을 때의 정의 지문을 돌려줍니다 (기록이 없으면 null, 알 수 없으면 `?`).
     *
     * @param  string  $absolutePath  진입 파일 절대 경로
     * @return string|null 지문
     */
    public static function entryFileLoadHash(string $absolutePath): ?string
    {
        return self::$entryFileLoadHashes[self::normalizeEntryPath($absolutePath)] ?? null;
    }

    /**
     * 진입 파일 경로를 비교용으로 정규화합니다.
     *
     * @param  string  $path  경로
     * @return string 정규화한 경로
     */
    private static function normalizeEntryPath(string $path): string
    {
        return strtolower(str_replace('\\', '/', $path));
    }

    /**
     * Composer 로더가 찾지 못한 확장 클래스를 늦게 등록한 PSR-4 매핑으로 읽습니다 (보조 로더).
     *
     * @internal `spl_autoload_register()` 가 부르는 콜백이라 공개한다 — 확장 코드가 직접 부르지 않는다.
     *
     * @param  string  $class  클래스 전체 이름
     * @return void 반환값 없음
     */
    public static function loadLateRegisteredExtensionClass(string $class): void
    {
        foreach (self::$lateRegisteredPsr4 as $prefix => $directories) {
            if (! str_starts_with($class, $prefix)) {
                continue;
            }

            $relative = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix))).'.php';
            foreach ($directories as $directory) {
                $file = $directory.DIRECTORY_SEPARATOR.$relative;
                if (is_file($file)) {
                    require_once $file;

                    return;
                }
            }
        }
    }

    /**
     * 오토로드 캐시에 없는 활성 확장이면 진입 파일을 읽기 전에 그 확장 하나의 PSR-4·소스 classmap 을 등록합니다.
     *
     * 부팅의 확장 로드는 활성 디렉토리 진입 파일을 모두 읽는다. 설치된 확장은 진입점이 캐시로 먼저 등록하지만, 캐시에 없는
     * 폴더(설치가 끊겨 DB 행만 지워진 사본·손으로 복사한 사본)는 등록되지 않아, 진입 클래스가 자기 PSR-4 클래스를 상속하면
     * 부팅이 「Class not found」 로 죽고 복구 명령(`{type}:install {id} --force`)조차 실행되지 않았다(공개 #159). 캐시 지문에
     * 있거나 composer.json 의 PSR-4 접두가 모두 등록된 확장은 아무것도 하지 않는다(설치된 확장의 부팅 비용 없음).
     *
     * @param  string  $absoluteExtensionDir  확장 활성 디렉토리 절대경로
     * @param  string  $fingerprintKey  오토로드 캐시 지문 키 (`plugins:{id}`·`modules:{id}`)
     * @return void 반환값 없음
     */
    public static function registerAutoloadIfMissing(string $absoluteExtensionDir, string $fingerprintKey): void
    {
        if (isset(self::$registeredAutoloadState['fingerprint'][$fingerprintKey])) {
            return;
        }

        $composerFile = $absoluteExtensionDir.'/composer.json';
        if (! file_exists($composerFile)) {
            return;
        }

        $psr4 = json_decode((string) file_get_contents($composerFile), true)['autoload']['psr-4'] ?? [];
        if (! is_array($psr4) || $psr4 === []) {
            return;
        }

        $loader = self::coreClassLoader();
        if ($loader === null) {
            return;
        }

        $registered = $loader->getPrefixesPsr4();
        if (array_diff_key($psr4, $registered) === []) {
            return;
        }

        foreach ($psr4 as $namespace => $paths) {
            foreach ((array) $paths as $path) {
                $absolutePath = $absoluteExtensionDir.'/'.$path;
                if (is_dir($absolutePath)) {
                    $loader->addPsr4($namespace, $absolutePath);
                }
            }
        }

        self::registerExtensionClassmapAt($absoluteExtensionDir, $loader);
    }

    /**
     * 확장 하나의 소스 classmap(FQCN → 절대경로)을 Composer 로더에 등록합니다.
     *
     * Composer `ClassLoader::findFile()` 은 classMap → missingClasses(음성 캐시) → PSR-4 순으로 본다. 같은 프로세스에서
     * 그 확장의 클래스를 먼저 못 찾은 적이 있으면 `addPsr4()` 를 해도 음성 캐시에 막혀 「Class not found」 가 나지만,
     * classMap 은 음성 캐시보다 먼저 보므로 여기서 등록한 클래스는 찾는다. 클래스 로딩은 여전히 지연(lazy)이다.
     *
     * @param  string  $absoluteExtensionDir  확장 디렉토리 절대경로 (composer.json 이 있는 곳)
     * @param  ClassLoader  $loader  등록할 Composer 로더
     * @return void 반환값 없음
     */
    public static function registerExtensionClassmapAt(string $absoluteExtensionDir, ClassLoader $loader): void
    {
        $composerFile = $absoluteExtensionDir.'/composer.json';
        if (! file_exists($composerFile)) {
            return;
        }

        $psr4 = json_decode((string) file_get_contents($composerFile), true)['autoload']['psr-4'] ?? [];
        if (! is_array($psr4) || $psr4 === []) {
            return;
        }

        $absolutePsr4 = [];
        foreach ($psr4 as $namespace => $paths) {
            $absolutePsr4[$namespace] = array_map(fn (string $p) => $absoluteExtensionDir.'/'.$p, (array) $paths);
        }

        $classmap = self::scanPsr4Classes($absolutePsr4);
        if ($classmap !== []) {
            $loader->addClassMap($classmap);
        }
    }

    /**
     * 확장의 composer.json에 외부 패키지 의존성이 있는지 확인합니다.
     *
     * php, ext-* 확장을 제외한 외부 패키지만 확인합니다.
     *
     * @param  string  $type  확장 타입 ('modules' 또는 'plugins')
     * @param  string  $dirName  확장 디렉토리명 (예: 'sirsoft-ecommerce')
     * @return bool 외부 패키지 의존성 존재 여부
     */
    public function hasComposerDependencies(string $type, string $dirName): bool
    {
        return ! empty($this->getComposerDependencies($type, $dirName));
    }

    /**
     * 지정 경로의 composer.json에 외부 패키지 의존성이 있는지 확인합니다.
     *
     * php, ext-* 확장을 제외한 외부 패키지만 확인합니다.
     *
     * @param  string  $path  composer.json이 있는 디렉토리 경로
     * @return bool 외부 패키지 의존성 존재 여부
     */
    public function hasComposerDependenciesAt(string $path): bool
    {
        return ! empty($this->getComposerDependenciesAt($path));
    }

    /**
     * 확장의 composer.json에서 외부 패키지 의존성 목록을 반환합니다.
     *
     * php, ext-* 확장을 제외한 외부 패키지만 반환합니다.
     *
     * @param  string  $type  확장 타입 ('modules' 또는 'plugins')
     * @param  string  $dirName  확장 디렉토리명 (예: 'sirsoft-ecommerce')
     * @return array 패키지 의존성 목록 ['vendor/package' => 'version', ...]
     */
    public function getComposerDependencies(string $type, string $dirName): array
    {
        $composerFile = base_path("{$type}/{$dirName}/composer.json");

        if (! file_exists($composerFile)) {
            return [];
        }

        $composerJson = json_decode(file_get_contents($composerFile), true);
        $require = $composerJson['require'] ?? [];

        // php, ext-* 제외
        return array_filter($require, function (string $package) {
            return $package !== 'php' && ! str_starts_with($package, 'ext-');
        }, ARRAY_FILTER_USE_KEY);
    }

    /**
     * 지정 경로의 composer.json에서 외부 패키지 의존성 목록을 반환합니다.
     *
     * php, ext-* 확장을 제외한 외부 패키지만 반환합니다.
     *
     * @param  string  $path  composer.json이 있는 디렉토리 경로
     * @return array 패키지 의존성 목록 ['vendor/package' => 'version', ...]
     */
    public function getComposerDependenciesAt(string $path): array
    {
        $composerFile = $path.DIRECTORY_SEPARATOR.'composer.json';

        if (! file_exists($composerFile)) {
            return [];
        }

        $composerJson = json_decode(file_get_contents($composerFile), true);
        $require = $composerJson['require'] ?? [];

        // php, ext-* 제외
        return array_filter($require, function (string $package) {
            return $package !== 'php' && ! str_starts_with($package, 'ext-');
        }, ARRAY_FILTER_USE_KEY);
    }

    /**
     * 확장이 composer.json 에 선언한 PHP 확장 요구를 반환합니다.
     *
     * @param  string  $type  확장 타입 ('modules' 또는 'plugins')
     * @param  string  $dirName  확장 디렉토리명 (예: 'sirsoft-pay_nhnkcp')
     * @return array{required: list<string>, suggested: array<string, string>} 필수 확장 이름 / 권장 확장 이름 => 사유
     */
    public function getPhpExtensionRequirements(string $type, string $dirName): array
    {
        return $this->getPhpExtensionRequirementsAt(base_path("{$type}/{$dirName}"));
    }

    /**
     * 지정 경로의 composer.json 에 선언된 PHP 확장 요구를 반환합니다.
     *
     * `require.ext-*` 는 필수(설치·활성화 차단), `suggest.ext-*` 는 권장(경고만)이다. 이름은 `ext-` 를 떼고
     * 소문자로 정규화한다. `getComposerDependencies[At]()` 가 `ext-*` 를 버리는 것과는 목적이 다르다 — 그쪽은
     * 「composer install 을 돌릴지」만 정한다.
     *
     * @param  string  $path  composer.json이 있는 디렉토리 경로 (활성·스테이징·_bundled 어느 것이든)
     * @return array{required: list<string>, suggested: array<string, string>} 필수 확장 이름 / 권장 확장 이름 => 사유
     */
    public function getPhpExtensionRequirementsAt(string $path): array
    {
        $result = ['required' => [], 'suggested' => []];
        $composerFile = $path.DIRECTORY_SEPARATOR.'composer.json';

        if (! is_file($composerFile)) {
            return $result;
        }

        $composerJson = json_decode((string) file_get_contents($composerFile), true);
        if (! is_array($composerJson)) {
            return $result;
        }

        foreach (array_keys(is_array($composerJson['require'] ?? null) ? $composerJson['require'] : []) as $package) {
            if (str_starts_with((string) $package, 'ext-')) {
                $result['required'][] = strtolower(substr((string) $package, 4));
            }
        }

        foreach (is_array($composerJson['suggest'] ?? null) ? $composerJson['suggest'] : [] as $package => $reason) {
            if (str_starts_with((string) $package, 'ext-')) {
                $result['suggested'][strtolower(substr((string) $package, 4))] = is_string($reason) ? $reason : '';
            }
        }

        return $result;
    }

    /**
     * 지정 경로 확장의 PHP 확장 요구와 미충족 목록을 함께 반환합니다.
     *
     * 로드 여부는 컨테이너의 {@see PhpExtensionProbe} 로 판정한다(테스트가 부재를 주입).
     *
     * @param  string  $path  composer.json이 있는 디렉토리 경로
     * @return array{required: list<string>, suggested: array<string, string>, missing_required: list<string>, missing_suggested: list<string>} 선언과 미충족 목록
     */
    public function checkPhpExtensionRequirementsAt(string $path): array
    {
        $declared = $this->getPhpExtensionRequirementsAt($path);
        $probe = app(PhpExtensionProbe::class);

        return $declared + [
            'missing_required' => $probe->missing($declared['required']),
            'missing_suggested' => $probe->missing(array_keys($declared['suggested'])),
        ];
    }

    /**
     * 확장이 필수로 선언한 PHP 확장이 서버에 없으면 막습니다. (설치·활성화 게이트)
     *
     * @param  string  $extensionType  확장 타입 (module|plugin)
     * @param  string  $identifier  확장 식별자
     * @param  string  $path  composer.json 이 있는 확장 디렉토리
     * @param  string|array<string, string>|Closure(): (string|array<string, string>)  $name  사람이 읽는 확장 이름 (매니페스트 name — 다국어 배열이면 현재 로케일, 비우면 식별자). 클로저면 미충족일 때만 호출한다
     * @return void 반환값 없음
     *
     * @throws PhpExtensionRequirementException 필수 PHP 확장이 없을 때
     */
    public function assertPhpExtensionRequirements(string $extensionType, string $identifier, string $path, string|array|Closure $name = ''): void
    {
        $missing = $this->checkPhpExtensionRequirementsAt($path)['missing_required'];

        if ($missing !== []) {
            $name = $name instanceof Closure ? $name() : $name;
            $label = is_array($name) ? (string) ($name[app()->getLocale()] ?? reset($name) ?: '') : $name;

            throw new PhpExtensionRequirementException($extensionType, $identifier, $missing, $label);
        }
    }

    /**
     * 확장이 필수로 선언한 PHP 확장이 서버에 없으면 경고만 남깁니다. (업데이트·강제 활성화·코어 업데이트 중 활성화)
     *
     * 생명주기 경고(`php_extension_missing`)와 로그에 남기고 작업은 계속한다 — 업데이트를 막으면 보안 수정까지
     * 못 받게 되므로 차단하지 않는다(공개 #151 D3). 권장(suggest) 미충족은 관리자 배지로만 알린다.
     *
     * @param  string  $extensionType  확장 타입 (module|plugin)
     * @param  string  $identifier  확장 식별자
     * @param  string  $path  composer.json 이 있는 확장 디렉토리 (업데이트는 스테이징 경로)
     * @return list<string> 서버에 없는 필수 PHP 확장 이름
     */
    public function warnPhpExtensionRequirements(string $extensionType, string $identifier, string $path): array
    {
        $missing = $this->checkPhpExtensionRequirementsAt($path)['missing_required'];

        if ($missing !== []) {
            Log::warning('확장이 요구하는 PHP 확장이 서버에 없습니다', [
                'type' => $extensionType,
                'identifier' => $identifier,
                'missing' => $missing,
            ]);
            LifecycleWarnings::current()->add(
                'php_extension_missing',
                $identifier,
                __('extensions.warnings.php_extension_missing', ['extensions' => implode(', ', $missing)]),
            );
        }

        return $missing;
    }

    /**
     * 스테이징과 활성 디렉토리의 composer.json/composer.lock이 동일한지 확인합니다.
     *
     * 두 파일이 모두 동일하면 composer install을 스킵할 수 있습니다.
     * 활성 디렉토리 미존재, vendor/ 미존재 시 false를 반환합니다.
     *
     * @param  string  $stagingPath  스테이징(신규) 디렉토리
     * @param  string  $activePath  활성(현재) 디렉토리
     * @return bool 두 파일이 모두 동일하면 true
     */
    public function isComposerUnchanged(string $stagingPath, string $activePath): bool
    {
        // 활성 디렉토리 또는 vendor/ 미존재 → 반드시 설치 필요
        if (! is_dir($activePath) || ! is_dir($activePath.DIRECTORY_SEPARATOR.'vendor')) {
            return false;
        }

        $stagingJson = $stagingPath.DIRECTORY_SEPARATOR.'composer.json';
        $activeJson = $activePath.DIRECTORY_SEPARATOR.'composer.json';

        // composer.json이 한쪽이라도 없으면 변경된 것으로 간주
        if (! file_exists($stagingJson) || ! file_exists($activeJson)) {
            return false;
        }

        // composer.json 비교
        if (md5_file($stagingJson) !== md5_file($activeJson)) {
            Log::info('composer.json 변경 감지', [
                'staging' => $stagingPath,
                'active' => $activePath,
            ]);

            return false;
        }

        // composer.lock 비교
        $stagingLock = $stagingPath.DIRECTORY_SEPARATOR.'composer.lock';
        $activeLock = $activePath.DIRECTORY_SEPARATOR.'composer.lock';
        $stagingLockExists = file_exists($stagingLock);
        $activeLockExists = file_exists($activeLock);

        // 한쪽만 존재하면 변경된 것으로 간주
        if ($stagingLockExists !== $activeLockExists) {
            Log::info('composer.lock 존재 여부 불일치', [
                'staging_exists' => $stagingLockExists,
                'active_exists' => $activeLockExists,
            ]);

            return false;
        }

        // 둘 다 존재하면 내용 비교
        if ($stagingLockExists && $activeLockExists) {
            if (md5_file($stagingLock) !== md5_file($activeLock)) {
                Log::info('composer.lock 변경 감지', [
                    'staging' => $stagingPath,
                    'active' => $activePath,
                ]);

                return false;
            }
        }

        Log::info('composer 의존성 변경 없음 — 스킵 가능', [
            'staging' => $stagingPath,
            'active' => $activePath,
        ]);

        return true;
    }

    /**
     * 확장의 composer install을 실행합니다.
     *
     * @param  string  $type  확장 타입 ('modules' 또는 'plugins')
     * @param  string  $dirName  확장 디렉토리명 (예: 'sirsoft-ecommerce')
     * @param  bool  $noDev  dev 의존성 제외 여부
     * @param  Command|null  $command  Artisan 커맨드 인스턴스 (출력용)
     * @return bool 성공 여부
     */
    public function runComposerInstall(string $type, string $dirName, bool $noDev = true, ?Command $command = null): bool
    {
        $extensionPath = base_path("{$type}/{$dirName}");

        return $this->runComposerInstallAt($extensionPath, $noDev, $command);
    }

    /**
     * 지정된 경로에서 composer install을 실행합니다.
     *
     * 확장 활성 디렉토리뿐 아니라, _pending 스테이징 경로 등
     * 임의의 경로에서도 composer install을 실행할 수 있습니다.
     *
     * @param  string  $extensionPath  composer.json이 있는 디렉토리 경로
     * @param  bool  $noDev  dev 의존성 제외 여부
     * @param  Command|null  $command  Artisan 커맨드 인스턴스 (출력용)
     * @return bool 성공 여부
     */
    public function runComposerInstallAt(string $extensionPath, bool $noDev = true, ?Command $command = null): bool
    {
        $composerFile = $extensionPath.'/composer.json';

        if (! file_exists($composerFile)) {
            return false;
        }

        try {
            $composerBinary = $this->findComposerBinary();
        } catch (\RuntimeException $e) {
            Log::error('Composer 바이너리를 찾을 수 없습니다', ['error' => $e->getMessage()]);
            $command?->error('❌ '.$e->getMessage());

            return false;
        }

        // Composer 실행 명령어 구성
        $phpBinary = PhpBinaryResolver::resolve();
        if (str_contains($composerBinary, ' ')) {
            // 공백 포함 = 전체 실행 명령어 (예: "/usr/local/php84/bin/php /home/user/g7/composer.phar")
            $commandArgs = array_merge(explode(' ', $composerBinary), ['install', '--no-interaction', '--optimize-autoloader']);
        } elseif (str_ends_with($composerBinary, '.phar')) {
            $commandArgs = [$phpBinary, $composerBinary, 'install', '--no-interaction', '--optimize-autoloader'];
        } else {
            $commandArgs = [$composerBinary, 'install', '--no-interaction', '--optimize-autoloader'];
        }

        if ($noDev) {
            $commandArgs[] = '--no-dev';
        }

        // Windows 환경에서는 cmd /c 사용
        if (PHP_OS_FAMILY === 'Windows') {
            $commandArgs = array_merge(['cmd', '/c'], $commandArgs);
        }

        $process = new Process($commandArgs);
        $process->setWorkingDirectory($extensionPath);
        $process->setTimeout(300); // 5분 타임아웃

        // 인스톨러(install-worker.php)와 동일한 환경변수 구성
        // 웹 서버 환경에서는 COMPOSER_HOME, TEMP 등이 없거나 쓰기 불가능할 수 있음
        // `getenv` 도 호스팅이 막는 목록에 흔히 들어간다. 여기까지 왔다면 스폰은 가능한
        // 환경이지만 두 함수의 차단 여부는 독립이므로(목록은 함수 단위다) 따로 판정한다 —
        // 막힌 채로 부르면 이 요청이 `Error` 로 끝나고, 그 자리는 확장 설치의 마지막 단계다.
        $env = [];
        $canReadEnv = ExecutionEnvironment::hasFunction('getenv');
        foreach (['PATH', 'SystemRoot', 'TEMP', 'TMP', 'APPDATA', 'LOCALAPPDATA', 'USERPROFILE'] as $key) {
            $value = $canReadEnv ? getenv($key) : ($_SERVER[$key] ?? $_ENV[$key] ?? false);
            if ($value !== false) {
                $env[$key] = $value;
            }
        }

        // Composer 관련 환경변수 — 홈 자리는 코어 업데이트 경로(EnvironmentDetector::buildComposerEnv)와 같은 곳에서 정한다
        $composerHome = EnvironmentDetector::fallbackComposerHome();
        $env['COMPOSER_HOME'] = $composerHome;
        $env['HOME'] = $composerHome;

        // root/super user 환경 + 비대화형 컨텍스트에서 composer interactive 경고로 인한
        // 비정상 종료를 차단 (Synology DSM 등 PHP-FPM root 실행 환경 대응)
        $env['COMPOSER_ALLOW_SUPERUSER'] = '1';
        $env['COMPOSER_NO_INTERACTION'] = '1';

        // Windows: TEMP 디렉토리가 없거나 쓰기 불가능하면 storage/temp 사용
        if (PHP_OS_FAMILY === 'Windows') {
            if (! isset($env['TEMP']) || ! is_dir($env['TEMP']) || ! is_writable($env['TEMP'])) {
                $tempDir = storage_path(self::COMPOSER_FALLBACK_TEMP_DIR);
                if (! is_dir($tempDir)) {
                    @mkdir($tempDir, 0755, true);
                }
                $env['TEMP'] = $tempDir;
                $env['TMP'] = $tempDir;
            }
        }

        $process->setEnv($env);

        $process->run(function ($outputType, $buffer) use ($command) {
            if ($command) {
                $command->getOutput()->write($buffer);
            }
        });

        if ($process->isSuccessful()) {
            Log::info('확장 Composer 의존성 설치 완료', [
                'path' => $extensionPath,
            ]);

            return true;
        }

        Log::warning('확장 Composer 의존성 설치 실패', [
            'path' => $extensionPath,
            'exit_code' => $process->getExitCode(),
            'error' => $process->getErrorOutput(),
        ]);

        return false;
    }

    /**
     * Composer 바이너리 경로를 감지합니다.
     *
     * 감지 순서:
     * 1. 환경변수 COMPOSER_BINARY
     * 2. PATH의 composer
     * 3. 루트 디렉토리의 composer.phar
     *
     * @return string Composer 바이너리 경로
     *
     * @throws \RuntimeException Composer를 찾을 수 없는 경우
     */
    private function findComposerBinary(): string
    {
        // 1. config('process.composer_binary') 우선 확인
        $configBinary = config('process.composer_binary');
        if ($configBinary) {
            // 공백 포함 = 전체 실행 명령어 → file_exists 체크 불필요
            if (str_contains($configBinary, ' ') || file_exists($configBinary)) {
                return $configBinary;
            }
        }

        // 2. PATH에서 composer 검색.
        //
        // 탐색 자체가 서브프로세스를 띄우므로 스폰 가용성을 먼저 판정한다. Symfony Process 는
        // `proc_open` 부재 시 `LogicException` 을 던지고, 그것은 `RuntimeException` 이 아니라
        // 호출부(runComposerInstallAt)의 catch 를 **통과해 나간다** — 그러면 확장 설치가
        // 「의존성을 못 깔았다」가 아니라 정체불명의 예외로 중단된다. 판정은
        // ExecutionEnvironment 가 SSoT (function_exists + disable_functions 를 함께 본다).
        if ($this->canSpawnProcess()) {
            $whichCommand = PHP_OS_FAMILY === 'Windows' ? ['where', 'composer'] : ['which', 'composer'];
            $process = new Process($whichCommand);
            $process->run();

            if ($process->isSuccessful()) {
                $path = trim(explode("\n", trim($process->getOutput()))[0]);
                if (! empty($path)) {
                    return $path;
                }
            }
        }

        // 3. 루트 디렉토리의 composer.phar
        $pharPath = base_path('composer.phar');
        if (file_exists($pharPath)) {
            return $pharPath;
        }

        throw new \RuntimeException(__('exceptions.vendor.composer_binary_not_found'));
    }

    /**
     * 이 환경에서 서브프로세스를 띄울 수 있는지 판정합니다.
     *
     * 테스트가 「스폰 불가 호스팅」을 재현하기 위한 이음매다 — `disable_functions` 는
     * PHP_INI_SYSTEM 이라 런타임에 바꿀 수 없으므로, 그 환경을 단위 테스트로 잠그려면
     * 판정을 덮어쓸 수 있는 지점이 필요하다.
     *
     * @return bool 서브프로세스 스폰 가능 여부
     */
    protected function canSpawnProcess(): bool
    {
        return ExecutionEnvironment::hasFunction('proc_open');
    }

    /**
     * 이 환경에서 셸 명령을 실행할 수 있는지 판정합니다.
     *
     * `exec` 와 `proc_open` 은 `disable_functions` 에서 **별개 항목**이므로 따로 판정한다 —
     * 한쪽만 막은 호스팅에서 다른 쪽 판정을 재사용하면 그 자리가 다시 치명 지점이 된다.
     *
     * @return bool 셸 명령 실행 가능 여부
     */
    protected function canRunShellCommand(): bool
    {
        return ExecutionEnvironment::hasFunction('exec');
    }

    /**
     * 여러 확장이 동일 패키지를 사용하는 경우를 감지합니다.
     *
     * @return array 중복 패키지 정보 ['package/name' => ['modules/ext1', 'plugins/ext2'], ...]
     */
    public function detectDuplicatePackages(): array
    {
        $packageUsage = [];

        // 모듈 패키지 수집
        if (File::exists($this->modulesPath)) {
            foreach (File::directories($this->modulesPath) as $moduleDir) {
                $moduleName = basename($moduleDir);
                if (str_starts_with($moduleName, '_')) {
                    continue;
                }
                $deps = $this->getComposerDependencies('modules', $moduleName);
                foreach (array_keys($deps) as $package) {
                    $packageUsage[$package][] = "modules/{$moduleName}";
                }
            }
        }

        // 플러그인 패키지 수집
        if (File::exists($this->pluginsPath)) {
            foreach (File::directories($this->pluginsPath) as $pluginDir) {
                $pluginName = basename($pluginDir);
                if (str_starts_with($pluginName, '_')) {
                    continue;
                }
                $deps = $this->getComposerDependencies('plugins', $pluginName);
                foreach (array_keys($deps) as $package) {
                    $packageUsage[$package][] = "plugins/{$pluginName}";
                }
            }
        }

        // 2개 이상 확장에서 사용하는 패키지만 반환
        return array_filter($packageUsage, fn ($users) => count($users) > 1);
    }

    // ──────────────────────────────────────────────────
    //  GitHub 다운로드 유틸리티 (GithubHelper로 위임)
    //
    //  `allow_url_fopen=Off` 공유 호스팅 대응을 위해 실제 HTTP 호출은
    //  `GithubHelper`의 Http 파사드 기반 구현을 사용합니다.
    // ──────────────────────────────────────────────────

    /**
     * 사용 가능한 아카이브 추출 전략을 구성합니다.
     *
     * @return array 추출 전략 배열
     */
    public function buildExtractionStrategies(): array
    {
        $strategies = [];

        // 1단계: ZipArchive (PHP zip 확장)
        if (class_exists(\ZipArchive::class)) {
            $strategies[] = [
                'archive_type' => 'zipball',
                'method' => 'extractWithZipArchive',
                'label' => 'ZipArchive',
            ];
        }

        // unzip 명령어 폴백은 두지 않는다 — 항목 이름 검사(역슬래시 정규화·압축 밖 경로 거부)를
        // 거치지 않고 심볼릭 링크까지 풀기 때문이다. ZipArchive(zip 확장)는 필수 요구사항이다.

        return $strategies;
    }

    /**
     * ZipArchive를 사용하여 아카이브를 추출합니다.
     *
     * @param  string  $zipPath  ZIP 파일 경로
     * @param  string  $extractDir  추출 대상 디렉토리
     * @return void 반환값 없음
     *
     * @throws \RuntimeException 추출 실패 시
     */
    public function extractWithZipArchive(string $zipPath, string $extractDir): void
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new \RuntimeException(__('settings.core_update.zip_extract_failed'));
        }

        // 역슬래시 경로 정규화 + 압축 밖 경로·심볼릭 링크 거부
        SafeArchiveExtractor::extractZip($zipPath, $extractDir);
    }

    /**
     * GitHub에서 확장을 다운로드하고 추출합니다.
     *
     * 코어 업데이트의 downloadUpdate()와 동일한 폴백 체인을 사용합니다.
     * (zipball/ZipArchive — unzip 명령 폴백은 7.1.3 에서 제거)
     *
     * 모든 HTTP 호출은 `GithubHelper` (Http 파사드 기반)로 위임되어
     * `allow_url_fopen=Off` 환경에서도 정상 동작합니다.
     *
     * @param  string  $owner  GitHub 저장소 소유자
     * @param  string  $repo  GitHub 저장소 이름
     * @param  string  $version  버전 태그
     * @param  string  $destDir  추출된 파일을 저장할 디렉토리
     * @param  string  $token  GitHub Personal Access Token (확장별 토큰, 기본 빈 문자열)
     * @return string 추출된 소스 디렉토리 경로
     *
     * @throws \RuntimeException 다운로드/추출 실패 시
     */
    public function downloadAndExtractFromGitHub(string $owner, string $repo, string $version, string $destDir, string $token = ''): string
    {
        $extractDir = $destDir.DIRECTORY_SEPARATOR.'extracted';

        $strategies = $this->buildExtractionStrategies();
        if (empty($strategies)) {
            throw new \RuntimeException(__('settings.core_update.no_extract_method_available'));
        }

        $lastError = null;
        $resolvedAny = false;

        foreach ($strategies as $strategy) {
            $archiveType = $strategy['archive_type'];
            $extractMethod = $strategy['method'];
            $label = $strategy['label'];

            $archiveUrl = GithubHelper::resolveArchiveUrl($owner, $repo, $version, $archiveType, $token);
            if (! $archiveUrl) {
                continue;
            }

            $resolvedAny = true;

            $extension = $archiveType === 'zipball' ? '.zip' : '.tar.gz';
            $archivePath = $destDir.DIRECTORY_SEPARATOR.'download'.$extension;

            try {
                GithubHelper::downloadArchive($archiveUrl, $archivePath, $token);

                if (File::isDirectory($extractDir)) {
                    File::deleteDirectory($extractDir);
                }
                DiskSpaceGuard::ensureDirectory($extractDir);

                $this->$extractMethod($archivePath, $extractDir);

                // GitHub 아카이브는 owner-repo-hash/ 형태로 압축해제됨
                $extractedDirs = File::directories($extractDir);
                if (empty($extractedDirs)) {
                    throw new \RuntimeException(__('settings.core_update.extract_empty'));
                }

                // 첫 폴더를 개수 확인 없이 고르면 감싸지 않은 아카이브에서 manifest 대신 하위 폴더를 고른다 —
                // `--zip` 경로와 같은 감싼 폴더 판정을 쓴다.
                $sourcePath = $this->resolveExtractedRoot($extractDir);

                File::delete($archivePath);

                return $sourcePath;
            } catch (\Exception $e) {
                $lastError = $e;

                if (File::exists($archivePath)) {
                    File::delete($archivePath);
                }
                if (File::isDirectory($extractDir)) {
                    File::deleteDirectory($extractDir);
                }

                Log::warning("GitHub 다운로드 폴백: {$label} 실패", [
                    'owner' => $owner,
                    'repo' => $repo,
                    'version' => $version,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // 어느 전략도 아카이브 주소를 얻지 못했다 = 한 번도 내려받지 않았다(태그 없음·GitHub 연결 실패).
        // 「추출 실패」로 알리면 원인을 추출 도구로 잘못 짚는다(7.1.1 출시 전).
        if (! $resolvedAny) {
            throw new \RuntimeException(__('settings.core_update.extension_release_not_found', [
                'repository' => $owner.'/'.$repo,
                'version' => $version,
            ]));
        }

        throw new \RuntimeException(
            __('settings.core_update.all_extract_methods_failed'),
            0,
            $lastError
        );
    }

    /**
     * GitHub 태그 릴리스에서 확장 업데이트 패키지를 받아 검증하고 풀어 둡니다 (7.2.0).
     *
     * 릴리스에 `{identifier}-{version}.zip` + 서명 파일(`{identifier}-{version}.sig.json`, 옛 이름 `….zip.sig.json`) 짝이 있으면 그 자산을 받아 서명을 검증하고, 없으면 미서명 —
     * 정책(운영자 확인·차단 스위치)이 허락할 때만 태그 zipball 을 받는다. 풀어 둔 뒤 manifest 식별자·버전을 서명과
     * 대조한다. 업데이트 백업·상태 변경보다 **먼저** 부른다 — 미서명 확인(409)이 아무것도 바꾸지 않은 채로 끝나게 한다.
     *
     * 호출자는 돌려받은 `temp_dir` 을 정리해야 한다(예외 시에는 이 메서드가 정리).
     *
     * @param  string  $type  확장 종류 (module|plugin|template)
     * @param  string  $identifier  확장 식별자
     * @param  string  $githubUrl  확장 GitHub 주소
     * @param  string  $version  받을 버전
     * @param  string  $manifestName  manifest 파일 이름
     * @param  PackageIntegrityOptions  $options  운영자 선택
     * @param  string  $token  GitHub 토큰
     * @return array{temp_dir: string, extracted_dir: string, verification: PackageVerification} 받은 패키지
     *
     * @throws PackageIntegrityException 서명 불일치·미신뢰 키·미서명 확인 필요 시
     * @throws \RuntimeException 주소 오류·릴리스 없음·다운로드·해제 실패 시
     */
    public function acquireGithubUpdate(
        string $type,
        string $identifier,
        string $githubUrl,
        string $version,
        string $manifestName,
        PackageIntegrityOptions $options,
        string $token = '',
    ): array {
        if (! GithubHelper::isGithubRepoUrl($githubUrl)) {
            throw new \RuntimeException(__('settings.core_update.invalid_github_url'));
        }

        [$owner, $repo] = GithubHelper::parseUrl($githubUrl);
        $tempDir = storage_path('app/temp/'.$type.'_update_'.uniqid());
        // 부모 storage/app/temp 소유권까지 맞춘다 — sudo 코어 업데이트가 최초 생성자면 root 로 굳는다
        ExtensionPendingHelper::ensureUpdateTempDirectory($tempDir);

        try {
            try {
                $acquired = app(PackageAcquirer::class)->fromGithubRelease(
                    $owner, $repo, $version, $token,
                    PackageExpectation::forExtension($type, $identifier, $version),
                    $options,
                    $tempDir.DIRECTORY_SEPARATOR.'download',
                );
            } catch (PackageReleaseNotFoundException $e) {
                // 확장 업데이트 문맥의 종전 문장을 유지한다 — 「추출 실패」가 아니라 「릴리스를 찾지 못함」
                throw new \RuntimeException(__('settings.core_update.extension_release_not_found', [
                    'repository' => $owner.'/'.$repo,
                    'version' => $version,
                ]), 0, $e);
            }

            // 공간 검사(P6, 7.2.3) — 해제·백업 전. 필요량 = 해제 크기 + 지금 확장 폴더(백업 몫) + ZIP
            app(DiskSpaceGuard::class)->assertForZip($acquired->zipPath, base_path($type.'s'.DIRECTORY_SEPARATOR.$identifier), $tempDir);
            $extractedDir = $this->extractFromZip($acquired->zipPath, $tempDir);
            File::delete($acquired->zipPath);

            $manifestPath = $extractedDir.DIRECTORY_SEPARATOR.$manifestName;
            $manifest = File::exists($manifestPath) ? json_decode(File::get($manifestPath), true) : null;
            $verification = app(PackageAcquirer::class)->confirmManifest($acquired->verification, is_array($manifest) ? $manifest : [], $options);

            return ['temp_dir' => $tempDir, 'extracted_dir' => $extractedDir, 'verification' => $verification];
        } catch (\Throwable $e) {
            if (File::isDirectory($tempDir)) {
                File::deleteDirectory($tempDir);
            }
            throw $e;
        }
    }

    /**
     * 외부 ZIP 업데이트 소스를 검증하고 스테이징 전단계까지 준비합니다 (7.2.0 — `prepareZipSource` + 서명 검증).
     *
     * 서명 파일은 `$options->signaturePath`, 없으면 ZIP 옆 `<ZIP 이름>.sig.json`, 없으면 `<.zip 을 뺀 이름>.sig.json`(릴리스 자산 이름, 7.2.1+) 을 자동으로 쓴다. 바이트 검증은 해제 전,
     * manifest 대조는 해제 뒤에 한다.
     *
     * @param  string  $type  확장 종류 (module|plugin|template)
     * @param  string  $zipPath  외부 ZIP 경로
     * @param  string  $identifier  기대 식별자
     * @param  string  $manifestName  manifest 파일 이름
     * @param  PackageIntegrityOptions  $options  운영자 선택
     * @return array{temp_dir: string, extracted_dir: string, to_version: string, manifest: array, verification: PackageVerification} 준비 결과
     *
     * @throws PackageIntegrityException 서명 불일치·미신뢰 키·미서명 확인 필요 시
     * @throws \RuntimeException 추출·manifest 오류 시
     */
    public function prepareVerifiedZipSource(string $type, string $zipPath, string $identifier, string $manifestName, PackageIntegrityOptions $options): array
    {
        $acquirer = app(PackageAcquirer::class);
        $verification = $acquirer->verifyLocalZip($zipPath, PackageExpectation::forExtension($type, $identifier), $options);

        // 공간 검사(P6, 7.2.3) — 해제·백업 전. 필요량 = 해제 크기 + 지금 확장 폴더(백업 몫) + ZIP
        app(DiskSpaceGuard::class)->assertForZip($zipPath, base_path($type.'s'.DIRECTORY_SEPARATOR.$identifier), storage_path('app/temp'));

        $prepared = $this->prepareZipSource($zipPath, $identifier, $manifestName);

        try {
            $prepared['verification'] = $acquirer->confirmManifest($verification, $prepared['manifest'], $options);
        } catch (\Throwable $e) {
            if (File::isDirectory($prepared['temp_dir'])) {
                File::deleteDirectory($prepared['temp_dir']);
            }
            throw $e;
        }

        return $prepared;
    }

    /**
     * 외부 ZIP 파일을 추출하여 소스 디렉토리 경로를 반환합니다.
     *
     * GitHub zipball 처럼 owner-repo-hash/ 래퍼 디렉토리로 감싼 경우와
     * ZIP 루트가 곧바로 확장 소스인 경우를 모두 지원합니다.
     * 추출 후 extractDir 내용이 단일 디렉토리뿐이면 그 디렉토리를 반환하고,
     * 그 외에는 extractDir 자체를 반환합니다.
     *
     * downloadAndExtractFromGitHub 와 동일한 추출 전략(ZipArchive + 안전 해제)을
     * 사용하며, GitHub 호출은 수행하지 않습니다.
     *
     * @param  string  $zipPath  외부 ZIP 파일 경로
     * @param  string  $destDir  추출 작업 디렉토리 (함수가 'extracted' 하위에 추출)
     * @return string 확장 소스 디렉토리 경로 (래퍼 감지 후)
     *
     * @throws \RuntimeException 추출 실패 또는 지원 추출 수단 부재 시
     */
    public function extractFromZip(string $zipPath, string $destDir): string
    {
        if (! File::exists($zipPath)) {
            throw new \RuntimeException(__('settings.core_update.zip_file_not_found', ['path' => $zipPath]));
        }

        $strategies = $this->buildExtractionStrategies();
        if (empty($strategies)) {
            throw new \RuntimeException(__('settings.core_update.no_extract_method_available'));
        }

        $extractDir = $destDir.DIRECTORY_SEPARATOR.'extracted';
        if (File::isDirectory($extractDir)) {
            File::deleteDirectory($extractDir);
        }
        DiskSpaceGuard::ensureDirectory($extractDir);

        $lastError = null;
        foreach ($strategies as $strategy) {
            $method = $strategy['method'];
            $label = $strategy['label'];

            try {
                $this->$method($zipPath, $extractDir);

                return $this->resolveExtractedRoot($extractDir);
            } catch (\Throwable $e) {
                // 공간 부족은 다른 해제 수단으로도 풀리지 않는다 — 그 사실 그대로 바로 알린다(F26, 7.2.3)
                if (DiskSpaceGuard::isSpaceError($e)) {
                    if (File::isDirectory($extractDir)) {
                        File::deleteDirectory($extractDir);
                    }
                    throw app(DiskSpaceGuard::class)->wrapIfSpaceError($e, $extractDir);
                }
                $lastError = $e;

                // 다음 전략 시도 전 extractDir 초기화
                if (File::isDirectory($extractDir)) {
                    File::deleteDirectory($extractDir);
                }
                DiskSpaceGuard::ensureDirectory($extractDir);

                Log::warning("ZIP 추출 폴백: {$label} 실패", [
                    'zip' => $zipPath,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        throw new \RuntimeException(
            __('settings.core_update.all_extract_methods_failed'),
            0,
            $lastError
        );
    }

    /**
     * 추출 디렉토리에서 확장 소스 루트를 판별합니다.
     *
     * - 하위에 파일이 있고 디렉토리가 0개 또는 2개 이상 → extractDir 자체가 소스
     * - 하위에 디렉토리 1개만 있고 파일 없음 → 그 디렉토리가 래퍼 → 하위 반환
     * - 혼합(파일 + 단일 디렉토리)인 경우 → extractDir 자체 반환 (manifest 루트에 있다고 가정)
     * - Mac 압축의 `__MACOSX/` 부속 폴더는 해제 단계(`SafeArchiveExtractor`)에서 빠지므로 여기서 세지 않는다
     *
     * @param  string  $extractDir  추출 대상 디렉토리
     * @return string 확장 소스 디렉토리 경로
     */
    protected function resolveExtractedRoot(string $extractDir): string
    {
        $dirs = File::directories($extractDir);
        $files = File::files($extractDir);

        if (count($dirs) === 1 && count($files) === 0) {
            return $dirs[0];
        }

        return $extractDir;
    }

    /**
     * 외부 ZIP 소스를 스테이징 전단계까지 준비합니다.
     *
     * 각 확장 Manager(Module/Plugin/Template)의 --zip 업데이트 경로에서
     * 공용으로 사용하는 헬퍼입니다. ZIP 을 임시 디렉토리에 추출하고 manifest 를
     * 검증(파일 존재, identifier 일치, version 존재)한 뒤 결과를 반환합니다.
     *
     * 호출자는 반환된 temp_dir 을 반드시 정리해야 합니다 (try-finally 로 감싸는 것을 권장).
     *
     * @param  string  $zipPath  외부 ZIP 파일 경로
     * @param  string  $identifier  기대하는 확장 식별자 (manifest 와 일치해야 함)
     * @param  string  $manifestName  manifest 파일명 ('module.json' | 'plugin.json' | 'template.json')
     * @return array{temp_dir: string, extracted_dir: string, to_version: string, manifest: array}
     *
     * @throws \RuntimeException ZIP 추출 실패 / manifest 누락 / identifier 불일치 / version 누락 시
     */
    public function prepareZipSource(string $zipPath, string $identifier, string $manifestName): array
    {
        $tempDir = storage_path('app/temp/ext_zip_'.uniqid());
        ExtensionPendingHelper::ensureUpdateTempDirectory($tempDir);

        try {
            $extractedDir = $this->extractFromZip($zipPath, $tempDir);

            $manifestPath = $extractedDir.DIRECTORY_SEPARATOR.$manifestName;
            if (! File::exists($manifestPath)) {
                throw new \RuntimeException(__('extensions.errors.zip_missing_manifest', [
                    'file' => $manifestName,
                    'zip' => $zipPath,
                ]));
            }

            $manifest = json_decode(File::get($manifestPath), true);
            if (! is_array($manifest)) {
                throw new \RuntimeException(__('extensions.errors.zip_invalid_manifest', [
                    'file' => $manifestName,
                ]));
            }

            $manifestId = $manifest['identifier'] ?? null;
            if ($manifestId !== $identifier) {
                throw new \RuntimeException(__('extensions.errors.zip_identifier_mismatch', [
                    'expected' => $identifier,
                    'actual' => $manifestId ?? '(missing)',
                ]));
            }

            $version = $manifest['version'] ?? null;
            if (! is_string($version) || $version === '') {
                throw new \RuntimeException(__('extensions.errors.zip_missing_version', [
                    'file' => $manifestName,
                ]));
            }

            return [
                'temp_dir' => $tempDir,
                'extracted_dir' => $extractedDir,
                'to_version' => $version,
                'manifest' => $manifest,
            ];
        } catch (\Throwable $e) {
            if (File::isDirectory($tempDir)) {
                File::deleteDirectory($tempDir);
            }
            throw $e;
        }
    }
}
