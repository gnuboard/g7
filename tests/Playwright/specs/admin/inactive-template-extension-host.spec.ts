/**
 * E2E: 꺼 둔 템플릿의 레이아웃 확장 조각 편집에서 호스트 화면을 관리자 경로로 받는다 (공개 #167 라운드 5)
 *
 * 배경: 편집기는 꺼진 템플릿도 열 수 있어야 한다는 것이 설계다. 공개 #167 묶음 D2 뒤 편집기가 쓰는
 * 공개 경로는 꺼진 템플릿에 404 이고, 설정값·문구·명세·부품 목록·**라우트/base 레이아웃 문서**는
 * 편집 권한 가드가 걸린 관리자 경로로 폴백한다. 그런데 **확장 조각 편집 모드**가 쓰는 호스트 레이아웃
 * (`useExtensionDocument.fetchHostLayout` — `GET /api/layouts/{템플릿}/{호스트}.json?with_source_meta=1`)
 * 만 폴백이 없어 `null` 로 끝났다. 그러면 `editability` 가 `pending` 에 머물고 `document.raw` 가 `{}` 라
 * **캔버스가 오류 문구도 없이 빈 채로 멈춘다** — 운영자는 무엇이 잘못됐는지 알 수 없다.
 *
 * 조치: 형제(`useLayoutDocument`)와 같은 폴백 — 공개 응답이 404 면
 * `GET /api/admin/templates/{식별자}/editor/layout/{호스트}` 로 한 번 더 받는다. 그 경로는 같은
 * `LayoutService::getLayoutForEditor()` 산출(`__source` 메타 포함)을 내므로 병합·잠금 매트릭스가
 * 그대로 성립한다.
 *
 * **이 축이 재지 않는 것**: 캔버스의 **템플릿 부품 노드**다. 꺼진 템플릿은 부품 번들(JS) 주소를 내주지
 * 않는 것이 프로젝트 결정(묶음 D3 W16 (b)) — `<script src>` 가 Authorization 헤더를 실을 수 없다. 그래서
 * 부품 구현체가 등록되지 않아 **호스트가 도달해도 캔버스 DOM 은 0** 이다(실측 2026-12-02: 기준판·차단판
 * 모두 0). 그래서 이 축은 **「공개 404 마다 관리자 재요청이 짝지어 나갔는가」**로 판정한다 — 그것이
 * 폴백의 계약이고, 폴백을 지우면 공개 404 는 2건인데 관리자 요청은 라우트 문서 몫 1건만 남아 red 다.
 * 호스트 문서가 실제로 편집 가능한 트리로 들어가는지는 단위 시험
 * (`resources/js/core/template-engine/layout-editor/__tests__/hooks/useExtensionDocument.test.ts`)이
 * 직접 잠근다.
 *
 * 항등식 방지: ① 공개 404 마다 관리자 200 이 짝지어 나가고 오류 문구가 없다 ② **관리자 경로까지 404 로
 * 가로채면** 관리자 응답이 404 로 찍히고 오류 문구가 되돌아온다 — 폴백이 그것을 막고 있었다는 증거다.
 *
 * 쓰기 요청 0건 — 상태를 바꾸지 않는다.
 *
 * 소유 매니페스트: tests/scenarios/template-settings.yaml (효과 매핑은 각 test 주석에 둔다).
 */
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';
import type { Page } from '@playwright/test';

/** 꺼 둔 사용자 템플릿 — 이 클론의 비활성 변종(레이아웃 확장 38건 보유) */
const INACTIVE = 'heujung-apt_rebuilding';

interface HostMeasurement {
    publicStatuses: number[];
    adminStatuses: number[];
    canvasNodeCount: number;
    editorMounted: boolean;
    notFoundShown: boolean;
}

/**
 * 편집기를 열고 트리에서 레이아웃 확장 조각을 골라 호스트 문서를 받게 한다.
 *
 * @param page 측정 대상 페이지
 * @returns 공개·관리자 레이아웃 응답 코드와 캔버스 상태
 */
async function openExtensionFragment(page: Page): Promise<HostMeasurement> {
    const publicStatuses: number[] = [];
    const adminStatuses: number[] = [];
    page.on('response', (res) => {
        const p = new URL(res.url()).pathname;
        if (new RegExp(`^/api/layouts/${INACTIVE}/`).test(p)) publicStatuses.push(res.status());
        if (new RegExp(`^/api/admin/templates/${INACTIVE}/editor/layout/`).test(p)) adminStatuses.push(res.status());
    });

    const token = issueToken('core.templates.layouts.edit');
    await authenticatePage(page, token);
    await page.goto(`/admin/layout-editor/${INACTIVE}?route=%2F`);
    await page.waitForSelector('[data-testid^="g7le-"]', { timeout: 60_000 });
    await page.waitForSelector('text=/layouts\\/.*\\.g7\\.html/', { timeout: 60_000 });

    // 운영자 조작 ①: 트리에서 화면을 고른다(확장 노드는 호스트 라우트 하위에 붙는다).
    await page.locator('text=/\\.g7\\.html$/').first().click({ timeout: 30_000 });
    await page.waitForTimeout(4_000);

    // 운영자 조작 ②: 그 화면 아래의 확장 조각을 고른다 — 여기서 호스트 문서를 받는다.
    const fragment = page.locator('[data-testid^="g7le-route-tree-item"]').filter({ hasText: /조각|확장|extension/i }).first();
    const fragmentCount = await fragment.count();

    if (fragmentCount > 0) {
        await fragment.click({ timeout: 30_000 });
    } else {
        // 트리 항목 testid 가 없는 판에서는 「확장」 문구를 가진 트리 버튼을 직접 고른다.
        await page.getByRole('button', { name: /조각|확장/ }).first().click({ timeout: 30_000 });
    }

    await page.waitForTimeout(6_000);

    const state = await page.evaluate(() => ({
        canvasNodeCount: document.querySelectorAll('[data-testid="g7le-preview-canvas"] *').length,
        editorMounted: !!document.querySelector('[data-testid^="g7le-"]'),
        notFoundShown: document.body.innerText.includes('레이아웃을 찾을 수 없습니다'),
    }));

    return { publicStatuses, adminStatuses, ...state };
}

test.describe('꺼진 템플릿 확장 조각 편집의 호스트 문서 폴백 (공개 #167)', () => {
    test.describe.configure({ timeout: 180_000 });

    // @scenario case=editor_components_fallback
    // @effects editor_extension_host_served_for_inactive_template
    test('공개 호스트 경로가 404 여도 관리자 경로로 호스트 문서를 받는다', async ({ page }) => {
        const r = await openExtensionFragment(page);
        console.log('[확장 호스트 폴백/기준판]', JSON.stringify(r));

        expect(r.editorMounted, '편집기가 뜨지 않았다').toBe(true);
        expect(r.publicStatuses, `공개 레이아웃 응답: ${r.publicStatuses.join(',')}`).toContain(404);
        expect(r.adminStatuses, `관리자 레이아웃 응답: ${r.adminStatuses.join(',')}`).toContain(200);
        expect(r.notFoundShown, '캔버스가 「레이아웃을 찾을 수 없습니다」로 끝났다').toBe(false);
        // 공개 404(라우트 문서 + 확장 호스트) 마다 관리자 재요청이 짝지어 나갔다 — 확장 호스트 폴백이
        // 없으면 관리자 요청이 라우트 문서 몫 1건으로 줄어 red 가 된다.
        expect(
            r.adminStatuses.filter((s) => s === 200).length,
            `공개 404 ${r.publicStatuses.filter((s) => s === 404).length}건 ↔ 관리자 200 ${r.adminStatuses.filter((s) => s === 200).length}건`,
        ).toBeGreaterThanOrEqual(r.publicStatuses.filter((s) => s === 404).length);
    });

    // @scenario case=editor_components_fallback
    // @effects editor_extension_host_served_for_inactive_template
    test('관리자 경로까지 404 면 캔버스가 다시 빈다 — 폴백이 막고 있었다는 증거', async ({ page }) => {
        await page.route(new RegExp(`/api/admin/templates/${INACTIVE}/editor/layout/`), (route) =>
            route.fulfill({ status: 404, contentType: 'application/json', body: '{"success":false}' }),
        );

        const r = await openExtensionFragment(page);
        console.log('[확장 호스트 폴백/폴백 차단]', JSON.stringify(r));

        expect(r.editorMounted, '편집기가 뜨지 않았다').toBe(true);
        expect(r.publicStatuses).toContain(404);
        expect(r.adminStatuses, `관리자 응답: ${r.adminStatuses.join(',')}`).toContain(404);
        expect(r.notFoundShown, '관리자 경로까지 막았는데도 오류 문구가 없다 — 이 축이 항등식이다').toBe(true);
    });
});
