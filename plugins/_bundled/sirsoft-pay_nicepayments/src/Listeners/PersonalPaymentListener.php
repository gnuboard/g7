<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNicepayments\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentGatewayBridge;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\PayNicepayments\Concerns\DecidesPartialCancel;
use Plugins\Sirsoft\PayNicepayments\Services\NicePaymentsApiService;

/**
 * 개인결제(PP 채번) 나이스페이먼츠 환불·가상계좌 닫기·부분 취소 판정 리스너
 *
 * 승인·이중 승인 취소는 `PersonalPaymentApproveListener` 가 맡는다. 환불은 결제 시도의 PG 몫(마일리지를 뺀 금액) 기준이고,
 * 클레임 결제 환급 리스너와 같은 취소 API·같은 자격증명 복원 순서를 쓴다. 현금영수증 공급자는 아직 없다.
 */
class PersonalPaymentListener implements HookListenerInterface
{
    use DecidesPartialCancel;

    private const PG_PROVIDER_ID = 'nicepayments';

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
     * @param  float  $amount  PG 몫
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
        $cancelAmt = (int) round($amount);

        if ($tid === '' || $cancelAmt <= 0) {
            return ['handled' => true, 'success' => false, 'transaction_id' => null, 'error_code' => $tid === '' ? 'MISSING_TID' : 'INVALID_REFUND_AMOUNT', 'error_message' => __('sirsoft-pay_nicepayments::messages.refund.missing_tid')];
        }

        try {
            $api = app(NicePaymentsApiService::class);
            $this->restoreCredentials($api, $transaction);

            $record = $this->bridge->describePersonalPayment($payment);
            $isPartial = $record->pgRefundedAmount > 0 || $cancelAmt < (int) round((float) $transaction->pg_amount);

            $response = $api->cancelPayment(
                $tid,
                (string) $payment->payment_number,
                $cancelAmt,
                $reason ?? __('sirsoft-pay_nicepayments::messages.refund.default_reason'),
                $isPartial ? 1 : 0,
            );

            Log::info('NicePayments: personal payment refund success', ['payment_number' => $payment->payment_number, 'tid' => $tid, 'cancel_amt' => $cancelAmt, 'idempotency_key' => $idempotencyKey]);

            return ['handled' => true, 'success' => true, 'transaction_id' => (string) ($response['TID'] ?? $tid), 'error_code' => null, 'error_message' => null];
        } catch (\Exception $e) {
            Log::error('NicePayments: personal payment refund failed', ['payment_number' => $payment->payment_number, 'tid' => $tid, 'error' => $e->getMessage()]);

            return ['handled' => true, 'success' => false, 'transaction_id' => null, 'error_code' => 'PG_API_ERROR', 'error_message' => $e->getMessage()];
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
        $issued = (int) round((float) $transaction->pg_amount);
        if ($tid === '') {
            return ['handled' => true, 'success' => true, 'error_code' => null, 'error_message' => null];
        }

        try {
            $api = app(NicePaymentsApiService::class);
            $this->restoreCredentials($api, $transaction);
            $api->cancelPayment($tid, (string) $payment->payment_number, $issued, __('sirsoft-pay_nicepayments::messages.vbank_close_reason'), 0);

            return ['handled' => true, 'success' => true, 'error_code' => null, 'error_message' => null];
        } catch (\Throwable $e) {
            Log::warning('NicePayments: personal payment vbank close failed', ['payment_number' => $payment->payment_number, 'error' => $e->getMessage()]);

            return ['handled' => true, 'success' => false, 'error_code' => 'PG_API_ERROR', 'error_message' => $e->getMessage()];
        }
    }

    /**
     * 부분 취소 가능 여부 — 주문 판정과 같은 본문(`DecidesPartialCancel`): 가상계좌는 전액만, 휴대폰은 결제한 달에만.
     * 개인결제에는 에스크로가 없다.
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

        $method = (string) $transaction->payment_method;

        return $this->partialCancelAllowed($method, $transaction->paid_at, $method === 'vbank', false);
    }

    /**
     * 승인 때 남긴 MID·모드로 서명 컨텍스트를 되돌립니다.
     *
     * @param  NicePaymentsApiService  $api  API
     * @param  PersonalPaymentTransaction  $transaction  거래
     * @return void
     */
    private function restoreCredentials(NicePaymentsApiService $api, PersonalPaymentTransaction $transaction): void
    {
        $raw = is_array($transaction->raw_response) ? $transaction->raw_response : [];
        $mid = trim((string) ($raw['mid'] ?? ''));

        if ($mid !== '' && array_key_exists('is_test_mode', $raw)) {
            $api->useStoredCredentials((bool) $raw['is_test_mode'], $mid);
        }
    }
}
