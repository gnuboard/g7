// e2e:allow 부품 단위 시험 — 화면 축은 쿠폰존·내 등급 브라우저 실측(라이트·다크·좁은 화면)으로 잰다
/**
 * @file GradeEmblem.test.tsx
 * @description 회원등급 엠블럼 — 아이콘·색·이름이 어떻든 같은 크기의 원 하나이고, 아이콘이 없거나 깨지면 첫 글자를, 이름은 옆 글자로 둔다.
 *
 * @scenario-manifest templates/_bundled/sirsoft-basic/tests/scenarios/coupon-card-and-grade-emblem.yaml
 */
import { fireEvent, render } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { GradeEmblem } from '../GradeEmblem';

const disc = (c: HTMLElement) => c.querySelector<HTMLElement>('[data-grade-emblem]')!;

describe('GradeEmblem', () => {
  // @scenario case=emblem_same_disc_for_every_grade
  // @effects emblem_same_disc_for_every_grade
  it('아이콘 종류·이름 길이가 달라도 같은 크기면 틀(클래스)이 똑같은 원이다', () => {
    const svg = '<svg viewBox="0 0 1 1"><path d="M0 0"/></svg>';
    const specs = [{ type: 'class' as const, value: 'fa-solid fa-crown' }, { type: 'image' as const, url: '/a.png' }, { type: 'svg' as const, value: svg }, null];
    for (const [size, dim] of [['xs', 'w-5 h-5'], ['sm', 'w-7 h-7'], ['md', 'w-10 h-10'], ['lg', 'w-14 h-14'], ['xl', 'w-20 h-20']] as const) {
      const frames = specs.flatMap((iconSpec) => ['V', '플래티넘 파트너스 회원'].map((name) => {
        const { container, unmount } = render(<GradeEmblem name={name} color="#D97706" iconSpec={iconSpec} size={size} />);
        const frame = disc(container).className;
        unmount();
        return frame;
      }));
      expect(new Set(frames).size).toBe(1);
      expect(frames[0]).toContain(dim);
      expect(frames[0]).toContain('rounded-full');
      expect(frames[0]).toContain('shrink-0');
      expect(frames[0]).not.toMatch(/min-w-|px-/);
    }
  });

  // @scenario case=emblem_uses_admin_color
  // @effects emblem_uses_admin_color
  it('바탕은 운영자 색 그대로고 안쪽 색은 대비가 큰 쪽이며, 색이 없으면 회색이다', () => {
    const bg = (color: string | null, iconSpec: any = null) => {
      const { container, unmount } = render(<GradeEmblem name="골드" color={color} iconSpec={iconSpec} />);
      const { backgroundColor, color: fg } = disc(container).style;
      unmount();
      return [backgroundColor, fg];
    };
    // 중간 밝기 보라 — 짙히지 않는다
    expect(bg('#8B5CF6')).toEqual(['rgb(139, 92, 246)', 'rgb(0, 0, 0)']);
    expect(bg('#6D28D9')).toEqual(['rgb(109, 40, 217)', 'rgb(255, 255, 255)']);
    expect(bg('#6D28D9', { type: 'image', url: '/a.png' })[0]).toBe('rgb(109, 40, 217)');
    expect(bg(null)[0]).toBe('rgb(107, 114, 128)');
  });

  // @scenario case=emblem_initial_when_no_icon
  // @effects emblem_initial_when_no_icon
  it('아이콘이 없거나 그릴 수 없으면 이름 첫 글자를 원 안에 넣고 이름 전체는 옆에 둔다', () => {
    for (const iconSpec of [null, undefined, { type: 'class' as const, value: '' }, { type: 'image' as const, url: null }, { type: 'class' as const, value: '"><img' }]) {
      const { container, unmount } = render(<GradeEmblem name="다이아몬드" color="#2563EB" iconSpec={iconSpec} size="lg" namePlacement="right" />);
      expect(disc(container).dataset.gradeEmblem).toBe('text');
      expect(disc(container).textContent).toBe('다');
      expect(disc(container).nextElementSibling?.textContent).toBe('다이아몬드');
      unmount();
    }
    // 기호는 건너뛰고 영문은 대문자로
    expect(render(<GradeEmblem name="[1008] vip" />).container.textContent).toBe('1');
    expect(render(<GradeEmblem name="(vip)" />).container.textContent).toBe('V');
  });

  // @scenario case=emblem_name_beside_disc
  // @effects emblem_name_beside_disc
  it('이름은 자리를 준 곳에만 글자로 한 번 나오고, 원은 장식이라 낭독하지 않는다', () => {
    const icon = { type: 'class' as const, value: 'fa-solid fa-crown' };
    const beside = render(<GradeEmblem name="골드" color="#D97706" iconSpec={icon} size="xl" namePlacement="right" />).container;
    expect(disc(beside).dataset.gradeEmblem).toBe('icon');
    expect(beside.textContent).toBe('골드');
    const alone = render(<GradeEmblem name="골드" color="#D97706" iconSpec={icon} size="xs" />).container;
    expect(alone.textContent).toBe('');
    for (const c of [beside, alone]) expect(disc(c).getAttribute('aria-hidden')).toBe('true');
  });

  // @scenario case=emblem_broken_image_falls_back
  // @effects emblem_broken_image_falls_back
  it('이미지가 깨지면 첫 글자로 바뀌고, 주소가 바뀌면 다시 그린다', () => {
    const el = (url: string) => <GradeEmblem name="VIP" iconSpec={{ type: 'image', url }} size="md" />;
    const { container, rerender } = render(el('/a.png'));
    expect(disc(container).dataset.gradeEmblem).toBe('media');
    fireEvent.error(container.querySelector('img')!);
    expect(disc(container).dataset.gradeEmblem).toBe('text');
    expect(container.textContent).toBe('V');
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
