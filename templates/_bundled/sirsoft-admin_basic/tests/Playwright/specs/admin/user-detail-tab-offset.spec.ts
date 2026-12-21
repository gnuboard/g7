/**
 * 관리자 회원 상세 — 고정 탭 막대의 실제 높이로 정하는 이동·스크롤 추적 오프셋
 *
 * 회원 상세 탭 막대는 탭 이름 단위로 줄을 넘겨 폭·켜진 탭 수마다 높이가 다르다(1440 두 줄 85px, 1024·768 세 줄 131px,
 * 390 「섹션 이동」 상자 65px). 고정 오프셋(부품 기본 120)으로는 구역 머리가 1440 에서 막대 아래 35px, 1024 에서는 막대 밑에
 * 가렸다. 탭 부품이 스스로 고정된 막대의 실제 아래끝을 재서 「아래끝 + 17px」보다 작게 서지 않게 한 뒤:
 * - 탭(좁은 화면은 「섹션 이동」 선택 상자)을 누르면 구역 머리가 고정 막대 바로 아래(0~30px)에 선다 — 페이지 바닥에 막혀
 *   더 올라가지 못하는 뒤쪽 구역은 뺀다(스크롤 최대값 도달).
 * - 스크롤 추적: 구역 머리를 막대 아래 17px 에 두면 그 구역의 탭이 켜진다(넓은 화면).
 * - 막대는 스크롤 영역 맨 위에 붙고 가로 넘침이 없다.
 * jsdom 은 위치가 0 이라 이 축을 재지 못한다(오프셋 계산 자체는 TabNavigationScroll.test.tsx c42~c46 이 잠근다).
 *
 * 데이터: 만들거나 저장하지 않는다 — 회원 목록 첫 회원의 상세 화면을 연다(시험 토큰 계정 발급만).
 * 매니페스트 마킹(@scenario/@effects)은 테스트마다 그 케이스 위에 둔다(tab-navigation-scroll.yaml).
 */
import type { Page } from '@playwright/test';
import { test, expect, authenticatePage } from '../../fixtures/admin-template-auth';

const NAV = '#user_detail_tabs';

/** 스크롤 영역·탭 막대·구역 위치를 잰다 */
async function measure(page: Page, sectionId?: string) {
  return page.evaluate((sid) => {
    const area = document.getElementById('right_content_area')!;
    const nav = document.getElementById('user_detail_tabs')!;
    const a = area.getBoundingClientRect();
    const n = nav.getBoundingClientRect();
    const s = sid ? document.getElementById(sid)?.getBoundingClientRect() : undefined;
    return {
      areaTop: a.top,
      navTop: n.top,
      navBottom: n.bottom,
      navHeight: n.height,
      position: getComputedStyle(nav).position,
      sectionTop: s?.top ?? null,
      atMax: area.scrollTop >= area.scrollHeight - area.clientHeight - 2,
      overflowX: Math.max(area.scrollWidth - area.clientWidth, document.documentElement.scrollWidth - document.documentElement.clientWidth),
    };
  }, sectionId);
}

/** 보이는 탭 id 목록(탭 순서) — 구역 id 가 탭 id 와 같다(sectionIdPrefix 빈 값). 탭 버튼이 그려지는 넓은 화면에서 읽는다 */
async function tabIds(page: Page): Promise<string[]> {
  return page.evaluate(() =>
    Array.from(document.querySelectorAll('#user_detail_tabs [role="tab"]')).map((el) => el.getAttribute('data-tab-id') ?? ''),
  );
}

/** 회원 목록 첫 회원의 상세 화면을 넓은 화면으로 열고 탭 id 목록을 읽는다 */
async function openFirstUser(page: Page, token: string): Promise<string[]> {
  await authenticatePage(page, token);
  const list = await page.request.get('/api/admin/users?per_page=1', {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
  });
  expect(list.ok()).toBeTruthy();
  const body = await list.json();
  const first = (body?.data?.data ?? body?.data ?? [])[0];
  const userId = first?.uuid ?? first?.id;
  expect(userId, '회원 목록 첫 회원').toBeTruthy();
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto(`/admin/users/${userId}`);
  await expect(page.locator(NAV)).toBeVisible({ timeout: 30_000 });
  await expect(page.locator('#basic_info')).toBeAttached({ timeout: 30_000 });
  await page.waitForTimeout(800);
  const ids = await tabIds(page);
  expect(ids.length).toBeGreaterThan(2);
  return ids;
}

test.describe('@sirsoft-admin_basic 회원 상세 고정 탭 실제 높이 오프셋', () => {
  test.describe.configure({ timeout: 180_000 });

  for (const width of [1440, 1024, 768, 390]) {
    // @scenario case=c42
    // @effects tab_nav_sticky_bar_measured_offset
    test(`탭으로 이동한 구역 머리가 고정 막대 바로 아래에 선다 (${width})`, async ({ page, userManageToken }) => {
      const ids = await openFirstUser(page, userManageToken);
      await page.setViewportSize({ width, height: 900 });
      await page.waitForTimeout(800);

      await page.evaluate(() => document.getElementById('right_content_area')!.scrollBy(0, 600));
      await page.waitForTimeout(400);
      const scrolled = await measure(page);
      expect(scrolled.position).toBe('sticky');
      expect(Math.abs(scrolled.navTop - scrolled.areaTop)).toBeLessThanOrEqual(1);
      expect(scrolled.overflowX).toBeLessThanOrEqual(0);

      let checked = 0;
      for (const [i, sectionId] of ids.entries()) {
        await page.evaluate(() => document.getElementById('right_content_area')!.scrollTo(0, 0));
        await page.waitForTimeout(200);
        if (width >= 768) {
          await page.locator(`${NAV} [role="tab"]`).nth(i).click();
        } else {
          await page.locator(`${NAV} [aria-haspopup="listbox"]`).click();
          await page.locator('[role="listbox"]:visible [role="option"]').nth(i).click();
        }
        await page.waitForTimeout(2500);
        const jumped = await measure(page, sectionId);
        const gap = (jumped.sectionTop as number) - jumped.navBottom;
        console.log(`[${width}] ${sectionId} navHeight=${Math.round(jumped.navHeight)} gap=${Math.round(gap)}${jumped.atMax ? ' (바닥)' : ''}`);
        if (jumped.atMax && gap > 30) {
          continue; // 페이지 바닥 — 더 올라갈 수 없다
        }
        expect(gap, `${sectionId} 고정 막대 아래 틈`).toBeGreaterThanOrEqual(0);
        expect(gap, `${sectionId} 고정 막대 아래 틈`).toBeLessThanOrEqual(30);
        if (width >= 768) {
          await expect(page.locator(`${NAV} [role="tab"]`).nth(i)).toHaveAttribute('aria-selected', 'true');
        }
        checked += 1;
      }
      expect(checked, '바닥에 막히지 않은 구역').toBeGreaterThan(1);
    });
  }

  // @scenario case=c46
  // @effects tab_navigation_scrolls, tab_nav_sticky_bar_measured_offset
  test('스크롤 추적: 구역 머리를 막대 아래 17px 에 두면 그 구역 탭이 켜진다 (1024, 세 줄 막대)', async ({ page, userManageToken }) => {
    const ids = await openFirstUser(page, userManageToken);
    await page.setViewportSize({ width: 1024, height: 900 });
    await page.waitForTimeout(800);

    for (const [i, sectionId] of ids.slice(1, 3).entries()) {
      // 구역 머리가 막대 아래 17px 에 오도록 스크롤한다(사용자 스크롤과 같은 scroll 이벤트)
      await page.evaluate((sid) => {
        const area = document.getElementById('right_content_area')!;
        const nav = document.getElementById('user_detail_tabs')!;
        const sec = document.getElementById(sid)!;
        // 막대가 고정되기 전이면 한 번 내려 고정시킨 뒤 잰다
        area.scrollBy(0, 400);
        const delta = sec.getBoundingClientRect().top - (nav.getBoundingClientRect().bottom + 17);
        area.scrollBy(0, delta);
      }, sectionId);
      await page.waitForTimeout(500);
      await expect(page.locator(`${NAV} [role="tab"]`).nth(i + 1), sectionId).toHaveAttribute('aria-selected', 'true');
    }
  });
});
