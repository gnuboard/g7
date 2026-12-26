<?php

namespace Modules\Sirsoft\Board\Tests\Feature\BoardGroup;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Enums\ExtensionOwnerType;
use App\Extension\ModuleManager;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use ReflectionMethod;

/**
 * 그룹 관리자 역할 주입(S6)이 게시판의 생애를 따라가는지 — 관리자 API 로 그룹 바꾸기·생성·복사·삭제, 모듈 정리(⑤).
 */
class BoardGroupRoleInjectionTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    private const BOARDS = '/api/modules/sirsoft-board/admin/boards';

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
     * 관리자 게시판 수정 API 로 소속 그룹을 바꾸면 옛 그룹 역할이 게시판 권한 전부에서 떨어지고 새 그룹 역할이 전부 붙는다.
     *
     * @scenario surface=group_membership
     *
     * @effects group_role_follows_board_membership
     *
     * @return void 반환값 없음
     */
    public function test_changing_group_via_admin_api_moves_role_links(): void
    {
        $admin = $this->makeSuperAdmin();
        $old = $this->makeGroup('gr941-inj-old');
        $new = $this->makeGroup('gr941-inj-new');
        $board = $this->putBoardInGroup($this->makeBoard('gr941-inj-move'), $old);
        $ids = $this->boardPermissionIds($board);
        $this->assertCount(count($ids), $this->linkedIds($old, $ids), '옮기기 전 전제 — 옛 그룹 역할이 전부 붙어 있다');

        $this->actingAs($admin)->putJson(self::BOARDS."/{$board->id}", ['board_group_id' => $new->id])->assertOk();

        $this->assertSame($new->id, $board->fresh()->board_group_id);
        $this->assertSame([], $this->linkedIds($old, $ids));
        $this->assertEqualsCanonicalizing($ids, $this->linkedIds($new, $ids));
    }

    /**
     * 게시판 생성 API 에 board_group_id 를 실으면 새 게시판 권한 전부에 그룹 역할이 붙는다.
     *
     * @scenario surface=group_membership
     *
     * @effects group_role_follows_board_membership
     *
     * @return void 반환값 없음
     */
    public function test_creating_board_with_group_attaches_role(): void
    {
        $admin = $this->makeSuperAdmin();
        $group = $this->makeGroup('gr941-inj-create');
        $this->makeBoard('gr941-inj-type-seed');

        // 생성 폼이 그대로 보내는 본문(form-data 기본값)에 slug·이름·관리자·그룹만 채운다
        $form = $this->actingAs($admin)->getJson(self::BOARDS.'/form-data')->assertOk()->json('data');
        $this->actingAs($admin)->postJson(self::BOARDS, array_merge($form, [
            'slug' => 'gr941-inj-created',
            'name' => ['ko' => '생성 게시판', 'en' => 'Created board'],
            'type' => 'basic',
            'board_manager_ids' => [$admin->uuid],
            'board_group_id' => $group->id,
        ]))->assertStatus(201);

        $board = Board::where('slug', 'gr941-inj-created')->firstOrFail();
        $ids = $this->boardPermissionIds($board);
        $this->assertSame($group->id, $board->board_group_id);
        $this->assertGreaterThan(0, count($ids));
        $this->assertEqualsCanonicalizing($ids, $this->linkedIds($group, $ids));
    }

    /**
     * 게시판 복사(복제 폼 → 저장)의 복사본은 원본과 같은 그룹에 들고 그룹 역할이 붙는다.
     *
     * @scenario surface=group_membership
     *
     * @effects board_copy_keeps_group
     *
     * @return void 반환값 없음
     */
    public function test_copied_board_joins_same_group(): void
    {
        $admin = $this->makeSuperAdmin();
        $group = $this->makeGroup('gr941-inj-copy');
        $source = $this->putBoardInGroup($this->makeBoard('gr941-inj-src'), $group);

        $form = $this->actingAs($admin)->getJson(self::BOARDS."/form-data?copy_id={$source->id}")->assertOk()->json('data');
        $this->assertSame($group->id, $form['board_group_id'] ?? null, '복제 폼이 원본 그룹을 싣는다');
        $form['slug'] = 'gr941-inj-dst';
        $form['board_manager_ids'] = [$admin->uuid];

        $this->actingAs($admin)->postJson(self::BOARDS, $form)->assertStatus(201);

        $copy = Board::where('slug', 'gr941-inj-dst')->firstOrFail();
        $ids = $this->boardPermissionIds($copy);
        $this->assertSame($group->id, $copy->board_group_id);
        $this->assertEqualsCanonicalizing($ids, $this->linkedIds($group, $ids));
    }

    /**
     * 모듈 갱신이 부르는 stale 정리(ModuleManager::cleanupStaleModuleEntries, getDynamicRoleIdentifiers 사용)가 그룹 역할을 지우지 않는다(⑤).
     * 대조군으로 선언되지 않은 모듈 소유 역할은 같은 호출에서 지워진다.
     *
     * @scenario surface=module_cleanup
     *
     * @effects module_cleanup_keeps_group_roles
     *
     * @return void 반환값 없음
     */
    public function test_module_stale_cleanup_keeps_group_roles(): void
    {
        $group = $this->makeGroup('gr941-inj-keep');
        $board = $this->putBoardInGroup($this->makeBoard('gr941-inj-keep-board'), $group);
        $ids = $this->boardPermissionIds($board);
        $stale = Role::create([
            'identifier' => 'sirsoft-board.gr941-no-such-board.manager',
            'name' => ['ko' => '남은 역할', 'en' => 'Stale role'],
            'is_active' => true,
            'extension_type' => ExtensionOwnerType::Module,
            'extension_identifier' => 'sirsoft-board',
        ]);

        $manager = app(ModuleManager::class);
        $module = $manager->getModule('sirsoft-board');
        $this->assertNotNull($module);
        $this->assertContains($group->adminRoleIdentifier(), $module->getDynamicRoleIdentifiers());

        $method = new ReflectionMethod($manager, 'cleanupStaleModuleEntries');
        $method->setAccessible(true);
        $method->invoke($manager, $module);

        $this->assertNull(Role::find($stale->id), '대조군 — 정리 경로가 실제로 돌았다');
        $role = Role::where('identifier', $group->adminRoleIdentifier())->first();
        $this->assertNotNull($role, '모듈 정리가 그룹 관리자 역할을 지웠다');
        $this->assertEqualsCanonicalizing($ids, $this->linkedIds($group, $ids));
    }

    /**
     * 게시판을 지우면 그 게시판 권한의 그룹 역할 연결이 사라지고, 그룹 역할 자체는 남는다.
     *
     * @scenario surface=group_membership
     *
     * @effects group_role_follows_board_membership
     *
     * @return void 반환값 없음
     */
    public function test_deleting_board_removes_links_but_keeps_group_role(): void
    {
        $admin = $this->makeSuperAdmin();
        $group = $this->makeGroup('gr941-inj-del');
        $board = $this->putBoardInGroup($this->makeBoard('gr941-inj-del-board'), $group);
        $ids = $this->boardPermissionIds($board);
        $roleId = (int) Role::where('identifier', $group->adminRoleIdentifier())->value('id');
        $this->assertGreaterThan(0, count($this->linkedIds($group, $ids)));

        $this->actingAs($admin)->deleteJson(self::BOARDS."/{$board->id}")->assertOk();

        $this->assertNull(Board::find($board->id));
        $this->assertSame(0, DB::table('role_permissions')->where('role_id', $roleId)->whereIn('permission_id', $ids)->count());
        $this->assertNotNull(Role::find($roleId));
        $this->assertNotNull(BoardGroup::find($group->id));
    }

    /**
     * 게시판 권한(정의 키 전부)의 ID.
     *
     * @param  Board  $board  게시판
     * @return array<int, int> 권한 ID
     */
    private function boardPermissionIds(Board $board): array
    {
        return Permission::where('identifier', 'like', "sirsoft-board.{$board->slug}.%")->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * 그룹 역할이 붙어 있는 권한 ID (주어진 권한 중에서).
     *
     * @param  BoardGroup  $group  그룹
     * @param  array<int, int>  $ids  권한 ID
     * @return array<int, int> 붙어 있는 권한 ID
     */
    private function linkedIds(BoardGroup $group, array $ids): array
    {
        $roleId = Role::where('identifier', $group->adminRoleIdentifier())->value('id');

        return DB::table('role_permissions')->where('role_id', $roleId)->whereIn('permission_id', $ids)
            ->pluck('permission_id')->map(fn ($id) => (int) $id)->all();
    }
}
