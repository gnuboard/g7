<?php

namespace Tests\Feature\Seo;

use App\Contracts\Extension\ModuleManagerInterface;
use App\Contracts\Extension\PluginManagerInterface;
use App\Seo\ComponentHtmlMapper;
use App\Seo\DataSourceResolver;
use App\Seo\ExpressionDiagnostics;
use App\Seo\ExpressionEvaluator;
use App\Seo\SeoConfigMerger;
use App\Seo\SeoMetaResolver;
use App\Seo\SeoRenderer;
use App\Seo\TemplateRouteResolver;
use App\Services\LayoutService;
use App\Services\PluginSettingsService;
use App\Services\SettingsService;
use App\Services\TemplateService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

/**
 * 봇 화면 — 식 하나의 계산 오류가 그 값에만 갇히고 나머지 화면은 그대로 나간다 (공개 #168, 7.2.3)
 *
 * 실제 평가기·매퍼·메타 해석기로 봇 화면 전체를 그린다(레이아웃 조회·라우트 해석만 모의). 실패하는 식
 * `'a'.repeat(-1)`(브라우저도 RangeError)을 자리마다 하나씩 둔 변종에서 예외가 렌더러 밖으로 나오지 않고,
 * 그 값만 비고, `<title>` 과 본문의 다른 글자가 그대로 나가는지 본다.
 *
 * 종전에는 `meta.seo.vars`·구조화 데이터의 예외가 페이지 단위 그물(SeoMiddleware)까지 가서 봇 화면 전체를 포기했고,
 * 본문 글자 노드의 예외는 본문 전체를 비웠다.
 *
 * 트러블슈팅 `[case:backend-77]` 의 회귀 그물이다.
 *
 * @scenario-manifest tests/scenarios/seo-evaluation-error-containment.yaml
 */
class SeoErrorContainmentRenderTest extends TestCase
{
    /**
     * 실패하는 식 — 브라우저도 오류(RangeError)를 내는 식이다.
     */
    private const FAILING = "{{'a'.repeat(-1)}}";

    /**
     * 실제 평가기로 렌더러를 만들고, 주어진 레이아웃으로 봇 화면을 그립니다.
     *
     * @param  array  $layout  병합된 레이아웃
     * @param  string  $url  요청 주소 (쿼리 포함 가능)
     * @param  DataSourceResolver|null  $realDataSourceResolver  실제 데이터소스 해석기(데이터소스 변종) — 없으면 빈 결과 모의
     * @return string|null 봇 HTML
     */
    private function renderLayout(array $layout, string $url = '/probe?n=5', ?DataSourceResolver $realDataSourceResolver = null): ?string
    {
        $path = parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $routeResolver = Mockery::mock(TemplateRouteResolver::class);
        $routeResolver->shouldReceive('resolve')->with($path)->andReturn([
            'templateIdentifier' => 'sirsoft-basic',
            'layoutName' => 'probe/page',
            'routeParams' => [],
            'moduleIdentifier' => null,
            'routeMeta' => [],
        ]);
        $layoutService = Mockery::mock(LayoutService::class);
        $layoutService->shouldReceive('getLayout')->andReturn($layout);
        $templateService = Mockery::mock(TemplateService::class);
        $templateService->shouldReceive('getLanguageDataWithModules')->andReturn(['success' => true, 'data' => [], 'error' => null]);
        $dataSourceResolver = $realDataSourceResolver;
        if ($dataSourceResolver === null) {
            $dataSourceResolver = Mockery::mock(DataSourceResolver::class);
            $dataSourceResolver->shouldReceive('resolve')->andReturn([]);
            $dataSourceResolver->shouldReceive('degradedDataSources')->andReturn([]);
            $dataSourceResolver->shouldReceive('missingContent')->andReturn(null);
        }
        $seoConfigMerger = Mockery::mock(SeoConfigMerger::class);
        $seoConfigMerger->shouldReceive('getMergedConfig')->andReturn(
            json_decode((string) file_get_contents(base_path('templates/_bundled/sirsoft-basic/seo-config.json')), true)
        );
        $settingsService = Mockery::mock(SettingsService::class);
        $settingsService->shouldReceive('getFrontendSettings')->andReturn([]);
        $pluginSettingsService = Mockery::mock(PluginSettingsService::class);
        $pluginSettingsService->shouldReceive('getAllActiveSettings')->andReturn([]);
        $moduleManager = Mockery::mock(ModuleManagerInterface::class);
        $moduleManager->shouldReceive('getActiveModules')->andReturn([]);
        $pluginManager = Mockery::mock(PluginManagerInterface::class);
        $pluginManager->shouldReceive('getActivePlugins')->andReturn([]);

        $renderer = new SeoRenderer(
            $routeResolver,
            $layoutService,
            $templateService,
            $dataSourceResolver,
            app(SeoMetaResolver::class),
            new ComponentHtmlMapper,
            app(ExpressionEvaluator::class),
            $seoConfigMerger,
            $settingsService,
            $pluginSettingsService,
            $moduleManager,
            $pluginManager,
        );

        return $renderer->render(Request::create($path, 'GET', $query));
    }

    /**
     * 시험용 레이아웃을 만듭니다 — 제목과 본문 글자 두 줄이 늘 있다.
     *
     * @param  array  $seo  meta.seo 에 덧붙일 선언
     * @param  array  $extra  레이아웃 최상위에 덧붙일 키 (computed·init_actions 등)
     * @param  array  $texts  본문 글자 노드 (기본 두 줄 앞에 더한다)
     * @return array 레이아웃
     */
    private function layout(array $seo = [], array $extra = [], array $texts = []): array
    {
        $components = [];
        foreach (array_merge($texts, ['본문-다른-줄', 'n={{query.n}}']) as $text) {
            $components[] = ['type' => 'basic', 'name' => 'P', 'text' => $text];
        }

        return array_merge([
            'layout_name' => 'probe/page',
            'meta' => ['seo' => array_merge(['enabled' => true, 'title' => '실측 제목', 'data_sources' => []], $seo)],
            'data_sources' => [],
            'components' => [['type' => 'layout', 'name' => 'Container', 'children' => $components]],
        ], $extra);
    }

    /**
     * 공통 단언 — 렌더 결과가 있고 제목·본문의 다른 줄이 그대로 나갔다.
     *
     * @param  string|null  $html  봇 HTML
     * @return void 없음
     */
    private function assertRestIntact(?string $html): void
    {
        $this->assertNotNull($html, '봇 화면을 포기하지 않아야 한다');
        $this->assertStringContainsString('<title>실측 제목', $html);
        $this->assertStringContainsString('본문-다른-줄', $html);
        $this->assertStringContainsString('n=5', $html);
    }

    /**
     * `meta.seo.vars` 의 식이 실패해도 봇 화면이 나가고 그 변수만 빈 값입니다.
     *
     * @scenario case=meta_vars
     *
     * @effects failing_expression_keeps_rest_of_bot_page
     *
     * @return void 없음
     */
    public function test_failing_meta_var_keeps_page(): void
    {
        $html = $this->renderLayout($this->layout(['vars' => ['probe' => self::FAILING, 'ok' => '{{query.n}}']]));

        $this->assertRestIntact($html);
        $this->assertSame(['vars.probe'], array_column(ExpressionDiagnostics::instance()->pull(), 'source'));
    }

    /**
     * 구조화 데이터의 식이 실패해도 JSON-LD 의 다른 값은 나가고 그 값만 빈 글자입니다.
     *
     * @scenario case=structured_data
     *
     * @effects failing_expression_keeps_rest_of_bot_page
     *
     * @return void 없음
     */
    public function test_failing_structured_data_keeps_other_fields(): void
    {
        $html = $this->renderLayout($this->layout(['structured_data' => ['@type' => 'WebSite', 'name' => self::FAILING, 'url' => 'https://example.test/{{query.n}}']]));

        $this->assertRestIntact($html);
        $this->assertStringContainsString('"url": "https://example.test/5"', $html);
        $this->assertSame(['structured_data.name'], array_column(ExpressionDiagnostics::instance()->pull(), 'source'));
    }

    /**
     * `computed` 의 식이 실패하면 그 키만 null 이고 다른 키는 값을 냅니다.
     *
     * @scenario case=computed
     *
     * @effects failing_expression_keeps_rest_of_bot_page
     *
     * @return void 없음
     */
    public function test_failing_computed_keeps_other_keys(): void
    {
        $html = $this->renderLayout($this->layout(
            extra: ['computed' => ['bad' => self::FAILING, 'good' => '{{(query.n ?? "").length + 1}}']],
            texts: ['bad=[{{_computed.bad}}] good={{_computed.good}}'],
        ));

        $this->assertRestIntact($html);
        $this->assertStringContainsString('bad=[] good=2', $html);
        $this->assertSame(['computed.bad'], array_column(ExpressionDiagnostics::instance()->pull(), 'source'));
    }

    /**
     * 초기 상태(init_actions setState)의 식이 실패하면 그 키만 비고 다른 키는 원래 형으로 들어갑니다.
     *
     * @scenario case=init_state
     *
     * @effects failing_expression_keeps_rest_of_bot_page
     *
     * @return void 없음
     */
    public function test_failing_init_state_keeps_other_keys(): void
    {
        $html = $this->renderLayout($this->layout(
            extra: ['init_actions' => [['handler' => 'setState', 'params' => ['target' => 'local', 'bad' => self::FAILING, 'list' => '{{[1,2,3]}}']]]],
            texts: ['bad=[{{_local.bad}}] list={{_local.list.length}}'],
        ));

        $this->assertRestIntact($html);
        $this->assertStringContainsString('bad=[] list=3', $html);
        $this->assertSame(['init.bad'], array_column(ExpressionDiagnostics::instance()->pull(), 'source'));
    }

    /**
     * 본문 글자 노드의 식이 실패하면 그 바인딩만 빈 글자이고 앞뒤 글자와 다른 노드는 그대로입니다.
     *
     * @scenario case=body_text
     *
     * @effects failing_expression_keeps_rest_of_bot_page
     *
     * @return void 없음
     */
    public function test_failing_body_text_keeps_other_nodes(): void
    {
        $html = $this->renderLayout($this->layout(texts: ['x01=앞'.self::FAILING.'뒤']));

        $this->assertRestIntact($html);
        $this->assertStringContainsString('x01=앞뒤', $html);
    }

    /**
     * 데이터소스 params 의 식이 실패하면 그 인자만 빠지고 다른 인자로 API 를 부르며, 봇 화면은 제목·본문 그대로 나갑니다.
     *
     * 렌더러를 거쳐 그린다 — 데이터소스 해석기만 따로 부르면 「예외가 렌더러 밖으로 나오지 않음」을 재지 못한다.
     *
     * @scenario case=data_source_params
     *
     * @effects failing_expression_keeps_rest_of_bot_page
     *
     * @return void 없음
     */
    public function test_failing_data_source_param_drops_only_that_param(): void
    {
        Http::fake(['*' => Http::response(['data' => ['ok' => true]])]);

        $html = $this->renderLayout(
            $this->layout(
                ['data_sources' => ['posts']],
                ['data_sources' => [['id' => 'posts', 'type' => 'api', 'endpoint' => '/api/probe/posts', 'method' => 'GET', 'params' => ['bad' => self::FAILING, 'page' => '{{query.page}}']]]],
                ['ok={{posts.data.ok}}'],
            ),
            '/probe?n=5&page=2',
            app(DataSourceResolver::class),
        );

        $this->assertRestIntact($html);
        $this->assertStringContainsString('ok=true', $html, '받은 데이터가 본문에 그려진다');
        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'page=2') && ! str_contains($request->url(), 'bad='));
        $this->assertSame(['data_sources.posts.params.bad'], array_column(ExpressionDiagnostics::instance()->pull(), 'source'));
    }
}
