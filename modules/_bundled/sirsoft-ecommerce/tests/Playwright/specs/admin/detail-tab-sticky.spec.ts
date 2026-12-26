/**
 * 관리자 주문 상세·개인결제 상세(+ 같은 고정 탭을 쓰는 클레임 상세·상품 폼) — 상세 탭 막대 상단 고정
 *
 * 브라우저로만 드러나는 축을 본다. sticky 는 부모 경계 안에서만 붙어(탭이 머리 묶음 안이면 스크롤과 함께 사라진다)
 * jsdom 에서는 위치가 0 이라 판정할 수 없다. 스크롤 영역은 관리자 상단 바 아래 `#right_content_area` 다.
 * - 스크롤 뒤에도 탭 막대가 스크롤 영역 맨 위(상단 바 바로 아래)에 붙어 있고 배경이 투명하지 않다.
 * - 탭(좁은 화면은 「섹션 이동」 선택 상자)으로 이동한 구역 머리가 고정 막대에 가리지 않고 바로 아래에 선다.
 * - 가로 넘침이 없다.
 *
 * 데이터: 이 시험은 아무것도 만들지 않는다 — 목록의 첫 주문·첫 개인결제·첫 클레임을 연다(없으면 건너뛴다). 상품 폼은 등록 화면(저장하지 않음).
 * 매니페스트 마킹(@scenario/@effects)은 테스트마다 그 케이스 위에 둔다.
 */
import type { Page } from '@playwright/test';
import { test, expect, authenticatePage } from '../../fixtures/ecommerce-auth';
import { issueToken } from '../../../../../../../tests/Playwright/fixtures/auth';

/** 스크롤 영역·탭 막대·구역 위치를 잰다 */
async function measure(page: Page, navId: string, sectionId?: string) {
  return page.evaluate(([nid, sid]) => {
    const area = document.getElementById('right_content_area')!;
    const nav = document.getElementById(nid as string)!;
    const a = area.getBoundingClientRect();
    const n = nav.getBoundingClientRect();
    const s = sid ? document.getElementById(sid)?.getBoundingClientRect() : undefined;
    return {
      areaTop: a.top,
      navTop: n.top,
      navBottom: n.bottom,
      position: getComputedStyle(nav).position,
      background: getComputedStyle(nav).backgroundColor,
      sectionTop: s?.top ?? null,
      overflowX: Math.max(area.scrollWidth - area.clientWidth, document.documentElement.scrollWidth - document.documentElement.clientWidth),
    };
  }, [navId, sectionId] as const);
}

/** 고정·이동 공통 단언 — 둘째 구역으로 이동해 구역 머리가 막대 바로 아래(0~40px)에 서는지 본다 */
async function assertStickyAndJump(page: Page, width: number, navId = 'tab_navigation', sectionSelector = '#tab_content_area [id^="section_"]') {
  const nav = page.locator(`#${navId}`);
  await expect(nav).toBeVisible({ timeout: 30_000 });

  await page.evaluate(() => document.getElementById('right_content_area')!.scrollBy(0, 1200));
  await page.waitForTimeout(400);
  const scrolled = await measure(page, navId);
  expect(scrolled.position).toBe('sticky');
  expect(Math.abs(scrolled.navTop - scrolled.areaTop)).toBeLessThanOrEqual(1);
  expect(scrolled.background).not.toBe('rgba(0, 0, 0, 0)');
  expect(scrolled.overflowX).toBeLessThanOrEqual(0);

  // 첫 구역으로 이동 — 마지막 구역은 페이지 바닥에 닿아 맨 위까지 못 올 수 있다
  await page.evaluate(() => document.getElementById('right_content_area')!.scrollTo(0, 2000));
  if (width >= 768) {
    await page.locator(`#${navId} [role="tab"]`).first().click();
  } else {
    await page.locator(`#${navId} [aria-haspopup="listbox"]`).click();
    await page.locator('[role="listbox"]:visible [role="option"]').first().click();
  }
  await page.waitForTimeout(1500);
  const firstSection = await page.evaluate((sel) => document.querySelector(sel)?.id ?? '', sectionSelector);
  const jumped = await measure(page, navId, firstSection);
  expect(jumped.sectionTop).not.toBeNull();
  const gap = (jumped.sectionTop as number) - jumped.navBottom;
  expect(gap).toBeGreaterThanOrEqual(0);
  expect(gap).toBeLessThanOrEqual(40);
}

test.describe('@sirsoft-ecommerce 상세 탭 막대 상단 고정', () => {
  test.describe.configure({ timeout: 90_000 });

  for (const width of [1440, 390]) {
    // @scenario surface=detail_tabs
    // @effects detail_tabs_stick_below_admin_header
    test(`주문 상세 탭이 스크롤 뒤 상단 바 아래에 고정되고 이동 구역이 가리지 않는다 (${width})`, async ({ page, ordersReadToken }) => {
      await authenticatePage(page, ordersReadToken);
      await page.setViewportSize({ width, height: 900 });
      await page.goto('/admin/ecommerce/orders');
      const link = page.locator('a[href^="/admin/ecommerce/orders/"]').first();
      if (!(await link.waitFor({ state: 'visible', timeout: 20_000 }).then(() => true, () => false))) test.skip(true, `주문이 없다 (${page.url()})`);
      await page.goto((await link.getAttribute('href'))!);
      await assertStickyAndJump(page, width);
    });

    // @scenario surface=detail_tabs
    // @effects detail_tabs_stick_below_admin_header
    test(`개인결제 상세 탭이 스크롤 뒤 상단 바 아래에 고정되고 이동 구역이 가리지 않는다 (${width})`, async ({ page }) => {
      await authenticatePage(page, issueToken('sirsoft-ecommerce.personal-payments.read'));
      await page.setViewportSize({ width, height: 900 });
      await page.goto('/admin/ecommerce/personal-payment');
      const link = page.locator('a[href^="/admin/ecommerce/personal-payment/PP"]').first();
      if (!(await link.waitFor({ state: 'visible', timeout: 20_000 }).then(() => true, () => false))) test.skip(true, `개인결제가 없다 (${page.url()})`);
      await page.goto((await link.getAttribute('href'))!);
      await assertStickyAndJump(page, width);
    });

    // @scenario surface=detail_tabs
    // @effects detail_tabs_stick_below_admin_header
    test(`클레임 상세 탭 이동 구역이 고정 탭 바로 아래에 선다 (${width})`, async ({ page }) => {
      await authenticatePage(page, issueToken('sirsoft-ecommerce.claims.read'));
      await page.setViewportSize({ width, height: 900 });
      await page.goto('/admin/ecommerce/claims');
      const link = page.locator('a[href^="/admin/ecommerce/claims/"]').first();
      if (!(await link.waitFor({ state: 'visible', timeout: 20_000 }).then(() => true, () => false))) test.skip(true, `클레임이 없다 (${page.url()})`);
      await page.goto((await link.getAttribute('href'))!);
      await assertStickyAndJump(page, width, 'claim_tab_navigation', '#claim_tab_content_area [id^="section_"]');
    });

    // @scenario surface=detail_tabs
    // @effects detail_tabs_stick_below_admin_header
    test(`상품 폼 탭 이동 구역이 고정 탭 바로 아래에 선다 (${width})`, async ({ page }) => {
      await authenticatePage(page, issueToken('sirsoft-ecommerce.products.create'));
      await page.setViewportSize({ width, height: 900 });
      await page.goto('/admin/ecommerce/products/create');
      // 상품 폼은 구역 id 접두어가 없다(sectionIdPrefix="") — 첫 탭 id 가 곧 첫 구역 id
      await assertStickyAndJump(page, width, 'tab_navigation', '#basic');
    });
  }
});
