/**
 * @file checkout-payment-method-selectable.test.ts
 * @description 주문서 결제수단 — 고객이 고를 수 없는 수단(포인트결제·예치금결제·무료)은 목록·기본 선택·잠금 판정에서 빠지는지.
 *
 * 결함: 결제수단 칸·「사용 가능한 결제 방법 없음」 안내·[결제하기] 잠금·기본 선택 계산이 모두 `is_active` 만 봐서,
 *   포인트결제가 켜진 상점(옛 설정·API 저장)에선 주문서에 「포인트결제」 가 나왔다. 서버는 그 수단을 고른 주문을
 *   422(payment_method_not_selectable)로 거절하므로, 고객은 고를 수 있는 것처럼 보이는 수단으로 결제할 수 없었다.
 *   공개 결제 설정은 수단마다 `customer_selectable` 을 싣는다. (이커머스 전수 실측 S4 — S4-D14, EC-206)
 *
 * 결함 2: 고를 수단이 0개면 기본 선택 계산값이 'dbank' 로 떨어져, 「지금 선택할 수 있는 결제 방법이 없습니다」 안내 밑에
 *   무통장 입력 칸(계좌가 하나도 없는 「입금할 계좌 선택*」·입금자명·환불 계좌)이 함께 그려졌다. 설치 기본값(입금 계좌 비활성)
 *   상점의 주문서가 그 화면이다. 무통장 칸은 무통장이 실제로 고를 수 있는 수단일 때만 그린다. (브라우저 실측 캠페인 D9)
 *
 * 결함 3: 고른 계좌 표시가 은행 코드만 봐서 같은 은행 계좌가 함께 켜졌다. 주문서를 연 뒤 운영자가 계좌번호를 바꾸면 거절 뒤 다시 받은
 *   새 계좌가 고른 것으로 보이는데 보내는 값은 옛 계좌라, 다시 누르기 전에는 결제할 때마다 거절됐다.
 */

import { describe, it, expect } from 'vitest';

import checkout from '../../../layouts/shop/checkout.json';
import checkoutPayment from '../../../layouts/partials/shop/_checkout_payment.json';
import checkoutSummary from '../../../layouts/partials/shop/_checkout_summary.json';

/** 조건에 맞는 노드를 트리에서 모두 모은다 */
function collect(node: unknown, match: (value: Record<string, unknown>) => boolean, out: Record<string, unknown>[] = []): Record<string, unknown>[] {
  if (Array.isArray(node)) {
    node.forEach((child) => collect(child, match, out));

    return out;
  }

  if (node === null || typeof node !== 'object') {
    return out;
  }

  const value = node as Record<string, unknown>;

  if (match(value)) {
    out.push(value);
  }

  Object.values(value).forEach((child) => collect(child, match, out));

  return out;
}

/** `{{ … }}` 식을 주어진 컨텍스트로 평가한다 */
function evaluate(expr: string, ctx: Record<string, unknown>): unknown {
  const body = expr.trim().replace(/^\{\{/, '').replace(/\}\}$/, '');
  const names = Object.keys(ctx);

  // eslint-disable-next-line no-new-func
  return new Function(...names, `return (${body});`)(...names.map((n) => ctx[n]));
}

const methods = [
  { id: 'point', is_active: true, customer_selectable: false },
  { id: 'card', is_active: true, customer_selectable: true },
  { id: 'dbank', is_active: false, customer_selectable: true },
  { id: 'kginicis_samsung_pay', is_active: true, customer_selectable: true, requires_ios: true },
];
const paymentSettings = { data: { order_settings: { payment_methods: methods } } };
const _global = { appConfig: { isIos: false } };

describe('주문서 결제수단 — 고객 선택 가능 수단만', () => {
  const computedDefs = (checkout as Record<string, unknown>).computed as Record<string, string>;

  /**
   * @scenario method_set=point_active
   * @effects non_selectable_hidden
   */
  it('고를 수 있는 결제수단 계산값은 비선택 수단·비활성·iOS 전용(비 iOS)을 뺀다', () => {
    expect(typeof computedDefs.selectablePaymentMethods).toBe('string');
    const list = evaluate(computedDefs.selectablePaymentMethods, { paymentSettings, _global, _local: {}, checkoutData: undefined }) as { id: string }[];

    expect(list.map((m) => m.id)).toEqual(['card']);

    // 결제 통화 허용 목록(주문서 계산 응답 allowed_payment_methods)이 오면 그 밖의 수단도 뺀다 — 같은 계산값이 거른다
    const blocked = evaluate(computedDefs.selectablePaymentMethods, {
      paymentSettings,
      _global,
      _local: {},
      checkoutData: { data: { allowed_payment_methods: ['dbank'] } },
    }) as { id: string }[];

    expect(blocked).toEqual([]);
  });

  /**
   * @scenario method_set=point_active
   * @effects default_selection_skips_non_selectable
   */
  it('기본 선택은 첫 고객 선택 가능 수단이다(포인트결제 아님)', () => {
    const _computed = { selectablePaymentMethods: [{ id: 'card' }] };

    expect(evaluate(computedDefs.selectedPaymentMethod, { paymentSettings, _global, _local: {}, _computed, checkoutData: undefined })).toBe('card');
  });

  /**
   * @scenario method_set=only_non_selectable
   * @effects empty_notice_and_pay_locked
   */
  it('결제수단 칸·빈 목록 안내·결제하기 잠금이 같은 계산값을 본다', () => {
    const list = collect(checkoutPayment, (v) => typeof v.iteration === 'object' && JSON.stringify(v.iteration).includes('method'))[0]
      ?? collect(checkoutPayment, (v) => JSON.stringify(v).includes('data-payment-method') && typeof v.iteration === 'object')[0];
    const raw = JSON.stringify(checkoutPayment);
    const summaryRaw = JSON.stringify(checkoutSummary);

    expect(list).toBeDefined();
    expect(JSON.stringify(list.iteration)).toContain('_computed.selectablePaymentMethods');
    expect(raw).toContain('(_computed.selectablePaymentMethods ?? []).length === 0');
    expect(summaryRaw).toContain('!(_computed.selectablePaymentMethods ?? []).length');
    expect(raw).not.toContain('payment_methods ?? []).filter(m => m.is_active');
    expect(summaryRaw).not.toContain('payment_methods ?? []).some(m => m.is_active');
  });

  /**
   * @scenario method_set=only_non_selectable
   * @effects dbank_form_hidden_when_none_selectable
   */
  it('고를 수단이 0개면(기본 선택이 dbank 로 떨어져도) 무통장 입력 칸을 그리지 않는다', () => {
    const blocks = collect(checkoutPayment, (v) => typeof v.if === 'string' && (v.if as string).includes("selectedPaymentMethod === 'dbank'"));

    expect(blocks).toHaveLength(1);
    const cond = blocks[0].if as string;
    const _computedNone = { selectedPaymentMethod: 'dbank', selectablePaymentMethods: [] };
    const _computedDbank = { selectedPaymentMethod: 'dbank', selectablePaymentMethods: [{ id: 'dbank' }] };

    // 0개일 때 기본 선택 계산값은 여전히 'dbank' 로 떨어진다 — 그래서 칸 쪽이 막아야 한다
    expect(evaluate(computedDefs.selectedPaymentMethod, { paymentSettings, _global, _local: {}, _computed: { selectablePaymentMethods: [] }, checkoutData: undefined })).toBe('dbank');
    expect(Boolean(evaluate(cond, { _computed: _computedNone }))).toBe(false);
    expect(Boolean(evaluate(cond, { _computed: _computedDbank }))).toBe(true);
  });

  /**
   * @scenario method_set=dbank_accounts
   * @effects only_the_picked_account_looks_selected
   */
  it('고른 표시는 은행·계좌번호·예금주가 모두 같은 계좌 하나에만 켜진다', () => {
    const list = collect(checkoutPayment, (v) => (v.iteration as Record<string, unknown> | undefined)?.item_var === 'bank')[0];
    const texts = [...JSON.stringify(list).matchAll(/"(\{\{[^"]*selectedDbank[^"]*\}\})"/g)].map((m) => m[1]);
    const marks = [...new Set(texts.map((text) => text.slice(2).split(" ? '")[0]))];
    expect(texts).toHaveLength(4); // 테두리 · 동그라미 모양 · 채움 · 색
    expect(marks).toHaveLength(1);

    const first = { bank_code: '004', account_number: '110-1', account_holder: '상점', bank_name: '은행', is_active: true };
    const second = { ...first, account_number: '220-2' };
    const isOn = (selectedDbank: unknown, bank: unknown): boolean => Boolean(evaluate(marks[0], { _local: { selectedDbank }, bank }));

    expect(isOn(null, first)).toBe(false);
    // 같은 은행 계좌가 둘이면 고른 쪽만 켜진다
    expect([isOn(second, first), isOn(second, second)]).toEqual([false, true]);
    // 주문서를 연 뒤 운영자가 계좌번호나 예금주를 바꾸면 새 계좌는 고르지 않은 것으로 보인다
    expect(isOn(first, { ...first, account_number: '330-3' })).toBe(false);
    expect(isOn(first, { ...first, account_holder: '새 상점' })).toBe(false);
  });
});
