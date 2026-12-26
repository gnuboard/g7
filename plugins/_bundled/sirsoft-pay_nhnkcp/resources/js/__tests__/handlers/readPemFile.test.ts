/**
 * 인증서·개인키 PEM 파일을 브라우저에서 읽어 설정 칸에 넣는 핸들러 (NHN KCP)
 *
 * 파일은 서버로 보내지 않고 글자로 읽어 폼 상태에 넣는다. 저장·암호화는 기존 설정 저장 경로가 맡는다.
 *
 * 시나리오: plugins/_bundled/sirsoft-pay_nhnkcp/tests/scenarios/kcp-pem-file-input.yaml
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { MAX_PEM_BYTES, readPemFileHandler } from '../../handlers/readPemFile';

const CERT = '-----BEGIN CERTIFICATE-----\nMIIB\n-----END CERTIFICATE-----\n';
const KEY = '-----BEGIN ENCRYPTED PRIVATE KEY-----\nMIIE\n-----END ENCRYPTED PRIVATE KEY-----\n';

let setLocal: ReturnType<typeof vi.fn>;
let dispatch: ReturnType<typeof vi.fn>;

/**
 * 파일 하나를 고른 change 이벤트 문맥을 만든다.
 */
function pick(name: string, text: string): { event: { target: HTMLInputElement } } {
    const input = document.createElement('input');
    input.type = 'file';
    Object.defineProperty(input, 'files', { configurable: true, value: [new File([text], name)] });
    Object.defineProperty(input, 'value', { configurable: true, writable: true, value: `C:\\fakepath\\${name}` });

    return { event: { target: input } };
}

/** 인증서 칸 액션 */
const certAction = { params: { field: 'live_cert_pem' } };

/** 개인키 칸 액션 */
const keyAction = { params: { field: 'live_private_key_pem' } };

/** 마지막 오류 토스트 문구 */
function lastToast(): { type: string; message: string } {
    return dispatch.mock.calls.at(-1)?.[0]?.params;
}

beforeEach(() => {
    setLocal = vi.fn();
    dispatch = vi.fn();
    (window as any).G7Core = { state: { setLocal }, dispatch, t: (key: string) => `번역:${key}` };
});

describe('readPemFile', () => {
    // @scenario file=valid_cert
    // @effects pem_file_fills_field_and_marks_changed, pem_file_clears_picker
    it('인증서 파일을 읽어 칸을 채우고 변경 표시와 파일 이름을 남기며 고른 파일을 비운다', async () => {
        const context = pick('KCP_AUTH_ABCDE_CERT.pem', CERT);

        await expect(readPemFileHandler(certAction, context)).resolves.toBe(true);

        expect(setLocal).toHaveBeenCalledTimes(1);
        expect(setLocal).toHaveBeenCalledWith({
            'form.live_cert_pem': CERT,
            hasChanges: true,
            'pemFiles.live_cert_pem': 'KCP_AUTH_ABCDE_CERT.pem',
        });
        expect(context.event.target.value).toBe('');
        expect(dispatch).not.toHaveBeenCalled();
    });

    // @scenario file=valid_key
    // @effects pem_file_fills_field_and_marks_changed
    it('암호화 PKCS8 개인키 파일을 개인키 칸에 넣는다', async () => {
        await expect(readPemFileHandler(keyAction, pick('KCP_AUTH_ABCDE_PRIKEY.pem', KEY))).resolves.toBe(true);

        expect(setLocal.mock.calls[0][0]['form.live_private_key_pem']).toBe(KEY);
    });

    // @scenario file=valid_key
    // @effects pem_file_normalizes_text
    it('BOM 과 CRLF 를 걷어 낸다', async () => {
        await readPemFileHandler(certAction, pick('c.pem', `\uFEFF${CERT.replace(/\n/g, '\r\n')}`));

        expect(setLocal.mock.calls[0][0]['form.live_cert_pem']).toBe(CERT);
    });

    // @scenario file=key_in_cert_field
    // @effects pem_file_rejects_private_key_in_cert_field
    it('인증서 칸에 개인키 파일을 고르면 넣지 않는다 — 인증서 칸은 암호화되지 않는다', async () => {
        const context = pick('KCP_AUTH_ABCDE_PRIKEY.pem', KEY);

        await expect(readPemFileHandler(certAction, context)).resolves.toBe(false);

        expect(setLocal).not.toHaveBeenCalled();
        expect(lastToast()).toMatchObject({ type: 'error', message: '번역:sirsoft-pay_nhnkcp.settings.pem_file_private_key_in_cert' });
        expect(context.event.target.value).toBe('');
    });

    // @scenario file=cert_in_key_field
    // @effects pem_file_rejects_wrong_kind
    it('개인키 칸에 인증서 파일을 고르면 넣지 않는다', async () => {
        await expect(readPemFileHandler(keyAction, pick('cert.pem', CERT))).resolves.toBe(false);

        expect(setLocal).not.toHaveBeenCalled();
        expect(lastToast().message).toBe('번역:sirsoft-pay_nhnkcp.settings.pem_file_not_private_key');
    });

    // @scenario file=not_pem
    // @effects pem_file_rejects_wrong_kind
    it('PEM 이 아닌 파일은 인증서로 받지 않는다', async () => {
        await expect(readPemFileHandler(certAction, pick('note.txt', 'hello'))).resolves.toBe(false);

        expect(lastToast().message).toBe('번역:sirsoft-pay_nhnkcp.settings.pem_file_not_certificate');
    });

    // @scenario file=too_large
    // @effects pem_file_rejects_oversized
    it('서버 상한을 넘는 파일은 읽지 않는다', async () => {
        await expect(readPemFileHandler(certAction, pick('big.pem', 'a'.repeat(MAX_PEM_BYTES + 1)))).resolves.toBe(false);

        expect(setLocal).not.toHaveBeenCalled();
        expect(lastToast().message).toBe('번역:sirsoft-pay_nhnkcp.settings.pem_file_too_large');
    });

    // @scenario file=not_pem
    // @effects pem_file_ignores_unknown_field
    it('정해진 칸이 아니면 파일이 있어도 폼을 고치지 않는다', async () => {
        await expect(readPemFileHandler({ params: { field: 'live_site_key' } }, pick('k.pem', KEY))).resolves.toBe(false);
        expect(setLocal).not.toHaveBeenCalled();
    });

    // @scenario file=dropped
    // @effects pem_file_drop_fills_field
    it('끌어다 놓은 파일로 칸을 채우고, 놓은 자리의 글자 칸은 비우지 않는다', async () => {
        const textarea = document.createElement('textarea');
        textarea.value = '기존 글자';
        const event = { type: 'drop', target: textarea, dataTransfer: { files: [new File([CERT], 'cert.pem')] } };

        await expect(readPemFileHandler(certAction, { event })).resolves.toBe(true);

        expect(setLocal.mock.calls[0][0]['form.live_cert_pem']).toBe(CERT);
        expect(textarea.value).toBe('기존 글자');
    });

    // @scenario file=dropped
    // @effects pem_file_drop_reads_files_synchronously
    it('드롭 파일을 첫 비동기 경계 전에 집는다 — 브라우저는 이벤트가 끝나면 목록을 비운다', async () => {
        const files = [new File([CERT], 'cert.pem')];
        const event = { type: 'drop', target: document.createElement('div'), dataTransfer: { get files() { return files; } } };

        const pending = readPemFileHandler(certAction, { event });
        files.length = 0;

        await expect(pending).resolves.toBe(true);
        expect(setLocal).toHaveBeenCalledTimes(1);
    });

    // @scenario file=drag_over
    // @effects pem_file_dragover_does_nothing
    it('끌고 지나가는 중에는 아무것도 하지 않는다', async () => {
        const event = { type: 'dragover', target: document.createElement('div'), dataTransfer: { files: [new File([CERT], 'cert.pem')] } };

        await expect(readPemFileHandler(certAction, { event })).resolves.toBe(false);

        expect(setLocal).not.toHaveBeenCalled();
        expect(dispatch).not.toHaveBeenCalled();
    });

    // @scenario file=read_only
    // @effects pem_file_drop_blocked_when_read_only
    it('읽기 전용이면 놓아도 칸을 고치지 않는다', async () => {
        const event = { type: 'drop', target: document.createElement('div'), dataTransfer: { files: [new File([CERT], 'cert.pem')] } };

        await expect(readPemFileHandler({ params: { field: 'live_cert_pem', disabled: true } }, { event })).resolves.toBe(false);

        expect(setLocal).not.toHaveBeenCalled();
    });

    // @scenario file=cancelled
    // @effects pem_file_ignores_cancelled_pick
    it('파일을 고르지 않고 닫으면 아무것도 하지 않는다', async () => {
        const input = document.createElement('input');
        input.type = 'file';

        await expect(readPemFileHandler(certAction, { event: { target: input } })).resolves.toBe(false);

        expect(setLocal).not.toHaveBeenCalled();
        expect(dispatch).not.toHaveBeenCalled();
    });
});
