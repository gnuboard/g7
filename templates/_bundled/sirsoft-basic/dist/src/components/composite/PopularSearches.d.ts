import { default as React } from 'react';
import { EditorAttrs } from '../../types';
/**
 * 인기검색어 라벨 — 레이아웃이 `$t:` 로 번역해 넘긴다(컴포넌트는 번역하지 않는다).
 */
export interface PopularSearchesLabels {
    /** 묶음 전체의 이름 — 스크린리더가 목록을 무엇으로 읽을지 정한다 */
    title?: string;
    /** 순위 칸의 접두(스크린리더용) */
    rank?: string;
    /** 횟수 칸의 접두(스크린리더용) */
    count?: string;
}
/**
 * 인기검색어 한 건 — 공개 API `GET /api/analytics/popular-searches` 의 응답 모양 그대로.
 */
export interface PopularSearchTerm {
    /** 검색어 */
    keyword?: string;
    /** 그 기간의 검색 횟수 — 서버가 보내는 값은 방문 수가 아니라 조회 수(`hits`)다 */
    count?: number | string;
}
export interface PopularSearchesProps {
    /** 검색어 목록 (많이 찾은 순) */
    terms?: PopularSearchTerm[];
    /** 표시용 기간 이름 — 「오늘」·「최근 7일」처럼 레이아웃이 번역해 넘긴다 */
    period?: string;
    /** 횟수를 함께 보일지 */
    showCount?: boolean;
    /**
     * 검색어를 누르면 검색 결과로 갈지. 기본 참 — 그누보드5 인기검색어도 링크였다.
     * 끄면 글자로만 보인다(검색 화면이 없는 사이트).
     */
    linkToSearch?: boolean;
    /** 0건일 때 보일 문구 */
    emptyText?: string;
    /** 항목 라벨 (없으면 영문 기본값) */
    labels?: PopularSearchesLabels;
    /** 추가 CSS 클래스 */
    className?: string;
    /** DOM id 속성 (레이아웃 편집기 코어 일괄 ID) */
    id?: string;
    /**
     * 추가 인라인 스타일
     *
     * 편집기의 「폭」 컨트롤이 이 자리로 내려온다(capability `styleControls` 의 `width` 는
     * `styleProp` 으로 적용된다). 받지 않으면 운영자가 폭을 바꿔도 아무 일이 일어나지 않고
     * 바뀌지 않는 이유도 화면에 나오지 않는다.
     */
    style?: React.CSSProperties;
    /** 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread) */
    editorAttrs?: EditorAttrs;
}
/**
 * 횟수를 로케일 천 단위 구분으로 표시한다. 숫자가 아니면 0 으로 본다 — 목록에 NaN 이 떠서는 안 된다.
 *
 * @param value 표시할 값
 * @returns 포맷된 문자열
 */
export declare function formatCount(value: number | string | undefined): string;
/**
 * 검색어 하나가 갈 검색 결과 주소를 만든다.
 *
 * 검색어는 그대로 질의에 실리므로 인코딩한다 — `&`·`#` 이 든 검색어가 주소를 끊지 않게 한다.
 *
 * @param keyword 검색어
 * @returns 검색 결과 주소
 */
export declare function searchHref(keyword: string): string;
/**
 * PopularSearches 컴포넌트
 *
 * 사이트 어디에나 놓는 인기검색어 목록. 순수 표시 컴포넌트라 데이터를 스스로 받지 않는다 —
 * 레이아웃 데이터소스(`GET /api/analytics/popular-searches`)가 목록을 넘긴다. 운영자가 끄면 그 API 가
 * 404 라 조각이 아예 그려지지 않으므로, 여기서는 「0건」과 「꺼짐」을 가리지 않는다.
 *
 * 노출 금지어는 서버가 이미 걸러 보낸다 — 화면에서 다시 거르지 않는다(판정이 두 벌이면 갈린다).
 *
 * @example
 * // 레이아웃 JSON 사용 예시
 * {
 *   "name": "sirsoft-basic.PopularSearches",
 *   "props": {
 *     "terms": "{{popular_searches?.data ?? []}}",
 *     "period": "$t:user.popular_searches.period_today",
 *     "showCount": true,
 *     "linkToSearch": true
 *   }
 * }
 */
export declare const PopularSearches: React.FC<PopularSearchesProps>;
export default PopularSearches;
