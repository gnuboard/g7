<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 최근글의 열람 권한 필터와 개수 채우기 테스트
 *
 * 열람 권한은 캐시 **밖**(응답 시점)에서 거른다 — 캐시에 권한을 담으면 고권한 사용자의 결과가
 * 저권한·비회원에게 샌다. 그래서 종전에는 limit 을 적용한 뒤 필터해, 권한 없는 게시판 글이 최근에
 * 쏟아지면 「10건을 요청했는데 4건만 보이는」 상태가 됐다. 이제 저장소가 요청 개수의 3배(최대 150건)를
 * 뽑고, 자르기는 필터 뒤에 온다.
 */
class RecentPostsPermissionFillTest extends ModuleTestCase
{
    private Board $publicBoard;

    private Board $privateBoard;

    /**
     * 공개 게시판과 비공개 게시판을 준비하고, 비공개 게시판 글을 더 최근으로 둡니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        Board::where('is_active', true)->update(['is_active' => false]);
        Cache::flush();

        $this->publicBoard = Board::factory()->create(['is_active' => true, 'display_order' => 1, 'name' => ['ko' => '공개', 'en' => 'Public']]);
        $this->privateBoard = Board::factory()->create(['is_active' => true, 'display_order' => 2, 'name' => ['ko' => '비공개', 'en' => 'Private']]);

        // 비공개 게시판 글이 더 최근이다 — 통합 정렬에서 앞자리를 차지해 limit 안을 채운다
        for ($i = 1; $i <= 8; $i++) {
            $this->insertPost($this->privateBoard->id, "비공개글{$i}", now()->subSeconds($i));
        }
        for ($i = 1; $i <= 8; $i++) {
            $this->insertPost($this->publicBoard->id, "공개글{$i}", now()->subMinutes($i));
        }

        $this->grantRead('guest', $this->publicBoard->slug);
        PermissionMiddleware::clearGuestRoleCache();
    }

    /**
     * 비회원에게 권한 없는 게시판 글이 0건이고, 요청 개수가 공개 글로 채워진다.
     *
     * @scenario aspect=permission_fill
     *
     * @effects recent_excludes_unreadable_boards, recent_fills_limit_after_permission_filter
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function guest_gets_the_requested_count_filled_with_readable_posts(): void
    {
        $response = $this->getJson('/api/modules/sirsoft-board/boards/posts/recent?limit=5');
        $response->assertStatus(200);

        $items = $response->json('data');

        $this->assertCount(5, $items, '권한 필터로 줄어든 몫이 채워지지 않았다.');
        $this->assertSame([$this->publicBoard->slug], array_values(array_unique(array_column($items, 'board_slug'))));
        $this->assertStringNotContainsString('비공개글', (string) json_encode($items, JSON_UNESCAPED_UNICODE));
    }

    /**
     * 저권한 회원도 같은 기준으로 걸러지고 같은 개수를 받는다.
     *
     * @scenario aspect=permission_fill
     *
     * @effects recent_excludes_unreadable_boards, recent_fills_limit_after_permission_filter
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function low_permission_member_gets_the_requested_count(): void
    {
        $member = User::factory()->create();
        $member->roles()->attach(Role::where('identifier', 'user')->value('id'));
        $this->grantRead('user', $this->publicBoard->slug);
        PermissionMiddleware::clearGuestRoleCache();

        $response = $this->actingAs($member)->getJson('/api/modules/sirsoft-board/boards/posts/recent?limit=5');
        $response->assertStatus(200);

        $items = $response->json('data');

        $this->assertCount(5, $items);
        $this->assertSame([$this->publicBoard->slug], array_values(array_unique(array_column($items, 'board_slug'))));
    }

    /**
     * 묶음 응답에서도 권한 없는 게시판 묶음은 글이 0건이다.
     *
     * @scenario aspect=grouped
     *
     * @effects recent_grouped_excludes_unreadable_boards
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function grouped_response_drops_the_unreadable_board_bundle(): void
    {
        $response = $this->getJson("/api/modules/sirsoft-board/boards/posts/recent?limit=3&group=true&boards[]={$this->publicBoard->slug}&boards[]={$this->privateBoard->slug}");
        $response->assertStatus(200);

        $bundles = collect($response->json('data'))->keyBy(fn (array $bundle) => $bundle['board']['slug']);

        $this->assertCount(3, $bundles[$this->publicBoard->slug]['posts']);

        // 글만 걸러 빈 묶음을 남기면 `posts: []` 와 함께 게시판 이름·slug 가 나가, 비회원에게
        // 「이 사이트에 어떤 비회원 전용 게시판이 있는가」가 샌다(수정 후 실측 A-T4 —
        // 비회원 묶음 39개 중 읽을 수 없는 게시판 6개가 이름만 노출됐다).
        $this->assertFalse(
            $bundles->has($this->privateBoard->slug),
            '권한 없는 게시판 묶음이 남아 게시판 이름이 노출됐다.',
        );
    }

    /**
     * 글이 0건인 게시판 묶음도 응답에서 빠진다.
     *
     * 보일 것이 없는 묶음은 빈 상자다 — 위젯이 머리글만 있는 묶음을 그린다.
     *
     * @scenario aspect=grouped
     *
     * @effects recent_grouped_excludes_unreadable_boards
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function grouped_response_drops_boards_without_posts(): void
    {
        $empty = Board::factory()->create(['is_active' => true, 'display_order' => 3]);
        $this->grantRead('guest', $empty->slug);
        PermissionMiddleware::clearGuestRoleCache();

        $response = $this->getJson("/api/modules/sirsoft-board/boards/posts/recent?limit=3&group=true&boards[]={$this->publicBoard->slug}&boards[]={$empty->slug}");
        $response->assertStatus(200);

        $slugs = collect($response->json('data'))->pluck('board.slug');

        $this->assertTrue($slugs->contains($this->publicBoard->slug));
        $this->assertFalse($slugs->contains($empty->slug), '글이 0건인 게시판 묶음이 남았다.');
    }

    /**
     * 고권한 사용자가 먼저 조회해도 비회원 응답이 오염되지 않는다.
     *
     * 캐시에는 사용자와 무관한 안전집합만 담기므로, 권한 필터가 캐시 **밖**에 있어야 성립한다.
     *
     * @scenario aspect=cache_axis
     *
     * @effects recent_cache_not_poisoned_by_high_permission_viewer
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function high_permission_view_does_not_poison_the_guest_response(): void
    {
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('identifier', 'admin')->value('id'));

        // 권한 레코드는 게시판을 만들 때 생기므로, 시더가 돈 뒤 팩토리로 만든 게시판의 권한은
        // 관리자 역할에도 붙어 있지 않다 — 「고권한 사용자」 전제를 픽스처에 명시한다.
        $this->grantRead('admin', $this->publicBoard->slug);
        $this->grantRead('admin', $this->privateBoard->slug);
        PermissionMiddleware::clearGuestRoleCache();

        $adminResponse = $this->actingAs($admin)->getJson('/api/modules/sirsoft-board/boards/posts/recent?limit=5');
        $adminResponse->assertStatus(200);
        $this->assertStringContainsString('비공개글', (string) json_encode($adminResponse->json('data'), JSON_UNESCAPED_UNICODE), '관리자에게는 비공개 게시판 글이 보여야 한다(픽스처 전제 확인).');

        // 같은 캐시를 쓰는 비회원 조회
        app()['auth']->forgetGuards();
        $guestResponse = $this->getJson('/api/modules/sirsoft-board/boards/posts/recent?limit=5');
        $guestResponse->assertStatus(200);

        $this->assertStringNotContainsString('비공개글', (string) json_encode($guestResponse->json('data'), JSON_UNESCAPED_UNICODE), '고권한 조회 결과가 캐시를 통해 비회원에게 샜다.');
        $this->assertCount(5, $guestResponse->json('data'));
    }

    // ========== 헬퍼 ==========

    /**
     * 글 한 건을 직접 넣습니다.
     *
     * @param  int  $boardId  게시판 ID
     * @param  string  $title  제목
     * @param  Carbon  $createdAt  작성 시각
     * @return int 만든 글 ID
     */
    private function insertPost(int $boardId, string $title, $createdAt): int
    {
        return (int) DB::table('board_posts')->insertGetId([
            'board_id' => $boardId,
            'title' => $title,
            'content' => '내용',
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'is_secret' => false,
            'ip_address' => '127.0.0.1',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    /**
     * 역할에 그 게시판 읽기 권한을 붙입니다.
     *
     * @param  string  $roleIdentifier  역할 식별자
     * @param  string  $slug  게시판 slug
     * @return void 반환값 없음
     */
    private function grantRead(string $roleIdentifier, string $slug): void
    {
        $role = Role::where('identifier', $roleIdentifier)->first();
        if (! $role) {
            return;
        }

        $permission = Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$slug}.posts.read"],
            ['name' => ['ko' => 'read', 'en' => 'read'], 'type' => 'user']
        );

        $role->permissions()->syncWithoutDetaching([$permission->id]);
    }
}
