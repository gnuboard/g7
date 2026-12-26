/**
 * FileUploader(사용자): 저장된 첨부를 지울 때 화면이 넘긴 헤더를 함께 보낸다
 *
 * 비회원은 로그인 대신 비밀번호 확인 토큰으로 본인임을 증명한다. 글 수정 화면이 그 토큰을 헤더로 넘기지 않으면 자기 글의
 * 추가 항목 파일을 지울 수 없어, 한 개만 받는 항목의 사진을 바꿀 길이 없다.
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { act, renderHook } from '@testing-library/react';

import type { Attachment } from '../FileUploader/types';
import { useFileUploader } from '../FileUploader/useFileUploader';
import { resolveApiEndpoints } from '../FileUploader/utils';

const SAVED = [{ id: 7, hash: 'abcdefabcdef', original_filename: 'a.jpg' }] as unknown as Attachment[];
const ENDPOINTS = resolveApiEndpoints({ upload: '/api/x', delete: '/api/x/:id' });
const NO_ROLES: number[] = [];

beforeEach(() => {
  if (!(window as any).G7Core) {
    (window as any).G7Core = {};
  }
  const g7 = (window as any).G7Core;
  const listeners = new Map<string, Set<Function>>();
  g7.componentEvent = {
    on: vi.fn((event: string, cb: Function) => {
      if (!listeners.has(event)) listeners.set(event, new Set());
      listeners.get(event)!.add(cb);
      return () => listeners.get(event)?.delete(cb);
    }),
    emit: vi.fn(async (event: string) => {
      const results = [];
      for (const cb of listeners.get(event) ?? []) results.push(await cb());
      return results;
    }),
  };
  g7.t = vi.fn((key: string) => key);
  g7.toast = { success: vi.fn(), error: vi.fn() };
  g7.api = {
    post: vi.fn().mockResolvedValue({ data: { id: 1 } }),
    patch: vi.fn(),
    delete: vi.fn(),
    get: vi.fn(() => { throw new Error('test: skip auth image'); }),
  };
  URL.createObjectURL = vi.fn(() => 'blob:x');
  URL.revokeObjectURL = vi.fn();
});

afterEach(() => {
  delete (window as any).G7Core.api;
});

/**
 * 저장된 파일 하나를 지우고 삭제 요청의 인자를 돌려준다.
 *
 * @param deleteHeaders 화면이 넘긴 헤더
 * @return 삭제 요청 인자
 */
async function removeSaved(deleteHeaders?: Record<string, string>): Promise<unknown[]> {
  const { result } = renderHook(() =>
    useFileUploader({
      collection: 'post_field_photo', maxFiles: 1, maxSize: 10, maxConcurrentUploads: 1, accept: '.jpg', roleIds: NO_ROLES,
      autoUpload: false, initialFiles: SAVED, endpoints: ENDPOINTS, confirmBeforeRemove: false, deleteHeaders,
    } as any)
  );
  await act(async () => {
    await (result.current as any).handleRemove(SAVED[0]);
  });

  return (window as any).G7Core.api.delete.mock.calls[0];
}

describe('FileUploader deleteHeaders', () => {
  // @scenario case=guest_edit
  // @effects guest_replaces_field_file_after_password
  it('확인 토큰을 삭제 요청의 헤더로 보내고 주소에는 싣지 않는다', async () => {
    expect(await removeSaved({ 'X-Board-Post-Verify-Token': 'tk1' })).toEqual(['/api/x/7', { headers: { 'X-Board-Post-Verify-Token': 'tk1' } }]);
  });

  // @scenario case=member_edit
  // @effects field_files_replaced_on_edit
  it('헤더가 없거나 비어 있으면 종전과 같은 요청을 보낸다', async () => {
    expect(await removeSaved()).toEqual(['/api/x/7']);
    (window as any).G7Core.api.delete.mockClear();
    expect(await removeSaved({ 'X-Board-Post-Verify-Token': '' })).toEqual(['/api/x/7']);
  });
});
