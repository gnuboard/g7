<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Admin;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Extension\Helpers\IdentityPolicySyncHelper;
use App\Listeners\Identity\EnforceIdentityPolicyListener;
use App\Models\IdentityPolicy;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Module;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostRelocation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * 글 이동·복사의 권한·본인인증·입력 검증 (관리자 화면)
 */
#[Group('board')]
class AdminPostRelocatePermissionTest extends BoardTestCase
{
    use BuildsPostRelocation;

    /**
     * 두 게시판과 관리자를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareRelocation();
    }

    /**
     * 본인인증 동적 구독을 되돌립니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        IdentityPolicy::where('key', 'sirsoft-board.post.relocate')->update(['enabled' => false]);
        EnforceIdentityPolicyListener::resetDynamicSubscriptions();
        parent::tearDown();
    }

    /**
     * 이 글이 원 게시판에 그대로 있는지 단언합니다.
     *
     * @param  int  $id  게시글 ID
     * @return void 반환값 없음
     */
    private function assertUntouched(int $id): void
    {
        $this->assertSame($this->board->id, (int) DB::table('board_posts')->where('id', $id)->value('board_id'));
        $this->assertSame(0, DB::table('board_posts')->where('board_id', $this->target->id)->count());
    }

    /**
     * 원 게시판 관리 권한이 없거나 대상 가운데 하나라도 권한이 없으면 전부 거절한다.
     *
     * @scenario case=permission
     *
     * @effects relocate_requires_manage_on_both_boards
     *
     * @return void 반환값 없음
     */
    public function test_requires_manage_permission_on_every_board(): void
    {
        $id = $this->createTestPost();
        $hidden = $this->relocationBoard($this->board->slug.'-hidden');
        // 시험 도우미의 관리자는 같은 admin 역할을 나눠 쓴다 — 대상 게시판 권한만 가진 역할을 따로 만든다
        $targetOnly = $this->createUser();
        $role = Role::create(['identifier' => 'relocate_target_only', 'name' => ['ko' => '대상만', 'en' => 'Target only'], 'is_active' => true]);
        $role->permissions()->sync(Permission::where('identifier', "sirsoft-board.{$this->target->slug}.admin.manage")->pluck('id'));
        $targetOnly->roles()->sync([$role->id]);

        $this->relocate('move', [$id], null, $targetOnly)->assertForbidden();
        $this->relocate('copy', [$id], [['board_id' => $this->target->id], ['board_id' => $hidden->id]])->assertForbidden();
        $this->relocatePreflight('copy', [$id], [$this->target->id, $hidden->id])->assertForbidden();
        $this->relocate('move', [$id], [['board_id' => 99999999]])->assertForbidden();
        $this->target->update(['is_active' => false]);
        $this->relocate('move', [$id])->assertForbidden();
        $this->assertUntouched($id);
    }

    /**
     * 대상 목록에는 관리 권한이 있는 활성 게시판만 나오고 원 게시판은 빠진다.
     *
     * @scenario case=target_list
     *
     * @effects relocate_targets_hide_unmanaged_boards
     *
     * @return void 반환값 없음
     */
    public function test_targets_list_only_managed_boards(): void
    {
        $this->relocationBoard($this->board->slug.'-hidden');

        $response = $this->actingAs($this->mover)->getJson($this->relocateUrl('relocate-targets'))->assertOk();

        $this->assertSame([$this->target->slug], array_column($response->json('data.boards'), 'slug'));
        $this->assertStringNotContainsString($this->board->slug.'-hidden', $response->getContent());
    }

    /**
     * 본인인증 정책을 켜면 428 이고 아무 글도 바뀌지 않는다.
     *
     * @scenario case=identity_policy
     *
     * @effects relocate_returns_428_when_identity_policy_enabled
     *
     * @return void 반환값 없음
     */
    public function test_identity_policy_blocks_before_any_change(): void
    {
        $id = $this->createTestPost();
        $helper = app(IdentityPolicySyncHelper::class);
        foreach ((new Module)->getIdentityPolicies() as $policy) {
            $helper->syncPolicy(['source_type' => 'module', 'source_identifier' => 'sirsoft-board'] + $policy);
        }
        IdentityPolicy::where('key', 'sirsoft-board.post.relocate')->update(['enabled' => true]);
        EnforceIdentityPolicyListener::syncDynamicHookSubscriptions();

        $this->relocate('move', [$id])->assertStatus(428)->assertJsonPath('verification.policy_key', 'sirsoft-board.post.relocate');
        $this->assertUntouched($id);
    }

    /**
     * 잘못된 입력은 422 다.
     *
     * @scenario case=invalid_input
     *
     * @effects relocate_validates_input
     *
     * @param  array<string, mixed>  $input  요청 값 (`target` 은 대상 게시판 번호, `self` 는 원 게시판 번호로 바꾼다)
     * @param  string  $field  오류가 실리는 칸
     * @return void 반환값 없음
     */
    #[DataProvider('invalidInputs')]
    public function test_rejects_invalid_input(array $input, string $field): void
    {
        $id = $this->createTestPost();
        array_walk_recursive($input, function (&$value): void {
            $value = match ($value) {
                'target' => $this->target->id,
                'self' => $this->board->id,
                default => $value,
            };
        });

        $this->actingAs($this->mover)->postJson($this->relocateUrl('relocate'), $input + ['action' => 'move', 'ids' => [$id], 'targets' => [['board_id' => $this->target->id]]])
            ->assertStatus(422)->assertJsonValidationErrors($field);
        $this->assertUntouched($id);
    }

    /**
     * 잘못된 입력 목록.
     *
     * @return array<string, array{0: array<string, mixed>, 1: string}> 이름 => [입력, 오류 칸]
     */
    public static function invalidInputs(): array
    {
        $boards = fn (int $count) => array_map(fn (int $i) => ['board_id' => $i], range(1, $count));

        return [
            '처리 종류 없음' => [['action' => 'delete'], 'action'],
            '글 101개' => [['ids' => range(1, 101)], 'ids'],
            '글 중복' => [['ids' => [1, 1]], 'ids.0'],
            '대상 없음' => [['targets' => []], 'targets'],
            '이동에 대상 둘' => [['targets' => $boards(2)], 'targets'],
            '복사에 대상 여섯' => [['action' => 'copy', 'targets' => $boards(6)], 'targets'],
            '같은 대상 두 번' => [['action' => 'copy', 'targets' => [['board_id' => 'target'], ['board_id' => 'target']]], 'targets.0.board_id'],
            '원 게시판이 대상' => [['targets' => [['board_id' => 'self']]], 'targets.0.board_id'],
            '없는 분류' => [['targets' => [['board_id' => 'target', 'missing_category' => '없는 분류']]], 'targets.0.missing_category'],
        ];
    }
}
