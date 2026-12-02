<?php

namespace Modules\Sirsoft\Board\Tests\Unit\Feed;

use Modules\Sirsoft\Board\Feed\BoardRssXmlRenderer;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * RSS XML 조립기 단위 시험
 *
 * 피드는 **기계가 읽는 문서**라, 사람이 보고 알아채는 어긋남이 아니라 파서가 거부하는 어긋남이
 * 문제가 된다. 그래서 이 시험은 「보기 좋은가」가 아니라 **파서가 받아들이는가**를 잰다 —
 * 조립 결과를 실제로 `simplexml` 로 파싱해 확인한다(문자열 비교만 하면 깨진 XML 도 초록이 된다).
 *
 * 고정하는 규칙
 * - 이스케이프는 단일 지점(`escape()`)이고 `<`·`&`·`"`·`'` 를 모두 처리한다
 * - CDATA 안의 `]]>` 는 규격대로 쪼개 이어 붙여 섹션이 중간에 닫히지 않는다
 * - 날짜는 RFC 822 이고 **GMT 로 옮긴 뒤** `GMT` 를 적는다(옮기지 않으면 틀린 시각이 나간다)
 * - `guid` 는 주소가 아닌 안정된 식별자이고 `isPermaLink="false"` 다
 * - 본문 설정이 꺼지면 `<description>` 을 **생략**한다(빈 요소를 두지 않는다)
 * - `<author>` 는 어느 경우에도 없다(규격이 메일 주소를 요구한다)
 */
class BoardRssXmlRendererTest extends ModuleTestCase
{
    /**
     * 조립기
     */
    private BoardRssXmlRenderer $renderer;

    /**
     * 시험 환경 — 조립기 하나.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->renderer = new BoardRssXmlRenderer;
    }

    /**
     * 채널 머리말 + 항목 + 꼬리말을 이어 하나의 문서로 만듭니다.
     *
     * @param  array<int, array<string, mixed>>  $entries  항목 목록
     * @param  array<string, mixed>  $metaOverrides  채널 메타 덮어쓰기
     * @return string RSS 문서
     */
    private function render(array $entries, array $metaOverrides = []): string
    {
        $meta = array_merge([
            'title' => '피드 제목',
            'link' => 'https://example.test/boards',
            'description' => '피드 설명',
            'language' => 'ko',
            'self_url' => 'https://example.test/modules/sirsoft-board/rss.xml',
            'last_build_at' => new \DateTimeImmutable('2026-12-01 10:25:36', new \DateTimeZone('Asia/Seoul')),
        ], $metaOverrides);

        $xml = $this->renderer->channelHeader($meta);

        foreach ($entries as $entry) {
            $xml .= $this->renderer->item($entry);
        }

        return $xml.$this->renderer->channelFooter();
    }

    /**
     * 기본 항목 하나를 만듭니다.
     *
     * @param  array<string, mixed>  $overrides  덮어쓰기
     * @return array<string, mixed> 항목
     */
    private function entry(array $overrides = []): array
    {
        return array_merge([
            'title' => '글 제목',
            'link' => 'https://example.test/board/sample/1',
            'guid' => $this->renderer->guidFor('sample', 1),
            'published_at' => new \DateTimeImmutable('2026-12-01 10:25:36', new \DateTimeZone('Asia/Seoul')),
            'description' => '<p>본문</p>',
        ], $overrides);
    }

    /**
     * 특수문자가 든 제목·본문을 넣어도 파서가 문서를 받아들이고 값이 원문으로 복원된다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_xml_is_parseable_with_special_characters
     *
     * @return void 반환값 없음
     */
    public function test_special_characters_survive_a_round_trip_through_the_parser(): void
    {
        $title = '특수문자 <b>&"\' 🎉 한글';

        $xml = $this->render([$this->entry(['title' => $title])]);
        $parsed = simplexml_load_string($xml);

        $this->assertNotFalse($parsed, '조립 결과가 올바른 XML 이어야 한다.');
        $this->assertSame($title, (string) $parsed->channel->item[0]->title, '제목이 원문 그대로 복원되어야 한다.');
    }

    /**
     * 본문에 `]]>` 가 있어도 CDATA 섹션이 중간에 닫히지 않는다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_xml_cdata_is_not_closed_by_body
     *
     * @return void 반환값 없음
     */
    public function test_cdata_section_is_not_closed_by_the_body(): void
    {
        $body = '<p>앞</p>]]><script>alert(1)</script><p>뒤</p>';

        $xml = $this->render([$this->entry(['description' => $body])]);
        $parsed = simplexml_load_string($xml);

        $this->assertNotFalse($parsed, '`]]>` 가 든 본문으로도 문서가 깨지지 않아야 한다.');
        $this->assertSame($body, (string) $parsed->channel->item[0]->description, '본문이 원문 그대로 복원되어야 한다.');
    }

    /**
     * 날짜는 RFC 822 이고, 한국 시각이 GMT 로 옮겨 적힌다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_xml_dates_are_rfc822_gmt
     *
     * @return void 반환값 없음
     */
    public function test_dates_are_rfc822_and_shifted_to_gmt(): void
    {
        $xml = $this->render([$this->entry()]);
        $parsed = simplexml_load_string($xml);

        // 2026-12-01 10:25:36 Asia/Seoul = 2026-12-01 01:25:36 GMT
        $this->assertSame('Tue, 01 Dec 2026 01:25:36 GMT', (string) $parsed->channel->item[0]->pubDate);
        $this->assertSame('Tue, 01 Dec 2026 01:25:36 GMT', (string) $parsed->channel->lastBuildDate);
    }

    /**
     * guid 는 주소가 아닌 안정된 식별자이고 `isPermaLink="false"` 다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_xml_guid_is_stable_identifier
     *
     * @return void 반환값 없음
     */
    public function test_guid_is_a_stable_identifier_not_a_permalink(): void
    {
        $xml = $this->render([$this->entry()]);
        $parsed = simplexml_load_string($xml);

        $guid = $parsed->channel->item[0]->guid;

        $this->assertSame('board-sample-post-1', (string) $guid);
        $this->assertSame('false', (string) $guid->attributes()['isPermaLink']);
    }

    /**
     * 본문이 없으면 `<description>` 요소 자체가 없다 (빈 요소를 두지 않는다).
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_xml_omits_empty_description
     *
     * @return void 반환값 없음
     */
    public function test_description_is_omitted_when_the_body_is_not_included(): void
    {
        $xml = $this->render([$this->entry(['description' => null])]);
        $parsed = simplexml_load_string($xml);

        $this->assertCount(0, $parsed->channel->item[0]->description, '본문을 끄면 요소를 생략해야 한다.');
    }

    /**
     * 작성 시각이 없는 항목은 `pubDate` 를 생략하고 문서는 그대로 유효하다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_xml_omits_empty_description
     *
     * @return void 반환값 없음
     */
    public function test_missing_published_at_omits_pub_date(): void
    {
        $xml = $this->render([$this->entry(['published_at' => null])], ['last_build_at' => null]);
        $parsed = simplexml_load_string($xml);

        $this->assertNotFalse($parsed);
        $this->assertCount(0, $parsed->channel->item[0]->pubDate);
        $this->assertCount(0, $parsed->channel->lastBuildDate);
    }

    /**
     * 어느 항목에도 `<author>` 가 없다 — 규격이 메일 주소를 요구하므로 싣지 않는다.
     *
     * @scenario feed=all, use_rss=on
     *
     * @effects rss_xml_never_emits_author
     *
     * @return void 반환값 없음
     */
    public function test_author_element_is_never_emitted(): void
    {
        $xml = $this->render([$this->entry(), $this->entry(['guid' => 'board-sample-post-2'])]);

        $this->assertStringNotContainsString('<author>', $xml, '작성자 메일 주소가 공개되지 않아야 한다.');
    }

    /**
     * 자기 주소(`atom:link rel="self"`)가 실린다 — 리더가 중복 구독을 피하는 근거다.
     *
     * @scenario feed=all, use_rss=on
     *
     * @effects rss_xml_emits_self_link
     *
     * @return void 반환값 없음
     */
    public function test_self_link_is_emitted_for_readers(): void
    {
        $xml = $this->render([$this->entry()]);

        $this->assertStringContainsString(
            '<atom:link rel="self" type="application/rss+xml" href="https://example.test/modules/sirsoft-board/rss.xml"/>',
            $xml
        );
    }
}
