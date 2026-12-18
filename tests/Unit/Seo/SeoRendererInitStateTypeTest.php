<?php

namespace Tests\Unit\Seo;

use App\Contracts\Extension\ModuleManagerInterface;
use App\Contracts\Extension\PluginManagerInterface;
use App\Seo\ComponentHtmlMapper;
use App\Seo\DataSourceResolver;
use App\Seo\ExpressionEvaluator;
use App\Seo\SeoConfigMerger;
use App\Seo\SeoMetaResolver;
use App\Seo\SeoRenderer;
use App\Seo\TemplateRouteResolver;
use App\Services\LayoutService;
use App\Services\PluginSettingsService;
use App\Services\SettingsService;
use App\Services\TemplateService;
use Illuminate\Http\Request;
use Mockery;
use Tests\TestCase;

/**
 * 봇 화면 — 화면 초기값의 형이 브라우저와 같다 (공개 #168, 7.2.3)
 *
 * 브라우저는 ① 레이아웃 맨 위 `initLocal`·`initGlobal` 을 **정적 기본값**으로 그대로 복사하고(식을 풀지 않는다),
 * ② `init_actions` 의 `setState` 값은 식 하나로만 된 값이면 원래 형(목록·수·참거짓)으로, 글자가 섞인 값이면 글자로 푼다.
 * 종전 봇 화면은 둘 다 `evaluate()`(글자)로 풀어 목록이 JSON 글자 한 덩어리, false 가 글자 'false' 가 됐다 — 그 목록을
 * 반복·세는 자리와 참거짓 판정이 브라우저와 어긋났다. ①은 브라우저와 같게 맞춘 7.2.3 결정이다.
 *
 * @scenario-manifest tests/scenarios/seo-expression-parity.yaml
 */
class SeoRendererInitStateTypeTest extends TestCase
{
    /**
     * 실제 평가기·매퍼로 봇 화면을 그립니다 (라우트·레이아웃·데이터소스만 모의).
     *
     * @param  array  $layout  병합된 레이아웃
     * @param  array  $dataSourceContext  데이터소스 결과
     * @param  array  $translations  템플릿 번역 사전
     * @return string 봇 HTML
     */
    private function renderLayout(array $layout, array $dataSourceContext, array $translations = []): string
    {
        $routeResolver = Mockery::mock(TemplateRouteResolver::class);
        $routeResolver->shouldReceive('resolve')->andReturn([
            'templateIdentifier' => 'sirsoft-basic', 'layoutName' => 'probe/init', 'routeParams' => [], 'moduleIdentifier' => null, 'routeMeta' => [],
        ]);
        $layoutService = Mockery::mock(LayoutService::class);
        $layoutService->shouldReceive('getLayout')->andReturn($layout);
        $templateService = Mockery::mock(TemplateService::class);
        $templateService->shouldReceive('getLanguageDataWithModules')->andReturn(['success' => true, 'data' => $translations, 'error' => null]);
        $dataSourceResolver = Mockery::mock(DataSourceResolver::class);
        $dataSourceResolver->shouldReceive('resolve')->andReturn($dataSourceContext);
        $dataSourceResolver->shouldReceive('degradedDataSources')->andReturn([]);
        $dataSourceResolver->shouldReceive('missingContent')->andReturn(null);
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
            $routeResolver, $layoutService, $templateService, $dataSourceResolver, app(SeoMetaResolver::class),
            new ComponentHtmlMapper, app(ExpressionEvaluator::class), $seoConfigMerger, $settingsService,
            $pluginSettingsService, $moduleManager, $pluginManager,
        );

        return (string) $renderer->render(Request::create('/probe/init'));
    }

    /**
     * 시험용 레이아웃 — 본문 글자 노드와 목록 반복을 둔다.
     *
     * @param  array  $extra  레이아웃 최상위에 덧붙일 키
     * @param  array  $texts  본문 글자 노드
     * @return array 레이아웃
     */
    private function layout(array $extra, array $texts): array
    {
        $children = array_map(fn (string $text) => ['type' => 'basic', 'name' => 'P', 'text' => $text], $texts);
        $children[] = [
            'type' => 'basic', 'name' => 'Ul',
            'children' => [['type' => 'basic', 'name' => 'Li', 'text' => 'item-{{it}}', 'iteration' => ['source' => '{{_local.list}}', 'item_var' => 'it']]],
        ];

        return array_merge([
            'layout_name' => 'probe/init',
            'meta' => ['seo' => ['enabled' => true, 'title' => '초기값', 'data_sources' => ['src']]],
            'data_sources' => [['id' => 'src', 'type' => 'api', 'endpoint' => '/api/probe']],
            'components' => [['type' => 'layout', 'name' => 'Container', 'children' => $children]],
        ], $extra);
    }

    /**
     * setState 의 단일 바인딩은 목록·수·참거짓을 원래 형으로, 글자가 섞인 값은 글자로 넣습니다 (중첩 객체 안도 같다).
     *
     * @scenario case=parity_fixture_raw
     *
     * @effects init_state_values_keep_browser_types
     *
     * @return void 없음
     */
    public function test_set_state_single_binding_keeps_original_type(): void
    {
        $html = $this->renderLayout($this->layout(
            ['init_actions' => [['handler' => 'setState', 'params' => [
                'target' => 'local',
                'list' => '{{src.items}}',
                'num' => '{{src.num}}',
                'flag' => '{{src.flag}}',
                'mixed' => 'n={{src.num}}',
                'obj' => ['inner' => '{{src.items}}'],
            ]]]],
            [
                'is_array={{Array.isArray(_local.list)}}',
                'num_plus={{_local.num + 1}}',
                "flag={{_local.flag ? 'A' : 'B'}}",
                'mixed={{_local.mixed}}',
                'nested={{_local.obj.inner.length}}',
            ],
        ), ['src' => ['items' => ['a', 'b', 'c'], 'num' => 42, 'flag' => false]]);

        $this->assertStringContainsString('is_array=true', $html);
        $this->assertStringContainsString('num_plus=43', $html);
        $this->assertStringContainsString('flag=B', $html);
        $this->assertStringContainsString('mixed=n=42', $html);
        $this->assertStringContainsString('nested=3', $html);
        $this->assertSame(3, substr_count($html, 'item-'), '목록을 반복하는 부품이 항목 수만큼 그려진다');
    }

    /**
     * 레이아웃 맨 위 initLocal·initGlobal 은 정적 기본값 — 식을 풀지 않고 글자 그대로 둡니다 (브라우저와 같음).
     *
     * @scenario case=parity_fixture_raw
     *
     * @effects layout_root_init_state_is_static
     *
     * @return void 없음
     */
    public function test_layout_root_init_state_is_not_evaluated(): void
    {
        $html = $this->renderLayout($this->layout(
            ['initLocal' => ['list' => [], 'probeRoot' => '{{[1,2,3]}}', 'probeFlag' => '{{false}}'], 'initGlobal' => ['probeGlobal' => '{{1+1}}']],
            [
                'root={{_local.probeRoot.length}}',
                "flag={{_local.probeFlag ? 'A' : 'B'}}",
                'global={{_global.probeGlobal.length}}',
            ],
        ), ['src' => []]);

        // 브라우저 실측(2026-12-14 개발 사이트): "{{[1,2,3]}}" 길이 11, "{{false}}" 는 비어 있지 않은 글자라 A
        $this->assertStringContainsString('root=11', $html);
        $this->assertStringContainsString('flag=A', $html);
        $this->assertStringContainsString('global=7', $html);
    }

    /**
     * 계산값·초기 상태 안의 `$t()` 는 템플릿 번역 문구로 풀립니다 — 번역 사전을 그 계산보다 먼저 싣습니다.
     *
     * 회귀(7.2.3 실측): 계산값을 푼 뒤에 번역 사전을 실어서 계산값 안 `$t('…')` 가 빈 글자였다. 묶음 뒤 접근을 고치자
     * 기본 템플릿의 모바일 서랍 「정보·정책」 묶음이 봇 화면에 나오기 시작했는데, 그 링크 글자(계산값 `documentLinks` 의
     * `label: $t('user.footer.about')`)가 비어 나갔다. 브라우저는 같은 자리에 「회사소개」를 그린다.
     *
     * @scenario case=parity_fixture_raw
     *
     * @effects computed_and_init_state_translate_like_browser
     *
     * @return void 없음
     */
    public function test_translation_function_in_computed_and_init_state_uses_template_dictionary(): void
    {
        $html = $this->renderLayout($this->layout(
            [
                'computed' => ['docs' => "{{[{ key: 'about', label: \$t('probe.about') }].filter(d => d.key !== '')}}"],
                'init_actions' => [['handler' => 'setState', 'params' => ['target' => 'local', 'greeting' => "{{\$t('probe.hello')}}"]]],
            ],
            [
                'computed_label={{_computed.docs[0].label}}',
                'local_label={{_local.greeting}}',
            ],
        ), ['src' => []], ['probe' => ['about' => '회사소개', 'hello' => '안녕하세요']]);

        $this->assertStringContainsString('computed_label=회사소개', $html);
        $this->assertStringContainsString('local_label=안녕하세요', $html);
    }
}
