/**
 * @file adminClaimCodeDiscountRowHidden.test.ts
 * @description 관리자 클레임 비교표·주문 취소 창의 「할인코드 할인」 줄은 전·후 모두 0 이면 그리지 않는다 (주문서 할인코드 칸 숨김과 같은 결함군).
 *
 * 주문서가 할인코드를 받지 않아(기능 구현 전 — 칸 숨김) 이 줄은 늘 「0 → 0」 이었다. 값이 생기면 그대로 보인다.
 *
 *
 * @vitest-environment node
 */

import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';

type Node = Record<string, any>;

const ROOT = resolve(__dirname, '../../../..');

function collect(node: unknown, pred: (n: Node) => boolean, out: Node[] = []): Node[] {
    if (!node || typeof node !== 'object') return out;
    if (!Array.isArray(node) && pred(node as Node)) out.push(node as Node);
    for (const v of Object.values(node as Node)) collect(v, pred, out);
    return out;
}

function evaluate(expr: string, scope: Record<string, unknown>): unknown {
    const m = /^\{\{([\s\S]*)\}\}$/.exec(expr.trim());
    if (!m) return expr;
    // eslint-disable-next-line no-new-func
    return new Function(...Object.keys(scope), `return (${m[1]});`)(...Object.values(scope));
}

const DIR = 'resources/layouts/admin/partials';

describe('관리자 「할인코드 할인」 줄 (Q7 같은 결함군)', () => {
    const cases: Array<[string, (n: Node) => boolean, (o: number, r: number) => Record<string, unknown>]> = [
        [
            `${DIR}/admin_ecommerce_claim_detail/_partial_claim_comparison.json`,
            (n) => n.props?.['data-row'] === 'total_code_discount_amount' && typeof n.if === 'string',
            (o, r) => ({ claim: { data: { claim: { calculation_comparison: { original: { total_code_discount_amount: o }, recalculated: { total_code_discount_amount: r } } } } } }),
        ],
        [
            `${DIR}/admin_ecommerce_order_detail/_modal_cancel_order.json`,
            (n) => n.id === 'cancel_code_discount_row' && typeof n.if === 'string',
            (o, r) => ({ _local: { refundEstimate: { original_snapshot: { total_code_discount_amount: o }, recalculated_snapshot: { total_code_discount_amount: r } } } }),
        ],
    ];

    /**
     * @scenario surface=claim_detail_comparison
     * @effects claim_code_discount_row_hidden_when_zero
     */
    // @scenario surface=order_cancel_modal
    it.each(cases)('%s — 전·후 모두 0 이면 숨기고, 어느 쪽이든 값이 있으면 보인다', (file, pick, scopeOf) => {
        const rows = collect(JSON.parse(readFileSync(join(ROOT, file), 'utf-8')), pick);
        expect(rows.length).toBe(1);
        const cond = rows[0].if as string;
        expect(Boolean(evaluate(cond, scopeOf(0, 0)))).toBe(false);
        expect(Boolean(evaluate(cond, scopeOf(1000, 0)))).toBe(true);
        expect(Boolean(evaluate(cond, scopeOf(0, 500)))).toBe(true);
    });
});
