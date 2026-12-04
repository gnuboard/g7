// e2e:allow 공개 404 → 관리자 폴백은 응답 코드를 조작해야 재현되는 경로라 단위로 잠근다 — 라이브 편집기 진입은 브라우저 실측(§9 T9·T10)이 덮는다
/**
 * fetchEditorTemplateConfig() — 편집 대상 템플릿의 `template.json` 조회 (공개 #167 묶음 D2 잔여)
 *
 * 편집기는 꺼진 템플릿도 열 수 있어야 한다. 그런데 공개 `GET /api/templates/{id}/config.json` 은 꺼진
 * 템플릿에 404 라, 그 값을 읽는 세 자리가 **아무 안내 없이 조용히 비었다** — 페이지 설정 창의 〔템플릿〕
 * 출처 오류 코드 목록, 제작자가 선언한 `scroll_restoration` 초깃값, 인라인 편집 뒤 문구 재적재에 쓰는
 * 최신 `cache_version`. 이제 공개 경로가 못 내주면 편집 권한 가드된 관리자 경로로 폴백한다.
 *
 * 네 호출처가 각자 폴백을 갖지 않도록 이 함수 한 자리에 모았으므로, 이 시험이 그 모집단 전량을 잠근다.
 */

import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';

const { apiClient } = vi.hoisted(() => ({
    apiClient: { get: vi.fn() },
}));

vi.mock('../../api/ApiClient', () => ({
    getApiClient: () => apiClient,
}));

import { fetchEditorTemplateConfig, adminEditorAssetUrl } from '../adminEditorAsset';

/**
 * `fetch` 를 주어진 응답으로 대체합니다.
 *
 * @param ok 공개 응답의 성공 여부
 * @param body 공개 응답 본문
 * @returns 호출 기록용 mock
 */
function stubFetch(ok: boolean, body: unknown = null) {
    const spy = vi.fn().mockResolvedValue({
        ok,
        json: () => Promise.resolve(body),
    });
    (globalThis as any).fetch = spy;

    return spy;
}

describe('fetchEditorTemplateConfig', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        (globalThis as any).G7Config = { cache_version: 7 };
    });

    afterEach(() => {
        delete (globalThis as any).G7Config;
        delete (globalThis as any).fetch;
    });

    // @scenario case=settings_bundle_load
    // @effects editor_config_served_for_inactive_template
    it('켜진 템플릿은 공개 경로로 받고 관리자 경로를 부르지 않는다', async () => {
        const spy = stubFetch(true, { data: { cache_version: 42, errorHandling: { 404: {} } } });

        const config = await fetchEditorTemplateConfig('qa167-on');

        expect(config?.cache_version).toBe(42);
        expect(spy).toHaveBeenCalledTimes(1);
        expect(String(spy.mock.calls[0][0])).toContain('/api/templates/qa167-on/config');
        expect(apiClient.get).not.toHaveBeenCalled();
    });

    // @scenario case=settings_bundle_load
    // @effects editor_config_served_for_inactive_template
    it('꺼진 템플릿(공개 404)은 관리자 인증 경로로 폴백해 같은 값을 받는다', async () => {
        const spy = stubFetch(false);
        apiClient.get.mockResolvedValue({
            data: { cache_version: 9, errorHandling: { 403: {} }, scroll_restoration: { mode: 'top' } },
        });

        const config = await fetchEditorTemplateConfig('qa167-off');

        expect(spy).toHaveBeenCalledTimes(1);
        expect(apiClient.get).toHaveBeenCalledTimes(1);
        expect(String(apiClient.get.mock.calls[0][0])).toContain('/api/admin/templates/qa167-off/editor/config');
        expect(config?.cache_version).toBe(9);
        expect(config?.errorHandling).toEqual({ 403: {} });
        expect(config?.scroll_restoration).toEqual({ mode: 'top' });
    });

    // @scenario case=settings_bundle_load
    // @effects editor_config_served_for_inactive_template
    it('공개 응답이 봉투 없이 본문을 바로 내도 읽는다', async () => {
        stubFetch(true, { cache_version: 5 });

        expect((await fetchEditorTemplateConfig('qa167-on'))?.cache_version).toBe(5);
        expect(apiClient.get).not.toHaveBeenCalled();
    });

    // @scenario case=settings_bundle_load
    // @effects editor_config_served_for_inactive_template
    it('공개 경로가 던져도 관리자 경로로 폴백한다 — 네트워크 오류가 폴백을 막지 않는다', async () => {
        (globalThis as any).fetch = vi.fn().mockRejectedValue(new Error('network'));
        apiClient.get.mockResolvedValue({ data: { cache_version: 3 } });

        expect((await fetchEditorTemplateConfig('qa167-off'))?.cache_version).toBe(3);
        expect(apiClient.get).toHaveBeenCalledTimes(1);
    });

    // @scenario case=settings_bundle_load
    // @effects editor_config_served_for_inactive_template
    it('양쪽 다 실패하면 null — throw 하지 않는다(조용한 degrade 를 시끄러운 실패로 바꾸지 않는다)', async () => {
        stubFetch(false);
        apiClient.get.mockRejectedValue(new Error('403'));

        await expect(fetchEditorTemplateConfig('qa167-off')).resolves.toBeNull();
    });

    // @scenario case=settings_bundle_load
    // @effects editor_config_served_for_inactive_template
    it('식별자가 비면 어느 경로도 부르지 않는다', async () => {
        const spy = stubFetch(true, { data: {} });

        expect(await fetchEditorTemplateConfig('')).toBeNull();
        expect(spy).not.toHaveBeenCalled();
        expect(apiClient.get).not.toHaveBeenCalled();
    });

    // @scenario case=settings_bundle_load
    // @effects editor_config_served_for_inactive_template
    it('식별자를 주소에 인코딩한다', () => {
        expect(adminEditorAssetUrl('a b/c', 'config')).toContain('a%20b%2Fc/editor/config');
    });

    // 레이아웃 이름은 `auth/login` 처럼 슬래시를 포함한다 — 서버 라우트가 그 슬래시를 segment 로
    // 직접 매칭하므로 인코딩하면 404 가 된다(코어 `LayoutLoader`·`useLayoutDocument` 와 같은 규칙).
    // @scenario case=settings_bundle_load
    // @effects editor_layout_served_for_inactive_template
    it('레이아웃 종류는 이름을 그대로 두고 식별자만 인코딩한다', () => {
        const url = adminEditorAssetUrl('vendor name', 'layout/auth/login');

        expect(url).toContain('vendor%20name/editor/layout/auth/login');
        expect(url).not.toContain('auth%2Flogin');
    });
});
