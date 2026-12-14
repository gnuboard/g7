<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 기획전 종료 후 처리 Enum
 *
 * 기획전마다 운영자가 고른다. 기본값은 「종료 표시로 남김」이다.
 */
enum ExhibitionAfterEnd: string
{
    case SHOW_ENDED = 'show_ended'; // 「종료」 표시로 남김 (기본값)
    case HIDE = 'hide';             // 숨김 (목록 제외, 상세 404)

    /**
     * 허용값 목록을 반환합니다.
     *
     * @return array<int, string> 값 목록
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * 다국어 라벨을 반환합니다.
     *
     * @return string 표시 이름
     */
    public function label(): string
    {
        return __('sirsoft-ecommerce::enums.exhibition_after_end.'.$this->value);
    }
}
