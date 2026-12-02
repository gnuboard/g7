<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Dashboard;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 관리자 대시보드 최신글이 게시판별 관리 읽기 권한을 지키는지 검증합니다 (전수조사 ①).
 *
 * 수정 전 결함: `PostRepository::getRecentAcrossBoards()` 가 게시판별 권한을 **전혀 보지 않아**,
 * `dashboard.view` 만 가진 위임 관리자가 `admin.posts.read` 없는 게시판의 글 제목·작성자를
 * **비밀글까지** 보았다. 수정 후에는 관리 축(`sirsoft-board.{slug}.admin.posts.read`)으로 읽을 수
 * 있는 게시판의 글만 남는다.
 *
 * 권한 축은 대조군이 있어야 성립한다 — 권한을 준 게시판 글이 **보이는지**까지 함께 잰다.
 */
class DashboardRecentPostsPermissionTest extends ModuleTestCase
{
    /**
     * 대시보드 최신글 주소
     */
    private const ENDPOINT = '/api/modules/sirsoft-board/admin/dashboard/recent-posts';

    /**
     * 권한을 준 게시판 (대조군 — 글이 보여야 한다)
     */
    private Board $allowedBoard;

    /**
     * 권한을 주지 않은 게시판 (글이 보이지 않아야 한다)
     */
    private Board $deniedBoard;

    /**
     * 대시보드만 열 수 있는 위임 관리자
     */
    private User $delegate;

    /**
     * 시험 환경 — 게시판 2개와 그중 한 곳의 관리 읽기 권한만 가진 위임 관리자.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->allowedBoard = Board::factory()->create(['is_active' => true, 'slug' => 'dash-ok-'.uniqid()]);
        $this->deniedBoard = Board::factory()->create(['is_active' => true, 'slug' => 'dash-no-'.uniqid()]);

        // 두 게시판 모두 관리 읽기 권한 **행**은 만든다 — 행이 없으면 「정의되지 않은 권한」이라
        // 결함이 아닌 사유로 빠져 대조군이 성립하지 않는다.
        foreach ([$this->allowedBoard, $this->deniedBoard] as $board) {
            Permission::firstOrCreate(
                ['identifier' => "sirsoft-board.{$board->slug}.admin.posts.read"],
                ['name' => ['ko' => '관리 글 조회', 'en' => 'Admin read'], 'type' => 'admin']
            );
        }

        $this->delegate = $this->createDelegate();
    }

    /**
     * 대시보드 열람 권한 + 한 게시판의 관리 읽기 권한만 가진 회원을 만듭니다.
     *
     * 공용 `admin` 역할을 쓰지 않는다 — 그 역할에 권한을 얹으면 다른 게시판까지 열려 대조군이 무너진다.
     *
     * @return User 위임 관리자
     */
    private function createDelegate(): User
    {
        $dashboard = Permission::firstOrCreate(
            ['identifier' => 'sirsoft-board.dashboard.view'],
            ['name' => ['ko' => '대시보드 조회', 'en' => 'Dashboard'], 'type' => 'admin']
        );
        $allowed = Permission::where('identifier', "sirsoft-board.{$this->allowedBoard->slug}.admin.posts.read")->firstOrFail();

        $role = Role::create([
            'identifier' => 'dash-delegate-'.uniqid(),
            'name' => ['ko' => '대시보드 위임', 'en' => 'Dashboard delegate'],
        ]);
        $role->permissions()->attach([$dashboard->id, $allowed->id]);

        $user = User::factory()->create();
        $user->roles()->attach($role->id);

        return $user;
    }

    /**
     * 권한 없는 게시판 글은 대시보드 최신글에서 0건이고, 권한 있는 게시판 글은 보인다.
     *
     * @scenario surface=admin_dashboard_recent, access=allowed
     *
     * @effects dashboard_recent_posts_respects_board_admin_read
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function recent_posts_excludes_boards_without_admin_read(): void
    {
        $this->insertPost($this->allowedBoard->id, '[권한있음] 공개 글');
        $this->insertPost($this->allowedBoard->id, '[권한있음] 비밀 글', ['is_secret' => true]);
        $this->insertPost($this->deniedBoard->id, '[권한없음] 공개 글');
        $this->insertPost($this->deniedBoard->id, '[권한없음] 비밀 글', ['is_secret' => true]);

        $response = $this->actingAs($this->delegate)->getJson(self::ENDPOINT.'?limit=20');
        $response->assertStatus(200);

        $titles = array_column($response->json('data'), 'title');

        $this->assertContains('[권한있음] 공개 글', $titles, '관리 읽기 권한이 있는 게시판 글은 보여야 한다(대조군).');
        $this->assertContains('[권한있음] 비밀 글', $titles, '권한 있는 게시판의 비밀글은 제목 공개 정책대로 보인다(대조군).');
        $this->assertNotContains('[권한없음] 공개 글', $titles, '관리 읽기 권한이 없는 게시판 글은 0건이어야 한다.');
        $this->assertNotContains('[권한없음] 비밀 글', $titles, '권한 없는 게시판의 비밀글 제목이 새어나가면 안 된다.');
    }

    /**
     * 관리 읽기 권한이 하나도 없으면 최신글은 빈 목록이다(글이 있어도).
     *
     * @scenario surface=admin_dashboard_recent, access=denied
     *
     * @effects dashboard_recent_posts_respects_board_admin_read
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function recent_posts_is_empty_when_no_board_is_readable(): void
    {
        $this->insertPost($this->deniedBoard->id, '[권한없음] 유일한 글');

        $dashboard = Permission::where('identifier', 'sirsoft-board.dashboard.view')->firstOrFail();
        $role = Role::create([
            'identifier' => 'dash-none-'.uniqid(),
            'name' => ['ko' => '대시보드만', 'en' => 'Dashboard only'],
        ]);
        $role->permissions()->attach($dashboard->id);
        $viewer = User::factory()->create();
        $viewer->roles()->attach($role->id);

        $response = $this->actingAs($viewer)->getJson(self::ENDPOINT.'?limit=20');
        $response->assertStatus(200);

        $this->assertSame([], array_column($response->json('data'), 'title'), '읽을 수 있는 게시판이 없으면 빈 목록이어야 한다.');
    }

    /**
     * 게시글을 직접 삽입합니다 (작성 흐름의 쿨다운·훅을 타지 않게).
     *
     * @param  int  $boardId  게시판 ID
     * @param  string  $title  제목
     * @param  array<string, mixed>  $attributes  추가 속성
     * @return void 반환값 없음
     */
    private function insertPost(int $boardId, string $title, array $attributes = []): void
    {
        DB::table('board_posts')->insert(array_merge([
            'board_id' => $boardId,
            'title' => $title,
            'content' => '내용',
            'content_mode' => 'text',
            'author_name' => '작성자',
            'is_secret' => false,
            'status' => PostStatus::Published->value,
            'depth' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }
}
