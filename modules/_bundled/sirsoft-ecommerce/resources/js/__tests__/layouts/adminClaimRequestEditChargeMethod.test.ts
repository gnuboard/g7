/**
 * 신청 내용 수정 창의 청구 방식 칸
 *
 * 접수 때 청구가 0원이면 신청서에 청구 방식이 없다. 사유를 고객 귀책으로 고치면 청구가 새로 생기고 서버는
 * 방식 없는 저장을 거절하므로, 그때 창 안에서 고를 수 있어야 한다.
 */
import { describe, expect, it } from 'vitest';
import modal from '../../../layouts/admin/partials/admin_ecommerce_claim_detail/_modal_claim_request_edit.json';
import reason from '../../../layouts/admin/partials/admin_ecommerce_claim_detail/_partial_claim_reason.json';

/** id 로 노드를 찾는다 */
function byId(node: any, id: string): any {
    if (!node || typeof node !== 'object') return null;
    if (!Array.isArray(node) && node.id === id) return node;
    for (const value of Object.values(node)) {
        const found = byId(value, id);
        if (found) return found;
    }
    return null;
}

/** 레이아웃 식을 _global·claim 으로 계산한다 */
const run = (expr: string, scope: Record<string, any>) =>
    new Function(...Object.keys(scope), `return (${expr.trim().replace(/^\{\{|\}\}$/g, '')});`)(...Object.values(scope));

describe('신청 내용 수정 창의 청구 방식 칸', () => {
    const field = byId(modal, 'cre_003b_charge_method');
    const reasonOptions = [{ value: 'defective', fault_type: 'seller' }, { value: 'changed_mind', fault_type: 'customer' }];
    const chargeMethodOptions = [{ value: 'deduct_from_refund', label: '환불금에서 차감' }];
    const shown = (code: string, options: any[] | undefined) =>
        run(field.if, { _global: { claimRequestEditReasonCode: code, claimRequestEditContext: { reasonOptions, chargeMethodOptions: options } } });

    // @effects claim_request_edit_offers_charge_method_for_new_charge
    it('방식이 없는 신청에서 고객 귀책 사유를 고를 때만 보인다', () => {
        expect(shown('changed_mind', chargeMethodOptions)).toBe(true);
        expect(shown('defective', chargeMethodOptions)).toBe(false);
        expect(shown('changed_mind', [])).toBe(false);
        expect(shown('changed_mind', undefined)).toBe(false);
    });

    // @effects claim_request_edit_offers_charge_method_for_new_charge
    it('이미 방식이 있는 신청에는 선택지를 싣지 않는다', () => {
        const json = JSON.stringify(byId(reason, 'cr_000_edit_request'));
        const expr = /"chargeMethodOptions":"(\{\{.*?\}\})"/.exec(json)![1];
        const claim = (method: string | null) => ({ claim: { data: { charge_methods: chargeMethodOptions, claim: { charge_method: method } } } });
        expect(run(expr, claim(null))).toEqual(chargeMethodOptions);
        expect(run(expr, claim('pay_on_request'))).toEqual([]);
    });

    // @effects claim_request_edit_sends_chosen_charge_method
    it('저장이 고른 방식을 넘긴다 — 숨은 칸의 값은 보내지 않는다', () => {
        const json = JSON.stringify(byId(modal, 'cre_006_save'));
        const expr = /"chargeMethod":"(\{\{.*?\}\})"/.exec(json)![1];
        const at = (code: string) => run(expr, { _global: { claimRequestEditReasonCode: code, claimRequestEditChargeMethod: 'deduct_from_refund', claimRequestEditContext: { reasonOptions, chargeMethodOptions } } });
        expect(at('changed_mind')).toBe('deduct_from_refund');
        expect(at('defective')).toBe('');
    });
});
