import { default as React } from 'react';
/** 이 컴포넌트가 붙인 링크 표식 — 시험·진단에서 다른 스타일 링크와 가른다 */
export declare const SCOPED_STYLESHEET_ATTR = "data-g7-scoped-stylesheet";
export interface ScopedStylesheetProps {
    /** 스타일 파일 주소 (같은 출처). 비우면 아무것도 붙이지 않는다 */
    href?: string | null;
    /** DOM id 속성 (레이아웃 편집기 코어 일괄 ID) — 그릴 요소가 없어 쓰지 않는다 */
    id?: string;
}
/**
 * 스타일 파일 링크를 문서 머리에 붙였다 떼는 컴포넌트.
 *
 * @param props 컴포넌트 props
 * @returns 그리는 것 없음
 */
export declare const ScopedStylesheet: React.FC<ScopedStylesheetProps>;
export default ScopedStylesheet;
