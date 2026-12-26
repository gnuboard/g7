<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 기획전 진행 상태 Enum
 *
 * 저장하는 값이 아니라 기간(시작·종료 일시)과 지금 시각으로 계산하는 상태다. 관리자 목록 필터와 사용자 카드 뱃지가 쓴다.
 */
enum ExhibitionStatus: string
{
    case SCHEDULED = 'scheduled'; // 예정 (시작 전)
    case ONGOING = 'ongoing';     // 진행 중
    case ENDED = 'ended';         // 종료

    /**
     * 허용값 목록을 반환합니다.
     *
     * @return array<int, string> 상태 값 목록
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
        return __('sirsoft-ecommerce::enums.exhibition_status.'.$this->value);
    }
}
