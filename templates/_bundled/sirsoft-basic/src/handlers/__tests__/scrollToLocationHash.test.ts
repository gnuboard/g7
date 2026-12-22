/**
 * @file scrollToLocationHash.test.ts
 * @description 주소 조각 스크롤 — 접두어 거름·한 번만·늦게 나타나는 칸 기다리기
 *
 * @vitest-environment jsdom
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { resetScrollToLocationHash, scrollToLocationHashHandler } from '../scrollToLocationHash';

const scrolled: string[] = [];
beforeEach(() => {
  resetScrollToLocationHash();
  scrolled.length = 0;
  (Element.prototype as any).scrollIntoView = function () { scrolled.push(this.id); };
  document.body.innerHTML = '';
});
afterEach(() => {
  window.history.replaceState(null, '', '/');
});

const run = () => scrollToLocationHashHandler({ params: { prefix: 'time-sale-', timeout: 500 } });

describe('scrollToLocationHash', () => {
  /**
   * @scenario case=scroll_to_location_hash_handler_01
   *
   * @effects scroll_to_location_hash_handler_01
   */
  it('접두어가 다르거나 조각이 없으면 아무것도 하지 않는다', () => {
    window.history.replaceState(null, '', '/shop/time-sales#reviews');
    expect(run()).toBeNull();
    window.history.replaceState(null, '', '/shop/time-sales');
    expect(run()).toBeNull();
  });

  /**
   * @scenario case=scroll_to_location_hash_handler_02
   *
   * @effects scroll_to_location_hash_handler_02
   */
  it('칸이 이미 있으면 바로 스크롤하고, 같은 조각으로는 다시 스크롤하지 않는다', () => {
    window.history.replaceState(null, '', '/shop/time-sales#time-sale-3');
    document.body.innerHTML = '<section id="time-sale-3"></section>';
    expect(run()).toBe('time-sale-3');
    expect(run()).toBeNull();
    expect(scrolled).toEqual(['time-sale-3']);
  });

  /**
   * @scenario case=scroll_to_location_hash_handler_03
   *
   * @effects scroll_to_location_hash_handler_03
   */
  it('칸이 나중에 그려지면 나타날 때까지 기다렸다 스크롤한다', async () => {
    window.history.replaceState(null, '', '/shop/time-sales#time-sale-5');
    run();
    expect(scrolled).toEqual([]);
    const el = document.createElement('section');
    el.id = 'time-sale-5';
    document.body.appendChild(el);
    await vi.waitFor(() => expect(scrolled).toEqual(['time-sale-5']));
  });
});
