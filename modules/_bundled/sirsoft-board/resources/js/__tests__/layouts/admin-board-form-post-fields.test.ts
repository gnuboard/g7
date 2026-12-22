/**
 * @file admin-board-form-post-fields.test.ts
 * @description 게시판 수정 화면 「추가 항목」 구역 — 글 추가 항목 표, 추가·수정 창, 삭제 확인 창, 기본 정렬
 *
 * 실제 조각 JSON 의 식을 실제 식 엔진으로 계산한다. 조작이 조용히 깨지는 자리를 잠근다:
 * - 스위치는 누르는 즉시 그 칸 하나와 정의 버전만 보낸다. 유형이 지원하지 않는 칸, 사용을 끈 항목의 필수, 세 개가 찬 목록 표시는 잠긴다
 * - 순서는 표(끌어 놓기)와 카드(끌어 놓기, 위아래 단추)가 같은 주소로 보낸다
 * - 추가 창에서 유형을 바꾸면 유형별 제한만 비우고, 지운 선택지는 저장할 때 빠진다
 * - 다른 관리자가 먼저 바꾸면(409) 알리고 표를 다시 받는다
 *
 * @scenario-manifest tests/scenarios/admin-board-form-post-fields.yaml
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import { actionsOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

import boardForm from '../../../layouts/admin/admin_board_form.json';
import tab from '../../../layouts/admin/partials/admin_board_form/_tab_post_fields.json';
import formModal from '../../../layouts/admin/partials/admin_board_form/_post_field_form_modal.json';
import deleteModal from '../../../layouts/admin/partials/admin_board_form/_post_field_delete_modal.json';
import tabList from '../../../layouts/admin/partials/admin_board_form/_tab_list.json';
import koForm from '../../../lang/partial/ko/admin/form.json';
import enForm from '../../../lang/partial/en/admin/form.json';

type Node = Record<string, any>;

const engine = new DataBindingEngine();

/** 식({{ }})을 식 엔진으로 계산한다 */
function evaluate(expression: string, context: Record<string, unknown>): any {
    expect(expression.startsWith('{{') && expression.endsWith('}}')).toBe(true);

    return engine.evaluateExpression(expression.slice(2, -2), context);
}

/** 객체 나무 전체(자식, 반응형, 액션 포함)에서 조건에 맞는 노드를 모두 모은다 */
function findAll(node: any, predicate: (n: any) => boolean, out: any[] = []): any[] {
    if (node == null || typeof node !== 'object') return out;
    if (!Array.isArray(node) && predicate(node)) out.push(node);
    for (const value of Object.values(node)) findAll(value, predicate, out);

    return out;
}

const byId = (root: any, id: string): Node => findAll(root, (n) => n.id === id)[0];
const byTestId = (root: any, id: string): Node => findAll(root, (n) => n.props?.['data-testid'] === id)[0];
const byTestIdPart = (root: any, part: string): Node => findAll(root, (n) => String(n.props?.['data-testid'] ?? '').includes(part))[0];
const $t = (key: string) => key;

const SET = 'sirsoft-board.post_fields.7';
const field = (over: Node = {}) => ({ id: 11, key: 'fee', label: '참가비', type: 'number', enabled: true, required: false, admin_list_column: false, admin_searchable: false, supports: { list_column: true, search: true }, ...over });
const computed = (boardForm as Node).computed as Record<string, string>;
const defs = (fields: Node[], canUpdate = true) => ({ data: { fields, fields_version: 'v1', abilities: { can_update: canUpdate } } });

describe('「추가 항목」 구역', () => {
    // @scenario case=tab
    // @effects tab_after_post_settings, both_sections_in_order
    it('게시글 설정 다음 탭이고, 글 추가 항목 아래에 비회원 작성자 항목이 있다', () => {
        const ids = findAll(boardForm, (n) => Array.isArray(n.tabs))[0].tabs.map((t: Node) => t.id);
        expect(ids.indexOf('section_post_fields_card')).toBe(ids.indexOf('section_post_card') + 1);
        const text = JSON.stringify(tab);
        expect(text.indexOf('"post_fields_card"')).toBeGreaterThan(-1);
        expect(text.indexOf('"guest_author_fields_field"')).toBeGreaterThan(text.indexOf('"post_fields_card"'));
    });

    // @scenario case=new_board
    // @effects new_board_shows_save_first, copy_shows_copied_count
    it('새 게시판에는 표 대신 안내를 두고, 복사로 만들 때는 함께 복사될 항목 수를 알린다', () => {
        const box = byId(tab, 'post_fields_requires_save');
        const manage = byId(tab, 'post_fields_manage');
        const add = byId(tab, 'post_field_add_button');
        expect([box, manage, add].map((n) => !!evaluate(n.if, { route: {} }))).toEqual([true, false, false]);
        expect([box, manage, add].map((n) => !!evaluate(n.if, { route: { slug: 'free' } }))).toEqual([false, true, true]);
        const text = byId(tab, 'post_fields_requires_save_text').text;
        expect(evaluate(text, { _local: { form: {} }, $t })).toContain('requires_save');
        expect(evaluate(text, { _local: { form: { post_field_copy_count: 3 } }, $t })).toContain('copy_notice');
        expect(text).toContain('count: Number(_local.form?.post_field_copy_count');
    });

    // @scenario case=new_board
    // @effects copy_shows_copied_count
    it('「설정과 글 데이터」로 복사할 때는 입력된 값도 함께 복사된다고 알린다 — 「설정만」 안내(값은 복사 안 됨)를 쓰지 않는다', () => {
        const text = byId(tab, 'post_fields_requires_save_text').text;
        const withPosts = evaluate(text, { _local: { form: { post_field_copy_count: 3, copy_mode: 'with_posts' } }, $t });
        expect(withPosts).toContain('copy_notice_with_posts');
        const settings = evaluate(text, { _local: { form: { post_field_copy_count: 3, copy_mode: 'settings' } }, $t });
        expect(settings).toContain('copy_notice');
        expect(settings).not.toContain('copy_notice_with_posts');
    });

    // @scenario case=data_source
    // @effects defs_fetched_for_this_board_set, removed_sort_field_resets_form_order
    it('표는 이 게시판의 집합에서 받고, 기본 정렬이던 항목이 사라지면 폼의 정렬 값도 되돌린다', () => {
        const source = (boardForm as Node).data_sources.find((d: Node) => d.id === 'post_field_defs');
        expect(source.endpoint).toBe('/api/admin/field-sets/{{_local.postFieldSet}}/fields');
        expect(source.auto_fetch).toBe(false);
        // 데이터소스 성공 처리에는 컴포넌트 문맥이 없어 조건의 `_local` 이 비어 보인다 — 받은 항목만 알리고 판정은 화면 안의 표가 한다
        expect(findAll(source.onSuccess, (n) => typeof n.if === 'string')).toEqual([]);
        const emit = findAll(source.onSuccess, (n) => n.handler === 'emitEvent')[0];
        expect(emit.params.event).toBe('sirsoft-board:post-fields-loaded');
        expect(evaluate(emit.params.data.fields, { response: { data: { data: { fields: [1] } } } })).toEqual([1]);
        const listener = findAll(tab, (n) => n.event === 'sirsoft-board:post-fields-loaded')[0];
        const reset = findAll(listener, (n) => n.handler === 'setState')[0] ?? listener;
        const cond = (order_field_key: string, fields: Node[], order_by = 'field') => !!evaluate(reset.if, { _local: { form: { order_by, order_field_key } }, _eventData: { fields } });
        expect(cond('fee', [field()])).toBe(false);
        expect(cond('fee', [field({ enabled: false })])).toBe(true);
        expect(cond('fee', [])).toBe(true);
        expect(cond('fee', [], 'title')).toBe(false);
        expect(reset.params['form.order_by']).toBe('created_at');
    });
});

describe('글 추가 항목 표', () => {
    const toggles = findAll(tab, (n) => n.name === 'Toggle' && String(n.id ?? '').startsWith('post-field-'));
    const ctx = (row: Node, p: string, s: string | null, over: Node = {}) => ({
        row,
        cell: { p, s },
        _computed: { postFieldsReadOnly: false, postFieldsListFull: false, postFieldsVersion: 'v1', ...(over._computed ?? {}) },
        _global: over._global ?? {},
        _local: { postFieldSet: SET },
    });

    // @scenario case=switches
    // @effects switch_saves_one_cell_with_version, switch_locked_when_unsupported, required_locked_when_disabled, list_column_locked_when_full, switch_locked_while_saving
    it('스위치는 그 칸과 정의 버전만 보내고, 켤 수 없는 칸은 잠긴다 (표와 카드가 같은 식)', () => {
        expect(toggles).toHaveLength(2);
        expect(toggles[0].props.disabled).toBe(toggles[1].props.disabled);
        const locked = (c: Node) => !!evaluate(toggles[0].props.disabled, c);
        expect(locked(ctx(field(), 'enabled', null))).toBe(false);
        expect(locked(ctx(field({ enabled: false }), 'required', null))).toBe(true);
        expect(locked(ctx(field({ supports: { list_column: false, search: true } }), 'admin_list_column', 'list_column'))).toBe(true);
        const full = { _computed: { postFieldsListFull: true } };
        expect(locked(ctx(field(), 'admin_list_column', 'list_column', full))).toBe(true);
        expect(locked(ctx(field({ admin_list_column: true }), 'admin_list_column', 'list_column', full)), '켜져 있는 칸은 끌 수 있다').toBe(false);
        expect(locked(ctx(field(), 'enabled', null, { _global: { postFieldBusy: '11:required' } }))).toBe(true);
        expect(locked(ctx(field(), 'enabled', null, { _computed: { postFieldsReadOnly: true } }))).toBe(true);

        for (const toggle of toggles) {
            const call = findAll(actionsOf(toggle), (n) => n.handler === 'apiCall')[0];
            const c = ctx(field(), 'required', null);
            expect([evaluate(call.target, c), call.params.method, evaluate(call.params.body, c)]).toEqual([
                `/api/admin/field-sets/${SET}/fields/11`, 'PUT', { required: true, fields_version: 'v1' },
            ]);
        }
    });

    // @scenario case=conflict
    // @effects conflict_notifies_and_reloads
    it('다른 관리자가 먼저 바꿨으면(409) 그렇게 알리고 표를 다시 받는다', () => {
        const calls = findAll(tab, (n) => n.handler === 'apiCall' && n.params?.method === 'PUT');
        expect(calls.length).toBeGreaterThanOrEqual(6);
        for (const call of calls) {
            const toast = findAll(call.onError, (n) => n.handler === 'toast')[0];
            expect(evaluate(toast.params.message, { error: { error_code: 'fields_changed' } })).toContain('changed_by_other');
            expect(findAll(call.onError, (n) => n.handler === 'refetchDataSource')[0].params.dataSourceId).toBe('post_field_defs');
            // 성공하면 다시 받기 전에 새 버전을 먼저 싣는다 — 이어지는 조작이 옛 버전으로 거부되지 않게
            expect(findAll(call.onSuccess, (n) => n.handler === 'updateDataSource')).toHaveLength(1);
        }
    });

    // @scenario case=order
    // @effects table_and_cards_reorder_same_endpoint, edge_buttons_disabled, dropped_order_drawn_first
    it('순서는 끌어 놓기와 위아래 단추가 같은 주소로 보내고, 첫 카드의 위와 끝 카드의 아래는 잠긴다', () => {
        const orderCalls = findAll(tab, (n) => n.handler === 'apiCall' && String(n.target).includes("'/fields/order'"));
        expect(orderCalls).toHaveLength(4);
        for (const call of orderCalls) expect(call.params.body.fields_version).toBe('{{_computed.postFieldsVersion}}');
        const rows = [field({ id: 1, key: 'a' }), field({ id: 2, key: 'b' })];
        const at = (rowIdx: number) => ({ rowIdx, _computed: { postFields: rows, postFieldsReadOnly: false }, _global: {} });
        const locked = (part: string) => [0, 1].map((i) => !!evaluate(byTestIdPart(tab, part).props.disabled, at(i)));
        expect(locked('card-up-')).toEqual([true, false]);
        expect(locked('card-down-')).toEqual([false, true]);
        const drawn = (_global: Node) => evaluate(computed.postFields, { post_field_defs: defs(rows), _global }).map((f: Node) => f.id);
        expect(drawn({ postFieldOrder: [2, 1] })).toEqual([2, 1]);
        expect(drawn({})).toEqual([1, 2]);
    });

    // @scenario case=limits
    // @effects add_button_disabled_at_limit, list_full_at_three, read_only_without_permission
    it('20개면 추가 단추가 잠기고, 목록 표시가 3개면 꽉 찬 것으로 보며, 바꿀 권한이 없으면 읽기 전용이다', () => {
        const add = byId(tab, 'post_field_add_button');
        const locked = (n: number, readOnly = false) => !!evaluate(add.props.disabled, { _computed: { postFields: Array(n).fill({}), postFieldsMax: 20, postFieldsReadOnly: readOnly } });
        expect([locked(19), locked(20), locked(0, true)]).toEqual([false, true, true]);
        const full = (n: number) => evaluate(computed.postFieldsListFull, { post_field_defs: defs(Array(n).fill(field({ admin_list_column: true }))), _local: { form: {} } });
        expect([full(2), full(3)]).toEqual([false, true]);
        expect(evaluate(computed.postFieldsReadOnly, { post_field_defs: defs([], false) })).toBe(true);
        expect(evaluate(computed.postFieldsReadOnly, { post_field_defs: defs([]) })).toBe(false);
    });
});

describe('항목 추가·수정 창', () => {
    const save = byTestId(formModal, 'post-field-form-save');
    const call = findAll(actionsOf(save), (n) => n.handler === 'apiCall')[0];
    const modal = (form: Node, over: Node = {}) => ({ _global: { postFieldForm: { set: SET, isNew: true, fieldsVersion: 'v2', form, ...over } }, post_field_defs: defs([]) });
    const body = (c: Node) => evaluate(call.params.body, c);
    const write = (node: Node) => findAll(actionsOf(node), (n) => n.handler === 'setState')[0].params;

    // @scenario case=form_type
    // @effects changing_type_clears_constraints_only, picking_same_type_keeps_constraints
    it('유형을 바꿔 고르면 유형별 제한만 비우고 이름은 남는다', () => {
        const pick = write(byTestIdPart(formModal, 'post-field-type-tile-'));
        const c = { ...modal({ type: 'number', name: { ko: '참가비' }, constraints: { min: 5 } }), t: { key: 'date' } };
        expect(evaluate(pick['postFieldForm.form.constraints'], c)).toBeNull();
        expect(evaluate(pick['postFieldForm.form.constraints'], { ...c, t: { key: 'number' } })).toEqual({ min: 5 });
        expect(Object.keys(pick).some((k) => k.includes('name'))).toBe(false);
    });

    // @scenario case=form_options
    // @effects pasted_lines_become_options, removed_saved_option_is_marked, removed_option_left_out_of_body
    it('여러 줄 붙여넣기가 값을 자동으로 만들고, 저장된 선택지는 지우기로 표시했다가 저장할 때 뺀다', () => {
        const paste = write(byTestId(formModal, 'post-field-form-options-paste-apply'));
        const pasted = evaluate(paste['postFieldForm.form.options'], {
            _global: { appConfig: { siteLocale: 'ko' }, postFieldForm: { pasteText: 'Seoul City\n\n대구\n대구', form: { options: [{ value: 'seoul_city', label: { ko: '있던 것' } }] } } },
        });
        expect(pasted.map((o: Node) => o.value)).toEqual(['seoul_city', 'seoul_city_2', 'option1', 'option2']);
        expect(pasted[2].label).toEqual({ ko: '대구' });

        const remove = write(byTestIdPart(formModal, 'form-option-remove-'));
        const after = (options: Node[], oi: number) => evaluate(remove['postFieldForm.form.options'], { oi, _global: { postFieldForm: { form: { options } } } });
        const saved = [{ value: 'a' }, { value: 'b' }];
        expect(after(saved, 1)).toEqual([{ value: 'a' }, { value: 'b', _removed: true }]);
        expect(after([{ value: 'a' }, { value: 'n', _new: true }], 1)).toEqual([{ value: 'a' }]);
        expect(body(modal({ key: 'r', type: 'choice', options: after(saved, 1) })).options).toEqual([{ value: 'a', label: {} }]);
    });

    // @scenario case=form_options
    // @effects removed_option_can_be_restored
    it('지우기로 표시한 선택지를 되돌리면 저장할 때 다시 실린다', () => {
        const restore = write(byTestIdPart(formModal, 'form-option-restore-'));
        const options = [{ value: 'a' }, { value: 'b', _removed: true }, { value: 'c', _removed: true }];
        const restored = evaluate(restore['postFieldForm.form.options'], { oi: 1, _global: { postFieldForm: { form: { options } } } });
        expect(body(modal({ key: 'r', type: 'choice', options: restored })).options.map((o: Node) => o.value)).toEqual(['a', 'b']);
        expect(restore['postFieldForm.dirty']).toBe(true);
    });

    // @scenario case=form_body
    // @effects create_sends_key_and_type, update_omits_key_and_type, unsupported_flags_sent_off, unique_never_sent
    it('추가는 키와 유형을 함께 POST 하고, 수정은 빼고 PUT 하며, 지원하지 않는 옵션과 중복 금지는 켜서 보내지 않는다', () => {
        const form = { id: 11, key: ' fee ', type: 'textarea', name: { ko: '안내' }, admin_list_column: true, admin_searchable: true, constraints: { unique: true, rows: '', max_length: 10 }, supports: { list_column: false, search: true } };
        const created = body(modal(form));
        expect(created).toMatchObject({ key: 'fee', type: 'textarea', admin_list_column: false, admin_searchable: true, constraints: { rows: null, max_length: 10 }, fields_version: 'v2' });
        expect('unique' in created.constraints).toBe(false);
        expect([evaluate(call.target, modal(form)), evaluate(call.params.method, modal(form))]).toEqual([`/api/admin/field-sets/${SET}/fields`, 'POST']);
        const edit = modal(form, { isNew: false });
        expect([evaluate(call.target, edit), evaluate(call.params.method, edit)]).toEqual([`/api/admin/field-sets/${SET}/fields/11`, 'PUT']);
        expect(['key' in body(edit), 'type' in body(edit)]).toEqual([false, false]);
    });

    // @scenario case=form_close
    // @effects dirty_close_asks_first, footer_buttons_grouped
    it('작성 중이면 닫기 전에 묻고, 하단 단추는 한 묶음이라 좁은 화면에서도 잘리지 않는다', () => {
        const confirm = byTestId(formModal, 'post-field-form-close-confirm');
        expect([!!evaluate(confirm.if, modal({}, { confirmClose: true })), !!evaluate(confirm.if, modal({}))]).toEqual([true, false]);
        const cancel = JSON.stringify(actionsOf(byTestId(formModal, 'post-field-form-cancel')));
        expect(cancel).toContain('dirty');
        expect(cancel).toContain('confirmClose');
        expect(findAll(byId(formModal, 'post_field_form_footer'), (n) => n.name === 'Button').length).toBeGreaterThanOrEqual(5);
    });

    // @scenario case=conflict
    // @effects form_conflict_keeps_input
    it('저장이 409 면 적은 내용을 두고 표를 다시 받으며, 다음 저장은 새 버전을 싣는다', () => {
        expect(JSON.stringify(call.onError)).toContain("error.error_code === 'fields_changed'");
        expect(findAll(call.onError, (n) => n.handler === 'closeModal')).toEqual([]);
        expect(findAll(call.onError, (n) => n.params && 'postFieldForm.fieldsVersion' in n.params)[0].params['postFieldForm.fieldsVersion']).toBeNull();
        expect(body(modal({ key: 'a', type: 'text' }, { fieldsVersion: null })).fields_version).toBe('v1');
    });
});

describe('항목 삭제 확인 창', () => {
    // @scenario case=delete
    // @effects delete_warns_value_count, delete_warns_when_used_for_sort, delete_locked_until_count_known
    it('지워질 값의 수와 기본 정렬로 쓰인다는 것을 알리고, 수를 받는 동안에는 누를 수 없다', () => {
        const state = (d: Node) => ({ _global: { postFieldDelete: d }, $t });
        const text = (d: Node) => evaluate(byTestId(deleteModal, 'post-field-delete-values').text, state(d));
        expect(text({ values_count: 12 })).toMatch(/\.values_warning$/);
        expect(byTestId(deleteModal, 'post-field-delete-values').text).toContain('count: Number(_global.postFieldDelete?.values_count');
        expect(text({ values_count: 0 })).toContain('no_values_warning');
        expect(text({ loadFailed: true })).toContain('values_unknown');
        const sort = byTestId(deleteModal, 'post-field-delete-sort');
        expect([!!evaluate(sort.if, state({ usedForSort: true })), !!evaluate(sort.if, state({}))]).toEqual([true, false]);
        const locked = (d: Node) => !!evaluate(byTestId(deleteModal, 'post-field-delete-submit').props.disabled, state(d));
        expect([locked({ loading: true }), locked({ isDeleting: true }), locked({ loading: false })]).toEqual([true, true, false]);

        const open = findAll(tab, (n) => n.handler === 'setState' && typeof n.params?.postFieldDelete === 'string');
        expect(open).toHaveLength(2);
        for (const o of open) {
            const opened = (order_field_key: string) => evaluate(o.params.postFieldDelete, { row: field(), _local: { postFieldSet: SET, form: { order_by: 'field', order_field_key } }, _computed: { postFieldsVersion: 'v1' } });
            expect([opened('fee').usedForSort, opened('region').usedForSort]).toEqual([true, false]);
        }
    });
});

describe('기본 정렬과 문구', () => {
    // @scenario case=sort_setting
    // @effects sort_options_only_sortable_enabled, sort_select_writes_two_values
    it('사용 중이고 순서가 있는 유형만 고를 수 있고, 고르면 기준과 항목 키 두 값을 쓴다', () => {
        const fields = [field(), field({ key: 'memo', type: 'textarea' }), field({ key: 'site', type: 'url' }), field({ key: 'tags', type: 'multi_choice' }), field({ key: 'day', type: 'date', label: null }), field({ key: 'off', enabled: false })];
        expect(evaluate(computed.postFieldSortOptions, { post_field_defs: defs(fields), _local: { form: {} } })).toEqual([{ key: 'fee', label: '참가비' }, { key: 'day', label: 'day' }]);
        // 표를 받지 않는 새 게시판(복사)은 서버가 준 원본의 목록을 쓴다
        const copied = [{ key: 'fee', label: '참가비' }];
        expect(evaluate(computed.postFieldSortOptions, { post_field_defs: undefined, _local: { form: { post_field_sort_options: copied } } })).toEqual(copied);

        const select = findAll(tabList, (n) => n.name === 'Select' && JSON.stringify(n.props ?? {}).includes('postFieldSortOptions'))[0];
        expect(evaluate(select.props.value, { _local: { form: { order_by: 'field', order_field_key: 'fee' } } })).toBe('field:fee');
        expect(evaluate(select.props.value, { _local: { form: { order_by: 'title' } } })).toBe('title');
        const params = findAll(actionsOf(select), (n) => n.handler === 'setState')[0].params;
        const picked = (value: string) => ['form.order_by', 'form.order_field_key'].map((k) => evaluate(params[k], { $event: { target: { value } } }));
        expect(picked('field:event_date')).toEqual(['field', 'event_date']);
        expect(picked('view_count')).toEqual(['view_count', null]);
    });

    // @scenario case=i18n
    // @effects post_field_keys_exist_in_ko_and_en
    it('구역과 두 창이 쓰는 문구 키가 ko 와 en 에 모두 있다', () => {
        const found = JSON.stringify([tab, formModal, deleteModal, boardForm]).match(/sirsoft-board\.admin\.form\.post_fields\.[a-z_.]+/g) ?? [];
        const keys = new Set(found.map((k) => k.replace('sirsoft-board.admin.form.', '').replace(/\.$/, '')));
        expect(keys.size).toBeGreaterThan(60);
        for (const key of keys) {
            for (const [locale, lang] of [['ko', koForm], ['en', enForm]] as const) {
                const value = key.split('.').reduce((acc: any, part) => acc?.[part], lang as any);
                expect(value !== undefined && value !== '', `${locale}: ${key}`).toBe(true);
            }
        }
    });
});
