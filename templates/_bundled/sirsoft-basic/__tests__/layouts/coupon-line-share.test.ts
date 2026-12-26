// e2e:allow 표시 값만 바뀌었다 — 두 줄 주문서·주문 상세는 브라우저로 직접 확인했다
/**
 * @file coupon-line-share.test.ts
 * @description 같은 상품옵션을 두 줄로 담았을 때 쿠폰 이름 옆 금액이 줄마다 받은 몫인지 — 주문서·회원 주문 상세
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/duplicate-option-lines.yaml
 */
import { describe, expect, it } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';

import orderItems from '../../layouts/partials/mypage/orders/_items.json';
import checkoutItems from '../../layouts/partials/shop/_checkout_items.json';

const engine = new DataBindingEngine();
const evaluate = (expression: string, context: Record<string, any>): any =>
  engine.evaluateExpression(expression.replace(/^\{\{(?:raw:)?|\}\}$/g, ''), context);
/** 쿠폰을 반복해 그리는 노드 */
const couponLoop = (node: any, itemVar: string): any => {
  if (node == null || typeof node !== 'object') return undefined;
  if (node.iteration?.item_var === itemVar) return node;
  for (const child of Object.values(node)) {
    const hit = couponLoop(child, itemVar);
    if (hit) return hit;
  }
  return undefined;
};
const texts = (node: any): string[] =>
  node == null || typeof node !== 'object' ? [] : [...(typeof node.text === 'string' ? [node.text] : []), ...Object.entries(node).flatMap(([k, v]) => (k === 'text' ? [] : texts(v)))];

/** 옵션 합계는 4,000원, 이 줄의 몫은 amount */
const line = (amount: string) => ({
  product_option_id: 10,
  applied_coupons: [{ name: '정액 2,000원', discount_amount_formatted: amount }],
  promotions_applied_snapshot: { coupons: [{ name: '정액 2,000원', total_discount_formatted: '4,000원' }] },
});
const checkoutData = { data: { calculation: { promotions: { product_promotions: { coupons: [
  { name: '정액 2,000원', applied_items: [{ product_option_id: 10, discount_amount_formatted: '4,000원' }] },
] } } } } };

describe('쿠폰 이름 옆 금액은 줄 몫이다', () => {
  /**
   * @scenario case=coupon_label_shows_line_share
   *
   * @effects coupon_label_shows_line_share
   */
  it.each([
    ['주문서', checkoutItems, 'appliedCoupon'],
    ['회원 주문 상세', orderItems, 'coupon'],
  ])('%s — 두 줄이 각자 받은 금액을 보이고, 쿠폰이 없는 줄은 아무것도 보이지 않는다', (_, layout, itemVar) => {
    const loop = couponLoop(layout, itemVar as string);
    const label = texts(loop).find((t) => t.includes('.name')) as string;
    const shown = (item: any): string[] =>
      evaluate(loop.iteration.source, { item, checkoutData }).map((coupon: any) =>
        label.replace(/\{\{(?:raw:)?([\s\S]*?)\}\}/g, (__, expression) => String(evaluate(expression, { item, checkoutData, [itemVar as string]: coupon }))));

    expect(shown(line('1,666원'))).toEqual(['정액 2,000원 -1,666원']);
    expect(shown(line('2,334원'))).toEqual(['정액 2,000원 -2,334원']);
    expect(shown({ product_option_id: 10 })).toEqual([]);
  });
});
