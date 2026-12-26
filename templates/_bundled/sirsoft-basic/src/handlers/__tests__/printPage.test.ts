/**
 * @file printPage.test.ts
 * @description 거래명세서 [인쇄] 핸들러 — window.print 를 부른다
 *
 * @vitest-environment jsdom
 */
import { describe, expect, it, vi } from 'vitest';
import { printPageHandler } from '../printPage';
import { handlerMap } from '../index';

describe('printPage', () => {
  /**
   * @scenario case=print_page_handler_01
   *
   * @effects print_page_handler_01
   */
  it('window.print 를 한 번 부르고 true 를 돌려준다', () => {
    const spy = vi.spyOn(window, 'print').mockImplementation(() => {});
    expect(printPageHandler()).toBe(true);
    expect(spy).toHaveBeenCalledTimes(1);
    spy.mockRestore();
  });

  /**
   * @scenario case=print_page_handler_02
   *
   * @effects print_page_handler_02
   */
  it('핸들러 맵에 sirsoft-basic.printPage·scrollToLocationHash 로 등록돼 있다', () => {
    expect(typeof (handlerMap as Record<string, unknown>)['sirsoft-basic.printPage']).toBe('function');
    expect(typeof (handlerMap as Record<string, unknown>)['sirsoft-basic.scrollToLocationHash']).toBe('function');
  });
});
