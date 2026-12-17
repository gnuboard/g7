/**
 * @file admin-order-extra-fields-edit.test.ts
 * @description 관리자 주문 상세에서 주문서 추가 항목을 고치는 칸
 *
 * @scenario-manifest tests/scenarios/order-extra-fields-update.yaml
 */

import { describe, it, expect } from 'vitest';
import { callbacksOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';

import partial from '../../../layouts/admin/partials/admin_ecommerce_order_detail/_partial_order_info.json';

type Node = Record<string, any>;

const engine = new DataBindingEngine();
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
const order = (editable: boolean, canUpdate = true) => ({
    data: {
        abilities: { can_update: canUpdate },
        extra_fields: [],
        extra_fields_form: { editable, fields: [{ key: 'engraving', name: 'extra_fields.engraving' }, { key: 'note', name: 'extra_fields.note' }], values: { engraving: '원래 값' } },
    },
});

describe('관리자 주문 상세의 주문서 추가 항목 수정', () => {
    // @scenario case=admin_editor
    // @effects admin_order_extra_fields_editor
    it('고칠 수 있는 주문이고 수정 권한이 있을 때만 [수정]이 보인다', () => {
        const button = byTestId('admin-order-extra-edit');
        expect(evaluate(button.if, { order: order(true), _local: {} })).toBe(true);
        expect(evaluate(button.if, { order: order(true, false), _local: {} })).toBe(false);
        expect(evaluate(button.if, { order: order(false), _local: {} })).toBe(false);
        expect(evaluate(button.if, { order: order(true), _local: { editingExtra: true } })).toBe(false);
    });

    // @scenario case=admin_editor
    // @effects admin_order_extra_fields_editor
    it('추가 항목도 값도 없는 주문에는 구획을 그리지 않는다', () => {
        const section = nodes.find((node) => node.id === 'admin_order_extra_fields')!;
        expect(evaluate(section.if, { order: order(false) })).toBe(false);
        expect(evaluate(section.if, { order: order(true) })).toBe(true);
        expect(evaluate(section.if, {})).toBe(false);
    });

    // @scenario case=admin_editor
    // @effects admin_order_extra_fields_editor
    it('비운 칸은 null 로 보내고, 저장 뒤에는 추가 항목만 새 값으로 바꾼다 (고치던 수령인 칸을 되돌리지 않는다)', () => {
        const call = walk(byTestId('admin-order-extra-save')).find((node) => node.handler === 'apiCall')!;
        expect(call.params.method).toBe('PUT');
        expect(evaluate(call.params.body, { order: order(true), _local: { extraForm: { extra_fields: { engraving: '고친 값' } } } }))
            .toEqual({ extra_fields: { engraving: '고친 값', note: null } });

        const update = callbacksOf(call, 'onSuccess').find((action: Node) => action.handler === 'updateDataSource');
        const next = evaluate(update.params.data, { order: order(true), response: { data: { extra_fields: [{ key: 'engraving' }], extra_fields_form: { editable: true } } } });
        expect(next.data.extra_fields).toEqual([{ key: 'engraving' }]);
        expect(next.data.abilities).toEqual({ can_update: true });
        expect(callbacksOf(call, 'onSuccess').some((action: Node) => action.params?.dataSourceId === 'order' && action.handler === 'refetchDataSource')).toBe(false);
    });
});
