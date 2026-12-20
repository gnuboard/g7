<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Inquiry;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Models\BoardType;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Modules\Sirsoft\Board\Services\BoardPermissionService;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 상품 문의 게시판을 접근 제한 그룹에 넣지 못하게 막는다(게시판 그룹 S14, 계획 4-I).
 *
 * 상품 화면의 문의 목록은 게시판 접근 명단을 거치지 않으므로, 설정 `inquiry.board_slug` 게시판이 제한 그룹에 들어가면
 * 명단 밖 사람에게 문의가 보인다. 이커머스의 실제 `ProductInquiryBoardListener`(모듈 리스너 등록 경로)가
 * 게시판 훅 `sirsoft-board.group.filter_restriction_block_reason` 에 사유를 돌려주고, 게시판 API 가 422 로 막는다.
 */
class InquiryBoardGroupRestrictionTest extends ModuleTestCase
{
    /**
     * 게시판 모듈을 함께 띄운다 — 그룹·게시판 API 는 게시판 모듈 것이다.
     *
     * @var array<int, string>
     */
    protected array $requiredExtensions = [
        'modules/sirsoft-board',
    ];

    private const INQUIRY_SLUG = 'gr941-ecom-qna';

    private User $admin;

    private Board $inquiryBoard;

    /**
     * 테스트 환경 설정
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->registerBoardApiRoutes();
        $this->admin = $this->makeBoardAdmin();
        $this->inquiryBoard = $this->makeBoard(self::INQUIRY_SLUG);
        app(EcommerceSettingsService::class)->setSetting('inquiry.board_slug', self::INQUIRY_SLUG);
    }

    /**
     * 문의 게시판을 제한 그룹에 넣으면 422 이고 이커머스 사유가 실린다. 소속은 그대로다.
     *
     * @scenario surface=group_membership
     *
     * @effects inquiry_board_restriction_blocked
     *
     * @return void 반환값 없음
     */
    public function test_inquiry_board_cannot_join_restricted_group(): void
    {
        $restricted = $this->makeGroup('gr941-ecom-vip', true);

        $response = $this->actingAs($this->admin)->putJson("/api/modules/sirsoft-board/admin/boards/{$this->inquiryBoard->id}", [
            'board_group_id' => $restricted->id,
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['board_group_id']);
        $this->assertStringContainsString(
            __('sirsoft-ecommerce::messages.product_inquiry.group_restriction_blocked'),
            json_encode($response->json('errors.board_group_id'), JSON_UNESCAPED_UNICODE)
        );
        $this->assertNull($this->inquiryBoard->fresh()->board_group_id);
    }

    /**
     * 제한 없는 그룹에는 넣을 수 있다(200).
     *
     * @scenario surface=group_membership
     *
     * @effects inquiry_board_restriction_blocked
     *
     * @return void 반환값 없음
     */
    public function test_inquiry_board_can_join_unrestricted_group(): void
    {
        $open = $this->makeGroup('gr941-ecom-open', false);

        $this->actingAs($this->admin)->putJson("/api/modules/sirsoft-board/admin/boards/{$this->inquiryBoard->id}", [
            'board_group_id' => $open->id,
        ])->assertOk();

        $this->assertSame($open->id, $this->inquiryBoard->fresh()->board_group_id);
    }

    /**
     * 문의 게시판이 든 그룹의 접근 제한을 켜면 422 이고 제한은 꺼진 채다. 다른 게시판만 든 그룹은 켜진다(대조군).
     *
     * @scenario surface=group_access_save
     *
     * @effects inquiry_board_restriction_blocked
     *
     * @return void 반환값 없음
     */
    public function test_enabling_restriction_on_group_with_inquiry_board_is_blocked(): void
    {
        $group = $this->makeGroup('gr941-ecom-grp', false);
        $this->actingAs($this->admin)->putJson("/api/modules/sirsoft-board/admin/boards/{$this->inquiryBoard->id}", ['board_group_id' => $group->id])->assertOk();

        $this->actingAs($this->admin)->putJson("/api/modules/sirsoft-board/admin/board-groups/{$group->id}/access", [
            'use_access_restriction' => true,
            'access_user_uuids' => [],
            'access_role_ids' => [],
        ])->assertStatus(422)->assertJsonValidationErrors(['use_access_restriction']);
        $this->assertFalse((bool) $group->fresh()->use_access_restriction);

        $other = $this->makeGroup('gr941-ecom-grp2', false);
        $plain = $this->makeBoard('gr941-ecom-plain');
        $this->actingAs($this->admin)->putJson("/api/modules/sirsoft-board/admin/boards/{$plain->id}", ['board_group_id' => $other->id])->assertOk();
        $this->actingAs($this->admin)->putJson("/api/modules/sirsoft-board/admin/board-groups/{$other->id}/access", [
            'use_access_restriction' => true,
            'access_user_uuids' => [],
            'access_role_ids' => [],
        ])->assertOk();
        $this->assertTrue((bool) $other->fresh()->use_access_restriction);
    }

    /**
     * 게시판 모듈 API 라우트를 코어 등록기와 같은 접두사·이름으로 붙입니다.
     *
     * 다른 모듈의 라우트는 확장 시험에서 자동 등록되지 않는다(이 클래스의 자기 모듈 라우트만 ModuleTestCase 가 붙인다) —
     * 게시판 시험 베이스(`sirsoft-board/tests/ModuleTestCase::registerModuleRoutes`)와 같은 방식으로 활성 사본을 붙인다.
     *
     * @return void 반환값 없음
     */
    private function registerBoardApiRoutes(): void
    {
        if (Route::has('api.modules.sirsoft-board.admin.boards.update')) {
            return;
        }

        Route::prefix('api/modules/sirsoft-board')
            ->name('api.modules.sirsoft-board.')
            ->middleware('api')
            ->group(base_path('modules/sirsoft-board/src/routes/api.php'));

        $this->rebuildRouteNameLookups();
    }

    /**
     * 게시판·그룹 관리 권한을 가진 최고 관리자를 만듭니다.
     *
     * 권한 미들웨어는 최고 관리자도 역할 부여로 판정한다 — 시험 DB 에는 설치 때 생기는 모듈 권한 행이 없어 여기서 붙인다.
     *
     * @return User 최고 관리자
     */
    private function makeBoardAdmin(): User
    {
        $role = Role::firstOrCreate(['identifier' => 'admin'], ['name' => ['ko' => '관리자', 'en' => 'Administrator']]);
        foreach (['boards.read', 'boards.create', 'boards.update', 'boards.delete', 'board_groups.read', 'board_groups.create', 'board_groups.update', 'board_groups.delete'] as $key) {
            $permission = Permission::firstOrCreate(
                ['identifier' => "sirsoft-board.{$key}"],
                ['name' => ['ko' => $key, 'en' => $key], 'type' => 'admin']
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $user = User::factory()->create();
        $user->roles()->attach($role->id);
        $user->forceFill(['is_super' => true])->save();

        return $user->fresh();
    }

    /**
     * 권한 행이 있는 게시판을 만듭니다 (그룹 역할 주입이 그 행에 붙는다).
     *
     * @param  string  $slug  게시판 slug
     * @return Board 게시판
     */
    private function makeBoard(string $slug): Board
    {
        BoardType::firstOrCreate(
            ['slug' => 'basic'],
            ['name' => ['ko' => '기본', 'en' => 'Basic'], 'is_active' => true, 'is_default' => true]
        );

        $board = Board::factory()->create(['slug' => $slug]);
        app(BoardPermissionService::class)->ensureBoardPermissions($board);

        return $board->refresh();
    }

    /**
     * 게시판 서비스로 그룹을 만듭니다 (그룹 관리자 역할 포함, 액터는 최고 관리자).
     *
     * @param  string  $slug  그룹 slug
     * @param  bool  $restricted  접근 제한 여부
     * @return BoardGroup 그룹
     */
    private function makeGroup(string $slug, bool $restricted): BoardGroup
    {
        Auth::setUser($this->admin);

        $group = app(BoardGroupService::class)->create([
            'slug' => $slug,
            'name' => ['ko' => $slug, 'en' => $slug],
            'use_access_restriction' => $restricted,
        ]);

        Auth::forgetUser();

        return $group->refresh();
    }
}
