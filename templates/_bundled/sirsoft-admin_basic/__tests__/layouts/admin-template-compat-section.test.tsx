/**
 * 템플릿 상세 창의 「호환성 점검」 구획과 업데이트 뒤 점검 안내 (코어 7.2.3, 공개 #166)
 *
 * 잠그는 것:
 * 1. [점검 실행]은 지금 보고 있는 템플릿의 점검 주소를 한 번 부르고, 결과를 배지 4개·수준별 묶음으로 보인다.
 *    성공 갈래의 식별자 대조를 `if` 로 쓰면 클릭한 때의 전역 상태로 풀려 결과가 영영 「점검 중」에 멈췄다(실측으로 발견) —
 *    실제 디스패처로 클릭부터 결과까지 돌려 잠근다.
 * 2. 기본 펼침(오류·경고 + 첫 오류의 「고칠 곳」)과 펼치기·접기, 코어 하한을 모를 때의 펼침.
 * 3. 문제 없음·실패·미설치 상태.
 * 4. 다른 템플릿의 결과는 그리지 않고, 창을 열 때마다 비운다.
 * 5. 업데이트 결과 창·코어 업데이트 완료 영역의 안내가 나오는 조건.
 *
 * @scenario-manifest tests/scenarios/template-compat-check.yaml
 */

import React from 'react';
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { createLayoutTest, screen, fireEvent, waitFor } from '@core/template-engine/__tests__/utils/layoutTestUtils';
import { ComponentRegistry } from '@core/template-engine/ComponentRegistry';
import section from '../../layouts/partials/admin_template_list/_compat_check_section.json';
import detailModal from '../../layouts/partials/admin_template_list/_modal_detail.json';
import updateResult from '../../layouts/partials/_shared/_modal_extension_update_result.json';
import updateTab from '../../layouts/partials/admin_settings/_tab_update.json';

type Json = Record<string, any>;

const el = (Tag: any): React.FC<any> =>
    function El({ children, text, ...props }) {
        const { className, id, onClick, disabled, role, href, type, target, rel } = props;
        const aria = Object.fromEntries(Object.entries(props).filter(([k]) => k.startsWith('aria-')));
        return <Tag {...{ className, id, onClick, disabled, role, href, type, target, rel }} {...aria}>{children ?? text}</Tag>;
    };

function registry(): ComponentRegistry {
    const reg = ComponentRegistry.getInstance();
    const entry = (name: string, component: any, type = 'basic') => ({ component, metadata: { name, type } });
    (reg as any).registry = {
        Div: entry('Div', el('div')),
        Span: entry('Span', el('span')),
        P: entry('P', el('p')),
        Code: entry('Code', el('code')),
        Pre: entry('Pre', el('pre')),
        A: entry('A', el('a')),
        Button: entry('Button', el('button')),
        Icon: entry('Icon', ({ name }: any) => <i data-icon={name} />),
        Fragment: entry('Fragment', ({ children }: any) => <>{children}</>, 'layout'),
    };
    return reg;
}

/** 실제 한국어 문구 — 키 오타·누락이 시험에서 드러나게 번들 원본을 쓴다 */
const admin = JSON.parse(readFileSync(resolve(__dirname, '../../lang/partial/ko/admin.json'), 'utf-8'));
const T = admin.templates.compat;

const item = (level: string, n: number): Json => ({
    code: `${level}.code_${n}`, level, category: 'x', subject: `${level}-${n}`,
    location: { layout: null, node: null, label: `${level}/where-${n}` },
    title: `${level} 제목 ${n}`, message: `${level} 증상 ${n}`, fix: `${level} 고침 ${n}`,
    doc: 'docs/a.md', doc_label: '문서 이름', doc_url: 'https://example.com/docs/a.md',
});

const result = (id: string, counts: Record<string, number>, baseCore: string | null = '7.0.0'): Json => {
    const levels = ['error', 'warning', 'notice', 'review'];
    return {
        template: { identifier: id, type: 'user', version: '1.0.0', g7_version: baseCore ? `>=${baseCore}` : '*', base_core: baseCore },
        core_version: '7.2.3', checked_at: '2026-12-15T03:00:00+00:00', checked: { layouts: 10, extensions: 20 },
        summary: Object.fromEntries(levels.map((l) => [l, counts[l] ?? 0])),
        items: levels.flatMap((l) => Array.from({ length: counts[l] ?? 0 }, (_, i) => item(l, i + 1))),
    };
};

const $ = (id: string): HTMLElement | null => document.getElementById(id);

describe('템플릿 상세 — 호환성 점검 구획', () => {
    let t: ReturnType<typeof createLayoutTest>;
    let calls: string[];
    let respond: (url: string) => { status: number; body: Json } | Promise<{ status: number; body: Json }>;

    async function open(selected: Json = { identifier: 'my-tpl', status: 'inactive' }, initial: Json = {}): Promise<void> {
        t = createLayoutTest(
            { version: '1.0.0', layout_name: 'compat_test', initGlobal: { selectedTemplate: selected, ...initial }, components: [section as Json] } as any,
            { translations: { admin }, locale: 'ko', componentRegistry: registry() },
        );
        await t.render();
        vi.stubGlobal('fetch', vi.fn(async (input: any) => {
            const url = String(input?.url ?? input);
            if (!url.includes('/compat-check')) return new Response('{}', { status: 200, headers: { 'Content-Type': 'application/json' } });
            calls.push(url);
            const r = await respond(url);
            return new Response(JSON.stringify(r.body), { status: r.status, headers: { 'Content-Type': 'application/json' } });
        }));
    }

    const run = async (): Promise<void> => { fireEvent.click($('compat_check_run_0')!); };

    /** 전역 상태가 바뀐 뒤 화면을 다시 그리며 조건이 맞을 때까지 기다린다(시험 도구는 전역 상태 변경에 스스로 다시 그리지 않는다). */
    const until = (assertion: () => void): Promise<void> => waitFor(async () => { await t.rerender(); assertion(); });

    beforeEach(() => { calls = []; respond = () => ({ status: 200, body: { success: true, data: result('my-tpl', {}) } }); });
    afterEach(() => { t?.cleanup(); vi.unstubAllGlobals(); });

    /**
     * @scenario case=screen_defect
     * @effects compat_section_runs_check_for_shown_template, compat_section_shows_summary_and_groups
     */
    it('[점검 실행] → 보고 있는 템플릿의 주소를 한 번 부르고 결과를 묶음으로 보인다', async () => {
        respond = () => ({ status: 200, body: { success: true, data: result('my-tpl', { error: 2, warning: 1, notice: 1, review: 3 }) } });
        await open();
        expect($('compat_check_body')).toBeNull();
        expect($('compat_check_run_0')!.textContent).toContain(T.run);

        await run();
        await until(() => expect($('compat_check_summary')).not.toBeNull());

        expect(calls).toHaveLength(1);
        expect(calls[0]).toContain('/api/admin/templates/my-tpl/compat-check');
        expect(['error', 'warning', 'notice', 'review'].map((l) => $(`compat_summary_${l}`)!.lastElementChild!.textContent)).toEqual(['2', '1', '1', '3']);
        expect($('compat_check_run_0')!.textContent).toContain(T.rerun);

        // 기본 펼침 — 오류·경고와 첫 오류의 「고칠 곳」만
        const expanded = (id: string) => $(id)!.querySelector('button')!.getAttribute('aria-expanded');
        expect(['error', 'warning', 'notice', 'review'].map((l) => expanded(`compat_group_${l}`))).toEqual(['true', 'true', 'false', 'false']);
        expect($('compat_fix_error_0')!.textContent).toContain('error 고침 1');
        expect($('compat_fix_error_1')).toBeNull();
        expect(screen.queryByText('review 제목 1')).toBeNull();
        expect($('compat_fix_error_0')!.querySelector('a')!.getAttribute('href')).toBe('https://example.com/docs/a.md');
        expect(document.body.textContent).not.toMatch(/admin\.templates\.compat|\{\{/);
    });

    /**
     * @scenario case=screen_review
     * @effects compat_section_shows_summary_and_groups
     */
    it('묶음과 「고칠 곳」을 눌러 펼치고 접는다 — 코어 하한을 모르면 확인 필요만 펼친다', async () => {
        respond = () => ({ status: 200, body: { success: true, data: result('my-tpl', { warning: 1, review: 2 }, null) } });
        await open();
        await run();
        await until(() => expect($('compat_group_review')).not.toBeNull());

        const head = (l: string) => $(`compat_group_${l}`)!.querySelector('button')!;
        expect([head('warning').getAttribute('aria-expanded'), head('review').getAttribute('aria-expanded')]).toEqual(['false', 'true']);
        expect($('compat_base_unknown_review')!.textContent).toContain('*');
        expect($('compat_group_error')).toBeNull();

        fireEvent.click(head('warning'));
        await until(() => expect($('compat_item_warning_0')).not.toBeNull());
        fireEvent.click($('compat_item_warning_0')!.querySelector('button')!);
        await until(() => expect($('compat_fix_warning_0')!.textContent).toContain('warning 고침 1'));
        expect($('compat_item_warning_0')!.querySelector('button')!.getAttribute('aria-expanded')).toBe('true');

        fireEvent.click($('compat_item_warning_0')!.querySelector('button')!);
        await until(() => expect($('compat_fix_warning_0')).toBeNull());
        fireEvent.click(head('warning'));
        await until(() => expect($('compat_item_warning_0')).toBeNull());
    });

    /**
     * @scenario case=screen_clean
     * @effects compat_section_shows_clean_and_failure_states
     */
    it('문제가 없으면 초록 안내, 배지·묶음은 없다', async () => {
        await open();
        await run();
        await until(() => expect($('compat_check_clean')).not.toBeNull());
        expect($('compat_check_clean')!.textContent).toContain(T.clean_title);
        expect($('compat_check_clean')!.textContent).toContain('20');
        expect($('compat_check_summary')).toBeNull();
    });

    /**
     * @scenario case=screen_failed
     * @effects compat_section_shows_clean_and_failure_states
     */
    it.each([
        ['500', 500, { success: false, message: 'Server Error' }, 'failed_title', 'failed_body'],
        ['422 는 서버 사유를 보인다', 422, { success: false, message: 'components.json 을 읽지 못했습니다' }, 'failed_title', 'components.json 을 읽지 못했습니다'],
        ['404', 404, { success: false, message: '없음' }, 'missing_title', 'missing_body'],
    ])('실패: %s', async (_name, status, body, title, text) => {
        respond = () => ({ status: status as number, body: body as Json });
        await open();
        await run();
        await until(() => expect($('compat_check_failed')).not.toBeNull());
        expect($('compat_check_failed')!.getAttribute('role')).toBe('alert');
        expect($('compat_check_failed')!.textContent).toContain(T[title as string]);
        expect($('compat_check_failed')!.textContent).toContain(T[text as string] ?? text);
        expect($('compat_check_loading')).toBeNull();
        expect($('compat_check_run_0')!.textContent).toContain(T.retry);
    });

    /**
     * @scenario case=screen_defect
     * @effects compat_section_ignores_other_templates_result, compat_section_runs_check_for_shown_template
     */
    it('진행 중에는 단추가 잠기고, 그 사이 다른 템플릿을 열면 늦게 온 앞 결과를 그리지 않는다', async () => {
        let release!: () => void;
        respond = async () => { await new Promise<void>((r) => { release = r; }); return { status: 200, body: { success: true, data: result('my-tpl', { error: 1 }) } }; };
        await open();
        await run();
        await until(() => expect($('compat_check_loading')).not.toBeNull());
        expect(($('compat_check_run_0') as HTMLButtonElement).disabled).toBe(true);
        fireEvent.click($('compat_check_run_0')!);
        expect(calls).toHaveLength(1);

        t.setState('selectedTemplate', { identifier: 'other-tpl', status: 'active' }, 'global');
        await t.rerender();
        expect($('compat_check_body')).toBeNull();
        expect(($('compat_check_run_0') as HTMLButtonElement).disabled).toBe(false);

        release();
        await new Promise((r) => setTimeout(r, 30));
        await t.rerender();
        expect($('compat_check_summary')).toBeNull();
    });

    /**
     * @scenario case=screen_failed
     * @effects compat_section_ignores_other_templates_result
     */
    it.each([
        ['지금 템플릿의 점검이 끝난 뒤', true],
        ['지금 템플릿을 점검하는 중에', false],
    ])('%s 앞 템플릿의 실패가 늦게 와도 지금 화면을 바꾸지 않는다', async (_label, finished) => {
        const pending: Array<(value: { status: number; body: unknown }) => void> = [];
        respond = () => new Promise((resolve) => { pending.push(resolve); });
        await open();
        await run();
        await until(() => expect(pending).toHaveLength(1));

        t.setState('templateCompat', null, 'global');
        t.setState('selectedTemplate', { identifier: 'other-tpl', status: 'active' }, 'global');
        await t.rerender();
        await run();
        await until(() => expect(pending).toHaveLength(2));
        if (finished) {
            pending[1]({ status: 200, body: { success: true, data: result('other-tpl', { warning: 1 }) } });
            await until(() => expect($('compat_check_summary')).not.toBeNull());
        }

        pending[0]({ status: 500, body: { success: false, message: 'x' } });
        await new Promise((r) => setTimeout(r, 30));
        await t.rerender();

        expect($('compat_check_failed')).toBeNull();
        expect($(finished ? 'compat_check_summary' : 'compat_check_loading')).not.toBeNull();
    });

    /**
     * @scenario case=screen_clean
     * @effects compat_section_ignores_other_templates_result
     */
    it('창을 열 때마다 지난 결과를 비우고, 설치되지 않은 템플릿에는 구획이 없다', async () => {
        await open(undefined, { templateCompat: { identifier: 'my-tpl', status: 'done', result: result('my-tpl', { error: 1 }), openLevels: ['error'], openItems: [] } });
        await until(() => expect($('compat_check_body')).toBeNull());
        t.cleanup();

        await open({ identifier: 'my-tpl', status: 'uninstalled' });
        expect($('compat_check_section')).toBeNull();
    });

    /**
     * @scenario case=screen_clean
     * @effects compat_section_runs_check_for_shown_template
     */
    it('상세 창이 이 구획을 포함한다', () => {
        expect(JSON.stringify(detailModal)).toContain('_compat_check_section');
    });
});

/** 트리에서 id 로 노드를 찾는다. */
function nodeById(tree: unknown, id: string): Json | null {
    if (Array.isArray(tree)) { for (const c of tree) { const f = nodeById(c, id); if (f) return f; } return null; }
    if (!tree || typeof tree !== 'object') return null;
    if ((tree as Json).id === id) return tree as Json;
    for (const v of Object.values(tree as Json)) { const f = nodeById(v, id); if (f) return f; }
    return null;
}

describe('업데이트 뒤 점검 안내', () => {
    let t: ReturnType<typeof createLayoutTest>;
    afterEach(() => t?.cleanup());

    async function show(node: Json, state: Json): Promise<void> {
        t = createLayoutTest({ version: '1.0.0', layout_name: 'hint', ...state, components: [node] } as any, { translations: { admin }, locale: 'ko', componentRegistry: registry() });
        await t.render();
    }

    /**
     * @scenario case=update_hint_defect
     * @effects update_screens_suggest_compat_check
     */
    it.each([
        ['모듈 업데이트', { kind: 'module' }, true],
        ['플러그인 업데이트', { kind: 'plugin' }, true],
        ['응답이 끊겼지만 완료된 것을 확인', { kind: 'module', disconnected: true, reconcile: 'completed' }, true],
        ['업데이트할 내용 없음', { kind: 'module', no_update: true }, false],
        ['끊긴 뒤 확인하지 못함', { kind: 'module', disconnected: true, reconcile: 'failed' }, false],
        ['템플릿 업데이트', { kind: 'template' }, false],
        ['언어팩 업데이트', { kind: 'language_pack' }, false],
    ])('확장 업데이트 결과 창 — %s', async (_name, value, shown) => {
        await show(nodeById(updateResult, 'ext_result_template_compat_hint')!, { initGlobal: { extUpdateResult: value } });
        expect($('ext_result_template_compat_hint') !== null).toBe(shown);
        if (shown) {
            expect($('ext_result_template_compat_hint')!.textContent).toContain(T.update_hint_extension);
            expect($('ext_result_template_compat_link')!.getAttribute('href')).toBe('/admin/templates');
        }
    });

    /**
     * @scenario case=update_hint_defect
     * @effects update_screens_suggest_compat_check
     */
    it('코어 업데이트 완료 영역 — 완료일 때만(번들 일부 실패 포함) 보이고 명령과 링크가 있다', async () => {
        const node = nodeById(updateTab, 'core_update_template_compat_hint')!;
        const expr = String(node.if);
        expect(expr).toContain("status === 'completed'");
        expect(expr).not.toContain('failed');

        await show({ ...node, if: undefined }, {});
        const text = $('core_update_template_compat_hint')!.textContent!;
        expect(text).toContain(T.update_hint_title);
        expect(text).toContain('php artisan template:check-compat');
        expect($('core_update_template_compat_link')!.getAttribute('href')).toBe('/admin/templates');
    });
});
