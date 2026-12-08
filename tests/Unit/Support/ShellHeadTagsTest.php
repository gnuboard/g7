<?php

namespace Tests\Unit\Support;

use App\Support\ShellHeadTags;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * 셸 head 확장 태그 허용 규칙(ShellHeadTags) 테스트 — 공개 #173.
 */
class ShellHeadTagsTest extends TestCase
{
    /**
     * meta(name·property)·link(icon·manifest·alternate·canonical) 는 허용되고 속성 순서가 정리된다.
     *
     * @scenario case=allowed_tags
     *
     * @effects shell_head_tags_allow_meta_and_link_allowlist
     *
     * @return void 반환값 없음
     */
    public function test_allows_meta_and_allowlisted_links(): void
    {
        $out = ShellHeadTags::normalize([
            ['tag' => 'meta', 'attrs' => ['content' => '#112233', 'name' => 'theme-color', 'media' => '(prefers-color-scheme: dark)']],
            ['tag' => 'meta', 'attrs' => ['property' => 'fb:app_id', 'content' => '123']],
            ['tag' => 'link', 'attrs' => ['rel' => 'icon', 'href' => '/icons/a.png', 'sizes' => '192x192', 'type' => 'image/png']],
            ['tag' => 'LINK', 'attrs' => ['REL' => 'Manifest', 'href' => '/site.webmanifest']],
            ['tag' => 'link', 'attrs' => ['rel' => 'alternate', 'type' => 'application/rss+xml', 'title' => 'RSS', 'href' => 'https://example.test/board/free/rss']],
            ['tag' => 'link', 'attrs' => ['rel' => 'canonical', 'href' => 'http://localhost/page']],
        ]);

        $this->assertCount(6, $out);
        $this->assertSame(['name' => 'theme-color', 'content' => '#112233', 'media' => '(prefers-color-scheme: dark)'], $out[0]['attrs']);
        $this->assertSame('meta', $out[1]['tag']);
        $this->assertSame(['rel' => 'manifest', 'href' => '/site.webmanifest'], $out[3]['attrs']);
        $this->assertSame('link', $out[3]['tag']);
        $this->assertSame('application/rss+xml', $out[4]['attrs']['type']);
    }

    /**
     * script·style·http-equiv·charset·rel=stylesheet·preload·javascript:/data:/프로토콜 상대 href·허용 밖 속성·
     * 문자열 아닌 값은 거부하고 경고 로그를 남긴다.
     *
     * @scenario case=rejected_tags
     *
     * @effects shell_head_tags_reject_scripts_styles_and_unsafe_values
     *
     * @return void 반환값 없음
     */
    public function test_rejects_unsafe_tags_and_values(): void
    {
        Log::spy();

        $out = ShellHeadTags::normalize([
            ['tag' => 'script', 'attrs' => ['src' => '/x.js']],
            ['tag' => 'style', 'attrs' => ['media' => 'all']],
            ['tag' => 'meta', 'attrs' => ['http-equiv' => 'refresh', 'content' => '0;url=/x']],
            ['tag' => 'meta', 'attrs' => ['charset' => 'utf-8']],
            ['tag' => 'meta', 'attrs' => ['name' => 'a', 'property' => 'b', 'content' => 'c']],
            ['tag' => 'meta', 'attrs' => ['name' => 'no-content']],
            ['tag' => 'link', 'attrs' => ['rel' => 'stylesheet', 'href' => '/a.css']],
            ['tag' => 'link', 'attrs' => ['rel' => 'preload', 'href' => '/a.js']],
            ['tag' => 'link', 'attrs' => ['rel' => 'icon', 'href' => 'javascript:alert(1)']],
            ['tag' => 'link', 'attrs' => ['rel' => 'icon', 'href' => 'data:image/png;base64,AAAA']],
            ['tag' => 'link', 'attrs' => ['rel' => 'icon', 'href' => '//evil.test/a.png']],
            ['tag' => 'link', 'attrs' => ['rel' => 'icon', 'href' => '/a.png', 'onload' => 'x()']],
            ['tag' => 'link', 'attrs' => ['rel' => 'icon', 'href' => ['/a.png']]],
            ['tag' => 'link', 'attrs' => ['rel' => 'icon', 'href' => '/a.png', 'crossorigin' => 'bogus']],
            'not-an-array',
            ['tag' => 'meta'],
        ]);

        $this->assertSame([], $out);
        Log::shouldHaveReceived('warning')->times(16);
    }

    /**
     * 같은 meta(name/property+media)·같은 link(rel+href+hreflang)는 첫 항목만 남긴다.
     *
     * @scenario case=dedupe
     *
     * @effects shell_head_tags_dedupe_first_wins
     *
     * @return void 반환값 없음
     */
    public function test_dedupes_first_wins(): void
    {
        $out = ShellHeadTags::normalize([
            ['tag' => 'meta', 'attrs' => ['name' => 'theme-color', 'content' => 'first']],
            ['tag' => 'meta', 'attrs' => ['name' => 'Theme-Color', 'content' => 'second']],
            ['tag' => 'meta', 'attrs' => ['name' => 'theme-color', 'content' => 'dark', 'media' => '(prefers-color-scheme: dark)']],
            ['tag' => 'link', 'attrs' => ['rel' => 'icon', 'href' => '/a.png']],
            ['tag' => 'link', 'attrs' => ['rel' => 'icon', 'href' => '/a.png', 'sizes' => '32x32']],
            ['tag' => 'link', 'attrs' => ['rel' => 'alternate', 'href' => '/x', 'hreflang' => 'en']],
            ['tag' => 'link', 'attrs' => ['rel' => 'alternate', 'href' => '/x', 'hreflang' => 'ja']],
        ]);

        $this->assertCount(5, $out);
        $this->assertSame('first', $out[0]['attrs']['content']);
        $this->assertSame('dark', $out[1]['attrs']['content']);
        $this->assertArrayNotHasKey('sizes', $out[2]['attrs']);
    }

    /**
     * 렌더는 속성 이름·값을 이스케이프하고 meta·link 외 항목은 내지 않는다.
     *
     * @scenario case=render_escape
     *
     * @effects shell_head_tags_render_escapes_values
     *
     * @return void 반환값 없음
     */
    public function test_render_escapes_values(): void
    {
        $html = ShellHeadTags::render(ShellHeadTags::normalize([
            ['tag' => 'meta', 'attrs' => ['name' => 'description', 'content' => '"><script>alert(1)</script>']],
            ['tag' => 'link', 'attrs' => ['rel' => 'alternate', 'href' => '/feed?a=1&b=2', 'title' => '<RSS>']],
        ]), '');

        $this->assertSame(
            '<meta name="description" content="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;">'."\n"
            .'<link rel="alternate" href="/feed?a=1&amp;b=2" title="&lt;RSS&gt;">'."\n",
            $html
        );
        $this->assertSame('', ShellHeadTags::render([['tag' => 'script', 'attrs' => ['src' => '/x.js']]]));
        $this->assertSame('', ShellHeadTags::render([]));
    }
}
