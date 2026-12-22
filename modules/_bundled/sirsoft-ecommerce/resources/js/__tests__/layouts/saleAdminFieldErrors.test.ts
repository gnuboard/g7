// e2e:allow 구운 레이아웃의 오류 자리·불러오기 식만 잠근다 — 실제 저장 실패 화면은 부채 처리 브라우저 실측이 덮는다
/**
 * @file saleAdminFieldErrors.test.ts
 * @description 타임세일·기획전·등급 폼의 저장 오류 문구는 그 입력칸 바로 아래에 나오고, 최대 할인액 0 은 빈칸으로 보인다
 *
 * - 타임세일 상품 줄: 값·최대 할인액·수량 오류는 각 칸 아래, 상품 중복·없음 오류는 상품 정보 아래
 * - 타임세일 등급 추가 할인 줄·기획전 등급별 할인 표(기획전 기본·묶음): 줄 번호가 아니라 그 등급의 칸 아래
 * - 등급 폼 배송비 기준 금액: 기준 금액 칸 바로 아래(「해외 배송」 체크보다 앞)
 * - 저장값 0 인 최대 할인액은 무제한이므로 불러올 때 빈칸이 된다
 * - 나뉜 주문 줄의 할인 내역 펼침은 「주문 당시 전체 기준」 이라고 적는다 (Q16)
 *
 * @scenario-manifest tests/scenarios/sale-admin-field-errors.yaml
 *
 * @vitest-environment jsdom
 */
import { describe, expect, it } from 'vitest';
import timeSaleForm from '../../../layouts/admin/admin_ecommerce_time_sale_form.json';
import timeSaleProducts from '../../../layouts/admin/partials/admin_ecommerce_time_sale_form/_partial_products.json';
import timeSaleGrades from '../../../layouts/admin/partials/admin_ecommerce_time_sale_form/_partial_grade_rates.json';
import exhibitionForm from '../../../layouts/admin/admin_ecommerce_exhibition_form.json';
import exhibitionDiscount from '../../../layouts/admin/partials/admin_ecommerce_exhibition_form/_partial_discount.json';
import exhibitionProducts from '../../../layouts/admin/partials/admin_ecommerce_exhibition_form/_section_products.json';
import exhibitionSections from '../../../layouts/admin/partials/admin_ecommerce_exhibition_form/_partial_sections.json';
import gradeBenefits from '../../../layouts/admin/partials/admin_ecommerce_member_grade_form/_card_benefits.json';
import couponForm from '../../../layouts/admin/admin_ecommerce_promotion_coupon_form.json';
import couponBenefit from '../../../layouts/admin/partials/admin_ecommerce_promotion_coupon_form/_partial_benefit_settings.json';
import orderInfo from '../../../layouts/admin/partials/admin_ecommerce_order_detail/_partial_order_info.json';
import koCoupon from '../../../lang/partial/ko/admin/promotion_coupon.json';
import enCoupon from '../../../lang/partial/en/admin/promotion_coupon.json';
import koOrder from '../../../lang/partial/ko/admin/order.json';
import enOrder from '../../../lang/partial/en/admin/order.json';
import { actionsFor, byId, ev, findAll, helpers, run, type Json, type RunState } from '../utils/layoutActionRunner';
import { initStateOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

const ctx = (extra: Json = {}) => ({ ...helpers(), _global: {}, _computed: {}, _local: {}, ...extra });

/** 지금 보이는 오류 문구 노드의 부모 — 어느 칸 아래에 붙는지 본다 */
const shownErrors = (root: Json, context: Json): Array<{ parent: Json; text: string }> =>
    findAll(root, (n) => Array.isArray(n.children))
        .flatMap((parent) => (parent.children as Json[])
            .filter((c) => String(c?.props?.className ?? '').includes('ecommerce-form-error-xs') && typeof c.if === 'string' && !!ev(c.if, context))
            .map((c) => ({ parent, text: String(ev(c.text, context)) })));

/** 부모 묶음 안의 입력·선택칸 이름표(마지막 낱말) */
const fieldsIn = (parent: Json, context: Json): string[] =>
    findAll(parent, (n) => (n.name === 'Input' || n.name === 'Select') && (n.if === undefined || !!ev(n.if, context)))
        .map((n) => String(n.props?.['aria-label'] ?? n.props?.id ?? n.id ?? ''));

describe('타임세일 상품 줄 오류', () => {
    const at = (errors: Json, lt = 'fixed') => ctx({ tsp: { _pi: 1, _lt: lt, product_id: 5, name: '양말' }, _local: { errors, form: { quota_mode: 'limited' } } });

    // @scenario case=time_sale_product_line_errors
    // @effects time_sale_line_error_under_its_field
    it.each([
        ['discount_type', 'products.line_type', 'fixed'],
        ['discount_amount', 'products.discount_amount', 'fixed'],
        ['discount_rate', 'products.discount_rate', 'rate'],
        ['sale_price', 'products.sale_price', 'price'],
        ['max_discount_amount', 'products.max_discount_amount', 'fixed'],
        ['quota', 'products.quota', 'fixed'],
    ])('products.N.%s 오류는 그 칸 아래에만 나온다', (field, label, lt) => {
        const context = at({ [`products.1.${field}`]: ['틀림'], [`products.0.${field}`]: ['다른 줄'] }, lt);
        const errs = shownErrors(timeSaleProducts as Json, context);
        expect(errs.map((e) => e.text)).toEqual(['틀림']);
        const fields = fieldsIn(errs[0].parent, context);
        expect(fields).toHaveLength(1);
        expect(fields[0]).toContain(label);
        expect(String(errs[0].parent.props.className)).toContain('ecommerce:flex-col');
    });

    // @scenario case=time_sale_product_line_errors
    // @effects time_sale_product_id_error_in_product_cell
    it('상품 중복·없음(products.N.product_id) 오류는 그 줄의 상품 정보 아래에 나온다', () => {
        const context = at({ 'products.1.product_id': ['중복'] });
        const errs = shownErrors(timeSaleProducts as Json, context);
        expect(errs.map((e) => e.text)).toEqual(['중복']);
        expect(findAll(errs[0].parent, (n) => n.id === 'time_sale_product_price_line_{{tsp._pi}}')).toHaveLength(1);
    });
});

describe('타임세일 등급 추가 할인 줄 오류', () => {
    // @scenario case=time_sale_grade_line_errors
    // @effects grade_line_error_under_its_field
    it.each([
        ['grade_id', null, 'rate'],
        ['discount_type', 'grade_rates.type', 'rate'],
        ['rate', 'grade_rates.rate', 'rate'],
        ['amount', 'grade_rates.amount', 'fixed'],
        ['max_discount_amount', 'grade_rates.max_discount_amount', 'fixed'],
    ])('grade_rates.N.%s 오류는 그 칸 아래에 나온다', (field, label, type) => {
        const context = ctx({ gr: { _gi: 0, _name: '골드', grade_id: 3, discount_type: type }, _local: { errors: { [`grade_rates.0.${field}`]: ['틀림'], [`grade_rates.1.${field}`]: ['다른 줄'] } } });
        const errs = shownErrors(timeSaleGrades as Json, context);
        expect(errs.map((e) => e.text)).toEqual(['틀림']);
        expect(errs[0].parent.name).toBe('Td');
        if (label) expect(fieldsIn(errs[0].parent, context)[0]).toContain(label);
    });
});

describe('기획전 등급별 할인 표 오류', () => {
    const form = {
        discount: { rate_map: { 3: '120', base: '5', 4: '' }, type_map: {}, max_map: {} },
        sections: [
            { key: '11', type: 'content' },
            { key: '12', type: 'products', discount: { override: true, rate_map: { 3: '7', 5: '130' }, type_map: {}, max_map: {} } },
        ],
    };
    const fail = (errors: Json): Json => {
        const s: RunState = { local: { form }, global: {} };
        run(actionsFor(byId(exhibitionForm as Json, 'footer_save_button'), 'click'), s, { route: { id: '1' }, _computed: { discountReadOnly: false, discountBaseCurrency: 'KRW' } }, undefined, () => ({ ok: false, error: { errors, message: '확인하세요' } }));

        return s.local;
    };

    // @scenario case=exhibition_discount_errors
    // @effects exhibition_rate_error_mapped_to_grade
    it('보낸 줄 번호를 등급으로 되짚어 그 등급의 값·최대 할인액 칸 아래에 보인다 — 비운 등급은 번호에 끼지 않는다', () => {
        // 보낸 순서: base(0) → 3(1). 4 는 비어 있어 보내지 않는다
        const local = fail({ 'discount.rates.1.rate': ['100 이하'], 'discount.rates.0.max_discount_amount': ['숫자'] });
        const grade = (id: number) => ctx({ grade: { id, localized_name: 'G' + id }, _local: local });
        const rows = (n: Json) => n.name === 'Tr';
        const [head, base, each] = findAll(exhibitionDiscount as Json, rows);
        expect(head).toBeTruthy();
        expect(shownErrors(base, ctx({ _local: local })).map((e) => e.text)).toEqual(['숫자']);
        expect(shownErrors(each, grade(3)).map((e) => e.text)).toEqual(['100 이하']);
        expect(shownErrors(each, grade(4))).toEqual([]);
        expect(shownErrors(each, grade(3))[0].parent.name).toBe('Td');
    });

    // @scenario case=exhibition_discount_errors
    // @effects exhibition_rate_error_mapped_to_grade
    it('묶음 표는 그 구역의 줄에만 보이고, 구역 아래 오류 목록에는 되풀이하지 않는다', () => {
        const local = fail({ 'sections.1.discount.rates.1.amount': ['금액 확인'], 'sections.1.product_ids': ['같은 상품'] });
        const [, , each] = findAll(byId(exhibitionProducts as Json, 'exhibition_section_discount'), (n) => n.name === 'Tr');
        const at = (key: string, id: number) => ctx({ sec: { ...form.sections[1], key, _fi: 1, _vi: 0 }, grade: { id, localized_name: 'G' }, _local: local });
        expect(shownErrors(each, at('12', 5)).map((e) => e.text)).toEqual(['금액 확인']);
        expect(shownErrors(each, at('12', 3))).toEqual([]);
        expect(shownErrors(each, at('99', 5))).toEqual([]);
        // 상품 중복은 상품 목록 바로 아래
        const dup = shownErrors(exhibitionProducts as Json, at('12', 3));
        expect(dup.map((e) => e.text)).toEqual(['같은 상품']);
        const list = findAll(exhibitionSections as Json, (n) => n.iteration?.item_var === 'secErr')[0];
        expect(ev(list.iteration.source, at('12', 5))).toEqual([]);
    });

    // @scenario case=exhibition_discount_errors
    // @effects exhibition_row_errors_cleared_on_save
    it('다시 저장하면 앞 오류를 지운다', () => {
        const s: RunState = { local: { form, discountRowErrors: { 'discount|3|value': '옛 오류' } }, global: {} };
        run(actionsFor(byId(exhibitionForm as Json, 'footer_save_button'), 'click'), s, { route: { id: '1' }, _computed: { discountReadOnly: false } }, undefined, () => ({ ok: false, error: { errors: { slug: ['중복'] } } }));
        expect(s.local.discountRowErrors ?? {}).toEqual({});
        expect(s.local.errors).toEqual({ slug: ['중복'] });
    });
});

describe('등급 폼 배송비 기준 금액 오류', () => {
    // @scenario case=member_grade_shipping_error
    // @effects shipping_threshold_error_before_overseas
    it('기준 금액 칸 줄 바로 다음, 「해외 배송」 체크보다 앞에 나온다', () => {
        const context = ctx({ _local: { form: { shipping_benefit_type: 'threshold' }, errors: { shipping_benefit_threshold: ['필수'] } } });
        const { parent, text } = shownErrors(gradeBenefits as Json, context)[0];
        expect(text).toBe('필수');
        const kids = parent.children as Json[];
        const err = kids.findIndex((c) => String(c.if ?? '').includes('errors?.shipping_benefit_threshold'));
        expect(JSON.stringify(kids[err - 1])).toContain('"shipping_benefit_threshold"');
        expect(JSON.stringify(kids[err + 1])).toContain('"shipping_benefit_overseas"');
        expect(String(kids[err].props.className)).toContain('ecommerce:block');
    });
});

describe('최대 할인액 0 은 빈칸으로 보인다', () => {
    // @scenario case=max_discount_zero_shown_blank
    // @effects max_discount_zero_loaded_as_blank
    it('타임세일 수정·복사 진입', () => {
        const data = { grade_rates: [{ grade_id: 3, rate: 5, max_discount_amount: '0' }, { grade_id: 4, discount_type: 'fixed', amount: 5, max_discount_amount: 0 }, { grade_id: 5, rate: 5, max_discount_amount: '700.00' }], products: [{ product_id: 5, max_discount_amount: '0.00' }, { product_id: 6, max_discount_amount: '1500.50' }] };
        const sources = ((timeSaleForm as Json).data_sources as Json[]).filter((d) => typeof d.initLocal?.form === 'string');
        expect(sources).toHaveLength(2);
        for (const ds of sources) {
            const form = ev(ds.initLocal.form, ctx({ data }));
            expect(form.grade_rates.map((g: Json) => g.max_discount_amount)).toEqual([null, null, 700]);
            expect(form.products.map((p: Json) => p.max_discount_amount)).toEqual([null, 1500.5]);
        }
    });

    // @scenario case=max_discount_zero_shown_blank
    // @effects max_discount_zero_loaded_as_blank
    it('기획전 수정 진입과 저장 응답 — 기본 표·묶음 표', () => {
        const rates = [{ grade_id: null, rate: 5, max_discount_amount: 0 }, { grade_id: 3, rate: 5, max_discount_amount: '900' }];
        const data = { discount: { rates }, sections: [{ key: '12', type: 'products', discount: { rates } }] };
        const ds = ((exhibitionForm as Json).data_sources as Json[]).find((d) => d.id === 'exhibition')!;
        const loaded = ev(ds.initLocal.form, ctx({ data }));
        const s: RunState = { local: { form: { sections: [] } }, global: {} };
        run(actionsFor(byId(exhibitionForm as Json, 'footer_save_button'), 'click'), s, { route: { id: '1' }, _computed: { discountReadOnly: false } }, undefined, () => ({ ok: true, response: { data } }));
        for (const form of [loaded, s.local.form]) {
            expect(form.discount.max_map).toEqual({ base: '', 3: '900' });
            expect(form.sections[0].discount.max_map).toEqual({ base: '', 3: '900' });
        }
    });

    // @scenario case=max_discount_zero_shown_blank
    // @effects max_discount_zero_loaded_as_blank
    it('쿠폰 수정 진입 — 0 은 빈칸, 값이 있으면 그대로이고 칸 아래에 「비우면 무제한」을 적는다', () => {
        const ds = ((couponForm as Json).data_sources as Json[]).find((d) => d.id === 'coupon')!;
        const expr = initStateOf(ds as never)['form.discount_max_amount'];
        expect(ev(expr, ctx({ data: { discount_max_amount: 0 } }))).toBeNull();
        expect(ev(expr, ctx({ data: { discount_max_amount: null } }))).toBeNull();
        expect(ev(expr, ctx({ data: { discount_max_amount: 5000 } }))).toBe(5000);
        const field = byId(couponBenefit as Json, 'field_discount_max_amount');
        expect(JSON.stringify(field)).toContain('$t:sirsoft-ecommerce.admin.promotion_coupon.form.hint.max_discount_unlimited');
        expect((koCoupon as Json).form.hint.max_discount_unlimited).toContain('무제한');
        expect((enCoupon as Json).form.hint.max_discount_unlimited).toBeTruthy();
    });
});

describe('나뉜 주문 줄의 할인 내역', () => {
    // @scenario case=order_line_discount_basis_note
    // @effects discount_details_note_order_time_basis
    it('펼침 안 첫 줄에 「주문 당시 전체 기준」을 적고 금액은 그대로 둔다', () => {
        const panel = findAll(orderInfo as Json, (n) => Array.isArray(n.children) && (n.children as Json[]).some((c) => c.iteration?.item_var === 'saleLine'))[0];
        expect(String(panel.children[0].text)).toContain('discount_details.order_time_basis');
        expect((koOrder as Json).detail.order_info.discount_details.order_time_basis).toBe('주문 당시 전체 기준');
        expect((enOrder as Json).detail.order_info.discount_details.order_time_basis).toBeTruthy();
    });
});

describe('타임세일 줄을 빼거나 옮긴 뒤의 오류', () => {
    const errors = { 'products.1.sale_price': ['틀림'], 'grade_rates.0.rate': ['등급 틀림'], starts_at: ['시작 틀림'] };
    const actionsWith = (root: Json, key: string): Json[] => findAll(root, (n) => n.handler === 'setState' && key in (n.params ?? {}) && 'errors' in n.params);
    const state = (errs: Json | null): RunState => ({ local: { errors: errs, ui: { productChecks: [5] }, form: { products: [{ product_id: 5 }, { product_id: 6 }], grade_rates: [{ grade_id: 3 }] } }, global: {} });
    // $sortedItems — 끌어 놓기(onSortEnd)로 두 줄을 맞바꾼 결과(#1008 순서 끌기도 ↑↓ 와 같이 줄 오류를 지운다)
    const row = { tsp: { _pi: 0, product_id: 5 }, gr: { _gi: 0, grade_id: 3 }, $sortedItems: [{ _pi: 1, product_id: 6 }, { _pi: 0, product_id: 5 }] };

    // @scenario case=time_sale_errors_cleared_on_row_move
    // @effects time_sale_row_errors_cleared_on_move
    it('그 표의 줄 번호 오류만 지우고, 남는 오류가 없으면 배너도 사라진다', () => {
        const products = actionsWith(timeSaleProducts as Json, 'form.products');
        const grades = actionsWith(timeSaleGrades as Json, 'form.grade_rates');
        expect([products.length, grades.length]).toEqual([5, 1]); // 상품: ↑ · ↓ · 빼기 · 선택 빼기 · 끌어 놓기
        for (const [actions, prefix] of [[products, 'products.'], [grades, 'grade_rates.']] as Array<[Json[], string]>) {
            for (const action of actions) {
                const mixed = state({ ...errors });
                run(action, mixed, { ...helpers(), ...row });
                const left = Object.entries(mixed.local.errors).filter(([, v]) => !!v).map(([k]) => k);
                expect(left).toEqual(Object.keys(errors).filter((k) => !k.startsWith(prefix)));

                const only = state({ [`${prefix}0.x`]: ['틀림'] });
                run(action, only, { ...helpers(), ...row });
                expect(only.local.errors).toBeNull();
            }
        }
    });

    // @scenario case=time_sale_errors_cleared_on_row_move
    // @effects time_sale_row_errors_cleared_on_move
    it('지운 오류는 배너에 빈 줄로 남지 않는다', () => {
        const list = findAll(timeSaleForm as Json, (n) => String(n.iteration?.source ?? '').includes('_local.errors'))[0];
        expect(ev(`{{${list.iteration.source}}}`, ctx({ _local: { errors: { 'products.0.x': null, starts_at: ['시작 틀림'] } } }))).toEqual(['시작 틀림']);
    });
});

describe('기획전 구역을 빼거나 옮긴 뒤의 오류', () => {
    // @scenario case=exhibition_errors_cleared_on_section_move
    // @effects exhibition_section_errors_cleared_on_move
    it('구역 순번이 바뀌는 동작은 모두 구역 오류만 지우고, 배너에 빈 줄을 남기지 않는다', () => {
        // 구역 배열에서 빼거나 순서를 바꾸는 동작 — 제자리에서 값만 고치는 것(map 으로 한 구역)·끝에 더하는 것은 순번이 그대로다
        const moves = findAll(exhibitionSections as Json, (n) => n.handler === 'setState' && typeof n.params?.['form.sections'] === 'string'
            && /\.filter\(s => s\.(key|tab_key) !==|a\[sec\._|byTab|\$sortedItems/.test(n.params['form.sections']));
        expect(moves).toHaveLength(7);
        const sections = [{ key: 'a', tab_key: null }, { key: 'b', tab_key: null }];
        const scope = { sec: { key: 'a', _fi: 0, _prev: 1, _next: 1 }, _eventData: { key: 't' }, $sortedItems: sections, $event: { target: { value: '' } } };
        for (const action of moves) {
            for (const [errors, expected] of [
                [{ 'sections.1.title': ['틀림'], starts_at: ['시작 틀림'] }, ['starts_at']],
                [{ 'sections.1.title': ['틀림'] }, null],
            ] as Array<[Json, string[] | null]>) {
                const value = ev(action.params.errors, ctx({ ...scope, _local: { errors, form: { sections, tabs: [] } } }));
                expect(value === null ? null : Object.keys(value).filter((k) => !!value[k])).toEqual(expected);
            }
        }
        const list = findAll(exhibitionForm as Json, (n) => String(n.iteration?.source ?? '').includes('Object.entries(_local.errors'))[0];
        expect(ev(`{{${list.iteration.source}}}`, ctx({ _local: { errors: { 'sections.0.title': null, starts_at: ['시작 틀림'] } } }))).toEqual(['시작 틀림']);
    });
});
