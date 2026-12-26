/**
 * 요청 실패 안내 — 통신 라이브러리의 영문 원문이 화면에 나오지 않는다.
 *
 * 회귀 배경: 파일 올리기·순서 바꾸기·본인인증 시작 중 연결이 끊기거나 서버가 거절하면 「Network Error」·
 * 「Request failed with status code 422」가 그대로 보였다.
 */
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { requestErrorMessage } from '../requestErrorMessage';

const GUIDE = '요청을 보내지 못했습니다.';
const axiosLike = (message: string, extra: object = {}) => Object.assign(new Error(message), { isAxiosError: true, ...extra });

const files = (dir: string): string[] =>
  readdirSync(dir).flatMap((name) => {
    if (name === '__tests__') return [];
    const path = join(dir, name);
    return statSync(path).isDirectory() ? files(path) : /\.tsx?$/.test(name) ? [path] : [];
  });

describe('requestErrorMessage', () => {
  let original: unknown;

  beforeEach(() => {
    original = (window as any).G7Core;
    (window as any).G7Core = { t: (key: string) => (key === 'core.errors.network_request_failed' ? GUIDE : key) };
  });
  afterEach(() => {
    (window as any).G7Core = original;
  });

  // @scenario error=network
  // @scenario error=server_message
  // @scenario error=no_body_response
  // @scenario error=thrown_message
  // @effects request_failure_text_is_translated
  it.each([
    ['연결 끊김', axiosLike('Network Error', { code: 'ERR_NETWORK' }), GUIDE],
    ['시간 초과', axiosLike('timeout exceeded', { code: 'ECONNABORTED' }), GUIDE],
    ['fetch 실패', new TypeError('Failed to fetch'), GUIDE],
    ['서버 문구', axiosLike('Request failed with status code 422', { response: { data: { message: '형식이 다릅니다.' } } }), '형식이 다릅니다.'],
    ['문구 없는 502', axiosLike('Request failed with status code 502', { response: { data: '' } }), '기본 문구'],
    ['우리가 던진 문구', new Error('이미 번역된 문구'), '이미 번역된 문구'],
    ['알 수 없는 값', null, '기본 문구'],
  ])('%s', (_name, error, expected) => {
    expect(requestErrorMessage(error, '기본 문구')).toBe(expected);
  });

  // @scenario error=network
  // @effects untranslated_guide_falls_back_to_default_text
  it('공용 안내가 번역되지 않으면 기본 문구를 쓴다', () => {
    (window as any).G7Core = { t: (key: string) => key };
    expect(requestErrorMessage(new TypeError('Failed to fetch'), '기본 문구')).toBe('기본 문구');
  });

  // @effects screens_do_not_pick_error_message_directly
  it('화면 코드가 error.message 와 기본 문구를 직접 고르지 않는다', () => {
    const offenders = files(resolve(__dirname, '../..')).filter((path) =>
      /instanceof Error \? err(or)?\.message : t\(/.test(readFileSync(path, 'utf8'))
    );
    expect(offenders).toEqual([]);
  });
});
