<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Modules\Sirsoft\Ecommerce\Enums\CashReceiptIdentifierType;
use Modules\Sirsoft\Ecommerce\Enums\CashReceiptType;
use Modules\Sirsoft\Ecommerce\Enums\PaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderCashReceipt;
use Modules\Sirsoft\Ecommerce\Models\OrderPayment;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderPaymentRepositoryInterface;

/**
 * 주문 결제 Repository 구현체
 */
class OrderPaymentRepository implements OrderPaymentRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function findByOrderIdForUpdate(int $orderId): ?OrderPayment
    {
        return OrderPayment::query()->where('order_id', $orderId)->lockForUpdate()->first();
    }

    /**
     * {@inheritDoc}
     */
    public function markCashReceiptIssued(
        OrderPayment $payment,
        OrderCashReceipt $receipt,
        CashReceiptType $type,
        string $identifier,
        string $identifierMasked,
        ?CashReceiptIdentifierType $identifierType,
    ): OrderPayment {
        // receipt_url 은 건드리지 않는다 — 그 컬럼은 PG 영수증(카드 매출전표) URL 전용이고
        // PG 플러그인이 결제 승인 시 기록한다. 현금영수증 URL 은 이력 테이블
        // (ecommerce_order_cash_receipts.receipt_url) 이 보관하며 OrderResource 가 따로 노출한다.
        // 여기서 덮어쓰면 카드 매출전표 URL 이 유실되고 한 컬럼이 두 의미를 갖게 된다.
        $payment->update([
            'is_cash_receipt_issued' => true,
            'cash_receipt_type' => $type->value,
            'cash_receipt_identifier' => $identifierMasked,
            'cash_receipt_identifier_type' => $identifierType,
            'cash_receipt_identifier_encrypted' => $identifier,
            'cash_receipt_issued_at' => $receipt->issued_at,
        ]);

        return $payment;
    }

    /**
     * {@inheritDoc}
     */
    public function markCashReceiptCancelled(OrderPayment $payment): OrderPayment
    {
        $payment->update([
            'is_cash_receipt_issued' => false,
            'cash_receipt_issued_at' => null,
        ]);

        return $payment;
    }

    /**
     * {@inheritDoc}
     */
    public function purgeCashReceiptIdentifier(OrderPayment $payment): OrderPayment
    {
        if (! $this->hasCashReceiptIdentifier($payment)) {
            return $payment;
        }

        $payment->update(['cash_receipt_identifier_encrypted' => null]);

        return $payment;
    }

    /**
     * {@inheritDoc}
     */
    public function resolveCashReceiptIdentifier(OrderPayment $payment): ?string
    {
        try {
            $identifier = $payment->cash_receipt_identifier_encrypted;
        } catch (\Throwable $e) {
            // APP_KEY 로테이션 등으로 복호화 실패
            return null;
        }

        return is_string($identifier) && $identifier !== '' ? $identifier : null;
    }

    /**
     * {@inheritDoc}
     */
    public function hasCashReceiptIdentifier(OrderPayment $payment): bool
    {
        return $payment->getRawOriginal('cash_receipt_identifier_encrypted') !== null;
    }

    /**
     * {@inheritDoc}
     */
    public function updateRefundBank(
        OrderPayment $payment,
        string $bankCode,
        string $bankName,
        string $accountNumber,
        string $holder,
    ): OrderPayment {
        $payment->update([
            'refund_bank_code' => $bankCode,
            'refund_bank_name' => $bankName,
            'refund_bank_account' => $accountNumber,
            'refund_bank_holder' => $holder,
        ]);

        return $payment;
    }

    /**
     * {@inheritDoc}
     */
    public function savePendingChanges(OrderPayment $payment): OrderPayment
    {
        $payment->save();

        return $payment;
    }

    /**
     * {@inheritDoc}
     */
    public function isTransactionPaid(?string $transactionId): bool
    {
        if ($transactionId === null || $transactionId === '') {
            return false;
        }

        return OrderPayment::query()
            ->where('transaction_id', $transactionId)
            ->where('payment_status', PaymentStatusEnum::PAID->value)
            ->exists();
    }

    /**
     * 결제 행을 질의 갱신(모델 이벤트 없음)으로 바꿉니다 — 관계 빌더 갱신과 같은 경로.
     *
     * @param  int  $paymentId  결제 행 id
     * @param  array<string, mixed>  $attributes  컬럼 => 값
     * @return void 반환값 없음
     */
    public function updatePaymentColumns(int $paymentId, array $attributes): void
    {
        OrderPayment::query()->whereKey($paymentId)->update($attributes);
    }

    /**
     * 결제 meta 를 유니코드 비이스케이프 JSON 원문으로 씁니다. (모델 이벤트 없음)
     *
     * @param  int  $paymentId  결제 행 id
     * @param  array<string, mixed>  $meta  meta
     * @param  bool  $touch  수정 시각을 갱신할지
     * @return void 반환값 없음
     */
    public function writeUnescapedPaymentMeta(int $paymentId, array $meta, bool $touch): void
    {
        $values = ['payment_meta' => json_encode($meta, JSON_UNESCAPED_UNICODE)];
        if ($touch) {
            $values['updated_at'] = now();
        }

        OrderPayment::query()->whereKey($paymentId)->toBase()->update($values);
    }

    /**
     * 주문에 딸린 결제 행의 칸을 모델 이벤트·수정 시각 갱신 없이 덮어씁니다. (개인정보 보유기간 처리)
     *
     * @param  int  $orderId  주문 ID
     * @param  array<string, mixed>  $values  컬럼 => 값
     * @return int 갱신된 행 수
     */
    public function updateColumnsQuietlyByOrderId(int $orderId, array $values): int
    {
        return OrderPayment::query()->where('order_id', $orderId)->toBase()->update($values);
    }

    /**
     * 주문에 딸린 결제 행을 모두 삭제합니다. (개인정보 보유기간 삭제)
     *
     * @param  int  $orderId  주문 ID
     * @return int 삭제된 행 수
     */
    public function deleteByOrderId(int $orderId): int
    {
        return OrderPayment::query()->where('order_id', $orderId)->delete();
    }

    /**
     * 결제 행을 모델 저장(변경분만, 모델 이벤트 발생)으로 갱신합니다.
     *
     * @param  OrderPayment  $payment  결제 행
     * @param  array<string, mixed>  $attributes  컬럼 => 값
     * @return void 반환값 없음
     */
    public function updatePayment(OrderPayment $payment, array $attributes): void
    {
        $payment->update($attributes);
    }

    /**
     * 결제 행 속성을 그대로 채워 저장합니다(null 도 기록).
     *
     * @param  OrderPayment  $payment  결제 행
     * @param  array<string, mixed>  $attributes  컬럼 => 값
     * @return void 반환값 없음
     */
    public function forceSavePayment(OrderPayment $payment, array $attributes): void
    {
        $payment->forceFill($attributes)->save();
    }

    /**
     * 주문에 결제사 샘플 결제 행이 없으면 팩토리로 만듭니다(개발 환경 전용).
     *
     * @param  Order  $order  주문
     * @param  string  $provider  결제사 id
     * @param  array<string, mixed>  $attributes  결제 행 값
     * @return void 반환값 없음
     */
    public function ensureSamplePayment(Order $order, string $provider, array $attributes): void
    {
        $exists = OrderPayment::query()->where('order_id', $order->id)->where('pg_provider', $provider)->exists();
        if (! $exists) {
            OrderPayment::factory()->forOrder($order)->create(['pg_provider' => $provider] + $attributes);
        }
    }
}
