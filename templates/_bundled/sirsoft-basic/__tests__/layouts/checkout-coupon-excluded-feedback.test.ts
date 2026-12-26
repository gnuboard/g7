/**
 * @file checkout-coupon-excluded-feedback.test.ts
 * @description 주문서의 주문 쿠폰·배송비 쿠폰을 골랐는데 서버가 그 쿠폰을 빼고 계산하면 「적용되었습니다」 대신 「일부 쿠폰을 적용할 수 없어 제외」 안내를 띄운다
 *
 * 서버(OrderCalculationService)는 중복 사용 불가 쿠폰을 다른 쿠폰과 함께 고르면 그 쿠폰을 할인에서 빼고
 * `validation_errors` 에 담아 돌려준다. 상품 쿠폰 칸은 그때 경고를 띄우는데, 주문 쿠폰·배송비 쿠폰 칸은
 * 응답과 상관없이 「쿠폰이 적용되었습니다」 를 띄워, 회원은 할인되지 않은 쿠폰이 적용된 줄로 안다(2차 캠페인 D17).
 *
 * 구운 레이아웃 JSON 의 성공 처리를 작은 해석기로 돌려 어떤 알림이 뜨는지 본다(conditions 는 첫 참 갈래 또는 조건 없는 갈래).
 *
 * @scenario-manifest tests/scenarios/checkout-coupon-excluded-feedback.yaml
 */

import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect } from 'vitest';

type Node = Record<string, any>;

const FILE = path.resolve(__dirname, '../../layouts/partials/shop/_checkout_discount.json');

function walk(node: unknown, visit: (found: Node) => void): void {
  if (!node || typeof node !== 'object') return;
  if (!Array.isArray(node)) visit(node as Node);
  for (const value of Object.values(node as Node)) walk(value, visit);
}

/** `{{식}}` 하나를 response·$event 로 평가한다 */
function evaluate(expr: string, scope: Record<string, unknown>): unknown {
  const m = /^\{\{(?:raw:)?([\s\S]*)\}\}$/.exec(expr.trim());
  if (!m) return expr;
  // eslint-disable-next-line no-new-func
  return new Function(...Object.keys(scope), `return (${m[1]});`)(...Object.values(scope));
}

/** 성공 처리 목록을 돌려 뜨는 알림(type·message 키)을 모은다 */
function toastsOf(actions: Node[], given: Record<string, unknown>): Array<{ type: string; message: string }> {
  // 금액 비교 안내가 읽는 주문서 값 — 여기서는 금액이 그대로다
  const scope = { checkoutData: { data: {} }, _local: {}, _global: {}, ...given };
  const out: Array<{ type: string; message: string }> = [];
  const run = (a: Node) => {
    if (a.if !== undefined && !evaluate(a.if, scope)) return;
    if (a.handler === 'toast') {
      out.push({ type: String(a.params?.type), message: String(evaluate(String(a.params?.message), scope)) });
    } else if (a.handler === 'conditions') {
      const branch = (a.conditions as Node[]).find((c) => c.if === undefined || evaluate(c.if, scope));
      if (branch) [].concat(branch.then).forEach(run);
    } else if (a.handler === 'sequence') {
      (a.actions as Node[]).forEach(run);
    }
  };
  actions.forEach(run);
  return out;
}

function successOf(selectName: string): Node[] {
  const layout = JSON.parse(fs.readFileSync(FILE, 'utf8'));
  let found: Node | null = null;
  walk(layout, (n) => {
    if (n.props?.name === selectName) found = n;
  });
  expect(found, `${selectName} 칸`).not.toBeNull();
  let api: Node | null = null;
  walk((found as Node).actions, (n) => {
    if (n.handler === 'apiCall' && String(n.target).includes('/checkout')) api = n;
  });
  expect(api, `${selectName} 계산 요청`).not.toBeNull();
  return (api as Node).onSuccess as Node[];
}

describe.each([
  ['order_coupon_issue_id', 'order_coupon_applied'],
  ['shipping_coupon_issue_id', 'shipping_coupon_applied'],
])('주문서 %s — 쿠폰이 빠진 계산 결과의 안내', (selectName, appliedKey) => {
  // @scenario check=excluded
  // @effects checkout_coupon_excluded_shows_warning_not_applied
  it('서버가 쿠폰을 빼고 계산하면(validation_errors) 「적용되었습니다」 없이 제외 안내만 띄운다', () => {
    const toasts = toastsOf(successOf(selectName), {
      response: { data: { validation_errors: [{ code: 'coupon_not_combinable' }] } },
      $event: { target: { value: '123' } },
    });
    expect(toasts).toEqual([{ type: 'warning', message: '$t:shop.checkout.coupon_not_applied' }]);
  });

  // @scenario check=applied
  // @effects checkout_coupon_applied_shows_success
  it('그대로 적용되면 「적용되었습니다」 를 띄운다', () => {
    const toasts = toastsOf(successOf(selectName), {
      response: { data: { validation_errors: [] } },
      $event: { target: { value: '123' } },
    });
    expect(toasts).toEqual([{ type: 'success', message: `$t:shop.checkout.${appliedKey}` }]);
  });

  // @scenario check=cleared
  // @effects checkout_coupon_cleared_shows_removed
  it('쿠폰을 비우면 「해제되었습니다」 를 띄운다', () => {
    const toasts = toastsOf(successOf(selectName), {
      response: { data: { validation_errors: [] } },
      $event: { target: { value: '' } },
    });
    expect(toasts).toEqual([{ type: 'success', message: `$t:shop.checkout.${appliedKey.replace('applied', 'removed')}` }]);
  });
});

describe('쿠폰 칸이 아닌 곳에서 다시 계산해 쿠폰이 빠질 때', () => {
  const read = (file: string) => JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../layouts/partials/shop', file), 'utf8'));

  // @scenario check=excluded
  // @effects checkout_payment_change_warns_excluded_coupon
  it('결제수단을 바꿔 쿠폰이 빠지면 제외 안내를 띄우고, 빠지지 않으면 띄우지 않는다', () => {
    let api: Node | null = null;
    walk(read('_checkout_payment.json'), (n) => {
      if (n.handler === 'apiCall' && String(n.target).endsWith('/checkout')) api = n;
    });
    const success = (api as unknown as Node).onSuccess as Node[];
    expect(toastsOf(success, { response: { data: { validation_errors: [{ code: 'min_amount' }] } } }))
      .toEqual([{ type: 'warning', message: '$t:shop.checkout.coupon_not_applied' }]);
    expect(toastsOf(success, { response: { data: { validation_errors: [] } } })).toEqual([]);
  });

  // @scenario check=excluded
  // @effects checkout_excluded_coupon_notice_stays_in_section
  it('할인 칸에 제외 안내가 남는다 — 배송지·마일리지 변경과 새로고침 뒤에도 보인다', () => {
    let notice: Node | null = null;
    walk(read('_checkout_discount.json'), (n) => {
      if (n.props?.['data-testid'] === 'checkout-coupons-excluded') notice = n;
    });
    expect(notice).not.toBeNull();
    const shown = (errors: unknown) => evaluate((notice as unknown as Node).if, { checkoutData: { data: { validation_errors: errors } } });
    expect(shown([{ code: 'min_amount' }])).toBe(true);
    expect(shown([])).toBe(false);
    expect(shown(undefined)).toBe(false);
    expect(JSON.stringify(notice)).toContain('$t:shop.checkout.coupon_not_applied');
  });

  // @scenario check=excluded
  // @effects checkout_preselected_notice_hidden_while_excluded
  it('쿠폰이 빠져 있는 동안 「할인이 가장 큰 쿠폰을 골라 두었어요」는 보이지 않는다', () => {
    let notice: Node | null = null;
    walk(read('_checkout_discount.json'), (n) => {
      if (n.props?.['data-testid'] === 'checkout-coupons-preselected') notice = n;
    });
    const shown = (errors: unknown) => evaluate((notice as unknown as Node).if, { checkoutData: { data: { coupons_preselected: true, validation_errors: errors } } });
    expect(shown([])).toBe(true);
    expect(shown(undefined)).toBe(true);
    expect(shown([{ code: 'min_amount' }])).toBe(false);
  });
});

describe('선택지에 없는 쿠폰이 담겨 있으면 칸에 보여 뺄 수 있게 한다', () => {
  const UNUSABLE = '$t:shop.checkout.coupon_unusable_selected';
  const shopDir = path.dirname(FILE);
  const selectOf = (file: string, name: string): Node => {
    let found: Node | null = null;
    walk(JSON.parse(fs.readFileSync(path.join(shopDir, file), 'utf8')), (n) => {
      if (n.props?.name === name) found = n;
    });
    expect(found, `${name} 칸`).not.toBeNull();
    return found!;
  };
  const coupon = (id: number, target_type: string) => ({ id, target_type, target_type_short_label: 't', localized_name: 'c', benefit_formatted: '1' });

  // @effects unusable_stored_coupon_is_shown_and_removable
  it.each([
    ['_checkout_items.json', 'item_coupon_1', (id: number) => ({ item_coupons: { 7: [id] } })],
    ['_checkout_items.json', 'item_coupon_2', (id: number) => ({ item_coupons: { 7: [1, id] } })],
    ['_checkout_discount.json', 'order_coupon_issue_id', (id: number) => ({ order_coupon_issue_id: id })],
    ['_checkout_discount.json', 'shipping_coupon_issue_id', (id: number) => ({ shipping_coupon_issue_id: id })],
  ])('%s %s', (file, name, stored) => {
    const options = (id: number) =>
      evaluate(selectOf(file, name).props.options, {
        $t: (key: string) => `$t:${key}`,
        _global: {},
        _local: { checkout: stored(id) },
        item: { product_option_id: 7, available_coupons: [coupon(1, 'product_amount'), coupon(2, 'product_amount')] },
        checkoutData: { data: { available_coupons: [coupon(2, 'order_amount'), coupon(2, 'shipping_fee')] } },
      }) as Array<{ value: string; label: string }>;

    expect(options(99).filter((o) => o.label === UNUSABLE)).toEqual([{ value: '99', label: UNUSABLE }]);
    expect(options(99)[0].value).toBe('');
    expect(options(2).some((o) => o.label === UNUSABLE)).toBe(false);
  });
});
