/**
 * E2E: 공개 부품 목록이 404 여도 편집기 팔레트는 관리자 경로로 채워진다 (공개 #167 라운드 3)
 *
 * 배경: 편집기는 꺼진 템플릿도 열 수 있어야 한다는 것이 설계다(`serveRoutes`·`serveEditorSpec` 의
 * 「활성/비활성 무관」 주석). 공개 #167 묶음 D2 뒤 편집기가 쓰는 공개 경로는 꺼진 템플릿에 404 이고,
 * 설정값·문구·명세·등재 부품은 편집 권한 가드된 관리자 경로로 폴백한다. 그런데 **팔레트가 쓰는 부품
 * 매니페스트**만 공개 경로를 직접 부르고 폴백이 없었다(`LayoutEditorChrome.tsx` 의 `components.json`
 * fetch — `if (!response.ok) return;`). 그러면 `templateManifest` 가 null 이 되고
 * `mergeExtensionManifestEntries(null, …)` 이 null 을 그대로 돌려줘 팔레트가 부품 0개로 조용히 빈다.
 *
 * **측정 방법**: 이 spec 을 쓴 시점(2026-12-02 라운드 3)에는 꺼 둔 템플릿으로 직접 재면 그 404 에
 * 도달하기 전에 레이아웃 문서 경로(`GET /api/layouts/{템플릿}/{이름}.json`)의 404 가 가로막아 캔버스가
 * 「레이아웃을 찾을 수 없습니다」로 끝나고 팔레트 자체가 열리지 않았다. **그 차단은 라운드 4 에서
 * 닫혔다**(아래 「레이아웃 문서 폴백」 describe — 관리자 경로 폴백). 다만 이 축은 그대로 **켜진
 * 템플릿에서 공개 부품 목록 응답만 404 로 바꿔** 잰다 — 꺼 둔 템플릿은 부품 번들(JS)을 받지 못해
 * (묶음 D3 W16 (b)) 팔레트 항목 수가 0 과 구별되지 않으므로, 폴백 효과를 가리지 않는 켜진 템플릿에서
 * 그 응답만 바꾸는 쪽이 red 검산이 성립한다 — 폴백이 있으면 팔레트가 차고, 지우면 0 이 된다.
 *
 * 항등식 방지: 같은 spec 안에서 ① 가로채지 않은 기준판(공개 200) ② 가로챈 판(공개 404 → 관리자 폴백)
 * 을 각각 재고, ②에서 관리자 경로 요청이 실제로 200 으로 나갔음을 네트워크로 확인한다.
 *
 * 쓰기 요청 0건 — 상태를 바꾸지 않는다.
 *
 * 소유 매니페스트: tests/scenarios/template-settings.yaml (효과 매핑은 각 test 주석에 둔다).
 */
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';
import type { Page } from '@playwright/test';

/** 켜진 번들 사용자 템플릿 — 편집기가 정상 동작하는 기준판 */
const TEMPLATE = 'sirsoft-basic';

interface PaletteMeasurement {
    paletteItemCount: number;
    paletteGroupCount: number;
    paletteEmptyShown: boolean;
    editorMounted: boolean;
}

/**
 * 팔레트 상태를 센다.
 *
 * @param page 측정 대상 페이지
 * @return 부품·분류 개수와 안내 문구 유무
 */
async function measurePalette(page: Page): Promise<PaletteMeasurement> {
    return page.evaluate(() => ({
        paletteItemCount: document.querySelectorAll('[data-testid^="g7le-palette-item"]').length,
        paletteGroupCount: document.querySelectorAll('[data-testid^="g7le-palette-group-"]').length,
        paletteEmptyShown: !!document.querySelector('[data-testid="g7le-palette-empty"]'),
        editorMounted: !!document.querySelector('[data-testid^="g7le-"]'),
    }));
}

/**
 * 편집기를 열고 운영자 조작대로 팔레트를 연다 — 진입 → 라우트 선택 → 「요소 추가」.
 *
 * @param page 측정 대상 페이지
 * @return 공개 부품 목록 요청과 관리자 폴백 요청의 상태 코드
 */
async function openPalette(page: Page): Promise<{ publicStatuses: number[]; adminStatuses: number[] }> {
    const publicStatuses: number[] = [];
    const adminStatuses: number[] = [];
    page.on('response', (res) => {
        const p = new URL(res.url()).pathname;
        if (new RegExp(`^/api/templates/${TEMPLATE}/components(\\.json)?$`).test(p)) publicStatuses.push(res.status());
        if (new RegExp(`^/api/admin/templates/${TEMPLATE}/editor/components(\\.json)?$`).test(p)) adminStatuses.push(res.status());
    });

    const token = issueToken('core.templates.layouts.edit');
    await authenticatePage(page, token);
    await page.goto(`/admin/layout-editor/${TEMPLATE}?route=%2F`);
    await page.waitForSelector('[data-testid^="g7le-"]', { timeout: 30_000 });
    await page.waitForSelector('text=/layouts\\/.*\\.g7\\.html/', { timeout: 30_000 });
    // 운영자 조작 ①: 트리에서 편집할 라우트를 고른다.
    await page.locator('text=/^layouts\\/home\\.g7\\.html$/').first().click({ timeout: 20_000 });
    await page.waitForTimeout(4_000);
    // 운영자 조작 ②: 도구줄 「요소 추가」를 눌러 부품 목록을 연다.
    await page.getByTestId('g7le-toolbar-add-element').click({ timeout: 20_000 });
    await page.waitForTimeout(2_500);
    return { publicStatuses, adminStatuses };
}

test.describe('편집기 팔레트의 관리자 경로 폴백 (공개 #167)', () => {
    // 편집기 진입 → 라우트 선택 → 팔레트 열기까지 세 단계라 기본 30초로는 모자란다.
    test.describe.configure({ timeout: 180_000 });

    // 폴백 효과의 대조군 — 공개 경로가 200 이면 관리자 경로를 부르지 않고도 팔레트가 찬다.
    // @scenario case=editor_components_fallback
    // @effects editor_components_fallback_when_public_404
    test('기준판 — 공개 부품 목록이 200 이면 팔레트가 찬다', async ({ page }) => {
        const net = await openPalette(page);
        const m = await measurePalette(page);
        console.log('[기준판]', JSON.stringify({ ...net, ...m }));
        expect(m.editorMounted).toBe(true);
        expect(net.publicStatuses).toContain(200);
        expect(m.paletteItemCount).toBeGreaterThan(0);
    });

    // @scenario case=editor_components_fallback
    // @effects editor_components_fallback_when_public_404
    test('공개 부품 목록이 404 여도 관리자 경로로 팔레트가 찬다', async ({ page }) => {
        // 꺼진 템플릿이 받는 응답과 같은 모양을 켜진 템플릿에서 만든다.
        await page.route(new RegExp(`/api/templates/${TEMPLATE}/components(\\.json)?(\\?|$)`), (route) =>
            route.fulfill({ status: 404, contentType: 'application/json', body: '{"success":false}' }),
        );

        const net = await openPalette(page);
        const m = await measurePalette(page);
        console.log('[가로챈 판]', JSON.stringify({ ...net, ...m }));
        expect(m.editorMounted).toBe(true);
        // 공개 경로가 실제로 404 였고 관리자 경로가 대신 200 을 줬다 — 항등식 방지.
        expect(net.publicStatuses).toContain(404);
        expect(net.adminStatuses).toContain(200);
        // 폴백을 지우면 0 이 되어 red 다(고치기 전 실측: 꺼 둔 템플릿 0개 ↔ 켜진 템플릿 153개).
        expect(m.paletteItemCount).toBeGreaterThan(0);
    });
});

/**
 * 꺼 둔 템플릿의 레이아웃 문서를 관리자 경로로 받는다 (공개 #167 라운드 4).
 *
 * 배경: 위 팔레트 폴백을 넣은 뒤에도 꺼 둔 템플릿으로 직접 재면 **선재 차단**이 가로막았다 —
 * 레이아웃 문서 공개 경로(`GET /api/layouts/{템플릿}/{이름}.json`)가 꺼진 템플릿에 404 라
 * 캔버스가 「레이아웃을 찾을 수 없습니다」로 끝났다. 관리자 `LayoutController::show` 는 출처
 * 메타(`__source`)가 없는 `LayoutResource` 를 내 그 라우트로 대신할 수 없다 — 메타가 없으면 주입
 * 조각이 「잠금 없음」으로 판정돼 드래그·속성 편집이 열린다. 그래서
 * `LayoutService::getLayoutForEditor()`(활성 게이트만 없는 같은 본문)와 편집 권한 가드가 걸린
 * `GET /api/admin/templates/{식별자}/editor/layout/{이름}` 를 두고 `useLayoutDocument` 가 폴백한다.
 *
 * **이 축이 재지 않는 것**: 캔버스에 그려지는 **템플릿 부품 노드 수**다. 꺼진 템플릿은 부품 번들(JS)
 * 주소를 아예 내주지 않는 것이 프로젝트 결정(묶음 D3 W16 (b))이고 — `<script src>` 는 Authorization 헤더를
 * 실을 수 없어 관리자 경로로 옮길 수 없다 — 그래서 부품이 등록되지 않아 캔버스 노드는 0 이다
 * (실측 2026-12-02: 꺼진 `heujung-apt_rebuilding` 0 ↔ 켜진 `sirsoft-basic` 152). 그 제약은 별개 축이다.
 * 이 축은 「레이아웃 문서가 편집기에 도달하는가」만 묻는다.
 *
 * 항등식 방지: ① 공개 404 → 관리자 200 이고 오류 문구가 없다 ② **관리자 경로까지 404 로 가로채면**
 * 그 문구가 되돌아온다 — 폴백이 그것을 막고 있었다는 증거다.
 *
 * 쓰기 요청 0건 — 상태를 바꾸지 않는다.
 */
test.describe('꺼진 템플릿 편집기의 레이아웃 문서 폴백 (공개 #167)', () => {
    test.describe.configure({ timeout: 180_000 });

    /** 꺼 둔 사용자 템플릿 — 이 클론의 비활성 변종 */
    const INACTIVE = 'heujung-apt_rebuilding';

    /**
     * 편집기를 열고 트리에서 화면을 골라 레이아웃 문서를 받게 한다.
     *
     * @param page 측정 대상 페이지
     * @returns 공개·관리자 레이아웃 응답 코드와 화면 상태
     */
    async function openLayout(page: import('@playwright/test').Page) {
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
        await page.waitForSelector('text=/layouts\/.*\.g7\.html/', { timeout: 60_000 });

        // 운영자 조작: 트리에서 화면을 고른다 — 여기서 레이아웃 문서를 받는다
        await page.locator('text=/\.g7\.html$/').first().click({ timeout: 30_000 });
        await page.waitForTimeout(6_000);

        const state = await page.evaluate(() => ({
            notFoundShown: document.body.innerText.includes('레이아웃을 찾을 수 없습니다'),
            editorMounted: !!document.querySelector('[data-testid^="g7le-"]'),
        }));

        return { publicStatuses, adminStatuses, ...state };
    }

    // @scenario case=editor_components_fallback
    // @effects editor_layout_served_for_inactive_template
    test('공개 레이아웃 경로가 404 여도 관리자 경로로 문서를 받는다', async ({ page }) => {
        const r = await openLayout(page);
        console.log('[레이아웃 폴백/기준판]', JSON.stringify(r));

        expect(r.editorMounted, '편집기가 뜨지 않았다').toBe(true);
        expect(r.publicStatuses, `공개 레이아웃 응답: ${r.publicStatuses.join(',')}`).toContain(404);
        expect(r.adminStatuses, `관리자 레이아웃 응답: ${r.adminStatuses.join(',')}`).toContain(200);
        expect(r.notFoundShown, '캔버스가 「레이아웃을 찾을 수 없습니다」로 끝났다').toBe(false);
    });

    // @scenario case=editor_components_fallback
    // @effects editor_layout_served_for_inactive_template
    test('관리자 경로까지 404 면 그 오류 문구가 되돌아온다 — 폴백이 막고 있었다는 증거', async ({ page }) => {
        await page.route(new RegExp(`/api/admin/templates/${INACTIVE}/editor/layout/`), (route) =>
            route.fulfill({ status: 404, contentType: 'application/json', body: '{"success":false}' }),
        );

        const r = await openLayout(page);
        console.log('[레이아웃 폴백/폴백 차단]', JSON.stringify(r));

        expect(r.editorMounted, '편집기가 뜨지 않았다').toBe(true);
        expect(r.publicStatuses).toContain(404);
        expect(r.adminStatuses, `관리자 응답: ${r.adminStatuses.join(',')}`).toContain(404);
        expect(r.notFoundShown, '관리자 경로까지 막았는데도 오류 문구가 없다 — 이 축이 항등식이다').toBe(true);
    });
});
