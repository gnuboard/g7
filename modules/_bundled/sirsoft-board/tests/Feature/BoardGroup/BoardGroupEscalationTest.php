<?php

namespace Modules\Sirsoft\Board\Tests\Feature\BoardGroup;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 권한 상한(S17) — 게시판을 그룹에 넣으면 그 그룹 관리자들에게 그 게시판 권한 전부를 주는 것과 같으므로,
 * 그 키를 다 갖지 못한 액터는 `board_groups.update` 를 전체 범위로 가져도 게시판을 그룹에 넣지 못한다.
 */
class BoardGroupEscalationTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    private BoardGroup $group;

    private Board $board;

    private Role $partialRole;

    private User $partial;

    /**
     * 테스트 환경 설정
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->createDefaultRoles();

        $this->group = $this->makeGroup('gr941-esc');
        $this->board = $this->makeBoard('gr941-esc-board');

        // admin 역할은 게시판 기본 ACL 로 게시판 키를 받을 수 있으므로, 모듈 권한만 전체 범위로 가진 별도 역할로 만든다
        $this->partialRole = Role::create(['identifier' => 'gr941_esc_partial', 'name' => ['ko' => '부분 관리자', 'en' => 'Partial admin'], 'is_active' => true]);
        foreach (['sirsoft-board.board_groups.read', 'sirsoft-board.board_groups.update', 'sirsoft-board.boards.read', 'sirsoft-board.boards.update'] as $identifier) {
            $permission = Permission::firstOrCreate(['identifier' => $identifier], ['name' => ['ko' => $identifier, 'en' => $identifier], 'type' => 'admin']);
            $this->partialRole->permissions()->syncWithoutDetaching([$permission->id => ['scope_type' => null]]);
        }
        $this->partial = User::factory()->create();
        $this->partial->roles()->attach($this->partialRole->id);
    }

    /**
     * 게시판 21개 키 중 일부만 가진 액터가 게시판을 그룹에 넣으면 403 이고, 소속·역할 연결은 바뀌지 않는다.
     *
     * @scenario surface=group_membership
     *
     * @effects escalation_guard_blocks_partial_actor
     *
     * @return void 반환값 없음
     */
    public function test_partial_actor_cannot_put_board_into_group(): void
    {
        // 일부 키(글 읽기·관리자 글 읽기)만 준다 — 나머지 키가 없다
        foreach (['posts.read', 'admin.posts.read'] as $key) {
            $this->partialRole->permissions()->syncWithoutDetaching([Permission::where('identifier', "sirsoft-board.{$this->board->slug}.{$key}")->value('id')]);
        }
        $roleId = (int) Role::where('identifier', $this->group->adminRoleIdentifier())->value('id');
        $linksBefore = DB::table('role_permissions')->where('role_id', $roleId)->count();

        $this->actingAs($this->partial)->putJson("/api/modules/sirsoft-board/admin/boards/{$this->board->id}", [
            'board_group_id' => $this->group->id,
        ])->assertStatus(403);

        $this->assertNull($this->board->fresh()->board_group_id);
        $this->assertSame($linksBefore, DB::table('role_permissions')->where('role_id', $roleId)->count());
        $this->assertSame(0, DB::table('role_permissions')->where('role_id', $roleId)->whereIn('permission_id', $this->boardPermissionIds())->count());
    }

    /**
     * 대조군 — 같은 액터가 게시판 키를 전부(범위 없음) 가지면 넣을 수 있다. 위 403 이 상한 때문임을 보인다.
     *
     * @scenario surface=group_membership
     *
     * @effects escalation_guard_blocks_partial_actor
     *
     * @return void 반환값 없음
     */
    public function test_actor_holding_all_board_keys_can_put_board_into_group(): void
    {
        foreach ($this->boardPermissionIds() as $id) {
            $this->partialRole->permissions()->syncWithoutDetaching([$id => ['scope_type' => null]]);
        }

        $this->actingAs($this->partial)->putJson("/api/modules/sirsoft-board/admin/boards/{$this->board->id}", [
            'board_group_id' => $this->group->id,
        ])->assertOk();

        $this->assertSame($this->group->id, $this->board->fresh()->board_group_id);
        $roleId = (int) Role::where('identifier', $this->group->adminRoleIdentifier())->value('id');
        $this->assertSame(count($this->boardPermissionIds()), DB::table('role_permissions')->where('role_id', $roleId)->whereIn('permission_id', $this->boardPermissionIds())->count());
    }

    /**
     * 시험 게시판 권한(정의 키 전부)의 ID.
     *
     * @return array<int, int> 권한 ID
     */
    private function boardPermissionIds(): array
    {
        return Permission::where('identifier', 'like', "sirsoft-board.{$this->board->slug}.%")->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
