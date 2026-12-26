/**
 * @file admin-personal-payment-connected-screens.test.ts
 * @description 개인결제와 이어지는 관리자 화면 세 곳을 잰다 — 쇼핑몰 설정 「개인결제」 카드(D11),
 * 원 주문 상세의 [개인결제 만들기]·「추가 결제」 구역·주문 취소 창 안내 줄(S14·S15·S23), 대시보드 개인결제 계열·오늘 배지(D6).
 *
 * 후보 거르기·모두 선택/해제·빼기는 굽힌 JSON 의 식을 실제로 평가해 결과 배열을 대조한다.
 *
 * @vitest-environment node
 */

import { describe, it, expect } from 'vitest';
import { asArray, actionsOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';
import { dataBindingEngine } from '@core/template-engine/DataBindingEngine';
import settingsLayout from '../../../layouts/admin/admin_ecommerce_settings.json';
import tabOrderSettings from '../../../layouts/admin/partials/admin_ecommerce_settings/_tab_order_settings.json';
import tabPersonalPayment from '../../../layouts/admin/partials/admin_ecommerce_settings/_tab_personal_payment.json';
import ppCard from '../../../layouts/admin/partials/admin_ecommerce_settings/_personal_payment_settings_card.json';
import orderDetail from '../../../layouts/admin/admin_ecommerce_order_detail.json';
import ppSection from '../../../layouts/admin/partials/admin_ecommerce_order_detail/_partial_personal_payments.json';
import cancelModal from '../../../layouts/admin/partials/admin_ecommerce_order_detail/_modal_cancel_order.json';
import dashboard from '../../../extensions/admin_dashboard_commerce.json';

type AnyNode = Record<string, any>;

/** 트리에서 조건에 맞는 노드를 모두 모은다. */
function findAll(node: unknown, pred: (n: AnyNode) => boolean, out: AnyNode[] = []): AnyNode[] {
    if (Array.isArray(node)) {
        node.forEach((c) => findAll(c, pred, out));
        return out;
    }
    if (!node || typeof node !== 'object') return out;
    const n = node as AnyNode;
    if (pred(n)) out.push(n);
    for (const v of Object.values(n)) findAll(v, pred, out);
    return out;
}

const byRef = (root: unknown, ref: string) => findAll(root, (n) => n.data_ref === ref || n.id === ref || n.props?.['data-ref'] === ref)[0];

/** `{{ … }}` 식을 주어진 이름들로 평가한다. */
function evalExpr(expr: string, scope: Record<string, unknown>): any {
    const body = expr.trim().replace(/^\{\{/, '').replace(/\}\}$/, '');
    const names = Object.keys(scope);
    // eslint-disable-next-line no-new-func
    return new Function(...names, `return (${body});`)(...names.map((k) => scope[k]));
}

const computed = (settingsLayout as AnyNode).computed as Record<string, string>;

const methods = [
    { id: 'card', is_active: true, customer_selectable: true },
    { id: 'vbank', is_active: false, customer_selectable: true },
    { id: 'mileage', is_active: true, customer_selectable: false },
    { id: 'deposit', is_active: true },
    { id: 'gone', is_active: true, _orphaned: true },
    { id: 'tosspay', is_active: true, customer_selectable: true },
];

const local = (ids: string[]) => ({ form: { order_settings: { payment_methods: methods, personal_payment: { payment_methods: ids, default_expire_days: 10 } } } });

describe('쇼핑몰 설정 — 개인결제 카드', () => {
    /**
     * 실제 바인딩 엔진으로 평가한다 — 정규식 리터럴처럼 엔진이 못 읽는 식은 화면에서 조용히 사라진다(new Function 평가로는 잡히지 않는다).
     *
     * @scenario surface=settings_card
     * @effects settings_card_item_error_renders_with_engine
     */
    it('수단별 저장 오류(…payment_methods.N)는 엔진이 평가해 카드 아래에 보인다', () => {
        const node = findAll(ppCard, (n) => n.props?.['data-testid'] === 'pp-method-item-error')[0];
        expect(node).toBeTruthy();
        const scope = { _local: { errors: { 'order_settings.personal_payment.payment_methods.1': ['개인결제에 쓸 수 없는 결제수단입니다. (point)'] } } };
        const evalEngine = (expr: string, ctx: Record<string, unknown>) => dataBindingEngine.evaluateExpression(expr.replace(/^\{\{/, '').replace(/\}\}$/, ''), ctx);
        expect(evalEngine(node.if, scope)).toBe(true);
        expect(evalEngine(node.if, { _local: { errors: { 'order_settings.bank_accounts': ['x'] } } })).toBe(false);
        expect(String(evalEngine(node.text, scope))).toContain('point');
    });

    /**
     * 주문설정 탭이 길어져 개인결제 카드를 「개인결제」 탭으로 옮겼다(2026-12-21). 탭 줄에서 주문설정 바로 뒤에 서고,
     * 저장은 값의 자리(order_settings.personal_payment)대로 주문설정과 같은 몸통으로 보낸다.
     *
     * @scenario surface=settings_card
     * @effects settings_card_sits_below_payment_methods
     */
    it('개인결제 탭(주문설정 바로 뒤)에 조각으로 들어가고 주문설정 탭에는 없다', () => {
        const tabs = findAll(settingsLayout, (n) => n.name === 'TabNavigation')[0].props.tabs as AnyNode[];
        const ids = tabs.map((t) => t.id);
        expect(ids[ids.indexOf('order_settings') + 1]).toBe('personal_payment');
        expect(tabs.find((t) => t.id === 'personal_payment')!.label).toBe('$t:sirsoft-ecommerce.admin.settings.tabs.personal_payment');
        const tabRoot = tabPersonalPayment as AnyNode;
        expect(evalExpr(tabRoot.if, { _global: {}, query: { tab: 'personal_payment' } })).toBe(true);
        expect(evalExpr(tabRoot.if, { _global: {}, query: { tab: 'order_settings' } })).toBe(false);
        expect(tabRoot.children.map((c: AnyNode) => c.partial)).toEqual(['_personal_payment_settings_card.json']);
        expect(JSON.stringify(tabOrderSettings)).not.toContain('_personal_payment_settings_card');
        // 스크롤 대상 id 와 data-ref 를 함께 갖는다.
        expect((ppCard as AnyNode).props?.id).toBe('personal_payment_card');
        expect(JSON.stringify(ppCard)).toContain('"personal_payment_card"');
    });

    /**
     * @scenario surface=settings_card
     * @effects settings_card_sits_below_payment_methods
     */
    it('개인결제 탭 저장은 주문설정과 같은 몸통(_tab: order_settings)으로 보낸다', () => {
        const save = findAll(settingsLayout, (n) => n.handler === 'apiCall' && String(n.target ?? n.params?.target ?? '').includes('/admin/settings'))[0];
        const bodyExpr = save.params.body as string;
        const form = { order_settings: { personal_payment: { payment_methods: ['card'], default_expire_days: 7 }, payment_methods: methods }, inquiry: { x: 1 } };
        const body = dataBindingEngine.evaluateExpression(bodyExpr.replace(/^\{\{/, '').replace(/\}\}$/, ''), { _global: { activeEcommerceSettingsTab: 'personal_payment' }, _local: { form }, query: {}, _computed: {}, settings: {} });
        expect(body).toEqual({ _tab: 'order_settings', order_settings: form.order_settings, inquiry: form.inquiry });
    });

    /**
     * @scenario surface=settings_card
     * @effects settings_card_lists_customer_selectable_methods
     */
    it('후보는 주문 결제수단 순서 그대로, 고객 선택 가능한 수단만(마일리지·예치금·연결 끊김 제외)', () => {
        const rows = evalExpr(computed.personalPaymentCandidates, { _local: local([]) });
        expect(rows.map((m: AnyNode) => m.id)).toEqual(['card', 'vbank', 'tosspay']);
    });

    /**
     * @scenario surface=settings_card
     * @effects settings_card_orphans_removable
     */
    it('목록에 없거나 연결 끊긴 저장 id 는 연결 끊김 줄로 모이고 [빼기]가 그 id 만 지운다', () => {
        const orphans = evalExpr(computed.personalPaymentOrphanIds, { _local: local(['card', 'gone', 'removed_plugin']) });
        expect(orphans).toEqual(['gone', 'removed_plugin']);
        const removeBtn = findAll(ppCard, (n) => n.props?.['data-testid'] === "{{'pp-method-remove-' + $ppOrphanId}}")[0];
        const expr = actionsOf(removeBtn)[0].params['form.order_settings.personal_payment'];
        const next = evalExpr(expr, { _local: local(['card', 'gone']), $ppOrphanId: 'gone' });
        expect(next).toEqual({ payment_methods: ['card'], default_expire_days: 10 });
    });

    /**
     * @scenario surface=settings_card
     * @effects settings_card_select_all_none
     */
    it('[모두 선택]은 켜진 후보만 더하고, [모두 해제]는 켜진 후보만 빼서 꺼진 수단 저장값을 남긴다', () => {
        const candidates = evalExpr(computed.personalPaymentCandidates, { _local: local([]) });
        const all = actionsOf(byRef(ppCard, 'personal_payment_select_all'))[0].params['form.order_settings.personal_payment'];
        const none = actionsOf(byRef(ppCard, 'personal_payment_select_none'))[0].params['form.order_settings.personal_payment'];
        const selected = evalExpr(all, { _local: local(['vbank']), _computed: { personalPaymentCandidates: candidates } });
        expect(selected.payment_methods.sort()).toEqual(['card', 'tosspay', 'vbank']);
        const cleared = evalExpr(none, { _local: local(['card', 'vbank', 'tosspay']), _computed: { personalPaymentCandidates: candidates } });
        expect(cleared.payment_methods).toEqual(['vbank']);
        expect(cleared.default_expire_days).toBe(10);
    });

    /**
     * @scenario surface=settings_card
     * @effects settings_card_inactive_rows_locked
     */
    it('꺼진 수단 줄은 체크박스가 잠기고 배지로 이유를 말한다, 읽기 전용이면 모두 잠긴다', () => {
        const checkbox = findAll(ppCard, (n) => n.name === 'Input' && n.props?.type === 'checkbox')[0];
        expect(checkbox.props.disabled).toBe('{{_computed.isReadOnly || !$ppMethod.is_active}}');
        const badge = findAll(ppCard, (n) => typeof n.props?.['data-testid'] === 'string' && n.props['data-testid'].includes('pp-method-inactive-badge'))[0];
        expect(badge.if).toBe('{{!$ppMethod.is_active}}');
        // 체크하면 저장 검증이 함께 요구하는 기본 유효 기간을 채워 싣는다.
        const next = evalExpr(actionsOf(checkbox)[0].params['form.order_settings.personal_payment'], {
            _local: { form: { order_settings: { payment_methods: methods } } },
            $event: { target: { checked: true } },
            $ppMethod: { id: 'card' },
        });
        expect(next).toEqual({ default_expire_days: 7, payment_methods: ['card'] });
    });

    /**
     * @scenario surface=settings_card
     * @effects settings_card_errors_and_expire_days
     */
    it('기본 유효 기간 칸(1~90)이 폼에 묶이고 422 오류 키를 그 자리에 보인다', () => {
        const input = findAll(ppCard, (n) => n.props?.name === 'order_settings.personal_payment.default_expire_days')[0];
        // 한계값은 서버가 내려주는 설정 한계(_meta.limits)를 따르고, 없으면 저장 규칙과 같은 1~90 으로 떨어진다
        expect(evalExpr(input.props.min, { _local: { form: {} } })).toBe(1);
        expect(evalExpr(input.props.max, { _local: { form: {} } })).toBe(90);
        expect(evalExpr(input.props.max, { _local: { form: { _meta: { limits: { personal_payment_default_expire_days_max: 60 } } } } })).toBe(60);
        const text = JSON.stringify(ppCard);
        expect(text).toContain("order_settings.personal_payment.payment_methods'");
        expect(text).toContain("k.startsWith('order_settings.personal_payment.payment_methods.')");
        expect(text).toContain("order_settings.personal_payment.default_expire_days'");
    });

    /**
     * 후보 수단 목록은 주문 결제수단 카드(payment_methods_scroll)와 같은 높이 상한(500px·휴대 화면 70vh) 안에서 스크롤하고,
     * [모두 선택]·[모두 해제]·오류·기본 유효 기간·알림톡 안내는 그 감싸개 밖에 있다.
     *
     * @scenario surface=settings_card
     * @effects settings_card_method_rows_scroll_like_payment_methods
     */
    it('후보 수단 목록은 결제수단 카드와 같은 높이 상한 안에서 스크롤하고 버튼·유효 기간은 밖에 남는다', () => {
        const rows = findAll(ppCard, (n) => n.id === 'personal_payment_method_rows')[0];
        const sibling = findAll(tabOrderSettings, (n) => n.id === 'payment_methods_scroll')[0];
        expect(rows).toBeTruthy();
        expect(sibling).toBeTruthy();
        const cls = String(rows.props?.className ?? '').split(/\s+/);
        const siblingCls = String(sibling.props?.className ?? '').split(/\s+/);
        for (const c of ['ecommerce:max-h-[500px]', 'ecommerce:overflow-y-auto', 'ecommerce:pr-1']) {
            expect(cls).toContain(c);
            expect(siblingCls).toContain(c);
        }
        expect(rows.responsive?.portable?.classMerge).toBe(sibling.responsive?.portable?.classMerge);
        expect(rows.responsive?.portable?.classMerge).toBe('ecommerce:max-h-[70vh]');
        // 후보 줄·연결 끊긴 줄은 감싸개 안, 버튼·유효 기간·알림톡 안내·오류는 밖
        const inside = JSON.stringify(rows);
        expect(inside).toContain('personalPaymentCandidates');
        expect(inside).toContain('personalPaymentOrphanIds');
        for (const outside of ['personal_payment_select_all', 'personal_payment_select_none', 'personal_payment_expire_days_row', 'personal_payment_alimtalk_notice', 'pp-methods-error', 'pp-method-item-error']) {
            expect(inside).not.toContain(outside);
            expect(JSON.stringify(ppCard)).toContain(outside);
        }
    });

    /**
     * @scenario surface=settings_card
     * @effects settings_focus_scrolls_to_card
     */
    it('옛 주소 ?tab=order_settings&focus=personal_payment 는 개인결제 탭으로 옮기고 카드로 스크롤한다', () => {
        const init = asArray((settingsLayout as AnyNode).init_actions);
        const legacy = { query: { tab: 'order_settings', focus: 'personal_payment' } };
        const setTab = init.find((a: AnyNode) => a.handler === 'setState' && a.params?.target === 'global' && 'activeEcommerceSettingsTab' in (a.params ?? {}));
        expect(setTab?.params.activeEcommerceSettingsTab).toBe('personal_payment');
        expect(evalExpr(setTab!.if, legacy)).toBe(true);
        const replace = init.find((a: AnyNode) => a.handler === 'replaceUrl');
        expect(evalExpr(replace!.if, legacy)).toBe(true);
        expect(replace?.params.query).toEqual({ tab: 'personal_payment' });
        expect(replace?.params.mergeQuery).toBe(true);
        expect(evalExpr(replace!.if, { query: { tab: 'personal_payment', focus: 'personal_payment' } })).toBe(false);
        const scroll = init.find((a: AnyNode) => a.handler === 'scrollIntoView');
        expect(scroll?.params.selector).toBe('#personal_payment_card');
        expect(scroll?.params.waitForElement).toBe(true);
        expect(evalExpr(scroll!.if, legacy)).toBe(true);
        expect(evalExpr(scroll!.if, { query: { tab: 'personal_payment', focus: 'personal_payment' } })).toBe(true);
        expect(evalExpr(scroll!.if, { query: { tab: 'basic_info' } })).toBe(false);
    });
});

describe('원 주문 관리자 상세 — 연결 개인결제', () => {
    const ds = ((orderDetail as AnyNode).data_sources as AnyNode[]).find((d) => d.id === 'orderPersonalPayments')!;

    /**
     * @scenario surface=order_detail
     * @effects order_detail_linked_source_tolerates_403
     */
    it('연결 목록 데이터 소스가 주문 번호로 부르고 403·실패는 끊어 빈 목록으로 둔다', () => {
        expect(ds.endpoint).toBe('/api/modules/sirsoft-ecommerce/admin/orders/{{route.orderNumber}}/personal-payments');
        expect(ds.fallback.data).toEqual({ data: [], paid_count: 0 });
        expect(JSON.stringify(ds.errorHandling)).toContain('suppress');
    });

    /**
     * @scenario surface=order_detail
     * @effects order_detail_create_button_gated
     */
    it('[개인결제 만들기]는 personal-payments.update 권한일 때만 보이고 ?order= 로 작성 화면을 연다', () => {
        const btn = byRef(orderDetail, 'create_personal_payment_button');
        expect(btn.if).toContain("'sirsoft-ecommerce.personal-payments.update'");
        const show = (perms: string[]) => evalExpr(btn.if, { current_user: { data: { permissions: perms.map((identifier) => ({ identifier })) } } });
        expect(show(['sirsoft-ecommerce.personal-payments.update'])).toBe(true);
        expect(show(['sirsoft-ecommerce.orders.read'])).toBe(false);
        // 링크(A href)다 — 새 탭으로도 열리고, 보통 클릭은 path 없는 navigate 가 그 href 로 옮긴다
        expect(btn.name).toBe('A');
        expect(btn.props.href).toBe('/admin/ecommerce/personal-payment-create?order={{order.data.order_number}}');
        const nav = actionsOf(btn)[0];
        expect(nav.handler).toBe('navigate');
        expect(nav.params?.path).toBeUndefined();
    });

    /**
     * @scenario surface=order_detail
     * @effects order_detail_linked_card_hidden_when_empty
     */
    it('「추가 결제」 구역은 결제 정보 다음에 들어가고, 비어 있으면 숨고, 줄을 누르면 개인결제 상세로 간다', () => {
        const partials = findAll(orderDetail, (n) => typeof n.partial === 'string').map((n) => n.partial);
        expect(partials.indexOf('partials/admin_ecommerce_order_detail/_partial_personal_payments.json')).toBe(
            partials.indexOf('partials/admin_ecommerce_order_detail/_partial_payment_info.json') + 1,
        );
        const section = byRef(ppSection, 'section_personal_payments');
        expect(evalExpr(section.if, { orderPersonalPayments: { data: { data: [] } } })).toBe(false);
        expect(evalExpr(section.if, { orderPersonalPayments: { data: { data: [{ payment_number: 'PP1' }] } } })).toBe(true);
        const row = findAll(ppSection, (n) => n.iteration?.item_var === 'ppRow')[0];
        expect(actionsOf(row)[0].params.path).toBe("{{'/admin/ecommerce/personal-payment/' + ppRow.payment_number}}");
        const text = JSON.stringify(row);
        for (const field of ['ppRow.payment_number', 'ppRow.title', 'ppRow.amount_formatted', 'ppRow.status_label', 'ppRow.created_at']) {
            expect(text).toContain(field);
        }
    });

    /**
     * @scenario surface=order_detail
     * @effects order_detail_linked_badge_normalizes_neutral
     */
    it('「추가 결제」 줄의 상태 배지는 목록과 같이 neutral 을 기본 회색(default)으로 바꾼다', () => {
        const badge = findAll(ppSection, (n) => n.name === 'StatusBadge')[0];
        expect(evalExpr(badge.props.status, { ppRow: { status_variant: 'neutral' } })).toBe('default');
        expect(evalExpr(badge.props.status, { ppRow: { status_variant: 'success' } })).toBe('success');
        expect(evalExpr(badge.props.status, { ppRow: {} })).toBe('default');
    });

    /**
     * @scenario surface=cancel_modal
     * @effects cancel_modal_warns_paid_linked_payments
     */
    it('주문 취소 창은 결제 완료된 연결 개인결제가 있을 때만 「따로 환불하세요」 한 줄을 보인다', () => {
        const notice = byRef(cancelModal, 'cancel_personal_payment_notice');
        expect(evalExpr(notice.if, { orderPersonalPayments: { data: { paid_count: 0 } } })).toBe(false);
        expect(evalExpr(notice.if, { orderPersonalPayments: { data: { paid_count: 2 } } })).toBe(true);
        expect(JSON.stringify(notice)).toContain('$t:sirsoft-ecommerce.admin.order.detail.modal.cancel.personal_payment_notice|count=');
    });
});

describe('대시보드 — 개인결제 계열·오늘 배지', () => {
    /**
     * @scenario surface=dashboard
     * @effects dashboard_personal_payment_series
     */
    it('매출 그래프에 개인결제 계열(일별 personal_payment_amount)과 범례·합계가 있다', () => {
        const chart = byRef(dashboard, 'sales_graph_chart');
        const datasets = evalExpr(chart.props.datasets, {
            commerce_sales_graph: { data: { days: [{ sales_quantity: 1, sales_amount: 2, personal_payment_amount: 3 }] } },
            $t: (k: string) => k,
        });
        expect(datasets).toHaveLength(3);
        expect(datasets[2].label).toBe('sirsoft-ecommerce.admin.dashboard.community.personal_payment_amount');
        expect(datasets[2].data).toEqual([3]);
        expect(byRef(dashboard, 'personal_payment_legend_item')).toBeDefined();
        expect(JSON.stringify(byRef(dashboard, 'total_personal_payment_stat'))).toContain('total_personal_payment_count');
    });

    /**
     * @scenario surface=dashboard
     * @effects dashboard_today_personal_payment_conditional
     */
    it('오늘 개인결제 배지는 개요 응답에 값이 있을 때(열람 권한)만 그린다', () => {
        const badge = byRef(dashboard, 'today_personal_payment_badge');
        expect(evalExpr(badge.if, { commerce_overview: { data: {} } })).toBe(false);
        expect(evalExpr(badge.if, { commerce_overview: { data: { today_personal_payment_count: 0, today_personal_payment_amount: 0 } } })).toBe(true);
        expect(JSON.stringify(badge)).toContain('today_badges.personal_payment|count=');
    });
});
