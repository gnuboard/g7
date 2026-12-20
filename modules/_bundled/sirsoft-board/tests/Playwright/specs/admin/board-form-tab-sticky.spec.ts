/**
 * 게시판 생성·수정 화면 — 고정 탭 막대 클릭 이동 오프셋
 *
 * 탭 막대는 스크롤 영역(`#right_content_area`, 관리자 상단 바 바로 아래) 맨 위에 고정된다. 이동 오프셋이 부품 기본값 120 이면
 * 탭을 누른 뒤 구역 머리가 고정 탭 아래 약 80px 떨어져 섰다(1440 실측 81px). 브라우저로만 드러나는 축이다 —
 * jsdom 에서는 위치가 0 이라 sticky·이동 결과를 판정할 수 없다(오프셋 값 자체는 admin-board-form.test.tsx 가 잠근다).
 * - 스크롤 뒤에도 탭 막대가 스크롤 영역 맨 위에 붙어 있고 배경이 투명하지 않다.
 * - 탭(좁은 화면은 「섹션 이동」 선택 상자)으로 이동한 구역 머리가 고정 막대에 가리지 않고 바로 아래(0~40px)에 선다.
 *   이동이 페이지 바닥에 막히지 않는 앞쪽 구역(권한·목록·게시글 설정)을 본다.
 * - 가로 넘침이 없다.
 *
 * 데이터: 아무것도 만들거나 저장하지 않는다 — 샘플 시드의 자유게시판(`free`) 수정 화면을 연다.
 * 매니페스트 마킹(@scenario/@effects)은 테스트마다 그 케이스 위에 둔다(admin-board-form-layout.yaml).
 */
import type { Page } from '@playwright/test';
import { test, expect, authenticatePage } from '../../fixtures/board-auth';

const SLUG = 'free';
const SECTIONS = ['section_permissions_card', 'section_list_card', 'section_post_card'];

/** 스크롤 영역·탭 막대·구역 위치를 잰다 */
async function measure(page: Page, sectionId?: string) {
    return page.evaluate((sid) => {
        const area = document.getElementById('right_content_area')!;
        const nav = document.getElementById('tab_navigation')!;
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
    }, sectionId);
}

test.describe('@sirsoft-board 게시판 폼 고정 탭 이동', () => {
    test.describe.configure({ timeout: 120_000 });

    for (const width of [1440, 390]) {
        // @scenario case=tab_navigation_offset
        // @effects board_form_tab_jump_lands_below_sticky_nav
        test(`탭으로 이동한 구역 머리가 고정 탭 바로 아래에 선다 (${width})`, async ({ page, boardManageToken }) => {
            await authenticatePage(page, boardManageToken);
            await page.setViewportSize({ width, height: 900 });
            await page.goto(`/admin/boards/${SLUG}/edit`);
            const nav = page.locator('#tab_navigation');
            await expect(nav).toBeVisible({ timeout: 30_000 });
            await expect(page.locator(`#${SECTIONS[0]}`)).toBeAttached({ timeout: 30_000 });

            await page.evaluate(() => document.getElementById('right_content_area')!.scrollBy(0, 1200));
            await page.waitForTimeout(400);
            const scrolled = await measure(page);
            expect(scrolled.position).toBe('sticky');
            expect(Math.abs(scrolled.navTop - scrolled.areaTop)).toBeLessThanOrEqual(1);
            expect(scrolled.background).not.toBe('rgba(0, 0, 0, 0)');
            expect(scrolled.overflowX).toBeLessThanOrEqual(0);

            for (const [i, sectionId] of SECTIONS.entries()) {
                await page.evaluate(() => document.getElementById('right_content_area')!.scrollTo(0, 0));
                await page.waitForTimeout(200);
                // 탭 순서: 기본 · 권한 · 목록 · 게시글 … — 첫 탭(기본)을 건너뛴 순번
                if (width >= 768) {
                    await page.locator('#tab_navigation [role="tab"]').nth(i + 1).click();
                } else {
                    await page.locator('#tab_navigation [aria-haspopup="listbox"]').click();
                    await page.locator('[role="listbox"]:visible [role="option"]').nth(i + 1).click();
                }
                // 긴 화면(390 은 약 1만 px)을 부드럽게 스크롤하므로 이동이 끝날 때까지 기다린다
                await page.waitForTimeout(3000);
                const jumped = await measure(page, sectionId);
                expect(jumped.sectionTop, sectionId).not.toBeNull();
                const gap = (jumped.sectionTop as number) - jumped.navBottom;
                expect(gap, `${sectionId} 고정 탭 아래 틈`).toBeGreaterThanOrEqual(0);
                expect(gap, `${sectionId} 고정 탭 아래 틈`).toBeLessThanOrEqual(40);
            }
        });
    }
});
