<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostRelocation;
use PHPUnit\Framework\Attributes\Group;

/**
 * 사용자 화면의 글 이동·복사 — 게시판 관리 권한자(manager 또는 admin.manage)만 쓴다
 */
#[Group('board')]
class UserPostRelocateTest extends BoardTestCase
{
    use BuildsPostRelocation;

    /**
     * 두 게시판을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareRelocation();
    }

    /**
     * 사용자 권한 manager 만 가진 회원을 만듭니다.
     *
     * @param  array<int, string>  $slugs  관리하는 게시판 슬러그
     * @return User 회원
     */
    private function manager(array $slugs): User
    {
        $user = $this->createUser();
        $role = Role::firstOrCreate(['identifier' => 'relocate_manager_'.$user->id], ['name' => ['ko' => '관리', 'en' => 'Manager'], 'is_active' => true]);
        foreach ($slugs as $slug) {
            $permission = Permission::firstOrCreate(['identifier' => "sirsoft-board.{$slug}.manager"], ['name' => ['ko' => 'manager', 'en' => 'manager'], 'type' => 'user']);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $user->roles()->attach($role->id);

        return $user->refresh();
    }

    /**
     * 두 게시판의 manager 는 대상 목록을 받고 사전 점검과 이동을 할 수 있다.
     *
     * @scenario case=board_manager
     *
     * @effects user_relocate_allows_board_managers
     *
     * @return void 반환값 없음
     */
    public function test_board_manager_can_relocate(): void
    {
        $id = $this->createTestPost();
        $manager = $this->manager([$this->board->slug, $this->target->slug]);

        $this->actingAs($manager)->getJson($this->relocateUrl('relocate-targets', false))->assertOk()->assertJsonPath('data.boards.0.slug', $this->target->slug);
        $this->relocatePreflight('move', [$id], null, $manager, false)->assertOk()->assertJsonPath('data.targets.0.processable_count', 1);
        $this->relocate('move', [$id], null, $manager, false)->assertOk()->assertJsonPath('data.targets.0.affected_ids', [$id]);
        $this->assertSame($this->target->id, (int) DB::table('board_posts')->where('id', $id)->value('board_id'));
    }

    /**
     * 관리자 권한(admin.manage)만 가진 사람도 사용자 화면에서 쓸 수 있다.
     *
     * @scenario case=admin_manager
     *
     * @effects user_relocate_allows_board_managers
     *
     * @return void 반환값 없음
     */
    public function test_admin_manage_is_accepted_on_the_user_screen(): void
    {
        $id = $this->createTestPost();

        $this->relocate('copy', [$id], null, $this->mover, false)->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);
    }

    /**
     * 관리자 화면 API 는 사용자 권한 manager 로 열리지 않는다.
     *
     * @scenario case=board_manager_on_admin_api
     *
     * @effects user_relocate_rejects_others
     *
     * @return void 반환값 없음
     */
    public function test_user_manager_cannot_use_the_admin_api(): void
    {
        $this->relocate('move', [$this->createTestPost()], null, $this->manager([$this->board->slug, $this->target->slug]))->assertForbidden();
    }

    /**
     * 일반 회원·비회원, 그리고 대상 게시판의 관리 권한이 없는 관리자는 거절된다.
     *
     * @scenario case=member_and_guest
     *
     * @effects user_relocate_rejects_others
     *
     * @return void 반환값 없음
     */
    public function test_others_are_rejected(): void
    {
        $id = $this->createTestPost();
        $body = ['action' => 'move', 'ids' => [$id], 'targets' => [['board_id' => $this->target->id]]];
        $this->postJson($this->relocateUrl('relocate', false), $body)->assertUnauthorized();
        $this->getJson($this->relocateUrl('relocate-targets', false))->assertUnauthorized();

        $member = $this->createUser();
        $this->relocate('move', [$id], null, $member, false)->assertForbidden();
        $this->actingAs($member)->getJson($this->relocateUrl('relocate-targets', false))->assertForbidden();
        $this->relocatePreflight('move', [$id], null, $member, false)->assertForbidden();
        $this->relocate('move', [$id], null, $this->manager([$this->board->slug]), false)->assertForbidden();

        $this->assertSame($this->board->id, (int) DB::table('board_posts')->where('id', $id)->value('board_id'));
    }
}
