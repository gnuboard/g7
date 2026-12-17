/**
 * @file order-extra-fields-edit.test.ts
 * @description 주문 상세에서 주문서 추가 항목을 고치는 조각 (회원과 비회원이 함께 쓴다)
 *
 * 서버가 고칠 수 있다고 알려 준 주문(`extra_fields_form.editable`)에만 보이고, 저장된 값으로 칸을 채워 열고,
 * 비운 칸은 null 로 보내 값을 지운다. 회원과 비회원은 주소만 다르다.
 *
 * @scenario-manifest tests/scenarios/order-detail-extra-fields.yaml
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';

import partial from '../../layouts/partials/mypage/orders/_extra_fields_edit.json';
import memberShow from '../../layouts/mypage/orders/show.json';
import guestShow from '../../layouts/shop/guest_order_show.json';

type Node = Record<string, any>;

const engine = new DataBindingEngine();

/** 식({{ }})을 식 엔진으로 계산한다 */
const evaluate = (expression: string, context: Record<string, unknown>): any =>
  engine.evaluateExpression(expression.replace(/^\{\{/, '').replace(/\}\}$/, ''), context);

/** 트리 안의 객체를 모두 모은다 */
function walk(node: unknown, out: Node[] = []): Node[] {
  if (Array.isArray(node)) node.forEach((child) => walk(child, out));
  else if (node && typeof node === 'object') {
    out.push(node as Node);
    Object.values(node).forEach((child) => walk(child, out));
  }
  return out;
}

const nodes = walk(partial);
const byTestId = (id: string): Node => nodes.find((node) => node.props?.['data-testid'] === id)!;

const fields = [
  { key: 'engraving', name: 'extra_fields.engraving', default: '기본 문구' },
  { key: 'note', name: 'extra_fields.note', default: null },
];
const order = (editable: boolean) => ({
  data: { id: 7, extra_fields_form: { editable, fields: editable ? fields : [], values: { engraving: '사랑해오' } } },
});

describe('주문서 추가 항목 수정', () => {
  /**
   * @scenario case=edit_visible
   * @effects order_extra_fields_edit_shown_only_when_editable
   */
  it('고칠 수 있는 주문에만 보인다', () => {
    const root = nodes.find((node) => node.id === 'order_extra_fields_edit')!;
    expect(evaluate(root.if, { order: order(true) })).toBe(true);
    expect(evaluate(root.if, { order: order(false) })).toBe(false);
    expect(evaluate(root.if, { order: { data: {} } })).toBe(false);
    expect(evaluate(root.if, {})).toBe(false);
  });

  /**
   * @scenario case=edit_prefill
   * @effects order_extra_fields_edit_opens_with_saved_values
   */
  it('앞서 고치던 값을 비운 뒤 저장된 값으로 칸을 채워 연다', () => {
    const states = walk(byTestId('order-extra-fields-edit')).filter((node) => node.handler === 'setState');
    expect(states[0].params.checkoutForm).toBeNull();
    expect(evaluate(states[1].params.checkoutForm, { order: order(true) })).toEqual({ extra_fields: { engraving: '사랑해오' } });
    expect(states[1].params.editingOrderExtraFields).toBe(true);
  });

  /**
   * @scenario case=edit_prefill
   * @effects order_extra_fields_edit_ignores_field_default
   */
  it('항목의 기본값은 쓰지 않는다 — 값 없이 주문한 항목에 기본값이 골라져 보이면 저장 결과와 어긋난다', () => {
    const group = nodes.find((node) => node.iteration?.item_var === 'checkoutFieldGroup')!;
    const groups = evaluate(group.iteration.source, { order: order(true), $t: (key: string) => key });
    expect(groups[0].fields.map((field: Node) => field.default)).toEqual([null, null]);
    expect(groups[0].fields.map((field: Node) => field.name)).toEqual(['extra_fields.engraving', 'extra_fields.note']);
  });

  /**
   * @scenario case=edit_submit
   * @effects order_extra_fields_edit_sends_null_for_cleared_fields
   */
  it('회원과 비회원의 주소가 다르고, 비운 칸은 null 로 보낸다', () => {
    const call = walk(byTestId('order-extra-fields-save')).find((node) => node.handler === 'apiCall')!;
    const context = { order: order(true), route: { order_number: 'ORD-1' } };
    expect(evaluate(call.target, { ...context, _local: { isGuest: false } })).toBe('/api/modules/sirsoft-ecommerce/user/orders/7/extra-fields');
    expect(evaluate(call.target, { ...context, _local: { isGuest: true } })).toBe('/api/modules/sirsoft-ecommerce/guest/orders/ORD-1/extra-fields');
    expect(call.params.method).toBe('PUT');
    expect(evaluate(call.params.body, { ...context, _local: { checkoutForm: { extra_fields: { engraving: '사랑해요' } } } }))
      .toEqual({ extra_fields: { engraving: '사랑해요', note: null } });
  });

  /**
   * @scenario case=edit_visible
   * @effects order_extra_fields_edit_is_on_member_and_guest_detail
   */
  it('회원 주문 상세와 비회원 주문 상세가 같은 조각을 부른다', () => {
    for (const layout of [memberShow, guestShow]) {
      expect(JSON.stringify(layout).split('partials/mypage/orders/_extra_fields_edit.json').length - 1).toBe(1);
    }
  });
});
