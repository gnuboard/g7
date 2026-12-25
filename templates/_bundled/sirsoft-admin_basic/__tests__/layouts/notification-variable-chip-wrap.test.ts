/**
 * @file notification-variable-chip-wrap.test.ts
 * @description 알림 변수 이름은 띄어쓰기가 없어, 줄 끊기를 주지 않으면 긴 이름
 * (`member.ecommerce_preferred_shipping_country`)이 휴대폰 폭에서 화면을 옆으로 민다 (7.2.3 실측 X6-D2).
 * 코어 알림 탭·편집 창과 같은 모양을 쓰는 모듈·플러그인 화면을 한 번에 본다.
 */
import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const BUNDLED = resolve(__dirname, '../../../../..');
const TABS = [
  'templates/_bundled/sirsoft-admin_basic/layouts/partials/admin_settings/_tab_notification_definitions.json',
  'modules/_bundled/sirsoft-board/resources/layouts/admin/partials/admin_board_settings/_tab_notification_definitions.json',
  'modules/_bundled/sirsoft-ecommerce/resources/layouts/admin/partials/admin_ecommerce_settings/_tab_notification_definitions.json',
];
const PLUGIN_MODAL = 'resources/layouts/admin/partials/plugin_settings/_modal_notification_template_edit.json';
const MODALS = [
  'templates/_bundled/sirsoft-admin_basic/layouts/partials/admin_settings/_modal_notification_template_form.json',
  'modules/_bundled/sirsoft-board/resources/layouts/admin/partials/admin_board_settings/_modal_notification_template_edit.json',
  'modules/_bundled/sirsoft-board/resources/layouts/admin/partials/admin_board_settings/_modal_mail_template_edit.json',
  'modules/_bundled/sirsoft-ecommerce/resources/layouts/admin/partials/admin_ecommerce_settings/_modal_notification_template_edit.json',
  ...['gdpr', 'koreaexim', 'social_login', 'totp'].map((id) => `plugins/_bundled/sirsoft-${id}/${PLUGIN_MODAL}`),
];

/**
 * 변수 이름을 그리는 글자 노드와 그 부모를 모읍니다.
 *
 * @param node 레이아웃 노드
 * @param parent 부모 노드
 * @param out 모은 목록
 * @return 변수 이름 노드와 부모의 className
 */
function keySpans(node: any, parent: any = null, out: string[] = []): string[] {
  if (Array.isArray(node)) node.forEach((n) => keySpans(n, parent, out));
  else if (node && typeof node === 'object') {
    if (/^\{\{(v|mv)\.key\}\}$/.test(String(node.text ?? ''))) out.push(`${node.props?.className ?? ''} ${parent?.props?.className ?? ''} ${JSON.stringify(node.props?.style ?? '')}`);
    for (const [k, v] of Object.entries(node)) if (k !== 'props') keySpans(v, k === 'children' ? node : parent, out);
  }
  return out;
}

describe('알림 변수 이름 줄 끊기', () => {
  /**
   * @scenario case=admin_notification_variable_chips_wrap
   *
   * @effects admin_notification_variable_chips_wrap_on_narrow_screen
   */
  it.each([...TABS, ...MODALS])('%s — 긴 변수 이름이 줄을 바꾼다', (file) => {
    const spans = keySpans(JSON.parse(readFileSync(resolve(BUNDLED, file), 'utf8')));
    expect(spans.length).toBeGreaterThan(0);
    for (const cls of spans) expect(cls).toMatch(/(^|[\s:])wrap-anywhere(\s|$)|overflow-?wrap"?: ?"?anywhere/i);
  });
});
