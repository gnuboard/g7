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
  const m = /^\{\{([\s\S]*)\}\}$/.exec(expr.trim());
  if (!m) return expr;
  // eslint-disable-next-line no-new-func
  return new Function(...Object.keys(scope), `return (${m[1]});`)(...Object.values(scope));
}

/** 성공 처리 목록을 돌려 뜨는 알림(type·message 키)을 모은다 */
function toastsOf(actions: Node[], scope: Record<string, unknown>): Array<{ type: string; message: string }> {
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
