/**
 * ComponentRegistry — 부품 번들이 **없는 것이 정상**인 호출자 가드 (공개 #167)
 *
 * 회귀 원인: 꺼 둔 템플릿은 공개 자산 라우트가 그 템플릿 설치본의 부품 번들(dist/js/components.iife.js)을 반드시 404 로
 * 막고(규약 2파일만 서빙) 서버도 그 주소를 아예 내지 않는다 — `<script src>` 가 Authorization
 * 헤더를 실을 수 없어 관리자 인증 경로로 옮길 수도 없기 때문이다(묶음 D3 W16 (b) 결정).
 * 그런데 `loadComponents()` 가 전역 변수 부재를 **무조건** `BUNDLE_NOT_LOADED` 로 던져,
 * 레이아웃 편집기가 그 템플릿을 열면 캔버스 대신 「네트워크 연결을 확인해 주세요」 오류 패널로
 * 끝났다(실측 2026-12-03: 꺼진 템플릿 캔버스 부재 + `g7le-access-error` 실재 · 화면 목록은
 * 149항목으로 정상 ↔ 켜진 템플릿 캔버스 835요소).
 *
 * 이 파일이 재는 것은 **두 방향**이다 — 플래그를 켠 호출자는 매니페스트만으로 끝나고,
 * 켜지 않은 호출자(일반 부팅)는 종전대로 던진다. 뒤쪽이 없으면 「받아야 하는데 실패」가
 * 조용히 빈 화면이 된다.
 *
 * 효과 요약(마커 아님 — 평문): 번들 없는 템플릿도 편집기가 열린다. 마킹은 각 it 위에 있다.
 */

import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { ComponentRegistry } from '../ComponentRegistry';

/** components.json 정상 응답 — 꺼 둔 템플릿도 관리자 경로로는 이 정의가 온다. */
function manifestOk(templateId: string): Response {
    return {
        ok: true,
        status: 200,
        json: async () => ({
            version: '1.0.0',
            templateId,
            components: { basic: [], composite: [], layout: [] },
        }),
    } as unknown as Response;
}

const INACTIVE = 'heujung-apt_rebuilding';
/** `heujung-apt_rebuilding` → `HeujungAptRebuilding` (ComponentRegistry 의 이름 규칙) */
const INACTIVE_GLOBAL = 'HeujungAptRebuilding';

describe('[case:network-editor-missing-bundle-looks-like-network-error] ComponentRegistry — 부품 번들 부재 허용 (공개 #167)', () => {
    beforeEach(() => {
        ComponentRegistry.resetInstance();
        (ComponentRegistry as any).manifestCache = new Map();
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(manifestOk(INACTIVE)));
        // 꺼 둔 템플릿의 IIFE 는 주입되지 않는다 — 전역 변수가 없는 상태를 재현한다.
        delete (window as any)[INACTIVE_GLOBAL];
    });

    afterEach(() => {
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
        delete (window as any)[INACTIVE_GLOBAL];
    });

    /**
     * @effects editor_opens_for_template_without_component_bundle
     */
    it('allowMissingBundle 이면 전역 변수가 없어도 매니페스트만으로 로드를 끝낸다', async () => {
        const registry = ComponentRegistry.createIsolatedInstance();

        await expect(
            registry.loadComponents(INACTIVE, 'user', 0, {
                adminFallback: true,
                allowMissingBundle: true,
            }),
        ).resolves.toBeUndefined();

        // 편집기가 캔버스를 그릴 수 있는 상태 — 오류가 아니라 'loaded' 다.
        expect(registry.getLoadingState()).toBe('loaded');
        expect(registry.getTemplateId()).toBe(INACTIVE);
        // 그 템플릿 부품은 비어 있다(의도) — 「부품의 실제 모양은 켠 뒤에 보인다」.
        expect(registry.getComponentMap()).toEqual({});
    });

    /**
     * @effects editor_opens_for_template_without_component_bundle
     */
    it('allowMissingBundle 이 없으면 종전대로 던진다 — 「받아야 하는데 실패」를 삼키지 않는다', async () => {
        const registry = ComponentRegistry.createIsolatedInstance();

        await expect(
            registry.loadComponents(INACTIVE, 'user', 0, { adminFallback: true }),
        ).rejects.toThrow(/Failed to load components/);

        expect(registry.getLoadingState()).toBe('error');
    });

    /**
     * @effects editor_opens_for_template_without_component_bundle
     */
    it('allowMissingBundle 이어도 전역 변수가 있으면 그 번들로 등록한다 — 건너뛰기가 아니다', async () => {
        (window as any)[INACTIVE_GLOBAL] = {};
        const registry = ComponentRegistry.createIsolatedInstance();

        await registry.loadComponents(INACTIVE, 'user', 0, {
            adminFallback: true,
            allowMissingBundle: true,
        });

        expect(registry.getLoadingState()).toBe('loaded');
        // 전역이 있을 때는 매니페스트 기반 등록 경로를 실제로 탔다 — 같은 판정을 쓰는지 확인.
        expect((registry as any).isComponentBundleGlobalPresent()).toBe(true);
    });
});
