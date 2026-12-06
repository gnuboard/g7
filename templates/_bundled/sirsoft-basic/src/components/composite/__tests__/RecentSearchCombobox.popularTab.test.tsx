/**
 * RecentSearchCombobox — 펼침 목록의 「인기검색어」 탭
 *
 * 검색창 펼침 목록을 「최근 검색어」와 「인기검색어」 두 탭으로 가른 변경(제품 결정 2026-12-04)을 잠근다.
 * 최근 검색어 쪽은 실제 엔진 런타임(`installSearchHistoryRuntime`)을 그대로 쓰고 — 그래야 인기검색어를
 * 눌러 검색한 말이 내 기록에 남는지를 가짜 저장소가 아니라 실물로 볼 수 있다 — 인기검색어는 레이아웃
 * 데이터소스가 넘기는 값이라 props 로 준다.
 *
 * 검증: 탭 유무 판정(배열을 줄 때만 생긴다)·기본 선택은 최근 검색어·탭 전환·항목을 누르면 검색과 기록이
 * 함께 일어난다·0건 문구·순위와 회수 표시·최근 검색어를 쓸 수 없어도 인기검색어만으로 펼친다·
 * ←→ 키 탭 이동·Delete 는 인기검색어 항목을 지우지 않는다·tablist/tab/tabpanel 과 listbox 의 aria.
 */

import React from 'react';
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@core/api/ApiClient', () => ({
  getApiClient: vi.fn(() => ({ getToken: vi.fn(() => null), get: vi.fn() })),
}));

vi.mock('@core/auth/AuthManager', () => ({
  AuthManager: {
    getInstance: vi.fn(() => ({ on: vi.fn(() => () => {}), getState: vi.fn(() => ({ isAuthenticated: false })) })),
  },
}));

import {
  SEARCH_HISTORY_CHANGED_EVENT,
  SEARCH_HISTORY_STORAGE_KEY,
  getSearchHistoryRuntime,
  installSearchHistoryRuntime,
  resetSearchHistoryRuntime,
} from '@core/searchHistory';

import { RecentSearchCombobox } from '../RecentSearchCombobox';

const TEXT: Record<string, string> = {
  'search.history.title': '최근 검색어',
  'search.history.empty': '최근 검색어가 없습니다.',
  'search.history.loading': '불러오는 중',
  'search.history.delete': '검색어 삭제: {{keyword}}',
  'search.history.clear_all': '전체 삭제',
  'search.history.auto_save_off': '자동 저장 끄기',
  'search.history.auto_save_on': '자동 저장 켜기',
  'search.history.auto_save_off_notice': '검색어 자동 저장이 꺼져 있습니다.',
  'user.popular_searches.title': '인기검색어',
  'user.popular_searches.rank': '순위',
  'user.popular_searches.count': '검색 횟수',
  'user.popular_searches.empty': '아직 검색 기록이 없습니다.',
  'search.button': '검색',
};

/** 공개 인기검색어 API 가 보내는 모양 그대로 */
const TERMS = [
  { keyword: '그누보드', count: 1234 },
  { keyword: '게시판 스킨', count: 12 },
  { keyword: '결제 연동', count: 3 },
];

/** 아주 작은 컴포넌트 이벤트 버스 (엔진 G7Core.componentEvent 와 같은 on/emit) */
function createComponentEvent() {
  const listeners = new Map<string, Set<(data: unknown) => void>>();

  return {
    on(event: string, fn: (data: unknown) => void) {
      if (!listeners.has(event)) listeners.set(event, new Set());
      listeners.get(event)!.add(fn);

      return () => listeners.get(event)?.delete(fn);
    },
    emit(event: string, data: unknown) {
      listeners.get(event)?.forEach((fn) => fn(data));
    },
  };
}

/** 엔진 `G7Core.useSearchHistory` 와 같은 계약의 연결 훅 — 실제 런타임의 스냅숏을 읽고 변경 알림에 다시 읽는다. */
function useRuntimeSearchHistory(scope: string) {
  const runtime = getSearchHistoryRuntime()!;
  const [state, setState] = React.useState(() => runtime.getSnapshot(scope));
  React.useEffect(() => {
    let alive = true;
    void runtime.list(scope).then((next: ReturnType<typeof runtime.getSnapshot>) => alive && setState(next));
    const off = (window as any).G7Core.componentEvent.on(SEARCH_HISTORY_CHANGED_EVENT, (change: { scope: string | null }) => {
      if (change?.scope && change.scope !== scope) return;
      if (alive) setState(runtime.getSnapshot(scope));
    });

    return () => {
      alive = false;
      off();
    };
  }, [scope]);

  return {
    ...state,
    record: (keyword: string) => runtime.record(scope, keyword),
    remove: (target: any) => runtime.remove(scope, target),
    clear: () => runtime.clear(scope),
    setAutoSave: (on: boolean) => runtime.setAutoSave(on),
    refresh: async () => undefined,
  };
}

/** 비회원 저장소에 미리 넣는다 (최신순) */
function seed(keywords: string[], autoSave = true) {
  const now = 1_793_740_000_000;
  window.localStorage.setItem(
    SEARCH_HISTORY_STORAGE_KEY,
    JSON.stringify({ v: 1, autoSave, items: { 'core.site': keywords.map((k, i) => ({ k, t: now - i * 1000 })) } }),
  );
}

/** 저장된 core.site 검색어 (최신순) */
function storedKeywords(): string[] {
  const raw = window.localStorage.getItem(SEARCH_HISTORY_STORAGE_KEY);
  const parsed = raw ? JSON.parse(raw) : { items: {} };

  return (parsed.items?.['core.site'] ?? []).map((i: { k: string }) => i.k);
}

/** 비동기 기록·변경 알림이 반영될 때까지 */
async function flush() {
  await act(async () => {
    await new Promise((resolve) => setTimeout(resolve, 0));
  });
}

function input(): HTMLInputElement {
  return screen.getByRole('combobox') as HTMLInputElement;
}

async function focusInput(el: HTMLInputElement = input()) {
  await act(async () => {
    el.focus();
  });
}

function panel(): HTMLElement {
  return screen.getByTestId('recent-search-panel');
}

function tabNames(): string[] {
  return screen.queryAllByRole('tab').map((t) => `${t.textContent?.trim()}:${t.getAttribute('aria-selected')}`);
}

describe('RecentSearchCombobox — 인기검색어 탭', () => {
  beforeEach(() => {
    window.localStorage.clear();
    const componentEvent = createComponentEvent();
    (window as any).G7Core = {
      t: (key: string, params?: Record<string, string>) =>
        Object.entries(params ?? {}).reduce((s, [k, v]) => s.split(`{{${k}}}`).join(v), TEXT[key] ?? key),
      componentEvent,
      useSearchHistory: useRuntimeSearchHistory,
    };
    installSearchHistoryRuntime({
      getScopes: () => ({ 'core.site': { max_count: 10 } }),
      api: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() } as any,
      storage: window.localStorage,
      emit: (change: unknown) => componentEvent.emit(SEARCH_HISTORY_CHANGED_EVENT, change),
      onAuthChange: () => () => {},
      getAuthState: () => ({ isAuthenticated: false }),
    });
  });

  afterEach(() => {
    resetSearchHistoryRuntime();
    window.localStorage.clear();
    delete (window as any).G7Core;
  });

  /**
   * @scenario aspect=search_tab
   * @effects popular_tab_absent_without_terms
   */
  it('목록을 주지 않으면 탭이 없다 — 지금까지의 최근 검색어 전용 검색창 그대로다', async () => {
    seed(['침낭']);
    render(<RecentSearchCombobox placeholder="검색" />);
    await focusInput();

    expect(screen.queryByTestId('search-panel-tabs')).toBeNull();
    expect(tabNames()).toEqual([]);
    expect(within(panel()).getByText('최근 검색어')).toBeTruthy();
  });

  /**
   * @scenario aspect=search_tab
   * @effects popular_tab_present_with_terms, popular_tab_defaults_to_recent
   */
  it('목록을 주면 탭이 생기고 처음에는 「최근 검색어」가 선택돼 있다', async () => {
    seed(['침낭']);
    render(<RecentSearchCombobox placeholder="검색" popularTerms={TERMS} />);
    await focusInput();

    expect(screen.getByTestId('search-panel-tabs')).toBeTruthy();
    expect(tabNames()).toEqual(['최근 검색어:true', '인기검색어:false']);
    // 최근 검색어가 보이고 인기검색어 항목은 아직 그려지지 않는다
    expect(within(panel()).getByText('침낭')).toBeTruthy();
    expect(screen.queryByTestId('search-popular-keyword')).toBeNull();
  });

  /**
   * @scenario aspect=search_tab
   * @effects popular_tab_empty_list_still_shows_tab
   */
  it('인기검색어가 0건이어도 탭은 생기고, 그 탭에는 0건 문구가 선다', async () => {
    seed(['침낭']);
    render(<RecentSearchCombobox placeholder="검색" popularTerms={[]} />);
    await focusInput();

    expect(screen.getByTestId('search-panel-tabs')).toBeTruthy();

    await act(async () => {
      fireEvent.click(screen.getByTestId('search-tab-popular'));
    });

    expect(screen.getByTestId('search-popular-empty').textContent).toBe('아직 검색 기록이 없습니다.');
    expect(screen.queryByTestId('search-popular-keyword')).toBeNull();
  });

  /**
   * @scenario aspect=search_tab
   * @effects popular_tab_switch_shows_rank_keyword_count
   */
  it('탭을 바꾸면 순위·검색어·회수가 많이 찾은 순으로 선다', async () => {
    seed(['침낭']);
    render(<RecentSearchCombobox placeholder="검색" popularTerms={TERMS} />);
    await focusInput();

    await act(async () => {
      fireEvent.click(screen.getByTestId('search-tab-popular'));
    });

    expect(tabNames()).toEqual(['최근 검색어:false', '인기검색어:true']);

    const ranks = screen.getAllByTestId('search-popular-rank').map((e) => e.textContent);
    const keywords = screen.getAllByTestId('search-popular-keyword').map((e) => e.textContent);
    const counts = screen.getAllByTestId('search-popular-count').map((e) => e.textContent);

    expect(ranks).toEqual(['1', '2', '3']);
    expect(keywords).toEqual(['그누보드', '게시판 스킨', '결제 연동']);
    // 네 자리 수는 자릿점을 찍는다 — 1234 가 아니라 1,234
    expect(counts).toEqual(['1,234', '12', '3']);
    // 최근 검색어 쪽은 더는 그려지지 않는다(한 번에 한 탭)
    expect(within(panel()).queryByText('침낭')).toBeNull();
  });

  /**
   * @scenario aspect=search_tab
   * @effects popular_item_searches_and_records
   */
  it('인기검색어 항목을 누르면 그 말로 검색하고 내 최근 검색어에도 남는다', async () => {
    seed(['침낭']);
    const onSearch = vi.fn();
    render(<RecentSearchCombobox placeholder="검색" popularTerms={TERMS} onSearch={onSearch} />);
    await focusInput();

    await act(async () => {
      fireEvent.click(screen.getByTestId('search-tab-popular'));
    });
    await act(async () => {
      fireEvent.click(screen.getAllByRole('option')[1]);
    });
    await flush();

    expect(onSearch).toHaveBeenCalledTimes(1);
    expect(onSearch).toHaveBeenCalledWith('게시판 스킨');
    // 직접 쳐서 검색한 것과 같이 기록된다 — 가장 앞에 선다
    expect(storedKeywords()[0]).toBe('게시판 스킨');
  });

  /**
   * @scenario aspect=search_tab
   * @effects popular_tab_arrow_keys_switch_tabs
   */
  it('←→ 키로 탭을 옮기고 초점은 입력칸에 남는다', async () => {
    seed(['침낭']);
    render(<RecentSearchCombobox placeholder="검색" popularTerms={TERMS} />);
    const box = input();
    await focusInput(box);

    await act(async () => {
      fireEvent.keyDown(box, { key: 'ArrowRight' });
    });
    expect(tabNames()).toEqual(['최근 검색어:false', '인기검색어:true']);
    expect(document.activeElement).toBe(box);

    await act(async () => {
      fireEvent.keyDown(box, { key: 'ArrowLeft' });
    });
    expect(tabNames()).toEqual(['최근 검색어:true', '인기검색어:false']);
    expect(document.activeElement).toBe(box);
  });

  /**
   * @scenario aspect=search_tab
   * @effects popular_tab_keyboard_select_and_enter
   */
  it('인기검색어 탭에서 ↓ 로 고르고 Enter 로 검색한다', async () => {
    seed(['침낭']);
    const onSearch = vi.fn();
    render(<RecentSearchCombobox placeholder="검색" popularTerms={TERMS} onSearch={onSearch} />);
    const box = input();
    await focusInput(box);

    await act(async () => {
      fireEvent.keyDown(box, { key: 'ArrowRight' });
    });
    await act(async () => {
      fireEvent.keyDown(box, { key: 'ArrowDown' });
    });
    await act(async () => {
      fireEvent.keyDown(box, { key: 'Enter' });
    });
    await flush();

    expect(onSearch).toHaveBeenCalledWith('그누보드');
    expect(storedKeywords()[0]).toBe('그누보드');
  });

  /**
   * @scenario aspect=search_tab
   * @effects popular_tab_delete_key_does_not_remove
   */
  it('Delete 로는 인기검색어를 지울 수 없다 — 사이트 전체의 집계지 내 기록이 아니다', async () => {
    seed(['침낭']);
    render(<RecentSearchCombobox placeholder="검색" popularTerms={TERMS} />);
    const box = input();
    await focusInput(box);

    await act(async () => {
      fireEvent.keyDown(box, { key: 'ArrowRight' });
    });
    await act(async () => {
      fireEvent.keyDown(box, { key: 'ArrowDown' });
    });
    await act(async () => {
      fireEvent.keyDown(box, { key: 'Delete' });
    });
    await flush();

    // 목록은 그대로고 내 기록도 건드리지 않는다
    expect(screen.getAllByTestId('search-popular-keyword').map((e) => e.textContent)).toEqual([
      '그누보드',
      '게시판 스킨',
      '결제 연동',
    ]);
    expect(storedKeywords()).toEqual(['침낭']);
  });

  /**
   * @scenario aspect=search_tab
   * @effects popular_tab_opens_without_recent_history
   */
  it('최근 검색어를 쓸 수 없는 사이트에서도 인기검색어만으로 펼친다', async () => {
    seed(['침낭']);
    // 엔진이 그 범위를 쓸 수 없다고 답하는 상태 — 지금까지는 펼침 목록 자체가 열리지 않았다
    (window as any).G7Core.useSearchHistory = () => ({
      items: [],
      autoSave: true,
      enabled: false,
      loading: false,
      record: vi.fn(),
      remove: vi.fn(),
      clear: vi.fn(),
      setAutoSave: vi.fn(),
      refresh: vi.fn(),
    });

    render(<RecentSearchCombobox placeholder="검색" popularTerms={TERMS} />);
    await focusInput();

    // 탭은 가를 것이 하나뿐이라 그리지 않고, 무엇의 목록인지 제목으로 알린다
    expect(screen.queryByTestId('search-panel-tabs')).toBeNull();
    expect(screen.getAllByTestId('search-popular-keyword').map((e) => e.textContent)).toEqual([
      '그누보드',
      '게시판 스킨',
      '결제 연동',
    ]);
    expect(within(panel()).getByText('인기검색어')).toBeTruthy();
  });

  /**
   * @scenario aspect=search_tab
   * @effects popular_tab_aria_tablist_tabpanel_listbox
   */
  it('tablist·tab·tabpanel 과 listbox 의 aria 가 서로 맞물린다', async () => {
    seed(['침낭']);
    render(<RecentSearchCombobox placeholder="검색" popularTerms={TERMS} />);
    await focusInput();

    const tablist = screen.getByTestId('search-panel-tabs');
    expect(tablist.getAttribute('role')).toBe('tablist');
    // 탭 줄 이름은 두 탭 이름을 이어 만든다 — 새 번역 키를 만들지 않으려는 선택이다(로케일 팩 재빌드 회피)
    expect(tablist.getAttribute('aria-label')).toBe('최근 검색어 / 인기검색어');

    const popularTab = screen.getByTestId('search-tab-popular');
    await act(async () => {
      fireEvent.click(popularTab);
    });

    const tabpanel = document.querySelector('[role="tabpanel"]') as HTMLElement;
    expect(tabpanel).toBeTruthy();
    expect(tabpanel.getAttribute('aria-labelledby')).toBe(popularTab.id);
    expect(popularTab.getAttribute('aria-controls')).toBe(tabpanel.id);

    const listbox = screen.getByRole('listbox');
    expect(listbox.getAttribute('aria-label')).toBe('인기검색어');
    expect(input().getAttribute('aria-controls')).toBe(listbox.id);

    // 순위·회수는 눈으로는 숫자지만 낭독에는 무엇의 숫자인지 붙는다
    const rank = screen.getAllByTestId('search-popular-rank')[0];
    expect(rank.getAttribute('aria-label')).toBe('순위 1');
    expect(screen.getAllByTestId('search-popular-count')[0].getAttribute('aria-label')).toBe('검색 횟수');
  });

  /**
   * @scenario aspect=search_tab
   * @effects popular_tab_touch_targets_44px
   */
  it('탭과 항목의 누름 영역이 44px 이상이다', async () => {
    seed(['침낭']);
    render(<RecentSearchCombobox placeholder="검색" popularTerms={TERMS} />);
    await focusInput();

    expect(screen.getByTestId('search-tab-popular').className).toContain('min-h-[44px]');

    await act(async () => {
      fireEvent.click(screen.getByTestId('search-tab-popular'));
    });

    screen.getAllByRole('option').forEach((option) => {
      expect(option.className).toContain('min-h-[44px]');
    });
  });
});
