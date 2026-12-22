// e2e:allow 시험 파일 — 런타임 동작을 바꾸지 않는다. 카운트다운이 보이는 상품 상세·주문서 흐름은 E2E time-sale-checkout.spec.ts 가 잠근다
/**
 * @file SaleCountdown.test.tsx
 * @description 타임세일 카운트다운 — 서버 시각 보정·1초 감소·0 에서 종료 표시와 onExpire 1회
 *
 * @vitest-environment jsdom
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, render } from '@testing-library/react';
import { SaleCountdown, formatRemaining } from '../SaleCountdown';

const NOW = Date.parse('2026-12-19T10:00:00Z');

beforeEach(() => {
  vi.useFakeTimers();
  vi.setSystemTime(NOW);
  (window as any).G7Core = { t: (key: string, p?: Record<string, unknown>) => (key === 'shop.sale.countdown_days' ? `${p?.days}일` : key) };
});
afterEach(() => {
  cleanup();
  vi.useRealTimers();
  delete (window as any).G7Core;
});

const value = (c: HTMLElement) => c.querySelector('[data-countdown-value]')?.textContent;

describe('formatRemaining', () => {
  /**
   * @scenario case=sale_countdown_01
   *
   * @effects sale_countdown_01
   */
  it('하루 미만은 HH:MM:SS, 이상은 N일 HH:MM:SS, 음수는 00:00:00', () => {
    expect(formatRemaining(2 * 3600_000 + 14 * 60_000 + 9_000)).toBe('02:14:09');
    expect(formatRemaining(86400_000 + 5_000)).toBe('1일 00:00:05');
    expect(formatRemaining(-1000)).toBe('00:00:00');
  });
});

describe('SaleCountdown', () => {
  /**
   * @scenario case=sale_countdown_02
   *
   * @effects sale_countdown_02
   */
  it('1초마다 줄어든다', () => {
    const { container } = render(<SaleCountdown endsAt="2026-12-19T10:00:10Z" />);
    expect(value(container)).toBe('00:00:10');
    act(() => { vi.advanceTimersByTime(3000); });
    expect(value(container)).toBe('00:00:07');
  });

  /**
   * @scenario case=sale_countdown_03
   *
   * @effects sale_countdown_03
   */
  it('서버 시각으로 시차를 보정한다 — 브라우저 시계가 5분 느려도 서버 기준으로 남은 시간을 센다', () => {
    // 서버는 이미 10:05:00 — 끝(10:06:00)까지 1분 남았다. 브라우저 기준이면 6분으로 보였을 것
    const { container } = render(<SaleCountdown endsAt="2026-12-19T10:06:00Z" serverTime="2026-12-19T10:05:00Z" />);
    expect(value(container)).toBe('00:01:00');
  });

  /**
   * @scenario case=sale_countdown_remount
   *
   * @effects sale_countdown_remount
   */
  it('받은 지 오래된 서버 시각으로 다시 그려져도 남은 시간이 늘어나지 않는다', () => {
    const props = { endsAt: '2026-12-19T10:30:00Z', serverTime: '2026-12-19T10:00:01Z' };
    const first = render(<SaleCountdown {...props} />);
    expect(value(first.container)).toBe('00:29:59');
    act(() => { vi.advanceTimersByTime(60_000); });
    first.unmount();
    expect(value(render(<SaleCountdown {...props} />).container)).toBe('00:28:59');
  });

  /**
   * @scenario case=sale_countdown_04
   *
   * @effects sale_countdown_04
   */
  it('0 이 되면 종료 글을 보이고 onExpire 를 한 번만 부른다', () => {
    const onExpire = vi.fn();
    const { container, rerender } = render(<SaleCountdown endsAt="2026-12-19T10:00:02Z" expiredText="끝났어요" onExpire={onExpire} />);
    act(() => { vi.advanceTimersByTime(5000); });
    expect(container.querySelector('[data-sale-countdown]')?.getAttribute('data-expired')).toBe('true');
    expect(container.textContent).toContain('끝났어요');
    rerender(<SaleCountdown endsAt="2026-12-19T10:00:02Z" expiredText="끝났어요" onExpire={onExpire} />);
    act(() => { vi.advanceTimersByTime(3000); });
    expect(onExpire).toHaveBeenCalledTimes(1);
  });

  /**
   * @scenario case=sale_countdown_05
   *
   * @effects sale_countdown_05
   */
  it('끝 시각이 없거나 읽을 수 없으면 아무것도 그리지 않는다', () => {
    expect(render(<SaleCountdown endsAt={null} />).container.innerHTML).toBe('');
    expect(render(<SaleCountdown endsAt="not-a-date" />).container.innerHTML).toBe('');
  });

  /**
   * @scenario case=sale_countdown_06
   *
   * @effects sale_countdown_06
   */
  it('언마운트하면 타이머를 정리한다 — 시간이 흘러도 콜백·상태 갱신이 없다', () => {
    const clearSpy = vi.spyOn(window, 'clearInterval');
    const errorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
    const onExpire = vi.fn();
    const { unmount } = render(<SaleCountdown endsAt="2026-12-19T10:00:03Z" onExpire={onExpire} />);
    expect(vi.getTimerCount()).toBeGreaterThan(0);
    unmount();
    expect(clearSpy).toHaveBeenCalled();
    expect(vi.getTimerCount()).toBe(0);
    act(() => { vi.advanceTimersByTime(10_000); });
    expect(onExpire).not.toHaveBeenCalled();
    expect(errorSpy).not.toHaveBeenCalled();
    clearSpy.mockRestore();
    errorSpy.mockRestore();
  });
});
