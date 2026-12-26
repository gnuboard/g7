// e2e:allow 클레임 추가결제의 결제창 열기 전 실패를 신청서로 넘김(문구를 담아 throw) — 외부 PG 결제창이라 spec 으로 재현하지 않고 Chrome MCP 실측(이력 20261114_0354 매트릭스 T2, T4-c, T8-e~g)과 Vitest 로 고정한다. / 결제창 열기 전 오류의 화면 문구를 번역된 일반 문구로(내부 영어 문구는 콘솔) — Chrome MCP 실측(신청서 ko/ja, 주문서 오류 창)과 Vitest 로 고정한다.
/**
 * requestPayment 핸들러 테스트
 *
 * KG 이니시스 표준결제창 호출 핸들러의 입력 검증 및 에러 경로 동작을 검증합니다.
 * SDK 로드/INIStdPay.pay 호출/모바일 redirect 등 외부 부수효과 의존 흐름은
 * tests/scenarios 매니페스트에서 다루며, 본 단위 테스트는 초기 가드 위주.
 */
import { readFileSync } from 'fs';
import { resolve } from 'path';
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { assertTrustedSdkUrl, buildInicisTaxAmounts, InicisUserFacingError, KNOWN_SDK_HOSTS, normalizePersonalPaymentData, requestPaymentHandler, resolvePaymentErrorMessage } from '../../handlers/requestPayment';
import {
    clearMobilePaymentReturnPending,
    consumeMobilePaymentReturnPending,
} from '../../paymentDomCleanup';
import { clearStandardPaymentCloseReportContext, handleStandardPaymentWindowClosed } from '../../paymentCloseMessageListener';

/** 서버(client-config)가 사이트 주소로 만들어 내려주는 결과 수신 주소의 origin */
const SITE_ORIGIN = 'https://shop.example.test';

const PG_PAYMENT = {
    payment_method: 'card',
    order_number: 'ORD-001',
    order_name: 'Test Order',
    amount: 10000,
};

describe('requestPaymentHandler', () => {
    let apiGet: ReturnType<typeof vi.fn>;
    let setLocalSpy: ReturnType<typeof vi.fn>;

    beforeEach(() => {
        apiGet = vi.fn();
        setLocalSpy = vi.fn();
        (window as Record<string, unknown>).G7Core = {
            api: { get: apiGet },
            state: { setLocal: setLocalSpy },
            toast: { error: vi.fn() },
        };
    });

    afterEach(() => {
        delete (window as Record<string, unknown>).G7Core;
        vi.restoreAllMocks();
    });

    // @scenario flow=entry_guard
    // @effects payment_entry_fails_closed
    it('pgPaymentData가 없으면 조기 반환', async () => {
        await requestPaymentHandler({ params: {} });

        expect(apiGet).not.toHaveBeenCalled();
        expect(setLocalSpy).not.toHaveBeenCalled();
    });

    // @scenario flow=entry_guard
    // @effects payment_method_read_from_action_argument_only
    it('액션 인자에 결제수단이 없으면 화면 상태를 뒤지거나 card 로 채우지 않고 결제창을 열지 않는다', async () => {
        const { payment_method: _omitted, ...withoutMethod } = PG_PAYMENT;
        (window as Record<string, unknown>).G7Core = {
            api: { get: apiGet },
            state: { setLocal: setLocalSpy, getLocal: () => ({ paymentMethod: 'kginicis_naverpay' }) },
            modal: { open: vi.fn() },
        };

        vi.spyOn(console, 'error').mockImplementation(() => {});
        await requestPaymentHandler({ params: { pgPaymentData: withoutMethod } });

        expect(apiGet).not.toHaveBeenCalled();
        // 내부 영어 문구(KG Inicis payment method is missing …)는 콘솔에만 남고 화면에는 번역된 일반 문구가 간다.
        expect(setLocalSpy).toHaveBeenCalledWith(
            expect.objectContaining({
                isSubmittingOrder: false,
                paymentErrorMessage: '결제수단 정보를 확인할 수 없습니다. 주문을 다시 진행해 주세요.',
            }),
        );
    });

    // @scenario flow=entry_guard
    // @effects payment_entry_fails_closed
    it('client config 응답에 data 가 없으면 catch 블록에서 setLocal 복구', async () => {
        const consoleSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
        apiGet.mockResolvedValue({}); // data 누락

        await requestPaymentHandler({ params: { pgPaymentData: PG_PAYMENT } });

        expect(setLocalSpy).toHaveBeenCalledWith(
            expect.objectContaining({
                isSubmittingOrder: false,
                paymentErrorMessage: '결제 설정을 불러오지 못했습니다. 잠시 후 다시 시도해 주세요.',
            }),
        );
    });

    // @scenario flow=entry_guard
    // @effects payment_entry_fails_closed
    it('client config API 자체가 throw 하면 catch 블록에서 setLocal 복구', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        apiGet.mockRejectedValue(new Error('Network error'));

        await requestPaymentHandler({ params: { pgPaymentData: PG_PAYMENT } });

        // catch 블록은 setLocal로 결제 진행 상태를 복구
        expect(setLocalSpy).toHaveBeenCalledWith(
            expect.objectContaining({ isSubmittingOrder: false })
        );
    });

    /**
     * 클레임 추가결제는 신청서 화면에서 열린다 — 그 화면에는 주문서 전용 오류 모달이 없어, 모달을 열면 안내 없이
     * 「결제 진행 중…」에 멈췄다. 문구를 담아 던져 이커머스 신청서 핸들러가 dispatch 결과로 받게 한다.
     */
    // @scenario flow=entry_guard
    // @effects claim_payment_entry_failure_is_handed_to_the_claim_screen
    it('클레임 추가결제의 결제창 열기 전 실패는 주문서 모달을 열지 않고 문구를 담아 던진다', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        const modalOpen = vi.fn();
        (window as Record<string, unknown>).G7Core = {
            api: { get: apiGet },
            state: { setLocal: setLocalSpy },
            modal: { open: modalOpen },
        };
        apiGet.mockResolvedValue({}); // data 누락 → 설정 조회 실패

        await expect(requestPaymentHandler({
            params: {
                pgPaymentData: {
                    ...PG_PAYMENT,
                    order_number: 'CP20260915-0001',
                    claim_cancel_return_url: '/mypage/claims/EX-1?claim_payment=cancelled&claim_number=EX-1',
                },
            },
        })).rejects.toThrow('결제 설정을 불러오지 못했습니다. 잠시 후 다시 시도해 주세요.');

        expect(modalOpen).not.toHaveBeenCalled();
        expect(setLocalSpy).not.toHaveBeenCalledWith(expect.objectContaining({ paymentErrorMessage: expect.anything() }));
    });

    /** G7Core.api 가 던지는 Axios 오류 모양 */
    const axiosError = (message: string, response?: unknown) =>
        Object.assign(new Error(message), { isAxiosError: true, response });

    // @scenario flow=entry_guard
    // @effects payment_error_never_shows_raw_english_to_the_buyer
    it('서버가 사유를 주면 Axios 영문 문구 대신 서버 사유를 보여 준다', async () => {
        apiGet.mockRejectedValue(axiosError('Request failed with status code 422', {
            status: 422,
            data: { message: '서버가 번역한 사유입니다.' },
        }));

        await requestPaymentHandler({ params: { pgPaymentData: PG_PAYMENT } });

        expect(setLocalSpy).toHaveBeenCalledWith(
            expect.objectContaining({ paymentErrorMessage: '서버가 번역한 사유입니다.' }),
        );
    });

    // @scenario flow=entry_guard
    // @effects payment_error_never_shows_raw_english_to_the_buyer
    it('5xx 응답의 message 는 예외 원문일 수 있어 일반 안내로 바꾼다', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        apiGet.mockRejectedValue(axiosError('Request failed with status code 500', {
            status: 500,
            data: { message: 'SQLSTATE[42S02]: Base table or view not found', file: '/app/Foo.php' },
        }));

        await requestPaymentHandler({ params: { pgPaymentData: PG_PAYMENT } });

        expect(setLocalSpy).toHaveBeenCalledWith(
            expect.objectContaining({
                paymentErrorMessage: '결제를 시작하지 못했습니다. 잠시 후 다시 시도해 주세요.',
            }),
        );
    });

    // @scenario flow=entry_guard
    // @effects payment_error_never_shows_raw_english_to_the_buyer
    it('서버 사유가 없는 요청 실패는 Axios 영문 문구를 노출하지 않는다', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        apiGet.mockRejectedValue(axiosError('Network Error'));

        await requestPaymentHandler({ params: { pgPaymentData: PG_PAYMENT } });

        expect(setLocalSpy).toHaveBeenCalledWith(
            expect.objectContaining({
                paymentErrorMessage: '결제를 시작하지 못했습니다. 잠시 후 다시 시도해 주세요.',
            }),
        );
    });

    // @scenario flow=entry_guard
    // @effects payment_error_never_shows_raw_english_to_the_buyer
    it.each([
        ['코드 오류', new TypeError("Cannot read properties of undefined (reading 'data')"), 'Cannot read'],
        ['SDK 일반 오류', new Error('INIPayPro: invalid parameter'), 'INIPayPro'],
        ['Error 가 아닌 값', 'boom', 'boom'],
    ])('%s 는 구매자에게 일반 안내만 보이고 원문은 진단 로그에 남긴다', async (_label, thrown, logged) => {
        const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {});
        apiGet.mockRejectedValue(thrown);

        await requestPaymentHandler({ params: { pgPaymentData: PG_PAYMENT } });

        expect(setLocalSpy).toHaveBeenCalledWith(
            expect.objectContaining({ isSubmittingOrder: false, paymentErrorMessage: '결제를 시작하지 못했습니다. 잠시 후 다시 시도해 주세요.' }),
        );
        expect(JSON.stringify(consoleError.mock.calls)).toContain(logged);
    });

    // @scenario flow=entry_guard
    // @effects payment_error_never_shows_raw_english_to_the_buyer
    it('번역이 있으면 결제 오류 문구를 번역으로 보여 준다', async () => {
        const translate = (key: string) => `번역:${key}`;
        (window as Record<string, unknown>).G7Core = {
            api: { get: apiGet },
            state: { setLocal: setLocalSpy },
            modal: { open: vi.fn() },
            t: translate,
        };
        apiGet.mockResolvedValue({});

        await requestPaymentHandler({ params: { pgPaymentData: PG_PAYMENT } });

        expect(setLocalSpy).toHaveBeenCalledWith(
            expect.objectContaining({
                paymentErrorMessage: '번역:sirsoft-pay_kginicis.payment.error.config_unavailable',
            }),
        );
    });
});

describe('requestPaymentHandler — PC closeUrl', () => {
    const CLIENT_CONFIG = {
        data: {
            mid: 'INIpayTest',
            sdk_url: 'https://stgstdpay.inicis.com/stdjs/INIStdPay.js',
            japan_enabled: false,
            japan_mid: '',
            use_escrow: false,
            use_credit_point: false,
            callback_urls: {
                signature: '/api/plugins/sirsoft-pay_kginicis/payment/signature',
                callback: `${SITE_ORIGIN}/plugins/sirsoft-pay_kginicis/payment/callback`,
                close: `${SITE_ORIGIN}/plugins/sirsoft-pay_kginicis/payment/close`,
            },
        },
    };

    let apiGet: ReturnType<typeof vi.fn>;
    let apiPost: ReturnType<typeof vi.fn>;
    let paySpy: ReturnType<typeof vi.fn>;
    let originalUserAgent: PropertyDescriptor | undefined;

    beforeEach(() => {
        // 결제 진입 실패의 사유는 콘솔에 남는다 — 화면 문구와 나눠 단언한다.
        vi.spyOn(console, 'error').mockImplementation(() => {});
        apiGet = vi.fn().mockResolvedValue(CLIENT_CONFIG);
        apiPost = vi.fn().mockResolvedValue({
            data: {
                signature: 'signature-stub',
                verification: 'verification-stub',
                mKey: 'mkey-stub',
            },
        });
        paySpy = vi.fn();
        (window as any).INIStdPay = { pay: paySpy };
        (window as Record<string, unknown>).G7Core = {
            api: { get: apiGet, post: apiPost },
            state: { setLocal: vi.fn() },
            toast: { error: vi.fn() },
        };
        originalUserAgent = Object.getOwnPropertyDescriptor(window.navigator, 'userAgent');
        Object.defineProperty(window.navigator, 'userAgent', {
            value: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0)',
            configurable: true,
        });
    });

    afterEach(() => {
        delete (window as any).INIStdPay;
        delete (window as Record<string, unknown>).G7Core;
        document.body.innerHTML = '';
        if (originalUserAgent) {
            Object.defineProperty(window.navigator, 'userAgent', originalUserAgent);
        }
        vi.restoreAllMocks();
    });

    function getLastPaymentFormFields(): Record<string, string> {
        const forms = document.body.querySelectorAll('form');
        const form = forms[forms.length - 1];
        if (!form) throw new Error('No payment form was created');
        const fields: Record<string, string> = {};
        form.querySelectorAll('input[type="hidden"]').forEach((el) => {
            const input = el as HTMLInputElement;
            fields[input.name] = input.value;
        });
        return fields;
    }

    // @scenario flow=pc_standard
    // @effects pc_standard_form_follows_manual
    it('X 버튼 취소 시 체크아웃 SPA를 새로고침하지 않도록 닫기 전용 closeUrl 을 전달', async () => {
        await requestPaymentHandler({
            params: {
                pgPaymentData: { ...PG_PAYMENT, payment_method: 'card' },
            },
        });

        expect(paySpy).toHaveBeenCalledTimes(1);
        const fields = getLastPaymentFormFields();
        expect(fields.returnUrl).toBe(
            `${SITE_ORIGIN}/plugins/sirsoft-pay_kginicis/payment/callback`,
        );
        expect(fields.closeUrl).toBe(
            `${SITE_ORIGIN}/plugins/sirsoft-pay_kginicis/payment/close`,
        );
        expect(fields.closeUrl).not.toBe('');
        expect(fields.payViewType).toBe('overlay');
    });

    // @scenario flow=pc_standard
    // @effects pc_standard_form_follows_manual
    it('한국 표준 결제 폼은 KRW 주문을 WON 통화코드로만 전송한다', async () => {
        await requestPaymentHandler({
            params: {
                pgPaymentData: { ...PG_PAYMENT, currency: 'KRW', payment_method: 'card' },
            },
        });

        expect(paySpy).toHaveBeenCalledTimes(1);
        const fields = getLastPaymentFormFields();
        expect(fields.currency).toBe('WON');
    });

    // @scenario flow=pc_standard
    // @effects payment_entry_fails_closed
    it('USD 같은 제3통화는 한국 표준 결제로 보내지 않고 중단한다', async () => {
        await requestPaymentHandler({
            params: {
                pgPaymentData: { ...PG_PAYMENT, currency: 'USD', payment_method: 'card' },
            },
        });

        expect(apiPost).not.toHaveBeenCalled();
        expect(paySpy).not.toHaveBeenCalled();
        expect(document.body.querySelector('form')).toBeNull();
        expect((window as any).G7Core.state.setLocal).toHaveBeenCalledWith(
            expect.objectContaining({
                isSubmittingOrder: false,
                paymentErrorMessage: '원화 또는 엔화 주문만 결제할 수 있습니다.',
            }),
        );
    });

    // @scenario flow=pc_standard
    // @effects payment_entry_fails_closed
    it('라이브 표준 결제 설정이 미완료이면 결제창 호출 전에 중단한다', async () => {
        apiGet.mockResolvedValue({
            data: {
                ...CLIENT_CONFIG.data,
                standard_configured: false,
            },
        });

        await requestPaymentHandler({
            params: {
                pgPaymentData: { ...PG_PAYMENT, payment_method: 'card' },
            },
        });

        expect(apiPost).not.toHaveBeenCalled();
        expect(paySpy).not.toHaveBeenCalled();
        expect(document.body.querySelector('form')).toBeNull();
        expect((window as any).G7Core.state.setLocal).toHaveBeenCalledWith(
            expect.objectContaining({
                isSubmittingOrder: false,
                paymentErrorMessage: '결제 설정이 완료되지 않았습니다. 관리자에게 문의해 주세요.',
            }),
        );
    });

    // @scenario flow=pc_standard
    // @effects easy_pay_follows_the_checkout_listing
    it('주문서에서 고른 간편결제는 결제 시점에 플러그인이 다시 막지 않는다', async () => {
        // 간편결제 사용 여부는 주문서 표시(이커머스 주문설정)가 정한다. 옛 서버가 활성 목록을 실어 보내도
        // 그 목록으로 다시 판정하지 않는다 — 두 값이 어긋나면 주문서에 보이는 수단이 결제하기에서 막혔다.
        apiGet.mockResolvedValue({
            data: {
                ...CLIENT_CONFIG.data,
                easy_pay_enabled_methods: ['kginicis_kakaopay'],
            },
        });

        await requestPaymentHandler({
            params: {
                pgPaymentData: { ...PG_PAYMENT, payment_method: 'kginicis_naverpay' },
            },
        });

        expect((window as any).G7Core.state.setLocal).not.toHaveBeenCalledWith(
            expect.objectContaining({
                paymentErrorMessage: expect.stringContaining('간편결제'),
            }),
        );
        expect(getLastPaymentFormFields().gopaymethod).toBe('onlynaverpay');
    });

    // @scenario flow=pc_standard
    // @effects pc_standard_form_follows_manual
    it('이전 KG 결제 폼 잔재를 제거하고 새 폼만 생성한다', async () => {
        const staleForm = document.createElement('form');
        staleForm.id = 'kginicis_pay_form_stale';
        document.body.appendChild(staleForm);

        await requestPaymentHandler({
            params: {
                pgPaymentData: { ...PG_PAYMENT, payment_method: 'card' },
            },
        });

        const kginicisForms = document.body.querySelectorAll('form[id^="kginicis_pay_form_"]');

        expect(kginicisForms).toHaveLength(1);
        expect(document.getElementById('kginicis_pay_form_stale')).toBeNull();
    });

    // @scenario flow=pc_standard
    // @effects pc_standard_form_follows_manual
    it('네이버페이는 KG 이니시스 다이렉트 호출 파라미터로 요청한다', async () => {
        await requestPaymentHandler({
            params: {
                pgPaymentData: { ...PG_PAYMENT, payment_method: 'kginicis_naverpay' },
            },
        });

        const fields = getLastPaymentFormFields();

        expect(fields.gopaymethod).toBe('onlynaverpay');
        expect(fields.acceptmethod).toContain('cardonly');
        expect(fields.returnUrl).toBe(
            `${SITE_ORIGIN}/plugins/sirsoft-pay_kginicis/payment/callback` +
                '?selectedPaymentMethod=kginicis_naverpay',
        );
    });

    /**
     * 가상계좌 계좌 만료 시각은 주문의 입금 기한(쇼핑몰 자동취소 기한)이다 — 넘기지 않으면 KG 가 자기
     * 기본 기한으로 계좌를 열고 콜백이 그 값으로 주문 기한을 덮어쓴다.
     *
     * @scenario surface=pc_stdpay, due=present
     * @effects pc_acceptmethod_carries_order_vbank_due
     */
    it('PC 가상계좌는 주문 입금 기한을 acceptmethod vbank(YYYYMMDDhhmm) 로 넘긴다', async () => {
        await requestPaymentHandler({
            params: {
                pgPaymentData: { ...PG_PAYMENT, payment_method: 'vbank', vbank_due_at: '2026-10-10T13:39:23+09:00' },
            },
        });

        const fields = getLastPaymentFormFields();
        expect(fields.acceptmethod).toBe('centerCd(Y):vbank(202610101339)');
    });

    /**
     * @scenario surface=pc_stdpay, due=absent
     * @effects missing_due_or_other_method_sends_nothing
     */
    it('PC 결제는 입금 기한이 없거나 가상계좌가 아니면 vbank 토큰을 붙이지 않는다', async () => {
        await requestPaymentHandler({ params: { pgPaymentData: { ...PG_PAYMENT, payment_method: 'vbank' } } });
        expect(getLastPaymentFormFields().acceptmethod).not.toContain('vbank(');

        await requestPaymentHandler({
            params: { pgPaymentData: { ...PG_PAYMENT, payment_method: 'card', vbank_due_at: '2026-10-10T13:39:23+09:00' } },
        });
        expect(getLastPaymentFormFields().acceptmethod).not.toContain('vbank(');
    });
    /**
     * 면세분이 섞인 결제는 매뉴얼(stdpay_pc)의 tax(부가세)·taxfree(비과세)를 싣는다 — 종전에는 보내지 않아
     * 면세 상품이 과세로 등록됐다. 전부 과세면 보내지 않는다(「부가세 업체정함」 계약 가맹점 전용 필드).
     */
    // @scenario flow=pc_standard
    // @effects tax_split_follows_manual
    it('PC 결제는 면세분이 있을 때만 tax·taxfree 를 싣는다', async () => {
        await requestPaymentHandler({
            params: { pgPaymentData: { ...PG_PAYMENT, amount: 24000, tax_free_amount: 5000, tax_amount: 22000, vat_amount: 2000 } },
        });
        expect(getLastPaymentFormFields()).toMatchObject({ price: '24000', tax: '1727', taxfree: '5000' });

        await requestPaymentHandler({ params: { pgPaymentData: { ...PG_PAYMENT, tax_free_amount: null } } });
        const fields = getLastPaymentFormFields();
        expect(fields.tax).toBeUndefined();
        expect(fields.taxfree).toBeUndefined();
    });
});

/**
 * CBT (일본 엔 결제, JPPG) 흐름 회귀 테스트
 *
 * KG 이니시스 CBT 매뉴얼(https://manual.inicis.com/jppay/cbtauth.html)이 요구하는
 * 파라미터 형식을 준수하는지 검증한다.
 *
 * - cbtType: 'JPPG' 고정 (4 bytes)
 * - timestamp: yyyyMMddHHmmss (14 bytes, epoch ms 사용 금지)
 * - buyerTel: 선택이지만 customer_phone 이 있으면 전송
 * - extraData: JSON String (JPPG 결제창 표시 정보 포함)
 * - hashData plainText 순서는 백엔드 책임 (INIAPIKey+mid+timestamp+amount+orderId)
 */
describe('requestPaymentHandler — CBT (JPPG) 분기', () => {
    const CBT_PG_PAYMENT = {
        payment_method: 'card',
        order_number: 'JP-ORD-001',
        order_name: 'JP Test Order',
        amount: 2,
        currency: 'JPY' as const,
        customer_name: 'Yamada Taro',
        customer_phone: '09012345678',
        customer_email: 'yamada@example.jp',
    };

    const CLIENT_CONFIG = {
        data: {
            mid: 'INIpayTest',
            japan_enabled: true,
            japan_configured: true,
            japan_mid: 'CBTTEST001',
            callback_urls: {
                cbt_checkout_token: '/api/plugins/sirsoft-pay_kginicis/payment/cbt/checkout-token',
                cbt_hash_data: '/api/plugins/sirsoft-pay_kginicis/payment/cbt/hash-data',
                cbt_callback: `${SITE_ORIGIN}/plugins/sirsoft-pay_kginicis/payment/cbt/callback`,
                cbt_cvs_notify: `${SITE_ORIGIN}/plugins/sirsoft-pay_kginicis/payment/cbt/cvs-notify`,
                cbt_auth_url: 'https://devcbt.inicis.com/cbtauth',
            },
            cbt_extra_data: {
                paymentUI: { language: 'JP', colorTheme: 'blue2' },
                payment: {
                    paymethod: ['CARD', 'CVS', 'PAYpay'],
                    card: { payType: ['one'], installMonth: [3] },
                    cvs: {
                        notiUrl: 'https://configured.example.test/cvs-notify',
                        contactInfo: 'サンプル',
                        contactTelNum: '0120-123-456',
                        contactHours: '10:00-18:00',
                        customerKana: 'テスト',
                        customerFirstKana: 'タロウ',
                        paymentTermDay: 5,
                    },
                },
                gmoPayment: {
                    merchantName: 'サンプルストア',
                    merchantNameKana: 'サンプルストア',
                    merchantNameAlphabet: 'Sample Store',
                    merchantNameShort: 'サンプル',
                    contactName: 'サポート窓口',
                    contactEmail: 'support@example.com',
                    contactPhone: '0120-123-456',
                    contactOpeningHours: '10:00-18:00',
                },
            },
        },
    };

    let apiGet: ReturnType<typeof vi.fn>;
    let apiPost: ReturnType<typeof vi.fn>;
    let submitSpy: ReturnType<typeof vi.spyOn>;

    beforeEach(() => {
        // 결제 진입 실패의 사유는 콘솔에 남는다 — 화면 문구와 나눠 단언한다.
        vi.spyOn(console, 'error').mockImplementation(() => {});
        apiGet = vi.fn().mockResolvedValue(CLIENT_CONFIG);
        apiPost = vi.fn().mockImplementation((url: string) => {
            if (url === CLIENT_CONFIG.data.callback_urls.cbt_checkout_token) {
                return Promise.resolve({ data: { checkout_token: 'checkout-token-stub' } });
            }

            return Promise.resolve({ data: { hash_data: 'sha512hashstub' } });
        });
        (window as Record<string, unknown>).G7Core = {
            api: { get: apiGet, post: apiPost },
            state: { setLocal: vi.fn() },
            toast: { error: vi.fn() },
        };
        // form.submit 이 jsdom 에서 navigation 을 일으키지 않게 mock
        submitSpy = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});
    });

    afterEach(() => {
        delete (window as Record<string, unknown>).G7Core;
        // 테스트 사이에 form 잔재 제거
        document.body.innerHTML = '';
        vi.restoreAllMocks();
    });

    /**
     * 가장 최근에 submit 된 form 의 hidden field 값 맵 추출
     */
    function getLastSubmittedFormFields(): Record<string, string> {
        const forms = document.body.querySelectorAll('form');
        const form = forms[forms.length - 1];
        if (!form) throw new Error('No form was submitted');
        const fields: Record<string, string> = {};
        form.querySelectorAll('input[type="hidden"]').forEach((el) => {
            const input = el as HTMLInputElement;
            fields[input.name] = input.value;
        });
        return fields;
    }

    // @scenario flow=cbt
    // @effects cbt_form_follows_manual
    it('currency=JPY + japan_enabled + japan_mid 면 CBT 분기로 진입해 cbtauth 로 폼 전송', async () => {
        await requestPaymentHandler({ params: { pgPaymentData: CBT_PG_PAYMENT } });

        expect(apiPost).toHaveBeenCalledWith(
            CLIENT_CONFIG.data.callback_urls.cbt_checkout_token,
            expect.objectContaining({
                oid: CBT_PG_PAYMENT.order_number,
                price: CBT_PG_PAYMENT.amount,
                buyer_email: CBT_PG_PAYMENT.customer_email,
                buyer_phone: CBT_PG_PAYMENT.customer_phone,
            }),
        );
        expect(apiPost).toHaveBeenCalledWith(
            CLIENT_CONFIG.data.callback_urls.cbt_hash_data,
            expect.objectContaining({
                oid: CBT_PG_PAYMENT.order_number,
                price: CBT_PG_PAYMENT.amount,
                buyer_email: CBT_PG_PAYMENT.customer_email,
                buyer_phone: CBT_PG_PAYMENT.customer_phone,
                checkout_token: 'checkout-token-stub',
            }),
        );
        expect(submitSpy).toHaveBeenCalledTimes(1);
        const fields = getLastSubmittedFormFields();
        const form = document.body.querySelector('form')!;
        expect(form.action).toBe(CLIENT_CONFIG.data.callback_urls.cbt_auth_url);
        expect(form.method.toLowerCase()).toBe('post');
        expect(fields.cbtType).toBe('JPPG');
        expect(fields.mid).toBe(CLIENT_CONFIG.data.japan_mid);
        expect(fields.orderId).toBe(CBT_PG_PAYMENT.order_number);
        expect(fields.amount).toBe(String(CBT_PG_PAYMENT.amount));
        expect(fields.goodName).toBe(CBT_PG_PAYMENT.order_name);
        expect(fields.hashData).toBe('sha512hashstub');
        const extraData = JSON.parse(fields.extraData);
        expect(extraData.paymentUI.language).toBe('JP');
        expect(extraData.payment.paymethod).toEqual(['CARD']);
        expect(extraData.payment.isMobile).toBe('false');
        expect(extraData.payment.cvs.notiUrl).toBe(
            `${CLIENT_CONFIG.data.callback_urls.cbt_cvs_notify}`,
        );
        expect(extraData.gmoPayment.merchantName).toBe('サンプルストア');
    });

    // @scenario flow=cbt
    // @effects cbt_form_follows_manual
    it('일본 CBT 신용카드 선택 시 결제창 paymethod 를 CARD 로 제한', async () => {
        await requestPaymentHandler({
            params: {
                pgPaymentData: { ...CBT_PG_PAYMENT, payment_method: 'card' },
            },
        });

        const fields = getLastSubmittedFormFields();
        const extraData = JSON.parse(fields.extraData);
        expect(extraData.payment.paymethod).toEqual(['CARD']);
    });

    // @scenario flow=cbt
    // @effects cbt_form_follows_manual
    it('일본 PayPay 결제수단 선택 시 CBT 결제창 paymethod 를 PAYpay 로 제한', async () => {
        await requestPaymentHandler({
            params: {
                pgPaymentData: { ...CBT_PG_PAYMENT, payment_method: 'kginicis_japan_paypay' },
            },
        });

        const fields = getLastSubmittedFormFields();
        const extraData = JSON.parse(fields.extraData);
        expect(extraData.payment.paymethod).toEqual(['PAYpay']);
    });

    // @scenario flow=cbt
    // @effects cbt_form_follows_manual
    it('일본 편의점 결제수단 선택 시 CBT 결제창 paymethod 를 CVS 로 제한', async () => {
        await requestPaymentHandler({
            params: {
                pgPaymentData: { ...CBT_PG_PAYMENT, payment_method: 'kginicis_japan_cvs' },
            },
        });

        const fields = getLastSubmittedFormFields();
        const extraData = JSON.parse(fields.extraData);
        expect(extraData.payment.paymethod).toEqual(['CVS']);
        expect(extraData.payment.cvs.notiUrl).toBe(
            `${CLIENT_CONFIG.data.callback_urls.cbt_cvs_notify}`,
        );
    });

    // @scenario flow=cbt
    // @effects payment_entry_fails_closed
    it('일본 전용 결제수단은 JPY 주문에서만 허용', async () => {
        await requestPaymentHandler({
            params: {
                pgPaymentData: { ...CBT_PG_PAYMENT, currency: 'KRW', payment_method: 'kginicis_japan_paypay' },
            },
        });

        expect(apiPost).not.toHaveBeenCalled();
        expect(submitSpy).not.toHaveBeenCalled();
        expect((window as any).G7Core.state.setLocal).toHaveBeenCalledWith(
            expect.objectContaining({
                isSubmittingOrder: false,
                paymentErrorMessage: '일본 결제수단은 엔화 주문에서만 사용할 수 있습니다.',
            }),
        );
    });

    // @scenario flow=cbt
    // @effects cbt_form_follows_manual
    it('JPY 결제수단 제한 옵션이 꺼져 있으면 한국 KG 간편결제 선택 시 기존 CBT fallback 을 유지', async () => {
        await requestPaymentHandler({
            params: {
                pgPaymentData: { ...CBT_PG_PAYMENT, payment_method: 'kginicis_kakaopay' },
            },
        });

        expect(apiPost).toHaveBeenCalled();
        expect(submitSpy).toHaveBeenCalledTimes(1);
        const fields = getLastSubmittedFormFields();
        const extraData = JSON.parse(fields.extraData);
        expect(extraData.payment.paymethod).toEqual(['CARD', 'CVS', 'PAYpay']);
    });

    // @scenario flow=cbt
    // @effects payment_entry_fails_closed
    it('JPY 결제수단 제한 옵션이 켜져 있으면 한국 KG 간편결제 선택 시 CBT 전체 paymethod 로 fallback 하지 않고 중단', async () => {
        apiGet.mockResolvedValue({
            data: {
                ...CLIENT_CONFIG.data,
                japan_restrict_jpy_payment_methods: true,
            },
        });

        await requestPaymentHandler({
            params: {
                pgPaymentData: { ...CBT_PG_PAYMENT, payment_method: 'kginicis_kakaopay' },
            },
        });

        expect(apiPost).not.toHaveBeenCalled();
        expect(submitSpy).not.toHaveBeenCalled();
        expect((window as any).G7Core.state.setLocal).toHaveBeenCalledWith(
            expect.objectContaining({
                isSubmittingOrder: false,
                paymentErrorMessage: '엔화 주문은 일본 결제수단으로만 결제할 수 있습니다.',
            }),
        );
    });

    // @scenario flow=cbt
    // @effects cbt_form_follows_manual
    it('timestamp 가 yyyyMMddHHmmss 형식 (14자 숫자, epoch ms 아님)', async () => {
        await requestPaymentHandler({ params: { pgPaymentData: CBT_PG_PAYMENT } });

        const fields = getLastSubmittedFormFields();
        // 정규식: YYYY(2026 이상) MM(01-12) DD(01-31) HH(00-23) mm(00-59) ss(00-59)
        expect(fields.timestamp).toMatch(
            /^(20\d{2})(0[1-9]|1[0-2])(0[1-9]|[12]\d|3[01])([01]\d|2[0-3])([0-5]\d)([0-5]\d)$/,
        );
        expect(fields.timestamp).toHaveLength(14);
        // epoch ms (13자) 가 우연히 같은 정규식을 통과하지 않게 길이도 명시
        expect(fields.timestamp).not.toMatch(/^\d{13}$/);
        // hash-data 호출 시에도 같은 timestamp 가 전달되어야 함 (백엔드 hash 일관성)
        const hashCall = apiPost.mock.calls.find(([url]) => url === CLIENT_CONFIG.data.callback_urls.cbt_hash_data);
        const hashCallArgs = hashCall?.[1] as { timestamp: string };
        expect(hashCallArgs.timestamp).toBe(fields.timestamp);
    });

    // @scenario flow=cbt
    // @effects cbt_form_follows_manual
    it('buyerTel 은 customer_phone 값으로 전송 (매뉴얼 선택 파라미터)', async () => {
        await requestPaymentHandler({ params: { pgPaymentData: CBT_PG_PAYMENT } });

        const fields = getLastSubmittedFormFields();
        expect(fields.buyerName).toBe(CBT_PG_PAYMENT.customer_name);
        expect(fields.buyerTel).toBe(CBT_PG_PAYMENT.customer_phone);
        expect(fields.buyerEmail).toBe(CBT_PG_PAYMENT.customer_email);
    });

    // @scenario flow=cbt
    // @effects cbt_form_follows_manual
    it('customer_phone 누락 시 buyerTel 은 빈 문자열로 안전 처리', async () => {
        const noPhone = { ...CBT_PG_PAYMENT, customer_phone: undefined };

        await requestPaymentHandler({ params: { pgPaymentData: noPhone } });

        const fields = getLastSubmittedFormFields();
        expect(fields.buyerTel).toBe('');
    });

    // @scenario flow=cbt
    // @effects cbt_form_follows_manual
    it('returnUrl 은 서버가 준 cbt_callback 절대 주소 + oid 쿼리', async () => {
        await requestPaymentHandler({ params: { pgPaymentData: CBT_PG_PAYMENT } });

        const fields = getLastSubmittedFormFields();
        expect(fields.returnUrl).toBe(
            `${CLIENT_CONFIG.data.callback_urls.cbt_callback}` +
                `?oid=${encodeURIComponent(CBT_PG_PAYMENT.order_number)}` +
                '&selectedPaymentMethod=card',
        );
    });

    // @scenario flow=cbt
    // @effects payment_entry_fails_closed
    it('JPY 주문에서 CBT 설정이 부족하면 한국 결제로 fallback 하지 않고 중단', async () => {
        apiGet.mockResolvedValue({
            data: { ...CLIENT_CONFIG.data, japan_mid: '', japan_configured: false },
        });

        await requestPaymentHandler({ params: { pgPaymentData: CBT_PG_PAYMENT } });

        expect(apiPost).not.toHaveBeenCalled();
        expect(submitSpy).not.toHaveBeenCalled();
        expect((window as any).G7Core.state.setLocal).toHaveBeenCalledWith(
            expect.objectContaining({
                isSubmittingOrder: false,
                paymentErrorMessage: '일본 결제 설정이 완료되지 않았습니다. 관리자에게 문의해 주세요.',
            }),
        );
    });
});

/**
 * 모바일 P_INI_PAYMENT 매핑 회귀 테스트
 *
 * KG 이니시스 모바일 표준결제 매뉴얼(https://manual.inicis.com/pay/stdpay_m.html#popup_7) 의
 * P_INI_PAYMENT 코드:
 *   신용카드   → CARD
 *   계좌이체   → BANK
 *   가상계좌   → VBANK
 *   휴대폰     → MOBILE   ← (PC 의 'HPP' 와 다름)
 *   도서문화   → BCSH
 *   비인증카드 → NOAUTHCARD
 *
 * 회귀: 휴대폰 결제수단의 P_INI_PAYMENT 값이 'HPP' 로 설정되어 PG 가
 * "잘못된 P_INI_PAYMENT 입니다." 응답을 반환하던 문제를 차단한다.
 */
describe('requestPaymentHandler — 모바일 P_INI_PAYMENT 매핑', () => {
    const PG_PAYMENT = {
        payment_method: 'card',
        order_number: 'ORD-MOBILE-001',
        order_name: 'Mobile Test',
        amount: 1000,
        customer_name: '홍길동',
        customer_phone: '01012345678',
        customer_email: 'test@test.com',
    };

    const CLIENT_CONFIG = {
        data: {
            mid: 'INIpayTest',
            japan_enabled: false,
            japan_mid: '',
            callback_urls: {
                mobile_signature: '/api/plugins/sirsoft-pay_kginicis/payment/mobile/signature',
                mobile_callback: `${SITE_ORIGIN}/plugins/sirsoft-pay_kginicis/payment/mobile/callback`,
                mobile_vbank_notify: `${SITE_ORIGIN}/plugins/sirsoft-pay_kginicis/payment/mobile/vbank-notify`,
            },
        },
    };

    let apiGet: ReturnType<typeof vi.fn>;
    let apiPost: ReturnType<typeof vi.fn>;
    let submitSpy: ReturnType<typeof vi.spyOn>;
    let originalUserAgent: PropertyDescriptor | undefined;
    let originalPlatform: PropertyDescriptor | undefined;
    let originalMaxTouchPoints: PropertyDescriptor | undefined;

    function getLastSubmittedFormFields(): Record<string, string> {
        const forms = document.body.querySelectorAll('form');
        const form = forms[forms.length - 1];
        if (!form) throw new Error('No form was submitted');
        const fields: Record<string, string> = {};
        form.querySelectorAll('input[type="hidden"]').forEach((el) => {
            const input = el as HTMLInputElement;
            fields[input.name] = input.value;
        });
        return fields;
    }

    beforeEach(() => {
        apiGet = vi.fn().mockResolvedValue(CLIENT_CONFIG);
        apiPost = vi.fn().mockResolvedValue({
            data: { chkfake: 'chkfakestub', mobile_payment_url: 'https://mobile.inicis.com/smart/payment/' },
        });
        (window as Record<string, unknown>).G7Core = {
            api: { get: apiGet, post: apiPost },
            state: { setLocal: vi.fn() },
            toast: { error: vi.fn() },
        };
        submitSpy = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});

        // 모바일 UA 강제 (isMobileUserAgent → true)
        originalUserAgent = Object.getOwnPropertyDescriptor(window.navigator, 'userAgent');
        originalPlatform = Object.getOwnPropertyDescriptor(window.navigator, 'platform');
        originalMaxTouchPoints = Object.getOwnPropertyDescriptor(window.navigator, 'maxTouchPoints');
        Object.defineProperty(window.navigator, 'userAgent', {
            value: 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)',
            configurable: true,
        });
    });

    afterEach(() => {
        delete (window as Record<string, unknown>).G7Core;
        document.body.innerHTML = '';
        clearMobilePaymentReturnPending();
        if (originalUserAgent) {
            Object.defineProperty(window.navigator, 'userAgent', originalUserAgent);
        } else {
            delete (window.navigator as unknown as Record<string, unknown>).userAgent;
        }
        if (originalPlatform) {
            Object.defineProperty(window.navigator, 'platform', originalPlatform);
        } else {
            delete (window.navigator as unknown as Record<string, unknown>).platform;
        }
        if (originalMaxTouchPoints) {
            Object.defineProperty(window.navigator, 'maxTouchPoints', originalMaxTouchPoints);
        } else {
            delete (window.navigator as unknown as Record<string, unknown>).maxTouchPoints;
        }
        vi.restoreAllMocks();
    });

    // @scenario flow=mobile
    // @effects mobile_form_follows_manual
    it("휴대폰 결제(phone) → P_INI_PAYMENT='MOBILE' (매뉴얼 표준)", async () => {
        await requestPaymentHandler({
            params: {
                pgPaymentData: { ...PG_PAYMENT, payment_method: 'phone' },
            },
        });

        expect(submitSpy).toHaveBeenCalledTimes(1);
        const fields = getLastSubmittedFormFields();
        expect(fields.P_INI_PAYMENT).toBe('MOBILE');
        // 회귀 차단: PC 의 HPP 값을 모바일에 잘못 매핑하지 않도록
        expect(fields.P_INI_PAYMENT).not.toBe('HPP');
    });

    // @scenario flow=mobile
    // @effects mobile_form_follows_manual
    it('모바일 결제 폼 제출 전 복귀 표시를 남겨 뒤로가기 시 blur 상태를 해제할 수 있게 한다', async () => {
        await requestPaymentHandler({
            params: { pgPaymentData: { ...PG_PAYMENT, payment_method: 'card' } },
        });

        const form = document.body.querySelector('form') as HTMLFormElement | null;
        expect(form?.id).toMatch(/^kginicis_pay_form_mobile_/);
        expect(consumeMobilePaymentReturnPending()).toBe(true);
    });

    // @scenario flow=mobile
    // @effects mobile_form_follows_manual
    it('iPadOS 데스크탑 UA도 모바일 결제 폼으로 분기한다', async () => {
        Object.defineProperty(window.navigator, 'userAgent', {
            value: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 ' +
                '(KHTML, like Gecko) Version/17.0 Safari/605.1.15',
            configurable: true,
        });
        Object.defineProperty(window.navigator, 'platform', {
            value: 'MacIntel',
            configurable: true,
        });
        Object.defineProperty(window.navigator, 'maxTouchPoints', {
            value: 5,
            configurable: true,
        });

        await requestPaymentHandler({
            params: { pgPaymentData: { ...PG_PAYMENT, payment_method: 'card' } },
        });

        expect(submitSpy).toHaveBeenCalledTimes(1);
        const form = document.body.querySelector('form') as HTMLFormElement | null;
        const fields = getLastSubmittedFormFields();
        expect(form?.id).toMatch(/^kginicis_pay_form_mobile_/);
        expect(fields.P_INI_PAYMENT).toBe('CARD');
    });

    // @scenario flow=mobile
    // @effects mobile_form_follows_manual
    it.each([
        ['card', 'CARD'],
        ['vbank', 'VBANK'],
        ['bank', 'BANK'],
    ])("결제수단 %s → P_INI_PAYMENT='%s' (매뉴얼 표준 유지)", async (paymentMethod, expected) => {
        await requestPaymentHandler({
            params: { pgPaymentData: { ...PG_PAYMENT, payment_method: paymentMethod } },
        });
        const fields = getLastSubmittedFormFields();
        expect(fields.P_INI_PAYMENT).toBe(expected);
    });

    /**
     * 회귀 — KG 이니시스 모바일 휴대폰결제 매뉴얼은 P_HPP_METHOD 가 필수
     * (manual.inicis.com/pay/stdpay_m.html). 누락 시 PG 가 MX1006 으로 반려.
     * 운영 검증으로 Playwright 재현 후 확인.
     */
    // @scenario flow=mobile
    // @effects mobile_form_follows_manual
    it("휴대폰결제 → P_HPP_METHOD='2' 필수 전송 (MX1006 회귀 차단)", async () => {
        await requestPaymentHandler({
            params: { pgPaymentData: { ...PG_PAYMENT, payment_method: 'phone' } },
        });
        const fields = getLastSubmittedFormFields();
        expect(fields.P_INI_PAYMENT).toBe('MOBILE');
        // 실물상품 코드 '2' (G7 이커머스는 배송 상품 중심)
        expect(fields.P_HPP_METHOD).toBe('2');
    });

    // @scenario flow=mobile
    // @effects mobile_form_follows_manual
    it.each([
        ['card'],
        ['vbank'],
        ['bank'],
    ])("결제수단 %s → P_HPP_METHOD 미전송 (휴대폰결제 전용)", async (paymentMethod) => {
        await requestPaymentHandler({
            params: { pgPaymentData: { ...PG_PAYMENT, payment_method: paymentMethod } },
        });
        const fields = getLastSubmittedFormFields();
        expect(fields.P_HPP_METHOD).toBeUndefined();
    });

    /**
     * 회귀 — KG 이니시스 모바일 표준결제 매뉴얼은 가상계좌 결제 시 P_NOTI_URL 필수
     * (manual.inicis.com/pay/stdpay_m.html). PC 가상계좌는 가맹점 어드민에 등록된
     * URL 로 통보되지만, 모바일은 요청에 P_NOTI_URL 을 직접 명시해야 KG 이니시스가
     * 입금 통보를 보낼 수 있다.
     */
    // @scenario flow=mobile
    // @effects mobile_form_follows_manual
    it("가상계좌(vbank) 결제 → P_NOTI_URL 필수 전송", async () => {
        await requestPaymentHandler({
            params: { pgPaymentData: { ...PG_PAYMENT, payment_method: 'vbank' } },
        });
        const fields = getLastSubmittedFormFields();
        expect(fields.P_INI_PAYMENT).toBe('VBANK');
        expect(fields.P_NOTI_URL).toBe(
            `${SITE_ORIGIN}/plugins/sirsoft-pay_kginicis/payment/mobile/vbank-notify`,
        );
    });

    /**
     * @scenario surface=mobile, due=present
     * @effects mobile_sends_vbank_dt_and_tm
     */
    it('모바일 가상계좌는 주문 입금 기한을 P_VBANK_DT·P_VBANK_TM 으로 넘긴다', async () => {
        await requestPaymentHandler({
            params: { pgPaymentData: { ...PG_PAYMENT, payment_method: 'vbank', vbank_due_at: '2026-10-10T13:39:23+09:00' } },
        });
        const fields = getLastSubmittedFormFields();
        expect(fields.P_VBANK_DT).toBe('20261010');
        expect(fields.P_VBANK_TM).toBe('1339');
    });

    /**
     * @scenario surface=mobile, due=absent
     * @effects missing_due_or_other_method_sends_nothing
     */
    it('모바일 결제는 입금 기한이 없거나 가상계좌가 아니면 P_VBANK_DT 를 보내지 않는다', async () => {
        await requestPaymentHandler({ params: { pgPaymentData: { ...PG_PAYMENT, payment_method: 'vbank' } } });
        expect(getLastSubmittedFormFields().P_VBANK_DT).toBeUndefined();

        await requestPaymentHandler({
            params: { pgPaymentData: { ...PG_PAYMENT, payment_method: 'card', vbank_due_at: '2026-10-10T13:39:23+09:00' } },
        });
        const fields = getLastSubmittedFormFields();
        expect(fields.P_VBANK_DT).toBeUndefined();
        expect(fields.P_VBANK_TM).toBeUndefined();
    });

    // @scenario flow=mobile
    // @effects mobile_form_follows_manual
    it.each([
        ['card'],
        ['bank'],
        ['phone'],
    ])("결제수단 %s → P_NOTI_URL 미전송 (가상계좌 전용)", async (paymentMethod) => {
        await requestPaymentHandler({
            params: { pgPaymentData: { ...PG_PAYMENT, payment_method: paymentMethod } },
        });
        const fields = getLastSubmittedFormFields();
        expect(fields.P_NOTI_URL).toBeUndefined();
    });

    // @scenario flow=mobile
    // @effects mobile_form_follows_manual
    it('모바일 네이버페이는 wcard 엔드포인트와 선택 결제수단 추적 쿼리를 전송한다', async () => {
        await requestPaymentHandler({
            params: { pgPaymentData: { ...PG_PAYMENT, payment_method: 'kginicis_naverpay' } },
        });

        const form = document.body.querySelector('form') as HTMLFormElement;
        const fields = getLastSubmittedFormFields();

        expect(form.action).toBe('https://mobile.inicis.com/smart/wcard/');
        expect(fields.P_INI_PAYMENT).toBeUndefined();
        expect(fields.P_RESERVED).toContain('d_npay=Y');
        expect(fields.P_SKIP_TERMS).toBe('Y');
        expect(fields.P_NEXT_URL).toBe(
            `${SITE_ORIGIN}/plugins/sirsoft-pay_kginicis/payment/mobile/callback` +
                `?orderId=${encodeURIComponent(PG_PAYMENT.order_number)}` +
                '&selectedPaymentMethod=kginicis_naverpay',
        );
    });
    // @scenario flow=mobile
    // @effects tax_split_follows_manual
    it('모바일 결제는 면세분이 있을 때만 P_TAX·P_TAXFREE 를 싣는다', async () => {
        await requestPaymentHandler({
            params: { pgPaymentData: { ...PG_PAYMENT, amount: 16000, tax_free_amount: 5000 } },
        });
        expect(getLastSubmittedFormFields()).toMatchObject({ P_AMT: '16000', P_TAX: '1000', P_TAXFREE: '5000' });

        await requestPaymentHandler({ params: { pgPaymentData: { ...PG_PAYMENT } } });
        const fields = getLastSubmittedFormFields();
        expect(fields.P_TAX).toBeUndefined();
        expect(fields.P_TAXFREE).toBeUndefined();
    });
});

describe('buildInicisTaxAmounts — 부가세·비과세 분할', () => {
    const base = { order_number: 'ORD-1', order_name: '주문', amount: 15000 };

    // @scenario flow=pc_standard
    // @effects tax_split_follows_manual
    it('과세분을 주문 부가세 비율로 나누고, 과세 합계가 없으면 기본 세율·0 이면 부가세 0', () => {
        expect(buildInicisTaxAmounts({ ...base, tax_free_amount: 4000, tax_amount: 11000, vat_amount: 1000 }))
            .toEqual({ tax: 1000, taxFree: 4000 });
        expect(buildInicisTaxAmounts({ ...base, tax_free_amount: 4000 })).toEqual({ tax: 1000, taxFree: 4000 });
        expect(buildInicisTaxAmounts({ ...base, tax_free_amount: 4000, tax_amount: 0, vat_amount: 0 }))
            .toEqual({ tax: 0, taxFree: 4000 });
    });

    // @scenario flow=pc_standard
    // @effects tax_split_follows_manual
    it('면세분이 결제액보다 크면 결제액으로 자르고, 면세분이 없으면 null', () => {
        expect(buildInicisTaxAmounts({ ...base, amount: 3000, tax_free_amount: 5000 })).toEqual({ tax: 0, taxFree: 3000 });
        expect(buildInicisTaxAmounts({ ...base, tax_free_amount: 0 })).toBeNull();
        expect(buildInicisTaxAmounts(base)).toBeNull();
    });
});

/**
 * SDK 주입 출처 게이트 (동적 스크립트 주입 정책).
 *
 * PG SDK 는 서비스 SDK 라 자체 호스팅할 수 없다. 그래서 **주입 직전에** 호스트를
 * 확인하는 것이 유일한 게이트다. 확장자 없는 SDK URL 은 정적 검사에도 걸리지 않는다.
 *
 * manifest `trusted_script_hosts` 와 코드 상수가 어긋나면 그 차집합이 그대로
 * 사각이 되므로 두 목록의 일치도 함께 고정한다.
 */
describe('SDK URL 신뢰 호스트 게이트', () => {
    const TRUSTED_SDK_URL = 'https://stdpay.inicis.com/stdjs/INIStdPay.js';

    // @scenario flow=sdk_gate
    // @effects sdk_host_allowlisted
    it('신뢰 호스트 https URL 은 통과한다', () => {
        expect(() => assertTrustedSdkUrl(TRUSTED_SDK_URL)).not.toThrow();
    });

    // @scenario flow=sdk_gate
    // @effects sdk_host_allowlisted
    it.each([
        ['미신뢰 호스트', 'https://cdn.evil.com/sdk.js'],
        ['http (평문)', TRUSTED_SDK_URL.replace('https://', 'http://')],
        ['protocol-relative', TRUSTED_SDK_URL.replace('https://', '//')],
        ['상대 경로', '/local/sdk.js'],
        ['빈 문자열', ''],
        ['javascript 스킴', 'javascript:alert(1)'],
        ['신뢰 호스트를 userinfo 로 위장', 'https://evil.com/@' + new URL(TRUSTED_SDK_URL).hostname + '/x.js'],
        ['신뢰 호스트를 서브도메인 접미로 위장', 'https://' + new URL(TRUSTED_SDK_URL).hostname + '.evil.com/x.js'],
    ])('%s 는 거부된다', (_label, url) => {
        expect(() => assertTrustedSdkUrl(url as string)).toThrow();
    });

    // @scenario flow=sdk_gate
    // @effects sdk_host_allowlisted
    it('manifest trusted_script_hosts 와 KNOWN_SDK_HOSTS 가 일치한다', () => {
        const manifest = JSON.parse(
            readFileSync(resolve(__dirname, '../../../../plugin.json'), 'utf-8')
        );

        expect([...(manifest.trusted_script_hosts ?? [])].sort()).toEqual(
            [...KNOWN_SDK_HOSTS].sort()
        );
    });

    // @scenario flow=sdk_gate
    // @effects sdk_host_allowlisted
    it('manifest 가 호스트별 사유를 함께 선언한다', () => {
        const manifest = JSON.parse(
            readFileSync(resolve(__dirname, '../../../../plugin.json'), 'utf-8')
        );

        for (const host of KNOWN_SDK_HOSTS) {
            expect(typeof manifest.trusted_script_hosts_reason?.[host]).toBe('string');
            expect(manifest.trusted_script_hosts_reason[host].length).toBeGreaterThan(0);
        }
    });
});

describe('resolvePaymentErrorMessage — 화면에 보일 결제 오류 문구', () => {
    afterEach(() => {
        delete (window as Record<string, unknown>).G7Core;
    });

    // @scenario flow=entry_guard
    // @effects payment_error_message_is_translated_for_screens
    it('이미 번역된 오류는 그 문구를 쓴다', () => {
        expect(resolvePaymentErrorMessage(new InicisUserFacingError('결제 모듈 주소가 올바르지 않습니다.'))).toBe('결제 모듈 주소가 올바르지 않습니다.');
    });

    // @scenario flow=entry_guard
    // @effects payment_error_message_is_translated_for_screens
    it('서버가 준 응답 문구가 있으면 그 문구를 쓴다', () => {
        const error = Object.assign(new Error('Request failed with status code 422'), { response: { data: { message: '주문 금액이 바뀌었습니다.' } } });
        expect(resolvePaymentErrorMessage(error)).toBe('주문 금액이 바뀌었습니다.');
    });

    // @scenario flow=entry_guard
    // @effects payment_error_message_is_translated_for_screens
    it('내부 영어 오류와 네트워크 오류는 번역된 일반 문구로 바꾼다', () => {
        (window as Record<string, unknown>).G7Core = {
            t: (key: string) => (key === 'sirsoft-pay_kginicis.payment.error.request_failed' ? 'Could not start the payment. Please try again in a moment.' : key),
        };
        expect(resolvePaymentErrorMessage(new Error('KG Inicis live standard payment is not configured.'))).toBe('Could not start the payment. Please try again in a moment.');
        expect(resolvePaymentErrorMessage(new Error('Network Error'))).toBe('Could not start the payment. Please try again in a moment.');
    });
});

/**
 * 개인결제(PP…) 결제 링크 복귀
 *
 * 서버가 개인결제 결제 데이터에 `payment_context='personal_payment'`·`return_url`(결제 링크 화면)을 싣는다. 결제창을 닫으면
 * 체크아웃이 아니라 그 주소로 돌아가고, 결제창을 열기 전 실패는 주문서 오류 모달을 열지 않고 문구를 담아 던진다(결제 링크
 * 화면 핸들러가 받는다). 다른 맥락의 `return_url` 은 복귀 주소로 쓰지 않는다.
 */
describe('requestPaymentHandler — 개인결제(PP) 결제 링크 복귀', () => {
    const RETURN_URL = `${SITE_ORIGIN}/pay/link-token-1?pp_result=cancelled`;
    const PP_PAYMENT = {
        payment_method: 'card',
        order_number: 'PP20261220000001',
        order_name: '개인결제',
        amount: 5000,
        payment_context: 'personal_payment',
        return_url: RETURN_URL,
    };
    const CLIENT_CONFIG = {
        data: {
            mid: 'INIpayTest',
            sdk_url: 'https://stgstdpay.inicis.com/stdjs/INIStdPay.js',
            japan_enabled: false,
            japan_mid: '',
            use_escrow: false,
            use_credit_point: false,
            callback_urls: {
                signature: '/api/plugins/sirsoft-pay_kginicis/payment/signature',
                close_report: `${SITE_ORIGIN}/api/plugins/sirsoft-pay_kginicis/payment/close-report`,
                callback: `${SITE_ORIGIN}/plugins/sirsoft-pay_kginicis/payment/callback`,
                close: `${SITE_ORIGIN}/plugins/sirsoft-pay_kginicis/payment/close`,
            },
        },
    };

    let originalLocation: Location;
    let originalUserAgent: PropertyDescriptor | undefined;
    let hrefSet: string[];
    let apiGet: ReturnType<typeof vi.fn>;
    let apiPost: ReturnType<typeof vi.fn>;
    let modalOpen: ReturnType<typeof vi.fn>;
    let paySpy: ReturnType<typeof vi.fn>;

    beforeEach(() => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        vi.spyOn(console, 'info').mockImplementation(() => {});
        originalLocation = window.location;
        hrefSet = [];
        Object.defineProperty(window, 'location', {
            value: {
                origin: SITE_ORIGIN,
                pathname: '/pay/link-token-1',
                search: '',
                get href() { return `${SITE_ORIGIN}/pay/link-token-1`; },
                set href(v: string) { hrefSet.push(v); },
            },
            configurable: true,
            writable: true,
        });
        originalUserAgent = Object.getOwnPropertyDescriptor(window.navigator, 'userAgent');
        Object.defineProperty(window.navigator, 'userAgent', {
            value: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0)',
            configurable: true,
        });
        apiGet = vi.fn().mockResolvedValue(CLIENT_CONFIG);
        apiPost = vi.fn().mockResolvedValue({ data: { signature: 's', verification: 'v', mKey: 'm' } });
        modalOpen = vi.fn();
        paySpy = vi.fn();
        (window as any).INIStdPay = { pay: paySpy };
        (window as Record<string, unknown>).G7Core = {
            api: { get: apiGet, post: apiPost },
            state: { setLocal: vi.fn() },
            modal: { open: modalOpen },
        };
        clearStandardPaymentCloseReportContext();
    });

    afterEach(() => {
        Object.defineProperty(window, 'location', { value: originalLocation, configurable: true, writable: true });
        if (originalUserAgent) {
            Object.defineProperty(window.navigator, 'userAgent', originalUserAgent);
        }
        delete (window as any).INIStdPay;
        delete (window as Record<string, unknown>).G7Core;
        document.body.innerHTML = '';
        clearStandardPaymentCloseReportContext();
        vi.restoreAllMocks();
    });

    // @scenario flow=personal_payment
    // @effects personal_payment_return_url_becomes_the_window_return
    it('payment_context=personal_payment 일 때만 return_url 을 결제창 복귀 주소로 옮긴다', () => {
        const pp: Record<string, unknown> = { ...PP_PAYMENT };
        normalizePersonalPaymentData(pp as never);
        expect(pp.claim_cancel_return_url).toBe(RETURN_URL);

        const other: Record<string, unknown> = { ...PP_PAYMENT, payment_context: 'order' };
        normalizePersonalPaymentData(other as never);
        expect(other.claim_cancel_return_url).toBeUndefined();

        const empty: Record<string, unknown> = { ...PP_PAYMENT, return_url: '' };
        normalizePersonalPaymentData(empty as never);
        expect(empty.claim_cancel_return_url).toBeUndefined();
    });

    // @scenario flow=personal_payment
    // @effects personal_payment_window_close_returns_to_the_link_page
    it('PC 결제창을 닫으면 주문 닫힘 보고 없이 결제 링크 화면(return_url)으로 돌아간다', async () => {
        await requestPaymentHandler({ params: { pgPaymentData: { ...PP_PAYMENT } } });

        expect(paySpy).toHaveBeenCalledTimes(1);
        expect(apiPost).toHaveBeenCalledWith(
            expect.stringContaining('/plugins/sirsoft-pay_kginicis/payment/signature'),
            expect.objectContaining({ oid: 'PP20261220000001', price: 5000 }),
        );

        handleStandardPaymentWindowClosed('inicis-close-url');
        await new Promise((resolve) => setTimeout(resolve, 0));

        expect(hrefSet).toEqual([RETURN_URL]);
        expect(apiPost).not.toHaveBeenCalledWith(expect.stringContaining('close-report'), expect.anything());
    });

    // @scenario flow=personal_payment
    // @effects personal_payment_entry_failure_is_handed_to_the_link_page
    it('결제창을 열기 전 실패는 주문서 오류 모달을 열지 않고 문구를 담아 결제 링크 화면에 넘긴다', async () => {
        apiGet.mockResolvedValue({});

        await expect(requestPaymentHandler({ params: { pgPaymentData: { ...PP_PAYMENT } } }))
            .rejects.toThrow('결제 설정을 불러오지 못했습니다. 잠시 후 다시 시도해 주세요.');

        expect(modalOpen).not.toHaveBeenCalled();
        expect(paySpy).not.toHaveBeenCalled();
    });
});
