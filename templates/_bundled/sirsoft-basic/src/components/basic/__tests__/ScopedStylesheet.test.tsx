/**
 * ScopedStylesheet 컴포넌트 테스트
 *
 * @description 기획전 본문 구역의 가둔 스타일 파일을 문서 머리에 링크 하나로 붙인다 — 주소가 있으면 `link[rel=stylesheet]` 1개,
 *   주소가 바뀌면 교체, 부품이 사라지면 제거, 다른 출처 주소는 붙이지 않음, 페이지 안 `<style>` 요소는 만들지 않음(CSP).
 *
 * @scenario-manifest templates/_bundled/sirsoft-basic/tests/scenarios/shop-exhibition.yaml
 */

import { render } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { ScopedStylesheet, SCOPED_STYLESHEET_ATTR } from '../ScopedStylesheet';

const links = () => Array.from(document.head.querySelectorAll<HTMLLinkElement>(`link[rel="stylesheet"][${SCOPED_STYLESHEET_ATTR}]`));
const styleCount = () => document.querySelectorAll('style').length;

describe('ScopedStylesheet', () => {
  let originalG7Core: any;
  let stylesBefore = 0;

  beforeEach(() => {
    originalG7Core = (window as any).G7Core;
    (window as any).G7Core = { ...originalG7Core, api: undefined };
    stylesBefore = styleCount();
  });

  afterEach(() => {
    (window as any).G7Core = originalG7Core;
    links().forEach((link) => link.remove());
  });

  // @scenario case=exhibition_stylesheet
  // @effects exhibition_stylesheet_link_lifecycle
  it('주소가 있으면 문서 머리에 stylesheet 링크 1개를 붙이고, 주소가 바뀌면 바꿔 끼우고, 사라지면 뗀다', () => {
    const first = '/api/modules/sirsoft-ecommerce/exhibitions/winter/style.css?v=3&locale=ko';
    const second = '/api/modules/sirsoft-ecommerce/exhibitions/winter/style.css?v=4&locale=ko';
    const { rerender, unmount, container } = render(<ScopedStylesheet href={first} />);
    expect(container.firstChild).toBeNull();
    expect(links()).toHaveLength(1);
    expect(links()[0].getAttribute('href')).toBe(first);

    rerender(<ScopedStylesheet href={second} />);
    expect(links()).toHaveLength(1);
    expect(links()[0].getAttribute('href')).toBe(second);

    unmount();
    expect(links()).toHaveLength(0);
  });

  // @scenario case=exhibition_stylesheet
  // @effects exhibition_stylesheet_link_lifecycle
  it('주소가 비면 아무것도 붙이지 않고, 다른 출처 주소는 붙이지 않는다', () => {
    const { rerender } = render(<ScopedStylesheet href={null} />);
    expect(links()).toHaveLength(0);
    rerender(<ScopedStylesheet href="" />);
    expect(links()).toHaveLength(0);
    rerender(<ScopedStylesheet href="https://evil.example.com/x.css" />);
    expect(links()).toHaveLength(0);
    rerender(<ScopedStylesheet href="//evil.example.com/x.css" />);
    expect(links()).toHaveLength(0);
  });

  // @scenario case=exhibition_stylesheet
  // @effects exhibition_stylesheet_no_style_element
  it('페이지에 <style> 요소를 만들지 않는다', () => {
    const { unmount } = render(<ScopedStylesheet href="/api/modules/sirsoft-ecommerce/exhibitions/a/style.css?v=1&locale=ko" />);
    expect(styleCount()).toBe(stylesBefore);
    unmount();
    expect(styleCount()).toBe(stylesBefore);
  });
});
