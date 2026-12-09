<?php

namespace Tests\Feature\Seo;

use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * seo-preview.blade.php 테스트.
 *
 * 봇 미리보기는 검색엔진 탭·레이아웃·모듈/코어 SEO 설정이 산출한 데이터만 보여준다.
 * 본 블레이드는 그 산출물(title/description/keywords/canonical/hreflang/og/twitter/JSON-LD/
 * 소유권 확인 메타)만 렌더하고, SEO 설정 산출물이 아닌 것(body 컴포넌트 마크업·CSS·charset/
 * viewport/generator 시스템 메타·Google Analytics 추적 스크립트)은 포함하지 않는다.
 */
class SeoPreviewBladeTest extends TestCase
{
    /**
     * 운영 seo.blade.php / seo-preview.blade.php 가 공유하는 $viewData 형태(대표 값)를 만듭니다.
     *
     * @param  array<string, mixed>  $overrides  덮어쓸 값
     * @return array<string, mixed> 뷰 변수
     */
    private function viewData(array $overrides = []): array
    {
        return array_merge([
            'locale' => 'ko',
            'title' => '베이직 오버핏 코튼 티셔츠',
            'titleSuffix' => ' | 코지홈',
            'description' => '사계절 입기 좋은 오버핏 기본 티셔츠',
            'keywords' => '티셔츠,오버핏',
            'canonicalUrl' => 'https://example.com/shop/products/1',
            'hreflangTags' => '<link rel="alternate" hreflang="en" href="https://example.com/shop/products/1?locale=en">',
            'ogTags' => '<meta property="og:type" content="product"><meta property="og:title" content="베이직 오버핏 코튼 티셔츠">',
            'twitterTags' => '<meta name="twitter:card" content="summary_large_image">',
            'jsonLd' => '{"@type":"Product","name":"베이직 오버핏 코튼 티셔츠"}',
            'bodyHtml' => '<div class="app-chrome"><button>장바구니</button><nav><a href="/login">로그인</a></nav></div>',
            'googleAnalyticsId' => 'G-XXXX',
            'googleVerification' => 'gverify123',
            'naverVerification' => 'nverify456',
            'stylesheets' => ['/api/templates/assets/sirsoft-basic/css/components.css', 'https://cdnjs.cloudflare.com/font-awesome.css'],
            'extraHeadTags' => '',
            'extraBodyEnd' => '',
            'generatorTag' => '<meta name="generator" content="GnuBoard7">',
        ], $overrides);
    }

    /**
     * 미리보기 블레이드를 렌더합니다.
     *
     * @param  array<string, mixed>  $overrides  덮어쓸 뷰 변수
     * @return string 렌더 결과 HTML
     */
    private function renderPreview(array $overrides = []): string
    {
        return View::make('seo-preview', $this->viewData($overrides))->render();
    }

    /**
     * SEO 설정 산출물(title·description·keywords·canonical·hreflang·og·twitter·JSON-LD·소유권 확인 메타)은 포함된다.
     *
     * @scenario view=seo_preview, content=seo_output
     *
     * @effects seo_preview_includes_seo_outputs
     *
     * @return void 반환값 없음
     */
    public function test_seo_설정_산출물은_포함된다(): void
    {
        $out = $this->renderPreview();

        $this->assertStringContainsString('<title>베이직 오버핏 코튼 티셔츠 | 코지홈</title>', $out);
        $this->assertStringContainsString('name="description"', $out);
        $this->assertStringContainsString('name="keywords"', $out);
        $this->assertStringContainsString('rel="canonical"', $out);
        $this->assertStringContainsString('hreflang="en"', $out);
        $this->assertStringContainsString('property="og:title"', $out);
        $this->assertStringContainsString('name="twitter:card"', $out);
        $this->assertStringContainsString('application/ld+json', $out);
        $this->assertStringContainsString('"@type":"Product"', $out);
        // 사이트 소유권 확인 메타 = 검색엔진 SEO 설정 산출물.
        $this->assertStringContainsString('google-site-verification', $out);
        $this->assertStringContainsString('naver-site-verification', $out);
    }

    /**
     * SEO 설정 산출물이 아닌 것(body·CSS·시스템 메타·GA 스크립트)은 미리보기에서 빠진다.
     *
     * @scenario view=seo_preview, content=non_seo_output
     *
     * @effects seo_preview_excludes_non_seo_outputs
     *
     * @return void 반환값 없음
     */
    public function test_seo_설정_산출물이_아닌_것은_제외된다(): void
    {
        $out = $this->renderPreview();

        // body 컴포넌트 마크업 — 페이지 본문(검색엔진 탭과 무관).
        $this->assertStringNotContainsString('app-chrome', $out);
        $this->assertStringNotContainsString('장바구니', $out);
        $this->assertStringNotContainsString('<button', $out);
        // CSS 에셋.
        $this->assertStringNotContainsString('app.css', $out);
        $this->assertStringNotContainsString('components.css', $out);
        $this->assertStringNotContainsString('font-awesome', $out);
        // 시스템 기본 메타(charset/viewport/generator).
        $this->assertStringNotContainsString('charset', $out);
        $this->assertStringNotContainsString('viewport', $out);
        $this->assertStringNotContainsString('generator', $out);
        // Google Analytics 추적 스크립트(검색 노출 산출물 아님).
        $this->assertStringNotContainsString('googletagmanager', $out);
        // body 영역 자체 미포함.
        $this->assertStringNotContainsString('<body', $out);
    }

    /**
     * keywords 가 비면 keywords 메타를 내지 않는다.
     *
     * @scenario view=seo_preview, content=empty_optional
     *
     * @effects seo_preview_omits_empty_optional_tags
     *
     * @return void 반환값 없음
     */
    public function test_keywords_없으면_keywords_메타_미출력(): void
    {
        $out = $this->renderPreview(['keywords' => '']);
        $this->assertStringNotContainsString('name="keywords"', $out);
    }

    /**
     * JSON-LD 가 비면 구조화 데이터 스크립트를 내지 않는다.
     *
     * @scenario view=seo_preview, content=empty_optional
     *
     * @effects seo_preview_omits_empty_optional_tags
     *
     * @return void 반환값 없음
     */
    public function test_json_ld_없으면_구조화_스크립트_미출력(): void
    {
        $out = $this->renderPreview(['jsonLd' => '']);
        $this->assertStringNotContainsString('application/ld+json', $out);
    }

    /**
     * 운영 seo 블레이드: og:locale 은 ogLocale(언어_지역), og:locale:alternate 는 목록만큼, html lang 은 locale 그대로다(공개 #172).
     *
     * @scenario view=seo, content=og_locale
     *
     * @effects seo_blades_render_og_locale_and_alternates
     *
     * @return void 반환값 없음
     */
    public function test_운영_블레이드_og_locale_과_alternate_출력(): void
    {
        $out = View::make('seo', $this->viewData($this->ogLocaleViewData()))->render();

        $this->assertOgLocaleTags($out);
        $this->assertStringContainsString('<html lang="ko"', $out);
        $this->assertStringContainsString('<meta name="theme-color" content="#000">', $out);
    }

    /**
     * 미리보기 블레이드: og:locale·alternate 를 운영 블레이드와 같게 낸다(공개 #172).
     *
     * @scenario view=seo_preview, content=og_locale
     *
     * @effects seo_blades_render_og_locale_and_alternates
     *
     * @return void 반환값 없음
     */
    public function test_미리보기_블레이드_og_locale_과_alternate_출력(): void
    {
        $this->assertOgLocaleTags($this->renderPreview($this->ogLocaleViewData()));
    }

    /**
     * og:locale 확인용 뷰 변수를 만듭니다.
     *
     * @return array<string, mixed> 덮어쓸 뷰 변수
     */
    private function ogLocaleViewData(): array
    {
        return [
            'ogLocale' => 'ko_KR',
            'ogLocaleAlternates' => ['en_US', 'ja_JP'],
            'extraMetaTags' => '    <meta name="theme-color" content="#000">'."\n",
        ];
    }

    /**
     * og:locale 1개와 alternate 2개가 출력됐는지 확인합니다.
     *
     * @param  string  $out  렌더 결과 HTML
     * @return void 반환값 없음
     */
    private function assertOgLocaleTags(string $out): void
    {
        $this->assertStringContainsString('<meta property="og:locale" content="ko_KR">', $out);
        $this->assertSame(2, substr_count($out, 'property="og:locale:alternate"'));
        $this->assertStringContainsString('<meta property="og:locale:alternate" content="ja_JP">', $out);
    }
}
