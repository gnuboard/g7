// e2e:allow 폭별 배치는 className 계약이라 이 구조 시험이 단언한다. 실제 좌표(1280·1024·768·390, 라이트·다크)는 브라우저 실측으로 확인했다.
/**
 * 선택 상자와 입력 칸을 한 행에 둔 검색 필터의 배치 계약
 *
 * @description
 * 감싸는 상자에서 `flex flex-col gap-*` 가 빠지고 넓은 폭의 `flex-row items-center` 만 남아, 선택 상자와 입력 칸이
 * 0px 로 맞붙어 겹쳐 보이던 문제(상품 관리 가격, 결제 실패 내역 기간, 개인결제 기간·금액)의 회귀 시험이다.
 * 폭 구간 값은 기본 className 을 통째로 바꾸므로 기본과 구간 값 양쪽에 flex 와 gap 이 있어야 한다.
 */
import { describe, it, expect } from 'vitest';

import productFilter from '../../../layouts/admin/partials/admin_ecommerce_product_list/_partial_filter_section.json';
import paymentFailure from '../../../layouts/admin/admin_ecommerce_payment_failure_history.json';
import personalPayment from '../../../layouts/admin/admin_ecommerce_personal_payment.json';

/** id 로 노드를 찾는다 */
function findById(node: any, id: string): any {
  if (!node || typeof node !== 'object') return null;
  if (!Array.isArray(node) && node.id === id) return node;
  for (const value of Object.values(node)) {
    const found = findById(value, id);
    if (found) return found;
  }
  return null;
}

/** 행 안에서 폭 구간 값을 가진 입력 묶음 상자(행 제목 다음 형제)를 찾는다 */
const inputGroupOf = (row: any) => row.children.find((child: any) => child.name === 'Div' && child.responsive);

const ROWS: Array<[string, any, string]> = [
  ['상품 관리 가격', productFilter, 'price_filter_row'],
  ['결제 실패 내역 기간', paymentFailure, 'date_filter_row'],
  ['개인결제 기간', personalPayment, 'date_filter_row'],
  ['개인결제 금액', personalPayment, 'amount_filter_row'],
];

describe('검색 필터 — 선택 상자와 입력 칸 묶음의 배치', () => {
  // @scenario check=input_group_display
  // @effects filter_input_groups_keep_flex_and_gap_at_every_width
  it.each(ROWS)('%s — 기본과 넓은 폭 양쪽에 flex 와 gap 이 있다', (_label, layout, id) => {
    const group = inputGroupOf(findById(layout, id));
    expect(group).toBeTruthy();

    const base = group.props.className.split(' ');
    expect(base).toEqual(expect.arrayContaining(['ecommerce:flex', 'ecommerce:flex-col']));
    expect(base.some((c: string) => c.startsWith('ecommerce:gap-'))).toBe(true);

    const wide = group.responsive['768-'].props.className.split(' ');
    expect(wide).toEqual(expect.arrayContaining(['ecommerce:flex', 'ecommerce:flex-row']));
    expect(wide.some((c: string) => c.startsWith('ecommerce:gap-'))).toBe(true);
  });
});
