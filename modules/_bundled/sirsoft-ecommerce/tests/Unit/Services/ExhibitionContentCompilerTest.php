<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Services;

use Modules\Sirsoft\Ecommerce\Services\Exhibition\ExhibitionContentCompiler;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 기획전 본문 정화와 스타일 가두기
 *
 * @scenario-manifest tests/scenarios/exhibition-admin.yaml
 */
class ExhibitionContentCompilerTest extends ModuleTestCase
{
    /**
     * 한 로케일 본문을 컴파일한다.
     *
     * @param  string  $html  운영자가 쓴 HTML
     * @return array{content: array<string, string>, content_css: array<string, string>, source_css: array<string, string>, dropped: int} 결과
     */
    private function compile(string $html): array
    {
        return app(ExhibitionContentCompiler::class)->compile(['ko' => $html], 'abc123');
    }

    /**
     * style 블록이 HTML 에서 빠져 원문으로 보관되고, class·선택자에 접두사가 붙어 구역 아래로 갇힌다
     *
     * @scenario case=style_scoped
     *
     * @effects exhibition_content_style_scoped
     *
     * @return void 반환값 없음
     */
    public function test_style_is_extracted_prefixed_and_scoped(): void
    {
        $result = $this->compile('<style>.hero{display:flex;gap:16px} .hero p{color:#c00}</style><div class="hero"><p>안녕</p></div>');

        $this->assertStringNotContainsString('<style', $result['content']['ko']);
        $this->assertStringContainsString('class="gx-hero"', $result['content']['ko']);
        $this->assertSame('.hero{display:flex;gap:16px} .hero p{color:#c00}', $result['source_css']['ko']);
        $css = $result['content_css']['ko'];
        $this->assertStringContainsString('.gxs-abc123 .gx-hero', $css);
        $this->assertStringContainsString('.gxs-abc123 .gx-hero p', $css);
        $this->assertStringContainsString('display: flex', $css);
        $this->assertSame(0, $result['dropped']);
    }

    /**
     * 미디어 쿼리(@media) 안 일반 규칙은 남는다
     *
     * @scenario case=style_media
     *
     * @effects exhibition_content_style_scoped
     *
     * @return void 반환값 없음
     */
    public function test_media_rules_are_kept(): void
    {
        $css = $this->compile('<style>@media (max-width: 767px){.a{color:red}}</style><p class="a">x</p>')['content_css']['ko'];

        $this->assertStringContainsString('@media', $css);
        $this->assertStringContainsString('.gxs-abc123 .gx-a', $css);
    }

    /**
     * 정책 밖 규칙·선언은 버려지고 그 수가 나온다
     *
     * @scenario case=style_dropped
     *
     * @effects exhibition_content_style_dropped
     *
     * @return void 반환값 없음
     */
    public function test_forbidden_rules_and_declarations_are_dropped(): void
    {
        $result = $this->compile('<style>@import url(x); @font-face{font-family:a;src:url(a.woff)} @keyframes k{from{opacity:0}}'
            .' body{display:none} *{color:red} #c{color:red} .a{position:fixed;inset:0} .b{background:url(x)}'
            .' .c{color:e\\78 pression(1)} .d{z-index:9999;color:blue !important} .e{cursor:pointer} .ok{color:blue}</style><p class="ok">x</p>');

        $css = $result['content_css']['ko'];
        $this->assertStringContainsString('.gxs-abc123 .gx-ok', $css);
        $this->assertStringContainsString('.gxs-abc123 .gx-d', $css);
        $this->assertStringNotContainsString('important', $css);
        $this->assertStringNotContainsString('z-index', $css);
        $this->assertStringNotContainsString('@import', $css);
        $this->assertStringNotContainsString('@font-face', $css);
        $this->assertStringNotContainsString('@keyframes', $css);
        $this->assertStringNotContainsString('fixed', $css);
        $this->assertStringNotContainsString('url(', $css);
        $this->assertStringNotContainsString('cursor', $css);
        $this->assertStringNotContainsString('#c', $css);
        $this->assertStringNotContainsString('display: none', $css);
        $this->assertGreaterThanOrEqual(10, $result['dropped']);
    }

    /**
     * 버리는 규칙·선언 하나씩 — [CSS 원문, 결과에 없어야 할 조각, 결과에 남아야 할 조각, 버린 수]
     *
     * @return array<string, array{0: string, 1: array<int, string>, 2: array<int, string>, 3: int}> 사례
     */
    public static function droppedConstructs(): array
    {
        $ok = ' .ok{color:green}';

        return [
            '@import' => ['@import url(x.css);'.$ok, ['@import', 'x.css'], [], 1],
            '@font-face' => ['@font-face{font-family:a;src:url(a.woff)}'.$ok, ['@font-face', 'a.woff'], [], 1],
            '@keyframes' => ['@keyframes k{from{opacity:0}}'.$ok, ['@keyframes', 'opacity'], [], 1],
            'id 선택자' => ['#c{color:red}'.$ok, ['#c', 'red'], [], 1],
            'body' => ['body{color:red}'.$ok, ['body', 'red'], [], 1],
            '* 단독' => ['*{color:red}'.$ok, ['*', 'red'], [], 1],
            'position: fixed' => ['.a{position:fixed}'.$ok, ['fixed', 'position', '.gx-a'], [], 1],
            'url()' => ['.a{background-color:url(x.png)}'.$ok, ['url(', 'x.png'], [], 1],
            'expression()' => ['.a{width:expression(alert(1))}'.$ok, ['expression', 'alert'], [], 1],
            // 선택자의 이스케이프는 그대로 남아 버려지고, 값의 이스케이프는 파서가 풀어 금지 낱말 검사를 받는다
            '역슬래시 이스케이프(선택자)' => ['.\61 {color:red}'.$ok, ['\\', 'red'], [], 1],
            '역슬래시 이스케이프(값)' => ['.a{color:e\78 pression(1)}'.$ok, ['\\', 'expression'], [], 1],
            '!important' => ['.ok{color:green !important}', ['important'], ['color: green'], 0],
            '허용 밖 속성' => ['.a{cursor:pointer}'.$ok, ['cursor', 'pointer'], [], 1],
            'z-index: 9999' => ['.a{z-index:9999}'.$ok, ['z-index', '9999'], [], 1],
        ];
    }

    /**
     * 정책 밖 규칙·선언은 하나씩 따로 넣어도 각각 버려지고, 같이 쓴 허용 규칙은 남는다
     *
     * @scenario case=style_dropped_each
     *
     * @effects exhibition_content_style_dropped
     *
     * @param  string  $css  CSS 원문
     * @param  array<int, string>  $absent  결과에 없어야 할 조각
     * @param  array<int, string>  $kept  결과에 남아야 할 조각
     * @param  int  $dropped  버린 수
     * @return void 반환값 없음
     */
    #[DataProvider('droppedConstructs')]
    public function test_each_forbidden_construct_is_dropped(string $css, array $absent, array $kept, int $dropped): void
    {
        $result = $this->compile('<style>'.$css.'</style><p class="ok">x</p>');
        $scoped = $result['content_css']['ko'];

        $this->assertStringContainsString('.gxs-abc123 .gx-ok', $scoped);
        foreach ($absent as $needle) {
            $this->assertStringNotContainsString($needle, $scoped);
        }
        foreach ($kept as $needle) {
            $this->assertStringContainsString($needle, $scoped);
        }
        $this->assertSame($dropped, $result['dropped']);
    }

    /**
     * 스크립트·이벤트 속성은 지워지고 스타일 안에 끼운 닫는 태그로 스크립트를 넣을 수 없다
     *
     * @scenario case=script_removed
     *
     * @effects exhibition_content_sanitized
     *
     * @return void 반환값 없음
     */
    public function test_scripts_and_event_handlers_are_removed(): void
    {
        $result = $this->compile('<style>.a{color:red}</style><script>alert(1)</script><p onclick="x()" class="a">본문</p>'
            .'<style>.b{color:blue}</style><script>alert(2)</script>');

        $this->assertStringNotContainsString('script', $result['content']['ko']);
        $this->assertStringNotContainsString('onclick', $result['content']['ko']);
        $this->assertStringNotContainsString('alert', $result['content_css']['ko']);
    }

    /**
     * 표·이미지·정렬 서식과 편집기 감싸개 class 는 유지된다
     *
     * @scenario case=format_kept
     *
     * @effects exhibition_content_sanitized
     *
     * @return void 반환값 없음
     */
    public function test_editor_formatting_is_kept(): void
    {
        $html = $this->compile('<p style="text-align:center"><strong>굵게</strong></p><figure class="table"><table><tbody><tr><td>칸</td></tr></tbody></table></figure>'
            .'<p><img src="https://example.com/a.jpg" alt="설명" width="300" height="200"></p>')['content']['ko'];

        $this->assertStringContainsString('text-align:center', str_replace(' ', '', $html));
        $this->assertStringContainsString('<strong>굵게</strong>', $html);
        $this->assertStringContainsString('<figure class="table">', $html);
        $this->assertStringContainsString('<td>칸</td>', $html);
        $this->assertStringContainsString('<img src="https://example.com/a.jpg" alt="설명" width="300" height="200"', $html);
    }

    /**
     * 관리자 재조회 때 운영자가 쓴 원문(style + 접두사 없는 class)으로 되살린다
     *
     * @scenario case=restore
     *
     * @effects exhibition_content_restored
     *
     * @return void 반환값 없음
     */
    public function test_restore_returns_operator_source(): void
    {
        $compiler = app(ExhibitionContentCompiler::class);
        $result = $compiler->compile(['ko' => '<style>.hero{color:red}</style><div class="hero big">x</div>'], 'k1');

        $restored = $compiler->restore($result['content'], $result['source_css']);

        $this->assertSame('<style>.hero{color:red}</style><div class="hero big">x</div>', $restored['ko']);
    }

    /**
     * 기존 상품 설명(content 프로필)은 class 와 style 블록이 여전히 빠진다
     *
     * @scenario case=content_profile_unchanged
     *
     * @effects exhibition_content_sanitized
     *
     * @return void 반환값 없음
     */
    public function test_existing_content_profile_still_strips_class(): void
    {
        $compiler = new class extends ExhibitionContentCompiler
        {
            /**
             * content 프로필 정화를 그대로 부른다.
             *
             * @param  string  $html  정화할 본문
             * @return string 정화 결과
             */
            public function content(string $html): string
            {
                return $this->purifyHtml($html, 'content');
            }
        };

        $html = $compiler->content('<style>p{color:red}</style><p class="hero">x</p>');

        $this->assertStringNotContainsString('class=', $html);
        $this->assertStringNotContainsString('color:red', $html);
    }
}
