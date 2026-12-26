<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 개인결제 환불 방식 Enum
 */
enum PersonalPaymentRefundMethodEnum: string
{
    case PG = 'pg';                             // PG 결제 취소
    case MANUAL_TRANSFER = 'manual_transfer';   // 운영자 수동 송금 (무통장·가상계좌·PG 거절 뒤)
    case MILEAGE = 'mileage';                   // 마일리지 복원만 (PG·송금 몫 0)

    /**
     * 다국어 라벨을 반환합니다.
     *
     * @return string 다국어 라벨
     */
    public function label(): string
    {
        return __('sirsoft-ecommerce::enums.personal_payment_refund_method.'.$this->value);
    }

    /**
     * 모든 값 배열을 반환합니다.
     *
     * @return array<int, string> 값 배열
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
