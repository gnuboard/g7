<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 관련상품 채우기 방식 Enum
 *
 * 관리자가 상품마다 직접 고른 관련상품과 자동 산정을 함께 쓸 때의 규칙이다. 환경설정
 * `product_display.related_fill_mode` 의 허용값이다. 「직접 고른 것만」이어도 직접 고른 상품이
 * 하나도 없는 상품은 자동 산정으로 채운다(관련상품 자리가 통째로 비지 않게).
 */
enum RelatedFillMode: string
{
    case MANUAL_THEN_AUTO = 'manual_then_auto'; // 직접 고른 것 먼저 + 남은 칸 자동 (기본값)
    case MANUAL_ONLY = 'manual_only';           // 직접 고른 것만

    /**
     * 허용값 목록을 반환합니다.
     *
     * @return array<int, string> 채우기 방식 값 목록
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * 설정값을 해석합니다. 알 수 없는 값이면 기본값(직접 고른 것 먼저 + 자동)입니다.
     *
     * @param  mixed  $value  설정값
     * @return self 채우기 방식
     */
    public static function fromSetting(mixed $value): self
    {
        return self::tryFrom((string) $value) ?? self::MANUAL_THEN_AUTO;
    }

    /**
     * 다국어 라벨을 반환합니다.
     *
     * @return string 표시 이름
     */
    public function label(): string
    {
        return __('sirsoft-ecommerce::enums.related_fill_mode.'.$this->value);
    }
}
