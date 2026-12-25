/**
 * 회원 고르기 칸의 이름표 — 이메일을 못 보는 관리자에게 「(null)」이 붙지 않는다.
 *
 * 회귀 배경: 회원 이메일 열람 권한이 없으면 회원 검색 응답의 email 이 null 이다. 게시판 관리자·담당자·그룹·일괄 지정
 * 칸은 이름표를 `이름 + ' (' + 이메일 + ')'` 로 만들어 「홍길동 (null)」로 보였다.
 */
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

const ROOT = resolve(__dirname, '../../../layouts/admin');

const files = (dir: string): string[] =>
  readdirSync(dir).flatMap((name) => {
    const path = join(dir, name);
    return statSync(path).isDirectory() ? files(path) : name.endsWith('.json') ? [path] : [];
  });

/** 이름표 식: map(u => ({ value: u.uuid, label: <식> })) */
const labels = files(ROOT).flatMap((file) =>
  [...readFileSync(file, 'utf8').matchAll(/value: u\.uuid, label: ([^{},]+) \}\)/g)].map((m) => ({
    file: file.slice(ROOT.length + 1),
    make: new Function('u', `return ${m[1]};`) as (u: { name: string; email: string | null }) => string,
  }))
);

describe('회원 고르기 칸의 이름표', () => {
  // @effects every_member_label_field_is_checked
  it('이름표 식 5곳을 모두 찾는다', () => {
    expect(labels).toHaveLength(5);
  });

  // @scenario viewer=without_email_permission
  // @scenario viewer=with_email_permission
  // @effects member_label_omits_missing_email
  it.each(labels)('$file — 이메일이 없으면 이름만', ({ make }) => {
    expect(make({ name: '홍길동', email: null })).toBe('홍길동');
    expect(make({ name: '홍길동', email: 'a@example.test' })).toBe('홍길동 (a@example.test)');
  });
});
