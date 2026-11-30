<?php

namespace Tests\Unit\Seo;

use App\Seo\ComponentHtmlMapper;
use App\Seo\ExpressionEvaluator;
use App\Seo\HtmlSanitizer;
use Tests\TestCase;

/**
 * 봇 화면 HtmlContent 의 ugcLinks 전달 테스트
 *
 * 회원이 쓴 본문(게시판 글·리뷰)을 그리는 HtmlContent 는 레이아웃에서 `ugcLinks` 를 켠다. 봇 화면 매퍼(ComponentHtmlMapper)가
 * 그 prop 을 읽어 HtmlSanitizer::sanitizeContent(..., ugcLinks: true) 로 넘겨야 일반 화면과 같은 rel 이 나온다. prop 이 없거나
 * 거짓이면(운영자 본문) 종전 동작 — 작성자 rel 을 그대로 두고, rel 없는 외부 링크에만 `noopener noreferrer` 를 단다.
 */
class ComponentHtmlMapperUgcLinksTest extends TestCase
{
    private ComponentHtmlMapper $mapper;

    private ExpressionEvaluator $evaluator;

    /** 작성자가 rel 을 적은 외부 링크 + rel 없는 외부 링크 + 같은 사이트 링크 */
    private const CONTENT = '<p><a href="https://evil.example/a" rel="opener">외부</a>'
        .'<a href="https://plain.example/b">평범</a>'
        .'<a href="/board/2" rel="opener">내부</a></p>';

    /**
     * 매퍼를 HtmlContent 한 종류만 아는 상태로 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://site.test']);

        $this->mapper = new ComponentHtmlMapper;
        $this->evaluator = new ExpressionEvaluator;
        $this->mapper->setComponentMap([
            'HtmlContent' => ['tag' => 'div', 'render' => 'html_content', 'props_source' => 'content'],
        ]);
        $this->mapper->setRenderModes(['html_content' => ['type' => 'raw', 'source' => '$props_source']]);
        $this->mapper->setSelfClosing([]);
        $this->mapper->setTextProps(['text']);
        $this->mapper->setAttrMap([]);
        $this->mapper->setAllowedAttrs(['class']);
    }

    /**
     * ugcLinks 가 켜지면 외부 링크는 작성자 rel 을 덮어 nofollow ugc, 내부 링크는 작성자 rel 을 지운다.
     *
     * @scenario case=ugc_links_prop_is_passed_to_sanitizer
     *
     * @effects bot_mapper_passes_ugc_links_to_sanitizer
     *
     * @return void 반환값 없음
     */
    public function test_ugc_links_prop_is_passed_to_sanitizer(): void
    {
        $html = $this->renderContent(['ugcLinks' => true]);

        $this->assertSame('noopener noreferrer nofollow ugc', $this->relOf($html, 'https://evil.example/a'));
        $this->assertSame('noopener noreferrer nofollow ugc', $this->relOf($html, 'https://plain.example/b'));
        $this->assertNull($this->relOf($html, '/board/2'), '같은 사이트 링크의 작성자 rel 이 남았다');
    }

    /**
     * ugcLinks 는 표현식으로도 켤 수 있다 (레이아웃 바인딩).
     *
     * @scenario case=ugc_links_expression_is_evaluated
     *
     * @effects bot_mapper_evaluates_ugc_links_expression
     *
     * @return void 반환값 없음
     */
    public function test_ugc_links_expression_is_evaluated(): void
    {
        $html = $this->renderContent(['ugcLinks' => '{{flags.ugc}}'], ['flags' => ['ugc' => true]]);
        $this->assertSame('noopener noreferrer nofollow ugc', $this->relOf($html, 'https://evil.example/a'));

        $off = $this->renderContent(['ugcLinks' => '{{flags.ugc}}'], ['flags' => ['ugc' => false]]);
        $this->assertSame('opener', $this->relOf($off, 'https://evil.example/a'));
    }

    /**
     * prop 이 없거나 거짓이면 종전 동작 그대로다 (운영자 본문 회귀).
     *
     * @scenario case=without_ugc_links_previous_behavior_is_kept
     *
     * @effects bot_mapper_keeps_previous_behavior_without_ugc_links
     *
     * @return void 반환값 없음
     */
    public function test_without_ugc_links_previous_behavior_is_kept(): void
    {
        foreach ([[], ['ugcLinks' => false]] as $props) {
            $html = $this->renderContent($props);

            $this->assertSame('opener', $this->relOf($html, 'https://evil.example/a'), '꺼짐인데 작성자 rel 이 바뀌었다');
            $this->assertSame('noopener noreferrer', $this->relOf($html, 'https://plain.example/b'));
            $this->assertSame('opener', $this->relOf($html, '/board/2'));
            $this->assertStringNotContainsString('nofollow', $html);
        }

        // 정화기 기본 인자(ugcLinks 생략)도 종전 동작
        $direct = app(HtmlSanitizer::class)->sanitizeContent(self::CONTENT);
        $this->assertStringNotContainsString('nofollow', $direct);
        $this->assertSame('opener', $this->relOf($direct, 'https://evil.example/a'));
    }

    /**
     * HtmlContent 하나를 렌더합니다.
     *
     * @param  array<string, mixed>  $props  추가 props
     * @param  array<string, mixed>  $context  데이터 문맥
     * @return string 렌더 결과
     */
    private function renderContent(array $props, array $context = []): string
    {
        return $this->mapper->render(
            [['name' => 'HtmlContent', 'props' => ['content' => '{{post.content}}'] + $props]],
            ['post' => ['content' => self::CONTENT]] + $context,
            $this->evaluator
        );
    }

    /**
     * 렌더 결과에서 지정한 href 링크의 rel 을 읽습니다.
     *
     * @param  string  $html  렌더 결과
     * @param  string  $href  찾을 href
     * @return string|null rel (없으면 null)
     */
    private function relOf(string $html, string $href): ?string
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

        foreach ($dom->getElementsByTagName('a') as $anchor) {
            if ($anchor->getAttribute('href') === $href) {
                return $anchor->hasAttribute('rel') ? $anchor->getAttribute('rel') : null;
            }
        }

        $this->fail("링크를 찾지 못했다: {$href}");
    }
}
