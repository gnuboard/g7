import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

/**
 * 관리자 새글 모음 화면 레이아웃 계약
 *
 * 이 화면의 선택 키는 **집계 행 id** 다 — 글과 댓글이 번호를 각자 쓰므로 대상 번호(`target_id`)를
 * 선택 키로 쓰면 「글 12번」과 「댓글 12번」이 한 칸으로 합쳐지고, 둘 중 하나를 고르면 다른 쪽까지
 * 지워진다. 대신 삭제 요청에는 유형·게시판·대상 번호 세 값을 실어 보낸다.
 *
 * 선택 칸은 삭제 권한(`abilities.can_manage`)이 있을 때만 열린다 — 조회 권한만 가진 위임 관리자에게
 * 체크 칸을 보이면 고르고 누른 뒤 403 을 받는다.
 */
describe('관리자 새글 모음 레이아웃', () => {
  const layoutsDir = resolve(dirname(fileURLToPath(import.meta.url)), '../../../layouts/admin');

  const read = (relative: string): string => readFileSync(resolve(layoutsDir, relative), 'utf8');

  const pageRaw = read('admin_board_new_index.json');
  const page = JSON.parse(pageRaw) as { data_sources?: Array<Record<string, unknown>> };
  const filterRaw = read('partials/admin_board_new_index/_partial_filter.json');
  const modalRaw = read('partials/admin_board_new_index/_modal_bulk_delete.json');

  // @scenario surface=admin_screen
  // @effects board_new_screen_filters_come_from_query
  it('목록 데이터소스가 관리자 엔드포인트를 쓰고 필터를 URL 질의에서 읽는다', () => {
    const source = (page.data_sources ?? []).find((ds) => ds.id === 'adminNewList');

    expect(source, '관리자 목록 데이터소스가 있어야 한다').toBeTruthy();
    expect(source!.endpoint).toBe('/api/modules/sirsoft-board/admin/new');

    const params = source!.params as Record<string, string>;

    expect(params.page).toBe('{{query.page || 1}}');
    expect(params.per_page).toBe('{{query.per_page || 20}}');
    expect(params.view).toBe("{{query.view || 'all'}}");
    // 게시판·작성자·기간은 비었으면 보내지 않는다 — 기본값을 박으면 그 필터가 항상 걸린다
    expect(params.board).toBe('{{query.board}}');
    expect(params.user).toBe('{{query.user}}');
    expect(params.from).toBe('{{query.from}}');
    expect(params.to).toBe('{{query.to}}');
  });

  // @scenario surface=admin_screen
  // @effects board_new_admin_screen_uses_aggregate_row_id
  it('표의 선택 키가 집계 행 id 다 (글·댓글 번호 충돌을 피한다)', () => {
    expect(pageRaw).toContain('idField');
    expect(pageRaw).toContain('"id"');
    expect(pageRaw).toContain('selectionScope');
  });

  // @scenario surface=admin_screen
  // @effects board_new_screen_hides_bulk_delete_without_permission
  it('선택 칸이 삭제 권한으로 열린다', () => {
    expect(pageRaw).toContain('can_manage');
    expect(pageRaw).toContain('selectable');
  });

  // @scenario surface=admin_screen
  // @effects board_new_screen_selection_key_includes_type
  it('일괄 삭제가 유형·게시판·대상 번호를 함께 보낸다', () => {
    expect(modalRaw).toContain('/api/modules/sirsoft-board/admin/new');
    expect(modalRaw).toContain('type');
    expect(modalRaw).toContain('board');
    expect(modalRaw).toContain('target_id');
  });

  // @scenario surface=admin_screen
  // @effects board_new_admin_screen_uses_aggregate_row_id
  it('필터 화면이 작성자 입력칸을 둔다 (사용자 화면은 이름 클릭만 허용)', () => {
    expect(filterRaw).toContain('user');
  });

  // @scenario surface=admin_screen
  // @effects board_new_admin_screen_uses_aggregate_row_id
  it('표의 콜백 액션이 type="change" 로 선언된다 (선언이 없으면 선택이 전역에 모이지 않는다)', () => {
    // 2026-12-01 라이브 실측으로 발견: `type="change"` 없이 `<on event="onSelectionChange">` 만 두면
    // 체크 칸을 눌러도 선택이 전역 상태에 모이지 않고(checked 0) 「선택 삭제」가 계속 잠긴 채 남았다.
    // 같은 모듈의 다른 관리자 표(게시판 목록·글 목록·반응·신고·스크랩)는 모두 type="change" 를 둔다.
    const actionsOf = (node: unknown, found: Array<Record<string, unknown>> = []): Array<Record<string, unknown>> => {
      if (Array.isArray(node)) {
        for (const child of node) actionsOf(child, found);
        return found;
      }

      if (node && typeof node === 'object') {
        const record = node as Record<string, unknown>;
        const actions = record.actions;

        if (Array.isArray(actions)) {
          for (const action of actions) {
            if (action && typeof action === 'object') found.push(action as Record<string, unknown>);
          }
        }

        for (const value of Object.values(record)) actionsOf(value, found);
      }

      return found;
    };

    const callbackEvents = ['onSelectionChange', 'onSortChange', 'onPageChange'];
    const actions = actionsOf(JSON.parse(pageRaw)).filter(
      (action) => typeof action.event === 'string' && callbackEvents.includes(action.event as string),
    );

    expect(actions.length, '표 콜백 액션이 있어야 한다').toBeGreaterThan(0);

    for (const action of actions) {
      expect(action.type, `${action.event} 는 type="change" 여야 한다`).toBe('change');
    }
  });
});
