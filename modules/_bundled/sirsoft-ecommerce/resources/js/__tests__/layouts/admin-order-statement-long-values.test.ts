/**
 * @file admin-order-statement-long-values.test.ts
 * @description 거래명세서의 공급자·공급받는 자 값이 띄어쓰기 없이 길어도 휴대폰 화면을 옆으로 밀지 않는다
 *
 * 회귀 배경: 주문자 이름이 길면 390px 화면에서 값이 542px 까지 나갔다. 값 칸에 줄바꿈 규칙이 없었다.
 *
 * @vitest-environment node
 */
import { describe, expect, it } from 'vitest';
import statementLayout from '../../../layouts/admin/admin_ecommerce_order_statement.json';
import { byId, findAll, type Json } from '../utils/layoutActionRunner';

const block = (id: string): Json => byId(statementLayout, id);
const values = (ref: string): Json[] =>
    findAll(block(ref), (n) => n.name === 'Span' && String(n.text ?? '').trim().startsWith('{{'));

describe('거래명세서 — 긴 공급자·공급받는 자 값', () => {
    // @scenario block=supplier
    // @scenario block=receiver
    // @effects long_party_value_wraps
    it.each([['order_statement_supplier', 5], ['order_statement_receiver', 2]])('%s 의 값 %i개가 모두 줄바꿈된다', (ref, count) => {
        const spans = values(ref as string);
        expect(spans).toHaveLength(count as number);
        for (const span of spans) {
            expect(span.props.className).toContain('ecommerce:min-w-0');
            expect(span.props.className).toContain('ecommerce:wrap-anywhere');
        }
    });
});
