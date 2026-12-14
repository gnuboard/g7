import { default as React } from 'react';
import { EditorAttrs } from '../../types';
/** 탭 하나 */
export interface ExhibitionNavTab {
    id: number | string;
    name: string;
}
/** 이동 항목 하나 — 제목 있는 상품 묶음 */
export interface ExhibitionNavItem {
    section_id: number | string;
    title: string;
}
export interface ExhibitionNavProps {
    /** 탭 목록 — 비면 1단(탭 줄)을 그리지 않는다 */
    tabs?: ExhibitionNavTab[];
    /** 지금 보이는 탭 id */
    activeTabId?: number | string | null;
    /** 이동 항목 — 응답 `nav.items` */
    items?: ExhibitionNavItem[];
    /** 그릴지 — 응답 `nav.show` */
    show?: boolean;
    /** 구역 요소 id 의 앞머리 — 레이아웃이 구역마다 `data-ref="{앞머리}{구역 id}"` 를 단다 */
    sectionIdPrefix?: string;
    /** 이동 줄 이름(스크린리더) */
    ariaLabel?: string;
    /** 탭을 눌렀을 때 — 인자는 탭 id */
    onTabChange?: (tabId: number | string) => void;
    /** 추가 CSS 클래스 */
    className?: string;
    /** DOM id 속성 (레이아웃 편집기 코어 일괄 ID) */
    id?: string;
    /** 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread) */
    editorAttrs?: EditorAttrs;
}
/**
 * 화면에 보이는 사이트 헤더가 화면 위에 붙어 있으면 그 높이를 돌려준다.
 *
 * 넓은 화면 헤더와 좁은 화면 헤더가 모두 `.g7-site-header` 를 달고 있고 한쪽만 보인다. 붙어 있지 않은(sticky·fixed 가
 * 아닌) 헤더는 스크롤하면 사라지므로 0 이다.
 *
 * @returns 헤더 높이(px)
 */
export declare function readStickyHeaderHeight(): number;
/**
 * 기획전 따라오는 이동 줄.
 *
 * @param props 컴포넌트 props
 * @returns 이동 줄 또는 null
 */
export declare const ExhibitionNav: React.FC<ExhibitionNavProps>;
export default ExhibitionNav;
