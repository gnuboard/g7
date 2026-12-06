import { default as React } from 'react';
import { EditorAttrs } from '../../../types';
/** 최신글 한 건 — 최근글 조회 응답의 항목 */
export interface LatestPostsItem {
    /** 글 ID */
    id?: number | string;
    /** 게시판 슬러그 */
    board_slug?: string;
    /** 게시판 이름(요청 언어) */
    board_name?: string;
    /** 제목 */
    title?: string;
    /** 작성자 표시 이름 */
    author_name?: string | null;
    /** 표시용 작성 일시 */
    created_at?: string;
    /** 게시판 날짜 설정을 따른 작성 일시 표기 — 있으면 이것을 그리고 `created_at` 은 풍선말로 남긴다 */
    created_at_formatted?: string | null;
    /** 댓글 수 */
    comment_count?: number;
    /** 비밀글 여부 — 제목은 보이고 썸네일은 실리지 않는다 */
    is_secret?: boolean;
    /** 새 글 여부 */
    is_new?: boolean;
    /** 대표 이미지 주소 (없으면 null) */
    thumbnail_url?: string | null;
}
/** 게시판별 묶음 한 덩이 */
export interface LatestPostsBoardGroup {
    /** 게시판 */
    board?: {
        slug?: string;
        name?: string;
    };
    /** 그 게시판의 글 */
    posts?: LatestPostsItem[];
}
/** 화면에 쓰는 문구 묶음 — 레이아웃이 `$t:` 로 번역해 넘긴다(컴포넌트는 번역하지 않는다) */
export interface LatestPostsLabels {
    /** 새 글 배지 */
    new?: string;
    /** 비밀글 표시의 화면 낭독용 설명 */
    secret?: string;
    /** 댓글 수의 화면 낭독용 설명 */
    comments?: string;
}
export interface LatestPostsProps {
    /** 통합 목록 — 데이터소스 응답의 평탄 배열 */
    posts?: LatestPostsItem[];
    /** 게시판별 묶음 — `group=true` 응답 */
    groups?: LatestPostsBoardGroup[];
    /** 형태 — 목록·썸네일·카드 */
    view?: 'list' | 'thumbnail' | 'card';
    /** 게시판별로 묶어 보일지 (`groups` 를 쓴다) */
    grouped?: boolean;
    /** 제목 최대 글자 수 — 0 은 자르지 않음 */
    titleLength?: number;
    /** 게시판 이름 표시 */
    showBoardName?: boolean;
    /** 작성 일시 표시 */
    showDate?: boolean;
    /** 댓글 수 표시 */
    showCommentCount?: boolean;
    /**
     * 목록을 아직 받는 중인가 — 참이면 빈 문구를 보이지 않는다.
     *
     * 「아직 못 받았다」와 「받았는데 0건이다」는 다른 상태다. 가르지 않으면 목록이 도착하기
     * 전까지 「아직 글이 없습니다」가 먼저 떠서, 글이 있는 사이트의 첫 화면이 빈 게시판처럼
     * 보인다(공통 사례 components-datagrid-empty-message-while-loading).
     * 레이아웃은 데이터소스가 `undefined` 인 동안을 넘긴다.
     */
    loading?: boolean;
    /** 글이 없을 때 문구 */
    emptyText?: string;
    /** 화면 문구 묶음 */
    labels?: LatestPostsLabels;
    /** DOM id 속성 (레이아웃 편집기 코어 일괄 ID) */
    id?: string;
    /** 추가 CSS 클래스 */
    className?: string;
    /**
     * 추가 인라인 스타일
     *
     * 편집기의 「폭」 컨트롤이 이 자리로 내려온다(capability `styleControls` 의 `width` 는
     * `styleProp` 으로 적용된다). 받지 않으면 운영자가 폭을 바꿔도 아무 일이 일어나지 않고
     * 바뀌지 않는 이유도 화면에 나오지 않는다. 모듈 기본 판본과 같은 계약이다.
     */
    style?: React.CSSProperties;
    /** 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread) */
    editorAttrs?: EditorAttrs;
}
/**
 * 최신글 위젯 — sirsoft-basic 판본.
 *
 * @param props 컴포넌트 속성
 * @return 렌더 결과
 */
export declare const LatestPosts: React.FC<LatestPostsProps>;
export default LatestPosts;
