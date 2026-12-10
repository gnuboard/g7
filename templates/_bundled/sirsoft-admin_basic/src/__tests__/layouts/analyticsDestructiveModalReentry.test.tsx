/**
 * @file analyticsDestructiveModalReentry.test.tsx
 * @description 방문자 통계의 되돌릴 수 없는 실행 창 — 실행 단추를 연달아 눌러도 요청은 한 번만 나간다
 *
 * 실행 단추의 `disabled` 는 첫 누름이 쓴 진행 표식이 **화면에 다시 그려진 뒤에야** 걸린다. 그 전에 들어온 두 번째
 * 누름은 같은 액션을 다시 돌려, 같은 삭제 요청이 두 번 나가고 「0건을 지웠습니다」 알림과 활동 로그가 한 줄 더 남았다.
 * 그래서 액션 자신이 진행 표식을 보고 물러난다(`if`) — 액션의 `_global` 은 저장소의 지금 값으로 풀리므로
 * 다시 그려지기 전에도 막힌다.
 *
 * 구운 `.json` 의 액션을 그대로 엔진(ActionDispatcher)에 넣고, 첫 요청의 응답을 붙잡아 둔 채(다시 그리지 않고)
 * 한 번 더 누른다.
 *
 * @scenario-manifest tests/scenarios/analytics-admin-screens.yaml
 */

import React from 'react';
import { describe, it, expect, afterEach, beforeEach, vi } from 'vitest';
import { createLayoutTest } from '@core/template-engine/__tests__/utils/layoutTestUtils';
import { ComponentRegistry } from '@core/template-engine/ComponentRegistry';
import { loadLayout, nodeById } from './analyticsLayoutTestUtils';

interface ModalCase {
  /** 창 조각 파일 */
  file: string;
  /** 실행 단추 id */
  button: string;
  /** 진행 표식(`_global` 키) */
  flag: string;
  /** 요청 메서드 */
  method: string;
  /** 요청 주소 */
  url: string;
  /** 누르기 전 전역 상태 */
  global: Record<string, unknown>;
}

const CASES: ModalCase[] = [
  {
    file: '_modal_label_delete.json',
    button: 'label_delete_button',
    flag: 'analyticsLabelDeleting',
    method: 'DELETE',
    url: '/api/admin/analytics/reports/site_search/labels',
    global: { analyticsLabelDelete: { report: 'site_search', label: '그누보드' }, analyticsLabelDeleteScope: 'all', analyticsLabelDeleteConfirm: true },
  },
  {
    file: '_modal_purge_all.json',
    button: 'purge_execute_button',
    flag: 'analyticsPurging',
    method: 'DELETE',
    url: '/api/admin/analytics/data',
    global: { analyticsPurgeConfirm: true },
  },
  {
    file: '_modal_subject_delete.json',
    button: 'subject_delete_button',
    flag: 'analyticsSubjectDeleting',
    method: 'DELETE',
    url: '/api/admin/analytics/privacy/subjects',
    global: { analyticsSubject: { visitor_key: 'abc' }, analyticsSubjectConfirm: true },
  },
  {
    file: '_modal_retro_anonymize.json',
    button: 'retro_apply_button',
    flag: 'analyticsRetroRunning',
    method: 'POST',
    url: '/api/admin/analytics/privacy/anonymize',
    global: { analyticsRetroConfirm: true },
  },
  {
    file: '_modal_reaggregate.json',
    button: 'reaggregate_run_button',
    flag: 'analyticsReaggRunning',
    method: 'POST',
    url: '/api/admin/analytics/archive-runs',
    global: { analyticsReagg: { from: '2026-01-01', to: '2026-01-02' } },
  },
];

/** 받은 쓰기 요청과, 붙잡아 둔 응답을 풀어 주는 손잡이. */
interface HeldFetch {
  requests: Array<{ method: string; url: string }>;
  release: () => void;
}

/** 쓰기 요청의 응답을 붙잡아 두는 가짜 fetch 를 건다(CSRF 쿠키 요청은 곧바로 답한다). */
function holdFetch(): HeldFetch {
  const requests: Array<{ method: string; url: string }> = [];
  const waiting: Array<() => void> = [];
  const reply = () => ({
    ok: true,
    status: 200,
    statusText: '200',
    headers: new Headers({ 'Content-Type': 'application/json' }),
    json: async () => ({ success: true, data: {} }),
    text: async () => '{"success":true,"data":{}}',
    clone() {
      return this;
    },
  });

  vi.stubGlobal(
    'fetch',
    vi.fn((input: any, init: any = {}) => {
      const url = String(typeof input === 'string' ? input : input?.url ?? '');
      if (url.includes('/sanctum/csrf-cookie')) return Promise.resolve(reply());
      requests.push({ method: String(init?.method ?? 'GET').toUpperCase(), url: url.split('?')[0] });

      return new Promise((resolve) => waiting.push(() => resolve(reply())));
    }),
  );

  return { requests, release: () => waiting.splice(0).forEach((go) => go()) };
}

/** 다음 태스크까지 기다린다 — 실제 더블클릭의 두 누름은 서로 다른 태스크다. */
const nextTask = (ms = 20) => new Promise((resolve) => setTimeout(resolve, ms));

let active: ReturnType<typeof createLayoutTest> | null = null;

beforeEach(() => {
  (window as any).__templateApp = { getConfig: () => ({ templateId: 'test-template', locale: 'ko' }) };
});

afterEach(() => {
  active?.cleanup();
  active = null;
  vi.unstubAllGlobals();
  delete (window as any).__templateApp;
});

describe('방문자 통계 — 되돌릴 수 없는 실행 창의 연달아 누르기', () => {
  // @scenario screen=actions, state=normal, viewport=1440, locale=ko
  // @effects destructive_modal_ignores_a_second_press_while_running
  it.each(CASES)('$file 의 실행 단추를 응답 전에 한 번 더 눌러도 요청은 한 번만 나간다', async ({ file, button, flag, method, url, global }) => {
    const node = nodeById(loadLayout(`partials/admin_analytics/${file}`), button);
    const click = (node?.actions ?? []).find((a: any) => a.type === 'click');
    expect(click, `${button} 의 click 액션`).toBeTruthy();

    const registry = ComponentRegistry.getInstance();
    (registry as any).registry = {
      Div: { component: (({ children }: any) => <div>{children}</div>) as React.FC<any>, metadata: { name: 'Div', type: 'basic' } },
    };
    active = createLayoutTest(
      { version: '1.0.0', layout_name: 'test_analytics_modal_reentry', components: [{ id: 'root', type: 'basic', name: 'Div' }] } as any,
      { componentRegistry: registry, locale: 'ko', initialState: { _global: { ...global } } } as any,
    );
    await active.render();
    const held = holdFetch();

    // 첫 누름 — 응답은 붙잡혀 있고 화면은 다시 그려지지 않았다
    const first = active.triggerAction(click as any);
    await nextTask();
    expect(held.requests).toEqual([{ method, url }]);
    expect(active.getState()._global[flag], '첫 누름이 진행 표식을 세우지 않았다').toBe(true);

    // 두 번째 누름 — 진행 표식을 보고 물러나야 한다
    const second = active.triggerAction(click as any);
    await nextTask();
    expect(held.requests, '응답 전에 다시 누른 실행이 같은 요청을 한 번 더 보냈다').toHaveLength(1);

    held.release();
    await Promise.all([first, second]);
    await nextTask();

    // 끝나면 표식이 내려가 다음 실행을 받는다
    expect(active.getState()._global[flag]).toBe(false);
  });
});
