/**
 * @file categoryProductOrderModal.test.tsx
 * @description 분류 관리의 「상품 순서」 창
 *
 * 보기 패널 [상품 순서] 는 수정 권한이 있을 때만 보이고, 누르면 `GET …/product-order` 로 받은 목록을 작업본·원본(id 나열)에
 * 담아 창을 연다. 창 안의 [상품 찾기]·↑↓·끌기·빼기·[전체 해제] 는 작업본만 바꾸고, [저장] 은 바뀐 것이 없으면 잠기며
 * `PUT …/product-order` 본문 `product_ids` 를 화면 순서로 보낸다. 422 는 사유를 창 안에 남긴다.
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect } from 'vitest';
import panelView from '../../../layouts/admin/partials/admin_ecommerce_category_index/_panel_view.json';
import orderModal from '../../../layouts/admin/partials/admin_ecommerce_category_index/_modal_product_order.json';
import categoryIndex from '../../../layouts/admin/admin_ecommerce_category_index.json';
import { actionsFor, byId, ev, findAll, helpers, listenersFor, run, type Json, type RunState } from '../utils/layoutActionRunner';

const modal = orderModal as Json;
const item = (id: number, extra: Json = {}): Json => ({ product_id: id, product_code: `P-${id}`, name: `상품${id}`, thumbnail_url: null, sales_status: 'on_sale', sales_status_label: '판매중', display_status: 'visible', is_listable: true, ...extra });
const g = (items: Json[], original: number[], extra: Json = {}): RunState => ({ local: {}, global: { productOrderCategory: { id: 7, name: '의류' }, productOrderItems: items, productOrderOriginal: original, ...extra } });
const template = findAll(modal, (n) => !!n.sortable)[0].itemTemplate as Json;
const rowButton = (key: string): Json => findAll(template, (n) => n.name === 'Button' && String(n.props?.['aria-label'] ?? '').includes(key))[0];
const saveButton = byId(modal, 'product_order_save_button');

describe('분류 상품 순서 창', () => {
    // @scenario case=admin_order_modal
    // @effects category_product_order_modal_edited
    it('[상품 순서] 단추는 수정 권한이 있을 때만 보이고, 열 때 지금 순서를 받아 작업본·원본에 담고 창을 연다', () => {
        const button = byId(panelView, 'product_order_button');
        expect(ev(button.if, { _global: { selectedCategory: { abilities: { can_update: true } } } })).toBe(true);
        expect(ev(button.if, { _global: { selectedCategory: { abilities: { can_update: false } } } })).toBe(false);

        const s: RunState = { local: {}, global: { selectedCategoryId: 7, selectedCategory: { name: { ko: '의류' }, abilities: { can_update: true } } } };
        const log = run(actionsFor(button, 'click'), s, {}, undefined, (req) =>
            req.target.endsWith('/admin/categories/7/product-order') && req.method === 'GET'
                ? { ok: true, response: { data: [{ product_id: 5, product_code: 'P-5', name: '상품5', sales_status: 'on_sale', sales_status_label: '판매중', display_status: 'visible', is_listable: true, sort_order: 0 }, { product_id: 2, product_code: 'P-2', name: '상품2', sales_status: 'suspended', sales_status_label: '판매중지', display_status: 'visible', is_listable: false, sort_order: 1 }] } }
                : undefined,
        );
        expect(log.requests[0]).toMatchObject({ target: '/api/modules/sirsoft-ecommerce/admin/categories/7/product-order', method: 'GET' });
        expect(s.global.productOrderCategory).toEqual({ id: 7, name: '의류' });
        expect(s.global.productOrderItems.map((i: Json) => i.product_id)).toEqual([5, 2]);
        expect(s.global.productOrderItems[1].is_listable).toBe(false);
        expect(s.global.productOrderOriginal).toEqual([5, 2]);
        expect(log.modals).toEqual([{ op: 'open', target: 'category_product_order_modal' }]);
    });

    // @scenario case=admin_order_modal
    // @effects category_product_order_modal_edited
    it('[상품 찾기] 는 분류를 이 분류로 고정하고 담긴 상품을 「담김」, 담을 수 있는 수 = 100 − 지금 수로 넘긴다', () => {
        const s = g([item(1), item(2)], [1, 2]);
        const log = run(actionsFor(byId(modal, 'product_order_find_button'), 'click'), s);
        expect(s.global.productPicker).toMatchObject({ target: 'category_order', lockedCategoryId: 7, excludeIds: [1, 2], remaining: 98, selected: [] });
        expect(log.modals).toEqual([{ op: 'open', target: 'product_picker_modal' }]);
    });

    // @scenario case=admin_order_modal
    // @effects category_product_order_modal_edited
    it('상품 찾기 창이 보낸 사건으로 작업본 끝에 붙인다(중복 제외·100개까지)', () => {
        const listener = listenersFor(byId(modal, 'product_order_modal_content'), 'sirsoft-ecommerce:product-picker-add');
        const s = g([item(1)], [1]);
        run(listener, s, { _eventData: { target: 'category_order', items: [item(3), item(1), item(2)] } });
        expect(s.global.productOrderItems.map((i: Json) => i.product_id)).toEqual([1, 3, 2]);

        const other = g([item(1)], [1]);
        run(listener, other, { _eventData: { target: 'related_products', items: [item(3)] } });
        expect(other.global.productOrderItems.map((i: Json) => i.product_id)).toEqual([1]);

        const full = g(Array.from({ length: 99 }, (_, i) => item(100 + i)), []);
        run(listener, full, { _eventData: { target: 'category_order', items: [item(1), item(2)] } });
        expect(full.global.productOrderItems).toHaveLength(100);
    });

    // @scenario case=admin_order_modal
    // @effects category_product_order_modal_edited
    it('↑↓·빼기·끌기·[전체 해제] 는 작업본만 바꾼다', () => {
        const s = g([item(1), item(2), item(3)], [1, 2, 3]);
        run(actionsFor(rowButton('move_up'), 'click'), s, { ord: { ...item(3), _idx: 2 } });
        expect(s.global.productOrderItems.map((i: Json) => i.product_id)).toEqual([1, 3, 2]);
        run(actionsFor(rowButton('move_down'), 'click'), s, { ord: { ...item(1), _idx: 0 } });
        expect(s.global.productOrderItems.map((i: Json) => i.product_id)).toEqual([3, 1, 2]);
        run(actionsFor(rowButton('product_order.remove'), 'click'), s, { ord: { ...item(1), _idx: 1 } });
        expect(s.global.productOrderItems.map((i: Json) => i.product_id)).toEqual([3, 2]);
        const sortNode = findAll(modal, (n) => !!n.sortable)[0];
        run(actionsFor(sortNode, 'onSortEnd'), s, { $sortedItems: [{ ...item(2), _idx: 1 }, { ...item(3), _idx: 0 }] });
        expect(s.global.productOrderItems.map((i: Json) => i.product_id)).toEqual([2, 3]);
        expect(s.global.productOrderItems[0]).not.toHaveProperty('_idx');
        expect(s.global.productOrderOriginal).toEqual([1, 2, 3]);

        run(actionsFor(byId(modal, 'product_order_clear_button'), 'click'), s);
        expect(s.global.productOrderItems).toEqual([]);
    });

    // @scenario case=admin_order_modal
    // @effects category_product_order_modal_edited
    it('[저장] 은 바뀐 것이 없으면 잠기고, 바뀌면 product_ids 를 화면 순서로 PUT 한 뒤 안내하고 닫는다', () => {
        const ctx = (items: Json[], original: number[]) => ({ ...helpers(), _global: { productOrderItems: items, productOrderOriginal: original } });
        expect(ev(saveButton.props.disabled, ctx([item(1), item(2)], [1, 2]))).toBe(true);
        expect(ev(saveButton.props.disabled, ctx([item(2), item(1)], [1, 2]))).toBe(false);
        expect(ev(saveButton.props.disabled, ctx([], [1, 2]))).toBe(false);

        const s = g([item(2), item(1)], [1, 2]);
        const log = run(actionsFor(saveButton, 'click'), s, {}, undefined, () => ({ ok: true, response: { message: '저장했습니다', data: [] } }));
        expect(log.requests[0]).toMatchObject({ target: '/api/modules/sirsoft-ecommerce/admin/categories/7/product-order', method: 'PUT', body: { product_ids: [2, 1] } });
        expect(log.toasts).toEqual([{ type: 'success', message: '저장했습니다' }]);
        expect(log.modals).toEqual([{ op: 'close' }]);
        expect(s.global.productOrderItems).toBeNull();
    });

    // @scenario case=admin_order_modal
    // @effects category_product_order_modal_edited
    it('422(다른 분류 상품 등)는 첫 사유를 창 안에 남기고 창을 닫지 않는다', () => {
        const s = g([item(9)], []);
        const log = run(actionsFor(saveButton, 'click'), s, {}, undefined, () => ({ ok: false, error: { status: 422, message: '입력 오류', errors: { 'product_ids.0': ['이 분류에 속한 상품만 순서를 정할 수 있습니다.'] } } }));
        expect(s.global.productOrderError).toBe('이 분류에 속한 상품만 순서를 정할 수 있습니다.');
        expect(s.global.productOrderSaving).toBe(false);
        expect(log.modals).toEqual([]);
        expect(ev(byId(modal, 'product_order_error_box').if, { _global: s.global })).toBe(true);
    });

    // @scenario case=admin_order_modal
    // @effects category_product_order_modal_edited
    it('분류 관리 화면에 상품 순서 창과 공용 상품 찾기 창이 등록되어 있다', () => {
        const modals = JSON.stringify((categoryIndex as Json).modals);
        expect(modals).toContain('partials/admin_ecommerce_category_index/_modal_product_order.json');
        expect(modals).toContain('partials/common/_modal_product_picker.json');
    });
});
