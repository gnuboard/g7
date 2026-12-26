/**
 * @file productPickerModal.test.tsx
 * @description 공용 「상품 찾기」 창
 *
 * 세 화면(기획전 상품 묶음·상품 폼 관련상품·분류 상품 순서)이 같은 창을 연다. 창은 기존 관리자 상품 목록 API 를 쓰고
 * (필터·검색·쪽, per_page 10), 체크는 `_global.productPicker.selected`(체크 순서)에 쌓여 쪽을 넘기거나 다시 검색해도 남는다.
 * 담긴 상품·자기 자신은 고를 수 없고, 담을 수 있는 수에 닿으면 남은 칸이 잠긴다. [선택 추가] 는 고른 요약을 사건에
 * 실어 보내고 받는 쪽 세 곳이 각자 목록 끝에 체크 순서대로 붙인다. [취소] 는 아무 목록도 바꾸지 않는다. 조회 실패·권한
 * 없음은 창 안에 문구로 보인다.
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect } from 'vitest';
import picker from '../../../layouts/admin/partials/common/_modal_product_picker.json';
import related from '../../../layouts/admin/partials/admin_ecommerce_product_form/_partial_related_products.json';
import orderModal from '../../../layouts/admin/partials/admin_ecommerce_category_index/_modal_product_order.json';
import sections from '../../../layouts/admin/partials/admin_ecommerce_exhibition_form/_partial_sections.json';
import pickerKo from '../../../lang/partial/ko/admin/product_picker.json';
import { actionsFor, byId, ev, findAll, helpers, listenersFor, run, type Json, type RunState } from '../utils/layoutActionRunner';

const root = picker as Json;
const EVENT = 'sirsoft-ecommerce:product-picker-add';
const ds = (id: string): Json => findAll(root, (n) => Array.isArray(n.data_sources))[0].data_sources.find((d: Json) => d.id === id);

/** 관리자 상품 목록 응답 한 줄 */
const row = (id: number, extra: Json = {}): Json => ({ id, product_code: `P-${id}`, name_localized: `상품${id}`, thumbnail_url: null, selling_price: 1000 * id, selling_price_formatted: `${id},000원`, sales_status: 'on_sale', sales_status_label: '판매중', display_status: 'visible', ...extra });

const pickerState = (picker: Json, rows: Json[] = []): RunState => ({
    local: {},
    global: {
        productPicker: { target: 'related_products', targetKey: null, excludeIds: [], excludeSelfId: null, remaining: 20, lockedCategoryId: null, selected: [], page: 1, ...picker },
        productPickerResult: { data: rows, pagination: { current_page: 1, last_page: 3, total: 25 } },
    },
});

const rowCheckbox = findAll(root, (n) => n.name === 'Input' && n.props?.type === 'checkbox' && !!n.if)[0];
const pageAll = byId(root, 'product_picker_page_all');
const toggleRow = (s: RunState, r: Json, checked = true) => run(actionsFor(rowCheckbox, 'change'), s, { row: r, $event: { target: { checked } } });

describe('공용 상품 찾기 창', () => {
    // @scenario case=product_picker_modal
    // @effects product_picker_selection_added
    it('조회는 관리자 상품 목록 API 를 쪽당 10개로 부르고, 적용한 필터·검색을 인자로 싣는다(판매상태는 배열)', () => {
        const d = ds('productPickerProducts');
        expect(d.endpoint).toBe('/api/modules/sirsoft-ecommerce/admin/products');
        expect(d.params.per_page).toBe(10);
        const params = ev(d.params, { _global: { productPicker: { page: 2, applied: { category_id: '11', brand_id: '3', sales_status: 'suspended', search_field: 'name', search_keyword: '코트' } } } });
        expect(params).toEqual({ page: 2, per_page: 10, category_id: '11', include_descendants: null, brand_id: '3', sales_status: ['suspended'], search_field: 'name', search_keyword: '코트' });
        // 비운 필터는 보내지 않는다(null)
        const empty = ev(d.params, { _global: { productPicker: { page: 1, applied: {} } } });
        expect(empty).toMatchObject({ category_id: null, brand_id: null, sales_status: null, search_field: 'all', search_keyword: null });
    });

    // @scenario case=product_picker_modal
    // @effects product_picker_selection_added
    it('[검색] 은 담아 둔 필터를 조회 조건으로 옮기고 1쪽부터 다시 받는다 — 고른 것은 남는다', () => {
        const s = pickerState({ page: 3, selected: [{ product_id: 1 }], draft: { category_id: '5', brand_id: '', sales_status: 'on_sale', search_field: 'sku', search_keyword: 'A-1' } });
        const log = run(actionsFor(byId(root, 'product_picker_search_button'), 'click'), s);
        expect(s.global.productPicker.applied).toEqual({ category_id: '5', brand_id: '', sales_status: 'on_sale', search_field: 'sku', search_keyword: 'A-1' });
        expect(s.global.productPicker.page).toBe(1);
        expect(s.global.productPicker.selected).toEqual([{ product_id: 1 }]);
        expect(log.refetches).toEqual(['productPickerProducts']);

        const reset = run(actionsFor(byId(root, 'product_picker_reset_button'), 'click'), s);
        expect(s.global.productPicker.applied).toEqual({ category_id: '', brand_id: '', sales_status: '', search_field: 'all', search_keyword: '' });
        expect(s.global.productPicker.selected).toEqual([{ product_id: 1 }]);
        expect(reset.refetches).toEqual(['productPickerProducts']);
    });

    // @scenario case=product_picker_modal
    // @effects product_picker_selection_added
    it('첫 목록을 받는 동안은 [검색]·[초기화]·엔터 검색이 잠긴다 — 늦게 온 첫 목록이 검색 결과를 덮지 않게', () => {
        const buttons = ['product_picker_search_button', 'product_picker_reset_button'].map((id) => byId(root, id));
        const locked = (global: Json) => buttons.map((b) => ev(b.props.disabled ?? 'false', { _global: global }));
        const enter = actionsFor(byId(root, 'product_picker_keyword'), 'keydown')[0];
        const enterRuns = (global: Json) => (enter.if === undefined ? true : ev(enter.if, { _global: global }));
        expect(locked({ productPickerResult: null })).toEqual([true, true]);
        expect(enterRuns({ productPickerResult: null })).toBe(false);
        for (const global of [{ productPickerResult: { data: [] } }, { productPickerResult: null, productPickerError: { forbidden: false } }]) {
            expect(locked(global)).toEqual([false, false]);
            expect(enterRuns(global)).toBe(true);
        }
    });

    // @scenario case=product_picker_modal
    // @effects product_picker_selection_added
    it('분류가 고정되면(분류 상품 순서) 분류 칸이 잠기고 요청은 그 분류로 나간다', () => {
        const select = byId(root, 'product_picker_category_select');
        const ctx = { ...helpers(), _global: { productPicker: { lockedCategoryId: 7, applied: { category_id: '11' } }, productPickerCategoryTree: { data: [{ id: 7, name: { ko: '의류' }, children: [{ id: 11, name: { ko: '상의' } }] }] } } };
        expect(ev(select.props.disabled, ctx)).toBe(true);
        expect(ev(select.props.value, ctx)).toBe('7');
        expect(ev(select.props.options, ctx).map((o: Json) => o.label)).toEqual(['sirsoft-ecommerce.admin.product_picker.filter.category_all', '의류', '의류 › 상의']);
        expect(ev(ds('productPickerProducts').params.category_id, ctx)).toBe(7);
        // 순서 규칙이 하위 분류 상품을 받으므로, 고정된 분류의 하위 분류 상품까지 찾는다
        expect(ev(ds('productPickerProducts').params.include_descendants, ctx)).toBe(1);
        expect(ev(select.props.disabled, { ...ctx, _global: { productPicker: { lockedCategoryId: null } } })).toBe(false);
    });

    // @scenario case=product_picker_modal
    // @effects product_picker_selection_added
    it('체크는 체크 순서대로 쌓이고 쪽을 넘겨도 남는다', () => {
        const s = pickerState({});
        toggleRow(s, row(3));
        toggleRow(s, row(1));
        const page = run(findAll(byId(root, 'product_picker_pagination').actions, () => true).slice(0, 1), s, { $args: [2] });
        expect(page.refetches).toEqual(['productPickerProducts']);
        expect(s.global.productPicker.page).toBe(2);
        s.global.productPickerResult = { data: [row(11), row(12)], pagination: { current_page: 2, last_page: 3, total: 25 } };
        toggleRow(s, row(12));
        expect(s.global.productPicker.selected.map((x: Json) => x.product_id)).toEqual([3, 1, 12]);
        expect(s.global.productPicker.selected[0]).toMatchObject({ product_id: 3, product_code: 'P-3', name: '상품3', sales_status: 'on_sale', is_listable: true });
        toggleRow(s, row(1), false);
        expect(s.global.productPicker.selected.map((x: Json) => x.product_id)).toEqual([3, 12]);
    });

    // @scenario case=product_picker_modal
    // @effects product_picker_selection_added
    it('담긴 상품·자기 자신은 체크 칸이 없고 「담김」·「이 상품」 으로 보인다', () => {
        const ctx = (r: Json) => ({ ...helpers(), row: r, _global: { productPicker: { excludeIds: [5], excludeSelfId: 9, selected: [], remaining: 20 } } });
        expect(ev(rowCheckbox.if, ctx(row(5)))).toBe(false);
        expect(ev(rowCheckbox.if, ctx(row(9)))).toBe(false);
        expect(ev(rowCheckbox.if, ctx(row(6)))).toBe(true);
        const marks = findAll(root, (n) => n.name === 'Span' && typeof n.if === 'string' && (n.text ?? '').includes('product_picker.'));
        const already = marks.find((m) => m.text.includes('already_added'))!;
        const self = marks.find((m) => m.text.includes('self_product'))!;
        expect(ev(already.if, ctx(row(5)))).toBe(true);
        expect(ev(self.if, ctx(row(9)))).toBe(true);
    });

    // @scenario case=product_picker_modal
    // @effects product_picker_selection_added
    it('판매중지·숨김 상품은 고를 수 있고 「사용자에게 안 보임」 이 붙는다', () => {
        const hidden = findAll(root, (n) => (n.text ?? '').includes('product_picker.hidden_from_users'))[0];
        expect(ev(hidden.if, { row: row(1, { sales_status: 'suspended' }) })).toBe(true);
        expect(ev(hidden.if, { row: row(1, { display_status: 'hidden' }) })).toBe(true);
        expect(ev(hidden.if, { row: row(1) })).toBe(false);
        const s = pickerState({});
        toggleRow(s, row(4, { sales_status: 'suspended', sales_status_label: '판매중지' }));
        expect(s.global.productPicker.selected[0]).toMatchObject({ product_id: 4, is_listable: false });
    });

    // @scenario case=product_picker_modal
    // @effects product_picker_selection_added
    it('담을 수 있는 수에 닿으면 남은 체크 칸과 「이 쪽 전체 선택」 이 잠긴다 — 이미 고른 칸은 풀 수 있다', () => {
        const ctx = (r: Json) => ({ ...helpers(), row: r, _global: { productPicker: { excludeIds: [], selected: [{ product_id: 1 }], remaining: 1 }, productPickerResult: { data: [row(1), row(2)] } } });
        expect(ev(rowCheckbox.props.disabled, ctx(row(2)))).toBe(true);
        expect(ev(rowCheckbox.props.disabled, ctx(row(1)))).toBe(false);
        expect(ev(pageAll.props.disabled, ctx(row(1)))).toBe(true);
    });

    // @scenario case=product_picker_modal
    // @effects product_picker_selection_added
    it('「이 쪽 전체 선택」 은 담을 수 있는 수까지만 더하고, 끄면 이 쪽 상품만 뺀다', () => {
        const s = pickerState({ excludeIds: [2], remaining: 2, selected: [{ product_id: 99 }] }, [row(1), row(2), row(3), row(4)]);
        run(actionsFor(pageAll, 'change'), s, { $event: { target: { checked: true } } });
        expect(s.global.productPicker.selected.map((x: Json) => x.product_id)).toEqual([99, 1]);
        run(actionsFor(pageAll, 'change'), s, { $event: { target: { checked: false } } });
        expect(s.global.productPicker.selected.map((x: Json) => x.product_id)).toEqual([99]);
    });

    // @scenario case=product_picker_modal
    // @effects product_picker_selection_added
    it('[선택 추가] 는 고른 요약을 사건에 실어 보내고, 세 화면이 각자 목록 끝에 체크 순서대로 붙인다', () => {
        const add = byId(root, 'product_picker_add_button');
        const summaries = (ids: number[]) => ids.map((id) => ({ product_id: id, product_code: `P-${id}`, name: `상품${id}`, thumbnail_url: null, selling_price: 1, sales_status: 'on_sale', sales_status_label: '판매중', display_status: 'visible', is_listable: true }));

        // ① 관련상품
        const s1 = pickerState({ target: 'related_products', remaining: 18, selected: summaries([7, 5]) });
        const log1 = run(actionsFor(add, 'click'), s1);
        expect(log1.events).toEqual([{ event: EVENT, data: { target: 'related_products', targetKey: null, items: summaries([7, 5]) } }]);
        expect(log1.modals).toEqual([{ op: 'close' }]);
        expect(s1.global.productPicker).toBeNull();
        const form = { local: { form: { related_products: [{ product_id: 1, is_mutual: true }] } }, global: {} };
        run(listenersFor(related as Json, EVENT), form, { _eventData: log1.events[0].data, product: { data: { id: 99 } } });
        expect(form.local.form.related_products.map((r: Json) => r.product_id)).toEqual([1, 7, 5]);

        // ② 기획전 상품 묶음 — targetKey 의 구역에만 붙는다
        const s2 = pickerState({ target: 'exhibition_section', targetKey: 'new-b', remaining: 200, selected: summaries([8, 6]) });
        const log2 = run(actionsFor(add, 'click'), s2);
        const ex = { local: { form: { sections: [{ key: 'new-a', type: 'products', products: [] }, { key: 'new-b', type: 'products', products: summaries([2]) }] } }, global: {} };
        run(listenersFor(sections as Json, EVENT), ex, { _eventData: log2.events[0].data, _computed: { exhibitionSectionCounts: { links: 1 } } });
        expect(ex.local.form.sections[0].products).toEqual([]);
        expect(ex.local.form.sections[1].products.map((p: Json) => p.product_id)).toEqual([2, 8, 6]);

        // ③ 분류 상품 순서 — 작업본(_global) 끝에 붙는다
        const s3 = pickerState({ target: 'category_order', lockedCategoryId: 7, remaining: 99, selected: summaries([4, 3]) });
        const log3 = run(actionsFor(add, 'click'), s3);
        const order = { local: {}, global: { productOrderItems: [{ product_id: 1 }] } };
        run(listenersFor(byId(orderModal, 'product_order_modal_content'), EVENT), order, { _eventData: log3.events[0].data });
        expect(order.global.productOrderItems.map((p: Json) => p.product_id)).toEqual([1, 4, 3]);
    });

    // @scenario case=product_picker_modal
    // @effects product_picker_selection_added
    it('[취소] 는 사건을 보내지 않고 고른 것을 버린다', () => {
        const s = pickerState({ selected: [{ product_id: 1 }] });
        const log = run(actionsFor(byId(root, 'product_picker_cancel_button'), 'click'), s);
        expect(log.events).toEqual([]);
        expect(log.modals).toEqual([{ op: 'close' }]);
        expect(s.global.productPicker).toBeNull();
        expect(ev(byId(root, 'product_picker_add_button').props.disabled, { _global: { productPicker: { selected: [] } } })).toBe(true);
    });

    // @scenario case=product_picker_modal
    // @effects product_picker_selection_added
    it('조회 실패는 표 자리에 문구와 [다시 시도], 조회 권한이 없으면 권한 문구를 보인다', () => {
        const handling = ds('productPickerProducts').errorHandling;
        const forbidden: RunState = { local: {}, global: { productPickerResult: { data: [] } } };
        run(handling['403'], forbidden, { error: { status: 403 } });
        expect(forbidden.global.productPickerError).toEqual({ forbidden: true, message: '' });
        expect(forbidden.global.productPickerResult).toBeNull();
        expect(ev(byId(root, 'product_picker_forbidden').if, { _global: forbidden.global })).toBe(true);
        expect(ev(byId(root, 'product_picker_error').if, { _global: forbidden.global })).toBe(false);

        const failed: RunState = { local: {}, global: {} };
        run(handling.default, failed, { error: { status: 500, message: '서버 오류' } });
        expect(failed.global.productPickerError).toEqual({ forbidden: false, message: '서버 오류' });
        expect(ev(byId(root, 'product_picker_error').if, { _global: failed.global })).toBe(true);
        expect(ev(byId(root, 'product_picker_result_area').if, { _global: failed.global })).toBe(false);
        const retry = run(actionsFor(byId(root, 'product_picker_retry_button'), 'click'), failed);
        expect(retry.refetches).toEqual(['productPickerProducts']);
        expect(failed.global.productPickerError).toBeNull();

        expect((pickerKo as Json).forbidden).toBe('상품을 조회할 권한이 없습니다.');
    });

    // @scenario case=product_picker_modal
    // @effects product_picker_selection_added
    it('창은 PC 960px, 태블릿 좌우 여백 24px, 모바일 전체 폭이고 표는 감싸개 안에서 가로로 민다', () => {
        const modal = findAll(root, (n) => n.name === 'Modal')[0];
        expect(modal.props.width).toBe('960px');
        expect(modal.responsive['768-1023'].props.width).toBe('calc(100vw - 48px)');
        expect(modal.responsive['-767'].props.width).toBe('100vw');
        expect(byId(root, 'product_picker_table_wrap').props.className).toContain('ecommerce:overflow-x-auto');
    });

    // @scenario case=product_picker_modal
    // @effects product_picker_selection_added
    it('표의 줄마다 그려지는 「다른 세일과 기간 겹침」 배지는 줄 번호로 id 가 달라 같은 HTML id 가 겹치지 않는다', () => {
        const each = findAll(root, (n) => n.iteration?.item_var === 'row')[0];
        expect(each.iteration.index_var).toBe('rowIndex');
        const badges = findAll(each, (n) => typeof n.id === 'string' && n.id.startsWith('product_picker_overlap_badge'));
        expect(badges.map((n) => n.id)).toEqual(['product_picker_overlap_badge_{{rowIndex}}']);
    });
});
