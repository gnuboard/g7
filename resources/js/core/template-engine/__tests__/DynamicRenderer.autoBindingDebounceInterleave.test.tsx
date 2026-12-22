// e2e:allow 실제 엔진 구조(TemplateApp 전역 상태·renderTemplate 루트 렌더러·data-key 디바운스 폼 자동바인딩·ActionDispatcher)로 디바운스 창 안 다른 칸 쓰기의 보존을 잰다 — 브라우저 축은 개발 서버 회원등급 추가 화면 재실측(S1~S8)이 덮는다
/**
 * @file DynamicRenderer.autoBindingDebounceInterleave.test.tsx
 * @description 디바운스 폼(`data-key` + `data-debounce`)에서 지연 칸의 대기 쓰기가, 그 창 안에 바뀐 다른 칸을 되돌리지 않는다 (engine-v1.102.1)
 *
 * 지연 칸의 예약 쓰기(`performStateUpdate`)는 예약 때 렌더의 `parentFormContext.state`(= `_local` 전체 스냅숏)를 바탕으로
 * 전체 사본을 만들어 저장소 A 에 깊게 병합하고, 같은 사본을 `__g7PendingLocalState` 에 실었다. 이어지는 `setLocal` 은
 * `pendingState || baseLocal` 로 그 사본을 채택해 저장소 B 를 통째 교체했다. 그래서 300ms 창 안에 바꾼 스위치·다른 숫자칸·선택상자가
 * 타이머가 터지는 순간 예약 때 값으로 돌아갔고, 오류 없이 저장 본문에 실렸다(관리자 회원등급 추가 — `c7c6cd4791` 부터).
 *
 * 하네스는 저장소 B 를 손으로 채우지 않는다 — 실제 자동바인딩 입력(`fireEvent.change`·`fireEvent.click`)과 버튼 클릭만 거친다.
 *
 * @scenario-manifest tests/scenarios/autobinding-debounce-interleave.yaml
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect, afterEach, vi } from 'vitest';
import React from 'react';
import { fireEvent, waitFor } from '@testing-library/react';

import { TemplateApp } from '../../TemplateApp';
import * as engine from '../../template-engine';
import { initializeG7CoreGlobals } from '../G7CoreGlobals';
import { ComponentRegistry } from '../ComponentRegistry';

vi.mock('../../api/ApiClient', () => ({
    getApiClient: () => ({
        post: vi.fn().mockResolvedValue({}),
        get: vi.fn().mockResolvedValue({}),
        removeToken: vi.fn(),
        setToken: vi.fn(),
        getToken: vi.fn().mockReturnValue(null),
        setOnUnauthorized: vi.fn(),
    }),
}));

type Node = Record<string, any>;

const passthrough = (tag: string) => ({ children, text, className, ...rest }: any) => {
    const domProps: Record<string, unknown> = { className };
    for (const [k, v] of Object.entries(rest)) {
        if (k.startsWith('aria-') || k.startsWith('data-') || ['id', 'type', 'disabled', 'onClick', 'role'].includes(k)) domProps[k] = v;
    }

    return React.createElement(tag, domProps, children ?? text);
};

/** 자동바인딩 입력칸(value 바인딩) */
const InputStandIn = ({ name, value, onChange }: any) =>
    React.createElement('input', { 'data-testid': `input-${name}`, name, value: value ?? '', onChange: onChange ?? (() => {}) });

/** 자동바인딩 선택상자(value 바인딩) */
const SelectStandIn = ({ name, value, onChange }: any) =>
    React.createElement(
        'select',
        { 'data-testid': `select-${name}`, name, value: value ?? '', onChange: onChange ?? (() => {}) },
        ['monthly', 'yearly'].map((o) => React.createElement('option', { key: o, value: o }, o))
    );

/** 자동바인딩 스위치(checked 바인딩 — 디바운스 없이 바로 쓴다) */
const ToggleStandIn = ({ name, checked, onChange }: any) =>
    React.createElement('input', {
        'data-testid': `toggle-${name}`,
        type: 'checkbox',
        name,
        checked: !!checked,
        onChange: onChange ?? (() => {}),
    });

function registryEntries(): Record<string, { component: any; metadata: any }> {
    const c = (component: any, metadata: any = {}) => ({ component, metadata });

    return {
        Div: c(passthrough('div')),
        Button: c(passthrough('button')),
        Input: c(InputStandIn),
        Select: c(SelectStandIn),
        Toggle: c(ToggleStandIn, { bindingType: 'checked' }),
    };
}

const captured: Array<Record<string, any>> = [];

/** 관리자 회원등급 추가와 같은 모양 — `data-key="form" data-debounce="300"` 안의 숫자칸 둘·선택상자·스위치·배열 원소 칸 + 「저장」 */
const PAGE: Node[] = [{
    id: 'grade_form',
    type: 'basic',
    name: 'Div',
    dataKey: 'form',
    trackChanges: true,
    debounce: 300,
    props: { 'data-testid': 'form' },
    children: [
        { id: 'promotion_mileage', type: 'basic', name: 'Input', props: { name: 'promotion_mileage' } },
        { id: 'regular_amount', type: 'basic', name: 'Input', props: { name: 'regular_amount' } },
        { id: 'regular_cycle', type: 'basic', name: 'Select', props: { name: 'regular_cycle' } },
        { id: 'purchase_enabled', type: 'basic', name: 'Toggle', props: { name: 'purchase_amount.enabled' } },
        { id: 'rule_rate_1', type: 'basic', name: 'Input', props: { name: 'rules.1.rate' } },
    ],
}, {
    id: 'btn_save',
    type: 'basic',
    name: 'Button',
    text: 'save',
    actions: [{
        type: 'click',
        handler: 'sequence',
        actions: [
            { handler: 'setState', params: { target: 'local', isSaving: true } },
            { handler: 'test.capture', params: { body: '{{JSON.parse(JSON.stringify(_local.form))}}' } },
        ],
    }],
}];

interface Mounted {
    app: any;
    stop: () => void;
}

async function mount(): Promise<Mounted> {
    document.body.innerHTML = '<div id="app"></div>';
    captured.length = 0;
    const app = new TemplateApp({ templateId: 'sirsoft-admin_basic', templateType: 'admin', locale: 'ko', debug: false } as any);
    (window as any).__templateApp = app;
    initializeG7CoreGlobals({
        getState: () => engine.getState() as any,
        transitionManager: { getIsPending: () => false, subscribe: () => () => {} },
        responsiveManager: {},
        webSocketManager: {} as any,
    } as any);
    await engine.initTemplateEngine({ templateId: 'sirsoft-admin_basic', locale: 'ko' } as any);
    (ComponentRegistry.getInstance() as any).registry = registryEntries();
    const dispatcher = engine.getActionDispatcher()!;
    dispatcher.setGlobalStateUpdater((updates: any, opts?: { render?: boolean }) => app.setGlobalState(updates, opts));
    dispatcher.registerHandler('test.capture', (action: any) => {
        captured.push({ ...(action.params ?? {}) });
    });

    app.setGlobalState({
        _local: {
            form: {
                name: '골드',
                promotion_mileage: '0',
                regular_amount: '0',
                regular_cycle: 'monthly',
                purchase_amount: { enabled: false, min: 1000 },
                rules: [{ rate: '1', sku: 'A' }, { rate: '2', sku: 'B' }],
            },
            isSaving: false,
        },
    }, { render: false });
    const g = app.getGlobalState();
    await engine.renderTemplate({
        containerId: 'app',
        layoutJson: {
            version: '1.0.0',
            layout_name: 'test/autobinding-debounce-interleave',
            components: PAGE,
        } as any,
        dataContext: { _global: g, _local: g._local, _globalSetState: (updates: any) => app.setGlobalState(updates) },
    } as any);
    await waitFor(() => expect(document.querySelector('[data-testid="input-promotion_mileage"]')).not.toBeNull());

    return {
        app,
        stop: () => {
            try { engine.destroyTemplate(); } catch { /* 정리 */ }
            delete (window as any).__templateApp;
            delete (window as any).G7Core;
            (window as any).__g7PendingLocalState = null;
            (window as any).__g7ForcedLocalFields = undefined;
            (window as any).__g7SetLocalOverrideKeys = undefined;
            (window as any).__g7LastSetLocalSnapshot = undefined;
            (window as any).__g7AutoBindingPaths = undefined;
            document.body.innerHTML = '';
        },
    };
}

const settle = (ms: number): Promise<void> => new Promise((r) => setTimeout(r, ms));
const el = <T extends HTMLElement>(testId: string): T => document.querySelector(`[data-testid="${testId}"]`) as T;
const liveForm = (app: any): Record<string, any> => app.getGlobalState()._local.form;
const getLocalForm = (): Record<string, any> => (window as any).G7Core.state.getLocal().form;
const clickLabel = (label: string): void => {
    const b = Array.from(document.querySelectorAll('button')).find((x) => (x.textContent ?? '') === label) as HTMLElement;
    fireEvent.click(b);
};

/** 가짜 타이머를 앞으로 보내지 않고, 예약된 다시 그리기만 실제 이벤트 루프에서 커밋시킨다. */
async function commitRenders(): Promise<void> {
    for (let i = 0; i < 10; i++) {
        await vi.advanceTimersByTimeAsync(0);
        await new Promise<void>((r) => setImmediate(r));
    }
}

/**
 * 지연 칸에 값을 치고, 디바운스 창(300ms) 안의 `gapMs` 뒤에 `then` 을 한다 — 타이머만 가짜로 돌려 창 안 순서를 고정한다.
 * 부하로 프로세스가 멈춰도 「창 안에서 다른 칸을 바꿨다」 는 조건이 깨지지 않는다(렌더 일정은 실제 그대로).
 * 끝에 디바운스 길이를 넘겨 예약 쓰기를 실행한 뒤 실제 타이머로 돌려놓는다.
 */
async function deferredThen(field: string, value: string, gapMs: number, then: () => void): Promise<void> {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    try {
        fireEvent.change(el(`input-${field}`), { target: { value } });
        await vi.advanceTimersByTimeAsync(gapMs);
        then();
        // 다른 칸 쓰기가 부른 다시 그리기도 커밋시킨다 — 남아 있으면 그 칸의 forced 값이 결함을 가려 수정 전 코드에서 가끔 통과한다
        await commitRenders();
        // 앞 칸 예약(입력 뒤 300ms)만 먼저 실행하고, 다음 예약 전에 그 쓰기가 부른 루트 다시 그리기를 커밋시킨다 — 브라우저에서는
        // 두 타이머 사이(100ms)에 렌더가 끝나 `__g7ForcedLocalFields`·pending 이 비워진다. 비워지지 않은 채 다음 쓰기가 오면
        // forced 덧칠이 앞 값을 우연히 되살려 결함 경로를 밟지 못한다.
        await vi.advanceTimersByTimeAsync(Math.max(0, 300 - gapMs) + 10);
        await commitRenders();
        await vi.advanceTimersByTimeAsync(600);
    } finally {
        vi.useRealTimers();
    }
    await waitFor(() => expect(engine.getActionDispatcher()!.hasPendingDebounce()).toBe(false), { timeout: 5_000 });
    await settle(30);
}

describe('[case:state-setstate-59] 디바운스 폼 — 지연 칸의 대기 쓰기가 창 안에 바뀐 다른 칸을 되돌리지 않는다 (engine-v1.102.1)', () => {
    let m: Mounted | null = null;

    afterEach(async () => {
        await settle(350);
        m?.stop();
        m = null;
    });

    /**
     * @scenario case=deferred_then_toggle
     * @effects other_field_kept_in_store_b, other_field_kept_on_screen, deferred_value_written
     */
    it('숫자칸 입력 100ms 뒤 스위치를 켜면, 300ms 뒤 숫자칸 쓰기가 스위치를 끄지 않는다 (S1)', async () => {
        m = await mount();
        await deferredThen('promotion_mileage', '500', 100, () => {
            fireEvent.click(el('toggle-purchase_amount.enabled'));
        });

        expect(liveForm(m.app).purchase_amount.enabled, '저장소 B').toBe(true);
        expect(getLocalForm().purchase_amount.enabled, 'getLocal').toBe(true);
        expect(el<HTMLInputElement>('toggle-purchase_amount.enabled').checked, '화면').toBe(true);
        expect(liveForm(m.app).purchase_amount.min, '스위치 옆 값 보존').toBe(1000);
        expect(liveForm(m.app).promotion_mileage).toBe('500');
        expect(el<HTMLInputElement>('input-promotion_mileage').value).toBe('500');
    });

    /**
     * @scenario case=deferred_then_deferred
     * @effects other_field_kept_in_store_b, other_field_kept_on_screen, deferred_value_written
     */
    it('숫자칸 입력 100ms 뒤 다른 숫자칸을 치면, 뒤 칸 쓰기가 앞 숫자를 지우지 않는다 (S3)', async () => {
        m = await mount();
        await deferredThen('promotion_mileage', '500', 100, () => {
            fireEvent.change(el('input-regular_amount'), { target: { value: '700' } });
        });

        expect(liveForm(m.app).promotion_mileage, '앞 숫자 — 저장소 B').toBe('500');
        expect(liveForm(m.app).regular_amount).toBe('700');
        expect(getLocalForm().promotion_mileage).toBe('500');
        expect(el<HTMLInputElement>('input-promotion_mileage').value, '앞 숫자 — 화면').toBe('500');
        expect(el<HTMLInputElement>('input-regular_amount').value).toBe('700');
    });

    /**
     * @scenario case=deferred_then_select
     * @effects other_field_kept_in_store_b, other_field_kept_on_screen, deferred_value_written
     */
    it('숫자칸 입력 100ms 뒤 선택상자를 바꾸면, 선택상자 쓰기가 앞 숫자를 지우지 않는다 (S4)', async () => {
        m = await mount();
        await deferredThen('promotion_mileage', '500', 100, () => {
            fireEvent.change(el('select-regular_cycle'), { target: { value: 'yearly' } });
        });

        expect(liveForm(m.app).promotion_mileage).toBe('500');
        expect(liveForm(m.app).regular_cycle).toBe('yearly');
        expect(el<HTMLInputElement>('input-promotion_mileage').value).toBe('500');
        expect(el<HTMLSelectElement>('select-regular_cycle').value).toBe('yearly');
    });

    /**
     * @scenario case=deferred_then_toggle_then_save
     * @effects save_body_holds_both_fields
     */
    it('숫자칸 → 100ms 뒤 스위치 → 50ms 뒤 「저장」 의 본문에 숫자와 켜진 스위치가 둘 다 실린다 (S5)', async () => {
        m = await mount();
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        try {
            fireEvent.change(el('input-promotion_mileage'), { target: { value: '500' } });
            await vi.advanceTimersByTimeAsync(100);
            fireEvent.click(el('toggle-purchase_amount.enabled'));
            await vi.advanceTimersByTimeAsync(50);
            clickLabel('save');
            const start = Date.now();
            while (captured.length === 0) {
                if (Date.now() - start > 4_000) throw new Error('저장 본문을 4초 안에 보지 못했다');
                await vi.advanceTimersByTimeAsync(0);
                await new Promise<void>((r) => setImmediate(r));
            }
        } finally {
            vi.useRealTimers();
        }

        expect(captured[0].body.promotion_mileage).toBe('500');
        expect(captured[0].body.purchase_amount).toEqual({ enabled: true, min: 1000 });
    });

    /**
     * @scenario case=deferred_array_element_then_toggle
     * @effects other_field_kept_in_store_b, array_shape_kept
     */
    it('배열 원소 칸(rules.1.rate) 입력 뒤 창 안에 스위치를 켜도, 배열은 원소 전부를 유지하고 스위치도 켜진 채다', async () => {
        m = await mount();
        await deferredThen('rules.1.rate', '5', 100, () => {
            fireEvent.click(el('toggle-purchase_amount.enabled'));
        });

        expect(Array.isArray(liveForm(m.app).rules)).toBe(true);
        expect(liveForm(m.app).rules).toEqual([{ rate: '1', sku: 'A' }, { rate: '5', sku: 'B' }]);
        expect(getLocalForm().rules).toEqual([{ rate: '1', sku: 'A' }, { rate: '5', sku: 'B' }]);
        expect(liveForm(m.app).purchase_amount.enabled).toBe(true);
        expect(el<HTMLInputElement>('input-rules.1.rate').value).toBe('5');
    });

    /**
     * @scenario case=write_base_stays_render_lineage
     * @effects write_base_render_lineage
     */
    it('쓰기 바탕은 종전처럼 렌더 계열(dataContext._local → A → forced)이다 — 그려지지 않은 저장소 B 전용 키를 pending 에 싣지 않는다 (사례 22·39·40)', async () => {
        m = await mount();
        // 렌더 없이 저장소 B 에만 생긴 키 — pending 을 B 바탕으로 만들면 handleLocalSetState 의 effectivePrev 가 그 값을 A 에 병합해
        // A 전용 값(expandedRows 등)을 B 초기값으로 덮는다(사례 22). 바탕이 렌더 계열이면 이 키는 pending 에 없다.
        m.app.setGlobalState({ _local: { ...m.app.getGlobalState()._local, pageOnlyKey: 'page' } }, { render: false });
        const seen: any[] = [];
        const G7Core = (window as any).G7Core;
        const orig = G7Core.state.setLocal;
        G7Core.state.setLocal = function (u: any, o: any) {
            seen.push((window as any).__g7PendingLocalState);
            return orig.call(this, u, o);
        };
        try {
            fireEvent.change(el('input-regular_amount'), { target: { value: '3' } });
            await waitFor(() => expect(seen.length).toBeGreaterThan(0), { timeout: 5_000 });
        } finally {
            G7Core.state.setLocal = orig;
        }

        expect(seen[0].form.regular_amount).toBe('3');
        expect('pageOnlyKey' in seen[0], 'pending 에 그려지지 않은 B 전용 키가 없다(렌더 계열 바탕)').toBe(false);
    });

    /**
     * @scenario case=toggle_then_deferred
     * @effects other_field_kept_in_store_b, deferred_value_written
     */
    it('역순(스위치 → 숫자칸)은 종전대로 둘 다 남는다 (S2·대조군)', async () => {
        m = await mount();
        fireEvent.click(el('toggle-purchase_amount.enabled'));
        await settle(30);
        fireEvent.change(el('input-promotion_mileage'), { target: { value: '500' } });
        await waitFor(() => expect(engine.getActionDispatcher()!.hasPendingDebounce()).toBe(false), { timeout: 5_000 });
        await settle(30);

        expect(liveForm(m.app).purchase_amount.enabled).toBe(true);
        expect(liveForm(m.app).promotion_mileage).toBe('500');
        expect(el<HTMLInputElement>('toggle-purchase_amount.enabled').checked).toBe(true);
        expect(liveForm(m.app).name, '폼의 다른 서버 값 보존').toBe('골드');
    });
});
