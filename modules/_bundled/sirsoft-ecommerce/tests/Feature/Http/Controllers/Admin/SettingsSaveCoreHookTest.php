<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Admin;

use App\Extension\HookManager;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 이커머스 설정 저장의 코어 저장 전 훅 테스트 (코어 7.2.2)
 *
 * 관리자 설정 저장(`PUT …/admin/settings`·`PUT …/admin/settings/banks`)이 쓰기 **전에** `core.module_settings.before_save` 를 내고,
 * `core.module_settings.filter_save_data` 가 돌려준 값으로 저장한다. 종전에는 이 운영 경로에서 두 훅이 나지 않았다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/settings-save-core-hooks.yaml
 */
class SettingsSaveCoreHookTest extends ModuleTestCase
{
    /**
     * 은행 목록 저장 — before_save 가 쓰기 전 값으로 한 번 나고, 필터가 더한 은행이 저장된다.
     *
     * @scenario path=banks
     *
     * @effects ecommerce_settings_save_fires_before_save_and_uses_filtered_value
     *
     * @return void 반환값 없음
     */
    public function test_banks_save_fires_before_save_and_uses_filtered_value(): void
    {
        $before = [];
        $onBefore = function (string $identifier, array $settings) use (&$before) {
            $before[] = [$identifier, array_column($settings['order_settings']['banks'] ?? [], 'code')];
        };
        $filter = function (array $settings, string $identifier) {
            if ($identifier === 'sirsoft-ecommerce' && isset($settings['order_settings']['banks'])) {
                $settings['order_settings']['banks'][] = ['code' => 'ZZ9', 'name' => ['ko' => '필터 은행', 'en' => 'Filter Bank']];
            }

            return $settings;
        };
        HookManager::addAction('core.module_settings.before_save', $onBefore);
        HookManager::addFilter('core.module_settings.filter_save_data', $filter);

        try {
            $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.settings.read', 'sirsoft-ecommerce.settings.update']))
                ->putJson('/api/modules/sirsoft-ecommerce/admin/settings/banks', [
                    'banks' => [['code' => 'AA1', 'name' => ['ko' => '가 은행', 'en' => 'A Bank']]],
                ])
                ->assertOk();
        } finally {
            HookManager::removeAction('core.module_settings.before_save', $onBefore);
            HookManager::removeFilter('core.module_settings.filter_save_data', $filter);
        }

        $this->assertSame([['sirsoft-ecommerce', ['AA1']]], $before);
        $codes = array_column((array) app(EcommerceSettingsService::class)->getSetting('order_settings.banks', []), 'code');
        $this->assertSame(['AA1', 'ZZ9'], $codes, '필터가 돌려준 값으로 저장');
    }
}
