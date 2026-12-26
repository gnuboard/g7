/**
 * @file shop-checkout-coupon-per-user-limit.test.tsx
 * @description 상품 쿠폰 per_user_limit 중복 비활성화 + 적용불가 안내 토스트 구조 검증 (U13b/MP06)
 *
 * - 다른 라인에서 이미 선택된 per_user_limit 쿠폰을 이 라인 드롭다운에서 비활성화한다
 *   (서버가 내려준 item.disabled_coupon_ids 사용).
 * - 비활성화된 쿠폰 라벨에 '이미 적용됨' 안내($t:shop.checkout.coupon_already_used)를 표시한다.
 * - 쿠폰 선택 PUT 응답에 validation_errors 가 있으면 안내 토스트를 띄운다.
 */

import { describe, it, expect } from 'vitest';
import checkoutItemsJson from '../../layouts/partials/shop/_checkout_items.json';
import shopKo from '../../lang/partial/ko/shop.json';
import shopEn from '../../lang/partial/en/shop.json';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import { asArray, callbacksOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

/** 트리 전체에서 조건을 만족하는 모든 노드 수집 */
function collectNodes(node: any, predicate: (n: any) => boolean, acc: any[] = []): any[] {
  if (node == null || typeof node !== 'object') return acc;
  if (predicate(node)) acc.push(node);
  for (const value of Object.values(node)) {
    if (Array.isArray(value)) value.forEach((v) => collectNodes(v, predicate, acc));
    else if (value && typeof value === 'object') collectNodes(value, predicate, acc);
  }
  return acc;
}

const serialized = JSON.stringify(checkoutItemsJson);

describe('상품 쿠폰 per_user_limit 중복 비활성화/안내 (_checkout_items)', () => {
  /**
   * @scenario surface=checkout_items
   * @effects coupon_per_user_limit_duplicate_disabled
   */
  it('두 상품쿠폰 드롭다운의 항목 disabled 표현식이 item.disabled_coupon_ids 를 사용해야 한다', () => {
    // 상품 쿠폰 1·2 — 목록형 드롭다운이라 항목은 options 식 안의 { value, label, disabled } 다
    const selectNodes = collectNodes(
      checkoutItemsJson,
      (n) => n.name === 'Select' && ['item_coupon_1', 'item_coupon_2'].includes(n.props?.name)
    );
    expect(selectNodes.length).toBe(2);
    selectNodes.forEach((sel) => {
      expect(sel.props.options, 'options 표현식이 없음').toBeTypeOf('string');
      expect(sel.props.options).toMatch(/disabled: [^}]*disabled_coupon_ids/);
    });
  });

  /**
   * 두 칸의 선택지를 실제 식 엔진으로 계산해, 막힌 발급 ID 를 칸마다 돌려준다.
   *
   * @param picked 이 상품의 두 칸에 고른 발급 ID
   * @param disabledIds 서버가 내려준 다른 자리에서 쓴 발급 ID
   * @returns [첫째 칸에서 막힌 ID, 둘째 칸에서 막힌 ID]
   */
  const disabledInSlots = (picked: Array<number | null>, disabledIds: number[]): string[][] => {
    const coupon = (id: number) => ({ id, localized_name: `쿠폰${id}`, target_type_short_label: '상품', benefit_formatted: '10%' });
    const context = {
      item: { product_option_id: 486, disabled_coupon_ids: disabledIds, available_coupons: [coupon(1), coupon(2), coupon(3)] },
      _local: { checkout: { item_coupons: { 486: picked } } },
      $t: (key: string) => key,
    };

    return ['item_coupon_1', 'item_coupon_2'].map((name) => {
      const select = collectNodes(checkoutItemsJson, (n) => n.name === 'Select' && n.props?.name === name)[0];
      const options = new DataBindingEngine().evaluateExpression(select.props.options.slice(2, -2).replace(/^raw:/, ''), context, { skipCache: true }) as any[];

      return options.filter((option) => option.disabled).map((option) => option.value);
    });
  };

  /**
   * @scenario surface=checkout_items
   * @effects coupon_slots_disable_each_other
   */
  it('한 칸에서 고른 발급분은 같은 상품의 다른 칸에서 막히고, 자기 칸에서는 막히지 않는다', () => {
    expect(disabledInSlots([1, null], [])).toEqual([[], ['1']]);
    expect(disabledInSlots([1, 2], [])).toEqual([['2'], ['1']]);
    expect(disabledInSlots([null, null], [])).toEqual([[], []]);
  });

  /**
   * @scenario surface=checkout_items
   * @effects coupon_slots_disable_each_other
   */
  it('다른 상품에서 쓴 발급분은 두 칸 모두에서 막히고, 같은 쿠폰의 다른 발급분은 고를 수 있다', () => {
    expect(disabledInSlots([null, null], [3])).toEqual([['3'], ['3']]);
    expect(disabledInSlots([1, null], [3])).toEqual([['3'], ['1', '3']]);
  });

  /**
   * @scenario surface=checkout_items
   * @effects coupon_already_used_label_shown
   */
  it('비활성화된 쿠폰 라벨에 coupon_already_used 안내를 표시해야 한다', () => {
    expect(serialized).toContain("$t('shop.checkout.coupon_already_used')");
  });

  /**
   * @scenario surface=checkout_items
   * @effects coupon_validation_errors_toast
   */
  it('쿠폰 선택 PUT onSuccess 에 validation_errors 조건부 안내 토스트가 있어야 한다', () => {
    const conditionNodes = collectNodes(
      checkoutItemsJson,
      (n) =>
        n.handler === 'conditions' &&
        // 제어 핸들러의 분기는 `params.conditions` 에서 top-level `conditions` 로 올라간다 —
        // 한쪽만 보면 정본 형태에서 0건이 된다. 노드 전체를 직렬화해 본다.
        JSON.stringify(n).includes('validation_errors')
    );
    expect(conditionNodes.length).toBeGreaterThanOrEqual(2); // 상품쿠폰 1·2 각 onSuccess
    conditionNodes.forEach((c) => {
      const cond = callbacksOf(c, 'conditions')[0];
      expect(cond.if).toContain('validation_errors');
      expect(cond.then.handler).toBe('toast');
      expect(cond.then.params.message).toBe('$t:shop.checkout.coupon_not_applied');
    });
  });

  /**
   * @scenario surface=checkout_items
   * @effects coupon_limit_i18n_keys_defined
   */
  it('신규 i18n 키가 ko/en 양쪽에 정의되어야 한다', () => {
    for (const pack of [shopKo, shopEn] as any[]) {
      expect(pack.checkout.coupon_already_used).toBeTruthy();
      expect(pack.checkout.coupon_not_applied).toBeTruthy();
    }
  });
});
