/**
 * HtmlContent 회원 작성 본문 링크 rel (ugcLinks)
 *
 * 게시판 글·답글·리뷰처럼 회원이 쓴 본문의 링크는 검색엔진에 사이트가 보증하는 링크로 읽히면 안 되고(스팸 유입),
 * 작성자가 적은 rel(`opener` 등)이 새 창 보호를 풀어서도 안 된다. `ugcLinks` 를 켠 자리만 모든 링크의 rel 을 다시 정한다:
 * 다른 호스트의 http(s) 는 `noopener noreferrer nofollow ugc`, 같은 호스트·상대 주소는 작성자 rel 을 지우고
 * `target="_blank"` 면 `noopener noreferrer`. 꺼져 있으면(운영자 본문) 종전 동작 그대로다.
 *
 * 효과 요약(마커 아님, 평문): external_link_gets_ugc_rel, author_rel_overridden, internal_link_rel_removed,
 *          internal_blank_target_keeps_noopener, disabled_keeps_previous_behavior
 *
 * @vitest-environment jsdom
 */

import { render } from '@testing-library/react';
import { describe, it, expect } from 'vitest';
import { HtmlContent } from '../HtmlContent';

/** 본문을 그리고 링크의 [href, rel] 목록을 돌려준다 */
function linksOf(content: string, props: Record<string, unknown> = {}): Array<[string | null, string | null]> {
  const { container } = render(<HtmlContent content={content} {...props} />);
  return [...container.querySelectorAll('a')].map((a) => [a.getAttribute('href'), a.getAttribute('rel')]);
}

const UGC = 'noopener noreferrer nofollow ugc';

describe('[case:html-content-ugc-links] HtmlContent ugcLinks', () => {
  /**
   * @scenario ugc_links=true, link=external, mode=html, surface=browser
   * @effects external_link_gets_ugc_rel, author_rel_overridden
   */
  it('다른 호스트의 http(s) 링크는 작성자 rel 을 덮어 nofollow ugc 를 단다', () => {
    const links = linksOf(
      [
        '<a href="https://evil.example/a">a</a>',
        '<a href="http://evil.example/b" rel="opener">b</a>',
        '<a href="HTTPS://Evil.Example/c" target="_blank" rel="opener noreferrer">c</a>',
        '<a href="//evil.example/d">d</a>',
        '<a href="/\\evil.example/e">e</a>',
      ].join(''),
      { ugcLinks: true }
    );

    expect(links.map(([, rel]) => rel)).toEqual([UGC, UGC, UGC, UGC, UGC]);
  });

  /**
   * @scenario ugc_links=true, link=internal, mode=html, surface=browser
   * @effects internal_link_rel_removed, internal_blank_target_keeps_noopener
   */
  it('같은 호스트·상대 주소는 작성자 rel 을 지우고, 새 창이면 noopener noreferrer 만 단다', () => {
    const sameHost = `${window.location.protocol}//${window.location.host}`;
    const links = linksOf(
      [
        '<a href="/board/free/1" rel="opener">rel</a>',
        `<a href="${sameHost}/board/free/2" rel="nofollow">abs</a>`,
        '<a href="?page=2" rel="external">query</a>',
        '<a href="#comments" rel="opener">hash</a>',
        '<a href="/board/free/3" target="_blank" rel="opener">blank</a>',
        `<a href="${sameHost}/x" target="_BLANK">blank-abs</a>`,
        '<a href="mailto:a@example.com" rel="opener">mail</a>',
      ].join(''),
      { ugcLinks: true }
    );

    expect(links.map(([, rel]) => rel)).toEqual([null, null, null, null, 'noopener noreferrer', 'noopener noreferrer', null]);
  });

  /**
   * @scenario ugc_links=false, link=external, mode=html, surface=browser
   * @effects disabled_keeps_previous_behavior
   */
  it('꺼져 있으면 종전대로 rel 없는 외부 링크에만 noopener noreferrer 를 단다(작성자 rel·내부 링크는 그대로)', () => {
    const content = [
      '<a href="https://evil.example/a">a</a>',
      '<a href="https://evil.example/b" rel="opener">b</a>',
      '<a href="/board/free/1" rel="nofollow">c</a>',
      '<a href="//evil.example/d">d</a>',
    ].join('');

    const expected = ['noopener noreferrer', 'opener', 'nofollow', null];
    expect(linksOf(content).map(([, rel]) => rel)).toEqual(expected);
    expect(linksOf(content, { ugcLinks: false }).map(([, rel]) => rel)).toEqual(expected);
  });

  /**
   * @scenario ugc_links=true, link=external, mode=text, surface=browser
   * @effects disabled_keeps_previous_behavior
   */
  it('평문 모드(isHtml=false)는 링크를 만들지 않는다', () => {
    expect(linksOf('<a href="https://evil.example">x</a>', { ugcLinks: true, isHtml: false })).toEqual([]);
  });
});
