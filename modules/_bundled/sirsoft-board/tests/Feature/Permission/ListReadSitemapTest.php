<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Permission;

require_once __DIR__.'/../../BoardTestCase.php';

use App\Extension\HookManager;
use App\Jobs\GenerateSitemapJob;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SitemapUrl;
use App\Seo\Contracts\SeoCacheManagerInterface;
use App\Seo\SeoCacheRegenerator;
use App\Services\RoleService;
use Illuminate\Support\Facades\Bus;
use Mockery;
use Modules\Sirsoft\Board\Listeners\SeoBoardRegenerateListener;
use Modules\Sirsoft\Board\Seo\BoardSitemapContributor;
use Modules\Sirsoft\Board\Services\BoardPermissionService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 목록/읽기 분리와 사이트맵
 *
 * 사이트맵은 비회원 관점 고정이다. 게시판 주소(`/board/{slug}`)는 비회원 목록 보기(`posts.list`), 글 주소(`/board/{slug}/{id}`)는
 * 비회원 글 읽기(`posts.read`)로 판정한다 — 비회원이 목록만 볼 수 있으면 게시판 주소만 실리고 글 주소는 0건이다.
 *
 * 결함 ⑫: 1.3.3 은 사이트맵 갱신 훅(`sirsoft-board.permissions.read_roles_changed`)을 `posts.read` 역할 변경에만 냈다.
 * 분리 뒤에는 목록 보기 역할이 바뀌어도 게시판 주소가 들고 나므로 `posts.list` 역할 변경에도 한 번 낸다(BoardPermissionService).
 *
 * @scenario board-list-read-split
 */
class ListReadSitemapTest extends BoardTestCase
{
    /** 분리 자체를 시험한다 — 도우미가 posts.list 를 덧붙이지 않게 한다 */
    protected static bool $mirrorListWithRead = false;

    private int $postId;

    /**
     * read_roles_changed 를 받은 게시판 slug
     *
     * @var array<int, string>
     */
    private array $readChanged = [];

    /**
     * 공개 글 하나를 두고, SEO 캐시·사이트맵 잡을 가짜로 바꾼다(훅 구독자가 실제 파일을 만들지 않게).
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(SeoCacheManagerInterface::class, Mockery::spy(SeoCacheManagerInterface::class));
        $this->app->instance(SeoCacheRegenerator::class, Mockery::spy(SeoCacheRegenerator::class));
        Bus::fake([GenerateSitemapJob::class]);

        $this->postId = $this->createTestPost(['title' => '사이트맵 분리 글']);

        HookManager::addAction('sirsoft-board.permissions.read_roles_changed', function ($board): void {
            $this->readChanged[] = (string) $board->slug;
        });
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
     * 기여자가 내보내는 URL 중 이 게시판 것의 경로만 모읍니다.
     *
     * @return array<int, string> 경로 목록(호스트 제외)
     */
    private function boardPaths(): array
    {
        $paths = [];
        foreach (app(BoardSitemapContributor::class)->getUrlsLazy() as $entry) {
            $path = (string) parse_url((string) $entry['url'], PHP_URL_PATH);
            if ($path === "/board/{$this->board->slug}" || str_starts_with($path, "/board/{$this->board->slug}/")) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /**
     * 비회원 목록만: 게시판 주소만 실리고 글 주소는 0건.
     *
     * @scenario actor=guest, list=granted, read=denied, access=denied
     *
     * @effects sitemap_guest_list_only_board_url_only
     *
     * @return void 반환값 없음
     */
    public function test_guest_list_only_puts_board_url_but_no_post_url(): void
    {
        $this->setGuestPermissions(['posts.list']);

        $this->assertSame(["/board/{$this->board->slug}"], $this->boardPaths());
    }

    /**
     * 비회원 목록+읽기: 게시판 주소와 글 주소가 함께 실린다(대조군). 비회원 읽기만이면 게시판 주소는 빠지고 글 주소는 남는다(게시판 주소=목록, 글 주소=읽기).
     *
     * @scenario actor=guest, list=granted, read=granted, access=allowed
     *
     * @effects sitemap_guest_list_only_board_url_only
     *
     * @return void 반환값 없음
     */
    public function test_guest_list_and_read_puts_both_and_read_only_drops_board_url(): void
    {
        $this->setGuestPermissions(['posts.list', 'posts.read']);
        $paths = $this->boardPaths();
        $this->assertContains("/board/{$this->board->slug}", $paths);
        $this->assertContains("/board/{$this->board->slug}/{$this->postId}", $paths);

        $this->setGuestPermissions(['posts.read']);
        $readOnly = $this->boardPaths();
        $this->assertNotContains("/board/{$this->board->slug}", $readOnly);
        // 글 주소는 비회원 읽기 판정이다 — 목록이 없어도 읽기가 공개면 글 주소는 실린다(증분 색인과 같은 결과)
        $this->assertContains("/board/{$this->board->slug}/{$this->postId}", $readOnly);
    }

    /**
     * 게시판 권한 저장(BoardPermissionService)으로 `posts.list` 역할이 바뀌면 훅이 그 게시판에 한 번 난다.
     * 바뀌는 것이 없거나 다른 키(`posts.write`)만 바뀌면 0회다.
     *
     * @scenario actor=guest, list=denied, read=granted, access=allowed
     *
     * @effects list_role_change_fires_read_roles_hook
     *
     * @return void 반환값 없음
     */
    public function test_list_role_change_fires_read_roles_changed_once(): void
    {
        $service = app(BoardPermissionService::class);
        $service->ensureBoardPermissions($this->board, [
            'posts_list' => ['roles' => ['guest', 'user']],
            'posts_write' => ['roles' => ['user']],
        ]);
        $this->readChanged = [];

        $service->updateBoardPermissions($this->board, ['posts_list' => ['roles' => ['user']]], ['posts.list']);
        $this->assertSame([$this->board->slug], $this->readChanged, 'posts.list 역할 변경은 한 번 알린다');

        $this->readChanged = [];
        $service->updateBoardPermissions($this->board, ['posts_list' => ['roles' => ['user']]], ['posts.list']);
        $this->assertSame([], $this->readChanged, '바뀐 것이 없으면 알리지 않는다');

        $service->updateBoardPermissions($this->board, ['posts_write' => ['roles' => ['guest', 'user']]], ['posts.write']);
        $this->assertSame([], $this->readChanged, '목록·읽기 밖의 키는 알리지 않는다');
    }

    /**
     * 역할 관리 화면에서 비회원의 `posts.list` 만 바꿔도 게시판 주소가 사이트맵 색인에서 들고 난다(SeoBoardCacheListener 의 정규식).
     *
     * 게시판 주소의 색인 행은 이 리스너만 맞춘다.
     *
     * @scenario actor=guest, list=denied, read=granted, access=allowed
     *
     * @effects role_list_change_resyncs_sitemap
     *
     * @return void 반환값 없음
     */
    public function test_role_screen_list_only_change_resyncs_board_url_index(): void
    {
        $this->setGuestPermissions(['posts.read']);
        $listId = (int) Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$this->board->slug}.posts.list"],
            ['name' => ['ko' => 'posts.list', 'en' => 'posts.list'], 'type' => 'user']
        )->id;
        $indexed = fn (): bool => SitemapUrl::query()->where('resource_type', 'board')->where('resource_id', $this->board->id)->exists();

        $this->syncGuestPermissions(fn (array $ids): array => [...$ids, $listId]);
        $this->assertTrue($indexed(), '목록 보기만 주면 게시판 주소가 색인된다');

        $this->syncGuestPermissions(fn (array $ids): array => array_values(array_diff($ids, [$listId])));
        $this->assertFalse($indexed(), '목록 보기만 거두면 게시판 주소가 빠진다');
    }

    /**
     * 비회원의 `posts.list` 만 바뀐 역할 변경에 사이트맵 재생성을 예약한다(SeoBoardRegenerateListener 의 정규식).
     * 목록·읽기 밖의 키만 바뀌면 예약하지 않는다.
     *
     * 역할 저장으로 훅을 내면 두 리스너가 모두 예약해 한쪽이 다른 쪽을 가리므로 이 리스너만 부른다.
     *
     * @scenario actor=guest, list=denied, read=granted, access=allowed
     *
     * @effects role_list_change_resyncs_sitemap
     *
     * @return void 반환값 없음
     */
    public function test_role_list_only_change_schedules_sitemap_regeneration(): void
    {
        $guest = Role::where('identifier', 'guest')->firstOrFail();
        $listener = app(SeoBoardRegenerateListener::class);
        Bus::fake([GenerateSitemapJob::class]);

        $listener->onRolePermissionsSynced($guest, [], ["sirsoft-board.{$this->board->slug}.posts.write"]);
        Bus::assertNotDispatched(GenerateSitemapJob::class);

        $listener->onRolePermissionsSynced($guest, ["sirsoft-board.{$this->board->slug}.posts.list"], []);
        Bus::assertDispatchedTimes(GenerateSitemapJob::class, 1);
    }

    /**
     * 코어 역할 관리와 같은 경로로 비회원 역할의 권한을 바꾼다.
     *
     * @param  callable(array<int, int>): array<int, int>  $change  지금 권한 ID 목록을 받아 새 목록을 돌려주는 함수
     * @return void 반환값 없음
     */
    private function syncGuestPermissions(callable $change): void
    {
        $guest = Role::where('identifier', 'guest')->firstOrFail();
        $ids = $guest->permissions()->pluck('permissions.id')->map(fn ($id): int => (int) $id)->all();

        app(RoleService::class)->syncPermissions($guest, array_map(fn (int $id): array => ['id' => $id], $change($ids)));
        $this->resetPermissionMiddlewareCache();
    }
}
