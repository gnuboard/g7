/**
 * @file adminExhibitionDiscount.test.tsx
 * @description 관리자 기획전 폼 — 기획전 할인 카드와 묶음별 할인 덮어쓰기
 *
 * - 잠금: 폼 읽기 전용이거나 할인 편집 권한(can_edit_discount)이 없으면 카드·공통 조건·묶음 덮어쓰기가 잠긴다
 * - 수정 진입·저장 응답: API 모양(discount.rates[{grade_id, discount_type, rate|amount, max_discount_amount}] — 옛 {grade_id, rate} 는 율·rounding{통화:{unit,method}}·sections[].discount)을
 *   화면 모양(rate_map·rounding_unit/method·form.conditions·sections[].discount.override)으로 옮긴다
 * - 저장 본문: 화면 모양을 API 모양으로 되돌리고(비운 칸은 빼고, 기본 줄 = grade_id null), 권한이 없으면 할인 키를 싣지 않는다
 * - 카드 상호작용: 할인율 칸·사용 스위치·묶음 덮어쓰기 스위치가 폼 값을 고친다
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect } from 'vitest';
import formLayout from '../../../layouts/admin/admin_ecommerce_exhibition_form.json';
import discountCard from '../../../layouts/admin/partials/admin_ecommerce_exhibition_form/_partial_discount.json';
import productsSection from '../../../layouts/admin/partials/admin_ecommerce_exhibition_form/_section_products.json';
import { actionsFor, byId, ev, findAll, helpers, run, type Json, type RunState } from '../utils/layoutActionRunner';

const layout = formLayout as Json;
const card = discountCard as Json;
const products = productsSection as Json;
const MODULES = { 'sirsoft-ecommerce': { language_currency: { default_currency: 'KRW' } } };

/** 할인 값을 실은 수정 진입 응답 */
const detail = {
    id: 501, slug: 'winter', exhibition_category_id: null, title: { ko: '윈터' }, subtitle: {}, starts_at: '', ends_at: '', after_end: 'show_ended', is_visible: true,
    images: {}, tabs: [],
    sections: [
        { key: '12', id: 12, tab_key: null, type: 'products', title: {}, initial_count: 10, products: [{ product_id: 5 }], coupons: [], images: {}, discount: { override: true, is_active: true, rates: [{ grade_id: null, rate: 7 }, { grade_id: 3, rate: 12 }] } },
        { key: '13', id: 13, tab_key: null, type: 'products', title: {}, initial_count: 10, products: [], coupons: [], images: {}, discount: null },
    ],
    discount: {
        override: false, is_active: true, rates: [{ grade_id: null, rate: 5 }, { grade_id: 3, rate: 10 }], period_mode: 'custom', starts_at: '2026-12-20T00:00', ends_at: '2026-12-31T23:59',
        conditions: { min_amount: 30000 }, exclusive: false, coupon_blocked: true, rounding: { KRW: { unit: '10', method: 'round' } },
    },
    can_edit_discount: true,
};

const saveBody = (form: Json, computed: Json, routeId = '501'): Json => {
    const save = byId(layout, 'footer_save_button');
    const apiCall = findAll(save.actions, (n) => n.handler === 'apiCall')[0];

    return ev(apiCall.params.body, { ...helpers(), route: { id: routeId }, _computed: computed, _global: { modules: MODULES }, _local: { form, ui: { imageTempKey: 'i', contentMediaTempKey: 'c' } } });
};

describe('기획전 할인 잠금', () => {
    const computed = layout.computed;

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_card_wired
    it('폼 읽기 전용이거나 할인 편집 권한이 없으면 잠기고, 공통 조건 조각도 같은 잠금을 쓴다', () => {
        const ro = (route: Json, extra: Json) => ev(computed.discountReadOnly, { ...helpers(), route, _computed: { isReadOnly: false }, ...extra });
        expect(ro({ id: '1' }, { exhibition: { data: { can_edit_discount: true } } })).toBe(false);
        expect(ro({ id: '1' }, { exhibition: { data: { can_edit_discount: false } } })).toBe(true);
        expect(ro({}, { exhibition_abilities: { data: { abilities: { can_create: true } } } })).toBe(true);
        expect(ro({}, { exhibition_abilities: { data: { abilities: { can_edit_discount: true } } } })).toBe(false);
        expect(ev(computed.discountReadOnly, { ...helpers(), route: { id: '1' }, _computed: { isReadOnly: true }, exhibition: { data: { can_edit_discount: true } } })).toBe(true);
        expect(computed.conditionsReadOnly).toContain('_computed.discountReadOnly');
        expect(ev(computed.discountBaseCurrency, { _global: { modules: MODULES } })).toBe('KRW');
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_card_wired
    it('권한이 없을 때만 읽기 전용 안내가 보인다(폼 전체가 읽기 전용이면 안내하지 않는다)', () => {
        const notice = byId(card, 'exhibition_discount_readonly_notice');
        expect(ev(notice.if, { _computed: { discountReadOnly: true, isReadOnly: false } })).toBe(true);
        expect(ev(notice.if, { _computed: { discountReadOnly: true, isReadOnly: true } })).toBe(false);
        expect(ev(notice.if, { _computed: { discountReadOnly: false, isReadOnly: false } })).toBe(false);
    });
});

describe('기획전 할인 불러오기', () => {
    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_card_wired
    it('수정 진입 응답을 화면 모양으로 옮긴다 — 기본 줄은 base, 끝자리는 기준통화 항목, 조건은 form.conditions, 묶음은 override', () => {
        const ds = layout.data_sources.find((d: Json) => d.id === 'exhibition');
        const form = ev(ds.initLocal.form, { ...helpers(), data: detail, _global: { modules: MODULES } });
        expect(form.discount).toEqual({
            is_active: true, rate_map: { base: '5', 3: '10' }, type_map: { base: 'rate', 3: 'rate' }, max_map: { base: '', 3: '' },
            period_mode: 'custom', starts_at: '2026-12-20T00:00', ends_at: '2026-12-31T23:59',
            exclusive: false, coupon_blocked: true, rounding_unit: '10', rounding_method: 'round',
        });
        expect(form.conditions).toEqual({ min_amount: 30000 });
        expect(form.sections[0].discount).toMatchObject({ override: true, rate_map: { base: '7', 3: '12' } });
        expect(form.sections[1].discount).toMatchObject({ override: false, rate_map: {} });
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_card_wired
    it('정액 줄은 금액을 값 칸에, 방식·최대 할인액을 type_map·max_map 에 되살린다 — 옛 {grade_id, rate} 줄은 율', () => {
        const ds = layout.data_sources.find((d: Json) => d.id === 'exhibition');
        const discount = { ...detail.discount, rates: [{ grade_id: null, rate: 5 }, { grade_id: 3, discount_type: 'fixed', amount: 2000, max_discount_amount: 5000 }] };
        const form = ev(ds.initLocal.form, { ...helpers(), data: { ...detail, discount }, _global: { modules: MODULES } });
        expect(form.discount).toMatchObject({ rate_map: { base: '5', 3: '2000' }, type_map: { base: 'rate', 3: 'fixed' }, max_map: { base: '', 3: '5000' } });
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_card_wired
    it('할인 값이 없는 기획전은 꺼진 기본값(중복 적용 불가 켬·기획전 기간 따름)으로 시작한다', () => {
        const ds = layout.data_sources.find((d: Json) => d.id === 'exhibition');
        const form = ev(ds.initLocal.form, { ...helpers(), data: { ...detail, discount: null }, _global: { modules: MODULES } });
        expect(form.discount).toMatchObject({ is_active: false, rate_map: {}, period_mode: 'follow', exclusive: true, coupon_blocked: false, rounding_unit: '', rounding_method: 'floor' });
        expect(form.conditions).toBeNull();
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_card_wired
    it('등록 진입 기본값에 꺼진 할인과 빈 조건이 들어간다', () => {
        const init = (Array.isArray(layout.init_actions) ? layout.init_actions : [layout.init_actions]);
        const s: RunState = { local: {}, global: {} };
        run(init, s, { route: {} });
        expect(s.local.form.discount).toMatchObject({ is_active: false, period_mode: 'follow', exclusive: true, coupon_blocked: false });
        expect(s.local.form.conditions).toBeNull();
    });
});

describe('기획전 할인 저장 본문', () => {
    const form = {
        slug: 'winter', title: {}, subtitle: {}, use_tabs: false, tabs: [], section_contents: {},
        sections: [
            { key: '12', tab_key: null, type: 'products', title: {}, initial_count: 10, products: [{ product_id: 5 }], coupons: [], discount: { override: true, rate_map: { base: '7', 3: '' } } },
            { key: '13', tab_key: null, type: 'products', title: {}, initial_count: 10, products: [], coupons: [], discount: { override: false, rate_map: { base: '9' } } },
            { key: '14', tab_key: null, type: 'content', title: {}, products: [], coupons: [] },
        ],
        discount: { is_active: true, rate_map: { base: '5', 3: '10', 4: '' }, period_mode: 'follow', starts_at: '2026-01-01T00:00', ends_at: '', exclusive: true, coupon_blocked: false, rounding_unit: '10', rounding_method: 'ceil' },
        conditions: { min_quantity: 2 },
    };

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_saved
    it('권한이 있으면 discount 를 API 모양으로 싣는다 — 비운 칸은 빼고 기본 줄은 grade_id null, 기간을 따르면 일시는 null', () => {
        const body = saveBody(form, { discountReadOnly: false, discountBaseCurrency: 'KRW' });
        expect(body.discount).toEqual({
            is_active: true,
            rates: [
                { grade_id: null, discount_type: 'rate', rate: 5, max_discount_amount: null },
                { grade_id: 3, discount_type: 'rate', rate: 10, max_discount_amount: null },
            ],
            period_mode: 'follow', starts_at: null, ends_at: null,
            conditions: { min_quantity: 2 }, exclusive: true, coupon_blocked: false, rounding: { KRW: { unit: '10', method: 'ceil' } },
        });
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_saved
    it('줄마다 율·정액을 섞어 싣는다 — 정액 줄은 amount, 최대 할인액은 숫자(비우면 null)', () => {
        const mixed = { ...form, discount: { ...form.discount, type_map: { 3: 'fixed' }, max_map: { base: '', 3: '5000' }, rate_map: { base: '5', 3: '2000' } } };
        const body = saveBody(mixed, { discountReadOnly: false, discountBaseCurrency: 'KRW' });
        expect(body.discount.rates).toEqual([
            { grade_id: null, discount_type: 'rate', rate: 5, max_discount_amount: null },
            { grade_id: 3, discount_type: 'fixed', amount: 2000, max_discount_amount: 5000 },
        ]);
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_saved
    it('묶음 덮어쓰기는 상품 묶음만 — 켜면 기본 할인 설정에 묶음 표를 얹어 override:true, 끄면 null(해제), 다른 종류는 키 없음', () => {
        const body = saveBody(form, { discountReadOnly: false, discountBaseCurrency: 'KRW' });
        expect(body.sections[0].discount).toMatchObject({ override: true, is_active: true, rates: [{ grade_id: null, rate: 7 }], period_mode: 'follow', conditions: { min_quantity: 2 } });
        expect(body.sections[1].discount).toBeNull();
        expect(body.sections[2]).not.toHaveProperty('discount');
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_saved
    it('직접 정한 기간은 일시를 싣고, 끝자리 단위를 비우면 rounding 은 null', () => {
        const body = saveBody({ ...form, discount: { ...form.discount, period_mode: 'custom', ends_at: '2026-02-01T00:00', rounding_unit: '' } }, { discountReadOnly: false, discountBaseCurrency: 'KRW' });
        expect(body.discount).toMatchObject({ period_mode: 'custom', starts_at: '2026-01-01T00:00', ends_at: '2026-02-01T00:00', rounding: null });
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_saved
    it('할인 편집 권한이 없으면 discount·sections[].discount 키를 싣지 않는다(다른 운영자의 할인을 지우지 않게)', () => {
        const body = saveBody(form, { discountReadOnly: true, discountBaseCurrency: 'KRW' });
        expect(body).not.toHaveProperty('discount');
        body.sections.forEach((s: Json) => expect(s).not.toHaveProperty('discount'));
    });
});

describe('기획전 할인 카드 상호작용', () => {
    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_card_wired
    it('사용 스위치·기본 줄·등급 줄 할인율이 form.discount 를 고친다', () => {
        const s: RunState = { local: { form: { discount: { is_active: false, rate_map: { base: '5' } } } }, global: {} };
        run(actionsFor(byId(card, 'exhibition_discount_active_toggle'), 'change'), s, { $event: { target: { checked: true } } });
        run(actionsFor(byId(card, 'exhibition_discount_rate_base_input'), 'change'), s, { $event: { target: { value: '8' } } });
        run(actionsFor(byId(card, 'exhibition_discount_rate_grade_input_{{grade.id}}'), 'change'), s, { grade: { id: 3 }, $event: { target: { value: '15' } } });
        expect(s.local.form.discount.is_active).toBe(true);
        expect(s.local.form.discount.rate_map).toEqual({ base: '8', 3: '15' });
        expect(s.local.hasChanges).toBe(true);
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_card_wired
    it('등급 줄은 등급 목록 데이터소스로 반복하고, 등급 목록을 못 받으면 기본 줄만 남는다', () => {
        const ds = layout.data_sources.find((d: Json) => d.id === 'memberGrades');
        expect(ds.endpoint).toBe('/api/modules/sirsoft-ecommerce/admin/member-grades');
        const gradeRow = findAll(card, (n) => !!n.iteration && String(n.iteration.source).includes('memberGrades'))[0];
        expect(ev(gradeRow.iteration.source, { memberGrades: null })).toEqual([]);
        expect(ev(gradeRow.iteration.source, { memberGrades: { data: { data: [{ id: 3 }] } } })).toEqual([{ id: 3 }]);
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_card_wired
    it('묶음 덮어쓰기 스위치를 켜면 그 구역에만 override 가 서고 표가 보인다', () => {
        const section = byId(products, 'exhibition_section_discount');
        const toggle = findAll(section, (n) => n.name === 'Toggle')[0];
        const s: RunState = { local: { form: { sections: [{ key: 'a', type: 'products' }, { key: 'b', type: 'products' }] } }, global: {} };
        run(actionsFor(toggle, 'change'), s, { sec: { key: 'a', _vi: 0 }, $event: { target: { checked: true } } });
        expect(s.local.form.sections[0].discount).toEqual({ override: true, rate_map: {}, type_map: {}, max_map: {} });
        expect(s.local.form.sections[1]).not.toHaveProperty('discount');
        const table = findAll(section, (n) => typeof n.if === 'string' && n.if.includes('override'))[0];
        expect(ev(table.if, { sec: s.local.form.sections[0] })).toBe(true);
        expect(ev(table.if, { sec: s.local.form.sections[1] })).toBe(false);
    });
});

describe('기획전 할인 방식 전환·최대 할인액·읽기 전용', () => {
    const section = byId(products, 'exhibition_section_discount');
    /** 묶음 표의 방식 선택칸(기본 줄·등급 줄)과 값·최대 할인액 입력칸 */
    const sectionSelects = findAll(section, (n) => n.name === 'Select');
    const sectionInputs = findAll(section, (n) => n.name === 'Input');
    const start = (): RunState => ({
        local: {
            form: {
                discount: { rate_map: { base: '5', 3: '10' }, type_map: {}, max_map: { 3: '900' } },
                sections: [
                    { key: 'a', type: 'products', discount: { override: true, rate_map: { base: '7', 3: '12' }, type_map: {}, max_map: {} } },
                    { key: 'b', type: 'products', discount: { override: true, rate_map: { base: '1' }, type_map: {}, max_map: {} } },
                ],
            },
        },
        global: {},
    });
    const at = (value: string): Json => ({ ...helpers(), grade: { id: 3, name: { ko: '골드' } }, sec: { key: 'a', _vi: 0 }, $event: { target: { value } } });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_type_switch_clears_value
    it('기본·등급 줄의 방식을 바꾸면 그 줄 값만 비우고 나머지 줄·최대 할인액은 남긴다(5%가 5원으로 뒤바뀌지 않게)', () => {
        const s = start();
        run(actionsFor(byId(card, 'exhibition_discount_type_base'), 'change'), s, at('fixed'));
        expect(s.local.form.discount).toEqual({ rate_map: { base: '', 3: '10' }, type_map: { base: 'fixed' }, max_map: { 3: '900' } });
        run(actionsFor(byId(card, 'exhibition_discount_type_grade_{{grade.id}}'), 'change'), s, at('fixed'));
        expect(s.local.form.discount).toEqual({ rate_map: { base: '', 3: '' }, type_map: { base: 'fixed', 3: 'fixed' }, max_map: { 3: '900' } });
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_type_switch_clears_value
    it('묶음 표도 그 구역·그 줄의 값만 비우고 다른 구역은 그대로다', () => {
        expect(sectionSelects).toHaveLength(2);
        const s = start();
        run(actionsFor(sectionSelects[0], 'change'), s, at('fixed'));
        expect(s.local.form.sections[0].discount).toMatchObject({ type_map: { base: 'fixed' }, rate_map: { base: '', 3: '12' } });
        run(actionsFor(sectionSelects[1], 'change'), s, at('fixed'));
        expect(s.local.form.sections[0].discount).toMatchObject({ type_map: { base: 'fixed', 3: 'fixed' }, rate_map: { base: '', 3: '' } });
        expect(s.local.form.sections[1].discount).toEqual({ override: true, rate_map: { base: '1' }, type_map: {}, max_map: {} });
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_type_switch_clears_value
    it('최대 할인액 칸은 그 줄의 max_map 만 고치고, 정액 줄의 값 칸은 100 상한이 없다', () => {
        const s = start();
        run(actionsFor(byId(card, 'exhibition_discount_max_base'), 'change'), s, at('5000'));
        run(actionsFor(byId(card, 'exhibition_discount_max_grade_{{grade.id}}'), 'change'), s, at(''));
        expect(s.local.form.discount.max_map).toEqual({ base: '5000', 3: '' });
        expect(s.local.form.discount.rate_map).toEqual({ base: '5', 3: '10' });

        const value = byId(card, 'exhibition_discount_rate_base_input');
        const max = (type?: string) => ev(value.props.max, { _local: { form: { discount: { type_map: { base: type } } } } });
        expect([max(undefined), max('rate'), max('fixed')]).toEqual([100, 100, undefined]);
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_card_wired
    it('읽기 전용이면 카드와 묶음 덮어쓰기의 모든 입력칸이 잠기고, 아니면 모두 열린다', () => {
        const controls = [card, section].flatMap((root) => findAll(root, (n) => ['Input', 'Select', 'Toggle', 'RadioGroup'].includes(n.name)));
        expect(controls.length).toBeGreaterThan(12);
        expect(sectionInputs).toHaveLength(4);
        const locked = (discountReadOnly: boolean) => controls.map((n) => !!ev(n.props?.disabled, { ...helpers(), _computed: { discountReadOnly }, _local: start().local, grade: { id: 3 }, sec: { key: 'a', _vi: 0 } }));
        expect(locked(true)).toEqual(controls.map(() => true));
        expect(locked(false)).toEqual(controls.map(() => false));
    });
});

describe('기획전 할인 — 저장하면 빠지는 줄 확인 (N5)', () => {
    const dropped = (form: Json, saved: Json = detail, readOnly = false) => ev(layout.computed.discountDroppedRows, {
        ...helpers(), route: { id: '501' }, _computed: { discountReadOnly: readOnly }, _local: { form },
        exhibition: { data: saved }, memberGrades: { data: { data: [{ id: 3, localized_name: '골드' }, { id: 4, localized_name: '실버' }] } },
    });
    const base = (discount: Json, sections: Json[] = []): Json => ({ discount: { is_active: true, rate_map: {}, type_map: {}, max_map: {}, ...discount }, sections });
    const confirmOf = () => {
        const save = byId(layout, 'footer_save_button');
        const seq = findAll(save.actions, (n) => n.handler === 'sequence')[0];
        expect(seq).toBeTruthy();
        return seq.confirm as string;
    };

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_drop_confirm
    it('저장돼 있던 등급 줄을 비우면 그 등급 이름을 모은다 — 값이 남은 줄은 빼지 않는다', () => {
        expect(dropped(base({ rate_map: { base: '5', '3': '' } })).grades).toEqual(['골드']);
        expect(dropped(base({ rate_map: { base: '5', '3': '10' } })).grades).toEqual([]);
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_drop_confirm
    it('최대 할인액만 남긴 등급 줄도 빠지는 줄로 센다(새 기획전 포함)', () => {
        expect(dropped(base({ rate_map: { base: '5' }, max_map: { '4': '3000' } }), {}).grades).toEqual(['실버']);
        expect(dropped(base({ rate_map: { base: '5' }, max_map: { '4': '' } }), {}).grades).toEqual([]);
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_drop_confirm
    it('할인을 켰는데 값이 하나도 없거나, 따로 정한 구역 표가 비었으면 allEmpty', () => {
        expect(dropped(base({ rate_map: {} }), {}).allEmpty).toBe(true);
        expect(dropped(base({ is_active: false, rate_map: {} }), {}).allEmpty).toBe(false);
        const sec = { key: '12', type: 'products', discount: { override: true, rate_map: { base: '' }, max_map: {} } };
        const r = dropped(base({ rate_map: { base: '5', '3': '10' } }, [sec]));
        expect(r.allEmpty).toBe(true);
        expect(r.grades).toEqual(['골드']); // 저장돼 있던 구역 12 의 골드 줄
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_drop_confirm_after_save
    it('같은 화면에서 다시 저장하면 방금 저장한 값과 비교한다 — 수정 성공이 응답을 savedExhibition 에 두고 계산값이 그것을 먼저 읽는다(18차 R18-C1)', () => {
        const save = byId(layout, 'footer_save_button');
        const call = findAll(save.actions, (n) => n.handler === 'apiCall')[0];
        const keep = (call.onSuccess as Json[]).find((a) => a.handler === 'setState' && a.params?.savedExhibition !== undefined);
        expect(keep?.if).toBe('{{!!route.id}}');
        expect(ev(keep!.params.savedExhibition, { response: { data: { id: 501, discount: { rates: [{ grade_id: 4 }] } } } })).toEqual({ id: 501, discount: { rates: [{ grade_id: 4 }] } });
        // 데이터 소스(처음 받은 값)에는 실버 줄이 없지만 방금 저장한 응답에는 있다 — 비우면 묻는다
        const form = base({ rate_map: { base: '5', '3': '10', '4': '' } });
        const at = (savedExhibition?: Json) => ev(layout.computed.discountDroppedRows, {
            ...helpers(), route: { id: '501' }, _computed: { discountReadOnly: false }, _local: { form, savedExhibition },
            exhibition: { data: { discount: { rates: [{ grade_id: 3 }] } } }, memberGrades: { data: { data: [{ id: 3, localized_name: '골드' }, { id: 4, localized_name: '실버' }] } },
        });
        expect(at().grades).toEqual([]);
        expect(at({ discount: { rates: [{ grade_id: 4 }] } }).grades).toEqual(['실버']);
        // 방금 지운 골드 줄은 다시 묻지 않는다
        expect(ev(layout.computed.discountDroppedRows, {
            ...helpers(), route: { id: '501' }, _computed: { discountReadOnly: false }, _local: { form: base({ rate_map: { base: '5' } }), savedExhibition: { discount: { rates: [] } } },
            exhibition: { data: { discount: { rates: [{ grade_id: 3 }] } } }, memberGrades: { data: { data: [{ id: 3, localized_name: '골드' }] } },
        }).grades).toEqual([]);
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_drop_confirm
    it('할인 편집 권한이 없으면 묻지 않는다(할인 키를 싣지 않으므로)', () => {
        expect(dropped(base({ rate_map: {} }), detail, true)).toEqual({ grades: [], allEmpty: false });
    });

    // @scenario case=admin_exhibition_discount
    // @effects exhibition_discount_drop_confirm
    it('저장 단추는 빠지는 줄·빈 할인이 있을 때만 확인 문구를 내고, 없으면 빈 문구(묻지 않음)', () => {
        const msg = (rows: Json) => ev(confirmOf(), { ...helpers(), _computed: { discountDroppedRows: rows } });
        expect(msg({ grades: [], allEmpty: false })).toBe('');
        const one = msg({ grades: ['골드', '실버'], allEmpty: false });
        expect(one).toContain('sirsoft-ecommerce.admin.exhibition.discount.confirm_drop_rows|{"grades":"골드, 실버"}');
        expect(one).toContain('sirsoft-ecommerce.admin.exhibition.discount.confirm_save_anyway');
        const both = msg({ grades: ['골드'], allEmpty: true });
        expect(both).toContain('confirm_all_empty');
        expect(both).toContain('confirm_drop_rows');
    });
});
