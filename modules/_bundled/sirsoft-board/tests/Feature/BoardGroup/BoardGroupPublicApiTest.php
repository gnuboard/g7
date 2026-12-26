<?php

namespace Modules\Sirsoft\Board\Tests\Feature\BoardGroup;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Jobs\GenerateSitemapJob;
use App\Models\SitemapUrl;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Seo\BoardSitemapContributor;
use Modules\Sirsoft\Board\Services\BoardSettingsService;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 게시판 그룹 사용자 표면 — 그룹 메인 API·게시판 모음 메타·최근글 묶음·사이트맵.
 *
 * 공개 그룹은 누구에게나 보이고, 제한 그룹은 명단 회원에게만 보인다. 비회원 401, 명단 밖 회원 403,
 * 없는·사용 안 함 그룹 404. 게시판 모음 메타는 볼 수 있는 그룹만 싣고, 그룹이 없으면 메타 자체가 없다(수용 기준 1).
 */
class BoardGroupPublicApiTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    private const BASE = '/api/modules/sirsoft-board/boards';

    private BoardGroup $open;

    private BoardGroup $vip;

    private Board $openBoard;

    private Board $vipBoard;

    private User $listed;

    private User $outsider;

    /**
     * 테스트 환경 설정
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->createDefaultRoles();

        $this->listed = $this->makeMember();
        $this->outsider = $this->makeMember();
        $this->open = $this->makeGroup('gr941-pub-open');
        $this->vip = $this->makeGroup('gr941-pub-vip', [
            'use_access_restriction' => true,
            'access_user_uuids' => [$this->listed->uuid],
        ]);
        $this->openBoard = $this->putBoardInGroup($this->makeBoard('gr941-pub-free'), $this->open);
        $this->vipBoard = $this->putBoardInGroup($this->makeBoard('gr941-pub-vipb'), $this->vip);
    }

    /**
     * 공개 그룹 메인은 비회원에게 200 이고 게시판을 순서대로 싣는다. 없는 그룹·사용 안 함 그룹은 404.
     *
     * @scenario surface=group_main
     *
     * @effects group_main_statuses
     *
     * @return void 반환값 없음
     */
    public function test_open_group_main_and_not_found(): void
    {
        $this->getJson(self::BASE.'/groups/gr941-pub-open')->assertOk()
            ->assertJsonPath('data.slug', 'gr941-pub-open')
            ->assertJsonPath('data.boards.0.slug', 'gr941-pub-free');

        $this->getJson(self::BASE.'/groups/gr941-none')->assertNotFound();

        $this->open->update(['is_active' => false]);
        $this->getJson(self::BASE.'/groups/gr941-pub-open')->assertNotFound();
    }

    /**
     * 제한 그룹 메인 — 비회원 401, 명단 밖 회원 403, 명단 회원 200.
     *
     * @scenario surface=group_main
     *
     * @effects group_main_statuses
     *
     * @return void 반환값 없음
     */
    public function test_restricted_group_main_statuses(): void
    {
        $url = self::BASE.'/groups/gr941-pub-vip';

        $this->getJson($url)->assertStatus(401);
        $this->actingAs($this->outsider)->getJson($url)->assertStatus(403);
        $this->actingAs($this->listed)->getJson($url)->assertOk()->assertJsonPath('data.boards.0.slug', 'gr941-pub-vipb');
    }

    /**
     * 게시판 모음 — 비회원에게 제한 게시판·제한 그룹 이름이 없고, 명단 회원에게는 있다.
     *
     * @scenario surface=board_index
     *
     * @effects board_index_groups_meta_visible_only
     *
     * @return void 반환값 없음
     */
    public function test_board_index_hides_restricted_group_from_outsiders(): void
    {
        $guest = $this->getJson(self::BASE)->assertOk();
        $this->assertNotContains('gr941-pub-vipb', collect($guest->json('data'))->pluck('slug')->all());
        $this->assertSame(['gr941-pub-open'], collect($guest->json('meta.groups'))->pluck('slug')->all());

        $member = $this->actingAs($this->listed)->getJson(self::BASE)->assertOk();
        $this->assertContains('gr941-pub-vipb', collect($member->json('data'))->pluck('slug')->all());
        $this->assertContains('gr941-pub-vip', collect($member->json('meta.groups'))->pluck('slug')->all());
    }

    /**
     * 그룹이 하나도 없으면 게시판 모음에 그룹 메타가 없다(수용 기준 1).
     *
     * @scenario surface=board_index
     *
     * @effects no_group_site_parity
     *
     * @return void 반환값 없음
     */
    public function test_no_group_site_has_no_groups_meta(): void
    {
        BoardGroup::query()->update(['is_active' => false]);

        $response = $this->getJson(self::BASE)->assertOk();
        $this->assertNull($response->json('meta.groups'));
    }

    /**
     * 최근글 그룹 묶음 — 제한 그룹 게시판 글은 명단 밖 사람에게 0건, `boards` 와 함께 보내면 422.
     *
     * @scenario surface=recent_posts
     *
     * @effects recent_posts_by_group
     *
     * @return void 반환값 없음
     */
    public function test_recent_posts_by_group(): void
    {
        $this->insertPost($this->vipBoard, '그룹 VIP 글');
        $this->insertPost($this->openBoard, '그룹 자유 글');

        $titles = fn ($response) => collect($response->json('data'))->pluck('title')->filter()->all();

        $guest = $this->getJson(self::BASE.'/posts/recent?board_group=gr941-pub-vip&limit=5')->assertOk();
        $this->assertNotContains('그룹 VIP 글', $titles($guest));

        $open = $this->getJson(self::BASE.'/posts/recent?board_group=gr941-pub-open&limit=5')->assertOk();
        $this->assertNotContains('그룹 VIP 글', $titles($open));
        $this->assertContains('그룹 자유 글', $titles($open));

        $member = $this->actingAs($this->listed)->getJson(self::BASE.'/posts/recent?board_group=gr941-pub-vip&limit=5')->assertOk();
        $this->assertContains('그룹 VIP 글', $titles($member));

        $this->getJson(self::BASE.'/posts/recent?board_group=gr941-pub-open&boards[]=gr941-pub-free')->assertStatus(422);
    }

    /**
     * 사이트맵 — 공개 그룹 메인은 싣고 제한 그룹 메인·제한 게시판은 싣지 않는다.
     *
     * @scenario surface=sitemap
     *
     * @effects sitemap_group_urls
     *
     * @return void 반환값 없음
     */
    public function test_sitemap_skips_restricted_group(): void
    {
        $urls = collect(iterator_to_array(app(BoardSitemapContributor::class)->getUrlsLazy(), false))->pluck('url')->all();

        $this->assertContains('/boards/group/gr941-pub-open', $urls);
        $this->assertNotContains('/boards/group/gr941-pub-vip', $urls);
        $this->assertEmpty(array_filter($urls, fn ($u) => str_contains($u, 'gr941-pub-vipb')));
    }

    /**
     * 사이트맵 증분 색인 — 그룹을 만들거나 제한을 켜고 끄거나 지우면, 전체 재생성을 기다리지 않고
     * 그룹 메인 주소 행이 따라 생기고 빠진다(브라우저 실측 T10-a 에서 전체 재생성 전까지 빠져 있던 것을 잠근다).
     *
     * @scenario surface=sitemap
     *
     * @effects sitemap_group_index_follows_state
     *
     * @return void 반환값 없음
     */
    public function test_group_main_sitemap_index_follows_group_state(): void
    {
        Queue::fake([GenerateSitemapJob::class]);
        $admin = $this->makeSuperAdmin();
        $row = fn (int $id) => SitemapUrl::query()->where('resource_type', 'board_group')->where('resource_id', $id)->first();

        $id = $this->actingAs($admin)->postJson('/api/modules/sirsoft-board/admin/board-groups', [
            'slug' => 'gr941-sm', 'name' => ['ko' => '사이트맵', 'en' => 'Sitemap'],
        ])->assertStatus(201)->json('data.id');
        $this->assertNotNull($row($id));
        $this->assertStringContainsString('/boards/group/gr941-sm', (string) $row($id)->loc);

        $this->actingAs($admin)->putJson("/api/modules/sirsoft-board/admin/board-groups/{$id}/access", [
            'use_access_restriction' => true, 'access_role_ids' => [], 'access_user_uuids' => [],
        ])->assertOk();
        $this->assertNull($row($id), '제한을 켜면 그룹 메인이 사이트맵에서 빠진다');

        $this->actingAs($admin)->putJson("/api/modules/sirsoft-board/admin/board-groups/{$id}/access", [
            'use_access_restriction' => false, 'access_role_ids' => [], 'access_user_uuids' => [],
        ])->assertOk();
        $this->assertNotNull($row($id), '제한을 끄면 다시 실린다');

        $this->actingAs($admin)->putJson("/api/modules/sirsoft-board/admin/board-groups/{$id}", ['is_active' => false])->assertOk();
        $this->assertNull($row($id), '사용 안 함 그룹은 싣지 않는다');

        $this->actingAs($admin)->deleteJson("/api/modules/sirsoft-board/admin/board-groups/{$id}", ['boards_action' => 'release'])->assertOk();
        $this->assertNull($row($id));
        Queue::assertPushed(GenerateSitemapJob::class);
    }

    /**
     * 그룹 메인 응답의 게시판은 보는 사람이 읽을 수 있는 활성 게시판만, 표시 순서(display_order)대로 싣는다.
     *
     * 픽스처는 id 순과 표시 순서를 뒤집어 두고, 비회원 읽기가 없는 게시판·사용 안 함 게시판을 하나씩 섞는다.
     *
     * @scenario surface=group_main
     *
     * @effects group_main_lists_readable_boards_in_order
     *
     * @return void 반환값 없음
     */
    public function test_group_main_lists_only_readable_boards_in_display_order(): void
    {
        $this->putBoardInGroup($this->makeBoard('gr941-pub-late', ['display_order' => 9]), $this->open);
        $this->putBoardInGroup($this->makeBoard('gr941-pub-first', ['display_order' => 0]), $this->open);
        $this->putBoardInGroup($this->membersOnlyBoard(), $this->open);
        $this->putBoardInGroup($this->makeBoard('gr941-pub-off', ['display_order' => 1, 'is_active' => false]), $this->open);
        $this->openBoard->update(['display_order' => 5]);

        $slugs = fn ($response) => array_column($response->assertOk()->json('data.boards'), 'slug');

        $this->assertSame(
            ['gr941-pub-first', 'gr941-pub-free', 'gr941-pub-late'],
            $slugs($this->getJson(self::BASE.'/groups/gr941-pub-open')),
            '비회원에게는 읽기 권한이 없는 게시판·사용 안 함 게시판이 빠지고 표시 순서대로 나와야 한다'
        );

        $this->assertSame(
            ['gr941-pub-first', 'gr941-pub-members', 'gr941-pub-free', 'gr941-pub-late'],
            $slugs($this->actingAs($this->outsider)->getJson(self::BASE.'/groups/gr941-pub-open')),
            '회원 읽기가 있는 게시판은 회원에게 표시 순서 자리에 나와야 한다'
        );
    }

    /**
     * 그룹 최근글 묶음(group=true) — 그룹에서 읽을 수 있는 게시판마다 한 묶음을 표시 순서대로 싣고,
     * 묶는 게시판 수는 `limits.group_main_boards_max`(S11) 에서 자른다.
     *
     * @scenario surface=recent_posts
     *
     * @effects recent_posts_by_group_bundled_and_capped
     *
     * @return void 반환값 없음
     */
    public function test_recent_posts_by_group_bundles_boards_in_order_up_to_cap(): void
    {
        $late = $this->putBoardInGroup($this->makeBoard('gr941-pub-late', ['display_order' => 9]), $this->open);
        $first = $this->putBoardInGroup($this->makeBoard('gr941-pub-first', ['display_order' => 0]), $this->open);
        $members = $this->putBoardInGroup($this->membersOnlyBoard(), $this->open);
        $this->openBoard->update(['display_order' => 5]);
        foreach ([$late, $first, $members, $this->openBoard] as $board) {
            $this->insertPost($board, $board->slug.' 글');
        }

        $url = self::BASE.'/posts/recent?board_group=gr941-pub-open&group=true&limit=5';
        $bundles = $this->getJson($url)->assertOk()->json('data');

        $this->assertSame(
            ['gr941-pub-first', 'gr941-pub-free', 'gr941-pub-late'],
            array_column(array_column($bundles, 'board'), 'slug'),
            '비회원 묶음은 읽을 수 있는 게시판만 표시 순서대로'
        );
        foreach ($bundles as $bundle) {
            $this->assertSame([$bundle['board']['slug']], array_values(array_unique(array_column($bundle['posts'], 'board_slug'))), '묶음마다 그 게시판 글만');
        }

        config(['sirsoft-board.limits.group_main_boards_max' => 2]);
        $capped = $this->getJson($url)->assertOk()->json('data');

        $this->assertSame(
            ['gr941-pub-first', 'gr941-pub-free'],
            array_column(array_column($capped, 'board'), 'slug'),
            '상한(group_main_boards_max) 을 넘는 게시판은 표시 순서 뒤쪽부터 빠져야 한다'
        );

        // 빠진 게시판은 그룹 응답이 알려 준다 — 모르면 화면이 글이 있는 게시판을 「글 없음」으로 그린다
        $this->assertSame(
            ['gr941-pub-first' => true, 'gr941-pub-free' => true, 'gr941-pub-late' => false],
            array_column($this->getJson(self::BASE.'/groups/gr941-pub-open')->assertOk()->json('data.boards'), 'recent_included', 'slug')
        );
    }

    /**
     * 회원만 읽는 게시판(표시 순서 3)을 만듭니다 — 비회원 역할의 글 읽기 연결을 걷어 낸다.
     *
     * @return Board 게시판
     */
    private function membersOnlyBoard(): Board
    {
        // guestRead: false 가 비회원 읽기 연결을 걷는다(도우미가 보장 — BoardGroupAccessGateTest 가 잠근다)
        return $this->makeBoard('gr941-pub-members', ['display_order' => 3], false);
    }

    /**
     * 게시글을 바로 넣습니다.
     *
     * @param  Board  $board  게시판
     * @param  string  $title  제목
     * @return void 반환값 없음
     */
    private function insertPost(Board $board, string $title): void
    {
        DB::table('board_posts')->insert([
            'board_id' => $board->id,
            'title' => $title,
            'content' => '본문',
            'author_name' => '작성자',
            'ip_address' => '127.0.0.1',
            'status' => 'published',
            'trigger_type' => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * 그룹 메인 SEO 메타 — 모듈 기본값이 `{group_name}`·`{group_description}` 이고, 환경설정 SEO 탭 저장이 두 값을 받아 저장한다.
     *
     * @scenario surface=group_main
     *
     * @effects group_main_seo_settings
     *
     * @return void 반환값 없음
     */
    public function test_group_seo_meta_settings_default_and_save(): void
    {
        $service = app(BoardSettingsService::class);
        $defaults = json_decode((string) file_get_contents((string) $service->getSettingsDefaultsPath()), true);
        $this->assertSame('{group_name}', $defaults['defaults']['seo']['meta_board_group_title'] ?? null);
        $this->assertSame('{group_description}', $defaults['defaults']['seo']['meta_board_group_description'] ?? null);

        $admin = $this->createAdminUser(['sirsoft-board.settings.read', 'sirsoft-board.settings.update']);
        $this->actingAs($admin)->putJson('/api/modules/sirsoft-board/admin/settings', [
            '_tab' => 'seo',
            'seo' => [
                'meta_board_group_title' => 'GR941 {group_name} 모음',
                'meta_board_group_description' => 'GR941 {group_description} 소개',
            ],
        ])->assertOk();

        $saved = $this->actingAs($admin)->getJson('/api/modules/sirsoft-board/admin/settings/seo')->assertOk();
        $this->assertSame('GR941 {group_name} 모음', $saved->json('data.settings.meta_board_group_title'));
        $this->assertSame('GR941 {group_description} 소개', $saved->json('data.settings.meta_board_group_description'));

        // 형식 검증도 같은 규칙을 탄다 — 문자열이 아니면 422
        $this->actingAs($admin)->putJson('/api/modules/sirsoft-board/admin/settings', [
            '_tab' => 'seo',
            'seo' => ['meta_board_group_title' => ['배열은 안 된다']],
        ])->assertStatus(422)->assertJsonValidationErrors(['seo.meta_board_group_title']);
    }
}
