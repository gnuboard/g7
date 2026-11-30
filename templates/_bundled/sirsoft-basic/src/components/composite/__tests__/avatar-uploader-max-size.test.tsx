/**
 * @file avatar-uploader-max-size.test.tsx
 * @description 아바타 업로더 — 용량 상한을 사이트 설정(KB)으로 받고, 업로드 권한이 없으면 지우기만 남긴다
 *
 * 종전에는 화면이 5MB(`maxSize = 5`), 서버가 2MB 로 따로 막아 2~5MB 사진은 화면을 통과한 뒤 서버에서 422 로 거절됐다.
 * 이제 `maxSizeKb`(기본 2048 = 서버 기본값, 레이아웃은 `member.avatar_max_size_kb` 를 넘김)로 요청 전에 막고, 문구는
 * 사람 단위(512KB, 2MB)로 보인다. `canUpload` 가 false(본인 응답 `can_upload_avatar`)면 올리기·바꾸기 단추와 파일 칸을
 * 두지 않고 지우기 단추만 남긴다(지우기는 권한 없이 된다).
 *
 * 시나리오 원장: tests/scenarios/avatar-uploader-max-size.yaml (축 case 하나로 각 시험을 가리킨다)
 */
import { describe, it, expect, vi, beforeAll, beforeEach, afterAll } from 'vitest';
import { render, fireEvent, waitFor, screen } from '@testing-library/react';
import type * as UploaderModule from '../AvatarUploader';

let mod: typeof UploaderModule;

const MESSAGES: Record<string, string> = {
  'mypage.profile.avatar_too_large': '프로필 이미지는 {{size}} 이하여야 합니다.',
  'mypage.profile.register_avatar': '이미지 등록',
  'common.change': '변경',
  'common.delete': '삭제',
};

const g7 = {
  api: { post: vi.fn(), delete: vi.fn() },
  t: (key: string, params?: Record<string, string | number>) =>
    (MESSAGES[key] ?? key).replace(/\{\{(\w+)\}\}/g, (_m, name) => String(params?.[name] ?? '')),
  toast: { success: vi.fn(), error: vi.fn() },
  dataSource: { refetch: vi.fn() },
  dispatch: vi.fn(),
};

/**
 * 주어진 크기의 이미지 파일을 만듭니다.
 *
 * @param bytes 바이트 수
 * @returns 파일
 */
function imageOf(bytes: number): File {
  const file = new File(['x'], 'photo.png', { type: 'image/png' });
  Object.defineProperty(file, 'size', { value: bytes });
  return file;
}

/**
 * 업로더를 그리고 파일을 고릅니다.
 *
 * @param bytes 고를 파일 크기
 * @param props 업로더 속성
 * @returns 렌더 결과
 */
function choose(bytes: number, props: Record<string, unknown> = {}) {
  const utils = render(<mod.AvatarUploader confirmUpload={false} {...props} />);
  const input = utils.container.querySelector('input[type="file"]') as HTMLInputElement;
  fireEvent.change(input, { target: { files: [imageOf(bytes)] } });
  return utils;
}

describe('AvatarUploader — 용량 상한(KB)과 업로드 권한', () => {
  beforeAll(async () => {
    (window as any).G7Core = g7;
    mod = await import('../AvatarUploader');
  });

  afterAll(() => {
    delete (window as any).G7Core;
  });

  beforeEach(() => {
    vi.clearAllMocks();
    g7.api.post.mockResolvedValue({ data: { avatar: '/storage/new.png' } });
    g7.api.delete.mockResolvedValue({ success: true });
  });

  // @scenario case=limit_512_blocks_600kb
  // @effects avatar_client_size_limit_matches_server
  it('상한 512KB 에서 600KB 사진은 요청 없이 막고 「512KB 이하」 문구를 보인다', () => {
    const { container } = choose(600 * 1024, { maxSizeKb: 512 });

    expect(g7.api.post).not.toHaveBeenCalled();
    expect(g7.toast.error).toHaveBeenCalledWith('프로필 이미지는 512KB 이하여야 합니다.');
    expect(container.textContent).toContain('프로필 이미지는 512KB 이하여야 합니다.');
  });

  // @scenario case=default_2048
  // @effects avatar_client_size_limit_matches_server
  it('상한을 넘기지 않으면 기본 2048KB — 2.5MB 는 막고(「2MB 이하」) 1.5MB 는 올린다', async () => {
    choose(2.5 * 1024 * 1024);
    expect(g7.api.post).not.toHaveBeenCalled();
    expect(g7.toast.error).toHaveBeenCalledWith('프로필 이미지는 2MB 이하여야 합니다.');

    choose(1.5 * 1024 * 1024);
    await waitFor(() => expect(g7.api.post).toHaveBeenCalledTimes(1));
  });

  // @scenario case=string_limit
  // @effects avatar_client_size_limit_matches_server
  it('바인딩 결과인 숫자 문자열도 받는다 — "1024" 면 1MB 를 넘는 사진을 막는다', () => {
    choose(1024 * 1024 + 1, { maxSizeKb: '1024' });

    expect(g7.api.post).not.toHaveBeenCalled();
    expect(g7.toast.error).toHaveBeenCalledWith('프로필 이미지는 1MB 이하여야 합니다.');
  });

  // @scenario case=exact_limit_passes
  // @effects avatar_client_size_limit_matches_server
  it('상한과 정확히 같은 크기는 통과한다', async () => {
    choose(512 * 1024, { maxSizeKb: 512 });

    await waitFor(() => expect(g7.api.post).toHaveBeenCalledTimes(1));
  });

  // @scenario case=format_units
  // @effects avatar_client_size_limit_matches_server
  it('사람 단위 표기 — 1024 이상은 MB(소수 첫째 자리), 아래는 KB', () => {
    expect(mod.formatAvatarSizeLimit(512)).toBe('512KB');
    expect(mod.formatAvatarSizeLimit(64)).toBe('64KB');
    expect(mod.formatAvatarSizeLimit(1024)).toBe('1MB');
    expect(mod.formatAvatarSizeLimit(2048)).toBe('2MB');
    expect(mod.formatAvatarSizeLimit(1536)).toBe('1.5MB');
    expect(mod.formatAvatarSizeLimit(10240)).toBe('10MB');
  });

  // @scenario case=resolve_limit
  // @effects avatar_client_size_limit_matches_server
  it('상한 정하기 — 쓸 수 없는 값이면 기본 2048, 옛 MB prop 은 maxSizeKb 가 없을 때만', () => {
    expect(mod.resolveAvatarMaxSizeKb(undefined, undefined)).toBe(2048);
    expect(mod.resolveAvatarMaxSizeKb('', undefined)).toBe(2048);
    expect(mod.resolveAvatarMaxSizeKb('abc', undefined)).toBe(2048);
    expect(mod.resolveAvatarMaxSizeKb(0, undefined)).toBe(2048);
    expect(mod.resolveAvatarMaxSizeKb(undefined, 5)).toBe(5120);
    expect(mod.resolveAvatarMaxSizeKb(512, 5)).toBe(512);
  });

  // @scenario case=no_permission_with_photo
  // @effects avatar_upload_hidden_without_permission
  it('canUpload 가 false 면 사진이 있어도 파일 칸·변경 단추가 없고 삭제 단추만 있다', () => {
    const { container } = render(<mod.AvatarUploader src="/storage/me.png" canUpload={false} />);

    expect(container.querySelector('input[type="file"]')).toBeNull();
    expect(screen.queryByText('변경')).toBeNull();
    expect(screen.getByRole('button', { name: /삭제/ })).toBeTruthy();
  });

  // @scenario case=no_permission_without_photo
  // @effects avatar_upload_hidden_without_permission
  it('canUpload 가 false 이고 사진이 없으면 등록 단추도 없다', () => {
    const { container } = render(<mod.AvatarUploader canUpload={false} />);

    expect(container.querySelector('input[type="file"]')).toBeNull();
    expect(screen.queryByText('이미지 등록')).toBeNull();
  });

  // @scenario case=default_permission
  // @effects avatar_upload_hidden_without_permission
  it('canUpload 기본값(true)은 종전처럼 등록 단추와 파일 칸이 있다', () => {
    const { container } = render(<mod.AvatarUploader />);

    expect(container.querySelector('input[type="file"]')).not.toBeNull();
    expect(screen.getByText('이미지 등록')).toBeTruthy();
  });

  // @scenario case=no_permission_delete_works
  // @effects avatar_upload_hidden_without_permission
  it('canUpload 가 false 여도 삭제는 된다(DELETE 요청)', async () => {
    render(<mod.AvatarUploader src="/storage/me.png" canUpload={false} confirmDelete={false} />);

    fireEvent.click(screen.getByRole('button', { name: /삭제/ }));

    await waitFor(() => expect(g7.api.delete).toHaveBeenCalledWith('/api/me/avatar'));
  });
});
