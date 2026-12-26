/**
 * @file shop-operator-purchase-settings.test.ts
 * @description 비회원 구매 스위치·전화 문의 상품·희망배송일·개인정보 동의·적립 제외 결제수단·후기 승인 상태를
 *   사용자 화면이 설정과 응답대로 그리고 보내는지 잠근다. 식은 실제 식 엔진으로 계산한다.
 *
 * @scenario-manifest tests/scenarios/shop-operator-purchase-settings.yaml
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';

import userBase from '../../layouts/_user_base.json';
import show from '../../layouts/shop/show.json';
import cart from '../../layouts/shop/cart.json';
import checkout from '../../layouts/shop/checkout.json';
import orderComplete from '../../layouts/shop/order_complete.json';
import orderShipping from '../../layouts/partials/mypage/orders/_shipping.json';
import login from '../../layouts/auth/login.json';
import loginModal from '../../layouts/partials/shop/_modal_guest_purchase_login.json';
import cartList from '../../layouts/partials/shop/_cart_list.json';
import cartItem from '../../layouts/partials/shop/_cart_item.json';
import changeOption from '../../layouts/partials/shop/_modal_cart_option_change.json';
import mileage from '../../layouts/partials/shop/_checkout_mileage.json';
import discount from '../../layouts/partials/shop/_checkout_discount.json';
import couponDownload from '../../layouts/partials/shop/_modal_coupon_download.json';
import checkoutItems from '../../layouts/partials/shop/_checkout_items.json';
import shipping from '../../layouts/partials/shop/_checkout_shipping.json';
import payment from '../../layouts/partials/shop/_checkout_payment.json';
import cartSummary from '../../layouts/partials/shop/_cart_summary.json';
import summary from '../../layouts/partials/shop/_checkout_summary.json';
import infoSummary from '../../layouts/partials/shop/detail/_info_summary.json';
import priceMobile from '../../layouts/partials/shop/detail/_price_mobile.json';
import purchaseCard from '../../layouts/partials/shop/detail/_purchase_card.json';
import header from '../../layouts/partials/shop/detail/_header.json';
import sortBar from '../../layouts/partials/shop/list/_sort_bar.json';
import searchFilters from '../../layouts/partials/search/_search_filters.json';
import reviewList from '../../layouts/partials/mypage/reviews/_list.json';
import changeProduct from '../../layouts/partials/mypage/claims/_modal_change_product.json';
import writeReview from '../../layouts/partials/mypage/orders/_modal_write_review.json';

type Node = Record<string, any>;

const engine = new DataBindingEngine();

/** 식({{ }})을 실제 식 엔진으로 계산한다 */
const run = (expression: string, context: Record<string, unknown>): any => {
  expect(expression.startsWith('{{') && expression.endsWith('}}')).toBe(true);
  return engine.evaluateExpression(expression.slice(2, -2), context);
};

/** 나무 전체에서 조건에 맞는 노드를 모은다 (액션·칸·조각 포함) */
const all = (node: any, match: (n: Node) => boolean, out: Node[] = []): Node[] => {
  if (node === null || typeof node !== 'object') return out;
  if (!Array.isArray(node) && match(node)) out.push(node);
  Object.values(node).forEach((value) => all(value, match, out));
  return out;
};
const one = (node: any, match: (n: Node) => boolean): Node => {
  const found = all(node, match);
  expect(found.length).toBeGreaterThan(0);
  return found[0];
};
const byTestId = (id: string) => (n: Node) => n.props?.['data-testid'] === id;
const byId = (id: string) => (n: Node) => n.id === id;

const settings = (order: Record<string, unknown> | undefined) => ({ 'sirsoft-ecommerce': { order_settings: order } });
const MEMBER = { uuid: 'u-1' };

describe('비회원 장바구니·구매 스위치', () => {
  /**
   * @scenario case=guest_switch
   * @effects guest_block_follows_settings_and_login
   */
  it.each([
    ['둘 다 켬', { guest_cart_enabled: true, guest_checkout_enabled: true }, null, false, false],
    ['구매만 끔', { guest_cart_enabled: true, guest_checkout_enabled: false }, null, false, true],
    ['장바구니 끔', { guest_cart_enabled: false, guest_checkout_enabled: false }, null, true, true],
    ['장바구니만 꺼진 옛 저장값', { guest_cart_enabled: false, guest_checkout_enabled: true }, null, true, true],
    ['설정 없음', undefined, null, false, false],
    ['회원은 무관', { guest_cart_enabled: false, guest_checkout_enabled: false }, MEMBER, false, false],
    ['로그인 여부를 아직 모름', { guest_cart_enabled: false, guest_checkout_enabled: false }, undefined, false, false],
  ])('%s', (_name, order, currentUser, cartBlocked, checkoutBlocked) => {
    const context = { _global: { currentUser, modules: settings(order as any) } };
    expect(!!run((userBase as Node).computed.guestCartBlocked, context)).toBe(cartBlocked);
    expect(!!run((userBase as Node).computed.guestCheckoutBlocked, context)).toBe(checkoutBlocked);
  });

  /**
   * @scenario case=guest_switch
   * @effects guest_actions_open_login_guide_without_request
   */
  it.each([
    ['purchaseAddToCart', 'guestCartBlocked'],
    ['purchaseBuyNow', 'guestCheckoutBlocked'],
  ])('상품 상세 %s 는 막힌 비회원이면 다른 검사보다 먼저 로그인 안내 창을 연다', (name, flag) => {
    const first = (show as Node).named_actions[name].conditions[0];
    expect(first.if).toBe(`{{_computed.${flag}}}`);
    expect(first.then).toMatchObject({ handler: 'openModal', target: 'guest_purchase_login_modal' });
    expect(all(first, (n) => n.handler === 'apiCall')).toHaveLength(0);

    // 화면 판정을 지나친 요청이 403 으로 거부돼도 같은 창이 뜨고 오류 알림은 뜨지 않는다
    const call = one((show as Node).named_actions[name], (n) => n.handler === 'apiCall');
    const error = { status: 403, message: '로그인이 필요합니다.', errors: { code: name === 'purchaseBuyNow' ? 'guest_checkout_disabled' : 'guest_cart_disabled' } };
    const reactions = all(call, (n) => typeof n.if === 'string' && n.if.includes('guest_cart_disabled') && !!n.handler);
    expect(reactions.filter((n) => run(n.if, { error })).map((n) => n.target ?? n.handler)).toEqual(['guest_purchase_login_modal']);
    expect(reactions.filter((n) => run(n.if, { error: { status: 422, message: '재고가 부족합니다.' } })).map((n) => n.handler)).toEqual(['toast']);
  });

  /**
   * @scenario case=guest_switch
   * @effects guest_cart_checkout_goes_to_login
   */
  it('장바구니의 주문하기와 주문서 주소 직접 진입은 로그인으로 간다', () => {
    const [toLogin, order] = (cart as Node).named_actions.cartCheckout.actions;
    const shown = (blocked: boolean) => [toLogin, order].map((a) => !!run(a.if, { _computed: { guestCheckoutBlocked: blocked } }));
    expect(toLogin).toMatchObject({ handler: 'navigate', params: { path: '/login', query: { redirect: '{{_global.shopBase}}/cart' } } });
    expect(shown(true)).toEqual([true, false]);
    expect(shown(false)).toEqual([false, true]);

    const forbidden = one(checkout, (n) => typeof n.if === 'string' && n.if.includes('guest_checkout_disabled'));
    expect(run(forbidden.if, { error: { errors: { code: 'guest_checkout_disabled' } } })).toBe(true);
    expect(run(forbidden.if, { error: { errors: null } })).toBe(false);
    expect(JSON.stringify(forbidden.then)).toContain('/checkout');
  });

  /**
   * @scenario case=guest_switch
   * @effects guest_blocked_shop_keeps_login_path_without_order_permission
   */
  it('비회원 구매를 끈 상점은 비회원 역할에 주문 권한이 없어도 단추가 로그인으로 이끌고, 켠 상점은 종전대로 잠근다', () => {
    const product = { data: { options: [{ id: 1 }], has_options: false, abilities: { can_order: false } } };
    const cartItems = { data: { items: [{ id: 1 }], abilities: { can_order: false } } };
    const context = (blocked: boolean) => ({ product, cartItems, _local: { selectedItems: [1] }, _global: {}, _computed: { guestCheckoutBlocked: blocked } });
    const locks = [
      one(purchaseCard, byTestId('buy-now')).props.disabled,
      one(show, byTestId('sheet-buy-now')).props.disabled,
      one(show, byId('mobile_buy_bar')).props.buyDisabled,
      one(cartSummary, byId('cart_order_button')).props.disabled,
      one(cart, byId('mobile_cart_bar')).props.primaryDisabled,
    ];
    for (const lock of locks) {
      expect(!!run(lock, context(true))).toBe(false);
      expect(!!run(lock, context(false))).toBe(true);
    }
    for (const partial of [purchaseCard, cartSummary]) {
      const notice = one(partial, (n) => n.text === '$t:shop.order_permission_denied');
      expect(!!run(notice.if, context(true))).toBe(false);
      expect(!!run(notice.if, context(false))).toBe(true);
    }
  });

  /**
   * @scenario case=guest_switch
   * @effects guest_login_screen_hides_guest_order_button, guest_cart_shows_login_guide
   */
  it('로그인 화면은 비회원 주문을 숨기고, 장바구니는 빈 안내 대신 로그인 안내를 보인다', () => {
    const guestOrder = one(login, byId('login_guest_checkout'));
    const visible = (order: any) => !!run(guestOrder.if, { query: { redirect: '/shop/checkout' }, _global: { activeModules: ['sirsoft-ecommerce'], modules: settings(order) } });
    expect(visible({ guest_cart_enabled: true, guest_checkout_enabled: true })).toBe(true);
    expect(visible(undefined)).toBe(true);
    expect(visible({ guest_cart_enabled: true, guest_checkout_enabled: false })).toBe(false);
    expect(visible({ guest_cart_enabled: false, guest_checkout_enabled: true })).toBe(false);

    const guide = one(cartList, byTestId('cart-login-guide'));
    expect(run(guide.if, { _computed: { guestCartBlocked: true } })).toBe(true);
    const empties = all(cartList, (n) => typeof n.if === 'string' && n.if.includes('!_computed.guestCartBlocked'));
    expect(empties).toHaveLength(2);
    for (const node of empties) {
      expect(run(node.if, { _global: { currentUser: null }, _computed: { guestCartBlocked: true } })).toBe(false);
      expect(run(node.if, { _global: { currentUser: null }, _computed: { guestCartBlocked: false } })).toBe(true);
    }
    // 안내 창의 로그인 단추는 지금 주소로 돌아오는 핸들러를 쓴다
    expect((loginModal as Node).id).toBe('guest_purchase_login_modal');
    expect(all(one(loginModal, byTestId('guest-purchase-go-login')), (n) => n.handler === 'redirectToLoginWithReturn')).toHaveLength(1);
  });
});

describe('전화 문의 상품 상세', () => {
  const product = (over: Node = {}) => ({ data: { id: 1, sales_status: 'on_sale', is_phone_inquiry: true, inquiry_phone: '02-1234-5678', ...over } });

  /**
   * @scenario case=phone_inquiry
   * @effects phone_inquiry_replaces_price_and_buy_card, phone_inquiry_number_optional
   */
  it('가격과 구매 카드 대신 안내와 전화 링크를 보이고, 번호가 없으면 링크만 빠진다', () => {
    const flag = (show as Node).computed.isPhoneInquiry;
    expect(run(flag, { product: product() })).toBe(true);
    expect(run(flag, { product: product({ is_phone_inquiry: undefined }) })).toBe(false);

    const box = one(show, byTestId('phone-inquiry-box'));
    const scope = (is: boolean, over: Node = {}) => ({ product: product(over), _computed: { isPhoneInquiry: is }, _global: { preferredCurrency: 'KRW' } });
    expect(run(box.if, scope(true))).toBe(true);
    expect(run(box.if, scope(true, { sales_status: 'sold_out' }))).toBe(false);
    expect(run((purchaseCard as Node).if, scope(true))).toBe(false);
    expect(run((purchaseCard as Node).if, scope(false))).toBe(true);
    expect(run(one(show, byId('buy_sheet')).if, scope(true))).toBe(false);

    for (const partial of [infoSummary, priceMobile]) {
      expect(run(one(partial, byTestId('phone-inquiry-price')).if, scope(true))).toBe(true);
      // 값을 그리는 가격 줄은 전화 문의면 모두 꺼진다
      const prices = all(partial, (n) => typeof n.if === 'string' && n.if.includes('!_computed.isPhoneInquiry'));
      expect(prices.length).toBeGreaterThan(0);
      prices.forEach((n) => expect(!!run(n.if, scope(true))).toBe(false));
    }
    for (const root of [box, one(infoSummary, byTestId('phone-inquiry-price')), one(priceMobile, byTestId('phone-inquiry-price'))]) {
      const link = one(root, (n) => String(n.props?.href ?? '').startsWith('tel:'));
      expect(link.props.href).toBe('tel:{{product.data?.inquiry_phone}}');
      expect(run(link.if, scope(true))).toBe(true);
      expect(run(link.if, scope(true, { inquiry_phone: null }))).toBe(false);
    }
    // 기본설명은 값이 있을 때만
    const line = one(header, byTestId('product-short-description'));
    expect(run(line.if, { product: { data: { short_description_localized: '가벼운 여름 셔츠' } } })).toBe(true);
    expect(run(line.if, { product: { data: { short_description_localized: '' } } })).toBe(false);
  });
});

describe('상품 조회수', () => {
  /**
   * @scenario case=view_count
   * @effects detail_view_count_follows_server_switch
   */
  it('서버가 조회수를 실었을 때만(스위치 켬) 상세에 「조회 N」을 그리고, 목록·검색 정렬에 조회순이 있다', () => {
    const line = one(header, byTestId('product-view-count'));
    expect(run(line.if, { product: { data: { view_count: 1234 } } })).toBe(true);
    expect(run(line.if, { product: { data: { view_count: 0 } } })).toBe(true);
    expect(run(line.if, { product: { data: { view_count: null } } })).toBe(false);
    expect(run(line.if, { product: { data: {} } })).toBe(false);
    expect(JSON.stringify(line)).toContain('shop.product.view_count');

    const values = (tree: any) => all(tree, (n) => typeof n.value === 'string' && typeof n.label === 'string').map((n) => n.value);
    expect(values(sortBar)).toContain('views');
    expect(values(searchFilters)).toContain('views');
  });
});

describe('제조사·원산지·모델명', () => {
  /**
   * @scenario case=maker_origin_model
   * @effects detail_shows_maker_origin_model_rows
   */
  it('상세 요약은 적힌 칸만 그리고, 셋 다 비면 묶음째 그리지 않는다', () => {
    const group = one(infoSummary, byTestId('product-maker-origin-model'));
    const ctx = (data: Record<string, unknown>) => ({ product: { data } });
    expect(run(group.if, ctx({ manufacturer: null, origin: '', model_name: null }))).toBe(false);
    expect(run(group.if, ctx({ origin: '국내산' }))).toBe(true);
    for (const key of ['manufacturer', 'origin', 'model_name']) {
      const value = one(group, byTestId(`product-${key.replace('_', '-')}`));
      const row = all(group, (n) => typeof n.if === 'string' && n.if.includes(`product.data?.${key}`) && n !== group)[0];
      expect(run(row.if, ctx({ [key]: '값' }))).toBe(true);
      expect(run(row.if, ctx({ [key]: null }))).toBe(false);
      expect(run(value.text, ctx({ [key]: 'GX-957' }))).toBe('GX-957');
    }
  });
});

describe('열어 둔 주문서의 전화 문의 상품과 비회원 거절', () => {
  const has = (text: string) => (n: Node) => typeof n.text === 'string' && n.text.includes(text);
  const ITEM = { product_id: 1, product_option_id: 7, quantity: 2, is_phone_inquiry: true, subtotal_formatted: null, product: { sales_status: 'on_sale' }, product_option: { selling_price_formatted: null, stock_quantity: 10 } };
  const SOLD = { ...ITEM, is_phone_inquiry: false, subtotal_formatted: '2,000원', product_option: { selling_price_formatted: '1,000원', stock_quantity: 10 } };
  const scope = (item: Node, total: unknown) => ({
    item, _global: {}, _local: {},
    checkoutData: { data: { calculation: { items: [{ product_option_id: 7, applied_shipping_policy: { policy_name: null, standalone_shipping_amount: null } }], summary: { total_shipping: total, total_shipping_formatted: total === null ? null : `${total}원` } } } },
  });

  /**
   * @scenario case=phone_inquiry
   * @effects open_checkout_shows_no_free_shipping_for_hidden_amount
   */
  it('숨긴 금액을 0원이나 무료배송으로 읽지 않고, 그 줄에 전화 문의 상품이라고 적는다', () => {
    const fee = one(summary, has('shop.checkout.free'));
    expect(run(fee.text, scope(ITEM, null))).toBe('-');
    expect(run(fee.text, scope(SOLD, 0))).toContain('shop.checkout.free');
    expect(run(fee.text, scope(SOLD, 3000))).toBe('3000원');

    const policy = all(checkoutItems, (n) => typeof n.if === 'string' && n.if.includes('applied_shipping_policy}}'))[0];
    expect(Boolean(run(policy.if, scope(ITEM, null)))).toBe(false);
    expect(Boolean(run(policy.if, scope(SOLD, 0)))).toBe(true);

    const price = one(checkoutItems, (n) => typeof n.text === 'string' && n.text.includes('item.quantity') && n.text.includes('selling_price_formatted'));
    expect(run(price.text, scope(ITEM, null))).toBe('2');
    expect(run(price.text, scope(SOLD, 0))).toBe('1,000원 × 2');

    const mark = one(checkoutItems, has('shop.phone_inquiry.cart_item'));
    const area = one(checkoutItems, (n) => n.name === 'Div' && typeof n.if === 'string' && n.if.includes('sales_status') && JSON.stringify(n).includes('shop.phone_inquiry.cart_item'));
    expect([run(mark.if, scope(ITEM, null)), run(area.if, scope(ITEM, null))]).toEqual([true, true]);
    expect([run(mark.if, scope(SOLD, 0)), run(area.if, scope(SOLD, 0))]).toEqual([false, false]);
    expect(run(mark.if, scope({ ...ITEM, product: { sales_status: 'suspended' } }, null))).toBe(false);

    [checkoutItems, cartItem].forEach((layout) => {
      const subtotal = one(layout, (n) => typeof n.text === 'string' && n.text.includes('item.subtotal_formatted'));
      expect(run(subtotal.text, scope(ITEM, null))).toBe('-');
      expect(run(subtotal.text, scope(SOLD, 0))).toBe('2,000원');
    });
  });

  /**
   * @scenario case=guest_switch
   * @effects guest_rejection_shows_only_login_guide
   */
  it('구매를 방금 끈 상점의 주문 거절은 로그인 안내 창만 연다', () => {
    const order = one(summary, (n) => n.handler === 'apiCall' && String(n.target).endsWith('/user/orders'));
    const toast = one(order.onError, (n) => n.handler === 'toast');
    const modal = one(order.onError, (n) => n.handler === 'openModal' && n.target === 'guest_purchase_login_modal');
    const state = one(order.onError, (n) => n.handler === 'setState' && 'orderError' in (n.params ?? {}));
    const guest = { error: { message: '로그인이 필요합니다.', errors: { code: 'guest_checkout_disabled' } } };
    const other = { error: { message: '재고가 부족합니다.', errors: { code: 'cart_unavailable' } } };
    expect([run(modal.if, guest), run(toast.if, guest), run(state.params.orderError, guest)]).toEqual([true, false, null]);
    expect([run(modal.if, other), run(toast.if, other), run(state.params.orderError, other)]).toEqual([false, true, '재고가 부족합니다.']);
    expect(run(toast.if, { error: { error_code: 'required_fields_pending' } })).toBe(false);
  });

  /**
   * @scenario case=my_review
   * @effects write_modal_tells_review_waits_for_approval
   */
  it('후기 작성 창은 상점이 승인을 켰을 때만 「관리자가 확인한 뒤 보인다」고 미리 알린다', () => {
    const notice = one(writeReview, byTestId('review-approval-notice'));
    const settings = (requireApproval: unknown) => ({ reviewSettings: { data: { review_settings: { require_approval: requireApproval } } } });
    expect(run(notice.if, settings(true))).toBe(true);
    expect(run(notice.if, settings(false))).toBe(false);
    expect(run(notice.if, {})).toBe(false);
    expect(JSON.stringify(notice)).toContain('mypage.order_detail.review_modal.approval_notice');
  });

  /**
   * @scenario case=no_earn
   * @effects unapplied_mileage_not_sent_with_other_changes
   */
  it('[적용]을 누르기 전의 마일리지 입력은 결제수단·쿠폰·배송지를 바꾸는 요청에 실리지 않는다', () => {
    const states = all(mileage, (n) => n.handler === 'setState');
    // 입력·전액 사용은 입력 칸 값만 바꾸고 주문서로 보내는 값(checkout)은 건드리지 않는다
    for (const state of states.slice(0, 2)) {
      expect(Object.keys(state.params)).toEqual(['target', 'mileageInput']);
    }
    const apply = one(mileage, (n) => n.handler === 'apiCall');
    const typed = { _local: { checkout: { use_points: 0, payment_method: 'card' }, mileageInput: 3000 } };
    expect(run(apply.params.body, typed)).toEqual({ use_points: 3000, payment_method: 'card' });
    // 적용에 성공하면 서버가 받아들인 금액만 주문서 값으로 옮기고 입력 칸을 비운다
    const after = one(mileage, (n) => n.handler === 'setState' && 'checkout.use_points' in n.params);
    expect(run(after.params['checkout.use_points'], { ...typed, response: { data: { calculation: { summary: { points_used: 2500 } } } } })).toBe(2500);
    expect(run(after.params.mileageInput, typed)).toBeNull();
    // 결제수단을 바꾸는 요청은 주문서 값만 보낸다 — 적용하지 않은 3000 은 없다
    const change = one(payment, (n) => n.handler === 'apiCall');
    expect(run(change.params.body, typed).use_points).toBe(0);
  });

  /**
   * @scenario case=phone_inquiry
   * @effects option_change_modal_names_phone_inquiry_instead_of_blank_price
   */
  it('장바구니 옵션 변경 창은 숨긴 가격 자리를 비우지 않고 「전화 문의」라고 적는다', () => {
    const texts = all(changeOption, (n) => typeof n.text === 'string' && n.text.includes('phone_inquiry.label')).map((n) => n.text);
    expect(texts.length).toBe(2);
    const t = (key: string) => key;
    const phone = { $parent: { _local: { optionProduct: { is_phone_inquiry: true }, optionModal: { targetItem: { unit_price_formatted: null } }, matchedOption: { selling_price_formatted: null } } }, _global: {}, $t: t };
    const normal = { $parent: { _local: { optionProduct: { is_phone_inquiry: false }, optionModal: { targetItem: { unit_price_formatted: '1,000원' } }, matchedOption: { selling_price_formatted: '1,000원' } } }, _global: {}, $t: t };
    for (const text of texts) {
      expect(run(text, phone)).toBe('shop.phone_inquiry.label');
      expect(run(text, normal)).toBe('1,000원');
    }
  });

  /**
   * @scenario case=guest_switch
   * @effects guest_rejection_on_cart_and_checkout_change_opens_login_guide
   */
  it('주문서를 연 뒤 비회원 구매를 끈 상점에서 장바구니·주문서를 고치는 요청이 거절되면 로그인 안내 창을 연다', () => {
    // 서버가 비회원을 막는 변경 요청(장바구니 수량·옵션 변경, 주문서 다시 계산) 전부
    const writes = [cartItem, changeOption, mileage, payment, checkoutItems, shipping, discount, couponDownload].flatMap((tree) =>
      all(tree, (n) => n.handler === 'apiCall' && /\/(checkout|cart\/.*\/(quantity|option))$/.test(String(n.target)) && ['PUT', 'PATCH'].includes(n.params?.method ?? n.method)),
    );
    // 주문서 할인코드 [적용] 단추는 할인코드 칸을 숨기면서 없어졌다(쿠폰 칸은 남는다) — 남은 변경 요청 14곳
    expect(writes.length).toBe(14);
    const guest = { error: { message: '로그인이 필요합니다.', errors: { code: 'guest_cart_disabled' } } };
    const other = { error: { message: '재고가 부족합니다.', errors: { code: 'cart_unavailable' } } };
    for (const call of writes) {
      const modal = one(call.onError, (n) => n.handler === 'openModal' && n.target === 'guest_purchase_login_modal');
      expect([run(modal.if, guest), run(modal.if, other)]).toEqual([true, false]);
      for (const toast of all(call.onError, (n) => n.handler === 'toast')) {
        expect([run(toast.if, guest), run(toast.if, other)]).toEqual([false, true]);
      }
    }
  });
});

describe('주문서 희망배송일·개인정보 동의·적립 예정', () => {
  const RANGE = { enabled: true, required: true, min_date: '2026-12-20', max_date: '2026-12-31' };
  const fields = (date: unknown) => run((checkout as Node).computed.checkoutFields, {
    checkoutData: { data: { order_fields: { builtin: { desired_delivery_date: date }, orderer: [], shipping: [] } } }, _local: {}, _global: {},
  });
  const body = (over: { checkoutFields?: unknown; data?: Node; local?: Node } = {}) => run(
    one(summary, (n) => n.handler === 'apiCall' && String(n.target).endsWith('/user/orders')).params.body,
    {
      checkoutData: { data: { temp_order_id: 'T-1', calculation: { summary: { final_amount: 1000 } }, ...over.data } },
      _computed: { ordererDefaults: {}, checkoutFields: over.checkoutFields, selectedPaymentMethod: 'toss_card', selectedCorePaymentMethod: 'card' },
      _local: { ...over.local }, _global: {},
    },
  );

  /**
   * @scenario case=desired_date
   * @effects desired_date_field_follows_order_fields, desired_date_sent_only_when_enabled_and_chosen
   */
  it('켜진 상점에서만 칸을 그리고, 고른 날짜만 요청에 싣는다', () => {
    const box = one(shipping, byId('checkout_field_desired_delivery_date'));
    const on = fields(RANGE);
    const off = fields(undefined);
    expect(run(box.if, { _computed: { checkoutFields: on } })).toBe(true);
    expect(run(box.if, { _computed: { checkoutFields: off } })).toBe(false);

    const input = one(box, (n) => n.props?.type === 'date');
    expect(run(input.props.min, { _computed: { checkoutFields: on } })).toBe('2026-12-20');
    expect(run(input.props.max, { _computed: { checkoutFields: on } })).toBe('2026-12-31');

    expect(body({ checkoutFields: on, local: { desiredDeliveryDate: '2026-12-25' } }).desired_delivery_date).toBe('2026-12-25');
    expect(body({ checkoutFields: on, local: { desiredDeliveryDate: '' } }).desired_delivery_date).toBeFalsy();
    expect(body({ checkoutFields: off, local: { desiredDeliveryDate: '2026-12-25' } })).not.toHaveProperty('desired_delivery_date');

    // 범위를 벗어나 거절되면 주문서를 다시 받아 min·max 를 고친다 (다른 오류에는 다시 받지 않는다)
    const refetch = one(summary, (n) => n.handler === 'refetchDataSource' && typeof n.if === 'string' && n.if.includes('desired_delivery_date'));
    expect(refetch.params.dataSourceId).toBe('checkoutData');
    expect(run(refetch.if, { error: { errors: { desired_delivery_date: ['날짜 범위'] } } })).toBe(true);
    expect(run(refetch.if, { error: { errors: { 'orderer.name': ['필수'] } } })).toBe(false);
    expect(run(refetch.if, { error: { errors: null } })).toBe(false);
  });

  /**
   * @scenario case=privacy_consent
   * @effects consent_sent_only_when_asked
   */
  it('동의 문구가 온 비회원 주문에만 동의 칸을 그리고 값을 싣는다', () => {
    const box = one(summary, byId('checkout_guest_privacy'));
    const asked = { guest_privacy_consent: { required: true, text: '수집 항목: 이름, 연락처' } };
    expect(run(box.if, { checkoutData: { data: asked } })).toBe(true);
    expect(run(box.if, { checkoutData: { data: { guest_privacy_consent: null } } })).toBe(false);
    const text = asked.guest_privacy_consent.text;
    expect(body({ data: asked, local: { guestPrivacyAgreedText: text } }).guest_privacy_agreed).toBe(true);
    expect(body({ data: asked, local: { guestPrivacyAgreedText: null } }).guest_privacy_agreed).toBe(false);
    expect(body({ local: { guestPrivacyAgreedText: text } })).not.toHaveProperty('guest_privacy_agreed');

    // 화면에 보인 글을 함께 보내 서버가 지금 글과 견준다
    expect(body({ data: asked, local: { guestPrivacyAgreedText: text } }).guest_privacy_text).toBe('수집 항목: 이름, 연락처');
    expect(body({ local: { guestPrivacyAgreedText: text } })).not.toHaveProperty('guest_privacy_text');
  });

  /**
   * @scenario case=privacy_consent
   * @effects consent_kept_only_for_the_text_agreed
   */
  it('결제수단·배송지를 바꿔 받은 주문서의 글이 바뀌었으면 예전 글에 한 동의는 체크로 치지 않는다', () => {
    const box = one(summary, (n) => n.props?.name === 'guest_privacy_agreed');
    const change = one(box, (n) => n.handler === 'setState').params.guestPrivacyAgreedText;
    const data = (text: string) => ({ guest_privacy_consent: { required: true, text } });
    const agreed = run(change, { $event: { target: { checked: true } }, checkoutData: { data: data('옛 글') } });
    expect(run(change, { $event: { target: { checked: false } }, checkoutData: { data: data('옛 글') } })).toBeNull();

    const checked = (text: string) => run(box.props.checked, { _local: { guestPrivacyAgreedText: agreed }, checkoutData: { data: data(text) } });
    expect([checked('옛 글'), checked('새 글')]).toEqual([true, false]);
    expect(body({ data: data('새 글'), local: { guestPrivacyAgreedText: agreed } }).guest_privacy_agreed).toBe(false);
  });

  /**
   * @scenario case=deposit_account
   * @effects deposit_account_refusal_reloads_accounts
   */
  it('입금 계좌로 거절되면 결제 설정을 다시 받아 지금 고를 수 있는 계좌를 보인다', () => {
    const order = one(summary, (n) => n.handler === 'apiCall' && String(n.target).endsWith('/user/orders'));
    const refetch = one(order.onError, (n) => n.handler === 'refetchDataSource' && n.params?.dataSourceId === 'paymentSettings');
    expect(run(refetch.if, { error: { errors: { 'dbank.bank_code': ['다시 선택'] } } })).toBe(true);
    expect(run(refetch.if, { error: { errors: { 'orderer.name': ['필수'] } } })).toBe(false);
    expect(run(refetch.if, { error: { errors: null } })).toBe(false);
  });

  /**
   * @scenario case=privacy_consent
   * @effects consent_refusal_reloads_checkout_and_unchecks
   */
  it('동의로 거절되면 주문서를 다시 받아 새 글을 보이고, 예전 글에 한 동의는 푼다', () => {
    const order = one(summary, (n) => n.handler === 'apiCall' && String(n.target).endsWith('/user/orders'));
    const refetch = one(order.onError, (n) => n.handler === 'refetchDataSource' && n.params?.dataSourceId === 'checkoutData');
    const agreed = one(order.onError, (n) => n.handler === 'setState' && 'guestPrivacyAgreedText' in (n.params ?? {})).params.guestPrivacyAgreedText;
    const refused = { error: { errors: { guest_privacy_agreed: ['안내가 바뀌었습니다'] } }, _local: { guestPrivacyAgreedText: '글' } };
    const other = { error: { errors: { 'orderer.name': ['필수'] } }, _local: { guestPrivacyAgreedText: '글' } };
    expect([run(refetch.if, refused), run(agreed, refused)]).toEqual([true, null]);
    expect([run(refetch.if, other), run(agreed, other)]).toEqual([false, '글']);
  });

  /**
   * @scenario case=phone_inquiry
   * @effects exchange_window_locks_phone_inquiry_product
   */
  it('교환 창에서 전화 문의로 바뀐 상품은 어느 방식도 고르거나 적용할 수 없다', () => {
    const controls = ['same', 'change'].map((mode) => one(changeProduct, (n) => n.name === 'Input' && n.props?.value === mode));
    const apply = one(changeProduct, (n) => n.name === 'Button' && JSON.stringify(n).includes('applyClaimChangeProduct'));
    const disabled = (local: Node) => [...controls, apply].map((n) => !!run(n.props.disabled ?? '{{false}}', { _local: local }));
    expect(disabled({ changeProductMode: 'same', changeProductProduct: { is_phone_inquiry: true } })).toEqual([true, true, true]);
    expect(disabled({ changeProductMode: 'same', changeProductProduct: { is_phone_inquiry: false } })).toEqual([false, false, false]);
  });

  /**
   * @scenario case=no_earn
   * @effects points_earning_hidden_for_excluded_method
   */
  it('적립하지 않는 결제수단을 고르면 적립 예정을 숨기고, 고른 수단 id 를 그대로 보낸다', () => {
    const flag = (checkout as Node).computed.noEarnByPaymentMethod;
    const check = (methods: unknown, selected: string) => run(flag, { checkoutData: { data: { no_earn_payment_methods: methods } }, _computed: { selectedPaymentMethod: selected } });
    expect(check(['toss_card'], 'toss_card')).toBe(true);
    expect(check(['toss_card'], 'card')).toBe(false);
    expect(check(undefined, 'card')).toBe(false);

    const line = one(summary, (n) => typeof n.if === 'string' && n.if.includes('noEarnByPaymentMethod'));
    const scope = (hidden: boolean) => ({ checkoutData: { data: { calculation: { summary: { points_earning: 100 } } } }, _computed: { noEarnByPaymentMethod: hidden } });
    expect(run(line.if, scope(false))).toBe(true);
    expect(run(line.if, scope(true))).toBe(false);
    expect(body()).toMatchObject({ payment_method: 'card', payment_method_id: 'toss_card' });
  });

  /**
   * @scenario case=no_earn
   * @effects checkout_recalculated_on_method_change
   */
  it('결제수단을 고르면 그 수단으로 주문서를 한 번 다시 계산하고, 수단을 주문서 상태에 남겨 다음 요청에도 싣는다', () => {
    const button = one(payment, (n) => n.props?.['data-payment-method'] === '{{method.id}}');
    const steps = one(button, (n) => n.handler === 'sequence').actions ?? one(button, (n) => n.handler === 'sequence').params.actions;
    const calls = all(steps, (n) => n.handler === 'apiCall');
    expect(calls).toHaveLength(1);
    expect(calls[0]).toMatchObject({ target: '/api/modules/sirsoft-ecommerce/checkout', params: { method: 'PUT', body: '{{_local.checkout}}' } });
    const stored = steps.findIndex((n: Node) => n.params?.['checkout.payment_method'] === '{{method.id}}');
    expect(stored).toBeGreaterThanOrEqual(0);
    expect(stored).toBeLessThan(steps.indexOf(calls[0]));
    expect(one(calls[0].onSuccess, (n) => n.handler === 'updateDataSource').params.dataSourceId).toBe('checkoutData');
  });
});

describe('고른 희망배송일의 표시', () => {
  /**
   * @scenario case=desired_date
   * @effects desired_date_shown_on_complete_and_detail
   */
  it('주문 완료와 주문 상세는 날짜를 고른 주문에만 서버가 만든 표시 글자를 보인다', () => {
    const complete = one(orderComplete, byId('order_complete_desired_delivery_date'));
    const detail = one(orderShipping, byId('order_detail_desired_delivery_date'));
    const data = { desired_delivery_date_label: '2026-12-25 (금)' };
    expect(run(complete.if, { orderData: { data } })).toBe(true);
    expect(run(complete.if, { orderData: { data: { desired_delivery_date_label: null } } })).toBe(false);
    expect(run(detail.if, { order: { data } })).toBe(true);
    expect(run(detail.if, { order: { data: { desired_delivery_date_label: null } } })).toBe(false);
  });
});

describe('내 후기의 승인 상태', () => {
  /**
   * @scenario case=my_review
   * @effects my_review_shows_status_and_reason
   */
  it('승인 대기와 반려만 배지를 달고, 사유는 반려에만 보인다', () => {
    const badge = one(reviewList, byTestId('my-review-status'));
    const reason = one(reviewList, byTestId('my-review-reject-reason'));
    const shown = (node: Node, status: string) => run(node.if, { review: { status } });
    expect(['visible', 'hidden', 'pending', 'rejected'].map((s) => shown(badge, s))).toEqual([false, false, true, true]);
    expect(['visible', 'hidden', 'pending', 'rejected'].map((s) => shown(reason, s))).toEqual([false, false, false, true]);
  });
});
