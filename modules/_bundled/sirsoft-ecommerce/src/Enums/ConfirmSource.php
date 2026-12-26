<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 구매확정 출처 Enum (주문상품 confirm_source)
 */
enum ConfirmSource: string
{
    case USER = 'user'; // 회원 직접
    case GUEST = 'guest'; // 비회원 직접
    case ADMIN = 'admin'; // 관리자
    case AUTO = 'auto'; // 자동 구매확정

    /**
     * 다국어 라벨을 반환합니다.
     *
     * @return string 라벨
     */
    public function label(): string
    {
        return __('sirsoft-ecommerce::enums.confirm_source.'.$this->value);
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
