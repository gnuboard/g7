// e2e:allow INIpay PRO 결제창은 외부 PG 화면이고 테스트 MID 결제도 실승인되어 spec 으로 재현하지 않는다 — 결제창 진입은 브라우저 실측 매트릭스, 승인은 실결제로 확인한다.
/**
 * INIpay PRO 결제창 진입
 *
 * 어떤 결제를 PRO 로 여는지, SDK 로 넘기는 요청이 매뉴얼과 맞는지, 닫힌 뒤 다시 열 때 SDK 를
 * 재로드하지 않는지를 검증한다. 결제창 자체는 외부 PG 화면이라 브라우저 실측으로 확인한다.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import {
    buildProReserved,
    requestPaymentHandler,
    shouldUseProPayment,
} from '../../handlers/requestPayment';
import { clearMobilePaymentReturnPending, markStandardPaySdkForReload } from '../../paymentDomCleanup';

const SITE = 'https://shop.example.test';
const SDK_URL = 'https://paypro.inicis.com/std/payment/js/INIPayPro_v2.js';

const CONFIG = {
    mid: 'INIpayTest',
    sdk_url: 'https://stgstdpay.inicis.com/stdjs/INIStdPay.js',
    pro_enabled: true,
    pro_sdk_url: SDK_URL,
    use_escrow: false,
    use_credit_point: false,
    japan_enabled: false,
    japan_mid: '',
    callback_urls: {
        signature: `${SITE}/api/plugins/sirsoft-pay_kginicis/payment/signature`,
        close_report: `${SITE}/api/plugins/sirsoft-pay_kginicis/payment/close-report`,
        callback: `${SITE}/plugins/sirsoft-pay_kginicis/payment/callback`,
        close: `${SITE}/plugins/sirsoft-pay_kginicis/payment/close`,
        mobile_signature: `${SITE}/api/plugins/sirsoft-pay_kginicis/payment/mobile/signature`,
        mobile_callback: `${SITE}/plugins/sirsoft-pay_kginicis/payment/mobile/callback`,
        mobile_vbank_notify: `${SITE}/plugins/sirsoft-pay_kginicis/payment/mobile/vbank-notify`,
        pro_callback: `${SITE}/plugins/sirsoft-pay_kginicis/payment/pro/callback`,
        pro_close: `${SITE}/shop/checkout`,
    },
};

const PAYMENT = {
    payment_method: 'card',
    order_number: 'ORD-PRO-001',
    order_name: '테스트 상품',
    amount: 10000,
    customer_name: '홍길동',
    customer_phone: '010-1234-5678',
    customer_email: 'buyer@example.com',
};

/** @returns 전역 대역에 접근하는 window */
function win(): Record<string, any> {
    return window as unknown as Record<string, any>;
}

describe('shouldUseProPayment', () => {
    const decide = (overrides: Record<string, unknown>, method = 'card', isMobile = false): boolean =>
        shouldUseProPayment({ ...CONFIG, ...overrides } as any, { ...PAYMENT, ...overrides } as any, method, isMobile);

    // @scenario flow=pro_routing
    // @effects pro_routing_keeps_unsupported_payments_on_the_legacy_module
    it('해시키가 없는 상점은 기존 결제 모듈을 쓴다', () => {
        expect(decide({ pro_enabled: true })).toBe(true);
        expect(decide({ pro_enabled: false })).toBe(false);
    });

    // @scenario flow=pro_routing
    // @effects pro_routing_keeps_unsupported_payments_on_the_legacy_module
    it('코드를 아는 간편결제만 PRO 로 연다', () => {
        expect(decide({}, 'kginicis_kakaopay')).toBe(true);
        expect(decide({}, 'kginicis_samsung_pay')).toBe(true);
        expect(decide({}, 'kginicis_lpay')).toBe(true);
        expect(decide({}, 'kginicis_naverpay')).toBe(true);
        expect(decide({}, 'kginicis_unknown_pay')).toBe(false);
    });

    // @scenario flow=pro_routing
    // @effects pro_routing_keeps_unsupported_payments_on_the_legacy_module
    it('소액 승인 검증 전에는 1,000원 미만 결제를 기존 모듈에 남긴다', () => {
        expect(decide({ amount: 999 })).toBe(false);
        expect(decide({ amount: 1000 })).toBe(true);
    });

    // @scenario flow=pro_routing
    // @effects pro_credit_point_fallback_applies_only_to_pc_card
    it('카드 포인트가 켜진 상점은 PC 일반 카드만 기존 결제창으로 연다', () => {
        expect(decide({ use_credit_point: true }, 'card', false)).toBe(false);
        expect(decide({ use_credit_point: true }, 'card', true)).toBe(true);
    });

    // @scenario flow=pro_routing
    // @effects pro_credit_point_fallback_applies_only_to_pc_card
    it.each([
        'bank', 'vbank', 'phone', 'kginicis_samsung_pay', 'kginicis_lpay', 'kginicis_kakaopay', 'kginicis_naverpay',
    ])('카드 포인트가 켜져도 PC %s는 자체 PRO 진입 조건을 따른다', (method) => {
        expect(decide({ use_credit_point: true, amount: 1000 }, method)).toBe(true);
        expect(decide({ use_credit_point: true, amount: 999 }, method)).toBe(false);
        expect(decide({ use_credit_point: true, pro_enabled: false }, method)).toBe(false);
    });
});

describe('buildProReserved', () => {
    const reserved = (overrides: Record<string, unknown>, method = 'card', config: Record<string, unknown> = {}): Record<string, string> =>
        JSON.parse(buildProReserved({ ...CONFIG, ...config } as any, { ...PAYMENT, ...overrides } as any, method, false));

    // @scenario flow=pro_request
    // @effects pro_reserved_is_json_with_valid_buyer_fields_only
    it('구매자 정보를 JSON 으로 싣고 전화번호는 숫자만 남긴다', () => {
        expect(reserved({})).toEqual({ email: 'buyer@example.com', phonenum: '01012345678' });
    });

    // @scenario flow=pro_request
    // @effects pro_reserved_is_json_with_valid_buyer_fields_only
    it('SDK 가 거부할 이메일·전화번호는 싣지 않는다', () => {
        expect(reserved({ customer_email: 'not-an-email', customer_phone: '123' })).toEqual({});
    });

    // @scenario flow=pro_request
    // @effects pro_reserved_carries_the_payment_options
    it('간편결제는 에스크로를 빼고, 일반 결제는 에스크로를 싣는다', () => {
        expect(reserved({}, 'kginicis_kakaopay', { use_escrow: true }).useescrow).toBeUndefined();
        expect(reserved({}, 'card', { use_escrow: true }).useescrow).toBe('Y');
    });

    // @scenario flow=pro_request
    // @effects pro_pc_easy_pay_opens_directly
    it.each([
        ['kginicis_samsung_pay', 'B'],
        ['kginicis_lpay', 'L'],
        ['kginicis_kakaopay', 'O'],
        ['kginicis_naverpay', 'N'],
    ])('PC %s 는 신용카드 선택 화면 없이 %s 로 바로 연다', (method, code) => {
        const options = JSON.parse(buildProReserved(CONFIG as any, PAYMENT as any, method, false));

        expect(options.d_easypay).toBe(code);
        expect(options.only_cardcode).toBeUndefined();
    });

    // @scenario flow=pro_request
    // @effects pro_mobile_easy_pay_goes_directly
    it.each([
        ['kginicis_samsung_pay', 'B'], ['kginicis_lpay', 'L'],
        ['kginicis_kakaopay', 'O'], ['kginicis_naverpay', 'N'],
    ])('모바일 %s 는 기존처럼 d_easypay %s 로 바로 연다', (method, code) => {
        const options = JSON.parse(buildProReserved(CONFIG as any, PAYMENT as any, method, true));

        expect(options.d_easypay).toBe(code);
        expect(options.only_cardcode).toBeUndefined();
    });

    // @scenario flow=pro_request
    // @effects pro_reserved_carries_the_payment_options
    it('가상계좌는 주문 입금 기한을 계좌 만료 시각으로 싣는다', () => {
        const options = reserved({ vbank_due_at: '2026-11-08T23:59:00+09:00' }, 'vbank');

        expect(options.vbank_dt).toBe('20261108');
        expect(options.vbank_tm).toBe('2359');
    });
});

describe('PC PRO 간편결제 팝업 수명', () => {
    let sdk: Record<string, any>;
    let createPopup: ReturnType<typeof vi.fn>;
    let viewOff: ReturnType<typeof vi.fn>;
    let apiPost: ReturnType<typeof vi.fn>;
    let setLocal: ReturnType<typeof vi.fn>;
    let modalOpen: ReturnType<typeof vi.fn>;
    let mode: 'open' | 'first-blocked' | 'second-blocked';

    const pay = (): Promise<void> => requestPaymentHandler({
        params: { pgPaymentData: { ...PAYMENT, payment_method: 'kginicis_kakaopay' } },
    });

    beforeEach(() => {
        mode = 'open';
        window.history.replaceState({}, '', '/shop/checkout');
        createPopup = vi.fn(() => {
            // 실제 SDK: 첫 open 차단은 viewOff 없이, 두 번째 차단은 viewOff 후 POPUP_FAIL을 호출한다.
            if (mode !== 'open') {
                if (mode === 'second-blocked') sdk.viewOff();
                sdk.closeCallback?.({ P_STATUS: 'POPUP_FAIL', P_RMESG: '팝업 생성에 실패하였습니다.' });
            }
        });
        viewOff = vi.fn();
        sdk = {
            boolInitDone: true,
            closeCallback: null,
            createPopup,
            viewOff,
            requestPayment: vi.fn(() => {
                sdk.closeCallback = null;
                sdk.createPopup();
            }),
        };
        apiPost = vi.fn().mockResolvedValue({ data: { chkfake: 'CHKFAKE' } });
        setLocal = vi.fn();
        modalOpen = vi.fn();
        win().INIPayPro = sdk;
        win().$ = () => undefined;
        win().G7Core = {
            api: { get: vi.fn().mockResolvedValue({ data: CONFIG }), post: apiPost },
            asset: { loadScript: vi.fn() },
            state: { get: () => ({ shopBase: '/shop' }), setLocal },
            modal: { open: modalOpen },
        };
        vi.spyOn(console, 'info').mockImplementation(() => {});
        vi.spyOn(console, 'warn').mockImplementation(() => {});
    });

    afterEach(() => {
        window.dispatchEvent(new Event('pagehide'));
        delete win().INIPayPro;
        delete win().$;
        delete win().G7Core;
        window.sessionStorage.clear();
        document.body.innerHTML = '';
        vi.restoreAllMocks();
    });

    // @scenario flow=pro_sdk
    // @effects pro_pc_easy_pay_close_restores_checkout
    it('팝업을 닫으면 기존 닫힘 보고와 주문서 복구를 한 번만 수행한다', async () => {
        await pay();
        const close = sdk.viewOff;
        close();
        close();

        expect(setLocal).toHaveBeenCalledExactlyOnceWith({ isSubmittingOrder: false });
        expect(apiPost.mock.calls.filter(([url]) => url.endsWith('/close-report'))).toHaveLength(1);
        expect(apiPost).toHaveBeenLastCalledWith(expect.stringContaining('/close-report'), expect.objectContaining({
            oid: PAYMENT.order_number, payment_method: 'kginicis_kakaopay', reason: 'inicis-pro-close',
        }));
        expect(modalOpen).not.toHaveBeenCalled();
        expect(sdk.viewOff).toBe(viewOff);
        expect(sdk.createPopup).toBe(createPopup);
    });

    // @scenario flow=pro_sdk
    // @effects pro_pc_easy_pay_block_restores_checkout_with_guidance
    it.each(['first-blocked', 'second-blocked'] as const)('%s 를 알리고 즉시 재시도할 수 있다', async (blocked) => {
        mode = blocked;
        await pay();

        expect(setLocal).toHaveBeenLastCalledWith(expect.objectContaining({
            isSubmittingOrder: false,
            paymentErrorMessage: '결제 팝업을 열지 못했습니다. 브라우저에서 이 사이트의 팝업을 허용한 뒤 다시 결제해 주세요.',
        }));
        expect(modalOpen).toHaveBeenCalledExactlyOnceWith('kginicis_payment_error_modal');
        expect(apiPost.mock.calls.filter(([url]) => url.endsWith('/close-report'))).toHaveLength(1);
        expect(apiPost).toHaveBeenLastCalledWith(expect.stringContaining('/close-report'), expect.objectContaining({
            reason: 'inicis-pro-popup-blocked',
        }));
        expect(sdk.closeCallback).toBeNull();
        expect(sdk.viewOff).toBe(viewOff);
        mode = 'open';
        await pay();
        expect(sdk.requestPayment).toHaveBeenCalledTimes(2);
        sdk.viewOff();
    });

    // @scenario flow=pro_sdk
    // @effects pro_pc_easy_pay_block_restores_checkout_with_guidance
    it('SDK 초기화가 늦어 createPopup이 나중에 호출돼도 차단 안내를 처리한다', async () => {
        mode = 'first-blocked';
        let openLater!: () => void;
        sdk.requestPayment.mockImplementation(() => { openLater = () => sdk.createPopup(); });
        await pay();
        expect(modalOpen).not.toHaveBeenCalled();
        expect(() => openLater()).not.toThrow();
        expect(modalOpen).toHaveBeenCalledExactlyOnceWith('kginicis_payment_error_modal');
        expect(setLocal).toHaveBeenLastCalledWith(expect.objectContaining({ isSubmittingOrder: false }));
    });

    // @scenario flow=pro_sdk
    // @effects pro_pc_easy_pay_block_restores_checkout_with_guidance
    it.each(['ko', 'en'])('%s 차단 안내는 등록된 번역을 쓰고 SDK 원문을 보이지 않는다', async (locale) => {
        const messages = JSON.parse(readFileSync(resolve(__dirname, '../../../lang', `${locale}.json`), 'utf8'));
        const notice = messages.payment.error.popup_blocked;
        win().G7Core.t = vi.fn((key: string) => key === 'sirsoft-pay_kginicis.payment.error.popup_blocked' ? notice : key);
        mode = 'first-blocked';
        await pay();
        expect(setLocal).toHaveBeenLastCalledWith(expect.objectContaining({ paymentErrorMessage: notice }));
        expect(notice).not.toContain('POPUP_FAIL');
    });

    // @scenario flow=pro_sdk
    // @effects pro_pc_easy_pay_result_keeps_one_native_submission
    it('결과 메시지 뒤 닫힘은 실패로 보고하지 않고 SDK 기본 폼만 한 번 제출한다', async () => {
        const submit = vi.fn();
        // SDK 기본 result 분기: closeCallback이 없을 때만 결과 폼을 제출한다.
        const nativeResult = (event: MessageEvent): void => {
            if (event.data.childData === 'result' && sdk.closeCallback === null) submit();
        };
        window.addEventListener('message', nativeResult);
        try {
            await pay();
            expect(sdk.closeCallback).toBeNull();
            window.dispatchEvent(new MessageEvent('message', {
                origin: 'https://kspaypro.inicis.com',
                data: { childData: 'result', form: JSON.stringify({ P_STATUS: '00', P_OID: PAYMENT.order_number }) },
            }));
            sdk.viewOff();

            expect(submit).toHaveBeenCalledTimes(1);
            expect(setLocal).not.toHaveBeenCalled();
            expect(apiPost).toHaveBeenCalledTimes(1); // 서명 1건, 닫힘 보고 0건
            expect(window.sessionStorage.getItem('g7:sirsoft-pay_kginicis:pendingClose')).toBeNull();
        } finally {
            window.removeEventListener('message', nativeResult);
        }
    });

    // @scenario flow=pro_sdk
    // @effects pro_pc_easy_pay_close_restores_checkout
    it('다른 출처의 result 로 닫힘 복구를 무력화하지 않는다', async () => {
        await pay();
        window.dispatchEvent(new MessageEvent('message', {
            origin: 'https://paypro.inicis.com.evil.example', data: { childData: 'result' },
        }));
        sdk.viewOff();
        expect(setLocal).toHaveBeenCalledWith({ isSubmittingOrder: false });
    });

    // @scenario flow=pro_sdk
    // @effects pro_pc_easy_pay_close_restores_checkout
    it('같은 PG 출처라도 다른 주문의 result 는 현재 팝업의 완료가 아니다', async () => {
        await pay();
        window.dispatchEvent(new MessageEvent('message', {
            origin: 'https://kspaypro.inicis.com',
            data: { childData: 'result', form: JSON.stringify({ P_OID: 'OTHER-ORDER' }) },
        }));
        sdk.viewOff();
        expect(setLocal).toHaveBeenCalledWith({ isSubmittingOrder: false });
    });

    // @scenario flow=pro_sdk
    // @effects pro_pc_easy_pay_retries_do_not_stack
    it('3회 닫기·재시도에 SDK나 리스너·팝업을 겹치지 않는다', async () => {
        const addListener = vi.spyOn(window, 'addEventListener');
        const removeListener = vi.spyOn(window, 'removeEventListener');
        for (let i = 0; i < 3; i++) {
            await pay();
            await pay(); // 열려 있는 동안 중복 호출은 무시
            sdk.viewOff();
            await Promise.resolve();
            expect(sdk.viewOff).toBe(viewOff);
            expect(sdk.createPopup).toBe(createPopup);
        }
        expect(createPopup).toHaveBeenCalledTimes(3);
        expect(viewOff).toHaveBeenCalledTimes(3);
        expect(setLocal).toHaveBeenCalledTimes(3);
        expect(win().G7Core.asset.loadScript).not.toHaveBeenCalled();
        expect(addListener.mock.calls.filter(([name, , capture]) => name === 'message' && capture === true)).toHaveLength(3);
        expect(removeListener.mock.calls.filter(([name, , capture]) => name === 'message' && capture === true)).toHaveLength(3);
    });

    // @scenario flow=pro_sdk
    // @effects pro_pc_easy_pay_retries_do_not_stack
    it('서명 응답을 기다리는 중의 중복 호출도 팝업을 하나만 연다', async () => {
        let resolveSignature!: (value: any) => void;
        apiPost.mockImplementationOnce(() => new Promise((resolve) => { resolveSignature = resolve; }));
        const first = pay();
        await Promise.resolve();
        await pay();
        resolveSignature({ data: { chkfake: 'CHKFAKE' } });
        await first;
        expect(createPopup).toHaveBeenCalledTimes(1);
        sdk.viewOff();
    });

    // @scenario flow=pro_sdk
    // @effects pro_pc_easy_pay_retries_do_not_stack
    it('요청 실패와 페이지 이탈 뒤에는 다음 시도를 막지 않는다', async () => {
        apiPost.mockRejectedValueOnce(new Error('signature failed'));
        await pay();
        await pay();
        window.dispatchEvent(new Event('pagehide'));
        expect(sdk.viewOff).toBe(viewOff);
        expect(sdk.createPopup).toBe(createPopup);
        await pay();
        expect(createPopup).toHaveBeenCalledTimes(2);
        sdk.viewOff();
    });
});

describe('INIpay PRO 결제창 진입', () => {
    let requestPayment: ReturnType<typeof vi.fn>;
    let apiPost: ReturnType<typeof vi.fn>;
    let modalOpen: ReturnType<typeof vi.fn>;
    let loadScript: ReturnType<typeof vi.fn>;
    let originalUserAgent: PropertyDescriptor | undefined;

    const useMobileAgent = (): void => {
        Object.defineProperty(window.navigator, 'userAgent', {
            value: 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)',
            configurable: true,
        });
    };

    const pay = (overrides: Record<string, unknown> = {}): Promise<void> =>
        requestPaymentHandler({ params: { pgPaymentData: { ...PAYMENT, ...overrides } } });

    const sentFields = (): Record<string, string> => requestPayment.mock.calls[0][0];

    beforeEach(() => {
        requestPayment = vi.fn();
        apiPost = vi.fn().mockResolvedValue({ data: { chkfake: 'CHKFAKE', mobile_payment_url: 'https://mobile.inicis.com/smart/payment/' } });
        modalOpen = vi.fn();
        loadScript = vi.fn();

        win().INIPayPro = { requestPayment, boolInitDone: true, createPopup: vi.fn(), viewOff: vi.fn(), closeCallback: null };
        win().$ = () => undefined;
        win().G7Core = {
            api: { get: vi.fn().mockResolvedValue({ data: CONFIG }), post: apiPost },
            asset: { loadScript },
            state: { setLocal: vi.fn() },
            modal: { open: modalOpen },
        };

        originalUserAgent = Object.getOwnPropertyDescriptor(window.navigator, 'userAgent');
    });

    afterEach(() => {
        window.dispatchEvent(new Event('pagehide'));
        delete win().INIPayPro;
        delete win().$;
        delete win().G7Core;
        document.body.innerHTML = '';
        clearMobilePaymentReturnPending();

        if (originalUserAgent) {
            Object.defineProperty(window.navigator, 'userAgent', originalUserAgent);
        } else {
            delete (window.navigator as unknown as Record<string, unknown>).userAgent;
        }

        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    // @scenario flow=pro_request
    // @effects pro_pc_request_follows_the_manual
    it('PC 카드 결제는 매뉴얼 필수값으로 SDK 를 호출하고 닫기 주소를 주지 않는다', async () => {
        await pay();

        expect(modalOpen).not.toHaveBeenCalled();
        expect(sentFields()).toMatchObject({
            P_MID: 'INIpayTest',
            P_OID: 'ORD-PRO-001',
            P_PAY_TYPE: 'CARD',
            P_DEVICE_TYPE: 'WEB',
            P_IDCCODE: 'Y',
            P_AMT: '10000',
            P_GOODS: '테스트 상품',
            P_UNAME: '홍길동',
            P_NEXT_URL: CONFIG.callback_urls.pro_callback,
            P_CHARSET: 'UTF-8',
            P_CHKFAKE: 'CHKFAKE',
        });
        expect(sentFields().P_TIMESTAMP).toMatch(/^\d{13}$/);
        expect(sentFields().P_CLOSE_URL).toBeUndefined();
        expect(apiPost.mock.calls[0][1]).toMatchObject({ oid: 'ORD-PRO-001', price: 10000 });
    });

    // @scenario flow=pro_request
    // @effects pro_pc_request_follows_the_manual
    it('상품명·구매자명을 매뉴얼 길이에 맞춰 글자 단위로 자른다', async () => {
        await pay({ order_name: '가'.repeat(40), customer_name: '나'.repeat(20) });

        expect(sentFields().P_GOODS).toBe('가'.repeat(26));
        expect(sentFields().P_UNAME).toBe('나'.repeat(10));
    });

    // @scenario flow=pro_request
    // @effects pro_mobile_request_returns_to_the_checkout_on_close
    it('모바일은 P_DEVICE_TYPE=MOBILE 로 열고 닫기 주소로 체크아웃을 준다', async () => {
        useMobileAgent();

        await pay();

        expect(sentFields().P_DEVICE_TYPE).toBe('MOBILE');
        expect(sentFields().P_CLOSE_URL).toBe(CONFIG.callback_urls.pro_close);
    });

    // @scenario flow=pro_request
    // @effects pro_mobile_request_returns_to_the_checkout_on_close
    it('모바일 클레임 추가결제는 닫으면 신청서 상세로 돌아간다', async () => {
        useMobileAgent();

        await pay({ order_number: 'CP-001', claim_cancel_return_url: `${SITE}/mypage/returns/1?claim_payment=cancelled` });

        expect(sentFields().P_CLOSE_URL).toBe(`${SITE}/mypage/returns/1?claim_payment=cancelled`);
    });

    // @scenario flow=pro_request
    // @effects pro_mobile_request_returns_to_the_checkout_on_close
    it('클레임 복귀 주소가 상대 경로여도 브라우저 주소가 아니라 사이트 주소로 조립한다', async () => {
        useMobileAgent();

        await pay({ order_number: 'CP-001', claim_cancel_return_url: '/mypage/returns/1?claim_payment=cancelled' });

        expect(sentFields().P_CLOSE_URL).toBe(`${SITE}/mypage/returns/1?claim_payment=cancelled`);
    });

    // @scenario flow=pro_request
    // @effects pro_payment_types_carry_their_required_fields
    it('가상계좌는 입금통보 주소를, 휴대폰은 상품유형을 싣는다', async () => {
        await pay({ payment_method: 'vbank' });
        expect(sentFields()).toMatchObject({ P_PAY_TYPE: 'VBANK', P_NOTI_URL: CONFIG.callback_urls.mobile_vbank_notify });

        requestPayment.mockClear();

        await pay({ payment_method: 'phone' });
        expect(sentFields()).toMatchObject({ P_PAY_TYPE: 'HPP', P_HPP_METHOD: '2' });
        expect(sentFields().P_NOTI_URL).toBeUndefined();
    });

    // @scenario flow=pro_request
    // @effects pro_payment_types_carry_their_required_fields
    it('간편결제는 CARD 로 열고 선택한 수단을 인증결과 주소로 돌려받는다', async () => {
        await pay({ payment_method: 'kginicis_kakaopay' });

        expect(sentFields().P_PAY_TYPE).toBe('CARD');
        expect(new URL(sentFields().P_NEXT_URL).searchParams.get('selectedPaymentMethod')).toBe('kginicis_kakaopay');
    });

    // @scenario flow=pro_request
    // @effects pro_naverpay_uses_the_official_code_on_both_devices
    it.each([false, true])('네이버페이는 공식 코드 N을 SDK에 전달한다 (모바일=%s)', async (isMobile) => {
        if (isMobile) useMobileAgent();

        await pay({ payment_method: 'kginicis_naverpay' });

        expect(requestPayment).toHaveBeenCalledTimes(1);
        expect(sentFields()).toMatchObject({ P_PAY_TYPE: 'CARD', P_DEVICE_TYPE: isMobile ? 'MOBILE' : 'WEB' });
        const options = JSON.parse(sentFields().P_RESERVED);
        expect(options.d_easypay).toBe('N');
        expect(options.only_cardcode).toBeUndefined();
        expect(new URL(sentFields().P_NEXT_URL).searchParams.get('selectedPaymentMethod')).toBe('kginicis_naverpay');
    });

    // @scenario flow=pro_request
    // @effects pro_payment_types_carry_their_required_fields
    it('면세분이 있으면 과세 구분을 싣는다', async () => {
        await pay({ tax_free_amount: 2000, tax_amount: 8800, vat_amount: 800 });

        expect(sentFields()).toMatchObject({ P_TAX: '727', P_TAXFREE: '2000' });
    });

    // @scenario flow=pro_sdk
    // @effects pro_reopen_rearms_the_sdk_without_reloading_it
    it('닫힌 결제창을 다시 열 때 SDK 를 재로드하지 않고 초기화 표시만 푼다', async () => {
        markStandardPaySdkForReload();

        await pay();

        expect(win().INIPayPro.boolInitDone).toBe(false);
        expect(loadScript).not.toHaveBeenCalled();
    });

    // @scenario flow=pro_sdk
    // @effects pro_sdk_waits_for_jquery_before_requesting
    it('SDK 가 jQuery 를 불러오는 동안 기다렸다가 결제창을 연다', async () => {
        vi.useFakeTimers();
        delete win().$;

        const paying = pay();

        await vi.advanceTimersByTimeAsync(300);
        expect(requestPayment).not.toHaveBeenCalled();

        win().$ = () => undefined;

        await vi.advanceTimersByTimeAsync(200);
        await paying;

        expect(requestPayment).toHaveBeenCalledTimes(1);
    });

    // @scenario flow=pro_sdk
    // @effects pro_sdk_waits_for_jquery_before_requesting
    it('제한 시간 안에 SDK 가 준비되지 않으면 오류 안내로 끝낸다', async () => {
        vi.useFakeTimers();
        delete win().$;

        const paying = pay();

        await vi.advanceTimersByTimeAsync(6000);
        await paying;

        expect(requestPayment).not.toHaveBeenCalled();
        expect(modalOpen).toHaveBeenCalledWith('kginicis_payment_error_modal');
    });

    // @scenario flow=pro_sdk
    // @effects pro_sdk_waits_for_jquery_before_requesting
    it('SDK 준비 실패는 구매자가 읽을 수 있는 번역 문구로 알린다', async () => {
        vi.useFakeTimers();
        delete win().$;
        win().G7Core.t = (key: string) => `번역:${key}`;

        const paying = pay();

        await vi.advanceTimersByTimeAsync(6000);
        await paying;

        expect(win().G7Core.state.setLocal).toHaveBeenCalledWith(expect.objectContaining({
            paymentErrorMessage: '번역:sirsoft-pay_kginicis.payment.error.sdk_unavailable',
        }));
    });

    // @scenario flow=pro_sdk
    // @effects pro_sdk_waits_for_jquery_before_requesting
    it('코어 로더가 거부해도 내부 주소를 보이지 않고 안내 문구로 끝낸다', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        delete win().INIPayPro;
        loadScript.mockRejectedValue(new Error(`Failed to load script: ${SDK_URL}`));
        vi.stubGlobal('CSS', { escape: (value: string) => value }); // jsdom 에 CSS.escape 가 없다

        await pay();
        vi.unstubAllGlobals();

        expect(win().G7Core.state.setLocal).toHaveBeenCalledWith(expect.objectContaining({
            paymentErrorMessage: '결제 모듈을 불러오지 못했습니다. 잠시 후 다시 시도해 주세요.',
        }));
    });

    // @scenario flow=pro_sdk
    // @effects pro_sdk_waits_for_jquery_before_requesting
    it('SDK 스크립트 로드 실패는 내부 주소를 보이지 않고 안내 문구로 끝낸다', async () => {
        delete win().INIPayPro;
        delete win().G7Core.asset;
        vi.stubGlobal('CSS', { escape: (value: string) => value }); // jsdom 에 CSS.escape 가 없다

        const paying = pay();

        await vi.waitFor(() => expect(document.head.querySelector('script')).not.toBeNull());
        document.head.querySelector('script')!.dispatchEvent(new Event('error'));
        await paying;
        document.head.querySelector('script')!.remove();
        vi.unstubAllGlobals();

        expect(win().G7Core.state.setLocal).toHaveBeenCalledWith(expect.objectContaining({
            paymentErrorMessage: '결제 모듈을 불러오지 못했습니다. 잠시 후 다시 시도해 주세요.',
        }));
    });

    // @scenario flow=pro_sdk
    // @effects pro_sdk_host_is_allowlisted
    it('신뢰 호스트가 아닌 SDK 주소면 결제창을 열지 않는다', async () => {
        delete win().INIPayPro;
        win().G7Core.api.get = vi.fn().mockResolvedValue({
            data: { ...CONFIG, pro_sdk_url: 'https://evil.example.com/INIPayPro_v2.js' },
        });

        await pay();

        expect(loadScript).not.toHaveBeenCalled();
        expect(modalOpen).toHaveBeenCalledWith('kginicis_payment_error_modal');
    });

    // @scenario flow=pro_routing
    // @effects pro_routing_keeps_unsupported_payments_on_the_legacy_module
    it('해시키가 없는 상점은 표준결제 서명 경로로 간다', async () => {
        win().G7Core.api.get = vi.fn().mockResolvedValue({ data: { ...CONFIG, pro_enabled: false } });

        await pay();

        expect(apiPost.mock.calls[0][0]).toContain('/payment/signature');
        expect(requestPayment).not.toHaveBeenCalled();
    });
});
