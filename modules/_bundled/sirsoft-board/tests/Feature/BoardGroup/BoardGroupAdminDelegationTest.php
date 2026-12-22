<?php

namespace Modules\Sirsoft\Board\Tests\Feature\BoardGroup;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Enums\ExtensionOwnerType;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Services\BoardGroupRoleService;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Modules\Sirsoft\Board\Support\BoardGroupAccess;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 그룹 관리자 위임(S6·S7)과 권한 상한(S17) — 수용 기준 3.
 *
 * 그룹 관리자는 자기 그룹 게시판의 관리 권한을 모두 받고, 관리자 화면에서 자기 그룹과 그 게시판만 본다.
 * 다른 그룹 게시판은 403. 접근 명단은 저장하지만 그룹 정보·그룹 관리자·소속 그룹은 못 바꾼다.
 * 상한: 그 게시판 권한을 다 갖지 못한 액터는 그룹 관리자를 지정하거나 게시판을 그룹에 넣을 수 없다.
 */
class BoardGroupAdminDelegationTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    private BoardGroup $mine;

    private BoardGroup $other;

    private Board $myBoard;

    private Board $otherBoard;

    private User $groupAdmin;

    /**
     * 테스트 환경 설정
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->createDefaultRoles();

        // 그룹 관리자 역할에 붙는 본인 범위 모듈 권한(S7) 행 — 설치 때 생기는 행을 시험에서 만든다.
        // 트랜잭션 없이 도는 앞 시험이 범위 열 없는 행을 남길 수 있어, 있는 행도 범위 열을 맞춘다
        foreach (['sirsoft-board.boards.read', 'sirsoft-board.boards.update', 'sirsoft-board.board_groups.read'] as $identifier) {
            Permission::updateOrCreate(['identifier' => $identifier], ['name' => ['ko' => $identifier, 'en' => $identifier], 'type' => 'admin', 'resource_route_key' => str_contains($identifier, 'board_groups') ? 'board_group' : 'board', 'owner_key' => 'created_by']);
        }

        $this->mine = $this->makeGroup('gr941-mine');
        $this->other = $this->makeGroup('gr941-other');
        $this->myBoard = $this->putBoardInGroup($this->makeBoard('gr941-mine-board'), $this->mine);
        $this->otherBoard = $this->putBoardInGroup($this->makeBoard('gr941-other-board'), $this->other);

        $this->groupAdmin = $this->makeMember();
        $this->actingAs($this->superAdminForGroups);
        app(BoardGroupService::class)->saveAdmins($this->mine, [$this->groupAdmin->uuid]);
        BoardGroupAccess::flush();
        $this->groupAdmin = $this->groupAdmin->fresh();
        $this->app['auth']->forgetGuards();
    }

    /**
     * 자기 그룹 게시판은 관리 글 목록 200, 다른 그룹 게시판은 403.
     *
     * @scenario surface=group_delegation
     *
     * @effects group_admin_scoped_to_own_group
     *
     * @return void 반환값 없음
     */
    public function test_group_admin_reaches_only_own_group_boards(): void
    {
        $this->actingAs($this->groupAdmin)->getJson("/api/modules/sirsoft-board/admin/board/{$this->myBoard->slug}/posts")->assertOk();
        $this->actingAs($this->groupAdmin)->getJson("/api/modules/sirsoft-board/admin/board/{$this->otherBoard->slug}/posts")->assertStatus(403);
    }

    /**
     * 그룹 관리자 역할은 관리자 사이드바의 「게시판 관리」 묶음·「게시판 목록」·「게시판 그룹」 메뉴 읽기를 받는다.
     *
     * 사이드바는 역할↔메뉴 연결로 그려져, 붙이지 않으면 그룹 관리자의 사이드바가 비었다(브라우저 실측 T9-b).
     *
     * @scenario surface=group_delegation
     *
     * @effects group_admin_sees_board_menus
     *
     * @return void 반환값 없음
     */
    public function test_group_admin_role_gets_board_admin_menus(): void
    {
        $menus = [];
        foreach (BoardGroupRoleService::ADMIN_MENU_SLUGS as $order => $slug) {
            $menus[$slug] = Menu::firstOrCreate(['slug' => $slug], [
                'name' => ['ko' => $slug, 'en' => $slug],
                'url' => $slug === 'sirsoft-board' ? null : '/admin/'.$slug,
                'order' => $order,
                'is_active' => true,
                'extension_type' => ExtensionOwnerType::Module,
                'extension_identifier' => 'sirsoft-board',
            ]);
        }
        $unrelated = Menu::firstOrCreate(['slug' => 'sirsoft-board-settings'], ['name' => ['ko' => 's', 'en' => 's'], 'url' => '/admin/boards/settings', 'order' => 9, 'is_active' => true, 'extension_type' => ExtensionOwnerType::Module, 'extension_identifier' => 'sirsoft-board']);

        // 메뉴가 생긴 뒤 다시 보장해도(관리자 저장 등) 같은 결과 — 멱등
        $this->actingAs($this->superAdminForGroups);
        app(BoardGroupRoleService::class)->ensureRole($this->mine);
        app(BoardGroupRoleService::class)->ensureRole($this->mine);

        $role = Role::where('identifier', $this->mine->adminRoleIdentifier())->firstOrFail();
        $attached = $role->menus()->pluck('menus.slug')->all();
        foreach (BoardGroupRoleService::ADMIN_MENU_SLUGS as $slug) {
            $this->assertContains($slug, $attached);
        }
        $this->assertNotContains($unrelated->slug, $attached);
        $this->assertSame(['read'], $role->menus()->pluck('role_menus.permission_type')->unique()->values()->all());
        $this->assertSame(count(BoardGroupRoleService::ADMIN_MENU_SLUGS), $role->menus()->count());
    }

    /**
     * 관리자 게시판 목록·그룹 목록에 자기 그룹 것만 나온다.
     *
     * @scenario surface=group_delegation
     *
     * @effects group_admin_scoped_to_own_group
     *
     * @return void 반환값 없음
     */
    public function test_admin_lists_are_scoped_to_own_group(): void
    {
        $boards = $this->actingAs($this->groupAdmin)->getJson('/api/modules/sirsoft-board/admin/boards')->assertOk();
        $slugs = collect($boards->json('data.data'))->pluck('slug')->all();
        $this->assertContains($this->myBoard->slug, $slugs);
        $this->assertNotContains($this->otherBoard->slug, $slugs);
        $this->assertTrue($boards->json('data.abilities.group_scoped'));

        $groups = $this->actingAs($this->groupAdmin)->getJson('/api/modules/sirsoft-board/admin/board-groups')->assertOk();
        $this->assertSame(['gr941-mine'], collect($groups->json('data.data'))->pluck('slug')->all());
    }

    /**
     * 명단·제한 토글은 저장하고, 그룹 정보·그룹 관리자·다른 그룹은 못 바꾼다.
     *
     * @scenario surface=group_delegation
     *
     * @effects group_admin_edits_access_only
     *
     * @return void 반환값 없음
     */
    public function test_group_admin_edits_only_the_access_card(): void
    {
        $member = $this->makeMember();
        $base = '/api/modules/sirsoft-board/admin/board-groups';

        $this->actingAs($this->groupAdmin)->putJson("{$base}/{$this->mine->id}/access", [
            'use_access_restriction' => true,
            'access_user_uuids' => [$member->uuid],
            'access_role_ids' => [],
        ])->assertOk()->assertJsonPath('data.use_access_restriction', true);

        $this->actingAs($this->groupAdmin)->putJson("{$base}/{$this->mine->id}", ['name' => ['ko' => '바꿈']])->assertStatus(403);
        $this->actingAs($this->groupAdmin)->putJson("{$base}/{$this->mine->id}/admins", ['admin_uuids' => []])->assertStatus(403);
        $this->actingAs($this->groupAdmin)->putJson("{$base}/{$this->other->id}/access", ['access_user_uuids' => [], 'access_role_ids' => []])->assertStatus(403);
    }

    /**
     * 그룹 관리자는 자기 그룹 게시판의 소속 그룹을 바꾸지 못한다(D3).
     *
     * @scenario surface=group_delegation
     *
     * @effects group_admin_cannot_change_board_group
     *
     * @return void 반환값 없음
     */
    public function test_group_admin_cannot_change_board_group(): void
    {
        $this->actingAs($this->groupAdmin)->putJson("/api/modules/sirsoft-board/admin/boards/{$this->myBoard->slug}", [
            'board_group_id' => null,
        ])->assertStatus(403);

        $this->assertSame($this->mine->id, $this->myBoard->fresh()->board_group_id);
    }

    /**
     * 능력 미들웨어(EnsureBoardGroupActorAbility)는 비회원을 인증 미들웨어에 넘기고(401), 소속 그룹을 같은 값으로
     * 다시 보내는 저장은 변경이 아니라서 막지 않는다.
     *
     * @scenario surface=group_delegation
     *
     * @effects group_admin_cannot_change_board_group
     *
     * @return void 반환값 없음
     */
    public function test_ability_gate_leaves_guests_to_auth_and_allows_same_group(): void
    {
        $this->putJson("/api/modules/sirsoft-board/admin/board-groups/{$this->mine->id}/admins", ['admin_uuids' => []])->assertStatus(401);
        $this->putJson("/api/modules/sirsoft-board/admin/boards/{$this->myBoard->slug}", ['board_group_id' => $this->mine->id])->assertStatus(401);

        $response = $this->actingAs($this->groupAdmin)->putJson("/api/modules/sirsoft-board/admin/boards/{$this->myBoard->slug}", [
            'board_group_id' => $this->mine->id,
        ]);
        $this->assertSame(200, $response->status(), '같은 그룹 값 재전송은 소속 그룹 변경이 아니다 — '.$response->getContent());
        $this->assertSame($this->mine->id, $this->myBoard->fresh()->board_group_id);
    }

    /**
     * 그룹 관리자는 자기 그룹 게시판의 글을 관리자 API 로 블라인드하고 삭제한다(200).
     *
     * @scenario surface=group_delegation
     *
     * @effects group_admin_scoped_to_own_group
     *
     * @return void 반환값 없음
     */
    public function test_group_admin_blinds_and_deletes_post_in_own_group(): void
    {
        $base = "/api/modules/sirsoft-board/admin/board/{$this->myBoard->slug}/posts";
        $blindId = $this->insertPost($this->myBoard);
        $deleteId = $this->insertPost($this->myBoard);

        $this->actingAs($this->groupAdmin)->patchJson("{$base}/{$blindId}/blind", ['reason' => '그룹 관리자 블라인드'])->assertOk();
        $this->assertSame('blinded', DB::table('board_posts')->where('id', $blindId)->value('status'));

        $this->actingAs($this->groupAdmin)->deleteJson("{$base}/{$deleteId}")->assertOk();
        $row = DB::table('board_posts')->where('id', $deleteId)->first();
        $this->assertTrue($row === null || $row->status === 'deleted' || $row->deleted_at !== null, '삭제가 반영되지 않았다');

        // 대조군 — 다른 그룹 게시판 글은 같은 요청이 403
        $otherId = $this->insertPost($this->otherBoard);
        $this->actingAs($this->groupAdmin)->patchJson("/api/modules/sirsoft-board/admin/board/{$this->otherBoard->slug}/posts/{$otherId}/blind", ['reason' => '남의 그룹'])->assertStatus(403);
        $this->assertSame('published', DB::table('board_posts')->where('id', $otherId)->value('status'));
    }

    /**
     * 글 이동·복사 대상(노출 경로 7-1 의 29번 행) — 그룹 관리자는 그룹 역할로 관리 권한을 가지므로 자기 그룹의 다른 게시판이 대상에 뜨고,
     * 다른 그룹 게시판은 이름도 나오지 않는다. 관리자 화면·사용자 화면 두 경로 모두.
     *
     * @scenario surface=group_delegation
     *
     * @effects group_admin_relocate_targets_own_group
     *
     * @return void 반환값 없음
     */
    public function test_group_admin_relocate_targets_are_own_group_boards(): void
    {
        $sibling = $this->putBoardInGroup($this->makeBoard('gr941-mine-sibling'), $this->mine);

        foreach (['admin/board/', 'boards/'] as $prefix) {
            $response = $this->actingAs($this->groupAdmin)
                ->getJson("/api/modules/sirsoft-board/{$prefix}{$this->myBoard->slug}/posts/relocate-targets")
                ->assertOk();

            $this->assertSame([$sibling->slug], array_column($response->json('data.boards'), 'slug'), "{$prefix} 대상은 자기 그룹의 다른 게시판뿐");
            $this->assertStringNotContainsString($this->otherBoard->slug, $response->getContent());
        }
    }

    /**
     * 그룹 관리자는 게시판 생성·삭제·복사·순서 변경을 못 한다(403, D3 — 기존 판정 그대로).
     *
     * @scenario surface=group_delegation
     *
     * @effects group_admin_cannot_create_delete_copy_reorder
     *
     * @return void 반환값 없음
     */
    public function test_group_admin_cannot_create_delete_copy_or_reorder_boards(): void
    {
        $base = '/api/modules/sirsoft-board/admin/boards';
        $boards = Board::count();

        $this->actingAs($this->groupAdmin)->postJson($base, [
            'slug' => 'gr941-ga-new', 'name' => ['ko' => '새 게시판', 'en' => 'New'], 'type' => 'basic', 'board_group_id' => $this->mine->id,
        ])->assertStatus(403);

        $this->actingAs($this->groupAdmin)->deleteJson("{$base}/{$this->myBoard->id}")->assertStatus(403);
        $this->assertNotNull($this->myBoard->fresh());

        // 복사 = 복제 폼(form-data?copy_id) → 생성 저장. 저장이 boards.create 라 막힌다
        $copyForm = $this->actingAs($this->superAdminForGroups)->getJson("{$base}/form-data?copy_id={$this->myBoard->id}")->assertOk()->json('data');
        $copyForm['slug'] = 'gr941-ga-copy';
        $this->actingAs($this->groupAdmin)->postJson($base, $copyForm)->assertStatus(403);
        $this->assertNull(Board::where('slug', 'gr941-ga-copy')->first());

        $order = Board::query()->orderBy('display_order')->pluck('id')->all();
        $this->actingAs($this->groupAdmin)->putJson("{$base}/order", ['board_ids' => array_reverse($order)])->assertStatus(403);
        $this->assertSame($order, Board::query()->orderBy('display_order')->pluck('id')->all());

        $this->assertSame($boards, Board::count());
    }

    /**
     * 그룹 정보 저장(PUT /{group})에 실린 접근 명단 — `board_groups.update` 를 「본인만」 범위로 가진 그룹 작성자는
     * 명단을 실으면 403·명단 그대로, 명단 없이 정보만 고치면 200. 최고 관리자는 명단을 실어도 200 (update_members 능력).
     *
     * @scenario surface=group_delegation
     *
     * @effects update_route_cannot_bypass_access_ability
     *
     * @return void 반환값 없음
     */
    public function test_self_scope_creator_cannot_save_access_list_through_update(): void
    {
        foreach (['sirsoft-board.board_groups.read', 'sirsoft-board.board_groups.update'] as $identifier) {
            Permission::where('identifier', $identifier)->update(['resource_route_key' => 'board_group', 'owner_key' => 'created_by']);
        }
        $selfRole = Role::create(['identifier' => 'gr941_self_editor', 'name' => ['ko' => '본인 범위', 'en' => 'Self scope'], 'is_active' => true]);
        foreach (['sirsoft-board.board_groups.read', 'sirsoft-board.board_groups.update'] as $identifier) {
            $selfRole->permissions()->attach(Permission::where('identifier', $identifier)->value('id'), ['scope_type' => 'self']);
        }
        $creator = User::factory()->create();
        $creator->roles()->attach($selfRole->id);
        $this->mine->forceFill(['created_by' => $creator->id, 'use_access_restriction' => true])->save();
        BoardGroupAccess::flush();
        $outsider = $this->makeMember();
        $url = "/api/modules/sirsoft-board/admin/board-groups/{$this->mine->id}";

        $this->actingAs($creator)->putJson($url, ['access_user_uuids' => [$outsider->uuid]])->assertStatus(403);
        $this->actingAs($creator)->putJson($url, ['access_role_ids' => [Role::where('identifier', 'user')->value('id')]])->assertStatus(403);
        $this->assertSame(0, DB::table('board_group_access')->where('board_group_id', $this->mine->id)->count());

        $this->actingAs($creator)->putJson($url, ['name' => ['ko' => '작성자가 고친 이름', 'en' => 'Renamed']])->assertOk();
        $this->assertStringContainsString('작성자가 고친 이름', json_encode($this->mine->fresh()->name, JSON_UNESCAPED_UNICODE));

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->superAdminForGroups)->putJson($url, ['access_user_uuids' => [$outsider->uuid]])->assertOk();
        $this->assertSame([$outsider->id], DB::table('board_group_access')->where('board_group_id', $this->mine->id)->where('subject_type', 'user')->pluck('subject_id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * S17 — 게시판 권한을 다 갖지 못한 액터는 그룹 관리자를 지정할 수 없다(변경 0).
     *
     * @scenario surface=group_delegation
     *
     * @effects escalation_guard_blocks_partial_actor
     *
     * @return void 반환값 없음
     */
    public function test_escalation_guard_blocks_partial_actor(): void
    {
        // admin 역할은 게시판 권한 기본 ACL 로 게시판 키를 모두 받으므로, 그룹 권한만 가진 별도 역할로 만든다
        $partialRole = Role::create(['identifier' => 'gr941_partial_admin', 'name' => ['ko' => '부분 관리자', 'en' => 'Partial admin'], 'is_active' => true]);
        foreach (['sirsoft-board.board_groups.read', 'sirsoft-board.board_groups.update'] as $identifier) {
            $partialRole->permissions()->syncWithoutDetaching([Permission::firstOrCreate(['identifier' => $identifier], ['name' => ['ko' => $identifier, 'en' => $identifier], 'type' => 'admin'])->id]);
        }
        $partial = User::factory()->create();
        $partial->roles()->attach($partialRole->id);
        $target = $this->makeMember();

        $this->actingAs($partial)->putJson("/api/modules/sirsoft-board/admin/board-groups/{$this->mine->id}/admins", [
            'admin_uuids' => [$this->groupAdmin->uuid, $target->uuid],
        ])->assertStatus(403);

        $admins = app(BoardGroupRoleService::class)->admins($this->mine)->pluck('uuid')->all();
        $this->assertSame([$this->groupAdmin->uuid], $admins);
        $this->assertFalse($target->fresh()->roles()->where('identifier', $this->mine->adminRoleIdentifier())->exists());
        $this->assertNotNull(Role::where('identifier', $this->mine->adminRoleIdentifier())->first());
    }

    /**
     * 게시글을 바로 넣습니다.
     *
     * @param  Board  $board  게시판
     * @return int 게시글 ID
     */
    private function insertPost(Board $board): int
    {
        return DB::table('board_posts')->insertGetId([
            'board_id' => $board->id, 'title' => '위임 시험 글', 'content' => '본문', 'author_name' => '작성자',
            'ip_address' => '127.0.0.1', 'status' => 'published', 'trigger_type' => 'admin', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
