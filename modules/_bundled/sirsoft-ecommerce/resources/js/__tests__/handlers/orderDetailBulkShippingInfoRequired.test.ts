/**
 * 주문 상세 상태 일괄변경 — 택배사·송장 필수 상태는 서버 규칙(배송준비중·배송중)과 같다 (2차 브라우저 실측 D21)
 *
 * @description
 * 서버(`OrderStatusEnum::shippingInfoRequiredStatuses` → 배송준비중·배송중)와 주문 목록 일괄변경은 배송완료에 택배사·송장을
 * 요구하지 않는데, 주문 상세만 배송완료도 요구해 이미 송장을 넣고 배송중인 상품을 배송완료로 바꾸려면 택배사·송장을 다시
 * 넣어야 했다(실측: 「해당 상태로 변경하려면 택배사와 송장번호를 모두 입력해주세요.」, 요청 없음).
 *
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect, beforeEach, vi } from 'vitest';

import { buildOrderDetailBulkConfirmDataHandler } from '../../handlers/orderDetailHandlers';

let warning: ReturnType<typeof vi.fn>;
let setState: ReturnType<typeof vi.fn>;

beforeEach(() => {
    warning = vi.fn();
    setState = vi.fn();
    (window as any).G7Core = {
        state: { set: setState, setLocal: vi.fn(), getLocal: () => ({}) },
        toast: { warning, error: vi.fn(), success: vi.fn() },
        modal: { open: vi.fn(), close: vi.fn() },
        dispatch: vi.fn(),
        api: { post: vi.fn().mockResolvedValue({ data: { data: {} } }) },
        dataSource: { get: () => ({ data: { order_number: 'X', options: [{ id: 1, quantity: 1, option_status: 'shipping', product_name_localized: 'p' }] } }) },
        t: (key: string) => key,
    };
});

const run = (status: string) => buildOrderDetailBulkConfirmDataHandler({ handler: 'x', params: { selectedProducts: [1], batchOrderStatus: status } } as any, {} as any);

describe('주문 상세 일괄변경 — 택배사·송장 필수 판정', () => {
    // @scenario from_status=preparing,to_status=shipping,transition_path=option_bulk,classification=forward_jump,verify_stage=api_status
    // @effects order_detail_bulk_delivered_needs_no_carrier_reentry
    it.each(['shipping_ready', 'shipping'])('%s 는 택배사·송장이 없으면 막는다', async (status) => {
        await run(status);
        expect(warning).toHaveBeenCalledWith('sirsoft-ecommerce.admin.order.bulk.carrier_required');
    });

    // @scenario from_status=shipping,to_status=delivered,transition_path=option_bulk,classification=forward_adjacent,verify_stage=api_status
    // @effects order_detail_bulk_delivered_needs_no_carrier_reentry
    it('배송완료는 택배사·송장 없이 확인 단계로 간다(서버·목록과 같음)', async () => {
        await run('delivered');
        expect(warning).not.toHaveBeenCalledWith('sirsoft-ecommerce.admin.order.bulk.carrier_required');
    });
});
