import { default as React } from 'react';
import { EditorAttrs } from '../../types';
/**
 * 방문자 카운터 라벨 — 레이아웃이 `$t:` 로 번역해 넘긴다(컴포넌트는 번역하지 않는다).
 */
export interface VisitorCounterLabels {
    /** 카운터 묶음 전체의 이름 — 스크린리더가 숫자 넷을 무엇의 묶음으로 읽을지 정한다 */
    title?: string;
    today?: string;
    yesterday?: string;
    max?: string;
    total?: string;
    /** 현재 접속자 칸 라벨 */
    online?: string;
}
export interface VisitorCounterProps {
    /** 오늘 방문자 */
    today?: number | string;
    /** 어제 방문자 */
    yesterday?: number | string;
    /** 하루 최대 방문자 */
    max?: number | string;
    /** 전체 방문자(일별 순방문자 합) */
    total?: number | string;
    /**
     * 현재 접속자 — 최근 N분 안에 화면을 본 방문자 수(공개 API `GET /api/analytics/online`). 운영자가 켜야 값이 온다.
     * null·undefined 면 그 칸을 그리지 않는다(다른 네 칸도 같은 규칙 — 요약이 꺼지고 현재만 켜진 사이트).
     */
    online?: number | string | null;
    /** 배치 — `row` 는 보이는 칸 수만큼 한 줄(모바일 2열), `column` 은 세로 나열 */
    layout?: 'row' | 'column';
    /** 항목 라벨 (없으면 영문 기본값) */
    labels?: VisitorCounterLabels;
    /** 추가 CSS 클래스 */
    className?: string;
    /**
     * 편집기 스타일 컨트롤이 내려 주는 인라인 스타일 (루트에 적용)
     *
     * capability 가 「폭」을 `styleProp` 으로 선언하므로 이 prop 으로만 내려온다 — 받지 않으면
     * 운영자가 폭을 50%·75% 로 바꿔도 아무 일이 일어나지 않고 이유도 화면에 나오지 않는다.
     * 여백은 클래스로 적용돼 영향이 없어 더 알기 어렵다.
     */
    style?: React.CSSProperties;
    /** DOM id 속성 (레이아웃 편집기 코어 일괄 ID) */
    id?: string;
    /** 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread) */
    editorAttrs?: EditorAttrs;
}
/**
 * VisitorCounter 컴포넌트
 *
 * 사이트 홈에 놓는 방문자 카운터(오늘·어제·최대·전체·현재). 순수 표시 컴포넌트라 데이터를 스스로
 * 받지 않는다 — 레이아웃 데이터소스(`GET /api/analytics/summary`·`GET /api/analytics/online`)가 숫자를 넘긴다.
 * 값이 null·undefined 인 칸은 그리지 않는다 — 운영자가 끈 항목을 0 으로 그리면 아무도 오지 않은 것처럼 읽힌다.
 * 다크 모드 변형을 함께 두고, `row` 배치는 768px 미만(엔진 폭, 편집기 미리보기에서는 기기 폭)에서 2열로 접힌다.
 *
 * @example
 * // 레이아웃 JSON 사용 예시
 * {
 *   "name": "VisitorCounter",
 *   "props": {
 *     "today": "{{visitor_summary?.data?.today ?? 0}}",
 *     "yesterday": "{{visitor_summary?.data?.yesterday ?? 0}}",
 *     "max": "{{visitor_summary?.data?.max ?? 0}}",
 *     "total": "{{visitor_summary?.data?.total ?? 0}}",
 *     "online": "{{visitor_online?.data?.count ?? null}}",
 *     "layout": "row",
 *     "labels": { "today": "$t:user.visitor_counter.today" }
 *   }
 * }
 */
export declare const VisitorCounter: React.FC<VisitorCounterProps>;
export default VisitorCounter;
