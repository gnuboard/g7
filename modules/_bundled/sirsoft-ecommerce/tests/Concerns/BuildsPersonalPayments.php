<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Concerns;

use App\Extension\HookManager;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\PaymentMethodResolver;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentService;

/**
 * 개인결제 시험 준비
 *
 * 결제수단(카드·계좌이체·가상계좌·휴대폰 = 가짜 PG `testpg`, 무통장 = 입금 계좌 1개)·개인결제 설정(D11)·마일리지 설정을 깔고,
 * 관리자·개인결제를 만든다. 실제 PG 는 부르지 않는다 — 승인·환불·가상계좌 닫기는 각 시험이 필터로 흉내 낸다.
 */
trait BuildsPersonalPayments
{
    /** 가짜 PG id */
    protected string $pg = 'testpg';

    /**
     * 결제수단·개인결제 설정을 깝니다.
     *
     * @param  array<int, string>  $personalMethods  개인결제 설정 수단 (D11)
     * @param  array<string, bool>  $activeOverride  수단별 켜짐 덮어쓰기
     * @param  bool  $mileageEnabled  마일리지 켜짐
     * @return void 반환값 없음
     */
    protected function setUpPersonalPaymentSettings(array $personalMethods = ['card', 'bank', 'vbank', 'dbank', 'phone'], array $activeOverride = [], bool $mileageEnabled = false): void
    {
        HookManager::addFilter('sirsoft-ecommerce.payment.registered_pg_providers', function (array $providers) {
            $providers[] = ['id' => $this->pg, 'name' => 'Test PG', 'payment_handler' => 'testpg.requestPayment', 'supported_methods' => ['card', 'bank', 'vbank', 'phone']];

            return $providers;
        });

        $methods = [];
        $order = 1;
        foreach (['card', 'bank', 'vbank', 'dbank', 'phone', 'point'] as $id) {
            $methods[] = [
                'id' => $id,
                'pg_provider' => in_array($id, ['dbank', 'point'], true) ? null : $this->pg,
                'sort_order' => $order++,
                'is_active' => $activeOverride[$id] ?? ($id !== 'point'),
                'min_order_amount' => 0,
            ];
        }

        $settings = app(EcommerceSettingsService::class);
        $current = $settings->getSettings('order_settings');
        $current['payment_methods'] = $methods;
        $current['default_pg_provider'] = $this->pg;
        $current['bank_accounts'] = [['bank_code' => '004', 'account_number' => '123-456-789', 'account_holder' => '테스트상점', 'is_active' => true, 'is_default' => true]];
        $current['personal_payment'] = ['payment_methods' => $personalMethods, 'default_expire_days' => 7];
        $current['auto_cancel_days'] = 3;
        $settings->saveSettings(['order_settings' => $current]);

        $mileage = $settings->getSettings('mileage');
        $mileage['enabled'] = $mileageEnabled;
        $mileage['default_earn_rate'] = 1;
        $mileage['no_earn_when_points_used'] = false;
        $mileage['no_earn_payment_methods'] = [];
        $settings->saveSettings(['mileage' => $mileage]);

        app(PaymentMethodResolver::class)->flushCache();
    }

    /**
     * 개인결제 권한을 가진 관리자를 만듭니다.
     *
     * @param  array<int, string>  $actions  부여할 권한 동작 목록 (read·update·delete·refund)
     * @return User 관리자
     */
    protected function personalPaymentAdmin(array $actions = ['read', 'update', 'delete', 'refund']): User
    {
        return $this->createAdminUser(array_map(fn ($a) => 'sirsoft-ecommerce.personal-payments.'.$a, $actions));
    }

    /**
     * 생성 입력 기본값을 만듭니다.
     *
     * @param  array<string, mixed>  $overrides  덮어쓰기
     * @return array<string, mixed> 입력
     */
    protected function personalPaymentInput(array $overrides = []): array
    {
        return array_merge([
            'recipient_type' => 'guest',
            'recipient_name' => '홍길동',
            'recipient_phone' => '010-1234-5678',
            'recipient_email' => null,
            'title' => '[pp930] 추가 배송비',
            'content' => null,
            'amount' => 5000,
            'tax_type' => 'taxable',
            'expires_at' => now()->addDays(3)->setTimezone(config('app.timezone'))->format('Y-m-d H:i'),
            'allowed_payment_methods' => ['card', 'bank', 'vbank', 'dbank', 'phone'],
        ], $overrides);
    }

    /**
     * 서비스로 개인결제를 만들고 링크 토큰을 함께 돌려줍니다.
     *
     * @param  array<string, mixed>  $overrides  입력 덮어쓰기
     * @param  int|null  $adminId  관리자
     * @return array{0: PersonalPayment, 1: string} [개인결제, 토큰]
     */
    protected function makePersonalPayment(array $overrides = [], ?int $adminId = null): array
    {
        $payment = app(PersonalPaymentService::class)->create($this->personalPaymentInput($overrides), $adminId);

        return [$payment->fresh(), (string) $payment->link_token_encrypted];
    }
}
