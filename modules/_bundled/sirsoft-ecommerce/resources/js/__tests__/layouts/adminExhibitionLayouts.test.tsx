/**
 * @file adminExhibitionLayouts.test.tsx
 * @description 관리자 기획전 목록·[분류 관리] 창·폼 진입과 저장
 *
 * - 라우트 3개(목록·등록·수정)와 권한
 * - 목록: 체크 열 + 9칸·열 선택기·칸 안 줄바꿈(가로로 넘치지 않게), 조회 조건(검색 대상·종료 후·기간 포함)이 URL 쿼리 ↔ 필터 입력값으로
 *   오가는지, 필터 슬롯(기본/상세)·검색편집·빠른 기간·초기화 두 벌, 행 메뉴 [주소 복사]·[삭제]
 * - 일괄 노출·선택 삭제: 선택 → 일괄 바 잠금(권한·선택·방향) → 확인 창 → PATCH bulk-visibility / POST bulk-delete → 선택 비움·다시 받기
 * - [분류 관리] 창: 추가·순서·삭제가 작업본만 바꾸고, [저장] 핸들러가 삭제 → 바뀐 줄 고침 → 새 줄 추가 → 순서 저장을 보낸다
 * - 폼: 등록 진입은 form 을 먼저 비운 뒤 「본문 1 + 상품 묶음 1」, 수정 진입은 응답의 탭·구역·본문을 폼 모양으로 되살린다,
 *   저장 응답 `warnings` 가 있으면 성공 안내 뒤 스타일 문구를 띄운다
 * - 화면 전체의 식이 엔진 평가기로 파싱된다(지원하지 않는 문법이 섞이면 화면에서 조용히 날것 문자열이 된다)
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect, vi, afterEach } from 'vitest';
import { readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { parseToAstCached } from '@core/template-engine/SafeExpressionEvaluator';
import { asArray } from '@core/template-engine/__tests__/utils/layoutShapeUtils';
import routes from '../../../routes/admin.json';
import listLayout from '../../../layouts/admin/admin_ecommerce_exhibition_list.json';
import listFilter from '../../../layouts/admin/partials/admin_ecommerce_exhibition_list/_partial_filter.json';
import listGrid from '../../../layouts/admin/partials/admin_ecommerce_exhibition_list/_partial_datagrid.json';
import categoriesModal from '../../../layouts/admin/partials/admin_ecommerce_exhibition_list/_modal_categories.json';
import deleteModal from '../../../layouts/admin/partials/admin_ecommerce_exhibition_list/_modal_delete_confirm.json';
import bulkVisibilityModal from '../../../layouts/admin/partials/admin_ecommerce_exhibition_list/_modal_bulk_visibility_confirm.json';
import bulkDeleteModal from '../../../layouts/admin/partials/admin_ecommerce_exhibition_list/_modal_bulk_delete_confirm.json';
import formLayout from '../../../layouts/admin/admin_ecommerce_exhibition_form.json';
import { saveExhibitionCategoriesHandler } from '../../handlers/exhibitionCategoryHandlers';
import { copyToClipboardHandler } from '../../handlers/copyToClipboard';
import { handlerMap } from '../../handlers';
import { actionsFor, byId, ev, findAll, helpers, run, type Json, type RunState } from '../utils/layoutActionRunner';

const LAYOUT_ROOT = resolve(__dirname, '../../../layouts/admin');

afterEach(() => {
    delete (window as any).G7Core;
    vi.restoreAllMocks();
});

/** 수정 진입 응답(상세) */
const detail = {
    id: 501, slug: 'winter-sale', exhibition_category_id: 1, title: { ko: '윈터' }, subtitle: { ko: '부제' },
    starts_at: '2026-12-01T00:00', ends_at: null, after_end: 'hide', is_visible: false,
    images: { thumbnail: { id: 1 }, banner_pc: null, banner_mobile: null },
    tabs: [{ key: '21', id: 21, name: { ko: '남성' } }, { key: '22', id: 22, name: { ko: '여성' } }],
    sections: [
        { key: '11', id: 11, tab_key: null, type: 'content', title: null, content: { ko: '<style>.a{}</style><p class="a">본문</p>' }, initial_count: 10, link_url: null, link_new_window: false, products: [], coupons: [], images: { section_pc: null, section_mobile: null } },
        { key: '12', id: 12, tab_key: '21', type: 'products', title: { ko: 'BEST' }, content: null, initial_count: 2, link_url: null, link_new_window: false, products: [{ product_id: 5 }], coupons: [], images: {} },
        { key: '13', id: 13, tab_key: '22', type: 'image', title: null, content: null, initial_count: 10, link_url: '/shop', link_new_window: true, products: [], coupons: [], images: { section_pc: { id: 9 } } },
    ],
};

describe('기획전 관리자 라우트', () => {
    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('목록·등록·수정 세 라우트가 각 권한과 레이아웃을 가리킨다', () => {
        const list = (routes as Json).routes ?? routes;
        const pick = (path: string) => (list as Json[]).find((r) => r.path === path);
        expect(pick('*/admin/ecommerce/exhibitions')).toMatchObject({ layout: 'admin_ecommerce_exhibition_list', permission: 'sirsoft-ecommerce.exhibitions.read', auth_required: true });
        expect(pick('*/admin/ecommerce/exhibition-create')).toMatchObject({ layout: 'admin_ecommerce_exhibition_form', permission: 'sirsoft-ecommerce.exhibitions.create' });
        expect(pick('*/admin/ecommerce/exhibitions/:id/edit')).toMatchObject({ layout: 'admin_ecommerce_exhibition_form', permission: 'sirsoft-ecommerce.exhibitions.update' });
    });
});

describe('기획전 목록', () => {
    const grid = findAll(listGrid, (n) => n.name === 'DataGrid')[0];
    const rowActionSwitch = actionsFor(grid, 'onRowAction')[0] ?? (grid.actions ?? []).find((a: Json) => a.event === 'onRowAction');

    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('표는 체크 열 + 9칸(사진·제목·분류·기간·상태·구역/상품·조회수·노출·행 메뉴)이고 제목 칸은 최소 150px, 1280 폭 표 틀 안에 든다', () => {
        const fields = grid.props.columns.map((c: Json) => c.field);
        expect(fields).toEqual(['checkbox', 'thumbnail_url', 'title_localized', 'category_name', 'period', 'status_label', 'sections_count', 'view_count', 'is_visible']);
        expect(grid.props.rowActions.map((a: Json) => a.id)).toEqual(['copy_url', 'edit', 'divider', 'delete']);
        // 제목은 최소 150px — 좁은 창에서 제목이 몇 글자 폭으로 눌리지 않는다(1280 실측: 폭 없을 때 79px)
        expect(grid.props.columns.find((c: Json) => c.field === 'title_localized').width).toBe('150px');
        // 1280 폭(사이드바 펼침)의 표 틀은 961px(실측). 열 폭 합에 내용이 폭보다 큰 칸의 덧폭을 더해도 그 안에 들어야
        // 가로 스크롤이 생기지 않는다(명세 「1280·1440·1490 폭에서 가로 스크롤이 생기지 않게」).
        // 덧폭(실측): 체크 열 +8(40→48) · 사진 +24(56→80, 32px 그림 + 칸 여백 48) · 행 메뉴 열 80(열 정의 밖)
        const fixed = grid.props.columns.reduce((sum: number, c: Json) => sum + (c.width ? parseInt(c.width, 10) : 0), 0);
        expect(fixed + 8 + 24 + 80).toBeLessThanOrEqual(958);
        const viewCell = grid.props.columns.find((c: Json) => c.field === 'view_count').cellChildren[0];
        expect(ev(viewCell.text, { row: { view_count: 42387 } })).toBe((42387).toLocaleString());
        expect(grid.props.rowLabelField).toBe('title_localized');
        expect(grid.props.selectable).toBe(true);
        expect(ev(grid.props.selectedIds, { _global: { exhibitionSelectedIds: [3, 4] } })).toEqual([3, 4]);
    });

    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('제목·분류는 칸 안에서 줄을 바꾸고, 기간은 초를 뺀 두 줄이며 줄마다 끊지 않는다', () => {
        expect(byId(listGrid, 'exhibition_title_cell').props.className).toContain('ecommerce:whitespace-normal');
        const period = byId(listGrid, 'exhibition_period_cell');
        // 날짜 중간(「2026-11-」/「01」)에서 갈라지지 않게 줄마다 끊지 않는다(1280 실측: 다섯 줄로 갈라졌다)
        expect(period.props.className).toContain('ecommerce:whitespace-nowrap');
        const [always, start, end] = period.children as Json[];
        const row = { starts_at_formatted: '2026-12-01 10:00:00', ends_at_formatted: null };
        expect(ev(always.if, { row })).toBe(false);
        expect(ev(start.text, { ...helpers(), row })).toBe('2026-12-01 10:00');
        expect(ev(end.text, { ...helpers(), row })).toBe('~ sirsoft-ecommerce.admin.exhibition.table.period_open_end');
        expect(ev(always.if, { row: { starts_at_formatted: null, ends_at_formatted: null } })).toBe(true);
    });

    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('열 선택기는 표의 데이터 열과 같은 목록·기본값을 가지고 브라우저 저장 id 를 갖는다', () => {
        const selector = byId(listFilter, 'exhibition_column_selector');
        expect(selector.props.id).toBe('admin_exhibition_list_columns');
        const dataFields = grid.props.columns.map((c: Json) => c.field).filter((f: string) => f !== 'checkbox');
        expect(selector.props.columns.map((c: Json) => c.field)).toEqual(dataFields);
        expect(selector.props.defaultColumns).toEqual(dataFields);
        expect((listLayout as Json).initLocal.visibleColumns).toEqual(dataFields);
        const s: RunState = { local: {}, global: {} };
        run(actionsFor(selector, 'onColumnVisibilityChange'), s, { $args: [['title_localized', 'status_label']] });
        expect(s.local.visibleColumns).toEqual(['title_localized', 'status_label']);
    });

    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('조회 요청은 URL 쿼리에서 검색 대상·검색어·분류·상태·노출·종료 후·기간·정렬·쪽을 읽는다', () => {
        const ds = (listLayout as Json).data_sources.find((d: Json) => d.id === 'exhibitions');
        const params = ev(ds.params, { query: { status: 'ended', is_visible: '0', exhibition_category_id: '3', search: '윈터', search_field: 'slug', after_end: 'hide', date_type: 'starts_at', start_date: '2026-12-01', end_date: '2026-12-31', page: '2', sort_by: 'view_count', sort_order: 'desc' } });
        expect(params).toEqual({ page: '2', per_page: 20, status: 'ended', is_visible: '0', exhibition_category_id: '3', search: '윈터', search_field: 'slug', after_end: 'hide', date_type: 'starts_at', start_date: '2026-12-01', end_date: '2026-12-31', sort_by: 'view_count', sort_order: 'desc' });
    });

    // @scenario case=admin_list_filters
    // @effects exhibition_admin_screens_wired
    it('필터 행은 한 번만 정의되고 기본 노출 필터(분류·상태·노출)는 기본 칸, 나머지(종료 후·기간)는 상세검색 칸으로 간다', () => {
        const rows = ['exhibition_category_filter_row', 'exhibition_status_filter_row', 'exhibition_visibility_filter_row', 'exhibition_after_end_filter_row', 'exhibition_period_filter_row'].map((id) => byId(listFilter, id));
        const defaults = (listLayout as Json).initLocal.visibleFilters;
        expect(defaults).toEqual(['category', 'status', 'visibility']);
        expect(rows.map((r) => ev(r.slot, { _local: { visibleFilters: defaults } }))).toEqual(['basic_filters', 'basic_filters', 'basic_filters', 'detail_filters', 'detail_filters']);

        // 검색편집 — 켜면 상세검색을 강제로 펼치고, 체크박스로 기간을 기본 칸에 올린다
        const s: RunState = { local: { visibleFilters: [...defaults], isEditMode: false, showDetailFilter: false }, global: {} };
        run(actionsFor(byId(listFilter, 'exhibition_edit_search_button_pc'), 'click'), s);
        expect(s.local).toMatchObject({ isEditMode: true, showDetailFilter: true });
        const periodToggle = findAll(rows[4], (n) => n.name === 'Input' && n.props?.type === 'checkbox')[0];
        run(actionsFor(periodToggle, 'change'), s);
        expect(s.local.visibleFilters).toEqual(['category', 'status', 'visibility', 'period']);
        expect(ev(rows[4].slot, { _local: s.local })).toBe('basic_filters');

        const selector = byId(listLayout, 'exhibition_filter_visibility_selector');
        expect(selector.props.id).toBe('admin_ecommerce_exhibition_filters');
        const load = asArray((listLayout as Json).init_actions)[0];
        expect(load).toMatchObject({ handler: 'sirsoft-ecommerce.loadVisibleFilters', params: { id: 'admin_ecommerce_exhibition_filters', defaultFilters: defaults } });

        const detail = byId(listFilter, 'exhibition_detail_search_button');
        run(actionsFor(detail, 'click'), s);
        expect(s.local.showDetailFilter).toBe(false);
    });

    // @scenario case=admin_list_filters
    // @effects exhibition_admin_screens_wired
    it('필터 입력값은 고르기만 하고 [검색] 이 URL 쿼리로 옮겨 1쪽부터 다시 받는다(「전체」 와 등록일 기준은 싣지 않는다)', () => {
        const s: RunState = { local: { filter: { searchField: 'all', search: '', categoryId: '', status: '', isVisible: '', afterEnd: '', dateType: 'created_at', startDate: '', endDate: '', dateQuick: '' } }, global: {} };
        const statusRadio = findAll(byId(listFilter, 'exhibition_filter_status'), (n) => n.name === 'Input')[0];
        run(actionsFor(statusRadio, 'change'), s, { opt: { value: 'ended', key: 'ended' } });
        const visRadio = findAll(byId(listFilter, 'exhibition_filter_visible'), (n) => n.name === 'Input')[0];
        run(actionsFor(visRadio, 'change'), s, { vopt: { value: '0', key: 'off' } });
        const afterRadio = findAll(byId(listFilter, 'exhibition_filter_after_end'), (n) => n.name === 'Input')[0];
        run(actionsFor(afterRadio, 'change'), s, { aopt: { value: 'hide' } });
        run(actionsFor(byId(listFilter, 'exhibition_filter_search_field'), 'change'), s, { $event: { target: { value: 'slug' } } });
        run(actionsFor(byId(listFilter, 'exhibition_filter_search'), 'change'), s, { $event: { target: { value: 'winter' } } });
        run(actionsFor(byId(listFilter, 'exhibition_filter_date_type'), 'change'), s, { $event: { target: { value: 'ends_at' } } });
        run(actionsFor(byId(listFilter, 'exhibition_filter_start_date'), 'change'), s, { $event: { target: { value: '2026-12-01' } } });
        expect(s.local.filter).toMatchObject({ status: 'ended', isVisible: '0', afterEnd: 'hide', searchField: 'slug', search: 'winter', dateType: 'ends_at', startDate: '2026-12-01', dateQuick: '' });

        const log = run((listLayout as Json).named_actions.searchExhibitions, s);
        expect(log.navigations[0]).toEqual({ path: '/admin/ecommerce/exhibitions', query: { search_field: 'slug', search: 'winter', status: 'ended', is_visible: '0', exhibition_category_id: '', after_end: 'hide', date_type: 'ends_at', start_date: '2026-12-01', end_date: '', page: 1 } });

        // 날짜가 없으면 기간 기준을 싣지 않고, 「전체」 검색 대상도 싣지 않는다
        const bare: RunState = { local: { filter: { searchField: 'all', search: 'x', dateType: 'starts_at', startDate: '', endDate: '' } }, global: {} };
        const q = run((listLayout as Json).named_actions.searchExhibitions, bare).navigations[0].query;
        expect(q).toMatchObject({ search_field: '', date_type: '', search: 'x', page: 1 });
    });

    // @scenario case=admin_list_filters
    // @effects exhibition_admin_screens_wired
    it('빠른 기간 단추 여섯은 날짜 핸들러로 시작·종료일을 채우고 눌린 표시를 남긴다', () => {
        const quick = findAll(byId(listFilter, 'exhibition_filter_date_quick'), (n) => n.name === 'Button')[0];
        expect(ev(quick.iteration.source, {})).toEqual(['today', 'week', 'month', '3months', '6months', '1year']);
        const seq = actionsFor(quick, 'click')[0];
        expect(seq.handler).toBe('sequence');
        const [handlerStep, assign] = seq.actions as Json[];
        expect(handlerStep.handler).toBe('sirsoft-ecommerce.setDateRange');
        expect(ev(handlerStep.params.preset, { qd: 'month' })).toBe('month');
        const s: RunState = { local: { filter: {} }, global: {} };
        run(assign, s, { $prev: { preset: 'month', startDate: '2026-11-13', endDate: '2026-12-13' } });
        expect(s.local.filter).toEqual({ dateQuick: 'month', startDate: '2026-11-13', endDate: '2026-12-13' });
        expect(ev(quick.props['aria-pressed'], { qd: 'month', _local: s.local })).toBe(true);
        expect(handlerMap.setDateRange).toBeTypeOf('function');
    });

    // @scenario case=admin_list_filters
    // @effects exhibition_admin_screens_wired
    it('진입 시 URL 쿼리를 필터 입력값으로 되돌려 담고, 상세 필터가 걸려 있으면 상세검색을 펼친다', () => {
        const s: RunState = { local: {}, global: {} };
        run(asArray((listLayout as Json).init_actions).slice(1), s, { query: { status: 'scheduled', is_visible: '1', exhibition_category_id: '4', search: 'x', search_field: 'title', after_end: 'hide', date_type: 'starts_at', start_date: '2026-12-01' } });
        expect(s.local.filter).toEqual({ searchField: 'title', search: 'x', categoryId: '4', status: 'scheduled', isVisible: '1', afterEnd: 'hide', dateType: 'starts_at', startDate: '2026-12-01', endDate: '', dateQuick: '' });
        expect(s.local.showDetailFilter).toBe(true);
        const plain: RunState = { local: {}, global: {} };
        run(asArray((listLayout as Json).init_actions).slice(1), plain, { query: {} });
        expect(plain.local.showDetailFilter).toBe(false);
        expect(plain.local.filter.searchField).toBe('all');
    });

    // @scenario case=admin_list_filters
    // @effects exhibition_admin_screens_wired
    it('[초기화] 넓은·좁은 두 벌이 입력값을 비우고 조건 없는 목록으로 간다', () => {
        for (const id of ['exhibition_reset_button', 'exhibition_reset_button_mobile']) {
            const s: RunState = { local: { filter: { searchField: 'slug', search: 'a', status: 'ended', afterEnd: 'hide', dateType: 'ends_at', startDate: '2026-01-01', dateQuick: 'week' } }, global: {} };
            const log = run(actionsFor(byId(listFilter, id), 'click'), s);
            expect(s.local.filter).toEqual({ searchField: 'all', search: '', categoryId: '', status: '', isVisible: '', afterEnd: '', dateType: 'created_at', startDate: '', endDate: '', dateQuick: '' });
            expect(log.navigations[0].path).toBe('/admin/ecommerce/exhibitions');
        }
    });

    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('행 메뉴 [주소 복사] 는 site_url 을 복사하고 결과로 안내를 가른다, [삭제] 는 대상을 담고 확인 창을 연다', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        Object.defineProperty(window, 'isSecureContext', { value: true, configurable: true });
        Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
        expect(await copyToClipboardHandler({ params: { text: 'https://g7.dev/shop/exhibition/winter-sale' } })).toBe(true);
        expect(writeText).toHaveBeenCalledWith('https://g7.dev/shop/exhibition/winter-sale');
        expect(await copyToClipboardHandler({ params: { text: '' } })).toBe(false);
        expect(handlerMap.copyToClipboard).toBe(copyToClipboardHandler);

        expect(rowActionSwitch.handler).toBe('switch');
        const action = rowActionSwitch.cases.copy_url;
        expect(action.handler).toBe('sirsoft-ecommerce.copyToClipboard');
        expect(ev(action.params.text, { $args: ['copy_url', { site_url: 'https://g7.dev/shop/exhibition/a' }] })).toBe('https://g7.dev/shop/exhibition/a');
        const ok = run(action.onSuccess, { local: {}, global: {} }, { result: true });
        const fail = run(action.onSuccess, { local: {}, global: {} }, { result: false });
        expect(ok.toasts[0]).toEqual({ type: 'success', message: '$t:sirsoft-ecommerce.admin.exhibition.messages.url_copied' });
        expect(fail.toasts[0].type).toBe('error');
        expect(grid.props.rowActions.find((a: Json) => a.id === 'copy_url').disabledField).toBe('site_url');

        const s: RunState = { local: {}, global: {} };
        const del = run(rowActionSwitch.cases.delete, s, { $args: ['delete', { id: 9, title_localized: '윈터' }] });
        expect(s.global.exhibitionDeleteTarget).toEqual({ id: 9, title: '윈터' });
        expect(del.modals).toEqual([{ op: 'open', target: 'exhibition_delete_modal' }]);
    });

    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('삭제 확인 창은 대상을 DELETE 하고 선택에서 빼며 목록을 다시 받는다', () => {
        const s: RunState = { local: {}, global: { exhibitionDeleteTarget: { id: 501, title: '윈터' }, exhibitionSelectedIds: [501, 7] } };
        const log = run(actionsFor(byId(deleteModal, 'exhibition_delete_confirm_button'), 'click'), s, {}, undefined, () => ({ ok: true, response: { message: '삭제했습니다' } }));
        expect(log.requests[0]).toMatchObject({ target: '/api/modules/sirsoft-ecommerce/admin/exhibitions/501', method: 'DELETE' });
        expect(log.refetches).toEqual(['exhibitions']);
        expect(s.global.exhibitionDeleting).toBe(false);
        expect(s.global.exhibitionSelectedIds).toEqual([7]);
    });
});

describe('기획전 목록 — 일괄 노출·선택 삭제', () => {
    const grid = findAll(listGrid, (n) => n.name === 'DataGrid')[0];
    const applyButton = byId(listGrid, 'exhibition_bulk_visibility_apply');
    const deleteButton = byId(listGrid, 'exhibition_bulk_delete_button');
    const abilities = (update: boolean, del: boolean) => ({ exhibitions: { data: { abilities: { can_update: update, can_delete: del } } } });

    // @scenario case=admin_list_bulk
    // @effects exhibition_admin_screens_wired
    it('체크하면 선택이 전역에 담기고, [적용] 은 선택·방향·수정 권한이 모두 있어야, [선택 삭제] 는 선택·삭제 권한이 있어야 풀린다', () => {
        const s: RunState = { local: {}, global: {} };
        run(actionsFor(grid, 'onSelectionChange'), s, { $args: [[3, 5]] });
        expect(s.global.exhibitionSelectedIds).toEqual([3, 5]);
        const count = byId(listGrid, 'exhibition_bulk_selected_count');
        expect(ev(count.text, { ...helpers(), _global: s.global })).toBe('$t:sirsoft-ecommerce.admin.exhibition.bulk.selected_count|count=2');

        run(actionsFor(byId(listGrid, 'exhibition_bulk_visibility_select'), 'change'), s, { $event: { target: { value: '0' } } });
        expect(s.local.bulkVisibility).toBe('0');
        const ctx = (extra: Json) => ({ _local: s.local, _global: s.global, ...extra });
        expect(ev(applyButton.props.disabled, ctx(abilities(true, true)))).toBe(false);
        expect(ev(applyButton.props.disabled, ctx(abilities(false, true)))).toBe(true);
        expect(ev(deleteButton.props.disabled, ctx(abilities(true, true)))).toBe(false);
        expect(ev(deleteButton.props.disabled, ctx(abilities(true, false)))).toBe(true);
        expect(ev(applyButton.props.disabled, { _local: {}, _global: { exhibitionSelectedIds: [3] }, ...abilities(true, true) })).toBe(true);
        expect(ev(deleteButton.props.disabled, { _local: {}, _global: { exhibitionSelectedIds: [] }, ...abilities(true, true) })).toBe(true);

        const log = run(actionsFor(applyButton, 'click'), s);
        expect(s.global.exhibitionBulkVisibility).toBe('0');
        expect(log.modals).toEqual([{ op: 'open', target: 'exhibition_bulk_visibility_modal' }]);
        expect(run(actionsFor(deleteButton, 'click'), s).modals).toEqual([{ op: 'open', target: 'exhibition_bulk_delete_modal' }]);
        expect(JSON.stringify((listLayout as Json).modals)).toContain('_modal_bulk_visibility_confirm');
        expect(JSON.stringify((listLayout as Json).modals)).toContain('_modal_bulk_delete_confirm');
    });

    // @scenario case=admin_list_bulk
    // @effects exhibition_admin_screens_wired
    it('일괄 노출 확인 창은 PATCH bulk-visibility 로 보내고, 성공하면 선택·방향을 비우고 다시 받으며, 실패하면 잠금만 푼다', () => {
        const confirm = byId(bulkVisibilityModal, 'exhibition_bulk_visibility_confirm_button');
        const s: RunState = { local: {}, global: { exhibitionSelectedIds: [3, 5], exhibitionBulkVisibility: '0' } };
        const log = run(actionsFor(confirm, 'click'), s, {}, undefined, () => ({ ok: true, response: { message: '기획전 2개의 노출 여부를 바꿨습니다.' } }));
        expect(log.requests[0]).toMatchObject({ target: '/api/modules/sirsoft-ecommerce/admin/exhibitions/bulk-visibility', method: 'PATCH', body: { ids: [3, 5], is_visible: false } });
        expect(s.global).toMatchObject({ exhibitionSelectedIds: [], exhibitionBulkVisibility: '', exhibitionBulkSubmitting: false });
        expect(log.refetches).toEqual(['exhibitions']);
        expect(log.toasts[0]).toEqual({ type: 'success', message: '기획전 2개의 노출 여부를 바꿨습니다.' });
        expect(log.modals).toEqual([{ op: 'close' }]);

        const on: RunState = { local: {}, global: { exhibitionSelectedIds: [8], exhibitionBulkVisibility: '1' } };
        expect(run(actionsFor(confirm, 'click'), on).requests[0].body).toEqual({ ids: [8], is_visible: true });

        const failed: RunState = { local: {}, global: { exhibitionSelectedIds: [3], exhibitionBulkVisibility: '1' } };
        const failLog = run(actionsFor(confirm, 'click'), failed, {}, undefined, () => ({ ok: false, error: { status: 403, message: '권한이 없습니다.' } }));
        expect(failed.global.exhibitionSelectedIds).toEqual([3]);
        expect(failed.global.exhibitionBulkSubmitting).toBe(false);
        expect(failLog.toasts[0]).toEqual({ type: 'error', message: '권한이 없습니다.' });
    });

    // @scenario case=admin_list_bulk
    // @effects exhibition_admin_screens_wired
    it('선택 삭제 확인 창은 POST bulk-delete 로 보내고, 성공하면 선택을 비우고 다시 받는다', () => {
        const confirm = byId(bulkDeleteModal, 'exhibition_bulk_delete_confirm_button');
        const s: RunState = { local: {}, global: { exhibitionSelectedIds: [3, 5] } };
        const log = run(actionsFor(confirm, 'click'), s, {}, undefined, () => ({ ok: true, response: { message: '기획전 2개를 삭제했습니다.' } }));
        expect(log.requests[0]).toMatchObject({ target: '/api/modules/sirsoft-ecommerce/admin/exhibitions/bulk-delete', method: 'POST', body: { ids: [3, 5] } });
        expect(s.global.exhibitionSelectedIds).toEqual([]);
        expect(log.refetches).toEqual(['exhibitions']);
        expect(log.modals).toEqual([{ op: 'close' }]);
        const message = findAll(bulkDeleteModal, (n) => typeof n.text === 'string' && n.text.includes('bulk_delete_modal.message'))[0];
        expect(message).toBeTruthy();
    });
});

describe('기획전 [분류 관리] 창', () => {
    const modal = categoriesModal as Json;
    const template = findAll(modal, (n) => !!n.sortable)[0].itemTemplate as Json;
    const rowButton = (key: string) => findAll(template, (n) => n.name === 'Button' && String(n.props?.['aria-label'] ?? '').includes(key))[0];
    const draft = () => [
        { id: 1, key: 'c1', name: { ko: '세일' }, is_active: true },
        { id: 2, key: 'c2', name: { ko: '시즌' }, is_active: true },
    ];

    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('여는 단추가 지금 분류를 작업본·원본으로 담는다', () => {
        const s: RunState = { local: {}, global: {} };
        const log = run(actionsFor(byId(listLayout, 'manage_categories_button'), 'click'), s, { exhibitionCategories: { data: [{ id: 1, name: { ko: '세일' }, is_active: true, exhibitions_count: 3 }] } });
        expect(s.global.exhibitionCategoryDraft).toEqual([{ id: 1, key: 'c1', name: { ko: '세일' }, is_active: true, exhibitions_count: 3 }]);
        expect(s.global.exhibitionCategoryOriginal).toEqual([{ id: 1, name: { ko: '세일' }, is_active: true }]);
        expect(log.modals).toEqual([{ op: 'open', target: 'exhibition_categories_modal' }]);
    });

    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('추가는 끝에 새 줄, ↑↓·끌기는 순서, 삭제는 작업본에서 빼고 저장된 분류만 지울 목록에 넣는다', () => {
        const s: RunState = { local: {}, global: { exhibitionCategoryDraft: draft(), exhibitionCategoryDeletedIds: [] } };
        run(actionsFor(byId(modal, 'exhibition_category_add_button'), 'click'), s);
        expect(s.global.exhibitionCategoryDraft).toHaveLength(3);
        expect(s.global.exhibitionCategoryDraft[2]).toMatchObject({ id: null, name: {}, is_active: true });
        expect(s.global.exhibitionCategoryDraft[2].key).toMatch(/^new-/);

        run(actionsFor(rowButton('move_up'), 'click'), s, { cat: { ...draft()[1], _idx: 1 } });
        expect(s.global.exhibitionCategoryDraft.map((c: Json) => c.id)).toEqual([2, 1, null]);
        run(actionsFor(rowButton('remove_row'), 'click'), s, { cat: { ...draft()[0], _idx: 1 } });
        expect(s.global.exhibitionCategoryDraft.map((c: Json) => c.id)).toEqual([2, null]);
        expect(s.global.exhibitionCategoryDeletedIds).toEqual([1]);

        const sortNode = findAll(modal, (n) => !!n.sortable)[0];
        run(actionsFor(sortNode, 'onSortEnd'), s, { $sortedItems: [{ ...s.global.exhibitionCategoryDraft[1], _idx: 1 }, { ...s.global.exhibitionCategoryDraft[0], _idx: 0 }] });
        expect(s.global.exhibitionCategoryDraft.map((c: Json) => c.id)).toEqual([null, 2]);
        expect(s.global.exhibitionCategoryDraft[0]).not.toHaveProperty('_idx');
    });

    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('[저장] 은 작업본·지울 목록·원본을 핸들러에 넘기고, 실패하면 첫 사유를 창 안에 남긴다', () => {
        const save = byId(modal, 'exhibition_categories_save_button');
        const s: RunState = { local: {}, global: { exhibitionCategoryDraft: draft(), exhibitionCategoryDeletedIds: [3], exhibitionCategoryOriginal: draft() } };
        const log = run(actionsFor(save, 'click'), s);
        expect(log.handlers[0]).toEqual({ handler: 'sirsoft-ecommerce.saveExhibitionCategories', params: { rows: draft(), deletedIds: [3], original: draft() } });

        const action = findAll(save.actions, (n) => n.handler === 'sirsoft-ecommerce.saveExhibitionCategories')[0];
        const okLog = run(action.onSuccess, s, { result: { ok: true } });
        expect(okLog.refetches).toEqual(['exhibitionCategories', 'exhibitions']);
        expect(okLog.modals).toEqual([{ op: 'close' }]);
        const failState: RunState = { local: {}, global: {} };
        run(action.onSuccess, failState, { result: { ok: false, errors: { 'name.ko': ['이름을 입력하세요.'] } } });
        expect(failState.global.exhibitionCategoryError).toBe('이름을 입력하세요.');
    });

    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('저장 핸들러는 삭제 → 바뀐 기존 분류 고침 → 새 분류 추가 → 화면 순서대로 순서 저장을 보낸다', async () => {
        const calls: string[] = [];
        const api = {
            delete: vi.fn(async (url: string) => { calls.push(`DELETE ${url}`); return { success: true }; }),
            put: vi.fn(async (url: string, body: any) => { calls.push(`PUT ${url} ${JSON.stringify(body)}`); return { success: true }; }),
            post: vi.fn(async (url: string, body: any) => { calls.push(`POST ${url} ${JSON.stringify(body)}`); return { success: true, data: { id: 77 } }; }),
        };
        (window as any).G7Core = { api };
        const base = '/api/modules/sirsoft-ecommerce/admin/exhibition-categories';
        const result = await saveExhibitionCategoriesHandler({
            params: {
                rows: [
                    { id: null, key: 'new-x', name: { ko: '신상' }, is_active: true },
                    { id: 2, key: 'c2', name: { ko: '시즌' }, is_active: false },
                    { id: 4, key: 'c4', name: { ko: '그대로' }, is_active: true },
                ],
                deletedIds: [1],
                original: [{ id: 1, name: { ko: '세일' }, is_active: true }, { id: 2, name: { ko: '시즌' }, is_active: true }, { id: 4, name: { ko: '그대로', en: '' }, is_active: true }],
            },
        });
        expect(result).toEqual({ ok: true, message: null, errors: null, ids: [77, 2, 4] });
        expect(calls).toEqual([
            `DELETE ${base}/1`,
            `POST ${base} {"name":{"ko":"신상"},"is_active":true}`,
            `PUT ${base}/2 {"name":{"ko":"시즌"},"is_active":false}`,
            `PUT ${base}/order {"ids":[77,2,4]}`,
        ]);
        expect(handlerMap.saveExhibitionCategories).toBe(saveExhibitionCategoriesHandler);
    });

    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('저장 핸들러는 실패를 던지지 않고 서버 문구·검증 오류를 돌려준다', async () => {
        (window as any).G7Core = { api: { post: vi.fn(async () => { throw { response: { data: { message: '입력 오류', errors: { 'name.ko': ['필수'] } } } }; }), put: vi.fn(), delete: vi.fn() } };
        const result = await saveExhibitionCategoriesHandler({ params: { rows: [{ id: null, name: {}, is_active: true }], deletedIds: [], original: [] } });
        expect(result).toEqual({ ok: false, message: '입력 오류', errors: { 'name.ko': ['필수'] } });
    });
});

describe('기획전 폼 진입과 저장', () => {
    const layout = formLayout as Json;

    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('등록 진입은 form 을 먼저 비운 뒤 「본문 1 + 상품 묶음 1」 로 시작한다(S30)', () => {
        const init = layout.init_actions as Json[];
        expect(init[0]).toMatchObject({ handler: 'setState', if: '{{!route.id}}', params: { target: 'local', form: null } });
        const s: RunState = { local: { form: { slug: 'old', sections: [{ key: '99' }] } }, global: {} };
        run(init, s, { route: {} });
        expect(s.local.form.slug).toBe('');
        expect(s.local.form.sections.map((x: Json) => x.type)).toEqual(['content', 'products']);
        expect(s.local.form.sections.every((x: Json) => /^new-/.test(x.key) && x.tab_key === null)).toBe(true);
        expect(s.local.form).toMatchObject({ after_end: 'show_ended', is_visible: true, use_tabs: false, tabs: [] });
        expect(s.local.ui.imageTempKey).toBeTruthy();

        const edit: RunState = { local: { form: { slug: 'keep' } }, global: {} };
        run(init, edit, { route: { id: '501' } });
        expect(edit.local.form.slug).toBe('keep');
    });

    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('수정 진입은 응답의 탭·구역·본문을 폼 모양으로 되살린다(구역 열쇠 = id 문자열, 본문은 열쇠별 칸)', () => {
        const ds = layout.data_sources.find((d: Json) => d.id === 'exhibition');
        expect(ds.initLocal._merge).toBe('replace');
        const form = ev(ds.initLocal.form, { data: detail });
        expect(form.use_tabs).toBe(true);
        expect(form.tabs).toEqual([{ key: '21', name: { ko: '남성' } }, { key: '22', name: { ko: '여성' } }]);
        expect(form.sections.map((x: Json) => [x.key, x.tab_key, x.type])).toEqual([['11', null, 'content'], ['12', '21', 'products'], ['13', '22', 'image']]);
        expect(form.section_contents).toEqual({ 11: { ko: '<style>.a{}</style><p class="a">본문</p>' } });
        expect(form.sections[2]).toMatchObject({ link_url: '/shop', link_new_window: true, images: { section_pc: { id: 9 } } });
        expect(form).toMatchObject({ slug: 'winter-sale', after_end: 'hide', is_visible: false, images: { thumbnail: { id: 1 } } });
    });

    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('저장 응답에 warnings 가 있으면 성공 안내 뒤 스타일 문구를 띄우고, 수정은 응답으로 폼을 갈아 끼운다', () => {
        const save = byId(layout, 'footer_save_button');
        const response = { message: '기획전을 저장했습니다.', data: { ...detail, sections: [{ ...detail.sections[0], key: '31', id: 31 }], tabs: [], warnings: { dropped_styles: 2, message: '스타일 2개가 정책에 따라 빠졌습니다.' } } };
        const s: RunState = { local: { form: { slug: 'winter-sale', use_tabs: false, tabs: [], sections: [{ key: 'new-a', type: 'content' }], section_contents: { 'new-a': { ko: 'x' } } }, ui: { contentMediaTempKey: 'm' } }, global: {} };
        const log = run(actionsFor(save, 'click'), s, { route: { id: '501' } }, undefined, () => ({ ok: true, response }));
        expect(log.requests[0]).toMatchObject({ target: '/api/modules/sirsoft-ecommerce/admin/exhibitions/501', method: 'PUT' });
        expect(log.toasts).toEqual([
            { type: 'success', message: '기획전을 저장했습니다.' },
            { type: 'warning', message: '스타일 2개가 정책에 따라 빠졌습니다.' },
        ]);
        expect(s.local.form.sections.map((x: Json) => x.key)).toEqual(['31']);
        expect(s.local.hasChanges).toBe(false);
        expect(log.navigations).toEqual([]);

        const created = run(actionsFor(save, 'click'), { local: { form: {}, ui: {} }, global: {} }, { route: {} }, undefined, () => ({ ok: true, response: { message: '등록', data: { id: 777, warnings: null } } }));
        expect(created.requests[0]).toMatchObject({ target: '/api/modules/sirsoft-ecommerce/admin/exhibitions', method: 'POST' });
        expect(created.toasts).toHaveLength(1);
        expect(created.navigations[0].path).toBe('/admin/ecommerce/exhibitions/777/edit');
    });

    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('422 는 오류를 폼에 남기고 [저장] 잠금을 푼다', () => {
        const save = byId(layout, 'footer_save_button');
        const s: RunState = { local: { form: { sections: [] }, ui: {} }, global: {} };
        run(actionsFor(save, 'click'), s, { route: {} }, undefined, () => ({ ok: false, error: { status: 422, message: '오류', errors: { slug: ['이미 사용 중입니다.'] } } }));
        expect(s.local.errors).toEqual({ slug: ['이미 사용 중입니다.'] });
        expect(s.local.isSaving).toBe(false);
    });
});

describe('화면의 식', () => {
    const FILES = [
        'admin_ecommerce_exhibition_form.json', 'admin_ecommerce_exhibition_list.json',
        'partials/common/_modal_product_picker.json', 'partials/admin_ecommerce_product_form/_partial_related_products.json',
        'partials/admin_ecommerce_category_index/_modal_product_order.json', 'partials/admin_ecommerce_category_index/_panel_view.json',
        'partials/admin_ecommerce_settings/_tab_product_display.json',
        ...['_modal_tab_delete_confirm', '_modal_tabs_off_confirm', '_partial_basic_info', '_partial_images', '_partial_sections', '_section_content', '_section_coupons', '_section_image', '_section_products'].map((f) => `partials/admin_ecommerce_exhibition_form/${f}.json`),
        ...['_modal_categories', '_modal_delete_confirm', '_modal_bulk_visibility_confirm', '_modal_bulk_delete_confirm', '_partial_datagrid', '_partial_filter'].map((f) => `partials/admin_ecommerce_exhibition_list/${f}.json`),
    ];

    // @scenario case=admin_screens
    // @effects exhibition_admin_screens_wired
    it('모든 {{식}} 이 엔진 평가기로 파싱된다', () => {
        const strings = (x: any, out: string[] = []): string[] => {
            if (typeof x === 'string') out.push(x);
            else if (Array.isArray(x)) x.forEach((y) => strings(y, out));
            else if (x && typeof x === 'object') Object.values(x).forEach((y) => strings(y, out));

            return out;
        };
        const bad: string[] = [];
        let count = 0;
        for (const f of FILES) {
            for (const s of strings(JSON.parse(readFileSync(join(LAYOUT_ROOT, f), 'utf8')))) {
                const t = s.trim();
                const exprs = t.startsWith('{{') && t.endsWith('}}') && t.indexOf('{{', 2) === -1 ? [t.slice(2, -2)] : [...s.matchAll(/\{\{([^{}]*)\}\}/g)].map((m) => m[1]);
                for (const e of exprs) {
                    count++;
                    try {
                        parseToAstCached(e.trim().replace(/^raw:/, ''));
                    } catch (err: any) {
                        bad.push(`${f}: ${err?.message} :: ${e.slice(0, 120)}`);
                    }
                }
            }
        }
        expect(count).toBeGreaterThan(300);
        expect(bad, bad.join('\n')).toEqual([]);
        expect(helpers().$t('a', { n: 1 })).toBe('a|{"n":1}');
    });
});
