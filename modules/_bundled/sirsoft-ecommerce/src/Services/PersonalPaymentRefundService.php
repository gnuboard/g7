<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentRefundMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentRefundStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\SequenceType;
use Modules\Sirsoft\Ecommerce\Exceptions\PersonalPaymentException;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentRefund;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\PersonalPaymentRepositoryInterface;

/**
 * 개인결제 환불 서비스 (E · D3 · N-2)
 *
 * 금액 부분 환불을 여러 번 나눠 할 수 있다(합계 ≤ 결제액). 상태는 결제 완료 → 부분 환불 → 환불 완료.
 * 한 번의 환불은 「PG·송금 몫 + 마일리지 복원 몫」으로 나뉘고, 기본 분배는 PG 결제분 먼저·나머지를 마일리지로 돌려준다.
 *
 * 방식: 카드·계좌이체·휴대폰·간편결제 → PG 취소(필터 `personal_payment.refund`), 가상계좌 → PG 가 가상계좌 환불을
 * 지원하면 PG(환불 계좌 필요) 아니면 수동 송금, 무통장 → 수동 송금(「송금했음」 확인 후 완료), 마일리지 전액 결제 → 마일리지 복원만.
 * PG 가 거절하면 그 문구를 그대로 보여 주고, 운영자가 수동 송금으로 바꿔 다시 처리할 수 있다.
 *
 * 멱등 키는 환불 행 번호(RF 채번)다. PG 호출 앞에서 환불 행을 먼저 만든다.
 */
class PersonalPaymentRefundService
{
    /**
     * @param  PersonalPaymentRepositoryInterface  $repository  개인결제 저장소
     * @param  SequenceService  $sequenceService  채번 (환불 번호)
     * @param  UserMileageService  $mileageService  마일리지 (복원·적립 회수)
     * @param  PersonalPaymentCashReceiptService  $cashReceipts  현금영수증 (환불 뒤 재발급)
     */
    public function __construct(
        private PersonalPaymentRepositoryInterface $repository,
        private SequenceService $sequenceService,
        private UserMileageService $mileageService,
        private PersonalPaymentCashReceiptService $cashReceipts,
    ) {}

    /**
     * 환불 가능액·방식을 계산합니다. (환불 창)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return array<string, mixed> 계산 결과
     */
    public function estimate(PersonalPayment $payment): array
    {
        $transaction = $this->repository->paidTransaction((int) $payment->id);

        if (! $payment->status->isRefundable() || $transaction === null) {
            return ['refundable' => false, 'refundable_amount' => 0.0, 'pg_remaining' => 0.0, 'mileage_remaining' => 0.0, 'method' => null, 'supports_partial' => false, 'requires_refund_account' => false];
        }

        [$pgRemaining, $mileageRemaining] = $this->remaining($payment, $transaction);
        $method = $this->defaultMethod($payment, $transaction);

        return [
            'refundable' => $payment->refundableAmount() > 0,
            'refundable_amount' => $payment->refundableAmount(),
            'pg_remaining' => $pgRemaining,
            'mileage_remaining' => $mileageRemaining,
            'payment_method' => $transaction->payment_method,
            'pg_provider' => $transaction->pg_provider,
            'method' => $method->value,
            'supports_partial' => $this->supportsPartial($payment, $transaction),
            'requires_refund_account' => $method === PersonalPaymentRefundMethodEnum::MANUAL_TRANSFER,
            'has_pending_refund' => $this->repository->hasPendingRefund((int) $payment->id),
        ];
    }

    /**
     * 환불을 실행합니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<string, mixed>  $input  검증된 입력 (amount·mileage_restore_amount·reason·method·refund_bank_*·confirm_transferred)
     * @param  int|null  $adminId  관리자 ID
     * @return PersonalPaymentRefund 완료된 환불
     *
     * @throws PersonalPaymentException 환불 불가·금액 초과·부분 취소 불가·PG 실패
     */
    public function refund(PersonalPayment $payment, array $input, ?int $adminId): PersonalPaymentRefund
    {
        [$refund, $locked, $transaction] = DB::transaction(function () use ($payment, $input, $adminId) {
            $locked = $this->repository->findForUpdate((int) $payment->id) ?? $payment;
            $transaction = $this->repository->paidTransaction((int) $locked->id);

            if (! $locked->status->isRefundable() || $transaction === null) {
                throw PersonalPaymentException::of('not_refundable', 409, [], ['status' => $locked->status->value]);
            }

            if ($this->repository->hasPendingRefund((int) $locked->id)) {
                throw PersonalPaymentException::of('refund_in_progress', 409);
            }

            $amount = round((float) $input['amount'], 2);
            if ($amount <= 0 || $amount > $locked->refundableAmount()) {
                throw PersonalPaymentException::of('refund_amount_exceeded', 422, ['amount' => ecommerce_format_price($locked->refundableAmount(), (string) $locked->currency)], ['field' => 'amount']);
            }

            [$pgRemaining, $mileageRemaining] = $this->remaining($locked, $transaction);

            $mileageRestore = array_key_exists('mileage_restore_amount', $input) && $input['mileage_restore_amount'] !== null
                ? round((float) $input['mileage_restore_amount'], 2)
                // audit:allow service-config-value-clamp 2 는 소수 자릿수(round 정밀도)이고 max(0.0, …) 는 음수 방지다 — 설정 한계값 재클램프가 아니다
                : round(max(0.0, $amount - $pgRemaining), 2);
            $pgPart = round($amount - $mileageRestore, 2);

            if ($mileageRestore < 0 || $mileageRestore > $mileageRemaining || $pgPart < 0 || $pgPart > $pgRemaining) {
                throw PersonalPaymentException::of('refund_split_invalid', 422, [], ['field' => 'mileage_restore_amount', 'pg_remaining' => $pgRemaining, 'mileage_remaining' => $mileageRemaining]);
            }

            $method = $pgPart <= 0
                ? PersonalPaymentRefundMethodEnum::MILEAGE
                : (PersonalPaymentRefundMethodEnum::tryFrom((string) ($input['method'] ?? '')) ?? $this->defaultMethod($locked, $transaction));

            if ($method === PersonalPaymentRefundMethodEnum::MILEAGE && $pgPart > 0) {
                $method = $this->defaultMethod($locked, $transaction);
            }

            if ($method === PersonalPaymentRefundMethodEnum::PG && $pgPart < $pgRemaining && ! $this->supportsPartial($locked, $transaction)) {
                throw PersonalPaymentException::of('partial_refund_not_supported', 422, [], ['field' => 'amount', 'pg_remaining' => $pgRemaining]);
            }

            if ($method === PersonalPaymentRefundMethodEnum::MANUAL_TRANSFER && empty($input['confirm_transferred'])) {
                throw PersonalPaymentException::of('manual_transfer_confirm_required', 422, [], ['field' => 'confirm_transferred']);
            }

            $refund = $this->repository->createRefund([
                'personal_payment_id' => $locked->id,
                'transaction_id' => $transaction->id,
                'refund_number' => $this->sequenceService->generateCode(SequenceType::REFUND),
                'amount' => $amount,
                'pg_amount' => $pgPart,
                'mileage_restore_amount' => $mileageRestore,
                'reason' => isset($input['reason']) ? mb_substr((string) $input['reason'], 0, 500) : null,
                'method' => $method,
                'status' => PersonalPaymentRefundStatusEnum::PENDING,
                'refund_bank_name' => $input['refund_bank_name'] ?? null,
                'refund_bank_account' => isset($input['refund_bank_account']) && $input['refund_bank_account'] !== '' ? (string) $input['refund_bank_account'] : null,
                'refund_bank_holder' => $input['refund_bank_holder'] ?? null,
                'processed_by' => $adminId,
            ]);

            return [$refund, $locked, $transaction];
        });

        if ($refund->method === PersonalPaymentRefundMethodEnum::PG && (float) $refund->pg_amount > 0) {
            $result = $this->executePgRefund($locked, $transaction, $refund);

            if (empty($result['success'])) {
                $this->repository->updateRefund($refund, [
                    'status' => PersonalPaymentRefundStatusEnum::FAILED,
                    'pg_error_code' => mb_substr((string) ($result['error_code'] ?? 'unknown'), 0, 100),
                    'pg_error_message' => $result['error_message'] ?? null,
                ]);

                HookManager::doAction('sirsoft-ecommerce.personal_payment.after_refund_failed', $locked, $refund->refresh());

                throw PersonalPaymentException::of('refund_failed', 422, ['message' => (string) ($result['error_message'] ?? '')], [
                    'error_code' => $result['error_code'] ?? null,
                    'error_message' => $result['error_message'] ?? null,
                    'can_manual_transfer' => true,
                ]);
            }

            $this->repository->updateRefund($refund, ['pg_transaction_id' => $result['transaction_id'] ?? null]);
        }

        return $this->finalize($locked, $refund->refresh());
    }

    /**
     * 환불 완료를 기록합니다. (누적·상태 → 마일리지 복원·적립 회수 → 현금영수증 → 훅)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentRefund  $refund  환불
     * @return PersonalPaymentRefund 완료된 환불
     */
    private function finalize(PersonalPayment $payment, PersonalPaymentRefund $refund): PersonalPaymentRefund
    {
        $updated = DB::transaction(function () use ($payment, $refund) {
            $locked = $this->repository->findForUpdate((int) $payment->id) ?? $payment;

            $this->repository->updateRefund($refund, [
                'status' => PersonalPaymentRefundStatusEnum::COMPLETED,
                'refunded_at' => now(),
            ]);

            $refunded = round((float) $locked->refunded_amount + (float) $refund->amount, 2);

            return $this->repository->update($locked, [
                'refunded_amount' => $refunded,
                'refunded_at' => now(),
                'status' => $refunded >= round((float) $locked->paid_amount, 2) ? PersonalPaymentStatusEnum::REFUNDED : PersonalPaymentStatusEnum::PARTIAL_REFUNDED,
            ]);
        });

        $restored = 0.0;
        if ((float) $refund->mileage_restore_amount > 0 && $updated->user_id !== null) {
            $tx = $this->mileageService->restoreForPersonalPayment((int) $updated->user_id, (float) $refund->mileage_restore_amount, $updated, (int) $refund->id, 'refund');
            $restored = $tx !== null ? (float) $tx->amount : 0.0;
        }

        $reclaim = $this->mileageService->cancelEarnForPersonalPayment($updated, (int) $refund->id);

        $this->repository->updateRefund($refund, ['mileage_earn_reclaim_amount' => $reclaim['reclaimed']]);
        $updated = $this->repository->update($updated, [
            'mileage_use_restored_amount' => round((float) $updated->mileage_use_restored_amount + $restored, 2),
            'mileage_earn_reclaimed_amount' => round((float) $updated->mileage_earn_reclaimed_amount + $reclaim['reclaimed'], 2),
        ]);

        $this->cashReceipts->syncAfterRefund($updated);

        HookManager::doAction('sirsoft-ecommerce.personal_payment.after_refund', $updated, $refund->refresh(), [
            'mileage_restored' => $restored,
            'mileage_reclaimed' => $reclaim['reclaimed'],
            'mileage_reclaim_shortfall' => $reclaim['shortfall'],
        ]);

        return $refund;
    }

    /**
     * PG 환불을 요청합니다. (필터 `personal_payment.refund`)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  결제 완료 거래
     * @param  PersonalPaymentRefund  $refund  환불 행
     * @return array<string, mixed> 결과 {handled, success, transaction_id, error_code, error_message}
     */
    private function executePgRefund(PersonalPayment $payment, PersonalPaymentTransaction $transaction, PersonalPaymentRefund $refund): array
    {
        try {
            $result = HookManager::applyFilters(
                'sirsoft-ecommerce.personal_payment.refund',
                ['handled' => false, 'success' => false, 'transaction_id' => null, 'error_code' => 'NO_PROVIDER_HANDLED', 'error_message' => null],
                $payment,
                $transaction,
                (float) $refund->pg_amount,
                $refund->reason,
                (string) $refund->refund_number,
                $refund,
            );
        } catch (\Throwable $e) {
            Log::error('[personal_payment] PG 환불 중 예외', ['payment_number' => $payment->payment_number, 'error' => $e->getMessage()]);

            return ['handled' => true, 'success' => false, 'error_code' => 'PG_EXCEPTION', 'error_message' => $e->getMessage()];
        }

        if (empty($result['handled'])) {
            return ['handled' => false, 'success' => false, 'error_code' => 'NO_PROVIDER_HANDLED', 'error_message' => __('sirsoft-ecommerce::exceptions.personal_payment.payment_provider_unavailable')];
        }

        return $result;
    }

    /**
     * 남은 PG·송금 몫과 마일리지 몫을 계산합니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  결제 완료 거래
     * @return array{0: float, 1: float} [PG 남은 몫, 마일리지 남은 몫]
     */
    private function remaining(PersonalPayment $payment, PersonalPaymentTransaction $transaction): array
    {
        $pgRefunded = $this->repository->sumCompletedRefundPgAmount((int) $payment->id);
        $mileageRefunded = $this->repository->sumCompletedRefundMileageAmount((int) $payment->id);

        return [
            // audit:allow service-config-value-clamp 2 는 소수 자릿수(round 정밀도)이고 max(0.0, …) 는 남은 몫의 음수 방지다 — 설정 한계값 재클램프가 아니다
            max(0.0, round((float) $transaction->pg_amount - $pgRefunded, 2)),
            // audit:allow service-config-value-clamp 2 는 소수 자릿수(round 정밀도)이고 max(0.0, …) 는 남은 몫의 음수 방지다 — 설정 한계값 재클램프가 아니다
            max(0.0, round((float) $transaction->mileage_amount - $mileageRefunded, 2)),
        ];
    }

    /**
     * 결제수단의 기본 환불 방식을 정합니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  결제 완료 거래
     * @return PersonalPaymentRefundMethodEnum 방식
     */
    private function defaultMethod(PersonalPayment $payment, PersonalPaymentTransaction $transaction): PersonalPaymentRefundMethodEnum
    {
        if ((float) $transaction->pg_amount <= 0 || $transaction->payment_method === 'mileage') {
            return PersonalPaymentRefundMethodEnum::MILEAGE;
        }

        if ($transaction->payment_method === 'dbank') {
            return PersonalPaymentRefundMethodEnum::MANUAL_TRANSFER;
        }

        if ($transaction->payment_method === 'vbank') {
            $supportsVbankRefund = (bool) HookManager::applyFilters('sirsoft-ecommerce.personal_payment.supports_vbank_refund', false, $payment, $transaction);

            return $supportsVbankRefund ? PersonalPaymentRefundMethodEnum::PG : PersonalPaymentRefundMethodEnum::MANUAL_TRANSFER;
        }

        return PersonalPaymentRefundMethodEnum::PG;
    }

    /**
     * PG 가 이 거래의 부분 취소를 받는지 확인합니다. (필터 `personal_payment.supports_partial_cancel`)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  결제 완료 거래
     * @return bool 부분 취소 가능이면 true
     */
    public function supportsPartial(PersonalPayment $payment, PersonalPaymentTransaction $transaction): bool
    {
        if (in_array($transaction->payment_method, ['dbank', 'mileage'], true)) {
            return true;
        }

        // 휴대폰 결제는 PG 가 부분 취소를 받지 않는 것이 기본이다 — 플러그인이 받는다고 선언하면 연다.
        $default = $transaction->payment_method !== 'phone';

        return (bool) HookManager::applyFilters('sirsoft-ecommerce.personal_payment.supports_partial_cancel', $default, $transaction, $payment);
    }
}
