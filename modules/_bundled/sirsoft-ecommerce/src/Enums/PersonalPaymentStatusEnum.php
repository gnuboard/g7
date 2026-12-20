<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 개인결제 상태 Enum
 *
 * 운영자가 만든 결제 요청(`ecommerce_personal_payments.status`)의 상태다.
 * 결제 전: pending(결제 대기) → waiting_deposit(가상계좌 발급·무통장 선택 뒤 입금 대기)
 * 결제 후: paid(결제 완료) → partial_refunded(부분 환불) → refunded(환불 완료)
 * 결제 없이 닫힘: expired(기한 만료, 스케줄) · cancelled(운영자 취소)
 */
enum PersonalPaymentStatusEnum: string
{
    case PENDING = 'pending';                     // 결제 대기
    case WAITING_DEPOSIT = 'waiting_deposit';     // 입금 대기
    case PAID = 'paid';                           // 결제 완료
    case PARTIAL_REFUNDED = 'partial_refunded';   // 부분 환불
    case REFUNDED = 'refunded';                   // 환불 완료
    case EXPIRED = 'expired';                     // 기한 만료
    case CANCELLED = 'cancelled';                 // 취소

    /**
     * 다국어 라벨을 반환합니다.
     *
     * @return string 다국어 라벨
     */
    public function label(): string
    {
        return __('sirsoft-ecommerce::enums.personal_payment_status.'.$this->value);
    }

    /**
     * 활동 로그용 다국어 라벨 키를 반환합니다.
     *
     * @return string 다국어 라벨 키
     */
    public function labelKey(): string
    {
        return 'sirsoft-ecommerce::enums.personal_payment_status.'.$this->value;
    }

    /**
     * 상태 배지 variant 를 반환합니다.
     *
     * @return string 배지 variant
     */
    public function variant(): string
    {
        return match ($this) {
            self::PENDING => 'warning',
            self::WAITING_DEPOSIT => 'info',
            self::PAID => 'success',
            self::PARTIAL_REFUNDED => 'primary',
            self::REFUNDED => 'secondary',
            self::EXPIRED, self::CANCELLED => 'neutral',
        };
    }

    /**
     * 돈을 받은 상태인지 반환합니다. (결제 완료·부분 환불·환불 완료)
     *
     * @return bool 결제 기록이 확정된 상태이면 true
     */
    public function isSettled(): bool
    {
        return in_array($this, [self::PAID, self::PARTIAL_REFUNDED, self::REFUNDED], true);
    }

    /**
     * 환불할 수 있는 상태인지 반환합니다.
     *
     * @return bool 결제 완료·부분 환불이면 true
     */
    public function isRefundable(): bool
    {
        return in_array($this, [self::PAID, self::PARTIAL_REFUNDED], true);
    }

    /**
     * 결제를 받기 전 열린 상태인지 반환합니다. (결제 대기·입금 대기)
     *
     * @return bool 열린 상태이면 true
     */
    public function isOpen(): bool
    {
        return in_array($this, [self::PENDING, self::WAITING_DEPOSIT], true);
    }

    /**
     * 더 이상 상태가 바뀌지 않는 종결 상태인지 반환합니다. (보유기간 기산 대상)
     *
     * 부분 환불은 나머지를 환불할 수 있지만, 결제 자체는 끝났으므로 보유기간 계산에서는 종결로 본다.
     *
     * @return bool 종결 상태이면 true
     */
    public function isClosed(): bool
    {
        return in_array($this, [self::PAID, self::PARTIAL_REFUNDED, self::REFUNDED, self::EXPIRED, self::CANCELLED], true);
    }

    /**
     * 모든 값 배열을 반환합니다.
     *
     * @return array<int, string> 상태 값 배열
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * 프론트엔드용 옵션 배열을 반환합니다.
     *
     * @return array<int, array{value: string, label: string, variant: string}> 옵션 배열
     */
    public static function toSelectOptions(): array
    {
        return array_map(fn ($case) => [
            'value' => $case->value,
            'label' => $case->label(),
            'variant' => $case->variant(),
        ], self::cases());
    }
}
