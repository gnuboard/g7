// e2e:allow 개인결제 결제 링크의 PG 결제창 진입 — 외부 PG 결제창이라 spec 으로 재현하지 않고 Chrome MCP 실측과 Vitest 로 고정한다.
/**
 * 개인결제 결제 링크 화면 핸들러 (로그인 불필요 — 링크 토큰이 권한)
 *
 * 고객이 결제 링크 화면(`{shop}/personal-payment/{token}`)에서 [결제하기]·[마일리지로 결제]를 누르면
 * 결제를 시작한다. 클레임 추가결제(`payClaimOutstandingHandler`)와 같은 결로 만든다:
 *
 *  - 더블클릭으로 두 번 나가지 않는다 — 두 번째 요청은 서버가 앞 시도를 닫고 새 시도로 바꾸므로
 *    결제창이 뜬 뒤에 앞 시도가 끊긴다.
 *  - PG 수단이면 서버가 지목한 결제 플러그인 핸들러(`pg_payment_handler`)로 결제창 데이터를 넘긴다.
 *    결제창이 열리는 동안 진행 표시를 내리지 않는다(버튼이 살아나면 같은 건으로 두 번 진입한다).
 *  - 무통장(입금 대기)·마일리지 전액(결제 완료)은 결제창 없이 그 자리에서 끝나므로 화면 데이터를
 *    다시 읽어 새 상태(입금 안내·완료 안내)를 그린다.
 *  - 4xx 는 사유를 화면(버튼 위 문구 칸)에 남긴다 — 토스트는 사라진 뒤 왜 막혔는지 근거가 남지 않는다.
 *    5xx 는 화면에 남길 상태가 아니므로 토스트로만 알린다.
 *
 * 서버가 돌려주는 거절 코드(`data.code`)는 다음과 같다:
 *  - `amount_changed`(409) 고객이 화면을 연 뒤 운영자가 금액을 바꿨다 — 다시 읽고 「금액이 바뀌었습니다」 배너
 *  - `expired`(410) 기한 지남 · `already_paid`·`not_payable`(409) 상태가 바뀜 — 다시 읽어 지금 상태를 그린다
 *  - `payment_method_not_allowed`·`mileage_invalid`(422) · `mileage_not_allowed`(403) — 문구만 남긴다
 *  - 검증 오류 `guest_privacy_agreed`(422) 비회원 개인결제의 개인정보 수집·이용 동의 없음·문구 바뀜 — 비회원 주문서처럼
 *    체크 아래 칸(`ppGuestPrivacyError`)에 남기고 체크를 풀고 다시 읽는다(바뀐 문구를 다시 보이고 다시 동의받는다)
 */

import type { ActionContext } from '../types';
import { claimText } from './claimImageHandlers';
import { claimPgDispatchAction, claimPgDispatchFailureMessage } from '../utils/claimPgDispatch';
import { thrownMessage } from '../utils/thrownMessage';

const logger = ((window as any).G7Core?.createLogger?.('Ecom:PersonalPayment')) ?? {
    log: (...args: unknown[]) => console.log('[Ecom:PersonalPayment]', ...args),
    warn: (...args: unknown[]) => console.warn('[Ecom:PersonalPayment]', ...args),
    error: (...args: unknown[]) => console.error('[Ecom:PersonalPayment]', ...args),
};

/** 결제 시작 API 의 앞부분 — 토큰을 잇는다 */
const PAY_API_BASE = '/api/modules/sirsoft-ecommerce/personal-payments';

/** 현금영수증을 신청할 수 있는 현금성 수단 (서버 `PersonalPaymentCheckoutService::CASH_RECEIPT_METHODS` 와 같다) */
const CASH_RECEIPT_METHODS = ['bank', 'vbank', 'dbank'];

/** 다시 읽어 지금 상태를 그려야 하는 거절 코드 — 서버 쪽 상태가 화면과 달라졌다 */
const REFETCH_CODES = ['amount_changed', 'expired', 'already_paid', 'not_payable', 'bank_account_not_available'];

interface PayPersonalPaymentParams {
    /** 링크 토큰 (`route.token`) */
    token?: string;
    /** 고른 결제수단 id (마일리지 전액이면 비워도 된다 — 서버가 mileage 로 판정) */
    paymentMethod?: string;
    /** 화면이 보여 준 결제 요청 금액 — 서버 금액과 다르면 409 `amount_changed` */
    expectedAmount?: number | string;
    /** 사용할 마일리지 */
    mileageAmount?: number | string;
    /** 현금영수증 신청 여부 */
    cashReceiptRequested?: boolean;
    /** 현금영수증 용도 income|expense */
    cashReceiptType?: string;
    /** 현금영수증 발급수단 phone|business|card */
    cashReceiptIdentifierType?: string;
    /** 현금영수증 식별번호 */
    cashReceiptIdentifier?: string;
    /** 무통장 입금자명 */
    depositorName?: string;
    /** 무통장 입금 계좌번호 (고르지 않았으면 서버가 기본 계좌) */
    bankAccount?: string;
    /** 비회원 개인결제의 개인정보 수집·이용 동의 문구 (화면에 보인 글 — 동의를 받지 않으면 비운다) */
    guestPrivacyText?: string;
    /** 그 글에 동의했는지 */
    guestPrivacyAgreed?: boolean;
    /** 결제 뒤 다시 읽을 데이터 소스 id */
    refreshDataSourceId?: string;
}

interface ActionWithParams<T = Record<string, any>> {
    handler: string;
    params?: T;
    [key: string]: any;
}

/**
 * 거절 응답에서 HTTP 상태를 읽습니다.
 *
 * @param error 요청 오류
 * @returns 상태 코드 (없으면 0)
 */
function errorStatus(error: any): number {
    return Number(error?.response?.status ?? error?.status ?? 0);
}

/**
 * 거절 응답에서 서버 거절 코드를 읽습니다. (`data.code` 우선, 없으면 `errors.code`)
 *
 * @param error 요청 오류
 * @returns 거절 코드 (없으면 빈 문자열)
 */
function errorCode(error: any): string {
    const body = error?.response?.data ?? error?.data ?? {};
    const code = body?.data?.code ?? body?.errors?.code ?? '';

    return typeof code === 'string' ? code : '';
}

/**
 * 거절 응답에서 칸별 검증 오류를 읽습니다. (Laravel 422 `errors`)
 *
 * @param error 요청 오류
 * @returns 칸 이름 → 문구 목록 (없으면 빈 객체)
 */
function errorFields(error: any): Record<string, string[]> {
    const errors = error?.response?.data?.errors ?? error?.response?.errors ?? error?.errors ?? {};

    return errors && typeof errors === 'object' && !Array.isArray(errors) ? errors : {};
}

/**
 * 결제 시작 본문을 만듭니다.
 *
 * 현금영수증은 현금성 수단을 고르고 신청했을 때만, 입금자명·계좌는 무통장일 때만 싣는다 — 다른 수단에서 입력한
 * 값이 남아 실리면 서버가 엉뚱한 거래에 신청을 붙인다.
 *
 * @param params 핸들러 파라미터
 * @returns 요청 본문
 */
export function buildPersonalPaymentPayBody(params: PayPersonalPaymentParams): Record<string, unknown> {
    const method = String(params.paymentMethod ?? '').trim();
    const mileage = Math.max(0, Math.floor(Number(params.mileageAmount ?? 0) || 0));
    const body: Record<string, unknown> = {
        payment_method: method !== '' ? method : null,
        expected_amount: Number(params.expectedAmount ?? 0),
        mileage_amount: mileage,
    };

    if (params.cashReceiptRequested === true && CASH_RECEIPT_METHODS.includes(method)) {
        const identifier = String(params.cashReceiptIdentifier ?? '').trim();

        if (identifier !== '') {
            body.cash_receipt = {
                type: params.cashReceiptType === 'expense' ? 'expense' : 'income',
                identifier_type: String(params.cashReceiptIdentifierType ?? 'phone'),
                identifier,
            };
        }
    }

    if (method === 'dbank') {
        body.depositor_name = String(params.depositorName ?? '').trim();
        body.bank_account = String(params.bankAccount ?? '').trim();
    }

    // 비회원 개인결제의 동의 — 동의를 받는 화면에서만 싣는다(비회원 주문서와 같은 두 키). 보인 글을 함께 보내 그 사이 문구가 바뀌면 서버가 거절한다.
    const privacyText = String(params.guestPrivacyText ?? '');

    if (privacyText.trim() !== '') {
        body.guest_privacy_agreed = params.guestPrivacyAgreed === true;
        body.guest_privacy_text = privacyText;
    }

    return body;
}

/**
 * 화면 데이터를 다시 읽습니다.
 *
 * @param G7Core 코어 객체
 * @param dataSourceId 데이터 소스 id
 */
async function refreshView(G7Core: any, dataSourceId?: string): Promise<void> {
    if (!dataSourceId) return;

    await G7Core.dispatch?.({
        handler: 'refetchDataSource',
        params: { dataSourceId },
    });
}

/**
 * 개인결제 결제를 시작합니다. (PG 결제창 · 무통장 입금 대기 · 마일리지 전액 즉시 완료)
 *
 * @example
 * {
 *   "handler": "sirsoft-ecommerce.payPersonalPayment",
 *   "params": {
 *     "token": "{{route.token}}",
 *     "paymentMethod": "{{_computed.ppSelectedMethod}}",
 *     "expectedAmount": "{{personalPayment.data.amount}}",
 *     "mileageAmount": "{{_computed.ppMileageUsed}}",
 *     "refreshDataSourceId": "personalPayment"
 *   }
 * }
 *
 * @param action 액션 객체
 * @param _context 액션 컨텍스트
 */
export async function payPersonalPaymentHandler(
    action: ActionWithParams<PayPersonalPaymentParams>,
    _context: ActionContext
): Promise<void> {
    const G7Core = (window as any).G7Core;
    if (!G7Core?.state) return;

    const params = action.params ?? {};
    const token = String(params.token ?? '').trim();

    if (!token) {
        logger.warn('[payPersonalPayment] 링크 토큰이 없어 보내지 않는다');

        return;
    }

    const local = G7Core.state.getLocal();

    // 더블클릭으로 두 번 나가면 서버가 앞 시도를 닫고 새 시도로 바꾼다 — 먼저 뜬 결제창이 끊긴다.
    if (local.isPayingPersonalPayment === true) return;

    G7Core.state.setLocal({
        isPayingPersonalPayment: true,
        personalPaymentError: null,
        personalPaymentErrorCode: null,
        ppGuestPrivacyError: null,
    });

    const failedText = claimText('sirsoft-ecommerce.user.personal_payment.pay.failed', '결제를 시작하지 못했습니다.');

    try {
        const response = await G7Core.api.post(
            PAY_API_BASE + '/' + encodeURIComponent(token) + '/pay',
            buildPersonalPaymentPayBody(params)
        );

        if (!response?.success) {
            throw new Error(response?.message ?? 'Personal payment failed');
        }

        const data = response.data ?? {};

        // PG 결제창 — 진행 표시를 내리지 않는다. 돌아온 화면은 결과 주소(?pp_result=)로 다시 열려 데이터를 새로 읽는다.
        if (data.requires_pg_payment && data.pg_payment_handler) {
            const pgResult = await G7Core.dispatch?.(
                claimPgDispatchAction(data.pg_payment_handler, data.pg_payment_data)
            );

            // 결제 플러그인이 결제창을 열기 전에 실패하면 진행 표시를 내리고 그 문구를 남긴다 — 결제 건은 결제 대기 그대로다.
            const pgFailure = claimPgDispatchFailureMessage(pgResult, failedText);

            if (pgFailure !== null) {
                G7Core.state.setLocal({ isPayingPersonalPayment: false, personalPaymentError: pgFailure });
            }

            return;
        }

        // 무통장(입금 대기)·마일리지 전액(결제 완료) — 결제창 없이 끝난다. 다시 읽어 입금 안내·완료 안내를 그린다.
        G7Core.state.setLocal({ isPayingPersonalPayment: false, personalPaymentError: null, personalPaymentAmountChanged: false });

        if (data.status === 'paid') {
            G7Core.toast?.success?.(
                claimText('sirsoft-ecommerce.user.personal_payment.pay.success', '결제가 완료되었습니다.')
            );
        }

        await refreshView(G7Core, params.refreshDataSourceId);
    } catch (error: any) {
        logger.error('[payPersonalPayment] 실패:', error);

        const status = errorStatus(error);
        const code = errorCode(error);
        const message = error?.response?.data?.message
            ?? error?.data?.message
            ?? thrownMessage(error)
            ?? failedText;
        const userFixable = status >= 400 && status < 500;
        // 동의 오류는 비회원 주문서처럼 체크 아래 칸에 남긴다(단추 위 문구 칸에 겹쳐 적지 않는다)
        const privacyError = status === 422 ? (errorFields(error).guest_privacy_agreed?.[0] ?? null) : null;

        G7Core.state.setLocal({
            isPayingPersonalPayment: false,
            // 4xx 는 화면에 남긴다 — 토스트는 사라진 뒤 왜 결제가 막혔는지 근거가 남지 않는다.
            personalPaymentError: userFixable && privacyError === null ? message : null,
            personalPaymentErrorCode: userFixable && privacyError === null ? (code || null) : null,
            personalPaymentAmountChanged: code === 'amount_changed',
            ppGuestPrivacyError: privacyError,
            // 동의가 거절되면 체크를 푼다 — 문구가 바뀐 경우 바뀐 글을 보고 다시 동의해야 한다
            ...(privacyError !== null ? { ppGuestPrivacyAgreedText: null } : {}),
            // 고른 계좌가 사라졌으면 고른 값을 비운다 — 남겨 두면 목록에 없는 계좌를 계속 보낸다
            ...(code === 'bank_account_not_available' ? { ppBankAccount: null } : {}),
        });

        if (!userFixable) {
            // 서버가 문구를 주면 그것을, 연결이 끊겨 문구가 없으면 일반 안내를 띄운다(「Network Error」 같은 내부 문구를 보이지 않는다).
            G7Core.toast?.error?.(
                error?.response?.data?.message
                    ?? claimText('sirsoft-ecommerce.user.personal_payment.pay.server_error', '결제를 처리하지 못했습니다. 잠시 후 다시 시도해 주세요.')
            );

            return;
        }

        // 서버 상태가 화면과 달라졌다(금액 바뀜·기한 지남·이미 결제됨·입금 계좌 사라짐) — 다시 읽어 지금 상태를 그린다.
        if (REFETCH_CODES.includes(code) || privacyError !== null) {
            await refreshView(G7Core, params.refreshDataSourceId);
        }
    }
}
