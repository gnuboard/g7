/**
 * 전화 문의 상품 카드·하단 구매바와, 비회원 장바구니를 끈 상점의 카드 담기
 *
 * @scenario-manifest tests/scenarios/shop-operator-purchase-settings.yaml
 */

import { render } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { MobileBuyBar } from '../MobileBuyBar';
import ProductCard from '../ProductCard';
import { openQuickOptionHandler, quickAddToCartHandler } from '../../../handlers/productQuickActions';

const product = (over: Record<string, unknown> = {}) => ({
  id: 7, product_code: 'P-7', name_localized: '주문 제작 가구', thumbnail_url: '/img/x.jpg',
  selling_price: 3000, selling_price_formatted: '3,000원', sales_status: 'on_sale', options_count: 1, has_options: false, has_additional_options: false,
  ...over,
});

let originalG7Core: any;
let globalState: Record<string, any>;
let dispatch: ReturnType<typeof vi.fn>;
let modalOpen: ReturnType<typeof vi.fn>;

beforeEach(() => {
  originalG7Core = (window as any).G7Core;
  globalState = { cartKey: 'ck', currentUser: null, preferredCurrency: 'KRW', modules: { 'sirsoft-ecommerce': { order_settings: { guest_cart_enabled: false } } } };
  dispatch = vi.fn(async () => ({ success: true, data: { data: { cart_count: 1 } } }));
  modalOpen = vi.fn();
  (window as any).G7Core = {
    ...originalG7Core, t: (k: string) => k, dispatch, modal: { open: modalOpen },
    toast: { success: vi.fn(), warning: vi.fn(), error: vi.fn() },
    useResponsive: () => ({ width: 375 }),
    state: { get: () => globalState, set: (u: any) => Object.assign(globalState, u), subscribe: () => () => undefined },
  };
});
afterEach(() => {
  (window as any).G7Core = originalG7Core;
  document.body.className = '';
});

describe('상품 카드의 기본설명', () => {
  /**
   * @scenario case=short_description
   * @effects card_short_description_is_plain_text
   */
  it('운영자가 적은 글자를 그대로 보이고, 검색 결과의 강조만 태그로 그린다', () => {
    const typed = '<NEW> 봄 신상 <b>한정</b>';
    const { container } = render(<ProductCard product={product({ short_description: typed }) as any} />);
    expect(container.textContent).toContain(typed);
    expect(container.querySelector('b')).toBeNull();
    const searched = render(<ProductCard product={product({ short_description: '면 소재', description_highlighted: '<mark>면</mark> 소재' }) as any} />);
    expect(searched.container.querySelector('mark')?.textContent).toBe('면');
  });
});

describe('전화 문의 상품', () => {
  /**
   * @scenario case=phone_inquiry
   * @effects phone_inquiry_card_has_no_cart_button, phone_inquiry_replaces_price_and_buy_card
   */
  it('카드는 가격 대신 「전화 문의」를 보이고 담기 단추가 없다', () => {
    const { container } = render(<ProductCard product={product({ is_phone_inquiry: true, selling_price: null, selling_price_formatted: null }) as any} />);
    expect(container.textContent).toContain('shop.phone_inquiry.label');
    expect(container.querySelector('[data-card-action="cart"]')).toBeNull();
    const normal = render(<ProductCard product={product() as any} />);
    expect(normal.container.textContent).toContain('3,000원');
    expect(normal.container.querySelector('[data-card-action="cart"]')).not.toBeNull();
    expect(normal.container.textContent).not.toContain('shop.phone_inquiry.label');
  });

  /**
   * @scenario case=phone_inquiry
   * @effects phone_inquiry_number_optional
   */
  it('하단 구매바는 구매 단추 대신 전화 걸기를 두고, 번호가 없으면 그것도 두지 않는다', () => {
    const { container, rerender } = render(<MobileBuyBar variant="product" phoneInquiry phoneNumber="02-1234-5678" priceText="전화 문의" />);
    const actions = () => [...container.querySelectorAll('[data-buy-bar-action]')].map((n) => n.getAttribute('data-buy-bar-action'));
    expect(actions()).toContain('call');
    expect(container.querySelector('[data-buy-bar-action="call"]')!.getAttribute('href')).toBe('tel:02-1234-5678');
    const withNumber = actions().length;
    rerender(<MobileBuyBar variant="product" phoneInquiry phoneNumber="" priceText="전화 문의" />);
    expect(actions()).not.toContain('call');
    expect(actions().length).toBe(withNumber - 1);
    rerender(<MobileBuyBar variant="product" priceText="3,000원" />);
    expect(actions()).not.toContain('call');
    expect(actions().length).toBeGreaterThan(withNumber - 1);
  });
});

describe('비회원 장바구니를 끈 상점의 카드 담기', () => {
  /**
   * @scenario case=guest_switch
   * @effects card_add_opens_login_guide_without_request
   */
  it('비회원은 요청 없이 로그인 안내 창을 받고, 회원과 로그인 여부를 모르는 때는 그대로 담는다', async () => {
    const add = () => quickAddToCartHandler({ handler: 'x', params: { product: { id: 7, options_count: 1, has_additional_options: false } } } as any);
    expect(await add()).toBe(false);
    expect(modalOpen).toHaveBeenCalledWith('guest_purchase_login_modal');
    expect(dispatch).not.toHaveBeenCalled();

    modalOpen.mockClear();
    globalState.currentUser = { uuid: 'u-1' };
    await add();
    expect(dispatch).toHaveBeenCalled();
    expect(modalOpen).not.toHaveBeenCalledWith('guest_purchase_login_modal');

    // 로그인 여부를 아직 모르면 막지 않는다
    dispatch.mockClear();
    globalState.currentUser = undefined;
    await add();
    expect(dispatch).toHaveBeenCalled();
    expect(modalOpen).not.toHaveBeenCalledWith('guest_purchase_login_modal');
  });

  /**
   * @scenario case=guest_switch
   * @effects card_add_opens_login_guide_without_request
   */
  it.each([
    ['둘 다 켬', { guest_cart_enabled: true, guest_checkout_enabled: true }],
    ['구매만 끔', { guest_cart_enabled: true, guest_checkout_enabled: false }],
  ])('%s: 비회원도 카드에서 한 번의 요청으로 담는다', async (_name, order) => {
    globalState.modules['sirsoft-ecommerce'].order_settings = order;
    await quickAddToCartHandler({ handler: 'x', params: { product: { id: 7, options_count: 1, has_additional_options: false } } } as any);
    const posts = dispatch.mock.calls.filter(([action]: any[]) => action.handler === 'apiCall' && String(action.target).endsWith('/cart') && action.params?.method === 'POST');
    expect(posts).toHaveLength(1);
    expect(modalOpen).not.toHaveBeenCalledWith('guest_purchase_login_modal');
  });

  /**
   * @scenario case=guest_switch
   * @effects card_add_opens_login_guide_without_request
   */
  it('옵션을 골라야 하는 상품도 빠른 옵션 창을 열지 않고 로그인 안내 창을 연다', async () => {
    expect(await openQuickOptionHandler({ handler: 'x', params: { product: { id: 7, options_count: 3, has_additional_options: false } } } as any)).toBe(false);
    expect(dispatch).not.toHaveBeenCalled();
    expect(modalOpen.mock.calls).toEqual([['guest_purchase_login_modal']]);
    expect(globalState.quickOptionModal).toBeUndefined();
  });
});
