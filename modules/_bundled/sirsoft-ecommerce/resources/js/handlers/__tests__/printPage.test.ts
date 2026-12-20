/**
 * @file printPage.test.ts
 * @description 관리자 거래명세서 [인쇄] 핸들러 — window.print() 를 부르고, 인쇄 함수가 없는 환경에서는 조용히 false
 */

import { describe, it, expect, vi, afterEach } from 'vitest';
import { printPageHandler } from '../printPage';

describe('printPageHandler', () => {
    afterEach(() => {
        vi.restoreAllMocks();
    });

    /**
     * @scenario case=print_calls_window_print
     * @effects admin_statement_print_opens_dialog
     */
    it('window.print() 를 한 번 부르고 true 를 돌려준다', () => {
        const spy = vi.spyOn(window, 'print').mockImplementation(() => undefined);
        expect(printPageHandler()).toBe(true);
        expect(spy).toHaveBeenCalledTimes(1);
    });

    /**
     * @scenario case=print_without_window_print
     * @effects admin_statement_print_opens_dialog
     */
    it('인쇄 함수가 없으면 false', () => {
        const original = window.print;
        // @ts-expect-error 시험용으로 인쇄 함수를 지운다
        window.print = undefined;
        try {
            expect(printPageHandler()).toBe(false);
        } finally {
            window.print = original;
        }
    });
});
