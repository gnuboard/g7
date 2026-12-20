// e2e:allow 정식 출시 시 제거된 번들 플러그인의 복원 — 신규 프론트 동작 없음 (결제창 진입은 PG 샌드박스 의존). 면세 금액 상한은 Vitest 단언 — 마일리지 초과 사용 면세 혼합 결제는 실계약 상점에서만 재현 / 클레임 추가결제의 결제창 열기 전 실패를 신청서로 넘김(문구를 담아 throw) — 외부 PG 결제창이라 spec 으로 재현하지 않고 Chrome MCP 실측(이력 20261114_0354 매트릭스 T2, T4-c, T8-e~g)과 Vitest 로 고정한다.
/**
 * requestPayment 핸들러 테스트
 *
 * 토스페이먼츠 결제창 호출 핸들러의 에러 처리 및 모달 열기 동작을 검증합니다.
 *
 * 효과 요약(마커 아님 — 평문): sdk_method_mapped_from_enabled_methods, virtual_account_payload_built,
 *          escrow_products_attached, escrow_flag_off_true_or_key_absent,
 *          non_krw_domestic_method_blocked,
 *          escrow_products_attached_to_virtual_account_sdk_payload,
 *          escrow_products_absent_when_escrow_off,
 *          escrow_products_absent_for_card,
 *          tax_free_amount_capped_by_payment_amount
 */
import { readFileSync } from 'fs';
import { resolve } from 'path';
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { assertTrustedSdkUrl, KNOWN_SDK_HOSTS, requestPaymentHandler, resolveSelectedMethodId } from '../../handlers/requestPayment';

const CLIENT_CONFIG_DATA = {
    data: {
        client_key: 'test_key',
        sdk_url: 'https://example.com/sdk.js',
        callback_urls: { success: 'https://shop.example.test/success', fail: 'https://shop.example.test/fail' },
    },
};

describe('requestPaymentHandler', () => {
    let mockG7Core: {
        api: { get: ReturnType<typeof vi.fn>; post: ReturnType<typeof vi.fn> };
        state: { setLocal: ReturnType<typeof vi.fn>; get: ReturnType<typeof vi.fn> };
        modal: { open: ReturnType<typeof vi.fn> };
    };

    beforeEach(() => {
        mockG7Core = {
            api: {
                get: vi.fn().mockResolvedValue(CLIENT_CONFIG_DATA),
                post: vi.fn().mockResolvedValue({ success: true }),
            },
            state: { setLocal: vi.fn(), get: vi.fn().mockReturnValue({}) },
            modal: { open: vi.fn() },
        };
        (window as any).G7Core = mockG7Core;
        (window as any).TossPayments = undefined;
    });

    afterEach(() => {
        delete (window as any).G7Core;
        delete (window as any).TossPayments;
    });

    // @scenario payment_method=toss_card
    // @effects payment_entry_guarded
    it('pgPaymentData가 없으면 조기 반환한다', async () => {
        const consoleSpy = vi.spyOn(console, 'error').mockImplementation(() => {});

        await requestPaymentHandler({ params: {} });

        expect(consoleSpy).toHaveBeenCalledWith(
            expect.stringContaining('pgPaymentData is required')
        );
        expect(mockG7Core.state.setLocal).not.toHaveBeenCalled();
        expect(mockG7Core.modal.open).not.toHaveBeenCalled();

        consoleSpy.mockRestore();
    });

    // @scenario payment_method=toss_card
    // @effects sdk_error_shows_error_modal
    it('SDK 에러 시 에러 메시지를 setState하고 모달을 연다', async () => {
        const consoleSpy = vi.spyOn(console, 'error').mockImplementation(() => {});

        // TossPayments SDK Mock — requestPayment에서 에러 발생
        const mockPayment = {
            requestPayment: vi.fn().mockRejectedValue(new Error('Payment failed')),
        };
        (window as any).TossPayments = vi.fn().mockReturnValue({
            payment: vi.fn().mockReturnValue(mockPayment),
        });
        (window as any).TossPayments.ANONYMOUS = 'ANONYMOUS';

        await requestPaymentHandler({
            params: {
                pgPaymentData: {
                    order_number: 'ORD-001',
                    order_name: 'Test Order',
                    amount: 10000,
                },
            },
        });

        // setState로 에러 메시지 설정
        expect(mockG7Core.state.setLocal).toHaveBeenCalledWith({
            paymentErrorMessage: 'Payment failed',
            isSubmittingOrder: false,
        });

        // 모달 열기
        expect(mockG7Core.modal.open).toHaveBeenCalledWith('tosspayments_payment_error_modal');

        consoleSpy.mockRestore();
    });

    /**
     * 클레임 추가결제는 신청서 화면에서 열린다 — 그 화면에는 주문서 전용 오류 모달이 없어, 모달을 열면 안내 없이
     * 「결제 진행 중…」에 멈췄다. 문구를 담아 던져 이커머스 신청서 핸들러가 dispatch 결과로 받게 한다.
     */
    // @scenario payment_method=toss_card
    // @effects claim_payment_entry_failure_is_handed_to_the_claim_screen
    it('클레임 추가결제의 SDK 에러는 모달을 열지 않고 문구를 담아 던진다', async () => {
        const consoleSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
        (window as any).TossPayments = vi.fn().mockReturnValue({
            payment: vi.fn().mockReturnValue({ requestPayment: vi.fn().mockRejectedValue(new Error('Payment failed')) }),
        });
        (window as any).TossPayments.ANONYMOUS = 'ANONYMOUS';

        await expect(requestPaymentHandler({
            params: {
                pgPaymentData: {
                    order_number: 'CP20260915-1145087969',
                    order_name: '교환 추가결제 (EX-1)',
                    amount: 6000,
                    claim_cancel_return_url: '/mypage/claims/EX-1?claim_payment=cancelled&claim_number=EX-1',
                },
            },
        })).rejects.toThrow('Payment failed');

        expect(mockG7Core.modal.open).not.toHaveBeenCalled();
        expect(mockG7Core.state.setLocal).not.toHaveBeenCalledWith(expect.objectContaining({ paymentErrorMessage: expect.anything() }));

        consoleSpy.mockRestore();
    });

    // @scenario payment_method=toss_card
    // @effects claim_payment_entry_failure_is_handed_to_the_claim_screen
    it('클레임 추가결제에서 설정을 받지 못하면 빈 문구로 던진다 (신청서가 대체 문구를 쓴다)', async () => {
        const consoleSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
        mockG7Core.api.get.mockResolvedValueOnce({ data: null });

        const outcome = await requestPaymentHandler({
            params: {
                pgPaymentData: {
                    order_number: 'CP20260915-1145087969',
                    order_name: '교환 추가결제 (EX-1)',
                    amount: 6000,
                    claim_cancel_return_url: '/mypage/claims/EX-1?claim_payment=cancelled&claim_number=EX-1',
                },
            },
        }).then(() => 'resolved', (e: Error) => `rejected:${e.message}`);

        expect(outcome).toBe('rejected:');
        expect(mockG7Core.modal.open).not.toHaveBeenCalled();

        consoleSpy.mockRestore();
    });

    describe('USER_CANCEL 처리', () => {
        const setupUserCancel = () => {
            const cancelError = new Error('User cancelled');
            (cancelError as any).code = 'USER_CANCEL';

            const mockPayment = {
                requestPayment: vi.fn().mockRejectedValue(cancelError),
            };
            (window as any).TossPayments = vi.fn().mockReturnValue({
                payment: vi.fn().mockReturnValue(mockPayment),
            });
            (window as any).TossPayments.ANONYMOUS = 'ANONYMOUS';
        };

        const callWithCancel = () => {
            setupUserCancel();

            return requestPaymentHandler({
                params: {
                    pgPaymentData: {
                        order_number: 'ORD-002',
                        order_name: 'Test Order',
                        amount: 5000,
                    },
                },
            });
        };

        // @scenario payment_method=toss_card
        // @effects user_cancel_reported_and_notice_shown
        it('사용자 취소 시 cancel-payment API를 호출한다', async () => {
            const consoleInfoSpy = vi.spyOn(console, 'info').mockImplementation(() => {});
            const consoleErrorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});

            await callWithCancel();

            expect(mockG7Core.api.post).toHaveBeenCalledWith(
                '/modules/sirsoft-ecommerce/orders/ORD-002/cancel-payment',
                {
                    cancel_code: 'USER_CANCEL',
                    cancel_message: 'User cancelled',
                },
                undefined
            );

            consoleInfoSpy.mockRestore();
            consoleErrorSpy.mockRestore();
        });

        /**
         * 클레임 추가결제의 취소는 주문 취소 경로를 타면 안 된다. (S3-D8)
         *
         * 두 경우의 `order_number` 가 가리키는 것이 다르다 — 주문은 주문번호지만 클레임은
         * **결제번호(CP…)** 다. 종전에는 구분 없이 `orders/{order_number}/cancel-payment`
         * 를 불러 `orders/CP…/cancel-payment` 가 되었고, 서버는 404 를 돌려주는데 catch 가
         * console.warn 으로 삼켜 **화면에는 아무 신호도 남지 않았다**(실측
         * EX20260915-1145077892 · CP20260915-1145087969).
         */
        // @scenario payment_method=toss_card
        // @effects claim_cancel_returns_to_claim_detail
        it('클레임 추가결제 취소는 주문 취소 API 를 부르지 않는다', async () => {
            const consoleInfoSpy = vi.spyOn(console, 'info').mockImplementation(() => {});
            const consoleErrorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});

            setupUserCancel();
            await requestPaymentHandler({
                params: {
                    pgPaymentData: {
                        order_number: 'CP20260915-1145087969',
                        order_name: '교환 추가결제 (EX-1)',
                        amount: 6000,
                        claim_payment_number: 'CP20260915-1145087969',
                        claim_cancel_return_url: '/mypage/claims/EX-1?claim_payment=cancelled&claim_number=EX-1',
                    },
                },
            });

            expect(mockG7Core.api.post).not.toHaveBeenCalled();

            consoleInfoSpy.mockRestore();
            consoleErrorSpy.mockRestore();
        });

        /**
         * 대신 서버가 실어 준 복귀 주소로 돌아간다. (S3-D8)
         *
         * 의도된 중단은 실패가 아니므로 `?claim_payment=cancelled` 이고, 그 주소는
         * `ClaimPaymentRedirect` 가 만든다 — 프런트가 조립하지 않는다. 체크아웃 전용
         * 취소 모달도 띄우지 않는다(신청서 화면에는 그 모달이 없다).
         */
        // @scenario payment_method=toss_card
        // @effects claim_cancel_returns_to_claim_detail
        it('클레임 추가결제 취소는 서버가 준 복귀 주소로 이동한다', async () => {
            const consoleInfoSpy = vi.spyOn(console, 'info').mockImplementation(() => {});
            const consoleErrorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});

            const returnUrl = '/mypage/claims/EX-1?claim_payment=cancelled&claim_number=EX-1';
            const original = window.location;
            delete (window as any).location;
            (window as any).location = { ...original, href: 'https://g7.dev/mypage' };

            setupUserCancel();
            await requestPaymentHandler({
                params: {
                    pgPaymentData: {
                        order_number: 'CP20260915-1145087969',
                        order_name: '교환 추가결제 (EX-1)',
                        amount: 6000,
                        claim_payment_number: 'CP20260915-1145087969',
                        claim_cancel_return_url: returnUrl,
                    },
                },
            });

            expect(window.location.href).toBe(returnUrl);
            expect(mockG7Core.modal.open).not.toHaveBeenCalledWith('tosspayments_payment_cancel_modal');

            (window as any).location = original;
            consoleInfoSpy.mockRestore();
            consoleErrorSpy.mockRestore();
        });

        // @scenario payment_method=toss_card
        // @effects user_cancel_reported_and_notice_shown
        it('비회원 컨텍스트에서는 취소 기록에 X-Guest-Order-Token 헤더를 첨부한다', async () => {
            // 이 엔드포인트는 회원/비회원 공유라 서버가 소유권을 대조한다. 토큰이 빠지면
            // 서버가 404 로 거부하는데 화면은 console.warn 만 남기고 평소대로 취소 안내를
            // 띄우므로, 이력이 유실된 사실이 어디에도 드러나지 않는다.
            const consoleInfoSpy = vi.spyOn(console, 'info').mockImplementation(() => {});
            const consoleErrorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
            mockG7Core.state.get.mockReturnValue({ guestOrderToken: 'guest-token-abc' });

            await callWithCancel();

            expect(mockG7Core.api.post).toHaveBeenCalledWith(
                '/modules/sirsoft-ecommerce/orders/ORD-002/cancel-payment',
                expect.anything(),
                { headers: { 'X-Guest-Order-Token': 'guest-token-abc' } }
            );

            consoleInfoSpy.mockRestore();
            consoleErrorSpy.mockRestore();
        });

        // @scenario payment_method=toss_card
        // @effects user_cancel_reported_and_notice_shown
        it('사용자 취소 시 로딩 상태를 해제한다', async () => {
            const consoleInfoSpy = vi.spyOn(console, 'info').mockImplementation(() => {});
            const consoleErrorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});

            await callWithCancel();

            expect(mockG7Core.state.setLocal).toHaveBeenCalledWith({
                isSubmittingOrder: false,
            });

            consoleInfoSpy.mockRestore();
            consoleErrorSpy.mockRestore();
        });

        // @scenario payment_method=toss_card
        // @effects user_cancel_reported_and_notice_shown
        it('사용자 취소 시 취소 안내 모달을 연다', async () => {
            const consoleInfoSpy = vi.spyOn(console, 'info').mockImplementation(() => {});
            const consoleErrorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});

            await callWithCancel();

            expect(mockG7Core.modal.open).toHaveBeenCalledWith('tosspayments_payment_cancel_modal');
            // 에러 모달은 열리지 않아야 함
            expect(mockG7Core.modal.open).not.toHaveBeenCalledWith('tosspayments_payment_error_modal');

            consoleInfoSpy.mockRestore();
            consoleErrorSpy.mockRestore();
        });

        // @scenario payment_method=toss_card
        // @effects user_cancel_reported_and_notice_shown
        it('cancel-payment API 실패 시에도 모달은 정상 표시한다', async () => {
            const consoleInfoSpy = vi.spyOn(console, 'info').mockImplementation(() => {});
            const consoleErrorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
            const consoleWarnSpy = vi.spyOn(console, 'warn').mockImplementation(() => {});

            // cancel-payment API만 실패
            mockG7Core.api.post.mockRejectedValue(new Error('Network error'));

            await callWithCancel();

            // API 실패해도 모달과 상태 리셋은 정상 동작
            expect(mockG7Core.state.setLocal).toHaveBeenCalledWith({
                isSubmittingOrder: false,
            });
            expect(mockG7Core.modal.open).toHaveBeenCalledWith('tosspayments_payment_cancel_modal');
            expect(consoleWarnSpy).toHaveBeenCalledWith(
                expect.stringContaining('Failed to record cancellation'),
                expect.any(Error)
            );

            consoleInfoSpy.mockRestore();
            consoleErrorSpy.mockRestore();
            consoleWarnSpy.mockRestore();
        });
    });

    // ===== SDK 파라미터 매핑 (주문서형 결제수단 → SDK method) =====
    describe('결제수단 → SDK 파라미터 매핑', () => {
        let capturedPayload: any;

        /**
         * clientConfig 로 SDK 를 스텁하고 requestPayment 인자를 캡처한다.
         */
        const setupSdk = (config: any) => {
            capturedPayload = undefined;
            mockG7Core.api.get.mockResolvedValue({ data: config });

            const mockPayment = {
                requestPayment: vi.fn().mockImplementation((payload: any) => {
                    capturedPayload = payload;
                    return Promise.resolve();
                }),
            };
            (window as any).TossPayments = vi.fn().mockReturnValue({
                payment: vi.fn().mockReturnValue(mockPayment),
            });
            (window as any).TossPayments.ANONYMOUS = 'ANONYMOUS';
        };

        const baseConfig = (overrides: any = {}) => ({
            client_key: 'ck',
            sdk_url: 'https://example.com/sdk.js',
            callback_urls: { success: 'https://shop.example.test/success', fail: 'https://shop.example.test/fail' },
            order_sheet_mode: true,
            enabled_methods: [
                { id: 'toss_card', method: 'CARD', easy_pay_provider: null, core_payment_method: 'card' },
                { id: 'toss_virtual_account', method: 'VIRTUAL_ACCOUNT', easy_pay_provider: null, core_payment_method: 'vbank' },
                { id: 'toss_transfer', method: 'TRANSFER', easy_pay_provider: null, core_payment_method: 'bank' },
                { id: 'toss_kakaopay', method: 'CARD', easy_pay_provider: '카카오페이', core_payment_method: 'card' },
            ],
            vbank: { valid_hours: 24, cash_receipt_type: '' },
            use_escrow: 'off',
            ...overrides,
        });

        const pgData = (overrides: any = {}) => ({
            order_number: 'ORD-100',
            order_name: '주문',
            amount: 10000,
            currency: 'KRW',
            ...overrides,
        });

        // @scenario order_sheet_mode=false
        // @effects sdk_method_mapped_from_enabled_methods
        it('order_sheet_mode off 이면 CARD 통합결제창', async () => {
            setupSdk(baseConfig({ order_sheet_mode: false }));

            await requestPaymentHandler({ params: { pgPaymentData: pgData(), paymentMethod: 'toss_virtual_account' } });

            expect(capturedPayload.method).toBe('CARD');
            expect(capturedPayload.virtualAccount).toBeUndefined();
        });

        // @scenario payment_method=toss_virtual_account
        // @effects virtual_account_payload_built
        it('가상계좌 선택 시 VIRTUAL_ACCOUNT + virtualAccount 페이로드', async () => {
            setupSdk(baseConfig({ vbank: { valid_hours: 48, cash_receipt_type: '소득공제' } }));

            await requestPaymentHandler({ params: { pgPaymentData: pgData(), paymentMethod: 'toss_virtual_account' } });

            expect(capturedPayload.method).toBe('VIRTUAL_ACCOUNT');
            expect(capturedPayload.virtualAccount.validHours).toBe(48);
            expect(capturedPayload.virtualAccount.cashReceipt).toEqual({ type: '소득공제' });
        });

        // @scenario payment_method=toss_kakaopay
        // @effects sdk_method_mapped_from_enabled_methods
        it('간편결제 선택 시 CARD + card.easyPay 자체창 직행 (flowMode DIRECT)', async () => {
            setupSdk(baseConfig());

            await requestPaymentHandler({ params: { pgPaymentData: pgData(), paymentMethod: 'toss_kakaopay' } });

            // 토스 v2 결제창 계약: 간편결제 자체창은 card 객체 안의 easyPay + flowMode DIRECT.
            // top-level easyPay 키는 SDK 가 읽지 않아 통합결제창이 열린다 (회귀 pin).
            expect(capturedPayload.method).toBe('CARD');
            expect(capturedPayload.card.flowMode).toBe('DIRECT');
            expect(capturedPayload.card.easyPay).toBe('카카오페이');
            expect(capturedPayload.easyPay).toBeUndefined();
        });

        // @scenario payment_method=toss_card
        // @effects sdk_method_mapped_from_enabled_methods
        it('일반 카드 선택 시 flowMode DEFAULT + easyPay 부재 (통합결제창)', async () => {
            setupSdk(baseConfig());

            await requestPaymentHandler({ params: { pgPaymentData: pgData(), paymentMethod: 'toss_card' } });

            expect(capturedPayload.method).toBe('CARD');
            expect(capturedPayload.card.flowMode).toBe('DEFAULT');
            expect('easyPay' in capturedPayload.card).toBe(false);
            expect(capturedPayload.easyPay).toBeUndefined();
        });

        // @scenario core_payment_method_sent=translated
        // @effects sdk_method_mapped_from_enabled_methods
        it('코어 결제수단 id(vbank)로도 VIRTUAL_ACCOUNT 로 해석한다 (S1-D1)', async () => {
            // 코어 카탈로그의 가상계좌(id='vbank')를 고른 주문은 _local.paymentMethod 에
            // toss_* 가 아니라 코어 id 가 담긴다. enabled_methods 의 core_payment_method 로도
            // 찾지 않으면 CARD 로 강하해 가상계좌 주문에 카드 결제창이 열린다.
            setupSdk(baseConfig());

            await requestPaymentHandler({ params: { pgPaymentData: pgData(), paymentMethod: 'vbank' } });

            expect(capturedPayload.method).toBe('VIRTUAL_ACCOUNT');
            expect(capturedPayload.virtualAccount).toBeDefined();
        });

        // @scenario core_payment_method_sent=translated
        // @effects sdk_method_mapped_from_enabled_methods
        it('코어 결제수단 id(card)로도 CARD 로 해석한다 (S1-D1)', async () => {
            setupSdk(baseConfig());

            await requestPaymentHandler({ params: { pgPaymentData: pgData(), paymentMethod: 'card' } });

            expect(capturedPayload.method).toBe('CARD');
            expect(capturedPayload.card.flowMode).toBe('DEFAULT');
        });

        // @scenario payment_method=toss_kakaopay
        // @effects sdk_method_mapped_from_enabled_methods
        it('toss_* id 가 코어 id 보다 우선한다 (간편결제 자체창 보존 · S1-D1)', async () => {
            // toss_kakaopay 의 core 는 card 다. 코어 매칭을 먼저 하면 easyPay 가 사라진다.
            setupSdk(baseConfig());

            await requestPaymentHandler({ params: { pgPaymentData: pgData(), paymentMethod: 'toss_kakaopay' } });

            expect(capturedPayload.card.easyPay).toBe('카카오페이');
            expect(capturedPayload.card.flowMode).toBe('DIRECT');
        });

        /**
         * 주문서 결제 액션은 `pgPaymentData` 만 넘기고, 서버는 코어 값 `card` 를 저장한다.
         * 화면에서 고른 toss_* 간편결제를 보지 않으면 `card` 의 첫 항목 toss_card 로 풀려 카드 통합결제창이 열린다.
         */
        // @scenario payment_method=toss_kakaopay
        // @effects checkout_selected_easy_pay_opens_direct_window
        it('액션 인자가 없어도 주문서에서 고른 toss_* 간편결제로 자체창을 연다 (서버 값 card)', async () => {
            setupSdk(baseConfig());
            (mockG7Core.state as any).getLocal = vi.fn().mockReturnValue({ paymentMethod: 'toss_kakaopay' });

            await requestPaymentHandler({ params: { pgPaymentData: pgData({ payment_method: 'card' }) } });

            expect(capturedPayload.method).toBe('CARD');
            expect(capturedPayload.card.flowMode).toBe('DIRECT');
            expect(capturedPayload.card.easyPay).toBe('카카오페이');
        });

        // @scenario payment_method=toss_kakaopay
        // @effects checkout_selected_easy_pay_opens_direct_window
        it('화면 상태가 toss_kakaopay 여도 서버가 vbank 면 가상계좌 결제창을 연다 (서버 우선)', async () => {
            setupSdk(baseConfig());
            (mockG7Core.state as any).getLocal = vi.fn().mockReturnValue({ paymentMethod: 'toss_kakaopay' });

            await requestPaymentHandler({ params: { pgPaymentData: pgData({ payment_method: 'vbank' }) } });

            expect(capturedPayload.method).toBe('VIRTUAL_ACCOUNT');
            expect(capturedPayload.card).toBeUndefined();
        });

        // @scenario payment_method=toss_kakaopay
        // @effects checkout_selected_easy_pay_opens_direct_window
        it('클레임 추가결제는 화면 상태(_local.paymentMethod)를 보지 않는다', async () => {
            setupSdk(baseConfig());
            (mockG7Core.state as any).getLocal = vi.fn().mockReturnValue({ paymentMethod: 'toss_kakaopay' });

            await requestPaymentHandler({
                params: {
                    pgPaymentData: pgData({
                        payment_method: 'card',
                        claim_cancel_return_url: '/mypage/claims/EX-1?claim_payment=cancelled',
                    }),
                },
            });

            expect(capturedPayload.method).toBe('CARD');
            expect(capturedPayload.card.flowMode).toBe('DEFAULT');
            expect('easyPay' in capturedPayload.card).toBe(false);
        });

        describe('추가 간편결제 3종 · 애플페이 결제 시점 iOS 확인', () => {
            const IPHONE_UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';
            const DESKTOP_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36';

            const configWithNewMethods = () => baseConfig({
                enabled_methods: [
                    { id: 'toss_card', method: 'CARD', easy_pay_provider: null, core_payment_method: 'card' },
                    { id: 'toss_applepay', method: 'CARD', easy_pay_provider: '애플페이', core_payment_method: 'card' },
                    { id: 'toss_lpay', method: 'CARD', easy_pay_provider: '엘페이', core_payment_method: 'card' },
                    { id: 'toss_ssgpay', method: 'CARD', easy_pay_provider: 'SSG페이', core_payment_method: 'card' },
                ],
            });

            const useUserAgent = (ua: string, touchPoints = 0) => {
                vi.spyOn(window.navigator, 'userAgent', 'get').mockReturnValue(ua);
                vi.spyOn(window.navigator, 'platform', 'get').mockReturnValue('');
                // jsdom 에는 maxTouchPoints 가 없다 — 테스트마다 정의하고 끝나면 지운다.
                Object.defineProperty(window.navigator, 'maxTouchPoints', { value: touchPoints, configurable: true });
            };

            afterEach(() => {
                vi.restoreAllMocks();
                delete (window.navigator as any).maxTouchPoints;
            });

            // @scenario payment_method=toss_lpay, device=non_ios
            // @effects sdk_method_mapped_from_enabled_methods
            it.each([
                ['toss_applepay', '애플페이', IPHONE_UA],
                ['toss_lpay', '엘페이', DESKTOP_UA],
                ['toss_ssgpay', 'SSG페이', DESKTOP_UA],
            ])('%s 는 토스 간편결제 코드 %s 로 자체창(DIRECT)을 연다', async (id, easyPay, ua) => {
                useUserAgent(ua);
                setupSdk(configWithNewMethods());

                await requestPaymentHandler({ params: { pgPaymentData: pgData({ payment_method: 'card' }), paymentMethod: id } });

                expect(capturedPayload.method).toBe('CARD');
                expect(capturedPayload.card.flowMode).toBe('DIRECT');
                expect(capturedPayload.card.easyPay).toBe(easyPay);
            });

            // @scenario payment_method=toss_applepay, device=non_ios
            // @effects apple_pay_blocked_off_ios_before_sdk
            it('iOS 가 아니면 애플페이 결제를 결제 설정 조회·SDK 호출 없이 오류 모달로 멈춘다', async () => {
                useUserAgent(DESKTOP_UA);
                setupSdk(configWithNewMethods());
                (mockG7Core as any).t = vi.fn((key: string) => key === 'sirsoft-tosspayments.payment.error.applepay_ios_only'
                    ? '애플페이는 iOS 기기(아이폰·아이패드)에서만 결제할 수 있습니다.'
                    : key);
                (mockG7Core.state as any).getLocal = vi.fn().mockReturnValue({ paymentMethod: 'toss_applepay' });

                await requestPaymentHandler({ params: { pgPaymentData: pgData({ payment_method: 'card' }) } });

                expect(mockG7Core.api.get).not.toHaveBeenCalled();
                expect((window as any).TossPayments).not.toHaveBeenCalled();
                expect(capturedPayload).toBeUndefined();
                expect(mockG7Core.state.setLocal).toHaveBeenCalledWith({
                    paymentErrorMessage: '애플페이는 iOS 기기(아이폰·아이패드)에서만 결제할 수 있습니다.',
                    isSubmittingOrder: false,
                });
                expect(mockG7Core.modal.open).toHaveBeenCalledWith('tosspayments_payment_error_modal');
            });

            // @scenario payment_method=toss_applepay, device=ios
            // @effects apple_pay_blocked_off_ios_before_sdk
            it('iPadOS 데스크톱 모드(Mac UA + 터치 2 이상)는 iOS 로 보고 애플페이 자체창을 연다', async () => {
                useUserAgent('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15', 5);
                setupSdk(configWithNewMethods());

                await requestPaymentHandler({ params: { pgPaymentData: pgData({ payment_method: 'card' }), paymentMethod: 'toss_applepay' } });

                expect(capturedPayload.card.easyPay).toBe('애플페이');
            });

            // @scenario payment_method=toss_applepay, device=non_ios
            // @effects apple_pay_blocked_off_ios_before_sdk, claim_payment_entry_failure_is_handed_to_the_claim_screen
            it('클레임 추가결제에서 iOS 가 아니면 애플페이 안내 문구를 담아 던진다', async () => {
                useUserAgent(DESKTOP_UA);
                setupSdk(configWithNewMethods());

                await expect(requestPaymentHandler({
                    params: {
                        pgPaymentData: pgData({ payment_method: 'card', claim_cancel_return_url: '/mypage/claims/EX-1' }),
                        paymentMethod: 'toss_applepay',
                    },
                })).rejects.toThrow('애플페이는 iOS 기기(아이폰·아이패드)에서만 결제할 수 있습니다.');

                expect(mockG7Core.api.get).not.toHaveBeenCalled();
                expect(mockG7Core.modal.open).not.toHaveBeenCalled();
            });

            // @scenario payment_method=toss_applepay, device=non_ios
            // @effects apple_pay_blocked_off_ios_before_sdk
            it('서버 값이 card 가 아니면(가상계좌) 애플페이 확인 없이 서버 수단으로 연다', async () => {
                useUserAgent(DESKTOP_UA);
                setupSdk(baseConfig({
                    enabled_methods: [
                        { id: 'toss_virtual_account', method: 'VIRTUAL_ACCOUNT', easy_pay_provider: null, core_payment_method: 'vbank' },
                        { id: 'toss_applepay', method: 'CARD', easy_pay_provider: '애플페이', core_payment_method: 'card' },
                    ],
                }));

                await requestPaymentHandler({ params: { pgPaymentData: pgData({ payment_method: 'vbank' }), paymentMethod: 'toss_applepay' } });

                expect(capturedPayload.method).toBe('VIRTUAL_ACCOUNT');
            });
        });

        // @scenario payment_method=toss_card
        // @effects tax_free_amount_sent_with_payment
        it('면세 금액이 있으면 승인 요청에 taxFreeAmount 를 싣는다 (S1-D12)', async () => {
            // 복합 과세 상점은 결제·결제취소에 면세 금액을 **함께** 보내야 한다(토스 「세금 처리」).
            // 승인에서 빼면 PG 가 전액 과세로 등록해 두고, 면세분이 실린 취소를
            // 「취소 할 수 없는 금액 입니다」 로 거절한다 — 면세 상품이 섞인 주문의 부분환불이 막힌다.
            setupSdk(baseConfig());

            await requestPaymentHandler({
                params: {
                    pgPaymentData: pgData({ amount: 50000, tax_free_amount: 40000 }),
                    paymentMethod: 'toss_card',
                },
            });

            expect(capturedPayload.taxFreeAmount).toBe(40000);
        });

        // @scenario payment_method=toss_card
        // @effects tax_free_amount_sent_with_payment
        it('면세 금액이 0/없으면 taxFreeAmount 키를 싣지 않는다 (S1-D12)', async () => {
            // 과세 전용 상점에서 0 을 보내면 불필요한 계약 분기를 탄다.
            setupSdk(baseConfig());

            await requestPaymentHandler({
                params: { pgPaymentData: pgData({ tax_free_amount: 0 }), paymentMethod: 'toss_card' },
            });
            expect('taxFreeAmount' in capturedPayload).toBe(false);

            await requestPaymentHandler({
                params: { pgPaymentData: pgData(), paymentMethod: 'toss_card' },
            });
            expect('taxFreeAmount' in capturedPayload).toBe(false);
        });

        /**
         * 면세 금액은 결제 금액 안에 있어야 한다(totalAmount = taxFreeAmount + suppliedAmount + vat).
         * 이커머스 1.3.2 이하는 마일리지 차감 전 면세 합계를 실어, 마일리지를 과세분보다 많이 쓰면 결제 금액을 넘었다.
         */
        // @scenario payment_method=toss_card
        // @effects tax_free_amount_capped_by_payment_amount
        it('면세 금액이 결제 금액보다 크면 결제 금액으로 자른다', async () => {
            setupSdk(baseConfig());

            await requestPaymentHandler({
                params: { pgPaymentData: pgData({ amount: 10000, tax_free_amount: 25000 }), paymentMethod: 'toss_card' },
            });

            expect(capturedPayload.taxFreeAmount).toBe(10000);
        });

        // @scenario payment_method=toss_virtual_account
        // @effects tax_free_amount_sent_with_payment
        it('가상계좌도 면세 금액을 싣는다 (S1-D12)', async () => {
            setupSdk(baseConfig());

            await requestPaymentHandler({
                params: {
                    pgPaymentData: pgData({ amount: 20000, tax_free_amount: 15000 }),
                    paymentMethod: 'toss_virtual_account',
                },
            });

            expect(capturedPayload.method).toBe('VIRTUAL_ACCOUNT');
            expect(capturedPayload.taxFreeAmount).toBe(15000);
        });

        // @scenario use_escrow=on
        // @effects escrow_flag_off_true_or_key_absent
        it('에스크로 on 이면 가상계좌 useEscrow=true', async () => {
            setupSdk(baseConfig({ use_escrow: 'on' }));

            await requestPaymentHandler({ params: { pgPaymentData: pgData(), paymentMethod: 'toss_virtual_account' } });

            expect(capturedPayload.virtualAccount.useEscrow).toBe(true);
        });

        // @scenario use_escrow=buyer_choice
        // @effects escrow_flag_off_true_or_key_absent
        it('에스크로 buyer_choice 이면 useEscrow 키 부재', async () => {
            setupSdk(baseConfig({ use_escrow: 'buyer_choice' }));

            await requestPaymentHandler({ params: { pgPaymentData: pgData(), paymentMethod: 'toss_virtual_account' } });

            expect('useEscrow' in capturedPayload.virtualAccount).toBe(false);
        });

        // @scenario use_escrow=on
        // @effects escrow_products_attached_to_virtual_account_sdk_payload
        it('가상계좌 + 에스크로 on 시 escrowProducts 부착 (E2)', async () => {
            setupSdk(baseConfig({ use_escrow: 'on' }));

            await requestPaymentHandler({
                params: {
                    pgPaymentData: pgData({
                        escrow_products: [{ id: '1', name: '상품', code: '1', unitPrice: 10000, quantity: 1 }],
                    }),
                    paymentMethod: 'toss_virtual_account',
                },
            });

            expect(capturedPayload.method).toBe('VIRTUAL_ACCOUNT');
            expect(capturedPayload.virtualAccount.useEscrow).toBe(true);
            expect(capturedPayload.escrowProducts).toHaveLength(1);
            expect(capturedPayload.escrowProducts[0].unitPrice).toBe(10000);
        });

        // @scenario use_escrow=buyer_choice
        // @effects escrow_products_attached_to_virtual_account_sdk_payload
        it('가상계좌 + 에스크로 buyer_choice 시에도 escrowProducts 부착 (E3 — 구매자가 선택할 수 있어야 하므로)', async () => {
            setupSdk(baseConfig({ use_escrow: 'buyer_choice' }));

            await requestPaymentHandler({
                params: {
                    pgPaymentData: pgData({
                        escrow_products: [{ id: '1', name: '상품', code: '1', unitPrice: 10000, quantity: 1 }],
                    }),
                    paymentMethod: 'toss_virtual_account',
                },
            });

            expect('useEscrow' in capturedPayload.virtualAccount).toBe(false);
            expect(capturedPayload.escrowProducts).toHaveLength(1);
        });

        // @scenario use_escrow=off
        // @effects escrow_products_absent_when_escrow_off
        it('가상계좌 + 에스크로 off 이면 escrowProducts 미부착', async () => {
            setupSdk(baseConfig({ use_escrow: 'off' }));

            await requestPaymentHandler({
                params: {
                    pgPaymentData: pgData({
                        escrow_products: [{ id: '1', name: '상품', code: '1', unitPrice: 10000, quantity: 1 }],
                    }),
                    paymentMethod: 'toss_virtual_account',
                },
            });

            expect(capturedPayload.virtualAccount.useEscrow).toBe(false);
            expect(capturedPayload.escrowProducts).toBeUndefined();
        });

        // @scenario payment_method=toss_card
        // @effects escrow_products_absent_for_card
        it('카드 결제는 에스크로 on 이어도 escrowProducts 미부착 (E1)', async () => {
            setupSdk(baseConfig({ use_escrow: 'on' }));

            await requestPaymentHandler({
                params: {
                    pgPaymentData: pgData({
                        escrow_products: [{ id: '1', name: '상품', code: '1', unitPrice: 10000, quantity: 1 }],
                    }),
                    paymentMethod: 'toss_card',
                },
            });

            expect(capturedPayload.method).toBe('CARD');
            expect(capturedPayload.escrowProducts).toBeUndefined();
        });

        // @scenario payment_method=toss_transfer
        // @effects escrow_products_attached
        it('계좌이체 + 에스크로 시 escrowProducts 부착', async () => {
            setupSdk(baseConfig({ use_escrow: 'on' }));

            await requestPaymentHandler({
                params: {
                    pgPaymentData: pgData({
                        escrow_products: [{ id: '1', name: '상품', code: '1', unitPrice: 10000, quantity: 1 }],
                    }),
                    paymentMethod: 'toss_transfer',
                },
            });

            expect(capturedPayload.method).toBe('TRANSFER');
            expect(capturedPayload.transfer.useEscrow).toBe(true);
            expect(capturedPayload.escrowProducts).toHaveLength(1);
        });

        // @scenario payment_method=toss_card
        // @effects escrow_flag_off_true_or_key_absent
        it('카드 결제는 useEscrow 미전달 (E1)', async () => {
            setupSdk(baseConfig({ use_escrow: 'on' }));

            await requestPaymentHandler({ params: { pgPaymentData: pgData(), paymentMethod: 'toss_card' } });

            expect(capturedPayload.method).toBe('CARD');
            expect(capturedPayload.card).toBeDefined();
            expect(capturedPayload.card.useEscrow).toBeUndefined();
        });

        // @scenario currency=non_krw
        // @effects non_krw_domestic_method_blocked
        it('비KRW + 가상계좌 선택 시 차단 (카드만 허용)', async () => {
            mockG7Core.t = vi.fn().mockReturnValue('KRW only');
            setupSdk(baseConfig());

            await requestPaymentHandler({
                params: { pgPaymentData: pgData({ currency: 'USD' }), paymentMethod: 'toss_virtual_account' },
            });

            // 결제창 호출 안 함 (차단)
            expect(capturedPayload).toBeUndefined();
            expect(mockG7Core.modal.open).toHaveBeenCalledWith('tosspayments_payment_error_modal');
        });

        // @scenario currency=non_krw
        // @effects non_krw_domestic_method_blocked
        it('비KRW + 카드 선택은 허용', async () => {
            setupSdk(baseConfig());

            await requestPaymentHandler({
                params: { pgPaymentData: pgData({ currency: 'USD' }), paymentMethod: 'toss_card' },
            });

            expect(capturedPayload.method).toBe('CARD');
            expect(capturedPayload.amount.currency).toBe('USD');
        });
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
 * 결제수단 id 결정 순서 — 액션 인자 → (클레임이 아니면) 주문서 화면의 toss_* 선택 → 서버가 저장한 payment_method.
 *
 * 서버는 toss_* 를 코어 값(card·vbank)으로 바꿔 저장하므로 간편결제 종류는 화면 선택에만 남는다.
 * 클레임 추가결제 화면의 상태는 주문서 선택이 아니므로 보지 않는다. 화면 값과 서버 값이 어긋나면 결제창 결정에서 서버가 이긴다.
 */
describe('개인결제(payment_context=personal_payment) 복귀', () => {
    const RETURN_URL = '/pay/tok_abc?pp_result=cancelled';
    const CLOSE_REPORT_URL = '/api/plugins/sirsoft-tosspayments/payment/close-report';
    let mockG7Core: any;
    let original: Location;

    const ppData = () => ({
        order_number: 'PP20261220000001',
        order_name: '개인결제',
        amount: 5000,
        payment_method: 'card',
        payment_context: 'personal_payment',
        return_url: RETURN_URL,
        close_report_url: CLOSE_REPORT_URL,
    });

    const sdkRejects = (error: Error) => {
        (window as any).TossPayments = vi.fn().mockReturnValue({
            payment: vi.fn().mockReturnValue({ requestPayment: vi.fn().mockRejectedValue(error) }),
        });
        (window as any).TossPayments.ANONYMOUS = 'ANONYMOUS';
    };

    beforeEach(() => {
        vi.spyOn(console, 'info').mockImplementation(() => {});
        vi.spyOn(console, 'error').mockImplementation(() => {});
        mockG7Core = {
            api: { get: vi.fn().mockResolvedValue(CLIENT_CONFIG_DATA), post: vi.fn().mockResolvedValue({ success: true }) },
            state: { setLocal: vi.fn(), get: vi.fn().mockReturnValue({}), getLocal: vi.fn().mockReturnValue({}) },
            modal: { open: vi.fn() },
        };
        (window as any).G7Core = mockG7Core;
        original = window.location;
        delete (window as any).location;
        (window as any).location = { ...original, href: 'https://g7.dev/pay/tok_abc' };
    });

    afterEach(() => {
        (window as any).location = original;
        delete (window as any).G7Core;
        delete (window as any).TossPayments;
        vi.restoreAllMocks();
    });

    // @scenario payment_method=toss_card
    // @effects pp_cancel_returns_to_return_url
    it('결제창을 닫으면 닫힘을 보고하고 서버가 준 return_url 로 돌아간다 (주문 취소 API·취소 모달 없음)', async () => {
        const cancel = new Error('User cancelled');
        (cancel as any).code = 'USER_CANCEL';
        sdkRejects(cancel);

        await requestPaymentHandler({ params: { pgPaymentData: ppData() } });

        expect(mockG7Core.api.post).toHaveBeenCalledTimes(1);
        expect(mockG7Core.api.post).toHaveBeenCalledWith(CLOSE_REPORT_URL, { code: 'USER_CANCEL' });
        expect(window.location.href).toBe(RETURN_URL);
        expect(mockG7Core.modal.open).not.toHaveBeenCalled();
    });

    // @scenario payment_method=toss_card
    // @effects pp_cancel_returns_to_return_url
    it('닫힘 보고가 실패해도 return_url 로 돌아간다', async () => {
        const cancel = new Error('User cancelled');
        (cancel as any).code = 'USER_CANCEL';
        sdkRejects(cancel);
        mockG7Core.api.post.mockRejectedValue(new Error('network'));
        vi.spyOn(console, 'warn').mockImplementation(() => {});

        await requestPaymentHandler({ params: { pgPaymentData: ppData() } });

        expect(window.location.href).toBe(RETURN_URL);
    });

    // @scenario payment_method=toss_card
    // @effects pp_failure_hands_message_to_pay_handler
    it('결제창 오류는 주문서 오류 모달을 열지 않고 문구를 담아 던진다 (결제 링크 화면 핸들러가 보여 준다)', async () => {
        sdkRejects(new Error('카드사 점검 중'));

        await expect(requestPaymentHandler({ params: { pgPaymentData: ppData() } })).rejects.toThrow('카드사 점검 중');

        expect(mockG7Core.modal.open).not.toHaveBeenCalled();
        expect(mockG7Core.api.post).not.toHaveBeenCalled();
        expect(window.location.href).toBe('https://g7.dev/pay/tok_abc');
    });

    // @scenario payment_method=toss_card
    // @effects pp_return_url_ignored_outside_personal_payment
    it('payment_context 가 개인결제가 아니면 return_url 을 쓰지 않는다 (주문 취소 경로 유지)', async () => {
        const cancel = new Error('User cancelled');
        (cancel as any).code = 'USER_CANCEL';
        sdkRejects(cancel);
        const data = { ...ppData(), order_number: 'ORD-PP-1', payment_context: 'order' };

        await requestPaymentHandler({ params: { pgPaymentData: data } });

        expect(window.location.href).toBe('https://g7.dev/pay/tok_abc');
        expect(mockG7Core.api.post).toHaveBeenCalledWith('/modules/sirsoft-ecommerce/orders/ORD-PP-1/cancel-payment', expect.anything(), undefined);
        expect(mockG7Core.modal.open).toHaveBeenCalledWith('tosspayments_payment_cancel_modal');
    });
});

describe('resolveSelectedMethodId', () => {
    // @scenario payment_method=toss_kakaopay
    // @effects checkout_selected_easy_pay_opens_direct_window
    it('액션 인자가 없으면 주문서 화면의 toss_* 선택을 서버 값보다 먼저 쓴다', () => {
        expect(resolveSelectedMethodId(undefined, 'card', 'toss_kakaopay')).toBe('toss_kakaopay');
    });

    // @scenario payment_method=toss_kakaopay
    // @effects checkout_selected_easy_pay_opens_direct_window
    it('클레임 추가결제이거나 화면 값이 toss_* 가 아니면 서버 값을 쓴다', () => {
        expect(resolveSelectedMethodId(undefined, 'card', 'toss_kakaopay', true)).toBe('card');
        expect(resolveSelectedMethodId(undefined, 'card', 'dbank')).toBe('card');
    });

    // @scenario payment_method=toss_card
    // @effects payment_method_from_action_argument_only
    it('액션 인자가 있으면 그 값을 쓴다', () => {
        expect(resolveSelectedMethodId('toss_kakaopay', 'vbank')).toBe('toss_kakaopay');
    });

    // @scenario payment_method=toss_card
    // @effects payment_method_from_action_argument_only
    it('액션 인자가 없으면 서버가 저장한 결제수단을 쓴다', () => {
        expect(resolveSelectedMethodId(undefined, 'vbank')).toBe('vbank');
    });

    // @scenario payment_method=toss_card
    // @effects payment_method_from_action_argument_only
    it('인자·화면 toss_* 선택·서버 값이 모두 없으면 정하지 않는다', () => {
        expect(resolveSelectedMethodId(undefined, null)).toBeUndefined();
        expect(resolveSelectedMethodId(undefined, null, '')).toBeUndefined();
    });
});

describe('SDK URL 신뢰 호스트 게이트', () => {
    const TRUSTED_SDK_URL = 'https://js.tosspayments.com/v2/standard';

    // @scenario payment_method=toss_card
    // @effects sdk_host_allowlisted
    it('신뢰 호스트 https URL 은 통과한다', () => {
        expect(() => assertTrustedSdkUrl(TRUSTED_SDK_URL)).not.toThrow();
    });

    // @scenario payment_method=toss_card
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

    // @scenario payment_method=toss_card
    // @effects sdk_host_allowlisted
    it('manifest trusted_script_hosts 와 KNOWN_SDK_HOSTS 가 일치한다', () => {
        const manifest = JSON.parse(
            readFileSync(resolve(__dirname, '../../../../plugin.json'), 'utf-8')
        );

        expect([...(manifest.trusted_script_hosts ?? [])].sort()).toEqual(
            [...KNOWN_SDK_HOSTS].sort()
        );
    });

    // @scenario payment_method=toss_card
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
