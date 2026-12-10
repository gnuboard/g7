// e2e:allow 멱등·실패 삼키기는 요청을 세야 재현되는 경로라 단위로 잠근다 — 라이브 문구 표시는 tests/Playwright/specs/admin/template-settings-lazy-load.spec.ts 와 브라우저 실측이 덮는다
/**
 * loadTemplateSettingsLanguage() — 설정 화면 문구를 관리자 인증 경로로 받아 등록 (공개 #167)
 *
 * 종전에는 서버가 그 문구를 무인증 공개 다국어 응답에 설치된 전 템플릿분 함께 실어, 꺼진 템플릿의 존재와 문구가
 * 밖으로 나갔다. 이제 설정 화면 진입 시 관리자 인증 경로로 그 템플릿 것만 받아 호스트 사전에 합친다.
 */

import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';

const { apiClient } = vi.hoisted(() => ({
    apiClient: { get: vi.fn() },
}));

vi.mock('../../api/ApiClient', () => ({
    getApiClient: () => apiClient,
}));

import { TranslationEngine } from '../../template-engine/TranslationEngine';
import { loadTemplateSettingsLanguage, resetTemplateSettingsLanguageCache } from '../templateSettingsLang';

describe('loadTemplateSettingsLanguage', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        resetTemplateSettingsLanguageCache();
        TranslationEngine.resetInstance();
        (globalThis as any).G7Config = { cache_version: 7 };
        apiClient.get.mockResolvedValue({ data: { 'qa-owner': { settings: { screen: { choose_file: '파일 고르기' } } } } });
    });

    afterEach(() => {
        delete (globalThis as any).G7Config;
        TranslationEngine.resetInstance();
    });

    // @scenario case=settings_bundle_load
    // @effects settings_strings_wrapped_for_admin
    it('관리자 인증 경로로 그 템플릿 문구만 받아 호스트 사전에 등록한다', async () => {
        await loadTemplateSettingsLanguage('qa-owner', 'sirsoft-admin_basic', 'ko');

        expect(apiClient.get).toHaveBeenCalledTimes(1);
        expect(apiClient.get.mock.calls[0][0]).toContain('/api/admin/templates/qa-owner/settings/lang/ko');

        const engine = TranslationEngine.getInstance();
        expect(engine.translate('qa-owner.settings.screen.choose_file', { templateId: 'sirsoft-admin_basic', locale: 'ko' } as any))
            .toBe('파일 고르기');
    });

    // @scenario case=settings_bundle_load
    // @effects settings_strings_wrapped_for_admin
    it('같은 템플릿·로케일을 다시 불러도 요청을 더 내지 않는다 (멱등)', async () => {
        await loadTemplateSettingsLanguage('qa-owner', 'sirsoft-admin_basic', 'ko');
        await loadTemplateSettingsLanguage('qa-owner', 'sirsoft-admin_basic', 'ko');
        await loadTemplateSettingsLanguage('qa-owner', 'sirsoft-admin_basic', 'ko');

        expect(apiClient.get).toHaveBeenCalledTimes(1);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_strings_wrapped_for_admin
    it('진행 중인 요청에 같은 키로 들어오면 그 약속을 공유한다', async () => {
        await Promise.all([
            loadTemplateSettingsLanguage('qa-owner', 'sirsoft-admin_basic', 'ko'),
            loadTemplateSettingsLanguage('qa-owner', 'sirsoft-admin_basic', 'ko'),
        ]);

        expect(apiClient.get).toHaveBeenCalledTimes(1);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_strings_wrapped_for_admin
    it('다른 템플릿·다른 로케일은 따로 받는다', async () => {
        await loadTemplateSettingsLanguage('qa-owner', 'sirsoft-admin_basic', 'ko');
        await loadTemplateSettingsLanguage('qa-other', 'sirsoft-admin_basic', 'ko');
        await loadTemplateSettingsLanguage('qa-owner', 'sirsoft-admin_basic', 'en');

        expect(apiClient.get).toHaveBeenCalledTimes(3);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_strings_wrapped_for_admin
    it('실패해도 throw 하지 않는다 — 문구가 없으면 키가 보일 뿐 화면 전환을 멈추지 않는다', async () => {
        apiClient.get.mockRejectedValue(new Error('401'));

        await expect(loadTemplateSettingsLanguage('qa-owner', 'sirsoft-admin_basic', 'ko')).resolves.toBeUndefined();

        // 실패는 기록하지 않는다 — 다시 진입하면 다시 받는다
        apiClient.get.mockResolvedValue({ data: { 'qa-owner': { settings: { ok: '확인' } } } });
        await loadTemplateSettingsLanguage('qa-owner', 'sirsoft-admin_basic', 'ko');

        expect(apiClient.get).toHaveBeenCalledTimes(2);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_strings_wrapped_for_admin
    it('식별자·로케일이 비면 요청하지 않는다', async () => {
        await loadTemplateSettingsLanguage('', 'sirsoft-admin_basic', 'ko');
        await loadTemplateSettingsLanguage('qa-owner', '', 'ko');
        await loadTemplateSettingsLanguage('qa-owner', 'sirsoft-admin_basic', '');

        expect(apiClient.get).not.toHaveBeenCalled();
    });

    // @scenario case=settings_bundle_load
    // @effects settings_strings_wrapped_for_admin
    it('다른 최상위 네임스페이스는 건드리지 않는다 — 코어·템플릿 문구가 지워지지 않는다', async () => {
        const engine = TranslationEngine.getInstance();
        engine.mergeNamespaces('sirsoft-admin_basic', 'ko', { core: { common: { ok: '코어 확인' } } });

        await loadTemplateSettingsLanguage('qa-owner', 'sirsoft-admin_basic', 'ko');

        const ctx = { templateId: 'sirsoft-admin_basic', locale: 'ko' } as any;
        expect(engine.translate('core.common.ok', ctx)).toBe('코어 확인');
        expect(engine.translate('qa-owner.settings.screen.choose_file', ctx)).toBe('파일 고르기');
    });
});
