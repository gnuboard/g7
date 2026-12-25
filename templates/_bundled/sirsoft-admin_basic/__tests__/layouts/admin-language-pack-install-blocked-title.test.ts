import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

/**
 * 설치할 수 없는 번들 언어팩의 「설치」 단추는 잠긴 까닭을 말풍선으로 보인다.
 *
 * 까닭 문구는 설치 창에만 있었는데, 까닭이 있으면 단추가 잠겨 그 창을 열 수 없어 한 번도 보이지 않았다.
 */
const layout = JSON.parse(readFileSync(resolve(__dirname, '../../layouts/partials/admin_language_pack_list/_content.json'), 'utf8'));

/** 카드 목록의 항목 식을 찾습니다. */
function findItems(node: any): string | null {
  if (!node || typeof node !== 'object') return null;
  if (!Array.isArray(node) && typeof node.props?.items === 'string' && node.props.items.includes('primaryAction')) return node.props.items;
  for (const v of Object.values(node)) {
    const hit = findItems(v);
    if (hit) return hit;
  }
  return null;
}

function cardOf(pack: Record<string, unknown>, role = 'live') {
  const expr = findItems(layout)!;
  // eslint-disable-next-line no-new-func
  const run = new Function('language_packs', '_global', '$t', `return (${expr.slice(2, -2)});`);
  const t = (key: string, params: Record<string, string> = {}) => `${key.split('.').pop()}|${Object.values(params).join('|')}`;
  return run({ data: { data: [{ status: 'uninstalled', identifier: 'x', ...pack }] } }, { appConfig: { runtime_role: role } }, t)[0];
}

const installAction = (pack: Record<string, unknown>, role = 'live') => cardOf(pack, role).primaryAction;

describe('언어팩 「설치」 단추의 잠긴 까닭', () => {
  /** @effects language_pack_install_button_explains_block */
  it.each([
    ['target_not_installed', 'install_blocked_target_not_installed|module|m-1'],
    ['target_version_too_old', 'install_blocked_target_version_too_old|module|m-1'],
    ['core_locale_missing', 'install_bundled_core_required|ja'],
  ])('%s 이면 잠그고 까닭을 보인다', (reason, title) => {
    const action = installAction({ install_blocked_reason: reason, scope: 'module', target_identifier: 'm-1', locale: 'ja', abilities: { can_install: false } });
    expect(action.disabled).toBe(true);
    expect(action.title).toBe(title);
  });

  /** @effects language_pack_install_button_explains_block */
  it('설치할 수 있으면 까닭이 없고, 검수 서버에서는 검수 서버 안내가 먼저다', () => {
    expect(installAction({ abilities: { can_install: true } }).title).toBeUndefined();
    expect(installAction({ install_blocked_reason: 'target_not_installed' }, 'stage').title).toBe('$t:admin.stage_role.locked_hint');
  });
});

describe('보호된 언어팩의 잠긴 까닭', () => {
  /** @effects protected_language_pack_controls_explain_lock */
  it('켬/끔 스위치와 「제거」가 까닭을 보이고, 보호되지 않은 팩에는 없다', () => {
    const uninstall = (card: any) => card.actions.find((a: any) => a.id === 'uninstall');
    const locked = cardOf({ status: 'active', is_protected: true });
    expect([locked.toggle.disabled, uninstall(locked).disabled]).toEqual([true, true]);
    expect([locked.toggle.title, uninstall(locked).disabledReason]).toEqual(Array(2).fill('$t:admin.language_packs.messages.protected_hint'));

    const open = cardOf({ status: 'active', is_protected: false, abilities: { can_deactivate: true, can_uninstall: true } });
    expect([open.toggle.title, uninstall(open).disabledReason]).toEqual([undefined, undefined]);
    expect(cardOf({ status: 'active', is_protected: true }, 'stage').toggle.title).toBe('$t:admin.stage_role.locked_hint');
  });
});
