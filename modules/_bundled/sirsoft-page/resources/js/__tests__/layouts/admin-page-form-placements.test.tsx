/**
 * @file admin-page-form-placements.test.tsx
 * @description 관리자 페이지 수정 화면의 「화면 노출」 카드 — 등록된 자리를 모두 나열하는지(등록되지 않은 위치는 빼고), 자리 스위치와
 * 표시 설정이 이 페이지의 지금 값을 그리는지, 상한에 닿은 자리의 스위치가 잠기고 사유가 보이는지, 새 페이지에서는 안내 문구만
 * 보이는지, 바꿀 때마다 보내는 저장 본문(올라가 있는 자리를 늘 함께 싣는다)과 실패 갈래, 그리고 본문 폼의 저장 흐름과 이탈 확인을
 * 건드리지 않는지를 본다. 카드는 레이아웃 엔진으로 실제로 그린다(관리자 부품은 대역). (매니페스트 page-form-placement-card.yaml)
 *
 * @vitest-environment jsdom
 */
import { afterEach, describe, expect, it } from 'vitest';
import { createLayoutTest } from '@core/template-engine/__tests__/utils/layoutTestUtils';
import form from '../../../layouts/admin/admin_page_form.json';
import ko from '../../../lang/ko.json';
import en from '../../../lang/en.json';
import koAdmin from '../../../lang/partial/ko/admin.json';
import enAdmin from '../../../lang/partial/en/admin.json';
import { actionsOf, adminRegistry, collect, evaluate, evaluateComputed, findById, koTranslations, pick, translationKeys, type AnyNode } from './placementTestHelpers';

const SOURCES = ['pageData', 'attachmentSettings', 'contentMediaTarget', 'createAbility', 'placementPositions', 'pagePlacementItems'];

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

/** 이 페이지가 올라가 있는 항목 한 건 */
const placed = (id: number, positionKey: string, extra: AnyNode = {}): AnyNode => ({
  id,
  position: positionKey,
  page_id: 3,
  page: { id: 3, slug: 'about', title: '회사 소개', published: true, url: '/page/about' },
  sort_order: 1,
  is_active: true,
  show_title: false,
  show_more_link: false,
  max_height: null,
  empty_locale: 'hide',
  abilities: { can_update: true },
  ...extra,
});

const positionsResponse = (positions: AnyNode[], canUpdate = true) => ({ data: { positions, abilities: { can_update: canUpdate } } });
const itemsResponse = (items: AnyNode[]) => ({ data: { page_id: 3, items } });
const pageResponse = (canUpdate = true) => ({ data: { id: 3, slug: 'about', abilities: { can_update: canUpdate } } });

const card = findById(form, 'section_placements')!;

let cleanups: Array<() => void> = [];

/**
 * 카드만 떼어 그린다 — 카드가 읽는 데이터 소스, computed, 저장 액션은 레이아웃의 것을 그대로 쓴다.
 *
 * @param options 응답과 경로
 * @returns 컨테이너
 */
async function renderCard(options: { routeId?: string; positions?: unknown; items?: unknown; page?: unknown }): Promise<HTMLElement> {
  const doc = form as AnyNode;
  const mini = {
    version: '1.0.0',
    layout_name: 'admin_page_form_placements_card',
    data_sources: doc.data_sources.filter((ds: AnyNode) => ['pageData', 'createAbility', 'placementPositions', 'pagePlacementItems'].includes(ds.id)).map((ds: AnyNode) => ({ ...ds, initLocal: undefined })),
    computed: doc.computed,
    named_actions: doc.named_actions,
    components: [card],
  };
  const test = createLayoutTest(mini as any, { componentRegistry: adminRegistry() as any, routeParams: options.routeId ? { id: options.routeId } : {}, translations: koTranslations, locale: 'ko' });
  test.mockApi('pageData', { response: options.page ?? pageResponse() });
  test.mockApi('createAbility', { response: { data: { abilities: { can_create: true } } } });
  test.mockApi('placementPositions', { response: options.positions ?? positionsResponse([]) });
  test.mockApi('pagePlacementItems', { response: options.items ?? itemsResponse([]) });
  const result = await test.render();
  cleanups.push(test.cleanup);

  return result.container as HTMLElement;
}

/** computed 를 응답과 경로로 평가한다 */
const computedFor = (scope: Record<string, unknown>) => evaluateComputed(form as AnyNode, scope, SOURCES);

afterEach(() => {
  cleanups.forEach((cleanup) => cleanup());
  cleanups = [];
});

describe('카드 데이터 소스 실패 처리', () => {
  // @scenario case=card_sources_failure_silent
  // @effects placement_card_failure_shown_once
  it('자리 목록과 이 페이지의 배치 받기 실패는 카드 안 안내만 보이고 시스템 토스트를 겹쳐 띄우지 않는다', () => {
    for (const id of ['placementPositions', 'pagePlacementItems']) {
      const ds = ((form as AnyNode).data_sources as AnyNode[]).find((d) => d.id === id)!;
      expect(ds, id).toBeDefined();
      expect(ds.errorHandling?.default, id).toEqual({ handler: 'suppress' });
    }
  });
});

describe('카드가 읽는 값', () => {
  // @scenario case=surface_data_sources
  // @effects page_form_card_reads_positions_and_page_placements
  it('수정 모드에서만 자리 목록과 이 페이지의 항목을 받는다 — 항목은 page_id 조회다(따로 둔 조회 주소가 없다)', () => {
    const sources = (form as AnyNode).data_sources;
    const positions = sources.find((ds: AnyNode) => ds.id === 'placementPositions');
    const items = sources.find((ds: AnyNode) => ds.id === 'pagePlacementItems');

    expect(positions.endpoint).toBe('/api/modules/sirsoft-page/admin/placements/positions');
    expect(items.endpoint).toBe('/api/modules/sirsoft-page/admin/placements');
    expect(items.params).toEqual({ page_id: '{{route?.id}}' });
    for (const ds of [positions, items]) {
      expect(ds.method).toBe('GET');
      expect(ds.auth_required).toBe(true);
      expect(ds.if).toBe('{{route?.id}}');
      // 못 받아도 본문 폼을 오류 화면으로 바꾸지 않는다
      expect(ds.fallback).toEqual({ data: null });
      expect(JSON.stringify(ds)).not.toContain('showErrorPage');
      // 응답을 폼 상태로 붓지 않는다 — 본문 폼의 「고친 것 있음」 표시와 섞이지 않게
      expect(ds.initLocal).toBeUndefined();
    }
    // 화면 전환 대기 대상에 넣지 않는다(본문 폼이 카드 응답을 기다리지 않는다)
    expect(JSON.stringify((form as AnyNode).transition_overlay)).not.toContain('lacement');
  });

  // @scenario case=surface_rows_from_registry
  // @effects page_form_card_lists_registered_positions
  it('등록된 자리를 모두 나열하고 등록되지 않은 위치는 뺀다. 이름은 문구 키가 있으면 그것으로, 없으면 확장이 준 글자로', () => {
    const positions = [position('home_content_top', { count: 2 }), position('home_content_bottom'), position('acme_event_content', { label_key: null, label: '이벤트 본문', limit: 1, count: 1 }), position('old_content', { label_key: null, label: 'old_content', registered: false, limit: 0, count: 1 })];
    const c = computedFor({ route: { id: '3' }, pageData: pageResponse(), placementPositions: positionsResponse(positions), pagePlacementItems: itemsResponse([placed(11, 'home_content_top', { show_title: true, max_height: 320 }), placed(12, 'old_content')]) });

    expect(c.placementRows.map((r: AnyNode) => r.key)).toEqual(['home_content_top', 'home_content_bottom', 'acme_event_content']);
    expect(c.placementRows.map((r: AnyNode) => r.name)).toEqual(['sirsoft-page.admin.placement.position.home_content_top', 'sirsoft-page.admin.placement.position.home_content_bottom', '이벤트 본문']);
    expect(c.placementRows.map((r: AnyNode) => r.item?.id ?? null)).toEqual([11, null, null]);
    expect(c.placementRows[2]).toMatchObject({ limit: 1, count: 1 });
    // 저장 본문의 바탕 — 올라가 있는 등록된 자리만, 표시 설정 전부를 싣는다
    expect(c.placementPayload).toEqual([{ position: 'home_content_top', is_active: true, show_title: true, show_more_link: false, max_height: 320, empty_locale: 'hide' }]);
  });
});

describe('그린 결과', () => {
  // @scenario case=mode_create
  // @effects page_form_card_shows_hint_on_create
  it('새 페이지 작성 화면에서는 저장한 뒤 정할 수 있다는 안내만 보인다', async () => {
    const container = await renderCard({});

    expect(container.querySelector('#placements_create_hint')?.textContent).toBe('페이지를 저장한 뒤 화면 노출을 정할 수 있습니다');
    expect(container.querySelector('#placements_rows')).toBeNull();
    expect(container.querySelectorAll('[role="switch"]')).toHaveLength(0);
    expect(container.querySelector('#placements_manage_link')).toBeNull();
  });

  // @scenario case=mode_edit
  // @effects page_form_card_renders_switches_and_options
  it('수정 화면에서는 자리마다 스위치를 그리고, 올라가 있는 자리에만 표시 설정을 보인다', async () => {
    const positions = [position('home_content_top', { count: 2 }), position('home_content_bottom'), position('acme_event_content', { label_key: null, label: '이벤트 본문' })];
    const container = await renderCard({ routeId: '3', positions: positionsResponse(positions), items: itemsResponse([placed(11, 'home_content_top', { show_more_link: true, max_height: 320, empty_locale: 'fallback' })]) });

    expect(container.querySelector('#placements_create_hint')).toBeNull();
    const rows = Array.from(container.querySelectorAll('[data-testid^="page-form-placement-"]')).filter((el) => !el.getAttribute('data-testid')!.includes('-limit-')) as HTMLElement[];
    expect(rows.map((r) => r.getAttribute('data-testid'))).toEqual(['page-form-placement-home_content_top', 'page-form-placement-home_content_bottom', 'page-form-placement-acme_event_content']);
    expect(rows.map((r) => r.textContent?.includes('홈 본문 위') || r.textContent?.includes('홈 본문 아래') || r.textContent?.includes('이벤트 본문'))).toEqual([true, true, true]);

    const main = (r: HTMLElement) => r.querySelector('[id^="page_form_placement_"]:not([id*="_title_"]):not([id*="_more_"])') as HTMLButtonElement;
    expect(rows.map((r) => main(r).getAttribute('aria-checked'))).toEqual(['true', 'false', 'false']);
    expect(main(rows[0]).getAttribute('aria-label')).toBe('홈 본문 위에 노출');
    expect(rows.map((r) => main(r).disabled)).toEqual([false, false, false]);

    // 올라가 있는 첫 자리 — 제목, 더 보기, 높이, 빈 번역 처리
    expect(rows[0].querySelector('#page_form_placement_title_home_content_top')?.getAttribute('aria-checked')).toBe('false');
    expect(rows[0].querySelector('#page_form_placement_more_home_content_top')?.getAttribute('aria-checked')).toBe('true');
    expect(rows[0].querySelectorAll('select')).toHaveLength(2);
    // 올라가 있지 않은 자리에는 설정이 없다
    expect(rows[1].querySelectorAll('[role="switch"]')).toHaveLength(1);
    expect(rows[1].querySelectorAll('select')).toHaveLength(0);
    expect(container.querySelector('#placements_manage_link')?.getAttribute('href')).toBe('/admin/pages/placements');
  });

  // @scenario case=mode_edit_limit_reached
  // @effects page_form_card_locks_full_position
  it('상한에 닿은 자리는(이 페이지가 올라가 있지 않으면) 스위치가 잠기고 흐려지며 사유가 보인다. 이미 올라가 있으면 그대로 바꿀 수 있다', async () => {
    const positions = [position('home_content_top', { limit: 5, count: 5 }), position('home_content_bottom', { limit: 1, count: 1 })];
    const container = await renderCard({ routeId: '3', positions: positionsResponse(positions), items: itemsResponse([placed(21, 'home_content_bottom')]) });

    const full = container.querySelector('#page_form_placement_home_content_top') as HTMLButtonElement;
    expect(full.disabled).toBe(true);
    expect(full.classList.contains('page-placement-disabled')).toBe(true);
    expect(container.querySelector('[data-testid="page-form-placement-limit-home_content_top"]')?.textContent).toBe('이 자리에는 5개까지 올릴 수 있습니다. 다른 항목을 뺀 뒤 올려 주세요');

    const mine = container.querySelector('#page_form_placement_home_content_bottom') as HTMLButtonElement;
    expect(mine.disabled).toBe(false);
    expect(mine.classList.contains('page-placement-disabled')).toBe(false);
    expect(container.querySelector('[data-testid="page-form-placement-limit-home_content_bottom"]')).toBeNull();
  });

  // @scenario case=mode_edit_read_only
  // @effects page_form_card_read_only_disables_controls
  it('수정 권한이 없으면 스위치와 설정이 모두 잠긴다', async () => {
    const container = await renderCard({ routeId: '3', page: pageResponse(false), positions: positionsResponse([position('home_content_top', { count: 1 })], false), items: itemsResponse([placed(11, 'home_content_top')]) });

    const switches = Array.from(container.querySelectorAll('[role="switch"]')) as HTMLButtonElement[];
    expect(switches.length).toBe(3);
    expect(switches.every((s) => s.disabled)).toBe(true);
    expect((Array.from(container.querySelectorAll('select')) as HTMLSelectElement[]).every((s) => s.disabled)).toBe(true);
  });

  // @scenario case=mode_edit_row_locked
  // @effects page_form_card_locks_row_without_ability
  it('올라가 있는 항목의 abilities.can_update 가 거짓이면 그 자리 줄의 스위치와 설정만 잠긴다', async () => {
    const positions = [position('home_content_top', { count: 1 }), position('home_content_bottom')];
    const container = await renderCard({ routeId: '3', positions: positionsResponse(positions), items: itemsResponse([placed(11, 'home_content_top', { abilities: { can_update: false } })]) });

    const locked = container.querySelector('[data-testid="page-form-placement-home_content_top"]') as HTMLElement;
    expect((Array.from(locked.querySelectorAll('[role="switch"]')) as HTMLButtonElement[]).every((s) => s.disabled)).toBe(true);
    expect((Array.from(locked.querySelectorAll('select')) as HTMLSelectElement[]).every((s) => s.disabled)).toBe(true);
    expect((container.querySelector('#page_form_placement_home_content_bottom') as HTMLButtonElement).disabled).toBe(false);
  });

  // @scenario case=mode_edit_load_failed
  // @effects page_form_card_load_failure_is_inline
  it('카드 정보를 받지 못하면 카드 안에만 알리고 줄을 그리지 않는다', async () => {
    const container = await renderCard({ routeId: '3', positions: { data: null }, items: { data: null } });

    expect(container.querySelector('#placements_failed')?.textContent).toContain('화면 노출 정보를 받지 못했습니다');
    expect(container.querySelector('#placements_rows')).toBeNull();
  });
});

describe('저장 — 바꿀 때마다 PUT admin/pages/{page}/placements', () => {
  const save = (form as AnyNode).named_actions.savePagePlacements;
  const base = { route: { id: '3' }, pageData: pageResponse(), placementPositions: positionsResponse([position('home_content_top', { count: 1 }), position('home_content_bottom')]), pagePlacementItems: itemsResponse([placed(11, 'home_content_top', { show_title: true, max_height: 320 })]) };
  const body = (draft: AnyNode) => evaluate(save.params.body.placements, { ...base, _local: { placementDraft: draft } }, computedFor(base));

  // @scenario case=save_turn_on_new_position
  // @effects page_form_card_save_keeps_existing_and_adds_position
  it('새 자리를 켜면 그 자리를 더해 보내고, 이미 올라가 있는 자리는 설정 그대로 함께 싣는다(빠뜨리면 서버가 그 자리에서 뺀다)', () => {
    expect(save.target).toBe('/api/modules/sirsoft-page/admin/pages/{{route?.id}}/placements');
    expect(save.params.method).toBe('PUT');
    expect(body({ position: 'home_content_bottom', patch: { is_active: true } })).toEqual([
      { position: 'home_content_top', is_active: true, show_title: true, show_more_link: false, max_height: 320, empty_locale: 'hide' },
      { position: 'home_content_bottom', is_active: true },
    ]);
  });

  // @scenario case=save_change_option
  // @effects page_form_card_save_patches_one_position
  it('올라가 있는 자리의 설정을 바꾸면 그 값만 바뀌고 나머지 설정은 그대로 간다', () => {
    expect(body({ position: 'home_content_top', patch: { max_height: null } })).toEqual([
      { position: 'home_content_top', is_active: true, show_title: true, show_more_link: false, max_height: null, empty_locale: 'hide' },
    ]);
    expect(body({ position: 'home_content_top', patch: { is_active: false } })[0]).toMatchObject({ position: 'home_content_top', is_active: false, show_title: true, max_height: 320 });
  });

  // @scenario case=save_control_patches
  // @effects page_form_card_controls_build_patch
  it('각 컨트롤이 심는 작업본 — 자리 스위치는 켜짐의 반대, 제목과 더 보기도 반대, 높이는 숫자나 null, 빈 번역은 두 값 중 하나', () => {
    const patches = collect(card, (n) => n.handler === 'setState' && n.params?.placementDraft).map((n) => n.params);
    expect(patches).toHaveLength(5);
    const kinds = patches.map((p) => evaluate(p.placementSaving, { pos: { key: 'k' } }));
    expect(kinds).toEqual(['k:active', 'k:title', 'k:more', 'k:height', 'k:empty']);
    for (const p of patches) expect(p.placementDraft.position).toBe('{{pos.key}}');
    const patch = (index: number, scope: AnyNode) => evaluate(patches[index].placementDraft.patch, scope);

    expect(patch(0, { pos: { item: null } })).toEqual({ is_active: true });
    expect(patch(0, { pos: { item: { is_active: true } } })).toEqual({ is_active: false });
    expect(patch(0, { pos: { item: { is_active: false } } })).toEqual({ is_active: true });
    expect(patch(1, { pos: { item: { show_title: false } } })).toEqual({ show_title: true });
    expect(patch(2, { pos: { item: { show_more_link: true } } })).toEqual({ show_more_link: false });
    expect(patch(3, { $event: { target: { value: '' } } })).toEqual({ max_height: null });
    expect(patch(3, { $event: { target: { value: '480' } } })).toEqual({ max_height: 480 });
    expect(patch(4, { $event: { target: { value: 'fallback' } } })).toEqual({ empty_locale: 'fallback' });
    expect(patch(4, { $event: { target: { value: 'hide' } } })).toEqual({ empty_locale: 'hide' });

    // 다섯 컨트롤 모두 같은 저장 액션을 부르고, 저장 중에는 다시 보내지 않는다
    const sequences = collect(card, (n) => n.handler === 'sequence' && JSON.stringify(n).includes('savePagePlacements'));
    expect(sequences).toHaveLength(5);
    for (const sequence of sequences) expect(sequence.if).toBe('{{!_local.placementSaving}}');
  });

  // @scenario case=save_height_options
  // @effects page_form_card_height_options_include_current_value
  it('높이 선택지는 「제한 없음」과 정해 둔 값들이고, 지금 값이 그 밖이면(관리 탭에서 직접 적은 값) 목록에 끼워 넣는다', () => {
    const select = collect(card, (n) => n.name === 'Select' && String(n.id).startsWith('placement_height_'))[0];
    const values = (maxHeight: number | null) => evaluate(select.props.options, { pos: { item: { max_height: maxHeight } } }).map((o: AnyNode) => o.value);

    expect(values(null)).toEqual(['', '200', '320', '480', '640', '800']);
    expect(values(320)).toEqual(['', '200', '320', '480', '640', '800']);
    expect(values(1234)).toEqual(['', '200', '320', '480', '640', '800', '1234']);
    expect(evaluate(select.props.value, { pos: { item: { max_height: null } } })).toBe('');
    expect(evaluate(select.props.value, { pos: { item: { max_height: 480 } } })).toBe('480');
  });

  // @scenario case=response_success
  // @effects page_form_card_save_feedback
  it('성공하면 다시 받고 알림을 띄운다. 상한 초과 같은 검증 오류(422)는 그 자리 줄 아래에 남기고, 권한 없음과 통신 오류는 알림으로 띄운다', () => {
    expect(actionsOf(save.onSuccess, 'refetchDataSource').map((a) => a.params.dataSourceId)).toEqual(['pagePlacementItems', 'placementPositions']);
    expect(actionsOf(save.onSuccess, 'toast')[0].params).toMatchObject({ type: 'success', message: '{{response.message}}' });
    expect(actionsOf(save.onSuccess, 'setState')[0].params).toMatchObject({ placementSaving: null });

    const [invalid, other] = save.onError.conditions;
    expect(evaluate(invalid.if, { error: { status: 422 } })).toBe(true);
    expect(evaluate(invalid.if, { error: { status: 403 } })).toBe(false);
    const inline = actionsOf(invalid, 'setState')[0].params;
    expect(inline.placementSaving).toBeNull();
    const scope = { _local: { placementDraft: { position: 'home_content_bottom' } }, error: { status: 422, message: '입력값을 확인해 주세요', errors: { 'placements.1.position': ['이 자리에는 5개까지 올릴 수 있습니다'] } } };
    expect(evaluate(inline.placementError.position, scope)).toBe('home_content_bottom');
    expect(evaluate(inline.placementError.message, scope)).toBe('이 자리에는 5개까지 올릴 수 있습니다');
    expect(evaluate(inline.placementError.message, { ...scope, error: { status: 422, message: '입력값을 확인해 주세요' } })).toBe('입력값을 확인해 주세요');
    expect(actionsOf(invalid, 'toast')).toHaveLength(0);

    expect(other.if).toBeUndefined();
    expect(actionsOf(other, 'setState')[0].params.placementSaving).toBeNull();
    const toast = actionsOf(other, 'toast')[0].params;
    expect(toast.type).toBe('error');
    expect(evaluate(toast.message, { error: { message: '권한이 없습니다' } })).toBe('권한이 없습니다');
    expect(evaluate(toast.message, { error: {} })).toBe('sirsoft-page.admin.placement.save_failed');
  });
});

describe('본문 폼과의 경계', () => {
  // @scenario case=boundary_form_state
  // @effects page_form_card_does_not_touch_form_state
  it('카드는 본문 폼 상태(form)와 「고친 것 있음」 표시를 건드리지 않고, 폼 자동 바인딩에도 걸리지 않는다', () => {
    const writes = [...actionsOf(card, 'setState'), ...actionsOf((form as AnyNode).named_actions.savePagePlacements, 'setState')];
    expect(writes.length).toBeGreaterThan(5);
    for (const write of writes) {
      expect(write.params.target).toBe('local');
      const keys = Object.keys(write.params).filter((key) => key !== 'target');
      expect(keys.every((key) => key.startsWith('placement')), keys.join(',')).toBe(true);
    }
    // 폼 값으로 묶이는 name 을 달지 않는다 — 달면 본문 폼의 값과 「고친 것 있음」에 섞인다
    const controls = collect(card, (n) => ['Toggle', 'Select', 'Input'].includes(n.name));
    expect(controls.length).toBe(5);
    for (const control of controls) expect(control.props?.name).toBeUndefined();
    for (const select of controls.filter((n) => n.name === 'Select')) expect(select.props.autoBinding).toBe(false);
  });

  // @scenario case=boundary_form_save
  // @effects page_form_save_flow_unchanged
  it('본문 저장 요청은 그대로다 — 폼 값과 임시 키만 보내고 화면 노출 값은 싣지 않는다', () => {
    const saveButton = findById(form, 'footer_save_button')!;
    const call = actionsOf(saveButton, 'apiCall')[0];
    expect(call.params.body).toBe('{{Object.assign({}, _local.form, { temp_key: _local.tempKey })}}');
    expect(JSON.stringify(saveButton)).not.toContain('lacement');
    expect((form as AnyNode).meta.leave_guard).toBe('{{_local.hasChanges === true}}');
    // 카드는 저장 단추 줄 앞, 폼 묶음 안에 있다
    const root = findById(form, 'page_form_content')!;
    const ids = root.children.map((child: AnyNode) => child.id);
    expect(ids.indexOf('section_placements')).toBeGreaterThan(ids.indexOf('section_seo'));
    expect(ids.indexOf('section_placements')).toBeLessThan(ids.indexOf('footer_buttons'));
  });

  // @scenario case=boundary_translations
  // @effects page_form_card_translation_keys_exist
  it('카드가 쓰는 문구 키가 한국어와 영어에 모두 있다', () => {
    const keys = translationKeys(card).filter((key) => key.startsWith('admin.placement.'));
    expect(keys.length).toBeGreaterThan(12);
    for (const [lang, admin] of [[ko, koAdmin], [en, enAdmin]] as Array<[AnyNode, AnyNode]>) {
      const dict = { ...lang, admin };
      for (const key of keys) expect(pick(dict, key), key).toBeTruthy();
    }
  });
});
