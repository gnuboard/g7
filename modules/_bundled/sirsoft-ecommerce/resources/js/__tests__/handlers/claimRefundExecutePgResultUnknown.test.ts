/**
 * 환불 결과 불명 표식 — 클레임 결제 칸의 안내·처리 버튼 2개와 실행 확인 창 안내 (Q3 2026-12-19)
 *
 * @description
 * PG 가 결과를 알려 주지 않아 롤백된 승인 신청서(`pg_result_unknown`)는 [환불하기] 대신 [장부만 확정]·[다시 환불]을 보인다.
 * 두 버튼은 고른 처리(`pgResultResolution`)를 창 문맥에 싣고, 실행 본문은 그 값을 `pg_result_resolution` 으로 보낸다.
 * 두 값 밖은 버린다 — 표식 없는 신청서의 [환불하기]는 값을 싣지 않는다.
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect, beforeEach, vi } from 'vitest';

import {
    executeClaimRefundHandler,
    openClaimRefundExecuteHandler,
    resolveClaimPaymentRefundResultHandler,
} from '../../handlers/claimHandlers';
import { actionsOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

import refundModal from '../../../layouts/admin/partials/admin_ecommerce_claim_detail/_modal_claim_refund_execute.json';
import paymentPartial from '../../../layouts/admin/partials/admin_ecommerce_claim_detail/_partial_claim_payment.json';

let mockGlobalState: Record<string, any> = {};

const mockG7Core = {
    state: {
        get: () => mockGlobalState,
        getLocal: () => ({}),
        set: vi.fn((updates: Record<string, any>) => {
            mockGlobalState = { ...mockGlobalState, ...updates };
        }),
        setLocal: vi.fn(),
    },
    toast: { success: vi.fn(), warning: vi.fn(), error: vi.fn(), info: vi.fn() },
    modal: { open: vi.fn(), close: vi.fn() },
    t: vi.fn((key: string) => key),
    api: { post: vi.fn(async () => ({ success: true })), patch: vi.fn(), put: vi.fn() },
    dispatch: vi.fn(),
    createLogger: () => ({ log: vi.fn(), warn: vi.fn(), error: vi.fn() }),
};

beforeEach(() => {
    mockGlobalState = {};
    vi.clearAllMocks();
    (window as any).G7Core = mockG7Core;
});

/**
 * JSON 트리의 모든 노드를 평탄화한다.
 *
 * @param node 시작 노드
 * @param acc 누적 배열
 * @returns 노드 목록
 */
function flatten(node: any, acc: any[] = []): any[] {
    if (!node || typeof node !== 'object') return acc;
    acc.push(node);
    for (const value of Object.values(node)) {
        if (Array.isArray(value)) value.forEach((child) => flatten(child, acc));
        else if (value && typeof value === 'object') flatten(value, acc);
    }

    return acc;
}

/**
 * 노드의 `if` 를 평가한다.
 *
 * @param node 노드
 * @param scope `claim`·`_global` 문맥
 * @returns 표시 여부
 */
function visible(node: any, scope: { claim?: any; _global?: any }): boolean {
    const body = String(node?.if ?? 'true').replace(/^\{\{/, '').replace(/\}\}$/, '');
    // eslint-disable-next-line no-new-func
    return Boolean(new Function('claim', '_global', `return (${body});`)(scope.claim, scope._global));
}

const nodes = flatten(paymentPartial);
const byId = (list: any[], id: string) => list.find((n) => n.id === id);
const TARGET = {
    pathSegment: 'refunds',
    claimId: 31,
    claimNumber: 'RF20261219-0000001',
    currencyCode: 'KRW',
    refundAmount: '10000',
    refundPointsAmount: '0',
    refundMethod: 'pg',
    refundMethods: [{ value: 'pg', label: 'PG사 환불' }],
};

describe('결과 불명 표식의 클레임 결제 칸', () => {
    const claimOf = (unknown: boolean) => ({ data: { claim: { pg_result_unknown: unknown } } });

    /**
     * @effects pg_result_unknown_shows_resolution_buttons
     */
    it('표식이면 안내와 두 처리 버튼을 보이고 [환불하기]를 숨긴다', () => {
        const notice = byId(nodes, 'cre_013d_pg_result_unknown_notice');
        const execute = byId(nodes, 'cre_014_execute_button');
        const settled = byId(nodes, 'cre_014b_resolve_settled');
        const retry = byId(nodes, 'cre_014c_resolve_not_refunded');

        for (const [unknown, shown] of [[true, true], [false, false]] as const) {
            expect(visible(notice, { claim: claimOf(unknown) })).toBe(shown);
            expect(visible(settled, { claim: claimOf(unknown) })).toBe(shown);
            expect(visible(retry, { claim: claimOf(unknown) })).toBe(shown);
            expect(visible(execute, { claim: claimOf(unknown) })).toBe(!shown);
        }

        expect(actionsOf(settled)[0].params.pgResultResolution).toBe('settled');
        expect(actionsOf(retry)[0].params.pgResultResolution).toBe('not_refunded');
        expect(actionsOf(execute)[0].params.pgResultResolution).toBeUndefined();
    });
});

describe('결과 불명 처리의 실행 문맥과 본문', () => {
    const modalNodes = flatten(refundModal);

    /**
     * @effects pg_result_resolution_reaches_the_execute_body
     */
    it('고른 처리를 창 문맥에 싣고 실행 본문으로 보낸다', async () => {
        await openClaimRefundExecuteHandler({ handler: 'x', params: { ...TARGET, pgResultResolution: 'settled', refundAccountRequired: true } } as any, {} as any);
        const ctx = mockGlobalState.claimRefundExecuteContext;

        expect(ctx.pgResultResolution).toBe('settled');
        // 장부만 확정은 송금이 없다 — 계좌를 요구하지 않는다
        expect(ctx.refundAccountRequired).toBe(false);
        expect(visible(byId(modalNodes, 'crm_013_resolution_settled'), { _global: { claimRefundExecuteContext: ctx } })).toBe(true);
        expect(visible(byId(modalNodes, 'crm_014_resolution_not_refunded'), { _global: { claimRefundExecuteContext: ctx } })).toBe(false);

        await executeClaimRefundHandler({ handler: 'x' } as any, {} as any);
        expect(mockG7Core.api.post).toHaveBeenCalledWith(
            expect.stringContaining('/31/execute'),
            expect.objectContaining({ pg_result_resolution: 'settled' }),
        );
    });

    /**
     * @effects pg_result_resolution_reaches_the_execute_body
     */
    it('두 값 밖이나 표식 없는 [환불하기]는 처리를 싣지 않는다', async () => {
        await openClaimRefundExecuteHandler({ handler: 'x', params: { ...TARGET, pgResultResolution: 'maybe' } } as any, {} as any);
        expect(mockGlobalState.claimRefundExecuteContext.pgResultResolution).toBe('');

        await executeClaimRefundHandler({ handler: 'x' } as any, {} as any);
        const body = (mockG7Core.api.post as any).mock.calls[0][1];
        expect(body).not.toHaveProperty('pg_result_resolution');
    });
});

describe('추가결제 환급 결과 불명 (B2-2)', () => {
    const row = nodes.find((n) => String(n.id ?? '').startsWith('cst_007c_refund_result_unknown'));

    /**
     * @effects claim_payment_refund_result_unknown_shows_resolution
     */
    it('결과 불명 결제 건에만 안내와 처리 버튼을 보이고, 고른 처리를 확인 줄에서 보낸다', async () => {
        expect(row, '결과 불명 안내 노드가 없다').toBeDefined();
        const ifBody = String(row.if).replace(/^\{\{/, '').replace(/\}\}$/, '');
        // eslint-disable-next-line no-new-func
        const shown = (code: string | null) => Boolean(new Function('claimPayment', `return (${ifBody});`)({ pg_error_code: code }));
        expect(shown('PG_RESULT_UNKNOWN')).toBe(true);
        expect(shown('VOID_FAILED')).toBe(false);
        expect(shown(null)).toBe(false);

        const submit = flatten(row).find((n) => n.handler === 'sirsoft-ecommerce.resolveClaimPaymentRefundResult');
        expect(submit?.params?.resolution).toContain('_local.claimPaymentResolution?.resolution');

        await resolveClaimPaymentRefundResultHandler({ handler: 'x', params: { paymentNumber: 'CP-1', resolution: 'settled' } } as any, {} as any);
        expect(mockG7Core.api.post).toHaveBeenCalledWith(
            expect.stringContaining('/claim-payments/CP-1/resolve-refund-result'),
            { resolution: 'settled' },
        );
    });

    /**
     * @effects claim_payment_refund_result_unknown_shows_resolution
     */
    it('두 값 밖의 처리는 보내지 않는다', async () => {
        await resolveClaimPaymentRefundResultHandler({ handler: 'x', params: { paymentNumber: 'CP-1', resolution: '' } } as any, {} as any);
        expect(mockG7Core.api.post).not.toHaveBeenCalled();
    });
});
