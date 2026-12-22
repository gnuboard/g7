// e2e:allow 가상계좌 결제창은 외부 나이스페이먼츠 테스트 결제창으로 이어져 공용 E2E 로 재현하지 않는다. 대체 검증: Vitest 바이트 절단 단언 2건 + 브라우저 실측(한글 6자 주문자 → 결제창 예금주명 5자 「남궁홍길동」, 주문 입금대기) / 클레임 추가결제의 결제창 열기 전 실패를 신청서로 넘김(문구를 담아 throw) — 외부 PG 결제창이라 spec 으로 재현하지 않고 Chrome MCP 실측(이력 20261114_0354 매트릭스 T2, T4-c, T8-e~g)과 Vitest 로 고정한다.
/**
 * requestPayment 핸들러 테스트
 *
 * 나이스페이먼츠 결제창 호출 핸들러의 입력 검증 및 에러 경로 동작을 검증합니다.
 * SDK 로드/goPay 호출/모바일 redirect 등 외부 부수효과 의존 흐름은
 * tests/scenarios 매니페스트(통합 시나리오)에서 다루며, 본 단위 테스트는
 * "초기 가드 + catch 블록 정상 호출" 두 축에 집중합니다.
 *
 * 결제수단은 액션 인자(`paymentMethod` → `pgPaymentData.payment_method`)로만 받고, SignData 발급은 G7Core.api 로
 * 보낸다 — 엔진 내부 화면 상태(`window.__templateApp`)·로그인 토큰 직접 읽기·원시 fetch 를 쓰지 않는다.
 *
 * 시나리오: plugins/_bundled/sirsoft-pay_nicepayments/tests/scenarios/public-core-api-only.yaml
 */
import { readFileSync } from 'fs';
import { resolve } from 'path';
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { assertTrustedSdkUrl, buildNicepayTaxFields, KNOWN_SDK_HOSTS, requestPaymentHandler } from '../../handlers/requestPayment';

/** 서버(buildPgPaymentData)가 내려주는 모양 — 결제수단 ID 를 함께 싣는다 */
const PG_PAYMENT = {
    order_number: 'ORD-001',
    order_name: 'Test Order',
    amount: 10000,
    payment_method: 'card',
    customer_email: 'buyer@example.com',
    customer_phone: '01012345678',
};

describe('requestPaymentHandler', () => {
    let apiGet: ReturnType<typeof vi.fn>;
    let apiPost: ReturnType<typeof vi.fn>;
    let setLocalSpy: ReturnType<typeof vi.fn>;
    let toastErrorSpy: ReturnType<typeof vi.fn>;
    let globalState: Record<string, unknown>;

    beforeEach(() => {
        apiGet = vi.fn();
        apiPost = vi.fn();
        setLocalSpy = vi.fn();
        toastErrorSpy = vi.fn();
        globalState = {};
        (window as Record<string, unknown>).G7Core = {
            api: { get: apiGet, post: apiPost },
            state: { setLocal: setLocalSpy, get: () => globalState },
            toast: { error: toastErrorSpy },
        };
    });

    afterEach(() => {
        delete (window as Record<string, unknown>).G7Core;
        vi.restoreAllMocks();
    });

    // @scenario concern=payment_entry
    // @effects payment_entry_guarded
    it('pgPaymentData가 없으면 console.error 후 조기 반환', async () => {
        const consoleSpy = vi.spyOn(console, 'error').mockImplementation(() => {});

        await requestPaymentHandler({ params: {} });

        expect(consoleSpy).toHaveBeenCalledWith(
            expect.stringContaining('pgPaymentData is required')
        );
        expect(apiGet).not.toHaveBeenCalled();
        expect(setLocalSpy).not.toHaveBeenCalled();
    });

    /**
     * 애플페이는 iOS 기기에서만 결제된다 — 데스크톱이면 결제 설정 조회 전에 토스트로 멈춘다.
     */
    // @scenario concern=payment_entry
    // @effects apple_pay_blocked_off_ios_before_config
    it('iOS 가 아니면 애플페이 결제를 결제 설정 조회 없이 토스트로 멈춘다', async () => {
        vi.spyOn(navigator, 'userAgent', 'get').mockReturnValue(
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36',
        );
        (window as any).G7Core.t = vi.fn((key: string) => key === 'sirsoft-pay_nicepayments.payment.error.applepay_ios_only'
            ? '애플페이는 iOS 기기(아이폰·아이패드)에서만 결제할 수 있습니다.'
            : key);

        await requestPaymentHandler({ params: { pgPaymentData: PG_PAYMENT, paymentMethod: 'nicepay_applepay' } });

        expect(apiGet).not.toHaveBeenCalled();
        expect(toastErrorSpy).toHaveBeenCalledWith('애플페이는 iOS 기기(아이폰·아이패드)에서만 결제할 수 있습니다.');
        expect(setLocalSpy).toHaveBeenCalledWith({ isSubmittingOrder: false, paymentMethod: 'nicepay_applepay' });
    });

    // @scenario concern=payment_entry
    // @effects payment_method_from_action_argument_only
    it('결제수단이 액션 인자에 없으면 결제를 시작하지 않는다 — 화면 상태나 card 로 추측하지 않는다', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        (window as unknown as Record<string, unknown>).__templateApp = {
            globalState: { _local: { paymentMethod: 'vbank' } },
        };

        try {
            const { payment_method: _omit, ...withoutMethod } = PG_PAYMENT;
            await requestPaymentHandler({ params: { pgPaymentData: withoutMethod } });

            expect(apiGet).not.toHaveBeenCalled();
            expect(setLocalSpy).toHaveBeenCalledWith({ isSubmittingOrder: false });
            expect(toastErrorSpy).toHaveBeenCalledWith(expect.stringContaining('결제 중 오류가 발생'));
        } finally {
            delete (window as unknown as Record<string, unknown>).__templateApp;
        }
    });

    // @scenario concern=payment_entry
    // @effects payment_entry_guarded
    it('client config 응답에 data 가 없으면 console.error 후 조기 반환', async () => {
        const consoleSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
        apiGet.mockResolvedValue({}); // data 누락

        await requestPaymentHandler({ params: { pgPaymentData: PG_PAYMENT } });

        expect(consoleSpy).toHaveBeenCalledWith(
            expect.stringContaining('Failed to fetch client config'),
            expect.anything()
        );
        expect(setLocalSpy).not.toHaveBeenCalled();
    });

    // @scenario concern=payment_entry
    // @effects payment_entry_guarded
    it('client config API 자체가 throw 하면 catch 블록에서 toast.error + setLocal 복구', async () => {
        const consoleSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
        apiGet.mockRejectedValue(new Error('Network error'));

        await requestPaymentHandler({ params: { pgPaymentData: PG_PAYMENT } });

        expect(consoleSpy).toHaveBeenCalledWith(
            expect.stringContaining('requestPayment error'),
            expect.any(Error)
        );
        // 서버가 내려준 결제수단(pgPaymentData.payment_method)으로 복구
        expect(setLocalSpy).toHaveBeenCalledWith({
            isSubmittingOrder: false,
            paymentMethod: 'card',
        });
        expect(toastErrorSpy).toHaveBeenCalledWith(
            expect.stringContaining('결제 중 오류가 발생')
        );
    });

    /**
     * 클레임 추가결제는 신청서 화면에서 열린다 — 토스트만 띄우면 신청서의 [결제하기]가 「결제 진행 중…」에 멈췄다.
     * 문구를 담아 던져 이커머스 신청서 핸들러가 dispatch 결과로 받아 진행 표시를 내리고 버튼 아래에 보이게 한다.
     */
    // @scenario concern=payment_entry
    // @effects claim_payment_entry_failure_is_handed_to_the_claim_screen
    it('클레임 추가결제의 결제창 열기 전 실패는 토스트 대신 문구를 담아 던진다', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        apiGet.mockRejectedValue(new Error('Network error'));

        await expect(requestPaymentHandler({
            params: {
                pgPaymentData: {
                    ...PG_PAYMENT,
                    order_number: 'CP20260915-0001',
                    claim_cancel_return_url: '/mypage/claims/EX-1?claim_payment=cancelled&claim_number=EX-1',
                },
            },
        })).rejects.toThrow('결제 중 오류가 발생');

        expect(toastErrorSpy).not.toHaveBeenCalled();
        expect(setLocalSpy).not.toHaveBeenCalled();
    });

    // @scenario concern=payment_entry
    // @effects claim_payment_entry_failure_is_handed_to_the_claim_screen
    it('클레임 추가결제에서 설정을 받지 못해도 일반 결제 오류 문구를 담아 던진다', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        apiGet.mockResolvedValue({});

        const outcome = await requestPaymentHandler({
            params: {
                pgPaymentData: {
                    ...PG_PAYMENT,
                    order_number: 'CP20260915-0001',
                    claim_cancel_return_url: '/mypage/claims/EX-1?claim_payment=cancelled&claim_number=EX-1',
                },
            },
        }).then(() => 'resolved', (e: Error) => `rejected:${e.message}`);

        // try 안의 실패는 catch 가 받아 일반 결제 오류 문구로 다시 던진다 — 주문 결제의 토스트 문구와 같다.
        expect(outcome).toBe('rejected:결제 중 오류가 발생했습니다. 잠시 후 다시 시도해주세요.');
        expect(toastErrorSpy).not.toHaveBeenCalled();
    });

    // @scenario concern=payment_entry
    // @effects payment_method_from_action_argument_only
    it('paramPaymentMethod 가 명시되면 catch 시 그 값으로 복구', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        apiGet.mockRejectedValue(new Error('boom'));

        await requestPaymentHandler({
            params: {
                pgPaymentData: PG_PAYMENT,
                paymentMethod: 'nicepay_kakaopay',
            },
        });

        expect(setLocalSpy).toHaveBeenCalledWith({
            isSubmittingOrder: false,
            paymentMethod: 'nicepay_kakaopay',
        });
    });

    // @scenario concern=payment_entry
    // @effects payment_entry_guarded
    it('catch 블록은 결제 진행 플래그를 반드시 false 로 리셋', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        apiGet.mockRejectedValue(new Error('fail'));
        (window as unknown as Record<string, unknown>).__sirsoftNicepayPaymentInProgress = true;

        await requestPaymentHandler({ params: { pgPaymentData: PG_PAYMENT } });

        expect(
            (window as unknown as Record<string, unknown>).__sirsoftNicepayPaymentInProgress
        ).toBe(false);
    });

    /**
     * 모바일 환경에서 카드 외 결제수단 선택 시 PayMethod 회귀 차단.
     *
     * 증상 (회귀 시): 모바일에서 가상계좌/계좌이체/휴대폰결제를 선택해도
     *   NicePay 모바일 결제창이 카드결제 화면으로 열림.
     * 원인 후보: requestPaymentHandler 의 paymentMethod → payMethodMap 매핑이
     *   isMobile 분기 진입 전에 적용되어야 하는데, 누락되거나 모바일 코드 경로에서
     *   덮어쓰이면 PayMethod 가 항상 CARD 로 고정.
     *
     * 검증 전략: navigator.userAgentData.mobile = true 로 모바일 판정 강제.
     *   G7Core.api.post (signData) 와 apiGet (client-config + order) 을 mock 한 뒤,
     *   HTMLFormElement.prototype.submit 를 spy 로 가로채 form 의 hidden input
     *   PayMethod 값을 검증한다 (실제 NicePay 모바일 endpoint 로 redirect 되지 않음).
     */
    describe('모바일 환경 일반 결제수단 PayMethod 매핑', () => {
        const NICEPAY_MOBILE_HOST = 'web.nicepay.co.kr';
        const SIGN_DATA_URL = 'https://shop.example.test/plugins/sirsoft-pay_nicepayments/payment/sign-data';

        let submitSpy: ReturnType<typeof vi.spyOn>;
        let fetchSpy: ReturnType<typeof vi.spyOn>;
        let originalUserAgentData: PropertyDescriptor | undefined;

        beforeEach(() => {
            originalUserAgentData = Object.getOwnPropertyDescriptor(navigator, 'userAgentData');
            Object.defineProperty(navigator, 'userAgentData', {
                value: { mobile: true },
                configurable: true,
            });

            apiGet.mockImplementation((url: string) => {
                if (url.includes('client-config/nicepayments')) {
                    return Promise.resolve({
                        data: {
                            mid: 'SRpaytestm',
                            sdk_url: 'https://example/sdk.js',
                            sign_data_url: SIGN_DATA_URL,
                            callback_url: 'https://shop.example.test/plugins/sirsoft-pay_nicepayments/payment/callback',
                            useEscrow: false,
                        },
                    });
                }
                if (url.includes('/user/orders/')) {
                    return Promise.resolve({ data: {} });
                }
                return Promise.resolve({});
            });

            apiPost.mockResolvedValue({
                ediDate: '20260101000000',
                signData: 'fake-sig',
                mid: 'SRpaytestm',
            });
            fetchSpy = vi.spyOn(globalThis, 'fetch');

            submitSpy = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});
        });

        afterEach(() => {
            if (originalUserAgentData) {
                Object.defineProperty(navigator, 'userAgentData', originalUserAgentData);
            } else {
                delete (navigator as unknown as Record<string, unknown>).userAgentData;
            }
            submitSpy.mockRestore();
        });

        // 한 시험에서 결제를 여러 번 부르면 마지막 제출 폼을 본다(입금 기한·구매자명 시험)
        function getSubmittedField(name: string): string | null {
            const form = submitSpy.mock.instances[submitSpy.mock.instances.length - 1] as HTMLFormElement;
            const input = form.querySelector(`input[name="${name}"]`) as HTMLInputElement | null;
            return input?.value ?? null;
        }

        function getSubmittedFormAction(): string {
            const form = submitSpy.mock.instances[0] as HTMLFormElement;
            return form.action;
        }

        // @scenario concern=pay_method_mapping
        // @effects mobile_pay_method_mapped
        it("가상계좌(vbank)는 PayMethod='VBANK' 로 모바일 endpoint 에 POST", async () => {
            await requestPaymentHandler({
                params: { pgPaymentData: PG_PAYMENT, paymentMethod: 'vbank' },
            });

            expect(submitSpy).toHaveBeenCalledTimes(1);
            expect(getSubmittedField('PayMethod')).toBe('VBANK');
            expect(getSubmittedFormAction()).toContain(NICEPAY_MOBILE_HOST);
        });

        /**
         * 아이폰에서는 애플페이 결제 시점 확인을 통과해 애플페이 직결 코드(E025)로 결제창을 연다.
         *
         * @scenario concern=pay_method_mapping
         * @effects apple_pay_blocked_off_ios_before_config
         */
        it("iPhone 에서 애플페이(nicepay_applepay)는 DirectEasyPay='E025' 로 결제창을 연다", async () => {
            vi.spyOn(navigator, 'userAgent', 'get').mockReturnValue(
                'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1',
            );

            await requestPaymentHandler({
                params: { pgPaymentData: PG_PAYMENT, paymentMethod: 'nicepay_applepay' },
            });

            expect(submitSpy).toHaveBeenCalledTimes(1);
            expect(getSubmittedField('DirectEasyPay')).toBe('E025');
            expect(toastErrorSpy).not.toHaveBeenCalled();
        });

        /**
         * 가상계좌 계좌 만료 시각은 주문의 입금 기한(쇼핑몰 자동취소 기한)이다 — 넘기지 않으면 나이스가 자기
         * 기본 기한으로 계좌를 열고 콜백이 그 값으로 주문 기한을 덮어쓴다.
         *
         * @scenario due=present
         * @effects vbank_exp_date_carries_order_vbank_due
         */
        it('가상계좌는 주문 입금 기한을 VbankExpDate(YYYYMMDDHHmm) 로 넘긴다', async () => {
            await requestPaymentHandler({
                params: { pgPaymentData: { ...PG_PAYMENT, vbank_due_at: '2026-10-10T13:39:23+09:00' }, paymentMethod: 'vbank' },
            });

            expect(getSubmittedField('VbankExpDate')).toBe('202610101339');
        });

        /**
         * @scenario due=absent
         * @effects missing_due_or_other_method_sends_nothing
         */
        it('입금 기한이 없거나 가상계좌가 아니면 VbankExpDate 를 보내지 않는다', async () => {
            await requestPaymentHandler({ params: { pgPaymentData: PG_PAYMENT, paymentMethod: 'vbank' } });
            expect(getSubmittedField('VbankExpDate')).toBeNull();

            await requestPaymentHandler({
                params: { pgPaymentData: { ...PG_PAYMENT, vbank_due_at: '2026-10-10T13:39:23+09:00' }, paymentMethod: 'card' },
            });
            expect(getSubmittedField('VbankExpDate')).toBeNull();
        });

        /**
         * 나이스 가상계좌 결제창은 구매자명을 입금자명(예금주명) 기본값으로 쓰고 10바이트(EUC-KR — 한글 5자)를
         * 넘으면 「10bytes 이하」로 거절한다. 한글 6자 이상 주문자는 가상계좌로 결제할 수 없었다(후속 B 실측).
         *
         * @scenario case=vbank_over_limit
         * @effects vbank_buyer_name_cut_to_ten_euc_kr_bytes
         */
        it('가상계좌는 구매자명을 EUC-KR 10바이트(한글 5자) 안으로 글자 단위로 자른다', async () => {
            await requestPaymentHandler({
                params: { pgPaymentData: { ...PG_PAYMENT, customer_name: '남궁홍길동이' }, paymentMethod: 'vbank' },
            });
            expect(getSubmittedField('BuyerName')).toBe('남궁홍길동');

            await requestPaymentHandler({
                params: { pgPaymentData: { ...PG_PAYMENT, customer_name: 'ab홍길동cd' }, paymentMethod: 'vbank' },
            });
            expect(getSubmittedField('BuyerName')).toBe('ab홍길동cd');

            await requestPaymentHandler({
                params: { pgPaymentData: { ...PG_PAYMENT, customer_name: 'abc홍길동cd' }, paymentMethod: 'vbank' },
            });
            expect(getSubmittedField('BuyerName')).toBe('abc홍길동c');
        });

        /**
         * @scenario case=within_limit_or_other_method
         * @effects buyer_name_kept_when_within_limit_or_other_method
         */
        it('한도 안의 이름과 가상계좌가 아닌 결제수단은 구매자명을 그대로 넘긴다', async () => {
            await requestPaymentHandler({
                params: { pgPaymentData: { ...PG_PAYMENT, customer_name: '홍길동' }, paymentMethod: 'vbank' },
            });
            expect(getSubmittedField('BuyerName')).toBe('홍길동');

            await requestPaymentHandler({
                params: { pgPaymentData: { ...PG_PAYMENT, customer_name: '남궁홍길동이' }, paymentMethod: 'card' },
            });
            expect(getSubmittedField('BuyerName')).toBe('남궁홍길동이');
        });

        // @scenario concern=pay_method_mapping
        // @effects mobile_pay_method_mapped
        it("계좌이체(bank)는 PayMethod='BANK' 로 모바일 endpoint 에 POST", async () => {
            await requestPaymentHandler({
                params: { pgPaymentData: PG_PAYMENT, paymentMethod: 'bank' },
            });

            expect(submitSpy).toHaveBeenCalledTimes(1);
            expect(getSubmittedField('PayMethod')).toBe('BANK');
            expect(getSubmittedFormAction()).toContain(NICEPAY_MOBILE_HOST);
        });

        // @scenario concern=pay_method_mapping
        // @effects mobile_pay_method_mapped
        it("휴대폰결제(phone)는 PayMethod='CELLPHONE' 로 모바일 endpoint 에 POST", async () => {
            await requestPaymentHandler({
                params: { pgPaymentData: PG_PAYMENT, paymentMethod: 'phone' },
            });

            expect(submitSpy).toHaveBeenCalledTimes(1);
            expect(getSubmittedField('PayMethod')).toBe('CELLPHONE');
            expect(getSubmittedFormAction()).toContain(NICEPAY_MOBILE_HOST);
        });

        // @scenario concern=pay_method_mapping
        // @effects mobile_pay_method_mapped
        it("신용카드(card)는 PayMethod='CARD'", async () => {
            await requestPaymentHandler({
                params: { pgPaymentData: PG_PAYMENT, paymentMethod: 'card' },
            });

            expect(submitSpy).toHaveBeenCalledTimes(1);
            expect(getSubmittedField('PayMethod')).toBe('CARD');
        });

        // @scenario concern=pay_method_mapping
        // @effects payment_method_from_action_argument_only
        it('paymentMethod 미명시 시 서버가 내려준 pgPaymentData.payment_method 를 쓴다 — 엔진 화면 상태는 보지 않는다', async () => {
            (window as unknown as Record<string, unknown>).__templateApp = {
                globalState: { _local: { paymentMethod: 'card' } },
            };

            try {
                await requestPaymentHandler({ params: { pgPaymentData: { ...PG_PAYMENT, payment_method: 'vbank' } } });

                expect(getSubmittedField('PayMethod')).toBe('VBANK');
            } finally {
                delete (window as unknown as Record<string, unknown>).__templateApp;
            }
        });

        // @scenario concern=sign_data_member
        // @effects sign_data_via_core_api
        it('SignData 요청은 G7Core.api 로 주문자 이메일과 전화번호를 함께 전송 — 원시 fetch 를 쓰지 않는다', async () => {
            await requestPaymentHandler({
                params: { pgPaymentData: PG_PAYMENT, paymentMethod: 'card' },
            });

            expect(apiPost).toHaveBeenCalledTimes(1);
            const [url, body] = apiPost.mock.calls[0];
            expect(url).toBe(SIGN_DATA_URL);
            expect(body).toEqual({
                amt: PG_PAYMENT.amount,
                moid: PG_PAYMENT.order_number,
                buyer_email: PG_PAYMENT.customer_email,
                buyer_phone: PG_PAYMENT.customer_phone,
            });
            expect(fetchSpy).not.toHaveBeenCalled();
            expect(getSubmittedField('SignData')).toBe('fake-sig');
        });

        // @scenario concern=sign_data_member
        // @effects sign_data_retry_blocked_shows_server_guidance
        it('재결제를 이커머스가 할인 한도 소진으로 막으면(retry_blocked) 서버 안내 문구를 보이고, 그 밖의 거절은 일반 문구다', async () => {
            vi.spyOn(console, 'error').mockImplementation(() => {});
            const guidance = '이 주문에 적용된 할인의 한도가 소진되었습니다. 일반가로 새로 주문해 주세요.';
            apiPost.mockRejectedValueOnce({ response: { status: 422, data: { success: false, message: guidance, data: { retry_blocked: true } } } });

            await requestPaymentHandler({ params: { pgPaymentData: PG_PAYMENT, paymentMethod: 'card' } });
            expect(toastErrorSpy).toHaveBeenLastCalledWith(guidance);

            apiPost.mockRejectedValueOnce({ response: { status: 422, data: { success: false, message: '잘못된 요청입니다.' } } });
            await requestPaymentHandler({ params: { pgPaymentData: PG_PAYMENT, paymentMethod: 'card' } });
            expect(toastErrorSpy).toHaveBeenLastCalledWith(expect.stringContaining('결제 중 오류가 발생'));
        });

        // @scenario concern=sign_data_guest
        // @effects sign_data_via_core_api, guest_token_read_from_public_state_contract
        it('비회원이면 SignData 요청에 공개 상태 계약의 조회 토큰을 싣는다 — 실패 주문 재결제 복구의 소유자 증명', async () => {
            globalState.guestOrderToken = '1999999999|guest-token';

            await requestPaymentHandler({
                params: { pgPaymentData: PG_PAYMENT, paymentMethod: 'card' },
            });

            const headers = (apiPost.mock.calls[0][2]?.headers ?? {}) as Record<string, string>;
            expect(headers['X-Guest-Order-Token']).toBe('1999999999|guest-token');
            expect(headers.Authorization).toBeUndefined();
        });

        // @scenario concern=sign_data_member
        // @effects sign_data_via_core_api
        it('회원 Bearer 는 플러그인이 싣지 않는다 — 저장소의 로그인 토큰을 읽지 않고 G7Core.api 에 맡긴다', async () => {
            window.localStorage.setItem('auth_token', 'member-token');

            try {
                await requestPaymentHandler({
                    params: { pgPaymentData: PG_PAYMENT, paymentMethod: 'card' },
                });

                const headers = (apiPost.mock.calls[0][2]?.headers ?? {}) as Record<string, string>;
                expect(headers.Authorization).toBeUndefined();
                expect(headers['X-Guest-Order-Token']).toBeUndefined();
            } finally {
                window.localStorage.removeItem('auth_token');
            }
        });

        // @scenario concern=sign_data_member
        // @effects payment_entry_guarded
        it('SignData 발급이 실패하면 결제 폼을 제출하지 않고 오류를 알린다', async () => {
            vi.spyOn(console, 'error').mockImplementation(() => {});
            apiPost.mockRejectedValue(new Error('403'));

            await requestPaymentHandler({
                params: { pgPaymentData: PG_PAYMENT, paymentMethod: 'card' },
            });

            expect(submitSpy).not.toHaveBeenCalled();
            expect(toastErrorSpy).toHaveBeenCalledWith(expect.stringContaining('결제 중 오류가 발생'));
        });

        // @scenario concern=pay_method_mapping
        // @effects mobile_pay_method_mapped
        it("간편결제(nicepay_kakaopay)는 PayMethod='CARD' + DirectKakao=Y", async () => {
            await requestPaymentHandler({
                params: { pgPaymentData: PG_PAYMENT, paymentMethod: 'nicepay_kakaopay' },
            });

            expect(getSubmittedField('PayMethod')).toBe('CARD');
            expect(getSubmittedField('NicepayReserved')).toBe('DirectKakao=Y');
            expect(getSubmittedField('MallReserved')).toBe('nicepay_easy_pay_method=nicepay_kakaopay');
            expect(getSubmittedField('MallReserved1')).toBe('nicepay_kakaopay');
        });

        // @scenario concern=pay_method_mapping
        // @effects mobile_pay_method_mapped
        it('모바일 form 은 acceptCharset=euc-kr', async () => {
            await requestPaymentHandler({
                params: { pgPaymentData: PG_PAYMENT, paymentMethod: 'vbank' },
            });

            const form = submitSpy.mock.instances[0] as HTMLFormElement;
            expect(form.acceptCharset).toBe('euc-kr');
        });

        /**
         * 결제창 과세 필드는 나이스 사양 이름(SupplyAmt·GoodsVat·ServiceAmt·TaxFreeAmt)으로, 네 필드 합 = Amt 로 싣는다.
         * 종전에는 사양에 없는 TaxAmt·VatAmt 에 마일리지 차감 전 주문 합계를 넣어 합이 결제액보다 컸다.
         *
         * @scenario tax=mixed
         * @effects tax_fields_use_spec_names_and_sum_to_amt
         */
        it('면세가 섞인 주문은 결제액 기준으로 나눈 사양 필드를 싣고 옛 TaxAmt·VatAmt 는 싣지 않는다', async () => {
            // 과세 22,000(부가세 2,000) + 면세 5,000 주문에서 마일리지 3,000 을 써 결제액 24,000
            apiGet.mockImplementation((url: string) => {
                if (url.includes('client-config/nicepayments')) {
                    return Promise.resolve({
                        data: {
                            mid: 'SRpaytestm',
                            sdk_url: 'https://example/sdk.js',
                            sign_data_url: SIGN_DATA_URL,
                            callback_url: 'https://shop.example.test/plugins/sirsoft-pay_nicepayments/payment/callback',
                        },
                    });
                }
                if (url.includes('/user/orders/')) {
                    return Promise.resolve({
                        data: { total_tax_amount: 22000, total_vat_amount: 2000, total_tax_free_amount: 5000 },
                    });
                }
                return Promise.resolve({});
            });

            await requestPaymentHandler({
                params: { pgPaymentData: { ...PG_PAYMENT, amount: 24000, tax_free_amount: 5000 }, paymentMethod: 'card' },
            });

            const supply = Number(getSubmittedField('SupplyAmt'));
            const vat = Number(getSubmittedField('GoodsVat'));
            const service = Number(getSubmittedField('ServiceAmt'));
            const taxFree = Number(getSubmittedField('TaxFreeAmt'));
            expect({ supply, vat, service, taxFree }).toEqual({ supply: 17273, vat: 1727, service: 0, taxFree: 5000 });
            expect(supply + vat + service + taxFree).toBe(Number(getSubmittedField('Amt')));
            expect(getSubmittedField('TaxAmt')).toBeNull();
            expect(getSubmittedField('VatAmt')).toBeNull();
        });

        /**
         * 서버(이커머스 1.3.3+)가 면세분과 함께 과세 합계·부가세를 실으면 그 값으로 나누고 주문을 다시 조회하지 않는다.
         *
         * @scenario tax=mixed
         * @effects tax_fields_use_spec_names_and_sum_to_amt
         */
        it('서버가 실은 과세 합계·부가세로 나누고 주문 재조회를 하지 않는다', async () => {
            await requestPaymentHandler({
                params: {
                    pgPaymentData: { ...PG_PAYMENT, amount: 24000, tax_free_amount: 5000, tax_amount: 22000, vat_amount: 2000 },
                    paymentMethod: 'card',
                },
            });

            expect(getSubmittedField('SupplyAmt')).toBe('17273');
            expect(getSubmittedField('GoodsVat')).toBe('1727');
            expect(getSubmittedField('TaxFreeAmt')).toBe('5000');
            expect(apiGet.mock.calls.some(([url]) => String(url).includes('/user/orders/'))).toBe(false);
        });

        /**
         * 전부 과세인 주문은 과세 필드를 보내지 않는다 — 나이스 사양상 복합과세 협의가 없는 MID 에 보내면 결제·취소가 실패할 수 있다.
         *
         * @scenario tax=taxable_only
         * @effects taxable_only_sends_no_tax_fields
         */
        it('면세분이 없으면 과세 필드를 하나도 싣지 않는다', async () => {
            apiGet.mockImplementation((url: string) => {
                if (url.includes('client-config/nicepayments')) {
                    return Promise.resolve({
                        data: {
                            mid: 'SRpaytestm',
                            sdk_url: 'https://example/sdk.js',
                            sign_data_url: SIGN_DATA_URL,
                            callback_url: 'https://shop.example.test/plugins/sirsoft-pay_nicepayments/payment/callback',
                        },
                    });
                }
                if (url.includes('/user/orders/')) {
                    return Promise.resolve({
                        data: { total_tax_amount: 10000, total_vat_amount: 909, total_tax_free_amount: 0 },
                    });
                }
                return Promise.resolve({});
            });

            await requestPaymentHandler({
                params: { pgPaymentData: PG_PAYMENT, paymentMethod: 'card' },
            });

            for (const name of ['SupplyAmt', 'GoodsVat', 'ServiceAmt', 'TaxFreeAmt', 'TaxAmt', 'VatAmt']) {
                expect(getSubmittedField(name)).toBeNull();
            }
        });
    });
});

describe('buildNicepayTaxFields — 나이스 결제창 과세·면세 지정 필드', () => {
    const sum = (f: Record<string, string>) =>
        Number(f.SupplyAmt) + Number(f.GoodsVat) + Number(f.ServiceAmt) + Number(f.TaxFreeAmt);

    // @scenario tax=mixed
    // @effects tax_fields_use_spec_names_and_sum_to_amt
    it('과세분을 주문 부가세 비율로 공급가액·부가세로 나누고 네 필드 합이 결제액과 같다', () => {
        const fields = buildNicepayTaxFields(15000, 4000, { total_tax_amount: 11000, total_vat_amount: 1000 });

        expect(fields).toEqual({ SupplyAmt: '10000', GoodsVat: '1000', ServiceAmt: '0', TaxFreeAmt: '4000' });
        expect(sum(fields)).toBe(15000);
    });

    // @scenario tax=tax_free_only
    // @effects tax_fields_use_spec_names_and_sum_to_amt
    it('면세 상품만 있으면 공급가액·부가세 0, 면세 = 결제액', () => {
        expect(buildNicepayTaxFields(8000, 8000, { total_tax_amount: 0, total_vat_amount: 0 }))
            .toEqual({ SupplyAmt: '0', GoodsVat: '0', ServiceAmt: '0', TaxFreeAmt: '8000' });
    });

    // @scenario tax=discount_exceeds_taxable
    // @effects tax_fields_use_spec_names_and_sum_to_amt
    it('마일리지·쿠폰 차감으로 결제액이 면세 합계보다 작으면 면세를 결제액으로 자른다', () => {
        const fields = buildNicepayTaxFields(3000, 5000, { total_tax_amount: 11000, total_vat_amount: 1000 });

        expect(fields).toEqual({ SupplyAmt: '0', GoodsVat: '0', ServiceAmt: '0', TaxFreeAmt: '3000' });
        expect(sum(fields)).toBe(3000);
    });

    // @scenario tax=mixed
    // @effects tax_fields_use_spec_names_and_sum_to_amt
    it('주문 합계를 읽지 못하면 기본 세율(10%)로 부가세를 나눈다', () => {
        const fields = buildNicepayTaxFields(16000, 5000, null);

        expect(fields).toEqual({ SupplyAmt: '10000', GoodsVat: '1000', ServiceAmt: '0', TaxFreeAmt: '5000' });
        expect(buildNicepayTaxFields(16000, 5000, { total_tax_amount: null })).toEqual(fields);
    });

    // @scenario tax=mixed
    // @effects tax_fields_use_spec_names_and_sum_to_amt
    it('주문 과세 합계가 0 이면 남은 과세분의 부가세도 0 (KCP 와 같은 규칙)', () => {
        expect(buildNicepayTaxFields(16000, 5000, { total_tax_amount: 0, total_vat_amount: 0 }))
            .toEqual({ SupplyAmt: '11000', GoodsVat: '0', ServiceAmt: '0', TaxFreeAmt: '5000' });
    });

    // @scenario tax=taxable_only
    // @effects taxable_only_sends_no_tax_fields
    it('면세분이 없거나 숫자가 아니면 빈 객체', () => {
        expect(buildNicepayTaxFields(10000, 0, { total_tax_amount: 10000, total_vat_amount: 909 })).toEqual({});
        expect(buildNicepayTaxFields(10000, undefined)).toEqual({});
        expect(buildNicepayTaxFields(10000, 'abc')).toEqual({});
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
/**
 * 클레임 추가결제 창을 닫으면 서버가 준 신청서 상세 주소로 돌아간다 (이커머스 EC-455 계약).
 *
 * 서버는 클레임 결제의 `pg_payment_data.claim_cancel_return_url` 에 회원/비회원 신청서 상세
 * (`?claim_payment=cancelled`)를 싣는다. PC 결제창을 닫아도 그 주소로 가지 않으면 신청서 상세의
 * [결제하기]가 「결제 진행 중…」으로 묶인 채 취소 안내도 뜨지 않는다
 * (2026-10-06 S2 실측 EX20261006-1447332830 · CP20261006-2149417325).
 */
describe('클레임 추가결제 창 닫힘 → 신청서 상세 복귀', () => {
    const CLAIM_RETURN = 'https://shop.example.test/mypage/claims/EX20261006-0001?claim_payment=cancelled';
    let originalLocation: Location;
    let hrefSet: string[];

    beforeEach(() => {
        originalLocation = window.location;
        hrefSet = [];
        const fakeLocation = {
            origin: 'https://shop.example.test',
            pathname: '/mypage/claims/EX20261006-0001',
            search: '',
            get href() { return 'https://shop.example.test/mypage/claims/EX20261006-0001'; },
            set href(v: string) { hrefSet.push(v); },
        };
        Object.defineProperty(window, 'location', { value: fakeLocation, configurable: true, writable: true });

        (window as Record<string, unknown>).goPay = vi.fn();
        (window as Record<string, unknown>).fetch = vi.fn().mockResolvedValue({
            ok: true,
            json: async () => ({ ediDate: '20260101000000', signData: 'sig', mid: 'nicepay00m' }),
        });
        (window as Record<string, unknown>).G7Core = {
            api: {
                get: vi.fn((url: string) => url.includes('client-config')
                    ? Promise.resolve({ data: {
                        mid: 'nicepay00m',
                        sdk_url: `https://${KNOWN_SDK_HOSTS[0]}/v3/webstd/js/nicepay-3.0.js`,
                        sign_data_url: 'https://shop.example.test/api/plugins/sirsoft-pay_nicepayments/payment/sign-data',
                        callback_url: 'https://shop.example.test/plugins/sirsoft-pay_nicepayments/payment/callback',
                        close_report_url: 'https://shop.example.test/api/plugins/sirsoft-pay_nicepayments/payment/close-report',
                        useEscrow: false,
                    } })
                    : Promise.resolve({ data: {} })),
                // SignData 는 G7Core.api 로 받는다(원시 fetch 를 쓰지 않는다). 그 밖의 POST(닫힘 보고)는 성공만 돌려준다.
                post: vi.fn((url: string) => url.includes('sign-data')
                    ? Promise.resolve({ ediDate: '20260101000000', signData: 'sig', mid: 'nicepay00m' })
                    : Promise.resolve({ success: true })),
            },
            state: { setLocal: vi.fn(), get: vi.fn(() => ({})) },
            toast: { error: vi.fn() },
        };
    });

    afterEach(() => {
        Object.defineProperty(window, 'location', { value: originalLocation, configurable: true, writable: true });
        delete (window as Record<string, unknown>).goPay;
        delete (window as Record<string, unknown>).fetch;
        delete (window as Record<string, unknown>).G7Core;
        delete (window as Record<string, unknown>).nicepayClose;
        vi.restoreAllMocks();
    });

    // @scenario concern=window_close_return
    // @effects nice_claim_window_close_returns_to_the_claim_detail
    it('클레임 결제창을 닫으면 claim_cancel_return_url 로 이동한다', async () => {
        await requestPaymentHandler({ params: { pgPaymentData: { ...PG_PAYMENT, order_number: 'CP20261006-0001', claim_cancel_return_url: CLAIM_RETURN } } });

        expect((window as Record<string, unknown>).goPay).toHaveBeenCalledTimes(1);
        (window as unknown as { nicepayClose: (c: string, m: string) => void }).nicepayClose('', '');
        await Promise.resolve();

        expect(hrefSet).toEqual([CLAIM_RETURN]);
    });

    // @scenario concern=window_close_return
    // @effects nice_order_window_close_stays_on_the_page
    it('주문 결제창 닫힘은 종전대로 이동하지 않는다 (claim_cancel_return_url 없음)', async () => {
        await requestPaymentHandler({ params: { pgPaymentData: PG_PAYMENT } });

        (window as unknown as { nicepayClose: (c: string, m: string) => void }).nicepayClose('', '');
        await Promise.resolve();

        expect(hrefSet).toEqual([]);
    });

    // 개인결제(PP) — 서버가 `payment_context='personal_payment'`·`return_url`(결제 링크 화면)을 실어 보낸다.
    // 결제창 닫힘·결제창 실패는 그 주소로 돌아가고, 결제창을 열기 전 실패는 토스트 대신 문구를 담아 던진다(결제 링크 화면이 받는다).
    const PP_RETURN = 'https://shop.example.test/pay/pp-link-token?pp_result=cancelled';

    // @scenario case=pp_window_close_return
    // @effects pp_nice_window_close_returns_to_the_link
    it('개인결제 결제창을 닫으면 return_url(결제 링크)로 이동한다', async () => {
        await requestPaymentHandler({ params: { pgPaymentData: { ...PG_PAYMENT, order_number: 'PP20261220000001', payment_context: 'personal_payment', return_url: PP_RETURN } } });

        expect((window as Record<string, unknown>).goPay).toHaveBeenCalledTimes(1);
        (window as unknown as { nicepayClose: (c: string, m: string) => void }).nicepayClose('', '');
        await Promise.resolve();

        expect(hrefSet).toEqual([PP_RETURN]);
    });

    // @scenario case=pp_window_failure_return
    // @effects pp_nice_window_failure_returns_to_the_link
    it('개인결제 결제창이 실패 코드로 닫혀도 토스트 없이 return_url 로 이동한다', async () => {
        await requestPaymentHandler({ params: { pgPaymentData: { ...PG_PAYMENT, order_number: 'PP20261220000001', payment_context: 'personal_payment', return_url: PP_RETURN } } });

        (window as unknown as { nicepayClose: (c: string, m: string) => void }).nicepayClose('9999', '카드사 승인 실패');
        await Promise.resolve();

        expect(hrefSet).toEqual([PP_RETURN]);
        const g7 = (window as unknown as { G7Core: { toast: { error: ReturnType<typeof vi.fn> } } }).G7Core;
        expect(g7.toast.error).not.toHaveBeenCalled();
    });

    // @scenario case=pp_entry_failure_throws
    // @effects pp_nice_entry_failure_is_handed_to_the_link_screen
    it('개인결제 결제창을 열기 전 실패는 토스트 대신 문구를 담아 던진다', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        const g7 = (window as unknown as { G7Core: { api: { get: ReturnType<typeof vi.fn> }; toast: { error: ReturnType<typeof vi.fn> } } }).G7Core;
        g7.api.get.mockRejectedValue(new Error('Network error'));

        await expect(requestPaymentHandler({ params: { pgPaymentData: { ...PG_PAYMENT, order_number: 'PP20261220000001', payment_context: 'personal_payment', return_url: PP_RETURN } } }))
            .rejects.toThrow('결제 중 오류가 발생');

        expect(g7.toast.error).not.toHaveBeenCalled();
        expect(hrefSet).toEqual([]);
    });

    // @scenario case=pp_context_required
    // @effects pp_nice_return_url_needs_personal_context
    it('payment_context 가 개인결제가 아니면 return_url 이 있어도 주문 결제처럼 머문다', async () => {
        await requestPaymentHandler({ params: { pgPaymentData: { ...PG_PAYMENT, return_url: PP_RETURN } } });

        (window as unknown as { nicepayClose: (c: string, m: string) => void }).nicepayClose('', '');
        await Promise.resolve();

        expect(hrefSet).toEqual([]);
    });
});

describe('SDK URL 신뢰 호스트 게이트', () => {
    const TRUSTED_SDK_URL = 'https://web.nicepay.co.kr/v3/webstd/js/nicepay-3.0.js';

    // @scenario concern=sdk_host
    // @effects sdk_host_gated
    it('신뢰 호스트 https URL 은 통과한다', () => {
        expect(() => assertTrustedSdkUrl(TRUSTED_SDK_URL)).not.toThrow();
    });

    // @scenario concern=sdk_host
    // @effects sdk_host_gated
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

    // @scenario concern=sdk_host
    // @effects sdk_host_gated
    it('manifest trusted_script_hosts 와 KNOWN_SDK_HOSTS 가 일치한다', () => {
        const manifest = JSON.parse(
            readFileSync(resolve(__dirname, '../../../../plugin.json'), 'utf-8')
        );

        expect([...(manifest.trusted_script_hosts ?? [])].sort()).toEqual(
            [...KNOWN_SDK_HOSTS].sort()
        );
    });

    // @scenario concern=sdk_host
    // @effects sdk_host_gated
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
