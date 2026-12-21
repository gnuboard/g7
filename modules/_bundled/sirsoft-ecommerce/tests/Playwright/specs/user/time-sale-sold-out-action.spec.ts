/**
 * E2E: 타임세일 한정 수량 소진 동작 — 「목록에서 숨김」·「정가로 판매」(부채 I, PO 결정).
 *
 * @scenario time-sale
 * 효과 요약(마커 아님 — 평문): 한정 수량이 다 팔린 상품은 소진 동작이 「목록에서 숨김」이면 타임세일 화면에서 빠지고,
 *   「정가로 판매」면 화면에 남아 원래 가격으로 보인다. 관리자 세일 수정 화면의 소진 동작 선택지와 안내 문구가 같은 뜻을 말한다.
 *
 * 전제는 spec 이 스스로 세운다 — `playwright:seed-member-grade-sale` 이 진행 중 「반짝 세일」(목록에서 숨김, 15,000원 상품과
 * 수량 0 인 「소진 숨김 상품」)과 「정가 전환 세일」(정가로 판매, 수량 0 인 30,000원 「소진 정가 상품」)을 만든다.
 *
 * 매트릭스:
 *   S1 사용자 타임세일 화면 — 숨김 세일의 안 팔린 상품은 보이고 다 팔린 상품은 없다
 *   S2 사용자 타임세일 화면 — 정가 세일의 다 팔린 상품은 보이고 원래 가격 30,000원이다
 *   S3 관리자 세일 수정 화면 — 선택지 「목록에서 숨김」·「정가로 판매」와 안내 문구 (관리자 토큰이 있을 때만)
 */
import { test, expect, authenticatePage, MEMBER_GRADE_SEED_MARK } from '../../fixtures/member-grade-sale-seed';
import { ADMIN_TOKEN, ADMIN_TOKEN_SKIP_REASON, prepareAdminPage } from '../../fixtures/admin-env-token';

test.describe('타임세일 소진 동작', () => {
  /**
   * @scenario case=e2e_time_sale_sold_out_action_01
   *
   * @effects e2e_time_sale_sold_out_action_01
   */
  test('S1·S2 다 팔린 상품은 「목록에서 숨김」이면 빠지고 「정가로 판매」면 원래 가격으로 남는다', async ({ page, memberGradeSeed }) => {
    await authenticatePage(page, memberGradeSeed.member.token);
    await page.goto('/shop/time-sales');

    await expect(page.getByText(`${MEMBER_GRADE_SEED_MARK} 반짝 세일`).first()).toBeVisible({ timeout: 20_000 });
    await expect(page.getByText(`${MEMBER_GRADE_SEED_MARK} 소진 숨김 상품`)).toHaveCount(0);

    const regularName = page.getByText(`${MEMBER_GRADE_SEED_MARK} 소진 정가 상품`).first();
    await expect(regularName).toBeVisible();
    const regularCard = page.locator('a', { has: regularName }).first();
    await expect(regularCard).toContainText('30,000');
    await expect(regularCard).not.toContainText('21,000');
  });

  /**
   * @scenario case=e2e_time_sale_sold_out_action_02
   *
   * @effects e2e_time_sale_sold_out_action_02
   */
  test('S3 관리자 수정 화면의 소진 동작 선택지와 안내 문구', async ({ page, memberGradeSeed }) => {
    test.skip(!ADMIN_TOKEN, ADMIN_TOKEN_SKIP_REASON);
    await prepareAdminPage(page);
    await page.goto(`/admin/ecommerce/time-sales/${memberGradeSeed.time_sales.regular_id}/edit`);

    await expect(page.getByText('목록에서 숨김', { exact: true })).toBeVisible({ timeout: 20_000 });
    await expect(page.getByText('정가로 판매', { exact: true })).toBeVisible();
    await expect(page.getByText('「목록에서 숨김」은 그 상품을 타임세일 목록에서 빼고', { exact: false })).toBeVisible();
  });
});
