<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Enums\CashReceiptIssueStatus;
use Modules\Sirsoft\Ecommerce\Enums\CashReceiptTransactionType;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTaxTypeEnum;
use Modules\Sirsoft\Ecommerce\Exceptions\PersonalPaymentException;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentCashReceipt;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\PersonalPaymentRepositoryInterface;

/**
 * 개인결제 현금영수증 서비스 (F)
 *
 * 주문용 `CashReceiptService` 와 같은 흐름이다 — 결제 화면 신청 → 거래 확정(계좌이체 승인·가상계좌 입금·무통장 입금
 * 확인) 때 자동 발급 → 관리자 발급·취소·재발급 → 부분 환불이면 발급분을 취소하고 남은 금액으로 재발급.
 *
 * 공급자 호출은 개인결제 전용 필터 두 개로 한다(주문 필터는 `Order` 를 받으므로 섞지 않는다):
 * `sirsoft-ecommerce.personal_payment.cash_receipt_issue (result, PersonalPayment, providerId, payload)`
 * `sirsoft-ecommerce.personal_payment.cash_receipt_cancel (result, PersonalPayment, providerId, receiptKey)`
 * payload 는 주문용과 같은 키다(`order_number` 자리에 PP 번호, `issue_sequence` 회차).
 *
 * 「건당 활성 발급 1건」은 DB 파생 키 UNIQUE 가 강제한다 — 겹친 요청의 두 번째 예약은 INSERT 에서 실패하고 PG 를 부르지 않는다.
 */
class PersonalPaymentCashReceiptService
{
    /** 현금영수증 대상 결제수단 */
    public const METHODS = ['bank', 'vbank', 'dbank'];

    /**
     * @param  PersonalPaymentRepositoryInterface  $repository  개인결제 저장소
     * @param  EcommerceSettingsService  $settings  쇼핑몰 설정
     */
    public function __construct(
        private PersonalPaymentRepositoryInterface $repository,
        private EcommerceSettingsService $settings,
    ) {}

    /**
     * 현금영수증 공급자를 반환합니다. (없으면 null — 결제 화면 신청 칸을 숨긴다)
     *
     * @return string|null 공급자 id
     */
    public function provider(): ?string
    {
        return $this->settings->getCashReceiptProvider();
    }

    /**
     * 결제 완료 때 고객 신청분을 자동 발급합니다. (현금성 수단·신청이 있을 때만)
     *
     * @param  PersonalPayment  $payment  결제 완료 개인결제
     * @param  PersonalPaymentTransaction  $transaction  결제 완료 거래
     * @return PersonalPaymentCashReceipt|null 발급 이력
     */
    public function issueOnPaid(PersonalPayment $payment, PersonalPaymentTransaction $transaction): ?PersonalPaymentCashReceipt
    {
        $request = $transaction->cash_receipt_request;

        if (! in_array($transaction->payment_method, self::METHODS, true) || ! is_array($request) || empty($request['identifier_encrypted'])) {
            return null;
        }

        try {
            return $this->issue($payment, $transaction, (string) $request['type'], decrypt((string) $request['identifier_encrypted']), $request['identifier_type'] ?? null);
        } catch (\Throwable $e) {
            // 자동 발급 실패가 결제 완료를 되돌리지 않는다 — 이력(실패)과 로그로 남기고 관리자가 다시 발급한다.
            Log::warning('[personal_payment.cash_receipt] 자동 발급 실패', ['payment_number' => $payment->payment_number, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * PG 결제창이 스스로 발급한 현금영수증을 이력으로 기록합니다. (4-F — 발급 요청은 다시 보내지 않는다, 주문 syncFromOrder 와 같은 판정)
     *
     * 승인 결과의 `cash_receipt`(플러그인이 싣는다: issued_by_pg·provider·type·receipt_key·issue_number·receipt_url·amount·tax_free_amount)를
     * 완료 이력 1건으로 남긴다. 이렇게 기록된 건은 자동 발급(issueOnPaid)을 건너뛰어 이중 발급을 막는다.
     *
     * @param  PersonalPayment  $payment  결제 완료 개인결제
     * @param  PersonalPaymentTransaction  $transaction  결제 완료 거래
     * @param  array<string, mixed>  $info  승인 결과의 cash_receipt
     * @return PersonalPaymentCashReceipt|null 기록한 이력 (현금성 수단이 아니면 null)
     */
    public function recordIssuedByPg(PersonalPayment $payment, PersonalPaymentTransaction $transaction, array $info): ?PersonalPaymentCashReceipt
    {
        if (! in_array($transaction->payment_method, self::METHODS, true)) {
            return null;
        }

        $type = (string) ($info['type'] ?? '');
        $receiptType = (str_contains($type, '지출') || stripos($type, 'expense') !== false || stripos($type, 'business') !== false) ? 'expense' : 'income';
        $receiptKey = isset($info['receipt_key']) && $info['receipt_key'] !== '' ? (string) $info['receipt_key'] : null;

        try {
            return $this->repository->createCashReceipt([
                'personal_payment_id' => $payment->id,
                'transaction_id' => $transaction->id,
                'provider' => (string) ($info['provider'] ?? $transaction->pg_provider ?? ''),
                'receipt_key' => $receiptKey,
                'transaction_type' => CashReceiptTransactionType::ISSUE->value,
                'receipt_type' => $receiptType,
                'amount' => isset($info['amount']) && is_numeric($info['amount']) ? (float) $info['amount'] : (float) $transaction->pg_amount,
                'tax_free_amount' => isset($info['tax_free_amount']) && is_numeric($info['tax_free_amount']) ? (float) $info['tax_free_amount'] : 0.0,
                'receipt_url' => $info['receipt_url'] ?? null,
                'issue_number' => $info['issue_number'] ?? null,
                'issue_status' => CashReceiptIssueStatus::COMPLETED->value,
                'issued_at' => now(),
                // 키가 없는 PG 발급분은 여기서 취소할 수 없으므로 활성 슬롯을 잡지 않는다(issue() 의 같은 규칙).
                'slot_released_at' => $receiptKey === null ? now() : null,
                'raw_response' => ['issued_by_pg' => true, 'type' => $type !== '' ? $type : null],
            ]);
        } catch (\Throwable $e) {
            Log::warning('[personal_payment.cash_receipt] PG 발급분 기록 실패', ['payment_number' => $payment->payment_number, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * 고객이 결제 완료 뒤 직접 신청할 수 있는지 확인합니다. (설정 `cash_receipt_self_issue`)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return bool 신청 가능이면 true
     */
    public function canSelfRequest(PersonalPayment $payment): bool
    {
        if (! $payment->status->isRefundable() || $this->provider() === null || ! (bool) $this->settings->getSetting('order_settings.cash_receipt_self_issue', false)) {
            return false;
        }

        $paid = $this->repository->paidTransaction((int) $payment->id);

        return $paid !== null && in_array($paid->payment_method, self::METHODS, true) && $this->repository->activeCashReceipt((int) $payment->id) === null;
    }

    /**
     * 신청·발급 요약을 반환합니다. (결제 화면·관리자 상세)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return array<string, mixed>|null 활성 발급 (없으면 null)
     */
    public function summary(PersonalPayment $payment): ?array
    {
        $active = $this->repository->activeCashReceipt((int) $payment->id);

        if ($active === null) {
            return null;
        }

        return [
            'receipt_type' => $active->receipt_type?->value,
            'amount' => (float) $active->amount,
            'identifier_masked' => $active->identifier_masked,
            'issue_number' => $active->issue_number,
            'receipt_url' => $active->receipt_url,
            'issued_at' => $active->issued_at?->toIso8601String(),
        ];
    }

    /**
     * 고객이 결제 완료 뒤 직접 신청합니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  string  $type  income·expense
     * @param  string  $identifier  식별번호
     * @param  string|null  $identifierType  phone·business·card
     * @return PersonalPaymentCashReceipt 발급 이력
     *
     * @throws PersonalPaymentException 신청할 수 없을 때
     */
    public function requestByCustomer(PersonalPayment $payment, string $type, string $identifier, ?string $identifierType): PersonalPaymentCashReceipt
    {
        if (! $this->canSelfRequest($payment)) {
            throw PersonalPaymentException::of('cash_receipt_not_available', 422);
        }

        return $this->issueWithNewIdentifier($payment, $type, $identifier, $identifierType);
    }

    /**
     * 관리자가 발급합니다. (식별번호를 새로 받거나, 비우면 고객 신청값으로)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  string  $type  income·expense
     * @param  string|null  $identifier  식별번호
     * @param  string|null  $identifierType  식별 종류
     * @return PersonalPaymentCashReceipt 발급 이력
     *
     * @throws PersonalPaymentException 발급할 수 없을 때
     */
    public function adminIssue(PersonalPayment $payment, string $type, ?string $identifier, ?string $identifierType): PersonalPaymentCashReceipt
    {
        if (! $payment->status->isRefundable() || $this->provider() === null) {
            throw PersonalPaymentException::of('cash_receipt_not_available', 422);
        }

        if ($this->repository->activeCashReceipt((int) $payment->id) !== null) {
            throw PersonalPaymentException::of('cash_receipt_already_issued', 409);
        }

        if ($identifier === null || trim($identifier) === '') {
            $paid = $this->repository->paidTransaction((int) $payment->id);
            $request = $paid?->cash_receipt_request;

            if ($paid === null || ! is_array($request) || empty($request['identifier_encrypted'])) {
                throw PersonalPaymentException::of('cash_receipt_identifier_required', 422, [], ['field' => 'identifier']);
            }

            return $this->issue($payment, $paid, $type, decrypt((string) $request['identifier_encrypted']), $request['identifier_type'] ?? null);
        }

        return $this->issueWithNewIdentifier($payment, $type, $identifier, $identifierType);
    }

    /**
     * 새 식별번호를 결제 완료 거래의 신청값으로 남기고 발급합니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  string  $type  유형
     * @param  string  $identifier  식별번호
     * @param  string|null  $identifierType  식별 종류
     * @return PersonalPaymentCashReceipt 발급 이력
     *
     * @throws PersonalPaymentException 결제 완료 거래가 현금성이 아닐 때
     */
    private function issueWithNewIdentifier(PersonalPayment $payment, string $type, string $identifier, ?string $identifierType): PersonalPaymentCashReceipt
    {
        $paid = $this->repository->paidTransaction((int) $payment->id);

        if ($paid === null || ! in_array($paid->payment_method, self::METHODS, true)) {
            throw PersonalPaymentException::of('cash_receipt_not_available', 422);
        }

        $digits = preg_replace('/\D/', '', $identifier) ?? '';
        if ($digits === '') {
            throw PersonalPaymentException::of('cash_receipt_identifier_required', 422, [], ['field' => 'identifier']);
        }

        $this->repository->updateTransaction($paid, ['cash_receipt_request' => [
            'type' => $type,
            'identifier_type' => $identifierType ?? ($type === 'expense' ? 'business' : 'phone'),
            'identifier_masked' => $this->mask($digits),
            'identifier_encrypted' => encrypt($digits),
        ]]);

        return $this->issue($payment, $paid->refresh(), $type, $digits, $identifierType);
    }

    /**
     * 발급합니다. (활성 발급이 있으면 그대로 돌려준다)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  결제 완료 거래
     * @param  string  $type  income·expense
     * @param  string  $identifier  식별번호 (숫자)
     * @param  string|null  $identifierType  식별 종류
     * @return PersonalPaymentCashReceipt 발급 이력
     *
     * @throws PersonalPaymentException 발급할 금액이 없을 때
     */
    public function issue(PersonalPayment $payment, PersonalPaymentTransaction $transaction, string $type, string $identifier, ?string $identifierType): PersonalPaymentCashReceipt
    {
        $provider = $this->provider();
        if ($provider === null) {
            throw PersonalPaymentException::of('cash_receipt_not_available', 422);
        }

        $amount = $this->issuableAmount($payment, $transaction);
        if ($amount <= 0) {
            throw PersonalPaymentException::of('cash_receipt_no_amount', 422);
        }

        $isTaxFree = $payment->tax_type === PersonalPaymentTaxTypeEnum::TAX_FREE;
        $taxFree = $isTaxFree ? $amount : 0.0;
        $vat = $isTaxFree ? 0.0 : floor($amount / 11);

        try {
            $reserved = $this->repository->createCashReceipt([
                'personal_payment_id' => $payment->id,
                'transaction_id' => $transaction->id,
                'provider' => $provider,
                'transaction_type' => CashReceiptTransactionType::ISSUE->value,
                'receipt_type' => $type,
                'amount' => $amount,
                'tax_free_amount' => $taxFree,
                'identifier_masked' => $this->mask($identifier),
                'issue_status' => CashReceiptIssueStatus::IN_PROGRESS->value,
            ]);
        } catch (QueryException $e) {
            // 활성 발급 UNIQUE 충돌 — 다른 요청이 이미 발급(또는 진행)했다. PG 를 다시 부르지 않는다.
            $active = $this->repository->activeCashReceipt((int) $payment->id);
            if ($active !== null) {
                return $active;
            }

            throw PersonalPaymentException::of('cash_receipt_in_progress', 409);
        }

        $sequence = $this->repository->countCashReceiptIssuesUpTo((int) $payment->id, (int) $reserved->id);

        $payload = [
            'type' => $type,
            'identifier' => $identifier,
            'identifier_type' => $identifierType ?? ($type === 'expense' ? 'business' : 'phone'),
            'amount' => (int) round($amount),
            'tax_free_amount' => (int) round($taxFree),
            'vat_amount' => (int) $vat,
            'order_name' => mb_substr((string) $payment->title, 0, 100),
            'order_number' => $payment->payment_number,
            'issue_sequence' => $sequence,
            // 개인결제에는 주문 구매자 연락처 계약이 없어 받는 사람 스냅숏을 함께 싣는다(구매자 정보를 요구하는 공급자용)
            'buyer_name' => (string) $payment->recipient_name,
            'buyer_email' => (string) ($payment->recipient_email ?? ''),
            'buyer_phone' => (string) $payment->recipient_phone,
        ];

        try {
            $result = HookManager::applyFilters(
                'sirsoft-ecommerce.personal_payment.cash_receipt_issue',
                ['success' => false, 'error_code' => 'NO_PROVIDER_HANDLED', 'error_message' => __('sirsoft-ecommerce::cash_receipt.errors.no_provider_handled'), 'receipt_key' => null, 'receipt_url' => null, 'issue_number' => null, 'raw_response' => null],
                $payment,
                $provider,
                $payload,
            );
        } catch (\Throwable $e) {
            $result = ['success' => false, 'error_code' => 'PROVIDER_EXCEPTION', 'error_message' => $e->getMessage()];
        }

        $succeeded = (bool) ($result['success'] ?? false);
        $receiptKey = $result['receipt_key'] ?? null;

        $receipt = $this->repository->updateCashReceipt($reserved, [
            'receipt_key' => $receiptKey,
            'receipt_url' => $result['receipt_url'] ?? null,
            'issue_number' => $result['issue_number'] ?? null,
            'issue_status' => $succeeded ? CashReceiptIssueStatus::COMPLETED->value : CashReceiptIssueStatus::FAILED->value,
            'error_code' => $succeeded ? null : ($result['error_code'] ?? null),
            'error_message' => $succeeded ? null : ($result['error_message'] ?? null),
            'issued_at' => $succeeded ? now() : null,
            // 영수증 키 없이 성공한 발급은 취소 대상을 특정할 수 없어 슬롯을 놓는다(주문과 같은 규칙).
            'slot_released_at' => $succeeded && ($receiptKey === null || $receiptKey === '') ? now() : null,
            'raw_response' => is_array($result['raw_response'] ?? null) ? $result['raw_response'] : null,
        ]);

        HookManager::doAction('sirsoft-ecommerce.personal_payment.after_cash_receipt', $payment, $receipt, 'issue', $succeeded);

        return $receipt;
    }

    /**
     * 관리자가 발급된 현금영수증을 취소합니다.
     *
     * 발급이 실패했거나(FAILED) 이미 취소해 유효한 발급이 없으면 오류로 알린다 — 「취소했습니다」로 답하면
     * 운영자가 없는 영수증을 취소한 줄 안다. 환불·재발급이 부르는 `cancelActive()` 는 취소할 것이 없어도 성공이다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return bool 취소했으면 true (공급자가 거절하면 false)
     *
     * @throws PersonalPaymentException 유효한 발급이 없을 때
     */
    public function adminCancel(PersonalPayment $payment): bool
    {
        if ($this->repository->activeCashReceipt((int) $payment->id) === null) {
            throw PersonalPaymentException::of('cash_receipt_not_issued', 422);
        }

        return $this->cancelActive($payment);
    }

    /**
     * 활성 발급을 취소합니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return bool 취소했거나 취소할 것이 없으면 true
     */
    public function cancelActive(PersonalPayment $payment): bool
    {
        $active = $this->repository->activeCashReceipt((int) $payment->id);

        if ($active === null) {
            return true;
        }

        $cancel = $this->repository->createCashReceipt([
            'personal_payment_id' => $payment->id,
            'transaction_id' => $active->transaction_id,
            'provider' => $active->provider,
            'receipt_key' => $active->receipt_key,
            'transaction_type' => CashReceiptTransactionType::CANCEL->value,
            'receipt_type' => $active->receipt_type?->value,
            'amount' => (float) $active->amount,
            'tax_free_amount' => (float) $active->tax_free_amount,
            'identifier_masked' => $active->identifier_masked,
            'issue_status' => CashReceiptIssueStatus::IN_PROGRESS->value,
            'cancel_target_id' => $active->id,
        ]);

        try {
            $result = HookManager::applyFilters(
                'sirsoft-ecommerce.personal_payment.cash_receipt_cancel',
                ['success' => false, 'error_code' => 'NO_PROVIDER_HANDLED', 'error_message' => __('sirsoft-ecommerce::cash_receipt.errors.no_provider_handled'), 'receipt_key' => null, 'raw_response' => null],
                $payment,
                (string) $active->provider,
                (string) $active->receipt_key,
            );
        } catch (\Throwable $e) {
            $result = ['success' => false, 'error_code' => 'PROVIDER_EXCEPTION', 'error_message' => $e->getMessage()];
        }

        $succeeded = (bool) ($result['success'] ?? false);

        $this->repository->updateCashReceipt($cancel, [
            'issue_status' => $succeeded ? CashReceiptIssueStatus::COMPLETED->value : CashReceiptIssueStatus::FAILED->value,
            'error_code' => $succeeded ? null : ($result['error_code'] ?? null),
            'error_message' => $succeeded ? null : ($result['error_message'] ?? null),
            'issued_at' => $succeeded ? now() : null,
            'raw_response' => is_array($result['raw_response'] ?? null) ? $result['raw_response'] : null,
        ]);

        if ($succeeded) {
            $this->repository->updateCashReceipt($active, ['slot_released_at' => now()]);
        }

        HookManager::doAction('sirsoft-ecommerce.personal_payment.after_cash_receipt', $payment, $cancel, 'cancel', $succeeded);

        return $succeeded;
    }

    /**
     * 활성 발급을 취소하고 남은 금액으로 다시 발급합니다. (관리자 재발급·부분 환불)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return PersonalPaymentCashReceipt|null 새 발급 이력 (발급할 금액이 없으면 null)
     *
     * @throws PersonalPaymentException 취소 실패
     */
    public function reissue(PersonalPayment $payment): ?PersonalPaymentCashReceipt
    {
        $active = $this->repository->activeCashReceipt((int) $payment->id);
        $paid = $this->repository->paidTransaction((int) $payment->id);

        if ($paid === null) {
            throw PersonalPaymentException::of('cash_receipt_not_available', 422);
        }

        $type = $active?->receipt_type?->value ?? ($paid->cash_receipt_request['type'] ?? null);
        $request = $paid->cash_receipt_request;

        if (! is_array($request) || empty($request['identifier_encrypted']) || $type === null) {
            throw PersonalPaymentException::of('cash_receipt_identifier_required', 422, [], ['field' => 'identifier']);
        }

        if (! $this->cancelActive($payment)) {
            throw PersonalPaymentException::of('cash_receipt_cancel_failed', 422);
        }

        if ($this->issuableAmount($payment->refresh(), $paid) <= 0) {
            return null;
        }

        return $this->issue($payment, $paid, (string) $type, decrypt((string) $request['identifier_encrypted']), $request['identifier_type'] ?? null);
    }

    /**
     * 환불 뒤 발급분을 맞춥니다. (활성 발급이 있으면 취소하고 남은 금액으로 재발급 — 실패는 로그만)
     *
     * @param  PersonalPayment  $payment  개인결제 (환불 누적 반영 뒤)
     * @return void
     */
    public function syncAfterRefund(PersonalPayment $payment): void
    {
        if ($this->repository->activeCashReceipt((int) $payment->id) === null) {
            return;
        }

        try {
            $this->reissue($payment);
        } catch (\Throwable $e) {
            Log::warning('[personal_payment.cash_receipt] 환불 뒤 재발급 실패 — 관리자가 상세에서 다시 발급해야 합니다', [
                'payment_number' => $payment->payment_number,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 발급 가능액 = 거래의 현금 결제분(PG·무통장) − 그 몫에서 환불한 누적. (마일리지 몫은 현금영수증 대상이 아니다)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  결제 완료 거래
     * @return float 발급 가능액
     */
    public function issuableAmount(PersonalPayment $payment, PersonalPaymentTransaction $transaction): float
    {
        $cashRefunded = $this->repository->sumCompletedRefundPgAmount((int) $payment->id);

        // audit:allow service-config-value-clamp 2 는 소수 자릿수(round 정밀도)이고 max(0.0, …) 는 발급 가능액의 음수 방지다 — 설정 한계값 재클램프가 아니다
        return max(0.0, round((float) $transaction->pg_amount - $cashRefunded, 2));
    }

    /**
     * 식별번호를 뒤 4자리만 남기고 가립니다.
     *
     * @param  string  $identifier  식별번호
     * @return string 가린 값
     */
    private function mask(string $identifier): string
    {
        $digits = preg_replace('/\D/', '', $identifier) ?? '';

        return str_repeat('*', max(0, strlen($digits) - 4)).substr($digits, -4);
    }
}
