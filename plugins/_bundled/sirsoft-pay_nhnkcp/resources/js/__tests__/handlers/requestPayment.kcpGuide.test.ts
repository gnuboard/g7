// e2e:allow 결제창 필드 규칙 — KCP 결제창은 외부 테스트 서버라 spec 대신 필드·전송 직전 상태를 잰다
/**
 * 결제창 필드가 NHN KCP 표준결제 연동가이드 v1.0.2 를 따른다.
 *
 * - 상품명 `good_name` 은 100 바이트, 금지 문자 `< " ' | \ ; & ,` 와 줄바꿈을 정리한다(p.3·p.20).
 * - 휴대폰 결제는 `shop_user_id` 가 필수다(p.21).
 * - 모바일 결제창을 열기 전에 `self.name = "tar_opener"` 를 선언한다(p.9).
 *
 * 시나리오: plugins/_bundled/sirsoft-pay_nhnkcp/tests/scenarios/kcp-guide-conformance.yaml
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { buildKcpShopUserIdField, kcpGoodName, requestPaymentHandler } from '../../handlers/requestPayment';

const PAY_URL = 'https://testsmpay.kcp.co.kr/pay/mobileGW.kcp';

describe('KCP 표준결제 가이드 — 결제창 필드', () => {
    // @scenario rule=forbidden_chars
    // @effects good_name_strips_forbidden_chars, good_name_is_cut_at_100_bytes
    it('상품명은 금지 문자를 공백으로 바꾸고 UTF-8 100 바이트에서 글자를 깨지 않고 자른다', () => {
        expect(kcpGoodName('A,B&C;D\\E|F\'G"H<I>J\tK')).toBe('A B C D E F G H I JK');
        expect(kcpGoodName('  줄\n바꿈  ')).toBe('줄 바꿈');
        const name = kcpGoodName('가'.repeat(40));
        expect(new TextEncoder().encode(name).length).toBe(99);
        expect(name).toBe('가'.repeat(33));
        expect(kcpGoodName(name)).toBe(name);
    });

    // @scenario rule=shop_user_id
    // @effects shop_user_id_fits_20_bytes
    it('휴대폰 결제에만 shop_user_id 를 싣는다', () => {
        expect(buildKcpShopUserIdField('20261104-0309491566', '000010000000')).toEqual({ shop_user_id: '20261104-0309491566' });
        expect(buildKcpShopUserIdField('9'.repeat(30), '000010000000').shop_user_id).toHaveLength(20);
        expect(buildKcpShopUserIdField('20261104-0309491566', '100000000000')).toEqual({});
    });
});

describe('KCP 표준결제 가이드 — 모바일 결제창', () => {
    let submittedName: string | null;

    beforeEach(() => {
        submittedName = null;
        window.name = '';
        vi.spyOn(navigator, 'userAgent', 'get').mockReturnValue('Mozilla/5.0 (Linux; Android 14) Mobile Safari/537.36');
        vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(function () {
            submittedName = window.name;
        });
        (window as unknown as Record<string, unknown>).G7Core = {
            api: {
                get: vi.fn().mockResolvedValue({ data: {
                    client_id: 'T0000',
                    callback_urls: {
                        callback: `${window.location.origin}/plugins/sirsoft-pay_nhnkcp/payment/callback`,
                        close_report: `${window.location.origin}/api/plugins/sirsoft-pay_nhnkcp/payment/close-report`,
                    },
                } }),
                post: vi.fn().mockResolvedValue({ success: true, data: { pay_url: PAY_URL, fields: { approval_key: 'K' } } }),
                isAnonymousUnauthorized: vi.fn(() => false),
            },
            state: { get: () => ({}), setLocal: vi.fn() },
            modal: { open: vi.fn() },
            toast: { error: vi.fn() },
        };
    });

    afterEach(() => {
        delete (window as unknown as Record<string, unknown>).G7Core;
        vi.restoreAllMocks();
        document.body.innerHTML = '';
        window.name = '';
    });

    // @scenario rule=tar_opener
    // @effects mobile_window_named_tar_opener
    it('결제창으로 폼을 보내기 전에 창 이름을 tar_opener 로 선언한다', async () => {
        // 결제창으로 넘어가면 핸들러는 끝나지 않는다 — 폼 전송 순간까지만 본다
        void requestPaymentHandler({ params: { pgPaymentData: { order_number: 'ORD-1', order_name: '상품', amount: 10000, payment_method: 'card' } } });

        await vi.waitFor(() => expect(submittedName).not.toBeNull());
        expect(submittedName).toBe('tar_opener');
    });
});

describe('KCP 에스크로 파라미터 — PC 결제창', () => {
    afterEach(() => {
        delete (window as unknown as Record<string, unknown>).G7Core;
        delete (window as unknown as Record<string, unknown>).__g7KcpFrame;
        vi.restoreAllMocks();
        document.body.innerHTML = '';
    });

    // @scenario rule=escrow_fields
    // @effects escrow_fields_follow_kcp_escrow_parameters
    it('에스크로 가상계좌는 pay_mod=Y·deli_term·장바구니를 싣는다(종전 pay_mod=O → 8014)', async () => {
        (window as unknown as Record<string, unknown>).G7Core = {
            api: {
                get: vi.fn().mockResolvedValue({ data: {
                    client_id: 'T0000',
                    use_escrow: true,
                    escrow_client_id: 'T0007',
                    sdk_url: 'https://testpay.kcp.co.kr/plugin/payplus_web.jsp',
                    callback_urls: { callback: 'https://shop.example.test/plugins/sirsoft-pay_nhnkcp/payment/callback' },
                } }),
                post: vi.fn().mockResolvedValue({ success: true }),
            },
            state: { setLocal: vi.fn() },
            modal: { open: vi.fn() },
            toast: { error: vi.fn() },
        };
        vi.spyOn(console, 'error').mockImplementation(() => {});

        void requestPaymentHandler({ params: {
            paymentMethod: 'vbank',
            pgPaymentData: { order_number: 'ORD-ESC-1', order_name: '양말, 2켤레', amount: 1000, payment_method: 'vbank' },
        } });

        const bridge = await vi.waitFor(() => {
            const b = (window as unknown as Record<string, { fields: Record<string, string> } | undefined>).__g7KcpFrame;
            if (!b) {
                throw new Error('bridge not ready');
            }
            return b;
        });

        expect(bridge.fields.site_cd).toBe('T0007');
        expect(bridge.fields.escw_used).toBe('Y');
        expect(bridge.fields.pay_mod).toBe('Y');
        expect(bridge.fields.deli_term).toBe('03');
        expect(bridge.fields.bask_cntx).toBe('1');
        expect(bridge.fields.good_info).toBe(['seq=1', 'ordr_numb=ORD-ESC-1', 'good_name=양말  2켤레', 'good_cntx=1', 'good_amtx=1000'].join(String.fromCharCode(31)));
    });
});
