<?php

namespace App\Seo;

use App\Seo\Concerns\LocalizesSeoValues;
use App\Seo\Concerns\SubstitutesSeoVariables;
use App\Services\SettingsService;
use App\Support\AssetUrl;
use App\Support\LocaleTag;
use App\Thumbnails\ThumbnailPresetRegistry;
use App\Thumbnails\ThumbnailUrl;

class SeoMetaResolver
{
    use LocalizesSeoValues;
    use SubstitutesSeoVariables;

    /**
     * SEO 메타 해석기를 생성합니다.
     *
     * @param  ExpressionEvaluator  $evaluator  표현식 평가기
     * @param  SeoToggleEvaluator  $toggleEvaluator  확장 설정 키 해석기 (SeoRenderer 와 공용)
     */
    public function __construct(
        private readonly ExpressionEvaluator $evaluator,
        private readonly SeoToggleEvaluator $toggleEvaluator = new SeoToggleEvaluator,
    ) {}

    /**
     * 3계층 캐스케이드로 SEO 메타데이터를 해석합니다.
     *
     * @param  array  $seoConfig  레이아웃 meta.seo 설정
     * @param  array  $context  데이터 컨텍스트 (DataSourceResolver 결과)
     * @param  string|null  $moduleIdentifier  모듈 식별자 (이커머스/게시판 등)
     * @param  string|null  $pluginIdentifier  플러그인 식별자
     * @param  array  $routeParams  라우트 파라미터
     * @param  mixed  $routeTitle  라우트 meta.title(`$t:` 키, 표현식, 다국어 배열) — 다른 제목 단계가 모두 빌 때 쓰는 마지막 대체
     * @return array 해석된 메타 데이터
     */
    public function resolve(array $seoConfig, array $context, ?string $moduleIdentifier, ?string $pluginIdentifier, array $routeParams, mixed $routeTitle = null): array
    {
        // Tier 1: 코어 설정 (null 저장값 대비 빈 문자열 보장)
        $coreTitleSuffix = g7_core_settings('seo.meta_title_suffix') ?? '';
        $coreDescription = g7_core_settings('seo.meta_description') ?? '';
        $coreKeywords = g7_core_settings('seo.meta_keywords') ?? '';

        // 제목 — 사람 화면의 브라우저 탭 제목(엔진 DocumentTitle)과 같은 규칙(SeoTitleRule)으로 정한다.
        // 후보 순서: 리소스 meta_title → 페이지 seo_meta.title → 확장 제목 틀(_seo·하위호환 모듈 틀) →
        // meta.seo.og.title → 라우트 meta.title. 사이트 이름만 되풀이하는 후보(게시판 목록 기본 틀 `{site_name}` 등)는
        // 건너뛰고, 사이트 이름은 코어 접미사(비면 ` - {site_name}`)로만 붙인다. 사이트 첫 화면은 사이트 이름만 쓴다.
        $siteName = trim($this->resolveLocalizedValue(g7_core_settings('general.site_name', '')));
        $localizedSuffix = $this->resolveLocalizedValue($coreTitleSuffix);
        $picked = SeoTitleRule::resolve([
            'tiers' => [
                fn () => $this->getResourceMetaField($context, 'meta_title'),
                fn () => $this->getPageSeoMetaField($context, 'title'),
                // 식 계산 오류 진단의 자리 이름표는 'title' (7.2.3)
                fn () => ExpressionDiagnostics::instance()->withSource('title', fn () => $this->resolveLayoutSeoValue($seoConfig, 'title', $context)),
                fn () => ExpressionDiagnostics::instance()->withSource('title', fn () => $this->resolveTemplateTitle($seoConfig, $context, $moduleIdentifier, $pluginIdentifier)),
                fn () => ExpressionDiagnostics::instance()->withSource('title', fn () => $this->resolveLayoutMetaTitle($seoConfig, $context)),
                fn () => ($routeTitle !== null && $routeTitle !== '' && $routeTitle !== []) ? $this->evalAt('title', $routeTitle, $context) : '',
            ],
            'site_name' => $siteName,
            'suffix' => $localizedSuffix,
            'is_home' => data_get($context, 'route.path') === '/',
        ]);
        $title = $picked['title'];

        $description = ExpressionDiagnostics::instance()->withSource('description', fn () => $this->resolveDescription($seoConfig, $context, $moduleIdentifier, $pluginIdentifier, $routeParams));
        $keywords = ExpressionDiagnostics::instance()->withSource('keywords', fn () => $this->resolveKeywords($context, $moduleIdentifier));

        if ($description === '') {
            $description = ExpressionDiagnostics::instance()->withSource('description', fn () => $this->resolveLayoutMetaDescription($seoConfig, $context));
        }
        if ($description === '') {
            $description = $coreDescription;
        }
        if ($keywords === '') {
            $keywords = $coreKeywords;
        }

        // 접미사 원값(현재 언어) — 기본값(` - {site_name}`)·`{site_name}` 치환·제목과 잇는 조립·중복 방지는 filter 훅 뒤
        // 최종 제목 기준으로 SeoRenderer 가 SeoTitleRule::assembleSuffix + composeSuffix 로 한다(훅이 보는 값은 종전처럼 설정값).
        $titleSuffix = $localizedSuffix;

        // null 방어 (OG 태그 string 타입힌트 충족)
        $title = $title ?? '';
        $description = $description ?? '';

        // OG / Twitter / Structured Data 배열 해석 (HTML 렌더 지연)
        // og:title 대체값 — 제목이 비면(사이트 첫 화면 등 사이트 이름이 접미사로만 붙는 화면) 사이트 이름
        $og = $this->resolveOgData($seoConfig, $context, $title !== '' ? $title : $siteName, $description);
        $twitter = $this->resolveTwitterData($seoConfig, $context, $og);
        $structuredData = $this->resolveStructuredDataArray($seoConfig, $context);

        return [
            'title' => $title,
            'titleSuffix' => $titleSuffix,
            'description' => $description,
            'keywords' => $keywords,

            // 신설: 배열 형태 (확장이 hook 으로 수정 가능)
            'og' => $og,
            'twitter' => $twitter,
            'structured_data' => $structuredData,
            'extraMetaTags' => [],

            // 후방 호환: HTML/JSON 문자열도 함께 채움 (filter_meta 후 SeoRenderer 가 재계산)
            'ogTags' => $this->renderOgHtml($og),
            'twitterTags' => $this->renderTwitterHtml($twitter),
            'jsonLd' => $this->renderStructuredJson($structuredData),

            'googleAnalyticsId' => g7_core_settings('seo.google_analytics_id', ''),
            'googleVerification' => g7_core_settings('seo.google_site_verification', ''),
            'naverVerification' => g7_core_settings('seo.naver_site_verification', ''),
        ];
    }

    /**
     * 확장 제목 틀 후보를 해석합니다 (제목 규칙의 세 번째 후보).
     *
     * `_seo.{page_type}.title`(SeoRenderer 가 meta.seo.extensions 로 주입) → 하위호환 모듈/플러그인 틀
     * (extensions 미선언 시 라우트 레이아웃 소속 확장의 `seo.meta_{page_type}_title`) 순이다.
     *
     * @param  array  $seoConfig  SEO 설정
     * @param  array  $context  데이터 컨텍스트
     * @param  string|null  $moduleIdentifier  모듈 식별자
     * @param  string|null  $pluginIdentifier  플러그인 식별자
     * @return string 해석된 제목 틀 (없으면 빈 문자열)
     */
    private function resolveTemplateTitle(array $seoConfig, array $context, ?string $moduleIdentifier, ?string $pluginIdentifier): string
    {
        $pageType = $seoConfig['page_type'] ?? null;
        if ($pageType) {
            $seoTitle = data_get($context, "_seo.{$pageType}.title", '');
            if ($seoTitle !== '' && $seoTitle !== null) {
                return $this->resolveLocalizedValue($seoTitle);
            }
        }

        if ($moduleIdentifier) {
            return $this->resolveModuleTemplate($moduleIdentifier, 'title', $seoConfig, $context);
        }
        if ($pluginIdentifier) {
            return $this->resolvePluginTemplate($pluginIdentifier, 'title', $seoConfig, $context);
        }

        return '';
    }

    /**
     * 설명을 3계층 캐스케이드로 해석합니다.
     *
     * @param  array  $seoConfig  SEO 설정
     * @param  array  $context  데이터 컨텍스트
     * @param  string|null  $moduleIdentifier  모듈 식별자
     * @param  string|null  $pluginIdentifier  플러그인 식별자
     * @param  array  $routeParams  라우트 파라미터
     * @return string 해석된 설명
     */
    private function resolveDescription(array $seoConfig, array $context, ?string $moduleIdentifier, ?string $pluginIdentifier, array $routeParams): string
    {
        // Tier 3: 리소스 개별 meta_description
        $resourceDesc = $this->getResourceMetaField($context, 'meta_description');
        if ($resourceDesc !== '') {
            return $resourceDesc;
        }

        // Tier 3: 페이지 seo_meta.description
        $pageSeoDesc = $this->getPageSeoMetaField($context, 'description');
        if ($pageSeoDesc !== '') {
            return $pageSeoDesc;
        }

        // 레이아웃 편집기 「검색 설명」(meta.seo.description) — 그 화면 하나의 운영자 설정이라 확장 틀보다 앞선다
        $layoutDesc = $this->resolveLayoutSeoValue($seoConfig, 'description', $context);
        if ($layoutDesc !== '') {
            return $this->stripHtml($layoutDesc);
        }

        // Tier 2: _seo context (SeoRenderer가 extensions 기반으로 주입)
        $pageType = $seoConfig['page_type'] ?? null;
        if ($pageType) {
            $seoDesc = data_get($context, "_seo.{$pageType}.description", '');
            if ($seoDesc !== '') {
                return $seoDesc;
            }
        }

        // Tier 2 하위호환: moduleIdentifier/pluginIdentifier 기반 (extensions 미선언 시)
        if ($moduleIdentifier) {
            $templateDesc = $this->resolveModuleTemplate($moduleIdentifier, 'description', $seoConfig, $context);
            if ($templateDesc !== '') {
                return $templateDesc;
            }
        } elseif ($pluginIdentifier) {
            $templateDesc = $this->resolvePluginTemplate($pluginIdentifier, 'description', $seoConfig, $context);
            if ($templateDesc !== '') {
                return $templateDesc;
            }
        }

        return '';
    }

    /**
     * 키워드를 해석합니다.
     *
     * @param  array  $context  데이터 컨텍스트
     * @param  string|null  $moduleIdentifier  모듈 식별자
     * @return string 키워드 (쉼표 구분)
     */
    private function resolveKeywords(array $context, ?string $moduleIdentifier): string
    {
        // Tier 3: 리소스 개별 meta_keywords
        foreach ($context as $dsData) {
            $keywords = data_get($dsData, 'data.meta_keywords');
            if (! empty($keywords)) {
                if (is_array($keywords)) {
                    // 다국어 JSON ({"ko": "...", "en": "..."}) 분기 — locale 추출
                    if ($this->isLocalizedArray($keywords)) {
                        return $this->resolveLocalizedValue($keywords);
                    }

                    // 키워드 list 인 경우 (정수 키 배열)
                    return implode(',', $keywords);
                }

                return (string) $keywords;
            }
        }

        // Tier 3: 페이지 seo_meta.keywords
        $pageKeywords = $this->getPageSeoMetaField($context, 'keywords');
        if ($pageKeywords !== '') {
            return $pageKeywords;
        }

        return '';
    }

    /**
     * 리소스 데이터에서 메타 필드를 추출합니다.
     *
     * @param  array  $context  데이터 컨텍스트
     * @param  string  $field  필드명
     * @return string 필드 값
     */
    private function getResourceMetaField(array $context, string $field): string
    {
        foreach ($context as $dsData) {
            $value = data_get($dsData, "data.{$field}");
            if ($value !== null && $value !== '') {
                return $this->resolveLocalizedValue($value);
            }
        }

        return '';
    }

    /**
     * 페이지 seo_meta 필드를 추출합니다.
     *
     * @param  array  $context  데이터 컨텍스트
     * @param  string  $field  필드명
     * @return string 필드 값
     */
    private function getPageSeoMetaField(array $context, string $field): string
    {
        foreach ($context as $dsData) {
            $value = data_get($dsData, "data.seo_meta.{$field}");
            if ($value !== null && $value !== '') {
                return $this->resolveLocalizedValue($value);
            }
        }

        return '';

    }

    /**
     * 모듈 설정 템플릿을 해석합니다.
     *
     * @param  string  $moduleIdentifier  모듈 식별자
     * @param  string  $type  'title' 또는 'description'
     * @param  array  $seoConfig  레이아웃 meta.seo 설정
     * @param  array  $context  데이터 컨텍스트
     * @return string 해석된 템플릿
     */
    private function resolveModuleTemplate(string $moduleIdentifier, string $type, array $seoConfig, array $context): string
    {
        // 페이지 유형: 레이아웃 JSON의 meta.seo.page_type에서 직접 제공
        $pageType = $seoConfig['page_type'] ?? null;
        if (! $pageType) {
            return '';
        }

        $settingKey = "seo.meta_{$pageType}_{$type}";
        // 다국어 배열로 저장한 틀도 받는다 — 반환형 string 에 배열이 들어가면 TypeError → SPA 폴백 (공개#154)
        $template = $this->resolveLocalizedValue(g7_module_settings($moduleIdentifier, $settingKey));

        if ($template === '') {
            return '';
        }

        // 모듈 SEO 활성화 확인은 SeoRenderer::isModuleSeoEnabled()에서
        // toggle_setting 기반으로 이미 수행됨 (render() 단계 4)

        // 레이아웃 vars 기반 변수 치환
        $varsDecl = $seoConfig['vars'] ?? [];
        if (empty($varsDecl)) {
            return $template;
        }

        $resolvedVars = $this->resolveVars($varsDecl, $context, $moduleIdentifier);

        return $this->substituteVars($template, $resolvedVars);
    }

    /**
     * 플러그인 설정 템플릿을 해석합니다.
     *
     * @param  string  $pluginIdentifier  플러그인 식별자
     * @param  string  $type  'title' 또는 'description'
     * @param  array  $seoConfig  레이아웃 meta.seo 설정
     * @param  array  $context  데이터 컨텍스트
     * @return string 해석된 템플릿
     */
    private function resolvePluginTemplate(string $pluginIdentifier, string $type, array $seoConfig, array $context): string
    {
        $pageType = $seoConfig['page_type'] ?? null;
        if (! $pageType) {
            return '';
        }

        $settingKey = "seo.meta_{$pageType}_{$type}";
        // 다국어 배열로 저장한 틀도 현재 로케일 문자열로 받는다 (공개#154)
        $template = $this->resolveLocalizedValue(g7_plugin_settings($pluginIdentifier, $settingKey));

        if ($template === '') {
            return '';
        }

        $varsDecl = $seoConfig['vars'] ?? [];
        if (empty($varsDecl)) {
            return $template;
        }

        $resolvedVars = $this->resolveVars($varsDecl, $context, null, $pluginIdentifier);

        return $this->substituteVars($template, $resolvedVars);
    }

    /**
     * 레이아웃 meta.seo.vars 선언을 해석합니다.
     *
     * 접두사 문법:
     * - {{expr}} → ExpressionEvaluator로 평가
     * - $module_settings:key → 모듈 설정 값
     * - $core_settings:key → 코어 설정 값
     * - $query:key → 쿼리 파라미터
     *
     * @param  array  $varsDecl  vars 선언 (키 → 표현식)
     * @param  array  $context  데이터 컨텍스트
     * @param  string|null  $moduleIdentifier  모듈 식별자
     * @param  string|null  $pluginIdentifier  플러그인 식별자
     * @return array 해석된 변수 (키 → 값)
     */
    private function resolveVars(array $varsDecl, array $context, ?string $moduleIdentifier, ?string $pluginIdentifier = null): array
    {
        $resolved = [];
        foreach ($varsDecl as $name => $expr) {
            // 글자가 아닌 선언(배열 등)은 식이 아니다 — 종전 (string) 캐스팅은 배열에서 예외를 냈다(7.2.3)
            if (! is_string($expr)) {
                $resolved[$name] = $this->resolveLocalizedValue($expr);

                continue;
            }
            $resolved[$name] = ExpressionDiagnostics::instance()->withSource('vars.'.$name, fn () => $this->resolveVarExpression($expr, $context, $moduleIdentifier, $pluginIdentifier));
        }

        return $resolved;
    }

    /**
     * 단일 변수 표현식을 해석합니다.
     *
     * $module_settings:MODULE_ID:key 형식으로 명시적 모듈 지정도 지원합니다.
     *
     * @param  string  $expr  변수 표현식
     * @param  array  $context  데이터 컨텍스트
     * @param  string|null  $moduleIdentifier  모듈 식별자
     * @param  string|null  $pluginIdentifier  플러그인 식별자
     * @return string 해석된 값
     */
    private function resolveVarExpression(string $expr, array $context, ?string $moduleIdentifier, ?string $pluginIdentifier = null): string
    {
        // $module_settings:key 또는 $module_settings:module-id:key
        // 다국어 JSON 배열 설정값도 안전 처리 (resolveLocalizedValue)
        if (str_starts_with($expr, '$module_settings:')) {
            $rest = substr($expr, strlen('$module_settings:'));
            [$effectiveId, $key] = $this->toggleEvaluator->parseExtensionSettingsKey($rest, $moduleIdentifier);
            if ($effectiveId) {
                return $this->resolveLocalizedValue(g7_module_settings($effectiveId, $key, ''));
            }
        }

        // $plugin_settings:key 또는 $plugin_settings:plugin-id:key
        if (str_starts_with($expr, '$plugin_settings:')) {
            $rest = substr($expr, strlen('$plugin_settings:'));
            [$effectiveId, $key] = $this->toggleEvaluator->parseExtensionSettingsKey($rest, $pluginIdentifier);
            if ($effectiveId) {
                return $this->resolveLocalizedValue(g7_plugin_settings($effectiveId, $key, ''));
            }
        }

        // $core_settings:key
        if (str_starts_with($expr, '$core_settings:')) {
            $key = substr($expr, strlen('$core_settings:'));

            return $this->resolveLocalizedValue(g7_core_settings($key, ''));
        }

        // $query:key
        if (str_starts_with($expr, '$query:')) {
            $key = substr($expr, strlen('$query:'));

            return $this->resolveLocalizedValue(request()->query($key, ''));
        }

        // {{expression}} → ExpressionEvaluator
        $evaluated = $this->evaluator->evaluate($expr, $context);

        return $this->resolveLocalizedValue($evaluated);
    }

    /**
     * `<title>` 조립용 접미사를 정규화합니다.
     *
     * 관리자 저장 경로의 TrimStrings 미들웨어가 접미사의 선행 공백을 제거하므로
     * ("` | 그누보드7`" 을 입력해도 "`| 그누보드7`" 로 저장된다), blade 의
     * `{{ $title }}{{ $titleSuffix }}` 단순 연결에서 제목과 구분자가 붙어 버린다.
     * 이 메서드가 조립 규칙의 SSoT 다:
     *
     * - 제목이 있고 접미사가 공백으로 시작하지 않으면 공백 하나를 복원해 잇는다.
     * - 제목이 비어 있으면 매달린 선행 구분자(`|`,`-`,`·`,`:`,`/`,`–`,`—`)를 떼어
     *   사이트명 부분만 남긴다 (홈처럼 페이지 제목이 없는 화면의 "`| 사이트명`" 방지).
     *
     * @param  string  $title  최종 페이지 제목 (filter 훅 적용 후)
     * @param  string  $suffix  코어 설정의 타이틀 접미사
     * @return string 조립에 사용할 접미사 (제목이 없으면 접미사가 곧 전체 제목)
     */
    public static function composeTitleSuffix(string $title, string $suffix): string
    {
        if (trim($suffix) === '') {
            return '';
        }

        if ($title === '') {
            $stripped = (string) preg_replace('/^[\s|·:\/\x{2013}\x{2014}-]+/u', '', $suffix);

            return trim($stripped);
        }

        return preg_match('/^\s/u', $suffix) === 1 ? $suffix : ' '.$suffix;
    }

    /**
     * 레이아웃 편집기 「검색 제목·설명」(meta.seo.title·description)을 해석합니다.
     *
     * 페이지 설정에서 저장한 값이다. 식(`{{…}}`)과 다국어 배열을 받고, 식 안에서 `_seo` 도 읽을 수 있다.
     * 엔진 `DocumentTitle.computeTitleInput` 의 `layoutTitleTier` 와 같은 자리(자체 값 다음·확장 틀 앞)다.
     *
     * @param  array  $seoConfig  레이아웃 meta.seo 설정
     * @param  string  $field  'title' 또는 'description'
     * @param  array  $context  데이터 컨텍스트
     * @return string 해석된 값 (없으면 빈 문자열)
     */
    private function resolveLayoutSeoValue(array $seoConfig, string $field, array $context): string
    {
        $value = $seoConfig[$field] ?? '';
        if ($value === '' || $value === null || $value === []) {
            return '';
        }

        return $this->safeEval($value, $context);
    }

    /**
     * 레이아웃 meta의 title을 해석합니다 (fallback용).
     *
     * @param  array  $seoConfig  SEO 설정
     * @param  array  $context  데이터 컨텍스트
     * @return string 해석된 타이틀
     */
    private function resolveLayoutMetaTitle(array $seoConfig, array $context): string
    {
        // meta.seo.og.title이 있으면 사용. 다국어 array literal 도 허용 (safeEval).
        $ogTitle = data_get($seoConfig, 'og.title', '');
        if ($ogTitle !== '' && $ogTitle !== null && $ogTitle !== []) {
            return $this->safeEval($ogTitle, $context);
        }

        return '';
    }

    /**
     * 레이아웃 meta의 description을 해석합니다 (fallback용).
     *
     * @param  array  $seoConfig  SEO 설정
     * @param  array  $context  데이터 컨텍스트
     * @return string 해석된 설명
     */
    private function resolveLayoutMetaDescription(array $seoConfig, array $context): string
    {
        // 다국어 array literal 도 허용 (safeEval).
        $ogDescription = data_get($seoConfig, 'og.description', '');
        if ($ogDescription !== '' && $ogDescription !== null && $ogDescription !== []) {
            return $this->stripHtml($this->safeEval($ogDescription, $context));
        }

        return '';
    }

    /**
     * OG 메타태그를 배열 형태로 해석합니다 (HTML 렌더 지연).
     *
     * 레이아웃 meta.seo.og 선언 + 코어 설정 fallback 으로 og 데이터를 구성.
     * SeoRenderer 가 모듈 declaration 과 deep-merge 한 뒤 hook 적용 가능하도록 배열 반환.
     *
     * @param  array  $seoConfig  SEO 설정
     * @param  array  $context  데이터 컨텍스트
     * @param  string  $fallbackTitle  fallback 타이틀
     * @param  string  $fallbackDescription  fallback 설명
     * @return array OG 데이터 배열 (type, title, description, image, image_*, site_name, locale, extra)
     */
    public function resolveOgData(array $seoConfig, array $context, string $fallbackTitle, string $fallbackDescription): array
    {
        $og = $seoConfig['og'] ?? [];

        $title = $this->stripHtml($this->evalAt('og.title', $og['title'] ?? '', $context)) ?: $fallbackTitle;
        $description = $this->stripHtml($this->evalAt('og.description', $og['description'] ?? '', $context)) ?: $fallbackDescription;
        $image = $this->absoluteUrl($this->evalAt('og.image', $og['image'] ?? '', $context));

        // 사이트 기본 OG 이미지 폴백 (공개 이슈 #22) — 도메인 콘텐츠 폴백(본문 캐시)은
        // 각 모듈 레이아웃/훅 바인딩이 공급하므로 코어는 사이트 기본값 한 단만 담당한다.
        // 체인: 레이아웃 선언(도메인 캐시 포함) → 사이트 기본 이미지 → 빈 값(태그 미출력).
        // secure_url 파생은 반드시 이 폴백 적용 후의 $image 기준이어야 한다.
        if ($image === '') {
            $defaultImage = app(SettingsService::class)->getOgDefaultImageUrl();

            if (is_string($defaultImage) && $defaultImage !== '') {
                $image = $this->absoluteUrl($defaultImage);
            }
        }

        $secureUrl = isset($og['image_secure_url'])
            ? $this->absoluteUrl($this->evalAt('og.image_secure_url', $og['image_secure_url'], $context))
            : ($image !== '' && str_starts_with($image, 'https://') ? $image : '');

        // site_name fallback: 코어 설정이 다국어 array 일 수 있으므로 resolveLocalizedValue 통과
        $explicitSiteName = $this->stripHtml($this->evalAt('og.site_name', $og['site_name'] ?? '', $context));
        $siteNameFallback = g7_core_settings('seo.og_default_site_name');
        if ($siteNameFallback === null || $siteNameFallback === '') {
            $siteNameFallback = g7_core_settings('general.site_name', '');
        }

        return [
            'type' => $this->evalAt('og.type', $og['type'] ?? 'website', $context),
            'title' => $title,
            'description' => $description,
            'image' => $image,
            'image_secure_url' => $secureUrl,
            'image_width' => $this->resolveIntOrSetting($og['image_width'] ?? null, 'seo.og_image_default_width', $context),
            'image_height' => $this->resolveIntOrSetting($og['image_height'] ?? null, 'seo.og_image_default_height', $context),
            'image_type' => $this->evalAt('og.image_type', $og['image_type'] ?? '', $context),
            // 레이아웃이 이미지 크기를 직접 선언했으면 그 이미지는 이미 그 크기다 — 렌더가 og 썸네일로 바꾸지 않는다.
            'image_size_declared' => isset($og['image_width']) || isset($og['image_height']),
            'image_alt' => $this->stripHtml($this->evalAt('og.image_alt', $og['image_alt'] ?? $og['title'] ?? '', $context)),
            'site_name' => $explicitSiteName !== '' ? $explicitSiteName : $this->resolveLocalizedValue($siteNameFallback),
            // og:locale 은 `언어_지역`(ko_KR) 형식이다 — 레이아웃 선언값(편집기 「언어」 칸)이 있으면 그대로, 없으면 현재 언어를
            // 지역 붙은 형식으로 바꾼다(공개 #172). `core.seo.filter_og_data` 로 바꾼 값이 봇 HTML og:locale 에 나간다.
            'locale' => $this->evalAt('og.locale', $og['locale'] ?? '', $context) ?: LocaleTag::ogLocale(app()->getLocale()),
            // og:locale:alternate — 현재 언어를 뺀 지원 언어들(같은 형식). 필터로 바꾸거나 비울 수 있다.
            'locale_alternate' => LocaleTag::ogLocaleAlternates(
                LocaleTag::ogLocale(app()->getLocale()),
                (array) config('app.supported_locales', [])
            ),
            'extra' => is_array($og['extra'] ?? null) ? $og['extra'] : [],
        ];
    }

    /**
     * Twitter 카드 메타태그를 배열 형태로 해석합니다.
     *
     * 미선언 필드는 OG 데이터를 fallback 으로 사용 (Slack 등이 트위터 카드를 폴백 경로로 활용).
     *
     * @param  array  $seoConfig  SEO 설정
     * @param  array  $context  데이터 컨텍스트
     * @param  array  $ogData  resolveOgData 결과 (fallback 용)
     * @return array Twitter 카드 데이터
     */
    public function resolveTwitterData(array $seoConfig, array $context, array $ogData): array
    {
        $tw = $seoConfig['twitter'] ?? [];
        $hasImage = ($ogData['image'] ?? '') !== '';

        // 코어 설정이 다국어 array 일 가능성 대비 — resolveLocalizedValue 통과
        $cardFallback = g7_core_settings('seo.twitter_default_card', $hasImage ? 'summary_large_image' : 'summary');
        $siteFallback = g7_core_settings('seo.twitter_default_site', '');

        return [
            'card' => isset($tw['card']) ? $this->evalAt('twitter.card', $tw['card'], $context) : $this->resolveLocalizedValue($cardFallback),
            'site' => isset($tw['site']) ? $this->evalAt('twitter.site', $tw['site'], $context) : $this->resolveLocalizedValue($siteFallback),
            'creator' => $this->evalAt('twitter.creator', $tw['creator'] ?? '', $context),
            'title' => isset($tw['title'])
                ? $this->stripHtml($this->evalAt('twitter.title', $tw['title'], $context))
                : $this->resolveLocalizedValue($ogData['title'] ?? ''),
            'description' => isset($tw['description'])
                ? $this->stripHtml($this->evalAt('twitter.description', $tw['description'], $context))
                : $this->resolveLocalizedValue($ogData['description'] ?? ''),
            'image' => isset($tw['image'])
                ? $this->absoluteUrl($this->evalAt('twitter.image', $tw['image'], $context))
                : $this->resolveLocalizedValue($ogData['image'] ?? ''),
            'image_alt' => isset($tw['image_alt'])
                ? $this->stripHtml($this->evalAt('twitter.image_alt', $tw['image_alt'], $context))
                : $this->resolveLocalizedValue($ogData['image_alt'] ?? ''),
            'image_size_declared' => ! isset($tw['image']) && (bool) ($ogData['image_size_declared'] ?? false),
            'extra' => is_array($tw['extra'] ?? null) ? $tw['extra'] : [],
        ];
    }

    /**
     * 구조화 데이터 (JSON-LD)를 배열 형태로 해석합니다.
     *
     * 표현식 평가만 수행하고 JSON 직렬화는 renderStructuredJson 에서.
     *
     * @param  array  $seoConfig  SEO 설정
     * @param  array  $context  데이터 컨텍스트
     * @return array|null 평가된 스키마 배열 또는 null
     */
    public function resolveStructuredDataArray(array $seoConfig, array $context): ?array
    {
        $structuredData = $seoConfig['structured_data'] ?? null;
        if (empty($structuredData)) {
            return null;
        }

        return $this->resolveStructuredDataRecursive($structuredData, $context, 'structured_data');
    }

    /**
     * OG 데이터 배열을 HTML 메타태그로 렌더합니다.
     *
     * @param  array  $og  OG 데이터 배열
     * @return string HTML 메타태그
     */
    public function renderOgHtml(array $og): string
    {
        $tags = '';
        $type = $this->resolveLocalizedValue($og['type'] ?? '');
        if ($type === '') {
            return '';
        }

        $tags .= '<meta property="og:type" content="'.e($type).'">'."\n";

        $title = $this->resolveLocalizedValue($og['title'] ?? '');
        if ($title !== '') {
            $tags .= '    <meta property="og:title" content="'.e($title).'">'."\n";
        }
        $description = $this->resolveLocalizedValue($og['description'] ?? '');
        if ($description !== '') {
            $tags .= '    <meta property="og:description" content="'.e($description).'">'."\n";
        }

        $image = $this->ogThumbnail($this->resolveLocalizedValue($og['image'] ?? ''), $og);
        if ($image !== '') {
            $tags .= '    <meta property="og:image" content="'.e($image).'">'."\n";

            $secure = $this->ogThumbnail($this->resolveLocalizedValue($og['image_secure_url'] ?? ''), $og);
            if ($secure !== '' && str_starts_with($secure, 'https://')) {
                $tags .= '    <meta property="og:image:secure_url" content="'.e($secure).'">'."\n";
            }
            $imageType = $this->resolveLocalizedValue($og['image_type'] ?? '');
            if ($imageType !== '') {
                $tags .= '    <meta property="og:image:type" content="'.e($imageType).'">'."\n";
            }
            $width = $og['image_width'] ?? null;
            if (is_numeric($width) && (int) $width > 0) {
                $tags .= '    <meta property="og:image:width" content="'.(int) $width.'">'."\n";
            }
            $height = $og['image_height'] ?? null;
            if (is_numeric($height) && (int) $height > 0) {
                $tags .= '    <meta property="og:image:height" content="'.(int) $height.'">'."\n";
            }
            $imageAlt = $this->resolveLocalizedValue($og['image_alt'] ?? '');
            if ($imageAlt !== '') {
                $tags .= '    <meta property="og:image:alt" content="'.e($imageAlt).'">'."\n";
            }
        }

        $siteName = $this->resolveLocalizedValue($og['site_name'] ?? '');
        if ($siteName !== '') {
            $tags .= '    <meta property="og:site_name" content="'.e($siteName).'">'."\n";
        }

        foreach ((array) ($og['extra'] ?? []) as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $prop = $this->resolveLocalizedValue($entry['property'] ?? '');
            $content = $this->resolveLocalizedValue($entry['content'] ?? '');
            if ($prop !== '' && $content !== '') {
                $tags .= '    <meta property="'.e($prop).'" content="'.e($content).'">'."\n";
            }
        }

        return $tags;
    }

    /**
     * og·twitter 이미지 주소를 og 규격 썸네일 주소로 바꿉니다.
     *
     * 모든 og 경로(레이아웃 선언·사이트 기본·모듈 기본값 채우기·`core.seo.filter_og_data`)가 마지막에 이 렌더를
     * 지나므로 여기 한 곳에서 바꾼다 — 선언한 `og:image:width/height`(SEO 탭 기본 1200×630)와 실제 이미지 크기가
     * 맞게 된다. 레이아웃이 크기를 직접 선언했으면 바꾸지 않고, 등록된 서빙 경로가 아니면(외부·정적) 그대로다.
     *
     * 편집기 미리보기(`SeoOgPreviewService`)도 이 함수로 주소를 내 실제 카드와 같은 주소를 보인다.
     *
     * @param  string  $url  이미지 주소
     * @param  array  $data  og 또는 twitter 데이터
     * @return string 주소
     */
    public function ogThumbnail(string $url, array $data): string
    {
        if ($url === '' || (bool) ($data['image_size_declared'] ?? false)) {
            return $url;
        }

        return ThumbnailUrl::for($url, ThumbnailPresetRegistry::OG);
    }

    /**
     * Twitter 데이터 배열을 HTML 메타태그로 렌더합니다.
     *
     * @param  array  $tw  Twitter 데이터 배열
     * @return string HTML 메타태그
     */
    public function renderTwitterHtml(array $tw): string
    {
        $card = $this->resolveLocalizedValue($tw['card'] ?? '');
        if ($card === '') {
            return '';
        }

        $tags = '<meta name="twitter:card" content="'.e($card).'">'."\n";

        foreach (['site', 'creator', 'title', 'description', 'image'] as $key) {
            $val = $this->resolveLocalizedValue($tw[$key] ?? '');
            if ($key === 'image') {
                $val = $this->ogThumbnail($val, $tw);
            }
            if ($val !== '') {
                $tags .= '    <meta name="twitter:'.$key.'" content="'.e($val).'">'."\n";
            }
        }
        $imageAlt = $this->resolveLocalizedValue($tw['image_alt'] ?? '');
        if ($imageAlt !== '') {
            $tags .= '    <meta name="twitter:image:alt" content="'.e($imageAlt).'">'."\n";
        }
        foreach ((array) ($tw['extra'] ?? []) as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $name = $this->resolveLocalizedValue($entry['name'] ?? '');
            $content = $this->resolveLocalizedValue($entry['content'] ?? '');
            if ($name !== '' && $content !== '') {
                $tags .= '    <meta name="'.e($name).'" content="'.e($content).'">'."\n";
            }
        }

        return $tags;
    }

    /**
     * 구조화 데이터 배열을 JSON-LD 문자열로 렌더합니다.
     *
     * @param  array|null  $structuredData  구조화 데이터 배열
     * @return string|null JSON-LD 문자열 또는 null
     */
    public function renderStructuredJson(?array $structuredData): ?string
    {
        if (empty($structuredData)) {
            return null;
        }

        $resolved = array_merge(['@context' => 'https://schema.org'], $structuredData);

        // JSON-LD 는 `<script type="application/ld+json">` 안에 임베드된다. 사용자 제어 값
        // (검색어·상품명 등)에 포함된 `</script>` 가 스크립트 컨텍스트를 조기 종료하면 그
        // 뒤의 페이로드가 실행 가능한 script 요소로 재생성된다(반사형 XSS — 봇 UA 는 누구나
        // 위장할 수 있다). JSON_HEX_TAG 로 `<`·`>` 를 <·>
        // 로 이스케이프해 브레이크아웃을 차단한다. JSON_HEX_AMP 는 방어 심화.
        return json_encode(
            $resolved,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP,
        );
    }

    /**
     * 표현식을 평가하여 항상 string 으로 반환.
     *
     * - string + {{...}} 표현식 → ExpressionEvaluator 로 평가 (string 보장)
     * - 다국어 array (`["ko" => "...", "en" => "..."]`) → 현재 로케일 → fallback locale 순으로 추출
     * - 그 외 (numeric, bool, null, 기타 array) → resolveLocalizedValue 로 string 변환
     *
     * 'Array to string conversion' / TypeError 회귀 방지 — resolveOgData/resolveTwitterData 에서
     * 모든 표현식 평가 지점은 본 헬퍼를 거쳐야 함.
     *
     * @param  mixed  $expr  평가할 표현식 또는 값
     * @param  array  $context  평가 컨텍스트
     * @return string 평가 결과 문자열
     */
    private function safeEval(mixed $expr, array $context): string
    {
        if (is_string($expr)) {
            return $this->evaluator->evaluate($expr, $context);
        }

        return $this->resolveLocalizedValue($expr);
    }

    /**
     * 자리 이름표를 걸고 `safeEval()` 합니다 — 식 계산 오류 진단(편집기 봇 미리보기 경고)에 그 이름표가 나간다.
     *
     * @param  string  $source  자리 이름표 (예: `og.title`, `twitter.card`)
     * @param  mixed  $expr  평가할 표현식 또는 값
     * @param  array  $context  평가 컨텍스트
     * @return string 평가 결과 문자열
     *
     * @since 7.2.3
     */
    private function evalAt(string $source, mixed $expr, array $context): string
    {
        return ExpressionDiagnostics::instance()->withSource($source, fn () => $this->safeEval($expr, $context));
    }

    /**
     * 상대 경로 URL 을 절대 URL 로 변환.
     *
     * `url()` 을 쓰지 않는다 — 그 헬퍼는 오리진 **과 마운트 접두사**를 함께 붙이는데,
     * 이 자리에 오는 값은 레이아웃이 선언한 표현식의 평가 결과이고 그 표현식을
     * **모듈이 편집기 칩으로 광고한다**(`{{product.data.thumbnail_url}}` ·
     * `{{post.data.thumbnail}}`). 그 두 값의 생산자는 `AssetUrl::basePrefix()` 를
     * 이미 실어 주므로, 운영자가 칩을 고르는 순간 `og:image` 가
     * `https://host/g7/g7/api/…` 로 나가고 그 주소는 404 다 (앞서 게시판 모듈의
     * *기본값* 경로에서 고친 것과 같은 실패가 한 계층 위에 남아 있었다).
     *
     * 반대로 오리진만 붙이면 레이아웃이 리터럴로 적은 사이트 경로(`/img/og.png`)에
     * 접두사를 붙일 주체가 사라진다. 두 입력이 같은 자리에 오므로 **접두사를 멱등으로
     * 보정한 뒤 오리진을 붙인다**.
     *
     * 그 보정 규칙은 `AssetUrl::siteAbsolute()` 가 소유하고, 절대 주소의 본체는 사이트 주소 기준
     * `SiteUrl::absolute()`(`SeoUrl::absolute()` 와 같은 출처 — 요청 Host 비의존)다. 종전에는 같은 규칙이
     * 여기와 `ComponentHtmlMapper` 두 곳에 **세 벌의 독립 사본**으로 살아 있었고, 갈려도
     * 예외가 나지 않아(그 자산만 404) 대조할 장치가 없었다.
     *
     * @param  string  $url  레이아웃 표현식 평가 결과
     * @return string 절대 URL (판정 대상이 아니면 원본 그대로)
     */
    private function absoluteUrl(string $url): string
    {
        return AssetUrl::siteAbsolute($url);
    }

    /**
     * 정수 값 해석 — 명시값 우선, 없으면 코어 설정 fallback.
     *
     * @param  mixed  $value  레이아웃 선언 값 (int|string expr|null)
     * @param  string  $settingKey  코어 설정 키
     * @param  array  $context  데이터 컨텍스트 (표현식 평가용)
     * @return int|null 정수 또는 null
     */
    private function resolveIntOrSetting(mixed $value, string $settingKey, array $context): ?int
    {
        if ($value === null || $value === '') {
            $default = g7_core_settings($settingKey);

            return is_numeric($default) ? (int) $default : null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value)) {
            $evaluated = $this->evaluator->evaluate($value, $context);

            return is_numeric($evaluated) ? (int) $evaluated : null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * 구조화 데이터를 재귀적으로 표현식 평가합니다.
     *
     * @param  array  $data  구조화 데이터
     * @param  array  $context  데이터 컨텍스트
     * @param  string  $path  진단 이름표에 쓰는 이 객체의 위치(예: `structured_data.author`) — 7.2.3
     * @return array 평가된 데이터
     */
    private function resolveStructuredDataRecursive(array $data, array $context, string $path = 'structured_data'): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $resolved = $this->resolveStructuredDataRecursive($value, $context, $path.'.'.$key);
                // @type이 있는 하위 객체에서 필수 값이 모두 빈 문자열이면 제거
                // 예: aggregateRating의 ratingValue/reviewCount가 모두 빈 경우
                if ($this->isEmptyStructuredDataObject($resolved)) {
                    continue;
                }
                $result[$key] = $resolved;
            } elseif (is_string($value)) {
                $evaluated = ExpressionDiagnostics::instance()->withSource($path.'.'.$key, fn () => $this->evaluator->evaluate($value, $context));
                // 구조화 데이터의 description 필드는 HTML 태그 제거
                $result[$key] = ($key === 'description') ? $this->stripHtml($evaluated) : $evaluated;
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * 구조화 데이터 하위 객체가 실질적으로 비어있는지 확인합니다.
     *
     * @type 키가 있는 객체에서, @type 외 필드 중 하나라도 빈 문자열이면
     *              해당 객체를 JSON-LD에서 제거합니다.
     *              예: aggregateRating의 ratingValue=""이면, bestRating="5"가 있더라도 제거됩니다.
     *              Google 구조화 데이터 검증에서 필수 필드가 빈 값이면 에러로 처리되기 때문입니다.
     *
     * @param  array  $resolved  평가된 구조화 데이터 객체
     * @return bool 비어있으면 true
     */
    private function isEmptyStructuredDataObject(array $resolved): bool
    {
        if (! isset($resolved['@type'])) {
            return false;
        }

        foreach ($resolved as $key => $value) {
            if ($key === '@type') {
                continue;
            }
            if ($value === '' || $value === null) {
                return true;
            }
        }

        return false;
    }

    /**
     * HTML 태그를 제거하고 공백을 정규화합니다.
     *
     * @param  string  $html  HTML 문자열
     * @return string 순수 텍스트
     */
    private function stripHtml(string $html): string
    {
        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $text = preg_replace('/\s+/', ' ', $text);

        return trim($text);
    }
}
