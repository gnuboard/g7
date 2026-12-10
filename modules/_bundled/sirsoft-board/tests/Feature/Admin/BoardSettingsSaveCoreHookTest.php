<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Admin;

use App\Extension\HookManager;
use Modules\Sirsoft\Board\Services\BoardSettingsService;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 게시판 환경설정 저장의 코어 저장 전 훅 테스트 (코어 7.2.2)
 *
 * `PUT …/admin/settings` 가 검증 직후·권한 판정 전에 `core.module_settings.before_save` 를 내고, `filter_save_data` 가 돌려준
 * 값으로 저장한다. 종전에는 이 운영 경로에서 두 훅이 나지 않았다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-board/tests/scenarios/board-settings-save-core-hooks.yaml
 */
class BoardSettingsSaveCoreHookTest extends ModuleTestCase
{
    /**
     * 기본 목록 개수 저장 — before_save 가 쓰기 전 값으로 한 번 나고, 필터가 바꾼 값이 저장된다.
     *
     * @scenario path=store
     *
     * @effects board_settings_save_fires_before_save_and_uses_filtered_value
     *
     * @return void 반환값 없음
     */
    public function test_store_fires_before_save_and_uses_filtered_value(): void
    {
        $before = [];
        $onBefore = function (string $identifier, array $settings) use (&$before) {
            $before[] = [$identifier, $settings['basic_defaults']['per_page'] ?? null];
        };
        $filter = function (array $settings, string $identifier) {
            if ($identifier === 'sirsoft-board' && isset($settings['basic_defaults']['per_page'])) {
                $settings['basic_defaults']['per_page'] = 25;
            }

            return $settings;
        };
        HookManager::addAction('core.module_settings.before_save', $onBefore);
        HookManager::addFilter('core.module_settings.filter_save_data', $filter);

        try {
            $this->actingAs($this->createAdminUser(['sirsoft-board.settings.read', 'sirsoft-board.settings.update']))
                ->putJson('/api/modules/sirsoft-board/admin/settings', ['basic_defaults' => ['per_page' => 20]])
                ->assertOk();
        } finally {
            HookManager::removeAction('core.module_settings.before_save', $onBefore);
            HookManager::removeFilter('core.module_settings.filter_save_data', $filter);
        }

        $this->assertSame([['sirsoft-board', 20]], $before);
        $this->assertSame(25, (int) app(BoardSettingsService::class)->getSetting('basic_defaults.per_page'));
    }
}
