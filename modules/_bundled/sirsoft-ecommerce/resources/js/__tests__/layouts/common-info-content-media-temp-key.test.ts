/**
 * 공통정보 등록·수정이 본문 미디어 임시 키를 실제 UUID 로 보낸다.
 *
 * 화면 첫 상태(`<init-local>`)는 식을 풀지 않아 `{{$uuid()}}` 글자가 그대로 저장 본문에 실렸고,
 * 서버가 「유효한 UUID여야 합니다」로 모든 저장을 막았다.
 */
import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { globSync } from 'node:fs';
import { resolve } from 'node:path';

const root = resolve(__dirname, '../../../..');
const read = (p: string) => JSON.parse(readFileSync(p, 'utf8'));
const admin = resolve(root, 'resources/layouts/admin');
const page = read(resolve(admin, 'admin_ecommerce_product_common_info_index.json'));
const panels = 'partials/admin_ecommerce_product_common_info_index';

/** 임시 키를 새로 뽑는 set-state 를 모두 모은다 */
function renewals(node: any, out: any[] = []): any[] {
  if (Array.isArray(node)) node.forEach((n) => renewals(n, out));
  else if (node && typeof node === 'object') {
    if (node.handler === 'setState' && node.params?.target === 'local' && node.params?.contentMediaTempKey === '{{$uuid()}}') out.push(node);
    Object.values(node).forEach((n) => renewals(n, out));
  }
  return out;
}

describe('공통정보 본문 미디어 임시 키', () => {
  /** @effects common_info_temp_key_is_generated_on_entry */
  it('화면에 들어올 때 실제 키를 만들고, 저장·취소·버리기 뒤에는 새 키로 바꾼다', () => {
    expect(renewals(page.init_actions ?? [])).toHaveLength(1);
    // 저장 성공 1 + 취소 1
    expect(renewals(read(resolve(admin, panels, '_panel_form.json')))).toHaveLength(2);
    expect(renewals(read(resolve(admin, panels, '_modal_editing_confirm.json')))).toHaveLength(1);
  });

  /** @effects static_initial_state_has_no_expressions */
  it('이 모듈의 어느 화면도 화면 첫 상태에 식을 두지 않는다(식이 풀리지 않는 자리)', () => {
    const offenders = globSync('resources/layouts/**/*.json', { cwd: root })
      .filter((file) => {
        const layout = read(resolve(root, file));
        return ['initLocal', 'initGlobal', 'state', 'global_state', 'initIsolated'].some((key) => JSON.stringify(layout[key] ?? null).includes('{{'));
      });
    expect(offenders).toEqual([]);
  });
});
