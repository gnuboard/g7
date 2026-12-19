<?php

namespace Tests\Unit\Support;

use App\Exceptions\InsufficientDiskSpaceException;
use App\Support\DiskSpace\DiskSpaceGuard;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * 공간 검사 (7.2.3) — 사이트 용량 예산·디스크 여유·공간 부족 오류 판정.
 *
 * 공유 호스팅은 디스크가 넉넉해도 사이트 용량 한도(쿼터)에 먼저 걸린다. 그 실패가 「압축 파일을 열 수 없음」처럼 나오지 않게,
 * 예외 체인 어디에든 공간 부족 표시가 있으면 공간 부족으로 판정한다.
 *
 * @scenario-manifest tests/scenarios/package-integrity.yaml
 */
class DiskSpaceGuardTest extends TestCase
{
    /**
     * 사이트 사용량 기억을 비운다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        DiskSpaceGuard::flush();

        parent::tearDown();
    }

    /**
     * 예산을 적으면 「예산 − 사이트 사용량」을 여유로 본다 — 예산이 사용량보다 작으면 0 이고 막는다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_budget_is_used_when_configured(): void
    {
        config(['app.update.disk_budget_mb' => 1]);

        $result = app(DiskSpaceGuard::class)->check(storage_path(), 10);

        $this->assertSame('budget', $result->source);
        $this->assertTrue($result->measurable);
        $this->assertSame(0, $result->freeBytes, '이 저장소는 1 MB 보다 크다');
        $this->assertFalse($result->ok);

        $this->expectException(InsufficientDiskSpaceException::class);
        app(DiskSpaceGuard::class)->assert(storage_path(), 10);
    }

    /**
     * 예산이 없거나 잘못된 값이면 디스크 여유 공간을 쓴다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_disk_free_is_used_without_budget(): void
    {
        foreach ([null, '', 'abc', 0] as $budget) {
            config(['app.update.disk_budget_mb' => $budget]);

            $result = app(DiskSpaceGuard::class)->check(storage_path('does/not/exist/yet'), 1);

            $this->assertSame('disk', $result->source);
            $this->assertTrue($result->ok);
        }
    }

    /**
     * 여유 공간을 잴 수 없는 서버(`disk_free_space` 차단) — 측정 불가로 표시하고 막지 않는다. 막으면 그 호스팅에서는 업데이트가 영영 안 된다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_unmeasurable_disk_passes_and_is_marked(): void
    {
        config(['app.update.disk_budget_mb' => null]);
        $guard = new class extends DiskSpaceGuard
        {
            /**
             * 차단된 서버처럼 잴 수 없다고 답한다.
             *
             * @param  string  $path  잴 자리
             * @return int|null 늘 null
             */
            protected function diskFree(string $path): ?int
            {
                return null;
            }
        };

        $result = $guard->assert(storage_path(), PHP_INT_MAX);

        $this->assertFalse($result->measurable);
        $this->assertNull($result->freeBytes);
        $this->assertTrue($result->ok, '잴 수 없으면 통과시킨다');
        $this->assertSame('disk', $result->source);
    }

    /**
     * 공간 부족 판정은 예외 체인 전체를 본다 — errno 28·122, 「No space left」·「Disk quota exceeded」. DB 예외의 코드 28 은 아니다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_is_space_error_inspects_the_whole_chain(): void
    {
        $this->assertTrue(DiskSpaceGuard::isSpaceError(new \RuntimeException('outer', 0, new \RuntimeException('fwrite(): write of 8192 bytes failed with errno=28 No space left on device'))));
        $this->assertTrue(DiskSpaceGuard::isSpaceError(new \RuntimeException('x', 122)));
        $this->assertTrue(DiskSpaceGuard::isSpaceError('copy(): Disk quota exceeded'));
        $this->assertFalse(DiskSpaceGuard::isSpaceError(new \RuntimeException('permission denied')));
        $this->assertFalse(DiskSpaceGuard::isSpaceError(new \PDOException('x', 28)));
        $this->assertFalse(DiskSpaceGuard::isSpaceError(null));

        $wrapped = app(DiskSpaceGuard::class)->wrapIfSpaceError(new \RuntimeException('No space left on device'), storage_path());
        $this->assertInstanceOf(InsufficientDiskSpaceException::class, $wrapped);
        $this->assertStringContainsString('storage:prune-leftovers --dry-run --days=0', $wrapped->getMessage());

        $plain = new \RuntimeException('other');
        $this->assertSame($plain, app(DiskSpaceGuard::class)->wrapIfSpaceError($plain, storage_path()));
    }

    /**
     * ZIP 해제 크기는 항목 크기 합이고, 트리 크기는 상한에 걸리면 표시한다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_zip_and_tree_sizes(): void
    {
        $dir = storage_path('framework/testing/disk_guard_'.uniqid());
        File::ensureDirectoryExists($dir.'/src');
        file_put_contents($dir.'/src/a.txt', str_repeat('a', 1000));
        file_put_contents($dir.'/src/b.txt', str_repeat('b', 500));

        try {
            $zipPath = $dir.'/pack.zip';
            $zip = new \ZipArchive;
            $zip->open($zipPath, \ZipArchive::CREATE);
            $zip->addFile($dir.'/src/a.txt', 'a.txt');
            $zip->addFile($dir.'/src/b.txt', 'b.txt');
            $zip->close();

            $this->assertSame(1500, DiskSpaceGuard::zipUncompressedBytes($zipPath));
            $this->assertSame(['bytes' => 1500, 'truncated' => false], DiskSpaceGuard::treeSize($dir.'/src'));
            $this->assertTrue(DiskSpaceGuard::treeSize($dir.'/src', 1)['truncated']);
            $this->assertSame('1.5 KB', DiskSpaceGuard::humanBytes(1536));
            $this->assertSame('0 B', DiskSpaceGuard::humanBytes(0));
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
