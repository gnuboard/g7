/**
 * @file shop-sort-default.test.ts
 * @description 상품 목록 정렬 「기본순」 — 정렬 줄 첫 항목이 `default` 이고, 주소에 정렬이 없을 때 전체 목록·분류 화면의
 *   목록 데이터소스가 `default` 를 보낸다(운영자가 분류에 상품 순서를 정했으면 그 순서가 먼저, 아니면 서버가 최신순과 같은 경로로 준다).
 *
 * @scenario-manifest templates/_bundled/sirsoft-basic/tests/scenarios/shop-exhibition.yaml
 */

import { describe, it, expect } from 'vitest';
import fs from 'fs';
import path from 'path';
import { dataBindingEngine } from '@core/template-engine/DataBindingEngine';

const layoutsDir = path.resolve(__dirname, '../../layouts');
const load = (relative: string): any => JSON.parse(fs.readFileSync(path.join(layoutsDir, relative), 'utf-8'));

/**
 * 트리에서 조건에 맞는 노드를 모두 찾는다.
 *
 * @param node 시작 노드
 * @param match 조건
 * @param out 결과
 * @returns 찾은 노드
 */
function collect(node: any, match: (n: any) => boolean, out: any[] = []): any[] {
  if (!node || typeof node !== 'object') return out;
  if (Array.isArray(node)) {
    node.forEach((n) => collect(n, match, out));
    return out;
  }
  if (match(node)) out.push(node);
  Object.values(node).forEach((v) => collect(v, match, out));
  return out;
}

const evaluate = (expression: string, context: Record<string, unknown>) =>
  dataBindingEngine.evaluateExpression(String(expression).replace(/^\{\{/, '').replace(/\}\}$/, ''), context as any);

describe('상품 목록 정렬 기본순', () => {
  // @scenario case=sort_default
  // @effects sort_bar_default_first
  it('정렬 줄의 첫 항목이 「기본순」(default)이고 주소에 정렬이 없으면 그 값이 골라져 있다', () => {
    const sortBar = load('partials/shop/list/_sort_bar.json');
    const select = collect(sortBar, (n) => n.name === 'Select' && n.props?.name === 'sort')[0];
    const options = select.props.options as Array<{ value: string; label: string }>;
    expect(options.map((o) => o.value)).toEqual(['default', 'latest', 'sales', 'reviews', 'price_asc', 'price_desc', 'views']);
    expect(options[0].label).toBe('$t:shop.sort.default');
    expect(evaluate(select.props.value, { query: {} })).toBe('default');
    expect(evaluate(select.props.value, { query: { sort: 'sales' } })).toBe('sales');
  });

  // @scenario case=sort_default
  // @effects list_data_source_default_sort
  it.each([['shop/index.json'], ['shop/category.json']])('%s 의 목록 데이터소스는 정렬이 없으면 default 를 보낸다', (file) => {
    const products = collect(load(file), (n) => n.id === 'products' && n.type === 'api')[0];
    expect(evaluate(products.params.sort, { query: {} })).toBe('default');
    expect(evaluate(products.params.sort, { query: { sort: 'latest' } })).toBe('latest');
  });

  // @scenario case=sort_default
  // @effects sort_bar_default_first
  it('「기본순」 문구가 ko·en 에 있다', () => {
    const ko = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../lang/partial/ko/shop.json'), 'utf8'));
    const en = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../lang/partial/en/shop.json'), 'utf8'));
    expect(ko.sort.default).toBe('기본순');
    expect(en.sort.default).toBe('Default');
  });
});
