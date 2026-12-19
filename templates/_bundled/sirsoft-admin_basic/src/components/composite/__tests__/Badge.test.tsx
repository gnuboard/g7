import { describe, it, expect } from 'vitest';
import { render, screen } from '@testing-library/react';
import { Badge } from '../Badge';

describe('Badge', () => {
  describe('기본 렌더링', () => {
    // @scenario case=color
    // @effects badge_color_variant_size_fallback
    it('text 를 렌더링해야 함', () => {
      render(<Badge text="활성" />);

      expect(screen.getByText('활성')).toBeInTheDocument();
    });

    // @scenario case=color
    // @effects badge_color_variant_size_fallback
    it('children 을 렌더링해야 함', () => {
      render(<Badge><span>자식</span></Badge>);

      expect(screen.getByText('자식')).toBeInTheDocument();
    });

    // @scenario case=color
    // @effects badge_color_variant_size_fallback
    it('아무 색상도 지정하지 않으면 gray 로 폴백해야 함', () => {
      const { container } = render(<Badge text="기본" />);

      expect(container.querySelector('span')?.className).toContain('bg-gray-100');
    });
  });

  describe('color prop (직접 색상명)', () => {
    // @scenario case=color
    // @effects badge_color_variant_size_fallback
    it('color 로 지정한 색상 클래스를 적용해야 함', () => {
      const { container } = render(<Badge color="green" text="적립완료" />);

      expect(container.querySelector('span')?.className).toContain('bg-green-100');
    });

    // @scenario case=color
    // @effects badge_color_variant_size_fallback
    it('알 수 없는 color 는 gray 로 폴백해야 함', () => {
      const { container } = render(<Badge color="unknown-color" text="X" />);

      expect(container.querySelector('span')?.className).toContain('bg-gray-100');
    });
  });

  describe('variant prop (의미 기반 — 백엔드 Enum variant() 매핑)', () => {
    const variantTests: Array<{ variant: string; bgClass: string }> = [
      { variant: 'success', bgClass: 'bg-green-100' },
      { variant: 'warning', bgClass: 'bg-yellow-100' },
      { variant: 'danger', bgClass: 'bg-red-100' },
      { variant: 'error', bgClass: 'bg-red-100' },
      { variant: 'info', bgClass: 'bg-blue-100' },
      { variant: 'primary', bgClass: 'bg-blue-100' },
      { variant: 'secondary', bgClass: 'bg-gray-100' },
      { variant: 'text', bgClass: 'bg-gray-100' },
    ];

    // @scenario case=color
    // @effects badge_color_variant_size_fallback
    it.each(variantTests)('variant=$variant 는 $bgClass 로 매핑되어야 함', ({ variant, bgClass }) => {
      const { container } = render(<Badge variant={variant} text="상태" />);

      expect(container.querySelector('span')?.className).toContain(bgClass);
    });

    // @scenario case=color
    // @effects badge_color_variant_size_fallback
    it('알 수 없는 variant 는 gray 로 폴백해야 함', () => {
      const { container } = render(<Badge variant="unknown" text="X" />);

      expect(container.querySelector('span')?.className).toContain('bg-gray-100');
    });

    // @scenario case=color
    // @effects badge_color_variant_size_fallback
    it('회귀: variant 가 무시되어 gray 로만 렌더되던 결함 차단 (배송완료=success → green)', () => {
      const { container } = render(<Badge variant="success" text="배송완료" />);

      const className = container.querySelector('span')?.className ?? '';
      expect(className).toContain('bg-green-100');
      expect(className).not.toContain('bg-gray-100');
    });
  });

  describe('우선순위 (color > variant > gray)', () => {
    // @scenario case=color
    // @effects badge_color_variant_size_fallback
    it('color 와 variant 가 모두 주어지면 color 가 우선한다', () => {
      const { container } = render(<Badge color="purple" variant="success" text="X" />);

      const className = container.querySelector('span')?.className ?? '';
      expect(className).toContain('bg-purple-100');
      expect(className).not.toContain('bg-green-100');
    });

    // @scenario case=color
    // @effects badge_color_variant_size_fallback
    it('color 없이 variant 만 주어지면 variant 매핑을 적용한다', () => {
      const { container } = render(<Badge variant="warning" text="X" />);

      expect(container.querySelector('span')?.className).toContain('bg-yellow-100');
    });
  });

  describe('size prop', () => {
    // @scenario case=color
    // @effects badge_color_variant_size_fallback
    it('size=sm 클래스를 적용해야 함', () => {
      const { container } = render(<Badge size="sm" text="작게" />);

      expect(container.querySelector('span')?.className).toContain('text-[10px]');
    });
  });

  // @scenario case=nowrap
  // @effects badge_text_never_wraps
  it('좁은 표 칸에서도 글자가 두 줄로 꺾이지 않는다', () => {
    const { container } = render(<Badge text="결제 실패" />);

    expect(container.querySelector('span')?.className).toContain('whitespace-nowrap');
  });

  describe('icon prop (상태 의미 토큰)', () => {
    // @scenario case=icon
    // @effects badge_icon_renders_before_text
    it('icon 이 있으면 텍스트 앞에 아이콘을 그리고 토큰을 글리프로 해석한다', () => {
      const { container } = render(<Badge variant="primary" icon="status-dispatch" text="배송중" />);
      const icon = container.querySelector('i');

      expect(icon).not.toBeNull();
      expect(icon?.className).toContain('fa-truck-fast');
      expect(icon?.className).not.toContain('fa-status-');
      expect(container.querySelector('span')?.className).toContain('gap-1');
      expect(container.querySelector('span')?.textContent).toContain('배송중');
    });

    // @scenario case=icon
    // @effects badge_icon_renders_before_text
    it('icon 이 비어 있으면 아이콘을 그리지 않는다', () => {
      const { container } = render(<Badge variant="primary" icon="" text="배송중" />);

      expect(container.querySelector('i')).toBeNull();
    });
  });
});
