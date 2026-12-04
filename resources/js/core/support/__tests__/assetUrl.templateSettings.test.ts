// e2e:allow 순수 URL 문자열 생성 유닛 — 라이브 적재는 tests/Playwright/specs/admin/template-settings-lazy-load.spec.ts 가 덮는다
/**
 * templateSettingsAssetUrls() — 설정 화면 묶음 주소 조립 (공개 #167)
 *
 * 종전에는 서버가 `G7Config.templateSettingsAssets` 로 설치된 전 템플릿 주소를 내려 관리자 화면 전체에
 * 미리 실었다. 이제 엔진이 설정 화면 진입 시 그 템플릿 주소만 규약 경로로 조립한다.
 *
 * 서버측 `App\Support\AssetUrl::templateAsset()` 과 **같은 규칙·같은 우선순위**여야 한다 —
 * 정적 게시본이 있으면 그 경로, 없으면 API 경로. 한쪽만 바뀌면 그 자산만 404 가 된다.
 *
 */

import { describe, it, expect, beforeEach, afterEach } from 'vitest';
import { MODE_EXTENSIONLESS, templateSettingsAssetUrls } from '../assetUrl';

/** 규약 경로 — 코어 상수 `TemplateSettingsSchema::SETTINGS_ASSETS` 와 같아야 한다 */
const CONTRACT = {
    js: 'settings/settings.iife.js',
    css: 'settings/settings.css',
};

/**
 * G7Config 를 초기화합니다.
 *
 * @param extra 덮어쓸 설정 키
 * @return void
 */
function setConfig(extra: Record<string, unknown> = {}): void {
    delete (globalThis as any).__g7AssetUrlMode;
    (globalThis as any).G7Config = { cache_version: 7, ...extra };
}

describe('templateSettingsAssetUrls', () => {
    beforeEach(() => setConfig());

    afterEach(() => {
        delete (globalThis as any).G7Config;
        delete (globalThis as any).__g7AssetUrlMode;
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('규약 경로 두 파일을 쓴다 — 코어 상수와 같은 문자열', () => {
        const urls = templateSettingsAssetUrls('sirsoft-basic');

        expect(urls.js).toContain(CONTRACT.js);
        expect(urls.css).toContain(CONTRACT.css);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('루트 설치 — 접두사 없는 API 경로 + cache_version', () => {
        const urls = templateSettingsAssetUrls('sirsoft-basic');

        expect(urls.js).toBe('/api/templates/assets/sirsoft-basic/settings/settings.iife.js?v=7');
        expect(urls.css).toBe('/api/templates/assets/sirsoft-basic/settings/settings.css?v=7');
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('하위 폴더 설치 — 마운트 접두사를 붙인다', () => {
        setConfig({ basePath: '/g7' });

        const urls = templateSettingsAssetUrls('sirsoft-basic');

        expect(urls.js).toBe('/g7/api/templates/assets/sirsoft-basic/settings/settings.iife.js?v=7');
        expect(urls.css).toBe('/g7/api/templates/assets/sirsoft-basic/settings/settings.css?v=7');
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('정적 게시(bake) 모드 — 게시 트리 경로를 쓰고 `?v` 는 붙이지 않는다', () => {
        setConfig({ staticBase: '/build/ext/1234' });

        const urls = templateSettingsAssetUrls('sirsoft-basic');

        expect(urls.js).toBe('/build/ext/1234/templates/sirsoft-basic/assets/settings/settings.iife.js');
        expect(urls.css).toBe('/build/ext/1234/templates/sirsoft-basic/assets/settings/settings.css');
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('정적 게시 + 하위 폴더 — 게시 트리도 사이트 안을 가리킨다', () => {
        setConfig({ basePath: '/g7', staticBase: '/build/ext/1234' });

        const urls = templateSettingsAssetUrls('sirsoft-basic');

        expect(urls.js).toBe('/g7/build/ext/1234/templates/sirsoft-basic/assets/settings/settings.iife.js');
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('확장자 없는 모드 — 경로를 `?file=` 쿼리로 옮긴다', () => {
        setConfig({ assetUrlMode: MODE_EXTENSIONLESS });

        const urls = templateSettingsAssetUrls('sirsoft-basic');

        expect(urls.js).toBe('/api/templates/assets/sirsoft-basic?file=settings%2Fsettings.iife.js&v=7');
        expect(urls.css).toBe('/api/templates/assets/sirsoft-basic?file=settings%2Fsettings.css&v=7');
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('버전을 명시하면 그 값을 쓰고, cache_version 이 없으면 `?v` 를 붙이지 않는다', () => {
        expect(templateSettingsAssetUrls('sirsoft-basic', 99).js).toContain('?v=99');

        setConfig({ cache_version: undefined });
        expect(templateSettingsAssetUrls('sirsoft-basic').js)
            .toBe('/api/templates/assets/sirsoft-basic/settings/settings.iife.js');
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('식별자는 서버와 같은 인코더를 지난다', () => {
        const urls = templateSettingsAssetUrls("tpl's(x)");

        // rawurlencode 규칙 — `'` `(` `)` 까지 인코딩한다(encodeURIComponent 와 다르다)
        expect(urls.js).toContain('tpl%27s%28x%29');
    });
});
