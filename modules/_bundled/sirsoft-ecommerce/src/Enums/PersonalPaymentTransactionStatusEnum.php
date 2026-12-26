<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 개인결제 거래(결제 시도) 상태 Enum
 *
 * 결제 시작마다 거래 행이 1개 생긴다. 한 개인결제에서 paid 거래는 최대 1개다.
 */
enum PersonalPaymentTransactionStatusEnum: string
{
    case IN_PROGRESS = 'in_progress';           // 결제창 진행 중
    case WAITING_DEPOSIT = 'waiting_deposit';   // 입금 대기 (가상계좌 발급·무통장 선택)
    case PAID = 'paid';                         // 결제 완료
    case FAILED = 'failed';                     // 실패
    case CANCELLED = 'cancelled';               // 취소 (창 닫힘·다음 시도로 대체·운영자 취소·이중 승인 취소)
    case EXPIRED = 'expired';                   // 기한 만료

    /**
     * 다국어 라벨을 반환합니다.
     *
     * @return string 다국어 라벨
     */
    public function label(): string
    {
        return __('sirsoft-ecommerce::enums.personal_payment_transaction_status.'.$this->value);
    }

    /**
     * 아직 끝나지 않은 시도인지 반환합니다.
     *
     * @return bool 진행 중·입금 대기이면 true
     */
    public function isOpen(): bool
    {
        return in_array($this, [self::IN_PROGRESS, self::WAITING_DEPOSIT], true);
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
