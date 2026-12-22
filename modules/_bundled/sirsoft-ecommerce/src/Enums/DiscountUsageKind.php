<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 할인 사용 원장 종류 Enum
 */
enum DiscountUsageKind: string
{
    case MEMBER_MONTH_CAP = 'member_month_cap'; // 회원별 월 한도
    case TIMESALE_QUOTA = 'timesale_quota'; // 타임세일 한정 수량
    case TIMESALE_PER_USER = 'timesale_per_user'; // 타임세일 1인 한도

    /**
     * 다국어 라벨을 반환합니다.
     *
     * @return string 라벨
     */
    public function label(): string
    {
        return __('sirsoft-ecommerce::enums.discount_usage_kind.'.$this->value);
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
