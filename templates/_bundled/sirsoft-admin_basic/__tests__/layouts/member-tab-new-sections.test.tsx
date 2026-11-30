/**
 * @file member-tab-new-sections.test.tsx
 * @description 환경설정 「회원」 탭에 더한 칸과 구획
 *
 * 회원 탭은 가입 항목, 표시 이름, 닉네임 정책, 프로필 공개, 프로필 이미지 다섯 구획이고 하위 탭 막대도 같은 순서다.
 * 새 칸(표시 이름 최대 글자 수, 공개 설정 재변경 기간, 이름 옆 프로필 이미지 표시, 최대 용량, 최대 가로와 세로)은
 * 설정 폼의 `member` 칸에 묶여 하단 「저장」이 회원 탭 몫으로 함께 보낸다.
 * 최대 글자 수 미리보기는 표본 이름을 글자 묶음(grapheme) 단위로 잘라 뒤에 …을 붙인다(이모지 묶음, 국기, 결합 부호를 반쪽 내지 않는다).
 * 회원 항목 창의 「공개 프로필 노출」에는 비공개 회원에게는 보이지 않는다는 도움말이 붙고, 회원 상세에는 프로필 공개 배지가 읽기 전용으로 보인다.
 *
 * 레이아웃 JSON 은 파일에서 그대로 읽어 렌더한다(사본 금지). 저장 본문은 실제 엔진의 식 평가기로 계산한다.
 *
 * @scenario-manifest tests/scenarios/member-tab-new-sections.yaml
 */

import * as fs from 'fs';
import * as path from 'path';
import { describe, it, expect, afterEach, beforeEach, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { createLayoutTest } from '@core/template-engine/__tests__/utils/layoutTestUtils';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import {
  buildLayout,
  collect,
  fieldDefs,
  koTranslations,
  loadLayout,
  setupRegistry,
  watch,
  type Json,
} from './support/memberTabHarness';

const settings = loadLayout('admin_settings.json');
const LANG_DIR = path.resolve(__dirname, '../../lang/partial');

/** 구획 순서 — 하위 탭 막대와 탭 본문이 같아야 한다 */
const SECTIONS = ['fields', 'display_name', 'nickname', 'profile', 'avatar'];

/** 설정 폼의 회원 몫(서버가 준 저장 값) */
function memberForm(over: Json = {}): Json {
  return {
    nickname_unique: false,
    nickname_banned_words: [],
    nickname_change_interval_days: 0,
    display_name_selectable_kinds: ['name'],
    display_name_member_default_kind: 'name',
    display_name_areas: {},
    display_name_max_length: 0,
    profile_visibility_change_interval_days: 0,
    avatar_icon_enabled: true,
    avatar_max_size_kb: 2048,
    avatar_max_width: 0,
    avatar_max_height: 0,
    ...over,
  };
}

let active: ReturnType<typeof createLayoutTest> | null = null;

async function renderPartial(partial: string, opts: { member?: Json; translations?: Json; global?: Json; local?: Json } = {}) {
  active = createLayoutTest(buildLayout(partial) as any, {
    componentRegistry: setupRegistry(),
    translations: opts.translations ?? koTranslations(),
    locale: 'ko',
    queryParams: { tab: 'member' },
    initialState: {
      _local: { form: { member: opts.member ?? memberForm() }, ...(opts.local ?? {}) },
      _global: { settingsAbilities: { can_update: true }, ...(opts.global ?? {}) },
    },
    initialData: {
      memberFieldDefs: fieldDefs(),
      memberNicknameRecompute: { data: { status: 'idle', processed: 0, total: 0 } },
      memberDisplayNameOptions: { data: { kinds: [], areas: [], selectable_kinds: ['name'], member_default_kind: 'name', sample: null, nickname_requirement: 'none' } },
      memberNicknameEmptyCount: { data: { nickname_empty_count: 0, nickname: { enabled: true, required: false, require_existing_members: false }, nickname_requirement: 'none' } },
    },
  } as any);
  const result = await active.render();
  watch(active);

  return { t: active, container: result.container };
}

/** 표본 이름을 바꾼 한국어 번역 묶음 */
function withSample(sample: string): Json {
  const tr = koTranslations();
  tr.admin.settings.member.display_name.max_length_sample = sample;

  return tr;
}

/** 하단 「저장」 단추의 저장 본문을 실제 엔진의 식 평가기로 계산한다. */
function saveBody(member: Json): Json {
  const button = collect(settings.slots, (n) => n.id === 'save_button')[0];
  const call = collect(button.actions, (n) => n.handler === 'apiCall' && n.target === '/api/admin/settings')[0];
  const expression = String(call.params.body).replace(/^\{\{/, '').replace(/\}\}$/, '');

  return new DataBindingEngine().evaluateExpression(
    expression,
    { _global: { activeSettingsTab: 'member' }, query: { tab: 'member' }, _local: { form: { member, _meta: {} } }, _computed: { memberDisplayNamePending: { level: 'none', saved: 'none', raised: false } } } as any,
    { skipCache: true },
  );
}

/** 조각에서 설정 폼에 묶인 칸(name 속성)을 모은다. */
function boundFields(partial: string): Json[] {
  return collect(loadLayout(`partials/admin_settings/${partial}`), (n) => n.name !== 'Icon' && typeof n.props?.name === 'string');
}

const preview = () => screen.getByTestId('display-name-max-length-preview').textContent;

vi.setConfig({ testTimeout: 30_000 });

beforeEach(() => {
  (window as any).__templateApp = { getConfig: () => ({ templateId: 'test-template', locale: 'ko' }) };
});

afterEach(() => {
  active?.cleanup();
  active = null;
  watch(null);
  vi.unstubAllGlobals();
  delete (window as any).__templateApp;
});

describe('회원 탭 — 구획 다섯', () => {
  // @scenario case=sections
  // @effects member_tab_has_five_sections_in_sub_tab_order
  it('탭 본문의 member_section_ 구획은 다섯이고 하위 탭 막대와 순서가 같다', () => {
    const tab = loadLayout('partials/admin_settings/_tab_member.json');
    const sections: string[] = collect(tab, (n) => typeof n.id === 'string' && n.id.startsWith('member_section_')).map((n) => n.id);
    expect(sections).toEqual(SECTIONS.map((s) => `member_section_${s}`));

    const sub = collect(settings.slots, (n) => n.id === 'member_sub_tab_navigation')[0];
    expect(sub.props.tabs.map((t: Json) => t.id)).toEqual(SECTIONS);

    // 새 구획은 각자의 조각을 끌어온다(프로필 공개는 닉네임 정책 다음, 프로필 이미지는 프로필 공개 다음)
    const includes: string[] = collect(tab, (n) => typeof n.partial === 'string').map((n) => n.partial);
    expect(includes.slice(-3)).toEqual([
      'partials/admin_settings/_tab_member_nickname.json',
      'partials/admin_settings/_tab_member_profile.json',
      'partials/admin_settings/_tab_member_avatar.json',
    ]);
  });

  // @scenario case=sections_render
  // @effects new_sections_render_without_raw_keys
  it('회원 탭을 그리면 다섯 구획이 모두 보이고 번역 키를 그대로 내보이지 않는다', async () => {
    const { container } = await renderPartial('_tab_member.json');

    for (const s of SECTIONS) {
      expect(container.querySelector(`#member_section_${s}`), s).not.toBeNull();
    }
    expect(container.textContent).toContain('공개 설정 재변경 기간');
    expect(container.textContent).toContain('이름 옆 프로필 이미지 표시');
    expect(container.textContent).not.toMatch(/admin\.settings\.member\./);
    const link = screen.getByTestId('member-avatar-roles-link') as HTMLAnchorElement;
    expect(link.getAttribute('href')).toBe('/admin/roles');
  });
});

describe('회원 탭 — 새 칸의 바인딩과 저장', () => {
  // @scenario case=bindings
  // @effects new_fields_bound_to_member_form_with_server_ranges
  it('새 칸은 설정 폼의 member 칸에 묶이고 서버 검증과 같은 범위를 가지며, 읽기 전용이면 잠긴다', () => {
    const ranges: Record<string, [number, number] | null> = {
      'member.display_name_max_length': [0, 50],
      'member.profile_visibility_change_interval_days': [0, 3650],
      'member.avatar_icon_enabled': null,
      'member.avatar_max_size_kb': [64, 10240],
      'member.avatar_max_width': [0, 4000],
      'member.avatar_max_height': [0, 4000],
    };
    const nodes = [
      ...boundFields('_tab_member_display_name.json'),
      ...boundFields('_tab_member_profile.json'),
      ...boundFields('_tab_member_avatar.json'),
    ];
    const byName = Object.fromEntries(nodes.map((n) => [n.props.name, n]));

    expect(boundFields('_tab_member_profile.json').map((n) => n.props.name)).toEqual(['member.profile_visibility_change_interval_days']);
    expect(boundFields('_tab_member_avatar.json').map((n) => n.props.name).sort()).toEqual(
      ['member.avatar_icon_enabled', 'member.avatar_max_height', 'member.avatar_max_size_kb', 'member.avatar_max_width'],
    );
    for (const [name, range] of Object.entries(ranges)) {
      const node = byName[name];
      expect(node, name).toBeTruthy();
      expect(node.props.disabled, name).toBe('{{_computed.isReadOnly}}');
      if (range) {
        expect(node.props.type, name).toBe('number');
        expect([node.props.min, node.props.max], name).toEqual(range);
      } else {
        expect(node.name, name).toBe('Toggle');
      }
    }
    expect(byName['member.display_name_max_length'].props['data-testid']).toBe('display-name-max-length');
  });

  // @scenario case=save_body
  // @effects save_body_carries_new_member_keys
  it('저장 본문은 새 키 여섯을 회원 탭 몫(member)으로 그대로 싣는다', () => {
    const body = saveBody(memberForm({
      display_name_max_length: 8,
      profile_visibility_change_interval_days: 30,
      avatar_icon_enabled: false,
      avatar_max_size_kb: 1024,
      avatar_max_width: 400,
      avatar_max_height: 300,
    }));

    expect(body._tab).toBe('member');
    expect(body.member).toMatchObject({
      display_name_max_length: 8,
      profile_visibility_change_interval_days: 30,
      avatar_icon_enabled: false,
      avatar_max_size_kb: 1024,
      avatar_max_width: 400,
      avatar_max_height: 300,
    });
    // 다른 회원 탭 키도 같은 묶음으로 함께 간다
    expect(body.member.nickname_change_interval_days).toBe(0);
    expect(Object.keys(body).sort()).toEqual(['_tab', 'member']);
  });
});

describe('회원 탭 — 표시 이름 최대 글자 수 미리보기', () => {
  // @scenario case=preview_basic
  // @effects preview_cuts_sample_and_appends_ellipsis
  it('글자 수만큼 자르고 뒤에 …을 붙인다. 0 이거나 표본이 더 짧으면 그대로 보인다', async () => {
    await renderPartial('_tab_member_display_name.json', { member: memberForm({ display_name_max_length: 8 }) });
    expect(preview()).toBe('가나다라마바사아자차 → 가나다라마바사아…');
    active?.cleanup();

    await renderPartial('_tab_member_display_name.json', { member: memberForm({ display_name_max_length: 0 }) });
    expect(preview()).toBe('가나다라마바사아자차 → 가나다라마바사아자차');
    active?.cleanup();

    // 정확히 표본 길이면 …을 붙이지 않는다
    await renderPartial('_tab_member_display_name.json', { member: memberForm({ display_name_max_length: 10 }) });
    expect(preview()).toBe('가나다라마바사아자차 → 가나다라마바사아자차');
    expect(screen.getByTestId('display-name-max-length')).toBeTruthy();
  });

  // @scenario case=preview_grapheme
  // @effects preview_counts_grapheme_clusters
  it('이모지 묶음, 피부색, 국기, 결합 부호는 한 글자로 세어 반쪽으로 자르지 않는다', async () => {
    // 가족(ZWJ 3명) + 엄지(피부색) + 태극기(국기 두 글자) + e 결합 악센트 + 가나
    const family = '\u{1F468}‍\u{1F469}‍\u{1F467}';
    const thumbs = '\u{1F44D}\u{1F3FD}';
    const flag = '\u{1F1F0}\u{1F1F7}';
    const accent = 'é';
    const sample = `${family}${thumbs}${flag}${accent}가나`;

    await renderPartial('_tab_member_display_name.json', { member: memberForm({ display_name_max_length: 3 }), translations: withSample(sample) });
    expect(preview()).toBe(`${sample} → ${family}${thumbs}${flag}…`);
    active?.cleanup();

    await renderPartial('_tab_member_display_name.json', { member: memberForm({ display_name_max_length: 4 }), translations: withSample(sample) });
    expect(preview()).toBe(`${sample} → ${family}${thumbs}${flag}${accent}…`);
    active?.cleanup();

    // 묶음 여섯이면 6 은 자르지 않는다(코드 포인트로 세면 13 이라 단순 Array.from 과 다르다)
    await renderPartial('_tab_member_display_name.json', { member: memberForm({ display_name_max_length: 6 }), translations: withSample(sample) });
    expect(preview()).toBe(`${sample} → ${sample}`);
  });

  // @scenario case=preview_before_form
  // @effects preview_hidden_until_form_loaded
  it('설정 폼을 받기 전에는 미리보기를 그리지 않는다', async () => {
    active = createLayoutTest(buildLayout('_tab_member_display_name.json') as any, {
      componentRegistry: setupRegistry(),
      translations: koTranslations(),
      locale: 'ko',
      queryParams: { tab: 'member' },
      initialState: { _local: {}, _global: { settingsAbilities: { can_update: true } } },
      initialData: { memberDisplayNameOptions: { data: { kinds: [], areas: [] } }, memberNicknameEmptyCount: { data: { nickname_empty_count: 0 } } },
    } as any);
    await active.render();
    expect(screen.queryByTestId('display-name-max-length-preview')).toBeNull();
  });
});

describe('회원 항목 창과 회원 상세', () => {
  // @scenario case=field_modal_hint
  // @effects public_profile_checkbox_has_private_hint
  it('「공개 프로필 노출」 체크칸 아래에 비공개 회원에게는 보이지 않는다는 도움말이 붙는다', () => {
    const modal = loadLayout('partials/admin_settings/_modal_member_field_form.json');
    const hint = collect(modal, (n) => n.props?.['data-testid'] === 'member-field-form-public_profile-hint')[0];

    expect(hint.text).toBe('$t:admin.settings.member.fields.form.opt.public_profile_hint');
    const ko = JSON.parse(fs.readFileSync(path.join(LANG_DIR, 'ko', 'admin.json'), 'utf-8'));
    expect(ko.settings.member.fields.form.opt.public_profile_hint).toBe('켜면 이 항목 값이 공개 프로필에 보입니다. 회원이 프로필을 비공개로 하면 보이지 않습니다.');
  });

  // @scenario case=detail_badge
  // @effects user_detail_shows_profile_public_badge_read_only
  it('회원 상세의 프로필 공개 배지는 응답의 profile_public 으로 공개, 비공개 중 하나만 보이고 받기 전에는 없다', () => {
    const detail = loadLayout('admin_user_detail.json');
    const box = collect(detail, (n) => n.id === 'field_profile_public')[0];
    const pub = collect(box, (n) => n.props?.['data-testid'] === 'user-detail-profile-public')[0];
    const priv = collect(box, (n) => n.props?.['data-testid'] === 'user-detail-profile-private')[0];
    const engine = new DataBindingEngine();
    const evalIf = (expr: string, ctx: Json) => engine.evaluateExpression(expr.replace(/^\{\{/, '').replace(/\}\}$/, ''), ctx as any, { skipCache: true });

    expect(evalIf(box.if, {})).toBe(false);
    for (const [value, expectPublic] of [[true, true], [false, false], [undefined, true]] as const) {
      const ctx = { user: { data: { id: 1, profile_public: value } } };
      expect(evalIf(box.if, ctx)).toBe(true);
      expect(evalIf(pub.if, ctx), String(value)).toBe(expectPublic);
      expect(evalIf(priv.if, ctx), String(value)).toBe(!expectPublic);
    }
    // 읽기 전용 — 배지 안에 조작 요소가 없다
    expect(collect(box, (n) => ['Toggle', 'Checkbox', 'Button', 'Input'].includes(n.name))).toHaveLength(0);
  });

  // @scenario case=i18n
  // @effects new_keys_exist_in_ko_and_en
  it('새 번역 키는 ko 와 en 에 모두 있다', () => {
    const keys = [
      'settings.member.sub_tabs.profile',
      'settings.member.sub_tabs.avatar',
      'settings.member.display_name.max_length',
      'settings.member.display_name.max_length_unit',
      'settings.member.display_name.max_length_hint',
      'settings.member.display_name.max_length_preview',
      'settings.member.display_name.max_length_sample',
      'settings.member.profile.title',
      'settings.member.profile.description',
      'settings.member.profile.change_interval',
      'settings.member.profile.change_interval_unit',
      'settings.member.profile.change_interval_hint',
      'settings.member.avatar.title',
      'settings.member.avatar.description',
      'settings.member.avatar.icon_enabled',
      'settings.member.avatar.icon_enabled_desc',
      'settings.member.avatar.max_size',
      'settings.member.avatar.max_size_hint',
      'settings.member.avatar.max_width',
      'settings.member.avatar.max_height',
      'settings.member.avatar.max_dimensions_hint',
      'settings.member.avatar.permission_note',
      'settings.member.avatar.roles_link',
      'settings.member.fields.form.opt.public_profile_hint',
      'users.detail.profile_public.label',
      'users.detail.profile_public.public',
      'users.detail.profile_public.private',
    ];
    for (const locale of ['ko', 'en']) {
      const tree = JSON.parse(fs.readFileSync(path.join(LANG_DIR, locale, 'admin.json'), 'utf-8'));
      for (const key of keys) {
        const value = key.split('.').reduce((o: any, k) => o?.[k], tree);
        expect(typeof value === 'string' && value !== '', `${locale}: ${key}`).toBe(true);
      }
    }
  });
});
