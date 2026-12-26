// e2e:allow 레이아웃 식·액션을 엔진 평가기로 돌리는 Vitest 단언 전용(제품 화면 변경 없음) — 이 화면의 브라우저 흐름은 tests/Playwright/specs/admin/product-labels.spec.ts 가 잰다
/**
 * @file adminProductLabelIndex.test.tsx
 * @description 관리자 「상품 라벨 관리」 화면
 *
 * 굽힌 레이아웃 JSON 의 식과 액션을 엔진 평가기로 그대로 실행해, 조작 하나가 어떤 요청·창·알림이 되는지 본다.
 *
 * @scenario-manifest tests/scenarios/admin-product-label-screen.yaml
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect } from 'vitest';
import { parseToAstCached } from '@core/template-engine/SafeExpressionEvaluator';
import routes from '../../../routes/admin.json';
import layout from '../../../layouts/admin/admin_ecommerce_product_label_index.json';
import formModal from '../../../layouts/admin/partials/admin_ecommerce_product_label_index/_modal_label_form.json';
import deleteModal from '../../../layouts/admin/partials/admin_ecommerce_product_label_index/_modal_delete_confirm.json';
import ko from '../../../lang/partial/ko/admin/product_label.json';
import en from '../../../lang/partial/en/admin/product_label.json';
import { actionsFor, byId, ev, findAll, helpers, newLog, run, type ApiMock, type Json, type RunState } from '../utils/layoutActionRunner';

const root = layout as Json;
const T = 'sirsoft-ecommerce.admin.product_label';
const API = '/api/modules/sirsoft-ecommerce/admin/product-labels';
const ALL = { can_create: true, can_update: true, can_delete: true };

/** 라벨 3개 — 켜짐·켜짐·꺼짐(상품 없음) */
const LABELS = [
    { id: 11, name: { ko: '신상품', en: 'New' }, slug: 'new', site_url: 'https://shop.test/shop/label/new', color: '#1447E6', is_active: true, products_count: 24 },
    { id: 12, name: { ko: '특가' }, slug: 'sale', site_url: 'https://shop.test/shop/label/sale', color: '#C10007', is_active: true, products_count: 8 },
    { id: 13, name: { ko: '품절임박' }, slug: 'label-13', site_url: 'https://shop.test/shop/label/label-13', color: '#4A5565', is_active: false, products_count: 0 },
];

/** 화면 문맥 — 응답·권한·로컬 상태로 계산값까지 만든다 */
const screen = (local: Json = {}, abilities: Json = ALL, labels: Json[] = LABELS): Json => {
    const base: Json = { ...helpers(), _local: { labelOrder: null, labelOrderSaving: false, labelTogglingId: null, ...local }, _global: {}, query: {}, product_labels_admin: { data: { data: labels, abilities, site_url_base: 'https://shop.test/shop/label/' } } };
    const computed = Object.fromEntries(Object.entries(root.computed as Json).map(([k, v]) => [k, ev(v, base)]));

    return { ...base, _computed: computed };
};

const sortable = byId(root, 'product_labels_sortable');
const row = sortable.itemTemplate as Json;
const named = (key: string) => findAll(row, (n) => n.name === 'Button' && String(n.props?.['aria-label'] ?? '').includes(`.${key}'`))[0];
const toggle = findAll(row, (n) => n.name === 'Toggle')[0];
const ids = (c: Json) => c._computed.labelRows.map((l: Json) => l.id);

describe('상품 라벨 관리 — 목록', () => {
    // @scenario case=route_and_rows
    // @effects label_row_shows_slug_and_count
    it('한 줄에 라벨 이름·주소 이름·붙은 상품 수가 보이고, 상품이 없으면 링크가 아니다', () => {
        const texts = (label: Json): string[] => {
            const c = { ...screen(), label };

            return findAll(row, (n) => typeof n.text === 'string' && (n.if === undefined || !!ev(n.if, c))).map((n) => String(ev(n.text, c)));
        };
        const link = findAll(row, (n) => String(n.props?.href ?? '').includes('label_id='))[0];

        expect(texts(LABELS[0])).toEqual(expect.arrayContaining(['신상품', 'new', `$t:${T}.products_count|count=24`]));
        expect(ev(link.if, { ...screen(), label: LABELS[0] })).toBe(true);
        expect(texts(LABELS[2])).toEqual(expect.arrayContaining(['품절임박', 'label-13', `$t:${T}.products_count|count=0`]));
        expect(ev(link.if, { ...screen(), label: LABELS[2] })).toBe(false);
    });

    // @scenario case=route_and_rows
    // @effects label_screen_wired
    it('라우트·권한·데이터소스가 이어지고 한 줄에 뱃지·주소 이름·상품 수 링크가 있다', () => {
        const route = ((routes as Json).routes as Json[]).find((r) => r.path === '*/admin/ecommerce/product-labels');
        expect(route).toMatchObject({ layout: root.layout_name, permission: 'sirsoft-ecommerce.product-labels.read', auth_required: true });
        expect(root.permissions).toEqual(['sirsoft-ecommerce.product-labels.read']);
        expect(root.data_sources[0]).toMatchObject({ id: 'product_labels_admin', endpoint: API });

        const c = screen();
        expect(ids(c)).toEqual([11, 12, 13]);
        const label = c._computed.labelRows[0];
        const badge = findAll(row, (n) => n.name === 'Badge')[0];
        expect(ev(badge.props.customColor, { ...c, label })).toBe('#1447E6');
        const link = findAll(row, (n) => n.name === 'A')[0];
        expect(ev(link.props.href, { ...c, label })).toBe('/admin/ecommerce/products?label_id=11');
        expect(ev(link.if, { ...c, label })).toBe(true);
        expect(ev(link.if, { ...c, label: c._computed.labelRows[2] })).toBe(false);
    });

    // @scenario case=empty
    // @effects label_screen_empty_state
    it('라벨이 없으면 빈 상태와 [라벨 추가] 만 보이고, 받기 전에는 빈 상태를 보이지 않는다', () => {
        const empty = screen({}, ALL, []);
        expect(ev(byId(root, 'product_labels_empty').if, empty)).toBe(true);
        expect(ev(byId(root, 'product_labels_section').if, empty)).toBe(false);
        expect(ev(byId(root, 'product_labels_empty').if, { ...empty, product_labels_admin: undefined })).toBe(false);
        expect(ev(byId(root, 'product_labels_empty').if, screen())).toBe(false);
    });

    // @scenario case=toggle
    // @effects label_toggle_request
    it('사용 토글은 서버 값으로만 바뀐다 — 저장에 실패하면 스위치가 원래 모양 그대로다', () => {
        // 스스로 먼저 바뀌는 스위치는 실패해도 바뀐 모양으로 남고, 그 상태에서 다시 누르면 반대로 저장된다
        expect(toggle.props.awaitConfirmation).toBe(true);
        expect(ev(toggle.props.checked, { ...screen(), label: LABELS[0] })).toBe(true);
        expect(ev(toggle.props.pending, { ...screen({ labelTogglingId: 11 }), label: LABELS[0] })).toBe(true);
        expect(ev(toggle.props.pending, { ...screen(), label: LABELS[0] })).toBe(false);
    });

    // @scenario case=toggle
    // @effects label_toggle_request
    it('사용 토글은 toggle-status 를 부르고 다시 받으며, 실패하면 사유를 알린다', () => {
        const c = screen();
        const go = (api: ApiMock) => {
            const state: RunState = { local: {}, global: {} };
            const log = run(actionsFor(toggle, 'change'), state, { ...c, label: LABELS[0] }, newLog(), api);

            return { state, log };
        };
        const ok = go(() => ({ ok: true, response: { message: '바꿨습니다' } }));
        expect(ok.log.requests[0]).toMatchObject({ target: `${API}/11/toggle-status`, method: 'PATCH' });
        expect(ok.log.refetches).toEqual(['product_labels_admin']);
        expect(ok.state.local.labelTogglingId).toBeNull();

        const failed = go(() => ({ ok: false, error: { message: '거부' } }));
        expect(failed.log.toasts).toEqual([{ type: 'error', message: '거부' }]);
        expect(failed.state.local.labelTogglingId).toBeNull();
    });

    // @scenario case=reorder
    // @effects label_order_request
    it('↑↓·끌기로 순서를 바꾸면 [순서 저장] 이 켜지고 보이는 순서 전체를 보낸다', () => {
        const save = byId(root, 'save_label_order_button');
        const c = screen();
        expect(ev(save.props.disabled, c)).toBe(true);
        expect(ev(named('move_up').props.disabled, { ...c, label: c._computed.labelRows[0] })).toBe(true);
        expect(ev(named('move_down').props.disabled, { ...c, label: c._computed.labelRows[2] })).toBe(true);

        const up: RunState = { local: {}, global: {} };
        run(actionsFor(named('move_up'), 'click'), up, { ...c, label: c._computed.labelRows[2] });
        expect(up.local.labelOrder).toEqual([11, 13, 12]);
        const down: RunState = { local: {}, global: {} };
        run(actionsFor(named('move_down'), 'click'), down, { ...c, label: c._computed.labelRows[0] });
        expect(down.local.labelOrder).toEqual([12, 11, 13]);
        const dragged: RunState = { local: {}, global: {} };
        run(actionsFor(sortable, 'onSortEnd'), dragged, { ...c, $sortedItems: [LABELS[2], LABELS[0], LABELS[1]] });
        expect(dragged.local.labelOrder).toEqual([13, 11, 12]);

        const changed = screen({ labelOrder: [13, 11, 12] });
        expect(ids(changed)).toEqual([13, 11, 12]);
        expect(ev(save.props.disabled, changed)).toBe(false);
        // 제자리로 돌아오면 다시 잠기고, 그 사이 새로 생긴 라벨은 끝에 붙는다
        expect(ev(save.props.disabled, screen({ labelOrder: [11, 12, 13] }))).toBe(true);
        expect(ids(screen({ labelOrder: [12, 11] }))).toEqual([12, 11, 13]);

        const state: RunState = { local: { labelOrder: [13, 11, 12] }, global: {} };
        const log = run(actionsFor(save, 'click'), state, changed, newLog(), () => ({ ok: true, response: { message: '저장' } }));
        expect(log.requests[0]).toMatchObject({ target: `${API}/order`, method: 'PUT', body: { ids: [13, 11, 12] } });
        expect(state.local.labelOrder).toBeNull();
        expect(log.refetches).toEqual(['product_labels_admin']);

        const kept: RunState = { local: { labelOrder: [13, 11, 12] }, global: {} };
        run(actionsFor(save, 'click'), kept, changed, newLog(), () => ({ ok: false, error: { message: '실패' } }));
        expect(kept.local.labelOrder).toEqual([13, 11, 12]);
    });

    // @scenario case=copy_url
    // @effects label_url_copied
    it('[주소 복사] 는 site_url 을 복사 핸들러에 넘긴다', () => {
        const log = run(actionsFor(named('copy_url_row'), 'click'), { local: {}, global: {} }, { ...screen(), label: LABELS[1] });
        expect(log.handlers).toEqual([{ handler: 'sirsoft-ecommerce.copyToClipboard', params: { text: 'https://shop.test/shop/label/sale' } }]);
    });

    // @scenario case=read_only
    // @effects label_screen_locked_without_permission
    it('조회 권한만 있으면 추가·토글·순서·수정·삭제가 잠기고 손잡이가 없으며, 주소 복사는 쓸 수 있다', () => {
        const c = { ...screen({ labelOrder: [12, 11, 13] }, {}), label: { ...LABELS[1], _idx: 1 } };
        const locked = [byId(root, 'create_label_button'), toggle, named('move_up'), named('move_down'), named('edit_row'), named('delete_row'), byId(root, 'save_label_order_button')];
        expect(locked.map((n) => ev(n.props.disabled, c))).toEqual(locked.map(() => true));
        expect(ev(findAll(row, (n) => n.props?.['data-drag-handle'])[0].if, c)).toBe(false);
        expect(ev(named('copy_url_row').props.disabled, c)).toBe(false);
    });
});

describe('상품 라벨 관리 — 휴대폰·태블릿 카드', () => {
    const portable = (n: Json): string => String((n.responsive as Json)?.portable?.props?.className ?? '');
    const tokens = (c: string): string[] => c.split(/\s+/).filter(Boolean);

    // @scenario case=mobile_card
    // @effects label_rows_fold_to_cards_on_portable
    it('1023px 이하에서는 표를 가로로 밀지 않고 머리 줄을 숨기며 줄마다 카드로 접는다', () => {
        const scroll = byId(root, 'product_labels_scroll');
        const table = byId(root, 'product_labels_table');
        const head = byId(root, 'product_labels_head');

        expect(tokens(String(scroll.props?.className))).toContain('ecommerce:overflow-x-auto');
        expect(tokens(portable(scroll))).not.toContain('ecommerce:overflow-x-auto');
        expect(tokens(String(table.props?.className))).toContain('ecommerce:min-w-[60rem]');
        expect(tokens(portable(table))).toEqual(['ecommerce:min-w-0']);
        expect(tokens(portable(head))).toEqual(['ecommerce:hidden']);

        const groupNode = findAll(row, (n) => n.props?.role === 'group' && String(n.props?.['aria-label'] ?? '').includes('$localized(label.name)'))[0];
        expect(tokens(portable(groupNode))).toEqual(expect.arrayContaining(['ecommerce:grid', 'ecommerce:grid-cols-[1.5rem_minmax(0,1fr)_auto]']));
        // 단추 줄은 카드 아래에 줄을 바꿔 가며 놓인다 — 칸 폭에 묶이지 않는다
        const actions = findAll(row, (n) => portable(n).includes('ecommerce:row-start-4'))[0];
        expect(tokens(portable(actions))).toEqual(expect.arrayContaining(['ecommerce:col-span-3', 'ecommerce:flex-wrap']));
        // 열 머리가 없으므로 주소 이름 앞에 칸 이름이 보인다(데스크톱에서는 숨김)
        const caption = findAll(row, (n) => n.text === `$t:${T}.columns.slug`)[0];
        expect(tokens(String(caption.props?.className))).toContain('ecommerce:hidden');
        expect(tokens(portable(caption))).not.toContain('ecommerce:hidden');
    });
});

describe('상품 라벨 관리 — 창', () => {
    const save = byId(formModal, 'product_label_form_save');

    // @scenario case=form_create
    // @effects label_form_request
    it('추가는 빈 작업본으로 열고 POST 로 보내며, 성공하면 닫고 다시 받는다', () => {
        const open: RunState = { local: {}, global: { productLabelForm: { id: 11, name: { ko: '앞 라벨' } } } };
        const openLog = run(root.named_actions.openLabelCreate, open, screen());
        expect(openLog.modals).toEqual([{ op: 'open', target: 'product_label_form_modal' }]);
        expect(open.global.productLabelForm).toMatchObject({ id: null, slug: '', is_active: true });

        const state: RunState = { local: {}, global: { productLabelForm: { id: null, name: { ko: '새' }, slug: '', color: '#2563EB', is_active: true } } };
        const log = run(actionsFor(save, 'click'), state, screen(), newLog(), () => ({ ok: true, response: { message: '추가' } }));
        expect(log.requests[0]).toMatchObject({ target: API, method: 'POST', body: { name: { ko: '새' }, slug: '', color: '#2563EB', is_active: true } });
        expect(log.modals).toEqual([{ op: 'close' }]);
        expect(log.refetches).toEqual(['product_labels_admin']);
    });

    // @scenario case=form_edit
    // @effects label_form_request
    it('수정은 그 줄의 값으로 열고 PUT 으로 보낸다. 완성 주소와 바꿀 때 안내가 보인다', () => {
        const state: RunState = { local: {}, global: {} };
        run(actionsFor(named('edit_row'), 'click'), state, { ...screen(), label: LABELS[2] });
        expect(state.global.productLabelForm).toEqual({ id: 13, name: { ko: '품절임박' }, slug: 'label-13', color: '#4A5565', is_active: false });

        const c = { ...screen(), _global: state.global };
        expect(ev(byId(formModal, 'product_label_url_preview').text, c)).toBe('https://shop.test/shop/label/label-13');
        expect(ev(byId(formModal, 'product_label_slug_change_notice').if, c)).toBe(true);
        // 수정에서 비우면 지금 주소 이름이 남는다 — 「label-번호 로 정해진다」는 추가할 때만 맞는 안내다
        const hints = (ctx: Json) => ['product_label_slug_hint', 'product_label_slug_hint_edit'].map((id) => !!ev(byId(formModal, id).if, ctx));
        expect(hints(c)).toEqual([false, true]);
        expect(hints({ ...screen(), _global: { productLabelForm: { id: null } } })).toEqual([true, false]);

        const log = run(actionsFor(save, 'click'), state, screen(), newLog(), () => ({ ok: true, response: {} }));
        expect(log.requests[0]).toMatchObject({ target: `${API}/13`, method: 'PUT', body: { is_active: false } });
    });

    // @scenario case=form_rejected
    // @effects label_form_errors_shown
    it('저장이 거부되면 창을 닫지 않고 칸 아래에 사유를 보인다', () => {
        const state: RunState = { local: {}, global: { productLabelForm: { id: null, name: {}, slug: 'A', color: '' } } };
        const errors = { 'name.ko': ['이름 필요'], color: ['색 필요'], slug: ['형식'] };
        const log = run(actionsFor(save, 'click'), state, screen(), newLog(), () => ({ ok: false, error: { message: '입력 확인', errors } }));
        expect(log.modals).toEqual([]);
        const c = { ...screen(), _global: state.global };
        const shown = (id: string) => [ev(byId(formModal, id).if, c), ev(byId(formModal, id).text, c)];
        expect(shown('product_label_name_error')).toEqual([true, '이름 필요']);
        expect(shown('product_label_color_error')).toEqual([true, '색 필요']);
        expect(shown('product_label_slug_error')).toEqual([true, '형식']);
        expect(ev(byId(formModal, 'product_label_form_error').if, c)).toBe(false);
    });

    // @scenario case=delete
    // @effects label_delete_refused_reason
    it('삭제가 거부되면 사유와 [상품 보기] 가 나오고 [삭제] 가 사라진다', () => {
        const state: RunState = { local: {}, global: {} };
        run(actionsFor(named('delete_row'), 'click'), state, { ...screen(), label: LABELS[0] });
        const confirm = byId(deleteModal, 'product_label_delete_confirm');
        const log = run(actionsFor(confirm, 'click'), state, screen(), newLog(), () => ({ ok: false, error: { message: '연결된 상품 24개' } }));
        expect(log.requests[0]).toMatchObject({ target: `${API}/11`, method: 'DELETE' });
        expect(log.modals).toEqual([]);

        const c = { ...screen(), _global: state.global };
        const reason = byId(deleteModal, 'product_label_delete_error');
        expect(ev(reason.if, c)).toBe(true);
        expect(findAll(reason, (n) => n.name === 'Span').map((n) => ev(n.text, c))).toEqual(['연결된 상품 24개']);
        expect(ev(confirm.if, c)).toBe(false);
        const view = byId(deleteModal, 'product_label_view_products');
        expect(ev(view.if, c)).toBe(true);
        expect(run(actionsFor(view, 'click'), state, c).navigations).toEqual([{ path: '/admin/ecommerce/products', query: { label_id: 11 } }]);
    });

    // @scenario case=delete
    // @effects label_delete_request
    it('붙은 상품이 없으면 지우고 닫은 뒤 다시 받는다', () => {
        const state: RunState = { local: {}, global: { productLabelDeleteTarget: { id: 13, name: '품절임박', products_count: 0 } } };
        const log = run(actionsFor(byId(deleteModal, 'product_label_delete_confirm'), 'click'), state, screen(), newLog(), () => ({ ok: true, response: { message: '삭제' } }));
        expect(log.modals).toEqual([{ op: 'close' }]);
        expect(log.refetches).toEqual(['product_labels_admin']);
    });
});

describe('상품 라벨 관리 — 문구와 식', () => {
    // @scenario case=route_and_rows
    // @effects label_screen_wired
    it('쓰는 문구 키가 ko·en 에 모두 있고, 모든 식이 엔진 평가기로 읽힌다', () => {
        const source = JSON.stringify([layout, formModal, deleteModal]);
        const has = (dict: Json, key: string) => key.split('.').reduce((o: any, k) => o?.[k], dict) !== undefined;
        const keys = [...new Set([...source.matchAll(/sirsoft-ecommerce\.admin\.product_label\.([a-z_.]+)/g)].map((m) => m[1]))];
        expect(keys.length).toBeGreaterThan(25);
        expect(keys.filter((k) => !has(ko, k) || !has(en, k))).toEqual([]);
        expect(T).toContain('product_label');

        const exprs: string[] = [];
        const walk = (n: unknown): void => {
            if (typeof n === 'string') {
                const t = n.trim();
                if (t.startsWith('{{') && t.endsWith('}}') && t.indexOf('{{', 2) === -1) exprs.push(t.slice(2, -2));
            } else if (n && typeof n === 'object') Object.values(n).forEach(walk);
        };
        walk([layout, formModal, deleteModal]);
        expect(exprs.length).toBeGreaterThan(40);
        exprs.forEach((e) => expect(() => parseToAstCached(e.replace(/^raw:/, '')), e).not.toThrow());
    });
});
