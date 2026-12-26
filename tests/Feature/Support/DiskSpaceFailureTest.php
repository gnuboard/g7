<?php

namespace Tests\Feature\Support;

use App\Console\Commands\Core\CoreUpdateCommand;
use App\CoreUpdate\CoreUpdatePreflight;
use App\Exceptions\InsufficientDiskSpaceException;
use App\Extension\ExtensionManager;
use App\Extension\Helpers\SafeArchiveExtractor;
use App\Extension\Helpers\ZipInstallHelper;
use App\Extension\Integrity\PackageIntegrityOptions;
use App\Extension\ModuleManager;
use App\Support\DiskSpace\DiskSpaceGuard;
use ReflectionMethod;
use Tests\Concerns\PackageSignatureFixtures;
use Tests\TestCase;

/**
 * 공간 부족은 사이트를 바꾸기 전에 「공간 부족」으로 멈춘다 (F23–F26, 7.2.3).
 *
 * 종전에는 쿼터가 찬 공유 호스팅에서 해제가 「압축 파일을 열 수 없음」으로 실패하거나, 점검 모드에 들어간 뒤 멈췄다.
 *
 * @scenario-manifest tests/scenarios/package-integrity.yaml
 */
class DiskSpaceFailureTest extends TestCase
{
    use PackageSignatureFixtures;

    /**
     * 공간 검사 캐시를 비워 다음 시험에 남기지 않는다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        DiskSpaceGuard::flush();
        $this->cleanupPackageFixtures();

        parent::tearDown();
    }

    /**
     * 해제 쓰기가 공간 부족(ENOSPC)으로 실패하면 공간 부족 예외 — 「압축 파일을 열 수 없음」이 아니다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_extract_write_to_full_device_reports_space(): void
    {
        if (! is_writable('/dev/full')) {
            $this->markTestSkipped('/dev/full 이 없는 환경');
        }

        $stream = fopen('php://memory', 'w+b');
        fwrite($stream, str_repeat('x', 65536));
        rewind($stream);

        try {
            (new ReflectionMethod(SafeArchiveExtractor::class, 'writeStream'))->invoke(null, $stream, '/dev/full');
            $this->fail('가득 찬 장치에 쓰기가 성공으로 끝났다');
        } catch (InsufficientDiskSpaceException $e) {
            $this->assertStringNotContainsString((string) __('common.errors.zip_open_failed'), $e->getMessage());
        }
    }

    /**
     * 해제 대상 파일을 만들지 못하면(아이노드·쿼터·권한) 쓰기 실패로 알린다 — 읽을 ZIP 은 이미 열렸으므로
     * 「압축 파일을 열 수 없음」(`zip_open_failed`)이 아니다(계획 §I F26, 7.2.3 계획 대조 3회차).
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_extract_target_open_failure_is_a_write_failure_not_zip_open(): void
    {
        $stream = fopen('php://memory', 'w+b');
        fwrite($stream, 'x');
        rewind($stream);
        $target = storage_path('framework/testing/no-such-dir-'.uniqid().'/file.txt');

        try {
            (new ReflectionMethod(SafeArchiveExtractor::class, 'writeStream'))->invoke(null, $stream, $target);
            $this->fail('없는 폴더에 쓰기가 성공으로 끝났다');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString((string) __('common.errors.zip_open_failed'), $e->getMessage());
            $this->assertStringContainsString('file.txt', $e->getMessage(), 'zip_write_failed 문장(대상 파일 이름)');
        }
    }

    /**
     * 확장 ZIP 업데이트 — 예산이 모자라면 해제·백업 전에 공간 부족으로 멈추고, 해제 폴더를 만들지 않는다.
     * 모듈·플러그인·템플릿 업데이트는 이 준비를 상태 기록(업데이트 중)·백업보다 먼저 부른다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_extension_zip_update_stops_before_extract_when_short(): void
    {
        $zip = $this->makePackageZip('module', 'glitter-board', '1.2.0', [], ['src/big.txt' => str_repeat('a', 2 * 1024 * 1024)]);
        config(['app.update.disk_budget_mb' => 1]);
        $tempBefore = glob(storage_path('app/temp/*')) ?: [];

        try {
            app(ExtensionManager::class)->prepareVerifiedZipSource('module', $zip, 'glitter-board', 'module.json', PackageIntegrityOptions::none()->allowingUnsigned());
            $this->fail('공간이 모자란데 해제를 시작했다');
        } catch (InsufficientDiskSpaceException $e) {
            $this->assertGreaterThan(0, $e->requiredBytes);
        }
        $this->assertSame($tempBefore, glob(storage_path('app/temp/*')) ?: [], '해제 폴더를 만들지 않는다');

        $method = new ReflectionMethod(ModuleManager::class, 'updateModule');
        $source = implode('', array_slice(file((string) $method->getFileName()), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
        $prepare = strpos($source, 'prepareVerifiedZipSource(');
        $this->assertNotFalse($prepare);
        $this->assertLessThan((int) strpos($source, 'ExtensionStatus::Updating'), $prepare, '상태 기록 전에 준비한다');
    }

    /**
     * 상태 응답의 얕은 검사 — 예산을 이미 다 써 여유가 0 이면 필요량을 재지 않아도 부족으로 답하고, 「필요 0 B」 대신 정리 명령을 싣는다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_shallow_check_reports_exhausted_budget(): void
    {
        config(['app.update.disk_budget_mb' => 1]);

        $result = app(CoreUpdatePreflight::class)->run(false, false);

        $this->assertFalse($result['disk']['ok']);
        $this->assertSame('budget', $result['disk']['source']);
        $this->assertNull($result['disk']['required_bytes']);
        $this->assertStringContainsString('storage:prune-leftovers --dry-run --days=0', implode("\n", $result['errors']));
        $this->assertStringNotContainsString('0.0 B', implode("\n", $result['errors']));
    }

    /**
     * 콘솔 코어 업데이트 — 공간 검사는 백업·점검 켜기보다 앞이고, 부족하면 바로 FAILURE 로 끝난다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_console_core_update_checks_space_before_maintenance(): void
    {
        $method = new ReflectionMethod(CoreUpdateCommand::class, 'runUpdate');
        $source = implode('', array_slice(file((string) $method->getFileName()), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

        $check = strpos($source, 'checkDiskSpace(true)');
        $this->assertNotFalse($check);
        $this->assertLessThan((int) strpos($source, '$service->enableMaintenanceMode()'), $check);
        $this->assertLessThan((int) strpos($source, '$service->downloadUpdate('), $check, '내려받기 전에 확인한다');
        $this->assertMatchesRegularExpression('/disk_insufficient_unchanged.{0,400}return (self|Command)::FAILURE;/s', $source);
    }

    /**
     * 모듈·플러그인·템플릿 **설치**도 업데이트와 같은 공간 검사·같은 문구로 풀기 전에 멈춘다(P6).
     *
     * 종전에는 업데이트 경로만 검사해, 쿼터가 찬 서버에서 수동 설치 ZIP 이 풀다가 쓰기 실패로 끝났다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_extension_zip_install_stops_before_extract_when_short(): void
    {
        $zip = $this->makePackageZip('module', 'glitter-install', '1.0.0', [], ['src/big.txt' => str_repeat('a', 2 * 1024 * 1024)]);
        config(['app.update.disk_budget_mb' => 1]);
        $extractPath = storage_path('app/temp/'.uniqid('module_'));

        try {
            ZipInstallHelper::extractAndValidate($zip, $extractPath, 'module.json', 'modules');
            $this->fail('공간이 모자란데 설치 해제를 시작했다');
        } catch (InsufficientDiskSpaceException $e) {
            $this->assertGreaterThan(0, $e->requiredBytes);
            $this->assertStringContainsString('storage:prune-leftovers', $e->getMessage());
        }

        $this->assertDirectoryDoesNotExist($extractPath, '해제 폴더를 만들지 않는다');
    }
}
