/**
 * @file shop-show-label-link.test.tsx
 * @description 상품 상세 머리 줄의 라벨 뱃지 — 주소 이름이 있으면 라벨 상품 목록 링크, 없으면 글자
 *
 * @scenario-manifest templates/_bundled/sirsoft-basic/tests/scenarios/shop-label-links.yaml
 *
 * @vitest-environment jsdom
 */
import { describe, it, expect } from 'vitest';
import fs from 'fs';
import path from 'path';
import { dataBindingEngine } from '@core/template-engine/DataBindingEngine';

const folder = path.resolve(__dirname, '../../layouts/partials/shop/detail');
const badge = JSON.parse(fs.readFileSync(path.join(folder, '_label_badge.json'), 'utf-8'));
const header = fs.readFileSync(path.join(folder, '_header.json'), 'utf-8');
const [link, plain] = badge.children;
const ev = (expression: string, labelItem: any): any =>
  dataBindingEngine.evaluateExpression(String(expression).replace(/^\{\{/, '').replace(/\}\}$/, ''), { labelItem } as any);
const text = (template: string, context: any): string =>
  dataBindingEngine.resolveBindings(String(template), context, { skipCache: true } as any);

describe('상품 상세의 라벨 뱃지', () => {
  // @scenario case=detail_badge
  // @effects detail_badge_links_to_label
  it('주소 이름이 있으면 링크, 없으면 글자로 그린다', () => {
    expect(header).toContain('"partial": "./_label_badge.json"');
    expect([ev(link.if, { slug: 'new' }), ev(plain.if, { slug: 'new' }), ev(link.if, {}), ev(plain.if, {})]).toEqual([true, false, false, true]);
    expect([link.name, plain.name]).toEqual(['A', 'Span']);
    expect(text(link.props.href, { _global: { shopBase: '/shop' }, labelItem: { slug: 'new' } })).toBe('/shop/products?label=new');
    expect(link.props['aria-label']).toBe('$t:shop.product.label_link|name={{labelItem.name}}');
    expect(link.actions[0]).toMatchObject({ type: 'click', handler: 'navigate' });
    expect(link.props.className).toContain('min-h-6');
  });

  // @scenario case=detail_badge
  // @effects detail_badge_keeps_colors
  it('색은 두 모양이 같고, 글자색은 바탕과 대비가 큰 쪽이다', () => {
    const chip = link.children[0];
    expect(chip.props).toEqual(plain.props);
    expect(text(chip.props.style, { labelItem: { color: '#FFEE58' } })).toBe('background-color: #FFEE58; color: #000000');
    expect(text(chip.props.style, { labelItem: { color: '#1447E6' } })).toBe('background-color: #1447E6; color: #ffffff');
    expect(text(chip.props.style, { labelItem: { color: 'red' } })).toBe('background-color: #6B7280; color: #ffffff');
  });
});
