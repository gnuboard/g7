/**
 * 새로 만들기를 겸하는 저장 단추와 돈·발송 단추는 연타 잠금(`lockRepeatClick`)을 켠다.
 *
 * `disabled="{{…isSaving}}"` 는 첫 클릭이 화면에 그려진 뒤에야 걸려, 더블클릭이 등록 요청을 두 번 보냈다.
 *
 * @scenario-manifest templates/_bundled/sirsoft-admin_basic/tests/scenarios/save-button-repeat-click.yaml
 */
import { describe, it, expect } from 'vitest';
import { globSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const root = resolve(__dirname, '../..');

/** 두 번 가면 새 줄이 생기거나 돈·발송이 겹치는 단추 */
const MONEY_OR_SEND: string[] = ['trust_key_add_submit', 'withdraw_confirm_submit_button'];
/** 같은 값을 다시 보내도 결과가 같은 단추 */
const IDEMPOTENT: string[] = ['opt_out_button'];

function buttons(node: any, out: any[] = []): any[] {
  if (Array.isArray(node)) node.forEach((n) => buttons(n, out));
  else if (node && typeof node === 'object') {
    if (node.name === 'Button') out.push(node);
    Object.values(node).forEach((n) => buttons(n, out));
  }
  return out;
}

const all = globSync('layouts/**/*.json', { cwd: root }).flatMap((file) => buttons(JSON.parse(readFileSync(resolve(root, file), 'utf8'))).map((node) => ({ file, node })));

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
});
