/**
 * VisitorCounter 컴포넌트 테스트
 *
 * @description 홈 방문자 카운터가 네 숫자를 천 단위로 그리고, 라벨을 레이아웃에서 받아 쓰며,
 *   숫자가 아닌 값에 NaN 을 띄우지 않는지 잠근다. 데이터를 스스로 받지 않는 순수 표시 컴포넌트다.
 *
 *   값이 null·undefined 인 칸은 그리지 않는다 — 운영자가 끈 항목(요약·현재 접속자)을 0 으로 그리지 않는다.
 *
 * 효과 요약(마커 아님, 평문): counter_renders_four_numbers, counter_uses_layout_labels, counter_never_shows_nan,
 *   counter_renders_online_cell, counter_hides_missing_cells
 */

import { render } from '@testing-library/react';
import { describe, it, expect } from 'vitest';
import { VisitorCounter } from '../VisitorCounter';

describe('VisitorCounter', () => {
  // @scenario screen=component, state=normal, viewport=1440, locale=ko
  // @effects counter_renders_four_numbers
  it('오늘·어제·최대·전체 네 숫자를 천 단위 구분으로 그린다', () => {
    const { container } = render(<VisitorCounter today={1284} yesterday={1146} max={3910} total={214551} />);

    const values = Array.from(container.querySelectorAll('[data-visitor-counter-value]')).map((el) => el.textContent);
    expect(values).toEqual(['1,284', '1,146', '3,910', '214,551']);
    expect(container.querySelectorAll('[data-visitor-counter-item]')).toHaveLength(4);
  });

  // @scenario screen=component, state=normal, viewport=1440, locale=en
  // @effects counter_uses_layout_labels
  it('라벨은 레이아웃이 넘긴 값을 쓰고 없으면 영문 기본값이다', () => {
    const { container, rerender } = render(
      <VisitorCounter today={1} total={9} labels={{ today: '오늘', yesterday: '어제', max: '최대', total: '전체' }} />,
    );
    expect(container.textContent).toContain('오늘');
    expect(container.textContent).toContain('전체');

    rerender(<VisitorCounter today={1} total={9} />);
    expect(container.textContent).toContain('Today');
    expect(container.textContent).toContain('Total');
  });

  // @scenario screen=component, state=empty, viewport=1440, locale=ko
  // @effects counter_never_shows_nan
  it('문자열 숫자는 숫자로, 숫자가 아닌 값은 0 으로 그린다 (NaN 금지)', () => {
    const { container } = render(<VisitorCounter today="42" yesterday={'abc' as unknown as number} max={-3} total={0} />);

    const values = Array.from(container.querySelectorAll('[data-visitor-counter-value]')).map((el) => el.textContent);
    expect(values).toEqual(['42', '0', '0', '0']);
    expect(container.textContent).not.toContain('NaN');
  });

  // @scenario screen=component, state=normal, viewport=390, locale=ko
  // @effects counter_layout_switches_grid
  it('column 배치는 한 열, row 배치는 모바일 2열·데스크톱 4열 그리드다', () => {
    const saved = (window as any).G7Core;
    try {
      (window as any).G7Core = { ...(saved ?? {}), useResponsive: () => ({ width: 390 }) };
      const four = { today: 1, yesterday: 2, max: 3, total: 4 };
      const { container, rerender } = render(<VisitorCounter layout="column" {...four} />);
      expect(container.querySelector('.grid')?.className).toContain('grid-cols-1');

      // 폭은 엔진 폭(편집기 미리보기에서는 기기 폭)으로 고른다 — 768px 미만 2열, 이상 4열
      rerender(<VisitorCounter layout="row" {...four} />);
      expect(container.querySelector('.grid')?.className).toContain('grid-cols-2');
      expect(container.querySelector('.grid')?.className).not.toContain('grid-cols-4');

      (window as any).G7Core = { ...(saved ?? {}), useResponsive: () => ({ width: 1440 }) };
      rerender(<VisitorCounter layout="row" {...four} />);
      expect(container.querySelector('.grid')?.className).toContain('grid-cols-4');
      expect(container.querySelector('.grid')?.className).not.toContain('grid-cols-2');

      // 「현재」 칸이 더해지면 데스크톱 한 줄 5칸
      rerender(<VisitorCounter layout="row" {...four} online={3} />);
      expect(container.querySelector('.grid')?.className).toContain('grid-cols-5');
    } finally {
      (window as any).G7Core = saved;
    }
  });

  // @scenario screen=component, state=normal, viewport=1440, locale=ko
  // @effects counter_applies_id_class_and_dark
  it('id·className·다크 변형이 루트에 적용된다', () => {
    const { container } = render(<VisitorCounter id="home_visitor_counter" className="mt-4" today={1} />);
    const root = container.querySelector('.visitor-counter');
    expect(root).toHaveAttribute('id', 'home_visitor_counter');
    expect(root?.className).toContain('mt-4');
    expect(root?.className).toContain('dark:bg-gray-800');
  });
  // @scenario screen=component, state=normal, viewport=1440, locale=ko
  // @effects counter_labels_are_announced_with_values
  it('숫자마다 라벨이 붙어 읽힌다 — 묶음은 이름 있는 group 이고 라벨·값은 dt/dd 다', () => {
    // span 두 개로는 스크린리더가 「오늘」과 「1,284」를 잇지 못하고 숫자 넷을 맥락 없이 읽는다
    // (§6.5 접근성 의무).
    const { container } = render(
      <VisitorCounter today={1284} yesterday={1146} max={3910} total={214551} labels={{ title: '방문자 수', today: '오늘' }} />,
    );

    const root = container.querySelector('.visitor-counter');
    expect(root).toHaveAttribute('role', 'group');
    expect(root).toHaveAttribute('aria-label', '방문자 수');

    const terms = Array.from(container.querySelectorAll('dt')).map((el) => el.textContent);
    const values = Array.from(container.querySelectorAll('dd')).map((el) => el.textContent);
    expect(terms.length).toBe(4);
    expect(values.length).toBe(4);
    expect(terms[0]).toBe('오늘');
    expect(values[0]).toBe('1,284');
  });

  // @scenario screen=component, state=normal, viewport=1440, locale=ko
  // @effects counter_renders_online_cell
  it('「현재」 칸을 라벨과 함께 마지막에 그린다', () => {
    const { container } = render(
      <VisitorCounter today={12} yesterday={30} max={88} total={4210} online={3} labels={{ online: '현재' }} />,
    );

    const keys = Array.from(container.querySelectorAll('[data-visitor-counter-item]')).map((el) => el.getAttribute('data-visitor-counter-item'));
    expect(keys).toEqual(['today', 'yesterday', 'max', 'total', 'online']);
    expect(container.querySelector('[data-visitor-counter-value="online"]')?.textContent).toBe('3');
    expect(container.textContent).toContain('현재');

    const { container: fallback } = render(<VisitorCounter online={1} />);
    expect(fallback.textContent, '라벨이 없으면 영문 기본값').toContain('Online');
  });

  // @scenario screen=component, state=collection_off, viewport=1440, locale=ko
  // @effects counter_hides_missing_cells
  it('값이 null·undefined 인 칸은 그리지 않고, 하나도 없으면 아무것도 그리지 않는다', () => {
    const { container } = render(<VisitorCounter today={null as unknown as number} yesterday={undefined} online={5} />);
    expect(Array.from(container.querySelectorAll('[data-visitor-counter-item]')).map((el) => el.getAttribute('data-visitor-counter-item'))).toEqual(['online']);
    expect(container.querySelectorAll('div:empty').length, '빈 칸 div 없음').toBe(0);

    const { container: none } = render(<VisitorCounter />);
    expect(none.querySelector('.visitor-counter')).toBeNull();
  });
});