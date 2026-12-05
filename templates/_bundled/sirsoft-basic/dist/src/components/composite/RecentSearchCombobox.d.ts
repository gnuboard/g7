import { default as React } from 'react';
import { EditorAttrs } from '../../types';
import { PopularSearchTerm } from './PopularSearches';
/** 최근 검색어 한 건 (엔진 계약) */
export interface RecentSearchItem {
    id: number | null;
    keyword: string;
    searchedAt: number;
}
export interface RecentSearchComboboxProps {
    /** 최근 검색어 범위 (코어 통합검색 `core.site`, 확장은 `{확장ID}.{이름}`) — 같은 범위끼리 목록을 공유한다 */
    scope?: string;
    /** 입력칸 name */
    name?: string;
    /** 처음 보일 검색어(예: 주소의 `q`). 바뀌면 입력칸이 따라간다 — 기록하지 않는다 */
    value?: string | null;
    /**
     * 검색 결과 화면 경로(예: `/search`) — 주면 입력칸이 주소를 따라간다: 이 경로에 있으면 주소의 `name` 검색어를,
     * 다른 화면이면 빈칸을 보인다. 화면을 옮겨도 다시 마운트되지 않는 머리글·모바일 서랍 검색창용(검색한 뒤 다른 화면에 검색어가 남지 않게)
     */
    resultPath?: string | null;
    /** 안내 문구 */
    placeholder?: string;
    /** 입력칸 접근성 이름 (없으면 안내 문구) */
    ariaLabel?: string;
    /** 검색 단추를 보이는가 */
    showButton?: boolean;
    /** 검색 단추 글자 (없으면 「검색」) */
    buttonText?: string;
    /** 입력칸 왼쪽 돋보기 아이콘을 보이는가 */
    showIcon?: boolean;
    /** 루트 클래스 */
    className?: string;
    /** 입력칸 클래스 (주면 기본 모양을 대신한다) */
    inputClassName?: string;
    /** 검색 단추 클래스 (주면 기본 모양을 대신한다) */
    buttonClassName?: string;
    /**
     * 빈 검색어 제출도 `onSearch('')` 로 넘기는가 (기본 false — 빈 제출은 무시).
     * 목록 화면 검색칸(상품 목록·게시판 목록)처럼 칸을 비우고 제출하면 검색 조건을 푸는 자리에서 켠다. 빈 검색어는 기록하지 않는다
     */
    submitEmpty?: boolean;
    /**
     * 검색어 지우기(×) 단추를 보이는가 (기본 false). 칸에 글자가 있을 때만 보이고, 누르면 칸을 비우고 초점을 입력칸에 둔다 —
     * 검색하지 않는다. 글자가 있을 때 Esc 도 칸을 비운다. 종전 `type="search"` 입력칸(게시판 목록)의 브라우저 지우기 동작과 같다.
     * 입력칸 클래스를 주면 오른쪽 여백(`pr-11`)을 단추 폭만큼 둔다
     */
    showClear?: boolean;
    /**
     * 인기검색어 목록 — 배열을 주면 펼침 목록에 「인기검색어」 탭이 생긴다(빈 배열도 탭을 만든다).
     * 주지 않으면(undefined) 탭이 없고 지금까지와 같은 최근 검색어 전용 검색창이다.
     * 조회는 레이아웃 데이터소스(`GET /api/analytics/popular-searches`)가 하고 이 컴포넌트는 받은 목록을 그린다 —
     * 운영자가 끄면 그 API 가 404 라 소스가 비고, 레이아웃이 아예 넘기지 않으므로 탭도 생기지 않는다
     */
    popularTerms?: PopularSearchTerm[] | null;
    /** 인기검색어 탭 이름 (없으면 코어 문구) */
    popularTabText?: string;
    /** 인기검색어가 0건일 때의 문구 (없으면 코어 문구) */
    popularEmptyText?: string;
    /** 순위 칸의 화면 낭독용 접두 (없으면 코어 문구) */
    popularRankLabel?: string;
    /** 횟수 칸의 화면 낭독용 접두 (없으면 코어 문구) */
    popularCountLabel?: string;
    /** 검색 — 인자: 다듬은 검색어. 레이아웃은 `<on event="onSearch">` 와 `$args[0]` 으로 받는다 */
    onSearch?: (keyword: string) => void;
    /** 루트 시험 식별자 */
    'data-testid'?: string;
    /** DOM id (레이아웃 편집기 코어 일괄 ID) */
    id?: string;
    /** 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread) */
    editorAttrs?: EditorAttrs;
}
/**
 * 최근 검색어 펼침 목록을 가진 검색창
 */
export declare const RecentSearchCombobox: React.FC<RecentSearchComboboxProps>;
export default RecentSearchCombobox;
