/**
 * @file admin-user-form-field-default-submit.test.ts
 * @description 관리자 회원 추가 — 화면에 켜져 보이는 추가 항목의 처음 값이 전송 본문에 실린다
 *
 * @scenario-manifest tests/scenarios/member-field-default-submit.yaml
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';

import layout from '../../layouts/admin_user_form.json';

type Node = Record<string, any>;

const engine = new DataBindingEngine();

/** 트리 안의 객체를 모두 모은다 */
function walk(node: unknown, out: Node[] = []): Node[] {
  if (Array.isArray(node)) node.forEach((child) => walk(child, out));
  else if (node && typeof node === 'object') {
    out.push(node as Node);
    Object.values(node).forEach((child) => walk(child, out));
  }
  return out;
}

const calls = walk(layout).filter((node) => node.handler === 'apiCall' && /admin\/users/.test(String(node.target ?? node.params?.target ?? '')) && /memberFields/.test(String(node.params?.body ?? '')));
const bodyOf = (call: Node, context: Record<string, unknown>): any => {
  const raw = String(call.params?.body ?? call.body);
  return engine.evaluateExpression(raw.replace(/^\{\{/, '').replace(/\}\}$/, ''), context);
};

const fields = [
  { key: 'language', name: 'language', owner: 'core', default: 'ko' },
  { key: 'newsletter', name: 'custom_fields.newsletter', owner: 'custom', default: true },
  { key: 'job', name: 'custom_fields.job', owner: 'custom', default: null },
  { key: 'late', name: 'custom_fields.late', owner: 'custom', default: true, deferred: true },
  { key: 'notify', name: 'notify', owner: 'sirsoft-board', default: true },
];
const context = (form: Record<string, unknown>, extra: Record<string, unknown> = {}) => ({
  _local: { form: form }, memberFields: { data: { fields } }, query: {}, route: {}, ...extra,
});

describe('관리자 회원 추가: 추가 항목의 처음 값', () => {
  /**
   * @scenario case=default_submitted
   * @effects shown_default_is_submitted, touched_value_wins_over_default
   */
  it('손대지 않은 추가 항목은 처음 값으로 보내고, 사용자가 끈 값은 그대로 둔다. 코어와 확장 항목은 보내지 않는다(사이트 기본값을 따르는 상태가 굳지 않게)', () => {
    expect(calls.length).toBeGreaterThan(0);
    for (const call of calls) {
      expect(bodyOf(call, context({ email: 'a@b.c' }))).toEqual({ email: 'a@b.c', custom_fields: { newsletter: true } });
      expect(bodyOf(call, context({ language: 'en', custom_fields: { newsletter: false, job: '개발' }, notify: false }))).toEqual({ language: 'en', custom_fields: { newsletter: false, job: '개발' }, notify: false });
    }
  });

  /**
   * @scenario case=existing_member
   * @effects existing_member_value_is_not_replaced_by_default
   */
  it('이미 있는 회원을 고칠 때는 처음 값을 보내지 않는다', () => {
    for (const call of calls) {
      expect(bodyOf(call, context({ email: 'a@b.c' }, { route: { id: '7' } }))).toEqual({ email: 'a@b.c' });
    }
  });
});
