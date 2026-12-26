/**
 * @file sale-display-names.test.ts
 * @description 할인 표시 이름 — 상세·장바구니·주문서·쿠폰·내 등급 화면이 「어느 등급이라서, 어느 할인이 얼마」 를 보인다
 *
 * 굽기 산출(layouts/*.json)의 식을 실제 앱과 같은 식 엔진(DataBindingEngine)으로 계산한다.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import { TranslationEngine } from '@core/template-engine/TranslationEngine';

import grade from '../../layouts/mypage/grade.json';
import cartItem from '../../layouts/partials/shop/_cart_item.json';
import cartSummary from '../../layouts/partials/shop/_cart_summary.json';
import checkoutItems from '../../layouts/partials/shop/_checkout_items.json';
import checkoutSummary from '../../layouts/partials/shop/_checkout_summary.json';
import couponCard from '../../layouts/partials/shop/coupons/_card.json';
import salePrice from '../../layouts/partials/shop/detail/_sale_price.json';

type Node = Record<string, any>;
const engine = new DataBindingEngine();
const helpers = {
  $localized: (v: any) => (v && typeof v === 'object' ? v.ko : v),
};

/** 글 안의 식을 모두 계산해 이어 붙인다 */
const render = (text: string, context: Node): string =>
  text.replace(/\{\{(?:raw:)?([\s\S]*?)\}\}/g, (_, expression) => String(engine.evaluateExpression(expression, { _global: {}, ...helpers, ...context }) ?? ''));
/** 트리에서 조건에 맞는 노드를 모두 찾는다 */
const findAll = (node: any, match: (n: Node) => boolean, out: Node[] = []): Node[] => {
  if (node == null || typeof node !== 'object') return out;
  if (!Array.isArray(node) && match(node)) out.push(node);
  Object.values(node).forEach((v) => findAll(v, match, out));
  return out;
};
/** 노드 아래의 모든 글 */
const texts = (node: any): string[] => findAll(node, (n) => typeof n.text === 'string').map((n) => n.text);
/** 식에 특정 이름이 든 글 하나 */
const textWith = (root: any, part: string): string => {
  const hit = texts(root).find((t) => t.includes(part));
  expect(hit, part).toBeDefined();
  return hit as string;
};

beforeEach(() => {
  // 문구 대신 「키(인자)」 를 돌려줘, 어느 문구에 어떤 값이 들어가는지 본다
  vi.spyOn(TranslationEngine.getInstance(), 'translate').mockImplementation(((key: string, _: unknown, p?: Record<string, unknown>) =>
    p ? `${key}(${Object.values(p).join(',')})` : key) as never);
});
afterEach(() => vi.restoreAllMocks());

const GRADE_LINE = { kind: 'grade', type: 'grade', label: '우대 할인', grade_label: '골드', amount_formatted: '1,000원', discount_amount_formatted: '1,000원' };
const EX_LINE = { ...GRADE_LINE, kind: 'exhibition', type: 'exhibition', label: '봄 기획전' };

describe('할인 표시 이름', () => {
  /**
   * @scenario case=detail_lines_name_each_discount
   *
   * @effects detail_lines_name_each_discount
   */
  it('상품 상세 — 할인 줄마다 종류·이름·등급 이름·금액이 있다', () => {
    const name = textWith(salePrice, 'saleLine.label');
    expect(render(name, { saleLine: GRADE_LINE })).toBe('shop.sale.summary_grade_named(골드) · 우대 할인');
    expect(render(name, { saleLine: EX_LINE })).toBe('shop.sale.summary_exhibition · 봄 기획전 (shop.sale.line_grade(골드))');
    expect(render(name, { saleLine: { type: 'timesale', label: '새벽 세일', badge_text: '새벽특가' } })).toBe('새벽특가 · 새벽 세일');
    expect(render(textWith(salePrice, 'saleLine.discount_amount_formatted'), { saleLine: GRADE_LINE })).toBe('-1,000원');
  });

  /**
   * @scenario case=emblem_rows_align_to_first_line
   *
   * @effects emblem_rows_align_to_first_line
   */
  it('장바구니·주문서 할인 줄 — 글이 두 줄로 접혀도 꼬리표·등급 배지·글이 첫 줄에 맞는다', () => {
    for (const layout of [cartItem, checkoutItems]) {
      const [row] = findAll(layout, (n) => n.iteration?.item_var === 'saleLine');
      expect(row.props.className).toContain('items-start');
      const [tagBox, emblem, text] = row.children;
      // Font Awesome 의 display·line-height 가 유틸리티를 이겨, 높이는 아이콘이 아니라 감싸개가 정한다
      expect(tagBox.name).toBe('Span');
      expect(tagBox.props.className).toMatch(/\bh-5\b.*\bitems-center\b/);
      expect(tagBox.children[0].name).toBe('Icon');
      expect(emblem.props.size).toBe('xs');
      expect(text.props.className).toMatch(/\bleading-5\b.*\bbreak-keep\b/);
    }
  });

  /**
   * @scenario case=emblem_locked_notice_is_centered
   *
   * @effects emblem_locked_notice_is_centered
   */
  it('상품 상세 등급 제한 안내 — 자물쇠·배지·글을 세로 가운데로 맞춘다', () => {
    const [box] = findAll(salePrice, (n) => n.props?.['data-testid'] === 'product-grade-locked');
    expect(box.props.className).toContain('items-center');
  });

  /**
   * @scenario case=cart_and_checkout_lines_name_each_discount
   *
   * @effects cart_and_checkout_lines_name_each_discount
   */
  it.each([['장바구니', cartItem], ['주문서', checkoutItems]])('%s 상품 줄 — 등급 이름과 할인액이 있다', (_, layout) => {
    const line = textWith(layout, 'saleLine.label');
    expect(render(line, { saleLine: GRADE_LINE })).toBe('shop.sale.summary_grade_named(골드) · 우대 할인 -1,000원');
    const usd = { ...GRADE_LINE, multi_currency_amount: { USD: { formatted: '$0.75' } } };
    expect(render(line, { saleLine: usd, _global: { preferredCurrency: 'USD' } })).toContain('-$0.75');
  });

  /**
   * @scenario case=summaries_name_the_grade
   *
   * @effects summaries_name_the_grade
   */
  it.each([['장바구니', cartSummary, 'cartItems'], ['주문서', checkoutSummary, 'checkoutData']])('%s 요약 — 등급 할인 줄에 등급 이름, 없으면 기본 문구', (_, layout, source) => {
    const line = textWith(layout, 'summary_grade_named');
    const data = (name: unknown) => ({ [source]: { data: { calculation: { metadata: { user_grade_snapshot: name ? { name } : null } } } } });
    expect(render(line, data({ ko: '골드' }))).toBe('shop.sale.summary_grade_named(골드)');
    expect(render(line, data(null))).toBe('shop.sale.summary_grade');
  });

  /**
   * @scenario case=coupon_card_shows_grade_only
   *
   * @effects coupon_card_shows_grade_only
   */
  it('쿠폰 받기 카드 — 등급 전용 줄은 등급이 정해진 쿠폰에만 보인다', () => {
    const line = findAll(couponCard, (n) => n.props?.['data-testid'] === 'coupon-grade-only')[0];
    const shown = (names?: string[]) => engine.evaluateExpression(line.if.slice(2, -2), { coupon: { target_grade_names: names } });
    expect(shown(['골드'])).toBe(true);
    expect(shown([])).toBe(false);
    expect(shown(undefined)).toBe(false);
  });

  /**
   * @scenario case=grade_table_shows_discounts
   *
   * @effects grade_table_shows_discounts
   */
  it('내 등급 — 등급표 혜택 칸에 상시할인이 들어 있다', () => {
    const cell = textWith(grade, 'gradeRow.discounts');
    expect(render(cell, { gradeRow: { discounts: [{ label: '전 상품', value_formatted: '5%' }] } })).toContain('mypage.grade.discount_benefit(전 상품,5%)');
  });
});
