/**
 * @file shop-label.test.tsx
 * @description 라벨별 상품 목록 화면(`shop/label`) — 데이터소스 주소와 파라미터, 머리 줄(뱃지·이름), 정렬·쪽 이동,
 *   빈 상태 문구, 꺼진·없는 라벨의 404, 검색엔진 선언. 식은 굽힌 짝 `.json` 을 실제 바인딩 엔진으로 평가한다.
 *
 * @scenario-manifest templates/_bundled/sirsoft-basic/tests/scenarios/shop-label-screen.yaml
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect } from 'vitest';
import fs from 'fs';
import path from 'path';
import { dataBindingEngine } from '@core/template-engine/DataBindingEngine';

type Node = Record<string, any>;

const root = path.resolve(__dirname, '../..');
const json = (relative: string): any => JSON.parse(fs.readFileSync(path.join(root, relative), 'utf-8'));
const layout = json('layouts/shop/label.json');
const grid = json('layouts/partials/shop/list/_product_grid.json');
const sortBar = json('layouts/partials/shop/list/_sort_bar.json');

/**
 * 트리에서 조건에 맞는 노드를 모두 찾는다.
 *
 * @param node 시작 노드
 * @param match 조건
 * @param out 결과
 * @returns 찾은 노드
 */
function collect(node: any, match: (n: Node) => boolean, out: Node[] = []): Node[] {
  if (!node || typeof node !== 'object') return out;
  if (Array.isArray(node)) {
    node.forEach((n) => collect(n, match, out));
    return out;
  }
  if (match(node)) out.push(node);
  Object.values(node).forEach((v) => collect(v, match, out));
  return out;
}

const byId = (tree: any, id: string): Node => collect(tree, (n) => n.id === id)[0];
const ev = (expression: string, context: Node) =>
  dataBindingEngine.evaluateExpression(String(expression).replace(/^\{\{/, '').replace(/\}\}$/, ''), context as any);
const resolve = (template: string, context: Node) =>
  dataBindingEngine.resolveBindings(String(template), context as any, { skipCache: true } as any);
const source = (id: string): Node => layout.data_sources.find((d: Node) => d.id === id);

describe('라벨별 상품 목록 화면', () => {
  // @scenario case=label_screen
  // @effects label_screen_requests
  it('라벨과 상품을 주소의 라벨로 받는다 — 로그인은 선택이고 정렬이 없으면 기본순', () => {
    expect(layout.extends).toBe('_user_base');
    const context = { route: { slug: 'new' }, query: {} };
    expect(resolve(source('label').endpoint, context)).toBe('/api/modules/sirsoft-ecommerce/product-labels/new');
    const products = source('products');
    expect(products.endpoint).toBe('/api/modules/sirsoft-ecommerce/products');
    expect(products.auth_mode).toBe('optional');
    expect(resolve(products.params.label, context)).toBe('new');
    expect(products.params.per_page).toBe(12);
    expect(ev(products.params.sort, context)).toBe('default');
    expect(ev(products.params.sort, { query: { sort: 'sales' } })).toBe('sales');
    expect(ev(products.params.page, { query: { page: '2' } })).toBe('2');
    expect(ev(products.params.exclude_sold_out, { query: { exclude_sold_out: '1' } })).toBe('1');
  });

  // @scenario case=label_screen
  // @effects label_screen_header
  it('머리 줄은 라벨 색 뱃지와 이름이고, 뱃지는 되풀이라 읽어 주지 않는다. 총 상품 수는 정렬 줄에 있다', () => {
    const label = { data: { slug: 'new', name: '신상', color: '#FFEE58' } };
    const badge = byId(layout, 'shop_label_badge');
    expect(badge.props['aria-hidden']).toBe('true');
    const style = resolve(badge.props.style, { label });
    expect(style).toContain('background-color: #FFEE58');
    expect(style).toContain('color: #000000');
    expect(resolve(badge.props.style, { label: { data: { color: '#1447E6' } } })).toContain('color: #ffffff');
    expect(resolve(badge.props.style, { label: { data: { color: 'x' } } })).toContain('background-color: #6B7280');
    expect(ev(badge.if, { label: null })).toBe(false);
    expect(resolve(byId(layout, 'shop_label_name').text, { label }).replace(/[\uFDD0\uFDD1]/g, '')).toBe('신상');
    expect(JSON.stringify(sortBar)).toContain('$t:shop.total_count|count={{products?.data?.pagination?.total ?? 0}}');
  });

  // @scenario case=label_screen
  // @effects label_screen_shared_parts
  it('정렬 줄과 격자는 분류 화면과 같은 조각이고, 정렬·쪽 이동은 보던 주소에 쿼리만 바꾼다', () => {
    const partials = collect(layout, (n) => typeof n.partial === 'string').map((n) => n.partial);
    expect(partials).toEqual(['partials/shop/list/_sort_bar.json', 'partials/shop/list/_product_grid.json']);
    const select = collect(sortBar, (n) => n.name === 'Select')[0];
    expect(select.actions[0].params).toMatchObject({ path: '{{route.path}}', mergeQuery: true, query: { page: '1' } });
    const pages = collect(grid, (n) => n.name === 'Pagination')[0];
    expect(pages.actions[0].params).toMatchObject({ path: '{{route.path}}', mergeQuery: true });
  });

  // @scenario case=label_empty
  // @effects label_screen_empty_text
  it('상품이 없으면 「이 라벨의 상품이 없습니다」만 보이고, 다른 목록의 빈 문구는 그대로다', () => {
    expect(layout.computed.emptyProductsText).toBe('$t:shop.label.empty');
    const [screen, noProducts, noResults] = collect(grid, (n) => n.name === 'P');
    // 문구는 늘 하나만 — 화면 문구가 있으면 그것만, 없으면 검색 여부에 맞는 기본 안내 하나
    const label = { _computed: { emptyProductsText: '라벨 문구' }, query: {} };
    expect(ev(screen.text, label)).toBe('라벨 문구');
    expect(ev(screen.if, label)).toBe(true);
    expect(ev(noProducts.if, label)).toBe(false);
    expect(ev(noResults.if, { ...label, query: { keyword: 'zz' } })).toBe(false);
    expect(ev(screen.if, { _computed: {}, query: {} })).toBe(false);
    expect(noProducts.text).toBe('$t:shop.no_products');
    expect(ev(noProducts.if, { _computed: {}, query: {} })).toBe(true);
    expect(noResults.text).toBe('$t:shop.no_search_results');
    expect(ev(noResults.if, { _computed: {}, query: { keyword: 'zz' } })).toBe(true);
    expect(json('lang/partial/ko/shop.json').label.empty).toBe('이 라벨의 상품이 없습니다.');
    expect(json('lang/partial/en/shop.json').label.empty).toBeTruthy();
  });

  // @scenario case=label_not_found
  // @effects label_screen_not_found
  it('꺼진 라벨·없는 라벨(404)은 본문 자리가 없는 페이지 화면이 된다', () => {
    const handling = JSON.stringify(source('label').errorHandling);
    expect(source('label').errorHandling['404']).toMatchObject({ handler: 'showErrorPage', params: { errorCode: 404, target: 'content' } });
    expect(handling).toContain('403');
  });

  // @scenario case=label_seo
  // @effects label_screen_seo
  it('검색엔진 선언 — 종류 label, 끄는 설정, 쓰는 데이터와 변수', () => {
    const seo = layout.meta.seo;
    expect(seo).toMatchObject({ enabled: true, page_type: 'label', toggle_setting: '$module_settings:sirsoft-ecommerce:seo.seo_label', data_sources: ['label', 'products'] });
    expect(seo.vars.label_name).toBe("{{label.data.name ?? ''}}");
    expect(seo.structured_data['@type']).toBe('ItemList');
  });

  // @scenario case=label_screen
  // @effects label_screen_editor_ready
  it('편집기 이름표와 표본이 있다', () => {
    const sample = json('editor-spec/sampleData.json').byDataSourceId;
    expect(Object.keys(sample.label.data)).toEqual(expect.arrayContaining(['slug', 'name', 'color', 'url']));
    expect(sample.products).toBeTruthy();
    ['ko', 'en'].forEach((locale) => expect(json(`lang/partial/${locale}/editor.json`).data_source.label).toBeTruthy());
    ['ko', 'en'].forEach((locale) => expect(json(`lang/partial/${locale}/user.json`).shop.label_title).toBeTruthy());
  });
});
