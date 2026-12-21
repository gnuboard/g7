/**
 * @file currencyPreviewDecimals.test.ts
 * @description 관리자 상품 폼의 통화 환산 미리보기가 정수로 뭉개지지 않고 통화의 소수 자릿수까지 보이는지 (N1·N2, PO 최종 결정 7·8)
 *
 * - calculateCurrencyPrices: 기준 통화 값은 기준 통화 자릿수까지, 외화는 끝자리 처리 뒤 그 통화 자릿수까지(이진 잔차 없음)
 * - priceHandlers.calculateCurrencyPrice: 종전에는 늘 정수 반올림 — 이제 통화의 끝자리 설정·소수 자릿수를 따른다
 * - 추가옵션 선택지 환산 미리보기(레이아웃 인라인): 기본 통화 base_unit 으로 나누고(÷1000 고정 아님) 그 통화 자릿수로 적는다
 */

import { describe, it, expect } from 'vitest';
import { calculateCurrencyPricesHandler } from '../../handlers/calculateCurrencyPrices';
import { calculateCurrencyPrice } from '../../handlers/priceHandlers';
import productOptionsPartial from '../../../layouts/admin/partials/admin_ecommerce_product_form/_partial_product_options.json';
import { ev, findAll, helpers } from '../utils/layoutActionRunner';

const USD_BASE = [
    { code: 'USD', is_default: true, base_unit: 1, exchange_rate: null, decimal_places: 2, symbol: '$' },
    { code: 'KRW', is_default: false, base_unit: 1000, exchange_rate: 1300, rounding_unit: '1', rounding_method: 'floor', decimal_places: 0, symbol: '₩' },
    { code: 'EUR', is_default: false, base_unit: 1, exchange_rate: 0.92, rounding_unit: '0.01', rounding_method: 'round', decimal_places: 2, symbol: '€' },
];
const KRW_BASE = [
    { code: 'KRW', is_default: true, base_unit: 1000, exchange_rate: null, decimal_places: 0, symbol: '₩' },
    { code: 'USD', is_default: false, base_unit: 1, exchange_rate: 0.75, rounding_unit: '0.01', rounding_method: 'round', decimal_places: 2, symbol: '$' },
];

describe('통화 환산 미리보기 — 소수 자릿수 (N2)', () => {
    // @scenario case=currency_preview_keeps_currency_decimals
    // @effects currency_preview_keeps_currency_decimals
    it('calculateCurrencyPrices: 기준 통화는 기준 자릿수까지, 외화는 그 통화 자릿수까지(이진 잔차 없음)', () => {
        const r = calculateCurrencyPricesHandler({ basePrice: '19.999', currencies: USD_BASE as any }, {} as any);
        expect(r.USD.price).toBe(20);
        const r2 = calculateCurrencyPricesHandler({ basePrice: 3, currencies: USD_BASE as any }, {} as any);
        expect(r2.EUR.price).toBe(2.76); // 0.92 × 3 = 2.7600000000000002 → 2.76 (toBeCloseTo 가 아니라 정확히)
        expect(r2.KRW.price).toBe(3900);
    });

    // @scenario case=currency_preview_keeps_currency_decimals
    // @effects currency_preview_keeps_currency_decimals
    it('priceHandlers.calculateCurrencyPrice: 소수 통화는 센트까지 — 종전처럼 정수로 반올림하지 않는다', () => {
        const usd = KRW_BASE[1] as any;
        expect(calculateCurrencyPrice(5000, usd, 'round', 1000)).toBe(3.75); // 종전 Math.round → 4
        const eur = USD_BASE[2] as any;
        expect(calculateCurrencyPrice(19.99, eur, 'round', 1)).toBe(18.39); // 19.99 × 0.92 = 18.3908
        const krw = USD_BASE[1] as any;
        expect(calculateCurrencyPrice(20.5, krw, 'round', 1)).toBe(26650); // 정수 통화는 정수(끝자리 floor 1원) — 서버 환산(CurrencyConversionService::applyRounding)과 같은 식
    });
});

describe('추가옵션 선택지 환산 미리보기 (N1·N2)', () => {
    const span = findAll(productOptionsPartial, (n) => typeof n?.iteration?.item_var === 'string' && n.iteration.item_var === 'addValCur')[0]
        ?? findAll(productOptionsPartial, (n) => JSON.stringify(n?.iteration ?? '').includes('addValCur'))[0];
    const text = (price: number, currencies: any[], cur: any) => ev(span.text, {
        ...helpers(), addVal: { price_adjustment: price }, addValCur: cur,
        _global: { modules: { 'sirsoft-ecommerce': { language_currency: { currencies } } } },
    });

    // @scenario case=additional_option_preview_uses_base_unit_and_decimals
    // @effects additional_option_preview_uses_base_unit_and_decimals
    it('달러 기준 상점: 1.25 달러 추가금을 base_unit 1 로 나눠 원화 1,625 원으로 보인다(÷1000 고정이면 1.63)', () => {
        expect(span).toBeTruthy();
        expect(text(1.25, USD_BASE, USD_BASE[1])).toBe('₩ ' + (1625).toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 0 }));
        expect(text(1.25, USD_BASE, USD_BASE[2])).toBe('€ ' + (1.15).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
    });

    // @scenario case=additional_option_preview_uses_base_unit_and_decimals
    // @effects additional_option_preview_uses_base_unit_and_decimals
    it('원화 기준 상점: 5,000 원 추가금이 3.75 달러로 보이고, 센트 자리를 늘 두 자리로 적는다', () => {
        expect(text(5000, KRW_BASE, KRW_BASE[1])).toBe('$ ' + (3.75).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
        expect(text(4000, KRW_BASE, KRW_BASE[1])).toBe('$ ' + (3).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
    });

    // @scenario case=additional_option_preview_uses_base_unit_and_decimals
    // @effects additional_option_preview_uses_base_unit_and_decimals
    it('선택지 추가금 입력칸은 소수를 받는다(step any — 서버가 기준 통화 자릿수로 반올림)', () => {
        const input = findAll(productOptionsPartial, (n) => typeof n?.props?.id === 'string' && n.props.id.includes('_price_adjustment') && n.props.id.startsWith('additional_option_'))[0];
        expect(input).toBeTruthy();
        expect(String(input.props.step)).toBe('any');
    });
});
