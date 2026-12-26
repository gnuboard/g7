// e2e:allow 레이아웃 계약(표현식·요청 본문) 검증 — 동작은 브라우저 실측과 tests/Playwright/specs/admin/board-groups.spec.ts 가 본다
/**
 * @file admin-board-group-surfaces.test.ts
 * @description 기존 관리자 화면에 더한 게시판 그룹 표면
 *
 * - 게시판 목록: 그룹 필터·「그룹별로 묶기」 요청 인자, 그룹이 없는 사이트는 필터를 그리지 않음, 그룹 관리자 안내
 * - 게시판 폼: 그룹 칸은 can_change_group 이 아니면 잠김, 권한 탭은 그룹 역할을 감추고 저장 때 보존
 * - 환경설정 일괄 적용: 세 번째 대상(그룹)과 요청 본문
 *
 * @scenario-manifest tests/scenarios/board-group-admin.yaml
 */

import { describe, it, expect } from 'vitest';
import indexLayout from '../../../layouts/admin/admin_board_index.json';
import cardBodyPartial from '../../../layouts/admin/partials/admin_board_index/_board_card_body.json';
import formBasicTab from '../../../layouts/admin/partials/admin_board_form/_tab_basic.json';
import formPermissionsTab from '../../../layouts/admin/partials/admin_board_form/_tab_permissions.json';
import bulkApplyModal from '../../../layouts/admin/partials/admin_board_settings/_bulk_apply_modal.json';
import bulkApplyTab from '../../../layouts/admin/partials/admin_board_settings/_tab_board_settings_bulk_apply.json';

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

/** 노드 id 로 하나를 찾는다 */
function byId(node: unknown, id: string): Node {
  const hit = collect(node, (n) => n.id === id)[0];
  expect(hit, `노드 ${id} 가 없습니다`).toBeTruthy();
  return hit;
}

/** `{{ ... }}` 표현식을 주어진 이름들로 평가한다 */
function evaluate(raw: unknown, scope: Record<string, unknown>): unknown {
  const expr = String(raw).trim().replace(/^\{\{(?:raw:)?/, '').replace(/\}\}$/, '');
  // eslint-disable-next-line no-new-func
  return new Function(...Object.keys(scope), `return (${expr});`)(...Object.values(scope));
}

describe('게시판 목록 그룹 필터', () => {
  const ds = (indexLayout as Node).data_sources.find((d: Node) => d.endpoint === '/api/modules/sirsoft-board/admin/boards');

  // @scenario surface=group_admin_list
  // @effects admin_board_list_group_filter
  it('그룹 필터와 묶기는 group·sort_by 인자로 간다', () => {
    expect(ds.params.group).toBe('{{query.group}}');
    expect(evaluate(ds.params.sort_by, { query: { grouped: '1' } })).toBe('group');
    expect(evaluate(ds.params.sort_by, { query: {} })).toBe('');
  });

  // @scenario surface=group_admin_list
  // @effects admin_board_list_group_filter
  it('그룹 선택은 값을 담기만 하고 검색 단추·Enter 가 검색어와 함께 적용한다(목록 화면 공통 조작)', () => {
    const select = byId(indexLayout, 'group_filter_select');
    expect(collect(select, (n) => n.handler === 'navigate')).toHaveLength(0);
    const hold = collect(select, (n) => n.handler === 'setState')[0];
    expect(hold?.params?.target).toBe('local');
    const submit = collect(byId(indexLayout, 'search_bar'), (n) => n.handler === 'navigate')[0];
    expect(evaluate(submit.params.query.group, { _local: { filter: { group: '5' } }, query: { group: '6' } })).toBe('5');
    expect(evaluate(submit.params.query.group, { _local: {}, query: { group: '6' } })).toBe('6');
    expect(evaluate(submit.params.query.group, { _local: {}, query: {} })).toBe('');
  });

  // @scenario surface=group_admin_list
  // @effects admin_board_list_group_filter
  it('그룹이 없는 사이트는 그룹 필터를 그리지 않는다(수용 기준 1)', () => {
    const cond = byId(indexLayout, 'group_filter_select').if;
    expect(evaluate(cond, { boards: { data: { available_groups: [] } } })).toBe(false);
    expect(evaluate(cond, { boards: { data: { available_groups: [{ id: 1 }] } } })).toBe(true);
  });

  // @scenario surface=group_admin_list
  // @effects admin_board_list_rows_carry_group
  it('카드의 그룹 줄은 row 만으로 판정한다 — 카드 그리드 안에서는 boards 데이터소스가 보이지 않는다', () => {
    const cond = byId(cardBodyPartial, 'board_group_row').if;
    expect(String(cond)).not.toContain('boards?.');
    expect(evaluate(cond, { row: { group: { id: 5, name: 'G' } } })).toBe(true);
    expect(evaluate(cond, { row: { group: null } })).toBe(false);
  });

  // @scenario surface=group_delegation
  // @effects group_admin_scoped_to_own_group
  it('그룹 관리자에게는 범위 안내를 보인다', () => {
    const cond = byId(indexLayout, 'group_scoped_notice').if;
    expect(evaluate(cond, { boards: { data: { abilities: { group_scoped: true } } } })).toBe(true);
    expect(evaluate(cond, { boards: { data: { abilities: {} } } })).toBe(false);
  });
});

describe('게시판 폼 그룹 칸', () => {
  // @scenario surface=group_delegation
  // @effects group_admin_cannot_change_board_group
  it('can_change_group 이 아니면 잠긴다(D3)', () => {
    const select = collect(formBasicTab, (n) => n.props?.['data-testid'] === 'board-form-group-select')[0];
    expect(select.props.name).toBe('board_group_id');
    const disabled = select.props.disabled;
    expect(evaluate(disabled, { _computed: { isReadOnly: false }, _local: { form: { abilities: { can_change_group: true } } } })).toBe(false);
    expect(evaluate(disabled, { _computed: { isReadOnly: false }, _local: { form: { abilities: { can_change_group: false } } } })).toBe(true);
  });

  // @scenario surface=group_membership
  // @effects group_role_follows_board_membership
  it('권한 탭은 그룹 역할을 감추고 바꿀 때 보존한다', () => {
    const text = JSON.stringify(formPermissionsTab);
    expect(text).toContain("filter(r => !String(r).startsWith('sirsoft-board.groups.'))");
    expect(text).toContain("filter(r => String(r).startsWith('sirsoft-board.groups.'))");
  });
});

describe('환경설정 일괄 적용 그룹 대상', () => {
  // @scenario surface=bulk_apply
  // @effects bulk_apply_group_target
  it('세 번째 대상 카드가 있다', () => {
    const card = byId(bulkApplyTab, 'bulk_apply_target_groups');
    const select = collect(card, (n) => n.handler === 'setState' && n.params?.bulkApplyTarget === 'groups');
    expect(select.length).toBeGreaterThan(0);
  });

  // @scenario surface=bulk_apply
  // @effects bulk_apply_group_target
  it('요청 본문은 대상별로 board_ids·group_ids 를 나눠 싣는다', () => {
    const call = collect(bulkApplyModal, (n) => n.handler === 'apiCall' && String(n.target ?? '').includes('bulk-apply'))[0];
    expect(call, '일괄 적용 요청이 없습니다').toBeTruthy();
    const body = call.params.body;
    const groups = evaluate(body, { _global: { bulkApplySnapshot: { fields: ['per_page'], target: 'groups', groupIds: [3], boardIds: [9] } } }) as Node;
    expect(groups).toEqual({ fields: ['per_page'], target: 'groups', apply_all: false, board_ids: [], group_ids: [3] });
    const legacy = evaluate(body, { _global: { bulkApplySnapshot: { fields: ['per_page'], applyAll: false, boardIds: [9] } } }) as Node;
    expect(legacy).toEqual({ fields: ['per_page'], target: 'boards', apply_all: false, board_ids: [9], group_ids: [] });
  });

  // @scenario surface=bulk_apply
  // @effects bulk_apply_snapshot_carries_group_target
  it('창을 열기 전 찍는 스냅숏이 대상(그룹)과 그룹 id 를 담는다', () => {
    const producer = collect(bulkApplyTab, (n) => n.handler === 'setState' && n.params?.bulkApplySnapshot !== undefined)[0];
    expect(producer, '스냅숏을 찍는 setState 가 없습니다').toBeTruthy();
    const local = (over: Node) => ({ bulkApplyFields: ['per_page'], bulkApplyAll: false, _bulkApplyBoardIds: [9], _bulkApplyGroupIds: [3, 4], form: { per_page: 33 }, ...over });
    const snap = (over: Node) => evaluate(producer.params.bulkApplySnapshot, { _local: local(over), _global: { activeBoardSettingsTab: 'basic_defaults' } }) as Node;

    expect(snap({ bulkApplyTarget: 'groups' })).toMatchObject({ target: 'groups', applyAll: false, groupIds: [3, 4], boardIds: [] });
    expect(snap({ bulkApplyTarget: 'boards' })).toMatchObject({ target: 'boards', groupIds: [], boardIds: [9] });
    expect(snap({ bulkApplyAll: true, bulkApplyTarget: 'groups' })).toMatchObject({ target: 'all', applyAll: true, groupIds: [] });

    // 그룹 대상인데 그룹을 하나도 고르지 않으면 창을 열지 않는다(스냅숏을 찍지 않는다)
    expect(evaluate(producer.if, { _local: local({ bulkApplyTarget: 'groups', _bulkApplyGroupIds: [] }) })).toBe(false);
    expect(evaluate(producer.if, { _local: local({ bulkApplyTarget: 'groups' }) })).toBe(true);
  });
});

describe('게시판 폼 그룹 칸 위치·안내·선택지', () => {
  const groups = [
    { id: 3, name: '공지', use_access_restriction: true, is_active: true },
    { id: 4, name: '자유', use_access_restriction: false, is_active: true },
    { id: 5, name: '보관', use_access_restriction: false, is_active: false },
  ];
  const $t = (key: string) => ({
    'sirsoft-board.admin.board.index.no_group': '그룹 없음',
    'sirsoft-board.admin.groups.badges.restricted': '제한',
    'sirsoft-board.admin.groups.badges.inactive': '사용 안 함',
  } as Record<string, string>)[key] ?? key;

  // @scenario surface=group_membership
  // @effects admin_board_form_group_field
  it('그룹 칸은 유형 칸과 한 줄에서 유형 바로 뒤에 온다 — 768 이상 두 칸은 그룹이 있을 때만', () => {
    const row = byId(formBasicTab, 'field_type_group_row');
    expect(row.children.map((c: Node) => c.id)).toEqual(['field_type', 'field_board_group']);
    expect(row.props.className).toContain('board:grid-cols-1');
    const wide = row.responsive['768-'].props.className;
    expect(evaluate(wide, { _local: { form: { board_groups: groups } } })).toContain('board:grid-cols-2');
    expect(evaluate(wide, { _local: { form: { board_groups: [] } } })).toContain('board:grid-cols-1');
    expect(evaluate(wide, { _local: { form: { board_groups: [] } } })).not.toContain('board:grid-cols-2');
    // 그룹이 없는 사이트는 그룹 칸 자체를 그리지 않는다(수용 기준 1)
    const field = byId(formBasicTab, 'field_board_group');
    expect(evaluate(field.if, { _local: { form: { board_groups: [] } } })).toBe(false);
    expect(evaluate(field.if, { _local: { form: { board_groups: groups } } })).toBe(true);
  });

  // @scenario surface=group_membership
  // @effects admin_board_form_group_field
  it('접근 제한 그룹을 골랐을 때만 D1 안내(board-form-group-restricted)를 보인다', () => {
    const notice = collect(formBasicTab, (n) => n.props?.['data-testid'] === 'board-form-group-restricted')[0];
    expect(notice).toBeTruthy();
    const pick = (id: unknown) => evaluate(notice.if, { _local: { form: { board_groups: groups, board_group_id: id } } });
    expect(pick(3)).toBe(true);
    expect(pick('3')).toBe(true);
    expect(pick(4)).toBe(false);
    expect(pick('')).toBe(false);
    expect(pick(null)).toBe(false);
  });

  // @scenario surface=group_membership
  // @effects admin_board_form_group_field
  it('선택지는 「그룹 없음」이 먼저고, 제한 그룹·사용 안 함 그룹에 꼬리표를 단다', () => {
    const select = collect(formBasicTab, (n) => n.props?.['data-testid'] === 'board-form-group-select')[0];
    const options = evaluate(select.props.options, { $t, _local: { form: { board_groups: groups } } }) as Node[];
    expect(options).toEqual([
      { value: '', label: '그룹 없음' },
      { value: 3, label: '공지 (제한)' },
      { value: 4, label: '자유' },
      { value: 5, label: '보관 (사용 안 함)' },
    ]);
  });
});

describe('게시판 목록 「그룹별로 묶기」 구획', () => {
  const $t = (key: string) => (key === 'sirsoft-board.admin.board.index.no_group' ? '그룹 없음' : key);
  const sectionsRoot = byId(indexLayout, 'grouped_sections');
  const sectionNode = collect(sectionsRoot, (n) => n.iteration?.item_var === 'section')[0];
  const nameNode = collect(sectionNode, (n) => typeof n.text === 'string' && n.text.includes('section.group.name'))[0];
  const chip = collect(sectionNode, (n) => typeof n.if === 'string' && n.if.includes('use_access_restriction'))[0];
  const openLink = collect(sectionNode, (n) => n.name === 'A' && n.text === '$t:sirsoft-board.admin.board.index.open_group_main')[0];
  const cardIteration = collect(sectionNode, (n) => n.iteration?.item_var === 'row')[0];

  // 서버가 sort_by=group 으로 그룹 순서 → 게시판 순서, 그룹 없는 게시판은 맨 뒤로 정렬해 보낸다
  const notice = { id: 7, name: '공지', slug: 'notice', use_access_restriction: true };
  const free = { id: 2, name: '자유', slug: 'free-zone', use_access_restriction: false };
  const rows = [
    { slug: 'n1', group: notice },
    { slug: 'n2', group: notice },
    { slug: 'f1', group: free },
    { slug: 'loose', group: null },
  ];

  // @scenario surface=group_admin_list
  // @effects admin_board_list_grouped_view
  it('묶기를 켜면 구획을, 끄면 기존 카드 표를 그린다', () => {
    const grid = byId(indexLayout, 'boards_card_grid');
    expect(evaluate(sectionsRoot.if, { query: { grouped: '1' } })).toBe(true);
    expect(evaluate(grid.if, { query: { grouped: '1' } })).toBe(false);
    expect(evaluate(sectionsRoot.if, { query: {} })).toBe(false);
    expect(evaluate(grid.if, { query: {} })).toBe(true);
  });

  // @scenario surface=group_admin_list
  // @effects admin_board_list_grouped_view
  it('구획은 그룹 순서대로 나오고 마지막이 「그룹 없음」이다', () => {
    const sections = evaluate(sectionNode.iteration.source, { boards: { data: { data: rows } } }) as Node[];
    expect(sections.map((s) => s.key)).toEqual(['g7', 'g2', 'none']);
    expect(sections.map((s) => s.boards.map((b: Node) => b.slug))).toEqual([['n1', 'n2'], ['f1'], ['loose']]);
    expect(sections[2].group).toBeNull();
    expect(cardIteration.iteration.source).toBe('{{section.boards}}');
    expect(evaluate(sectionNode.iteration.source, { boards: undefined })).toEqual([]);
  });

  // @scenario surface=group_admin_list
  // @effects admin_board_list_grouped_view
  it('구획 머리는 그룹 이름·제한 칩·「그룹 메인 열기」 링크, 「그룹 없음」 구획은 칩·링크가 없다', () => {
    const [g7, g2, none] = evaluate(sectionNode.iteration.source, { boards: { data: { data: rows } } }) as Node[];
    expect(evaluate(nameNode.text, { $t, section: g7 })).toBe('공지');
    expect(evaluate(nameNode.text, { $t, section: none })).toBe('그룹 없음');
    expect(evaluate(chip.if, { section: g7 })).toBe(true);
    expect(evaluate(chip.if, { section: g2 })).toBe(false);
    expect(evaluate(chip.if, { section: none })).toBe(false);
    expect(evaluate(openLink.if, { section: g7 })).toBe(true);
    expect(evaluate(openLink.if, { section: none })).toBe(false);
    expect(evaluate(openLink.props.href, { section: g2 })).toBe('/boards/group/free-zone');
  });
});
