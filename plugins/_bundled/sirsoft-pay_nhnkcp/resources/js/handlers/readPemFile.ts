// e2e:allow 파일 선택은 라이브 인증 자료가 필요한 화면이라 핸들러·실제 엔진 Vitest 로 잠근다
/* eslint-disable @typescript-eslint/no-explicit-any */
import { translateNhnkcp } from '../translate';

/** 읽을 PEM 파일 크기 상한 (서버 `KcpCredentialService::MAX_PEM_BYTES` 와 같다) */
export const MAX_PEM_BYTES = 65536;

/** 이 핸들러가 채울 수 있는 설정 칸 — 칸마다 받는 PEM 종류가 정해져 있다 */
const FIELD_KINDS: Record<string, 'cert' | 'key'> = {
    live_cert_pem: 'cert',
    live_private_key_pem: 'key',
};

/**
 * 오류 토스트를 띄웁니다.
 *
 * @param key 번역 키 (플러그인 네임스페이스 이하)
 * @param fallback 번역 엔진이 없을 때 쓸 문구
 */
function toastError(key: string, fallback: string): void {
    void (window as any).G7Core?.dispatch?.({
        handler: 'toast',
        params: { type: 'error', message: translateNhnkcp(key, fallback) },
    });
}

/**
 * 파일 내용을 UTF-8 글자로 읽습니다 — `Blob.text()` 가 없는 브라우저는 FileReader 로 읽는다.
 *
 * @param file 파일
 * @returns 글자
 */
function readBlobText(file: Blob): Promise<string> {
    if (typeof (file as Blob & { text?: unknown }).text === 'function') {
        return file.text();
    }

    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(typeof reader.result === 'string' ? reader.result : '');
        reader.onerror = () => reject(reader.error);
        reader.readAsText(file, 'utf-8');
    });
}

/**
 * 칸에 맞지 않는 PEM 인지 판정해 알릴 문구를 고릅니다.
 *
 * 인증서 칸은 암호화하지 않고 저장하므로 개인키가 섞인 파일을 인증서 칸에 넣지 않는다.
 *
 * @param text 파일 글자
 * @param kind 칸이 받는 종류
 * @returns 문제가 있으면 [번역 키, 대체 문구], 없으면 null
 */
function pemProblem(text: string, kind: 'cert' | 'key'): [string, string] | null {
    const hasCertificate = text.includes('-----BEGIN CERTIFICATE-----');
    const hasPrivateKey = /-----BEGIN [A-Z ]*PRIVATE KEY-----/.test(text);

    if (kind === 'cert') {
        if (hasPrivateKey) {
            return ['settings.pem_file_private_key_in_cert', '개인키가 들어 있는 파일입니다. 서비스 인증서 파일을 고르세요.'];
        }

        return hasCertificate ? null : ['settings.pem_file_not_certificate', '서비스 인증서 파일이 아닙니다.'];
    }

    return hasPrivateKey && ! hasCertificate ? null : ['settings.pem_file_not_private_key', '개인키 파일이 아닙니다.'];
}

/**
 * 고르거나 끌어다 놓은 PEM 파일을 브라우저에서 글자로 읽어 설정 칸에 넣습니다.
 *
 * 파일은 서버로 보내지 않는다. 칸에 넣은 뒤의 검사·암호화는 기존 설정 저장 경로가 맡고, 칸은 그대로 고칠 수 있다.
 * `dragover` 는 놓을 수 있게 엔진이 기본 동작을 막도록 걸어 둔 것이라 여기서는 할 일이 없다.
 *
 * @param action `{ params: { field, disabled? } }` — field 는 채울 설정 칸, disabled 면 읽기 전용
 * @param context 엔진 문맥 (change·drop·dragover 이벤트)
 * @returns 칸을 채웠으면 true
 */
export async function readPemFileHandler(action: any, context?: any): Promise<boolean> {
    const field = String(action?.params?.field ?? '');
    const kind = FIELD_KINDS[field];
    const event = context?.event;

    if (event?.type === 'dragover') {
        return false;
    }

    // 브라우저는 drop 이벤트가 끝나면 파일 목록을 비운다 — 첫 await 전에 집는다
    const isDrop = event?.type === 'drop';
    const input = isDrop ? undefined : event?.target as HTMLInputElement | undefined;
    const file = isDrop ? event.dataTransfer?.files?.[0] : input?.files?.[0];

    if (! kind || ! file || action?.params?.disabled === true) {
        return false;
    }

    try {
        if (file.size > MAX_PEM_BYTES) {
            toastError('settings.pem_file_too_large', '파일이 너무 큽니다.');

            return false;
        }

        const text = (await readBlobText(file)).replace(/^﻿/, '').replace(/\r\n?/g, '\n');
        const problem = pemProblem(text, kind);

        if (problem) {
            toastError(problem[0], problem[1]);

            return false;
        }

        (window as any).G7Core?.state?.setLocal?.({
            [`form.${field}`]: text,
            hasChanges: true,
            [`pemFiles.${field}`]: file.name,
        });

        return true;
    } catch {
        toastError('settings.pem_file_read_failed', '파일을 읽지 못했습니다.');

        return false;
    } finally {
        // 같은 파일을 다시 고를 수 있게 하고, 고른 파일을 입력칸에 남기지 않는다.
        // 놓은 자리는 글자 칸일 수 있어 비우지 않는다
        if (input) {
            input.value = '';
        }
    }
}
