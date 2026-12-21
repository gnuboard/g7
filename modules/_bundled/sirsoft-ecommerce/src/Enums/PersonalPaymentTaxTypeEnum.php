<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 개인결제 과세 구분 Enum
 *
 * 과세면 부가세 = 결제액/11(원 단위 버림), 면세면 결제액 전부를 면세액으로 PG 에 보낸다 —
 * 복합과세 상점은 면세액을 빼고 보내면 PG 가 승인을 거절한다.
 */
enum PersonalPaymentTaxTypeEnum: string
{
    case TAXABLE = 'taxable';     // 과세
    case TAX_FREE = 'tax_free';   // 면세

    /**
     * 다국어 라벨을 반환합니다.
     *
     * @return string 다국어 라벨
     */
    public function label(): string
    {
        return __('sirsoft-ecommerce::enums.personal_payment_tax_type.'.$this->value);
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
