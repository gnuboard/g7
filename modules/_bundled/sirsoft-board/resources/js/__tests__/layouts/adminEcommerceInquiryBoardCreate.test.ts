/**
 * 쇼핑몰 환경설정의 「문의 게시판 만들기」 단추
 *
 * 연결된 게시판이 없을 때만 보이고, 만든 뒤에는 새 게시판이 골라진 채로 목록을 다시 받는다.
 * 실패하면 진행 표시를 풀고 사유를 알린다.
 *
 * @scenario-manifest tests/scenarios/ecommerce-inquiry-board.yaml
 */

import { describe, expect, it } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import { callbacksOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';
import extension from '../../../extensions/admin-ecommerce-inquiry-settings.json';

type Node = Record<string, any>;
const engine = new DataBindingEngine();
const run = (expression: string, context: Record<string, unknown>): any => engine.evaluateExpression(expression.slice(2, -2), context);
const find = (node: any, match: (n: Node) => boolean): Node | undefined => {
    if (node === null || typeof node !== 'object') return undefined;
    if (!Array.isArray(node) && match(node)) return node;
    for (const value of Object.values(node)) {
        const hit = find(value, match);
        if (hit) return hit;
    }
    return undefined;
};

describe('문의 게시판 만들기', () => {
    /**
     * @scenario case=button
     * @effects create_button_shown_only_without_linked_board
     */
    it('연결이 비어 있고 고칠 수 있는 운영자에게만 보인다', () => {
        const box = find(extension, (n) => n.id === 'inquiry_board_create')!;
        const shown = (stored: string, picked: string, readOnly = false) => !!run(box.if, {
            settings: { data: { inquiry: { board_slug: stored } } }, _local: { form: { inquiry: { board_slug: picked } } }, _computed: { isReadOnly: readOnly },
        });
        expect(shown('', '')).toBe(true);
        expect(shown('', '', true)).toBe(false);
        expect(shown('product-inquiry', '')).toBe(false);
        expect(shown('', 'qna')).toBe(false);
        // 설정을 받기 전에는 빈 값으로 보지 않는다
        expect(!!run(box.if, { settings: undefined, _local: {}, _computed: { isReadOnly: false } })).toBe(false);
    });

    /**
     * @scenario case=button
     * @effects create_button_selects_new_board_and_reports_failure
     */
    it('성공하면 새 게시판을 고르고 목록을 다시 받으며, 실패하면 사유를 알리고 다시 누를 수 있다', () => {
        const call = find(find(extension, (n) => n.id === 'inquiry_board_create_button'), (n) => n.handler === 'apiCall')!;
        expect(call.target).toBe('/api/modules/sirsoft-ecommerce/admin/inquiry/ensure-board');
        expect(callbacksOf(call, 'onSuccess')[0].params).toMatchObject({ isCreatingInquiryBoard: false, 'form.inquiry.board_slug': '{{response.data.board_slug}}' });
        expect(callbacksOf(call, 'onSuccess').map((a: Node) => a.handler)).toContain('refetchDataSource');
        expect(callbacksOf(call, 'onError')[0].params).toMatchObject({ isCreatingInquiryBoard: false });
        expect(callbacksOf(call, 'onError')[1]).toMatchObject({ handler: 'toast', params: { type: 'error' } });
    });
});
