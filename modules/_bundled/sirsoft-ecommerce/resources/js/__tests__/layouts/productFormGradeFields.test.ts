// e2e:allow 시험 파일 — 런타임 동작을 바꾸지 않는다. 상품 폼 브라우저 실측은 계획 9-5 T 축(실측 대기)으로 기록했다
/**
 * @file productFormGradeFields.test.ts
 * @description 상품 폼 새 칸 — 등급할인 제외(4-C-1)·구매 가능 등급과 낮은 등급 처리 라디오(4-C-6·S27)
 *
 * - 새 칸 3개(exclude_grade_discount·min_grade_id·grade_restriction_mode)는 폼 초기값에 있다(false·null·null).
 * - 등급을 고르면 방식이 visible_locked 로 채워지고(이미 고른 방식은 유지), 비우면 방식도 null 이 된다.
 * - 낮은 등급 라디오 묶음은 등급을 골랐을 때만 보이고, 두 라디오가 방식 칸을 바꾼다.
 * - 등급 목록을 못 받으면(unavailable) 안내가 보이고, 등급할인 제외 체크가 칸을 true/false 로 바꾼다.
 *
 * @vitest-environment node
 */

import { describe, it, expect } from 'vitest';
import { evaluateSafeExpression } from '@core/template-engine/SafeExpressionEvaluator';

import productForm from '../../../layouts/admin/admin_ecommerce_product_form.json';
import salesInfo from '../../../layouts/admin/partials/admin_ecommerce_product_form/_partial_sales_info.json';
import otherInfo from '../../../layouts/admin/partials/admin_ecommerce_product_form/_partial_other_info.json';
import koProduct from '../../../lang/partial/ko/admin/product.json';
import enProduct from '../../../lang/partial/en/admin/product.json';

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
  const body = expr.trim().replace(/^\{\{(?:raw:)?/, '').replace(/\}\}$/, '');
  return evaluateSafeExpression(body, ctx as any);
}

const $t = (key: string) => key;
const $localized = (v: any) => (typeof v === 'string' ? v : v?.ko ?? '');

/** change 액션의 setState 한 건 */
const changeAction = (node: any) => (node.actions ?? []).find((a: any) => a.type === 'change' && a.handler === 'setState');

describe('상품 폼 새 칸 — 등급할인 제외·구매 가능 등급', () => {
  /**
   * @scenario case=product_form_grade_fields_01
   *
   * @effects product_form_grade_fields_01
   */
  it('폼 초기값에 새 칸 3개가 false·null·null 로 있다', () => {
    const forms = findAll(productForm, (n) => n.form && typeof n.form === 'object' && 'exclude_grade_discount' in n.form).map((n) => n.form);
    expect(forms.length).toBeGreaterThan(0);
    expect(forms[0].exclude_grade_discount).toBe(false);
    expect(forms[0].min_grade_id).toBeNull();
    expect(forms[0].grade_restriction_mode).toBeNull();
  });

  /**
   * @scenario case=product_form_grade_fields_02
   *
   * @effects product_form_grade_fields_02
   */
  it('구매 가능 등급 선택지는 「제한 없음」 + 받은 등급이고, 고르면 방식이 visible_locked 로 채워지고 비우면 null 이 된다', () => {
    const select = byId(salesInfo, 'min_grade_select');
    expect(select).toBeDefined();
    const grades = { data: { data: [{ id: 2, name: { ko: '실버' } }, { id: 3, localized_name: '골드', name: { ko: '골드' } }] } };
    expect(evalExpr(select.props.options, { memberGrades: grades, $t, $localized })).toEqual([
      { value: '', label: 'sirsoft-ecommerce.admin.product.grade_restriction.none' },
      { value: '2', label: '실버' },
      { value: '3', label: '골드' },
    ]);
    expect(evalExpr(select.props.value, { _local: { form: { min_grade_id: 3 } } })).toBe('3');
    expect(evalExpr(select.props.value, { _local: { form: { min_grade_id: null } } })).toBe('');

    const set = changeAction(select).params;
    const pick = (value: string, mode: string | null) => {
      const scope = { $event: { target: { value } }, _local: { form: { grade_restriction_mode: mode } } };
      return [evalExpr(set['form.min_grade_id'], scope), evalExpr(set['form.grade_restriction_mode'], scope)];
    };
    expect(pick('3', null)).toEqual([3, 'visible_locked']);
    expect(pick('3', 'hidden')).toEqual([3, 'hidden']);
    expect(pick('', 'hidden')).toEqual([null, null]);
    expect(set.hasChanges).toBe(true);
  });

  /**
   * @scenario case=product_form_grade_fields_03
   *
   * @effects product_form_grade_fields_03
   */
  it('낮은 등급 라디오 묶음은 등급을 골랐을 때만 보이고, 두 라디오가 방식 칸을 바꾼다', () => {
    const group = byId(salesInfo, 'grade_restriction_mode_group');
    expect(evalExpr(group.if, { _local: { form: { min_grade_id: null } } })).toBe(false);
    expect(evalExpr(group.if, { _local: { form: { min_grade_id: 2 } } })).toBe(true);

    const radios = findAll(group, (n) => n.name === 'Input' && n.props?.type === 'radio');
    expect(radios.map((r) => r.props.name)).toEqual(['grade_restriction_mode', 'grade_restriction_mode']);
    expect(radios.map((r) => r.props.value)).toEqual(['visible_locked', 'hidden']);
    expect(radios.map((r) => changeAction(r).params['form.grade_restriction_mode'])).toEqual(['visible_locked', 'hidden']);
    for (const r of radios) expect(r.props.disabled).toBe('{{_computed.isReadOnly}}');

    // 방식이 비어 있으면 「보이되 구매 불가」 가 골라진 것으로 보인다
    const checked = (mode: string | null) => radios.map((r) => evalExpr(r.props.checked, { _local: { form: { grade_restriction_mode: mode } } }));
    expect(checked(null)).toEqual([true, false]);
    expect(checked('hidden')).toEqual([false, true]);
  });

  /**
   * @scenario case=product_form_grade_fields_04
   *
   * @effects product_form_grade_fields_04
   */
  it('등급 목록을 못 받으면 안내가 보인다', () => {
    const notice = byId(salesInfo, 'min_grade_forbidden_notice');
    expect(evalExpr(notice.if, { memberGrades: { data: { data: [], unavailable: true } } })).toBe(true);
    expect(evalExpr(notice.if, { memberGrades: { data: { data: [] } } })).toBe(false);
    const ds = ((productForm as any).data_sources ?? []).find((d: any) => d.id === 'memberGrades');
    expect(ds?.fallback?.data?.unavailable).toBe(true);
  });

  /**
   * @scenario case=product_form_grade_fields_05
   *
   * @effects product_form_grade_fields_05
   */
  it('등급할인 제외 체크는 칸을 true/false 로 바꾸고, 문구 키가 ko·en 에 있다', () => {
    const field = byId(otherInfo, 'field_exclude_grade_discount');
    const checkbox = findAll(field, (n) => n.name === 'Input' && n.props?.type === 'checkbox')[0];
    expect(evalExpr(checkbox.props.checked, { _local: { form: { exclude_grade_discount: true } } })).toBe(true);
    expect(evalExpr(checkbox.props.checked, { _local: { form: { exclude_grade_discount: false } } })).toBe(false);
    const set = changeAction(checkbox).params;
    expect(evalExpr(set['form.exclude_grade_discount'], { $event: { target: { checked: true } } })).toBe(true);
    expect(evalExpr(set['form.exclude_grade_discount'], { $event: { target: { checked: false } } })).toBe(false);
    expect(set.hasChanges).toBe(true);

    for (const lang of [koProduct, enProduct] as any[]) {
      for (const key of ['exclude', 'exclude_hint']) expect(typeof lang.grade_discount[key]).toBe('string');
      for (const key of ['min_grade', 'none', 'min_grade_hint', 'forbidden', 'mode', 'visible_locked', 'hidden', 'visible_locked_hint', 'hidden_hint']) {
        expect(typeof lang.grade_restriction[key]).toBe('string');
      }
    }
  });
});
