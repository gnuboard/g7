/**
 * @file sale-user-screens-notify-cart-confirm-statement.test.ts
 * @description 판매가 할인 사용자 화면 — 타임세일 시작 알림 신청 버튼(회원/비회원)·장바구니 가격 변경 안내·주문상세 자동 확정 배지·거래명세서 본문
 *
 * 식은 실제 앱과 같은 식 엔진(DataBindingEngine)으로 계산한다 — 굽기 산출(.json)의 조건식·바인딩을 그대로 읽는다.
 *  - 상품 상세: 예정 타임세일이 있을 때만 알림 상자. 신청 단추는 회원에게만(계획 410·T9(c) 「비회원: 알림 신청 버튼 0」), 회원은 신청(POST)/취소(DELETE) 를 번갈아 보낸다.
 *  - 타임세일 페이지 예정 탭: 운영자가 알림을 켠 세일(notify_enabled)만, 회원에게만 단추. 회원은 세일별로 신청 상태를 기억한다.
 *  - 장바구니: 줄에 price_changed {from, to} 가 있을 때만 바뀐 가격을 알린다.
 *  - 주문상세: 확정된 상품 중 confirm_source = auto 만 「자동 확정」 을 붙인다(user·admin 은 붙이지 않는다).
 *  - 거래명세서: 주소로 회원/비회원 API 를 가르고, 품목 줄·할인 내역·합계를 서버 값 그대로 표시한다.
 */

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import { callbacksOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

import salePricePartial from '../../layouts/partials/shop/detail/_sale_price.json';
import timeSalesLayout from '../../layouts/shop/time_sales.json';
import cartItemPartial from '../../layouts/partials/shop/_cart_item.json';
import orderItemsPartial from '../../layouts/partials/mypage/orders/_items.json';
import statementLayout from '../../layouts/mypage/orders/statement.json';

type Node = Record<string, any>;

const engine = new DataBindingEngine();

/** 식({{ }}) 하나를 식 엔진으로 계산한다 */
function evaluate(expression: string, context: Record<string, unknown>): any {
  expect(expression.startsWith('{{') && expression.endsWith('}}')).toBe(true);
  return engine.evaluateExpression(expression.slice(2, -2), context);
}

/** 글 안의 바인딩을 모두 치환한다(앱이 text 를 그리는 방식과 같다) */
function render(template: string, context: Record<string, unknown>): string {
  return engine.resolveBindings(template, context, { skipCache: true } as any);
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

const member = { currentUser: { uuid: 'u-1' } };
const guest = {};

/** 클릭 conditions 액션의 [비회원 가지, 회원 가지] */
function clickBranches(button: Node): [Node, Node] {
  const click = (button.actions ?? []).find((a: Node) => a.type === 'click');
  expect(click.handler).toBe('conditions');
  expect(click.conditions).toHaveLength(2);
  return [click.conditions[0], click.conditions[1]];
}

describe('상품 상세 — 타임세일 시작 알림 신청', () => {
  const box = byTestId(salePricePartial, 'product-timesale-upcoming');
  const button = byTestId(salePricePartial, 'product-timesale-subscribe');
  const label = button.children.find((c: Node) => c.name === 'Span');
  const upcoming = (subscribed: boolean) => ({ id: 31, starts_at_display: '2026-12-24 10:00', notify_enabled: true, subscribed });
  const ctx = (sale: unknown, global: Record<string, unknown>, local: Record<string, unknown> = {}) => ({
    product: { data: { upcoming_time_sale: sale } },
    _global: global,
    _local: local,
  });

  /**
   * @scenario case=sale_user_screens_notify_01
   *
   * @effects sale_user_screens_notify_01
   */
  it('예정 타임세일이 있을 때만 알림 상자가 보이고, 시작 시각을 알린다', () => {
    expect(evaluate(box.if, ctx(upcoming(false), member))).toBe(true);
    expect(evaluate(box.if, ctx(upcoming(false), guest))).toBe(true);
    expect(evaluate(box.if, ctx(null, member))).toBe(false);
    expect(evaluate(box.if, ctx(undefined, member))).toBe(false);
    const startsAt = box.children.find((c: Node) => c.name === 'Span');
    expect(render(startsAt.text, ctx(upcoming(false), member))).toBe('$t:shop.sale.timesale_starts_at|at=2026-12-24 10:00');
  });

  /**
   * @scenario case=sale_user_screens_notify_01
   *
   * @effects sale_user_screens_notify_01
   */
  it('운영자가 시작 알림 신청을 끈 세일이면 신청 단추가 없다(타임세일 페이지 카드와 같은 조건)', () => {
    expect(evaluate(button.if, ctx(upcoming(false), member))).toBe(true);
    // 신청은 회원만 — 비회원에게는 단추 0 (계획 410·974 T9(c))
    expect(evaluate(button.if, ctx(upcoming(false), guest))).toBe(false);
    expect(evaluate(button.if, ctx(upcoming(false), { currentUser: null }))).toBe(false);
    expect(evaluate(button.if, ctx({ ...upcoming(false), notify_enabled: false }, member))).toBe(false);
    expect(evaluate(button.if, ctx({ ...upcoming(false), notify_enabled: false }, guest))).toBe(false);
  });

  /**
   * @scenario case=sale_user_screens_notify_02
   *
   * @effects sale_user_screens_notify_02
   */
  it('비회원이 누르면 로그인 안내 창을 열고 요청하지 않는다, 회원이면 그 가지를 타지 않는다', () => {
    const [guestBranch, memberBranch] = clickBranches(button);
    expect(evaluate(guestBranch.if, ctx(upcoming(false), guest))).toBe(true);
    expect(evaluate(guestBranch.if, ctx(upcoming(false), { currentUser: null }))).toBe(true);
    expect(evaluate(guestBranch.if, ctx(upcoming(false), member))).toBe(false);
    expect(guestBranch.then).toEqual({ handler: 'openModal', target: 'login_required_modal' });
    expect(findAll(guestBranch, (n) => n.handler === 'apiCall')).toHaveLength(0);
    // 회원 가지는 조건 없는 else 이고 거기에만 요청이 있다
    expect(memberBranch.if).toBeUndefined();
    expect(findAll(memberBranch, (n) => n.handler === 'apiCall')).toHaveLength(1);
  });

  /**
   * @scenario case=sale_user_screens_notify_03
   *
   * @effects sale_user_screens_notify_03
   */
  it('회원 — 신청 전이면 POST, 신청돼 있으면 DELETE 이고, 성공하면 신청 상태를 뒤집는다(방금 바꾼 _local 이 응답값보다 앞선다)', () => {
    const [, memberBranch] = clickBranches(button);
    const [busy, apiCall] = callbacksOf(memberBranch.then, 'actions');
    expect(busy.params.timeSaleSubscribing).toBe(true);
    expect(apiCall.auth_mode).toBe('required');
    expect(render(apiCall.target, ctx(upcoming(false), member))).toBe('/api/modules/sirsoft-ecommerce/user/time-sales/31/subscription');
    expect(evaluate(apiCall.params.method, ctx(upcoming(false), member))).toBe('POST');
    expect(evaluate(apiCall.params.method, ctx(upcoming(true), member))).toBe('DELETE');
    expect(evaluate(apiCall.params.method, ctx(upcoming(true), member, { timeSaleSubs: { 31: false } }))).toBe('POST');

    const done = callbacksOf(apiCall, 'onSuccess').find((a: Node) => a.handler === 'setState');
    expect(done.params.timeSaleSubscribing).toBe(false);
    expect(evaluate(done.params.timeSaleSubs, ctx(upcoming(false), member, { timeSaleSubs: { 9: true } }))).toEqual({ 9: true, 31: true });
    expect(evaluate(done.params.timeSaleSubs, ctx(upcoming(true), member))).toEqual({ 31: false });

    // 단추 글·눌림 상태도 같은 기준
    expect(render(label.text, ctx(upcoming(false), member))).toBe('shop.sale.notify_subscribe');
    expect(render(label.text, ctx(upcoming(true), member))).toBe('shop.sale.notify_subscribed');
    expect(evaluate(button.props['aria-pressed'], ctx(upcoming(true), member))).toBe(true);
    expect(evaluate(button.props['aria-pressed'], ctx(upcoming(true), member, { timeSaleSubs: { 31: false } }))).toBe(false);
    expect(evaluate(button.props.disabled, ctx(upcoming(false), member, { timeSaleSubscribing: true }))).toBe(true);
  });

  /**
   * @scenario case=sale_user_screens_notify_04
   *
   * @effects sale_user_screens_notify_04
   */
  it('실패 — 예정이 아니게 된 세일(time_sale_not_upcoming)일 때만 상품을 다시 받는다', () => {
    const [, memberBranch] = clickBranches(button);
    const apiCall = findOne(memberBranch, (n) => n.handler === 'apiCall');
    const refetch = callbacksOf(apiCall, 'onError').find((a: Node) => a.handler === 'refetchDataSource');
    expect(refetch.params.dataSourceId).toBe('product');
    expect(evaluate(refetch.if, { error: { errors: { code: 'time_sale_not_upcoming' } } })).toBe(true);
    expect(evaluate(refetch.if, { error: { error_code: 'time_sale_not_upcoming' } })).toBe(true);
    expect(evaluate(refetch.if, { error: { errors: { code: 'other' } } })).toBe(false);
  });
});

describe('상품 상세 — 상품에서 상품으로 옮겨 간 뒤의 타임세일 상태', () => {
  const ctx = (productId: number, local: Record<string, unknown>) => ({
    product: { data: { id: productId, upcoming_time_sale: { id: 32, subscribed: false } } },
    _computed: { timesaleBadge: { ends_at: '2026-12-24T01:00:00Z' } },
    _global: member,
    _local: local,
  });

  /**
   * @scenario case=sale_user_screens_product_switch_ended
   *
   * @effects sale_user_screens_product_switch_ended
   */
  it('세일이 끝난 상품에서만 「세일 종료」를 보이고, 다른 상품으로 옮기면 그 상품의 남은 시간을 보인다', () => {
    const countdown = byTestId(salePricePartial, 'product-timesale-countdown');
    const ended = byTestId(salePricePartial, 'product-timesale-ended');
    const onExpire = findAll(countdown, (n) => n.handler === 'setState')[0];
    const local = Object.fromEntries(
      Object.entries(onExpire.params).filter(([key]) => key !== 'target').map(([key, value]) => [key, typeof value === 'string' && value.startsWith('{{') ? evaluate(value, ctx(285, {})) : value]),
    );

    expect(evaluate(ended.if, ctx(285, {}))).toBe(false);
    expect(evaluate(ended.if, ctx(285, local))).toBe(true);
    expect(evaluate(countdown.if, ctx(285, local))).toBe(false);
    expect(evaluate(ended.if, ctx(197, local))).toBe(false);
    expect(evaluate(countdown.if, ctx(197, local))).toBe(true);
  });

  /**
   * @scenario case=sale_user_screens_next_sale_after_ended
   *
   * @effects sale_user_screens_next_sale_after_ended
   */
  it('같은 상품에 다음 세일이 바로 이어지면 종료 안내 대신 새 세일의 남은 시간을 보인다', () => {
    const countdown = byTestId(salePricePartial, 'product-timesale-countdown');
    const ended = byTestId(salePricePartial, 'product-timesale-ended');
    const at = (badge: unknown) => ({
      product: { data: { id: 285 } }, _global: {}, _computed: { timesaleBadge: badge },
      _local: { timeSaleEndedProductId: 285, timeSaleEndedAt: '2026-12-21T10:00:00+09:00' },
    });
    const shown = (badge: unknown) => [evaluate(countdown.if, at(badge)), evaluate(ended.if, at(badge))];

    expect(shown({ ends_at: '2026-12-21T10:00:00+09:00' })).toEqual([false, true]);
    expect(shown(null)).toEqual([false, true]);
    expect(shown({ ends_at: '2026-12-22T10:00:00+09:00' })).toEqual([true, false]);
    expect(findAll(countdown, (n) => n.handler === 'setState')[0].params.timeSaleEndedAt).toBe('{{_computed.timesaleBadge?.ends_at}}');
  });

  /**
   * @scenario case=sale_user_screens_product_switch_subscription
   *
   * @effects sale_user_screens_product_switch_subscription
   */
  it('한 세일에서 신청한 상태가 다른 예정 세일의 단추로 번지지 않는다', () => {
    const button = byTestId(salePricePartial, 'product-timesale-subscribe');
    const apiCall = findOne(button, (n) => n.handler === 'apiCall');
    const local = { timeSaleSubscribed: true, timeSaleSubs: { 31: true } };

    expect(evaluate(button.props['aria-pressed'], ctx(197, local))).toBe(false);
    expect(evaluate(apiCall.params.method, ctx(197, local))).toBe('POST');
  });
});

describe('타임세일 남은 시간과 진행 중 탭의 신청 취소', () => {
  /**
   * @scenario case=sale_user_screens_detail_server_time
   *
   * @effects sale_user_screens_detail_server_time
   */
  it('상품 상세의 남은 시간도 서버 시각으로 센다', () => {
    const countdown = byTestId(salePricePartial, 'product-timesale-countdown');
    const node = findOne(countdown, (n) => n.name === 'SaleCountdown');
    expect(evaluate(node.props.serverTime, { product: { data: { server_time: '2026-12-21T10:00:00+09:00' } } })).toBe('2026-12-21T10:00:00+09:00');
  });

  /**
   * @scenario case=sale_user_screens_ongoing_unsubscribe
   *
   * @effects sale_user_screens_ongoing_unsubscribe
   */
  it('시작 알림 메일의 주소로 온 회원은 진행 중 탭에서 신청을 취소할 수 있고, 취소하면 단추가 사라진다', () => {
    const button = byId(timeSalesLayout, 'time_sale_unsubscribe_{{sale.id}}');
    const shown = (subscribed: boolean, global: Node, local: Node = {}) => evaluate(button.if, { sale: { id: 5, subscribed }, _global: global, _local: local });
    expect([shown(true, member), shown(false, member), shown(true, {}), shown(true, member, { timeSaleSubs: { 5: false } })]).toEqual([true, false, false, false]);

    const apiCall = findOne(button, (n) => n.handler === 'apiCall');
    expect(apiCall.params.method).toBe('DELETE');
    expect(render(apiCall.target, { sale: { id: 5 } })).toBe('/api/modules/sirsoft-ecommerce/user/time-sales/5/subscription');
    const done = callbacksOf(apiCall, 'onSuccess').find((a: Node) => a.handler === 'setState');
    expect(evaluate(done.params.timeSaleSubs, { sale: { id: 5 }, _local: { timeSaleSubs: { 7: true } } })).toEqual({ 7: true, 5: false });
    expect(button.children.find((c: Node) => c.name === 'Span').text).toBe('$t:shop.sale.notify_subscribed');
  });

  /**
   * @scenario case=sale_user_screens_mail_button_name
   *
   * @effects sale_user_screens_mail_button_name
   */
  it('시작 알림 메일이 가리키는 단추 이름이 화면의 단추 이름과 같다', () => {
    const root = resolve(__dirname, '../../../../..');
    const read = (path: string) => readFileSync(resolve(root, path), 'utf8');
    const label = (path: string) => JSON.parse(read(path)).sale.notify_subscribed;
    const mail = read('modules/_bundled/sirsoft-ecommerce/module.php');
    expect(mail).toContain(`{unsubscribe_url} 에서 [${label('templates/_bundled/sirsoft-basic/lang/partial/ko/shop.json')}]`);
    expect(mail).toContain(`press [${label('templates/_bundled/sirsoft-basic/lang/partial/en/shop.json')}]`);
    expect(read('lang-packs/_bundled/g7-module-sirsoft-ecommerce-ja/seed/notifications.json'))
      .toContain(`{unsubscribe_url} で［${label('lang-packs/_bundled/g7-template-sirsoft-basic-ja/frontend/partial/shop.json')}］`);
  });
});

describe('타임세일 페이지 예정 탭 — 시작 알림 신청', () => {
  const button = byId(timeSalesLayout, 'time_sale_subscribe_{{sale.id}}');
  const label = button.children.find((c: Node) => c.name === 'Span');
  const sale = (over: Record<string, unknown> = {}) => ({ id: 5, notify_enabled: true, subscribed: false, ...over });
  const ctx = (s: unknown, global: Record<string, unknown>, local: Record<string, unknown> = {}) => ({ sale: s, _global: global, _local: local });

  /**
   * @scenario case=sale_user_screens_notify_05
   *
   * @effects sale_user_screens_notify_05
   */
  it('운영자가 알림을 켠 세일만, 회원에게만 단추가 보인다', () => {
    expect(evaluate(button.if, ctx(sale(), member))).toBe(true);
    // 신청은 회원만 — 비회원에게는 단추 0 (계획 410·974 T9(c))
    expect(evaluate(button.if, ctx(sale(), guest))).toBe(false);
    expect(evaluate(button.if, ctx(sale({ notify_enabled: false }), member))).toBe(false);
  });

  /**
   * @scenario case=sale_user_screens_notify_06
   *
   * @effects sale_user_screens_notify_06
   */
  it('비회원은 로그인으로 보내고(요청 없음), 회원은 세일별 신청 상태로 POST/DELETE 를 고르고 성공하면 그 세일만 뒤집는다', () => {
    const [guestBranch, memberBranch] = clickBranches(button);
    expect(evaluate(guestBranch.if, ctx(sale(), guest))).toBe(true);
    expect(evaluate(guestBranch.if, ctx(sale(), member))).toBe(false);
    expect(guestBranch.then).toEqual({ handler: 'redirectToLoginWithReturn' });
    expect(findAll(guestBranch, (n) => n.handler === 'apiCall')).toHaveLength(0);
    expect(memberBranch.if).toBeUndefined();

    const [busy, apiCall] = callbacksOf(memberBranch.then, 'actions');
    expect(evaluate(busy.params.timeSaleSubBusy, ctx(sale(), member))).toBe(5);
    expect(apiCall.auth_mode).toBe('required');
    expect(render(apiCall.target, ctx(sale(), member))).toBe('/api/modules/sirsoft-ecommerce/user/time-sales/5/subscription');
    expect(evaluate(apiCall.params.method, ctx(sale(), member))).toBe('POST');
    expect(evaluate(apiCall.params.method, ctx(sale({ subscribed: true }), member))).toBe('DELETE');
    expect(evaluate(apiCall.params.method, ctx(sale({ subscribed: true }), member, { timeSaleSubs: { 5: false } }))).toBe('POST');

    const done = callbacksOf(apiCall, 'onSuccess').find((a: Node) => a.handler === 'setState');
    expect(done.params.timeSaleSubBusy).toBeNull();
    expect(evaluate(done.params.timeSaleSubs, ctx(sale(), member, { timeSaleSubs: { 9: true } }))).toEqual({ 9: true, 5: true });
    expect(evaluate(done.params.timeSaleSubs, ctx(sale({ subscribed: true }), member))).toEqual({ 5: false });

    const refetch = callbacksOf(apiCall, 'onError').find((a: Node) => a.handler === 'refetchDataSource');
    expect(refetch.params.dataSourceId).toBe('upcomingTimeSales');
    expect(evaluate(refetch.if, { error: { errors: { code: 'time_sale_not_upcoming' } } })).toBe(true);
    expect(evaluate(refetch.if, { error: { errors: { code: 'other' } } })).toBe(false);
  });

  /**
   * @scenario case=sale_user_screens_notify_07
   *
   * @effects sale_user_screens_notify_07
   */
  it('단추 글·눌림·잠금은 그 세일의 신청 상태와 처리 중 세일 ID 를 따른다', () => {
    expect(render(label.text, ctx(sale(), member))).toBe('shop.sale.notify_subscribe');
    expect(render(label.text, ctx(sale({ subscribed: true }), member))).toBe('shop.sale.notify_subscribed');
    expect(render(label.text, ctx(sale(), member, { timeSaleSubs: { 5: true } }))).toBe('shop.sale.notify_subscribed');
    expect(evaluate(button.props['aria-pressed'], ctx(sale(), member, { timeSaleSubs: { 5: true } }))).toBe(true);
    expect(evaluate(button.props['aria-pressed'], ctx(sale(), member, { timeSaleSubs: { 6: true } }))).toBe(false);
    expect(evaluate(button.props.disabled, ctx(sale(), member, { timeSaleSubBusy: 5 }))).toBe(true);
    expect(evaluate(button.props.disabled, ctx(sale(), member, { timeSaleSubBusy: 6 }))).toBe(false);
  });
});

describe('장바구니 — 가격 변경 안내', () => {
  const note = byId(cartItemPartial, 'cart_item_price_changed_{{item.id}}');
  const text = note.children.find((c: Node) => c.name === 'Span');

  /**
   * @scenario case=sale_user_screens_cart_01
   *
   * @effects sale_user_screens_cart_01
   */
  it('price_changed 가 있을 때만 안내가 보이고, 담을 때·지금 단가를 그대로 알린다', () => {
    const changed = { id: 3, price_changed: { from: 8000, from_formatted: '8,000원', to: 10000, to_formatted: '10,000원' } };
    expect(evaluate(note.if, { item: changed })).toBe(true);
    expect(evaluate(note.if, { item: { id: 3, price_changed: null } })).toBe(false);
    expect(evaluate(note.if, { item: { id: 3 } })).toBe(false);
    expect(render(text.text, { item: changed })).toBe('$t:shop.sale.cart_price_changed|from=8,000원|to=10,000원');
  });
});

describe('주문상세 — 자동 확정 배지', () => {
  const badges = findAll(orderItemsPartial, (n) => n.props?.['data-testid'] === 'order-item-auto-confirmed');

  /**
   * @scenario case=sale_user_screens_confirm_01
   *
   * @effects sale_user_screens_confirm_01
   */
  it('모바일·PC 두 배지 모두 확정 상품의 confirm_source = auto 에만 붙는다 (user·admin·없음·미확정은 붙지 않는다)', () => {
    expect(badges).toHaveLength(2);
    for (const badge of badges) {
      expect(badge.text).toBe('· $t:mypage.order_detail.auto_confirmed');
      expect(evaluate(badge.if, { item: { option_status: 'confirmed', confirm_source: 'auto' } })).toBe(true);
      expect(evaluate(badge.if, { item: { option_status: 'confirmed', confirm_source: 'user' } })).toBe(false);
      expect(evaluate(badge.if, { item: { option_status: 'confirmed', confirm_source: 'admin' } })).toBe(false);
      expect(evaluate(badge.if, { item: { option_status: 'confirmed', confirm_source: null } })).toBe(false);
      expect(evaluate(badge.if, { item: { option_status: 'delivered', confirm_source: 'auto' } })).toBe(false);
    }
  });
});

describe('거래명세서 본문', () => {
  const root = statementLayout as Node;
  const source = root.data_sources.find((d: Node) => d.id === 'statement');
  const n = (v: number) => v.toLocaleString();
  const data = {
    order_number: 'ORD-1',
    ordered_at: '2026-12-01',
    issued_at: '2026-12-20',
    currency: 'KRW',
    partial_cancel_dates: ['12월 3일'],
    supplier: { company_name: '상점', ceo_name: '', business_number: '123-45-67890', address: '서울', phone: '02-000' },
    receiver: { name: '홍길동', phone: '010-0000-0000' },
    lines: [
      { product_name: '셔츠', option_name: '빨강/L', quantity: 2, unit_price: 12000, sale_discount: 1500, coupon_discount: 0, amount: 22500, tax_type: 'taxable' },
      { product_name: '책', option_name: null, quantity: 1, unit_price: 9000, sale_discount: 0, coupon_discount: 1000, amount: 8000, tax_type: 'tax_free' },
    ],
    discounts: [{ key: 'sale', amount: 1500 }, { key: 'coupon', amount: 1000 }],
    totals: { taxable_supply: 20455, vat: 2045, tax_free: 8000, zero_rated: 0, shipping: 3000, points_used: 500, paid: 33000 },
  };
  const ctx = (statement: unknown, local: Record<string, unknown> = {}) => ({ statement, _local: local, _global: {} });

  /**
   * @scenario case=sale_user_screens_statement_01
   *
   * @effects sale_user_screens_statement_01
   */
  it('회원 주소는 user API·토큰 없음, 비회원 주소는 guest API·조회 토큰을 싣는다', () => {
    // 엔진은 데이터 요청의 route 에 주소 매개변수만 넘긴다(path 없음) — 주소로 가르는 일은 path 가 있는 초기화 동작이 하고 _global 로 넘긴다
    const requestCtx = (path: string) => {
      const init = (root.init_actions ?? root.initActions).find((a: Node) => a.handler === 'setState');
      expect(init?.params?.target).toBe('global');
      const scope = render(init.params.statementOrderScope, { route: { path, order_number: 'ORD-1' }, _global: {} });
      return { route: { order_number: 'ORD-1' }, _global: { guestOrderToken: 'tok', statementOrderScope: scope } };
    };
    const memberCtx = requestCtx('/mypage/orders/ORD-1/statement');
    const guestCtx = requestCtx('/shop/guest/orders/ORD-1/statement');
    expect(render(source.endpoint, memberCtx)).toBe('/api/modules/sirsoft-ecommerce/user/orders/ORD-1/statement');
    expect(render(source.endpoint, guestCtx)).toBe('/api/modules/sirsoft-ecommerce/guest/orders/ORD-1/statement');
    expect(evaluate(source.headers['X-Guest-Order-Token'], memberCtx)).toBe('');
    expect(evaluate(source.headers['X-Guest-Order-Token'], guestCtx)).toBe('tok');
    expect(source.errorHandling.default.params.statementFailed).toBe(true);
  });

  /**
   * @scenario case=sale_user_screens_statement_02
   *
   * @effects sale_user_screens_statement_02
   */
  it('본문은 응답이 있을 때만, 실패 안내는 실패 표지일 때만, 부분취소 표기는 날짜가 있을 때만 보인다', () => {
    const body = byId(root, 'statement_body');
    const error = byId(root, 'statement_error');
    const partial = byId(root, 'statement_partial_cancel');
    expect(evaluate(body.if, ctx({ data }))).toBe(true);
    expect(evaluate(body.if, ctx({ data: null }))).toBe(false);
    expect(evaluate(error.if, ctx(undefined, { statementFailed: true }))).toBe(true);
    expect(evaluate(error.if, ctx({ data }))).toBe(false);
    expect(evaluate(partial.if, ctx({ data }))).toBe(true);
    expect(evaluate(partial.if, ctx({ data: { ...data, partial_cancel_dates: [] } }))).toBe(false);
    expect(render(partial.text, ctx({ data }))).toBe('$t:mypage.statement.partial_cancel_notice|dates=12월 3일');
  });

  /**
   * @scenario case=sale_user_screens_statement_03
   *
   * @effects sale_user_screens_statement_03
   */
  it('품목 줄 — 상품명(옵션)·수량·단가·판매가 할인·쿠폰 할인(0 이면 0, 있으면 -)·금액·과세 구분', () => {
    const row = findOne(root, (x) => x.iteration?.item_var === 'line');
    expect(row.iteration.source).toBe('{{statement?.data?.lines ?? []}}');
    expect(evaluate(row.iteration.source, ctx({ data }))).toHaveLength(2);
    expect(evaluate(row.iteration.source, ctx({ data: {} }))).toEqual([]);
    // 옵션 칸에는 구매자가 직접 적은 글이 들어온다 — raw 보호 표시(U+FDD0·FDD1)로 감싸 번역·식으로 풀리지 않는다. 표시는 그릴 때 벗겨진다
    const cells = (line: unknown) => row.children.map((td: Node) => render(td.text, { line }).replace(/[\uFDD0\uFDD1]/g, ''));
    expect(render(row.children[0].text, { line: { product_name: '셔츠', option_name: '각인: $t:common.more' } })).toBe('\uFDD0셔츠 (각인: $t:common.more)\uFDD1');
    expect(cells(data.lines[0])).toEqual(['셔츠 (빨강/L)', '2', n(12000), '-' + n(1500), '0', n(22500), 'mypage.statement.tax_type_taxable']);
    expect(cells(data.lines[1])).toEqual(['책', '1', n(9000), '0', '-' + n(1000), n(8000), 'mypage.statement.tax_type_tax_free']);
  });

  /**
   * @scenario case=sale_user_screens_statement_04
   *
   * @effects sale_user_screens_statement_04
   */
  it('할인 내역 줄·합계(공급가액·부가세·면세·영세·배송비·적립금 사용·결제금액)는 서버 값 그대로', () => {
    const discounts = findOne(root, (x) => x.if === '{{(statement?.data?.discounts ?? []).length > 0}}');
    expect(evaluate(discounts.if, ctx({ data: { ...data, discounts: [] } }))).toBe(false);
    const discountText = discounts.children.find((c: Node) => typeof c.text === 'string' && c.text.startsWith('{{'));
    expect(render(discountText.text, ctx({ data }))).toBe(`mypage.statement.discount_sale -${n(1500)} · mypage.statement.discount_coupon -${n(1000)}`);

    const totals = findAll(root, (x) => x.name === 'Td' && typeof x.text === 'string' && x.text.includes('statement?.data?.totals'));
    const values = totals.map((td: Node) => render(td.text, ctx({ data })));
    expect(values).toEqual([n(20455), n(2045), n(8000), '0', n(3000), '-' + n(500), `${n(33000)} KRW`]);
    const noPoints = { ...data, totals: { ...data.totals, points_used: 0 } };
    expect(render(totals[5].text, ctx({ data: noPoints }))).toBe('0');
  });
});

describe('타임세일 페이지 — 진행 중·예정 탭 전환', () => {
  const ongoing = byId(timeSalesLayout, 'time_sale_tab_ongoing');
  const upcoming = byId(timeSalesLayout, 'time_sale_tab_upcoming');
  const list = (source: string) => findOne(timeSalesLayout, (n) => typeof n.if === 'string' && n.if.includes('query.tab') && JSON.stringify(n.children ?? []).includes(source));
  const at = (tab?: string) => ({ query: tab === undefined ? {} : { tab } });

  /**
   * @scenario case=sale_user_screens_time_sale_tabs
   *
   * @effects sale_user_screens_time_sale_tabs
   */
  it('주소의 tab 이 upcoming 일 때만 예정 탭이 골라지고, 목록도 탭에 맞는 하나만 보인다', () => {
    const shown = (tab?: string) => [
      evaluate(ongoing.props['aria-selected'], at(tab)), evaluate(upcoming.props['aria-selected'], at(tab)),
      evaluate(list('ongoingTimeSales?.data?.data').if, at(tab)), evaluate(list('time_sale_subscribe_').if, at(tab)),
    ];
    expect(shown()).toEqual([true, false, true, false]);
    expect(shown('upcoming')).toEqual([false, true, false, true]);
    // 모르는 값은 진행 중으로 본다 — 두 탭이 함께 꺼지지 않는다
    expect(shown('ended')).toEqual([true, false, true, false]);
    expect(list('time_sale_ongoing_empty')).not.toBe(list('time_sale_subscribe_'));

    for (const [tab, active, idle] of [[undefined, ongoing, upcoming], ['upcoming', upcoming, ongoing]] as const) {
      expect(evaluate(active.props.className, at(tab))).toContain('font-semibold');
      expect(evaluate(idle.props.className, at(tab))).toContain('border-transparent');
    }
  });

  /**
   * @scenario case=sale_user_screens_time_sale_tabs
   *
   * @effects sale_user_screens_time_sale_tabs
   */
  it('탭을 누르면 쿼리만 바꾸고(진행 중 = 쿼리 없음), 링크 주소도 같은 탭을 가리킨다', () => {
    const query = (tab: Node) => {
      const click = (tab.actions ?? []).find((a: Node) => a.type === 'click');
      expect(click.handler).toBe('navigate');
      expect(click.params?.mergeQuery).not.toBe(true);

      return click.params?.query;
    };
    expect(query(ongoing)).toEqual({});
    expect(query(upcoming)).toEqual({ tab: 'upcoming' });
    const href = (tab: Node) => render(tab.props.href, { _global: { shopBase: '/shop' } });
    expect([href(ongoing), href(upcoming)]).toEqual(['/shop/time-sales', '/shop/time-sales?tab=upcoming']);
  });
});
