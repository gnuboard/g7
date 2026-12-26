// e2e:allow 실 TemplateApp·자동바인딩으로 파일 불러오기 값이 설정 칸에 닿는지 잰다 — 라이브 자료가 필요한 화면이다
/**
 * 인증서 파일을 고르면 실제 엔진에서 자동 바인딩 칸과 저장 본문 상태까지 값이 닿는지 잰다.
 *
 * 레이아웃 시험 도구의 `setLocal` 은 단순 대역이라 이중 저장소를 재지 못한다. 그래서 실제 TemplateApp 에
 * 실제 레이아웃의 인증서 칸 노드를 올린다.
 *
 * 시나리오: plugins/_bundled/sirsoft-pay_nhnkcp/tests/scenarios/kcp-pem-file-input.yaml
 *
 * @vitest-environment jsdom
 */

import { afterEach, describe, expect, it, vi } from 'vitest';
import React from 'react';
import { createEvent, fireEvent, waitFor } from '@testing-library/react';

import { TemplateApp } from '@core/TemplateApp';
import * as engine from '@core/template-engine';
import { initializeG7CoreGlobals } from '@core/template-engine/G7CoreGlobals';
import { ComponentRegistry } from '@core/template-engine/ComponentRegistry';
import settingsLayout from '../../../layouts/admin/plugin_settings.json';
import { readPemFileHandler } from '../../handlers/readPemFile';

vi.mock('@core/api/ApiClient', () => ({
    getApiClient: () => ({
        post: vi.fn().mockResolvedValue({}),
        get: vi.fn().mockResolvedValue({}),
        removeToken: vi.fn(),
        setToken: vi.fn(),
        getToken: vi.fn().mockReturnValue(null),
        setOnUnauthorized: vi.fn(),
    }),
}));

const CERT = '-----BEGIN CERTIFICATE-----\nMIIB\n-----END CERTIFICATE-----\n';
const CERT_FIELD = 'field_live_cert_pem';

type Node = Record<string, any>;

/**
 * id 로 레이아웃 노드를 찾는다.
 */
function findById(node: unknown, id: string): Node | null {
    if (Array.isArray(node)) {
        for (const child of node) {
            const found = findById(child, id);
            if (found) return found;
        }

        return null;
    }
    if (!node || typeof node !== 'object') return null;
    if ((node as Node).id === id) return node as Node;

    return findById(Object.values(node), id);
}

const passthrough = (tag: string) => ({ children, text, className, onDrop, onDragOver }: any) =>
    React.createElement(tag, { className, onDrop, onDragOver }, children ?? text);

/** 칸 대역 — name·value·onChange 와 파일 입력 속성을 그대로 DOM 에 넘긴다 */
const field = (tag: string) => ({ name, value, onChange, type, disabled, accept, 'aria-label': ariaLabel }: any) => React.createElement(tag, {
    name,
    type,
    accept,
    disabled,
    'aria-label': ariaLabel,
    onChange,
    ...(type === 'file' ? {} : { value: value ?? '' }),
});

/**
 * 실제 엔진에 인증서 칸과 사이트 코드 칸을 올린다.
 *
 * @returns 정리 함수
 */
async function mount(): Promise<() => void> {
    document.body.innerHTML = '<div id="app"></div>';
    const app = new TemplateApp({ templateId: 'sirsoft-admin_basic', templateType: 'admin', locale: 'ko', debug: false } as any);
    (window as any).__templateApp = app;
    initializeG7CoreGlobals({
        getState: () => engine.getState() as any,
        transitionManager: { getIsPending: () => false, subscribe: () => () => {} },
        responsiveManager: {},
        webSocketManager: {} as any,
    } as any);
    await engine.initTemplateEngine({ templateId: 'sirsoft-admin_basic', locale: 'ko' } as any);

    const entry = (component: any) => ({ component, metadata: {} });
    (ComponentRegistry.getInstance() as any).registry = {
        Div: entry(passthrough('div')),
        P: entry(passthrough('p')),
        Span: entry(passthrough('span')),
        Label: entry(passthrough('label')),
        Icon: entry(passthrough('i')),
        Input: entry(field('input')),
        Textarea: entry(field('textarea')),
    };

    const dispatcher = engine.getActionDispatcher()!;
    dispatcher.setGlobalStateUpdater((updates: any, opts?: { render?: boolean }) => app.setGlobalState(updates, opts));
    dispatcher.registerHandler('sirsoft-pay_nhnkcp.readPemFile', readPemFileHandler as any, { category: 'test' } as any);

    app.setGlobalState({ _local: { form: { live_cert_pem: '', live_site_cd: '' }, hasChanges: false } }, { render: false });
    const state = app.getGlobalState();
    await engine.renderTemplate({
        containerId: 'app',
        layoutJson: {
            version: '1.0.0',
            layout_name: 'test/nhnkcp-pem-file',
            computed: { isPluginReadOnly: '{{false}}' },
            components: [{
                id: 'form_root',
                type: 'basic',
                name: 'Div',
                dataKey: 'form',
                trackChanges: true,
                children: [
                    findById(settingsLayout, CERT_FIELD),
                    { id: 'site_cd', type: 'basic', name: 'Input', props: { name: 'live_site_cd' } },
                ],
            }],
        } as any,
        dataContext: { _global: state, _local: state._local, _globalSetState: (updates: any) => app.setGlobalState(updates) },
    } as any);
    await waitFor(() => expect(document.querySelector('textarea[name="live_cert_pem"]')).not.toBeNull());

    return () => {
        try {
            engine.destroyTemplate();
        } catch {
            // 정리
        }
        delete (window as any).__templateApp;
        delete (window as any).G7Core;
        (window as any).__g7PendingLocalState = null;
        (window as any).__g7LayoutContextStack = [];
        document.body.innerHTML = '';
    };
}

describe('인증서 파일 불러오기 — 실제 엔진', () => {
    let stop: (() => void) | null = null;

    afterEach(() => {
        stop?.();
        stop = null;
    });

    // @scenario file=valid_cert
    // @effects pem_file_reaches_autobound_field
    it('파일을 고르면 칸과 저장 본문 상태에 값이 닿고, 먼저 입력한 다른 칸은 지워지지 않는다', async () => {
        stop = await mount();

        const site = document.querySelector('input[name="live_site_cd"]') as HTMLInputElement;
        fireEvent.change(site, { target: { value: 'ABCDE' } });
        await waitFor(() => expect((window as any).G7Core.state.getLocal().form.live_site_cd).toBe('ABCDE'));

        const picker = document.querySelector('input[type="file"]') as HTMLInputElement;
        Object.defineProperty(picker, 'files', { configurable: true, value: [new File([CERT], 'KCP_AUTH_ABCDE_CERT.pem')] });
        fireEvent.change(picker);

        const textarea = document.querySelector('textarea[name="live_cert_pem"]') as HTMLTextAreaElement;
        await waitFor(() => expect(textarea.value).toBe(CERT));

        const local = (window as any).G7Core.state.getLocal();
        expect(local.form.live_cert_pem).toBe(CERT);
        expect(local.form.live_site_cd).toBe('ABCDE');
        expect(local.hasChanges).toBe(true);
        expect(site.value).toBe('ABCDE');
        expect(local.pemFiles.live_cert_pem).toBe('KCP_AUTH_ABCDE_CERT.pem');
        await waitFor(() => expect(document.body.textContent).toContain('pem_file_loaded'));
    });

    // @scenario file=dropped
    // @effects pem_file_drop_fills_field, pem_file_drop_reads_files_synchronously
    it('글자 칸 위에 놓아도 파일로 칸을 채우고 기본 동작을 막는다 — 이벤트가 끝나면 파일 목록이 빈다', async () => {
        stop = await mount();

        const textarea = document.querySelector('textarea[name="live_cert_pem"]') as HTMLTextAreaElement;
        const files = [new File([CERT], 'KCP_AUTH_ABCDE_CERT.pem')];
        const over = createEvent.dragOver(textarea, { dataTransfer: { files: [], types: ['Files'] } });
        fireEvent(textarea, over);
        const drop = createEvent.drop(textarea, { dataTransfer: { get files() { return files; } } });
        fireEvent(textarea, drop);
        files.length = 0;

        expect(over.defaultPrevented, '끌고 지나갈 때 막지 않으면 놓을 수 없다').toBe(true);
        expect(drop.defaultPrevented, '막지 않으면 브라우저가 파일을 연다').toBe(true);
        await waitFor(() => expect(textarea.value).toBe(CERT));
        expect((window as any).G7Core.state.getLocal().hasChanges).toBe(true);
    });
});
