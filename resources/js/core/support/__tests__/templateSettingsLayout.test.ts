// e2e:allow 레이아웃 이름 판정은 순수 함수다 — 라이브 경로는 tests/Playwright/specs/admin/template-settings-lazy-load.spec.ts 가 덮는다
/**
 * templateSettingsOwnerFromLayout() — 설정 화면 레이아웃 이름에서 소유 템플릿 가리기 (공개 #167)
 *
 * 코어가 만드는 이름은 `{소유 템플릿}.template_settings` 다(`TemplateLayout::templateSettingsLayoutName()`).
 * 주소를 파싱하지 않는 이유는 관리자 템플릿이 `overrides` 로 그 화면을 덮어쓴 경우에도 이름이 같기 때문이다.
 *
 */

import { describe, it, expect } from 'vitest';
import {
    TEMPLATE_SETTINGS_LAYOUT_SUFFIX,
    templateSettingsOwnerFromLayout,
} from '../templateSettingsLayout';

describe('templateSettingsOwnerFromLayout', () => {
    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('접미사는 코어 상수와 같은 문자열이다', () => {
        // App\Models\TemplateLayout::TEMPLATE_SETTINGS_SUFFIX 와 같아야 한다 — 한쪽만 바꾸면 설정 화면이 조용히 빈다
        expect(TEMPLATE_SETTINGS_LAYOUT_SUFFIX).toBe('template_settings');
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('설정 화면 레이아웃이면 소유 템플릿 식별자를 돌려준다', () => {
        expect(templateSettingsOwnerFromLayout('sirsoft-basic.template_settings')).toBe('sirsoft-basic');
        expect(templateSettingsOwnerFromLayout('gnuboard7-hello_user_template.template_settings'))
            .toBe('gnuboard7-hello_user_template');
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('설정 화면이 아닌 레이아웃은 null', () => {
        for (const layout of [
            'home',
            'admin/dashboard',
            'template_settings_screen',
            'sirsoft-basic.template_settings_extra',
            'sirsoft-basic.settings',
            '__preview__',
        ]) {
            expect(templateSettingsOwnerFromLayout(layout)).toBeNull();
        }
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('접두 없는 이름·빈 값·비문자열은 null — 코어는 그런 이름을 만들지 않는다', () => {
        expect(templateSettingsOwnerFromLayout('.template_settings')).toBeNull();
        expect(templateSettingsOwnerFromLayout('template_settings')).toBeNull();
        expect(templateSettingsOwnerFromLayout('')).toBeNull();
        expect(templateSettingsOwnerFromLayout(null)).toBeNull();
        expect(templateSettingsOwnerFromLayout(undefined)).toBeNull();
    });
});
