<?php

namespace App\Extension;

use App\Contracts\Extension\HookListenerInterface;
use App\Contracts\Extension\ModuleInterface;
use App\Contracts\Extension\PluginInterface;
use App\Extension\Support\ExtensionFingerprint;
use App\Extension\Support\LifecycleWarnings;
use App\Support\AtomicBootstrapCache;
use App\Support\BootDeferredLog;
use App\Support\CacheSelfHeal;
use App\Support\PhpBinaryResolver;
use Illuminate\Support\Facades\File;

/**
 * 정적 훅 매핑 캐시 관리자.
 *
 * 코어(app/Listeners 재귀 스캔) + 모듈/플러그인(getHookListeners)의 정적 훅 리스너를
 * 사전 계산하여 bootstrap/cache/hooks.php 에 저장하고, 부팅 시 이 캐시를 읽어
 * 매 요청 디렉토리 스캔·리플렉션·getSubscribedHooks() 클래스 로딩을 제거한다.
 *
 * 캐시는 "무엇을 등록할지 목록"만 제공하며, 실제 등록은 여전히 boot 에서 수행되므로
 * 등록↔발화 순서 계약은 불변이다. 캐시 미스(파일 부재/설치 직후/캐시 클리어 후)는
 * 항상 스캔 폴백으로 안전하게 동작한다.
 *
 * 캐시 파일에는 형식 번호(`format`)와 만든 코어 버전(`core_version`)을 함께 싣는다. 표지가 없거나(7.0.x 가 만든
 * 파일) 형식·코어 버전이 지금과 다르면 쓰지 않고 스캔으로 폴백한다. 7.0.x 의 코어 업데이트는 새 파일을 깐 같은
 * 프로세스에서 캐시를 다시 굽는데, 그 프로세스에는 옛 코어 리스너가 이미 로드돼 있어 옛 구독이 박힌다 — 표지로
 * 그런 캐시가 새 코어에서 쓰이지 않게 한다.
 *
 * 오토로드 캐시(autoload-extensions.php)와 동일 위치·생명주기를 갖는다:
 * 확장 install/activate/deactivate/uninstall/update 시
 * ExtensionManager::updateComposerAutoload() 가 함께 재생성한다.
 *
 * 캐시를 읽는 `read()` 는 서비스 공급자 부팅 중(언어팩 번역 등록 전)에 돈다. 폴백 경고는 `BootDeferredLog` 로 등록이
 * 끝난 뒤 남겨 사이트 언어(ja 등) 문구가 되게 한다(부팅이 끝난 뒤 부르면 바로 남긴다).
 *
 * @see HookListenerRegistrar::registerFromCache()
 */
class HookCacheManager
{
    /**
     * 캐시 파일 형식 번호 — 표지 없는 파일(7.0.x)은 옛 형식으로 보고 버린다. 캐시 항목 구조를 바꾸면 올린다.
     * 3 (7.1.3): 활성 확장 파일 지문(`extensions_fingerprint`)을 싣는다 — 파일만 교체해도 낡은 캐시를 알아챈다.
     */
    public const FORMAT = 3;

    /**
     * 이번 요청 끝 재생성을 이미 예약했는지 — 지문이 달라진 요청에서 한 번만 다시 굽는다.
     */
    private static bool $regenerationScheduled = false;

    /**
     * 캐시 파일 경로.
     */
    protected string $cacheFilePath;

    /**
     * Request-scoped 메모리 캐시 (read() 결과).
     *
     * HookCacheManager 는 싱글톤이 아니라 부팅 경로에서 매번 새 인스턴스로
     * 생성되므로(app(HookCacheManager::class)), 요청 단위 캐시는 static 이어야 한다.
     * 세 상태를 구분한다:
     *   - null   = 아직 read() 전 (미초기화). PHP static 프로퍼티는 unset() 불가하므로
     *              무효화(generate/clear)는 이 값으로 되돌린다.
     *   - false  = 이번 요청 캐시 미스 확정 (파일 부재/손상) — 재시도 없이 폴백 유지.
     *   - array  = 유효 캐시 데이터.
     *
     * @var array{core: array, modules: array, plugins: array}|false|null
     */
    private static array|false|null $memo = null;

    /**
     * 캐시 파일 경로를 정합니다 (`bootstrap/cache/hooks.php`).
     */
    public function __construct()
    {
        $this->cacheFilePath = base_path('bootstrap/cache/hooks.php');
    }

    /**
     * 캐시 파일 경로를 반환합니다.
     *
     * @return string bootstrap/cache/hooks.php 절대 경로
     */
    public function getCacheFilePath(): string
    {
        return $this->cacheFilePath;
    }

    /**
     * 현재 호출이 테스트 환경에서 실 캐시 파일(`bootstrap/cache/hooks.php`)을 건드리는지 판정합니다.
     *
     * 경로가 치환된(임시 경로) 인스턴스는 생성 로직 검증용이므로 통과시킨다.
     *
     * @return bool 테스트 환경에서 실 캐시 파일을 쓰거나 지우려는 경우 true
     */
    protected function touchesRealCacheFileDuringTests(): bool
    {
        return app()->environment('testing')
            && $this->cacheFilePath === base_path('bootstrap/cache/hooks.php');
    }

    /**
     * 캐시 파일 존재 여부를 반환합니다.
     *
     * @return bool 캐시 파일이 존재하면 true
     */
    public function isCached(): bool
    {
        return File::exists($this->cacheFilePath);
    }

    /**
     * 캐시 파일을 읽어 반환합니다.
     *
     * 파일이 없거나 구조가 손상됐거나, 형식 표지가 없거나 형식·코어 버전이 지금과 다르면 null 을 반환하여
     * 호출측이 스캔 폴백하도록 한다.
     *
     * @return array{core: array<int, array<string, mixed>>, modules: array<string, array<int, array<string, mixed>>>, plugins: array<string, array<int, array<string, mixed>>>}|null
     */
    public function read(): ?array
    {
        // Request-scoped 메모리 캐시: 한 요청 동안 부팅 경로에서
        // core/module/plugin 등록이 이 메서드를 여러 번 호출한다
        // (호출당 86KB 캐시 파일 재파싱 — OPcache 부재 시 요청당 십수 ms 누적).
        // 캐시 파일 내용은 요청 수명 동안 불변이므로 첫 로드 결과를 static 에 보관해
        // 파일 접근을 요청당 1회로 고정한다. self::$memo 는 세 상태를 구분한다:
        //   - 미설정(unset): 아직 read() 호출 전
        //   - false: 이번 요청에서 캐시 미스(파일 부재/손상) 확정 — 재시도 없이 폴백 유지
        //   - array: 유효 캐시 데이터
        if (self::$memo !== null) {
            return self::$memo === false ? null : self::$memo;
        }

        if (! $this->isCached()) {
            self::$memo = false;
            // 파일이 없으면 매 요청 스캔 폴백만 하고 다시 만들지 않았다 — 요청 끝에 한 번 굽는다 (7.1.6)
            $this->scheduleRegenerationWhenMissing();

            return null;
        }

        try {
            $data = require $this->cacheFilePath;
        } catch (\Throwable $e) {
            BootDeferredLog::warning('hooks.cache_load_failed', [], [
                'path' => $this->cacheFilePath,
                'error' => $e->getMessage(),
            ]);
            self::$memo = false;

            return null;
        }

        if (! is_array($data) || ! isset($data['core'], $data['modules'], $data['plugins'])) {
            BootDeferredLog::warning('hooks.cache_invalid_structure', [], [
                'path' => $this->cacheFilePath,
            ]);
            self::$memo = false;

            return null;
        }

        // 형식·코어 버전 표지 — 옛 코어(7.0.x)가 옛 리스너로 구운 캐시, 다른 코어 버전이 만든 캐시는 쓰지 않는다.
        $format = $data['format'] ?? null;
        $coreVersion = $data['core_version'] ?? null;
        if ($format !== self::FORMAT || $coreVersion !== CoreVersionChecker::getCoreVersion()) {
            BootDeferredLog::warning('hooks.cache_stale', ['command' => PhpBinaryResolver::artisanCommand('hooks:cache')], [
                'path' => $this->cacheFilePath,
                'format' => $format,
                'core_version' => $coreVersion,
            ]);
            self::$memo = false;

            return null;
        }

        // 활성 확장의 파일 지문 — 확장 파일만 교체하면(설치 절차 없이) 새 리스너가 빠진 캐시가 그대로 쓰였다(7.1.3).
        // 다르면 스캔 폴백으로 이 요청을 처리하고, 요청 끝에 한 번 다시 굽는다.
        $fingerprint = $data['extensions_fingerprint'] ?? [];
        if (is_array($fingerprint) && $fingerprint !== [] && ! ExtensionFingerprint::matches($fingerprint)) {
            BootDeferredLog::warning('hooks.cache_stale_extension_changed', [], [
                'path' => $this->cacheFilePath,
                'reason' => 'extension_changed',
                'extensions' => ExtensionFingerprint::changedKeys($fingerprint),
            ]);
            self::$memo = false;
            $this->scheduleRegeneration();

            return null;
        }

        self::$memo = $data;

        return $data;
    }

    /**
     * 훅 캐시 파일이 없을 때, 운영 중인 사이트의 웹 요청이면 요청 끝에 다시 굽도록 예약합니다.
     *
     * 개발 환경은 훅 캐시 없이 돌리는 것이 의도다(굽고 나면 코어 리스너 변경이 캐시에 가려진다) — 그래서 운영 환경의
     * 웹 요청에서만 한다. 실패가 되풀이되지 않게 표식 파일로 잠시 쉬고, root 프로세스는 만들지 않는다.
     *
     * @return void 반환값 없음
     */
    protected function scheduleRegenerationWhenMissing(): void
    {
        if (! $this->isSelfHealContext()) {
            return;
        }

        if (! CacheSelfHeal::claim('hooks', CacheSelfHeal::EXTENSION_BACKOFF_SECONDS)) {
            return;
        }

        $this->scheduleRegeneration();
    }

    /**
     * 없는 훅 캐시를 스스로 만들어도 되는 실행인지 (운영 중인 사이트의 웹 요청).
     *
     * @return bool 만들어도 되면 true
     */
    protected function isSelfHealContext(): bool
    {
        return CacheSelfHeal::isProductionWebRequest(app());
    }

    /**
     * 요청이 끝날 때 훅 캐시를 한 번 다시 굽도록 예약합니다.
     *
     * 시험 환경에서는 예약하지 않는다(실 캐시 파일을 시험 DB 기준으로 덮지 않게).
     *
     * @return void 반환값 없음
     */
    protected function scheduleRegeneration(): void
    {
        if (self::$regenerationScheduled || app()->environment('testing')) {
            return;
        }

        self::$regenerationScheduled = true;
        app()->terminating(static function () {
            app(ExtensionManager::class)->regenerateHookCache();
        });
    }

    /**
     * 캐시 파일을 삭제합니다.
     *
     * @return bool 삭제 성공 또는 파일 부재 시 true
     */
    public function clear(): bool
    {
        self::$memo = null;

        if (! $this->isCached() || $this->touchesRealCacheFileDuringTests()) {
            return true;
        }

        return File::delete($this->cacheFilePath);
    }

    /**
     * 정적 훅 매핑을 스캔·리플렉션하여 캐시 파일로 생성합니다.
     *
     * 모듈/플러그인 리스너는 로드된 Module/Plugin 인스턴스의 getHookListeners() 에서
     * 수집하므로, 호출 전에 각 Manager 의 loadModules()/loadPlugins() 가 선행되어야 한다.
     *
     * @param  ModuleManager  $moduleManager  로드 완료된 모듈 매니저
     * @param  PluginManager  $pluginManager  로드 완료된 플러그인 매니저
     * @return array{core: int, modules: int, plugins: int} 소스별 리스너 수
     */
    public function generate(ModuleManager $moduleManager, PluginManager $pluginManager): array
    {
        $activeModules = $moduleManager->getActiveModules();
        $activePlugins = $pluginManager->getActivePlugins();

        $cache = [
            'format' => self::FORMAT,
            'core_version' => CoreVersionChecker::getCoreVersion(),
            'extensions_fingerprint' => ExtensionFingerprint::compute(
                array_map(fn ($m) => $m->getIdentifier(), array_values($activeModules)),
                array_map(fn ($p) => $p->getIdentifier(), array_values($activePlugins)),
            ),
            'core' => $this->collectCoreListeners(),
            'modules' => $this->collectExtensionListeners($activeModules),
            'plugins' => $this->collectExtensionListeners($activePlugins),
        ];

        $counts = [
            'core' => count($cache['core']),
            'modules' => array_sum(array_map('count', $cache['modules'])),
            'plugins' => array_sum(array_map('count', $cache['plugins'])),
        ];

        // 테스트 환경에서는 실 캐시 파일을 쓰지 않는다 — 시험 DB 의 활성 확장 구성으로 개발 사이트 훅 매핑이
        // 바뀐다(2026-11-03 실측: 업그레이드 단계를 태운 테스트가 확장 0건으로 덮음). 경로를 바꾼 인스턴스는 쓴다.
        // 옛 진입 정의를 쥔 프로세스는 쓰지 않는다 — 확장 파일 교체 중에 부팅해 요청 끝 재생성을 예약한 요청이, 교체 쪽이 새 선언으로
        // 이미 구운 캐시를 옛 선언(지운 리스너 포함)으로 덮었고 지문은 지금 디스크로 적혀 스스로 고쳐지지 않았다. 다음 요청이 새 정의로 굽는다.
        $staleDeclarations = array_merge(
            $this->staleDeclarationsOf($moduleManager),
            $this->staleDeclarationsOf($pluginManager),
        );
        if ($staleDeclarations !== []) {
            BootDeferredLog::warning('hooks.cache_write_skipped_stale_declaration', [], [
                'path' => $this->cacheFilePath,
                'extensions' => $staleDeclarations,
            ]);
            self::$memo = null;

            return $counts;
        }

        if (! $this->touchesRealCacheFileDuringTests()) {
            $content = $this->buildCacheFileContent($cache);

            $dir = dirname($this->cacheFilePath);
            if (! File::isDirectory($dir)) {
                File::makeDirectory($dir, 0755, true);
            }

            // 제자리에 덮어쓰지 않는다 — 쓰는 사이 다른 요청이 반쯤 쓰인 파일을 읽었다. 임시 파일에 다 쓴 뒤 바꿔 끼운다.
            AtomicBootstrapCache::write($this->cacheFilePath, $content);

            BootDeferredLog::info('hooks.cache_file_written', [], [
                'path' => $this->cacheFilePath,
                'core' => $counts['core'],
                'modules' => $counts['modules'],
                'plugins' => $counts['plugins'],
            ]);
        }

        // 방금 쓴 새 매핑으로 request-scoped 메모리 캐시를 갱신
        // (이후 read() 가 옛 memo 를 반환하지 않도록 무효화).
        self::$memo = null;
        ExtensionFingerprint::forget();

        return $counts;
    }

    /**
     * 매니저가 옛 진입 정의를 쓴 확장 목록을 돌려줍니다 — 판정할 수 없으면 빈 목록(종전처럼 쓴다).
     *
     * 쓰기 거절은 덮어쓰기 경합을 막는 보조 장치라, 판정이 실패해도(대역 매니저 등) 캐시 생성 자체를 막지 않는다.
     *
     * @param  ModuleManager|PluginManager  $manager  로드 완료된 매니저
     * @return array<int, string> 옛 정의를 쓴 식별자
     */
    private function staleDeclarationsOf(ModuleManager|PluginManager $manager): array
    {
        try {
            return $manager->staleDeclarationIdentifiers();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * app/Listeners/ 재귀 스캔으로 코어 리스너 항목을 수집합니다.
     *
     * registerCoreHookListeners() 스캔 로직과 동일하게 HookListenerInterface 구현체만 대상.
     *
     * @return array<int, array<string, mixed>> [['listener' => FQCN, 'hooks' => [...], 'dynamic' => bool], ...]
     */
    protected function collectCoreListeners(): array
    {
        $listenersPath = app_path('Listeners');

        if (! is_dir($listenersPath)) {
            return [];
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($listenersPath, \RecursiveDirectoryIterator::SKIP_DOTS)
        );

        $entries = [];

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relativePath = str_replace($listenersPath.DIRECTORY_SEPARATOR, '', $file->getPathname());
            $relativePath = str_replace('.php', '', $relativePath);
            $relativePath = str_replace(DIRECTORY_SEPARATOR, '\\', $relativePath);
            $listenerClass = 'App\\Listeners\\'.$relativePath;

            $entry = $this->buildListenerEntry($listenerClass);
            if ($entry !== null) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * 로드된 모듈/플러그인 인스턴스에서 훅 리스너 항목을 수집합니다.
     *
     * @param  array<string, ModuleInterface|PluginInterface>  $extensions  식별자(디렉토리명) => 확장 인스턴스
     * @return array<string, array<int, array<string, mixed>>> 확장 식별자 => 리스너 항목 목록
     */
    protected function collectExtensionListeners(array $extensions): array
    {
        $result = [];

        foreach ($extensions as $extension) {
            if (! method_exists($extension, 'getHookListeners')) {
                continue;
            }

            $identifier = $extension->getIdentifier();
            $entries = [];
            $failed = [];

            foreach ($extension->getHookListeners() as $listenerClass) {
                $entry = $this->buildListenerEntry($listenerClass);
                if ($entry !== null) {
                    $entries[] = $entry;
                } else {
                    $failed[] = $listenerClass;
                }
            }

            // 리스너 일부가 실패(클래스 없음·인터페이스 미구현·구독 목록 오류)한 확장은 캐시에 넣지 않는다 —
            // 캐시에 항목이 있으면 부팅이 그 확장을 다시 스캔하지 않아, 고친 뒤에도 빠진 채 남는다(7.1.3).
            if ($failed !== []) {
                LifecycleWarnings::current()->add('hook_cache', $identifier, implode(', ', $failed));

                continue;
            }

            if (! empty($entries)) {
                $result[$identifier] = $entries;
            }
        }

        return $result;
    }

    /**
     * 단일 리스너 클래스의 캐시 항목을 생성합니다.
     *
     * HookListenerInterface 미구현·클래스 부재 시 null 을 반환하여 제외합니다.
     * 사전 계산된 getSubscribedHooks() 결과와 동적 훅 여부(registerDynamicHooks 존재)를 함께 저장합니다.
     *
     * @param  string  $listenerClass  리스너 FQCN
     * @return array{listener: string, hooks: array<string, array<string, mixed>>, dynamic: bool}|null
     */
    protected function buildListenerEntry(string $listenerClass): ?array
    {
        if (! class_exists($listenerClass)) {
            BootDeferredLog::warning('hooks.cache_listener_not_found', [], ['listener' => $listenerClass]);

            return null;
        }

        if (! in_array(HookListenerInterface::class, class_implements($listenerClass), true)) {
            // 조용히 빠지면 「리스너가 왜 안 도나」를 로그로도 알 수 없다 (7.1.3)
            BootDeferredLog::warning('hooks.cache_listener_interface_missing', [], ['listener' => $listenerClass]);

            return null;
        }

        try {
            $hooks = $listenerClass::getSubscribedHooks();
        } catch (\Throwable $e) {
            BootDeferredLog::warning('hooks.cache_listener_hooks_failed', [], [
                'listener' => $listenerClass,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        return [
            'listener' => $listenerClass,
            'hooks' => $hooks,
            'dynamic' => method_exists($listenerClass, 'registerDynamicHooks'),
        ];
    }

    /**
     * 캐시 배열을 `return [...]` 형식의 PHP 파일 본문으로 만듭니다.
     *
     * @param  array<string, mixed>  $cache  형식 표지·코어 버전·세 버킷을 담은 캐시 배열
     * @return string 캐시 파일 본문
     */
    protected function buildCacheFileContent(array $cache): string
    {
        $exported = var_export($cache, true);
        $generatedAt = now()->toDateTimeString();

        $header = "<?php\n\n"
            ."/**\n"
            ." * 정적 훅 매핑 캐시\n"
            ." *\n"
            ." * 이 파일은 자동 생성됩니다. 직접 수정하지 마세요.\n"
            ." * Generated at: {$generatedAt}\n"
            ." *\n"
            ." * @see \\App\\Extension\\HookCacheManager::generate()\n"
            ." */\n\n";

        return $header."return {$exported};\n";
    }
}
