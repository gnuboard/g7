// e2e:allow 묶음 적재 실패·멱등은 스크립트 요청 실패와 동시 호출을 강제해야 재현되는 경로라 단위 시험(실물 ModuleAssetLoader)으로 잠근다 — 정상 적재는 tests/Playwright/specs/admin/template-settings-lazy-load.spec.ts 가 라이브로 덮는다
/**
 * 템플릿 설정 화면 부품 묶음 적재 (공개 #167)
 *
 * 설정 화면은 그 템플릿 자기 부품으로 그린다. 종전에는 서버가 내려준 `G7Config.templateSettingsAssets`
 * 목록으로 설치된 전 템플릿 묶음을 부팅 때 전부 실었고, 그 결과 다른 템플릿 `settings.css` 가 관리자
 * 화면 전체의 반응형 유틸리티를 덮었다. 이제는 **그 설정 화면에 들어갈 때 그 템플릿 것만** 싣고,
 * 주소는 엔진이 규약 경로로 직접 조립한다.
 */

import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { ModuleAssetLoader } from '../modules/ModuleAssetLoader';
import { clearAllAssetFailures, getAssetFailures } from '../assets/AssetFailureNotice';

describe('ModuleAssetLoader.loadTemplateSettingsBundle', () => {
    let loader: ModuleAssetLoader;
    let requested: string[];

    /**
     * head.appendChild 를 가로채 결과를 발화시킵니다.
     *
     * @param decide url 을 받아 결과를 돌려주는 판정 함수
     * @return void
     */
    function stub(decide: (url: string) => 'load' | 'error' = () => 'load'): void {
        vi.spyOn(document.head, 'appendChild').mockImplementation(((node: any) => {
            if (node.tagName !== 'SCRIPT' && node.tagName !== 'LINK') {
                return node;
            }

            const url = String(node.getAttribute('src') ?? node.getAttribute('href') ?? '');
            requested.push(url);
            document.body.appendChild(node);

            const outcome = decide(url);
            queueMicrotask(() => {
                if (outcome === 'error') {
                    node.onerror?.(new Event('error'));
                } else {
                    node.onload?.(new Event('load'));
                }
            });

            return node;
        }) as any);
    }

    beforeEach(() => {
        loader = new ModuleAssetLoader();
        requested = [];
        delete (window as any).G7Config;
    });

    afterEach(() => {
        vi.restoreAllMocks();
        clearAllAssetFailures();
        document.querySelectorAll('[id^="ext-bundle-js-template-settings-"], [id^="ext-bundle-css-template-settings-"]').forEach(el => el.remove());
        delete (window as any).G7Config;
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('그 템플릿 묶음 2개만 규약 경로로 조립해 싣는다', async () => {
        stub();
        (window as any).G7Config = { cache_version: 42 };

        await expect(loader.loadTemplateSettingsBundle('sirsoft-basic')).resolves.toBeUndefined();

        expect(requested).toHaveLength(2);
        expect(requested.some((url) => url === '/api/templates/assets/sirsoft-basic/settings/settings.iife.js?v=42')).toBe(true);
        expect(requested.some((url) => url === '/api/templates/assets/sirsoft-basic/settings/settings.css?v=42')).toBe(true);
        expect(document.getElementById('ext-bundle-js-template-settings-sirsoft-basic')).not.toBeNull();
        expect(document.getElementById('ext-bundle-css-template-settings-sirsoft-basic')).not.toBeNull();
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('서버가 내려준 목록을 더 보지 않는다 — 목록이 남아 있어도 그 주소를 쓰지 않는다', async () => {
        stub();
        (window as any).G7Config = {
            cache_version: 7,
            // 공개 계약 호환으로 키는 남지만 값은 빈 배열이다. 옛 값이 남은 캐시 HTML 이어도 무시한다.
            templateSettingsAssets: [
                { identifier: 'stale-template', js: '/api/templates/assets/stale-template/settings/settings.iife.js?v=1' },
            ],
        };

        await loader.loadTemplateSettingsBundle('sirsoft-basic');

        expect(requested.every((url) => !url.includes('stale-template'))).toBe(true);
        expect(requested).toHaveLength(2);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('같은 템플릿을 다시 불러도 요청을 더 내지 않는다 (멱등)', async () => {
        stub();
        (window as any).G7Config = { cache_version: 3 };

        await loader.loadTemplateSettingsBundle('sirsoft-basic');
        expect(requested).toHaveLength(2);

        await loader.loadTemplateSettingsBundle('sirsoft-basic');
        await loader.loadTemplateSettingsBundle('sirsoft-basic');

        expect(requested).toHaveLength(2);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('진행 중인 적재에 같은 식별자로 들어오면 그 약속을 공유한다', async () => {
        stub();
        (window as any).G7Config = { cache_version: 3 };

        await Promise.all([
            loader.loadTemplateSettingsBundle('sirsoft-basic'),
            loader.loadTemplateSettingsBundle('sirsoft-basic'),
            loader.loadTemplateSettingsBundle('sirsoft-basic'),
        ]);

        expect(requested).toHaveLength(2);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('다른 식별자는 따로 싣는다 — 앞 템플릿 묶음이 다음 템플릿 것을 대신하지 않는다', async () => {
        stub();
        (window as any).G7Config = { cache_version: 3 };

        await loader.loadTemplateSettingsBundle('sirsoft-basic');
        await loader.loadTemplateSettingsBundle('gnuboard7-hello_user_template');

        expect(requested).toHaveLength(4);
        expect(document.getElementById('ext-bundle-js-template-settings-gnuboard7-hello_user_template')).not.toBeNull();
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('적재가 실패해도 reject 하지 않고 자산 실패 안내로 알리며, 다시 시도로 복구한다', async () => {
        let fail = true;
        stub((url) => (fail && url.includes('/broken/') ? 'error' : 'load'));
        (window as any).G7Config = { cache_version: 3 };

        await expect(loader.loadTemplateSettingsBundle('broken')).resolves.toBeUndefined();

        // 설정 묶음은 핸들러를 등록하지 않는다 — 실패가 「확장 핸들러를 기다리지 않는다」 판정(troubleshooting-network 사례 3)을 켜면 안 된다
        expect(loader.hasFailedJsAssets()).toBe(false);

        const notice = getAssetFailures().find((failure) => failure.id === 'template-settings-broken');
        expect(notice?.label).toBe('템플릿 설정 화면');
        expect(notice?.retry).toBeTypeOf('function');

        // 「다시 시도」 는 같은 식별자를 다시 싣는다 — 실패를 멱등 집합에 기록하지 않았으므로 재요청이 나간다
        fail = false;
        requested = [];
        document.querySelectorAll('[id^="ext-bundle-js-template-settings-"], [id^="ext-bundle-css-template-settings-"]').forEach(el => el.remove());
        await notice!.retry!();

        expect(requested.some((url) => url.includes('/broken/settings/settings.iife.js'))).toBe(true);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('지금 보는 설정 화면의 주인이 아닌 CSS 는 끈다 — 나간 뒤 관리자 화면을 덮지 않게', async () => {
        stub();
        (window as any).G7Config = { cache_version: 3 };

        await loader.loadTemplateSettingsBundle('alpha');
        await loader.loadTemplateSettingsBundle('beta');

        const alphaCss = document.getElementById('ext-bundle-css-template-settings-alpha') as HTMLLinkElement;
        const betaCss = document.getElementById('ext-bundle-css-template-settings-beta') as HTMLLinkElement;
        expect(alphaCss).not.toBeNull();
        expect(betaCss).not.toBeNull();

        // alpha 설정 화면 — alpha 만 켠다
        expect(loader.applyTemplateSettingsCssScope('alpha')).toEqual({ enabled: 1, disabled: 1 });
        expect(alphaCss.disabled).toBe(false);
        expect(betaCss.disabled).toBe(true);

        // beta 설정 화면 — 바뀐다
        loader.applyTemplateSettingsCssScope('beta');
        expect(alphaCss.disabled).toBe(true);
        expect(betaCss.disabled).toBe(false);

        // 설정 화면이 아닌 곳 — 둘 다 끈다
        expect(loader.applyTemplateSettingsCssScope(null)).toEqual({ enabled: 0, disabled: 2 });
        expect(alphaCss.disabled).toBe(true);
        expect(betaCss.disabled).toBe(true);

        // 끄고 켜는 것뿐이다 — 네트워크 재요청은 없다
        const before = requested.length;
        loader.applyTemplateSettingsCssScope('alpha');
        expect(requested).toHaveLength(before);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_css_disabled_on_error_screens
    it('늦게 끝난 적재가 만든 `<link>` 는 지금 주인에 맞춰 꺼진 채 붙는다', async () => {
        // `loadBundleCss()` 는 `<link>` 를 `disabled` 없이 만든다 — 만든 시점에는 켜져 있다. 적재가
        // 끝나기 전에 화면이 바뀌면(설정 화면이 열리는 동안 다른 메뉴·오류 화면) 끄는 쪽은 이미 돌아갔고
        // 그 `<link>` 는 아무도 끄지 않는 채 다음 화면에 적용된다 — 공개 #167 의 기전이 그 틈에 남는다.
        stub();
        (window as any).G7Config = { cache_version: 3 };

        // ① 지금 보는 화면은 beta 설정 화면인데 alpha 적재가 늦게 끝난다
        loader.applyTemplateSettingsCssScope('beta');
        await loader.loadTemplateSettingsBundle('alpha');

        const alphaCss = document.getElementById('ext-bundle-css-template-settings-alpha') as HTMLLinkElement;
        expect(alphaCss).not.toBeNull();
        expect(alphaCss.disabled).toBe(true);

        // ② 지금 보는 화면이 설정 화면이 아닌 경우도 같다
        loader.applyTemplateSettingsCssScope(null);
        await loader.loadTemplateSettingsBundle('gamma');

        const gammaCss = document.getElementById('ext-bundle-css-template-settings-gamma') as HTMLLinkElement;
        expect(gammaCss).not.toBeNull();
        expect(gammaCss.disabled).toBe(true);

        // ③ 자기 화면의 적재는 그대로 켜진다
        loader.applyTemplateSettingsCssScope('delta');
        await loader.loadTemplateSettingsBundle('delta');

        const deltaCss = document.getElementById('ext-bundle-css-template-settings-delta') as HTMLLinkElement;
        expect(deltaCss.disabled).toBe(false);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_css_disabled_on_error_screens
    it('CSS 만 성공하고 JS 가 실패한 적재의 `<link>` 도 지금 주인에 맞춰 꺼진다', async () => {
        stub((url) => (url.includes('.iife.js') ? 'error' : 'load'));
        (window as any).G7Config = { cache_version: 3 };

        loader.applyTemplateSettingsCssScope(null);
        await loader.loadTemplateSettingsBundle('halffail');

        const css = document.getElementById('ext-bundle-css-template-settings-halffail') as HTMLLinkElement;
        expect(css).not.toBeNull();
        expect(css.disabled).toBe(true);
        // 실패 안내는 그대로 뜬다
        expect(getAssetFailures().length).toBeGreaterThan(0);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('실은 묶음이 없으면 끌 것도 없다', () => {
        expect(loader.applyTemplateSettingsCssScope(null)).toEqual({ enabled: 0, disabled: 0 });
        expect(loader.applyTemplateSettingsCssScope('alpha')).toEqual({ enabled: 0, disabled: 0 });
    });

    // @scenario case=settings_bundle_load
    // @effects settings_css_disabled_on_error_screens
    it('CSS 는 실렸고 JS 만 실패한 묶음도 끌 수 있다 — 모집단은 문서에서 파생한다', () => {
        // 「이미 실었다」 집합은 CSS·JS 둘 다 성공해야 채워진다. 그 집합만 보면 이 상태의 `<link>` 는
        // 문서에 있는데도 영원히 끌 수 없어, 공개 #167 의 기전이 부분 실패 경로에 그대로 남는다.
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.id = 'ext-bundle-css-template-settings-halfloaded';
        link.href = '/api/templates/assets/halfloaded/settings/settings.css';
        document.head.appendChild(link);

        expect(loader.applyTemplateSettingsCssScope(null)).toEqual({ enabled: 0, disabled: 1 });
        expect((link as HTMLLinkElement).disabled).toBe(true);

        expect(loader.applyTemplateSettingsCssScope('halfloaded')).toEqual({ enabled: 1, disabled: 0 });
        expect((link as HTMLLinkElement).disabled).toBe(false);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_css_disabled_on_error_screens
    it('주인이 바뀐 뒤 늦게 끝난 적재는 적용 범위를 되돌리지 않는다', async () => {
        stub();
        (window as any).G7Config = { cache_version: 3 };

        await loader.loadTemplateSettingsBundle('alpha');
        const alphaCss = document.getElementById('ext-bundle-css-template-settings-alpha') as HTMLLinkElement;

        loader.applyTemplateSettingsCssScope('alpha');
        expect(alphaCss.disabled).toBe(false);

        // 오류 화면으로 빠졌다 — 주인이 없어진다
        loader.applyTemplateSettingsCssScope(null);
        expect(alphaCss.disabled).toBe(true);

        // 그 뒤 늦게 끝난 적재가 자기 주인으로 되돌리려 해도 거부된다
        expect(loader.reapplyTemplateSettingsCssScope('alpha')).toEqual({ enabled: 0, disabled: 0 });
        expect(alphaCss.disabled).toBe(true);

        // 주인이 그대로일 때만 다시 켠다
        loader.applyTemplateSettingsCssScope('alpha');
        alphaCss.disabled = true;
        expect(loader.reapplyTemplateSettingsCssScope('alpha')).toEqual({ enabled: 1, disabled: 0 });
        expect(alphaCss.disabled).toBe(false);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('식별자가 비면 아무것도 싣지 않는다', async () => {
        stub();
        (window as any).G7Config = { cache_version: 3 };

        await loader.loadTemplateSettingsBundle('');

        expect(requested).toEqual([]);
    });
});
