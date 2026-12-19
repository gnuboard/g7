import { default as React } from 'react';
import { EditorAttrs } from '../../../types';
import { default as ProductCard } from '../../composite/ProductCard';
/** 상품 한 개 — 상품 카드가 받는 모양 */
type LabelProductsItem = React.ComponentProps<typeof ProductCard>['product'];
/** 라벨 정보 — 데이터소스 응답의 `label` */
export interface LabelProductsLabel {
    /** 주소 이름 */
    slug?: string;
    /** 이름(요청 언어) */
    name?: string;
    /** 바탕색 (#RRGGBB) */
    color?: string;
    /** 라벨 상품 목록 화면 주소 */
    url?: string;
}
/** 화면에 쓰는 문구 묶음 — 레이아웃이 `$t:` 로 번역해 넘긴다(컴포넌트는 번역하지 않는다) */
export interface LabelProductsTexts {
    /** 라벨 상품 목록으로 가는 링크 */
    more?: string;
    /** 가로 줄의 이전 단추 */
    prev?: string;
    /** 가로 줄의 다음 단추 */
    next?: string;
    /** 편집기 캔버스에서 라벨이 정해지지 않았을 때의 안내 */
    placeholder?: string;
}
export interface LabelProductsProps {
    /** 라벨 정보 — 정하지 않았거나 꺼진·없는 라벨이면 null */
    label?: LabelProductsLabel | null;
    /** 상품 목록 */
    products?: LabelProductsItem[];
    /** 형태 — 격자·가로 줄·목록 */
    view?: 'grid' | 'rail' | 'list';
    /** 머리 줄의 라벨 이름 표시. 편집기가 끌 때 속성을 지우므로 없으면 꺼진 것이다(팔레트가 놓을 때는 켜서 놓는다) */
    showTitle?: boolean;
    /** 머리 줄의 「더보기」 표시. 없으면 꺼진 것이다 */
    showMore?: boolean;
    /** 아직 받는 중인가 — 참이면 빈 문구를 보이지 않는다 */
    loading?: boolean;
    /** 쇼핑몰 주소 접두 */
    shopBase?: string;
    /** 상품이 없을 때 문구 */
    emptyText?: string;
    /** 화면 문구 묶음 */
    labels?: LabelProductsTexts;
    /** DOM id 속성 (레이아웃 편집기 코어 일괄 ID) */
    id?: string;
    /** 추가 CSS 클래스 */
    className?: string;
    /** 추가 인라인 스타일 — 편집기의 「폭」 이 이 자리로 내려온다 */
    style?: React.CSSProperties;
    /** 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread) */
    editorAttrs?: EditorAttrs;
}
/**
 * 라벨 상품 진열 위젯.
 *
 * @param props 컴포넌트 속성
 * @return 렌더 결과 (그릴 것이 없으면 null)
 */
export declare const LabelProducts: React.FC<LabelProductsProps>;
export default LabelProducts;
