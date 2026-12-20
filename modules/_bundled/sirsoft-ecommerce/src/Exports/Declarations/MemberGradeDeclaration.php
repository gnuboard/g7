<?php

namespace Modules\Sirsoft\Ecommerce\Exports\Declarations;

use Modules\Sirsoft\Ecommerce\Exports\ExportExclusion;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;

/**
 * 회원 등급 배정 행 내보내기 선언.
 *
 * 등급 이름·집계 금액·집계 횟수·마지막 확정일은 `MemberGradeExportType` 의 계산 필드로 낸다.
 */
final class MemberGradeDeclaration implements ModelDeclaration
{
    /**
     * {@inheritDoc}
     */
    public static function model(): string
    {
        return UserGrade::class;
    }

    /**
     * {@inheritDoc}
     */
    public static function fields(): array
    {
        return [
            'locked' => ['type' => 'boolean', 'personal' => false],
            'locked_until' => ['type' => 'date', 'personal' => false],
            'assigned_at' => ['type' => 'datetime', 'personal' => false],
            'last_promoted_at' => ['type' => 'datetime', 'personal' => false],
            'evaluated_at' => ['type' => 'datetime', 'personal' => false],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public static function excluded(): array
    {
        return [
            'id' => ExportExclusion::PRIMARY_KEY,
            'user_id' => ExportExclusion::FOREIGN_KEY,
            'grade_id' => ExportExclusion::FOREIGN_KEY,
            'pending_grade_id' => ExportExclusion::FOREIGN_KEY,
            'pending_direction' => ExportExclusion::INTERNAL,
            'pending_since' => ExportExclusion::INTERNAL,
            'pending_rejected_at' => ExportExclusion::INTERNAL,
            'pending_metrics' => ExportExclusion::SNAPSHOT,
            'metrics' => ExportExclusion::SNAPSHOT,
            'created_at' => ExportExclusion::RECORD_META,
            'updated_at' => ExportExclusion::RECORD_META,
        ];
    }
}
