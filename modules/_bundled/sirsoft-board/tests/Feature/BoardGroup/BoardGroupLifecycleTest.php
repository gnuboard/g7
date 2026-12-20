<?php

namespace Modules\Sirsoft\Board\Tests\Feature\BoardGroup;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Extension\HookManager;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 게시판 그룹 변경의 부수 효과 — 읽기 범위 변경 알림·활동 로그(S18)·회원·역할 삭제 정리.
 *
 * 명단·제한·소속이 바뀌면 그 그룹 게시판마다 `read_roles_changed` 를 한 번 낸다(검색 재색인·SEO·사이트맵이 구독한다).
 * 명단이 같은 채 저장하면 아무것도 내지 않는다.
 */
class BoardGroupLifecycleTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    /**
     * read_roles_changed 를 받은 게시판 slug
     *
     * @var array<int, string>
     */
    private array $readChanged = [];

    /**
     * 테스트 환경 설정
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->createDefaultRoles();

        HookManager::addAction('sirsoft-board.permissions.read_roles_changed', function ($board): void {
            $this->readChanged[] = $board->slug;
        });
    }

    /**
     * 제한 그룹의 명단을 바꾸면 게시판마다 한 번, 같은 명단으로 다시 저장하면 0번.
     *
     * @scenario surface=read_change
     *
     * @effects read_change_announced_per_board
     *
     * @return void 반환값 없음
     */
    public function test_access_change_announces_read_change_per_board_once(): void
    {
        $member = $this->makeMember();
        $group = $this->makeGroup('gr941-life', ['use_access_restriction' => true]);
        $this->putBoardInGroup($this->makeBoard('gr941-life-a'), $group);
        $this->putBoardInGroup($this->makeBoard('gr941-life-b'), $group);
        $this->readChanged = [];

        app(BoardGroupService::class)->saveAccess($group->fresh(), [$member->uuid], []);
        sort($this->readChanged);
        $this->assertSame(['gr941-life-a', 'gr941-life-b'], $this->readChanged);

        $this->readChanged = [];
        app(BoardGroupService::class)->saveAccess($group->fresh(), [$member->uuid], []);
        $this->assertSame([], $this->readChanged);
    }

    /**
     * 제한을 켜고 끄는 것도 읽기 범위 변경이다. 제한 없는 그룹의 명단 변경은 범위를 바꾸지 않는다.
     *
     * @scenario surface=read_change
     *
     * @effects read_change_announced_per_board
     *
     * @return void 반환값 없음
     */
    public function test_restriction_toggle_announces_and_unrestricted_list_change_does_not(): void
    {
        $member = $this->makeMember();
        $group = $this->makeGroup('gr941-tog');
        $this->putBoardInGroup($this->makeBoard('gr941-tog-a'), $group);
        $this->readChanged = [];

        app(BoardGroupService::class)->saveAccess($group->fresh(), [$member->uuid], []);
        $this->assertSame([], $this->readChanged);

        app(BoardGroupService::class)->saveAccess($group->fresh(), [$member->uuid], [], true);
        $this->assertSame(['gr941-tog-a'], $this->readChanged);
        $this->assertTrue($group->fresh()->use_access_restriction);
    }

    /**
     * S18 — 생성·수정·명단·관리자·소속 변경·삭제 로그가 남는다.
     *
     * @scenario surface=group_crud
     *
     * @effects activity_logs_written
     *
     * @return void 반환값 없음
     */
    public function test_activity_logs_are_written(): void
    {
        $this->actingAs($admin = $this->makeSuperAdmin());
        $this->superAdminForGroups = $admin;
        $service = app(BoardGroupService::class);
        $member = $this->makeMember();

        $group = $this->makeGroup('gr941-log');
        $this->actingAs($admin);
        $service->update($group, ['name' => ['ko' => '로그 그룹', 'en' => 'Log group']]);
        $service->saveAccess($group->fresh(), [$member->uuid], []);
        $service->saveAdmins($group->fresh(), [$member->uuid]);
        $this->putBoardInGroup($this->makeBoard('gr941-log-board'), $group->fresh());
        $this->actingAs($admin);
        $service->delete($group->fresh(), 'release', null);

        foreach (['board_group.create', 'board_group.update', 'board_group.access_change', 'board_group.admins_change', 'board_group.delete'] as $action) {
            $this->assertDatabaseHas('activity_logs', ['action' => $action]);
        }
        $this->assertDatabaseHas('activity_logs', ['action' => 'board.group_change']);
    }

    /**
     * 회원·역할을 지우면 그 명단 행이 함께 지워진다(D-6).
     *
     * @scenario surface=group_access_save
     *
     * @effects access_rows_cleaned_on_member_role_delete
     *
     * @return void 반환값 없음
     */
    public function test_member_and_role_deletion_cleans_access_rows(): void
    {
        $member = $this->makeMember();
        $role = Role::create(['identifier' => 'gr941_life_role', 'name' => ['ko' => '역할', 'en' => 'Role'], 'is_active' => true]);
        $group = $this->makeGroup('gr941-clean', [
            'use_access_restriction' => true,
            'access_user_uuids' => [$member->uuid],
            'access_role_ids' => [$role->id],
        ]);
        $this->assertSame(2, DB::table('board_group_access')->where('board_group_id', $group->id)->count());

        HookManager::doAction('core.user.before_delete', $member);
        HookManager::doAction('core.role.before_delete', $role);

        $this->assertSame(0, DB::table('board_group_access')->where('board_group_id', $group->id)->count());
    }
}
