/**
 * 이커머스 모듈 레이아웃 — 활성 언어팩 locale fallback / 정적 ko/en/ja 탭 회귀 가드
 *
 * 두 패턴의 회귀 차단:
 *
 * (1) 단순 fallback: `?? 'ko'` 하드코딩이 활성 locale 무관하게 ko 를 기본 선택/표시함
 *     - _tab_language_currency.json: default_language picker 의 value fallback
 *
 * (2) 정적 ko/en/ja 3버튼 구조: 새 언어팩(ja/zh 등) 추가 시 미반영
 *     - 이 가드가 지키던 공통정보 옛 폼·상세 조각(지금은 `_panel_form`·`_panel_view` 가 대신한다)은 어떤 레이아웃도
 *       포함하지 않는 고아라 지웠다(메인 배너 시안 화면의 같은 가드도 그 화면을 지우며 뺐다).
 *     → 지금은 이커머스 레이아웃 전체를 모집단으로 정적 activeLanguageTab === ko/en/ja 분기가 되살아나지 않는지만 잰다.
 */

import { describe, it, expect } from 'vitest';
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join, relative, resolve } from 'node:path';

import tabLanguageCurrency from '../../../layouts/admin/partials/admin_ecommerce_settings/_tab_language_currency.json';

describe('이커머스 모듈 — 단순 locale fallback 회귀 가드', () => {
    // @scenario case=default_language_fallback
    // @effects locale_fallback_uses_active_locale
    it("default_language picker 의 fallback 이 정적 'ko' 가 아닌 $locale 을 우선 사용함", () => {
        const layoutStr = JSON.stringify(tabLanguageCurrency);
        // 활성 ja 환경에서 환경설정 첫 진입 시에도 ko 가 기본 선택되던 회귀 차단
        expect(layoutStr).not.toMatch(/default_language \?\? 'ko'/);
    });
});

describe('이커머스 모듈 — 정적 ko/en/ja 언어 탭 분기 회귀 가드', () => {
    const LAYOUTS = resolve(__dirname, '../../../layouts');

    /** 레이아웃 디렉터리 아래 굽기 산출 `.json` 전부 */
    const jsonFiles = (dir: string): string[] =>
        readdirSync(dir).flatMap((name) => {
            const path = join(dir, name);
            if (statSync(path).isDirectory()) return jsonFiles(path);
            return name.endsWith('.json') ? [path] : [];
        });

    // @scenario case=static_tab_branches
    // @effects language_tabs_follow_locales
    it('어떤 레이아웃도 정적 activeLanguageTab === ko/en/ja 분기를 쓰지 않는다 (언어 탭은 $locales 로 그려야 함)', () => {
        const files = jsonFiles(LAYOUTS);
        expect(files.length).toBeGreaterThan(100);
        const offenders = files.filter((path) => /_local\.activeLanguageTab === '(ko|en|ja)'/.test(readFileSync(path, 'utf-8')))
            .map((path) => relative(LAYOUTS, path));
        expect(offenders).toEqual([]);
    });
});
