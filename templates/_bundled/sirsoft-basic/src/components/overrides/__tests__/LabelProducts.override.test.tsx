/**
 * 라벨 상품 진열 위젯 — sirsoft-basic 오버라이드 판본
 *
 * 등재 세 자리(대체 선언·번들 내보내기·지연 임포트 맵), 모듈 판본과 같은 속성 계약, 세 형태의 모양을 잠근다.
 * 지연 임포트 맵이 빠지면 편집기 캔버스에서만 사라지고 오류가 남지 않는다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/label-products-widget.yaml
 *
 * @vitest-environment jsdom
 */
import fs from 'node:fs';
import path from 'node:path';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { LabelProducts, type LabelProductsProps } from '../sirsoft-ecommerce/LabelProducts';

const TEMPLATE = path.resolve(__dirname, '../../../..');
const MODULE = path.resolve(TEMPLATE, '../../../modules/_bundled/sirsoft-ecommerce');
const read = (root: string, file: string): string => fs.readFileSync(path.join(root, file), 'utf-8');
const LABEL = { slug: 'new', name: '신상품', color: '#1447E6', url: '/shop/label/new' };
const product = (id: number, extra = {}) => ({
  id,
  product_code: `P${id}`,
  name: `상품${id}`,
  thumbnail_url: '/a.png',
  selling_price: 1000,
  selling_price_formatted: '1,000원',
  labels: [{ name: '신상품', color: '#1447E6', slug: 'new' }],
  ...extra,
});
const TEXTS = { more: '더보기', prev: '이전 상품', next: '다음 상품', placeholder: '라벨을 지정하세요' };
let width = 1280;
const dispatch = vi.fn();
const draw = (props: Partial<LabelProductsProps> = {}) => {
  (window as any).G7Core = { useResponsive: () => ({ width }), dispatch };

  return render(<LabelProducts label={LABEL} products={[product(1), product(2)] as never} labels={TEXTS} emptyText="없음" showTitle showMore {...props} />);
};

afterEach(() => {
  cleanup();
  dispatch.mockClear();
  width = 1280;
  delete (window as any).G7Core;
});

describe('등재와 계약', () => {
  // @scenario case=override_wiring
  // @effects override_registered_everywhere
  it('대체 선언·번들 내보내기·지연 임포트 맵에 모두 있다', () => {
    const declared = JSON.parse(read(TEMPLATE, 'components.json')).overrides.find((o: any) => o.name === 'LabelProducts');
    expect(declared).toMatchObject({ target: 'sirsoft-ecommerce', type: 'composite' });
    expect(fs.existsSync(path.resolve(TEMPLATE, '../../..', declared.path))).toBe(true);
    expect(read(TEMPLATE, 'src/index.ts')).toContain("export { LabelProducts } from './components/overrides/sirsoft-ecommerce/LabelProducts'");
    expect(read(TEMPLATE, 'src/components/composite/index.ts')).toContain("'sirsoft-ecommerce.LabelProducts': () => import('../overrides/sirsoft-ecommerce/LabelProducts')");
  });

  // @scenario case=override_wiring
  // @effects override_keeps_prop_contract
  it('속성 이름이 모듈 판본과 같다', () => {
    const names = (source: string) => {
      const body = source.slice(source.indexOf('export interface LabelProductsProps'));

      return [...body.slice(0, body.indexOf('\n}')).matchAll(/\n {2}(\w+)\?:/g)].map((m) => m[1]);
    };
    const own = names(read(TEMPLATE, 'src/components/overrides/sirsoft-ecommerce/LabelProducts.tsx'));
    expect(own.length).toBeGreaterThan(10);
    expect(own).toEqual(names(read(MODULE, 'resources/js/components/composite/LabelProducts.tsx')));
  });

  // @scenario case=override_wiring
  // @effects override_controls_connected
  it('역량이 부르는 컨트롤이 정의돼 있고 부품 속성으로 이어진다', () => {
    const controls = JSON.parse(read(TEMPLATE, 'editor-spec/controls.json'));
    const ids = JSON.parse(read(MODULE, 'editor-spec.json')).componentCapabilities['sirsoft-ecommerce.LabelProducts'].propControls;
    expect(ids.map((id: string) => [id, controls[id].widget, controls[id].apply.propKey])).toEqual([
      ['lbView', 'select', 'view'],
      ['lbShowTitle', 'toggle', 'showTitle'],
      ['lbShowMore', 'toggle', 'showMore'],
    ]);
    expect(controls.lbView.options.map((o: any) => o.value)).toEqual(['grid', 'rail', 'list']);
  });
});

describe('세 형태', () => {
  // @scenario case=override_views
  // @effects override_grid_columns
  it.each([[390, 'grid-cols-2'], [768, 'grid-cols-3'], [1280, 'grid-cols-4']])('격자 — 폭 %i 는 %s', (w, columns) => {
    width = w;
    draw();
    expect(screen.getByTestId('lb-grid').className).toContain(columns);
    expect(screen.getByText('상품1').closest('a')?.getAttribute('href')).toBe('/shop/products/P1');
  });

  // @scenario case=override_views
  // @effects override_rail
  it('가로 줄 — ProductRail 의 머리 줄에 제목·이전·다음·더보기가 있다', () => {
    const { container } = draw({ view: 'rail' });
    expect(container.querySelector('[data-product-rail-track]')?.children).toHaveLength(2);
    expect(screen.getByRole('heading', { name: '신상품' })).toBeTruthy();
    expect(screen.getByRole('button', { name: '이전 상품' })).toBeTruthy();
    expect(screen.getByRole('link', { name: '신상품 더보기' }).getAttribute('href')).toBe('/shop/label/new');
    cleanup();
    draw({ view: 'rail', showTitle: false, showMore: false });
    expect(screen.queryByRole('heading', { level: 2 })).toBeNull();
    expect(screen.queryByTestId('more-link')).toBeNull();
  });

  // 편집기 토글은 끌 때 값을 false 로 적지 않고 속성을 지운다
  // @scenario case=override_views
  // @effects override_head_off_when_unset
  it.each(['grid', 'rail', 'list'] as const)('%s — 제목·더보기 속성이 없으면 둘 다 그리지 않는다', (view) => {
    draw({ view, showTitle: undefined, showMore: undefined });
    expect(screen.queryByRole('heading', { level: 2 })).toBeNull();
    expect(screen.queryByTestId('more-link')).toBeNull();
  });

  // @scenario case=override_views
  // @effects override_list_rows
  it('목록 — 폭이 넓어도 1열이고 줄 전체가 상세 링크, 할인이면 정가에 취소선', () => {
    draw({ view: 'list', products: [product(1, { discount_rate: 20, list_price_formatted: '1,250원' }), product(2)] as never });
    const rows = screen.getAllByTestId('lb-row');
    expect(rows.map((r) => r.getAttribute('href'))).toEqual(['/shop/products/P1', '/shop/products/P2']);
    expect(screen.getByTestId('lb-list').className).not.toContain('grid');
    expect(screen.getByText('1,250원').className).toContain('line-through');
    expect(rows[0].querySelectorAll('a')).toHaveLength(0);
    fireEvent.click(rows[1]);
    expect(dispatch).toHaveBeenCalledWith({ handler: 'navigate', params: { path: '/shop/products/P2' } });
  });

  // @scenario case=override_states
  // @effects override_states
  it.each(['grid', 'rail', 'list'] as const)('%s — 상품 0개는 머리 줄과 빈 문구, 받는 중엔 빈 문구 없음, 라벨 없음은 렌더 없음', (view) => {
    draw({ view, products: [] });
    expect(screen.getByRole('heading', { name: '신상품' })).toBeTruthy();
    expect(screen.getByTestId('lb-empty').textContent).toBe('없음');
    cleanup();
    draw({ view, products: [], loading: true });
    expect(screen.queryByTestId('lb-empty')).toBeNull();
    cleanup();
    expect(draw({ view, label: null, products: [] }).container.innerHTML).toBe('');
    cleanup();
    draw({ view, label: null, products: [], style: { width: '50%' }, editorAttrs: { 'data-editor-path': '0' } as never });
    expect(screen.getByTestId('lb-placeholder').textContent).toBe('라벨을 지정하세요');
    expect(screen.getByTestId('lb-root').style.width).toBe('50%');
  });
});

describe('이미지가 없는 상품', () => {
  // 주소 없이 img 를 그리면 깨진 이미지로 보인다 — 상품 카드·장바구니와 같은 자리 그림을 쓴다
  // @scenario case=override_no_image
  // @effects override_list_row_shows_placeholder_without_image
  it('목록 줄도 자리 그림을 보인다', () => {
    draw({ view: 'list', products: [product(1, { thumbnail_url: null }), product(2)] as never });
    const [none, has] = screen.getAllByTestId('lb-row');
    expect(none.querySelector('img')).toBeNull();
    expect(none.querySelector('.fa-image')).not.toBeNull();
    expect(has.querySelector('img')).not.toBeNull();
  });
});

describe('판매가 할인', () => {
  // @scenario case=sale_price
  // @effects widget_shows_sale_price
  it('목록 줄도 할인 후 가격을 보이고 취소선은 상품 카드와 같은 기준이다', () => {
    const sale = { sale_price: 800, sale_price_formatted: '800원' };
    draw({ view: 'list', products: [product(1, sale), product(2, { ...sale, list_price: 1250, discount_rate: 20, list_price_formatted: '1,250원' })] as never });
    expect(screen.getAllByText('800원')).toHaveLength(2);
    expect(screen.getByText('1,000원').className).toContain('line-through');
    expect(screen.getByText('1,250원').className).toContain('line-through');
  });
});
