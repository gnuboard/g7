<?php

namespace Modules\Sirsoft\Ecommerce\Exports\Declarations;

use Modules\Sirsoft\Ecommerce\Exports\ExportExclusion;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;

/**
 * 개인결제 (PersonalPayment) 내보내기 선언 — 모든 컬럼은 내보내거나(값 종류·개인정보 여부·합계 여부) 제외(사유)한다.
 */
final class PersonalPaymentDeclaration implements ModelDeclaration
{
    /**
     * {@inheritDoc}
     */
    public static function model(): string
    {
        return PersonalPayment::class;
    }

    /**
     * {@inheritDoc}
     */
    public static function fields(): array
    {
        return [
            'payment_number' => ['type' => 'string', 'personal' => false],
            'status' => ['type' => 'enum', 'personal' => false],
            'title' => ['type' => 'string', 'personal' => false],
            'content' => ['type' => 'string', 'personal' => false],
            'amount' => ['type' => 'money', 'personal' => false, 'summable' => true],
            'currency' => ['type' => 'string', 'personal' => false],
            'tax_type' => ['type' => 'enum', 'personal' => false],
            'recipient_name' => ['type' => 'string', 'personal' => true],
            'recipient_phone' => ['type' => 'string', 'personal' => true],
            'recipient_email' => ['type' => 'string', 'personal' => true],
            'expires_at' => ['type' => 'datetime', 'personal' => false],
            'admin_memo' => ['type' => 'string', 'personal' => true],
            'paid_amount' => ['type' => 'money', 'personal' => false, 'summable' => true],
            'refunded_amount' => ['type' => 'money', 'personal' => false, 'summable' => true],
            'paid_at' => ['type' => 'datetime', 'personal' => false],
            'refunded_at' => ['type' => 'datetime', 'personal' => false],
            'cancelled_at' => ['type' => 'datetime', 'personal' => false],
            'mileage_earn_amount' => ['type' => 'money', 'personal' => false, 'summable' => true],
            'mileage_used_amount' => ['type' => 'money', 'personal' => false, 'summable' => true],
            'mileage_earned_amount' => ['type' => 'money', 'personal' => false, 'summable' => true],
            'mileage_earn_reclaimed_amount' => ['type' => 'money', 'personal' => false, 'summable' => true],
            'mileage_use_restored_amount' => ['type' => 'money', 'personal' => false, 'summable' => true],
            'created_at' => ['type' => 'datetime', 'personal' => false],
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
            'order_id' => ExportExclusion::FOREIGN_KEY,
            'created_by' => ExportExclusion::FOREIGN_KEY,
            'updated_by' => ExportExclusion::FOREIGN_KEY,
            'recipient_locale' => ExportExclusion::INTERNAL,
            'allowed_payment_methods' => ExportExclusion::INTERNAL,
            'link_token_hash' => ExportExclusion::SECRET,
            'link_token_encrypted' => ExportExclusion::SECRET,
            'expired_at_marked' => ExportExclusion::INTERNAL,
            'payment_started_at' => ExportExclusion::INTERNAL,
            'allow_mileage_use' => ExportExclusion::INTERNAL,
            'updated_at' => ExportExclusion::RECORD_META,
            'deleted_at' => ExportExclusion::SOFT_DELETE,
        ];
    }
}
