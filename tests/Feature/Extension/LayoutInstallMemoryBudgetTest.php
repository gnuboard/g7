<?php

namespace Tests\Feature\Extension;

use App\Exceptions\LayoutMemoryBudgetException;
use App\Execution\InProcessCommandRunner;
use App\Extension\Helpers\LayoutFragmentSourceHelper;
use App\Extension\Layout\LayoutCompileScope;
use App\Extension\Traits\ValidatesLayoutFiles;
use App\Support\LayoutCompileBudget;
use App\Support\MemoryLimit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Concerns\BuildsLayoutSyncScenario;
use Tests\Support\Concerns\GrantsExtensionAdminToken;
use Tests\TestCase;

/**
 * 레이아웃 등록 경로의 메모리 한도 확보 (7.2.3 ①).
 *
 * 7.2.2 는 부팅 캐시 굽기 직전에만 한도를 512MB 로 올렸고, 그보다 무거운 레이아웃 등록은 올리지 않았다 — CLI 한도 256MB 인
 * 공유호스팅에서 운영자가 `-d memory_limit=` 를 손으로 붙여야 설치가 됐다. CLI·관리자 화면·웹 인스톨러(in-process 실행기)가 모두
 * 지나는 한 지점에서 컴파일 전에 한도를 올리는지, 못 올렸고 여유도 모자라면 치명 종료가 아니라 사유가 담긴 오류로 멈추는지 잠근다.
 *
 * 수정 전: 세 경로 모두 한도가 그대로(256M 등)라 red, 여유 부족 갈래는 예외 클래스가 없어 red.
 */
class LayoutInstallMemoryBudgetTest extends TestCase
{
    use BuildsLayoutSyncScenario;
    use DatabaseTransactions;
    use GrantsExtensionAdminToken;

    /** 시험 시작 때의 한도 — 끝나면 되돌린다 */
    private string $originalLimit;

    /** 임시 레이아웃 디렉터리 */
    private ?string $tmp = null;

    /**
     * 한도를 기억하고 정적 상태를 비웁니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->originalLimit = (string) ini_get('memory_limit');
        $this->resetStatics();
    }

    /**
     * 한도·정적 상태·픽스처를 되돌립니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->resetStatics();
        ini_set('memory_limit', $this->originalLimit);
        $this->cleanupLayoutMergeFixtures();

        if ($this->tmp !== null) {
            File::deleteDirectory($this->tmp);
        }

        parent::tearDown();
    }

    /**
     * CLI 레이아웃 갱신이 컴파일 전에 한도를 512M 로 올린다.
     *
     * @scenario case=budget_raised_on_cli_refresh
     *
     * @effects layout_registration_raises_memory_limit_before_compiling
     *
     * @param  string  $source  출처
     * @return void 반환값 없음
     */
    #[DataProvider('scenarioSources')]
    public function test_cli_refresh_raises_the_memory_limit(string $source): void
    {
        $this->installScenario($source);
        $this->lowerLimit();

        $this->artisan("{$source}:refresh-layout", ['identifier' => $this->scenarioIdentifier($source)])->assertExitCode(0);

        $this->assertSame('512M', ini_get('memory_limit'), "CLI {$source}:refresh-layout 가 레이아웃 등록 전에 한도를 올리지 않았다");
    }

    /**
     * 관리자 화면(API) 레이아웃 갱신도 같은 지점을 지나 한도를 올린다.
     *
     * @scenario case=budget_raised_on_web_refresh
     *
     * @effects layout_registration_raises_memory_limit_before_compiling
     *
     * @return void 반환값 없음
     */
    public function test_web_refresh_raises_the_memory_limit(): void
    {
        $this->installScenario('template');
        $token = $this->extensionAdminToken(['core.modules.activate', 'core.plugins.activate', 'core.templates.activate']);
        $this->lowerLimit();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/templates/refresh-layouts', ['template_name' => $this->scenarioIdentifier('template')])
            ->assertOk();

        $this->assertSame('512M', ini_get('memory_limit'), '관리자 레이아웃 갱신이 한도를 올리지 않았다');
    }

    /**
     * 웹 인스톨러가 쓰는 in-process 실행기로 부른 명령도 한도를 올린다.
     *
     * @scenario case=budget_raised_on_installer_inprocess
     *
     * @effects layout_registration_raises_memory_limit_before_compiling
     *
     * @return void 반환값 없음
     */
    public function test_installer_inprocess_runner_raises_the_memory_limit(): void
    {
        $this->installScenario('module');
        $this->lowerLimit();

        $result = app(InProcessCommandRunner::class)->run('module:refresh-layout', ['identifier' => $this->scenarioIdentifier('module')]);

        $this->assertSame(0, $result->exitCode, $result->output);
        $this->assertSame('512M', ini_get('memory_limit'), '인스톨러 in-process 실행이 한도를 올리지 않았다');
    }

    /**
     * 한도를 못 올렸고 남은 메모리가 예상보다 작으면 컴파일을 시작하지 않고 사유가 담긴 오류로 멈춘다.
     *
     * @scenario case=budget_blocked_and_short_stops_with_clear_error
     *
     * @effects insufficient_memory_stops_before_fatal
     *
     * @return void 반환값 없음
     */
    public function test_blocked_raise_with_short_headroom_stops_with_a_clear_error(): void
    {
        $this->writeLayout();
        MemoryLimit::overrideApplyForTesting(static function (string $target): void {});
        LayoutCompileBudget::overrideHeadroomForTesting(static fn (): int => 1024 * 1024);
        LayoutCompileScope::countCompilesForTesting();
        $this->lowerLimit();

        try {
            $this->harness()->run($this->tmp);
            $this->fail('여유가 모자란데 검증이 진행됐다');
        } catch (LayoutMemoryBudgetException $e) {
            $this->assertStringContainsString('memory_limit', $e->getMessage(), '운영자가 할 일(한도 올리기)이 문구에 없다');
            $this->assertStringContainsString('1M', $e->getMessage(), '남은 메모리 관측값이 문구에 없다');
        }

        $this->assertSame([], LayoutCompileScope::compileCounts(), '멈춘다면서 컴파일을 시작했다');
    }

    /**
     * 한도를 못 올렸어도 여유가 있으면 진행하고, 못 올린 사실은 경고 로그로 남긴다.
     *
     * @scenario case=budget_blocked_with_headroom_proceeds_with_warning
     *
     * @effects layout_registration_raises_memory_limit_before_compiling
     *
     * @return void 반환값 없음
     */
    public function test_blocked_raise_with_enough_headroom_proceeds_and_warns(): void
    {
        $this->writeLayout();
        MemoryLimit::overrideApplyForTesting(static function (string $target): void {});
        LayoutCompileBudget::overrideHeadroomForTesting(static fn (): int => 400 * 1024 * 1024);
        $this->lowerLimit();
        Log::spy();

        $layouts = $this->harness()->run($this->tmp);

        $this->assertCount(1, $layouts);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, '메모리 한도를 올리지 못했습니다'))->once();
    }

    /**
     * 요청마다 자기 확장점 정의를 읽는 런타임 읽기(작업 범위 밖)는 한도를 건드리지 않는다.
     *
     * @scenario case=budget_runtime_fragment_read_leaves_limit_alone
     *
     * @effects layout_registration_raises_memory_limit_before_compiling
     *
     * @return void 반환값 없음
     */
    public function test_runtime_fragment_read_leaves_the_limit_alone(): void
    {
        $this->tmp = base_path('storage/framework/testing/budget_fragments_'.uniqid());
        File::ensureDirectoryExists($this->tmp);
        File::put($this->tmp.'/demo.g7.html', "<extension target-layout=\"admin_probe\" priority=\"7\">\n  <inject target-id=\"probe_root\" position=\"append_child\">\n    <div class=\"ext\"/>\n  </inject>\n</extension>\n");
        $this->lowerLimit();
        $before = ini_get('memory_limit');

        $definitions = LayoutFragmentSourceHelper::readDirectoryKeyed($this->tmp);

        $this->assertNotEmpty($definitions, '조각을 읽지 못했다 — 시험 전제가 깨졌다');

        $this->assertSame($before, ini_get('memory_limit'), '런타임 조각 읽기가 프로세스 한도를 바꿨다');
    }

    /**
     * 한도를 512M 아래로 낮춥니다 — 지금 사용량보다 낮게는 못 내리므로 사용량 + 64MB 와 256MB 중 큰 값.
     *
     * @return void 반환값 없음
     */
    private function lowerLimit(): void
    {
        $target = max(256, (int) ceil((memory_get_usage(true) + 64 * 1024 * 1024) / 1048576));

        $this->assertLessThan(512, $target, "시험 프로세스 사용량이 커 한도를 512M 아래로 낮출 수 없다 (필요 {$target}M)");

        ini_set('memory_limit', $target.'M');
        $this->assertSame($target.'M', ini_get('memory_limit'));
    }

    /**
     * 임시 디렉터리에 마크업 레이아웃 하나를 씁니다.
     *
     * @return void 반환값 없음
     */
    private function writeLayout(): void
    {
        $this->tmp = base_path('storage/framework/testing/budget_layouts_'.uniqid());
        File::ensureDirectoryExists($this->tmp);
        File::put($this->tmp.'/demo.g7.html', "<layout name=\"demo\" version=\"1.0.0\">\n  <div/>\n</layout>\n");
    }

    /**
     * 검증 트레이트를 직접 부르는 하니스.
     *
     * @return object 하니스
     */
    private function harness(): object
    {
        return new class
        {
            use ValidatesLayoutFiles;

            /**
             * 레이아웃 디렉터리를 설치 경로와 같은 검증으로 읽습니다.
             *
             * @param  string  $path  레이아웃 디렉터리
             * @return array<int, array<string, mixed>> 검증 결과
             */
            public function run(string $path): array
            {
                return $this->validateLayoutFiles($path, 'gnuboard7-hello_module', 'module', true);
            }
        };
    }

    /**
     * 정적 상태를 비웁니다.
     *
     * @return void 반환값 없음
     */
    private function resetStatics(): void
    {
        MemoryLimit::overrideApplyForTesting(null);

        if (class_exists(LayoutCompileBudget::class)) {
            LayoutCompileBudget::reset();
        }

        if (class_exists(LayoutCompileScope::class)) {
            LayoutCompileScope::resetForTesting();
        }
    }
}
