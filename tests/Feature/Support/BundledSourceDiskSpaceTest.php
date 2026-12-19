<?php

namespace Tests\Feature\Support;

use App\Enums\LanguagePackScope;
use App\Enums\LanguagePackStatus;
use App\Exceptions\InsufficientDiskSpaceException;
use App\Extension\ModuleManager;
use App\Extension\PluginManager;
use App\Extension\TemplateManager;
use App\Models\LanguagePack;
use App\Services\LanguagePackService;
use App\Support\DiskSpace\DiskSpaceGuard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

/**
 * 번들(`_bundled`) 폴더에서 설치·업데이트하는 경로도 코어와 같은 공간 검사·같은 문장을 쓴다 (계획 P6 · F25 · F26).
 *
 * 번들 경로는 받는 단계가 없어 ZIP·GitHub 의 해제 직전 검사를 지나지 않았다 — 코어 업데이트 뒤 번들 확장·언어팩 업데이트가
 * 가장 흔한 경로인데 공간 검사 없이 백업·「업데이트 중」 기록에 들어갔다(7.2.3 계획 대조 3회차가 찾은 결함).
 * 언어팩 번들 복사는 `File::copyDirectory()` 의 실패를 버려 반쪽 트리로 설치를 이어 갔다.
 *
 * 커버 축: 확장 종류 module·plugin·template·language_pack / 경로 번들 설치·번들 업데이트 / 실패 원인 공간 부족·복사 실패
 */
class BundledSourceDiskSpaceTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> 이 시험이 만든 폴더 */
    private array $created = [];

    /**
     * 공간 판정 캐시와 이 시험이 만든 폴더를 정리한다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        DiskSpaceGuard::flush();
        foreach ($this->created as $dir) {
            if (File::isDirectory($dir)) {
                @chmod($dir, 0755);
                foreach (File::allFiles($dir) as $file) {
                    @chmod($file->getPathname(), 0644);
                }
                File::deleteDirectory($dir);
            }
        }

        parent::tearDown();
    }

    /**
     * 임시 확장 루트(`<root>/_bundled/<id>`)를 만든다 — 2 MB 파일 하나를 싣는다.
     *
     * @param  string  $identifier  확장 식별자
     * @return string 확장 루트 (modules·plugins·templates 자리)
     */
    private function makeBundledRoot(string $identifier): string
    {
        $root = storage_path('framework/testing/bundled-space-'.uniqid());
        $this->created[] = $root;
        File::ensureDirectoryExists($root.'/_bundled/'.$identifier);
        File::put($root.'/_bundled/'.$identifier.'/big.txt', str_repeat('a', 2 * 1024 * 1024));

        return $root;
    }

    /**
     * 가짜 번들 언어팩(`lang-packs/_bundled/g7test-…`)을 만든다 — 공식 팩의 설치본을 건드리지 않는다. 2 MB 파일 하나를 싣는다.
     *
     * @return string 언어팩 식별자
     */
    private function makeBundledLanguagePack(): string
    {
        $identifier = 'g7test-space-'.uniqid();
        $bundled = base_path('lang-packs/_bundled/'.$identifier);
        $this->created[] = $bundled;
        File::ensureDirectoryExists($bundled);
        File::put($bundled.'/language-pack.json', (string) json_encode(['identifier' => $identifier, 'version' => '1.0.1', 'scope' => 'core', 'locale' => 'xx']));
        File::put($bundled.'/big.txt', str_repeat('a', 2 * 1024 * 1024));

        return $identifier;
    }

    /**
     * 모듈·플러그인·템플릿 번들 설치 — 예산이 모자라면 활성 폴더로 복사하기 전에 공간 부족으로 멈춘다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_bundled_extension_install_stops_before_copy_when_short(): void
    {
        config(['app.update.disk_budget_mb' => 1]);

        foreach ([
            [ModuleManager::class, 'modulesPath', 'copyFromPendingOrBundled'],
            [PluginManager::class, 'pluginsPath', 'copyFromPendingOrBundled'],
            [TemplateManager::class, 'templatesPath', 'copyToActiveFromSource'],
        ] as [$class, $pathProperty, $method]) {
            $identifier = 'sirsoft-space'.uniqid();
            $root = $this->makeBundledRoot($identifier);
            $manager = clone app($class);
            (new ReflectionProperty($manager, $pathProperty))->setValue($manager, $root);
            if ($manager instanceof TemplateManager) {
                (new ReflectionProperty($manager, 'pendingAndBundledLoaded'))->setValue($manager, true);
            }

            try {
                (new ReflectionMethod($manager, $method))->invoke($manager, $identifier);
                $this->fail($class.': 공간이 모자란데 복사를 시작했다');
            } catch (InsufficientDiskSpaceException $e) {
                $this->assertGreaterThanOrEqual(2 * 1024 * 1024, (int) $e->requiredBytes, $class);
            }
            $this->assertDirectoryDoesNotExist($root.DIRECTORY_SEPARATOR.$identifier, $class.': 활성 폴더를 만들지 않는다');
        }
    }

    /**
     * 모듈·플러그인·템플릿 번들 업데이트 — 공간 검사가 백업과 「업데이트 중」 기록보다 앞선다.
     * 실제 업데이트는 활성 번들 확장을 덮어쓸 위험이 있어 호출 순서로 잠근다(D22 와 같은 방식).
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_bundled_extension_update_checks_space_before_backup_and_state(): void
    {
        foreach ([[ModuleManager::class, 'updateModule'], [PluginManager::class, 'updatePlugin'], [TemplateManager::class, 'updateTemplate']] as [$class, $name]) {
            $method = new ReflectionMethod($class, $name);
            $source = implode('', array_slice(file((string) $method->getFileName()), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
            $check = strpos($source, "if (\$updateSource === 'bundled') {\n            app(DiskSpaceGuard::class)->assertForDirectory(");
            $this->assertNotFalse($check, $class.': 번들 업데이트 공간 검사');
            $this->assertLessThan((int) strpos($source, 'ExtensionBackupHelper::createBackup('), $check, $class.': 백업 전에 잰다');
            $this->assertLessThan((int) strpos($source, 'ExtensionStatus::Updating'), $check, $class.': 상태 기록 전에 잰다');
        }
    }

    /**
     * 언어팩 번들 설치 — 예산이 모자라면 복사 전에 멈추고 설치 대기 폴더를 남기지 않는다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_bundled_language_pack_install_stops_before_copy_when_short(): void
    {
        $identifier = $this->makeBundledLanguagePack();
        config(['app.update.disk_budget_mb' => 1]);
        $pendingBefore = glob(base_path(LanguagePackService::PENDING_DIR.'/*')) ?: [];

        try {
            app(LanguagePackService::class)->installFromBundled($identifier);
            $this->fail('공간이 모자란데 복사를 시작했다');
        } catch (InsufficientDiskSpaceException $e) {
            $this->assertStringContainsString('storage:prune-leftovers', $e->getMessage());
        }
        $this->assertSame($pendingBefore, glob(base_path(LanguagePackService::PENDING_DIR.'/*')) ?: [], '설치 대기 폴더를 남기지 않는다');
    }

    /**
     * 언어팩 번들 업데이트 — 예산이 모자라면 「업데이트 중」 기록·백업 전에 멈추고 「바뀐 것 없음」으로 판정한다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_bundled_language_pack_update_stops_before_state_change_when_short(): void
    {
        $identifier = $this->makeBundledLanguagePack();
        $pack = LanguagePack::query()->create([
            'identifier' => $identifier,
            'vendor' => 'g7test',
            'scope' => LanguagePackScope::Core->value,
            'target_identifier' => null,
            'locale' => 'xx',
            'locale_name' => 'Test',
            'locale_native_name' => 'Test',
            'text_direction' => 'ltr',
            'version' => '1.0.0',
            'status' => LanguagePackStatus::Active->value,
            'is_protected' => false,
            'manifest' => [],
            'source_type' => 'bundled',
        ]);
        $statusBefore = $pack->status;
        config(['app.update.disk_budget_mb' => 1]);
        $service = app(LanguagePackService::class);

        try {
            $service->performUpdate($pack, true, null, 'bundled');
            $this->fail('공간이 모자란데 업데이트를 시작했다');
        } catch (InsufficientDiskSpaceException) {
            // 기대한 실패
        }

        $this->assertSame('unchanged', $service->lastUpdateOutcome());
        $this->assertSame($statusBefore, $pack->fresh()->status, '「업데이트 중」을 기록하지 않는다');
    }

    /**
     * 언어팩 번들 복사가 도중에 실패하면 반쪽 트리로 설치를 이어 가지 않고 복사 실패로 멈춘다(F26).
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_bundled_language_pack_copy_failure_stops_install(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root 는 읽기 권한을 무시한다');
        }

        $identifier = 'g7test-copy-'.uniqid();
        $bundled = base_path('lang-packs/_bundled/'.$identifier);
        $this->created[] = $bundled;
        File::ensureDirectoryExists($bundled);
        File::put($bundled.'/language-pack.json', '{}');
        File::put($bundled.'/locked.txt', 'x');
        chmod($bundled.'/locked.txt', 0000);

        try {
            app(LanguagePackService::class)->installFromBundled($identifier);
            $this->fail('복사가 실패했는데 설치를 이어 갔다');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString($identifier, $e->getMessage());
            $this->assertStringContainsString((string) __('language_packs.errors.bundled_copy_failed', ['identifier' => $identifier, 'error' => '']), $e->getMessage().' ');
        }
    }
}
