<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\Tosspayments\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentGatewayBridge;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentRefund;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\Tosspayments\Concerns\DecidesPartialCancel;
use Plugins\Sirsoft\Tosspayments\Exceptions\TossPaymentsApiException;
use Plugins\Sirsoft\Tosspayments\Services\TossPaymentsApiService;

/**
 * 개인결제(PP 채번) 토스페이먼츠 연동 리스너
 *
 * 이커머스 모듈의 개인결제 필터(`personal_payment.approve`·`void_approval`·`refund`·`close_vbank`·
 * `supports_partial_cancel`)를 구현한다. 모양은 클레임 추가결제 리스너와 같고, 다른 점은 둘이다.
 * ① 가상계좌를 받는다 — 승인 응답이 `WAITING_FOR_DEPOSIT` 이면 발급 정보를 돌려주고 입금은 웹훅이 반영한다.
 * ② 대조 금액은 시도(거래)의 PG 청구액이다(마일리지를 뺀 몫) — 브리지 `resolvePersonalPaymentCharge()` 가 계산한다.
 *
 * 계약은 이커머스 모듈 `docs/api/personal-payments.md` 「결제 플러그인 연동 계약」이 단일 출처다.
 */
class PersonalPaymentListener implements HookListenerInterface
{
    use DecidesPartialCancel;

    private const PG_PROVIDER_ID = 'tosspayments';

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
            'sirsoft-ecommerce.personal_payment.approve' => ['method' => 'processApprove', 'type' => 'filter', 'priority' => 10],
            'sirsoft-ecommerce.personal_payment.void_approval' => ['method' => 'voidApproval', 'type' => 'filter', 'priority' => 10],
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
     * PG 승인 (`personal_payment.approve`)
     *
     * @param  array  $result  기본 결과
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  이번 시도
     * @param  array  $callback  콜백 파라미터 (paymentKey·orderId·amount)
     * @return array 승인 결과
     */
    public function processApprove(array $result, PersonalPayment $payment, PersonalPaymentTransaction $transaction, array $callback): array
    {
        if ($transaction->pg_provider !== self::PG_PROVIDER_ID) {
            return $result;
        }

        $paymentKey = (string) ($callback['paymentKey'] ?? '');
        $orderId = (string) ($callback['orderId'] ?? '');
        $amount = (int) ($callback['amount'] ?? 0);

        if ($paymentKey === '' || $orderId === '' || $amount <= 0) {
            return $this->failure('INVALID_CALLBACK', __('sirsoft-tosspayments::messages.claim.invalid_callback'));
        }

        if ($orderId !== $payment->payment_number) {
            return $this->failure('ORDER_ID_MISMATCH', __('sirsoft-tosspayments::messages.claim.order_id_mismatch'));
        }

        // 승인 전 대조 — 결제창이 열린 사이 금액이 바뀌었으면 승인하지 않는다(승인 뒤 거절은 망취소 왕복이 생긴다).
        $charge = $this->bridge->resolvePersonalPaymentCharge($payment, $transaction);
        if ($amount !== $charge->minorUnitAmount) {
            Log::warning('토스페이먼츠 개인결제 승인 전 금액 불일치', [
                'payment_number' => $payment->payment_number,
                'callback_amount' => $amount,
                'expected' => $charge->minorUnitAmount,
            ]);

            return $this->failure('AMOUNT_MISMATCH', __('sirsoft-tosspayments::messages.claim.amount_mismatch'));
        }

        try {
            $api = $this->api();
            $response = $api->confirmPayment($paymentKey, $orderId, $amount);
            $approved = isset($response['totalAmount']) && is_numeric($response['totalAmount']) ? (int) $response['totalAmount'] : null;
            $responseOrderId = (string) ($response['orderId'] ?? '');

            if ($approved !== $amount || ($responseOrderId !== '' && $responseOrderId !== $payment->payment_number)) {
                $this->cancelQuietly($api, $paymentKey, $payment);

                return $this->failure('AMOUNT_MISMATCH', __('sirsoft-tosspayments::messages.claim.amount_mismatch'), $response);
            }

            $card = is_array($response['card'] ?? null) ? $response['card'] : [];
            $base = [
                'handled' => true,
                'success' => true,
                'transaction_id' => (string) ($response['paymentKey'] ?? $paymentKey),
                'paid_amount' => $approved,
                'approval_number' => $card['approveNo'] ?? null,
                'card_name' => isset($card['issuerCode']) ? (string) $card['issuerCode'] : null,
                'card_number_masked' => $card['number'] ?? null,
                'installment_months' => isset($card['installmentPlanMonths']) ? (int) $card['installmentPlanMonths'] : null,
                'receipt_url' => $response['receipt']['url'] ?? null,
                // 결제창(계좌이체·가상계좌)에서 고객이 신청해 토스가 스스로 발급한 현금영수증 — 다시 발급하지 않도록 기록만 한다(4-F).
                'cash_receipt' => $this->pgIssuedCashReceipt($response),
                'raw_response' => $response,
                'error_code' => null,
                'error_message' => null,
            ];

            // 가상계좌 — 발급만 된 상태다. 입금은 입금 통보 웹훅이 반영한다.
            if (($response['status'] ?? '') === 'WAITING_FOR_DEPOSIT') {
                $vbank = is_array($response['virtualAccount'] ?? null) ? $response['virtualAccount'] : [];
                $due = null;
                if (! empty($vbank['dueDate'])) {
                    try {
                        $due = Carbon::parse((string) $vbank['dueDate'])->utc()->toIso8601String();
                    } catch (\Throwable) {
                        $due = null;
                    }
                }

                return $base + ['status' => 'waiting_deposit', 'vbank' => [
                    'bank_name' => (string) ($vbank['bank'] ?? $vbank['bankCode'] ?? ''),
                    'account_number' => (string) ($vbank['accountNumber'] ?? ''),
                    'account_holder' => (string) ($vbank['customerName'] ?? ''),
                    'due_at' => $due,
                ]];
            }

            return $base + ['status' => 'paid'];
        } catch (\Exception $e) {
            $pgCode = $e instanceof TossPaymentsApiException ? $e->getPgCode() : null;

            Log::error('토스페이먼츠 개인결제 승인 실패', [
                'payment_number' => $payment->payment_number,
                'pg_code' => $pgCode,
                'error' => $e->getMessage(),
            ]);

            return $this->failure($pgCode ?? 'PG_API_ERROR', $e->getMessage(), $e instanceof TossPaymentsApiException ? $e->getPgBody() : null);
        }
    }

    /**
     * 승인 뒤 거절한 결제를 취소합니다. (`personal_payment.void_approval` — 이중 승인·금액 불일치)
     *
     * @param  array  $result  기본 결과
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  시도
     * @param  array  $callback  콜백
     * @param  array  $approveResult  승인 결과
     * @return array 결과
     */
    public function voidApproval(array $result, PersonalPayment $payment, PersonalPaymentTransaction $transaction, array $callback, array $approveResult): array
    {
        if ($transaction->pg_provider !== self::PG_PROVIDER_ID) {
            return $result;
        }

        $paymentKey = (string) ($approveResult['transaction_id'] ?? '') ?: (string) ($callback['paymentKey'] ?? '');

        if ($paymentKey === '') {
            return ['handled' => true, 'success' => false, 'error_code' => 'MISSING_PAYMENT_KEY', 'error_message' => null];
        }

        $ok = $this->cancelQuietly($this->api(), $paymentKey, $payment);

        return ['handled' => true, 'success' => $ok, 'error_code' => $ok ? null : 'PG_API_ERROR', 'error_message' => null];
    }

    /**
     * PG 환불 (`personal_payment.refund`) — 부분 환불은 금액을 명시한다(토스: 미지정 = 전액).
     *
     * @param  array  $result  기본 결과
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  결제 완료 거래
     * @param  float  $amount  PG 몫 (기준 통화)
     * @param  string|null  $reason  사유
     * @param  string  $idempotencyKey  멱등 키 (환불 번호)
     * @param  PersonalPaymentRefund|null  $refund  환불 행 (가상계좌 환불 계좌)
     * @return array 결과
     */
    public function processRefund(array $result, PersonalPayment $payment, PersonalPaymentTransaction $transaction, float $amount, ?string $reason, string $idempotencyKey, ?PersonalPaymentRefund $refund = null): array
    {
        if ($transaction->pg_provider !== self::PG_PROVIDER_ID) {
            return $result;
        }

        $paymentKey = (string) $transaction->transaction_id;
        if ($paymentKey === '') {
            return ['handled' => true, 'success' => false, 'transaction_id' => null, 'error_code' => 'MISSING_PAYMENT_KEY', 'error_message' => __('sirsoft-tosspayments::messages.refund.missing_payment_key')];
        }

        $charge = $this->bridge->resolvePersonalPaymentCharge($payment, $transaction);
        $cancelMinor = (int) round($amount * ($charge->minorUnitAmount / max(0.01, (float) $transaction->pg_amount)));
        $isPartial = (float) $payment->refunded_amount > 0 || $cancelMinor < $charge->minorUnitAmount;

        try {
            $response = $this->api()->cancelPayment(
                $paymentKey,
                $reason ?? __('sirsoft-tosspayments::messages.refund.default_reason'),
                $isPartial ? $cancelMinor : null,
                null,
                null,
                $idempotencyKey,
            );

            $cancels = is_array($response['cancels'] ?? null) ? $response['cancels'] : [];
            $last = $cancels !== [] ? end($cancels) : [];

            return ['handled' => true, 'success' => true, 'transaction_id' => (string) ($last['transactionKey'] ?? $paymentKey), 'error_code' => null, 'error_message' => null];
        } catch (\Exception $e) {
            Log::error('토스페이먼츠 개인결제 환불 실패', ['payment_number' => $payment->payment_number, 'error' => $e->getMessage()]);

            return [
                'handled' => true,
                'success' => false,
                'transaction_id' => null,
                'error_code' => $e instanceof TossPaymentsApiException ? ($e->getPgCode() ?? 'PG_API_ERROR') : 'PG_API_ERROR',
                'error_message' => $e->getMessage(),
            ];
        }
    }

    /**
     * 입금 전 가상계좌를 닫습니다. (`personal_payment.close_vbank` — 결제 전 취소·만료)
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

        if ((string) $transaction->transaction_id === '') {
            return ['handled' => true, 'success' => true, 'error_code' => null, 'error_message' => null];
        }

        try {
            $this->api()->cancelPayment((string) $transaction->transaction_id, __('sirsoft-ecommerce::messages.vbank_close_reason'));

            return ['handled' => true, 'success' => true, 'error_code' => null, 'error_message' => null];
        } catch (\Throwable $e) {
            Log::warning('토스페이먼츠 개인결제 가상계좌 닫기 실패', ['payment_number' => $payment->payment_number, 'error' => $e->getMessage()]);

            return ['handled' => true, 'success' => false, 'error_code' => 'PG_API_ERROR', 'error_message' => $e->getMessage()];
        }
    }

    /**
     * 부분 취소 가능 여부 — 주문 결제 판정과 같은 본문(휴대폰은 결제한 달에만, 가상계좌는 막지 않음).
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

        // 주문 판정(`PaymentRefundListener::supportsPartialCancel`)과 같은 본문 — 개인결제에는 에스크로가 없다.
        $method = (string) $transaction->payment_method;

        return $this->partialCancelAllowed($method, $transaction->paid_at, $method === 'vbank', false);
    }

    /**
     * 승인 응답에서 토스 결제창이 스스로 발급한 현금영수증 정보를 꺼냅니다.
     *
     * 키 이름은 모듈 현금영수증 발급 필터(`personal_payment.cash_receipt_issue`) 결과와 맞춘다(receipt_key·receipt_url·issue_number).
     * 토스가 발급하지 않았으면(신청 없음·카드 결제) null 이다.
     *
     * @param  array  $response  승인 응답
     * @return array{issued_by_pg: true, provider: string, type: string|null, receipt_key: string, issue_number: string|null, receipt_url: string|null, amount: int|null, tax_free_amount: int|null}|null 발급 정보
     */
    private function pgIssuedCashReceipt(array $response): ?array
    {
        $receipt = is_array($response['cashReceipt'] ?? null) ? $response['cashReceipt'] : [];
        $receiptKey = trim((string) ($receipt['receiptKey'] ?? ''));

        if ($receiptKey === '') {
            return null;
        }

        return [
            'issued_by_pg' => true,
            'provider' => self::PG_PROVIDER_ID,
            'type' => isset($receipt['type']) ? (string) $receipt['type'] : null,
            'receipt_key' => $receiptKey,
            'issue_number' => isset($receipt['issueNumber']) ? (string) $receipt['issueNumber'] : null,
            'receipt_url' => isset($receipt['receiptUrl']) ? (string) $receipt['receiptUrl'] : null,
            'amount' => isset($receipt['amount']) && is_numeric($receipt['amount']) ? (int) $receipt['amount'] : null,
            'tax_free_amount' => isset($receipt['taxFreeAmount']) && is_numeric($receipt['taxFreeAmount']) ? (int) $receipt['taxFreeAmount'] : null,
        ];
    }

    /**
     * 승인을 조용히 취소합니다. (보상 — 실패해도 흐름 지속)
     *
     * @param  TossPaymentsApiService  $api  API
     * @param  string  $paymentKey  결제 키
     * @param  PersonalPayment  $payment  개인결제 (로그)
     * @return bool 성공 여부
     */
    private function cancelQuietly(TossPaymentsApiService $api, string $paymentKey, PersonalPayment $payment): bool
    {
        try {
            $api->cancelPayment($paymentKey, __('sirsoft-tosspayments::messages.claim.amount_mismatch_cancel_reason'));

            return true;
        } catch (\Exception $e) {
            Log::error('토스페이먼츠 개인결제 보상 취소 실패 — 수동 취소 필요', ['payment_number' => $payment->payment_number, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * 실패 결과
     *
     * @param  string  $code  코드
     * @param  string|null  $message  문구
     * @param  array|null  $raw  원응답
     * @return array 결과
     */
    private function failure(string $code, ?string $message, ?array $raw = null): array
    {
        return ['handled' => true, 'success' => false, 'status' => null, 'transaction_id' => null, 'paid_amount' => null, 'raw_response' => $raw, 'error_code' => $code, 'error_message' => $message];
    }

    /**
     * API 서비스
     *
     * @return TossPaymentsApiService API
     */
    protected function api(): TossPaymentsApiService
    {
        return app(TossPaymentsApiService::class);
    }
}
