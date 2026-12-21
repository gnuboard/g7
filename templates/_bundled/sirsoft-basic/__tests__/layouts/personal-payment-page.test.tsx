/**
 * @file personal-payment-page.test.tsx
 * @description 개인결제 결제 링크 화면 — `shop/personal_payment`
 *
 * 식을 문자열로 대조하지 않고 **실제 바인딩 엔진**으로 평가해 화면 분기를 잠근다:
 *  - 마일리지 칸 세 갈래(비로그인 → 로그인 안내 · 다른 계정 → 안내만 · 받는 분 본인 → 사용 칸), [전액 사용]·[적용] 규칙, 요약 금액
 *  - 마일리지로 전부 내면 결제수단 칸이 사라지고 [마일리지로 결제] 가 된다
 *  - 상태 7종(결제 대기·입금 대기·결제 완료·부분 환불·환불 완료·기한 만료·취소)이 각자의 화면만 세운다
 *  - 결과 배너 3종(?pp_result=success|cancelled|failed) · 결제창 닫힘 보고(cancelled·failed 일 때만)
 *  - 현금영수증 칸은 현금성 수단 + 발급 서비스 연결일 때만
 *  - 없는 링크(404)는 본문 오류 화면
 *
 * 시나리오 축: surface=personal_payment_page (마킹은 각 시험 바로 앞 주석)
 * 재는 효과: personal_payment_mileage_three_branches, personal_payment_full_mileage_hides_methods,
 *   personal_payment_status_screens, personal_payment_result_banners, personal_payment_cash_receipt_condition,
 *   personal_payment_not_found_error_page, personal_payment_guest_privacy_consent
 */

import { describe, it, expect } from 'vitest';
import fs from 'fs';
import path from 'path';
import { dataBindingEngine } from '@core/template-engine/DataBindingEngine';

const ROOT = path.resolve(__dirname, '../..');
const layout = JSON.parse(fs.readFileSync(path.join(ROOT, 'layouts/shop/personal_payment.json'), 'utf8'));
const routes = JSON.parse(fs.readFileSync(path.join(ROOT, 'routes.json'), 'utf8')).routes as Array<Record<string, any>>;

/** 트리에서 조건에 맞는 노드를 모두 찾는다 */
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

/** data-ref(=id) 로 노드 하나를 찾는다 */
function byRef(ref: string): any {
  const found = collect(layout, (n) => n.id === ref || n?.props?.['data-ref'] === ref);
  expect(found, ref).toHaveLength(1);
  return found[0];
}

/** 번역 대역 — 엔진이 사전 없이 키를 그대로 돌려주는 것과 같게 둔다 */
const $t = (key: string) => key;

const strip = (e: string) => String(e).replace(/^\{\{/, '').replace(/\}\}$/, '');
const evaluate = (expression: string, ctx: Record<string, unknown>) =>
  dataBindingEngine.evaluateExpression(strip(expression), { $t, ...ctx } as any);

/** 계산값을 선언 순서대로 평가해 `_computed` 를 채운 문맥을 만든다 */
function context(data: Record<string, any> | null, local: Record<string, unknown> = {}, query: Record<string, unknown> = {}, global: Record<string, unknown> = {}) {
  const ctx: Record<string, any> = {
    personalPayment: data === null ? undefined : { data },
    _local: { ...local },
    _global: { ...global },
    query,
    route: { token: 'TOKEN' },
    _computed: {},
  };
  for (const [name, expr] of Object.entries(layout.computed as Record<string, string>)) {
    if (name === 'comment') continue;
    ctx._computed[name] = evaluate(expr, ctx);
  }
  return ctx;
}

/** 결제 대기 응답(publicView) 표본 */
function pending(extra: Record<string, any> = {}) {
  return {
    shop_name: '그누보드 쇼핑몰',
    payment_number: 'PP20261220-0001',
    title: '추가 배송비 (제주)',
    content: '',
    amount: 8000,
    currency: 'KRW',
    tax_type: 'taxable',
    status: 'pending',
    status_label: '결제 대기',
    expires_at: '2026-12-26T23:59:59+09:00',
    is_expired: false,
    can_pay: true,
    recipient_name_masked: '홍*동',
    payment_methods: [
      { id: 'card', name: '신용카드', cash_receipt: false },
      { id: 'bank', name: '계좌이체', cash_receipt: true },
      { id: 'dbank', name: '무통장입금', cash_receipt: true },
    ],
    bank_accounts: [
      { bank_name: '국민', account_number: '111-1', account_holder: '상점', is_default: false },
      { bank_name: '신한', account_number: '222-2', account_holder: '상점', is_default: true },
    ],
    cash_receipt: { available: true, self_issue: true },
    mileage: { enabled: true, allowed: false, login_required: false, other_account: false, earn_amount: 80 },
    paid: null,
    deposit: null,
    refunded_amount: 0,
    cash_receipt_issued: null,
    can_request_cash_receipt: false,
    ...extra,
  };
}

const OWNER_MILEAGE = { enabled: true, allowed: true, login_required: false, other_account: false, earn_amount: 80, balance: 12000, max_usable: 8000, min_use: 1000, use_unit: 100 };

const checkoutSummary = JSON.parse(fs.readFileSync(path.join(ROOT, 'layouts/partials/shop/_checkout_summary.json'), 'utf8'));

const visible = (ref: string, ctx: Record<string, unknown>) => {
  const node = byRef(ref);
  return node.if === undefined ? true : Boolean(evaluate(node.if, ctx));
};

describe('개인결제 결제 링크 — 라우트·데이터', () => {
  // @scenario surface=personal_payment_page
  // @effects personal_payment_not_found_error_page
  it('상점 주소 아래 /personal-payment/:token 이고, 로그인 없이 열리며 쇼핑몰 모듈을 요구한다', () => {
    const route = routes.find((r) => String(r.path).endsWith('/personal-payment/:token'));
    expect(route?.layout).toBe('shop/personal_payment');
    expect(route?.auth_required).toBe(false);
    expect(route?.requires).toEqual({ modules: ['sirsoft-ecommerce'] });
    expect(route?.path).toContain("basic_info?.route_path ?? 'shop'");
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_not_found_error_page
  it('토큰으로 화면 데이터를 받고, 검색봇 렌더를 끈다', () => {
    const ds = layout.data_sources.find((d: any) => d.id === 'personalPayment');
    expect(ds.endpoint).toBe('/api/modules/sirsoft-ecommerce/personal-payments/{{route.token}}');
    expect(ds.auth_mode).toBe('optional');
    expect(layout.meta.seo.enabled).toBe(false);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_not_found_error_page
  it('없는 링크(404)는 본문 오류 화면, 그 밖의 실패도 처음 받기는 오류 화면·다시 받기는 토스트', () => {
    const ds = layout.data_sources.find((d: any) => d.id === 'personalPayment');
    expect(ds.errorHandling['404']).toEqual({ handler: 'showErrorPage', params: { errorCode: 404, target: 'content' } });
    const def = JSON.stringify(ds.errorHandling.default);
    expect(def).toContain('"handler":"showErrorPage"');
    expect(def).toContain('error.refetch');
    expect(def).toContain('core.errors.refresh_failed');
  });
});

describe('개인결제 결제 링크 — 마일리지 세 갈래', () => {
  // @scenario surface=personal_payment_page
  // @effects personal_payment_mileage_three_branches
  it('운영자가 사용을 허락하지 않은 건에는 마일리지 칸이 없다', () => {
    expect(visible('pp_mileage_card', context(pending()))).toBe(false);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_mileage_three_branches
  it('로그인하지 않음 — 로그인 안내와 [로그인](같은 링크로 돌아옴)만 보이고 잔액은 없다', () => {
    const ctx = context(pending({ mileage: { enabled: true, allowed: true, login_required: true, other_account: false, earn_amount: 80 } }));
    expect(visible('pp_mileage_card', ctx)).toBe(true);
    expect(visible('pp_mileage_login', ctx)).toBe(true);
    expect(visible('pp_mileage_other_account', ctx)).toBe(false);
    expect(visible('pp_mileage_owner', ctx)).toBe(false);
    const nav = collect(byRef('pp_mileage_login'), (n) => n.handler === 'navigate')[0];
    expect(nav.params.path).toBe('/login');
    expect(nav.params.query.redirect).toBe('{{location.pathname}}');
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_mileage_three_branches
  it('다른 계정으로 로그인 — 안내만 보이고 사용 칸·잔액은 없다', () => {
    const ctx = context(pending({ mileage: { enabled: true, allowed: true, login_required: false, other_account: true, earn_amount: 80 } }));
    expect(visible('pp_mileage_other_account', ctx)).toBe(true);
    expect(visible('pp_mileage_login', ctx)).toBe(false);
    expect(visible('pp_mileage_owner', ctx)).toBe(false);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_mileage_three_branches
  it('받는 분 본인 — 사용 칸이 보이고, 적용 전에는 사용 0 · 결제할 금액 = 요청 금액', () => {
    const ctx = context(pending({ mileage: OWNER_MILEAGE }));
    expect(visible('pp_mileage_owner', ctx)).toBe(true);
    expect(visible('pp_mileage_login', ctx)).toBe(false);
    expect(ctx._computed.ppMileageUsed).toBe(0);
    expect(ctx._computed.ppChargeAmount).toBe(8000);
    expect(visible('pp_mileage_summary', ctx)).toBe(false);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_mileage_three_branches
  it('[적용] — 최대 사용 가능량을 넘지 않게 자르고 사용 단위로 내리며, 최소 사용량 미만이면 0', () => {
    const apply = collect(byRef('pp_mileage_apply'), (n) => n.handler === 'setState')[0];
    const applied = (input: number, mileage = OWNER_MILEAGE) => evaluate(apply.params.ppMileageApplied, context(pending({ mileage }), { ppMileageInput: input }));
    expect(applied(3050)).toBe(3000);
    expect(applied(99999)).toBe(8000);
    expect(applied(500)).toBe(0);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_mileage_three_branches
  it('[전액 사용] — 최대 사용 가능량을 입력하고 바로 적용한다', () => {
    const useAll = collect(byRef('pp_mileage_use_all'), (n) => n.handler === 'setState')[0];
    const ctx = context(pending({ mileage: { ...OWNER_MILEAGE, max_usable: 5000 } }));
    expect(evaluate(useAll.params.ppMileageApplied, ctx)).toBe(5000);
    expect(evaluate(useAll.params.ppMileageInput, ctx)).toBe(5000);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_mileage_three_branches
  it('요약 — 「마일리지 사용 −N · 결제할 금액 M · 적립 예정 E」 와 결제 정보 칸의 결제할 금액', () => {
    const ctx = context(pending({ mileage: OWNER_MILEAGE }), { ppMileageApplied: 3000 });
    expect(ctx._computed.ppMileageUsed).toBe(3000);
    expect(ctx._computed.ppChargeAmount).toBe(5000);
    expect(visible('pp_mileage_summary', ctx)).toBe(true);
    // 번역 엔진은 문구 안 {{used}}·{{charge}}·{{earn}} 을 이 인자로 채운다 — 인자는 계산값(사용량·결제할 금액)과 서버 적립 예정값이다.
    const source = String(byRef('pp_mileage_summary').text);
    expect(String(evaluate(source, ctx))).toBe('shop.personal_payment.mileage.summary');
    expect(source).toContain("used: Number(_computed.ppMileageUsed ?? 0).toLocaleString()");
    expect(source).toContain("charge: Number(_computed.ppChargeAmount ?? 0).toLocaleString() + _computed.ppUnit");
    expect(source).toContain("earn: Number(personalPayment?.data?.mileage?.earn_amount ?? 0).toLocaleString()");
    expect(visible('pp_summary_mileage', ctx)).toBe(true);
    expect(dataBindingEngine.resolveBindings(byRef('pp_summary_charge').text, ctx as any)).toBe('5,000shop.personal_payment.won');
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_mileage_three_branches
  it('본인이 아니면 적용해 둔 값이 남아 있어도 사용량은 0 이다(서버가 403 으로 막는 값을 보내지 않는다)', () => {
    const ctx = context(pending({ mileage: { enabled: true, allowed: true, login_required: false, other_account: true, earn_amount: 80 } }), { ppMileageApplied: 3000 });
    expect(ctx._computed.ppMileageUsed).toBe(0);
  });
});

describe('개인결제 결제 링크 — 마일리지 전액', () => {
  // @scenario surface=personal_payment_page
  // @effects personal_payment_full_mileage_hides_methods
  it('마일리지로 전부 내면 결제수단 칸이 사라지고 단추가 [마일리지로 결제] 로 바뀌며 수단 없이 보낸다', () => {
    const ctx = context(pending({ mileage: OWNER_MILEAGE }), { ppMileageApplied: 8000 });
    expect(ctx._computed.ppFullMileage).toBe(true);
    expect(visible('pp_method_card', ctx)).toBe(false);
    expect(visible('pp_mileage_full_notice', ctx)).toBe(true);
    const button = byRef('pp_pay_button');
    const label = collect(button, (n) => n.name === 'Span')[0];
    expect(evaluate(label.text, ctx)).toBe('shop.personal_payment.pay_with_mileage');
    const action = collect(button, (n) => n.handler === 'sirsoft-ecommerce.payPersonalPayment')[0];
    expect(evaluate(action.params.paymentMethod, ctx)).toBe('');
    expect(evaluate(action.params.mileageAmount, ctx)).toBe(8000);
    expect(evaluate(button.props.disabled, ctx)).toBe(false);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_full_mileage_hides_methods
  it('일부만 쓰면 결제수단 칸이 남고 고른 수단·사용량·화면 금액을 보낸다', () => {
    const ctx = context(pending({ mileage: OWNER_MILEAGE }), { ppMileageApplied: 3000, ppMethod: 'bank' });
    expect(visible('pp_method_card', ctx)).toBe(true);
    const action = collect(byRef('pp_pay_button'), (n) => n.handler === 'sirsoft-ecommerce.payPersonalPayment')[0];
    expect(evaluate(action.params.paymentMethod, ctx)).toBe('bank');
    expect(evaluate(action.params.mileageAmount, ctx)).toBe(3000);
    expect(evaluate(action.params.expectedAmount, ctx)).toBe(8000);
    expect(action.params.token).toBe('{{route.token}}');
    expect(action.params.refreshDataSourceId).toBe('personalPayment');
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_full_mileage_hides_methods
  it('결제 단추는 주문서처럼 요약 칸 안 하나뿐이다 — 좁은 화면 고정 막대가 없고 핸들러를 한 번만 싣는다', () => {
    expect(collect(layout, (n) => n.id === 'pp_mobile_pay_bar')).toHaveLength(0);
    expect(collect(byRef('pp_pay_view'), (n) => n.handler === 'sirsoft-ecommerce.payPersonalPayment')).toHaveLength(1);
    const button = byRef('pp_pay_button');
    // 주문서 [결제하기] 와 같은 먹색 큰 단추이고, 좁은 화면에서도 숨지 않는다
    expect(button.props.className).toContain('py-4 bg-gray-900 dark:bg-white');
    expect(button.props.className).toContain('font-bold text-lg');
    expect(JSON.stringify(button.responsive ?? {})).not.toContain('hidden');
  });
});

describe('개인결제 결제 링크 — 주문서 화면 일관성', () => {
  // @scenario surface=personal_payment_page
  // @effects personal_payment_matches_checkout_pattern
  it('수단 카드는 주문서처럼 브랜드 마크·아이콘 + 이름 + 설명을 그리고 좁은 화면은 1열이다', () => {
    const grid = byRef('pp_method_grid');
    expect(grid.props.cols).toBe(3);
    expect(grid.responsive.portable.props.cols).toBe(1);
    const card = collect(grid, (n) => n.name === 'Button')[0];
    expect(collect(card, (n) => n.name === 'BrandMark')[0].if).toBe('{{method.brand_mark}}');
    expect(collect(card, (n) => n.name === 'Icon')[0].props.name).toBe("{{method.icon ?? 'circle-question'}}");
    expect(JSON.stringify(card)).toContain('$localized(method.description)');
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_matches_checkout_pattern
  it('카드·가상계좌를 고르면 주문서와 같은 안내 상자가 선다', () => {
    const base = pending({ payment_methods: [{ id: 'card', name: '신용카드', icon: 'credit-card', cash_receipt: false }, { id: 'vbank', name: '가상계좌', icon: 'money-check', cash_receipt: true }] });
    expect(visible('pp_card_info', context(base, { ppMethod: 'card' }))).toBe(true);
    expect(visible('pp_vbank_info', context(base, { ppMethod: 'card' }))).toBe(false);
    expect(visible('pp_vbank_info', context(base, { ppMethod: 'vbank' }))).toBe(true);
    expect(JSON.stringify(byRef('pp_card_info'))).toContain('$t:shop.checkout.card_payment_info');
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_matches_checkout_pattern
  it('iOS 전용 수단(애플페이)은 주문서처럼 iOS 가 아닌 기기에서 빠지고, 고른 값·빈 목록 판정도 걸러진 목록을 따른다', () => {
    const methods = [
      { id: 'nhnkcp_applepay', name: '애플페이', icon: 'mobile-screen-button', requires_ios: true, cash_receipt: false },
      { id: 'card', name: '신용카드', icon: 'credit-card', requires_ios: false, cash_receipt: false },
    ];
    const grid = byRef('pp_method_grid');
    const each = collect(grid, (n) => n.name === 'Button' && n.iteration)[0].iteration;
    // PC·안드로이드: 애플페이 카드가 없고, 첫 수단(애플페이)이 기본 선택되지 않는다
    const desktop = context(pending({ payment_methods: methods }), {}, {}, { appConfig: { isIos: false } });
    expect(evaluate(each.source, desktop).map((m: any) => m.id)).toEqual(['card']);
    expect(desktop._computed.ppSelectedMethod).toBe('card');
    // 고객이 예전에 고른 값이 애플페이여도 걸러진 목록 밖이면 첫 수단으로 돌린다
    expect(context(pending({ payment_methods: methods }), { ppMethod: 'nhnkcp_applepay' }, {}, { appConfig: { isIos: false } })._computed.ppSelectedMethod).toBe('card');
    // iOS: 애플페이도 그대로 보인다
    const ios = context(pending({ payment_methods: methods }), {}, {}, { appConfig: { isIos: true } });
    expect(evaluate(each.source, ios).map((m: any) => m.id)).toEqual(['nhnkcp_applepay', 'card']);
    // 애플페이만 허용된 링크를 PC 에서 열면 「고를 수단 없음」 안내가 선다
    const onlyApple = context(pending({ payment_methods: [methods[0]] }), {}, {}, { appConfig: { isIos: false } });
    expect(visible('pp_no_methods', onlyApple)).toBe(true);
    expect(visible('pp_no_methods', context(pending({ payment_methods: [methods[0]] }), {}, {}, { appConfig: { isIos: true } }))).toBe(false);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_matches_checkout_pattern
  it('요약 칸은 주문서 결제 금액 칸 짜임 — 제목 구분선, 총 결제금액, 단추 아래 가운데 동의 문구', () => {
    const summary = byRef('pp_summary_card');
    const json = JSON.stringify(summary);
    expect(json).toContain('mb-4 pb-4 border-b');
    expect(json).toContain('$t:shop.personal_payment.summary.charge');
    const kids = collect(summary, (n) => n.id === 'pp_pay_button' || n.id === 'pp_consent');
    expect(kids.map((n) => n.id)).toEqual(['pp_pay_button', 'pp_consent']);
    expect(byRef('pp_consent').props.className).toContain('text-center');
  });
});

describe('개인결제 결제 링크 — 상태 7종', () => {
  const VIEWS = ['pp_pay_view', 'pp_deposit_view', 'pp_paid_view', 'pp_expired_view', 'pp_cancelled_view'];
  const only = (ctx: Record<string, unknown>) => VIEWS.filter((ref) => visible(ref, ctx));

  // @scenario surface=personal_payment_page
  // @effects personal_payment_status_screens
  it('받기 전에는 어느 화면도 서지 않는다', () => {
    const ctx = context(null);
    expect(only(ctx)).toEqual([]);
    expect(visible('pp_header', ctx)).toBe(false);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_status_screens
  it('결제 대기 → 결제 칸', () => {
    expect(only(context(pending()))).toEqual(['pp_pay_view']);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_status_screens
  it('입금 대기 → 계좌 안내와 [계좌 복사]', () => {
    const ctx = context(pending({
      status: 'waiting_deposit', can_pay: false,
      deposit: { payment_method: 'dbank', bank_name: '신한', account_number: '222-2', account_holder: '상점', due_at: '2026-12-26T23:59:59+09:00', amount: 8000, depositor_name: '홍길동' },
    }));
    expect(only(ctx)).toEqual(['pp_deposit_view']);
    const copy = collect(byRef('pp_copy_account'), (n) => n.handler === 'sirsoft-ecommerce.copyToClipboard')[0];
    expect(evaluate(copy.params.text, ctx)).toBe('222-2');
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_status_screens
  it.each([
    ['paid', 'shop.personal_payment.paid.title'],
    ['partial_refunded', 'shop.personal_payment.paid.title_partial'],
    ['refunded', 'shop.personal_payment.paid.title_refunded'],
  ])('%s → 완료 안내(제목 %s)·[영수증 보기]', (status, title) => {
    const ctx = context(pending({
      status, can_pay: false, refunded_amount: status === 'paid' ? 0 : 3000,
      paid: { payment_method: 'card', payment_method_label: '신용카드', paid_at: '2026-12-20T10:12:00+09:00', pg_amount: 8000, mileage_amount: 0, receipt_url: 'https://pg.example/receipt/1', card_name: '국민', card_number_masked: '1234-****', installment_months: 0 },
    }));
    expect(only(ctx)).toEqual(['pp_paid_view']);
    expect(evaluate(byRef('pp_paid_title').text, ctx)).toBe(title);
    expect(visible('pp_receipt_link', ctx)).toBe(true);
    expect(evaluate(byRef('pp_receipt_link').props.href, ctx)).toBe('https://pg.example/receipt/1');
    expect(visible('pp_refunded_amount', ctx)).toBe(status !== 'paid');
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_status_screens
  it('기한 만료(상태 expired) → 안내만', () => {
    expect(only(context(pending({ status: 'expired', can_pay: false, is_expired: true })))).toEqual(['pp_expired_view']);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_status_screens
  it('만료 스케줄이 아직 돌지 않아 상태가 대기여도 기한이 지났으면 만료 화면(S6)', () => {
    expect(only(context(pending({ status: 'pending', can_pay: false, is_expired: true })))).toEqual(['pp_expired_view']);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_status_screens
  it('취소 → 안내만', () => {
    expect(only(context(pending({ status: 'cancelled', can_pay: false })))).toEqual(['pp_cancelled_view']);
  });
});

describe('개인결제 결제 링크 — 결과 배너 3종 · 결제창 닫힘 보고', () => {
  const banner = () => byRef('pp_result_banner');
  const message = (ctx: Record<string, unknown>) => evaluate(collect(banner(), (n) => n.name === 'P')[0].text, ctx);

  // @scenario surface=personal_payment_page
  // @effects personal_payment_result_banners
  it('쿼리가 없으면 배너가 없다', () => {
    expect(evaluate(banner().if, context(pending()))).toBe(false);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_result_banners
  it('success — 서버 값이 완료면 완료 문구, 아직 대기면 확인 중 문구', () => {
    const paid = context(pending({ status: 'paid', can_pay: false }), {}, { pp_result: 'success' });
    expect(evaluate(banner().if, paid)).toBe(true);
    expect(message(paid)).toBe('shop.personal_payment.result.success');
    const lag = context(pending(), {}, { pp_result: 'success' });
    expect(message(lag)).toBe('shop.personal_payment.result.success_pending');
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_result_banners
  it('success — 가상계좌 발급으로 돌아와 입금 대기면 「완료」가 아니라 입금 안내 문구(검증 3회차 실측)', () => {
    const waiting = context(pending({ status: 'waiting_deposit', can_pay: false }), {}, { pp_result: 'success' });
    expect(evaluate(banner().if, waiting)).toBe(true);
    expect(message(waiting)).toBe('shop.personal_payment.result.success_waiting_deposit');
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_result_banners
  it('cancelled · failed — 각자의 문구, 실패에만 오류 코드', () => {
    const cancelled = context(pending(), {}, { pp_result: 'cancelled' });
    const failed = context(pending(), {}, { pp_result: 'failed', error: 'PAY_PROCESS_CANCELED' });
    expect(message(cancelled)).toBe('shop.personal_payment.result.cancelled');
    expect(message(failed)).toBe('shop.personal_payment.result.failed');
    const code = collect(banner(), (n) => typeof n.text === 'string' && n.text.includes('result.error_code'))[0];
    expect(evaluate(code.if, failed)).toBe(true);
    expect(evaluate(code.if, cancelled)).toBe(false);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_result_banners
  it('cancelled·failed 로 돌아오면 진입 때 한 번 결제창 닫힘을 보고하고(코드 = error 또는 USER_CANCEL) 결과는 무시한다', () => {
    const call = layout.init_actions.find((a: any) => a.handler === 'apiCall' && String(a.target).endsWith('/window-closed'));
    expect(call.target).toBe('/api/modules/sirsoft-ecommerce/personal-payments/{{route.token}}/window-closed');
    expect(call.params.method).toBe('POST');
    expect(evaluate(call.if, { query: { pp_result: 'cancelled' } })).toBe(true);
    expect(evaluate(call.if, { query: { pp_result: 'failed' } })).toBe(true);
    expect(evaluate(call.if, { query: { pp_result: 'success' } })).toBe(false);
    expect(evaluate(call.if, { query: {} })).toBe(false);
    expect(evaluate(call.params.body, { query: { pp_result: 'cancelled' } })).toEqual({ code: 'USER_CANCEL' });
    expect(evaluate(call.params.body, { query: { pp_result: 'failed', error: 'PG_FAIL' } })).toEqual({ code: 'PG_FAIL' });
    expect(call.onError).toEqual({ handler: 'suppress' });
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_result_banners
  it('금액 바뀜 배너는 핸들러가 세운 표시로만 선다', () => {
    expect(evaluate(byRef('pp_amount_changed_banner').if, context(pending()))).toBe(false);
    expect(evaluate(byRef('pp_amount_changed_banner').if, context(pending(), { personalPaymentAmountChanged: true }))).toBe(true);
  });
});

describe('개인결제 결제 링크 — 현금영수증·무통장 칸', () => {
  // @scenario surface=personal_payment_page
  // @effects personal_payment_cash_receipt_condition
  it('현금성 수단(계좌이체·무통장)을 고르고 발급 서비스가 연결돼 있을 때만 현금영수증 칸이 선다', () => {
    expect(visible('pp_cash_receipt', context(pending(), { ppMethod: 'bank' }))).toBe(true);
    expect(visible('pp_cash_receipt', context(pending(), { ppMethod: 'dbank' }))).toBe(true);
    // 첫 수단(카드)이 기본 선택이다
    expect(visible('pp_cash_receipt', context(pending()))).toBe(false);
    expect(visible('pp_cash_receipt', context(pending({ cash_receipt: { available: false, self_issue: false } }), { ppMethod: 'bank' }))).toBe(false);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_cash_receipt_condition
  it('마일리지 전액이면 현금영수증 칸도 없다', () => {
    expect(visible('pp_cash_receipt', context(pending({ mileage: OWNER_MILEAGE }), { ppMethod: 'bank', ppMileageApplied: 8000 }))).toBe(false);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_cash_receipt_condition
  it('신청 칸은 체크해야 펼쳐지고, 신청 여부는 현금영수증 칸이 보일 때만 보낸다', () => {
    expect(evaluate(byRef('pp_cash_receipt_fields').if, { _local: { ppCashReceiptRequested: false } })).toBe(false);
    expect(evaluate(byRef('pp_cash_receipt_fields').if, { _local: { ppCashReceiptRequested: true } })).toBe(true);
    const action = collect(byRef('pp_pay_button'), (n) => n.handler === 'sirsoft-ecommerce.payPersonalPayment')[0];
    expect(evaluate(action.params.cashReceiptRequested, context(pending(), { ppMethod: 'card', ppCashReceiptRequested: true }))).toBe(false);
    expect(evaluate(action.params.cashReceiptRequested, context(pending(), { ppMethod: 'bank', ppCashReceiptRequested: true }))).toBe(true);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_cash_receipt_condition
  it('무통장 — 입금 칸이 서고 계좌를 고르지 않으면 기본 계좌', () => {
    const ctx = context(pending(), { ppMethod: 'dbank' });
    expect(visible('pp_dbank_fields', ctx)).toBe(true);
    expect(ctx._computed.ppBankAccount).toBe('222-2');
    expect(context(pending(), { ppMethod: 'dbank', ppBankAccount: '111-1' })._computed.ppBankAccount).toBe('111-1');
    expect(visible('pp_dbank_fields', context(pending(), { ppMethod: 'card' }))).toBe(false);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_cash_receipt_condition
  it('결제 완료 뒤 현금영수증 신청 칸은 서버 판정(can_request_cash_receipt)으로만 선다', () => {
    const paid = (can: boolean) => context(pending({ status: 'paid', can_pay: false, can_request_cash_receipt: can, paid: { payment_method: 'bank' } }));
    expect(visible('pp_cash_receipt_request', paid(true))).toBe(true);
    expect(visible('pp_cash_receipt_request', paid(false))).toBe(false);
    const submit = collect(byRef('pp_cash_receipt_submit'), (n) => n.handler === 'apiCall')[0];
    expect(submit.target).toBe('/api/modules/sirsoft-ecommerce/personal-payments/{{route.token}}/cash-receipt');
    expect(evaluate(submit.params.body, { _local: { ppReceiptType: 'expense', ppReceiptIdentifierType: 'business', ppReceiptIdentifier: '1234567890' } }))
      .toEqual({ type: 'expense', identifier_type: 'business', identifier: '1234567890' });
  });
});

describe('개인결제 결제 링크 — 비회원 개인정보 수집·이용 동의 (비회원 주문서와 같다)', () => {
  const CONSENT = { required: true, text: '수집 항목: 이름, 휴대폰\n보유 기간: 5년' };
  const payAction = () => collect(byRef('pp_pay_button'), (n) => n.handler === 'sirsoft-ecommerce.payPersonalPayment')[0];

  // @scenario surface=personal_payment_page
  // @effects personal_payment_guest_privacy_consent
  it('서버가 동의를 요구한 비회원 개인결제에만 체크가 서고, 회원 개인결제(값 없음)는 결제 동의 문구만 남는다', () => {
    const guest = context(pending({ guest_privacy_consent: CONSENT }));
    const member = context(pending({ guest_privacy_consent: null }));
    expect(visible('pp_guest_privacy', guest)).toBe(true);
    expect(visible('pp_guest_privacy', member)).toBe(false);
    expect(visible('pp_consent', guest)).toBe(true);
    expect(visible('pp_consent', member)).toBe(true);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_guest_privacy_consent
  it('체크·[내용 보기]·오류 칸은 주문서 비회원 동의와 같은 문구 키·모양이고, 단추 위에 놓인다', () => {
    const mine = byRef('pp_guest_privacy');
    const theirs = collect(checkoutSummary, (n) => n?.props?.['data-ref'] === 'checkout_guest_privacy' || n.id === 'checkout_guest_privacy')[0];
    expect(theirs).toBeTruthy();
    const texts = (node: any) => collect(node, (n) => typeof n.text === 'string' && n.text.startsWith('$t:')).map((n) => n.text);
    expect(texts(mine)).toEqual(texts(theirs));
    const box = (node: any) => collect(node, (n) => n.name === 'Checkbox')[0];
    expect(box(mine).props.className).toBe(box(theirs).props.className);
    expect(box(mine).props.name).toBe('guest_privacy_agreed');
    const summary = byRef('pp_summary_card');
    const order = collect(summary, (n) => ['pp_guest_privacy', 'pp_pay_button', 'pp_consent'].includes(n.id)).map((n) => n.id);
    expect(order).toEqual(['pp_guest_privacy', 'pp_pay_button', 'pp_consent']);
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_guest_privacy_consent
  it('체크하면 보인 글을 담고 결제 시작에 그 글과 동의를 싣는다 — 다시 받은 글이 달라지면 체크가 풀린 값으로 보낸다', () => {
    const change = collect(byRef('pp_guest_privacy'), (n) => n.type === 'change' && n.handler === 'setState')[0];
    const ctx = context(pending({ guest_privacy_consent: CONSENT }));
    expect(evaluate(change.params.ppGuestPrivacyAgreedText, { ...ctx, $event: { target: { checked: true } } })).toBe(CONSENT.text);
    expect(evaluate(change.params.ppGuestPrivacyAgreedText, { ...ctx, $event: { target: { checked: false } } })).toBeNull();

    const action = payAction();
    const unchecked = context(pending({ guest_privacy_consent: CONSENT }));
    expect(evaluate(action.params.guestPrivacyText, unchecked)).toBe(CONSENT.text);
    expect(evaluate(action.params.guestPrivacyAgreed, unchecked)).toBe(false);

    const checked = context(pending({ guest_privacy_consent: CONSENT }), { ppGuestPrivacyAgreedText: CONSENT.text });
    expect(evaluate(action.params.guestPrivacyAgreed, checked)).toBe(true);

    const changedText = context(pending({ guest_privacy_consent: { required: true, text: '바뀐 문구' } }), { ppGuestPrivacyAgreedText: CONSENT.text });
    expect(evaluate(action.params.guestPrivacyAgreed, changedText)).toBe(false);

    const member = context(pending({ guest_privacy_consent: null }));
    expect(evaluate(action.params.guestPrivacyText, member)).toBe('');
  });

  // @scenario surface=personal_payment_page
  // @effects personal_payment_guest_privacy_consent
  it('결제 단추 잠금 조건은 주문서처럼 동의와 무관하다 — 누르면 서버가 422 로 막고 문구가 체크 아래 칸에 선다', () => {
    const ctx = context(pending({ guest_privacy_consent: CONSENT }), { ppMethod: 'card' });
    expect(evaluate(byRef('pp_pay_button').props.disabled, ctx)).toBe(false);
    expect(visible('pp_guest_privacy_error', ctx)).toBe(false);
    const err = context(pending({ guest_privacy_consent: CONSENT }), { ppGuestPrivacyError: '개인정보 수집·이용에 동의해 주세요.' });
    expect(visible('pp_guest_privacy_error', err)).toBe(true);
  });
});
