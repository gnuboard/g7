import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

/**
 * 회원등급 화면의 탭 줄은 본문 여백만큼만 바깥으로 넓힌다.
 *
 * 본문 여백은 모든 폭에서 24px(`ecommerce-admin-page-content`)인데 탭 줄이 1024 이상에서 32px 씩 나가
 * 본문이 가로로 8px 밀렸다.
 */
const layout = JSON.parse(readFileSync(resolve(__dirname, '../../../layouts/admin/admin_ecommerce_member_grade_index.json'), 'utf8'));

function find(node: any, id: string): any {
  if (!node || typeof node !== 'object') return null;
  if (!Array.isArray(node) && node.id === id) return node;
  for (const v of Object.values(node)) {
    const hit = find(v, id);
    if (hit) return hit;
  }
  return null;
}

describe('회원등급 탭 줄의 좌우 여백', () => {
  /** @effects member_grade_tabs_do_not_overflow_content */
  it('본문 여백(24px)과 같고 폭에 따라 달라지지 않는다', () => {
    expect(find(layout, 'member_grade_content').props.className).toBe('ecommerce-admin-page-content');
    const tabs = find(layout, 'member_grade_tabs');
    const classes = tabs.props.className.split(/\s+/);
    expect(classes).toContain('ecommerce:-mx-6');
    expect(classes).toContain('ecommerce:px-6');
    expect(JSON.stringify(tabs.responsive ?? {})).not.toMatch(/-mx-/);
  });
});
