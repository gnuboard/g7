// e2e:allow 응답 순서가 뒤바뀌는 경우는 실제 엔진(ActionDispatcher)으로 레이아웃 동작을 돌려 덮는다. 복사 흐름 자체는 Playwright admin/board-copy-with-posts.spec.ts 가 덮는다.
/**
 * @file admin-board-copy-stale-response.test.ts
 * @description 게시판 복사 확인 창의 늦은 응답과 sync 복사 실패의 오류 상자
 *
 * - 게시판 A 의 규모를 기다리다 창을 닫고 B 를 열면, 늦게 온 A 의 응답은 버린다(건수가 섞이거나 [복사]가 일찍 풀리지 않는다).
 * - 큐 sync 에서 글 포함 복사가 실패하면 응답 `errors` 는 `{copy_failed: 사유 코드}` 다. 코드는 입력 오류 상자에 보이지 않는다.
 *
 * @vitest-environment jsdom
 * @scenario-manifest modules/_bundled/sirsoft-board/tests/scenarios/board-copy-with-posts.yaml
 */
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { ActionDispatcher } from '@core/template-engine/ActionDispatcher';
import { asArray } from '@core/template-engine/__tests__/utils/layoutShapeUtils';
import boardIndex from '../../../layouts/admin/admin_board_index.json';
import cardBody from '../../../layouts/admin/partials/admin_board_index/_board_card_body.json';
import boardForm from '../../../layouts/admin/admin_board_form.json';

type Node = Record<string, any>;

/** 조건에 맞는 객체를 모두 모은다 */
function collect(root: unknown, match: (node: Node) => boolean): Node[] {
  const out: Node[] = [];
  const walk = (node: unknown): void => {
    if (!node || typeof node !== 'object') return;
    if (!Array.isArray(node) && match(node as Node)) out.push(node as Node);
    Object.values(node as Node).forEach(walk);
  };
  walk(root);
  return out;
}

const tick = async (): Promise<void> => {
  for (let i = 0; i < 10; i++) await new Promise((done) => setTimeout(done, 0));
};

describe('복사 확인 창 — 앞 게시판의 늦은 규모 응답', () => {
  let dispatcher: ActionDispatcher;
  let globalState: Node;
  let pending: Record<string, (status: number, body: unknown) => void>;
  /** 보낸 순서대로의 응답 함수 — 같은 게시판을 두 번 조회하는 경우를 구별한다 */
  let calls: Array<(status: number, body: unknown) => void>;

  beforeEach(() => {
    globalState = {};
    pending = {};
    calls = [];
    dispatcher = new ActionDispatcher({ navigate: vi.fn() });
    dispatcher.setGlobalStateUpdater((updates: any) => {
      globalState = { ...globalState, ...(typeof updates === 'function' ? updates(globalState) : updates) };
    });
    (window as any).G7Core = { state: { get: () => globalState, getGlobal: () => globalState, getLocal: () => ({}) } };
    vi.stubGlobal(
      'fetch',
      vi.fn(
        (url: string) =>
          new Promise((resolve) => {
            const id = /boards\/(\d+)\/copy-summary/.exec(String(url))![1];
            pending[id] = (status, body) =>
              resolve(new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } }));
            calls.push(pending[id]);
          })
      )
    );
  });

  afterEach(() => {
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
    delete (window as any).G7Core;
  });

  const run = (action: Node): Promise<unknown> =>
    dispatcher.dispatchAction({ ...action, type: 'click' } as any, { data: { _local: {}, _global: globalState, $event: {} } } as any);

  /** 카드 메뉴 [복사] 처럼 창을 연다 */
  const open = async (id: number): Promise<void> => {
    const [reset] = collect(cardBody, (n) => n.handler === 'setState' && n.params?.boardCopy?.mode === 'settings');
    globalState = {
      ...globalState,
      modal_data: { id, abilities: { can_copy_with_posts: true } },
      boardCopy: { ...(globalState.boardCopy ?? {}), ...reset.params.boardCopy },
    };
  };

  /** 「설정과 글 데이터」를 고르는 두 자리(카드 누름·라디오 바뀜)의 동작 */
  const choosers = collect(
    boardIndex,
    (n) => n.handler === 'sequence' && asArray(n.actions).some((a: any) => String(a?.target ?? '').includes('/copy-summary'))
  );

  /**
   * @scenario mode=with_posts, ability=allowed, outcome=completed
   * @effects copy_modal_offers_two_modes
   */
  it('고르는 자리는 카드와 라디오 둘이다', () => {
    expect(choosers).toHaveLength(2);
  });

  /**
   * @scenario mode=with_posts, ability=allowed, outcome=completed
   * @effects copy_summary_ignores_stale_response
   */
  it.each([0, 1])('늦게 온 앞 게시판의 응답은 버리고 지금 게시판의 응답만 담는다 (자리 %i)', async (at) => {
    await open(1);
    void run(choosers[at]);
    await tick();
    await open(2);
    void run(choosers[at]);
    await tick();
    expect(Object.keys(pending)).toEqual(['1', '2']);

    pending['1'](200, { success: true, data: { posts: 999 } });
    await tick();
    expect(globalState.boardCopy).toMatchObject({ board_id: 2, summary: null, loading: true, error: false });

    pending['2'](200, { success: true, data: { posts: 3 } });
    await tick();
    expect(globalState.boardCopy).toMatchObject({ summary: { posts: 3 }, loading: false, error: false });
  });

  /**
   * @scenario mode=with_posts, ability=allowed, outcome=completed
   * @effects copy_summary_ignores_stale_response
   */
  it.each([0, 1])('앞 게시판의 응답이 나중에 와도, 실패로 와도 지금 창을 바꾸지 않는다 (자리 %i)', async (at) => {
    await open(1);
    void run(choosers[at]);
    await tick();
    await open(2);
    void run(choosers[at]);
    await tick();
    pending['2'](200, { success: true, data: { posts: 3 } });
    await tick();
    pending['1'](500, { success: false, message: 'x' });
    await tick();
    expect(globalState.boardCopy).toMatchObject({ summary: { posts: 3 }, loading: false, error: false });
  });

  /**
   * @scenario mode=with_posts, ability=allowed, outcome=failed
   * @effects copy_summary_ignores_stale_response
   */
  it('지금 게시판의 조회가 실패하면 실패로 표시한다', async () => {
    await open(1);
    void run(choosers[0]);
    await tick();
    pending['1'](500, { success: false, message: 'x' });
    await tick();
    expect(globalState.boardCopy).toMatchObject({ summary: null, loading: false, error: true });
  });

  /**
   * @scenario mode=with_posts, ability=allowed, outcome=completed
   * @effects copy_summary_ignores_stale_response
   */
  it.each([
    [0, 'first'],
    [1, 'first'],
    [0, 'last'],
    [1, 'last'],
  ])('같은 게시판을 다시 골라 조회가 둘이면 실패가 언제 와도 성공한 건수만 보인다 (자리 %i, 실패 %s)', async (at, failure) => {
    await open(1);
    void run(choosers[at]);
    await tick();
    await open(1);
    void run(choosers[at]);
    await tick();
    expect(calls).toHaveLength(2);

    const fail = () => calls[0](500, { success: false, message: 'x' });
    const succeed = () => calls[1](200, { success: true, data: { posts: 3 } });
    for (const respond of failure === 'first' ? [fail, succeed] : [succeed, fail]) {
      respond();
      await tick();
    }
    expect(globalState.boardCopy).toMatchObject({ summary: { posts: 3 }, loading: false, error: false });
  });
});

describe('게시판 추가 화면 — sync 복사 실패', () => {
  /**
   * @scenario mode=with_posts, ability=allowed, outcome=failed
   * @effects copy_failure_code_not_shown_in_error_box
   */
  it('사유 코드는 입력 오류 상자에 담지 않고, 입력 오류는 그대로 담는다', () => {
    const [save] = collect(boardForm, (n) => n.handler === 'apiCall' && String(n.params?.method ?? '').includes("'PUT' : 'POST'"));
    const [fail] = collect(save.onError, (n) => n.handler === 'setState');
    const errors = (value: unknown): unknown =>
      new Function('error', `return (${fail.params.errors.replace(/^\{\{|\}\}$/g, '')});`)({ errors: value });
    expect(errors({ copy_failed: 'copy_error' })).toBeNull();
    expect(errors({ slug: ['이미 있습니다'] })).toEqual({ slug: ['이미 있습니다'] });
    expect(errors(undefined)).toBeUndefined();
    const [toast] = collect(save.onError, (n) => n.handler === 'toast');
    expect(toast.params.message, '사유 문장은 토스트가 보인다').toBe('{{error.message}}');
  });
});
