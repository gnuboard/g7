/**
 * @file adminExhibitionSections.test.tsx
 * @description 기획전 폼 구역 카드
 *
 * - [구역 추가] 4종이 지금 위치의 끝에 펼친 채 붙고, 한도(구역 40·상품 묶음 30·본문 15·이미지 15·쿠폰 3)에 닿은 종류는 잠긴다
 * - 구역 순서(끌기·↑↓)는 보이는 위치 안에서만 바뀌고 다른 위치의 구역은 그대로다. 삭제
 * - 접힌 카드는 안쪽 입력을 그리지 않고 요약 한 줄만 보인다(기존 구역은 기본 접힘, 새 구역은 기본 펼침)
 * - 종류별 입력: 본문(편집기 값) · 이미지(업로드 두 자리·링크·새 창) · 상품 묶음(제목·개수·담기·빼기·순서) · 쿠폰(담기·빼기·순서)
 * - 「탭 사용」 켬·탭 추가·이름·순서·삭제(확인 창 사건) · 위치 전환 시 값 보존 · 구역의 「위치」 변경 · 「탭 사용」 끔(공통으로 합치는 순서)
 * - 가독성: 카드 간격·탭 줄 테두리는 정렬 노드 바깥 상자, 진한 테두리·머리 줄 바탕·펼친 카드 강조 띠, 종류별 뱃지 색,
 *   순서 = 화살표 묶음 / 접기 = 요약 앞 꺾쇠 하나(회전·aria-expanded), 위험 색 삭제, 「구역 보기」 이름·안내·칩 수 뱃지, 탭 줄 「탭 N」
 * - 저장 본문 `tabs`·`sections` 의 모양과 순서(기존 구역은 key = id)
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect } from 'vitest';
import sections from '../../../layouts/admin/partials/admin_ecommerce_exhibition_form/_partial_sections.json';
import contentSection from '../../../layouts/admin/partials/admin_ecommerce_exhibition_form/_section_content.json';
import imageSection from '../../../layouts/admin/partials/admin_ecommerce_exhibition_form/_section_image.json';
import productsSection from '../../../layouts/admin/partials/admin_ecommerce_exhibition_form/_section_products.json';
import couponsSection from '../../../layouts/admin/partials/admin_ecommerce_exhibition_form/_section_coupons.json';
import tabDeleteModal from '../../../layouts/admin/partials/admin_ecommerce_exhibition_form/_modal_tab_delete_confirm.json';
import tabsOffModal from '../../../layouts/admin/partials/admin_ecommerce_exhibition_form/_modal_tabs_off_confirm.json';
import formLayout from '../../../layouts/admin/admin_ecommerce_exhibition_form.json';
import { actionsFor, byId, ev, findAll, helpers, listenersFor, run, type Json, type RunState } from '../utils/layoutActionRunner';

const root = sections as Json;
const layout = formLayout as Json;
const sec = (key: string, type: string, tab: string | null = null, extra: Json = {}): Json => ({ key, tab_key: tab, type, title: {}, initial_count: 10, link_url: '', link_new_window: false, products: [], coupons: [], images: {}, ...extra });
const keys = (s: RunState) => s.local.form.sections.map((x: Json) => x.key);

/** 폼 레이아웃의 계산값을 지금 폼으로 계산한다(한도 판정이 읽는다) */
const computed = (s: RunState): Json => ({
    isReadOnly: false,
    exhibitionSectionCounts: ev(layout.computed.exhibitionSectionCounts, { ...helpers(), _local: s.local }),
});
const ctxOf = (s: RunState, extra: Json = {}) => ({ ...helpers(), _local: s.local, _global: s.global, _computed: computed(s), route: {}, ...extra });
const runIn = (s: RunState, actions: Json[], extra: Json = {}) => run(actions, s, { _computed: computed(s), ...extra });

/** 구역 목록 정렬 반복 노드와 카드 템플릿 */
const sectionList = byId(root, 'exhibition_sections_list');
const card = sectionList.itemTemplate as Json;
const cardButtons = findAll(card, (n) => n.name === 'Button' && typeof n.props?.['aria-label'] === 'string');
const cardButton = (key: string) => cardButtons.find((b) => b.props['aria-label'].includes(`sections.${key}'`))!;
const toggleButton = findAll(card, (n) => n.name === 'Button' && n.props?.['aria-expanded'] !== undefined)[0];
const cardBody = findAll(card, (n) => typeof n.if === 'string' && n.if.includes('closedKeys') && n.name === 'Div')[0];
const visible = (s: RunState): Json[] => ev(sectionList.sortable.source, ctxOf(s));

const state = (list: Json[], extraForm: Json = {}, ui: Json = {}): RunState => ({
    local: { form: { use_tabs: false, tabs: [], sections: list, section_contents: {}, ...extraForm }, ui: { activePosition: 'common', openKeys: [], closedKeys: [], productChecks: {}, couponSearchResults: [], ...ui } },
    global: {},
});

describe('구역 추가와 한도', () => {
    const menuButton = findAll(byId(root, 'exhibition_add_section_menu'), (n) => n.name === 'Button')[0];
    const types = ev(menuButton.iteration.source, {}) as Json[];

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('4종 각각이 지금 위치의 끝에 새 열쇠(new-…)로 붙고 메뉴가 닫힌다', () => {
        for (const typ of types) {
            const s = state([sec('11', 'content'), sec('12', 'products')], {}, { addMenuOpen: true });
            runIn(s, actionsFor(menuButton, 'click'), { typ });
            const added = s.local.form.sections[2];
            expect(added).toMatchObject({ type: typ.type, tab_key: null, initial_count: 10, products: [], coupons: [] });
            expect(added.key).toMatch(/^new-/);
            expect(s.local.ui.addMenuOpen).toBe(false);
        }
        expect(types.map((t) => [t.type, t.limit])).toEqual([['content', 15], ['image', 15], ['products', 30], ['coupons', 3]]);
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('탭을 쓰고 탭 위치를 보고 있으면 새 구역은 그 탭에 붙는다', () => {
        const s = state([sec('11', 'content')], { use_tabs: true, tabs: [{ key: '21', name: { ko: '남성' } }] }, { activePosition: '21' });
        runIn(s, actionsFor(menuButton, 'click'), { typ: types[2] });
        expect(s.local.form.sections[1].tab_key).toBe('21');
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('한도에 닿은 종류와 구역 40개에서는 잠긴다', () => {
        const coupons3 = state([sec('a', 'coupons'), sec('b', 'coupons'), sec('c', 'coupons')]);
        const locked = (s: RunState, typ: Json) => ev(menuButton.props.disabled, ctxOf(s, { typ }));
        expect(locked(coupons3, types[3])).toBe(true);
        expect(locked(coupons3, types[0])).toBe(false);
        const forty = state(Array.from({ length: 40 }, (_, i) => sec(`k${i}`, i % 2 ? 'image' : 'products')));
        expect(locked(forty, types[0])).toBe(true);
        expect(ev(byId(root, 'exhibition_add_section_button').props.disabled, ctxOf(forty))).toBe(true);
    });
});

describe('구역 순서와 삭제', () => {
    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('↑↓ 는 같은 위치 안에서만 자리를 바꾼다 — 다른 위치의 구역 자리는 그대로', () => {
        const s = state([sec('a', 'content', null), sec('b', 'image', '21'), sec('c', 'products', null), sec('d', 'coupons', '21')], { use_tabs: true, tabs: [{ key: '21', name: {} }] }, { activePosition: 'common' });
        const rows = visible(s);
        expect(rows.map((r) => [r.key, r._fi, r._prev, r._next])).toEqual([['a', 0, -1, 2], ['c', 2, 0, -1]]);
        runIn(s, actionsFor(cardButton('move_up'), 'click'), { sec: rows[1] });
        expect(keys(s)).toEqual(['c', 'b', 'a', 'd']);
        const again = visible(s);
        runIn(s, actionsFor(cardButton('move_down'), 'click'), { sec: again[0] });
        expect(keys(s)).toEqual(['a', 'b', 'c', 'd']);
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('끌어 놓은 순서는 보이는 위치의 자리에만 채워지고 화면용 칸은 떨어진다', () => {
        const s = state([sec('a', 'content', null), sec('b', 'image', '21'), sec('c', 'products', null), sec('d', 'coupons', '21')], { use_tabs: true, tabs: [{ key: '21', name: {} }] }, { activePosition: '21' });
        const rows = visible(s);
        expect(rows.map((r) => r.key)).toEqual(['b', 'd']);
        runIn(s, actionsFor(sectionList, 'onSortEnd'), { $sortedItems: [rows[1], rows[0]] });
        expect(keys(s)).toEqual(['a', 'd', 'c', 'b']);
        expect(s.local.form.sections[1]).not.toHaveProperty('_fi');
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('[삭제] 는 그 구역만 뺀다', () => {
        const s = state([sec('a', 'content'), sec('b', 'image')]);
        runIn(s, actionsFor(cardButton('remove'), 'click'), { sec: visible(s)[0] });
        expect(keys(s)).toEqual(['b']);
    });
});

describe('접기·펼치기와 요약', () => {
    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('기존 구역은 기본 접힘, 새 구역은 기본 펼침이고, 접힌 카드는 안쪽(입력)을 그리지 않는다', () => {
        const s = state([sec('11', 'content'), sec('new-x', 'products')]);
        const [existing, fresh] = visible(s);
        expect(ev(cardBody.if, ctxOf(s, { sec: existing }))).toBe(false);
        expect(ev(cardBody.if, ctxOf(s, { sec: fresh }))).toBe(true);
        expect(ev(toggleButton.props['aria-expanded'], ctxOf(s, { sec: existing }))).toBe(false);
        // 접힌 카드의 안쪽 입력은 모두 이 펼침 조건 아래에 있다
        const inputsOutside = findAll(card, (n) => ['Input', 'Select', 'MultilingualInput', 'SearchableDropdown', 'HtmlEditor'].includes(n.name)).filter((n) => !findAll(cardBody, (m) => m === n).length);
        expect(inputsOutside).toEqual([]);

        runIn(s, actionsFor(toggleButton, 'click'), { sec: existing });
        expect(ev(cardBody.if, ctxOf(s, { sec: existing }))).toBe(true);
        runIn(s, actionsFor(toggleButton, 'click'), { sec: existing });
        expect(ev(cardBody.if, ctxOf(s, { sec: existing }))).toBe(false);
        runIn(s, actionsFor(toggleButton, 'click'), { sec: fresh });
        expect(ev(cardBody.if, ctxOf(s, { sec: fresh }))).toBe(false);
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('요약 한 줄 — 본문은 태그·스타일을 뺀 글, 이미지는 PC·모바일·링크, 묶음은 제목·상품 수·처음 개수, 쿠폰은 쿠폰 수', () => {
        const summary = findAll(toggleButton, (n) => n.name === 'Span')[0];
        const s = state([], {}, {});
        s.local.form.section_contents = { c1: { ko: '<style>.hero{color:red}</style><div class="hero"><b>겨울</b> 코트</div>' } };
        const at = (x: Json) => ev(summary.text, ctxOf(s, { sec: x }));
        expect(at(sec('c1', 'content'))).toBe('겨울  코트');
        expect(at(sec('c2', 'content'))).toBe('sirsoft-ecommerce.admin.exhibition.sections.summary.content_empty');
        expect(at(sec('i1', 'image', null, { images: { section_pc: { id: 1 } }, link_url: '/shop' }))).toBe('sirsoft-ecommerce.admin.exhibition.sections.summary.image_pc · sirsoft-ecommerce.admin.exhibition.sections.summary.has_link');
        expect(at(sec('p1', 'products', null, { title: { ko: 'BEST' }, products: [{ product_id: 1 }, { product_id: 2 }], initial_count: 0 }))).toBe('BEST · sirsoft-ecommerce.admin.exhibition.sections.summary.products_count|{"count":2} · sirsoft-ecommerce.admin.exhibition.sections.summary.initial_all');
        expect(at(sec('q1', 'coupons', null, { coupons: [{ coupon_id: 1 }] }))).toBe('sirsoft-ecommerce.admin.exhibition.sections.summary.coupons_count|{"count":1}');
    });
});

describe('종류별 입력', () => {
    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('본문 — 편집기 값은 그 구역 열쇠의 칸만 갈아 끼운다(플러그인 편집기도 같은 경로에 쓴다)', () => {
        const editorPoint = findAll(contentSection, (n) => n.type === 'extension_point' && n.name === 'html_editor')[0];
        expect(ev(editorPoint.props.writePath, { sec: { key: 'new-ab' } })).toBe('form.section_contents.new-ab');
        const editor = findAll(contentSection, (n) => n.name === 'HtmlEditor')[0];
        const s = state([sec('11', 'content'), sec('new-ab', 'content')]);
        s.local.form.section_contents = { 11: { ko: '기존' } };
        runIn(s, actionsFor(editor, 'onChange'), { sec: { key: 'new-ab' }, $event: { target: { value: { ko: '<p>새 글</p>' } } } });
        expect(s.local.form.section_contents).toEqual({ 11: { ko: '기존' }, 'new-ab': { ko: '<p>새 글</p>' } });
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('이미지 — PC·모바일 업로드는 이 구역 열쇠로 올라가 자리별로 담기고, 지우면 비며, 링크·새 창이 담긴다', () => {
        const uploaders = findAll(imageSection, (n) => n.name === 'FileUploader');
        expect(uploaders.map((u) => u.props.collection)).toEqual(['section_pc', 'section_mobile']);
        const upload = uploaders[0].props.apiEndpoints.upload;
        expect(ev(upload, { sec: { key: 'new-ab' }, route: {}, _local: { ui: { imageTempKey: 'tk' } } })).toBe('/api/modules/sirsoft-ecommerce/admin/exhibitions/images?collection=section_pc&section_key=new-ab&temp_key=tk');
        expect(ev(upload, { sec: { key: '13' }, route: { id: '501' }, _local: { ui: {} } })).toBe('/api/modules/sirsoft-ecommerce/admin/exhibitions/images?collection=section_pc&section_key=13&exhibition_id=501');

        const s = state([sec('13', 'image'), sec('14', 'image')]);
        runIn(s, actionsFor(uploaders[1], 'onUploadComplete'), { sec: { key: '13' }, $args: [[{ id: 1 }, { id: 2 }]] });
        expect(s.local.form.sections[0].images).toEqual({ section_mobile: { id: 2 } });
        expect(s.local.form.sections[1].images).toEqual({});
        runIn(s, actionsFor(uploaders[1], 'onRemove'), { sec: { key: '13' }, $args: [2] });
        expect(s.local.form.sections[0].images).toEqual({ section_mobile: null });

        const [link] = findAll(imageSection, (n) => n.name === 'Input' && n.props?.type === 'text');
        const [newWindow] = findAll(imageSection, (n) => n.name === 'Input' && n.props?.type === 'checkbox');
        runIn(s, actionsFor(link, 'change'), { sec: { key: '13' }, $event: { target: { value: '/shop/products/P-1' } } });
        runIn(s, actionsFor(newWindow, 'change'), { sec: { key: '13' }, $event: { target: { checked: true } } });
        expect(s.local.form.sections[0]).toMatchObject({ link_url: '/shop/products/P-1', link_new_window: true });
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('상품 묶음 — 제목·처음 개수, [상품 찾기] 는 이 구역만 「담김」, 담을 수 있는 수 = min(200 − 구역 수, 1,000 − 전체)', () => {
        const [title] = findAll(productsSection, (n) => n.name === 'MultilingualInput');
        const [count] = findAll(productsSection, (n) => n.name === 'Input' && n.props?.type === 'number');
        const s = state([sec('p1', 'products', null, { products: [{ product_id: 1 }, { product_id: 2 }] }), sec('p2', 'products', null, { products: [{ product_id: 3 }] })]);
        runIn(s, actionsFor(title, 'change'), { sec: { key: 'p1' }, $event: { target: { value: { ko: 'BEST' } } } });
        runIn(s, actionsFor(count, 'change'), { sec: { key: 'p1' }, $event: { target: { value: '500' } } });
        expect(s.local.form.sections[0]).toMatchObject({ title: { ko: 'BEST' }, initial_count: 200 });

        const find = findAll(productsSection, (n) => n.name === 'Button' && JSON.stringify(n.actions ?? []).includes('product_picker_modal'))[0];
        const log = runIn(s, actionsFor(find, 'click'), { sec: s.local.form.sections[0] });
        expect(s.global.productPicker).toMatchObject({ target: 'exhibition_section', targetKey: 'p1', excludeIds: [1, 2], remaining: 198 });
        expect(log.modals).toEqual([{ op: 'open', target: 'product_picker_modal' }]);
        // 계획: 창을 여는 단추는 수정 권한이 있을 때만 보인다 — 읽기 전용이면 그리지 않는다
        expect(ev(find.if, { ...helpers(), _computed: { isReadOnly: true } })).toBe(false);
        expect(ev(find.if, { ...helpers(), _computed: { isReadOnly: false } })).toBe(true);
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('상품 묶음 — 줄 체크 뒤 [선택 빼기]·↑↓·[빼기]·끌기가 이 구역에서만 일어난다', () => {
        const prods = [{ product_id: 1 }, { product_id: 2 }, { product_id: 3 }];
        const s = state([sec('p1', 'products', null, { products: prods }), sec('p2', 'products', null, { products: [{ product_id: 1 }] })]);
        const template = findAll(productsSection, (n) => !!n.sortable)[0].itemTemplate as Json;
        const [check] = findAll(template, (n) => n.name === 'Input' && n.props?.type === 'checkbox');
        runIn(s, actionsFor(check, 'change'), { sec: { key: 'p1' }, prd: { product_id: 1, _pi: 0 }, $event: { target: { checked: true } } });
        expect(s.local.ui.productChecks).toEqual({ p1: [1] });
        const removeSelected = findAll(productsSection, (n) => n.name === 'Button' && String(n.text ?? '').includes('remove_selected'))[0];
        runIn(s, actionsFor(removeSelected, 'click'), { sec: { key: 'p1' } });
        expect(s.local.form.sections[0].products.map((p: Json) => p.product_id)).toEqual([2, 3]);
        expect(s.local.form.sections[1].products.map((p: Json) => p.product_id)).toEqual([1]);
        expect(s.local.ui.productChecks).toEqual({ p1: [] });

        const btn = (k: string) => findAll(template, (n) => n.name === 'Button' && String(n.props?.['aria-label'] ?? '').includes(`products.${k}'`))[0];
        runIn(s, actionsFor(btn('move_up'), 'click'), { sec: { key: 'p1' }, prd: { product_id: 3, _pi: 1 } });
        expect(s.local.form.sections[0].products.map((p: Json) => p.product_id)).toEqual([3, 2]);
        runIn(s, actionsFor(btn('remove'), 'click'), { sec: { key: 'p1' }, prd: { product_id: 3, _pi: 0 } });
        expect(s.local.form.sections[0].products.map((p: Json) => p.product_id)).toEqual([2]);

        const sortNode = findAll(productsSection, (n) => !!n.sortable)[0];
        s.local.form.sections[0].products = [{ product_id: 7 }, { product_id: 8 }];
        runIn(s, actionsFor(sortNode, 'onSortEnd'), { sec: { key: 'p1' }, $sortedItems: [{ product_id: 8, _pi: 1 }, { product_id: 7, _pi: 0 }] });
        expect(s.local.form.sections[0].products).toEqual([{ product_id: 8 }, { product_id: 7 }]);
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('상품 묶음 — 상품 찾기 창의 사건은 targetKey 구역 끝에 붙고 그 구역의 중복은 거른다(같은 상품을 다른 묶음에는 담을 수 있다)', () => {
        const s = state([sec('p1', 'products', null, { products: [{ product_id: 1 }] }), sec('p2', 'products', null, { products: [{ product_id: 2 }] })]);
        runIn(s, listenersFor(root, 'sirsoft-ecommerce:product-picker-add'), { _eventData: { target: 'exhibition_section', targetKey: 'p2', items: [{ product_id: 1 }, { product_id: 2 }, { product_id: 3 }] } });
        expect(s.local.form.sections[1].products.map((p: Json) => p.product_id)).toEqual([2, 1, 3]);
        expect(s.local.form.sections[0].products.map((p: Json) => p.product_id)).toEqual([1]);
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('쿠폰 — 고른 쿠폰은 담긴 순서를 지키고 새 것은 끝에 붙으며 10개까지, ↑↓·[빼기]·끌기', () => {
        const dropdown = findAll(couponsSection, (n) => n.name === 'SearchableDropdown')[0];
        const s = state([sec('q1', 'coupons', null, { coupons: [{ coupon_id: 5, name: 'A' }, { coupon_id: 6, name: 'B' }] })], {}, { couponSearchResults: [{ value: 7, label: 'C', description: '10%' }, { value: 8, label: 'D', description: '' }] });
        runIn(s, actionsFor(dropdown, 'onChange'), { sec: { key: 'q1' }, $args: [[6, 5, 8, 7]] });
        expect(s.local.form.sections[0].coupons.map((c: Json) => c.coupon_id)).toEqual([5, 6, 8, 7]);
        expect(s.local.form.sections[0].coupons[3]).toMatchObject({ coupon_id: 7, name: 'C', benefit_formatted: '10%' });
        runIn(s, actionsFor(dropdown, 'onChange'), { sec: { key: 'q1' }, $args: [[5, 8]] });
        expect(s.local.form.sections[0].coupons.map((c: Json) => c.coupon_id)).toEqual([5, 8]);

        const many = state([sec('q1', 'coupons')], {}, { couponSearchResults: Array.from({ length: 12 }, (_, i) => ({ value: i + 1, label: `C${i}` })) });
        runIn(many, actionsFor(dropdown, 'onChange'), { sec: { key: 'q1' }, $args: [Array.from({ length: 12 }, (_, i) => i + 1)] });
        expect(many.local.form.sections[0].coupons).toHaveLength(10);

        const search = findAll(dropdown.actions, (n) => n.handler === 'apiCall')[0];
        const log = runIn(s, [search], { $args: ['윈터'] }, );
        expect(log.requests[0]).toMatchObject({ target: '/api/modules/sirsoft-ecommerce/admin/promotion-coupons', query: { issue_method: 'download', issue_condition: 'manual', search_field: 'name', search_keyword: '윈터', per_page: 20 } });

        const template = findAll(couponsSection, (n) => !!n.sortable)[0].itemTemplate as Json;
        const btn = (k: string) => findAll(template, (n) => n.name === 'Button' && String(n.props?.['aria-label'] ?? '').includes(`coupons.${k}'`))[0];
        runIn(s, actionsFor(btn('move_down'), 'click'), { sec: { key: 'q1' }, cpn: { coupon_id: 5, _ci: 0 } });
        expect(s.local.form.sections[0].coupons.map((c: Json) => c.coupon_id)).toEqual([8, 5]);
        runIn(s, actionsFor(btn('remove'), 'click'), { sec: { key: 'q1' }, cpn: { coupon_id: 8, _ci: 0 } });
        expect(s.local.form.sections[0].coupons.map((c: Json) => c.coupon_id)).toEqual([5]);
    });
});

describe('탭', () => {
    const tabsList = byId(root, 'exhibition_tabs_list');
    const tabTemplate = tabsList.itemTemplate as Json;
    const tabButton = (k: string) => findAll(tabTemplate, (n) => n.name === 'Button' && String(n.props?.['aria-label'] ?? '').includes(`tabs.${k}'`))[0];
    const toggle = byId(root, 'exhibition_use_tabs_toggle');

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('「탭 사용」 켬 → 탭 추가 → 이름 → 순서 바꾸기', () => {
        const s = state([sec('a', 'content')]);
        runIn(s, actionsFor(toggle, 'change'), { $event: { target: { checked: true } } });
        expect(s.local.form.use_tabs).toBe(true);
        runIn(s, actionsFor(byId(root, 'exhibition_add_tab_button'), 'click'));
        runIn(s, actionsFor(byId(root, 'exhibition_add_tab_button'), 'click'));
        expect(s.local.form.tabs).toHaveLength(2);
        const [first, second] = s.local.form.tabs;
        expect(first.key).toMatch(/^new-/);
        const [name] = findAll(tabTemplate, (n) => n.name === 'MultilingualInput');
        runIn(s, actionsFor(name, 'change'), { tab: { ...second, _ti: 1 }, $event: { target: { value: { ko: '여성' } } } });
        runIn(s, actionsFor(tabButton('move_up'), 'click'), { tab: { ...second, _ti: 1 } });
        expect(s.local.form.tabs.map((t: Json) => t.key)).toEqual([second.key, first.key]);
        expect(s.local.form.tabs[0].name).toEqual({ ko: '여성' });
        // 탭 20개면 [탭 추가] 가 잠긴다
        const twenty = state([], { use_tabs: true, tabs: Array.from({ length: 20 }, (_, i) => ({ key: `t${i}`, name: {} })) });
        expect(ev(byId(root, 'exhibition_add_tab_button').props.disabled, ctxOf(twenty))).toBe(true);
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('위치를 오가도 다른 위치의 구역 값은 그대로이고, 구역의 「위치」 를 바꾸면 그 위치의 끝으로 간다', () => {
        const s = state([sec('a', 'content', null), sec('b', 'products', '21', { title: { ko: 'BEST' } }), sec('c', 'image', '22')], { use_tabs: true, tabs: [{ key: '21', name: { ko: '남성' } }, { key: '22', name: { ko: '여성' } }] });
        const posButton = findAll(byId(root, 'exhibition_position_selector'), (n) => n.name === 'Button')[0];
        const options = ev(posButton.iteration.source, ctxOf(s)) as Json[];
        expect(options.map((o) => o.key)).toEqual(['common', '21', '22']);
        // 칩은 이름과 구역 수를 떼어 그린다(「탭 10」 처럼 붙어 읽히지 않게) — 수는 「구역 N개」 뱃지
        const chipName = findAll(posButton, (n) => String(n.id ?? '').startsWith('exhibition_position_chip_name_'))[0];
        const chipCount = findAll(posButton, (n) => String(n.id ?? '').startsWith('exhibition_position_chip_count_'))[0];
        expect(ev(chipName.text, ctxOf(s, { posOpt: options[1] }))).toBe('남성');
        expect(ev(chipCount.text, ctxOf(s, { posOpt: options[1] }))).toBe('sirsoft-ecommerce.admin.exhibition.sections.position_count|{"count":1}');
        runIn(s, actionsFor(posButton, 'click'), { posOpt: options[1] });
        expect(visible(s).map((x) => x.key)).toEqual(['b']);
        runIn(s, actionsFor(posButton, 'click'), { posOpt: options[0] });
        expect(visible(s).map((x) => x.key)).toEqual(['a']);
        expect(s.local.form.sections[1].title).toEqual({ ko: 'BEST' });

        const position = findAll(card, (n) => n.name === 'Select')[0];
        runIn(s, actionsFor(position, 'change'), { sec: visible(s)[0], $event: { target: { value: '22' } } });
        expect(s.local.form.sections.map((x: Json) => [x.key, x.tab_key])).toEqual([['b', '21'], ['c', '22'], ['a', '22']]);
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('탭 삭제는 확인 창을 거치고, 확인하면 그 탭과 탭에 놓인 구역이 함께 지워지며 그 탭을 보고 있었으면 공통으로 돌아간다', () => {
        const s = state([sec('a', 'content', null), sec('b', 'products', '21'), sec('c', 'image', '22')], { use_tabs: true, tabs: [{ key: '21', name: { ko: '남성' } }, { key: '22', name: { ko: '여성' } }] }, { activePosition: '21' });
        const log = runIn(s, actionsFor(tabButton('remove'), 'click'), { tab: { ...s.local.form.tabs[0], _ti: 0 } });
        expect(s.global.exhibitionTabDeleteTarget).toEqual({ key: '21', name: '남성', sectionCount: 1 });
        expect(log.modals).toEqual([{ op: 'open', target: 'exhibition_tab_delete_confirm_modal' }]);
        expect(s.local.form.tabs).toHaveLength(2);

        const confirm = run(actionsFor(byId(tabDeleteModal, 'exhibition_tab_delete_confirm_button'), 'click'), s);
        expect(confirm.events).toEqual([{ event: 'sirsoft-ecommerce:exhibition-tab-delete', data: { key: '21' } }]);
        runIn(s, listenersFor(root, 'sirsoft-ecommerce:exhibition-tab-delete'), { _eventData: confirm.events[0].data });
        expect(s.local.form.tabs.map((t: Json) => t.key)).toEqual(['22']);
        expect(keys(s)).toEqual(['a', 'c']);
        expect(s.local.ui.activePosition).toBe('common');
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('「탭 사용」 끄기 — 탭이 있으면 확인 창을 열고(취소하면 그대로), 확인하면 공통 → 탭 순서대로 합친다', () => {
        const s = state([sec('t2a', 'image', '22'), sec('c1', 'content', null), sec('t1a', 'products', '21'), sec('c2', 'coupons', null), sec('t1b', 'image', '21')], { use_tabs: true, tabs: [{ key: '21', name: {} }, { key: '22', name: {} }] }, { activePosition: '22' });
        const log = runIn(s, actionsFor(toggle, 'change'), { $event: { target: { checked: false } } });
        expect(log.modals).toEqual([{ op: 'open', target: 'exhibition_tabs_off_confirm_modal' }]);
        expect(s.local.form.use_tabs).toBe(true);

        const confirm = run(actionsFor(byId(tabsOffModal, 'exhibition_tabs_off_confirm_button'), 'click'), s);
        expect(confirm.events[0].event).toBe('sirsoft-ecommerce:exhibition-tabs-off');
        runIn(s, listenersFor(root, 'sirsoft-ecommerce:exhibition-tabs-off'), { _eventData: confirm.events[0].data });
        expect(keys(s)).toEqual(['c1', 'c2', 't1a', 't1b', 't2a']);
        expect(s.local.form.sections.every((x: Json) => x.tab_key === null)).toBe(true);
        expect(s.local.form).toMatchObject({ use_tabs: false, tabs: [] });
        expect(s.local.ui.activePosition).toBe('common');

        // 탭이 없으면 확인 없이 끈다
        const none = state([sec('a', 'content')], { use_tabs: true, tabs: [] });
        const noModal = runIn(none, actionsFor(toggle, 'change'), { $event: { target: { checked: false } } });
        expect(noModal.modals).toEqual([]);
        expect(none.local.form.use_tabs).toBe(false);
    });
});

describe('카드·탭·칩 가독성', () => {
    const iconNames = (node: Json): string[] => findAll(node, (n) => n.name === 'Icon').map((n) => n.props?.name);
    const OPEN_STATE = (keys: string[]) => state([sec('11', 'content'), sec('12', 'image'), sec('13', 'products'), sec('14', 'coupons')], {}, { openKeys: keys });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('카드 사이 간격·탭 줄 테두리는 정렬 노드를 감싼 바깥 상자가 맡는다(정렬 노드는 자기 상자를 그리지 않는다)', () => {
        const box = byId(root, 'exhibition_sections_list_box');
        expect(box.props.className).toMatch(/ecommerce:gap-(3|4)/);
        expect(findAll(box, (n) => n.id === 'exhibition_sections_list')).toHaveLength(1);
        expect(sectionList.props?.className).toBeUndefined();
        const tabsBox = byId(root, 'exhibition_tabs_list_box');
        expect(tabsBox.props.className).toContain('ecommerce:divide-y');
        expect(findAll(tabsBox, (n) => n.id === 'exhibition_tabs_list')).toHaveLength(1);
        // 상품·쿠폰 줄 목록도 같은 구조
        for (const [partial, id] of [[productsSection, 'exhibition_section_products_list'], [couponsSection, 'exhibition_section_coupons_list']] as const) {
            const node = byId(partial, id);
            expect(node.sortable).toBeTruthy();
            expect(node.props?.className).toBeUndefined();
        }
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('카드는 진한 테두리·옅은 바탕의 머리 줄이고, 펼친 카드는 왼쪽 강조 띠가 붙는다(다크 모드 짝 포함)', () => {
        const s = OPEN_STATE(['11']);
        const [opened, closed] = visible(s);
        const cls = (x: Json) => ev(card.props.className, ctxOf(s, { sec: x })) as string;
        expect(cls(opened)).toContain('ecommerce:border-l-blue-500');
        expect(cls(opened)).toContain('ecommerce:dark:border-l-blue-400');
        expect(cls(closed)).not.toContain('border-l-blue');
        for (const c of [cls(opened), cls(closed)]) {
            expect(c).toContain('ecommerce:border-gray-300');
            expect(c).toContain('ecommerce:dark:border-gray-600');
        }
        const header = findAll(card, (n) => String(n.id ?? '').startsWith('exhibition_section_card_header_'))[0];
        expect(ev(header.props.className, ctxOf(s, { sec: closed }))).toContain('ecommerce:bg-gray-50');
        expect(ev(header.props.className, ctxOf(s, { sec: closed }))).toContain('ecommerce:dark:bg-gray-700/50');
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('종류 뱃지는 종류마다 색이 다르다', () => {
        const badge = findAll(card, (n) => String(n.id ?? '').startsWith('exhibition_section_type_badge_'))[0];
        const s = OPEN_STATE([]);
        const classes = visible(s).map((x) => ev(badge.props.className, ctxOf(s, { sec: x })) as string);
        const hue = (c: string) => (c.match(/ecommerce:bg-(\w+)-100/) ?? [])[1];
        expect(classes.map(hue)).toEqual(['blue', 'purple', 'green', 'amber']);
        classes.forEach((c) => expect(c).toMatch(/ecommerce:dark:bg-\w+-900\/50/));
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('순서 바꾸기는 화살표 둘을 한 묶음으로, 접기/펼치기는 요약 앞 꺾쇠 하나(펼침이면 위로 돌림)와 aria-expanded, [삭제] 는 위험 색이다', () => {
        const group = findAll(card, (n) => String(n.id ?? '').startsWith('exhibition_section_order_group_'))[0];
        expect(group.props.role).toBe('group');
        expect(group.props.className).toContain('ecommerce-btn-group');
        expect(iconNames(group)).toEqual(['arrow-up', 'arrow-down']);
        expect(findAll(group, (n) => n.name === 'Button').every((b) => typeof b.props.title === 'string' && typeof b.props['aria-label'] === 'string')).toBe(true);

        const toggleIcon = findAll(toggleButton, (n) => String(n.id ?? '').startsWith('exhibition_section_toggle_icon_'))[0];
        expect(toggleIcon.props.name).toBe('chevron-down');
        expect((toggleButton.children as Json[])[0]).toBe(toggleIcon);
        const s = OPEN_STATE(['11']);
        const [opened, closed] = visible(s);
        expect(ev(toggleIcon.props.className, ctxOf(s, { sec: opened }))).toContain('ecommerce:rotate-180');
        expect(ev(toggleIcon.props.className, ctxOf(s, { sec: closed }))).not.toContain('rotate-180');
        expect(ev(toggleButton.props['aria-expanded'], ctxOf(s, { sec: opened }))).toBe(true);
        expect(ev(toggleButton.props.title, ctxOf(s, { sec: closed }))).toBe('sirsoft-ecommerce.admin.exhibition.sections.expand');
        // 머리 줄에 꺾쇠는 접기 하나뿐이다
        expect(iconNames(card).filter((n) => String(n).startsWith('chevron'))).toEqual(['chevron-down']);
        expect(cardButton('remove').props.className).toContain('ecommerce:text-red-600');
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('탭 줄·상품 줄·쿠폰 줄의 ↑↓ 도 화살표 묶음이고 빼기·탭 삭제는 위험 색이다', () => {
        const tabTemplate = byId(root, 'exhibition_tabs_list').itemTemplate as Json;
        const productTemplate = byId(productsSection, 'exhibition_section_products_list').itemTemplate as Json;
        const couponTemplate = byId(couponsSection, 'exhibition_section_coupons_list').itemTemplate as Json;
        for (const t of [tabTemplate, productTemplate, couponTemplate]) {
            const group = findAll(t, (n) => n.props?.role === 'group')[0];
            expect(iconNames(group)).toEqual(['arrow-up', 'arrow-down']);
            expect(iconNames(t).some((n) => String(n).startsWith('chevron'))).toBe(false);
            const danger = findAll(t, (n) => n.name === 'Button' && /\.(remove|remove_row)'/.test(String(n.props?.['aria-label'] ?? '')))[0];
            expect(danger.props.className).toContain('ecommerce:text-red-600');
        }
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('탭 이름 줄 앞에 「탭 N」 표시가 붙어 아래 칩과 짝이 보이고, 이름이 빈 탭은 「이름 없는 탭 N」 으로 보인다', () => {
        const tabTemplate = byId(root, 'exhibition_tabs_list').itemTemplate as Json;
        const label = findAll(tabTemplate, (n) => String(n.id ?? '').startsWith('exhibition_tab_row_label_'))[0];
        expect(ev(label.text, { ...helpers(), tab: { _ti: 1 } })).toBe('sirsoft-ecommerce.admin.exhibition.sections.tabs.row_label|{"n":2}');
        const s = state([], { use_tabs: true, tabs: [{ key: 't1', name: {} }] });
        const posButton = findAll(byId(root, 'exhibition_position_selector'), (n) => n.name === 'Button')[0];
        const options = ev(posButton.iteration.source, ctxOf(s)) as Json[];
        expect(options[1].label).toBe('sirsoft-ecommerce.admin.exhibition.sections.tabs.unnamed|{"n":1}');
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('「구역 보기」 줄은 이름과 안내 한 줄로 무엇을 고르는 줄인지 알린다', () => {
        const view = byId(root, 'exhibition_position_view');
        const texts = findAll(view, (n) => typeof n.text === 'string').map((n) => n.text);
        expect(texts).toContain('$t:sirsoft-ecommerce.admin.exhibition.sections.view_position');
        expect(byId(root, 'exhibition_position_hint').text).toBe('$t:sirsoft-ecommerce.admin.exhibition.sections.view_position_hint');
        expect(byId(root, 'exhibition_position_selector').props['aria-label']).toBe('$t:sirsoft-ecommerce.admin.exhibition.sections.view_position');
    });
});

describe('저장 본문의 탭·구역', () => {
    const save = byId(layout, 'footer_save_button');
    const bodyOf = (form: Json, routeId?: string): Json => {
        const apiCall = findAll(save.actions, (n) => n.handler === 'apiCall')[0];
        return ev(apiCall.params.body, { ...helpers(), route: routeId ? { id: routeId } : {}, _local: { form, ui: { imageTempKey: 'img-key', contentMediaTempKey: 'cm-key' } } });
    };

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('기존 구역은 key = id 문자열 그대로, 종류에 맞는 칸만 싣고 상품·쿠폰은 id 나열로 바꾼다', () => {
        const body = bodyOf({
            slug: 'winter', exhibition_category_id: '3', title: { ko: '윈터' }, subtitle: {}, starts_at: '', ends_at: '2026-12-31T23:59', after_end: 'show_ended', is_visible: true,
            use_tabs: true,
            tabs: [{ key: '21', name: { ko: '남성' } }, { key: 'new-t', name: { ko: '여성' } }],
            sections: [
                sec('11', 'content', null),
                sec('12', 'products', '21', { title: { ko: 'BEST' }, initial_count: '4', products: [{ product_id: 9 }, { product_id: 3 }], coupons: [{ coupon_id: 1 }] }),
                sec('new-i', 'image', 'new-t', { link_url: '/shop', link_new_window: true }),
                sec('new-q', 'coupons', null, { coupons: [{ coupon_id: 5 }, { coupon_id: 2 }] }),
            ],
            section_contents: { 11: { ko: '<p>본문</p>' } },
        }, '501');
        expect(body).toMatchObject({ slug: 'winter', exhibition_category_id: 3, starts_at: null, ends_at: '2026-12-31T23:59', after_end: 'show_ended', is_visible: true, content_media_temp_key: 'cm-key' });
        expect(body).not.toHaveProperty('image_temp_key');
        expect(body.tabs).toEqual([{ key: '21', name: { ko: '남성' } }, { key: 'new-t', name: { ko: '여성' } }]);
        expect(body.sections).toEqual([
            { key: '11', tab_key: null, type: 'content', title: null, content: { ko: '<p>본문</p>' }, initial_count: null, product_ids: [], coupon_ids: [], link_url: null, link_new_window: false },
            { key: '12', tab_key: '21', type: 'products', title: { ko: 'BEST' }, content: null, initial_count: 4, product_ids: [9, 3], coupon_ids: [], link_url: null, link_new_window: false },
            { key: 'new-i', tab_key: 'new-t', type: 'image', title: null, content: null, initial_count: null, product_ids: [], coupon_ids: [], link_url: '/shop', link_new_window: true },
            { key: 'new-q', tab_key: null, type: 'coupons', title: null, content: null, initial_count: null, product_ids: [], coupon_ids: [5, 2], link_url: null, link_new_window: false },
        ]);
    });

    // @scenario case=admin_section_cards
    // @effects exhibition_section_cards_edited
    it('탭을 쓰지 않으면 tabs 는 빈 배열이고 모든 구역 위치는 공통이다. 등록은 이미지 임시 키를 싣는다', () => {
        const body = bodyOf({ use_tabs: false, tabs: [{ key: '21', name: {} }], sections: [sec('new-a', 'content', '21')], section_contents: {} });
        expect(body.tabs).toEqual([]);
        expect(body.sections[0].tab_key).toBeNull();
        expect(body.sections[0].content).toEqual({});
        expect(body.image_temp_key).toBe('img-key');
    });
});
