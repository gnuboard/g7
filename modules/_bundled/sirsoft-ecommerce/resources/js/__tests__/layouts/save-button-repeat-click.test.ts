/**
 * 새로 만들기를 겸하는 저장 단추와 돈·발송 단추는 연타 잠금(`lockRepeatClick`)을 켠다.
 *
 * `disabled="{{…isSaving}}"` 는 첫 클릭이 화면에 그려진 뒤에야 걸려, 더블클릭이 등록 요청을 두 번 보냈다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/save-button-repeat-click.yaml
 */
import { describe, it, expect } from 'vitest';
import { globSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const root = resolve(__dirname, '../../../..');

/** 두 번 가면 새 줄이 생기거나 돈·발송이 겹치는 단추 */
const MONEY_OR_SEND: string[] = ['send_submit_button', 'refund_submit_button', 'manual_submit_button', 'extend_submit_button', 'bulk_execute_button', 'cash_receipt_modal_submit', 'modal_cash_receipt_submit'];
/** 같은 값을 다시 보내도 결과가 같은 단추 */
const IDEMPOTENT: string[] = [];

/** 두 번 가면 돈·재고·상태 변경이 겹치거나 성공과 오류 알림이 함께 뜨는 처리기 */
const WRITE_HANDLERS: string[] = [
  'storeClaimRefundRequest', 'executeClaimRefund', 'withdrawClaimOnBehalf', 'executeClaimItemBulkStatus', 'executeClaimStatusTransition', 'restoreClaimStock',
  'resolveClaimPaymentRefundResult', 'executeClaimBulkAction', 'executeClaimCompletion', 'deliverClaimTracking', 'submitAdminClaimRequest',
  'processOrderDetailBulkChange', 'executeCancelOrder', 'confirmDeposit', 'executeOrderBulkAction', 'copyProduct',
];
/** 두 번 가면 새 줄이 둘 생기거나 돈 처리가 겹치는 요청 */
const WRITE_REQUEST = /^POST .*\/(presets|exports|retry|extra-fee-templates|reply|cancel|confirm-deposit|regenerate-link|bulk\/\{\{[^}]*\}\})$/;

function buttons(node: any, out: any[] = []): any[] {
  if (Array.isArray(node)) node.forEach((n) => buttons(n, out));
  else if (node && typeof node === 'object') {
    if (node.name === 'Button') out.push(node);
    Object.values(node).forEach((n) => buttons(n, out));
  }
  return out;
}

const all = globSync('resources/layouts/**/*.json', { cwd: root }).flatMap((file) => buttons(JSON.parse(readFileSync(resolve(root, file), 'utf8'))).map((node) => ({ file, node })));

describe('저장 단추 연타 잠금', () => {
  /**
   * @scenario button=create_or_update
   * @effects create_or_update_save_buttons_lock_repeat_click
   */
  it('등록과 수정을 겸하는 저장 단추는 모두 잠금을 켠다', () => {
    const targets = all.filter(({ node }) => /"method":"\{\{[^"]*'POST'/.test(JSON.stringify(node.actions ?? [])) && !IDEMPOTENT.includes(node.id));
    expect(targets.length).toBeGreaterThan(0);
    expect(targets.filter(({ node }) => node.props?.lockRepeatClick !== true).map(({ file, node }) => `${file}#${node.id ?? ''}`)).toEqual([]);
  });

  /**
   * @scenario button=money_or_send
   * @effects money_and_send_buttons_lock_repeat_click
   */
  it('돈·발송 단추는 잠금을 켠다', () => {
    for (const id of MONEY_OR_SEND) {
      const found = all.filter(({ node }) => node.id === id);
      expect(found.length, id).toBeGreaterThan(0);
      expect(found.every(({ node }) => node.props?.lockRepeatClick === true), id).toBe(true);
    }
  });

  /**
   * @scenario button=money_or_send
   * @effects write_handler_buttons_lock_repeat_click
   */
  it('돈·재고·주문 상태를 바꾸는 처리기나 새 줄을 만드는 요청을 부르는 관리자 단추는 잠금을 켠다', () => {
    const calls = (node: any): string[] => {
      const out: string[] = [];
      JSON.parse(JSON.stringify(node.actions ?? []), (_key, value) => {
        if (value?.handler === 'apiCall') out.push(`${value.params?.method ?? ''} ${value.target ?? ''}`);
        else if (typeof value?.handler === 'string') out.push(value.handler.replace('sirsoft-ecommerce.', ''));
        return value;
      });
      return out;
    };
    const targets = all.filter(({ file, node }) => file.includes('/admin/') && calls(node).some((call) => WRITE_HANDLERS.includes(call) || WRITE_REQUEST.test(call)));

    for (const handler of WRITE_HANDLERS) {
      expect(targets.some(({ node }) => calls(node).includes(handler)), handler).toBe(true);
    }
    expect(targets.filter(({ node }) => node.props?.lockRepeatClick !== true).map(({ file, node }) => `${file}#${node.id ?? calls(node)[0]}`)).toEqual([]);
  });
});
