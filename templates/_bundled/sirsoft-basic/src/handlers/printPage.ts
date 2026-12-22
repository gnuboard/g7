// e2e:allow 거래명세서 [인쇄] — 이 작업자는 브라우저 실행이 금지돼 Vitest(printPage.test.ts)로 대체하고, 총괄의 9절 Chrome 실측이 인쇄 미리보기를 잰다.
/**
 * printPage 핸들러 — 브라우저 인쇄 창을 연다
 *
 * 레이아웃 표현식에서는 `window` 를 부를 수 없어 이 핸들러가 `window.print()` 를 대신 부른다. 인쇄 때 숨길 단추는
 * 레이아웃이 `print:hidden` 으로 가린다.
 *
 * @example
 * <action handler="sirsoft-basic.printPage"/>
 */

/**
 * 인쇄 창을 엽니다.
 *
 * @param _action 액션 정의 (미사용)
 * @param _context 액션 컨텍스트 (미사용)
 * @return 인쇄 창을 열었으면 true
 */
export function printPageHandler(_action?: unknown, _context?: unknown): boolean {
  if (typeof window === 'undefined' || typeof window.print !== 'function') {
    return false;
  }
  window.print();
  return true;
}
