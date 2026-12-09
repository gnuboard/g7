<?php

namespace Tests\Feature\Support;

use App\Console\Commands\Extension\ComposerInstallAllCommand;
use App\Console\Commands\Extension\ResetExtensionFilesFromBundledCommand;
use App\Console\Commands\Module\ComposerInstallModuleCommand;
use App\Console\Commands\Plugin\ComposerInstallPluginCommand;
use App\Contracts\Repositories\LayoutExtensionRepositoryInterface;
use App\Enums\LayoutExtensionType;
use App\Enums\LayoutSourceType;
use App\Extension\ExtensionManager;
use App\Extension\Helpers\ExtensionBackupHelper;
use App\Extension\Helpers\ExtensionOperationLock;
use App\Extension\Helpers\ExtensionPendingHelper;
use App\Extension\ModuleManager;
use App\Extension\PluginManager;
use App\Models\LayoutExtension;
use App\Models\Template;
use App\Services\Extension\ExtensionFileSyncService;
use App\Services\LayoutExtensionService;
use App\Support\ConfigCacheHelper;
use App\Support\RouteCacheHelper;
use Illuminate\Console\Command;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Application as SymfonyApplication;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * 가드 비대칭 결함군의 남은 형제 경로 회귀 테스트
 *
 * 앞 회차들이 모집단을 「연쇄 설치」 키워드와 「`$this->` 자기 호출 재귀」로 잡아 같은 모양의 경로가 남았다:
 * 한 프로세스에서 확장 작업 여럿을 도는 세 진입점의 굽기 반복(G4), 디렉터리 복사 재귀 두 곳의 링크 순환(G3),
 * 다른 템플릿 적용 판정의 본문 적재(G2).
 */
class GuardParityRemainingEntrypointsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, string> 기록한 SQL */
    private array $queries = [];

    /** @var array<int, string> 시험이 만든 링크(정리 때 먼저 떼어 낸다) */
    private array $links = [];

    /** @var string|null 시험 작업 폴더 */
    private ?string $workDir = null;

    /**
     * 만든 링크와 작업 폴더를 지웁니다 — 링크를 먼저 떼지 않으면 폴더 삭제가 링크를 따라 순환한다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        foreach (array_reverse($this->links) as $link) {
            if (PHP_OS_FAMILY === 'Windows') {
                @rmdir($link);
            } else {
                @unlink($link);
            }
        }
        if ($this->workDir !== null) {
            File::deleteDirectory($this->workDir);
        }

        parent::tearDown();
    }

    /**
     * 「확장 파일 맞추기」 명령은 여러 확장을 맞춰도 라우트·설정 캐시를 각각 한 번만 굽는다.
     *
     * @scenario case=reset_files_command_bakes_once_each
     *
     * @effects bootstrap_cache_bakes_coalesced_per_operation
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function reset_files_command_bakes_each_cache_once_across_several_extensions(): void
    {
        $rows = [];
        foreach (['acme-sync-a', 'acme-sync-b', 'acme-sync-c'] as $identifier) {
            $rows[] = ['type' => 'module', 'identifier' => $identifier, 'status' => 'differs'];
        }

        $this->mock(ExtensionFileSyncService::class, function ($mock) use ($rows): void {
            $mock->shouldReceive('plan')->once()->andReturn($rows);
            // 실제 sync() 의 굽기 모양 — 확장마다 작업 잠금을 잡고 라우트·설정 캐시를 굽고 놓는다
            $mock->shouldReceive('sync')->times(3)->andReturnUsing(function (string $type, string $identifier): array {
                $lock = ExtensionOperationLock::acquire($type, $identifier, 'update');
                try {
                    ConfigCacheHelper::rebuild();
                    RouteCacheHelper::rebuild();
                } finally {
                    $lock->release();
                }

                return ['migrated' => false, 'layout_bases_filled' => 0];
            });
        });

        $command = $this->console([ResetExtensionFilesFromBundledCommand::class])[0];

        Artisan::spy();

        $this->assertSame(0, $command->run(new ArrayInput(['--json' => true]), new BufferedOutput));

        Artisan::shouldHaveReceived('call')->with('route:clear')->once();
        Artisan::shouldHaveReceived('call')->with('config:clear')->once();
    }

    /**
     * 「확장 composer 일괄 설치」 명령은 모듈·플러그인 두 하위 명령을 돌아도 설정 캐시를 한 번만 굽는다.
     *
     * @scenario case=composer_install_all_bakes_config_once
     *
     * @effects bootstrap_cache_bakes_coalesced_per_operation
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function composer_install_all_bakes_config_once_across_module_and_plugin_installs(): void
    {
        $this->mock(ModuleManager::class, function ($mock): void {
            $mock->shouldReceive('loadModules')->andReturnNull();
            $mock->shouldReceive('getAllModules')->andReturn(['acme-composer-mod' => []]);
        });
        $this->mock(PluginManager::class, function ($mock): void {
            $mock->shouldReceive('loadPlugins')->andReturnNull();
            $mock->shouldReceive('getAllPlugins')->andReturn(['acme-composer-plg' => []]);
        });
        $updates = 0;
        $this->mock(ExtensionManager::class, function ($mock) use (&$updates): void {
            $mock->shouldReceive('detectDuplicatePackages')->andReturn([]);
            $mock->shouldReceive('hasComposerDependencies')->andReturnFalse();
            // 실제 오토로드 갱신의 굽기 모양 — 갱신마다 설정 캐시를 다시 만든다
            $mock->shouldReceive('updateComposerAutoload')->andReturnUsing(function () use (&$updates): void {
                $updates++;
                ConfigCacheHelper::rebuild();
            });
        });

        [$command] = $this->console([ComposerInstallAllCommand::class, ComposerInstallModuleCommand::class, ComposerInstallPluginCommand::class]);

        Artisan::spy();

        $this->assertSame(0, $command->run(new ArrayInput([]), new BufferedOutput));

        // 두 하위 명령이 실제로 오토로드를 갱신했는지 — 갱신이 없었다면 아래 횟수 단언은 아무것도 재지 않는다
        $this->assertSame(2, $updates, '모듈·플러그인 하위 명령이 각자 오토로드를 갱신하지 않았다 — 관찰 대상 경로가 실행되지 않았다.');
        Artisan::shouldHaveReceived('call')->with('config:clear')->once();
    }

    /**
     * 부팅 중 비호환 확장 자동 비활성화는 종류·재시도 전체가 한 굽기 범위 안에서 돈다.
     *
     * 모집단은 코어 서비스 제공자가 부르는 자동 비활성화·재시도 호출 전량이다 — 하나라도 범위 밖이면 그 종류의
     * 처리가 따로 굽는다.
     *
     * @scenario case=boot_auto_deactivation_bakes_once_each
     *
     * @effects bootstrap_cache_bakes_coalesced_per_operation
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function boot_auto_deactivation_runs_every_kind_and_the_retry_inside_one_bake_scope(): void
    {
        $source = (string) file_get_contents(app_path('Providers/CoreServiceProvider.php'));

        preg_match_all('/\$this->(validateAndDeactivateIncompatible\w+|retryBlockedIncompatibleExtensions)\(/', $source, $calls, PREG_OFFSET_CAPTURE);
        $this->assertGreaterThanOrEqual(4, count($calls[0]), '자동 비활성화 호출(모듈·플러그인·템플릿·재시도)을 찾지 못했다 — 모집단이 비면 이 시험은 아무것도 재지 않는다.');

        $this->assertMatchesRegularExpression(
            '/ConfigCacheHelper::beginDeferral\(\);\s*RouteCacheHelper::beginDeferral\(\);\s*try \{/',
            $source,
            '부팅 구간을 여는 굽기 범위가 없다 — 종류마다 따로 굽는다.'
        );
        $this->assertMatchesRegularExpression(
            '/\} finally \{\s*RouteCacheHelper::endDeferral\(\);\s*ConfigCacheHelper::endDeferral\(\);\s*\}/',
            $source,
            '부팅 구간의 굽기 범위가 finally 로 닫히지 않는다 — 예외 뒤 이 요청의 굽기가 끝까지 미뤄진다.'
        );

        $open = strpos($source, 'RouteCacheHelper::beginDeferral();');
        $close = strpos($source, 'RouteCacheHelper::endDeferral();');
        foreach ($calls[0] as [$call, $offset]) {
            // 정의(`function …(`)는 호출이 아니다 — `$this->` 로 시작하는 것만 잡았으므로 전부 호출이다
            $this->assertTrue(
                $offset > $open && $offset < $close,
                "{$call} 가 부팅 굽기 범위 밖에 있다 — 그 종류의 자동 비활성화가 따로 굽는다."
            );
        }
    }

    /**
     * 백업·활성 폴더 복사는 지나온 폴더로 되돌아가는 링크를 따라가지 않고, 보통의 링크는 종전처럼 내용을 복사한다.
     *
     * @scenario case=extension_copy_skips_link_back_to_ancestor
     *
     * @effects extension_copy_stops_at_link_cycles
     *
     * @param  class-string  $helper  복사 헬퍼
     * @return void 반환값 없음
     */
    #[Test]
    #[DataProvider('copyHelpers')]
    public function directory_copy_skips_a_link_back_to_an_ancestor_and_keeps_ordinary_link_contents(string $helper): void
    {
        $this->workDir = storage_path('framework/testing/link-cycle-'.bin2hex(random_bytes(4)));
        $source = $this->workDir.DIRECTORY_SEPARATOR.'src';
        $outside = $this->workDir.DIRECTORY_SEPARATOR.'outside';
        File::ensureDirectoryExists($source.DIRECTORY_SEPARATOR.'custom');
        File::ensureDirectoryExists($source.DIRECTORY_SEPARATOR.'vendor');
        File::ensureDirectoryExists($outside);
        File::put($source.DIRECTORY_SEPARATOR.'custom'.DIRECTORY_SEPARATOR.'keep.txt', 'keep');
        File::put($outside.DIRECTORY_SEPARATOR.'package.txt', 'package');

        // custom/loop → src (지나온 폴더로 되돌아가는 링크) · vendor/linked → outside (보통의 링크 패키지)
        $this->makeDirectoryLink($source, $source.DIRECTORY_SEPARATOR.'custom'.DIRECTORY_SEPARATOR.'loop');
        $this->makeDirectoryLink($outside, $source.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'linked');

        $dest = $this->workDir.DIRECTORY_SEPARATOR.'dest';
        $copy = new \ReflectionMethod($helper, 'copyDirectoryWithProgress');
        $copy->invoke(null, $source, $dest, $source, null);

        $this->assertFileExists($dest.DIRECTORY_SEPARATOR.'custom'.DIRECTORY_SEPARATOR.'keep.txt', '보통의 파일이 복사되지 않았다.');
        $this->assertDirectoryDoesNotExist(
            $dest.DIRECTORY_SEPARATOR.'custom'.DIRECTORY_SEPARATOR.'loop',
            '지나온 폴더로 되돌아가는 링크를 따라 복사했다 — 같은 트리를 링크 해석 한도까지 거듭 복사한다.'
        );
        $this->assertFileExists(
            $dest.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'linked'.DIRECTORY_SEPARATOR.'package.txt',
            '보통의 링크 패키지 내용을 복사하지 않았다 — 종전 동작(링크를 실체화해 복사)이 바뀌었다.'
        );
    }

    /**
     * 링크 순환 가드를 갖춰야 하는 복사 헬퍼.
     *
     * @return array<string, array{0: class-string}> 헬퍼
     */
    public static function copyHelpers(): array
    {
        return [
            'update backup' => [ExtensionBackupHelper::class],
            'active folder copy' => [ExtensionPendingHelper::class],
        ];
    }

    /**
     * 다른 템플릿 적용 판정은 형제 조각 행의 템플릿 번호만 읽는다.
     *
     * @scenario case=cross_template_check_reads_template_ids_only
     *
     * @effects layout_queries_omit_body_when_unused
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function cross_template_applicability_reads_sibling_template_ids_without_bodies(): void
    {
        $first = Template::factory()->create(['status' => 'active']);
        $second = Template::factory()->create(['status' => 'active']);
        $attributes = [
            'extension_type' => LayoutExtensionType::ExtensionPoint,
            'target_name' => 'acme_cross_point',
            'source_type' => LayoutSourceType::Module,
            'source_identifier' => 'acme-cross',
        ];
        LayoutExtension::factory()->create($attributes + ['template_id' => $first->id]);
        LayoutExtension::factory()->create($attributes + ['template_id' => $second->id]);

        $this->assertSame(
            [$first->id, $second->id],
            app(LayoutExtensionRepositoryInterface::class)->getTemplateIdsByAttributesAcrossTemplates($attributes),
            '템플릿 번호 조회가 형제 행의 템플릿을 그대로 돌려주지 않는다.'
        );

        $this->queries = [];
        DB::listen(function (QueryExecuted $query): void {
            $this->queries[] = $query->sql;
        });

        $check = new \ReflectionMethod(LayoutExtensionService::class, 'isApplicableInAnyOtherTemplate');
        $check->invoke(app(LayoutExtensionService::class), ['type' => 'Div'], LayoutExtensionType::ExtensionPoint, 'acme_cross_point', LayoutSourceType::Module, 'acme-cross', $first->id);

        $siblingReads = array_values(array_filter(
            $this->queries,
            static fn (string $sql): bool => (bool) preg_match('/^select .*from [`"]?\w*template_layout_extensions[`"]?(\s|$)/i', $sql)
        ));
        $this->assertNotEmpty($siblingReads, '형제 조각 조회가 일어나지 않았다 — 관찰 대상 경로가 실행되지 않았다.');
        foreach ($siblingReads as $sql) {
            $this->assertDoesNotMatchRegularExpression('/select \*|content/i', $sql, "다른 템플릿 적용 판정이 조각 본문을 읽는다: {$sql}");
        }
    }

    /**
     * 명령을 콘솔 커널을 거치지 않고 실행할 수 있게 만듭니다 — 시험 환경의 굽기는 `route:clear`·`config:clear` 호출로
     * 드러나는데, Artisan 파사드를 감시 대역으로 바꾸면 커널을 거친 명령 실행까지 대역이 삼킨다.
     *
     * 하위 명령을 부르는 명령(`$this->call()`)을 위해 같은 콘솔 앱에 함께 올린다.
     *
     * @param  array<int, class-string<Command>>  $classes  올릴 명령 클래스 (첫 번째가 실행 대상)
     * @return array<int, Command> 만든 명령
     */
    private function console(array $classes): array
    {
        $application = new SymfonyApplication;
        $commands = [];
        foreach ($classes as $class) {
            $command = app($class);
            $command->setLaravel(app());
            $application->add($command);
            $commands[] = $command;
        }

        return $commands;
    }

    /**
     * 디렉터리 링크를 만듭니다 — Windows 는 권한 없이 만들 수 있는 정션, 그 밖은 심볼릭 링크.
     *
     * @param  string  $target  가리킬 폴더
     * @param  string  $link  링크 경로
     * @return void 반환값 없음
     */
    private function makeDirectoryLink(string $target, string $link): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            exec('cmd /c mklink /J '.escapeshellarg($link).' '.escapeshellarg($target), $output, $code);
            $made = $code === 0;
        } else {
            $made = @symlink($target, $link);
        }

        $this->assertTrue($made, "디렉터리 링크를 만들지 못했다({$link}) — 이 시험의 전제가 성립하지 않는다.");

        $this->links[] = $link;
    }
}
