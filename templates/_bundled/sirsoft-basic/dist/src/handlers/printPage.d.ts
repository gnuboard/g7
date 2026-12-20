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
export declare function printPageHandler(_action?: unknown, _context?: unknown): boolean;
