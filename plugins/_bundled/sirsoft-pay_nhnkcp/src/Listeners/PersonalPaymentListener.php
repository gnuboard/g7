<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentGatewayBridge;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\PayNhnkcp\Concerns\DecidesPartialCancel;
use Plugins\Sirsoft\PayNhnkcp\Services\NhnKcpApiService;
use Plugins\Sirsoft\PayNhnkcp\Services\RestKcpTransport;

/**
 * 개인결제(PP 채번) NHN KCP 환불·가상계좌 닫기·부분 취소 판정 리스너
 *
 * 승인·이중 승인 취소는 `PersonalPaymentApproveListener` 가 맡는다. 환불은 결제 시도의 PG 몫(마일리지를 뺀 금액) 기준으로
 * 부분/전액을 가른다 — 클레임 결제 환급 리스너와 같은 취소 API·같은 자격증명 복원 순서·같은 환불 락이다.
 * 현금영수증 공급자는 별도 작업 범위라 여기서 붙이지 않는다.
 */
class PersonalPaymentListener implements HookListenerInterface
{
    use DecidesPartialCancel;

    private const PG_PROVIDER_ID = 'nhnkcp';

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

        $tno = (string) $transaction->transaction_id;
        if ($tno === '') {
            return $this->failure('MISSING_TNO', __('sirsoft-pay_nhnkcp::messages.refund.missing_tid'));
        }

        $lock = Cache::lock('nhnkcp:personal-refund:'.$payment->id, RestKcpTransport::LOCK_TTL_SECONDS);
        if (! $lock->get()) {
            return $this->failure('REFUND_IN_PROGRESS', __('sirsoft-pay_nhnkcp::messages.refund.in_progress'));
        }

        try {
            $api = app(NhnKcpApiService::class);
            $this->restoreCredentials($api, $transaction);

            $record = $this->bridge->describePersonalPayment($payment);
            $cancelAmt = (int) round($amount);
            $paidLocal = (int) round((float) $transaction->pg_amount);
            $previous = (int) round($record->pgRefundedAmount);
            $isPartial = $previous > 0 || $cancelAmt < $paidLocal;

            $response = $api->cancelPayment(
                $tno,
                (string) $payment->payment_number,
                $cancelAmt,
                $reason ?? __('sirsoft-pay_nhnkcp::messages.refund.default_reason'),
                $isPartial,
                max($cancelAmt, $paidLocal - $previous),
            );

            Log::info('KCP: personal payment refund success', ['payment_number' => $payment->payment_number, 'tno' => $tno, 'cancel_amt' => $cancelAmt, 'idempotency_key' => $idempotencyKey]);

            return ['handled' => true, 'success' => true, 'transaction_id' => (string) ($response['tno'] ?? $tno), 'error_code' => null, 'error_message' => null];
        } catch (\Exception $e) {
            Log::error('KCP: personal payment refund failed', ['payment_number' => $payment->payment_number, 'tno' => $tno, 'error' => $e->getMessage()]);

            return $this->failure('PG_API_ERROR', $e->getMessage());
        } finally {
            $lock->release();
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

        $tno = (string) $transaction->transaction_id;
        $issued = (int) round((float) $transaction->pg_amount);
        if ($tno === '') {
            return ['handled' => true, 'success' => true, 'error_code' => null, 'error_message' => null];
        }

        try {
            $api = app(NhnKcpApiService::class);
            $this->restoreCredentials($api, $transaction);
            $api->cancelPayment($tno, (string) $payment->payment_number, $issued, __('sirsoft-pay_nhnkcp::messages.vbank_close_reason'), false, $issued, null);

            return ['handled' => true, 'success' => true, 'error_code' => null, 'error_message' => null];
        } catch (\Throwable $e) {
            Log::warning('KCP: personal payment vbank close failed', ['payment_number' => $payment->payment_number, 'error' => $e->getMessage()]);

            return ['handled' => true, 'success' => false, 'error_code' => 'PG_API_ERROR', 'error_message' => $e->getMessage()];
        }
    }

    /**
     * 부분 취소 가능 여부 — 주문 판정(`PaymentRefundListener::supportsPartialCancel`)과 같은 본문을 공유한다
     * (`DecidesPartialCancel` — 입금된 가상계좌는 전액만, 휴대폰은 결제한 달에만). 개인결제에는 에스크로가 없다.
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
     * 승인 때 남긴 자격증명(테스트 모드·site_cd)으로 되돌립니다.
     *
     * @param  NhnKcpApiService  $api  API
     * @param  PersonalPaymentTransaction  $transaction  거래
     * @return void
     */
    private function restoreCredentials(NhnKcpApiService $api, PersonalPaymentTransaction $transaction): void
    {
        $raw = is_array($transaction->raw_response) ? $transaction->raw_response : [];

        if (array_key_exists('is_test_mode', $raw) && ! empty($raw['site_cd'])) {
            $api->useStoredCredentials((bool) $raw['is_test_mode'], (string) $raw['site_cd']);
        }
    }

    /**
     * 실패 결과
     *
     * @param  string  $code  코드
     * @param  string|null  $message  문구
     * @return array 결과
     */
    private function failure(string $code, ?string $message): array
    {
        return ['handled' => true, 'success' => false, 'transaction_id' => null, 'error_code' => $code, 'error_message' => $message];
    }
}
