/**
 * @file productFormRelatedProducts.test.tsx
 * @description 상품 폼 「기타」 끝의 관련상품 직접 지정
 *
 * 담기(상품 찾기 창이 보낸 사건)는 이미 담긴 상품·자기 자신을 거르고 20개까지만 붙인다. 「서로 연결」 은 그 줄만 바꾸고,
 * ↑↓·끌기·빼기는 순서·목록을 바꾼다. 저장은 폼 전체 PUT 에 `related_products` 가 실린다(서버는 product_id·is_mutual 만 읽는다).
 * 읽기 전용(`isReadOnly`)이면 단추·체크가 모두 잠기고 끌기 손잡이가 사라진다. 등록·복사 진입은 빈 목록으로 시작한다.
 *
 * 식은 굽힌 레이아웃 JSON 의 것을 엔진 평가기로 그대로 계산한다(`layoutActionRunner`). 사건 받기 하나는 실제 렌더러·액션
 * 실행기(`createLayoutTest`)로도 돌려 실행기와 엔진의 결과가 같은지 대조한다.
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect } from 'vitest';
import { createLayoutTest } from '@core/template-engine/__tests__/utils/layoutTestUtils';
import { evaluateSafeExpression } from '@core/template-engine/SafeExpressionEvaluator';
import related from '../../../layouts/admin/partials/admin_ecommerce_product_form/_partial_related_products.json';
import otherInfo from '../../../layouts/admin/partials/admin_ecommerce_product_form/_partial_other_info.json';
import productForm from '../../../layouts/admin/admin_ecommerce_product_form.json';
import { actionsFor, byId, ev, findAll, helpers, listenersFor, run, type Json, type RunState } from '../utils/layoutActionRunner';

const EVENT = 'sirsoft-ecommerce:product-picker-add';
const root = related as Json;

/** 관련상품 한 줄 */
const rel = (id: number, extra: Json = {}): Json => ({
    product_id: id,
    product_code: `P-${id}`,
    name: `상품${id}`,
    thumbnail_url: null,
    sales_status: 'on_sale',
    sales_status_label: '판매중',
    display_status: 'visible',
    is_listable: true,
    is_mutual: false,
    ...extra,
});

/** 상품 찾기 창이 보내는 상품 요약 */
const picked = (id: number): Json => ({ product_id: id, product_code: `P-${id}`, name: `상품${id}`, thumbnail_url: null, sales_status: 'on_sale', sales_status_label: '판매중', display_status: 'visible', is_listable: true });

const state = (list: Json[]): RunState => ({ local: { form: { related_products: list } }, global: {} });

/** 정렬 반복 행의 항목 템플릿 */
const itemTemplate = findAll(root, (n) => !!n.sortable)[0].itemTemplate as Json;
const rowButtons = findAll(itemTemplate, (n) => n.name === 'Button');
const buttonByLabel = (key: string): Json => rowButtons.find((b) => String(b.props?.['aria-label'] ?? '').includes(key))!;

describe('상품 폼 관련상품 직접 지정', () => {
    // @scenario case=admin_related_section
    // @effects related_products_section_edited
    it('「기타」 구획 끝에 들어가고, 등록 기본값은 빈 목록이며 복사 진입은 원본 폼 그대로(관련상품 없음)다', () => {
        const body = byId(otherInfo, 'other_info_body');
        const last = body.children[body.children.length - 1];
        expect(last.partial).toBe('_partial_related_products.json');

        const init = JSON.stringify((productForm as Json).init_actions);
        expect(init).toContain('"related_products":[]');
        // 복사 데이터(getDetailForForm 기반)에는 관련상품 키가 없어 replace 뒤 목록이 비어 시작한다(S5)
        const copy = (productForm as Json).data_sources.find((d: Json) => d.id === 'copy_source');
        expect(copy.initLocal).toEqual({ _merge: 'replace', form: '{{data}}' });
        // 상품 찾기 창이 이 폼에 등록되어 있다
        expect(JSON.stringify((productForm as Json).modals)).toContain('partials/common/_modal_product_picker.json');
    });

    // @scenario case=admin_related_section
    // @effects related_products_section_edited
    it('[상품 찾기] 는 담긴 상품을 「담김」·이 상품을 자기 자신으로 넘기고 담을 수 있는 수 = 20 − 지금 수로 창을 연다', () => {
        const s = state([rel(1), rel(2)]);
        const log = run(actionsFor(byId(root, 'related_products_find_button'), 'click'), s, { product: { data: { id: 9 } } });
        expect(s.global.productPicker).toMatchObject({ target: 'related_products', excludeIds: [1, 2], excludeSelfId: 9, remaining: 18, lockedCategoryId: null, selected: [], page: 1 });
        expect(log.modals).toEqual([{ op: 'open', target: 'product_picker_modal' }]);
    });

    // @scenario case=admin_related_section
    // @effects related_products_section_edited
    it('담기는 이미 담긴 상품·자기 자신을 거르고 끝에 체크 순서대로 붙이며 20개를 넘지 않는다', () => {
        const s = state([rel(1)]);
        run(listenersFor(root, EVENT), s, { product: { data: { id: 9 } }, _eventData: { target: 'related_products', items: [picked(3), picked(1), picked(9), picked(2)] } });
        expect(s.local.form.related_products.map((r: Json) => r.product_id)).toEqual([1, 3, 2]);
        expect(s.local.form.related_products[1].is_mutual).toBe(false);
        expect(s.local.hasChanges).toBe(true);

        const full = state(Array.from({ length: 19 }, (_, i) => rel(100 + i)));
        run(listenersFor(root, EVENT), full, { _eventData: { target: 'related_products', items: [picked(1), picked(2)] } });
        expect(full.local.form.related_products).toHaveLength(20);
        expect(full.local.form.related_products[19].product_id).toBe(1);
    });

    // @scenario case=admin_related_section
    // @effects related_products_section_edited
    it('다른 화면 몫의 사건(target 이 다름)은 받지 않는다', () => {
        const s = state([rel(1)]);
        run(listenersFor(root, EVENT), s, { _eventData: { target: 'category_order', items: [picked(5)] } });
        expect(s.local.form.related_products.map((r: Json) => r.product_id)).toEqual([1]);
    });

    // @scenario case=admin_related_section
    // @effects related_products_section_edited
    it('「서로 연결」 은 그 줄만 바꾸고, ↑↓·빼기·끌기 결과가 목록에 반영된다', () => {
        const s = state([rel(1), rel(2), rel(3)]);
        const checkbox = findAll(itemTemplate, (n) => n.name === 'Input' && n.props?.type === 'checkbox')[0];
        run(actionsFor(checkbox, 'change'), s, { rel: { ...rel(2), _idx: 1 }, $event: { target: { checked: true } } });
        expect(s.local.form.related_products.map((r: Json) => r.is_mutual)).toEqual([false, true, false]);

        run(actionsFor(buttonByLabel('move_up'), 'click'), s, { rel: { ...rel(3), _idx: 2 } });
        expect(s.local.form.related_products.map((r: Json) => r.product_id)).toEqual([1, 3, 2]);
        run(actionsFor(buttonByLabel('move_down'), 'click'), s, { rel: { ...rel(1), _idx: 0 } });
        expect(s.local.form.related_products.map((r: Json) => r.product_id)).toEqual([3, 1, 2]);
        run(actionsFor(buttonByLabel('related_products.remove'), 'click'), s, { rel: { ...rel(1), _idx: 1 } });
        expect(s.local.form.related_products.map((r: Json) => r.product_id)).toEqual([3, 2]);

        const sortNode = findAll(root, (n) => !!n.sortable)[0];
        run(actionsFor(sortNode, 'onSortEnd'), s, { $sortedItems: [{ ...rel(2), _idx: 1 }, { ...rel(3), _idx: 0 }] });
        expect(s.local.form.related_products.map((r: Json) => r.product_id)).toEqual([2, 3]);
        expect(s.local.form.related_products[0]).not.toHaveProperty('_idx');
    });

    // @scenario case=admin_related_section
    // @effects related_products_section_edited
    it('저장 본문에 related_products 가 product_id·is_mutual 을 품은 채 화면 순서로 실린다', () => {
        const save = byId(productForm, 'footer_save_button');
        const apiCall = findAll(save.actions, (n) => n.handler === 'apiCall')[0];
        const form = { name: { ko: '상품' }, related_products: [rel(3, { is_mutual: true }), rel(1)] };
        const body = ev(apiCall.params.body, { ...helpers(), route: { itemCode: 'P-9' }, _local: { form, ui: { contentMediaTempKey: 'k' } } });
        expect(body.related_products.map((r: Json) => [r.product_id, r.is_mutual])).toEqual([[3, true], [1, false]]);
    });

    // @scenario case=admin_related_section
    // @effects related_products_section_edited
    it('읽기 전용이면 [상품 찾기]를 그리지 않고 체크·↑↓·빼기가 잠기며 끌기 손잡이를 그리지 않는다', () => {
        const ctx = { ...helpers(), _computed: { isReadOnly: true }, _local: { form: { related_products: [rel(1), rel(2)] } }, rel: { ...rel(1), _idx: 1 } };
        // 계획: 창을 여는 단추는 수정 권한이 있을 때만 보인다 — 잠금이 아니라 숨김
        expect(ev(byId(root, 'related_products_find_button').if, ctx)).toBe(false);
        expect(ev(byId(root, 'related_products_find_button').if, { ...ctx, _computed: { isReadOnly: false } })).toBe(true);
        for (const b of rowButtons) expect(ev(b.props.disabled, ctx)).toBe(true);
        const checkbox = findAll(itemTemplate, (n) => n.name === 'Input' && n.props?.type === 'checkbox')[0];
        expect(ev(checkbox.props.disabled, ctx)).toBe(true);
        const handle = findAll(itemTemplate, (n) => n.props?.['data-drag-handle'] === true)[0];
        expect(ev(handle.if, ctx)).toBe(false);
        // 20개가 차면 읽기 전용이 아니어도 [상품 찾기] 가 잠긴다
        const fullCtx = { ...ctx, _computed: { isReadOnly: false }, _local: { form: { related_products: Array.from({ length: 20 }, (_, i) => rel(i)) } } };
        expect(ev(byId(root, 'related_products_find_button').props.disabled, fullCtx)).toBe(true);
    });

    // @scenario case=admin_related_section
    // @effects related_products_section_edited
    it('실제 렌더러·액션 실행기로 돌린 사건 받기 결과가 실행기 결과와 같다', async () => {
        const listener = listenersFor(root, EVENT)[0];
        const eventData = { target: 'related_products', items: [picked(4), picked(1)] };
        const utils = createLayoutTest({ version: '1.0.0', layout_name: 'test/related-products', components: [{ id: 'r', type: 'basic', name: 'Div' }] } as any, {
            initialState: { _local: { form: { related_products: [rel(1)] } }, _global: {} },
            initialData: { _eventData: eventData, product: { data: { id: 9 } } },
        });
        await utils.render();
        await utils.triggerAction({ ...listener, event: undefined } as any);
        const engine = utils.getState()._local.form.related_products.map((r: Json) => r.product_id);
        utils.cleanup();

        const s = state([rel(1)]);
        run([listener], s, { _eventData: eventData, product: { data: { id: 9 } } });
        expect(engine).toEqual(s.local.form.related_products.map((r: Json) => r.product_id));
        expect(engine).toEqual([1, 4]);
        // 식이 엔진 평가기로 파싱된다(지원하지 않는 문법이 섞이면 이 자리에서 깨진다)
        expect(() => evaluateSafeExpression('1', {})).not.toThrow();
    });
});
