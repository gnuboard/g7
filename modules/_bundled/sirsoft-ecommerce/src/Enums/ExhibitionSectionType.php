<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 기획전 구역 종류 Enum
 *
 * 만든 뒤 종류를 바꿀 수 없다(종류마다 저장하는 값이 달라 바꾸면 값이 사라진다). 종류별 개수 한도도 여기 둔다.
 */
enum ExhibitionSectionType: string
{
    case CONTENT = 'content';   // 본문 (에디터 글, 가둔 스타일)
    case IMAGE = 'image';       // 이미지 (PC·모바일, 링크)
    case PRODUCTS = 'products'; // 상품 묶음
    case COUPONS = 'coupons';   // 쿠폰 (다운로드 쿠폰)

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
     * 기획전 하나에 둘 수 있는 이 종류의 구역 수 상한을 반환합니다.
     *
     * @return int 상한
     */
    public function limit(): int
    {
        return match ($this) {
            self::PRODUCTS => 30,
            self::CONTENT => 15,
            self::IMAGE => 15,
            self::COUPONS => 3,
        };
    }

    /**
     * 다국어 라벨을 반환합니다.
     *
     * @return string 표시 이름
     */
    public function label(): string
    {
        return __('sirsoft-ecommerce::enums.exhibition_section_type.'.$this->value);
    }
}
