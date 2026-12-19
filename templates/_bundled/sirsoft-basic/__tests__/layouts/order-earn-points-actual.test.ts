/**
 * @file order-earn-points-actual.test.ts
 * @description 회원 주문 화면의 적립 마일리지는 클레임 뒤 실제 기준이다.
 *
 * 주문 응답의 `earned_points_done_amount`(실제 적립)·`earned_points_remaining_amount`(남은 적립 예정)를 그린다 —
 * 확정이 끝난 주문은 「적립 예정」 이 사라지고 「적립 완료/적립된 마일리지」 가 보인다. 두 필드가 없는 옛 응답만 종전처럼
 * 저장 목표액을 「적립 예정」 으로 보인다.
 */

import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect } from 'vitest';

type Node = Record<string, any>;
const ROOT = path.resolve(__dirname, '../..');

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

const confirmedAfterClaims = { earned_points_done_amount: 335, earned_points_remaining_amount: 0, total_earned_points_amount: 470, order_status: 'confirmed', status: 'confirmed' };
const legacy = { total_earned_points_amount: 470, order_status: 'shipping', status: 'shipping' };

describe('회원 주문 적립 표시 (Q13)', () => {
  /**
   * @scenario case=user_layout
   * @effects order_earn_summary_counts_actual_after_claims
   */
  it('주문 상세 결제 카드 — 확정 끝난 주문은 적립된 마일리지만, 옛 응답은 종전 적립 예정', () => {
    const json = JSON.parse(fs.readFileSync(path.join(ROOT, 'layouts/partials/mypage/orders/_payment.json'), 'utf8'));
    const done = collect(json, (n) => n.id === 'order_payment_points_earned_row')[0];
    const earning = collect(json, (n) => n.id === 'order_payment_points_earning_row')[0];
    expect(visible(done.if, { order: { data: confirmedAfterClaims } })).toBe(true);
    expect(visible(earning.if, { order: { data: confirmedAfterClaims } })).toBe(false);
    expect(visible(done.if, { order: { data: legacy } })).toBe(false);
    expect(visible(earning.if, { order: { data: legacy } })).toBe(true);
    expect(JSON.stringify(done)).toContain('mypage.order_detail.points_earned');
  });

  /**
   * @scenario case=user_layout
   * @effects order_earn_summary_counts_actual_after_claims
   */
  it('주문 목록 카드 — 같은 기준', () => {
    const json = JSON.parse(fs.readFileSync(path.join(ROOT, 'layouts/partials/mypage/orders/_list.json'), 'utf8'));
    const rows = collect(json, (n) => typeof n.if === 'string' && /earned_points_(done|remaining)_amount/.test(n.if));
    expect(rows).toHaveLength(2);
    const [done, earning] = rows;
    expect(visible(done.if, { order: confirmedAfterClaims })).toBe(true);
    expect(visible(earning.if, { order: confirmedAfterClaims })).toBe(false);
    expect(visible(earning.if, { order: legacy })).toBe(true);
  });

  /**
   * @scenario case=user_layout
   * @effects order_earn_summary_counts_actual_after_claims
   */
  it.each(['ko', 'en'])('새 문구 키가 %s 에 있다 (ja 는 언어팩)', (locale) => {
    const dict = JSON.parse(fs.readFileSync(path.join(ROOT, `lang/partial/${locale}/mypage.json`), 'utf8'));
    expect(typeof dict.orders.points_earned).toBe('string');
    expect(typeof dict.order_detail.points_earned).toBe('string');
    const ja = JSON.parse(fs.readFileSync(path.resolve(ROOT, '../../../lang-packs/_bundled/g7-template-sirsoft-basic-ja/frontend/partial/mypage.json'), 'utf8'));
    expect(typeof ja.orders.points_earned).toBe('string');
    expect(typeof ja.order_detail.points_earned).toBe('string');
  });
});
