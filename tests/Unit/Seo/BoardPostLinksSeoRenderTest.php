<?php

namespace Tests\Unit\Seo;

use App\Seo\ComponentHtmlMapper;
use App\Seo\ExpressionEvaluator;
use Tests\TestCase;

/**
 * 봇 화면이 사용자 글 보기의 링크 목록 조각(`_post_links`)을 행까지 그린다
 *
 * 브라우저 실측(2026-11-29): 봇 UA 로 받은 글 보기에 링크 조각 제목(「링크」)만 있고 행이 비었다 — 조각의 반복 source 가
 * 중괄호 없는 식(`post?.data?.links ?? []`)이었는데, 봇 렌더러는 반복 source 를 `{{ }}` 식으로만 계산하고 그 밖은 점 경로로만
 * 읽는다(일반 화면 엔진은 둘 다 받는다). 템플릿의 실제 `seo-config.json` 과 실제 조각 JSON 으로 그린다.
 *
 * @scenario-manifest tests/scenarios/board-post-links-seo.yaml
 */
class BoardPostLinksSeoRenderTest extends TestCase
{
    /**
     * 실제 템플릿 SEO 설정으로 조각을 그립니다.
     *
     * @param  array<string, mixed>  $context  렌더 문맥
     * @return string 렌더 결과 HTML
     */
    private function renderPartial(array $context): string
    {
        $base = base_path('templates/_bundled/sirsoft-basic');
        $config = json_decode((string) file_get_contents($base.'/seo-config.json'), true);
        $partial = json_decode((string) file_get_contents($base.'/layouts/partials/board/show/_post_links.json'), true);

        $mapper = new ComponentHtmlMapper;
        $mapper->setComponentMap($config['component_map'] ?? []);
        $mapper->setRenderModes($config['render_modes'] ?? []);
        $mapper->setSelfClosing($config['self_closing'] ?? []);
        if (isset($config['text_props'])) {
            $mapper->setTextProps($config['text_props']);
        }
        if (isset($config['attr_map'])) {
            $mapper->setAttrMap($config['attr_map']);
        }

        $components = $partial['components'] ?? [$partial];

        return $mapper->render($components, $context, new ExpressionEvaluator);
    }

    /**
     * 링크 2개인 공개 글 — 행 2개가 실제 주소·표시 이름·rel 로 나온다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=links_rendered
     *
     * @effects bot_link_rows_rendered, bot_link_rows_use_ugc_rel
     */
    public function test_bot_renders_each_link_row(): void
    {
        $html = $this->renderPartial([
            'post' => ['data' => [
                'status' => 'published',
                'content' => '<p>본문</p>',
                'board' => ['use_link' => true],
                'links' => [
                    ['id' => 1, 'url' => 'https://example.org/a', 'title' => '첫 링크', 'display_text' => '첫 링크', 'click_count' => 3],
                    ['id' => 2, 'url' => 'https://example.com/b', 'title' => null, 'display_text' => 'https://example.com/b', 'click_count' => 0],
                ],
            ]],
            'route' => ['slug' => 'free', 'id' => 10],
            '_local' => [],
        ]);

        $this->assertSame(2, substr_count($html, 'data-testid="post-link-anchor"'), $html);
        $this->assertStringContainsString('href="https://example.org/a"', $html);
        $this->assertStringContainsString('첫 링크', $html);
        $this->assertStringContainsString('href="https://example.com/b"', $html);
        $this->assertStringContainsString('rel="noopener noreferrer nofollow ugc"', $html);
    }

    /**
     * 링크가 없으면 조각 자체가 없다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=no_links
     *
     * @effects bot_link_section_hidden_without_links
     */
    public function test_bot_hides_section_without_links(): void
    {
        $html = $this->renderPartial([
            'post' => ['data' => ['status' => 'published', 'content' => '<p>본문</p>', 'board' => ['use_link' => true], 'links' => []]],
            'route' => ['slug' => 'free', 'id' => 10],
            '_local' => [],
        ]);

        $this->assertStringNotContainsString('post-link-anchor', $html);
    }
}
