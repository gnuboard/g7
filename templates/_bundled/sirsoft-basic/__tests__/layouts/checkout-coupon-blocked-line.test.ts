/**
 * @file checkout-coupon-blocked-line.test.ts
 * @description 쿠폰을 막은 할인이 붙은 상품 줄은 쿠폰 칸 대신 쓸 수 없는 이유를 보인다
 *
 * 칸을 열어 두면 회원이 쿠폰을 고른 뒤 「최소 주문금액·사용 횟수·중복 사용」을 확인하라는 엉뚱한 안내를 받고,
 * 할인되지 않는 쿠폰이 그 줄에 남아 다른 상품에 쓸 수 없다.
 *
 * @scenario-manifest tests/scenarios/checkout-coupon-excluded-feedback.yaml
 */
import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect } from 'vitest';

type Node = Record<string, any>;
const root = path.resolve(__dirname, '../..');
const layout = JSON.parse(fs.readFileSync(path.join(root, 'layouts/partials/shop/_checkout_items.json'), 'utf8'));

/** 조건을 만족하는 첫 노드와 그 조상들을 찾습니다. */
function findWithParents(node: unknown, pred: (n: Node) => boolean, parents: Node[] = []): Node[] | null {
  if (!node || typeof node !== 'object') return null;
  if (!Array.isArray(node) && pred(node as Node)) return [...parents, node as Node];
  const next = Array.isArray(node) ? parents : [...parents, node as Node];
  for (const value of Object.values(node as Node)) {
    const hit = findWithParents(value, pred, next);
    if (hit) return hit;
  }
  return null;
}

/** `{{식}}` 조건을 평가합니다. */
function shown(nodes: Node[], scope: Node): boolean {
  return nodes
    .filter((n) => typeof n.if === 'string' && n.if.includes('coupon_blocked'))
    .every((n) => {
      // eslint-disable-next-line no-new-func
      return !!new Function(...Object.keys(scope), `return (${n.if.slice(2, -2)});`)(...Object.values(scope));
    });
}

describe('쿠폰을 막은 상품 줄', () => {
  const scope = (blocked: boolean, stored: number[] = []) => ({ item: { coupon_blocked: blocked, product_option_id: 7 }, _global: { currentUser: { uuid: 'u' } }, _local: { checkout: { item_coupons: { 7: stored } } } });
  const select = findWithParents(layout, (n) => n.props?.name === 'item_coupon_1');
  const notice = findWithParents(layout, (n) => n.text === '$t:shop.checkout.coupon_blocked_line');

  /** @effects coupon_blocked_line_hides_coupon_select */
  it('막힌 줄은 쿠폰 칸을 그리지 않고, 막히지 않은 줄은 그린다', () => {
    expect(select).not.toBeNull();
    expect(shown(select!, scope(true))).toBe(false);
    expect(shown(select!, scope(false))).toBe(true);
    // 막히기 전에 담은 쿠폰이 남아 있으면 뺄 수 있게 칸을 연다
    expect(shown(select!, scope(true, [5]))).toBe(true);
  });

  /** @effects coupon_blocked_line_explains_reason */
  it('막힌 줄에만 이유를 보인다', () => {
    expect(notice, '이유 문구').not.toBeNull();
    expect(shown(notice!, scope(true))).toBe(true);
    expect(shown(notice!, scope(false))).toBe(false);
  });
});
