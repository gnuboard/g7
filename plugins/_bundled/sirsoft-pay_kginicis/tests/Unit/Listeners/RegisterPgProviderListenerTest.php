<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Tests\Unit\Listeners;

use App\Services\PluginSettingsService;
use App\Support\AssetUrl;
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
     * INIpay PRO 는 운영자가 「INIpay PRO 결제창 사용」을 켜고 해시키가 있을 때만 쓴다.
     *
     * 끄면 해시키가 있어도 기존 결제창(PC 표준결제창·모바일 결제창)으로 결제하고, 켜도 해시키가 없으면
     * PRO 결제창을 열 수 없어 기존 결제창에 남는다.
     *
     * @scenario mode=live
     *
     * @effects pro_follows_the_operator_switch_and_the_hash_key
     *
     * @return void 반환값 없음
     */
    public function test_pro_follows_the_operator_switch_and_the_hash_key(): void
    {
        $live = [
            'is_test_mode' => false,
            'live_mid' => 'live-mid',
            'live_sign_key' => 'live-sign-key',
        ];

        $this->mockSettings($live + ['use_inipay_pro' => true, 'live_mobile_hash_key' => '']);
        $config = (new RegisterPgProviderListener)->getClientConfig([], 'kginicis');
        $this->assertFalse($config['pro_enabled'], '해시키가 없으면 켜도 PRO 를 쓰지 않는다');
        $this->assertTrue($config['standard_configured']);

        $this->mockSettings($live + ['use_inipay_pro' => false, 'live_mobile_hash_key' => 'live-mobile-hash-key']);
        $config = (new RegisterPgProviderListener)->getClientConfig([], 'kginicis');
        $this->assertFalse($config['pro_enabled'], '끄면 해시키가 있어도 기존 결제창을 쓴다');
        $this->assertTrue($config['mobile_configured'], '끈 상점도 모바일 기존 결제창은 그대로 쓸 수 있다');

        $this->mockSettings($live + ['use_inipay_pro' => true, 'live_mobile_hash_key' => 'live-mobile-hash-key']);
        $config = (new RegisterPgProviderListener)->getClientConfig([], 'kginicis');
        $this->assertTrue($config['pro_enabled']);
        $this->assertSame('https://paypro.inicis.com/std/payment/js/INIPayPro_v2.js', $config['pro_sdk_url']);
    }

    /**
     * 테스트 모드도 같은 켜기 설정을 따른다 — 기본 테스트 해시키가 있어도 끄면 기존 결제창이다.
     *
     * @scenario mode=test
     *
     * @effects pro_follows_the_operator_switch_and_the_hash_key
     *
     * @return void 반환값 없음
     */
    public function test_test_mode_pro_follows_the_operator_switch(): void
    {
        $test = [
            'is_test_mode' => true,
            'test_mid' => 'INIpayTest',
            'test_sign_key' => 'test-sign-key',
            'test_mobile_hash_key' => 'test-mobile-hash-key',
        ];

        $this->mockSettings($test + ['use_inipay_pro' => false]);
        $this->assertFalse((new RegisterPgProviderListener)->getClientConfig([], 'kginicis')['pro_enabled']);

        $this->mockSettings($test + ['use_inipay_pro' => true]);
        $this->assertTrue((new RegisterPgProviderListener)->getClientConfig([], 'kginicis')['pro_enabled']);
    }

    /**
     * 간편결제 사용 여부는 주문서 표시(이커머스 주문설정)가 정하고, 결제 시점에 플러그인이 다시 막지 않는다.
     *
     * NHN KCP·나이스페이먼츠와 같은 기준이다. 플러그인이 다른 확장의 설정을 직접 읽어 다시 판정하면 두 값이
     * 어긋날 때 주문서에 보이는 수단이 결제하기에서 막힌다. 그래서 클라이언트 설정에 활성 목록을 싣지 않는다.
     * [case:backend-kginicis-easy-pay-settings-source]
     *
     * @scenario mode=test
     *
     * @effects easy_pay_follows_the_checkout_listing_without_a_second_gate
     *
     * @return void 반환값 없음
     */
    public function test_client_config_does_not_gate_easy_pay_a_second_time(): void
    {
        $this->mockSettings([
            'is_test_mode' => true,
            'test_mid' => 'INIpayTest',
            'test_sign_key' => 'test-sign-key',
            'test_mobile_hash_key' => 'test-mobile-hash-key',
            'easy_pay_kakaopay' => false,
        ]);

        $config = (new RegisterPgProviderListener)->getClientConfig([], 'kginicis');

        $this->assertTrue($config['standard_configured']);
        $this->assertTrue($config['mobile_configured']);
        $this->assertArrayNotHasKey('easy_pay_enabled_methods', $config);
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
}
