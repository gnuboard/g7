<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Controllers;

use App\Extension\HookManager;
use App\Services\PluginSettingsService;
use App\Support\ScreenUrl;
use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\Data\OrderRecord;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\Data\PaymentCompletion;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\Data\PaymentOutcome;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\Data\PaymentRecord;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\Data\VbankIssuance;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentGatewayBridge;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Exceptions\PaymentAmountMismatchException;
use Modules\Sirsoft\Ecommerce\Helpers\DeviceDetector;
use Plugins\Sirsoft\PayKginicis\Concerns\BindsApprovalToOrder;
use Plugins\Sirsoft\PayKginicis\Concerns\HandlesClaimPaymentCallbacks;
use Plugins\Sirsoft\PayKginicis\Concerns\IssuesReceiptCookie;
use Plugins\Sirsoft\PayKginicis\Concerns\PreventsReplayCallback;
use Plugins\Sirsoft\PayKginicis\Concerns\ResolvesBusyCallback;
use Plugins\Sirsoft\PayKginicis\Concerns\ResolvesEasyPaySelection;
use Plugins\Sirsoft\PayKginicis\Concerns\SanitizesPgResponse;
use Plugins\Sirsoft\PayKginicis\Concerns\SerializesPaymentCallbacks;
use Plugins\Sirsoft\PayKginicis\Concerns\SplitsInicisTax;
use Plugins\Sirsoft\PayKginicis\Concerns\ValidatesCbtOrderContext;
use Plugins\Sirsoft\PayKginicis\Http\Requests\MobileCallbackRequest;
use Plugins\Sirsoft\PayKginicis\Services\KgInicisApiService;
use Plugins\Sirsoft\PayKginicis\Support\ProApprovalResponse;
use Plugins\Sirsoft\PayKginicis\Support\ProHookPayload;
use Plugins\Sirsoft\PayKginicis\Support\ShopRedirectUrl;

/**
 * KG 이니시스 모바일·INIpay PRO 결제 콜백 컨트롤러
 *
 * 모바일 결제 흐름:
 *  1단계: 프론트엔드가 https://mobile.inicis.com/smart/payment/ 로 폼 제출 (페이지 이동)
 *  2단계: KG 이니시스 인증 후 P_NEXT_URL(이 컨트롤러)로 POST 콜백 (manual.inicis.com/pay/stdpay_m.html)
 *  3단계: 서버가 P_REQ_URL로 서버 승인 요청 (P_MID + P_TID)
 *  4단계: 승인 응답(URL-encoded) 파싱 후 주문 완료 처리 (가상계좌는 발급 정보만 저장)
 *
 * INIpay PRO 는 PC·모바일이 같은 흐름이다 (manual.inicis.com/pay/pro.html). 콜백의 P_AUTH_TID 로 구분하며,
 * 승인 요청만 다르고 승인 응답은 {@see ProApprovalResponse} 로 모바일 키에 맞춰 같은 후속 처리를 탄다.
 * 망취소가 승인 뒤에도 인증 거래번호로 동작하므로, 같은 콜백 재전송은 승인 전 단계에서 끝낸다.
 */
class MobileCallbackController
{
    use BindsApprovalToOrder;
    use HandlesClaimPaymentCallbacks;
    use IssuesReceiptCookie;
    use PreventsReplayCallback;
    use ResolvesBusyCallback;
    use ResolvesEasyPaySelection;
    use SanitizesPgResponse;
    use SerializesPaymentCallbacks;
    use SplitsInicisTax;
    use ValidatesCbtOrderContext;

    private const PLUGIN_IDENTIFIER = 'sirsoft-pay_kginicis';

    // KG 이니시스 모바일 표준결제 — 사용자 결제창 닫기 시 P_RMESG1 에 포함되는 패턴.
    // Playwright 운영 재현으로 확인 (P_STATUS=01 은 일반 실패와 공유되므로 메시지 기반 분기).
    private const USER_CANCEL_MESSAGE_PATTERNS = ['사용자가 결제를 취소', '결제를 취소하셨'];

    private const MOBILE_APPROVE_RESPONSE_KEYS = [
        'P_STATUS',
        'P_RMESG1',
        'P_TID',
        'P_OID',
        'P_AMT',
        'P_TYPE',
        'P_AUTH_DT',
        'P_APPL_NUM',
        'P_FN_CD1',
        'P_FN_NM',
        'P_CARD_ISSUER_NAME',
        'P_CARD_QUOTA',
        'P_CARD_INTEREST',
        'P_MID',
        'P_GOODS',
        'P_AUTH_TID',
        'P_APPL_TID',
        'P_SRC_CODE',
    ];

    private const MOBILE_VBANK_ISSUE_RESPONSE_KEYS = [
        'P_STATUS',
        'P_RMESG1',
        'P_TID',
        'P_OID',
        'P_AMT',
        'P_TYPE',
        'P_AUTH_DT',
        'P_FN_CD1',
        'P_FN_NM',
        'P_VACT_BANK_CODE',
        'P_VACT_BANK_NAME',
        'P_VACT_DATE',
        'P_VACT_TIME',
        'P_MID',
        'P_GOODS',
        'P_AUTH_TID',
        'P_APPL_TID',
    ];

    /**
     * 승인을 요청한 INIpay PRO 거래의 망취소 재료 — 없으면 망취소를 보내지 않는다.
     *
     * @var array{idc: string, auth_tid: string, amount: int}|null
     */
    private ?array $proCancelContext = null;

    /**
     * @param  PaymentGatewayBridge  $bridge  이커머스 결제 공개 계약
     * @param  PluginSettingsService  $pluginSettingsService  플러그인 설정 조회 서비스
     * @param  KgInicisApiService  $apiService  KG 이니시스 API 서비스
     */
    public function __construct(
        private readonly PaymentGatewayBridge $bridge,
        private readonly PluginSettingsService $pluginSettingsService,
        private readonly KgInicisApiService $apiService,
    ) {}

    /**
     * 모바일 결제 인증 콜백을 받아 서버 승인 후 결과 화면으로 보냅니다.
     *
     * @param  MobileCallbackRequest  $request  요청
     * @return RedirectResponse 리다이렉트 응답
     */
    public function handle(MobileCallbackRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $selectedEasyPayMethod = $this->resolveSelectedEasyPayMethod($request);
        $this->proCancelContext = null;

        $pStatus = $validated['P_STATUS'];
        $authTid = (string) ($validated['P_AUTH_TID'] ?? '');
        $isPro = $authTid !== '';
        // KG 이니시스 모바일 메뉴얼(STEP 2) 표준 응답에는 P_OID 가 없으므로 P_NEXT_URL 쿼리스트링의
        // orderId 를 fallback 으로 사용한다. 일부 PG 환경에서 P_OID 를 echo 하면 우선 채택.
        $moid = $validated['P_OID'] ?? $request->query('orderId') ?? null;

        Log::info('KG Inicis mobile: callback received', [
            'order_id' => $moid,
            'P_STATUS' => $pStatus,
            'idc_name' => $validated['idc_name'] ?? null,
            'P_REQ_URL' => $validated['P_REQ_URL'] ?? null,
            'input_keys' => array_keys($request->all()),
            'query_keys' => array_keys($request->query()),
            'easy_pay' => $this->buildEasyPayLogContext($selectedEasyPayMethod),
        ]);

        if (! $moid) {
            Log::error('KG Inicis mobile: order id missing — neither P_OID nor query orderId present', [
                'all_keys' => array_keys($request->all()),
            ]);

            return redirect($this->resolveFailUrl(['error' => 'order_id_missing']));
        }

        // 인증 실패
        if ($pStatus !== '00') {
            $pMesg = (string) ($validated['P_RMESG1'] ?? $validated['P_RMESG'] ?? '');
            $isUserCancel = $this->isUserCancelMessage($pMesg);

            Log::info('KG Inicis mobile: auth not success', [
                'P_OID' => $moid,
                'P_STATUS' => $pStatus,
                'P_RMESG1' => $pMesg,
                'is_user_cancel' => $isUserCancel,
            ]);

            // 개인결제(PP 채번)는 결제 링크 화면으로, 클레임 추가결제(CP 채번)는 신청서 상세로 돌려보낸다(체크아웃이 아니다).
            if ($this->bridge->isPersonalPaymentNumber($moid)) {
                $personalRedirect = $this->redirectPersonalWindowFailure($moid, $isUserCancel ? null : $pStatus);

                if ($personalRedirect !== null) {
                    return $personalRedirect;
                }
            }

            if ($this->bridge->isClaimPaymentNumber($moid)) {
                $claimRedirect = $this->redirectClaimWindowFailure($moid, $isUserCancel ? null : $pStatus);

                if ($claimRedirect !== null) {
                    return $claimRedirect;
                }
            }

            // 사용자가 결제창을 직접 닫은 취소는 오류 모달 없이 체크아웃으로 조용히 복귀
            if ($isUserCancel) {
                return redirect($this->resolveFailUrl());
            }

            return redirect($this->resolveFailUrl([
                'error' => $pStatus,
                // PC 콜백과 같은 이유 — 결제 건을 못 찾은 CP 콜백에는 PG 원문을 싣지 않는다.
                'message' => ($this->bridge->isClaimPaymentNumber($moid) || $this->bridge->isPersonalPaymentNumber($moid)) ? null : $pMesg,
                'orderId' => $moid,
            ]));
        }

        $pTid = $validated['P_TID'] ?? null;
        $idcName = $validated[$isPro ? 'P_IDCNAME' : 'idc_name'] ?? null;
        $reqUrl = $validated['P_REQ_URL'] ?? null;

        if (! $idcName || (! $isPro && (! $pTid || ! $reqUrl))) {
            Log::error('KG Inicis mobile: missing required fields', [
                'P_OID' => $moid,
                'idc_name' => $idcName,
                'P_TID' => $pTid,
                'P_REQ_URL' => $reqUrl,
                'P_AUTH_TID' => $authTid,
            ]);

            return redirect($this->resolveFailUrl(['error' => 'missing_fields', 'orderId' => $moid]));
        }

        // 승인 호스트 화이트리스트 검증 (SSRF 방어) — PRO 는 호스트를 IDC 코드로만 만든다.
        $hostIsAllowed = $isPro
            ? $this->apiService->isValidProIdc($idcName)
            : $this->apiService->isValidIdcAuthUrl($idcName, $reqUrl);

        if (! $hostIsAllowed) {
            Log::error('KG Inicis mobile: approve host not in whitelist (possible SSRF attempt)', [
                'P_OID' => $moid,
                'idc_name' => $idcName,
                'received' => $reqUrl,
            ]);

            return redirect($this->resolveFailUrl(['error' => 'req_url_invalid', 'orderId' => $moid]));
        }

        // 클레임 추가결제(CP 채번)는 주문이 아니다 — 주문 분기를 태우면 order_not_found 로 끝난다.
        // 승인은 모듈 위임(필터 발화 → 이 플러그인의 승인 리스너)이고, 승인 금액 불일치는 승인이
        // 확정된 뒤의 거절이므로 취소 API 로 보상한다 (모바일 경로에는 망취소 URL 이 없다).
        // 개인결제(PP 채번) — 승인은 모듈 위임(PersonalPaymentCallback), 결제번호 단위 락으로 직렬화한다.
        if ($this->bridge->isPersonalPaymentNumber($moid)) {
            $personal = $this->findPersonalPaymentModel($moid);

            if (! $personal) {
                return redirect($this->resolveFailUrl(['error' => 'personal_payment_not_found', 'orderId' => $moid]));
            }

            return $this->approvePersonalPaymentSerialized('mobileAuthCallback', $personal, $validated);
        }

        if ($this->bridge->isClaimPaymentNumber($moid)) {
            $payment = $this->findClaimPaymentModel($moid);

            if (! $payment) {
                Log::error('KG Inicis mobile: claim payment not found', ['P_OID' => $moid]);

                return redirect($this->resolveFailUrl(['error' => 'claim_payment_not_found', 'orderId' => $moid]));
            }

            // 주문 경로와 같은 직렬화 락을 건다 — 같은 콜백이 겹쳐 들어오는 것을 PG 의 중복
            // 승인 거절에만 맡기면 방어 층이 주문 경로와 달라진다. 키는 결제번호(CP)다.
            // 락 대기 초과는 500 이 아니라 신청서 상세 복귀로 끝난다(`approveClaimPaymentSerialized`).
            // 승인 뒤 거절의 보상은 모듈의 `claim_payment.void_approval` 필터(승인 리스너의
            // `voidApproval()`)가 맡는다 — API 승인 경로와 같은 한 구현이다.
            return $this->approveClaimPaymentSerialized('mobileAuthCallback', $payment, $validated);
        }

        // Approve 성공 후 후속 처리 실패 시 PG 측 자동 cancel 을 위한 추적 변수.
        // catch 블록에서 set 되어 있으면 KG 이니시스 측 승인이 이미 발생한 상태이므로
        // cancelPayment 를 호출해 PG 잔존 승인을 해제한다 (사용자 환불 보장).
        $approvedTid = null;
        $approvedTotPrice = 0;
        $callbackLock = null;

        try {
            $order = $this->bridge->findOrderByNumber($moid, 'kginicis');

            if (! $order) {
                Log::error('KG Inicis mobile: order not found', ['P_OID' => $moid]);

                return redirect($this->resolveFailUrl(['error' => 'order_not_found', 'orderId' => $moid]));
            }

            // PC PRO도 이 컨트롤러에서 승인하지만, 닫힘 보고는 authCallback 락을 쓴다.
            $callbackLock = $this->acquireOrderCallbackLock($isPro ? 'authCallback' : 'mobileAuthCallback', $moid);

            if ($isPro) {
                // 락을 기다리는 동안 앞선 콜백이 결제를 확정했을 수 있다 — 락 전에 읽은 값으로 아래를 판정하지 않는다.
                $order = $this->bridge->findOrderByNumber($moid, 'kginicis');

                if (! $order) {
                    Log::error('KG Inicis mobile: order not found after callback lock', ['P_OID' => $moid]);

                    return redirect($this->resolveFailUrl(['error' => 'order_not_found', 'orderId' => $moid]));
                }

                // 망취소는 승인 뒤에도 인증 거래번호로 동작한다 — 이미 반영한 콜백을 다시 태우면 재승인 실패가
                // 예외로 번져 정상 결제를 망취소할 수 있으므로 PG 를 부르지 않고 끝낸다.
                if ($this->isProCallbackReplay($order, $authTid)) {
                    $this->logReplayDetected($authTid, $moid, 'pro authCallback');
                    $this->queueReceiptCookie($moid);

                    return redirect($this->resolveSuccessUrl($moid));
                }

                // 승인 전이라 돈이 움직이지 않았다 — 망취소 없이 끝낸다.
                if (! $order->orderStatus->isBeforePayment()) {
                    return redirect($this->resolveFailUrl(['error' => 'order_not_payable', 'orderId' => $moid]));
                }

                // PRO 승인은 금액을 요청에 싣는다. 브라우저를 거친 콜백 값이 아니라 주문에서 계산한 값을 쓴다.
                $proAmount = $this->resolveExpectedPaymentPriceOrNull($order, 'pro_auth_callback', [
                    'tid' => $authTid,
                    'received_amount' => (int) ($validated['P_AMT'] ?? 0),
                ]);
                if ($proAmount === null) {
                    return redirect($this->resolveFailUrl(['error' => 'invalid_payment_currency', 'orderId' => $moid]));
                }

                // 이 플러그인의 공개 훅은 첫 인자로 주문 Model 을 넘긴다(시그니처 유지, D10) — 읽기 전용 Model 조회로 얻는다.
                $hookOrder = $this->bridge->findOrderModel($moid, 'kginicis');

                HookManager::doAction('sirsoft-pay_kginicis.payment.before_authorize', $hookOrder, ProHookPayload::authorizeRequest($validated));

                $this->proCancelContext = ['idc' => $idcName, 'auth_tid' => $authTid, 'amount' => $proAmount];
                $result = ProApprovalResponse::normalize(
                    $this->apiService->authorizeProPayment($idcName, $authTid, $proAmount)
                );

                HookManager::doAction('sirsoft-pay_kginicis.payment.after_authorize', $hookOrder, ProHookPayload::authorizeResponse($result));
            } else {
                // 서버 승인 요청: POST P_REQ_URL with P_MID + P_TID
                $result = $this->apiService->authorizeMobilePayment($reqUrl, $pTid);
            }

            $resultStatus = $result['P_STATUS'] ?? '';

            if ($resultStatus !== '00') {
                Log::warning('KG Inicis mobile: server approve failed', [
                    'P_OID' => $moid,
                    'P_STATUS' => $resultStatus,
                    'P_RMESG1' => $result['P_RMESG1'] ?? '',
                ]);

                // 상태가 없는 응답은 거절이 아니라 승인 여부를 모르는 응답이다 — 승인이 남았을 수 있어 되돌린다.
                if ($isPro && $resultStatus === '') {
                    $this->autoCancelIfApproved($result['P_TID'] ?? null, $moid, (int) ($result['P_AMT'] ?? 0), 'approval_status_missing');

                    return redirect($this->resolveFailUrl(['error' => 'approve_failed', 'orderId' => $moid]));
                }

                // 승인이 성립하지 않았다 — 실제로 결제된 것이 없으므로 주문 상태를 바꾸지 않는다.
                // 비인증 브라우저 콜백이라 주문번호(P_OID)와 P_TID 는 요청자가 고른 값이고,
                // 그 조합으로 만든 "승인 실패" 로 타인의 결제대기 주문을 취소시킬 수 있다.
                // 정당한 결제창 닫힘은 소유권을 검증하는 close-report 가 기록한다.
                return redirect($this->resolveFailUrl([
                    'error' => $resultStatus,
                    'message' => $result['P_RMESG1'] ?? '',
                    'orderId' => $moid,
                ]));
            }

            // PRO 의 거래번호는 승인 응답으로만 받는다 — 브라우저를 거친 콜백 값으로 메우지 않는다.
            $tid = $result['P_TID'] ?? ($isPro ? null : $pTid);

            // 승인 거래번호가 없으면 이후 취소·환불이 불가능하다 — 인증 거래번호로 망취소하고 끝낸다.
            if (! $tid) {
                Log::error('KG Inicis mobile: approve result has no transaction id; cancelling', ['P_OID' => $moid]);

                $this->autoCancelIfApproved(null, $moid, 0, 'approval_tid_missing');

                return redirect($this->resolveFailUrl(['error' => 'approve_failed', 'orderId' => $moid]));
            }

            // 승인액은 승인 응답의 P_AMT 만 쓴다 — 콜백 P_AMT 는 브라우저를 거친 값이라 대조 근거가 될 수
            // 없다. 응답에 없으면 0 이 되어 아래 대조에서 자동 취소 + 실패로 끝난다.
            $totPrice = (int) ($result['P_AMT'] ?? 0);
            $payType = (string) ($result['P_TYPE'] ?? '');

            // 승인 결과가 돌려준 주문번호가 콜백 주문번호와 같아야 반영한다.
            // 콜백의 주문번호는 쿼리 orderId 에서 오고 P_TID 는 주문번호를 묶지 않으므로, 자기 승인에
            // 남의 주문번호를 붙여 보낼 수 있다. 어긋나면 승인을 취소하고 주문은 건드리지 않는다.
            $pgOrderNumber = $result['P_OID'] ?? null;
            if (! $this->approvalOrderNumberMatches(is_scalar($pgOrderNumber) ? (string) $pgOrderNumber : null, (string) $moid)) {
                Log::warning('KG Inicis mobile: approve result does not match callback order; cancelling', [
                    'P_OID' => $moid,
                    'pg_oid' => $pgOrderNumber,
                    'P_TID' => $tid,
                ]);

                $this->autoCancelIfApproved((string) $tid, $moid, $totPrice, 'order_mismatch');

                return redirect($this->resolveFailUrl(['error' => 'approve_failed', 'orderId' => $moid]));
            }

            // 가상계좌: completePayment 없이 발급 정보만 저장 (입금 통보 시점에 completePayment)
            if (strcasecmp($payType, 'VBank') === 0) {
                // 결제대기 주문에만 발급을 기록한다 — 이미 결제됐거나 다른 가상계좌가 붙은 결제 레코드를
                // 덮어쓰면 환불 대상 거래번호가 오염된다. 같은 발급의 중복 콜백은 성공으로만 처리한다.
                // 발급 금액은 승인 응답의 P_AMT 로만 판정한다 — 응답에 없으면 null 로 넘겨 발급을 거절한다
                // (0 을 "금액 없음" 으로 바꾸지 않는다. 0 원 발급도 청구액과의 불일치로 거절된다).
                $issuedAmount = is_numeric($result['P_AMT'] ?? null) ? (int) $result['P_AMT'] : null;
                // PRO 발급은 PG 요청 중 주문이 바뀔 수 있으므로 아래의 행 잠금 안에서 판정한다.
                $issueDecision = $isPro ? 'issue' : $this->vbankIssueDecision($order, $issuedAmount, (string) $tid);
                if ($issueDecision === 'reject') {
                    Log::warning('KG Inicis mobile: vbank issue rejected (order not payable or amount mismatch); cancelling', [
                        'P_OID' => $moid,
                        'P_TID' => $tid,
                        'order_status' => $order->orderStatus->value,
                        'pg_amount' => $result['P_AMT'] ?? null,
                    ]);

                    $this->autoCancelIfApproved((string) $tid, $moid, $totPrice, 'vbank_not_payable');

                    return redirect($this->resolveFailUrl(['error' => 'order_not_payable', 'orderId' => $moid]));
                }

                if ($issueDecision === 'issue') {
                    $guard = $isPro
                        ? fn (OrderRecord $locked): ?string => $this->vbankIssueDecision($locked, $issuedAmount, $tid) === 'issue'
                            ? null : 'order_not_payable'
                        : null;
                    $outcome = $this->handleVbankIssued($order, $result, $tid, $isPro ? DeviceDetector::detect($request) : 'mobile', $guard);

                    if ($isPro && ! $this->confirmProApprovalApplied($outcome, $tid, $moid, $totPrice)) {
                        return redirect($this->resolveFailUrl(['error' => 'order_not_payable', 'orderId' => $moid]));
                    }
                } else {
                    $this->logReplayDetected((string) $tid, $moid, 'mobile authCallback (vbank issue)');
                }
                $this->queueReceiptCookie($moid);

                return redirect($this->resolveSuccessUrl($moid));
            }

            // Replay 가드: 동일 tid 가 이미 paid 상태면 중복 처리하지 않고 성공 페이지로 복귀
            if ($this->wasAlreadyPaid($tid)) {
                $this->logReplayDetected($tid, $moid, 'mobile authCallback (card)');
                $this->queueReceiptCookie($moid);

                return redirect($this->resolveSuccessUrl($moid));
            }

            // PG 측 승인이 확정된 시점 — 후속 처리 실패 시 cancel 필요. catch 에서 참조.
            $approvedTid = $tid;
            $approvedTotPrice = $totPrice;
            $embeddedPgProvider = $this->resolveEmbeddedPgProvider($selectedEasyPayMethod);

            // 취소된 주문은 결제완료로 되살리지 않는다 (코어 P4 와 같은 가드).
            //
            // 결제창을 띄운 뒤 다른 탭·관리자 화면에서 주문이 취소될 수 있고, 그 사이 PG 승인은
            // 이미 끝난다. 통과시키면 `CANCELLED` 주문이 결제완료로 되돌아가 재고·마일리지가
            // 재차감된다. 형제 경로(`CbtCallbackController::assertPayableCbtOrder`)와 같은 판정이며,
            // 승인된 돈은 붙들지 않고 즉시 PG 취소로 돌려준다.
            if (! $order->orderStatus->isBeforePayment()) {
                $this->autoCancelIfApproved($approvedTid, $moid, $approvedTotPrice, 'order_not_payable');

                return redirect($this->resolveFailUrl(['error' => 'order_not_payable', 'orderId' => $moid]));
            }

            $expectedAmount = $this->resolveExpectedPaymentPriceOrNull($order, 'mobile_auth_callback', [
                'tid' => $tid,
                'received_amount' => $totPrice,
            ]);
            if ($expectedAmount === null) {
                $this->autoCancelIfApproved($approvedTid, $moid, $approvedTotPrice, 'invalid_payment_currency');

                return redirect($this->resolveFailUrl(['error' => 'invalid_payment_currency', 'orderId' => $moid]));
            }
            // 청구액이 0 이어도 대조를 건너뛰지 않는다 — PG 결제가 필요 없는 주문에 승인이 들어온 것 자체가 불일치다.
            if ($totPrice !== $expectedAmount) {
                $this->autoCancelIfApproved($approvedTid, $moid, $approvedTotPrice, 'amount_mismatch');

                return redirect($this->resolveFailUrl(['error' => 'amount_mismatch', 'orderId' => $moid]));
            }

            Log::info('KG Inicis mobile: completing card payment', [
                'P_OID' => $moid,
                'P_TID' => $tid,
                'P_TYPE' => $payType ?: null,
                'easy_pay' => $this->buildEasyPayLogContext($selectedEasyPayMethod),
            ]);

            // 결제사 id 인수와 에스크로 표시는 결제 완료와 같은 트랜잭션에서 쓴다(종전 완료 뒤 별도 갱신).
            // 에스크로를 켠 상점의 결제는 에스크로 MID 로 승인된다 — [구매결정]·에스크로 배송 등록·환불이 이 표시로 판정한다 (S4-D18)
            $guard = $isPro
                ? static fn (OrderRecord $locked, ?PaymentRecord $payment): ?string => $locked->orderStatus->isBeforePayment()
                    && $payment !== null && ! $payment->isPaid && ! $payment->isWaitingDeposit ? null : 'order_not_payable'
                : null;
            $outcome = $this->bridge->completePayment($order->orderNumber, 'kginicis', new PaymentCompletion(
                transactionId: $tid,
                cardApprovalNumber: $result['P_APPL_NUM'] ?? null,
                cardNumberMasked: $result['P_CARD_NUM'] ?? null,
                cardName: $result['P_CARD_ISSUER_NAME'] ?? null,
                cardInstallmentMonths: (int) ($result['P_CARD_QUOTA'] ?? 0),
                isInterestFree: false,
                embeddedPgProvider: $embeddedPgProvider,
                receiptUrl: null,
                paymentMeta: array_merge([
                    'result_code' => $resultStatus,
                    'pay_method' => $payType ?: null,
                    'auth_date' => $result['P_AUTH_DT'] ?? null,
                    'mid' => $this->apiService->getMid(),
                    'is_test_mode' => $this->apiService->isTestMode(),
                    'pg_response_sanitized' => true,
                    'pg_raw_response' => $this->sanitizePgResponse($result, self::MOBILE_APPROVE_RESPONSE_KEYS),
                    // 결제창이 과세 구분(P_TAX·P_TAXFREE)을 실은 결제 — 부분취소가 같은 구분을 싣는 근거
                ], $this->buildProPaymentMeta(), $this->buildEasyPayPaymentMeta($selectedEasyPayMethod), $this->buildTaxSplitApprovalMeta($order, $totPrice)),
                paymentDevice: $isPro ? DeviceDetector::detect($request) : 'mobile',
                isEscrow: $this->apiService->isEscrowEnabled() && $selectedEasyPayMethod === null,
                takeOverProvider: true,
            ), $totPrice, $guard);

            if ($isPro && ! $this->confirmProApprovalApplied($outcome, $tid, $moid, $totPrice)) {
                return redirect($this->resolveFailUrl(['error' => 'order_not_payable', 'orderId' => $moid]));
            }

            $this->queueReceiptCookie($moid);

            return redirect($this->resolveSuccessUrl($moid));

        } catch (LockTimeoutException) {
            return redirect($this->resolveBusyCallbackUrl($moid));

        } catch (PaymentAmountMismatchException $e) {
            Log::error('KG Inicis mobile: amount mismatch', [
                'P_OID' => $moid,
                'expected' => $e->getExpectedAmount(),
                'actual' => $e->getActualAmount(),
            ]);

            $this->autoCancelIfApproved($approvedTid, $moid, $approvedTotPrice, 'amount_mismatch');

            return redirect($this->resolveFailUrl(['error' => 'amount_mismatch', 'orderId' => $moid]));

        } catch (\Exception $e) {
            Log::error('KG Inicis mobile: approve exception', [
                'P_OID' => $moid,
                'P_TID' => $approvedTid,
                'error' => $e->getMessage(),
            ]);

            if ($this->wasAlreadyPaid($approvedTid)) {
                Log::warning('KG Inicis mobile: local payment already completed, auto-cancel skipped after exception', [
                    'P_OID' => $moid,
                    'P_TID' => $approvedTid,
                    'error' => $e->getMessage(),
                ]);

                $this->queueReceiptCookie($moid);

                return redirect($this->resolveSuccessUrl($moid));
            }

            $this->autoCancelIfApproved($approvedTid, $moid, $approvedTotPrice, 'approve_failed');

            return redirect($this->resolveFailUrl([
                'error' => 'approve_failed',
                'message' => __('sirsoft-pay_kginicis::messages.errors.payment_failed'),
                'orderId' => $moid,
            ]));
        } finally {
            $this->releaseOrderCallbackLock($callbackLock);
        }
    }

    /**
     * PRO 승인·발급의 주문 반영 결과를 확인하고 미반영된 거래만 되돌립니다.
     *
     * @param  PaymentOutcome  $outcome  행 잠금 아래 판정한 반영 결과
     * @param  string  $tid  PG가 승인·발급한 거래번호
     * @param  string  $orderNumber  주문번호
     * @param  int  $amount  PG가 승인·발급한 금액
     * @return bool 구매자에게 완료 화면을 보여 줄 수 있는지
     */
    private function confirmProApprovalApplied(PaymentOutcome $outcome, string $tid, string $orderNumber, int $amount): bool
    {
        if ($outcome->applied) {
            return true;
        }

        $order = $outcome->order;
        $payment = $order?->payment;
        if ($payment?->transactionId === $tid) {
            // 이미 저장된 동일 거래는 뒤이어 취소됐어도 다시 망취소할 대상이 아니다.
            return $order->orderStatus !== OrderStatusEnum::CANCELLED
                && ($payment->isPaid || $payment->isWaitingDeposit);
        }

        $this->autoCancelIfApproved($tid, $orderNumber, $amount, 'order_not_payable');

        return false;
    }

    /**
     * Approve 가 이미 발생한 후 후속 처리 실패 시 KG 이니시스 측 cancel 을 시도.
     *
     * KG 이니시스 모바일 승인이 완료되었으나 우리 서버에서 completePayment 가
     * 실패한 경우 사용자 카드는 PG 측에서 승인 상태로 잔존 → 환불 불가 위험.
     * 본 메서드는 cancelPayment API (/v2/pg/refund) 로 PG 잔존 승인을 즉시 해제.
     *
     * cancel 자체가 실패해도 사용자 응답 흐름은 막지 않음 — 로깅만 수행하고
     * 운영자가 KG 이니시스 가맹점 관리자에서 수동 처리하도록 신호.
     *
     * INIpay PRO 는 망취소를 먼저 시도한다. 승인 응답을 받지 못한 거래도 인증 거래번호로 되돌릴 수 있고,
     * 승인 거래번호 기준 1분이 지나 실패하면 거래번호가 있는 건만 cancel 로 넘어간다.
     *
     * @param  string|null  $tid  승인된 거래번호 (없으면 아무것도 하지 않음)
     * @param  string  $moid  주문번호
     * @param  int  $totPrice  승인 금액 (결제 통화)
     * @param  string  $reason  취소 사유 코드 (로그 문맥)
     * @return void 반환값 없음
     */
    private function autoCancelIfApproved(
        ?string $tid,
        string $moid,
        int $totPrice,
        string $reason,
    ): void {
        if ($this->proCancelContext !== null && $this->apiService->sendProNetCancel(
            $this->proCancelContext['idc'],
            $this->proCancelContext['auth_tid'],
            $this->proCancelContext['amount'],
            $moid,
            'auto-cancel: '.$reason,
        )) {
            return;
        }

        if ($tid === null || $tid === '') {
            // 거래번호가 없으면 취소 API 도 못 부른다 — 승인이 남았는지 운영자가 확인해야 한다.
            if ($this->proCancelContext !== null) {
                Log::error('KG Inicis mobile: approval could not be reverted — manual reconciliation required', [
                    'P_OID' => $moid,
                    'auth_tid' => $this->proCancelContext['auth_tid'],
                    'amount' => $this->proCancelContext['amount'],
                    'reason' => $reason,
                ]);
            }

            return;
        }

        try {
            $result = $this->apiService->cancelPayment(
                $tid,
                'Card',
                null,
                'auto-cancel: '.$reason,
                $totPrice > 0 ? $totPrice : null,
            );

            Log::warning('KG Inicis mobile: auto-cancel after post-approve failure', [
                'tid' => $tid,
                'P_OID' => $moid,
                'amount' => $totPrice,
                'reason' => $reason,
                'pg_result' => $result,
            ]);
        } catch (\Throwable $e) {
            Log::error('KG Inicis mobile: auto-cancel FAILED — manual reconciliation required', [
                'tid' => $tid,
                'P_OID' => $moid,
                'amount' => $totPrice,
                'reason' => $reason,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 모바일 가상계좌 발급 처리 (completePayment 없이 계좌 정보만 저장)
     *
     * KG 이니시스 모바일 승인 응답에서 P_TYPE=VBank 로 판별된 경우 호출.
     * 실제 결제 완료(completePayment)는 입금 통보(mobileVbankNotify) 시점에 처리.
     * 응답 필드는 manual.inicis.com/pay/stdpay_m.html 표준에 따른 P_VACT_* 형식.
     *
     * @param  OrderRecord  $order  대상 주문
     * @param  array  $result  모바일 승인 응답
     * @param  string  $tid  PG 거래번호
     * @param  string  $paymentDevice  결제 기기
     * @param  Closure|null  $guard  주문·결제 행 잠금 안의 발급 판정
     * @return PaymentOutcome 발급 반영 결과
     */
    private function handleVbankIssued(OrderRecord $order, array $result, string $tid, string $paymentDevice, ?Closure $guard): PaymentOutcome
    {
        $vactDate = $result['P_VACT_DATE'] ?? null;
        $vactTime = $result['P_VACT_TIME'] ?? '235959';
        $vbankDueAt = null;

        if ($vactDate && strlen((string) $vactDate) === 8) {
            try {
                // 입금 기한은 한국 시각이다 — 앱 시간대(UTC)로 그대로 읽으면 9시간 늦게 저장된다.
                $vbankDueAt = Carbon::createFromFormat('YmdHis', $vactDate.$vactTime, 'Asia/Seoul')->setTimezone(config('app.timezone', 'UTC'));
            } catch (\Exception) {
                $vbankDueAt = null;
            }
        }

        // 입금 대기 전이·발급 정보 저장·장바구니 정리를 계약이 처리한다.
        // 계좌를 받은 순간 고객의 주문은 끝났다 — 입금 전이라도 주문한 장바구니 항목을 정리한다(재고는 입금 때 차감).
        $outcome = $this->bridge->onVbankAccountIssued($order->orderNumber, 'kginicis', new VbankIssuance(
            vbankIssuedAt: now(),
            transactionId: $tid ?: null,
            vbankCode: $result['P_VACT_BANK_CODE'] ?? $result['P_FN_CD1'] ?? null,
            vbankName: $result['P_VACT_BANK_NAME'] ?? $result['P_FN_NM'] ?? null,
            vbankNumber: $result['P_VACT_NUM'] ?? null,
            vbankHolder: $result['P_VACT_NAME'] ?? $result['P_RVACTNM'] ?? null,
            vbankDueAt: $vbankDueAt,
            // 에스크로를 켠 상점의 가상계좌는 에스크로 MID 로 발급된다 (S4-D18)
            isEscrow: $this->apiService->isEscrowEnabled(),
            paymentDevice: $paymentDevice,
            paymentMeta: array_merge([
                'result_code' => $result['P_STATUS'] ?? '00',
                'pay_method' => 'VBank',
                'auth_date' => $result['P_AUTH_DT'] ?? null,
                'mid' => $this->apiService->getMid(),
                'is_test_mode' => $this->apiService->isTestMode(),
                'pg_response_sanitized' => true,
                'pg_raw_response' => $this->sanitizePgResponse($result, self::MOBILE_VBANK_ISSUE_RESPONSE_KEYS),
            ], $this->buildProPaymentMeta()),
            clearCart: true,
            takeOverProvider: true,
        ), $guard);

        if ($outcome->applied) {
            Log::info('KG Inicis mobile: vbank account issued', [
                'P_OID' => $order->orderNumber,
                'P_TID' => $tid,
                'vbank_name' => $result['P_VACT_BANK_NAME'] ?? $result['P_FN_NM'] ?? null,
                'vbank_number' => $result['P_VACT_NUM'] ?? null,
                // audit:allow datetime-display-user-timezone reason: UTC 저장 — 표시 시 변환
                'vbank_due_at' => $vbankDueAt?->toDateTimeString(),
            ]);
        }

        return $outcome;
    }

    /**
     * 이 주문의 결제 레코드에 이미 반영한 INIpay PRO 인증인지 판별합니다.
     *
     * @param  OrderRecord  $order  대상 주문
     * @param  string  $authTid  콜백의 인증 거래번호
     * @return bool 이미 반영한 인증이면 true
     */
    private function isProCallbackReplay(OrderRecord $order, string $authTid): bool
    {
        return ($order->payment?->paymentMeta['auth_tid'] ?? null) === $authTid;
    }

    /**
     * INIpay PRO 결제의 재처리 판별 근거를 결제 메타로 만듭니다.
     *
     * @return array<string, string> PRO 결제면 인증 거래번호, 아니면 빈 배열
     */
    private function buildProPaymentMeta(): array
    {
        return $this->proCancelContext === null ? [] : ['auth_tid' => $this->proCancelContext['auth_tid']];
    }

    /**
     * 결제 성공 리다이렉트 URL 을 만듭니다.
     *
     * @param  string  $orderId  주문번호
     * @return string 절대 URL
     */
    private function resolveSuccessUrl(string $orderId): string
    {
        $settings = $this->pluginSettingsService->get(self::PLUGIN_IDENTIFIER) ?? [];
        $urlTemplate = $settings['redirect_success_url'] ?? ShopRedirectUrl::DEFAULT_SUCCESS_URL;

        return ScreenUrl::toAbsolute(ShopRedirectUrl::resolve($urlTemplate, ['{orderId}' => $orderId]));
    }

    /**
     * 결제 실패 리다이렉트 URL 을 만듭니다.
     *
     * @param  array  $queryParams  리다이렉트에 붙일 쿼리 파라미터
     * @return string 절대 URL
     */
    private function resolveFailUrl(array $queryParams = []): string
    {
        $settings = $this->pluginSettingsService->get(self::PLUGIN_IDENTIFIER) ?? [];
        $baseUrl = ScreenUrl::toAbsolute(ShopRedirectUrl::resolve($settings['redirect_fail_url'] ?? ShopRedirectUrl::DEFAULT_FAIL_URL));

        if (empty($queryParams)) {
            return $baseUrl;
        }

        $query = http_build_query(array_filter($queryParams, fn ($v) => $v !== null && $v !== ''));
        $separator = str_contains($baseUrl, '?') ? '&' : '?';

        return $baseUrl.$separator.$query;
    }

    /**
     * KG 이니시스 모바일 P_RMESG1 메시지가 사용자 직접 취소 패턴인지 판별.
     *
     * P_STATUS=01 은 일반 실패(예: MX1006)와 사용자 취소가 공유하므로, P_RMESG1
     * 메시지의 한국어 문구로 분기. 시제/존대 변형을 흡수하기 위해 부분 일치.
     *
     * @param  string  $message  PG 결과 메시지
     * @return bool 사용자 취소 메시지이면 true
     */
    private function isUserCancelMessage(string $message): bool
    {
        if ($message === '') {
            return false;
        }

        foreach (self::USER_CANCEL_MESSAGE_PATTERNS as $pattern) {
            if (str_contains($message, $pattern)) {
                return true;
            }
        }

        return false;
    }
}
