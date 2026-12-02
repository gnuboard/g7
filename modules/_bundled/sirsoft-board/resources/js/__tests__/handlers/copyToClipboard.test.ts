/**
 * @file copyToClipboard.test.ts
 * @description sirsoft-board 피드 주소 복사 핸들러 — 보안 컨텍스트 경로·폴백 경로·빈 값·실패 보고.
 *
 * 관리자 게시판 수정 화면의 「피드 주소」 는 읽기 전용 칸이라 값을 고칠 수 없고, 하는 일은 리더에
 * 붙여 넣는 것 하나다. 사내망 http 로 관리자를 여는 운영자가 있어 `navigator.clipboard` 만으로는
 * 부족하고, 폴백마저 막히면 **false 를 돌려줘야** 레이아웃이 실패 안내를 띄운다 — 조용히 성공한
 * 척하면 운영자가 빈 클립보드를 붙여넣고 리더에는 아무 피드도 등록되지 않는다.
 *
 * @vitest-environment jsdom
 */

import { afterEach, describe, expect, it, vi } from 'vitest';
import { copyToClipboardHandler } from '../../handlers/copyToClipboard';

const FEED_URL = 'https://example.test/modules/sirsoft-board/rss/qna.xml';

/**
 * 보안 컨텍스트 여부와 클립보드 API 를 지정한 상태를 만든다.
 *
 * @param secure 보안 컨텍스트(HTTPS·localhost) 여부
 * @param writeText 클립보드 API 의 writeText 구현 (없으면 API 자체를 두지 않는다)
 * @returns 반환값 없음
 */
function givenContext(secure: boolean, writeText?: () => Promise<void>): void {
    Object.defineProperty(window, 'isSecureContext', { value: secure, configurable: true });
    Object.defineProperty(navigator, 'clipboard', {
        value: writeText ? { writeText } : undefined,
        configurable: true,
    });
}

describe('sirsoft-board copyToClipboard 핸들러', () => {
    afterEach(() => {
        delete (window as any).G7Core;
        vi.restoreAllMocks();
    });

    /**
     * @scenario context=secure
     * @effects handler_copies_through_clipboard_api
     */
    it('보안 컨텍스트에서는 클립보드 API 로 복사하고 true 를 돌려준다', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        givenContext(true, writeText);
        const exec = vi.fn().mockReturnValue(true);
        (document as any).execCommand = exec;

        const result = await copyToClipboardHandler({ params: { text: FEED_URL } });

        expect(result).toBe(true);
        expect(writeText).toHaveBeenCalledWith(FEED_URL);
        expect(exec).not.toHaveBeenCalled();
    });

    /**
     * @scenario context=insecure
     * @effects handler_falls_back_to_exec_command_outside_secure_context
     */
    it('보안 컨텍스트가 아니면 폴백으로 복사한다 — 사내망 http 관리자', async () => {
        givenContext(false);
        const exec = vi.fn().mockReturnValue(true);
        (document as any).execCommand = exec;

        const result = await copyToClipboardHandler({ params: { text: FEED_URL } });

        expect(result).toBe(true);
        expect(exec).toHaveBeenCalledWith('copy');
        // 폴백이 만든 textarea 는 남기지 않는다.
        expect(document.querySelectorAll('textarea')).toHaveLength(0);
    });

    /**
     * @scenario context=secure
     * @effects handler_falls_back_when_clipboard_api_rejects
     */
    it('클립보드 API 가 거부하면 폴백으로 내려간다', async () => {
        givenContext(true, vi.fn().mockRejectedValue(new Error('denied')));
        const exec = vi.fn().mockReturnValue(true);
        (document as any).execCommand = exec;

        expect(await copyToClipboardHandler({ params: { text: FEED_URL } })).toBe(true);
        expect(exec).toHaveBeenCalledWith('copy');
    });

    /**
     * @scenario context=blocked
     * @effects handler_reports_failure_so_layout_can_warn
     */
    it('폴백까지 막히면 false 를 돌려준다 — 성공한 척하지 않는다', async () => {
        givenContext(false);
        (document as any).execCommand = vi.fn().mockReturnValue(false);

        expect(await copyToClipboardHandler({ params: { text: FEED_URL } })).toBe(false);
    });

    /**
     * @scenario context=blocked
     * @effects handler_reports_failure_so_layout_can_warn
     */
    it('폴백이 예외를 던져도 false 를 돌려주고 textarea 를 치운다', async () => {
        givenContext(false);
        (document as any).execCommand = vi.fn().mockImplementation(() => {
            throw new Error('blocked');
        });

        expect(await copyToClipboardHandler({ params: { text: FEED_URL } })).toBe(false);
        expect(document.querySelectorAll('textarea')).toHaveLength(0);
    });

    /**
     * @effects handler_reports_failure_so_layout_can_warn
     */
    it('복사할 값이 없으면 아무것도 하지 않고 false 를 돌려준다', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        givenContext(true, writeText);

        expect(await copyToClipboardHandler({ params: { text: '' } })).toBe(false);
        expect(await copyToClipboardHandler({})).toBe(false);
        expect(await copyToClipboardHandler()).toBe(false);
        expect(writeText).not.toHaveBeenCalled();
    });

    /**
     * @effects handler_is_registered_under_module_prefix
     */
    it('모듈 핸들러 맵에 등록돼 `sirsoft-board.copyToClipboard` 로 불린다', async () => {
        const { handlerMap } = await import('../../handlers');

        expect(handlerMap.copyToClipboard).toBe(copyToClipboardHandler);
    });
});
