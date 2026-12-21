<?php

namespace Modules\Sirsoft\Ecommerce\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTaxTypeEnum;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;

/**
 * 개인결제 Factory (테스트용)
 *
 * 링크 토큰 원문은 `withToken()` 으로 정하지 않으면 무작위다 — 원문이 필요한 테스트는
 * `linkToken` 상태 값을 함께 받는다.
 */
class PersonalPaymentFactory extends Factory
{
    protected $model = PersonalPayment::class;

    /**
     * 기본 정의
     *
     * @return array 기본 속성 배열
     */
    public function definition(): array
    {
        $faker = \fake();
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        return [
            'payment_number' => 'PP'.strtoupper($faker->unique()->bothify('##############')),
            'status' => PersonalPaymentStatusEnum::PENDING,
            'title' => '[test] '.$faker->words(3, true),
            'content' => null,
            'amount' => 5000,
            'currency' => 'KRW',
            'tax_type' => PersonalPaymentTaxTypeEnum::TAXABLE,
            'user_id' => null,
            'recipient_name' => '홍길동',
            'recipient_phone' => '01012345678',
            'recipient_email' => null,
            'recipient_locale' => 'ko',
            'order_id' => null,
            'allowed_payment_methods' => ['card', 'bank', 'vbank', 'dbank', 'phone'],
            'expires_at' => now()->addDays(7),
            'link_token_hash' => hash('sha256', $token),
            'link_token_encrypted' => $token,
            'admin_memo' => null,
        ];
    }

    /**
     * 링크 토큰 원문을 지정합니다.
     *
     * @param  string|null  $token  토큰 원문 (null 이면 무작위)
     * @return static
     */
    public function withToken(?string $token = null): static
    {
        $token ??= Str::random(43);

        return $this->state(fn () => [
            'link_token_hash' => hash('sha256', $token),
            'link_token_encrypted' => $token,
        ]);
    }

    /**
     * 결제 완료 상태로 설정합니다.
     *
     * @return static
     */
    public function paid(): static
    {
        return $this->state(fn (array $attrs) => [
            'status' => PersonalPaymentStatusEnum::PAID,
            'paid_amount' => $attrs['amount'] ?? 5000,
            'paid_at' => now(),
        ]);
    }

    /**
     * 기한이 지난 상태로 설정합니다. (상태는 그대로 — 만료 스케줄 전 상황)
     *
     * @return static
     */
    public function pastDue(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinute()]);
    }
}
