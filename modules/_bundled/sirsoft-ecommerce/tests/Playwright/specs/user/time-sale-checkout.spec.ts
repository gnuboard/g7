/**
 * E2E: 타임세일 상품 → 주문서 할인 줄 → 주문 → 마이페이지 줄.
 *
 * @scenario member-grade-sale-admin-screens
 * 효과 요약(마커 아님 — 평문): 진행 중 타임세일 상품 상세에 남은 시간·세일가·원래 가격이 보이고, 주문서 「판매가 할인」 줄에
 *   타임세일 할인이 잡히며, 만든 주문의 마이페이지 상세에도 같은 할인이 남는다.
 *
 * 전제는 spec 이 스스로 세운다 — `playwright:seed-member-grade-sale` 이 진행 중 타임세일(20,000원 → 15,000원, 한정 5개)과
 * 골드 회원을 만든다(fixtures/member-grade-sale-seed.ts). 무통장 계좌는 공개 설정에서 읽고, 사용 중인 계좌가 없으면
 * 주문 생성 요청에 시험용 값을 넣는다(서버는 계좌를 설정과 대조하지 않는다 — 결제 화면 흐름은 dbank-checkout spec 몫).
 *
 * 매트릭스:
 *   T1 상품 상세 — 남은 시간·세일 배지·세일가 15,000원·원래 가격 20,000원
 *   T2 주문서 — 「판매가 할인」 줄 5,000원, 결제 예정 금액이 서버 계산과 같다
 *   T3 주문 → 마이페이지 주문 상세 — 「판매가 할인」 아래 「타임세일」 줄과 -5,000원
 */
import type { Page } from '@playwright/test';
import { test, expect, authenticatePage } from '../../fixtures/member-grade-sale-seed';

const EC = '/api/modules/sirsoft-ecommerce';

/**
 * GDPR 쿠키 동의 배너를 닫는다 (아래쪽 버튼 클릭을 가로채지 않게).
 *
 * @param page 페이지
 */
async function dismissCookieBanner(page: Page): Promise<void> {
  const acceptAll = page.getByRole('button', { name: '모두 동의' });
  if (await acceptAll.isVisible({ timeout: 3_000 }).catch(() => false)) {
    await acceptAll.click();
  }
}

test.describe('타임세일 → 주문서 → 주문 → 마이페이지', () => {
  /**
   * @scenario case=e2e_time_sale_checkout_01
   *
   * @effects e2e_time_sale_checkout_01
   */
  test('T1~T3 세일 상품을 사면 상세·주문서·주문 상세에 같은 타임세일 할인이 보인다', async ({ page, memberGradeSeed }) => {
    const token = memberGradeSeed.member.token;
    const headers = { Accept: 'application/json', Authorization: `Bearer ${token}` };
    const product = memberGradeSeed.products.timesale;
    await authenticatePage(page, token);

    // T1 상품 상세
    await page.goto(`/shop/products/${product.code}`);
    await expect(page.getByTestId('product-timesale-countdown')).toBeVisible({ timeout: 20_000 });
    await expect(page.getByTestId('product-sale-price')).toContainText('15,000');
    await expect(page.getByTestId('product-sale-strike')).toContainText('20,000');

    // T2 주문서 — 바로 구매 주문서를 API 로 열고 화면에서 본다
    const detail = await (await page.request.get(`${EC}/products/${product.id}`, { headers })).json();
    const optionId = detail?.data?.options?.[0]?.id;
    expect(optionId, '시드 상품에 옵션이 없다').toBeTruthy();
    const opened = await page.request.post(`${EC}/checkout`, {
      headers,
      data: { direct_items: [{ product_id: product.id, product_option_id: optionId, quantity: 1 }] },
    });
    expect(opened.status(), '주문서를 열지 못했다').toBe(201);

    await page.goto('/shop/checkout');
    await dismissCookieBanner(page);
    // 요약의 할인 합계는 접힌 단추(「할인 -n원」)다 — 펼쳐야 종류별 줄이 보인다
    const discountToggle = page.getByRole('button', { name: /^할인 -[0-9,]+원$/ }).first();
    await expect(discountToggle).toBeVisible({ timeout: 20_000 });
    await discountToggle.click();
    const saleRow = page.getByText('판매가 할인', { exact: false }).first();
    await expect(saleRow).toBeVisible();
    await expect(page.getByText('-5,000원').first()).toBeVisible();
    const checkout = await (await page.request.get(`${EC}/checkout`, { headers })).json();
    const summary = checkout?.data?.calculation?.summary ?? {};
    expect(summary.timesale_discount, '서버 계산의 타임세일 할인').toBe(5000);
    await expect(page.getByText(summary.final_amount_formatted).first()).toBeVisible();

    // T3 주문 → 마이페이지 상세
    const settings = await (await page.request.get(`${EC}/settings`, { headers })).json().catch(() => null);
    const account = (settings?.data?.order_settings?.bank_accounts ?? []).find((a: any) => a?.is_active !== false);
    const created = await page.request.post(`${EC}/user/orders`, {
      headers,
      data: {
        orderer: { name: 'E2E-1008 골드', phone: '010-0000-1008' },
        shipping: {
          recipient_name: 'E2E-1008 골드', recipient_phone: '010-0000-1008', country_code: 'KR',
          zipcode: '06236', address: '서울특별시 강남구 테헤란로 1', address_detail: 'E2E 1008',
        },
        payment_method: 'dbank',
        depositor_name: 'E2E1008',
        dbank: {
          bank_code: account?.bank_code || '004',
          account_number: account?.account_number || '000-1008-000000',
          account_holder: account?.account_holder || 'E2E-1008',
        },
        expected_total_amount: summary.final_amount,
      },
    });
    const body = await created.json().catch(() => null);
    expect(created.status(), `주문 생성 실패: ${JSON.stringify(body)?.slice(0, 300)}`).toBe(201);
    const orderNumber = body?.data?.order_number ?? body?.data?.order?.order_number;
    expect(orderNumber).toBeTruthy();

    await page.goto(`/mypage/orders/${orderNumber}`);
    await dismissCookieBanner(page);
    await expect(page.getByText('판매가 할인').first()).toBeVisible({ timeout: 20_000 });
    // 접힌 「할인 내역」 단추 안에도 같은 글자가 숨어 있다 — 보이는 것만 고른다
    await expect(page.getByText('타임세일', { exact: true }).locator('visible=true').first()).toBeVisible();
    await expect(page.getByText('-5,000원').first()).toBeVisible();
  });
});
