/**
 * navigateBack 의 대체 경로(fallbackPath) — 앱 안에 이전 화면이 없으면 목록으로
 *
 * 관리자 폼·상세의 「취소」「뒤로」가 `history.back()` 만 부르면, 북마크·메일 링크·새 탭으로 바로 연 화면에서는 사이트 밖(이전 사이트)
 * 이나 빈 탭으로 나간다. `fallbackPath` 를 주면 앱 안 이전 화면이 없을 때 그 경로로 이동한다.
 *
 * - 판정: Navigation API 가 있으면 이전 항목이 같은 출처·앱 마운트 안인지, 없으면 라우터가 히스토리 항목에 적은 앱 안 깊이(`g7Depth`).
 * - fallbackPath 를 주지 않으면 종전 그대로 `history.back()` 이다.
 * - 실제 Router·ActionDispatcher 를 쓴다(손으로 상태를 채우지 않는다).
 */

import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { cleanup } from '@testing-library/react';
import { ComponentRegistry } from '../ComponentRegistry';
import { DataBindingEngine } from '../DataBindingEngine';
import { TranslationEngine, TranslationContext } from '../TranslationEngine';
import { ActionDispatcher } from '../ActionDispatcher';
import { initializeG7CoreGlobals } from '../G7CoreGlobals';
import { Router } from '../../routing/Router';
import { resetLeaveGuardForTests } from '../../routing/LeaveGuard';
import { resetUnloadGuardForTesting } from '../networkResilience';

vi.mock('../ResponsiveManager', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../ResponsiveManager')>();
  return {
    ...actual,
    responsiveManager: {
      getWidth: vi.fn(() => 1440),
      subscribe: vi.fn(() => () => {}),
      getMatchingKey: vi.fn(() => null),
      parseRange: vi.fn(() => null),
    },
  };
});

vi.mock('../../auth/AuthManager', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../../auth/AuthManager')>();
  return {
    ...actual,
    AuthManager: {
      ...(actual as any).AuthManager,
      getInstance: vi.fn(() => ({
        isAuthenticated: () => true,
        getAuthType: () => 'user',
        checkAuth: vi.fn(async () => true),
        getConfig: vi.fn(() => ({})),
      })),
    },
  };
});

let globalState: Record<string, any>;
let storeA: Record<string, any>;
let dispatcher: ActionDispatcher;
let bindingEngine: DataBindingEngine;
let translationEngine: TranslationEngine;
let translationContext: TranslationContext;
let layoutJson: any;
let router: Router;
let routeChange: ReturnType<typeof vi.fn>;
let confirmSpy: ReturnType<typeof vi.spyOn>;
let originalG7Core: any;
let backSpy: ReturnType<typeof vi.spyOn>;

const flush = async (): Promise<void> => {
  for (let i = 0; i < 6; i++) {
    await Promise.resolve();
  }
};

const setStateA = (updates: any): void => {
  const next = typeof updates === 'function' ? updates(storeA) : updates;
  const { __mergeMode: _m, __setStateId: _s, ...clean } = next || {};
  storeA = { ...storeA, ...clean };
};

/** 액션 하나를 실제 createHandler 로 실행한다 */
const run = async (action: any): Promise<void> => {
  const handler = dispatcher.createHandler(
    action,
    { _local: globalState._local, _global: globalState },
    { state: storeA, setState: setStateA }
  );
  await handler(new Event('click'));
  await flush();
};

beforeEach(() => {
  resetLeaveGuardForTests();
  window.history.replaceState({}, '', '/board/free/write');
  globalState = { _local: {} };
  storeA = {};
  layoutJson = {
    layout_name: 'board/form',
    meta: { leave_guard: '{{_local.hasChanges === true}}' },
    components: [],
  };

  originalG7Core = (window as any).G7Core;
  delete (window as any).G7Core;

  const registry = ComponentRegistry.getInstance();
  (registry as any).registry = {};
  bindingEngine = new DataBindingEngine();
  translationEngine = new TranslationEngine();
  translationContext = { templateId: 'test-template', locale: 'ko' };

  (window as any).__templateApp = {
    getGlobalState: () => globalState,
    setGlobalState: (updates: any) => {
      globalState = { ...globalState, ...updates };
    },
  };
  (window as any).__g7PendingLocalState = null;
  (window as any).__g7ForcedLocalFields = undefined;
  (window as any).__g7SetLocalOverrideKeys = undefined;
  (window as any).__g7SequenceLocalSync = undefined;
  (window as any).__g7LastSetLocalSnapshot = undefined;
  (window as any).__g7LayoutContextStack = [];

  initializeG7CoreGlobals({
    getState: vi.fn(() => ({
      translationEngine,
      translationContext,
      bindingEngine,
      templateMetadata: { locales: ['ko'] },
      actionDispatcher: dispatcher,
      currentLayoutJson: layoutJson,
      currentDataContext: { route: { slug: 'free' }, query: {}, _global: globalState, _local: globalState._local },
    })) as any,
    transitionManager: { getIsPending: vi.fn(() => false), subscribe: vi.fn(() => () => {}) },
    responsiveManager: {},
    webSocketManager: {
      subscribe: vi.fn(() => 's'),
      unsubscribe: vi.fn(),
      leaveChannel: vi.fn(),
      disconnect: vi.fn(),
      isInitialized: vi.fn(() => true),
      getSubscriptionCount: vi.fn(() => 0),
    },
  } as any);

  router = new Router('sirsoft-basic');
  router.setRoutes([
    { path: '/board/:slug/write', layout: 'board/form' },
    { path: '/board/:slug', layout: 'board/index' },
  ]);
  routeChange = vi.fn();
  router.on('routeChange', routeChange as any);

  // 실제 TemplateApp 처럼 옵션을 버리는 래퍼를 문맥에 넣는다
  dispatcher = new ActionDispatcher({ navigate: (path: string) => router.navigate(path) } as any);
  dispatcher.setGlobalStateUpdater((updates: any) => {
    (window as any).__templateApp.setGlobalState(updates);
  });

  confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(false);
  backSpy = vi.spyOn(window.history, 'back').mockImplementation(() => {});
  delete (window as any).navigation;
});

afterEach(() => {
  delete (window as any).navigation;
  window.removeEventListener('popstate', (router as any).handlePopState);
  cleanup();
  vi.restoreAllMocks();
  vi.useRealTimers();
  resetLeaveGuardForTests();
  resetUnloadGuardForTesting();
  delete (window as any).__templateApp;
  delete (window as any).__g7PendingLocalState;
  delete (window as any).__g7ForcedLocalFields;
  delete (window as any).__g7SetLocalOverrideKeys;
  delete (window as any).__g7SequenceLocalSync;
  delete (window as any).__g7LastSetLocalSnapshot;
  (window as any).__g7LayoutContextStack = [];
  if (originalG7Core === undefined) delete (window as any).G7Core;
  else (window as any).G7Core = originalG7Core;
});


/** Navigation API 흉내 — 이전 항목 주소 목록과 지금 위치 */
const fakeNavigation = (urls: string[], index: number): void => {
  (window as any).navigation = {
    canGoBack: index > 0,
    currentEntry: { index, url: urls[index] },
    entries: () => urls.map((url, i) => ({ url, index: i })),
  };
};

describe('navigateBack fallback — 앱 안 이전 화면이 없으면 대체 경로로', () => {
  // @scenario entry=direct, fallback=given
  // @effects direct_entry_goes_to_fallback
  it('바로 연 화면(라우터 이동 기록 없음)에서는 history.back 대신 fallback 으로 이동한다', async () => {
    await run({ handler: 'navigateBack', params: { fallbackPath: '/board/free' } });

    expect(backSpy).not.toHaveBeenCalled();
    expect(routeChange).toHaveBeenCalledTimes(1);
    expect(window.location.pathname).toBe('/board/free');
  });

  // @scenario entry=in_app, fallback=given
  // @effects in_app_entry_goes_back
  it('앱 안에서 이동해 온 화면에서는 종전처럼 history.back 한다', async () => {
    await router.navigate('/board/free/write');
    await flush();
    routeChange.mockClear();

    await run({ handler: 'navigateBack', params: { fallbackPath: '/board/free' } });

    expect(backSpy).toHaveBeenCalledTimes(1);
    expect(routeChange).not.toHaveBeenCalled();
  });

  // @scenario entry=direct, fallback=none
  // @effects no_fallback_keeps_history_back
  it('fallbackPath 를 주지 않으면 바로 연 화면에서도 종전처럼 history.back 한다', async () => {
    await run({ handler: 'navigateBack', params: {} });

    expect(backSpy).toHaveBeenCalledTimes(1);
    expect(routeChange).not.toHaveBeenCalled();
  });

  // @scenario entry=navigation_api, fallback=given
  // @effects navigation_api_judges_previous_entry
  it('Navigation API 가 있으면 이전 항목이 같은 출처·앱 안일 때만 뒤로 가고, 없거나 다른 출처면 fallback 으로 간다', async () => {
    const origin = window.location.origin;

    fakeNavigation([origin + '/board/free/write'], 0);
    await run({ handler: 'navigateBack', params: { fallbackPath: '/board/free' } });
    expect(backSpy).not.toHaveBeenCalled();
    expect(routeChange).toHaveBeenCalledTimes(1);

    window.history.replaceState({}, '', '/board/free/write');
    routeChange.mockClear();
    fakeNavigation(['https://other.example/x', origin + '/board/free/write'], 1);
    await run({ handler: 'navigateBack', params: { fallbackPath: '/board/free' } });
    expect(backSpy).not.toHaveBeenCalled();
    expect(routeChange).toHaveBeenCalledTimes(1);

    window.history.replaceState({}, '', '/board/free/write');
    routeChange.mockClear();
    fakeNavigation([origin + '/board/free', origin + '/board/free/write'], 1);
    await run({ handler: 'navigateBack', params: { fallbackPath: '/board/free' } });
    expect(backSpy).toHaveBeenCalledTimes(1);
    expect(routeChange).not.toHaveBeenCalled();
  });

  // @scenario entry=direct, fallback=given
  // @effects fallback_respects_bypass_leave_guard
  it('bypassLeaveGuard 와 함께 쓰면 fallback 이동도 이탈 가드를 묻지 않는다 — 없으면 묻는다', async () => {
    await run({ handler: 'setState', params: { target: '_local', hasChanges: true } });

    await run({ handler: 'navigateBack', params: { fallbackPath: '/board/free' } });
    expect(confirmSpy).toHaveBeenCalledTimes(1);
    expect(routeChange).not.toHaveBeenCalled();

    confirmSpy.mockClear();
    await run({ handler: 'navigateBack', params: { fallbackPath: '/board/free', bypassLeaveGuard: true } });
    expect(confirmSpy).not.toHaveBeenCalled();
    expect(routeChange).toHaveBeenCalledTimes(1);
  });
  // @scenario entry=in_app, fallback=given
  // @effects router_push_records_depth
  it('라우터 이동마다 히스토리 항목에 앱 안 깊이를 1씩 늘려 적는다(바로 연 첫 항목은 0)', async () => {
    expect(window.history.state?.g7Depth).toBeUndefined();
    await router.navigate('/board/free');
    await flush();
    expect(window.history.state.g7Depth).toBe(1);
    await router.navigate('/board/free/write');
    await flush();
    expect(window.history.state.g7Depth).toBe(2);
  });
  // @scenario entry=in_app, fallback=given
  // @effects same_screen_replace_keeps_depth
  it('같은 화면 쿼리 갱신(replaceUrl)은 앱 안 깊이를 지우지 않아, 그 뒤 뒤로가기도 history.back 이다', async () => {
    await router.navigate('/board/free');
    await flush();
    await run({ handler: 'replaceUrl', params: { path: '/board/free?page=2' } });
    expect(window.location.search).toBe('?page=2');
    expect(window.history.state.g7Depth).toBe(1);
    routeChange.mockClear();

    await run({ handler: 'navigateBack', params: { fallbackPath: '/board/free' } });

    expect(backSpy).toHaveBeenCalledTimes(1);
    expect(routeChange).not.toHaveBeenCalled();
  });
});
