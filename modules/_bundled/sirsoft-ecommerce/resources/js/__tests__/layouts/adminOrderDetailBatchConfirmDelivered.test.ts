/**
 * @file adminOrderDetailBatchConfirmDelivered.test.ts
 * @description 주문 상세 상태 일괄변경 확인 창 — 배송완료는 택배사·송장 없이 「확인」 이 풀린다 (2차 브라우저 실측 D21)
 *
 * 확인 창의 「확인」 잠김 식이 배송완료에도 택배사·송장을 요구해, 처리기 검사를 통과해 창이 떠도 「확인」 을 누를 수 없었다.
 * 서버 SSoT(`OrderStatusEnum::shippingInfoRequiredStatuses` = 배송준비중·배송중)와 같은 목록으로 판정한다.
 *
 */
import { describe, it, expect } from 'vitest';
import confirmJson from '../../../layouts/admin/partials/admin_ecommerce_order_detail/_modal_batch_change_confirm.json';

function find(node: any, pred: (n: any) => boolean): any {
  if (!node || typeof node !== 'object') return null;
  if (!Array.isArray(node) && pred(node)) return node;
  for (const v of Object.values(node)) { const hit = find(v, pred); if (hit) return hit; }
  return null;
}

const button = find(confirmJson, (n) => typeof n.props?.disabled === 'string' && n.props.disabled.includes('batchOrderStatus') && n.props.disabled.includes('manualPaidPreview'));
const expr = String(button?.props?.disabled).replace(/^\{\{|\}\}$/g, '');

function disabled(local: Record<string, unknown>): boolean {
  // eslint-disable-next-line no-new-func
  return new Function('$parent', '_global', `return (${expr});`)({ _local: local }, { manualPaidPreviewLoading: false, isProcessing: false, manualPaidPreview: null, manualPaidPreviewError: null });
}

describe('주문 상세 일괄변경 확인 창 — 「확인」 잠김', () => {
  // @scenario from_status=shipping,to_status=delivered,transition_path=option_bulk,classification=forward_adjacent,verify_stage=api_status
  // @effects order_detail_bulk_delivered_needs_no_carrier_reentry
  it('확인 단추를 찾는다', () => {
    expect(button).toBeTruthy();
  });

  // @scenario from_status=preparing,to_status=shipping,transition_path=option_bulk,classification=forward_jump,verify_stage=api_status
  // @effects order_detail_bulk_delivered_needs_no_carrier_reentry
  it.each(['shipping_ready', 'shipping'])('%s 는 택배사·송장이 없으면 잠근다', (status) => {
    expect(disabled({ batchOrderStatus: status })).toBe(true);
  });

  // @scenario from_status=shipping,to_status=delivered,transition_path=option_bulk,classification=forward_adjacent,verify_stage=api_status
  // @effects order_detail_bulk_delivered_needs_no_carrier_reentry
  it('배송완료는 택배사·송장 없이 풀린다', () => {
    expect(disabled({ batchOrderStatus: 'delivered' })).toBe(false);
  });
});
