<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PersonalPaymentLookup;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\PayKginicis\Concerns\SanitizesPgResponse;
use Plugins\Sirsoft\PayKginicis\Services\KgInicisApiService;
use Plugins\Sirsoft\PayKginicis\Support\ProApprovalResponse;

/**
 * 개인결제(PP) 승인 리스너
 *
 * [개인결제] 클레임 추가결제 승인 리스너(`ClaimPaymentApproveListener`)와 같은 승인 본문을 개인결제(PP)에 쓴다 — 다른 점은
 * 가상계좌 발급을 받는 것(입금 대기 결과를 돌려준다)과 해외(CBT) 결제를 거절하는 것(S9)이다. 청구액은 시도별(마일리지를 뺀 몫)이다.
 *
 * 이커머스 모듈의 `personal_payment.approve` 필터를 구독해 KG 이니시스 승인 API 로
 * 클레임 결제 건(CP 채번)을 승인합니다. 계약은 이커머스 모듈
 * `modules/_bundled/sirsoft-ecommerce/docs/api/personal-payments.md` "결제 플러그인 연동 계약" 절이 단일 출처입니다.
 *
 * 콜백 파라미터의 형태로 PC(authToken + authUrl)/모바일(P_TID + P_REQ_URL)/PRO(P_AUTH_TID + P_IDCNAME)를
 * 구분한다. 모든 경로의 승인 URL 은 IDC 코드 화이트리스트로 검증한다 — 이 필터는 클라이언트가
 * 호출하는 승인 API 경로에서도 발화하므로, 컨트롤러 검증에 기대지 않고 여기서 다시 막는다
 * (SSRF 방어).
 *
 * 승인 응답이 이 결제 건·이 청구액의 것인지도 여기서 판정하고, 아니면 여기서 되돌린다(망취소·
 * 취소·환불). 모듈도 `paid_amount` 로 한 번 더 대조하며, 그 거절의 보상은 `personal_payment.void_approval`
 * 필터(이 리스너의 `voidApproval()`)가 맡는다 — 서버 콜백 경로와 클라이언트 승인 API 경로
 * (`claim-payments/{no}/approve`)의 판정·보상이 이 한 클래스에 있다(validate 07 8).
 */
class PersonalPaymentApproveListener implements HookListenerInterface
{
    use SanitizesPgResponse;

    private const PG_PROVIDER_ID = 'kginicis';

    /**
     * @param  PersonalPaymentLookup  $personalPayments  이커머스 개인결제 공개 계약 (시도별 청구액 계산)
     */
    public function __construct(
        private readonly PersonalPaymentLookup $personalPayments,
    ) {}

    /** 이번 승인 시도 (필터 인자 — 청구액 계산과 PG 판별에 쓴다) */
    private ?PersonalPaymentTransaction $transaction = null;

    /**
     * 클레임 승인 응답 보관 화이트리스트 (PC + 모바일 승인 응답 공용)
     */
    private const CLAIM_AUTH_RESPONSE_KEYS = [
        'resultCode',
        'resultMsg',
        'tid',
        'payMethod',
        'applNum',
        'applDate',
        'applTime',
        'TotPrice',
        'totPrice',
        'MOID',
        'moid',
        'mid',
        'MID',
        'cardCode',
        'cardName',
        'cardQuota',
        'goodName',
        'goodsName',
        'currency',
        'currencyCode',
        'P_STATUS',
        'P_RMESG1',
        'P_TID',
        'P_AMT',
        'P_TYPE',
        'P_OID',
        'P_MID',
        'P_AUTH_DT',
        'P_AUTH_NO',
        'P_CARD_NUM',
        'P_CARD_ISSUER_CODE',
        'P_FN_NM',
        'P_RMESG',
        'P_AUTH_TID',
        'P_APPL_TID',
        'P_APPL_NUM',
        // PC 결제창이 스스로 발급한 현금영수증(실시간 계좌이체) — 기록용
        'CSHR_ResultCode',
        'CSHR_Type',
    ];

    /**
     * CBT(일본 엔화) 승인 응답 보관 화이트리스트
     */
    private const CLAIM_CBT_RESPONSE_KEYS = [
        'resultCode',
        'resultMsg',
        'code',
        'message',
        'tid',
        'transactionId',
        'paymethod',
        'payMethod',
        'currency',
        'currencyCd',
        'currencyCode',
        'approve',
        'applDate',
        'applTime',
        'cardCode',
        'cardName',
        'mid',
        'MID',
        'oid',
        'orderId',
        'orderID',
    ];

    /**
     * 구독할 훅 매핑을 반환합니다.
     *
     * @return array 훅 구독 설정
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'sirsoft-ecommerce.personal_payment.approve' => [
                'method' => 'processApprove',
                'type' => 'filter',
                'priority' => 10,
            ],
            // 모듈이 승인 **뒤**에 거절한 건(승인 금액 대조 실패)을 되돌리는 보상 — 서버 콜백·API
            // 승인 두 경로의 보상이 이 한 곳이다(콜백 컨트롤러는 따로 보상 클로저를 넘기지 않는다).
            'sirsoft-ecommerce.personal_payment.void_approval' => [
                'method' => 'voidApproval',
                'type' => 'filter',
                'priority' => 10,
            ],
        ];
    }

    /**
     * 기본 핸들러 (미사용 — 개별 메서드에서 처리)
     *
     * @param  mixed  ...$args  훅 인수
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * 클레임 결제 건의 PG 승인을 처리합니다.
     *
     * @param  array  $result  승인 결과 (기본값)
     * @param  PersonalPayment  $payment  승인 대상 결제 건
     * @param  PersonalPaymentTransaction  $transaction  이번 결제 시도 행
     * @param  array  $callback  PG 콜백 파라미터 (PC: authToken/authUrl, 모바일: P_TID/P_REQ_URL, PRO: P_AUTH_TID/P_IDCNAME)
     * @return array 승인 결과 {handled, success, transaction_id, paid_amount, raw_response, error_code, error_message}
     */
    public function processApprove(array $result, PersonalPayment $payment, PersonalPaymentTransaction $transaction, array $callback): array
    {
        if ($transaction->pg_provider !== self::PG_PROVIDER_ID) {
            return $result;
        }

        $this->transaction = $transaction;

        // 해외(CBT·엔화) 결제는 개인결제에서 쓰지 않는다 — 개인결제는 사이트 기본 통화 하나다.
        if (! empty($callback['cbt_sid'])) {
            return $this->failure('CBT_NOT_SUPPORTED', __('sirsoft-pay_kginicis::messages.personal_payment.cbt_not_supported'));
        }

        if (! empty($callback['P_AUTH_TID'])) {
            return $this->approvePro($payment, $callback);
        }

        if (isset($callback['P_TID'], $callback['P_REQ_URL'])) {
            return $this->approveMobile($payment, $callback);
        }

        return $this->approvePc($payment, $callback);
    }

    /**
     * 결제 건의 기대 청구액(결제 통화 최소 화폐단위)을 반환합니다.
     *
     * 기준을 세울 수 없거나(통화 스냅샷 부재) 결제 통화가 이 경로의 통화가 아니면 null — 호출부는
     * 승인을 부르지 않고 거절한다. 근거 없는 "일치" 로 승인하면 그 결과를 되돌릴 방법이 없다.
     *
     * @param  PersonalPayment  $payment  결제 건
     * @param  string  $currency  이 경로의 결제 통화 (국내 표준결제 KRW / CBT JPY)
     * @return int|null 기대 청구액
     */
    private function expectedChargeAmount(PersonalPayment $payment, string $currency): ?int
    {
        // 훅 인자 결제 건 Model 을 그대로 넘긴다 — 잠긴 행의 값으로 계산한다.
        $charge = $this->personalPayments->resolvePersonalPaymentCharge($payment, $this->transaction);

        if ($charge === null || strtoupper($charge->currency) !== $currency) {
            Log::warning('KG Inicis: claim approve refused — charge basis unavailable for this path', [
                'payment_number' => $payment->payment_number,
                'path_currency' => $currency,
                'charge_currency' => $charge?->currency,
            ]);

            return null;
        }

        return $charge->minorUnitAmount;
    }

    /**
     * 승인 응답에서 후보 키의 정수 금액을 꺼냅니다. (콜백 값으로 채우지 않는다)
     *
     * @param  array  $pgResponse  승인 응답
     * @param  array<int, string>  $keys  후보 키
     * @return int|null 금액 (없거나 숫자가 아니면 null)
     */
    private function responseAmount(array $pgResponse, array $keys): ?int
    {
        $value = $this->firstFilled($pgResponse, $keys);

        return $value !== null && is_numeric($value) ? (int) $value : null;
    }

    /**
     * 후보 키 중 처음으로 값이 채워진 것을 문자열로 반환합니다.
     *
     * @param  array  $source  원본
     * @param  array<int, string>  $keys  후보 키
     * @return string|null 값
     */
    private function firstFilled(array $source, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = trim((string) ($source[$key] ?? ''));

            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * PC 표준결제 승인을 처리합니다. (authUrl POST)
     *
     * @param  PersonalPayment  $payment  결제 건
     * @param  array  $callback  PC 콜백 파라미터
     * @return array 승인 결과
     */
    private function approvePc(PersonalPayment $payment, array $callback): array
    {
        $resultCode = (string) ($callback['resultCode'] ?? '');

        if ($resultCode !== '0000') {
            return $this->failure(
                $resultCode !== '' ? $resultCode : 'WINDOW_FAILED',
                (string) ($callback['resultMsg'] ?? __('sirsoft-pay_kginicis::messages.claim.window_failed')),
            );
        }

        $authToken = (string) ($callback['authToken'] ?? '');
        $idcName = (string) ($callback['idc_name'] ?? '');
        $authUrl = (string) ($callback['authUrl'] ?? $callback['checkAckUrl'] ?? '');

        if ($authToken === '' || $idcName === '' || $authUrl === '') {
            return $this->failure('INVALID_CALLBACK', __('sirsoft-pay_kginicis::messages.claim.invalid_callback'));
        }

        $apiService = $this->getApiService();

        if (! $apiService->isValidIdcAuthUrl($idcName, $authUrl)) {
            Log::error('KG Inicis: claim authUrl not in whitelist (possible SSRF attempt)', [
                'payment_number' => $payment->payment_number,
                'idc_name' => $idcName,
                'received' => $authUrl,
            ]);

            return $this->failure('AUTH_URL_INVALID', __('sirsoft-pay_kginicis::messages.claim.auth_url_invalid'));
        }

        $netCancelUrl = $apiService->resolveIdcNetCancelUrl($idcName);

        // 청구액 기준(KRW)을 세울 수 없으면 승인을 부르지 않는다 — 콜백 금액(TotPrice)은 브라우저를
        // 거친 값이라 기준이 될 수 없다(금액은 서명 발급 단계에서 청구액과 대조됐다).
        $expectedAmount = $this->expectedChargeAmount($payment, 'KRW');

        if ($expectedAmount === null) {
            return $this->failure('AMOUNT_MISMATCH', __('sirsoft-pay_kginicis::messages.claim.amount_mismatch'));
        }

        try {
            $pgResponse = $apiService->authorizePayment($authUrl, $authToken);
            $pgResultCode = (string) ($pgResponse['resultCode'] ?? '');

            if ($pgResultCode !== '0000') {
                // 결과 코드가 없는 응답은 거절이 아니라 승인 여부를 모르는 응답이다 — 승인이 남았을 수 있어 되돌린다.
                if ($pgResultCode === '') {
                    $this->sendNetCancelQuietly($apiService, $netCancelUrl, $authToken, $payment);
                }

                return $this->failure(
                    $pgResultCode !== '' ? $pgResultCode : 'AUTHORIZE_FAILED',
                    (string) ($pgResponse['resultMsg'] ?? ''),
                    $this->sanitizePgResponse($pgResponse, self::CLAIM_AUTH_RESPONSE_KEYS),
                );
            }

            // 입금 대기 수단(가상계좌)은 클레임 결제 상태 모델에 대기 상태가 없어 지원하지
            // 않는다 — 발급을 그대로 두면 입금해도 확정할 경로가 없으므로 망취소로 되돌린다.
            // 가상계좌 — 개인결제는 입금 대기를 받는다(발급 정보를 돌려주고 입금은 입금 통보가 반영한다).
            $vbankIssued = ($pgResponse['payMethod'] ?? '') === 'VBank';

            // 승인액은 **응답**의 TotPrice 만 쓴다 — 응답에 없을 때 콜백 TotPrice 로 채우면 브라우저가
            // 보낸 값이 청구액과 대조되어 대조가 항등식이 된다. 응답 금액이 없거나 청구액과 다르거나,
            // 응답 주문번호가 이 결제 건이 아니면 여기서 망취소하고 거절한다.
            $totPrice = $this->responseAmount($pgResponse, ['TotPrice', 'totPrice']);
            $responseMoid = $this->firstFilled($pgResponse, ['MOID', 'moid']);
            $orderIdMismatch = $responseMoid !== null && $responseMoid !== (string) $payment->payment_number;

            if ($orderIdMismatch || $totPrice !== $expectedAmount) {
                Log::error('KG Inicis: claim pc approve response does not match the payment — net cancel', [
                    'payment_number' => $payment->payment_number,
                    'tid' => $pgResponse['tid'] ?? null,
                    'response_moid' => $responseMoid,
                    'response_tot_price' => $totPrice,
                    'expected' => $expectedAmount,
                ]);
                $this->sendNetCancelQuietly($apiService, $netCancelUrl, $authToken, $payment);

                return $orderIdMismatch
                    ? $this->failure('ORDER_ID_MISMATCH', __('sirsoft-pay_kginicis::messages.claim.order_id_mismatch'), $this->sanitizePgResponse($pgResponse, self::CLAIM_AUTH_RESPONSE_KEYS))
                    : $this->failure('AMOUNT_MISMATCH', __('sirsoft-pay_kginicis::messages.claim.amount_mismatch'), $this->sanitizePgResponse($pgResponse, self::CLAIM_AUTH_RESPONSE_KEYS));
            }

            Log::info('KG Inicis: claim payment approved (pc)', [
                'payment_number' => $payment->payment_number,
                'tid' => $pgResponse['tid'] ?? null,
                'tot_price' => $totPrice,
            ]);

            return [
                'handled' => true,
                'success' => true,
                'status' => ($vbankIssued ?? false) ? 'waiting_deposit' : 'paid',
                'vbank' => ($vbankIssued ?? false) ? $this->vbankInfo($pgResponse ?? []) : null,
                'approval_number' => isset($pgResponse) ? $this->firstFilled($pgResponse, ['applNum', 'P_AUTH_NO']) : null,
                // 영수증 — 사용자 영수증 컨트롤러와 같은 이니시스 매출전표 주소(거래번호 기준)
                'receipt_url' => isset($pgResponse) && ($receiptTid = $this->firstFilled($pgResponse, ['tid', 'P_TID'])) !== null
                    ? 'https://iniweb.inicis.com/DefaultWebApp/mall/cr/cm/mCmReceipt_head.jsp?noTid='.rawurlencode($receiptTid).'&noMethod=1'
                    : null,
                'transaction_id' => (string) ($pgResponse['tid'] ?? '') ?: null,
                // 결제 통화 최소 화폐단위 정수 — 위에서 청구액과 같음을 확인한 응답 금액이다.
                // 모듈이 스냅샷 환산 청구액과 한 번 더 정수 비교한다.
                'paid_amount' => $totPrice,
                // 결제창이 스스로 발급한 현금영수증 — 기록만 한다(이 플러그인이 다시 발급하지 않는다).
                'cash_receipt' => $this->windowIssuedCashReceipt($pgResponse),
                'raw_response' => $this->sanitizePgResponse($pgResponse, self::CLAIM_AUTH_RESPONSE_KEYS),
                'error_code' => null,
                'error_message' => null,
            ];
        } catch (\Exception $e) {
            // 승인 상태를 알 수 없다 — 망취소로 잔존 승인을 해제한다 (미승인이면 무해).
            $this->sendNetCancelQuietly($apiService, $netCancelUrl, $authToken, $payment);

            Log::error('KG Inicis: claim payment authorize exception (pc)', [
                'payment_number' => $payment->payment_number,
                'error' => $e->getMessage(),
            ]);

            return $this->failure('PG_API_ERROR', $e->getMessage());
        }
    }

    /**
     * PC 결제창이 스스로 발급한 현금영수증 정보를 승인 응답에서 꺼냅니다. (기록용)
     *
     * 실시간 계좌이체 결제창에서 구매자가 현금영수증을 신청하면 KG이니시스가 승인과 함께 발급하고 승인 응답에
     * `CSHR_ResultCode`(발급 결과)·`CSHR_Type`(0 소득공제 / 1 지출증빙)을 싣는다. 발급 성공(`0000`)일 때만 돌려준다.
     *
     * @param  array  $pgResponse  승인 응답
     * @return array{issued_by_pg: true, provider: string, result_code: string, type: string|null}|null 발급 정보 (type 은 이커머스 CashReceiptType 값 income·expense, 없으면 null)
     */
    private function windowIssuedCashReceipt(array $pgResponse): ?array
    {
        $code = trim((string) ($pgResponse['CSHR_ResultCode'] ?? ''));

        if ($code !== '0000') {
            return null;
        }

        $type = trim((string) ($pgResponse['CSHR_Type'] ?? ''));

        return [
            'issued_by_pg' => true,
            'provider' => self::PG_PROVIDER_ID,
            'result_code' => $code,
            'type' => match ($type) {
                '0' => 'income',
                '1' => 'expense',
                default => null,
            },
        ];
    }

    /**
     * INIpay PRO 승인을 처리합니다. (P_IDCNAME 호스트의 payAppl.ini POST)
     *
     * 승인 뒤 되돌림은 망취소를 먼저 시도하고, 승인 거래번호 기준 1분이 지나 실패하면 취소 API 로 넘어간다.
     * 이미 확정된 결제 건은 모듈이 이 필터를 부르기 전에 끝내므로 재전송으로 망취소가 나가지 않는다.
     *
     * @param  PersonalPayment  $payment  결제 건
     * @param  array  $callback  PRO 콜백 파라미터
     * @return array 승인 결과
     */
    private function approvePro(PersonalPayment $payment, array $callback): array
    {
        $pStatus = (string) ($callback['P_STATUS'] ?? '00');

        if ($pStatus !== '00') {
            return $this->failure(
                $pStatus !== '' ? $pStatus : 'WINDOW_FAILED',
                (string) ($callback['P_RMESG'] ?? __('sirsoft-pay_kginicis::messages.claim.window_failed')),
            );
        }

        $authTid = (string) $callback['P_AUTH_TID'];
        $idcName = (string) ($callback['P_IDCNAME'] ?? '');

        if ($idcName === '') {
            return $this->failure('INVALID_CALLBACK', __('sirsoft-pay_kginicis::messages.claim.invalid_callback'));
        }

        $apiService = $this->getApiService();

        if (! $apiService->isValidProIdc($idcName)) {
            Log::error('KG Inicis: claim P_IDCNAME not in whitelist (possible SSRF attempt)', [
                'payment_number' => $payment->payment_number,
                'idc_name' => $idcName,
            ]);

            return $this->failure('AUTH_URL_INVALID', __('sirsoft-pay_kginicis::messages.claim.auth_url_invalid'));
        }

        $expectedAmount = $this->expectedChargeAmount($payment, 'KRW');

        if ($expectedAmount === null) {
            return $this->failure('AMOUNT_MISMATCH', __('sirsoft-pay_kginicis::messages.claim.amount_mismatch'));
        }

        $void = function (string $tid) use ($apiService, $idcName, $authTid, $expectedAmount, $payment): void {
            $cancelled = $apiService->sendProNetCancel(
                $idcName,
                $authTid,
                $expectedAmount,
                (string) $payment->payment_number,
                __('sirsoft-pay_kginicis::messages.claim.compensation_cancel_reason'),
            );

            if ($cancelled) {
                return;
            }

            $this->cancelMobileApprovalQuietly($apiService, $tid, $payment);

            // 거래번호가 없으면 취소 API 도 못 부른다 — 승인이 남았는지 운영자가 확인해야 한다.
            if ($tid === '') {
                Log::error('KG Inicis: claim approval could not be reverted — MANUAL CANCEL REQUIRED', [
                    'payment_number' => $payment->payment_number,
                    'auth_tid' => $authTid,
                ]);
            }
        };

        try {
            $pgResponse = ProApprovalResponse::normalize(
                $apiService->authorizeProPayment($idcName, $authTid, $expectedAmount)
            );
            $resultStatus = (string) ($pgResponse['P_STATUS'] ?? '');
            $sanitized = $this->sanitizePgResponse($pgResponse, self::CLAIM_AUTH_RESPONSE_KEYS);
            $tid = (string) ($pgResponse['P_TID'] ?? '');

            if ($resultStatus !== '00') {
                // 상태가 없는 응답은 거절이 아니라 승인 여부를 모르는 응답이다 — 승인이 남았을 수 있어 되돌린다.
                if ($resultStatus === '') {
                    $void($tid);
                }

                return $this->failure(
                    $resultStatus !== '' ? $resultStatus : 'AUTHORIZE_FAILED',
                    (string) ($pgResponse['P_RMESG1'] ?? ''),
                    $sanitized,
                );
            }

            // 가상계좌 — 개인결제는 입금 대기를 받는다(발급 정보를 돌려주고 입금은 입금 통보가 반영한다).
            $vbankIssued = strcasecmp((string) ($pgResponse['P_TYPE'] ?? ''), 'VBank') === 0;

            $amount = $this->responseAmount($pgResponse, ['P_AMT']);
            $orderIdMismatch = $this->firstFilled($pgResponse, ['P_OID']) !== (string) $payment->payment_number;

            if ($tid === '' || $orderIdMismatch || $amount !== $expectedAmount) {
                Log::error('KG Inicis: claim PRO approve response does not match the payment — cancelling', [
                    'payment_number' => $payment->payment_number,
                    'tid' => $tid,
                    'response_amount' => $amount,
                    'expected' => $expectedAmount,
                ]);
                $void($tid);

                return $orderIdMismatch
                    ? $this->failure('ORDER_ID_MISMATCH', __('sirsoft-pay_kginicis::messages.claim.order_id_mismatch'), $sanitized)
                    : $this->failure('AMOUNT_MISMATCH', __('sirsoft-pay_kginicis::messages.claim.amount_mismatch'), $sanitized);
            }

            Log::info('KG Inicis: claim payment approved (PRO)', [
                'payment_number' => $payment->payment_number,
                'tid' => $tid,
                'amount' => $amount,
            ]);

            return [
                'handled' => true,
                'success' => true,
                'status' => ($vbankIssued ?? false) ? 'waiting_deposit' : 'paid',
                'vbank' => ($vbankIssued ?? false) ? $this->vbankInfo($pgResponse ?? []) : null,
                'approval_number' => isset($pgResponse) ? $this->firstFilled($pgResponse, ['applNum', 'P_AUTH_NO']) : null,
                // 영수증 — 사용자 영수증 컨트롤러와 같은 이니시스 매출전표 주소(거래번호 기준)
                'receipt_url' => isset($pgResponse) && ($receiptTid = $this->firstFilled($pgResponse, ['tid', 'P_TID'])) !== null
                    ? 'https://iniweb.inicis.com/DefaultWebApp/mall/cr/cm/mCmReceipt_head.jsp?noTid='.rawurlencode($receiptTid).'&noMethod=1'
                    : null,
                'transaction_id' => $tid,
                'paid_amount' => $amount,
                'raw_response' => $sanitized,
                'error_code' => null,
                'error_message' => null,
            ];
        } catch (\Exception $e) {
            // 승인 응답을 받지 못했어도 PG 에서는 승인됐을 수 있다 — 인증 거래번호로 되돌린다.
            $void('');

            Log::error('KG Inicis: claim payment authorize exception (PRO)', [
                'payment_number' => $payment->payment_number,
                'error' => $e->getMessage(),
            ]);

            return $this->failure('PG_API_ERROR', $e->getMessage());
        }
    }

    /**
     * 모바일 표준결제 승인을 처리합니다. (P_REQ_URL POST)
     *
     * @param  PersonalPayment  $payment  결제 건
     * @param  array  $callback  모바일 콜백 파라미터
     * @return array 승인 결과
     */
    private function approveMobile(PersonalPayment $payment, array $callback): array
    {
        $pStatus = (string) ($callback['P_STATUS'] ?? '00');

        if ($pStatus !== '00') {
            return $this->failure(
                $pStatus !== '' ? $pStatus : 'WINDOW_FAILED',
                (string) ($callback['P_RMESG1'] ?? __('sirsoft-pay_kginicis::messages.claim.window_failed')),
            );
        }

        $pTid = (string) ($callback['P_TID'] ?? '');
        $idcName = (string) ($callback['idc_name'] ?? '');
        $reqUrl = (string) ($callback['P_REQ_URL'] ?? '');

        if ($pTid === '' || $idcName === '' || $reqUrl === '') {
            return $this->failure('INVALID_CALLBACK', __('sirsoft-pay_kginicis::messages.claim.invalid_callback'));
        }

        $apiService = $this->getApiService();

        if (! $apiService->isValidIdcAuthUrl($idcName, $reqUrl)) {
            Log::error('KG Inicis: claim P_REQ_URL not in whitelist (possible SSRF attempt)', [
                'payment_number' => $payment->payment_number,
                'idc_name' => $idcName,
                'received' => $reqUrl,
            ]);

            return $this->failure('AUTH_URL_INVALID', __('sirsoft-pay_kginicis::messages.claim.auth_url_invalid'));
        }

        $expectedAmount = $this->expectedChargeAmount($payment, 'KRW');

        if ($expectedAmount === null) {
            return $this->failure('AMOUNT_MISMATCH', __('sirsoft-pay_kginicis::messages.claim.amount_mismatch'));
        }

        try {
            $pgResponse = $apiService->authorizeMobilePayment($reqUrl, $pTid);
            $resultStatus = (string) ($pgResponse['P_STATUS'] ?? '');

            if ($resultStatus !== '00') {
                return $this->failure(
                    $resultStatus !== '' ? $resultStatus : 'AUTHORIZE_FAILED',
                    (string) ($pgResponse['P_RMESG1'] ?? ''),
                    $this->sanitizePgResponse($pgResponse, self::CLAIM_AUTH_RESPONSE_KEYS),
                );
            }

            $tid = (string) ($pgResponse['P_TID'] ?? $pTid);

            // 가상계좌 — 개인결제는 입금 대기를 받는다(발급 정보를 돌려주고 입금은 입금 통보가 반영한다).
            $vbankIssued = strcasecmp((string) ($pgResponse['P_TYPE'] ?? ''), 'VBank') === 0;

            // 승인액은 응답의 P_AMT 만 쓴다. 없거나 청구액과 다르거나, 응답 주문번호(P_OID)가 이 결제
            // 건이 아니면 여기서 취소 API 로 되돌리고 거절한다(모바일 경로에는 망취소 URL 이 없다).
            $amount = $this->responseAmount($pgResponse, ['P_AMT']);
            $responseOid = $this->firstFilled($pgResponse, ['P_OID']);
            $orderIdMismatch = $responseOid !== null && $responseOid !== (string) $payment->payment_number;

            if ($orderIdMismatch || $amount !== $expectedAmount) {
                Log::error('KG Inicis: claim mobile approve response does not match the payment — cancelling', [
                    'payment_number' => $payment->payment_number,
                    'tid' => $tid,
                    'response_oid' => $responseOid,
                    'response_amount' => $amount,
                    'expected' => $expectedAmount,
                ]);
                $this->cancelMobileApprovalQuietly($apiService, $tid, $payment);

                return $orderIdMismatch
                    ? $this->failure('ORDER_ID_MISMATCH', __('sirsoft-pay_kginicis::messages.claim.order_id_mismatch'), $this->sanitizePgResponse($pgResponse, self::CLAIM_AUTH_RESPONSE_KEYS))
                    : $this->failure('AMOUNT_MISMATCH', __('sirsoft-pay_kginicis::messages.claim.amount_mismatch'), $this->sanitizePgResponse($pgResponse, self::CLAIM_AUTH_RESPONSE_KEYS));
            }

            Log::info('KG Inicis: claim payment approved (mobile)', [
                'payment_number' => $payment->payment_number,
                'tid' => $tid,
                'amount' => $amount,
            ]);

            return [
                'handled' => true,
                'success' => true,
                'status' => ($vbankIssued ?? false) ? 'waiting_deposit' : 'paid',
                'vbank' => ($vbankIssued ?? false) ? $this->vbankInfo($pgResponse ?? []) : null,
                'approval_number' => isset($pgResponse) ? $this->firstFilled($pgResponse, ['applNum', 'P_AUTH_NO']) : null,
                // 영수증 — 사용자 영수증 컨트롤러와 같은 이니시스 매출전표 주소(거래번호 기준)
                'receipt_url' => isset($pgResponse) && ($receiptTid = $this->firstFilled($pgResponse, ['tid', 'P_TID'])) !== null
                    ? 'https://iniweb.inicis.com/DefaultWebApp/mall/cr/cm/mCmReceipt_head.jsp?noTid='.rawurlencode($receiptTid).'&noMethod=1'
                    : null,
                'transaction_id' => $tid !== '' ? $tid : null,
                'paid_amount' => $amount,
                'raw_response' => $this->sanitizePgResponse($pgResponse, self::CLAIM_AUTH_RESPONSE_KEYS),
                'error_code' => null,
                'error_message' => null,
            ];
        } catch (\Exception $e) {
            // 모바일 경로에는 망취소 URL 이 없다 — 승인됐을 수 있는 거래를 취소 API 로 해제한다.
            $this->cancelMobileApprovalQuietly($apiService, $pTid, $payment);

            Log::error('KG Inicis: claim payment authorize exception (mobile)', [
                'payment_number' => $payment->payment_number,
                'error' => $e->getMessage(),
            ]);

            return $this->failure('PG_API_ERROR', $e->getMessage());
        }
    }

    /**
     * 망취소를 조용히 시도합니다. (보상 — 실패해도 흐름은 지속)
     *
     * @param  KgInicisApiService  $apiService  API 서비스
     * @param  string|null  $netCancelUrl  망취소 URL
     * @param  string  $authToken  인증 토큰
     * @param  PersonalPayment  $payment  결제 건 (로그 문맥)
     * @return void 반환값 없음
     */
    private function sendNetCancelQuietly(KgInicisApiService $apiService, ?string $netCancelUrl, string $authToken, PersonalPayment $payment): void
    {
        if (! $netCancelUrl) {
            Log::error('KG Inicis: claim net cancel skipped — no netCancelUrl', [
                'payment_number' => $payment->payment_number,
            ]);

            return;
        }

        $apiService->sendNetCancel($netCancelUrl, $authToken);
    }

    /**
     * 모바일 승인 건을 취소 API 로 조용히 해제합니다. (보상 — 실패해도 흐름은 지속)
     *
     * @param  KgInicisApiService  $apiService  API 서비스
     * @param  string  $tid  거래번호
     * @param  PersonalPayment  $payment  결제 건 (로그 문맥)
     * @return bool 취소 요청이 성공했으면 true
     */
    private function cancelMobileApprovalQuietly(KgInicisApiService $apiService, string $tid, PersonalPayment $payment): bool
    {
        if ($tid === '') {
            return false;
        }

        try {
            $apiService->cancelPayment($tid, 'Card', null, __('sirsoft-pay_kginicis::messages.claim.compensation_cancel_reason'));

            return true;
        } catch (\Exception $e) {
            Log::error('KG Inicis: claim compensation cancel failed — MANUAL CANCEL REQUIRED', [
                'payment_number' => $payment->payment_number,
                'tid' => $tid,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * 모듈이 승인 뒤 거절한 개인결제의 KG 승인을 되돌립니다. (`personal_payment.void_approval` 필터)
     *
     * 이 리스너가 승인 응답을 먼저 대조하므로 보통은 불리지 않는다 — 모듈 쪽 대조가 따로 거절한
     * 때의 보상이다. 승인이 이미 확정됐으므로 망취소가 아니라 거래번호 기준으로 되돌린다 —
     * CBT(엔화)는 CBT 환불 API, 국내 표준결제(PC·모바일)는 취소 API(INIAPI).
     *
     * @param  array  $result  보상 결과 (기본값)
     * @param  PersonalPayment  $payment  거절된 결제 건
     * @param  PersonalPaymentTransaction  $transaction  거절된 승인 시도 행
     * @param  array  $callback  승인 때 받은 콜백 파라미터 (경로 판별용)
     * @param  array  $approveResult  승인 필터 결과 (transaction_id 등)
     * @return array 보상 결과 {handled, success, error_code, error_message}
     */
    public function voidApproval(array $result, PersonalPayment $payment, PersonalPaymentTransaction $transaction, array $callback, array $approveResult): array
    {
        if ($transaction->pg_provider !== self::PG_PROVIDER_ID) {
            return $result;
        }

        $this->transaction = $transaction;

        $tid = (string) ($approveResult['transaction_id'] ?? '');

        if ($tid === '') {
            Log::error('KG Inicis: claim approval void skipped — no tid (MANUAL CANCEL REQUIRED)', [
                'payment_number' => $payment->payment_number,
            ]);

            return ['handled' => true, 'success' => false, 'error_code' => 'MISSING_TID', 'error_message' => null];
        }

        $apiService = $this->getApiService();
        // 개인결제는 CBT 를 받지 않으므로(processApprove 가 먼저 거절) 국내 승인 취소만 있다.
        $reverted = $this->cancelMobileApprovalQuietly($apiService, $tid, $payment);

        return [
            'handled' => true,
            'success' => $reverted,
            'error_code' => $reverted ? null : 'PG_API_ERROR',
            'error_message' => null,
        ];
    }

    /**
     * 가상계좌 발급 응답에서 계좌 정보를 꺼냅니다. (PC: VACT_*, 모바일·PRO: P_VACT_*)
     *
     * @param  array  $pgResponse  승인 응답
     * @return array{bank_name: string, account_number: string, account_holder: string, due_at: ?string} 계좌 정보
     */
    private function vbankInfo(array $pgResponse): array
    {
        $date = $this->firstFilled($pgResponse, ['VACT_Date', 'P_VACT_DATE']);
        $time = $this->firstFilled($pgResponse, ['VACT_Time', 'P_VACT_TIME']) ?? '235959';
        $due = null;

        if ($date !== null && preg_match('/^\d{8}$/', $date) === 1) {
            try {
                // 이니시스는 한국 시각으로 준다 — UTC 로 바꿔 넘긴다.
                $due = Carbon::createFromFormat('YmdHis', $date.str_pad(preg_replace('/\D/', '', $time) ?? '', 6, '0'), 'Asia/Seoul')->utc()->toIso8601String();
            } catch (\Throwable) {
                $due = null;
            }
        }

        return [
            'bank_name' => (string) ($this->firstFilled($pgResponse, ['vactBankName', 'VACT_BankName', 'P_FN_NM', 'VACT_BankCode', 'P_VACT_BANK_CODE']) ?? ''),
            'account_number' => (string) ($this->firstFilled($pgResponse, ['VACT_Num', 'P_VACT_NUM']) ?? ''),
            'account_holder' => (string) ($this->firstFilled($pgResponse, ['VACT_Name', 'P_VACT_NAME']) ?? ''),
            'due_at' => $due,
        ];
    }

    /**
     * 실패 반환값을 조립합니다.
     *
     * @param  string  $code  실패 코드
     * @param  string|null  $message  실패 사유 (관리자 진단용)
     * @param  array|null  $rawResponse  PG 응답 (화이트리스트 통과분)
     * @return array 실패 결과
     */
    private function failure(string $code, ?string $message, ?array $rawResponse = null): array
    {
        return [
            'handled' => true,
            'success' => false,
            'transaction_id' => null,
            'paid_amount' => null,
            'raw_response' => $rawResponse,
            'error_code' => $code,
            'error_message' => $message !== '' ? $message : null,
        ];
    }

    /**
     * API 서비스 인스턴스를 가져옵니다.
     *
     * @return KgInicisApiService API 서비스
     */
    protected function getApiService(): KgInicisApiService
    {
        return app(KgInicisApiService::class);
    }
}
