/**
 * @file adminOrderEarnPointsActual.test.ts
 * @description 관리자 주문 화면의 적립 포인트는 클레임 뒤 실제 기준이다.
 *
 * 주문 B 결제정보 「적립예정 포인트 470P」 는 줄 목표액 합이었고 실제 적립은 335P, 확정이 끝났는데도 「예정」 이었다.
 * 주문 응답의 `earned_points_done_amount`·`earned_points_remaining_amount` 를 그린다. 옛 응답(필드 없음)은 종전 목표액.
 * 표면: 주문 상세 결제정보 · 상품 표 바닥줄 · 주문 목록 금액 칸 · 클레임 상세 결제 카드.
 *
 *
 * @vitest-environment node
 */

import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';

type Node = Record<string, any>;
const DIR = join(resolve(__dirname, '../../../..'), 'resources/layouts/admin/partials');

function load(rel: string): Node {
    return JSON.parse(readFileSync(join(DIR, rel), 'utf-8'));
}

function collect(node: unknown, pred: (n: Node) => boolean, out: Node[] = []): Node[] {
    if (!node || typeof node !== 'object') return out;
    if (!Array.isArray(node) && pred(node as Node)) out.push(node as Node);
    for (const v of Object.values(node as Node)) collect(v, pred, out);
    return out;
}

function visible(cond: string, scope: Record<string, unknown>): boolean {
    const m = /^\{\{([\s\S]*)\}\}$/.exec(cond.trim());
    // eslint-disable-next-line no-new-func
    return Boolean(new Function(...Object.keys(scope), `return (${m![1]});`)(...Object.values(scope)));
}

const after = { earned_points_done_amount: 335, earned_points_remaining_amount: 0, total_earned_points_amount: 470, order_status: 'confirmed', is_partially_cancelled: false };
const legacy = { total_earned_points_amount: 470, order_status: 'shipping', is_partially_cancelled: false };

const earnRows = (json: Node) => collect(json, (n) => typeof n.if === 'string' && /earned_points_(done|remaining)_amount/.test(n.if));

describe('관리자 주문 적립 표시 (Q13)', () => {
    /**
     * @scenario case=admin_layout
     * @effects order_earn_summary_counts_actual_after_claims
     */
    it.each([
        ['admin_ecommerce_order_detail/_partial_payment_info.json', (o: Node) => ({ order: { data: o } })],
        ['admin_ecommerce_claim_detail/_partial_claim_payment.json', (o: Node) => ({ claim: { data: { order: o } } })],
        ['admin_ecommerce_order_list/_partial_order_datagrid.json', (o: Node) => ({ row: o })],
    ])('%s — 확정 끝난 주문은 적립 완료만, 옛 응답은 종전 적립예정', (file, scopeOf) => {
        const [done, remaining] = earnRows(load(file));
        expect(done && remaining).toBeTruthy();
        expect(visible(done.if, scopeOf(after))).toBe(true);
        expect(visible(remaining.if, scopeOf(after))).toBe(false);
        expect(visible(done.if, scopeOf(legacy))).toBe(false);
        expect(visible(remaining.if, scopeOf(legacy))).toBe(true);
    });

    /**
     * @scenario case=admin_layout
     * @effects order_earn_summary_counts_actual_after_claims
     */
    it('상품 표 바닥줄은 실제 합(완료 + 남은 예정)을 쓴다', () => {
        const footer = collect(load('admin_ecommerce_order_detail/_partial_order_info.json'), (n) => n.props?.field === 'points' && typeof n.props?.text === 'string')[0]
            ?? collect(load('admin_ecommerce_order_detail/_partial_order_info.json'), (n) => n.field === 'points' && typeof n.text === 'string')[0];
        expect(JSON.stringify(footer)).toContain('earned_points_done_amount');
        expect(JSON.stringify(footer)).toContain('earned_points_remaining_amount');
    });
});
