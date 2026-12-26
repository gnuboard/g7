<?php

namespace Modules\Sirsoft\Board\Tests\Feature\BoardGroup;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Seo\BoardSitemapContributor;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Support\BoardSitemapVisibility;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 그룹이 하나도 없는 사이트의 응답 — 수용 기준 1(그룹 도입 전과 같다).
 *
 * 게시판 모음은 게시판마다 새 키 `group: null` 하나만 더하고 메타 `groups` 를 싣지 않는다.
 * 최근글·새글·인기글·메뉴 응답에는 그룹 관련 키가 없다. 그룹 메인은 404 다.
 */
class BoardGroupNoGroupParityTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    /**
     * 테스트 환경 설정
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->createDefaultRoles();
        Cache::flush();

        DB::table('board_groups')->delete();
        $board = $this->makeBoard('gr941-parity', ['use_rss' => true]);
        // 비회원·회원 모두 읽을 수 없는 게시판 — 권한만으로 가려지는 집합의 대조군
        $hidden = $this->makeBoard('gr941-parity-hidden', ['use_rss' => true], false);
        $this->revokeAllRead($hidden);
        foreach ([[$board, '대조 글'], [$hidden, 'GR941-권한없는-글']] as [$target, $title]) {
            DB::table('board_posts')->insert([
                'board_id' => $target->id, 'title' => $title, 'content' => '본문', 'author_name' => '작성자',
                'ip_address' => '127.0.0.1', 'status' => 'published', 'trigger_type' => 'admin', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /**
     * 게시판 모음 — `group: null` 만 더해지고 메타가 없다.
     *
     * @scenario surface=board_index
     *
     * @effects no_group_site_parity
     *
     * @return void 반환값 없음
     */
    public function test_board_index_only_adds_null_group(): void
    {
        $response = $this->getJson('/api/modules/sirsoft-board/boards')->assertOk();

        $row = collect($response->json('data'))->firstWhere('slug', 'gr941-parity');
        $this->assertNotNull($row);
        $this->assertArrayHasKey('group', $row);
        $this->assertNull($row['group']);
        $this->assertNull($response->json('meta'));
    }

    /**
     * 다른 목록 응답에는 그룹 키가 없다.
     *
     * @scenario surface=recent_posts
     *
     * @effects no_group_site_parity
     *
     * @return void 반환값 없음
     */
    public function test_other_lists_carry_no_group_keys(): void
    {
        foreach ([
            '/api/modules/sirsoft-board/boards/posts/recent?limit=5',
            '/api/modules/sirsoft-board/boards/board-menu',
            '/api/modules/sirsoft-board/boards/new',
            '/api/modules/sirsoft-board/boards/popular?limit=5',
        ] as $url) {
            $content = $this->getJson($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('board_group', $content, $url);
            $this->assertStringNotContainsString('"group":', $content, $url);
        }
    }

    /**
     * 그룹 메인은 404 다.
     *
     * @scenario surface=group_main
     *
     * @effects no_group_site_parity
     *
     * @return void 반환값 없음
     */
    public function test_group_main_is_not_found(): void
    {
        $this->getJson('/api/modules/sirsoft-board/boards/groups/anything')->assertNotFound();
    }

    /**
     * 게시판 모음 — 비회원·회원에게 실리는 slug 집합이 「게시판 권한만으로 읽을 수 있는 활성 게시판」과 같다.
     *
     * @scenario surface=board_index
     *
     * @effects no_group_site_parity
     *
     * @return void 반환값 없음
     */
    public function test_board_index_slugs_match_permission_only_set(): void
    {
        foreach ([null, $this->makeMember()] as $viewer) {
            $this->app['auth']->forgetGuards();
            $request = $viewer ? $this->actingAs($viewer) : $this;
            $slugs = collect($request->getJson('/api/modules/sirsoft-board/boards')->assertOk()->json('data'))->pluck('slug')->sort()->values()->all();

            $this->assertSame($this->permissionReadableSlugs($viewer), $slugs);
            $this->assertNotContains('gr941-parity-hidden', $slugs);
        }
    }

    /**
     * 9 글 목록 — 응답에 그룹 키가 없고(`group` 이 있으면 null 뿐), 권한 없는 게시판은 지금처럼 401 이다.
     *
     * @scenario surface=post_list
     *
     * @effects no_group_site_parity
     *
     * @return void 반환값 없음
     */
    public function test_post_list_carries_no_group_keys(): void
    {
        $response = $this->getJson('/api/modules/sirsoft-board/boards/gr941-parity/posts')->assertOk();

        $this->assertStringContainsString('대조 글', $response->getContent());
        $this->assertNoGroupKeys($response->json());
        $this->getJson('/api/modules/sirsoft-board/boards/gr941-parity-hidden/posts')->assertStatus(401);
    }

    /**
     * 17 통합 검색 — 응답에 그룹 키가 없고, 게시판 필터 목록이 권한만으로 읽을 수 있는 집합과 같다.
     *
     * @scenario surface=search
     *
     * @effects no_group_site_parity
     *
     * @return void 반환값 없음
     */
    public function test_unified_search_carries_no_group_keys(): void
    {
        $member = $this->makeMember();
        $response = $this->actingAs($member)->getJson('/api/search?q=GR941&type=posts')->assertOk();

        $this->assertStringNotContainsString('GR941-권한없는-글', $response->getContent());
        $this->assertNoGroupKeys($response->json());

        $filter = collect(app(BoardService::class)->getActiveBoardsListForFilter($member))->pluck('slug')->sort()->values()->all();
        $this->assertSame($this->permissionReadableSlugs($member, true), $filter);
    }

    /**
     * 20 RSS — 통합 피드에 읽을 수 있는 게시판 글만 실리고, 권한 없는 게시판 피드는 지금처럼 404 다.
     *
     * @scenario surface=rss
     *
     * @effects no_group_site_parity
     *
     * @return void 반환값 없음
     */
    public function test_rss_matches_permission_only_set(): void
    {
        $feed = (string) $this->get('/modules/sirsoft-board/rss.xml')->assertOk()->getContent();

        $this->assertStringContainsString('대조 글', $feed);
        $this->assertStringNotContainsString('GR941-권한없는-글', $feed);
        $this->assertStringNotContainsString('board_group', $feed);
        $this->get('/modules/sirsoft-board/rss/gr941-parity.xml')->assertOk();
        $this->get('/modules/sirsoft-board/rss/gr941-parity-hidden.xml')->assertNotFound();
    }

    /**
     * 21 사이트맵 — 그룹 메인 주소가 없고, 게시판 주소는 비회원 권한만으로 정해진다.
     *
     * @scenario surface=sitemap
     *
     * @effects no_group_site_parity
     *
     * @return void 반환값 없음
     */
    public function test_sitemap_has_no_group_urls_and_follows_guest_permission(): void
    {
        $entries = collect(iterator_to_array(app(BoardSitemapContributor::class)->getUrlsLazy(), false));

        $this->assertSame([], $entries->where('resource_type', 'board_group')->all());
        $this->assertSame(0, $entries->filter(fn ($entry) => str_contains((string) $entry['url'], '/boards/group/'))->count());
        $urls = $entries->pluck('url')->implode("\n");
        $this->assertStringContainsString('gr941-parity', $urls);
        $this->assertStringNotContainsString('gr941-parity-hidden', $urls);
        $this->assertTrue(BoardSitemapVisibility::readableByGuest('gr941-parity'));
        $this->assertFalse(BoardSitemapVisibility::readableByGuest('gr941-parity-hidden'));
    }

    /**
     * 응답 키 모양 스냅숏 — 그룹 0개 사이트의 공개 응답 4종(게시판 모음·글 목록·통합 검색·인기 게시판)은 키 모양이 고정이다.
     * 새 그룹 키만 보던 검사(부채 D6)는 다른 키가 빠지거나 바뀌어도 초록이었다. 스냅숏의 기준은 1.3.2 응답 모양에 게시판 행의
     * `group`(null) 하나를 더한 것이다 — 이 판이 공개 리소스에 더한 키는 `group` 뿐이다(BoardResource·BoardCollection diff 대조).
     * 의도한 응답 변경이면 `G7_UPDATE_PARITY_SNAPSHOT=1` 로 한 번 돌려 스냅숏을 다시 쓰고, 그 diff 를 검토 대상으로 남긴다.
     *
     * @scenario surface=board_index
     *
     * @effects no_group_site_parity
     *
     * @return void 반환값 없음
     */
    public function test_public_response_key_shapes_match_snapshot(): void
    {
        $member = $this->makeMember();
        $shapes = [
            'boards_index' => $this->keyShape($this->getJson('/api/modules/sirsoft-board/boards')->assertOk()->json()),
            'post_list' => $this->keyShape($this->getJson('/api/modules/sirsoft-board/boards/gr941-parity/posts')->assertOk()->json()),
            'unified_search' => $this->keyShape($this->actingAs($member)->getJson('/api/search?q=GR941&type=posts')->assertOk()->json()),
            'popular_boards' => $this->keyShape($this->getJson('/api/modules/sirsoft-board/boards/popular-boards')->assertOk()->json()),
        ];

        $file = __DIR__.'/snapshots/no_group_parity_shapes.json';
        if (getenv('G7_UPDATE_PARITY_SNAPSHOT') === '1') {
            @mkdir(dirname($file), 0775, true);
            file_put_contents($file, json_encode($shapes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        }

        $this->assertFileExists($file, '스냅숏이 없다 — G7_UPDATE_PARITY_SNAPSHOT=1 로 만든다');
        $expected = json_decode((string) file_get_contents($file), true);
        foreach ($shapes as $name => $shape) {
            $this->assertSame($expected[$name] ?? null, $shape, "{$name} 응답 키 모양이 바뀌었다 — 의도한 변경이면 스냅숏을 다시 쓰고 검토한다");
        }
    }

    /**
     * 응답 JSON 의 키 모양(정렬된 키 경로, 배열 칸은 `[]` 로 접음)을 만듭니다. 값이 아니라 키만 본다.
     *
     * @param  mixed  $node  응답 JSON
     * @param  string  $path  현재 경로
     * @param  array<int, string>  $acc  누적
     * @return array<int, string> 정렬된 키 경로
     */
    private function keyShape(mixed $node, string $path = '$', array &$acc = []): array
    {
        if (is_array($node)) {
            foreach ($node as $key => $value) {
                $child = is_int($key) ? "{$path}[]" : "{$path}.{$key}";
                $acc[$child] = true;
                $this->keyShape($value, $child, $acc);
            }
        }

        $keys = array_keys($acc);
        sort($keys);

        return $keys;
    }

    /**
     * 게시판 권한만으로(그룹 판정 없이) 읽을 수 있는 활성 게시판 slug — 그룹 0개 사이트의 기준 집합.
     *
     * @param  User|null  $viewer  열람자 (null 이면 비회원)
     * @param  bool  $searchOnly  통합 검색 대상(use_search)만 볼지
     * @return array<int, string> 정렬된 slug
     */
    private function permissionReadableSlugs(?User $viewer, bool $searchOnly = false): array
    {
        $identifier = fn (Board $board) => "sirsoft-board.{$board->slug}.posts.read";

        return Board::query()->where('is_active', true)
            ->when($searchOnly, fn ($q) => $q->where('use_search', true))
            ->get()
            ->filter(fn (Board $board) => $viewer
                ? $viewer->fresh()->hasPermission($identifier($board))
                : Role::where('identifier', 'guest')->first()->permissions()->where('identifier', $identifier($board))->exists())
            ->pluck('slug')->sort()->values()->all();
    }

    /**
     * 응답 JSON 어디에도 그룹 관련 키가 없는지(`group` 키는 null 만 허용) 확인합니다.
     *
     * @param  mixed  $node  응답 JSON (배열 트리)
     * @param  string  $path  현재 경로 (실패 메시지용)
     * @return void 반환값 없음
     */
    private function assertNoGroupKeys(mixed $node, string $path = '$'): void
    {
        if (! is_array($node)) {
            return;
        }

        foreach ($node as $key => $value) {
            if (is_string($key)) {
                $this->assertNotContains($key, ['groups', 'board_group', 'board_group_id', 'board_groups'], "{$path}.{$key} — 그룹 0개 사이트에 그룹 키가 실렸다");
                if ($key === 'group') {
                    $this->assertNull($value, "{$path}.group 은 null 이어야 한다");
                }
            }
            $this->assertNoGroupKeys($value, "{$path}.{$key}");
        }
    }

    /**
     * 한 게시판의 글 읽기 권한을 모든 역할에서 뗍니다 — 게시판 기본 ACL(ensureBoardPermissions)이 비회원·회원에게 붙인 것까지.
     *
     * @param  Board  $board  게시판
     * @return void 반환값 없음
     */
    private function revokeAllRead(Board $board): void
    {
        // 1.3.3 — 목록 보기(posts.list)가 나뉘었다. 「아무도 못 보는 게시판」은 목록 보기도 함께 뗀다(사이트맵은 목록 보기로 게시판 주소를 싣는다)
        $permissionIds = Permission::whereIn('identifier', ["sirsoft-board.{$board->slug}.posts.read", "sirsoft-board.{$board->slug}.posts.list"])->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        PermissionMiddleware::clearGuestRoleCache();
    }
}
