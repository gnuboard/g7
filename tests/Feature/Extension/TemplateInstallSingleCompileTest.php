<?php

namespace Tests\Feature\Extension;

use App\Extension\Layout\LayoutCompileScope;
use App\Extension\TemplateManager;
use App\Extension\Traits\CollectsFragmentSources;
use App\Models\Template;
use App\Models\TemplateLayout;
use App\Support\LayoutMarkup\LayoutMarkupCompiler;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Tests\Support\Concerns\BuildsLayoutMergeFixtures;
use Tests\TestCase;

/**
 * 템플릿 설치 1회의 레이아웃 컴파일 횟수 (7.2.3 ④).
 *
 * 수정 전: 같은 `layouts/` 를 검증(`validateLayouts`)과 등록(`registerLayouts`)에서 처음부터 다시 컴파일했고, 조각 파일은 레이아웃
 * 목록 스캔과 `<include>` 해석이 서로 다른 캐시 키로 각각 컴파일했으며, 오버라이드는 오버라이드 등록에서 또 컴파일했다
 * (레이아웃 2회 · 조각 3회 · 오버라이드 3회). 수정 후 작업 잠금 수명 동안 산출을 기억해 **파일당 1회**다. 검증과 등록 사이에
 * 파일이 바뀌면(mtime·크기) 그 파일만 다시 컴파일하고 바뀐 내용이 등록된다 — 「의도적 재검증」이 지키던 것.
 *
 * 컴파일 횟수는 실제 컴파일 지점(`compileMarkupLayoutFile`)을 감싼 하위 클래스로 센다 — 수정 전·후 같은 지점이다.
 */
class TemplateInstallSingleCompileTest extends TestCase
{
    use BuildsLayoutMergeFixtures;
    use DatabaseTransactions;

    /**
     * 픽스처를 지웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->cleanupLayoutMergeFixtures();

        parent::tearDown();
    }

    /**
     * 설치 1회에 레이아웃·조각·오버라이드 파일이 각각 한 번만 컴파일된다.
     *
     * @scenario case=template_install_compiles_each_file_once
     *
     * @effects each_layout_file_compiled_once_per_operation
     *
     * @return void 반환값 없음
     */
    public function test_template_install_compiles_each_file_once(): void
    {
        $this->writeMarkupTemplate();
        $manager = $this->countingManager();

        // 설치 경로는 lint 를 돌리지 않는다 — lint 를 안 돌리면 위치 없는 경고가 있어도 위치를 싣는 재컴파일(문서 두 번 컴파일)이
        // 일어날 수 없다(계획 ④ 「위치 없는 경고가 있어도 문서를 두 번 컴파일하지 않는다」). 픽스처의 `<span>`·`<div class>` 는
        // lint 를 돌리면 위치 없는 경고 후보가 되는 평범한 마크업이다.
        LayoutMarkupCompiler::countLintRunsForTesting();

        try {
            $this->assertTrue($manager->installTemplate($this->fixtureTemplate));
            $lintRuns = LayoutMarkupCompiler::lintRunsForTesting();
        } finally {
            LayoutMarkupCompiler::stopCountingLintRunsForTesting();
        }

        $this->assertSame(0, $lintRuns, '템플릿 설치가 버려지는 lint(와 위치 재컴파일)를 돌렸다');

        $counts = $manager->compileCountsByName();
        ksort($counts);

        $this->assertSame([
            '_box.g7.html' => 1,
            'demo_page.g7.html' => 1,
            'override_screen.g7.html' => 1,
        ], $counts, '템플릿 설치 1회가 같은 파일을 여러 번 컴파일했다: '.json_encode($counts));

        $this->assertNotNull($this->registeredLayout('demo_page'), '레이아웃이 등록되지 않았다');
    }

    /**
     * 확장점 정의 읽기(설치·업데이트·갱신의 조각 등록)도 lint 를 돌리지 않는다 — 레이아웃 검증과 같은 원인의 두 번째 컴파일 지점.
     *
     * @scenario case=template_install_compiles_each_file_once
     *
     * @effects each_layout_file_compiled_once_per_operation
     *
     * @return void 반환값 없음
     */
    public function test_fragment_definition_read_skips_lint(): void
    {
        $dir = base_path('storage/framework/testing/fragment_lint_'.uniqid());
        File::ensureDirectoryExists($dir);
        File::copy(base_path('modules/_bundled/sirsoft-ecommerce/resources/extensions/user-account-preference-sync.g7.html'), $dir.'/preference-sync.g7.html');

        $reader = new class
        {
            use CollectsFragmentSources;

            /**
             * 확장점 정의를 등록 경로와 같은 함수로 읽습니다.
             *
             * @param  string  $path  확장점 디렉터리
             * @return array<int, array<string, mixed>> 정의
             */
            public function read(string $path): array
            {
                return $this->loadFragmentDefinitions($path, [], ['module' => 'sirsoft-ecommerce']);
            }
        };

        LayoutMarkupCompiler::countLintRunsForTesting();

        try {
            $definitions = LayoutCompileScope::run(fn (): array => $reader->read($dir));
            $lintRuns = LayoutMarkupCompiler::lintRunsForTesting();
        } finally {
            LayoutMarkupCompiler::stopCountingLintRunsForTesting();
            File::deleteDirectory($dir);
        }

        $this->assertCount(1, $definitions, '확장점 정의를 읽지 못했다 — 시험이 컴파일 지점에 닿지 않는다');
        $this->assertSame(0, $lintRuns, '확장점 정의 읽기가 버려지는 lint(와 위치 재컴파일)를 돌렸다');
    }

    /**
     * 조각 파일은 레이아웃 목록 스캔과 `<include>` 해석이 같은 컴파일 산출을 나눠 쓴다.
     *
     * @scenario case=partial_listing_and_include_share_one_compile
     *
     * @effects each_layout_file_compiled_once_per_operation
     *
     * @return void 반환값 없음
     */
    public function test_partial_listing_and_include_share_one_compile(): void
    {
        $this->writeMarkupTemplate();
        $manager = $this->countingManager();
        $manager->loadTemplates();

        $manager->validateOnly($this->fixtureTemplate);

        $this->assertSame(1, $manager->compileCountsByName()['_box.g7.html'] ?? 0, '조각 하나를 목록 스캔과 include 해석에서 따로 컴파일했다');
    }

    /**
     * 검증과 등록 사이에 파일이 바뀌면 그 파일만 다시 컴파일하고, 바뀐 내용이 등록된다.
     *
     * @scenario case=changed_file_between_validate_and_register_recompiles
     *
     * @effects each_layout_file_compiled_once_per_operation
     *
     * @return void 반환값 없음
     */
    public function test_file_changed_between_validate_and_register_is_recompiled(): void
    {
        $this->writeMarkupTemplate();
        $manager = $this->countingManager();
        $page = base_path("templates/{$this->fixtureTemplate}/layouts/demo_page.g7.html");
        $manager->beforeRegister = static function () use ($page): void {
            File::put($page, str_replace('본문', '바뀐 본문 — 등록 직전 수정', File::get($page)));
            touch($page, time() + 5);
            clearstatcache(true, $page);
        };

        $this->assertTrue($manager->installTemplate($this->fixtureTemplate));

        $this->assertSame(2, $manager->compileCountsByName()['demo_page.g7.html'] ?? 0, '바뀐 파일을 다시 컴파일하지 않았다');
        $this->assertSame(1, $manager->compileCountsByName()['_box.g7.html'] ?? 0, '바뀌지 않은 조각까지 다시 컴파일했다');
        $this->assertStringContainsString('바뀐 본문', json_encode($this->registeredLayout('demo_page')?->content, JSON_UNESCAPED_UNICODE), '바뀐 내용이 등록되지 않았다');
    }

    /**
     * 마크업 레이아웃 하나(조각 include) + 조각 하나 + 모듈 오버라이드 하나를 가진 픽스처 템플릿을 씁니다.
     *
     * @return void 반환값 없음
     */
    private function writeMarkupTemplate(): void
    {
        $this->makeFixtureTemplate([], 'inactive');
        // 설치는 에러 화면 선언(error_config)을 요구한다 — 세 코드 모두 같은 레이아웃을 가리키게 둔다.
        File::put(base_path("templates/{$this->fixtureTemplate}/template.json"), json_encode([
            'identifier' => $this->fixtureTemplate,
            'vendor' => 'testmerge',
            'name' => ['ko' => '컴파일 횟수 시험', 'en' => 'Compile count test'],
            'version' => '1.0.0',
            'type' => 'admin',
            'description' => ['ko' => '테스트용', 'en' => 'For testing'],
            'error_config' => ['layouts' => ['404' => 'demo_page', '403' => 'demo_page', '500' => 'demo_page']],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $layouts = base_path("templates/{$this->fixtureTemplate}/layouts");
        File::ensureDirectoryExists($layouts.'/partials');
        File::ensureDirectoryExists($layouts.'/overrides/acme-mod');

        File::put($layouts.'/demo_page.g7.html', "<layout name=\"demo_page\" version=\"1.0.0\">\n  <div>\n    <span>본문</span>\n    <include src=\"partials/_box.g7.html\"/>\n  </div>\n</layout>\n");
        File::put($layouts.'/partials/_box.g7.html', "<partial>\n  <div class=\"box\">상자</div>\n</partial>\n");
        File::put($layouts.'/overrides/acme-mod/override_screen.g7.html', "<layout name=\"acme-mod_override_screen\" version=\"1.0.0\">\n  <div>덮어쓴 화면</div>\n</layout>\n");
    }

    /**
     * 등록된 픽스처 템플릿 레이아웃 행.
     *
     * @param  string  $name  레이아웃 이름
     * @return TemplateLayout|null 행
     */
    private function registeredLayout(string $name): ?TemplateLayout
    {
        return TemplateLayout::query()
            ->where('template_id', Template::query()->where('identifier', $this->fixtureTemplate)->value('id'))
            ->where('name', $name)
            ->first();
    }

    /**
     * 실제 컴파일 지점을 세는 템플릿 관리자.
     *
     * @return CountingTemplateManager 관리자
     */
    private function countingManager(): CountingTemplateManager
    {
        $manager = app()->make(CountingTemplateManager::class);
        $this->app->instance(TemplateManager::class, $manager);
        // 활성 디렉토리의 픽스처를 읽혀 둔다 — 안 읽히면 설치가 _pending·_bundled 에서 복사하려 한다.
        $manager->loadTemplates();

        return $manager;
    }
}

/**
 * 실제 컴파일 지점을 세는 템플릿 관리자 (시험 전용).
 */
class CountingTemplateManager extends TemplateManager
{
    /**
     * 파일 경로 → 컴파일 횟수.
     *
     * @var array<string, int>
     */
    public array $compiles = [];

    /** 등록 직전에 부를 콜백 (검증과 등록 사이에 파일을 바꾸는 시험용) */
    public ?\Closure $beforeRegister = null;

    /**
     * 컴파일 지점을 세고 원래 컴파일을 부릅니다.
     *
     * @param  string  $markupFile  `.g7.html` 경로
     * @return array<string, mixed> 컴파일 산출
     */
    protected function compileMarkupLayoutFile(string $markupFile): array
    {
        $key = strtolower(str_replace('\\', '/', (string) (realpath($markupFile) ?: $markupFile)));
        $this->compiles[$key] = ($this->compiles[$key] ?? 0) + 1;

        return parent::compileMarkupLayoutFile($markupFile);
    }

    /**
     * 등록 직전 콜백을 부르고 원래 등록을 합니다.
     *
     * @param  string  $templateName  템플릿 식별자
     * @param  int  $templateId  템플릿 DB ID
     * @return void 반환값 없음
     */
    protected function registerLayouts(string $templateName, int $templateId): void
    {
        if ($this->beforeRegister !== null) {
            ($this->beforeRegister)();
        }

        parent::registerLayouts($templateName, $templateId);
    }

    /**
     * 검증만 합니다.
     *
     * @param  string  $templateName  템플릿 식별자
     * @return array<int, array<string, mixed>> 검증 결과
     */
    public function validateOnly(string $templateName): array
    {
        return $this->validateLayouts($templateName);
    }

    /**
     * 파일 이름 → 컴파일 횟수.
     *
     * @return array<string, int> 횟수
     */
    public function compileCountsByName(): array
    {
        $byName = [];

        foreach ($this->compiles as $path => $count) {
            $byName[basename($path)] = ($byName[basename($path)] ?? 0) + $count;
        }

        return $byName;
    }
}
