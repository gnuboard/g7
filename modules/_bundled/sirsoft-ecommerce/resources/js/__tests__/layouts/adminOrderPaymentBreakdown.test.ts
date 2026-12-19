/**
 * @file adminOrderPaymentBreakdown.test.ts
 * @description 관리자 주문 상세 결제정보 — 할인 내역이 최종 결제금액과 맞아떨어지게 주문 쿠폰·배송비 할인 줄을 그린다
 *
 * 결함(2차 브라우저 실측 D18): 「총 할인」 아래에 상품 쿠폰만 「쿠폰」으로 나오고 주문 쿠폰 줄이 없었으며,
 * 배송비 쿠폰 할인은 어디에도 없어 주문금액 + 배송비 − 총 할인 − 마일리지 가 최종 결제금액과 달랐다.
 * 회원 주문 상세(sirsoft-basic _payment)는 같은 주문을 맞게 보인다.
 *
 * @scenario-manifest tests/scenarios/admin-order-payment-breakdown.yaml
 */
import { describe, it, expect } from 'vitest';
import paymentInfoJson from '../../../layouts/admin/partials/admin_ecommerce_order_detail/_partial_payment_info.json';
import claimPaymentJson from '../../../layouts/admin/partials/admin_ecommerce_claim_detail/_partial_claim_payment.json';

/** 노드 트리에서 술어에 맞는 노드를 모두 모은다 */
function collect(node: any, pred: (n: any) => boolean, out: any[] = []): any[] {
  if (node == null || typeof node !== 'object') return out;
  if (!Array.isArray(node) && pred(node)) out.push(node);
  for (const v of Object.values(node)) collect(v, pred, out);
  return out;
}

describe.each([
  ['주문 상세 결제정보', paymentInfoJson],
  ['클레임 상세 결제 정보', claimPaymentJson],
])('관리자 %s — 할인 내역', (_name, layout) => {
  const text = JSON.stringify(layout);
  // @scenario field=order_coupon_row
  // @effects admin_payment_info_draws_order_coupon_and_shipping_discount_rows
  it('주문 쿠폰 할인 줄을 그린다(0 보다 클 때)', () => {
    const rows = collect(layout, (n) => typeof n.if === 'string' && n.if.includes('total_order_coupon_discount_amount'));
    expect(rows.length).toBeGreaterThan(0);
    expect(text).toContain('total_order_coupon_discount_amount_formatted');
  });

  // @scenario field=shipping_discount_row
  // @effects admin_payment_info_draws_order_coupon_and_shipping_discount_rows
  it('배송비 할인 줄을 그린다(0 보다 클 때)', () => {
    const rows = collect(layout, (n) => typeof n.if === 'string' && n.if.includes('shipping_discount_amount'));
    expect(rows.length).toBeGreaterThan(0);
    expect(text).toContain('shipping_discount_amount_formatted');
  });

  // @scenario field=row_labels
  // @effects admin_payment_info_draws_order_coupon_and_shipping_discount_rows
  it('세 할인 줄은 취소 창과 같은 이름(상품쿠폰·주문쿠폰·배송비쿠폰 할인)을 쓴다 — 상품 쿠폰만 「쿠폰」 으로 부르지 않는다', () => {
    expect(text).toContain('modal.cancel.product_coupon_discount');
    expect(text).toContain('modal.cancel.order_coupon_discount');
    expect(text).toContain('modal.cancel.shipping_coupon_discount');
    expect(text).not.toContain('payment_info.coupon"');
  });
});
