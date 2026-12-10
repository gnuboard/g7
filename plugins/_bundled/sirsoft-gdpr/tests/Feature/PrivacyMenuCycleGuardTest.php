<?php

namespace Plugins\Sirsoft\Gdpr\Tests\Feature;

use App\Enums\ExtensionOwnerType;
use App\Models\Menu;
use App\Models\Plugin as PluginRecord;
use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Plugins\Sirsoft\Gdpr\Plugin;
use Tests\Concerns\MenuRoleFixtures;
use Tests\TestCase;

// audit:allow test-extension-base-class reason: 메뉴·역할·플러그인 행(코어 테이블)만 쓰는 생명주기 테스트라 트랜잭션 격리로 충분하다 — PluginTestCase 의 RefreshDatabase(migrate:fresh)는 로컬 MySQL OOM 규율(mem:migrate-fresh-ddl-crashes-local-mysql)에 걸린다

/**
 * GDPR 메뉴 트리 순환 회귀 테스트
 *
 * 활성화는 자기 메뉴에서 시작해 자식 메뉴를 단계마다 다시 읽으며 privacy 역할을 붙인다. 운영자가 옮긴 메뉴의 부모는
 * 동기화가 보존하므로(user_overrides 의 parent_id), 저장된 parent_id 순환 안의 메뉴가 출발점이 될 수 있다 — 방문 기록이
 * 없으면 같은 메뉴를 끝없이 다시 읽어 메모리를 고갈시킨다. 코어 메뉴 정리(`partitionMenuSubtree`)는 같은 가드를 갖고 있었다.
 *
 * 시나리오 SSoT: tests/scenarios/shared-hosting-memory-guard-parity.yaml
 */
class PrivacyMenuCycleGuardTest extends TestCase
{
    use DatabaseTransactions;
    use MenuRoleFixtures;

    /**
     * privacy 역할과 플러그인 행을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->adminRole();
        Role::firstOrCreate(
            ['identifier' => 'sirsoft-gdpr.privacy'],
            ['name' => ['ko' => '개인정보 담당', 'en' => 'Privacy'], 'is_active' => true]
        );
        PluginRecord::query()->updateOrCreate(
            ['identifier' => 'sirsoft-gdpr'],
            ['vendor' => 'sirsoft', 'name' => ['ko' => 'GDPR', 'en' => 'GDPR'], 'version' => '1.2.2', 'status' => 'active']
        );
    }

    /**
     * 운영자가 두 메뉴를 서로의 아래로 옮겨 순환이 저장돼도 다시 켜기가 끝나고, 두 메뉴 모두 privacy 역할을 한 번씩 받는다.
     *
     * @scenario case=gdpr_menu_role_grant_parent_cycle_terminates
     *
     * @effects stored_parent_cycles_terminate
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function reactivation_terminates_when_operator_moves_left_a_stored_menu_cycle(): void
    {
        $plugin = new Plugin;
        $plugin->activate();

        $menus = Menu::where('extension_type', ExtensionOwnerType::Plugin)
            ->where('extension_identifier', 'sirsoft-gdpr')
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $menus, '이 시험은 플러그인 메뉴 두 개로 순환을 만든다.');
        [$a, $b] = [$menus[0], $menus[1]];

        // 운영자 이동으로 남는 부모 보존 표시(user_overrides 의 parent_id) + 저장 검증을 거치지 않은 순환 A ↔ B
        DB::table('menus')->where('id', $a->id)->update(['parent_id' => $b->id, 'user_overrides' => json_encode(['parent_id'])]);
        DB::table('menus')->where('id', $b->id)->update(['parent_id' => $a->id, 'user_overrides' => json_encode(['parent_id'])]);
        DB::table('role_menus')->whereIn('menu_id', [$a->id, $b->id])->delete();

        $plugin->activate();

        $this->assertSame($b->id, (int) Menu::find($a->id)->parent_id, '운영자가 옮긴 부모가 보존되지 않았다 — 순환을 재현하지 못한 시험이다.');
        $this->assertSame($a->id, (int) Menu::find($b->id)->parent_id, '운영자가 옮긴 부모가 보존되지 않았다 — 순환을 재현하지 못한 시험이다.');

        foreach ([$a, $b] as $menu) {
            $this->assertSame(
                ['sirsoft-gdpr.privacy'],
                Menu::find($menu->id)->roles()->where('identifier', 'sirsoft-gdpr.privacy')->pluck('identifier')->all(),
                '순환 안의 메뉴에 privacy 역할이 붙지 않았다.'
            );
        }
    }
}
