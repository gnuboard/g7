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
use Modules\Sirsoft\Board\Models\Attachment;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Models\PostLink;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Support\BoardGroupAccess;
use Modules\Sirsoft\Board\Support\BoardReadGate;
use Modules\Sirsoft\Board\Support\BoardSitemapVisibility;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 제한 그룹 게시판의 노출 경로 — 계획 7-1 의 「게이트 적용」·「미들웨어」 행.
 *
 * 명단 밖 회원·비회원에게 제한 그룹 게시판·글이 0건이고, 명단 회원에게는 보인다.
 * 다중 게시판 경로는 목록에서 빠지는지, 단건 경로는 401/403 인지 본다.
 */
class BoardGroupExposureTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    private const SECRET_TITLE = 'GR941-제한그룹-비밀글';

    private const OPEN_TITLE = 'GR941-공개게시판-글';

    private BoardGroup $vip;

    private Board $vipBoard;

    private Board $openBoard;

    private User $listed;

    private User $outsider;

    private int $vipPostId;

    private int $vipCommentId;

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

        $this->listed = $this->makeMember();
        $this->outsider = $this->makeMember();
        $this->openBoard = $this->makeBoard('gr941-exp-open', ['use_rss' => true]);
        $this->vipBoard = $this->makeBoard('gr941-exp-vip', ['use_rss' => true]);
        foreach ([$this->openBoard, $this->vipBoard] as $board) {
            $this->grantUserRoleBoardPermissions($board, ['posts.read', 'comments.read', 'attachments.download']);
        }

        $this->vip = $this->makeGroup('gr941-exp', [
            'use_access_restriction' => true,
            'access_user_uuids' => [$this->listed->uuid],
        ]);
        $this->vipBoard = $this->putBoardInGroup($this->vipBoard, $this->vip);

        $this->vipPostId = $this->insertPost($this->vipBoard, self::SECRET_TITLE);
        $this->insertPost($this->openBoard, self::OPEN_TITLE);
        $this->vipCommentId = DB::table('board_comments')->insertGetId([
            'board_id' => $this->vipBoard->id,
            'post_id' => $this->vipPostId,
            'user_id' => $this->outsider->id,
            'author_name' => '작성자',
            'content' => '제한 그룹 댓글',
            'ip_address' => '127.0.0.1',
            'status' => 'published',
            'depth' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * 다중 게시판 경로 — 7-1 의 1·2·6·7·8·19 행.
     *
     * @return array<string, array{0: string}> 경로 이름 → [요청 주소]
     */
    public static function multiBoardEndpoints(): array
    {
        return [
            '1 게시판 모음' => ['/api/modules/sirsoft-board/boards'],
            '2 헤더 게시판 메뉴' => ['/api/modules/sirsoft-board/boards/board-menu'],
            '6 최근글' => ['/api/modules/sirsoft-board/boards/posts/recent?limit=20'],
            '7 인기글' => ['/api/modules/sirsoft-board/boards/popular?limit=20'],
            '8 인기 게시판' => ['/api/modules/sirsoft-board/boards/popular-boards?limit=20'],
            '19 새글 모음' => ['/api/modules/sirsoft-board/boards/new'],
        ];
    }

    // @scenario surface=board_group_restriction, access=denied
    /**
     * 다중 게시판 경로에서 명단 밖 회원·비회원에게 제한 게시판이 0건이다.
     *
     * @param  string  $url  경로
     *
     * @scenario subject=outsider, access=denied
     *
     * @effects multi_board_paths_hide_restricted, group_restricted_boards_follow_cross_board_gate
     *
     * @return void 반환값 없음
     */
    #[DataProvider('multiBoardEndpoints')]
    public function test_multi_board_endpoint_hides_restricted_board(string $url): void
    {
        $this->assertStringNotContainsString('gr941-exp-vip', $this->getJson($url)->assertOk()->getContent());
        $this->assertStringNotContainsString(self::SECRET_TITLE, $this->getJson($url)->getContent());

        $outsider = $this->actingAs($this->outsider)->getJson($url)->assertOk()->getContent();
        $this->assertStringNotContainsString('gr941-exp-vip', $outsider);
        $this->assertStringNotContainsString(self::SECRET_TITLE, $outsider);

        // 대조군 — 같은 경로에 공개 게시판은 실린다(빈 응답으로 통과하지 않게)
        $this->assertStringContainsString('gr941-exp-open', $outsider);
    }

    // @scenario surface=board_group_restriction, access=allowed
    /**
     * 명단 회원에게는 다중 게시판 경로 여섯 곳(1·2·6·7·8·19) 모두에 제한 게시판(또는 그 글)이 보인다 — 과차단 회귀의 대조군.
     * 대조군이 1·2·19 에만 있던 것(부채 D7)을 숨김 시험과 같은 경로 목록으로 넓혔다.
     *
     * @param  string  $url  경로
     *
     * @scenario subject=listed_user, access=allowed
     *
     * @effects multi_board_paths_hide_restricted, group_restricted_boards_follow_cross_board_gate
     *
     * @return void 반환값 없음
     */
    #[DataProvider('multiBoardEndpoints')]
    public function test_listed_member_sees_restricted_board(string $url): void
    {
        $content = $this->actingAs($this->listed)->getJson($url)->assertOk()->getContent();

        $this->assertTrue(
            str_contains($content, 'gr941-exp-vip') || str_contains($content, self::SECRET_TITLE),
            "명단 회원에게 제한 게시판이 안 보인다(과차단): {$url}"
        );
    }

    /**
     * 단건 경로 — 7-1 의 3·9·10·11·16 행. 비회원 401, 명단 밖 회원 403, 명단 회원 200.
     *
     * @scenario subject=outsider, access=denied
     *
     * @effects single_board_paths_gated
     *
     * @return void 반환값 없음
     */
    public function test_single_board_endpoints_are_gated(): void
    {
        $slug = $this->vipBoard->slug;
        $id = $this->vipPostId;
        $cases = [
            '3 게시판 정보' => "/api/modules/sirsoft-board/boards/{$slug}",
            '9 글 목록' => "/api/modules/sirsoft-board/boards/{$slug}/posts",
            '10 글 상세' => "/api/modules/sirsoft-board/boards/{$slug}/posts/{$id}",
            '10 이전/다음' => "/api/modules/sirsoft-board/boards/{$slug}/posts/{$id}/navigation",
            '11 댓글' => "/api/modules/sirsoft-board/boards/{$slug}/posts/{$id}/comments",
        ];

        foreach ($cases as $label => $url) {
            $this->app['auth']->forgetGuards();
            $this->assertSame(401, $this->getJson($url)->status(), "비회원 {$label}");
            $this->assertSame(403, $this->actingAs($this->outsider)->getJson($url)->status(), "명단 밖 {$label}");
            $this->assertSame(200, $this->actingAs($this->listed)->getJson($url)->status(), "명단 회원 {$label}");
        }

        // 16 글쓰기 — 쓰기 권한이 있어도 명단 밖이면 막힌다(S1)
        $this->grantUserRoleBoardPermissions($this->vipBoard, ['posts.write']);
        $this->actingAs($this->outsider)->postJson("/api/modules/sirsoft-board/boards/{$slug}/posts", [
            'title' => '명단 밖 글쓰기',
            'content' => '본문',
        ])->assertStatus(403);
    }

    /**
     * 20 RSS — 통합 피드와 게시판 피드에 제한 그룹 글이 없다(S2 비회원 고정).
     *
     * @scenario subject=guest, access=denied
     *
     * @effects rss_sitemap_exclude_restricted
     *
     * @return void 반환값 없음
     */
    public function test_rss_feeds_exclude_restricted_group(): void
    {
        $combined = $this->get('/modules/sirsoft-board/rss.xml');
        $this->assertStringNotContainsString(self::SECRET_TITLE, (string) $combined->getContent());

        $this->get("/modules/sirsoft-board/rss/{$this->vipBoard->slug}.xml")->assertNotFound();
    }

    /**
     * 21 사이트맵 — 제한 그룹 게시판은 비회원이 읽을 수 없는 게시판으로 판정된다.
     *
     * @scenario subject=guest, access=denied
     *
     * @effects rss_sitemap_exclude_restricted
     *
     * @return void 반환값 없음
     */
    public function test_sitemap_visibility_excludes_restricted_board(): void
    {
        $this->assertFalse(BoardSitemapVisibility::readableByGuest($this->vipBoard->slug));
        $this->assertTrue(BoardSitemapVisibility::readableByGuest($this->openBoard->slug));
    }

    /**
     * 26·27 마이페이지 — 명단 밖 회원의 내 댓글 목록에 제한 그룹 게시판 댓글이 없다(D7). 제한을 풀면 다시 보인다.
     *
     * @scenario subject=outsider, access=denied
     *
     * @effects my_lists_follow_read_gate
     *
     * @return void 반환값 없음
     */
    public function test_my_comments_exclude_unreadable_group_board(): void
    {
        $restricted = $this->actingAs($this->outsider)->getJson('/api/modules/sirsoft-board/me/my-comments')->assertOk();
        $this->assertStringNotContainsString('제한 그룹 댓글', $restricted->getContent());

        $this->vip->update(['use_access_restriction' => false]);
        BoardGroupAccess::flush();
        Cache::flush();

        $open = $this->actingAs($this->outsider)->getJson('/api/modules/sirsoft-board/me/my-comments')->assertOk();
        $this->assertStringContainsString('제한 그룹 댓글', $open->getContent());
    }

    /**
     * 12 첨부 다운로드 — 비회원 401, 명단 밖 회원 403, 명단 회원은 권한 단계를 지난다(파일이 없어 404 일 수 있다).
     *
     * 비회원에게도 다운로드 권한을 줘, 막힌 이유가 게시판 권한이 아니라 그룹 제한임을 보인다.
     *
     * @scenario subject=outsider, access=denied
     *
     * @effects single_board_paths_gated
     *
     * @return void 반환값 없음
     */
    public function test_attachment_download_is_gated(): void
    {
        $this->grantGuest($this->vipBoard, 'attachments.download');
        $hash = 'gr941dlAAAAA';
        DB::table('board_attachments')->insert([
            'board_id' => $this->vipBoard->id, 'post_id' => $this->vipPostId, 'original_filename' => 'vip.pdf',
            'stored_filename' => "{$hash}.pdf", 'hash' => $hash, 'mime_type' => 'application/pdf', 'size' => 10,
            'path' => 'attachments/vip.pdf', 'collection' => 'attachments', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $url = "/api/modules/sirsoft-board/boards/{$this->vipBoard->slug}/attachment/{$hash}";

        $this->assertSame(401, $this->get($url)->status(), '비회원');
        $this->assertSame(403, $this->actingAs($this->outsider)->get($url)->status(), '명단 밖');
        $this->assertNotContains($this->actingAs($this->listed)->get($url)->status(), [401, 403], '명단 회원은 권한 단계를 지난다');
    }

    /**
     * 14 본문 미디어(서명 없는 정식 주소) — 비회원 401(그룹 접근 미들웨어), 명단 밖 회원 403, 명단 회원은 게이트를 지난다.
     *
     * @scenario subject=outsider, access=denied
     *
     * @effects single_board_paths_gated
     *
     * @return void 반환값 없음
     */
    public function test_content_media_is_gated(): void
    {
        $hash = 'gr941cmAAAAA';
        Attachment::create([
            'board_id' => $this->vipBoard->id, 'post_id' => $this->vipPostId, 'hash' => $hash,
            'original_filename' => 'vip.png', 'stored_filename' => "{$hash}.png", 'disk' => 'modules',
            'path' => $this->vipBoard->slug.'/2026/12/20/vip.png', 'mime_type' => 'image/png', 'size' => 10,
            'collection' => Attachment::COLLECTION_CONTENT_MEDIA, 'order' => 1,
        ]);
        $url = "/api/modules/sirsoft-board/boards/{$this->vipBoard->slug}/content-media/{$hash}";

        $this->assertSame(401, $this->get($url)->status(), '비회원');
        $this->assertSame(403, $this->actingAs($this->outsider)->get($url)->status(), '명단 밖');
        $this->assertNotSame(403, $this->actingAs($this->listed)->get($url)->status(), '명단 회원은 게이트를 지난다');
    }

    /**
     * 15 신고·스크랩·반응·링크 클릭 — 비회원 401, 명단 밖 회원 403(게시판 권한이 있어도), 명단 회원은 권한 단계를 지난다.
     *
     * @scenario subject=outsider, access=denied
     *
     * @effects single_board_paths_gated
     *
     * @return void 반환값 없음
     */
    public function test_report_scrap_reaction_and_link_click_are_gated(): void
    {
        $this->vipBoard->update(['use_report' => true, 'use_scrap' => true, 'use_reaction' => true, 'use_link' => true]);
        $linkId = PostLink::create(['board_id' => $this->vipBoard->id, 'post_id' => $this->vipPostId, 'sort_order' => 1, 'url' => 'https://example.com/', 'title' => '링크'])->id;
        $base = "/api/modules/sirsoft-board/boards/{$this->vipBoard->slug}";
        $cases = [
            '신고' => ["{$base}/posts/{$this->vipPostId}/reports", ['reason_type' => 'spam', 'reason_detail' => '시험']],
            '댓글 신고' => ["{$base}/comments/{$this->vipCommentId}/reports", ['reason_type' => 'spam', 'reason_detail' => '시험']],
            '스크랩' => ["{$base}/posts/{$this->vipPostId}/scrap/toggle", []],
            '반응' => ["{$base}/posts/{$this->vipPostId}/react", ['type' => 'like']],
            '링크 클릭' => ["{$base}/posts/{$this->vipPostId}/links/{$linkId}/click", []],
        ];

        foreach ($cases as $label => [$url, $body]) {
            $this->app['auth']->forgetGuards();
            $this->assertSame(401, $this->postJson($url, $body)->status(), "비회원 {$label}");
            $this->assertSame(403, $this->actingAs($this->outsider)->postJson($url, $body)->status(), "명단 밖 {$label}");
            $this->assertNotContains($this->actingAs($this->listed)->postJson($url, $body)->status(), [401, 403], "명단 회원 {$label}");
        }

        $this->assertSame(0, DB::table('board_post_scraps')->where('user_id', $this->outsider->id)->count(), '명단 밖 회원의 스크랩이 저장됐다');
    }

    /**
     * 17·18 통합 검색 — 명단 밖 회원·비회원의 검색 결과와 게시판 필터 목록에 제한 게시판·글이 없다. 명단 회원 필터 목록에는 있다.
     *
     * 결과 행의 양성 대조는 게시판 안 검색이 아니라 통합 검색의 검색 대상 게시판(BoardReadGate 통과 집합)으로 본다 —
     * 통합 검색은 FULLTEXT 색인을 쓰고, InnoDB 는 커밋 전(시험 트랜잭션 안) 행을 색인에 올리지 않는다.
     *
     * @scenario subject=outsider, access=denied
     *
     * @effects multi_board_paths_hide_restricted
     *
     * @return void 반환값 없음
     */
    public function test_unified_search_and_board_filter_exclude_restricted_board(): void
    {
        foreach ([null, $this->outsider] as $viewer) {
            $this->app['auth']->forgetGuards();
            $request = $viewer ? $this->actingAs($viewer) : $this;
            $response = $request->getJson('/api/search?q=GR941&type=posts')->assertOk();
            $this->assertStringNotContainsString(self::SECRET_TITLE, $response->getContent());
            $this->assertStringNotContainsString('gr941-exp-vip', $response->getContent());

            $filter = array_column(app(BoardService::class)->getActiveBoardsListForFilter($viewer), 'slug');
            $this->assertNotContains('gr941-exp-vip', $filter);
            $this->assertContains('gr941-exp-open', $filter, '대조군 — 공개 게시판은 필터 목록에 있다');
        }

        $listedFilter = array_column(app(BoardService::class)->getActiveBoardsListForFilter($this->listed), 'slug');
        $this->assertContains('gr941-exp-vip', $listedFilter);

        $searchable = app(BoardService::class)->getActiveBoardsForSearch(null);
        $this->assertTrue($searchable->contains('slug', 'gr941-exp-vip'), '검색 후보에는 있고 게이트가 거른다');
        $this->assertTrue(BoardReadGate::canRead($searchable->firstWhere('slug', 'gr941-exp-vip'), $this->listed));
        $this->assertFalse(BoardReadGate::canRead($searchable->firstWhere('slug', 'gr941-exp-vip'), $this->outsider));
    }

    /**
     * 23 SEO 봇 렌더 — 봇 렌더는 자격 없이 데이터 API 를 루프백 호출하므로(DataSourceResolver::callApi), 같은 호출(봇 UA·인증 없음)이
     * 제한 게시판의 게시판 정보·글 목록·글 상세에서 401 이고 글 제목을 싣지 않는다.
     *
     * 실제 봇 렌더(SeoMiddleware)는 사이트 주소로 HTTP 루프백을 하므로 시험 DB 트랜잭션 안에서 재현할 수 없어 데이터 API 계층으로 고정한다.
     *
     * @scenario subject=guest, access=denied
     *
     * @effects single_board_paths_gated
     *
     * @return void 반환값 없음
     */
    public function test_seo_bot_data_calls_get_nothing_from_restricted_board(): void
    {
        $headers = ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'Accept-Language' => 'ko'];
        $slug = $this->vipBoard->slug;

        foreach (["/api/modules/sirsoft-board/boards/{$slug}", "/api/modules/sirsoft-board/boards/{$slug}/posts", "/api/modules/sirsoft-board/boards/{$slug}/posts/{$this->vipPostId}"] as $url) {
            $response = $this->getJson($url, $headers);
            $this->assertSame(401, $response->status(), $url);
            $this->assertStringNotContainsString(self::SECRET_TITLE, $response->getContent(), $url);
        }

        // 대조군 — 공개 게시판은 같은 봇 호출로 글 목록을 받는다
        $this->assertStringContainsString(self::OPEN_TITLE, $this->getJson("/api/modules/sirsoft-board/boards/{$this->openBoard->slug}/posts", $headers)->assertOk()->getContent());
    }

    /**
     * 24 공개 프로필 — 작성 글 목록과 통계에서 비회원·명단 밖 회원에게 제한 게시판 글이 빠지고, 명단 회원에게는 센다.
     *
     * @scenario subject=outsider, access=denied
     *
     * @effects multi_board_paths_hide_restricted
     *
     * @return void 반환값 없음
     */
    public function test_public_profile_excludes_restricted_board(): void
    {
        $author = $this->makeMember();
        $this->insertPost($this->vipBoard, 'GR941-프로필-제한글', $author->id);
        $this->insertPost($this->openBoard, 'GR941-프로필-공개글', $author->id);
        $posts = "/api/modules/sirsoft-board/users/{$author->uuid}/posts";
        $stats = "{$posts}/stats";

        foreach ([null, $this->outsider] as $viewer) {
            $this->app['auth']->forgetGuards();
            $request = $viewer ? $this->actingAs($viewer) : $this;
            $list = $request->getJson($posts)->assertOk()->getContent();
            $this->assertStringNotContainsString('GR941-프로필-제한글', $list);
            $this->assertStringContainsString('GR941-프로필-공개글', $list);
            Cache::flush();
            $this->assertSame(1, (int) $request->getJson($stats)->assertOk()->json('data.posts_count'));
        }

        Cache::flush();
        $this->assertStringContainsString('GR941-프로필-제한글', $this->actingAs($this->listed)->getJson($posts)->assertOk()->getContent());
        $this->assertSame(2, (int) $this->actingAs($this->listed)->getJson($stats)->assertOk()->json('data.posts_count'));
    }

    /**
     * 26 마이페이지 댓글 단 글·스크랩 — 명단 밖 회원에게 제한 게시판 글이 빠지고, 공개 게시판 글은 남는다.
     *
     * @scenario subject=outsider, access=denied
     *
     * @effects my_lists_follow_read_gate
     *
     * @return void 반환값 없음
     */
    public function test_mypage_commented_and_scraps_exclude_restricted_board(): void
    {
        $openPostId = (int) DB::table('board_posts')->where('board_id', $this->openBoard->id)->value('id');
        DB::table('board_comments')->insert([
            'board_id' => $this->openBoard->id, 'post_id' => $openPostId, 'user_id' => $this->outsider->id, 'author_name' => '작성자',
            'content' => '공개 댓글', 'ip_address' => '127.0.0.1', 'status' => 'published', 'depth' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([$this->outsider, $this->listed] as $user) {
            foreach ([[$this->vipBoard->id, $this->vipPostId], [$this->openBoard->id, $openPostId]] as [$boardId, $postId]) {
                DB::table('board_post_scraps')->insert(['user_id' => $user->id, 'post_id' => $postId, 'board_id' => $boardId, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        $commented = $this->actingAs($this->outsider)->getJson('/api/modules/sirsoft-board/me/board-activities?activity_type=commented')->assertOk()->getContent();
        $this->assertStringNotContainsString(self::SECRET_TITLE, $commented);
        $this->assertStringContainsString(self::OPEN_TITLE, $commented);

        $scraps = $this->actingAs($this->outsider)->getJson('/api/modules/sirsoft-board/me/scraps')->assertOk()->getContent();
        $this->assertStringNotContainsString(self::SECRET_TITLE, $scraps);
        $this->assertStringContainsString(self::OPEN_TITLE, $scraps);

        $this->assertStringContainsString(self::SECRET_TITLE, $this->actingAs($this->listed)->getJson('/api/modules/sirsoft-board/me/scraps')->assertOk()->getContent());
    }

    /**
     * 비회원(guest) 역할에 게시판 권한 하나를 줍니다.
     *
     * @param  Board  $board  게시판
     * @param  string  $key  권한 키 (예: attachments.download)
     * @return void 반환값 없음
     */
    private function grantGuest(Board $board, string $key): void
    {
        $permission = Permission::where('identifier', "sirsoft-board.{$board->slug}.{$key}")->firstOrFail();
        Role::where('identifier', 'guest')->firstOrFail()->permissions()->syncWithoutDetaching([$permission->id]);
        PermissionMiddleware::clearGuestRoleCache();
    }

    /**
     * 게시글을 바로 넣습니다.
     *
     * @param  Board  $board  게시판
     * @param  string  $title  제목
     * @param  int|null  $userId  작성자 ID (없으면 비회원 글)
     * @return int 게시글 ID
     */
    private function insertPost(Board $board, string $title, ?int $userId = null): int
    {
        return DB::table('board_posts')->insertGetId([
            'board_id' => $board->id,
            'user_id' => $userId,
            'title' => $title,
            'content' => '본문',
            'author_name' => '작성자',
            'ip_address' => '127.0.0.1',
            'status' => 'published',
            'trigger_type' => 'admin',
            'view_count' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
