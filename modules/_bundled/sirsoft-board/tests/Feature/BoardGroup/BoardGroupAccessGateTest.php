<?php

namespace Modules\Sirsoft\Board\Tests\Feature\BoardGroup;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Models\Role;
use App\Models\User;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Modules\Sirsoft\Board\Support\BoardGroupAccess;
use Modules\Sirsoft\Board\Support\BoardReadGate;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 그룹 접근 판정 — D1 진리표.
 *
 * 그룹 명단과 게시판 권한은 AND 다. 명단 회원·명단 역할만 통과하고, 비회원은 제한 그룹을 통과하지 못하며(S2),
 * 사용 안 함 그룹도 제한은 유지된다(S3). 최고 관리자·그룹 관리자·게시판 관리자는 명단과 무관하게 통과한다.
 * 빈 명단(S13)이면 관리자만 통과한다. 판정은 게이트 함수와 실제 HTTP(글 목록 API) 양쪽으로 고정한다.
 */
class BoardGroupAccessGateTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    private Board $board;

    private BoardGroup $group;

    private User $listed;

    private User $outsider;

    private Role $listedRole;

    /**
     * 테스트 환경 설정
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->createDefaultRoles();

        $this->board = $this->makeBoard('gr941-gate-vip');
        $this->listed = $this->makeMember();
        $this->outsider = $this->makeMember();
        $this->listedRole = Role::create(['identifier' => 'gr941_gate_role', 'name' => ['ko' => '명단 역할', 'en' => 'Listed role'], 'is_active' => true]);

        $this->group = $this->makeGroup('gr941-gate', [
            'use_access_restriction' => true,
            'access_user_uuids' => [$this->listed->uuid],
            'access_role_ids' => [$this->listedRole->id],
        ]);
        $this->board = $this->putBoardInGroup($this->board, $this->group);
    }

    /**
     * 명단 회원은 보고, 명단 밖 회원·비회원은 못 본다 (게이트 함수).
     *
     * @scenario subject=listed_user, access=allowed
     *
     * @effects d1_and_gate
     *
     * @return void 반환값 없음
     */
    public function test_restricted_group_allows_only_listed_subjects(): void
    {
        $this->assertTrue(BoardReadGate::canRead($this->board, $this->listed));
        $this->assertFalse(BoardReadGate::canRead($this->board, $this->outsider));
        $this->assertFalse(BoardReadGate::canRead($this->board, null));
        $this->assertFalse(BoardReadGate::guestCanRead($this->board));
    }

    /**
     * 명단 역할을 가진 회원은 통과하고, 역할이 비활성이면 통과하지 못한다.
     *
     * @scenario subject=listed_role, access=allowed
     *
     * @effects d1_and_gate
     *
     * @return void 반환값 없음
     */
    public function test_listed_role_passes_only_while_active(): void
    {
        $member = $this->makeMember();
        $member->roles()->attach($this->listedRole->id);
        BoardGroupAccess::flush();

        $this->assertTrue(BoardReadGate::canRead($this->board, $member->fresh()));

        $this->listedRole->update(['is_active' => false]);
        BoardGroupAccess::flush();

        $this->assertFalse(BoardReadGate::canRead($this->board, $member->fresh()));
    }

    /**
     * D1 AND — 명단에 들어도 게시판 읽기 권한이 없으면 못 본다.
     *
     * @scenario subject=listed_user, access=denied
     *
     * @effects d1_and_gate
     *
     * @return void 반환값 없음
     */
    public function test_listed_member_without_board_permission_is_denied(): void
    {
        $plain = User::factory()->create();
        app(BoardGroupService::class)->saveAccess($this->group, [$this->listed->uuid, $plain->uuid], [$this->listedRole->id]);

        // user 역할이 없어 posts.read 가 없다
        $this->assertFalse(BoardReadGate::canRead($this->board, $plain->fresh()));
    }

    /**
     * 최고 관리자·그룹 관리자·게시판 관리자는 명단과 무관하게 본다.
     *
     * @scenario subject=admin, access=allowed
     *
     * @effects d1_and_gate
     *
     * @return void 반환값 없음
     */
    public function test_admins_bypass_the_list(): void
    {
        $this->assertTrue(BoardReadGate::canRead($this->board, $this->makeSuperAdmin()));

        $groupAdmin = $this->makeMember();
        $this->actingAs($this->superAdminForGroups);
        app(BoardGroupService::class)->saveAdmins($this->group, [$groupAdmin->uuid]);
        BoardGroupAccess::flush();
        $this->assertTrue(BoardReadGate::canRead($this->board, $groupAdmin->fresh()));

        $manager = $this->makeMember();
        $managerRole = Role::firstOrCreate(
            ['identifier' => "sirsoft-board.{$this->board->slug}.manager"],
            ['name' => ['ko' => '게시판 관리자', 'en' => 'Board manager'], 'is_active' => true]
        );
        $manager->roles()->attach($managerRole->id);
        BoardGroupAccess::flush();
        $this->assertTrue(BoardReadGate::canRead($this->board, $manager->fresh()));
    }

    /**
     * 게시판 스텝 역할을 가진 회원은 명단 밖이어도 제한 그룹 게시판을 본다(D1 — 그누보드5 와 같음).
     *
     * @scenario subject=board_step, access=allowed
     *
     * @effects d1_and_gate
     *
     * @return void 반환값 없음
     */
    public function test_board_step_bypasses_the_list(): void
    {
        $step = $this->makeMember();
        $this->assertFalse(BoardReadGate::canRead($this->board, $step), '스텝 역할을 받기 전에는 명단 밖 회원이다');

        $stepRole = Role::firstOrCreate(
            ['identifier' => "sirsoft-board.{$this->board->slug}.step"],
            ['name' => ['ko' => '게시판 스텝', 'en' => 'Board step'], 'is_active' => true]
        );
        $step->roles()->attach($stepRole->id);
        BoardGroupAccess::flush();

        $this->assertTrue(BoardReadGate::canRead($this->board, $step->fresh()));
    }

    /**
     * 진리표 칸: 제한 꺼짐 × 게시판 읽기 권한 없음 → 못 본다. 그룹은 읽기 권한을 새로 주지 않는다.
     *
     * @scenario subject=outsider, access=denied
     *
     * @effects d1_and_gate
     *
     * @return void 반환값 없음
     */
    public function test_unrestricted_group_does_not_grant_read_without_permission(): void
    {
        $open = $this->makeGroup('gr941-gate-open');
        $board = $this->putBoardInGroup($this->makeBoard('gr941-gate-open-board', [], false), $open);
        $noRead = User::factory()->create();

        $this->assertFalse((bool) $open->use_access_restriction);
        $this->assertFalse(BoardReadGate::canRead($board, $noRead), 'user 역할이 없어 posts.read 가 없다');
        $this->assertTrue(BoardReadGate::canRead($board, $this->outsider), '대조군 — posts.read 가 있는 회원은 본다');
        // 시험 도우미 계약 — makeBoard(guestRead: false) 는 기본 권한이 준 비회원 읽기를 실제로 걷는다
        $this->assertFalse(BoardReadGate::canRead($board, null), 'makeBoard(guestRead: false) 인데 비회원이 읽는다');
        $this->getJson("/api/modules/sirsoft-board/boards/{$board->slug}/posts")->assertStatus(401);

        $this->actingAs($noRead)->getJson("/api/modules/sirsoft-board/boards/{$board->slug}/posts")->assertStatus(403);
    }

    /**
     * 사용 안 함 그룹도 제한은 그대로 걸린다(S3). 제한을 끄면 게시판 권한만으로 판정한다.
     *
     * @scenario subject=outsider, access=denied
     *
     * @effects inactive_group_keeps_restriction
     *
     * @return void 반환값 없음
     */
    public function test_inactive_group_keeps_restriction_and_unrestricted_group_is_open(): void
    {
        $this->group->update(['is_active' => false]);
        BoardGroupAccess::flush();
        $this->assertFalse(BoardReadGate::canRead($this->board, $this->outsider));

        $this->group->update(['is_active' => true, 'use_access_restriction' => false]);
        BoardGroupAccess::flush();
        $this->assertTrue(BoardReadGate::canRead($this->board, $this->outsider));
        $this->assertTrue(BoardReadGate::guestCanRead($this->board));
    }

    /**
     * 빈 명단(S13)이면 관리자만 본다.
     *
     * @scenario subject=admin, access=allowed
     *
     * @effects empty_list_admins_only
     *
     * @return void 반환값 없음
     */
    public function test_empty_list_lets_only_admins_in(): void
    {
        app(BoardGroupService::class)->saveAccess($this->group, [], []);

        $this->assertFalse(BoardReadGate::canRead($this->board, $this->listed->fresh()));
        $this->assertTrue(BoardReadGate::canRead($this->board, $this->makeSuperAdmin()));
    }

    /**
     * 실제 글 목록 API — 비회원 401, 명단 밖 회원 403, 명단 회원 200.
     *
     * @scenario subject=outsider, access=denied
     *
     * @effects single_board_paths_gated
     *
     * @return void 반환값 없음
     */
    public function test_post_list_api_enforces_the_group_gate(): void
    {
        $url = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts";

        $this->getJson($url)->assertStatus(401);
        $this->actingAs($this->outsider)->getJson($url)->assertStatus(403);
        $this->actingAs($this->listed)->getJson($url)->assertOk();
    }
}
