/**
 * @file mypage-confirm-purchase-remaining-earn.test.ts
 * @description 구매확정 창의 「적립 예정 포인트」는 지금 확정하면 더 적립될 몫(remaining_earn_points_amount)을 말한다 (2차 브라우저 실측 D22)
 *
 * 결함: 원 상품이 이미 200P 받은 뒤 교환으로 받은 상품 줄의 구매확정 창이 「적립 예정 200P」를 말했지만, 확정해도 적립은 0 이었다
 * (같은 구매 이중 적립 방지). 창이 행의 목표 적립액(subtotal_earned_points_amount)만 읽었다.
 *
 * @scenario-manifest tests/scenarios/mypage-confirm-purchase-remaining-earn.yaml
 */
import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect } from 'vitest';

const read = (p: string) => JSON.stringify(JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../layouts', p), 'utf8')));
const items = read('partials/mypage/orders/_items.json');
const modal = read('partials/mypage/orders/_modal_confirm_purchase.json');

describe('구매확정 창 — 적립 예정은 남은 몫', () => {
  // @scenario check=items_pass_remaining
  // @effects confirm_modal_shows_remaining_earn
  it('구매확정 단추 두 곳 모두 남은 적립 몫을 창으로 넘긴다', () => {
    expect((items.match(/"remaining_earn_points_amount":"\{\{item\.remaining_earn_points_amount /g) ?? []).length).toBe(2);
    expect((items.match(/"remaining_earn_points_amount_formatted":"\{\{item\.remaining_earn_points_amount_formatted /g) ?? []).length).toBe(2);
  });
  // @scenario check=modal_uses_remaining
  // @effects confirm_modal_shows_remaining_earn
  it('창은 남은 몫이 0 이면 적립 예정 칸을 숨기고, 금액도 남은 몫을 쓴다', () => {
    expect(modal).toMatch(/confirmTarget\?\.remaining_earn_points_amount \?\? [^}]*\) > 0/);
    expect(modal).toContain('confirmTarget?.remaining_earn_points_amount_formatted');
  });
});
