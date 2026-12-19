<?php

namespace App\Http\View\Composers;

use App\Exceptions\TemplateNotFoundException;
use App\Extension\ModuleManager;
use App\Extension\PluginManager;
use App\Extension\TemplateManager;
use App\Extension\Traits\ClearsTemplateCaches;
use App\Http\View\Composers\Traits\CollectsActiveExtensionMeta;
use App\Http\View\Composers\Traits\CollectsCustomAssets;
use App\Http\View\Composers\Traits\CollectsExtensionAssets;
use App\Http\View\Composers\Traits\CollectsExtensionCssContract;
use App\Http\View\Composers\Traits\CollectsShellHeadTags;
use App\Http\View\Composers\Traits\CollectsTemplateExternals;
use App\Http\View\Composers\Traits\CollectsTemplateStylesheets;
use App\Seo\SeoTitleRuleExporter;
use App\Services\FrontendConfigService;
use App\Services\TemplatePreviewGrantService;
use App\Services\TemplateService;
use App\Support\StateContracts;
use App\Support\TrustedScriptHosts;
use Illuminate\View\View;

class TemplateComposer
{
    use CollectsActiveExtensionMeta;
    use CollectsCustomAssets;
    use CollectsExtensionAssets;
    use CollectsExtensionCssContract;
    use CollectsShellHeadTags;
    use CollectsTemplateExternals;
    use CollectsTemplateStylesheets;

    /**
     * 서비스 주입
     *
     * @param  TemplateService  $templateService  템플릿 서비스
     * @param  ModuleManager  $moduleManager  모듈 매니저
     * @param  PluginManager  $pluginManager  플러그인 매니저
     * @param  TemplateManager  $templateManager  템플릿 매니저
     * @param  FrontendConfigService  $frontendConfigService  프론트엔드 공개 설정 조립
     */
    public function __construct(
        private TemplateService $templateService,
        private ModuleManager $moduleManager,
        private PluginManager $pluginManager,
        private TemplateManager $templateManager,
        private FrontendConfigService $frontendConfigService,
    ) {}

    /**
     * 뷰에 데이터 바인딩
     *
     * @param  View  $view  뷰 인스턴스
     * @return void 반환값 없음
     */
    public function compose(View $view): void
    {
        try {
            $activeTemplate = $this->templateService->getActiveTemplateIdentifier('admin');
        } catch (TemplateNotFoundException $e) {
            $activeTemplate = null;
        }

        // 레이아웃 미리보기 셸(`/admin/preview/{token}`)은 미리보는 템플릿으로 부팅한다(Q16) — 활성 템플릿으로 짜면
        // 비활성 템플릿 레이아웃이 활성 템플릿의 번들·언어로 그려져 번역 키가 그대로 보였다. 비활성 템플릿이면 그 창의 템플릿
        // 자원 요청에 실릴 미리보기 허가 쿠키도 함께 굽는다(`TemplatePreviewGrantService`).
        $previewTemplate = app(TemplatePreviewGrantService::class)->shellTemplateFor(request(), 'admin');
        if ($previewTemplate !== null) {
            $activeTemplate = $previewTemplate;
        }

        // 프론트엔드 공개 설정 — 관리자 공개 설정 API(`GET /api/admin/frontend-config`)와 같은 함수로 조립한다
        $bundle = $this->frontendConfigService->settingsBundle(FrontendConfigService::SCOPE_ADMIN);
        $frontendSettings = $bundle['settings'];
        $pluginSettings = $bundle['plugins'];
        $templateSettings = $bundle['templateSettings'];
        $moduleSettings = $bundle['modules'];

        // 활성화된 모듈의 프론트엔드 에셋 정보 수집
        $moduleAssets = $this->collectModuleAssets();

        // 활성화된 플러그인의 프론트엔드 에셋 정보 수집
        $pluginAssets = $this->collectPluginAssets();

        // 활성 확장(모듈/플러그인) 메타 — 레이아웃 편집기 SSoT
        // 기존 modules/plugins 키는 hasSettings() 필터로 활성 전수가 아님
        $activeModulesMeta = $this->collectActiveModulesMeta();
        $activePluginsMeta = $this->collectActivePluginsMeta();

        // 프론트엔드에 노출할 앱 config 값 (공개 설정 API 와 같은 값)
        $appConfig = $bundle['appConfig'];

        // 확장 기능 캐시 버전 (브라우저 캐시 무효화용)
        $extensionCacheVersion = ClearsTemplateCaches::getExtensionCacheVersion();

        // 템플릿의 외부 리소스 정보 수집
        // (자체 제공 `asset` 항목의 URL 을 만들 때 캐시 버전이 필요해 뒤로 옮겼다)
        $templateExternals = $this->collectTemplateExternals($activeTemplate, $extensionCacheVersion);

        // 확장 프론트엔드 병합 번들 URL (상시 ON — 활성 에셋이 없으면 null)
        $bundleUrls = $this->buildExtensionBundleUrls($moduleAssets, $pluginAssets, $extensionCacheVersion);

        // 신뢰 외부 스크립트 호스트 — 레이아웃 scripts[].src same-origin 예외 허용목록
        // (KVE-2026-1915: 확장이 manifest 로 선언한 CDN 호스트만 런타임 로더가 허용)
        $trustedScriptHosts = TrustedScriptHosts::hosts();

        $view->with('activeAdminTemplate', $activeTemplate);
        $view->with('extensionCacheVersion', $extensionCacheVersion);
        // 템플릿 설정 중 template.json `expose` 선언 키만 — 엔진이 첫 화면 전 config API 를 부르지 않게 한다(선언 없으면 null)
        $view->with('exposedTemplateConfig', $activeTemplate !== null ? $this->templateService->getExposedTemplateConfig($activeTemplate) : null);
        // 카테고리 값은 화면이 이름표로 읽는 맵이다 — 빈 카테고리(`identity`)를 `{}` 로 바꾸는 일은 공개 설정 API 와 같은 조립 함수가 한다
        $view->with('frontendSettings', $frontendSettings);
        $view->with('pluginSettings', $pluginSettings);
        $view->with('templateSettings', $templateSettings);
        $view->with('moduleSettings', $moduleSettings);
        $view->with('moduleAssets', $moduleAssets);
        $view->with('pluginAssets', $pluginAssets);
        $view->with('bundleUrls', $bundleUrls);
        // 템플릿이 공급한 설정 화면 부품 묶음 — **항상 빈 배열**이다 (공개 #167).
        //
        // 종전에는 설치된 전 템플릿(꺼진 것 포함)의 묶음 주소를 여기서 내려, 관리자 화면 어디서나
        // 다른 템플릿의 `settings.css` 가 함께 실렸다. 그 CSS 의 Tailwind 유틸리티가 범위 제한 없이
        // `@layer utilities` 에 들어 있어, 나중에 실린다는 이유만으로 활성 관리자 템플릿의 반응형
        // 변형 규칙(`lg:grid-cols-4` 등)을 이겼다. 비로그인 `/admin/login` HTML 에도 설치 템플릿
        // 목록과 수백 KB 가 박혀 내려갔다.
        //
        // 이제는 설정 화면이 **진입 시 자기 묶음만** 스스로 조립해 싣는다
        // (`ModuleAssetLoader.loadTemplateSettingsBundle()`). 이 키는 **공개 계약 호환**을 위해
        // 지우지 않고 빈 배열로 남긴다 — 제3자 코드가 `G7Config.templateSettingsAssets` 를 읽고 있을 수 있다.
        $view->with('templateSettingsAssets', []);
        $view->with('activeModulesMeta', $activeModulesMeta);
        $view->with('activePluginsMeta', $activePluginsMeta);
        $view->with('appConfig', $appConfig);
        $view->with('seoTitle', $this->collectAdminTitle($appConfig['supportedLocales'] ?? null));
        $view->with('templateExternals', $templateExternals);
        // 확장 head 슬롯 — core.shell.filter_head_tags (meta·link 만, 공개 #173)
        $view->with('shellHeadTags', $this->collectShellHeadTags('admin', $activeTemplate));
        // 템플릿이 선언하고 산출물이 있는 CSS 만 링크한다 — CSS 없는 템플릿에 없는 파일 요청을 남기지 않는다
        $view->with('templateStylesheets', $this->collectTemplateStylesheets($activeTemplate));
        $view->with('customAssets', $this->collectCustomAssets($activeTemplate));
        // 확장 CSS 자기 공급 계약 — 템플릿 다크 방식 선언(중립 표식용)과 확장 CSS 덮기 파일
        $view->with('colorScheme', $this->collectColorScheme($activeTemplate));
        $view->with('extensionCssOverrides', $this->collectExtensionCssOverrides($activeTemplate, $extensionCacheVersion));
        $view->with('extensionClassPrefixes', $this->collectExtensionClassPrefixes());
        $view->with('customAssetsDisabled', $this->customAssetsDisabledByRequest());
        $view->with('trustedScriptHosts', $trustedScriptHosts);
        // 전역 상태 공개 계약 — G7Core.stateContracts 가 읽는다
        $view->with('stateContracts', StateContracts::forFrontend());
        // 엔진이 전체 페이지 이동으로 넘길 custom 주소(routes/custom.php) · 실시간 알림 접속정보
        $view->with('customRoutes', $this->frontendConfigService->customRoutes());
        $view->with('websocketConfig', $this->frontendConfigService->websocket());
        $view->with('frontendLocale', $this->frontendConfigService->locale());
    }

    /**
     * 관리자 화면 브라우저 탭 제목 계산 값을 모읍니다 (`{화면 제목} - {사이트 이름} 관리자`).
     *
     * 실패하면 null 을 돌려준다 — 엔진은 값이 없으면 탭 제목을 바꾸지 않는다(종전 동작: 셸 제목).
     *
     * @param  mixed  $supportedLocales  프론트 앱 설정의 지원 언어 목록 (없으면 config 값)
     * @return array<string, mixed>|null 제목 계산 값
     */
    private function collectAdminTitle(mixed $supportedLocales): ?array
    {
        try {
            $locales = is_array($supportedLocales) && $supportedLocales !== []
                ? array_values($supportedLocales)
                : (array) config('app.supported_locales', [app()->getLocale()]);

            return app(SeoTitleRuleExporter::class)->exportForAdmin($locales);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
