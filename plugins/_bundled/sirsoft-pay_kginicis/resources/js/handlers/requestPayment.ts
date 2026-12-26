// e2e:allow 결제창 과세 구분 — PG 결제창은 외부 테스트 서버라 spec 으로 재현하지 않는다. Vitest 가 PC tax·taxfree / 모바일 P_TAX·P_TAXFREE 금액을 잠그고, 「부가세 업체정함」 계약 MID 가 없어 KG 매출 구분은 실측 불가. / 클레임 추가결제의 결제창 열기 전 실패를 신청서로 넘김(문구를 담아 throw) — 외부 PG 결제창이라 spec 으로 재현하지 않고 Chrome MCP 실측(이력 20261114_0354 매트릭스 T2, T4-c, T8-e~g)과 Vitest 로 고정한다. / 결제창 열기 전 오류의 화면 문구를 번역된 일반 문구로(내부 영어 문구는 콘솔) — Chrome MCP 실측(신청서 ko/ja, 주문서 오류 창)과 Vitest 로 고정한다. / 개인결제(PP) 결제창 복귀 정규화(normalizePersonalPaymentData) — 외부 PG 결제창이라 spec 대신 헤드리스 실측과 Vitest 로 고정한다.
/* eslint-disable @typescript-eslint/no-explicit-any */

import { toApiClientPath } from '../apiPath';
import { sitePath } from '../apiUrl';
import {
    KOREAN_PAYMENT_FORM_ID_PREFIX,
    consumeStandardPaySdkReloadFlag,
    markMobilePaymentReturnPending,
    removeKoreanPaymentForms,
    resetStandardPaySdk,
} from '../paymentDomCleanup';
import {
    markStandardPaymentCloseReportContext,
} from '../paymentCloseMessageListener';
import { beginProEasyPayPopupAttempt, type ProEasyPayPopupAttempt } from '../proEasyPayPopup';

interface PgPaymentData {
    order_number: string;
    order_name: string;
    amount: number;
    currency?: string;
    /**
     * 서버가 저장한 결제수단 ID — 확장 수단이면 확장 ID 그대로(예: 'kginicis_lpay').
     * 이 값이 gopaymethod / CBT paymethod 매핑의 입력이 된다. 확장 결제수단이 1급 시민이
     * 되면서 서버가 원본 수단을 알고 내려주므로, 프론트 인터셉터가 따로 전달할 필요가 없다.
     */
    payment_method?: string;
    customer_name?: string;
    customer_email?: string;
    customer_phone?: string;
    /**
     * 클레임 추가결제일 때만 서버가 싣는 「결제창을 닫으면 돌아갈 신청서 상세」 주소
     * (`ClaimPaymentRedirect::cancelled`). 있으면 `order_number` 는 결제번호(CP…)다.
     */
    claim_cancel_return_url?: string;
    // 개인결제(PP…)에만 실린다 — 결제창을 닫거나 실패했을 때 돌아갈 결제 링크 주소(서버가 만든다).
    payment_context?: string;
    return_url?: string;
    close_report_url?: string;
    /**
     * 가상계좌 주문의 입금 기한(쇼핑몰 자동취소 기한 — ISO 8601, 한국 시각). 결제창에 계좌 만료 시각으로 넘긴다.
     * 없으면 KG 기본 기한으로 계좌가 열린다.
     */
    vbank_due_at?: string;
    /**
     * 결제 금액 중 면세분(최소 화폐단위 정수, 청구액 이하). 면세분이 없으면 null.
     * 면세분이 있을 때만 서버가 과세 합계(부가세 포함 `tax_amount`)·부가세(`vat_amount`)를 함께 싣는다(이커머스 1.3.3+).
     */
    tax_free_amount?: number | null;
    tax_amount?: number | null;
    vat_amount?: number | null;
}

/** 과세 합계를 받지 못했을 때의 부가세율(%) — 이커머스 `VatCalculator::DEFAULT_RATE` 와 같다. */
const DEFAULT_VAT_RATE = 10;

/**
 * 면세분이 섞인 결제의 부가세·비과세 금액을 계산합니다 (PC `tax`·`taxfree` / 모바일 `P_TAX`·`P_TAXFREE`).
 *
 * KG 매뉴얼(stdpay_pc·stdpay_m): 두 필드는 「부가세 업체정함」 계약 가맹점만 설정한다 — 그래서 면세분이 있는 결제에만
 * 싣고 전부 과세면 보내지 않는다(PG 가 결제액에서 부가세를 계산). 종전에는 면세분이 있어도 보내지 않아 면세 상품이
 * 과세로 등록됐다. 비과세 = 면세분(결제액 안으로 자름), 부가세 = 나머지 과세분을 주문 부가세 비율로 나눈 값 —
 * NHN KCP·나이스 플러그인과 같은 규칙이다. 과세 합계를 받지 못하면(구버전 서버) 기본 세율로 나눈다.
 *
 * @param pgPaymentData 서버 결제 데이터
 * @returns 부가세·비과세 금액, 면세분이 없으면 null
 */
export function buildInicisTaxAmounts(pgPaymentData: PgPaymentData): { tax: number; taxFree: number } | null {
    const toAmount = (value: unknown): number => {
        const n = Math.round(Number(value ?? 0));
        return Number.isFinite(n) && n > 0 ? n : 0;
    };

    const paymentAmt = toAmount(pgPaymentData.amount);
    const taxFree = Math.min(toAmount(pgPaymentData.tax_free_amount), paymentAmt);
    if (taxFree <= 0) {
        return null;
    }

    const taxable = paymentAmt - taxFree;
    const hasOrderTax = pgPaymentData.tax_amount !== undefined && pgPaymentData.tax_amount !== null;
    const orderTax = toAmount(pgPaymentData.tax_amount);
    const orderVat = toAmount(pgPaymentData.vat_amount);
    const vatRatio = hasOrderTax
        ? (orderTax > 0 ? orderVat / orderTax : 0)
        : DEFAULT_VAT_RATE / (100 + DEFAULT_VAT_RATE);

    return { tax: Math.min(taxable, Math.round(taxable * vatRatio)), taxFree };
}

/**
 * 주문 입금 기한(ISO 8601, 한국 시각)을 KG 형식 조각(YYYYMMDD · hhmm)으로 나눕니다.
 *
 * 서버가 한국 시각(+09:00)으로 싣으므로 글자 자리만 잘라 쓴다 — 브라우저 시간대로 다시 환산하지 않는다.
 *
 * @param dueAt 주문 입금 기한
 * @returns 날짜·시분 조각, 형식이 맞지 않으면 null
 */
function splitVbankDueAt(dueAt: string | undefined): { date: string; hhmm: string } | null {
    const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(dueAt ?? '');
    return m ? { date: `${m[1]}${m[2]}${m[3]}`, hhmm: `${m[4]}${m[5]}` } : null;
}

interface RequestPaymentParams {
    pgPaymentData: PgPaymentData;
}

interface ClientConfig {
    mid: string;
    sdk_url: string;
    callback_urls: {
        signature: string;
        close_report?: string;
        callback: string;
        close: string;
        cbt_checkout_token: string;
        cbt_hash_data: string;
        cbt_callback: string;
        cbt_cvs_notify: string;
        cbt_auth_url: string;
        mobile_signature: string;
        mobile_callback: string;
        mobile_vbank_notify: string;
        pro_callback?: string;
        pro_close?: string;
    };
    /** 금액위변조 해시키가 있어 INIpay PRO 결제창을 쓸 수 있는 상점이면 true */
    pro_enabled?: boolean;
    pro_sdk_url?: string;
    japan_enabled: boolean;
    japan_restrict_jpy_payment_methods?: boolean;
    japan_configured?: boolean;
    standard_configured?: boolean;
    mobile_configured?: boolean;
    use_escrow: boolean;
    japan_mid: string;
    cbt_extra_data?: CbtExtraData;
    use_credit_point: boolean;
}

interface CbtExtraData {
    paymentUI?: Record<string, string>;
    payment?: {
        paymethod?: string[];
        isMobile?: string;
        card?: Record<string, unknown>;
        cvs?: Record<string, unknown>;
        linepay?: Record<string, unknown>;
    };
    sbpsPayment?: Record<string, string>;
    gmoPayment?: Record<string, string>;
}

interface SignatureResponse {
    signature: string;
    verification: string;
    mKey: string;
}

interface MobileSignatureResponse {
    chkfake: string;
    mobile_payment_url: string;
}

interface CbtHashDataResponse {
    hash_data: string;
}

interface CbtCheckoutTokenResponse {
    checkout_token: string;
}

declare global {
    interface Window {
        INIStdPay: any;
        INIPayPro?: any;
        $?: unknown;
    }
}

function isMobileUserAgent(): boolean {
    if (typeof navigator === 'undefined') return false;

    const nav = navigator as Navigator & {
        userAgentData?: {
            mobile?: boolean;
            platform?: string;
        };
        maxTouchPoints?: number;
    };

    if (nav.userAgentData?.mobile !== undefined) {
        return nav.userAgentData.mobile;
    }

    const ua = (nav.userAgent || '').toLowerCase();
    const platform = ((nav.userAgentData?.platform ?? nav.platform) || '').toLowerCase();

    if (/android|iphone|ipad|ipod|windows phone|iemobile|blackberry|opera mini|mobile safari/.test(ua)) {
        return true;
    }

    if (/iphone|ipad|ipod|ios/.test(platform)) {
        return true;
    }

    const touchPoints = nav.maxTouchPoints ?? 0;

    return /macintosh|mac os x/.test(ua) && touchPoints > 1;
}

/**
 * SDK 스크립트를 로드할 수 있는 호스트 (plugin.json `trusted_script_hosts` 미러).
 *
 * KG 이니시스 결제창은 라이브러리가 아니라 그 회사 서버와 통신하는 서비스 SDK 라
 * 자체 호스팅할 수 없다. 대신 **주입 직전에** 호스트를 확인해, 설정·응답이 어떤
 * 경로로든 다른 주소를 지시하면 결제를 진행하지 않는다(fail-closed).
 *
 * PG사가 SDK 호스트를 바꾸면 이 상수와 plugin.json 을 **함께** 갱신한다 —
 * 둘이 어긋나면 테스트가 실패한다.
 */
export const KNOWN_SDK_HOSTS: readonly string[] = ['stgstdpay.inicis.com', 'stdpay.inicis.com', 'paypro.inicis.com'];

/**
 * 번역 문자열을 얻습니다.
 *
 * @param key 번역 키 (플러그인 네임스페이스 이하)
 * @param fallback 번역 엔진 부재 시 사용할 문구
 * @returns 번역된 문자열
 */
function t(key: string, fallback: string): string {
    const translate = (window as any)?.G7Core?.t;

    if (typeof translate !== 'function') {
        return fallback;
    }

    const full = `sirsoft-pay_kginicis.${key}`;
    const result = translate(full);

    return typeof result === 'string' && result !== full ? result : fallback;
}

/**
 * 구매자에게 숨긴 결제 오류를 진단용으로 남긴다.
 *
 * Axios 오류 객체에는 구매자 정보가 든 요청 본문이 있어 상태와 메시지만 남긴다.
 *
 * @param error 결제 흐름에서 잡힌 오류
 */
function logPaymentFailure(error: unknown): void {
    const status = (error as { response?: { status?: unknown } } | null)?.response?.status;

    console.error('[sirsoft-pay_kginicis] payment failed', {
        status,
        message: error instanceof Error ? error.message : String(error),
    });
}

/**
 * 사용자에게 그대로 보여도 되는(이미 번역된) 결제 진입 오류입니다.
 *
 * 핸들러 안의 나머지 오류(설정 누락·통화 불일치 같은 내부 영어 문구, 네트워크 오류)는 콘솔에만 남기고 화면에는
 * 번역된 일반 문구를 보인다 — 내부 문구가 주문서 오류 모달과 신청서 추가결제 안내에 그대로 노출됐다.
 */
export class InicisUserFacingError extends Error {}

/**
 * 결제 진입 실패를 화면에 보일 문구로 바꿉니다.
 *
 * 이미 번역된 오류(`InicisUserFacingError`)는 그 문구, 서버가 준 응답 문구(`response.data.message`·`error`)는 그 문구,
 * 나머지는 번역된 일반 문구다. 5xx 의 message 는 디버그 환경에서 예외 원문이라 보이지 않고, 숨긴 오류는 진단 로그로만 남긴다.
 *
 * @param error 잡은 오류
 * @returns 화면에 보일 문구
 */
export function resolvePaymentErrorMessage(error: unknown): string {
    if (error instanceof InicisUserFacingError && error.message !== '') {
        return error.message;
    }

    const response = (error as { response?: { status?: number; data?: { message?: unknown; error?: unknown } } })?.response;
    const data = response?.data;
    const serverMessage = typeof data?.message === 'string' && data.message !== ''
        ? data.message
        : (typeof data?.error === 'string' && data.error !== '' ? data.error : null);

    if (serverMessage !== null && !(typeof response?.status === 'number' && response.status >= 500)) {
        return serverMessage;
    }

    logPaymentFailure(error);

    return t('payment.error.request_failed', '결제를 시작하지 못했습니다. 잠시 후 다시 시도해 주세요.');
}

/**
 * SDK URL 이 신뢰 호스트인지 확인하고, 아니면 예외를 던집니다.
 *
 * @param url 주입할 SDK URL
 * @throws Error 미신뢰 호스트이거나 https 가 아닌 경우
 */
export function assertTrustedSdkUrl(url: string): void {
    let parsed: URL | null = null;

    try {
        parsed = new URL(url);
    } catch {
        parsed = null;
    }

    if (
        parsed === null
        || parsed.protocol !== 'https:'
        || !KNOWN_SDK_HOSTS.includes(parsed.hostname.toLowerCase())
    ) {
        throw new InicisUserFacingError(
            t('payment.error.sdk_url_untrusted', '결제 모듈 주소가 올바르지 않아 결제를 진행할 수 없습니다.')
        );
    }
}

/**
 * PG 로 보낼 결과·통보 주소가 서버가 내려준 절대 URL 인지 확인하고 그대로 돌려줍니다.
 *
 * 보안: 브라우저의 현재 주소(window.location.origin)로 조립하지 않는다 — 별칭·하위 도메인·포트로
 * 접속한 사용자의 결제 결과·입금통보가 그 주소로 간다. 서버(client-config)가 사이트 주소로 만든 값만
 * 쓰고, 상대 경로가 오면(구버전 서버) 결제를 시작하지 않는다.
 *
 * @param url 서버가 내려준 주소
 * @returns 절대 URL
 * @throws Error http(s) 절대 URL 이 아닌 경우
 */
export function requireSiteAbsoluteUrl(url: unknown): string {
    if (typeof url === 'string' && /^https?:\/\//i.test(url)) {
        return url;
    }

    throw new InicisUserFacingError(
        t('payment.error.sdk_url_untrusted', '결제 모듈 주소가 올바르지 않아 결제를 진행할 수 없습니다.')
    );
}

/**
 * 결제 정보를 POST 할 PG 주소가 KG 이니시스 도메인인지 확인합니다.
 *
 * 보안: 서버·PG 응답이 준 form action 으로 거래 키·주문자 정보를 POST 한다 — https 이고
 * `*.inicis.com` 일 때만 제출한다(fail-closed, SDK 주소 검사와 같은 기준).
 *
 * @param url 제출 주소
 * @throws Error 허용 밖 주소인 경우
 */
export function assertTrustedPgFormAction(url: unknown): void {
    let parsed: URL | null = null;

    try {
        parsed = typeof url === 'string' ? new URL(url) : null;
    } catch {
        parsed = null;
    }

    if (parsed === null || parsed.protocol !== 'https:' || !/(^|\.)inicis\.com$/i.test(parsed.hostname)) {
        throw new InicisUserFacingError(
            t('payment.error.sdk_url_untrusted', '결제 모듈 주소가 올바르지 않아 결제를 진행할 수 없습니다.')
        );
    }
}

/**
 * SDK 스크립트를 로드합니다.
 *
 * 완료 판정은 **SDK 전역 확보**로 한다 — DOM 에 태그가 있다는 것은 로드 완료를
 * 뜻하지 않는다(로드 중이거나, 실패해 남은 잔재일 수 있다). 종전에는 태그 존재만으로
 * 즉시 resolve 해서, 전역이 없는 상태로 다음 단계가 진행되고 결제창이 열리지 않았다.
 *
 * @param src SDK URL
 * @param isLoaded SDK 전역을 확보했는지 판정하는 함수
 * @throws Error 미신뢰 호스트이거나 로드에 실패한 경우
 */
async function loadScript(src: string, isLoaded: () => boolean = () => !!window.INIStdPay): Promise<void> {
    assertTrustedSdkUrl(src);

    if (isLoaded()) {
        return;
    }

    // 전역이 없는데 태그만 남아 있으면 미완료·실패 잔재다 — 제거 후 새로 로드한다.
    document.querySelectorAll(`script[src="${CSS.escape(src)}"]`).forEach((el) => el.remove());

    const loader = (window as any)?.G7Core?.asset?.loadScript;

    if (typeof loader === 'function') {
        try {
            await loader(src, {}, { label: 'kginicis SDK' });
        } catch (error: unknown) {
            logPaymentFailure(error);

            throw new InicisUserFacingError(t('payment.error.sdk_unavailable', '결제 모듈을 불러오지 못했습니다. 잠시 후 다시 시도해 주세요.'));
        }

        return;
    }

    await new Promise<void>((resolve, reject) => {
        const script = document.createElement('script');
        script.src = src;
        script.async = true;
        script.onload = () => resolve();
        script.onerror = () => reject(new InicisUserFacingError(t('payment.error.sdk_unavailable', '결제 모듈을 불러오지 못했습니다. 잠시 후 다시 시도해 주세요.')));
        document.head.appendChild(script);
    });
}

function appendSelectedPaymentMethod(url: string, paymentMethod: string): string {
    if (!paymentMethod.startsWith('kginicis_')) {
        return url;
    }

    const resolved = new URL(url, window.location.origin);
    resolved.searchParams.set('selectedPaymentMethod', paymentMethod);

    return resolved.toString();
}

function normalizePaymentCurrency(currency?: string): string {
    const normalized = (currency ?? '').trim().toUpperCase();

    return normalized === '' || normalized === 'WON' ? 'KRW' : normalized;
}

function submitForm(action: string, fields: Record<string, string>, charset = 'utf-8', formId?: string): void {
    const form = document.createElement('form');
    if (formId) {
        form.id = formId;
    }
    form.method = 'POST';
    form.action = action;
    form.acceptCharset = charset;
    form.style.display = 'none';

    for (const [name, value] of Object.entries(fields)) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    }

    document.body.appendChild(form);
    form.submit();
}

/**
 * PC 결제수단 → INIStdPay gopaymethod 매핑.
 *
 * 일반 결제수단은 자기 자신을, 간편결제 변종은 KG 이니시스 매뉴얼이 지정한
 * "only{프로바이더}" 표기를 사용한다 (LPAY 가 아니라 'onlylpay').
 *
 * gnuboard5 shop/inicis/lpay_order.script.php 참조:
 *   gopaymethod = (inicis_settle_case === 'inicis_kakaopay') ? 'onlykakaopay' : 'onlylpay'
 *
 * KG 이니시스 간편결제 다이렉트 호출 옵션:
 *   - Samsung Pay: onlyssp
 *   - Naver Pay: onlynaverpay
 */
export const GOPAYMETHOD_MAP: Record<string, string> = {
    card:                 'Card',
    vbank:                'VBank',
    bank:                 'DirectBank',
    phone:                'HPP',
    kginicis_samsung_pay: 'onlyssp',
    kginicis_naverpay:    'onlynaverpay',
    kginicis_lpay:        'onlylpay',
    kginicis_kakaopay:    'onlykakaopay',
};

/**
 * 모바일 결제수단 → P_INI_PAYMENT 매핑 (manual.inicis.com/pay/stdpay_m.html#popup_7).
 *
 * 일반 결제수단만 P_INI_PAYMENT 로 분기 가능. 간편결제 (Samsung Pay / Naver Pay /
 * L.pay / 카카오페이) 는 모바일에서 *완전히 다른 엔드포인트* 를 사용하며 P_INI_PAYMENT
 * 가 아닌 P_RESERVED 의 'd_samsungpay=Y' / 'd_npay=Y' / 'd_lpay=Y' / 'd_kakaopay=Y' 힌트로
 * 식별된다. 따라서 본 맵은 일반 결제수단만 보유한다.
 *
 * 휴대폰결제 코드는 PC 의 'HPP' 가 아닌 'MOBILE' — 잘못된 P_INI_PAYMENT 응답 회귀 차단.
 */
export const MOBILE_PAYMETHOD_MAP: Record<string, string> = {
    card:  'CARD',
    vbank: 'VBANK',
    bank:  'BANK',
    phone: 'MOBILE',
};

/**
 * 모바일 간편결제 → P_RESERVED 에 추가할 hint 토큰 매핑.
 *
 * gnuboard5 mobile/shop/samsungpay/order.script.php 참조:
 *   d_samsungpay=Y / d_npay=Y / d_lpay=Y / d_kakaopay=Y
 *
 * 모바일 간편결제는 https://mobile.inicis.com/smart/wcard/ 로 폼 제출하며
 * P_INI_PAYMENT 를 보내지 않는다.
 */
export const MOBILE_EASY_PAY_RESERVED_HINT: Record<string, string> = {
    kginicis_samsung_pay: 'd_samsungpay=Y',
    kginicis_naverpay:    'd_npay=Y',
    kginicis_lpay:        'd_lpay=Y',
    kginicis_kakaopay:    'd_kakaopay=Y',
};

/** 결제수단 → INIpay PRO P_PAY_TYPE 매핑 (manual.inicis.com/pay/pro.html) */
export const PRO_PAY_TYPE_MAP: Record<string, string> = {
    card:  'CARD',
    vbank: 'VBANK',
    bank:  'BANK',
    phone: 'HPP',
};

/**
 * 간편결제 → P_RESERVED 간편결제 코드 매핑. 간편결제는 P_PAY_TYPE=CARD 로 연다.
 *
 * PRO 매뉴얼의 「간편결제 코드」 표(P_RESERVED.d_easypay)와 맞춘다.
 * https://manual.inicis.com/pay/pro.html (코드표: assets/add-option.html#popup_90)
 * 네이버페이는 N이다. 결제창 진입과 승인은 해당 MID의 계약으로 별도 확인한다.
 */
export const PRO_EASY_PAY_CODES: Record<string, string> = {
    kginicis_samsung_pay: 'B',
    kginicis_lpay:        'L',
    kginicis_kakaopay:    'O',
    kginicis_naverpay:    'N',
};

/** 소액 결제의 승인 호환성을 확인할 때까지 유지하는 PRO 전환 기준 */
const PRO_MIN_AMOUNT = 1000;

const PRO_GOODS_MAX_BYTES = 80;
const PRO_BUYER_NAME_MAX_BYTES = 30;
const PRO_SDK_WAIT_LIMIT_MS = 5000;
const PRO_SDK_WAIT_INTERVAL_MS = 100;

const DEFAULT_CBT_PAYMETHODS = ['CARD', 'CVS', 'PAYpay'];

const CBT_PAYMETHODS_BY_PAYMENT_METHOD: Record<string, string[]> = {
    card:                   ['CARD'],
    kginicis_japan_paypay: ['PAYpay'],
    kginicis_japan_cvs:    ['CVS'],
};

const CBT_ALLOWED_PAYMENT_METHODS = new Set(Object.keys(CBT_PAYMETHODS_BY_PAYMENT_METHOD));

/**
 * KG 이니시스 한국 모바일 결제
 *
 * 페이지 이동 방식: https://mobile.inicis.com/smart/payment/ 로 폼 제출
 * → KG 이니시스 인증 → P_NEXT_URL(서버)로 GET 리다이렉트 → 서버 승인
 */
async function requestMobileKoreanPayment(
    G7Core: any,
    config: ClientConfig,
    pgPaymentData: PgPaymentData,
    paymentMethod: string,
): Promise<void> {
    const timestamp = String(Math.floor(Date.now()));

    const sigJson: { data: MobileSignatureResponse } = await G7Core.api.post(
        toApiClientPath(config.callback_urls.mobile_signature),
        {
            oid: pgPaymentData.order_number,
            price: pgPaymentData.amount,
            timestamp,
            buyer_email: pgPaymentData.customer_email ?? '',
            buyer_phone: pgPaymentData.customer_phone ?? '',
        },
    );

    const { chkfake, mobile_payment_url: mobilePaymentUrl } = sigJson.data;

    // 메뉴얼(STEP 2) 표준 응답에는 P_OID 가 없음 — 주문번호를 쿼리스트링으로 echo 받아 회수.
    const nextUrl = appendSelectedPaymentMethod(
        requireSiteAbsoluteUrl(config.callback_urls.mobile_callback) +
            '?orderId=' + encodeURIComponent(pgPaymentData.order_number),
        paymentMethod,
    );

    const easyPayHint = MOBILE_EASY_PAY_RESERVED_HINT[paymentMethod];
    const isEasyPay = easyPayHint !== undefined;

    // 모바일 간편결제 (Samsung Pay / Naver Pay / L.pay / 카카오페이) 는 별도 엔드포인트 사용.
    // gnuboard5 mobile/shop/samsungpay/order.script.php 참조:
    //   form.action = 'https://mobile.inicis.com/smart/wcard/'
    // 백엔드가 반환한 mobilePaymentUrl (/smart/payment/) 의 마지막 path segment 를
    // 'wcard' 로 치환하여 호스트/스킴은 보존하면서 엔드포인트만 전환한다.
    const submitUrl = isEasyPay
        ? mobilePaymentUrl.replace(/\/smart\/[^/]+\/?$/, '/smart/wcard/')
        : mobilePaymentUrl;

    const iniPayment = MOBILE_PAYMETHOD_MAP[paymentMethod] ?? 'CARD';

    // 간편결제는 P_RESERVED 에 hint 추가 + P_SKIP_TERMS=Y. 일반 결제는 기존 옵션 유지.
    const baseReserved = config.use_escrow
        ? 'below1000=Y&vbank_receipt=Y&useescrow=Y&centerCd=Y&amt_hash=Y'
        : 'below1000=Y&vbank_receipt=Y&centerCd=Y&amt_hash=Y';
    const reserved = isEasyPay
        ? baseReserved.replace('&useescrow=Y', '') + '&' + easyPayHint
        : baseReserved;

    // 휴대폰결제(MOBILE) 는 P_HPP_METHOD 필수 — '1'=콘텐츠 / '2'=실물상품
    // (manual.inicis.com/pay/stdpay_m.html). 누락 시 PG 가 MX1006 으로 반려.
    //
    // 간편결제는 P_INI_PAYMENT 를 보내지 않는다 — gnuboard5 samsungpay/orderform.1.php
    // 에는 P_INI_PAYMENT 필드 자체가 없으며 결제 종류는 P_RESERVED 의 d_*pay=Y
    // hint 와 form action (/smart/wcard/) 으로 식별된다.
    const fields: Record<string, string> = {
        P_MID:         config.mid,
        P_OID:         pgPaymentData.order_number,
        P_AMT:         String(pgPaymentData.amount),
        P_GOODS:       pgPaymentData.order_name,
        P_UNAME:       pgPaymentData.customer_name ?? '',
        P_MOBILE:      pgPaymentData.customer_phone ?? '',
        P_EMAIL:       pgPaymentData.customer_email ?? '',
        P_NEXT_URL:    nextUrl,
        P_CHARSET:     'utf8',
        P_TIMESTAMP:   timestamp,
        P_CHKFAKE:     chkfake,
        P_RESERVED:    reserved,
    };

    if (! isEasyPay) {
        fields.P_INI_PAYMENT = iniPayment;
    } else {
        // 간편결제는 약관 동의 화면 skip (samsungpay/orderform.1.php 와 동일)
        fields.P_SKIP_TERMS = 'Y';
    }

    if (iniPayment === 'MOBILE' && ! isEasyPay) {
        fields.P_HPP_METHOD = '2';
    }

    const taxAmounts = buildInicisTaxAmounts(pgPaymentData);
    if (taxAmounts) {
        fields.P_TAX = String(taxAmounts.tax);
        fields.P_TAXFREE = String(taxAmounts.taxFree);
    }

    // 가상계좌 결제 시 P_NOTI_URL 필수 (manual.inicis.com/pay/stdpay_m.html).
    // PC 가상계좌는 KG 이니시스 가맹점 어드민의 등록 URL 로 통보되지만, 모바일은
    // 요청에 P_NOTI_URL 을 명시해야 입금통보를 받을 수 있다.
    if (iniPayment === 'VBANK' && ! isEasyPay) {
        fields.P_NOTI_URL = requireSiteAbsoluteUrl(config.callback_urls.mobile_vbank_notify);

        // 계좌 만료 시각 = 주문 입금 기한(쇼핑몰 자동취소 기한). 넘기지 않으면 KG 기본 기한(10일)으로 열리고
        // 콜백이 그 값으로 주문 기한을 덮어써 주문서 안내와 어긋난다 (manual.inicis.com/pay/stdpay_m.html).
        const due = splitVbankDueAt(pgPaymentData.vbank_due_at);
        if (due) {
            fields.P_VBANK_DT = due.date;
            fields.P_VBANK_TM = due.hhmm;
        }
    }

    assertTrustedPgFormAction(submitUrl);
    markMobilePaymentReturnPending();
    submitForm(
        submitUrl,
        fields,
        'euc-kr',
        KOREAN_PAYMENT_FORM_ID_PREFIX + 'mobile_' + Date.now(),
    );
}

/**
 * 이 결제를 INIpay PRO 결제창으로 열 수 있는지 판정합니다.
 *
 * 소액 승인과 기존 포인트 선택·차감의 호환성을 확인할 때까지 해당 경로는 기존 결제창을 쓴다.
 * 카드 포인트 설정은 PC 일반 신용카드의 결제창 선택에만 관여한다.
 *
 * @param config 클라이언트 설정
 * @param pgPaymentData 서버 결제 데이터
 * @param paymentMethod 결제수단 ID
 * @param isMobile 모바일 기기 여부
 * @returns PRO 결제창을 쓰면 true
 */
export function shouldUseProPayment(
    config: ClientConfig,
    pgPaymentData: PgPaymentData,
    paymentMethod: string,
    isMobile: boolean,
): boolean {
    const isSupportedMethod = paymentMethod in PRO_PAY_TYPE_MAP || paymentMethod in PRO_EASY_PAY_CODES;
    const needsLegacyPcCardPoint = !isMobile && paymentMethod === 'card' && config.use_credit_point;

    return config.pro_enabled === true
        && isSupportedMethod
        && Number(pgPaymentData.amount) >= PRO_MIN_AMOUNT
        && !needsLegacyPcCardPoint;
}

/**
 * UTF-8 길이 제한에 맞춰 문자열을 자릅니다. 글자 중간에서 끊지 않습니다.
 *
 * @param value 원본 문자열
 * @param maxBytes 최대 바이트 수
 * @returns 잘린 문자열
 */
function cutUtf8(value: string, maxBytes: number): string {
    const encoder = new TextEncoder();
    let bytes = 0;
    let result = '';

    for (const char of value) {
        bytes += encoder.encode(char).length;

        if (bytes > maxBytes) {
            break;
        }

        result += char;
    }

    return result;
}

/**
 * INIpay PRO `P_RESERVED` JSON 문자열을 만듭니다.
 *
 * SDK 가 이메일(6~64자)·전화번호(10~13자) 형식이 어긋나면 결제창을 열지 않으므로 맞는 값만 싣는다.
 *
 * 간편결제는 PC·모바일 모두 `d_easypay`로 선택한 수단을 바로 연다. PC 팝업의 닫힘·차단은
 * proEasyPayPopup에서 기존 주문서 복구 경로에 연결하고, 모바일은 기존 페이지 이동을 유지한다.
 *
 * @param config 클라이언트 설정
 * @param pgPaymentData 서버 결제 데이터
 * @param paymentMethod 결제수단 ID
 * @param isMobile 모바일 기기 여부
 * @returns JSON 문자열
 */
export function buildProReserved(
    config: ClientConfig,
    pgPaymentData: PgPaymentData,
    paymentMethod: string,
    _isMobile: boolean,
): string {
    const reserved: Record<string, string> = {};
    const email = (pgPaymentData.customer_email ?? '').trim();
    const phone = (pgPaymentData.customer_phone ?? '').replace(/\D/g, '');
    const easyPayCode = PRO_EASY_PAY_CODES[paymentMethod];

    if (email.length >= 6 && email.length <= 64 && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        reserved.email = email;
    }

    if (phone.length >= 10 && phone.length <= 13) {
        reserved.phonenum = phone;
    }

    if (easyPayCode) {
        reserved.d_easypay = easyPayCode;
    } else if (config.use_escrow) {
        reserved.useescrow = 'Y';
    }

    // 계좌 만료 시각 = 주문 입금 기한(쇼핑몰 자동취소 기한). 넘기지 않으면 KG 기본 기한으로 열린다.
    const due = paymentMethod === 'vbank' ? splitVbankDueAt(pgPaymentData.vbank_due_at) : null;
    if (due) {
        reserved.vbank_dt = due.date;
        reserved.vbank_tm = due.hhmm;
    }

    return JSON.stringify(reserved);
}

/**
 * INIpay PRO SDK 를 준비합니다.
 *
 * SDK 는 전역 `$` 를 쓰고, 없으면 jQuery 를 비동기로 불러오므로 둘 다 확보될 때까지 기다린다.
 * 닫힌 결제창의 모달은 SDK 가 지우므로 다시 열 때 초기화 표시만 푼다 — 스크립트를 다시 로드하면 SDK 의
 * message 리스너가 겹쳐 결제 결과 폼이 두 번 제출된다.
 *
 * @param sdkUrl SDK URL
 * @throws Error 제한 시간 안에 SDK 를 확보하지 못한 경우
 */
async function prepareProSdk(sdkUrl: unknown): Promise<void> {
    const isReady = (): boolean => !!window.INIPayPro && typeof window.$ === 'function';

    if (typeof sdkUrl !== 'string') {
        throw new InicisUserFacingError(
            t('payment.error.sdk_url_untrusted', '결제 모듈 주소가 올바르지 않아 결제를 진행할 수 없습니다.')
        );
    }

    await loadScript(sdkUrl, () => !!window.INIPayPro);

    for (let waited = 0; !isReady() && waited < PRO_SDK_WAIT_LIMIT_MS; waited += PRO_SDK_WAIT_INTERVAL_MS) {
        await new Promise<void>((resolve) => setTimeout(resolve, PRO_SDK_WAIT_INTERVAL_MS));
    }

    if (!isReady()) {
        throw new InicisUserFacingError(t('payment.error.sdk_unavailable', '결제 모듈을 불러오지 못했습니다. 잠시 후 다시 시도해 주세요.'));
    }

    if (consumeStandardPaySdkReloadFlag()) {
        window.INIPayPro.boolInitDone = false;
    }
}

/**
 * 모바일 결제창 닫기 때 돌아갈 주소를 정합니다.
 *
 * @param config 클라이언트 설정
 * @param pgPaymentData 서버 결제 데이터
 * @returns 절대 URL
 */
function resolveProMobileCloseUrl(config: ClientConfig, pgPaymentData: PgPaymentData): string {
    const siteCloseUrl = requireSiteAbsoluteUrl(config.callback_urls.pro_close);

    if (pgPaymentData.claim_cancel_return_url) {
        return new URL(sitePath(pgPaymentData.claim_cancel_return_url), siteCloseUrl).toString();
    }

    return siteCloseUrl;
}

/**
 * KG 이니시스 INIpay PRO 결제 (PC·모바일 공통)
 *
 * PC 일반 결제는 iframe 모달, 간편결제는 팝업, 모바일은 페이지를 이동한다. 어느 쪽이든 인증 결과는 P_NEXT_URL 로
 * 돌아와 서버가 승인한다 (manual.inicis.com/pay/pro.html).
 */
async function requestProPayment(
    G7Core: any,
    config: ClientConfig,
    pgPaymentData: PgPaymentData,
    paymentMethod: string,
    isMobile: boolean,
    popupAttempt: ProEasyPayPopupAttempt | null,
): Promise<void> {
    const timestamp = String(Math.floor(Date.now()));

    const sigJson: { data: MobileSignatureResponse } = await G7Core.api.post(
        toApiClientPath(config.callback_urls.mobile_signature),
        {
            oid: pgPaymentData.order_number,
            price: pgPaymentData.amount,
            timestamp,
            buyer_email: pgPaymentData.customer_email ?? '',
            buyer_phone: pgPaymentData.customer_phone ?? '',
        },
    );

    await prepareProSdk(config.pro_sdk_url);

    if (popupAttempt && !popupAttempt.attach(window.INIPayPro)) return;

    const payType = PRO_PAY_TYPE_MAP[paymentMethod] ?? 'CARD';
    const fields: Record<string, string> = {
        P_MID:         config.mid,
        P_OID:         pgPaymentData.order_number,
        P_PAY_TYPE:    payType,
        P_DEVICE_TYPE: isMobile ? 'MOBILE' : 'WEB',
        P_IDCCODE:     'Y',
        P_AMT:         String(pgPaymentData.amount),
        P_GOODS:       cutUtf8(pgPaymentData.order_name, PRO_GOODS_MAX_BYTES),
        P_UNAME:       cutUtf8(pgPaymentData.customer_name ?? '', PRO_BUYER_NAME_MAX_BYTES),
        P_NEXT_URL:    appendSelectedPaymentMethod(requireSiteAbsoluteUrl(config.callback_urls.pro_callback), paymentMethod),
        P_CHARSET:     'UTF-8',
        P_TIMESTAMP:   timestamp,
        P_CHKFAKE:     sigJson.data.chkfake,
        P_RESERVED:    buildProReserved(config, pgPaymentData, paymentMethod, isMobile),
    };

    if (payType === 'VBANK') {
        fields.P_NOTI_URL = requireSiteAbsoluteUrl(config.callback_urls.mobile_vbank_notify);
    }

    if (payType === 'HPP') {
        fields.P_HPP_METHOD = '2';
    }

    const taxAmounts = buildInicisTaxAmounts(pgPaymentData);
    if (taxAmounts) {
        fields.P_TAX = String(taxAmounts.tax);
        fields.P_TAXFREE = String(taxAmounts.taxFree);
    }

    if (isMobile) {
        fields.P_CLOSE_URL = resolveProMobileCloseUrl(config, pgPaymentData);
        markMobilePaymentReturnPending();
    } else if (config.callback_urls.close_report) {
        markStandardPaymentCloseReportContext({
            closeReportUrl: config.callback_urls.close_report,
            oid: pgPaymentData.order_number,
            price: Number(pgPaymentData.amount),
            payment_method: paymentMethod,
            ...(pgPaymentData.claim_cancel_return_url ? { claimCancelReturnUrl: pgPaymentData.claim_cancel_return_url } : {}),
        });
    }

    // 앞선 시도가 남긴 폼이 있으면 SDK 가 「동일한 이름의 form」 오류로 멈춘다.
    document.querySelectorAll('form[name="INIPayProForm"]').forEach((form) => form.remove());

    window.INIPayPro.requestPayment(fields);
}

/**
 * KG 이니시스 한국 표준결제 (INIStdPay 팝업, PC 전용)
 */
async function requestKoreanPayment(
    G7Core: any,
    config: ClientConfig,
    pgPaymentData: PgPaymentData,
    paymentMethod: string,
): Promise<void> {
    const timestamp = String(Math.floor(Date.now()));

    const signatureJson: { data: SignatureResponse } = await G7Core.api.post(
        toApiClientPath(config.callback_urls.signature),
        {
            oid: pgPaymentData.order_number,
            price: pgPaymentData.amount,
            timestamp,
            buyer_email: pgPaymentData.customer_email ?? '',
            buyer_phone: pgPaymentData.customer_phone ?? '',
        },
    );

    const { signature, verification, mKey } = signatureJson.data;

    if (consumeStandardPaySdkReloadFlag()) {
        resetStandardPaySdk(config.sdk_url);
    }

    if (!window.INIStdPay) {
        await loadScript(config.sdk_url);
    }

    if (!window.INIStdPay) {
        await new Promise<void>((resolve) => setTimeout(resolve, 100));
    }

    if (!window.INIStdPay) {
        throw new InicisUserFacingError(t('payment.error.sdk_unavailable', '결제 모듈을 불러오지 못했습니다. 잠시 후 다시 시도해 주세요.'));
    }

    const callbackUrl = appendSelectedPaymentMethod(
        requireSiteAbsoluteUrl(config.callback_urls.callback),
        paymentMethod,
    );
    // KG 이니시스 공식 closeUrl 페이지에서 결제창만 닫게 하여 체크아웃 SPA를 유지한다.
    const orderCloseUrl = requireSiteAbsoluteUrl(config.callback_urls.close);
    removeKoreanPaymentForms();

    const formId = KOREAN_PAYMENT_FORM_ID_PREFIX + Date.now();

    const form = document.createElement('form');
    form.id = formId;
    form.method = 'POST';
    form.acceptCharset = 'euc-kr';

    const fields: Record<string, string> = {
        version:      '1.0',
        mid:          config.mid,
        oid:          pgPaymentData.order_number,
        goodname:     pgPaymentData.order_name,
        price:        String(pgPaymentData.amount),
        currency:     'WON',
        buyername:    pgPaymentData.customer_name ?? '',
        buyeremail:   pgPaymentData.customer_email ?? '',
        buyertel:     pgPaymentData.customer_phone ?? '',
        timestamp,
        signature,
        verification,
        mKey,
        returnUrl:    callbackUrl,
        closeUrl:     orderCloseUrl,
        gopaymethod:  GOPAYMETHOD_MAP[paymentMethod] ?? 'Card',
        acceptmethod: (() => {
            // 기본 acceptmethod 토큰 (일반 결제수단 옵션)
            const escrow = config.use_escrow ? 'useescrow:' : '';
            const creditPoint = config.use_credit_point ? 'CREDITCARD(Y):' : '';
            const base = paymentMethod === 'phone'
                ? `HPP(1):${escrow}${creditPoint}centerCd(Y)`
                : `${escrow}${creditPoint}centerCd(Y)`;

            // 간편결제 (삼성페이 / 네이버페이 / LPAY / 카카오페이) 는 base 뒤에 ':cardonly' 를 append.
            // gnuboard5 orderform.4.php 의
            //   f.acceptmethod.value = f.acceptmethod.value + ":cardonly"
            // 와 일치 — 에스크로 옵션 등 base 를 보존하고 cardonly 만 추가.
            if (
                paymentMethod === 'kginicis_samsung_pay'
                || paymentMethod === 'kginicis_naverpay'
                || paymentMethod === 'kginicis_lpay'
                || paymentMethod === 'kginicis_kakaopay'
            ) {
                return base ? `${base}:cardonly` : 'cardonly';
            }

            // 가상계좌 계좌 만료 시각 = 주문 입금 기한(쇼핑몰 자동취소 기한) — `vbank(YYYYMMDDhhmm)`
            // (manual.inicis.com/pay/stdpay_pc.html). 넘기지 않으면 KG 기본 기한으로 열려 주문서 안내와 어긋난다.
            const due = paymentMethod === 'vbank' ? splitVbankDueAt(pgPaymentData.vbank_due_at) : null;
            if (due) {
                return `${base}:vbank(${due.date}${due.hhmm})`;
            }
            return base;
        })(),
        payViewType:  'overlay',
        use_chkfake:  'Y',
        charset:      'UTF-8',
    };

    const taxAmounts = buildInicisTaxAmounts(pgPaymentData);
    if (taxAmounts) {
        fields.tax = String(taxAmounts.tax);
        fields.taxfree = String(taxAmounts.taxFree);
    }

    for (const [name, value] of Object.entries(fields)) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    }

    document.body.appendChild(form);

    // KG 이니시스 표준결제 닫힘 감지는 closeUrl(/payment/close) 페이지가 부모로 보내는
    // postMessage('payment-window-closed') 한 경로로만 처리한다. INIStdPay 가 사용자의
    // 명시적 닫기에서만 closeUrl 을 로드하므로, 성공(returnUrl 최상위 전송)·단순 이탈과
    // 확실히 구분된다. (iframe 존재 폴링 휴리스틱은 성공/이탈 오탐 때문에 제거됨)
    if (config.callback_urls.close_report) {
        markStandardPaymentCloseReportContext({
            closeReportUrl: config.callback_urls.close_report,
            oid: pgPaymentData.order_number,
            price: Number(pgPaymentData.amount),
            payment_method: paymentMethod,
            // 클레임 추가결제면 닫힘을 받은 리스너가 신청서 상세로 돌아간다(EC-455).
            ...(pgPaymentData.claim_cancel_return_url ? { claimCancelReturnUrl: pgPaymentData.claim_cancel_return_url } : {}),
        });
    }

    window.INIStdPay.pay(formId);
}

/**
 * KG 이니시스 CBT (일본 엔 결제) 처리
 *
 * 페이지 전환 방식: /cbtauth 로 POST 폼 전송 → KG 이니시스 인증 → returnUrl 로 리다이렉트 → 서버 승인
 */
/**
 * KG 이니시스 CBT 가 요구하는 timestamp 형식: yyyyMMddHHmmss (14 bytes)
 * 매뉴얼: https://manual.inicis.com/jppay/cbtauth.html
 */
function formatCbtTimestamp(date: Date = new Date()): string {
    const pad = (n: number): string => String(n).padStart(2, '0');
    return (
        date.getFullYear().toString() +
        pad(date.getMonth() + 1) +
        pad(date.getDate()) +
        pad(date.getHours()) +
        pad(date.getMinutes()) +
        pad(date.getSeconds())
    );
}

function buildCbtExtraData(config: ClientConfig, paymentMethod?: string): CbtExtraData {
    const base: CbtExtraData = config.cbt_extra_data ?? {};
    const selectedPaymethods = paymentMethod
        ? CBT_PAYMETHODS_BY_PAYMENT_METHOD[paymentMethod]
        : undefined;
    const paymethod = selectedPaymethods ?? base.payment?.paymethod ?? DEFAULT_CBT_PAYMETHODS;
    const cvsNotifyUrl = requireSiteAbsoluteUrl(config.callback_urls.cbt_cvs_notify);

    return {
        ...base,
        paymentUI: {
            language: 'JP',
            ...(base.paymentUI ?? {}),
        },
        payment: {
            ...(base.payment ?? {}),
            paymethod,
            isMobile: isMobileUserAgent() ? 'true' : 'false',
            cvs: {
                ...(base.payment?.cvs ?? {}),
                notiUrl: cvsNotifyUrl,
            },
        },
    };
}

async function requestCbtPayment(
    G7Core: any,
    config: ClientConfig,
    pgPaymentData: PgPaymentData,
    paymentMethod?: string,
): Promise<void> {
    const japanMid = config.japan_mid;
    const timestamp = formatCbtTimestamp();

    const buyerEmail = pgPaymentData.customer_email ?? '';
    const buyerPhone = pgPaymentData.customer_phone ?? '';
    const tokenResponse: { data: CbtCheckoutTokenResponse } = await G7Core.api.post(
        toApiClientPath(config.callback_urls.cbt_checkout_token),
        {
            oid: pgPaymentData.order_number,
            price: pgPaymentData.amount,
            buyer_email: buyerEmail,
            buyer_phone: buyerPhone,
        },
    );

    const { checkout_token: checkoutToken } = tokenResponse.data;

    const hashResponse: { data: CbtHashDataResponse } = await G7Core.api.post(
        toApiClientPath(config.callback_urls.cbt_hash_data),
        {
            oid: pgPaymentData.order_number,
            price: pgPaymentData.amount,
            timestamp,
            buyer_email: buyerEmail,
            buyer_phone: buyerPhone,
            checkout_token: checkoutToken,
        },
    );

    const { hash_data: hashData } = hashResponse.data;

    const returnUrl =
        requireSiteAbsoluteUrl(config.callback_urls.cbt_callback) +
        `?oid=${encodeURIComponent(pgPaymentData.order_number)}` +
        `&selectedPaymentMethod=${encodeURIComponent(paymentMethod ?? 'card')}`;

    assertTrustedPgFormAction(config.callback_urls.cbt_auth_url);
    submitForm(config.callback_urls.cbt_auth_url, {
        cbtType:     'JPPG',
        mid:         japanMid,
        timestamp,
        returnUrl,
        buyerName:   pgPaymentData.customer_name ?? '',
        buyerTel:    pgPaymentData.customer_phone ?? '',
        buyerEmail:  pgPaymentData.customer_email ?? '',
        goodName:    pgPaymentData.order_name,
        amount:      String(pgPaymentData.amount),
        orderId:     pgPaymentData.order_number,
        hashData,
        extraData:   JSON.stringify(buildCbtExtraData(config, paymentMethod)),
    });
}

/**
 * 개인결제(PP…) 결제 데이터를 클레임 추가결제와 같은 복귀 경로로 맞춥니다.
 *
 * 개인결제도 주문서가 아닌 화면(결제 링크 화면)에서 열리고, 결제창을 닫으면 그 화면으로 돌아가야 한다 — 클레임 추가결제와 같다.
 * 서버가 준 복귀 주소(`return_url`)를 클레임 복귀 키에 옮겨 담아 결제창 닫힘·시작 전 실패 처리를 그 경로 그대로 탄다.
 * 그 시도를 닫는 보고는 결제 링크 화면이 `pp_result=cancelled|failed` 로 돌아왔을 때 스스로 한다(링크 토큰 범위).
 *
 * @param pgPaymentData 결제 데이터 (제자리에서 고친다)
 */
export function normalizePersonalPaymentData(pgPaymentData: PgPaymentData): void {
    if (pgPaymentData.payment_context === 'personal_payment' && typeof pgPaymentData.return_url === 'string' && pgPaymentData.return_url !== '') {
        pgPaymentData.claim_cancel_return_url = pgPaymentData.return_url;
    }
}

/**
 * KG 이니시스 결제창 호출 핸들러
 *
 * 결제 흐름:
 *   - JPY (japan_enabled): CBT 페이지 전환 결제
 *   - KRW + PRO 사용 가능: INIpay PRO (PC 일반 결제는 모달·간편결제는 팝업, 모바일은 페이지 이동)
 *   - KRW + 모바일 UA: 모바일 결제 (페이지 이동)
 *   - KRW + PC: INIStdPay 팝업 (표준결제)
 */
export async function requestPaymentHandler(action: any, _context?: any): Promise<void> {
    const { pgPaymentData } = (action.params || {}) as RequestPaymentParams;

    if (!pgPaymentData) {
        return;
    }

    normalizePersonalPaymentData(pgPaymentData);

    // 결제수단은 액션 인자 하나에서만 읽는다 — 서버가 주문에 저장한 결제수단(pg_payment_data.payment_method)이
    // 단일 출처이고, 확장 수단이면 확장 ID 가 그대로 온다. 화면 상태를 뒤져 채우면 서버와 다른 수단으로
    // 결제창을 열 수 있어, 없으면 결제창을 열지 않고 오류로 끝낸다.
    const paymentMethod = typeof pgPaymentData.payment_method === 'string' ? pgPaymentData.payment_method : '';

    const G7Core = (window as any).G7Core;
    let popupAttempt: ProEasyPayPopupAttempt | null = null;

    try {
        if (paymentMethod === '') {
            throw new InicisUserFacingError(t('payment.error.method_missing', '결제수단 정보를 확인할 수 없습니다. 주문을 다시 진행해 주세요.'));
        }

        const configJson = await G7Core.api.get('/modules/sirsoft-ecommerce/payments/client-config/kginicis');

        if (!configJson.data) {
            throw new InicisUserFacingError(t('payment.error.config_unavailable', '결제 설정을 불러오지 못했습니다. 잠시 후 다시 시도해 주세요.'));
        }

        const config: ClientConfig = configJson.data;
        // 결제 통화도 액션 인자(서버가 주문 스냅샷 환율로 환산한 청구 통화)만 본다. 화면의 표시 통화
        // (`_global.preferredCurrency`)는 주문 뒤에 바뀔 수 있어 청구 금액(amount)과 짝이 맞지 않을 수 있다.
        const currency = normalizePaymentCurrency(pgPaymentData.currency);
        const isJpy = currency === 'JPY';
        const isKrw = currency === 'KRW';
        const isJapanPaymentMethod = paymentMethod.startsWith('kginicis_japan_');
        const isJapanConfigured =
            config.japan_enabled &&
            !!config.japan_mid &&
            config.japan_configured !== false;
        const shouldRestrictJpyPaymentMethods = config.japan_restrict_jpy_payment_methods === true;

        if (isJapanPaymentMethod && !isJpy) {
            throw new InicisUserFacingError(t('payment.error.japan_method_requires_jpy', '일본 결제수단은 엔화 주문에서만 사용할 수 있습니다.'));
        }

        // 간편결제 사용 여부는 주문서 표시(이커머스 주문설정)가 정한다 — 여기서 다시 판정하지 않는다(NHN KCP·나이스페이먼츠와 같음).
        // 다른 값으로 한 번 더 막으면 두 값이 어긋날 때 주문서에 보이는 수단이 결제하기에서 막힌다.

        if (!isJpy && !isKrw) {
            throw new InicisUserFacingError(t('payment.error.unsupported_currency', '원화 또는 엔화 주문만 결제할 수 있습니다.'));
        }

        if (isJpy && !isJapanConfigured) {
            throw new InicisUserFacingError(t('payment.error.japan_not_configured', '일본 결제 설정이 완료되지 않았습니다. 관리자에게 문의해 주세요.'));
        }

        if (isJpy && shouldRestrictJpyPaymentMethods && !CBT_ALLOWED_PAYMENT_METHODS.has(paymentMethod)) {
            throw new InicisUserFacingError(t('payment.error.jpy_method_restricted', '엔화 주문은 일본 결제수단으로만 결제할 수 있습니다.'));
        }

        const isMobile = isMobileUserAgent();
        const useProPayment = isKrw && shouldUseProPayment(config, pgPaymentData, paymentMethod, isMobile);

        if (isKrw && !useProPayment && config.standard_configured === false) {
            throw new InicisUserFacingError(t('payment.error.standard_not_configured', '결제 설정이 완료되지 않았습니다. 관리자에게 문의해 주세요.'));
        }

        if (isKrw && !useProPayment && isMobile && config.mobile_configured === false) {
            throw new InicisUserFacingError(t('payment.error.mobile_not_configured', '모바일 결제 설정이 완료되지 않았습니다. 관리자에게 문의해 주세요.'));
        }

        if (isJpy) {
            await requestCbtPayment(G7Core, config, pgPaymentData, paymentMethod);
        } else if (useProPayment) {
            if (!isMobile && PRO_EASY_PAY_CODES[paymentMethod]) {
                popupAttempt = beginProEasyPayPopupAttempt(pgPaymentData.order_number, () => {
                    showPaymentError(G7Core, new InicisUserFacingError(t(
                        'payment.error.popup_blocked',
                        '결제 팝업을 열지 못했습니다. 브라우저에서 이 사이트의 팝업을 허용한 뒤 다시 결제해 주세요.',
                    )), paymentMethod);
                });
                if (!popupAttempt) return;
            }
            await requestProPayment(G7Core, config, pgPaymentData, paymentMethod, isMobile, popupAttempt);
        } else if (isMobile) {
            await requestMobileKoreanPayment(G7Core, config, pgPaymentData, paymentMethod);
        } else {
            await requestKoreanPayment(G7Core, config, pgPaymentData, paymentMethod);
        }

    } catch (error: unknown) {
        popupAttempt?.dispose();

        // 내부 영어 문구는 진단 로그에만 남기고 화면에는 번역된 문구를 보인다.
        // 클레임 추가결제(교환·반품·환불 신청서의 결제)는 신청서 화면에서 열린다 — 그 화면에는 주문서 전용 오류 모달이
        // 없어 모달을 열면 안내 없이 「결제 진행 중…」에 멈췄다. 문구를 담아 던지면 이커머스 신청서 핸들러가 dispatch
        // 결과로 받아 진행 표시를 내리고 문구를 보여 준다. 상태 코드 없는 오류라 템플릿의 상태 코드별 오류 처리는 타지 않는다.
        if (pgPaymentData.claim_cancel_return_url) {
            throw new Error(resolvePaymentErrorMessage(error));
        }

        showPaymentError(G7Core, error, paymentMethod);
    }
}

/** 동기 요청 실패와 SDK 지연 팝업 차단에 같은 구매자 안내를 사용한다. */
function showPaymentError(G7Core: any, error: unknown, paymentMethod: string): void {
    const errorMessage = resolvePaymentErrorMessage(error);
    G7Core?.state?.setLocal?.({ paymentErrorMessage: errorMessage, isSubmittingOrder: false, paymentMethod });
    G7Core?.modal?.open?.('kginicis_payment_error_modal');
}
