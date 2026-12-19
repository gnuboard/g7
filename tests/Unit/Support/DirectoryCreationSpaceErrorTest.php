<?php

namespace Tests\Unit\Support;

use App\Exceptions\InsufficientDiskSpaceException;
use App\Extension\Helpers\ExtensionBackupHelper;
use App\Extension\Helpers\ExtensionPendingHelper;
use App\Extension\Helpers\FilePermissionHelper;
use App\Extension\Helpers\SafeArchiveExtractor;
use App\Extension\Vendor\Exceptions\VendorInstallException;
use App\Extension\Vendor\VendorBundleInstaller;
use App\Support\DiskSpace\DiskSpaceGuard;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

/**
 * 디렉터리 만들기(mkdir)가 공간 부족(ENOSPC·EDQUOT)으로 실패해도 「공간 부족」으로 알린다 (F26, 7.2.3 — D39).
 *
 * 종전에는 `File::ensureDirectoryExists()` 의 mkdir 경고가 앱 오류 처리기에서 `ErrorException("mkdir(): No space left on device")`
 * 이 되어, 확장 ZIP 설치·백업·대기 폴더 복사·파일 복사 경로에서 공간 부족 예외가 아니라 일반 오류로 올라갔다.
 * 실제 장치를 채울 수 없으므로 mkdir 만 실패시키는 스트림 래퍼(`g7full://`)로 그 경고를 그대로 낸다.
 *
 * @scenario-manifest tests/scenarios/package-integrity.yaml
 */
class DirectoryCreationSpaceErrorTest extends TestCase
{
    /** 공간 부족 mkdir 래퍼 이름 */
    private const FULL = 'g7full';

    /** 권한 거부 mkdir 래퍼 이름 */
    private const DENIED = 'g7denied';

    /** 시험 원본 폴더 */
    private string $source;

    /**
     * 래퍼를 등록하고 복사 원본을 만든다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        MkdirFailingStreamWrapper::$messages = [
            self::FULL => 'mkdir(): No space left on device',
            self::DENIED => 'mkdir(): Permission denied',
        ];
        foreach ([self::FULL, self::DENIED] as $protocol) {
            if (in_array($protocol, stream_get_wrappers(), true)) {
                stream_wrapper_unregister($protocol);
            }
            stream_wrapper_register($protocol, MkdirFailingStreamWrapper::class);
        }

        $this->source = storage_path('framework/testing/mkdir-space-'.uniqid());
        File::ensureDirectoryExists($this->source.'/sub');
        File::put($this->source.'/a.txt', 'a');
        File::put($this->source.'/sub/b.txt', 'b');
    }

    /**
     * 래퍼와 원본을 치운다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        foreach ([self::FULL, self::DENIED] as $protocol) {
            if (in_array($protocol, stream_get_wrappers(), true)) {
                stream_wrapper_unregister($protocol);
            }
        }
        File::deleteDirectory($this->source);
        DiskSpaceGuard::flush();

        parent::tearDown();
    }

    /**
     * 공용 디렉터리 만들기 — 공간 부족이면 공간 부족 예외, 원래 경고는 이전 예외로 남는다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_ensure_directory_reports_space_when_mkdir_hits_full_device(): void
    {
        try {
            DiskSpaceGuard::ensureDirectory(self::FULL.'://site/new-dir');
            $this->fail('공간 부족 mkdir 가 성공으로 끝났다');
        } catch (InsufficientDiskSpaceException $e) {
            $this->assertStringContainsString('No space left on device', (string) $e->getPrevious()?->getMessage());
            $this->assertSame((string) __(InsufficientDiskSpaceException::MESSAGE_KEY, $e->messageParams()), $e->getMessage(), '공간 부족 예외와 같은 문구');
        }
    }

    /**
     * 공간이 아닌 실패(권한 등)는 종전처럼 mkdir 경고 그대로 올라간다 — 공간 부족으로 바꾸지 않는다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_ensure_directory_keeps_non_space_failure_as_is(): void
    {
        try {
            DiskSpaceGuard::ensureDirectory(self::DENIED.'://site/new-dir');
            $this->fail('권한 거부 mkdir 가 성공으로 끝났다');
        } catch (InsufficientDiskSpaceException) {
            $this->fail('권한 거부를 공간 부족으로 바꿨다');
        } catch (\ErrorException $e) {
            $this->assertStringContainsString('Permission denied', $e->getMessage());
        }
    }

    /**
     * vendor 번들 — 공간이 아닌 mkdir 실패는 종전처럼 「쓰기 권한 없음」(target_not_writable)이다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_vendor_directory_non_space_failure_stays_not_writable(): void
    {
        try {
            (new ReflectionMethod(VendorBundleInstaller::class, 'createVendorDirectory'))->invoke(app(VendorBundleInstaller::class), self::DENIED.'://site/vendor', $this->source);
            $this->fail('권한 거부 mkdir 가 성공으로 끝났다');
        } catch (VendorInstallException $e) {
            $this->assertSame('target_not_writable', $e->errorKey);
        }
    }

    /**
     * 실제 폴더 — 있으면 그대로 두고, 없으면 상위까지 만든다(`File::ensureDirectoryExists` 와 같은 동작).
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_ensure_directory_creates_nested_and_tolerates_existing(): void
    {
        $nested = $this->source.'/x/y/z';

        DiskSpaceGuard::ensureDirectory($nested, 0775);
        DiskSpaceGuard::ensureDirectory($nested, 0775);
        DiskSpaceGuard::ensureDirectory($this->source);

        $this->assertDirectoryExists($nested);
    }

    /**
     * 대장 D39 의 네 자리(파일 복사·ZIP 해제 대상 두 곳·대기 폴더 복사·확장 백업 복사)와 vendor 번들의 새 vendor 폴더가 mkdir 공간 부족을 공간 부족으로 알린다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @param  string  $site  자리 이름
     * @return void 반환값 없음
     */
    #[DataProvider('writePathProvider')]
    public function test_write_path_directory_creation_reports_space(string $site): void
    {
        $target = self::FULL.'://site/'.$site;

        $run = match ($site) {
            'copy_file' => fn () => FilePermissionHelper::copyFile($this->source.'/a.txt', $target.'/a.txt'),
            'zip_destination' => fn () => (new ReflectionMethod(SafeArchiveExtractor::class, 'prepareDestination'))->invoke(null, $target),
            'zip_inner_directory' => fn () => (new ReflectionMethod(SafeArchiveExtractor::class, 'ensureDirectoryInside'))->invoke(null, self::FULL.'://site', $target),
            'pending_copy' => fn () => (new ReflectionMethod(ExtensionPendingHelper::class, 'copyDirectoryWithProgress'))->invoke(null, $this->source, $target, $this->source),
            'backup_copy' => fn () => (new ReflectionMethod(ExtensionBackupHelper::class, 'copyDirectoryWithProgress'))->invoke(null, $this->source, $target, $this->source),
            'vendor_directory' => fn () => (new ReflectionMethod(VendorBundleInstaller::class, 'createVendorDirectory'))->invoke(app(VendorBundleInstaller::class), $target.'/vendor', $this->source),
        };

        try {
            $run();
            $this->fail("{$site}: 공간 부족 mkdir 가 성공으로 끝났다");
        } catch (InsufficientDiskSpaceException $e) {
            $this->assertStringContainsString('No space left on device', (string) $e->getPrevious()?->getMessage(), $site);
        }
    }

    /**
     * 쓰기 경로 자리 목록.
     *
     * @return array<string, array{0: string}> 자리 이름
     */
    public static function writePathProvider(): array
    {
        return [
            'copy_file' => ['copy_file'],
            'zip_destination' => ['zip_destination'],
            'zip_inner_directory' => ['zip_inner_directory'],
            'pending_copy' => ['pending_copy'],
            'backup_copy' => ['backup_copy'],
            'vendor_directory' => ['vendor_directory'],
        ];
    }

    /**
     * 같은 패턴의 형제 자리 — 설치·업데이트·백업·해제·언어팩 쓰기 경로 파일은 `File::ensureDirectoryExists` 대신 공용 디렉터리 만들기를 쓴다.
     * 남긴 자리는 사유와 함께 목록에 둔다(잠금·캐시·원장처럼 실패를 따로 처리하거나 업데이트 내용이 아닌 자리).
     *
     * 대상 파일은 손으로 고르지 않고 저장소에서 찾는다 — 설치·업데이트 쓰기 도우미(ZIP 해제·서명 받기·대기 폴더·백업)를 부르는
     * `app/` 아래 파일 전부와 아래 고정 목록의 합집합이다. 손 목록만 두면 확장 서비스의 ZIP 임시 폴더처럼 같은 모양의 자리가
     * 목록 밖에서 빠진다(validate-plan 후속 1회차 B1).
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_write_path_files_use_space_aware_directory_creation(): void
    {
        $kept = [
            // 실행 잠금·대기 경로 점검·원격 변경 기록 캐시·배포 조각 원장 — 실패를 각자 catch 로 받아 따로 알리거나(잠금 실패·경로 점검 결과·원장 기록 실패) 업데이트 내용이 아니다
            'app/Services/CoreUpdateService.php' => ['acquireRunLock', 'validatePendingPath', 'cacheRemoteChangelog', 'writeDeployFragmentLedger'],
            // 번들 항목 실행 매니페스트·업데이트 기록 파일 — 업데이트 내용이 아니라 실행 메타데이터다
            'app/CoreUpdate/CoreUpdateOrchestrator.php' => ['writeBundledItemManifest', 'writeUpdateReport'],
            // 이월 클래스 파일 원장 — 메타데이터(쓰기 실패를 false 로 알린다)
            'app/Extension/Support/CarriedClassFileLedger.php' => ['mutate'],
            // 설정 기본값 임시 보관 — 설정 메타데이터
            'app/Services/Extension/ExtensionFileSyncService.php' => ['stashSettingsDefaults'],
            // 번들 원본 배치 기록 — 메타데이터
            'app/Services/Core/BundledSourcePlanner.php' => ['saveRecord'],
        ];
        $derived = [];
        $helpers = '/\b(ZipInstallHelper::|SafeArchiveExtractor\b|PackageAcquirer\b|ExtensionPendingHelper::|ExtensionBackupHelper::|CoreBackupHelper::)/';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app'), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php' && preg_match($helpers, (string) file_get_contents($file->getPathname())) === 1) {
                $derived[] = 'app/'.str_replace('\\', '/', substr($file->getPathname(), strlen(base_path('app')) + 1));
            }
        }
        // 파생이 비면 검사가 헛돈다 — 확장 서비스 ZIP 설치 경로가 잡혀야 한다
        $this->assertContains('app/Services/ModuleService.php', $derived);
        $files = [
            'app/Extension/Helpers/FilePermissionHelper.php',
            'app/Extension/Helpers/SafeArchiveExtractor.php',
            'app/Extension/Helpers/ExtensionPendingHelper.php',
            'app/Extension/Helpers/ExtensionBackupHelper.php',
            'app/Extension/Helpers/CoreBackupHelper.php',
            'app/Extension/Helpers/ZipInstallHelper.php',
            'app/Extension/ExtensionManager.php',
            'app/Services/LanguagePackService.php',
            'app/Services/CoreUpdateService.php',
        ];
        $files = array_values(array_unique(array_merge($files, $derived)));
        sort($files);

        $offenders = [];
        foreach ($files as $relative) {
            $lines = file(base_path($relative));
            $function = '';
            foreach ($lines as $number => $line) {
                if (preg_match('/function\s+(\w+)\s*\(/', $line, $m) === 1) {
                    $function = $m[1];
                }
                $code = ltrim($line);
                if (str_starts_with($code, '*') || str_starts_with($code, '//')) {
                    continue;
                }
                if (str_contains($line, 'File::ensureDirectoryExists(') && ! in_array($function, $kept[$relative] ?? [], true)) {
                    $offenders[] = $relative.':'.($number + 1).' ('.$function.')';
                }
            }
        }

        $this->assertSame([], $offenders, '공간 부족을 일반 오류로 올리는 디렉터리 만들기가 남았다');
    }
}

/**
 * mkdir 만 실패시키는 스트림 래퍼 — 프로토콜 이름별 경고 문장을 낸다. 경로는 늘 없는 것으로 답한다.
 */
final class MkdirFailingStreamWrapper
{
    /** @var array<string, string> 프로토콜 → mkdir 경고 문장 */
    public static array $messages = [];

    /** @var resource|null 스트림 컨텍스트 (PHP 가 채운다) */
    public $context;

    /**
     * mkdir — 경고를 내고 실패한다.
     *
     * @param  string  $path  경로
     * @param  int  $mode  권한
     * @param  int  $options  옵션
     * @return bool 늘 false
     */
    public function mkdir(string $path, int $mode, int $options): bool
    {
        $protocol = (string) strstr($path, '://', true);
        trigger_error(self::$messages[$protocol] ?? 'mkdir(): failed', E_USER_WARNING);

        return false;
    }

    /**
     * 경로 상태 — 늘 없다.
     *
     * @param  string  $path  경로
     * @param  int  $flags  플래그
     * @return array<int|string, int>|false 늘 false
     */
    public function url_stat(string $path, int $flags): array|false
    {
        return false;
    }
}
