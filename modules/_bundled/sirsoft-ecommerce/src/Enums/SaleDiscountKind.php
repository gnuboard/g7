<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 판매가 할인 종류 Enum — 같은 금액이면 앞 종류가 우선한다(타임세일 > 기획전 > 등급)
 */
enum SaleDiscountKind: string
{
    case TIMESALE = 'timesale'; // 타임세일
    case EXHIBITION = 'exhibition'; // 기획전 할인
    case GRADE = 'grade'; // 등급 상시할인

    /**
     * 다국어 라벨을 반환합니다.
     *
     * @return string 라벨
     */
    public function label(): string
    {
        return __('sirsoft-ecommerce::enums.sale_discount_kind.'.$this->value);
    }

    /**
     * 모든 값 배열을 반환합니다.
     *
     * @return array<int, string> 값 목록
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * 프론트엔드용 옵션 배열을 반환합니다.
     *
     * @return array<int, array{value: string, label: string}> 옵션 목록
     */
    public static function toSelectOptions(): array
    {
        return array_map(fn (self $case) => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
