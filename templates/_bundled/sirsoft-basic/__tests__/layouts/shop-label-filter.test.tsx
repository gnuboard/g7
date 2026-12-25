/**
 * @file shop-label-filter.test.tsx
 * @description 전체 상품 목록·분류 화면의 라벨 칩 줄 — 데이터소스, 요청 값, 칩의 켜짐·이동 값·잠금. 식은 굽힌 짝
 *   `.json` 을 실제 바인딩 엔진으로 평가한다.
 *
 * @scenario-manifest templates/_bundled/sirsoft-basic/tests/scenarios/shop-label-links.yaml
 *
 * @vitest-environment jsdom
 */
import { describe, it, expect } from 'vitest';
import fs from 'fs';
import path from 'path';
import { dataBindingEngine } from '@core/template-engine/DataBindingEngine';

const root = path.resolve(__dirname, '../..');
const read = (relative: string): string => fs.readFileSync(path.join(root, relative), 'utf-8');
const json = (relative: string): any => JSON.parse(read(relative));
const row = json('layouts/partials/shop/list/_label_filter.json');
const [all, chip] = row.children;
const ev = (expression: string, context: Record<string, any>): any =>
  dataBindingEngine.evaluateExpression(String(expression).replace(/^\{\{/, '').replace(/\}\}$/, ''), context as any);
const text = (template: string, context: Record<string, any>): string =>
  dataBindingEngine.resolveBindings(String(template), context as any, { skipCache: true } as any);
const at = (label: string | undefined, slug = 'new', color = '#FFEE58') => ({ query: { label }, labelChip: { slug, name: '신상', color } });
const next = (label: string | undefined, slug?: string) => ev(chip.actions[0].params.query.label, at(label, slug));
const TEN = Array.from({ length: 10 }, (_, i) => `l${i}`).join(',');

describe('라벨 칩 줄', () => {
  // @scenario case=filter_requests
  // @effects filter_requests_follow_url
  it.each(['shop/index', 'shop/category'])('%s — 켜진 라벨을 받고 상품 요청에 주소의 라벨을 싣는다', (name) => {
    const layout = json(`layouts/${name}.json`);
    const source = (id: string) => layout.data_sources.find((d: any) => d.id === id);
    expect(source('shop_labels')).toMatchObject({
      endpoint: '/api/modules/sirsoft-ecommerce/product-labels',
      auth_mode: 'optional',
      loading_strategy: 'progressive',
    });
    expect(ev(source('products').params.label, { query: { label: 'new,sale' } })).toBe('new,sale');
    expect(ev(source('products').params.label, { query: {} })).toBe('');
    // 봇 화면에는 조작 줄의 자료를 싣지 않는다
    expect(layout.meta.seo.data_sources).not.toContain('shop_labels');
  });

  // @scenario case=filter_requests
  // @effects filter_row_above_sort_bar
  it('두 화면 모두 정렬 줄 바로 위에 놓인다', () => {
    for (const file of ['layouts/shop/category.json', 'layouts/partials/shop/list/_search_filter_bar.json']) {
      const order = [...read(file).matchAll(/"partial": "[^"]*\/(_label_filter|_sort_bar)\.json"/g)].map((m) => m[1]);
      expect(order, file).toEqual(['_label_filter', '_sort_bar']);
    }
  });

  // @scenario case=filter_toggle
  // @effects filter_chip_toggles_label
  it('누르면 더해지고 한 번 더 누르면 빠지며, 쪽수를 비우고 나머지 조건은 이어받는다', () => {
    expect([next(undefined), next('sale'), next('new'), next('sale,new'), next('new,sale')]).toEqual(['new', 'sale,new', '', 'sale', 'sale']);
    for (const button of [all, chip]) {
      expect(button.actions[0]).toMatchObject({ type: 'click', handler: 'navigate', params: { path: '{{route.path}}', mergeQuery: true } });
      expect(button.actions[0].params.query.page).toBe('');
      expect(Object.keys(button.actions[0].params.query)).toEqual(['label', 'page']);
      expect(button.props.type).toBe('button');
    }
    expect(all.actions[0].params.query.label).toBe('');
  });

  // @scenario case=filter_toggle
  // @effects filter_pressed_state
  it('켠 칩은 눌림 상태·라벨 색 바탕·✓, 꺼진 칩은 색 점. 아무것도 안 켰으면 「전체」가 눌림', () => {
    expect([ev(chip.props['aria-pressed'], at('new,sale')), ev(chip.props['aria-pressed'], at('new,sale', 'sale')), ev(chip.props['aria-pressed'], at('news'))]).toEqual([true, true, false]);
    expect([ev(all.props['aria-pressed'], at(undefined)), ev(all.props['aria-pressed'], at('new'))]).toEqual([true, false]);
    expect(ev(chip.props.style, at('new'))).toBe('background-color: #FFEE58; color: #000000');
    expect(ev(chip.props.style, at('new', 'new', '#1447E6'))).toContain('color: #ffffff');
    expect(ev(chip.props.style, at('new', 'new', 'bad'))).toContain('#6B7280');
    expect(ev(chip.props.style, at(''))).toBe('');
    const [check, dot, name] = chip.children;
    expect([ev(check.if, at('new')), ev(dot.if, at('new')), ev(check.if, at('')), ev(dot.if, at(''))]).toEqual([true, false, false, true]);
    expect(text(name.text, at('')).replace(/[\uFDD0\uFDD1]/g, '')).toBe('신상');
  });

  // @scenario case=filter_limits
  // @effects filter_locks_at_ten
  it('10개를 켜면 나머지만 잠기고, 라벨이 없거나 받는 중이면 줄이 없다', () => {
    expect([ev(chip.props.disabled, at(TEN)), ev(chip.props.disabled, at(TEN, 'l3')), ev(chip.props.disabled, at('a,b'))]).toEqual([true, false, false]);
    expect([ev(row.if, {}), ev(row.if, { shop_labels: { data: [] } }), ev(row.if, { shop_labels: { data: [{}] } })]).toEqual([false, false, true]);
    expect(chip.iteration.source).toBe('{{shop_labels?.data ?? []}}');
  });

  // @scenario case=filter_limits
  // @effects filter_reset_button
  it('라벨만 켜도 [초기화] 가 보인다', () => {
    const condition = read('layouts/partials/shop/list/_sort_bar.json').match(/"if": "(.*exclude_sold_out.*)"/)![1];
    expect([ev(condition, { query: { label: 'new' } }), ev(condition, { query: {} })]).toEqual([true, false]);
  });

  // @scenario case=filter_requests
  // @effects filter_editor_ready
  it('편집기 표본과 ko·en 문구가 있다', () => {
    expect(json('editor-spec/sampleData.json').byDataSourceId.shop_labels.data).toHaveLength(3);
    for (const locale of ['ko', 'en']) {
      const shop = json(`lang/partial/${locale}/shop.json`);
      expect([shop.label_filter.group, shop.label_filter.all, shop.product_card.label_link, shop.product.label_link].every(Boolean)).toBe(true);
      expect(json(`lang/partial/${locale}/editor.json`).data_source.shop_labels).toBeTruthy();
    }
  });
});
