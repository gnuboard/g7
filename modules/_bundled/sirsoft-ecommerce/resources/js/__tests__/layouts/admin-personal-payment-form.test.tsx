/**
 * @file admin-personal-payment-form.test.tsx
 * @description 개인결제 만들기·수정 화면 — 컴파일된 레이아웃 JSON 의 배선과, 그 안의 표현식(폼 심기·저장 본문·
 * 바뀐 칸·409/422 처리·상세 이동 쿼리)을 실제 값으로 계산해 동작을 잰다.
 *
 * @vitest-environment node
 */

import { describe, it, expect } from 'vitest';
import { asArray, actionsOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';
import layout from '../../../layouts/admin/admin_ecommerce_personal_payment_create.json';
import orderSearch from '../../../layouts/admin/partials/admin_ecommerce_personal_payment_create/_modal_order_search.json';
import leaveConfirm from '../../../layouts/admin/partials/admin_ecommerce_personal_payment_create/_modal_leave_confirm.json';
import { readdirSync } from 'node:fs';
import { resolve } from 'node:path';

type AnyNode = Record<string, any>;

/** id 로 노드를 찾는다. */
function find(root: unknown, id: string): AnyNode | null {
    if (Array.isArray(root)) {
        for (const r of root) {
            const hit = find(r, id);
            if (hit) return hit;
        }
        return null;
    }
    if (!root || typeof root !== 'object') return null;
    const n = root as AnyNode;
    if (n.id === id) return n;
    for (const v of Object.values(n)) {
        const hit = find(v, id);
        if (hit) return hit;
    }
    return null;
}

/** 조건에 맞는 액션(핸들러 객체)을 모두 모은다. */
function actionsWhere(root: unknown, pred: (a: AnyNode) => boolean, out: AnyNode[] = []): AnyNode[] {
    if (Array.isArray(root)) {
        root.forEach((r) => actionsWhere(r, pred, out));
        return out;
    }
    if (!root || typeof root !== 'object') return out;
    const n = root as AnyNode;
    if (typeof n.handler === 'string' && pred(n)) out.push(n);
    for (const v of Object.values(n)) actionsWhere(v, pred, out);
    return out;
}

/** `{{ … }}` 표현식을 주어진 문맥으로 계산한다 (엔진 대신 순수 JS — 표현식 자체의 논리를 잰다). */
function evalExpr(expr: string, ctx: Record<string, unknown>): any {
    const body = expr.trim().replace(/^\{\{/, '').replace(/\}\}$/, '');
    const keys = Object.keys(ctx);
    // eslint-disable-next-line no-new-func
    return new Function(...keys, `return (${body});`)(...keys.map((k) => ctx[k]));
}

const $t = (key: string, params?: Record<string, unknown>) => (params ? `${key}|${JSON.stringify(params)}` : key);

const editDs = (layout as AnyNode).data_sources.find((d: AnyNode) => d.id === 'personalPayment');
const createDs = (layout as AnyNode).data_sources.find((d: AnyNode) => d.id === 'formMeta');
const computed = (layout as AnyNode).computed as Record<string, string>;
const saveButton = find(layout, 'footer_save_button')!;
const saveCall = actionsWhere(saveButton, (a) => a.handler === 'apiCall')[0];

const METHODS = [
    { id: 'card', name: '신용카드', selectable: true, blocked_reason: null },
    { id: 'vbank', name: '가상계좌', selectable: true, blocked_reason: null },
    { id: 'phone', name: '휴대폰결제', selectable: false, blocked_reason: 'removed_from_settings' },
];

const detail = {
    payment_number: 'PP20261220-0001',
    status: 'pending',
    status_label: '결제 대기',
    status_variant: 'warning',
    title: '추가 배송비',
    content: '제주',
    amount: 5000,
    tax_type: 'taxable',
    expires_at_site: '2026-12-26 23:59:00',
    created_at: '2026-12-20 10:00',
    creator_name: '관리자',
    updated_at_raw: '2026-12-20T01:00:00+00:00',
    recipient: { type: 'member', name: '홍길동', phone: '01012345678', email: 'hong@example.com', user_uuid: 'u-1', user_name: '홍길동', user_email: 'hong@example.com' },
    order: { order_number: '20261201-0001', orderer_name: '홍길동', total_amount: 52000, ordered_at: '2026-12-01' },
    allowed_payment_methods: [{ id: 'card', name: '신용카드' }, { id: 'phone', name: '휴대폰결제' }],
    admin_memo: '메모',
    mileage: { allow_use: true, earn_amount: 50 },
    edit_block_reason: null,
    abilities: { can_update: true },
    form: { payment_methods: METHODS, creatable_method_count: 2, mileage_enabled: true, default_expire_days: 7 },
};

/** 수정 진입 init-local 로 폼·원본을 심은 _local */
function editLocal(overrides: Record<string, unknown> = {}) {
    const form = evalExpr(editDs.initLocal.form, { data: detail });
    const original = evalExpr(editDs.initLocal.original, { data: detail });
    return { form: { ...form, ...overrides }, original, saveBlock: null };
}

function computedFor(name: string, ctx: Record<string, unknown>) {
    return evalExpr(computed[name], { route: {}, query: {}, _local: {}, personalPayment: undefined, formMeta: undefined, $t, ...ctx });
}

describe('개인결제 작성·수정 — 회원/비회원 분기와 회원 검색 (S12·S20)', () => {
    // @scenario area=create_recipient
    // @effects member_guest_branch_fields
    it('회원 선택 칸은 회원일 때만, 비회원 안내는 비회원일 때만 보인다', () => {
        expect(find(layout, 'field_member')!.if).toContain("recipient_type === 'member'");
        expect(find(layout, 'guest_contact_hint')!.if).toContain("recipient_type === 'guest'");
        // 받는 사람 구분을 바꾸면 고른 회원과 마일리지 두 값을 비운다
        const reset = actionsOf(find(layout, 'recipient_type_radio')!)[0].params;
        expect(reset['form.user_uuid']).toBe('');
        expect(reset['form.allow_mileage_use']).toBe(false);
        expect(reset['form.mileage_earn_amount']).toBe(0);
    });

    // @scenario area=create_recipient
    // @effects member_dropdown_searches_core_users
    it('회원 드롭다운이 코어 회원 검색 API 를 검색어로 부르고, 고르면 스냅숏 3칸을 채운다', () => {
        const dropdown = find(layout, 'member_searchable_dropdown')!;
        expect(dropdown.name).toBe('SearchableDropdown');
        const search = actionsOf(dropdown).find((a: AnyNode) => a.event === 'onSearch');
        expect(search.target).toBe('/api/admin/users/search');
        expect(search.params.query.keyword).toBe('{{$args[0]}}');
        expect(evalExpr(search.if, { $args: ['  '] })).toBe(false);
        expect(evalExpr(search.if, { $args: ['홍'] })).toBe(true);

        const change = actionsOf(dropdown).find((a: AnyNode) => a.event === 'onChange');
        const set = actionsWhere(change, (a) => a.handler === 'setState')[0].params;
        const raw = [{ uuid: 'u-9', name: '김회원', mobile: '01099998888', email: 'kim@example.com' }];
        const ctx = { $args: ['u-9'], _local: { memberSearchRaw: raw, form: {} } };
        expect(evalExpr(set['form.recipient_name'], ctx)).toBe('김회원');
        expect(evalExpr(set['form.recipient_phone'], ctx)).toBe('01099998888');
        expect(evalExpr(set['form.recipient_email'], ctx)).toBe('kim@example.com');
        expect(evalExpr(set.selectedMember, ctx)).toEqual({ uuid: 'u-9', name: '김회원', email: 'kim@example.com' });
    });
});

describe('개인결제 작성 — 기본값·주문에서 만들기·복제 (S6·S8·S14)', () => {
    const meta = {
        payment_methods: METHODS.slice(0, 2),
        creatable_method_count: 2,
        default_expires_at: '2026-12-27 23:59:59',
        default_expire_days: 7,
        mileage_enabled: false,
        prefill: null,
    };

    // @scenario area=create_defaults
    // @effects create_defaults_from_form_meta
    it('작성 기본값: 고를 수 있는 수단 전부 체크, 기한은 기본값을 날짜·시각으로 나눈다', () => {
        const form = evalExpr(createDs.initLocal.form, { data: meta });
        expect(form.allowed_payment_methods).toEqual(['card', 'vbank']);
        expect(form.expires_date).toBe('2026-12-27');
        expect(form.expires_time).toBe('23:59');
        expect(form.tax_type).toBe('taxable');
        expect(createDs.endpoint).toBe('/api/modules/sirsoft-ecommerce/admin/personal-payments/form-meta');
        expect(createDs.params).toEqual({ copy: '{{query.copy}}', order: '{{query.order}}' });
    });

    // @scenario area=create_order_link
    // @effects order_prefill_fills_form
    it('?order= 진입: prefill 로 받는 사람·내용·주문을 채우고 연결 카드·안내를 보인다', () => {
        const prefill = {
            recipient_type: 'guest', recipient_name: '이비회원', recipient_phone: '01011112222', recipient_email: null,
            title: '주문 20261201-0001 추가 결제', order_number: '20261201-0001',
            order_summary: { order_number: '20261201-0001', orderer_name: '이비회원', total_amount: 30000, ordered_at: '2026-12-01 10:00:00' },
        };
        const data = { ...meta, prefill };
        const form = evalExpr(createDs.initLocal.form, { data });
        expect(form).toMatchObject({ recipient_type: 'guest', recipient_name: '이비회원', recipient_phone: '01011112222', title: '주문 20261201-0001 추가 결제', order_number: '20261201-0001' });
        expect(evalExpr(createDs.initLocal.linkedOrder, { data })).toEqual(prefill.order_summary);
        const notice = find(layout, 'order_origin_notice')!;
        expect(evalExpr(notice.if, { route: {}, query: { order: '20261201-0001' }, formMeta: { data } })).toBe(true);
        // 수정 모드에서는 쓰지 않는다
        expect(evalExpr(notice.if, { route: { id: 'PP1' }, query: { order: 'X' }, formMeta: { data } })).toBe(false);
    });

    // @scenario area=copy_defaults
    // @effects copy_prefill_fills_form
    it('?copy= 진입: 복제 값으로 채우고 지금 고를 수 없는 수단은 빼며, 적립 칸은 손댄 값으로 본다', () => {
        const prefill = { recipient_type: 'member', user_uuid: 'u-1', user_label: '홍길동', recipient_name: '홍길동', recipient_phone: '010', title: '복제', amount: 7000, tax_type: 'tax_free', allowed_payment_methods: ['vbank', 'phone'], expires_at: '2026-12-28 23:59:59', mileage_earn_amount: 70 };
        const data = { ...meta, prefill };
        const form = evalExpr(createDs.initLocal.form, { data });
        expect(form.allowed_payment_methods).toEqual(['vbank']);
        expect(form.amount).toBe(7000);
        expect(form.tax_type).toBe('tax_free');
        expect(form.expires_date).toBe('2026-12-28');
        expect(evalExpr(createDs.initLocal.memberSearchResults, { data })).toEqual([{ value: 'u-1', label: '홍길동', description: '' }]);
        expect(evalExpr(createDs.initLocal.earnTouched, { query: { copy: 'PP1' } })).toBe(true);
        expect(evalExpr(find(layout, 'copy_origin_notice')!.if, { route: {}, query: { copy: 'PP1' }, formMeta: { data } })).toBe(true);
    });

    // @scenario area=create_methods
    // @effects no_creatable_method_locks_save
    it('작성 가능 수단 0개면 경고 상자 + 설정 바로가기를 보이고 저장을 잠근다', () => {
        const warn = find(layout, 'no_method_warning')!;
        const ctx0 = { _computed: { meta: { creatable_method_count: 0 }, changed: {} }, _local: {}, route: {} };
        expect(evalExpr(warn.if, ctx0)).toBe(true);
        expect(evalExpr(saveButton.props.disabled, ctx0)).toBe(true);
        const ctx2 = { _computed: { meta: { creatable_method_count: 2 }, changed: {} }, _local: {}, route: {} };
        expect(evalExpr(saveButton.props.disabled, ctx2)).toBe(false);
        expect(find(layout, 'no_method_settings_link')!.props.href).toBe('/admin/ecommerce/settings?tab=personal_payment&focus=personal_payment');
        expect(find(layout, 'methods_settings_link')!.props.href).toBe('/admin/ecommerce/settings?tab=personal_payment&focus=personal_payment');
    });

    // @scenario area=create_mileage
    // @effects mileage_fields_only_for_member
    it('마일리지 칸은 사이트 마일리지가 켜져 있고 회원일 때만, 적립 기본값은 손대지 않았을 때만 다시 계산한다', () => {
        expect(computedFor('mileageVisible', { formMeta: { data: { mileage_enabled: true } }, _local: { form: { recipient_type: 'member' } } })).toBe(true);
        expect(computedFor('mileageVisible', { formMeta: { data: { mileage_enabled: true } }, _local: { form: { recipient_type: 'guest' } } })).toBe(false);
        expect(computedFor('mileageVisible', { formMeta: { data: { mileage_enabled: false } }, _local: { form: { recipient_type: 'member' } } })).toBe(false);
        const preview = actionsWhere(find(layout, 'field_amount'), (a) => a.handler === 'apiCall')[0];
        expect(preview.target).toBe('/api/modules/sirsoft-ecommerce/admin/personal-payments/mileage-earn-preview');
        expect(evalExpr(preview.if, { _computed: { mileageVisible: true }, _local: { earnTouched: false }, $event: { target: { value: '5000' } } })).toBe(true);
        expect(evalExpr(preview.if, { _computed: { mileageVisible: true }, _local: { earnTouched: true }, $event: { target: { value: '5000' } } })).toBe(false);
    });
});

describe('개인결제 원 주문 연결 (D4·S14)', () => {
    // @scenario area=create_order_link
    // @effects order_link_and_unlink
    it('[주문 연결] 은 주문 찾기 창을 열고, 창이 고른 주문을 페이지가 폼에 담으며 [해제] 는 비운다', () => {
        expect(actionsWhere(find(layout, 'order_link_button'), (a) => a.handler === 'openModal')[0].target).toBe('modal_order_search');
        const content = find(layout, 'personal_payment_form_content')!;
        const listener = content.onComponentEvent[0];
        expect(listener.event).toBe('sirsoft-ecommerce:personal-payment-order-picked');
        expect(listener.params['form.order_number']).toBe('{{_eventData.order_number}}');
        const unlink = actionsWhere(find(layout, 'order_unlink_button'), (a) => a.handler === 'setState')[0].params;
        expect(unlink['form.order_number']).toBe('');
        expect(unlink.linkedOrder).toBeNull();
    });

    // @scenario area=create_order_link
    // @effects order_search_modal_uses_admin_order_api
    it('주문 찾기 창이 관리자 주문 목록 API 로 검색하고, 행을 누르면 그 주문을 이벤트로 알린다', () => {
        const calls = actionsWhere(orderSearch, (a) => a.handler === 'apiCall');
        expect(calls.length).toBeGreaterThanOrEqual(1);
        for (const c of calls) expect(c.target).toBe('/api/modules/sirsoft-ecommerce/admin/orders');
        const q = calls[0].params.query;
        expect(evalExpr(q.search_field, { _local: { orderSearchField: 'order_number' } })).toBe('order_number');
        expect(evalExpr(q.search_field, { _local: {} })).toBe('all');
        expect(evalExpr(q.start_date, { _local: { orderSearchPeriod: '' } })).toBeNull();
        expect(evalExpr(q.start_date, { _local: { orderSearchPeriod: '7' } })).toMatch(/^\d{4}-\d{2}-\d{2}$/);
        const row = find(orderSearch, 'order_search_row_{{rowIdx}}')!;
        const emit = actionsWhere(row, (a) => a.handler === 'emitEvent')[0];
        expect(JSON.stringify(emit)).toContain('sirsoft-ecommerce:personal-payment-order-picked');
        expect(JSON.stringify(orderSearch)).not.toContain('admin.sample.');
    });
});

describe('개인결제 저장 — 본문·422·상세 이동 (S11·S8)', () => {
    const baseForm = {
        recipient_type: 'guest', user_uuid: 'u-stale', recipient_name: '이비회원', recipient_phone: '01011112222', recipient_email: '',
        title: '추가 배송비', content: '', amount: '5000', tax_type: 'taxable', expires_date: '2026-12-26', expires_time: '23:59',
        allowed_payment_methods: ['card'], order_number: '', admin_memo: '', allow_mileage_use: true, mileage_earn_amount: 50,
    };

    // @scenario area=create_save
    // @effects save_body_shape
    it('만들기 본문: 기한을 사이트 시간대 Y-m-d H:i 로 합치고, 비회원이면 회원·마일리지 값을 싣지 않는다', () => {
        expect(saveCall.target).toContain('{{route.id ?');
        const body = evalExpr(saveCall.params.body, { _local: { form: baseForm }, route: {}, formMeta: { data: { mileage_enabled: true } } });
        expect(body).toEqual({
            recipient_type: 'guest', user_uuid: null, recipient_name: '이비회원', recipient_phone: '01011112222', recipient_email: null,
            title: '추가 배송비', content: null, amount: 5000, tax_type: 'taxable', expires_at: '2026-12-26 23:59',
            allowed_payment_methods: ['card'], order_number: null, admin_memo: null, allow_mileage_use: false, mileage_earn_amount: 0,
        });
        expect(evalExpr(saveCall.params.method, { route: {} })).toBe('POST');
    });

    // @scenario area=edit_save
    // @effects save_body_shape
    it('수정 본문: PUT + expected_updated_at 낙관적 잠금, 회원이면 마일리지 값을 싣는다', () => {
        const form = { ...baseForm, recipient_type: 'member', user_uuid: 'u-1' };
        const body = evalExpr(saveCall.params.body, { _local: { form }, route: { id: 'PP1' }, personalPayment: { data: detail } });
        expect(body.expected_updated_at).toBe('2026-12-20T01:00:00+00:00');
        expect(body.user_uuid).toBe('u-1');
        expect(body.allow_mileage_use).toBe(true);
        expect(body.mileage_earn_amount).toBe(50);
        expect(evalExpr(saveCall.params.method, { route: { id: 'PP1' } })).toBe('PUT');
    });

    // @scenario area=create_save
    // @effects field_errors_from_422
    it('422 는 칸 오류(errors.<field>)와 오류 코드를 나눠 담고, 칸 아래에 보인다', () => {
        const elseBranch = saveCall.onError.conditions[1].then[0].params;
        const error = { status: 422, errors: { code: 'payment_method_not_allowed', allowed_payment_methods: ['허용 안 됨'] }, data: {} };
        expect(evalExpr(elseBranch.errors, { error })).toEqual({ allowed_payment_methods: ['허용 안 됨'] });
        expect(evalExpr(elseBranch.errorCode, { error })).toBe('payment_method_not_allowed');
        const noField = { status: 422, errors: { code: 'no_available_payment_method' }, data: {} };
        expect(evalExpr(elseBranch.errors, { error: noField })).toBeNull();
        const methodsField = find(layout, 'field_allowed_payment_methods')!;
        expect(evalExpr(methodsField.props.error, { _local: { errors: null, errorCode: 'payment_methods_required' }, $t })).toBe('sirsoft-ecommerce.admin.personal_payment_create.error_code.payment_methods_required');
        expect(evalExpr(find(layout, 'field_recipient_phone')!.props.error, { _local: { errors: { recipient_phone: ['휴대폰 필수'] } } })).toBe('휴대폰 필수');
    });

    // @scenario area=create_save
    // @effects after_save_navigates_to_detail
    it('저장 뒤 상세로 가며 다시 보내기 안내 조건(만들기 / 고객이 보는 칸 / 받는 사람 / 메모만)을 넘긴다', () => {
        const nav = actionsWhere(saveCall.onSuccess, (a) => a.handler === 'navigate')[0].params;
        expect(evalExpr(nav.path, { response: { data: { payment_number: 'PP9' } }, route: {} })).toBe('/admin/ecommerce/personal-payment/PP9');
        const after = (route: AnyNode, data: AnyNode) => evalExpr(nav.query.after, { route, response: { data } });
        expect(after({}, { payment_number: 'PP9' })).toBe('created');
        expect(after({ id: 'PP1' }, { customer_visible_changed: true, recipient_changed: true })).toBe('updated_customer');
        expect(after({ id: 'PP1' }, { customer_visible_changed: false, recipient_changed: true })).toBe('updated_recipient');
        expect(after({ id: 'PP1' }, { customer_visible_changed: false, recipient_changed: false })).toBeNull();
    });
});

describe('개인결제 수정 모드 (H-2a·H-2c)', () => {
    // @scenario area=edit_defaults
    // @effects edit_fills_saved_values
    it('저장값으로 폼을 채우고, 지금 고를 수 없는 저장 수단은 체크에서 빼 잠금 줄로 보인다', () => {
        const { form } = editLocal();
        expect(form).toMatchObject({ recipient_type: 'member', user_uuid: 'u-1', recipient_name: '홍길동', amount: 5000, expires_date: '2026-12-26', expires_time: '23:59', order_number: '20261201-0001', allow_mileage_use: true, mileage_earn_amount: 50 });
        expect(form.allowed_payment_methods).toEqual(['card']);
        const locked = computedFor('lockedMethods', { route: { id: 'PP1' }, personalPayment: { data: detail } });
        expect(locked.map((m: AnyNode) => m.id)).toEqual(['phone']);
        expect(find(layout, 'locked_method_item_{{lockedIdx}}')!.iteration ?? find(layout, 'locked_method_item_{{lockedIdx}}')).toBeTruthy();
        expect(editDs.endpoint).toBe('/api/modules/sirsoft-ecommerce/admin/personal-payments/{{route.id}}');
    });

    // @scenario area=edit_changes
    // @effects changed_fields_marked_and_save_locked_without_changes
    it('바뀐 칸만 표시하고, 바뀐 칸이 0개면 [저장] 을 잠근다', () => {
        const same = computedFor('changed', { route: { id: 'PP1' }, _local: editLocal() });
        expect(Object.values(same).some(Boolean)).toBe(false);
        const ctxSame = { _local: {}, route: { id: 'PP1' }, _computed: { meta: { creatable_method_count: 2 }, changed: same } };
        expect(evalExpr(saveButton.props.disabled, ctxSame)).toBe(true);

        const changed = computedFor('changed', { route: { id: 'PP1' }, _local: editLocal({ amount: 6000, allowed_payment_methods: ['card', 'vbank'] }) });
        expect(changed.amount).toBe(true);
        expect(changed.methods).toBe(true);
        expect(changed.title).toBe(false);
        expect(evalExpr(saveButton.props.disabled, { ...ctxSame, _computed: { ...ctxSame._computed, changed } })).toBe(false);
        expect(find(layout, 'amount_row')!.props.className).toContain('_computed.changed?.amount');
        expect(find(layout, 'amount_changed_mark')!.if).toContain('_computed.changed?.amount');
    });

    // @scenario area=edit_changes
    // @effects leave_confirm_when_changed
    it('[취소] 는 바뀐 칸이 있으면 나가기 확인 창을, 없으면 상세로 바로 간다', () => {
        const cancel = actionsOf(find(layout, 'footer_cancel_button')!)[0];
        expect(cancel.handler).toBe('conditions');
        const [withChanges, noChanges] = cancel.conditions;
        expect(evalExpr(withChanges.if, { route: { id: 'PP1' }, _computed: { changed: { amount: true } } })).toBe(true);
        expect(JSON.stringify(withChanges.then)).toContain('modal_personal_payment_leave_confirm');
        expect(evalExpr(noChanges.if, { route: { id: 'PP1' } })).toBe(true);
        expect(noChanges.then.params.path).toBe('/admin/ecommerce/personal-payment/{{route.id}}');
        expect(find(leaveConfirm, 'leave_confirm_stay_button')).not.toBeNull();
        const leave = actionsWhere(find(leaveConfirm, 'leave_confirm_leave_button'), (a) => a.handler === 'navigate')[0];
        expect(leave.params.bypassLeaveGuard).toBe(true);
    });

    // @scenario area=edit_blocked
    // @effects not_editable_info_box_per_reason
    it.each([
        ['status_waiting_deposit', false],
        ['in_progress', false],
        ['status_expired', true],
        ['status_cancelled', true],
        ['status_paid', false],
    ])('수정할 수 없는 사유 %s — 폼 대신 안내 상자, 복제 버튼은 만료·취소만', (reason, copy) => {
        const blockReason = computedFor('blockReason', { route: { id: 'PP1' }, personalPayment: { data: { ...detail, edit_block_reason: reason } } });
        expect(blockReason).toBe(reason);
        expect(find(layout, 'form_sections')!.if).toBe('{{!_computed.blockReason}}');
        const ctx = { _computed: { blockReason }, $t };
        expect(evalExpr(find(layout, 'edit_blocked_box')!.if, ctx)).toBe(true);
        expect(evalExpr(find(layout, 'edit_blocked_body')!.text, ctx)).toBe(`sirsoft-ecommerce.admin.personal_payment.common.edit_block_reason.${reason}`);
        expect(evalExpr(find(layout, 'edit_blocked_copy_button')!.if, ctx)).toBe(copy);
        expect(find(layout, 'edit_blocked_detail_button')).not.toBeNull();
    });

    // @scenario area=edit_blocked
    // @effects stale_conflict_reload
    it('저장 중 409 stale·not_editable 은 안내 상자로 바꾸고, [다시 불러오기] 가 입력을 버리고 상세를 다시 받는다', () => {
        const branch = saveCall.onError.conditions[0];
        const stale = { status: 409, errors: { code: 'stale' }, data: { data: { code: 'stale' } } };
        expect(evalExpr(branch.if, { error: stale })).toBe(true);
        expect(evalExpr(branch.then.params.saveBlock, { error: stale })).toBe('stale');
        const notEditable = { status: 409, errors: { code: 'not_editable', reason: 'status_waiting_deposit' }, data: { data: { code: 'not_editable', reason: 'status_waiting_deposit' } } };
        expect(evalExpr(branch.then.params.saveBlock, { error: notEditable })).toBe('status_waiting_deposit');
        expect(computedFor('blockReason', { route: { id: 'PP1' }, _local: { saveBlock: 'stale' }, personalPayment: { data: detail } })).toBe('stale');
        const reload = find(layout, 'edit_blocked_reload_button')!;
        expect(reload.if).toBe('{{!!_local.saveBlock}}');
        expect(actionsWhere(reload, (a) => a.handler === 'refetchDataSource')[0].params.dataSourceId).toBe('personalPayment');
        expect(evalExpr(find(layout, 'edit_blocked_title')!.text, { _computed: { blockReason: 'stale' }, $t })).toBe('sirsoft-ecommerce.admin.personal_payment_create.blocked.stale_title');
    });
});

describe('개인결제 작성 화면 — 골격 정리', () => {
    // @scenario area=create_defaults
    // @effects no_sample_values_or_member_modal
    it('예시 값·회원 검색 창이 남아 있지 않고 새 권한을 쓴다', () => {
        const text = JSON.stringify(layout);
        expect(text).not.toContain('admin.sample.');
        expect(text).not.toContain('modal_member_search');
        // 지운 회원 검색 창 파일이 되살아나지 않는다(조각 폴더에 member_search 이름의 파일이 없다)
        expect(readdirSync(resolve(__dirname, '../../../layouts/admin/partials/admin_ecommerce_personal_payment_create')).filter((name) => name.includes('member_search'))).toEqual([]);
        expect((layout as AnyNode).permissions).toEqual(['sirsoft-ecommerce.personal-payments.update']);
    });
});
