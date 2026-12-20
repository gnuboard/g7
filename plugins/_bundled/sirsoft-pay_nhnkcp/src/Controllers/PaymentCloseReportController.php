<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Controllers;

use App\Helpers\ResponseHelper;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\Exceptions\ProviderMismatch;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentGatewayBridge;
use Modules\Sirsoft\Ecommerce\Enums\PaymentStatusEnum;
use Plugins\Sirsoft\PayNhnkcp\Concerns\RecordsPaymentWindowClosure;
use Plugins\Sirsoft\PayNhnkcp\Concerns\SerializesPaymentCallbacks;
use Plugins\Sirsoft\PayNhnkcp\Concerns\VerifiesOrderOwnership;
use Plugins\Sirsoft\PayNhnkcp\Http\Requests\PaymentCloseReportRequest;

class PaymentCloseReportController
{
    use RecordsPaymentWindowClosure;
    use SerializesPaymentCallbacks;
    use VerifiesOrderOwnership;

    private const FAILURE_CODE = 'USER_CANCEL';

    private const FAILURE_MESSAGE = '사용자가 NHN KCP 결제창을 닫았습니다.';

    /**
     * 이커머스 결제 계약을 주입받습니다.
     *
     * @param  PaymentGatewayBridge  $bridge  이커머스 결제 계약 (주문 조회, 소유자 확인, 결제창 닫힘 기록)
     */
    public function __construct(
        private readonly PaymentGatewayBridge $bridge,
    ) {}

    /**
     * PC 결제창 닫힘 보고를 검증하고 결제 실패/취소 이력을 기록합니다.
     *
     * @param  PaymentCloseReportRequest  $request  결제창 닫힘 보고 요청
     * @return JsonResponse 닫힘 보고 처리 결과
     */
    public function store(PaymentCloseReportRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $oid = $validated['oid'];
        $price = (int) $validated['price'];

        $rateLimitKey = $this->rateLimitKey($request, $oid);
        if (RateLimiter::tooManyAttempts($rateLimitKey, 20)) {
            return ResponseHelper::error('common.failed', 429, [
                'message' => [__('sirsoft-pay_nhnkcp::messages.responses.too_many_requests')],
            ]);
        }
        RateLimiter::hit($rateLimitKey, 60);

        // 클레임 추가결제(CP 채번)는 기록할 주문 결제 이력이 없다 — 결제 건은 결제 대기로 남아
        // 신청서 상세에서 재시도하므로 보고만 받고 무시한다 (주문 조회로 흘리면 404 가 프론트
        // 흐름을 끊고 error 로그만 쌓인다).
        if ($this->bridge->isClaimPaymentNumber($oid)) {
            return ResponseHelper::success('common.success', [
                'recorded' => false,
                'reason' => 'claim_payment',
            ]);
        }

        // 개인결제(PP 채번) — 그 시도만 닫는다(결제 대기로 남아 다시 결제한다, 보류 마일리지 복원).
        if ($this->bridge->isPersonalPaymentNumber($oid)) {
            return ResponseHelper::success('common.success', [
                'recorded' => $this->bridge->markPersonalPaymentWindowClosed($oid, 'nhnkcp', 'USER_CANCEL'),
                'reason' => 'personal_payment',
            ]);
        }

        $callbackLock = null;

        try {
            // PC close-report 는 PC authCallback 과 경쟁할 수 있으므로 같은 주문 락을 공유한다.
            // authCallback 이 먼저 결제완료를 확정했다면 아래 최신 주문 조회에서 close-report 를 무시한다.
            $callbackLock = $this->acquireOrderCallbackLock('authCallback', $oid);

            $order = $this->bridge->findOrderByNumber($oid, 'nhnkcp');
            if (! $order) {
                return ResponseHelper::error('common.failed', 404, [
                    'message' => [__('sirsoft-pay_nhnkcp::messages.responses.order_not_found')],
                ]);
            }

            if (! $order->orderStatus->isBeforePayment()) {
                return ResponseHelper::success('common.success', [
                    'status' => 'ignored',
                    'reason' => 'order_not_payable',
                ]);
            }

            // 결제 성공 콜백과 결제창 닫힘 보고가 경쟁할 때, 카드 주문은 승인 직전까지
            // order_status=PENDING_ORDER 라 위 가드를 통과한다. payment_status 가 이미 PAID 면 결제가
            // 성공한 것이므로 실패 처리하지 않는다(failPayment 가 옵션을 취소로 덮어 주문/옵션 상태가
            // 어긋나는 race 차단). failPayment 자체에도 동일 가드가 있으나 여기서 차단해 불필요한
            // 결제취소 이력 기록까지 미연에 방지한다.
            if ($order->payment?->isPaid) {
                return ResponseHelper::success('common.success', [
                    'status' => 'ignored',
                    'reason' => 'payment_already_paid',
                ]);
            }

            // 가상계좌가 이미 발급된(입금대기) 주문은 주문 상태가 아직 결제 전이라 위 가드를 통과한다.
            // 발급 콜백과 경쟁해 늦게 온 닫힘 보고가 그 주문을 실패·취소로 덮으면 고객은 받은 계좌로
            // 입금할 수 없다 — 결제창이 승인·발급 단계로 넘어가기 전(READY)만 실패로 기록한다.
            if ($order->payment && $order->payment->paymentStatus !== PaymentStatusEnum::READY) {
                return ResponseHelper::success('common.success', [
                    'status' => 'ignored',
                    'reason' => 'payment_not_ready',
                ]);
            }

            if (! $this->requestOwnsOrder($request, $order)) {
                return ResponseHelper::error('common.failed', 403, [
                    'message' => [__('sirsoft-pay_nhnkcp::messages.responses.ownership_verification_failed')],
                ]);
            }

            $expectedPrice = $this->resolveExpectedPaymentPriceOrNull($order, 'close_report', [
                'oid' => $oid,
                'received_price' => $price,
                'ip' => $request->ip(),
            ]);
            if ($expectedPrice === null) {
                return ResponseHelper::error('common.failed', 422, [
                    'message' => [__('sirsoft-pay_nhnkcp::messages.responses.currency_not_chargeable')],
                ]);
            }

            if ($price !== $expectedPrice) {
                return ResponseHelper::error('common.failed', 422, [
                    'message' => [__('sirsoft-pay_nhnkcp::messages.responses.amount_mismatch')],
                ]);
            }

            $closeReason = trim((string) ($validated['reason'] ?? ''));
            $this->markPaymentWindowClosed(
                $order,
                self::FAILURE_CODE,
                self::FAILURE_MESSAGE,
                $closeReason !== '' ? $closeReason : self::FAILURE_MESSAGE,
            );

            return ResponseHelper::success('common.success', [
                'status' => 'recorded',
            ]);
        } catch (ProviderMismatch) {
            // 다른 결제사가 이미 결제(발급)한 행 — 결제 대기 행이 아니다. 계약 조회가 그 행을 싣지 않아 위 입금 대기
            // 가드를 지나왔고, 쓰기는 첫 단계에서 거부됐으므로 아무것도 바뀌지 않았다.
            return ResponseHelper::success('common.success', [
                'status' => 'ignored',
                'reason' => 'payment_not_ready',
            ]);
        } catch (LockTimeoutException) {
            return ResponseHelper::success('common.success', [
                'status' => 'ignored',
                'reason' => 'callback_in_progress',
            ]);
        } finally {
            $this->releaseOrderCallbackLock($callbackLock);
        }
    }

    /**
     * 레이트리밋 키를 생성합니다 (IP + 주문번호 조합).
     *
     * @param  PaymentCloseReportRequest  $request  요청
     * @param  string  $oid  주문번호
     * @return string 레이트리밋 키
     */
    private function rateLimitKey(PaymentCloseReportRequest $request, string $oid): string
    {
        return 'sirsoft-pay_nhnkcp:payment-close-report:'.sha1($request->ip().'|'.$oid);
    }
}
