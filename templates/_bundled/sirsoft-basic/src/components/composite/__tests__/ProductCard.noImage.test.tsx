// e2e:allow 이미지 주소가 없을 때 그리는 요소만 잠근다 — 실제 화면은 출시 브라우저 실측에서 확인한다.
/**
 * ProductCard — 이미지가 없는 상품은 자리 그림을 보인다
 *
 * 회귀 배경: 카드만 주소 유무를 가리지 않고 `<img>` 를 그려, 이미지를 올리지 않은 상품이 목록에서 깨진 이미지와
 * 대체 글자로 보였다. 상세·장바구니·주문서·주문 내역은 모두 자리 그림을 보인다.
 */
import { render } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import ProductCard from '../ProductCard';

const product = { id: 7, name_localized: '이미지 없는 상품', selling_price: 3000, selling_price_formatted: '3,000원' };

beforeEach(() => {
  (window as any).G7Core = { t: (key: string) => key };
});

describe('ProductCard 이미지 없음', () => {
  // @scenario section=no_image
  // @effects missing_image_shows_placeholder
  it.each([[null], [''], [undefined]])('주소가 %s 이면 img 대신 자리 그림을 그린다', (thumbnail_url) => {
    const { container } = render(<ProductCard product={{ ...product, thumbnail_url } as any} />);

    expect(container.querySelector('img')).toBeNull();
    expect(container.querySelector('.fa-image')).not.toBeNull();
  });

  // @scenario section=basic
  // @effects product_card_renders_core_info
  it('주소가 있으면 그 이미지를 그리고 자리 그림은 없다', () => {
    const { container } = render(<ProductCard product={{ ...product, thumbnail_url: '/img/a.jpg' } as any} />);

    expect(container.querySelector('img')?.getAttribute('alt')).toBe('이미지 없는 상품');
    expect(container.querySelector('.fa-image')).toBeNull();
  });
});
