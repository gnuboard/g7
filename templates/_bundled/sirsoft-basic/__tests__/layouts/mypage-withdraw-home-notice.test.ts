/**
 * @file mypage-withdraw-home-notice.test.ts
 * @description 회원 탈퇴 뒤 홈(/)에 착지하고 그 화면에서 완료 안내를 띄운다.
 *
 * 종전: 탈퇴 창 성공 연쇄 「창 닫기 → 성공 토스트 → logout」 에서 logout 이 로그인 화면으로 전체 이동해 토스트가 한 번도 보이지 않았고,
 * `/login?redirect=%2Fmypage%2Fprofile` 에 떨어졌다(로그인하면 이미 없는 계정의 마이페이지로 돌려보내는 주소, 브라우저 실측 100ms 간격).
 *
 * 지금: logout 이 호출 경로(`redirectPath="/?withdrawn=1"`, engine-v1.102.0)로 보낸다 → 홈 init 이 `query.withdrawn` 을 보고
 * 완료 토스트를 띄운 뒤 주소에서 그 표시를 지운다(새로고침해도 다시 뜨지 않게). 안내 문구는 종전 창 토스트와 같은 키.
 *
 * @scenario-manifest tests/scenarios/mypage-withdraw-home-notice.yaml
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

describe('탈퇴 → 홈 착지 + 완료 안내', () => {
    const modal = read('layouts/partials/mypage/profile/_modal_withdraw.json');
    const home = read('layouts/home.json');

    // @scenario step=modal_success
    // @effects withdraw_logout_redirects_home
    it('탈퇴 성공 연쇄의 logout 이 홈(?withdrawn=1)으로 보내고, 전체 이동에 지워질 토스트를 창 안에서 띄우지 않는다', () => {
        const apiCall = collect(modal, (a) => a.handler === 'apiCall' && a.target === '/api/me')[0];
        expect(apiCall).toBeDefined();
        const chain: Node[] = apiCall.onSuccess;
        const handlers = chain.map((a) => a.handler);

        expect(handlers[handlers.length - 1]).toBe('logout');
        expect(chain[chain.length - 1].params?.redirectPath).toBe('/?withdrawn=1');
        expect(handlers).not.toContain('toast');
    });

    // @scenario step=home_landing
    // @effects home_shows_withdraw_notice
    it('홈 init 이 query.withdrawn 이 있을 때만 탈퇴 완료 토스트를 띄운다', () => {
        const toasts = collect(home.init_actions ?? [], (a) => a.handler === 'toast' && /withdrawn/.test(String(a.if ?? '')));
        expect(toasts).toHaveLength(1);
        expect(toasts[0].params?.type).toBe('success');
        expect(toasts[0].params?.message).toBe('$t:mypage.withdraw.success');
    });

    // @scenario step=home_landing
    // @effects home_clears_withdraw_marker
    it('안내 뒤 주소에서 표시(?withdrawn=1)를 지운다 — 같은 조건의 replaceUrl 이 path "/" 로 쿼리 없이', () => {
        const init: Node[] = home.init_actions ?? [];
        const toastIdx = init.findIndex((a) => a.handler === 'toast' && /withdrawn/.test(String(a.if ?? '')));
        const clearIdx = init.findIndex((a) => a.handler === 'replaceUrl' && /withdrawn/.test(String(a.if ?? '')));

        expect(clearIdx).toBeGreaterThan(toastIdx);
        expect(init[clearIdx].params?.path).toBe('/');
        expect(init[clearIdx].params?.query).toBeUndefined();
    });
});
