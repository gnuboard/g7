/**
 * @file shop-product-grid-empty-message.test.ts
 * @description 상품 목록 빈 상태 문구가 검색 여부에 맞게 하나만 나오는지.
 *
 * 결함(브라우저 실측 캠페인 D10): 빈 상태가 「등록된 상품이 없습니다.」와 「검색 결과가 없습니다.」를 늘 함께 그렸다.
 *   상품이 91개 있는 상점에서 검색 결과가 0건이면 「등록된 상품이 없습니다」로 잘못 안내했고, 검색하지 않은 빈 분류에도
 *   「검색 결과가 없습니다」가 붙었다. 다른 목록(게시판·마이페이지)처럼 검색어가 있을 때만 검색 결과 문구를 쓴다.
 */

import { describe, it, expect } from 'vitest';

import grid from '../../layouts/partials/shop/list/_product_grid.json';

type Node = Record<string, unknown>;

/** 조건에 맞는 노드를 트리에서 모두 모은다 */
function collect(node: unknown, match: (value: Node) => boolean, out: Node[] = []): Node[] {
  if (Array.isArray(node)) {
    node.forEach((child) => collect(child, match, out));

    return out;
  }

  if (node === null || typeof node !== 'object') {
    return out;
  }

  const value = node as Node;

  if (match(value)) {
    out.push(value);
  }

  Object.values(value).forEach((child) => collect(child, match, out));

  return out;
}

/** `{{ … }}` 식을 주어진 컨텍스트로 평가한다(식이 없으면 참) */
function evaluate(expr: unknown, ctx: Record<string, unknown>): boolean {
  if (typeof expr !== 'string') {
    return true;
  }

  const body = expr.trim().replace(/^\{\{/, '').replace(/\}\}$/, '');
  const names = Object.keys(ctx);

  // eslint-disable-next-line no-new-func
  return Boolean(new Function(...names, `return (${body});`)(...names.map((n) => ctx[n])));
}

/** 빈 상태 블록 안에서 주어진 문맥으로 보이는 문구 키들 */
function visibleMessages(ctx: Record<string, unknown>): string[] {
  const empty = collect(grid, (v) => typeof v.if === 'string' && (v.if as string).includes('.length === 0'))[0];

  expect(empty).toBeDefined();
  expect(evaluate(empty.if, ctx)).toBe(true);

  const texts: string[] = [];
  const walk = (node: unknown): void => {
    if (Array.isArray(node)) {
      node.forEach(walk);

      return;
    }

    if (node === null || typeof node !== 'object') {
      return;
    }

    const value = node as Node;

    if (!evaluate(value.if, ctx)) {
      return;
    }

    if (typeof value.text === 'string' && /shop\.no_(products|search_results)|emptyProductsText/.test(value.text)) {
      texts.push((value.text as string).replace(/^\$t:/, ''));
    }

    walk(value.children);
  };

  walk(empty.children);

  return texts;
}

const emptyProducts = { data: { data: [] } };

describe('상품 목록 빈 상태 문구', () => {
  /**
   * @scenario search=with_keyword
   * @effects search_message_only
   */
  it('검색어가 있으면 「검색 결과가 없습니다」만 보인다', () => {
    expect(visibleMessages({ products: emptyProducts, query: { keyword: 'zz' }, _computed: {} })).toEqual(['shop.no_search_results']);
  });

  /**
   * @scenario search=without_keyword
   * @effects no_products_message_only
   */
  it('검색어가 없으면 「등록된 상품이 없습니다」만 보인다', () => {
    expect(visibleMessages({ products: emptyProducts, query: {}, _computed: {} })).toEqual(['shop.no_products']);
    expect(visibleMessages({ products: emptyProducts, query: { keyword: '', category: '3' }, _computed: {} })).toEqual(['shop.no_products']);
  });

  /**
   * @scenario search=screen_text
   * @effects screen_text_only
   */
  it('화면이 빈 문구(emptyProductsText)를 주면 그 문구 하나만 보인다 — 검색어가 있어도 기본 안내는 붙지 않는다', () => {
    const ctx = { products: emptyProducts, _computed: { emptyProductsText: '라벨 문구' } };
    expect(visibleMessages({ ...ctx, query: {} })).toEqual(['{{_computed?.emptyProductsText}}']);
    expect(visibleMessages({ ...ctx, query: { keyword: 'zz' } })).toEqual(['{{_computed?.emptyProductsText}}']);
  });
});
