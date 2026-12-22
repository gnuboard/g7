// e2e:allow 부품 단위 시험 — 화면 축은 쿠폰존·내 등급 브라우저 실측(라이트·다크·좁은 화면)으로 잰다
/**
 * @file GradeEmblem.test.tsx
 * @description 회원등급 엠블럼 — 아이콘은 크기 그대로 크게, 아이콘이 없거나 깨지면 등급 문구를 같은 원판에, 이름은 한 번만 보인다.
 *
 * @scenario-manifest templates/_bundled/sirsoft-basic/tests/scenarios/coupon-card-and-grade-emblem.yaml
 */
import { fireEvent, render } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { GradeEmblem } from '../GradeEmblem';

const disc = (c: HTMLElement) => c.querySelector<HTMLElement>('[data-grade-emblem]')!;

describe('GradeEmblem', () => {
  // @scenario case=emblem_icon_is_large
  // @effects emblem_icon_is_large
  it('글리프 아이콘은 등급 색 원판에 크기대로 그리고 이름을 옆에 한 번 둔다', () => {
    const { container } = render(<GradeEmblem name="골드" color="#D97706" iconSpec={{ type: 'class', value: 'fa-solid fa-crown' }} size="xl" namePlacement="right" />);
    expect(disc(container).dataset.gradeEmblem).toBe('icon');
    expect(disc(container).className).toContain('w-20 h-20');
    expect(disc(container).style.backgroundColor).not.toBe('');
    expect(container.textContent).toBe('골드');
  });

  // @scenario case=emblem_text_when_no_icon
  // @effects emblem_text_when_no_icon
  it('아이콘이 없으면 등급 문구가 같은 높이의 원판이 되고 이름을 되풀이하지 않는다', () => {
    for (const iconSpec of [null, undefined, { type: 'class' as const, value: '' }, { type: 'image' as const, url: null }, { type: 'class' as const, value: '"><img' }]) {
      const { container, unmount } = render(<GradeEmblem name="다이아몬드" color="#2563EB" iconSpec={iconSpec} size="lg" namePlacement="right" />);
      expect(disc(container).dataset.gradeEmblem).toBe('text');
      expect(disc(container).className).toContain('h-14 min-w-14');
      expect(container.textContent).toBe('다이아몬드');
      unmount();
    }
  });

  // @scenario case=emblem_initial_beside_name
  // @effects emblem_initial_beside_name
  it('이름이 옆 문장에 있는 자리(initial)는 첫 글자만 장식으로 그린다', () => {
    const { container } = render(<GradeEmblem name="골드" color="#D97706" size="xs" textMode="initial" />);
    expect(container.textContent).toBe('골');
    expect(disc(container).getAttribute('aria-hidden')).toBe('true');
  });

  // @scenario case=emblem_broken_image_falls_back
  // @effects emblem_broken_image_falls_back
  it('이미지가 깨지면 등급 문구로 바뀌고, 주소가 바뀌면 다시 그린다', () => {
    const el = (url: string) => <GradeEmblem name="VIP" iconSpec={{ type: 'image', url }} size="md" />;
    const { container, rerender } = render(el('/a.png'));
    expect(disc(container).dataset.gradeEmblem).toBe('media');
    fireEvent.error(container.querySelector('img')!);
    expect(disc(container).dataset.gradeEmblem).toBe('text');
    expect(container.textContent).toBe('VIP');
    rerender(el('/b.png'));
    expect(disc(container).dataset.gradeEmblem).toBe('media');
  });

  // @scenario case=emblem_svg_is_sanitized
  // @effects emblem_svg_is_sanitized
  it('SVG 는 정화해 그리고, 이름도 아이콘도 없으면 그리지 않는다', () => {
    const { container } = render(<GradeEmblem name="VIP" iconSpec={{ type: 'svg', value: '<svg viewBox="0 0 1 1" onload="x()"><script>x()</script><path d="M0 0"/></svg>' }} />);
    expect(disc(container).dataset.gradeEmblem).toBe('media');
    expect(container.querySelector('svg')).toBeTruthy();
    expect(container.innerHTML).not.toMatch(/onload|<script/);
    expect(render(<GradeEmblem name="" />).container.innerHTML).toBe('');
  });
});
