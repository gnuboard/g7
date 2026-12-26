<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Tests\Unit\Upgrades;

use App\Extension\UpgradeContext;
use App\Support\ExtensionStoragePath;
use App\Upgrades\Data\Ext\Plugins\SirsoftPayKginicis\V1_4_0\Migrations\KeepLegacyPaymentWindowForExistingStores;
use Illuminate\Support\Facades\File;
use Plugins\Sirsoft\PayKginicis\Tests\PluginTestCase;
use Tests\Support\UpgradeFiles;

UpgradeFiles::requireOnce(dirname(__DIR__, 3).'/upgrades/data/1.4.0/migrations/KeepLegacyPaymentWindowForExistingStores.php');

/**
 * 1.4.0 으로 올리는 기존 상점은 「INIpay PRO 결제창 사용」을 끈 채로 시작해 지금 결제창을 그대로 쓰는지 검증한다.
 */
class KeepLegacyPaymentWindowForExistingStoresTest extends PluginTestCase
{
    private string $settingsPath;

    private bool $hadOriginalSettings = false;

    private ?string $originalSettings = null;

    /**
     * 플러그인 설정 파일 경로를 잡고 기존 원본 내용을 백업한 뒤 설정 디렉터리를 마련한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->settingsPath = ExtensionStoragePath::plugin('sirsoft-pay_kginicis', 'settings').'/setting.json';
        $this->hadOriginalSettings = File::exists($this->settingsPath);
        $this->originalSettings = $this->hadOriginalSettings ? File::get($this->settingsPath) : null;

        File::ensureDirectoryExists(dirname($this->settingsPath));
    }

    /**
     * 백업해 둔 원본 플러그인 설정을 되돌리고, 원본이 없었으면 테스트가 만든 파일을 지운다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        if ($this->hadOriginalSettings && $this->originalSettings !== null) {
            File::put($this->settingsPath, $this->originalSettings);
        } else {
            File::delete($this->settingsPath);
        }

        parent::tearDown();
    }

    /**
     * 켜기 설정이 없는 기존 설정 파일에 꺼짐을 기록하고 다른 설정은 그대로 둔다.
     *
     * @scenario case=existing_store
     *
     * @effects existing_store_keeps_the_legacy_payment_window
     *
     * @return void 반환값 없음
     */
    public function test_existing_store_starts_with_the_pro_window_switched_off(): void
    {
        File::put($this->settingsPath, json_encode([
            'is_test_mode' => false,
            'live_mobile_hash_key' => 'live-mobile-hash-key',
            'use_credit_point' => true,
        ], JSON_THROW_ON_ERROR));

        $this->runMigration();

        $settings = json_decode(File::get($this->settingsPath), true, flags: JSON_THROW_ON_ERROR);

        $this->assertFalse($settings['use_inipay_pro']);
        $this->assertFalse($settings['is_test_mode']);
        $this->assertSame('live-mobile-hash-key', $settings['live_mobile_hash_key']);
        $this->assertTrue($settings['use_credit_point']);
    }

    /**
     * 운영자가 이미 정한 값은 덮어쓰지 않는다 — 다시 실행해도 같은 결과다.
     *
     * @scenario case=already_chosen
     *
     * @effects operator_choice_preserved
     *
     * @return void 반환값 없음
     */
    public function test_keeps_a_value_the_operator_already_chose(): void
    {
        File::put($this->settingsPath, json_encode(['use_inipay_pro' => true], JSON_THROW_ON_ERROR));

        $this->runMigration();
        $this->runMigration();

        $settings = json_decode(File::get($this->settingsPath), true, flags: JSON_THROW_ON_ERROR);

        $this->assertTrue($settings['use_inipay_pro']);
    }

    /**
     * 설정 파일이 없는 기존 설치도 기본값(켜짐) 대신 꺼짐으로 시작한다.
     *
     * 읽기는 기본값 위에 저장 파일을 덮으므로 켜기 설정 하나만 담은 파일로 충분하다.
     *
     * @scenario case=settings_missing
     *
     * @effects existing_store_keeps_the_legacy_payment_window
     *
     * @return void 반환값 없음
     */
    public function test_existing_store_without_a_settings_file_also_starts_switched_off(): void
    {
        File::delete($this->settingsPath);

        $this->runMigration();

        $settings = json_decode(File::get($this->settingsPath), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(['use_inipay_pro' => false], $settings);
    }

    /**
     * 1.3.3 → 1.4.0 업그레이드 컨텍스트로 마이그레이션을 실행합니다.
     *
     * @return void 반환값 없음
     */
    private function runMigration(): void
    {
        (new KeepLegacyPaymentWindowForExistingStores)->run(new UpgradeContext(
            fromVersion: '1.3.3',
            toVersion: '1.4.0',
            currentStep: '1.4.0',
        ));
    }
}
