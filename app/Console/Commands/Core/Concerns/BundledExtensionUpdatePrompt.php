<?php

namespace App\Console\Commands\Core\Concerns;

use App\Console\Commands\Core\ExecuteBundledUpdatesCommand;
use App\Console\Commands\Traits\RendersLayoutSyncResult;
use App\Console\Commands\Traits\RendersSettingsSyncResult;
use App\Exceptions\ExtensionOperationLockUnavailableException;
use App\Extension\ModuleManager;
use App\Extension\PluginManager;
use App\Extension\Support\ExtensionBatchUpdateContext;
use App\Extension\TemplateManager;
use App\Extension\Vendor\VendorMode;
use App\Listeners\ExtensionUpdateQueueListener;
use App\Search\SearchIndexMaintenanceManager;
use App\Services\CoreUpdateService;
use App\Services\LanguagePackService;
use App\Support\ConfigCacheHelper;
use App\Support\ExecutionEnvironment;
use App\Support\ExtensionDependencyOrder;
use App\Support\PhpBinaryResolver;
use App\Support\RouteCacheHelper;
use App\Support\UpdateChildEnv;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * 코어 업데이트 완료 후 _bundled 번들에 신버전이 포함된
 * 모듈/플러그인/템플릿을 일괄 업데이트하는 대화형 프롬프트.
 *
 * CoreUpdateCommand 에서 사용되며, 다음 단계로 동작한다.
 *  1) 각 확장 매니저의 checkAllXxxForUpdates() 로 번들 업데이트 감지
 *  2) 감지 목록 표시 + 일괄 업데이트 진행 여부 확인
 *  3) 동의 시 전역 레이아웃 전략(overwrite|keep) 1회 질의
 *  4) 확장별 예외 변경 질의 (choice 로 다중 선택)
 *  5) 각 확장 매니저의 updateXxx() 호출
 *  6) 결과 요약 출력
 *
 * --force 옵션이 지정된 경우: 프롬프트 스킵 + 전역 전략 'overwrite' 로 즉시 실행.
 *
 * 본 트레이트를 사용하는 Command 는 HasUnifiedConfirm 트레이트도 함께 사용해야 한다
 * (yes/no 입력 정규화 및 재질문 루프 제공).
 */
trait BundledExtensionUpdatePrompt
{
    use RendersLayoutSyncResult;
    use RendersSettingsSyncResult;

    /**
     * 자식 프로세스에 넘길 번들 업데이트 매니페스트의 위치 (`storage/` 기준 상대 경로).
     *
     * 정리 주체는 아래 `spawnBundledUpdates()` 의 `finally` 하나뿐이었다 — FPM 타임아웃 ·
     * OOM-kill 로 그 코드가 돌지 않으면 파일이 영구히 남는다. 회수는
     * `StorageLeftoverPruneService` 의 `core_pending` 대상군이 맡고, 이름 규약의 일치는
     * 계약 테스트가 이 상수를 소스에서 읽어 잠근다.
     */
    private const BUNDLED_MANIFEST_DIR = 'app/core_pending';

    /** 번들 업데이트 매니페스트 파일 이름 접두사. */
    private const BUNDLED_MANIFEST_PREFIX = 'bundled-updates-manifest_';

    /**
     * 번들 업데이트 목록 수집.
     *
     * 감지는 CoreUpdateService·LanguagePackService 로 _bundled 와 DB 버전을 직접 비교하므로
     * 매니저 인자는 호출 계약 유지를 위해 받기만 하고 사용하지 않는다.
     *
     * @param  ModuleManager  $moduleManager  모듈 매니저 (호출 계약 유지용, 미사용)
     * @param  PluginManager  $pluginManager  플러그인 매니저 (호출 계약 유지용, 미사용)
     * @param  TemplateManager  $templateManager  템플릿 매니저 (호출 계약 유지용, 미사용)
     * @return array{modules: array, plugins: array, templates: array, lang_packs: array}
     */
    protected function collectBundledUpdates(
        ModuleManager $moduleManager,
        PluginManager $pluginManager,
        TemplateManager $templateManager,
    ): array {
        // CoreUpdateService::collectBundledExtensionUpdates() 를 통해 _bundled manifest 버전을
        // DB 현재 버전과 직접 비교한다. Manager::checkXxxUpdate() 의 "GitHub 엄격 우선" 정책을
        // 우회하여 GitHub 미릴리스 상태에서도 _bundled 신버전을 정확히 감지.
        $extUpdates = app(CoreUpdateService::class)->collectBundledExtensionUpdates();

        // 언어팩도 동일 패턴으로 _bundled vs DB 직접 비교 (LanguagePackService::collectBundledLangPackUpdates).
        $extUpdates['lang_packs'] = app(LanguagePackService::class)->collectBundledLangPackUpdates();

        return $extUpdates;
    }

    /**
     * 일괄 업데이트 UX 를 실행하고 결과를 반환한다.
     *
     * @param  ModuleManager  $moduleManager  모듈 매니저 (in-process fallback 업데이트에 사용)
     * @param  PluginManager  $pluginManager  플러그인 매니저 (in-process fallback 업데이트에 사용)
     * @param  TemplateManager  $templateManager  템플릿 매니저 (in-process fallback 업데이트에 사용)
     * @param  bool  $force  true 면 확인 프롬프트를 건너뛰고 전역 전략 'overwrite' 로 즉시 실행
     * @return array{success: int, failed: int, skipped: int, has_updates: bool}
     */
    protected function runBundledExtensionUpdatePrompt(
        ModuleManager $moduleManager,
        PluginManager $pluginManager,
        TemplateManager $templateManager,
        bool $force,
    ): array {
        $updates = $this->collectBundledUpdates($moduleManager, $pluginManager, $templateManager);
        $updates['lang_packs'] = $updates['lang_packs'] ?? [];
        $total = count($updates['modules']) + count($updates['plugins']) + count($updates['templates']) + count($updates['lang_packs']);

        if ($total === 0) {
            $this->info(__('extensions.commands.bundled_update.up_to_date'));

            return ['success' => 0, 'failed' => 0, 'skipped' => 0, 'has_updates' => false];
        }

        $this->newLine();
        $this->info(__('extensions.commands.bundled_update.detected'));
        foreach ($updates['modules'] as $m) {
            $this->line(__('extensions.commands.bundled_update.detected_items.module', ['identifier' => $m['identifier'], 'from' => $m['current_version'], 'to' => $m['latest_version']]));
        }
        foreach ($updates['plugins'] as $p) {
            $this->line(__('extensions.commands.bundled_update.detected_items.plugin', ['identifier' => $p['identifier'], 'from' => $p['current_version'], 'to' => $p['latest_version']]));
        }
        foreach ($updates['templates'] as $t) {
            $this->line(__('extensions.commands.bundled_update.detected_items.template', ['identifier' => $t['identifier'], 'from' => $t['current_version'], 'to' => $t['latest_version']]));
        }
        foreach ($updates['lang_packs'] as $lp) {
            $this->line(__('extensions.commands.bundled_update.detected_items.lang_pack', ['identifier' => $lp['identifier'], 'from' => $lp['current_version'], 'to' => $lp['latest_version']]));
        }
        $this->newLine();

        if (! $force && ! $this->unifiedConfirm(__('extensions.commands.bundled_update.confirm_proceed'), true)) {
            $this->info(__('extensions.commands.bundled_update.skipped'));

            return ['success' => 0, 'failed' => 0, 'skipped' => $total, 'has_updates' => true];
        }

        // 전역 레이아웃 전략
        $globalStrategy = $this->askGlobalLayoutStrategy($force);

        // 확장별 전략 오버라이드
        $strategies = $this->collectPerExtensionStrategies($updates, $globalStrategy, $force);

        // 검색 인덱스 재생성 여부 — 인덱스 잠금·재색인 비용이 있어 운영 중인 사이트에서는
        // 기본값(아니오)을 유지하고 유지보수 시간에 별도로 수행하는 것이 안전하다.
        $rebuildSearchIndex = $this->askRebuildSearchIndex($force);

        // 일괄 실행
        return $this->executeBulkUpdate(
            $moduleManager,
            $pluginManager,
            $templateManager,
            $updates,
            $strategies,
            $rebuildSearchIndex,
        );
    }

    /**
     * 번들 일괄 업데이트 결과로 종료 코드를 정하고, 실패가 있으면 경고 1줄을 남깁니다.
     *
     * 코어는 이미 새 버전이어도 번들 확장 하나가 실패했으면 종료 코드 1 을 돌려준다 — 자동화 스크립트가 성공으로 읽고
     * 넘어가면 실패한 확장이 옛 버전·옛 레이아웃으로 조용히 남는다(공개 #144). `core:update` 와 단독
     * `core:execute-upgrade-steps` 가 같은 규칙을 쓰도록 한 곳에 둔다.
     *
     * @param  array{failed?: int}  $promptResult  {@see runBundledExtensionUpdatePrompt()} 결과
     * @param  string  $version  업데이트된 코어 버전 (안내 문구용)
     * @return int 실패가 없으면 `Command::SUCCESS`, 있으면 `Command::FAILURE`
     */
    protected function bundledUpdateExitCode(array $promptResult, string $version): int
    {
        $failed = (int) ($promptResult['failed'] ?? 0);

        if ($failed === 0) {
            return Command::SUCCESS;
        }

        $this->newLine();
        $this->warn(__('extensions.commands.bundled_update.exit_failure', ['version' => $version, 'failed' => $failed]));

        return Command::FAILURE;
    }

    /**
     * 모든 확장에 기본 적용할 레이아웃 전략을 정합니다.
     *
     * 질문을 띄울 수 없는 실행(콘솔 없음·`--no-interaction`)은 묻지 않고 기본값 overwrite 를 쓴다. 콘솔이 없는데
     * choice() 를 부르면 Windows 처럼 비대화 감지가 없는 환경에서 오지 않을 응답을 무한히 기다린다. `--yes` 는 확인
     * 질문에만 답하므로 이 선택을 정하지 않는다 — 콘솔이 없으면 `--yes` 가 있어도 기본값이다.
     *
     * @param  bool  $force  true 면 묻지 않고 overwrite
     * @return string 레이아웃 전략 (overwrite|keep)
     */
    private function askGlobalLayoutStrategy(bool $force): string
    {
        if ($force || ! $this->canShowPrompt()) {
            return 'overwrite';
        }

        return (string) $this->choice(
            __('extensions.commands.bundled_update.strategy_question'),
            [
                'overwrite' => __('extensions.commands.bundled_update.strategy_options.overwrite'),
                'keep' => __('extensions.commands.bundled_update.strategy_options.keep'),
            ],
            'overwrite',
        );
    }

    /**
     * 확장별 전략 오버라이드 수집.
     *
     * @param  array  $updates  collectBundledUpdates() 반환값
     * @param  string  $globalStrategy  모든 확장에 기본 적용할 레이아웃 전략 (overwrite|keep)
     * @param  bool  $force  true 면 예외 질의 없이 전역 전략만 적용
     * @return array<string, string> key: "{type}:{identifier}", value: strategy
     */
    private function collectPerExtensionStrategies(array $updates, string $globalStrategy, bool $force): array
    {
        // lang_packs 는 layout 이 없어 overwrite/keep strategy 가 의미 없으므로 의도적으로 제외.
        // 매니페스트에는 strategy 없이 그대로 전달되어 ExecuteBundledUpdatesCommand 가 일괄 처리.
        $strategies = [];
        foreach (['modules', 'plugins', 'templates'] as $type) {
            foreach ($updates[$type] as $ext) {
                $strategies["{$type}:{$ext['identifier']}"] = $globalStrategy;
            }
        }

        // 질문을 띄울 수 없는 실행은 확장별 덮어쓰기를 묻지 않는다(전역 전략 그대로).
        // 선택 질문이라 `--yes` 가 「예」로 답하지 않는다 — 답하면 뒤따르는 ask() 가 콘솔 없는 실행을 멈춰 세운다.
        if ($force || ! $this->canShowPrompt()) {
            return $strategies;
        }

        if (! $this->optionalConfirm(__('extensions.commands.bundled_update.override_confirm'), false)) {
            return $strategies;
        }

        $choices = [];
        foreach ($updates['modules'] as $m) {
            $choices[] = __('extensions.commands.bundled_update.choice_items.module', ['identifier' => $m['identifier']]);
        }
        foreach ($updates['plugins'] as $p) {
            $choices[] = __('extensions.commands.bundled_update.choice_items.plugin', ['identifier' => $p['identifier']]);
        }
        foreach ($updates['templates'] as $t) {
            $choices[] = __('extensions.commands.bundled_update.choice_items.template', ['identifier' => $t['identifier']]);
        }

        $overrideStrategy = $globalStrategy === 'overwrite' ? 'keep' : 'overwrite';

        $this->info(__('extensions.commands.bundled_update.override_notice', ['strategy' => $overrideStrategy]));
        $selected = $this->ask(__('extensions.commands.bundled_update.override_ask'), '');

        if (trim((string) $selected) === '') {
            return $strategies;
        }

        $lookup = [];
        $idx = 0;
        foreach (['modules', 'plugins', 'templates'] as $type) {
            foreach ($updates[$type] as $ext) {
                $lookup[$choices[$idx]] = "{$type}:{$ext['identifier']}";
                $idx++;
            }
        }

        foreach (array_map('trim', explode(',', (string) $selected)) as $choice) {
            if (isset($lookup[$choice])) {
                $strategies[$lookup[$choice]] = $overrideStrategy;
            }
        }

        return $strategies;
    }

    /**
     * 실제 일괄 업데이트 실행.
     *
     * 구조 fix (beta.4 도입): 부모(`core:update`) 프로세스의 stale memory 가 신버전 sync
     * 메서드를 호출하지 못하던 결함의 영구 차단. 사용자 선택을 매니페스트로 직렬화한 후
     * `core:execute-bundled-updates` 를 별도 PHP 프로세스에서 spawn 하여 실행한다 (자식은
     * 디스크의 fresh 코어 코드 로드).
     *
     * proc_open 미지원 / 실패 환경에서는 in-process fallback 으로 안전하게 전환 (기존 흐름).
     *
     * @param  ModuleManager  $moduleManager  모듈 매니저 (fallback 시 사용)
     * @param  PluginManager  $pluginManager  플러그인 매니저 (fallback 시 사용)
     * @param  TemplateManager  $templateManager  템플릿 매니저 (fallback 시 사용)
     * @param  array  $updates  collectBundledUpdates() 반환값
     * @param  array  $strategies  확장별 레이아웃 전략 (key: "{type}:{identifier}")
     * @param  bool  $rebuildSearchIndex  업데이트 후 검색 인덱스 재생성 여부
     * @return array{success: int, failed: int, skipped: int, has_updates: bool}
     */
    private function executeBulkUpdate(
        ModuleManager $moduleManager,
        PluginManager $pluginManager,
        TemplateManager $templateManager,
        array $updates,
        array $strategies,
        bool $rebuildSearchIndex = false,
    ): array {
        $manifest = $this->buildBundledUpdateManifest($updates, $strategies);
        // 운영자의 선택을 매니페스트에 실어 spawn 자식과 in-process fallback 이 같은 결정을 따르게 한다
        $manifest['rebuild_search_index'] = $rebuildSearchIndex;
        // 항목마다 정적 게시를 되풀이하지 않는다 — 일괄 자식이 끝에서 한 번 예약한다
        $manifest['defer_static_publish'] = true;
        if ($this->bundledManifestIsEmpty($manifest)) {
            return ['success' => 0, 'failed' => 0, 'skipped' => 0, 'has_updates' => false];
        }

        $this->newLine();
        $this->info(__('extensions.commands.bundled_update.running'));

        $spawnResult = $this->spawnBundledUpdates($manifest);
        if ($spawnResult !== null) {
            return [
                'success' => $spawnResult['success'],
                'failed' => $spawnResult['failed'],
                // 자식이 잠금 저장소 장애로 멈춰 건너뛴 항목 수 (7.1.5 자식부터 실림 — 안내는 자식이 이미 출력했다)
                'skipped' => $spawnResult['skipped'] ?? 0,
                'has_updates' => true,
            ];
        }

        // proc_open 미지원 / spawn 실패 — in-process fallback
        $this->warn(__('extensions.commands.bundled_update.spawn_failed'));

        return $this->executeBulkUpdateInProcess(
            $moduleManager,
            $pluginManager,
            $templateManager,
            $updates,
            $strategies,
            $rebuildSearchIndex,
        );
    }

    /**
     * 사용자 선택을 spawn 자식에 전달할 매니페스트 형식으로 직렬화.
     *
     * @param  array  $updates  collectBundledUpdates() 반환값
     * @param  array  $strategies  확장별 레이아웃 전략 (key: "{type}:{identifier}")
     * @return array{modules: array, plugins: array, templates: array, lang_packs: array}
     */
    private function buildBundledUpdateManifest(array $updates, array $strategies): array
    {
        $manifest = [
            'modules' => [],
            'plugins' => [],
            'templates' => [],
            'lang_packs' => [],
        ];

        foreach ($updates['modules'] ?? [] as $m) {
            $id = $m['identifier'];
            $manifest['modules'][] = [
                'identifier' => $id,
                'strategy' => $strategies["modules:{$id}"] ?? 'overwrite',
            ];
        }
        foreach ($updates['plugins'] ?? [] as $p) {
            $id = $p['identifier'];
            $manifest['plugins'][] = [
                'identifier' => $id,
                'strategy' => $strategies["plugins:{$id}"] ?? 'overwrite',
            ];
        }
        foreach ($updates['templates'] ?? [] as $t) {
            $id = $t['identifier'];
            $manifest['templates'][] = [
                'identifier' => $id,
                'strategy' => $strategies["templates:{$id}"] ?? 'overwrite',
            ];
        }
        foreach ($updates['lang_packs'] ?? [] as $lp) {
            $manifest['lang_packs'][] = ['identifier' => $lp['identifier']];
        }

        return $manifest;
    }

    /**
     * 매니페스트에 업데이트할 확장·언어팩이 하나도 없는지 판정.
     *
     * @param  array  $manifest  buildBundledUpdateManifest() 반환값
     * @return bool 모든 목록이 비어 있으면 true
     */
    private function bundledManifestIsEmpty(array $manifest): bool
    {
        return empty($manifest['modules'])
            && empty($manifest['plugins'])
            && empty($manifest['templates'])
            && empty($manifest['lang_packs']);
    }

    /**
     * `core:execute-bundled-updates` 를 별도 PHP 프로세스에서 실행.
     *
     * 자식 stdout 을 부모 콘솔로 실시간 전달 (단 `[BUNDLED-RESULT]` prefix 라인은
     * 결과 페이로드로 보관 후 부모 콘솔로 노출하지 않음). 종료 후 페이로드 파싱.
     *
     * @param  array  $manifest  buildBundledUpdateManifest() 반환값 (rebuild_search_index 포함)
     * @return array{success: int, failed: int, skipped?: int}|null spawn 성공 시 결과, 실패/미지원 시 null
     */
    private function spawnBundledUpdates(array $manifest): ?array
    {
        // 가용성 판정은 SSoT 한 곳이 소유한다 — 판정이 틀리면
        // in-process 폴백으로 넘어가지 못하고 그 자리에서 `Error` 로 죽는다.
        if (! ExecutionEnvironment::hasFunction('proc_open')) {
            return null;
        }

        // 고유 이름은 차단 가능한 `uniqid()` 가 아니라 `Str::random()` 으로 만든다 —
        // 이 경로는 무CLI 환경에서 웹 요청 안(in-process)으로도 도달한다.
        $manifestPath = storage_path(self::BUNDLED_MANIFEST_DIR.DIRECTORY_SEPARATOR.self::BUNDLED_MANIFEST_PREFIX.Str::random(16).'.json');
        File::ensureDirectoryExists(dirname($manifestPath));
        File::put($manifestPath, json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        try {
            $phpBinary = PhpBinaryResolver::resolve();
            $artisan = base_path('artisan');

            $command = [
                $phpBinary,
                $artisan,
                'core:execute-bundled-updates',
                '--manifest='.$manifestPath,
            ];
            $commandLine = implode(' ', array_map('escapeshellarg', $command)).' 2>&1';

            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];

            // ENV 합집합 + 업데이트 트리면 APP_VERSION·G7_UPDATE_IN_PROGRESS 고정 (공개 #145 F10 — 상속 env 의 옛 버전이
            // 자식의 config/hooks 캐시에 구워지지 않게 한다).
            // 상속 env 의 `getenv` 판정과 `$_SERVER` 폴백은 형제 러너(SubprocessCommandRunner::inheritedEnvironment)
            // 가 SSoT 로 갖는다 — 이 자리는 `proc_open` 가드 안쪽이라 「proc_open 은 되는데 getenv 만 막힌」
            // 조합에서 무가드 호출이 치명 종료한다. UpdateChildEnv::build() 가 그 러너를 경유한다.
            $env = UpdateChildEnv::build();

            // audit:allow spawn-after-vendor-swap-clears-package-manifest 이 spawn 은 vendor 를 바꾸지 않고,
            // 두 호출처가 모두 clearAllCaches() 뒤다 — CoreUpdateCommand Step 11(패키지 매니페스트 재생성)
            // 다음의 Step 12, ExecuteUpgradeStepsCommand 단독 실행의 캐시 정리 다음 단계. 따라서 자식이
            // 읽는 매니페스트는 이미 현재 vendor 기준으로 다시 만들어진 것이다.
            $process = proc_open($commandLine, $descriptors, $pipes, base_path(), $env);
            if (! is_resource($process)) {
                return null;
            }

            fclose($pipes[0]);

            $resultPayload = null;
            $resultPrefix = ExecuteBundledUpdatesCommand::RESULT_PREFIX;

            while (! feof($pipes[1])) {
                $line = fgets($pipes[1]);
                if ($line === false) {
                    continue;
                }
                $trimmed = rtrim($line);

                if (str_starts_with($trimmed, $resultPrefix)) {
                    $json = substr($trimmed, strlen($resultPrefix));
                    $decoded = json_decode($json, true);
                    if (is_array($decoded)) {
                        $resultPayload = $decoded;
                    }

                    continue; // 부모 콘솔에 노출 안 함
                }

                $this->line($trimmed);
            }

            fclose($pipes[1]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);

            return $this->bundledSpawnOutcome($resultPayload, $exitCode);
        } finally {
            if (File::exists($manifestPath)) {
                File::delete($manifestPath);
            }
        }
    }

    /**
     * spawn 자식의 결과 페이로드와 종료 코드로 일괄 업데이트 결과를 정합니다.
     *
     * 자식(`core:execute-bundled-updates`)은 대상이 0건이어도 정상 종료 경로에서 결과 줄(`[BUNDLED-RESULT]`)을 늘 출력한다.
     * 그러니 결과 줄이 없으면 종료 코드와 무관하게 결과를 알 수 없는 것이고, 실패 1건으로 센다 — 0/0 으로 두면 부모가
     * 성공으로 끝내 자동화 스크립트가 실패를 알 수 없다(비정상 종료 공개 #144, 정상 종료인데 결과 없음).
     *
     * @param  array<string, mixed>|null  $resultPayload  결과 줄에서 읽은 페이로드 (없으면 null)
     * @param  int  $exitCode  자식 종료 코드
     * @return array{success: int, failed: int, skipped?: int} 일괄 업데이트 결과
     */
    private function bundledSpawnOutcome(?array $resultPayload, int $exitCode): array
    {
        if ($resultPayload !== null) {
            return [
                'success' => (int) ($resultPayload['success'] ?? 0),
                'failed' => (int) ($resultPayload['failed'] ?? 0),
                'skipped' => (int) ($resultPayload['skipped'] ?? 0),
            ];
        }

        // 어느 항목까지 갱신됐는지 알 수 없다 — 화면에 실패 항목이 없으므로 무엇을 확인할지 알린다
        if ($exitCode !== 0) {
            // 결과를 못 남기고 비정상 종료한 자식(치명 오류·메모리 초과 등)
            Log::warning('번들 spawn 자식이 결과 페이로드 없이 비정상 종료 — 실패 1건으로 처리', ['exit_code' => $exitCode]);
            $this->warn(__('extensions.commands.bundled_update.child_aborted', ['code' => $exitCode]));
        } else {
            // 정상 종료인데 결과 줄이 없다(출력이 잘렸거나 결과 줄을 내지 않는 자식)
            Log::warning('번들 spawn 자식이 결과 페이로드 없이 정상 종료 — 실패 1건으로 처리', ['exit_code' => $exitCode]);
            $this->warn(__('extensions.commands.bundled_update.child_no_result'));
        }

        return ['success' => 0, 'failed' => 1];
    }

    /**
     * in-process fallback — proc_open 미지원 환경 전용.
     *
     * 기존 (beta.3) 흐름의 직접 호출 패턴 보존. 단 부모 메모리의 stale 코드로 인해
     * sync 메서드 누락 결함이 재현될 수 있으므로 spawn 가능 환경에서는 사용되지 않는다.
     *
     * 항목이 둘 이상이면 일괄 묶음 안에서 돌아 확장마다의 큐 워커 재시작을 미루고, 끝에서(실패가 있어도) 한 번 보낸다.
     * 하나뿐이면 종전대로 그 확장 자리에서 보낸다.
     *
     * @param  ModuleManager  $moduleManager  모듈 업데이트에 사용할 매니저
     * @param  PluginManager  $pluginManager  플러그인 업데이트에 사용할 매니저
     * @param  TemplateManager  $templateManager  템플릿 업데이트에 사용할 매니저
     * @param  array  $updates  collectBundledUpdates() 반환값
     * @param  array  $strategies  확장별 레이아웃 전략 (key: "{type}:{identifier}")
     * @param  bool  $rebuildSearchIndex  업데이트 후 검색 인덱스 재생성 여부
     * @return array{success: int, failed: int, skipped: int, has_updates: bool}
     */
    private function executeBulkUpdateInProcess(
        ModuleManager $moduleManager,
        PluginManager $pluginManager,
        TemplateManager $templateManager,
        array $updates,
        array $strategies,
        bool $rebuildSearchIndex = false,
    ): array {
        // proc_open 이 없는 서버: 확장마다 config·라우트 캐시를 다시 굽는 일회용 앱 부팅이 이 프로세스에 쌓이지 않도록
        // 재굽기를 끝에 한 번으로 모은다(그 사이 캐시를 읽는 새 프로세스는 뜰 수 없다). proc_open 은 있는데 자식을
        // 못 띄운 경우는 종전대로 항목마다 굽는다 — 그 사이 뜨는 composer 등이 옛 캐시로 부팅하지 않게.
        $run = ! ExecutionEnvironment::hasFunction('proc_open')
            ? fn () => ConfigCacheHelper::deferRebuilds(fn () => RouteCacheHelper::deferRebuilds(fn () => $this->runBulkUpdateItemsInProcess(
                $moduleManager, $pluginManager, $templateManager, $updates, $strategies, $rebuildSearchIndex,
            )))
            : fn () => $this->runBulkUpdateItemsInProcess($moduleManager, $pluginManager, $templateManager, $updates, $strategies, $rebuildSearchIndex);

        $batch = ExtensionBatchUpdateContext::begin(
            count($updates['modules'] ?? []) + count($updates['plugins'] ?? []) + count($updates['templates'] ?? []) + count($updates['lang_packs'] ?? []),
        );

        try {
            return ExtensionBatchUpdateContext::within($batch, $run);
        } finally {
            if ($batch->isBatch()) {
                app(ExtensionUpdateQueueListener::class)->restartAfterBatch($batch);
            }
        }
    }

    /**
     * {@see executeBulkUpdateInProcess()} 의 항목 반복 — 실패 항목은 이름과 다시 실행할 명령을 끝에 출력한다.
     *
     * @param  ModuleManager  $moduleManager  모듈 업데이트에 사용할 매니저
     * @param  PluginManager  $pluginManager  플러그인 업데이트에 사용할 매니저
     * @param  TemplateManager  $templateManager  템플릿 업데이트에 사용할 매니저
     * @param  array  $updates  collectBundledUpdates() 반환값
     * @param  array  $strategies  확장별 레이아웃 전략 (key: "{type}:{identifier}")
     * @param  bool  $rebuildSearchIndex  업데이트 후 검색 인덱스 재생성 여부
     * @return array{success: int, failed: int, skipped: int, has_updates: bool}
     */
    private function runBulkUpdateItemsInProcess(
        ModuleManager $moduleManager,
        PluginManager $pluginManager,
        TemplateManager $templateManager,
        array $updates,
        array $strategies,
        bool $rebuildSearchIndex,
    ): array {
        $success = 0;
        $failed = 0;
        $failedItems = [];
        // 잠금 저장소 장애로 멈췄는지 — 처리한 항목 수로 남은(건너뛴) 항목 수를 센다(공개 #161 D8)
        $aborted = false;
        $attempted = 0;

        // 모듈·플러그인은 한 목록으로 서로의 의존 순서를 따른다 — 프로세스 분리 경로(core:execute-bundled-updates)와 같은 정렬.
        // 목록은 DB 조회 순서라 같은 종류 안의 의존 순서도 여기서 맞춘다.
        $extensionOrder = ExtensionDependencyOrder::orderModulesAndPlugins(
            $updates['modules'] ?? [],
            $updates['plugins'] ?? [],
            [ExecuteBundledUpdatesCommand::class, 'bundledDependencyKeys']
        );
        foreach ($extensionOrder['cycles'] as $cycle) {
            $this->warn(__('extensions.commands.bundled_update.dependency_cycle', ['cycle' => implode(' → ', $cycle)]));
        }

        foreach ($extensionOrder['ordered'] as $node) {
            $id = (string) $node['entry']['identifier'];
            $type = $node['type'];
            $strategy = $strategies[($type === 'module' ? 'modules' : 'plugins').":{$id}"] ?? 'overwrite';
            $attempted++;
            $this->line($type === 'module'
                ? __('extensions.commands.bundled_update.running_items.module', ['identifier' => $id, 'strategy' => $strategy])
                : __('extensions.commands.bundled_update.running_items.plugin', ['identifier' => $id, 'strategy' => $strategy]));
            try {
                $result = $type === 'module'
                    ? $moduleManager->updateModule($id, true, null, VendorMode::Auto, $strategy, null, 'bundled')
                    : $pluginManager->updatePlugin($id, true, null, VendorMode::Auto, $strategy, null, 'bundled');
                $this->lineLayoutSyncSummary($result);
                $this->lineSettingsSyncSummary($result);
                $this->renderDependencyWarnings($result, '  ');
                $success++;
            } catch (ExtensionOperationLockUnavailableException $e) {
                // 잠금 저장소 장애 — 남은 항목도 같은 오류로 하나씩 실패하므로 여기서 멈추고 끝에서 한 번만 알린다(공개 #161 D8)
                $failed++;
                $aborted = true;
                Log::error('번들 일괄 업데이트 중단 — 작업 잠금 저장소 오류', ['type' => $type, 'id' => $id]);
                break;
            } catch (\Throwable $e) {
                $failed++;
                $failedItems[] = ['type' => $type, 'identifier' => $id, 'strategy' => $strategy, 'reason' => $e->getMessage()];
                $this->warn(__('extensions.commands.bundled_update.item_failed', ['message' => $e->getMessage()]));
                Log::error('번들 일괄 업데이트 실패', ['type' => $type, 'id' => $id, 'error' => $e->getMessage()]);
            }
        }

        foreach ($aborted ? [] : $updates['templates'] as $t) {
            $id = $t['identifier'];
            $attempted++;
            $strategy = $strategies["templates:{$id}"] ?? 'overwrite';
            $this->line(__('extensions.commands.bundled_update.running_items.template', ['identifier' => $id, 'strategy' => $strategy]));
            try {
                $result = $templateManager->updateTemplate($id, true, null, $strategy, 'bundled');
                $this->lineLayoutSyncSummary($result);
                $this->lineSettingsSyncSummary($result);
                $this->renderDependencyWarnings($result, '  ');
                $success++;
            } catch (ExtensionOperationLockUnavailableException $e) {
                // 잠금 저장소 장애 — 남은 항목도 같은 오류로 하나씩 실패하므로 여기서 멈추고 끝에서 한 번만 알린다(공개 #161 D8)
                $failed++;
                $aborted = true;
                Log::error('번들 일괄 업데이트 중단 — 작업 잠금 저장소 오류', ['type' => 'template', 'id' => $id]);
                break;
            } catch (\Throwable $e) {
                $failed++;
                $failedItems[] = ['type' => 'template', 'identifier' => $id, 'strategy' => $strategy, 'reason' => $e->getMessage()];
                $this->warn(__('extensions.commands.bundled_update.item_failed', ['message' => $e->getMessage()]));
                Log::error('번들 일괄 업데이트 실패', ['type' => 'template', 'id' => $id, 'error' => $e->getMessage()]);
            }
        }

        $langPackService = app(LanguagePackService::class);
        foreach ($aborted ? [] : ($updates['lang_packs'] ?? []) as $lp) {
            $id = $lp['identifier'];
            $attempted++;
            $this->line(__('extensions.commands.bundled_update.running_items.lang_pack', ['identifier' => $id]));
            try {
                $pack = $langPackService->findByIdentifier($id);
                if (! $pack) {
                    throw new \RuntimeException(__('language_packs.errors.identifier_not_found', ['identifier' => $id]));
                }
                $langPackService->performUpdate($pack, true);
                $success++;
            } catch (ExtensionOperationLockUnavailableException $e) {
                // 잠금 저장소 장애 — 남은 항목도 같은 오류로 하나씩 실패하므로 여기서 멈추고 끝에서 한 번만 알린다(공개 #161 D8)
                $failed++;
                $aborted = true;
                Log::error('번들 일괄 업데이트 중단 — 작업 잠금 저장소 오류', ['type' => 'lang_pack', 'id' => $id]);
                break;
            } catch (\Throwable $e) {
                $failed++;
                $failedItems[] = ['type' => 'lang_pack', 'identifier' => $id, 'strategy' => null, 'reason' => $e->getMessage()];
                $this->warn(__('extensions.commands.bundled_update.item_failed', ['message' => $e->getMessage()]));
                Log::error('번들 일괄 업데이트 실패', ['type' => 'lang_pack', 'id' => $id, 'error' => $e->getMessage()]);
            }
        }

        $totalItems = count($extensionOrder['ordered']) + count($updates['templates'] ?? []) + count($updates['lang_packs'] ?? []);
        $skipped = $aborted ? max(0, $totalItems - $attempted) : 0;

        $this->newLine();
        $this->info(__('extensions.commands.bundled_update.completed', ['success' => $success, 'failed' => $failed]));
        ExecuteBundledUpdatesCommand::renderFailedItems($this, $failedItems);
        if ($aborted) {
            $this->error(trans_count('extensions.commands.bundled_update.lock_unavailable_aborted', ['count' => $skipped]));
        }

        // 잠금 저장소 장애로 멈췄으면 검색 인덱스 재생성도 하지 않는다 — 확장 갱신이 끝나지 않았다
        $this->runSearchIndexRebuildIfRequested($rebuildSearchIndex && ! $aborted);

        return [
            'success' => $success,
            'failed' => $failed,
            'skipped' => $skipped,
            'has_updates' => true,
        ];
    }

    /**
     * 검색 인덱스 재생성 여부를 운영자에게 확인합니다.
     *
     * 재생성은 인덱스 잠금 또는 전체 재색인을 유발하므로 기본값은 "아니오" 입니다.
     * `--force` (무인 실행) 시에도 묻지 않고 수행하지 않습니다 — 무인 실행이
     * 대용량 테이블을 잠그는 일이 없어야 합니다. 필요하면 `core:update
     * --rebuild-search-index` 로 명시하거나 이후 `search:index --repair` 를 실행합니다.
     *
     * @param  bool  $force  강제(무인) 실행 여부
     * @return bool 재생성 수행 여부
     */
    private function askRebuildSearchIndex(bool $force): bool
    {
        // 커맨드가 옵션으로 이미 선택을 받았으면 그대로 따른다
        if ($this->hasOption('rebuild-search-index') && (bool) $this->option('rebuild-search-index')) {
            return true;
        }

        // 선택 질문 — `--yes` 는 확인 질문에만 답하므로 재생성을 켜지 않는다. 질문을 띄울 수 없으면 기본값(아니오)
        if ($force || ! $this->canShowPrompt()) {
            return false;
        }

        $manager = app(SearchIndexMaintenanceManager::class);

        // 점검을 제공하지 않는 엔진에서는 물을 것이 없다
        if (! $manager->hasMaintainer() || $manager->unavailableReason() !== null) {
            return false;
        }

        $this->newLine();
        $this->line('  '.__('search.index.rebuild_cost_warning'));

        return $this->optionalConfirm(__('search.index.rebuild_after_bulk_confirm'), false);
    }

    /**
     * 요청이 있었으면 검색 인덱스를 재생성합니다.
     *
     * @param  bool  $requested  재생성 요청 여부
     * @return void 반환값 없음
     */
    private function runSearchIndexRebuildIfRequested(bool $requested): void
    {
        if (! $requested) {
            return;
        }

        $report = app(SearchIndexMaintenanceManager::class)->repairStale();

        $this->newLine();
        $this->info(__('extensions.commands.bundled_update.search_index_result', ['summary' => $report->summary()]));

        foreach ($report->failed as $identifier => $message) {
            $this->warn('  '.__('search.index.rebuild_failed_item', ['index' => $identifier, 'error' => $message]));
        }

        // 재생성으로 고쳐지지 않는 손상은 표 재구축 명령을 안내한다(실행하지 않음)
        foreach ($report->adviceLines() as $line) {
            $this->warn('  '.$line);
        }
    }
}
