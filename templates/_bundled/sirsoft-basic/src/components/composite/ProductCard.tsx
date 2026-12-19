/**
 * ProductCard 컴포넌트
 *
 * 상품 목록에서 개별 상품을 표시하는 카드 컴포넌트입니다.
 * 다중 통화를 지원하며, 할인율 뱃지를 표시합니다.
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
import { Icon } from '../basic/Icon';
import type { EditorAttrs } from '../../types';
import { LinkButton } from '../../support/LinkButton';
import { solidChipColors } from '../../support/accessibleColor';
import { sanitizeDeferred } from '../../support/inlineStyleDeferral';
import { mergeQueryIntoHref, useLocationSearch } from '../../support/navigationLink';
import { usePreferredCurrency } from '../../support/preferredCurrency';
import { getWishlistOverride, subscribeWishlistOverrides } from '../../support/wishlistOverrides';
import { quickAddToCartHandler, toggleWishlistQuickHandler } from '../../handlers/productQuickActions';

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
  value: number;
  formatted: string;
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
  const canAdd = product.sales_status === 'on_sale' && product.options_count !== 0 && product.is_phone_inquiry !== true;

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

  /**
   * 다중 통화 가격을 가져옵니다.
   * 선호 통화가 없으면 기본 포맷 가격을 반환합니다.
   */
  const getPrice = (field: 'selling_price' | 'list_price'): string | undefined => {
    const multiCurrencyField = `multi_currency_${field}` as keyof typeof product;
    const multiCurrencyData = product[multiCurrencyField] as Record<string, CurrencyPrice> | undefined;

    if (multiCurrencyData && multiCurrencyData[preferredCurrency]) {
      return multiCurrencyData[preferredCurrency].formatted;
    }

    const formattedField = `${field}_formatted` as keyof typeof product;
    return product[formattedField] as string | undefined;
  };

  const displayName = product.name_localized
    ?? (typeof product.name === 'string' ? product.name : '')
    ?? '';
  const sellingPrice = getPrice('selling_price');
  const listPrice = getPrice('list_price');
  const hasDiscount = product.discount_rate && product.discount_rate > 0;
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
        <Img
          src={product.thumbnail_url}
          alt={displayName}
          className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-200"
          // 카드 표시 폭은 최대 약 315px — md(가로 640)에 2배 밀도는 srcset 의 lg
          thumbPreset="md"
          loading="lazy"
        />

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
            {product.discount_rate}%
          </Span>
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
        <Div className="mt-2 flex items-baseline gap-2">
          <Span className="font-bold text-gray-900 dark:text-white">
            {product.is_phone_inquiry === true ? t('shop.phone_inquiry.label') : sellingPrice}
          </Span>
          {listPrice && hasDiscount && (
            <Span className="text-sm text-muted line-through">
              {listPrice}
            </Span>
          )}
        </Div>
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
