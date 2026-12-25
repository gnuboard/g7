// e2e:allow 템플릿 오버라이드 판본 — 모양만 바꾼 표시 전용 컴포넌트. 분기는 LabelProducts.override.test.tsx 가, 편집기 삽입과 사용자 화면 렌더는 label-products-palette.spec.ts 와 브라우저 실측이 덮는다
/**
 * LabelProducts.tsx — 라벨 상품 진열 위젯의 sirsoft-basic 판본 (이커머스 모듈 컴포넌트 대체)
 *
 * 이커머스 모듈(`sirsoft-ecommerce`)이 제공하는 `LabelProducts` 를 이 템플릿의 상품 카드(`ProductCard`)와
 * 가로 줄(`ProductRail`)로 갈아끼운 판본이다. 등재는 `components.json` 의 `overrides` 다.
 *
 * **계약(props)은 모듈 판본과 같아야 한다.** 레이아웃·편집기 팔레트는 모듈이 선언한 props 로 노드를 만들기 때문에,
 * 여기서 이름이나 뜻을 바꾸면 편집기에서 고른 값이 조용히 버려진다. 모양만 바꾼다.
 *
 * 폭에 따라 달라지는 것은 엔진 폭으로 고른다(`useViewportWidth`) — 편집기 미리보기 폭을 따라야 한다.
 *
 * @since 1.5.1
 */

import React from 'react';
import type { EditorAttrs } from '../../../types';
import { solidChipColors } from '../../../support/accessibleColor';
import { LinkButton } from '../../../support/LinkButton';
import { MoreLink } from '../../../support/MoreLink';
import { usePreferredCurrency } from '../../../support/preferredCurrency';
import { Div } from '../../basic/Div';
import { H2 } from '../../basic/H2';
import { Icon } from '../../basic/Icon';
import { Img } from '../../basic/Img';
import { P } from '../../basic/P';
import { Span } from '../../basic/Span';
import ProductCard, { couponPriceText, resolveSalePricing, withDefaultOptionPrice } from '../../composite/ProductCard';
import { ProductRail } from '../../composite/ProductRail';
import { pickByWidth, useViewportWidth } from '../../layout/viewportWidth';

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
 * 목록 형태의 한 줄 — 사진 64×64·이름·라벨 뱃지·가격. 줄 전체가 상세 링크라 뱃지는 글자다.
 */
const ListRow: React.FC<{ item: LabelProductsItem; base: string; currency: string }> = ({ item: source, base, currency }) => {
  const item = withDefaultOptionPrice(source);
  const couponPrice = couponPriceText(item, currency);
  const href = `${base}/products/${item.product_code ?? item.id}`;
  const name = item.name_localized ?? (typeof item.name === 'string' ? item.name : '');
  const selling = item.multi_currency_selling_price?.[currency]?.formatted ?? item.selling_price_formatted;
  const list = item.multi_currency_list_price?.[currency]?.formatted ?? item.list_price_formatted;
  // 판매가 할인 — 격자·가로 줄의 상품 카드와 같은 판정으로 할인 후 가격과 취소선을 고른다
  const pricing = resolveSalePricing(item);
  const price = pricing.hasSale ? (item.multi_currency_sale_price?.[currency]?.formatted ?? item.sale_price_formatted ?? selling) : selling;
  const strike = pricing.strikeBase === 'selling_price' ? selling : pricing.strikeBase === 'list_price' ? list : undefined;

  return (
    <LinkButton
      href={href}
      onNavigate={() => (window as any).G7Core?.dispatch?.({ handler: 'navigate', params: { path: href } })}
      data-testid="lb-row"
      className="w-full justify-start gap-3 py-3 text-left text-gray-900 dark:text-white"
    >
      <Span className="block size-16 shrink-0 overflow-hidden rounded-lg bg-gray-100 dark:bg-gray-700">
        {item.thumbnail_url ? (
          <Img src={item.thumbnail_url} alt="" thumbPreset="sm" loading="lazy" className="size-full object-cover" />
        ) : (
          <Span className="flex size-full items-center justify-center text-gray-600 dark:text-gray-300">
            <Icon name="image" size="lg" className="opacity-50" />
          </Span>
        )}
      </Span>
      <Span className="block min-w-0 flex-1">
        <Span className="block truncate font-medium">{name}</Span>
        {(item.labels ?? []).length > 0 && (
          <Span className="mt-1.5 flex flex-wrap gap-1">
            {(item.labels ?? []).map((label, index) => {
              const chip = solidChipColors(label.color) ?? solidChipColors('#6b7280')!;
              return (
                <Span
                  key={index}
                  data-testid="lb-badge"
                  className="max-w-full truncate rounded px-1.5 py-0.5 text-xs font-medium"
                  style={{ backgroundColor: chip.background, color: chip.color }}
                >
                  {label.name}
                </Span>
              );
            })}
          </Span>
        )}
      </Span>
      <Span className="block shrink-0 text-right">
        <Span className="block font-bold">{price}</Span>
        {strike && <Span className="block text-xs text-muted line-through">{strike}</Span>}
        {couponPrice && (
          <Span data-coupon-price="" className="block text-xs font-semibold text-orange-800 dark:text-orange-300">
            {(window as any).G7Core?.t?.('shop.sale.coupon_price_badge', { price: couponPrice }) ?? couponPrice}
          </Span>
        )}
      </Span>
    </LinkButton>
  );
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
  const viewportWidth = useViewportWidth();
  const currency = usePreferredCurrency();
  const texts = labels ?? {};
  const items = Array.isArray(products) ? products : [];
  const base = shopBase === '/' ? '' : shopBase;
  const root = { id, className, 'data-testid': 'lb-root', ...(editorAttrs as Record<string, unknown>) };

  if (!label) {
    if (loading) return <Div {...root} style={style} aria-busy="true" />;
    // 방문자 화면에는 빈 상자도 남기지 않는다. 편집기에서는 고를 자리를 보여야 하므로 안내 상자를 그린다
    if (!editorAttrs) return null;

    return (
      <Div {...root} style={style}>
        <P
          data-testid="lb-placeholder"
          className="rounded-lg border border-dashed border-blue-600 dark:border-blue-400 bg-blue-50 dark:bg-blue-900/30 p-8 text-center text-sm text-blue-900 dark:text-blue-100"
        >
          {texts.placeholder}
        </P>
      </Div>
    );
  }

  const title = showTitle ? label.name : undefined;
  const moreHref = showMore ? label.url : undefined;
  const cards = items.map((item, index) => (
    <ProductCard key={item.id ?? index} product={item} shopBase={shopBase} />
  ));

  // 가로 줄은 ProductRail 의 머리 줄(제목·이전·다음)을 그대로 쓴다
  if (view === 'rail' && items.length > 0) {
    return (
      <Div {...root} style={style}>
        <ProductRail title={title} prevLabel={texts.prev} nextLabel={texts.next} moreHref={moreHref} moreLabel={texts.more}>
          {cards}
        </ProductRail>
      </Div>
    );
  }

  return (
    <Div {...root} style={style}>
      {(title || moreHref) && (
        <Div data-testid="lb-head" className="mb-4 flex items-center justify-between gap-3">
          {title ? <H2 className="min-w-0 truncate text-lg font-bold text-gray-900 dark:text-white">{title}</H2> : <Span />}
          {moreHref && <MoreLink href={moreHref} label={texts.more} context={label.name} />}
        </Div>
      )}
      {items.length === 0 ? (
        loading ? (
          <Div data-testid="lb-loading" aria-busy="true" />
        ) : (
          <P
            data-testid="lb-empty"
            className="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-4 py-10 text-center text-sm text-muted"
          >
            {emptyText}
          </P>
        )
      ) : view === 'list' ? (
        <Div
          data-testid="lb-list"
          className="divide-y divide-gray-200 dark:divide-gray-700 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-4"
        >
          {items.map((item, index) => (
            <ListRow key={item.id ?? index} item={item} base={base} currency={currency} />
          ))}
        </Div>
      ) : (
        <Div
          data-testid="lb-grid"
          className={`grid gap-4 ${pickByWidth(viewportWidth, 'grid-cols-2', { sm: 'grid-cols-3', lg: 'grid-cols-4' })}`}
        >
          {cards}
        </Div>
      )}
    </Div>
  );
};

export default LabelProducts;
