/**
 * @file adminOrderApprovalResultUnknown.test.ts
 * @description 관리자 주문 상세 결제 조회 조각 — 승인·환불 결과를 받지 못한 결제의 대사 안내
 *
 * 승인 요청 뒤 결과를 받지 못한 결제는 거래번호가 없어 KCP 거래 정보 패널이 그려지지 않는다. 그 대신 조회 응답의
 * `approval_result_unknown_at` 으로 안내를 띄운다 — KCP 에서 승인됐을 수 있어 고객이 다시 결제하면 이중 청구가 된다.
 *
 * @scenario-manifest tests/scenarios/security-callback-defense.yaml
 */

import { describe, it, expect } from 'vitest';
import fragment from '../../../extensions/admin_order_payment_query.json';

type LayoutNode = {
    id?: string;
    if?: string;
    text?: string;
    children?: LayoutNode[];
};

/**
 * 레이아웃 트리에서 id 로 노드를 찾는다.
 *
 * @param node 시작 노드(배열·객체 아무거나)
 * @param id 찾을 노드 id
 * @returns 노드 (없으면 undefined)
 */
function findById(node: unknown, id: string): LayoutNode | undefined {
    const stack: unknown[] = [node];
    while (stack.length) {
        const cur = stack.pop();
        if (Array.isArray(cur)) {
            stack.push(...cur);
            continue;
        }
        if (!cur || typeof cur !== 'object') continue;
        if ((cur as LayoutNode).id === id) return cur as LayoutNode;
        stack.push(...Object.values(cur as Record<string, unknown>));
    }
    return undefined;
}

describe('NHN KCP 관리자 결제 조회 조각 — 승인 결과 불명 안내', () => {
    /**
     * @effects approval_result_unknown_is_recorded_without_mutating_the_order
     */
    it('조회 응답의 승인 결과 불명 시각이 있을 때만 거래 정보 패널 밖에서 안내를 띄운다', () => {
        const notice = findById(fragment, 'kcp_approval_result_unknown_notice');
        const panel = findById(fragment, 'kcp_info_panel');

        expect(notice?.if).toBe('{{!!kcp_status.data?.approval_result_unknown_at}}');
        expect(notice?.text).toContain('$t:sirsoft-pay_nhnkcp.admin.approval_result_unknown_notice');
        expect(notice?.text).toContain('at={{kcp_status.data?.approval_result_unknown_at');
        expect(findById(panel, 'kcp_approval_result_unknown_notice')).toBeUndefined();
    });

    /**
     * @effects refund_result_unknown_survives_the_rollback
     */
    it('조회 응답의 환불 결과 불명 시각이 있을 때만 시각·금액과 함께 안내를 띄운다', () => {
        const notice = findById(fragment, 'kcp_refund_result_unknown_notice');

        expect(notice?.if).toBe('{{!!kcp_status.data?.refund_result_unknown_at}}');
        expect(notice?.text).toContain('$t:sirsoft-pay_nhnkcp.admin.refund_result_unknown_notice');
        expect(notice?.text).toContain('at={{kcp_status.data?.refund_result_unknown_at');
        expect(notice?.text).toContain('amount={{kcp_status.data?.refund_result_unknown_amount_formatted');
    });
});
