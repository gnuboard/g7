/**
 * @file totpCardSiteOffCopy.test.ts
 * @description 사이트 2단계 인증이 꺼져 있으면 인증 앱 카드가 「사이트에서 켜야 적용됩니다」 를 말한다.
 *
 * 등록 카드는 「로그인할 때 인증 앱의 코드를 확인합니다」 라고 했지만 사이트 보안 설정 「2단계 인증」 이 꺼져 있으면
 * 비밀번호만으로 로그인됐다. 등록 상태 응답의 `applies_at_login`(로그인 판정과 같은 코어 함수) 이 false 일 때만
 * 문구를 바꾸고, true 이거나 판정이 없을 때(null — 판정 함수가 없는 코어)는 종전 문구를 유지한다.
 * 표면: 회원 마이페이지 카드 · 관리자 「인증 앱 등록」(플러그인 설정 화면의 내 계정 카드), 각각 등록 전 안내·등록 후 카드.
 */

import { describe, it, expect } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';

type Node = Record<string, any>;

const ROOT = path.resolve(__dirname, '../../../..');

function load(rel: string): Node {
    return JSON.parse(fs.readFileSync(path.join(ROOT, rel), 'utf8'));
}

function byRef(node: unknown, ref: string): Node | undefined {
    if (!node || typeof node !== 'object') return undefined;
    if (!Array.isArray(node) && ((node as Node).id === ref || (node as Node).props?.['data-ref'] === ref)) return node as Node;
    for (const v of Object.values(node as Node)) {
        const hit = byRef(v, ref);
        if (hit) return hit;
    }
    return undefined;
}

/** 카드 문구 식을 applies_at_login 값 하나로 평가한다 ($t 는 키를 그대로 돌려준다) */
function textFor(node: Node, applies: boolean | null): string {
    const raw = String(node.text ?? '');
    const m = /^\{\{([\s\S]*)\}\}$/.exec(raw.trim());
    if (!m) return raw.replace(/^\$t:/, '');
    // eslint-disable-next-line no-new-func
    return String(new Function('totpEnrollment', '$t', `return (${m[1]});`)({ data: { applies_at_login: applies } }, (k: string) => k));
}

const SURFACES: Array<[string, string, string]> = [
    ['resources/extensions/mypage_totp_card.json', 'mypage_totp_enrolled_desc', 'enrolled'],
    ['resources/extensions/mypage_totp_card.json', 'mypage_totp_intro_desc', 'intro'],
    ['resources/layouts/admin/plugin_settings.json', 'totp_security_enrolled_desc', 'enrolled'],
    ['resources/layouts/admin/plugin_settings.json', 'totp_security_intro_desc', 'intro'],
];

describe('인증 앱 카드 문구 — 사이트 2단계 인증 꺼짐 (Q14)', () => {
    /**
     * @scenario case=card_copy
     * @effects totp_card_says_site_setting_required_when_off
     */
    it.each(SURFACES)('%s %s — 꺼짐이면 site_off 문구, 켜짐·판정 없음이면 종전 문구', (file, ref, part) => {
        const node = byRef(load(file), ref);
        expect(node).toBeDefined();
        expect(textFor(node!, false)).toBe(`sirsoft-totp.admin.security.${part}.description_site_off`);
        expect(textFor(node!, true)).toBe(`sirsoft-totp.admin.security.${part}.description`);
        expect(textFor(node!, null)).toBe(`sirsoft-totp.admin.security.${part}.description`);
    });

    /**
     * @scenario case=lang_keys
     * @effects totp_card_says_site_setting_required_when_off
     */
    it.each(['enrolled', 'intro'])('새 문구 키 admin.security.%s.description_site_off 가 ko·en·ja 에 있고 「켜야」 취지를 말한다', (part) => {
        const files: Array<[string, RegExp]> = [
            [path.join(ROOT, 'resources/lang/ko.json'), /2단계 인증을 켜야/],
            [path.join(ROOT, 'resources/lang/en.json'), /turn(s|ed)? on two-factor/i],
            [path.resolve(ROOT, '../../../lang-packs/_bundled/g7-plugin-sirsoft-totp-ja/frontend/ja.json'), /2段階認証を(有効|オン)に/],
        ];
        for (const [f, pattern] of files) {
            const text = JSON.parse(fs.readFileSync(f, 'utf8')).admin?.security?.[part]?.description_site_off;
            expect(typeof text, f).toBe('string');
            expect(text, f).toMatch(pattern);
        }
    });
});
