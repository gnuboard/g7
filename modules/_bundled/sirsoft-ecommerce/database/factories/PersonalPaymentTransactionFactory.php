<?php

namespace Modules\Sirsoft\Ecommerce\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;

/**
 * 개인결제 거래 Factory (테스트용)
 */
class PersonalPaymentTransactionFactory extends Factory
{
    protected $model = PersonalPaymentTransaction::class;

    /**
     * 기본 정의
     *
     * @return array 기본 속성 배열
     */
    public function definition(): array
    {
        return [
            'personal_payment_id' => PersonalPayment::factory(),
            'payment_method' => 'card',
            'pg_provider' => 'tosspayments',
            'status' => PersonalPaymentTransactionStatusEnum::IN_PROGRESS,
            'amount' => 5000,
            'pg_amount' => 5000,
            'mileage_amount' => 0,
        ];
    }

    /**
     * 결제 완료 상태로 설정합니다.
     *
     * @return static
     */
    public function paid(): static
    {
        return $this->state(fn () => [
            'status' => PersonalPaymentTransactionStatusEnum::PAID,
            'transaction_id' => 'tx_'.\fake()->unique()->uuid(),
            'paid_at' => now(),
        ]);
    }
}
