// e2e:allow 타임세일 페이지 주소 조각 스크롤 — 이 작업자는 브라우저 실행이 금지돼 Vitest(scrollToLocationHash.test.ts)로 대체하고, 총괄의 9절 Chrome 실측이 화면을 잰다.
/**
 * scrollToLocationHash 핸들러 — 주소 조각(#…)이 가리키는 칸으로 스크롤
 *
 * 화면은 데이터를 받은 뒤에 그려지므로 브라우저의 기본 「조각으로 이동」 은 칸이 생기기 전에 끝나 버린다. 데이터소스 onSuccess 에서
 * 이 핸들러를 부르면 조각의 칸이 나타날 때까지(최대 `timeout` ms) 기다렸다가 그 칸으로 스크롤한다.
 *
 * - `prefix` 로 시작하는 조각만 다룬다(예: `time-sale-`) — 다른 화면 조각이나 임의 선택자를 따라가지 않는다.
 * - 같은 경로·같은 조각으로는 **한 번만** 스크롤한다 — 카운트다운이 0 이 되어 목록을 다시 받을 때 화면이 튀지 않게.
 *
 * @example
 * <action handler="sirsoft-basic.scrollToLocationHash" prefix="time-sale-"/>
 */

let lastScrolledKey: string | null = null;

/** 테스트용 — 한 번만 스크롤한 기록을 지운다 */
export function resetScrollToLocationHash(): void {
  lastScrolledKey = null;
}

/**
 * 주소 조각의 칸으로 스크롤합니다.
 *
 * @param action 액션 정의 (params.prefix: 다룰 조각 접두어, params.timeout: 기다릴 최대 ms — 기본 3000)
 * @param _context 액션 컨텍스트 (미사용)
 * @return 스크롤 대상 id(찾기 시작했으면) 또는 null
 */
export function scrollToLocationHashHandler(
  action?: { params?: { prefix?: unknown; timeout?: unknown } } & Record<string, any>,
  _context?: any
): string | null {
  const prefix = typeof action?.params?.prefix === 'string' ? action.params.prefix : '';
  const timeout = Number(action?.params?.timeout ?? 3000) || 3000;
  const hash = decodeURIComponent((window.location.hash ?? '').replace(/^#/, ''));
  if (!prefix || !hash.startsWith(prefix) || !/^[A-Za-z0-9_-]+$/.test(hash)) {
    return null;
  }
  // base-path:allow 한 번만 스크롤했는지 가르는 식별 키일 뿐 라우트 패턴과 맞추지 않는다 — 접두사가 붙어도 같은 화면이면 같은 키다
  const key = `${window.location.pathname}#${hash}`;
  if (lastScrolledKey === key) {
    return null;
  }
  lastScrolledKey = key;

  const scroll = (el: Element) => el.scrollIntoView({ behavior: 'smooth', block: 'start' });
  const found = document.getElementById(hash);
  if (found) {
    scroll(found);
    return hash;
  }

  const observer = new MutationObserver(() => {
    const el = document.getElementById(hash);
    if (el) {
      observer.disconnect();
      window.clearTimeout(timer);
      scroll(el);
    }
  });
  observer.observe(document.body, { childList: true, subtree: true });
  const timer = window.setTimeout(() => observer.disconnect(), timeout);
  return hash;
}
