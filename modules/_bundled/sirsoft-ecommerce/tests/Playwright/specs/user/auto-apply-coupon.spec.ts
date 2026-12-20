/**
 * E2E: 자동 적용 쿠폰 — 주문서에서 켜고 끄기.
 *
 * @scenario auto-apply-coupon
 * 효과 요약(마커 아님 — 평문): 조건이 맞는 자동 적용 쿠폰이 주문서에 켜진 채 붙고, 스위치로 끄면 결제 예정 금액이 쿠폰 금액만큼
 *   오르며 끈 쿠폰이 줄그음으로 남고, 새로 열어도 끈 상태가 유지되며, 다시 켜면 원래 금액으로 돌아온다.
 *
 * 전제: `playwright:seed-member-grade-sale` 의 자동 적용 쿠폰(주문 금액 1,000원 할인, 조합 불가)과 골드 회원·등급 할인 상품
 * (30,000원, 골드 5%). fixtures/member-grade-sale-seed.ts 가 세우고 거둔다.
 *
 * 매트릭스:
 *   T1 주문서 첫 화면 — 자동 쿠폰 줄이 켜진 스위치(aria-checked=true)로 보인다
 *   T2 끄기 — 결제 예정 금액 +1,000원, 줄그음 줄과 꺼진 스위치
 *   T3 새로 열기 — 끈 상태가 임시주문에 남아 그대로 보인다
 *   T4 다시 켜기 — 결제 예정 금액이 처음과 같다
 */
import type { Page } from '@playwright/test';
import { test, expect, authenticatePage } from '../../fixtures/member-grade-sale-seed';

const EC = '/api/modules/sirsoft-ecommerce';
const COUPON_NAME = /E2E-1008 자동 1,000원/;

/**
 * 서버가 계산한 결제 예정 금액을 읽는다.
 *
 * @param page 페이지
 * @param headers 인증 헤더
 * @returns 결제 예정 금액
 */
async function finalAmount(page: Page, headers: Record<string, string>): Promise<number> {
  const json = await (await page.request.get(`${EC}/checkout`, { headers })).json();

  return Number(json?.data?.calculation?.summary?.final_amount ?? NaN);
}

test.describe('자동 적용 쿠폰 켜고 끄기', () => {
  /**
   * @scenario case=e2e_auto_apply_coupon_01
   *
   * @effects e2e_auto_apply_coupon_01
   */
  test('T1~T4 자동 쿠폰을 끄면 금액이 오르고, 새로 열어도 꺼진 채이며, 다시 켜면 돌아온다', async ({ page, memberGradeSeed }) => {
    const token = memberGradeSeed.member.token;
    const headers = { Accept: 'application/json', Authorization: `Bearer ${token}` };
    const product = memberGradeSeed.products.grade;
    await authenticatePage(page, token);

    const detail = await (await page.request.get(`${EC}/products/${product.id}`, { headers })).json();
    const optionId = detail?.data?.options?.[0]?.id;
    expect(optionId, '시드 상품에 옵션이 없다').toBeTruthy();
    const opened = await page.request.post(`${EC}/checkout`, {
      headers,
      data: { direct_items: [{ product_id: product.id, product_option_id: optionId, quantity: 1 }] },
    });
    expect(opened.status(), '주문서를 열지 못했다').toBe(201);

    // T1
    await page.goto('/shop/checkout');
    const onSwitch = page.getByRole('switch', { name: COUPON_NAME });
    await expect(onSwitch).toBeVisible({ timeout: 20_000 });
    await expect(onSwitch).toHaveAttribute('aria-checked', 'true');
    const withCoupon = await finalAmount(page, headers);

    // T2 끄기
    await onSwitch.click();
    const offSwitch = page.getByRole('switch', { name: COUPON_NAME });
    await expect(offSwitch).toHaveAttribute('aria-checked', 'false', { timeout: 20_000 });
    await expect(page.locator('.line-through', { hasText: COUPON_NAME })).toBeVisible();
    expect(await finalAmount(page, headers), '끄면 쿠폰 금액만큼 오른다').toBe(withCoupon + 1000);

    // T3 새로 열기
    await page.reload();
    await expect(page.getByRole('switch', { name: COUPON_NAME })).toHaveAttribute('aria-checked', 'false', { timeout: 20_000 });

    // T4 다시 켜기
    await page.getByRole('switch', { name: COUPON_NAME }).click();
    await expect(page.getByRole('switch', { name: COUPON_NAME })).toHaveAttribute('aria-checked', 'true', { timeout: 20_000 });
    expect(await finalAmount(page, headers), '다시 켜면 처음 금액').toBe(withCoupon);
  });
});
