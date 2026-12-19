/**
 * 상품 라벨 관리자 흐름 — 라벨 등록 → 상품에 일괄 붙이기 → 사용자 라벨 목록 노출
 *
 * 라벨 관리 화면의 추가 창에서 이름·주소 이름을 넣어 저장하고, 상품 목록에서 상품 하나를 골라 [라벨] 창으로 붙인 뒤
 * 그 행의 상품명 아래 뱃지를 눌러 그 라벨로 걸러지는지, 사용자 라벨 화면에 그 상품이 보이는지 실제 서버로 잰다. 만든 라벨은 떼고 지우며, 상품의 다른 라벨은 건드리지 않는다.
 *
 * 저장 본문·오류 문구·권한 잠금은 화면 시험과 기능 시험이 덮는다 — 여기서는 한 흐름이 이어지는지만 본다.
 *
 * 소속 시나리오(마커 아님 — 평문): admin-product-label-screen, bulk-product-labels
 */
import { test, expect, authenticatePage } from '../../fixtures/ecommerce-auth';
import type { Locator, Page, Request } from '@playwright/test';

const ADMIN_API = '/api/modules/sirsoft-ecommerce/admin';
const PUBLIC_API = '/api/modules/sirsoft-ecommerce';

/**
 * 화면 조각을 이름으로 찾는다.
 *
 * @param page 페이지
 * @param ref 조각 이름
 * @returns 조각
 */
const part = (page: Page, ref: string): Locator => page.locator(`#${ref}`).first();

test.describe('상품 라벨 관리자 — 등록에서 사용자 노출까지', () => {
  test.setTimeout(90_000);

  // @scenario case=form_create
  // @effects label_created_attached_and_listed
  test('추가한 라벨을 상품에 일괄로 붙이면 사용자 라벨 화면에 그 상품이 보인다', async ({ page, request, productLabelManageToken }) => {
    const slug = `e2e-label-${Date.now().toString(36)}`;
    const name = `E2E ${slug}`;
    const headers = { Authorization: `Bearer ${productLabelManageToken}`, Accept: 'application/json' };
    let labelId: number | null = null;
    let productId: number | null = null;

    try {
      const listed = await (await request.get(`${PUBLIC_API}/products?per_page=1&exclude_sold_out=1`)).json();
      const product = listed.data.data[0] as { id: number; product_code: string };
      expect(product, '사용자 목록에 보이는 상품이 하나는 있어야 한다').toBeTruthy();

      await authenticatePage(page, productLabelManageToken);
      await page.goto('/admin/ecommerce/product-labels');
      await part(page, 'create_label_button').click({ timeout: 30_000 });
      const form = part(page, 'product_label_form_content');
      await expect(form).toBeVisible();
      await part(page, 'product_label_field_name').locator('input[type="text"]').first().fill(name);
      await part(page, 'product_label_field_slug').locator('input').first().fill(slug);
      await page.waitForTimeout(500);

      const created = page.waitForResponse((r) => r.url().endsWith(`${ADMIN_API}/product-labels`) && r.request().method() === 'POST');
      await part(page, 'product_label_form_save').click();
      const createdResponse = await created;
      expect(createdResponse.status()).toBe(201);
      labelId = (await createdResponse.json()).data.id;
      await expect(page.getByText(name).first()).toBeVisible();

      await page.goto(`/admin/ecommerce/products?search_field=product_code&search_keyword=${product.product_code}`);
      const open = part(page, 'bulk_label_button');
      await expect(open).toBeDisabled({ timeout: 30_000 });
      await page.locator('tbody [role="checkbox"], tbody input[type="checkbox"]').first().click();
      await expect(open).toBeEnabled();
      await open.click();
      await part(page, `bulk_label_chip_${labelId}`).click();
      // 창의 [변경] 은 조건만 담는다 — 요청이 나가지 않고, 단추 옆에 조건이 보인다
      let sentEarly = false;
      const early = (r: Request) => { if (r.url().endsWith('/products/bulk-labels')) sentEarly = true; };
      page.on('request', early);
      await part(page, 'bulk_label_apply').click();
      await expect(part(page, 'bulk_label_condition_label')).toContainText(name);
      page.off('request', early);
      expect(sentEarly).toBe(false);
      // [일괄 적용] → 확인 창 → [확인] 에서 보낸다
      await page.getByTestId('product-bulk-apply').click();
      const attached = page.waitForResponse((r) => r.url().endsWith('/products/bulk-labels') && r.request().method() === 'PATCH');
      await page.getByTestId('bulk-confirm-submit').click();
      const attachedResponse = await attached;
      expect(attachedResponse.status()).toBe(200);
      const sent = attachedResponse.request().postDataJSON() as { ids: number[]; action: string; label_ids: number[] };
      expect(sent).toMatchObject({ action: 'attach', label_ids: [labelId] });
      expect(sent.ids).toHaveLength(1);
      productId = sent.ids[0];

      // 붙인 라벨이 그 상품 행의 상품명 아래 뱃지로 보이고, 누르면 그 라벨로 걸러진다
      const chip = page.locator(`button[aria-label*="${name}"]`).first();
      await expect(chip).toBeVisible({ timeout: 30_000 });
      const filtered = page.waitForResponse((r) => r.url().includes(`${ADMIN_API}/products?`) && decodeURIComponent(r.url()).includes(`label_ids[]=${labelId}`));
      await chip.click();
      expect((await (await filtered).json()).data.data.map((row: { id: number }) => row.id)).toEqual([productId]);
      expect(decodeURIComponent(page.url())).toContain(`label_ids[]=${labelId}`);
      await expect(page.locator(`button[aria-label*="${name}"]`).first()).toHaveAttribute('aria-pressed', 'true');

      const shown = await (await request.get(`${PUBLIC_API}/products?label=${slug}`)).json();
      expect(shown.data.data.map((row: { id: number }) => row.id)).toEqual([productId]);
      await page.goto(`/shop/label/${slug}`);
      await expect(page.getByRole('heading', { level: 1 })).toContainText(name, { timeout: 30_000 });
      await expect(page.locator(`a[href$="/shop/products/${shown.data.data[0].product_code}"]`).first()).toBeVisible();
    } finally {
      if (labelId && productId) {
        await request.patch(`${ADMIN_API}/products/bulk-labels`, { headers, data: { ids: [productId], action: 'detach', label_ids: [labelId] } });
      }
      if (labelId) await request.delete(`${ADMIN_API}/product-labels/${labelId}`, { headers });
    }
  });
});
