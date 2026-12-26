/**
 * 요청이 끊기거나 서버가 문구 없이 실패했을 때 영문 원문이 아니라 번역된 안내가 나온다.
 *
 * 회귀 배경: 취소·환불 신청 중 연결이 끊기면 토스트가 「Network Error」였다. 핸들러 15곳이 서버 문구가 없을 때
 * 통신 라이브러리의 `error.message` 를 번역 문구보다 먼저 썼다.
 *
 * @vitest-environment jsdom
 */
import { readdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { confirmOrderOptionHandler } from '../../handlers/userConfirmOrderHandlers';
import { thrownMessage } from '../../utils/thrownMessage';

const axiosLike = (message: string, extra: object = {}) => Object.assign(new Error(message), { isAxiosError: true, ...extra });

describe('thrownMessage', () => {
    // @scenario error=network
    // @scenario error=timeout
    // @scenario error=no_body_response
    // @effects transport_error_text_not_shown
    it.each([
        ['연결 끊김', axiosLike('Network Error', { code: 'ERR_NETWORK' })],
        ['시간 초과', axiosLike('timeout of 30000ms exceeded', { code: 'ECONNABORTED' })],
        ['문구 없는 502', axiosLike('Request failed with status code 502', { response: { status: 502, data: '' } })],
        ['fetch 실패', new TypeError('Failed to fetch')],
    ])('%s 의 원문은 쓰지 않는다', (_name, error) => {
        expect(thrownMessage(error)).toBeUndefined();
    });

    // @scenario error=thrown_server_message
    // @effects thrown_server_message_kept
    it('우리 코드가 서버 문구를 담아 던진 오류는 그대로 쓴다', () => {
        expect(thrownMessage(new Error('재고가 부족합니다.'))).toBe('재고가 부족합니다.');
    });
});

describe('핸들러의 실패 안내', () => {
    const toast = { success: vi.fn(), error: vi.fn() };

    beforeEach(() => {
        toast.error.mockClear();
        (window as any).G7Core = {
            state: { getLocal: () => ({}), setLocal: vi.fn(), get: () => ({}) },
            dataSource: { get: () => null },
            api: { post: vi.fn().mockRejectedValue(axiosLike('Network Error', { code: 'ERR_NETWORK' })) },
            toast, modal: { close: vi.fn(), open: vi.fn() }, dispatch: vi.fn(), t: (key: string) => key,
            createLogger: () => ({ log: vi.fn(), warn: vi.fn(), error: vi.fn() }),
        };
    });

    // @scenario error=network
    // @effects transport_error_text_not_shown
    it('구매확정 중 연결이 끊기면 번역된 안내가 나온다', async () => {
        await confirmOrderOptionHandler({ handler: 'confirmOrderOption', params: { orderId: 1, optionId: 2 } } as any, {} as any);

        expect(toast.error).toHaveBeenCalledTimes(1);
        expect(toast.error.mock.calls[0][0]).toMatch(/^sirsoft-ecommerce\./);
    });

    // @effects handlers_do_not_show_error_message_directly
    it('어느 핸들러도 error.message 를 문구로 바로 쓰지 않는다', () => {
        const dir = resolve(__dirname, '../../handlers');
        const offenders = readdirSync(dir)
            .filter((name) => name.endsWith('.ts'))
            .filter((name) => /(\?\?|\|\|) error\??\.message\b|return error\??\.message/.test(readFileSync(resolve(dir, name), 'utf8')));

        expect(offenders).toEqual([]);
    });
});
