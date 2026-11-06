<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Tests\Unit\Listeners;

use App\Extension\HookManager;
use App\Services\PluginSettingsService;
use App\Support\AssetUrl;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Plugins\Sirsoft\PayKginicis\Listeners\RegisterEasyPayMethodsListener;
use Plugins\Sirsoft\PayKginicis\Listeners\RegisterPgProviderListener;
use Plugins\Sirsoft\PayKginicis\Tests\PluginTestCase;

/**
 * KG 이니시스 PG 등록 리스너가 화면에 내려 주는 클라이언트 설정을 검증한다.
 */
class RegisterPgProviderListenerTest extends PluginTestCase
{
    /**
     * 운영 모드에서 운영 MID 가 비면 서명 키가 있어도 표준결제와 모바일결제를 미설정으로 알리는지 확인한다.
     *
     * @scenario mode=live
     *
     * @effects live_mode_without_live_mid_reports_unconfigured
     *
     * @return void 반환값 없음
     */
    public function test_live_standard_config_reports_unconfigured_when_live_mid_is_missing(): void
    {
        $this->mockSettings([
            'is_test_mode' => false,
            'live_mid' => '',
            'live_sign_key' => 'live-sign-key',
            'live_mobile_hash_key' => 'live-mobile-hash-key',
        ]);

        $config = (new RegisterPgProviderListener)->getClientConfig([], 'kginicis');

        $this->assertSame('', $config['mid']);
        $this->assertFalse($config['standard_configured']);
        $this->assertFalse($config['mobile_configured']);
    }

    /**
     * INIpay PRO 는 운영 해시키가 있는 상점만 쓰고, 없으면 기존 결제 모듈에 남는다.
     *
     * @scenario mode=live
     *
     * @effects pro_is_enabled_only_with_the_hash_key
     *
     * @return void 반환값 없음
     */
    public function test_pro_is_enabled_only_with_the_hash_key(): void
    {
        $this->mockSettings([
            'is_test_mode' => false,
            'live_mid' => 'live-mid',
            'live_sign_key' => 'live-sign-key',
            'live_mobile_hash_key' => '',
        ]);

        $config = (new RegisterPgProviderListener)->getClientConfig([], 'kginicis');

        $this->assertFalse($config['pro_enabled']);
        $this->assertTrue($config['standard_configured']);

        $this->mockSettings([
            'is_test_mode' => false,
            'live_mid' => 'live-mid',
            'live_sign_key' => 'live-sign-key',
            'live_mobile_hash_key' => 'live-mobile-hash-key',
        ]);

        $config = (new RegisterPgProviderListener)->getClientConfig([], 'kginicis');

        $this->assertTrue($config['pro_enabled']);
        $this->assertSame('https://paypro.inicis.com/std/payment/js/INIPayPro_v2.js', $config['pro_sdk_url']);
    }

    /**
     * 테스트 모드 설정이 갖춰지면 준비 완료로 알리고, 간편결제는 이커머스 주문설정에서 켠 수단만 싣는지 확인한다.
     *
     * 간편결제 토글은 이커머스 주문설정으로 옮겨 갔고 플러그인 설정 화면의 토글은 숨겨져 있다. 플러그인 값을
     * 주문설정과 반대로 두어, 주문서에 보이는 수단이 결제 시점에 막히던 회귀를 고정한다.
     * [case:backend-kginicis-easy-pay-settings-source]
     *
     * @scenario mode=test
     *
     * @effects client_config_lists_only_enabled_easy_pay_methods
     *
     * @return void 반환값 없음
     */
    public function test_client_config_exposes_enabled_easy_pay_methods_only(): void
    {
        $this->mockSettings([
            'is_test_mode' => true,
            'test_mid' => 'INIpayTest',
            'test_sign_key' => 'test-sign-key',
            'test_mobile_hash_key' => 'test-mobile-hash-key',
            'easy_pay_samsung_pay' => true,
            'easy_pay_naverpay' => false,
            'easy_pay_lpay' => true,
            'easy_pay_kakaopay' => false,
        ]);
        $this->subscribeEasyPayCatalog();
        $this->saveEasyPayActivation([
            'kginicis_samsung_pay' => false,
            'kginicis_naverpay' => true,
            'kginicis_lpay' => false,
            'kginicis_kakaopay' => true,
        ]);

        $config = (new RegisterPgProviderListener)->getClientConfig([], 'kginicis');

        $this->assertTrue($config['standard_configured']);
        $this->assertTrue($config['mobile_configured']);
        $this->assertSame(['kginicis_naverpay', 'kginicis_kakaopay'], $config['easy_pay_enabled_methods']);
    }

    /**
     * 주문설정에 간편결제 저장값이 아직 없으면 플러그인 설정이 카탈로그 기본값으로 쓰이는지 확인한다.
     *
     * @scenario mode=test
     *
     * @effects client_config_lists_only_enabled_easy_pay_methods
     *
     * @return void 반환값 없음
     */
    public function test_client_config_uses_plugin_setting_as_default_until_order_settings_are_saved(): void
    {
        $this->mockSettings([
            'is_test_mode' => true,
            'test_mid' => 'INIpayTest',
            'test_sign_key' => 'test-sign-key',
            'test_mobile_hash_key' => 'test-mobile-hash-key',
            'easy_pay_kakaopay' => true,
        ]);
        $this->subscribeEasyPayCatalog();
        $this->saveEasyPayActivation([]);

        $config = (new RegisterPgProviderListener)->getClientConfig([], 'kginicis');

        $this->assertSame(['kginicis_kakaopay'], $config['easy_pay_enabled_methods']);
    }

    /**
     * CBT 편의점 결제의 입금통보 주소(`notiUrl`)는 요청이 아니라 **설정된 사이트 주소**를 따른다.
     *
     * `url()` 은 요청 호스트·접두사를 싣는다 — 앞단 프록시가 접두사를 벗기는 배치에서 PG 에
     * 전달되는 통보 주소가 사이트 밖이 되고, 통보는 오류 없이 도착하지 않는다.
     *
     * @scenario base_path=subpath, navigation_direction=navigation
     *
     * @effects pg_return_and_notify_addresses_follow_the_configured_site_url
     *
     * @return void 반환값 없음
     */
    public function test_cbt_cvs_noti_url_follows_the_configured_site_url(): void
    {
        config(['app.url' => 'https://example.com/g7']);
        $this->mockSettings(['is_test_mode' => true]);

        try {
            $config = (new RegisterPgProviderListener)->getClientConfig([], 'kginicis');
        } finally {
            AssetUrl::forceBasePrefix(null);
        }

        $this->assertSame(
            'https://example.com/g7/plugins/sirsoft-pay_kginicis/payment/cbt/cvs-notify',
            $config['cbt_extra_data']['payment']['cvs']['notiUrl'],
        );
    }

    /**
     * 플러그인 설정 서비스를 주어진 설정을 돌려주는 목으로 바꿔 컨테이너에 넣는다.
     *
     * @param  array<string, mixed>  $settings  목이 돌려줄 플러그인 설정
     * @return void 반환값 없음
     */
    private function mockSettings(array $settings): void
    {
        $settingsService = $this->createMock(PluginSettingsService::class);
        $settingsService->method('get')
            ->willReturnCallback(fn (string $identifier, ?string $key = null, mixed $default = null): mixed => $key === null
                ? $settings
                : ($settings[$key] ?? $default));

        $this->app->instance(PluginSettingsService::class, $settingsService);
    }

    /**
     * 간편결제 카탈로그 훅을 실제 리스너로 구독합니다.
     *
     * @return void 반환값 없음
     */
    private function subscribeEasyPayCatalog(): void
    {
        $hook = 'sirsoft-ecommerce.settings.filter_available_payment_methods';
        $inject = [new RegisterEasyPayMethodsListener, 'injectEasyPayMethods'];

        HookManager::addFilter($hook, $inject, 20);
        $this->beforeApplicationDestroyed(fn () => HookManager::removeFilter($hook, $inject));
    }

    /**
     * 이커머스 주문설정에 간편결제 활성 상태를 저장합니다.
     *
     * @param  array<string, bool>  $activation  결제수단 ID => 활성 여부
     * @return void 반환값 없음
     */
    private function saveEasyPayActivation(array $activation): void
    {
        $methods = [['id' => 'card', 'is_active' => true]];
        foreach ($activation as $id => $isActive) {
            $methods[] = ['id' => $id, 'is_active' => $isActive];
        }

        app(EcommerceSettingsService::class)->setSetting('order_settings.payment_methods', $methods);
    }
}
