<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Permission;

require_once __DIR__.'/../../BoardTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';
require_once __DIR__.'/../../../upgrades/data/1.3.3/migrations/04_SeedSplitBoardPermissions.php';

use App\Extension\Cache\CacheDriverFactory;
use App\Extension\UpgradeContext;
use App\Helpers\PermissionHelper;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Upgrades\Data\Ext\Modules\SirsoftBoard\V1_3_3\Migrations\SeedSplitBoardPermissions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Scout\EngineManager;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Models\ReactionType;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardNewRepositoryInterface;
use Modules\Sirsoft\Board\Seo\BoardSitemapContributor;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;

/**
 * 1.3.2 → 1.3.3 업그레이드 응답 동일성 (「업그레이드 직후 접근 결과가 같다」)
 *
 * 1.3.2 모양(게시판마다 `posts.read` 만 있고 `posts.list`·`posts.write-reply`·`posts.use-html` 행이 없음)의 게시판을 만들고,
 * 7-1 의 경로 1(목록·게시판 안 검색)·2(상세)·3(이전/다음)·7(댓글 목록)·9(첨부 내려받기)·13(통합 검색)·15(새글 모음)·16(RSS
 * 통합·게시판별)·18(사이트맵)·20(최근글·그룹 최신글)·23(게시판 모음 /boards)·24(헤더 메뉴)·27(마이페이지 「댓글 단 글」·스크랩·내
 * 댓글·내 반응·내 신고)·29(공개 프로필 글·통계)를
 * 비회원·회원(user 역할, 범위 전체)·본인 범위 역할(posts.read scope self 만 가진 회원) 세 주체로 부른다.
 * 스냅숏 = 응답 코드 + 응답 안의 행 id 집합(`id` 키의 정수) + 글·본문·댓글 표지 문자열 집합(본문 노출까지 비교) + 통계 경로의 건수. 사이트맵은
 * 주체와 무관(비회원 관점)하므로 이 게시판 주소 목록을 한 번 잰다.
 *
 * 세 국면:
 * - 국면 0 「스텝 전 1.3.3 코드」: 1.3.2 행 그대로. 1.3.3 코드에는 `posts.list` 없을 때 `posts.read` 로 대신하는 장치가 없으므로
 *   목록 키 경로(1·3·13·15·16·18·20·23·24·27·29)는 여기서 막히는 것이 정상이다 — 업그레이드 스텝이 있어야 하는 이유. 이 국면과
 *   스텝 뒤가 같아야 하는 것은 글 읽기만 보는 경로(2·7·9)다.
 * - 국면 1 「1.3.2 응답 기준」: 1.3.2 의 판정(「게시글 조회」 한 키가 목록과 상세를 함께 연다)을 1.3.3 코드 위에서 재현한 상태.
 *   재현은 시험 기반 클래스의 1.3.2 호환 장치(ModuleTestCase::mirrorSplitBoardPermissions — 기존 1.3.2 시험 전부가 이 장치로
 *   1.3.3 위에서 같은 뜻으로 돈다)로 하며, 업그레이드 스텝과 독립된 구현(모델 API)이다. 1.3.2 응답의 뜻을 문자로 고정하는 닻
 *   단언(비회원·회원은 세 글 모두, 본인 범위 역할은 자기 글만)을 함께 둔다.
 * - 국면 2 「스텝 뒤」: 새 키 행을 지워 다시 1.3.2 모양으로 돌린 뒤 `04_SeedSplitBoardPermissions` 를 돌린다.
 *
 * 단언: 국면 2 == 국면 1 (모든 경로·세 주체), 국면 0 == 국면 2 (경로 2·7·9), 국면 0 의 목록(1) 은 국면 2 와 다르다(스텝이 하는 일의 증인).
 *
 * 1.3.2 코드 자체를 같은 프로세스에서 돌려 스냅숏을 뜨는 것은 할 수 없다(코드가 이미 1.3.3) — 그래서 「1.3.2 응답」은 국면 1 과 닻 단언으로 정의한다.
 *
 * @scenario board-list-read-split
 */
class ListReadSplitParityTest extends BoardTestCase
{
    use BuildsBoardGroups;

    /*
     * $mirrorListWithRead 는 기본값(true)을 둔다 — 국면 1 이 기반 클래스의 1.3.2 호환 비추기를 쓴다. 국면 0·2 는 $splitMirrorPaused 로 끈다.
     */

    private User $member;

    private User $selfUser;

    private User $otherAuthor;

    private int $guestPostId;

    private int $otherPostId;

    private int $ownPostId;

    private string $attachmentHash;

    /**
     * 이 게시판은 RSS·댓글을 켠다(경로 7·16).
     *
     * @param  string  $slug  게시판 slug
     * @return array 게시판 속성
     */
    protected function getDefaultBoardAttributes(string $slug): array
    {
        return array_merge(parent::getDefaultBoardAttributes($slug), [
            'name' => ['ko' => '업그레이드 동일성', 'en' => 'Upgrade Parity'],
            'use_rss' => true,
            'use_comment' => true,
            'secret_mode' => 'disabled',
        ]);
    }

    /**
     * 1.3.2 모양의 권한(카테고리·posts.read·comments.read·attachments.download, 목록 보기 행 없음)과 글 세 개(비회원·다른 회원·본인
     * 범위 회원)·댓글·첨부·새글 모음 행을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        PermissionHelper::clearPermissionScopeCache();
        Storage::fake('public');
        // 다른 시험 클래스가 남긴 활성 게시판이 최근글·메뉴·RSS 를 채우지 않게 이 게시판만 활성으로 둔다
        DB::table('boards')->where('id', '!=', $this->board->id)->update(['is_active' => false]);
        // FULLTEXT 매칭 수는 InnoDB 전문검색 캐시에 좌우된다 — 통합 검색은 LIKE 폴백으로 재운다(PostReadScopeSidePathTest 와 같은 방식)
        $this->mock(EngineManager::class, fn ($mock) => $mock->shouldReceive('engine')->andThrow(new \RuntimeException('LIKE 폴백 강제')));

        // 첨부(경로 9) — 비회원 글에 업로드 API 로 붙인다(기본 비회원 권한: 쓰기·업로드)
        [$this->guestPostId, $uploadHeaders] = $this->createGuestPostWithUploadToken([
            'title' => 'PARITY-A-TITLE', 'content' => 'PARITYBODY PARITY-A-BODY', 'created_at' => now()->subMinutes(30),
        ]);
        $this->postJson(
            "/api/modules/sirsoft-board/boards/{$this->board->slug}/attachments",
            ['file' => UploadedFile::fake()->createWithContent('parity.txt', str_repeat('parity fixture ', 16)), 'post_id' => $this->guestPostId],
            $uploadHeaders
        )->assertStatus(201);
        $this->attachmentHash = (string) DB::table('board_attachments')->where('post_id', $this->guestPostId)->value('hash');

        // 업로드가 끝났으니 비추기를 멈추고 1.3.2 모양으로 권한을 다시 짠다
        $this->splitMirrorPaused = true;
        $this->rebuild133Permissions();

        $this->member = $this->createUser();
        $this->otherAuthor = $this->createUser();
        $this->selfUser = User::factory()->create();
        $this->selfUser->roles()->attach(Role::where('identifier', 'parity-self-reader')->value('id'));

        $this->otherPostId = $this->createTestPost([
            'title' => 'PARITY-B-TITLE', 'content' => 'PARITYBODY PARITY-B-BODY', 'user_id' => $this->otherAuthor->id,
            'author_name' => 'other', 'created_at' => now()->subMinutes(20),
        ]);
        $this->ownPostId = $this->createTestPost([
            'title' => 'PARITY-C-TITLE', 'content' => 'PARITYBODY PARITY-C-BODY', 'user_id' => $this->selfUser->id,
            'author_name' => 'self', 'created_at' => now()->subMinutes(10),
        ]);

        // 댓글: 회원은 A·B 에, 본인 범위 회원은 B·C 에 (마이페이지 「댓글 단 글」·댓글 목록·새글 모음 댓글 행)
        $comments = [
            [$this->guestPostId, $this->member, 'PARITY-A-CMT-M'],
            [$this->otherPostId, $this->member, 'PARITY-B-CMT-M'],
            [$this->otherPostId, $this->selfUser, 'PARITY-B-CMT-S'],
            [$this->ownPostId, $this->selfUser, 'PARITY-C-CMT-S'],
        ];
        $newRepo = app(BoardNewRepositoryInterface::class);
        foreach ([$this->guestPostId, $this->otherPostId, $this->ownPostId] as $postId) {
            $post = DB::table('board_posts')->where('id', $postId)->first();
            $newRepo->record(Post::class, $postId, $this->board->id, $post->user_id, $post->created_at);
        }
        foreach ($comments as [$postId, $author, $content]) {
            $commentId = $this->createTestComment($postId, ['user_id' => $author->id, 'author_name' => 'c', 'content' => $content]);
            $newRepo->record(Comment::class, $commentId, $this->board->id, $author->id, now());
        }

        $this->seedMyListRows();
        // 그룹 최신글(경로 20) — 소속만 준다. 그룹 역할 주입은 1.3.2 모양의 권한 행을 바꾸므로 거치지 않는다
        DB::table('boards')->where('id', $this->board->id)->update(['board_group_id' => $this->makeGroup('parity-grp')->id]);

        $this->resetCaches();
    }

    /**
     * 마이페이지 스크랩·내 반응·내 신고(경로 27)의 행을 준비한다 — 회원은 A·B, 본인 범위 회원은 B·C 에.
     *
     * @return void 반환값 없음
     */
    private function seedMyListRows(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $typeId = ReactionType::query()->firstOrCreate(
            ['code' => 'like'],
            ['name' => ['ko' => '좋아요', 'en' => 'Like'], 'is_active' => true]
        )->id;

        $targets = [
            [$this->member, $this->guestPostId, 'A'],
            [$this->member, $this->otherPostId, 'B'],
            [$this->selfUser, $this->otherPostId, 'B'],
            [$this->selfUser, $this->ownPostId, 'C'],
        ];
        foreach ($targets as [$user, $postId, $mark]) {
            DB::table('board_post_scraps')->insert(['user_id' => $user->id, 'post_id' => $postId, 'board_id' => $this->board->id] + $now);
            DB::table('board_reactions')->insert([
                'user_id' => $user->id, 'target_type' => 'post', 'target_id' => $postId, 'board_id' => $this->board->id, 'reaction_type_id' => $typeId,
            ] + $now);
            DB::table('boards_reports')->insertOrIgnore([
                'board_id' => $this->board->id, 'target_type' => 'post', 'target_id' => $postId, 'status' => 'pending', 'last_reported_at' => now(),
            ] + $now);
            DB::table('boards_report_logs')->insert([
                'report_id' => DB::table('boards_reports')->where('board_id', $this->board->id)->where('target_id', $postId)->value('id'),
                'reporter_id' => $user->id, 'reason_type' => 'spam',
                'snapshot' => json_encode([
                    'board_name' => '업그레이드 동일성', 'title' => "PARITY-{$mark}-TITLE", 'content' => "PARITYBODY PARITY-{$mark}-BODY",
                    'content_mode' => 'text', 'author_name' => 'x',
                ], JSON_UNESCAPED_UNICODE),
            ] + $now);
        }
    }

    /**
     * 이 게시판의 권한 행을 모두 지우고 1.3.2 설치본 모양으로 다시 만든다.
     *
     * posts.read·comments.read 는 1.3.2 정의대로 범위 메타(resource_route_key·owner_key)를 갖는다. 비회원·user 역할은 범위 전체,
     * 「parity-self-reader」 역할은 posts.read 범위 self(댓글 읽기·내려받기는 전체).
     *
     * @return void 반환값 없음
     */
    private function rebuild133Permissions(): void
    {
        $slug = $this->board->slug;
        $ids = DB::table('permissions')->where('identifier', "sirsoft-board.{$slug}")->orWhere('identifier', 'like', "sirsoft-board.{$slug}.%")->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();

        $category = Permission::create(['identifier' => "sirsoft-board.{$slug}", 'name' => ['ko' => '게시판', 'en' => 'Board'], 'type' => 'user']);
        $make = fn (string $key, ?string $routeKey) => Permission::create([
            'identifier' => "sirsoft-board.{$slug}.{$key}", 'name' => ['ko' => $key, 'en' => $key], 'type' => 'user',
            'parent_id' => $category->id, 'resource_route_key' => $routeKey, 'owner_key' => $routeKey ? 'user_id' : null,
        ]);
        $read = $make('posts.read', 'post');
        $commentsRead = $make('comments.read', 'comment');
        $download = $make('attachments.download', null);

        $selfRole = Role::firstOrCreate(['identifier' => 'parity-self-reader'], ['name' => ['ko' => '본인 글만', 'en' => 'Own only'], 'is_active' => true]);
        foreach (['guest', 'user'] as $identifier) {
            $role = Role::where('identifier', $identifier)->firstOrFail();
            foreach ([$read, $commentsRead, $download] as $permission) {
                $role->permissions()->syncWithoutDetaching([$permission->id => ['scope_type' => null, 'granted_at' => now()]]);
            }
        }
        $selfRole->permissions()->syncWithoutDetaching([
            $read->id => ['scope_type' => 'self', 'granted_at' => now()],
            $commentsRead->id => ['scope_type' => null, 'granted_at' => now()],
            $download->id => ['scope_type' => null, 'granted_at' => now()],
        ]);
    }

    /**
     * 1.3.3 새 키(posts.list·posts.write-reply·posts.use-html) 행과 역할 연결을 지워 1.3.2 모양으로 되돌린다.
     *
     * @return void 반환값 없음
     */
    private function dropSplitKeys(): void
    {
        $ids = DB::table('permissions')->whereIn('identifier', array_map(
            fn ($key) => "sirsoft-board.{$this->board->slug}.{$key}",
            ['posts.list', 'posts.write-reply', 'posts.use-html']
        ))->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        $this->resetCaches();
    }

    /**
     * 권한·게시판 캐시를 비운다(국면 사이의 오래된 판정이 스냅숏에 섞이지 않게).
     *
     * @return void 반환값 없음
     */
    private function resetCaches(): void
    {
        Cache::flush();
        CacheDriverFactory::extension('module', 'sirsoft-board')->flushTags(['board-menu', 'board-list', 'board-posts', 'board-stats']);
        PermissionHelper::clearPermissionScopeCache();
        PermissionMiddleware::clearGuestRoleCache();
        foreach ([$this->member ?? null, $this->selfUser ?? null, $this->otherAuthor ?? null] as $user) {
            if ($user instanceof User) {
                $user->flushPermissionCaches();
                $user->unsetRelation('roles');
            }
        }
    }

    /**
     * 경로별 주소 (주체마다 같은 목록을 부른다). 키는 「7-1 번호:이름」.
     *
     * @return array<string, string> 경로 => 주소
     */
    private function paths(): array
    {
        $base = "/api/modules/sirsoft-board/boards/{$this->board->slug}";

        return [
            '1:list' => "{$base}/posts",
            '1:list_body_search' => "{$base}/posts?search=PARITYBODY",
            '2:show_other' => "{$base}/posts/{$this->otherPostId}",
            '2:show_own' => "{$base}/posts/{$this->ownPostId}",
            '3:navigation_own' => "{$base}/posts/{$this->ownPostId}/navigation",
            '3:navigation_other' => "{$base}/posts/{$this->otherPostId}/navigation",
            '7:comments_other' => "{$base}/posts/{$this->otherPostId}/comments",
            '7:comments_own' => "{$base}/posts/{$this->ownPostId}/comments",
            '9:attachment' => "{$base}/attachment/{$this->attachmentHash}",
            '13:search_title' => '/api/search?q=PARITY&type=posts',
            '13:search_body' => '/api/search?q=PARITYBODY&type=posts',
            '15:board_new' => '/api/modules/sirsoft-board/boards/new',
            '16:rss_all' => '/modules/sirsoft-board/rss.xml',
            '16:rss_board' => "/modules/sirsoft-board/rss/{$this->board->slug}.xml",
            '20:recent' => '/api/modules/sirsoft-board/boards/posts/recent?limit=10',
            '20:group_latest' => '/api/modules/sirsoft-board/boards/posts/recent?limit=10&board_group=parity-grp',
            '23:boards' => '/api/modules/sirsoft-board/boards?limit=10',
            '24:menu' => '/api/modules/sirsoft-board/boards/board-menu',
            '27:mypage_commented' => '/api/modules/sirsoft-board/me/board-activities?activity_type=commented',
            '27:mypage_scraps' => '/api/modules/sirsoft-board/me/scraps',
            '27:mypage_comments' => '/api/modules/sirsoft-board/me/my-comments',
            '27:mypage_reactions' => '/api/modules/sirsoft-board/me/reactions',
            '27:mypage_reports' => '/api/modules/sirsoft-board/me/reports',
            '29:profile' => "/api/modules/sirsoft-board/users/{$this->otherAuthor->uuid}/posts",
            '29:profile_stats' => "/api/modules/sirsoft-board/users/{$this->otherAuthor->uuid}/posts/stats",
        ];
    }

    /**
     * 세 주체 × 경로의 스냅숏과 사이트맵 스냅숏을 뜬다.
     *
     * @return array<string, array{status: int, ids: array<int, int>, marks: array<int, string>, counts: mixed}|array<int, string>> 스냅숏
     */
    private function snapshot(): array
    {
        $this->resetCaches();
        $out = [];
        foreach (['guest' => null, 'member' => $this->member, 'self_scope' => $this->selfUser] as $actor => $user) {
            foreach ($this->paths() as $name => $url) {
                $this->app['auth']->forgetGuards();
                $request = $user ? $this->actingAs($user->fresh(), 'sanctum') : $this;
                $response = $request->get($url, ['Accept' => 'application/json', 'User-Agent' => 'Mozilla/5.0 (parity)']);
                $body = (string) $response->getContent();
                $json = json_decode($body, true);
                $ids = [];
                if (is_array($json)) {
                    array_walk_recursive($json, function ($value, $key) use (&$ids) {
                        if ($key === 'id' && is_int($value)) {
                            $ids[] = $value;
                        }
                    });
                }
                preg_match_all('/PARITY-[A-C]-(?:TITLE|BODY|CMT-[MS])/', $body, $m);
                $ids = array_values(array_unique($ids));
                sort($ids);
                $marks = array_values(array_unique($m[0]));
                sort($marks);
                $out["{$actor}|{$name}"] = ['status' => $response->getStatusCode(), 'ids' => $ids, 'marks' => $marks,
                    // 통계는 행이 없으므로 받은 건수 자체를 견준다
                    'counts' => str_ends_with($name, 'stats') ? ($json['data'] ?? null) : null];
            }
        }
        $this->app['auth']->forgetGuards();

        // 18 사이트맵 — 비회원 관점 고정(주체 무관): 이 게시판의 게시판·글 주소
        $urls = [];
        foreach (app(BoardSitemapContributor::class)->getUrlsLazy() as $entry) {
            $url = (string) ($entry['url'] ?? '');
            if (str_contains($url, '/'.$this->board->slug)) {
                $urls[] = $url;
            }
        }
        sort($urls);
        $out['any|18:sitemap'] = $urls;

        return $out;
    }

    /**
     * 수용 기준 2: 스텝 뒤 응답이 1.3.2 응답과 경로·주체마다 같다. 글 읽기만 보는 경로는 스텝 전 1.3.3 코드에서도 이미 같고,
     * 목록 경로는 스텝 전에 막힌다(스텝이 필요한 이유).
     *
     * @scenario actor=self_scope, list=granted, read=granted, access=allowed
     *
     * @effects upgrade_parity_responses_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_responses_after_upgrade_step_match_133_responses_for_three_actors(): void
    {
        // 국면 0 — 1.3.2 행 그대로, 1.3.3 코드
        $raw = $this->snapshot();

        // 국면 1 — 1.3.2 응답 기준(기반 클래스의 1.3.2 호환 비추기). 비추기는 HTTP 요청·로그인 직전에 돈다
        $this->splitMirrorPaused = false;
        $this->mirrorSplitBoardPermissions();
        $baseline = $this->snapshot();
        $this->splitMirrorPaused = true;

        // 국면 2 — 다시 1.3.2 모양으로 돌린 뒤 업그레이드 스텝
        $this->dropSplitKeys();
        $this->assertFalse(DB::table('permissions')->where('identifier', "sirsoft-board.{$this->board->slug}.posts.list")->exists());
        (new SeedSplitBoardPermissions)->run(new UpgradeContext('1.3.2', '1.3.3', 'test', 'single'));
        $after = $this->snapshot();

        // 닻 — 1.3.2 의 뜻(한 키가 목록과 상세를 함께 연다, 본인 범위는 자기 글만)을 문자로 고정한다
        foreach (['guest', 'member'] as $actor) {
            $this->assertSame(200, $baseline["{$actor}|1:list"]['status'], "{$actor} 목록");
            $this->assertSame(['PARITY-A-TITLE', 'PARITY-B-TITLE', 'PARITY-C-TITLE'], array_values(array_filter(
                $baseline["{$actor}|1:list"]['marks'], fn ($mark) => str_ends_with($mark, 'TITLE')
            )), "{$actor} 목록 행");
            $this->assertSame(200, $baseline["{$actor}|2:show_other"]['status']);
            $this->assertSame(200, $baseline["{$actor}|9:attachment"]['status']);
        }
        $selfTitles = array_values(array_filter($baseline['self_scope|1:list']['marks'], fn ($mark) => str_ends_with($mark, 'TITLE')));
        $this->assertSame(['PARITY-C-TITLE'], $selfTitles, '본인 범위 역할은 자기 글만 목록에 보인다');
        $this->assertSame(403, $baseline['self_scope|2:show_other']['status']);
        $this->assertSame(200, $baseline['self_scope|2:show_own']['status']);
        $this->assertSame(401, $baseline['guest|27:mypage_commented']['status']);
        $this->assertNotSame([], $baseline['any|18:sitemap'], '비회원이 읽는 게시판은 사이트맵에 실린다');

        // 닻 — 한 표 행에 여러 경로가 묶인 20·27·29번은 경로마다 실제로 행·건수가 실린 응답을 견준다
        $this->assertContains('PARITY-B-TITLE', $baseline['member|20:group_latest']['marks']);
        foreach (['27:mypage_scraps', '27:mypage_reactions', '27:mypage_reports'] as $path) {
            foreach (['PARITY-A-TITLE', 'PARITY-B-TITLE'] as $title) {
                $this->assertContains($title, $baseline["member|{$path}"]['marks'], $path);
            }
            $this->assertNotContains('PARITY-B-TITLE', $raw["member|{$path}"]['marks'], "스텝 전에는 빠진다: {$path}");
        }
        $this->assertContains('PARITY-B-CMT-M', $baseline['member|27:mypage_comments']['marks']);
        $this->assertNotContains('PARITY-B-CMT-M', $raw['member|27:mypage_comments']['marks']);
        $this->assertSame(1, $baseline['member|29:profile_stats']['counts']['posts_count'] ?? null);
        $this->assertSame(0, $raw['member|29:profile_stats']['counts']['posts_count'] ?? null, '스텝 전에는 통계에서도 빠진다');

        // 닻 — 나머지 경로도 회원 응답에 다른 회원 글(B)의 자취가 실제로 실렸는지, 본인 범위 회원에게는 실리지 않는지 문자로 고정한다.
        // 이 줄이 없으면 두 국면이 함께 비어도 같다고 통과한다
        foreach ([
            '1:list_body_search' => 'PARITY-B-TITLE', '3:navigation_own' => 'PARITY-B-TITLE', '7:comments_other' => 'PARITY-B-CMT-M',
            '13:search_title' => 'PARITY-B-TITLE', '13:search_body' => 'PARITY-B-TITLE', '15:board_new' => 'PARITY-B-TITLE',
            '16:rss_all' => 'PARITY-B-TITLE', '16:rss_board' => 'PARITY-B-TITLE', '20:recent' => 'PARITY-B-TITLE',
            '27:mypage_commented' => 'PARITY-B-TITLE', '29:profile' => 'PARITY-B-TITLE',
        ] as $path => $mark) {
            $this->assertSame(200, $baseline["member|{$path}"]['status'], $path);
            $this->assertContains($mark, $baseline["member|{$path}"]['marks'], $path);
        }
        foreach (['13:search_title', '20:recent', '29:profile'] as $path) {
            $this->assertNotContains('PARITY-B-TITLE', $baseline["self_scope|{$path}"]['marks'], "본인 범위: {$path}");
        }
        foreach (['23:boards', '24:menu'] as $path) {
            $this->assertContains((int) $this->board->id, $baseline["member|{$path}"]['ids'], $path);
        }

        // 본 단언 — 스텝 뒤 == 1.3.2 응답 (경로·주체 전부)
        foreach ($baseline as $key => $expected) {
            $this->assertSame($expected, $after[$key], "업그레이드 뒤 응답이 1.3.2 과 다르다: {$key}");
        }
        $this->assertSame(array_keys($baseline), array_keys($after));

        // 글 읽기만 보는 경로(2·7·9)는 스텝 전 1.3.3 코드에서도 같다 — 스텝이 읽기 판정을 건드리지 않는다
        foreach ($raw as $key => $snap) {
            if (preg_match('/\|(2|7|9):/', $key)) {
                $this->assertSame($after[$key], $snap, "글 읽기 경로가 스텝 전후로 다르다: {$key}");
            }
        }

        // 증인 — 스텝 전에는 목록이 막힌다(목록 키에 posts.read 대체 장치가 없다). 스텝이 없으면 위 본 단언이 red 다
        $this->assertSame(401, $raw['guest|1:list']['status']);
        $this->assertSame(403, $raw['member|1:list']['status']);
        $this->assertNotSame($raw['guest|1:list'], $after['guest|1:list']);
    }

    /**
     * 본인 범위 읽기 회원은 열 수 없는 남의 글(상세 403)의 댓글 목록도 받지 못한다(결함 ① 의 범위 판정 빈틈).
     *
     * 라우트 권한은 `posts.read|comments.read` 보유만 보므로 컨트롤러가 상세·첨부처럼 글 읽기 범위(`BoardReadGate::canOpen`)를 본다
     * (1.3.2 에는 없던 검사다).
     *
     * @scenario actor=self_scope, list=granted, read=denied, access=denied
     *
     * @effects comments_and_attachments_need_read
     *
     * @return void 반환값 없음
     */
    public function test_self_scope_reader_gets_no_comments_of_post_it_cannot_open(): void
    {
        (new SeedSplitBoardPermissions)->run(new UpgradeContext('1.3.2', '1.3.3', 'test', 'single'));
        $this->resetCaches();
        $base = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$this->otherPostId}";

        $this->actingAs($this->selfUser->fresh(), 'sanctum')->getJson($base)->assertStatus(403);
        $comments = $this->actingAs($this->selfUser->fresh(), 'sanctum')->getJson($base.'/comments');
        $this->assertStringNotContainsString('PARITY-B-CMT-M', (string) $comments->getContent(), '열 수 없는 글의 남의 댓글이 나간다');
    }

    /**
     * 제품 결함 의심(재현) — 본인 범위 읽기 회원의 마이페이지 「댓글 단 글」에 열 수 없는 남의 글 본문(`content_plain`)이 실린다.
     *
     * 계획 B-4 는 마이페이지 목록의 본문을 `BoardReadGate::canReadBodyOf`(읽기 범위 포함)로 가리게 하지만, `PostService::hideBodyOfListOnlyRows`
     * 는 게시판 단위(`getBodyHiddenActiveBoardSlugs`)로만 비워 범위 밖 글의 본문이 남는다. 1.3.2 에도 있던 동작이다.
     *
     * @scenario actor=self_scope, list=granted, read=denied, access=allowed
     *
     * @effects list_only_hides_body_fields
     *
     * @return void 반환값 없음
     */
    public function test_self_scope_reader_mypage_commented_hides_body_of_post_it_cannot_open(): void
    {
        (new SeedSplitBoardPermissions)->run(new UpgradeContext('1.3.2', '1.3.3', 'test', 'single'));
        $this->resetCaches();

        $response = $this->actingAs($this->selfUser->fresh(), 'sanctum')
            ->getJson('/api/modules/sirsoft-board/me/board-activities?activity_type=commented');
        $response->assertOk();
        $row = collect($response->json('data.data'))->firstWhere('id', $this->otherPostId);
        $this->assertNotNull($row, '댓글 단 남의 글 행은 목록에 남는다(목록 판정)');
        $this->assertSame('', (string) ($row['content_plain'] ?? ''), '열 수 없는 글의 본문이 마이페이지에 실린다');
    }
}
