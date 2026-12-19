/**
 * @file mypage-logout-all-login-notice.test.ts
 * @description 「모든 기기에서 로그아웃」 뒤 로그인 화면에 착지하고 그 화면에서 완료 안내를 띄운다.
 *
 * 종전: 확인 창 성공 연쇄 「창 닫기 → 성공 토스트 → logout」 의 logout 이 로그인 화면으로 전체 이동해 토스트가 한 번도 보이지 않았다
 * (브라우저 실측 396ms 에 `/login?redirect=%2Fmypage%2Fprofile`, 토스트 0). 이어 서버가 이미 모든 토큰을 지웠는데 로그아웃 API 를
 * 다시 불러 콘솔에 401 이 남았다(N17 — 탈퇴 창도 같다).
 *
 * 지금: logout 이 `redirectPath="/login?redirect=%2Fmypage%2Fprofile&reason=logged_out_all"`·`serverLoggedOut`(engine-v1.102.0)으로
 * 로그인 화면에 보낸다 → 로그인 init 이 `reason=logged_out_all` 을 보고 안내한 뒤 그 표시만 지운다(돌아갈 `redirect` 는 유지).
 *
 * @scenario-manifest tests/scenarios/mypage-logout-all-login-notice.yaml
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

type Node = Record<string, any>;

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const read = (rel: string): Node => JSON.parse(fs.readFileSync(path.join(ROOT, rel), 'utf8'));

/** 트리에서 조건을 만족하는 동작 전부(onSuccess·onError·actions 안까지). */
const collect = (root: unknown, pred: (a: Node) => boolean, out: Node[] = []): Node[] => {
    if (Array.isArray(root)) root.forEach((c) => collect(c, pred, out));
    else if (root && typeof root === 'object') {
        const obj = root as Node;
        if (typeof obj.handler === 'string' && pred(obj)) out.push(obj);
        Object.values(obj).forEach((c) => collect(c, pred, out));
    }

    return out;
};

describe('모든 기기 로그아웃 → 로그인 화면 착지 + 완료 안내', () => {
    const modal = read('layouts/partials/mypage/profile/_modal_logout_all_devices.json');
    const login = read('layouts/auth/login.json');

    // @scenario step=modal_success
    // @effects logout_all_redirects_login_with_notice
    it('성공 연쇄의 logout 이 로그인 화면(돌아갈 주소 유지 + reason)으로 보내고, 지워질 토스트를 창 안에서 띄우지 않는다', () => {
        const apiCall = collect(modal, (a) => a.handler === 'apiCall' && a.target === '/api/user/auth/logout-all-devices')[0];
        expect(apiCall).toBeDefined();
        const chain: Node[] = apiCall.onSuccess;
        const handlers = chain.map((a) => a.handler);

        expect(handlers[handlers.length - 1]).toBe('logout');
        expect(chain[chain.length - 1].params?.redirectPath).toBe('/login?redirect=%2Fmypage%2Fprofile&reason=logged_out_all');
        expect(handlers).not.toContain('toast');
    });

    // @scenario step=modal_success
    // @effects logout_skips_api_after_server_revoke
    it('서버가 이미 토큰을 지운 두 흐름(모든 기기 로그아웃·회원 탈퇴)은 로그아웃 API 를 다시 부르지 않는다(serverLoggedOut)', () => {
        const withdraw = read('layouts/partials/mypage/profile/_modal_withdraw.json');
        for (const tree of [modal, withdraw]) {
            const logouts = collect(tree, (a) => a.handler === 'logout');
            expect(logouts).toHaveLength(1);
            expect(logouts[0].params?.serverLoggedOut).toBe(true);
        }
    });

    // @scenario step=login_landing
    // @effects login_shows_logout_all_notice
    it('로그인 init 이 reason=logged_out_all 일 때만 완료 토스트를 띄운다', () => {
        const toasts = collect(login.init_actions ?? [], (a) => a.handler === 'toast' && /logged_out_all/.test(String(a.if ?? '')));
        expect(toasts).toHaveLength(1);
        expect(toasts[0].params?.type).toBe('success');
        expect(toasts[0].params?.message).toBe('$t:mypage.security.logout_all.success');
    });

    // @scenario step=login_landing
    // @effects login_clears_reason_keeps_redirect
    it('안내 뒤 reason 만 지우고 돌아갈 redirect 는 남긴다', () => {
        const init: Node[] = login.init_actions ?? [];
        const toastIdx = init.findIndex((a) => a.handler === 'toast' && /logged_out_all/.test(String(a.if ?? '')));
        const clearIdx = init.findIndex((a) => a.handler === 'replaceUrl' && /logged_out_all/.test(String(a.if ?? '')));

        expect(clearIdx).toBeGreaterThan(toastIdx);
        expect(init[clearIdx].params?.path).toBe('/login');
        expect(Object.keys(init[clearIdx].params?.query ?? {})).toEqual(['redirect']);
    });
});
