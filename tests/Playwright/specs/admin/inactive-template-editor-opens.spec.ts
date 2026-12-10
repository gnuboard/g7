/**
 * E2E: 꺼 둔 템플릿의 레이아웃 편집기가 실제로 열린다 (공개 #167 라운드 8)
 *
 * 배경: 꺼진 템플릿도 편집기로 열 수 있어야 한다는 것이 설계이고, 공개 #167 묶음 D2 뒤 편집기가
 * 쓰는 공개 경로 11종은 전부 편집 권한 가드가 걸린 관리자 경로로 폴백한다. 그런데 **부품 번들
 * (IIFE)** 만은 폴백이 구조적으로 불가다 — `<script src>` 가 Authorization 헤더를 실을 수 없어
 * 꺼진 템플릿에는 주소를 아예 내지 않는 것이 프로젝트 결정이다(묶음 D3 W16 (b)).
 *
 * 그 결과 편집기 자산 부트스트랩이 `ComponentRegistry.loadComponents()` 를 부를 때 전역 변수가
 * **설계상 없는데**, 그 메서드가 부재를 무조건 `BUNDLE_NOT_LOADED` 로 던져 캔버스 대신
 * 「네트워크 연결을 확인해 주세요 / 서버에 연결할 수 없습니다」 오류 패널이 떴다 — 원인과 무관한
 * 문구이고, 폴백 11종이 **그 화면에 도달하지 못했다**(실측 2026-12-03: 꺼진 템플릿 캔버스 부재 +
 * `g7le-access-error` 실재 · 화면 목록은 149항목으로 정상 ↔ 켜진 템플릿 캔버스 835요소).
 *
 * 조치: 호출자가 「서버가 주소를 내지 않았다」를 확인했을 때만 `allowMissingBundle` 을 켜고,
 * 그 경우 매니페스트만으로 로드를 끝낸다. 주소가 왔는데 주입이 실패한 경우에는 종전대로 던진다.
 *
 * **이 축이 재지 않는 것**: 캔버스의 **템플릿 부품 노드**다. 위 결정 때문에 부품 구현체는 등록되지
 * 않으므로 꺼진 템플릿 캔버스에는 골격만 그려진다(「부품의 실제 모양은 켠 뒤에 보인다」가 계약).
 * 그래서 이 축은 **「오류 패널이 없고 캔버스 컨테이너가 실재한다」**로 판정한다.
 *
 * 항등식 방지: ① 꺼진 템플릿에서 `editor-assets` 의 `js` 가 **빈 목록**임을 먼저 단언한다 — 그
 * 전제가 깨지면(주소가 오면) 이 축은 다른 것을 재고 있다 ② 켜진 템플릿을 대조군으로 두어 캔버스
 * 요소 수가 꺼진 쪽보다 많음을 단언한다 — 둘 다 0 이면 측정이 성립하지 않는다.
 *
 * 쓰기 요청 0건 — 상태를 바꾸지 않는다.
 *
 * 소유 매니페스트: tests/scenarios/template-settings.yaml (효과 매핑은 각 test 주석에 둔다).
 */
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';
import type { Page } from '@playwright/test';

/** 꺼 둔 사용자 템플릿 — 이 클론의 비활성 변종 */
const INACTIVE = 'heujung-apt_rebuilding';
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

test.describe('꺼 둔 템플릿 편집기가 열린다 (공개 #167)', () => {
    test.describe.configure({ timeout: 180_000 });

    // @scenario case=editor_components_fallback
    // @effects editor_opens_for_template_without_component_bundle
    test('부품 번들 주소가 없어도 오류 패널 대신 캔버스가 그려진다', async ({ page }) => {
        const inactive = await openEditorAndSelectLayout(page, INACTIVE);
        console.log('[꺼진 템플릿 편집기]', JSON.stringify(inactive));

        // 전제 — 서버가 번들 주소를 내지 않는 그 조합을 재고 있다.
        expect(
            inactive.bundleAddressCount,
            `editor-assets 의 js 목록이 비어 있지 않다(${inactive.bundleAddressCount}) — 이 축의 전제가 깨졌다`,
        ).toBe(0);
        // 관리자 경로가 살아 있어 화면 목록은 찬다.
        expect(inactive.treeItems, '화면 목록이 비었다 — 자산 축이 아닌 다른 것이 막고 있다').toBeGreaterThan(0);

        expect(
            inactive.accessErrorPresent,
            `자산 오류 패널이 떴다: ${inactive.accessErrorTitle}`,
        ).toBe(false);
        expect(inactive.canvasPresent, '캔버스가 그려지지 않았다').toBe(true);
    });

    // @scenario case=editor_components_fallback
    // @effects editor_opens_for_template_without_component_bundle
    test('켜 둔 템플릿은 번들 주소를 받아 부품까지 그린다 — 대조군', async ({ page }) => {
        const active = await openEditorAndSelectLayout(page, ACTIVE);
        console.log('[켜진 템플릿 편집기]', JSON.stringify(active));

        expect(active.bundleAddressCount, '켜진 템플릿에 번들 주소가 오지 않았다').toBeGreaterThan(0);
        expect(active.accessErrorPresent, `자산 오류 패널이 떴다: ${active.accessErrorTitle}`).toBe(false);
        expect(active.canvasPresent).toBe(true);
        // 항등식 방지 — 꺼진 쪽은 골격만이라 요소 수가 적어야 한다.
        expect(active.canvasElements, '대조군 캔버스가 비었다 — 측정이 성립하지 않는다').toBeGreaterThan(20);
    });
});
