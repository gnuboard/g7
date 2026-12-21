<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Upgrade;

use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\Schema;
use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Modules\Sirsoft\Ecommerce\Upgrades\Upgrade_1_4_3;

/**
 * 1.4.3 업그레이드 — 개인결제 스키마(새 테이블 4·마일리지 컬럼 2·집계 컬럼 4)와 걷어낸 골격 화면 라우트·메뉴
 *
 * 시나리오 매니페스트: `tests/scenarios/admin-personal-payment.yaml`
 */
class Upgrade143PersonalPaymentTest extends ModuleTestCase
{
    /** 걷어낸 골격 화면 경로 (7절 ②~⑩) */
    private const REMOVED_PATHS = ['deposits', 'payment-failure-history', 'manage-excel-download'];

    /**
     * 업그레이드를 실행합니다.
     *
     * @return void 반환값 없음
     */
    private function runUpgrade(): void
    {
        (new Upgrade_1_4_3)->run(new UpgradeContext('1.4.2', '1.4.3', '1.4.3', 'extension-upgrade'));
    }

    /**
     * 1.4.3 스텝을 (두 번) 실행한 뒤 새 테이블 4개와 마일리지 2·집계 4 컬럼이 있다 (A)
     *
     * @scenario upgrade=schema
     *
     * @effects upgrade_personal_payment_schema_present
     *
     * @return void 반환값 없음
     */
    public function test_schema_after_upgrade(): void
    {
        $this->runUpgrade();
        $this->runUpgrade();

        foreach (['ecommerce_personal_payments', 'ecommerce_personal_payment_transactions', 'ecommerce_personal_payment_refunds', 'ecommerce_personal_payment_cash_receipts'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
        foreach (['personal_payment_id', 'personal_payment_refund_id'] as $column) {
            $this->assertTrue(Schema::hasColumn('ecommerce_mileage_transactions', $column), 'mileage.'.$column);
        }
        foreach (['personal_payment_count', 'personal_payment_amount', 'personal_payment_refund_amount', 'personal_payment_mileage_used'] as $column) {
            $this->assertTrue(Schema::hasColumn('ecommerce_stats', $column), 'stats.'.$column);
        }
    }

    /**
     * 걷어낸 화면(입금 관리·결제 실패 이력·엑셀 다운로드 관리)의 라우트가 admin.json·메뉴에 없고, 개인결제 화면은 있다 (7절)
     *
     * @scenario upgrade=removed_routes
     *
     * @effects upgrade_removed_skeleton_routes_absent
     *
     * @return void 반환값 없음
     */
    public function test_removed_routes_absent_from_routes_and_menu(): void
    {
        $this->runUpgrade();

        $json = json_decode((string) file_get_contents(base_path('modules/_bundled/sirsoft-ecommerce/resources/routes/admin.json')), true);
        $paths = array_column($json['routes'] ?? $json, 'path');
        $this->assertNotEmpty($paths);

        $menuUrls = [];
        $walk = function (array $menus) use (&$walk, &$menuUrls): void {
            foreach ($menus as $menu) {
                if (! empty($menu['url'])) {
                    $menuUrls[] = $menu['url'];
                }
                $walk($menu['children'] ?? []);
            }
        };
        $walk((new Module)->getAdminMenus());
        $this->assertNotEmpty($menuUrls);

        foreach (self::REMOVED_PATHS as $removed) {
            foreach ($paths as $path) {
                $this->assertStringNotContainsString('/admin/ecommerce/'.$removed, (string) $path, 'admin.json 에 남음: '.$path);
            }
            foreach ($menuUrls as $url) {
                $this->assertStringNotContainsString('/admin/ecommerce/'.$removed, (string) $url, '메뉴에 남음: '.$url);
            }
        }

        $this->assertContains('*/admin/ecommerce/personal-payment', $paths);
        $this->assertContains('/admin/ecommerce/personal-payment', $menuUrls);
    }
}
