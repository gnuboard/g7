/**
 * FileUploader 첨부 설명 칸 (enableDescription)
 *
 * 게시판 「파일 설명」 설정이 켜진 화면은 첨부마다 한 줄 설명을 받는다. 설명은 업로드 요청에 싣지 않고, 저장 흐름이
 * 업로드 신호 결과의 `allFiles[i].description` 을 읽어 글 저장 본문(`attachment_descriptions`)에 싣는다.
 * 그래서 업로더는 대기 파일에 입력한 설명을 업로드가 끝난 첨부로 옮겨야 하고, 결과·변경 콜백의 각 항목에 설명을 실어야 한다.
 * 꺼진 업로더는 칸도 없고 결과 모양도 종전 그대로다(다른 첨부 화면 회귀 0).
 *
 * 효과 요약(마커 아님, 평문): description_field_hidden_when_disabled, result_shape_unchanged_when_disabled,
 *          initial_description_shown, pending_description_moves_to_uploaded, result_items_carry_description,
 *          existing_description_edit_reported, edited_description_survives_initial_files_resync, max_length_enforced
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, act, fireEvent, screen } from '@testing-library/react';
import { FileUploader } from '../FileUploader';
import type { Attachment } from '../FileUploader/types';

vi.mock('browser-image-compression', () => ({
  default: vi.fn((file: File) => Promise.resolve(file)),
}));

beforeEach(() => {
  const listeners = new Map<string, Set<Function>>();
  if (!(window as any).G7Core) {
    (window as any).G7Core = {};
  }
  const g7 = (window as any).G7Core;
  g7.componentEvent = {
    on: vi.fn((event: string, callback: Function) => {
      if (!listeners.has(event)) listeners.set(event, new Set());
      listeners.get(event)!.add(callback);
      return () => listeners.get(event)?.delete(callback);
    }),
    emit: vi.fn(async (event: string, data?: unknown) => {
      const results = [];
      for (const listener of listeners.get(event) ?? []) results.push(await listener(data));
      return results;
    }),
  };
  g7.createLogger = vi.fn(() => ({ log: vi.fn(), warn: vi.fn(), error: vi.fn() }));
  // 이름이 실린 문구는 「키:이름」 으로 돌려 항목별 칸을 이름으로 찾는다
  g7.t = vi.fn((key: string, params?: Record<string, unknown>) => (params?.name ? `${key}:${params.name}` : key));
  g7.toast = { success: vi.fn(), error: vi.fn() };
  URL.createObjectURL = vi.fn(() => 'blob:local');
  URL.revokeObjectURL = vi.fn();
});

afterEach(() => {
  delete (window as any).G7Core.api;
});

const ENDPOINTS = { upload: '/api/attachments', delete: '/api/attachments/:id', reorder: '' };
const NO_ROLES: number[] = [];

/** 서버가 돌려주는 첨부 — 업로드 요청에 설명을 싣지 않으므로 응답에도 설명이 없다 */
function serverAttachment(name: string, id: number): Attachment {
  return {
    id,
    hash: `h${id}`,
    original_filename: name,
    mime_type: 'application/pdf',
    size: 10,
    size_formatted: '10 B',
    download_url: `/api/attachments/h${id}`,
    order: id,
    is_image: false,
  };
}

function asFileList(files: File[]): FileList {
  const list: Record<string | number, unknown> = { length: files.length, item: (i: number) => files[i] };
  files.forEach((f, i) => { list[i] = f; });
  list[Symbol.iterator as unknown as string] = function* () { yield* files; };
  return list as unknown as FileList;
}

/** 업로드 대역 — 올린 파일 이름으로 첨부를 만들어 돌려주고, 요청 본문 키를 기록한다 */
function installUpload() {
  const sentKeys: string[][] = [];
  let seq = 0;
  (window as any).G7Core.api = {
    post: vi.fn((_url: string, form: FormData) => {
      sentKeys.push([...form.keys()]);
      const file = form.get('file') as File;
      return Promise.resolve({ success: true, data: serverAttachment(file.name, 200 + ++seq) });
    }),
    get: vi.fn(() => Promise.reject(new Error('not used'))),
    delete: vi.fn(() => Promise.resolve({})),
  };
  return { sentKeys };
}

/** 기본 업로더 두 벌의 변경 콜백 인자 차이(사용자: { target: { files } }, 관리자: 배열)를 흡수한다 */
function filesOf(arg: unknown): Array<Record<string, unknown>> {
  if (Array.isArray(arg)) return arg as Array<Record<string, unknown>>;
  return ((arg as { target?: { files?: unknown[] } })?.target?.files ?? []) as Array<Record<string, unknown>>;
}

function descriptionInputs(container: HTMLElement): HTMLInputElement[] {
  return [...container.querySelectorAll<HTMLInputElement>('input[data-uploader-field="description"]')];
}

async function pickFiles(container: HTMLElement, files: File[]) {
  const input = container.querySelector('input[type="file"]') as HTMLInputElement;
  await act(async () => {
    fireEvent.change(input, { target: { files: asFileList(files) } });
  });
}

async function emitUpload(event: string) {
  let results: any[] = [];
  await act(async () => {
    results = await (window as any).G7Core.componentEvent.emit(event);
  });
  return results[0];
}

describe('[case:file-uploader-description] FileUploader 첨부 설명 칸', () => {
  /**
   * @scenario enable_description=false, source=initial_files
   * @effects description_field_hidden_when_disabled, result_shape_unchanged_when_disabled
   */
  it('꺼져 있으면 설명 칸이 없고, 변경 콜백·업로드 결과 모양이 종전 그대로다', async () => {
    installUpload();
    const existing = serverAttachment('old.pdf', 1);
    const initialFiles = [existing];
    const onFilesChange = vi.fn();
    const { container } = render(
      <FileUploader
        collection="t"
        maxFiles={5}
        autoUpload={false}
        roleIds={NO_ROLES}
        initialFiles={initialFiles}
        uploadTriggerEvent="upload:desc_off"
        apiEndpoints={ENDPOINTS}
        onFilesChange={onFilesChange}
      />
    );

    expect(descriptionInputs(container)).toHaveLength(0);

    await pickFiles(container, [new File(['a'], 'new.pdf', { type: 'application/pdf' })]);
    expect(descriptionInputs(container)).toHaveLength(0);
    const pending = filesOf(onFilesChange.mock.calls.at(-1)?.[0]);
    expect(pending).toHaveLength(1);
    expect('description' in pending[0]).toBe(false);

    const result = await emitUpload('upload:desc_off');
    expect(result.failedCount).toBe(0);
    expect(result.uploadedAttachments).toEqual([serverAttachment('new.pdf', 201)]);
    expect('description' in result.uploadedAttachments[0]).toBe(false);
    expect(result.existingFiles).toEqual([existing]);
    expect(result.allFiles.map((f: Attachment) => f.id)).toEqual([1, 201]);
    expect(result.allFiles.some((f: Attachment) => 'description' in f)).toBe(false);
  });

  /**
   * @scenario enable_description=true, source=initial_files
   * @effects initial_description_shown, max_length_enforced
   */
  it('켜지면 기존 첨부마다 칸이 있고 initialFiles 의 설명이 처음 값이다 — 글자 수 상한·안내 문구를 따른다', () => {
    const initialFiles = [{ ...serverAttachment('old.pdf', 1), description: '기존 설명' }, serverAttachment('plain.pdf', 2)];
    const { container, rerender } = render(
      <FileUploader
        collection="t"
        maxFiles={5}
        autoUpload={false}
        roleIds={NO_ROLES}
        initialFiles={initialFiles}
        apiEndpoints={ENDPOINTS}
        enableDescription
        descriptionMaxLength={10}
      />
    );

    const inputs = descriptionInputs(container);
    expect(inputs).toHaveLength(2);
    const first = screen.getByLabelText('attachment.description_label:old.pdf') as HTMLInputElement;
    expect(first.value).toBe('기존 설명');
    expect(first.maxLength).toBe(10);
    expect(first.placeholder).toBe('attachment.description_placeholder');
    expect((screen.getByLabelText('attachment.description_label:plain.pdf') as HTMLInputElement).value).toBe('');

    // 상한을 넘는 값은 상한까지만 받는다(붙여넣기·자동 입력도)
    act(() => {
      fireEvent.change(first, { target: { value: '0123456789ABCDEF' } });
    });
    expect((screen.getByLabelText('attachment.description_label:old.pdf') as HTMLInputElement).value).toBe('0123456789');

    rerender(
      <FileUploader
        collection="t"
        maxFiles={5}
        autoUpload={false}
        roleIds={NO_ROLES}
        initialFiles={initialFiles}
        apiEndpoints={ENDPOINTS}
        enableDescription
        descriptionPlaceholder="설명을 적어 주세요"
      />
    );
    expect((screen.getByLabelText('attachment.description_label:plain.pdf') as HTMLInputElement).placeholder).toBe('설명을 적어 주세요');
  });

  /**
   * @scenario enable_description=true, source=pending_then_uploaded
   * @effects pending_description_moves_to_uploaded, result_items_carry_description
   */
  it('대기 파일에 적은 설명은 업로드 뒤 그 첨부로 옮겨지고, 결과의 각 항목에 설명이 실린다(업로드 요청에는 싣지 않는다)', async () => {
    const { sentKeys } = installUpload();
    const initialFiles = [{ ...serverAttachment('old.pdf', 1), description: '기존 설명' }, serverAttachment('plain.pdf', 2)];
    const onFilesChange = vi.fn();
    const onUploadComplete = vi.fn();
    const { container } = render(
      <FileUploader
        collection="t"
        maxFiles={5}
        autoUpload={false}
        roleIds={NO_ROLES}
        initialFiles={initialFiles}
        uploadTriggerEvent="upload:desc_on"
        apiEndpoints={ENDPOINTS}
        enableDescription
        onFilesChange={onFilesChange}
        onUploadComplete={onUploadComplete}
      />
    );

    await pickFiles(container, [new File(['a'], 'new.pdf', { type: 'application/pdf' })]);
    const pendingInput = screen.getByLabelText('attachment.description_label:new.pdf') as HTMLInputElement;
    expect(pendingInput.value).toBe('');

    act(() => {
      fireEvent.change(pendingInput, { target: { value: '  새 파일 설명 ' } });
    });
    // 변경 콜백의 대기 파일 항목에 정리한 설명이 실린다
    const reported = filesOf(onFilesChange.mock.calls.at(-1)?.[0]);
    expect(reported).toHaveLength(1);
    expect(reported[0].description).toBe('새 파일 설명');

    const result = await emitUpload('upload:desc_on');
    expect(result.failedCount).toBe(0);
    expect(sentKeys[0]).not.toContain('description');

    expect(result.uploadedAttachments).toHaveLength(1);
    expect(result.uploadedAttachments[0]).toMatchObject({ id: 201, description: '새 파일 설명' });
    expect(onUploadComplete.mock.calls[0][0][0]).toMatchObject({ id: 201, description: '새 파일 설명' });
    expect(result.existingFiles.map((f: Attachment) => [f.id, f.description])).toEqual([[1, '기존 설명'], [2, null]]);
    expect(result.allFiles.map((f: Attachment) => [f.id, f.description])).toEqual([
      [1, '기존 설명'],
      [2, null],
      [201, '새 파일 설명'],
    ]);

    // 업로드가 끝나 기존 첨부가 된 항목의 칸에 같은 설명이 남는다
    expect((screen.getByLabelText('attachment.description_label:new.pdf') as HTMLInputElement).value).toBe('새 파일 설명');
  });

  /**
   * @scenario enable_description=true, source=existing_edit
   * @effects existing_description_edit_reported, edited_description_survives_initial_files_resync
   */
  it('기존 첨부 설명을 고치면 변경 콜백이 불리고, 부모가 initialFiles 를 다시 넘겨도 고친 값이 남아 결과에 실린다', async () => {
    installUpload();
    const first = [{ ...serverAttachment('old.pdf', 1), description: '기존 설명' }];
    const onFilesChange = vi.fn();
    const props = {
      collection: 't',
      maxFiles: 5,
      autoUpload: false,
      roleIds: NO_ROLES,
      uploadTriggerEvent: 'upload:desc_edit',
      apiEndpoints: ENDPOINTS,
      enableDescription: true,
      onFilesChange,
    };
    const { rerender } = render(<FileUploader {...props} initialFiles={first} />);

    act(() => {
      fireEvent.change(screen.getByLabelText('attachment.description_label:old.pdf'), { target: { value: '고친 설명' } });
    });
    // 대기 파일이 없어도 「변경 있음」을 알린다
    expect(onFilesChange).toHaveBeenCalled();
    expect(filesOf(onFilesChange.mock.calls.at(-1)?.[0])).toEqual([]);

    // 부모가 같은 첨부를 담은 새 목록(서버 값)을 다시 넘긴다 — 다른 첨부가 늘어 동기화가 돈다
    const second = [{ ...serverAttachment('old.pdf', 1), description: '기존 설명' }, serverAttachment('more.pdf', 3)];
    rerender(<FileUploader {...props} initialFiles={second} />);
    expect((screen.getByLabelText('attachment.description_label:old.pdf') as HTMLInputElement).value).toBe('고친 설명');

    // 지우면 null 로 나간다
    act(() => {
      fireEvent.change(screen.getByLabelText('attachment.description_label:more.pdf'), { target: { value: '   ' } });
    });

    const result = await emitUpload('upload:desc_edit');
    expect(result.allFiles.map((f: Attachment) => [f.id, f.description])).toEqual([[1, '고친 설명'], [3, null]]);
    expect(result.existingFiles.map((f: Attachment) => [f.id, f.description])).toEqual([[1, '고친 설명'], [3, null]]);
    expect(result.uploadedAttachments).toEqual([]);
  });

  /**
   * 관리자 업로더만의 잠금 — `disabled` 면 설명 칸도 입력을 받지 않는다(CHANGELOG 「업로더가 잠기면 설명 칸도 잠깁니다」).
   *
   * @scenario enable_description=true, source=initial_files
   * @effects description_field_locked_when_uploader_disabled
   */
  it('업로더가 disabled 면 설명 칸도 잠긴다', () => {
    const initialFiles = [{ ...serverAttachment('old.pdf', 1), description: '기존 설명' }];
    const { container } = render(
      <FileUploader
        collection="t"
        maxFiles={5}
        autoUpload={false}
        roleIds={NO_ROLES}
        initialFiles={initialFiles}
        apiEndpoints={ENDPOINTS}
        enableDescription
        disabled
      />
    );

    const inputs = descriptionInputs(container);
    expect(inputs).toHaveLength(1);
    expect(inputs[0].disabled).toBe(true);
    expect(inputs[0].value).toBe('기존 설명');
  });
});
