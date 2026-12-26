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
  // @scenario surface=admin_screen
  // @effects board_new_admin_screen_range_info_hides_without_rows
  it('범위 문구가 응답의 from·to 로 그려지고 행이 없으면 DOM 에서 빠진다 (0–0 을 그리지 않는다)', () => {
    const nodes: Array<Record<string, unknown>> = [];
    const walk = (node: unknown): void => {
      if (Array.isArray(node)) {
        node.forEach(walk);
      } else if (node && typeof node === 'object') {
        nodes.push(node as Record<string, unknown>);
        Object.values(node as Record<string, unknown>).forEach(walk);
      }
    };
    walk(JSON.parse(pageRaw));

    const info = nodes.find((n) => JSON.stringify(n.props ?? {}).includes('"pagination_info"') || n.id === 'pagination_info');
    expect(info, '범위 문구 자리가 있어야 한다').toBeTruthy();

    const serialized = JSON.stringify(info);
    expect(serialized).toContain('pagination?.from');
    expect(serialized).toContain('pagination?.to');
    // 행이 없는 쪽(끝을 넘긴 쪽·조건에 맞는 글 없음)에는 범위가 없다 — 「총 0건 중 0–0」 을 그리지 않는다
    expect(String(info?.if ?? ''), '범위 문구는 행 범위가 있을 때만 그린다').toContain('pagination?.from');
  });
  // @scenario surface=admin_screen
  // @effects board_admin_user_text_bindings_are_raw
  it('사용자가 쓴 글자(제목·게시판 이름·작성자 이름)를 번역 면제(raw:)로 묶는다', () => {
    // 렌더러는 값을 끼운 뒤 문자열의 `$t:` 를 번역한다 — raw 가 없으면 제목에 적은 `$t:키` 가 번역 문구로 바뀐다
    expect(pageRaw).toContain("{{raw:row.title ?? ''}}");
    expect(pageRaw).toContain("{{raw:row.board_name ?? ''}}");
    expect(pageRaw).toContain("{{raw:row.author?.name ?? ''}}");
    expect(pageRaw).not.toMatch(/"text": "\{\{row\.(title|board_name|author\?\.name)\b/);

    const others: Array<[string, string[]]> = [
      ['admin_board_posts_index.json', ['{{raw:row.title}}']],
      ['partials/admin_board_post_detail/_post_card_content.json', ['{{raw:post?.data?.title}}', "{{raw:post?.data?.parent?.title ?? ''}}", '{{raw:post?.data?.navigation?.prev?.title}}', '{{raw:post?.data?.navigation?.next?.title}}']],
      ['partials/admin_board_post_detail/_reply_card_content.json', ['{{raw:item.title}}']],
      ['partials/admin_board_post_form/_parent_post.json', ['{{raw:form_meta?.data?.parent_post?.title}}']],
    ];

    for (const [file, bindings] of others) {
      const raw = read(file);
      for (const binding of bindings) {
        expect(raw, `${file} — ${binding}`).toContain(binding);
      }
    }
  });
  // @scenario surface=admin_screen
  // @effects board_new_admin_bulk_delete_blocks_reentry
  it('선택 삭제 확인 단추가 진행 중에는 다시 실행되지 않는다 (더블클릭에 삭제 요청이 두 번 나가지 않는다)', () => {
    const nodes: Array<Record<string, any>> = [];
    const walk = (node: unknown): void => {
      if (Array.isArray(node)) {
        node.forEach(walk);
      } else if (node && typeof node === 'object') {
        nodes.push(node as Record<string, any>);
        Object.values(node as Record<string, unknown>).forEach(walk);
      }
    };
    walk(JSON.parse(modalRaw));

    const confirm = nodes.find((n) => n.props?.['data-testid'] === 'admin-new-bulk-delete-confirm');
    expect(confirm, '확인 단추가 있어야 한다').toBeTruthy();
    expect(String(confirm!.props.disabled)).toContain('_global.newDeleteLoading');

    // 단추 비활성만으로는 다시 그려지기 전의 두 번째 클릭을 막지 못한다 — 실행 액션 자체가 진행 표식을 본다
    const click = (confirm!.actions ?? []).find((a: any) => a.type === 'click');
    expect(click, '클릭 액션이 있어야 한다').toBeTruthy();
    expect(String(click.if ?? ''), '실행 액션이 진행 표식으로 재진입을 막아야 한다').toContain('!_global.newDeleteLoading');
  });

  // @scenario surface=admin_screen
  // @effects board_new_admin_author_cell_matches_posts_list
  it('작성자 칸이 게시글 관리 목록과 같이 실명·이메일 풍선과 화면 낭독기용 실명 줄을 그린다', () => {
    expect(pageRaw).toContain('row.author?.real_name ? $t(\'sirsoft-board.common.real_name_label\'');
    expect(pageRaw).toContain('"data-testid": "author-real-name"');
    expect(pageRaw).toContain('board:sr-only');
    // 이름이 저장되지 않은 글도 게시글 관리 목록과 같은 문구를 보인다 — 빈 칸이면 배지가 여백만큼 밀리고 누구 글인지 모른다
    expect(pageRaw).toContain("{{raw:row.author?.name ?? $t('sirsoft-board.admin.posts.unknown_author')}}");
  });
  // @scenario surface=admin_screen
  // @effects board_admin_user_text_bindings_are_raw
  it('표에 넘기는 줄 데이터(data)를 번역 면제(raw:)로 묶는다 — 셀의 raw 보다 앞에서 번역되지 않게', () => {
    // 엔진은 컴포넌트 props 를 번역 단계에 통과시킨다. 표의 `data` 가 raw 가 아니면 셀이 그리기 전에 줄 데이터 안의
    // `$t:키` 가 번역돼(없는 키는 `$t:` 만 떨어져) 셀의 `{{raw:row.title}}` 가 이미 바뀐 글자를 받는다.
    expect(pageRaw).toContain('"data": "{{raw:adminNewList?.data?.data}}"');
    expect(read('admin_board_posts_index.json')).toContain('"data": "{{raw:posts?.data?.data}}"');
  });
});
