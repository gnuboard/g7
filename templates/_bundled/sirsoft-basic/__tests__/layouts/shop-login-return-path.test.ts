/**
 * @file shop-login-return-path.test.ts
 * @description 쇼핑 화면의 「로그인」 단추가 보던 주소를 싣고 가는지 잠근다.
 *
 * 배경: 쿠폰 받기 안내 창과 개인결제 마일리지 안내가 식에서 쓸 수 없는 `location.pathname` 을 읽어
 * `redirect` 가 빈 값이 됐고, 로그인하면 보던 상품이 아니라 첫 화면으로 갔다.
 *
 * @scenario-manifest tests/scenarios/shop-login-return-path.yaml
 */

import { describe, it, expect } from 'vitest';
import * as fs from 'fs';
import * as path from 'path';

const layoutsDir = path.resolve(__dirname, '../../layouts');

function jsonFiles(dir: string): string[] {
  return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) return jsonFiles(full);
    return entry.name.endsWith('.json') ? [full] : [];
  });
}

describe('로그인 뒤 보던 화면으로 돌아가기', () => {
  // @scenario screen=coupon_modal
  // @scenario screen=personal_payment
  // @effects login_link_carries_current_path
  it.each([
    ['partials/shop/detail/_modal_login_required.json'],
    ['shop/personal_payment.json'],
  ])('%s 의 로그인 주소가 지금 경로를 싣는다', (file) => {
    const source = fs.readFileSync(path.join(layoutsDir, file), 'utf-8');
    expect(source).toContain('/login?redirect={{route.path}}');
    expect(source).toMatch(/"redirect":\s*"\{\{route\.path\}\}"/);
  });

  // @scenario screen=all_layouts
  // @effects no_layout_reads_window_location
  it('어느 레이아웃도 식에서 location.pathname 을 읽지 않는다', () => {
    const offenders = jsonFiles(layoutsDir).filter((f) => /\{\{\s*location\./.test(fs.readFileSync(f, 'utf-8')));
    expect(offenders).toEqual([]);
  });
});
