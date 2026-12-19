<?php

namespace App\Support\DiskSpace;

use App\Exceptions\InsufficientDiskSpaceException;
use App\Extension\Helpers\StorageLinkHelper;
use App\Services\StorageLeftoverPruneService;
use App\Support\ExecutionEnvironment;
use Illuminate\Support\Facades\Log;

/**
 * 설치·업데이트 공간 검사 — 코어·확장·언어팩·의존성 묶음 공용 (F23~F27, 7.2.3).
 *
 * 공유 호스팅은 디스크 여유 공간이 넉넉해도 **사이트 용량 한도(쿼터)** 에 먼저 걸린다. `disk_free_space()` 는 쿼터를 모르므로,
 * 운영자가 `.env` `G7_UPDATE_DISK_BUDGET`(MB)으로 계약 용량을 적으면 「예산 − 사이트 사용량」을 여유 공간으로 본다.
 * 적지 않으면 디스크 여유 공간을 쓴다. 둘 다 잴 수 없으면 통과시키고 「측정 불가」를 기록한다.
 */
class DiskSpaceGuard
{
    /** 트리 크기를 셀 때 훑는 항목 수 상한 — 넘으면 그때까지 센 값(추정치)을 쓴다 */
    public const TREE_SCAN_LIMIT = 200000;

    /** 쓰기 실패를 공간 부족으로 보는 errno — ENOSPC(28)·EDQUOT(122) */
    private const SPACE_ERRNOS = [28, 122];

    /** 쓰기 실패 문장에서 공간 부족으로 보는 표현 */
    private const SPACE_PATTERNS = ['/No space left on device/i', '/Disk quota exceeded/i'];

    /**
     * 사이트 사용량(기준 경로 트리 크기) — 한 프로세스에서 한 번만 센다.
     */
    private static ?int $siteUsage = null;

    /**
     * 필요량을 감당할 수 있는지 검사합니다.
     *
     * @param  string  $path  쓰려는 경로 (디스크 여유 공간을 잴 자리)
     * @param  int  $requiredBytes  필요 바이트
     * @return DiskSpaceResult 검사 결과
     */
    public function check(string $path, int $requiredBytes): DiskSpaceResult
    {
        $requiredBytes = max(0, $requiredBytes);
        $budgetMb = $this->budgetMb();

        if ($budgetMb !== null) {
            $free = max(0, $budgetMb * 1024 * 1024 - $this->siteUsageBytes());

            return new DiskSpaceResult(true, $free, $requiredBytes, $free >= $requiredBytes, 'budget');
        }

        $free = $this->diskFree($path);
        if ($free === null) {
            Log::info('공간 검사: 여유 공간을 잴 수 없어 통과시킴 (disk_free_space 차단 또는 실패)', ['path' => $path]);

            return new DiskSpaceResult(false, null, $requiredBytes, true, 'disk');
        }

        return new DiskSpaceResult(true, $free, $requiredBytes, $requiredBytes === 0 || $free >= $requiredBytes, 'disk');
    }

    /**
     * 공간이 모자라면 `InsufficientDiskSpaceException` 을 던집니다.
     *
     * @param  string  $path  쓰려는 경로
     * @param  int  $requiredBytes  필요 바이트
     * @return DiskSpaceResult 통과한 검사 결과
     *
     * @throws InsufficientDiskSpaceException 공간이 모자랄 때
     */
    public function assert(string $path, int $requiredBytes): DiskSpaceResult
    {
        $result = $this->check($path, $requiredBytes);

        if (! $result->ok) {
            throw new InsufficientDiskSpaceException($result->requiredBytes, $result->freeBytes, $path, $this->reclaimableBytes());
        }

        return $result;
    }

    /**
     * ZIP 을 풀고 백업을 만들 공간이 있는지 검사합니다 (확장·언어팩·의존성 묶음, P6).
     *
     * 필요량 = ZIP 항목 해제 크기 합 + 지금 폴더 크기(백업 몫) + ZIP 크기.
     *
     * @param  string  $zipPath  받은 ZIP
     * @param  string|null  $currentDir  덮어쓸 지금 폴더 (백업 몫, 없으면 null)
     * @param  string  $targetPath  풀 자리
     * @return DiskSpaceResult 통과한 검사 결과
     *
     * @throws InsufficientDiskSpaceException 공간이 모자랄 때
     */
    public function assertForZip(string $zipPath, ?string $currentDir, string $targetPath): DiskSpaceResult
    {
        $required = self::zipUncompressedBytes($zipPath) + (int) @filesize($zipPath);
        if ($currentDir !== null && is_dir($currentDir)) {
            $required += self::treeSize($currentDir)['bytes'];
        }

        return $this->assert(is_dir($targetPath) ? $targetPath : dirname($targetPath), $required);
    }

    /**
     * 번들(`_bundled`) 폴더에서 설치·업데이트할 공간이 있는지 검사합니다 (P6 — 받는 단계가 없는 경로).
     *
     * 필요량 = 복사할 번들 폴더 크기 + 지금 폴더 크기(백업 몫). ZIP 경로의 {@see assertForZip()} 과 같은 판정·같은 문장이다.
     *
     * @param  string  $sourceDir  복사할 번들 폴더
     * @param  string|null  $currentDir  덮어쓸 지금 폴더 (백업 몫, 없으면 null)
     * @param  string  $targetPath  복사할 자리
     * @return DiskSpaceResult 통과한 검사 결과
     *
     * @throws InsufficientDiskSpaceException 공간이 모자랄 때
     */
    public function assertForDirectory(string $sourceDir, ?string $currentDir, string $targetPath): DiskSpaceResult
    {
        $required = is_dir($sourceDir) ? self::treeSize($sourceDir)['bytes'] : 0;
        if ($currentDir !== null && is_dir($currentDir)) {
            $required += self::treeSize($currentDir)['bytes'];
        }

        return $this->assert(is_dir($targetPath) ? $targetPath : dirname($targetPath), $required);
    }

    /**
     * 파일 쓰기를 실행하면서 PHP 경고·알림 문장을 직접 받습니다.
     *
     * 앱 오류 처리기가 등록된 실행(웹·artisan)에서는 `@` 로 가린 알림이 처리기에서 끝나 `error_get_last()` 에 남지 않는다.
     * 그래서 「errno=28 No space left on device」를 알아보려면 쓰는 동안만 처리기를 바꿔 받아야 한다.
     *
     * @template T
     *
     * @param  callable(): T  $write  쓰기 작업
     * @return array{0: T, 1: string|null} [작업 결과, 마지막 경고 문장(없으면 null)]
     */
    public static function captureWriteWarnings(callable $write): array
    {
        $lastError = null;
        set_error_handler(static function (int $level, string $message) use (&$lastError): bool {
            $lastError = $message;

            return true;
        });

        try {
            return [$write(), $lastError];
        } finally {
            restore_error_handler();
        }
    }

    /**
     * 디렉터리를 만듭니다 — 공간 부족(ENOSPC·EDQUOT)으로 실패하면 `InsufficientDiskSpaceException` 으로 알립니다 (F26, 7.2.3).
     *
     * `File::ensureDirectoryExists()` 와 같은 동작(있으면 그대로, 없으면 만든다)이다. 다른 점은 실패 분류뿐이다 — 그 메서드의
     * mkdir 경고는 앱 오류 처리기에서 `ErrorException("mkdir(): No space left on device")` 이 되어, 설치·업데이트·백업 경로에서
     * 공간 부족이 아니라 일반 오류로 올라갔다. 공간이 아닌 실패(권한 등)는 종전처럼 mkdir 경고 문장의 `ErrorException` 으로 올린다.
     *
     * @param  string  $path  만들 디렉터리
     * @param  int  $mode  권한
     * @param  bool  $recursive  상위 폴더까지 만들지
     * @return void 반환값 없음
     *
     * @throws InsufficientDiskSpaceException 공간이 모자라 만들지 못했을 때
     * @throws \ErrorException 다른 까닭으로 만들지 못했을 때
     */
    public static function ensureDirectory(string $path, int $mode = 0755, bool $recursive = true): void
    {
        if (is_dir($path)) {
            return;
        }

        [$made, $error] = self::captureWriteWarnings(static fn (): bool => mkdir($path, $mode, $recursive));

        // 다른 요청이 그사이 같은 폴더를 만들었으면 성공으로 본다
        if ($made || is_dir($path)) {
            return;
        }

        if (self::isSpaceError($error)) {
            throw app(self::class)->wrapIfSpaceError(new \RuntimeException((string) $error, 28), $path);
        }

        throw new \ErrorException($error ?? "mkdir(): Failed to create directory {$path}", 0, E_WARNING);
    }

    /**
     * 쓰기 실패가 공간 부족 때문인지 판정합니다 (예외 체인 전체).
     *
     * @param  \Throwable|string|null  $error  예외 또는 오류 문장 (`error_get_last()['message']` 등)
     * @return bool 공간 부족이면 true
     */
    public static function isSpaceError(\Throwable|string|null $error): bool
    {
        if ($error === null) {
            return false;
        }

        if (is_string($error)) {
            foreach (self::SPACE_PATTERNS as $pattern) {
                if (preg_match($pattern, $error) === 1) {
                    return true;
                }
            }

            return false;
        }

        for ($e = $error; $e !== null; $e = $e->getPrevious()) {
            if ($e instanceof InsufficientDiskSpaceException) {
                return true;
            }
            if (in_array((int) $e->getCode(), self::SPACE_ERRNOS, true) && ! $e instanceof \PDOException) {
                return true;
            }
            if (self::isSpaceError($e->getMessage())) {
                return true;
            }
        }

        return false;
    }

    /**
     * 공간 부족 예외면 `InsufficientDiskSpaceException` 으로 바꿉니다 (아니면 그대로).
     *
     * @param  \Throwable  $error  원래 예외
     * @param  string  $path  쓰려던 경로
     * @return \Throwable 바꾼(또는 원래) 예외
     */
    public function wrapIfSpaceError(\Throwable $error, string $path): \Throwable
    {
        if ($error instanceof InsufficientDiskSpaceException || ! self::isSpaceError($error)) {
            return $error;
        }

        $free = $this->budgetMb() !== null
            ? max(0, (int) $this->budgetMb() * 1024 * 1024 - $this->siteUsageBytes())
            : $this->diskFree($path);

        return new InsufficientDiskSpaceException(null, $free, $path, $this->reclaimableBytes(), $error);
    }

    /**
     * 정리할 수 있는 임시 파일 용량 — `storage:prune-leftovers --dry-run --days=0` 이 지울 대상의 합.
     *
     * @return int|null 바이트 (세지 못하면 null)
     */
    public function reclaimableBytes(): ?int
    {
        try {
            return app(StorageLeftoverPruneService::class)->pruneWithSizes(0, 30, true)['total_bytes'];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * ZIP 항목의 해제 크기 합을 돌려줍니다.
     *
     * @param  string  $zipPath  ZIP 경로
     * @return int 바이트 (읽지 못하면 0 — 그때는 ZIP 크기의 3배로 어림한다)
     */
    public static function zipUncompressedBytes(string $zipPath): int
    {
        if (class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive;
            if ($zip->open($zipPath) === true) {
                $total = 0;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i);
                    $total += is_array($stat) ? (int) ($stat['size'] ?? 0) : 0;
                }
                $zip->close();

                return $total;
            }
        }

        return 3 * (int) @filesize($zipPath);
    }

    /**
     * 디렉토리 트리 크기를 셉니다 (링크·정션은 따라가지 않는다).
     *
     * @param  string  $directory  디렉토리
     * @param  int  $limit  훑을 항목 수 상한
     * @return array{bytes: int, truncated: bool} 크기와 상한에 걸렸는지
     */
    public static function treeSize(string $directory, int $limit = self::TREE_SCAN_LIMIT): array
    {
        if (is_file($directory)) {
            return ['bytes' => (int) @filesize($directory), 'truncated' => false];
        }
        if (! is_dir($directory) || StorageLinkHelper::isLinkOrJunction($directory)) {
            return ['bytes' => 0, 'truncated' => false];
        }

        $total = 0;
        $scanned = 0;
        $stack = [$directory];

        while ($stack !== []) {
            $dir = array_pop($stack);
            $entries = @scandir($dir);
            if ($entries === false) {
                continue;
            }
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                if (++$scanned > $limit) {
                    return ['bytes' => $total, 'truncated' => true];
                }
                $path = $dir.DIRECTORY_SEPARATOR.$entry;
                if (is_link($path) || StorageLinkHelper::isLinkOrJunction($path)) {
                    continue;
                }
                if (is_dir($path)) {
                    $stack[] = $path;
                } else {
                    $total += (int) @filesize($path);
                }
            }
        }

        return ['bytes' => $total, 'truncated' => false];
    }

    /**
     * 바이트를 사람이 읽는 표기로 바꿉니다.
     *
     * @param  int  $bytes  바이트
     * @return string 표기 (예: `1.2 GB`)
     */
    public static function humanBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $index = 0;
        $value = (float) max(0, $bytes);

        while ($value >= 1024 && $index < count($units) - 1) {
            $value /= 1024;
            $index++;
        }

        // 바이트 단위는 소수점을 붙이지 않는다(「0.0 B」 대신 「0 B」)
        return $index === 0 ? sprintf('%d B', (int) $value) : sprintf('%.1f %s', $value, $units[$index]);
    }

    /**
     * 사이트 사용량 기억을 비웁니다 (시험용).
     *
     * @return void 반환값 없음
     */
    public static function flush(): void
    {
        self::$siteUsage = null;
    }

    /**
     * 운영자가 정한 사이트 용량 예산(MB)을 돌려줍니다.
     *
     * @return int|null 예산 (없거나 잘못된 값이면 null)
     */
    private function budgetMb(): ?int
    {
        $raw = config('app.update.disk_budget_mb');
        if ($raw === null || $raw === '' || ! is_numeric($raw) || (int) $raw <= 0) {
            return null;
        }

        return (int) $raw;
    }

    /**
     * 사이트 사용량(프로젝트 루트 트리 크기)을 셉니다.
     *
     * @return int 바이트
     */
    private function siteUsageBytes(): int
    {
        return self::$siteUsage ??= self::treeSize(base_path())['bytes'];
    }

    /**
     * 디스크 여유 공간을 잽니다.
     *
     * @param  string  $path  잴 자리 (없으면 가까운 부모)
     * @return int|null 바이트 (잴 수 없으면 null)
     */
    protected function diskFree(string $path): ?int
    {
        if (! ExecutionEnvironment::hasFunction('disk_free_space')) {
            return null;
        }

        $probe = $path;
        while ($probe !== '' && ! is_dir($probe) && dirname($probe) !== $probe) {
            $probe = dirname($probe);
        }

        $free = @disk_free_space($probe !== '' ? $probe : storage_path());

        return $free === false ? null : (int) $free;
    }
}
