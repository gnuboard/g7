<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 리뷰 상태 Enum
 */
enum ReviewStatus: string
{
    case VISIBLE = 'visible';   // 전시중
    case HIDDEN = 'hidden';     // 숨김
    case PENDING = 'pending';   // 승인 대기 (작성·사진 추가가 만든다 — 관리자가 고르는 값이 아니다)
    case REJECTED = 'rejected'; // 반려

    /**
     * 다국어 라벨을 반환합니다.
     *
     * @return string
     */
    public function label(): string
    {
        return __('sirsoft-ecommerce::enums.review_status.'.$this->value);
    }

    /**
     * 상태 뱃지 variant를 반환합니다.
     *
     * @return string
     */
    public function variant(): string
    {
        return match ($this) {
            self::VISIBLE => 'success',
            self::HIDDEN => 'secondary',
            self::PENDING => 'warning',
            self::REJECTED => 'danger',
        };
    }

    /**
     * 뱃지 색상을 반환합니다.
     *
     * @return string
     */
    public function badgeColor(): string
    {
        return match ($this) {
            self::VISIBLE => 'blue',
            self::HIDDEN => 'gray',
            self::PENDING => 'yellow',
            self::REJECTED => 'red',
        };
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
     * 관리자가 후기에 지정할 수 있는 값을 반환합니다 (승인 대기로 되돌리는 것은 없다).
     *
     * @return array<int, string> 상태 값 목록
     */
    public static function adminAssignableValues(): array
    {
        return [self::VISIBLE->value, self::HIDDEN->value, self::REJECTED->value];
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
