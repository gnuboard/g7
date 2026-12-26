/**
 * 무효·만료된 재설정 링크 안내 — 문구가 시키는 「비밀번호 찾기」로 가는 링크가 있어야 한다.
 */
import { readFileSync } from 'fs';
import { resolve } from 'path';
import { describe, expect, it } from 'vitest';

const root = resolve(__dirname, '../..');
const layout = JSON.parse(readFileSync(resolve(root, 'layouts/auth/reset_password.json'), 'utf8'));

const collect = (node: any, match: (n: any) => boolean, out: any[] = []): any[] => {
  if (Array.isArray(node)) node.forEach((n) => collect(n, match, out));
  else if (node && typeof node === 'object') {
    if (match(node)) out.push(node);
    Object.values(node).forEach((n) => collect(n, match, out));
  }
  return out;
};

describe('무효·만료된 재설정 링크 안내', () => {
  const box = collect(layout, (n) => typeof n.if === 'string' && n.if.replace(/\s/g, '') === '{{_local?.tokenError}}')[0];

  // @scenario surface=reset_password_token_error
  // @effects expired_reset_link_offers_forgot_password
  it('첫 링크가 비밀번호 찾기로 간다', () => {
    const links = collect(box, (n) => n.props?.href).map((n) => n.props.href);
    expect(links).toEqual(['/forgot-password', '/login', '/']);
  });

  // @effects forgot_password_link_text_exists_in_ko_en
  it('링크 문구가 ko·en 에 있다', () => {
    for (const locale of ['ko', 'en']) {
      const lang = JSON.parse(readFileSync(resolve(root, `lang/partial/${locale}/auth.json`), 'utf8'));
      expect(lang.reset_password.go_to_forgot_password).toBeTruthy();
    }
  });
});
