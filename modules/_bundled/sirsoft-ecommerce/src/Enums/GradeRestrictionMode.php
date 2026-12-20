<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 등급 전용 상품의 낮은 등급 표시 방식 Enum
 */
enum GradeRestrictionMode: string
{
    case VISIBLE_LOCKED = 'visible_locked'; // 보이되 구매 불가
    case HIDDEN = 'hidden'; // 숨기기

    /**
     * 다국어 라벨을 반환합니다.
     *
     * @return string 라벨
     */
    public function label(): string
    {
        return __('sirsoft-ecommerce::enums.grade_restriction_mode.'.$this->value);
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
