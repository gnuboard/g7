<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 쿠폰 발급 방법 Enum
 */
enum CouponIssueMethod: string
{
    case DIRECT = 'direct';       // 직접발급
    case DOWNLOAD = 'download';   // 다운로드
    case AUTO = 'auto';           // 자동 발급 (가입·첫구매·생일·등급 때 쿠폰함에 넣어 준다)
    case AUTO_APPLY = 'auto_apply'; // 자동 적용 (다운로드·발급 없이 주문서에 저절로 붙는다)

    /**
     * 다국어 라벨을 반환합니다.
     *
     * @return string
     */
    public function label(): string
    {
        return __($this->labelKey());
    }

    /**
     * 번역 키를 반환합니다.
     *
     * @return string
     */
    public function labelKey(): string
    {
        return 'sirsoft-ecommerce::enums.coupon_issue_method.'.$this->value;
    }

    /**
     * 배지 색상을 반환합니다.
     *
     * @return string
     */
    public function badgeColor(): string
    {
        return match ($this) {
            self::DIRECT => 'gray',
            self::DOWNLOAD => 'teal',
            self::AUTO => 'blue',
            self::AUTO_APPLY => 'purple',
        };
    }

    /**
     * 발급 없이 주문서에 저절로 붙는 방식인지 반환합니다.
     *
     * @return bool 자동 적용이면 true
     */
    public function isAutoApply(): bool
    {
        return $this === self::AUTO_APPLY;
    }

    /**
     * 모든 값 배열을 반환합니다.
     *
     * @return array
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * 프론트엔드용 옵션 배열을 반환합니다.
     *
     * @return array
     */
    public static function toSelectOptions(): array
    {
        return array_map(fn ($case) => [
            'value' => $case->value,
            'label' => $case->label(),
        ], self::cases());
    }
}
