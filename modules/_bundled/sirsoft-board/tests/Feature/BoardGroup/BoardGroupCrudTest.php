<?php

namespace Modules\Sirsoft\Board\Tests\Feature\BoardGroup;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Extension\HookManager;
use App\Models\Permission;
use App\Models\Role;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 게시판 그룹 관리 API — 생성(그룹 관리자 역할 함께)·수정(역할 이름 동기화)·순서·삭제(해제·옮기기)·422 매트릭스.
 */
class BoardGroupCrudTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    private const BASE = '/api/modules/sirsoft-board/admin/board-groups';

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
     * 만들면 그룹 관리자 역할이 함께 생기고, 이름을 고치면 역할 이름이 따라간다.
     *
     * @scenario surface=group_crud
     *
     * @effects group_create_makes_admin_role
     *
     * @return void 반환값 없음
     */
    public function test_create_makes_admin_role_and_update_syncs_its_name(): void
    {
        $admin = $this->makeSuperAdmin();

        $response = $this->actingAs($admin)->postJson(self::BASE, [
            'slug' => 'gr941-crud',
            'name' => ['ko' => '커뮤니티', 'en' => 'Community'],
        ])->assertStatus(201);

        $id = $response->json('data.id');
        $role = Role::where('identifier', 'sirsoft-board.groups.gr941-crud.admin')->first();
        $this->assertNotNull($role);
        $this->assertSame('/boards/group/gr941-crud', $response->json('data.main_url'));

        $this->actingAs($admin)->putJson(self::BASE."/{$id}", ['name' => ['ko' => '모임', 'en' => 'Club']])->assertOk();
        $this->assertStringContainsString('모임', $role->fresh()->getLocalizedName('ko'));
    }

    /**
     * 관리자 게시판 목록의 행마다 소속 그룹이 실린다 — 묶기 보기·카드 배지가 이 값을 쓴다.
     *
     * 컬렉션이 항목을 리소스로 한 번 감싼 채 다시 리소스로 만들어, 그룹을 못 찾고 모든 행이
     * `group: null` 로 나간 결함(브라우저 실측 T1-c 에서 발견)을 잠근다.
     *
     * @scenario surface=group_admin_list
     *
     * @effects admin_board_list_rows_carry_group
     *
     * @return void 반환값 없음
     */
    public function test_admin_board_list_rows_carry_their_group(): void
    {
        $admin = $this->makeSuperAdmin();
        $group = $this->makeGroup('gr941-list', ['use_access_restriction' => true]);
        $inGroup = $this->makeBoard('gr941-list-in');
        $this->makeBoard('gr941-list-out');
        $this->putBoardInGroup($inGroup, $group);

        $rows = collect($this->actingAs($admin)
            ->getJson('/api/modules/sirsoft-board/admin/boards?per_page=100')
            ->assertOk()
            ->json('data.data'));

        $in = $rows->firstWhere('slug', 'gr941-list-in');
        $this->assertSame($group->id, $in['group']['id'] ?? null);
        $this->assertSame('gr941-list', $in['group']['slug'] ?? null);
        $this->assertTrue($in['group']['use_access_restriction'] ?? false);
        $this->assertNull($rows->firstWhere('slug', 'gr941-list-out')['group']);

        // 묶기 정렬(sort_by=group)에서도 같다
        $grouped = collect($this->actingAs($admin)
            ->getJson('/api/modules/sirsoft-board/admin/boards?per_page=100&sort_by=group')
            ->assertOk()
            ->json('data.data'));
        $this->assertSame($group->id, $grouped->firstWhere('slug', 'gr941-list-in')['group']['id'] ?? null);
    }

    /**
     * 422 매트릭스 — 빈 이름, 형식 위반 slug, 중복 slug.
     *
     * @scenario surface=group_crud
     *
     * @effects group_validation_422
     *
     * @return void 반환값 없음
     */
    public function test_validation_matrix(): void
    {
        $admin = $this->makeSuperAdmin();
        $this->makeGroup('gr941-dup');

        $this->actingAs($admin)->postJson(self::BASE, ['slug' => 'gr941-x', 'name' => []])
            ->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->actingAs($admin)->postJson(self::BASE, ['slug' => 'Bad_Slug', 'name' => ['ko' => 'a']])
            ->assertStatus(422)->assertJsonValidationErrors(['slug']);
        $this->actingAs($admin)->postJson(self::BASE, ['slug' => 'gr941-dup', 'name' => ['ko' => 'a']])
            ->assertStatus(422)->assertJsonValidationErrors(['slug']);
    }

    /**
     * 게시판 slug `groups` 는 예약어다(S8).
     *
     * @scenario surface=group_crud
     *
     * @effects board_slug_groups_reserved
     *
     * @return void 반환값 없음
     */
    public function test_board_slug_groups_is_reserved(): void
    {
        $admin = $this->createAdminUser(['sirsoft-board.boards.create']);
        $this->makeBoard('gr941-type-seed');

        $this->actingAs($admin)->postJson('/api/modules/sirsoft-board/admin/boards', [
            'slug' => 'groups',
            'name' => ['ko' => '그룹', 'en' => 'Groups'],
            'type' => 'basic',
        ])->assertStatus(422)->assertJsonValidationErrors(['slug']);
    }

    /**
     * 순서 저장 — 전체 목록이면 200, 목록이 어긋나면 422.
     *
     * @scenario surface=group_crud
     *
     * @effects group_reorder_full_set_only
     *
     * @return void 반환값 없음
     */
    public function test_reorder_requires_the_full_set(): void
    {
        $admin = $this->makeSuperAdmin();
        $a = $this->makeGroup('gr941-ord-a');
        $b = $this->makeGroup('gr941-ord-b');
        $all = BoardGroup::query()->orderBy('display_order')->pluck('id')->all();

        $reversed = array_reverse($all);
        $this->actingAs($admin)->putJson(self::BASE.'/order', ['group_ids' => $reversed])->assertOk();
        $this->assertSame($reversed, BoardGroup::query()->orderBy('display_order')->pluck('id')->all());

        $this->actingAs($admin)->putJson(self::BASE.'/order', ['group_ids' => [$a->id]])->assertStatus(422);
        $this->assertNotNull($b->fresh());
    }

    /**
     * 삭제 — 「해제」는 게시판을 그룹 없음으로 두고 그룹 역할을 지운다. 「옮기기」는 대상 그룹으로 옮기고 새 그룹 역할을 붙인다.
     * 게시판과 글은 남는다.
     *
     * @scenario surface=group_delete
     *
     * @effects group_delete_release_or_move
     *
     * @return void 반환값 없음
     */
    public function test_delete_release_and_move(): void
    {
        $admin = $this->makeSuperAdmin();
        $from = $this->makeGroup('gr941-del-from');
        $to = $this->makeGroup('gr941-del-to');
        $boardA = $this->putBoardInGroup($this->makeBoard('gr941-del-a'), $from);
        $boardB = $this->putBoardInGroup($this->makeBoard('gr941-del-b'), $to);

        $this->actingAs($admin)->deleteJson(self::BASE."/{$from->id}", ['boards_action' => 'move', 'target_group_id' => $to->id])->assertOk();
        $this->assertSame($to->id, $boardA->fresh()->board_group_id);
        $this->assertNull(Role::where('identifier', 'sirsoft-board.groups.gr941-del-from.admin')->first());
        $toRole = Role::where('identifier', 'sirsoft-board.groups.gr941-del-to.admin')->first();
        $this->assertTrue($toRole->permissions()->where('identifier', 'like', 'sirsoft-board.gr941-del-a.%')->exists());

        $this->actingAs($admin)->deleteJson(self::BASE."/{$to->id}", ['boards_action' => 'release'])->assertOk();
        $this->assertNull($boardA->fresh()->board_group_id);
        $this->assertNull($boardB->fresh()->board_group_id);
        $this->assertNull(BoardGroup::find($to->id));
    }

    /**
     * S14 — 다른 확장이 사유를 돌려주면 제한 켜기는 422 이고 제한은 꺼진 채다.
     *
     * @scenario surface=group_access_save
     *
     * @effects restriction_block_reason_422
     *
     * @return void 반환값 없음
     */
    public function test_restriction_block_reason_returns_422(): void
    {
        $admin = $this->makeSuperAdmin();
        $group = $this->makeGroup('gr941-s14');
        $this->putBoardInGroup($this->makeBoard('gr941-s14-qna'), $group);

        HookManager::addFilter('sirsoft-board.group.filter_restriction_block_reason', function ($reason, $boards) {
            foreach ($boards as $board) {
                if ($board->slug === 'gr941-s14-qna') {
                    return ['code' => 'test', 'label' => '문의 게시판은 제한할 수 없다'];
                }
            }

            return $reason;
        });

        $this->actingAs($admin)->putJson(self::BASE."/{$group->id}/access", [
            'use_access_restriction' => true,
            'access_user_uuids' => [],
            'access_role_ids' => [],
        ])->assertStatus(422);

        $this->assertFalse((bool) $group->fresh()->use_access_restriction);
    }

    /**
     * 게시판을 그룹에 넣으면 그룹 역할이 그 게시판 권한 전부에 붙고, 빼면 떨어진다(S6).
     *
     * @scenario surface=group_membership
     *
     * @effects group_role_follows_board_membership
     *
     * @return void 반환값 없음
     */
    public function test_group_role_follows_board_membership(): void
    {
        $group = $this->makeGroup('gr941-inject');
        $board = $this->makeBoard('gr941-inject-board');
        $role = Role::where('identifier', 'sirsoft-board.groups.gr941-inject.admin')->first();
        $total = Permission::where('identifier', 'like', 'sirsoft-board.gr941-inject-board.%')->count();

        $this->putBoardInGroup($board, $group);
        $this->assertSame($total, $role->permissions()->where('identifier', 'like', 'sirsoft-board.gr941-inject-board.%')->count());

        $this->putBoardInGroup($board->fresh(), null);
        $this->assertSame(0, $role->permissions()->where('identifier', 'like', 'sirsoft-board.gr941-inject-board.%')->count());
    }
}
