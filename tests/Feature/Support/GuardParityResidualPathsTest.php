<?php

namespace Tests\Feature\Support;

use App\Contracts\Repositories\LayoutExtensionRepositoryInterface;
use App\Contracts\Repositories\LayoutRepositoryInterface;
use App\Enums\LayoutSourceType;
use App\Enums\SitemapGenerationMode;
use App\Extension\Helpers\ExtensionOperationLock;
use App\Extension\Layout\LayoutRowSynchronizer;
use App\Jobs\GenerateSitemapJob;
use App\Models\LayoutExtension;
use App\Models\Template;
use App\Models\TemplateLayout;
use App\Seo\SitemapManager;
use App\Seo\SitemapProgress;
use App\Services\Extension\CascadeInstallOrchestrator;
use App\Services\LayoutFileService;
use App\Services\LayoutService;
use App\Services\PasswordExpiryService;
use App\Services\SettingsService;
use App\Support\ConfigCacheHelper;
use App\Support\FatalSafeLockRegistry;
use App\Support\RouteCacheHelper;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 가드 비대칭 결함군의 잔여 형제 경로 회귀 테스트
 *
 * 1회차 수정이 형제 경로로 가드를 옮겼지만 같은 모양의 경로 다섯이 남아 있었다: 의존 확장 연쇄 설치와 설정 단건
 * 저장의 굽기 반복(G4), 자식 레이아웃 조회와 원본 본문 없는 조각 조회의 본문 전량 적재(G2), 큐 없이 요청 안에서 도는
 * 사이트맵 생성의 중복 방지 잠금(G5).
 */
class GuardParityResidualPathsTest extends TestCase
{
    use RefreshDatabase;

    /** 청크 경계를 두 번 넘는 행 수 */
    private const ROWS = 60;

    /** @var array<int, string> 기록한 SQL */
    private array $queries = [];

    /**
     * 추적 상태를 비웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        FatalSafeLockRegistry::reset();

        parent::tearDown();
    }

    /**
     * 이후 실행되는 SQL 을 기록하기 시작합니다.
     *
     * @return void 반환값 없음
     */
    private function listenQueries(): void
    {
        $this->queries = [];
        DB::listen(function (QueryExecuted $query): void {
            $this->queries[] = $query->sql;
        });
    }

    /**
     * 주어진 테이블을 읽은 질의만 고릅니다.
     *
     * @param  string  $table  테이블 이름 (접두사 제외)
     * @return array<int, string> 질의
     */
    private function selectsFrom(string $table): array
    {
        return array_values(array_filter(
            $this->queries,
            static fn (string $sql): bool => (bool) preg_match('/^select .*from [`"]?\w*'.$table.'[`"]?(\s|$)/i', $sql)
        ));
    }

    /**
     * 한 부모를 본문으로 상속하는 자식 레이아웃을 만듭니다.
     *
     * @return Template 템플릿
     */
    private function seedInheritingLayouts(): Template
    {
        $template = Template::factory()->create(['status' => 'active']);
        TemplateLayout::factory()->create(['template_id' => $template->id, 'name' => 'shared_base']);

        for ($i = 0; $i < self::ROWS; $i++) {
            // 템플릿 자기 레이아웃처럼 칸은 비우고 본문으로만 상속을 선언한다
            TemplateLayout::factory()->create([
                'template_id' => $template->id,
                'name' => "child_{$i}",
                'content' => ['version' => '1.0.0', 'layout_name' => "child_{$i}", 'extends' => 'shared_base', 'components' => []],
                'original_content' => json_encode(['extends' => 'shared_base']),
            ]);
        }

        return $template;
    }

    /**
     * 의존 확장 연쇄 설치는 확장마다 잠금을 잡았다 놓아도 캐시마다 한 번만 굽는다.
     *
     * @scenario case=cascade_install_bakes_once_each
     *
     * @effects bootstrap_cache_bakes_coalesced_per_operation
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function cascade_install_scope_bakes_each_cache_once_across_several_extension_operations(): void
    {
        Artisan::spy();

        $result = CascadeInstallOrchestrator::coalesceCacheRebuilds(function (): string {
            // 의존 확장 둘 + 본체 — 각자 작업 잠금을 잡고, 놓을 때 굽기를 요청하던 형태
            foreach (['acme-dep-a', 'acme-dep-b', 'acme-main'] as $identifier) {
                $lock = ExtensionOperationLock::acquire('module', $identifier, 'install');
                RouteCacheHelper::rebuild();
                ConfigCacheHelper::rebuild();
                $lock->release();
            }

            Artisan::shouldNotHaveReceived('call', ['route:clear']);
            Artisan::shouldNotHaveReceived('call', ['config:clear']);

            return 'done';
        });

        $this->assertSame('done', $result, '감싼 작업의 반환값이 그대로 나와야 한다.');
        Artisan::shouldHaveReceived('call')->with('route:clear')->once();
        Artisan::shouldHaveReceived('call')->with('config:clear')->once();
    }

    /**
     * 연쇄 설치를 받는 설치 진입점은 전부 굽기 합치기로 감싸져 있다.
     *
     * @scenario case=cascade_install_entrypoints_all_wrapped
     *
     * @effects bootstrap_cache_bakes_coalesced_per_operation
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function every_controller_that_runs_a_cascade_install_wraps_it_in_the_coalescing_scope(): void
    {
        $entrypoints = [];
        foreach (File::allFiles(app_path('Http/Controllers')) as $file) {
            $source = $file->getContents();
            if (preg_match('/\$this->installSelectedDependencies\(/', $source)) {
                $entrypoints[$file->getRelativePathname()] = $source;
            }
        }

        $this->assertGreaterThanOrEqual(3, count($entrypoints), '연쇄 설치 진입점(모듈·플러그인·템플릿 설치)을 찾지 못했다 — 모집단이 비면 이 시험은 아무것도 재지 않는다.');

        foreach ($entrypoints as $path => $source) {
            $this->assertMatchesRegularExpression(
                '/withCoalescedCacheRebuilds\(function \(\)[^{]*\{\s*\$this->installSelectedDependencies\(/',
                $source,
                "{$path}: 연쇄 설치가 굽기 합치기 밖에서 돈다 — 의존 확장마다 캐시를 다시 굽는다."
            );
        }
    }

    /**
     * 명령줄에서 연쇄 설치(`--with-dependencies`)를 받는 설치 명령도 전부 굽기 합치기로 감싸져 있다.
     *
     * 화면 진입점만 훑던 위 시험의 모집단 밖이었다 — 관리자 화면과 같은 서비스로 의존 확장을 설치하는데 감싸지 않아
     * 의존 확장마다 캐시를 다시 구웠다. 모집단은 의존 확장 설치를 부르는 명령 파일 전량이다.
     *
     * @scenario case=cascade_install_cli_entrypoints_all_wrapped
     *
     * @effects bootstrap_cache_bakes_coalesced_per_operation
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function every_command_that_runs_a_cascade_install_wraps_it_in_the_coalescing_scope(): void
    {
        $entrypoints = [];
        foreach (File::allFiles(app_path('Console/Commands')) as $file) {
            $source = $file->getContents();
            if (preg_match('/\$this->runCascadeDependencies\(/', $source)) {
                $entrypoints[$file->getRelativePathname()] = $source;
            }
        }

        $this->assertGreaterThanOrEqual(3, count($entrypoints), '명령줄 연쇄 설치 진입점(모듈·플러그인·템플릿 설치)을 찾지 못했다 — 모집단이 비면 이 시험은 아무것도 재지 않는다.');

        foreach ($entrypoints as $path => $source) {
            $this->assertMatchesRegularExpression(
                '/withCoalescedCacheRebuilds\(function \([^)]*\)[^{]*\{(?:\s*\/\/[^\n]*)*\s*if \(! \$this->runCascadeDependencies\(/',
                $source,
                "{$path}: 명령줄 연쇄 설치가 굽기 합치기 밖에서 돈다 — 의존 확장마다 캐시를 다시 굽는다."
            );
        }

        $trait = (string) file_get_contents(app_path('Console/Commands/Concerns/RunsCascadeInstall.php'));
        $this->assertMatchesRegularExpression(
            '/function withCoalescedCacheRebuilds\(callable \$work\): mixed\s*\{\s*return CascadeInstallOrchestrator::coalesceCacheRebuilds\(\$work\);/',
            $trait,
            '명령줄 감싸기가 화면과 같은 합치기 장치를 쓰지 않는다.'
        );
    }

    /**
     * 저장 뒤 훅이 다른 키를 이어 저장해도 설정 단건 저장은 config 캐시를 한 번만 굽는다.
     *
     * @scenario case=single_setting_save_with_chained_save_bakes_once
     *
     * @effects bootstrap_cache_bakes_coalesced_per_operation
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function single_setting_save_bakes_once_even_when_an_after_hook_saves_another_key(): void
    {
        $settings = app(SettingsService::class);
        $settings->setSetting('security.password_expiry_enabled', false);

        Artisan::spy();

        $this->assertTrue($settings->setSetting('security.password_expiry_enabled', true));

        // 이어 저장이 실제로 일어났는지 — 일어나지 않았다면 아래 횟수 단언은 아무것도 재지 않는다
        $this->assertNotEmpty($settings->getSetting(PasswordExpiryService::STARTED_AT_KEY), '만료 켜기가 시작일을 이어 저장하지 않았다 — 관찰 대상 경로가 실행되지 않았다.');
        Artisan::shouldHaveReceived('call')->with('config:clear')->once();
    }

    /**
     * 자식 레이아웃 이름 조회는 이름만 돌려주고 원본 본문을 읽지 않는다.
     *
     * @scenario case=child_layout_names_carry_no_body
     *
     * @effects layout_queries_omit_body_when_unused
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function child_layout_name_lookup_returns_names_only_and_matches_the_model_lookup(): void
    {
        $template = $this->seedInheritingLayouts();
        $repository = app(LayoutRepositoryInterface::class);

        $expected = $repository->getChildrenByExtends($template->id, 'shared_base')->pluck('name')->all();

        $this->listenQueries();
        $names = $repository->getChildNamesByExtends($template->id, 'shared_base');

        $this->assertCount(self::ROWS, $names);
        $this->assertSame($expected, $names, '이름 전용 조회가 모델 조회와 다른 자식을 돌려줬다.');
        $this->assertContainsOnly('string', $names);

        $reads = $this->selectsFrom('template_layouts');
        $this->assertNotEmpty($reads, '레이아웃을 읽는 질의가 없다 — 관찰 대상이 실행되지 않았다.');
        foreach ($reads as $sql) {
            $this->assertDoesNotMatchRegularExpression('/select\s+\*|original_content/i', $sql, "이름만 필요한 조회가 원본 본문까지 읽었다:\n{$sql}");
        }
    }

    /**
     * 공통 바탕 레이아웃의 캐시 무효화와 참조 검사는 자식 행을 통째로 읽지 않는다.
     *
     * @scenario case=dependent_cache_clear_and_references_hold_no_child_bodies
     *
     * @effects layout_queries_omit_body_when_unused
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function dependent_cache_clear_and_reference_search_never_load_whole_child_rows(): void
    {
        $template = $this->seedInheritingLayouts();

        $this->listenQueries();
        app(LayoutService::class)->clearDependentLayoutsCache($template->id, 'shared_base');
        $references = app(LayoutFileService::class)->findReferences($template->id, 'shared_base');

        $extendsReferences = array_values(array_filter($references, static fn (array $reference): bool => $reference['kind'] === 'extends'));
        $this->assertCount(self::ROWS, $extendsReferences, '참조 검사가 자식 전부를 찾지 못했다.');

        $childLookups = array_values(array_filter(
            $this->selectsFrom('template_layouts'),
            static fn (string $sql): bool => (bool) preg_match('/[`"]extends[`"] = \?/i', $sql)
        ));
        $this->assertNotEmpty($childLookups, '자식 레이아웃을 찾는 질의가 없다 — 관찰 대상이 실행되지 않았다.');
        foreach ($childLookups as $sql) {
            $this->assertDoesNotMatchRegularExpression('/select\s+\*|original_content/i', $sql, "자식을 찾는 질의가 행 전체(원본 본문 포함)를 읽었다:\n{$sql}");
        }
    }

    /**
     * 꺼 둔 확장 업데이트의 원본 본문 채우기는 조각 본문을 청크로 읽는다.
     *
     * @scenario case=fragment_base_stash_chunked
     *
     * @effects layout_body_reads_are_chunked
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function inactive_update_base_stash_reads_fragment_bodies_in_chunks(): void
    {
        $template = Template::factory()->create(['status' => 'active']);
        LayoutExtension::factory()->count(self::ROWS)->extensionPoint()->fromModule('acme-stash')->create([
            'template_id' => $template->id,
            'original_content' => null,
        ]);

        $repository = app(LayoutExtensionRepositoryInterface::class);
        $sourceType = LayoutSourceType::Module;
        $expected = $repository->getWithoutOriginalContentBySource($sourceType, 'acme-stash')->pluck('id')->sort()->values()->all();
        $this->assertCount(self::ROWS, $expected);
        $this->assertSame($expected, $repository->streamWithoutOriginalContentBySource($sourceType, 'acme-stash')->pluck('id')->all(), '흘려 읽기가 전량 조회와 다른 행을 돌려줬다.');

        $this->listenQueries();
        // 백업 폴더가 없으면 채울 기준이 없어 0건 — 여기서 보는 것은 조각 행을 어떻게 읽는가다
        app(LayoutRowSynchronizer::class)->stashBaseForInactiveUpdate(storage_path('framework/testing/no-such-backup-'.uniqid()), 'modules', 'acme-stash');

        $bodies = array_values(array_filter(
            $this->selectsFrom('template_layout_extensions'),
            static fn (string $sql): bool => (bool) preg_match('/select \*/i', $sql)
        ));
        $this->assertNotEmpty($bodies, '조각 본문을 읽는 질의가 없다 — 관찰 대상이 실행되지 않았다.');
        foreach ($bodies as $sql) {
            $this->assertMatchesRegularExpression('/ in \(/i', $sql, '조각 본문을 키 목록 없이 전량으로 읽었다 — '.self::ROWS."행이 한 번에 올라온다:\n{$sql}");
        }
    }

    /**
     * 큐 없이 요청 안에서 돌던 사이트맵 생성이 치명 종료하면 중복 방지 잠금이 풀린다.
     *
     * @scenario case=sync_sitemap_job_fatal_releases_unique_lock
     *
     * @effects fatal_death_does_not_leave_operation_lock
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function sitemap_job_running_inside_the_request_releases_its_unique_lock_on_fatal_death(): void
    {
        $job = new GenerateSitemapJob(SitemapGenerationMode::Full);
        $uniqueLock = new UniqueLock(app(CacheRepository::class));
        $key = UniqueLock::getKey($job);

        $this->assertTrue($uniqueLock->acquire($job), '준비: 관리자 재생성이 잡는 중복 방지 잠금을 잡지 못했다.');

        $trackedDuringRun = null;
        $this->mock(SitemapManager::class, function ($mock) use (&$trackedDuringRun): void {
            $mock->shouldReceive('regenerate')->once()->andReturnUsing(function () use (&$trackedDuringRun): array {
                $trackedDuringRun = FatalSafeLockRegistry::tracked();
                // 생성 도중 메모리 고갈로 죽은 프로세스의 종료 함수가 하는 일
                FatalSafeLockRegistry::handleFatalShutdown(['type' => E_ERROR, 'message' => 'Allowed memory size exhausted']);

                return ['success' => true, 'data' => []];
            });
        });

        app(Dispatcher::class)->dispatchSync($job);

        $this->assertIsArray($trackedDuringRun);
        $this->assertArrayHasKey($key, $trackedDuringRun, '요청 안에서 도는 사이트맵 생성이 중복 방지 잠금을 종료 함수에 맡기지 않았다.');
        $this->assertTrue(
            $uniqueLock->acquire(new GenerateSitemapJob(SitemapGenerationMode::Full)),
            '치명 종료 뒤에도 중복 방지 잠금이 남았다 — 관리자 재생성이 유지 시간(약 2시간) 내내 409 로 막힌다.'
        );
        $this->assertArrayNotHasKey($key, FatalSafeLockRegistry::tracked(), '정상 종료 뒤에도 추적이 남았다.');
    }

    /**
     * 요청 안에서 돌던 사이트맵 생성이 치명 종료하면 진행 상태도 「실패」로 끝난다.
     *
     * 잠금만 풀고 진행 상태를 「대기 중」으로 남기면, 화면은 그 상태를 보고 [지금 생성] 을 「생성 중…」으로 잠가
     * 둔다 — 잠금은 풀렸는데 운영자는 진행 상태가 만료될 때까지(1시간) 화면에서 다시 시작할 수 없다.
     *
     * @scenario case=sync_sitemap_job_fatal_marks_progress_failed
     *
     * @effects fatal_death_does_not_leave_sitemap_progress_in_flight
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function sitemap_job_running_inside_the_request_marks_its_progress_failed_on_fatal_death(): void
    {
        $job = new GenerateSitemapJob(SitemapGenerationMode::Full);
        $progress = app(SitemapProgress::class);

        $this->assertTrue((new UniqueLock(app(CacheRepository::class)))->acquire($job));
        // 관리자 재생성이 발행 전에 남기는 상태
        $progress->start(SitemapGenerationMode::Full->value);

        $statusAfterFatal = null;
        $this->mock(SitemapManager::class, function ($mock) use (&$statusAfterFatal, $progress): void {
            $mock->shouldReceive('regenerate')->once()->andReturnUsing(function () use (&$statusAfterFatal, $progress): array {
                FatalSafeLockRegistry::handleFatalShutdown(['type' => E_ERROR, 'message' => 'Allowed memory size exhausted']);
                $statusAfterFatal = $progress->get();

                return ['success' => true, 'data' => []];
            });
        });

        app(Dispatcher::class)->dispatchSync($job);

        $this->assertSame('failed', $statusAfterFatal['status'] ?? null,
            '치명 종료 뒤 진행 상태가 진행 중으로 남았다 — 화면의 [지금 생성] 이 「생성 중…」으로 잠긴다.');
        $this->assertNotNull($statusAfterFatal['finished_at'] ?? null);
    }

    /**
     * 치명 종료가 아니면 진행 상태를 건드리지 않는다 — 정상 종료·예외는 잡 자신이 상태를 끝낸다.
     *
     * @scenario case=sync_sitemap_job_normal_end_keeps_progress
     *
     * @effects fatal_death_does_not_leave_sitemap_progress_in_flight
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function sitemap_job_that_ends_normally_leaves_its_progress_untouched(): void
    {
        $job = new GenerateSitemapJob(SitemapGenerationMode::Full);
        $progress = app(SitemapProgress::class);

        $this->assertTrue((new UniqueLock(app(CacheRepository::class)))->acquire($job));
        $progress->start(SitemapGenerationMode::Full->value);

        $this->mock(SitemapManager::class, function ($mock): void {
            $mock->shouldReceive('regenerate')->once()->andReturn(['success' => true, 'data' => []]);
        });

        app(Dispatcher::class)->dispatchSync($job);
        // 요청이 정상으로 끝난 뒤의 종료 함수 — 마지막 오류가 치명이 아니다
        FatalSafeLockRegistry::handleFatalShutdown(['type' => E_WARNING, 'message' => 'x']);

        $this->assertSame('queued', $progress->get()['status'] ?? null);
    }

    /**
     * 큐 워커에서 도는 사이트맵 생성의 잠금은 묶지 않는다 — 재시도 기간 내내 중복 발행을 막는 것이 설계다.
     *
     * @scenario case=queued_sitemap_job_keeps_unique_lock_for_retries
     *
     * @effects fatal_death_does_not_leave_operation_lock
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function sitemap_job_on_a_queue_worker_keeps_its_unique_lock_for_the_retry_window(): void
    {
        $job = new GenerateSitemapJob(SitemapGenerationMode::Full);
        $uniqueLock = new UniqueLock(app(CacheRepository::class));

        $this->assertTrue($uniqueLock->acquire($job));

        $manager = $this->mock(SitemapManager::class, function ($mock): void {
            $mock->shouldReceive('regenerate')->once()->andReturnUsing(function (): array {
                FatalSafeLockRegistry::handleFatalShutdown(['type' => E_ERROR, 'message' => 'Allowed memory size exhausted']);

                return ['success' => true, 'data' => []];
            });
        });

        // 큐 워커가 부르는 형태 — 동기 실행 표지(SyncJob)가 없다
        $job->handle($manager);

        $this->assertFalse(
            $uniqueLock->acquire(new GenerateSitemapJob(SitemapGenerationMode::Full)),
            '큐 워커의 치명 종료가 중복 방지 잠금을 풀었다 — 재시도 중인 잡과 새 잡이 겹쳐 돈다.'
        );
    }

    /**
     * 소유자를 모르는 추적은 이미 소유자와 함께 추적 중인 잠금을 덮어쓰지 않는다.
     *
     * @scenario case=unowned_tracking_never_overrides_owned
     *
     * @effects fatal_death_does_not_leave_operation_lock
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function unowned_tracking_does_not_replace_an_owner_checked_entry(): void
    {
        FatalSafeLockRegistry::track('acme-owned-lock', 'owner-token');

        $this->assertFalse(FatalSafeLockRegistry::trackUnowned('acme-owned-lock'));
        $this->assertSame('owner-token', FatalSafeLockRegistry::tracked()['acme-owned-lock']);

        $this->assertTrue(FatalSafeLockRegistry::trackUnowned('acme-unowned-lock'));
        $this->assertArrayHasKey('acme-unowned-lock', FatalSafeLockRegistry::tracked());
    }
}
