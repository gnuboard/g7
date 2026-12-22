// e2e:allow 구운 레이아웃의 조건식·문구 키만 잠근다 — 실 브라우저 표시는 2026-12-22 개발 서버 브라우저 실측으로 확인한다
/**
 * @file couponBenefitPrice.test.ts
 * @description 상품 상세의 쿠폰 적용가·적립 예정·결제수단별·수량별 금액과, 기본 옵션 추가금이 든 가격, 주문서 쿠폰 미리 선택 안내
 *
 * @vitest-environment jsdom
 */
import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { evaluateSafeExpression } from '@core/template-engine/SafeExpressionEvaluator';

const ROOT = resolve(__dirname, '../../..');
type Node = Record<string, any>;
const load = (path: string): Node => JSON.parse(readFileSync(join(ROOT, path), 'utf8'));

/** 조건에 맞는 첫 노드를 찾는다 */
function find(node: any, pred: (n: Node) => boolean): Node | undefined {
    if (!node || typeof node !== 'object') return undefined;
    if (!Array.isArray(node) && pred(node)) return node;
    for (const v of Object.values(node)) {
        const hit = find(v, pred);
        if (hit) return hit;
    }

    return undefined;
}
const byTestId = (root: Node, id: string) => find(root, (n) => n.props?.['data-testid'] === id)!;
const ev = (expr: string, ctx: Record<string, unknown>): any => evaluateSafeExpression(expr.trim().replace(/^\{\{/, '').replace(/\}\}$/, ''), ctx as any);

describe('상품 상세 — 쿠폰 적용가와 안내 줄', () => {
    const partial = load('layouts/partials/shop/detail/_benefit_price.json');
    const root = find(partial, (n) => n.id === 'product_benefit_price')!;
    const ctx = (data: Node, computed: Node = {}) => ({ _computed: computed, _global: { preferredCurrency: 'KRW' }, product: { data } });

    /**
     * @scenario case=detail_coupon_price_01
     *
     * @effects detail_coupon_price_01
     */
    it('값이 하나라도 있으면 블록이 보이고, 옛 응답·전화 문의·등급 숨김 상품이면 그리지 않는다', () => {
        expect(ev(root.if, ctx({}))).toBe(false);
        for (const data of [{ coupon_discount_amount: 1 }, { points_earning: 1 }, { payment_prices: [{}] }, { quantity_prices: [{}] }]) {
            expect(ev(root.if, ctx(data))).toBe(true);
            expect(ev(root.if, ctx(data, { isPhoneInquiry: true }))).toBe(false);
            expect(ev(root.if, ctx(data, { gradeHidden: true }))).toBe(false);
        }
    });

    /**
     * @scenario case=detail_coupon_price_02
     *
     * @effects detail_coupon_price_02
     */
    it('쿠폰 적용가는 쿠폰 할인이 있을 때만, 고른 통화 표기로 보인다', () => {
        const box = byTestId(partial, 'product-coupon-price');
        expect(ev(box.if, ctx({ coupon_discount_amount: 0 }))).toBe(false);
        expect(ev(box.if, ctx({ coupon_discount_amount: 3000 }))).toBe(true);
        const value = byTestId(partial, 'product-coupon-price-value');
        expect(ev(value.text, ctx({ coupon_price_formatted: '17,000원' }))).toBe('17,000원');
        expect(ev(value.text, ctx({ coupon_price_formatted: '17,000원', multi_currency_coupon_price: { KRW: { formatted: '₩17,000' } } }))).toBe('₩17,000');
    });

    /**
     * @scenario case=detail_coupon_price_03
     *
     * @effects detail_coupon_price_03
     */
    it('문구 키가 한국어·영어에 모두 있다', () => {
        const used = [...JSON.stringify(partial).matchAll(/shop\.sale\.([a-z_]+)/g)].map((m) => m[1]);
        expect(used.length).toBeGreaterThan(5);
        for (const locale of ['ko', 'en']) {
            const sale = load(`lang/partial/${locale}/shop.json`).sale;
            for (const key of [...used, 'coupon_price_badge', 'coupons_preselected']) expect(sale[key], `${locale}.${key}`).toBeTruthy();
        }
    });
});

describe('상품 상세 — 기본 옵션 추가금이 든 가격', () => {
    const computed = load('layouts/shop/show.json').computed as Record<string, string>;
    const at = (name: string, data: Node) => ev(computed[name], { product: { data }, _global: { preferredCurrency: 'KRW' } });

    /**
     * @scenario case=detail_default_option_price_01
     *
     * @effects detail_default_option_price_01
     */
    it('할인 전 금액·할인 판정·할인율은 base_price 기준이고 옛 응답이면 판매가 기준이다', () => {
        const data = { selling_price: 20000, base_price: 22000, base_price_formatted: '22,000원', sale_price: 19800 };
        expect([at('regularPrice', data), at('regularPriceText', data), at('saleActive', data), at('saleRate', data)]).toEqual([22000, '22,000원', true, 10]);
        expect(at('saleActive', { selling_price: 20000, base_price: 22000, sale_price: 22000 })).toBe(false);
        expect(at('saleActive', { selling_price: 20000, base_price: 22000, sale_price: 21000 })).toBe(true);
        expect([at('regularPriceText', { selling_price: 20000, selling_price_formatted: '20,000원' }), at('saleActive', { selling_price: 20000, sale_price: 18000 })]).toEqual(['20,000원', true]);
        expect(at('listRate', { selling_price: 20000, base_price: 20000, list_price: 25000, discount_rate: 20 })).toBe(20);
        expect(at('listRate', { selling_price: 20000, base_price: 22000, list_price: 25000, discount_rate: 20 })).toBe(12);
        expect(at('listRate', { selling_price: 20000, base_price: 26000, list_price: 25000, discount_rate: 20 })).toBe(0);
    });
});

describe('주문서 — 쿠폰 미리 선택 안내', () => {
    /**
     * @scenario case=checkout_preselected_notice_01
     *
     * @effects checkout_preselected_notice_01
     */
    it('미리 고른 쿠폰을 바꾸지 않았을 때만 보인다', () => {
        const note = byTestId(load('layouts/partials/shop/_checkout_discount.json'), 'checkout-coupons-preselected');
        expect(ev(note.if, { checkoutData: { data: { coupons_preselected: true } } })).toBe(true);
        expect(ev(note.if, { checkoutData: { data: { coupons_preselected: false } } })).toBe(false);
        expect(ev(note.if, { checkoutData: { data: {} } })).toBe(false);
    });
});
