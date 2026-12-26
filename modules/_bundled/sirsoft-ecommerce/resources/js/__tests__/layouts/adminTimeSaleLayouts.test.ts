// e2e:allow 시험 파일 — 런타임 동작을 바꾸지 않는다. 타임세일 관리자 목록·폼 브라우저 실측은 계획 9-5 T 축(실측 대기)으로 기록했다
/**
 * @file adminTimeSaleLayouts.test.ts
 * @description 관리자 타임세일 목록·폼
 *
 * - 라우트 3개(목록·등록·수정)가 각 권한과 레이아웃을 가리킨다
 * - 목록: 조회 조건(검색어·상태)이 URL 쿼리 ↔ 필터 입력값으로 오가고, 상태 칩은 고르는 즉시 조회한다.
 *   행 권한은 컬렉션 abilities 를 행마다 옮겨 싣고, 행 메뉴 [복사] 는 등록 화면을 `?copy={id}` 로 연다. [삭제] 는 확인 창 → DELETE
 * - 폼: 등록 진입은 form 을 먼저 비운 뒤 기본값, 복사 진입은 원본을 받아 기간만 비운다, 수정 진입은 응답을 폼 모양으로 되살린다
 * - 상품: 상품 찾기 창의 사건(target time_sale_products)만 받아 담긴 상품을 거르고 붙인다. 일괄 입력은 체크한 줄의 지금 방식 칸만 채운다
 * - 저장 본문: 할인 방식에 맞는 칸만, 한정 수량은 「한정」 일 때만, 정렬은 배열 순서. 겹치는 기간 422 는 오류 상자에 문구를 남긴다
 * - 화면 전체의 식이 엔진 평가기로 파싱된다
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect } from 'vitest';
import { parseToAstCached } from '@core/template-engine/SafeExpressionEvaluator';
import routes from '../../../routes/admin.json';
import listLayout from '../../../layouts/admin/admin_ecommerce_time_sale_list.json';
import listFilter from '../../../layouts/admin/partials/admin_ecommerce_time_sale_list/_partial_filter.json';
import listGrid from '../../../layouts/admin/partials/admin_ecommerce_time_sale_list/_partial_datagrid.json';
import deleteModal from '../../../layouts/admin/partials/admin_ecommerce_time_sale_list/_modal_delete_confirm.json';
import formLayout from '../../../layouts/admin/admin_ecommerce_time_sale_form.json';
import productsPartial from '../../../layouts/admin/partials/admin_ecommerce_time_sale_form/_partial_products.json';
import gradePartial from '../../../layouts/admin/partials/admin_ecommerce_time_sale_form/_partial_grade_rates.json';
import optionsPartial from '../../../layouts/admin/partials/admin_ecommerce_time_sale_form/_partial_options.json';
import basicPartial from '../../../layouts/admin/partials/admin_ecommerce_time_sale_form/_partial_basic_info.json';
import limitsPartial from '../../../layouts/admin/partials/admin_ecommerce_time_sale_form/_partial_limits.json';
import conditionsPartial from '../../../layouts/admin/partials/common/_discount_conditions.json';
import zeroPriceModal from '../../../layouts/admin/partials/admin_ecommerce_time_sale_form/_modal_zero_price_confirm.json';
import { actionsFor, byId, ev, findAll, listenersFor, run, type Json, type RunState } from '../utils/layoutActionRunner';

/** 수정 진입 응답(관리자 형식) */
const detail = {
    id: 31, name: { ko: '주말 반짝' }, description: null, badge_text: { ko: '반짝' },
    starts_at_display: '2026-12-20 10:00:00', ends_at_display: '2026-12-21 23:59:00', status: 'upcoming', status_label: '예정',
    is_visible: true, discount_type: 'rate', grade_rates: [{ grade_id: '3', rate: '5' }], conditions: { min_amount: 10000 },
    exclusive: true, coupon_blocked: false, quota_mode: 'limited', sold_out_action: 'regular_price', per_user_limit: 2, allow_guest: false,
    notify_enabled: true, rounding: { KRW: { unit: '10', method: 'floor' } },
    products: [{ product_id: 5, name: '양말', product_code: 'P5', thumbnail_url: null, selling_price: 10000, sale_price: null, discount_rate: 20, quota: 50, sort_order: 0 }],
};

/** 저장 요청을 보내는 자리 — [저장] 과 0원 확인 창이 같은 사건을 보낸다 */
const saveListeners = (root: Json): Json[] => findAll(root, (n) => Array.isArray(n.onComponentEvent)).flatMap((n) => listenersFor(n, 'sirsoft-ecommerce:time-sale-save'));

describe('타임세일 관리자 라우트', () => {
    /**
     * @scenario case=time_sale_admin_screen_01
     *
     * @effects time_sale_admin_screen_01
     */
    it('목록·등록·수정 세 라우트가 각 권한과 레이아웃을 가리킨다', () => {
        const list = (routes as Json).routes ?? routes;
        const pick = (path: string) => (list as Json[]).find((r) => r.path === path);
        expect(pick('*/admin/ecommerce/time-sales')).toMatchObject({ layout: 'admin_ecommerce_time_sale_list', permission: 'sirsoft-ecommerce.time-sales.read' });
        expect(pick('*/admin/ecommerce/time-sale-create')).toMatchObject({ layout: 'admin_ecommerce_time_sale_form', permission: 'sirsoft-ecommerce.time-sales.create' });
        expect(pick('*/admin/ecommerce/time-sales/:id/edit')).toMatchObject({ layout: 'admin_ecommerce_time_sale_form', permission: 'sirsoft-ecommerce.time-sales.update' });
    });
});

describe('타임세일 목록', () => {
    const grid = findAll(listGrid, (n) => n.name === 'DataGrid')[0];

    /**
     * @scenario case=time_sale_admin_screen_remaining_time
     *
     * @effects time_sale_admin_screen_remaining_time
     */
    it('진행 중 세일의 상태 칸은 남은 시간을 하루 이상이면 일·시간, 아니면 시간·분으로 보인다 (V1)', () => {
        const days = byId(listGrid, 'time_sale_remaining_days');
        const hours = byId(listGrid, 'time_sale_remaining_hours');
        const row = (status: string, remaining_seconds: number | null) => ({ row: { status, remaining_seconds } });
        expect(ev(days.if, row('ongoing', 90000))).toBe(true);
        expect(ev(hours.if, row('ongoing', 90000))).toBe(false);
        expect(ev(hours.if, row('ongoing', 3700))).toBe(true);
        expect(ev(days.if, row('upcoming', 90000))).toBe(false);
        expect(ev(hours.if, row('ongoing', null))).toBe(false);
        // 90,000초 = 1일 1시간 · 3,700초 = 1시간 1분
        expect(days.text).toContain('|days={{Math.floor(row.remaining_seconds / 86400)}}');
        expect(ev(days.text.split('|days=')[1].split('|hours=')[0], row('ongoing', 90000))).toBe(1);
        expect(ev(days.text.split('|hours=')[1], row('ongoing', 90000))).toBe(1);
        expect(ev(hours.text.split('|minutes=')[1], row('ongoing', 3700))).toBe(1);
    });

    /**
     * @scenario case=time_sale_admin_screen_02
     *
     * @effects time_sale_admin_screen_02
     */
    it('진입 시 URL 쿼리를 필터 입력값으로 되돌려 담는다', () => {
        const s: RunState = { local: {}, global: {} };
        run((listLayout as Json).init_actions, s, { query: { search: '주말', status: 'ongoing' } });
        expect(s.local.filter).toEqual({ search: '주말', status: 'ongoing' });
    });

    /**
     * @scenario case=time_sale_admin_screen_03
     *
     * @effects time_sale_admin_screen_03
     */
    it('상태 칩은 고르는 즉시 명명 액션 searchTimeSales 로 조회한다(1쪽부터)', () => {
        const chip = findAll(listFilter, (n) => n.name === 'Button' && !!n.iteration)[0] ?? findAll(listFilter, (n) => !!n.iteration)[0];
        expect(ev(chip.iteration.source, {})).toEqual(['', 'upcoming', 'ongoing', 'ended']);
        const s: RunState = { local: { filter: { search: '', status: '' } }, global: {} };
        run(actionsFor(chip, 'click'), s, { opt: 'ended' });
        expect(s.local.filter.status).toBe('ended');
        expect(JSON.stringify(actionsFor(chip, 'click'))).toContain('"actionRef":"searchTimeSales"');
        const nav = run((listLayout as Json).named_actions.searchTimeSales, s).navigations[0];
        expect(nav).toMatchObject({ path: '/admin/ecommerce/time-sales', query: { status: 'ended', search: '', page: 1 } });
    });

    /**
     * @scenario case=time_sale_admin_screen_04
     *
     * @effects time_sale_admin_screen_04
     */
    it('행 권한은 컬렉션 abilities 를 행마다 옮겨 싣고 행 메뉴는 수정·복사·삭제다', () => {
        const rows = ev(grid.props.data, { timeSales: { data: { data: [{ id: 1 }], abilities: { can_update: true, can_create: false, can_delete: true } } } });
        expect(rows[0]).toMatchObject({ id: 1, can_update: true, can_create: false, can_delete: true });
        expect(grid.props.rowActions.map((a: Json) => a.id)).toEqual(['edit', 'copy', 'divider', 'delete']);
        expect(grid.props.rowActions.find((a: Json) => a.id === 'copy').href).toContain('/admin/ecommerce/time-sale-create?copy=');
    });

    /**
     * @scenario case=time_sale_admin_screen_05
     *
     * @effects time_sale_admin_screen_05
     */
    it('[복사] 는 등록 화면을 원본 id 와 함께 열고, [삭제] 는 대상을 담고 확인 창을 연다', () => {
        const rowAction = actionsFor(grid, 'onRowAction');
        const sw = rowAction[0]?.handler === 'switch' ? rowAction[0] : rowAction.find((a: Json) => a.handler === 'switch');
        expect(sw).toBeTruthy();
        const copyCase = sw.cases?.copy ?? sw.params?.cases?.copy;
        const s: RunState = { local: {}, global: {} };
        const log = run(copyCase, s, { $args: ['copy', { id: 31 }] });
        expect(log.navigations[0]).toMatchObject({ path: '/admin/ecommerce/time-sale-create', query: { copy: 31 } });
        const delCase = sw.cases?.delete ?? sw.params?.cases?.delete;
        const dlog = run(delCase, s, { $args: ['delete', { id: 31, name_localized: '주말', status: 'ongoing' }] });
        expect(s.global.timeSaleDeleteTarget).toEqual({ id: 31, name: '주말', status: 'ongoing' });
        expect(dlog.modals).toEqual([{ op: 'open', target: 'time_sale_delete_modal' }]);
    });

    /**
     * @scenario case=time_sale_admin_screen_06
     *
     * @effects time_sale_admin_screen_06
     */
    it('삭제 확인 창은 DELETE 뒤 목록을 다시 받는다', () => {
        const s: RunState = { local: {}, global: { timeSaleDeleteTarget: { id: 31, name: 'x' } } };
        const log = run(actionsFor(byId(deleteModal, 'time_sale_delete_confirm_button'), 'click'), s, {}, undefined, () => ({ ok: true, response: { message: '삭제' } }));
        expect(log.requests[0]).toMatchObject({ target: '/api/modules/sirsoft-ecommerce/admin/time-sales/31', method: 'DELETE' });
        expect(log.refetches).toEqual(['timeSales']);
        expect(s.global.timeSaleDeleteTarget).toBeNull();
    });
});

describe('타임세일 폼 진입', () => {
    const layout = formLayout as Json;
    const ds = layout.data_sources.find((d: Json) => d.id === 'timeSale');
    const dsCopy = layout.data_sources.find((d: Json) => d.id === 'timeSaleCopy');
    // 데이터 소스 initLocal 은 엔진이 data·_global·_local 만 넣어 평가한다(route·query 없음) — 시험도 같은 문맥으로 잰다
    const initCtx = (data: Json) => ({ data, _global: {}, _local: {} });

    /**
     * @scenario case=time_sale_admin_screen_07
     *
     * @effects time_sale_admin_screen_07
     */
    it('등록 진입은 form 을 먼저 비운 뒤 기본값으로 시작한다(세일가·수량 제한 없음·중복 불가 켬)', () => {
        const s: RunState = { local: { form: { name: { ko: 'old' }, products: [{ product_id: 1 }] } }, global: {} };
        run(layout.init_actions, s, { route: {}, query: {} });
        expect(s.local.form).toMatchObject({ name: {}, discount_type: 'price', quota_mode: 'none', sold_out_action: 'end_sale', exclusive: true, allow_guest: true, products: [], grade_rates: [], conditions: null });
        expect(s.local.ui).toEqual({ productChecks: [], bulkValue: '', gradeToAdd: '' });
    });

    /**
     * @scenario case=time_sale_admin_screen_08
     *
     * @effects time_sale_admin_screen_08
     */
    it('복사 진입은 기본값을 쓰지 않고 원본을 받아 기간만 비운다', () => {
        expect(ev(ds.if, { route: {}, query: { copy: '31' } })).toBe(false);
        expect(ev(dsCopy.if, { route: {}, query: { copy: '31' } })).toBe(true);
        expect(ev(dsCopy.if, { route: { id: '31' }, query: { copy: '31' } })).toBe(false);
        expect(ev(dsCopy.endpoint, { route: {}, query: { copy: '31' } })).toBe('/api/modules/sirsoft-ecommerce/admin/time-sales/31');
        const s: RunState = { local: { form: { name: { ko: 'keep' } } }, global: {} };
        run(layout.init_actions, s, { route: {}, query: { copy: '31' } });
        expect(s.local.form.name).toEqual({ ko: 'keep' });
        expect(dsCopy.initLocal._merge).toBe('replace');
        const form = ev(dsCopy.initLocal.form, initCtx(detail));
        expect(form.starts_at).toBe('');
        expect(form.ends_at).toBe('');
        expect(form.products[0]).toMatchObject({ product_id: 5, discount_rate: 20, quota: 50 });
    });

    /**
     * @scenario case=time_sale_admin_screen_09
     *
     * @effects time_sale_admin_screen_09
     */
    it('수정 진입은 응답을 폼 모양으로 되살린다(기간은 datetime-local, 등급 표는 숫자)', () => {
        expect(ds.initLocal._merge).toBe('replace');
        expect(ev(ds.if, { route: { id: '31' }, query: {} })).toBe(true);
        const form = ev(ds.initLocal.form, initCtx(detail));
        expect(form).toMatchObject({ starts_at: '2026-12-20T10:00', ends_at: '2026-12-21T23:59', discount_type: 'rate', quota_mode: 'limited', sold_out_action: 'regular_price', per_user_limit: 2, allow_guest: false, rounding: { KRW: { unit: '10', method: 'floor' } }, conditions: { min_amount: 10000 } });
        expect(form.grade_rates).toEqual([{ grade_id: 3, discount_type: 'rate', rate: 5, max_discount_amount: null }]);
    });

    /**
     * @scenario case=time_sale_admin_screen_09
     *
     * @effects time_sale_admin_screen_09
     */
    it('정액 줄은 방식·1개당 금액·최대 할인액을 숫자로 되살린다', () => {
        const fixed = { ...detail, discount_type: 'fixed', grade_rates: [{ grade_id: 3, discount_type: 'fixed', amount: '500', max_discount_amount: '1500' }], products: [{ product_id: 5, discount_amount: '1000.00', max_discount_amount: '4000.00' }] };
        const form = ev(ds.initLocal.form, initCtx(fixed));
        expect(form.grade_rates).toEqual([{ grade_id: 3, discount_type: 'fixed', amount: 500, max_discount_amount: 1500 }]);
        expect(form.products[0]).toMatchObject({ product_id: 5, discount_amount: 1000, max_discount_amount: 4000 });
    });

    /**
     * @scenario case=time_sale_admin_screen_10
     *
     * @effects time_sale_admin_screen_10
     */
    it('수정·등록 권한이 없으면 읽기 전용이고 403 화면 조건을 갖는다', () => {
        const ro = layout.computed.isReadOnly;
        expect(ev(ro, { route: { id: '31' }, timeSaleAbilities: { data: { abilities: { can_update: false, can_create: true } } } })).toBe(true);
        expect(ev(ro, { route: {}, timeSaleAbilities: { data: { abilities: { can_update: false, can_create: true } } } })).toBe(false);
        expect(layout.computed.conditionsReadOnly).toBe(ro);
        const ab = layout.data_sources.find((d: Json) => d.id === 'timeSaleAbilities');
        expect(ev(ab.errorCondition.if, { route: { id: '1' }, response: { data: { abilities: { can_update: false } } } })).toBe(true);
    });
});

describe('타임세일 폼 상품·저장', () => {
    const layout = formLayout as Json;

    /**
     * @scenario case=time_sale_admin_screen_11
     *
     * @effects time_sale_admin_screen_11
     */
    it('상품 찾기 사건은 타임세일 몫만 받아 담긴 상품을 거르고 끝에 붙인다', () => {
        const container = byId(layout, 'time_sale_form_container');
        const listener = listenersFor(container, 'sirsoft-ecommerce:product-picker-add');
        const s: RunState = { local: { form: { products: [{ product_id: 5 }] } }, global: {} };
        run(listener, s, { _eventData: { target: 'related_products', items: [{ product_id: 9 }] } });
        expect(s.local.form.products).toHaveLength(1);
        run(listener, s, { _eventData: { target: 'time_sale_products', items: [{ product_id: 5 }, { product_id: 9, name: '모자', product_code: 'P9', selling_price: 20000 }] } });
        expect(s.local.form.products.map((p: Json) => p.product_id)).toEqual([5, 9]);
        expect(s.local.form.products[1]).toMatchObject({ selling_price: 20000, sale_price: null, discount_rate: null, quota: null });
        expect(s.local.hasChanges).toBe(true);
    });

    /**
     * @scenario case=time_sale_admin_screen_12
     *
     * @effects time_sale_admin_screen_12
     */
    it('[상품 추가] 는 담긴 상품과 남은 자리(500)를 창에 넘기고 연다', () => {
        const s: RunState = { local: { form: { products: [{ product_id: 5 }] } }, global: {} };
        const log = run(actionsFor(byId(productsPartial, 'time_sale_add_products'), 'click'), s);
        expect(s.global.productPicker).toMatchObject({ target: 'time_sale_products', excludeIds: [5], remaining: 499, selected: [] });
        expect(log.modals).toEqual([{ op: 'open', target: 'product_picker_modal' }]);
    });

    /**
     * @scenario case=time_sale_admin_screen_13
     *
     * @effects time_sale_admin_screen_13
     */
    it('일괄 입력은 체크한 줄의 지금 방식 칸만 채우고, 할인율은 100 으로 자른다', () => {
        const apply = byId(productsPartial, 'time_sale_bulk_apply');
        const s: RunState = { local: { form: { discount_type: 'rate', products: [{ product_id: 1 }, { product_id: 2 }] }, ui: { productChecks: [2], bulkValue: '150' } }, global: {} };
        run(actionsFor(apply, 'click'), s);
        expect(s.local.form.products).toEqual([{ product_id: 1 }, { product_id: 2, discount_type: null, discount_rate: 100 }]);
        s.local.form.discount_type = 'price';
        s.local.ui.bulkValue = '7900';
        run(actionsFor(apply, 'click'), s);
        expect(s.local.form.products[1]).toEqual({ product_id: 2, discount_type: null, discount_rate: 100, sale_price: 7900 });
        expect(ev(apply.props.disabled, { _computed: {}, _local: { ui: { productChecks: [], bulkValue: '1' } } })).toBe(true);
    });

    /**
     * @scenario case=time_sale_admin_screen_14
     *
     * @effects time_sale_admin_screen_14
     */
    it('저장 본문은 할인 방식 칸만, 한정 수량일 때만 수량을, 배열 순서로 정렬을 싣는다', () => {
        const save = saveListeners(layout);
        const s: RunState = {
            local: {
                form: {
                    name: { ko: 'A' }, starts_at: '2026-12-20T10:00', ends_at: '2026-12-21T10:00', discount_type: 'price', quota_mode: 'none', per_user_limit: '',
                    grade_rates: [{ grade_id: 3, rate: '5' }, { grade_id: null, rate: 1 }], conditions: null, rounding: null,
                    products: [{ product_id: 9, sale_price: '8000', discount_rate: 10, quota: 3 }, { product_id: 5, sale_price: 7000, discount_rate: null, quota: null }],
                },
            },
            global: {},
        };
        const log = run(save, s, { route: {} }, undefined, () => ({ ok: true, response: { message: 'ok', data: { id: 77 } } }));
        expect(log.requests[0]).toMatchObject({ target: '/api/modules/sirsoft-ecommerce/admin/time-sales', method: 'POST' });
        const body = log.requests[0].body;
        expect(body.products).toEqual([
            { product_id: 9, discount_type: null, sale_price: 8000, discount_rate: null, discount_amount: null, max_discount_amount: null, quota: null, sort_order: 0 },
            { product_id: 5, discount_type: null, sale_price: 7000, discount_rate: null, discount_amount: null, max_discount_amount: null, quota: null, sort_order: 1 },
        ]);
        expect(body.grade_rates).toEqual([{ grade_id: 3, discount_type: 'rate', rate: 5, max_discount_amount: null }]);
        expect(body).toMatchObject({ per_user_limit: null, exclusive: true, allow_guest: true, quota_mode: 'none' });
        expect(log.navigations[0].path).toBe('/admin/ecommerce/time-sales/77/edit');
    });

    /**
     * @scenario case=time_sale_zero_price
     *
     * @effects time_sale_zero_price_asks_before_saving, time_sale_zero_price_can_be_saved, time_sale_no_discount_notice
     */
    it('할인 뒤 0원이 되는 상품이 있으면 저장 전에 확인 창을 열고, 판매가보다 낮지 않은 세일가는 줄 아래에 알린다', () => {
        const zero = (form: Json) => ev((formLayout as Json).computed.zeroPriceProducts, { _local: { form } });
        const line = (extra: Json) => ({ product_id: 1, name: '양말', selling_price: 10000, discount_type: null, ...extra });
        expect(zero({ discount_type: 'fixed', products: [line({ discount_amount: 15000 })] })).toHaveLength(1);
        expect(zero({ discount_type: 'fixed', products: [line({ discount_amount: 15000, max_discount_amount: 3000 })] })).toHaveLength(0);
        expect(zero({ discount_type: 'rate', products: [line({ discount_rate: 100 })] })).toHaveLength(1);
        expect(zero({ discount_type: 'price', products: [line({ sale_price: 0 })] })).toHaveLength(1);
        // 아직 적지 않은 칸과 정상 할인, 판매가를 모르는 상품은 묻지 않는다
        expect(zero({ discount_type: 'price', products: [line({ sale_price: null }), line({ sale_price: 9000 }), line({ sale_price: 0, selling_price: null })] })).toHaveLength(0);
        // 줄에서 고른 방식이 기본 방식보다 앞선다
        expect(zero({ discount_type: 'rate', products: [line({ discount_type: 'price', sale_price: 0, discount_rate: 10 })] })).toHaveLength(1);

        const click = actionsFor(byId(layout, 'footer_save_button'), 'click');
        const asked = run(click, { local: { form: {} }, global: {} }, { _computed: { zeroPriceProducts: [line({}), { product_id: 2, product_code: 'P2' }] } });
        expect(asked.modals).toEqual([{ op: 'open', target: 'time_sale_zero_price_modal' }]);
        expect(asked.events).toEqual([]);
        expect(JSON.stringify((formLayout as Json).modals)).toContain('_modal_zero_price_confirm.json');
        const direct = run(click, { local: { form: {} }, global: {} }, { _computed: { zeroPriceProducts: [] } });
        expect(direct.modals).toEqual([]);
        expect(direct.events.map((e: any) => e.event ?? e)).toEqual(['sirsoft-ecommerce:time-sale-save']);
        const confirmed = run(actionsFor(byId(zeroPriceModal, 'time_sale_zero_price_confirm_button'), 'click'), { local: {}, global: {} });
        expect(confirmed.events.map((e: any) => e.event ?? e)).toEqual(['sirsoft-ecommerce:time-sale-save']);

        const notice = byId(productsPartial, 'time_sale_no_discount_notice_{{tsp._pi}}');
        const tsp = (sale_price: number | null) => ({ tsp: { _lt: 'price', selling_price: 10000, sale_price } });
        expect(ev(notice.if, tsp(12000))).toBe(true);
        expect(ev(notice.if, tsp(10000))).toBe(true);
        expect(ev(notice.if, tsp(9000))).toBe(false);
        expect(ev(notice.if, tsp(null))).toBe(false);
    });

    /**
     * @scenario case=time_sale_admin_screen_15
     *
     * @effects time_sale_admin_screen_15
     */
    it('한정 수량·할인율 방식이면 수량과 할인율만 싣고, 수정은 PUT 뒤 다시 받는다', () => {
        const save = saveListeners(layout);
        const s: RunState = { local: { form: { discount_type: 'rate', quota_mode: 'limited', products: [{ product_id: 9, sale_price: 8000, discount_rate: '15', quota: '4' }] } }, global: {} };
        const log = run(save, s, { route: { id: '31' } }, undefined, () => ({ ok: true, response: { data: { id: 31 } } }));
        expect(log.requests[0].method).toBe('PUT');
        expect(log.requests[0].body.products).toEqual([{ product_id: 9, discount_type: null, sale_price: null, discount_rate: 15, discount_amount: null, max_discount_amount: null, quota: 4, sort_order: 0 }]);
        expect(log.refetches).toEqual(['timeSale']);
    });

    /**
     * @scenario case=time_sale_admin_screen_15
     *
     * @effects time_sale_admin_screen_15
     */
    it('정액 방식이면 1개당 금액과 최대 할인액만 싣고, 등급 줄은 율·정액을 섞어 싣는다', () => {
        const save = saveListeners(layout);
        const s: RunState = {
            local: {
                form: {
                    discount_type: 'fixed', quota_mode: 'none',
                    products: [{ product_id: 9, sale_price: 8000, discount_rate: 10, discount_amount: '1500', max_discount_amount: '' }],
                    grade_rates: [{ grade_id: 3, discount_type: 'fixed', amount: '300', max_discount_amount: '900' }, { grade_id: 4, discount_type: 'rate', rate: 5, max_discount_amount: null }],
                },
            },
            global: {},
        };
        const log = run(save, s, { route: {} }, undefined, () => ({ ok: true, response: { data: { id: 31 } } }));
        expect(log.requests[0].body.products).toEqual([{ product_id: 9, discount_type: null, sale_price: null, discount_rate: null, discount_amount: 1500, max_discount_amount: null, quota: null, sort_order: 0 }]);
        expect(log.requests[0].body.grade_rates).toEqual([
            { grade_id: 3, discount_type: 'fixed', amount: 300, max_discount_amount: 900 },
            { grade_id: 4, discount_type: 'rate', rate: 5, max_discount_amount: null },
        ]);
    });

    /**
     * @scenario case=time_sale_admin_screen_16
     *
     * @effects time_sale_admin_screen_16
     */
    it('기간이 겹치는 422 는 오류 상자에 서버 문구를 남긴다', () => {
        const save = saveListeners(layout);
        const s: RunState = { local: { form: { products: [] } }, global: {} };
        const log = run(save, s, { route: {} }, undefined, () => ({ ok: false, error: { message: '주말 세일 타임세일과 기간이 겹치는 상품이 있습니다.' } }));
        expect(s.local.errors).toEqual({ overlap: ['주말 세일 타임세일과 기간이 겹치는 상품이 있습니다.'] });
        expect(s.local.isSaving).toBe(false);
        expect(log.toasts[0].type).toBe('error');
    });

    /**
     * @scenario case=time_sale_admin_screen_17
     *
     * @effects time_sale_admin_screen_17
     */
    it('등급 추가는 고른 등급을 율 0 줄로 더하고, 표에 있는 등급은 선택지에서 빠진다', () => {
        const add = byId(gradePartial, 'time_sale_grade_add_button');
        const s: RunState = { local: { form: { grade_rates: [] }, ui: { gradeToAdd: '3' } }, global: {} };
        run(actionsFor(add, 'click'), s);
        expect(s.local.form.grade_rates).toEqual([{ grade_id: 3, discount_type: 'rate', rate: 0, max_discount_amount: null }]);
        expect(s.local.ui.gradeToAdd).toBe('');
        const select = findAll(gradePartial, (n) => n.name === 'Select' && String(n.props?.value ?? '').includes('gradeToAdd'))[0];
        const options = ev(select.props.options, { _local: s.local, memberGrades: { data: { data: [{ id: 3, localized_name: '골드' }, { id: 4, localized_name: 'VIP' }] } }, $t: (k: string) => k });
        expect(options.map((o: Json) => o.value)).toEqual(['', '4']);
    });
});

describe('타임세일 화면 식 파싱', () => {
    /**
     * @scenario case=time_sale_admin_screen_18
     *
     * @effects time_sale_admin_screen_18
     */
    it('레이아웃·조각의 모든 식이 엔진 평가기로 파싱된다', () => {
        const bad: string[] = [];
        const visit = (v: unknown): void => {
            if (typeof v === 'string') {
                for (const m of v.matchAll(/\{\{([\s\S]*?)\}\}(?!\})/g)) {
                    try {
                        parseToAstCached(m[1].replace(/^\s*raw:/, '')); // `raw:` 는 번역 면제 접두사라 식이 아니다
                    } catch (e) {
                        bad.push(m[1].slice(0, 80));
                    }
                }
            } else if (Array.isArray(v)) v.forEach(visit);
            else if (v && typeof v === 'object') Object.values(v).forEach(visit);
        };
        [listLayout, listFilter, listGrid, deleteModal, formLayout, productsPartial, gradePartial, optionsPartial, basicPartial, limitsPartial, conditionsPartial].forEach(visit);
        expect(bad).toEqual([]);
    });
});

describe('입력칸 보조 문구 위치', () => {
    /** 형제 목록에서 입력칸(Input·Select·Textarea) 바로 뒤에 오는 보조·오류 문구 Span 중 줄을 바꾸지 않는(block 이 없는) 것을 모은다. */
    const inlineHintsBesideInputs = (root: unknown): string[] => {
        const bad: string[] = [];
        findAll(root, (n) => Array.isArray(n.children)).forEach((parent) => {
            const kids = (parent.children as Json[]).filter((c) => c && typeof c === 'object');
            kids.forEach((c, i) => {
                if (i === 0 || c.name !== 'Span') return;
                const cls = String(c.props?.className ?? '');
                if (!/text-tertiary|form-hint|form-error-xs|text-xs/.test(cls)) return;
                const before = kids.slice(0, i).map((k) => k.name);
                if (!before.some((nm) => nm === 'Input' || nm === 'Select' || nm === 'Textarea')) return;
                if (!/(^|\s)ecommerce:block(\s|$)/.test(cls)) bad.push(String(c.text ?? c.props?.text ?? cls).slice(0, 60));
            });
        });
        return bad;
    };

    /**
     * @scenario case=time_sale_admin_screen_19
     *
     * @effects time_sale_admin_screen_19
     */
    it('@scenario 상품 줄의 「→ 약」 미리보기는 판매가 줄에 있고 값 칸 아래에 붙지 않는다(옆 최대 할인액 칸과 세로 정렬 유지)', () => {
        // 줄마다 반복되므로 id 는 줄 번호를 붙인다
        const line = byId(productsPartial, 'time_sale_product_price_line_{{tsp._pi}}');
        const ids = (line.children as Json[]).map((c) => c.id).filter(Boolean);
        expect(ids).toEqual(['time_sale_rate_preview_{{tsp._pi}}', 'time_sale_fixed_preview_{{tsp._pi}}']);
        // 값 칸 묶음 안에는 입력칸과 저장 오류 문구만 있다(보조 문구 없음 — 오류는 틀린 줄에서만 나온다, Q17)
        const inputsWrap = findAll(productsPartial, (n) => Array.isArray(n.children) && (n.children as Json[]).some((c) => c?.name === 'Input' && String(c.props?.placeholder ?? '').includes('products.sale_price')))[0];
        expect((inputsWrap.children as Json[]).every((c) => c.name === 'Input' || String(c.props?.className ?? '').includes('ecommerce-form-error-xs'))).toBe(true);
    });

    /**
     * @scenario case=time_sale_admin_screen_20
     *
     * @effects time_sale_admin_screen_20
     */
    it('@scenario 1인 구매 한도 등 입력칸 설명·오류 문구는 칸 오른쪽이 아니라 칸 아래(block)에 놓인다', () => {
        for (const part of [limitsPartial, productsPartial, gradePartial, basicPartial, optionsPartial, conditionsPartial]) {
            expect(inlineHintsBesideInputs(part)).toEqual([]);
        }
        const perUser = byId(limitsPartial, 'time_sale_field_per_user_limit');
        const hint = (perUser.children as Json[]).find((c) => String(c.text ?? '').includes('hint.per_user_limit'));
        expect(String(hint?.props?.className)).toContain('ecommerce:block');
    });
});

describe('상품별 할인 방식', () => {
    const layout = formLayout as Json;

    /**
     * @scenario case=time_sale_form_line_type_select
     *
     * @effects form_line_type_selectable
     */
    it('줄마다 방식 선택칸이 있고, 고르면 그 줄 방식만 바뀌며 값 칸·미리보기·저장 본문이 줄 방식을 따른다', () => {
        const select = byId(productsPartial, 'time_sale_line_type_{{tsp._pi}}');
        expect(select.name).toBe('Select');
        const values = (ev(select.props.options, { $t: (k: string) => k }) as Json[]).map((o) => o.value);
        expect(values).toEqual(['', 'price', 'rate', 'fixed']);

        const s: RunState = { local: { form: { discount_type: 'rate', products: [{ product_id: 1, discount_rate: 10 }, { product_id: 2, discount_rate: 20 }] } }, global: {} };
        run(actionsFor(select, 'change'), s, { tsp: { product_id: 2, _pi: 1 }, $event: { target: { value: 'fixed' } } });
        expect(s.local.form.products).toEqual([{ product_id: 1, discount_rate: 10 }, { product_id: 2, discount_rate: 20, discount_type: 'fixed' }]);
        run(actionsFor(select, 'change'), s, { tsp: { product_id: 2, _pi: 1 }, $event: { target: { value: '' } } });
        expect(s.local.form.products[1].discount_type).toBeNull();

        // 값 칸은 줄 방식(_lt)으로 고른다 — 세일 방식이 정율이어도 정액 줄은 정액 칸
        const inputs = findAll(productsPartial, (n) => n.name === 'Input' && /products\.(sale_price|discount_rate|discount_amount)$/.test(String(n.props?.placeholder ?? '').replace('$t:sirsoft-ecommerce.admin.time_sale.form.', '')));
        const shown = (lt: string) => inputs.filter((n) => ev(n.if, { tsp: { _lt: lt }, _local: { form: { discount_type: 'rate' } } })).map((n) => String(n.props.placeholder).split('.').pop());
        expect(shown('fixed')).toEqual(['discount_amount']);
        expect(shown('price')).toEqual(['sale_price']);

        const save = saveListeners(layout);
        const body = run(save, {
            local: { form: { discount_type: 'rate', quota_mode: 'none', products: [
                { product_id: 1, discount_rate: '10', discount_amount: 99, max_discount_amount: '3000' },
                { product_id: 2, discount_type: 'fixed', discount_rate: 50, discount_amount: '1500' },
                { product_id: 3, discount_type: 'price', sale_price: '7000', discount_rate: 5, max_discount_amount: 100 },
            ] } },
            global: {},
        }, { route: {} }, undefined, () => ({ ok: true, response: { data: { id: 1 } } })).requests[0].body;
        expect(body.products).toEqual([
            { product_id: 1, discount_type: null, sale_price: null, discount_rate: 10, discount_amount: null, max_discount_amount: 3000, quota: null, sort_order: 0 },
            { product_id: 2, discount_type: 'fixed', sale_price: null, discount_rate: null, discount_amount: 1500, max_discount_amount: null, quota: null, sort_order: 1 },
            { product_id: 3, discount_type: 'price', sale_price: 7000, discount_rate: null, discount_amount: null, max_discount_amount: null, quota: null, sort_order: 2 },
        ]);
    });

    /**
     * @scenario case=time_sale_form_line_type_select
     *
     * @effects form_line_type_selectable
     */
    it('수정·복사 진입은 줄 방식을 다시 채우고, 상품 찾기로 담은 줄은 방식 없음(null)으로 시작한다', () => {
        const container = byId(layout, 'time_sale_form_container');
        const s: RunState = { local: { form: { products: [] } }, global: {} };
        run(listenersFor(container, 'sirsoft-ecommerce:product-picker-add'), s, { _eventData: { target: 'time_sale_products', items: [{ product_id: 9 }] } });
        expect(s.local.form.products[0].discount_type).toBeNull();
        const inits = JSON.stringify(layout).match(/discount_type: p\.discount_type \?\? null/g) ?? [];
        expect(inits).toHaveLength(2);
    });

    /**
     * @scenario case=time_sale_form_bulk_line_type
     *
     * @effects form_bulk_applies_line_type
     */
    it('일괄 적용은 고른 방식을 체크한 줄에 지정하고(기본 방식 따름 = null), 값은 그 줄 방식 칸에 채운다', () => {
        const apply = byId(productsPartial, 'time_sale_bulk_apply');
        const bulkType = byId(productsPartial, 'time_sale_bulk_type');
        expect((ev(bulkType.props.options, { $t: (k: string) => k }) as Json[]).map((o) => o.value)).toEqual(['', 'inherit', 'price', 'rate', 'fixed']);

        const s: RunState = { local: { form: { discount_type: 'rate', products: [{ product_id: 1 }, { product_id: 2, discount_type: 'price' }, { product_id: 3 }] }, ui: { productChecks: [1, 2], bulkType: 'fixed', bulkValue: '1200' } }, global: {} };
        run(actionsFor(apply, 'click'), s);
        expect(s.local.form.products).toEqual([
            { product_id: 1, discount_type: 'fixed', discount_amount: 1200 },
            { product_id: 2, discount_type: 'fixed', discount_amount: 1200 },
            { product_id: 3 },
        ]);
        // 값 없이 방식만 — 기본 방식 따름으로 되돌린다
        s.local.ui = { productChecks: [2], bulkType: 'inherit', bulkValue: '' };
        run(actionsFor(apply, 'click'), s);
        expect(s.local.form.products[1]).toEqual({ product_id: 2, discount_type: null, discount_amount: 1200 });
        // 방식만 골라도 버튼이 켜지고, 방식·값 둘 다 없으면 꺼진다
        expect(ev(apply.props.disabled, { _computed: {}, _local: { ui: { productChecks: [1], bulkType: 'rate', bulkValue: '' } } })).toBe(false);
        expect(ev(apply.props.disabled, { _computed: {}, _local: { ui: { productChecks: [1], bulkType: '', bulkValue: '' } } })).toBe(true);
    });

    /**
     * @scenario case=time_sale_form_bulk_value_label
     *
     * @effects form_bulk_value_label_follows_target_type
     */
    it('일괄 값 칸 이름은 값이 실제로 들어갈 칸을 따른다 — 「기본 방식 따름」·「그대로」는 기본 할인 방식 칸', () => {
        const bulkValue = byId(productsPartial, 'time_sale_bulk_value');
        const label = (bulkType: string, saleType: string) => {
            const ctx = { $t: (k: string) => k, _local: { ui: { bulkType }, form: { discount_type: saleType } } };
            return [ev(bulkValue.props['aria-label'], ctx), ev(bulkValue.props.placeholder, ctx)].map((v) => String(v).split('.').pop());
        };
        // 기본 방식 따름 → 적용 식이 줄 방식을 null 로 두고 기본 방식 칸에 넣으므로 칸 이름도 기본 방식
        expect(label('inherit', 'rate')).toEqual(['bulk_rate', 'bulk_rate']);
        expect(label('inherit', 'fixed')).toEqual(['bulk_amount', 'bulk_amount']);
        expect(label('inherit', 'price')).toEqual(['bulk_price', 'bulk_price']);
        // 방식을 고르면 그 방식 칸
        expect(label('fixed', 'rate')).toEqual(['bulk_amount', 'bulk_amount']);
        expect(label('price', 'rate')).toEqual(['bulk_price', 'bulk_price']);
    });
});

describe('줄 방식 유도·미리보기·등급 줄 방식 전환·읽기 전용', () => {
    // 상품 줄은 끌어 놓기 목록(sortable)이다 — 줄 원천 식은 sortable.source 에 있다(순서 끌기)
    const row = findAll(productsPartial, (n) => !!n.sortable && JSON.stringify(n.sortable).includes('_lt:'))[0];
    const rowsOf = (form: Json): Json[] => ev(row.sortable.source, { _local: { form } });

    /**
     * @scenario case=time_sale_form_line_type_select
     *
     * @effects form_line_type_selectable
     */
    it('줄 방식(_lt)은 줄이 고른 방식 → 세일 기본 방식 → 세일가 차례로 정해진다', () => {
        const products = [{ product_id: 1, discount_type: 'fixed' }, { product_id: 2, discount_type: null }, { product_id: 3 }, { product_id: 4, discount_type: 'price' }];
        expect(rowsOf({ discount_type: 'rate', products }).map((r) => [r._pi, r._lt])).toEqual([[0, 'fixed'], [1, 'rate'], [2, 'rate'], [3, 'price']]);
        expect(rowsOf({ products }).map((r) => r._lt)).toEqual(['fixed', 'price', 'price', 'price']);
        expect(rowsOf({})).toEqual([]);
    });

    /**
     * @scenario case=time_sale_form_line_type_select
     *
     * @effects form_line_type_selectable
     */
    it('할인 뒤 예상 금액은 그 줄 방식의 값이 있을 때만 보이고, 정액은 0원 아래로 내려가지 않는다', () => {
        const rate = byId(productsPartial, 'time_sale_rate_preview_{{tsp._pi}}');
        const fixed = byId(productsPartial, 'time_sale_fixed_preview_{{tsp._pi}}');
        // [보이는 미리보기, 금액] — 문구의 amount 자리 식만 떼어 계산한다
        const preview = (product: Json, saleType: string) => {
            const ctx = { tsp: rowsOf({ discount_type: saleType, products: [product] })[0] };

            return [['rate', rate], ['fixed', fixed]].filter(([, n]) => ev((n as Json).if, ctx)).map(([k, n]) => [k, ev(String((n as Json).text).split('|amount=')[1], ctx)]);
        };
        expect(preview({ selling_price: 19900, discount_rate: 15, discount_amount: 3000 }, 'rate')).toEqual([['rate', '16,915']]);
        expect(preview({ selling_price: 19900, discount_rate: 15, discount_amount: 3000, discount_type: 'fixed' }, 'rate')).toEqual([['fixed', '16,900']]);
        expect(preview({ selling_price: 2000, discount_amount: 3000 }, 'fixed')).toEqual([['fixed', '0']]);
        // 최대 할인액이 있으면 그만큼만 깎인다(비우거나 0 이면 무제한) — 저장 뒤 실제 판매가와 같은 셈
        expect(preview({ selling_price: 20000, discount_rate: 15, max_discount_amount: 2500 }, 'rate')).toEqual([['rate', '17,500']]);
        expect(preview({ selling_price: 20000, discount_rate: 15, max_discount_amount: 5000 }, 'rate')).toEqual([['rate', '17,000']]);
        expect(preview({ selling_price: 20000, discount_rate: 15, max_discount_amount: 0 }, 'rate')).toEqual([['rate', '17,000']]);
        expect(preview({ selling_price: 20000, discount_amount: 3000, max_discount_amount: '1000.00' }, 'fixed')).toEqual([['fixed', '19,000']]);
        // 세일가 줄·값 없는 줄·판매가를 모르는 줄에는 없다
        expect(preview({ selling_price: 19900, discount_rate: 15, discount_type: 'price' }, 'rate')).toEqual([]);
        expect(preview({ selling_price: 19900, discount_rate: null }, 'rate')).toEqual([]);
        expect(preview({ selling_price: null, discount_amount: 3000 }, 'fixed')).toEqual([]);
    });

    /**
     * @scenario case=time_sale_admin_screen_17
     *
     * @effects time_sale_admin_screen_17
     */
    it('등급 줄 방식을 바꾸면 값이 0 으로 돌아가고 최대 할인액과 다른 줄은 남는다', () => {
        const select = byId(gradePartial, 'time_sale_grade_type_{{gr.grade_id}}');
        const s: RunState = { local: { form: { grade_rates: [{ grade_id: 3, discount_type: 'rate', rate: 5, max_discount_amount: 900 }, { grade_id: 4, discount_type: 'rate', rate: 7, max_discount_amount: null }] } }, global: {} };
        run(actionsFor(select, 'change'), s, { gr: { grade_id: 3, _gi: 0 }, $event: { target: { value: 'fixed' } } });
        expect(s.local.form.grade_rates).toEqual([{ grade_id: 3, discount_type: 'fixed', amount: 0, max_discount_amount: 900 }, { grade_id: 4, discount_type: 'rate', rate: 7, max_discount_amount: null }]);
        run(actionsFor(select, 'change'), s, { gr: { grade_id: 3, _gi: 0 }, $event: { target: { value: 'rate' } } });
        expect(s.local.form.grade_rates[0]).toEqual({ grade_id: 3, discount_type: 'rate', rate: 0, max_discount_amount: 900 });
    });

    /**
     * @scenario case=time_sale_admin_screen_10
     *
     * @effects time_sale_admin_screen_10
     */
    it('읽기 전용이면 상품 카드와 등급 표의 입력칸이 모두 잠기고 등급 추가 줄이 사라진다', () => {
        const addRow = byId(gradePartial, 'time_sale_grade_add_row');
        const inAddRow = new Set(findAll(addRow, () => true));
        const controls = [productsPartial, gradePartial].flatMap((root) => findAll(root, (n) => ['Input', 'Select', 'RadioGroup'].includes(n.name))).filter((n) => !inAddRow.has(n));
        expect(controls.length).toBeGreaterThan(10);
        const unlocked = controls.filter((n) => !ev(n.props?.disabled, { _computed: { isReadOnly: true }, _local: { form: {}, ui: {} } }));
        expect(unlocked.map((n) => n.id ?? n.props?.placeholder ?? n.props?.name ?? n.name)).toEqual([]);
        expect(ev(addRow.if, { _computed: { isReadOnly: true } })).toBe(false);
        expect(ev(addRow.if, { _computed: { isReadOnly: false } })).toBe(true);
    });
});
