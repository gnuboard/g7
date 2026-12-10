import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

/**
 * 관리자 게시글 관리 목록 — 표 아래 범위 문구(「전체 N개 중 a-b개 표시」)
 *
 * 응답 쪽나눔의 `from`·`to` 는 **글 번호**(최신순이면 큰 번호 → 작은 번호)라, 그대로 찍으면 기본 정렬에서
 * 「전체 20개 중 20-6개 표시」 처럼 거꾸로 읽힌다. 범위 문구는 이 쪽이 목록의 몇 번째부터 몇 번째까지인지(자리)로 그린다.
 *
 * @scenario-manifest tests/scenarios/admin-board-posts-range-info.yaml
 */
describe('관리자 게시글 관리 목록 — 범위 문구', () => {
  const file = resolve(dirname(fileURLToPath(import.meta.url)), '../../../layouts/admin/admin_board_posts_index.json');
  const nodes: Array<Record<string, any>> = [];
  const walk = (node: unknown): void => {
    if (Array.isArray(node)) {
      node.forEach(walk);
    } else if (node && typeof node === 'object') {
      nodes.push(node as Record<string, any>);
      Object.values(node as Record<string, unknown>).forEach(walk);
    }
  };
  walk(JSON.parse(readFileSync(file, 'utf8')));

  const info = nodes.find((n) => n.id === 'pagination_info');
  const text = String(nodes.find((n) => typeof n.text === 'string' && n.text.startsWith('$t:sirsoft-board.admin.posts.pagination_info'))?.text ?? '');

  /**
   * 문구의 매개변수 식을 실제로 계산합니다.
   *
   * @param name 매개변수 이름
   * @param pagination 응답 쪽나눔
   * @returns 계산한 값
   */
  const param = (name: string, pagination: Record<string, unknown>): unknown => {
    const expr = new RegExp(`\\|${name}=\\{\\{(.+?)\\}\\}(?=\\||$)`).exec(text)?.[1];
    expect(expr, `${name} 식`).toBeTruthy();

    return new Function('posts', 'Math', `return (${expr});`)({ data: { pagination } }, Math);
  };

  // @scenario sort=desc
  // @effects admin_posts_range_info_shows_positions_in_order
  it('최신순(기본) 1쪽 — 글 번호(20·6)가 아니라 자리(1-15)를 보인다', () => {
    expect(info, '범위 문구 자리').toBeTruthy();

    const pagination = { total: 20, per_page: 15, current_page: 1, from: 20, to: 6 };
    expect([param('from', pagination), param('to', pagination)]).toEqual([1, 15]);
  });

  // @scenario sort=desc
  // @effects admin_posts_range_info_shows_positions_in_order
  it('마지막 쪽은 총 건수에서 멈추고, 0건이면 0-0 이다', () => {
    expect([param('from', { total: 20, per_page: 15, current_page: 2, from: 5, to: 1 }), param('to', { total: 20, per_page: 15, current_page: 2, from: 5, to: 1 })]).toEqual([16, 20]);
    expect([param('from', { total: 0, per_page: 15, current_page: 1, from: 0, to: 0 }), param('to', { total: 0, per_page: 15, current_page: 1, from: 0, to: 0 })]).toEqual([0, 0]);
  });

  // @scenario sort=asc
  // @effects admin_posts_range_info_shows_positions_in_order
  it('오래된순도 같은 자리 범위다', () => {
    const pagination = { total: 20, per_page: 15, current_page: 1, from: 1, to: 15 };
    expect([param('from', pagination), param('to', pagination)]).toEqual([1, 15]);
  });
  // @scenario sort=desc
  // @effects admin_posts_range_info_hides_without_rows
  it('행이 없는 쪽(끝을 넘긴 쪽·0건)에서는 범위 문구를 그리지 않는다 (「31-20」 을 찍지 않는다)', () => {
    const cond = String(info?.if ?? '');
    expect(cond, '범위 문구 자리에 조건이 있어야 한다').not.toBe('');

    const shown = (rows: unknown[]): unknown => new Function('posts', `return (${cond.replace(/^\{\{|\}\}$/g, '')});`)({ data: { data: rows, pagination: { total: 20, per_page: 15, current_page: 3 } } });
    expect(shown([])).toBe(false);
    expect(shown([{ id: 1 }])).toBe(true);
  });
});
