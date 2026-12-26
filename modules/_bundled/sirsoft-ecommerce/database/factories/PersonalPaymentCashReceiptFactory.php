<?php

namespace Modules\Sirsoft\Ecommerce\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Sirsoft\Ecommerce\Enums\CashReceiptIssueStatus;
use Modules\Sirsoft\Ecommerce\Enums\CashReceiptTransactionType;
use Modules\Sirsoft\Ecommerce\Enums\CashReceiptType;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentCashReceipt;

/**
 * 개인결제 현금영수증 이력 Factory (테스트용)
 */
class PersonalPaymentCashReceiptFactory extends Factory
{
    protected $model = PersonalPaymentCashReceipt::class;

    /**
     * 기본 정의 (발급 완료된 소득공제 영수증)
     *
     * @return array 기본 속성 배열
     */
    public function definition(): array
    {
        return [
            'personal_payment_id' => PersonalPayment::factory(),
            'provider' => 'tosspayments',
            'receipt_key' => 'rk_'.\fake()->unique()->bothify('????????????'),
            'transaction_type' => CashReceiptTransactionType::ISSUE,
            'receipt_type' => CashReceiptType::INCOME,
            'amount' => 1000,
            'tax_free_amount' => 0,
            'identifier_masked' => '*******5678',
            'issue_status' => CashReceiptIssueStatus::COMPLETED,
            'issued_at' => now(),
        ];
    }
}
