/**
 * 비회원 장바구니·구매 스위치 (쇼핑몰 설정 「비회원 주문」)
 *
 * 레이아웃은 같은 판정을 사용자 화면 상속원(`_user_base`)의 계산값 `guestCartBlocked`·`guestCheckoutBlocked` 로 읽는다.
 * 여기 있는 것은 레이아웃 밖(상품 카드 핸들러)이 쓰는 짝이다. 값을 모르면 막지 않는다 — 서버가 다시 판정한다.
 */

/** 서버가 비회원 요청을 거부할 때 `errors.code` 에 싣는 값 (403) */
export const GUEST_PURCHASE_BLOCK_CODES: string[] = ['guest_cart_disabled', 'guest_checkout_disabled'];

/** 로그인 안내 창 이름 (사용자 화면 상속원 `_user_base` 의 창) */
export const GUEST_PURCHASE_LOGIN_MODAL_ID = 'guest_purchase_login_modal';

const g7 = (): any => (window as any).G7Core;

/**
 * 지금 보는 사람이 비회원이고 상점이 비회원 장바구니를 껐는가.
 *
 * @returns 막아야 하면 true (로그인 여부나 설정을 아직 모르면 false)
 */
export function isGuestCartBlocked(): boolean {
  const state = g7()?.state?.get?.();
  if (!state || state.currentUser === undefined || state.currentUser?.uuid) return false;
  return state.modules?.['sirsoft-ecommerce']?.order_settings?.guest_cart_enabled === false;
}

/** 로그인 안내 창을 연다. */
export function openGuestPurchaseLogin(): void {
  g7()?.modal?.open?.(GUEST_PURCHASE_LOGIN_MODAL_ID);
}
