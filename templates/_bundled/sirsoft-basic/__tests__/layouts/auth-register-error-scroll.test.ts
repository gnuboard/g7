import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

/**
 * 회원가입 — 서버가 거절하면 첫 오류 칸으로 옮긴다
 *
 * 폼이 길어 좁은 화면에서는 [회원가입] 단추와 오류 칸이 한 화면에 들어오지 않는다.
 *
 * @scenario-manifest tests/scenarios/auth-register-contact-fields.yaml
 */
describe('회원가입 — 거절 뒤 첫 오류로 이동', () => {
  // @scenario part=error
  // @effects register_rejection_scrolls_to_first_error
  it('칸 오류가 있을 때만 첫 오류 문구를 화면 가운데로 옮긴다', () => {
    const form = readFileSync(resolve(__dirname, '../../layouts/partials/auth/_register_form.json'), 'utf8');
    const actions: any[] = [];
    JSON.parse(form, (_k, v) => {
      if (v && typeof v === 'object' && v.handler === 'scrollIntoView') actions.push(v);
      return v;
    });

    expect(actions).toHaveLength(1);
    expect(actions[0].if).toContain('errors');
    expect(actions[0].params).toMatchObject({ selector: '#registerForm .form-error, #registerForm .text-red-600.text-xs', block: 'center', waitForElement: true });
  });
});
