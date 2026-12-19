/**
 * @file checkout-discount-code-hidden.test.ts
 * @description 주문서 할인코드 칸을 숨긴다.
 *
 * 서버 계산이 할인코드를 읽지 않아(할인코드 할인은 늘 0) 없는 코드를 넣어도 「할인코드가 적용되었습니다」 가 떴다.
 * 기능을 구현하기 전까지 입력 칸과 [적용] 단추를 그리지 않는다. 주문서 상태의 `discount_code: null` 은 그대로 둔다 —
 * 주문서 PUT 본문이 그 객체 전체라 서버 계약이 바뀌지 않게 한다.
 *
 * 같은 결함군: 클레임 신청·상세의 금액 비교표 「할인코드 할인」 줄이 늘 「0 → 0」 으로 보였다. 비교 전·후가 모두 0 이면
 * 줄을 숨긴다(값이 생기면 그대로 보인다).
 */

import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect } from 'vitest';

type Node = Record<string, any>;

const ROOT = path.resolve(__dirname, '../..');

function load(rel: string): Node {
  return JSON.parse(fs.readFileSync(path.join(ROOT, rel), 'utf8'));
}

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

describe('주문서 할인코드 칸 숨김 (Q7)', () => {
  /**
   * @scenario surface=checkout_discount
   * @effects checkout_discount_code_field_hidden
   */
  it('할인 구역에 할인코드 입력 칸과 [적용] 단추가 없다', () => {
    const json = load('layouts/partials/shop/_checkout_discount.json');
    const text = JSON.stringify(json);
    expect(collect(json, (n) => n.props?.name === 'discount_code')).toEqual([]);
    expect(text).not.toContain('shop.checkout.discount_code_apply');
    expect(text).not.toContain('shop.checkout.discount_code_applied');
  });

  /**
   * @scenario surface=checkout_discount
   * @effects checkout_discount_code_field_hidden
   */
  it('주문서 상태의 discount_code 는 null 로 그대로 남아 PUT 본문 계약이 바뀌지 않는다', () => {
    expect(fs.readFileSync(path.join(ROOT, 'layouts/shop/checkout.g7.html'), 'utf8')).toContain('<field name="discount_code" :value="null"/>');
  });
});

describe('클레임 비교표 「할인코드 할인」 줄 (Q7 같은 결함군)', () => {
  const cases: Array<[string, (orig: number, recalc: number) => Record<string, unknown>]> = [
    ['layouts/partials/mypage/claims/_detail_claim_info.json', (o, r) => ({
      claim: { data: { claim: { calculation_comparison: { original: { total_code_discount_amount: o }, recalculated: { total_code_discount_amount: r } } } } },
    })],
    ['layouts/partials/mypage/claims/_apply_comparison.json', (o, r) => ({
      _local: { claimEstimate: { adjustment: { original_snapshot: { total_code_discount_amount: o }, recalculated_snapshot: { total_code_discount_amount: r } } } },
    })],
  ];

  /**
   * @scenario surface=claim_detail_comparison
   * @effects claim_code_discount_row_hidden_when_zero
   */
  // @scenario surface=claim_apply_comparison
  it.each(cases)('%s — 전·후 모두 0 이면 숨기고, 어느 쪽이든 값이 있으면 보인다', (file, scopeOf) => {
    const rows = collect(load(file), (n) => n.props?.['data-row'] === 'total_code_discount_amount' && typeof n.if === 'string');
    expect(rows.length).toBe(1);
    const cond = rows[0].if as string;
    expect(Boolean(evaluate(cond, scopeOf(0, 0)))).toBe(false);
    expect(Boolean(evaluate(cond, scopeOf(1000, 0)))).toBe(true);
    expect(Boolean(evaluate(cond, scopeOf(0, 500)))).toBe(true);
  });
});
