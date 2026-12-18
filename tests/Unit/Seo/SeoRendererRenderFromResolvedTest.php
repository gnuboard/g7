<?php

namespace Tests\Unit\Seo;

use App\Contracts\Extension\ModuleManagerInterface;
use App\Contracts\Extension\PluginManagerInterface;
use App\Seo\ComponentHtmlMapper;
use App\Seo\DataSourceResolver;
use App\Seo\ExpressionEvaluator;
use App\Seo\PipeRegistry;
use App\Seo\SeoConfigMerger;
use App\Seo\SeoMetaResolver;
use App\Seo\SeoRenderer;
use App\Seo\TemplateRouteResolver;
use App\Services\LayoutService;
use App\Services\PluginSettingsService;
use App\Services\SettingsService;
use App\Services\TemplateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * SeoRenderer::renderFromResolved 추출 회귀 가드.
 *
 * render(Request) 는 URL 매핑·data_sources fetch·_global/_local/computed 해석까지 마친 뒤
 * 공통 파이프라인(renderFromResolved)에 위임하는 얇은 래퍼다. 본 테스트는 그 추출 계약을
 * 잠근다 — ① render() 가 해석한 컨텍스트로 renderFromResolved 를 호출, ② renderFromResolved
 * 가 이미 해석된 컨텍스트로 동일 HTML 을 생성, ③ enabled 게이트 일관(편집기 봇 미리보기가
 * 직접 호출해도 enabled=false → null), ④ defaultLocale 파라미터 폴백. render() 운영 경로의
 * byte 동등성은 SeoRendererTest(70+) + SEO 전체 스위트가 별도로 잠근다.
 */
class SeoRendererRenderFromResolvedTest extends TestCase
{
    private TemplateRouteResolver|MockInterface $routeResolver;

    private LayoutService|MockInterface $layoutService;

    private DataSourceResolver|MockInterface $dataSourceResolver;

    private SeoMetaResolver|MockInterface $metaResolver;

    private ComponentHtmlMapper|MockInterface $htmlMapper;

    private ExpressionEvaluator|MockInterface $evaluator;

    private SeoConfigMerger|MockInterface $seoConfigMerger;

    private SeoRenderer $renderer;

    /**
     * 렌더러의 협력 객체를 목으로 만들고 공통 파이프라인이 부르는 메서드의 기본 응답을 채운다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->routeResolver = Mockery::mock(TemplateRouteResolver::class);
        $this->layoutService = Mockery::mock(LayoutService::class);
        $this->dataSourceResolver = Mockery::mock(DataSourceResolver::class);
        $this->metaResolver = Mockery::mock(SeoMetaResolver::class);
        $this->htmlMapper = Mockery::mock(ComponentHtmlMapper::class);
        $this->evaluator = Mockery::mock(ExpressionEvaluator::class);
        $this->seoConfigMerger = Mockery::mock(SeoConfigMerger::class);

        $settingsService = Mockery::mock(SettingsService::class);
        $settingsService->shouldReceive('getFrontendSettings')->andReturn([])->byDefault();
        $pluginSettingsService = Mockery::mock(PluginSettingsService::class);
        $pluginSettingsService->shouldReceive('getAllActiveSettings')->andReturn([])->byDefault();
        $templateService = Mockery::mock(TemplateService::class);
        $templateService->shouldReceive('getLanguageDataWithModules')
            ->andReturn(['success' => true, 'data' => [], 'error' => null])->byDefault();
        $moduleManager = Mockery::mock(ModuleManagerInterface::class);
        $pluginManager = Mockery::mock(PluginManagerInterface::class);

        // 공통 파이프라인이 건드리는 의존성 mock
        $this->seoConfigMerger->shouldReceive('getMergedConfig')->andReturn([])->byDefault();
        $pipeRegistry = Mockery::mock(PipeRegistry::class);
        $pipeRegistry->shouldReceive('setLocale')->byDefault();
        $this->evaluator->shouldReceive('setTranslations')->byDefault();
        $this->evaluator->shouldReceive('getPipeRegistry')->andReturn($pipeRegistry)->byDefault();
        $this->evaluator->shouldReceive('setSeoOverrides')->byDefault();
        foreach (['setComponentMap', 'setRenderModes', 'setSelfClosing', 'setTextProps', 'setAttrMap', 'setAllowedAttrs', 'setGlobalResolver', 'setSeoVars'] as $m) {
            $this->htmlMapper->shouldReceive($m)->byDefault();
        }
        $this->metaResolver->shouldReceive('resolveLocalizedValue')
            ->andReturnUsing(fn ($v) => is_string($v) ? $v : (string) ($v ?? ''))->byDefault();

        $this->renderer = new SeoRenderer(
            $this->routeResolver,
            $this->layoutService,
            $templateService,
            $this->dataSourceResolver,
            $this->metaResolver,
            $this->htmlMapper,
            $this->evaluator,
            $this->seoConfigMerger,
            $settingsService,
            $pluginSettingsService,
            $moduleManager,
            $pluginManager,
        );
    }

    /**
     * Mockery 기대를 검증하고 닫은 뒤 부모 정리를 실행한다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        try {
            Mockery::close();
        } finally {
            parent::tearDown();
        }
    }

    /**
     * SeoMetaResolver::resolve 가 돌려주는 모양을 흉내 낸 최소 메타 결과를 만든다.
     *
     * @param  string  $title  결과에 담을 제목
     * @return array<string, mixed> 제목만 채운 메타 결과
     */
    private function metaResult(string $title): array
    {
        return [
            'title' => $title,
            'titleSuffix' => '',
            'description' => '',
            'keywords' => '',
            'og' => [],
            'twitter' => [],
            'structured_data' => null,
            'ogTags' => '',
            'twitterTags' => '',
            'jsonLd' => '',
            'googleAnalyticsId' => '',
            'googleVerification' => '',
            'naverVerification' => '',
        ];
    }

    /**
     * SEO 가 켜져 있고 컴포넌트 하나를 가진 최소 레이아웃을 만든다.
     *
     * @return array<string, mixed> 레이아웃 배열
     */
    private function enabledLayout(): array
    {
        return [
            'meta' => ['seo' => ['enabled' => true]],
            'components' => [['component' => 'Div', 'props' => ['text' => '본문']]],
        ];
    }

    /**
     * renderFromResolved 는 이미 해석된 컨텍스트로 완성 HTML 을 생성한다(편집기 봇 미리보기 경로).
     *
     * @scenario entry=render_from_resolved
     *
     * @effects renderer_render_from_resolved_builds_html_from_resolved_context
     *
     * @return void 반환값 없음
     */
    public function test_render_from_resolved_produces_html_from_seed_context(): void
    {
        $this->metaResolver->shouldReceive('resolve')->once()->andReturn($this->metaResult('봇 제목'));
        $this->htmlMapper->shouldReceive('render')->once()->andReturn('<div>본문</div>');

        $expected = '<!DOCTYPE html><html lang="ko"><head><title>봇 제목</title></head><body><div>본문</div></body></html>';
        $viewMock = Mockery::mock(\Illuminate\View\View::class);
        $viewMock->shouldReceive('render')->once()->andReturn($expected);
        View::shouldReceive('make')
            ->with('seo', Mockery::on(fn ($d) => $d['title'] === '봇 제목' && $d['bodyHtml'] === '<div>본문</div>'))
            ->once()
            ->andReturn($viewMock);

        $result = $this->renderer->renderFromResolved(
            $this->enabledLayout(),
            ['id' => '1'],
            '/preview/test',
            'ko',
            'sirsoft-basic',
            'preview/test',
            null,
            null,
            ['route' => ['path' => '/preview/test'], 'query' => [], '_global' => [], '_local' => []],
            null,
        );

        $this->assertSame($expected, $result);
    }

    /**
     * enabled=false 면 renderFromResolved 도 render() 단계3 게이트와 동일하게 null 을 반환한다.
     * (편집기 봇 미리보기가 render() 를 거치지 않고 직접 호출해도 "검색엔진 미노출"과 일치.)
     *
     * @scenario entry=render_from_resolved
     *
     * @effects renderer_render_from_resolved_returns_null_when_seo_disabled
     *
     * @return void 반환값 없음
     */
    public function test_render_from_resolved_returns_null_when_disabled(): void
    {
        // resolve/render/View 는 호출되면 안 됨 — enabled 게이트에서 조기 반환.
        $this->metaResolver->shouldReceive('resolve')->never();
        $this->htmlMapper->shouldReceive('render')->never();

        $result = $this->renderer->renderFromResolved(
            ['meta' => ['seo' => ['enabled' => false]], 'components' => []],
            [],
            '/preview/test',
            'ko',
            'sirsoft-basic',
            'preview/test',
            null,
            null,
            ['route' => [], 'query' => [], '_global' => [], '_local' => []],
            null,
        );

        $this->assertNull($result);
    }

    /**
     * meta.seo 자체가 없으면 null (render() 단계3 `! $seoConfig` 와 동일).
     *
     * @scenario entry=render_from_resolved
     *
     * @effects renderer_render_from_resolved_returns_null_without_seo_config
     *
     * @return void 반환값 없음
     */
    public function test_render_from_resolved_returns_null_when_no_seo_config(): void
    {
        $this->metaResolver->shouldReceive('resolve')->never();

        $result = $this->renderer->renderFromResolved(
            ['meta' => [], 'components' => []],
            [],
            '/x',
            'ko',
            'sirsoft-basic',
            'x',
            null,
            null,
            [],
            null,
        );

        $this->assertNull($result);
    }

    /**
     * defaultLocale=null 이면 config('app.locale') 폴백으로 canonical 을 구성한다(render() 가
     * seo_default_locale request attribute 에서 추출해 넘기는 값의 폴백).
     *
     * @scenario entry=render_from_resolved
     *
     * @effects renderer_render_from_resolved_default_locale_falls_back_to_app_locale
     *
     * @return void 반환값 없음
     */
    public function test_render_from_resolved_default_locale_falls_back_to_config(): void
    {
        config()->set('app.locale', 'ko');

        $this->metaResolver->shouldReceive('resolve')->once()->andReturn($this->metaResult('제목'));
        $this->htmlMapper->shouldReceive('render')->once()->andReturn('');

        // locale=ko == defaultLocale(config ko) → canonical 에 ?locale= 없음.
        View::shouldReceive('make')
            ->with('seo', Mockery::on(fn ($d) => ! str_contains($d['canonicalUrl'], '?locale=')))
            ->once()
            ->andReturn(tap(Mockery::mock(\Illuminate\View\View::class), fn ($m) => $m->shouldReceive('render')->andReturn('ok')));

        $result = $this->renderer->renderFromResolved(
            $this->enabledLayout(),
            [],
            '/page',
            'ko',
            'sirsoft-basic',
            'page',
            null,
            null,
            ['route' => [], 'query' => [], '_global' => [], '_local' => []],
            null,
        );

        $this->assertSame('ok', $result);
    }

    /**
     * render(Request) 는 컨텍스트 해석 후 같은 입력에 대해 renderFromResolved 와 동일한 최종
     * HTML 을 만든다 — 추출 위임 동등성(부분 목으로 renderFromResolved 호출을 검증).
     *
     * @scenario entry=render_request
     *
     * @effects renderer_render_delegates_to_render_from_resolved
     *
     * @return void 반환값 없음
     */
    public function test_render_delegates_to_render_from_resolved_with_resolved_context(): void
    {
        $request = Request::create('/products/9');
        $request->attributes->set('seo_default_locale', 'ko');

        $this->routeResolver->shouldReceive('resolve')->with('/products/9')->once()->andReturn([
            'templateIdentifier' => 'sirsoft-basic',
            'layoutName' => 'shop/show',
            'routeParams' => ['id' => '9'],
            'moduleIdentifier' => null,
            'pluginIdentifier' => null,
        ]);
        $this->layoutService->shouldReceive('getLayout')->with('sirsoft-basic', 'shop/show')->once()
            ->andReturn($this->enabledLayout());

        // render() 본문이 renderFromResolved 에 위임 → 부분 목으로 인자 검증.
        $partial = Mockery::mock(SeoRenderer::class, [
            $this->routeResolver, $this->layoutService, Mockery::mock(TemplateService::class),
            $this->dataSourceResolver, $this->metaResolver, $this->htmlMapper, $this->evaluator,
            $this->seoConfigMerger, Mockery::mock(SettingsService::class), Mockery::mock(PluginSettingsService::class),
            Mockery::mock(ModuleManagerInterface::class), Mockery::mock(PluginManagerInterface::class),
        ])->makePartial();

        $partial->shouldReceive('renderFromResolved')
            ->once()
            ->withArgs(function ($layout, $routeParams, $url, $locale, $tpl, $layoutName, $mod, $plug, $ctx, $default) {
                return $url === '/products/9'
                    && $routeParams === ['id' => '9']
                    && $tpl === 'sirsoft-basic'
                    && $layoutName === 'shop/show'
                    && $default === 'ko'
                    && ($ctx['route']['path'] ?? null) === '/products/9';
            })
            ->andReturn('<delegated/>');

        $result = $partial->render($request);

        $this->assertSame('<delegated/>', $result);
    }

    /**
     * 실제 평가기·매퍼·메타 해석기로 공통 파이프라인을 그리는 렌더러를 만듭니다 (공개 #168 회귀용).
     *
     * @return SeoRenderer 렌더러
     */
    private function realRenderer(): SeoRenderer
    {
        $seoConfigMerger = Mockery::mock(SeoConfigMerger::class);
        $seoConfigMerger->shouldReceive('getMergedConfig')->andReturn(
            json_decode((string) file_get_contents(base_path('templates/_bundled/sirsoft-basic/seo-config.json')), true)
        );
        $templateService = Mockery::mock(TemplateService::class);
        $templateService->shouldReceive('getLanguageDataWithModules')->andReturn(['success' => true, 'data' => [], 'error' => null]);
        $settingsService = Mockery::mock(SettingsService::class);
        $settingsService->shouldReceive('getFrontendSettings')->andReturn([]);
        $pluginSettingsService = Mockery::mock(PluginSettingsService::class);
        $pluginSettingsService->shouldReceive('getAllActiveSettings')->andReturn([]);
        $moduleManager = Mockery::mock(ModuleManagerInterface::class);
        $moduleManager->shouldReceive('getActiveModules')->andReturn([]);
        $pluginManager = Mockery::mock(PluginManagerInterface::class);
        $pluginManager->shouldReceive('getActivePlugins')->andReturn([]);

        return new SeoRenderer(
            $this->routeResolver, $this->layoutService, $templateService, $this->dataSourceResolver,
            app(SeoMetaResolver::class), new ComponentHtmlMapper, app(ExpressionEvaluator::class), $seoConfigMerger,
            $settingsService, $pluginSettingsService, $moduleManager, $pluginManager,
        );
    }

    /**
     * 모바일 서랍 「정보·정책」 묶음과 같은 조건식(`(a ?? []).length + (b ?? []).length > 0`)의 묶음이 봇 화면에 그려집니다.
     *
     * 번들 `_user_base` 의 `mobile_drawer_info_section` 조건이다. 종전에는 값 경로가 `(…).length` 를 null 로 돌려줘
     * 이 조건이 봇 화면에서 늘 거짓 — 묶음이 통째로 빠졌다(공개 #168).
     *
     * @scenario entry=render_from_resolved
     *
     * @effects renderer_grouped_length_condition_renders_section
     *
     * @return void 없음
     */
    public function test_grouped_length_sum_condition_renders_section(): void
    {
        $condition = "{{(_global.activeModules?.includes('sirsoft-page') ?? true) && ((_computed.documentLinks?.info ?? []).length + (_computed.documentLinks?.policy ?? []).length) > 0}}";
        $layout = [
            'layout_name' => 'probe/drawer',
            'meta' => ['seo' => ['enabled' => true, 'title' => '서랍']],
            'components' => [['type' => 'basic', 'name' => 'Div', 'if' => $condition, 'children' => [['type' => 'basic', 'name' => 'Span', 'text' => '정보-묶음']]]],
        ];
        $context = [
            'route' => ['path' => '/'],
            'query' => [],
            '_global' => ['activeModules' => ['sirsoft-page']],
            '_computed' => ['documentLinks' => ['info' => [['slug' => 'about']], 'policy' => []]],
        ];

        $html = $this->realRenderer()->renderFromResolved($layout, [], '/', 'ko', 'sirsoft-basic', 'probe/drawer', null, null, $context);

        $this->assertStringContainsString('정보-묶음', (string) $html);
    }

    /**
     * 편집기 「자동 계산 → n번째 항목」이 만드는 식(`(목록 ?? [])[n]?.속성`)이 computed 에서 값을 냅니다.
     *
     * @scenario entry=render_request
     *
     * @effects renderer_nth_item_computed_resolves
     *
     * @return void 없음
     */
    public function test_nth_item_computed_resolves_value(): void
    {
        $this->routeResolver->shouldReceive('resolve')->andReturn([
            'templateIdentifier' => 'sirsoft-basic', 'layoutName' => 'probe/nth', 'routeParams' => [], 'moduleIdentifier' => null, 'routeMeta' => [],
        ]);
        $this->layoutService->shouldReceive('getLayout')->andReturn([
            'layout_name' => 'probe/nth',
            'meta' => ['seo' => ['enabled' => true, 'title' => 'n번째', 'data_sources' => ['boards']]],
            'data_sources' => [['id' => 'boards', 'type' => 'api', 'endpoint' => '/api/probe']],
            'computed' => ['firstName' => '{{(boards.data ?? [])[0]?.name}}', 'count' => '{{(boards.data ?? []).length}}'],
            'components' => [['type' => 'basic', 'name' => 'P', 'text' => 'first={{_computed.firstName}} count={{_computed.count}}']],
        ]);
        $this->dataSourceResolver->shouldReceive('resolve')->andReturn(['boards' => ['data' => [['name' => 'Free'], ['name' => 'QnA']]]]);
        $this->dataSourceResolver->shouldReceive('degradedDataSources')->andReturn([]);
        $this->dataSourceResolver->shouldReceive('missingContent')->andReturn(null);

        $html = $this->realRenderer()->render(Request::create('/probe/nth'));

        $this->assertStringContainsString('first=Free count=2', (string) $html);
    }
}
