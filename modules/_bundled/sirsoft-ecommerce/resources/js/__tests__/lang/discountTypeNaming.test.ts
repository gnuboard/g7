/**
 * 할인 방식 명칭 — 정율 / 정액 짝
 *
 * @description
 * - 등급 상시할인·기획전 할인·타임세일·쿠폰에서 할인 방식을 고르거나 보여 주는 문구가 「율(%)」·「할인율(%)」·「정률」 처럼
 *   제각각이면 운영자가 같은 방식을 다른 이름으로 읽는다. ko 는 방식 이름을 「정율」·「정액」 으로 맞추고,
 *   단위 설명이 필요한 정액은 「정액(1개당)」 처럼 괄호 안에만 덧붙인다. en 은 Rate / Fixed 짝이다.
 *
 * @vitest-environment node
 */

import { describe, it, expect } from 'vitest';
import fs from 'fs';
import path from 'path';

import koGrade from '../../../lang/partial/ko/admin/member_grade.json';
import enGrade from '../../../lang/partial/en/admin/member_grade.json';
import koExhibition from '../../../lang/partial/ko/admin/exhibition.json';
import enExhibition from '../../../lang/partial/en/admin/exhibition.json';
import koTimeSale from '../../../lang/partial/ko/admin/time_sale.json';
import enTimeSale from '../../../lang/partial/en/admin/time_sale.json';
import koCoupon from '../../../lang/partial/ko/admin/promotion_coupon.json';
import enCoupon from '../../../lang/partial/en/admin/promotion_coupon.json';
import koEnums from '../../../lang/partial/ko/enums.json';
import enEnums from '../../../lang/partial/en/enums.json';

const moduleRoot = path.resolve(__dirname, '../../../..');

/** ko 방식 이름 쌍 — [정율 쪽, 정액 쪽] */
const koPairs = (): Array<[string, string, string]> => [
  ['등급 상시할인 규칙 창', (koGrade as any).rule.type_rate, (koGrade as any).rule.type_fixed],
  ['기획전 할인 줄', (koExhibition as any).discount.type_rate, (koExhibition as any).discount.type_fixed],
  ['타임세일 할인 방식', (koTimeSale as any).form.option.discount_type_rate, (koTimeSale as any).form.option.discount_type_fixed],
  ['타임세일 상품 값 칸', (koTimeSale as any).form.products.discount_rate, (koTimeSale as any).form.products.discount_amount],
  ['타임세일 일괄 입력', (koTimeSale as any).form.products.bulk_rate, (koTimeSale as any).form.products.bulk_amount],
  ['타임세일 등급 추가 할인', (koTimeSale as any).form.grade_rates.type_rate, (koTimeSale as any).form.grade_rates.type_fixed],
  ['쿠폰 혜택 종류(목록 배지)', (koCoupon as any).benefit_type.rate, (koCoupon as any).benefit_type.fixed],
  ['쿠폰 할인 방식(enum)', (koEnums as any).coupon_discount_type.rate, (koEnums as any).coupon_discount_type.fixed],
];

describe('할인 방식 명칭 — 정율 / 정액', () => {
  /**
   * @scenario case=discount_type_naming_01
   *
   * @effects discount_type_naming_01
   */
  it('@scenario ko 의 할인 방식 선택·표시 문구는 「정율」·「정액」 짝이고 「율(%)」 단독·「할인율(%)」·「정률」 을 쓰지 않는다', () => {
    for (const [where, rate, fixed] of koPairs()) {
      expect(rate, where).toMatch(/^정율/);
      expect(fixed, where).toMatch(/^정액/);
    }
    // 안내 문구도 같은 이름으로 부른다
    expect((koGrade as any).rule.max_discount_hint).toContain('정율·정액');
    expect((koGrade as any).rule.invalid).toContain('정율은 100');
    expect((koExhibition as any).discount.rates_hint).toContain('정율(%)과 1개당 정액');
    expect((koTimeSale as any).form.hint.grade_rates).toContain('정율(%)과 1개당 정액');
    expect((koTimeSale as any).form.hint.discount_type).toContain('정율·정액');

    // 방식 이름 자리에 옛 표기가 남지 않는다(할인율 자체를 뜻하는 「할인율」 낱말은 다른 문맥에서 쓸 수 있으므로 방식 쌍만 잰다)
    const raw = [koGrade, koExhibition, koTimeSale, koCoupon, koEnums].map((j) => JSON.stringify(j)).join('\n');
    expect(raw).not.toMatch(/"율\(%\)"|정률|[^정]율·정액|"할인율\(%\)"|할인율 일괄/);

    // 서버 enum 표시명(쿠폰 목록 API 의 discount_type_label 등)도 같은 이름이다
    const koPhp = fs.readFileSync(path.join(moduleRoot, 'src/lang/ko/enums.php'), 'utf8');
    expect(koPhp).toContain("'rate' => '정율할인'");
    expect(koPhp).toContain("'fixed' => '정액할인'");
  });

  /**
   * @scenario case=discount_type_naming_02
   *
   * @effects discount_type_naming_02
   */
  it('@scenario en 의 할인 방식 문구는 Rate / Fixed 짝이다', () => {
    const enPairs: Array<[string, string, string]> = [
      ['grade rule', (enGrade as any).rule.type_rate, (enGrade as any).rule.type_fixed],
      ['exhibition row', (enExhibition as any).discount.type_rate, (enExhibition as any).discount.type_fixed],
      ['time sale type', (enTimeSale as any).form.option.discount_type_rate, (enTimeSale as any).form.option.discount_type_fixed],
      ['time sale value', (enTimeSale as any).form.products.discount_rate, (enTimeSale as any).form.products.discount_amount],
      ['time sale bulk', (enTimeSale as any).form.products.bulk_rate, (enTimeSale as any).form.products.bulk_amount],
      ['time sale grade', (enTimeSale as any).form.grade_rates.type_rate, (enTimeSale as any).form.grade_rates.type_fixed],
      ['coupon benefit', (enCoupon as any).benefit_type.rate, (enCoupon as any).benefit_type.fixed],
      ['coupon enum', (enEnums as any).coupon_discount_type.rate, (enEnums as any).coupon_discount_type.fixed],
    ];
    for (const [where, rate, fixed] of enPairs) {
      expect(rate, where).toMatch(/\bRate\b|\brate\b/);
      expect(fixed, where).toMatch(/\bFixed\b|\bfixed\b/);
    }
    const enPhp = fs.readFileSync(path.join(moduleRoot, 'src/lang/en/enums.php'), 'utf8');
    expect(enPhp).toMatch(/'coupon_discount_type' => \[\s*'fixed' => 'Fixed',\s*'rate' => 'Rate',/);
  });
});
