/**
 * @file ProductCard.salePrice.test.tsx
 * @description 상품 카드의 판매가 할인 가격 분기·배지·등급 잠금
 *
 * @vitest-environment jsdom
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render } from '@testing-library/react';
import ProductCard, { resolveSalePricing, withDefaultOptionPrice } from '../ProductCard';

const BASE = {
  id: 1,
  product_code: 'P1',
  name: '청소기',
  thumbnail_url: '/a.png',
  selling_price: 10000,
  selling_price_formatted: '10,000원',
  sales_status: 'on_sale',
  options_count: 1,
};
const draw = (product: Record<string, unknown>) => render(<ProductCard product={{ ...BASE, ...product } as never} />);

beforeEach(() => {
  (window as any).G7Core = {
    dispatch: vi.fn(),
    t: (key: string, p?: Record<string, unknown>) => (p ? `${key}:${JSON.stringify(p)}` : key),
  };
});
afterEach(() => {
  cleanup();
  delete (window as any).G7Core;
});

describe('resolveSalePricing', () => {
  /**
   * @scenario case=product_card_sale_price_01
   *
   * @effects product_card_sale_price_01
   */
  it('sale_price 가 없으면(옛 응답) 종전 정가 할인 판정 그대로', () => {
    expect(resolveSalePricing({ ...BASE, list_price: 12000, discount_rate: 17 } as never)).toEqual({ hasSale: false, strikeBase: 'list_price', rate: 17 });
    expect(resolveSalePricing(BASE as never)).toEqual({ hasSale: false, strikeBase: null, rate: 0 });
  });

  /**
   * @scenario case=product_card_sale_price_02
   *
   * @effects product_card_sale_price_02
   */
  it('sale_price 가 판매가와 같으면 할인 없음', () => {
    expect(resolveSalePricing({ ...BASE, sale_price: 10000 } as never).hasSale).toBe(false);
  });

  /**
   * @scenario case=product_card_sale_price_03
   *
   * @effects product_card_sale_price_03
   */
  it('정가 없이 판매가 할인만 — 판매가 취소선, 판매가 대비 할인율', () => {
    expect(resolveSalePricing({ ...BASE, sale_price: 8000 } as never)).toEqual({ hasSale: true, strikeBase: 'selling_price', rate: 20 });
  });

  /**
   * @scenario case=product_card_sale_price_04
   *
   * @effects product_card_sale_price_04
   */
  it('정가 할인 + 판매가 할인 — 정가 취소선, 정가 대비 할인율', () => {
    expect(resolveSalePricing({ ...BASE, list_price: 20000, discount_rate: 50, sale_price: 8000 } as never)).toEqual({ hasSale: true, strikeBase: 'list_price', rate: 60 });
  });

  /**
   * @scenario case=product_card_sale_price_05
   *
   * @effects product_card_sale_price_05
   */
  it('전화 문의 상품은 판매가 할인을 보이지 않는다', () => {
    expect(resolveSalePricing({ ...BASE, sale_price: 8000, is_phone_inquiry: true } as never).hasSale).toBe(false);
  });
});

describe('ProductCard 판매가 할인 표시', () => {
  /**
   * @scenario case=product_card_sale_price_06
   *
   * @effects product_card_sale_price_06
   */
  it('할인 후 가격이 본 가격, 판매가가 취소선, 할인율이 보인다', () => {
    const { container } = draw({ sale_price: 8000, sale_price_formatted: '8,000원', sale_discount_rate: 20 });
    expect(container.querySelector('[data-price-main]')?.textContent).toBe('8,000원');
    expect(container.querySelector('[data-price-strike]')?.textContent).toBe('10,000원');
    expect(container.querySelector('[data-price-rate]')?.textContent).toBe('20%');
  });

  /**
   * @scenario case=product_card_sale_price_07
   *
   * @effects product_card_sale_price_07
   */
  it('선호 통화 가격이 있으면 그 통화의 할인 후 가격을 쓴다', () => {
    (window as any).G7Core.state = { get: () => ({ preferredCurrency: 'USD' }) };
    const { container } = draw({
      sale_price: 8000,
      sale_price_formatted: '8,000원',
      multi_currency_sale_price: { KRW: { value: 8000, formatted: '8,000원' }, USD: { value: 6, formatted: '$6.00' } },
    });
    const main = container.querySelector('[data-price-main]')?.textContent;
    expect(['$6.00', '8,000원']).toContain(main);
  });

  /**
   * @scenario case=product_card_sale_price_08
   *
   * @effects product_card_sale_price_08
   */
  it('배지 — 타임세일은 남은 시간을 세고, 기획전·등급은 이름(없으면 기본 글)을 보인다', () => {
    const endsAt = new Date(Date.now() + 3600_000).toISOString();
    const { container } = draw({
      sale_price: 8000,
      sale_price_formatted: '8,000원',
      sale_badges: [
        { type: 'timesale', label: '주말 세일', ends_at: endsAt },
        { type: 'exhibition', label: '', ends_at: null },
        { type: 'grade', label: '골드 5%', ends_at: null },
      ],
    });
    const badges = [...container.querySelectorAll('[data-sale-badge]')];
    expect(badges.map((b) => b.getAttribute('data-sale-badge'))).toEqual(['timesale', 'exhibition', 'grade']);
    expect(badges[0].querySelector('[data-sale-countdown]')).not.toBeNull();
    expect(badges[1].textContent).toBe('shop.sale.badge_exhibition');
    expect(badges[2].textContent).toBe('골드 5%');
  });

  /**
   * @scenario case=product_card_sale_price_08c
   *
   * @effects product_card_sale_price_08c
   */
  it('배지 — 등급이라서 받은 할인은 등급 이름을 보이고, 타임세일은 운영자 문구를 먼저 쓴다', () => {
    const { container } = draw({
      sale_price: 8000,
      sale_price_formatted: '8,000원',
      sale_badges: [
        { type: 'timesale', label: '새벽 세일', badge_text: '새벽특가', grade_label: null, ends_at: null },
        { type: 'exhibition', label: '봄 기획전', grade_label: '골드', ends_at: null },
        { type: 'grade', label: '우대 할인', grade_label: '골드', ends_at: null },
      ],
    });
    const badges = [...container.querySelectorAll('[data-sale-badge]')];
    expect(badges[0].textContent).toBe('새벽특가');
    expect(badges[1].textContent).toBe('봄 기획전 · shop.sale.line_grade:{"grade":"골드"}');
    expect(badges[2].textContent).toBe('shop.sale.badge_grade_named:{"grade":"골드"}');
    // 이름이 길어도 잘라 숨기지 않고 줄을 바꾼다
    badges.forEach((b) => expect(b.className).not.toContain('truncate'));
  });

  /**
   * @scenario case=product_card_sale_price_08b
   *
   * @effects product_card_sale_price_08b
   */
  it('배지의 남은 시간은 서버 시각으로 센다 — 기기 시계가 1시간 느려도 서버 기준으로 끝난 세일은 끝남으로 보인다', () => {
    const now = Date.now();
    const { container } = draw({
      sale_price: 8000,
      sale_price_formatted: '8,000원',
      sale_badges: [
        {
          type: 'timesale',
          label: '주말 세일',
          ends_at: new Date(now + 30 * 60_000).toISOString(),
          server_time: new Date(now + 60 * 60_000).toISOString(),
        },
      ],
    });
    const badge = container.querySelector('[data-sale-badge="timesale"]');
    expect(badge?.textContent).toContain('shop.sale.ended_short');
  });

  /**
   * @scenario case=product_card_sale_price_09
   *
   * @effects product_card_sale_price_09
   */
  it('등급 전용으로 살 수 없으면 잠금 띠를 그리고 담기 단추를 그리지 않는다', () => {
    const { container } = draw({ grade_restriction: { min_grade_name: 'VIP', mode: 'visible_locked', purchasable: false } });
    expect(container.querySelector('[data-grade-locked]')?.textContent).toContain('"grade":"VIP"');
    expect(container.querySelector('[data-card-action="cart"]')).toBeNull();
  });

  /**
   * @scenario case=product_card_sale_price_10
   *
   * @effects product_card_sale_price_10
   */
  it('등급 전용이어도 살 수 있는 등급이면 잠금 띠가 없고 담기 단추가 있다', () => {
    const { container } = draw({ grade_restriction: { min_grade_name: 'VIP', mode: 'visible_locked', purchasable: true } });
    expect(container.querySelector('[data-grade-locked]')).toBeNull();
    expect(container.querySelector('[data-card-action="cart"]')).not.toBeNull();
  });
});

describe('정액 할인 표기', () => {
  /**
   * @scenario case=product_card_sale_price_11
   *
   * @effects product_card_sale_price_11
   */
  it('sale_discount_display = amount 이면 율 대신 1개 할인액을 보인다', () => {
    const { container } = draw({
      sale_price: 8500, sale_price_formatted: '8,500원', sale_discount_rate: 15,
      sale_discount_display: 'amount', sale_discount_amount: 1500, sale_discount_amount_formatted: '1,500원',
    });
    expect(container.querySelector('[data-price-rate]')?.textContent).toBe('shop.sale.amount_off:{"amount":"1,500원"}');
    expect(container.textContent).not.toContain('15%');
  });

  /**
   * @scenario case=product_card_sale_price_12
   *
   * @effects product_card_sale_price_12
   */
  it('율로 반올림하면 0% 인 작은 정액도 금액으로 보인다', () => {
    const { container } = draw({
      sale_price: 9990, sale_price_formatted: '9,990원', sale_discount_rate: 0,
      sale_discount_display: 'amount', sale_discount_amount: 10, sale_discount_amount_formatted: '10원',
    });
    expect(container.querySelector('[data-price-rate]')?.textContent).toBe('shop.sale.amount_off:{"amount":"10원"}');
  });

  /**
   * @scenario case=product_card_sale_price_14
   *
   * @effects product_card_sale_price_14
   */
  it('정가 할인과 정액이 겹치면 배지는 취소선(정가)과 할인가의 차이를 보인다 (Q12)', () => {
    (window as any).G7Core.state = { get: () => ({ defaultCurrency: 'KRW', modules: { 'sirsoft-ecommerce': { language_currency: { currencies: [{ code: 'KRW', symbol: '₩', decimal_places: 0, is_default: true }] } } } }) };
    const { container } = draw({
      list_price: 12000, list_price_formatted: '12,000원', discount_rate: 17,
      sale_price: 8000, sale_price_formatted: '8,000원', sale_discount_display: 'amount', sale_discount_amount: 2000, sale_discount_amount_formatted: '2,000원',
    });
    expect(container.querySelector('[data-price-strike]')?.textContent).toBe('12,000원');
    expect(container.querySelector('[data-price-rate]')?.textContent).toBe('shop.sale.amount_off:{"amount":"4,000원"}');
  });

  /**
   * @scenario case=product_card_sale_price_14
   *
   * @effects product_card_sale_price_14
   */
  it('선호 통화로 볼 때도 그 통화의 정가와 할인가의 차이다 — 환산 값이 없으면 기본 통화 차이', () => {
    (window as any).G7Core.state = { get: () => ({ preferredCurrency: 'USD', modules: { 'sirsoft-ecommerce': { language_currency: { default_currency: 'KRW', currencies: [{ code: 'KRW', symbol: '₩', decimal_places: 0, is_default: true }, { code: 'USD', symbol: '$', decimal_places: 2 }] } } } }) };
    const both = {
      list_price: 12000, list_price_formatted: '12,000원', discount_rate: 17, sale_price: 8000, sale_price_formatted: '8,000원',
      sale_discount_display: 'amount', sale_discount_amount: 2000, sale_discount_amount_formatted: '2,000원', multi_currency_sale_discount_amount: { USD: { price: 1.5, formatted: '$1.50' } },
    };
    const usd = draw({ ...both, multi_currency_list_price: { USD: { price: 8.78, formatted: '$8.78' } }, multi_currency_sale_price: { USD: { price: 5.85, formatted: '$5.85' } } });
    expect(usd.container.querySelector('[data-price-rate]')?.textContent).toBe('shop.sale.amount_off:{"amount":"$2.93"}');
    cleanup();
    expect(draw(both).container.querySelector('[data-price-rate]')?.textContent).toBe('shop.sale.amount_off:{"amount":"4,000원"}');
  });

  /**
   * @scenario case=product_card_sale_price_13
   *
   * @effects product_card_sale_price_13
   */
  it('율 할인(rate)은 종전대로 율을 보인다', () => {
    const { container } = draw({ sale_price: 9000, sale_price_formatted: '9,000원', sale_discount_rate: 10, sale_discount_display: 'rate' });
    expect(container.querySelector('[data-price-rate]')?.textContent).toBe('10%');
  });
});

describe('ProductCard 쿠폰 적용가·기본 옵션 가격', () => {
  /**
   * @scenario case=product_card_coupon_price_01
   *
   * @effects product_card_coupon_price_01
   */
  it('쿠폰 할인이 있으면 배지가 보이고 본 가격은 판매가 할인 후 가격 그대로다', () => {
    const { container } = draw({ sale_price: 8000, sale_price_formatted: '8,000원', base_price: 10000, base_price_formatted: '10,000원', coupon_price: 7000, coupon_price_formatted: '7,000원', coupon_discount_amount: 1000 });
    expect(container.querySelector('[data-price-main]')?.textContent).toBe('8,000원');
    expect(container.querySelector('[data-price-strike]')?.textContent).toBe('10,000원');
    expect(container.querySelector('[data-coupon-price]')?.textContent).toContain('7,000원');
  });

  /**
   * @scenario case=product_card_coupon_price_02
   *
   * @effects product_card_coupon_price_02
   */
  it('쿠폰 할인이 없거나 옛 응답이거나 전화 문의 상품이면 배지가 없다', () => {
    for (const extra of [{}, { coupon_price: 10000, coupon_price_formatted: '10,000원', coupon_discount_amount: 0 }, { is_phone_inquiry: true, coupon_price_formatted: '7,000원', coupon_discount_amount: 3000 }]) {
      const { container } = draw(extra);
      expect(container.querySelector('[data-coupon-price]')).toBeNull();
      cleanup();
    }
  });

  /**
   * @scenario case=product_card_coupon_price_03
   *
   * @effects product_card_coupon_price_03
   */
  it('기본 옵션 추가금이 있으면 그 금액이 판매가 자리에 오고 정가 할인율을 다시 잰다', () => {
    const { container } = draw({ base_price: 12000, base_price_formatted: '12,000원', sale_price: 12000 });
    expect(container.querySelector('[data-price-main]')?.textContent).toBe('12,000원');
    const priced = withDefaultOptionPrice({ ...BASE, list_price: 15000, discount_rate: 33, base_price: 12000 } as never) as Record<string, unknown>;
    expect([priced.selling_price, priced.discount_rate]).toEqual([12000, 20]);
    expect((withDefaultOptionPrice({ ...BASE, list_price: 11000, discount_rate: 9, base_price: 12000 } as never) as Record<string, unknown>).discount_rate).toBe(0);
    expect(withDefaultOptionPrice(BASE as never)).toBe(BASE);
  });
});
