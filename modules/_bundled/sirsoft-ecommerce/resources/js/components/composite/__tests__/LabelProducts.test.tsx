/**
 * 라벨 상품 진열 위젯 — 모듈 기본 판본
 *
 * @scenario-manifest tests/scenarios/label-products-widget.yaml
 *
 * @vitest-environment jsdom
 */
import React from 'react';
import { afterEach, describe, expect, it } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import { LabelProducts, badgeColors, type LabelProductsProps } from '../LabelProducts';

const LABEL = { slug: 'new', name: '신상품', color: '#1447E6', url: '/shop/label/new' };
const PRODUCTS = [
    { id: 1, product_code: 'P1', name: '코트', selling_price_formatted: '139,000원', thumbnail_url: '/a.png', labels: [{ name: '신상품', color: '#FFEE58' }] },
    { id: 2, product_code: 'P2', name: { ko: '부츠' }, name_localized: '부츠', selling_price_formatted: '89,000원', list_price_formatted: '120,000원', discount_rate: 26, labels: [] },
];
const TEXTS = { more: '더보기', prev: '이전', next: '다음', placeholder: '라벨을 지정하세요' };
const draw = (props: Partial<LabelProductsProps> = {}) =>
    render(<LabelProducts label={LABEL} products={PRODUCTS} labels={TEXTS} emptyText="없음" showTitle showMore {...props} />);

afterEach(cleanup);

describe('LabelProducts(모듈 기본 판본)', () => {
    // @scenario case=views
    // @effects widget_draws_three_views
    it.each(['grid', 'rail', 'list'] as const)('%s 형태로 상품·상세 주소·가격을 그린다', (view) => {
        draw({ view });
        expect(screen.getAllByTestId('lb-item')).toHaveLength(2);
        expect(screen.getByText('코트').closest('a')?.getAttribute('href')).toBe('/shop/products/P1');
        expect(screen.getByText('부츠')).toBeTruthy();
        expect(screen.getByText('120,000원').className).toContain('line-through');
        expect(screen.getByTestId('lb-list').className).toContain(view === 'grid' ? 'ecommerce:grid' : view === 'rail' ? 'overflow-x-auto' : 'divide-y');
    });

    // @scenario case=views
    // @effects widget_draws_three_views
    it('쇼핑몰 주소가 루트여도 상세 주소가 겹치지 않고, 뱃지 글자색은 바탕과 대비가 큰 쪽이다', () => {
        draw({ shopBase: '/' });
        expect(screen.getByText('코트').closest('a')?.getAttribute('href')).toBe('/products/P1');
        expect(badgeColors('#FFEE58').color).toBe('#000000');
        expect(badgeColors('#1447E6').color).toBe('#ffffff');
        expect(badgeColors('red').backgroundColor).toBe('#6B7280');
    });

    // @scenario case=head
    // @effects widget_head_toggles
    it.each([[true, true], [true, false], [false, true], [false, false]])('제목 %s · 더보기 %s', (showTitle, showMore) => {
        draw({ showTitle, showMore });
        expect(screen.queryByRole('heading') !== null).toBe(showTitle);
        expect(screen.queryByText('더보기') !== null).toBe(showMore);
        expect(screen.queryByTestId('lb-head') !== null).toBe(showTitle || showMore);
        if (showMore) expect(screen.getByText('더보기').getAttribute('href')).toBe('/shop/label/new');
    });

    // 편집기 토글은 끌 때 값을 false 로 적지 않고 속성을 지운다
    // @scenario case=head
    // @effects widget_head_off_when_unset
    it('제목·더보기 속성이 없으면 머리 줄을 그리지 않는다', () => {
        draw({ showTitle: undefined, showMore: undefined });
        expect(screen.queryByTestId('lb-head')).toBeNull();
    });

    // @scenario case=no_label
    // @effects widget_renders_nothing_without_label
    it('라벨이 없으면 방문자에게 아무것도 그리지 않고, 편집기에서는 안내 상자를 그린다', () => {
        const { container } = draw({ label: null, products: [] });
        expect(container.innerHTML).toBe('');
        cleanup();
        draw({ label: null, products: [], editorAttrs: { 'data-editor-path': '0' } });
        expect(screen.getByTestId('lb-placeholder').textContent).toBe('라벨을 지정하세요');
        expect(screen.getByTestId('lb-root').getAttribute('data-editor-path')).toBe('0');
    });

    // @scenario case=empty
    // @effects widget_empty_and_loading_differ
    it('상품 0개는 머리 줄과 빈 문구, 받는 중에는 빈 문구가 없다', () => {
        draw({ products: [] });
        expect(screen.getByRole('heading').textContent).toBe('신상품');
        expect(screen.getByTestId('lb-empty').textContent).toBe('없음');
        cleanup();
        draw({ products: [], loading: true });
        expect(screen.queryByTestId('lb-empty')).toBeNull();
        cleanup();
        draw({ label: null, products: [], loading: true });
        expect(screen.getByTestId('lb-root').getAttribute('aria-busy')).toBe('true');
        expect(screen.queryByText('없음')).toBeNull();
    });

    // @scenario case=editor
    // @effects widget_root_takes_editor_props
    it('id·폭·클래스·편집기 속성이 루트에 실린다', () => {
        draw({ id: 'w1', className: 'mt-4', style: { width: '50%' }, editorAttrs: { 'data-editor-path': '1.2' } });
        const root = screen.getByTestId('lb-root');
        expect([root.id, root.className, root.style.width, root.getAttribute('data-editor-path')]).toEqual(['w1', 'mt-4', '50%', '1.2']);
    });
});

describe('판매가 할인', () => {
    // @scenario case=sale_price
    // @effects widget_shows_sale_price
    it('할인 중이면 할인 후 가격과 판매가 취소선, 아니면 판매가만 보인다', () => {
        const base = { selling_price: 10000, selling_price_formatted: '10,000원', labels: [] };
        draw({ products: [{ ...base, id: 1, name: '세일', sale_price: 8000, sale_price_formatted: '8,000원' }, { ...base, id: 2, name: '일반', selling_price: 7000, selling_price_formatted: '7,000원', sale_price: 7000, sale_price_formatted: '7,000원' }] as never });
        expect(screen.getByText('8,000원').className).not.toContain('line-through');
        expect(screen.getByText('10,000원').className).toContain('line-through');
        expect(screen.getAllByText('7,000원')).toHaveLength(1);
    });
});
