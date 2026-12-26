// e2e:allow 판매가 할인 가격·배지·등급 잠금 표시 — 이 작업자는 브라우저 실행이 금지돼 Vitest(ProductCard.salePrice.test.tsx)로 대체하고, 총괄의 9절 Chrome 실측 매트릭스가 화면을 잰다.
/**
 * ProductCard 컴포넌트
 *
 * 상품 목록에서 개별 상품을 표시하는 카드 컴포넌트입니다.
 * 다중 통화를 지원하며, 할인율 뱃지를 표시합니다.
 *
 * 판매가 할인: 응답에 `sale_price` 가 있고 판매가보다 낮으면 정가(없으면 판매가)를 취소선으로,
 * 판매가 할인 후 가격을 본 가격으로 보이고 할인율은 그 취소선 가격 대비로 다시 잰다. 정액이 든 할인(`sale_discount_display`
 * = amount)은 율 대신 1개 할인액(「3,000원 할인」)으로 보인다 — 취소선이 정가면 정가와의 차이다. `sale_badges` 는 이름 위 칩
 * (타임세일은 남은 시간). 등급 전용 상품(`grade_restriction.purchasable === false`)은 사진 아래 잠금 띠를 그리고
 * 담기 단추를 그리지 않는다 — 서버도 담기를 422 로 막는다.
 */

import React, { useState, useSyncExternalStore } from 'react';

// @ts-ignore - DOMPurify 타입 정의 없음
import DOMPurify from 'dompurify';

// 기본 컴포넌트 import
import { Div } from '../basic/Div';
import { Button } from '../basic/Button';
import { Span } from '../basic/Span';
import { H3 } from '../basic/H3';
import { Img } from '../basic/Img';
import { GradeEmblem, type GradeIconSpec } from './GradeEmblem';
import { Icon } from '../basic/Icon';
import type { EditorAttrs } from '../../types';
import { LinkButton } from '../../support/LinkButton';
import { solidChipColors } from '../../support/accessibleColor';
import { sanitizeDeferred } from '../../support/inlineStyleDeferral';
import { mergeQueryIntoHref, useLocationSearch } from '../../support/navigationLink';
import { usePreferredCurrency } from '../../support/preferredCurrency';
import { getWishlistOverride, subscribeWishlistOverrides } from '../../support/wishlistOverrides';
import { formatCurrencyHandler } from '../../handlers/formatCurrency';
import { quickAddToCartHandler, toggleWishlistQuickHandler } from '../../handlers/productQuickActions';
import { SaleCountdown } from './SaleCountdown';

const t = (key: string, params?: Record<string, string | number>): string =>
  (window as any).G7Core?.t?.(key, params) ?? key;

/**
 * 레이아웃 편집기 미리보기 화면인가 — 엔진은 미리보기에서 `_global.__isPreview` 를 세운다.
 * 미리보기에서 담기·찜을 누르면 실제 장바구니·찜 목록이 바뀌므로 단추를 그리기만 한다.
 */
const isLayoutPreview = (): boolean => !!(window as any).G7Core?.state?.get?.()?.__isPreview;

// G7Core.dispatch() navigate 헬퍼
// preserveListQuery 면 목록 컨텍스트 왕복 규약(공개 #75)에 따라 현재 URL 의 목록 상태를 승계한다.
const navigate = (path: string, preserveListQuery = false) => {
  (window as any).G7Core?.dispatch?.({
    handler: 'navigate',
    params: preserveListQuery ? { path, mergeQuery: true, query: {} } : { path },
  });
};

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
export const saleBadgeText = (badge: SaleBadge): string => {
  if (badge.type === 'grade') {
    return badge.grade_label ? t('shop.sale.badge_grade_named', { grade: badge.grade_label }) : (badge.label || t('shop.sale.badge_grade'));
  }
  const name = badge.type === 'timesale' ? (badge.badge_text || t('shop.sale.badge_timesale')) : (badge.label || t('shop.sale.badge_exhibition'));
  return badge.grade_label ? `${name} · ${t('shop.sale.line_grade', { grade: badge.grade_label })}` : name;
};

/** 배지·잠금 띠의 글자 앞에 두는 작은 등급 엠블럼 (이름은 옆 글자에 있다) */
const BadgeEmblem: React.FC<{ badge?: GradeBadge | null; size?: 'xs' | 'sm' }> = ({ badge, size = 'xs' }) =>
  badge ? (
    <GradeEmblem name={badge.name} color={badge.badge_color} iconSpec={badge.badge_icon_spec} size={size} className="shrink-0" />
  ) : null;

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
 * 상품 카드 컴포넌트
 *
 * @example
 * ```tsx
 * <ProductCard
 *   product={{
 *     id: 1,
 *     name: "프리미엄 울 코트",
 *     thumbnail_url: "/images/product1.jpg",
 *     primary_category: "의류",
 *     selling_price: 189000,
 *     selling_price_formatted: "189,000원",
 *     list_price: 259000,
 *     list_price_formatted: "259,000원",
 *     discount_rate: 27,
 *     multi_currency_selling_price: {
 *       KRW: { value: 189000, formatted: "189,000원" },
 *       USD: { value: 159, formatted: "$159.00" }
 *     }
 *   }}
 * />
 * ```
 *
 * @example
 * ```json
 * // 레이아웃 JSON에서 사용
 * {
 *   "type": "composite",
 *   "name": "ProductCard",
 *   "props": { "product": "{{product}}" }
 * }
 * ```
 */
/**
 * rating_avg(0~5)를 0.5 단위로 반올림하여 별 아이콘 배열을 반환합니다.
 * 반환값: 5개 원소, 각각 'full' | 'half' | 'empty'
 */
const getStarTypes = (avg: number): Array<'full' | 'half' | 'empty'> => {
  const rounded = Math.round(avg * 2) / 2; // 0.5 단위 반올림
  return [1, 2, 3, 4, 5].map((pos) => {
    if (rounded >= pos) return 'full';
    if (rounded >= pos - 0.5) return 'half';
    return 'empty';
  });
};

/**
 * 판매가 자리에 기본 옵션의 추가금을 더한 금액(`base_price`)을 넣은 상품을 만듭니다.
 *
 * 카드 가격은 기본 옵션 1개를 살 때의 금액이다. 추가금이 없거나 옛 응답이면 상품을 그대로 돌려준다. 정가 할인율은 바뀐
 * 판매가 기준으로 다시 잰다(정가보다 비싸지면 정가 할인으로 보이지 않는다).
 *
 * @param product 카드 상품
 * @returns 가격 표시에 쓸 상품
 */
export const withDefaultOptionPrice = <T extends ProductCardProps['product']>(product: T): T => {
  const base = product.base_price;
  if (typeof base !== 'number' || base === Number(product.selling_price ?? 0)) return product;
  const list = Number(product.list_price ?? 0);

  return {
    ...product,
    selling_price: base,
    selling_price_formatted: product.base_price_formatted ?? product.selling_price_formatted,
    multi_currency_selling_price: product.multi_currency_base_price ?? undefined,
    discount_rate: (product.discount_rate ?? 0) > 0 && list > base ? Math.round(((list - base) / list) * 100) : 0,
  };
};

/**
 * 쿠폰을 쓰면 더 싸지는 상품의 쿠폰 적용가 표기.
 *
 * @param product 카드 상품
 * @param currency 선택 통화 코드
 * @returns 표기 (쿠폰 할인이 없거나 가격을 보이지 않는 상품이면 null)
 */
export const couponPriceText = (product: ProductCardProps['product'], currency: string): string | null =>
  product.is_phone_inquiry !== true && Number(product.coupon_discount_amount ?? 0) > 0
    ? (product.multi_currency_coupon_price?.[currency]?.formatted ?? product.coupon_price_formatted ?? null)
    : null;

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
export const resolveSalePricing = (product: ProductCardProps['product']): {
  hasSale: boolean;
  strikeBase: 'list_price' | 'selling_price' | null;
  rate: number;
} => {
  const selling = Number(product.selling_price ?? 0);
  const list = Number(product.list_price ?? 0);
  const sale = product.sale_price;
  // 정가 할인 판정은 종전과 같다(할인율이 있으면 정가 취소선) — 옛 응답 계약을 바꾸지 않는다
  const hasListDiscount = (product.discount_rate ?? 0) > 0 && (list > 0 || product.list_price_formatted != null);
  const hasSale = product.is_phone_inquiry !== true && typeof sale === 'number' && sale >= 0 && sale < selling;
  if (!hasSale) {
    return { hasSale: false, strikeBase: hasListDiscount ? 'list_price' : null, rate: hasListDiscount ? (product.discount_rate ?? 0) : 0 };
  }
  const base = hasListDiscount && list > selling ? list : selling;
  const rate = base > 0 ? Math.round(((base - (sale as number)) / base) * 100) : 0;
  return { hasSale: true, strikeBase: hasListDiscount && list > selling ? 'list_price' : 'selling_price', rate };
};

/**
 * 상점의 기본 통화 코드 — 선택 통화 환산 값이 없을 때 가격에 쓰이는 통화다.
 *
 * @returns 기본 통화 코드 (설정을 읽지 못하면 undefined — 포맷터가 다시 고른다)
 */
const baseCurrencyCode = (): string | undefined => {
  const state = (window as any).G7Core?.state?.get?.();
  const setting = state?.modules?.['sirsoft-ecommerce']?.language_currency;

  return state?.defaultCurrency || setting?.default_currency || setting?.currencies?.find((c: { is_default?: boolean }) => c.is_default)?.code;
};

/**
 * 정가(취소선)와 할인 후 가격의 차이 문구.
 *
 * 화면에 보이는 두 가격의 차이여야 하므로 선택 통화의 환산 값끼리 뺀다. 환산 값이 하나라도 없으면 화면도 기본 통화 가격을
 * 보이므로 기본 통화로 뺀다.
 *
 * @param product 카드 상품
 * @param currency 선택 통화 코드
 * @returns 통화 기호가 붙은 금액
 */
const listPriceGapText = (product: ProductCardProps['product'], currency: string): string => {
  const amountOf = (prices?: Record<string, CurrencyPrice> | null): number | undefined => prices?.[currency]?.price ?? prices?.[currency]?.value;
  const list = amountOf(product.multi_currency_list_price);
  const sale = amountOf(product.multi_currency_sale_price);
  const converted = list !== undefined && sale !== undefined;
  const value = converted ? list - sale : Number(product.list_price ?? 0) - Number(product.sale_price ?? 0);

  return formatCurrencyHandler({ handler: 'formatCurrency', params: { value, currencyCode: converted ? currency : baseCurrencyCode() } });
};

/** 등급 전용으로 지금 보는 사람이 살 수 없는 상품인가 */
export const isGradeLocked = (product: ProductCardProps['product']): boolean =>
  !!product.grade_restriction && product.grade_restriction.purchasable === false;

/** 카드 위 둥근 단추 공통 모양 — 이미지 위에 놓이므로 반투명 바탕으로 어느 사진 위에서도 보이게 한다 */
const ACTION_BUTTON_CLASS =
  'inline-flex items-center justify-center w-10 h-10 rounded-full bg-white/90 dark:bg-gray-900/80 text-gray-700 dark:text-gray-200 border border-gray-200 dark:border-gray-700 shadow-sm hover:bg-white dark:hover:bg-gray-900 hover:text-gray-900 dark:hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed';

interface ProductCardActionsProps {
  product: ProductCardProps['product'];
  /** 상품 이름 (단추 이름에 넣는다) */
  name: string;
  /** 편집기·미리보기 — 그리기만 하고 동작하지 않는다 */
  inert: boolean;
}

/**
 * 카드 위 장바구니·찜 단추
 *
 * 카드 본체가 링크라 단추를 그 안에 넣을 수 없다(대화형 요소 중첩). 카드의 형제로 이미지 오른쪽 위에 겹쳐 놓는다.
 * - 찜 단추는 찜 여부를 아는 응답에서만 그린다 — 모르는 채 누르면 이미 찜한 상품이 해제될 수 있다.
 * - 담기 단추는 판매 중이고 구매할 수 있는 옵션이 있는 상품에만 그린다(전화 문의 상품은 그리지 않는다).
 */
const ProductCardActions: React.FC<ProductCardActionsProps> = ({ product, name, inert }) => {
  const [cartBusy, setCartBusy] = useState(false);
  const [wishBusy, setWishBusy] = useState(false);
  const override = useSyncExternalStore(
    subscribeWishlistOverrides,
    () => getWishlistOverride(product.id),
    () => undefined,
  );

  const wishKnown = typeof product.is_wishlisted === 'boolean';
  const wished = override ?? product.is_wishlisted === true;
  // 등급 전용으로 살 수 없는 상품은 담기 단추를 그리지 않는다(서버도 grade_restricted 로 막는다)
  const canAdd = product.sales_status === 'on_sale' && product.options_count !== 0 && product.is_phone_inquiry !== true && !isGradeLocked(product);

  if (!wishKnown && !canAdd) return null;

  const stop = (event: React.MouseEvent) => {
    event.preventDefault();
    event.stopPropagation();
  };

  const handleCart = async (event: React.MouseEvent) => {
    stop(event);
    if (inert || cartBusy) return;
    setCartBusy(true);
    try {
      await quickAddToCartHandler({ params: { product } });
    } finally {
      setCartBusy(false);
    }
  };

  const handleWish = async (event: React.MouseEvent) => {
    stop(event);
    if (inert || wishBusy) return;
    setWishBusy(true);
    try {
      await toggleWishlistQuickHandler({ params: { product } });
    } finally {
      setWishBusy(false);
    }
  };

  return (
    <Div data-card-actions="" className="absolute top-2 right-2 z-10 flex flex-col gap-2">
      {wishKnown && (
        <Button
          type="button"
          data-card-action="wishlist"
          aria-label={t('shop.product_card.wishlist', { name })}
          aria-pressed={wished}
          disabled={wishBusy}
          onClick={handleWish}
          className={ACTION_BUTTON_CLASS}
        >
          {wishBusy ? (
            <Icon name="spinner" className="animate-spin" />
          ) : (
            <Icon name="heart" iconStyle={wished ? 'solid' : 'regular'} className={wished ? 'text-red-500 dark:text-red-400' : ''} />
          )}
        </Button>
      )}
      {canAdd && (
        <Button
          type="button"
          data-card-action="cart"
          aria-label={t('shop.product_card.add_to_cart', { name })}
          disabled={cartBusy}
          onClick={handleCart}
          className={ACTION_BUTTON_CLASS}
        >
          <Icon name={cartBusy ? 'spinner' : 'shopping-cart'} className={cartBusy ? 'animate-spin' : ''} />
        </Button>
      )}
    </Div>
  );
};

/**
 * 카드 사진 오른쪽 아래의 라벨 뱃지 묶음
 *
 * 카드 본체가 링크라 뱃지 링크를 그 안에 넣을 수 없다(대화형 요소 중첩). 사진 칸과 같은 자리·같은 비율의 투명한 층을
 * 카드의 형제로 겹쳐 놓는다 — 층은 누름을 받지 않아 빈 자리는 그대로 카드가 눌리고, 뱃지만 누름을 받는다.
 * 보이는 칩은 20px 이고 위아래 2px 씩 넓혀 누르는 높이를 24px 로 맞춘다(줄 간격은 그만큼 줄여 서로 겹치지 않는다).
 */
const ProductCardLabels: React.FC<{ labels: ProductLabel[]; base: string }> = ({ labels, base }) => (
  <Div data-card-labels="" className="absolute inset-x-px top-px aspect-square overflow-hidden pointer-events-none">
    <Div className="absolute bottom-1.5 right-2 flex gap-x-1 flex-wrap justify-end">
      {labels.map((label, idx) => {
        // 바탕은 운영자 라벨 색 그대로, 글자는 검정·흰색 중 그 바탕과 대비가 큰 쪽 — 흰 글자 고정이면 밝은 라벨 색
        // (초록·노랑 500 등)에서 2 안팎으로 읽히지 않는다. 읽을 수 없는 색 값은 기본 회색으로 그린다.
        const chip = solidChipColors(label.color) ?? solidChipColors('#6b7280')!;
        const badge = (
          <Span
            className="text-xs font-medium px-1.5 py-0.5 rounded"
            style={{ backgroundColor: chip.background, color: chip.color }}
          >
            {label.name}
          </Span>
        );
        if (!label.slug) {
          return (
            <Span key={idx} className="inline-flex py-0.5">
              {badge}
            </Span>
          );
        }
        // 뱃지는 전체 상품 목록을 그 라벨로 거른 화면으로 간다(목록의 라벨 칩과 같은 목적지). 라벨 전용 화면은
        // 메뉴·주소 복사·위젯 「더보기」로만 연다. 지금 목록의 다른 조건은 이어받지 않는다.
        const labelPath = `${base}/products?label=${encodeURIComponent(label.slug)}`;
        return (
          <LinkButton
            key={idx}
            href={labelPath}
            onNavigate={() => navigate(labelPath)}
            aria-label={t('shop.product_card.label_link', { name: label.name })}
            className="pointer-events-auto py-0.5 rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-500"
          >
            {badge}
          </LinkButton>
        );
      })}
    </Div>
  </Div>
);

const ProductCard: React.FC<ProductCardProps> = ({
  product,
  onClick,
  showActions = true,
  shopBase = '/shop',
  preserveListQuery = false,
  className = '',
  id,
  editorAttrs,
}) => {
  // 쿼리만 바꾸는 같은 화면 이동 뒤에도 링크 href 가 새 쿼리를 합치도록 주소를 구독한다(props 가 같아 엔진이 다시 그리지 않는다)
  useLocationSearch(preserveListQuery && !onClick);
  const preferredCurrency = usePreferredCurrency();
  // 가격 줄은 기본 옵션 추가금을 더한 금액으로 그린다
  const priced = withDefaultOptionPrice(product);
  const couponPrice = couponPriceText(product, preferredCurrency);

  /**
   * 다중 통화 가격을 가져옵니다.
   * 선호 통화가 없으면 기본 포맷 가격을 반환합니다.
   */
  const getPrice = (field: 'selling_price' | 'list_price' | 'sale_price'): string | undefined => {
    const multiCurrencyField = `multi_currency_${field}` as keyof typeof priced;
    const multiCurrencyData = priced[multiCurrencyField] as Record<string, CurrencyPrice> | undefined;

    if (multiCurrencyData && multiCurrencyData[preferredCurrency]) {
      return multiCurrencyData[preferredCurrency].formatted;
    }

    const formattedField = `${field}_formatted` as keyof typeof priced;
    return priced[formattedField] as string | undefined;
  };

  const displayName = product.name_localized
    ?? (typeof product.name === 'string' ? product.name : '')
    ?? '';
  const pricing = resolveSalePricing(priced);
  const sellingPrice = getPrice('selling_price');
  const listPrice = getPrice('list_price');
  // 판매가 할인이 있으면 본 가격은 할인 후 단가, 취소선은 정가(없으면 판매가)
  const mainPrice = pricing.hasSale ? (getPrice('sale_price') ?? sellingPrice) : sellingPrice;
  const strikePrice = pricing.strikeBase === 'list_price' ? listPrice : pricing.strikeBase === 'selling_price' ? sellingPrice : undefined;
  // 정액이 든 판매가 할인은 율 대신 1개 할인액으로 보인다 — 율로 반올림하면 0% 인 작은 정액도 보인다
  // 취소선이 정가면 이번 할인액이 아니라 취소선과의 차이를 보인다 (Q12) — 정율 배지(resolveSalePricing)와 같은 기준이다
  const discountAmountText = pricing.hasSale && product.sale_discount_display === 'amount'
    ? (pricing.strikeBase === 'list_price'
      ? listPriceGapText(priced, preferredCurrency)
      : (product.multi_currency_sale_discount_amount?.[preferredCurrency]?.formatted ?? product.sale_discount_amount_formatted ?? null))
    : null;
  const hasDiscount = pricing.rate > 0 || !!discountAmountText;
  const discountLabel = discountAmountText ? t('shop.sale.amount_off', { amount: discountAmountText }) : `${pricing.rate}%`;
  const saleBadges = (product.sale_badges ?? []).filter((b) => b && b.type);
  const gradeLocked = isGradeLocked(product);
  const isNotOnSale = product.sales_status && product.sales_status !== 'on_sale';
  const labels = product.labels ?? [];

  /**
   * HTML 하이라이트가 있으면 sanitize하여 반환합니다.
   * mark 태그만 허용하여 XSS를 방지합니다.
   */
  const sanitizeHighlight = (html: string): string => {
    const config = { ALLOWED_TAGS: ['mark'], ALLOWED_ATTR: [] };

    // 결과에는 style 속성이 남지 않지만(ALLOWED_ATTR 비움), 원문에 style 속성이 있으면 정화기가 문자열을 파싱하는 것만으로
    // 엄격한 스타일 정책 위반이 보고된다. 코어 본문 서식 지연 장치가 있으면 그 장치로 정화해 파싱 전에 style 을 걷는다(서식은
    // 설정이 금지하므로 버려져 입힐 것이 없다). 장치가 없으면(옛 코어) 종전 그대로다 (공개 #163).
    return sanitizeDeferred(html, config) ?? (DOMPurify.sanitize(html, config) as unknown as string);
  };

  const nameHighlighted = product.name_highlighted;
  const descriptionHighlighted = product.description_highlighted;

  const base = shopBase === '/' ? '' : shopBase;
  // 상세 페이지는 product_code 기준 라우팅. code 미제공 시 id 로 폴백(하위호환).
  const detailPath = `${base}/products/${product.product_code ?? product.id}`;

  const handleClick = () => {
    if (onClick) {
      onClick(product.id);
    } else {
      navigate(detailPath, preserveListQuery);
    }
  };

  const inEditor = (editorAttrs !== undefined && editorAttrs !== null) || isLayoutPreview();
  const actions = showActions ? <ProductCardActions product={product} name={displayName} inert={inEditor} /> : null;

  const labelBadges = labels.length > 0 ? <ProductCardLabels labels={labels} base={base} /> : null;

  const cardClassName = `block w-full h-full text-left group bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden hover:shadow-lg transition-shadow cursor-pointer ${className}`;

  const content = (
    <>
      {/* 이미지 영역 */}
      <Div className="relative aspect-square overflow-hidden bg-gray-100 dark:bg-gray-700">
        {/* 상품 이미지 */}
        {product.thumbnail_url ? (
          <Img
            src={product.thumbnail_url}
            alt={displayName}
            className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-200"
            // 카드 표시 폭은 최대 약 315px — md(가로 640)에 2배 밀도는 srcset 의 lg
            thumbPreset="md"
            loading="lazy"
          />
        ) : (
          <Div className="w-full h-full flex items-center justify-center text-gray-600 dark:text-gray-300">
            <Icon name="image" size="3x" className="opacity-50" />
          </Div>
        )}

        {/* 판매 상태 오버레이 */}
        {isNotOnSale && (
          <Div className="absolute inset-0 bg-black/70 flex items-center justify-center">
            <Span className={`text-lg font-bold ${
              product.sales_status === 'sold_out' ? 'text-red-200' :
              product.sales_status === 'suspended' ? 'text-amber-300' :
              'text-blue-300'
            }`} style={{ textShadow: '0 1px 4px rgba(0,0,0,0.6)' }}>
              {product.sales_status_label ?? product.sales_status}
            </Span>
          </Div>
        )}

        {/* 할인율 뱃지 (좌상단) - 품절/판매중단 시 숨김 */}
        {hasDiscount && product.sales_status !== 'sold_out' && product.sales_status !== 'suspended' && (
          <Span className="absolute top-2 left-2 px-2 py-1 bg-red-600 dark:bg-red-600 text-white dark:text-white text-xs font-bold rounded">
            {discountLabel}
          </Span>
        )}

        {/* 등급 전용 잠금 띠 — 보이되 살 수 없는 상품 */}
        {gradeLocked && (
          <Div data-grade-locked="" className="absolute inset-x-0 bottom-0 flex items-center gap-1.5 px-3 py-2 bg-gray-900/85 dark:bg-gray-950/85 text-white dark:text-white text-xs font-medium">
            <Icon name="lock" />
            <BadgeEmblem badge={product.grade_restriction?.min_grade_badge} size="sm" />
            <Span className="min-w-0 truncate">
              {t('shop.sale.grade_locked', { grade: product.grade_restriction?.min_grade_name ?? '' })}
            </Span>
          </Div>
        )}
      </Div>

      {/* 상품 정보 */}
      <Div className="p-4">
        {/* 카테고리 및 브랜드 */}
        <Div className="flex items-center gap-1.5 flex-wrap">
          {product.primary_category && (
            <Span className="inline-block text-xs font-medium text-blue-600 dark:text-blue-400 bg-blue-50 dark:bg-blue-900/30 px-2 py-0.5 rounded">
              {product.primary_category}
            </Span>
          )}
          {product.brand_name && (
            <Span className="text-xs text-muted">
              {product.brand_name}
            </Span>
          )}
        </Div>

        {/* 판매가 할인 배지 — 타임세일은 남은 시간을 센다 */}
        {saleBadges.length > 0 && product.is_phone_inquiry !== true && (
          <Div data-sale-badges="" className="mt-1.5 flex flex-wrap items-center gap-1">
            {saleBadges.map((badge, idx) => (
              <Span
                key={`${badge.type}-${idx}`}
                data-sale-badge={badge.type}
                title={badge.label ?? undefined}
                className={
                  badge.type === 'timesale'
                    ? 'inline-flex items-center gap-1 max-w-full text-xs font-semibold px-1.5 py-0.5 rounded bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-300'
                    : badge.type === 'grade'
                      ? 'inline-flex items-center gap-1 max-w-full wrap-anywhere text-xs font-semibold px-1.5 py-0.5 rounded bg-amber-50 dark:bg-amber-900/30 text-amber-800 dark:text-amber-300'
                      : 'inline-flex items-center gap-1 max-w-full wrap-anywhere text-xs font-semibold px-1.5 py-0.5 rounded bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300'
                }
              >
                {badge.type === 'timesale' ? (
                  <>
                    <BadgeEmblem badge={badge.grade_badge} />
                    <Span className="min-w-0 break-keep wrap-anywhere">{saleBadgeText(badge)}</Span>
                    {badge.ends_at && <SaleCountdown endsAt={badge.ends_at} serverTime={badge.server_time} showIcon={false} expiredText={t('shop.sale.ended_short')} />}
                  </>
                ) : (
                  <>
                    <BadgeEmblem badge={badge.grade_badge} />
                    <Span className="min-w-0 break-keep wrap-anywhere">{saleBadgeText(badge)}</Span>
                  </>
                )}
              </Span>
            ))}
          </Div>
        )}

        {/* 상품명 */}
        {nameHighlighted ? (
          <Div
            className="mt-1 font-medium text-gray-900 dark:text-white line-clamp-1 [&_mark]:bg-yellow-200 [&_mark]:dark:bg-yellow-500/40 [&_mark]:px-0.5 [&_mark]:rounded"
            dangerouslySetInnerHTML={{ __html: sanitizeHighlight(nameHighlighted) }}
          />
        ) : (
          <H3 className="mt-1 font-medium text-gray-900 dark:text-white line-clamp-1">
            {displayName}
          </H3>
        )}

        {/* 상품 설명 — 검색 결과는 강조 태그를 그리고, 목록의 기본설명은 운영자가 적은 글자 그대로 보인다 */}
        {descriptionHighlighted ? (
          <Div
            className="mt-1 text-sm text-gray-600 dark:text-gray-400 line-clamp-2 [&_mark]:bg-yellow-200 [&_mark]:dark:bg-yellow-500/40 [&_mark]:px-0.5 [&_mark]:rounded"
            dangerouslySetInnerHTML={{ __html: sanitizeHighlight(descriptionHighlighted) }}
          />
        ) : product.short_description ? (
          <Div className="mt-1 text-sm text-gray-600 dark:text-gray-400 line-clamp-2">
            {product.short_description}
          </Div>
        ) : null}

        {/* 별점 영역 */}
        <Div className="mt-1.5 flex items-center gap-1">
          {getStarTypes(product.rating_avg ?? 0).map((type, idx) => (
            <Span
              key={idx}
              className={`text-xs ${type === 'empty' ? 'text-gray-500 dark:text-gray-500' : 'text-yellow-700 dark:text-yellow-400'}`}
            >
              {type === 'full' && <i className="fa-solid fa-star" />}
              {type === 'half' && <i className="fa-solid fa-star-half-stroke" />}
              {type === 'empty' && <i className="fa-regular fa-star" />}
            </Span>
          ))}
          <Span className="text-xs text-gray-600 dark:text-gray-400 ml-0.5">
            {(product.rating_avg ?? 0).toFixed(1)}
          </Span>
          <Span className="text-xs text-muted">
            ({product.review_count ?? 0})
          </Span>
        </Div>

        {/* 가격 영역 */}
        <Div className="mt-2 flex flex-wrap items-baseline gap-x-2">
          {pricing.hasSale && strikePrice && (
            <Span data-price-strike="" className="w-full text-sm text-muted line-through">
              {strikePrice}
            </Span>
          )}
          {pricing.hasSale && hasDiscount && (
            <Span data-price-rate="" className="font-bold text-red-600 dark:text-red-400">
              {discountLabel}
            </Span>
          )}
          <Span data-price-main="" className="font-bold text-gray-900 dark:text-white">
            {product.is_phone_inquiry === true ? t('shop.phone_inquiry.label') : mainPrice}
          </Span>
          {!pricing.hasSale && strikePrice && hasDiscount && (
            <Span data-price-strike="" className="text-sm text-muted line-through">
              {strikePrice}
            </Span>
          )}
        </Div>
        {/* 쿠폰 적용가 배지 */}
        {couponPrice && (
          <Div className="mt-1">
            <Span data-coupon-price="" className="inline-flex items-center max-w-full text-xs font-semibold px-1.5 py-0.5 rounded bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200">
              {t('shop.sale.coupon_price_badge', { price: couponPrice })}
            </Span>
          </Div>
        )}
      </Div>
    </>
  );

  // 상세로 가는 카드는 링크 — 가운데 클릭·Ctrl+클릭으로 새 탭에 연다. 목록 문맥을 승계하면 href 에도 같은 쿼리를 싣는다.
  // 레이아웃이 onClick 으로 따로 처리하는 카드는 주소를 알 수 없으므로 단추 그대로다.
  // 겉 칸이 편집기 식별 속성과 id 를 받고, 카드 본체(링크·단추)·라벨 뱃지·장바구니·찜 단추가 그 안의 형제로 선다 —
  // 단추를 링크 안에 넣으면 대화형 요소가 겹쳐 키보드·보조 기술이 둘을 가르지 못한다.
  if (onClick) {
    return (
      <Div className="relative h-full" id={id} {...(editorAttrs as Record<string, unknown>)}>
        <Button onClick={handleClick} className={cardClassName}>
          {content}
        </Button>
        {labelBadges}
        {actions}
      </Div>
    );
  }

  return (
    <Div className="relative h-full" id={id} {...(editorAttrs as Record<string, unknown>)}>
      <LinkButton
        href={preserveListQuery ? mergeQueryIntoHref(detailPath) : detailPath}
        onNavigate={handleClick}
        className={cardClassName}
      >
        {content}
      </LinkButton>
      {labelBadges}
      {actions}
    </Div>
  );
};

export default ProductCard;
