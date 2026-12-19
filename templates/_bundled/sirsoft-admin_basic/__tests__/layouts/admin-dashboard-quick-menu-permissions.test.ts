/**
 * @file admin-dashboard-quick-menu-permissions.test.ts
 * @description 대시보드 바로가기는 도착 화면의 읽기 권한이 있을 때만 보인다.
 *
 * 제한 역할 관리자에게 왼쪽 메뉴는 「접근 가능한 메뉴가 없습니다」 인데 바로가기는 권한과 상관없이 다 보이고, 누르면 403
 * 화면이었다. 바로가기마다 도착 레이아웃이 요구하는 권한(그 화면의 `permissions`)을 같은 값으로 단다 — 게시판 확장
 * 바로가기가 이미 쓰는 방식이다. 값이 화면 쪽과 어긋나면 보이는데 403 이거나, 갈 수 있는데 안 보인다 — 그래서
 * 기대값을 손으로 적지 않고 도착 레이아웃에서 읽는다.
 */

import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect } from 'vitest';

type Node = Record<string, any>;

const ROOT = path.resolve(__dirname, '../..');

function load(rel: string): Node {
  return JSON.parse(fs.readFileSync(path.join(ROOT, rel), 'utf8'));
}

function byId(node: unknown, id: string): Node | undefined {
  if (!node || typeof node !== 'object') return undefined;
  if (!Array.isArray(node) && (node as Node).id === id) return node as Node;
  for (const v of Object.values(node as Node)) {
    const hit = byId(v, id);
    if (hit) return hit;
  }
  return undefined;
}

describe('대시보드 코어 바로가기 권한 (Q10)', () => {
  const dashboard = load('layouts/admin_dashboard.json');

  /**
   * @scenario shortcut_owner=core
   * @effects dashboard_quick_menu_gated_by_read_permission
   */
  it.each([
    ['qm_users', 'layouts/admin_user_list.json'],
    ['qm_settings', 'layouts/admin_settings.json'],
    ['qm_modules', 'layouts/admin_module_list.json'],
  ])('%s 는 도착 화면(%s)의 권한을 단다', (id, target) => {
    const node = byId(dashboard, id);
    expect(node).toBeDefined();
    expect(node!.permissions).toEqual(load(target).permissions);
    expect((node!.permissions ?? []).length).toBeGreaterThan(0);
  });
});
