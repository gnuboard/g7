/**
 * @file admin-personal-payment-detail.test.tsx
 * @description 관리자 개인결제 상세 화면 — 구운 레이아웃 JSON 의 배선과 조건식을 잰다.
 *
 * 화면 조건식(`if`·`disabled`·`title`)은 상세 응답 모양의 고정물로 직접 평가해 상태별 버튼 노출을 확인하고,
 * 액션은 엔드포인트·본문 키가 백엔드 계약(PersonalPaymentActionRequest)과 맞는지 본다.
 *
 * @vitest-environment node
 */

import { describe, it, expect } from 'vitest';
import { asArray, actionsOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';
import detail from '../../../layouts/admin/admin_ecommerce_personal_payment_detail.json';
import basicInfo from '../../../layouts/admin/partials/admin_ecommerce_personal_payment_detail/_partial_basic_info.json';
import linkCard from '../../../layouts/admin/partials/admin_ecommerce_personal_payment_detail/_partial_link.json';
import paymentInfo from '../../../layouts/admin/partials/admin_ecommerce_personal_payment_detail/_partial_payment_info.json';
import refunds from '../../../layouts/admin/partials/admin_ecommerce_personal_payment_detail/_partial_refunds.json';
import cashReceipt from '../../../layouts/admin/partials/admin_ecommerce_personal_payment_detail/_partial_cash_receipt.json';
import mileage from '../../../layouts/admin/partials/admin_ecommerce_personal_payment_detail/_partial_mileage.json';
import memo from '../../../layouts/admin/partials/admin_ecommerce_personal_payment_detail/_partial_memo.json';
import activityLog from '../../../layouts/admin/partials/admin_ecommerce_personal_payment_detail/_partial_activity_log.json';
import sendModal from '../../../layouts/admin/partials/admin_ecommerce_personal_payment_detail/_modal_send.json';
import refundModal from '../../../layouts/admin/partials/admin_ecommerce_personal_payment_detail/_modal_refund.json';
import depositModal from '../../../layouts/admin/partials/admin_ecommerce_personal_payment_detail/_modal_confirm_deposit.json';
import cashReceiptModal from '../../../layouts/admin/partials/admin_ecommerce_personal_payment_detail/_modal_cash_receipt.json';
import koDetail from '../../../lang/partial/ko/admin/personal_payment_detail.json';
import enDetail from '../../../lang/partial/en/admin/personal_payment_detail.json';
import orderDetail from '../../../layouts/admin/admin_ecommerce_order_detail.json';
import claimDetail from '../../../layouts/admin/admin_ecommerce_claim_detail.json';
import productForm from '../../../layouts/admin/admin_ecommerce_product_form.json';

const API = '/api/modules/sirsoft-ecommerce/admin/personal-payments';

type AnyNode = Record<string, any>;

/** 트리에서 id 가 같은 노드를 찾는다. */
function byId(root: unknown, id: string): AnyNode | undefined {
    let found: AnyNode | undefined;
    const walk = (n: unknown) => {
        if (found || !n || typeof n !== 'object') return;
        if (Array.isArray(n)) return n.forEach(walk);
        const o = n as AnyNode;
        if (o.id === id) {
            found = o;
            return;
        }
        Object.values(o).forEach(walk);
    };
    walk(root);
    return found;
}

/** 트리 안의 액션(handler 를 가진 객체)을 모두 모은다. */
function actions(root: unknown, out: AnyNode[] = []): AnyNode[] {
    if (!root || typeof root !== 'object') return out;
    if (Array.isArray(root)) {
        root.forEach((r) => actions(r, out));
        return out;
    }
    const o = root as AnyNode;
    if (typeof o.handler === 'string') out.push(o);
    Object.values(o).forEach((v) => actions(v, out));
    return out;
}

/** api 호출 액션을 target 접미사로 찾는다. */
function apiCall(root: unknown, suffix: string, method: string): AnyNode | undefined {
    return actions(root).find((a) => a.handler === 'apiCall' && String(a.target ?? a.params?.target ?? '').endsWith(suffix) && a.params?.method === method);
}

/** `{{…}}` 식을 고정물 문맥으로 평가한다. */
function evaluate(expr: string, ctx: Record<string, unknown>): any {
    const m = /^\{\{([\s\S]*)\}\}$/.exec(expr.trim());
    if (!m) return expr;
    const names = Object.keys(ctx);
    // eslint-disable-next-line no-new-func
    return new Function(...names, `return (${m[1]});`)(...names.map((k) => ctx[k]));
}

const $t = (key: string, params?: Record<string, unknown>) => (params ? `${key}|${JSON.stringify(params)}` : key);

/** 상세 응답 고정물 — 필요한 칸만 덮어쓴다. */
function fixture(over: AnyNode = {}): AnyNode {
    const base = {
        payment_number: 'PP20261220-0001',
        status: 'pending',
        status_label: '결제 대기',
        status_variant: 'warning',
        amount: 5000,
        amount_formatted: '5,000원',
        link_url: 'https://example.test/shop/personal-payment/abc',
        edit_block_reason: null,
        payment: null,
        transactions: [],
        refunds: [],
        cash_receipt: { provider_available: true, eligible: false, active: null, request: null, history: [] },
        mileage: { is_member: false, transactions: [] },
        abilities: {
            can_edit: true, can_update: true, can_copy: true, can_send: true, can_regenerate_link: true,
            can_cancel: true, can_delete: true, can_confirm_deposit: false, can_refund: false,
            can_issue_cash_receipt: false, can_cancel_cash_receipt: false, can_reissue_cash_receipt: false,
        },
    };
    return { ...base, ...over, abilities: { ...base.abilities, ...(over.abilities ?? {}) } };
}

function ctxFor(data: AnyNode, extra: AnyNode = {}) {
    return { personalPayment: { data }, _local: {}, _global: {}, query: {}, route: { id: data.payment_number }, $t, ...extra };
}

/** 상태별 상세 응답의 abilities (서버 PersonalPaymentDetailResource 와 같은 판정). */
const STATES: Record<string, AnyNode> = {
    pending: fixture(),
    waiting_deposit_dbank: fixture({ status: 'waiting_deposit', edit_block_reason: 'status_waiting_deposit', abilities: { can_edit: false, can_delete: false, can_confirm_deposit: true } }),
    paid: fixture({ status: 'paid', edit_block_reason: 'status_paid', abilities: { can_edit: false, can_send: false, can_regenerate_link: false, can_cancel: false, can_delete: false, can_refund: true } }),
    expired: fixture({ status: 'expired', edit_block_reason: 'status_expired', abilities: { can_edit: false, can_send: false, can_regenerate_link: false, can_cancel: false, can_delete: true } }),
};

describe('개인결제 상세 — 데이터 소스·권한', () => {
    // @scenario surface=header_actions
    // @effects detail_reads_payment_number_route_and_new_permission
    it('결제번호 주소로 상세·로그를 받고 404·403 은 오류 화면이다', () => {
        const ds = (detail as AnyNode).data_sources;
        const main = ds.find((d: AnyNode) => d.id === 'personalPayment');
        expect(main.endpoint).toBe(`${API}/{{route.id}}`);
        const codes = Object.keys(main.errorHandling ?? {});
        expect(codes).toEqual(expect.arrayContaining(['403', '404']));
        const logs = ds.find((d: AnyNode) => d.id === 'personalPaymentLogs');
        expect(logs.endpoint).toBe(`${API}/{{route.id}}/logs`);
        expect(Object.keys(logs.params)).toEqual(expect.arrayContaining(['per_page', 'page', 'sort_order']));
        expect((detail as AnyNode).permissions).toEqual(['sirsoft-ecommerce.personal-payments.read']);
    });

    // @scenario surface=header_actions
    // @effects no_sample_values_left
    it('예시 값(admin.sample)·박힌 번호가 남아 있지 않다', () => {
        const all = JSON.stringify([detail, basicInfo, linkCard, paymentInfo, refunds, cashReceipt, mileage, memo, activityLog, sendModal, refundModal, depositModal, cashReceiptModal]);
        expect(all).not.toContain('admin.sample');
        expect(all).not.toContain('PP20251028');
        expect(all).not.toContain('sirsoft-ecommerce.orders.read');
    });
});

describe('개인결제 상세 — 상태별 머리 버튼 (H-3)', () => {
    const visible = (id: string, data: AnyNode) => {
        const node = byId(detail, id)!;
        return node.if === undefined ? true : !!evaluate(node.if, ctxFor(data));
    };

    // @scenario surface=header_actions
    // @effects edit_button_locked_with_reason_tooltip
    it('[수정] 은 늘 보이고, 고칠 수 없으면 잠기며 사유가 툴팁으로 붙는다', () => {
        const wrapper = byId(detail, 'edit_button_wrapper')!;
        const button = byId(detail, 'edit_button')!;
        expect(button.if).toBeUndefined();
        // 결제 대기 — 잠기지 않고 툴팁 없음
        expect(evaluate(button.props.disabled, ctxFor(STATES.pending))).toBe(false);
        expect(evaluate(wrapper.props.title, ctxFor(STATES.pending))).toBe('');
        // 결제 완료 — 잠금 + 상태 사유
        expect(evaluate(button.props.disabled, ctxFor(STATES.paid))).toBe(true);
        expect(evaluate(wrapper.props.title, ctxFor(STATES.paid))).toBe('sirsoft-ecommerce.admin.personal_payment.common.edit_block_reason.status_paid');
        // 권한 없음 — 사유 없이 권한 문구
        const noPerm = fixture({ abilities: { can_edit: false, can_update: false } });
        expect(evaluate(wrapper.props.title, ctxFor(noPerm))).toBe('sirsoft-ecommerce.admin.personal_payment_detail.actions.edit_no_permission');
        // 수정은 링크(A href)다 — 보던 목록 상태를 이고 간다
        expect(button.name).toBe('A');
        expect(button.props.href).toBe('/admin/ecommerce/personal-payment/{{personalPayment?.data?.payment_number}}/edit');
        expect(actionsOf(button)[0]).toMatchObject({ handler: 'navigate', params: { mergeQuery: true } });
    });

    // @scenario surface=header_actions
    // @effects copy_navigates_with_copy_query
    it('[복제해서 새로 만들기] 는 작성 화면 ?copy= 로 간다', () => {
        const copy = byId(detail, 'copy_button')!;
        expect(copy.props.href).toBe('/admin/ecommerce/personal-payment-create?copy={{personalPayment?.data?.payment_number}}');
        expect(actionsOf(copy)[0].handler).toBe('navigate');
        expect(visible('copy_button', STATES.paid)).toBe(true);
    });

    // @scenario surface=header_actions
    // @effects buttons_follow_server_abilities_per_status
    it.each([
        ['pending', { cancel_button: true, delete_button: true, confirm_deposit_button: false, refund_button: false }],
        ['waiting_deposit_dbank', { cancel_button: true, delete_button: false, confirm_deposit_button: true, refund_button: false }],
        ['paid', { cancel_button: false, delete_button: false, confirm_deposit_button: false, refund_button: true }],
        ['expired', { cancel_button: false, delete_button: true, confirm_deposit_button: false, refund_button: false }],
    ])('%s 상태의 버튼 노출', (state, expected) => {
        const data = STATES[state];
        const roots: Record<string, unknown> = { cancel_button: detail, delete_button: detail, confirm_deposit_button: paymentInfo, refund_button: refunds };
        for (const [id, want] of Object.entries(expected)) {
            const node = byId(roots[id], id)!;
            expect(node, id).toBeDefined();
            const refundCard = id === 'refund_button' ? byId(refunds, 'refunds_card')! : null;
            const cardVisible = refundCard ? !!evaluate(refundCard.if, ctxFor(data)) : true;
            expect(cardVisible && !!evaluate(node.if, ctxFor(data)), `${state} ${id}`).toBe(want);
        }
    });

    // @scenario surface=header_actions
    // @effects cancel_and_delete_confirm_then_call_api
    it('[취소]·[삭제] 는 확인 뒤 API 를 부르고, 삭제는 목록으로 간다', () => {
        const cancel = actionsOf(byId(detail, 'cancel_button')!)[0];
        expect(cancel.confirm).toBe('$t:sirsoft-ecommerce.admin.personal_payment_detail.confirm.cancel');
        expect(apiCall(cancel, '/{{route.id}}/cancel', 'POST')).toBeDefined();
        const del = actionsOf(byId(detail, 'delete_button')!)[0];
        expect(del.confirm).toBe('$t:sirsoft-ecommerce.admin.personal_payment_detail.confirm.delete');
        const call = apiCall(del, '/{{route.id}}', 'DELETE')!;
        expect(actions(call.onSuccess).some((a) => a.handler === 'navigate' && a.params?.path === '/admin/ecommerce/personal-payment')).toBe(true);
    });
});

describe('개인결제 상세 — 저장 뒤 안내·발송 창 (H-2b·S17)', () => {
    const banner = () => byId(detail, 'after_save_banner')!;

    // @scenario surface=after_banner
    // @effects after_banner_follows_query_after
    it('?after= 는 진입 때 지역 상태로 옮기고, 그 값이 있을 때만 안내 줄을 보인다', () => {
        const init = asArray((detail as AnyNode).init_actions)[0];
        const ctx = { query: { after: 'updated_customer' } };
        expect(evaluate(init.params.afterNotice, ctx as AnyNode)).toBe('updated_customer');
        expect(evaluate(init.params.afterNotice, { query: { after: 'evil' } } as AnyNode)).toBe('');
        const data = STATES.pending;
        expect(evaluate(banner().if, ctxFor(data, { _local: { afterNotice: 'created' } }))).toBe(true);
        expect(evaluate(banner().if, ctxFor(data, { _local: { afterNotice: '' } }))).toBe(false);
        expect(evaluate(banner().if, ctxFor(data, { _local: { afterNotice: 'created', afterBannerClosed: true } }))).toBe(false);
        // 보낼 수 없는 건(결제 완료)에는 안내하지 않는다
        expect(evaluate(banner().if, ctxFor(STATES.paid, { _local: { afterNotice: 'created' } }))).toBe(false);
    });

    // @scenario surface=after_banner
    // @effects resend_marks_is_updated
    it('「다시 보내기」 는 is_updated 를 켜고 발송 창을 연다', () => {
        const send = byId(detail, 'after_banner_send_button')!;
        const set = actions(send).find((a) => a.handler === 'setState')!;
        expect(evaluate(set.params.ppSend, { _local: { afterNotice: 'updated_customer' } } as AnyNode)).toEqual({ isUpdated: true });
        expect(evaluate(set.params.ppSend, { _local: { afterNotice: 'updated_recipient' } } as AnyNode)).toEqual({ isUpdated: false });
        expect(JSON.stringify(actionsOf(send))).toContain('"actionRef":"openSendModal"');
        for (const key of ['created', 'updated_customer', 'updated_recipient', 'send_now', 'send_again']) {
            expect((koDetail as AnyNode).after_banner[key], key).toBeTruthy();
            expect((enDetail as AnyNode).after_banner[key], key).toBeTruthy();
        }
    });

    // @scenario surface=send_modal
    // @effects open_send_query_opens_modal
    it('?open=send 로 들어오면 발송 창을 연다', () => {
        const cond = asArray((detail as AnyNode).init_actions).find((a: AnyNode) => a.handler === 'conditions');
        expect(cond.conditions[0].if).toBe("{{query.open === 'send'}}");
        expect(JSON.stringify(cond.conditions[0].then)).toContain('openSendModal');
        const named = (detail as AnyNode).named_actions.openSendModal;
        expect(actions(named).some((a) => a.handler === 'openModal' && a.target === 'modal_pp_send')).toBe(true);
        expect(apiCall(named, '/{{route.id}}/send-channels', 'GET')).toBeDefined();
    });

    // @scenario surface=send_modal
    // @effects unavailable_channel_locked_with_reason
    it('발송 창: 쓸 수 없는 채널은 잠기고 사유가 보이며, 보내기 본문은 channels·is_updated 다', () => {
        const checkbox = byId(sendModal, 'send_channel_{{ch.channel}}')!;
        const unavailable = { ch: { channel: 'mail', available: false, reason: 'no_recipient_mail' } };
        expect(evaluate(checkbox.props.disabled, { ...unavailable, _global: {} } as AnyNode)).toBe(true);
        expect(evaluate(checkbox.props.disabled, { ch: { channel: 'sms', available: true }, _global: {} } as AnyNode)).toBe(false);
        expect(JSON.stringify(sendModal)).toContain("sirsoft-ecommerce.admin.personal_payment.common.channel_reason.' + ch.reason");
        const call = apiCall(sendModal, '/send', 'POST')!;
        expect(Object.keys(call.params.body)).toEqual(['channels', 'is_updated']);
        const submit = byId(sendModal, 'send_submit_button')!;
        expect(evaluate(submit.props.disabled, { _global: { ppSend: { selected: [] } } } as AnyNode)).toBe(true);
        expect(evaluate(submit.props.disabled, { _global: { ppSend: { selected: ['sms'] } } } as AnyNode)).toBe(false);
    });

    // @scenario surface=send_modal
    // @effects send_result_reason_renders_core_delivery_text
    it('발송 결과 사유: 이 모듈 사유 코드는 번역하고, 코어 발송 보고(DeliveryReport)가 준 사유 문장은 그대로 보인다', () => {
        const reason = (byId(sendModal, 'send_results') as AnyNode);
        const span = (function find(n: any): AnyNode | undefined {
            if (!n || typeof n !== 'object') return undefined;
            if (Array.isArray(n)) { for (const c of n) { const r = find(c); if (r) return r; } return undefined; }
            if (typeof n.text === 'string' && n.text.includes('res.reason') && n.if === '{{!!res.reason}}') return n;
            for (const v of Object.values(n)) { const r = find(v); if (r) return r; }
            return undefined;
        })(reason)!;
        expect(span).toBeDefined();
        const render = (r: string) => evaluate(span.text, { res: { channel: 'mail', status: 'skipped', reason: r }, $t } as AnyNode);
        // 이 모듈의 사유 코드 — 번역 키로
        for (const code of ['channel_unavailable', 'template_inactive', 'send_failed', 'no_recipient_mail', 'no_recipient_sms', 'no_recipient_alimtalk']) {
            expect(render(code)).toBe(`sirsoft-ecommerce.admin.personal_payment.common.channel_reason.${code}`);
        }
        // 코어 사유 — GenericNotification 이 __('notification.channel_*'·'notification.readiness.*') 로 번역해 보고에 담는다.
        // 모집단: channel_unavailable·channel_guest_not_allowed·channel_guest_email_empty·recipient_email_undeliverable·
        // channel_disabled_by_extension·template_inactive·readiness.*·드라이버 오류 문장(markFailed)
        const coreTexts = [
            '해당 채널은 비회원 발송을 허용하지 않아 발송을 건너뛰었습니다.',
            '비회원 수신자의 이메일이 없어 메일 발송을 건너뛰었습니다. 문자·알림톡은 휴대폰 번호로 보냅니다.',
            'SMTP 호스트가 설정되지 않았습니다.',
            'Skipped because this channel does not allow sending to guests.',
            'Connection could not be established with host smtp.example.test',
        ];
        for (const text of coreTexts) {
            const out = render(text);
            expect(out).toBe(text);
            expect(out).not.toContain('channel_reason.');
        }
    });
});

describe('개인결제 상세 — 링크 카드', () => {
    // @scenario surface=link_card
    // @effects link_copy_reports_clipboard_result
    it('[복사] 는 모듈 클립보드 핸들러로 link_url 을 복사하고 결과로 안내를 가른다', () => {
        const copy = actionsOf(byId(linkCard, 'link_copy_button')!)[0];
        expect(copy.handler).toBe('sirsoft-ecommerce.copyToClipboard');
        expect(copy.params.text).toBe("{{personalPayment?.data?.link_url ?? ''}}");
        expect(JSON.stringify(copy.onSuccess)).toContain('result === true');
    });

    // @scenario surface=link_card
    // @effects regenerate_link_confirms_then_refetches
    it('[다시 만들기] 는 확인 뒤 regenerate-link 를 부르고 상세를 다시 받는다', () => {
        const regen = byId(linkCard, 'link_regenerate_button')!;
        expect(evaluate(regen.if, ctxFor(STATES.paid))).toBe(false);
        expect(actionsOf(regen)[0].confirm).toBe('$t:sirsoft-ecommerce.admin.personal_payment_detail.confirm.regenerate_link');
        const call = apiCall(regen, '/{{route.id}}/regenerate-link', 'POST')!;
        expect(actions(call.onSuccess).some((a) => a.handler === 'refetchDataSource' && a.params?.dataSourceId === 'personalPayment')).toBe(true);
        const open = byId(linkCard, 'link_open_button')!;
        expect(open.props.target).toBe('_blank');
    });
});

describe('개인결제 상세 — 환불 창 (D3·N-2)', () => {
    // @scenario surface=refund_modal
    // @effects refund_modal_loads_estimate_and_defaults_pg_first
    it('여는 버튼이 refund-estimate 를 받아 기본값을 채운다 — PG 먼저, 남는 몫을 마일리지로', () => {
        const btn = byId(refunds, 'refund_button')!;
        const call = apiCall(btn, '/{{route.id}}/refund-estimate', 'GET')!;
        const set = actions(call.onSuccess).find((a) => a.handler === 'setState')!;
        const response = { data: { refundable_amount: 8000, pg_remaining: 5000, mileage_remaining: 3000, method: 'pg' } };
        expect(evaluate(set.params['ppRefund.amount'], { response } as AnyNode)).toBe(8000);
        expect(evaluate(set.params['ppRefund.mileage_restore_amount'], { response, Math } as AnyNode)).toBe(3000);
        expect(evaluate(set.params['ppRefund.method'], { response: { data: { method: 'manual_transfer' } } } as AnyNode)).toBe('manual_transfer');
    });

    // @scenario surface=refund_modal
    // @effects refund_modal_shows_refundable_and_method
    it('환불 가능액 요약·방식 선택·수동 송금 계좌가 있고, 수동 송금은 송금 확인 없이는 잠긴다', () => {
        expect(byId(refundModal, 'refund_refundable_value')!.text).toContain('refundable_amount');
        expect(byId(refundModal, 'refund_method_pg')).toBeDefined();
        expect(byId(refundModal, 'refund_method_manual')).toBeDefined();
        const bank = byId(refundModal, 'refund_bank_block')!;
        const est = { refundable: true, refundable_amount: 5000, pg_remaining: 5000, mileage_remaining: 0 };
        expect(evaluate(bank.if, { _global: { ppRefund: { method: 'manual_transfer', estimate: est } } } as AnyNode)).toBe(true);
        expect(evaluate(bank.if, { _global: { ppRefund: { method: 'pg', estimate: est } } } as AnyNode)).toBe(false);
        const submit = byId(refundModal, 'refund_submit_button')!;
        const g = (over: AnyNode) => ({ _global: { ppRefund: { amount: 5000, estimate: est, method: 'pg', ...over } } }) as AnyNode;
        expect(evaluate(submit.props.disabled, g({}))).toBe(false);
        expect(evaluate(submit.props.disabled, g({ method: 'manual_transfer' }))).toBe(true);
        expect(evaluate(submit.props.disabled, g({ method: 'manual_transfer', confirm_transferred: true }))).toBe(false);
        expect(evaluate(submit.props.disabled, g({ amount: '' }))).toBe(true);
    });

    // @scenario surface=refund_modal
    // @effects partial_unsupported_locks_amount
    it('부분 취소를 못 하는 수단의 PG 환불은 금액 칸을 잠근다', () => {
        const input = byId(refundModal, 'refund_amount_input')!;
        const est = { supports_partial: false, mileage_remaining: 0 };
        expect(evaluate(input.props.disabled, { _global: { ppRefund: { method: 'pg', estimate: est } } } as AnyNode)).toBe(true);
        expect(evaluate(input.props.disabled, { _global: { ppRefund: { method: 'manual_transfer', estimate: est } } } as AnyNode)).toBe(false);
    });

    // @scenario surface=refund_modal
    // @effects pg_refund_failure_switches_to_manual_transfer
    it('본문 키가 계약과 같고, PG 거절(refund_failed)이면 방식을 수동 송금으로 바꾼다', () => {
        const call = apiCall(refundModal, '/refunds', 'POST')!;
        expect(Object.keys(call.params.body).sort()).toEqual(['amount', 'confirm_transferred', 'method', 'mileage_restore_amount', 'reason', 'refund_bank_account', 'refund_bank_holder', 'refund_bank_name']);
        const cond = actions(call.onError).find((a) => a.handler === 'conditions')!;
        expect(cond.conditions[0].if).toContain("error.errors?.code === 'refund_failed'");
        expect(cond.conditions[0].if).toContain('can_manual_transfer');
        expect(JSON.stringify(cond.conditions[0].then)).toContain('"ppRefund.method":"manual_transfer"');
    });

    // @scenario surface=refund_modal
    // @effects refund_method_choice_opens_only_after_pg_rejection
    it('방식 선택은 PG 거절 뒤에만 열린다 — PG 방식 건은 처음에 숨고, 수동 방식 건은 처음부터 수동 송금', () => {
        const block = byId(refundModal, 'refund_method_block')!;
        const g = (estimate: AnyNode, over: AnyNode = {}) => ({ _global: { ppRefund: { estimate: { pg_remaining: 5000, ...estimate }, ...over } } }) as AnyNode;
        // 여는 버튼이 거절 표시를 늘 끈 채로 연다
        const opener = actions(byId(refunds, 'refund_button')!).find((a) => a.handler === 'setState' && a.params?.ppRefund)!;
        expect(evaluate(opener.params.ppRefund, {} as AnyNode)).toMatchObject({ manualUnlocked: false, method: 'pg' });
        // PG 방식 건: 처음엔 방식 칸 없음(PG 취소만)
        expect(evaluate(block.if, g({ method: 'pg' }, { method: 'pg', manualUnlocked: false }))).toBe(false);
        // PG 거절(422 refund_failed + can_manual_transfer) → 방식 칸이 열리고 수동 송금으로 바뀐다
        const call = apiCall(refundModal, '/refunds', 'POST')!;
        const cond = actions(call.onError).find((a) => a.handler === 'conditions')!;
        const set = actions(cond.conditions[0].then).find((a) => a.handler === 'setState')!;
        expect(set.params['ppRefund.manualUnlocked']).toBe(true);
        expect(set.params['ppRefund.method']).toBe('manual_transfer');
        expect(evaluate(block.if, g({ method: 'pg' }, { method: 'manual_transfer', manualUnlocked: true }))).toBe(true);
        // 그 밖의 실패는 방식 칸을 열지 않는다
        expect(JSON.stringify(cond.else ?? cond.conditions[1] ?? {})).not.toContain('manualUnlocked');
        // 무통장·수동 방식 건: 처음부터 수동 송금(PG 라디오는 없다)
        expect(evaluate(block.if, g({ method: 'manual_transfer' }, { method: 'manual_transfer', manualUnlocked: false }))).toBe(true);
        const pgRadioLabel = (function find(n: any): AnyNode | undefined {
            if (!n || typeof n !== 'object') return undefined;
            if (Array.isArray(n)) { for (const c of n) { const r = find(c); if (r) return r; } return undefined; }
            if (n.if && JSON.stringify(n).includes('"refund_method_pg"') && n.id !== 'refund_method_block') return n;
            for (const v of Object.values(n)) { const r = find(v); if (r) return r; }
            return undefined;
        })(block.children)!;
        expect(evaluate(pgRadioLabel.if, g({ method: 'manual_transfer' }))).toBe(false);
        expect(evaluate(pgRadioLabel.if, g({ method: 'pg' }))).toBe(true);
        // 전부 마일리지면 방식이 없다
        expect(evaluate(block.if, g({ method: 'pg', pg_remaining: 0 }, { manualUnlocked: true }))).toBe(false);
    });
});

describe('개인결제 상세 — 입금 확인 창', () => {
    // @scenario surface=deposit_modal
    // @effects deposit_modal_warns_mismatch_and_posts
    it('청구액과 다른 입금액을 미리 경고하고 depositor_name·amount 를 보낸다', () => {
        const warn = byId(depositModal, 'deposit_mismatch_warning')!;
        const pp = { personalPayment: { data: { amount: 5000, payment: { pg_amount: 5000 } } } };
        expect(evaluate(warn.if, { ...pp, _global: { ppDeposit: { amount: '4000' } } } as AnyNode)).toBe(true);
        expect(evaluate(warn.if, { ...pp, _global: { ppDeposit: { amount: '5000' } } } as AnyNode)).toBe(false);
        const call = apiCall(depositModal, '/confirm-deposit', 'POST')!;
        expect(Object.keys(call.params.body).sort()).toEqual(['amount', 'depositor_name']);
        const opener = byId(paymentInfo, 'confirm_deposit_button')!;
        expect(actions(opener).some((a) => a.handler === 'openModal' && a.target === 'modal_pp_confirm_deposit')).toBe(true);
    });
});

describe('개인결제 상세 — 현금영수증 카드', () => {
    const card = () => byId(cashReceipt, 'cash_receipt_card')!;

    // @scenario surface=cash_receipt_card
    // @effects cash_receipt_card_only_with_provider_and_cash_method
    it('공급자가 있고 현금성 결제이거나 이력이 있을 때만 카드를 그린다', () => {
        const mk = (cr: AnyNode) => ctxFor(fixture({ cash_receipt: { provider_available: true, eligible: false, active: null, history: [], ...cr } }));
        expect(evaluate(card().if, mk({ eligible: true }))).toBe(true);
        expect(evaluate(card().if, mk({}))).toBe(false);
        expect(evaluate(card().if, mk({ provider_available: false, eligible: true }))).toBe(false);
        expect(evaluate(card().if, mk({ history: [{}] }))).toBe(true);
    });

    // @scenario surface=cash_receipt_card
    // @effects cash_receipt_actions_follow_abilities
    it('발급·재발급·취소 버튼이 abilities 를 따르고 각각의 API 를 부른다', () => {
        for (const [id, ability] of [['cash_receipt_issue_button', 'can_issue_cash_receipt'], ['cash_receipt_reissue_button', 'can_reissue_cash_receipt'], ['cash_receipt_cancel_button', 'can_cancel_cash_receipt']]) {
            const node = byId(cashReceipt, id)!;
            expect(evaluate(node.if, ctxFor(fixture({ abilities: { [ability]: true } }))), id).toBe(true);
            expect(evaluate(node.if, ctxFor(fixture())), id).toBe(false);
        }
        expect(apiCall(cashReceipt, '/{{route.id}}/cash-receipt/reissue', 'POST')).toBeDefined();
        expect(apiCall(cashReceipt, '/{{route.id}}/cash-receipt', 'DELETE')).toBeDefined();
        const issue = apiCall(cashReceiptModal, '/cash-receipt', 'POST')!;
        expect(Object.keys(issue.params.body).sort()).toEqual(['identifier', 'identifier_type', 'type']);
    });
});

describe('개인결제 상세 — 메모·마일리지·활동 로그', () => {
    // @scenario surface=memo_card
    // @effects memo_edit_patches_memo
    it('메모 편집은 초안을 PATCH /memo 로 저장하고 상세를 다시 받는다', () => {
        const edit = byId(memo, 'memo_edit_button')!;
        expect(evaluate(edit.if, ctxFor(fixture(), { _local: {} }))).toBe(true);
        expect(evaluate(edit.if, ctxFor(fixture({ abilities: { can_update: false } }), { _local: {} }))).toBe(false);
        const call = apiCall(memo, '/{{route.id}}/memo', 'PATCH')!;
        expect(call.params.body).toEqual({ admin_memo: "{{_local.memoDraft ?? ''}}" });
        expect(actions(call.onSuccess).some((a) => a.handler === 'refetchDataSource' && a.params?.dataSourceId === 'personalPayment')).toBe(true);
    });

    // @scenario surface=mileage_card
    // @effects mileage_card_member_only
    it('마일리지 카드는 회원 받는 사람 건에만 보인다', () => {
        const node = byId(mileage, 'mileage_card')!;
        expect(evaluate(node.if, ctxFor(fixture({ mileage: { is_member: true } })))).toBe(true);
        expect(evaluate(node.if, ctxFor(fixture({ mileage: { is_member: false } })))).toBe(false);
    });

    // @scenario surface=mileage_card
    // @effects mileage_card_links_each_transaction_and_shows_use_state_and_skip_reason
    it('거래마다 회원 마일리지 내역 화면을 그 거래로 거른 주소로 열고, 사용 보류/확정과 적립 제외 사유를 보인다', () => {
        const mk = (m: AnyNode) => ctxFor(fixture({ mileage: { is_member: true, user_id: 42, transactions: [], ...m } }));
        // 거래 링크 — 회원 번호·유형 분류·그날 하루(그 화면 필터: search_field=member_id·type·start_date·end_date)
        const link = byId(mileage, 'mileage_transaction_link_{{tx.id}}')!;
        expect(link.name).toBe('A');
        const tx = { id: 7, type: 'personal_payment_use', category: 'use', date: '2026-12-20', amount: -3000 };
        const href = String(link.props.href).replace(/\{\{([\s\S]*?)\}\}/g, (_m: string, e: string) => String(evaluate(`{{${e}}}`, { ...mk({}), tx } as AnyNode)));
        expect(href).toBe('/admin/ecommerce/mileage-transactions?search_field=member_id&search_keyword=42&type=use&start_date=2026-12-20&end_date=2026-12-20');
        expect(JSON.stringify(link)).toContain('tx.type_label');
        // 사용 상태 — 보류(입금 대기 중)·확정(결제 완료)·없음
        const status = byId(mileage, 'mileage_use_status')!;
        expect(evaluate(status.if, mk({ use_status: 'held' }))).toBe(true);
        expect(evaluate(status.if, mk({ use_status: null }))).toBe(false);
        const badge = status.children.find((c: AnyNode) => c.name === 'Badge');
        expect(evaluate(badge.text, mk({ use_status: 'held' }))).toBe('sirsoft-ecommerce.admin.personal_payment_detail.mileage.use_status.held');
        expect(evaluate(badge.props.variant, mk({ use_status: 'held' }))).toBe('warning');
        expect(evaluate(badge.text, mk({ use_status: 'confirmed' }))).toBe('sirsoft-ecommerce.admin.personal_payment_detail.mileage.use_status.confirmed');
        expect(evaluate(badge.props.variant, mk({ use_status: 'confirmed' }))).toBe('success');
        // 적립 제외 사유
        const skip = byId(mileage, 'mileage_earn_skipped_reason')!;
        expect(evaluate(skip.if, mk({ earn_skipped_reason: null }))).toBe(false);
        for (const reason of ['no_earn_payment_method', 'points_used']) {
            expect(evaluate(skip.if, mk({ earn_skipped_reason: reason }))).toBe(true);
            expect(evaluate(skip.text, mk({ earn_skipped_reason: reason }))).toBe(`sirsoft-ecommerce.admin.personal_payment_detail.mileage.earn_skipped.${reason}`);
            expect((koDetail as AnyNode).mileage.earn_skipped[reason], reason).toBeTruthy();
            expect((enDetail as AnyNode).mileage.earn_skipped[reason], reason).toBeTruthy();
        }
        for (const st of ['held', 'confirmed', 'restored']) {
            expect((koDetail as AnyNode).mileage.use_status[st], st).toBeTruthy();
            expect((enDetail as AnyNode).mileage.use_status[st], st).toBeTruthy();
        }
    });

    // @scenario surface=activity_log
    // @effects activity_log_sort_and_per_page_refetch
    it('로그 정렬·쪽당 건수·쪽 이동이 지역 상태를 바꾸고 로그를 다시 받는다', () => {
        for (const id of ['log_sort_select', 'log_per_page_select']) {
            const node = byId(activityLog, id)!;
            expect(actions(node).some((a) => a.handler === 'refetchDataSource' && a.params?.dataSourceId === 'personalPaymentLogs'), id).toBe(true);
        }
        expect(JSON.stringify(byId(activityLog, 'log_pagination'))).toContain('personalPaymentLogs');
    });
});

/**
 * 주문 상세와 같은 탭 구조 — 개인결제 상세도 주문 상세(주문정보 · 결제정보 · 클레임내역 · 활동 로그)처럼 탭으로 구역을 가른다.
 * 탭 배열과 구역 존재가 같은 조건으로 갈리는지, 기존 카드 9종·머리 동작이 모두 남는지 본다.
 */
describe('개인결제 상세 — 주문 상세와 같은 탭 구조', () => {
    // @scenario surface=detail_tabs
    // @effects detail_tabs_stick_below_admin_header
    it('탭 막대가 스크롤 영역 맨 위에 고정되고, 클릭 이동·스크롤 추적 오프셋이 고정 탭 높이에 맞다 (주문·클레임 상세·상품 폼과 함께)', () => {
        // 두 상세 화면 모두 탭이 스크롤과 함께 사라졌다(기본 className = 고정 없음, 주문 상세는 머리 묶음 안이라 부모 경계에 막힘)
        // 이미 고정이던 클레임 상세·상품 폼도 오프셋이 기본값 120 이라 탭 이동 뒤 고정 탭 아래 약 80px 틈이 났다 — 같은 값으로 맞춘다
        for (const [name, layout, wrapperId, navId] of [
            ['개인결제', detail, 'personal_payment_detail_content', 'tab_navigation'],
            ['주문', orderDetail, 'order_detail_wrapper', 'tab_navigation'],
            ['클레임', claimDetail, 'claim_detail_wrapper', 'claim_tab_navigation'],
            ['상품 폼', productForm, 'product_form_content', 'tab_navigation'],
        ] as const) {
            const nav = byId(layout, navId)!;
            const classes = String(nav.props?.className ?? '').split(/\s+/);
            expect(classes, name).toContain('ecommerce-sticky-tab-nav');
            expect(classes, name).toContain('ecommerce-tab-nav-default');
            // 머리 묶음(page_header_section) 안이면 sticky 가 그 묶음 높이 안에서만 붙는다 — 화면 감싸개의 직계 자식이어야 한다
            const wrapper = byId(layout, wrapperId)!;
            expect(asArray(wrapper.children).some((c: AnyNode) => c?.id === navId), name).toBe(true);
            // 스크롤은 관리자 상단 바 아래 right_content_area 가 한다 — 추적·이동 모두 그 영역 기준
            expect(nav.props?.scrollContainerId, name).toBe('right_content_area');
            // 넓은 화면 탭 줄 약 40px → 56, 좁은 화면 「섹션 이동」 상자 약 66px → 84/80 (종전 120 은 고정 탭 아래 80px 틈)
            expect(nav.props?.scrollOffset, name).toBe(56);
            expect(nav.props?.scrollSpyOffset, name).toBe(56);
            expect(nav.responsive?.['-767']?.props, name).toEqual({ scrollOffset: 84, scrollSpyOffset: 80 });
        }
        // 개인결제 감싸개는 1023px 이하에서 여백 16px(compact) — 막대 좌우 당김·여백도 16px 로 맞춰 가로 넘침을 막는다
        const ppNav = byId(detail, 'tab_navigation')!;
        expect(ppNav.responsive?.['-767']?.classMerge).toBe('ecommerce:-mx-4 ecommerce:px-4');
        expect(ppNav.responsive?.['768-1023']?.classMerge).toBe('ecommerce:-mx-4 ecommerce:px-4');
    });

    // @scenario surface=detail_tabs
    // @effects detail_tabs_match_order_detail_pattern
    it('탭 부품·스크롤 추적 설정이 주문 상세와 같고, 탭 id 마다 같은 이름의 구역이 있다', () => {
        const ppNav = byId(detail, 'tab_navigation');
        const orderNav = byId(orderDetail, 'tab_navigation');
        expect(ppNav?.name).toBe('TabNavigationScroll');
        expect(ppNav?.name).toBe(orderNav?.name);
        for (const key of ['enableScrollSpy', 'scrollSpyOffset', 'sectionIdPrefix']) {
            expect(ppNav?.props?.[key], key).toEqual(orderNav?.props?.[key]);
        }
        expect(ppNav?.props?.tabs).toBe('{{_computed.ppDetailTabs ?? []}}');

        const tabsExpr = (detail as AnyNode).computed.ppDetailTabs as string;
        const visibleExpr = (detail as AnyNode).computed.ppRefundsVisible as string;
        const paid = fixture({ status: 'paid', refunds: [{ id: 1 }, { id: 2 }] });
        const ctx = (data: AnyNode) => {
            const base = ctxFor(data);
            return { ...base, _computed: { ppRefundsVisible: evaluate(visibleExpr, base) } };
        };
        const pendingTabs = evaluate(tabsExpr, ctx(STATES.pending)) as AnyNode[];
        const paidTabs = evaluate(tabsExpr, ctx(paid)) as AnyNode[];
        // 순서는 주문 상세와 같다: 정보 → 결제 → (클레임 자리의) 환불 → 활동 로그
        expect(pendingTabs.map((t) => t.id)).toEqual(['basic_info', 'payment_info', 'activity_log']);
        expect(paidTabs.map((t) => t.id)).toEqual(['basic_info', 'payment_info', 'refunds', 'activity_log']);
        expect(paidTabs[2].label).toBe('sirsoft-ecommerce.admin.personal_payment_detail.tabs.refunds (2)');

        const content = byId(detail, 'tab_content_area');
        for (const id of ['basic_info', 'payment_info', 'refunds', 'activity_log']) {
            const section = byId(content, `section_${id}`);
            expect(section, id).toBeTruthy();
            expect(section?.props?.['data-section-id'] ?? id).toBe(id);
        }
        // 환불 구역은 탭과 같은 조건이고, 그 조건은 환불 카드의 표시 조건과 같다
        expect(byId(content, 'section_refunds')?.if).toBe('{{_computed.ppRefundsVisible}}');
        expect(visibleExpr).toBe(byId(refunds, 'refunds_card')?.if);
    });

    // @scenario surface=detail_tabs
    // @effects detail_tabs_keep_every_card_and_action
    it('기존 카드 9종과 머리 동작(목록·복제·수정·취소·삭제)이 모두 남고, 탭 이름이 ko·en 에 있다', () => {
        const content = JSON.stringify(byId(detail, 'tab_content_area'));
        for (const name of ['basic_info', 'recipient', 'link', 'memo', 'payment_info', 'mileage', 'cash_receipt', 'refunds', 'activity_log']) {
            expect(content, name).toContain(`_partial_${name}.json`);
        }
        for (const id of ['list_button', 'copy_button', 'edit_button', 'cancel_button', 'delete_button', 'after_banner_send_button']) {
            expect(byId(detail, id), id).toBeTruthy();
        }
        for (const key of ['basic_info', 'payment_info', 'refunds', 'activity_log']) {
            expect((koDetail as AnyNode).tabs?.[key], `ko ${key}`).toBeTruthy();
            expect((enDetail as AnyNode).tabs?.[key], `en ${key}`).toBeTruthy();
        }
    });
});
