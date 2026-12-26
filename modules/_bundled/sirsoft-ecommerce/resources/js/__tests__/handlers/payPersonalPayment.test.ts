// e2e:allow 개인결제 결제 링크의 PG 결제창 진입 — 외부 PG 결제창이라 spec 으로 재현하지 않고 Chrome MCP 실측과 Vitest 로 고정한다.
/**
 * payPersonalPayment 핸들러 테스트 (개인결제 결제 링크)
 *
 * @description
 * 결제 링크 화면의 [결제하기]·[마일리지로 결제] 가 조용히 깨지는 축을 고정한다:
 *  - 더블클릭으로 두 번 나가면 서버가 앞 시도를 닫고 새 시도로 바꿔 먼저 뜬 결제창이 끊긴다.
 *  - PG 수단은 서버가 지목한 결제 플러그인 핸들러로 결제창 데이터를 넘기고, 결제창이 뜨는 동안 진행 표시를 내리지 않는다.
 *  - 무통장(입금 대기)·마일리지 전액(결제 완료)은 결제창 없이 끝나므로 화면 데이터를 다시 읽는다 — 안 읽으면 결제 칸이 그대로 남는다.
 *  - 4xx 는 사유를 화면에 남기고(마일리지 불허·규칙 위반 포함), 금액이 바뀌었으면 다시 읽고 배너를 세운다. 5xx 는 토스트.
 *
 * 시나리오 축: surface=personal_payment_pay_handler (마킹은 각 시험 바로 앞 주석)
 * 재는 효과: personal_payment_pay_double_click_guard, personal_payment_pay_pg_dispatch,
 *   personal_payment_pay_dbank_refetch, personal_payment_pay_full_mileage_refetch,
 *   personal_payment_pay_4xx_inline, personal_payment_pay_amount_changed_refetch, personal_payment_pay_5xx_toast,
 *   personal_payment_pay_guest_privacy_consent
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect, beforeEach, vi } from 'vitest';
import { payPersonalPaymentHandler, buildPersonalPaymentPayBody } from '../../handlers/personalPaymentHandlers';

let mockLocalState: Record<string, any> = {};

const mockG7Core = {
    state: {
        getLocal: () => mockLocalState,
        setLocal: vi.fn((updates: Record<string, any>) => {
            mockLocalState = { ...mockLocalState, ...updates };
        }),
        get: vi.fn(() => ({})),
    },
    api: { post: vi.fn() },
    toast: { success: vi.fn(), error: vi.fn(), warning: vi.fn() },
    dispatch: vi.fn(),
    t: vi.fn((key: string) => key),
    createLogger: () => ({ log: vi.fn(), warn: vi.fn(), error: vi.fn() }),
};

const TOKEN = 'AbCdEfGhIjKlMnOpQrStUvWxYz0123456789_-abcde';
const PAY_URL = `/api/modules/sirsoft-ecommerce/personal-payments/${TOKEN}/pay`;

/** 기본 파라미터 — 카드 · 5,000원 · 마일리지 없음 */
function params(extra: Record<string, unknown> = {}) {
    return {
        handler: 'sirsoft-ecommerce.payPersonalPayment',
        params: {
            token: TOKEN,
            paymentMethod: 'card',
            expectedAmount: 5000,
            mileageAmount: 0,
            refreshDataSourceId: 'personalPayment',
            ...extra,
        },
    };
}

/** 거절 응답 대역 — 서버는 거절 코드를 `data.code` 에 싣는다 */
function rejection(status: number, code: string, message: string) {
    return { response: { status, data: { success: false, message, errors: { code }, data: { code } } } };
}

const refetchCall = { handler: 'refetchDataSource', params: { dataSourceId: 'personalPayment' } };

describe('payPersonalPaymentHandler', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        mockLocalState = {};
        (window as any).G7Core = mockG7Core;
    });

    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_double_click_guard
    it('더블클릭 — 진행 중이면 두 번째 클릭은 나가지 않는다', async () => {
        mockLocalState = { isPayingPersonalPayment: true };

        await payPersonalPaymentHandler(params(), {} as any);

        expect(mockG7Core.api.post).not.toHaveBeenCalled();
    });

    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_double_click_guard
    it('토큰이 없으면 보내지 않는다', async () => {
        await payPersonalPaymentHandler(params({ token: '' }), {} as any);

        expect(mockG7Core.api.post).not.toHaveBeenCalled();
    });

    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_pg_dispatch
    it('PG — 결제 시작 주소로 본문을 보내고, 서버가 지목한 결제 플러그인 핸들러로 결제창 데이터를 넘긴다', async () => {
        mockG7Core.api.post.mockResolvedValue({
            success: true,
            data: {
                status: 'pending',
                requires_pg_payment: true,
                pg_payment_handler: 'example-pg.requestPayment',
                pg_payment_data: { order_number: 'PP20261220-0001', amount: 5000, payment_context: 'personal_payment' },
            },
        });

        await payPersonalPaymentHandler(params(), {} as any);

        expect(mockG7Core.api.post).toHaveBeenCalledWith(PAY_URL, {
            payment_method: 'card',
            expected_amount: 5000,
            mileage_amount: 0,
        });
        expect(mockG7Core.dispatch).toHaveBeenCalledWith({
            handler: 'example-pg.requestPayment',
            params: { pgPaymentData: { order_number: 'PP20261220-0001', amount: 5000, payment_context: 'personal_payment' } },
            errorHandling: { default: { handler: 'suppress' } },
        });
        // 결제창이 뜨는 동안 버튼이 살아나면 같은 건으로 두 번 진입한다 — 진행 표시를 내리지 않는다.
        expect(mockLocalState.isPayingPersonalPayment).toBe(true);
        // 결제창으로 넘어갔으므로 다시 읽지 않는다.
        expect(mockG7Core.dispatch).toHaveBeenCalledTimes(1);
    });

    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_pg_dispatch
    it('PG — 결제 플러그인이 결제창을 열기 전에 실패하면 진행 표시를 내리고 그 문구를 남긴다', async () => {
        mockG7Core.api.post.mockResolvedValue({
            success: true,
            data: { requires_pg_payment: true, pg_payment_handler: 'example-pg.requestPayment', pg_payment_data: {} },
        });
        mockG7Core.dispatch.mockResolvedValueOnce({
            success: false,
            error: { message: 'Failed to execute action', originalError: { message: '결제창을 열지 못했습니다.' } },
        });

        await payPersonalPaymentHandler(params(), {} as any);

        expect(mockLocalState.isPayingPersonalPayment).toBe(false);
        expect(mockLocalState.personalPaymentError).toBe('결제창을 열지 못했습니다.');
    });

    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_dbank_refetch
    it('무통장 — 입금자명·계좌를 싣고, 입금 대기 응답이면 화면을 다시 읽는다', async () => {
        mockG7Core.api.post.mockResolvedValue({
            success: true,
            data: { status: 'waiting_deposit', requires_pg_payment: false, pg_payment_handler: null, deposit: { bank_name: '국민' } },
        });

        await payPersonalPaymentHandler(params({ paymentMethod: 'dbank', depositorName: ' 홍길동 ', bankAccount: '123-45' }), {} as any);

        expect(mockG7Core.api.post).toHaveBeenCalledWith(PAY_URL, {
            payment_method: 'dbank',
            expected_amount: 5000,
            mileage_amount: 0,
            depositor_name: '홍길동',
            bank_account: '123-45',
        });
        expect(mockLocalState.isPayingPersonalPayment).toBe(false);
        expect(mockG7Core.dispatch).toHaveBeenCalledWith(refetchCall);
        // 입금 대기는 결제 완료가 아니다 — 완료 토스트를 띄우지 않는다.
        expect(mockG7Core.toast.success).not.toHaveBeenCalled();
    });

    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_full_mileage_refetch
    it('마일리지 전액 — 결제창 없이 완료되면 완료를 알리고 화면을 다시 읽는다', async () => {
        mockG7Core.api.post.mockResolvedValue({
            success: true,
            data: { status: 'paid', requires_pg_payment: false, pg_payment_handler: null, pg_payment_data: null },
        });

        await payPersonalPaymentHandler(params({ paymentMethod: '', mileageAmount: 5000 }), {} as any);

        expect(mockG7Core.api.post).toHaveBeenCalledWith(PAY_URL, {
            payment_method: null,
            expected_amount: 5000,
            mileage_amount: 5000,
        });
        expect(mockG7Core.dispatch).toHaveBeenCalledTimes(1);
        expect(mockG7Core.dispatch).toHaveBeenCalledWith(refetchCall);
        expect(mockG7Core.toast.success).toHaveBeenCalled();
        expect(mockLocalState.isPayingPersonalPayment).toBe(false);
    });

    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_4xx_inline
    it.each([
        [403, 'mileage_not_allowed', '받는 분 계정으로 로그인해야 마일리지를 쓸 수 있습니다.'],
        [422, 'mileage_invalid', '마일리지는 100원 단위로 쓸 수 있습니다.'],
        [422, 'payment_method_not_allowed', '쓸 수 없는 결제수단입니다.'],
    ])('4xx %s %s — 사유를 화면에 남기고 토스트는 띄우지 않으며 다시 읽지 않는다', async (status, code, message) => {
        mockG7Core.api.post.mockRejectedValue(rejection(status, code, message));

        await payPersonalPaymentHandler(params({ mileageAmount: 1000 }), {} as any);

        expect(mockLocalState.isPayingPersonalPayment).toBe(false);
        expect(mockLocalState.personalPaymentError).toBe(message);
        expect(mockLocalState.personalPaymentErrorCode).toBe(code);
        expect(mockLocalState.personalPaymentAmountChanged).toBe(false);
        expect(mockG7Core.toast.error).not.toHaveBeenCalled();
        expect(mockG7Core.dispatch).not.toHaveBeenCalled();
    });

    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_4xx_inline
    it.each([
        [410, 'expired', '결제 기한이 지났습니다.'],
        [409, 'already_paid', '이미 결제된 요청입니다.'],
        [409, 'not_payable', '결제할 수 있는 상태가 아닙니다.'],
    ])('4xx %s %s — 상태가 바뀐 거절은 사유를 남기고 화면을 다시 읽는다', async (status, code, message) => {
        mockG7Core.api.post.mockRejectedValue(rejection(status, code, message));

        await payPersonalPaymentHandler(params(), {} as any);

        expect(mockLocalState.personalPaymentError).toBe(message);
        expect(mockG7Core.dispatch).toHaveBeenCalledWith(refetchCall);
    });

    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_bank_account_refetch
    it('고른 입금 계좌가 사라짐(422 bank_account_not_available) — 사유를 남기고, 고른 계좌를 비우고, 계좌 목록을 다시 읽는다', async () => {
        mockLocalState = { ppBankAccount: '111-1111-1111' };
        mockG7Core.api.post.mockRejectedValue(rejection(422, 'bank_account_not_available', '입금 계좌를 다시 선택해주세요.'));

        await payPersonalPaymentHandler(params({ paymentMethod: 'dbank', bankAccount: '111-1111-1111' }), {} as any);

        expect(mockLocalState.personalPaymentError).toBe('입금 계좌를 다시 선택해주세요.');
        expect(mockLocalState.ppBankAccount).toBeNull();
        expect(mockG7Core.dispatch).toHaveBeenCalledWith(refetchCall);
    });

    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_amount_changed_refetch
    it('금액 바뀜(409 amount_changed) — 다시 읽고 금액 바뀜 배너를 세운다', async () => {
        mockG7Core.api.post.mockRejectedValue(rejection(409, 'amount_changed', '결제 금액이 바뀌었습니다.'));

        await payPersonalPaymentHandler(params(), {} as any);

        expect(mockLocalState.personalPaymentAmountChanged).toBe(true);
        expect(mockLocalState.personalPaymentErrorCode).toBe('amount_changed');
        expect(mockG7Core.dispatch).toHaveBeenCalledWith(refetchCall);
        expect(mockG7Core.toast.error).not.toHaveBeenCalled();
    });

    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_guest_privacy_consent
    it('비회원 동의 없음(422 guest_privacy_agreed) — 단추 위 칸이 아니라 체크 아래 칸에 남기고, 체크를 풀고 다시 읽는다', async () => {
        mockLocalState = { ppGuestPrivacyAgreedText: '옛 문구' };
        mockG7Core.api.post.mockRejectedValue({
            response: { status: 422, data: { success: false, message: '개인정보 수집·이용에 동의해 주세요.', errors: { guest_privacy_agreed: ['개인정보 수집·이용에 동의해 주세요.'] } } },
        });

        await payPersonalPaymentHandler(params({ guestPrivacyText: '수집 항목: 이름', guestPrivacyAgreed: false }), {} as any);

        expect(mockLocalState.ppGuestPrivacyError).toBe('개인정보 수집·이용에 동의해 주세요.');
        expect(mockLocalState.personalPaymentError).toBeNull();
        expect(mockLocalState.ppGuestPrivacyAgreedText).toBeNull();
        expect(mockLocalState.isPayingPersonalPayment).toBe(false);
        expect(mockG7Core.dispatch).toHaveBeenCalledWith(refetchCall);
        expect(mockG7Core.toast.error).not.toHaveBeenCalled();
    });

    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_guest_privacy_consent
    it('다른 422 사유는 종전처럼 단추 위 칸에 남고 동의 칸·체크는 건드리지 않는다', async () => {
        mockLocalState = { ppGuestPrivacyAgreedText: '수집 항목: 이름', ppGuestPrivacyError: '이전 오류' };
        mockG7Core.api.post.mockRejectedValue(rejection(422, 'payment_method_not_allowed', '이 결제수단은 쓸 수 없습니다.'));

        await payPersonalPaymentHandler(params(), {} as any);

        expect(mockLocalState.personalPaymentError).toBe('이 결제수단은 쓸 수 없습니다.');
        expect(mockLocalState.ppGuestPrivacyError).toBeNull();
        expect(mockLocalState.ppGuestPrivacyAgreedText).toBe('수집 항목: 이름');
        expect(mockG7Core.dispatch).not.toHaveBeenCalled();
    });

    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_5xx_toast
    it('5xx — 화면에 남기지 않고 토스트로만 알린다', async () => {
        mockG7Core.api.post.mockRejectedValue({ response: { status: 500, data: { message: 'Server Error' } } });

        await payPersonalPaymentHandler(params(), {} as any);

        expect(mockLocalState.isPayingPersonalPayment).toBe(false);
        expect(mockLocalState.personalPaymentError).toBeNull();
        expect(mockG7Core.toast.error).toHaveBeenCalledWith('Server Error');
        expect(mockG7Core.dispatch).not.toHaveBeenCalled();
    });

    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_5xx_toast
    it('연결 끊김(상태 없음) — 내부 문구 대신 일반 안내 토스트', async () => {
        mockG7Core.api.post.mockRejectedValue(new Error('Network Error'));

        await payPersonalPaymentHandler(params(), {} as any);

        expect(mockLocalState.personalPaymentError).toBeNull();
        expect(mockG7Core.toast.error).toHaveBeenCalledWith('결제를 처리하지 못했습니다. 잠시 후 다시 시도해 주세요.');
    });
});

describe('buildPersonalPaymentPayBody', () => {
    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_pg_dispatch
    it('현금영수증은 현금성 수단을 고르고 신청했을 때만 싣는다', () => {
        const receipt = { cashReceiptRequested: true, cashReceiptType: 'income', cashReceiptIdentifierType: 'phone', cashReceiptIdentifier: '010-1234-5678' };

        expect(buildPersonalPaymentPayBody({ paymentMethod: 'bank', expectedAmount: 5000, ...receipt }).cash_receipt).toEqual({
            type: 'income', identifier_type: 'phone', identifier: '010-1234-5678',
        });
        expect(buildPersonalPaymentPayBody({ paymentMethod: 'card', expectedAmount: 5000, ...receipt }).cash_receipt).toBeUndefined();
        expect(buildPersonalPaymentPayBody({ paymentMethod: 'vbank', expectedAmount: 5000, ...receipt, cashReceiptRequested: false }).cash_receipt).toBeUndefined();
    });

    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_guest_privacy_consent
    it('동의 두 키(guest_privacy_agreed·guest_privacy_text)는 동의를 받는 화면(문구가 있을 때)만 싣는다 — 회원 개인결제는 싣지 않는다', () => {
        const guest = buildPersonalPaymentPayBody({ paymentMethod: 'card', expectedAmount: 5000, guestPrivacyText: '수집 항목: 이름', guestPrivacyAgreed: true });
        expect(guest.guest_privacy_agreed).toBe(true);
        expect(guest.guest_privacy_text).toBe('수집 항목: 이름');

        const unchecked = buildPersonalPaymentPayBody({ paymentMethod: 'card', expectedAmount: 5000, guestPrivacyText: '수집 항목: 이름' });
        expect(unchecked.guest_privacy_agreed).toBe(false);

        const member = buildPersonalPaymentPayBody({ paymentMethod: 'card', expectedAmount: 5000, guestPrivacyText: '', guestPrivacyAgreed: true });
        expect(member).not.toHaveProperty('guest_privacy_agreed');
        expect(member).not.toHaveProperty('guest_privacy_text');
    });

    // @scenario surface=personal_payment_pay_handler
    // @effects personal_payment_pay_dbank_refetch
    it('입금자명·계좌는 무통장일 때만 싣는다', () => {
        const body = buildPersonalPaymentPayBody({ paymentMethod: 'card', expectedAmount: 5000, depositorName: '홍길동', bankAccount: '1' });

        expect(body).not.toHaveProperty('depositor_name');
        expect(body).not.toHaveProperty('bank_account');
    });
});
