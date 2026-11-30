<?php

namespace Tests\Unit\Seo;

use App\Seo\HtmlSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 봇 화면 정화기의 회원 작성 본문 링크 rel 정리(`sanitizeContent(..., ugcLinks: true)`)가 일반 화면 HtmlContent 와 같은 판정을 내린다
 *
 * 기대값은 브라우저 URL 해석(WHATWG `new URL(href, 'https://site.test/board/1')` 의 protocol·host)으로 뽑은 값이다 — 일반 화면
 * HtmlContent 가 같은 방식으로 판정하므로, 이 표가 맞으면 두 화면이 같은 링크에 같은 rel 을 단다.
 *
 * @scenario-manifest tests/scenarios/ugc-link-rel.yaml
 */
class HtmlSanitizerUgcLinksTest extends TestCase
{
    /**
     * 사이트 주소를 고정한다 (같은 호스트 판정의 기준).
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://site.test']);
    }

    /**
     * 브라우저가 다른 호스트로 여는 주소인지 — 사례별 기대값 (true = 외부)
     *
     * @return array<string, array{0: string, 1: bool}> 사례 이름 => [href, 외부 여부]
     */
    public static function hrefProvider(): array
    {
        $bs = '\\';

        return [
            'https 외부' => ['https://evil.example/x', true],
            'http 외부' => ['http://evil.example', true],
            '스킴 없는 //host' => ['//evil.example/x', true],
            '슬래시+역슬래시' => ['/'.$bs.'evil.example/x', true],
            '역슬래시 두 개' => [$bs.$bs.'evil.example', true],
            '역슬래시+슬래시' => [$bs.'/evil.example', true],
            '같은 스킴 슬래시 생략은 상대 주소' => ['https:evil.example', false],
            '다른 스킴 슬래시 생략은 호스트' => ['http:evil.example', true],
            '슬래시 세 개' => ['https:///evil.example', true],
            '스킴 뒤 슬래시+역슬래시' => ['https:/'.$bs.'evil.example', true],
            '절대 경로' => ['/path', false],
            '조각' => ['#a', false],
            '질의' => ['?q=1', false],
            'mailto' => ['mailto:a@b.c', false],
            'javascript' => ['javascript:alert(1)', false],
            'tel' => ['tel:123', false],
            '상대 경로' => ['relative/page', false],
            '호스트 대소문자' => ['https://SITE.test/x', false],
            '기본 포트 명시' => ['https://site.test:443/x', false],
            '다른 포트' => ['https://site.test:8443/x', true],
            '같은 호스트 http' => ['http://site.test/x', false],
            'http 에 443 포트' => ['http://site.test:443/x', true],
            '앞 공백' => [' https://evil.example', true],
            '앞 제어문자(C0)' => ["\x01https://evil.example", true],
            '스킴 안 탭' => ["ht\ttps://evil.example", true],
            '같은 호스트 //host' => ['//site.test/x', false],
            '사용자 정보' => ['https://user@evil.example/', true],
            '사이트 이름을 사용자 정보로 위장' => ['https://site.test@evil.example/', true],
            '스킴·호스트 대문자' => ['HTTPS://EVIL.example', true],
            '같은 호스트 슬래시+역슬래시' => ['/'.$bs.'site.test/x', false],
        ];
    }

    /**
     * 사례마다 외부면 `noopener noreferrer nofollow ugc`, 아니면 작성자 rel 을 지운다 — 브라우저 판정과 같다.
     *
     * @param  string  $href  링크 주소
     * @param  bool  $external  브라우저 기준 외부 여부
     * @return void 반환값 없음
     *
     * @scenario ugc_links=true, link=external, mode=html, surface=bot
     *
     * @effects bot_external_judgement_matches_browser, external_link_gets_ugc_rel, author_rel_overridden, internal_link_rel_removed
     */
    #[DataProvider('hrefProvider')]
    public function test_bot_rel_matches_browser_url_resolution(string $href, bool $external): void
    {
        $html = '<p><a href="'.htmlspecialchars($href, ENT_QUOTES).'" rel="opener">링크</a></p>';

        $out = app(HtmlSanitizer::class)->sanitizeContent($html, null, true);

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?><div>'.$out.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        $anchor = $dom->getElementsByTagName('a')->item(0);

        if ($anchor === null || ! $anchor->hasAttribute('href')) {
            // 정화기가 위험 스킴(javascript:)의 href 나 링크 자체를 지운 경우 — 이동하지 않는 링크라 rel 판정 대상이 아니다
            // (일반 화면 HtmlContent 도 `a[href]` 만 다시 정한다 — 두 화면이 같다)
            $this->assertFalse($external, "외부 링크가 사라졌다: {$href}");

            return;
        }

        $rel = $anchor->getAttribute('rel');
        if ($external) {
            $this->assertSame('noopener noreferrer nofollow ugc', $rel, "외부로 판정해야 한다: {$href}");
        } else {
            $this->assertNotSame('noopener noreferrer nofollow ugc', $rel, "내부로 판정해야 한다: {$href}");
            $this->assertStringNotContainsString('opener', str_replace('noopener', '', $rel), "작성자 rel 이 남았다: {$href}");
        }
    }

    /**
     * 같은 사이트 링크가 새 창이면 `noopener noreferrer` 만 단다(nofollow 없음).
     *
     * @return void 반환값 없음
     *
     * @scenario ugc_links=true, link=internal, mode=html, surface=bot
     *
     * @effects internal_blank_target_keeps_noopener
     */
    public function test_internal_blank_target_gets_noopener_only(): void
    {
        $out = app(HtmlSanitizer::class)->sanitizeContent('<p><a href="/board/2" target="_blank" rel="opener">a</a></p>', null, true);

        $this->assertStringContainsString('rel="noopener noreferrer"', $out);
        $this->assertStringNotContainsString('nofollow', $out);
    }
}
