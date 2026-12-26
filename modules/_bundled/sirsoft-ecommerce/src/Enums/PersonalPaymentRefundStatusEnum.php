<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 개인결제 환불 상태 Enum
 */
enum PersonalPaymentRefundStatusEnum: string
{
    case PENDING = 'pending';       // 처리 중
    case COMPLETED = 'completed';   // 완료
    case FAILED = 'failed';         // 실패

    /**
     * 다국어 라벨을 반환합니다.
     *
     * @return string 다국어 라벨
     */
    public function label(): string
    {
        return __('sirsoft-ecommerce::enums.personal_payment_refund_status.'.$this->value);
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
