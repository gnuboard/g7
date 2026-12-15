<?php

namespace Tests\Feature\Extension;

use App\Extension\HookManager;
use App\Extension\Layout\BundledLayoutSourceAutoSwitch;
use App\Extension\Layout\LayoutCompileScope;
use App\Extension\Support\LifecycleWarnings;
use App\Extension\TemplateManager;
use App\Extension\Traits\ValidatesLayoutFiles;
use App\Listeners\CoreActivityLogListener;
use App\Models\Template;
use App\Support\LayoutCompileBudget;
use App\Support\MemoryLimit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;
use Tests\Support\Concerns\BuildsLayoutSyncScenario;
use Tests\TestCase;

/**
 * 번들 확장 레이아웃 설치 소스 자동 전환 (7.2.3 ③).
 *
 * 여유(메모리·실행 시간)가 모자라면 번들 확장만 `.g7.html` 컴파일 없이 짝 `.json` 으로 등록한다. `json` 은 강검증·lint 를
 * 건너뛰므로 남이 만든 확장·운영자가 고친 사본은 전환하지 않고, 운영자가 값을 명시했으면 명시가 이긴다.
 *
 * 픽스처: 마크업은 `Div`, 짝 `.json` 은 `Span` 을 그린다 — 등록 결과의 첫 컴포넌트 이름으로 어느 소스를 썼는지 가른다.
 * 수정 전: 전환 장치가 없어 전환 갈래가 red.
 */
class BundledLayoutSourceAutoSwitchTest extends TestCase
{
    use BuildsLayoutSyncScenario;
    use DatabaseTransactions;

    /** 활성(검증 대상) 디렉터리 */
    private string $active;

    /** 번들 원본 디렉터리 */
    private string $bundled;

    /** 임시 루트 */
    private string $root;

    /**
     * 활성·원본 디렉터리에 같은 레이아웃을 씁니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->resetStatics();
        config(['template.layout_markup.install_source' => 'auto', 'template.layout_markup.install_source_explicit' => false]);

        $this->root = base_path('storage/framework/testing/auto_switch_'.uniqid());
        $this->active = $this->root.'/active/layouts';
        $this->bundled = $this->root.'/bundled/layouts';

        foreach ([$this->active, $this->bundled] as $dir) {
            $this->writePair($dir);
        }

        $bundled = $this->bundled;
        BundledLayoutSourceAutoSwitch::overrideBundledRootForTesting(static fn (string $path): string => $bundled);
    }

    /**
     * 정적 상태·임시 디렉터리를 되돌립니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->resetStatics();
        $this->cleanupLayoutMergeFixtures();
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    /**
     * 번들 + 여유 부족이면 짝 `.json` 으로 등록하고, 결과·수명주기 안내에 전환을 남긴다.
     *
     * @scenario case=bundled_short_switches_to_json
     *
     * @effects bundled_layouts_fall_back_to_json_when_short
     *
     * @return void 반환값 없음
     */
    public function test_bundled_copy_switches_to_json_when_short(): void
    {
        BundledLayoutSourceAutoSwitch::overrideShortageForTesting(static fn (): string => BundledLayoutSourceAutoSwitch::REASON_MEMORY);
        $mark = LifecycleWarnings::current()->mark();

        [$layouts, $fields] = LayoutCompileScope::run(fn (): array => [
            $this->harness()->run($this->active),
            BundledLayoutSourceAutoSwitch::resultFields('auto'),
        ]);

        $this->assertSame('Span', $layouts[0]['data']['components'][0]['name'], '여유가 모자란 번들 확장인데 마크업을 컴파일했다');
        $this->assertSame('json', $fields['layout_source']);
        $this->assertSame('memory', $fields['layout_source_auto'][0]['reason']);
        $this->assertSame('auto', config('template.layout_markup.install_source'), '전환이 끝났는데 설정을 되돌리지 않았다');

        $notices = array_values(array_filter(LifecycleWarnings::current()->since($mark), static fn (array $item): bool => $item['step'] === 'layout_source_auto'));
        $this->assertCount(1, $notices, '운영자에게 보일 전환 안내가 없다');
        $this->assertSame('notice', $notices[0]['level'], '전환은 실패가 아니라 안내여야 한다');
    }

    /**
     * 실제 여유 판정 — 한도를 못 올렸고 남은 메모리가 컴파일 예상보다 작으면 `memory`, 실행 시간이 모자라면 `time`.
     *
     * @scenario case=bundled_short_switches_to_json
     *
     * @effects bundled_layouts_fall_back_to_json_when_short
     *
     * @return void 반환값 없음
     */
    public function test_shortage_judgement_reads_memory_then_time(): void
    {
        MemoryLimit::overrideApplyForTesting(static function (string $target): void {});
        LayoutCompileBudget::overrideHeadroomForTesting(static fn (): int => 1024);
        $this->assertSame('memory', BundledLayoutSourceAutoSwitch::shortage($this->active));

        LayoutCompileBudget::overrideHeadroomForTesting(static fn (): int => 400 * 1024 * 1024);
        $this->assertNull(BundledLayoutSourceAutoSwitch::shortage($this->active), '여유가 넉넉한데 모자라다고 봤다');

        $previous = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
        $previousLimit = (string) ini_get('max_execution_time');

        try {
            $_SERVER['REQUEST_TIME_FLOAT'] = microtime(true) - 3600;
            ini_set('max_execution_time', '3000');
            $verdict = BundledLayoutSourceAutoSwitch::shortage($this->active);
        } finally {
            ini_set('max_execution_time', $previousLimit);
            $_SERVER['REQUEST_TIME_FLOAT'] = $previous;
        }

        $this->assertSame('time', $verdict, '남은 실행 시간이 없는데 모자라다고 보지 않았다');
    }

    /**
     * 번들 원본이 없는 확장(남이 만든 확장)은 여유가 모자라도 전환하지 않는다.
     *
     * @scenario case=non_bundled_never_switches
     *
     * @effects operator_choice_and_third_party_never_switched
     *
     * @return void 반환값 없음
     */
    public function test_non_bundled_extension_never_switches(): void
    {
        BundledLayoutSourceAutoSwitch::overrideShortageForTesting(static fn (): string => 'memory');
        BundledLayoutSourceAutoSwitch::overrideBundledRootForTesting(static fn (): ?string => null);

        $layouts = $this->harness()->run($this->active);

        $this->assertSame('Div', $layouts[0]['data']['components'][0]['name'], '번들이 아닌 확장의 검사를 건너뛰었다');
    }

    /**
     * 번들 원본과 바이트가 다른 사본(운영자 수정·다른 판)은 전환하지 않는다.
     *
     * @scenario case=modified_bundled_copy_never_switches
     *
     * @effects operator_choice_and_third_party_never_switched
     *
     * @return void 반환값 없음
     */
    public function test_modified_bundled_copy_never_switches(): void
    {
        BundledLayoutSourceAutoSwitch::overrideShortageForTesting(static fn (): string => 'memory');
        File::put($this->active.'/demo.g7.html', "<layout name=\"demo\" version=\"1.0.0\">\n  <div class=\"edited\"/>\n</layout>\n");

        $layouts = $this->harness()->run($this->active);

        $this->assertSame('Div', $layouts[0]['data']['components'][0]['name'], '원본과 다른 사본인데 짝 .json 으로 바꿨다');
    }

    /**
     * CLI `--layout-source` 로 값을 명시하면(값이 auto 여도) 전환하지 않는다.
     *
     * @scenario case=explicit_cli_source_wins
     *
     * @effects operator_choice_and_third_party_never_switched
     *
     * @return void 반환값 없음
     */
    public function test_explicit_cli_source_wins(): void
    {
        $this->installScenario('template');
        $this->artisan('template:refresh-layout', ['identifier' => $this->scenarioIdentifier('template'), '--layout-source' => 'auto'])->assertExitCode(0);

        $this->assertTrue(config('template.layout_markup.install_source_explicit'), 'CLI 명시값이 명시로 기록되지 않았다');

        BundledLayoutSourceAutoSwitch::overrideShortageForTesting(static fn (): string => 'memory');
        $layouts = $this->harness()->run($this->active);

        $this->assertSame('Div', $layouts[0]['data']['components'][0]['name'], '운영자가 명시한 auto 를 자동 전환이 바꿨다');
    }

    /**
     * `.env` 에 `LAYOUT_INSTALL_SOURCE` 를 적었으면(값과 무관) 명시로 본다 — 주석 처리된 기본 상태는 명시가 아니다.
     *
     * @scenario case=explicit_env_source_wins
     *
     * @effects operator_choice_and_third_party_never_switched
     *
     * @return void 반환값 없음
     */
    public function test_explicit_env_source_wins(): void
    {
        $previous = getenv('LAYOUT_INSTALL_SOURCE');

        try {
            putenv('LAYOUT_INSTALL_SOURCE=auto');
            $_ENV['LAYOUT_INSTALL_SOURCE'] = $_SERVER['LAYOUT_INSTALL_SOURCE'] = 'auto';
            $this->assertTrue((require config_path('template.php'))['layout_markup']['install_source_explicit']);

            putenv('LAYOUT_INSTALL_SOURCE');
            unset($_ENV['LAYOUT_INSTALL_SOURCE'], $_SERVER['LAYOUT_INSTALL_SOURCE']);
            $this->assertFalse((require config_path('template.php'))['layout_markup']['install_source_explicit']);
        } finally {
            if ($previous !== false) {
                putenv('LAYOUT_INSTALL_SOURCE='.$previous);
            }
        }

        config(['template.layout_markup.install_source_explicit' => true]);
        BundledLayoutSourceAutoSwitch::overrideShortageForTesting(static fn (): string => 'memory');

        $layouts = $this->harness()->run($this->active);

        $this->assertSame('Div', $layouts[0]['data']['components'][0]['name'], '.env 명시값을 자동 전환이 바꿨다');
    }

    /**
     * 전환 내역은 업데이트 결과를 거쳐 활동 로그 속성에 실리고, 전환이 없으면 종전 모양(칸 없음)이다.
     *
     * @scenario case=switch_recorded_in_result_and_activity_log
     *
     * @effects bundled_layouts_fall_back_to_json_when_short
     *
     * @return void 반환값 없음
     */
    public function test_switch_is_recorded_in_activity_log_properties(): void
    {
        $listener = app(CoreActivityLogListener::class);
        $method = new \ReflectionMethod($listener, 'layoutSyncProperties');

        $with = $method->invoke($listener, [
            'layout_sync' => ['strategy' => 'keep', 'entries' => []],
            'layout_source' => 'json',
            'layout_source_auto' => [['path' => 'templates/x/layouts', 'reason' => 'time']],
        ]);
        $without = $method->invoke($listener, [
            'layout_sync' => ['strategy' => 'keep', 'entries' => []],
            'layout_source' => 'auto',
            'layout_source_auto' => [],
        ]);

        $this->assertSame('json', $with['layout_source']);
        $this->assertSame([['path' => 'templates/x/layouts', 'reason' => 'time']], $with['layout_source_auto']);
        $this->assertArrayNotHasKey('layout_source_auto', $without, '전환이 없는데 활동 로그 모양이 바뀌었다');
    }

    /**
     * 여유가 넉넉하면 번들이어도 컴파일 경로(기본)를 지킨다.
     *
     * @scenario case=no_shortage_keeps_compile
     *
     * @effects bundled_layouts_fall_back_to_json_when_short
     *
     * @return void 반환값 없음
     */
    public function test_enough_room_keeps_the_compile_path(): void
    {
        BundledLayoutSourceAutoSwitch::overrideShortageForTesting(static fn (): ?string => null);

        $fields = LayoutCompileScope::run(function (): array {
            $layouts = $this->harness()->run($this->active);
            $this->assertSame('Div', $layouts[0]['data']['components'][0]['name']);

            return BundledLayoutSourceAutoSwitch::resultFields('auto');
        });

        $this->assertSame(['layout_source' => 'auto', 'layout_source_auto' => []], $fields);
    }

    /**
     * 설치·레이아웃 갱신의 활동 로그에도 전환 사실이 남는다 — 전환이 없으면 종전 모양 그대로다.
     *
     * 수정 전(1차 검증): 업데이트 3종만 결과에 전환을 실었고, 설치(`*.install`)·레이아웃 갱신(`*.refresh_layouts`) 기록에는
     * 전환이 남지 않았다 — 계획 §3 C 「설치 결과·활동 로그에 남긴다」.
     *
     * @scenario case=switch_recorded_in_result_and_activity_log
     *
     * @effects bundled_layouts_fall_back_to_json_when_short
     *
     * @return void 반환값 없음
     */
    public function test_switch_is_recorded_in_install_and_refresh_activity_logs(): void
    {
        $switched = ['version' => '1.0.0', 'layout_source' => 'json', 'layout_source_auto' => [['path' => 'templates/x/layouts', 'reason' => 'memory']]];
        $plain = ['version' => '1.0.0', 'layout_source' => 'auto', 'layout_source_auto' => []];
        $logged = [];

        $channel = \Mockery::mock(LoggerInterface::class);
        $channel->shouldReceive('info')->andReturnUsing(function (string $action, array $context) use (&$logged): void {
            $logged[] = [$action, $context['properties'] ?? null];
        });
        Log::shouldReceive('channel')->with('activity')->andReturn($channel);
        $this->app->instance('request', Request::create('/api/admin/templates/install'));

        $listener = app(CoreActivityLogListener::class);
        $listener->handleTemplateAfterInstall('x', $switched);
        $listener->handleModuleAfterInstall('m', $switched);
        $listener->handlePluginAfterInstall('p', $switched);
        $listener->handleTemplateAfterRefreshLayouts('x', ['success' => true] + $switched);
        $listener->handleModuleAfterRefreshLayouts('m', ['success' => true] + $switched);
        $listener->handleTemplateAfterInstall('x', $plain);
        $listener->handleTemplateAfterRefreshLayouts('x', ['success' => true] + $plain);

        $expected = ['layout_source' => 'json', 'layout_source_auto' => $switched['layout_source_auto']];

        $this->assertSame([
            ['template.install', ['identifier' => 'x', 'version' => '1.0.0'] + $expected],
            ['module.install', ['identifier' => 'm', 'version' => '1.0.0'] + $expected],
            ['plugin.install', ['identifier' => 'p', 'version' => '1.0.0'] + $expected],
            ['template.refresh_layouts', $expected],
            ['module.refresh_layouts', $expected],
            ['template.install', ['identifier' => 'x', 'version' => '1.0.0']],
            ['template.refresh_layouts', null],
        ], array_map(static fn (array $row): array => [$row[0], $row[1] === [] ? null : $row[1]], $logged), '설치·갱신 기록에 전환 사실이 없거나, 전환이 없는데 모양이 바뀌었다');
    }

    /**
     * 실제 템플릿 설치·레이아웃 갱신이 전환 사실을 훅 인자·결과에 싣는다 — 작업 범위가 닫히기 전에 기록을 읽는다.
     *
     * 레이아웃 갱신은 작업 잠금을 잡지 않아 검증 한 번이 끝나면 범위가 닫히고 전환 기록도 지워졌다 — 갱신이 범위를 열지 않으면 red.
     *
     * @scenario case=switch_recorded_in_result_and_activity_log
     *
     * @effects bundled_layouts_fall_back_to_json_when_short
     *
     * @return void 반환값 없음
     */
    public function test_template_install_and_refresh_carry_the_switch(): void
    {
        BundledLayoutSourceAutoSwitch::overrideShortageForTesting(static fn (): string => BundledLayoutSourceAutoSwitch::REASON_MEMORY);
        // 픽스처 템플릿 디렉터리 자체를 번들 원본으로 본다(같은 디렉터리 — 짝 전건만 본다).
        BundledLayoutSourceAutoSwitch::overrideBundledRootForTesting(static fn (string $path): string => $path);

        $this->makeFixtureTemplate([], 'inactive');
        $base = base_path("templates/{$this->fixtureTemplate}");
        File::put($base.'/template.json', json_encode([
            'identifier' => $this->fixtureTemplate,
            'vendor' => 'testmerge',
            'name' => ['ko' => '전환 기록 시험', 'en' => 'Switch record test'],
            'version' => '1.0.0',
            'type' => 'admin',
            'description' => ['ko' => '테스트용', 'en' => 'For testing'],
            'error_config' => ['layouts' => ['404' => 'demo', '403' => 'demo', '500' => 'demo']],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->writePair($base.'/layouts');

        $payloads = [];
        $capture = static function (string $identifier, array $info) use (&$payloads): void {
            $payloads[] = $info;
        };
        HookManager::addAction('core.templates.after_install', $capture);

        try {
            $manager = app(TemplateManager::class);
            $manager->loadTemplates();
            $this->assertTrue($manager->installTemplate($this->fixtureTemplate));
            // 레이아웃 갱신은 활성 템플릿만 받는다 — 활성화 절차(캐시 굽기 등)는 이 시험의 축이 아니라 행만 켠다.
            Template::query()->where('identifier', $this->fixtureTemplate)->update(['status' => 'active']);
            $refresh = $manager->refreshTemplateLayouts($this->fixtureTemplate);
        } finally {
            HookManager::removeAction('core.templates.after_install', $capture);
        }

        $this->assertCount(1, $payloads, '설치 완료 훅이 한 번 발화해야 한다');
        $this->assertSame('json', $payloads[0]['layout_source'] ?? null, '설치 완료 훅 인자에 실제로 쓴 설치 소스가 없다');
        $this->assertSame('memory', $payloads[0]['layout_source_auto'][0]['reason'] ?? null, '설치 완료 훅 인자에 전환 내역이 없다');

        $this->assertSame('json', $refresh['layout_source'] ?? null, '레이아웃 갱신 결과에 실제로 쓴 설치 소스가 없다');
        $this->assertSame('memory', $refresh['layout_source_auto'][0]['reason'] ?? null, '레이아웃 갱신 결과에 전환 내역이 없다 — 범위가 먼저 닫혔다');
    }

    /**
     * 마크업(Div)과 짝 `.json`(Span)을 씁니다.
     *
     * @param  string  $dir  디렉터리
     * @return void 반환값 없음
     */
    private function writePair(string $dir): void
    {
        File::ensureDirectoryExists($dir);
        File::put($dir.'/demo.g7.html', "<layout name=\"demo\" version=\"1.0.0\">\n  <div/>\n</layout>\n");
        File::put($dir.'/demo.json', json_encode([
            'version' => '1.0.0',
            'layout_name' => 'demo',
            'components' => [['type' => 'basic', 'name' => 'Span', 'text' => 'pair']],
        ], JSON_PRETTY_PRINT));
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

        if (class_exists(BundledLayoutSourceAutoSwitch::class)) {
            BundledLayoutSourceAutoSwitch::overrideShortageForTesting(null);
            BundledLayoutSourceAutoSwitch::overrideBundledRootForTesting(null);
            LayoutCompileBudget::reset();
            LayoutCompileScope::resetForTesting();
        }
    }
}
