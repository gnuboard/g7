/**
 * @file zeroPriceDiscountConfirm.test.ts
 * @description 기획전·회원등급 폼 — 할인으로 판매가가 0이 되는 상품이 있으면 저장 전에 확인을 받는다
 *
 * [저장] 은 확인을 켠 저장 사건을 보내고, 서버가 0원 상품을 찾으면 저장하지 않은 채 상품 목록을 준다. 확인 창의 [0으로 저장] 이
 * 확인을 끄고 다시 보낼 때만 저장된다. 폼은 상품 판매가를 모르므로 판정은 서버가 한다(`ZeroPriceDiscountChecker`).
 *
 * @scenario-manifest tests/scenarios/sale-admin-field-errors.yaml
 *
 * @vitest-environment jsdom
 */
import { describe, expect, it } from 'vitest';
import exhibitionForm from '../../../layouts/admin/admin_ecommerce_exhibition_form.json';
import gradeForm from '../../../layouts/admin/admin_ecommerce_member_grade_form.json';
import confirmModal from '../../../layouts/admin/partials/common/_modal_zero_price_discount_confirm.json';
import { actionsFor, byId, discountFormSave, ev, findAll, helpers, run, type Json, type RunState } from '../utils/layoutActionRunner';

const SAVE_EVENT = 'sirsoft-ecommerce:discount-form-save';
const ZERO = { products: [{ id: 1, name: '1천원 상품' }], count: 1, has_more: false };
const FORMS: Array<[string, Json, Json]> = [
    ['기획전', exhibitionForm as Json, { form: { tabs: [], sections: [] }, ui: {} }],
    ['회원등급', gradeForm as Json, { form: { name: { ko: '골드' }, discount_rules: [] } }],
];

describe.each(FORMS)('0원 할인 확인 — %s 폼', (_name, layout, local) => {
    const send = (check: boolean, api: Parameters<typeof run>[4]) => {
        const s: RunState = { local: structuredClone(local), global: {} };
        const log = run(discountFormSave(layout), s, { route: { id: '7' }, _computed: { discountReadOnly: false, discountBaseCurrency: 'KRW' }, _eventData: { zeroPriceCheck: check } }, undefined, api);

        return { s, log };
    };

    /**
     * @scenario case=zero_price_discount_confirm
     * @effects zero_price_save_asks_first
     */
    it('[저장] 은 확인을 켠 저장 사건 하나만 보낸다', () => {
        const log = run(actionsFor(byId(layout, 'footer_save_button'), 'click'), { local: structuredClone(local), global: {} }, { route: { id: '7' } });
        expect(log.requests).toEqual([]);
        expect(log.events).toEqual([{ event: SAVE_EVENT, data: { zeroPriceCheck: true } }]);
    });

    /**
     * @scenario case=zero_price_discount_confirm
     * @effects zero_price_save_asks_first
     */
    it('0원 상품이 있으면 저장 완료로 다루지 않고 창을 연다 — 입력은 남고 다시 누를 수 있다', () => {
        const { s, log } = send(true, () => ({ ok: false, error: { status: 409, message: '확인', errors: { zero_price: ZERO } } }));
        expect(log.requests[0].body.zero_price_check).toBe(true);
        expect(s.global.zeroPriceDiscount).toEqual(ZERO);
        expect(log.modals).toEqual([{ op: 'open', target: 'zero_price_discount_modal' }]);
        expect(log.toasts).toEqual([]);
        expect(log.navigations).toEqual([]);
        expect(s.local.isSaving).toBe(false);
        expect(s.local.errors ?? null).toBeNull();
        expect(s.local.form).toEqual(local.form);
    });

    /**
     * @scenario case=zero_price_discount_confirm
     * @effects zero_price_confirm_saves_without_check
     */
    it('확인 뒤에는 확인을 끄고 보낸다', () => {
        const { log } = send(false, () => ({ ok: false, error: { status: 500, message: 'x' } }));
        expect(log.requests[0].body.zero_price_check).toBe(false);
        expect(log.modals).toEqual([]);
    });

    /**
     * @scenario case=zero_price_discount_confirm
     * @effects zero_price_save_asks_first
     */
    it('폼이 확인 창을 싣는다', () => {
        expect(JSON.stringify(layout.modals ?? layout)).toContain('_modal_zero_price_discount_confirm');
    });
});

describe('0원 할인 확인 창', () => {
    const button = byId(confirmModal, 'zero_price_discount_confirm_button');

    /**
     * @scenario case=zero_price_discount_confirm
     * @effects zero_price_confirm_saves_without_check
     */
    it('[0으로 저장] 은 창을 닫고 확인을 끈 저장 사건을 보낸다', () => {
        const log = run(actionsFor(button, 'click'), { local: {}, global: { zeroPriceDiscount: ZERO } });
        expect(log.modals.map((m) => m.op)).toEqual(['close']);
        expect(log.events).toEqual([{ event: SAVE_EVENT, data: { zeroPriceCheck: false } }]);
    });

    /**
     * @scenario case=zero_price_discount_confirm
     * @effects zero_price_save_asks_first
     */
    it('취소는 창만 닫는다', () => {
        const cancel = findAll(confirmModal, (n) => n.name === 'Button' && n.id !== 'zero_price_discount_confirm_button')[0];
        const log = run(actionsFor(cancel, 'click'), { local: {}, global: {} });
        expect(log.modals.map((m) => m.op)).toEqual(['close']);
        expect(log.events).toEqual([]);
    });

    /**
     * @scenario case=zero_price_discount_confirm
     * @effects zero_price_save_asks_first
     */
    it('상품 이름은 다섯 개까지 적고 나머지는 개수로 알린다', () => {
        const products = Array.from({ length: 7 }, (_, i) => ({ id: i, name: `상품${i}` }));
        const ctx = { ...helpers(), _global: { zeroPriceDiscount: { products, count: 7, has_more: false } } };
        const row = findAll(confirmModal, (n) => !!n.iteration)[0];
        const source = String(row.iteration.source);
        expect(ev(source.includes('{{') ? source : `{{${source}}}`, ctx)).toHaveLength(5);
        const more = findAll(confirmModal, (n) => typeof n.text === 'string' && n.text.includes('zero_price_modal.more|'))[0];
        expect(ev(more.if, ctx)).toBe(true);
        expect(ev(more.if, { ...ctx, _global: { zeroPriceDiscount: ZERO } })).toBe(false);
    });
});
