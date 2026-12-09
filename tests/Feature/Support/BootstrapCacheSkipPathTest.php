<?php

namespace Tests\Feature\Support;

use App\Execution\CommandRunnerResolver;
use App\Execution\ExecutionMode;
use App\Support\BootstrapCacheMarker;
use App\Support\ConfigCacheHelper;
use App\Support\FreshAppBootBudget;
use App\Support\MemoryLimit;
use App\Support\RouteCacheHelper;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * 부팅 캐시를 「굽지 못하는」 갈래 회귀 테스트
 *
 * 메모리 예산은 상향 → 여유 판정 → 별도 프로세스 → 포기 순으로 내려간다. 여유가 모자랄 때 별도 프로세스를 쓸 수
 * 있는지가 SUBPROCESS 와 SKIP 을 가르고, SKIP 이면 두 헬퍼는 굽지 않고 낡은 캐시만 지운 뒤 경고 표식을 남겨야 한다.
 * 상향 자체가 막힌 호스팅(`disable_functions=ini_set`)에서는 상향 판정이 `blocked` 여야 한다 — 막힌 함수를 그대로
 * 부르면 PHP 8 은 「정의되지 않은 함수」로 치명 종료한다.
 */
class BootstrapCacheSkipPathTest extends TestCase
{
    /**
     * 시험마다 바꾼 전역 상태(예산 판정·표식·실행 환경)를 되돌립니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        FreshAppBootBudget::reset();
        BootstrapCacheMarker::clear(BootstrapCacheMarker::ROUTES);
        BootstrapCacheMarker::clear(BootstrapCacheMarker::CONFIG);

        parent::tearDown();
    }

    /**
     * 실행 모드 해석기를 고정합니다.
     *
     * @param  ExecutionMode  $mode  해석기가 돌려줄 모드
     * @return void 반환값 없음
     */
    private function resolverResolves(ExecutionMode $mode): void
    {
        $resolver = $this->createMock(CommandRunnerResolver::class);
        $resolver->method('resolveMode')->willReturn($mode);
        $this->app->instance(CommandRunnerResolver::class, $resolver);
    }

    /**
     * 여유가 모자라면 별도 프로세스를 쓸 수 있을 때만 SUBPROCESS, 아니면 SKIP 이다.
     *
     * @scenario case=budget_subprocess_or_skip_by_resolver
     *
     * @effects fresh_app_boot_respects_memory_budget
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function insufficient_headroom_goes_to_child_only_when_the_resolver_allows_subprocess(): void
    {
        FreshAppBootBudget::overrideHeadroomForTesting(static fn (): int => 8 * 1024 * 1024);

        $this->resolverResolves(ExecutionMode::Subprocess);
        $this->assertSame(FreshAppBootBudget::SUBPROCESS, FreshAppBootBudget::decide()['decision']);

        $this->resolverResolves(ExecutionMode::Inprocess);
        $skip = FreshAppBootBudget::decide();
        $this->assertSame(FreshAppBootBudget::SKIP, $skip['decision'], '별도 프로세스를 쓸 수 없는데 SKIP 이 아니다 — 같은 프로세스에서 굽다가 치명 종료한다.');
        $this->assertSame('insufficient_memory', $skip['reason']);
    }

    /**
     * SKIP 이면 두 헬퍼는 굽지 않고 낡은 캐시를 지운 뒤 같은 사유로 표식을 남긴다.
     *
     * @scenario case=helpers_skip_clears_and_marks
     *
     * @effects bootstrap_cache_unavailable_is_reported
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function skip_decision_clears_stale_caches_and_leaves_the_warning_marker(): void
    {
        FreshAppBootBudget::overrideForTesting(static fn (): array => ['decision' => FreshAppBootBudget::SKIP, 'reason' => 'insufficient_memory']);

        $routes = app()->getCachedRoutesPath();
        $config = app()->getCachedConfigPath();
        @mkdir(dirname($routes), 0775, true);
        @mkdir(dirname($config), 0775, true);
        file_put_contents($routes, '<?php return [];');
        file_put_contents($config, '<?php return [];');

        // 두 헬퍼는 시험 환경·설치 전에는 굽기 판정 자체를 건너뛴다 — 운영 갈래를 재려고 그 두 조건만 잠시 비켜 둔다.
        $env = $this->app['env'];
        $installed = config('app.installer_completed');
        $this->app['env'] = 'production';
        config(['app.installer_completed' => true]);

        try {
            RouteCacheHelper::rebuild();
            ConfigCacheHelper::rebuild();
        } finally {
            $this->app['env'] = $env;
            config(['app.installer_completed' => $installed]);
        }

        // 지웠는지 먼저 본다 — 정리(unlink)를 단언보다 앞에 두면 삭제 줄이 빠져도 늘 통과한다
        clearstatcache();
        $routesLeft = file_exists($routes);
        $configLeft = file_exists($config);
        @unlink($routes);
        @unlink($config);

        $this->assertFalse($routesLeft, 'SKIP 인데 낡은 라우트 캐시가 남았다 — 방금 바꾼 확장의 라우트가 반영되지 않는다.');
        $this->assertFalse($configLeft, 'SKIP 인데 낡은 config 캐시가 남았다.');

        $unavailable = collect(BootstrapCacheMarker::summary()['unavailable'])->keyBy('cache');
        $this->assertSame('insufficient_memory', $unavailable['routes']['reason'] ?? null, '라우트 캐시를 굽지 않았는데 경고 표식이 없다.');
        $this->assertSame('insufficient_memory', $unavailable['config']['reason'] ?? null, 'config 캐시를 굽지 않았는데 경고 표식이 없다.');
        $this->assertSame(0, FreshAppBootBudget::inProcessBoots(), 'SKIP 인데 이 프로세스에서 일회용 앱을 띄웠다.');
    }

    /**
     * SUBPROCESS 이면 두 헬퍼는 이 프로세스에서 굽지 않고 자식 PHP 를 띄워 굽는다 — 자식은 512MB 한도와 임시 출력 경로를 받는다.
     *
     * 판정만 보는 시험(위)은 헬퍼가 그 판정대로 자식을 띄우는지 보지 못한다. 자식을 진짜로 띄우되 `PHP_INI_SCAN_DIR` 로
     * 탐침 스크립트를 먼저 실행하게 해, 자식이 받은 명령·`memory_limit`·출력 경로를 기록하고 아티즌을 돌리기 전에 끝낸다.
     * 탐침이 임시 파일을 만들어 두므로 바꿔 끼우기(원자성)까지 실제 경로로 지난다.
     *
     * @scenario case=helpers_subprocess_bakes_in_child_with_raised_limit
     *
     * @effects fresh_app_boot_respects_memory_budget
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function subprocess_decision_bakes_both_caches_in_a_child_with_the_raised_memory_limit(): void
    {
        FreshAppBootBudget::overrideForTesting(static fn (): array => ['decision' => FreshAppBootBudget::SUBPROCESS, 'reason' => 'insufficient_memory']);

        $dir = storage_path('framework/testing/i990-child-probe-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($dir);
        $slashDir = str_replace('\\', '/', $dir);
        $log = $slashDir.'/seen.log';
        file_put_contents($dir.'/probe.php', <<<'PHP'
            <?php
            // 자식 PHP 가 아티즌보다 먼저 실행한다 — 받은 명령·한도·출력 경로를 남기고 임시 출력 파일을 만든 뒤 끝낸다.
            $command = $_SERVER['argv'][1] ?? '';
            $envKey = $command === 'route:cache' ? 'APP_ROUTES_CACHE' : 'APP_CONFIG_CACHE';
            $target = getenv($envKey);
            file_put_contents(getenv('I990_CHILD_PROBE_LOG'), $command.'|'.ini_get('memory_limit').'|'.$target.PHP_EOL, FILE_APPEND);
            if (is_string($target) && $target !== '') {
                file_put_contents($target, '<?php return [];');
            }
            exit(0);
            PHP);
        // 기본 한도를 일부러 낮게 둔다 — php.ini 가 이미 512M 인 PC 에서도 512M 은 `-d` 로만 올 수 있게 한다.
        file_put_contents($dir.'/probe.ini', 'auto_prepend_file="'.$slashDir.'/probe.php"'.PHP_EOL.'memory_limit=96M'.PHP_EOL);

        // 실제 캐시 파일은 개발 사이트와 같은 자리다 — 있던 내용을 보관했다가 되돌린다.
        $targets = [app()->getCachedRoutesPath(), app()->getCachedConfigPath()];
        $kept = [];
        foreach ($targets as $path) {
            $kept[$path] = File::exists($path) ? File::get($path) : null;
        }

        $envBefore = [];
        foreach (['PHP_INI_SCAN_DIR' => $slashDir, 'I990_CHILD_PROBE_LOG' => $log] as $key => $value) {
            $envBefore[$key] = array_key_exists($key, $_ENV) ? $_ENV[$key] : null;
            $_ENV[$key] = $value;
        }

        // 두 헬퍼는 시험 환경·설치 전에는 굽기 판정 자체를 건너뛴다 — 운영 갈래를 재려고 그 두 조건만 잠시 비켜 둔다.
        $env = $this->app['env'];
        $installed = config('app.installer_completed');
        $this->app['env'] = 'production';
        config(['app.installer_completed' => true]);

        try {
            RouteCacheHelper::rebuild();
            ConfigCacheHelper::rebuild();
        } finally {
            $this->app['env'] = $env;
            config(['app.installer_completed' => $installed]);
            foreach ($envBefore as $key => $value) {
                if ($value === null) {
                    unset($_ENV[$key]);
                } else {
                    $_ENV[$key] = $value;
                }
            }
        }

        // 바꿔 끼웠는지 먼저 본다 — 되돌리기를 단언보다 앞에 두면 바꿔 끼우기가 빠져도 늘 통과한다
        clearstatcache();
        $promoted = array_map(static fn (string $path): bool => File::exists($path), $targets);
        $seen = File::exists($log) ? array_values(array_filter(explode(PHP_EOL, (string) file_get_contents($log)))) : [];
        foreach ($kept as $path => $content) {
            $content === null ? File::delete($path) : File::put($path, $content);
        }
        File::deleteDirectory($dir);

        $calls = array_map(static fn (string $line): array => explode('|', $line), $seen);
        $this->assertSame(
            [['route:cache', '512M'], ['config:cache', '512M']],
            array_map(static fn (array $call): array => [$call[0], $call[1] ?? null], $calls),
            "SUBPROCESS 판정인데 자식이 두 캐시를 512MB 한도로 굽지 않았다 — 이 프로세스에서 굽다 치명 종료하거나 자식이 같은 한도로 다시 고갈된다:\n".implode("\n", $seen)
        );
        foreach ($calls as $call) {
            $this->assertStringEndsWith('.tmp.php', $call[2] ?? '', '자식이 받은 출력 경로가 임시 파일이 아니다 — 자식이 실제 캐시 파일을 직접 덮어 원자성이 깨진다.');
        }
        $this->assertSame([true, true], $promoted, '자식이 만든 임시 파일이 실제 캐시 자리로 바꿔 끼워지지 않았다.');
        $this->assertSame(0, FreshAppBootBudget::inProcessBoots(), 'SUBPROCESS 인데 이 프로세스에서 일회용 앱을 띄웠다.');
    }

    /**
     * `ini_set` 이 막힌 호스팅에서는 상향 판정이 `blocked` 다 (막힌 함수를 부르지 않는다).
     *
     * `disable_functions` 는 실행 중에 바꿀 수 없어 별도 PHP 프로세스에 `-d` 로 걸고 실제 판정을 받는다.
     *
     * @scenario case=memory_limit_raise_blocked_when_ini_set_disabled
     *
     * @effects memory_limit_reads_and_raises_safely
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function raise_reports_blocked_when_ini_set_is_disabled_by_the_host(): void
    {
        $code = 'require '.var_export(base_path('vendor/autoload.php'), true).'; echo App\Support\MemoryLimit::raiseTo("512M"), "|", ini_get("memory_limit");';
        $process = new Process([PHP_BINARY, '-d', 'disable_functions=ini_set', '-d', 'memory_limit=64M', '-r', $code], base_path());
        $process->run();

        $this->assertSame(
            MemoryLimit::RAISE_BLOCKED.'|64M',
            trim($process->getOutput()),
            "ini_set 이 막힌 환경의 상향 판정이 blocked 가 아니다(또는 치명 종료):\n".$process->getOutput().$process->getErrorOutput()
        );
    }

    /**
     * `ini_get` 이 막혀 현재 한도를 읽을 수 없는 호스팅에서는 한도를 바꾸지 않는다 (계획 §4 G1 「판독 불가 시 무변경」).
     *
     * 현재 값을 모른 채 목표값을 쓰면 1G·무제한이던 한도를 512M 으로 **낮출** 수 있다. 막힌 `ini_get` 대신
     * `ini_get_all()` 로 실제 한도를 확인한다.
     *
     * @scenario case=memory_limit_unreadable_left_unchanged
     *
     * @effects memory_limit_reads_and_raises_safely
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function raise_leaves_the_limit_alone_when_the_host_blocks_reading_it(): void
    {
        $code = 'require '.var_export(base_path('vendor/autoload.php'), true).'; echo App\Support\MemoryLimit::raiseTo("512M"), "|", ini_get_all(null, false)["memory_limit"];';
        $process = new Process([PHP_BINARY, '-d', 'disable_functions=ini_get', '-d', 'memory_limit=1G', '-r', $code], base_path());
        $process->run();

        $this->assertSame(
            MemoryLimit::RAISE_UNKNOWN.'|1G',
            trim($process->getOutput()),
            "한도를 읽을 수 없는 환경에서 한도를 바꿨다(또는 치명 종료):\n".$process->getOutput().$process->getErrorOutput()
        );
    }
}
