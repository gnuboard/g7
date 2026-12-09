<?php

namespace Tests\Unit\Support;

use App\Support\FatalSafeLockRegistry;
use Illuminate\Cache\FileStore;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * 치명 종료 시 긴 잠금 해제 레지스트리
 *
 * 작업 잠금의 자동 해제 수단은 소멸자와 `finally` 뿐이었고, PHP 치명 오류(메모리 고갈)는 둘 다 돌리지 않는다. 그래서 메모리가
 * 고갈돼 죽은 확장 토글이 600초 잠금을 남겼다. 종료 함수가 치명 종료를 보고 **소유자가 같은 잠금만** 푼다. 저장소를 대역으로
 * 바꾸지 않고 실제 캐시 드라이버로 잠금 키의 존재·소멸을 관찰한다.
 */
class FatalSafeLockRegistryTest extends TestCase
{
    /**
     * 시험마다 바꾼 전역 상태(메모리 한도·예산·잠금 기록·임시 파일)를 되돌립니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        FatalSafeLockRegistry::reset();

        parent::tearDown();
    }

    /**
     * 키가 지금 다른 소유자에게 잡혀 있는지 — 새 소유자로 잡아 보고 바로 놓는다.
     *
     * @param  string  $key  잠금 키
     * @return bool 잡혀 있으면 true
     */
    private function isHeld(string $key): bool
    {
        $probe = Cache::lock($key, 5);

        if ($probe->get()) {
            $probe->release();

            return false;
        }

        return true;
    }

    /**
     * 치명 오류 종료면 추적 중인 잠금을 푼다.
     *
     * @scenario case=fatal_shutdown_releases_tracked_lock
     *
     * @effects fatal_death_does_not_leave_operation_lock
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function fatal_error_releases_the_tracked_lock(): void
    {
        $lock = Cache::lock('i990-fatal-release', 600);
        $this->assertTrue($lock->get());
        FatalSafeLockRegistry::trackLock($lock, 'i990-fatal-release');

        $released = FatalSafeLockRegistry::handleFatalShutdown([
            'type' => E_ERROR,
            'message' => 'Allowed memory size of 134217728 bytes exhausted (tried to allocate 2097152 bytes)',
            'file' => __FILE__,
            'line' => __LINE__,
        ]);

        $this->assertSame(1, $released);
        $this->assertFalse($this->isHeld('i990-fatal-release'), '치명 종료 뒤에도 잠금이 남았다 — 다음 요청이 600초 동안 409 를 받는다.');
        $this->assertSame([], FatalSafeLockRegistry::tracked());
    }

    /**
     * 치명 종료 처리는 해제·기록 전에 실행 시간과 메모리 여유를 다시 확보한다 (계획 §4 G5 「기록용 시간 재확보」).
     *
     * 시간 제한이 걸린 웹 요청이 메모리 고갈로 죽은 직후에는 남은 시간과 메모리가 거의 없어, 저장소 왕복·로그 한 줄 중에
     * 다시 죽으면 잠금이 남는다. 명령줄에서도 `max_execution_time`·`memory_limit` 값은 `ini_get` 으로 보이므로 둘을
     * 유한 값으로 두고 처리 뒤 값을 잰다.
     *
     * @scenario case=fatal_shutdown_reclaims_time_and_memory
     *
     * @effects fatal_death_does_not_leave_operation_lock
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function fatal_shutdown_reclaims_execution_time_and_memory_before_releasing(): void
    {
        $previousLimit = (string) ini_get('memory_limit');
        $lock = Cache::lock('i990-fatal-headroom', 600);
        $this->assertTrue($lock->get());
        FatalSafeLockRegistry::trackLock($lock, 'i990-fatal-headroom');

        try {
            set_time_limit(600);
            ini_set('memory_limit', '1G');

            FatalSafeLockRegistry::handleFatalShutdown(['type' => E_ERROR, 'message' => 'Allowed memory size exhausted']);

            $this->assertSame('30', (string) ini_get('max_execution_time'), '치명 종료 뒤 해제·기록용 실행 시간을 다시 확보하지 않았다.');
            $this->assertSame(
                (string) (1024 * 1024 * 1024 + 32 * 1024 * 1024),
                (string) ini_get('memory_limit'),
                '치명 종료 뒤 해제·기록용 메모리 여유를 다시 열지 않았다.'
            );
        } finally {
            set_time_limit(0);
            ini_set('memory_limit', $previousLimit);
        }
    }

    /**
     * 그새 다른 소유자가 잡은 잠금은 건드리지 않는다.
     *
     * @scenario case=foreign_owner_lock_left_alone
     *
     * @effects fatal_death_does_not_leave_operation_lock
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function a_lock_now_owned_by_someone_else_is_left_alone(): void
    {
        $mine = Cache::lock('i990-foreign', 600);
        $this->assertTrue($mine->get());
        FatalSafeLockRegistry::trackLock($mine, 'i990-foreign');

        // 그새 만료되고 다른 프로세스가 같은 키를 잡았다
        $mine->forceRelease();
        $theirs = Cache::lock('i990-foreign', 600);
        $this->assertTrue($theirs->get());

        $released = FatalSafeLockRegistry::handleFatalShutdown(['type' => E_ERROR, 'message' => 'x']);

        $this->assertSame(0, $released);
        $this->assertTrue($this->isHeld('i990-foreign'), '다른 소유자의 잠금을 풀었다 — 살아 있는 작업의 잠금을 빼앗는다.');
        $theirs->release();
    }

    /**
     * 정상 종료·경고는 잠금을 풀지 않는다.
     *
     * @scenario case=normal_shutdown_keeps_lock
     *
     * @effects fatal_death_does_not_leave_operation_lock
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function normal_shutdown_and_warnings_do_not_release(): void
    {
        $lock = Cache::lock('i990-normal', 600);
        $this->assertTrue($lock->get());
        FatalSafeLockRegistry::trackLock($lock, 'i990-normal');

        $this->assertSame(0, FatalSafeLockRegistry::handleFatalShutdown(error_get_last() === null ? [] : ['type' => E_WARNING, 'message' => 'w']));
        $this->assertSame(0, FatalSafeLockRegistry::handleFatalShutdown(['type' => E_WARNING, 'message' => 'warning only']));
        $this->assertTrue($this->isHeld('i990-normal'));

        $lock->release();
    }

    /**
     * 추적을 뺀 잠금은 풀지 않는다.
     *
     * @scenario case=untracked_lock_kept
     *
     * @effects fatal_death_does_not_leave_operation_lock
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function untracked_locks_are_not_released(): void
    {
        $lock = Cache::lock('i990-untracked', 600);
        $this->assertTrue($lock->get());
        FatalSafeLockRegistry::trackLock($lock, 'i990-untracked');
        FatalSafeLockRegistry::untrack('i990-untracked');

        $this->assertSame(0, FatalSafeLockRegistry::handleFatalShutdown(['type' => E_ERROR, 'message' => 'x']));
        $this->assertTrue($this->isHeld('i990-untracked'));

        $lock->release();
    }

    /**
     * 실제 치명 종료(메모리 고갈)로 끝난 프로세스의 추적 잠금이 종료 함수로 풀린다 (계획 §4 G5 「최초 1회만 `register_shutdown_function`」).
     *
     * 다른 시험은 `handleFatalShutdown()` 을 직접 부른다 — 종료 함수 등록이 빠져도 통과한다. 여기서는 별도 PHP 프로세스가
     * 파일 잠금 저장소에 잠금 둘을 잡고 하나만 추적한 뒤 메모리 한도를 넘겨 죽는다. 추적한 잠금만 풀려 있어야 한다 —
     * 추적하지 않은 잠금이 그대로라는 것이 「풀린 것은 종료 함수 덕」임을 가른다.
     *
     * @scenario case=real_fatal_exit_releases_tracked_lock
     *
     * @effects fatal_death_does_not_leave_operation_lock
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function a_real_fatal_exit_releases_the_tracked_lock_through_the_shutdown_function(): void
    {
        $dir = storage_path('framework/testing/i990-fatal-'.uniqid());
        (new Filesystem)->ensureDirectoryExists($dir);

        $code = 'require '.var_export(base_path('vendor/autoload.php'), true).';'
            .'$app = new Illuminate\Container\Container;'
            .'Illuminate\Support\Facades\Facade::setFacadeApplication($app);'
            .'$app->instance("cache", new Illuminate\Cache\Repository(new Illuminate\Cache\FileStore(new Illuminate\Filesystem\Filesystem, '.var_export($dir, true).')));'
            .'$tracked = Illuminate\Support\Facades\Cache::lock("i990-real-tracked", 600);'
            .'$loose = Illuminate\Support\Facades\Cache::lock("i990-real-loose", 600);'
            .'if (! $tracked->get() || ! $loose->get()) { echo "NOLOCK"; exit(0); }'
            .'App\Support\FatalSafeLockRegistry::trackLock($tracked, "i990-real-tracked");'
            .'echo "HELD";'
            .'$fill = []; while (true) { $fill[] = str_repeat("x", 1048576); }';

        try {
            $process = new Process([PHP_BINARY, '-d', 'memory_limit=32M', '-d', 'display_errors=stderr', '-r', $code], base_path());
            $process->run();

            $this->assertSame('HELD', trim($process->getOutput()), "자식 프로세스가 잠금을 잡지 못했다:\n".$process->getErrorOutput());
            $this->assertNotSame(0, $process->getExitCode(), '자식 프로세스가 치명 종료하지 않았다 — 관찰 대상이 실행되지 않았다.');
            $this->assertStringContainsString('Allowed memory size', $process->getErrorOutput().$process->getOutput());

            $store = new FileStore(new Filesystem, $dir);
            $this->assertFalse($store->lock('i990-real-loose', 5)->get(), '추적하지 않은 잠금까지 풀렸다 — 대조군이 성립하지 않는다.');
            $this->assertTrue($store->lock('i990-real-tracked', 5)->get(), '치명 종료한 프로세스의 추적 잠금이 남았다 — 종료 함수가 등록되지 않았거나 돌지 않았다.');
        } finally {
            (new Filesystem)->deleteDirectory($dir);
        }
    }

    /**
     * 잠금을 거듭 잡아도 종료 함수는 프로세스당 한 번만 등록된다 (계획 §4 G5 「최초 1회만」 · S3 「지점마다 중복 등록을 피한다」).
     *
     * 큐 워커처럼 오래 사는 프로세스는 잠금을 수천 번 잡고 푼다. 잡을 때마다 등록하면 종료 함수 목록이 끝없이 쌓인다(추가 등록
     * 2만 개 ≈ 10MB). PHP 에는 등록된 종료 함수 목록을 읽는 수단이 없어, 별도 프로세스에서 잡고 풀기를 2만 번 되풀이한 뒤
     * 늘어난 메모리로 잰다 — 한 번만 등록하면 거의 늘지 않는다.
     *
     * @scenario case=shutdown_function_registered_once
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function repeated_tracking_registers_the_shutdown_function_only_once(): void
    {
        $code = 'require '.var_export(base_path('vendor/autoload.php'), true).';'
            .'App\Support\FatalSafeLockRegistry::track("i990-warm", "owner");'
            .'App\Support\FatalSafeLockRegistry::untrack("i990-warm");'
            .'$before = memory_get_usage();'
            .'for ($i = 0; $i < 20000; $i++) {'
            .' App\Support\FatalSafeLockRegistry::track("i990-k".$i, "owner");'
            .' App\Support\FatalSafeLockRegistry::untrack("i990-k".$i);'
            .'}'
            .'echo memory_get_usage() - $before;';

        $process = new Process([PHP_BINARY, '-d', 'display_errors=stderr', '-r', $code], base_path());
        $process->run();

        $this->assertTrue($process->isSuccessful(), "자식 프로세스가 실패했다:\n".$process->getErrorOutput());
        $output = trim($process->getOutput());
        $this->assertMatchesRegularExpression('/^-?\d+$/', $output, '자식 프로세스가 메모리 증가량을 내지 않았다 — 관찰 대상이 실행되지 않았다.');

        $growth = (int) $output;
        $this->assertLessThan(1024 * 1024, $growth, "잠금을 2만 번 잡고 푸는 동안 메모리가 {$growth}바이트 늘었다 — 종료 함수가 잡을 때마다 다시 등록된다.");
    }
}
