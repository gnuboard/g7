<?php

namespace App\Seo;

use App\Contracts\Extension\ModuleManagerInterface;
use App\Contracts\Extension\PluginManagerInterface;
use App\Extension\HookManager;
use App\Seo\Concerns\LocalizesSeoValues;
use App\Seo\Concerns\SubstitutesSeoVariables;
use App\Seo\Contracts\SeoRendererInterface;
use App\Services\LayoutService;
use App\Services\PluginSettingsService;
use App\Services\SettingsService;
use App\Services\TemplateService;
use App\Services\TemplateSettingsService;
use App\Support\AssetUrl;
use App\Support\LayoutEmptyObjects;
use App\Support\LocaleTag;
use App\Support\RequestPath;
use App\Support\ShellHeadTags;
use App\Support\Template\ExtensionCssOverrideResolver;
use App\Support\Utf8;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;

class SeoRenderer implements SeoRendererInterface
{
    use LocalizesSeoValues;
    use SubstitutesSeoVariables;

    /**
     * `render()` 가 이번 렌더를 위해 번역 사전을 이미 실은 「템플릿|로케일」 — `renderFromResolved()` 가 다시 싣지 않게 한다.
     *
     * `render()` 는 초기 상태·`computed` 를 풀기 전에 사전을 싣고 이 값을 남긴다. 편집기 봇 미리보기처럼
     * `renderFromResolved()` 를 바로 부르는 경로에는 값이 없어 그쪽이 싣는다. 쓰고 나면 비운다.
     *
     * @since 7.2.3
     */
    private ?string $translationsLoadedFor = null;

    /**
     * SEO 렌더러를 생성합니다.
     *
     * @param  TemplateRouteResolver  $routeResolver  템플릿 라우트 해석기
     * @param  LayoutService  $layoutService  레이아웃 서비스
     * @param  TemplateService  $templateService  템플릿 서비스
     * @param  DataSourceResolver  $dataSourceResolver  데이터소스 해석기
     * @param  SeoMetaResolver  $metaResolver  SEO 메타 해석기
     * @param  ComponentHtmlMapper  $htmlMapper  컴포넌트 HTML 매퍼
     * @param  ExpressionEvaluator  $evaluator  표현식 평가기
     * @param  SeoConfigMerger  $seoConfigMerger  SEO 설정 병합기
     * @param  SettingsService  $settingsService  코어 설정 서비스
     * @param  PluginSettingsService  $pluginSettingsService  플러그인 설정 서비스
     * @param  ModuleManagerInterface  $moduleManager  모듈 관리자
     * @param  PluginManagerInterface  $pluginManager  플러그인 관리자
     * @param  SeoToggleEvaluator  $toggleEvaluator  레이아웃 SEO 토글 판정기 (사이트맵 정적 화면과 공용)
     */
    public function __construct(
        private readonly TemplateRouteResolver $routeResolver,
        private readonly LayoutService $layoutService,
        private readonly TemplateService $templateService,
        private readonly DataSourceResolver $dataSourceResolver,
        private readonly SeoMetaResolver $metaResolver,
        private readonly ComponentHtmlMapper $htmlMapper,
        private readonly ExpressionEvaluator $evaluator,
        private readonly SeoConfigMerger $seoConfigMerger,
        private readonly SettingsService $settingsService,
        private readonly PluginSettingsService $pluginSettingsService,
        private readonly ModuleManagerInterface $moduleManager,
        private readonly PluginManagerInterface $pluginManager,
        private readonly SeoToggleEvaluator $toggleEvaluator = new SeoToggleEvaluator,
    ) {}

    /**
     * 요청 URL에 매핑된 SEO HTML 을 렌더링합니다.
     *
     * @param  Request  $request  유입된 HTTP 요청
     * @return string|null 렌더된 HTML, SEO 비활성/매핑 없음/예외 발생 시 null
     */
    public function render(Request $request): ?string
    {
        // 끝·연속 슬래시는 정규형으로 — 루트 판정과 route.path 노출도 같은 값을 쓴다 (공개#156)
        $url = RequestPath::normalize($request->getPathInfo());

        // SeoMiddleware가 ?locale= 파라미터 기반으로 이미 설정한 로케일 사용
        $locale = app()->getLocale();

        // 1. URL → 레이아웃 매핑
        $routeInfo = $this->routeResolver->resolve($url);
        if (! $routeInfo) {
            return null;
        }

        $templateIdentifier = $routeInfo['templateIdentifier'];
        $layoutName = $routeInfo['layoutName'];
        // DB·편집기·봇 캐시가 쓰는 전체 이름 — 확장 레이아웃은 `{확장식별자}.{레이아웃}` (공개#154)
        $storedLayoutName = $routeInfo['storedLayoutName'] ?? $layoutName;
        $routeParams = $routeInfo['routeParams'];
        $moduleIdentifier = $routeInfo['moduleIdentifier'];
        $pluginIdentifier = $routeInfo['pluginIdentifier'] ?? null;
        // 사이트 첫 화면은 사이트 이름 자체가 제목이다 — 라우트 제목(「홈」)을 붙이지 않는다
        $routeTitle = $url === '/' ? null : ($routeInfo['routeMeta']['title'] ?? null);

        // 식 계산 오류 진단 로그에 남길 레이아웃 이름 (7.2.3). 평가기는 컨테이너 싱글턴이라 큐 워커에서 앞 렌더의
        // 진단이 남지 않도록 비우고 시작한다(같은 식을 「이미 남김」으로 보고 건너뛰지 않게)
        ExpressionDiagnostics::instance()->pull();
        ExpressionDiagnostics::instance()->setLayout($storedLayoutName);

        // 2. 병합된 레이아웃 JSON 로드 — 반드시 전체 이름으로 찾는다. 뗀 이름으로 찾으면 모듈 화면은
        //    없고(SPA 폴백), 뗀 이름이 템플릿 레이아웃과 같으면 템플릿 화면을 집는다 (공개#154)
        try {
            // 화면 응답용으로 보존한 빈 객체를 배열로 되돌린다 — SEO 평가기는 배열만 다룬다
            $mergedLayout = LayoutEmptyObjects::toArrays($this->layoutService->getLayout($templateIdentifier, $storedLayoutName));
        } catch (\Throwable $e) {
            // 봇에 SPA 껍데기가 나가는 운영 결함이다 — LOG_LEVEL=error 사이트에도 남도록 error 로 기록한다
            Log::error('[SEO] Layout load failed', [
                'url' => $url,
                'template' => $templateIdentifier,
                'layout' => $storedLayoutName,
                'route_layout_name' => $layoutName,
                'module' => $moduleIdentifier,
                'plugin' => $pluginIdentifier,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        if (empty($mergedLayout)) {
            return null;
        }

        // 3. meta.seo 확인
        $seoConfig = $mergedLayout['meta']['seo'] ?? null;
        if (! $seoConfig || ! ($seoConfig['enabled'] ?? false)) {
            return null;
        }

        // 4. 확장(모듈/플러그인) 페이지별 SEO 활성화 확인 (레이아웃 toggle_setting 기반)
        if (! $this->toggleEvaluator->isEnabled($moduleIdentifier, $pluginIdentifier, $seoConfig)) {
            return null;
        }

        // 4.5. 템플릿 번역 사전·파이프 로케일 — 초기 상태·데이터소스 인자·computed 를 풀기 **전에** 싣는다(7.2.3).
        //      종전에는 renderFromResolved() 에서 실어, computed 안 `$t('키')` 가 빈 글자였다(모바일 서랍 문서 링크 글자, 공개 #168 실측)
        $this->loadTemplateTranslations($templateIdentifier, $locale);
        $this->evaluator->getPipeRegistry()->setLocale($locale);
        $this->translationsLoadedFor = $templateIdentifier.'|'.$locale;

        // 5. DataSource 호출 (seo.data_sources + initGlobal 데이터소스)
        $seoDataSourceIds = $seoConfig['data_sources'] ?? [];
        $allDataSources = $mergedLayout['data_sources'] ?? [];

        $queryParams = $request->query();

        // 레이아웃 초기 상태를 프론트엔드(TemplateApp)와 동일한 순서로 반영한다:
        // 레이아웃 최상위 initLocal/state·initGlobal(없는 키만) → init_actions setState
        // initActions (camelCase, LayoutService 병합 결과) 또는 init_actions (snake_case, 원본 JSON) 둘 다 지원
        $initActions = $mergedLayout['initActions'] ?? $mergedLayout['init_actions'] ?? [];

        // 데이터소스 엔드포인트/params 표현식이 참조할 수 있도록 _global 을 먼저 구성한다.
        // (예: 검색 결과 엔드포인트의 {{_global.searchActiveTab ?? 'all'}})
        $preContext = [
            'route' => array_merge($routeParams, ['path' => $url]),
            'query' => $queryParams,
            '_global' => $this->buildGlobalContext(),
        ];

        // 레이아웃 최상위 initGlobal → _global (기존 키는 보존)
        foreach ($this->resolveInitStateBlock($mergedLayout['initGlobal'] ?? [], $preContext) as $key => $value) {
            if (! array_key_exists($key, $preContext['_global'])) {
                $preContext['_global'][$key] = $value;
            }
        }

        // init_actions의 setState(target: global) → _global
        $globalFromActions = $this->resolveInitActionState($initActions, 'global', $preContext);

        // target: global 인 setState가 _local 하위 객체를 싣는 경우 _local로 병합
        // (프론트엔드 setGlobalState가 globalState._local을 갱신하는 동작과 동일)
        $localFromGlobalActions = [];
        if (isset($globalFromActions['_local']) && is_array($globalFromActions['_local'])) {
            $localFromGlobalActions = $globalFromActions['_local'];
            unset($globalFromActions['_local']);
        }

        $preContext['_global'] = array_merge($preContext['_global'], $globalFromActions);

        $context = [];
        $degradedSources = [];
        $request->attributes->set('seo_render_degraded', []);
        $request->attributes->set('seo_missing_content', null);
        if (! empty($seoDataSourceIds)) {
            $context = $this->dataSourceResolver->resolve(
                $allDataSources,
                $seoDataSourceIds,
                $routeParams,
                $locale,
                $queryParams,
                $preContext
            );
            // 일시 장애로 대체값을 쓴 데이터 소스 — 저장 경로(SeoMiddleware·SeoCacheRegenerator)가 이 렌더를 캐시에 넣지 않는다
            $degradedSources = $this->dataSourceResolver->degradedDataSources();
            $request->attributes->set('seo_render_degraded', $degradedSources);
            // 없는 문서(404) 또는 옮겨진 문서의 옛 주소 — 저장하지 않고 SeoMiddleware 가 404·301 로 답한다 (7.2.3)
            $request->attributes->set('seo_missing_content', $this->dataSourceResolver->missingContent());
        }

        // route/query/_global 을 데이터소스 결과와 합쳐 렌더 컨텍스트를 구성
        $context['route'] = $preContext['route'];
        $context['query'] = $preContext['query'];
        $context['_global'] = $preContext['_global'];
        // 일시 장애로 받지 못한 데이터 소스 id — 레이아웃이 「받지 못함」을 「없음」과 구분할 수 있게 싣는다. 받은 응답으로 링크를
        // 거르는 화면(없는 문서의 링크 숨김)은 받지 못했을 때 「모두 남김」으로 떨어지는데, 봇 화면은 그 링크를 수집한다.
        // 사람 화면에는 이 키가 없다(받지 못한 응답은 다시 받는다).
        $context['_global']['seoDegradedSources'] = array_values($degradedSources);

        // 레이아웃 최상위 initLocal (없으면 state — 하위 호환) → _local
        // _local 은 데이터소스 결과를 참조할 수 있어야 하므로 호출 이후에 평가한다.
        $local = $this->resolveInitStateBlock(
            $mergedLayout['initLocal'] ?? $mergedLayout['state'] ?? [],
            $context
        );

        $local = array_merge(
            $local,
            $this->resolveInitActionState($initActions, 'local', $context),
            $localFromGlobalActions
        );

        $context['_local'] = $local;

        // 5.1. initGlobal 매핑: 데이터소스 결과를 _global 경로에 주입
        // 프론트엔드에서 data_source의 initGlobal 설정으로 _global에 매핑하는 것과 동일
        $this->applyInitGlobalMapping($allDataSources, $context);

        // 5.2. 훅: 확장이 컨텍스트 데이터를 보강할 수 있는 필터
        // 유즈케이스: 리뷰 플러그인이 reviews_aggregate 주입, 쿠폰 플러그인이 priceValidUntil 보강
        $context = HookManager::applyFilters('core.seo.filter_context', $context, [
            'layoutName' => $layoutName,
            'storedLayoutName' => $storedLayoutName,
            'moduleIdentifier' => $moduleIdentifier,
            'pluginIdentifier' => $pluginIdentifier,
            'routeParams' => $routeParams,
            'locale' => $locale,
        ]);

        // 5.3. computed 속성 해석
        // 프론트엔드에서 TemplateApp.calculateComputed()로 처리하는 것과 동일
        // 결과를 _computed 및 $computed(별칭)에 저장하여 컴포넌트에서 참조 가능
        $computedDefs = $mergedLayout['computed'] ?? [];
        if (! empty($computedDefs)) {
            $computed = $this->resolveComputed($computedDefs, $context);
            $context['_computed'] = $computed;
            $context['$computed'] = $computed;
        }

        // 6.5. 레이아웃명·모듈 식별자를 request attribute로 저장 (SeoMiddleware 의 putWithLayout·통계에 사용)
        //      캐시 항목 이름은 편집기에 보이는 전체 이름이다 — `seo:clear --layout=` 과 레이아웃 저장 시 삭제가 이 이름으로 찾는다
        $request->attributes->set('seo_layout_name', $storedLayoutName);
        $request->attributes->set('seo_module_identifier', $moduleIdentifier);

        // SeoMiddleware가 setLocale() 전에 저장한 기본 로케일 사용
        // (setLocale()이 config('app.locale')을 변경하므로 request attribute로 전달)
        $defaultLocale = $request->attributes->get('seo_default_locale', config('app.locale'));

        // 해석된 컨텍스트로 공통 렌더 파이프라인 위임 (운영/편집기 미리보기 동일 경로).
        return $this->renderFromResolved(
            $mergedLayout,
            $routeParams,
            $url,
            $locale,
            $templateIdentifier,
            $layoutName,
            $moduleIdentifier,
            $pluginIdentifier,
            $context,
            $defaultLocale,
            false,
            $routeTitle,
            $storedLayoutName,
        );
    }

    /**
     * 이미 해석된 컨텍스트로 SEO HTML 을 렌더링합니다.
     *
     * render(Request) 가 URL 매핑·data_sources fetch·_global/_local/computed 해석까지
     * 마친 뒤 호출하는 공통 파이프라인(번역 로드 → htmlMapper 설정 → vars/_seo →
     * meta cascade·훅 → bodyHtml → seo.blade 조립). 편집기 봇 미리보기는 실 fetch
     * 대신 샘플 컨텍스트를 시드해 이 메서드를 직접 호출, 운영과 byte 동등한 HTML 을 얻는다.
     *
     * @param  array  $mergedLayout  병합된 레이아웃 JSON (meta.seo/components/computed 포함)
     * @param  array  $routeParams  라우트 파라미터
     * @param  string  $url  요청 URL 경로 (canonical/hreflang 생성)
     * @param  string  $locale  렌더 로케일
     * @param  string  $templateIdentifier  편집/렌더 대상 템플릿 식별자
     * @param  string  $layoutName  레이아웃명
     * @param  string|null  $moduleId  소속 모듈 식별자
     * @param  string|null  $pluginId  소속 플러그인 식별자
     * @param  array  $context  해석된 데이터 컨텍스트 (route/query/_global/_local/_computed 포함)
     * @param  string|null  $defaultLocale  canonical 기본 로케일 (null 이면 config('app.locale'))
     * @param  bool  $seoOnly  true 면 SEO 메타 HTML 만 렌더(bodyHtml 생략 — 편집기 미리보기용)
     * @param  mixed  $routeTitle  라우트 meta.title — 다른 제목 단계가 모두 빌 때 쓰는 마지막 대체(null 이면 쓰지 않음)
     * @param  string|null  $storedLayoutName  DB·편집기 전체 레이아웃 이름 — 훅 컨텍스트 `storedLayoutName` (null 이면 $layoutName)
     * @return string|null 렌더링된 HTML
     */
    public function renderFromResolved(
        array $mergedLayout,
        array $routeParams,
        string $url,
        string $locale,
        string $templateIdentifier,
        string $layoutName,
        ?string $moduleId,
        ?string $pluginId,
        array $context,
        ?string $defaultLocale = null,
        bool $seoOnly = false,
        mixed $routeTitle = null,
        ?string $storedLayoutName = null,
    ): ?string {
        $storedLayoutName ??= $layoutName;
        // 편집기 봇 미리보기는 render() 를 거치지 않고 이 메서드를 바로 부른다 — 진단 레이아웃 이름을 여기서도 건다(7.2.3)
        ExpressionDiagnostics::instance()->setLayout($storedLayoutName);
        $moduleIdentifier = $moduleId;
        $pluginIdentifier = $pluginId;
        $seoConfig = $mergedLayout['meta']['seo'] ?? [];

        // SEO 비활성(meta.seo 없음 또는 enabled=false) → null (render() 단계3 게이트와 동일).
        // render() 는 이미 통과 후 호출하므로 무영향, 편집기 봇 미리보기는 이 게이트로 enabled=false→null.
        if (! $seoConfig || ! ($seoConfig['enabled'] ?? false)) {
            return null;
        }

        // 5.5. 템플릿 번역 데이터 로드 ($t: 키 해석용) + 파이프 로케일 설정
        // render() 가 이번 렌더를 위해 이미 실었으면 다시 싣지 않는다(7.2.3 — 초기 상태·computed 앞에서 실음)
        if ($this->translationsLoadedFor !== $templateIdentifier.'|'.$locale) {
            $this->loadTemplateTranslations($templateIdentifier, $locale);
            $this->evaluator->getPipeRegistry()->setLocale($locale);
        }
        $this->translationsLoadedFor = null;

        // 5.8. 템플릿 SEO 설정 로드 (component_map, render_modes, self_closing)
        $seoTemplateConfig = $this->seoConfigMerger->getMergedConfig($templateIdentifier);
        if (! empty($seoTemplateConfig['component_map'])) {
            $this->htmlMapper->setComponentMap($seoTemplateConfig['component_map']);
        }
        if (! empty($seoTemplateConfig['render_modes'])) {
            $this->htmlMapper->setRenderModes($seoTemplateConfig['render_modes']);
        }
        if (! empty($seoTemplateConfig['self_closing'])) {
            $this->htmlMapper->setSelfClosing($seoTemplateConfig['self_closing']);
        }
        if (! empty($seoTemplateConfig['text_props'])) {
            $this->htmlMapper->setTextProps($seoTemplateConfig['text_props']);
        }
        if (! empty($seoTemplateConfig['attr_map'])) {
            $this->htmlMapper->setAttrMap($seoTemplateConfig['attr_map']);
        }
        if (! empty($seoTemplateConfig['allowed_attrs'])) {
            $this->htmlMapper->setAllowedAttrs($seoTemplateConfig['allowed_attrs']);
        }
        if (! empty($seoTemplateConfig['seo_overrides'])) {
            $this->evaluator->setSeoOverrides($seoTemplateConfig['seo_overrides']);
        }

        // 5.9. _global 표현식 해석 콜백 설정 (navigate 링크 생성용)
        $this->htmlMapper->setGlobalResolver(function (string $globalExpr): ?string {
            // _global.modules?.['module-id']?.key ?? 'default' 패턴
            if (preg_match("/modules\\?\\.\\['([^']+)'\\]\\?\\.([\\w?.]+)\\s*\\?\\?\\s*'(.+?)'/", $globalExpr, $matches)) {
                $moduleId = $matches[1];
                $settingKey = str_replace('?.', '.', $matches[2]);
                $default = $matches[3];

                return g7_module_settings($moduleId, $settingKey) ?? $default;
            }

            // _global.modules?.['module-id']?.key 패턴 (fallback 없음)
            if (preg_match("/modules\\?\\.\\['([^']+)'\\]\\?\\.([\\w?.]+)/", $globalExpr, $matches)) {
                $moduleId = $matches[1];
                $settingKey = str_replace('?.', '.', $matches[2]);

                return g7_module_settings($moduleId, $settingKey);
            }

            // _global.plugins?.['plugin-id']?.key ?? 'default' 패턴
            if (preg_match("/plugins\\?\\.\\['([^']+)'\\]\\?\\.([\\w?.]+)\\s*\\?\\?\\s*'(.+?)'/", $globalExpr, $matches)) {
                $pluginId = $matches[1];
                $settingKey = str_replace('?.', '.', $matches[2]);
                $default = $matches[3];

                return g7_plugin_settings($pluginId, $settingKey) ?? $default;
            }

            // _global.plugins?.['plugin-id']?.key 패턴 (fallback 없음)
            if (preg_match("/plugins\\?\\.\\['([^']+)'\\]\\?\\.([\\w?.]+)/", $globalExpr, $matches)) {
                $pluginId = $matches[1];
                $settingKey = str_replace('?.', '.', $matches[2]);

                return g7_plugin_settings($pluginId, $settingKey);
            }

            return null;
        });

        // 5.95. meta.seo.vars를 해석하여 ComponentHtmlMapper에 전달 (format 모드용)
        $seoVarsDecl = $seoConfig['vars'] ?? [];
        $resolvedVars = ! empty($seoVarsDecl)
            ? $this->resolveSeoVars($seoVarsDecl, $context, $moduleIdentifier, $pluginIdentifier)
            : [];
        // vars 가 없는 화면도 비운다 — 매퍼는 렌더러와 함께 재사용되므로(캐시 재굽기 순회) 앞 화면의 vars 가 남으면 안 된다
        $this->htmlMapper->setSeoVars($resolvedVars);

        // 5.96. meta.seo.extensions 기반 _seo context 주입
        // extensions 배열에 선언된 확장의 seoVariables()를 수집하고
        // 자동 해석 변수(setting/core_setting/query/route) + data 변수(vars 매핑)를 처리하여
        // 설정 템플릿(meta_{page_type}_title/description)에 적용한 결과를 _seo.{page_type}에 주입
        $this->resolveSeoContext($seoConfig, $context, $routeParams, $resolvedVars);

        // 6. SeoMetaResolver로 3계층 캐스케이드 메타 해석 (배열 형태)
        $meta = $this->metaResolver->resolve($seoConfig, $context, $moduleIdentifier, $pluginIdentifier, $routeParams, $routeTitle);

        // 6.05. $meta 가 신구 양식 모두 처리 가능하도록 og/twitter/structured_data 키 정규화
        // (구버전 Mock/Stub 호환 — 키 없으면 빈 배열로 보강)
        $meta['og'] = is_array($meta['og'] ?? null) ? $meta['og'] : [];
        $meta['twitter'] = is_array($meta['twitter'] ?? null) ? $meta['twitter'] : [];
        $meta['structured_data'] = $meta['structured_data'] ?? null;

        // 6.06. 모듈/플러그인 declaration 캐스케이드:
        //   코어설정 < 모듈/플러그인 declaration < 레이아웃 override < hook
        // resolveOgData 는 이미 (코어설정 + 레이아웃) 을 처리한 결과를 반환했으므로,
        // 모듈 declaration 은 "레이아웃에서 비어있는 키" 만 채우는 fallback 으로 적용한다.
        $pageType = $seoConfig['page_type'] ?? null;
        $extensions = $seoConfig['extensions'] ?? [];
        if ($pageType && ! empty($extensions)) {
            $extOg = [];
            $extTwitter = [];
            $extStructured = null;

            foreach ($extensions as $extDef) {
                $extType = $extDef['type'] ?? null;
                $extId = $extDef['id'] ?? null;
                if (! $extType || ! $extId) {
                    continue;
                }
                $extInstance = $this->getExtensionInstance($extType, $extId);
                if (! $extInstance) {
                    continue;
                }

                // 원천봉쇄: 한 모듈/플러그인의 declaration throw 가 전체 SEO 렌더를 망치지 않도록 격리.
                // 다국어 JSON array 캐스팅 같은 모듈 내부 회귀가 SPA fallback 까지 가지 않고 부분 누락만 발생.
                $extOg = $this->mergeOgData($extOg, $this->safeInvokeExtensionMethod(
                    $extInstance, 'seoOgDefaults', [$pageType, $context, $routeParams], $extType, $extId
                ));
                $extTwitter = $this->mergeTwitterData($extTwitter, $this->safeInvokeExtensionMethod(
                    $extInstance, 'seoTwitterDefaults', [$pageType, $context, $routeParams], $extType, $extId
                ));

                $declared = $this->safeInvokeExtensionMethod(
                    $extInstance, 'seoStructuredData', [$pageType, $context, $routeParams], $extType, $extId
                );
                if (! empty($declared)) {
                    $extStructured = $declared; // 마지막 확장이 우선 (배열 보유 시)
                }
            }

            // 레이아웃 비어있는 og 필드만 모듈 declaration 으로 채움 (레이아웃 override 우선)
            $cascadeChanged = false;
            if (! empty($extOg)) {
                $meta['og'] = $this->fillEmptyKeys($meta['og'], $extOg);
                $cascadeChanged = true;
            }
            if (! empty($extTwitter)) {
                $meta['twitter'] = $this->fillEmptyKeys($meta['twitter'], $extTwitter);
                $cascadeChanged = true;
            }
            // structured_data: 레이아웃 미선언 시 모듈 declaration 사용
            if ($meta['structured_data'] === null && $extStructured !== null) {
                $meta['structured_data'] = $extStructured;
                $cascadeChanged = true;
            }

            // 회귀: SeoMetaResolver.resolve() 가 layout-only og 로 미리 만든 ogTags/twitterTags/jsonLd 가
            // 모듈 declaration cascade 결과를 반영 못해 og:image 등이 누락됨 → cascade 후 즉시 재렌더.
            if ($cascadeChanged) {
                $meta['ogTags'] = $this->metaResolver->renderOgHtml($meta['og']);
                $meta['twitterTags'] = $this->metaResolver->renderTwitterHtml($meta['twitter']);
                $meta['jsonLd'] = $this->metaResolver->renderStructuredJson($meta['structured_data']);
            }
        }

        $hookCtx = [
            'layoutName' => $layoutName,
            'storedLayoutName' => $storedLayoutName,
            'moduleIdentifier' => $moduleIdentifier,
            'pluginIdentifier' => $pluginIdentifier,
            'context' => $context,
            'locale' => $locale,
            'pageType' => $pageType,
        ];

        // 6.1. 분기별 훅: og / twitter / structured_data 각각 가로채서 수정 가능
        // 빈 배열/null 인 경우 hook 으로 청취자가 새 데이터 주입 가능하도록 호출은 항상 수행.
        $ogBefore = $meta['og'];
        $twitterBefore = $meta['twitter'];
        $structuredBefore = $meta['structured_data'];

        $meta['og'] = HookManager::applyFilters('core.seo.filter_og_data', $meta['og'], $hookCtx);
        $meta['twitter'] = HookManager::applyFilters('core.seo.filter_twitter_data', $meta['twitter'], $hookCtx);
        $meta['structured_data'] = HookManager::applyFilters('core.seo.filter_structured_data', $meta['structured_data'], $hookCtx);

        // 6.15. og/twitter/structured 가 hook 으로 변경되었거나 원본이 비어있지 않을 때만 재렌더.
        // (mock 테스트 호환: 비어있고 hook 도 변경 안 했으면 기존 ogTags/jsonLd 문자열 유지)
        if (! empty($meta['og']) && $meta['og'] !== $ogBefore) {
            $meta['ogTags'] = $this->metaResolver->renderOgHtml($meta['og']);
        } elseif (! empty($meta['og']) && ! isset($meta['ogTags'])) {
            $meta['ogTags'] = $this->metaResolver->renderOgHtml($meta['og']);
        }
        if (! empty($meta['twitter']) && $meta['twitter'] !== $twitterBefore) {
            $meta['twitterTags'] = $this->metaResolver->renderTwitterHtml($meta['twitter']);
        } elseif (! empty($meta['twitter']) && ! isset($meta['twitterTags'])) {
            $meta['twitterTags'] = $this->metaResolver->renderTwitterHtml($meta['twitter']);
        }
        if ($meta['structured_data'] !== null && $meta['structured_data'] !== $structuredBefore) {
            $meta['jsonLd'] = $this->metaResolver->renderStructuredJson($meta['structured_data']);
        } elseif ($meta['structured_data'] !== null && ! isset($meta['jsonLd'])) {
            $meta['jsonLd'] = $this->metaResolver->renderStructuredJson($meta['structured_data']);
        }

        // 6.2. 통합 훅: 모든 분기 결합 후 최종 메타 수정
        $metaBeforeFilter = $meta;
        $meta = HookManager::applyFilters('core.seo.filter_meta', $meta, $hookCtx);

        // 6.25. filter_meta 가 og/twitter/structured 배열을 수정했을 수 있으므로 변경된 것만 재렌더
        if (is_array($meta['og'] ?? null) && ! empty($meta['og']) && $meta['og'] !== ($metaBeforeFilter['og'] ?? null)) {
            $meta['ogTags'] = $this->metaResolver->renderOgHtml($meta['og']);
        }
        if (is_array($meta['twitter'] ?? null) && ! empty($meta['twitter']) && $meta['twitter'] !== ($metaBeforeFilter['twitter'] ?? null)) {
            $meta['twitterTags'] = $this->metaResolver->renderTwitterHtml($meta['twitter']);
        }
        if (array_key_exists('structured_data', $meta) && $meta['structured_data'] !== ($metaBeforeFilter['structured_data'] ?? null)) {
            $meta['jsonLd'] = $this->metaResolver->renderStructuredJson($meta['structured_data']);
        }

        // 7. ComponentHtmlMapper로 components → HTML 변환
        // seoOnly(봇 미리보기)면 body 컴포넌트 마크업은 SEO 설정 산출물이 아니므로
        // 계산 자체를 생략한다(SEO 전용 블레이드는 bodyHtml 미사용).
        $bodyHtml = '';
        $components = $mergedLayout['components'] ?? [];
        if (! $seoOnly && ! empty($components)) {
            try {
                $bodyHtml = $this->htmlMapper->render($components, $context, $this->evaluator);
            } catch (\Throwable $e) {
                Log::warning('[SEO] Component rendering failed', [
                    'layout' => $layoutName,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // 8. seo.blade.php로 최종 HTML 조립
        // render(Request) 가 seo_default_locale request attribute 에서 추출해 전달(편집기
        // 미리보기는 null → config('app.locale') 폴백).
        $defaultLocale = $defaultLocale ?? config('app.locale');
        // 요청 Host 가 아니라 사이트 주소 기준 — 위조 Host 로 그린 canonical 이 캐시에 남아
        // 정상 방문자에게 나가던 경로를 막는다(SeoUrl 참고).
        // 하위 폴더 마운트 루트는 끝 슬래시 형태가 정본이다(SeoUrl::canonical) — 접힌 주소는 웹서버가 301 로 돌려보낸다.
        $canonicalUrl = $locale === $defaultLocale
            ? SeoUrl::canonical($url)
            : SeoUrl::canonical($url).'?locale='.$locale;
        $ogUrl = '<meta property="og:url" content="'.e($canonicalUrl).'">'."\n";

        // hreflang 태그 생성 (다국어 SEO)
        $hreflangTags = $this->buildHreflangTags($url, $defaultLocale);

        // stylesheets: 템플릿 자체 CSS + seo-config.json 선언 stylesheets 병합
        $templateCssUrls = $this->getTemplateCssUrls($templateIdentifier);
        $configStylesheets = $this->resolveConfigStylesheets(
            $seoTemplateConfig['stylesheets'] ?? [],
            $templateIdentifier
        );
        $allStylesheets = array_merge($templateCssUrls, $configStylesheets);
        // 확장 CSS — 확장 화면 스타일은 확장이 자기 CSS 로 공급한다. 템플릿 CSS 뒤(의미 클래스 층 선언 뒤)에
        // 모듈 번들 → 플러그인 번들 → 템플릿의 확장 CSS 덮기 파일 순서로 싣는다(사용자 화면과 같은 순서).
        $extensionStylesheets = $this->getExtensionCssUrls($templateIdentifier);

        // og:locale — 필터(`filter_og_data`·`filter_meta`)를 거친 og.locale 을 낸다. og 가 비면 현재 언어의 지역 붙은 형식.
        // `<html lang>` 은 `locale` 그대로라 확장이 og:locale 을 바꿔도 문서 언어가 틀어지지 않는다(공개 #172).
        $ogData = is_array($meta['og'] ?? null) ? $meta['og'] : [];
        $ogLocale = is_string($ogData['locale'] ?? null) && $ogData['locale'] !== ''
            ? $ogData['locale']
            : LocaleTag::ogLocale($locale);
        $ogLocaleAlternates = array_key_exists('locale_alternate', $ogData)
            ? array_values(array_filter((array) $ogData['locale_alternate'], fn ($v) => is_string($v) && $v !== '' && $v !== $ogLocale))
            : LocaleTag::ogLocaleAlternates($ogLocale, (array) config('app.supported_locales', []));

        $viewData = [
            'locale' => $locale,
            'ogLocale' => $ogLocale,
            'ogLocaleAlternates' => $ogLocaleAlternates,
            // filter_meta 의 extraMetaTags(구조화 meta·link 목록) — 셸 head 슬롯과 같은 허용 규칙으로 걸러 출력한다
            'extraMetaTags' => ShellHeadTags::render(ShellHeadTags::normalize(is_array($meta['extraMetaTags'] ?? null) ? $meta['extraMetaTags'] : [])),
            'title' => $meta['title'],
            // filter 훅이 title 을 바꿨을 수 있으므로 최종 title 기준으로 접미사를 조립한다 — 사람 탭 제목(엔진
            // DocumentTitle)과 같은 규칙(SeoTitleRule): TrimStrings 로 지워진 선행 공백 복원, 빈 제목의 매달린 구분자 제거,
            // 제목이 이미 「구분자 + 사이트 이름」으로 끝나면 다시 붙이지 않음
            'titleSuffix' => $this->composeTitleSuffix((string) ($meta['title'] ?? ''), $meta['titleSuffix'] ?? ''),
            'description' => $meta['description'],
            'keywords' => $meta['keywords'],
            'canonicalUrl' => $canonicalUrl,
            'hreflangTags' => $hreflangTags,
            'ogTags' => $meta['ogTags'].'    '.$ogUrl,
            'twitterTags' => $meta['twitterTags'] ?? '',
            'jsonLd' => $meta['jsonLd'],
            'bodyHtml' => $bodyHtml,
            'googleAnalyticsId' => $meta['googleAnalyticsId'],
            'googleVerification' => $meta['googleVerification'],
            'naverVerification' => $meta['naverVerification'],
            'stylesheets' => $allStylesheets,
            'extensionStylesheets' => $extensionStylesheets,
            // 봇 화면은 라이트로 그린다 — 확장 CSS 는 이 중립 표식만 본다
            'colorScheme' => 'light',
            'extraHeadTags' => '',
            'extraBodyEnd' => '',
            'generatorTag' => g7_meta_generator_tag(),
            // 파비콘 — 렌더 중인 사용자 템플릿의 설정 기준(SPA 셸과 같은 우선순위). 필터 훅 앞에 두어 확장이 바꿀 수 있다.
            'faviconTags' => g7_favicon_tags('user', $templateIdentifier),
        ];

        // 8.1. 훅: 확장이 View 변수를 추가/수정할 수 있는 필터
        // 유즈케이스: Analytics 플러그인이 extraHeadTags에 추적 스크립트, PWA 플러그인이 manifest 링크 주입
        $viewData = HookManager::applyFilters('core.seo.filter_view_data', $viewData, [
            'layoutName' => $layoutName,
            'storedLayoutName' => $storedLayoutName,
            'moduleIdentifier' => $moduleIdentifier,
            'pluginIdentifier' => $pluginIdentifier,
        ]);

        // seoOnly 면 SEO 설정 산출물만 담은 전용 블레이드로 렌더한다(body/CSS/시스템 기본
        // 메타는 SEO 설정 산출물이 아니라 미포함). 운영은 종전 seo 블레이드(완성 HTML) 그대로.
        if (! $seoOnly) {
            return View::make('seo', $viewData)->render();
        }

        // 봇 미리보기 표시용 정돈 — Blade 의 @if/문자열 연결로 생기는 빈 줄·과도 들여쓰기를 정리해
        // 읽기 좋게 만든다("모양이 예쁘지 않다"). 산출물 자체는 불변, 표시 공백만 다듬는다.
        return $this->tidyPreviewHtml(View::make('seo-preview', $viewData)->render());
    }

    /**
     * 봇 미리보기 HTML 을 JSON 직렬화 안전하게 정화합니다(산출물 그대로 표시).
     *
     * 산출물(seo-preview 블레이드 출력)을 거의 그대로 내보내되, JsonResponse 직렬화가 깨지지 않도록
     * 유효하지 않은 UTF-8 바이트만 제거한다(Malformed UTF-8 → Server Error 방지). 들여쓰기·줄바꿈
     * 정돈(코드 편집기 수준 포맷)은 산출물 생성부에서 다룰 후속 작업 — 여기서 후가공하지 않는다.
     *
     * @param  string  $html  seo-preview 블레이드 렌더 결과
     * @return string 정화된 HTML
     */
    private function tidyPreviewHtml(string $html): string
    {
        // 유효 UTF-8 보장 — 깨진 바이트 제거(JSON 직렬화 안전). 산출물 내용은 그대로 둔다.
        return Utf8::scrub($html);
    }

    /**
     * 최종 제목 뒤에 붙일 접미사를 제목 규칙(SeoTitleRule)으로 조립합니다.
     *
     * 접미사 원값이 비면 ` - {site_name}` 을 쓰고, 제목이 이미 접미사나 「구분자 + 사이트 이름」으로 끝나면 붙이지 않는다.
     *
     * @param  string  $title  filter 훅을 거친 최종 제목
     * @param  mixed  $rawSuffix  접미사 원값 (filter 훅이 바꿨을 수 있음 — 다국어 배열 허용)
     * @return string 제목 뒤에 이을 글자
     */
    private function composeTitleSuffix(string $title, mixed $rawSuffix): string
    {
        $siteName = trim($this->resolveLocalizedValue(g7_core_settings('general.site_name', '')));

        return SeoTitleRule::composeSuffix($title, SeoTitleRule::assembleSuffix($this->resolveLocalizedValue($rawSuffix), $siteName), $siteName);
    }

    /**
     * meta.seo.vars 선언을 해석합니다.
     *
     * $core_settings:, $module_settings:, $plugin_settings:, $query: 접두사를 해석하고,
     * 그 외 표현식은 ExpressionEvaluator로 평가합니다.
     * $module_settings:MODULE_ID:key 형식으로 명시적 모듈 지정도 지원합니다.
     *
     * @param  array  $varsDecl  변수 선언 (키 → 표현식)
     * @param  array  $context  데이터 컨텍스트
     * @param  string|null  $moduleIdentifier  모듈 식별자
     * @param  string|null  $pluginIdentifier  플러그인 식별자
     * @return array 해석된 변수 (키 → 값)
     */
    private function resolveSeoVars(array $varsDecl, array $context, ?string $moduleIdentifier, ?string $pluginIdentifier = null): array
    {
        $resolved = [];

        foreach ($varsDecl as $name => $expr) {
            // 글자가 아닌 선언(배열 등)은 식이 아니다 — 종전 (string) 캐스팅은 배열에서 예외를 내 봇 화면 전체를 포기했다(7.2.3)
            if (! is_string($expr)) {
                $resolved[$name] = is_scalar($expr) ? $this->evaluator->stringify($expr) : '';

                continue;
            }

            // 설정값이 다국어 JSON 배열일 수 있으므로 resolveLocalizedValue 헬퍼 통과
            if (str_starts_with($expr, '$module_settings:')) {
                $rest = substr($expr, strlen('$module_settings:'));
                [$effectiveModuleId, $key] = $this->toggleEvaluator->parseExtensionSettingsKey($rest, $moduleIdentifier);
                if ($effectiveModuleId) {
                    $resolved[$name] = $this->resolveLocalizedValue(g7_module_settings($effectiveModuleId, $key, ''));
                } else {
                    $resolved[$name] = ExpressionDiagnostics::instance()->withSource('vars.'.$name, fn () => $this->evaluator->evaluate($expr, $context));
                }
            } elseif (str_starts_with($expr, '$plugin_settings:')) {
                $rest = substr($expr, strlen('$plugin_settings:'));
                [$effectivePluginId, $key] = $this->toggleEvaluator->parseExtensionSettingsKey($rest, $pluginIdentifier);
                if ($effectivePluginId) {
                    $resolved[$name] = $this->resolveLocalizedValue(g7_plugin_settings($effectivePluginId, $key, ''));
                } else {
                    $resolved[$name] = ExpressionDiagnostics::instance()->withSource('vars.'.$name, fn () => $this->evaluator->evaluate($expr, $context));
                }
            } elseif (str_starts_with($expr, '$core_settings:')) {
                $key = substr($expr, strlen('$core_settings:'));
                $resolved[$name] = $this->resolveLocalizedValue(g7_core_settings($key, ''));
            } elseif (str_starts_with($expr, '$query:')) {
                $key = substr($expr, strlen('$query:'));
                $resolved[$name] = $this->resolveLocalizedValue(request()->query($key, ''));
            } else {
                $resolved[$name] = ExpressionDiagnostics::instance()->withSource('vars.'.$name, fn () => $this->evaluator->evaluate($expr, $context));
            }
        }

        return $resolved;
    }

    /**
     * 템플릿 번역 데이터를 로드하여 ExpressionEvaluator에 설정합니다.
     *
     * @param  string  $templateIdentifier  템플릿 식별자
     * @param  string  $locale  로케일
     * @return void 반환값 없음
     */
    private function loadTemplateTranslations(string $templateIdentifier, string $locale): void
    {
        try {
            $result = $this->templateService->getLanguageDataWithModules($templateIdentifier, $locale);

            if ($result['success'] && ! empty($result['data'])) {
                $this->evaluator->setTranslations($result['data']);
            }
        } catch (\Throwable $e) {
            Log::debug('[SEO] Template translation load failed', [
                'template' => $templateIdentifier,
                'locale' => $locale,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * `seo-config.json` 의 stylesheets 선언을 실제 URL 로 해석합니다.
     *
     * 절대 URL(`http://`·`https://`·`//`)이나 `/` 로 시작하는 경로는 그대로 쓴다.
     * 그 외 값은 **템플릿이 자체 제공하는 자산의 `dist/` 이하 경로**로 보고 자산 URL 을
     * 만든다 — 봇이 보는 화면도 사용자 화면과 같은 자산을 같은 origin 에서 받아야 한다.
     *
     * 정적 게시 경로는 쓰지 않는다(`allowStatic: false`). SEO 페이지는 캐시에 오래
     * 남는데, 정적 게시본은 GC(현재+직전 1개 보존) 대상이라 캐시된 HTML 이 사라진
     * 버전 디렉토리를 가리키게 된다.
     *
     * @param  array<int, mixed>  $stylesheets  선언 목록
     * @param  string  $templateIdentifier  템플릿 식별자
     * @return array<int, string> 해석된 URL 목록
     */
    private function resolveConfigStylesheets(array $stylesheets, string $templateIdentifier): array
    {
        $resolved = [];

        foreach ($stylesheets as $stylesheet) {
            if (! is_string($stylesheet) || $stylesheet === '') {
                continue;
            }

            if (preg_match('#^(https?:)?//#i', $stylesheet) === 1 || str_starts_with($stylesheet, '/')) {
                $resolved[] = $stylesheet;

                continue;
            }

            $resolved[] = AssetUrl::templateAsset($templateIdentifier, $stylesheet, null, false);
        }

        return $resolved;
    }

    /**
     * 템플릿 디렉토리의 절대 경로를 반환합니다.
     *
     * 테스트가 임시 디렉토리를 템플릿 루트로 쓸 수 있도록 분리한 seam 이다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return string 템플릿 루트 절대 경로
     */
    protected function templateRootPath(string $identifier): string
    {
        return base_path("templates/{$identifier}");
    }

    /**
     * 확장 CSS URL 목록을 반환합니다 — 모듈 번들 → 플러그인 번들 → 템플릿 확장 CSS 덮기 파일.
     *
     * 정적 게시본 경로는 쓰지 않는다 — 이 URL 은 캐시 버전이 키에 없는 SEO 캐시 HTML 에 박제되고,
     * 정적 디렉토리는 GC 로 사라질 수 있다(`getTemplateCssUrls` 와 같은 이유). 버전 쿼리도 붙이지 않는다.
     *
     * @param  string  $templateIdentifier  템플릿 식별자
     * @return array<int, string> URL 목록
     */
    private function getExtensionCssUrls(string $templateIdentifier): array
    {
        $urls = [];
        $versions = [];

        try {
            foreach ([['modules', $this->moduleManager->getActiveModules()], ['plugins', $this->pluginManager->getActivePlugins()]] as [$type, $extensions]) {
                $hasCss = false;
                foreach ($extensions as $extension) {
                    $versions[$extension->getIdentifier()] = (string) $extension->getVersion();
                    $hasCss = $hasCss || ! empty($extension->getAssets()['css'] ?? null);
                }
                if ($hasCss) {
                    $urls[] = AssetUrl::extensionBundle($type, 'css', allowStatic: false);
                }
            }

            $root = $this->templateRootPath($templateIdentifier);
            $manifest = is_file($root.'/template.json') ? json_decode((string) file_get_contents($root.'/template.json'), true) : null;
            if (is_array($manifest)) {
                foreach ((new ExtensionCssOverrideResolver)->resolve($templateIdentifier, $manifest, $root, $versions) as $override) {
                    $urls[] = AssetUrl::templateAsset($templateIdentifier, $override['path'], allowStatic: false);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('SEO extension CSS collection failed: '.$e->getMessage());
        }

        return $urls;
    }

    /**
     * 템플릿의 CSS 에셋 URL 목록을 반환합니다.
     *
     * template.json의 assets.css 경로를 서빙 URL로 변환합니다.
     * 예: "dist/css/components.css" → "/api/templates/assets/{id}/css/components.css"
     *
     * `assets.css` 는 **선언**일 뿐이라 산출물이 없을 수 있다. 없는 경로를 그대로 링크하면
     * 봇 화면에서만 404 가 나고 일반 화면에는 흔적이 없다 — 서버 로그에도 남지 않아
     * 운영자가 알 방법이 없다. 그래서 파일이 실재하는 경로만 싣는다(0바이트는 정상).
     *
     * @param  string  $templateIdentifier  템플릿 식별자
     * @return array CSS URL 배열
     */
    private function getTemplateCssUrls(string $templateIdentifier): array
    {
        $templateRoot = $this->templateRootPath($templateIdentifier);
        $templateJsonPath = $templateRoot.'/template.json';
        if (! file_exists($templateJsonPath)) {
            return [];
        }

        $templateJson = json_decode(file_get_contents($templateJsonPath), true);
        if (! is_array($templateJson)) {
            return [];
        }

        $cssPaths = $templateJson['assets']['css'] ?? [];
        if (empty($cssPaths)) {
            return [];
        }

        $urls = [];
        foreach ($cssPaths as $cssPath) {
            // 선언한 파일이 실재할 때만 링크한다 — 없는 경로의 <link> 는 봇 화면에서만
            // 404 가 되고 어디에도 흔적을 남기지 않는다
            if (! is_file($templateRoot.'/'.$cssPath)) {
                continue;
            }

            // dist/ 접두사 제거 (서빙 경로에서는 dist가 자동 추가됨)
            $servePath = preg_replace('#^dist/#', '', $cssPath);

            // 정적 게시본(bake) 경로 금지 — 이 URL 은 SeoCacheManager(`seo.page.*`,
            // 키에 cache_version 미포함)에 캐시된 HTML 에 박제되는데, 정적 디렉토리는
            // GC 가 현재+직전 1개만 보존해 캐시 수명 안에 404 가 될 수 있다. SEO HTML 은
            // asset-url-recovery 파샬도 없어 자가 복구가 불가하므로 무버전 API URL 고정.
            $urls[] = AssetUrl::templateAsset($templateIdentifier, $servePath, allowStatic: false);
        }

        return $urls;
    }

    /**
     * 다국어 hreflang 태그를 생성합니다.
     *
     * supported_locales를 순회하며 각 로케일별 alternate 태그를 생성합니다.
     * 기본 로케일은 쿼리 파라미터 없는 clean URL, 비기본은 ?locale=xx를 포함합니다.
     * x-default는 기본 로케일 URL(파라미터 없음)을 가리킵니다.
     *
     * @param  string  $url  요청 경로 (예: /products/123)
     * @param  string  $defaultLocale  기본 로케일
     * @return string hreflang 태그 HTML
     */
    private function buildHreflangTags(string $url, string $defaultLocale): string
    {
        $supportedLocales = config('app.supported_locales', [$defaultLocale]);

        // 로케일이 1개뿐이면 hreflang 불필요
        if (count($supportedLocales) <= 1) {
            return '';
        }

        $baseUrl = SeoUrl::canonical($url);
        $tags = '';

        foreach ($supportedLocales as $loc) {
            $href = $loc === $defaultLocale
                ? $baseUrl
                : $baseUrl.'?locale='.$loc;
            $tags .= '    <link rel="alternate" hreflang="'.e($loc).'" href="'.e($href).'">'."\n";
        }

        // x-default = 기본 로케일 URL (파라미터 없음)
        $tags .= '    <link rel="alternate" hreflang="x-default" href="'.e($baseUrl).'">'."\n";

        return $tags;
    }

    /**
     * SEO 렌더링용 _global 컨텍스트를 구성합니다.
     *
     * 프론트엔드에서 window.G7Config로 주입되는 설정을
     * 서버사이드 SEO 렌더링에서도 동일하게 제공합니다.
     *
     * @return array _global 컨텍스트 배열
     */
    private function buildGlobalContext(): array
    {
        $global = [];

        // settings: SettingsService에서 프론트엔드용 설정 로드
        try {
            $global['settings'] = $this->settingsService->getFrontendSettings();
        } catch (\Throwable $e) {
            Log::warning('[SEO] Failed to load frontend settings', ['error' => $e->getMessage()]);
            $global['settings'] = [];
        }

        // 코어 설정에서 사이트 기본 정보 주입 (structured_data 등에서 참조).
        // site_name 이 다국어 JSON array 일 수 있으므로 resolveLocalizedValue 로 현재 로케일
        // string 을 추출한다 (공개#49 — OG 경로와 동일 처리. JSON-LD WebSite.name·모듈 title 의
        // {{_global.site_name}}/{site_name} 치환이 array 로 깨지던 비일관성 해소).
        $global['site_name'] = $this->resolveLocalizedValue(g7_core_settings('general.site_name', ''));
        $global['site_url'] = g7_core_settings('general.site_url', SeoUrl::absolute('/'));

        // modules: 모듈별 설정 (config에서 로드)
        $global['modules'] = config('g7_settings.modules', []);

        // plugins: 플러그인별 설정
        try {
            $global['plugins'] = $this->pluginSettingsService->getAllActiveSettings();
        } catch (\Throwable $e) {
            Log::warning('[SEO] Failed to load plugin settings', ['error' => $e->getMessage()]);
            $global['plugins'] = [];
        }

        // templateSettings: 활성 사용자 템플릿 공개 설정 — SPA 셸의 `_global.templateSettings` 와 같은 값
        try {
            $global['templateSettings'] = app(TemplateSettingsService::class)->getActiveFrontendSettings('user');
        } catch (\Throwable $e) {
            Log::warning('[SEO] Failed to load template settings', ['error' => $e->getMessage()]);
            $global['templateSettings'] = [];
        }

        // activeModules / activePlugins: 활성 확장 식별자 목록 — 사용자 화면의 G7Config.activeModules·activePlugins
        // 와 같은 출처(ModuleManager::getActiveModules / PluginManager::getActivePlugins)다. 레이아웃 가드
        // `{{_global.activeModules?.includes('id') ?? true}}` 가 봇 화면에서도 같은 답을 내야 꺼진 모듈의 링크·
        // 데이터소스 호출이 빠진다. 목록을 못 구하면 키를 싣지 않는다 — 가드는 「켜짐」으로 본다(engine-v1.84.0).
        foreach ([
            'activeModules' => fn () => $this->moduleManager->getActiveModules(),
            'activePlugins' => fn () => $this->pluginManager->getActivePlugins(),
        ] as $key => $resolver) {
            try {
                $global[$key] = $this->extensionIdentifiers($resolver());
            } catch (\Throwable $e) {
                Log::warning('[SEO] Failed to load active extension identifiers', ['key' => $key, 'error' => $e->getMessage()]);
            }
        }

        return $global;
    }

    /**
     * 확장 인스턴스 목록에서 식별자만 순서대로 뽑습니다.
     *
     * @param  array<mixed>  $extensions  ModuleManager::getActiveModules() / PluginManager::getActivePlugins() 결과
     * @return array<int, string> 식별자 목록
     */
    private function extensionIdentifiers(array $extensions): array
    {
        $identifiers = [];
        foreach ($extensions as $extension) {
            if (is_object($extension) && method_exists($extension, 'getIdentifier')) {
                $identifiers[] = (string) $extension->getIdentifier();
            }
        }

        return array_values(array_unique($identifiers));
    }

    /**
     * 데이터소스의 initGlobal 설정을 기반으로 결과를 _global에 매핑합니다.
     *
     * 프론트엔드에서 data_source의 initGlobal 옵션이
     * API 응답을 _global 경로에 매핑하는 것과 동일한 처리를 수행합니다.
     *
     * initGlobal 형식:
     * - 문자열: "currentUser" → _global.currentUser = response.data
     * - 객체: { "key": "cartCount", "path": "count" } → _global.cartCount = response.data.count
     *
     * @param  array  $allDataSources  전체 data_source 정의 배열
     * @param  array  &$context  현재 컨텍스트 (참조 전달)
     * @return void 반환값 없음
     */
    private function applyInitGlobalMapping(array $allDataSources, array &$context): void
    {
        foreach ($allDataSources as $ds) {
            $dsId = $ds['id'] ?? '';
            $initGlobal = $ds['initGlobal'] ?? null;

            // initGlobal이 없거나 해당 데이터소스의 결과가 컨텍스트에 없으면 스킵
            if ($initGlobal === null || ! isset($context[$dsId])) {
                continue;
            }

            $responseData = $context[$dsId]['data'] ?? $context[$dsId];

            if (is_string($initGlobal)) {
                // 문자열: _global.{key} = response.data
                $context['_global'][$initGlobal] = $responseData;
            } elseif (is_array($initGlobal) && isset($initGlobal['key'])) {
                // 객체: _global.{key} = response.data.{path}
                $key = $initGlobal['key'];
                $path = $initGlobal['path'] ?? null;

                if ($path !== null) {
                    $context['_global'][$key] = data_get($responseData, $path);
                } else {
                    $context['_global'][$key] = $responseData;
                }
            }
        }
    }

    /**
     * 레이아웃의 computed 속성을 평가합니다.
     *
     * 프론트엔드 TemplateApp.calculateComputed()와 동일한 로직:
     * - 문자열 표현식: "{{expr}}" → ExpressionEvaluator로 평가
     * - $switch 객체: { "$switch": "{{expr}}", "$cases": {...}, "$default": "..." }
     * - 일반 문자열: 그대로 사용
     *
     * 1차 범위: 단순 표현식 computed만 지원
     * (reduce+스프레드 같은 복잡한 표현식은 ExpressionEvaluator 확장 후 지원)
     *
     * @param  array  $computedDefs  computed 정의 (키 → 표현식 또는 $switch 객체)
     * @param  array  $context  데이터 컨텍스트
     * @return array 평가된 computed 값
     */
    private function resolveComputed(array $computedDefs, array $context): array
    {
        $result = [];

        foreach ($computedDefs as $key => $definition) {
            try {
                if (is_array($definition) && isset($definition['$switch'])) {
                    // $switch 형식: 조건부 값 매핑
                    $result[$key] = ExpressionDiagnostics::instance()->withSource('computed.'.$key, fn () => $this->resolveComputedSwitch($definition, $context));
                } elseif (is_string($definition)) {
                    if (str_contains($definition, '{{')) {
                        // {{expr}} 표현식 → evaluateRaw로 원본 타입 유지 (식 계산 오류는 평가기가 그 값에 가두고 진단을 남긴다)
                        $result[$key] = ExpressionDiagnostics::instance()->withSource('computed.'.$key, fn () => $this->evaluator->evaluateRaw($definition, $context));
                    } else {
                        // 일반 문자열은 그대로 사용
                        $result[$key] = $definition;
                    }
                } else {
                    $result[$key] = $definition;
                }

                // 계산된 값을 _computed에 추가하여 후속 computed에서 참조 가능
                $context['_computed'][$key] = $result[$key];
                $context['$computed'][$key] = $result[$key];
            } catch (\Throwable $e) {
                // 평가기 밖의 오류만 여기 온다(식 계산 오류는 평가기 경계가 잡는다) — 평가기 진단과 같은 열쇠로 남긴다(7.2.3)
                Log::warning('[SEO] Expression evaluation failed', [
                    'layout' => null,
                    'source' => 'computed.'.$key,
                    'expression' => is_string($definition) ? $definition : json_encode($definition, JSON_UNESCAPED_UNICODE),
                    'error' => $e->getMessage(),
                    'exception_class' => $e::class,
                ]);
                $result[$key] = null;
            }
        }

        return $result;
    }

    /**
     * $switch 형식의 computed 값을 해석합니다.
     *
     * 프론트엔드 DataBindingEngine.resolveSwitch()와 동일:
     * 1. $switch 키 표현식 평가
     * 2. $cases에서 일치하는 값 찾기
     * 3. 없으면 $default 사용
     *
     * @param  array  $definition  $switch 정의 { "$switch", "$cases", "$default" }
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 해석된 값
     */
    private function resolveComputedSwitch(array $definition, array $context): mixed
    {
        $switchExpr = $definition['$switch'] ?? '';
        $cases = $definition['$cases'] ?? [];
        $default = $definition['$default'] ?? null;

        // $switch 표현식 평가
        $switchValue = $this->evaluator->evaluate($switchExpr, $context);

        // $cases에서 매칭
        if (isset($cases[$switchValue])) {
            $caseValue = $cases[$switchValue];

            // case 값도 표현식일 수 있음
            if (is_string($caseValue) && str_contains($caseValue, '{{')) {
                return $this->evaluator->evaluate($caseValue, $context);
            }

            return $caseValue;
        }

        // $default 반환
        if ($default !== null && is_string($default) && str_contains($default, '{{')) {
            return $this->evaluator->evaluate($default, $context);
        }

        return $default;
    }

    /**
     * 레이아웃 최상위 초기 상태 블록(initLocal/state/initGlobal)의 값을 돌려줍니다.
     *
     * 프론트엔드 TemplateApp이 레이아웃 레벨 initLocal/initGlobal을 상태에 적용하는 것과
     * 동일하게, 값을 식으로 풀지 않고 그대로 쓴다(정적 기본값 — 7.2.3 전에는 봇만 `{{}}` 를 글자로 풀었다).
     *
     * **데이터소스 레벨 `initLocal` 옵션은 의도적으로 처리하지 않는다** (2026-08-25 확정) —
     * 그 옵션을 쓰는 화면(장바구니·주문서·프로필 수정·게시판 작성 폼 등)은 인증·인터랙션
     * 화면이라 봇 렌더 가치가 없다. 봇 노출이 필요한 상태 시드는 레이아웃 최상위
     * `initLocal`/`state` 를 사용한다 (docs/backend/seo-system.md 지원 노드 키 표 참조).
     *
     * @param  mixed  $block  초기 상태 블록 (키 → 값)
     * @param  array  $context  현재 컨텍스트 (route, query 등 포함)
     * @return array 평가된 초기 상태
     */
    private function resolveInitStateBlock(mixed $block, array $context): array
    {
        if (! is_array($block) || $block === []) {
            return [];
        }

        // 레이아웃 최상위 초기 상태는 정적 기본값이다 — 브라우저(TemplateApp)는 값을 식으로 풀지 않고 그대로 복사한다.
        // 종전에는 봇만 `{{…}}` 를 글자로 풀어 두 화면이 갈렸다(7.2.3 에서 브라우저와 같게 맞췄다). 식은 init_actions 의 setState 에 쓴다.
        return $block;
    }

    /**
     * init_actions의 setState를 대상(target)별로 평가하여 초기값을 반환합니다.
     *
     * 프론트엔드에서 init_actions 실행 시 setState로 설정하는 _local/_global 상태를
     * SEO 렌더링에서도 동일하게 반영합니다. 이를 통해 탭 상태, 페이지네이션 초기값 등
     * 상태 기반 조건부 렌더링이 SEO에서도 정상 동작합니다.
     *
     * 처리 대상:
     * - handler: "setState" + params.target 이 $target 과 일치 (target 미지정은 local)
     * - params 내 {{}} 표현식을 ExpressionEvaluator로 평가
     * - 배열 리터럴, 객체 리터럴 등 정적 값은 그대로 사용
     *
     * - handler 가 sequence·parallel 이면 `actions`(없으면 `params.actions`) 안으로 내려가 같은 규칙으로 읽는다
     *   (엔진이 `<init>` 의 sequence 를 실행하게 된 engine-v1.80.0 짝 — 깊이 상한 10)
     *
     * 스킵 대상:
     * - handler가 setState가 아닌 항목 (loadFromLocalStorage, closeModal 등)
     * - conditions·switch 분기 안의 setState (봇 렌더러는 분기를 평가하지 않는다 — `if` 도 지금처럼 무시)
     *
     * @param  array  $initActions  레이아웃의 init_actions 배열
     * @param  string  $target  대상 상태 (`local` 또는 `global`)
     * @param  array  $context  현재 컨텍스트 (route, query 등 포함)
     * @param  int  $depth  sequence·parallel 중첩 깊이
     * @return array 평가된 초기값
     */
    private function resolveInitActionState(array $initActions, string $target, array $context, int $depth = 0): array
    {
        $state = [];

        // setState에서 제외할 메타 키 (상태 값이 아닌 핸들러 제어용 키)
        $metaKeys = ['target', 'handler', 'comment'];

        foreach ($initActions as $action) {
            $handler = $action['handler'] ?? '';

            if (($handler === 'sequence' || $handler === 'parallel') && $depth < 10) {
                $children = $action['actions'] ?? ($action['params']['actions'] ?? []);
                if (is_array($children)) {
                    $state = array_merge($state, $this->resolveInitActionState($children, $target, $context, $depth + 1));
                }

                continue;
            }

            if ($handler !== 'setState') {
                continue;
            }

            $params = $action['params'] ?? [];
            if (($params['target'] ?? 'local') !== $target) {
                continue;
            }

            foreach ($params as $key => $value) {
                if (in_array($key, $metaKeys, true)) {
                    continue;
                }

                $state[$key] = ExpressionDiagnostics::instance()->withSource('init.'.$key, fn () => $this->resolveInitActionValue($value, $context));
            }
        }

        return $state;
    }

    /**
     * init_actions setState의 개별 값을 평가합니다.
     *
     * - 문자열이고 {{}} 표현식이면 ExpressionEvaluator로 평가
     * - 배열이면 각 요소를 재귀적으로 평가
     * - 스칼라 값(int, bool, null)은 그대로 반환
     *
     * @param  mixed  $value  원본 값
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 평가된 값
     */
    private function resolveInitActionValue(mixed $value, array $context): mixed
    {
        if (is_string($value) && str_contains($value, '{{')) {
            // 식 하나로만 된 값은 원래 형(목록·수·참거짓)으로, 글자가 섞인 값은 글자로 — 브라우저 setState 의 params 해석과
            // 같다. 종전에는 모두 글자로 풀어 목록이 JSON 글자 한 덩어리, false 가 글자 'false' 가 됐다(7.2.3)
            return $this->evaluator->evaluateRaw($value, $context);
        }

        if (is_array($value)) {
            $result = [];
            foreach ($value as $k => $v) {
                $result[$k] = $this->resolveInitActionValue($v, $context);
            }

            return $result;
        }

        return $value;
    }

    /**
     * meta.seo.extensions 기반으로 SEO 변수를 해석하고 _seo context에 주입합니다.
     *
     * 처리 흐름:
     * 1. extensions 배열에서 확장 인스턴스 조회 → seoVariables() 수집
     * 2. 자동 해석 변수(setting/core_setting/query/route) 처리
     * 3. data 변수: meta.seo.vars 매핑 결과 사용 (이미 resolveSeoVars에서 해석됨)
     * 4. 확장 설정 템플릿(meta_{page_type}_title/description) 조회 → {var} 치환
     * 5. 결과를 context['_seo'][$pageType] = ['title' => ..., 'description' => ...] 주입
     *
     * @param  array  $seoConfig  레이아웃 meta.seo 설정
     * @param  array  &$context  데이터 컨텍스트 (참조 전달 — _seo 주입)
     * @param  array  $routeParams  라우트 파라미터
     * @param  array  $resolvedVars  이미 해석된 vars (resolveSeoVars 결과)
     * @return void 반환값 없음
     */
    private function resolveSeoContext(array $seoConfig, array &$context, array $routeParams, array $resolvedVars): void
    {
        $extensions = $seoConfig['extensions'] ?? [];
        $pageType = $seoConfig['page_type'] ?? null;

        if (empty($extensions) || ! $pageType) {
            return;
        }

        // 확장별 seoVariables() 수집 및 해석
        $allResolvedVars = [];
        foreach ($extensions as $extDef) {
            $extType = $extDef['type'] ?? null;
            $extId = $extDef['id'] ?? null;

            if (! $extType || ! $extId) {
                continue;
            }

            // 확장 인스턴스 조회
            $extInstance = $this->getExtensionInstance($extType, $extId);
            if (! $extInstance) {
                continue;
            }

            $seoVarsDef = $extInstance->seoVariables();
            if (empty($seoVarsDef)) {
                continue;
            }

            // _common + page_type별 변수 병합
            $commonVars = $seoVarsDef['_common'] ?? [];
            $pageTypeVars = $seoVarsDef[$pageType] ?? [];
            $mergedVarsDef = array_merge($commonVars, $pageTypeVars);

            if (empty($mergedVarsDef)) {
                continue;
            }

            // 변수 자동 해석
            foreach ($mergedVarsDef as $varName => $varDef) {
                $source = $varDef['source'] ?? 'data';
                $key = $varDef['key'] ?? $varName;

                $resolved = match ($source) {
                    'setting' => $this->resolveSettingVar($extType, $extId, $key),
                    'core_setting' => $this->resolveLocalizedValue(g7_core_settings($key, '')),
                    'query' => $this->resolveLocalizedValue(request()->query($key, '')),
                    'route' => (string) ($routeParams[$key] ?? ''),
                    'data' => $resolvedVars[$varName] ?? '',
                    default => '',
                };

                // required인데 값이 비어있으면 경고
                if (($varDef['required'] ?? false) && $resolved === '') {
                    Log::warning('[SEO] Required variable not resolved', [
                        'variable' => $varName,
                        'page_type' => $pageType,
                        'extension' => $extId,
                    ]);
                }

                $allResolvedVars[$varName] = $resolved;
            }

            // 설정 템플릿 해석 (확장별) — 필수 변수가 비면 제목 틀은 쓰지 않는다(고정 글자만 남은 제목 방지, 화면 탭 제목과 같은 규칙)
            $titleReady = ! SeoTitleRule::hasMissingRequired($mergedVarsDef, $allResolvedVars);
            $this->applySettingsTemplate($extType, $extId, $pageType, $allResolvedVars, $context, $titleReady);
        }
    }

    /**
     * 확장 설정의 메타 템플릿을 해석하여 _seo context에 주입합니다.
     *
     * @param  string  $extType  확장 타입 ('module' 또는 'plugin')
     * @param  string  $extId  확장 식별자
     * @param  string  $pageType  페이지 타입
     * @param  array  $vars  해석된 변수 맵
     * @param  array  &$context  데이터 컨텍스트 (참조)
     * @param  bool  $titleReady  제목 틀을 쓸지 (필수 변수가 비면 false — 제목은 빈 값)
     * @return void 반환값 없음
     */
    private function applySettingsTemplate(string $extType, string $extId, string $pageType, array $vars, array &$context, bool $titleReady = true): void
    {
        // 다국어 JSON array 설정값 안전 변환 — 다국어 입력 환경에서 회귀 방지
        $titleTemplate = $titleReady
            ? $this->resolveLocalizedValue($this->getExtensionSetting($extType, $extId, "seo.meta_{$pageType}_title"))
            : '';
        $descTemplate = $this->resolveLocalizedValue($this->getExtensionSetting($extType, $extId, "seo.meta_{$pageType}_description"));

        $title = $this->substituteVars($titleTemplate, $vars);
        $description = $this->substituteVars($descTemplate, $vars);

        if ($title !== '' || $description !== '') {
            $context['_seo'][$pageType] = [
                'title' => $title,
                'description' => $description,
            ];
        }
    }

    /**
     * 설정 변수(source: setting)를 해석합니다.
     *
     * @param  string  $extType  확장 타입
     * @param  string  $extId  확장 식별자
     * @param  string  $key  설정 키
     * @return string 해석된 값
     */
    private function resolveSettingVar(string $extType, string $extId, string $key): string
    {
        return $this->resolveLocalizedValue($this->getExtensionSetting($extType, $extId, $key));
    }

    /**
     * 확장 설정 값을 타입에 따라 조회합니다.
     *
     * @param  string  $extType  확장 타입 ('module' 또는 'plugin')
     * @param  string  $extId  확장 식별자
     * @param  string  $key  설정 키
     * @return mixed 설정 값
     */
    private function getExtensionSetting(string $extType, string $extId, string $key): mixed
    {
        return $extType === 'module'
            ? g7_module_settings($extId, $key, '')
            : g7_plugin_settings($extId, $key, '');
    }

    /**
     * 확장 인스턴스를 조회합니다.
     *
     * @param  string  $extType  확장 타입 ('module' 또는 'plugin')
     * @param  string  $extId  확장 식별자
     * @return object|null 확장 인스턴스
     */
    private function getExtensionInstance(string $extType, string $extId): ?object
    {
        if ($extType === 'module') {
            return $this->moduleManager->getModule($extId);
        }

        if ($extType === 'plugin') {
            return $this->pluginManager->getPlugin($extId);
        }

        return null;
    }

    /**
     * 두 OG 데이터 배열을 병합합니다 (확장 declaration 누적용).
     *
     * 후속 데이터의 비어있지 않은 키만 덮어쓰기. extra 배열은 concat.
     *
     * @param  array  $base  기존 데이터
     * @param  array  $additions  추가 데이터
     * @return array 병합 결과
     */
    private function mergeOgData(array $base, array $additions): array
    {
        foreach ($additions as $key => $value) {
            if ($key === 'extra' && is_array($value)) {
                $base['extra'] = array_merge((array) ($base['extra'] ?? []), $value);

                continue;
            }
            if ($value === null || $value === '') {
                continue;
            }
            $base[$key] = $value;
        }

        return $base;
    }

    /**
     * 두 Twitter 데이터 배열을 병합합니다.
     *
     * @param  array  $base  기준 데이터
     * @param  array  $additions  덮어쓸 데이터 (빈 값은 무시)
     * @return array 병합 결과
     */
    private function mergeTwitterData(array $base, array $additions): array
    {
        return $this->mergeOgData($base, $additions);
    }

    /**
     * target 배열의 비어있는 키를 source 값으로 채웁니다 (target 우선).
     *
     * 모듈 declaration 을 fallback 으로 적용할 때 사용 — 레이아웃 override 가 우선.
     * 정수 0 / int 값은 비어있지 않은 것으로 간주.
     *
     * @param  array  $target  채울 대상 (레이아웃 결과)
     * @param  array  $source  fallback 소스 (모듈 declaration)
     * @return array 빈 키가 채워진 target
     */
    private function fillEmptyKeys(array $target, array $source): array
    {
        foreach ($source as $key => $value) {
            if ($key === 'extra' && is_array($value)) {
                $target['extra'] = array_merge($value, (array) ($target['extra'] ?? []));

                continue;
            }
            $current = $target[$key] ?? null;
            $isEmpty = ($current === null || $current === '' || $current === []);
            if ($isEmpty && $value !== null && $value !== '' && $value !== []) {
                $target[$key] = $value;
            }
        }

        return $target;
    }

    /**
     * 확장 declaration 메서드를 안전하게 호출.
     *
     * 모듈/플러그인의 seoOgDefaults / seoTwitterDefaults / seoStructuredData 가 throw 해도
     * 전체 SEO 렌더 파이프라인을 죽이지 않도록 try/catch 로 격리.
     * throw 시 빈 배열 반환 + 경고 로그 — 한 확장 회귀가 SPA fallback 으로 이어지는 회귀 차단.
     *
     * @param  object  $instance  확장 인스턴스 (Module/Plugin)
     * @param  string  $method  메서드명
     * @param  array  $args  메서드 인자
     * @param  string  $extType  로깅용 확장 타입
     * @param  string  $extId  로깅용 확장 식별자
     * @return array 메서드 결과 또는 빈 배열
     */
    private function safeInvokeExtensionMethod(
        object $instance,
        string $method,
        array $args,
        string $extType,
        string $extId,
    ): array {
        try {
            $result = $instance->{$method}(...$args);

            return is_array($result) ? $result : [];
        } catch (\Throwable $e) {
            Log::warning("[SEO] {$extType} {$extId}::{$method}() threw — declaration 무시, SEO 부분 누락", [
                'extension' => $extId,
                'method' => $method,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return [];
        }
    }
}
