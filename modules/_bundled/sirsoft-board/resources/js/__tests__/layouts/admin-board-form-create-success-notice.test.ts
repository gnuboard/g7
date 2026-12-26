/**
 * @file admin-board-form-create-success-notice.test.ts
 * @description 관리자 게시판 생성 — 저장 직후 편집 화면에서 「생성되었습니다」 안내가 보인다
 *
 * 새 게시판 저장은 발급된 slug 의 편집 화면으로 **전체 이동**한다(open-window `_self`). 전체 이동은 의도다 —
 * 새로 만든 게시판의 관리자·스텝 역할이 권한 탭 역할 목록에 바로 보이려면 화면을 새로 받아야 한다.
 * 그런데 종전에는 성공 처리가 이동 직전에 토스트를 띄워, 그 토스트가 그려지기 전에 화면이 바뀌어 안내가 한 번도 보이지 않았다
 * (브라우저 실측 캠페인 2026-12-18: POST 201 뒤 4초 동안 안내 0회, 편집 화면 착지).
 *
 * 고친 모양: 착지 주소에 표식(`?created=1`)을 싣고, 편집 화면 init 이 그 표식을 보면 생성 안내를 띄운 뒤 주소에서 표식을 지운다
 * (새로고침·공유한 주소에서 다시 뜨지 않게). 수정 저장(PUT)은 그 자리에 머물러 종전처럼 바로 안내한다.
 *
 * @vitest-environment jsdom
 * @scenario-manifest modules/_bundled/sirsoft-board/tests/scenarios/admin-board-form-create-success-notice.yaml
 */

import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { ActionDispatcher } from '@core/template-engine/ActionDispatcher';
import boardForm from '../../../layouts/admin/admin_board_form.json';

type Node = Record<string, any>;

/** 노드 아래의 모든 객체를 훑는다 */
function walk(node: unknown, visit: (found: Node) => void): void {
  if (!node || typeof node !== 'object') return;
  if (!Array.isArray(node)) visit(node as Node);
  for (const value of Object.values(node as Node)) walk(value, visit);
}

/** 저장 단추의 게시판 저장 요청(POST/PUT 을 route.slug 로 가르는 것) */
function saveRequest(): Node {
  let found: Node | undefined;
  walk(boardForm, (node) => {
    if (node.handler === 'apiCall' && typeof node.params?.method === 'string' && node.params.method.includes("'PUT' : 'POST'")) found = node;
  });
  if (!found) throw new Error('게시판 저장 요청을 찾지 못했다');
  return found;
}

const list = (value: unknown): Node[] => (value === undefined || value === null ? [] : Array.isArray(value) ? value : [value]) as Node[];

describe('관리자 게시판 생성 — 저장 직후 안내', () => {
  /**
   * @scenario step=save_redirect
   * @effects create_redirect_carries_created_flag
   */
  it('생성 저장의 전체 이동은 착지 주소에 생성 표식을 싣고, 이동 직전 토스트는 생성 때 띄우지 않는다', () => {
    const steps = list(saveRequest().onSuccess);
    const move = steps.find((step) => step.handler === 'openWindow');
    expect(move?.params?.target).toBe('_self');
    expect(String(move?.params?.path)).toContain('/edit?created=1');
    expect(move?.if).toBe('{{!route?.slug}}');
    // 이동 직전 토스트는 수정 저장일 때만 — 생성 때 띄우면 이동에 지워진다
    for (const toast of steps.filter((step) => step.handler === 'toast')) {
      expect(toast.if, '생성 때 도는 토스트').toBe('{{!!route?.slug}}');
    }
  });

  describe('편집 화면 init', () => {
    let dispatcher: ActionDispatcher;
    let globalState: Record<string, any>;
    let localState: Record<string, any>;
    let replaceState: ReturnType<typeof vi.spyOn>;

    beforeEach(() => {
      globalState = { toasts: [] };
      localState = {};
      dispatcher = new ActionDispatcher({ navigate: vi.fn() });
      dispatcher.setGlobalStateUpdater((updates: any) => {
        const next = typeof updates === 'function' ? updates(globalState) : updates;
        globalState = { ...globalState, ...next };
      });
      (window as any).G7Core = {
        state: {
          get: () => globalState,
          getLocal: () => localState,
          setLocal: (updates: Record<string, any>) => {
            localState = { ...localState, ...updates };
          },
        },
      };
      replaceState = vi.spyOn(window.history, 'replaceState');
    });

    afterEach(() => {
      vi.restoreAllMocks();
      delete (window as any).G7Core;
    });

    const runInit = async (query: Record<string, string>) => {
      const context = { data: { _local: {}, _global: globalState, route: { slug: 'campaign-x' }, query } } as any;
      for (const action of list((boardForm as Node).init_actions)) {
        await dispatcher.dispatchAction({ type: 'init', ...action } as any, context);
      }
    };

    /**
     * @scenario step=landing_with_flag
     * @effects create_success_toast_on_edit_landing, created_flag_removed_from_url
     */
    it('?created=1 로 들어오면 생성 완료 안내를 띄우고 주소에서 표식만 지운다(다른 쿼리는 남는다)', async () => {
      window.history.pushState(null, '', '/admin/boards/campaign-x/edit?created=1&tab=permissions');
      await runInit({ created: '1', tab: 'permissions' });
      const messages = (globalState.toasts ?? []).map((toast: Node) => String(toast.message));
      expect(messages).toEqual([expect.stringMatching(/create_success|생성되었습니다/)]);
      const urls = replaceState.mock.calls.map((call) => String(call[2]));
      expect(urls).toContain('/admin/boards/campaign-x/edit?tab=permissions');
      expect(urls.some((url) => url.includes('created='))).toBe(false);
      window.history.pushState(null, '', '/');
    });

    /**
     * @scenario step=landing_without_flag
     * @effects no_toast_without_flag
     */
    it('표식 없이 들어오면(새로고침·목록에서 진입) 안내도 주소 정리도 없다', async () => {
      await runInit({});
      expect(globalState.toasts ?? []).toEqual([]);
      expect(replaceState).not.toHaveBeenCalled();
    });
  });
});
