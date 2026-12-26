/**
 * @file admin-order-batch-confirm-status-label.test.ts
 * @description 주문 상세 일괄변경 확인 창의 「현재상태」는 서버가 준 상태 이름을 쓴다
 *
 * 회귀 배경: 창이 상태 이름표를 따로 갖고 있어, 표에 없는 교환·반품 상태가 `return_in_progress` 처럼 영문 키로 보였다.
 *
 * @vitest-environment jsdom
 */
import { beforeEach, describe, expect, it, vi } from 'vitest';
import modal from '../../../layouts/admin/partials/admin_ecommerce_order_detail/_modal_batch_change_confirm.json';
import { buildOrderDetailBulkConfirmDataHandler } from '../../handlers/orderDetailHandlers';
import { ev, findAll, helpers, type Json } from '../utils/layoutActionRunner';

const options = [
    { id: 1, quantity: 1, option_status: 'return_in_progress', option_status_label: '반품진행중' },
    { id: 2, quantity: 1, option_status: 'exchanged', option_status_label: '교환완료' },
    { id: 3, quantity: 1, option_status: 'preparing', option_status_label: '상품준비중' },
];

describe('일괄변경 확인 창 — 현재상태', () => {
    let local: Json;

    beforeEach(() => {
        local = {};
        (window as any).G7Core = {
            state: { getLocal: () => local, setLocal: (u: Json) => Object.assign(local, u), get: () => ({ _local: local }) },
            dataSource: { get: () => ({ data: { options } }) },
            modal: { open: vi.fn() }, toast: { error: vi.fn(), warning: vi.fn() }, t: (k: string) => k, dispatch: vi.fn(),
            createLogger: () => ({ log: vi.fn(), warn: vi.fn(), error: vi.fn() }),
        };
    });

    // @scenario status=claim_status
    // @scenario status=order_status
    // @effects batch_confirm_shows_server_status_label
    it('클레임 상태를 포함한 모든 줄이 서버가 준 이름으로 보인다', async () => {
        await buildOrderDetailBulkConfirmDataHandler({ handler: 'x', params: { selectedProducts: [1, 2, 3], batchOrderStatus: 'delivered' } } as any, {} as any);
        const badge = findAll(modal as Json, (n) => /confirmItem\.option_status/.test(String(n.text ?? '')))[0];
        const shown = (local.bulkConfirmItems as Json[]).map((confirmItem) =>
            ev(badge.text, { ...helpers(), confirmItem, _local: {}, _global: {}, $parent: { _local: local } })
        );
        expect(shown).toEqual(['반품진행중', '교환완료', '상품준비중']);
    });
});
