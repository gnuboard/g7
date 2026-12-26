/**
 * E2E: 꺼 둔 템플릿도 시각 편집기에서 그 템플릿의 부품까지 그려진다
 *
 * 부품 번들은 `<script src>` 로 받아 Authorization 헤더를 실을 수 없다. 코어 7.2.2 는 꺼진 템플릿에 주소를 내지 않아 캔버스에 골격만
 * 보였고, 그래서 목록의 시각 편집 단추도 켜진 템플릿에만 있었다. 7.2.3 은 편집 권한이 있는 관리자의 `editor-assets` 응답에 그 템플릿만의
 * 자원 허가 쿠키를 함께 굽고 주소를 낸다.
 *
 * 항등식 방지: 켜진 템플릿을 대조군으로 두고, 두 쪽 모두 번들 주소 1건 이상·캔버스 요소 20개 초과를 단언한다. 허가 쿠키 없이 같은 번들을
 * 받으면 404 여야 한다 — 공개 경로가 열려 버린 것과 가른다.
 *
 * 쓰기 요청 0건 — 상태를 바꾸지 않는다. 꺼진 템플릿이 없는 사이트에서는 건너뛴다.
 *
 * 소유 매니페스트: tests/scenarios/template-settings.yaml (효과 매핑은 각 test 주석에 둔다).
 */
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';
import type { Page } from '@playwright/test';

/** 꺼 둔 사용자 템플릿 (사이트마다 다르다) */
const INACTIVE = process.env.G7_E2E_INACTIVE_TEMPLATE ?? 'gnuboard7-hello_user_template';
/** 켜 둔 사용자 템플릿 — 대조군 */
const ACTIVE = 'sirsoft-basic';

interface EditorOpenState {
    /** `editor-assets` 가 내준 부품 번들 주소 개수 */
    bundleAddressCount: number;
    /** 자산 오류 패널이 떴는가 */
    accessErrorPresent: boolean;
    /** 오류 패널 제목(떴을 때만) */
    accessErrorTitle: string;
    /** 캔버스 컨테이너가 실재하는가 */
    canvasPresent: boolean;
    /** 캔버스 안 요소 수 */
    canvasElements: number;
    /** 화면 목록(트리) 항목 수 — 관리자 경로가 살아 있다는 전제 확인 */
    treeItems: number;
}

/**
 * 편집기를 열고 트리에서 화면을 하나 골라 캔버스 상태를 잰다.
 *
 * @param page 측정 대상 페이지
 * @param identifier 편집 대상 템플릿 식별자
 * @returns 오류 패널·캔버스·번들 주소 개수
 */
async function openEditorAndSelectLayout(page: Page, identifier: string): Promise<EditorOpenState> {
    let bundleAddressCount = -1;
    page.on('response', async (res) => {
        if (!new RegExp(`^/api/admin/templates/${identifier}/editor-assets`).test(new URL(res.url()).pathname)) {
            return;
        }
        try {
            const body = JSON.parse(await res.text());
            bundleAddressCount = (body?.data?.js ?? []).length;
        } catch {
            /* 본문을 못 읽으면 -1 로 남겨 단언이 실패하게 둔다 */
        }
    });

    const token = issueToken('core.templates.layouts.edit');
    await authenticatePage(page, token);
    await page.goto(`/admin/layout-editor/${identifier}?route=%2F`);
    await page.waitForSelector('[data-testid^="g7le-"]', { timeout: 60_000 });
    await page.waitForSelector('text=/layouts\\/.*\\.g7\\.html/', { timeout: 60_000 });

    // 운영자 조작: 화면 목록에서 화면 하나를 고른다 — 캔버스는 고른 뒤에 그려진다.
    await page.locator('text=/\\.g7\\.html$/').first().click({ timeout: 30_000 });

    // 고정 대기로는 측정이 시점에 따라 흔들린다(실측: 같은 조합이 8초 대기에서 true ↔ false).
    // 캔버스와 오류 패널 중 **먼저 나타나는 것**을 기다려 판정 시점을 고정한다. 둘 다 안 나오면
    // 그 자체가 결함이므로 타임아웃을 삼키고 아래 단언이 실패하게 둔다.
    await Promise.race([
        page.waitForSelector('[data-testid="g7le-preview-canvas"]', { timeout: 60_000 }),
        page.waitForSelector('[data-testid="g7le-access-error"]', { timeout: 60_000 }),
    ]).catch(() => undefined);
    // 그려진 뒤의 자식 노드가 붙을 틈을 준다 — 존재 판정은 위에서 이미 고정됐다.
    await page.waitForTimeout(3_000);

    const state = await page.evaluate(() => {
        const panel = document.querySelector('[data-testid="g7le-access-error"]');
        const title = document.querySelector('[data-testid="g7le-access-error-title"]');
        return {
            accessErrorPresent: !!panel,
            accessErrorTitle: (title?.textContent ?? '').trim(),
            canvasPresent: !!document.querySelector('[data-testid="g7le-preview-canvas"]'),
            canvasElements: document.querySelectorAll('[data-testid="g7le-preview-canvas"] *').length,
            treeItems: document.querySelectorAll('[data-testid^="g7le-route-tree"]').length,
        };
    });

    return { bundleAddressCount, ...state };
}

test.describe('꺼 둔 템플릿 시각 편집', () => {
    test.describe.configure({ timeout: 180_000 });

    // @scenario case=editor_components_fallback
    // @effects inactive_template_editor_receives_bundle_grant
    test('꺼진 템플릿도 번들 주소와 허가를 받아 부품까지 그린다', async ({ page, request }) => {
        const token = issueToken('core.templates.layouts.edit');
        const probe = await request.get(`/api/admin/templates/${INACTIVE}/editor-assets`, { headers: { Authorization: `Bearer ${token}` } });
        test.skip(probe.status() === 404, `꺼진 템플릿 ${INACTIVE} 이 설치돼 있지 않다`);

        const inactive = await openEditorAndSelectLayout(page, INACTIVE);
        expect(inactive.bundleAddressCount, '번들 주소가 오지 않았다').toBeGreaterThan(0);
        expect(inactive.treeItems, '화면 목록이 비었다').toBeGreaterThan(0);
        expect(inactive.accessErrorPresent, `자산 오류 패널이 떴다: ${inactive.accessErrorTitle}`).toBe(false);
        expect(inactive.canvasElements, '캔버스에 부품이 그려지지 않았다').toBeGreaterThan(20);

        // 허가 쿠키가 없는 방문자에게는 꺼진 템플릿의 번들을 내주지 않는다
        const anonymous = await page.context().browser()!.newContext({ ignoreHTTPSErrors: true });
        const origin = new URL(page.url()).origin;
        const blocked = await anonymous.request.get(`${origin}/api/templates/assets/${INACTIVE}/js/components.iife.js`);
        expect([401, 404]).toContain(blocked.status());
        await anonymous.close();
    });

    // @scenario case=editor_components_fallback
    // @effects inactive_template_editor_receives_bundle_grant
    test('켜 둔 템플릿은 종전처럼 부품까지 그린다 — 대조군', async ({ page }) => {
        const active = await openEditorAndSelectLayout(page, ACTIVE);
        expect(active.bundleAddressCount, '켜진 템플릿에 번들 주소가 오지 않았다').toBeGreaterThan(0);
        expect(active.accessErrorPresent, `자산 오류 패널이 떴다: ${active.accessErrorTitle}`).toBe(false);
        expect(active.canvasElements, '대조군 캔버스가 비었다').toBeGreaterThan(20);
    });
});
