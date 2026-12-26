/**
 * 앱 안 이전 화면 판정 — `navigateBack` 의 대체 경로(fallbackPath)가 쓸지 말지 정한다 (engine-v1.102.0)
 *
 * 북마크·메일 링크·새 탭으로 바로 연 화면에서 `history.back()` 은 사이트 밖(이전 사이트)이나 빈 탭으로 나간다.
 * 앱 안에 돌아갈 화면이 있는지는 두 근거로 본다.
 *
 * 1. Navigation API 가 있으면 그 이전 항목이 같은 출처이고 앱 마운트(하위 폴더 배치면 그 접두사) 안인지 본다.
 *    Navigation API 의 항목 목록은 같은 출처의 이어진 항목만 담으므로, 전체 페이지 이동으로 들어온 이전 G7 화면도 앱 안으로 센다.
 * 2. 없으면 라우터가 `pushState` 때 히스토리 항목에 적은 앱 안 깊이(`g7Depth`)가 1 이상인지 본다.
 *    같은 화면 쿼리 갱신(`replaceState`)은 항목 state 를 그대로 넘겨 깊이를 잃지 않는다. 깊이가 없는 항목(바로 연 첫 항목·
 *    외부 코드가 state 를 지운 항목)은 0 으로 읽는다 — 모르면 대체 경로로 가는 쪽(안전측)이다.
 */

import { basePrefix } from '../support/assetUrl';

/** 히스토리 항목 state 에 적는 앱 안 깊이 키 */
export const HISTORY_DEPTH_KEY = 'g7Depth';

/**
 * 지금 히스토리 항목의 앱 안 깊이
 *
 * @returns 깊이 (모르면 0)
 */
export function currentHistoryDepth(): number {
  const depth = (window.history.state as Record<string, unknown> | null)?.[HISTORY_DEPTH_KEY];

  return typeof depth === 'number' && Number.isFinite(depth) && depth > 0 ? depth : 0;
}

/**
 * 라우터가 새 항목을 쌓을 때 실을 state — 지금 깊이 + 1
 *
 * @returns pushState 의 state 객체
 */
export function nextHistoryState(): Record<string, number> {
  return { [HISTORY_DEPTH_KEY]: currentHistoryDepth() + 1 };
}

/**
 * 경로가 앱 마운트 안인지
 *
 * @param pathname 브라우저 경로
 * @returns 루트 설치면 늘 true, 하위 폴더면 그 접두사 아래일 때 true
 */
function insideAppMount(pathname: string): boolean {
  const prefix = basePrefix();

  return prefix === '' || pathname === prefix || pathname.startsWith(prefix + '/');
}

/**
 * 뒤로 가면 앱 안 화면으로 돌아가는지
 *
 * @returns 돌아갈 앱 안 화면이 있으면 true
 */
export function canGoBackInApp(): boolean {
  const navigation = (window as any).navigation;
  const index = navigation?.currentEntry?.index;
  if (navigation && typeof navigation.entries === 'function' && typeof index === 'number' && index >= 0) {
    if (index === 0) {
      return false;
    }
    const previous = navigation.entries()?.[index - 1];
    if (!previous || typeof previous.url !== 'string') {
      return false;
    }
    try {
      const url = new URL(previous.url);

      return url.origin === window.location.origin && insideAppMount(url.pathname);
    } catch {
      return false;
    }
  }

  return currentHistoryDepth() > 0;
}
