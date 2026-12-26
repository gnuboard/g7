/**
 * 라벨별 상품 목록 화면 — 뱃지를 눌러 들어가고, 정렬이 주소에 남고, 없는 라벨은 404 다
 *
 * 관리자 API 로 라벨 하나를 만들어 사용자 목록에 보이는 상품 둘에 붙이고, 사용자 화면에서 카드의 뱃지를 눌러 라벨 화면으로
 * 간다. 만든 라벨은 떼고 지우며, 상품의 다른 라벨은 건드리지 않는다.
 *
 * 소속 시나리오(마커 아님 — 평문): shop-label-screen
 */
import { test, expect, type APIRequestContext } from '@playwright/test';

import { issueToken } from '../../../../../../tests/Playwright/fixtures/auth';
import { dismissCookieBanner } from '../../../../../../tests/Playwright/fixtures/member-fields';

const API = '/api/modules/sirsoft-ecommerce';
const SLUG = `e2e-label-${Date.now().toString(36)}`;
const NAME = `E2E ${SLUG}`;

test.describe('라벨별 상품 목록', () => {
  let request: APIRequestContext;
  let headers: Record<string, string> = {};
  let labelId: number | null = null;
  let products: Array<{ id: number; product_code: string }> = [];

  test.beforeAll(async ({ playwright, baseURL }) => {
    headers = { Authorization: `Bearer ${issueToken()}`, Accept: 'application/json' };
    request = await playwright.request.newContext({ baseURL, ignoreHTTPSErrors: true });
    const created = await request.post(`${API}/admin/product-labels`, {
      headers,
      data: { name: { ko: NAME, en: NAME }, slug: SLUG, color: '#1447E6', is_active: true },
    });
    expect(created.status(), await created.text()).toBe(201);
    labelId = (await created.json()).data.id;

    const listed = await (await request.get(`${API}/products?per_page=2`)).json();
    products = listed.data.data;
    expect(products).toHaveLength(2);
    const attached = await request.patch(`${API}/admin/products/bulk-labels`, {
      headers,
      data: { ids: products.map((p) => p.id), action: 'attach', label_ids: [labelId], start_date: null, end_date: null },
    });
    expect(attached.status(), await attached.text()).toBe(200);
  });

  test.afterAll(async () => {
    if (labelId !== null) {
      if (products.length > 0) {
        await request.patch(`${API}/admin/products/bulk-labels`, {
          headers,
          data: { ids: products.map((p) => p.id), action: 'detach', label_ids: [labelId] },
        });
      }
      await request.delete(`${API}/admin/product-labels/${labelId}`, { headers });
    }
    await request.dispose();
  });

  // @scenario case=label_screen
  // @effects label_screen_reached_from_badge
  test('카드의 뱃지를 누르면 그 라벨로 거른 전체 상품 목록으로 가고, 라벨 화면은 주소로 열어 정렬을 바꾸면 주소와 순서가 바뀐다', async ({ page }) => {
    await page.goto('/shop/products');
    await dismissCookieBanner(page);
    await page.locator(`a[href$="/shop/products?label=${SLUG}"]`).first().click({ timeout: 30_000 });
    await expect(page).toHaveURL(new RegExp(`/shop/products\\?label=${SLUG}$`));
    for (const product of products) {
      await expect(page.locator(`a[href*="/shop/products/${product.product_code}"]`).first()).toBeVisible();
    }

    await page.goto(`/shop/label/${SLUG}`);
    await expect(page.getByRole('heading', { level: 1 })).toContainText(NAME);
    for (const product of products) {
      await expect(page.locator(`a[href$="/shop/products/${product.product_code}"]`).first()).toBeVisible();
    }

    const sorted = page.waitForResponse((r) => r.url().includes('/products?') && r.url().includes('sort=price_asc'));
    await page.getByRole('button', { name: /기본순/ }).click();
    await page.getByRole('option', { name: '가격 낮은순' }).click();
    const body = await (await sorted).json();
    const prices = body.data.data.map((row: { selling_price: number }) => row.selling_price);
    expect(prices).toHaveLength(2);
    expect(prices[0]).toBeLessThanOrEqual(prices[1]);
    await expect(page).toHaveURL(/[?&]sort=price_asc/);
  });

  // @scenario case=label_not_found
  // @effects label_screen_not_found
  test('없는 라벨 주소는 404 화면이다', async ({ page }) => {
    await page.goto(`/shop/label/${SLUG}-missing`);
    await expect(page.getByText('404').first()).toBeVisible({ timeout: 30_000 });
  });
});
