<?php

namespace Tests\Unit\Extension\Vendor;

use App\Exceptions\InsufficientDiskSpaceException;
use App\Extension\Vendor\EnvironmentDetector;
use App\Extension\Vendor\VendorBundleInstaller;
use App\Extension\Vendor\VendorBundler;
use App\Extension\Vendor\VendorInstallContext;
use App\Extension\Vendor\VendorInstallResult;
use App\Extension\Vendor\VendorIntegrityChecker;
use App\Extension\Vendor\VendorMode;
use App\Extension\Vendor\VendorResolver;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * composer 실행이 실패했을 때의 번들 전환(`VendorResolver::install()`)을 잠급니다.
 *
 * 사전 판정(`composer --version`)은 통과하지만 `composer install` 만 실패하는 서버에서 코어 업데이트가
 * 번들이 있는데도 멈춘 실사례의 회귀 방지. 방식을 고르지 않은 실행(auto)만 넘어가고, composer 를 지정한
 * 실행과 번들을 쓸 수 없는 경우는 composer 실패를 그대로 알린다.
 *
 * @scenario-manifest tests/scenarios/vendor-composer-failure-fallback.yaml
 */
class VendorResolverFallbackTest extends TestCase
{
    private string $testDir;

    /**
     * 임시 작업 디렉토리를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->testDir = storage_path('app/test-vendor-resolver-fallback-'.uniqid());
        File::ensureDirectoryExists($this->testDir);
    }

    /**
     * 임시 작업 디렉토리를 지웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        if (File::isDirectory($this->testDir)) {
            File::deleteDirectory($this->testDir);
        }
        parent::tearDown();
    }

    /**
     * composer 를 「실행 가능」으로 판정하는 환경의 해석기를 만듭니다.
     *
     * @param  bool  $canExecuteComposer  composer 실행 가능 판정 값
     * @return VendorResolver 해석기
     */
    private function makeResolver(bool $canExecuteComposer): VendorResolver
    {
        $env = new class($canExecuteComposer) extends EnvironmentDetector
        {
            /**
             * 판정 값을 고정합니다.
             *
             * @param  bool  $canExec  composer 실행 가능 판정 값
             * @return void 반환값 없음
             */
            public function __construct(private bool $canExec) {}

            /**
             * 고정한 판정 값을 돌려줍니다.
             *
             * @param  string|null  $hint  composer 경로 힌트 (쓰지 않음)
             * @return bool 고정한 판정 값
             */
            public function canExecuteComposer(?string $hint = null): bool
            {
                return $this->canExec;
            }
        };

        $checker = new VendorIntegrityChecker;

        return new VendorResolver(
            environmentDetector: $env,
            integrityChecker: $checker,
            bundleInstaller: new VendorBundleInstaller($checker),
        );
    }

    /**
     * 무결성이 맞는 번들(zip + 매니페스트)을 작업 디렉토리에 만듭니다.
     *
     * @return void 반환값 없음
     */
    private function createValidBundle(): void
    {
        $zipPath = $this->testDir.'/vendor-bundle.zip';
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('vendor/autoload.php', '<?php // test');
        $zip->close();

        File::put($this->testDir.'/vendor-bundle.json', json_encode([
            'schema_version' => VendorBundler::SCHEMA_VERSION,
            'zip_sha256' => hash_file('sha256', $zipPath),
            'package_count' => 1,
        ]));
    }

    /**
     * 설치 컨텍스트를 만듭니다.
     *
     * @param  VendorMode  $requested  요청 모드
     * @param  VendorMode|null  $previous  이전 설치 모드
     * @param  string  $operation  install 또는 update
     * @return VendorInstallContext 설치 컨텍스트
     */
    private function makeContext(VendorMode $requested = VendorMode::Auto, ?VendorMode $previous = null, string $operation = 'install'): VendorInstallContext
    {
        return new VendorInstallContext(
            target: 'module',
            identifier: 'test-mod',
            sourceDir: $this->testDir,
            targetDir: $this->testDir,
            requestedMode: $requested,
            previousMode: $previous,
            operation: $operation,
        );
    }

    /**
     * 자동 모드에서 composer 를 쓸 수 있다고 판정했는데 실제 `composer install` 이 실패하면, 번들이 있을 때
     * 번들로 넘어간다 — 판정(`composer --version`)은 통과하고 설치만 실패하는 서버에서 업데이트가 멈추던 실사례.
     * composer 가 남긴 반쪽 vendor 는 번들 내용으로 바뀐다.
     *
     * @scenario case=auto_composer_fails_bundle_valid
     *
     * @effects auto_composer_failure_installs_bundle, partial_vendor_replaced_by_bundle, fallback_reason_recorded
     *
     * @return void 반환값 없음
     */
    public function test_auto_falls_back_to_bundle_when_composer_execution_fails(): void
    {
        $this->createValidBundle();
        $resolver = $this->makeResolver(canExecuteComposer: true);
        $ctx = $this->makeContext();

        $executor = function (VendorInstallContext $c): VendorInstallResult {
            File::ensureDirectoryExists($c->targetDir.'/vendor/half');
            File::put($c->targetDir.'/vendor/half/partial.php', '<?php // 반쪽 설치');

            throw new \RuntimeException('The HOME or COMPOSER_HOME environment variable must be set');
        };

        $result = $resolver->install($ctx, $executor);

        $this->assertSame(VendorMode::Bundled, $result->mode);
        $this->assertSame('bundled', $result->strategy);
        $this->assertTrue($result->isFallback());
        $this->assertSame('composer', $result->details['fallback_from'] ?? null);
        $this->assertSame(VendorMode::Auto, $result->modeToRecord(), '전환 결과는 확장 레코드에 번들로 굳히지 않는다');
        $this->assertStringContainsString('COMPOSER_HOME', (string) ($result->details['fallback_reason'] ?? ''));
        $this->assertFileExists($this->testDir.'/vendor/autoload.php');
        $this->assertFileDoesNotExist($this->testDir.'/vendor/half/partial.php');
    }

    /**
     * 업데이트가 이전 설치 방식(composer)을 이어받은 경우도 운영자가 이번에 composer 를 지정한 것이 아니므로 번들로 넘어간다.
     *
     * @scenario case=auto_inherits_composer_fails_bundle_valid
     *
     * @effects inherited_composer_failure_installs_bundle
     *
     * @return void 반환값 없음
     */
    public function test_auto_update_inheriting_composer_falls_back_to_bundle(): void
    {
        $this->createValidBundle();
        $resolver = $this->makeResolver(canExecuteComposer: true);
        $ctx = $this->makeContext(requested: VendorMode::Auto, previous: VendorMode::Composer, operation: 'update');

        $result = $resolver->install($ctx, fn () => throw new \RuntimeException('composer failed'));

        $this->assertSame(VendorMode::Bundled, $result->mode);
        $this->assertTrue($result->isFallback());
    }

    /**
     * 운영자가 composer 를 지정했으면(`--vendor-mode=composer`) 번들로 넘어가지 않고 composer 실패를 그대로 알린다.
     *
     * @scenario case=explicit_composer_fails_bundle_valid
     *
     * @effects explicit_composer_failure_rethrown
     *
     * @return void 반환값 없음
     */
    public function test_explicit_composer_mode_does_not_fall_back(): void
    {
        $this->createValidBundle();
        $resolver = $this->makeResolver(canExecuteComposer: true);
        $ctx = $this->makeContext(requested: VendorMode::Composer);

        try {
            $resolver->install($ctx, fn () => throw new \RuntimeException('composer failed explicitly'));
            $this->fail('composer 실패가 그대로 전달돼야 한다');
        } catch (\RuntimeException $e) {
            $this->assertSame('composer failed explicitly', $e->getMessage());
        }

        $this->assertFileDoesNotExist($this->testDir.'/vendor/autoload.php');
    }

    /**
     * 번들이 없으면 넘어갈 곳이 없으므로 composer 실패를 그대로 알린다.
     *
     * @scenario case=auto_composer_fails_bundle_missing
     *
     * @effects composer_failure_rethrown_without_bundle
     *
     * @return void 반환값 없음
     */
    public function test_auto_rethrows_composer_failure_when_no_bundle(): void
    {
        $resolver = $this->makeResolver(canExecuteComposer: true);
        $ctx = $this->makeContext();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('composer failed without bundle');

        $resolver->install($ctx, fn () => throw new \RuntimeException('composer failed without bundle'));
    }

    /**
     * 번들이 있어도 손상돼 있으면(무결성 불일치) 풀지 않고 원래의 composer 실패를 알린다.
     *
     * @scenario case=auto_composer_fails_bundle_corrupt
     *
     * @effects composer_failure_rethrown_when_bundle_corrupt
     *
     * @return void 반환값 없음
     */
    public function test_auto_rethrows_composer_failure_when_bundle_is_corrupt(): void
    {
        $this->createValidBundle();
        File::put($this->testDir.'/vendor-bundle.json', json_encode([
            'schema_version' => VendorBundler::SCHEMA_VERSION,
            'zip_sha256' => str_repeat('0', 64),
            'package_count' => 1,
        ]));
        $resolver = $this->makeResolver(canExecuteComposer: true);
        $ctx = $this->makeContext();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('composer failed, bundle corrupt');

        $resolver->install($ctx, fn () => throw new \RuntimeException('composer failed, bundle corrupt'));
    }

    /**
     * composer 가 실패해 번들로 넘어갔는데 번들 설치가 공간 부족이면 composer 실패가 아니라 공간 부족 예외를 알린다
     * (계획 P6 「같은 문구」 — composer 를 고쳐도 풀리지 않는다, 7.2.3 계획 대조 3회차).
     *
     * @scenario case=auto_composer_fails_bundle_corrupt
     *
     * @effects composer_failure_rethrown_when_bundle_corrupt
     *
     * @return void 반환값 없음
     */
    public function test_auto_reports_space_shortage_when_bundle_fallback_runs_out_of_space(): void
    {
        $this->createValidBundle();
        $checker = new VendorIntegrityChecker;
        $installer = new class($checker) extends VendorBundleInstaller
        {
            /**
             * 번들 설치가 공간 부족으로 실패한 것처럼 던진다.
             *
             * @param  string  $sourceDir  번들 위치 (쓰지 않음)
             * @param  string  $targetDir  vendor 대상 (쓰지 않음)
             * @return VendorInstallResult 돌려주지 않음
             */
            public function install(string $sourceDir, string $targetDir): VendorInstallResult
            {
                throw new InsufficientDiskSpaceException(100 * 1024 * 1024, 1024, $targetDir);
            }
        };
        $base = $this->makeResolver(canExecuteComposer: true);
        $env = (new \ReflectionProperty($base, 'environmentDetector'))->getValue($base);
        $resolver = new VendorResolver(environmentDetector: $env, integrityChecker: $checker, bundleInstaller: $installer);

        try {
            $resolver->install($this->makeContext(), fn () => throw new \RuntimeException('composer failed'));
            $this->fail('번들 전환이 공간 부족으로 실패해야 한다');
        } catch (InsufficientDiskSpaceException $e) {
            $this->assertStringContainsString('storage:prune-leftovers', $e->getMessage());
        }
    }
}
