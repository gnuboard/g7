/**
 * @file html-content-props-passthrough.test.ts
 * @description 본문 표시 확장(html_content replace)이 확장점이 넘긴 표시 옵션을 빠짐없이 HtmlContent 에 넘기는지
 *
 * 브라우저 실측(2026-11-29): 게시판 글 보기의 본문 확장점이 `ugcLinks: true`(회원 작성 링크 rel 정리)를 넘겼는데 이 플러그인의
 * 대체 HtmlContent 가 그 키를 받지 않아, 플러그인을 쓰는 사이트에서만 본문 링크의 작성자 `rel="opener"` 가 그대로 남았다.
 * 식은 실제 앱과 같은 식 엔진으로 계산한다.
 *
 * @scenario-manifest tests/scenarios/html-content-props-passthrough.yaml
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';

import htmlContent from '../../../extensions/html-content.json';

const engine = new DataBindingEngine();

/**
 * 객체 나무에서 이름이 HtmlContent 인 첫 노드를 찾는다
 *
 * @param node 시작 노드
 * @returns HtmlContent 노드
 */
function findHtmlContent(node: any): any {
  if (node == null || typeof node !== 'object') return undefined;
  if (!Array.isArray(node) && node.name === 'HtmlContent') return node;
  for (const value of Object.values(node)) {
    const found = findHtmlContent(value);
    if (found) return found;
  }
  return undefined;
}

/**
 * prop 값(식이면 계산)을 확장점 props 문맥에서 풀어 낸다
 *
 * @param value prop 값
 * @param extensionPointProps 확장점이 넘긴 props
 * @returns 계산된 값
 */
function resolve(value: unknown, extensionPointProps: Record<string, unknown>): unknown {
  if (typeof value !== 'string' || !value.startsWith('{{') || !value.endsWith('}}')) return value;
  return engine.evaluateExpression(value.slice(2, -2), { extensionPointProps });
}

const node = findHtmlContent(htmlContent);

describe('[case:html-content-ugc-passthrough] 본문 표시 확장의 옵션 전달', () => {
  /**
   * @scenario ugc_links=true
   * @effects ugc_links_passed_through
   */
  it('확장점이 ugcLinks=true 를 넘기면 HtmlContent 도 true 를 받는다', () => {
    expect(resolve(node.props.ugcLinks, { content: '<p>a</p>', isHtml: true, ugcLinks: true })).toBe(true);
  });

  /**
   * @scenario ugc_links=false
   * @effects ugc_links_defaults_off
   */
  it('확장점이 ugcLinks 를 넘기지 않으면(운영자 본문 등) 꺼진 채다', () => {
    expect(resolve(node.props.ugcLinks, { content: '<p>a</p>', isHtml: true })).toBe(false);
  });

  /**
   * @scenario ugc_links=true
   * @effects other_display_options_passed_through
   */
  it('정화 설정·이미지 크기·본문도 그대로 넘긴다(종전 전달 유지)', () => {
    const ep = { content: '<p>본문</p>', isHtml: false, className: 'prose', purifyConfig: { FORBID_TAGS: ['img'] }, imageSizes: '100vw', ugcLinks: true };

    expect(resolve(node.props.content, ep)).toBe('<p>본문</p>');
    expect(resolve(node.props.isHtml, ep)).toBe(false);
    expect(resolve(node.props.purifyConfig, ep)).toEqual({ FORBID_TAGS: ['img'] });
    expect(resolve(node.props.imageSizes, ep)).toBe('100vw');
  });
});
