// e2e:allow 결제창은 외부 나이스페이먼츠 테스트 결제창으로 이어져 공용 E2E 로 재현하지 않는다. 대체 검증: Vitest 바이트 절단 단언 2건 + 브라우저 실측(한글 6자 주문자 → 결제창 예금주명 5자 「남궁홍길동」, 주문 입금대기), 과세 필드는 Vitest 합계·필드명 단언(복합과세 협의 MID 가 없어 나이스 매출 구분은 실측 불가) / 클레임 추가결제의 결제창 열기 전 실패를 신청서로 넘김(문구를 담아 throw) — 외부 PG 결제창이라 spec 으로 재현하지 않고 Chrome MCP 실측(이력 20261114_0354 매트릭스 T2, T4-c, T8-e~g)과 Vitest 로 고정한다. / 개인결제(PP) 결제창 복귀 정규화(normalizePersonalPaymentData) — 외부 PG 결제창이라 spec 대신 헤드리스 실측과 Vitest 로 고정한다.
import { sitePath } from '../apiUrl';
import { buildGuestOrderTokenHeaders } from '../guestOrderToken';
import { reportPaymentWindowClosed } from '../paymentCloseReport';
import { translateNicepay as t } from '../translate';
import { applePayUnsupportedMessage, isIosMobileDevice, isNicepayApplePayMethod } from '../support/applePayDevice';

interface G7ApiResponse {
    data?: unknown;
}

interface G7ApiRequestOptions {
    headers?: Record<string, string>;
}

interface G7CoreApi {
    get: (url: string, options?: G7ApiRequestOptions) => Promise<G7ApiResponse>;
    post: <T = G7ApiResponse>(url: string, data?: Record<string, unknown>, options?: G7ApiRequestOptions) => Promise<T>;
}

interface G7CoreToast {
    error: (message: string) => void;
}

interface G7CoreStateApi {
    setLocal: (state: Record<string, unknown>) => void;
}

interface G7Core {
    api: G7CoreApi;
    toast?: G7CoreToast;
    state?: G7CoreStateApi;
}

interface PgPaymentData {
    order_number: string;
    order_name: string;
    amount: number;
    currency?: string;
    /**
     * 서버가 저장한 결제수단 ID — 확장 수단이면 확장 ID 그대로(예: 'nicepay_naverpay').
     * 확장 결제수단이 1급 시민이 되면서 서버가 원본 수단을 알고 내려준다.
     */
    payment_method?: string;
    customer_name?: string;
    customer_email?: string;
    customer_phone?: string;
    goods_cl?: string; // 휴대폰결제 상품 유형: '0'=디지털컨텐츠, '1'=실물
    /**
     * 클레임 추가결제일 때만 서버가 싣는 「결제창을 닫으면 돌아갈 신청서 상세」 주소
     * (`ClaimPaymentRedirect::cancelled` — 회원/비회원 경로·`?claim_payment=cancelled` 포함).
     */
    claim_cancel_return_url?: string;
    // 개인결제(PP…)에만 실린다 — 결제창을 닫거나 실패했을 때 돌아갈 결제 링크 주소(서버가 만든다).
    payment_context?: string;
    return_url?: string;
    close_report_url?: string;
    /**
     * 가상계좌 주문의 입금 기한(쇼핑몰 자동취소 기한 — ISO 8601, 한국 시각). 결제창에 계좌 만료 시각으로 넘긴다.
     * 없으면 나이스 기본 기한으로 계좌가 열린다.
     */
    vbank_due_at?: string;
    /**
     * 결제 금액 중 면세분(최소 화폐단위 정수). 서버가 주문 면세 합계를 청구액과 같은 규칙으로 환산해 싣고,
     * 면세분이 없으면 null 이다. 키가 없으면 그 전 서버다.
     */
    tax_free_amount?: number | null;
    /**
     * 면세분이 있을 때만 서버가 같은 규칙으로 싣는 과세 합계(부가세 포함)·부가세 — 부가세 비율 산출용.
     * 이커머스 1.3.2 이하는 싣지 않았다 — 그때는 주문을 다시 조회해 비율을 얻는다.
     */
    tax_amount?: number | null;
    vat_amount?: number | null;
}

/**
 * 결제창 과세 구분을 나누는 데 쓰는 주문 합계(주문 조회 응답).
 *
 * `total_tax_amount` 는 부가세 **포함** 과세 금액이다.
 */
interface OrderTaxTotals {
    total_tax_amount?: unknown;
    total_vat_amount?: unknown;
    total_tax_free_amount?: unknown;
}

/** 주문 합계를 읽지 못했을 때의 부가세율(%) — 이커머스 `VatCalculator::DEFAULT_RATE` 와 같다. */
const DEFAULT_VAT_RATE = 10;

/**
 * 나이스 결제창의 과세·면세 지정 필드(`SupplyAmt`·`GoodsVat`·`ServiceAmt`·`TaxFreeAmt`)를 만듭니다.
 *
 * 나이스 결제창 사양: 네 필드의 합이 `Amt` 와 같아야 하고, MID 에 복합과세 설정을 협의한 상점만 쓴다
 * (협의 없이 보내면 결제·취소가 실패할 수 있다). 그래서 면세분이 있는 결제에만 싣고, 전부 과세면 보내지 않는다.
 * 종전에는 사양에 없는 `TaxAmt`·`VatAmt` 에 마일리지·쿠폰 차감 전 주문 합계를 그대로 넣어, 나이스가 과세 구분을
 * 받지 못했고 합도 결제 금액과 맞지 않았다.
 *
 * 금액은 실제 결제액(`Amt`) 기준이다 — 면세분은 결제액 안으로 자르고, 나머지 과세분을 주문의 부가세 비율로
 * 공급가액·부가세로 나눈다(NHN KCP 플러그인 `buildKcpTaxFields` 와 같은 방식). 주문 합계가 없으면 기본 세율로 나눈다.
 *
 * @param amount 결제 금액(`Amt`)
 * @param taxFreeAmount 결제 금액 중 면세분
 * @param orderTotals 주문 과세 합계(부가세 비율 산출용, 없으면 기본 세율)
 * @returns 폼 필드, 면세분이 없으면 빈 객체
 */
export function buildNicepayTaxFields(
    amount: unknown,
    taxFreeAmount: unknown,
    orderTotals?: OrderTaxTotals | null,
): Record<string, string> {
    const toAmount = (value: unknown): number => {
        const n = Math.round(Number(value ?? 0));
        return Number.isFinite(n) && n > 0 ? n : 0;
    };

    const paymentAmt = toAmount(amount);
    const taxFreeAmt = Math.min(toAmount(taxFreeAmount), paymentAmt);

    if (taxFreeAmt <= 0) {
        return {};
    }

    const taxableAmt = paymentAmt - taxFreeAmt;
    const hasOrderTax = orderTotals?.total_tax_amount !== undefined && orderTotals?.total_tax_amount !== null;
    const orderTaxAmt = toAmount(orderTotals?.total_tax_amount);
    const orderVatAmt = toAmount(orderTotals?.total_vat_amount);
    const vatRatio = hasOrderTax
        ? (orderTaxAmt > 0 ? orderVatAmt / orderTaxAmt : 0)
        : DEFAULT_VAT_RATE / (100 + DEFAULT_VAT_RATE);
    const goodsVat = Math.min(taxableAmt, Math.round(taxableAmt * vatRatio));

    return {
        SupplyAmt: String(taxableAmt - goodsVat),
        GoodsVat: String(goodsVat),
        ServiceAmt: '0',
        TaxFreeAmt: String(taxFreeAmt),
    };
}

/**
 * 주문 입금 기한(ISO 8601, 한국 시각)을 나이스 `VbankExpDate` 형식(YYYYMMDDHHmm)으로 바꿉니다.
 *
 * 서버가 한국 시각(+09:00)으로 싣으므로 글자 자리만 잘라 쓴다 — 브라우저 시간대로 다시 환산하지 않는다.
 *
 * @param dueAt 주문 입금 기한
 * @returns YYYYMMDDHHmm, 형식이 맞지 않으면 null
 */
function toVbankExpDate(dueAt: string | undefined): string | null {
    const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(dueAt ?? '');
    return m ? `${m[1]}${m[2]}${m[3]}${m[4]}${m[5]}` : null;
}

/**
 * 나이스 가상계좌 결제창의 입금자명(예금주명) 한도 — EUC-KR 10바이트(한글 5자).
 *
 * 가상계좌 결제창은 구매자명(BuyerName)을 입금자명 기본값으로 쓰고, 한도를 넘으면 「10bytes 이하」로 거절한다.
 */
const VBANK_DEPOSITOR_MAX_BYTES = 10;

/**
 * 문자열을 EUC-KR 바이트 한도 안으로 글자 단위로 자릅니다(한글 1자 = 2바이트, ASCII = 1바이트).
 *
 * 글자 중간에서 자르지 않는다 — 다음 글자가 한도를 넘으면 그 앞에서 멈춘다.
 *
 * @param value 원래 문자열
 * @param maxBytes 바이트 한도
 * @returns 한도 안의 앞부분
 */
function cutToEucKrBytes(value: string, maxBytes: number): string {
    let bytes = 0;
    let result = '';
    for (const ch of value) {
        const size = ch.charCodeAt(0) <= 0x7f ? 1 : 2;
        if (bytes + size > maxBytes) {
            break;
        }
        bytes += size;
        result += ch;
    }

    return result;
}

interface RequestPaymentParams {
    pgPaymentData: PgPaymentData;
    paymentMethod?: string;
}

interface ClientConfig {
    mid: string;
    sdk_url: string;
    sign_data_url: string;
    /** PG 로 보내는 결과 수신 주소(ReturnURL) — 서버가 사이트 주소로 만든 절대 URL */
    callback_url?: string;
    useEscrow?: boolean;
}

interface SignDataResponse {
    ediDate: string;
    signData: string;
    mid: string;
}

interface PaymentAction {
    params?: RequestPaymentParams;
}

declare global {
    interface Window {
        nicepaySubmit: () => void;
        nicepayClose: (resultCode: string, resultMsg: string) => void;
        goPay: (form: HTMLFormElement) => void;
        G7Core: G7Core;
    }
}

/**
 * SDK 스크립트를 로드할 수 있는 호스트 (plugin.json `trusted_script_hosts` 미러).
 *
 * 나이스페이먼츠 결제창은 라이브러리가 아니라 그 회사 서버와 통신하는 서비스 SDK 라
 * 자체 호스팅할 수 없다. 대신 **주입 직전에** 호스트를 확인해, 설정·응답이 어떤
 * 경로로든 다른 주소를 지시하면 결제를 진행하지 않는다(fail-closed).
 *
 * PG사가 SDK 호스트를 바꾸면 이 상수와 plugin.json 을 **함께** 갱신한다 —
 * 둘이 어긋나면 테스트가 실패한다.
 */
export const KNOWN_SDK_HOSTS: readonly string[] = ['web.nicepay.co.kr'];

/**
 * 번역 문자열을 얻습니다.
 *
 * @param key 번역 키 (플러그인 네임스페이스 이하)
 * @param fallback 번역 엔진 부재 시 사용할 문구
 * @returns 번역된 문자열
 */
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
        throw new Error(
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
 * @throws Error 미신뢰 호스트이거나 로드에 실패한 경우
 */
async function loadScript(src: string): Promise<void> {
    assertTrustedSdkUrl(src);

    if (typeof window.goPay === 'function') {
        return;
    }

    // 전역이 없는데 태그만 남아 있으면 미완료·실패 잔재다 — 제거 후 새로 로드한다.
    document.querySelectorAll(`script[src="${CSS.escape(src)}"]`).forEach((el) => el.remove());

    const loader = (window as any)?.G7Core?.asset?.loadScript;

    if (typeof loader === 'function') {
        await loader(src, {}, { label: 'nicepayments SDK' });

        return;
    }

    await new Promise<void>((resolve, reject) => {
        const script = document.createElement('script');
        script.src = src;
        script.onload = () => resolve();
        script.onerror = () => reject(new Error(`Failed to load script: ${src}`));
        document.head.appendChild(script);
    });
}

function createPaymentForm(action: string, fields: Record<string, string>): HTMLFormElement {
    const form = document.createElement('form');
    form.id = 'nicepayForm';
    form.method = 'post';
    form.action = action;
    // CharSet 필드와 일치 — 모바일은 form.acceptCharset 으로 charset 결정
    form.acceptCharset = 'utf-8';

    for (const [name, value] of Object.entries(fields)) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    }

    document.body.appendChild(form);
    return form;
}


// 나이스페이 v3 모바일 결제창 endpoint — 폼을 직접 POST 하면 NicePay 모바일 페이지로 전체 redirect.
// PC 와 달리 SDK 불필요. 결제 완료 후 ReturnURL 로 redirect.
const NICEPAY_MOBILE_ENDPOINT = 'https://web.nicepay.co.kr/v3/v3Payment.jsp';

/**
 * 모바일 환경 판별.
 *
 * 판별 우선순위:
 * 1. navigator.userAgentData.mobile — 브라우저가 직접 판단하는 표준 API (Chrome/Edge 90+)
 * 2. UA 문자열 정규식 — iOS/Android/Windows Phone 및 주요 인앱 브라우저
 * 3. maxTouchPoints 보조 판단 — iPadOS처럼 데스크탑 UA를 보내는 터치 기기 처리
 *    (Windows/Mac 데스크탑 터치스크린 오탐 방지를 위해 플랫폼 확인 병행)
 */
function isMobileDevice(): boolean {
    if (typeof navigator === 'undefined') return false;

    // 1단계: User Agent Client Hints (가장 정확, 브라우저가 직접 판단)
    const nav = navigator as Navigator & { userAgentData?: { mobile: boolean } };
    if (nav.userAgentData?.mobile !== undefined) {
        return nav.userAgentData.mobile;
    }

    // 2단계: UA 문자열 파싱
    const ua = (navigator.userAgent || '').toLowerCase();
    const mobileUA = /android|iphone|ipod|windows phone|iemobile|blackberry|opera mini|mobile safari/;
    if (mobileUA.test(ua)) return true;

    // 3단계: iPadOS 등 데스크탑 UA를 보내는 터치 기기 판별
    // maxTouchPoints > 1 이면 실제 멀티터치 기기 (터치스크린 노트북은 보통 1)
    // Windows/Mac 플랫폼이면 데스크탑으로 간주하여 오탐 방지
    const touchPoints = (navigator as Navigator & { maxTouchPoints?: number }).maxTouchPoints ?? 0;
    if (touchPoints > 1 && !ua.includes('windows') && !ua.includes('macintosh')) {
        return true;
    }

    return false;
}

/**
 * 결제창을 열기 전의 실패를 알립니다.
 *
 * 주문 결제는 주문서의 진행 표시를 내리고 오류 토스트를 띄운다(문구가 없으면 종전처럼 콘솔에만 남기고 아무것도 바꾸지 않는다). 클레임 추가결제(교환·반품·환불
 * 신청서의 결제)는 토스트만으로는 신청서의 [결제하기]가 「결제 진행 중…」에 멈춘다 — 신청서 화면의 진행 표시는 결제창이 열린 동안
 * 일부러 끄지 않는다. 그래서 문구를 담아 던지고(문구가 없으면 빈 문구 — 신청서가 「결제를 시작하지 못했습니다.」로 대신한다),
 * 이커머스 신청서 핸들러가 `G7Core.dispatch` 결과로 받아 진행 표시를 내리고 문구를 버튼 아래에 보여 준다. 상태 코드 없는 오류라
 * 템플릿의 상태 코드별 오류 처리는 타지 않는다.
 *
 * @param G7Core 코어 전역
 * @param pgPaymentData 결제 데이터
 * @param message 사용자에게 보일 문구 (null 이면 주문 결제에서는 토스트를 띄우지 않는다)
 * @param paymentMethod 결제수단 (주문서 상태에 남길 값, 없으면 생략)
 * @throws Error 클레임 추가결제면 문구를 담아 던진다
 */
function reportPaymentError(
    G7Core: Window['G7Core'],
    pgPaymentData: PgPaymentData,
    message: string | null,
    paymentMethod?: string,
): void {
    const claimReturnUrl = pgPaymentData.claim_cancel_return_url;

    if (typeof claimReturnUrl === 'string' && claimReturnUrl !== '') {
        throw new Error(message ?? '');
    }

    // 문구 없는 실패(설정 조회 실패)는 주문 결제에서 종전대로 콘솔에만 남긴다.
    if (message === null) {
        return;
    }

    G7Core?.state?.setLocal?.({ isSubmittingOrder: false, ...(paymentMethod !== undefined ? { paymentMethod } : {}) });
    G7Core?.toast?.error?.(message);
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
 * 나이스페이먼츠 결제창 호출 핸들러 (나이스페이 구형 API, goPay 방식)
 *
 * 체크아웃 레이아웃에서 주문 생성 API 성공 후 호출됩니다:
 *   handler: "sirsoft-pay_nicepayments.requestPayment"
 *   params: { pgPaymentData: response.data.pg_payment_data, paymentMethod?: string }
 *
 * 결제수단은 액션 인자로만 받는다 — `paymentMethod` 를 명시하면 그 값, 아니면 서버가 저장해 내려준
 * `pgPaymentData.payment_method`(확장 수단이면 확장 ID 그대로). 둘 다 없으면 결제를 시작하지 않는다.
 * 종전에는 엔진 내부(`window.__templateApp`)의 화면 상태와 'card' 기본값까지 뒤져, 잘못된 수단으로 결제창이
 * 열릴 수 있었다.
 *
 * 호출 순서:
 *   1. Client Config API 호출 → MID, SDK URL, SignData URL 획득
 *   2. 환경 분기: PC 면 SDK 동적 로드 / 모바일 은 SDK 생략
 *   3. 서버에서 EdiDate + SignData 생성
 *   4. 결제 폼 생성:
 *      - PC: 폼 action=ReturnURL → goPay(form) 으로 iframe 팝업
 *      - 모바일: 폼 action=https://web.nicepay.co.kr/v3/v3Payment.jsp → 직접 submit (전체 페이지 redirect)
 *   5. 결제 완료 시 나이스페이먼츠가 ReturnURL(POST)로 인증값 전달
 *
 * NicePay 의 PC SDK 는 모바일 자동 감지를 하지 않으므로 UA 기반 분기가 필수.
 * 잘못 분기하면 모바일에서도 PC 팝업이 떠 사용성이 매우 나빠짐.
 */
export async function requestPaymentHandler(action: PaymentAction, _context?: unknown): Promise<void> {
    const { pgPaymentData, paymentMethod: paramPaymentMethod } = action.params ?? {};

    if (!pgPaymentData) {
        console.error('[sirsoft-pay_nicepayments] pgPaymentData is required');
        return;
    }

    normalizePersonalPaymentData(pgPaymentData);

    const G7Core = window.G7Core;

    // 서버가 저장한 결제수단(payment_method)이 SSoT — 확장 수단이면 확장 ID 가 그대로 온다.
    const paymentMethod = paramPaymentMethod || pgPaymentData.payment_method;

    if (typeof paymentMethod !== 'string' || paymentMethod === '') {
        console.error('[sirsoft-pay_nicepayments] payment method is required (paymentMethod or pgPaymentData.payment_method)');
        reportPaymentError(G7Core, pgPaymentData, t('payment.error.request_failed', '결제 중 오류가 발생했습니다. 잠시 후 다시 시도해주세요.'));
        return;
    }

    // 애플페이는 iOS 기기에서만 결제된다. 주문서가 `requires_ios` 로 숨기지만 화면 상태를 조작해 골랐다면 결제 설정 조회 전에
    // 멈춘다(NHN KCP 와 같은 결제 시점 확인).
    if (isNicepayApplePayMethod(paymentMethod) && !isIosMobileDevice()) {
        reportPaymentError(G7Core, pgPaymentData, applePayUnsupportedMessage(), paymentMethod);
        return;
    }

    try {
        // 1. Client Config 가져오기
        const configJson = await G7Core.api.get('/modules/sirsoft-ecommerce/payments/client-config/nicepayments');

        if (!configJson.data) {
            console.error('[sirsoft-pay_nicepayments] Failed to fetch client config', configJson);
            reportPaymentError(G7Core, pgPaymentData, null);
            return;
        }

        const config = configJson.data as ClientConfig;
        const isMobile = isMobileDevice();

        // 2. PC 인 경우에만 SDK 로드 (모바일 은 직접 form submit 으로 NicePay 모바일 페이지로 이동)
        if (!isMobile) {
            await loadScript(config.sdk_url);

            if (typeof window.goPay !== 'function') {
                reportPaymentError(
                    G7Core,
                    pgPaymentData,
                    t('payment.error.sdk_load_failed', '나이스페이먼츠 SDK를 불러올 수 없습니다. 잠시 후 다시 시도해주세요.'),
                    paymentMethod,
                );
                return;
            }
        }

        // 3. 서버에서 EdiDate + SignData 생성
        //    공개 엔드포인트지만 서버에서 주문번호, 결제 전 상태, 금액, 구매자 컨텍스트를 검증한다.
        //    회원 Bearer 와 401 처리는 G7Core.api 가 맡는다(같은 출처 요청에만 싣는다). 실패 응답은 예외로 올라와
        //    아래 catch 가 결제 오류로 안내한다.
        // 실패한 같은 주문을 다시 결제할 때 서버는 주문을 결제대기로 되살린다. 그 복구는 주문 소유자만
        // 할 수 있으므로 비회원은 공개 상태 계약(_global.guestOrderToken)의 조회 토큰을 싣는다.
        const signData = await G7Core.api.post<SignDataResponse>(
            config.sign_data_url,
            {
                amt: pgPaymentData.amount,
                moid: pgPaymentData.order_number,
                buyer_email: pgPaymentData.customer_email ?? '',
                buyer_phone: pgPaymentData.customer_phone ?? '',
            },
            { headers: { 'X-Requested-With': 'XMLHttpRequest', ...buildGuestOrderTokenHeaders() } },
        );

        if (!signData?.signData || !signData?.ediDate) {
            throw new Error('SignData 생성에 실패했습니다.');
        }

        const callbackUrl = requireSiteAbsoluteUrl(config.callback_url);

        // 4. 결제 폼 생성
        // 간편결제는 PayMethod='CARD' + DirectShowOpt='CARD' + 방식별 directive 필드 조합.
        // PayMethod에 'KAKAOPAY' 등을 직접 넣으면 [W004] 발생 — gnu5 orderform.js 동일 방식.
        const isEasyPay = typeof paymentMethod === 'string' && paymentMethod.startsWith('nicepay_');

        const payMethodMap: Record<string, string> = {
            card: 'CARD',
            vbank: 'VBANK',
            bank: 'BANK',
            phone: 'CELLPHONE',
        };
        const payMethod = isEasyPay ? 'CARD' : (payMethodMap[paymentMethod ?? 'card'] ?? 'CARD');

        const formFields: Record<string, string> = {
            PayMethod: payMethod,
            GoodsName: pgPaymentData.order_name,
            Amt: String(pgPaymentData.amount),
            MID: signData.mid,
            Moid: pgPaymentData.order_number,
            BuyerName: pgPaymentData.customer_name ?? '',
            BuyerEmail: pgPaymentData.customer_email ?? '',
            BuyerTel: pgPaymentData.customer_phone ?? '',
            ReturnURL: callbackUrl,
            EdiDate: signData.ediDate,
            SignData: signData.signData,
            CharSet: 'utf-8',
            GoodsCl: '1',
            DirectShowOpt: '',
            DirectEasyPay: '',
            NicepayReserved: '',
            EasyPayMethod: '',
            MallReserved: '',
            MallReserved1: '',
        };

        // 가상계좌 계좌 만료 시각 = 주문 입금 기한(쇼핑몰 자동취소 기한). 넘기지 않으면 나이스 기본 기한으로 열리고
        // 콜백이 그 값(VbankExpDate)으로 주문 기한을 덮어써 주문서 안내와 어긋난다.
        const vbankExpDate = payMethod === 'VBANK' ? toVbankExpDate(pgPaymentData.vbank_due_at) : null;
        if (vbankExpDate) {
            formFields.VbankExpDate = vbankExpDate;
        }

        // 가상계좌 결제창은 구매자명을 입금자명 기본값으로 쓰고 EUC-KR 10바이트를 넘으면 결제를 거절한다 —
        // 한글 6자 이상 주문자가 가상계좌로 결제할 수 없었다. 다른 결제수단은 원래 이름을 그대로 넘긴다.
        if (payMethod === 'VBANK') {
            formFields.BuyerName = cutToEucKrBytes(formFields.BuyerName, VBANK_DEPOSITOR_MAX_BYTES);
        }

        // 휴대폰결제: 상품 유형 덮어쓰기 (0:디지털컨텐츠, 1:실물)
        if (payMethod === 'CELLPHONE') {
            formFields.GoodsCl = pgPaymentData.goods_cl ?? '1';
        }

        // TransType: 에스크로 활성 + 일반결제 → '1', 그 외(간편결제 포함) → '0'
        const useEscrow = config.useEscrow && !isEasyPay;
        formFields.TransType = useEscrow ? '1' : '0';

        // 간편결제 directive 필드 설정 — gnu5 orderform.js switch(settle_method==='간편결제') 동일
        if (isEasyPay) {
            formFields.DirectShowOpt = 'CARD';
            formFields.MallReserved = `nicepay_easy_pay_method=${encodeURIComponent(paymentMethod)}`;
            formFields.MallReserved1 = paymentMethod;
            switch (paymentMethod) {
                case 'nicepay_naverpay':
                    formFields.DirectEasyPay = 'E020';
                    formFields.EasyPayMethod = 'E020=CARD';
                    break;
                case 'nicepay_kakaopay':
                    formFields.NicepayReserved = 'DirectKakao=Y';
                    break;
                case 'nicepay_samsungpay':
                    formFields.DirectEasyPay = 'E021';
                    break;
                case 'nicepay_applepay':
                    formFields.DirectEasyPay = 'E025';
                    break;
                case 'nicepay_payco':
                    formFields.NicepayReserved = 'DirectPayco=Y';
                    break;
                case 'nicepay_skpay':
                    formFields.NicepayReserved = 'DirectPay11=Y';
                    break;
                case 'nicepay_ssgpay':
                    formFields.DirectEasyPay = 'E007';
                    break;
                case 'nicepay_lpay':
                    formFields.DirectEasyPay = 'E018';
                    break;
            }
        }

        // 4-2. 과세/면세 구분 — 서버가 결제 데이터에 실은 합계를 쓴다(NHN KCP 플러그인과 같은 출처).
        //      면세분이 있는데 과세 합계가 없거나(이커머스 1.3.2 이하) 면세 키 자체가 없으면(그 전 서버)
        //      주문을 다시 조회해 채운다 (조회 실패해도 결제 진행).
        const hasServerTaxFree = pgPaymentData.tax_free_amount !== undefined;
        const hasServerTaxTotals = pgPaymentData.tax_amount !== undefined && pgPaymentData.tax_amount !== null;
        const needsOrderLookup = !hasServerTaxFree || (Number(pgPaymentData.tax_free_amount ?? 0) > 0 && !hasServerTaxTotals);
        let orderTotals: OrderTaxTotals | null = hasServerTaxTotals
            ? { total_tax_amount: pgPaymentData.tax_amount, total_vat_amount: pgPaymentData.vat_amount }
            : null;
        if (needsOrderLookup) {
            try {
                // 비회원 주문은 X-Guest-Order-Token 이 없으면 서버가 주문을 찾지 못한다.
                // 헤더를 빼면 과세/비과세 금액이 조회되지 않아 결제사에 세금 구분이 빠진 채 전달된다.
                const guestHeaders = buildGuestOrderTokenHeaders();
                const orderRes = await G7Core.api.get(
                    `/modules/sirsoft-ecommerce/user/orders/${pgPaymentData.order_number}`,
                    Object.keys(guestHeaders).length > 0 ? { headers: guestHeaders } : undefined,
                );
                orderTotals = (orderRes?.data as OrderTaxTotals | null | undefined) ?? null;
            } catch {
                // 주문 합계 없이도 면세분은 서버 결제 데이터로 나눈다 — 부가세는 기본 세율로 계산
            }
        }

        // 면세분은 서버가 청구액과 같은 규칙으로 환산한 값을 우선한다(구버전 서버면 주문 합계).
        Object.assign(formFields, buildNicepayTaxFields(
            pgPaymentData.amount,
            pgPaymentData.tax_free_amount ?? orderTotals?.total_tax_free_amount,
            orderTotals,
        ));

        const form = createPaymentForm(callbackUrl, formFields);

        if (isMobile) {
            // 모바일 결제창 호출:
            //   - form.action = NicePay 모바일 endpoint
            //   - acceptCharset = 'euc-kr' : NicePay v3 mobile 은 EUC-KR 로 form 데이터를 받음
            //     (NicePay 공식 샘플과 동일). 브라우저가 자동으로 UTF-8 → EUC-KR 변환.
            //   - CharSet 입력값도 'euc-kr' 로 일치 — NicePay 가 같은 인코딩으로 디코딩하도록.
            //     (utf-8 그대로 두면 GoodsName/BuyerName 한글이 mojibake "遺?瑜?" 로 깨짐)
            //   결제 완료 후 NicePay 가 ReturnURL 로 redirect.
            form.action = NICEPAY_MOBILE_ENDPOINT;
            form.acceptCharset = 'euc-kr';
            const charsetInput = form.querySelector('input[name="CharSet"]') as HTMLInputElement | null;
            if (charsetInput) {
                charsetInput.value = 'euc-kr';
            }
            form.submit();
            // 페이지 자체가 redirect 되므로 정리 로직 불필요. submit 후 이 함수의 후속 코드는 실행되지 않음.
            return;
        }

        // 이하 PC 전용 — iframe 팝업 + nicepaySubmit / nicepayClose 콜백 처리

        // 5. 나이스페이 전역 콜백 정의
        window.nicepaySubmit = () => {
            form.submit();
        };

        let paymentClosed = false;

        // goPay() 전 body 자식 스냅샷 — SDK가 추가하는 오버레이/iframe 식별용
        const bodySnapshot = new Set(document.body.children);

        const closePayment = (_resultCode: string, resultMsg: string) => {
            if (paymentClosed) return;
            paymentClosed = true;
            const closeReason = [_resultCode, resultMsg].filter(Boolean).join(': ') || 'nicepay-window-closed';
            void reportPaymentWindowClosed({
                oid: pgPaymentData.order_number,
                price: Number(pgPaymentData.amount),
                payment_method: paymentMethod,
            }, closeReason);
            window.removeEventListener('popstate', handlePopState);
            // SDK가 body에 추가한 오버레이/iframe 등 제거
            Array.from(document.body.children).forEach(el => {
                if (!bodySnapshot.has(el)) el.remove();
            });
            if (form.parentNode) form.parentNode.removeChild(form);
            (window as unknown as Record<string, unknown>)['__sirsoftNicepayPaymentInProgress'] = false;
            G7Core?.state?.setLocal?.({ isSubmittingOrder: false, paymentMethod });

            // 클레임 추가결제 — 서버가 준 신청서 상세(`?claim_payment=cancelled`)로 돌아간다.
            // 머물면 신청서 화면의 [결제하기]가 「결제 진행 중…」에 묶이고 취소 안내도 없다
            // (신청서 화면의 진행 표시는 결제창이 열린 동안 일부러 끄지 않는다 — 돌아온 화면이 다시 읽는다).
            const claimReturnUrl = pgPaymentData.claim_cancel_return_url;
            if (typeof claimReturnUrl === 'string' && claimReturnUrl !== '') {
                // 서버가 주는 신청서 상세 주소는 앱 내 경로(`/mypage/...`)라 사이트 마운트 접두사를 붙여 이동한다
                // (절대 URL·이미 접두사가 붙은 값은 그대로 — 멱등).
                window.location.href = sitePath(claimReturnUrl);
                return;
            }

            if (resultMsg) G7Core?.toast?.error?.(resultMsg);
        };

        window.nicepayClose = closePayment;

        // 뒤로가기(popstate) 감지 → 결제창 정리
        const handlePopState = () => closePayment('', '');

        // 결제창 열기 전 history state 추가 → 뒤로가기 시 popstate 발생
        window.history.pushState({ nicepayOpen: true }, '');
        window.addEventListener('popstate', handlePopState);

        // 6. PC 결제창 호출 (iframe 팝업)
        window.goPay(form);

    } catch (error: unknown) {
        console.error('[sirsoft-pay_nicepayments] requestPayment error', error);
        (window as unknown as Record<string, unknown>)['__sirsoftNicepayPaymentInProgress'] = false;
        // 서버가 재결제를 고객 안내 사유(쿠폰 사용 불가·할인 한도 소진)로 막으면 그 안내(새로 주문)를 그대로 보인다
        const blockedBody = (error as { response?: { data?: { message?: string; data?: { retry_blocked?: boolean } } } })?.response?.data;
        const blockedMessage = blockedBody?.data?.retry_blocked === true ? blockedBody.message : undefined;
        reportPaymentError(G7Core, pgPaymentData, blockedMessage ?? t('payment.error.request_failed', '결제 중 오류가 발생했습니다. 잠시 후 다시 시도해주세요.'), paymentMethod);
    }
}

/**
 * PG 로 보낼 결과 수신 주소가 서버가 내려준 절대 URL 인지 확인하고 그대로 돌려줍니다.
 *
 * 보안: 브라우저의 현재 주소(window.location.origin)로 조립하지 않는다 — 별칭·하위 도메인·포트로
 * 접속한 사용자의 결제 결과가 그 주소로 간다. 서버(client-config)가 사이트 주소로 만든 값만 쓰고,
 * 상대 경로가 오면(구버전 서버) 결제를 시작하지 않는다.
 *
 * @param url 서버가 내려준 주소
 * @returns 절대 URL
 * @throws Error http(s) 절대 URL 이 아닌 경우
 */
export function requireSiteAbsoluteUrl(url: unknown): string {
    if (typeof url === 'string' && /^https?:\/\//i.test(url)) {
        return url;
    }

    throw new Error(
        t('payment.error.sdk_url_untrusted', '결제 모듈 주소가 올바르지 않아 결제를 진행할 수 없습니다.')
    );
}
