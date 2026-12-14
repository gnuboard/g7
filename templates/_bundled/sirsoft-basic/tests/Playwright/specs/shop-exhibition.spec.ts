/**
 * 기획전 — 관리자 API 로 등록한 기획전이 사용자 목록·상세에 보이고, 「더보기」·이동 줄·스타일 파일이 동작한다
 *
 * 흐름 한 벌은 실제 서버로 잰다: 관리자 토큰으로 `admin/exhibitions` 에 본문 구역(운영자 `<style>`·class 포함) 하나를 가진
 * 기획전을 등록 → 사용자 `/shop/exhibitions` 에 카드가 보이고 → 카드를 눌러 상세로 가면 머리 줄·본문·문서 머리의 스타일 링크
 * 1개·운영자 class 에 가둔 스타일이 적용된다 → 다른 화면으로 가면 스타일 링크가 빠진다. 등록한 기획전은 끝에 지운다.
 * 상품 묶음·쿠폰·탭이 섞인 상세는 응답을 page.route 로 고정해 잰다 — 사이트의 실제 상품·쿠폰 유무와 무관하게 화면 동작만 본다.
 * 서버 계약(노출 판정·이동 줄 규칙·스타일 가두기)은 PHPUnit 이커머스 기획전 시험이 덮는다.
 *
 * 소속 시나리오(마커 아님 — 평문): shop-exhibition
 * 효과 요약(마커 아님 — 평문): exhibition_admin_to_user_flow, exhibition_load_more, exhibition_nav_scroll_to_section, exhibition_tab_switch
 */
import { test, expect, type APIRequestContext, type Page } from '@playwright/test';

import { issueToken } from '../../../../../../tests/Playwright/fixtures/auth';
import { dismissCookieBanner } from '../../../../../../tests/Playwright/fixtures/member-fields';

const API = '/api/modules/sirsoft-ecommerce';
const SLUG = `e2e-exhibition-${Date.now().toString(36)}`;

/**
 * 사이트 팝업·쿠키 배너가 떠 있으면 닫는다 — 화면을 덮어 단추 누르기를 가로챈다.
 *
 * @param page 페이지
 */
async function clearOverlays(page: Page): Promise<void> {
  await dismissCookieBanner(page);
  const close = page.getByRole('button', { name: '닫기', exact: true }).first();
  if (await close.isVisible().catch(() => false)) await close.click().catch(() => undefined);
}

/**
 * 관리자 API 요청 머리.
 *
 * @param token 관리자 토큰
 * @returns 요청 머리
 */
const adminHeaders = (token: string) => ({ Authorization: `Bearer ${token}`, Accept: 'application/json' });

const product = (id: number) => ({
  id,
  product_code: `E2E-${id}`,
  name: `e2e 상품 ${id}`,
  name_localized: `e2e 상품 ${id}`,
  thumbnail_url: null,
  selling_price: 10000,
  selling_price_formatted: '10,000원',
  list_price: 10000,
  list_price_formatted: '10,000원',
  sales_status: 'on_sale',
  labels: [],
});

/**
 * 상품 묶음 두 개(제목 있음)와 본문 하나를 가진 고정 상세 응답.
 *
 * @param withTabs 탭을 둘지
 * @param tab 고른 탭 id
 * @returns 응답 본문
 */
function fixedDetail(withTabs: boolean, tab = 5) {
  const best = { id: 13, type: 'products', title: 'BEST', initial_count: 2, products_count: 4, has_more: true, products: [product(1), product(2)] };
  const outer = { id: 15, type: 'products', title: '아우터', initial_count: 10, products_count: 8, has_more: false, products: [3, 4, 5, 6, 7, 8, 9, 10].map(product) };
  const content = { id: 11, type: 'content', html: '<p>고정 본문</p>', scope_class: 'gxs-e2efix' };
  const base = {
    id: 99, slug: 'e2e-fixed', title: 'e2e 고정 기획전', subtitle: '부제', thumbnail_url: null,
    starts_at: null, ends_at: null, starts_on: null, ends_on: null, status: 'ongoing', status_label: '진행 중', is_ended: false, view_count: 7,
    banner_pc_url: null, banner_mobile_url: null, stylesheet_url: null,
  };
  if (!withTabs) {
    return { success: true, message: 'ok', data: { ...base, tabs: [], active_tab_id: null, sections: [content, best, outer], tab_sections: [], nav: { show: true, before_index: 1, items: [{ section_id: 13, title: 'BEST' }, { section_id: 15, title: '아우터' }] } } };
  }
  const tabSections = tab === 5 ? [best] : [{ ...outer, id: 25 }];
  return {
    success: true,
    message: 'ok',
    data: {
      ...base,
      tabs: [{ id: 5, name: '남성' }, { id: 6, name: '여성' }],
      active_tab_id: tab,
      sections: [content],
      tab_sections: tabSections,
      nav: { show: true, before_index: null, items: tabSections.map((s) => ({ section_id: s.id, title: s.title })) },
    },
  };
}

test.describe('기획전 — 등록에서 사용자 화면까지', () => {
  let request: APIRequestContext;
  let token = '';
  let createdId: number | null = null;

  test.beforeAll(async ({ playwright, baseURL }) => {
    token = issueToken();
    request = await playwright.request.newContext({ baseURL, ignoreHTTPSErrors: true });
    const response = await request.post(`${API}/admin/exhibitions`, {
      headers: adminHeaders(token),
      data: {
        slug: SLUG,
        title: { ko: 'e2e 기획전', en: 'e2e exhibition' },
        subtitle: { ko: 'e2e 부제', en: 'e2e subtitle' },
        after_end: 'show_ended',
        is_visible: true,
        tabs: [],
        sections: [
          {
            key: 'content-1',
            type: 'content',
            content: {
              ko: '<style>.hero { display: flex; } .hero p { color: rgb(220, 38, 38); }</style><div class="hero"><p>e2e 본문</p></div>',
              en: '<style>.hero { display: flex; }</style><div class="hero"><p>e2e body</p></div>',
            },
          },
        ],
      },
    });
    expect(response.status(), await response.text()).toBeLessThan(300);
    const json = await response.json();
    createdId = Number(json?.data?.id ?? 0) || null;
  });

  test.afterAll(async () => {
    if (createdId !== null) {
      await request.delete(`${API}/admin/exhibitions/${createdId}`, { headers: adminHeaders(token) });
    }
    await request.dispose();
  });

  // @scenario case=exhibition_e2e
  // @effects exhibition_admin_to_user_flow
  test('등록한 기획전이 목록 카드로 보이고, 상세에서 머리 줄·본문·가둔 스타일이 적용되며, 떠나면 스타일 링크가 빠진다', async ({ page }) => {
    const consoleErrors: string[] = [];
    page.on('console', (message) => {
      if (message.type() === 'error') consoleErrors.push(message.text());
    });

    await page.goto('/shop/exhibitions');
    await clearOverlays(page);
    const card = page.locator(`a[href*="/exhibition/${SLUG}"]`).first();
    await expect(card).toBeVisible({ timeout: 30_000 });
    await expect(card).toContainText('e2e 기획전');
    await expect(card).toContainText('e2e 부제');

    await card.click();
    await expect(page).toHaveURL(new RegExp(`/shop/exhibition/${SLUG}`));
    await expect(page.locator('#exhibition_title')).toHaveText('e2e 기획전', { timeout: 30_000 });
    await expect(page.locator('#exhibition_view_count')).toBeVisible();

    // 운영자 class 는 gx- 접두가 붙고, 가둔 스타일 파일이 문서 머리에 하나 붙는다 — 페이지 안 <style> 은 만들지 않는다
    const hero = page.locator('.gx-hero').first();
    await expect(hero).toBeVisible();
    await expect(page.locator('head link[rel="stylesheet"][href*="/style.css"]')).toHaveCount(1);
    await expect.poll(async () => hero.evaluate((el) => getComputedStyle(el).display)).toBe('flex');
    await expect.poll(async () => hero.locator('p').evaluate((el) => getComputedStyle(el).color)).toBe('rgb(220, 38, 38)');

    // 다른 화면으로 가면 스타일 링크가 빠진다
    await page.goto('/shop/products');
    await clearOverlays(page);
    await expect(page.locator('head link[rel="stylesheet"][href*="/style.css"]')).toHaveCount(0);

    expect(consoleErrors.filter((text) => /Content Security Policy|Refused to apply/i.test(text))).toEqual([]);
  });

  // @scenario case=exhibition_e2e
  // @effects exhibition_detail_not_found
  test('없는 기획전 주소는 404 화면이다', async ({ page }) => {
    await page.goto(`/shop/exhibition/${SLUG}-missing`);
    await clearOverlays(page);
    await expect(page.getByText('404').first()).toBeVisible({ timeout: 30_000 });
  });
});

test.describe('기획전 상세 — 응답 고정', () => {
  // @scenario case=exhibition_e2e
  // @effects exhibition_load_more, exhibition_nav_scroll_to_section
  test('「더보기」가 이어 받아 붙고 사라지며, 이동 줄의 묶음 단추가 그 묶음을 헤더 아래로 옮긴다', async ({ page }) => {
    await page.route(`**${API}/exhibitions/e2e-fixed?**`, (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(fixedDetail(false)) }));
    await page.route(`**${API}/exhibitions/e2e-fixed`, (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(fixedDetail(false)) }));
    const moreCalls: string[] = [];
    await page.route(`**${API}/exhibitions/e2e-fixed/sections/13/products**`, (route) => {
      moreCalls.push(route.request().url());
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, message: 'ok', data: { products: [product(11), product(12)], has_more: false, products_count: 4 } }) });
    });

    await page.goto('/shop/exhibition/e2e-fixed');
    await clearOverlays(page);
    const more = page.locator('#exhibition_more_13');
    await expect(more).toBeVisible({ timeout: 30_000 });
    await more.click();
    await expect(more).toHaveCount(0, { timeout: 10_000 });
    expect(moreCalls.some((url) => url.includes('offset=2') && url.includes('limit=20'))).toBe(true);

    const nav = page.getByTestId('exhibition-nav');
    await expect(nav).toBeVisible();
    await nav.locator('[data-section-id="15"]').click();
    await expect.poll(async () => {
      const headerBottom = await page.locator('.g7-site-header').evaluateAll((els) => Math.max(...els.map((el) => el.getBoundingClientRect().bottom)));
      const navBottom = await nav.evaluate((el) => el.getBoundingClientRect().bottom);
      const sectionTop = await page.locator('#exhibition_section_15').evaluate((el) => el.getBoundingClientRect().top);
      return sectionTop >= headerBottom - 8 && sectionTop <= navBottom + 16;
    }, { timeout: 5_000 }).toBe(true);
    await expect(nav.locator('[data-section-id="15"]')).toHaveAttribute('aria-current', 'location');
  });

  // @scenario case=exhibition_e2e
  // @effects exhibition_tab_switch
  test('탭을 누르면 ?tab= 로 바뀌어 탭 구역만 바뀌고, 뒤로 가기로 앞 탭이 돌아온다', async ({ page }) => {
    await page.route(`**${API}/exhibitions/e2e-fixed**`, (route) => {
      const url = new URL(route.request().url());
      if (url.pathname.endsWith('/e2e-fixed')) {
        const tab = Number(url.searchParams.get('tab') || 5);
        return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(fixedDetail(true, tab)) });
      }
      return route.fallback();
    });

    await page.goto('/shop/exhibition/e2e-fixed');
    await clearOverlays(page);
    await expect(page.locator('#exhibition_section_13')).toBeVisible({ timeout: 30_000 });
    await page.getByTestId('exhibition-nav-tabs').locator('[data-tab-id="6"]').click();
    await expect(page).toHaveURL(/[?&]tab=6/);
    await expect(page.locator('#exhibition_section_25')).toBeVisible({ timeout: 10_000 });
    await expect(page.locator('#exhibition_section_13')).toHaveCount(0);
    await expect(page.locator('#exhibition_section_11_content')).toBeVisible();

    await page.goBack();
    await expect(page.locator('#exhibition_section_13')).toBeVisible({ timeout: 10_000 });
    await expect(page.locator('#exhibition_section_25')).toHaveCount(0);
  });
});

