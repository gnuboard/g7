/**
 * @file admin-board-posts-post-fields.test.ts
 * @description 관리자 글 작성·상세·목록이 글 추가 항목을 그리고 보내는지
 *
 * @scenario-manifest tests/scenarios/admin-board-form-post-fields.yaml
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import { stripRawPrefix } from '@core/template-engine/rawMarkers';

import postForm from '../../../layouts/admin/admin_board_post_form.json';
import formFields from '../../../layouts/admin/partials/admin_board_post_form/_form_fields.json';
import postCard from '../../../layouts/admin/partials/admin_board_post_detail/_post_card_content.json';
import postsIndex from '../../../layouts/admin/admin_board_posts_index.json';

type Node = Record<string, any>;

const engine = new DataBindingEngine();

/** 식({{ }})을 식 엔진으로 계산한다 */
function evaluate(expression: string, context: Record<string, unknown>): any {
    expect(expression.startsWith('{{') && expression.endsWith('}}')).toBe(true);

    return engine.evaluateExpression(stripRawPrefix(expression.slice(2, -2)), context);
}

/** 객체 나무 전체(자식, 액션 포함)에서 조건에 맞는 노드를 모두 모은다 */
function findAll(node: any, predicate: (n: any) => boolean, out: any[] = []): any[] {
    if (node == null || typeof node !== 'object') return out;
    if (!Array.isArray(node) && predicate(node)) out.push(node);
    for (const value of Object.values(node)) findAll(value, predicate, out);

    return out;
}

const byId = (root: any, id: string): Node => findAll(root, (n) => n.id === id)[0];
const $t = (key: string, params?: Record<string, unknown>) => (params ? `${key}:${JSON.stringify(params)}` : key);

const FIELDS = [
    { key: 'event_date', name: 'post_fields.event_date', type: 'date', label: '행사일', required: true },
    { key: 'agree', name: 'post_fields.agree', type: 'boolean', label: '사전 신청', required: false, default: true },
];

describe('관리자 글 작성·수정 폼', () => {
    const host = byId(formFields, 'admin_post_fields');
    const row = byId(formFields, 'admin_post_field_{{field.key}}');
    const input = findAll(host, (n) => n.name === 'MemberFieldInput')[0];
    const ctx = (fields: Node[] | undefined, form: Node = {}, route: Node = {}) => ({ form_meta: { data: { board: { post_fields: fields } } }, _local: { form, tempKey: 'tk' }, route });

    // @scenario case=admin_post_form
    // @effects admin_form_draws_fields_above_editor, admin_form_label_always_shown, admin_form_error_under_field
    it('항목을 편집기 위에 그리고, 이름은 유형과 무관하게 늘 보이며, 오류는 칸 아래에 나온다', () => {
        expect([!!evaluate(host.if, ctx(undefined)), !!evaluate(host.if, ctx([])), !!evaluate(host.if, ctx(FIELDS))]).toEqual([false, false, true]);
        const order = JSON.stringify(formFields);
        expect(order.indexOf('"html_editor"')).toBeGreaterThan(order.indexOf('"admin_post_fields"'));
        expect(order.indexOf('"admin_post_fields"')).toBeGreaterThan(order.indexOf('"title_section"'));
        const label = findAll(row, (n) => n.name === 'Label')[0];
        expect(label.if, '관리자 스위치는 항목 이름을 곁에 그리지 않는다').toBeUndefined();
        expect(input.props.name).toBe('{{field.name}}');
        const line = byId(formFields, 'admin_post_field_error_{{field.key}}');
        const failed = { field: FIELDS[0], _local: { errors: { 'post_fields.event_date': ['행사일 필드는 필수입니다.'] } } };
        expect([evaluate(line.if, failed), evaluate(line.text, failed), evaluate(input.props.error, failed)]).toEqual([true, '행사일 필드는 필수입니다.', '행사일 필드는 필수입니다.']);
        expect(evaluate(line.if, { field: FIELDS[1], _local: { errors: '저장 실패' } })).toBe(false);
    });

    // @scenario case=admin_post_form
    // @effects admin_form_filled_with_stored_values, admin_both_save_buttons_send_fields
    it('수정은 저장값으로 채우고, 위아래 두 저장 단추가 같은 본문을 보낸다', () => {
        const source = (postForm as Node).data_sources.find((d: Node) => d.id === 'form_data');
        expect(evaluate(source.initLocal.form, { data: { title: 'a', post_field_values: { event_date: '2026-12-25' } } }).post_fields).toEqual({ event_date: '2026-12-25' });
        expect(evaluate(source.initLocal.form, { data: { title: 'a' } }).post_fields).toEqual({});
        const bodies = findAll(postForm, (n) => n.handler === 'apiCall' && typeof n.params?.body === 'string').map((n) => n.params.body);
        expect(bodies).toHaveLength(2);
        expect(bodies[0]).toBe(bodies[1]);
        const sent = (c: Node) => JSON.parse(JSON.stringify(evaluate(bodies[0], c)));
        expect(sent(ctx(FIELDS, { title: 'a', post_fields: { event_date: '2026-12-25' } })).post_fields).toEqual({ event_date: '2026-12-25', agree: true });
        expect(sent(ctx(FIELDS, { title: 'a', post_fields: {} }, { id: '5' })).post_fields).toEqual({ event_date: null, agree: null });
        expect('post_fields' in sent(ctx([], { title: 'a', post_fields: {} }))).toBe(false);
    });
});

describe('관리자 글 상세와 목록', () => {
    // @scenario case=admin_post_detail
    // @effects admin_detail_table_above_body
    it('상세는 값이 있을 때만 본문 위에 이름과 값의 표를 글자로 그린다', () => {
        const table = byId(postCard, 'admin_post_extra_fields');
        expect([!!evaluate(table.if, { post: { data: {} } }), !!evaluate(table.if, { post: { data: { extra_fields: [{ key: 'a' }] } } })]).toEqual([false, true]);
        const order = JSON.stringify(postCard);
        expect(order.indexOf('"normal_content"')).toBeGreaterThan(order.indexOf('"admin_post_extra_fields"'));
        // 값은 작성자가 쓴 글자다 — 번역하지 않고(raw:) HTML 로도 그리지 않는다
        const values = findAll(table, (n) => typeof n.text === 'string' && n.text.includes('extraField.display_value'));
        expect(values.map((n) => [n.name, n.text])).toEqual([['A', '{{raw:extraField.display_value}}'], ['Span', '{{raw:extraField.display_value}}']]);
        expect(findAll(table, (n) => n.name === 'HtmlContent')).toEqual([]);
        expect(findAll(table, (n) => n.name === 'A')[0].props.rel).toBe('noopener noreferrer nofollow ugc');
    });

    // @scenario case=admin_posts_list
    // @effects admin_list_search_and_sort_options, admin_list_line_under_title
    it('목록은 검색 대상과 정렬에 항목을 더하고, 값은 제목 아래 한 줄로 보인다', () => {
        const ctx = (settings: Node) => ({ posts: { data: { board: { settings } } }, $t });
        const search = byId(postsIndex, 'search_field_select');
        const sort = findAll(postsIndex, (n) => n.props?.name === 'sort_by')[0];
        const fields = [{ key: 'event_date', label: '행사일' }];
        expect(evaluate(search.props.options, ctx({})).map((o: Node) => o.value)).toEqual(['all', 'title_content', 'title', 'content', 'author']);
        expect(evaluate(search.props.options, ctx({ post_field_search: fields })).at(-1)).toEqual({ value: 'field:event_date', label: '행사일' });
        expect(evaluate(sort.props.options, ctx({}))).toHaveLength(4);
        expect(evaluate(sort.props.options, ctx({ post_field_sort: fields })).slice(-2).map((o: Node) => o.value)).toEqual(['field:event_date_asc', 'field:event_date_desc']);
        // 값은 마지막 밑줄에서만 나뉜다 — 항목 키에 밑줄이 있어도 기준과 방향이 맞다
        const query = findAll(sort, (n) => n.params?.query?.sort_by)[0].params.query;
        const e = { $event: { target: { value: 'field:event_date_desc' } } };
        expect([evaluate(query.sort_by, e), evaluate(query.sort_order, e)]).toEqual(['field:event_date', 'desc']);

        const line = byId(postsIndex, 'row_extra_fields');
        const row = { extra_fields: [{ key: 'a', label: '행사일', display_value: '2026-12-25' }, { key: 'b', label: '지역', display_value: '서울' }] };
        expect([evaluate(line.if, { row }), evaluate(line.text, { row }), evaluate(line.if, { row: {} })]).toEqual([true, '행사일 2026-12-25 · 지역 서울', false]);
    });
});
