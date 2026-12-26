<?php

namespace App\Console\Commands\Core;

use App\Console\Commands\Concerns\HandlesPackageIntegrity;
use App\Console\Commands\Core\Concerns\BundledExtensionUpdatePrompt;
use App\Console\Commands\Core\Concerns\BundledSourcePlacementPrompt;
use App\Console\Commands\Traits\HasUnifiedConfirm;
use App\Console\Commands\Traits\LocalizesDescription;
use App\Console\Commands\Traits\ReportsLifecycleWarnings;
use App\CoreUpdate\CoreUpdatePreflight;
use App\Exceptions\ExtensionOperationLockException;
use App\Exceptions\InsufficientDiskSpaceException;
use App\Exceptions\PackageIntegrityException;
use App\Exceptions\UpgradeHandoffException;
use App\Execution\SubprocessCommandRunner;
use App\Extension\CoreVersionChecker;
use App\Extension\Custom\CustomPackageConflictChecker;
use App\Extension\Custom\CustomUpdatePreflight;
use App\Extension\Custom\CustomVendorService;
use App\Extension\Helpers\BundledShippedManifest;
use App\Extension\Helpers\CoreBackupHelper;
use App\Extension\Helpers\ExtensionOperationLock;
use App\Extension\Helpers\FilePermissionHelper;
use App\Extension\Helpers\StorageLinkHelper;
use App\Extension\Integrity\PackageIntegrityOptions;
use App\Extension\Integrity\PackageSignatureVerifier;
use App\Extension\Integrity\PackageVerification;
use App\Extension\ModuleManager;
use App\Extension\PluginManager;
use App\Extension\TemplateManager;
use App\Extension\Traits\ClearsTemplateCaches;
use App\Extension\Vendor\Exceptions\VendorInstallException;
use App\Extension\Vendor\VendorMode;
use App\Services\Core\BundledSourcePlanner;
use App\Services\Core\PhpRequirementPreflight;
use App\Services\CoreUpdateService;
use App\Support\ComposerInstallInfo;
use App\Support\ConfigCacheHelper;
use App\Support\DiskSpace\DiskSpaceGuard;
use App\Support\ExecutionEnvironment;
use App\Support\HookCacheFreshProcess;
use App\Support\PackageManifestCacheHelper;
use App\Support\PhpBinaryResolver;
use App\Support\RouteCacheHelper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CoreUpdateCommand extends Command
{
    use BundledExtensionUpdatePrompt;
    use BundledSourcePlacementPrompt;
    use ClearsTemplateCaches;
    use HandlesPackageIntegrity;
    use HasUnifiedConfirm;
    use LocalizesDescription;
    use ReportsLifecycleWarnings;

    protected $signature = 'core:update
        {--y|yes : 진행 확인을 「예」로 처리 (cron·CI·원격 명령처럼 확인에 답할 수 없는 실행용. 없으면 그런 실행은 사유를 출력하고 실패 코드로 끝남)}
        {--force : 버전 비교 없이 강제 업데이트 (진행 확인은 건너뛰지 않음 — --yes 참조)}
        {--no-backup : 백업 생성 건너뛰기}
        {--prune : 코어가 제거한 파일 정리 + targets 전체 덮어쓰기(기존 방식). 미지정 시 코어가 실제 변경/추가한 파일만 적용하고 나머지는 보존}
        {--no-maintenance : 유지보수 모드 활성화 건너뛰기}
        {--local : 로컬 코드베이스를 업데이트 소스로 사용 (GitHub 스킵)}
        {--source= : 수동 업데이트용 소스 디렉토리 경로 (GitHub 다운로드 대신 지정 디렉토리 사용)}
        {--zip= : 수동 업데이트용 ZIP 파일 경로 (GitHub 다운로드 대신 지정 ZIP 추출 사용)}
        {--allow-unsigned : 서명되지 않은 배포본(또는 이 서버에서 서명을 검증할 수 없는 배포본)을 확인 없이 계속 — 답할 수 없는 실행은 이 옵션이 없으면 실패. --yes·--force 는 이 확인을 대신하지 않음. 환경설정 「미서명 패키지 차단」이 켜져 있으면 무시}
        {--signature= : --zip 의 서명 파일(.sig.json) 경로 — 생략하면 ZIP 옆에서 <ZIP 이름>.sig.json, 없으면 <.zip 을 뺀 이름>.sig.json(릴리스 자산 이름, 7.2.1+) 순으로 찾아 씀}
        {--vendor-mode=auto : vendor 설치 모드 (auto|composer|bundled)}
        {--bundled-sources= : 설치되지 않았고 이 프로젝트에도 없는 공식 번들 소스 처리 (none|all|식별자 목록, 쉼표 구분, type:id 허용). 미지정 시 대화형은 묻고 비대화형은 none}
        {--rebuild-search-index : 번들 확장 일괄 업데이트 후 색인이 누락된 검색 인덱스를 재생성 (인덱스가 잠기거나 재색인됩니다 — 운영 중에는 유지보수 시간에 수행하세요)}';

    private const TOTAL_STEPS = 11;

    /**
     * 재동기화 등 부분 실패 경고는 표로만 보이고 종료코드는 바꾸지 않습니다 — 끝난 업데이트를 자동화 스크립트가 실패로 보지 않게.
     *
     * @return bool 늘 false
     */
    protected function lifecycleWarningsChangeExitCode(): bool
    {
        return false;
    }

    /**
     * 커맨드를 실행합니다.
     *
     * @param  CoreUpdateService  $service  코어 업데이트 서비스
     * @return int 종료 코드
     */
    public function handle(CoreUpdateService $service): int
    {
        // 같은 디스크를 동시에 바꾸는 두 실행은 서로의 백업을 파괴한다 — 한쪽이 이미
        // 신 버전으로 바꾼 디스크를 다른 쪽이 「업데이트 이전 스냅샷」이라며 백업하고,
        // 먼저 끝난 쪽이 아직 쓰고 있는 백업을 지운다. 그 뒤 남은 쪽이 실패하면 되돌릴
        // 것이 없다. 본문에 반환 지점이 여럿이라 `finally` 로 해제를 보장한다
        // (제품 결정 2026-08-26).
        if (! $service->acquireRunLock()) {
            $this->error((string) __('settings.core_update.already_running'));

            return Command::FAILURE;
        }

        // 잠금을 **쓸 수 없어** 보호 없이 진행하는 경우가 있다(읽기 전용 storage 등).
        // 그 경로는 `true` 를 돌려주므로 위 분기로는 구분되지 않고, 종전에는 사유가
        // 로그 파일에만 남아 운영자 화면에 아무 표시가 없었다 — 두 창에서 동시에 눌러
        // 백업이 서로 파괴되는 상태(잠금을 넣은 바로 그 사유)가 무경고로 재현된다.
        foreach (CoreUpdateService::takeRunLockWarnings() as $warning) {
            $this->warn('⚠ '.$warning);
        }

        // 지난 실행이 남긴 번들 출하 목록 사본을 버린다 — 이번 실행이 파일 적용 전에 실패해 되돌릴 때 목록이 후퇴하지 않게.
        BundledShippedManifest::beginRun();

        try {
            return $this->runUpdate($service);
        } finally {
            $service->releaseRunLock();
        }
    }

    /**
     * 코어 업데이트 본문을 실행합니다 (잠금은 `handle()` 이 보유).
     *
     * @param  CoreUpdateService  $service  코어 업데이트 서비스
     * @return int 종료 코드
     */
    protected function runUpdate(CoreUpdateService $service): int
    {
        // 코어 업데이트 진행 플래그: 업데이트 중에는 일시적 버전 불일치로 인한 자동 비활성화를
        // 차단해야 한다 (CoreServiceProvider::validateAndDeactivateIncompatibleExtensions 및
        // spawn 자식이 모두 이 플래그를 감지). 커맨드 종료 시 프로세스 env 도 함께 소멸하므로
        // 정리 로직 불필요.
        $_ENV['G7_UPDATE_IN_PROGRESS'] = '1';
        $_SERVER['G7_UPDATE_IN_PROGRESS'] = '1';

        // `putenv` 는 하드닝 프로필의 표준 차단 대상이다. 막힌 환경에서 무가드로 부르면
        // 업데이트가 시작하자마자 `Error` 로 죽는다 — 위 두 줄이 이미 같은 사실을 심었고
        // 소비처(`CoreServiceProvider::isCoreUpdateInProgress`)도 그 둘을 먼저 본다.
        if (ExecutionEnvironment::hasFunction('putenv')) {
            putenv('G7_UPDATE_IN_PROGRESS=1');
        }

        $backupPath = null;
        $maintenanceEnabled = false;
        // 점검 모드를 켜려고 시도했는지 + 시작 전에 이미 점검 중이었는지 (F7, 7.2.3) — 켜기가 예외를 던져도 down 파일이
        // 생겼을 수 있다. 시작 전부터 운영자가 켜 둔 점검 모드는 실패 정리가 풀지 않는다.
        $maintenanceAttempted = false;
        $wasDownBefore = app()->isDownForMaintenance();
        // 사이트 파일이나 번들 기록을 처음 바꾸기 직전에 true — 그 전의 실패는 「바뀐 것 없음」으로 정리한다(F5, 7.2.3)
        $siteChanged = false;
        $fromVersion = CoreVersionChecker::getCoreVersion();
        $toVersion = $fromVersion;
        $secret = null;
        $logEntries = [];
        $ownershipSnapshot = [];
        // 공식 번들 배치 판정(공개 #146) — 설치·디스크에 있는 번들과 그 의존만 갱신, 나머지는 운영자 선택
        $bundledPlan = null;
        $bundledRecordBackup = null;
        $bundledRecordWritten = false;
        // 파일 적용 단계가 출력한 루트 진입·보호 파일·서버 설정 조각 안내 — 되돌리면 더는 사실이 아니므로 그 사실을 알린다
        $applyRootFileWarnings = [];
        $planner = app(BundledSourcePlanner::class);
        $bundledOption = is_string($this->option('bundled-sources')) ? $this->option('bundled-sources') : null;
        // PHP 확장 사전점검(공개 #151 D9) — --source/--zip 은 유지보수 전, 그 밖에는 Step 4 다운로드 직후
        $phpPreflight = app(PhpRequirementPreflight::class);
        $phpPreflightDone = false;

        $log = function (string $message) use (&$logEntries) {
            // audit:allow datetime-display-user-timezone reason: 서버 로그·리포트 파일 — UTC 기록
            $logEntries[] = '['.date('H:i:s').'] '.$message;
        };

        $this->warnIfFileOwnerMismatch($log);
        $this->reportRunningPhp($log);

        $sourceDir = $this->option('source');
        $zipPath = $this->option('zip');
        $coreLock = null;
        // 진행 막대는 확인 질문 뒤에 만들어진다 — 그 전에 예외가 나도 catch 가 원래 오류를 가리지 않게 미리 비워 둔다
        $bar = null;
        // 「확정」 = 새 버전 기록과 백업 삭제가 끝난 뒤. 이 뒤의 실패는 되돌릴 것이 없으므로 복원하지 않는다
        $committed = false;
        // 확정 뒤 어느 마무리 단계에 있는지 (실패 안내에 쓴다)
        $stage = 'finalize';
        $updateLogSaved = false;
        $pendingPath = null;
        $onProgress = null;

        try {
            // 코어 업데이트는 한 번에 하나만 — 두 곳에서 동시에 돌리면 먼저 끝난 쪽이 유지보수 모드를 풀어 교체 중인 사이트가
            // 열리고 스텝이 두 번 돌았다(공개 #161 S5). 유지보수 진입 전이라 거절해도 정리할 것이 없다. 잠금 저장소 오류면 시작하지
            // 않는다. 이 지역 변수가 handle() 을 빠져나갈 때 풀린다. 자식 프로세스(업그레이드 스텝·번들 일괄 업데이트)는 잡지 않는다.
            try {
                $coreLock = ExtensionOperationLock::acquireCore();
            } catch (ExtensionOperationLockException $e) {
                $this->error($e->getMessage());

                return Command::FAILURE;
            }

            // --source 와 --zip 동시 지정 금지
            if ($sourceDir && $zipPath) {
                $this->error(__('settings.core_update.console.source_zip_conflict'));

                return Command::FAILURE;
            }
            if (($sourceDir || $zipPath) && $this->option('local')) {
                $this->error(__('settings.core_update.console.local_source_conflict'));

                return Command::FAILURE;
            }

            // --zip 옵션 검증 (zip 은 ZipArchive/unzip 추출이 필요하므로 시스템 요구사항 검증 대상)
            if ($zipPath) {
                $resolvedZip = realpath($zipPath);
                if (! $resolvedZip || ! is_file($resolvedZip)) {
                    $this->error(__('settings.core_update.console.zip_not_found', ['path' => $zipPath]));

                    return Command::FAILURE;
                }
                $zipPath = $resolvedZip;
            }

            // 패키지 무결성 선택(--allow-unsigned·--signature) — 서명 파일이 없으면 시작하지 않는다(7.2.0)
            $integrityOptions = $this->packageIntegrityOptionsFromInput();
            if ($integrityOptions === null) {
                return Command::FAILURE;
            }
            $zipVerification = null;

            // --bundled-sources 문법(유형명) 검사 — 유지보수 모드 전에 실패시킨다
            try {
                $planner->resolveSelection(null, $bundledOption);
            } catch (\InvalidArgumentException $selectionError) {
                $this->error($selectionError->getMessage());

                return Command::FAILURE;
            }

            // ── 시스템 요구사항 검증 (--source / --local 모드에서는 스킵, --zip 은 필요) ──
            if (! $sourceDir && ! $this->option('local')) {
                $requirements = $service->checkSystemRequirements();
                if (! $requirements['valid']) {
                    $this->error(__('settings.core_update.system_requirements_failed'));
                    foreach ($requirements['errors'] as $error) {
                        $this->error("  - {$error}");
                    }
                    $this->newLine();
                    $this->info(__('settings.core_update.manual_update_guide', ['command' => PhpBinaryResolver::artisanCommand('core:update')]));

                    return Command::FAILURE;
                }

                $log('사용 가능한 추출 방법: '.implode(', ', $requirements['available_methods']));
            }

            // --source 옵션 검증
            if ($sourceDir) {
                $sourceDir = realpath($sourceDir);
                if (! $sourceDir || ! is_dir($sourceDir)) {
                    $this->error(__('settings.core_update.console.source_not_found', ['path' => $this->option('source')]));

                    return Command::FAILURE;
                }
                $log("수동 업데이트 모드: 소스 디렉토리 = {$sourceDir}");
            }

            if ($zipPath) {
                $log("수동 업데이트 모드: ZIP 파일 = {$zipPath}");
            }

            // ── Step 1: 업데이트 확인 (프로그레스바 없이) ──
            $this->info(__('settings.core_update.step_check').'...');
            $log('업데이트 확인 시작');

            if ($sourceDir || $this->option('local') || $zipPath) {
                // --source / --local / --zip 모드: GitHub 스킵, 소스의 버전 읽기
                if ($sourceDir) {
                    $sourceConfigPath = $sourceDir.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'app.php';
                    if (file_exists($sourceConfigPath)) {
                        // env() 호출을 우회하여 소스의 default 버전값을 직접 파싱
                        $configContent = file_get_contents($sourceConfigPath);
                        if (preg_match("/['\"]version['\"]\s*=>\s*env\s*\(\s*['\"]APP_VERSION['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*\)/", $configContent, $versionMatch)) {
                            $toVersion = $versionMatch[1];
                        } else {
                            $sourceConfig = include $sourceConfigPath;
                            $toVersion = $sourceConfig['version'] ?? $fromVersion;
                        }
                    }
                    $log("수동 업데이트 모드: {$fromVersion} → {$toVersion}");
                } elseif ($zipPath) {
                    // --zip 모드: 버전은 추출 후에만 확인 가능. 일단 fromVersion 유지하고 Step 4 다운로드 후 재판별.
                    $toVersion = $fromVersion;
                    $log("ZIP 업데이트 모드: 버전은 추출 후 판별 ({$zipPath})");
                } else {
                    // --local 모드: 현재 코드베이스의 config/app.php에서 버전을 직접 파싱
                    $localConfigPath = base_path('config'.DIRECTORY_SEPARATOR.'app.php');
                    $configContent = file_get_contents($localConfigPath);
                    if (preg_match("/['\"]version['\"]\s*=>\s*env\s*\(\s*['\"]APP_VERSION['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*\)/", $configContent, $versionMatch)) {
                        $toVersion = $versionMatch[1];
                    }
                    $log("로컬 모드: {$fromVersion} → {$toVersion}");
                }
            } else {
                $updateInfo = $service->checkForUpdates();
                $toVersion = $updateInfo['latest_version'];

                if (! empty($updateInfo['check_failed'])) {
                    $this->error(__('settings.core_update.console.check_failed', ['error' => $updateInfo['error'] ?? __('settings.core_update.unknown_error')]));

                    return Command::FAILURE;
                }

                if (! $updateInfo['update_available'] && ! $this->option('force')) {
                    $this->info(__('settings.core_update.console.already_latest', ['version' => $fromVersion]));

                    return Command::SUCCESS;
                }
            }

            // 사용자 확인
            $this->newLine();
            $this->info(__('settings.core_update.console.current_version', ['version' => $fromVersion]));
            if ($zipPath) {
                $this->info(__('settings.core_update.console.target_version_pending'));
            } else {
                $this->info(__('settings.core_update.console.target_version', ['version' => $toVersion]));
            }
            $this->newLine();

            // 확인에 답할 수 없는 실행(cron·CI·원격 명령·--no-interaction)은 종전에 기본값 「아니오」로
            // 아무 출력 없이 0 으로 끝나 자동화가 성공으로 읽었다. 그런 실행은 사유와 --yes 안내를 남기고
            // 실패로 끝낸다. 대화형에서 운영자가 직접 「아니오」를 답한 취소는 의도이므로 종전대로 0 이다.
            if (! $this->option('yes')) {
                if (! $this->canAnswerConfirmation()) {
                    return $this->refuseUnanswerableConfirmation(
                        __('settings.core_update.console.confirm_unavailable'),
                        __('settings.core_update.console.confirm_unavailable_hint', ['command' => PhpBinaryResolver::artisanCommand('core:update --yes')]),
                    );
                }

                if (! $this->unifiedConfirm(__('settings.core_update.console.confirm_update'), false)) {
                    return $this->confirmAbortExitCode();
                }
            }

            // ── 공식 번들 배치 판정 (공개 #146 D6) ──
            // --source/--local 은 디렉토리, --zip 은 풀지 않고 목록만 읽어 유지보수 모드 전에 묻는다.
            // GitHub 다운로드 경로와 zip 목록을 못 읽은 경우는 Step 4 직후(유지보수 중)에 묻는다.
            $earlyInventory = null;
            if ($sourceDir) {
                $earlyInventory = $planner->readInventoryFromDirectory($sourceDir);
            } elseif ($this->option('local')) {
                $earlyInventory = $planner->readInventoryFromDirectory(base_path());
            } elseif ($zipPath) {
                $earlyInventory = $planner->readInventoryFromZip($zipPath);
                if ($earlyInventory === null) {
                    $this->line(__('settings.bundled_sources.inventory_deferred'));
                }
            }

            if ($earlyInventory !== null) {
                try {
                    $bundledPlan = $this->decideBundledPlacement($planner, $earlyInventory, $bundledOption, false, $log);
                } catch (\InvalidArgumentException $selectionError) {
                    $this->error($selectionError->getMessage());

                    return Command::FAILURE;
                }
            }

            // ── custom 자리 사전 검사 ──
            // 배포본이 custom 예약 자리에 파일을 싣거나 개발자 패키지(custom/composer.lock)가 새 코어와 맞지 않으면
            // 유지보수 모드·백업·파일 적용 전에 멈춘다. --source 는 디렉터리, --zip 은 풀지 않고 읽는다.
            // GitHub 다운로드·zip 을 못 읽은 경우는 Step 4 직후에 같은 검사를 한다. --local 은 배포본이 아니라
            // 현재 작업본(개발자 custom 파일 포함)을 복제하므로 예약 자리 검사 대상이 아니다.
            $customPreflightDone = (bool) $this->option('local');
            if ($sourceDir || $zipPath) {
                $preflight = app(CustomUpdatePreflight::class);
                $preflightResult = $sourceDir ? $preflight->inspectDirectory($sourceDir) : $preflight->inspectZip($zipPath);
                if ($preflightResult !== null) {
                    $customPreflightDone = true;
                    if (CustomUpdatePreflight::blocks($preflightResult)) {
                        // --zip 은 아직 풀지 않아 $toVersion 이 현재 버전이다 — zip 안 버전으로 알려야 관리자 확인 창이
                        // 같은 새 버전의 중단 기록으로 알아본다.
                        if ($zipPath) {
                            $toVersion = CustomUpdatePreflight::readVersionFromZip($zipPath) ?? $toVersion;
                        }
                        $this->reportCustomPreflightBlock($preflightResult, $toVersion, $log);
                        $this->saveUpdateLog($logEntries, $fromVersion, $toVersion, false);

                        return Command::FAILURE;
                    }
                }
            }

            // ── PHP 확장 사전점검 (공개 #151 D9) — 새 코어 필수 확장이 없으면 유지보수 모드 전에 멈춘다 ──
            $earlyPhpResult = $sourceDir ? $phpPreflight->inspectDirectory($sourceDir) : ($zipPath ? $phpPreflight->inspectZip($zipPath) : null);
            if ($earlyPhpResult !== null) {
                $phpPreflightDone = true;
                if ($this->reportPhpRequirementPreflight($earlyPhpResult, $log)) {
                    $this->saveUpdateLog($logEntries, $fromVersion, $toVersion, false);

                    return Command::FAILURE;
                }
            }

            // ── 패키지 서명 검증 (7.2.0) — 유지보수 모드 전에 멈춘다 ──
            // --zip 은 해제 전 바이트를 검증하고, GitHub 다운로드는 릴리스의 서명 자산 유무로 미서명 정책을 먼저 묻는다
            // (실제 검증은 내려받은 뒤). --source·--local 은 배포 패키지가 아니라 운영자가 둔 디렉토리라 대상이 아니다.
            if ($zipPath || (! $sourceDir && ! $this->option('local'))) {
                try {
                    $integrityOptions = $this->runWithIntegrityConsent(function (PackageIntegrityOptions $integrity) use ($service, $zipPath, $toVersion, &$zipVerification) {
                        if ($zipPath) {
                            $zipVerification = $service->verifyCoreZipIntegrity($zipPath, $integrity);
                        } else {
                            $service->preflightReleaseIntegrity($toVersion, $integrity);
                        }

                        return $integrity;
                    }, $integrityOptions);
                } catch (PackageIntegrityException $e) {
                    $this->error($e->getMessage());
                    $log('패키지 서명 검증으로 중단: '.$e->integrityCode);
                    $this->saveUpdateLog($logEntries, $fromVersion, $toVersion, false);

                    return Command::FAILURE;
                } catch (\RuntimeException $e) {
                    // 서명 파일을 읽지 못함 등 — 유지보수 모드 전이라 정리할 것이 없다(진행 표시줄도 아직 없다)
                    $this->error($e->getMessage());
                    $log('패키지 서명 검증 실패: '.$e->getMessage());
                    $this->saveUpdateLog($logEntries, $fromVersion, $toVersion, false);

                    return Command::FAILURE;
                }

                if ($zipVerification !== null) {
                    $this->renderPackageIntegrity($zipVerification->toArray());
                }
            }

            // Step 2~10 프로그레스바 (9단계)
            $remainingSteps = self::TOTAL_STEPS - 1;
            $bar = $this->output->createProgressBar($remainingSteps);
            $bar->setFormat(' %current%/%max% [%bar%] %message%');
            // 시작 전에 첫 단계 이름을 넣는다 — 문구 없이 시작하면 첫 줄에 자리표시(%message%)가 그대로 찍힌다
            $bar->setMessage(__('settings.core_update.step_validate_pending'));
            $bar->start();

            $onProgress = function (?string $step, ?string $detail) use ($bar) {
                if ($detail) {
                    $bar->setMessage($detail);
                }
                $bar->display();
            };
            // 진행 콜백마다(30초 간격) 코어 잠금을 늘린다 — 오래 걸리는 다운로드·vendor 설치 중 잠금이 만료되지 않게 한다
            $onProgress = $coreLock->wrapProgress($onProgress);

            // ── Step 2: _pending 경로 검증 ──
            $bar->setMessage(__('settings.core_update.step_validate_pending'));
            $coreLock?->keepAlive();
            $bar->advance();
            $log('_pending 경로 검증');

            $validation = $service->validatePendingPath();
            if (! $validation['valid']) {
                $bar->finish();
                $this->newLine(2);
                $this->error(__('settings.core_update.console.pending_invalid'));
                foreach ($validation['errors'] as $error) {
                    $this->error("  - {$error}");
                }
                $this->info(__('settings.core_update.console.pending_path', ['path' => $validation['path']]));
                $this->info(__('settings.core_update.console.pending_owner', [
                    'owner' => $validation['owner'],
                    'group' => $validation['group'],
                    'permissions' => $validation['permissions'],
                ]));

                return Command::FAILURE;
            }

            // ── 공간 검사 (F23, 7.2.3) — 점검 모드 전. 종전에는 웹 착수만 공간을 쟀고 콘솔은 백업·해제 도중 쿼터에 걸려 엉뚱한
            //    오류로 멈췄다. 부족하면 점검 모드에 들어가지 않고 끝낸다(아무것도 바꾸지 않았다)
            $disk = app(CoreUpdatePreflight::class)->checkDiskSpace(true);
            $log(sprintf('공간 검사: %s (여유 %s, 필요 %s%s, 기준 %s)',
                $disk['ok'] ? '통과' : '부족',
                $disk['free_bytes'] === null ? '측정 불가' : DiskSpaceGuard::humanBytes((int) $disk['free_bytes']),
                DiskSpaceGuard::humanBytes((int) ($disk['required_bytes'] ?? 0)),
                ($disk['estimated'] ?? false) ? ', 추정치' : '',
                (string) ($disk['source'] ?? 'disk'),
            ));
            if (! $disk['ok']) {
                $bar->finish();
                $this->newLine(2);
                $spaceError = new InsufficientDiskSpaceException(
                    (int) ($disk['required_bytes'] ?? 0),
                    $disk['free_bytes'] === null ? null : (int) $disk['free_bytes'],
                    storage_path(),
                    app(DiskSpaceGuard::class)->reclaimableBytes(),
                );
                $this->error('❌ '.$spaceError->getMessage());
                $this->line(__('settings.core_update.console.disk_insufficient_unchanged'));
                $this->saveUpdateLog($logEntries, $fromVersion, $toVersion, false);

                return Command::FAILURE;
            }
            if (! $disk['measurable']) {
                $this->warn(__('settings.core_update.console.disk_unmeasurable'));
            }

            // ── Step 3: Maintenance 모드 ──
            $bar->setMessage(__('settings.core_update.step_maintenance'));
            $coreLock?->keepAlive();
            $bar->advance();

            if (! $this->option('no-maintenance')) {
                $maintenanceAttempted = true;
                $secret = $service->enableMaintenanceMode();
                $maintenanceEnabled = true;
                // 우회 비밀값은 업데이트 기록 파일에 남기지 않는다(저장소 폴더의 로그는 보호 규칙이
                // 빠진 웹 서버에서 그대로 열린다). 실패 시 터미널 안내만 값을 보여 준다.
                $log('유지보수 모드 활성화');
            }

            // ── Step 4: 다운로드 ──
            if ($sourceDir) {
                $bar->setMessage(__('settings.core_update.console.progress.validate_source'));
            } elseif ($zipPath) {
                $bar->setMessage(__('settings.core_update.console.progress.extract_zip'));
            } elseif ($this->option('local')) {
                $bar->setMessage(__('settings.core_update.console.progress.copy_local'));
            } else {
                $bar->setMessage(__('settings.core_update.step_download'));
            }
            $coreLock?->keepAlive();
            $bar->advance();

            if ($sourceDir) {
                $log('수동 업데이트: 소스 디렉토리 검증');
                $service->validatePendingUpdate($sourceDir);

                // 원본 소스를 _pending으로 복제 (원본 보호)
                $pendingPath = $service->copySourceToPending($sourceDir, $onProgress);
                $log("소스 디렉토리를 _pending으로 복제 완료: {$pendingPath}");
            } elseif ($zipPath) {
                $log("ZIP 추출 시작: {$zipPath}");
                $pendingPath = $service->extractZipToPending($zipPath, $onProgress);
                $log("ZIP 추출 완료: {$pendingPath}");

                // 서명된 버전과 푼 배포본의 config/app.php 버전 대조 (7.2.0)
                if ($zipVerification instanceof PackageVerification) {
                    try {
                        $service->confirmCoreIntegrity($zipVerification, $pendingPath, $integrityOptions);
                    } catch (PackageIntegrityException $integrityError) {
                        return $this->abortOnDownloadIntegrity($integrityError, $service, $pendingPath, $backupPath, $maintenanceEnabled, $maintenanceAttempted, $wasDownBefore, $bar, $logEntries, $log, $fromVersion, $toVersion);
                    }
                }

                // 추출된 소스의 config/app.php 에서 toVersion 갱신
                $zipConfigPath = $pendingPath.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'app.php';
                if (file_exists($zipConfigPath)) {
                    $zipConfigContent = file_get_contents($zipConfigPath);
                    if (preg_match("/['\"]version['\"]\s*=>\s*env\s*\(\s*['\"]APP_VERSION['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*\)/", $zipConfigContent, $versionMatch)) {
                        $toVersion = $versionMatch[1];
                        $log("ZIP 소스 버전 확인: {$toVersion}");
                    }
                }
            } elseif ($this->option('local')) {
                $log('로컬 소스 복제 시작');
                $pendingPath = $service->prepareLocalSource($onProgress);
                $log('로컬 소스 복제 완료');
            } else {
                $log("버전 {$toVersion} 다운로드 시작");
                // 착수 전 판정(preflightReleaseIntegrity)이 놓친 무결성 거절(릴리스 조회 실패 등)의 안전망(F4, 7.2.3) —
                // 일반 catch(복원·composer 안내)로 가지 않고 명령줄 문장 + 다시 실행할 명령을 낸 뒤 「바뀐 것 없음」으로 정리한다
                try {
                    $pendingPath = $service->downloadUpdate($toVersion, $onProgress, $integrityOptions);
                } catch (PackageIntegrityException $integrityError) {
                    return $this->abortOnDownloadIntegrity($integrityError, $service, $pendingPath, $backupPath, $maintenanceEnabled, $maintenanceAttempted, $wasDownBefore, $bar, $logEntries, $log, $fromVersion, $toVersion);
                }
                $log('다운로드 및 검증 완료');
            }

            // custom 자리 사전 검사를 아직 못 한 경우(GitHub 다운로드·읽지 못한 zip): 받은 배포본으로 지금 한다.
            // 아직 백업·파일 적용 전 — 받은 배포본만 지우고 유지보수를 풀어 아무것도 바꾸지 않고 끝낸다.
            if (! $customPreflightDone) {
                $preflightResult = app(CustomUpdatePreflight::class)->inspectDirectory($pendingPath);
                if (CustomUpdatePreflight::blocks($preflightResult)) {
                    $bar->clear();
                    $this->reportCustomPreflightBlock($preflightResult, $toVersion, $log);

                    return $this->abortBeforeChange($service, $pendingPath, $backupPath, $maintenanceEnabled, $maintenanceAttempted, $wasDownBefore, null, $logEntries, $log, $fromVersion, $toVersion);
                }
            }
            CustomUpdatePreflight::clearRecord();

            // GitHub 다운로드 경로·zip 목록을 미리 못 읽은 경우: 받은 배포본으로 지금 판정한다(유지보수 중).
            if ($bundledPlan === null) {
                $bar->clear();
                try {
                    $bundledPlan = $this->decideBundledPlacement(
                        $planner,
                        $planner->readInventoryFromDirectory($pendingPath),
                        $bundledOption,
                        $maintenanceEnabled,
                        $log,
                    );
                } catch (\InvalidArgumentException $selectionError) {
                    // 아직 백업·파일 적용 전 — 받은 배포본만 지우고 유지보수를 풀어 깨끗이 끝낸다
                    $this->newLine();
                    $this->error($selectionError->getMessage());
                    $log('공식 번들 선택 오류로 중단: '.$selectionError->getMessage());
                    $this->warn(__('settings.bundled_sources.summary_selection_aborted'));

                    return $this->abortBeforeChange($service, $pendingPath, $backupPath, $maintenanceEnabled, $maintenanceAttempted, $wasDownBefore, null, $logEntries, $log, $fromVersion, $toVersion);
                }
                $bar->display();
            }
            $bundledSkipPaths = $bundledPlan->skipPaths();

            // GitHub 다운로드(또는 zip 목록을 못 읽은) 경로: 받은 배포본으로 지금 PHP 확장을 판정한다(유지보수 중).
            // 아직 백업·파일 적용 전이라 공식 번들 선택 오류와 같은 모양으로 깨끗이 끝낸다(공개 #151 D9).
            if (! $phpPreflightDone && ! $this->option('local')) {
                $phpPreflightDone = true;
                $bar->clear();
                if ($this->reportPhpRequirementPreflight($phpPreflight->inspectDirectory($pendingPath), $log)) {
                    return $this->abortBeforeChange($service, $pendingPath, $backupPath, $maintenanceEnabled, $maintenanceAttempted, $wasDownBefore, null, $logEntries, $log, $fromVersion, $toVersion);
                }
                $bar->display();
            }

            // ── Step 5: 백업 ──
            $bar->setMessage(__('settings.core_update.step_backup'));
            $coreLock?->keepAlive();
            $bar->advance();

            if (! $this->option('no-backup')) {
                $backupPath = $service->createBackup($onProgress);
                $log("백업 생성 완료: {$backupPath}");
            }

            // 원본 소유권 스냅샷 — 이후 Step 11 에서 composer 등이 오염시킨 소유권을
            // 각 경로의 업데이트 전 원본으로 복원하기 위해 백업 직후 시점에 수집한다.
            $ownershipSnapshot = $service->snapshotOwnership();
            if (! empty($ownershipSnapshot)) {
                $log('원본 소유권 스냅샷 수집: '.implode(',', array_keys($ownershipSnapshot)));
            }

            // PHP-FPM 쓰기 영역의 항목별 정확 스냅샷 (owner/group/perms). Stage 4.
            // sudo update 가 root 로 만들 수 있는 좁은 영역(storage/logs, storage/framework,
            // storage/app/core_pending, bootstrap/cache) 의 모든 하위 항목을 재귀 stat 하여
            // Step 11/12 의 restoreOwnership 이 항목별 정확 복원하도록 전달한다.
            // 사용자 데이터 영역(storage/app/{modules,plugins,attachments,public,settings})
            // 은 본 스냅샷 대상이 아니며 chown 자체가 빠지므로 시드/업로드 owner 가 보존된다.
            //
            // 이번 실행이 방금 만든 격리 디렉토리(core_{ts})는 제외한다 — 스냅샷은 그 디렉토리가
            // 생긴 뒤에 찍히므로, 제외하지 않으면 sudo 가 root 로 만든 추출본이 "원본" 으로
            // 기록되고 복원이 잔존물을 다시 root 로 되돌린다(7.0.0~7.0.9 실사례).
            $detailedOwnershipSnapshot = $service->snapshotOwnershipDetailed([
                'storage/logs',
                'storage/framework',
                'storage/app/core_pending',
                'bootstrap/cache',
            ], excludes: [$service->resolveStagingRoot($pendingPath)]);
            if (! empty($detailedOwnershipSnapshot)) {
                $log('항목별 정확 스냅샷 수집: '.count($detailedOwnershipSnapshot).'개 항목 (PHP-FPM 쓰기 영역)');
            }

            // ── Step 6: _pending에서 Vendor 설치 (composer 또는 bundled) ──
            $vendorMode = VendorMode::fromStringOrAuto((string) $this->option('vendor-mode'));
            $composerSkipped = $vendorMode !== VendorMode::Bundled
                && $service->isComposerUnchangedForCore($pendingPath);

            // 운영 vendor 에 개발용(require-dev) 패키지가 섞여 있는지 알린다. 그대로 두면
            // 이전 설치본이 만든 패키지 매니페스트가 새 vendor 와 어긋나 이후 부팅이 깨지고,
            // 그 사실은 오류 메시지 어디에도 "dev 설치본" 으로 드러나지 않는다.
            $devPackages = ComposerInstallInfo::devPackageNames(base_path('vendor'));
            if ($devPackages !== []) {
                $devCount = count($devPackages);
                $devSample = implode(', ', array_slice($devPackages, 0, 5)).($devCount > 5 ? ' …' : '');
                if ($composerSkipped) {
                    $this->warn(__('settings.core_update.console.dev_packages_kept', ['count' => $devCount]));
                    $log("운영 vendor 개발용 패키지 {$devCount}개 잔존 (composer 스킵): {$devSample}");
                } else {
                    $this->line(__('settings.core_update.console.dev_packages_replaced', ['count' => $devCount]));
                    $log("운영 vendor 개발용 패키지 {$devCount}개 감지 — --no-dev vendor 로 교체: {$devSample}");
                }
            }

            if ($composerSkipped) {
                $bar->setMessage(__('settings.core_update.console.progress.composer_skipped'));
                $coreLock?->keepAlive();
                $bar->advance();
                $log('composer.json/lock 변경 없음, vendor 재설치 스킵');
                $vendorResult = null;
            } else {
                $bar->setMessage(__('settings.core_update.step_composer'));
                $coreLock?->keepAlive();
                $bar->advance();
                $log("_pending vendor 설치 시작 (mode: {$vendorMode->value})");

                try {
                    $vendorResult = $service->runVendorInstallInPending($pendingPath, $vendorMode, $onProgress);
                    if ($vendorResult->isFallback()) {
                        // composer 설치가 실패해 번들로 넘어온 경우 — 업데이트는 이어지지만 사유를 화면과 로그에 남긴다
                        $fallbackLine = __('settings.core_update.vendor_fallback_to_bundle', [
                            'reason' => (string) $vendorResult->fallbackReason(),
                        ]);
                        $this->newLine();
                        $this->warn($fallbackLine);
                        $log($fallbackLine);
                    }
                    $log(sprintf(
                        '_pending vendor 설치 완료 (strategy: %s, packages: %d)',
                        $vendorResult->strategy,
                        $vendorResult->packageCount,
                    ));
                } catch (VendorInstallException $e) {
                    // vendor 설치 진행 표시가 개행 없이 끝난다 — 실패 문장이 막대 끝에 붙지 않게 한다
                    $this->newLine();
                    $this->error(__('settings.core_update.console.vendor_install_failed', ['error' => $e->getMessage()]));
                    throw $e;
                }
            }

            // ── Step 6.5: 신 버전 신규 파일 manifest 생성 ──
            //
            // applyUpdate 직전 시점에 백업 디렉토리(= 활성 디렉토리의 사전 스냅샷) 와
            // _pending(= 신 버전 소스) 을 비교해 신 버전이 추가하는 파일/디렉토리 목록을
            // `_new_files_manifest.json` 으로 백업 디렉토리에 기록한다. 자동 롤백 시
            // `restoreFromBackup()` 이 본 manifest 를 참조해 활성 디렉토리에서 정확히 그
            // 항목만 prune. 사용자가 활성 디렉토리에 직접 추가한 파일은 백업에 포함되어
            // 있으므로 manifest 에서 제외되어 보존된다.
            //
            // `--no-backup` 모드면 backupPath 가 null 이므로 manifest 생성을 스킵 — 롤백
            // 자체가 불가능한 모드이므로 기존 동작 유지.
            // 증분 적용(3-way) 대상 목록. 백업 있음 + --prune 미지정 시에만 산출.
            // null 로 남으면(백업 부재 또는 --prune) applyUpdate 가 전체 덮어쓰기로 회귀.
            $applyList = null;
            $applyStats = null;
            $prune = (bool) $this->option('prune');

            if ($backupPath !== null) {
                $bar->setMessage(__('settings.core_update.console.progress.manifest'));
                $log('신규 파일 manifest 생성 시작');
                try {
                    $manifestStats = CoreBackupHelper::writeNewFilesManifest(
                        $backupPath,
                        $pendingPath,
                        (array) config('app.update.targets', []),
                        (array) config('app.update.protected_paths', []),
                        (array) config('app.update.excludes', []),
                        $fromVersion,
                        $toVersion,
                        $bundledSkipPaths,
                    );
                    $log(sprintf(
                        '신규 파일 manifest 작성 완료 (files=%d, dirs=%d)',
                        $manifestStats['new_files_count'],
                        $manifestStats['new_dirs_count'],
                    ));
                } catch (\Throwable $manifestError) {
                    // manifest 작성 실패는 fatal 이 아님 — 롤백 시 기존 overlay 만 수행 (기존 동작)
                    $log("신규 파일 manifest 작성 실패 (계속 진행): {$manifestError->getMessage()}");
                    Log::warning('코어 업데이트: manifest 작성 실패', [
                        'error' => $manifestError->getMessage(),
                    ]);
                }

                // ── 증분 적용 대상 산출 (3-way) ──
                // --prune 이면 전체 덮어쓰기이므로 산출 자체를 스킵.
                if (! $prune) {
                    try {
                        $applyStats = CoreBackupHelper::computeApplyList(
                            $backupPath,
                            $pendingPath,
                            (array) config('app.update.targets', []),
                            (array) config('app.update.protected_paths', []),
                            (array) config('app.update.excludes', []),
                            $bundledSkipPaths,
                        );
                        $applyList = $applyStats['apply'];
                        $log(sprintf(
                            '증분 적용 대상 산출 완료 (added=%d, changed=%d, total=%d)',
                            $applyStats['added_count'],
                            $applyStats['changed_count'],
                            count($applyList),
                        ));
                    } catch (\Throwable $applyError) {
                        // 산출 실패 시 안전하게 전체 덮어쓰기로 회귀 (applyList=null 유지)
                        $applyList = null;
                        $applyStats = null;
                        $log("증분 적용 대상 산출 실패 (전체 덮어쓰기로 회귀): {$applyError->getMessage()}");
                        Log::warning('코어 업데이트: 증분 적용 대상 산출 실패', [
                            'error' => $applyError->getMessage(),
                        ]);
                    }
                }
            }

            // ── Step 7: 파일 적용 ──
            $bar->setMessage(__('settings.core_update.step_apply'));
            $coreLock?->keepAlive();
            $bar->advance();

            if ($prune) {
                $log('코어 파일 덮어쓰기 시작 (--prune: 전체 덮어쓰기 + orphan 정리)');
            } elseif ($applyList !== null) {
                $log(sprintf('코어 파일 적용 시작 (증분: 코어 변경분 %d건만 적용, 나머지 보존)', count($applyList)));
            } else {
                $log('코어 파일 덮어쓰기 시작 (백업 부재 — 전체 덮어쓰기로 회귀)');
            }

            // 반환값이 계약이다 — 게터(`getLastRootFileWarnings()`)는 예외 경로(아래 catch)처럼
            // 반환값을 손에 쥘 수 없는 자리의 편의다 (G3 회차 16 W2 C-6).
            // 번들 출하 목록 — 이번 배포본이 놓는 번들 파일과 본문 해시. 증분 적용이 사이트의 직전 목록과 대조해 새 판이 지운
            // 번들 파일을 정리하고 이 목록을 기록한다. 만들지 못하면 종전처럼 정리 없이 진행한다.
            try {
                $shippedFiles = BundledShippedManifest::collect($pendingPath, $bundledSkipPaths);
            } catch (\Throwable $shippedError) {
                $shippedFiles = null;
                $log('번들 출하 목록 산출 실패 (정리 없이 진행): '.$shippedError->getMessage());
            }

            // 여기서부터 사이트 파일이 바뀐다 — 이 뒤의 실패는 복원 경로로 간다
            $siteChanged = true;
            $applyResult = $service->applyUpdate($pendingPath, $onProgress, prune: $prune, applyList: $applyList, skipPaths: $bundledSkipPaths, shippedFiles: $shippedFiles);
            $log(sprintf('코어 파일 적용 완료 (미배치 공식 번들 %d개 건너뜀)', count($bundledSkipPaths)));
            $this->surfaceWarnings($applyResult['root_file_warnings'], $log);
            $applyRootFileWarnings = $applyResult['root_file_warnings'];
            $this->surfaceBundledPrune((array) ($applyResult['bundled_prune'] ?? []), $log);

            // 미배치 공식 번들 기록 — 관리자 목록 안내와 core:bundled-sources 의 근거. 롤백 시 이전 기록으로 되돌린다.
            $bundledRecordBackup = is_file($planner->recordPath()) ? (string) file_get_contents($planner->recordPath()) : null;
            $planner->writeRecord($bundledPlan, $toVersion, 'core:update');
            $bundledRecordWritten = true;
            $log(sprintf('공식 번들 배치 기록 저장 (미배치 %d개)', count($bundledPlan->unplaced)));

            // ── Step 8: vendor 디렉토리 복사 (_pending → 운영) ──
            if ($composerSkipped) {
                $bar->setMessage(__('settings.core_update.console.progress.vendor_copy_skipped'));
                $coreLock?->keepAlive();
                $bar->advance();
                $log('composer 스킵 → vendor 디렉토리 복사 불필요');
            } else {
                $bar->setMessage(__('settings.core_update.step_composer_prod'));
                $coreLock?->keepAlive();
                $bar->advance();
                $log('vendor 디렉토리 복사 시작');

                // composer/bundled 모드 모두 _pending/vendor/ 가 구성되어 있으므로 공통 복사
                $service->copyVendorFromPending($pendingPath, $onProgress);
                $log('vendor 디렉토리 복사 완료');
            }

            // 개발자 전용 composer(custom/) — 코어 vendor 와 별개라 코어가 건드리지 않는다. 설치본이
            // custom/composer.lock 과 어긋나 있을 때만(첫 배포·묶음 교체 등) 같은 vendor 모드로 맞춘다.
            $customVendorResult = app(CustomVendorService::class)->ensureInstalled($vendorMode);
            if ($customVendorResult !== 'skipped:no-composer') {
                $log('개발자 vendor(custom): '.$customVendorResult);
            }
            if (str_starts_with($customVendorResult, 'failed:')) {
                $this->warn(__('settings.custom_reserved.vendor.install_failed', ['reason' => substr($customVendorResult, 7)]));
            }

            // ── Step 9: Migration + 역할/메뉴 동기화 ──
            //
            // 동기화는 반드시 reloadCoreConfigAndResync() 로 호출한다. 본 메서드는 부모
            // 프로세스가 부팅 시점에 캐시한 stale config 를 우회해 디스크의 fresh
            // config/core.php 를 require → Config Repository 에 재주입한 뒤 syncCore* 를
            // 호출한다. 디스크는 Step 7(applyUpdate) 에서 이미 신버전으로 교체되어 있다.
            //
            // syncCoreRolesAndPermissions / syncCoreMenus 직접 호출 금지 — 부모 메모리의
            // 구버전 config 로 sync 가 돌면 신규 권한/메뉴가 누락된다.
            $bar->setMessage(__('settings.core_update.step_migration'));
            $coreLock?->keepAlive();
            $bar->advance();
            $log('마이그레이션, 역할/메뉴 동기화 실행');

            $service->runMigrations();
            $service->reloadCoreConfigAndResync();
            $log('마이그레이션, 역할/메뉴 동기화 완료');

            // ── Step 10: Upgrade Steps ──
            //
            // 경로 B (beta.3+): 별도 프로세스 spawn — 새 PHP 프로세스가 최신 클래스·config 를
            //   로드하므로 upgrade step 이 신규 Service/Model/Repository 등을 자유롭게 사용 가능.
            //
            // 경로 A (beta.1 → beta.2): beta.1 CoreUpdateCommand 가 in-process 로 실행되는
            //   상황에서는 본 재작성된 로직 자체가 활성화되지 않는다. 해당 경로의 후처리는
            //   upgrade step 파일(Upgrade_7_0_0_beta_2) 내부 로컬 로직으로 수행된다.
            //
            // proc_open 미지원 / 실행 실패 시 in-process fallback 으로 안전하게 전환.
            $bar->setMessage(__('settings.core_update.step_upgrade'));
            $coreLock?->keepAlive();
            $bar->advance();
            $log('업그레이드 스텝 별도 프로세스 실행 시도');

            // progress bar 라인과 spawn stdout / step 로그가 같은 줄에 섞이지 않도록
            // bar 를 잠시 지우고, 상세 로그를 별도 줄로 출력한 뒤 다시 표시한다.
            $bar->clear();
            $this->newLine();
            $this->info(__('settings.core_update.console.upgrade_steps_title'));

            $spawned = $this->spawnUpgradeStepsProcess(
                $fromVersion,
                $toVersion,
                (bool) $this->option('force'),
                $log,
            );

            if (! $spawned) {
                $log('별도 프로세스 실행 실패 — in-process fallback');
                $service->runUpgradeSteps($fromVersion, $toVersion, function (string $version) use ($log) {
                    $this->line('  • '.__('settings.core_update.console.upgrade_step_running', ['version' => $version]));
                    $log("업그레이드 스텝 실행: {$version}");
                }, (bool) $this->option('force'));
                $service->reloadCoreConfigAndResync();
                $log('fallback 완료 (config 재로드 + 권한/메뉴 재동기화)');
            }
            $log('업그레이드 스텝 완료');

            $this->newLine();
            $bar->display();

            // ── Step 11: Cleanup ──
            $bar->setMessage(__('settings.core_update.step_cleanup'));
            $coreLock?->keepAlive();
            $bar->advance();

            $service->updateVersionInEnv($toVersion);
            $service->clearAllCaches();
            // 캐시 비우기(redis·memcached flush)가 잠금까지 지웠을 수 있다 — 바로 늘리거나 다시 잡는다
            $coreLock?->keepAlive(force: true);

            // 상주 큐 워커는 부팅이 한 번뿐이라 옛 코드를 물고 있다 — 캐시가 새 코드 기준으로
            // 정리된 직후 재시작 신호를 보낸다.
            $service->signalQueueRestart();
            $log('큐 워커 재시작 신호 전송 (queue:restart)');

            // 코어 업데이트 후 프론트엔드가 새 lang/routes/layout 자원으로 fetch 하도록
            // `ext.cache_version` bump. 코어 lang JSON 변경이 프론트엔드 캐시에
            // 반영되지 않는 회귀를 차단한다 (core-frontend-i18n-infrastructure 계획서).
            $this->incrementExtensionCacheVersion();

            // sudo 실행 시 composer 등 외부 프로세스가 root 로 생성한 파일의 소유권을
            // 백업 직후 수집한 원본 스냅샷 기준으로 복원 (각 경로 고유 소유자 유지).
            // detailedSnapshot 동시 전달 — PHP-FPM 쓰기 영역의 owner/group/perms 를 항목별
            // 정확 복원하여 sudo update 후 traversal 비트가 사라지는 회귀를 차단.
            $service->restoreOwnership($ownershipSnapshot, $onProgress, $detailedOwnershipSnapshot);
            $this->surfacePermissionWarnings($service, $log);
            $log('업데이트 경로 소유권 복원 완료');

            // 소유권 복원 완료 후 · 유지보수 해제 전에 `public/storage` symlink 를 방어 복구한다.
            // `--prune` 이 릴리즈 소스에 없는 symlink 를 orphan 으로 삭제했거나(공개 #43) 손상된
            // 경우에도, 첫 요청부터 `/storage/...` 가 200 을 반환하도록 링크를 재생성한다.
            StorageLinkHelper::ensurePublicStorageLink();
            $log('public/storage symlink 확인/복구 완료');
            $this->surfaceDocrootExposureWarnings($log);

            $service->cleanupPending($pendingPath);

            if ($backupPath) {
                CoreBackupHelper::deleteBackup($backupPath);
                // 지운 백업 경로를 들고 있으면 뒤 단계 실패 때 「없는 백업에서 복원 완료」로 보인다
                $backupPath = null;
            }
            // 여기부터는 새 버전이 적용된 상태다 — 뒤 단계가 실패해도 파일·배치 기록을 되돌리지 않는다
            $committed = true;

            // 점검 모드는 번들 확장 일괄 업데이트까지 끝난 뒤에 푼다(아래 finally) — 종전에는 여기서 풀어, 새 코어와 옛 확장이
            // 섞인 사이트가 일괄 업데이트 동안 열려 있었다. 그 사이 마무리 단계가 실패하면
            // reportPostCommitFailure() 가 아직 켜진 점검 모드를 푼다.

            // 모든 파일(코어 config/lang/vendor)이 안착한 뒤 config 캐시를 재생성한다.
            // clearAllCaches() 는 흐름 중간에서 stale 캐시를 비우기만 하므로, 여기서
            // 재생성하지 않으면 업데이트 후 config:cache 가 비활성 상태로 남아 이후 모든
            // 요청이 config 파일을 재파싱한다(성능 손실). ConfigCacheHelper 는 설치 미완료
            // 상태를 가드하고 실패를 안전하게 흡수한다.
            $stage = 'config_cache';
            ConfigCacheHelper::rebuild();

            // 라우트 캐시도 같은 이유로 되살린다. 코어 업데이트는 routes/*.php 와 vendor 를
            // 교체하므로 흐름 중간에 비우는 것이 맞지만, 비운 채로 끝내면 이후 모든 요청이
            // 라우트를 다시 등록한다. 재생성은 파일이 전부 안착한 이 지점에서만 안전하다.
            $stage = 'route_cache';
            RouteCacheHelper::rebuild();

            // 훅 캐시는 새 프로세스에서 한 번 더 굽는다 — 이 프로세스는 이전 코드로 부팅해, 업데이트 시작 때
            // 훅 캐시가 없던 사이트에서는 이전 리스너 구독으로 구워졌을 수 있다(공개 #138 후속).
            $stage = 'hook_cache';
            $this->rebuildHookCacheInFreshProcess($log);

            $log('정리 완료');

            $bar->finish();
            $this->newLine(2);

            // 설치 로그 저장
            $stage = 'update_log';
            $this->saveUpdateLog($logEntries, $fromVersion, $toVersion, true);
            $updateLogSaved = true;

            $this->info(__('settings.core_update.console.updated', ['version' => $toVersion]));
            $this->newLine();

            // ── 파일 적용 방식 요약 (부수의무: 설명의무) ──
            $this->summarizeApplyMode($prune, $applyList, $applyStats);

            // _bundled 확장 일괄 업데이트 프롬프트 (번들에 신버전이 있을 때만 표시).
            //
            // 주의: Step 11 restoreOwnership 이후에 실행되므로, 프롬프트 내 실제
            // 업데이트 실행 시 composer / updateComposerAutoload 등으로 생성되는
            // bootstrap/cache/autoload-extensions.php, {modules|plugins|templates}/{id}/vendor,
            // storage/app/* 등이 sudo 컨텍스트에서 root 로 오염될 수 있다.
            // 실제 업데이트가 수행된 경우 restoreOwnership 을 한 번 더 호출해 재복원한다.
            $coreLock?->keepAlive(force: true);
            $stage = 'bundled_extensions';
            try {
                $promptResult = $this->runBundledExtensionUpdatePrompt(
                    app(ModuleManager::class),
                    app(PluginManager::class),
                    app(TemplateManager::class),
                    (bool) $this->option('force'),
                );
            } finally {
                // 번들 일괄 업데이트가 끝나거나 실패·예외로 멈춰도 점검 모드는 여기서 반드시 푼다
                if ($maintenanceEnabled) {
                    $service->disableMaintenanceMode();
                    $maintenanceEnabled = false;
                    $log('유지보수 모드 해제 (번들 확장 일괄 업데이트 뒤)');
                }
            }

            // 공식 번들 처리 결과 4구분 요약 (공개 #146 제안 5)
            $this->summarizeBundledPlacement($bundledPlan, $promptResult);

            $bundledFailed = (int) ($promptResult['failed'] ?? 0);

            // 실패한 확장도 롤백 전까지 파일을 썼을 수 있다 — 시도한 업데이트가 하나라도 있으면 후처리를 한다.
            if (($promptResult['success'] ?? 0) > 0 || $bundledFailed > 0) {
                // 일괄 업데이트는 이 (이전 코드) 프로세스에서 확장마다 훅 캐시를 재생성해, 위에서 새 프로세스로
                // 구운 캐시를 이전 리스너 구독으로 덮어쓸 수 있다 — 소유권 복원 전에 새 프로세스로 다시 굽는다.
                $this->rebuildHookCacheInFreshProcess($log);

                $this->newLine();
                $this->info(__('settings.core_update.console.restoring_ownership'));
                // 일괄 확장 update 가 sudo 컨텍스트에서 root 로 만들 수 있는 PHP-FPM 쓰기
                // 영역의 owner/group/perms 를 항목별 정확 복원 (Stage 4).
                $service->restoreOwnership($ownershipSnapshot, $onProgress, $detailedOwnershipSnapshot);
                // restoreOwnership 의 진행 표시($onProgress → $bar->display())가
                // 개행 없이 끝나므로 다음 셸 프롬프트가 같은 줄에 붙는 것을 방지.
                $this->newLine(2);
                $this->surfacePermissionWarnings($service, $log);
                $log('일괄 확장 업데이트 후 소유권 재복원 완료');
            }

            // fallback(spawn 실패)로 부모가 upgrade step 을 직접 실행한 경우, 부모가 만든
            // upgrade 로그가 root 로 남는다 — 모든 로그 쓰기가 끝난 이 시점에 정합한다.
            $stage = 'finalize';
            $this->restoreUpgradeLogOwnership();
            // root 업데이트가 종료 시점까지 만든 캐시/번들 산출물 소유권 정상화 —
            // restoreOwnership(흐름 중간) 이후의 root 쓰기가 웹 캐시 쓰기를 죽이는
            // 전면 500 차단 (7.0.9→7.0.10 실사례)
            app(CoreUpdateService::class)->normalizeRuntimeOwnershipAfterRootRun();

            // 기본 템플릿을 복사해 만든 템플릿은 코어가 바뀌면 빠진 자리가 생길 수 있다 — 점검 명령을 권한다 (공개 #166)
            $this->line(__('template_compat.console.update_hint', ['command' => PhpBinaryResolver::artisanCommand('template:check-compat')]));

            // 번들 확장 일괄 업데이트가 하나라도 실패하면 종료 코드 1 (후처리는 위에서 모두 끝냈다).
            return $this->bundledUpdateExitCode($promptResult, $toVersion);

        } catch (UpgradeHandoffException $e) {
            // 업그레이드 스텝이 새 PHP 프로세스 재진입을 요청한 경우.
            //
            // 롤백하지 않음 — 파일 교체 / migration / composer 결과까지는 이미 `toVersion` 상태로 유효.
            // Step 11 cleanup 을 축소 실행하여 중간 상태를 확정하고, 사용자에게 스텝 전용 재실행 안내.
            //
            //  - updateVersionInEnv(toVersion): 디스크가 이미 toVersion 이므로 .env 도 toVersion 으로
            //    일치시킨다. afterVersion 이 아님 — afterVersion 으로 두면 사용자가 다시 core:update
            //    를 돌릴 때 GitHub 재다운로드부터 전체가 반복된다. toVersion 으로 고정 + 사용자에게는
            //    execute-upgrade-steps 만 실행하도록 안내하여 재다운로드를 회피한다.
            //  - clearAllCaches: 신규 코드·config 반영
            //  - restoreOwnership: sudo 생성 파일 소유권 복원
            //  - cleanupPending: _pending 정리
            //  - 백업은 유지 (재실행 중 실패해도 복구 가능)
            //  - maintenance 해제: 서비스 재개
            //
            // resumeCommand 는 예외에 명시되지 않았으면 `execute-upgrade-steps --from=<afterVersion>
            // --to=<toVersion> --force` 로 자동 생성. step 만 단독 실행되어 재다운로드 없음.
            $bar?->finish();
            $this->newLine(2);

            $log("업그레이드 핸드오프 수신: {$e->afterVersion} 까지 완료 — {$e->reason}");

            $resumeCommand = $e->resumeCommand ?? PhpBinaryResolver::artisanCommand(sprintf(
                'core:execute-upgrade-steps --from=%s --to=%s --force',
                $e->afterVersion,
                $toVersion,
            ));

            try {
                $service->updateVersionInEnv($toVersion);
                $service->clearAllCaches();
                // 캐시 비우기(redis·memcached flush)가 잠금까지 지웠을 수 있다 — 바로 늘리거나 다시 잡는다
                $coreLock?->keepAlive(force: true);
                // 핸드오프는 정상 종료 경로의 훅 캐시 재굽기를 지나지 않는다 — 파일은 이미 toVersion 이므로
                // 새 코드로 부팅하는 새 프로세스에서 굽는다(공개 #138 후속).
                $this->rebuildHookCacheInFreshProcess($log);
                // 핸드오프로 멈춰도 파일은 이미 toVersion 이므로 워커는 새 코드로 재기동해야 한다.
                $service->signalQueueRestart();
                $log('큐 워커 재시작 신호 전송 (queue:restart)');
                // 핸드오프 cleanup 에서도 프론트엔드 캐시 버전 bump — 사용자가 resume 명령
                // (execute-upgrade-steps) 을 실행하기 전이라도 이미 toVersion 으로 반영된
                // 코어 lang/routes/layout 자원이 프론트엔드 캐시 stale 로 가려지지 않도록.
                $this->incrementExtensionCacheVersion();
                // Stage 4 — handoff cleanup 도 detailed snapshot 으로 정확 복원
                $service->restoreOwnership($ownershipSnapshot, $onProgress, $detailedOwnershipSnapshot);
                $this->surfacePermissionWarnings($service, $log);
                $log('핸드오프 cleanup 완료 (버전 toVersion 고정 + 캐시 clear + 소유권 복원)');

                // 핸드오프 시에도 파일은 이미 toVersion 으로 반영돼 `public/storage` symlink 가
                // 삭제/손상됐을 수 있으므로 유지보수 해제 전에 동일하게 방어 복구한다(공개 #43).
                StorageLinkHelper::ensurePublicStorageLink();
                $log('public/storage symlink 확인/복구 완료 (핸드오프)');

                if (! empty($pendingPath)) {
                    $service->cleanupPending($pendingPath);
                }

                if ($maintenanceEnabled) {
                    $service->disableMaintenanceMode();
                    $maintenanceEnabled = false;
                    $log('유지보수 모드 해제');
                }
            } catch (\Throwable $cleanupError) {
                $log("핸드오프 cleanup 중 오류: {$cleanupError->getMessage()}");
                $this->warn(__('settings.core_update.console.handoff_cleanup_failed', ['error' => $cleanupError->getMessage()]));
            } finally {
                // 배수는 **cleanup 성패와 무관**해야 한다. 이 시점의 버퍼에는 spawn 자식이
                // `[DOCROOT_EXPOSURE]` 라인으로 실어 보낸 통보가 이미 담겨 있는데, 배수를
                // try 안에 두면 그 앞의 어느 단계(버전 갱신·캐시 정리·소유권 복원·링크
                // 복구)가 던지는 순간 「공개 파일 전량 사본이 지금 웹에서 열린다」가
                // 콘솔·업데이트 기록 **양쪽에서** 사라진다 — 접두사를 모르는 구버전 부모가
                // 원시 라인을 그대로 중계하던 것보다 못한 상태다. 형제 실패 경로(바깥
                // `\Throwable` catch)는 이미 같은 이유로 배수 지점을 갖는다.
                $this->surfaceDocrootExposureWarnings($log);
            }

            $this->saveUpdateLog($logEntries, $fromVersion, $toVersion, true);

            $this->newLine();
            $this->warn(__('settings.core_update.console.handoff_incomplete'));
            $this->newLine();
            $this->line('  '.__('settings.core_update.console.handoff_after_version', ['version' => $e->afterVersion]));
            $this->line('  '.__('settings.core_update.console.handoff_file_version', ['version' => $toVersion]));
            $this->line('  '.__('settings.core_update.console.handoff_reason', ['reason' => $e->reason]));
            $this->newLine();
            $this->info(__('settings.core_update.console.handoff_resume_intro'));
            $this->surfaceResumeCommandWithPermissionGuidance($resumeCommand);
            $this->newLine();
            $this->warn('⚠ '.__('settings.core_update.console.handoff_resume_warning'));
            $this->newLine();

            if ($backupPath) {
                $this->line(__('settings.core_update.console.backup_kept', ['path' => $backupPath]));
                $this->newLine();
            }

            $this->restoreUpgradeLogOwnership();
            // root 업데이트가 종료 시점까지 만든 캐시/번들 산출물 소유권 정상화 —
            // restoreOwnership(흐름 중간) 이후의 root 쓰기가 웹 캐시 쓰기를 죽이는
            // 전면 500 차단 (7.0.9→7.0.10 실사례)
            app(CoreUpdateService::class)->normalizeRuntimeOwnershipAfterRootRun();

            // 스텝이 남았다 — 성공(0)으로 끝내면 스크립트가 재개 명령을 건너뛴다
            return $this->handoffExitCode();

        } catch (\Throwable $e) {
            $bar?->finish();
            $this->newLine(2);

            $log("오류 발생: {$e->getMessage()}");

            // 복원 **이전**에 한 번 비운다. 이 실행에서 이미 판정된 루트 진입·보호
            // 파일 결과는 그 자체로 운영자가 알아야 할 사실이고, `restoreFromBackup()` 은
            // 경고 버퍼를 비우므로 그 뒤에만 출력하면 사라진다. 또 종전에는 이 출력이
            // `if ($backupPath)` 블록 **안**에만 있어, `--no-backup` 으로 돈 실행은 롤백도
            // 없는 부분 적용 상태가 남는데 그 사실이 통보에서만 빠졌다.
            $applyRootFileWarnings = array_values(array_unique(array_merge($applyRootFileWarnings, $this->surfaceRootFileWarnings($service, $log, $applyRootFileWarnings))));

            // 노출 통보도 같은 자리에서 낸다. 자식(`core:execute-upgrade-steps`)이 실어 보낸
            // 것을 부모가 버퍼에 담아 두는데, 실패 경로에 배수 지점이 없으면 그 통보는
            // 콘솔·업데이트 기록 **양쪽에서** 사라진다 — 접두사를 모르는 구버전 부모가
            // 원시 라인을 그대로 중계하던 것보다 못한 상태가 된다. 롤백은 `public/storage`
            // 를 다시 일반 디렉토리로 되돌릴 수 있는 바로 그 경로다.
            $this->surfaceDocrootExposureWarnings($log);

            // 확정 뒤의 실패 — 새 버전은 이미 적용됐고 백업도 지웠다. 파일 복원·번들 배치 기록 되돌림·실패 기록을
            // 하면 「없는 백업에서 복원 완료」 같은 거짓 안내와 함께 새 상태를 옛 기록으로 덮게 된다.
            if ($committed) {
                return $this->reportPostCommitFailure($e, $service, $fromVersion, $toVersion, $stage, $maintenanceEnabled, $updateLogSaved, $logEntries);
            }

            // 파일을 바꾸기 전의 실패(F5, 7.2.3) — 점검 켜기·다운로드·해제·백업 중 실패는 되돌릴 것이 없다. 복원·composer 재설치를
            // 안내하지 않고, 받은 배포본과 이번 백업을 지우고 점검 모드를 풀어 「업데이트 전 그대로」로 끝낸다.
            if (! $siteChanged) {
                return $this->abortBeforeChange($service, $pendingPath, $backupPath, $maintenanceEnabled, $maintenanceAttempted, $wasDownBefore, $e, $logEntries, $log, $fromVersion, $toVersion);
            }

            // 롤백
            $restoreSuccess = false;
            $failedTargets = [];

            if ($backupPath && ! $this->backupIsRestorable($backupPath)) {
                // 백업 경로는 있는데 디렉토리가 없다 — 복원 대상이 0 이라 「복원 완료」로 보이는 것을 막는다
                $this->warn(__('settings.core_update.console.restore_skipped_no_backup'));
                $log('백업 디렉토리가 없어 복원을 건너뜀');
                $backupPath = null;
            }

            if ($backupPath) {
                $this->warn(__('settings.core_update.console.restoring_backup'));
                $log('백업 복원 시작');

                // 반환값이 계약이다 — 게터(`getLastRootFileWarnings()`)는 커맨드의 편의이고, 커맨드마저
                // 게터만 쓰면 반환값 축은 소비처가 0 이라 조용히 죽는다 (G3 회차 16 W2 C-6).
                $restoreResult = ['failed_targets' => [], 'root_file_warnings' => []];

                try {
                    $restoreResult = $service->restoreFromBackup($backupPath, $onProgress);
                    // 복원 진행 표시($onProgress → $bar->display())는 개행 없이 끝난다 — 다음 줄이 막대 끝에 붙지 않게 한다
                    $this->newLine();
                    $failedTargets = $restoreResult['failed_targets'];

                    // 적용 단계에서 찍은 루트·서버 설정 조각 안내는 복원으로 해당 없어졌다 — 그 파일은 백업으로 돌아갔고
                    // `.dist` 사본과 해시 원장은 복원이 걷었다. 위에 찍힌 「.dist 를 합친 뒤 지우세요」를 따르지 않게 알린다.
                    if ($applyRootFileWarnings !== []) {
                        $withdrawn = trans_count('settings.core_update.rollback_apply_warnings_withdrawn', ['count' => count($applyRootFileWarnings)]);
                        $this->line($withdrawn);
                        $log('[root-files] '.$withdrawn);
                    }

                    if (empty($failedTargets)) {
                        $log('백업 복원 완료');
                        $this->info(__('settings.core_update.console.restored'));
                        $restoreSuccess = true;
                    } else {
                        $log('백업 부분 복원 완료 (실패: '.implode(', ', $failedTargets).')');
                        $this->warn(__('settings.core_update.console.restored_partial'));
                        $this->error(__('settings.core_update.console.restore_failed_targets', ['targets' => implode(', ', $failedTargets)]));
                    }
                } catch (\Throwable $restoreError) {
                    $log("백업 복원 실패: {$restoreError->getMessage()}");
                    $this->newLine();
                    $this->error(__('settings.core_update.console.restore_failed', ['error' => $restoreError->getMessage()]));
                }

                // 되돌린 뒤 루트 진입·보호 파일이 사라졌다면 그 사실도 같은 통로로 출력한다.
                // 업데이트 경로에만 배선이 있고 롤백 경로에는 없으면, 문서 루트가 프로젝트
                // 루트인 사이트가 무방비가 된 사실이 로그 파일에만 남는다.
                $this->surfaceWarnings($restoreResult['root_file_warnings'], $log);

                // 롤백 직후 캐시 자동 정리 — 신 코드가 `bootstrap/cache/*.php` 에 cache 된 채로
                // 남아 부팅 실패하는 회귀 차단. 운영자의 수동 `php artisan optimize:clear` 단계 제거.
                // 캐시 정리 실패는 fatal 아님 — warning 후 진행.
                try {
                    $service->clearAllCaches();
                    // 캐시 비우기(redis·memcached flush)가 잠금까지 지웠을 수 있다 — 바로 늘리거나 다시 잡는다
                    $coreLock?->keepAlive(force: true);
                    $log('롤백 후 캐시 정리 완료');
                } catch (\Throwable $cacheError) {
                    $log("롤백 후 캐시 정리 실패 (계속 진행): {$cacheError->getMessage()}");
                    $this->warn(__('settings.core_update.console.cache_clear_failed', ['error' => $cacheError->getMessage(), 'command' => PhpBinaryResolver::artisanCommand('optimize:clear')]));
                }
            }

            // _pending 정리 (실패 시에도)
            if (! empty($pendingPath)) {
                $service->cleanupPending($pendingPath);
            }

            // 공식 번들 배치 기록도 업데이트 전 상태로 되돌린다 (파일이 롤백됐으므로)
            if ($bundledRecordWritten) {
                $this->restoreBundledRecord($planner, $bundledRecordBackup, $log);
            }

            // 실패 리포트
            $reportPath = $service->generateFailureReport($e, $fromVersion, $toVersion);

            // 설치 로그 저장
            $this->saveUpdateLog($logEntries, $fromVersion, $toVersion, false);

            $this->error(__('settings.core_update.console.update_failed', ['error' => $e->getMessage()]));
            $this->info(__('settings.core_update.console.failure_report', ['path' => $reportPath]));

            if ($maintenanceEnabled) {
                $this->newLine();

                if ($restoreSuccess) {
                    // 완전 복원 성공 → 자동 유지보수 해제
                    try {
                        $service->disableMaintenanceMode();
                        $maintenanceEnabled = false;
                        $this->info(__('settings.core_update.console.maintenance_disabled'));
                    } catch (\Throwable) {
                        $this->warn(__('settings.core_update.console.maintenance_disable_failed', ['command' => PhpBinaryResolver::artisanCommand('up')]));
                    }
                } else {
                    // 복원 실패 또는 부분 복원 → 수동 복구 안내
                    $this->warn(__('settings.core_update.console.maintenance_kept'));

                    if (! empty($failedTargets) || ! $backupPath) {
                        $this->newLine();
                        $this->error(__('settings.core_update.console.manual_recovery_required'));
                        if ($backupPath) {
                            $this->line('  1. '.__('settings.core_update.console.manual_restore_backup', ['command' => "cp -r {$backupPath}/* ".base_path().'/']));
                            $this->line('  2. '.__('settings.core_update.console.manual_reinstall_composer'));
                        } elseif ($this->option('no-backup')) {
                            // 백업 없이 돈 실행(F6, 7.2.3) — composer 재설치로는 반쯤 덮인 파일이 돌아오지 않는다
                            $this->line('  1. '.__('settings.core_update.console.manual_no_backup'));
                        } else {
                            $this->line('  1. '.__('settings.core_update.console.manual_reinstall_composer'));
                        }
                        $this->line('  '.($backupPath ? '3' : '2').'. '.__('settings.core_update.console.manual_disable_maintenance', ['command' => PhpBinaryResolver::artisanCommand('up')]));
                    } else {
                        $this->info(__('settings.core_update.console.run_previous_version', ['command' => PhpBinaryResolver::artisanCommand('up')]));
                    }

                    if ($secret) {
                        $this->info(__('settings.core_update.console.admin_access', ['secret' => $secret]));
                    }
                }
            }

            $this->restoreUpgradeLogOwnership();
            // root 업데이트가 종료 시점까지 만든 캐시/번들 산출물 소유권 정상화 —
            // restoreOwnership(흐름 중간) 이후의 root 쓰기가 웹 캐시 쓰기를 죽이는
            // 전면 500 차단 (7.0.9→7.0.10 실사례)
            app(CoreUpdateService::class)->normalizeRuntimeOwnershipAfterRootRun();

            return Command::FAILURE;
        }
    }

    /**
     * 업그레이드 스텝을 별도 PHP 프로세스에서 실행합니다 (경로 B).
     *
     * proc_open 으로 `core:execute-upgrade-steps` 커맨드를 spawn 하여 새 PHP 프로세스가
     * 최신 파일 기준으로 모든 클래스·config 를 로드하게 한다. 이로써 upgrade step 이
     * 신규 Service/Repository/Controller 등을 자유롭게 참조할 수 있다.
     *
     * stdout 을 실시간으로 상위 콘솔에 전달하여 진행 상황을 보여주고, exit code === 0
     * 일 때만 성공으로 판정한다. proc_open 미지원 환경·커맨드 미존재·비정상 종료는
     * false 반환하여 호출자가 in-process fallback 으로 전환할 수 있게 한다.
     *
     * 핸드오프 신호: 자식이 exit=UpgradeHandoffException::EXIT_CODE 로 종료하면서
     * stdout 에 `[HANDOFF] <json>` 라인을 남기면, 본 메서드는 UpgradeHandoffException 을
     * 재구성하여 상위로 던진다 (CoreUpdateCommand::handle 의 catch 블록이 처리).
     *
     * @param  string  $fromVersion  시작 버전
     * @param  string  $toVersion  대상 버전
     * @param  bool  $force  동일 버전 강제 실행 여부
     * @param  \Closure  $log  로그 엔트리 수집 콜백
     * @return bool spawn 성공 여부 (false 면 fallback 실행 필요)
     *
     * @throws UpgradeHandoffException 자식이 핸드오프 신호를 보낸 경우
     */
    private function spawnUpgradeStepsProcess(string $fromVersion, string $toVersion, bool $force, \Closure $log): bool
    {
        // 가용성 판정은 SSoT 한 곳이 소유한다 — `function_exists` 만으로는 `disable_functions`
        // 로 이름만 남겨 둔 호스팅을 구분하지 못한다.
        if (! ExecutionEnvironment::hasFunction('proc_open')) {
            return $this->failSpawnWithMode(
                __('settings.core_update.console.spawn.proc_open_disabled'),
                $log,
                $fromVersion,
                $toVersion,
            );
        }

        $phpBinary = PhpBinaryResolver::resolve();
        $artisan = base_path('artisan');

        $command = [
            $phpBinary,
            $artisan,
            'core:execute-upgrade-steps',
            '--from='.$fromVersion,
            '--to='.$toVersion,
        ];
        if ($force) {
            $command[] = '--force';
        }
        // 부모는 이미 Step 9 (runMigrations + reloadCoreConfigAndResync, 라인 408-409),
        // Step 11 (updateVersionInEnv + clearAllCaches, 라인 457-458), 번들 확장 일괄 업데이트
        // prompt (라인 497-515) 를 자식 종료 후 실행하므로 자식 내부 중복 회피. 단독 실행 시
        // (운영자 직접 호출) 옵션이 전달되지 않아 자식 기본값(5단계 모두 포함) 발동 →
        // gnuboard/g7#34 의 운영자 수동 절차(migrate / resync / .env sed / cache:clear / module:update --source=bundled)
        // 가 단일 명령으로 통합되어 단독 안전성 보장.
        $command[] = '--skip-migrations';
        $command[] = '--skip-resync';
        $command[] = '--skip-version-env';
        $command[] = '--skip-cache-clear';
        $command[] = '--skip-bundled-updates';

        $commandLine = implode(' ', array_map('escapeshellarg', $command)).' 2>&1';

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        // spawn 자식에 전달할 env 구성.
        //
        // 주의: `$_ENV` 는 `variables_order` php.ini 설정(기본 CLI 가 "EGPCS" 지만 호스팅에 따라
        // "GPCS" 만 포함해 E 없을 수 있음) 에 따라 비어있을 수 있다. 이 경우 `$_ENV` 에 값을
        // 할당해도 실제 프로세스 환경변수 테이블에는 반영 안 되며, `array_merge($_ENV, ...)` 결과도
        // 불완전해져 spawn 자식이 G7_UPDATE_IN_PROGRESS 등 핵심 플래그를 받지 못한다.
        //
        // getenv() (인자 없이 호출, PHP 7.1+) 은 프로세스 환경변수 테이블을 직접 반환해
        // putenv 로 설정한 값까지 확실히 포함한다. getenv() 를 기반으로 삼고 $_ENV 로 보완하여
        // 양쪽 채널의 합집합을 자식에 전달한다.
        //
        // APP_VERSION: Step 11 updateVersionInEnv 는 아직 실행 전이라 .env 는 fromVersion.
        // G7_UPDATE_IN_PROGRESS: CoreServiceProvider::validateAndDeactivate 가드가 참조.
        // `getenv` 자신도 하드닝 프로필이 막을 수 있다 — 그리고 이 자리는 `proc_open`
        // 가드 **안쪽**이라 「proc_open 은 살아 있는데 getenv 만 막힌」 조합에서 그대로
        // 치명 종료한다. 판정과 `$_SERVER` 폴백은 형제 러너가 SSoT 로 갖고 있다.
        $env = array_merge(SubprocessCommandRunner::inheritedEnvironment(), [
            'APP_VERSION' => $toVersion,
            'G7_UPDATE_IN_PROGRESS' => '1',
        ]);

        // spawn 직전 config 캐시 제거. 자식은 새 프로세스라 `bootstrap/cache/config.php` 가 있으면
        // 그 캐시로 부팅하는데, 그 캐시는 이전 버전 설치본이 만든 것이다(설치 마법사·설정 저장·
        // 확장 업데이트). 캐시 부팅에서는 `.env` 도 읽지 않고 위 `$env` 의 APP_VERSION 오버라이드도
        // config 에 반영되지 않으며, 신버전 `config/app.php` 가 추가한 update 목록(쓰기 권한
        // 디렉토리 등)도 자식에게 보이지 않는다 (7.0.9→7.0.10 실사례: stale 가드 오판 +
        // `public/build/ext` 권한 정상화 누락). 부모의 메모리 config 는 영향받지 않고, 캐시는
        // Step 11 의 `ConfigCacheHelper::rebuild()` 가 모든 파일이 안착한 뒤 다시 만든다.
        ConfigCacheHelper::clear();

        // 같은 이유로 패키지 매니페스트(bootstrap/cache/packages.php · services.php)도 비운다.
        // vendor 는 Step 6/8 에서 이미 교체됐지만 두 파일은 Step 11 clearAllCaches 까지 이전
        // 설치본의 것이 남고, Laravel 은 packages.php 가 "없을 때만" 다시 만든다. 이전 설치본이
        // dev composer(require-dev 전이 의존성 laravel/mcp 의 McpServiceProvider 포함)로 깔렸다면
        // 자식은 새 vendor 에 없는 provider 를 new 하다 부팅 단계에서 죽는다 (7.0.9→7.0.10 실사례).
        // 부모 메모리의 매니페스트는 영향받지 않고, Step 11 이 package:discover 로 다시 만든다.
        //
        // 지우지 못한 파일(권한·소유권 불일치)은 로그에 남긴다. 그 상태면 자식의 자가 치유도 같은
        // 권한으로 실패하므로 증상은 이전 설치본 provider 의 「Class not found」 그대로이고, 이 기록이
        // 권한이 원인이라는 유일한 흔적이다.
        $remainingManifests = PackageManifestCacheHelper::clear();
        if ($remainingManifests !== []) {
            $manifestWarning = __('settings.core_update.console.manifest_clear_failed', [
                'paths' => implode(', ', $remainingManifests),
            ]);
            $log($manifestWarning);
            $this->warn($manifestWarning);
        }

        $process = proc_open($commandLine, $descriptors, $pipes, base_path(), $env);
        if (! is_resource($process)) {
            return $this->failSpawnWithMode(
                __('settings.core_update.console.spawn.proc_open_failed'),
                $log,
                $fromVersion,
                $toVersion,
            );
        }

        fclose($pipes[0]);

        // stdout 실시간 전달 — 상위 콘솔에서 진행 상황 확인 가능
        // 단, [HANDOFF] / [STEPS_EXECUTED] 접두사 라인은 상위 콘솔로 노출하지 않고
        // 페이로드만 보관한다 (각각 UpgradeHandoffException 재구성 / silent skip 가드용).
        $handoffPayload = null;
        $stepsExecuted = null;
        $stepsDiscovered = null;
        $stepsSkipped = null;
        while (! feof($pipes[1])) {
            $line = fgets($pipes[1]);
            if ($line !== false) {
                $trimmed = rtrim($line);
                if ($trimmed === '') {
                    continue;
                }

                if (str_starts_with($trimmed, '[HANDOFF] ')) {
                    $json = substr($trimmed, strlen('[HANDOFF] '));
                    $decoded = json_decode($json, true);
                    // 페이로드 값 검증 — array_key_exists 만으로는 비정상 입력(빈 문자열·
                    // shell metacharacter·과도 길이) 이 통과한다. resumeCommand 는 null
                    // 허용 (자식이 null 로 전달한 경우 부모가 from/to 기반 자동 생성).
                    if ($this->isValidHandoffPayload($decoded)) {
                        $handoffPayload = $decoded;
                        $log('[spawn] 핸드오프 신호 수신: after='.$decoded['afterVersion']);

                        continue;
                    }
                    // 구조/값이 깨진 핸드오프 라인 — 정상 출력으로 간주해 그대로 전달
                    if (is_array($decoded)) {
                        $log('[spawn] 핸드오프 페이로드 검증 실패 — 정상 출력으로 처리: '.json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    }
                }

                // 자식이 만든 「공개 파일이 지금 웹에서 열린다」 통보. 이 버퍼는 **소비자만**
                // 비우는데 그 소비자가 부모 프로세스에만 있어, 자식이 담은 통보는 자식 종료와
                // 함께 폐기되고 `upgrade` 로그 파일에만 남았다 — 콘솔에도 업데이트 기록에도
                // 도달하지 않았다. 자식이 이 라인으로 실어 보내고 부모가 자기 통보와 같은
                // 통로로 낸다.
                if (str_starts_with($trimmed, '[DOCROOT_EXPOSURE] ')) {
                    $json = substr($trimmed, strlen('[DOCROOT_EXPOSURE] '));
                    $decoded = json_decode($json, true);

                    if (is_array($decoded) && isset($decoded['warnings']) && is_array($decoded['warnings'])) {
                        foreach ($decoded['warnings'] as $warning) {
                            if (is_string($warning) && $warning !== '') {
                                StorageLinkHelper::recordDocrootExposureWarning($warning);
                            }
                        }

                        continue;
                    }
                }

                if (str_starts_with($trimmed, '[STEPS_EXECUTED] ')) {
                    $json = substr($trimmed, strlen('[STEPS_EXECUTED] '));
                    $decoded = json_decode($json, true);
                    if (is_array($decoded) && isset($decoded['count']) && is_int($decoded['count']) && $decoded['count'] >= 0) {
                        $stepsExecuted = $decoded['count'];
                        // discovered 는 신버전 자식만 발행하는 필드. 구버전 자식(필드 부재)은
                        // null 로 남아 handleSpawnExit 가 기존(레거시) 판정 경로를 탄다.
                        if (isset($decoded['discovered']) && is_int($decoded['discovered']) && $decoded['discovered'] >= 0) {
                            $stepsDiscovered = $decoded['discovered'];
                        }
                        // skipped 는 실행 대장이 「이미 실행됨」으로 건너뛴 스텝 수 — 7.2.0 이후 자식만 발행한다
                        if (isset($decoded['skipped']) && is_int($decoded['skipped']) && $decoded['skipped'] >= 0) {
                            $stepsSkipped = $decoded['skipped'];
                        }
                        $log('[spawn] 실행된 step 수: '.$stepsExecuted
                            .($stepsDiscovered !== null ? " (발견 {$stepsDiscovered})" : '')
                            .($stepsSkipped ? " (이미 실행돼 건너뜀 {$stepsSkipped})" : ''));

                        continue;
                    }
                }

                $this->line($trimmed);
                $log('[spawn] '.$trimmed);
            }
        }

        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        return $this->handleSpawnExit(
            $exitCode,
            $handoffPayload,
            $stepsExecuted,
            $stepsDiscovered,
            $fromVersion,
            $toVersion,
            $log,
            $stepsSkipped,
        );
    }

    /**
     * PHP 확장 사전점검 결과를 출력하고 차단 여부를 반환합니다. (공개 #151 D9)
     *
     * 새 코어 필수 확장 미충족은 오류(차단), 함께 갱신될 번들 확장의 필수 확장 미충족은 경고만 낸다.
     *
     * @param  array{core_checked: bool, core_missing: list<string>, extension_missing: array<string, list<string>>}  $result  {@see PhpRequirementPreflight} 판정 결과
     * @param  \Closure  $log  업데이트 로그 기록 콜백
     * @return bool 업데이트를 멈춰야 하면 true
     */
    private function reportPhpRequirementPreflight(array $result, \Closure $log): bool
    {
        foreach ($result['extension_missing'] as $extension => $missing) {
            $this->warn(__('settings.core_update.console.php_extension_extension_warning', [
                'extension' => $extension,
                'extensions' => implode(', ', $missing),
            ]));
            $log('PHP 확장 사전점검 경고: '.$extension.' → '.implode(', ', $missing));
        }

        if (! $result['core_checked']) {
            $log('PHP 확장 사전점검: 새 배포본에 요구 목록이 없어 코어 판정 건너뜀');

            return false;
        }

        if ($result['core_missing'] === []) {
            return false;
        }

        $this->newLine();
        $this->error(__('settings.core_update.console.php_extension_core_missing', [
            'extensions' => implode(', ', $result['core_missing']),
        ]));
        $log('PHP 확장 사전점검 실패로 중단: '.implode(', ', $result['core_missing']));

        return true;
    }

    /**
     * spawn 자식 종료 후 exit code · 신호를 해석해 성공/실패/핸드오프를 판정합니다.
     *
     * 판정 규칙 (exit=0 경우):
     *  - `[STEPS_EXECUTED]` 신호 미수신 (`$stepsExecuted === null`) → fail-fast.
     *    이전 버전 자식 (신호 미발행) 또는 silent skip 의심.
     *  - executed=0 인데 **discovered>0** → fail-fast. 범위 내에 스텝 파일이 실제로
     *    존재하는데 자식이 하나도 실행하지 못함 (gnuboard/g7#28 silent skip — 케이스 A).
     *  - executed=0 이고 **discovered=0** → 정상 통과. 해당 from~to 범위에 스텝 파일이
     *    애초에 없는 릴리즈 (예: 데이터/설정 변경 없는 패치). from<to 여도 실패 아님 (케이스 B).
     *  - discovered 신호 부재 (`null`, 구버전 자식) + executed=0 + from<to → 레거시 판정 유지
     *    (fail-fast). 신버전 자식은 항상 discovered 를 발행하므로 이 경로는 구버전 자식 한정.
     *  - executed=0 이고 skipped>0 이며 skipped >= discovered → 정상 통과. DB 를 함께 쓰는 다른 서버·실행이
     *    범위 안 스텝을 이미 끝내 실행 대장이 건너뛴 경우다. 실패로 읽고 `--force` 재개를 안내하면 안내를
     *    따른 운영자가 끝난 스텝을 다시 돌린다.
     *
     * @param  int  $exitCode  자식 프로세스 종료 코드
     * @param  array|null  $handoffPayload  파싱된 [HANDOFF] 페이로드 (없으면 null)
     * @param  int|null  $stepsExecuted  실행된 스텝 수 ([STEPS_EXECUTED] 미수신 시 null)
     * @param  int|null  $stepsDiscovered  범위 내 발견된 스텝 파일 수 (구버전 자식은 null)
     * @param  string  $fromVersion  업그레이드 시작 버전
     * @param  string  $toVersion  업그레이드 대상 버전
     * @param  \Closure  $log  로그 수집 콜백
     * @param  int|null  $stepsSkipped  실행 대장이 「이미 실행됨」으로 건너뛴 스텝 수 (7.2.0 이전 자식은 null)
     * @return bool spawn 성공 여부 (mode=fallback 실패 시 false — 호출자 in-process fallback)
     *
     * @throws UpgradeHandoffException 핸드오프 수신 또는 mode=abort 실패 시
     */
    private function handleSpawnExit(
        int $exitCode,
        ?array $handoffPayload,
        ?int $stepsExecuted,
        ?int $stepsDiscovered,
        string $fromVersion,
        string $toVersion,
        \Closure $log,
        ?int $stepsSkipped = null,
    ): bool {
        if ($exitCode === UpgradeHandoffException::EXIT_CODE && $handoffPayload !== null) {
            $log("spawn 핸드오프 종료 (exit={$exitCode})");

            // resumeCommand 가 null 이면 null 그대로 전달 — 상위 catch 에서 자동 생성.
            $resume = $handoffPayload['resumeCommand'];

            throw new UpgradeHandoffException(
                afterVersion: (string) $handoffPayload['afterVersion'],
                reason: (string) $handoffPayload['reason'],
                resumeCommand: is_string($resume) ? $resume : null,
            );
        }

        if ($exitCode === 0) {
            // 신호 미수신 — 이전 버전 자식 (신호 미발행) 또는 silent skip 의심. fail-fast.
            if ($stepsExecuted === null) {
                return $this->failSpawnWithMode(
                    __('settings.core_update.console.spawn.steps_signal_missing'),
                    $log,
                    $fromVersion,
                    $toVersion,
                );
            }

            // executed=0 + discovered=0 → 범위 내 스텝 파일 부재. 정상 통과 (케이스 B).
            // 스텝이 필요 없는 릴리즈(데이터/설정 변경 없음)를 실패로 오판하지 않는다.
            if ($stepsExecuted === 0 && $stepsDiscovered === 0) {
                $log("spawn 완료 (exit=0, 실행할 스텝 없음 — 범위 내 스텝 파일 부재, from={$fromVersion} to={$toVersion})");

                return true;
            }

            // executed=0 이지만 범위 안 스텝을 전부 다른 서버·실행이 이미 끝냈다 → 정상 통과 (실행 대장이 건너뜀).
            if ($stepsExecuted === 0 && $stepsSkipped !== null && $stepsSkipped > 0
                && ($stepsDiscovered === null || $stepsSkipped >= $stepsDiscovered)) {
                $this->info(trans_choice('settings.core_update.console.spawn.steps_already_run', $stepsSkipped, ['count' => $stepsSkipped]));
                $log("spawn 완료 (exit=0, 실행 0 — 같은 DB 의 다른 서버·실행이 이미 끝낸 스텝 건너뜀 {$stepsSkipped}, from={$fromVersion} to={$toVersion})");

                return true;
            }

            // executed=0 + (discovered>0 또는 discovered 신호 부재) + from<to → fail-fast.
            // discovered>0: 스텝 파일이 있는데 자식이 실행 못함 (gnuboard/g7#28 케이스 A).
            // discovered=null: 구버전 자식 (discovered 미발행) — 레거시 판정 유지.
            if ($stepsExecuted === 0
                && $stepsDiscovered !== 0
                && version_compare($fromVersion, $toVersion, '<')) {
                return $this->failSpawnWithMode(
                    $stepsDiscovered !== null
                        ? __('settings.core_update.console.spawn.zero_steps_discovered', ['from' => $fromVersion, 'to' => $toVersion, 'count' => $stepsDiscovered])
                        : __('settings.core_update.console.spawn.zero_steps', ['from' => $fromVersion, 'to' => $toVersion]),
                    $log,
                    $fromVersion,
                    $toVersion,
                );
            }

            $log("spawn 완료 (exit=0, steps={$stepsExecuted})");

            return true;
        }

        return $this->failSpawnWithMode(
            __('settings.core_update.console.spawn.abnormal_exit', ['code' => $exitCode]),
            $log,
            $fromVersion,
            $toVersion,
        );
    }

    /**
     * spawn 자식 프로세스 실패 시 `app.update.spawn_failure_mode` 에 따라 분기합니다.
     *
     *  - 'abort'    (기본): `UpgradeHandoffException` 을 throw 하여 부모의 in-process
     *                       fallback 진입을 차단. 부모 catch 블록이 cleanup 후 운영자에게
     *                       `core:execute-upgrade-steps` 수동 명령을 안내한다.
     *  - 'fallback' (호환): 기존 동작 — log 한 줄 남기고 false 반환. 호출자가
     *                       in-process fallback 으로 진행. 부모 메모리 stale 시 fatal 위험.
     *
     * @param  string  $reason  실패 사유 (로그/안내 메시지에 포함)
     * @param  \Closure  $log  로그 엔트리 수집 콜백
     * @param  string  $fromVersion  업그레이드 시작 버전 (handoff afterVersion / resumeCommand 구성)
     * @param  string  $toVersion  업그레이드 대상 버전 (resumeCommand 구성)
     * @return false fallback 모드일 때만 반환. abort 모드는 throw 후 미반환.
     *
     * @throws UpgradeHandoffException mode=abort 일 때
     */
    private function failSpawnWithMode(string $reason, \Closure $log, string $fromVersion, string $toVersion): bool
    {
        $mode = CoreUpdateService::spawnFailureMode();

        if ($mode === 'abort') {
            $resumeCommand = CoreUpdateService::resumeCommand($fromVersion, $toVersion);

            $log("spawn 자식 실패 — {$reason}. fail-fast 모드 abort.");

            throw new UpgradeHandoffException(
                afterVersion: $fromVersion,
                reason: __('settings.core_update.console.spawn.abort_reason', ['reason' => $reason]),
                resumeCommand: $resumeCommand,
            );
        }

        $log("{$reason} — in-process fallback 진행 (stale 메모리 위험)");

        return false;
    }

    /**
     * [HANDOFF] 페이로드의 값을 검증합니다.
     *
     * spawn 자식의 stdout 을 부모가 그대로 신뢰하면 (a) 빈 afterVersion 으로 Step 11
     * fromVersion 해석 혼란, (b) shell injection 문자열이 운영자 안내에 노출, (c) 과도한
     * reason 길이로 로그 폭증 위험. 본 메서드는 다음 4가지 키/값을 동시에 검증한다:
     *
     *  - `afterVersion`: 정규식 `/^\d+\.\d+\.\d+/` 매치 + 비어있지 않음
     *  - `reason`: string + 길이 < 500
     *  - `resumeCommand`: null 허용. string 일 때 길이 < 1000 + shell metacharacter(`;&|`$()<>`) 부재
     *
     * @param  mixed  $payload  json_decode 결과
     * @return bool 네 키가 모두 규격에 맞으면 true
     */
    private function isValidHandoffPayload($payload): bool
    {
        if (! is_array($payload)) {
            return false;
        }

        foreach (['afterVersion', 'reason', 'resumeCommand'] as $key) {
            if (! array_key_exists($key, $payload)) {
                return false;
            }
        }

        $afterVersion = $payload['afterVersion'];
        if (! is_string($afterVersion) || $afterVersion === '' || ! preg_match('/^\d+\.\d+\.\d+/', $afterVersion)) {
            return false;
        }

        $reason = $payload['reason'];
        if (! is_string($reason) || strlen($reason) >= 500) {
            return false;
        }

        $resumeCommand = $payload['resumeCommand'];
        if ($resumeCommand !== null) {
            if (! is_string($resumeCommand)) {
                return false;
            }
            if (strlen($resumeCommand) >= 1000) {
                return false;
            }
            if (preg_match('/[;&|`$()<>]/', $resumeCommand)) {
                return false;
            }
        }

        return true;
    }

    /**
     * 실행 PHP 와 서명 확인 방식을 한 줄로 알리고, `.env` `PHP_BINARY` 의 판이 다르면 경고합니다 (F20·F21, 7.2.3).
     *
     * 공유 호스팅에서 PATH 의 `php` 가 옛 판이라 운영자가 어느 PHP 로 돌고 있는지 모르는 일이 잦다. 지정 실행 파일과 계열이
     * 다르면 자식 프로세스(업그레이드 스텝·번들 갱신)가 그 판으로 뜨므로, 그 실행 파일로 다시 실행할 완성 명령을 낸다.
     *
     * @param  \Closure  $log  기록 콜백
     * @return void 반환값 없음
     */
    private function reportRunningPhp(\Closure $log): void
    {
        $runtime = PhpBinaryResolver::runtimeReport();
        $backend = app(PackageSignatureVerifier::class)->backend();

        $line = __('settings.core_update.console.running_php', [
            'path' => $runtime['binary'],
            'version' => $runtime['version'],
            'backend' => $backend->label(),
        ]);
        $this->line($line);
        $log($line);

        if ($runtime['mismatch']) {
            // 명령 이름이 두 번 실리지 않게 날 토큰으로 다시 잇는다 — 「다시 실행할 명령」과 같은 규칙(D16)
            $arguments = $this->invokedArguments() ?? 'core:update';
            $configured = (string) $runtime['configured'];
            $token = PhpBinaryResolver::shellToken($configured);

            $warning = __('settings.core_update.console.php_binary_mismatch', [
                'configured' => $configured,
                'configured_version' => (string) $runtime['configured_version'],
                'version' => $runtime['version'],
                'command' => $token.' artisan '.$arguments,
            ]);
            $this->warn($warning);
            $log($warning);
        }
    }

    /**
     * 파일을 바꾸기 전에 멈춘 실행을 「업데이트 전 그대로」로 정리하고 끝냅니다 (F5·F7, 7.2.3).
     *
     * 하는 일: ① 받은 배포본(_pending) 삭제 ② 이번 실행이 만든 백업 삭제(공간 회수) ③ 점검 모드 해제 — 이번 실행이 켰거나,
     * 켜기를 시도하다 예외가 났는데 down 파일이 남은 경우(시작 전부터 점검 중이었으면 풀지 않는다) ④ 실패 리포트와 업데이트
     * 기록(실패) ⑤ 「파일을 바꾸기 전에 멈췄습니다」 안내. 복원·composer 재설치는 안내하지 않는다 — 바뀐 파일이 없다.
     *
     * 원인(`$cause`)이 없으면(사전 검사 막힘처럼 호출부가 이미 사유를 출력한 경우) ④의 리포트와 ⑤를 생략한다.
     *
     * @param  CoreUpdateService  $service  코어 업데이트 서비스
     * @param  string|null  $pendingPath  받은 배포본 경로 (아직 없으면 null)
     * @param  string|null  $backupPath  이번 실행이 만든 백업 경로 (없으면 null)
     * @param  bool  $maintenanceEnabled  이번 실행이 점검 모드를 켰는지
     * @param  bool  $maintenanceAttempted  점검 모드 켜기를 시도했는지
     * @param  bool  $wasDownBefore  실행 전부터 점검 중이었는지
     * @param  \Throwable|null  $cause  멈춘 원인 (호출부가 사유를 이미 출력했으면 null)
     * @param  array<int, string>  $logEntries  업데이트 기록 줄
     * @param  \Closure  $log  기록 콜백
     * @param  string  $fromVersion  시작 버전
     * @param  string  $toVersion  대상 버전
     * @return int 늘 Command::FAILURE
     */
    private function abortBeforeChange(
        CoreUpdateService $service,
        ?string $pendingPath,
        ?string $backupPath,
        bool $maintenanceEnabled,
        bool $maintenanceAttempted,
        bool $wasDownBefore,
        ?\Throwable $cause,
        array &$logEntries,
        \Closure $log,
        string $fromVersion,
        string $toVersion,
    ): int {
        // 지우지 못한 자리 — 「지웠습니다」는 실제로 지웠을 때만 말한다(7.2.3, D40). 정리 함수는 일부 실패를 예외 없이 로그로만
        // 남기므로 예외 여부가 아니라 「정리 뒤에도 남아 있는가」로 잰다. 지울 것이 없었으면(배포본을 받기 전 실패·--no-backup)
        // 남은 것이 없으므로 종전 문구가 참이다
        $leftovers = [];

        if (! empty($pendingPath)) {
            $pendingRoot = CoreUpdateService::stagingRootOf($pendingPath);
            try {
                $service->cleanupPending($pendingPath);
            } catch (\Throwable $cleanupError) {
                $log('받은 배포본 정리 실패 (계속): '.$cleanupError->getMessage());
            }
            if (file_exists($pendingRoot)) {
                $leftovers[] = $pendingRoot;
                $log("받은 배포본을 다 지우지 못함: {$pendingRoot}");
            }
        }

        if (! empty($backupPath)) {
            try {
                CoreBackupHelper::deleteBackup($backupPath);
            } catch (\Throwable $deleteError) {
                $log('이번 백업 삭제 실패 (계속): '.$deleteError->getMessage());
            }
            if (file_exists($backupPath)) {
                $leftovers[] = $backupPath;
                $log("이번 백업을 다 지우지 못함: {$backupPath}");
            } else {
                $log("파일을 바꾸기 전이라 이번 백업을 지움: {$backupPath}");
            }
        }

        $maintenanceReleased = false;
        if ($maintenanceEnabled || ($maintenanceAttempted && ! $wasDownBefore && app()->isDownForMaintenance())) {
            try {
                $service->disableMaintenanceMode();
                $maintenanceReleased = true;
                $log('유지보수 모드 해제 (파일을 바꾸기 전 실패)');
            } catch (\Throwable) {
                $this->warn(__('settings.core_update.console.maintenance_disable_failed', ['command' => PhpBinaryResolver::artisanCommand('up')]));
            }
        }

        if ($cause !== null) {
            $log('파일을 바꾸기 전 실패로 중단: '.$cause->getMessage());
            try {
                $reportPath = $service->generateFailureReport($cause, $fromVersion, $toVersion);
                $this->info(__('settings.core_update.console.failure_report', ['path' => $reportPath]));
            } catch (\Throwable $reportError) {
                $log('실패 리포트 생성 실패: '.$reportError->getMessage());
            }
            // 「풀지 못했다」는 이번 실행 탓으로 사이트가 실제로 점검 중으로 남았을 때만 — 켜기가 down 파일을 쓰기 전에
            // 실패했으면 풀 것이 없다(7.2.3, 계획 대조에서 발견)
            $maintenanceLeftOn = $maintenanceAttempted && ! $maintenanceReleased && ! $wasDownBefore && app()->isDownForMaintenance();
            // 「해제했습니다」는 이번 실행이 실제로 풀었을 때만 — `--no-maintenance` 이거나 켜기가 실패해 켜지 않았으면(실행 전부터
            // 점검 중이던 사이트에서 켜기가 예외를 던진 경우 포함, D17 정정) 손대지 않았으므로 「이번 실행 전 상태 그대로」라고 알린다
            // (7.2.3 계획 대조 3회차 · 4회차 정정)
            // 지우지 못한 것이 남았으면 「지웠습니다」 대신 그 경로를 알린다(D40)
            $key = match (true) {
                $maintenanceLeftOn => 'settings.core_update.console.aborted_unchanged_maintenance_kept',
                $maintenanceReleased => 'settings.core_update.console.aborted_unchanged',
                default => 'settings.core_update.console.aborted_unchanged_maintenance_untouched',
            };
            $this->error(__($key.($leftovers === [] ? '' : '_leftovers'), [
                'error' => $cause->getMessage(),
                'command' => PhpBinaryResolver::artisanCommand('up'),
                'paths' => implode(', ', $leftovers),
            ]));
        } elseif ($leftovers !== []) {
            // 호출부가 사유를 이미 출력한 멈춤(사전 검사 막힘 등)도 남은 자리는 알린다 — 말하지 않으면 다음 실행의 공간을 조용히 먹는다
            $this->warn(__('settings.core_update.console.aborted_leftovers', ['paths' => implode(', ', $leftovers)]));
        }

        $this->saveUpdateLog($logEntries, $fromVersion, $toVersion, false);
        $this->restoreUpgradeLogOwnership();
        app(CoreUpdateService::class)->normalizeRuntimeOwnershipAfterRootRun();

        return Command::FAILURE;
    }

    /**
     * 내려받기 단계의 무결성 거절을 명령줄 문장으로 알리고 「바뀐 것 없음」으로 정리합니다 (F4, 7.2.3).
     *
     * 착수 전 판정이 놓친 경우(릴리스 조회 실패 등)의 안전망이다. 화면 문장(「미서명으로 계속」을 눌러)이 아니라 명령줄 문장을 쓰고,
     * 계속할 수 있으면 `--allow-unsigned` 를 붙인 완성 명령(실행 PHP 경로 포함)을, 차단이면 차단 안내를 낸다.
     *
     * @param  PackageIntegrityException  $e  거절 예외
     * @param  CoreUpdateService  $service  코어 업데이트 서비스
     * @param  string|null  $pendingPath  받은 배포본 경로
     * @param  string|null  $backupPath  이번 실행이 만든 백업 경로
     * @param  bool  $maintenanceEnabled  이번 실행이 점검 모드를 켰는지
     * @param  bool  $maintenanceAttempted  점검 모드 켜기를 시도했는지
     * @param  bool  $wasDownBefore  실행 전부터 점검 중이었는지
     * @param  mixed  $bar  진행 막대 (없으면 null)
     * @param  array<int, string>  $logEntries  업데이트 기록 줄
     * @param  \Closure  $log  기록 콜백
     * @param  string  $fromVersion  시작 버전
     * @param  string  $toVersion  대상 버전
     * @return int 늘 Command::FAILURE
     */
    private function abortOnDownloadIntegrity(
        PackageIntegrityException $e,
        CoreUpdateService $service,
        ?string $pendingPath,
        ?string $backupPath,
        bool $maintenanceEnabled,
        bool $maintenanceAttempted,
        bool $wasDownBefore,
        mixed $bar,
        array &$logEntries,
        \Closure $log,
        string $fromVersion,
        string $toVersion,
    ): int {
        $bar?->clear();
        $this->newLine();
        $console = $e->forConsole();
        $this->renderSignatureSource($e->verification);
        $this->error('❌ '.$console->getMessage());
        $log('내려받기 단계 패키지 서명 검증으로 중단: '.$e->integrityCode);

        if ($e->blockedByPolicy) {
            $this->line($this->blockedHintFor($e));
        } elseif ($e->canContinue) {
            $this->line(__('extension_integrity.commands.unsigned_noninteractive_hint'));
            $retry = $this->integrityRetryCommand();
            if ($retry !== null) {
                $this->line(__('extension_integrity.commands.retry_command', ['command' => $retry]));
            }
        }

        return $this->abortBeforeChange($service, $pendingPath, $backupPath, $maintenanceEnabled, $maintenanceAttempted, $wasDownBefore, $console, $logEntries, $log, $fromVersion, $toVersion);
    }

    /**
     * 백업 경로에서 실제로 복원할 수 있는지 확인합니다.
     *
     * @param  string|null  $backupPath  백업 디렉토리 경로
     * @return bool 디렉토리가 있으면 true
     */
    protected function backupIsRestorable(?string $backupPath): bool
    {
        return is_string($backupPath) && $backupPath !== '' && is_dir($backupPath);
    }

    /**
     * 확정(새 버전 기록·백업 삭제) 뒤 마무리 단계에서 난 오류를 알립니다.
     *
     * 이 시점에는 되돌릴 것이 없습니다 — 파일 복원·번들 배치 기록 되돌림·실패 기록을 하지 않고,
     * 업데이트가 적용됐다는 사실과 끝내지 못한 단계, 손으로 마저 끝내는 명령을 안내합니다.
     *
     * @param  \Throwable  $e  마무리 단계에서 난 오류
     * @param  CoreUpdateService  $service  코어 업데이트 서비스
     * @param  string  $fromVersion  업데이트 전 버전
     * @param  string  $toVersion  적용된 버전
     * @param  string  $stage  실패한 마무리 단계 키
     * @param  bool  $maintenanceEnabled  유지보수 모드가 아직 켜져 있는지
     * @param  bool  $updateLogSaved  업데이트 기록을 이미 남겼는지
     * @param  array<int, string>  $logEntries  업데이트 기록 줄
     * @return int 종료 코드 (항상 실패)
     */
    protected function reportPostCommitFailure(
        \Throwable $e,
        CoreUpdateService $service,
        string $fromVersion,
        string $toVersion,
        string $stage,
        bool $maintenanceEnabled,
        bool $updateLogSaved,
        array $logEntries,
    ): int {
        $this->error(__('settings.core_update.console.post_commit_failed', [
            'version' => $toVersion,
            'step' => __('settings.core_update.console.post_commit_stage.'.$stage),
            'message' => $e->getMessage(),
        ]));
        $this->newLine();
        $this->line(__('settings.core_update.console.post_commit_next_steps'));
        foreach (['config:cache', 'route:cache', 'hooks:cache'] as $command) {
            $this->line('  '.PhpBinaryResolver::artisanCommand($command));
        }
        $this->line(__('settings.core_update.console.post_commit_extensions_hint'));
        foreach (['module', 'plugin', 'template'] as $type) {
            $this->line('  '.PhpBinaryResolver::artisanCommand($type.':update <identifier> --source=bundled'));
        }

        // 새 버전이 적용됐으니 사이트를 열어 둔다 — 유지보수 해제 전에 실패했을 때만 해당
        if ($maintenanceEnabled) {
            try {
                $service->disableMaintenanceMode();
                // 되돌린 것이 없으므로 「복원 완료」 계열 문구(maintenance_disabled)를 쓰지 않는다
                $this->info(__('settings.core_update.console.post_commit_maintenance_disabled'));
            } catch (\Throwable) {
                $this->warn(__('settings.core_update.console.maintenance_disable_failed', ['command' => PhpBinaryResolver::artisanCommand('up')]));
            }
        }

        // 업데이트 자체는 성공이다 — 기록을 아직 남기지 못했으면 성공 기록으로 남긴다(실패 기록을 겹쳐 남기지 않는다)
        if (! $updateLogSaved) {
            try {
                $this->saveUpdateLog($logEntries, $fromVersion, $toVersion, true);
            } catch (\Throwable) {
                // 기록 저장 실패는 안내를 막지 않는다
            }
        }

        try {
            $this->restoreUpgradeLogOwnership();
            $service->normalizeRuntimeOwnershipAfterRootRun();
        } catch (\Throwable) {
            // 소유권 정리 실패는 안내를 막지 않는다
        }

        return Command::FAILURE;
    }

    /**
     * 롤백 시 공식 번들 배치 기록을 업데이트 전 내용으로 되돌립니다(없었으면 지웁니다).
     *
     * @param  BundledSourcePlanner  $planner  판정 서비스 (기록 경로 제공)
     * @param  string|null  $previous  업데이트 전 기록 내용 (없었으면 null)
     * @param  \Closure  $log  업데이트 로그 수집 콜백
     * @return void 반환값 없음
     */
    private function restoreBundledRecord(BundledSourcePlanner $planner, ?string $previous, \Closure $log): void
    {
        try {
            $path = $planner->recordPath();
            if ($previous === null) {
                @unlink($path);
            } else {
                file_put_contents($path, $previous);
            }
            $log('공식 번들 배치 기록 복원');
        } catch (\Throwable $e) {
            $log('공식 번들 배치 기록 복원 실패 (계속 진행): '.$e->getMessage());
        }
    }

    /**
     * 파일 적용 방식(증분/prune/fallback)과 통계를 사용자에게 요약 출력합니다.
     *
     * @param  bool  $prune  --prune 지정 여부
     * @param  array<int, string>|null  $applyList  증분 적용 대상 목록 (null 이면 전체 덮어쓰기)
     * @param  array{apply:array<int,string>, added_count:int, changed_count:int, has_symlink:bool}|null  $applyStats  computeApplyList 산출 통계
     * @return void 반환값 없음
     */
    private function summarizeApplyMode(bool $prune, ?array $applyList, ?array $applyStats): void
    {
        if ($prune) {
            $this->line(__('settings.core_update.apply_mode_prune'));
            $this->newLine();

            return;
        }

        if ($applyList === null) {
            // 백업 부재 또는 산출 실패 → 전체 덮어쓰기로 회귀
            $this->warn(__('settings.core_update.apply_mode_fallback'));
            $this->newLine();

            return;
        }

        // 증분 모드
        $added = $applyStats['added_count'] ?? 0;
        $changed = $applyStats['changed_count'] ?? 0;
        $this->line(__('settings.core_update.apply_mode_incremental', [
            'added' => $added,
            'changed' => $changed,
        ]));
        $this->line(__('settings.core_update.apply_mode_incremental_prune_hint'));
        $this->newLine();
    }

    /**
     * custom 자리 사전 검사로 업데이트를 멈춘 이유를 출력하고 관리자 화면용 기록을 남깁니다.
     *
     * @param  array{reserved_files: array<int, string>, conflicts: array<int, array<string, string>>}  $result  검사 결과
     * @param  string  $toVersion  시도한 새 코어 버전
     * @param  \Closure  $log  업데이트 로그 기록 함수
     * @return void 반환값 없음
     */
    private function reportCustomPreflightBlock(array $result, string $toVersion, \Closure $log): void
    {
        CustomUpdatePreflight::record($toVersion, $result);

        $this->newLine();
        $this->error(__('settings.core_update.custom_preflight_blocked', ['version' => $toVersion]));

        if ($result['reserved_files'] !== []) {
            $this->line(__('settings.core_update.reserved_paths_in_release', ['paths' => implode(', ', $result['reserved_files'])]));
            $log('custom 예약 자리에 배포본 파일 — 업데이트 중단: '.implode(', ', $result['reserved_files']));
        }

        if ($result['conflicts'] !== []) {
            $this->table(
                [
                    __('settings.core_update.custom_conflict_package'),
                    __('settings.core_update.custom_conflict_reason'),
                    __('settings.core_update.custom_conflict_core'),
                ],
                array_map(fn (array $c) => [
                    $c['package'].' ('.$c['installed'].')',
                    $c['type'] === CustomPackageConflictChecker::TYPE_DUPLICATE
                        ? __('settings.core_update.custom_conflict_duplicate')
                        : __('settings.core_update.custom_conflict_constraint', ['requires' => $c['requires'], 'constraint' => $c['constraint']]),
                    $c['core_package'].' '.$c['core_version'],
                ], $result['conflicts']),
            );
            $this->line(__('settings.core_update.custom_conflict_fix', ['command' => PhpBinaryResolver::artisanCommand('custom:check'), 'command2' => PhpBinaryResolver::artisanCommand('custom:vendor-bundle')]));
            $log('개발자 패키지 충돌 — 업데이트 중단: '.implode(', ', array_map(fn (array $c) => $c['package'].'→'.$c['core_package'], $result['conflicts'])));
        }
    }

    /**
     * 업데이트 로그를 파일로 저장합니다.
     *
     * @param  array  $entries  로그 엔트리 목록
     * @param  string  $fromVersion  시작 버전
     * @param  string  $toVersion  종료 버전
     * @param  bool  $success  성공 여부
     * @return void 반환값 없음
     */
    private function saveUpdateLog(array $entries, string $fromVersion, string $toVersion, bool $success): void
    {
        // 이름은 생산자 단일 지점이 만든다 — 정리 주체(`StorageLeftoverPruneService`)가
        // 같은 규칙을 읽어야 이 로그가 회수 모집단에 든다.
        $logPath = CoreUpdateService::updateReportPath($success ? 'success' : 'failed');

        $header = implode("\n", [
            '=== 그누보드7 코어 업데이트 로그 ===',
            '상태: '.($success ? '성공' : '실패'),
            // audit:allow datetime-display-user-timezone reason: 서버 로그·리포트 파일 — UTC 기록
            '날짜: '.date('Y-m-d H:i:s'),
            "시작 버전: {$fromVersion}",
            "대상 버전: {$toVersion}",
            '',
            '=== 실행 로그 ===',
        ]);

        $content = $header."\n".implode("\n", $entries)."\n";

        file_put_contents($logPath, $content);
        // sudo 업데이트가 로그 파일을 root 소유로 만들면 이후 www-data 의 tinker/로그 쓰기가
        // 거부된다. 부모(storage/logs) 소유권을 상속한다(멱등, sudo 없으면 silent no-op).
        FilePermissionHelper::inheritOwnershipFromParent($logPath);

        Log::info("코어 업데이트 로그 저장: {$logPath}");
    }

    /**
     * 훅 캐시를 새 프로세스에서 다시 굽고, 실패하면 운영자에게 수동 명령을 안내합니다.
     *
     * 이 프로세스는 이전 코드로 부팅했으므로 여기서 구운 훅 캐시는 이전 리스너 구독을 담을 수 있다.
     * 새 프로세스는 디스크의 새 코드로 부팅한다. 실패해도 업데이트는 되돌리지 않는다(공개 #138 후속).
     *
     * @param  \Closure  $log  업데이트 로그 기록 콜백
     * @return void 반환값 없음
     */
    private function rebuildHookCacheInFreshProcess(\Closure $log): void
    {
        $hookCache = HookCacheFreshProcess::run(['hooks:cache']);
        if ($hookCache['ok']) {
            $log('훅 캐시 재생성 완료 (새 프로세스)');

            return;
        }

        $message = __('settings.core_update.console.hook_cache_failed', ['output' => $hookCache['output'], 'command' => PhpBinaryResolver::artisanCommand('hooks:cache')]);
        $log($message);
        $this->warn($message);
    }

    /**
     * 코어 업데이트(부모 프로세스)가 생성한 upgrade 로그 파일의 소유권을 부모(storage/logs)
     * 로 정합합니다 — **spawn 실패로 부모가 upgrade step 을 in-process 로 직접 실행한 경우** 대비.
     *
     * upgrade 로그(`upgrade-YYYY-MM-DD.log`)를 만드는 주체는 두 갈래다:
     *  - spawn 성공: 자식(ExecuteUpgradeStepsCommand)이 로그 생성 → 자식이 자기 종료 직전 정합
     *  - spawn 실패(fallback): 부모가 runUpgradeSteps + reloadCoreConfigAndResync 를 직접 실행
     *    하여 부모 프로세스가 upgrade 로그를 root 로 생성 → **부모가** 정합해야 한다.
     *
     * sudo 업데이트는 root 로 실행되어 로그를 root 소유로 만들고, 이후 www-data(php-fpm) 의
     * module:update upgrade step 이 같은 날짜 로그에 append 하지 못해 Permission denied 로
     * 실패한다. 본 메서드를 코어 업데이트의 모든 로그 쓰기가 끝난 종료 시점(각 return 직전)에
     * 호출한다. **본 메서드 자체는 로그를 쓰지 않는다**(쓰면 다시 root 가 됨). silent no-op 멱등.
     *
     * @return void 반환값 없음
     */
    private function restoreUpgradeLogOwnership(): void
    {
        $logsDir = storage_path('logs');
        if (! is_dir($logsDir)) {
            return;
        }

        // 코어('upgrade-*.log') + 확장('extension-upgrade-*.log') 두 채널의 daily 로그를 모두
        // 정합한다. glob 'upgrade-*.log' 는 'extension-' 접두사 파일을 매칭하지 못하므로
        // 두 패턴을 각각 순회한다.
        //
        // `glob` 은 하드닝 프로필이 흔히 막는 이름이고, 이 커맨드는 무CLI 환경에서
        // `InProcessCommandRunner` 로 **웹 요청 안에서** 실행된다 — 막힌 호스팅에서는
        // 함수 테이블에 없어 `Error`(치명)이고 `?: []` 는 그것을 막지 못한다(false 만 받는다).
        // 소유권 정합은 실패해도 업데이트 자체를 되돌릴 이유가 없으므로 조용히 건너뛴다.
        if (! ExecutionEnvironment::hasFunction('glob')) {
            return;
        }

        foreach (['upgrade-*.log', 'extension-upgrade-*.log'] as $pattern) {
            foreach (glob($logsDir.DIRECTORY_SEPARATOR.$pattern) ?: [] as $logFile) {
                FilePermissionHelper::inheritOwnershipFromParent($logFile);
            }
        }
    }

    /**
     * 현재 실행 사용자와 코어 파일 소유자가 다른 경우 경고를 표시합니다.
     *
     * 공유 호스팅에서 FTP 사용자(파일 소유자)와 SSH 사용자, 또는 SSH 사용자와
     * www-data 가 다른 경우 권한 거부가 발생할 수 있습니다. 차단하지는 않고
     * 사용자가 직접 판단하도록 경고만 출력합니다.
     *
     * @param  \Closure  $log  내부 로그 누적 콜백
     * @return void 반환값 없음
     */
    private function warnIfFileOwnerMismatch(\Closure $log): void
    {
        if (! function_exists('posix_geteuid') || ! function_exists('posix_getpwuid')) {
            return; // Windows 또는 posix 확장 미설치
        }

        $coreFile = base_path('composer.json');
        if (! file_exists($coreFile)) {
            return;
        }

        $currentUid = posix_geteuid();
        $ownerUid = fileowner($coreFile);

        if ($currentUid === $ownerUid) {
            return;
        }

        $currentUser = posix_getpwuid($currentUid)['name'] ?? (string) $currentUid;
        $ownerUser = posix_getpwuid($ownerUid)['name'] ?? (string) $ownerUid;

        $this->newLine();
        $this->warn('⚠ '.__('settings.core_update.console.owner_mismatch'));
        $this->warn('  '.__('settings.core_update.console.owner_mismatch_current', ['user' => $currentUser, 'uid' => $currentUid]));
        $this->warn('  '.__('settings.core_update.console.owner_mismatch_owner', ['user' => $ownerUser, 'uid' => $ownerUid]));
        $this->warn('  → '.__('settings.core_update.console.owner_mismatch_hint'));
        $this->newLine();

        $log("권한 경고: 실행자={$currentUser}({$currentUid}) vs 소유자={$ownerUser}({$ownerUid})");

        Log::warning('core:update 실행 사용자가 코어 파일 소유자와 다름', [
            'current_uid' => $currentUid,
            'current_user' => $currentUser,
            'owner_uid' => $ownerUid,
            'owner_user' => $ownerUser,
        ]);
    }

    /**
     * 업그레이드 스텝 재실행 명령을 실행 사용자 권한에 맞는 안내와 함께 출력합니다.
     *
     * 배경: sudo(root) 로 `core:update` 를 실행하면 업그레이드 스텝 spawn 자식이 root 로
     * 돌아가고, 그 자식이 실패(proc_open 미지원 · 비정상 종료 · silent skip)하면 스텝이
     * 미실행 상태로 남아 운영자에게 재실행을 안내한다. 이때 운영자가 안내받은 명령을 그대로
     * root 로 재실행하면 스텝이 만드는 파일·캐시가 root 소유로 생성되어, 이후 웹서버
     * (php-fpm www-data 등) 요청이 그 경로에 쓰기 실패한다.
     *
     * 실행 환경을 4가지로 분기해 안내한다:
     *  1. non-root (일반 SSH 사용자 = 파일 소유자) 또는 posix 미지원(Windows 등)
     *     → 명령만 그대로 안내 (권한 분기 불필요, 공유 호스팅 = 웹서버·PHP·실행 유저 동일 포함).
     *  2. root 실행 + 웹서버 계정 식별 가능 + 실행 사용자와 다름
     *     → `sudo -u {webUser}` 로 재실행 안내 + root 그대로 실행 시 위험 경고.
     *  3. root 실행 + 웹서버 계정을 root 로 추정 (root 로 서비스하는 비표준/컨테이너 구성)
     *     → 권한 문제 없으므로 명령만 그대로 안내.
     *  4. root 실행 + 웹서버 계정 식별 불가 (스냅샷/추정 실패)
     *     → 명령 그대로 안내하되 "웹서버 계정으로 실행" 일반 경고 (계정명 미상).
     *
     * @param  string  $resumeCommand  재실행할 `core:execute-upgrade-steps` 명령
     * @return void 반환값 없음
     */
    private function surfaceResumeCommandWithPermissionGuidance(string $resumeCommand): void
    {
        [$mode, $webUser] = $this->classifyResumeExecutionContext();

        $this->renderResumeGuidance($resumeCommand, $mode, $webUser);
    }

    /**
     * 실행 환경 모드에 따라 재실행 명령과 권한 안내를 콘솔에 출력합니다.
     *
     * `classifyResumeExecutionContext()` 판정 결과를 입력으로 받아 출력만 담당한다 —
     * posix/파일시스템 상태에 의존하지 않으므로 4가지 모드 전부 결정적으로 테스트 가능하다.
     *
     * @param  string  $resumeCommand  재실행할 `core:execute-upgrade-steps` 명령
     * @param  string  $mode  `classifyResumeExecutionContext()` 가 반환한 실행 환경 모드
     * @param  string|null  $webUser  웹서버 계정명 (`root_web_known` 일 때만 유효)
     * @return void 반환값 없음
     */
    private function renderResumeGuidance(string $resumeCommand, string $mode, ?string $webUser): void
    {
        // 케이스 1·3: 권한 분기 불필요 — 명령만 그대로 안내.
        //  - non_root: 일반 SSH 사용자 / 공유 호스팅(웹서버=PHP=실행 유저 동일) / posix 미지원
        //  - root_web_symmetric: root 로 서비스하는 구성 → 재실행도 root 로 무해
        if ($mode === 'non_root' || $mode === 'root_web_symmetric') {
            $this->line("  {$resumeCommand}");

            // `APP_VERSION=<판> php artisan …` 접두는 POSIX 셸 문법이다 — PowerShell 에서는 명령 이름으로 읽혀 실행되지 않으므로
            // 같은 명령의 PowerShell 형식도 함께 안내한다. sudo 분기(아래)는 POSIX 서버 전용이라 붙이지 않는다.
            $powershell = self::powershellResumeCommand($resumeCommand);
            if ($powershell !== null) {
                $this->line('  '.__('settings.core_update.console.resume_command_powershell', ['command' => $powershell]));
            }

            return;
        }

        // 케이스 2: root 실행 + 웹서버 계정 식별 → 웹서버 권한 재실행 안내.
        if ($mode === 'root_web_known' && $webUser !== null) {
            $this->line("  sudo -u {$webUser} {$resumeCommand}");
            $this->newLine();
            $this->warn('⚠ '.__('settings.core_update.console.resume_root_known_warning', ['user' => $webUser]));

            return;
        }

        // 케이스 4: root 실행 + 웹서버 계정 식별 불가 — 계정명 미상 상태의 일반 경고.
        $this->line('  '.__('settings.core_update.console.resume_command_unknown_user', ['command' => $resumeCommand]));
        $this->newLine();
        $this->warn('⚠ '.__('settings.core_update.console.resume_root_unknown_warning'));
        $this->warn('  '.__('settings.core_update.console.resume_root_unknown_hint'));
    }

    /**
     * `APP_VERSION=<판> …` 접두가 붙은 재개 명령의 PowerShell 형식을 만듭니다 — 접두가 없으면 null(두 셸에서 같다).
     *
     * @param  string  $resumeCommand  POSIX 셸 재개 명령
     * @return string|null `$env:APP_VERSION='<판>'; …` 형식, 접두가 없으면 null
     */
    private static function powershellResumeCommand(string $resumeCommand): ?string
    {
        if (! preg_match('/^APP_VERSION=(\S+)\s+(.+)$/', $resumeCommand, $m)) {
            return null;
        }

        return sprintf("\$env:APP_VERSION='%s'; %s", $m[1], $m[2]);
    }

    /**
     * 재실행 안내의 실행 환경을 분류합니다.
     *
     * 반환하는 모드:
     *  - `non_root`           : posix 미지원 또는 현재 유효 사용자가 root 가 아님
     *                           (일반 SSH 사용자 = 파일 소유자, 공유 호스팅 대칭 구성 포함).
     *  - `root_web_known`     : root 실행 + 웹서버 계정 식별 성공 + 실행 사용자(root)와 다름.
     *  - `root_web_symmetric` : root 실행 + 웹서버 계정이 root 로 추정됨 (root 서비스 구성).
     *  - `root_web_unknown`   : root 실행 + 웹서버 계정 추정 실패 (스냅샷/추정 불가).
     *
     * 판정은 `FilePermissionHelper::describeWebServerAccount()` 가 소유한다 — 정적 게시 상태·게시
     * 명령(`ext-static:*`)의 root 경고와 같은 4분기를 공유하기 위해 옮겼다. 이 메서드는
     * 그 결과를 종전 반환 형태(`[모드, 계정명]`)로 바꿔 주는 위임만 한다.
     *
     * @return array{0: string, 1: string|null} [모드, 웹서버 계정명 또는 null]
     */
    private function classifyResumeExecutionContext(): array
    {
        $account = FilePermissionHelper::describeWebServerAccount();

        return [$account['mode'], $account['name']];
    }

    /**
     * `public/storage` 복구가 문서 루트 **안**에 공개 파일 사본을 남겼으면 운영자에게 알립니다.
     *
     * 그 상태는 「지금 웹에서 열린다」는 뜻이라 형제 축(루트 진입·보호 파일)과 같은 위험
     * 등급이다. 종전에는 그 사실이 `upgrade` 로그 채널에만 남아, 콘솔에는 「확인/복구 완료」만
     * 뜨고 운영자는 노출을 알 수 없었다.
     *
     * @param  callable  $log  업데이트 기록 기록기
     * @return void 반환값 없음
     */
    private function surfaceDocrootExposureWarnings(callable $log): void
    {
        $warnings = StorageLinkHelper::takeDocrootExposureWarnings();

        if (empty($warnings)) {
            return;
        }

        $this->newLine();
        // 이 통로에는 등급이 다른 두 종류가 섞인다 — 「지금 웹에서 열린다」(웹 트리 안
        // 폴백)와 「옮기는 데 성공했으니 확인 후 지워라」(정상 결과)다. 머리말이 전자를
        // 단정하면 문서 루트가 `public/` 인 표준 배치(절대다수)에서 노출이 아닌 상태에
        // 노출 경보가 뜬다. 형제 축(`surfaceRootFileWarnings`)이 같은 이유로 단정 대신
        // 완화 표현을 쓴다 — 등급은 각 문구가 스스로 말한다.
        $this->warn(__('settings.core_update.console.docroot_exposure_header'));
        foreach ($warnings as $warning) {
            $this->warn('  - '.$warning);
            $log('[storage-link] '.$warning);
        }
        $this->newLine();
    }

    /**
     * 루트 진입·보호 파일(`.htaccess`) 갱신 실패를 운영자에게 노출합니다.
     *
     * 이 갱신은 실패해도 업데이트를 세우지 않는다 — 다른 코어 파일은 이미 신 버전이라
     * 여기서 중단하면 중간 상태가 남는다. 대신 **반드시 보이게** 한다: 종전에는 갱신기가
     * 실패를 판정하고도 그 값을 호출부가 버려, 콘솔에는 「코어 파일 적용 완료」만 뜨고
     * 보호 규칙은 구버전으로 남았다. `$log()` 로도 흘려 업데이트 기록에 남긴다 — 콘솔은
     * 스크롤로 사라지지만 그 기록은 남는다.
     *
     * @param  CoreUpdateService  $service  경고를 누적한 서비스
     * @param  callable  $log  업데이트 기록 기록기
     * @param  list<string>  $alreadySurfaced  적용 단계가 이미 출력한 경고 — 다시 찍지 않는다
     * @return list<string> 경고 버퍼 전체 — 뒤이은 되돌리기가 「해당 없어졌다」를 알릴 때 쓴다
     */
    private function surfaceRootFileWarnings(CoreUpdateService $service, callable $log, array $alreadySurfaced = []): array
    {
        // 예외 경로 전용 — 적용이 예외로 끊기면 반환값이 없어 게터로만 그 실행의 판정 결과를
        // 되찾을 수 있다. 정상 경로·롤백 경로는 반환값(`root_file_warnings`)을 `surfaceWarnings()`
        // 에 직접 넘긴다 (G3 회차 16 W2 C-6).
        // 적용이 끝난 뒤의 실패(마이그레이션 등)에서는 버퍼가 적용 단계가 이미 찍은 안내를 그대로 들고 있다 — 같은 내용을
        // 두 번 찍지 않도록 새 것만 출력한다(`.dist` 안내가 2회 찍히던 문제).
        $warnings = array_values(array_filter($service->getLastRootFileWarnings(), 'is_string'));
        $this->surfaceWarnings(array_values(array_diff($warnings, $alreadySurfaced)), $log);

        return $warnings;
    }

    /**
     * 번들 출하 목록 대조 결과(새 판이 지운 번들 파일 정리)를 콘솔과 업데이트 기록에 출력합니다.
     *
     * @param  array<string, mixed>  $report  `applyUpdate()` 반환값의 `bundled_prune`
     * @param  callable  $log  업데이트 기록 기록기
     * @return void 반환값 없음
     */
    private function surfaceBundledPrune(array $report, callable $log): void
    {
        $removed = array_values((array) ($report['removed'] ?? []));
        $kept = array_values((array) ($report['kept_modified'] ?? []));

        if ($removed !== []) {
            $this->newLine();
            $this->line(trans_count('settings.core_update.console.bundled_pruned', ['count' => count($removed)]));
            $log(sprintf('새 판이 지운 번들 파일 %d개 정리: %s', count($removed), implode(', ', $removed)));
        }

        if ($kept !== []) {
            $this->newLine();
            $this->warn(trans_count('settings.core_update.console.bundled_prune_kept_modified', ['count' => count($kept)]));
            foreach ($kept as $path) {
                $this->warn('  - '.$path);
            }
            $log('새 판이 지운 번들 파일 중 고쳐진 것은 남김: '.implode(', ', $kept));
        }
    }

    /**
     * 루트 진입·보호 파일 경고 목록을 콘솔과 업데이트 기록에 출력합니다.
     *
     * @param  list<string>  $warnings  `applyUpdate()`/`restoreFromBackup()` 반환값의 `root_file_warnings`
     * @param  callable  $log  업데이트 기록 기록기
     * @return void 반환값 없음
     */
    private function surfaceWarnings(array $warnings, callable $log): void
    {
        if (empty($warnings)) {
            return;
        }

        $this->newLine();
        // 이 통로가 나르는 것은 실패만이 아니다 — 「마커가 없어 갱신하지 않았다」(코어 보호
        // 규칙 미적용)와 「되돌린 뒤 파일이 없다」도 여기로 온다. 헤더가 실패만 말하면 그 둘이
        // 실패로 읽히거나, 반대로 실패가 아니라는 이유로 이 통로에서 빠진다.
        $this->warn(__('settings.core_update.console.root_files_header'));
        foreach ($warnings as $warning) {
            $this->warn('  - '.$warning);
            $log('[root-files] '.$warning);
        }
        $this->newLine();
    }

    /**
     * `restoreOwnership()` 직후 누적된 권한 정상화 실패 경고를 콘솔/로그에 즉시 노출합니다.
     *
     * 운영자가 sudo 환경 결함(파일시스템 ACL, immutable 비트, NFS 권한 거부 등) 으로
     * 일부 경로 chown / chmod 실패 시 그 경로와 운영자 수동 복구 명령을 즉시 보여준다.
     * 본 메서드 호출 후 service 의 `lastPermissionWarnings` 가 다음 호출 시 초기화되므로
     * 매 `restoreOwnership` 직후 1회 호출 패턴이 정합.
     *
     * @param  CoreUpdateService  $service  코어 업데이트 서비스 (누적된 권한 경고 보유)
     * @param  callable  $log  내부 로그 누적 콜백 (`saveUpdateLog` 입력용)
     * @return void 반환값 없음
     */
    private function surfacePermissionWarnings(CoreUpdateService $service, callable $log): void
    {
        $warnings = $service->getLastPermissionWarnings();
        if (empty($warnings)) {
            return;
        }

        $this->newLine();
        $this->warn('⚠ '.__('settings.core_update.console.permission_failed'));
        foreach ($warnings as $w) {
            $kind = $w['kind'] === 'chown'
                ? __('settings.core_update.console.permission_kinds.chown')
                : __('settings.core_update.console.permission_kinds.group_write');
            $this->warn('  - '.__('settings.core_update.console.permission_failed_item', [
                'target' => $w['target'],
                'kind' => $kind,
                'count' => (int) $w['failed'],
            ]));
            foreach (array_slice($w['failed_paths'], 0, 5) as $p) {
                $this->line("      · {$p}");
            }
            if (count($w['failed_paths']) > 5) {
                $this->line('      · '.__('settings.core_update.console.permission_more_paths', ['count' => (int) $w['failed']]));
            }
        }
        $this->newLine();
        $this->line('  '.__('settings.core_update.console.permission_recovery_example'));
        $this->line('    sudo chown -R <owner>:<group> <path>');
        $this->line('    sudo chmod -R g+w <path>');
        $this->newLine();

        $log(sprintf('권한 정상화 실패 %d 건 — 운영자 수동 복구 필요', count($warnings)));
    }

    /**
     * 업그레이드 스텝 핸드오프로 멈춘 실행의 종료 코드를 정하고 안내 1줄을 남깁니다.
     *
     * 파일·설정은 새 버전이지만 스텝이 남아 재개 명령이 필요하다 — 단독 `core:execute-upgrade-steps` 가 같은 상황에서
     * 돌려주는 값({@see UpgradeHandoffException::EXIT_CODE}, 75)과 맞춘다. 종전에는 0 이라 비대화형 스크립트가 성공으로
     * 읽고 재개 명령을 건너뛰었다.
     *
     * @return int `UpgradeHandoffException::EXIT_CODE` (75)
     */
    protected function handoffExitCode(): int
    {
        $this->warn(__('settings.core_update.console.handoff_exit_code', ['code' => UpgradeHandoffException::EXIT_CODE]));

        return UpgradeHandoffException::EXIT_CODE;
    }
}
