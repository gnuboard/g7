import { default as React } from 'react';
import { EditorAttrs } from '../../types';
/** 등급 배지 아이콘 구조형 값 (`badge_icon_spec` — 코어 메뉴 아이콘과 같은 모양) */
export interface GradeIconSpec {
    type: 'class' | 'image' | 'svg';
    /** class 는 FA 클래스, svg 는 마크업 */
    value?: string | null;
    /** image 주소 */
    url?: string | null;
}
export type GradeEmblemSize = 'xs' | 'sm' | 'md' | 'lg' | 'xl';
export interface GradeEmblemProps {
    /** 등급 이름 (현재 언어) */
    name?: string | null;
    /** 등급 색 (`badge_color`, #RRGGBB) — 읽을 수 없으면 회색 */
    color?: string | null;
    /** 등급 배지 아이콘 (`badge_icon_spec`) — 없거나 그릴 수 없으면 이름 첫 글자를 그린다 */
    iconSpec?: GradeIconSpec | null;
    /** 원 지름 — xs 20 · sm 28 · md 40 · lg 56 · xl 80px */
    size?: GradeEmblemSize;
    /** 등급 이름을 둘 자리. `none` 이면 부르는 쪽이 배지 옆에 이름을 글자로 둔다 — 원 안 그림은 장식이라 화면 낭독기가 읽지 않는다 */
    namePlacement?: 'none' | 'right' | 'below';
    /** 이름 글자 클래스 */
    nameClassName?: string;
    className?: string;
    /** DOM id 속성 (레이아웃 편집기 코어 일괄 ID) */
    id?: string;
    /** 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread) */
    editorAttrs?: EditorAttrs;
}
/**
 * 회원등급 엠블럼.
 *
 * - 틀: 같은 `size` 면 등급마다 지름·모양·바탕 규칙이 같다. 이름 길이로 커지거나 늘어나지 않는다.
 * - 바탕: 운영자가 정한 등급 색 그대로. 글리프·글자색은 검정·흰색 중 대비가 큰 쪽.
 * - 안: 아이콘(글리프·이미지·SVG), 없거나 이미지가 깨졌으면 이름 첫 글자.
 * - 이름: 원 안에 넣지 않고 옆(아래)에 글자로 둔다.
 *
 * @example
 * <GradeEmblem name="골드" color="#D4A017" iconSpec={grade.badge_icon_spec} size="xl" namePlacement="right" />
 */
export declare const GradeEmblem: React.FC<GradeEmblemProps>;
export default GradeEmblem;
