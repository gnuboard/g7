/**
 * @file admin-page-placements.test.tsx
 * @description 관리자 「페이지 › 화면 노출」 화면 — 자리 탭이 서버가 준 자리 목록으로 그려지는지(목록 위 선택 상자 없음), 항목 행과
 * 순서, 일괄 변경 줄이 고른 행이 있을 때만 나오는지, 상한과 등록되지 않은 자리에서 올리기 단추가 잠기고 흐려지는지, 조회 전용이면
 * 저장 계열 단추가 없는지, 저장 요청의 주소와 본문, 실패 갈래(검증 오류는 창 안, 그 밖은 알림)를 본다.
 * 화면은 레이아웃 엔진으로 실제로 그리고(관리자 부품은 대역), 배선은 구운 레이아웃 JSON 으로 본다. (매니페스트 page-placements-admin-screen.yaml)
 *
 * @vitest-environment jsdom
 */
import { afterEach, describe, expect, it } from 'vitest';
import { fireEvent, waitFor } from '@testing-library/react';
import { createLayoutTest } from '@core/template-engine/__tests__/utils/layoutTestUtils';
import layout from '../../../layouts/admin/admin_page_placements.json';
import pageList from '../../../layouts/admin/admin_page_list.json';
import routes from '../../../routes/admin.json';
import ko from '../../../lang/ko.json';
import en from '../../../lang/en.json';
import koAdmin from '../../../lang/partial/ko/admin.json';
import enAdmin from '../../../lang/partial/en/admin.json';
import { actionsOf as nodeActions } from '@core/template-engine/__tests__/utils/layoutShapeUtils';
import { actionsOf, adminRegistry, collect, evaluate, evaluateComputed, findById, findByTestId, koTranslations, pick, translationKeys, type AnyNode } from './placementTestHelpers';

const SOURCES = ['placementPositions', 'placements'];
const API = '/api/modules/sirsoft-page/admin/placements';

/** 자리 한 건(자리 목록 응답) */
const position = (key: string, extra: AnyNode = {}): AnyNode => ({
  key,
  label_key: `sirsoft-page.admin.placement.position.${key}`,
  label: null,
  registered: true,
  limit: 5,
  count: 0,
  active_count: 0,
  in_template: true,
  ...extra,
});

/** 자리 목록 응답 */
const positionsResponse = (positions: AnyNode[], canUpdate = true) => ({ data: { positions, abilities: { can_update: canUpdate } } });

/** 항목 한 건(관리 목록 응답) */
const row = (id: number, positionKey: string, title: string, extra: AnyNode = {}): AnyNode => ({
  id,
  position: positionKey,
  page_id: id + 100,
  page: { id: id + 100, slug: `page-${id}`, title, published: true, url: `/page/page-${id}` },
  sort_order: id,
  is_active: true,
  show_title: false,
  show_more_link: false,
  max_height: null,
  empty_locale: 'hide',
  abilities: { can_update: true },
  ...extra,
});

/** 항목 목록 응답 */
const itemsResponse = (positionKey: string, items: AnyNode[]) => ({ data: { position: positionKey, items } });

const builtin = [position('home_content_top', { count: 3, active_count: 2 }), position('home_content_bottom')];
const threeRows = [
  row(1, 'home_content_top', '회사 소개', { show_more_link: true, max_height: 320 }),
  row(2, 'home_content_top', '이용 안내', { show_title: true, empty_locale: 'fallback' }),
  row(3, 'home_content_top', '알림', { is_active: false }),
];

let cleanups: Array<() => void> = [];

/**
 * 화면을 그린다.
 *
 * @param positions 자리 목록 응답
 * @param items 항목 목록 응답
 * @param query 주소 쿼리
 * @returns 컨테이너와 테스트 도구
 */
async function renderScreen(positions: unknown, items: unknown, query: Record<string, string> = {}) {
  const test = createLayoutTest(layout as any, { componentRegistry: adminRegistry() as any, queryParams: query, translations: koTranslations, locale: 'ko' });
  test.mockApi('placementPositions', { response: positions });
  test.mockApi('placements', { response: items });
  const result = await test.render();
  cleanups.push(test.cleanup);

  return { container: result.container as HTMLElement, test };
}

/**
 * 행의 체크상자를 눌러 고르거나 푼다 — 상태가 바뀐 화면이 다시 그려질 때까지 기다린다.
 *
 * @param container 화면
 * @param test 테스트 도구
 * @param id 항목 id
 */
async function pickRow(container: HTMLElement, test: any, id: number): Promise<void> {
  const before = JSON.stringify(test.getState()._global.pagePlacementSelected ?? []);
  fireEvent.click(container.querySelector(`[data-testid="page-placement-check-${id}"]`) as HTMLInputElement);
  await waitFor(() => expect(JSON.stringify(test.getState()._global.pagePlacementSelected ?? [])).not.toBe(before));
  await test.rerender();
}

/** computed 를 응답과 주소로 평가한다 */
const computedFor = (scope: Record<string, unknown>) => evaluateComputed(layout as AnyNode, scope, SOURCES);

afterEach(() => {
  cleanups.forEach((cleanup) => cleanup());
  cleanups = [];
});

describe('실패 처리와 접근성 계약', () => {
  // @scenario case=surface_list_failure_silent
  // @effects placement_list_failure_shown_once
  it('항목 목록 받기 실패는 화면 안 안내만 보이고 시스템 토스트를 겹쳐 띄우지 않는다(기본 처리를 삼킨다)', () => {
    const ds = ((layout as AnyNode).data_sources as AnyNode[]).find((d) => d.id === 'placements')!;
    expect(ds.errorHandling?.default).toEqual({ handler: 'suppress' });
  });

  // @scenario case=surface_candidates_aria
  // @effects placement_candidates_are_toggle_buttons
  it('올리기 창의 후보는 Tab 으로 하나씩 고르는 단추라 listbox/option 역할 대신 눌림 상태(aria-pressed)로 고른 것을 알린다', () => {
    const list = collect(layout as AnyNode, (n) => n.id === 'placement_add_candidates' || n.props?.id === 'placement_add_candidates')[0];
    expect(list).toBeDefined();
    expect(list.props?.role).not.toBe('listbox');
    const button = collect(list, (n) => String(n.props?.['data-testid'] ?? '').startsWith('page-placement-candidate-'))[0];
    expect(button.props?.role).toBeUndefined();
    expect(button.props?.['aria-selected']).toBeUndefined();
    expect(String(button.props?.['aria-pressed'])).toContain('pagePlacementAdd?.pageId === cand.id');
  });

  // @scenario case=surface_candidates_left_aligned
  // @effects placement_candidates_left_aligned
  it('올리기 창의 후보 행은 제목과 주소를 왼쪽부터 놓는다 — 관리자 단추 기본 클래스(.button)의 가운데 정렬을 덮는다', () => {
    // 관리자 템플릿의 Button 은 모든 단추에 .button(inline-flex justify-center)을 붙인다. 행에 가로 정렬을 적지 않으면
    // 제목, 주소, 미발행 뱃지가 행 가운데로 몰려 줄마다 시작 위치가 들쭉날쭉해진다(text-left 는 flex 항목 배치에 닿지 않는다).
    const list = collect(layout as AnyNode, (n) => n.id === 'placement_add_candidates' || n.props?.id === 'placement_add_candidates')[0];
    const button = collect(list, (n) => String(n.props?.['data-testid'] ?? '').startsWith('page-placement-candidate-'))[0];
    const className = String(button.props?.className ?? '');
    expect(className).toContain('page:flex ');
    expect(className).toContain('page:justify-start');
  });
});

describe('자리 탭 — 서버가 준 자리 목록으로 그린다', () => {
  // @scenario case=surface_position_tabs
  // @effects placement_tabs_follow_registry
  it('탭 수는 등록된 자리 수와 같고 괄호에 올린 항목 수가 붙는다. 주소에 자리가 없으면 첫 자리가 활성이다', async () => {
    const { container } = await renderScreen(positionsResponse(builtin), itemsResponse('home_content_top', threeRows));

    const tabs = Array.from(container.querySelectorAll('#placement_position_tabs [role="tab"]'));
    expect(tabs.map((tab) => tab.textContent)).toEqual(['홈 본문 위 (3)', '홈 본문 아래 (0)']);
    expect(tabs.map((tab) => tab.getAttribute('aria-selected'))).toEqual(['true', 'false']);
    expect(tabs.map((tab) => tab.getAttribute('data-href'))).toEqual(['/admin/pages/placements?position=home_content_top', '/admin/pages/placements?position=home_content_bottom']);
  });

  // @scenario case=surface_position_tabs_extended
  // @effects placement_tabs_follow_registry
  it('확장이 자리를 더하면 같은 줄에 탭이 늘고(이름은 확장이 준 글자), 등록되지 않은 위치는 그 이름으로 줄 끝에 붙는다', async () => {
    const positions = [...builtin, position('acme_event_content', { label_key: null, label: '이벤트 본문', count: 2 }), position('old_content', { label_key: null, label: 'old_content', registered: false, limit: 0, count: 1, in_template: false })];
    const { container } = await renderScreen(positionsResponse(positions), itemsResponse('acme_event_content', []), { position: 'acme_event_content' });

    const tabs = Array.from(container.querySelectorAll('#placement_position_tabs [role="tab"]'));
    expect(tabs.map((tab) => tab.textContent)).toEqual(['홈 본문 위 (3)', '홈 본문 아래 (0)', '이벤트 본문 (2)', '등록되지 않은 위치: old_content (1)']);
    expect(tabs.map((tab) => tab.getAttribute('aria-selected'))).toEqual(['false', 'false', 'true', 'false']);
  });

  // @scenario case=surface_no_select_above_list
  // @effects placement_position_switch_is_tabs_not_select
  it('자리 전환은 탭이다 — 본문에 선택 상자(select)를 두지 않고, 탭 목록을 레이아웃에 박지 않는다', async () => {
    const { container } = await renderScreen(positionsResponse(builtin), itemsResponse('home_content_top', threeRows));
    expect(container.querySelectorAll('select')).toHaveLength(0);

    const content = (layout as AnyNode).slots.content;
    expect(collect(content, (n) => n.name === 'Select')).toHaveLength(0);
    const tabs = findById(layout, 'placement_position_tabs')!;
    expect(tabs.name).toBe('TabNavigation');
    expect(tabs.props.tabs).toBe('{{_computed.positionTabs}}');
    expect(JSON.stringify((layout as AnyNode).slots)).not.toContain('home_content_top');
    // 줄이 넘치면 줄바꿈 대신 가로로 민다
    expect(findById(layout, 'placement_tabs_scroll')!.props.className).toContain('page:overflow-x-auto');
  });

  // @scenario case=surface_position_tab_change
  // @effects placement_tab_change_clears_selection_and_updates_query
  it('탭을 누르면 선택과 임시 순서를 비우고 주소의 position 을 바꾼다. 목록 데이터 소스는 그 position 으로 다시 받는다', () => {
    const tabs = findById(layout, 'placement_position_tabs')!;
    const change = nodeActions(tabs).find((a: AnyNode) => a.event === 'onTabChange')!;
    expect(actionsOf(change, 'setState')[0].params).toMatchObject({ target: 'global', pagePlacementSelected: [], pagePlacementOverride: null });
    const navigate = actionsOf(change, 'navigate')[0];
    // 목록 화면에서 이고 온 검색·필터·쪽 번호는 그대로 두고 position 만 바꾼다
    expect(navigate.params).toMatchObject({ path: '/admin/pages/placements', mergeQuery: true, replace: true, query: { position: '{{$args[0]}}' } });

    const source = (layout as AnyNode).data_sources.find((ds: AnyNode) => ds.id === 'placements');
    expect(source.endpoint).toBe(API);
    expect(source.params).toEqual({ position: '{{query.position}}' });
    expect(source.auth_required).toBe(true);
  });

  // @scenario case=surface_section_tabs
  // @effects page_screens_share_section_tabs
  it('페이지 목록 화면과 이 화면 위에 [목록][화면 노출] 탭 줄이 있고 서로를 가리킨다', () => {
    for (const [doc, active] of [[layout, 'placements'], [pageList, 'list']] as Array<[AnyNode, string]>) {
      const tabs = findById(doc, 'page_section_tabs')!;
      expect(tabs.name).toBe('TabNavigation');
      expect(tabs.props.activeTabId).toBe(active);
      expect(tabs.props.tabs.map((tab: AnyNode) => [tab.id, tab.href])).toEqual([['list', '/admin/pages'], ['placements', '/admin/pages/placements']]);
      // 누른 탭에 따라 정해진 두 주소로만 가고, 목록의 검색·필터·쪽 번호를 주소에 실은 채 옮긴다
      const change = nodeActions(tabs).find((a: AnyNode) => a.event === 'onTabChange')!;
      expect(change.handler).toBe('switch');
      const moves = actionsOf(change, 'navigate').map((a) => a.params);
      expect(moves.map((m) => m.path)).toEqual(['/admin/pages', '/admin/pages/placements']);
      for (const move of moves) expect(move).toMatchObject({ mergeQuery: true, query: {} });
      expect(JSON.stringify(change)).toContain('"list"');
    }
  });

  // @scenario case=surface_route
  // @effects placements_route_registered_before_id_pattern
  it('관리 라우트 */admin/pages/placements 가 :id 패턴보다 먼저 잡힌다', () => {
    const paths = (routes as AnyNode).routes.map((r: AnyNode) => r.path);
    const index = paths.indexOf('*/admin/pages/placements');
    expect(index).toBeGreaterThanOrEqual(0);
    expect(index).toBeLessThan(paths.indexOf('*/admin/pages/:id/edit'));
    expect(index).toBeLessThan(paths.indexOf('*/admin/pages/:id'));
    expect((routes as AnyNode).routes[index]).toMatchObject({ layout: 'admin_page_placements', auth_required: true });
  });
});

describe('항목 목록', () => {
  // @scenario case=surface_rows
  // @effects placement_rows_render_in_server_order
  it('항목을 서버가 준 순서대로 그리고 제목, 주소, 표시 설정 요약, 켜짐 스위치를 보인다', async () => {
    const { container } = await renderScreen(positionsResponse(builtin), itemsResponse('home_content_top', threeRows));

    const rows = Array.from(container.querySelectorAll('[data-testid^="page-placement-row-"]')) as HTMLElement[];
    expect(rows.map((r) => r.getAttribute('data-testid'))).toEqual(['page-placement-row-1', 'page-placement-row-2', 'page-placement-row-3']);
    expect(rows.map((r) => r.querySelector('[data-testid^="page-placement-title-"]')?.textContent)).toEqual(['회사 소개', '이용 안내', '알림']);
    expect(rows[0].querySelector('a')?.getAttribute('href')).toBe('/page/page-1');
    expect(rows[0].textContent).toContain('제목 숨김 · 더 보기 켬 · 높이 320px · 번역 없으면 숨김');
    expect(rows[1].textContent).toContain('제목 보임 · 더 보기 끔 · 높이 제한 없음 · 기본 언어로 대신');
    expect(rows.map((r) => r.querySelector('[role="switch"]')?.getAttribute('aria-checked'))).toEqual(['true', 'true', 'false']);
    expect(rows.map((r) => r.getAttribute('data-placement-active'))).toEqual(['true', 'true', 'false']);
    expect(rows[0].querySelector('[role="switch"]')?.getAttribute('aria-label')).toBe('회사 소개 노출');
    // 머리글 — 지금 노출 중인 수와 상한
    expect(container.querySelector('#placement_active_count')?.textContent).toBe('지금 노출 중 2개');
    expect(container.querySelector('#placement_limit_count')?.textContent).toBe('5개까지 (3/5)');
    expect(container.querySelector('#placement_list_empty')).toBeNull();
  });

  // @scenario case=surface_rows_empty
  // @effects placement_empty_list_shows_guidance
  it('올린 항목이 없으면 빈 안내와 「0/5」를 보이고 올리기 단추는 열려 있다', async () => {
    const { container } = await renderScreen(positionsResponse(builtin), itemsResponse('home_content_bottom', []), { position: 'home_content_bottom' });

    expect(container.querySelector('#placement_list_empty')?.textContent).toBe('이 자리에 올린 페이지가 없습니다');
    expect(container.querySelector('#placement_limit_count')?.textContent).toBe('5개까지 (0/5)');
    expect(container.querySelectorAll('[data-testid^="page-placement-row-"]')).toHaveLength(0);
    const add = container.querySelector('[data-testid="page-placement-add"]') as HTMLButtonElement;
    expect(add.disabled).toBe(false);
    expect(add.className).not.toContain('page-placement-disabled');
  });

  // @scenario case=surface_stale_response
  // @effects placement_rows_ignore_other_position_response
  it('앞 자리의 응답이 남아 있는 동안에는 그 항목을 새 자리의 목록으로 그리지 않는다', () => {
    const c = computedFor({ placementPositions: positionsResponse(builtin), placements: itemsResponse('home_content_top', threeRows), query: { position: 'home_content_bottom' } });
    expect(c.currentPosition).toBe('home_content_bottom');
    expect(c.items).toEqual([]);
  });

  // @scenario case=surface_reorder
  // @effects placement_reorder_saves_immediately
  it('끌어 놓으면 화면 순서를 먼저 바꾸고 그 자리 id 전체를 새 순서로 바로 저장한다. 실패하면 임시 순서를 지운다', () => {
    const list = findById(layout, 'placement_list')!;
    expect(list.sortable).toMatchObject({ itemVar: 'row', itemKey: 'id', strategy: 'verticalList', handle: '[data-drag-handle]' });
    const end = nodeActions(list).find((a: AnyNode) => a.event === 'onSortEnd')!;
    expect(end.if).toBe('{{!_global.pagePlacementBusy}}');
    const draft = actionsOf(end, 'setState')[0].params;
    expect(draft.pagePlacementBusy).toBe('reorder');
    expect(draft.pagePlacementOverride).toEqual({ position: '{{_computed.currentPosition}}', items: '{{$sortedItems}}' });
    expect(collect(end, (n) => n.actionRef === 'submitPlacementOrder')).toHaveLength(1);

    const submit = (layout as AnyNode).named_actions.submitPlacementOrder;
    expect(submit.target).toBe(`${API}/reorder`);
    expect(submit.params.method).toBe('PATCH');
    const scope = { _global: { pagePlacementOverride: { position: 'home_content_top', items: [threeRows[2], threeRows[0], threeRows[1]] } } };
    expect(evaluate(submit.params.body.ids, scope)).toEqual([3, 1, 2]);
    expect(submit.params.body.position).toBe('{{_computed.currentPosition}}');
    expect(JSON.stringify(submit.onSuccess)).toContain('"dataSourceId":"placements"');
    const failState = actionsOf(submit.onError, 'setState')[0].params;
    expect(failState).toMatchObject({ pagePlacementBusy: null, pagePlacementOverride: null });
    expect(actionsOf(submit.onError, 'toast')[0].params.type).toBe('error');

    // 목록을 다시 받으면 임시 순서가 지워져 서버 값으로 돌아간다
    const source = (layout as AnyNode).data_sources.find((ds: AnyNode) => ds.id === 'placements');
    expect(JSON.stringify(source.onSuccess)).toContain('"pagePlacementOverride":null');
    // 임시 순서는 그 자리를 보고 있을 때만 쓴다
    const c = computedFor({ placementPositions: positionsResponse(builtin), placements: itemsResponse('home_content_top', threeRows), ...scope });
    expect(c.items.map((i: AnyNode) => i.id)).toEqual([3, 1, 2]);
    const other = computedFor({ placementPositions: positionsResponse(builtin), placements: itemsResponse('home_content_bottom', []), query: { position: 'home_content_bottom' }, ...scope });
    expect(other.items).toEqual([]);
  });

  // @scenario case=surface_reorder_buttons
  // @effects placement_reorder_buttons_swap_neighbours
  it('위아래 단추는 이웃과 자리를 바꾼 순서를 저장하고, 맨 위의 위로와 맨 아래의 아래로는 잠긴다', () => {
    const c = computedFor({ placementPositions: positionsResponse(builtin), placements: itemsResponse('home_content_top', threeRows) });
    const up = findByTestId(layout, 'page-placement-up-{{row.id}}')!;
    const down = findByTestId(layout, 'page-placement-down-{{row.id}}')!;
    const at = (index: number) => ({ row: { ...threeRows[index], _idx: index } });

    const upItems = actionsOf(up, 'setState')[0].params.pagePlacementOverride.items;
    expect(evaluate(upItems, at(2), c).map((i: AnyNode) => i.id)).toEqual([1, 3, 2]);
    const downItems = actionsOf(down, 'setState')[0].params.pagePlacementOverride.items;
    expect(evaluate(downItems, at(0), c).map((i: AnyNode) => i.id)).toEqual([2, 1, 3]);

    expect(evaluate(up.props.disabled, at(0), c)).toBe(true);
    expect(evaluate(up.props.disabled, at(1), c)).toBe(false);
    expect(evaluate(down.props.disabled, at(2), c)).toBe(true);
    expect(evaluate(down.props.disabled, at(1), c)).toBe(false);
    // 아이콘뿐인 단추라 이름을 단다
    expect(up.props['aria-label']).toContain('row.move_up');
    expect(down.props['aria-label']).toContain('row.move_down');
  });

  // @scenario case=surface_active_switch
  // @effects placement_switch_saves_opposite_value
  it('켜짐 스위치는 지금 값의 반대를 그 항목에 저장하고, 저장한 뒤 다시 받은 값으로 바뀐다', () => {
    const toggle = collect(layout, (n) => n.name === 'Toggle' && String(n.props?.id).includes('page_placement_active_'))[0];
    expect(toggle.props.awaitConfirmation).toBe(true);
    expect(toggle.props.checked).toBe('{{row.is_active === true}}');
    const call = actionsOf(toggle, 'apiCall')[0];
    expect(call.target).toBe(`${API}/{{row.id}}`);
    expect(call.params.method).toBe('PUT');
    expect(evaluate(call.params.body.is_active, { row: { is_active: true } })).toBe(false);
    expect(evaluate(call.params.body.is_active, { row: { is_active: false } })).toBe(true);
    expect(JSON.stringify(call.onSuccess)).toContain('"dataSourceId":"placements"');
    expect(actionsOf(call.onSuccess, 'toast')[0].params.type).toBe('success');
    expect(actionsOf(call.onError, 'toast')[0].params.type).toBe('error');
    // 한 번에 하나만 — 저장 중에는 다시 눌러도 요청이 나가지 않는다
    expect(nodeActions(toggle)[0].if).toBe('{{!_global.pagePlacementBusy}}');
  });
});

describe('일괄 변경 줄', () => {
  // @scenario case=surface_bulk_bar_hidden
  // @effects placement_bulk_bar_only_when_selected
  it('고른 행이 없으면 줄 자체가 없고, 행을 고르면 나타나 고른 수를 보인다', async () => {
    const { container, test } = await renderScreen(positionsResponse(builtin), itemsResponse('home_content_top', threeRows));

    expect(container.querySelector('[data-testid="page-placement-bulk-bar"]')).toBeNull();

    await pickRow(container, test, 1);
    await pickRow(container, test, 3);

    const bar = container.querySelector('[data-testid="page-placement-bulk-bar"]') as HTMLElement;
    expect(bar).not.toBeNull();
    expect(test.getState()._global.pagePlacementSelected).toEqual([1, 3]);
    expect(bar.classList.contains('page-bulk-actions-bar')).toBe(true);
    expect(bar.querySelector('#placement_selected_count')?.textContent).toBe('2개 선택');
    expect(Array.from(bar.querySelectorAll('button')).map((b) => b.textContent)).toEqual(['켜기', '끄기', '빼기']);

    await pickRow(container, test, 1);
    await pickRow(container, test, 3);
    expect(test.getState()._global.pagePlacementSelected).toEqual([]);
    expect(container.querySelector('[data-testid="page-placement-bulk-bar"]')).toBeNull();
  });

  // @scenario case=surface_bulk_actions
  // @effects placement_bulk_sends_selected_ids_and_action
  it('켜기와 끄기는 고른 id 와 동작을 한 번에 보내고 성공하면 선택을 비운다. 빼기는 확인 창을 거친다', () => {
    const c = computedFor({ placementPositions: positionsResponse(builtin), placements: itemsResponse('home_content_top', threeRows), _global: { pagePlacementSelected: [3, 1, 99] } });
    // 지금 목록에 없는 id 는 보내지 않는다(다른 자리에서 고른 것이 섞이지 않게)
    expect(c.selected).toEqual([3, 1]);

    for (const [id, action] of [['placement_bulk_activate', 'activate'], ['placement_bulk_deactivate', 'deactivate']] as const) {
      const button = findById(layout, id)!;
      const call = actionsOf(button, 'apiCall')[0];
      expect(call.target).toBe(API);
      expect(call.params.method).toBe('PATCH');
      expect(call.params.body).toEqual({ ids: '{{_computed.selected}}', action });
      expect(actionsOf(call.onSuccess, 'setState')[0].params).toMatchObject({ pagePlacementBusy: null, pagePlacementSelected: [] });
      expect(actionsOf(call.onError, 'toast')[0].params.type).toBe('error');
    }

    const detach = findById(layout, 'placement_bulk_detach')!;
    expect(actionsOf(detach, 'apiCall')).toHaveLength(0);
    expect(actionsOf(detach, 'openModal')[0].target).toBe('page_placement_detach_modal');
    expect(actionsOf(detach, 'setState')[0].params.pagePlacementDetach.ids).toBe('{{_computed.selected}}');
  });

  // @scenario case=surface_bulk_lock_until_refetched
  // @effects placement_bulk_keeps_lock_until_list_refetched
  it('켜기와 끄기는 목록을 다시 받은 뒤에 잠금을 푼다 — 먼저 풀면 다시 받는 동안 행 스위치가 옛 값으로 눌린다', () => {
    // 브라우저 실측(2026-12-06): 일괄 끄기 200 직후 행 스위치가 아직 켜짐으로 보이는 동안 눌려, 이미 꺼진 항목에 is_active:false 가 한 번 더 나갔다
    for (const id of ['placement_bulk_activate', 'placement_bulk_deactivate']) {
      const call = actionsOf(findById(layout, id)!, 'apiCall')[0];
      const steps = (Array.isArray(call.onSuccess) ? call.onSuccess : [call.onSuccess]).flatMap((a: AnyNode) => (a.handler === 'sequence' ? a.actions : [a]));
      const refetchAt = steps.findIndex((a: AnyNode) => a.handler === 'refetchDataSource' && a.params?.dataSourceId === 'placements');
      const unlockAt = steps.findIndex((a: AnyNode) => a.handler === 'setState' && a.params && 'pagePlacementBusy' in a.params);
      expect(refetchAt, `${id} — 목록 다시 받기`).toBeGreaterThanOrEqual(0);
      expect(steps[refetchAt].params.sync, `${id} — 받기를 기다린다`).toBe(true);
      expect(unlockAt, `${id} — 잠금 풀기는 목록을 받은 뒤`).toBeGreaterThan(refetchAt);
    }
  });

  // @scenario case=surface_detach_closes_after_refetch
  // @effects placement_detach_closes_after_list_refetched
  it('빼기 확정, 올리기, 항목 설정 저장은 목록을 다시 받은 뒤에 창을 닫는다 — 먼저 닫으면 받는 동안 옛 행이 남아 다시 눌린다', () => {
    // 브라우저 실측(2026-12-06): DELETE 200 직후 창이 닫혔는데 지운 행이 목록에 그대로 보였다
    // 같은 결함군 — 올리기 창과 항목 설정 창도 같다(설정 창을 받는 동안 다시 열면 옛 값으로 저장된다)
    for (const id of ['page_placement_detach_modal', 'page_placement_add_modal', 'page_placement_settings_modal']) {
      const modal = (layout as AnyNode).modals.flatMap((m: AnyNode) => [m, ...(m.children ?? [])]).find((m: AnyNode) => m.id === id);
      expect(modal, id).toBeTruthy();
      const call = actionsOf(modal, 'apiCall')[0];
      const steps = (Array.isArray(call.onSuccess) ? call.onSuccess : [call.onSuccess]).flatMap((a: AnyNode) => (a.handler === 'sequence' ? a.actions : [a]));
      const refetchAt = steps.findIndex((a: AnyNode) => a.handler === 'refetchDataSource' && a.params?.dataSourceId === 'placements');
      const closeAt = steps.findIndex((a: AnyNode) => a.handler === 'closeModal');
      expect(refetchAt, `${id} — 목록 다시 받기`).toBeGreaterThanOrEqual(0);
      expect(steps[refetchAt].params.sync, `${id} — 받기를 기다린다`).toBe(true);
      expect(closeAt, `${id} — 창 닫기는 목록을 받은 뒤`).toBeGreaterThan(refetchAt);
    }
  });

  // @scenario case=surface_detach
  // @effects placement_detach_one_or_many
  it('빼기 확인 — 한 건이면 그 항목을 지우고(DELETE), 여러 건이면 일괄 변경(PATCH detach)으로 뺀다', () => {
    const modal = (layout as AnyNode).modals.find((m: AnyNode) => m.id === 'page_placement_detach_modal');
    const call = actionsOf(modal, 'apiCall')[0];
    const one = { _global: { pagePlacementDetach: { ids: [7], title: '회사 소개' } } };
    const many = { _global: { pagePlacementDetach: { ids: [7, 8], title: '' } } };

    expect(evaluate(call.target, one)).toBe(`${API}/7`);
    expect(evaluate(call.params.method, one)).toBe('DELETE');
    expect(evaluate(call.params.body, one)).toBeUndefined();
    expect(evaluate(call.target, many)).toBe(API);
    expect(evaluate(call.params.method, many)).toBe('PATCH');
    expect(evaluate(call.params.body, many)).toEqual({ ids: [7, 8], action: 'detach' });
    expect(actionsOf(call.onSuccess, 'setState')[0].params).toMatchObject({ pagePlacementDetach: null, pagePlacementSelected: [] });
    expect(JSON.stringify(call.onSuccess)).toContain('"dataSourceId":"placementPositions"');
    expect(actionsOf(call.onError, 'toast')[0].params.type).toBe('error');
  });
});

describe('올리기 — 상한과 자리 상태', () => {
  // @scenario case=surface_limit_reached
  // @effects placement_add_disabled_with_visible_difference_and_reason
  it('상한에 닿으면 올리기 단추가 비활성이고(속성) 흐려지며(클래스) 사유 문구가 보인다', async () => {
    const five = [1, 2, 3, 4, 5].map((id) => row(id, 'home_content_top', `페이지 ${id}`));
    const { container } = await renderScreen(positionsResponse([position('home_content_top', { count: 5, active_count: 5 }), position('home_content_bottom')]), itemsResponse('home_content_top', five));

    for (const testId of ['page-placement-add', 'page-placement-add-bottom']) {
      const button = container.querySelector(`[data-testid="${testId}"]`) as HTMLButtonElement;
      expect(button.disabled, testId).toBe(true);
      expect(button.classList.contains('page-placement-disabled'), testId).toBe(true);
    }
    expect(container.querySelector('[data-testid="page-placement-add-reason"]')?.textContent).toBe('이 자리에는 5개까지 올릴 수 있습니다. 다른 항목을 뺀 뒤 올려 주세요');
    expect(container.querySelector('#placement_limit_count')?.textContent).toBe('5개까지 (5/5)');
  });

  // @scenario case=surface_limit_from_definition
  // @effects placement_limit_follows_position_definition
  it('상한은 박지 않고 자리 정의의 limit 을 따른다', () => {
    const one = computedFor({ placementPositions: positionsResponse([position('sidebar', { limit: 1 })]), placements: itemsResponse('sidebar', [row(1, 'sidebar', '알림')]) });
    expect(one.limitReached).toBe(true);
    expect(one.canAdd).toBe(false);
    expect(one.addBlockedReason).toContain('"limit":1');

    const ten = computedFor({ placementPositions: positionsResponse([position('wide', { limit: 10 })]), placements: itemsResponse('wide', [1, 2, 3, 4, 5].map((id) => row(id, 'wide', `p${id}`))) });
    expect(ten.limitReached).toBe(false);
    expect(ten.canAdd).toBe(true);
    expect(ten.addBlockedReason).toBe('');
  });

  // @scenario case=surface_not_in_template
  // @effects placement_not_in_template_notice
  it('지금 쓰는 사이트 템플릿에 자리가 없으면 그 사실을 알리고, 있으면 자리 안내를 보인다', async () => {
    const missing = await renderScreen(positionsResponse([position('home_content_top', { in_template: false })]), itemsResponse('home_content_top', []));
    expect(missing.container.querySelector('#not_in_template_notice')?.textContent).toContain('지금 쓰는 사이트 템플릿에서 이 자리를 찾지 못했습니다');
    expect(missing.container.querySelector('#position_hint')).toBeNull();
    // 올리기는 막지 않는다(템플릿을 바꾸면 보인다)
    expect((missing.container.querySelector('[data-testid="page-placement-add"]') as HTMLButtonElement).disabled).toBe(false);

    const found = await renderScreen(positionsResponse(builtin), itemsResponse('home_content_top', []));
    expect(found.container.querySelector('#not_in_template_notice')).toBeNull();
    expect(found.container.querySelector('#position_hint')?.textContent).toContain('이 자리를 찾았습니다');
  });

  // @scenario case=surface_unregistered_tab
  // @effects placement_unregistered_tab_allows_only_review_and_detach
  it('등록되지 않은 위치 탭에서는 사이트에 나가지 않는다는 안내가 뜨고, 올리기는 잠기며 행에는 빼기만 남는다', async () => {
    const positions = [...builtin, position('old_content', { label_key: null, label: 'old_content', registered: false, limit: 0, count: 2, in_template: false })];
    const { container, test } = await renderScreen(positionsResponse(positions), itemsResponse('old_content', [row(7, 'old_content', '회사 소개'), row(8, 'old_content', '이용 안내')]), { position: 'old_content' });

    expect(container.querySelector('#unregistered_notice')?.textContent).toContain('이 자리는 지금 등록돼 있지 않아 사이트에 나가지 않습니다');
    // 템플릿에서 못 찾았다는 안내와 겹쳐 띄우지 않는다
    expect(container.querySelector('#not_in_template_notice')).toBeNull();
    const add = container.querySelector('[data-testid="page-placement-add"]') as HTMLButtonElement;
    expect(add.disabled).toBe(true);
    expect(add.classList.contains('page-placement-disabled')).toBe(true);
    expect(container.querySelector('[data-testid="page-placement-add-reason"]')?.textContent).toBe('등록되지 않은 자리에는 새로 올릴 수 없습니다');

    const rows = Array.from(container.querySelectorAll('[data-testid^="page-placement-row-"]')) as HTMLElement[];
    expect(rows).toHaveLength(2);
    for (const r of rows) {
      expect(r.querySelector('[role="switch"]')).toBeNull();
      expect(r.querySelector('[data-testid^="page-placement-settings-"]')).toBeNull();
      expect(r.querySelector('[data-testid^="page-placement-up-"]')).toBeNull();
      expect(r.querySelector('[data-drag-handle]')).toBeNull();
      expect(r.querySelector('[data-testid^="page-placement-detach-"]')).not.toBeNull();
    }
    // 고르면 일괄 변경 줄에는 빼기만 나온다
    await pickRow(container, test, 7);
    const bar = container.querySelector('[data-testid="page-placement-bulk-bar"]') as HTMLElement;
    expect(Array.from(bar.querySelectorAll('button')).map((b) => b.textContent)).toEqual(['빼기']);
  });

  // @scenario case=surface_add_modal
  // @effects placement_add_posts_page_and_position
  it('올리기 창 — 관리자 페이지 목록으로 후보를 찾고, 고른 페이지와 지금 자리를 보낸다. 이미 올라간 페이지는 고를 수 없다', () => {
    const search = (layout as AnyNode).named_actions.searchPlacementCandidates;
    expect(search.target).toBe('/api/modules/sirsoft-page/admin/pages');
    expect(search.params.method).toBe('GET');
    expect(evaluate(search.params.query['filters[0][value]'], { _global: { pagePlacementAdd: { keyword: '  소개  ' } } })).toBe('소개');
    expect(search.params.query).toMatchObject({ 'filters[0][field]': 'all', 'filters[0][operator]': 'like', per_page: 20 });
    expect(evaluate(actionsOf(search.onSuccess, 'setState')[0].params['pagePlacementAdd.candidates'], { response: { data: { data: [{ id: 1 }] } } })).toEqual([{ id: 1 }]);

    const modal = (layout as AnyNode).modals.find((m: AnyNode) => m.id === 'page_placement_add_modal');
    const candidate = findById(modal, 'placement_add_candidate_{{cand.id}}')!;
    const c = computedFor({ placementPositions: positionsResponse(builtin), placements: itemsResponse('home_content_top', threeRows) });
    expect(evaluate(candidate.props.disabled, { cand: { id: 101 } }, c)).toBe(true);
    expect(evaluate(candidate.props.disabled, { cand: { id: 555 } }, c)).toBe(false);
    expect(evaluate(candidate.props.className, { cand: { id: 101 } }, c)).toContain('page-placement-disabled');

    const submit = findByTestId(modal, 'page-placement-add-submit')!;
    expect(evaluate(submit.props.disabled, { _global: { pagePlacementAdd: { pageId: null, saving: false } } })).toBe(true);
    expect(evaluate(submit.props.className, { _global: { pagePlacementAdd: { pageId: null } } })).toContain('page-placement-disabled');
    expect(evaluate(submit.props.disabled, { _global: { pagePlacementAdd: { pageId: 9, saving: false } } })).toBe(false);
    const call = actionsOf(submit, 'apiCall')[0];
    expect(call.target).toBe(API);
    expect(call.params.method).toBe('POST');
    expect(call.params.body).toEqual({ page_id: '{{_global.pagePlacementAdd?.pageId}}', position: '{{_computed.currentPosition}}' });
  });
});

describe('저장 응답 갈래 — 200, 422, 403, 통신 오류', () => {
  // @scenario case=response_success
  // @effects placement_save_success_refetches_and_toasts
  it('성공하면 창을 닫고 목록과 탭 숫자를 다시 받으며 서버 문구를 알림으로 띄운다', () => {
    for (const modalId of ['page_placement_add_modal', 'page_placement_settings_modal', 'page_placement_detach_modal']) {
      const modal = (layout as AnyNode).modals.find((m: AnyNode) => m.id === modalId);
      const call = actionsOf(modal, 'apiCall')[0];
      expect(actionsOf(call.onSuccess, 'closeModal'), modalId).toHaveLength(1);
      expect(actionsOf(call.onSuccess, 'refetchDataSource').map((a) => a.params.dataSourceId), modalId).toContain('placements');
      expect(actionsOf(call.onSuccess, 'toast')[0].params).toMatchObject({ type: 'success', message: '{{response.message}}' });
    }
  });

  // @scenario case=response_validation_error
  // @effects placement_validation_error_stays_inline
  it('검증 오류(422)는 창 안에 사유를 남긴다 — 올리기는 자리 오류(상한, 중복, 등록되지 않은 자리), 설정은 높이 오류', () => {
    const error = (errors: AnyNode) => ({ error: { status: 422, message: '입력값을 확인해 주세요', errors } });
    const branch = (modalId: string) => {
      const modal = (layout as AnyNode).modals.find((m: AnyNode) => m.id === modalId);
      return actionsOf(modal, 'apiCall')[0].onError;
    };

    const add = branch('page_placement_add_modal');
    expect(add.handler).toBe('conditions');
    const addWhen = add.conditions[0];
    expect(evaluate(addWhen.if, error({}))).toBe(true);
    expect(evaluate(addWhen.if, { error: { status: 403 } })).toBe(false);
    const addMessage = actionsOf(addWhen, 'setState')[0].params['pagePlacementAdd.error'];
    expect(evaluate(addMessage, error({ position: ['이 자리에는 5개까지 올릴 수 있습니다'] }))).toBe('이 자리에는 5개까지 올릴 수 있습니다');
    expect(evaluate(addMessage, error({ page_id: ['없는 페이지입니다'] }))).toBe('없는 페이지입니다');
    expect(evaluate(addMessage, error({}))).toBe('입력값을 확인해 주세요');
    // 422 갈래는 알림으로 흘리지 않는다
    expect(actionsOf(addWhen, 'toast')).toHaveLength(0);
    expect(findById(layout, 'placement_add_error')!.props.role).toBe('alert');

    const settings = branch('page_placement_settings_modal');
    const settingsMessage = actionsOf(settings.conditions[0], 'setState')[0].params.pagePlacementEditError;
    expect(evaluate(settingsMessage, error({ max_height: ['80에서 4000 사이로 적어 주세요'] }))).toBe('80에서 4000 사이로 적어 주세요');
    expect(findById(layout, 'placement_settings_height_error')!.props.role).toBe('alert');
  });

  // @scenario case=response_forbidden
  // @effects placement_other_failures_toast
  it('권한 없음(403)과 통신 오류는 알림으로 띄운다 — 서버 문구가 없으면 저장 실패 문구로 떨어진다', () => {
    for (const modalId of ['page_placement_add_modal', 'page_placement_settings_modal']) {
      const modal = (layout as AnyNode).modals.find((m: AnyNode) => m.id === modalId);
      const fallback = actionsOf(modal, 'apiCall')[0].onError.conditions[1];
      expect(fallback.if).toBeUndefined();
      const toast = actionsOf(fallback, 'toast')[0];
      expect(toast.params.type).toBe('error');
      expect(evaluate(toast.params.message, { error: { status: 403, message: '권한이 없습니다' } })).toBe('권한이 없습니다');
      expect(evaluate(toast.params.message, { error: {} })).toBe('sirsoft-page.admin.placement.save_failed');
      // 저장 중 잠금을 반드시 푼다
      expect(JSON.stringify(actionsOf(fallback, 'setState')[0].params)).toMatch(/[Ss]aving":false/);
    }
    // 자리 목록 조회 권한이 없으면 본문을 오류 화면으로 바꾼다
    const positions = (layout as AnyNode).data_sources.find((ds: AnyNode) => ds.id === 'placementPositions');
    expect(JSON.stringify(positions.errorHandling['403'])).toContain('showErrorPage');
  });

  // @scenario case=surface_settings_modal
  // @effects placement_settings_put_options
  it('항목 설정 저장 — 「제한 없음」이면 높이를 null 로, 숫자를 적었으면 숫자로 보낸다', () => {
    const modal = (layout as AnyNode).modals.find((m: AnyNode) => m.id === 'page_placement_settings_modal');
    const call = actionsOf(modal, 'apiCall')[0];
    expect(call.target).toBe(`${API}/{{_global.pagePlacementEdit?.id}}`);
    expect(call.params.method).toBe('PUT');
    const body = (edit: AnyNode) => Object.fromEntries(Object.entries(call.params.body).map(([key, expr]) => [key, evaluate(expr, { _global: { pagePlacementEdit: edit } })]));

    expect(body({ id: 1, show_title: true, show_more_link: false, limited: false, max_height: 320, empty_locale: 'fallback' })).toEqual({ show_title: true, show_more_link: false, max_height: null, empty_locale: 'fallback' });
    expect(body({ id: 1, show_title: false, show_more_link: true, limited: true, max_height: '480', empty_locale: 'hide' })).toEqual({ show_title: false, show_more_link: true, max_height: 480, empty_locale: 'hide' });
    // 높이 칸을 비운 채 저장하면 빈 값을 그대로 보내 서버 검증 문구를 받는다(조용히 제한 없음으로 바꾸지 않는다)
    expect(body({ id: 1, limited: true, max_height: '', empty_locale: 'hide' }).max_height).toBe('');

    // 행의 [설정] 은 그 항목의 지금 값을 작업본으로 옮긴다
    const open = findByTestId(layout, 'page-placement-settings-{{row.id}}')!;
    const seed = actionsOf(open, 'setState')[0].params.pagePlacementEdit;
    const seeded = (r: AnyNode) => Object.fromEntries(Object.entries(seed).map(([key, expr]) => [key, evaluate(expr, { row: r })]));
    expect(seeded(threeRows[0])).toEqual({ id: 1, title: '회사 소개', show_title: false, show_more_link: true, limited: true, max_height: 320, empty_locale: 'hide' });
    expect(seeded(threeRows[1])).toMatchObject({ limited: false, max_height: 320, empty_locale: 'fallback', show_title: true });
  });
});

describe('권한 — 조회 전용', () => {
  // @scenario case=permission_read_only
  // @effects placement_read_only_hides_write_controls
  it('저장 권한이 없으면 올리기, 체크상자, 스위치, 설정, 빼기, 순서 단추를 그리지 않고 상태만 보인다', async () => {
    const { container } = await renderScreen(positionsResponse(builtin, false), itemsResponse('home_content_top', threeRows));

    expect(container.querySelector('[data-testid="page-placement-add"]')).toBeNull();
    expect(container.querySelector('[data-testid="page-placement-add-bottom"]')).toBeNull();
    expect(container.querySelectorAll('input[type="checkbox"]')).toHaveLength(0);
    expect(container.querySelectorAll('[role="switch"]')).toHaveLength(0);
    expect(container.querySelector('[data-testid^="page-placement-settings-"]')).toBeNull();
    expect(container.querySelector('[data-testid^="page-placement-detach-"]')).toBeNull();
    expect(container.querySelector('[data-testid^="page-placement-up-"]')).toBeNull();
    expect(container.querySelector('[data-drag-handle]')).toBeNull();
    expect(container.querySelector('[data-testid="page-placement-bulk-bar"]')).toBeNull();
    // 목록과 상태는 그대로 본다
    const rows = Array.from(container.querySelectorAll('[data-testid^="page-placement-row-"]'));
    expect(rows).toHaveLength(3);
    expect(rows.map((r) => r.textContent?.includes('켜짐') || r.textContent?.includes('꺼짐'))).toEqual([true, true, true]);
    expect(container.querySelector('#placement_read_only_hint')?.textContent).toBe('조회 권한만 있어 바꿀 수 없습니다');
  });

  // @scenario case=permission_row_ability
  // @effects placement_row_controls_follow_row_ability
  it('항목마다 서버가 준 abilities.can_update 가 거짓이면(그 페이지를 고칠 수 없는 운영자) 그 행의 체크상자, 스위치, 설정, 빼기를 그리지 않는다', async () => {
    const rows = [row(1, 'home_content_top', '회사 소개'), row(2, 'home_content_top', '남의 페이지', { abilities: { can_update: false } })];
    const { container } = await renderScreen(positionsResponse(builtin), itemsResponse('home_content_top', rows));

    const mine = container.querySelector('[data-testid="page-placement-row-1"]') as HTMLElement;
    const theirs = container.querySelector('[data-testid="page-placement-row-2"]') as HTMLElement;
    expect(mine.querySelector('input[type="checkbox"]')).not.toBeNull();
    expect(mine.querySelector('[role="switch"]')).not.toBeNull();
    expect(mine.querySelector('[data-testid="page-placement-settings-1"]')).not.toBeNull();
    expect(mine.querySelector('[data-testid="page-placement-detach-1"]')).not.toBeNull();

    expect(theirs.querySelector('input[type="checkbox"]')).toBeNull();
    expect(theirs.querySelector('[role="switch"]')).toBeNull();
    expect(theirs.querySelector('[data-testid="page-placement-settings-2"]')).toBeNull();
    expect(theirs.querySelector('[data-testid="page-placement-detach-2"]')).toBeNull();
    // 상태는 글자로 보인다
    expect(theirs.textContent).toContain('켜짐');
  });

  // @scenario case=permission_layout_gate
  // @effects placement_screen_requires_read_permission
  it('화면은 페이지 조회 권한으로 열리고, 저장 가능 여부는 서버가 준 abilities 로만 정한다', () => {
    expect((layout as AnyNode).permissions).toEqual(['sirsoft-page.pages.read']);
    expect((layout as AnyNode).computed.canWrite).toBe('{{placementPositions?.data?.abilities?.can_update === true}}');
    expect(computedFor({ placementPositions: positionsResponse(builtin, false), placements: itemsResponse('home_content_top', []) }).canAdd).toBe(false);
  });
});

describe('받기 실패와 문구', () => {
  // @scenario case=surface_positions_failed
  // @effects placement_positions_failure_offers_retry
  it('자리 목록을 받지 못하면 다시 받기 안내를 띄우고 목록 카드를 그리지 않는다', async () => {
    const { container } = await renderScreen({ data: null }, { data: null });

    expect(container.querySelector('#positions_failed')?.textContent).toContain('자리 목록을 받지 못했습니다');
    expect(container.querySelector('#placement_card')).toBeNull();
    expect(actionsOf(findById(layout, 'positions_retry'), 'refetchDataSource')[0].params.dataSourceId).toBe('placementPositions');
  });

  // @scenario case=surface_translations
  // @effects placement_screen_translation_keys_exist
  it('화면이 쓰는 문구 키가 한국어와 영어에 모두 있고, 자리 이름 두 개가 정해진 값이다', () => {
    const keys = translationKeys(layout);
    expect(keys.length).toBeGreaterThan(60);
    for (const [lang, admin] of [[ko, koAdmin], [en, enAdmin]] as Array<[AnyNode, AnyNode]>) {
      const dict = { ...lang, admin };
      for (const key of keys) expect(pick(dict, key), key).toBeTruthy();
    }
    expect(pick(koAdmin, 'placement.position.home_content_top')).toBe('홈 본문 위');
    expect(pick(koAdmin, 'placement.position.home_content_bottom')).toBe('홈 본문 아래');
    // 화면 글자를 레이아웃에 박지 않는다 — 한글이 든 값은 주석뿐이다
    const hangul = collect((layout as AnyNode).slots, (n) => typeof n.text === 'string' && /[가-힣]/.test(n.text));
    expect(hangul).toHaveLength(0);
  });
});
