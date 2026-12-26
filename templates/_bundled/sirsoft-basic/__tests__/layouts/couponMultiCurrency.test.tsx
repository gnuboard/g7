// e2e:allow 굽기 산출물 표현식 평가(선택 통화 혜택 문구) — 브라우저 축은 7.1.1 캠페인 재실측(USD 로 바꾼 회원의 주문서 쿠폰 받기 창·칩 확인 창·상품 쿠폰 선택칸)이 덮는다.
/**
 * @file couponMultiCurrency.test.tsx
 * @description 쿠폰 다운로드 모달 다통화 환산 구조 회귀 테스트 (A1-④)
 *
 * 배경:
 * - CouponResource 가 multi_currency_discount_value/min_order_amount(정액만, 정률 null)를 노출하며,
 *   모달이 선택 통화 환산값(formatted)을 표시하고 환산 부재 시 기본통화 숫자+단위로 폴백한다.
 * - 정률(rate) 할인은 통화 무관 → % 표시 유지.
 *
 * 회귀 차단:
 * - 정액 할인은 multi_currency_discount_value[선택통화].formatted 를 우선 표시(있을 때).
 * - 폴백 분기는 환산 부재 시 Number(discount_value).toLocaleString() + currency_unit.
 * - 최소주문금액도 동일 패턴(multi_currency_min_order_amount 우선 + 폴백).
 * - 정률 할인은 discount_value% 텍스트 유지(통화 무관).
 *
 * 7.1.1: 같은 모양의 다른 쿠폰 표시 자리(상품 상세 칩 확인 창·주문서 상품 쿠폰 선택칸)도 선택 통화 혜택 문구를 쓴다.
 *
 * @scenario-manifest tests/scenarios/coupon-selected-currency-display.yaml
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';

const baseDir = path.resolve(__dirname, '../..');
// 받기 창 — 혜택 머리는 쿠폰존 카드와 함께 쓰는 조각이라 이어 붙여 읽는다
const modalText = ['_modal_coupon_download', 'coupons/_benefit_head']
  .map((name) => fs.readFileSync(path.resolve(baseDir, `layouts/partials/shop/${name}.json`), 'utf8'))
  .join('\n');

describe('A1-④ — 쿠폰 모달 다통화 환산', () => {
  // @scenario surface=download_modal
  // @effects download_modal_fixed_amount_uses_selected_currency
  it('정액 할인이 multi_currency_discount_value 선택통화 환산을 표시한다', () => {
    expect(modalText).toContain('multi_currency_discount_value');
    expect(modalText).toContain("_global.preferredCurrency ?? _global.defaultCurrency");
  });

  // @scenario surface=download_modal
  // @effects download_modal_falls_back_to_base_amount
  it('정액 할인 폴백은 기본통화 숫자 + currency_unit 을 유지한다', () => {
    expect(modalText).toContain('Number(coupon.discount_value).toLocaleString()');
    expect(modalText).toContain('shop.coupon_download.currency_unit');
  });

  // @scenario surface=download_modal
  // @effects download_modal_min_order_uses_selected_currency
  it('최소주문금액도 multi_currency_min_order_amount 우선 + 폴백 패턴을 쓴다', () => {
    expect(modalText).toContain('multi_currency_min_order_amount');
    expect(modalText).toContain('Number(coupon.min_order_amount).toLocaleString()');
  });

  // @scenario surface=download_modal
  // @effects download_modal_rate_stays_percent
  it('정률(rate) 할인은 % 표시를 유지한다(통화 무관)', () => {
    expect(modalText).toContain("coupon.discount_type === 'rate'");
    // 소수 끝 0(10.00)이 붙지 않게 숫자로 바꿔 그린다
    expect(modalText).toContain('{{Number(coupon.discount_value)}}%');
  });

  // @scenario surface=download_modal
  // @effects download_modal_rate_stays_percent
  it('정액/정률 분기 if 게이트가 discount_type 으로 분리된다', () => {
    expect(modalText).toContain("coupon.discount_type === 'fixed'");
  });
});

// ---------------------------------------------------------------------------
// 7.1.1 — 같은 모양의 다른 쿠폰 표시 자리도 선택 통화로 보인다.
// 굽기 산출물(JSON)의 실제 표현식을 꺼내 USD 로 보는 상태에서 평가한다(문자열 포함 판정만으로는
// 「맵을 읽지만 다른 통화 값이 나온다」 를 못 잡는다).
// ---------------------------------------------------------------------------

/**
 * JSON 트리에서 조건에 맞는 첫 `text` 값을 찾는다.
 *
 * @param node 탐색 대상
 * @param pred 조건
 * @returns text 값 또는 undefined
 */
function findText(node: unknown, pred: (text: string) => boolean): string | undefined {
  if (Array.isArray(node)) {
    for (const child of node) {
      const hit = findText(child, pred);
      if (hit !== undefined) return hit;
    }

    return undefined;
  }
  if (!node || typeof node !== 'object') return undefined;
  const text = (node as Record<string, unknown>).text;
  if (typeof text === 'string' && pred(text)) return text;
  for (const value of Object.values(node as Record<string, unknown>)) {
    const hit = findText(value, pred);
    if (hit !== undefined) return hit;
  }

  return undefined;
}

/**
 * `{{식}}` 하나로 된 text 를 주어진 문맥으로 평가한다.
 *
 * @param text 굽기 산출물의 text
 * @param scope 식이 읽는 이름들
 * @returns 평가 결과
 */
function evaluate(text: string, scope: Record<string, unknown>): unknown {
  const m = text.match(/^\{\{(?:raw:)?([\s\S]*)\}\}$/);
  expect(m, `식 하나로 된 text 가 아니다: ${text}`).not.toBeNull();
  const names = Object.keys(scope);

  // eslint-disable-next-line no-new-func
  return new Function(...names, `return (${m![1]});`)(...names.map((n) => scope[n]));
}

const readJson = (rel: string) => JSON.parse(fs.readFileSync(path.resolve(baseDir, rel), 'utf8'));

/** 서버가 싣는 혜택 문구 맵 — 정액 1,000원 쿠폰을 USD 로 환산한 모양 */
const BENEFIT_MAP = { KRW: '1,000원 할인', USD: '$0.75 할인' };
const USD_GLOBAL = { preferredCurrency: 'USD', defaultCurrency: 'KRW' };

describe('7.1.1 — 쿠폰 받기 확인 창(상품 상세 칩)의 혜택 문구', () => {
  const confirmModal = readJson('layouts/partials/shop/detail/_modal_coupon_download_confirm.json');
  const benefitText = findText(confirmModal, (t) => t.includes('selectedCouponForDownload') && t.includes('benefit_formatted'))!;

  // @scenario surface=download_confirm
  // @effects confirm_modal_benefit_uses_selected_currency
  it('USD 로 보는 회원에게 선택 통화 혜택 문구를 보인다', () => {
    expect(benefitText).toBeDefined();
    const out = evaluate(benefitText, {
      $parent: { _local: { selectedCouponForDownload: { benefit_formatted: BENEFIT_MAP.KRW, multi_currency_benefit_formatted: BENEFIT_MAP } } },
      _global: USD_GLOBAL,
    });
    expect(out).toBe('$0.75 할인');
  });

  // @scenario surface=download_confirm
  // @effects confirm_modal_benefit_falls_back
  it('통화 맵이 없으면 기본 혜택 문구로, 쿠폰이 없으면 빈 글자로 남는다', () => {
    expect(evaluate(benefitText, { $parent: { _local: { selectedCouponForDownload: { benefit_formatted: '10% 할인' } } }, _global: USD_GLOBAL })).toBe('10% 할인');
    expect(evaluate(benefitText, { $parent: { _local: { selectedCouponForDownload: null } }, _global: USD_GLOBAL })).toBe('');
  });
});

describe('쿠폰존·받기 창 카드의 최대 할인액', () => {
  const $t = (key: string, p?: Record<string, unknown>) => (p ? `${key}:${JSON.stringify(p)}` : key);
  const find = (node: unknown): Record<string, any> | undefined => {
    if (Array.isArray(node)) return node.map(find).find(Boolean);
    if (!node || typeof node !== 'object') return undefined;
    const n = node as Record<string, any>;
    if (n.props?.['data-testid'] === 'coupon-max-discount') return n;

    return Object.values(n).map(find).find(Boolean);
  };
  const cases: Array<[string, string, string]> = [
    ['쿠폰존·기획전 카드', 'coupon_zone', 'layouts/partials/shop/coupons/_card.json'],
    ['쿠폰 받기 창', 'download_modal', 'layouts/partials/shop/_modal_coupon_download.json'],
  ];
  const shown = (node: Record<string, any>, coupon: Record<string, unknown>, global: Record<string, unknown>) => {
    const scope = { coupon, _global: global, $t };

    return evaluate(node.if, scope) ? evaluate(node.children.find((c: Record<string, any>) => c.text).text, scope) : null;
  };

  // 혜택 머리는 두 화면이 함께 쓰는 조각이다 — 화면이 그 조각을 넣는지 보고, 식은 조각에서 읽는다
  const HEAD = 'partials/shop/coupons/_benefit_head.json';
  const headOf = (file: string) => {
    expect(JSON.stringify(readJson(file))).toContain(`"partial":"${HEAD}"`);

    return find(readJson(`layouts/${HEAD}`))!;
  };

  for (const [label, , file] of cases) {
    // @scenario surface=coupon_zone
    // @scenario surface=download_modal
    // @effects coupon_card_shows_max_discount
    it(`${label} — 상한이 있으면 정율·정액 모두 「최대 N」을 선택 통화로, 맵이 없으면 기본 통화로 보인다`, () => {
      const node = headOf(file);
      expect(node).toBeDefined();
      const max = { discount_max_amount: '3000.00', multi_currency_discount_max_amount: { KRW: { formatted: '3,000원' }, USD: { formatted: '$2.19' } } };
      for (const type of ['rate', 'fixed']) {
        expect(shown(node, { discount_type: type, ...max }, USD_GLOBAL)).toBe('shop.coupon_download.max_discount:{"amount":"$2.19"}');
        expect(shown(node, { discount_type: type, discount_max_amount: 3000 }, USD_GLOBAL)).toBe('shop.coupon_download.max_discount:{"amount":"3,000shop.coupon_download.currency_unit"}');
      }
    });

    // @scenario surface=coupon_zone
    // @scenario surface=download_modal
    // @effects coupon_card_hides_unlimited_max
    it(`${label} — 상한이 없거나 0(무제한)이면 줄을 그리지 않고, 혜택 문구만 오는 목록은 문구에 든 상한을 되풀이하지 않는다`, () => {
      const node = headOf(file);
      expect(shown(node, { discount_type: 'rate', discount_max_amount: null }, USD_GLOBAL)).toBeNull();
      expect(shown(node, { discount_type: 'rate', discount_max_amount: 0 }, USD_GLOBAL)).toBeNull();
      expect(shown(node, { discount_max_amount: 3000, benefit_formatted: '10% 할인 (최대 3,000원)' }, USD_GLOBAL)).toBeNull();
    });
  }

  // @scenario surface=coupon_zone
  // @effects coupon_card_shows_max_discount
  it('문구 키가 한국어·영어에 있고 {{amount}} 자리를 갖는다', () => {
    for (const locale of ['ko', 'en']) {
      expect(readJson(`lang/partial/${locale}/shop.json`).coupon_download.max_discount).toContain('{{amount}}');
    }
  });
});

describe('7.1.1 — 주문서 상품 줄의 상품 쿠폰 선택칸 1·2', () => {
  const items = readJson('layouts/partials/shop/_checkout_items.json');
  const cases: Array<[string, string]> = [
    ['선택칸 1', 'item_coupon_1'],
    ['선택칸 2', 'item_coupon_2'],
  ];

  /**
   * 이름으로 Select 노드를 찾는다 — 선택칸은 목록형 드롭다운이라 쿠폰 목록이 `options` 식 하나로 온다.
   *
   * @param node 시작 노드
   * @param name Select 의 name
   * @returns Select 노드
   */
  const findSelect = (node: unknown, name: string): Record<string, any> | undefined => {
    if (Array.isArray(node)) {
      for (const child of node) {
        const hit = findSelect(child, name);
        if (hit) return hit;
      }
      return undefined;
    }
    if (!node || typeof node !== 'object') return undefined;
    const n = node as Record<string, any>;
    if (n.name === 'Select' && n.props?.name === name) return n;
    for (const value of Object.values(n)) {
      const hit = findSelect(value, name);
      if (hit) return hit;
    }
    return undefined;
  };

  /**
   * 선택칸의 options 식을 쿠폰 하나로 평가해 그 쿠폰 항목의 라벨을 돌려준다.
   *
   * @param name Select 의 name
   * @param coupon 쿠폰
   * @returns 그 쿠폰 항목의 라벨
   */
  const labelOf = (name: string, coupon: Record<string, unknown>): unknown => {
    const options = String(findSelect(items, name)?.props?.options ?? '');
    const out = evaluate(options, {
      item: { product_option_id: 1, available_coupons: [coupon], disabled_coupon_ids: [] },
      _local: { checkout: { item_coupons: {} } },
      _global: USD_GLOBAL,
      $t: (key: string) => key,
    }) as Array<{ value: string; label: string }>;
    return out.find((o) => o.value === String(coupon.id))?.label;
  };

  for (const [label, name] of cases) {
    // @scenario surface=checkout_product_coupon
    // @effects product_coupon_option_uses_selected_currency
    it(`${label}: USD 로 보는 회원에게 선택 통화 혜택 문구를 보인다`, () => {
      expect(findSelect(items, name)?.props?.options, `${name} 의 options 식이 없다`).toBeDefined();
      const coupon = { id: 7, target_type_short_label: '상품', localized_name: '상품 쿠폰', benefit_formatted: BENEFIT_MAP.KRW, multi_currency_benefit_formatted: BENEFIT_MAP };
      expect(labelOf(name, coupon)).toBe('[상품] 상품 쿠폰 ($0.75 할인)');
    });

    // @scenario surface=checkout_product_coupon
    // @effects product_coupon_option_falls_back
    it(`${label}: 통화 맵이 없으면 기본 혜택 문구로 폴백한다`, () => {
      const coupon = { id: 7, target_type_short_label: '상품', localized_name: '상품 쿠폰', benefit_formatted: BENEFIT_MAP.KRW };
      expect(labelOf(name, coupon)).toBe('[상품] 상품 쿠폰 (1,000원 할인)');
    });
  }
});

describe('7.1.1 — 쿠폰 받기 창의 할인 종류 없는 목록(상품 상세) 혜택 문구', () => {
  // 받기 창 카드의 혜택 머리(쿠폰존 카드와 함께 쓰는 조각)
  const downloadModal = readJson('layouts/partials/shop/coupons/_benefit_head.json');

  /**
   * 굽기 산출물에서 조건(if)에 `!coupon.discount_type` 이 든 노드를 찾는다.
   *
   * @param node 탐색 대상
   * @returns 노드 또는 undefined
   */
  function findNoTypeNode(node: unknown): Record<string, any> | undefined {
    if (Array.isArray(node)) {
      for (const child of node) {
        const hit = findNoTypeNode(child);
        if (hit) return hit;
      }

      return undefined;
    }
    if (!node || typeof node !== 'object') return undefined;
    const obj = node as Record<string, any>;
    if (typeof obj.if === 'string' && obj.if.includes('!coupon.discount_type')) return obj;
    for (const value of Object.values(obj)) {
      const hit = findNoTypeNode(value);
      if (hit) return hit;
    }

    return undefined;
  }

  const noType = findNoTypeNode(downloadModal)!;

  // @scenario surface=download_modal
  // @effects download_modal_benefit_without_type_uses_selected_currency
  it('할인 종류 없이 혜택 문구만 온 쿠폰을 USD 로 보는 회원에게 선택 통화 문구로 보인다', () => {
    expect(noType, '`!coupon.discount_type` 갈래가 없다').toBeDefined();
    const coupon = { benefit_formatted: BENEFIT_MAP.KRW, multi_currency_benefit_formatted: BENEFIT_MAP };
    expect(evaluate(noType.if, { coupon, _global: USD_GLOBAL })).toBeTruthy();
    expect(evaluate(noType.text, { coupon, _global: USD_GLOBAL })).toBe('$0.75 할인');
  });

  // @scenario surface=download_modal
  // @effects download_modal_benefit_without_type_uses_selected_currency
  it('통화 맵이 없으면 기본 혜택 문구로 폴백하고, 할인 종류가 있는 쿠폰에서는 이 갈래가 꺼진다', () => {
    const plain = { benefit_formatted: BENEFIT_MAP.KRW };
    expect(evaluate(noType.text, { coupon: plain, _global: USD_GLOBAL })).toBe('1,000원 할인');
    expect(evaluate(noType.if, { coupon: { ...plain, discount_type: 'fixed' }, _global: USD_GLOBAL })).toBeFalsy();
    expect(evaluate(noType.if, { coupon: {}, _global: USD_GLOBAL })).toBeFalsy();
  });
});
