// e2e:allow 레이아웃 계약(표현식·조건·요청 본문) 검증 — 동작은 tests/Playwright/specs/admin/board-groups.spec.ts 와 브라우저 실측이 본다
/**
 * @file admin-board-groups.test.ts
 * @description 게시판 그룹 관리 화면(목록·삭제 창·순서 창·폼) 레이아웃 계약
 *
 * - 목록: 관리자 API 로 쪽 번호를 받아 그리고, 주소 복사는 서버가 만든 절대 주소(main_absolute_url)를 쓴다
 * - 순서 변경 버튼: can_reorder 이고 그룹이 둘 이상일 때만
 * - 삭제 창: 「해제」 경고(D4)는 제한 그룹일 때만, 소속 게시판이 없으면 본문은 release 로 간다
 * - 폼: 카드별 abilities 잠금(basic·access·admins·boards), 제한 켜짐 + 빈 명단이면 경고(S13)
 * - 소속 게시판 카드: 소속 변경 권한이 있을 때만 저장 본문에 board_ids 를 싣고, 다른 그룹에서 옮겨 오는 게시판·빠지는 게시판을 안내한다
 *
 * @scenario-manifest tests/scenarios/board-group-admin.yaml
 */

import { describe, it, expect } from 'vitest';
import { actionsOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';
import indexLayout from '../../../layouts/admin/admin_board_groups_index.json';
import deleteModal from '../../../layouts/admin/partials/admin_board_groups_index/_modal_board_group_delete.json';
import reorderModal from '../../../layouts/admin/partials/admin_board_groups_index/_modal_board_group_reorder.json';
import formLayout from '../../../layouts/admin/admin_board_group_form.json';
import accessCard from '../../../layouts/admin/partials/admin_board_group_form/_card_access.json';
import adminsCard from '../../../layouts/admin/partials/admin_board_group_form/_card_admins.json';
import basicCard from '../../../layouts/admin/partials/admin_board_group_form/_card_basic.json';
import boardsCard from '../../../layouts/admin/partials/admin_board_group_form/_card_boards.json';

type Node = Record<string, any>;

/** 트리에서 조건에 맞는 노드를 모두 모은다 */
function collect(node: unknown, pred: (n: Node) => boolean, out: Node[] = []): Node[] {
  if (Array.isArray(node)) {
    node.forEach((v) => collect(v, pred, out));
    return out;
  }
  if (node && typeof node === 'object') {
    if (pred(node as Node)) out.push(node as Node);
    Object.values(node).forEach((v) => collect(v, pred, out));
  }
  return out;
}

/** data-testid 로 노드 하나를 찾는다 */
function byTestId(node: unknown, testId: string): Node {
  const hit = collect(node, (n) => n.props?.['data-testid'] === testId)[0];
  expect(hit, `노드 ${testId} 가 없습니다`).toBeTruthy();
  return hit;
}

/** `{{ ... }}` 표현식을 주어진 이름들로 평가한다 */
function evaluate(raw: unknown, scope: Record<string, unknown>): unknown {
  const expr = String(raw).trim().replace(/^\{\{(?:raw:)?/, '').replace(/\}\}$/, '');
  // eslint-disable-next-line no-new-func
  return new Function(...Object.keys(scope), `return (${expr});`)(...Object.values(scope));
}

describe('그룹 목록', () => {
  // @scenario surface=group_crud
  // @effects group_admin_screens_wired
  it('관리자 그룹 API 를 쪽 번호와 함께 부른다', () => {
    const ds = (indexLayout as Node).data_sources.find((d: Node) => d.id === 'board_groups');
    expect(ds.endpoint).toBe('/api/modules/sirsoft-board/admin/board-groups');
    expect(ds.params.page).toContain('query.page');
    expect(ds.params.per_page).toContain('query.per_page');
  });

  // @scenario surface=group_crud
  // @effects group_admin_screens_wired
  it('목록 공통 조작 — 새로고침은 같은 쪽을 다시 받고, 쪽당 개수는 1쪽으로 돌아간다', () => {
    const refresh = byTestId(indexLayout, 'board-groups-refresh');
    const refetch = collect(refresh, (n) => n.handler === 'refetchDataSource')[0];
    expect(refetch?.params?.dataSourceId).toBe('board_groups');
    const perPage = byTestId(indexLayout, 'board-groups-per-page');
    const nav = collect(perPage, (n) => n.handler === 'navigate')[0];
    expect(nav.params.path).toBe('/admin/boards/groups');
    expect(nav.params.mergeQuery).toBe(true);
    expect(nav.params.query.page).toBe(1);
  });

  // @scenario surface=group_crud
  // @effects group_admin_screens_wired
  it('주소 복사는 서버가 만든 절대 주소를 클립보드에 넣는다', () => {
    const button = byTestId(indexLayout, 'board-group-copy-url-{{row.slug}}');
    const action = actionsOf(button)[0];
    expect(action.handler).toBe('sirsoft-board.copyToClipboard');
    expect(action.params.text).toContain('row.main_absolute_url');
    expect(JSON.stringify(indexLayout)).not.toContain('window.location');
  });

  // @scenario surface=group_crud
  // @effects group_reorder_full_set_only
  it('순서 변경 버튼은 늘 그리고, can_reorder 이고 그룹이 둘 이상일 때만 눌린다(받는 중에는 잠김)', () => {
    const button = byTestId(indexLayout, 'board-group-reorder-button');
    // 받기 전후로 단추가 생겼다 사라지면 머리 단추들이 밀린다(실측 T1-b: 새로고침 단추 124px 이동)
    expect(button.if).toBeUndefined();
    const disabled = button.props.disabled;
    const ds = (can: boolean, total: number) => ({ data: { abilities: { can_reorder: can }, pagination: { total } } });
    expect(evaluate(disabled, { board_groups: ds(true, 2), _global: {} })).toBe(false);
    expect(evaluate(disabled, { board_groups: ds(true, 1), _global: {} })).toBe(true);
    expect(evaluate(disabled, { board_groups: ds(false, 5), _global: {} })).toBe(true);
    expect(evaluate(disabled, { board_groups: undefined, _global: {} })).toBe(true);
    expect(evaluate(disabled, { board_groups: ds(true, 2), _global: { groupReorderLoading: true } })).toBe(true);
  });

  // @scenario surface=group_crud
  // @effects group_reorder_full_set_only
  it('순서 저장은 전체 그룹 id 를 group_ids 로 보낸다', () => {
    const text = JSON.stringify(reorderModal);
    expect(text).toContain('/api/modules/sirsoft-board/admin/board-groups/order');
    expect(text).toContain('group_ids');
  });
});

describe('그룹 삭제 창', () => {
  // @scenario surface=group_delete
  // @effects group_delete_release_or_move
  it('「해제」 경고(D4)는 제한 그룹일 때만 보인다', () => {
    const cond = byTestId(deleteModal, 'board-group-delete-release-warning').if;
    const state = (restricted: boolean) => ({ groupDelete: { preview: { group: { use_access_restriction: restricted } } } });
    expect(evaluate(cond, { _global: state(true) })).toBe(true);
    expect(evaluate(cond, { _global: state(false) })).toBe(false);
  });

  // @scenario surface=group_delete
  // @effects group_delete_release_or_move
  it('소속 게시판이 없으면 release, 있으면 고른 처리와 대상 그룹을 보낸다', () => {
    const call = collect(deleteModal, (n) => n.handler === 'apiCall' && n.params?.method === 'DELETE')[0];
    expect(call, 'DELETE 요청이 없습니다').toBeTruthy();
    const body = call.params.body;
    const empty = { _global: { groupDelete: { preview: { boards: [] }, action: 'move', target: 7 } } };
    const moving = { _global: { groupDelete: { preview: { boards: [{ id: 1 }] }, action: 'move', target: 7 } } };
    expect(evaluate(body.boards_action, empty)).toBe('release');
    expect(evaluate(body.target_group_id, empty)).toBeNull();
    expect(evaluate(body.boards_action, moving)).toBe('move');
    expect(evaluate(body.target_group_id, moving)).toBe(7);
  });

  // @scenario surface=group_delete
  // @effects group_delete_release_or_move
  it('창은 바깥 클릭으로도 닫힌다(9-0 닫기: ×·Esc·바깥 클릭)', () => {
    const modal = deleteModal.name === 'Modal' ? deleteModal : collect(deleteModal, (n) => n.name === 'Modal')[0];
    expect(modal, 'Modal 노드가 없습니다').toBeTruthy();
    expect(modal.props?.closeOnBackdropClick).not.toBe(false);
    expect(modal.props?.closeOnOverlayClick).not.toBe(false);
  });
});

describe('그룹 폼', () => {
  const computed = (formLayout as Node).computed;
  const scope = (route: Node, abilities: Node, metaAbilities: Node = {}) => ({
    route,
    board_group: { data: { abilities } },
    group_form_meta: { data: { abilities: metaAbilities } },
  });

  // @scenario surface=group_delegation
  // @effects group_admin_edits_access_only
  it('카드별 잠금은 abilities 를 따른다 — 그룹 관리자는 명단만 고친다', () => {
    const groupAdmin = scope({ id: 3 }, { can_update: false, can_manage_access: true, can_manage_admins: false });
    expect(evaluate(computed.basicLocked, groupAdmin)).toBe(true);
    expect(evaluate(computed.accessLocked, groupAdmin)).toBe(false);
    expect(evaluate(computed.adminsLocked, groupAdmin)).toBe(true);

    const creator = scope({}, {}, { can_manage_admins: true });
    expect(evaluate(computed.basicLocked, creator)).toBe(false);
    expect(evaluate(computed.accessLocked, creator)).toBe(false);
    expect(evaluate(computed.adminsLocked, creator)).toBe(false);
  });

  // @scenario surface=group_crud
  // @effects group_admin_screens_wired
  it('폼 메타 성공 처리는 응답의 defaults 만 보고 폼을 세운다 — 성공 문맥엔 route 가 없어 화면 갈래는 mode 로 서버에 넘긴다(부채 D23)', () => {
    const ds = (formLayout as Node).data_sources.find((d: Node) => d.id === 'group_form_meta');
    expect(evaluate(ds.params.mode, { route: { id: 5 } })).toBe('edit');
    expect(evaluate(ds.params.mode, { route: {} })).toBe('create');

    const setState = ds.onSuccess.find((a: Node) => a.handler === 'setState');
    expect(String(setState.if)).not.toMatch(/route/);
    // 성공 문맥 그대로({response}) — 수정 화면 응답(defaults null)은 폼을 덮지 않고, 새 그룹 응답은 덮는다
    expect(evaluate(setState.if, { response: { data: { data: { defaults: null } } } })).toBe(false);
    expect(evaluate(setState.if, { response: { data: { data: { defaults: { slug: '' } } } } })).toBe(true);
  });

  // @scenario surface=group_delegation
  // @effects group_admin_edits_access_only
  it('입력이 잠금 computed 에 묶여 있다', () => {
    const toggle = collect(accessCard, (n) => n.name === 'Toggle' && n.props?.name === 'use_access_restriction')[0];
    expect(toggle, '접근 제한 토글이 없습니다').toBeTruthy();
    expect(toggle.props.disabled).toContain('_computed.accessLocked');
    expect(JSON.stringify(basicCard)).toContain('_computed.basicLocked');
    expect(JSON.stringify(adminsCard)).toContain('_computed.adminsLocked');
  });

  // @scenario surface=group_access_save
  // @effects group_admin_member_search_reason_shown
  it('회원 조회 권한이 없으면 까닭을 보이고 회원 목록을 부르지 않는다', () => {
    const denied = (can?: boolean) => evaluate(computed.memberSearchDenied, { group_form_meta: { data: { abilities: can === undefined ? {} : { can_search_users: can } } } });
    expect(denied(false)).toBe(true);
    expect(denied(true)).toBe(false);
    expect(denied()).toBe(false); // 받는 중에는 안내를 띄우지 않는다

    const notice = byTestId(accessCard, 'board-group-access-search-denied');
    expect(evaluate(notice.if, { _computed: { memberSearchDenied: true, accessLocked: false } })).toBe(true);
    expect(evaluate(notice.if, { _computed: { memberSearchDenied: false, accessLocked: false } })).toBe(false);
    expect(evaluate(notice.if, { _computed: { memberSearchDenied: true, accessLocked: true } })).toBe(false);

    // 칸 아래에 두면 펼친 목록이 안내를 덮는다 — 칸보다 위에 놓는다
    const users = collect(accessCard, (n) => n.id === 'group_access_users')[0];
    const order = users.children.map((c: any) => c.props?.['data-testid']).filter(Boolean);
    expect(order).toEqual(['board-group-access-search-denied', 'board-group-access-users']);

    const search = collect(accessCard, (n) => n.handler === 'apiCall' && n.target === '/api/admin/users')[0];
    const ctx = (memberSearchDenied: boolean) => ({ $event: { target: { value: '김' } }, _computed: { memberSearchDenied } });
    expect(evaluate(search.if, ctx(false))).toBe(true);
    expect(evaluate(search.if, ctx(true))).toBe(false);

    // 요청을 보내지 않을 때도 검색어는 담는다 — 비워 두면 칸이 받는 중으로 보고 「로딩 중」이 끝나지 않는다
    const settle = collect(accessCard, (n) => n.handler === 'setState' && String(n.if ?? '').includes('memberSearchDenied'))[0];
    expect(evaluate(settle.if, ctx(true))).toBe(true);
    expect(evaluate(settle.if, ctx(false))).toBe(false);
    expect(evaluate(settle.params.accessSearchTerm, ctx(true))).toBe('김');
  });

  // @scenario surface=group_access_save
  // @effects empty_access_list_warned
  it('제한 켜짐 + 빈 명단이면 경고한다(S13)', () => {
    const cond = byTestId(accessCard, 'board-group-access-empty-warning').if;
    const form = (on: boolean, users: string[], roles: number[]) => ({ _local: { form: { use_access_restriction: on, access_user_uuids: users, access_role_ids: roles } } });
    expect(evaluate(cond, form(true, [], []))).toBe(true);
    expect(evaluate(cond, form(true, ['u'], []))).toBe(false);
    expect(evaluate(cond, form(false, [], []))).toBe(false);
  });
});

describe('그룹 폼 — 소속 게시판 카드', () => {
  const computed = (formLayout as Node).computed;
  const $t = (key: string, params: Record<string, unknown> = {}) => `${key}:${JSON.stringify(params)}`;
  const options = [
    { id: 1, slug: 'free', name: '자유', board_group_id: null, group_name: null },
    { id: 2, slug: 'vip', name: 'VIP', board_group_id: 9, group_name: '다른 그룹' },
    { id: 3, slug: 'mine', name: '내 게시판', board_group_id: 5, group_name: '이 그룹' },
  ];

  // @scenario surface=group_boards_card
  // @effects group_boards_card_group_admin_blocked
  it('잠금은 소속 변경 능력(can_change_boards)을 따른다 — 수정은 상세, 새 그룹은 폼 메타', () => {
    const edit = (can: boolean) => ({ route: { id: 5 }, board_group: { data: { abilities: { can_change_boards: can } } }, group_form_meta: { data: { abilities: {} } } });
    expect(evaluate(computed.boardsLocked, edit(false))).toBe(true);
    expect(evaluate(computed.boardsLocked, edit(true))).toBe(false);
    const create = (can: boolean) => ({ route: {}, board_group: undefined, group_form_meta: { data: { abilities: { can_change_boards: can } } } });
    expect(evaluate(computed.boardsLocked, create(true))).toBe(false);
    expect(evaluate(computed.boardsLocked, create(false))).toBe(true);
  });

  // @scenario surface=group_boards_card
  // @effects group_boards_card_add_move_release
  it('저장 본문은 잠기지 않았을 때만 board_ids 를 싣는다(새 그룹·수정 모두)', () => {
    const calls = collect(formLayout, (n) => n.handler === 'apiCall' && ['POST', 'PUT'].includes(n.params?.method) && !String(n.target ?? '').includes('/access'));
    expect(calls.length).toBe(2);
    for (const call of calls) {
      const scope = (locked: boolean) => ({ _local: { form: { name: {}, board_ids: ['1', 2] } }, _computed: { adminsLocked: true, boardsLocked: locked } });
      expect((evaluate(call.params.body, scope(false)) as Node).board_ids).toEqual([1, 2]);
      expect('board_ids' in (evaluate(call.params.body, scope(true)) as Node)).toBe(false);
    }
  });

  // @scenario surface=group_boards_card
  // @effects group_boards_card_add_move_release
  it('다른 그룹 게시판은 주황 태그와 이동 안내, 빠지는 지금 소속 게시판은 해제 안내를 보인다', () => {
    const select = byTestId(boardsCard, 'board-group-boards');
    expect(select.props.disabled).toBeUndefined();
    // 새 그룹 화면에는 그룹 상세(board_group)가 없다 — 엔진은 없는 이름을 undefined 로 푼다(SafeExpressionEvaluator resolveIdentifier)
    const scope = (ids: number[]) => ({ $t, board_group: undefined, group_form_meta: { data: { board_options: options } }, _local: { form: { id: 5, board_ids: ids, boards: [{ id: 3, name: '내 게시판' }] } }, _computed: { boardsLocked: false } });
    expect(evaluate(select.props.tagVariants, scope([]))).toEqual({ 2: 'amber' });
    // 일반 선택 태그는 칩으로 또렷해야 한다 — gray 는 회색 바탕·보통 굵기라 「회색 상자에 글자만」으로 보였다(그래서 blue 로 정했다)
    expect(select.props.defaultVariant).toBe('blue');
    const labels = (evaluate(select.props.options, scope([])) as Node[]).map((o) => o.label);
    expect(labels[1]).toContain('boards_current_group');
    expect(labels[0]).toBe('자유 (free)');
    expect(labels[2]).toBe('내 게시판 (mine)');

    const move = byTestId(boardsCard, 'board-group-boards-move-notice').if;
    expect(evaluate(move, scope([1, 3]))).toBe(false);
    expect(evaluate(move, scope([2, 3]))).toBe(true);

    const release = byTestId(boardsCard, 'board-group-boards-release-notice').if;
    expect(evaluate(release, scope([1, 3]))).toBe(false);
    expect(evaluate(release, scope([1]))).toBe(true);
  });

  // @scenario surface=group_boards_card
  // @effects group_boards_card_group_admin_blocked
  it('잠기면 선택 대신 읽기 전용 이름 목록을 보인다', () => {
    const json = JSON.stringify(boardsCard);
    expect(json).toContain('board-group-board-names');
    expect(json).toContain('board-group-boards-locked');
    const readonly = collect(boardsCard, (n) => n.id === 'group_boards_readonly_row')[0];
    const selectRow = collect(boardsCard, (n) => n.id === 'group_boards_select_row')[0];
    expect(readonly.if).toBe('{{_computed.boardsLocked}}');
    expect(selectRow.if).toBe('{{!_computed.boardsLocked}}');
  });

  // @scenario surface=group_boards_card
  // @effects group_boards_card_add_move_release
  it('저장으로 옮겨 온 게시판은 새로고침 전에도 「지금 원래 그룹」·주황·이동 안내가 남지 않는다(다시 받은 상세 board_ids 기준)', () => {
    // 저장 성공 뒤 다시 받는 것은 그룹 상세(board_group)뿐이다 — 선택지(group_form_meta)는 옮기기 전 소속 그룹을 그대로 들고 있다
    const select = byTestId(boardsCard, 'board-group-boards');
    const move = byTestId(boardsCard, 'board-group-boards-move-notice').if;
    const saved = { $t, board_group: { data: { board_ids: [2, 3] } }, group_form_meta: { data: { board_options: options } }, _local: { form: { id: 5, board_ids: [2, 3], boards: [{ id: 2, name: '옮겨 온 게시판' }, { id: 3, name: '내 게시판' }] } }, _computed: { boardsLocked: false } };
    expect(evaluate(move, saved)).toBe(false);
    expect(evaluate(select.props.tagVariants, saved)).toEqual({});
    const labels = (evaluate(select.props.options, saved) as Node[]).map((o) => o.label);
    expect(labels[1]).not.toContain('boards_current_group');
  });
});
