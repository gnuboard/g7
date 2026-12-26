/**
 * 쇼핑몰 운영 설정 소항목 화면 — 비회원 주문·적립 제외·배송정책 경고·상품 운영 항목·후기 승인
 *
 * 식은 실제 식 엔진으로 계산한다(`new Function` 은 엔진이 못 푸는 식도 통과시킨다).
 *
 * @scenario-manifest tests/scenarios/admin-operator-settings-screens.yaml
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import { actionsOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

import orderTab from '../../../layouts/admin/partials/admin_ecommerce_settings/_tab_order_settings.json';
import mileageCard from '../../../layouts/admin/partials/admin_ecommerce_settings/_tab_mileage_basic_card.json';
import basicInfo from '../../../layouts/admin/partials/admin_ecommerce_product_form/_partial_basic_info.json';
import salesInfo from '../../../layouts/admin/partials/admin_ecommerce_product_form/_partial_sales_info.json';
import otherInfo from '../../../layouts/admin/partials/admin_ecommerce_product_form/_partial_other_info.json';
import productShipping from '../../../layouts/admin/partials/admin_ecommerce_product_form/_partial_shipping.json';
import categoryForm from '../../../layouts/admin/partials/admin_ecommerce_category_index/_panel_form.json';
import orderInfo from '../../../layouts/admin/partials/admin_ecommerce_order_detail/_partial_order_info.json';
import reviewIndex from '../../../layouts/admin/admin_ecommerce_product_review_index.json';
import statusModal from '../../../layouts/admin/partials/admin_ecommerce_product_review_index/_modal_status_change.json';
import settingsPage from '../../../layouts/admin/admin_ecommerce_settings.json';
import reviewTab from '../../../layouts/admin/partials/admin_ecommerce_settings/_tab_review_settings.json';
import productForm from '../../../layouts/admin/admin_ecommerce_product_form.json';
import filterSection from '../../../layouts/admin/partials/admin_ecommerce_order_list/_partial_filter_section.json';
import orderGrid from '../../../layouts/admin/partials/admin_ecommerce_order_list/_partial_order_datagrid.json';
import dashboard from '../../../extensions/admin_dashboard_commerce.json';
import productDisplayTab from '../../../layouts/admin/partials/admin_ecommerce_settings/_tab_product_display.json';
import productListPage from '../../../layouts/admin/admin_ecommerce_product_list.json';
import productGrid from '../../../layouts/admin/partials/admin_ecommerce_product_list/_partial_product_datagrid.json';
import productListFilter from '../../../layouts/admin/partials/admin_ecommerce_product_list/_partial_filter_section.json';
import categoryView from '../../../layouts/admin/partials/admin_ecommerce_category_index/_panel_view.json';
import categoryIndex from '../../../layouts/admin/admin_ecommerce_category_index.json';
import categoryFieldsTable from '../../../layouts/admin/partials/admin_ecommerce_settings/_category_fields_table.json';
import categoryFieldForm from '../../../layouts/admin/partials/admin_ecommerce_settings/_modal_category_field_form.json';

type Node = Record<string, any>;
const engine = new DataBindingEngine();

const run = (expression: string, context: Record<string, unknown>): any => {
    expect(expression.startsWith('{{') && expression.endsWith('}}')).toBe(true);
    return engine.evaluateExpression(expression.slice(2, -2), context);
};
const all = (node: any, match: (n: Node) => boolean, out: Node[] = []): Node[] => {
    if (node === null || typeof node !== 'object') return out;
    if (!Array.isArray(node) && match(node)) out.push(node);
    Object.values(node).forEach((value) => all(value, match, out));
    return out;
};
const one = (node: any, match: (n: Node) => boolean): Node => {
    const found = all(node, match);
    expect(found.length).toBeGreaterThan(0);
    return found[0];
};
const byId = (id: string) => (n: Node) => n.id === id;
const field = (name: string) => (n: Node) => n.props?.name === name && !!n.type;

describe('설정 화면', () => {
    /**
     * @scenario screen=settings
     * @effects guest_checkout_switch_locked_while_cart_off
     */
    it('비회원 장바구니를 끄면 비회원 구매는 꺼진 채 잠기고, 다시 켜면 잠금만 풀린다', () => {
        const toggle = one(orderTab, byId('guest_checkout_toggle'));
        const state = (cart: unknown, checkout: unknown) => {
            const context = { _computed: { isReadOnly: false }, _local: { form: { order_settings: { guest_cart_enabled: cart, guest_checkout_enabled: checkout } } } };
            return [run(toggle.props.checked, context), run(toggle.props.disabled, context)];
        };
        expect(state(true, true)).toEqual([true, false]);
        expect(state(true, false)).toEqual([false, false]);
        expect(state(false, true)).toEqual([false, true]);
        expect(state(undefined, undefined)).toEqual([true, false]);
        // 보이는 값이 아니라 누른 값을 제 칸에 담는다
        expect(actionsOf(toggle)[0].params['form.order_settings.guest_checkout_enabled']).toBe('{{$event.target.checked}}');
        // 장바구니를 끄면 두 값이 함께 꺼지고, 다시 켤 때는 구매 값을 건드리지 않는다
        const params = actionsOf(one(orderTab, byId('guest_cart_toggle')))[0].params;
        const press = (checked: boolean, checkout: unknown) => {
            const context = { $event: { target: { checked } }, _local: { form: { order_settings: { guest_checkout_enabled: checkout } } } };
            return [run(params['form.order_settings.guest_cart_enabled'], context), run(params['form.order_settings.guest_checkout_enabled'], context)];
        };
        expect(press(false, true)).toEqual([false, false]);
        expect(press(true, false)).toEqual([true, false]);
        expect(press(true, undefined)).toEqual([true, true]);
    });

    /**
     * @scenario screen=settings
     * @effects no_earn_choices_follow_payment_catalog
     */
    it('적립하지 않을 결제수단의 선택지는 결제수단 목록에서 오고 공급이 끊긴 항목은 빠진다', () => {
        const input = one(mileageCard, field('mileage.no_earn_payment_methods'));
        const options = run(input.props.options, {
            $locale: 'ko',
            _local: { form: { order_settings: { payment_methods: [
                { id: 'dbank', _cached_name: { ko: '무통장입금' } },
                { id: 'fake_easy_pay', _cached_name: { ko: '가짜간편결제' } },
                { id: 'gone', _cached_name: { ko: '없어진 수단' }, _orphaned: true },
            ] } } },
        });
        expect(options.map((o: any) => o.value)).toEqual(['dbank', 'fake_easy_pay']);
        expect(options[1].label).toBe('가짜간편결제');
    });

    /**
     * @scenario screen=settings
     * @effects no_earn_element_errors_shown_under_field
     */
    it('적립하지 않을 결제수단 칸 아래에 목록 전체와 원소별(…methods.0) 검증 오류가 모두 보인다', () => {
        const error = one(mileageCard, (n) => n.props?.className === 'ecommerce-form-error' && String(n.if ?? '').includes('no_earn_payment_methods'));
        const text = (errors: unknown) => [run(error.if, { _local: { errors } }), run(error.text, { _local: { errors } })];
        expect(text({ 'mileage.no_earn_payment_methods.1': ['선택한 값이 올바르지 않습니다.'] })).toEqual([true, '선택한 값이 올바르지 않습니다.']);
        expect(text({ 'mileage.no_earn_payment_methods': ['배열이어야 합니다.'] })).toEqual([true, '배열이어야 합니다.']);
        expect(text({ 'mileage.no_earn_payment_methods_x': ['다른 칸'] })[0]).toBe(false);
        expect(text(undefined)[0]).toBe(false);
    });

    /**
     * @scenario screen=settings
     * @effects consent_locale_errors_shown_under_field
     */
    it('비회원 동의 문구 칸은 언어별 검증 오류(…guest_privacy_consent.en)도 칸 아래에 보인다', () => {
        const input = one(orderTab, field('order_settings.guest_privacy_consent'));
        const shown = (errors: unknown) => run(input.props.error, { _local: { errors } });
        expect(shown({ 'order_settings.guest_privacy_consent.en': ['5000자 이하'] })).toBe('5000자 이하');
        expect(shown({ 'order_settings.guest_privacy_consent': ['배열이어야 합니다.'] })).toBe('배열이어야 합니다.');
        expect(shown({ 'order_settings.guest_privacy_consent_x': ['다른 칸'] })).toBe('');
        expect(shown(undefined)).toBe('');
    });

    /**
     * @scenario screen=settings
     * @effects desired_delivery_days_and_review_approval_saved
     */
    it('희망배송일 일수 두 칸과 후기 승인 스위치의 값이 그 탭의 저장 본문에 실린다', () => {
        const limits = { _local: { form: { order_settings: { desired_delivery_min_days: 5, desired_delivery_window_days: 14 } } } };
        expect(run(one(orderTab, field('order_settings.desired_delivery_min_days')).props.value, limits)).toBe(5);
        expect(run(one(orderTab, field('order_settings.desired_delivery_window_days')).props.value, limits)).toBe(14);
        const approval = one(reviewTab, field('review_settings.require_approval'));
        expect(run(approval.props.value, { _local: { form: { review_settings: { require_approval: true } } } })).toBe(true);
        expect(run(approval.props.value, { _local: { form: {} } })).toBe(false);

        const save = one(settingsPage, (n) => n.handler === 'apiCall' && n.params?.method === 'PUT' && String(n.target).endsWith('/admin/settings'));
        const body = (tab: string, form: Node) => run(save.params.body, { _global: { activeEcommerceSettingsTab: tab }, query: {}, _local: { form }, _computed: {} });
        expect(body('order_settings', limits._local.form)).toMatchObject({ _tab: 'order_settings', order_settings: { desired_delivery_min_days: 5, desired_delivery_window_days: 14 } });
        expect(body('review_settings', { review_settings: { require_approval: true } })).toMatchObject({ _tab: 'review_settings', review_settings: { require_approval: true } });
    });
});

describe('상품·분류·주문 화면', () => {
    /**
     * @scenario screen=product_form
     * @effects product_form_has_operator_fields, default_shipping_warning_follows_server_flag
     */
    it('상품 폼에 운영 항목 네 칸이 있고, 기본 배송정책 경고는 서버 판정만 따른다', () => {
        for (const [partial, name] of [[basicInfo, 'short_description'], [salesInfo, 'is_phone_inquiry'], [otherInfo, 'seller_email'], [otherInfo, 'admin_memo']] as const) {
            expect(all(partial, field(name)), name).toHaveLength(1);
        }
        const box = one(productShipping, byId('no_default_shipping_policy_warning'));
        const shown = (meta: unknown) => run(box.if, { shipping_policies: meta === undefined ? undefined : { data: { meta } } });
        expect(shown({ has_active_default: false })).toBe(true);
        expect(shown({ has_active_default: true })).toBe(false);
        expect(shown(undefined)).toBe(false);
    });

    /**
     * @scenario screen=product_form
     * @effects product_form_operator_fields_initialized_and_sent
     */
    it('새 상품은 운영 항목 네 값이 빈 채로 시작하고, 적은 값은 저장 본문에 실린다', () => {
        const initial = one(productForm, (n) => ['short_description', 'is_phone_inquiry', 'seller_email', 'admin_memo'].every((key) => key in n));
        expect(initial).toMatchObject({ short_description: {}, is_phone_inquiry: false, seller_email: '', admin_memo: '' });

        const form = { short_description: { ko: '가벼운 셔츠' }, is_phone_inquiry: true, seller_email: 'seller@example.test', admin_memo: '메모' };
        const save = one(productForm, (n) => n.handler === 'apiCall' && String(n.params?.method).includes("'POST'"));
        expect(run(save.params.body, { route: {}, _local: { form, ui: {} } })).toMatchObject(form);
    });

    /**
     * @scenario screen=product_form
     * @effects product_form_shows_primary_category_seller_address
     */
    it('판매자 이메일 안내는 대표 분류에 주소가 있을 때만 그 주소를 보인다', () => {
        const tree = [{ id: 1, seller_email: 'top@example.test', children: [{ id: 2, seller_email: null, children: [{ id: 3, seller_email: 'deep@example.test' }] }] }];
        const address = (form: Node, data: unknown = tree) => run((productForm as Node).computed.primaryCategorySellerEmail, { _local: { form }, categories: { data: { data } } });
        expect(address({ primary_category_id: 3, category_ids: [1, 3] })).toBe('deep@example.test');
        expect(address({ primary_category_id: null, category_ids: [1, 3] })).toBe('top@example.test');
        expect(address({ primary_category_id: 2, category_ids: [2] })).toBe('');
        expect(address({ category_ids: [] })).toBe('');
        expect(address({ primary_category_id: 3 }, null)).toBe('');

        const hint = one(otherInfo, byId('seller_email_category_hint'));
        expect(run(hint.if, { _computed: { primaryCategorySellerEmail: 'deep@example.test' } })).toBe(true);
        expect(run(hint.if, { _computed: { primaryCategorySellerEmail: '' } })).toBe(false);
        expect(hint.text).toContain('email={{_computed.primaryCategorySellerEmail}}');
    });

    /**
     * @scenario screen=category
     * @effects category_panel_has_seller_and_stock
     */
    it('분류 패널에 판매자 이메일과 새 상품 기본 재고 칸이 이름과 함께 있다', () => {
        for (const name of ['seller_email', 'default_stock_quantity']) {
            expect(one(categoryForm, field(name)).props['aria-label']).toBe(`$t:sirsoft-ecommerce.admin.category.form.${name}`);
        }
    });

    /**
     * @scenario screen=order
     * @effects order_detail_saves_desired_date
     */
    it('주문 상세는 희망배송일을 저장 본문에 싣고, 비운 값은 null 로 보낸다', () => {
        expect(all(orderInfo, field('desired_delivery_date'))).toHaveLength(1);
        const body = one(orderInfo, (n) => typeof n.body === 'object' && n.body !== null && 'desired_delivery_date' in n.body).body;
        expect(run(body.desired_delivery_date, { _local: { form: { desired_delivery_date: '2026-12-25' } } })).toBe('2026-12-25');
        expect(run(body.desired_delivery_date, { _local: { form: { desired_delivery_date: '' } } })).toBeNull();
    });

    /**
     * @scenario screen=order
     * @effects order_list_has_desired_date_column
     */
    it('주문 목록에 희망배송일 열이 있고, 고르지 않은 주문은 - 로 보인다', () => {
        const column = one(orderGrid, (n) => n.field === 'desired_delivery_date' && Array.isArray(n.cellChildren));
        const cell = column.cellChildren[0].text;
        expect(run(cell, { row: { desired_delivery_date: '2026-12-25' } })).toBe('2026-12-25');
        expect(run(cell, { row: { desired_delivery_date: null } })).toBe('-');
    });

    /**
     * @scenario screen=order
     * @effects order_list_desired_date_column_follows_order_field
     */
    it('희망배송일 열은 주문서 항목을 켠 상점에서만 열 선택의 동적 열로 오르고, 끈 상점에서는 표에서 걸러진다', () => {
        const selector = one(filterSection, (n) => n.props?.id === 'admin_order_list_columns');
        expect(selector.props.columns.map((c: Node) => c.field)).not.toContain('desired_delivery_date');
        expect(selector.props.defaultColumns).not.toContain('desired_delivery_date');
        expect(selector.props.dynamicColumnsInsertAfter).toBe('delivery_method');
        const dynamic = (enabled: boolean) =>
            run(selector.props.dynamicColumns, { orders: { data: { desired_delivery_enabled: enabled } }, $t: (k: string) => k });
        expect(dynamic(true).map((c: Node) => c.field)).toEqual(['desired_delivery_date']);
        expect(dynamic(false)).toEqual([]);

        const grid = one(orderGrid, (n) => n.name === 'DataGrid');
        const visible = (enabled: boolean) =>
            run(grid.props.visibleColumns, { _local: { visibleColumns: ['order_number', 'desired_delivery_date'] }, orders: { data: { desired_delivery_enabled: enabled } } });
        expect(visible(true)).toEqual(['order_number', 'desired_delivery_date']);
        expect(visible(false)).toEqual(['order_number']);
    });
});

describe('후기 승인', () => {
    /**
     * @scenario screen=review
     * @effects review_pending_row_offers_approve_and_reject
     */
    it('승인 대기 줄에만 처리 단추가 있고, 승인은 바로 보내고 반려는 그 한 건으로 확인 창을 연다', () => {
        const approve = one(reviewIndex, byId('approve_button_{{row.id}}'));
        const reject = one(reviewIndex, byId('reject_button_{{row.id}}'));
        const box = one(reviewIndex, (n) => Array.isArray(n.children) && n.children.includes(approve));
        const shown = (status: string, can: boolean) => run(box.if, { row: { status }, reviews: { data: { abilities: { can_update: can } } } });
        expect(shown('pending', true)).toBe(true);
        expect(shown('pending', false)).toBe(false);
        expect(shown('visible', true)).toBe(false);
        expect(shown('rejected', true)).toBe(false);

        const call = one(approve, (n) => n.handler === 'apiCall');
        expect(call.target).toBe('/api/modules/sirsoft-ecommerce/admin/reviews/{{row.id}}/status');
        expect(call.params).toMatchObject({ method: 'PATCH', body: { status: 'visible' } });
        expect(all(reject, (n) => n.handler === 'apiCall')).toHaveLength(0);
        expect(one(reject, (n) => n.handler === 'setState').params).toMatchObject({ target: 'global', reviewBatchAction: 'rejected', reviewBatchIds: ['{{row.id}}'], reviewRejectReason: '' });
        expect(one(reject, (n) => n.handler === 'openModal').target).toBe('modal_status_change');
    });

    /**
     * @scenario screen=review
     * @effects review_reject_sends_reason_only_when_rejected
     */
    it('반려일 때만 사유 칸이 나오고 사유를 보낸다', () => {
        const body = one(statusModal, (n) => n.handler === 'apiCall').params.body;
        const reason = (action: string, text: string) => run(body.reject_reason, { _global: { reviewBatchAction: action, reviewRejectReason: text } });
        expect(reason('rejected', '상품과 무관한 글')).toBe('상품과 무관한 글');
        expect(reason('rejected', '')).toBeNull();
        expect(reason('visible', '남은 사유')).toBeNull();

        const textarea = one(statusModal, (n) => n.name === 'Textarea');
        const holder = one(statusModal, (n) => typeof n.if === 'string' && n.if.includes("'rejected'") && all(n, (c) => c === textarea).length > 0);
        expect(run(holder.if, { _global: { reviewBatchAction: 'rejected' } })).toBe(true);
        expect(run(holder.if, { _global: { reviewBatchAction: 'hidden' } })).toBe(false);
    });

    /**
     * @scenario screen=review
     * @effects review_filters_and_batch_include_new_statuses
     */
    it('승인 대기 빠른 필터는 남은 것이 있거나 걸려 있을 때만 나오고 눌린 상태를 알린다. 상태 필터와 일괄 처리도 새 상태를 안다', () => {
        const quick = one(reviewIndex, byId('pending_quick_filter'));
        const context = (count: number, status?: string) => ({ reviews: { data: { meta: { pending_count: count } } }, query: { status } });
        expect(run(quick.if, context(2))).toBe(true);
        expect(run(quick.if, context(0))).toBe(false);
        expect(run(quick.if, context(0, 'pending'))).toBe(true);
        expect([run(quick.props['aria-pressed'], context(2, 'pending')), run(quick.props['aria-pressed'], context(2))]).toEqual(['true', 'false']);
        const target = one(quick, (n) => n.handler === 'navigate').params.query.status;
        expect([run(target, context(2)), run(target, context(2, 'pending'))]).toEqual(['pending', '']);

        // 검색 필터의 상태 선택은 라디오다 — 고르면 담기만 하고 [검색]이 한 번에 적용한다(목록 화면 공통 조작)
        const filters = all(reviewIndex, (n) => n.props?.type === 'radio' && n.props?.name === 'status').map((n) => n.props.value);
        expect(filters).toEqual(expect.arrayContaining(['pending', 'rejected']));
        // 빠른 필터는 주소와 함께 검색 필터의 상태 라디오도 맞춘다 — 주소만 바꾸면 다음 [검색]이 옛 상태로 되돌린다
        const sync = one(quick, (n) => n.handler === 'setState').params['filter.status'];
        expect([run(sync, context(2)), run(sync, context(2, 'pending'))]).toEqual(['pending', '']);
        const batch = one(reviewIndex, field('batchAction')).props.options.map((o: any) => o.value).filter(Boolean);
        expect(batch).toEqual(['visible', 'hidden', 'rejected']);
    });

    /**
     * @scenario screen=dashboard
     * @effects dashboard_links_to_pending_reviews, default_shipping_warning_follows_server_flag
     */
    it('대시보드는 승인 대기가 있을 때만 그 필터로 잇고, 배송정책 경고도 서버 판정만 따른다', () => {
        const link = one(dashboard, byId('pending_reviews_link'));
        expect(link.props.href).toBe('/admin/ecommerce/reviews?status=pending');
        expect(run(link.if, { commerce_overview: { data: { pending_reviews: 3 } } })).toBe(true);
        expect(run(link.if, { commerce_overview: { data: { pending_reviews: 0 } } })).toBe(false);
        const box = one(dashboard, byId('no_default_shipping_policy_warning'));
        expect(run(box.if, { commerce_overview: { data: { warnings: { no_default_shipping_policy: true } } } })).toBe(true);
        expect(run(box.if, { commerce_overview: undefined })).toBe(false);
    });
});

describe('상품 조회수', () => {
    /**
     * @scenario screen=settings
     * @effects view_count_switch_and_admin_list_column
     */
    it('설정에 「고객 화면에 조회수 보이기」(기본 꺼짐)가 있고, 상품 목록은 조회수 열과 조회순 정렬을 기본으로 보인다', () => {
        const toggle = one(productDisplayTab, field('product_display.show_view_count'));
        expect(run(toggle.props.value, { _local: { form: { product_display: {} } } })).toBe(false);
        expect(run(toggle.props.value, { _local: { form: { product_display: { show_view_count: true } } } })).toBe(true);
        expect(run(toggle.props.disabled, { _computed: { isReadOnly: true } })).toBe(true);

        const column = one(productGrid, (n) => n.field === 'view_count' || n.props?.field === 'view_count');
        expect(JSON.stringify(column)).toContain('"sortable":true');
        const cell = one(column, (n) => n.props?.['data-testid'] === 'product-view-count');
        expect(run(cell.text, { row: { view_count: 12345 } })).toBe((12345).toLocaleString());
        expect(run(cell.text, { row: {} })).toBe('0');

        const sortValues = one(productListPage, field('sortBy')).props.options ?? all(one(productListPage, field('sortBy')), (n) => typeof n.value === 'string').map((n) => n.value);
        expect(JSON.stringify(sortValues)).toContain('view_count_desc');
        // 처음 보이는 열과 열 선택의 기본 열에 조회수가 있다
        expect(JSON.stringify(productListPage)).toMatch(/"visibleColumns":\[[^\]]*"view_count"/);
        expect(JSON.stringify(productListFilter)).toMatch(/"defaultColumns":\[[^\]]*"view_count"/);
    });
});

describe('제조사·원산지·모델명', () => {
    /**
     * @scenario screen=product_form
     * @effects product_form_maker_origin_model_fields
     */
    it('상품 폼 기본정보에 세 칸(최대 100자)이 있고 처음 값은 빈 글자다', () => {
        for (const key of ['manufacturer', 'origin', 'model_name']) {
            const input = one(basicInfo, field(key));
            // React 가 아는 이름(maxLength)이어야 화면에 내려간다 — 소문자 maxlength 는 DOM 에 실리지 않는다
            expect(input.props.maxlength).toBeUndefined();
            expect(Number(input.props.maxLength)).toBe(100);
            expect(run(input.props.disabled, { _computed: { isReadOnly: true } })).toBe(true);
            expect(all(input, (n) => n.handler === 'setState').length).toBeGreaterThan(0);
        }
        const initial = JSON.stringify(productForm);
        expect(initial).toMatch(/"manufacturer":""/);
        expect(initial).toMatch(/"origin":""/);
        expect(initial).toMatch(/"model_name":""/);
    });
});

describe('분류 추가 항목', () => {
    /**
     * @scenario screen=category
     * @effects category_panel_draws_extra_fields_from_shop_set
     */
    it('분류 폼은 목록이 실은 항목 계약대로 입력칸을 그리고(없으면 구획째 숨김), 보기 패널은 적은 값만 이름과 함께 보인다', () => {
        const section = one(categoryForm, byId('form_extra_fields_section'));
        const cond = section.if ?? section.props?.if;
        expect(run(cond, { categories: { data: { extra_field_form: { fields: [] } } } })).toBe(false);
        expect(run(cond, { categories: { data: { extra_field_form: { fields: [{ key: 'season' }] } } } })).toBe(true);
        const input = one(section, (n) => n.name === 'MemberFieldInput');
        expect(input.props.name).toBe('{{field.name}}');
        // 서버 오류는 항목 경로(extra_fields.키)와 그 하위 경로를 모두 이 칸에 모은다
        expect(run(input.props.error, { field: { name: 'extra_fields.season' }, _local: { errors: { 'extra_fields.season': ['필수입니다'] } } })).toBe('필수입니다');
        expect(run(input.props.error, { field: { name: 'extra_fields.season' }, _local: { errors: { 'extra_fields.period.start': ['x'] } } })).toBe('');
        expect(run(input.props.disabled, { _global: { panelMode: 'edit' }, categories: { data: { abilities: { can_update: false } } }, _local: {} })).toBe(true);
        // 새 분류의 처음 값은 빈 묶음이다
        expect(JSON.stringify(categoryIndex)).toMatch(/"extra_fields":\{\}/);

        const view = one(categoryView, byId('section_extra_fields'));
        expect(run(view.if ?? view.props?.if, { _global: { selectedCategory: { extra_field_items: [] } } })).toBe(false);
        expect(run(view.if ?? view.props?.if, { _global: { selectedCategory: { extra_field_items: [{ key: 'season', label: '계절', display: '봄여름' }] } } })).toBe(true);
    });

    /**
     * @scenario screen=settings
     * @effects category_field_admin_uses_shop_category_set
     */
    it('상품 진열 탭의 항목 관리 표는 분류 집합 API 를 부르고, 탭에 있을 때만 받는다. 주문서 전용 구획 칸은 없다', () => {
        expect(JSON.stringify(productDisplayTab)).toContain('_category_fields_table');
        const source = (settingsPage as any).data_sources.find((d: Node) => d.id === 'categoryFieldDefs');
        expect(source.endpoint).toBe('/api/admin/field-sets/sirsoft-ecommerce.category/fields');
        expect(run(source.if, { query: { tab: 'product_display' }, _global: {} })).toBe(true);
        expect(run(source.if, { query: { tab: 'order_settings' }, _global: {} })).toBe(false);
        const calls = JSON.stringify([categoryFieldsTable, categoryFieldForm]);
        expect(calls).toContain('/api/admin/field-sets/sirsoft-ecommerce.category/fields');
        expect(calls).not.toContain('order_contact');
        expect(calls).not.toMatch(/group: f\.group/);
    });
});

describe('분류 담당 회원', () => {
    /**
     * @scenario screen=category
     * @effects category_panel_manager_picker_locked_without_full_scope
     */
    it('분류 폼의 담당 회원 칸은 회원 UUID 를 담고, 지정 권한이 없으면 잠기고 이유를 보이며, 보기 패널은 지정된 사람만 보인다', () => {
        const picker = one(categoryForm, byId('form_managers_taginput'));
        // 검색칸에 접근 이름이 있다(자리표시 글은 이름이 아니다)
        expect(picker.props['aria-label']).toBe('$t:sirsoft-ecommerce.admin.category.form.managers');
        expect(run(picker.props.value, { _local: { form: { manager_uuids: ['u-1'] } } })).toEqual(['u-1']);
        expect(run(picker.props.disabled, { categories: { data: { can_assign_managers: false } }, _local: {} })).toBe(true);
        expect(run(picker.props.disabled, { categories: { data: { can_assign_managers: true } }, _local: {} })).toBe(false);
        const locked = one(categoryForm, byId('form_managers_locked'));
        expect(run(locked.if ?? locked.props?.if, { categories: { data: { can_assign_managers: false } } })).toBe(true);
        // 검색은 검색어가 있을 때만 부른다
        const search = one(picker, (n) => n.handler === 'apiCall');
        expect(search.target ?? search.params?.target).toBe('/api/admin/users');
        expect(JSON.stringify(categoryIndex)).toMatch(/"manager_uuids":\[\]/);

        const view = one(categoryView, byId('section_managers'));
        expect(run(view.if ?? view.props?.if, { _global: { selectedCategory: { managers: [] } } })).toBe(false);
        expect(run(view.if ?? view.props?.if, { _global: { selectedCategory: { managers: [{ uuid: 'u-1', name: '가', email: 'a@example.test' }] } } })).toBe(true);
    });
});
