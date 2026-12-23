/**
 * @file orderCompleteOverseasAddress.test.ts
 * @description 주문 완료 화면의 해외 배송지 — 주문 응답이 실제로 주는 칸(address_line_*·intl_*)을 읽는지 잠근다.
 *
 * 응답에 없는 city·state 와 해외 주문에서 비어 있는 zipcode 를 읽어 도시 줄이 「,」 만 남던 결함.
 * 식은 실제 앱과 같은 식 엔진(DataBindingEngine)으로 계산한다.
 */
import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import orderComplete from '../../layouts/shop/order_complete.json';

const engine = new DataBindingEngine();
const lines: string[] = [];
(function walk(node: any): void {
  if (Array.isArray(node)) { node.forEach(walk); return; }
  if (!node || typeof node !== 'object') return;
  if (typeof node.text === 'string' && node.text.includes('intl_city')) lines.push(node.text);
  if (typeof node.text === 'string' && node.text.includes('address_line_1')) lines.unshift(node.text);
  Object.values(node).forEach(walk);
})(orderComplete);

const show = (address: Record<string, unknown>) =>
  lines.map((line) => engine.evaluateExpression(line.replace(/^\{\{raw:|\}\}$/g, ''), { orderData: { data: { shipping_address: address } } } as any));

describe('주문 완료 해외 배송지', () => {
  // @scenario address=full
  // @effects overseas_city_line_filled_from_response
  it('도시·주·우편번호가 응답 값으로 채워진다', () => {
    expect(show({ address: '', zipcode: '', address_line_1: '1 Main St', address_line_2: 'Apt 2', intl_city: 'Austin', intl_state: 'TX', intl_postal_code: '78701' }))
      .toEqual(['1 Main St Apt 2', 'Austin, TX 78701']);
  });

  // @scenario address=without_state
  // @effects overseas_empty_parts_leave_no_separator
  it('주가 없는 나라는 구분 글자를 남기지 않는다', () => {
    expect(show({ address_line_1: '1 Rue', address_line_2: null, intl_city: 'Paris', intl_state: null, intl_postal_code: '75001' }))
      .toEqual(['1 Rue', 'Paris 75001']);
  });
});
