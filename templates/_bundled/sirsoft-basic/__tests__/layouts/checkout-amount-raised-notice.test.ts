/**
 * @file checkout-amount-raised-notice.test.ts
 * @description 주문서를 연 뒤 세일이 끝나 상품 금액이 올랐으면, 주문서를 다시 계산하는 어느 자리에서든 바뀐 금액을 알린다
 *
 * 쿠폰·마일리지·배송비처럼 고객이 방금 고른 것 때문에 총액이 바뀐 때는 알리지 않는다.
 */
import { describe, it, expect } from 'vitest';
import { readdirSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';

type Node = Record<string, any>;
const DIR = path.resolve(__dirname, '../../layouts/partials/shop');
const engine = new DataBindingEngine();
const evaluate = (expression: string, context: Node): any => engine.evaluateExpression(expression.slice(2, -2), context);

/** 주문서를 다시 계산하는 요청마다 성공 처리 목록을 모은다 */
const refreshes: { file: string; onSuccess: Node[] }[] = [];
function collect(node: any, file: string): void {
  if (!node || typeof node !== 'object') return;
  if (!Array.isArray(node) && node.handler === 'apiCall' && node.target === '/api/modules/sirsoft-ecommerce/checkout' && node.params?.method === 'PUT') {
    refreshes.push({ file, onSuccess: [node.onSuccess].flat() });
  }
  for (const child of Object.values(node)) collect(child, file);
}
for (const file of readdirSync(DIR).filter((f) => /^(?:_checkout_.*|_modal_coupon_download)\.json$/.test(f))) {
  collect(JSON.parse(readFileSync(path.join(DIR, file), 'utf8')), file);
}
const isNotice = (action: Node) => String(action.params?.message ?? '').startsWith('$t:shop.checkout.amount_raised|');
const summary = (subtotal: number, sale_discount: number, final_amount: number) => ({ data: { calculation: { summary: { subtotal, sale_discount, final_amount } } } });

describe('주문서 상품 금액 상승 안내', () => {
  /**
   * @scenario action=payment_method
   *
   * @effects raised_product_amount_is_announced_on_every_refresh
   */
  it('주문서를 다시 계산하는 모든 자리가 값을 갈아 끼우기 전에 견준다', () => {
    expect(refreshes).toHaveLength(14);
    for (const { file, onSuccess } of refreshes) {
      const notice = onSuccess.findIndex(isNotice);
      const update = onSuccess.findIndex((a) => a.handler === 'updateDataSource');
      expect(notice, file).toBeGreaterThanOrEqual(0);
      expect(notice, file).toBeLessThan(update);
    }
  });

  /**
   * @scenario action=payment_method
   *
   * @effects raised_product_amount_is_announced_on_every_refresh, customer_choice_does_not_announce
   */
  it('세일이 끝나 상품 금액이 오르면 알리고, 할인·쿠폰만 바뀌면 알리지 않는다', () => {
    for (const { onSuccess } of refreshes) {
      const shown = (before: Node | null, after: Node) => evaluate(onSuccess.find(isNotice)!.if, { checkoutData: before, response: after });
      expect(shown(summary(10000, 2500, 7500), summary(10000, 0, 10000))).toBe(true);
      expect(shown(summary(10000, 0, 9000), summary(10000, 0, 10000))).toBe(false);
      expect(shown(summary(10000, 0, 10000), summary(10000, 2500, 7500))).toBe(false);
      expect(shown(null, summary(10000, 0, 10000))).toBe(false);
    }
  });
});
