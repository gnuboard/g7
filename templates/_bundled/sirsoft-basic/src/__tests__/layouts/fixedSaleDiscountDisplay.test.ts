// e2e:allow 구운 레이아웃의 조건식·문구 키만 잠근다 — 실 브라우저 표시(상품 상세 「1,500원 할인」·기획전 배지·묶음 안내·카드)와 장바구니·주문서 금액은 2026-12-20 개발 서버 브라우저 실측으로 확인했다
/**
 * @file fixedSaleDiscountDisplay.test.ts
 * @description 정액 판매가 할인은 금액으로 보인다
 *
 * 상품 상세 가격(_sale_price)은 응답 `sale_discount_display` 가 amount 면 율 대신 「1,500원 할인」을, 기획전 상세 머리
 * 배지와 상품 묶음 안내는 정액 줄의 1개당 금액을 율 배지와 따로 보인다. 구운 레이아웃(.json)의 조건식·문구 키를 직접
 * 평가하고, 문구 키가 한국어·영어에 있는지 본다.
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { evaluateSafeExpression } from '@core/template-engine/SafeExpressionEvaluator';

const TEMPLATE_ROOT = resolve(__dirname, '../../..');

type Node = Record<string, any>;

const load = (path: string): Node => JSON.parse(readFileSync(join(TEMPLATE_ROOT, path), 'utf8'));

/**
 * 조건에 맞는 첫 노드를 찾습니다.
 *
 * @param node 시작 노드
 * @param pred 판정
 * @return 찾은 노드 또는 undefined
 */
function find(node: any, pred: (n: Node) => boolean): Node | undefined {
    if (Array.isArray(node)) {
        for (const n of node) {
            const hit = find(n, pred);
            if (hit) return hit;
        }

        return undefined;
    }
    if (node && typeof node === 'object') {
        if (pred(node)) return node;
        for (const v of Object.values(node)) {
            const hit = find(v, pred);
            if (hit) return hit;
        }
    }

    return undefined;
}

/**
 * `{{식}}` 하나를 주어진 문맥으로 평가합니다.
 *
 * @param expr `{{...}}` 식
 * @param ctx 문맥
 * @return 평가 값
 */
function ev(expr: string, ctx: Record<string, unknown>): unknown {
    const body = expr.trim().replace(/^\{\{/, '').replace(/\}\}$/, '');
    // eslint-disable-next-line no-new-func
    return new Function(...Object.keys(ctx), `return (${body});`)(...Object.values(ctx));
}

const lang = (locale: string) => load(`lang/partial/${locale}/shop.json`);

describe('상품 상세 가격 — 정액은 금액 표기', () => {
    const partial = load('layouts/partials/shop/detail/_sale_price.json');
    const rate = find(partial, (n) => n.props?.['data-testid'] === 'product-sale-rate')!;
    const amount = find(partial, (n) => n.props?.['data-testid'] === 'product-sale-amount')!;
    const ctx = (display: string) => ({
        _computed: { saleRate: 15 },
        _global: { preferredCurrency: 'KRW' },
        product: { data: { sale_discount_display: display, sale_discount_amount_formatted: '1,500원', multi_currency_sale_discount_amount: { KRW: { formatted: '1,500원' } } } },
    });

    /**
     * @scenario case=fixed_display_detail_amount
     *
     * @effects fixed_display_detail_amount
     */
    it('amount 면 율을 숨기고 1개 할인액을 보인다', () => {
        expect(ev(rate.if, ctx('amount'))).toBe(false);
        expect(ev(amount.if, ctx('amount'))).toBe(true);
        expect(amount.text).toContain('$t:shop.sale.amount_off|amount=');
        expect(ev(amount.text.split('amount=')[1], ctx('amount'))).toBe('1,500원');
    });

    /**
     * @scenario case=fixed_display_detail_rate_unchanged
     *
     * @effects fixed_display_detail_amount
     */
    it('rate(또는 옛 응답)는 종전대로 율', () => {
        expect(ev(rate.if, ctx('rate'))).toBe(true);
        expect(ev(amount.if, ctx('rate'))).toBe(false);
        expect(ev(amount.if, { ...ctx('rate'), product: { data: {} } })).toBe(false);
    });
});

describe('상품 상세 가격 — 정가 할인과 정액이 겹칠 때', () => {
    const amount = find(load('layouts/partials/shop/detail/_sale_price.json'), (n) => n.props?.['data-testid'] === 'product-sale-amount')!;
    const expr = amount.text.split('amount=')[1];
    const $t = (k: string) => ({ 'sirsoft-ecommerce.currency.krw_prefix': '', 'sirsoft-ecommerce.currency.krw_suffix': '원' } as Record<string, string>)[k] ?? k;
    const data = {
        list_price: 12000, selling_price: 10000, discount_rate: 17, sale_price: 8000, sale_discount_display: 'amount', sale_discount_amount_formatted: '2,000원',
        multi_currency_list_price: { KRW: { price: 12000 }, USD: { price: 8.78 } },
        multi_currency_sale_price: { KRW: { price: 8000 }, USD: { price: 5.85 } },
        multi_currency_sale_discount_amount: { KRW: { formatted: '2,000원' }, USD: { formatted: '$1.46' } },
    };
    const currencies = [{ code: 'KRW', symbol: '₩', decimal_places: 0, is_default: true }, { code: 'USD', symbol: '$', decimal_places: 2 }];
    const at = (code: string, over: Record<string, unknown> = {}, list: unknown = currencies) =>
        evaluateSafeExpression(expr.trim().replace(/^\{\{/, '').replace(/\}\}$/, ''), { $t, _global: { preferredCurrency: code, availableCurrencies: list }, product: { data: { ...data, ...over } } } as any);

    /**
     * @scenario case=fixed_display_detail_list_price_gap
     *
     * @effects fixed_display_detail_list_price_gap
     */
    it('취소선이 정가면 정가와 할인가의 차이를, 선택 통화로 보인다', () => {
        expect(at('KRW')).toBe('4,000원');
        expect(at('USD')).toBe('$2.93');
    });

    /**
     * @scenario case=fixed_display_detail_list_price_gap
     *
     * @effects fixed_display_detail_list_price_gap
     */
    it('취소선이 판매가면(정가 할인 없음) 종전대로 이번 할인액이고, 통화 설정을 모르면 서버가 만든 문구로 돌아간다', () => {
        expect(at('KRW', { list_price: 10000, discount_rate: 0 })).toBe('2,000원');
        expect(at('USD', { discount_rate: 0 })).toBe('$1.46');
        expect(at('KRW', {}, null)).toBe('2,000원');
    });
});

describe('기획전 상세 — 정액 배지·묶음 안내', () => {
    /**
     * @scenario case=fixed_display_exhibition_badges
     *
     * @effects fixed_display_exhibition_badges
     */
    it('머리 배지와 묶음 안내가 1개당 금액이 있을 때만 서고 금액 문구 키를 쓴다', () => {
        const page = load('layouts/shop/exhibition.json');
        const badge = find(page, (n) => n.id === 'exhibition_discount_badge_amount')!;
        expect(ev(badge.if, { exhibition: { data: { discount_badge_amount: 2000 } } })).toBe(true);
        expect(ev(badge.if, { exhibition: { data: { discount_badge_amount: null } } })).toBe(false);
        expect(badge.text).toContain('$t:shop.exhibitions.discount_badge_amount|amount=');

        const section = load('layouts/partials/shop/exhibitions/_section_products.json');
        const note = find(section, (n) => typeof n.id === 'string' && n.id.startsWith('exhibition_products_discount_amount_'))!;
        expect(ev(note.if, { section: { discount_amount: 1000 } })).toBe(true);
        expect(ev(note.if, { section: { discount_amount: null, discount_rate: 10 } })).toBe(false);
        expect(note.text).toContain('$t:shop.exhibitions.section_discount_amount|amount=');
    });

    /**
     * @scenario case=fixed_display_lang_keys
     *
     * @effects fixed_display_exhibition_badges
     */
    it('금액 문구 키가 한국어·영어에 있고 {{amount}} 자리를 갖는다', () => {
        for (const locale of ['ko', 'en']) {
            const l = lang(locale);
            expect(l.sale.amount_off).toContain('{{amount}}');
            expect(l.exhibitions.discount_badge_amount).toContain('{{amount}}');
            expect(l.exhibitions.section_discount_amount).toContain('{{amount}}');
        }
    });
});

describe('마이페이지 주문 상품의 할인 내역', () => {
    /**
     * @scenario case=order_item_discount_basis_note
     *
     * @effects order_item_discount_basis_note
     */
    it('펼침 첫 줄에 「주문 당시 전체 기준」을 적는다 — 줄을 나눠도 규칙 줄 금액은 주문 때 값이다', () => {
        const list = find(load('layouts/partials/mypage/orders/_items.json'), (n) => n.name === 'Ul' && (n.children ?? []).some((c: Node) => c.iteration?.item_var === 'saleLine'))!;
        expect(list.children[0].text).toBe('$t:mypage.order_detail.sale_discount_order_time_basis');
        for (const locale of ['ko', 'en']) {
            expect(load(`lang/partial/${locale}/mypage.json`).order_detail.sale_discount_order_time_basis).toBeTruthy();
        }
    });
});
