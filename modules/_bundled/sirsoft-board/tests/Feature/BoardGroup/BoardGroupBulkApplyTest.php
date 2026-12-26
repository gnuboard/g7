<?php

namespace Modules\Sirsoft\Board\Tests\Feature\BoardGroup;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 게시판 설정 일괄 적용의 「그룹 선택」 대상.
 *
 * 「그룹」 대상은 고른 그룹의 게시판에만 적용한다. 일괄 적용은 게시판 권한 행을 다시 쓰지 않으므로
 * 그룹 관리자 역할 주입(④)이 그대로 남는다. 그룹 대상에는 그룹 id 가 하나 이상 있어야 한다.
 */
class BoardGroupBulkApplyTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    private const URL = '/api/modules/sirsoft-board/admin/settings/bulk-apply';

    /**
     * 테스트 환경 설정
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->createDefaultRoles();
    }

    /**
     * 그룹 대상은 그 그룹 게시판에만 적용되고 그룹 역할은 남는다.
     *
     * @scenario surface=bulk_apply
     *
     * @effects bulk_apply_group_target
     *
     * @return void 반환값 없음
     */
    public function test_group_target_applies_only_to_group_boards(): void
    {
        $group = $this->makeGroup('gr941-bulk');
        $inGroup = $this->putBoardInGroup($this->makeBoard('gr941-bulk-in', ['per_page' => 20]), $group);
        $outside = $this->makeBoard('gr941-bulk-out', ['per_page' => 20]);
        $admin = $this->createAdminUser([
            'sirsoft-board.boards.read', 'sirsoft-board.boards.update', 'sirsoft-board.settings.read', 'sirsoft-board.settings.update', 'core.settings.read', 'core.settings.update',
        ]);
        $admin->forceFill(['is_super' => true])->save();

        $this->actingAs($admin)->postJson(self::URL, [
            'fields' => ['per_page'],
            'target' => 'groups',
            'group_ids' => [$group->id],
            'override_values' => ['per_page' => 33],
        ])->assertSuccessful();

        $this->assertSame(33, (int) $inGroup->fresh()->per_page);
        $this->assertSame(20, (int) $outside->fresh()->per_page);

        $role = Role::where('identifier', $group->adminRoleIdentifier())->first();
        $this->assertTrue($role->permissions()->where('identifier', 'like', 'sirsoft-board.gr941-bulk-in.%')->exists(), '일괄 적용 뒤 그룹 역할 주입이 사라졌다(④)');
    }

    /**
     * 권한 항목을 일괄 적용해도 그룹 관리자 역할 연결은 남는다(④). 기본 권한 설정에는 그룹 역할이 없으므로
     * 보호하지 않으면 「설정값으로 덮어쓰기」가 그 연결을 지운다.
     *
     * @scenario surface=bulk_apply
     *
     * @effects bulk_apply_keeps_group_role
     *
     * @return void 반환값 없음
     */
    public function test_bulk_applying_permissions_keeps_group_admin_role(): void
    {
        $group = $this->makeGroup('gr941-bulkperm');
        $board = $this->putBoardInGroup($this->makeBoard('gr941-bulkperm-in'), $group);
        $role = Role::where('identifier', $group->adminRoleIdentifier())->firstOrFail();
        $keys = ['posts.read', 'admin.manage'];
        $linked = fn () => $role->permissions()->whereIn('identifier', array_map(fn ($k) => "sirsoft-board.{$board->slug}.{$k}", $keys))->count();
        $this->assertSame(2, $linked(), '대조군 — 편입 때 두 키에 그룹 역할이 붙는다');

        $admin = $this->createAdminUser([
            'sirsoft-board.boards.read', 'sirsoft-board.boards.update', 'sirsoft-board.settings.read', 'sirsoft-board.settings.update', 'core.settings.read', 'core.settings.update',
        ]);
        $admin->forceFill(['is_super' => true])->save();

        $this->actingAs($admin)->postJson(self::URL, [
            'fields' => $keys,
            'target' => 'groups',
            'group_ids' => [$group->id],
        ])->assertSuccessful();

        $this->assertSame(2, $linked(), '권한 일괄 적용 뒤 그룹 관리자 역할 연결이 사라졌다(④)');
    }

    /**
     * 그룹 대상에 그룹 id 가 없으면 422.
     *
     * @scenario surface=bulk_apply
     *
     * @effects bulk_apply_group_target
     *
     * @return void 반환값 없음
     */
    public function test_group_target_requires_group_ids(): void
    {
        $admin = $this->createAdminUser(['sirsoft-board.settings.update', 'sirsoft-board.boards.update']);

        $this->actingAs($admin)->postJson(self::URL, [
            'fields' => ['per_page'],
            'target' => 'groups',
            'group_ids' => [],
        ])->assertStatus(422)->assertJsonValidationErrors(['group_ids']);
    }

    /**
     * ③ 「본인만」 범위 액터가 범위 밖 게시판을 직접 고르면(target=boards) 403 이고 어느 게시판도 바뀌지 않는다.
     *
     * @scenario surface=bulk_apply
     *
     * @effects bulk_apply_scope_filter
     *
     * @return void 반환값 없음
     */
    public function test_self_scope_actor_direct_target_out_of_scope_is_forbidden(): void
    {
        [$actor, $own, $others] = $this->selfScopeFixture();

        $this->actingAs($actor)->postJson(self::URL, [
            'fields' => ['per_page'],
            'target' => 'boards',
            'board_ids' => [$others->id],
            'override_values' => ['per_page' => 33],
        ])->assertStatus(403);

        $this->actingAs($actor)->postJson(self::URL, [
            'fields' => ['per_page'],
            'target' => 'boards',
            'board_ids' => [$own->id, $others->id],
            'override_values' => ['per_page' => 33],
        ])->assertStatus(403);

        $this->assertSame(20, (int) $others->fresh()->per_page);
        $this->assertSame(20, (int) $own->fresh()->per_page, '섞어 고른 요청은 범위 안 게시판도 바꾸지 않는다');
    }

    /**
     * ③ 같은 액터가 「전체」를 고르면 200 이고, 범위 밖 게시판은 사유 `scope` 로 건너뛰어 그대로다. 범위 안 게시판은 바뀐다.
     *
     * @scenario surface=bulk_apply
     *
     * @effects bulk_apply_scope_filter
     *
     * @return void 반환값 없음
     */
    public function test_self_scope_actor_all_target_skips_out_of_scope_boards(): void
    {
        [$actor, $own, $others] = $this->selfScopeFixture();

        $response = $this->actingAs($actor)->postJson(self::URL, [
            'fields' => ['per_page'],
            'target' => 'all',
            'override_values' => ['per_page' => 33],
        ])->assertOk();

        $skipped = collect($response->json('data.skipped'));
        $this->assertSame('scope', $skipped->firstWhere('slug', $others->slug)['reason'] ?? null);
        $this->assertNull($skipped->firstWhere('slug', $own->slug));
        $this->assertSame(20, (int) $others->fresh()->per_page);
        $this->assertSame(33, (int) $own->fresh()->per_page);
    }

    /**
     * 「본인만」 범위로 boards.update 를 가진 액터, 그가 만든 게시판, 남이 만든 게시판을 준비합니다.
     *
     * @return array{0: User, 1: Board, 2: Board} [액터, 본인 게시판, 남의 게시판]
     */
    private function selfScopeFixture(): array
    {
        $actor = User::factory()->create();
        $role = Role::create(['identifier' => 'gr941_bulk_self', 'name' => ['ko' => '본인 범위', 'en' => 'Self scope'], 'is_active' => true]);
        $grants = [
            'sirsoft-board.settings.read' => null,
            'sirsoft-board.settings.update' => null,
            'sirsoft-board.boards.read' => 'self',
            'sirsoft-board.boards.update' => 'self',
        ];
        foreach ($grants as $identifier => $scope) {
            $permission = Permission::firstOrCreate(['identifier' => $identifier], ['name' => ['ko' => $identifier, 'en' => $identifier], 'type' => 'admin']);
            if (str_starts_with($identifier, 'sirsoft-board.boards.')) {
                $permission->forceFill(['resource_route_key' => 'board', 'owner_key' => 'created_by'])->save();
            }
            $role->permissions()->attach($permission->id, ['scope_type' => $scope]);
        }
        $actor->roles()->attach($role->id);

        $own = $this->makeBoard('gr941-bulk-own', ['per_page' => 20, 'created_by' => $actor->id]);
        $others = $this->makeBoard('gr941-bulk-others', ['per_page' => 20, 'created_by' => User::factory()->create()->id]);

        return [$actor, $own, $others];
    }
}
