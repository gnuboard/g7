/**
 * @file board-list-extra-fields.test.ts
 * @description 게시판 목록 3유형이 「목록 표시」 항목과 「검색 대상」 항목을 보이는지, 항목 없는 게시판의 화면이 그대로인지
 *
 * @scenario-manifest tests/scenarios/board-post-fields-user.yaml
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';

import basic from '../../layouts/partials/board/types/basic/index.json';
import card from '../../layouts/partials/board/types/card/index.json';
import gallery from '../../layouts/partials/board/types/gallery/index.json';

type Node = Record<string, any>;

const engine = new DataBindingEngine();

/** 식({{ }})을 식 엔진으로 계산한다 */
function evaluate(expression: string, context: Record<string, unknown>): any {
  expect(expression.startsWith('{{') && expression.endsWith('}}')).toBe(true);
  return engine.evaluateExpression(expression.slice(2, -2).replace(/^raw:/, ''), context);
}

/** 객체 나무 전체(자식, 액션 포함)에서 조건에 맞는 노드를 모두 모은다 */
function findAll(node: any, predicate: (n: any) => boolean, out: any[] = []): any[] {
  if (node == null || typeof node !== 'object') return out;
  if (!Array.isArray(node) && predicate(node)) out.push(node);
  for (const value of Object.values(node)) findAll(value, predicate, out);
  return out;
}

/** id 로 노드 하나를 찾는다 */
const byId = (root: any, id: string): Node => findAll(root, (n) => n.id === id)[0];

const FIELDS = [{ key: 'event_date', label: '행사일', type: 'date' }, { key: 'region', label: '지역', type: 'choice' }];
const $t = (key: string) => key;

/** 목록 응답을 받은 화면의 문맥 */
const screen = (settings: Node) => ({ posts: { data: { board: { settings } } }, $t });

describe('게시판 목록 — 글 추가 항목', () => {
  const head = findAll(basic, (n) => n.id === 'board_list_field_head_{{listField.key}}')[0];
  const cell = findAll(basic, (n) => n.id === 'board_list_field_{{post.id}}_{{listField.key}}')[0];
  const grids = findAll(basic, (n) => typeof n.props?.style?.gridTemplateColumns === 'string');

  // @scenario case=list_columns
  // @effects no_list_fields_keeps_grid_classes, header_and_row_share_columns, list_columns_follow_field_count
  it('일반형 표는 항목 수만큼 열을 더하고, 항목이 없으면 격자를 인라인으로 주지 않는다', () => {
    expect(grids).toHaveLength(2);
    expect(grids[0].props.style.gridTemplateColumns).toBe(grids[1].props.style.gridTemplateColumns);
    const columns = (settings: Node) => evaluate(grids[0].props.style.gridTemplateColumns, screen(settings));
    expect(columns({})).toBeUndefined();
    expect(columns({ post_field_list: [] })).toBeUndefined();
    expect(columns({ post_field_list: FIELDS })).toBe('60px minmax(240px, 1fr) repeat(2, minmax(80px, 140px)) 160px 100px 70px');
    expect(columns({ post_field_list: FIELDS, show_view_count: false })).toBe('60px minmax(240px, 1fr) repeat(2, minmax(80px, 140px)) 160px 100px');
    // 종전 클래스는 그대로 남아 있다
    for (const grid of grids) expect(JSON.stringify(grid.props.className)).toContain('grid-cols-[60px_minmax(300px,1fr)_160px_100px_70px]');
  });

  // @scenario case=list_columns
  // @effects list_cell_finds_value_by_key, hidden_post_cell_empty
  it('칸은 헤더와 같은 순서로 그 글의 값을 키로 찾고, 값이 없는 글은 빈 칸이다', () => {
    const ctx = screen({ post_field_list: FIELDS });
    expect(evaluate(head.iteration.source, ctx)).toEqual(FIELDS);
    expect(cell.iteration.source).toBe(head.iteration.source);
    const value = (extra: unknown, key: string) => evaluate(cell.text, { post: { id: 1, extra_fields: extra }, listField: { key } });
    const extra = [{ key: 'region', label: '지역', display_value: '서울' }];
    expect([value(extra, 'event_date'), value(extra, 'region'), value([], 'region'), value(undefined, 'region')]).toEqual(['', '서울', '', '']);
    for (const node of [head, cell]) expect(node.props.className).toContain('truncate');
  });

  const layouts: Record<string, Node> = { basic, card, gallery } as any;
  for (const [type, layout] of Object.entries(layouts)) {
    // @scenario case=list_line
    // @effects compact_list_line_joins_fields, compact_list_line_hidden_without_values
    it(`${type} 형은 제목 아래 한 줄에 「이름 값」을 잇고, 값이 없으면 그리지 않는다`, () => {
      const line = byId(layout, 'board_row_fields_{{post.id}}');
      const post = { id: 1, extra_fields: [{ key: 'event_date', label: '행사일', display_value: '2026-12-25' }, { key: 'region', label: '지역', display_value: '서울' }] };
      expect([evaluate(line.if, { post }), evaluate(line.text, { post })]).toEqual([true, '행사일 2026-12-25 · 지역 서울']);
      expect([evaluate(line.if, { post: { extra_fields: [] } }), evaluate(line.if, { post: {} })]).toEqual([false, false]);
      expect(line.props.className).toContain('truncate');
    });

    // @scenario case=list_search
    // @effects search_targets_include_searchable_fields
    it(`${type} 형 검색 대상은 고정 4개 뒤에 「검색 대상」 항목을 덧붙인다`, () => {
      const select = byId(layout, 'board_search_field_select');
      const values = (settings: Node) => evaluate(select.props.options, screen(settings)).map((o: Node) => o.value);
      expect(values({})).toEqual(['title_content', 'title', 'content', 'author']);
      expect(values({ post_field_search: FIELDS })).toEqual(['title_content', 'title', 'content', 'author', 'field:event_date', 'field:region']);
      expect(evaluate(select.props.options, screen({ post_field_search: FIELDS })).at(-1).label).toBe('지역');
    });
  }
});
