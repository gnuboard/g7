<?php

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Unit\Upgrades;

use App\Extension\UpgradeContext;
use App\Support\ExtensionStoragePath;
use App\Upgrades\Data\Ext\Plugins\SirsoftPayNhnkcp\V1_3_0\Migrations\KeepLegacyApiModeForExistingInstall;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

// audit:allow test-extension-base-class reason: 설정 파일(전역 페이크 settings 디스크)만 쓰는 업그레이드 스텝 테스트라 DB 가 필요 없다 — PluginTestCase 의 RefreshDatabase(migrate:fresh)는 로컬 MySQL OOM 규율(mem:migrate-fresh-ddl-crashes-local-mysql)에 걸린다

/**
 * 1.3.0 업그레이드 스텝 — 기존 설치의 KCP 연동 방식을 기존 방식으로 고정
 *
 * 1.3.0 의 `api_mode` 기본값은 REST 라, 저장 파일에 키가 없는 기존 설치는 업데이트만으로 REST 로 읽혀
 * 인증서 없이 결제가 멈춘다. 스텝이 키가 없을 때만 `legacy` 를 기록한다.
 *
 * 시나리오 매니페스트: `tests/scenarios/upgrade-keep-legacy-api-mode.yaml`
 */
class KeepLegacyApiModeForExistingInstallTest extends TestCase
{
    /** @var string 설정 파일 절대 경로 */
    private string $path;

    /**
     * 스텝 파일을 불러오고 잔여 설정 파일을 지웁니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        // DataMigration 은 AbstractUpgradeStep 이 동적으로 require 하므로 일반 autoload 대상이 아니다.
        require_once base_path('plugins/_bundled/sirsoft-pay_nhnkcp/upgrades/data/1.3.0/migrations/01_KeepLegacyApiModeForExistingInstall.php');

        $this->path = ExtensionStoragePath::plugin('sirsoft-pay_nhnkcp', 'settings').'/setting.json';
        File::delete($this->path);
    }

    /**
     * 테스트가 만든 설정 파일을 지웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        File::delete($this->path);

        parent::tearDown();
    }

    /**
     * 연동 방식 키가 없는 저장 설정에는 기존 방식을 기록하고 다른 키는 그대로 둔다.
     *
     * @scenario stored=without_key
     *
     * @effects existing_install_without_api_mode_is_pinned_to_legacy, other_settings_are_preserved
     *
     * @return void 반환값 없음
     */
    public function test_키가_없으면_기존_방식을_기록하고_다른_키는_둔다(): void
    {
        $this->writeSettings(['is_test_mode' => false, 'live_site_cd' => 'ABC']);

        $this->runStep();

        $this->assertSame(['is_test_mode' => false, 'live_site_cd' => 'ABC', 'api_mode' => 'legacy'], $this->readSettings());
    }

    /**
     * 운영자가 이미 고른 연동 방식은 바꾸지 않고, 다시 실행해도 결과가 같다.
     *
     * @scenario stored=with_key
     *
     * @effects chosen_api_mode_is_preserved, legacy_pin_is_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_이미_고른_방식은_두고_재실행해도_같다(): void
    {
        $this->writeSettings(['api_mode' => 'rest', 'test_site_cd' => 'T0000']);
        $before = File::get($this->path);

        $this->runStep();
        $this->runStep();

        $this->assertSame($before, File::get($this->path));
    }

    /**
     * 설정을 한 번도 저장하지 않은 설치에는 연동 방식만 담은 파일을 만든다.
     *
     * @scenario stored=missing_file
     *
     * @effects existing_install_without_api_mode_is_pinned_to_legacy
     *
     * @return void 반환값 없음
     */
    public function test_설정_파일이_없으면_연동_방식만_담아_만든다(): void
    {
        $this->runStep();

        $this->assertSame(['api_mode' => 'legacy'], $this->readSettings());
    }

    /**
     * JSON 이 깨진 설정 파일은 덮어쓰지 않는다.
     *
     * @scenario stored=malformed
     *
     * @effects malformed_settings_are_left_untouched
     *
     * @return void 반환값 없음
     */
    public function test_깨진_설정_파일은_건드리지_않는다(): void
    {
        File::ensureDirectoryExists(dirname($this->path));
        File::put($this->path, '{ broken');

        $this->runStep();

        $this->assertSame('{ broken', File::get($this->path));
    }

    /**
     * 스텝을 실행합니다.
     *
     * @return void 반환값 없음
     */
    private function runStep(): void
    {
        (new KeepLegacyApiModeForExistingInstall)->run(new UpgradeContext(
            fromVersion: '1.1.2',
            toVersion: '1.3.0',
            currentStep: '1.3.0',
            logChannel: 'extension-upgrade',
        ));
    }

    /**
     * 설정 파일을 씁니다.
     *
     * @param  array<string, mixed>  $settings  저장할 설정
     * @return void 반환값 없음
     */
    private function writeSettings(array $settings): void
    {
        File::ensureDirectoryExists(dirname($this->path));
        File::put($this->path, json_encode($settings));
    }

    /**
     * 설정 파일을 읽습니다.
     *
     * @return array<string, mixed> 저장된 설정
     */
    private function readSettings(): array
    {
        return json_decode(File::get($this->path), true);
    }
}
