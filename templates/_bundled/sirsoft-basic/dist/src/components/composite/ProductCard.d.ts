import { default as React } from 'react';
import { GradeIconSpec } from './GradeEmblem';
import { EditorAttrs } from '../../types';
interface CurrencyPrice {
    /** 환산 금액 — 상품 응답은 price 로 싣는다 */
    price?: number;
    value?: number;
    formatted: string;
}
/** 등급 엠블럼을 그리는 값 (서버 MemberGrade::badge) */
export interface GradeBadge {
    name?: string | null;
    badge_color?: string | null;
    badge_icon_spec?: GradeIconSpec | null;
}
/** 판매가 할인 배지 — type 은 timesale·exhibition·grade */
export interface SaleBadge {
    type: 'timesale' | 'exhibition' | 'grade' | string;
    label?: string | null;
    /** 등급이라서 받은 할인이면 그 등급 이름 (로그인 회원 응답에만) */
    grade_label?: string | null;
    /** 그 등급의 엠블럼 값 (등급과 무관하거나 지워진 등급이면 null) */
    grade_badge?: GradeBadge | null;
    /** 운영자가 정한 타임세일 배지 문구 (비었으면 기본 「타임세일」) */
    badge_text?: string | null;
    ends_at?: string | null;
    /** 응답 순간의 서버 시각 — 남은 시간을 기기 시계가 아니라 서버 시각으로 센다 */
    server_time?: string | null;
}
/**
 * 판매가 할인 배지에 보일 글자 — 등급 할인은 「골드 회원가」, 타임세일·기획전은 이름 뒤에 등급 이름을 붙인다.
 *
 * @param badge 응답의 `sale_badges` 한 항목
 * @returns 배지 글자
 */
export declare const saleBadgeText: (badge: SaleBadge) => string;
/** 등급 전용 상품 표시 (PurchaseEligibilityService::gradeRestrictionOf) */
export interface GradeRestriction {
    min_grade_name?: string | null;
    min_grade_badge?: GradeBadge | null;
    mode?: 'visible_locked' | 'hidden' | string;
    purchasable?: boolean;
}
interface ProductLabel {
    name: string;
    color: string;
    /** 주소 이름 — 라벨 상품 목록 주소에 쓴다. 주지 않는 옛 이커머스 응답이면 뱃지는 글자로만 그린다 */
    slug?: string | null;
}
interface ProductCardProps {
    product: {
        id: number;
        /** 상품코드 — 상세 페이지 링크 식별자 (product_code 기준 라우팅). 없으면 id 로 폴백 */
        product_code?: string;
        name?: string | Record<string, string>;
        name_localized?: string;
        thumbnail_url: string;
        primary_category?: string;
        selling_price: number;
        selling_price_formatted: string;
        list_price?: number;
        list_price_formatted?: string;
        discount_rate?: number;
        multi_currency_selling_price?: Record<string, CurrencyPrice>;
        multi_currency_list_price?: Record<string, CurrencyPrice>;
        /** 검색 하이라이트된 상품명 (HTML) */
        name_highlighted?: string;
        /** 검색 하이라이트된 설명 (HTML) */
        description_highlighted?: string;
        /** 짧은 설명 */
        short_description?: string;
        /** 판매 상태 (on_sale, sold_out, suspended, coming_soon) */
        sales_status?: string;
        /** 판매 상태 번역 라벨 */
        sales_status_label?: string;
        /** 브랜드명 */
        brand_name?: string;
        /** 상품 라벨/뱃지 목록 */
        labels?: ProductLabel[];
        /** 평균 별점 (0.0 ~ 5.0, 소수점 1자리) */
        rating_avg?: number;
        /** 전시중 리뷰 수 */
        review_count?: number;
        /** 로그인 회원의 찜 여부 — 값을 모르는 응답(옛 이커머스·비회원 캐시)에는 없다 */
        is_wishlisted?: boolean;
        /** 옵션 상품 여부 */
        has_options?: boolean;
        /** 구매할 수 있는 옵션 수 (0 이면 담을 수 없다) */
        options_count?: number;
        /** 추가옵션 유무 */
        has_additional_options?: boolean;
        /** 최소 구매 수량 */
        min_purchase_qty?: number;
        /** 전화 문의 상품 — 가격 대신 「전화 문의」를 보이고 담기 단추를 그리지 않는다 */
        is_phone_inquiry?: boolean;
        /** 판매가 할인 후 단가 — 할인이 없으면 판매가와 같다. 옛 응답에는 없다 */
        sale_price?: number | null;
        sale_price_formatted?: string | null;
        /** 판매가 대비 판매가 할인율 (%) */
        sale_discount_rate?: number | null;
        /** 판매가 할인 표기 방식 — 정액이 든 할인은 amount(금액), 율만이면 rate */
        sale_discount_display?: 'rate' | 'amount' | null;
        /** 1개 판매가 할인액 (기준통화) · 표기 · 통화별 표기 */
        sale_discount_amount?: number | null;
        sale_discount_amount_formatted?: string | null;
        multi_currency_sale_discount_amount?: Record<string, CurrencyPrice> | null;
        multi_currency_sale_price?: Record<string, CurrencyPrice> | null;
        /** 할인 전 금액 — 기본 옵션 추가금을 더한 판매가. 옛 응답에는 없다 */
        base_price?: number | null;
        base_price_formatted?: string | null;
        multi_currency_base_price?: Record<string, CurrencyPrice> | null;
        /** 가진 쿠폰·자동 적용 쿠폰을 가장 유리하게 쓴 1개 금액과 그 할인액. 옛 응답에는 없다 */
        coupon_price?: number | null;
        coupon_price_formatted?: string | null;
        multi_currency_coupon_price?: Record<string, CurrencyPrice> | null;
        coupon_discount_amount?: number | null;
        /** 적용된 판매가 할인 배지 */
        sale_badges?: SaleBadge[] | null;
        /** 등급 전용 상품이면 그 정보, 아니면 null */
        grade_restriction?: GradeRestriction | null;
    };
    /**
     * 카드 위 장바구니·찜 단추 표시 여부 (기본 true).
     *
     * 같은 자리에 제 단추를 둔 화면(마이페이지 찜 목록의 찜 해제 단추)은 false 로 끈다.
     */
    showActions?: boolean;
    /** 클릭 시 호출되는 콜백 */
    onClick?: (productId: number) => void;
    /** 쇼핑몰 base 경로 (예: '/shop', '/store', '/') */
    shopBase?: string;
    /**
     * 목록 컨텍스트 왕복 보존 여부 (공개 #75).
     *
     * 상품 목록 그리드처럼 이 카드가 페이지네이션 목록의 일부인 자리에서만 true 로 켠다.
     * 켜면 상세로 이동할 때 현재 URL 의 page/sort/keyword/category 를 상세 URL 로 승계해,
     * 상세의 '뒤로가기' 가 보던 목록 위치로 정확히 되돌아간다.
     *
     * 찜 목록·검색 결과처럼 다른 목록에서 상품 상세로 나가는 이동은 기본값(false)을 유지한다 —
     * 그 목록의 페이지 상태를 상품 목록으로 옮기면 엉뚱한 위치로 복귀한다.
     */
    preserveListQuery?: boolean;
    /** 추가 CSS 클래스 */
    className?: string;
    /**
   * DOM id 속성 (레이아웃 편집기 코어 일괄 ID)
   */
    id?: string;
    /**
       * 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread)
       */
    editorAttrs?: EditorAttrs;
}
/**
 * 판매가 자리에 기본 옵션의 추가금을 더한 금액(`base_price`)을 넣은 상품을 만듭니다.
 *
 * 카드 가격은 기본 옵션 1개를 살 때의 금액이다. 추가금이 없거나 옛 응답이면 상품을 그대로 돌려준다. 정가 할인율은 바뀐
 * 판매가 기준으로 다시 잰다(정가보다 비싸지면 정가 할인으로 보이지 않는다).
 *
 * @param product 카드 상품
 * @returns 가격 표시에 쓸 상품
 */
export declare const withDefaultOptionPrice: <T extends ProductCardProps["product"]>(product: T) => T;
/**
 * 쿠폰을 쓰면 더 싸지는 상품의 쿠폰 적용가 표기.
 *
 * @param product 카드 상품
 * @param currency 선택 통화 코드
 * @returns 표기 (쿠폰 할인이 없거나 가격을 보이지 않는 상품이면 null)
 */
export declare const couponPriceText: (product: ProductCardProps["product"], currency: string) => string | null;
/**
 * 카드 가격 줄의 판매가 할인 판정.
 *
 * `sale_price` 가 판매가보다 낮을 때만 할인으로 본다(같으면 견적은 붙었지만 할인 없음). 취소선은 정가가 판매가보다 높으면
 * 정가, 아니면 판매가이고, 보이는 할인율은 그 취소선 가격 대비로 다시 잰다 — 정가 할인과 판매가 할인이 겹치면 고객은
 * 「정가에서 얼마나 싸졌나」를 본다.
 *
 * @param product 카드 상품
 * @returns 할인 여부·취소선 기준(정가/판매가)·보이는 할인율
 */
export declare const resolveSalePricing: (product: ProductCardProps["product"]) => {
    hasSale: boolean;
    strikeBase: "list_price" | "selling_price" | null;
    rate: number;
};
/** 등급 전용으로 지금 보는 사람이 살 수 없는 상품인가 */
export declare const isGradeLocked: (product: ProductCardProps["product"]) => boolean;
declare const ProductCard: React.FC<ProductCardProps>;
export default ProductCard;
