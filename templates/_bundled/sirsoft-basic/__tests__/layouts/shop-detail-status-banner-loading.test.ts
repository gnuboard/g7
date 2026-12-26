/**
 * 상품 상세의 판매 상태 안내 — 상품을 받기 전에는 그리지 않는다
 *
 * 아직 받지 않은 상품은 판매 상태가 없어 「판매 중이 아님」으로 읽혔고, 판매 중인 상품에도
 * 「출시예정 상품입니다」가 잠깐 보였다.
 */
import { describe, expect, it } from 'vitest';
import show from '../../layouts/shop/show.json';

/** 조건식이 판매 상태를 따지는 안내 노드를 찾는다 */
function banner(node: any): any {
  if (!node || typeof node !== 'object') return null;
  if (typeof node.if === 'string' && node.if.includes("sales_status !== 'on_sale' || $computed.purchaseSoldOut")) return node;
  for (const value of Object.values(node)) {
    const found = banner(value);
    if (found) return found;
  }
  return null;
}

const shown = (product: any, purchaseSoldOut = false) =>
  Boolean(new Function('product', '$computed', `return (${banner(show).if.replace(/^\{\{|\}\}$/g, '')});`)(product, { purchaseSoldOut }));

describe('상품 상세 판매 상태 안내', () => {
  // @scenario load=pending
  // @effects product_status_banner_waits_for_product
  it('상품을 받기 전에는 보이지 않는다', () => {
    expect(shown({})).toBe(false);
    expect(shown({}, true)).toBe(false);
    expect(shown({ data: null })).toBe(false);
  });

  // @scenario load=on_sale
  // @scenario load=not_on_sale
  // @effects product_status_banner_only_when_not_purchasable
  it('받은 뒤에는 판매 중이 아니거나 품절일 때만 보인다', () => {
    expect(shown({ data: { id: 1, sales_status: 'on_sale' } })).toBe(false);
    expect(shown({ data: { id: 1, sales_status: 'on_sale' } }, true)).toBe(true);
    for (const status of ['sold_out', 'suspended', 'coming_soon']) expect(shown({ data: { id: 1, sales_status: status } })).toBe(true);
  });
});
