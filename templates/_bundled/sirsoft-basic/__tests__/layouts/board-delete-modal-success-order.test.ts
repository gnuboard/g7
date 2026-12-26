/**
 * @file board-delete-modal-success-order.test.ts
 * @description 게시판 공용 삭제 창 — 성공 처리가 대상 종류(글·댓글)를 읽은 뒤에 창 상태를 비운다
 *
 * 이 창은 글 삭제와 댓글 삭제가 함께 쓴다. 여는 쪽이 `_global.deleteModal` 에 대상 종류·삭제 주소를 담고,
 * 성공 처리가 그 종류로 안내 문구(댓글/게시글 삭제)·다시 부르기(댓글)·목록 이동(글)을 고른다.
 * 종전에는 성공 처리 맨 앞에서 `_global.deleteModal` 을 비워, 댓글을 지워도 「게시글이 삭제되었습니다」가 떴다.
 *
 * 구운 레이아웃 JSON 의 성공 처리를 실제 ActionDispatcher 로 돌린다.
 *
 * @vitest-environment jsdom
 * @scenario-manifest tests/scenarios/board-delete-modal-success-order.yaml
 */

import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { ActionDispatcher } from '@core/template-engine/ActionDispatcher';

type Node = Record<string, any>;

const FILE = path.resolve(__dirname, '../../layouts/partials/board/show/modals/_modal_delete.json');

/** 노드 아래의 모든 객체를 훑는다 */
function walk(node: unknown, visit: (found: Node) => void): void {
  if (!node || typeof node !== 'object') return;
  if (!Array.isArray(node)) visit(node as Node);
  for (const value of Object.values(node as Node)) walk(value, visit);
}

/** 삭제 요청 노드 */
function deleteRequest(): Node {
  const layout = JSON.parse(fs.readFileSync(FILE, 'utf8'));
  let found: Node | undefined;
  walk(layout, (node) => {
    if (node.handler === 'apiCall' && node.params?.method === 'DELETE') found = node;
  });
  if (!found) throw new Error('삭제 요청 노드를 찾지 못했다');
  return found;
}

describe('게시판 공용 삭제 창 — 성공 처리 순서', () => {
  let dispatcher: ActionDispatcher;
  let globalState: Record<string, any>;
  let localState: Record<string, any>;
  let navigate: ReturnType<typeof vi.fn>;
  let refetch: ReturnType<typeof vi.fn>;

  beforeEach(() => {
    localState = {};
    navigate = vi.fn();
    refetch = vi.fn().mockResolvedValue(undefined);
    dispatcher = new ActionDispatcher({ navigate });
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
      dataSource: { refetch },
    };
    (window as any).__templateApp = { getRouter: () => ({ match: () => ({ route: {} }) }) };
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(JSON.stringify({ success: true, message: 'ok' }), { status: 200 })
    );
  });

  afterEach(() => {
    vi.restoreAllMocks();
    delete (window as any).__templateApp;
    delete (window as any).G7Core;
  });

  const run = async (type: 'comment' | 'post') => {
    const endpoint =
      type === 'comment'
        ? '/api/modules/sirsoft-board/boards/free/posts/1/comments/9'
        : '/api/modules/sirsoft-board/boards/free/posts/1';
    globalState = { toasts: [], modalStack: ['board_delete_modal'], deleteModal: { type, isGuest: false, apiEndpoint: endpoint } };
    const request = deleteRequest();
    await dispatcher.dispatchAction({ type: 'click', ...request } as any, {
      data: { _local: {}, _global: globalState, route: { slug: 'free', id: '1' } },
    } as any);
    await new Promise((resolve) => setTimeout(resolve, 0));
  };

  const toastMessages = () => (globalState.toasts ?? []).map((toast: Node) => String(toast.message));

  /**
   * @scenario target_type=comment
   * @effects comment_toast_refetch_no_navigate
   */
  it('댓글을 지우면 댓글 삭제 안내를 띄우고 글을 다시 부르며 목록으로 나가지 않는다', async () => {
    await run('comment');
    const messages = toastMessages();
    expect(messages.length).toBe(1);
    expect(messages[0]).toMatch(/comment_deleted|댓글이 삭제/);
    expect(messages[0]).not.toMatch(/post_deleted|게시글이 삭제/);
    expect(refetch).toHaveBeenCalledWith('post', expect.anything());
    expect(navigate).not.toHaveBeenCalled();
  });

  /**
   * @scenario target_type=post
   * @effects post_toast_navigate_list
   */
  it('글을 지우면 게시글 삭제 안내를 띄우고 게시판 목록으로 나간다', async () => {
    await run('post');
    const messages = toastMessages();
    expect(messages.length).toBe(1);
    expect(messages[0]).toMatch(/post_deleted|게시글이 삭제/);
    expect(refetch).not.toHaveBeenCalled();
    expect(navigate).toHaveBeenCalled();
  });

  /**
   * @scenario target_type=comment
   * @scenario target_type=post
   * @effects delete_modal_state_cleared_after_success
   */
  it.each(['comment', 'post'] as const)('%s — 성공 처리가 끝나면 창 상태를 비운다(다음에 열 때 앞 대상이 남지 않는다)', async (type) => {
    await run(type);
    expect(globalState.deleteModal ?? null).toBeNull();
  });

  /**
   * @scenario target_type=comment
   * @effects clear_runs_after_type_readers
   */
  it('창 상태 비우기는 대상 종류를 읽는 동작(안내·다시 부르기·이동)보다 뒤에 있다', () => {
    const steps: Node[] = deleteRequest().onSuccess;
    const clearAt = steps.findIndex((step) => step.handler === 'setState' && step.params?.target === 'global' && 'deleteModal' in step.params);
    const readers = steps
      .map((step, index) => ({ index, text: JSON.stringify(step) }))
      .filter((entry) => entry.index !== clearAt && entry.text.includes('_global.deleteModal'));
    expect(clearAt).toBeGreaterThan(-1);
    expect(readers.length).toBeGreaterThan(0);
    for (const reader of readers) expect(reader.index).toBeLessThan(clearAt);
  });
});
