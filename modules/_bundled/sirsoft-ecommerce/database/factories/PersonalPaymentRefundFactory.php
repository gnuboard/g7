<?php

namespace Modules\Sirsoft\Ecommerce\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentRefundMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentRefundStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentRefund;

/**
 * 개인결제 환불 Factory (테스트용)
 */
class PersonalPaymentRefundFactory extends Factory
{
    protected $model = PersonalPaymentRefund::class;

    /**
     * 기본 정의
     *
     * @return array 기본 속성 배열
     */
    public function definition(): array
    {
        return [
            'personal_payment_id' => PersonalPayment::factory(),
            'refund_number' => 'RF'.strtoupper(\fake()->unique()->bothify('##############')),
            'amount' => 1000,
            'pg_amount' => 1000,
            'method' => PersonalPaymentRefundMethodEnum::PG,
            'status' => PersonalPaymentRefundStatusEnum::COMPLETED,
            'refunded_at' => now(),
        ];
    }
}
