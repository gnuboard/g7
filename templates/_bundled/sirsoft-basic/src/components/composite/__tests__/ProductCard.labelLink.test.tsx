/**
 * @file ProductCard.labelLink.test.tsx
 * @description 상품 카드의 라벨 뱃지 — 라벨 상품 목록으로 가는 별도 링크이고, 카드 링크 안에 들지 않는다
 *
 * @scenario-manifest templates/_bundled/sirsoft-basic/tests/scenarios/shop-label-links.yaml
 *
 * @vitest-environment jsdom
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import ProductCard from '../ProductCard';

const dispatch = vi.fn();
const PRODUCT = {
  id: 7,
  product_code: 'P7',
  name: '코트',
  thumbnail_url: '/a.png',
  selling_price: 1000,
  selling_price_formatted: '1,000원',
  labels: [
    { name: '신상', color: '#FFEE58', slug: 'new' },
    { name: '특가', color: '#1447E6', slug: 'sale' },
  ],
};
const badge = (name: string) => screen.getByText(name);
const draw = (props: Record<string, unknown> = {}, product: Record<string, unknown> = {}) =>
  render(<ProductCard product={{ ...PRODUCT, ...product } as never} {...props} />);

beforeEach(() => {
  (window as any).G7Core = { dispatch, t: (key: string, p?: any) => (key === 'shop.product_card.label_link' ? `${p.name} 상품 보기` : key) };
});
afterEach(() => {
  cleanup();
  dispatch.mockClear();
  delete (window as any).G7Core;
});

describe('ProductCard 라벨 뱃지 링크', () => {
  // @scenario case=card_badge
  // @effects badge_is_sibling_link
  it.each([['링크 카드', {}], ['단추 카드', { onClick: vi.fn() }]])('%s — 뱃지는 카드 본체의 자손이 아니고 링크 안에 링크가 없다', (_n, props) => {
    const { container } = draw(props);
    expect(badge('신상').closest('a')?.getAttribute('href')).toBe('/shop/products?label=new');
    expect(container.querySelectorAll('a a, button a, a button')).toHaveLength(0);
    // 초점 순서 — 카드 본체 다음이 뱃지들
    const order = [...container.querySelectorAll('a, button')].map((el) => el.getAttribute('href') ?? 'button');
    expect(order.slice(-2)).toEqual(['/shop/products?label=new', '/shop/products?label=sale']);
  });

  // @scenario case=card_badge
  // @effects badge_is_sibling_link
  it.each([['/', '/products?label=new'], ['/store', '/store/products?label=new']])('쇼핑몰 주소가 %s 이면 %s', (shopBase, href) => {
    draw({ shopBase });
    expect(badge('신상').closest('a')?.getAttribute('href')).toBe(href);
  });

  // @scenario case=card_badge
  // @effects badge_click_goes_to_label
  it('뱃지를 누르면 전체 상품 목록을 그 라벨로 거른 화면으로만 가고, 목록 조건을 이어받지 않는다. 카드 본체는 지금처럼 상세로 간다', () => {
    draw({ preserveListQuery: true });
    fireEvent.click(badge('신상'));
    expect(dispatch.mock.calls).toEqual([[{ handler: 'navigate', params: { path: '/shop/products?label=new' } }]]);
    dispatch.mockClear();
    fireEvent.click(screen.getByText('코트'));
    expect(dispatch.mock.calls[0][0].params).toMatchObject({ path: '/shop/products/P7', mergeQuery: true });
  });

  // @scenario case=card_badge
  // @effects badge_click_goes_to_label
  it('단추 카드에서 뱃지를 눌러도 카드의 onClick 이 불리지 않는다', () => {
    const onClick = vi.fn();
    draw({ onClick });
    fireEvent.click(badge('특가'));
    expect(onClick).not.toHaveBeenCalled();
    fireEvent.click(screen.getByText('코트'));
    expect(onClick).toHaveBeenCalledWith(7);
  });

  // @scenario case=card_badge
  // @effects badge_name_and_hit_area
  it('읽어 주는 이름이 있고, 겹침 층은 누름을 받지 않으며 뱃지만 받는다. 색은 그대로다', () => {
    const { container } = draw({}, { sales_status: 'sold_out', sales_status_label: '품절' });
    const link = screen.getByRole('link', { name: '신상 상품 보기' });
    expect(link.className).toContain('pointer-events-auto');
    expect(link.className).toContain('focus-visible:ring-2');
    const layer = container.querySelector('[data-card-labels]')!;
    expect(layer.className).toContain('pointer-events-none');
    expect(layer.className).toContain('aspect-square');
    expect(badge('신상').style.backgroundColor).toBe('rgb(255, 238, 88)');
    expect(badge('신상').style.color).toBe('rgb(0, 0, 0)');
  });

  // @scenario case=card_badge_without_slug
  // @effects badge_without_slug_is_text
  it('주소 이름이 없는 라벨은 누를 수 없는 글자이고, 라벨이 없으면 층도 없다', () => {
    draw({}, { labels: [{ name: '옛라벨', color: '#1447E6' }] });
    expect(badge('옛라벨').closest('a')).toBeNull();
    cleanup();
    expect(draw({}, { labels: [] }).container.querySelector('[data-card-labels]')).toBeNull();
  });
});
