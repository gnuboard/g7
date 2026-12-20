<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 회원 등급 변경 사유 유형 Enum (등급 이력 reason_type)
 */
enum GradeChangeReason: string
{
    case PROMOTED = 'promoted'; // 산정 승급
    case DEMOTED = 'demoted'; // 산정 강등
    case MANUAL = 'manual'; // 관리자 수동 지정
    case APPROVED = 'approved'; // 승인 대기 승인
    case APPROVAL_REJECTED = 'approval_rejected'; // 승인 대기 반려
    case GRADE_DELETED = 'grade_deleted'; // 등급 삭제로 이동
    case LOCK_EXPIRED = 'lock_expired'; // 등급 고정 만료
    case INITIAL = 'initial'; // 도입 산정

    /**
     * 다국어 라벨을 반환합니다.
     *
     * @return string 라벨
     */
    public function label(): string
    {
        return __('sirsoft-ecommerce::enums.grade_change_reason.'.$this->value);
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
