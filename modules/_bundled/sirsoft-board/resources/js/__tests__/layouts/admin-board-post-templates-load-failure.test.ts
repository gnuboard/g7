import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

/**
 * 게시판 수정 「양식」 탭 — 양식 목록을 받지 못한 것과 아직 양식이 없는 것을 구분한다
 *
 * 데이터소스에 대체 값(`fallback`)을 두면 실패가 「빈 목록을 받은 성공」 으로 들어와 실패 기록(`_dataSourceErrors`)이
 * 남지 않는다. 그러면 조회가 실패해도 「아직 양식이 없습니다 · 양식 0개」 가 보이고 「양식 추가」 도 열려, 양식이 20개인
 * 게시판에서 추가를 눌러 422 를 받은 뒤에야 알게 된다.
 *
 * @scenario-manifest tests/scenarios/board-post-template.yaml
 */
describe('게시판 수정 「양식」 탭 — 목록 조회 실패 표시', () => {
  const base = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
  const json = (relative: string): any => JSON.parse(readFileSync(resolve(base, relative), 'utf8'));

  const page = json('layouts/admin/admin_board_form.json');
  const tab = json('layouts/admin/partials/admin_board_form/_tab_post_templates.json');

  const nodes: Array<Record<string, any>> = [];
  const walk = (node: unknown): void => {
    if (Array.isArray(node)) {
      node.forEach(walk);
    } else if (node && typeof node === 'object') {
      nodes.push(node as Record<string, any>);
      Object.values(node as Record<string, unknown>).forEach(walk);
    }
  };
  walk(tab);
  const byId = (id: string): Record<string, any> | undefined => nodes.find((n) => n.id === id);

  // @scenario case=template_list_load_failure
  // @effects template_list_failure_is_not_shown_as_empty
  it('양식 목록 데이터소스가 실패를 빈 목록으로 바꾸지 않는다 (실패 기록이 남는다)', () => {
    const source = (page.data_sources ?? []).find((ds: any) => ds.id === 'postTemplates');

    expect(source, '양식 목록 데이터소스가 있어야 한다').toBeTruthy();
    expect(source.fallback, '대체 값이 있으면 실패가 성공으로 들어와 실패 안내를 그릴 수 없다').toBeUndefined();
  });

  // @scenario case=template_list_load_failure
  // @effects template_list_failure_is_not_shown_as_empty
  it('실패하면 「불러오지 못했습니다」 안내와 다시 받기 단추가 나오고, 빈 목록·개수 문구는 받은 값이 있을 때만 그린다', () => {
    const failed = byId('post_templates_load_failed');

    expect(failed, '실패 안내 자리가 있어야 한다').toBeTruthy();
    expect(String(failed!.if)).toContain('_dataSourceErrors?.postTemplates');
    expect(failed!.props?.role).toBe('alert');
    expect(JSON.stringify(failed)).toContain('$t:sirsoft-board.admin.form.post_templates.load_failed');

    const retry = byId('post_templates_reload_btn');
    expect(retry, '다시 받기 단추가 있어야 한다').toBeTruthy();
    expect(JSON.stringify(retry!.actions)).toContain('"dataSourceId":"postTemplates"');

    expect(String(byId('post_templates_empty')!.if)).toContain('!!postTemplates?.data');
    expect(String(byId('post_templates_count')!.if)).toContain('!!postTemplates?.data');
  });

  // @scenario case=template_list_load_failure
  // @effects template_add_is_locked_until_list_is_loaded
  it('목록을 받지 못한 동안에는 「양식 추가」 가 잠긴다 (개수를 모르는 채로 추가하지 않는다)', () => {
    const add = byId('post_template_add_btn');

    expect(add, '추가 단추가 있어야 한다').toBeTruthy();
    expect(String(add!.props.disabled)).toContain('!postTemplates?.data');
  });

  // @scenario case=template_list_load_failure
  // @effects template_list_failure_is_not_shown_as_empty
  it('새 문구가 ko·en 사전과 일본어 팩에 모두 있다', () => {
    const files = [
      'lang/partial/ko/admin/form.json',
      'lang/partial/en/admin/form.json',
      '../../../../lang-packs/_bundled/g7-module-sirsoft-board-ja/frontend/partial/admin/form.json',
    ];

    for (const file of files) {
      const dict = json(file);

      for (const key of ['load_failed', 'reload']) {
        expect(typeof dict?.post_templates?.[key], `${file} — post_templates.${key}`).toBe('string');
        expect(dict.post_templates[key]).not.toBe('');
      }
    }
  });
  // @scenario case=template_list_load_failure
  // @effects template_delete_confirm_blocks_reentry
  it('양식 삭제 확인 단추가 진행 중에는 다시 실행되지 않고 비활성이 된다 (더블클릭에 삭제 요청이 두 번 나가지 않는다)', () => {
    const modalNodes: Array<Record<string, any>> = [];
    const walkModal = (node: unknown): void => {
      if (Array.isArray(node)) {
        node.forEach(walkModal);
      } else if (node && typeof node === 'object') {
        modalNodes.push(node as Record<string, any>);
        Object.values(node as Record<string, unknown>).forEach(walkModal);
      }
    };
    walkModal(json('layouts/admin/partials/admin_board_form/_post_template_delete_modal.json'));

    const confirm = modalNodes.find((n) => n.id === 'post_template_delete_confirm');
    expect(confirm, '확인 단추가 있어야 한다').toBeTruthy();
    expect(String(confirm!.props.disabled ?? '')).toContain('_global.postTemplateDeleting');

    const click = (confirm!.actions ?? []).find((a: any) => a.type === 'click');
    expect(String(click?.if ?? ''), '실행 액션이 진행 표식으로 재진입을 막아야 한다').toContain('!_global.postTemplateDeleting');

    // 성공·실패 어느 쪽이든 표식을 내린다 — 내리지 않으면 다음 삭제가 영영 막힌다
    const serialized = JSON.stringify(click);
    expect(serialized.match(/"postTemplateDeleting":false/g)?.length ?? 0).toBeGreaterThanOrEqual(2);
    expect(serialized).toContain('"postTemplateDeleting":true');
  });
});
