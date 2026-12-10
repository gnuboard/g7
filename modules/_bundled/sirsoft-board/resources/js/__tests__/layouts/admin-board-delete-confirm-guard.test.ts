import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

/**
 * 관리자 삭제 확인 창 — 확인 단추의 진입 액션
 *
 * 진입 액션에는 디바운스를 걸지 않는다. 엔진은 디바운스 없는 액션을 실행하기 전에 대기 중인 디바운스 액션을 모두 즉시
 * 실행한다 — [삭제] 를 누르고 그 지연 안에 [취소] 를 누르면 되돌릴 수 없는 삭제가 나간다.
 *
 * 알려진 한계: 단추 비활성(`disabled`)과 액션의 `if` 는 그려질 때 잡은 값을 보므로, 다시 그려지기 전(수 ms)에 닿는
 * 더블클릭의 둘째 누름은 막지 못해 삭제 요청이 두 번 나갈 수 있다. 서버가 이미 지운 대상을 건너뛰어 손상은 없다.
 * 이 둘은 다시 그려진 뒤의 재실행을 막는 용도로 남긴다.
 *
 * @scenario-manifest tests/scenarios/board-new-screen.yaml
 */
describe('관리자 삭제 확인 창 — 확인 단추 진입 액션', () => {
  const base = resolve(dirname(fileURLToPath(import.meta.url)), '../../../layouts/admin/partials');

  const CASES = [
    { name: '새글 모음 선택 삭제', file: 'admin_board_new_index/_modal_bulk_delete.json', id: 'admin_new_bulk_delete_confirm', flag: 'newDeleteLoading' },
    { name: '양식 삭제', file: 'admin_board_form/_post_template_delete_modal.json', id: 'post_template_delete_confirm', flag: 'postTemplateDeleting' },
  ];

  const find = (file: string, id: string): Record<string, any> | undefined => {
    let found: Record<string, any> | undefined;
    const walk = (node: unknown): void => {
      if (found) return;
      if (Array.isArray(node)) {
        node.forEach(walk);
      } else if (node && typeof node === 'object') {
        if ((node as Record<string, any>).id === id) {
          found = node as Record<string, any>;
          return;
        }
        Object.values(node as Record<string, unknown>).forEach(walk);
      }
    };
    walk(JSON.parse(readFileSync(resolve(base, file), 'utf8')));
    return found;
  };

  // @scenario surface=admin_screen
  // @effects board_new_admin_bulk_delete_blocks_reentry
  it.each(CASES)('$name: 진입 액션에 디바운스가 없고(취소가 대기 중인 삭제를 밀어내지 않는다) 진행 표식 가드는 남아 있다', ({ file, id, flag }) => {
    const button = find(file, id);
    expect(button, `확인 단추(${id}) — 식별자가 있어야 액션 키가 이름을 갖는다`).toBeTruthy();

    const click = (button!.actions ?? []).find((a: any) => a.type === 'click');
    expect(click, '클릭 액션').toBeTruthy();
    expect(click.debounce, '진입 액션에 디바운스를 걸면 [취소] 가 대기 중인 삭제를 즉시 실행시킨다').toBeUndefined();
    expect(JSON.stringify(click)).not.toContain('"debounce"');

    expect(String(click.if ?? '')).toContain(`!_global.${flag}`);
    expect(String(button!.props.disabled ?? '')).toContain(`_global.${flag}`);
  });
});
