<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PersonalPaymentLookup;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\PayNhnkcp\Concerns\BindsMobileVbankSession;
use Plugins\Sirsoft\PayNhnkcp\Concerns\ReadsKcpApprovedAmount;
use Plugins\Sirsoft\PayNhnkcp\Concerns\SanitizesPgResponse;
use Plugins\Sirsoft\PayNhnkcp\Services\NhnKcpApiService;
use Plugins\Sirsoft\PayNhnkcp\Support\KcpPayType;

/**
 * 개인결제(PP) 승인 리스너
 *
 * [개인결제] 클레임 추가결제 승인 리스너와 같은 승인 본문을 개인결제(PP)에 쓴다 — 다른 점은 가상계좌를 받는 것(입금 대기 결과)
 * 과 청구액이 시도별(마일리지를 뺀 몫)이라는 것이다.
 *
 * 이커머스 모듈의 `personal_payment.approve` 필터를 구독해 NHN KCP CLI 승인으로
 * 클레임 결제 건(CP 채번)을 승인합니다. 계약은 이커머스 모듈
 * `modules/_bundled/sirsoft-ecommerce/docs/api/personal-payments.md` "결제 플러그인 연동 계약" 절이 단일 출처입니다.
 *
 * KCP 는 PC/모바일 모두 같은 콜백(enc_data + enc_info)으로 돌아오므로 승인 경로는 하나다.
 * KCP 는 KRW 전용이라 결제 통화가 KRW 가 아니면 승인 없이 거절한다.
 */
class PersonalPaymentApproveListener implements HookListenerInterface
{
    use BindsMobileVbankSession;
    use ReadsKcpApprovedAmount;
    use SanitizesPgResponse;

    private const PG_PROVIDER_ID = 'nhnkcp';

    private const SUCCESS_RES_CD = '0000';

    /** KCP 가상계좌 발급 정상 응답 코드 */
    private const VBANK_ISSUED_RES_CD = 'V000';

    /**
     * 클레임 승인 응답 보관 화이트리스트 (주문 승인 응답과 같은 축)
     */
    private const CLAIM_AUTH_RESPONSE_KEYS = [
        'res_cd',
        'res_msg',
        'tno',
        'ordr_idxx',
        'good_mny',
        'amount',
        'use_pay_method',
        'app_time',
        'app_no',
        'card_cd',
        'card_name',
        'quota',
        'noinf',
        'escw_yn',
        'bank_code',
        'bank_name',
        'cash_yn',
        'receipt_no',
    ];

    /**
     * @param  PersonalPaymentLookup  $personalPayments  이커머스 개인결제 계약 (시도별 청구액)
     */
    public function __construct(
        private readonly PersonalPaymentLookup $personalPayments,
    ) {}

    /** 이번 승인 시도 (필터 인자) */
    private ?PersonalPaymentTransaction $transaction = null;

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
     * @param  array  $callback  PG 콜백 파라미터 (res_cd, enc_data, enc_info, good_mny, cust_ip)
     * @return array 승인 결과 {handled, success, transaction_id, paid_amount, raw_response, error_code, error_message}
     */
    public function processApprove(array $result, PersonalPayment $payment, PersonalPaymentTransaction $transaction, array $callback): array
    {
        if ($transaction->pg_provider !== self::PG_PROVIDER_ID) {
            return $result;
        }

        $this->transaction = $transaction;

        $resCd = (string) ($callback['res_cd'] ?? '');

        if ($resCd !== self::SUCCESS_RES_CD) {
            return $this->failure(
                $resCd !== '' ? $resCd : 'WINDOW_FAILED',
                (string) ($callback['res_msg'] ?? __('sirsoft-pay_nhnkcp::messages.claim.window_failed')),
            );
        }

        $encData = (string) ($callback['enc_data'] ?? '');
        $encInfo = (string) ($callback['enc_info'] ?? '');

        // 모바일(SmartPhone Pay) 가상계좌는 enc_data 없이 발급 결과를 평문으로 돌려준다 — 아래 모바일 분기가 받는다.
        $isMobileVbank = ($encData === '' || $encInfo === '') && $this->transaction?->payment_method === 'vbank';

        if (! $isMobileVbank && ($encData === '' || $encInfo === '')) {
            return $this->failure('INVALID_CALLBACK', __('sirsoft-pay_nhnkcp::messages.claim.invalid_callback'));
        }

        // KCP 는 KRW 전용 — 승인 호출 전에 결제 통화를 확인한다 (주문 경로의 isKrwOrder 대응).
        // 청구액은 이커머스 계약이 훅이 넘긴 결제 건(잠긴 행 그대로)으로 계산한다.
        $charge = $this->personalPayments->resolvePersonalPaymentCharge($payment, $this->transaction);

        if ($charge === null || strtoupper($charge->currency) !== 'KRW') {
            return $this->failure('CURRENCY_NOT_SUPPORTED', __('sirsoft-pay_nhnkcp::messages.claim.currency_not_supported'));
        }

        // 개인결제는 가상계좌를 받는다 — 승인 뒤 KCP 응답이 가상계좌면 입금 대기로 돌려준다(입금은 공통 통보가 반영한다).

        // 결제창 금액(good_mny)을 **승인 호출 전에** 청구액과 대조한다. 결제창을 연 사이 청구액이
        // 바뀌면(신청서 수정·관리자 재산정) 낡은 창의 금액이 들어온다 — 그대로 승인하면 모듈이 승인
        // **뒤**에 금액 불일치로 거절하고, 그 거절의 보상(취소)은 서버 콜백 경로에만 있어 클라이언트
        // 승인 API 경로에서는 청구된 채 남는다(validate 07 8). 이 값은 브라우저가 보낸 것이라
        // **거절 쪽으로만** 쓴다 — 통과 근거는 승인 요청의 ordr_mony 와 승인 뒤 KCP 응답 금액이다.
        $expectedAmount = $charge->minorUnitAmount;
        $callbackAmount = is_numeric($callback['good_mny'] ?? null) ? (int) $callback['good_mny'] : null;

        if ($callbackAmount !== $expectedAmount) {
            Log::warning('KCP: claim approve amount mismatch before approval', [
                'payment_number' => $payment->payment_number,
                'callback_good_mny' => $callback['good_mny'] ?? null,
                'expected' => $expectedAmount,
            ]);

            return $this->failure('AMOUNT_MISMATCH', __('sirsoft-pay_nhnkcp::messages.claim.amount_mismatch'));
        }

        if ($isMobileVbank) {
            return $this->mobileVbankIssued($payment, $callback, $expectedAmount);
        }

        $apiService = $this->getApiService();

        try {
            // 청구액을 ordr_mony 로 실어 KCP 가 결제창 금액과 다르면 승인 자체를 거절하게 한다.
            // 에스크로 결제창은 에스크로 site_cd 로 인증한다 — 승인과 환급 메타 모두 그 site_cd(설정에 있는 값일 때만)
            $approvalSiteCd = $apiService->resolveApprovalSiteCd((string) ($callback['site_cd'] ?? ''));

            $pgResponse = $apiService->approvePayment(
                $encData,
                $encInfo,
                $payment->payment_number,
                (string) ($callback['cust_ip'] ?? '127.0.0.1'),
                $expectedAmount,
                (string) ($callback['tran_cd'] ?? ''),
                // REST 승인의 pay_type 근거는 결제 건에 저장된 결제수단이다 — 콜백의 use_pay_method 는 쓰지 않는다.
                (string) $this->transaction?->payment_method,
                // 에스크로 결제창은 에스크로 site_cd 로 인증한다 — 승인도 그 site_cd 로(설정에 있는 값일 때만)
                (string) ($callback['site_cd'] ?? ''),
            );

            $pgResCd = (string) ($pgResponse['res_cd'] ?? '');

            // 가상계좌 발급의 정상 응답 코드는 0000 이 아니라 V000 이다(주문 발급 경로와 같은 판정) —
            // 그 코드는 가상계좌 결제수단 응답에 은행명·계좌번호가 함께 실린 경우에만 발급 성공으로 본다.
            $vbankIssuedOk = $pgResCd === self::VBANK_ISSUED_RES_CD
                && $this->isVirtualAccountMethod((string) ($pgResponse['use_pay_method'] ?? ($pgResponse['pay_method'] ?? '')))
                && trim((string) ($pgResponse['bankname'] ?? $pgResponse['bank_name'] ?? '')) !== ''
                && trim((string) ($pgResponse['account'] ?? '')) !== '';

            if ($pgResCd !== self::SUCCESS_RES_CD && ! $vbankIssuedOk) {
                return $this->failure(
                    $pgResCd !== '' ? $pgResCd : 'AUTHORIZE_FAILED',
                    (string) ($pgResponse['res_msg'] ?? ''),
                    $this->claimRawResponse($apiService, $pgResponse, $approvalSiteCd),
                );
            }

            // 거래번호는 PG 승인 응답의 값만 쓴다 — 브라우저 콜백의 tno 로 대신 채우지 않는다.
            $tno = trim((string) ($pgResponse['tno'] ?? ''));

            if ($tno === '') {
                // 승인 성공 응답에 거래번호가 없으면 취소할 거래를 특정할 수 없다. 확정하지 않고
                // 거절하며, PG 관리자에서 대사하도록 로그를 남긴다.
                Log::error('KCP: claim approve succeeded without tno — MANUAL CANCEL REQUIRED', [
                    'payment_number' => $payment->payment_number,
                    'res_cd' => $pgResCd,
                ]);

                return $this->failure(
                    'MISSING_TNO',
                    __('sirsoft-pay_nhnkcp::messages.errors.payment_failed'),
                    $this->claimRawResponse($apiService, $pgResponse, $approvalSiteCd),
                );
            }

            // 가상계좌 발급 — 입금 대기로 돌려준다(입금 통보가 결제 완료를 반영한다).
            $vbankIssued = $this->isVirtualAccountMethod((string) ($pgResponse['use_pay_method'] ?? ($pgResponse['pay_method'] ?? '')));

            // 대조 금액은 KCP 응답 금액(amount)만 근거로 삼는다. 청구액과 다르거나 응답에 금액이
            // 없으면(비었거나 숫자가 아니거나 0 이하) 승인분을 **여기서** 취소하고 거절한다 — 모듈 쪽
            // 대조의 거절은 보상이 서버 콜백 경로에만 있다. 브라우저 콜백의 good_mny 는 결제창 금액을
            // 바꾼 요청이 청구액으로 맞춰 보낼 수 있으므로 대체값으로 쓰지 않는다.
            $responseMny = $this->kcpApprovedAmount($pgResponse);

            if ($responseMny !== $expectedAmount) {
                Log::error('KCP: claim approve response amount does not match the charge — cancelling', [
                    'payment_number' => $payment->payment_number,
                    'tno' => $tno,
                    'response_amount' => $responseMny,
                    'expected' => $expectedAmount,
                ]);

                $this->cancelApprovedQuietly(
                    $apiService,
                    $tno,
                    $payment,
                    $responseMny ?? $expectedAmount,
                    __('sirsoft-pay_nhnkcp::messages.claim.compensation_cancel_reason'),
                );

                return $this->failure(
                    'AMOUNT_MISMATCH',
                    __('sirsoft-pay_nhnkcp::messages.claim.amount_mismatch'),
                    $this->claimRawResponse($apiService, $pgResponse, $approvalSiteCd),
                );
            }

            Log::info('KCP: claim payment approved', [
                'payment_number' => $payment->payment_number,
                'tno' => $tno,
                'amount' => $responseMny,
            ]);

            return [
                'handled' => true,
                'success' => true,
                'status' => ($vbankIssued ?? false) ? 'waiting_deposit' : 'paid',
                'vbank' => ($vbankIssued ?? false) ? [
                    'bank_name' => (string) ($pgResponse['bankname'] ?? $pgResponse['bank_name'] ?? $pgResponse['bankcode'] ?? ''),
                    'account_number' => (string) ($pgResponse['account'] ?? ''),
                    'account_holder' => (string) ($pgResponse['depositor'] ?? ''),
                    'due_at' => $this->kcpDueAt((string) ($pgResponse['va_date'] ?? '')),
                ] : null,
                'approval_number' => $pgResponse['app_no'] ?? null,
                // 영수증 — 사용자 영수증 컨트롤러와 같은 KCP 매출전표 주소(카드 승인일 때)
                'receipt_url' => ($vbankIssued ?? false) || ($this->transaction?->payment_method ?? '') !== 'card' ? null
                    : ($apiService->isTestMode() ? 'https://testadmin8.kcp.co.kr' : 'https://admin8.kcp.co.kr').'/assist/bill.BillActionNew.do?cmd=card_bill&tno='.rawurlencode($tno).'&order_no='.rawurlencode((string) $payment->payment_number).'&trade_mony='.(int) $responseMny,
                'card_name' => $pgResponse['card_name'] ?? null,
                'transaction_id' => $tno,
                // KCP 응답 금액(= 청구액) — 모듈이 스냅샷 환산 청구액과 한 번 더 정수 비교한다.
                'paid_amount' => $responseMny,
                'raw_response' => $this->claimRawResponse($apiService, $pgResponse, $approvalSiteCd),
                'error_code' => null,
                'error_message' => null,
            ];
        } catch (\Exception $e) {
            Log::error('KCP: claim payment approve failed', [
                'payment_number' => $payment->payment_number,
                'error' => $e->getMessage(),
            ]);

            return $this->failure('PG_API_ERROR', $e->getMessage());
        }
    }

    /**
     * 모바일 가상계좌 발급 콜백을 입금 대기 결과로 돌려줍니다. (서버 승인 호출이 없는 KCP 모바일 경로)
     *
     * 계좌 정보의 출처가 브라우저 평문뿐이라, 승인키 발급 때 서버가 이 결제번호로 만든 1회용 nonce 가 `param_opt_2` 로
     * 되돌아와야만 받는다(주문 경로 `handleVbankIssued` 의 모바일 분기와 같은 판정). 입금 반영은 IP 를 가려 받는 KCP 서버
     * 통보가 발급 거래번호·금액을 대조해 한다.
     *
     * @param  PersonalPayment  $payment  잠긴 개인결제
     * @param  array  $callback  PG 콜백 파라미터
     * @param  int  $expectedAmount  이 시도의 PG 청구액(최소 단위)
     * @return array 승인 결과
     */
    private function mobileVbankIssued(PersonalPayment $payment, array $callback, int $expectedAmount): array
    {
        if (! $this->personalMobileVbankStateMatches((string) $payment->payment_number, $callback['param_opt_2'] ?? null)) {
            Log::warning('KCP: personal payment mobile vbank callback rejected — session state mismatch', [
                'payment_number' => $payment->payment_number,
                'has_echoed_state' => ($callback['param_opt_2'] ?? '') !== '',
            ]);

            return $this->failure('vbank_session_mismatch', __('sirsoft-pay_nhnkcp::messages.errors.payment_failed'));
        }

        $tno = trim((string) ($callback['tno'] ?? ''));
        $bankName = trim((string) ($callback['bankname'] ?? $callback['bank_name'] ?? ''));
        $account = trim((string) ($callback['account'] ?? ''));

        if ($tno === '' || $bankName === '' || $account === '') {
            return $this->failure('vbank_issuance_incomplete', __('sirsoft-pay_nhnkcp::messages.errors.vbank_issuance_incomplete'));
        }

        return [
            'handled' => true,
            'success' => true,
            'status' => 'waiting_deposit',
            'vbank' => [
                'bank_name' => $bankName,
                'account_number' => $account,
                'account_holder' => (string) ($callback['depositor'] ?? $callback['account_holder'] ?? ''),
                'due_at' => $this->kcpDueAt((string) ($callback['va_date'] ?? $callback['vnbank_expire_date'] ?? '')),
            ],
            'approval_number' => null,
            'receipt_url' => null,
            'card_name' => null,
            'transaction_id' => $tno,
            'paid_amount' => $expectedAmount,
            'raw_response' => null,
            'error_code' => null,
            'error_message' => null,
        ];
    }

    /**
     * KCP 결제수단 값이 가상계좌인지 판정합니다. (문자 코드 VCNT · 12자리 코드 001000000000 · REST 승인 응답 PAVC)
     *
     * @param  string  $method  결제수단 값
     * @return bool 가상계좌이면 true
     */
    private function isVirtualAccountMethod(string $method): bool
    {
        $method = strtoupper(trim($method));

        return in_array($method, ['VCNT', '001000000000', KcpPayType::VBANK], true);
    }

    /**
     * 승인으로 발급된 가상계좌를 조용히 취소합니다. (보상 — 실패해도 흐름은 지속)
     *
     * @param  NhnKcpApiService  $apiService  API 서비스
     * @param  string  $tno  KCP 거래번호
     * @param  PersonalPayment  $payment  결제 건 (로그 문맥)
     * @return void 반환값 없음
     */
    private function cancelIssuedQuietly(NhnKcpApiService $apiService, string $tno, PersonalPayment $payment): void
    {
        $charge = $this->personalPayments->resolvePersonalPaymentCharge($payment, $this->transaction);

        $this->cancelApprovedQuietly(
            $apiService,
            $tno,
            $payment,
            (int) ($charge?->minorUnitAmount ?? round((float) $payment->amount)),
            __('sirsoft-pay_nhnkcp::messages.claim.deposit_not_supported'),
        );
    }

    /**
     * 확정된 승인(또는 발급)을 조용히 취소합니다. (보상 — 실패해도 흐름은 지속, 수동 취소용 로그를 남긴다)
     *
     * @param  NhnKcpApiService  $apiService  API 서비스
     * @param  string  $tno  KCP 거래번호
     * @param  PersonalPayment  $payment  결제 건 (주문번호 자리·로그 문맥)
     * @param  int  $cancelAmount  취소 금액 (승인된 금액)
     * @param  string  $reason  취소 사유
     * @return bool KCP 가 취소를 받아들였으면(res_cd 0000) true
     */
    private function cancelApprovedQuietly(
        NhnKcpApiService $apiService,
        string $tno,
        PersonalPayment $payment,
        int $cancelAmount,
        string $reason,
    ): bool {
        if ($tno === '') {
            Log::error('KCP: claim compensation cancel skipped — no tno (MANUAL CANCEL REQUIRED)', [
                'payment_number' => $payment->payment_number,
            ]);

            return false;
        }

        try {
            $response = $apiService->cancelPayment($tno, (string) $payment->payment_number, $cancelAmount, $reason);
            $resCd = (string) ($response['res_cd'] ?? '');

            if ($resCd !== self::SUCCESS_RES_CD) {
                Log::error('KCP: claim compensation cancel refused — MANUAL CANCEL REQUIRED', [
                    'payment_number' => $payment->payment_number,
                    'tno' => $tno,
                    'res_cd' => $resCd,
                ]);

                return false;
            }

            return true;
        } catch (\Exception $e) {
            Log::error('KCP: claim compensation cancel failed — MANUAL CANCEL REQUIRED', [
                'payment_number' => $payment->payment_number,
                'tno' => $tno,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * 모듈이 승인 뒤 거절한 개인결제의 KCP 승인을 취소합니다. (`personal_payment.void_approval` 필터)
     *
     * 이 리스너가 승인 전·후로 금액을 먼저 대조하므로 보통은 불리지 않는다 — 모듈 쪽 대조가 따로
     * 거절한 때의 보상이다. 거래번호는 승인 결과의 거래 식별자를, 취소 금액은 승인 결과가 보고한
     * 승인액(없으면 결제 건 청구액)을 쓴다.
     *
     * @param  array  $result  보상 결과 (기본값)
     * @param  PersonalPayment  $payment  거절된 결제 건
     * @param  PersonalPaymentTransaction  $transaction  거절된 승인 시도 행
     * @param  array  $callback  승인 때 받은 콜백 파라미터
     * @param  array  $approveResult  승인 필터 결과 (transaction_id·paid_amount 등)
     * @return array 보상 결과 {handled, success, error_code, error_message}
     */
    public function voidApproval(array $result, PersonalPayment $payment, PersonalPaymentTransaction $transaction, array $callback, array $approveResult): array
    {
        if ($transaction->pg_provider !== self::PG_PROVIDER_ID) {
            return $result;
        }

        $this->transaction = $transaction;

        $tno = (string) ($approveResult['transaction_id'] ?? '');

        if ($tno === '') {
            $tno = (string) ($callback['tno'] ?? '');
        }

        $amount = is_numeric($approveResult['paid_amount'] ?? null) ? (int) $approveResult['paid_amount'] : 0;

        if ($amount <= 0) {
            $charge = $this->personalPayments->resolvePersonalPaymentCharge($payment, $this->transaction);
            $amount = (int) ($charge?->minorUnitAmount ?? round((float) $payment->amount));
        }

        $cancelled = $this->cancelApprovedQuietly(
            $this->getApiService(),
            $tno,
            $payment,
            $amount,
            __('sirsoft-pay_nhnkcp::messages.claim.compensation_cancel_reason'),
        );

        return [
            'handled' => true,
            'success' => $cancelled,
            'error_code' => $cancelled ? null : ($tno === '' ? 'MISSING_TNO' : 'PG_API_ERROR'),
            'error_message' => null,
        ];
    }

    /**
     * 보관용 응답을 조립합니다. (화이트리스트 + 환급 시 자격증명 복원 메타)
     *
     * KCP 환불은 결제 당시의 site_cd/모드로 호출해야 한다 — 주문 결제는 payment_meta 에
     * 이 메타를 남기지만 클레임 결제행에는 raw_response 뿐이므로 여기에 함께 싣는다.
     *
     * @param  NhnKcpApiService  $apiService  API 서비스
     * @param  array  $pgResponse  PG 원본 응답
     * @param  string  $approvalSiteCd  승인한 site_cd (에스크로 결제창이면 에스크로 site_cd)
     * @return array 보관용 응답
     */
    private function claimRawResponse(NhnKcpApiService $apiService, array $pgResponse, string $approvalSiteCd): array
    {
        return $this->sanitizePgResponse($pgResponse, self::CLAIM_AUTH_RESPONSE_KEYS) + [
            'site_cd' => $approvalSiteCd,
            'is_test_mode' => $apiService->isTestMode(),
            // 승인한 연동 방식 — 기록만 한다(취소는 그때의 설정 방식으로 보낸다)
            'kcp_api_mode' => $apiService->getApiMode(),
        ];
    }

    /**
     * KCP 가상계좌 입금 기한(YYYYMMDDhhmmss, 한국 시각)을 UTC ISO 로 바꿉니다.
     *
     * @param  string  $vaDate  입금 기한
     * @return string|null ISO 시각
     */
    private function kcpDueAt(string $vaDate): ?string
    {
        $digits = preg_replace('/\D/', '', $vaDate) ?? '';
        if (strlen($digits) < 8) {
            return null;
        }

        try {
            return Carbon::createFromFormat('YmdHis', str_pad(substr($digits, 0, 14), 14, '9'), 'Asia/Seoul')->utc()->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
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
     * @return NhnKcpApiService API 서비스
     */
    protected function getApiService(): NhnKcpApiService
    {
        return app(NhnKcpApiService::class);
    }
}
