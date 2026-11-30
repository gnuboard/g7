// e2e:allow 실제 엔진 구조(TemplateApp 경로 전환·refetchDataSource·renderTemplate·data-key 폼 자동바인딩·ActionDispatcher)에 하네스 레이아웃을 올려 칸·다른 루트·저장소 B 를 단계마다 잰다 — 브라우저 축은 관리자 환경설정 회원 탭·마이페이지 회원정보 수정의 입력 실측이 덮는다
/**
 * @file TemplateApp.autoBindingRootRerender.test.tsx
 * @description 자동바인딩 입력의 저장소 B 쓰기는 루트를 다시 그린다 — 이 다시 그리기를 빼면 다른 루트·다시 받기와 어긋난다 (engine-v1.99.4 검토)
 *
 * 입력칸은 저장소 A 에 setState 한 뒤 B 에 `setLocal(patch, { render: false })` 로 쓴다. 그 경로가 자동바인딩 경로 레지스트리에 있어
 * setLocal 앞머리가 render:true 로 승격하고(engine-v1.43.0), 그 루트 다시 그리기가 ① 다른 루트 렌더러(헤더·확장점·형제 최상위 노드)에
 * 새 B 를 싣고 ② `[dataContext._local]` 효과로 override 키·forced 필드를 비운다.
 *
 * engine-v1.99.4 검토(2026-11-29)에서 키 1개당 다시 그리기를 줄이려고 이 호출에 `selfManaged: true` 를 줘 승격을 빼 보았다. 그러자
 *  - 다른 루트가 친 값·hasChanges 를 다음 루트 다시 그리기까지 보지 못했고(사례 54 잠금도 red)
 *  - forced·override 키가 비워지지 않아, 같은 화면 다시 받기(initLocal)가 B 를 서버 값으로 바꾼 뒤에도 칸이 앞서 친 값으로 덮였고
 *  - 그 다음 다른 칸을 치자 저장소 A 의 앞 값이 B 에 되써져 서버 값이 사라졌다.
 * 그 수정은 되돌렸다. 이 시험은 그 세 경로를 잠근다 — 승격을 빼는 변경이 다시 들어오면 red 가 된다.
 *
 * 하네스는 저장소 B 를 손으로 채우지 않는다 — 실제 경로 전환·자동바인딩 입력(`fireEvent.change`)·다시 받기·setState 동작만 거친다.
 *
 * @scenario-manifest tests/scenarios/autobinding-root-rerender.yaml
 *
 * @vitest-environment jsdom
 */

import { afterEach, describe, expect, it, vi } from 'vitest';
import React from 'react';
import { fireEvent, waitFor } from '@testing-library/react';

/** API 대역 — 잡아 두기를 켜면 풀 때까지 기다린다 */
const net = vi.hoisted(() => ({ hold: false, pending: [] as Array<() => void>, title: 'server-1' }));

vi.mock('../../api/ApiClient', () => ({
    getApiClient: () => ({
        get: (url: string) => {
            let body: any = { success: true, data: {} };
            if (url === '/test/cfg') body = { success: true, data: { title: net.title, other: 'o' } };
            if (!net.hold) return Promise.resolve(body);

            return new Promise((resolve) => { net.pending.push(() => resolve(body)); });
        },
        post: vi.fn().mockResolvedValue({}),
        removeToken: vi.fn(),
        setToken: vi.fn(),
        getToken: vi.fn().mockReturnValue('t'),
        setOnUnauthorized: vi.fn(),
    }),
}));

import { TemplateApp } from '../../TemplateApp';
import * as engine from '../../template-engine';
import { initializeG7CoreGlobals } from '../G7CoreGlobals';
import { ComponentRegistry } from '../ComponentRegistry';
import { AuthManager } from '../../auth/AuthManager';

type Node = Record<string, any>;

const passthrough = (tag: string) => ({ children, text, className, ...rest }: any) => {
    const domProps: Record<string, unknown> = { className };
    for (const [k, v] of Object.entries(rest)) {
        if (k.startsWith('data-') || ['id', 'role'].includes(k)) domProps[k] = v;
    }

    return React.createElement(tag, domProps, children ?? text);
};

/** 자동바인딩 칸 — 받은 value 를 그대로 보인다(제어 입력) */
const Field = ({ value, onChange, ...rest }: any) =>
    React.createElement('input', { 'data-testid': rest['data-testid'], value: value ?? '', onChange });

const span = (testid: string, text: string): Node => ({ id: `s_${testid}`, type: 'basic', name: 'Span', props: { 'data-testid': testid }, text });
const view = "{{'v:' + (_local.form?.title ?? '') + '|c:' + (_local.hasChanges ? 1 : 0)}}";

const LAYOUTS: Record<string, Node> = {
    home: { layout_name: 'home', components: [{ id: 'root_h', type: 'basic', name: 'Div', children: [span('h', 'home')] }] },
    // 폼 루트 + 형제 최상위 노드(다른 루트 렌더러). 폼 데이터는 progressive 소스의 initLocal 로 채운다
    settings: {
        layout_name: 'settings',
        data_sources: [{ id: 'cfg', type: 'api', endpoint: '/api/test/cfg', auth_mode: 'required', loading_strategy: 'progressive', initLocal: 'form' }],
        components: [
            {
                id: 'root_s', type: 'basic', name: 'Div', children: [
                    {
                        id: 'form_wrap', type: 'basic', name: 'Div', dataKey: 'form', trackChanges: true, children: [
                            { id: 'in_title', type: 'basic', name: 'Field', props: { 'data-testid': 'title', name: 'title' } },
                            { id: 'in_other', type: 'basic', name: 'Field', props: { 'data-testid': 'other', name: 'other' } },
                        ],
                    },
                ],
            },
            { id: 'root_side', type: 'basic', name: 'Div', children: [span('side', view)] },
        ],
    },
};

const settle = (ms: number): Promise<void> => new Promise((r) => setTimeout(r, ms));
const waitLong = <T,>(cb: () => T): Promise<T> => waitFor(cb, { timeout: 10_000, interval: 15 });
vi.setConfig({ testTimeout: 60_000 });
const text = (t: string): string | null => document.querySelector(`[data-testid="${t}"]`)?.textContent ?? null;
const box = (t: string): HTMLInputElement => document.querySelector(`[data-testid="${t}"]`) as HTMLInputElement;
const liveB = (app: any): Record<string, any> => app.getGlobalState()._local ?? {};
const releaseAll = (): void => {
    net.hold = false;
    const p = net.pending;
    net.pending = [];
    p.forEach((release) => release());
};

async function mount(): Promise<any> {
    document.body.innerHTML = '<div id="app"></div>';
    net.hold = false;
    net.pending = [];
    net.title = 'server-1';
    vi.spyOn(AuthManager.getInstance(), 'isAuthenticated').mockReturnValue(true);
    const app = new TemplateApp({ templateId: 'sirsoft-admin_basic', templateType: 'admin', locale: 'ko', debug: false } as any);
    (window as any).__templateApp = app;
    initializeG7CoreGlobals({
        getState: () => engine.getState() as any,
        transitionManager: { getIsPending: () => false, subscribe: () => () => {} },
        responsiveManager: {},
        webSocketManager: {} as any,
    } as any);
    await engine.initTemplateEngine({ templateId: 'sirsoft-admin_basic', locale: 'ko' } as any);
    (ComponentRegistry.getInstance() as any).registry = {
        Div: { component: passthrough('div'), metadata: {} },
        Span: { component: passthrough('span'), metadata: {} },
        Field: { component: Field, metadata: {} },
    };
    engine.getActionDispatcher()!.setGlobalStateUpdater((u: any, o?: { render?: boolean }) => app.setGlobalState(u, o));
    (app as any).layoutLoader = {
        loadLayout: async (_t: string, p: string) => JSON.parse(JSON.stringify({ version: '1.0.0', ...LAYOUTS[p.replace(/^[^.]+\./, '')] })),
    };
    const go = async (path: string, layout: string): Promise<void> => {
        window.history.pushState({}, '', path);
        await (app as any).handleRouteChange({ path, layout, params: {}, query: {} });
    };
    await go('/admin/home', 'home');
    await waitLong(() => expect(text('h')).toBe('home'));
    await go('/admin/settings', 'settings');
    await waitLong(() => expect(box('title')?.value).toBe('server-1'));
    await settle(50);

    return app;
}

/** 한 글자씩 친다 — 실제 writer(자동바인딩 onChange) */
const typeInto = (testid: string, value: string): void => {
    for (let i = 1; i <= value.length; i++) {
        fireEvent.change(box(testid), { target: { value: value.slice(0, i) } });
    }
};

describe('자동바인딩 입력의 B 쓰기는 루트를 다시 그린다 — 다른 루트·다시 받기와 어긋나지 않는다 (engine-v1.99.4 검토, 승격 제거 시도 되돌림)', () => {
    afterEach(async () => {
        releaseAll();
        (window as any).__templateApp?.cancelEarlySpinnerTimer?.();
        try { engine.destroyTemplate(); } catch { /* 정리 */ }
        delete (window as any).__templateApp;
        window.history.replaceState({}, '', '/');
        delete (window as any).G7Core;
        (window as any).__g7PendingLocalState = null;
        (window as any).__g7ForcedLocalFields = undefined;
        (window as any).__g7SetLocalOverrideKeys = undefined;
        (window as any).__g7LastSetLocalSnapshot = undefined;
        vi.restoreAllMocks();
        document.body.innerHTML = '';
    });

    /**
     * @scenario case=typing_seen_by_sibling_root
     * @effects sibling_root_sees_typed_value
     */
    it('친 값과 hasChanges 가 다른 루트(형제 최상위 노드)에도 보이고, 입력 뒤 forced 필드가 비워진다', async () => {
        const app = await mount();
        typeInto('title', 'typed');
        await waitLong(() => expect(text('side')).toBe('v:typed|c:1'));
        expect(box('title').value).toBe('typed');
        expect(liveB(app).form?.title).toBe('typed');
        await settle(80);
        expect((window as any).__g7ForcedLocalFields).toBeUndefined();
    });

    /**
     * @scenario case=refetch_after_typing
     * @effects field_matches_store_after_refetch, other_field_typing_keeps_refetched_value
     */
    it('친 뒤 같은 화면 다시 받기가 오면 칸·B 가 같은 값이고, 다음에 다른 칸을 쳐도 B 에 앞 값을 되쓰지 않는다', async () => {
        const app = await mount();
        typeInto('title', 'typed-1');
        await waitLong(() => expect(liveB(app).form?.title).toBe('typed-1'));
        await settle(80);

        net.title = 'server-2';
        await app.refetchDataSource('cfg');
        await waitLong(() => expect(liveB(app).form?.title).toBe('server-2'));
        await settle(120);
        // 화면 = 상태
        expect(box('title').value).toBe(liveB(app).form?.title);
        expect(text('side')).toBe(`v:${liveB(app).form?.title}|c:${liveB(app).hasChanges ? 1 : 0}`);

        typeInto('other', 'o2');
        await waitLong(() => expect(liveB(app).form?.other).toBe('o2'));
        await settle(120);
        // 다른 칸 입력이 저장소 A 의 앞 title 을 B 에 되쓰지 않는다
        expect(liveB(app).form?.title).toBe('server-2');
        expect(box('title').value).toBe('server-2');
    });

    /**
     * @scenario case=response_arrives_mid_typing
     * @effects field_matches_store_after_refetch
     */
    it('받는 도중 친 뒤 응답이 와도 칸과 B 가 같은 값이다', async () => {
        const app = await mount();
        typeInto('title', 'typed-1');
        await waitLong(() => expect(liveB(app).form?.title).toBe('typed-1'));
        await settle(80);

        net.hold = true;
        net.title = 'server-3';
        const refetch = app.refetchDataSource('cfg');
        await waitLong(() => expect(net.pending.length).toBeGreaterThan(0));
        typeInto('title', 'typed-2');
        await settle(60);
        releaseAll();
        await refetch;
        await settle(200);

        expect(box('title').value).toBe(liveB(app).form?.title);
        expect(text('side')).toBe(`v:${liveB(app).form?.title}|c:${liveB(app).hasChanges ? 1 : 0}`);
    });
});
