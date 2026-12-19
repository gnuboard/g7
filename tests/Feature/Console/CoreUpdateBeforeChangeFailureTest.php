<?php

namespace Tests\Feature\Console;

use App\Console\Commands\Core\CoreUpdateCommand;
use App\Exceptions\PackageIntegrityException;
use App\Extension\Helpers\CoreBackupHelper;
use App\Extension\Integrity\PackageVerification;
use App\Extension\Integrity\PackageVerificationStatus;
use App\Services\CoreUpdateService;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\File;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * `core:update` 가 사이트 파일을 바꾸기 전에 멈추면 「업데이트 전 그대로」로 정리한다 (F5·F7, 7.2.3).
 *
 * 종전에는 다운로드·백업·점검 켜기 중의 실패도 「백업에서 복원 / composer 재설치」 수동 복구 안내로 끝나, 바뀐 것이 없는
 * 사이트의 운영자가 불필요한 복구를 하려 했다. 실제 업데이트는 파일·DB 를 바꾸므로 정리 메서드를 직접 부르고,
 * 일반 catch 의 분기는 소스 계약으로 잠근다.
 *
 * @scenario-manifest tests/scenarios/package-integrity.yaml
 */
class CoreUpdateBeforeChangeFailureTest extends TestCase
{
    /** @var list<string> 시험 전부터 있던 업데이트 기록 파일 */
    private array $existingLogs = [];

    /**
     * 시험 전 업데이트 기록 파일 목록을 잡아 둔다 — 정리 메서드가 실패 기록을 남기므로 시험이 만든 것만 지운다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->existingLogs = $this->updateLogs();
    }

    /**
     * 이 시험이 만든 업데이트 기록 파일만 지운다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        foreach (array_diff($this->updateLogs(), $this->existingLogs) as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    /**
     * 업데이트 기록 파일 목록.
     *
     * @return list<string> 경로 목록
     */
    private function updateLogs(): array
    {
        $sample = CoreUpdateService::updateReportPath('failed');

        return glob(dirname($sample).DIRECTORY_SEPARATOR.(string) preg_replace(['/failed/', '/\d{8}_\d{6}/'], ['*', '*'], basename($sample))) ?: [];
    }

    /**
     * 정리 — 받은 배포본·이번 백업 삭제, 점검 해제, 「바뀐 것 없음」 안내. 복원·composer 안내는 없다.
     *
     * @scenario case=console_abort_before_change
     *
     * @effects console_failure_before_change_releases_maintenance_without_restore_guidance
     *
     * @return void 반환값 없음
     */
    public function test_abort_before_change_cleans_up_and_reports_unchanged(): void
    {
        $backup = storage_path('framework/testing/core_backup_'.uniqid());
        File::ensureDirectoryExists($backup);
        file_put_contents($backup.'/marker.txt', 'x');

        $service = Mockery::mock(CoreUpdateService::class);
        $service->shouldReceive('cleanupPending')->once()->with('/tmp/pending-x');
        $service->shouldReceive('disableMaintenanceMode')->once();
        $service->shouldReceive('generateFailureReport')->once()->andReturn(storage_path('logs/core_update_failure_test.log'));
        $service->shouldReceive('normalizeRuntimeOwnershipAfterRootRun')->zeroOrMoreTimes();
        $this->app->instance(CoreUpdateService::class, $service);

        [$command, $buffer] = $this->command();
        $entries = [];

        try {
            $exit = (new ReflectionMethod(CoreUpdateCommand::class, 'abortBeforeChange'))->invokeArgs($command, [
                $service, '/tmp/pending-x', $backup, true, true, false, new \RuntimeException('download failed'),
                &$entries, function (string $m) use (&$entries) {
                    $entries[] = $m;
                }, '7.2.2', '7.2.3',
            ]);
        } finally {
            $output = $buffer->fetch();
        }

        $this->assertSame(1, $exit);
        $this->assertDirectoryDoesNotExist($backup, '이번 실행이 만든 백업은 지운다');
        $this->assertStringContainsString(__('settings.core_update.console.aborted_unchanged', ['error' => 'download failed', 'command' => PHP_BINARY.' artisan up']), $output);
        $this->assertStringNotContainsString('composer install', $output);
        $this->assertStringNotContainsString(__('settings.core_update.console.manual_recovery_required'), $output);
    }

    /**
     * 지우지 못한 것이 남으면 「지웠습니다」라고 하지 않는다 — 남은 경로를 알린다(7.2.3, D40). 세 점검 상태 모두.
     *
     * 받은 배포본은 정리(대역)가 지우지 못한 채 남고, 이번 백업은 안에 쓰기 금지 폴더가 있어 삭제가 예외 없이 일부만 된다 —
     * 정리 함수가 실패를 로그로만 남기는 실제 모양 그대로다.
     *
     * @scenario case=console_abort_before_change
     *
     * @effects console_failure_before_change_releases_maintenance_without_restore_guidance
     *
     * @param  string  $state  점검 상태 (released · untouched · kept)
     * @return void 반환값 없음
     */
    #[DataProvider('maintenanceStates')]
    public function test_abort_reports_paths_it_could_not_remove(string $state): void
    {
        $pending = storage_path('framework/testing/core_pending_'.uniqid());
        File::ensureDirectoryExists($pending);
        $backup = $this->undeletableBackup();

        $service = Mockery::mock(CoreUpdateService::class);
        $service->shouldReceive('cleanupPending')->once()->with($pending);
        $service->shouldReceive('generateFailureReport')->once()->andReturn(storage_path('logs/core_update_failure_test.log'));
        $service->shouldReceive('normalizeRuntimeOwnershipAfterRootRun')->zeroOrMoreTimes();
        // [maintenanceEnabled, maintenanceAttempted, wasDownBefore]
        $flags = match ($state) {
            'released' => [true, true, false],
            'untouched' => [false, false, false],
            'kept' => [true, true, false],
        };
        if ($state === 'released') {
            $service->shouldReceive('disableMaintenanceMode')->once();
        } elseif ($state === 'kept') {
            $this->assertFalse(app()->isDownForMaintenance(), '시험 전에는 점검 중이 아니어야 한다');
            app()->maintenanceMode()->activate(['secret' => 'test', 'status' => 503, 'retry' => null, 'refresh' => null, 'redirect' => null, 'template' => null, 'except' => []]);
            $service->shouldReceive('disableMaintenanceMode')->once()->andThrow(new \RuntimeException('cannot up'));
        } else {
            $service->shouldNotReceive('disableMaintenanceMode');
        }
        $this->app->instance(CoreUpdateService::class, $service);

        [$command, $buffer] = $this->command();
        $entries = [];

        try {
            $exit = (new ReflectionMethod(CoreUpdateCommand::class, 'abortBeforeChange'))->invokeArgs($command, [
                $service, $pending, $backup, $flags[0], $flags[1], $flags[2], new \RuntimeException('download failed'),
                &$entries, function (string $m) {}, '7.2.2', '7.2.3',
            ]);
            $output = $buffer->fetch();
        } finally {
            if (app()->isDownForMaintenance()) {
                app()->maintenanceMode()->deactivate();
            }
            @chmod($backup.'/locked', 0755);
            File::deleteDirectory($backup);
            File::deleteDirectory($pending);
        }

        $base = match ($state) {
            'released' => 'settings.core_update.console.aborted_unchanged',
            'untouched' => 'settings.core_update.console.aborted_unchanged_maintenance_untouched',
            'kept' => 'settings.core_update.console.aborted_unchanged_maintenance_kept',
        };
        $params = ['error' => 'download failed', 'command' => PHP_BINARY.' artisan up'];

        $this->assertSame(1, $exit);
        $this->assertStringNotContainsString(__($base, $params), $output, '지우지 못했는데 종전 문구를 냈다');
        $this->assertStringContainsString(__($base.'_leftovers', $params + ['paths' => $pending.', '.$backup]), $output);
        foreach (['ko', 'en', 'ja'] as $locale) {
            $this->assertNotSame($base.'_leftovers', __($base.'_leftovers', [], $locale), "{$locale} 문구");
        }
    }

    /**
     * 점검 상태 목록.
     *
     * @return array<string, array{0: string}> 점검 상태
     */
    public static function maintenanceStates(): array
    {
        return ['released' => ['released'], 'untouched' => ['untouched'], 'kept' => ['kept']];
    }

    /**
     * 지울 것이 없었던 멈춤(배포본을 받기 전 실패·`--no-backup`)과 다 지운 멈춤은 종전 문구다 — 「남은 것이 없다」가 참이다.
     *
     * @scenario case=console_abort_before_change
     *
     * @effects console_failure_before_change_releases_maintenance_without_restore_guidance
     *
     * @return void 반환값 없음
     */
    public function test_abort_with_nothing_left_keeps_the_removed_wording(): void
    {
        $pending = storage_path('framework/testing/core_pending_'.uniqid());
        File::ensureDirectoryExists($pending);

        // [pendingPath, backupPath] — ① 받기 전 실패(둘 다 없음) ② --no-backup(배포본만, 정리가 지움)
        foreach (['nothing_to_remove' => [null, null], 'no_backup' => [$pending, null]] as $label => [$pendingPath, $backupPath]) {
            $service = Mockery::mock(CoreUpdateService::class);
            $service->shouldReceive('cleanupPending')->andReturnUsing(fn (string $path) => File::deleteDirectory($path));
            $service->shouldReceive('disableMaintenanceMode')->once();
            $service->shouldReceive('generateFailureReport')->once()->andReturn(storage_path('logs/core_update_failure_test.log'));
            $service->shouldReceive('normalizeRuntimeOwnershipAfterRootRun')->zeroOrMoreTimes();
            $this->app->instance(CoreUpdateService::class, $service);

            [$command, $buffer] = $this->command();
            $entries = [];

            $exit = (new ReflectionMethod(CoreUpdateCommand::class, 'abortBeforeChange'))->invokeArgs($command, [
                $service, $pendingPath, $backupPath, true, true, false, new \RuntimeException('download failed'),
                &$entries, function (string $m) {}, '7.2.2', '7.2.3',
            ]);
            $output = $buffer->fetch();

            $this->assertSame(1, $exit, $label);
            $this->assertStringContainsString(__('settings.core_update.console.aborted_unchanged', ['error' => 'download failed', 'command' => PHP_BINARY.' artisan up']), $output, $label);
        }
        $this->assertDirectoryDoesNotExist($pending);
    }

    /**
     * 호출부가 사유를 이미 출력한 멈춤(사전 검사 막힘 등)도 지우지 못한 자리는 알린다.
     *
     * @scenario case=console_abort_before_change
     *
     * @effects console_failure_before_change_releases_maintenance_without_restore_guidance
     *
     * @return void 반환값 없음
     */
    public function test_abort_without_cause_still_reports_leftovers(): void
    {
        $pending = storage_path('framework/testing/core_pending_'.uniqid());
        File::ensureDirectoryExists($pending);

        $service = Mockery::mock(CoreUpdateService::class);
        $service->shouldReceive('cleanupPending')->once()->with($pending);
        $service->shouldReceive('disableMaintenanceMode')->once();
        $service->shouldReceive('normalizeRuntimeOwnershipAfterRootRun')->zeroOrMoreTimes();
        $this->app->instance(CoreUpdateService::class, $service);

        [$command, $buffer] = $this->command();
        $entries = [];

        try {
            (new ReflectionMethod(CoreUpdateCommand::class, 'abortBeforeChange'))->invokeArgs($command, [
                $service, $pending, null, true, true, false, null,
                &$entries, function (string $m) {}, '7.2.2', '7.2.3',
            ]);
            $output = $buffer->fetch();
        } finally {
            File::deleteDirectory($pending);
        }

        $this->assertStringContainsString(__('settings.core_update.console.aborted_leftovers', ['paths' => $pending]), $output);
    }

    /**
     * 삭제가 일부만 되는 백업 폴더 — 안의 폴더를 쓰기 금지로 둬 그 안 파일을 지우지 못하게 한다.
     *
     * @return string 백업 경로
     */
    private function undeletableBackup(): string
    {
        $backup = storage_path('framework/testing/core_backup_'.uniqid());
        File::ensureDirectoryExists($backup.'/locked');
        file_put_contents($backup.'/marker.txt', 'x');
        file_put_contents($backup.'/locked/keep.txt', 'x');
        chmod($backup.'/locked', 0555);
        $this->assertFalse(@unlink($backup.'/locked/keep.txt'), '쓰기 금지 폴더 안 파일을 지울 수 있는 계정(root)에서는 이 시험이 삭제 실패를 만들 수 없다');

        return $backup;
    }

    /**
     * 이번 실행이 점검을 풀지 않았으면(`--no-maintenance` · 실행 전부터 점검 중) 「해제했습니다」라고 하지 않는다 —
     * 「이번 실행 전 상태 그대로」 문장을 낸다(계획 대조 3회차 C2).
     *
     * @scenario case=console_abort_before_change
     *
     * @effects console_failure_before_change_releases_maintenance_without_restore_guidance
     *
     * @return void 반환값 없음
     */
    public function test_abort_without_release_does_not_claim_maintenance_was_turned_off(): void
    {
        // [maintenanceEnabled, maintenanceAttempted, wasDownBefore] — ① --no-maintenance ② 실행 전부터 점검 중 + 켜기 예외
        foreach (['no_maintenance' => [false, false, false], 'down_before' => [false, true, true]] as $label => [$enabled, $attempted, $wasDown]) {
            $service = Mockery::mock(CoreUpdateService::class);
            $service->shouldNotReceive('disableMaintenanceMode');
            $service->shouldReceive('generateFailureReport')->once()->andReturn(storage_path('logs/core_update_failure_test.log'));
            $service->shouldReceive('normalizeRuntimeOwnershipAfterRootRun')->zeroOrMoreTimes();
            $this->app->instance(CoreUpdateService::class, $service);

            [$command, $buffer] = $this->command();
            $entries = [];

            $exit = (new ReflectionMethod(CoreUpdateCommand::class, 'abortBeforeChange'))->invokeArgs($command, [
                $service, null, null, $enabled, $attempted, $wasDown, new \RuntimeException('download failed'),
                &$entries, function (string $m) {}, '7.2.2', '7.2.3',
            ]);
            $output = $buffer->fetch();

            $this->assertSame(1, $exit, $label);
            $this->assertStringContainsString(__('settings.core_update.console.aborted_unchanged_maintenance_untouched', ['error' => 'download failed']), $output, $label);
            $this->assertStringNotContainsString(__('settings.core_update.console.aborted_unchanged', ['error' => 'download failed', 'command' => PHP_BINARY.' artisan up']), $output, $label);
        }
    }

    /**
     * 시작 전부터 점검 중이었으면(운영자가 켜 둠) 실패 정리가 점검을 풀지 않는다.
     *
     * @scenario case=console_abort_before_change
     *
     * @effects console_failure_before_change_releases_maintenance_without_restore_guidance
     *
     * @return void 반환값 없음
     */
    public function test_abort_keeps_maintenance_that_was_on_before(): void
    {
        $service = Mockery::mock(CoreUpdateService::class);
        $service->shouldNotReceive('disableMaintenanceMode');
        $service->shouldReceive('normalizeRuntimeOwnershipAfterRootRun')->zeroOrMoreTimes();
        $this->app->instance(CoreUpdateService::class, $service);

        [$command] = $this->command();
        $entries = [];

        $exit = (new ReflectionMethod(CoreUpdateCommand::class, 'abortBeforeChange'))->invokeArgs($command, [
            $service, null, null, false, true, true, null,
            &$entries, function (string $m) {}, '7.2.2', '7.2.3',
        ]);

        $this->assertSame(1, $exit);
    }

    /**
     * 일반 catch 는 확정·파일 적용 전 실패를 복원 경로가 아니라 정리 경로로 보낸다 — `$siteChanged` 는 파일 적용 직전에만 선다.
     * 다운로드 단계의 무결성 거절은 명령줄 문장으로 알리는 전용 처리로 간다.
     *
     * @scenario case=console_abort_before_change
     *
     * @effects console_failure_before_change_releases_maintenance_without_restore_guidance
     *
     * @return void 반환값 없음
     */
    public function test_run_update_routes_pre_change_failures_to_abort(): void
    {
        $method = new ReflectionMethod(CoreUpdateCommand::class, 'runUpdate');
        $source = implode('', array_slice(file((string) $method->getFileName()), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

        $siteChanged = strpos($source, '$siteChanged = true;');
        $apply = strpos($source, '$service->applyUpdate(');
        $this->assertNotFalse($siteChanged);
        $this->assertLessThan($apply, $siteChanged, '파일 적용 직전에 선다');
        $this->assertSame(1, substr_count($source, '$siteChanged = true;'));

        $this->assertMatchesRegularExpression('/if \(! \$siteChanged\) \{\s*return \$this->abortBeforeChange\(/', $source);
        $this->assertMatchesRegularExpression('/downloadUpdate\(\$toVersion, \$onProgress, \$integrityOptions\);\s*\} catch \(PackageIntegrityException \$integrityError\) \{\s*return \$this->abortOnDownloadIntegrity\(/', $source);

        // 점검 켜기를 시도했는지 기록 — 켜기가 예외를 던져도 down 파일이 남았으면 푼다(F7)
        $this->assertLessThan(strpos($source, '$secret = $service->enableMaintenanceMode();'), strpos($source, '$maintenanceAttempted = true;'));
    }

    /**
     * 파일 적용 뒤의 실패(적용 도중 예외)는 정리 경로가 아니라 기존 안내 — 백업 복원 — 를 유지한다(계획 §5 「적용 뒤 예외는 기존 안내 유지」).
     *
     * `$siteChanged` 가 선 뒤의 실패를 「바뀐 것 없음」으로 오판하면 반쯤 적용된 사이트를 복원 없이 「업데이트 전 그대로」라고 안내한다.
     *
     * @scenario case=console_abort_before_change
     *
     * @effects console_failure_before_change_releases_maintenance_without_restore_guidance
     *
     * @return void 반환값 없음
     */
    public function test_failure_after_apply_keeps_restore_guidance(): void
    {
        $pending = storage_path('framework/testing/core_pending_'.uniqid());
        $backup = storage_path('framework/testing/core_backup_'.uniqid());
        File::ensureDirectoryExists($pending);
        File::ensureDirectoryExists($backup);
        file_put_contents($backup.'/marker.txt', 'backup');
        $service = $this->mockConsoleService();
        $service->shouldReceive('enableMaintenanceMode')->once()->andReturn('secret');
        $service->shouldReceive('downloadUpdate')->andReturn($pending);
        $service->shouldReceive('createBackup')->once()->andReturn($backup);
        $service->shouldReceive('snapshotOwnership')->andReturn([]);
        $service->shouldReceive('snapshotOwnershipDetailed')->andReturn([]);
        $service->shouldReceive('resolveStagingRoot')->andReturn($pending);
        $service->shouldReceive('isComposerUnchangedForCore')->andReturn(true);
        $service->shouldReceive('applyUpdate')->once()->andThrow(new \RuntimeException('boom-apply'));
        $service->shouldReceive('restoreFromBackup')->once()->with($backup, Mockery::any())->andReturn(['failed_targets' => [], 'root_file_warnings' => []]);
        $service->shouldReceive('disableMaintenanceMode')->zeroOrMoreTimes();

        try {
            $this->artisan('core:update', ['--bundled-sources' => 'none', '--yes' => true])
                ->expectsOutputToContain(__('settings.core_update.console.restoring_backup'))
                ->doesntExpectOutputToContain(__('settings.core_update.console.aborted_unchanged', ['error' => 'boom-apply', 'command' => PHP_BINARY.' artisan up']))
                ->assertExitCode(1);
        } finally {
            File::deleteDirectory($pending);
            File::deleteDirectory($backup);
        }
    }

    /**
     * 출력 버퍼를 단 명령 인스턴스를 만든다.
     *
     * @return array{0: CoreUpdateCommand, 1: BufferedOutput} 명령과 출력 버퍼
     */
    private function command(): array
    {
        $command = $this->app->make(CoreUpdateCommand::class);
        $command->setLaravel($this->app);
        $buffer = new BufferedOutput;
        $input = new ArrayInput([], $command->getDefinition());
        $command->setInput($input);
        $command->setOutput(new OutputStyle($input, $buffer));

        return [$command, $buffer];
    }

    /**
     * 파일을 바꾸기 전 네 실패 지점 — 다운로드 · `--zip` 해제 · 백업 · 점검 켜기 — 을 실제 `core:update` 실행으로 하나씩 일으킨다.
     *
     * @return array<string, array{0: string}> 실패 지점
     */
    public static function failurePoints(): array
    {
        return [
            'download' => ['download'],
            'zip_extract' => ['zip_extract'],
            'backup' => ['backup'],
            'maintenance' => ['maintenance'],
        ];
    }

    /**
     * 각 실패 지점에서: 점검 모드 해제(켰거나 켜기를 시도했으면), `aborted_unchanged` 안내, composer 안내 없음, `_pending` 정리 (계획 §5).
     *
     * @scenario case=console_abort_before_change
     *
     * @effects console_failure_before_change_releases_maintenance_without_restore_guidance
     *
     * @param  string  $point  실패 지점
     * @return void 반환값 없음
     */
    #[DataProvider('failurePoints')]
    public function test_each_pre_change_failure_point_reports_unchanged(string $point): void
    {
        $pending = storage_path('framework/testing/core_pending_'.uniqid());
        File::ensureDirectoryExists($pending);
        $service = $this->mockConsoleService();
        $boom = new \RuntimeException('boom-'.$point);
        $args = ['--bundled-sources' => 'none', '--yes' => true];

        if ($point === 'maintenance') {
            $service->shouldReceive('enableMaintenanceMode')->once()->andThrow($boom);
        } else {
            $service->shouldReceive('enableMaintenanceMode')->once()->andReturn('secret');
        }

        if ($point === 'zip_extract') {
            $zip = storage_path('framework/testing/core_'.uniqid().'.zip');
            $archive = new \ZipArchive;
            $archive->open($zip, \ZipArchive::CREATE);
            $archive->addFromString('config/app.php', "<?php return ['version' => '7.2.3'];");
            $archive->close();
            $args['--zip'] = $zip;
            $service->shouldReceive('extractZipToPending')->once()->andThrow($boom);
        } elseif ($point === 'download') {
            $service->shouldReceive('downloadUpdate')->once()->andThrow($boom);
        } else {
            $service->shouldReceive('downloadUpdate')->andReturn($pending);
        }

        if ($point === 'backup') {
            $service->shouldReceive('createBackup')->once()->andThrow($boom);
            // 정리는 실제처럼 배포본을 지운다 — 남으면 「지우지 못했다」 문구로 바뀐다(D40)
            $service->shouldReceive('cleanupPending')->once()->with($pending)->andReturnUsing(fn (string $path) => File::deleteDirectory($path));
        } else {
            $service->shouldNotReceive('createBackup');
        }
        if ($point === 'maintenance') {
            // 켜기가 down 파일을 쓰기 전에 실패 — 풀 것이 없으니 「풀지 못했다」고 하지 않는다
            $service->shouldNotReceive('disableMaintenanceMode');
        } else {
            $service->shouldReceive('disableMaintenanceMode')->once();
        }
        $service->shouldNotReceive('applyUpdate');

        $this->artisan('core:update', $args)
            // 켜기가 down 파일을 쓰기 전에 실패했으면 이번 실행이 푼 것이 없다 — 「해제했습니다」 대신 「이번 실행 전 상태 그대로」(3회차 C2)
            ->expectsOutputToContain(__($point === 'maintenance'
                ? 'settings.core_update.console.aborted_unchanged_maintenance_untouched'
                : 'settings.core_update.console.aborted_unchanged', ['error' => 'boom-'.$point, 'command' => PHP_BINARY.' artisan up']))
            ->doesntExpectOutputToContain('composer install')
            ->doesntExpectOutputToContain(__('settings.core_update.console.manual_recovery_required'))
            ->assertExitCode(1);

        File::deleteDirectory($pending);
        if (isset($zip)) {
            @unlink($zip);
        }
    }

    /**
     * 점검 모드 켜기가 down 파일을 **쓴 뒤** 예외를 던지면 — 실행 전에는 점검 중이 아니었으므로 — 그 down 파일을 풀고
     * (disableMaintenanceMode 1회) 「파일을 바꾸기 전에 멈춤」으로 끝낸다(계획 §5 「점검 모드 켜기 예외 + down 파일 잔존」).
     *
     * @scenario case=console_abort_before_change
     *
     * @effects console_failure_before_change_releases_maintenance_without_restore_guidance
     *
     * @return void 반환값 없음
     */
    public function test_maintenance_enable_exception_after_down_file_releases_it(): void
    {
        $this->assertFalse(app()->isDownForMaintenance(), '시험 전에는 점검 중이 아니어야 한다');
        $service = $this->mockConsoleService();
        $service->shouldReceive('enableMaintenanceMode')->once()->andReturnUsing(function () {
            app()->maintenanceMode()->activate(['secret' => 'test', 'status' => 503, 'retry' => null, 'refresh' => null, 'redirect' => null, 'template' => null, 'except' => []]);
            throw new \RuntimeException('boom-after-down');
        });
        $service->shouldReceive('disableMaintenanceMode')->once()->andReturnUsing(function () {
            app()->maintenanceMode()->deactivate();
        });
        $service->shouldNotReceive('downloadUpdate');
        $service->shouldNotReceive('createBackup');

        try {
            $this->artisan('core:update', ['--bundled-sources' => 'none', '--yes' => true])
                ->expectsOutputToContain(__('settings.core_update.console.aborted_unchanged', ['error' => 'boom-after-down', 'command' => PHP_BINARY.' artisan up']))
                ->doesntExpectOutputToContain('composer install')
                ->assertExitCode(1)
                ->run();
            $this->assertFalse(app()->isDownForMaintenance(), '켜기 도중 남은 down 파일을 풀었다');
        } finally {
            if (app()->isDownForMaintenance()) {
                app()->maintenanceMode()->deactivate();
            }
        }
    }

    /**
     * 다운로드 단계의 무결성 거절은 콘솔 문구(`_cli`)로 알리고 파일을 바꾸기 전 실패로 끝낸다.
     *
     * @scenario case=console_abort_before_change
     *
     * @effects console_failure_before_change_releases_maintenance_without_restore_guidance
     *
     * @return void 반환값 없음
     */
    public function test_download_integrity_failure_uses_console_wording(): void
    {
        $service = $this->mockConsoleService();
        $service->shouldReceive('enableMaintenanceMode')->once()->andReturn('secret');
        // 확인할 수 없는 서명(계속 가능) — 화면 단추 문구가 아닌 `_cli` 문장, 비대화형 안내, `--allow-unsigned` 완성 명령이 나와야 한다
        $verification = new PackageVerification(PackageVerificationStatus::Unverifiable, 'sodium_missing');
        $e = new PackageIntegrityException($verification, PackageIntegrityException::CODE_UNSIGNED, true);
        $service->shouldReceive('downloadUpdate')->once()->andThrow($e);
        $service->shouldReceive('disableMaintenanceMode')->once();
        $service->shouldNotReceive('createBackup');

        $this->assertSame('extension_integrity.errors.package_unverifiable_cli', $e->forConsole()->getMessageKey());
        $this->artisan('core:update', ['--bundled-sources' => 'none', '--yes' => true, '--no-interaction' => true])
            ->expectsOutputToContain($e->forConsole()->getMessage())
            ->expectsOutputToContain(__('extension_integrity.commands.unsigned_noninteractive_hint'))
            ->expectsOutputToContain('core:update --allow-unsigned')
            ->doesntExpectOutputToContain(__('admin.package_integrity.continue_unsigned'))
            ->doesntExpectOutputToContain('composer install')
            ->assertExitCode(1);
    }

    /**
     * 콘솔 실행용 서비스 대역 — 착수 전 판정은 통과시키고, 시험마다 실패 지점만 고른다.
     *
     * @return MockInterface 서비스 대역
     */
    private function mockConsoleService(): MockInterface
    {
        $service = Mockery::mock(CoreUpdateService::class);
        $service->shouldReceive('acquireRunLock')->andReturn(true)->byDefault();
        $service->shouldReceive('releaseRunLock')->byDefault();
        $service->shouldReceive('normalizeRuntimeOwnershipAfterRootRun')->byDefault();
        $service->shouldReceive('generateFailureReport')->andReturn('report.log')->byDefault();
        $service->shouldReceive('checkSystemRequirements')->andReturn(['valid' => true, 'errors' => [], 'available_methods' => ['ZipArchive']])->byDefault();
        $service->shouldReceive('checkForUpdates')->andReturn(['latest_version' => '7.9.9', 'update_available' => true])->byDefault();
        $service->shouldReceive('validatePendingPath')->andReturn(['valid' => true])->byDefault();
        $service->shouldReceive('preflightReleaseIntegrity')->byDefault();
        $service->shouldReceive('verifyCoreZipIntegrity')->andReturn(PackageVerification::unsigned())->byDefault();
        $service->shouldReceive('confirmCoreIntegrity')->andReturnUsing(fn ($verification) => $verification)->byDefault();
        $service->shouldReceive('cleanupPending')->byDefault();
        $service->shouldReceive('getLastRootFileWarnings')->andReturn([])->byDefault();
        $this->app->instance(CoreUpdateService::class, $service);

        return $service;
    }

    /**
     * 해제가 도중에 실패하면 이번에 만든 격리 폴더를 남기지 않는다 — 「받은 배포본은 지웠다」는 안내가 사실이어야 한다.
     *
     * 종전에는 서비스가 `core_*` 폴더를 만든 뒤 예외를 던지고, 명령은 경로를 돌려받지 못해 지우지 못했다. 공간이 모자라
     * 멈춘 서버는 그 잔재 때문에 다시 실행해도 또 모자랐다(7.2.3 계획 대조 C2).
     *
     * @scenario case=console_abort_before_change
     *
     * @effects console_failure_before_change_releases_maintenance_without_restore_guidance
     *
     * @return void 반환값 없음
     */
    public function test_failed_extract_leaves_no_pending_directory(): void
    {
        $pending = sys_get_temp_dir().'/g7-pending-'.uniqid();
        File::ensureDirectoryExists($pending);
        config(['app.update.pending_path' => $pending]);
        $zip = $pending.'-broken.zip';
        file_put_contents($zip, 'not a zip');

        try {
            app(CoreUpdateService::class)->extractZipToPending($zip);
            $this->fail('깨진 ZIP 이 풀렸다');
        } catch (\Throwable) {
            // 기대한 실패
        } finally {
            $left = File::directories($pending);
            File::deleteDirectory($pending);
            @unlink($zip);
        }

        $this->assertSame([], $left, '해제 실패 뒤 격리 폴더가 남았다');
    }

    /**
     * 백업이 도중에 실패하면 이번에 만든 백업 폴더를 남기지 않는다.
     *
     * @scenario case=console_abort_before_change
     *
     * @effects console_failure_before_change_releases_maintenance_without_restore_guidance
     *
     * @return void 반환값 없음
     */
    public function test_failed_backup_leaves_no_backup_directory(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root 는 읽기 권한 없는 파일도 읽으므로 복사 실패를 만들 수 없다');
        }

        $relative = 'storage/framework/testing/g7-backup-fail-'.uniqid();
        $dir = base_path($relative);
        File::ensureDirectoryExists($dir);
        file_put_contents($dir.'/unreadable.txt', 'x');
        chmod($dir.'/unreadable.txt', 0000);
        $backupRoot = storage_path('app/core_backups');
        File::ensureDirectoryExists($backupRoot);
        $before = File::directories($backupRoot);

        try {
            CoreBackupHelper::createBackup([$relative.'/unreadable.txt']);
            $this->fail('읽을 수 없는 파일이 백업됐다');
        } catch (\Throwable) {
            // 기대한 실패
        } finally {
            $after = File::directories($backupRoot);
            @chmod($dir.'/unreadable.txt', 0644);
            File::deleteDirectory($dir);
        }

        $this->assertSame($before, $after, '백업 실패 뒤 반쯤 찬 백업 폴더가 남았다');
    }
}
