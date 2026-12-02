<?php

namespace Modules\Sirsoft\Board\Feed;

/**
 * 게시판 RSS 2.0 피드 XML 조립기
 *
 * 피드 1건은 최대 100개 항목이라 메모리가 유계다 — 사이트맵처럼 파일로 굽지 않고 그 자리에서
 * 문자열로 조립한다(게시판 글은 자주 바뀌어 파일 세트의 신선도 관리 비용이 이득보다 크다).
 *
 * **이스케이프는 단일 메서드다.** 사이트맵 렌더러와 같은 규율이다 — 값마다 손으로 치환하면 한
 * 자리를 빠뜨렸을 때 파서가 문서를 통째로 거부하거나, 더 나쁘게는 남의 마크업이 피드에 섞인다.
 *
 * `<author>` 는 쓰지 않는다 — RSS 2.0 의 `author` 는 **메일 주소**를 요구하는 규격이라 싣는
 * 순간 작성자 메일이 인증 없이 공개된다. 작성자 이름은 본문 쪽에도 넣지 않는다.
 */
class BoardRssXmlRenderer
{
    /**
     * 채널 머리말을 만듭니다.
     *
     * `lastBuildDate` 와 `pubDate` 는 RFC 822(RSS 규격) 형식이다 — ISO 8601 로 내면 표준 리더가
     * 날짜를 읽지 못해 항목 순서를 제 맘대로 잡는다.
     *
     * @param  array{title: string, link: string, description: string, language: string, self_url: ?string, last_build_at: ?\DateTimeInterface, generator?: string}  $meta  채널 메타
     * @return string 채널 머리말 XML
     */
    public function channelHeader(array $meta): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">'."\n";
        $xml .= '  <channel>'."\n";
        $xml .= '    <title>'.$this->escape($meta['title']).'</title>'."\n";
        $xml .= '    <link>'.$this->escape($meta['link']).'</link>'."\n";
        $xml .= '    <description>'.$this->escape($meta['description']).'</description>'."\n";
        $xml .= '    <language>'.$this->escape($meta['language']).'</language>'."\n";

        // 생성기 — 리더·검증기가 피드를 만든 소프트웨어를 식별한다(문제 보고 때 판 번호가 단서가 된다).
        $xml .= '    <generator>'.$this->escape($meta['generator'] ?? 'Gnuboard7').'</generator>'."
";

        if (($meta['last_build_at'] ?? null) !== null) {
            $xml .= '    <lastBuildDate>'.$this->escape($this->rfc822($meta['last_build_at'])).'</lastBuildDate>'."\n";
        }

        if (($meta['self_url'] ?? null) !== null) {
            // 리더가 「이 피드의 정식 주소」를 알 수 있게 한다(주소가 여럿일 때 중복 구독을 막는다)
            $xml .= '    <atom:link rel="self" type="application/rss+xml" href="'.$this->escape($meta['self_url']).'"/>'."\n";
        }

        return $xml;
    }

    /**
     * 항목 하나를 만듭니다.
     *
     * `guid` 는 `isPermaLink="false"` 로 둔다 — 주소가 바뀌어도(화면 주소 필터·하위 폴더 설치)
     * 리더가 같은 글을 새 글로 다시 올리지 않게 하려면 주소가 아닌 안정된 식별자여야 한다.
     *
     * 본문은 설정이 켜졌을 때만 싣는다. 끄면 `<description>` 을 **생략**한다 — 빈 요소를 두면
     * 리더가 「본문이 빈 글」로 보여 제목만 있는 피드와 구별되지 않는다.
     *
     * @param  array{title: string, link: string, guid: string, published_at: ?\DateTimeInterface, description: ?string}  $entry  항목
     * @return string 항목 XML
     */
    public function item(array $entry): string
    {
        $xml = '    <item>'."\n";
        $xml .= '      <title>'.$this->escape($entry['title']).'</title>'."\n";
        $xml .= '      <link>'.$this->escape($entry['link']).'</link>'."\n";
        $xml .= '      <guid isPermaLink="false">'.$this->escape($entry['guid']).'</guid>'."\n";

        if (($entry['published_at'] ?? null) !== null) {
            $xml .= '      <pubDate>'.$this->escape($this->rfc822($entry['published_at'])).'</pubDate>'."\n";
        }

        $description = $entry['description'] ?? null;

        if ($description !== null && $description !== '') {
            $xml .= '      <description><![CDATA['.$this->cdataSafe($description).']]></description>'."\n";
        }

        return $xml.'    </item>'."\n";
    }

    /**
     * 채널 꼬리말을 만듭니다.
     *
     * @return string 채널 꼬리말 XML
     */
    public function channelFooter(): string
    {
        return '  </channel>'."\n".'</rss>'."\n";
    }

    /**
     * 항목 식별자(guid)를 만듭니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  글 ID
     * @return string guid
     */
    public function guidFor(string $slug, int $postId): string
    {
        return "board-{$slug}-post-{$postId}";
    }

    /**
     * XML 특수문자를 이스케이프합니다 — **이 피드의 유일한 이스케이프 지점**.
     *
     * @param  string  $value  원본 값
     * @return string 이스케이프된 값
     */
    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1, 'UTF-8');
    }

    /**
     * CDATA 안에서 안전한 문자열로 바꿉니다.
     *
     * CDATA 는 `]]>` 하나로 끝나므로 본문에 그 세 글자가 있으면 그 지점에서 섹션이 닫히고 나머지
     * 본문이 마크업으로 해석된다 — 규격이 정한 방법대로 섹션을 쪼개 이어 붙인다.
     *
     * @param  string  $value  원본 본문
     * @return string CDATA 안전 본문
     */
    private function cdataSafe(string $value): string
    {
        return str_replace(']]>', ']]]]><![CDATA[>', $value);
    }

    /**
     * RFC 822 날짜 문자열로 바꿉니다 (RSS 규격의 날짜 형식).
     *
     * @param  \DateTimeInterface  $value  시각
     * @return string RFC 822 문자열
     */
    private function rfc822(\DateTimeInterface $value): string
    {
        // GMT 로 옮긴 뒤 `GMT` 리터럴을 쓴다 — `RFC7231` 상수의 형식 문자열은 시간대를 바꾸지 않고
        // 글자만 `GMT` 로 박으므로, 옮기지 않으면 한국 시각에 GMT 라고 적힌 틀린 날짜가 나간다.
        // 원본을 건드리지 않도록 불변 사본으로 옮긴다.
        // audit:allow datetime-display-user-timezone reason: RSS 규격이 정한 기계 판독용 날짜 형식 — 리더가 자기 시간대로 바꿔 보인다
        return \DateTimeImmutable::createFromInterface($value)
            ->setTimezone(new \DateTimeZone('GMT'))
            ->format('D, d M Y H:i:s \G\M\T');
    }
}
