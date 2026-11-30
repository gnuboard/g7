/**
 * @file profile-visibility-toggle.test.tsx
 * @description 마이페이지 정보 수정 「내 프로필 공개」 토글 (코어 7.2.2)
 *
 * 토글(`profile-public-toggle`)은 폼 상태 `profileEditForm.profile_public`(본인 응답을 initLocal 로 복사)을 뒤집는다.
 * 운영자가 둔 재변경 기간 안이면(`profile_public_next_changeable_at` 이 미래) 토글이 잠기고(disabled + 흐림 + cursor-not-allowed)
 * 「:date 이후에 바꿀 수 있습니다」를 보인다. 저장 본문(PUT /api/me)에는 받은 값과 다를 때만 `profile_public` 을 싣는다 —
 * 기간 중에는 서버가 바뀐 값만 422 로 거절하므로, 다른 칸만 고친 저장이 공개 여부 때문에 막히지 않는다.
 * 서버 422 `errors.profile_public` 은 토글 아래에 뜬다. 보기 화면(_view)은 「내 프로필 공개: 공개/비공개」 한 줄이다.
 *
 * 실제 화면과 같은 경로를 탄다(화면 computed 그대로, include 자리에 공용 항목 조각을 끼워 엔진으로 그림).
 *
 * @vitest-environment jsdom
 * 시나리오 원장: tests/scenarios/profile-visibility-toggle.yaml (축 case 하나로 각 시험을 가리킨다)
 */

import React from 'react';
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { fireEvent, waitFor } from '@testing-library/react';
import { createLayoutTest } from '@/core/template-engine/__tests__/utils/layoutTestUtils';
import { ComponentRegistry } from '@/core/template-engine/ComponentRegistry';

import editLayout from '../../layouts/mypage/profile-edit.json';
import editPartial from '../../layouts/partials/mypage/profile/_edit.json';
import viewPartial from '../../layouts/partials/mypage/profile/_view.json';
import memberFields from '../../layouts/partials/member/_member_fields.json';
import koMypage from '../../lang/partial/ko/mypage.json';
import koMember from '../../lang/partial/ko/member.json';

/** DOM 에 넘길 속성 */
const PASS_PROPS = ['id', 'className', 'role', 'type', 'name', 'href', 'disabled', 'readOnly', 'aria-label', 'aria-checked', 'aria-labelledby', 'data-testid', 'onClick', 'onChange'];

/**
 * 태그 하나를 그리는 시험용 컴포넌트를 만듭니다.
 *
 * @param tag HTML 태그
 * @returns 컴포넌트
 */
function element(tag: string): React.FC<any> {
  return (props: any) => {
    const dom: Record<string, unknown> = {};
    for (const key of PASS_PROPS) {
      if (props[key] !== undefined) dom[key] = typeof props[key] === 'boolean' && key.startsWith('aria-') ? String(props[key]) : props[key];
    }
    if (tag === 'input' || tag === 'textarea') {
      return React.createElement(tag, { ...dom, defaultValue: props.value ?? '' });
    }
    if (tag === 'select') {
      return <select {...dom} />;
    }
    if (tag === 'form') {
      return (
        <form {...dom} onSubmit={(e) => { e.preventDefault(); props.onSubmit?.(e); }}>{props.children}</form>
      );
    }
    return React.createElement(tag, dom, props.children ?? props.text);
  };
}

/** 업로더 대역 — 레이아웃이 넘긴 상한·권한 props 를 속성으로 드러낸다 */
function avatarUploaderStandIn(props: any): React.ReactElement {
  return <div data-testid="avatar-uploader" data-max-size-kb={String(props.maxSizeKb)} data-can-upload={String(props.canUpload)} />;
}

/**
 * 시험용 컴포넌트 레지스트리를 만듭니다.
 *
 * @returns 레지스트리
 */
function setupRegistry(): ComponentRegistry {
  const registry = ComponentRegistry.getInstance();
  const basic = (tag: string, name: string) => ({ component: element(tag), metadata: { name, type: 'basic' } });
  const none = (name: string) => ({ component: () => null, metadata: { name, type: 'basic' } });
  (registry as any).registry = {
    Div: basic('div', 'Div'),
    Span: basic('span', 'Span'),
    P: basic('p', 'P'),
    H2: basic('h2', 'H2'),
    H3: basic('h3', 'H3'),
    H4: basic('h4', 'H4'),
    Ul: basic('ul', 'Ul'),
    Li: basic('li', 'Li'),
    A: basic('a', 'A'),
    Hr: basic('hr', 'Hr'),
    Label: basic('label', 'Label'),
    Form: basic('form', 'Form'),
    Button: basic('button', 'Button'),
    Input: basic('input', 'Input'),
    Textarea: basic('textarea', 'Textarea'),
    Select: basic('select', 'Select'),
    Icon: none('Icon'),
    AvatarUploader: { component: avatarUploaderStandIn, metadata: { name: 'AvatarUploader', type: 'composite' } },
    MemberFieldInput: { component: (p: any) => <input type="text" name={p.name} defaultValue={p.value ?? ''} />, metadata: { name: 'MemberFieldInput', type: 'composite' } },
    Fragment: { component: ({ children }: { children?: React.ReactNode }) => <>{children}</>, metadata: { name: 'Fragment', type: 'layout' } },
  };
  return registry;
}

/**
 * include 자리(`partial` 노드)에 공용 항목 조각을 끼워 넣습니다.
 *
 * @param node 레이아웃 노드
 * @returns 조각을 끼워 넣은 노드
 */
function inlinePartials(node: any): any {
  if (Array.isArray(node)) return node.map(inlinePartials);
  if (!node || typeof node !== 'object') return node;
  if (typeof node.partial === 'string' && node.partial.startsWith('partials/member/_member_fields')) {
    const { meta, comment, ...fragment } = memberFields as any;
    return JSON.parse(JSON.stringify(fragment));
  }
  return Object.fromEntries(Object.entries(node).map(([key, value]) => [key, key === 'children' ? inlinePartials(value) : value]));
}

/** 본인 응답 기본값 */
const USER = {
  uuid: 'u-b', name: '김비공', nickname: 'kim', email: 'kim@example.test', status: 'active', custom_fields: {},
  profile_public: true, profile_public_next_changeable_at: null as string | null, can_upload_avatar: true,
};

const FIELDS = [
  { key: 'name', name: 'name', type: 'text', label: '이름', required: true, ui: { group: 'basic' }, renderer: 'builtin', owner: 'core', constraints: {} },
];

const fetchMock = vi.fn();

/**
 * fetch 응답 객체를 만듭니다.
 *
 * @param status HTTP 상태
 * @param body 응답 본문
 * @returns 응답
 */
function jsonResponse(status: number, body: unknown): Response {
  return { ok: status < 400, status, statusText: '', json: async () => body, headers: new Headers() } as unknown as Response;
}

/**
 * 정보 수정 폼을 그립니다 (재확인 통과 상태).
 *
 * @param user 본인 응답 덮어쓰기
 * @param settings 공개 회원 설정
 * @returns 레이아웃 시험 하네스
 */
async function renderEdit(user: Partial<typeof USER> = {}, settings: Record<string, unknown> = {}) {
  const me = { ...USER, ...user };
  const t = createLayoutTest(
    { version: '1.0.0', layout_name: 'mypage/profile-edit', computed: (editLayout as any).computed, components: [inlinePartials(editPartial)] } as any,
    {
      componentRegistry: setupRegistry(),
      translations: { mypage: koMypage, member: koMember },
      initialState: { _local: { isPasswordVerified: true, profileEditForm: { ...me } }, _global: { appConfig: { supportedLocales: ['ko', 'en'] }, settings: { member: settings } } },
      initialData: { user: { data: me }, profileFields: { data: { fields: FIELDS, fields_version: 'test' } }, $locale: 'ko', $templateId: 'test-template' },
    },
  );
  await t.render();
  globalThis.fetch = fetchMock as unknown as typeof fetch;
  return t;
}

/**
 * 토글 단추를 찾습니다.
 *
 * @returns 토글
 */
function toggle(): HTMLButtonElement {
  const el = document.querySelector('[data-testid="profile-public-toggle"]') as HTMLButtonElement | null;
  expect(el, '토글이 없다').not.toBeNull();
  return el as HTMLButtonElement;
}

/**
 * 저장을 누르고 PUT /api/me 본문을 돌려줍니다.
 *
 * @returns 저장 본문
 */
async function submitAndGetBody(): Promise<Record<string, unknown>> {
  fireEvent.submit(document.querySelector('form#profileEditForm, form')!);
  await waitFor(() => expect(fetchMock.mock.calls.some(([u]) => u === '/api/me')).toBe(true));
  const [, init] = fetchMock.mock.calls.find(([u]) => u === '/api/me')!;
  expect((init as RequestInit).method).toBe('PUT');
  return JSON.parse(String((init as RequestInit).body));
}

const FUTURE = new Date(Date.now() + 7 * 86400 * 1000).toISOString();
const PAST = new Date(Date.now() - 86400 * 1000).toISOString();

describe('sirsoft-basic 마이페이지 「내 프로필 공개」 토글', () => {
  beforeEach(() => {
    setupRegistry();
    fetchMock.mockReset();
    fetchMock.mockImplementation(async (url: string) => (String(url).includes('csrf') ? jsonResponse(204, {}) : jsonResponse(200, { success: true, data: {} })));
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  // @scenario case=public_renders_unlocked
  // @effects profile_public_toggle_flips_form_state
  it('공개 회원은 켜진 토글(aria-checked true, role switch)이고 잠기지 않는다', async () => {
    const t = await renderEdit();

    expect(toggle().getAttribute('role')).toBe('switch');
    expect(toggle().getAttribute('aria-checked')).toBe('true');
    expect(toggle().disabled).toBe(false);
    expect(toggle().className).toContain('cursor-pointer');
    expect(toggle().className).not.toContain('cursor-not-allowed');
    expect(document.getElementById('profile_public_locked')).toBeNull();
    expect(document.body.textContent).toContain(koMypage.profile.profile_public_label);
    expect(document.body.textContent).toContain(koMypage.profile.profile_public_description);

    t.cleanup();
  });

  // @scenario case=toggle_off_saves_false
  // @effects profile_public_toggle_flips_form_state, profile_public_payload_only_when_changed
  it('누르면 꺼지고(폼 상태 false) 저장 본문에 profile_public:false 가 실린다', async () => {
    const t = await renderEdit();

    fireEvent.click(toggle());
    await waitFor(() => expect(toggle().getAttribute('aria-checked')).toBe('false'));
    expect(t.getState()._local.profileEditForm.profile_public).toBe(false);

    const body = await submitAndGetBody();
    expect(body.profile_public).toBe(false);

    t.cleanup();
  });

  // @scenario case=untouched_omits_key
  // @effects profile_public_payload_only_when_changed
  it('토글을 건드리지 않은 저장은 본문에 profile_public 이 없다', async () => {
    const t = await renderEdit();

    const body = await submitAndGetBody();
    expect(body).not.toHaveProperty('profile_public');
    expect(body).toMatchObject({ name: '김비공' });

    t.cleanup();
  });

  // @scenario case=toggle_back_omits_key
  // @effects profile_public_payload_only_when_changed
  it('비공개 회원이 두 번 눌러 원래대로 돌리면 본문에 싣지 않고, 한 번 누르면 true 를 싣는다', async () => {
    const t = await renderEdit({ profile_public: false });
    expect(toggle().getAttribute('aria-checked')).toBe('false');

    fireEvent.click(toggle());
    await waitFor(() => expect(toggle().getAttribute('aria-checked')).toBe('true'));
    fireEvent.click(toggle());
    await waitFor(() => expect(toggle().getAttribute('aria-checked')).toBe('false'));
    expect(await submitAndGetBody()).not.toHaveProperty('profile_public');

    fetchMock.mockClear();
    fireEvent.click(toggle());
    await waitFor(() => expect(toggle().getAttribute('aria-checked')).toBe('true'));
    await waitFor(() => expect(document.querySelector('form')).not.toBeNull());
    expect((await submitAndGetBody()).profile_public).toBe(true);

    t.cleanup();
  });

  // @scenario case=locked_until_future
  // @effects profile_public_locked_during_interval
  it('재변경 기간 중이면 토글이 잠기고(disabled, 흐림, cursor-not-allowed) 바꿀 수 있는 날을 알린다', async () => {
    const t = await renderEdit({ profile_public_next_changeable_at: FUTURE });

    expect(toggle().disabled).toBe(true);
    expect(toggle().className).toContain('opacity-50');
    expect(toggle().className).toContain('cursor-not-allowed');
    const locked = document.getElementById('profile_public_locked');
    expect(locked).not.toBeNull();
    expect(locked!.textContent).toContain('이후에 바꿀 수 있습니다');
    expect(locked!.textContent).not.toContain('{{date}}');

    // 잠긴 토글은 눌러도 폼 상태가 바뀌지 않는다
    fireEvent.click(toggle());
    expect(t.getState()._local.profileEditForm.profile_public).toBe(true);

    t.cleanup();
  });

  // @scenario case=unlocked_after_past
  // @effects profile_public_locked_during_interval
  it('바꿀 수 있는 날이 지났으면 잠기지 않는다', async () => {
    const t = await renderEdit({ profile_public_next_changeable_at: PAST });

    expect(toggle().disabled).toBe(false);
    expect(document.getElementById('profile_public_locked')).toBeNull();

    t.cleanup();
  });

  // @scenario case=server_422_under_toggle
  // @effects profile_public_locked_during_interval
  it('서버가 422 errors.profile_public 로 거절하면 토글 아래에 문구가 뜬다', async () => {
    const MSG = '공개 설정은 2026-12-04 이후에 바꿀 수 있습니다';
    fetchMock.mockImplementation(async (url: string) => (String(url).includes('csrf')
      ? jsonResponse(204, {})
      : jsonResponse(422, { success: false, message: MSG, errors: { profile_public: [MSG] } })));
    const t = await renderEdit();

    fireEvent.click(toggle());
    await waitFor(() => expect(toggle().getAttribute('aria-checked')).toBe('false'));
    fireEvent.submit(document.querySelector('form')!);

    await waitFor(() => expect(document.getElementById('profile_public_error')?.textContent).toBe(MSG));
    expect(document.getElementById('profile_public_field')!.contains(document.getElementById('profile_public_error'))).toBe(true);
    // 칸에 속한 오류라 위쪽 상자(profileOrphanErrors)에는 다시 나오지 않는다
    expect(document.getElementById('profile_orphan_errors')).toBeNull();

    t.cleanup();
  });

  // @scenario case=uploader_receives_limit_and_permission
  // @effects avatar_client_size_limit_matches_server, avatar_upload_hidden_without_permission
  it('업로더에 사이트 용량 상한과 업로드 권한을 넘긴다(설정·권한 없으면 2048, true)', async () => {
    let t = await renderEdit({ can_upload_avatar: false }, { avatar_max_size_kb: 512 });
    let uploader = document.querySelector('[data-testid="avatar-uploader"]')!;
    expect(uploader.getAttribute('data-max-size-kb')).toBe('512');
    expect(uploader.getAttribute('data-can-upload')).toBe('false');
    t.cleanup();

    t = await renderEdit({ can_upload_avatar: undefined as unknown as boolean });
    uploader = document.querySelector('[data-testid="avatar-uploader"]')!;
    expect(uploader.getAttribute('data-max-size-kb')).toBe('2048');
    expect(uploader.getAttribute('data-can-upload')).toBe('true');
    t.cleanup();
  });
});

describe('sirsoft-basic 마이페이지 보기 화면 「내 프로필 공개」 한 줄', () => {
  beforeEach(() => {
    setupRegistry();
  });

  /**
   * 보기 화면을 그립니다.
   *
   * @param user 본인 응답 덮어쓰기
   * @returns 하네스
   */
  async function renderView(user: Partial<typeof USER>) {
    const me = { ...USER, ...user };
    const t = createLayoutTest(
      { version: '1.0.0', layout_name: 'mypage/profile', components: [inlinePartials(viewPartial)] } as any,
      {
        componentRegistry: setupRegistry(),
        translations: { mypage: koMypage, member: koMember },
        initialState: { _local: { profileEditForm: { ...me } }, _global: { settings: { member: { avatar_max_size_kb: 1024 } } } },
        initialData: { user: { data: me }, profileFields: { data: { fields: FIELDS } }, $locale: 'ko', $templateId: 'test-template' },
      },
    );
    await t.render();
    return t;
  }

  // @scenario case=view_line_on_off
  // @effects profile_public_toggle_flips_form_state
  it.each([
    [true, koMypage.profile.profile_public_on],
    [false, koMypage.profile.profile_public_off],
    [undefined, koMypage.profile.profile_public_on],
  ])('profile_public=%s 이면 「%s」', async (value, label) => {
    const t = await renderView({ profile_public: value as boolean });

    const row = document.getElementById('profile_view_public');
    expect(row).not.toBeNull();
    expect(row!.textContent).toContain(koMypage.profile.profile_public_label);
    expect(row!.textContent).toContain(label);
    expect(document.querySelector('[data-testid="avatar-uploader"]')!.getAttribute('data-max-size-kb')).toBe('1024');

    t.cleanup();
  });
});
