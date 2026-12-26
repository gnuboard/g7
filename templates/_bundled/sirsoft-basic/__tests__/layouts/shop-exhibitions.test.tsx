/**
 * @file shop-exhibitions.test.tsx
 * @description 기획전 목록·상세 화면 — 분류 탭 이동 쿼리, 카드(부제·대표 상품 3개·종료 뱃지), 빈 상태 /
 *   상세 머리 줄 조회수·배너 기기별 주소·종료 안내·구역 4종이 응답 순서대로·이동 줄 자리·「더보기」 이어 붙이기·탭 이동·
 *   스타일 파일 부품·구역 0개 문구.
 *
 * 목록·조각의 식은 굽힌 짝 `.json` 을 실제 바인딩 엔진으로 평가하고, 상세의 구역 칸은 조각을 펼쳐 실제 렌더러로 그린다
 * (조건식을 시험에 베끼지 않는다 — 레이아웃이 바뀌면 이 시험이 본다).
 *
 * @scenario-manifest templates/_bundled/sirsoft-basic/tests/scenarios/shop-exhibition.yaml
 *
 * @vitest-environment jsdom
 */

import React from 'react';
import fs from 'fs';
import path from 'path';
import { describe, it, expect, beforeEach, afterEach } from 'vitest';
import { fireEvent, render as rtlRender, waitFor } from '@testing-library/react';
import { dataBindingEngine } from '@core/template-engine/DataBindingEngine';
import { createLayoutTest } from '@/core/template-engine/__tests__/utils/layoutTestUtils';
import { ComponentRegistry } from '@/core/template-engine/ComponentRegistry';
import { HtmlContent } from '../../src/components/composite/HtmlContent';

type Node = Record<string, any>;

const layoutsDir = path.resolve(__dirname, '../../layouts');
const load = (relative: string): any => JSON.parse(fs.readFileSync(path.join(layoutsDir, relative), 'utf-8'));

const listPage = load('shop/exhibitions.json');
const card = load('partials/shop/exhibitions/_card.json');
const detailPage = load('shop/exhibition.json');
const productsSection = load('partials/shop/exhibitions/_section_products.json');
const imageSection = load('partials/shop/exhibitions/_section_image.json');
const contentSection = load('partials/shop/exhibitions/_section_content.json');
const couponsSection = load('partials/shop/exhibitions/_section_coupons.json');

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

const byId = (root: any, id: string): Node => collect(root, (n) => n?.id === id)[0];

const evaluate = (expression: string, context: Record<string, unknown>) =>
  dataBindingEngine.evaluateExpression(String(expression).replace(/^\{\{/, '').replace(/\}\}$/, ''), context as any);

const resolve = (template: string, context: Record<string, unknown>) =>
  dataBindingEngine.resolveBindings(String(template), context as any, { skipCache: true } as any);

/**
 * `{ partial: "x.json" }` 참조를 그 조각 노드로 펼친다(설치가 하는 인라인과 같은 결과).
 *
 * @param node 노드
 * @returns 펼친 노드
 */
function inlinePartials(node: any): any {
  if (Array.isArray(node)) return node.map(inlinePartials);
  if (!node || typeof node !== 'object') return node;
  if (typeof node.partial === 'string') {
    const { meta: _meta, comment: _comment, ...partial } = load(node.partial);
    return inlinePartials(partial);
  }
  const out: Node = {};
  for (const [key, value] of Object.entries(node)) out[key] = inlinePartials(value);
  return out;
}

const product = (id: number) => ({ id, name: `상품 ${id}`, name_localized: `상품 ${id}`, product_code: `P-${id}`, selling_price: 1000 * id, selling_price_formatted: `${1000 * id}원` });
const coupon = (id: number) => ({ id, coupon_id: id, localized_name: `쿠폰 ${id}`, discount_type: 'fixed', discount_value: 1000, min_order_amount: 0, valid_to: null, valid_period_formatted: '-', is_downloaded: false });

describe('기획전 목록 (shop/exhibitions)', () => {
  // @scenario case=exhibition_list
  // @effects exhibition_list_category_query
  it('분류 탭은 ?category=<id> 로 이동하고 「전체」는 쿼리를 비운다 — 목록 데이터소스가 category_id 로 보낸다', () => {
    const source = collect(listPage, (n) => n.id === 'exhibitions' && n.type === 'api')[0];
    expect(source.endpoint).toBe('/api/modules/sirsoft-ecommerce/exhibitions');
    expect(source.auth_mode).toBe('optional');
    expect(evaluate(source.params.category_id, { query: { category: '3' } })).toBe('3');
    expect(evaluate(source.params.category_id, { query: {} })).toBe('');
    expect(evaluate(source.params.page, { query: { page: '2' } })).toBe('2');

    const categories = collect(listPage, (n) => n.id === 'exhibitionCategories' && n.type === 'api')[0];
    expect(categories.endpoint).toBe('/api/modules/sirsoft-ecommerce/exhibition-categories');

    const all = byId(listPage, 'exhibition_category_all');
    const allNav = collect(all, (n) => n.handler === 'navigate')[0];
    expect(allNav.params.query).toEqual({});
    const tab = byId(listPage, 'exhibition_category_{{exhibitionCategory?.id}}');
    const tabNav = collect(tab, (n) => n.handler === 'navigate')[0];
    expect(tabNav.params.query).toEqual({ category: '{{exhibitionCategory?.id}}' });

    // 분류가 하나도 없으면 탭 줄이 없다 — 받기 전에도 그리지 않는다
    const tabs = byId(listPage, 'exhibition_category_tabs');
    expect(evaluate(tabs.if, { exhibitionCategories: { data: [{ id: 1 }] } })).toBe(true);
    expect(evaluate(tabs.if, { exhibitionCategories: { data: [] } })).toBe(false);
    expect(evaluate(tabs.if, { exhibitionCategories: undefined })).toBe(false);
  });

  // @scenario case=exhibition_list
  // @effects exhibition_card_subtitle_preview_ended
  it('카드 — 부제와 대표 상품 3개, 대표 상품이 없으면 그 줄을 숨기고, 종료 카드는 흐리게 회색 뱃지', () => {
    const ongoing = { card: { id: 1, slug: 'winter', title: '윈터', subtitle: '최대 30%', is_ended: false, status_label: '진행 중', preview_products: [1, 2, 3].map(product) } };
    const ended = { card: { id: 2, slug: 'autumn', title: '가을', subtitle: '', is_ended: true, status_label: '종료', preview_products: [] } };

    expect(evaluate(byId(card, 'exhibition_card_subtitle_{{card.id}}').if, ongoing)).toBe(true);
    expect(evaluate(byId(card, 'exhibition_card_subtitle_{{card.id}}').if, ended)).toBe(false);

    const preview = byId(card, 'exhibition_card_preview_{{card.id}}');
    expect(evaluate(preview.if, ongoing)).toBe(true);
    expect(evaluate(preview.if, ended)).toBe(false);
    const each = collect(preview, (n) => !!n.iteration)[0];
    expect((evaluate(each.iteration.source, ongoing) as unknown[]).length).toBe(3);

    const link = byId(card, 'exhibition_card_{{card.id}}');
    expect(resolve(link.props.className, ended)).toContain('opacity-60');
    expect(resolve(link.props.className, ongoing)).not.toContain('opacity-60');
    expect(link.props.mergeQuery).toBe(true);
    expect(resolve(link.props.href, { ...ongoing, _global: { shopBase: '/shop' } })).toBe('/shop/exhibition/winter');

    const badge = byId(card, 'exhibition_card_status_{{card.id}}');
    expect(resolve(badge.props.className, ended)).toContain('bg-gray-200');
    expect(resolve(badge.text, ended)).toBe('종료');
  });

  // @scenario case=exhibition_list
  // @effects exhibition_card_shows_sale_price
  it('대표 상품 가격 — 할인 후 가격을 보이고, 값이 없는 옛 응답이면 판매가를 보인다', () => {
    const price = collect(byId(card, 'exhibition_card_preview_{{card.id}}'), (n) => typeof n.text === 'string' && n.text.includes('sale_price_formatted'))[0];
    expect(resolve(price.text, { previewProduct: { ...product(1), sale_price_formatted: '800원' } })).toBe('800원');
    expect(resolve(price.text, { previewProduct: product(1) })).toBe('1000원');
  });

  // @scenario case=exhibition_list
  // @effects exhibition_list_empty_state
  it('빈 상태 문구는 받은 뒤 카드가 없을 때만 보인다', () => {
    const empty = byId(listPage, 'exhibition_list_empty');
    expect(evaluate(empty.if, { exhibitions: { data: { data: [], pagination: { last_page: 1 } } } })).toBe(true);
    expect(evaluate(empty.if, { exhibitions: undefined })).toBe(false);
    expect(evaluate(empty.if, { exhibitions: { data: { data: [{ id: 1 }] } } })).toBe(false);
    expect(JSON.stringify(empty)).toContain('$t:shop.exhibitions.empty');
  });
});

describe('기획전 상세 (shop/exhibition) — 식', () => {
  // @scenario case=exhibition_detail
  // @effects exhibition_header_and_banner
  it('머리 줄 조회수·배너 기기별 주소·종료 안내', () => {
    const data = { title: '윈터', subtitle: '부제', view_count: 42387, starts_on: '2026-12-01', ends_on: '2026-12-31', is_ended: false, banner_pc_url: '/pc.png', banner_mobile_url: '/m.png' };
    const ctx = { exhibition: { data } };
    const views = byId(detailPage, 'exhibition_view_count');
    expect(views.text).toContain('$t:shop.exhibitions.view_count|views=');
    expect(resolve(views.text.split('views=')[1], ctx)).toBe((42387).toLocaleString());

    const banner = byId(detailPage, 'exhibition_banner');
    expect(evaluate(banner.if, ctx)).toBe(true);
    expect(evaluate(banner.if, { exhibition: { data: { ...data, banner_pc_url: null, banner_mobile_url: null } } })).toBe(false);
    const image = byId(detailPage, 'exhibition_banner_image');
    expect(evaluate(image.props.src, ctx)).toBe('/pc.png');
    expect(evaluate(image.responsive['0-767'].props.src, ctx)).toBe('/m.png');
    // 모바일 배너가 없으면 PC 배너
    expect(evaluate(image.responsive['0-767'].props.src, { exhibition: { data: { ...data, banner_mobile_url: null } } })).toBe('/pc.png');

    const ended = byId(detailPage, 'exhibition_ended_notice');
    expect(evaluate(ended.if, ctx)).toBe(false);
    expect(evaluate(ended.if, { exhibition: { data: { ...data, is_ended: true } } })).toBe(true);
    expect(evaluate(ended.if, { exhibition: undefined })).toBe(false);
  });

  // @scenario case=exhibition_detail
  // @effects exhibition_detail_not_found
  it('상세는 주소의 slug·탭으로 받고, 보이지 않는 기획전(404)은 본문 자리를 오류 화면으로 바꾼다', () => {
    const source = collect(detailPage, (n) => n.id === 'exhibition' && n.type === 'api')[0];
    expect(source.endpoint).toBe('/api/modules/sirsoft-ecommerce/exhibitions/{{route.slug}}');
    expect(evaluate(source.params.tab, { query: { tab: '7' } })).toBe('7');
    expect(evaluate(source.params.tab, { query: {} })).toBe('');
    expect(evaluate(source.params.tab, { query: { tab: 'abc' } })).toBe('');
    const notFound = source.errorHandling['404'];
    expect(JSON.stringify(notFound)).toContain('showErrorPage');
  });

  // @scenario case=exhibition_detail
  // @effects exhibition_stylesheet_component
  it('스타일 파일 주소가 있을 때만 ScopedStylesheet 를 그린다', () => {
    const node = byId(detailPage, 'exhibition_stylesheet');
    expect(node.name).toBe('ScopedStylesheet');
    expect(evaluate(node.if, { exhibition: { data: { stylesheet_url: '/api/modules/sirsoft-ecommerce/exhibitions/w/style.css?v=3&locale=ko' } } })).toBe(true);
    expect(evaluate(node.if, { exhibition: { data: { stylesheet_url: null } } })).toBe(false);
    expect(node.props.href).toBe('{{exhibition?.data?.stylesheet_url}}');
  });

  // @scenario case=exhibition_detail
  // @effects exhibition_sections_by_type
  it('구역 종류별 조각 — 본문 감싸개의 scope_class, 이미지 링크 유무·새 창, 묶음 제목 유무, 쿠폰 카드 공용 조각', () => {
    const contentCtx = { section: { id: 1, type: 'content', html: '<p class="gx-hero">x</p>', scope_class: 'gxs-ab12cd' } };
    expect(evaluate(contentSection.if, contentCtx)).toBe(true);
    expect(resolve(contentSection.props.className, contentCtx)).toBe('gxs-ab12cd min-w-0');
    // 운영자 본문 — 회원 글 링크 규칙(ugcLinks)을 켜지 않는다
    expect(collect(contentSection, (n) => n.props && 'ugcLinks' in n.props)).toHaveLength(0);
    expect(collect(contentSection, (n) => n.type === 'extension_point' && n.name === 'html_content')).toHaveLength(1);

    const linked = { section: { id: 2, type: 'image', image_pc_url: '/pc.png', image_mobile_url: '/m.png', link_url: '/shop/products', link_new_window: true } };
    const plain = { section: { ...linked.section, link_url: null, link_new_window: false } };
    const anchor = byId(imageSection, 'exhibition_image_link_{{section.id}}');
    expect(evaluate(anchor.if, linked)).toBe(true);
    expect(evaluate(anchor.if, plain)).toBe(false);
    expect(evaluate(anchor.props.target, linked)).toBe('_blank');
    expect(evaluate(byId(imageSection, 'exhibition_image_{{section.id}}').if, plain)).toBe(true);
    expect(evaluate(byId(imageSection, 'exhibition_image_{{section.id}}').responsive['0-767'].props.src, plain)).toBe('/m.png');

    const titled = { section: { id: 3, type: 'products', title: 'BEST', products: [product(1)], has_more: false }, _local: {} };
    const untitled = { section: { ...titled.section, title: '' }, _local: {} };
    const title = byId(productsSection, 'exhibition_products_title_{{section.id}}');
    expect(evaluate(title.if, titled)).toBe(true);
    expect(evaluate(title.if, untitled)).toBe(false);

    expect(evaluate(couponsSection.if, { section: { type: 'coupons' } })).toBe(true);
    expect(JSON.stringify(couponsSection)).toContain('partials/shop/coupons/_card.json');
    const download = byId(couponsSection, 'exhibition_coupon_download_{{section.id}}_{{couponIdx}}');
    const text = JSON.stringify(download);
    expect(text).toContain('login_required_modal');
    expect(text).toContain('/api/modules/sirsoft-ecommerce/user/coupons/{{coupon.coupon_id}}/download');
    expect(text).not.toContain('refetchDataSource');

    // 구역마다 조각 하나만 참이다
    for (const ctx of [contentCtx, linked, titled, { section: { id: 4, type: 'coupons', coupons: [] } }]) {
      const truthy = [contentSection, imageSection, productsSection, couponsSection].filter((root) => evaluate(root.if, ctx) === true);
      expect(truthy).toHaveLength(1);
    }
  });

  // @scenario case=exhibition_detail
  // @effects exhibition_load_more
  it('「더보기」 — 남은 상품이 있을 때만, 지금 보이는 수를 offset 으로 20개씩, 받은 상품을 이어 붙이고 has_more 가 거짓이면 사라진다', () => {
    const more = collect(productsSection, (n) => n.if && String(n.if).includes('sectionMore'))[0];
    const section = { id: 7, type: 'products', title: 'BEST', products: [product(1), product(2)], has_more: true, products_count: 5 };
    expect(evaluate(more.if, { section, _local: {} })).toBe(true);
    expect(evaluate(more.if, { section: { ...section, has_more: false }, _local: {} })).toBe(false);
    expect(evaluate(more.if, { section, _local: { sectionMore: { 7: false } } })).toBe(false);

    const call = collect(productsSection, (n) => n.handler === 'apiCall')[0];
    expect(resolve(call.target, { section, route: { slug: 'winter' }, _local: {} })).toBe('/api/modules/sirsoft-ecommerce/exhibitions/winter/sections/7/products?offset=2&limit=20');
    expect(resolve(call.target, { section, route: { slug: 'winter' }, _local: { sectionExtra: { 7: [product(3)] } } })).toBe('/api/modules/sirsoft-ecommerce/exhibitions/winter/sections/7/products?offset=3&limit=20');

    const success = collect(call.onSuccess, (n) => n.handler === 'setState')[0];
    const after = {
      section,
      _local: { sectionExtra: { 7: [product(3)] }, sectionMore: {} },
      response: { data: { products: [product(4), product(5)], has_more: false, products_count: 5 } },
    };
    const extra = evaluate(success.params.sectionExtra, after) as Record<string, Array<{ id: number }>>;
    expect(extra['7'].map((p) => p.id)).toEqual([3, 4, 5]);
    const moreState = evaluate(success.params.sectionMore, after) as Record<string, boolean>;
    expect(moreState['7']).toBe(false);
    expect(evaluate(more.if, { section, _local: { sectionMore: moreState } })).toBe(false);

    // 격자는 처음 상품 뒤에 이어 받은 상품을 붙인다
    const grid = collect(productsSection, (n) => !!n.iteration)[0];
    const items = evaluate(grid.iteration.source, { section, _local: { sectionExtra: extra } }) as Array<{ id: number }>;
    expect(items.map((p) => p.id)).toEqual([1, 2, 3, 4, 5]);
  });

  // @scenario case=exhibition_detail
  // @effects exhibition_nav_placement
  it('이동 줄 자리 — 탭이 없으면 before_index 번째 공통 구역 앞, 탭이 있으면 공통 구역 뒤(탭 클릭은 ?tab= 로 같은 화면 이동)', () => {
    const common = byId(detailPage, 'exhibition_nav_common_{{sectionIdx}}');
    const noTabs = { exhibition: { data: { tabs: [], nav: { show: true, before_index: 2, items: [] } } } };
    expect(evaluate(common.if, { ...noTabs, sectionIdx: 2 })).toBe(true);
    expect(evaluate(common.if, { ...noTabs, sectionIdx: 0 })).toBe(false);
    expect(evaluate(common.if, { exhibition: { data: { tabs: [], nav: { show: false, before_index: null } } }, sectionIdx: 0 })).toBe(false);
    expect(evaluate(common.if, { exhibition: { data: { tabs: [{ id: 1 }], nav: { show: true, before_index: null } } }, sectionIdx: 0 })).toBe(false);

    const tabsNav = byId(detailPage, 'exhibition_nav_tabs');
    expect(evaluate(tabsNav.if, { exhibition: { data: { tabs: [{ id: 1, name: '남성' }] } } })).toBe(true);
    expect(evaluate(tabsNav.if, noTabs)).toBe(false);
    const nav = collect(tabsNav.actions, (n) => n.handler === 'navigate')[0];
    expect(tabsNav.actions[0].event).toBe('onTabChange');
    expect(nav.params.path).toBe('{{route.path}}');
    // 탭 전환은 병합하지 않는다 — 목록에서 이어 온 분류·쪽만 다시 싣는다
    expect(nav.params.mergeQuery).toBeUndefined();
    expect(nav.params.query).toEqual({ tab: '{{$args[0]}}', category: "{{query.category ?? ''}}", page: "{{query.page ?? ''}}" });
  });

  // @scenario case=exhibition_detail
  // @effects exhibition_preparing_state
  it('보일 구역이 하나도 없으면 「준비 중인 기획전입니다」 — 받기 전에는 보이지 않는다', () => {
    const preparing = byId(detailPage, 'exhibition_preparing');
    expect(evaluate(preparing.if, { exhibition: { data: { sections: [], tab_sections: [] } } })).toBe(true);
    expect(evaluate(preparing.if, { exhibition: { data: { sections: [{ id: 1 }], tab_sections: [] } } })).toBe(false);
    expect(evaluate(preparing.if, { exhibition: undefined })).toBe(false);
    expect(JSON.stringify(preparing)).toContain('$t:shop.exhibitions.preparing');
  });
});

// ============================================================
// 상세 구역 칸을 실제 렌더러로 그린다
// ============================================================

const PASS_PROPS = ['id', 'className', 'href', 'src', 'target', 'role', 'type', 'disabled', 'aria-label', 'onClick'];

/**
 * 태그 하나를 그리는 시험용 컴포넌트.
 *
 * @param tag HTML 태그
 * @returns 컴포넌트
 */
function element(tag: string): React.FC<any> {
  return (props: any) => {
    const dom: Record<string, unknown> = {};
    for (const key of PASS_PROPS) {
      if (props[key] !== undefined) dom[key] = props[key];
    }
    if (tag === 'img') return <img {...dom} alt={props.alt ?? ''} />;
    return React.createElement(tag, dom, props.children ?? props.text);
  };
}

const navStub: React.FC<any> = (props) => (
  <nav id={props.id} data-testid="nav-stub" data-tabs={(props.tabs ?? []).length} data-items={(props.items ?? []).map((i: any) => i.section_id).join(',')}>
    {(props.tabs ?? []).map((tab: any) => (
      <button key={tab.id} type="button" data-testid={`tab-${tab.id}`} onClick={() => props.onTabChange?.(tab.id)}>{tab.name}</button>
    ))}
  </nav>
);

/**
 * 상세 구역 칸이 쓰는 컴포넌트를 등록한다.
 *
 * @returns 레지스트리
 */
function setupRegistry(): ComponentRegistry {
  const registry = ComponentRegistry.getInstance();
  const basic = (tag: string, name: string) => ({ component: element(tag), metadata: { name, type: 'basic' } });
  (registry as any).registry = {
    Div: basic('div', 'Div'),
    Span: basic('span', 'Span'),
    P: basic('p', 'P'),
    H2: basic('h2', 'H2'),
    A: basic('a', 'A'),
    Img: basic('img', 'Img'),
    Button: basic('button', 'Button'),
    Icon: { component: (p: any) => <i data-icon={p.name} />, metadata: { name: 'Icon', type: 'basic' } },
    Fragment: { component: ({ children }: { children?: React.ReactNode }) => <>{children}</>, metadata: { name: 'Fragment', type: 'basic' } },
    HtmlContent: { component: (p: any) => <div data-testid="html" data-html={p.content} />, metadata: { name: 'HtmlContent', type: 'composite' } },
    ProductCard: { component: (p: any) => <div data-testid="product-card" data-id={p.product?.id} />, metadata: { name: 'ProductCard', type: 'composite' } },
    ExhibitionNav: { component: navStub, metadata: { name: 'ExhibitionNav', type: 'composite' } },
  };
  return registry;
}

const sectionsBox = inlinePartials(byId(detailPage, 'exhibition_sections'));

/**
 * 상세 구역 칸만 그린다.
 *
 * @param data 상세 응답 `data`
 * @returns 레이아웃 시험 하네스
 */
async function renderSections(data: Record<string, unknown>) {
  const t = createLayoutTest({
    version: '1.0.0',
    layout_name: 'shop/exhibition',
    data_sources: [{ id: 'exhibition', type: 'api', endpoint: '/api/modules/sirsoft-ecommerce/exhibitions/winter', method: 'GET', auto_fetch: true }],
    components: [sectionsBox],
  } as any, {
    componentRegistry: setupRegistry(),
    routeParams: { slug: 'winter' },
    routePath: '/shop/exhibition/winter',
    initialState: { _local: { downloadedIds: [], sectionExtra: {}, sectionMore: {} }, _global: { shopBase: '/shop' } },
  });
  t.mockApi('exhibition', { response: { data } });
  await t.render();
  return t;
}

describe('기획전 상세 (shop/exhibition) — 구역 칸 렌더', () => {
  let t: Awaited<ReturnType<typeof renderSections>> | null = null;

  afterEach(() => {
    t?.cleanup();
    t = null;
  });

  // @scenario case=exhibition_detail
  // @effects exhibition_sections_in_order
  it('공통 구역이 응답 순서대로 그려지고 이동 줄은 before_index 번째 구역 바로 앞에 놓인다', async () => {
    t = await renderSections({
      tabs: [],
      active_tab_id: null,
      sections: [
        { id: 11, type: 'content', html: '<p class="gx-hero">본문</p>', scope_class: 'gxs-ab12cd' },
        { id: 12, type: 'coupons', coupons: [coupon(1)] },
        { id: 13, type: 'products', title: 'BEST', initial_count: 2, products_count: 4, has_more: true, products: [product(1), product(2)], discount_rate: 15 },
        { id: 14, type: 'image', image_pc_url: '/pc.png', image_mobile_url: '/m.png', link_url: '/shop/products', link_new_window: false },
        { id: 15, type: 'products', title: '', initial_count: 10, products_count: 1, has_more: false, products: [product(3)] },
      ],
      tab_sections: [],
      nav: { show: true, before_index: 2, items: [{ section_id: 13, title: 'BEST' }] },
    });

    const ids = Array.from(document.querySelectorAll('[id^="exhibition_section_"], [data-testid="nav-stub"]')).map((el) => el.getAttribute('data-testid') ?? el.id);
    expect(ids).toEqual(['exhibition_section_11_content', 'exhibition_section_12_coupons', 'nav-stub', 'exhibition_section_13', 'exhibition_section_14_image', 'exhibition_section_15']);

    // 본문 감싸개에 구역 열쇠 클래스
    expect(document.getElementById('exhibition_section_11_content')?.className).toContain('gxs-ab12cd');
    // 쿠폰 카드와 받기 단추
    expect(document.getElementById('exhibition_coupon_download_12_0')).not.toBeNull();
    // 제목 있는 묶음만 제목 줄
    expect(document.getElementById('exhibition_products_title_13')?.textContent).toBe('BEST');
    expect(document.getElementById('exhibition_products_title_15')).toBeNull();
    // 그 묶음 할인 안내(V17) — 할인율이 있는 묶음만
    expect(document.getElementById('exhibition_products_discount_13')?.textContent).toBe('shop.exhibitions.section_discount');
    expect(JSON.stringify(productsSection)).toContain('$t:shop.exhibitions.section_discount|rate={{section.discount_rate}}');
    expect(document.getElementById('exhibition_products_discount_15')).toBeNull();
    // 이미지 구역 링크
    expect(document.getElementById('exhibition_image_link_14')?.getAttribute('href')).toBe('/shop/products');
    // 「더보기」는 남은 상품이 있는 묶음에만
    expect(document.getElementById('exhibition_more_13')).not.toBeNull();
    expect(document.getElementById('exhibition_more_15')).toBeNull();
    // 탭이 없으면 탭 구역 칸은 없다
    expect(document.getElementById('exhibition_tab_sections')).toBeNull();
  });

  // @scenario case=exhibition_detail
  // @effects exhibition_load_more
  it('「더보기」를 누르면 offset=보이는 수 로 받아 이어 붙이고 has_more 가 거짓이면 단추가 사라진다', async () => {
    t = await renderSections({
      tabs: [],
      sections: [{ id: 13, type: 'products', title: 'BEST', initial_count: 2, products_count: 4, has_more: true, products: [product(1), product(2)] }],
      tab_sections: [],
      nav: { show: false, before_index: null, items: [] },
    });
    t.mockApi('products', { response: { products: [product(3), product(4)], has_more: false, products_count: 4 } });

    fireEvent.click(document.getElementById('exhibition_more_13')!);

    await waitFor(() => {
      const cards = Array.from(document.querySelectorAll('[data-testid="product-card"]')).map((el) => el.getAttribute('data-id'));
      expect(cards).toEqual(['1', '2', '3', '4']);
    });
    const calls = (globalThis.fetch as any).mock.calls.map(([url]: [string]) => String(url));
    expect(calls.some((url: string) => url.includes('/exhibitions/winter/sections/13/products?offset=2&limit=20'))).toBe(true);
    await waitFor(() => expect(document.getElementById('exhibition_more_13')).toBeNull());
  });

  // @scenario case=exhibition_detail
  // @effects exhibition_tab_switch
  it('탭이 있으면 공통 구역 뒤에 이동 줄과 고른 탭의 구역을 그리고, 탭을 누르면 ?tab=<id> 로 같은 화면을 이동한다', async () => {
    t = await renderSections({
      tabs: [{ id: 5, name: '남성' }, { id: 6, name: '여성' }],
      active_tab_id: 5,
      sections: [{ id: 21, type: 'content', html: '<p>공통</p>', scope_class: 'gxs-common' }],
      tab_sections: [{ id: 31, type: 'products', title: 'BEST', products_count: 1, has_more: false, products: [product(9)] }],
      nav: { show: true, before_index: null, items: [{ section_id: 31, title: 'BEST' }] },
    });

    const ids = Array.from(document.querySelectorAll('[id^="exhibition_section_"], [data-testid="nav-stub"]')).map((el) => el.getAttribute('data-testid') ?? el.id);
    expect(ids).toEqual(['exhibition_section_21_content', 'nav-stub', 'exhibition_section_31']);
    expect(document.querySelector('[data-testid="nav-stub"]')?.getAttribute('data-tabs')).toBe('2');

    fireEvent.click(document.querySelector('[data-testid="tab-6"]')!);
    await waitFor(() => expect(t!.mockNavigate).toHaveBeenCalled());
    expect(String(t!.mockNavigate.mock.calls.at(-1)?.[0])).toContain('tab=6');
  });

  // @scenario case=exhibition_detail
  // @effects exhibition_preparing_state
  it('보일 구역이 없으면 준비 중 문구만 보인다', async () => {
    t = await renderSections({ tabs: [], sections: [], tab_sections: [], nav: { show: false, before_index: null, items: [] } });
    expect(document.getElementById('exhibition_preparing')).not.toBeNull();
    expect(document.querySelector('[id^="exhibition_section_"]')).toBeNull();
  });
});

describe('본문 구역의 운영자 class', () => {
  beforeEach(() => {
    (window as any).G7Core = { t: (key: string) => key };
  });

  // @scenario case=exhibition_detail
  // @effects exhibition_content_keeps_operator_class
  it('HtmlContent 정화가 운영자 class(gx-…)를 지우지 않는다 — 스타일 파일 선택자가 닿는다', () => {
    const { container } = rtlRender(<HtmlContent content={'<div class="gx-hero"><p class="gx-lead">글</p></div><script>alert(1)</script>'} />);
    expect(container.querySelector('.gx-hero')).not.toBeNull();
    expect(container.querySelector('.gx-lead')?.textContent).toBe('글');
    expect(container.querySelector('script')).toBeNull();
  });
});

