<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Settings;

use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 1.4.3 에 생긴 쇼핑몰 설정의 저장·검증·공개 범위
 */
class GuestPurchaseSettingsTest extends ModuleTestCase
{
    private const URL = '/api/modules/sirsoft-ecommerce/admin/settings';

    /**
     * 설정을 저장하고 응답 상태와 오류 키를 돌려줍니다.
     *
     * @param  string  $category  설정 묶음
     * @param  array  $values  값
     * @return array{0: int, 1: array<int, string>} 상태 코드, 오류 키
     */
    private function save(string $category, array $values): array
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.settings.read', 'sirsoft-ecommerce.settings.update']);
        $response = $this->actingAs($admin, 'sanctum')->putJson(self::URL, ['_tab' => $category, $category => $values]);

        return [$response->status(), array_keys($response->json('errors') ?? [])];
    }

    /**
     * 비회원 장바구니를 끄면 비회원 구매도 꺼진 값으로 저장된다.
     *
     * @scenario case=settings
     *
     * @effects cart_off_forces_checkout_off, consent_text_saved_per_locale
     *
     * @return void 반환값 없음
     */
    public function test_cart_off_turns_checkout_off(): void
    {
        $this->assertSame([200, []], $this->save('order_settings', [
            'guest_cart_enabled' => false, 'guest_checkout_enabled' => true, 'guest_privacy_consent' => ['ko' => '동의 글', 'en' => ''],
        ]));
        $settings = app(EcommerceSettingsService::class);
        $this->assertFalse($settings->getSetting('order_settings.guest_checkout_enabled'));
        $this->assertSame('동의 글', $settings->getSetting('order_settings.guest_privacy_consent')['ko']);

        $this->assertSame([200, []], $this->save('order_settings', ['guest_cart_enabled' => true, 'guest_checkout_enabled' => false]));
        $this->assertTrue($settings->getSetting('order_settings.guest_cart_enabled'));
        $this->assertFalse($settings->getSetting('order_settings.guest_checkout_enabled'));
    }

    /**
     * 0·"0"·1·"1" 처럼 검증(boolean)이 받는 다른 모양으로 보내도 참/거짓으로 저장되고, 장바구니를 끄면 구매도 꺼진다.
     *
     * @scenario case=settings
     *
     * @effects guest_switches_stored_as_booleans
     *
     * @return void 반환값 없음
     */
    public function test_switch_values_are_stored_as_booleans(): void
    {
        $settings = app(EcommerceSettingsService::class);
        foreach ([[0, '1'], ['0', 1]] as [$cart, $checkout]) {
            $this->assertSame(200, $this->save('order_settings', ['guest_cart_enabled' => $cart, 'guest_checkout_enabled' => $checkout])[0], json_encode([$cart, $checkout]));
            $this->assertSame([false, false], [
                $settings->getSetting('order_settings.guest_cart_enabled'),
                $settings->getSetting('order_settings.guest_checkout_enabled'),
            ], json_encode([$cart, $checkout]));
        }

        $this->save('order_settings', ['guest_cart_enabled' => '1', 'guest_checkout_enabled' => 1]);
        $this->assertSame([true, true], [$settings->getSetting('order_settings.guest_cart_enabled'), $settings->getSetting('order_settings.guest_checkout_enabled')]);
    }

    /**
     * 희망배송일 일수는 한도 안의 정수만, 적립 제외 결제수단은 있는 수단만 받는다.
     *
     * @scenario case=settings
     *
     * @effects desired_delivery_limits_enforced, unknown_no_earn_method_rejected
     *
     * @return void 반환값 없음
     */
    public function test_limits_and_whitelists(): void
    {
        foreach ([['desired_delivery_min_days', -1], ['desired_delivery_min_days', 31], ['desired_delivery_min_days', null], ['desired_delivery_window_days', 0], ['desired_delivery_window_days', 366]] as [$key, $value]) {
            [$status, $errors] = $this->save('order_settings', [$key => $value]);
            $this->assertSame(422, $status, "{$key}=".json_encode($value));
            $this->assertContains("order_settings.{$key}", $errors);
        }
        $this->assertSame(200, $this->save('order_settings', ['desired_delivery_min_days' => 0, 'desired_delivery_window_days' => 365])[0]);

        $this->assertContains('mileage.no_earn_payment_methods.0', $this->save('mileage', ['enabled' => false, 'no_earn_payment_methods' => ['없는수단']])[1]);
        $this->assertSame(200, $this->save('mileage', ['enabled' => false, 'no_earn_payment_methods' => ['dbank']])[0]);
        $this->assertSame(200, $this->save('mileage', ['enabled' => false, 'no_earn_payment_methods' => []])[0]);
        $this->assertSame([], app(EcommerceSettingsService::class)->getSetting('mileage.no_earn_payment_methods'));
    }

    /**
     * 화면에 공개되는 주문설정은 비회원 스위치 두 개뿐이다 (입금 계좌 등은 새지 않는다).
     *
     * @scenario case=settings
     *
     * @effects only_two_order_settings_are_public
     *
     * @return void 반환값 없음
     */
    public function test_only_the_two_switches_are_public(): void
    {
        $defaults = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/config/settings/defaults.json'), true);
        $schema = $defaults['frontend_schema']['order_settings'];

        $this->assertTrue($schema['expose']);
        $this->assertSame(['guest_cart_enabled', 'guest_checkout_enabled'], array_keys(array_filter($schema['fields'], fn (array $field): bool => $field['expose'])));
    }

    /**
     * 아무것도 저장하지 않은 상점은 두 스위치가 켜져 있고 동의 문구가 비어 있다 (업데이트해도 종전대로 주문된다).
     *
     * @scenario case=settings
     *
     * @effects guest_defaults_keep_previous_behavior
     *
     * @return void 반환값 없음
     */
    public function test_defaults_keep_previous_behavior(): void
    {
        $settings = app(EcommerceSettingsService::class);
        $this->assertTrue($settings->getSetting('order_settings.guest_cart_enabled'));
        $this->assertTrue($settings->getSetting('order_settings.guest_checkout_enabled'));
        $this->assertSame([], array_filter((array) $settings->getSetting('order_settings.guest_privacy_consent')));

        // 서비스는 활성 설치본의 기본값을 읽으므로 배포되는 선언 자체도 본다
        $defaults = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/config/settings/defaults.json'), true)['defaults'];
        $this->assertTrue($defaults['order_settings']['guest_cart_enabled']);
        $this->assertTrue($defaults['order_settings']['guest_checkout_enabled']);
        $this->assertSame([], $defaults['order_settings']['guest_privacy_consent']);
    }
}
