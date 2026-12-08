<?php

namespace Tests\Feature\Identity;

use App\Exceptions\IdentityVerificationRequiredException;
use App\Extension\HookManager;
use App\Models\IdentityPolicy;
use App\Models\Menu;
use App\Models\User;
use App\Services\MenuService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 메뉴 순서 저장 본인확인 정책 회귀 (7.2.2)
 *
 * 관리자 메뉴 관리 화면의 드래그 순서 저장(`PUT admin/menus/order` → `updateMenuOrderWithHierarchy`)이 `core.menu.before_update_order`
 * 를 내지 않아, 그 훅을 target 으로 정책을 걸어도 순서 저장이 그대로 통과했다. 이제 스코프 검사 뒤·저장 전에 계층 배열로 발화한다.
 */
class MenuOrderIdentityPolicyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 역할·권한을 심습니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * 메뉴 순서 훅을 target 으로 하는 정책을 만듭니다.
     *
     * @param  bool  $enabled  켜짐 여부
     * @return IdentityPolicy 정책
     */
    private function makePolicy(bool $enabled): IdentityPolicy
    {
        return IdentityPolicy::create([
            'key' => 'test.menu_reorder',
            'scope' => 'hook',
            'target' => 'core.menu.before_update_order',
            'purpose' => 'sensitive_action',
            'grace_minutes' => 0,
            'enabled' => $enabled,
            'priority' => 100,
            'applies_to' => 'both',
            'fail_mode' => 'block',
            'source_type' => 'admin',
        ]);
    }

    /**
     * 계층 순서 저장이 계층 배열 모양으로 before 훅을 내고, 정책이 켜지면 저장 전에 본인확인을 요구하며 순서를 바꾸지 않는다.
     *
     * @scenario case=menu_order_policy_enforced
     *
     * @effects menu_order_save_fires_before_hook_and_enforces_policy
     *
     * @return void 반환값 없음
     */
    public function test_hierarchy_order_save_enforces_policy(): void
    {
        $admin = User::factory()->create(['is_super' => true]);
        $this->actingAs($admin);
        $a = Menu::factory()->create(['order' => 1, 'parent_id' => null]);
        $b = Menu::factory()->create(['order' => 2, 'parent_id' => null]);
        $orderData = ['parent_menus' => [['id' => $b->id, 'order' => 1], ['id' => $a->id, 'order' => 2]], 'child_menus' => [], 'moved_items' => []];

        // 정책이 없으면 훅만 나고 저장된다
        $captured = null;
        $capture = function ($data) use (&$captured) {
            $captured = $data;
        };
        HookManager::addAction('core.menu.before_update_order', $capture);
        app(MenuService::class)->updateMenuOrderWithHierarchy($orderData);
        // 코어 강제 리스너는 남겨 두고 이 캡처만 뺀다
        HookManager::removeAction('core.menu.before_update_order', $capture);
        $this->assertSame($orderData, $captured, '훅 인자는 계층 배열');
        $this->assertSame(1, (int) $b->fresh()->order);

        // 정책을 켜면 저장 전에 막힌다
        $this->makePolicy(true);
        try {
            app(MenuService::class)->updateMenuOrderWithHierarchy(['parent_menus' => [['id' => $a->id, 'order' => 1], ['id' => $b->id, 'order' => 2]], 'child_menus' => [], 'moved_items' => []]);
            $this->fail('정책이 켜졌는데 순서 저장이 통과했다');
        } catch (IdentityVerificationRequiredException $e) {
            $this->assertSame('test.menu_reorder', $e->policyKey);
        }

        $this->assertSame(1, (int) $b->fresh()->order, '막히면 순서가 그대로');
    }
}
