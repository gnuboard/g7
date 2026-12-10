<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 내 스크랩 목록의 게시판 읽기 권한 필터 테스트
 *
 * 스크랩은 "그때 읽을 수 있던 글" 을 담아 둔다. 담은 뒤 그 게시판이 회원전용으로 바뀌거나
 * 비활성화되면 게시판 목록·상세는 403 인데, 내 스크랩 목록만 제목을 계속 내주던 우회로가
 * 있었다. 같은 구조인 「내가 댓글 단 글」은 이미
 * {@see BoardService::getUnreadableActiveBoardIds()} 로 막혀 있어
 * 같은 판정을 쓴다.
 *
 * 함정: `board_post_scraps.board_id` 는 nullable 이다(게시판 삭제 시 NULL). SQL 에서
 * `NULL NOT IN (...)` 은 NULL 이므로 `whereNotIn` 만 쓰면 게시판이 지워진 스크랩 행까지
 * 함께 사라진다 — 그 행은 「삭제된 게시글」 카드로 남아야 한다.
 */
class PostScrapReadPermissionTest extends ModuleTestCase
{
    private Board $readableBoard;

    private Board $hiddenBoard;

    private Board $inactiveBoard;

    private User $member;

    /**
     * 공개·비공개·비활성 게시판과 그 스크랩을 담을 회원을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        Board::where('is_active', true)->update(['is_active' => false]);
        Cache::flush();

        $this->readableBoard = Board::factory()->create([
            'is_active' => true,
            'use_scrap' => true,
            'name' => ['ko' => '읽을 수 있는 게시판', 'en' => 'Readable'],
        ]);
        $this->hiddenBoard = Board::factory()->create([
            'is_active' => true,
            'use_scrap' => true,
            'name' => ['ko' => '읽을 수 없는 게시판', 'en' => 'Hidden'],
        ]);
        $this->inactiveBoard = Board::factory()->create([
            'is_active' => false,
            'use_scrap' => true,
            'name' => ['ko' => '비활성 게시판', 'en' => 'Inactive'],
        ]);

        $this->member = User::factory()->create();
        $this->member->roles()->attach(Role::where('identifier', 'user')->value('id'));

        // 회원 역할에는 readableBoard·inactiveBoard 읽기만 준다 — hiddenBoard 는 권한 없음.
        // inactiveBoard 는 권한이 있어도 비활성이라 빠져야 한다(별 축).
        $this->grantRead('user', $this->readableBoard->slug);
        $this->grantRead('user', $this->inactiveBoard->slug);
        PermissionMiddleware::clearGuestRoleCache();
    }

    /**
     * 읽기 권한 없는 게시판의 스크랩은 목록과 개수 양쪽에서 빠진다.
     *
     * @scenario action=mypage_list, board_setting=unreadable
     *
     * @effects unreadable_board_scraps_absent_from_list, unreadable_board_scraps_absent_from_total
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function unreadable_board_scrap_is_absent_from_list_and_total(): void
    {
        $this->scrap($this->readableBoard, '읽을수있는글');
        $this->scrap($this->hiddenBoard, '읽을수없는글');

        $response = $this->actingAs($this->member)->getJson('/api/modules/sirsoft-board/me/scraps');
        $response->assertStatus(200);

        $titles = array_column($response->json('data.data'), 'title');

        $this->assertContains('읽을수있는글', $titles);
        $this->assertNotContains('읽을수없는글', $titles, '읽기 권한 없는 게시판의 스크랩 제목이 목록에 남아 있다.');
        // 개수 배지는 같은 응답의 pagination.total 을 쓴다 — 목록과 숫자가 어긋나면 안 된다.
        $this->assertSame(1, $response->json('data.pagination.total'));
        $this->assertCount(1, $response->json('data.data'));
    }

    /**
     * 비활성 게시판의 스크랩은 읽기 권한이 있어도 빠진다.
     *
     * @scenario action=mypage_list, board_setting=inactive
     *
     * @effects inactive_board_scraps_absent
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function inactive_board_scrap_is_absent(): void
    {
        $this->scrap($this->readableBoard, '활성게시판글');
        $this->scrap($this->inactiveBoard, '비활성게시판글');

        $response = $this->actingAs($this->member)->getJson('/api/modules/sirsoft-board/me/scraps');
        $response->assertStatus(200);

        $titles = array_column($response->json('data.data'), 'title');

        $this->assertContains('활성게시판글', $titles);
        $this->assertNotContains('비활성게시판글', $titles, '비활성 게시판의 스크랩이 목록에 남아 있다.');
        $this->assertSame(1, $response->json('data.pagination.total'));
    }

    /**
     * 열람 권한을 가진 회원에게는 그 게시판 스크랩이 그대로 보인다(숨김이 아니라 권한 기준).
     *
     * @scenario action=mypage_list, board_setting=use_scrap_on
     *
     * @effects unreadable_board_scraps_absent_from_list
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function member_with_read_permission_still_sees_that_board_scrap(): void
    {
        $this->scrap($this->hiddenBoard, '권한생기면보이는글');

        $this->grantRead('user', $this->hiddenBoard->slug);
        PermissionMiddleware::clearGuestRoleCache();

        $response = $this->actingAs($this->member)->getJson('/api/modules/sirsoft-board/me/scraps');
        $response->assertStatus(200);

        $this->assertContains('권한생기면보이는글', array_column($response->json('data.data'), 'title'));
        $this->assertSame(1, $response->json('data.pagination.total'));
    }

    /**
     * 게시판이 지워진 스크랩 행(`board_id IS NULL`)은 보존된다.
     *
     * `whereNotIn('board_id', $ids)` 만 쓰면 NULL 비교가 NULL 이 되어 이 행이 함께 사라진다.
     *
     * @scenario action=mypage_list, board_setting=board_deleted
     *
     * @effects null_board_scraps_preserved
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function scrap_row_with_null_board_id_is_preserved(): void
    {
        $this->scrap($this->readableBoard, '남는글');
        $this->scrap($this->hiddenBoard, '빠지는글');

        // 게시판이 삭제된 스크랩 — 원글은 남기고 board_id 만 NULL 로 둔다.
        $orphanPostId = $this->insertPost($this->readableBoard->id, '게시판지워진글');
        DB::table('board_post_scraps')->insert([
            'user_id' => $this->member->id,
            'post_id' => $orphanPostId,
            'board_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($this->member)->getJson('/api/modules/sirsoft-board/me/scraps');
        $response->assertStatus(200);

        $rows = $response->json('data.data');
        $titles = array_column($rows, 'title');

        $this->assertNotContains('빠지는글', $titles);
        $this->assertSame(2, $response->json('data.pagination.total'), 'board_id 가 NULL 인 스크랩 행이 함께 사라졌다.');
        $this->assertCount(1, array_filter($rows, fn ($row) => ($row['board_slug'] ?? null) === null));
    }

    /**
     * 검색어가 있을 때도 같은 제외 기준이 걸린다.
     *
     * @scenario action=mypage_search, board_setting=unreadable
     *
     * @effects same_filter_with_and_without_search
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function search_applies_the_same_exclusion(): void
    {
        $this->scrap($this->readableBoard, '검색대상 읽을수있는글');
        $this->scrap($this->hiddenBoard, '검색대상 읽을수없는글');

        $response = $this->actingAs($this->member)
            ->getJson('/api/modules/sirsoft-board/me/scraps?search=검색대상&search_field=title');
        $response->assertStatus(200);

        $titles = array_column($response->json('data.data'), 'title');

        $this->assertContains('검색대상 읽을수있는글', $titles);
        $this->assertNotContains('검색대상 읽을수없는글', $titles, '검색 결과에도 읽기 권한 없는 게시판 스크랩이 남아 있다.');
        $this->assertSame(1, $response->json('data.pagination.total'));
    }

    /**
     * 2쪽으로 넘어가도 같은 기준이 유지된다.
     *
     * @scenario action=mypage_list, board_setting=use_scrap_off
     *
     * @effects unreadable_board_scraps_absent_from_list
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function second_page_keeps_the_same_exclusion(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $this->scrap($this->readableBoard, "읽을수있는글{$i}");
            $this->scrap($this->hiddenBoard, "읽을수없는글{$i}");
        }

        $response = $this->actingAs($this->member)
            ->getJson('/api/modules/sirsoft-board/me/scraps?per_page=2&page=2');
        $response->assertStatus(200);

        $raw = json_encode($response->json('data'), JSON_UNESCAPED_UNICODE);

        $this->assertStringNotContainsString('읽을수없는글', (string) $raw, '2쪽에 읽기 권한 없는 게시판 스크랩이 남아 있다.');
        $this->assertSame(3, $response->json('data.pagination.total'));
    }

    // ========== 헬퍼 ==========

    /**
     * 그 게시판에 글 하나를 만들어 회원의 스크랩으로 담습니다.
     *
     * @param  Board  $board  대상 게시판
     * @param  string  $title  글 제목
     * @return int 만든 글 ID
     */
    private function scrap(Board $board, string $title): int
    {
        $postId = $this->insertPost($board->id, $title);

        DB::table('board_post_scraps')->insert([
            'user_id' => $this->member->id,
            'post_id' => $postId,
            'board_id' => $board->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $postId;
    }

    /**
     * 글 한 건을 직접 넣습니다.
     *
     * @param  int  $boardId  게시판 ID
     * @param  string  $title  제목
     * @return int 만든 글 ID
     */
    private function insertPost(int $boardId, string $title): int
    {
        return (int) DB::table('board_posts')->insertGetId([
            'board_id' => $boardId,
            'title' => $title,
            'content' => '내용',
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
            'updated_at' => now(),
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
