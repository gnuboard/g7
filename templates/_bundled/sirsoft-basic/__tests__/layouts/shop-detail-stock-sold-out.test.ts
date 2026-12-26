/**
 * @file shop-detail-stock-sold-out.test.ts
 * @description 상품 상세 — 살 수 있는 옵션이 모두 재고 0(또는 품절·비활성)이면 판매상태가 「판매중」이어도 품절로 안내하고 담기·바로 구매를 잠근다
 *
 * 결함(2차 브라우저 실측 D23): 옵션이 하나뿐인 상품의 재고가 주문으로 0 이 되어도 상세는 「수량·총 금액·바로 구매·장바구니 담기」 를
 * 그대로 보였다(회원·비회원). 누르면 서버가 「구매할 수 없는 상품이 있습니다.」 로 거절한다. 옵션이 여럿인 상품은 품절 조합을
 * 「(품절)」 로 잠그는데(계산 optionChoices), 옵션 하나 경로는 재고를 보지 않았다. 판매상태 안내는 운영자가 고른 sales_status 만 본다.
 *
 * @scenario-manifest tests/scenarios/shop-detail-stock-sold-out.yaml
 */

import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect } from 'vitest';

type Node = Record<string, any>;
const LAYOUTS = path.resolve(__dirname, '../../layouts');
const load = (rel: string) => JSON.parse(fs.readFileSync(path.join(LAYOUTS, rel), 'utf8'));

function collect(node: unknown, pred: (n: Node) => boolean, out: Node[] = []): Node[] {
  if (!node || typeof node !== 'object') return out;
  if (!Array.isArray(node) && pred(node as Node)) out.push(node as Node);
  for (const v of Object.values(node as Node)) collect(v, pred, out);
  return out;
}

const show = load('shop/show.json');
const card = load('partials/shop/detail/_purchase_card.json');

/** 레이아웃 계산식을 product·_local·$computed 로 평가 */
function evaluate(expr: string, scope: Record<string, unknown>): unknown {
  const body = String(expr).trim().replace(/^\{\{([\s\S]*)\}\}$/, '$1');
  // eslint-disable-next-line no-new-func
  return new Function(...Object.keys(scope), `return (${body});`)(...Object.values(scope));
}

const soldOutProduct = { id: 1, sales_status: 'on_sale', has_options: true, option_groups: [{ name_localized: '규격', values_localized: ['기본'] }], options: [{ id: 9, stock_quantity: 0, is_sold_out: true, is_active: true, option_values_localized: { 규격: '기본' } }], abilities: { can_order: true }, additional_options: [] };
const inStockProduct = { ...soldOutProduct, options: [{ ...soldOutProduct.options[0], stock_quantity: 1, is_sold_out: false }] };

function computedOf(product: Node): Record<string, unknown> {
  const out: Record<string, unknown> = {};
  for (const c of show.computed ? Object.entries(show.computed) : []) {
    out[c[0]] = evaluate(String(c[1]), { product: { data: product }, _local: {}, _global: {}, $t: (k: string) => k });
  }
  return out;
}

describe('상품 상세 — 재고로 품절', () => {
  // @scenario check=computed
  // @effects detail_locks_purchase_when_every_option_is_out_of_stock
  it('계산 purchaseSoldOut 이 모든 옵션 재고 0 이면 참, 재고가 있으면 거짓', () => {
    expect(computedOf(soldOutProduct).purchaseSoldOut).toBe(true);
    expect(computedOf(inStockProduct).purchaseSoldOut).toBe(false);
  });

  // @scenario check=card_buttons
  // @effects detail_locks_purchase_when_every_option_is_out_of_stock
  it.each(['buy-now', 'add-to-cart'])('구매 카드 %s 단추가 품절이면 잠긴다', (testid) => {
    const btn = collect(card, (n) => n.props?.['data-testid'] === testid)[0];
    expect(btn, testid).toBeTruthy();
    const scope = (product: Node) => ({ product: { data: product }, _local: {}, _global: {}, $computed: computedOf(product) });
    expect(evaluate(btn.props.disabled, scope(soldOutProduct))).toBeTruthy();
    expect(evaluate(btn.props.disabled, scope(inStockProduct))).toBeFalsy();
  });

  // @scenario check=mobile_bar
  // @effects mobile_bar_shows_sold_out_label_on_stock_out
  it('모바일 구매 줄도 품절이면 담기·바로 구매를 잠그고 「품절」 을 보인다', () => {
    const bar = collect(show, (n) => n.props && 'cartDisabled' in n.props && 'buyDisabled' in n.props)[0];
    expect(bar).toBeTruthy();
    const scope = (product: Node) => ({ product: { data: product }, _local: {}, _global: {}, $computed: computedOf(product), $t: (k: string) => k });
    expect(evaluate(bar.props.cartDisabled, scope(soldOutProduct))).toBe(true);
    expect(evaluate(bar.props.buyDisabled, scope(soldOutProduct))).toBe(true);
    expect(evaluate(bar.props.soldOutLabel, scope(soldOutProduct))).toBe('shop.product.sold_out');
    expect(evaluate(bar.props.cartDisabled, scope(inStockProduct))).toBe(false);
  });

  // @scenario check=notice
  // @effects detail_shows_sold_out_notice_on_stock_out
  it('판매상태 안내 줄이 재고 품절에도 나온다', () => {
    const notice = collect(show, (n) => typeof n.if === 'string' && n.if.includes("sales_status !== 'on_sale'") && JSON.stringify(n).includes('status_message_sold_out'))[0];
    expect(notice).toBeTruthy();
    const scope = (product: Node) => ({ product: { data: product }, _local: {}, _global: {}, $computed: computedOf(product) });
    expect(evaluate(notice.if, scope(soldOutProduct))).toBeTruthy();
    expect(evaluate(notice.if, scope(inStockProduct))).toBeFalsy();
  });
});
