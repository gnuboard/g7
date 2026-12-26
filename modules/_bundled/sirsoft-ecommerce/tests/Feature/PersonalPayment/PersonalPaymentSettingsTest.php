<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 개인결제 설정(D11) — 저장 검증의 남은 갈래·관리자/공개 설정 API 노출 범위·새 설치 기본값
 *
 * 시나리오 매니페스트: `tests/scenarios/admin-personal-payment.yaml`
 */
class PersonalPaymentSettingsTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    private const ADMIN_SETTINGS = '/api/modules/sirsoft-ecommerce/admin/settings';

    /**
     * 설정 권한 관리자를 만듭니다.
     *
     * @return User 관리자
     */
    private function settingsAdmin(): User
    {
        return $this->createAdminUser(['sirsoft-ecommerce.settings.update', 'sirsoft-ecommerce.settings.read']);
    }

    /**
     * 개인결제 설정만 바꿔 저장 요청을 보냅니다.
     *
     * @param  User  $admin  관리자
     * @param  array<string, mixed>  $pp  개인결제 설정
     * @return TestResponse 응답
     */
    private function save(User $admin, array $pp): TestResponse
    {
        $current = app(EcommerceSettingsService::class)->getSettings('order_settings');

        return $this->actingAs($admin)->putJson(self::ADMIN_SETTINGS, [
            '_tab' => 'order_settings',
            'order_settings' => array_merge($current, ['personal_payment' => $pp]),
        ]);
    }

    /**
     * 예치금·무료 id 는 개인결제 수단으로 저장할 수 없고, 기본 유효 기간 하한(0)은 422 다 (D11)
     *
     * @scenario setting=deposit|free|days_zero
     *
     * @effects personal_payment_setting_validation
     *
     * @return void 반환값 없음
     */
    public function test_rejects_deposit_free_and_zero_days(): void
    {
        $this->setUpPersonalPaymentSettings(['card']);
        $admin = $this->settingsAdmin();

        $this->save($admin, ['payment_methods' => ['card', 'deposit'], 'default_expire_days' => 7])
            ->assertStatus(422)->assertJsonValidationErrors('order_settings.personal_payment.payment_methods.1');
        $this->save($admin, ['payment_methods' => ['free'], 'default_expire_days' => 7])
            ->assertStatus(422)->assertJsonValidationErrors('order_settings.personal_payment.payment_methods.0');
        $this->save($admin, ['payment_methods' => ['card'], 'default_expire_days' => 0])
            ->assertStatus(422)->assertJsonValidationErrors('order_settings.personal_payment.default_expire_days');

        // 경계 안쪽(1·90)은 저장된다
        $this->save($admin, ['payment_methods' => ['card'], 'default_expire_days' => 1])->assertOk();
        $this->save($admin, ['payment_methods' => ['card'], 'default_expire_days' => 90])->assertOk();
        $this->assertSame(90, (int) app(EcommerceSettingsService::class)->getSetting('order_settings.personal_payment.default_expire_days'));
    }

    /**
     * 비운 칸의 거절 사유가 「… 필드가 있을 때 … 필드는 필수입니다」 틀 문구가 아니라 고칠 내용을 말한다 (7.2.3 실측 X1-D8).
     *
     * @scenario setting=empty
     *
     * @effects settings_required_messages_are_plain
     *
     * @return void 반환값 없음
     */
    public function test_empty_values_are_rejected_with_plain_messages(): void
    {
        $this->setUpPersonalPaymentSettings(['card']);
        $admin = $this->settingsAdmin();

        $response = $this->save($admin, ['payment_methods' => [], 'default_expire_days' => 7]);
        $response->assertStatus(422);
        $this->assertSame([__('sirsoft-ecommerce::validation.personal_payment.setting_methods_required')], $response->json('errors')['order_settings.personal_payment.payment_methods']);

        $basic = app(EcommerceSettingsService::class)->getSettings('basic_info');
        $response = $this->actingAs($admin)->putJson(self::ADMIN_SETTINGS, ['_tab' => 'basic_info', 'basic_info' => array_merge($basic, ['shop_name' => ''])]);
        $response->assertStatus(422);
        $this->assertSame([__('sirsoft-ecommerce::validation.custom.basic_info.shop_name.required')], $response->json('errors')['basic_info.shop_name']);
    }

    /**
     * 관리자 설정 API 는 order_settings.personal_payment 를 싣고, 공개 설정 API(결제·체크아웃)는 싣지 않는다 (D11)
     *
     * @scenario setting=admin_api|public_api
     *
     * @effects personal_payment_setting_exposed_only_to_admin
     *
     * @return void 반환값 없음
     */
    public function test_admin_api_has_key_public_api_does_not(): void
    {
        $this->setUpPersonalPaymentSettings(['card', 'bank']);

        $admin = $this->actingAs($this->settingsAdmin())->getJson(self::ADMIN_SETTINGS)->assertOk();
        $this->assertSame(['card', 'bank'], $admin->json('data.order_settings.personal_payment.payment_methods'));
        $this->assertSame(7, (int) $admin->json('data.order_settings.personal_payment.default_expire_days'));

        $this->app['auth']->forgetGuards();
        foreach (['/api/modules/sirsoft-ecommerce/settings/payment', '/api/modules/sirsoft-ecommerce/settings/checkout'] as $url) {
            $public = $this->getJson($url)->assertOk();
            $this->assertIsArray($public->json('data.order_settings'), $url);
            $this->assertArrayNotHasKey('personal_payment', $public->json('data.order_settings'), $url.' 에 개인결제 설정이 노출됨');
            $this->assertStringNotContainsString('personal_payment', (string) $public->getContent(), $url);
        }
    }

    /**
     * 새 설치 기본값 — 설정 서비스가 defaults.json 의 [card,bank,vbank,dbank,phone]·7 을 내놓는다 (D11)
     *
     * @scenario setting=fresh_install
     *
     * @effects personal_payment_setting_fresh_install_defaults
     *
     * @return void 반환값 없음
     */
    public function test_fresh_install_defaults(): void
    {
        $defaults = json_decode((string) file_get_contents(base_path('modules/_bundled/sirsoft-ecommerce/config/settings/defaults.json')), true);
        $declared = $defaults['defaults']['order_settings']['personal_payment'] ?? $defaults['order_settings']['personal_payment'] ?? null;
        $this->assertSame(['payment_methods' => ['card', 'bank', 'vbank', 'dbank', 'phone'], 'default_expire_days' => 7], $declared);

        $settings = app(EcommerceSettingsService::class);
        $this->assertSame(['card', 'bank', 'vbank', 'dbank', 'phone'], $settings->getSetting('order_settings.personal_payment.payment_methods'));
        $this->assertSame(7, (int) $settings->getSetting('order_settings.personal_payment.default_expire_days'));
    }
}
