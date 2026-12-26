<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Seo;

use App\Extension\HookManager;
use App\Jobs\GenerateSitemapJob;
use App\Models\SitemapUrl;
use App\Models\User;
use App\Seo\Contracts\SeoCacheManagerInterface;
use App\Seo\SeoCacheRegenerator;
use App\Support\ScreenUrl;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Modules\Sirsoft\Board\Listeners\SeoBoardCacheListener;
use Modules\Sirsoft\Board\Listeners\SeoBoardRegenerateListener;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Seo\BoardSitemapContributor;
use Modules\Sirsoft\Board\Services\BoardPermissionService;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 게시판(부모)-게시글(자식) 사이트맵 생명주기 회귀 테스트 (KVE-2026-2133)
 *
 * 수정 전: 게시판을 비활성화·삭제해도 그 게시판 게시글의 sitemap_urls(board_post) 행이 남아
 * Auto→Incremental 재생성이 그 URL 을 계속 공개 사이트맵에 내보냈다. 게시판 삭제는 게시글을
 * 일괄 하드삭제하면서 게시글별 after_delete 훅을 발화하지 않고, SEO 리스너는
 * board.after_delete·board.posts.before_force_delete 를 구독하지 않았다.
 */
class BoardSitemapLifecycleTest extends BoardTestCase
{
    private SeoBoardCacheListener $listener;

    /**
     * 게시판 재활성 재색인을 맡는 큐 리스너 (운영에서는 커밋 뒤 워커가 같은 인자로 실행한다)
     */
    private SeoBoardRegenerateListener $regenerate;

    private Board $otherBoard;

    /**
     * @var array<string, int> 역할별 게시글 ID (public_a, public_b, secret, blinded, deleted, other)
     */
    private array $posts = [];

    /**
     * 테스트 게시판 slug
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'kve-sitemap-lifecycle';
    }

    /**
     * 게시판 2개와 상태별 게시글을 만들고 공개 게시글을 색인합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(SeoCacheManagerInterface::class, Mockery::spy(SeoCacheManagerInterface::class));
        $this->app->instance(SeoCacheRegenerator::class, Mockery::spy(SeoCacheRegenerator::class));
        Bus::fake([GenerateSitemapJob::class]);
        Storage::fake('attachments');

        $this->listener = new SeoBoardCacheListener;
        $this->regenerate = new SeoBoardRegenerateListener;

        $this->otherBoard = Board::updateOrCreate(
            ['slug' => 'kve-sitemap-other'],
            $this->getDefaultBoardAttributes('kve-sitemap-other')
        );

        // 사이트맵은 비회원이 읽을 수 있는 게시판만 싣는다 — 이 시험의 두 게시판은
        // 「공개 게시판」이라는 전제이므로 비회원 읽기 권한을 명시한다.
        $this->setGuestPermissions(['posts.read']);
        $this->grantGuestReadOn($this->otherBoard->slug);
        DB::table('board_posts')->where('board_id', $this->otherBoard->id)->delete();
        $this->cleanSitemapRows();

        $this->posts = [
            'public_a' => $this->createTestPost(['title' => '공개 A']),
            'public_b' => $this->createTestPost(['title' => '공개 B']),
            'secret' => $this->createTestPost(['title' => '비밀', 'is_secret' => true]),
            'blinded' => $this->createTestPost(['title' => '블라인드', 'status' => 'blinded']),
            'deleted' => $this->createTestPost(['title' => '삭제', 'deleted_at' => now()]),
            'other' => $this->createTestPost(['title' => '다른 게시판', 'board_id' => $this->otherBoard->id]),
        ];

        // 공개 게시글만 증분 색인 (실제 게시글 훅 경로)
        $this->listener->onPostCreate(Post::find($this->posts['public_a']), $this->board->slug);
        $this->listener->onPostCreate(Post::find($this->posts['public_b']), $this->board->slug);
        $this->listener->onPostCreate(Post::find($this->posts['other']), $this->otherBoard->slug);
        $this->listener->onBoardUpdate($this->board->fresh(), [], $this->board->toArray());
        $this->regenerate->onBoardUpdate($this->board->fresh(), [], $this->board->toArray());
    }

    /**
     * 테스트가 만든 사이트맵 행과 보조 게시판을 정리합니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->cleanSitemapRows();
        try {
            Mockery::close();
        } finally {
            parent::tearDown();
        }
    }

    /**
     * 게시판 비활성화 시 그 게시판의 게시글 색인도 모두 빠지고, 다른 게시판 색인은 그대로다.
     *
     * @scenario lifecycle=deactivate
     *
     * @effects deactivated_board_posts_are_deindexed, other_board_index_is_untouched
     *
     * @return void 반환값 없음
     */
    public function test_deactivating_board_deindexes_its_posts(): void
    {
        $this->assertSame([$this->posts['public_a'], $this->posts['public_b']], $this->indexedPostIds($this->board));

        $snapshot = $this->board->fresh()->toArray();
        $this->board->update(['is_active' => false]);
        $this->listener->onBoardUpdate($this->board->fresh(), ['is_active' => false], $snapshot);
        $this->regenerate->onBoardUpdate($this->board->fresh(), ['is_active' => false], $snapshot);

        $this->assertSame([], $this->indexedPostIds($this->board), '비활성 게시판의 게시글 URL 이 색인에 남으면 안 됩니다.');
        $this->assertSame(0, $this->rowCount('board', (string) $this->board->id));
        $this->assertSame([$this->posts['other']], $this->indexedPostIds($this->otherBoard), '다른 게시판 색인은 그대로여야 합니다.');
    }

    /**
     * 재활성화 시 공개 게시글(게시 상태·비밀글 아님·미삭제)만 다시 색인된다.
     *
     * @scenario lifecycle=reactivate
     *
     * @effects reactivated_board_reindexes_public_posts_only
     *
     * @return void 반환값 없음
     */
    public function test_reactivating_board_reindexes_only_public_posts(): void
    {
        $snapshot = $this->board->fresh()->toArray();
        $this->board->update(['is_active' => false]);
        $this->listener->onBoardUpdate($this->board->fresh(), ['is_active' => false], $snapshot);
        $this->regenerate->onBoardUpdate($this->board->fresh(), ['is_active' => false], $snapshot);
        $this->assertSame([], $this->indexedPostIds($this->board));

        $snapshot = $this->board->fresh()->toArray();
        $this->board->update(['is_active' => true]);
        $this->listener->onBoardUpdate($this->board->fresh(), ['is_active' => true], $snapshot);
        $this->regenerate->onBoardUpdate($this->board->fresh(), ['is_active' => true], $snapshot);

        $this->assertSame(
            [$this->posts['public_a'], $this->posts['public_b']],
            $this->indexedPostIds($this->board),
            '비밀글·블라인드·삭제글은 재색인되면 안 됩니다.'
        );
    }

    /**
     * 비회원이 읽을 수 없는 게시판은 다시 켜도 글 주소를 색인하지 않는다.
     *
     * 사이트맵은 비회원이 읽는다. 게시판 주소는 이미 비회원 판정으로 빠지는데 재활성화의 글 재색인만
     * 판정 없이 돌면, 회원 전용 게시판을 껐다 켠 순간 그 게시판의 글 주소(글 번호)가 사이트맵에 실린다.
     *
     * @scenario lifecycle=reactivate
     *
     * @effects reactivated_guest_unreadable_board_keeps_posts_out_of_sitemap
     *
     * @return void 반환값 없음
     */
    public function test_reactivating_guest_unreadable_board_does_not_reindex_posts(): void
    {
        $snapshot = $this->board->fresh()->toArray();
        $this->board->update(['is_active' => false]);
        $this->listener->onBoardUpdate($this->board->fresh(), ['is_active' => false], $snapshot);
        $this->regenerate->onBoardUpdate($this->board->fresh(), ['is_active' => false], $snapshot);
        $this->assertSame([], $this->indexedPostIds($this->board));

        // 꺼 둔 사이 운영자가 비회원 읽기 권한을 거뒀다.
        $this->setGuestPermissions([]);

        $snapshot = $this->board->fresh()->toArray();
        $this->board->update(['is_active' => true]);
        $this->listener->onBoardUpdate($this->board->fresh(), ['is_active' => true], $snapshot);
        $this->regenerate->onBoardUpdate($this->board->fresh(), ['is_active' => true], $snapshot);

        $this->assertSame(
            [],
            $this->indexedPostIds($this->board),
            '비회원이 읽을 수 없는 게시판의 글이 재활성화로 색인됐습니다.'
        );
    }

    /**
     * 게시판 쪽에서 읽기 권한을 바꿔도 글 주소 색인이 따라간다 — 비회원을 빼면 걷어 내고, 다시 주면 되살린다.
     *
     * 글 색인 재정렬이 코어 역할 관리의 훅에만 걸려 있으면, 게시판 수정 화면(과 일괄 적용)에서 비회원 읽기를 빼도
     * 게시판 주소만 빠지고 글 주소는 사이트맵에 남는다. 게시판 권한 저장 경로가 같은 처리를 부른다.
     *
     * @scenario lifecycle=board_permission_change
     *
     * @effects board_permission_change_resyncs_post_index
     *
     * @return void 반환값 없음
     */
    public function test_changing_read_roles_from_the_board_side_resyncs_post_index(): void
    {
        $service = app(BoardPermissionService::class);
        $public = [$this->posts['public_a'], $this->posts['public_b']];
        sort($public);
        $this->assertSame($public, $this->indexedPostIds($this->board), '전제 — 공개 글 둘이 색인돼 있다.');

        // 게시판 수정 화면이 보내는 모양으로 비회원을 뺀다
        $service->updateBoardPermissions($this->board->fresh(), ['posts_read' => ['roles' => ['admin', 'user']]]);

        $this->assertSame([], $this->indexedPostIds($this->board), '비회원 읽기를 빼면 그 게시판의 글 주소가 색인에서 빠져야 한다.');
        Bus::assertDispatched(GenerateSitemapJob::class);
        $this->assertNotSame([], $this->indexedPostIds($this->otherBoard), '다른 게시판의 색인은 건드리지 않는다(대조군).');

        // 다시 주면 공개 글만 돌아온다
        $service->updateBoardPermissions($this->board->fresh(), ['posts_read' => ['roles' => ['admin', 'user', 'guest']]]);

        $this->assertSame($public, $this->indexedPostIds($this->board), '비회원 읽기를 다시 주면 공개 글 주소가 돌아와야 한다.');
    }

    /**
     * 게시판 행을 건드리지 않는 권한 변경(일괄 적용)에서도 게시판 주소 색인이 따라간다.
     *
     * 게시판 수정 화면은 게시판 행을 함께 저장해 게시판 주소가 그때 다시 판정되지만, 「저장 및 적용」(일괄 적용)은
     * 역할-권한 행만 맞춘다. 그 경로에서 게시판 주소가 남으면 비회원이 읽을 수 없는 게시판의 주소가 사이트맵에 실린다.
     *
     * @scenario lifecycle=board_permission_change
     *
     * @effects board_permission_change_resyncs_board_row
     *
     * @return void 반환값 없음
     */
    public function test_changing_read_roles_without_touching_the_board_row_resyncs_board_url(): void
    {
        $service = app(BoardPermissionService::class);
        $boardId = (string) $this->board->id;
        $this->assertSame(1, $this->rowCount('board', $boardId), '전제 — 게시판 주소가 색인돼 있다.');

        // 일괄 적용이 부르는 모양(선택한 키만) — 게시판 수정 훅(board.after_update)은 나지 않는다.
        // 1.3.3 — 게시판 주소는 목록 보기(posts.list), 글 주소는 글 읽기(posts.read)를 따른다. 읽기만 빼면 게시판 주소는 남고 글 주소만 빠진다
        $service->updateBoardPermissions($this->board->fresh(), ['posts.read' => ['roles' => ['admin', 'user']]], ['posts.read']);

        $this->assertSame(1, $this->rowCount('board', $boardId), '목록 보기가 남으면 게시판 주소는 남는다(1.3.3).');
        $this->assertSame([], $this->indexedPostIds($this->board), '비회원 읽기를 빼면 글 주소는 빠진다.');

        $service->updateBoardPermissions($this->board->fresh(), ['posts.list' => ['roles' => ['admin', 'user']]], ['posts.list']);

        $this->assertSame(0, $this->rowCount('board', $boardId), '비회원 목록 보기까지 빼면 게시판 주소도 색인에서 빠져야 한다.');

        $service->updateBoardPermissions($this->board->fresh(), ['posts.list' => ['roles' => ['admin', 'user', 'guest']]], ['posts.list']);
        $service->updateBoardPermissions($this->board->fresh(), ['posts.read' => ['roles' => ['admin', 'user', 'guest']]], ['posts.read']);

        $this->assertSame(1, $this->rowCount('board', $boardId), '비회원 목록 보기를 다시 주면 게시판 주소가 돌아와야 한다.');
    }

    /**
     * 재활성화 재색인은 글마다가 아니라 묶음으로 저장한다 — 공개 글 2건이 게시글 행 삽입 쿼리 1회로 들어간다.
     *
     * 글마다 색인하면 공개 글 수만 건 게시판에서 큐 작업 시간 제한을 넘겨 앞쪽 글만 색인된 채 실패한다.
     *
     * @scenario lifecycle=reactivate
     *
     * @effects reactivation_reindexes_in_batches, reactivated_board_reindexes_public_posts_only
     *
     * @return void 반환값 없음
     */
    public function test_reactivation_reindexes_posts_in_batches(): void
    {
        $snapshot = $this->board->fresh()->toArray();
        $this->board->update(['is_active' => false]);
        $this->listener->onBoardUpdate($this->board->fresh(), ['is_active' => false], $snapshot);
        $this->regenerate->onBoardUpdate($this->board->fresh(), ['is_active' => false], $snapshot);

        $postInserts = 0;
        DB::listen(function ($query) use (&$postInserts) {
            if (str_starts_with(strtolower($query->sql), 'insert into')
                && str_contains($query->sql, 'sitemap_urls')
                && in_array('board_post', $query->bindings, true)) {
                $postInserts++;
            }
        });

        $snapshot = $this->board->fresh()->toArray();
        $this->board->update(['is_active' => true]);
        $this->listener->onBoardUpdate($this->board->fresh(), ['is_active' => true], $snapshot);
        $this->regenerate->onBoardUpdate($this->board->fresh(), ['is_active' => true], $snapshot);

        $this->assertSame([$this->posts['public_a'], $this->posts['public_b']], $this->indexedPostIds($this->board));
        $this->assertSame(1, $postInserts, '공개 글 재색인은 묶음 삽입 1회여야 합니다(글마다 삽입 금지).');
    }

    /**
     * 활성 상태가 그대로인 게시판 수정은 게시글 색인을 전량 재작성하지 않는다.
     *
     * @scenario lifecycle=update_same_state
     *
     * @effects board_info_update_does_not_mass_reindex_posts
     *
     * @return void 반환값 없음
     */
    public function test_board_update_without_active_change_does_not_touch_post_index(): void
    {
        // 표지: 한 행을 지워 두고, 전량 재색인이 일어나면 되살아나는지 본다
        SitemapUrl::where('resource_type', 'board_post')->where('resource_id', (string) $this->posts['public_b'])->delete();

        $snapshot = $this->board->fresh()->toArray();
        $this->board->update(['name' => ['ko' => '이름만 변경', 'en' => 'Renamed']]);
        $this->listener->onBoardUpdate($this->board->fresh(), ['name' => '이름만 변경'], $snapshot);
        $this->regenerate->onBoardUpdate($this->board->fresh(), ['name' => '이름만 변경'], $snapshot);

        $this->assertSame([$this->posts['public_a']], $this->indexedPostIds($this->board));
    }

    /**
     * 게시판 삭제(실제 서비스 경로)는 게시판·게시글 색인을 모두 걷어낸다.
     *
     * @scenario lifecycle=delete
     *
     * @effects deleted_board_and_posts_are_deindexed, other_board_index_is_untouched
     *
     * @return void 반환값 없음
     */
    public function test_board_delete_removes_board_and_post_index(): void
    {
        $this->assertGreaterThan(0, $this->rowCount('board', (string) $this->board->id));
        $boardId = $this->board->id;

        $this->actingAs(User::factory()->create(['is_super' => true, 'status' => 'active']));
        app(BoardService::class)->deleteBoard($boardId);

        $this->assertSame(0, Post::withTrashed()->where('board_id', $boardId)->count());
        $this->assertSame(0, SitemapUrl::whereIn('resource_type', ['board', 'board_post'])
            ->where('loc', 'like', '%/board/'.$this->getTestBoardSlug().'%')->count(), '삭제된 게시판의 URL 이 색인에 남으면 안 됩니다.');
        $this->assertSame([$this->posts['other']], $this->indexedPostIds($this->otherBoard));
        Bus::assertDispatched(GenerateSitemapJob::class);
    }

    /**
     * 비활성·삭제된 게시판의 게시글은 게시글 훅(대기 중이던 잡 포함)으로도 다시 색인되지 않는다.
     *
     * @scenario lifecycle=post_hook
     *
     * @effects post_hook_does_not_reindex_under_inactive_or_missing_board
     *
     * @return void 반환값 없음
     */
    public function test_post_hook_does_not_index_under_inactive_or_missing_board(): void
    {
        $snapshot = $this->board->fresh()->toArray();
        $this->board->update(['is_active' => false]);
        $this->listener->onBoardUpdate($this->board->fresh(), ['is_active' => false], $snapshot);
        $this->regenerate->onBoardUpdate($this->board->fresh(), ['is_active' => false], $snapshot);

        $this->listener->onPostUpdate(Post::find($this->posts['public_a']), $this->board->slug);
        $this->assertSame([], $this->indexedPostIds($this->board), '비활성 게시판 게시글이 게시글 수정으로 재색인되면 안 됩니다.');

        // 게시판이 사라진 뒤 실행되는 대기 잡(속성 스냅샷으로 복원된 게시글)
        $this->listener->onPostUpdate(Post::find($this->posts['public_a']), 'kve-sitemap-missing-board');
        $this->assertSame(0, $this->rowCount('board_post', (string) $this->posts['public_a']));
    }

    /**
     * 생명주기 이벤트 후 증분 저장소의 게시판 URL 집합이 전체 재생성 기여자 결과와 같다.
     *
     * @scenario lifecycle=reactivate
     *
     * @effects incremental_store_matches_full_contributor
     *
     * @return void 반환값 없음
     */
    public function test_incremental_store_matches_full_contributor_after_lifecycle(): void
    {
        $snapshot = $this->board->fresh()->toArray();
        $this->board->update(['is_active' => false]);
        $this->listener->onBoardUpdate($this->board->fresh(), ['is_active' => false], $snapshot);
        $this->regenerate->onBoardUpdate($this->board->fresh(), ['is_active' => false], $snapshot);
        $this->assertSame($this->contributorLocs(), $this->storedLocs(), '비활성 직후 증분·전체 집합이 달라서는 안 됩니다.');

        $snapshot = $this->board->fresh()->toArray();
        $this->board->update(['is_active' => true]);
        $this->listener->onBoardUpdate($this->board->fresh(), ['is_active' => true], $snapshot);
        $this->regenerate->onBoardUpdate($this->board->fresh(), ['is_active' => true], $snapshot);
        $this->assertSame($this->contributorLocs(), $this->storedLocs(), '재활성 직후 증분·전체 집합이 달라서는 안 됩니다.');
    }

    /**
     * 개발자가 화면 주소 필터로 게시판 주소를 바꿔 두면 증분 색인(글 저장·게시판 수정·재활성 묶음)도 전체 재생성과
     * 같은 필터 주소를 쓴다 — 필터 전 주소가 섞이면 글을 저장할 때마다 사이트맵이 옛 주소로 덮인다.
     *
     * @scenario lifecycle=reactivate
     *
     * @effects incremental_index_follows_screen_url_filter
     *
     * @return void 반환값 없음
     */
    public function test_incremental_index_follows_screen_url_filter(): void
    {
        HookManager::addFilter(ScreenUrl::FILTER, fn (string $path, string $key, array $params) => match ($key) {
            'board.list' => '/community/'.$params['slug'],
            'board.post' => '/community/'.$params['slug'].'/'.$params['id'],
            default => $path,
        });

        try {
            $snapshot = $this->board->fresh()->toArray();
            $this->board->update(['is_active' => false]);
            $this->listener->onBoardUpdate($this->board->fresh(), ['is_active' => false], $snapshot);
            $this->regenerate->onBoardUpdate($this->board->fresh(), ['is_active' => false], $snapshot);

            $snapshot = $this->board->fresh()->toArray();
            $this->board->update(['is_active' => true]);
            $this->listener->onBoardUpdate($this->board->fresh(), ['is_active' => true], $snapshot);
            $this->regenerate->onBoardUpdate($this->board->fresh(), ['is_active' => true], $snapshot);
            $this->listener->onPostUpdate(Post::find($this->posts['public_a']), $this->board->slug);

            $prefix = '/community/'.$this->board->slug;
            $stored = SitemapUrl::where(fn ($q) => $q->where('resource_type', 'board')->where('resource_id', (string) $this->board->id))
                ->orWhere(fn ($q) => $q->where('resource_type', 'board_post')->whereIn('resource_id', [(string) $this->posts['public_a'], (string) $this->posts['public_b']]))
                ->pluck('loc')->sort()->values()->all();
            $expected = [];
            foreach (app(BoardSitemapContributor::class)->getUrlsLazy() as $entry) {
                $url = (string) ($entry['url'] ?? '');
                if ($url === $prefix || str_starts_with($url, $prefix.'/')) {
                    $expected[] = ScreenUrl::toAbsolute($url);
                }
            }
            sort($expected);

            $this->assertCount(3, $expected, '필터를 탄 기여자 주소(게시판 1 + 공개 글 2)가 있어야 합니다.');
            $this->assertSame($expected, $stored, '증분 색인 주소가 필터를 탄 전체 재생성 주소와 달라서는 안 됩니다.');
        } finally {
            HookManager::clearFilter(ScreenUrl::FILTER);
        }
    }

    /**
     * 게시판에 색인된 게시글 ID 목록을 반환합니다 (오름차순).
     *
     * @param  Board  $board  게시판
     * @return array<int, int> 게시글 ID 목록
     */
    private function indexedPostIds(Board $board): array
    {
        return SitemapUrl::where('resource_type', 'board_post')
            ->where('loc', 'like', '%/board/'.$board->slug.'/%')
            ->pluck('resource_id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();
    }

    /**
     * 리소스 행 개수를 셉니다.
     *
     * @param  string  $type  리소스 유형
     * @param  string  $id  리소스 ID
     * @return int 행 개수
     */
    private function rowCount(string $type, string $id): int
    {
        return SitemapUrl::where('resource_type', $type)->where('resource_id', $id)->count();
    }

    /**
     * 증분 저장소에 있는 이 게시판 URL(board·board_post) 집합을 반환합니다.
     *
     * @return array<int, string> 정렬된 loc 목록
     */
    private function storedLocs(): array
    {
        return SitemapUrl::whereIn('resource_type', ['board', 'board_post'])
            ->where('loc', 'like', '%/board/'.$this->getTestBoardSlug().'%')
            ->pluck('loc')
            ->sort()
            ->values()
            ->all();
    }

    /**
     * 전체 재생성 기여자가 이 게시판에 대해 내보내는 URL 집합을 반환합니다.
     *
     * @return array<int, string> 정렬된 loc 목록
     */
    private function contributorLocs(): array
    {
        $locs = [];
        foreach (app(BoardSitemapContributor::class)->getUrlsLazy() as $entry) {
            $url = (string) ($entry['url'] ?? '');
            if (str_starts_with($url, '/board/'.$this->getTestBoardSlug())) {
                // 색인이 쓰는 것과 같은 사이트 주소(app.url)로 만든다 — url() 은 앞 시험이 남긴 요청 주소를 따른다
                $locs[] = ScreenUrl::toAbsolute($url);
            }
        }
        sort($locs);

        return $locs;
    }

    /**
     * 이 테스트의 두 게시판 slug 에 해당하는 사이트맵 행을 지웁니다.
     *
     * @return void 반환값 없음
     */
    private function cleanSitemapRows(): void
    {
        SitemapUrl::whereIn('resource_type', ['board', 'board_post'])
            ->where(function ($q) {
                $q->where('loc', 'like', '%/board/kve-sitemap-%');
            })
            ->delete();
    }
}
