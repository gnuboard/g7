/**
 * @file admin-analytics-realtime-bar-empty-pages.test.ts
 * @description 방문자 통계 개요의 실시간 한 줄 — 보고 있는 페이지를 아는 접속자가 있을 때만 페이지 칸을 그린다
 */

import { describe, it, expect } from 'vitest';
import bar from '../../layouts/partials/admin_analytics/_partial_realtime_bar.json';

/** data_ref 가 같은 노드의 표시 조건을 찾습니다. */
function conditionOf(node: any, needle: string): string | undefined {
  if (!node || typeof node !== 'object') return undefined;
  if (typeof node.text === 'string' && node.text.includes(needle)) return node.if;
  for (const child of Object.values(node)) {
    const hit = conditionOf(child, needle);
    if (hit !== undefined) return hit;
  }
  return undefined;
}

describe('방문자 통계 개요 — 실시간 한 줄의 페이지 칸', () => {
  /**
   * @scenario visitors=none, visitors=without_page, visitors=with_page
   * @effects realtime_pages_hidden_without_page
   */
  it('접속자가 있어도 페이지 값이 없으면 빈 칸을 그리지 않는다', () => {
    const expression = conditionOf(bar, 'Object.entries')?.replace(/^\{\{|\}\}$/g, '');
    expect(expression).toBeTruthy();
    const visible = new Function('analytics_realtime', `return ${expression};`);

    expect(visible({ data: { visitors: [] } })).toBe(false);
    expect(visible({ data: { visitors: [{ page: null }] } })).toBe(false);
    expect(visible({ data: { visitors: [{ page: null }, { page: '/' }] } })).toBe(true);
  });
});
