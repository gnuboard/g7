<?php

namespace Modules\Sirsoft\Board\Tests\Feature\BoardGroup;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Extension\HookManager;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 그룹 삭제(D4) — 「그룹 해제」·「다른 그룹으로 옮기기」의 역할 정리, 옮길 그룹의 S14 검사, 소속 0개 그룹 삭제,
 * 게시판·글 수 불변.
 */
class BoardGroupDeleteTest extends ModuleTestCase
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
     * 「그룹 해제」 — 그룹 역할 행이 지워지고, 그 역할이 게시판 권한(role_permissions)에서도 사라진다. 게시판·글 수는 그대로다.
     *
     * @scenario surface=group_delete
     *
     * @effects group_delete_release_or_move
     *
     * @return void 반환값 없음
     */
    public function test_release_deletes_role_and_its_board_links(): void
    {
        $admin = $this->makeSuperAdmin();
        $group = $this->makeGroup('gr941-delr');
        $board = $this->putBoardInGroup($this->makeBoard('gr941-delr-a'), $group);
        $this->insertPost($board);
        $roleId = (int) Role::where('identifier', $group->adminRoleIdentifier())->value('id');
        $permissionIds = $this->boardPermissionIds($board);
        $this->assertGreaterThan(0, DB::table('role_permissions')->where('role_id', $roleId)->whereIn('permission_id', $permissionIds)->count(), '삭제 전 역할 주입 전제');
        [$boards, $posts] = [Board::count(), DB::table('board_posts')->count()];

        $this->actingAs($admin)->deleteJson(self::BASE."/{$group->id}", ['boards_action' => 'release'])->assertOk();

        $this->assertNull(Role::find($roleId));
        $this->assertSame(0, DB::table('role_permissions')->where('role_id', $roleId)->count());
        $this->assertSame(0, DB::table('role_permissions')->where('role_id', $roleId)->whereIn('permission_id', $permissionIds)->count());
        $this->assertNull($board->fresh()->board_group_id);
        $this->assertSame($boards, Board::count());
        $this->assertSame($posts, DB::table('board_posts')->count());
        $this->assertSame(1, DB::table('board_posts')->where('board_id', $board->id)->count());
    }

    /**
     * 「옮기기」 — 대상 그룹 역할로 옮겨지고 게시판·글 수는 그대로다.
     *
     * @scenario surface=group_delete
     *
     * @effects group_delete_release_or_move
     *
     * @return void 반환값 없음
     */
    public function test_move_keeps_board_and_post_counts(): void
    {
        $admin = $this->makeSuperAdmin();
        $from = $this->makeGroup('gr941-delm-from');
        $to = $this->makeGroup('gr941-delm-to');
        $board = $this->putBoardInGroup($this->makeBoard('gr941-delm-a'), $from);
        $this->insertPost($board);
        $this->insertPost($board);
        [$boards, $posts] = [Board::count(), DB::table('board_posts')->count()];

        $this->actingAs($admin)->deleteJson(self::BASE."/{$from->id}", ['boards_action' => 'move', 'target_group_id' => $to->id])->assertOk();

        $this->assertSame($to->id, $board->fresh()->board_group_id);
        $toRole = Role::where('identifier', $to->adminRoleIdentifier())->firstOrFail();
        $this->assertSame(count($this->boardPermissionIds($board)), $toRole->permissions()->whereIn('permissions.id', $this->boardPermissionIds($board))->count());
        $this->assertSame($boards, Board::count());
        $this->assertSame($posts, DB::table('board_posts')->count());
    }

    /**
     * 「옮기기」 대상이 제한 그룹이고 다른 확장이 막는 사유를 돌려주면(S14) 422 이고 아무것도 바뀌지 않는다.
     *
     * @scenario surface=group_delete
     *
     * @effects restriction_block_reason_422
     *
     * @return void 반환값 없음
     */
    public function test_move_into_restricted_target_checks_block_reason(): void
    {
        $admin = $this->makeSuperAdmin();
        $from = $this->makeGroup('gr941-dels-from');
        $target = $this->makeGroup('gr941-dels-to', ['use_access_restriction' => true]);
        $board = $this->putBoardInGroup($this->makeBoard('gr941-dels-a'), $from);
        $fromRoleId = (int) Role::where('identifier', $from->adminRoleIdentifier())->value('id');
        $targetRole = Role::where('identifier', $target->adminRoleIdentifier())->firstOrFail();
        $linksBefore = DB::table('role_permissions')->where('role_id', $fromRoleId)->count();

        $seen = [];
        HookManager::addFilter('sirsoft-board.group.filter_restriction_block_reason', function ($reason, $boards) use (&$seen) {
            $seen = $boards->pluck('slug')->all();

            return ['code' => 'test_block', 'label' => '이 게시판은 제한 그룹에 넣을 수 없다'];
        });

        $this->actingAs($admin)->deleteJson(self::BASE."/{$from->id}", ['boards_action' => 'move', 'target_group_id' => $target->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['target_group_id']);

        $this->assertSame(['gr941-dels-a'], $seen, '사유 필터는 옮길 게시판 목록을 받는다');
        $this->assertNotNull(BoardGroup::find($from->id));
        $this->assertSame($from->id, $board->fresh()->board_group_id);
        $this->assertSame($linksBefore, DB::table('role_permissions')->where('role_id', $fromRoleId)->count());
        $this->assertSame(0, $targetRole->permissions()->whereIn('permissions.id', $this->boardPermissionIds($board))->count());
    }

    /**
     * 제한 없는 대상으로 옮길 때는 사유 필터를 부르지 않는다(대조군 — 위 시험이 필터 때문에 막힌 것임을 보인다).
     *
     * @scenario surface=group_delete
     *
     * @effects restriction_block_reason_422
     *
     * @return void 반환값 없음
     */
    public function test_move_into_unrestricted_target_skips_block_reason(): void
    {
        $admin = $this->makeSuperAdmin();
        $from = $this->makeGroup('gr941-delu-from');
        $target = $this->makeGroup('gr941-delu-to');
        $board = $this->putBoardInGroup($this->makeBoard('gr941-delu-a'), $from);

        HookManager::addFilter('sirsoft-board.group.filter_restriction_block_reason', fn () => ['code' => 'test_block', 'label' => '막음']);

        $this->actingAs($admin)->deleteJson(self::BASE."/{$from->id}", ['boards_action' => 'move', 'target_group_id' => $target->id])->assertOk();
        $this->assertSame($target->id, $board->fresh()->board_group_id);
    }

    /**
     * 소속 게시판이 0개인 그룹은 삭제 창이 보내는 기본값(`release`)만으로 지워진다.
     *
     * @scenario surface=group_delete
     *
     * @effects group_delete_release_or_move
     *
     * @return void 반환값 없음
     */
    public function test_group_without_boards_is_deleted(): void
    {
        $admin = $this->makeSuperAdmin();
        $group = $this->makeGroup('gr941-dele');
        $boards = Board::count();

        $this->actingAs($admin)->getJson(self::BASE."/{$group->id}/delete-preview")->assertOk();
        $response = $this->actingAs($admin)->deleteJson(self::BASE."/{$group->id}", ['boards_action' => 'release', 'target_group_id' => null])->assertOk();

        $this->assertSame([], $response->json('data.board_ids'));
        $this->assertNull(BoardGroup::find($group->id));
        $this->assertNull(Role::where('identifier', $group->adminRoleIdentifier())->first());
        $this->assertSame($boards, Board::count());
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
     * 게시글을 바로 넣습니다.
     *
     * @param  Board  $board  게시판
     * @return int 게시글 ID
     */
    private function insertPost(Board $board): int
    {
        return DB::table('board_posts')->insertGetId([
            'board_id' => $board->id, 'title' => '삭제 시험 글', 'content' => '본문', 'author_name' => '작성자',
            'ip_address' => '127.0.0.1', 'status' => 'published', 'trigger_type' => 'admin', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
