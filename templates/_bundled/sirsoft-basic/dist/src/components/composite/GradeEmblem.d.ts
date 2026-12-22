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
    /** 등급 배지 아이콘 (`badge_icon_spec`) — 없거나 그릴 수 없으면 등급 문구를 그린다 */
    iconSpec?: GradeIconSpec | null;
    /** 원판 크기 — xs 20 · sm 28 · md 40 · lg 56 · xl 80px */
    size?: GradeEmblemSize;
    /**
     * 아이콘이 없을 때 원판에 넣을 글자. `full` 은 등급 이름 전체(이름이 길면 원판이 옆으로 늘어난다),
     * `initial` 은 첫 글자 — 등급 이름이 이미 옆 문장에 있는 자리(배지·할인 줄)에서 같은 말을 되풀이하지 않게 쓴다.
     */
    textMode?: 'full' | 'initial';
    /** 아이콘을 그렸을 때 등급 이름을 둘 자리. 원판에 이름 전체가 들어가면(아이콘 없음 + full) 되풀이하지 않는다 */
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
 * - 아이콘(글리프): 등급 색 원판에 대비가 맞는 글자색으로 그린다.
 * - 아이콘(이미지·SVG): 자기 색이 있으므로 카드 바탕 원판 + 등급 색 테두리 위에 그린다.
 * - 아이콘이 없거나 이미지가 깨졌을 때: 등급 문구를 같은 높이의 원판에 굵게 그린다.
 *
 * @example
 * <GradeEmblem name="골드" color="#D4A017" iconSpec={grade.badge_icon_spec} size="xl" namePlacement="right" />
 */
export declare const GradeEmblem: React.FC<GradeEmblemProps>;
export default GradeEmblem;
