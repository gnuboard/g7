/**
 * @file mypage-personal-payments.test.tsx
 * @description 마이페이지 「개인결제」 탭과 주문 상세 「추가 결제」 칸
 *
 *  - 탭은 「취소·반품·교환」 바로 뒤에 있고, 쇼핑몰이 꺼지면 숨는다
 *  - 목록은 내 개인결제 API 를 상태·쪽 쿼리로 부르고, 한 건 카드를 반복한다
 *  - 단추는 상태로 갈린다: 결제 대기 [결제하기] · 입금 대기 [입금 안내 보기] · 결제 완료·부분 환불 [영수증](주소 있을 때)
 *  - 마일리지 줄은 사용·적립 중 하나라도 있을 때만
 *  - 주문 상세 「추가 결제」 칸은 회원·비회원 주문 상세가 같은 조각을 결제 정보 칸 바로 뒤에 두고, 연결 건이 없으면 그리지 않는다
 *
 * 시나리오 축: surface=mypage_personal_payments (마킹은 각 시험 바로 앞 주석)
 * 재는 효과: mypage_tabs_personal_payments_after_claims, mypage_personal_payments_list_source,
 *   personal_payment_row_buttons_by_status, order_detail_additional_payment_card
 */

import { describe, it, expect } from 'vitest';
import fs from 'fs';
import path from 'path';
import { dataBindingEngine } from '@core/template-engine/DataBindingEngine';

const layoutsDir = path.resolve(__dirname, '../../layouts');
const load = (relative: string): any => JSON.parse(fs.readFileSync(path.join(layoutsDir, relative), 'utf-8'));
const routes = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../routes.json'), 'utf-8')).routes as Array<Record<string, any>>;

function collect(node: any, match: (n: any) => boolean, out: any[] = []): any[] {
  if (!node || typeof node !== 'object') return out;
  if (Array.isArray(node)) {
    node.forEach((n) => collect(n, match, out));
    return out;
  }
  if (match(node)) out.push(node);
  Object.values(node).forEach((v) => collect(v, match, out));
  return out;
}

const evaluate = (expression: string, context: Record<string, unknown>) =>
  dataBindingEngine.evaluateExpression(String(expression).replace(/^\{\{/, '').replace(/\}\}$/, ''), context as any);
const refOf = (n: any) => String(n?.props?.['data-ref'] ?? n?.id ?? '');
const byRefPrefix = (tree: any, prefix: string) => {
  const found = collect(tree, (n) => refOf(n).startsWith(prefix) && (n.type !== undefined || n.name !== undefined));
  expect(found.length, prefix).toBeGreaterThan(0);
  return found[0];
};

const page = load('mypage/personal_payments.json');
const list = load('partials/mypage/personal_payments/_list.json');
const row = load('partials/mypage/personal_payments/_row.json');
const tabs = load('partials/mypage/_tab_navigation.json');
const orderCard = load('partials/mypage/orders/_personal_payments.json');

/** 마이페이지 목록 API 한 줄 표본 */
function sample(extra: Record<string, any> = {}) {
  return {
    payment_number: 'PP20261220-0001',
    title: '추가 배송비',
    amount: 5000,
    amount_formatted: '5,000원',
    status: 'pending',
    status_label: '결제 대기',
    status_variant: 'warning',
    created_at: '2026-12-20T10:00:00+09:00',
    expires_at: '2026-12-26T23:59:59+09:00',
    paid_at: null,
    refunded_amount: 0,
    payment_method_label: null,
    receipt_url: null,
    mileage_used: 0,
    mileage_earned: 0,
    link_url: '/shop/personal-payment/TOKEN',
    ...extra,
  };
}

describe('마이페이지 개인결제 탭', () => {
  // @scenario surface=mypage_personal_payments
  // @effects mypage_tabs_personal_payments_after_claims
  it('탭이 「취소·반품·교환」 바로 뒤에 있고 라벨·주소가 맞다', () => {
    const nav = collect(tabs, (n) => n?.props?.tabs)[0];
    const items = nav.props.tabs as Array<Record<string, string>>;
    const ids = items.map((t) => t.id);
    expect(ids.indexOf('personal_payments')).toBe(ids.indexOf('claims') + 1);
    const tab = items.find((t) => t.id === 'personal_payments')!;
    expect(tab.href).toBe('/mypage/personal-payments');
    expect(tab.label).toBe('$t:mypage.tabs.personal_payments');
  });

  // @scenario surface=mypage_personal_payments
  // @effects mypage_tabs_personal_payments_after_claims
  it('탭을 누르면 그 탭의 주소로 간다 — 탭 id(personal_payments)와 주소(/mypage/personal-payments)가 달라도 404 로 가지 않는다', () => {
    const nav = collect(tabs, (n) => n?.props?.tabs)[0];
    const items = nav.props.tabs as Array<Record<string, string>>;
    const action = (nav.actions ?? []).find((a: any) => a.event === 'onTabChange' && a.handler === 'navigate');
    expect(action).toBeTruthy();
    expect(items.length).toBeGreaterThan(5);
    for (const t of items) {
      expect(evaluate(action.params.path, { $args: [t.id] })).toBe(t.href);
    }
  });

  // @scenario surface=mypage_personal_payments
  // @effects mypage_tabs_personal_payments_after_claims
  it('쇼핑몰 모듈이 꺼지면 개인결제 탭을 숨긴다', () => {
    const nav = collect(tabs, (n) => n?.props?.hiddenTabIds)[0];
    const hidden = (activeModules: string[]) => evaluate(nav.props.hiddenTabIds, { _global: { activeModules, modules: {} } }) as string[];
    expect(hidden(['sirsoft-board'])).toContain('personal_payments');
    expect(hidden(['sirsoft-board', 'sirsoft-ecommerce'])).not.toContain('personal_payments');
  });

  // @scenario surface=mypage_personal_payments
  // @effects mypage_tabs_personal_payments_after_claims
  it('라우트는 로그인이 필요하고 쇼핑몰 모듈을 요구한다', () => {
    const route = routes.find((r) => r.path === '/mypage/personal-payments');
    expect(route?.layout).toBe('mypage/personal_payments');
    expect(route?.auth_required).toBe(true);
    expect(route?.requires).toEqual({ modules: ['sirsoft-ecommerce'] });
  });

  // @scenario surface=mypage_personal_payments
  // @effects mypage_tabs_personal_payments_after_claims
  it('화면은 탭 줄·목록 조각을 싣고 현재 탭을 알린다', () => {
    expect(page.extends).toBe('_user_base');
    expect(page.computed.currentTab).toBe('personal_payments');
    const includes = collect(page, (n) => typeof n.partial === 'string').map((n) => n.partial);
    expect(includes).toEqual(expect.arrayContaining(['partials/mypage/_tab_navigation.json', 'partials/mypage/personal_payments/_list.json']));
  });
});

describe('마이페이지 개인결제 목록', () => {
  // @scenario surface=mypage_personal_payments
  // @effects mypage_personal_payments_list_source
  it('내 개인결제 API 를 상태·쪽·쪽 크기 쿼리로 부른다', () => {
    const source = page.data_sources.find((d: any) => d.id === 'personalPayments');
    expect(source.endpoint).toBe('/api/modules/sirsoft-ecommerce/user/personal-payments');
    expect(source.auth_required).toBe(true);
    expect(Object.keys(source.params)).toEqual(expect.arrayContaining(['status', 'page', 'per_page']));
    expect(evaluate(source.params.status, { query: { status: 'paid' } })).toBe('paid');
  });

  // @scenario surface=mypage_personal_payments
  // @effects mypage_personal_payments_list_source
  it('카드 목록은 응답 data.data 를 돌며 한 건 조각을 싣는다', () => {
    const each = collect(list, (n) => n.iteration)[0];
    expect(each.iteration.source).toContain('personalPayments?.data?.data');
    expect(each.iteration.item_var).toBe('pp');
    expect(collect(each, (n) => n.partial === 'partials/mypage/personal_payments/_row.json')).toHaveLength(1);
  });

  // @scenario surface=mypage_personal_payments
  // @effects mypage_personal_payments_list_source
  it('상태를 고르면 주소의 상태를 바꾸고 쪽을 1로 되돌린다', () => {
    const filter = byRefPrefix(list, 'pp_status_filter');
    const options = evaluate(filter.props.options, {}) as Array<{ value: string }>;
    expect(options.map((o) => o.value)).toEqual(['', 'pending', 'waiting_deposit', 'paid', 'partial_refunded', 'refunded', 'expired', 'cancelled']);
    const nav = collect(filter, (n) => n.handler === 'navigate')[0];
    expect(nav.params.path).toBe('/mypage/personal-payments');
    expect(nav.params.query.page).toBe('1');
    expect(nav.params.mergeQuery).toBe(true);
  });

  // @scenario surface=mypage_personal_payments
  // @effects mypage_personal_payments_list_source
  it('빈 목록 안내는 받은 뒤에만 선다', () => {
    const empty = byRefPrefix(list, 'pp_empty');
    expect(evaluate(empty.if, { personalPayments: undefined })).toBe(false);
    expect(evaluate(empty.if, { personalPayments: { data: { data: [] } } })).toBe(true);
    expect(evaluate(empty.if, { personalPayments: { data: { data: [sample()] } } })).toBe(false);
  });

  // @scenario surface=mypage_personal_payments
  // @effects mypage_personal_payments_list_source
  it('페이지네이션은 쪽이 둘 이상일 때만', () => {
    const pager = collect(list, (n) => n.name === 'Pagination')[0];
    expect(evaluate(pager.if, { personalPayments: { data: { pagination: { current_page: 1, last_page: 1 } } } })).toBe(false);
    expect(evaluate(pager.if, { personalPayments: { data: { pagination: { current_page: 1, last_page: 3 } } } })).toBe(true);
  });
});

describe('개인결제 한 건 카드 — 단추 조건', () => {
  const show = (prefix: string, pp: Record<string, any>) => Boolean(evaluate(byRefPrefix(row, prefix).if, { pp }));

  // @scenario surface=mypage_personal_payments
  // @effects personal_payment_row_buttons_by_status
  it('결제 대기 — [결제하기](결제 링크 화면) 만', () => {
    const pp = sample();
    expect(show('pp_row_pay_', pp)).toBe(true);
    expect(show('pp_row_deposit_', pp)).toBe(false);
    expect(show('pp_row_receipt_', pp)).toBe(false);
    const nav = collect(byRefPrefix(row, 'pp_row_pay_'), (n) => n.handler === 'navigate')[0];
    expect(evaluate(nav.params.path, { pp })).toBe('/shop/personal-payment/TOKEN');
    expect(show('pp_row_due_', pp)).toBe(true);
  });

  // @scenario surface=mypage_personal_payments
  // @effects personal_payment_row_buttons_by_status
  it('입금 대기 — [입금 안내 보기] 만', () => {
    const pp = sample({ status: 'waiting_deposit', status_variant: 'info' });
    expect(show('pp_row_pay_', pp)).toBe(false);
    expect(show('pp_row_deposit_', pp)).toBe(true);
    expect(show('pp_row_receipt_', pp)).toBe(false);
  });

  // @scenario surface=mypage_personal_payments
  // @effects personal_payment_row_buttons_by_status
  it.each(['paid', 'partial_refunded'])('%s — 영수증 주소가 있으면 [영수증], 없으면 단추 없음', (status) => {
    expect(show('pp_row_receipt_', sample({ status, receipt_url: 'https://pg.example/r/1' }))).toBe(true);
    expect(show('pp_row_receipt_', sample({ status, receipt_url: null }))).toBe(false);
    expect(show('pp_row_pay_', sample({ status }))).toBe(false);
    expect(show('pp_row_due_', sample({ status }))).toBe(false);
  });

  // @scenario surface=mypage_personal_payments
  // @effects personal_payment_row_buttons_by_status
  it.each(['refunded', 'expired', 'cancelled'])('%s — 단추가 없다', (status) => {
    const pp = sample({ status, receipt_url: 'https://pg.example/r/1' });
    expect(show('pp_row_pay_', pp)).toBe(false);
    expect(show('pp_row_deposit_', pp)).toBe(false);
    expect(show('pp_row_receipt_', pp)).toBe(false);
  });

  // @scenario surface=mypage_personal_payments
  // @effects personal_payment_row_buttons_by_status
  it('마일리지 줄은 사용·적립 중 하나라도 있을 때만, 있는 쪽만 적는다', () => {
    const line = byRefPrefix(row, 'pp_row_mileage_');
    expect(evaluate(line.if, { pp: sample() })).toBe(false);
    expect(evaluate(line.if, { pp: sample({ mileage_used: 3000 }) })).toBe(true);
    expect(evaluate(line.if, { pp: sample({ mileage_earned: 80 }) })).toBe(true);
    expect(evaluate(line.text, { pp: sample({ mileage_used: 3000, mileage_earned: 80 }) })).toBe('mypage.personal_payments.mileage_used · mypage.personal_payments.mileage_earned');
    expect(evaluate(line.text, { pp: sample({ mileage_earned: 80 }) })).toBe('mypage.personal_payments.mileage_earned');
  });
});

describe('주문 상세 「추가 결제」 칸', () => {
  // @scenario surface=mypage_personal_payments
  // @effects order_detail_additional_payment_card
  it.each(['mypage/orders/show.json', 'shop/guest_order_show.json'])('%s — 같은 조각을 결제 정보 칸 바로 뒤·처리 이력 앞에 둔다', (file) => {
    const shell = load(file);
    const partials = collect(shell, (n) => typeof n.partial === 'string').map((n) => n.partial);
    const at = partials.indexOf('partials/mypage/orders/_personal_payments.json');
    expect(at).toBeGreaterThan(0);
    expect(partials[at - 1]).toBe('partials/mypage/orders/_payment.json');
    expect(partials[at + 1]).toBe('partials/mypage/orders/_history.json');
  });

  // @scenario surface=mypage_personal_payments
  // @effects order_detail_additional_payment_card
  it('연결 건이 없으면 칸을 그리지 않고, 있으면 「추가 결제 · n건」', () => {
    const panel = byRefPrefix(orderCard, 'order_personal_payments_panel');
    expect(evaluate(panel.if, { order: undefined })).toBe(false);
    expect(evaluate(panel.if, { order: { data: { personal_payments: [] } } })).toBe(false);
    expect(evaluate(panel.if, { order: { data: { personal_payments: [sample()] } } })).toBe(true);
    const title = collect(panel, (n) => typeof n.text === 'string' && n.text.includes('order_card.title'))[0];
    expect(title.text).toContain('count: (order?.data?.personal_payments ?? []).length');
  });

  // @scenario surface=mypage_personal_payments
  // @effects order_detail_additional_payment_card
  it('행은 마이페이지 탭과 같은 카드 조각을 쓰고, 「개인결제 탭으로」 는 회원만', () => {
    const each = collect(orderCard, (n) => n.iteration)[0];
    expect(each.iteration.source).toContain('order?.data?.personal_payments');
    expect(each.iteration.item_var).toBe('pp');
    expect(collect(each, (n) => n.partial === 'partials/mypage/personal_payments/_row.json')).toHaveLength(1);
    const link = byRefPrefix(orderCard, 'order_personal_payments_tab_link');
    expect(evaluate(link.if, { _local: { isGuest: false } })).toBe(true);
    expect(evaluate(link.if, { _local: { isGuest: true } })).toBe(false);
  });
});
