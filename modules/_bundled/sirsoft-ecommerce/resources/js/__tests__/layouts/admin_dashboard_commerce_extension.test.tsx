// e2e:allow 레이아웃 JSON 판독을 모양(actions 배열 첨자)에서 뜻(layoutShapeUtils.actionsOf)으로 옮긴 테스트 전용 리팩토링 — 대상 레이아웃·핸들러·런타임 동작은 바뀌지 않았고, 단언이 보는 명제도 동일하다 (U-SHAPEASSERT 판정 ⒜ · D67 ⓐ 미전환 잔여분 해소).
/**
 * 관리자 대시보드 이커머스 layout extension JSON 구조 검증 테스트
 *
 * @description
 * - quick_menu extension: 상품/주문/리뷰/쿠폰/배송 버튼 5개 + 슬롯/모드/priority
 * - commerce extension: 대시보드 「커머스」 탭(overlay — dashboard_tabs 탭 항목 + dashboard_extension_tab_content 본문)
 *   + data_sources 4개 + ExtensionBadge + 카드(오늘 배지 7종/판매 차트/최신 리뷰/미답변 문의)
 * - 데이터 바인딩 경로 (commerce_overview / commerce_sales_graph / commerce_recent_reviews / commerce_pending_inquiries)
 * - 다국어 키 (sirsoft-ecommerce.admin.dashboard.*)
 * - iteration 변수명 (item_var/index_var)
 */

import { describe, it, expect } from 'vitest';

import quickMenuExt from '../../../extensions/admin_dashboard_quick_menu.json';
import commerceExt from '../../../extensions/admin_dashboard_commerce.json';
import editorSpec from '../../../../editor-spec.json';
import { actionsOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

function findById(node: any, id: string): any | null {
    if (!node) return null;
    if (Array.isArray(node)) {
        for (const item of node) {
            const found = findById(item, id);
            if (found) return found;
        }
        return null;
    }
    if (typeof node !== 'object') return null;
    if (node.id === id) return node;
    for (const key of ['components', 'children', 'injections']) {
        if (node[key] && Array.isArray(node[key])) {
            const found = findById(node[key], id);
            if (found) return found;
        }
    }
    return null;
}

function findByName(node: any, name: string): any[] {
    const results: any[] = [];
    if (!node) return results;
    if (Array.isArray(node)) {
        for (const item of node) results.push(...findByName(item, name));
        return results;
    }
    if (typeof node !== 'object') return results;
    if (node.name === name) results.push(node);
    for (const key of ['components', 'children', 'injections']) {
        if (node[key] && Array.isArray(node[key])) {
            results.push(...findByName(node[key], name));
        }
    }
    return results;
}

function extractTKeys(node: any): string[] {
    const keys = new Set<string>();
    const walk = (n: any) => {
        if (!n) return;
        if (typeof n === 'string') {
            const m = n.match(/\$t:([a-zA-Z0-9._-]+)/g);
            if (m) m.forEach(k => keys.add(k.slice(3)));
            return;
        }
        if (Array.isArray(n)) {
            n.forEach(walk);
            return;
        }
        if (typeof n === 'object') {
            for (const k of Object.keys(n)) walk(n[k]);
        }
    };
    walk(node);
    return [...keys].sort();
}

describe('admin_dashboard_quick_menu.json - 이커머스 quick_menu 슬롯 주입', () => {
    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects quick_menu_extension_appends_before_board_with_priority_40
    it('extension_point / mode / priority 가 올바르다 (priority 40 = 게시판 50보다 앞)', () => {
        expect(quickMenuExt.extension_point).toBe('admin_dashboard_quick_menu');
        expect(quickMenuExt.mode).toBe('append');
        expect(quickMenuExt.priority).toBe(40);
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects quick_menu_product_button_visible_when_module_active, quick_menu_order_button_visible_when_module_active, quick_menu_review_button_visible_when_module_active, quick_menu_coupon_button_visible_when_module_active, quick_menu_shipping_button_visible_when_module_active
    it('상품/주문/리뷰/쿠폰/배송 버튼 5개를 주입한다', () => {
        expect(quickMenuExt.components).toHaveLength(5);
        const ids = quickMenuExt.components.map((c: any) => c.id);
        expect(ids).toEqual([
            'qm_ecommerce_products',
            'qm_ecommerce_orders',
            'qm_ecommerce_reviews',
            'qm_ecommerce_coupons',
            'qm_ecommerce_shipping',
        ]);
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects quick_menu_buttons_link_to_ecommerce_admin_routes
    it('각 버튼은 올바른 href 를 가진다', () => {
        expect(findById(quickMenuExt as any, 'qm_ecommerce_products').props.href).toBe('/admin/ecommerce/products');
        expect(findById(quickMenuExt as any, 'qm_ecommerce_orders').props.href).toBe('/admin/ecommerce/orders');
        expect(findById(quickMenuExt as any, 'qm_ecommerce_reviews').props.href).toBe('/admin/ecommerce/reviews');
        expect(findById(quickMenuExt as any, 'qm_ecommerce_coupons').props.href).toBe('/admin/ecommerce/promotion-coupons');
        expect(findById(quickMenuExt as any, 'qm_ecommerce_shipping').props.href).toBe('/admin/ecommerce/shipping-policies');
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects quick_menu_buttons_render_icon_and_label
    it('각 버튼은 Icon + Span 자식을 가진다', () => {
        for (const btnId of ['qm_ecommerce_products', 'qm_ecommerce_orders', 'qm_ecommerce_reviews', 'qm_ecommerce_coupons', 'qm_ecommerce_shipping']) {
            const btn = findById(quickMenuExt as any, btnId);
            expect(findByName(btn, 'Icon')).toHaveLength(1);
            expect(findByName(btn, 'Span')).toHaveLength(1);
        }
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects dashboard_extension_lang_keys_use_ecommerce_namespace
    it('다국어 키는 sirsoft-ecommerce 네임스페이스를 사용한다', () => {
        const tKeys = extractTKeys(quickMenuExt);
        expect(tKeys).toContain('sirsoft-ecommerce.admin.dashboard.quick_menu.products');
        expect(tKeys).toContain('sirsoft-ecommerce.admin.dashboard.quick_menu.shipping');
    });
});

describe('admin_dashboard_commerce.json - 대시보드 「커머스」 탭 주입', () => {
    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects commerce_section_visible_when_module_active
    it('대시보드 레이아웃에 overlay 로 붙고(옛 확장 지점은 쓰지 않는다) priority 가 올바르다', () => {
        const ext = commerceExt as any;
        expect(ext.target_layout).toBe('admin_dashboard');
        expect(ext.extension_point).toBeUndefined();
        expect(ext.priority).toBe(100);
        expect(ext.injections.map((i: any) => [i.target_id, i.position])).toEqual([
            ['dashboard_tabs', 'inject_props'],
            ['dashboard_extension_tab_content', 'append_child'],
        ]);
    });

    // @scenario module_state=active, user_role=admin_without_dashboard_permission, data_state=has_orders
    // @effects commerce_tab_item_hidden_without_dashboard_permission
    it('탭 목록에 「커머스」 탭을 덧붙이고, 대시보드 API 권한이 없으면 숨긴다', () => {
        const tabsInject = (commerceExt as any).injections.find((i: any) => i.target_id === 'dashboard_tabs');
        const items = tabsInject.props.tabs._append;
        expect(items).toHaveLength(1);
        const item = items[0];
        expect(item.id).toBe('commerce');
        // 바로가기 탭은 주소로 가지 않고 구역으로 스크롤한다
        expect(item.href).toBeUndefined();
        expect(item.label).toBe('$t:sirsoft-ecommerce.admin.dashboard.tab_label');
        expect(item.if).toContain("'sirsoft-ecommerce.dashboard.view'");

        // 탭 조건식을 권한 목록 두 모양(문자열·객체)으로 평가해 본다
        // eslint-disable-next-line no-new-func
        const evalIf = (current_user: any) => new Function('current_user', `return (${item.if.slice(2, -2)});`)(current_user);
        expect(evalIf({ data: { permissions: ['sirsoft-ecommerce.dashboard.view'] } })).toBe(true);
        expect(evalIf({ data: { permissions: [{ identifier: 'sirsoft-ecommerce.dashboard.view' }] } })).toBe(true);
        expect(evalIf({ data: { permissions: ['core.users.read'] } })).toBe(false);
        expect(evalIf(undefined)).toBe(false);
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects commerce_section_always_visible_with_scroll_id
    it('구역은 확장 구역 자리에 붙고 늘 보이며(스크롤 대상 DOM id), 같은 권한을 요구한다', () => {
        const bodyInject = (commerceExt as any).injections.find((i: any) => i.target_id === 'dashboard_extension_tab_content');
        expect(bodyInject.components).toHaveLength(1);
        const body = bodyInject.components[0];
        expect(body.id).toBe('ext_commerce_tab_content');
        expect(body.if).toBeUndefined();
        expect(body.props.id).toBe('dashboard_section_commerce');
        expect(body.permissions).toEqual(['sirsoft-ecommerce.dashboard.view']);
        // 기존 구역이 그대로 본문 아래에 있다
        expect(findById(body, 'commerce_section_wrapper')).not.toBeNull();
    });

    // @scenario module_state=active, user_role=admin_without_dashboard_permission, data_state=has_orders
    // @effects commerce_data_sources_suppress_403_without_permission
    it('네 데이터소스는 권한이 없을 때의 403 을 토스트 없이 삼킨다', () => {
        for (const ds of (commerceExt as any).data_sources) {
            expect(ds.errorHandling?.['403'], ds.id).toEqual({ handler: 'suppress' });
        }
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects commerce_extension_declares_four_dashboard_data_sources
    it('data_sources 7개(기존 5개 + 등급 산정 예정·쿠폰 현황)를 정의한다', () => {
        expect(commerceExt.data_sources).toHaveLength(7);
        const ids = commerceExt.data_sources.map((d: any) => d.id);
        expect(ids).toEqual([
            'commerce_overview',
            'commerce_sales_graph',
            'commerce_recent_reviews',
            'commerce_pending_inquiries',
            // 회원 등급 카드 — 등급 목록 API 를 그대로 쓴다
            'commerce_member_grades',
            'commerce_grade_schedule',
            'commerce_coupon_summary',
        ]);
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects commerce_data_sources_call_module_dashboard_endpoints
    it('각 data_source 는 모듈 API 엔드포인트를 호출한다', () => {
        const endpoints = commerceExt.data_sources.map((d: any) => d.endpoint);
        expect(endpoints).toEqual([
            '/api/modules/sirsoft-ecommerce/admin/dashboard/overview',
            '/api/modules/sirsoft-ecommerce/admin/dashboard/sales-graph',
            '/api/modules/sirsoft-ecommerce/admin/dashboard/recent-reviews',
            '/api/modules/sirsoft-ecommerce/admin/dashboard/pending-inquiries',
            '/api/modules/sirsoft-ecommerce/admin/member-grades',
            '/api/modules/sirsoft-ecommerce/admin/member-grades/schedule',
            '/api/modules/sirsoft-ecommerce/admin/promotion-coupons/summary',
        ]);
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects commerce_data_sources_require_auth_and_declare_fallback
    it('각 data_source 는 auth_required=true 와 fallback 을 가진다', () => {
        for (const ds of commerceExt.data_sources) {
            expect(ds.auth_required).toBe(true);
            expect(ds.method).toBe('GET');
            expect(ds.fallback).toBeDefined();
        }
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects extension_badge_visible_when_module_active
    it('commerce_section_wrapper 안에 ExtensionBadge 를 주입한다', () => {
        const wrapper = findById(commerceExt as any, 'commerce_section_wrapper');
        expect(wrapper).not.toBeNull();
        const badges = findByName(wrapper, 'ExtensionBadge');
        expect(badges).toHaveLength(1);
        expect(badges[0].props.type).toBe('module');
        expect(badges[0].props.identifier).toBe('sirsoft-ecommerce');
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects commerce_section_renders_four_cards
    it('카드(오늘 배지/판매 차트/최신 리뷰/미답변 문의) 가 존재한다', () => {
        expect(findById(commerceExt as any, 'commerce_today_summary')).not.toBeNull();
        expect(findById(commerceExt as any, 'sales_graph_card')).not.toBeNull();
        expect(findById(commerceExt as any, 'latest_reviews_card')).not.toBeNull();
        expect(findById(commerceExt as any, 'pending_inquiries_card')).not.toBeNull();
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects today_order_status_badges_reflect_overview_api
    it('오늘 주문 배지 7종이 commerce_overview 응답을 바인딩한다', () => {
        const statuses = ['pending_payment', 'payment_complete', 'preparing', 'shipping_ready', 'shipping', 'cancellations', 'returns'];
        for (const s of statuses) {
            const badge = findById(commerceExt as any, `today_${s}_badge`);
            expect(badge, `today_${s}_badge 누락`).not.toBeNull();
            expect(badge.text).toContain(`commerce_overview?.data?.${s}`);
        }
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects today_order_status_badge_click_navigates_to_filtered_order_list
    it('오늘 주문 배지는 클릭 시 상태 + 오늘 날짜로 필터된 주문 목록으로 이동한다', () => {
        // 배지는 "오늘" 기준이므로 상태 필터뿐 아니라 ordered_at 날짜 필터(오늘)도 포함해야 한다.
        // 날짜는 하드코딩이 아니라 클릭 시점의 오늘로 동적 평가되어야 한다 (엔진 Date 표현식).
        const statusFilter: Record<string, string> = {
            today_pending_payment_badge: 'order_status[]=pending_payment',
            today_payment_complete_badge: 'order_status[]=payment_complete',
            today_preparing_badge: 'order_status[]=preparing',
            today_shipping_ready_badge: 'order_status[]=shipping_ready',
            today_shipping_badge: 'order_status[]=shipping',
            today_cancellations_badge: 'order_status[]=cancelled',
            // 반품 배지는 반품 완료 신청서가 있는 주문 수 — 링크도 같은 조건으로 연다(배지 = 목록 건수, 7.1.0 결정)
            today_returns_badge: 'claim_return_statuses[]=completed',
        };
        // 하드코딩 날짜(YYYY-MM-DD 리터럴) 금지 — 동적 표현식만 허용
        const HARDCODED_DATE = /start_date=\d{4}-\d{2}-\d{2}/;
        for (const [id, filter] of Object.entries(statusFilter)) {
            const badge = findById(commerceExt as any, id);
            const click = (badge.actions ?? []).find((a: any) => a.type === 'click' && a.handler === 'navigate');
            expect(click, `${id} navigate 액션 누락`).toBeDefined();
            // 배지는 링크다 — 주소는 href 에 있고 navigate 는 path 없이 그 href 로 간다
            expect(badge.name).toBe('A');
            expect(click.params?.path).toBeUndefined();
            const path: string = badge.props.href;
            expect(path).toContain('/admin/ecommerce/orders');
            expect(path).toContain(filter);
            // 오늘 날짜 필터(동적 표현식) 포함
            expect(path).toContain('date_type=ordered_at');
            // 「오늘」은 배지가 센 하루와 같은 사이트 표준시 날짜 — 값 자체는 admin-dashboard-commerce-today-link.test.ts 가 평가해 잠근다
            const siteToday = "{{new Date().toLocaleDateString('sv-SE', { timeZone: _global.settings?.general?.timezone || undefined })}}";
            expect(path).toContain(`start_date=${siteToday}`);
            expect(path).toContain(`end_date=${siteToday}`);
            // 하드코딩 날짜 금지
            expect(path).not.toMatch(HARDCODED_DATE);
            expect(badge.props.className).toContain('cursor-pointer');
        }
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_previous_week
    // @effects total_quantity_displays_sum_of_7_days, total_sales_displays_sum_of_7_days
    it('총 판매수량/매출 값은 commerce_sales_graph 응답을 바인딩한다', () => {
        expect(findById(commerceExt as any, 'total_quantity_value').text).toContain('commerce_sales_graph?.data?.total_quantity');
        expect(findById(commerceExt as any, 'total_sales_value').text).toContain('commerce_sales_graph?.data?.total_sales');
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=no_previous_week
    // @effects sales_change_rate_dash_when_previous_week_empty
    it('변화율은 데이터 부족 시 — 폴백을 가진다', () => {
        const qtyChange = findById(commerceExt as any, 'total_quantity_change');
        expect(qtyChange.text).toContain("'—'");
        expect(qtyChange.text).toContain('quantity_change');
        const salesChange = findById(commerceExt as any, 'total_sales_change');
        expect(salesChange.text).toContain("'—'");
        expect(salesChange.text).toContain('sales_change');
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects sales_graph_chart_renders_7_days_from_sales_graph_api
    it('BarChart 는 commerce_sales_graph.days 를 변환하여 labels/datasets 을 생성한다', () => {
        const chart = findById(commerceExt as any, 'sales_graph_chart');
        expect(chart.name).toBe('BarChart');
        expect(chart.props.labels).toContain('commerce_sales_graph?.data?.days');
        expect(chart.props.datasets).toContain('sales_quantity');
        expect(chart.props.datasets).toContain('sales_amount');
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_reviews
    // @effects latest_reviews_card_renders_recent_reviews_api_items
    it('최신 리뷰 항목(latest_review_item)에 iteration 이 정의된다', () => {
        // iteration 은 리스트 컨테이너가 아니라 반복 항목 노드에 있고, 항목 id 는
        // index_var 를 붙인 형태(latest_review_item_{{i}})다.
        const list = findById(commerceExt as any, 'latest_reviews_list');
        expect(list.iteration).toBeUndefined();
        const item = findById(commerceExt as any, 'latest_review_item_{{i}}');
        expect(item.iteration).toBeDefined();
        expect(item.iteration.source).toBe('commerce_recent_reviews?.data');
        expect(item.iteration.item_var).toBe('review');
        expect(item.iteration.index_var).toBe('i');
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_inquiries
    // @effects pending_inquiries_card_renders_pending_inquiries_api_items
    it('미답변 문의 항목(pending_inquiry_item)에 iteration 이 정의된다', () => {
        const list = findById(commerceExt as any, 'pending_inquiries_list');
        expect(list.iteration).toBeUndefined();
        const item = findById(commerceExt as any, 'pending_inquiry_item_{{i}}');
        expect(item.iteration).toBeDefined();
        expect(item.iteration.source).toBe('commerce_pending_inquiries?.data?.items');
        expect(item.iteration.item_var).toBe('inquiry');
        expect(item.iteration.index_var).toBe('i');
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=no_reviews
    // @effects latest_reviews_card_empty_state_when_no_reviews, pending_inquiries_card_empty_state_when_no_inquiries
    it('빈 상태 메시지는 받은 뒤 length === 0 일 때만 노출된다(받는 중에는 숨김)', () => {
        expect(findById(commerceExt as any, 'latest_reviews_empty').if).toBe('{{commerce_recent_reviews !== undefined && ((commerce_recent_reviews?.data ?? []).length === 0)}}');
        expect(findById(commerceExt as any, 'pending_inquiries_empty').if).toBe('{{commerce_pending_inquiries !== undefined && ((commerce_pending_inquiries?.data?.items ?? []).length === 0)}}');
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_reviews
    // @effects latest_reviews_view_all_links_to_review_admin
    it('리뷰 "전체 보기" 링크가 실제 라우트를 사용한다', () => {
        expect(findById(commerceExt as any, 'latest_reviews_view_all').props.href).toBe('/admin/ecommerce/reviews');
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_inquiries
    // @effects pending_inquiries_link_to_board_post_via_board_slug
    it('미답변 문의는 게시판 모듈 Post 로 관리되므로 board_slug 기반 게시판 경로로 연결된다', () => {
        // 상품 문의는 게시판 Post(inquirable). 관리자 화면은 지정 게시판의 글 상세에서 본다.
        const viewAll = findById(commerceExt as any, 'pending_inquiries_view_all');
        expect(viewAll.props.href).toBe('/admin/board/{{commerce_pending_inquiries?.data?.board_slug}}');
        // board_slug 미설정 시 링크 미노출
        expect(viewAll.if).toBe('{{!!commerce_pending_inquiries?.data?.board_slug}}');

        const item = findById(commerceExt as any, 'pending_inquiry_item_{{i}}');
        const click = actionsOf(item).find((a: any) => a.type === 'click' && a.handler === 'navigate');
        // 문의 행은 링크다 — 주소는 href, navigate 는 path 없이 그 href 로
        expect(item.name).toBe('A');
        expect(item.props.href).toBe('/admin/board/{{commerce_pending_inquiries?.data?.board_slug}}/post/{{inquiry?.inquirable_id}}');
        expect(click.params?.path).toBeUndefined();
    });

    // @scenario module_state=active, board_module_state=inactive, user_role=admin_with_dashboard_permission, data_state=has_inquiries
    // @effects pending_inquiries_card_hidden_when_board_module_inactive
    it('게시판 모듈이 꺼지면 미답변 문의를 부르지 않고 카드도 숨긴다', () => {
        // 상품 문의는 게시판 글이다 — 게시판(선택 연동)이 꺼진 사이트에는 갈 화면이 없다.
        const guard = "_global.activeModules?.includes('sirsoft-board') ?? true";
        const ds = commerceExt.data_sources.find((d: any) => d.id === 'commerce_pending_inquiries') as any;
        expect(ds.if).toBe(`{{${guard}}}`);

        const card = findById(commerceExt as any, 'pending_inquiries_card');
        // 활성 목록이 없는 옛 코어에서는 서버가 내려 준 board_active 로 가른다
        expect(card.if).toBe(`{{(${guard}) && commerce_pending_inquiries !== undefined && commerce_pending_inquiries?.data?.board_active !== false}}`);

        const visible = (scope: Record<string, unknown>) => {
            const body = card.if.slice(2, -2);
            // eslint-disable-next-line no-new-func
            return new Function('_global', 'commerce_pending_inquiries', `return (${body});`)(
                scope._global,
                scope.commerce_pending_inquiries,
            );
        };
        // 받는 중(undefined)에는 그리지 않는다 — 게시판이 꺼진 상점에서 카드가 보였다가 사라졌다
        expect(visible({ _global: { activeModules: ['sirsoft-board'] }, commerce_pending_inquiries: undefined })).toBe(false);
        expect(visible({ _global: { activeModules: ['sirsoft-board'] }, commerce_pending_inquiries: { data: { board_active: true } } })).toBe(true);
        expect(visible({ _global: { activeModules: ['sirsoft-ecommerce'] }, commerce_pending_inquiries: undefined })).toBe(false);
        expect(visible({ _global: {}, commerce_pending_inquiries: { data: { board_active: true } } })).toBe(true);
        expect(visible({ _global: {}, commerce_pending_inquiries: { data: { board_active: false } } })).toBe(false);
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects sales_graph_chart_plots_amount_on_secondary_axis
    it('판매 차트는 매출액 데이터셋을 보조 Y축(y1)으로 지정해 수량과 분리 표시한다', () => {
        // 판매수량(0~수십)과 매출액(수백만)을 단일 축에 그리면 수량 막대가 묻힌다.
        const chart = findById(commerceExt as any, 'sales_graph_chart');
        expect(chart.props.datasets).toContain("yAxisID: 'y'");
        expect(chart.props.datasets).toContain("yAxisID: 'y1'");
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects dashboard_cards_share_equal_height
    it('3 카드(sales_graph_card / latest_reviews_card / pending_inquiries_card) 가 h-full 로 동일 높이를 보장한다', () => {
        for (const id of ['sales_graph_card', 'latest_reviews_card', 'pending_inquiries_card']) {
            const card = findById(commerceExt as any, id);
            expect(card.props.className, `${id} 에 h-full 누락`).toContain('h-full');
        }
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects dashboard_cards_use_slate_tone
    it('카드는 회색톤(bg-slate-100 dark:bg-slate-800) 스타일을 사용한다', () => {
        for (const id of ['sales_graph_card', 'latest_reviews_card', 'pending_inquiries_card']) {
            const card = findById(commerceExt as any, id);
            expect(card.props.className).toContain('bg-slate-100');
            expect(card.props.className).toContain('dark:bg-slate-800');
        }
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=no_orders
    // @effects sales_graph_updated_at_caption_hidden_when_no_aggregated_rows
    it('갱신 시각 캡션은 updated_at_display 가 있을 때만 노출된다', () => {
        const caption = findById(commerceExt as any, 'sales_graph_updated_at_caption');
        expect(caption).not.toBeNull();
        expect(caption.if).toBe('{{!!commerce_sales_graph?.data?.updated_at_display}}');
    });

    // @scenario module_state=active, user_role=admin_with_dashboard_permission, data_state=has_orders
    // @effects dashboard_extension_lang_keys_use_ecommerce_namespace
    it('모든 다국어 키는 sirsoft-ecommerce 네임스페이스 또는 코어 공용 키를 사용한다', () => {
        const tKeys = extractTKeys(commerceExt);
        for (const key of tKeys) {
            const ok =
                key.startsWith('sirsoft-ecommerce.') ||
                key === 'admin.dashboard.stats.today';
            expect(ok, `다국어 키 형식 위반: ${key}`).toBe(true);
        }
    });
});

describe('admin_dashboard_commerce.json - 등급·쿠폰 카드 줄', () => {
    const CARDS: Record<string, { permission: string; source: string }> = {
        member_grades_card: { permission: 'sirsoft-ecommerce.member-grades.read', source: 'commerce_member_grades' },
        grade_schedule_card: { permission: 'sirsoft-ecommerce.member-grades.read', source: 'commerce_grade_schedule' },
        coupon_status_card: { permission: 'sirsoft-ecommerce.promotion-coupon.read', source: 'commerce_coupon_summary' },
    };
    const run = (expr: string, ctx: Record<string, unknown>) =>
        // eslint-disable-next-line no-new-func
        new Function(...Object.keys(ctx), `return (${expr.slice(2, -2)});`)(...Object.values(ctx));

    // @scenario card=both, viewer=layout_editor
    // @effects dashboard_cards_visible_in_layout_editor
    it('카드 노드에 화면 조건식이 없고 권한은 서버가 거른다 — 편집기에서 사라지지 않는다', () => {
        for (const [id, { permission }] of Object.entries(CARDS)) {
            const card = findById(commerceExt as any, id);
            expect(card, id).not.toBeNull();
            expect(card.if, id).toBeUndefined();
            expect(card.permissions, id).toEqual([permission]);
        }
    });

    // @scenario card=both, viewer=layout_editor
    // @effects dashboard_cards_have_editor_samples
    it('카드마다 편집기 표본이 있고, 카드가 읽는 값이 채워져 있다', () => {
        const samples = (editorSpec as any).sampleData.byDataSourceId;
        for (const { source } of Object.values(CARDS)) expect(samples[source]?.data, source).toBeTruthy();
        expect(samples.commerce_member_grades.data.data.length).toBeGreaterThan(0);
        expect(samples.commerce_grade_schedule.data.forecast).toMatchObject({ promoted: expect.any(Number), demoted: expect.any(Number) });
        expect(samples.commerce_coupon_summary.data.running_out.length).toBeGreaterThan(0);
    });

    // @scenario card=both, viewer=with_permission
    // @effects dashboard_card_row_fills_when_card_missing
    it('세 카드는 폭을 나눠 갖는 한 줄에 놓이고, 비면 줄이 사라진다', () => {
        const row = findById(commerceExt as any, 'commerce_member_row');
        expect(row.children.map((c: any) => c.id)).toEqual(Object.keys(CARDS));
        expect(row.props.className).toContain('ecommerce:flex-wrap');
        expect(row.props.className).toContain('ecommerce:empty:hidden');
        // 흐림 감싸개가 카드의 min-w-0 을 물려받지 않는다 — 줄에서 주지 않으면 긴 쿠폰 이름이 카드를 다음 줄로 밀어낸다
        expect(row.props.className).toContain('ecommerce:*:min-w-0');
        // 구간별로는 달라지는 값만 덧붙인다 — 격자 칸을 다 차지해야 한 줄이 된다
        expect(row.responsive.tablet.classMerge).toContain('ecommerce:col-span-2');
        expect(row.responsive.desktop.classMerge).toContain('ecommerce:col-span-4');
        for (const card of row.children) {
            expect(card.props.className, card.id).toContain('ecommerce:flex-1');
            expect(card.responsive['768-'].classMerge, card.id).toBe('ecommerce:p-6 ecommerce:rounded-2xl');
        }
    });

    // @scenario card=grade_schedule, viewer=with_permission
    // @effects grade_schedule_unknown_forecast_is_not_zero
    it('예정 인원을 아직 세지 않았으면 0명이 아니라 「—」 와 안내를 보인다', () => {
        const value = findById(commerceExt as any, 'grade_schedule_promoted').children[1].text;
        const $t = (_k: string, p: any) => `${p.count}명`;
        expect(run(value, { commerce_grade_schedule: { data: { forecast: null } }, $t })).toBe('—');
        expect(run(value, { commerce_grade_schedule: { data: { forecast: { promoted: 0 } } }, $t })).toBe('0명');
        expect(run(value, { commerce_grade_schedule: { data: { forecast: { promoted: 1234 } } }, $t })).toBe('1,234명');
        const note = findById(commerceExt as any, 'grade_schedule_not_counted').if;
        expect(run(note, { _global: {}, commerce_grade_schedule: { data: { next_evaluation_date: '2027-01-01', forecast: null } } })).toBe(true);
        expect(run(note, { _global: {}, commerce_grade_schedule: { data: { next_evaluation_date: '2027-01-01', forecast: { promoted: 0 } } } })).toBe(false);
        expect(run(note, { _global: {}, commerce_grade_schedule: { data: { next_evaluation_date: null, forecast: null } } })).toBe(false);
    });

    // @scenario card=both, viewer=with_permission
    // @effects dashboard_card_failure_shows_retry
    it('새 카드는 받기에 실패하면 오류와 [다시 시도]를 보이고, 그때 값 목록은 숨긴다', () => {
        for (const [id, flag] of [['grade_schedule_card', 'ecommerceGradeScheduleFailed'], ['coupon_status_card', 'ecommerceCouponSummaryFailed']]) {
            expect(run(findById(commerceExt as any, `${id}_error`).if, { _global: { [flag]: true } })).toBe(true);
            expect(run(findById(commerceExt as any, `${id}_error`).if, { _global: {} })).toBe(false);
            expect(run(findById(commerceExt as any, `${id}_list`).if, { _global: { [flag]: true } })).toBe(false);
            const ds = (commerceExt as any).data_sources.find((d: any) => d.id === CARDS[id].source);
            expect(JSON.stringify(ds.errorHandling.default)).toContain(flag);
            expect(JSON.stringify(findById(commerceExt as any, `${id}_retry`).actions)).toContain(CARDS[id].source);
        }
    });
});
