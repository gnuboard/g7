/**
 * @file board-post-extra-fields-show.test.ts
 * @description 글 보기가 글 추가 항목을 본문 위 표로 그리고, 값을 글자로만 보이는지
 *
 * @scenario-manifest tests/scenarios/board-post-fields-user.yaml
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';

import showLayout from '../../layouts/partials/board/types/basic/show.json';
import tablePartial from '../../layouts/partials/board/show/_post_extra_fields.json';

type Node = Record<string, any>;

const engine = new DataBindingEngine();

/** 식({{ }})을 식 엔진으로 계산한다 */
function evaluate(expression: string, context: Record<string, unknown>): any {
  expect(expression.startsWith('{{') && expression.endsWith('}}')).toBe(true);
  return engine.evaluateExpression(expression.slice(2, -2), context);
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

const item = (over: Node = {}) => ({ key: 'memo', label: '안내', type: 'text', value: 'a', display_value: 'a', ...over });
const row = byId(tablePartial, 'post_extra_field_{{extraField.key}}');
const link = findAll(row, (n) => n.name === 'A')[0];
const text = findAll(row, (n) => n.name === 'Span' && n.text === '{{raw:extraField.display_value}}')[0];
const files = findAll(row, (n) => n.iteration?.item_var === 'file')[0];
const filesBox = findAll(row, (n) => n.name === 'Div' && Array.isArray(n.children) && n.children.includes(files))[0];
const cell = findAll(row, (n) => n.name === 'Td')[0];

describe('글 보기 — 글 추가 항목 표', () => {
  // @scenario case=show_table
  // @effects table_hidden_without_values, table_above_body
  it('값이 없으면(항목 없음, 볼 수 없는 글) 표를 그리지 않고, 있으면 본문 바로 위에 그린다', () => {
    const shown = (post: unknown) => evaluate((tablePartial as Node).if, { post });
    expect([shown(undefined), shown({ data: {} }), shown({ data: { extra_fields: [] } }), shown({ data: { extra_fields: [item()] } })]).toEqual([false, false, false, true]);
    const order = JSON.stringify(showLayout);
    const table = order.indexOf('partials/board/show/_post_extra_fields');
    expect(table).toBeGreaterThan(-1);
    expect(order.indexOf('"ext_html_content_body"')).toBeGreaterThan(table);
    expect(order.split('_post_extra_fields')).toHaveLength(2);
  });

  // @scenario case=show_table
  // @effects values_rendered_as_text, url_opens_new_tab, textarea_keeps_line_breaks
  it('값은 글자로만 그리고, 주소 유형만 새 창 링크이며, 여러 줄 글은 줄바꿈을 살린다', () => {
    expect(findAll(tablePartial, (n) => n.name === 'HtmlContent')).toEqual([]);
    const branch = (type: string) => ({ link: evaluate(link.if, { extraField: item({ type }) }), text: evaluate(text.if, { extraField: item({ type }) }) });
    expect(branch('url')).toEqual({ link: true, text: false });
    for (const type of ['text', 'email', 'textarea', 'date', 'choice']) expect(branch(type)).toEqual({ link: false, text: true });
    expect(link.props).toMatchObject({ target: '_blank', rel: 'noopener noreferrer nofollow ugc' });
    // 작성자가 쓴 값이라 번역하지 않는다(raw:)
    expect([link.text, text.text]).toEqual(['{{raw:extraField.display_value}}', '{{raw:extraField.display_value}}']);
    expect(String(engine.resolveBindings(cell.props.className, { extraField: item({ type: 'textarea' }) } as any))).toContain('whitespace-pre-line');
    expect(String(engine.resolveBindings(cell.props.className, { extraField: item() } as any))).not.toContain('whitespace-pre-line');
    expect(cell.props.className).toContain('wrap-anywhere');
  });

  // @scenario case=show_table
  // @effects files_are_download_buttons
  it('파일과 이미지는 이름 글자 대신 내려받기 단추로 그리고, 이미지에만 작은 그림을 붙인다', () => {
    const shown = (type: string) => [evaluate(filesBox.if, { extraField: item({ type }) }), evaluate(text.if, { extraField: item({ type }) })];
    expect([shown('file'), shown('image'), shown('text')]).toEqual([[true, false], [true, false], [false, true]]);

    const value = [{ id: 1, original_filename: 'a.pdf' }];
    expect(evaluate(files.iteration.source, { extraField: item({ type: 'file', value }) })).toEqual(value);
    const image = findAll(files, (n) => n.name === 'Img')[0];
    expect([evaluate(image.if, { file: { is_image: true } }), evaluate(image.if, { file: { is_image: false } })]).toEqual([true, false]);

    const download = findAll(files, (n) => n.handler === 'downloadAttachment')[0];
    expect(evaluate(download.if, { post: { data: { abilities: { can_download: true } } } })).toBe(true);
    expect(evaluate(download.if, { post: { data: { abilities: { can_download: false } } } })).toBe(false);
  });

  // @scenario case=show_table
  // @effects table_rows_have_header_cells
  it('행마다 항목 이름이 행 제목(th scope=row)이고 표에 이름이 있다', () => {
    const header = findAll(row, (n) => n.name === 'Th')[0];
    expect([header.props.scope, header.text ?? header.children?.[0]?.text]).toEqual(['row', '{{extraField.label}}']);
    expect(findAll(tablePartial, (n) => n.name === 'Table')[0].props['aria-label']).toBe('$t:board.post_fields.group_label');
  });
});
