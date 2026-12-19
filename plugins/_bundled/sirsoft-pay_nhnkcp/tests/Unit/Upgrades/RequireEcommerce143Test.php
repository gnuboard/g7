<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Unit\Upgrades;

use App\Extension\UpgradeContext;
use App\Support\ExtensionStoragePath;
use App\Upgrades\Data\Ext\Plugins\SirsoftPayNhnkcp\V1_3_0\Migrations\RequireEcommerce143;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Group;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;
use Plugins\Sirsoft\PayNhnkcp\Upgrades\Upgrade_1_3_0;
use RuntimeException;
use Tests\Support\UpgradeFiles;

/**
 * 이커머스 1.4.3 미만에서 이 버전으로의 갱신을 멈추는 가드.
 *
 * 이 버전의 환불 경로는 이커머스 1.4.3 의 결제 조회 계약 메서드·환불 결과 불명 표식을 쓰는데, 플러그인 갱신
 * 경로는 manifest 의 의존 버전을 다시 검사하지 않는다. 이커머스 갱신이 거절·실패한 채 이
 * 플러그인만 올라가면 결제 화면이 500 으로 끝난다. 업그레이드 스텝 맨 앞의 가드가 예외를
 * 던지면 갱신 경로가 파일·버전 칸을 되돌린다.
 *
 * 이 테스트가 고정하는 것 — 부족한 버전에서 예외 · 충분한 버전·미설치에서 통과 · 가드가
 * 같은 스텝의 다른 마이그레이션보다 먼저 돈다(연동 방식 고정이 설정 파일을 쓰기 전에 멈춘다).
 * 가드 파일을 지우거나 비교를 뒤집으면 red 가 된다.
 */
#[Group('payment')]
#[Group('upgrade')]
class RequireEcommerce143Test extends PluginTestCase
{
    /**
     * 이 플러그인 식별자.
     */
    private const SELF = 'sirsoft-pay_nhnkcp';

    /**
     * 가드가 있는 스텝 버전.
     */
    private const STEP = '1.3.0';

    /**
     * 가드 마이그레이션과 스텝 클래스를 불러옵니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        // DataMigration 은 AbstractUpgradeStep 이 동적으로 require 하므로 일반 autoload 대상이 아니다.
        UpgradeFiles::requireOnce(base_path('plugins/_bundled/'.self::SELF.'/upgrades/data/'.self::STEP.'/migrations/00_RequireEcommerce143.php'));
        // 스텝 클래스도 테스트 자동 로더(src/ 기준) 밖의 upgrades/ 에 있다 — 설치본이 없으면 찾지 못하므로 직접 불러온다.
        UpgradeFiles::requireOnce(base_path('plugins/_bundled/'.self::SELF.'/upgrades/Upgrade_1_3_0.php'));
        File::delete($this->settingsPath());
    }

    /**
     * 테스트가 만든 설정 파일을 지웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        File::delete($this->settingsPath());

        parent::tearDown();
    }

    /**
     * 이커머스가 1.4.3 미만이면 예외를 던진다.
     *
     * @scenario ecommerce=below_min
     *
     * @effects update_is_stopped_when_ecommerce_is_below_1_4_3
     *
     * @return void 반환값 없음
     */
    public function test_이커머스가_1_4_3_미만이면_멈춘다(): void
    {
        $this->setEcommerceVersion('1.4.2');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('1.4.3');

        (new RequireEcommerce143)->run($this->context());
    }

    /**
     * 이커머스가 1.4.3 이상이면 통과한다.
     *
     * @scenario ecommerce=at_or_above_min
     *
     * @effects update_proceeds_when_ecommerce_is_1_4_3_or_later
     *
     * @return void 반환값 없음
     */
    public function test_이커머스가_1_4_3_이상이면_통과한다(): void
    {
        foreach (['1.4.3', '1.5.0', '2.0.0'] as $version) {
            $this->setEcommerceVersion($version);

            (new RequireEcommerce143)->run($this->context());
        }

        $this->assertSame('2.0.0', DB::table('modules')->where('identifier', 'sirsoft-ecommerce')->value('version'));
    }

    /**
     * 이커머스가 설치돼 있지 않으면 막지 않는다.
     *
     * @scenario ecommerce=not_installed
     *
     * @effects update_is_not_blocked_without_ecommerce
     *
     * @return void 반환값 없음
     */
    public function test_이커머스가_없으면_막지_않는다(): void
    {
        DB::table('modules')->where('identifier', 'sirsoft-ecommerce')->delete();

        (new RequireEcommerce143)->run($this->context());

        $this->assertSame(0, DB::table('modules')->where('identifier', 'sirsoft-ecommerce')->count());
    }

    /**
     * 스텝 전체를 돌리면 가드가 연동 방식 고정보다 먼저 멈춘다 — 설정 파일이 생기지 않는다.
     *
     * @scenario ecommerce=below_min_full_step
     *
     * @effects guard_runs_before_other_migrations_of_the_step
     *
     * @return void 반환값 없음
     */
    public function test_스텝_전체에서_가드가_먼저_돈다(): void
    {
        $this->setEcommerceVersion('1.4.2');

        try {
            (new Upgrade_1_3_0)->run($this->context());
            $this->fail('이커머스 1.4.2 에서 스텝이 예외 없이 끝났다 — 가드가 없다');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('1.4.3', $e->getMessage());
        }

        $this->assertFalse(File::exists($this->settingsPath()), '가드보다 연동 방식 고정이 먼저 돌았다 — 파일명 정렬 순서를 확인하라');
    }

    /**
     * 이커머스 모듈 행의 버전을 맞춥니다(없으면 만듭니다).
     *
     * @param  string  $version  설치 버전
     * @return void 반환값 없음
     */
    private function setEcommerceVersion(string $version): void
    {
        DB::table('modules')->updateOrInsert(
            ['identifier' => 'sirsoft-ecommerce'],
            [
                'vendor' => 'sirsoft',
                'name' => json_encode(['ko' => '이커머스', 'en' => 'Ecommerce']),
                'version' => $version,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    /**
     * 연동 방식 고정 마이그레이션이 쓰는 설정 파일 경로를 돌려줍니다.
     *
     * @return string 설정 파일 절대 경로
     */
    private function settingsPath(): string
    {
        return ExtensionStoragePath::plugin(self::SELF, 'settings').'/setting.json';
    }

    /**
     * 공개판에서 이 버전으로 올리는 업그레이드 컨텍스트를 만듭니다.
     *
     * @return UpgradeContext 업그레이드 컨텍스트
     */
    private function context(): UpgradeContext
    {
        return new UpgradeContext(
            fromVersion: '1.2.1',
            toVersion: self::STEP,
            currentStep: self::STEP,
        );
    }
}
