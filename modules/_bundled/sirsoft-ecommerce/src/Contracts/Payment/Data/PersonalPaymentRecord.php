<?php

namespace Modules\Sirsoft\Ecommerce\Contracts\Payment\Data;

use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;

/**
 * 개인결제 요약 (공개 계약 DTO — 결제 플러그인용)
 *
 * @since 1.4.3
 */
final readonly class PersonalPaymentRecord
{
    /**
     * @param  int  $id  개인결제 id
     * @param  string  $paymentNumber  번호 (PP 접두, PG merchant order id)
     * @param  string  $status  상태 값 (PersonalPaymentStatusEnum)
     * @param  float  $amount  요청 금액
     * @param  string  $currency  통화
     * @param  string  $taxType  과세 구분 (taxable·tax_free)
     * @param  float  $paidAmount  결제 받은 금액 (마일리지 포함)
     * @param  float  $refundedAmount  환불 누적
     * @param  string|null  $paymentMethod  최근 시도의 결제수단
     * @param  string|null  $pgProvider  최근 시도의 PG id
     * @param  string|null  $transactionId  결제 완료 거래의 PG 거래 ID
     * @param  string|null  $latestTransactionId  최근 시도의 PG 거래 ID (가상계좌 발급 키 — 입금 통보 대조용)
     * @param  float  $pgAmount  최근 시도의 PG 청구액 (마일리지 차감 뒤)
     * @param  float  $pgRefundedAmount  완료된 환불의 PG·송금 몫 누적 (부분 취소 판정용)
     * @param  bool  $isPaid  결제(돈 받음) 상태인지
     * @param  bool  $isPending  결제 대기인지
     * @param  string|null  $recipientName  받는 사람 이름 (가리지 않은 값 — 브리지 소비자는 결제 플러그인이다, PG 결제창 구매자명 등)
     * @param  bool  $recipientIsMember  받는 사람이 회원인지 (회원이면 PG 구매자 키를 회원 키로 쓴다)
     */
    public function __construct(
        public int $id,
        public string $paymentNumber,
        public string $status,
        public float $amount,
        public string $currency,
        public string $taxType,
        public float $paidAmount,
        public float $refundedAmount,
        public ?string $paymentMethod,
        public ?string $pgProvider,
        public ?string $transactionId,
        public ?string $latestTransactionId,
        public float $pgAmount,
        public float $pgRefundedAmount,
        public bool $isPaid,
        public bool $isPending,
        public ?string $recipientName = null,
        public bool $recipientIsMember = false,
    ) {}

    /**
     * 모델에서 DTO 를 만듭니다. (조회하지 않는다 — 계약 구현이 거래를 읽어 넘긴다)
     *
     * @internal 이커머스 계약 구현만 쓴다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction|null  $latest  최근 시도
     * @param  PersonalPaymentTransaction|null  $paid  결제 완료 거래
     * @param  float  $pgRefunded  완료된 환불의 PG 몫 누적
     * @return self DTO
     */
    public static function fromModel(PersonalPayment $payment, ?PersonalPaymentTransaction $latest, ?PersonalPaymentTransaction $paid, float $pgRefunded = 0.0): self
    {
        return new self(
            id: (int) $payment->id,
            paymentNumber: (string) $payment->payment_number,
            status: (string) $payment->status->value,
            amount: (float) $payment->amount,
            currency: (string) $payment->currency,
            taxType: (string) ($payment->tax_type?->value ?? 'taxable'),
            paidAmount: (float) $payment->paid_amount,
            refundedAmount: (float) $payment->refunded_amount,
            paymentMethod: $latest?->payment_method,
            pgProvider: $latest?->pg_provider,
            transactionId: $paid?->transaction_id,
            latestTransactionId: $latest?->transaction_id,
            pgAmount: (float) ($latest?->pg_amount ?? $payment->amount),
            pgRefundedAmount: $pgRefunded,
            isPaid: $payment->status->isSettled(),
            isPending: $payment->status->isOpen(),
            recipientName: $payment->recipient_name !== null ? (string) $payment->recipient_name : null,
            recipientIsMember: $payment->user_id !== null,
        );
    }
}
