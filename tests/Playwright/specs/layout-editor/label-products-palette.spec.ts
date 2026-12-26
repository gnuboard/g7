/**
 * Layout Editor — 「라벨 상품 진열」 블록을 팔레트에서 놓고 저장해 방문자 화면에서 본다.
 *
 * 놓으면 데이터소스(`label_products`)가 함께 생기고 캔버스에 표본 상품이 그려지는지, 속성 패널의 형태 전환이
 * 캔버스에 바로 보이는지, 저장한 뒤 방문자 화면이 실제 조회로 그려지는지를 확인한다. 갓 놓은 블록은 라벨이
 * 비어 있어 방문자에게 **아무것도 그리지 않는 것**이 맞는 동작이다 — 라벨을 채운 화면은 저장된 레이아웃 응답에
 * 라벨 주소 이름을 실어 확인한다(라벨 값 입력 조작 자체는 편집기 데이터소스 화면의 spec 이 덮는다).
 *
 * 대상은 E2E 시드 화면(`e2e_sandbox`)이고, 시드는 teardown 이 걷어낸다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/label-products-widget.yaml
 */
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';
import type { Page } from '@playwright/test';
import { SANDBOX_ROOT_ID, sandboxRouteParam } from '../../fixtures/seed-layout';
import { editorPath } from '../../fixtures/layout-editor';

/** 이커머스 모듈이 팔레트에 올린 블록의 등록 이름. */
const COMPONENT = 'sirsoft-ecommerce.LabelProducts';

/** 그 팔레트 항목이 선언한 데이터소스 id. */
const SOURCE_ID = 'label_products';

/**
 * 편집기를 열고 캔버스가 노드를 그릴 때까지 기다린다.
 *
 * @param page Playwright page
 */
async function gotoEditor(page: Page): Promise<void> {
  const token = issueToken('core.templates.layouts.edit');
  await authenticatePage(page, token);
  await page.goto(`/admin/layout-editor/sirsoft-basic?route=${sandboxRouteParam()}`);
  await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
  await page.waitForSelector('[data-testid="g7le-preview-frame"]', { timeout: 30_000 });
  await page.waitForFunction(() => document.querySelectorAll('[data-editor-path]').length > 0, {
    timeout: 20_000,
  });
}

/**
 * 노드를 클릭해 선택한다.
 *
 * @param page Playwright page
 * @param path 선택할 노드의 editor path
 * @returns 선택에 성공하면 true
 */
async function selectByPath(page: Page, path: string): Promise<boolean> {
  await page.evaluate((p) => {
    const el = document.querySelector(`[data-editor-path="${p}"]`);
    if (!el) return;
    el.scrollIntoView({ block: 'center' });
    const r = el.getBoundingClientRect();
    const cx = r.left + Math.min(r.width / 2, 10);
    const cy = r.top + Math.min(r.height / 2, 10);
    for (const type of ['pointerover', 'pointermove', 'pointerdown', 'pointerup', 'click']) {
      el.dispatchEvent(new MouseEvent(type, { bubbles: true, clientX: cx, clientY: cy }));
    }
  }, path);

  return page
    .waitForSelector('[data-testid="g7le-overlay-info-button"]', { timeout: 5_000 })
    .then(() => true)
    .catch(() => false);
}

/**
 * 페이지 설정의 데이터소스 id 목록 — 운영자가 보는 자리 그대로다.
 *
 * @param page Playwright page
 * @returns 데이터소스 id 목록
 */
async function dataSourceIds(page: Page): Promise<string[]> {
  await page.getByTestId('g7le-toolbar-page-settings').click();
  await page.waitForSelector('[data-testid="g7le-page-settings"]', { timeout: 10_000 });
  await page.getByTestId('g7le-page-settings-tab-data').click();
  await page.waitForSelector('[data-testid="g7le-data-sources-panel"]', { timeout: 10_000 });

  const ids = await page.evaluate(() =>
    Array.from(document.querySelectorAll('[data-testid="g7le-data-sources-item"]'))
      .map((e) => e.getAttribute('data-ds-id') ?? '')
      .filter(Boolean),
  );

  await page.getByTestId('g7le-page-settings-close').click();
  await page.waitForSelector('[data-testid="g7le-page-settings"]', { state: 'detached', timeout: 10_000 });

  return ids;
}

/**
 * 시드 화면 컨테이너에 블록을 놓는다.
 *
 * @param page Playwright page
 */
async function insertBlock(page: Page): Promise<void> {
  const container = await editorPath(page, '', SANDBOX_ROOT_ID);
  expect(await selectByPath(page, container), '시드 화면 컨테이너 선택').toBe(true);
  await page.getByTestId('g7le-toolbar-add-element').click();
  await page.getByTestId(`g7le-palette-item-${COMPONENT}`).click({ timeout: 10_000 });
  await expect(page.locator('[data-testid="lb-root"]').first(), '놓은 블록이 캔버스에 그려져야 한다').toBeVisible({ timeout: 10_000 });
}

test.describe('@layout-editor 라벨 상품 진열 블록', () => {
  test.setTimeout(90_000);

  /**
   * @scenario case=palette_insert
   * @effects widget_insert_creates_source
   */
  test('놓으면 데이터소스가 함께 생기고 캔버스에 표본 상품이 그려진다', async ({ page }) => {
    await gotoEditor(page);
    const before = await dataSourceIds(page);
    await insertBlock(page);

    expect(await page.locator('[data-testid="lb-grid"] h3').count(), '표본 상품이 하나도 그려지지 않았다').toBeGreaterThan(0);
    const added = (await dataSourceIds(page)).filter((id) => !before.includes(id));
    expect(added.filter((id) => id === SOURCE_ID || id.startsWith(`${SOURCE_ID}_`))).toHaveLength(1);
  });

  /**
   * @scenario case=view_switch
   * @effects widget_view_switch_redraws_canvas
   */
  test('속성 패널에서 형태를 바꾸면 캔버스가 바로 그 모양으로 바뀐다', async ({ page }) => {
    await gotoEditor(page);
    await insertBlock(page);
    await expect(page.locator('[data-testid="lb-grid"]').first(), '갓 놓은 블록은 격자다').toBeVisible();

    const path = await page.locator('[data-testid="lb-root"]').first().getAttribute('data-editor-path');
    expect(await selectByPath(page, path ?? ''), '놓은 블록 선택').toBe(true);
    await page.getByTestId('g7le-overlay-info-button').click();
    await page.getByTestId('g7le-context-menu-edit-props').click();
    await page.getByTestId('g7le-property-tab-props').click();
    const view = page.getByTestId('g7le-control-lbView').getByTestId('g7le-widget-select');

    await view.selectOption('list');
    await expect(page.locator('[data-testid="lb-list"] [data-testid="lb-row"]').first()).toBeVisible({ timeout: 10_000 });
    await expect(page.locator('[data-testid="lb-grid"]')).toHaveCount(0);

    await view.selectOption('grid');
    await expect(page.locator('[data-testid="lb-grid"] h3').first()).toBeVisible({ timeout: 10_000 });
    await expect(page.locator('[data-testid="lb-list"]')).toHaveCount(0);
  });

  /**
   * @scenario case=palette_insert
   * @effects widget_saved_screen_shows_products
   */
  test('저장하면 방문자 화면이 실제 조회로 그려지고, 라벨이 비면 아무것도 그리지 않는다', async ({ page, browser }) => {
    await gotoEditor(page);
    await insertBlock(page);
    const saved = page.waitForResponse(
      (r) => /\/api\/admin\/templates\/sirsoft-basic\/layouts\//.test(r.url()) && r.request().method() === 'PUT',
      { timeout: 20_000 },
    );
    await page.getByTestId('g7le-toolbar-save').click();
    expect((await saved).status(), '저장 응답').toBe(200);

    const guest = await browser.newContext();
    const guestPage = await guest.newPage();
    const isList = (url: string) => url.includes('/products/by-label');

    // 라벨을 고르지 않은 블록 — 요청은 성공하고 화면에는 빈 상자도 없다
    const empty = guestPage.waitForResponse((r) => isList(r.url()), { timeout: 20_000 });
    await guestPage.goto('/e2e-sandbox');
    expect((await (await empty).json()).data.label).toBeNull();
    await expect(guestPage.locator('[data-testid="lb-root"]')).toHaveCount(0);

    // 라벨을 고른 블록 — 조회 요청에 켜진 라벨의 주소 이름을 실어 실제 응답을 받는다
    const labels = await (await guestPage.request.get('/api/modules/sirsoft-ecommerce/product-labels')).json();
    test.skip(labels.data.length === 0, '상품에 붙은 켜진 라벨이 없는 환경');
    await guestPage.route('**/products/by-label*', (route) => {
      const url = new URL(route.request().url());
      url.searchParams.set('label', labels.data[0].slug);
      return route.continue({ url: url.toString() });
    });
    const filled = guestPage.waitForResponse((r) => isList(r.url()), { timeout: 20_000 });
    await guestPage.reload();
    const payload = (await (await filled).json()).data;
    expect(payload.products.length).toBeGreaterThan(0);
    await expect(guestPage.locator('[data-testid="lb-grid"]').first().locator('h3')).toHaveCount(payload.products.length);
    await expect(guestPage.locator('[data-testid="lb-head"] a').first()).toHaveAttribute('href', payload.label.url);
    await guest.close();
  });
});
