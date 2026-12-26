/**
 * 설정 화면은 저장하는 동안 입력 구획을 잠근다 — 번들 레이아웃 전수 검사.
 *
 * 저장 응답과 그 뒤 다시 받은 설정이 폼을 덮으므로, 저장이 끝나기 전에 고친 칸은 소리 없이 사라진다. 이커머스·게시판 설정만
 * 잠그고 같은 모양의 플러그인 설정이 빠져 있어(7.2.3 출시 전 실측) 화면마다 `inert` 로 맞췄다. 새 설정 화면이 이 잠금 없이
 * 들어오지 않도록, 저장 상태를 읽는 `inert`(또는 칸 자신의 `disabled`) 아래에 있지 않은 이름 붙은 입력칸을 모두 찾는다.
 *
 * 시나리오 매니페스트: tests/scenarios/bundled-settings-lock-while-saving.yaml
 */
import { describe, expect, it } from 'vitest';
import { existsSync, readFileSync, readdirSync } from 'node:fs';
import { join, resolve } from 'node:path';

const ROOT = resolve(process.cwd());
const INPUTS = new Set(['Input', 'Textarea', 'Select', 'Toggle', 'Checkbox', 'PasswordInput', 'MultilingualInput']);
/** 저장 진행 상태 이름 — `isSaving`·`isSavingPolicy`·`settingsSaving` */
const SAVING = /_local\??\.(isSaving\w*|settingsSaving)\b/;

/** 저장 중 잠기지 않는 이름 붙은 입력칸을 모은다 — 창(modals)은 저장 뒤 폼을 다시 덮지 않아 대상이 아니다 */
export function unlockedInputs(node: unknown, locked = false, out: string[] = []): string[] {
  if (Array.isArray(node)) {
    node.forEach((child) => unlockedInputs(child, locked, out));
  } else if (node && typeof node === 'object') {
    const record = node as Record<string, any>;
    const props = record.props ?? {};
    const here = locked || SAVING.test(String(props.inert ?? ''));
    if (INPUTS.has(record.name) && props.name && !here && !SAVING.test(String(props.disabled ?? ''))) out.push(String(props.name));
    for (const [key, value] of Object.entries(record)) if (key !== 'modals') unlockedInputs(value, here, out);
  }

  return out;
}

const read = (file: string) => JSON.parse(readFileSync(join(ROOT, file), 'utf-8'));
const pluginScreens = readdirSync(join(ROOT, 'plugins/_bundled'))
  .map((id) => `plugins/_bundled/${id}/resources/layouts/admin/plugin_settings.json`)
  .filter((file) => existsSync(join(ROOT, file)));
/** TOTP 화면 위쪽 카드는 설정 폼이 아니라 본인 인증 앱 등록이라 저장으로 덮이지 않는다 */
const NOT_SETTINGS = new Set(['totp_manage_code', 'totp_current_password', 'totp_confirm_code']);

/** 입력칸이 탭 partial 에 있어 본문 틀이 통째로 잠그는 화면 */
const TAB_SHELLS: Array<[string, string]> = [
  ['templates/_bundled/sirsoft-admin_basic/layouts/admin_settings.json', 'settings_tab_content'],
  ['templates/_bundled/sirsoft-admin_basic/layouts/admin_analytics_settings.json', 'analytics_settings_tab_content'],
  ['modules/_bundled/sirsoft-ecommerce/resources/layouts/admin/admin_ecommerce_settings.json', 'ecommerce_settings_tab_content'],
  ['modules/_bundled/sirsoft-board/resources/layouts/admin/admin_board_settings.json', 'tab_content'],
  ['templates/_bundled/sirsoft-admin_basic/settings/template_settings.json', 'template_settings_content'],
  ['templates/_bundled/sirsoft-basic/settings/template_settings.json', 'template_settings_content'],
  ['plugins/_bundled/sirsoft-koreaexim/resources/layouts/admin/plugin_settings.json', 'koreaexim_tab_content'],
  ['plugins/_bundled/sirsoft-gdpr/resources/layouts/admin/plugin_settings.json', 'settings_main_content'],
];

const findById = (node: any, id: string): any => {
  if (!node || typeof node !== 'object') return null;
  if (!Array.isArray(node) && node.id === id) return node;
  for (const value of Object.values(node)) {
    const found = findById(value, id);
    if (found) return found;
  }

  return null;
};

describe('설정 화면 — 저장 중 입력 잠금', () => {
  /**
   * @scenario case=plugin_settings_inputs
   * @effects inputs_locked_until_saved_values_return
   */
  it('검사가 실제로 플러그인 설정 화면을 본다', () => {
    expect(pluginScreens.length).toBeGreaterThanOrEqual(15);
  });

  /**
   * @scenario case=plugin_settings_inputs
   * @effects inputs_locked_until_saved_values_return
   */
  it.each(pluginScreens)('%s 의 입력칸은 모두 저장 중 잠긴다', (file) => {
    expect(unlockedInputs(read(file)).filter((name) => !NOT_SETTINGS.has(name))).toEqual([]);
  });

  /**
   * @scenario case=tab_shell_settings
   * @effects inputs_locked_until_saved_values_return
   */
  it.each(TAB_SHELLS)('%s 는 탭 본문(%s)을 통째로 잠근다', (file, id) => {
    const shell = findById(read(file), id);
    expect(shell, `${id} 를 찾지 못했습니다`).not.toBeNull();
    expect(String(shell.props?.inert)).toMatch(SAVING);
  });

  /**
   * @scenario case=plugin_settings_inputs
   * @effects inputs_locked_until_saved_values_return
   */
  it('잠금이 없는 칸을 실제로 잡아낸다', () => {
    const field = { name: 'Input', props: { name: 'client_id' } };
    expect(unlockedInputs({ children: [field] })).toEqual(['client_id']);
    expect(unlockedInputs({ props: { inert: '{{_local.isSaving === true}}' }, children: [field] })).toEqual([]);
  });
});
