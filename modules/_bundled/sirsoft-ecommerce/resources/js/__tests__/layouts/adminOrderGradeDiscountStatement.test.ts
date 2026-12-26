/**
 * @file adminOrderGradeDiscountStatement.test.ts
 * @description 관리자 주문 화면의 회원등급·판매가 할인 표시와 거래명세서
 *
 * - 주문 목록: 「주문 당시 등급」 필터가 URL 쿼리 `user_grade_ids=3,5` 로 나가고 진입 때 숫자 배열로 되돌아온다,
 *   등급 목록을 못 받으면 필터 행이 숨는다, 「등급」 열이 표·열 선택기·기본값 세 곳에 같이 있다, 프리셋이 등급 조건을 싣는다
 * - 주문 상세: [거래명세서] 가 새 창으로 명세서 주소를 연다, 할인 줄(판매가·종류별·쿠폰 자리별·등급 배송비)은 0 원이면 숨는다,
 *   줄별 할인 내역 펼침과 「자동 확정」 배지
 * - 거래명세서: 사이드바 없는 단독 레이아웃, 받는 주소, 부분취소 표기·표·합계·할인 내역·바닥 안내
 *
 * @vitest-environment node
 */

import { describe, it, expect } from 'vitest';
import routes from '../../../routes/admin.json';
import listLayout from '../../../layouts/admin/admin_ecommerce_order_list.json';
import listFilter from '../../../layouts/admin/partials/admin_ecommerce_order_list/_partial_filter_section.json';
import listGrid from '../../../layouts/admin/partials/admin_ecommerce_order_list/_partial_order_datagrid.json';
import presetSave from '../../../layouts/admin/partials/admin_ecommerce_order_list/_modal_preset_save.json';
import detailLayout from '../../../layouts/admin/admin_ecommerce_order_detail.json';
import paymentInfo from '../../../layouts/admin/partials/admin_ecommerce_order_detail/_partial_payment_info.json';
import orderInfo from '../../../layouts/admin/partials/admin_ecommerce_order_detail/_partial_order_info.json';
import statementLayout from '../../../layouts/admin/admin_ecommerce_order_statement.json';
import koOrder from '../../../lang/partial/ko/admin/order.json';
import enOrder from '../../../lang/partial/en/admin/order.json';
import koStatement from '../../../lang/partial/ko/admin/order_statement.json';
import enStatement from '../../../lang/partial/en/admin/order_statement.json';
import { byId, ev, findAll, helpers, run, actionsFor, type Json, type RunState } from '../utils/layoutActionRunner';

const ctx = (extra: Json) => ({ ...helpers(), route: {}, query: {}, _local: {}, _global: {}, _computed: {}, ...extra });

describe('주문 목록 — 주문 당시 등급', () => {
    /**
     * @scenario case=order_grade_statement_screen_01
     *
     * @effects order_grade_statement_screen_01
     */
    it('검색 이동은 고른 등급을 쉼표로 이어 user_grade_ids 로 싣고, 비면 뺀다', () => {
        const nav = findAll((listLayout as Json).named_actions ?? listLayout, (n) => n.handler === 'navigate' && !!n.params?.query?.user_grade_ids)[0];
        expect(nav).toBeTruthy();
        const q = nav.params.query.user_grade_ids;
        expect(ev(q, ctx({ _local: { filter: { userGradeIds: [3, 5] } } }))).toBe('3,5');
        expect(ev(q, ctx({ _local: { filter: { userGradeIds: [] } } }))).toBeNull();
    });

    /**
     * @scenario case=order_grade_statement_screen_02
     *
     * @effects order_grade_statement_screen_02
     */
    it('데이터소스 params 와 진입 복원이 같은 쿼리를 쓴다', () => {
        const ds = ((listLayout as Json).data_sources as Json[]).find((d) => d.id === 'orders')!;
        expect(ds.params.user_grade_ids).toBe('{{query.user_grade_ids}}');
        const restore = findAll(listLayout, (n) => n.name === 'userGradeIds' || n.userGradeIds !== undefined)
            .map((n) => n.userGradeIds)
            .find((v) => typeof v === 'string' && v.includes('query.user_grade_ids'));
        expect(restore).toBeTruthy();
        expect(ev(restore, ctx({ query: { user_grade_ids: '3,0' } }))).toEqual([3, 0]);
        expect(ev(restore, ctx({ query: {} }))).toEqual([]);
        expect((listLayout as Json).initLocal.filter.userGradeIds).toEqual([]);
    });

    /**
     * @scenario case=order_grade_statement_screen_03
     *
     * @effects order_grade_statement_screen_03
     */
    it('등급 목록 데이터소스는 실패를 알리지 않고, 선택지가 없으면 필터 행이 숨는다', () => {
        const ds = ((listLayout as Json).data_sources as Json[]).find((d) => d.id === 'memberGrades')!;
        expect(ds.endpoint).toBe('/api/modules/sirsoft-ecommerce/admin/member-grades');
        expect(JSON.stringify(ds.errorHandling)).toContain('suppress');
        const computed = (listLayout as Json).computed.memberGradeOptions;
        expect(ev(computed, ctx({ memberGrades: { data: { data: [{ id: '3', localized_name: '골드', badge_color: '#f59e0b' }] } } })))
            .toEqual([{ id: 3, name: '골드', color: '#f59e0b', icon: null }]);
        const row = byId(listFilter, 'user_grade_filter_row');
        expect(ev(row.if, ctx({ _computed: { memberGradeOptions: [] } }))).toBe(false);
        expect(ev(row.if, ctx({ _computed: { memberGradeOptions: [{ id: 3 }] } }))).toBe(true);
    });

    /**
     * @scenario case=order_grade_statement_screen_04
     *
     * @effects order_grade_statement_screen_04
     */
    it('「등급」 열이 표·열 선택기·기본값·initLocal 에 함께 있고 배지는 등급 색을 쓴다', () => {
        const grid = findAll(listGrid, (n) => n.name === 'DataGrid')[0];
        const col = grid.props.columns.find((c: Json) => c.field === 'user_grade');
        expect(col).toBeTruthy();
        const selector = byId(listFilter, 'f_003_column_selector');
        expect(selector.props.columns.map((c: Json) => c.field)).toContain('user_grade');
        expect(selector.props.defaultColumns).toContain('user_grade');
        expect((listLayout as Json).initLocal.visibleColumns).toContain('user_grade');
        const [empty, badge] = col.cellChildren;
        expect(ev(empty.if, ctx({ row: { user_grade: null } }))).toBe(true);
        const shown = ctx({ row: { user_grade: { name: '골드', color: '#f59e0b', icon_spec: { type: 'class', value: 'fa-crown' } } } });
        expect(badge.name).toBe('GradeEmblem');
        expect(ev(badge.props.name, shown)).toBe('골드');
        expect(ev(badge.props.color, shown)).toBe('#f59e0b');
        expect(ev(badge.props.iconSpec, shown)).toEqual({ type: 'class', value: 'fa-crown' });
    });

    /**
     * @scenario case=order_grade_statement_screen_05
     *
     * @effects order_grade_statement_screen_05
     */
    it('프리셋 저장·적용·초기화가 등급 조건을 함께 다룬다', () => {
        expect(JSON.stringify(presetSave)).toContain('savingPresetConditions.userGradeIds');
        const s = JSON.stringify(listFilter);
        expect(s).toContain('preset.conditions?.userGradeIds');
        expect(s).toContain('"userGradeIds":[]');
    });
});

describe('주문 상세 — 할인 줄·등급·거래명세서', () => {
    /**
     * @scenario case=order_grade_statement_screen_06
     *
     * @effects order_grade_statement_screen_06
     */
    it('[거래명세서] 는 명세서 주소를 새 창으로 여는 링크다', () => {
        const link = byId(detailLayout, 'statement_button');
        expect(link.name).toBe('A');
        expect(link.props.target).toBe('_blank');
        expect(ev(link.props.href, ctx({ order: { data: { order_number: 'ORD-1' } } }))).toBe('/admin/ecommerce/orders/ORD-1/statement');
    });

    /**
     * @scenario case=order_grade_statement_screen_07
     *
     * @effects order_grade_statement_screen_07
     */
    it('주문 당시 등급 배지는 등급이 있을 때만', () => {
        const badge = byId(detailLayout, 'order_user_grade_badge');
        expect(ev(badge.if, ctx({ order: { data: { user_grade: null } } }))).toBe(false);
        const shown = ctx({ order: { data: { user_grade: { name: 'VIP', color: '#000', icon_spec: null } } } });
        expect(badge.name).toBe('GradeEmblem');
        expect(ev(badge.props.name, shown)).toBe('VIP');
        expect(ev(badge.props.color, shown)).toBe('#000');
    });

    /**
     * @scenario case=order_grade_statement_screen_08
     *
     * @effects order_grade_statement_screen_08
     */
    it('판매가 할인·종류별·쿠폰·등급 배송비 줄은 금액이 있을 때만 그린다', () => {
        const order = {
            total_sale_discount_amount: 3000, total_timesale_discount_amount: 3000, total_exhibition_discount_amount: 0,
            total_grade_discount_amount: 0, total_grade_shipping_discount_amount: 2500,
            total_coupon_discount_amount: 1000, total_product_coupon_discount_amount: 0, total_order_coupon_discount_amount: 1000,
            promotions_applied_snapshot: { coupons: [{ target_type: 'order_amount', auto_applied: true }, { target_type: 'shipping_fee', total_discount: 500, total_discount_formatted: '500원' }] },
        };
        const c = ctx({ order: { data: order }, payIdx: 0 });
        const vis = (id: string) => ev(byId(paymentInfo, id).if, c);
        expect(vis('payment_sale_discount_row_{{payIdx}}')).toBe(true);
        expect(vis('payment_timesale_discount_row_{{payIdx}}')).toBe(true);
        expect(vis('payment_exhibition_discount_row_{{payIdx}}')).toBe(false);
        expect(vis('payment_grade_discount_row_{{payIdx}}')).toBe(false);
        expect(vis('payment_grade_shipping_row_{{payIdx}}')).toBe(true);
        // 등급 배송비 할인은 「총 할인」(total_discount_amount)에 들어 있다(4-H-3) — 그 묶음 안에만 있어야
        // 배송비 아래 줄과 총 할인 양쪽에서 같은 금액이 두 번 읽히지 않는다(계획 「할인 행」, 주문서 요약과 같은 배치)
        const discountBlock = findAll(paymentInfo, (n) => n.if === '{{order.data?.total_discount_amount > 0}}')[0];
        expect(findAll(discountBlock, (n) => n.id === 'payment_grade_shipping_row_{{payIdx}}')).toHaveLength(1);
        expect(findAll(paymentInfo, (n) => n.id === 'payment_grade_shipping_row_{{payIdx}}')).toHaveLength(1);
        expect(vis('payment_product_coupon_row_{{payIdx}}')).toBe(false);
        expect(vis('payment_order_coupon_row_{{payIdx}}')).toBe(true);
        const ship = byId(paymentInfo, 'payment_shipping_coupon_row_{{payIdx}}_{{shipCouponIdx}}');
        expect(ev(`{{${ship.iteration.source}}}`, c)).toHaveLength(1);
        // 주문 쿠폰 자리의 「자동 적용」 표시
        const orderRow = byId(paymentInfo, 'payment_order_coupon_row_{{payIdx}}');
        const autoMark = findAll(orderRow, (n) => typeof n.if === 'string' && n.if.includes('auto_applied'))[0];
        expect(ev(autoMark.if, c)).toBe(true);
    });

    /**
     * @scenario case=order_grade_statement_screen_09
     *
     * @effects order_grade_statement_screen_09
     */
    it('줄별 할인 내역은 눌러 펼치고 다시 누르면 접는다, 자동 확정 줄에는 배지', () => {
        const toggle = byId(orderInfo, 'sale_discount_toggle_{{row.id}}');
        const row = { id: 7, sale_discounts: [{ kind: 'timesale', rule_name: { ko: '연말' }, amount: 3000 }] };
        expect(ev(toggle.if, ctx({ row }))).toBe(true);
        const s: RunState = { local: {}, global: {} };
        run(actionsFor(toggle, 'click'), s, { row });
        expect(s.local.saleDiscountOpenIds).toEqual([7]);
        run(actionsFor(toggle, 'click'), s, { row });
        expect(s.local.saleDiscountOpenIds).toEqual([]);
        const badge = findAll(orderInfo, (n) => typeof n.if === 'string' && n.if.includes("confirm_source === 'auto'"))[0];
        expect(ev(badge.if, ctx({ row: { confirm_source: 'auto' } }))).toBe(true);
        expect(ev(badge.if, ctx({ row: { confirm_source: 'user' } }))).toBe(false);
        expect((detailLayout as Json).initLocal.saleDiscountOpenIds).toEqual([]);
    });
});

describe('거래명세서', () => {
    const data = {
        order_number: 'ORD-1', ordered_at: '2026-12-01', issued_at: '2026-12-19', currency: 'KRW',
        partial_cancel_dates: ['2026-12-05'],
        supplier: { company_name: '상점', ceo_name: '', business_number: '123-45-67890', address: '서울', phone: '02-000-0000' },
        receiver: { name: '홍길동', phone: '010' },
        lines: [{ product_name: '셔츠', option_name: '', quantity: 2, unit_price: 12000, sale_discount: 3000, coupon_discount: 0, amount: 21000, tax_type: 'tax_free' }],
        totals: { taxable_supply: 0, vat: 0, tax_free: 21000, zero_rated: 0, shipping: 3000, points_used: 0, paid: 24000 },
        discounts: [{ key: 'timesale', amount: 3000 }],
    };
    const c = ctx({ orderStatement: { data }, route: { orderNumber: 'ORD-1' } });

    /**
     * @scenario case=order_grade_statement_screen_10
     *
     * @effects order_grade_statement_screen_10
     */
    it('라우트가 이 레이아웃을 가리키고, 사이드바 없는 단독 레이아웃이며 주문 읽기 권한을 건다', () => {
        const list = ((routes as Json).routes ?? routes) as Json[];
        expect(list.find((r) => r.path === '*/admin/ecommerce/orders/:orderNumber/statement')).toMatchObject({ layout: 'admin_ecommerce_order_statement', permission: 'sirsoft-ecommerce.orders.read' });
        expect((statementLayout as Json).extends).toBeUndefined();
        expect((statementLayout as Json).permissions).toContain('sirsoft-ecommerce.orders.read');
        const ds = ((statementLayout as Json).data_sources as Json[])[0];
        expect(ds.id).toBe('orderStatement');
        expect(ev(ds.endpoint, c)).toBe('/api/modules/sirsoft-ecommerce/admin/orders/ORD-1/statement');
        expect(JSON.stringify(ds.errorHandling)).toContain('loadFailed');
    });

    /**
     * @scenario case=order_grade_statement_screen_11
     *
     * @effects order_grade_statement_screen_11
     */
    it('머리·부분취소 표기·표·합계·할인 내역을 응답 그대로 그린다', () => {
        expect(ev(byId(statementLayout, 'order_statement_order_number').text, c)).toBe('ORD-1');
        const partial = byId(statementLayout, 'order_statement_partial_cancel');
        expect(ev(partial.if, c)).toBe(true);
        expect(ev(partial.if, ctx({ orderStatement: { data: { ...data, partial_cancel_dates: [] } } }))).toBe(false);
        const tr = byId(statementLayout, 'order_statement_line_{{lineIdx}}');
        expect(ev(`{{${tr.iteration.source}}}`, c)).toHaveLength(1);
        // 옵션 칸에는 구매자가 직접 적은 글이 들어온다 — raw 로 내야 번역·식으로 풀리지 않는다(값 계산은 접두어를 떼고 잰다)
        expect(tr.children[1].text.startsWith('{{raw:')).toBe(true);
        const cells = tr.children.map((td: Json) => ev(td.text.replace('{{raw:', '{{'), { ...c, line: data.lines[0] }));
        expect(cells).toEqual(['셔츠', '-', '2', (12000).toLocaleString(), '-' + (3000).toLocaleString(), '0', (21000).toLocaleString(), 'sirsoft-ecommerce.admin.order_statement.tax_type.tax_free']);
        expect(ev(byId(statementLayout, 'order_statement_discounts').if, c)).toBe(true);
        expect(JSON.stringify(byId(statementLayout, 'order_statement_paid'))).toContain('totals?.paid');
        expect(byId(statementLayout, 'order_statement_footer_notice').text).toBe('$t:sirsoft-ecommerce.admin.order_statement.footer_notice');
    });

    /**
     * @scenario case=order_grade_statement_screen_12
     *
     * @effects order_grade_statement_screen_12
     */
    it('명세서·주문 화면 문구는 ko·en 둘 다 같은 키를 갖는다', () => {
        const keys = (o: Json, p = ''): string[] => Object.entries(o).flatMap(([k, v]) => (v && typeof v === 'object' ? keys(v as Json, `${p}${k}.`) : [`${p}${k}`]));
        expect(keys(enStatement).sort()).toEqual(keys(koStatement).sort());
        // order.json 은 기존 키의 ko·en 차이가 있어(이번 범위 밖) 이번에 더한 키만 대조한다
        const added = ['filter.user_grade', 'filter.user_grade_none', 'column.user_grade', 'detail.user_grade', 'detail.statement_button',
            'detail.payment_info.sale_discount', 'detail.payment_info.timesale_discount', 'detail.payment_info.exhibition_discount',
            'detail.payment_info.grade_discount', 'detail.payment_info.product_coupon', 'detail.payment_info.order_coupon',
            'detail.payment_info.shipping_coupon', 'detail.payment_info.auto_applied', 'detail.payment_info.grade_shipping_discount',
            'detail.order_info.discount_details.sale_discount', 'detail.order_info.discount_details.toggle', 'detail.order_info.auto_confirmed',
            'detail.order_info.sale_kind.timesale', 'detail.order_info.sale_kind.exhibition', 'detail.order_info.sale_kind.grade', 'detail.order_info.sale_kind.unknown'];
        for (const k of added) {
            expect(keys(koOrder)).toContain(k);
            expect(keys(enOrder)).toContain(k);
        }
        for (const k of Object.keys((koStatement as Json).tax_type)) expect(['taxable', 'tax_free', 'zero_rated', 'mixed']).toContain(k);
        for (const k of ['timesale', 'exhibition', 'grade', 'product_coupon', 'order_coupon', 'grade_shipping']) expect((koStatement as Json).discounts[k]).toBeTruthy();
    });
});
