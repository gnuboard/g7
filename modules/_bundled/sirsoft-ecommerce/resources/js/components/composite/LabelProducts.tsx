// e2e:allow 레이아웃 편집기 팔레트에서 놓는 표시 전용 블록 — 조회는 데이터소스가 하고 이 컴포넌트는 받은 목록을 그린다. 형태·머리 줄 분기는 LabelProducts.test.tsx 가, 편집기 삽입과 사용자 화면 렌더는 label-products-palette.spec.ts 와 브라우저 실측이 덮는다
/**
 * LabelProducts.tsx — 라벨 상품 진열 위젯 (이커머스 모듈 소유)
 *
 * 레이아웃 편집기 팔레트에서 어느 화면에나 놓는 상품 블록이다. 조회는 레이아웃 데이터소스가 하고
 * (`GET /api/modules/sirsoft-ecommerce/products/by-label`), 이 컴포넌트는 받은 라벨 정보와 상품을 그린다 —
 * 조회 조건(라벨·개수·정렬)은 데이터소스, 표시 속성(형태·제목·더보기)은 노드 속성이다.
 *
 * 라벨을 정하지 않았거나 꺼진·없는 라벨이면 방문자 화면에는 **아무것도 그리지 않는다**(빈 상자도 남기지 않는다).
 * 편집기 캔버스에서는 그 자리를 알 수 있게 안내 상자를 그린다.
 *
 * 모양은 템플릿이 오버라이드 판본으로 맞춘다 — 이 기본 판본은 오버라이드가 없는 템플릿에서도 읽을 수 있을 만큼만
 * 꾸미고, 이 모듈 접두 유틸리티(`ecommerce:`)만 쓴다.
 *
 * @since 1.4.3
 */

import React from 'react';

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

/** 상품 한 개 — 공개 상품 목록과 같은 모양에서 이 부품이 읽는 칸 */
export interface LabelProductsItem {
  /** 상품 ID */
  id?: number | string;

  /** 상품 코드 — 상세 주소에 쓴다 */
  product_code?: string;

  /** 이름 */
  name?: string | Record<string, string>;

  /** 이름(요청 언어) */
  name_localized?: string;

  /** 대표 이미지 주소 */
  thumbnail_url?: string | null;

  /** 판매가 표기 */
  selling_price_formatted?: string;

  /** 판매가 */
  selling_price?: number | null;

  /** 판매가 할인 후 가격 (할인이 없으면 판매가와 같다) */
  sale_price?: number | null;

  /** 판매가 할인 후 가격 표기 */
  sale_price_formatted?: string | null;

  /** 정가 표기 */
  list_price_formatted?: string;

  /** 할인율 */
  discount_rate?: number;

  /** 붙은 라벨 */
  labels?: Array<{ name?: string; color?: string; slug?: string | null }>;
}

/** 화면에 쓰는 문구 묶음 — 레이아웃이 `$t:` 로 번역해 넘긴다 */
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

  /** DOM id */
  id?: string;

  /** 바깥에서 더하는 클래스 */
  className?: string;

  /** 바깥에서 더하는 인라인 스타일 — 편집기의 「폭」 이 이 자리로 내려온다 */
  style?: React.CSSProperties;

  /** 레이아웃 편집기 주입 속성 (편집 모드 전용, 시각적 루트에 spread) */
  editorAttrs?: Record<string, unknown>;
}

/** 읽을 수 없는 색 값일 때의 바탕 */
const FALLBACK_COLOR = '#6B7280';

/**
 * 뱃지 색 짝을 고릅니다 — 바탕은 라벨 색, 글자는 검정·흰색 중 그 바탕과 대비가 큰 쪽.
 *
 * @param color 라벨 색
 * @return 바탕·글자 색
 */
export function badgeColors(color?: string): { backgroundColor: string; color: string } {
  const background = /^#[0-9a-f]{6}$/i.test(color ?? '') ? (color as string) : FALLBACK_COLOR;
  const [r, g, b] = [1, 3, 5]
    .map((at) => parseInt(background.slice(at, at + 2), 16) / 255)
    .map((v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));

  return { backgroundColor: background, color: 0.2126 * r + 0.7152 * g + 0.0722 * b > 0.179 ? '#000000' : '#ffffff' };
}

/**
 * 상품 이름을 고릅니다.
 *
 * @param item 상품
 * @return 표시할 이름
 */
function productName(item: LabelProductsItem): string {
  return item.name_localized ?? (typeof item.name === 'string' ? item.name : '');
}

/** 상품 한 칸 — 격자·가로 줄은 세로, 목록은 가로로 놓는다 */
function ProductItem({ item, view, base }: { item: LabelProductsItem; view: 'grid' | 'rail' | 'list'; base: string }): React.ReactElement {
  const row = view === 'list';
  // 판매가 할인 중이면 할인 후 가격을 보이고 판매가에 취소선을 긋는다
  const onSale = typeof item.sale_price === 'number' && item.sale_price < Number(item.selling_price ?? 0) && !!item.sale_price_formatted;
  const strike = onSale ? item.selling_price_formatted : Number(item.discount_rate ?? 0) > 0 ? item.list_price_formatted : null;

  return (
    <li className={view === 'rail' ? 'ecommerce:w-40 ecommerce:shrink-0' : 'ecommerce:min-w-0'} data-testid="lb-item">
      <a
        href={`${base}/products/${item.product_code ?? item.id}`}
        className={`ecommerce:flex ecommerce:min-w-0 ecommerce:gap-3 ecommerce:text-inherit ecommerce:no-underline ${row ? 'ecommerce:items-center ecommerce:py-3' : 'ecommerce:flex-col'}`}
      >
        <span
          className={`ecommerce:block ecommerce:shrink-0 ecommerce:overflow-hidden ecommerce:rounded-lg ecommerce:bg-gray-100 ecommerce:dark:bg-gray-700 ${row ? 'ecommerce:size-16' : 'ecommerce:aspect-square ecommerce:w-full'}`}
        >
          {item.thumbnail_url && (
            <img src={item.thumbnail_url} alt="" loading="lazy" className="ecommerce:block ecommerce:size-full ecommerce:object-cover" />
          )}
        </span>
        <span className="ecommerce:flex ecommerce:min-w-0 ecommerce:flex-1 ecommerce:flex-col ecommerce:gap-1">
          <span className="ecommerce:truncate ecommerce:font-medium">{productName(item)}</span>
          {(item.labels ?? []).length > 0 && (
            <span className="ecommerce:flex ecommerce:flex-wrap ecommerce:gap-1">
              {(item.labels ?? []).map((badge, index) => (
                <span
                  key={index}
                  data-testid="lb-badge"
                  className="ecommerce:max-w-full ecommerce:truncate ecommerce:rounded ecommerce:px-1.5 ecommerce:py-0.5 ecommerce:text-xs ecommerce:font-medium"
                  style={badgeColors(badge.color)}
                >
                  {badge.name}
                </span>
              ))}
            </span>
          )}
          <span className="ecommerce:flex ecommerce:flex-wrap ecommerce:items-baseline ecommerce:gap-x-2">
            <span className="ecommerce:font-bold">{onSale ? item.sale_price_formatted : item.selling_price_formatted}</span>
            {strike && (
              <span className="ecommerce:text-sm ecommerce:text-gray-500 ecommerce:line-through ecommerce:dark:text-gray-400">
                {strike}
              </span>
            )}
          </span>
        </span>
      </a>
    </li>
  );
}

/** 형태별 목록 모양 */
const LIST_CLASSES: Record<'grid' | 'rail' | 'list', string> = {
  grid: 'ecommerce:grid ecommerce:grid-cols-[repeat(auto-fill,minmax(10rem,1fr))] ecommerce:gap-4',
  rail: 'ecommerce:flex ecommerce:gap-4 ecommerce:overflow-x-auto',
  list: 'ecommerce:flex ecommerce:flex-col ecommerce:divide-y ecommerce:divide-gray-200 ecommerce:dark:divide-gray-700',
};

/**
 * 라벨 상품 진열 위젯.
 *
 * @param props 컴포넌트 속성
 * @return 렌더 결과 (그릴 것이 없으면 null)
 */
export const LabelProducts: React.FC<LabelProductsProps> = ({
  label,
  products,
  view = 'grid',
  showTitle = false,
  showMore = false,
  loading = false,
  shopBase = '/shop',
  emptyText,
  labels,
  id,
  className = '',
  style,
  editorAttrs,
}) => {
  const texts = labels ?? {};
  const items = Array.isArray(products) ? products : [];
  const base = shopBase === '/' ? '' : shopBase;
  const root = { id, className, 'data-testid': 'lb-root', ...editorAttrs };

  if (!label) {
    if (loading) return <div {...root} style={style} aria-busy="true" />;
    if (!editorAttrs) return null;

    return (
      <div {...root} style={style}>
        <p
          data-testid="lb-placeholder"
          className="ecommerce:m-0 ecommerce:rounded-lg ecommerce:border ecommerce:border-dashed ecommerce:border-blue-600 ecommerce:bg-blue-50 ecommerce:p-8 ecommerce:text-center ecommerce:text-sm ecommerce:text-blue-900 ecommerce:dark:border-blue-400 ecommerce:dark:bg-blue-950 ecommerce:dark:text-blue-100"
        >
          {texts.placeholder}
        </p>
      </div>
    );
  }

  return (
    <div {...root} style={style}>
      {(showTitle || (showMore && label.url)) && (
        <div data-testid="lb-head" className="ecommerce:mb-4 ecommerce:flex ecommerce:items-center ecommerce:justify-between ecommerce:gap-3">
          {showTitle ? <h2 className="ecommerce:m-0 ecommerce:min-w-0 ecommerce:truncate ecommerce:text-lg ecommerce:font-bold">{label.name}</h2> : <span />}
          {showMore && label.url && (
            <a
              href={label.url}
              aria-label={[label.name, texts.more].filter(Boolean).join(' ')}
              className="ecommerce:shrink-0 ecommerce:text-sm ecommerce:font-medium ecommerce:text-blue-600 ecommerce:no-underline ecommerce:dark:text-blue-400"
            >
              {texts.more}
            </a>
          )}
        </div>
      )}
      {items.length > 0 ? (
        <ul className={`ecommerce:m-0 ecommerce:list-none ecommerce:p-0 ${LIST_CLASSES[view] ?? LIST_CLASSES.grid}`} data-testid="lb-list">
          {items.map((item, index) => (
            <ProductItem key={item.id ?? index} item={item} view={view} base={base} />
          ))}
        </ul>
      ) : loading ? (
        <div data-testid="lb-loading" aria-busy="true" />
      ) : (
        <p data-testid="lb-empty" className="ecommerce:m-0 ecommerce:py-8 ecommerce:text-center ecommerce:text-sm ecommerce:text-gray-500 ecommerce:dark:text-gray-400">
          {emptyText}
        </p>
      )}
    </div>
  );
};

export default LabelProducts;
