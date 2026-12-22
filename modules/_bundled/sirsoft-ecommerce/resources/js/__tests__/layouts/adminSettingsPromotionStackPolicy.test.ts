// e2e:allow 시험 파일 — 런타임 동작을 바꾸지 않는다. 설정 화면 브라우저 실측은 계획 9-5 T 축(실측 대기)으로 기록했다
/**
 * @file adminSettingsPromotionStackPolicy.test.ts
 * @description 쇼핑몰 설정 쿠폰(프로모션) 탭 — 판매가 할인 중복 정책 카드
 *
 * - 라디오 두 개(stack·best_one)가 `promotion.sale_discount_stack_policy` 에 묶이고, 기본값은 stack 이다.
 * - 고른 값에 따라 안내 문구가 바뀌고(값이 없으면 stack 안내), 서버 검증 오류가 있을 때만 오류 줄이 보인다.
 * - 문구 키는 ko·en 에 모두 있다.
 *
 * @vitest-environment node
 */

import { describe, it, expect } from 'vitest';
import { evaluateSafeExpression } from '@core/template-engine/SafeExpressionEvaluator';

import promotionTab from '../../../layouts/admin/partials/admin_ecommerce_settings/_tab_promotion.json';
import defaults from '../../../../config/settings/defaults.json';
import koSettings from '../../../lang/partial/ko/admin/settings.json';
import enSettings from '../../../lang/partial/en/admin/settings.json';

/** 노드 트리에서 조건에 맞는 객체를 모두 찾는다 */
function findAll(node: any, predicate: (n: any) => boolean, out: any[] = []): any[] {
  if (node === null || typeof node !== 'object') return out;
  if (!Array.isArray(node) && predicate(node)) out.push(node);
  for (const value of Object.values(node)) findAll(value, predicate, out);
  return out;
}

const byId = (root: any, id: string) => findAll(root, (n) => n.id === id)[0];

/** `{{ … }}` 식을 런타임과 같은 평가기로 계산한다 */
function evalExpr(expr: string, ctx: Record<string, unknown>): any {
  const body = expr.trim().replace(/^\{\{/, '').replace(/\}\}$/, '');
  return evaluateSafeExpression(body, ctx as any);
}

const FIELD = 'promotion.sale_discount_stack_policy';
const KEY_PREFIX = 'sirsoft-ecommerce.admin.settings.promotion.sale_discount_stack.';

describe('프로모션 탭 — 판매가 할인 중복 정책', () => {
  const card = byId(promotionTab, 'promotion_sale_discount_stack_card');

  /**
   * @scenario case=promotion_stack_policy_screen_01
   *
   * @effects promotion_stack_policy_screen_01
   */
  it('카드 안에 stack·best_one 두 선택지 라디오가 정책 칸에 묶여 있고, 읽기 전용이면 잠긴다', () => {
    expect(card).toBeDefined();
    const radio = findAll(card, (n) => n.name === 'RadioGroup' && n.props?.name === FIELD)[0];
    expect(radio).toBeDefined();
    expect(radio.props.options.map((o: any) => o.value)).toEqual(['stack', 'best_one']);
    for (const option of radio.props.options) expect(option.label).toBe(`$t:${KEY_PREFIX}${option.value}`);
    expect(radio.props.disabled).toBe('{{_computed.isReadOnly}}');
  });

  /**
   * @scenario case=promotion_stack_policy_screen_02
   *
   * @effects promotion_stack_policy_screen_02
   */
  it('안내 문구는 고른 정책을 따르고, 값이 없으면 기본값(stack) 안내를 보인다', () => {
    const hint = byId(card, 'promotion_sale_discount_stack_hint');
    const at = (policy?: string) => evalExpr(hint.text, { _local: { form: { promotion: policy === undefined ? {} : { sale_discount_stack_policy: policy } } } });
    expect(at('best_one')).toBe(`$t:${KEY_PREFIX}best_one_hint`);
    expect(at('stack')).toBe(`$t:${KEY_PREFIX}stack_hint`);
    expect(at(undefined)).toBe(`$t:${KEY_PREFIX}stack_hint`);
    expect(byId(card, 'promotion_sale_discount_stack_default').text).toBe(`$t:${KEY_PREFIX}default_hint`);
  });

  /**
   * @scenario case=promotion_stack_policy_screen_03
   *
   * @effects promotion_stack_policy_screen_03
   */
  it('서버 검증 오류가 있을 때만 정책 칸 아래 오류 줄이 보인다', () => {
    const error = findAll(card, (n) => typeof n.if === 'string' && n.if.includes(FIELD))[0];
    expect(error).toBeDefined();
    expect(evalExpr(error.if, { _local: { errors: {} } })).toBeFalsy();
    expect(evalExpr(error.if, { _local: { errors: { [FIELD]: ['잘못된 값'] } } })).toBeTruthy();
    expect(evalExpr(error.text, { _local: { errors: { [FIELD]: ['잘못된 값'] } } })).toBe('잘못된 값');
  });

  /**
   * @scenario case=promotion_stack_policy_screen_04
   *
   * @effects promotion_stack_policy_screen_04
   */
  it('설정 기본값은 stack 이고, 사용자 화면에 공개하지 않으며, 문구 키가 ko·en 에 모두 있다', () => {
    const promotionDefaults = (defaults as any).defaults?.promotion ?? findAll(defaults, (n) => 'sale_discount_stack_policy' in n && typeof n.sale_discount_stack_policy === 'string')[0];
    expect(promotionDefaults.sale_discount_stack_policy).toBe('stack');
    const exposeDecl = findAll(defaults, (n) => n.sale_discount_stack_policy && typeof n.sale_discount_stack_policy === 'object')[0];
    expect(exposeDecl.sale_discount_stack_policy.expose).toBe(false);
    for (const lang of [koSettings, enSettings] as any[]) {
      const block = lang.promotion.sale_discount_stack;
      for (const key of ['title', 'label', 'stack', 'best_one', 'stack_hint', 'best_one_hint', 'default_hint']) {
        expect(typeof block[key]).toBe('string');
        expect(block[key].length).toBeGreaterThan(0);
      }
    }
  });
});

describe('프로모션 탭 — 주문서 쿠폰 미리 선택', () => {
  /**
   * @scenario case=promotion_preselect_coupons_screen
   *
   * @effects promotion_preselect_coupons_screen
   */
  it('토글이 설정 칸에 묶이고 기본은 켜짐이며, 공개하지 않고, 문구가 ko·en 에 있다', () => {
    const toggle = findAll(byId(promotionTab, 'promotion_preselect_coupons_card'), (n) => n.name === 'Toggle')[0];
    expect(toggle.props.name).toBe('promotion.preselect_best_coupons');
    expect(evalExpr(toggle.props.value, { _local: { form: {} } })).toBe(true);
    expect(evalExpr(toggle.props.value, { _local: { form: { promotion: { preselect_best_coupons: false } } } })).toBe(false);
    const values = findAll(defaults, (n) => 'preselect_best_coupons' in n).map((n) => n.preselect_best_coupons);
    expect(values).toContain(true);
    expect(values).toContainEqual({ expose: false });
    for (const lang of [koSettings, enSettings] as any[]) {
      for (const key of ['title', 'enabled', 'enabled_hint']) expect(lang.promotion.preselect_coupons[key]).toBeTruthy();
    }
  });
});
