/**
 * @file coupon-price-payment-note.test.ts
 * @description 상품 상세 「쿠폰 적용가」 — 결제수단에 따라 금액이 달라질 수 있는 상품에는 그 사실을 함께 적는다
 *
 * 쿠폰 적용가는 결제수단을 고르기 전 금액이다. 결제수단 조건 할인이 걸린 상품은 고른 수단에 따라 쿠폰 최소 주문금액을 못 채워
 * 주문서 금액이 달라질 수 있다.
 *
 * @scenario-manifest tests/scenarios/sale-price-and-auto-coupon-screens.yaml
 */
import { describe, expect, it } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import partial from '../../layouts/partials/shop/detail/_benefit_price.json';

type Node = Record<string, any>;

const engine = new DataBindingEngine();
const find = (node: any, testid: string): Node | null => {
  if (!node || typeof node !== 'object') return null;
  if (!Array.isArray(node) && node.props?.['data-testid'] === testid) return node;
  for (const value of Object.values(node)) {
    const found = find(value, testid);
    if (found) return found;
  }

  return null;
};

describe('쿠폰 적용가 — 결제수단 안내', () => {
  const box = find(partial, 'product-coupon-price')!;
  const note = find(box, 'product-coupon-price-payment-note')!;
  const shown = (data: Node | undefined) => engine.evaluateExpression(note.if.slice(2, -2), { product: { data } });

  /**
   * @scenario case=detail_coupon_price_payment_note
   * @effects coupon_price_says_it_can_change_by_payment_method
   */
  it('쿠폰 적용가 상자 안에 있다 — 쿠폰 적용가가 없으면 함께 사라진다', () => {
    expect(note).not.toBeNull();
    expect(note.text).toBe('$t:shop.sale.coupon_price_payment_note');
  });

  /**
   * @scenario case=detail_coupon_price_payment_note
   * @effects coupon_price_says_it_can_change_by_payment_method
   */
  it('결제수단별 금액이 있는 상품에만 적는다', () => {
    expect(shown({ payment_prices: [{ method: 'card' }] })).toBe(true);
    expect(shown({ payment_prices: [] })).toBe(false);
    expect(shown({})).toBe(false);
    expect(shown(undefined)).toBe(false);
  });
});
