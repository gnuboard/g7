// e2e:allow 관리자 거래명세서 [인쇄] — window.print() 한 줄이라 Vitest(printPage.test.ts)가 호출을 덮고, 인쇄 미리보기는 9절 브라우저 실측(emulate print)이 잰다.
/**
 * printPage 핸들러 — 브라우저 인쇄 창을 연다
 *
 * 레이아웃 표현식에서는 `window` 를 부를 수 없어 이 핸들러가 `window.print()` 를 대신 부른다. 관리자 화면은
 * 사용자 템플릿 핸들러(sirsoft-basic.printPage)를 쓸 수 없어 모듈에 같은 핸들러를 둔다. 인쇄 때 숨길 단추는
 * 레이아웃이 `print:hidden` 으로 가린다.
 *
 * @example
 * <action handler="sirsoft-ecommerce.printPage"/>
 */

/**
 * 인쇄 창을 엽니다.
 *
 * @param _action 액션 정의 (미사용)
 * @param _context 액션 컨텍스트 (미사용)
 * @returns 인쇄 창을 열었으면 true
 */
export function printPageHandler(_action?: unknown, _context?: unknown): boolean {
    if (typeof window === 'undefined' || typeof window.print !== 'function') {
        return false;
    }
    window.print();

    return true;
}
