<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Http\Requests\User\RecentPostsRequest;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 최근글 API 의 게시판 지정·묶음·상한 테스트
 *
 * 종전 `GET /boards/posts/recent` 는 개수만 받았다 — 게시판을 고를 수 없어 위젯이 「어느 게시판의
 * 최신글인지」를 정할 수 없었고, 상한도 20 이라 게시판별 묶음에 모자랐다.
 *
 * 없는 slug 는 거부하지 않고 무시한다 — 게시판이 지워진 뒤에도 위젯이 오류 화면이 되지 않아야 한다.
 * 다만 전부 무시돼 대상이 0개면 빈 목록이다(활성 게시판 전체로 되돌아가면 운영자가 고른 범위를 넘는다).
 */
class RecentPostsBoardsParamTest extends ModuleTestCase
{
    private Board $first;

    private Board $second;

    private Board $third;

    /**
     * 비회원이 읽을 수 있는 게시판 셋과 글을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        Board::where('is_active', true)->update(['is_active' => false]);
        Cache::flush();

        // display_order 를 역순으로 두어 묶음 응답이 id 순이 아니라 표시 순서를 따르는지 본다
        $this->first = Board::factory()->create(['is_active' => true, 'display_order' => 1, 'name' => ['ko' => '첫째', 'en' => 'First']]);
        $this->second = Board::factory()->create(['is_active' => true, 'display_order' => 2, 'name' => ['ko' => '둘째', 'en' => 'Second']]);
        $this->third = Board::factory()->create(['is_active' => true, 'display_order' => 0, 'name' => ['ko' => '셋째', 'en' => 'Third']]);

        foreach ([$this->first, $this->second, $this->third] as $index => $board) {
            for ($i = 1; $i <= 4; $i++) {
                $this->insertPost($board->id, "{$board->slug}-글{$i}", now()->subMinutes(($index * 10) + $i));
            }
            $this->grantGuestRead($board->slug);
        }
    }

    /**
     * `boards` 로 지정한 게시판의 글만 돌아온다.
     *
     * @scenario aspect=boards_param
     *
     * @effects recent_limits_to_requested_boards
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function boards_param_limits_the_result_to_those_boards(): void
    {
        $response = $this->getJson("/api/modules/sirsoft-board/boards/posts/recent?limit=20&boards[]={$this->first->slug}&boards[]={$this->second->slug}");
        $response->assertStatus(200);

        $slugs = array_unique(array_column($response->json('data'), 'board_slug'));

        $this->assertEqualsCanonicalizing([$this->first->slug, $this->second->slug], array_values($slugs));
    }

    /**
     * 비밀글을 「목록에서 제외」로 둔 게시판의 비밀글은 홈 최근글(통합·묶음)에도 나오지 않는다.
     *
     * 「제목 보이기」 게시판의 비밀글 제목은 그대로 나온다.
     *
     * @scenario aspect=secret_visibility
     *
     * @effects recent_excludes_secret_posts_of_hidden_boards
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function secret_posts_follow_the_board_visibility_setting(): void
    {
        $this->first->update(['new_secret_visibility' => 'hidden']);
        $this->second->update(['new_secret_visibility' => 'title']);
        foreach ([[$this->first, '숨긴 비밀글'], [$this->second, '보이는 비밀글']] as [$board, $title]) {
            DB::table('board_posts')->where('id', $this->insertPost($board->id, $title, now()))->update(['is_secret' => true]);
        }
        Cache::flush();

        foreach (['', '&group=1'] as $group) {
            $body = json_encode($this->getJson('/api/modules/sirsoft-board/boards/posts/recent?limit=20'.$group)->assertOk()->json('data'), JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('숨긴 비밀글', $body);
            $this->assertStringContainsString('보이는 비밀글', $body);
            $this->assertStringContainsString("{$this->first->slug}-글1", $body);
        }
    }

    /**
     * 쉼표로 이은 문자열도 배열 표기와 같게 받는다.
     *
     * 레이아웃 데이터소스는 조회 조건을 쿼리 문자열에 문자열로 싣는다.
     *
     * @scenario aspect=boards_param
     *
     * @effects recent_limits_to_requested_boards
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function comma_separated_boards_string_is_accepted(): void
    {
        $response = $this->getJson("/api/modules/sirsoft-board/boards/posts/recent?limit=20&boards={$this->first->slug},{$this->second->slug}");
        $response->assertStatus(200);

        $slugs = array_unique(array_column($response->json('data'), 'board_slug'));

        $this->assertEqualsCanonicalizing([$this->first->slug, $this->second->slug], array_values($slugs));
    }

    /**
     * 없는 slug 가 섞이면 그 게시판만 빠지고 나머지는 정상 응답이다.
     *
     * @scenario aspect=boards_param
     *
     * @effects recent_ignores_unknown_board_slug
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function unknown_board_slug_is_ignored(): void
    {
        $response = $this->getJson("/api/modules/sirsoft-board/boards/posts/recent?limit=20&boards[]={$this->first->slug}&boards[]=no-such-board");
        $response->assertStatus(200);

        $slugs = array_unique(array_column($response->json('data'), 'board_slug'));

        $this->assertSame([$this->first->slug], array_values($slugs));
    }

    /**
     * 지정한 slug 가 전부 없으면 빈 목록이다(활성 게시판 전체로 되돌아가지 않는다).
     *
     * @scenario aspect=boards_param
     *
     * @effects recent_returns_empty_when_all_slugs_unknown
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function all_unknown_slugs_yield_an_empty_list(): void
    {
        $response = $this->getJson('/api/modules/sirsoft-board/boards/posts/recent?limit=20&boards[]=nope-a&boards[]=nope-b');

        $response->assertStatus(200);
        $this->assertSame([], $response->json('data'));
    }

    /**
     * 게시판 수 상한을 넘기면 422 다.
     *
     * @scenario aspect=boards_param
     *
     * @effects recent_rejects_too_many_boards
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function too_many_boards_is_rejected(): void
    {
        $boards = [];
        for ($i = 0; $i <= RecentPostsRequest::MAX_BOARDS; $i++) {
            $boards[] = 'boards[]=board-'.$i;
        }

        $response = $this->getJson('/api/modules/sirsoft-board/boards/posts/recent?limit=5&'.implode('&', $boards));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('boards');
    }

    /**
     * `group=true` 는 게시판별 묶음 구조로, 표시 순서대로, 게시판마다 limit 건까지 돌려준다.
     *
     * @scenario aspect=grouped
     *
     * @effects recent_group_response_shape, recent_group_orders_by_display_order, recent_group_applies_limit_per_board
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function group_true_returns_bundles_in_display_order_with_limit_per_board(): void
    {
        $response = $this->getJson("/api/modules/sirsoft-board/boards/posts/recent?limit=2&group=true&boards[]={$this->first->slug}&boards[]={$this->second->slug}&boards[]={$this->third->slug}");
        $response->assertStatus(200);

        $bundles = $response->json('data');

        // display_order 0·1·2 → 셋째·첫째·둘째
        $this->assertSame(
            [$this->third->slug, $this->first->slug, $this->second->slug],
            array_column(array_column($bundles, 'board'), 'slug')
        );

        foreach ($bundles as $bundle) {
            $this->assertArrayHasKey('name', $bundle['board']);
            $this->assertCount(2, $bundle['posts'], '묶음은 게시판마다 limit 건까지 돌려줘야 한다.');
            $this->assertSame([$bundle['board']['slug']], array_values(array_unique(array_column($bundle['posts'], 'board_slug'))));
        }
    }

    /**
     * `group=true` 문자열도 받는다 — 쿼리 문자열에는 불리언이 문자열로 실린다.
     *
     * @scenario aspect=grouped
     *
     * @effects recent_group_response_shape
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function group_accepts_the_string_true(): void
    {
        $response = $this->getJson("/api/modules/sirsoft-board/boards/posts/recent?limit=1&group=true&boards={$this->first->slug}");

        $response->assertStatus(200);
        $response->assertJsonPath('data.0.board.slug', $this->first->slug);
    }

    /**
     * 상한을 넘긴 limit 은 거부가 아니라 상한으로 클램프된다(기존 계약).
     *
     * @scenario aspect=limit_cap
     *
     * @effects recent_clamps_limit_to_cap
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function limit_over_the_cap_is_clamped(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->insertPost($this->first->id, "대량-{$i}", now()->subSeconds($i));
        }

        $response = $this->getJson("/api/modules/sirsoft-board/boards/posts/recent?limit=999&boards={$this->first->slug}");

        $response->assertStatus(200);
        $this->assertCount(RecentPostsRequest::MAX_LIMIT, $response->json('data'));
    }

    /**
     * 개수 0 은 거부한다 — 상한은 클램프지만 하한은 잘못 쓴 호출이다.
     *
     * 0 을 빈 목록으로 받으면 위젯이 빈 상자로 뜨고 운영자는 「글이 없다」로 읽는다.
     *
     * @scenario aspect=limit_cap
     *
     * @effects recent_rejects_a_zero_limit
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function zero_limit_is_rejected(): void
    {
        $response = $this->getJson("/api/modules/sirsoft-board/boards/posts/recent?limit=0&boards={$this->first->slug}");

        $response->assertStatus(422);
        $this->assertContains('limit', array_keys($response->json('errors') ?? []));
    }

    /**
     * 개수를 빈 값으로 보내면 기본 개수로 읽는다 — 지정하지 않은 것과 같다.
     *
     * 운영자가 편집기 데이터소스의 개수 칸을 지우면 `?limit=` 가 날아간다. 코어 미들웨어가
     * 빈 문자열을 null 로 바꿔 넣으므로 키는 존재하고, `validated($key, $default)` 의 기본값이
     * 쓰이지 않아 `(int) null = 0` 이 되어 위젯이 빈 목록으로 떴다. 0 은 위 시험이 422 로
     * 막지만 빈 값은 규칙을 통과하므로 접근자에서 기본값으로 읽어야 한다.
     *
     * @scenario aspect=limit_cap
     *
     * @effects recent_treats_a_blank_limit_as_the_default
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function blank_limit_falls_back_to_the_default(): void
    {
        for ($i = 1; $i <= RecentPostsRequest::DEFAULT_LIMIT + 3; $i++) {
            $this->insertPost($this->first->id, "빈개수-{$i}", now()->subSeconds($i));
        }

        $response = $this->getJson("/api/modules/sirsoft-board/boards/posts/recent?limit=&boards={$this->first->slug}");

        $response->assertStatus(200);
        $this->assertCount(RecentPostsRequest::DEFAULT_LIMIT, $response->json('data'));
    }

    /**
     * 캐시 키가 축마다 갈린다 — 게시판 묶음·묶음 여부·개수가 다르면 서로의 값을 받지 않는다.
     *
     * @scenario aspect=cache_axis
     *
     * @effects recent_cache_splits_per_axis
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function cache_key_splits_per_axis(): void
    {
        $firstOnly = $this->getJson("/api/modules/sirsoft-board/boards/posts/recent?limit=4&boards={$this->first->slug}");
        $secondOnly = $this->getJson("/api/modules/sirsoft-board/boards/posts/recent?limit=4&boards={$this->second->slug}");

        $this->assertSame([$this->first->slug], array_values(array_unique(array_column($firstOnly->json('data'), 'board_slug'))));
        $this->assertSame([$this->second->slug], array_values(array_unique(array_column($secondOnly->json('data'), 'board_slug'))), '다른 게시판 요청이 앞선 요청의 캐시를 받았다.');

        // 같은 요청 두 번은 쿼리를 다시 돌지 않는다(캐시 적중)
        $this->getJson("/api/modules/sirsoft-board/boards/posts/recent?limit=4&boards={$this->first->slug}");
        DB::enableQueryLog();
        $this->getJson("/api/modules/sirsoft-board/boards/posts/recent?limit=4&boards={$this->first->slug}");
        $queries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'board_posts'))->count();
        DB::disableQueryLog();

        $this->assertSame(0, $queries, '같은 요청을 두 번 해도 게시글 쿼리가 다시 나갔다(캐시 미적중).');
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
     * 비회원 역할에 그 게시판 읽기 권한을 붙입니다.
     *
     * @param  string  $slug  게시판 slug
     * @return void 반환값 없음
     */
    private function grantGuestRead(string $slug): void
    {
        $role = Role::where('identifier', 'guest')->first();
        if (! $role) {
            return;
        }

        $permission = Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$slug}.posts.read"],
            ['name' => ['ko' => 'read', 'en' => 'read'], 'type' => 'user']
        );

        $role->permissions()->syncWithoutDetaching([$permission->id]);
        PermissionMiddleware::clearGuestRoleCache();
    }
}
