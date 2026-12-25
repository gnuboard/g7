<?php

namespace Modules\Sirsoft\Board\Tests\Feature\BoardGroup;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Extension\HookManager;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardCopyJob;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Modules\Sirsoft\Board\Support\BoardGroupAccess;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 그룹 등록·수정 화면의 「소속 게시판」 카드 API — `board_ids`.
 *
 * 그룹 저장 한 번이 소속 게시판을 편입·이동·해제한다. 게시판 화면의 「그룹」 칸과 같은 서비스 경로를 거치므로
 * 그룹 역할 주입·제거(S6), 권한 상한(S17), 다른 확장의 차단(S14), 활동 로그·읽기 범위 알림이 그대로 따라오고,
 * 하나라도 막히면 그룹 정보까지 통째로 되돌린다. 소속 변경은 board_groups.update 전체 범위 액터만 한다(D3).
 */
class BoardGroupBoardsCardTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    private const BASE = '/api/modules/sirsoft-board/admin/board-groups';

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
     * 한 번의 저장으로 편입(그룹 없음 → 이 그룹)·이동(다른 그룹 → 이 그룹)·해제(이 그룹 → 그룹 없음)가 함께 되고,
     * 그룹 역할이 따라 붙고 떨어지며, 게시판마다 활동 로그와 읽기 범위 알림이 남는다.
     *
     * @scenario surface=group_boards_card
     *
     * @effects group_boards_card_add_move_release
     *
     * @return void 반환값 없음
     */
    public function test_update_adds_moves_and_releases_boards_with_role_injection(): void
    {
        $admin = $this->makeSuperAdmin();
        $this->superAdminForGroups = $admin;
        $target = $this->makeGroup('gr941-card-a', ['use_access_restriction' => true]);
        $other = $this->makeGroup('gr941-card-b');

        $free = $this->makeBoard('gr941-card-free');
        $moving = $this->putBoardInGroup($this->makeBoard('gr941-card-moving'), $other);
        $leaving = $this->putBoardInGroup($this->makeBoard('gr941-card-leaving'), $target);
        $this->readChanged = [];
        $logsBefore = DB::table('activity_logs')->where('action', 'board.group_change')->count();

        $this->actingAs($admin)->putJson(self::BASE."/{$target->id}", [
            'name' => ['ko' => '카드 그룹', 'en' => 'Card group'],
            'board_ids' => [$free->id, $moving->id],
        ])->assertOk();

        $this->assertSame($target->id, $free->fresh()->board_group_id);
        $this->assertSame($target->id, $moving->fresh()->board_group_id);
        $this->assertNull($leaving->fresh()->board_group_id);
        $this->assertSame('카드 그룹', $target->fresh()->name['ko']);

        // 그룹 역할: 들어온 두 게시판의 키 전부에 붙고, 빠진 게시판과 옮겨 간 게시판의 옛 그룹 역할은 떨어진다
        $this->assertSame($this->keyCount($free), $this->linkedKeys($target, $free));
        $this->assertSame($this->keyCount($moving), $this->linkedKeys($target, $moving));
        $this->assertSame(0, $this->linkedKeys($target, $leaving));
        $this->assertSame(0, $this->linkedKeys($other, $moving));

        // 게시판마다 「소속 그룹 변경」 활동 로그, 제한 그룹 출입이라 게시판마다 읽기 범위 알림(SEO·사이트맵)
        $this->assertSame($logsBefore + 3, DB::table('activity_logs')->where('action', 'board.group_change')->count());
        sort($this->readChanged);
        $this->assertSame(['gr941-card-free', 'gr941-card-leaving', 'gr941-card-moving'], $this->readChanged);

        // 재진입 — 상세가 지금 소속을 board_ids 로 돌려준다
        $ids = $this->actingAs($admin)->getJson(self::BASE."/{$target->id}")->assertOk()->json('data.board_ids');
        sort($ids);
        $expected = [(int) $free->id, (int) $moving->id];
        sort($expected);
        $this->assertSame($expected, $ids);
    }

    /**
     * 새 그룹은 생성과 편입이 한 번에 된다. 편입이 막히면(S14) 그룹도, 그룹 관리자 역할도 만들지 않는다.
     *
     * @scenario surface=group_boards_card
     *
     * @effects group_boards_card_create_atomic
     *
     * @return void 반환값 없음
     */
    public function test_create_with_boards_is_atomic(): void
    {
        $admin = $this->makeSuperAdmin();
        $board = $this->makeBoard('gr941-card-new');
        $qna = $this->makeBoard('gr941-card-qna');
        $this->blockBoard('gr941-card-qna');

        // 막힘 — 제한 그룹에 문의 게시판을 넣으려 하면 422 이고 아무것도 남지 않는다
        $this->actingAs($admin)->postJson(self::BASE, [
            'slug' => 'gr941-card-fail',
            'name' => ['ko' => '실패 그룹', 'en' => 'Failed group'],
            'use_access_restriction' => true,
            'board_ids' => [$board->id, $qna->id],
        ])->assertStatus(422)->assertJsonValidationErrors(['board_ids']);

        $this->assertSame(0, BoardGroup::where('slug', 'gr941-card-fail')->count());
        $this->assertSame(0, Role::where('identifier', 'sirsoft-board.groups.gr941-card-fail.admin')->count());
        $this->assertNull($board->fresh()->board_group_id);
        $this->assertNull($qna->fresh()->board_group_id);

        // 성공 — 같은 요청에서 문의 게시판을 빼면 그룹이 생기고 게시판이 들어가며 역할이 붙는다
        $id = $this->actingAs($admin)->postJson(self::BASE, [
            'slug' => 'gr941-card-ok',
            'name' => ['ko' => '새 그룹', 'en' => 'New group'],
            'use_access_restriction' => true,
            'board_ids' => [$board->id],
        ])->assertCreated()->json('data.id');

        $group = BoardGroup::findOrFail($id);
        $this->assertSame($group->id, $board->fresh()->board_group_id);
        $this->assertSame($this->keyCount($board), $this->linkedKeys($group, $board));
    }

    /**
     * 권한 상한(S17) — 고른 게시판 중 하나라도 21개 키를 전체 범위로 갖지 못하면 403 과 그 게시판 이름을 돌려주고,
     * 앞서 편입된 게시판과 그룹 정보 수정까지 모두 되돌린다(부분 반영 없음).
     *
     * @scenario surface=group_boards_card
     *
     * @effects group_boards_card_escalation_blocks_whole_save
     *
     * @return void 반환값 없음
     */
    public function test_partial_actor_is_blocked_for_the_whole_save(): void
    {
        $group = $this->makeGroup('gr941-card-esc');
        $held = $this->makeBoard('gr941-card-held');
        $unheld = $this->makeBoard('gr941-card-unheld', ['name' => ['ko' => '못가진게시판', 'en' => 'Unheld board']]);

        $role = Role::create(['identifier' => 'gr941_card_partial', 'name' => ['ko' => '부분 관리자', 'en' => 'Partial admin'], 'is_active' => true]);
        foreach (['sirsoft-board.board_groups.read', 'sirsoft-board.board_groups.update'] as $identifier) {
            $permission = Permission::firstOrCreate(['identifier' => $identifier], ['name' => ['ko' => $identifier, 'en' => $identifier], 'type' => 'admin']);
            $role->permissions()->syncWithoutDetaching([$permission->id => ['scope_type' => null]]);
        }
        // 첫 게시판의 키는 전부, 둘째 게시판의 키는 일부만 준다
        foreach (Permission::where('identifier', 'like', 'sirsoft-board.gr941-card-held.%')->pluck('id') as $id) {
            $role->permissions()->syncWithoutDetaching([$id => ['scope_type' => null]]);
        }
        $role->permissions()->syncWithoutDetaching([Permission::where('identifier', 'sirsoft-board.gr941-card-unheld.posts.read')->value('id')]);
        $actor = User::factory()->create();
        $actor->roles()->attach($role->id);

        $response = $this->actingAs($actor)->putJson(self::BASE."/{$group->id}", [
            'name' => ['ko' => '바뀌면 안 됨', 'en' => 'Must not change'],
            'board_ids' => [$held->id, $unheld->id],
        ])->assertStatus(403);

        $this->assertStringContainsString($unheld->fresh()->getLocalizedName(), (string) $response->json('message'));
        $this->assertNull($held->fresh()->board_group_id);
        $this->assertNull($unheld->fresh()->board_group_id);
        $this->assertSame(0, $this->linkedKeys($group, $held));
        $this->assertSame('gr941-card-esc 그룹', $group->fresh()->name['ko']);
    }

    /**
     * S14 — 접근 제한 그룹에 넣을 수 없는 게시판(이커머스 문의 게시판 등)을 고르면 다른 확장이 돌려준 사유로 422 다.
     * 같은 저장에서 그 게시판을 빼면서 제한을 켜는 것은 된다(뺀 게시판은 검사하지 않는다).
     *
     * @scenario surface=group_boards_card
     *
     * @effects group_boards_card_restriction_block_422
     *
     * @return void 반환값 없음
     */
    public function test_restriction_block_reason_applies_to_card(): void
    {
        $admin = $this->makeSuperAdmin();
        $this->superAdminForGroups = $admin;
        $restricted = $this->makeGroup('gr941-card-r', ['use_access_restriction' => true]);
        $open = $this->makeGroup('gr941-card-o');
        $qna = $this->putBoardInGroup($this->makeBoard('gr941-card-qna2'), $open);
        $this->blockBoard('gr941-card-qna2');

        $this->actingAs($admin)->putJson(self::BASE."/{$restricted->id}", [
            'board_ids' => [$qna->id],
        ])->assertStatus(422)->assertJsonPath('errors.board_ids.0', '문의 게시판은 제한 그룹에 넣을 수 없음');
        $this->assertSame($open->id, $qna->fresh()->board_group_id);

        // 제한을 켜면서 문의 게시판을 빼는 저장은 통과한다
        $this->actingAs($admin)->putJson(self::BASE."/{$open->id}", [
            'use_access_restriction' => true,
            'board_ids' => [],
        ])->assertOk();
        $this->assertNull($qna->fresh()->board_group_id);
        $this->assertTrue((bool) $open->fresh()->use_access_restriction);

        // 제한을 끄면서 넣는 저장도 통과한다(제한 없는 그룹 기준으로 판정)
        $this->actingAs($admin)->putJson(self::BASE."/{$restricted->id}", [
            'use_access_restriction' => false,
            'board_ids' => [$qna->id],
        ])->assertOk();
        $this->assertSame($restricted->id, $qna->fresh()->board_group_id);
    }

    /**
     * D3 — 그룹 관리자는 소속 게시판을 바꾸지 못한다: 수정 API 에 board_ids 를 실으면 403 이고, 상세·폼 메타의
     * can_change_boards 가 false 이며 선택지(다른 그룹 구성)를 받지 않는다.
     *
     * @scenario surface=group_boards_card
     *
     * @effects group_boards_card_group_admin_blocked
     *
     * @return void 반환값 없음
     */
    public function test_group_admin_cannot_change_group_boards(): void
    {
        foreach (['sirsoft-board.boards.read', 'sirsoft-board.boards.update', 'sirsoft-board.board_groups.read'] as $identifier) {
            Permission::updateOrCreate(['identifier' => $identifier], ['name' => ['ko' => $identifier, 'en' => $identifier], 'type' => 'admin', 'resource_route_key' => str_contains($identifier, 'board_groups') ? 'board_group' : 'board', 'owner_key' => 'created_by']);
        }
        $group = $this->makeGroup('gr941-card-ga');
        $mine = $this->putBoardInGroup($this->makeBoard('gr941-card-ga-board'), $group);
        $outside = $this->makeBoard('gr941-card-ga-out');

        $groupAdmin = $this->makeMember();
        $this->actingAs($this->superAdminForGroups);
        app(BoardGroupService::class)->saveAdmins($group, [$groupAdmin->uuid]);
        BoardGroupAccess::flush();
        $groupAdmin = $groupAdmin->fresh();
        $this->app['auth']->forgetGuards();

        $this->actingAs($groupAdmin)->putJson(self::BASE."/{$group->id}", [
            'board_ids' => [$mine->id, $outside->id],
        ])->assertStatus(403);
        $this->assertNull($outside->fresh()->board_group_id);
        $this->assertSame($group->id, $mine->fresh()->board_group_id);

        // 빼기(그룹 없음으로)는 권한 상한(S17)을 보지 않는다 — 막는 것은 D3 능력 판정뿐이므로 따로 잠근다
        // (제한 그룹에서 게시판을 빼면 더 많은 사람에게 보이게 된다)
        $this->actingAs($groupAdmin)->putJson(self::BASE."/{$group->id}", [
            'board_ids' => [],
        ])->assertStatus(403);
        $this->assertSame($group->id, $mine->fresh()->board_group_id);

        $this->actingAs($groupAdmin)->getJson(self::BASE."/{$group->id}")
            ->assertOk()
            ->assertJsonPath('data.abilities.can_change_boards', false);
        $meta = $this->actingAs($groupAdmin)->getJson(self::BASE.'/form-data')->assertOk();
        $meta->assertJsonPath('data.abilities.can_change_boards', false);
        $this->assertSame([], $meta->json('data.board_options'));
        // 회원 조회 권한이 없으면 화면이 명단 회원 칸에 까닭을 보일 수 있게 알린다
        $meta->assertJsonPath('data.abilities.can_search_users', false);
        $usersRead = Permission::updateOrCreate(['identifier' => 'core.users.read'], ['name' => ['ko' => '회원 조회', 'en' => 'View users'], 'type' => 'admin']);
        $groupAdmin->roles()->first()->permissions()->syncWithoutDetaching([$usersRead->id]);
        $this->actingAs($groupAdmin->fresh())->getJson(self::BASE.'/form-data')
            ->assertJsonPath('data.abilities.can_search_users', true);

        // 전체 권한 관리자는 선택지(지금 소속 그룹 이름 포함)를 받는다
        $options = collect($this->actingAs($this->superAdminForGroups)->getJson(self::BASE.'/form-data')->assertOk()->json('data.board_options'));
        $this->assertSame($group->id, $options->firstWhere('slug', 'gr941-card-ga-board')['board_group_id']);
        $this->assertNotNull($options->firstWhere('slug', 'gr941-card-ga-board')['group_name']);
        $this->assertNull($options->firstWhere('slug', 'gr941-card-ga-out')['board_group_id']);
    }

    /**
     * 폼 메타 `mode=edit` 은 새 그룹 기본값을 싣지 않는다 — 수정 화면이 메타를 다시 받아도 폼을 덮지 않는다(부채 D23).
     * mode 가 없거나 create 면 기본값을 싣고, 그 밖의 값은 422 다.
     *
     * @scenario surface=group_boards_card
     *
     * @effects group_boards_card_group_admin_blocked
     *
     * @return void 반환값 없음
     */
    public function test_form_data_omits_defaults_in_edit_mode(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->assertSame('', $this->actingAs($admin)->getJson(self::BASE.'/form-data')->assertOk()->json('data.defaults.slug'));
        $this->assertSame('', $this->actingAs($admin)->getJson(self::BASE.'/form-data?mode=create')->assertOk()->json('data.defaults.slug'));

        $edit = $this->actingAs($admin)->getJson(self::BASE.'/form-data?mode=edit')->assertOk();
        $this->assertNull($edit->json('data.defaults'));
        $this->assertIsArray($edit->json('data.roles'), '수정 화면도 역할 선택지는 받는다');

        $this->actingAs($admin)->getJson(self::BASE.'/form-data?mode=other')->assertStatus(422);
    }

    /**
     * D3 — 「본인만」 범위로 그룹 수정 권한을 가진 액터는 자기 그룹 정보를 고칠 수 있지만, 소속 게시판을 바꾸는 저장은 403 이다.
     * 지금 소속과 같은 목록을 다시 보내는 것은 변경이 아니라 통과한다. 새 그룹에 게시판을 싣는 것도 같은 판정이다.
     *
     * @scenario surface=group_boards_card
     *
     * @effects group_boards_card_group_admin_blocked
     *
     * @return void 반환값 없음
     */
    public function test_self_scope_updater_is_blocked_only_when_boards_change(): void
    {
        $group = $this->makeGroup('gr941-card-self');
        $board = $this->putBoardInGroup($this->makeBoard('gr941-card-self-board'), $group);
        $other = $this->makeBoard('gr941-card-self-other');

        $role = Role::create(['identifier' => 'gr941_card_self', 'name' => ['ko' => '본인 범위', 'en' => 'Self scope'], 'is_active' => true]);
        foreach (['sirsoft-board.board_groups.read', 'sirsoft-board.board_groups.update', 'sirsoft-board.board_groups.create'] as $identifier) {
            $permission = Permission::updateOrCreate(['identifier' => $identifier], ['name' => ['ko' => $identifier, 'en' => $identifier], 'type' => 'admin', 'resource_route_key' => 'board_group', 'owner_key' => 'created_by']);
            $permission->forceFill(['resource_route_key' => 'board_group', 'owner_key' => 'created_by'])->save();
            $role->permissions()->syncWithoutDetaching([$permission->id => ['scope_type' => 'self']]);
        }
        $actor = User::factory()->create();
        $actor->roles()->attach($role->id);
        $group->forceFill(['created_by' => $actor->id])->save();

        $this->actingAs($actor)->putJson(self::BASE."/{$group->id}", [
            'name' => ['ko' => '내 그룹', 'en' => 'My group'],
            'board_ids' => [$board->id],
        ])->assertOk();
        $this->assertSame('내 그룹', $group->fresh()->name['ko']);

        $this->actingAs($actor)->putJson(self::BASE."/{$group->id}", [
            'board_ids' => [$board->id, $other->id],
        ])->assertStatus(403);
        $this->assertNull($other->fresh()->board_group_id);

        // 빼기는 권한 상한(S17)을 보지 않는다 — 라우트 권한을 통과하는 이 액터를 막는 것은 D3 능력 판정뿐이다
        $this->actingAs($actor)->putJson(self::BASE."/{$group->id}", [
            'board_ids' => [],
        ])->assertStatus(403);
        $this->assertSame($group->id, $board->fresh()->board_group_id);

        $this->actingAs($actor)->postJson(self::BASE, [
            'slug' => 'gr941-card-self-new',
            'name' => ['ko' => '새 그룹', 'en' => 'New group'],
            'board_ids' => [$other->id],
        ])->assertStatus(403);
        $this->assertSame(0, BoardGroup::where('slug', 'gr941-card-self-new')->count());
    }

    /**
     * 글 포함 복사로 채워지는 중인 게시판은 그룹 화면에서도 소속을 바꾸지 못한다(409) — 넣기·빼기·그룹 삭제(해제·옮기기).
     * 정보 수정도 함께 되돌린다. 소속이 그대로인 저장은 되고, 복사가 끝나면 다시 된다.
     *
     * @scenario surface=group_boards_card
     *
     * @effects group_boards_locked_while_copying
     *
     * @return void 반환값 없음
     */
    public function test_copying_board_keeps_its_group_until_copy_finishes(): void
    {
        $admin = $this->makeSuperAdmin();
        $this->superAdminForGroups = $admin;
        $group = $this->makeGroup('gr941-card-copy');
        $other = $this->makeGroup('gr941-card-copy-b');
        $inside = $this->putBoardInGroup($this->makeBoard('gr941-card-copy-in'), $group);
        $outside = $this->makeBoard('gr941-card-copy-out');
        $jobs = collect([$inside, $outside])->map(fn (Board $board) => BoardCopyJob::create([
            'source_board_slug' => 'gr941-card-copy-src', 'target_board_id' => $board->id, 'target_board_slug' => $board->slug,
            'status' => BoardCopyJob::STATUS_RUNNING, 'heartbeat_at' => now(),
        ]));
        $this->actingAs($admin)->withHeader('Accept-Language', 'ko');
        $url = self::BASE."/{$group->id}";

        foreach ([[[], $inside], [[$inside->id, $outside->id], $outside]] as [$boardIds, $blocked]) {
            $response = $this->putJson($url, ['name' => ['ko' => '바뀌면 안 됨', 'en' => 'Must not change'], 'board_ids' => $boardIds])->assertStatus(409);
            $this->assertSame(__('sirsoft-board::messages.board_group.board_copy_in_progress', ['board' => $blocked->getLocalizedName()], 'ko'), $response->json('message'));
        }
        $this->postJson(self::BASE, ['slug' => 'gr941-card-copy-new', 'name' => ['ko' => '새 그룹', 'en' => 'New'], 'board_ids' => [$outside->id]])->assertStatus(409);
        $this->assertDatabaseMissing('board_groups', ['slug' => 'gr941-card-copy-new']);
        $this->deleteJson($url, ['boards_action' => 'release'])->assertStatus(409);
        $this->deleteJson($url, ['boards_action' => 'move', 'target_group_id' => $other->id])->assertStatus(409);

        $this->assertSame([$group->id, null], [$inside->fresh()->board_group_id, $outside->fresh()->board_group_id]);
        $this->assertSame('gr941-card-copy 그룹', $group->fresh()->name['ko']);
        $this->assertSame($this->keyCount($inside), $this->linkedKeys($group, $inside), '그룹 관리자 연결도 그대로다');

        $this->putJson($url, ['board_ids' => [$inside->id]])->assertOk();

        $jobs->each->update(['status' => BoardCopyJob::STATUS_COMPLETED]);
        $this->putJson($url, ['board_ids' => [$outside->id]])->assertOk();
        $this->assertSame([null, $group->id], [$inside->fresh()->board_group_id, $outside->fresh()->board_group_id]);
        $this->deleteJson($url, ['boards_action' => 'release'])->assertOk();
    }

    /**
     * 다른 확장의 차단(S14)을 흉내 낸다 — 이 slug 의 게시판이 대상에 있으면 사유를 돌려준다.
     *
     * @param  string  $slug  막을 게시판 slug
     * @return void 반환값 없음
     */
    private function blockBoard(string $slug): void
    {
        HookManager::addFilter('sirsoft-board.group.filter_restriction_block_reason', function ($reason, $boards) use ($slug) {
            foreach ($boards as $board) {
                if ($board->slug === $slug) {
                    return ['code' => 'test_block', 'label' => '문의 게시판은 제한 그룹에 넣을 수 없음'];
                }
            }

            return $reason;
        });
    }

    /**
     * 게시판 권한 키 수.
     *
     * @param  Board  $board  게시판
     * @return int 키 수
     */
    private function keyCount(Board $board): int
    {
        return Permission::where('identifier', 'like', "sirsoft-board.{$board->slug}.%")->count();
    }

    /**
     * 그룹 관리자 역할이 이 게시판 키에 붙은 수.
     *
     * @param  BoardGroup  $group  그룹
     * @param  Board  $board  게시판
     * @return int 붙은 키 수
     */
    private function linkedKeys(BoardGroup $group, Board $board): int
    {
        $role = Role::where('identifier', $group->adminRoleIdentifier())->first();

        return $role === null ? 0 : $role->permissions()->where('identifier', 'like', "sirsoft-board.{$board->slug}.%")->count();
    }
}
