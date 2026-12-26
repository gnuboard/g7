<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Seo;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Jobs\GenerateSitemapJob;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Providers\AuthServiceProvider;
use App\Seo\Contracts\SeoCacheManagerInterface;
use App\Seo\SeoCacheRegenerator;
use App\Services\RoleService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Seo\BoardSitemapContributor;
use Modules\Sirsoft\Board\Services\BoardPermissionService;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 사이트맵의 게시판 읽기 권한 필터 테스트
 *
 * 사이트맵은 검색엔진(비로그인)이 읽는다. 지금까지 활성 게시판 + 게시 상태 + 비밀글 제외만 보고
 * 읽기 권한을 보지 않아, 비공개 게시판의 글 URL 과 게시판 URL 이 `sitemap.xml` 에 실렸다
 * 판정 기준은 **비회원 고정**이다(S13) — 회원 기준으로 재면 로그인해야 보이는
 * 글이 실린다.
 *
 * 막아야 하는 경로가 둘이다: 전수 재적재(기여자 `getUrlsLazy()`)와 증분 색인(SEO 리스너).
 * 둘이 어긋나면 한쪽에서 들어온 URL 이 사이트맵에 남는다.
 */
class BoardSitemapPermissionTest extends ModuleTestCase
{
    private Board $publicBoard;

    private Board $privateBoard;

    private int $publicPostId;

    private int $privatePostId;

    /**
     * 공개·비공개 게시판과 그 글, SEO 캐시 spy·잡 fake 를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(SeoCacheManagerInterface::class, Mockery::spy(SeoCacheManagerInterface::class));
        $this->app->instance(SeoCacheRegenerator::class, Mockery::spy(SeoCacheRegenerator::class));
        Bus::fake([GenerateSitemapJob::class]);

        Board::where('is_active', true)->update(['is_active' => false]);
        Cache::flush();

        $this->publicBoard = Board::factory()->create([
            'is_active' => true,
            'name' => ['ko' => '공개 게시판', 'en' => 'Public'],
        ]);
        $this->privateBoard = Board::factory()->create([
            'is_active' => true,
            'name' => ['ko' => '비공개 게시판', 'en' => 'Private'],
        ]);

        $this->publicPostId = $this->insertPost($this->publicBoard->id, '공개게시판글');
        $this->privatePostId = $this->insertPost($this->privateBoard->id, '비공개게시판글');

        // 비회원 읽기 권한은 publicBoard 에만 — privateBoard 는 역할 연결 없음
        $this->grantGuestRead($this->publicBoard->slug);
    }

    /**
     * Mockery 기대값을 정리합니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        try {
            Mockery::close();
        } finally {
            parent::tearDown();
        }
    }

    /**
     * 비회원이 읽을 수 없는 게시판의 게시판 URL 과 글 URL 이 사이트맵에서 빠진다.
     *
     * @scenario url_kind=board_detail, entry_condition=unreadable_by_guest
     *
     * @effects unreadable_board_urls_absent_from_sitemap, unreadable_board_post_urls_absent_from_sitemap, readable_board_urls_unchanged
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function sitemap_excludes_unreadable_board_and_its_post_urls(): void
    {
        $urls = $this->contributorUrls();

        $this->assertContains("/board/{$this->publicBoard->slug}", $urls, '공개 게시판 URL 이 사이트맵에서 사라졌다.');
        $this->assertContains("/board/{$this->publicBoard->slug}/{$this->publicPostId}", $urls, '공개 게시판 글 URL 이 사이트맵에서 사라졌다.');

        $this->assertNotContains("/board/{$this->privateBoard->slug}", $urls, '비회원이 읽을 수 없는 게시판 URL 이 사이트맵에 실렸다.');
        $this->assertNotContains("/board/{$this->privateBoard->slug}/{$this->privatePostId}", $urls, '비회원이 읽을 수 없는 게시판 글 URL 이 사이트맵에 실렸다.');
    }

    /**
     * 역할 연결이 아예 없는 게시판은 사이트맵에서 빠진다.
     *
     * 「역할 미연결 = 전체 허용」은 게시판 권한 **설정 화면의 표기**
     * ({@see BoardPermissionService::isPublicPermission()})이고,
     * 런타임 접근 판정은 보유 기준이다 — `posts.read` 가 어느 역할에도 없으면 비회원 요청은
     * 401 이다(`PermissionMiddleware` → `GuestRoleResolver::hasPermission()`). 그러니 그 URL 을
     * 사이트맵에 실으면 크롤러에게 열리지 않는 주소를 알려 주는 셈이다.
     *
     * @scenario url_kind=post_detail, entry_condition=unreadable_by_guest
     *
     * @effects unreadable_board_urls_absent_from_sitemap
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function board_with_no_role_binding_is_excluded(): void
    {
        $openBoard = Board::factory()->create([
            'is_active' => true,
            'name' => ['ko' => '역할 미연결 게시판', 'en' => 'Unbound'],
        ]);
        $openPostId = $this->insertPost($openBoard->id, '역할미연결글');

        // posts.read 권한 자체를 만들지 않는다 — 어느 역할에도 연결되지 않은 상태
        $urls = $this->contributorUrls();

        $this->assertNotContains("/board/{$openBoard->slug}", $urls, '비회원이 401 을 받는 게시판 URL 이 사이트맵에 실렸다.');
        $this->assertNotContains("/board/{$openBoard->slug}/{$openPostId}", $urls);
    }

    /**
     * 글이 0건인 공개 게시판은 게시판 URL 만 실린다.
     *
     * @scenario url_kind=board_detail, entry_condition=listed
     *
     * @effects readable_board_urls_unchanged
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function readable_board_without_posts_yields_only_board_url(): void
    {
        $emptyBoard = Board::factory()->create([
            'is_active' => true,
            'name' => ['ko' => '빈 게시판', 'en' => 'Empty'],
        ]);
        $this->grantGuestRead($emptyBoard->slug);

        $urls = $this->contributorUrls();

        $this->assertContains("/board/{$emptyBoard->slug}", $urls);
        $this->assertSame(
            [],
            array_values(array_filter($urls, fn (string $url) => str_starts_with($url, "/board/{$emptyBoard->slug}/"))),
            '글이 없는 게시판에서 글 URL 이 생겼다.'
        );
    }

    /**
     * 로그인 상태에서 생성해도 판정은 비회원 기준이다(S13).
     *
     * 증분 색인은 관리자가 로그인한 요청 안에서 돈다 — 그때 현재 사용자 기준으로 재면
     * 관리자가 읽을 수 있는 비공개 게시판 글이 사이트맵에 들어간다.
     *
     * @scenario url_kind=post_detail, entry_condition=unreadable_by_guest
     *
     * @effects unreadable_board_post_urls_absent_from_sitemap
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function judgement_stays_guest_based_even_when_an_admin_is_authenticated(): void
    {
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('identifier', 'admin')->value('id'));

        $this->actingAs($admin);

        $urls = $this->contributorUrls();

        $this->assertNotContains("/board/{$this->privateBoard->slug}/{$this->privatePostId}", $urls, '관리자 로그인 상태에서 비공개 게시판 글 URL 이 사이트맵에 실렸다.');
    }

    /**
     * 게시판 읽기 권한이 바뀌면 사이트맵 색인이 다시 평가된다.
     *
     * 권한은 게시판 수정 화면이 아니라 코어 역할 화면에서 바뀌므로
     * `sirsoft-board.board.after_update` 만 보면 사이트맵이 옛 상태로 굳는다.
     *
     * @scenario url_kind=board_detail, entry_condition=listed
     *
     * @effects role_permission_change_resyncs_sitemap_index
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function granting_guest_read_reindexes_that_board(): void
    {
        $this->assertNotContains("/board/{$this->privateBoard->slug}", $this->contributorUrls());

        // 코어 역할 화면이 비회원 역할에 그 게시판 읽기 권한을 붙이는 경로
        $guestRole = Role::where('identifier', 'guest')->firstOrFail();
        $permission = Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$this->privateBoard->slug}.posts.read"],
            ['name' => ['ko' => 'read', 'en' => 'read'], 'type' => 'user']
        );
        $existing = $guestRole->permissions()->pluck('permissions.id')->all();
        $payload = array_map(fn ($id) => ['id' => (int) $id], array_merge($existing, [$permission->id]));

        app(RoleService::class)->syncPermissions($guestRole, $payload);
        AuthServiceProvider::clearGuestRoleCache();
        $this->mirrorSplitBoardPermissions(); // 1.3.3 — 목록 보기(posts.list)를 업그레이드 규칙으로 맞춘다(서비스를 바로 부르는 시험)

        $urls = $this->contributorUrls();

        $this->assertContains("/board/{$this->privateBoard->slug}", $urls, '권한을 준 뒤에도 사이트맵이 옛 상태로 남았다.');
        $this->assertContains("/board/{$this->privateBoard->slug}/{$this->privatePostId}", $urls);

        // 권한 변경이 사이트맵 재생성을 예약했는지 — 안 하면 파일이 옛 내용으로 남는다
        Bus::assertDispatched(GenerateSitemapJob::class);
    }

    /**
     * 권한을 회수하면 그 게시판의 색인 행이 걷힌다.
     *
     * @scenario url_kind=board_detail, entry_condition=unreadable_by_guest
     *
     * @effects role_permission_change_resyncs_sitemap_index
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function revoking_guest_read_deindexes_that_board(): void
    {
        $this->assertContains("/board/{$this->publicBoard->slug}", $this->contributorUrls());

        $guestRole = Role::where('identifier', 'guest')->firstOrFail();
        $permissionId = Permission::where('identifier', "sirsoft-board.{$this->publicBoard->slug}.posts.read")->value('id');
        $remaining = $guestRole->permissions()
            ->pluck('permissions.id')
            ->reject(fn ($id) => (int) $id === (int) $permissionId)
            ->values()
            ->map(fn ($id) => ['id' => (int) $id])
            ->all();

        app(RoleService::class)->syncPermissions($guestRole, $remaining);
        AuthServiceProvider::clearGuestRoleCache();
        $this->mirrorSplitBoardPermissions(); // 1.3.3 — 목록 보기(posts.list)를 업그레이드 규칙으로 맞춘다(서비스를 바로 부르는 시험)

        $urls = $this->contributorUrls();

        $this->assertNotContains("/board/{$this->publicBoard->slug}", $urls, '권한을 회수한 뒤에도 게시판 URL 이 사이트맵에 남았다.');
        $this->assertNotContains("/board/{$this->publicBoard->slug}/{$this->publicPostId}", $urls);
        Bus::assertDispatched(GenerateSitemapJob::class);
    }

    // ========== 헬퍼 ==========

    /**
     * 기여자가 내보내는 URL 의 경로 부분만 모읍니다.
     *
     * @return array<int, string> 경로 목록(호스트 제외)
     */
    private function contributorUrls(): array
    {
        $urls = [];

        foreach (app(BoardSitemapContributor::class)->getUrlsLazy() as $entry) {
            $urls[] = (string) parse_url((string) $entry['url'], PHP_URL_PATH);
        }

        return $urls;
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
            'is_secret' => false,
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
            'updated_at' => now(),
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
        AuthServiceProvider::clearGuestRoleCache();
        $this->mirrorSplitBoardPermissions(); // 1.3.3 — 목록 보기(posts.list)를 업그레이드 규칙으로 맞춘다(서비스를 바로 부르는 시험)
    }
}
