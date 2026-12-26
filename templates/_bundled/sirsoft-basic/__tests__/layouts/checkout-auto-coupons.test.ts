/**
 * @file checkout-auto-coupons.test.ts
 * @description 주문서 「자동 적용된 할인」 묶음·대체 안내·판매가 할인 분해·재계산 잠금·주문 생성 422 안내
 *
 * 식은 실제 앱과 같은 식 엔진(DataBindingEngine)으로 계산한다 — `new Function` 은 엔진이 못 푸는 식도 통과시킨다.
 *  - 자동 적용 묶음은 회원·비회원 모두 보이고(쿠폰 선택 카드만 회원 전용), 상품·주문 쿠폰 중 auto_applied 만 쿠폰 ID 하나에 한 줄로 묶는다.
 *  - 끄면 checkout.auto_coupon_opt_outs 에 쿠폰 ID 를 넣고 이름을 autoCouponOffList 에 남긴 뒤 PUT 한다. 켜면 둘 다에서 뺀다.
 *  - metadata.auto_coupons.replaced_coupon_issue_ids 가 있을 때만 「더 큰 할인으로 바꿨다」 안내가 보인다.
 *  - 요약의 판매가 할인 줄·등급 배송비 줄은 값이 있을 때만, 다시 계산하는 동안 [결제하기] 가 잠긴다.
 *  - 주문 생성 422 의 time_sale_limit_exceeded(quota|per_user)·amount_changed 는 전용 문구로 알리고 주문서를 다시 받는다.
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import { actionsOf, callbacksOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

import autoPartial from '../../layouts/partials/shop/_checkout_auto_coupons.json';
import summaryPartial from '../../layouts/partials/shop/_checkout_summary.json';
import paymentPartial from '../../layouts/partials/shop/_checkout_payment.json';
import checkoutLayout from '../../layouts/shop/checkout.json';

type Node = Record<string, any>;

const engine = new DataBindingEngine();

/** 식({{ }})을 식 엔진으로 계산한다 */
function evaluate(expression: string, context: Record<string, unknown>): any {
  expect(expression.startsWith('{{') && expression.endsWith('}}')).toBe(true);
  return engine.evaluateExpression(expression.slice(2, -2), context);
}

/** 객체 나무 전체(액션 포함)에서 조건에 맞는 노드를 모두 찾는다 */
function findAll(node: any, predicate: (n: any) => boolean, out: any[] = []): any[] {
  if (node == null || typeof node !== 'object') return out;
  if (!Array.isArray(node) && predicate(node)) out.push(node);
  for (const value of Object.values(node)) findAll(value, predicate, out);
  return out;
}

const findOne = (root: any, predicate: (n: any) => boolean) => findAll(root, predicate)[0];
const byId = (root: any, id: string) => findOne(root, (n) => n.id === id);
const byTestId = (root: any, testId: string) => findOne(root, (n) => n.props?.['data-testid'] === testId);

/** 문맥용 $t — 식 엔진은 내장 $t(키를 돌려준다)를 먼저 쓰므로 인자는 식 문자열로 확인한다 */
const $t = (key: string, params?: Record<string, unknown>) => (params ? `${key}:${JSON.stringify(params)}` : key);

const calculation = (overrides: Record<string, any> = {}) => ({
  promotions: {
    product_promotions: {
      coupons: [
        { coupon_id: 7, coupon_issue_id: -7, name: '첫 주문 1,000원 할인', total_discount_formatted: '1,000원', auto_applied: true },
        { coupon_id: 7, coupon_issue_id: -7, name: '첫 주문 1,000원 할인', total_discount_formatted: '1,000원', auto_applied: true },
        { coupon_id: 3, coupon_issue_id: 55, name: '고객 쿠폰', total_discount_formatted: '500원', auto_applied: false },
      ],
    },
    order_promotions: {
      coupons: [{ coupon_id: 9, coupon_issue_id: -9, name: '주문 자동 할인', target_type: 'order_amount', total_discount_formatted: '2,000원', auto_applied: true }],
    },
  },
  summary: { sale_discount: 4500, timesale_discount: 3000, exhibition_discount: 0, grade_discount: 1500, grade_shipping_discount: 3000, total_discount: 7500 },
  metadata: { auto_coupons: { coupon_ids: [7, 9], replaced_coupon_issue_ids: [] } },
  ...overrides,
});

const ctx = (calc: Record<string, any>, local: Record<string, any> = {}) => ({
  checkoutData: { data: { calculation: calc } },
  _local: local,
  _global: {},
  $t,
});

describe('주문서 자동 적용 쿠폰 묶음', () => {
  const root = autoPartial as Node;
  const appliedRow = byTestId(root, 'checkout-auto-coupon-{{autoCoupon.coupon_id}}');
  const offRow = byTestId(root, 'checkout-auto-coupon-off-{{offCoupon.coupon_id}}');

  /**
   * @scenario case=checkout_auto_coupons_screen_01
   *
   * @effects checkout_auto_coupons_screen_01
   */
  it('회원 전용 조건 없이 자동 쿠폰이 있으면 묶음이 보인다 — 비회원도 받는다', () => {
    expect(root.if).not.toContain('currentUser');
    expect(evaluate(root.if, ctx(calculation()))).toBe(true);
  });

  /**
   * @scenario case=checkout_auto_coupons_screen_02
   *
   * @effects checkout_auto_coupons_screen_02
   */
  it('자동 쿠폰도, 끈 쿠폰도 없으면 묶음을 그리지 않는다', () => {
    const none = calculation({ promotions: { product_promotions: { coupons: [{ coupon_id: 3, auto_applied: false }] }, order_promotions: { coupons: [] } } });
    expect(evaluate(root.if, ctx(none))).toBe(false);
    expect(evaluate(root.if, ctx(none, { autoCouponOffList: [{ coupon_id: 7, name: 'x' }] }))).toBe(true);
  });

  /**
   * @scenario case=checkout_auto_coupons_screen_03
   *
   * @effects checkout_auto_coupons_screen_03
   */
  it('자동 쿠폰만 쿠폰 ID 하나에 한 줄로 묶는다 (상품 쿠폰이 여러 줄에 붙어도)', () => {
    const rows = evaluate(appliedRow.iteration.source, ctx(calculation()));
    expect(rows.map((c: any) => c.coupon_id)).toEqual([7, 9]);
  });

  /**
   * @scenario case=checkout_auto_coupons_screen_04
   *
   * @effects checkout_auto_coupons_screen_04
   */
  it('끄기 — 쿠폰 ID 를 opt-out 에 넣고 이름을 남긴 뒤 주문서를 다시 계산(PUT)한다', () => {
    const sequence = actionsOf(appliedRow.children.find((c: Node) => c.props?.role === 'switch'))[0];
    const [setState, apiCall] = callbacksOf(sequence, 'actions');
    const local = { checkout: { order_coupon_issue_id: 55, auto_coupon_opt_outs: [4] }, autoCouponOffList: [] };
    const scope = { ...ctx(calculation(), local), autoCoupon: { coupon_id: 7, name: '첫 주문 1,000원 할인' } };
    expect(evaluate(setState.params.checkout, scope)).toEqual({ order_coupon_issue_id: 55, auto_coupon_opt_outs: [4, 7] });
    expect(evaluate(setState.params.autoCouponOffList, scope)).toEqual([{ coupon_id: 7, name: '첫 주문 1,000원 할인' }]);
    expect(setState.params.checkoutRecalculating).toBe(true);
    expect(apiCall.handler).toBe('apiCall');
    expect(apiCall.target).toBe('/api/modules/sirsoft-ecommerce/checkout');
    expect(apiCall.params).toEqual({ method: 'PUT', body: '{{_local.checkout}}' });
    expect(callbacksOf(apiCall, 'onSuccess').map((a: Node) => a.handler)).toEqual(['toast', 'updateDataSource', 'setState']);
    expect(callbacksOf(apiCall, 'onError')[0].params.checkoutRecalculating).toBe(false);
  });

  /**
   * @scenario case=checkout_auto_coupons_screen_05
   *
   * @effects checkout_auto_coupons_screen_05
   */
  it('끈 쿠폰은 계산 결과에서 빠져도 「사용 안 함」 줄로 남고, 다시 켜면 opt-out 에서 뺀다', () => {
    const local = { checkout: { auto_coupon_opt_outs: [7] }, autoCouponOffList: [{ coupon_id: 7, name: '첫 주문 1,000원 할인' }] };
    const withoutSeven = calculation({
      promotions: { product_promotions: { coupons: [] }, order_promotions: { coupons: [{ coupon_id: 9, name: '주문 자동 할인', auto_applied: true }] } },
    });
    expect(evaluate(offRow.iteration.source, ctx(withoutSeven, local)).map((o: any) => o.coupon_id)).toEqual([7]);
    // 계산 결과에 다시 붙은 쿠폰은 「사용 안 함」 줄에서 빠진다(같은 쿠폰이 두 줄로 보이지 않는다)
    expect(evaluate(offRow.iteration.source, ctx(calculation(), local))).toEqual([]);

    const [setState] = callbacksOf(actionsOf(offRow.children.find((c: Node) => c.props?.role === 'switch'))[0], 'actions');
    const scope = { ...ctx(withoutSeven, local), offCoupon: { coupon_id: 7, name: '첫 주문 1,000원 할인' } };
    expect(evaluate(setState.params.checkout, scope)).toEqual({ auto_coupon_opt_outs: [] });
    expect(evaluate(setState.params.autoCouponOffList, scope)).toEqual([]);
  });

  /**
   * @scenario case=checkout_auto_coupons_screen_06
   *
   * @effects checkout_auto_coupons_screen_06
   */
  it('더 큰 자동 쿠폰으로 바뀌었을 때만 대체 안내가 보이고, 자동 쿠폰 이름을 알린다', () => {
    const replaced = byId(root, 'checkout_auto_coupon_replaced');
    expect(evaluate(replaced.if, ctx(calculation()))).toBe(false);
    const calc = calculation({ metadata: { auto_coupons: { coupon_ids: [7, 9], replaced_coupon_issue_ids: [55] } } });
    expect(evaluate(replaced.if, ctx(calc))).toBe(true);
    const text: string = replaced.children.find((c: Node) => c.name === 'Span').text;
    expect(text.startsWith('$t:shop.sale.auto_coupon_replaced|name=')).toBe(true);
    const nameExpr = text.slice('$t:shop.sale.auto_coupon_replaced|name='.length);
    expect(evaluate(nameExpr, ctx(calc))).toBe('첫 주문 1,000원 할인, 주문 자동 할인');
  });
});

describe('주문서 요약 — 할인 줄 분리와 재계산 잠금', () => {
  const root = summaryPartial as Node;

  /**
   * @scenario case=checkout_auto_coupons_screen_07
   *
   * @effects checkout_auto_coupons_screen_07
   */
  it('판매가 할인 줄은 값이 있을 때만, 등급 배송비 줄도 값이 있을 때만 보인다', () => {
    const sale = byId(root, 'checkout_sale_discount_row');
    const gradeShipping = byId(root, 'checkout_grade_shipping_row');
    expect(evaluate(sale.if, ctx(calculation()))).toBe(true);
    expect(evaluate(gradeShipping.if, ctx(calculation()))).toBe(true);
    const zero = calculation({ summary: { sale_discount: 0, grade_shipping_discount: 0 } });
    expect(evaluate(sale.if, ctx(zero))).toBe(false);
    expect(evaluate(gradeShipping.if, ctx(zero))).toBe(false);
    // 등급 배송비 할인은 「할인 합계」(summary.total_discount)에 들어 있다(4-H-3) — 그 합계의 상세(showDiscountDetails) 안에
    // 있어야 배송비 상세와 이중으로 읽히지 않는다
    const discountDetails = findOne(root, (n) => n.if === '{{_local.showDiscountDetails}}');
    expect(findAll(discountDetails, (n) => n.id === 'checkout_grade_shipping_row')).toHaveLength(1);
  });

  /**
   * @scenario case=checkout_auto_coupons_screen_08
   *
   * @effects checkout_auto_coupons_screen_08
   */
  it('쿠폰 상세 줄은 자동 적용 쿠폰에 「자동」 표시를 붙인다', () => {
    const pCouponName = findOne(root, (n) => typeof n.text === 'string' && n.text.startsWith('{{raw:pCoupon.name}}'));
    expect(evaluate(pCouponName.text.slice('{{raw:pCoupon.name}}'.length), { pCoupon: { auto_applied: true }, $t })).toBe(' · shop.sale.auto_coupon_mark');
    expect(evaluate(pCouponName.text.slice('{{raw:pCoupon.name}}'.length), { pCoupon: { auto_applied: false }, $t })).toBe('');
  });

  /**
   * @scenario case=checkout_auto_coupons_screen_09
   *
   * @effects checkout_auto_coupons_screen_09
   */
  it('다시 계산하는 동안 [결제하기] 를 잠그고 「다시 계산 중」 을 보인다', () => {
    const button = byId(root, 'checkout_pay_button');
    expect(button.props.disabled).toContain('!!_local.checkoutRecalculating');
    const note = byId(root, 'checkout_recalculating');
    expect(evaluate(note.if, { _local: { checkoutRecalculating: true } })).toBe(true);
    expect(evaluate(note.if, { _local: {} })).toBe(false);
  });

  /**
   * @scenario case=checkout_auto_coupons_screen_10
   *
   * @effects checkout_auto_coupons_screen_10
   */
  it('주문 생성 422 — 타임세일 한도(quota·per_user)·금액 변경은 전용 문구로 알리고 주문서를 다시 받는다', () => {
    const create = findOne(root, (n) => n.handler === 'apiCall' && n.target === '/api/modules/sirsoft-ecommerce/user/orders');
    const toast = callbacksOf(create, 'onError').find((a: Node) => a.handler === 'toast');
    const refetch = callbacksOf(create, 'onError').find((a: Node) => a.handler === 'refetchDataSource');
    const err = (errors: Record<string, unknown>) => ({ error: { errors, message: '서버 문구' }, $t });
    expect(evaluate(toast.params.message, err({ code: 'time_sale_limit_exceeded', limit_type: 'quota', limit: 100 }))).toBe('shop.sale.limit_quota');
    // 식 엔진의 $t 는 키를 돌려준다 — 한도 값은 같은 식이 { limit } 로 넘긴다
    expect(evaluate(toast.params.message, err({ code: 'time_sale_limit_exceeded', limit_type: 'per_user', limit: 2 }))).toMatch(/^shop\.sale\.limit_per_user/);
    expect(toast.params.message).toContain("$t('shop.sale.limit_per_user', { limit: error.errors?.limit ?? '' })");
    expect(evaluate(toast.params.message, err({ code: 'amount_changed', stored_amount: 10000, recalculated_amount: 11000 }))).toBe('shop.sale.amount_changed');
    expect(evaluate(toast.params.message, err({}))).toBe('서버 문구');
    // 까닭이 따로 온 거절(마일리지 사용 불가·재고 부족)은 「주문 생성에 실패했습니다」가 아니라 그 까닭을 보인다 (7.2.3 실측 X2-D7)
    const why = err({ code: 'mileage_usage_not_allowed', detail: '최소 사용 금액은 20,000점입니다.' });
    expect(evaluate(toast.params.message, why)).toBe('최소 사용 금액은 20,000점입니다.');
    const inline = callbacksOf(create, 'onError').find((a: Node) => a.handler === 'setState' && 'orderError' in (a.params ?? {}));
    expect(evaluate(inline.params.orderError, why)).toBe('최소 사용 금액은 20,000점입니다.');
    expect(evaluate(refetch.if, why)).toBe(true);
    expect(evaluate(refetch.if, err({ code: 'amount_changed' }))).toBe(true);
    expect(evaluate(refetch.if, err({ code: 'time_sale_limit_exceeded' }))).toBe(true);
    expect(evaluate(refetch.if, err({ code: 'other' }))).toBe(false);
  });
});

describe('결제수단 변경 재계산', () => {
  /**
   * @scenario case=checkout_auto_coupons_screen_11
   *
   * @effects checkout_auto_coupons_screen_11
   */
  it('결제수단을 고르면 재계산 표지를 켜고, 응답·실패에서 끈다', () => {
    const put = findOne(paymentPartial, (n) => n.handler === 'apiCall' && n.params?.method === 'PUT');
    const sequence = findOne(paymentPartial, (n) => n.handler === 'sequence' && callbacksOf(n, 'actions').includes(put));
    const before = callbacksOf(sequence, 'actions')[callbacksOf(sequence, 'actions').indexOf(put) - 1];
    expect(before.params.checkoutRecalculating).toBe(true);
    expect(callbacksOf(put, 'onSuccess').some((a: Node) => a.handler === 'setState' && a.params.checkoutRecalculating === false)).toBe(true);
    expect(callbacksOf(put, 'onError').some((a: Node) => a.handler === 'setState' && a.params.checkoutRecalculating === false)).toBe(true);
  });

  /**
   * @scenario case=checkout_auto_coupons_screen_14
   *
   * @effects checkout_auto_coupons_screen_14
   */
  it('결제수단 클릭 PUT 은 payment_method_affects_price 와 무관하게 보낸다 (적립 안 하는 결제수단의 적립 예정 재계산이 같은 요청을 쓴다)', () => {
    // 계획 4-H-4 는 「플래그 false 면 요청을 보내지 않는다」였으나, 이 PUT 은 이전부터 있던
    // 「적립하지 않는 결제수단이면 적립 예정 0」 재계산 요청이다. 플래그로 막으면 그 기존 동작이 깨지므로
    // 조건 없이 보낸다(validate-plan 1차 역기재 「다르게 판단한 것」).
    const put = findOne(paymentPartial, (n) => n.handler === 'apiCall' && n.params?.method === 'PUT');
    expect(put).toBeDefined();
    expect(put.if).toBeUndefined();
  });

  /**
   * @scenario case=checkout_auto_coupons_screen_12
   *
   * @effects checkout_auto_coupons_screen_12
   */
  it('결제수단이 할인에 영향을 줄 때만 안내 줄이 보인다', () => {
    const note = byId(paymentPartial, 'checkout_payment_affects_price');
    expect(evaluate(note.if, ctx(calculation({ metadata: { payment_method_affects_price: true } })))).toBe(true);
    expect(evaluate(note.if, ctx(calculation()))).toBe(false);
  });

  /**
   * @scenario case=checkout_auto_coupons_screen_13
   *
   * @effects checkout_auto_coupons_screen_13
   */
  it('주문서 화면이 자동 적용 묶음을 쿠폰 카드 앞에 넣고, 재계산 표지·끈 목록 기본값을 둔다', () => {
    const json = JSON.stringify(checkoutLayout);
    expect(json.indexOf('_checkout_auto_coupons')).toBeGreaterThan(-1);
    expect(json.indexOf('_checkout_auto_coupons')).toBeLessThan(json.indexOf('_checkout_discount'));
    const initLocal = (checkoutLayout as Node).state ?? (checkoutLayout as Node).initLocal ?? (checkoutLayout as Node).init_local;
    expect(JSON.stringify(initLocal ?? checkoutLayout)).toContain('"checkoutRecalculating":false');
    expect(JSON.stringify(initLocal ?? checkoutLayout)).toContain('"autoCouponOffList":[]');
  });
});
