<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentGatewayBridge;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\PayKginicis\Concerns\DecidesPartialCancel;
use Plugins\Sirsoft\PayKginicis\Concerns\DescribesRefundFailure;
use Plugins\Sirsoft\PayKginicis\Services\KgInicisApiService;

/**
 * 개인결제(PP 채번) KG 이니시스 환불·가상계좌 닫기·부분 취소 판정 리스너
 *
 * 승인·이중 승인 취소는 `PersonalPaymentApproveListener` 가 맡는다. 환불은 결제 시도의 PG 몫(마일리지를 뺀 금액) 기준으로
 * 부분/전액을 가른다 — 클레임 결제 환급 리스너와 같은 취소 API·같은 자격증명 복원 순서다.
 */
class PersonalPaymentListener implements HookListenerInterface
{
    use DecidesPartialCancel;
    use DescribesRefundFailure;

    private const PG_PROVIDER_ID = 'kginicis';

    /**
     * @param  PaymentGatewayBridge  $bridge  이커머스 공개 결제 계약
     */
    public function __construct(
        private readonly PaymentGatewayBridge $bridge,
    ) {}

    /**
     * 구독 훅
     *
     * @return array 훅 구독 설정
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'sirsoft-ecommerce.personal_payment.refund' => ['method' => 'processRefund', 'type' => 'filter', 'priority' => 10],
            'sirsoft-ecommerce.personal_payment.close_vbank' => ['method' => 'closeVbank', 'type' => 'filter', 'priority' => 10],
            'sirsoft-ecommerce.personal_payment.supports_partial_cancel' => ['method' => 'supportsPartialCancel', 'type' => 'filter', 'priority' => 10],
        ];
    }

    /**
     * 기본 핸들러 (미사용)
     *
     * @param  mixed  ...$args  인수
     * @return void
     */
    public function handle(...$args): void {}

    /**
     * PG 환불 (`personal_payment.refund`)
     *
     * @param  array  $result  기본 결과
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  결제 완료 거래
     * @param  float  $amount  PG 몫 (기준 통화)
     * @param  string|null  $reason  사유
     * @param  string  $idempotencyKey  멱등 키 (환불 번호)
     * @return array 결과
     */
    public function processRefund(array $result, PersonalPayment $payment, PersonalPaymentTransaction $transaction, float $amount, ?string $reason, string $idempotencyKey): array
    {
        if ($transaction->pg_provider !== self::PG_PROVIDER_ID) {
            return $result;
        }

        $tid = (string) $transaction->transaction_id;
        if ($tid === '') {
            return ['handled' => true, 'success' => false, 'transaction_id' => null, 'error_code' => 'MISSING_TID', 'error_message' => __('sirsoft-pay_kginicis::messages.refund.missing_tid')];
        }

        $record = $this->bridge->describePersonalPayment($payment);
        $cancelAmt = (int) round($amount);
        $paidLocal = (int) round((float) $transaction->pg_amount);
        $previousCancelled = (int) round($record->pgRefundedAmount);
        $totalAmount = max($cancelAmt, $paidLocal - $previousCancelled);
        $isPartial = $previousCancelled > 0 || $cancelAmt < $paidLocal;

        try {
            $api = app(KgInicisApiService::class);
            $this->useStoredCredentials($api, $transaction, $tid);

            $raw = is_array($transaction->raw_response) ? $transaction->raw_response : [];
            $response = $api->cancelPayment(
                $tid,
                (string) ($raw['payMethod'] ?? $raw['P_TYPE'] ?? 'Card'),
                $isPartial ? $cancelAmt : null,
                $reason ?? __('sirsoft-pay_kginicis::messages.refund.default_reason'),
                $isPartial ? $totalAmount : null,
            );

            return ['handled' => true, 'success' => true, 'transaction_id' => (string) ($response['refundTid'] ?? ($response['tid'] ?? $tid)), 'error_code' => null, 'error_message' => null];
        } catch (\Exception $e) {
            Log::error('KG Inicis: personal payment refund failed', ['payment_number' => $payment->payment_number, 'tid' => $tid, 'idempotency_key' => $idempotencyKey, 'error' => $e->getMessage()]);

            // 사유는 관리자 환불 응답에 그대로 실린다 — 결제대행사 거절(resultMsg)만 싣고 통신 오류 원문은 위 로그에만 남긴다(주문 환불과 같다).
            return ['handled' => true, 'success' => false, 'transaction_id' => null, 'error_code' => 'PG_API_ERROR', 'error_message' => $this->refundFailureReason($e)];
        }
    }

    /**
     * 입금 전 가상계좌를 닫습니다. (`personal_payment.close_vbank`)
     *
     * @param  array  $result  기본 결과
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  입금 대기 거래
     * @return array 결과
     */
    public function closeVbank(array $result, PersonalPayment $payment, PersonalPaymentTransaction $transaction): array
    {
        if ($transaction->pg_provider !== self::PG_PROVIDER_ID) {
            return $result;
        }

        $tid = trim((string) $transaction->transaction_id);
        if ($tid === '') {
            return ['handled' => true, 'success' => true, 'error_code' => null, 'error_message' => null];
        }

        try {
            $api = app(KgInicisApiService::class);
            $this->useStoredCredentials($api, $transaction, $tid);
            $api->cancelPayment($tid, 'Vacct', null, __('sirsoft-pay_kginicis::messages.vbank_close_reason'));

            return ['handled' => true, 'success' => true, 'error_code' => null, 'error_message' => null];
        } catch (\Throwable $e) {
            Log::warning('KG Inicis: personal payment vbank close failed', ['payment_number' => $payment->payment_number, 'error' => $e->getMessage()]);

            return ['handled' => true, 'success' => false, 'error_code' => 'PG_API_ERROR', 'error_message' => $this->refundFailureReason($e)];
        }
    }

    /**
     * 부분 취소 가능 여부 — 주문 결제 판정과 같은 본문(`DecidesPartialCancel` — 휴대폰은 결제한 달에만).
     *
     * 가상계좌도 주문과 같게 막지 않는다. 개인결제 가상계좌 환불은 이 플러그인이 `supports_vbank_refund` 를 선언하지 않아
     * 기본이 수동 송금이고(부분 취소 판정은 PG 방식에서만 쓰인다), PG 방식을 고르면 부분·전액 모두 PG 가 같은 이유로 거절한다.
     *
     * @param  bool  $supported  앞선 판정
     * @param  PersonalPaymentTransaction  $transaction  결제 완료 거래
     * @return bool 가능 여부
     */
    public function supportsPartialCancel(bool $supported, PersonalPaymentTransaction $transaction): bool
    {
        if ($transaction->pg_provider !== self::PG_PROVIDER_ID) {
            return $supported;
        }

        // 주문 결제 판정과 같은 본문(`DecidesPartialCancel`) — 개인결제에는 에스크로가 없다.
        return $this->partialCancelAllowed((string) $transaction->payment_method, $transaction->paid_at, $transaction->payment_method === 'vbank', false);
    }

    /**
     * 결제 시점 MID 를 복원해 API 자격증명을 고정합니다. (승인 응답의 mid → TID 의 MID 조각, 클레임 환급과 같은 순서)
     *
     * @param  KgInicisApiService  $api  API
     * @param  PersonalPaymentTransaction  $transaction  거래
     * @param  string  $tid  거래번호
     * @return void
     */
    private function useStoredCredentials(KgInicisApiService $api, PersonalPaymentTransaction $transaction, string $tid): void
    {
        $raw = is_array($transaction->raw_response) ? $transaction->raw_response : [];
        $mid = null;

        foreach (['mid', 'MID', 'P_MID'] as $key) {
            if (! empty($raw[$key]) && is_string($raw[$key])) {
                $mid = $raw[$key];
                break;
            }
        }

        if ($mid === null && strlen($tid) >= 20) {
            $candidate = substr($tid, 10, 10);
            if (preg_match('/^[A-Za-z0-9]{10}$/', $candidate) === 1) {
                $mid = $candidate;
            }
        }

        if ($mid !== null) {
            $api->useStoredCredentials(! str_starts_with($mid, 'SIR'), $mid);
        }
    }
}
