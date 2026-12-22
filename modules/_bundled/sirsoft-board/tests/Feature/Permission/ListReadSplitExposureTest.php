<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Permission;

require_once __DIR__.'/../../BoardTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Database\Seeders\BoardReactionTypeSeeder;
use Modules\Sirsoft\Board\Listeners\BoardFeedHeadLinkListener;
use Modules\Sirsoft\Board\Models\ReactionType;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;

/**
 * 목록 보기(posts.list)·글 읽기(posts.read) 분리 진리표
 *
 * (목록 O/X) × (읽기 O/X) × (비회원·회원) 마다 목록·상세·댓글 목록·첨부 내려받기 결과를 고정한다.
 * 목록만 받은 회원의 상세 403 은 「글을 읽을 권한이 없습니다」 + `errors.list_only` 이고, 목록 행의 본문 필드는 비어 있다.
 *
 * @scenario board-list-read-split
 */
class ListReadSplitExposureTest extends BoardTestCase
{
    use BuildsBoardGroups;

    /** 분리 자체를 시험한다 — 도우미가 posts.list 를 덧붙이지 않게 한다 */
    protected static bool $mirrorListWithRead = false;

    private User $member;

    private int $postId;

    /**
     * 글 하나·댓글 하나·첨부 하나와 일반 회원을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->member = $this->createUser();
        $this->postId = $this->createTestPost(['title' => '분리 제목', 'content' => '<p>분리 본문 비밀 문장</p>', 'content_mode' => 'html']);
        $this->createTestComment($this->postId, ['content' => '분리 댓글']);
        DB::table('board_attachments')->insert([
            'board_id' => $this->board->id,
            'post_id' => $this->postId,
            'hash' => 'splitHash001',
            'original_filename' => 'a.txt',
            'stored_filename' => 'a.txt',
            'disk' => 'modules',
            'path' => $this->board->slug.'/a.txt',
            'mime_type' => 'text/plain',
            'size' => 3,
            'collection' => 'attachments',
            'order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * user 역할의 이 게시판 권한을 주어진 키로 바꿉니다.
     *
     * @param  array<int, string>  $keys  권한 키
     * @return void 반환값 없음
     */
    private function setUserPermissions(array $keys): void
    {
        $role = Role::where('identifier', 'user')->first();
        $ids = $role->permissions()->where('identifier', 'like', "sirsoft-board.{$this->board->slug}.%")->pluck('permissions.id');
        $role->permissions()->detach($ids);
        foreach ($keys as $key) {
            $perm = Permission::firstOrCreate(
                ['identifier' => "sirsoft-board.{$this->board->slug}.{$key}"],
                ['name' => ['ko' => $key, 'en' => $key], 'type' => 'user']
            );
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        $this->resetPermissionMiddlewareCache();
    }

    /**
     * 이 게시판의 사용자 글 API 주소를 돌려줍니다.
     *
     * @return string 글 목록 API 주소
     */
    private function base(): string
    {
        return "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts";
    }

    /**
     * 비회원 목록만: 목록 200(본문 필드 빈 값), 상세 401.
     *
     * @scenario actor=guest, list=granted, read=denied, access=denied
     *
     * @effects list_only_hides_body_fields
     *
     * @return void 반환값 없음
     */
    public function test_guest_list_only_sees_titles_but_cannot_open(): void
    {
        $this->setGuestPermissions(['posts.list']);

        $list = $this->getJson($this->base());
        $list->assertOk();
        $row = collect($list->json('data.data'))->firstWhere('id', $this->postId);
        $this->assertSame('분리 제목', $row['title']);
        $this->assertSame('', $row['content_preview'] ?? '');
        $this->assertStringNotContainsString('비밀 문장', json_encode($list->json(), JSON_UNESCAPED_UNICODE));

        $this->getJson($this->base()."/{$this->postId}")->assertStatus(401);
    }

    /**
     * 비회원 읽기만: 목록 401, 상세 200.
     *
     * @scenario actor=guest, list=denied, read=granted, access=denied
     *
     * @effects read_only_cannot_list
     *
     * @return void 반환값 없음
     */
    public function test_guest_read_only_cannot_list_but_can_open(): void
    {
        $this->setGuestPermissions(['posts.read']);

        $this->getJson($this->base())->assertStatus(401);
        $this->getJson($this->base()."/{$this->postId}")->assertOk();
    }

    /**
     * 회원 목록만: 상세 403 문구와 list_only, 댓글 목록 403(결함 ①), 첨부 403(결함 ②).
     *
     * @scenario actor=member, list=granted, read=denied, access=denied
     *
     * @effects read_denied_message_with_list_only, comments_and_attachments_need_read
     *
     * @return void 반환값 없음
     */
    public function test_member_list_only_gets_read_denied_with_list_only_flag(): void
    {
        $this->setUserPermissions(['posts.list', 'comments.read', 'attachments.download']);

        $this->actingAs($this->member, 'sanctum')->getJson($this->base())->assertOk();

        $show = $this->actingAs($this->member, 'sanctum')->withHeader('Accept-Language', 'ko')->getJson($this->base()."/{$this->postId}");
        $show->assertStatus(403);
        // D18 새 문장 — 키 해석값끼리 비교하면 문장을 옛 「게시글 조회 권한이 없습니다.」로 되돌려도 초록이라 ko 원문(문구 대장)을 글자로 고정한다
        $this->assertSame('글을 읽을 권한이 없습니다', $show->json('message'));
        $this->assertTrue((bool) $show->json('errors.list_only'));

        $this->actingAs($this->member, 'sanctum')->getJson($this->base()."/{$this->postId}/comments")->assertStatus(403);
        $this->actingAs($this->member, 'sanctum')
            ->get("/api/modules/sirsoft-board/boards/{$this->board->slug}/attachment/splitHash001")
            ->assertStatus(403);
    }

    /**
     * 회원 읽기만: 목록 403(목록 문구), 상세 200, 상세 403 이 아닐 때 list_only 없음.
     *
     * @scenario actor=member, list=denied, read=granted, access=allowed, access=denied
     *
     * @effects read_only_cannot_list, comments_and_attachments_need_read
     *
     * @return void 반환값 없음
     */
    public function test_member_read_only_gets_list_denied_message(): void
    {
        $this->setUserPermissions(['posts.read', 'comments.read']);

        $list = $this->actingAs($this->member, 'sanctum')->getJson($this->base());
        $list->assertStatus(403);
        $this->assertSame(__('sirsoft-board::messages.permission.posts_list_denied'), $list->json('message'));

        $this->actingAs($this->member, 'sanctum')->getJson($this->base()."/{$this->postId}")->assertOk();
        $this->actingAs($this->member, 'sanctum')->getJson($this->base()."/{$this->postId}/comments")->assertOk();
    }

    /**
     * 회원 둘 다 없음: 목록 403(목록 문구), 상세 403 이되 목록 권한이 없으니 list_only 를 싣지 않는다.
     *
     * @scenario actor=member, list=denied, read=denied, access=denied
     *
     * @effects read_denied_message_with_list_only
     *
     * @return void 반환값 없음
     */
    public function test_member_without_list_gets_no_list_only_flag(): void
    {
        $this->setUserPermissions([]);

        $list = $this->actingAs($this->member, 'sanctum')->getJson($this->base());
        $list->assertStatus(403);
        $this->assertSame(__('sirsoft-board::messages.permission.posts_list_denied'), $list->json('message'));

        $show = $this->actingAs($this->member, 'sanctum')->getJson($this->base()."/{$this->postId}");
        $show->assertStatus(403);
        $this->assertNull($show->json('errors.list_only'));
    }

    /**
     * 회원 목록+읽기: 둘 다 200, 목록 행 미리보기가 채워진다.
     *
     * @scenario actor=member, list=granted, read=granted, access=allowed
     *
     * @effects list_only_hides_body_fields
     *
     * @return void 반환값 없음
     */
    public function test_member_with_both_sees_preview(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read']);

        $list = $this->actingAs($this->member, 'sanctum')->getJson($this->base());
        $list->assertOk();
        $row = collect($list->json('data.data'))->firstWhere('id', $this->postId);
        $this->assertStringContainsString('비밀 문장', (string) ($row['content_preview'] ?? ''));
        $this->actingAs($this->member, 'sanctum')->getJson($this->base()."/{$this->postId}")->assertOk();
    }

    /**
     * 글 읽기 쪽 경로(비밀번호 확인 2종 · 링크 클릭 · 반응·스크랩·신고)는 목록 보기만으로 열리지 않는다.
     * 목록만 회원은 경로마다 권한 단계에서 403 이고, 글 읽기까지 주면 같은 요청이 권한 단계를 지난다.
     *
     * @scenario actor=member, list=granted, read=denied, access=denied
     *
     * @effects read_side_routes_need_read
     *
     * @return void 반환값 없음
     */
    public function test_member_list_only_is_denied_on_read_side_routes(): void
    {
        $slug = $this->board->slug;
        $requests = [
            '#5 비밀번호 확인' => ['POST', $this->base()."/{$this->postId}/verify-password", ['password' => 'nope1234']],
            '#5 스레드 비밀번호 확인' => ['POST', $this->base()."/{$this->postId}/verify-thread-password", ['password' => 'nope1234']],
            '#6 링크 클릭' => ['POST', $this->base()."/{$this->postId}/links/1/click", []],
            '#12 반응' => ['POST', "/api/modules/sirsoft-board/boards/{$slug}/posts/{$this->postId}/react", ['type' => 'like']],
            '#12 스크랩' => ['POST', "/api/modules/sirsoft-board/boards/{$slug}/posts/{$this->postId}/scrap/toggle", []],
            '#12 신고' => ['POST', "/api/modules/sirsoft-board/boards/{$slug}/posts/{$this->postId}/reports", ['reason_type' => 'spam', 'reason_detail' => '시험']],
        ];

        // 권한 단계의 거부는 「auth.permission_denied」 문장이다 — 비밀번호 틀림 같은 뒤 단계의 403 과 문장으로 가른다
        $denied = __('auth.permission_denied', [], 'ko');
        $this->setUserPermissions(['posts.list', 'comments.read']);
        foreach ($requests as $label => [$method, $url, $body]) {
            $response = $this->actingAs($this->member, 'sanctum')->json($method, $url, $body, ['Accept-Language' => 'ko']);
            $this->assertSame(403, $response->status(), "{$label} — 목록만 회원은 막힌다");
            $this->assertSame($denied, $response->json('message'), "{$label} — 권한 단계에서 막힌다");
        }

        $this->setUserPermissions(['posts.list', 'posts.read', 'comments.read']);
        $this->member = $this->member->fresh(); // 첫 묶음이 실어 둔 역할·권한 관계를 버린다
        foreach ($requests as $label => [$method, $url, $body]) {
            $response = $this->actingAs($this->member, 'sanctum')->json($method, $url, $body, ['Accept-Language' => 'ko']);
            $this->assertNotSame($denied, $response->json('message'), "{$label} — 글 읽기가 있으면 권한 단계를 지난다");
        }
    }

    /**
     * 목록 검색(S9): 목록만이면 본문만 맞는 검색어는 0건, 제목 검색어는 걸린다.
     *
     * @scenario actor=member, list=granted, read=denied, access=denied
     *
     * @effects list_only_search_title_only
     *
     * @return void 반환값 없음
     */
    public function test_list_only_search_matches_title_but_not_body(): void
    {
        $this->setUserPermissions(['posts.list']);

        $body = $this->actingAs($this->member, 'sanctum')->getJson($this->base().'?search='.urlencode('비밀 문장'));
        $body->assertOk();
        $this->assertCount(0, $body->json('data.data'));

        $title = $this->actingAs($this->member, 'sanctum')->getJson($this->base().'?search='.urlencode('분리 제목'));
        $title->assertOk();
        $this->assertNotEmpty($title->json('data.data'));
    }

    /**
     * 그룹 접근 제한과 곱한 케이스: 제한 그룹 소속 게시판에서 명단 밖 회원은 목록 권한이 있어도 목록 403,
     * 명단 안 회원은 목록만이면 목록 200·상세 403(`errors.list_only`), 목록+읽기면 상세 200.
     *
     * 그룹 명단과 게시판 권한은 AND 다 — 목록 보기도 같은 그룹 판정을 탄다.
     *
     * @scenario actor=member, list=granted, read=denied, access=denied
     *
     * @effects group_restriction_multiplies_list_read
     *
     * @return void 반환값 없음
     */
    public function test_group_restriction_multiplies_list_and_read(): void
    {
        $insider = $this->member;
        $outsider = $this->createUser();
        $group = $this->makeGroup('lrs949-grp', [
            'use_access_restriction' => true,
            'access_user_uuids' => [$insider->uuid],
        ]);
        $this->board = $this->putBoardInGroup($this->board, $group);

        $this->setUserPermissions(['posts.list']);

        // 그룹에 막힌 거부도 같은 게시판 문구다(D18·S7) — 목록도 볼 수 없으므로 list_only 는 싣지 않는다
        $listDenied = $this->actingAs($outsider, 'sanctum')->getJson($this->base())->assertStatus(403);
        $this->assertSame(__('sirsoft-board::messages.permission.posts_list_denied'), $listDenied->json('message'));
        $readDenied = $this->actingAs($outsider, 'sanctum')->getJson($this->base()."/{$this->postId}")->assertStatus(403);
        $this->assertSame(__('sirsoft-board::messages.permission.posts_read_denied'), $readDenied->json('message'));
        $this->assertNull($readDenied->json('errors.list_only'));

        $this->app['auth']->forgetGuards();
        $this->actingAs($insider, 'sanctum')->getJson($this->base())->assertOk();
        $show = $this->actingAs($insider, 'sanctum')->getJson($this->base()."/{$this->postId}");
        $show->assertStatus(403);
        $this->assertTrue((bool) $show->json('errors.list_only'));

        $this->setUserPermissions(['posts.list', 'posts.read']);
        $insider->flushPermissionCaches();
        $insider->unsetRelation('roles');
        $outsider->flushPermissionCaches();
        $outsider->unsetRelation('roles');

        $this->app['auth']->forgetGuards();
        $this->actingAs($insider, 'sanctum')->getJson($this->base()."/{$this->postId}")->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($outsider, 'sanctum')->getJson($this->base()."/{$this->postId}")->assertStatus(403);
    }

    /**
     * 같은 시험에서 권한을 바꾼 뒤 다시 요청할 회원 — 권한 캐시가 남지 않게 새로 읽고 가드를 비웁니다.
     *
     * @return User 새로 읽은 회원
     */
    private function freshMember(): User
    {
        $this->app['auth']->forgetGuards();
        $this->resetPermissionMiddlewareCache();

        return $this->member->fresh();
    }

    /**
     * 응답에서 행 배열을 꺼냅니다 — 목록마다 모양이 달라(`data.data`·`data.items`·`data`) 차례로 본다.
     *
     * @param  TestResponse  $response  응답
     * @return array<int, mixed> 행
     */
    private function rowsOf(TestResponse $response): array
    {
        foreach (['data.data', 'data.items', 'data'] as $path) {
            $value = $response->json($path);
            if (is_array($value) && array_is_list($value)) {
                return $value;
            }
        }

        $this->fail('응답에서 행 배열을 찾지 못했다: '.substr((string) $response->getContent(), 0, 300));
    }

    /**
     * 비회원 목록+읽기: 목록 200(미리보기 채워짐), 상세 200.
     *
     * @scenario actor=guest, list=granted, read=granted, access=allowed
     *
     * @effects list_only_hides_body_fields
     *
     * @return void 반환값 없음
     */
    public function test_guest_with_both_sees_preview_and_opens(): void
    {
        $this->setGuestPermissions(['posts.list', 'posts.read']);

        $list = $this->getJson($this->base());
        $list->assertOk();
        $row = collect($list->json('data.data'))->firstWhere('id', $this->postId);
        $this->assertNotNull($row);
        $this->assertStringContainsString('비밀 문장', (string) ($row['content_preview'] ?? ''));

        $this->getJson($this->base()."/{$this->postId}")->assertOk();
    }

    /**
     * 비회원 목록·읽기 모두 없음: 목록 401, 상세 401.
     *
     * @scenario actor=guest, list=denied, read=denied, access=denied
     *
     * @effects read_only_cannot_list
     *
     * @return void 반환값 없음
     */
    public function test_guest_without_list_or_read_gets_401_on_both(): void
    {
        $this->setGuestPermissions([]);

        $this->getJson($this->base())->assertStatus(401);
        $this->getJson($this->base()."/{$this->postId}")->assertStatus(401);
    }

    /**
     * 이전/다음: 라우트는 글 읽기로 열리고, 이웃 글 제목은 목록 판정 — 읽기만이면 200 + 빈 쌍, 목록+읽기면 이웃 글이 실린다.
     *
     * @scenario actor=member, list=denied, list=granted, read=granted, access=denied, access=allowed
     *
     * @effects navigation_neighbors_need_list
     *
     * @return void 반환값 없음
     */
    public function test_navigation_neighbors_follow_list_permission(): void
    {
        $this->createTestPost(['title' => '이웃 제목', 'created_at' => now()->subMinutes(5), 'updated_at' => now()->subMinutes(5)]);
        $url = $this->base()."/{$this->postId}/navigation";

        $this->setUserPermissions(['posts.read']);
        $readOnly = $this->actingAs($this->member, 'sanctum')->getJson($url);
        $readOnly->assertOk();
        $this->assertNull($readOnly->json('data.prev'));
        $this->assertNull($readOnly->json('data.next'));
        $this->assertStringNotContainsString('이웃 제목', (string) $readOnly->getContent());

        $this->setUserPermissions(['posts.list', 'posts.read']);
        $both = $this->actingAs($this->freshMember(), 'sanctum')->getJson($url);
        $both->assertOk();
        $this->assertStringContainsString('이웃 제목', (string) $both->getContent());
    }

    /**
     * 검색 게시판 필터: 목록 판정 — 목록만이면 포함, 읽기만이면 제외.
     *
     * @scenario actor=member, list=granted, list=denied, read=denied, read=granted, access=allowed, access=denied
     *
     * @effects search_board_filter_follows_list
     *
     * @return void 반환값 없음
     */
    public function test_search_board_filter_follows_list_permission(): void
    {
        $service = app(BoardService::class);

        $this->setUserPermissions(['posts.list']);
        PermissionMiddleware::clearGuestRoleCache();
        $slugs = array_column($service->getActiveBoardsListForFilter($this->member), 'slug');
        $this->assertContains($this->board->slug, $slugs, '목록만이어도 검색 필터에 든다');

        $this->setUserPermissions(['posts.read']);
        $slugs = array_column($service->getActiveBoardsListForFilter($this->freshMember()), 'slug');
        $this->assertNotContains($this->board->slug, $slugs, '읽기만이면 검색 필터에서 빠진다');
    }

    /**
     * RSS: 채널·항목은 비회원 목록, 항목 본문(description)은 비회원 읽기 — 목록만이면 제목은 있고 본문 문장은 없다.
     *
     * @scenario actor=guest, list=granted, read=denied, access=denied
     *
     * @effects rss_body_needs_guest_read
     *
     * @return void 반환값 없음
     */
    public function test_rss_list_only_has_titles_without_body(): void
    {
        $this->board->forceFill(['use_rss' => true, 'rss_include_content' => true])->save();
        $this->setGuestPermissions(['posts.list']);

        $response = $this->get("/modules/sirsoft-board/rss/{$this->board->slug}.xml");
        $response->assertOk();
        $xml = (string) $response->getContent();
        $this->assertStringContainsString('분리 제목', $xml);
        $this->assertStringNotContainsString('비밀 문장', $xml);
    }

    /**
     * RSS head 링크: 비회원 목록 판정 — 목록만이면 링크가 있고, 읽기만이면 없다.
     *
     * @scenario actor=guest, list=granted, list=denied, read=denied, read=granted, access=allowed, access=denied
     *
     * @effects rss_head_link_follows_guest_list
     *
     * @return void 반환값 없음
     */
    public function test_rss_head_link_follows_guest_list(): void
    {
        $this->board->forceFill(['use_rss' => true])->save();
        $listener = app(BoardFeedHeadLinkListener::class);
        $tags = fn (): string => (string) ($listener->addFeedLink(
            ['canonicalUrl' => "/board/{$this->board->slug}", 'extraHeadTags' => ''],
            ['layoutName' => 'board/index'],
        )['extraHeadTags'] ?? '');

        $this->setGuestPermissions(['posts.list']);
        PermissionMiddleware::clearGuestRoleCache();
        $this->assertStringContainsString("rss/{$this->board->slug}.xml", $tags(), '목록만이면 안내가 있다');

        $this->setGuestPermissions(['posts.read']);
        PermissionMiddleware::clearGuestRoleCache();
        $this->assertStringNotContainsString("rss/{$this->board->slug}.xml", $tags(), '읽기만이면 안내가 없다');
    }

    /**
     * 최근글: 행은 목록 판정, 썸네일은 읽기 판정 — 목록만이면 행이 실리되 썸네일이 비고, 목록이 없으면 행이 없다.
     *
     * @scenario actor=member, list=granted, list=denied, read=denied, read=granted, access=denied
     *
     * @effects recent_popular_rows_list_body_read
     *
     * @return void 반환값 없음
     */
    public function test_recent_posts_rows_follow_list_and_thumbnail_follows_read(): void
    {
        DB::table('board_posts')->where('id', $this->postId)->update(['content_thumbnail_url' => 'https://example.test/split-thumb.jpg']);
        $url = '/api/modules/sirsoft-board/boards/posts/recent?limit=50';

        $this->setUserPermissions(['posts.list']);
        $list = $this->actingAs($this->member, 'sanctum')->getJson($url);
        $list->assertOk();
        $row = collect($list->json('data'))->firstWhere('id', $this->postId);
        $this->assertNotNull($row, '목록만이어도 최근글 행은 실린다');
        $this->assertSame('분리 제목', $row['title']);
        $this->assertNull($row['thumbnail_url'] ?? null, '목록만이면 썸네일을 싣지 않는다');

        $this->setUserPermissions(['posts.read']);
        $readOnly = $this->actingAs($this->freshMember(), 'sanctum')->getJson($url);
        $readOnly->assertOk();
        $this->assertNull(collect($readOnly->json('data'))->firstWhere('id', $this->postId), '목록이 없으면 행이 없다');
    }

    /**
     * 인기글: 행은 목록 판정, 발췌(excerpt)는 읽기 판정.
     *
     * @scenario actor=member, list=granted, list=denied, read=denied, read=granted, access=denied
     *
     * @effects recent_popular_rows_list_body_read
     *
     * @return void 반환값 없음
     */
    public function test_popular_posts_rows_follow_list_and_excerpt_follows_read(): void
    {
        $url = '/api/modules/sirsoft-board/boards/popular?limit=50';

        $this->setUserPermissions(['posts.list']);
        $list = $this->actingAs($this->member, 'sanctum')->getJson($url);
        $list->assertOk();
        $row = collect($list->json('data'))->firstWhere('id', $this->postId);
        $this->assertNotNull($row, '목록만이어도 인기글 행은 실린다');
        $this->assertSame('분리 제목', $row['title']);
        $this->assertSame('', $row['excerpt'], '목록만이면 발췌를 비운다');

        $this->setUserPermissions(['posts.read']);
        $readOnly = $this->actingAs($this->freshMember(), 'sanctum')->getJson($url);
        $readOnly->assertOk();
        $this->assertNull(collect($readOnly->json('data'))->firstWhere('id', $this->postId), '목록이 없으면 행이 없다');
    }

    /**
     * 인기 게시판: 목록 판정 — 목록만이면 실리고, 읽기만이면 빠진다.
     *
     * @scenario actor=member, list=granted, list=denied, read=denied, read=granted, access=allowed, access=denied
     *
     * @effects board_directories_follow_list
     *
     * @return void 반환값 없음
     */
    public function test_popular_boards_follow_list_permission(): void
    {
        $url = '/api/modules/sirsoft-board/boards/popular-boards?limit=20';

        $this->setUserPermissions(['posts.list']);
        $list = $this->actingAs($this->member, 'sanctum')->getJson($url);
        $list->assertOk();
        $this->assertContains($this->board->slug, array_column($list->json('data'), 'slug'));

        $this->setUserPermissions(['posts.read']);
        $readOnly = $this->actingAs($this->freshMember(), 'sanctum')->getJson($url);
        $readOnly->assertOk();
        $this->assertNotContains($this->board->slug, array_column($readOnly->json('data'), 'slug'));
    }

    /**
     * 게시판 모음: 목록 판정 — 목록만이면 실리고, 읽기만이면 빠진다.
     *
     * @scenario actor=member, list=granted, list=denied, read=denied, read=granted, access=allowed, access=denied
     *
     * @effects board_directories_follow_list
     *
     * @return void 반환값 없음
     */
    public function test_board_directory_follows_list_permission(): void
    {
        $url = '/api/modules/sirsoft-board/boards';

        $this->setUserPermissions(['posts.list']);
        $list = $this->actingAs($this->member, 'sanctum')->getJson($url);
        $list->assertOk();
        $this->assertContains($this->board->slug, array_column($list->json('data'), 'slug'));

        $this->setUserPermissions(['posts.read']);
        $readOnly = $this->actingAs($this->freshMember(), 'sanctum')->getJson($url);
        $readOnly->assertOk();
        $this->assertNotContains($this->board->slug, array_column($readOnly->json('data'), 'slug'));
    }

    /**
     * 헤더 메뉴: 목록 판정 — 목록만이면 실리고, 읽기만이면 빠진다.
     *
     * @scenario actor=member, list=granted, list=denied, read=denied, read=granted, access=allowed, access=denied
     *
     * @effects board_directories_follow_list
     *
     * @return void 반환값 없음
     */
    public function test_board_menu_follows_list_permission(): void
    {
        $url = '/api/modules/sirsoft-board/boards/board-menu';

        $this->setUserPermissions(['posts.list']);
        $list = $this->actingAs($this->member, 'sanctum')->getJson($url);
        $list->assertOk();
        $this->assertContains($this->board->slug, array_column($list->json('data'), 'slug'));

        $this->setUserPermissions(['posts.read']);
        $readOnly = $this->actingAs($this->freshMember(), 'sanctum')->getJson($url);
        $readOnly->assertOk();
        $this->assertNotContains($this->board->slug, array_column($readOnly->json('data'), 'slug'));
    }

    /**
     * 그룹 메인: 소속 게시판 목록은 목록 판정 — 목록만이면 실리고, 읽기만이면 빠진다.
     *
     * @scenario actor=member, list=granted, list=denied, read=denied, read=granted, access=allowed, access=denied
     *
     * @effects board_directories_follow_list
     *
     * @return void 반환값 없음
     */
    public function test_group_main_boards_follow_list_permission(): void
    {
        $group = $this->makeGroup('lrs949-main');
        $this->board = $this->putBoardInGroup($this->board, $group);
        $url = '/api/modules/sirsoft-board/boards/groups/lrs949-main';

        $this->setUserPermissions(['posts.list']);
        $list = $this->actingAs($this->member, 'sanctum')->getJson($url);
        $list->assertOk();
        $this->assertContains($this->board->slug, array_column($list->json('data.boards'), 'slug'));

        $this->setUserPermissions(['posts.read']);
        $readOnly = $this->actingAs($this->freshMember(), 'sanctum')->getJson($url);
        $readOnly->assertOk();
        $this->assertNotContains($this->board->slug, array_column($readOnly->json('data.boards'), 'slug'));
    }

    /**
     * 게시판 정보: 그룹 판정만 거치고 열리며, `user_abilities.can_list` 는 목록 권한과 같다.
     *
     * @scenario actor=member, list=granted, list=denied, read=denied, read=granted, access=allowed
     *
     * @effects board_info_can_list_mirrors_list
     *
     * @return void 반환값 없음
     */
    public function test_board_info_can_list_mirrors_list_permission(): void
    {
        $url = "/api/modules/sirsoft-board/boards/{$this->board->slug}?include_user_abilities=1";

        $this->setUserPermissions(['posts.list']);
        $list = $this->actingAs($this->member, 'sanctum')->getJson($url);
        $list->assertOk();
        $this->assertTrue($list->json('data.user_abilities.can_list'));
        $this->assertFalse($list->json('data.user_abilities.can_read'));

        $this->setUserPermissions(['posts.read']);
        $readOnly = $this->actingAs($this->freshMember(), 'sanctum')->getJson($url);
        $readOnly->assertOk();
        $this->assertFalse($readOnly->json('data.user_abilities.can_list'));
        $this->assertTrue($readOnly->json('data.user_abilities.can_read'));
    }

    /**
     * 마이페이지 스크랩·내 댓글·내 반응: 행은 목록 판정, 남의 댓글 발췌는 읽기 판정.
     * 목록만이면 세 목록에 행이 실리되 반응 발췌가 비고, 읽기만(목록 없음)이면 행이 빠진다.
     *
     * @scenario actor=member, list=granted, list=denied, read=denied, read=granted, access=denied
     *
     * @effects my_lists_rows_list_body_read
     *
     * @return void 반환값 없음
     */
    public function test_my_lists_rows_follow_list_and_excerpt_follows_read(): void
    {
        if (! ReactionType::query()->where('code', 'like')->exists()) {
            $this->seed(BoardReactionTypeSeeder::class);
        }
        $commentId = (int) DB::table('board_comments')->where('post_id', $this->postId)->value('id');
        $this->createTestComment($this->postId, ['user_id' => $this->member->id, 'author_name' => '회원', 'content' => '내가 단 댓글']);
        DB::table('board_post_scraps')->insert([
            'user_id' => $this->member->id, 'post_id' => $this->postId, 'board_id' => $this->board->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('board_reactions')->insert([
            'user_id' => $this->member->id, 'target_type' => 'comment', 'target_id' => $commentId, 'board_id' => $this->board->id,
            'reaction_type_id' => ReactionType::query()->where('code', 'like')->value('id'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $urls = [
            'scraps' => '/api/modules/sirsoft-board/me/scraps',
            'my-comments' => '/api/modules/sirsoft-board/me/my-comments',
            'reactions' => '/api/modules/sirsoft-board/me/reactions',
        ];

        $this->setUserPermissions(['posts.list', 'comments.read']);
        foreach ($urls as $name => $url) {
            $response = $this->actingAs($this->member, 'sanctum')->getJson($url);
            $response->assertOk();
            $this->assertCount(1, $this->rowsOf($response), "목록만이어도 {$name} 행은 실린다");
            $this->assertStringNotContainsString('비밀 문장', (string) $response->getContent(), $name);
        }
        $reactions = $this->actingAs($this->member, 'sanctum')->getJson($urls['reactions']);
        $this->assertNull($this->rowsOf($reactions)[0]['excerpt'] ?? null, '글 읽기가 없으면 남의 댓글 발췌를 싣지 않는다');
        $this->assertStringNotContainsString('분리 댓글', (string) $reactions->getContent());

        $this->setUserPermissions(['posts.read', 'comments.read']);
        $member = $this->freshMember();
        foreach ($urls as $name => $url) {
            $response = $this->actingAs($member, 'sanctum')->getJson($url);
            $response->assertOk();
            $this->assertCount(0, $this->rowsOf($response), "목록이 없으면 {$name} 행이 빠진다");
        }
    }

    /**
     * 공개 프로필 작성글·통계: 행과 글 수는 목록 판정, `content_plain` 은 읽기 판정.
     *
     * @scenario actor=member, list=granted, list=denied, read=denied, read=granted, access=denied
     *
     * @effects public_profile_rows_list_body_read
     *
     * @return void 반환값 없음
     */
    public function test_public_profile_rows_follow_list_and_body_follows_read(): void
    {
        $author = $this->createUser();
        $author->forceFill(['profile_public' => true])->save();
        DB::table('board_posts')->where('id', $this->postId)->update(['user_id' => $author->id, 'author_name' => '작성자']);
        $url = "/api/modules/sirsoft-board/users/{$author->uuid}/posts";

        $this->setUserPermissions(['posts.list']);
        $list = $this->actingAs($this->member, 'sanctum')->getJson($url);
        $list->assertOk();
        $row = collect($list->json('data.data'))->firstWhere('id', $this->postId);
        $this->assertNotNull($row, '목록만이어도 프로필 작성글 행은 실린다');
        $this->assertSame('분리 제목', $row['title']);
        $this->assertSame('', $row['content_plain'], '목록만이면 본문 일부를 비운다');
        $this->assertSame(1, $this->actingAs($this->member, 'sanctum')->getJson("{$url}/stats")->assertOk()->json('data.posts_count'), '통계도 목록만이면 센다');

        $this->setUserPermissions(['posts.read']);
        $readOnly = $this->actingAs($this->freshMember(), 'sanctum')->getJson($url);
        $readOnly->assertOk();
        $this->assertNull(collect($readOnly->json('data.data'))->firstWhere('id', $this->postId), '목록이 없으면 행이 없다');
        $this->assertSame(0, $this->actingAs($this->freshMember(), 'sanctum')->getJson("{$url}/stats")->assertOk()->json('data.posts_count'), '목록이 없으면 통계에서도 빠진다');
    }

    /**
     * 글 읽기까지 있으면 최근글 썸네일·인기글 발췌·RSS 본문이 실린다 (「없어서 비는 것」의 대조군).
     *
     * @scenario actor=member, list=granted, read=granted, access=allowed
     *
     * @effects recent_popular_rows_list_body_read, rss_body_needs_guest_read
     *
     * @return void 반환값 없음
     */
    public function test_read_permission_fills_thumbnail_excerpt_and_rss_body(): void
    {
        DB::table('board_posts')->where('id', $this->postId)->update(['content_thumbnail_url' => 'https://example.test/split-thumb.jpg']);
        $this->board->forceFill(['use_rss' => true, 'rss_include_content' => true])->save();
        $this->setUserPermissions(['posts.list', 'posts.read']);
        $this->setGuestPermissions(['posts.list', 'posts.read']);
        PermissionMiddleware::clearGuestRoleCache();

        $row = fn (string $url) => collect($this->actingAs($this->freshMember(), 'sanctum')->getJson($url)->assertOk()->json('data'))->firstWhere('id', $this->postId);
        $this->assertSame('https://example.test/split-thumb.jpg', $row('/api/modules/sirsoft-board/boards/posts/recent?limit=50')['thumbnail_url'] ?? null);
        $this->assertStringContainsString('비밀 문장', (string) $row('/api/modules/sirsoft-board/boards/popular?limit=50')['excerpt']);

        $this->app['auth']->forgetGuards();
        $this->assertStringContainsString('비밀 문장', (string) $this->get("/modules/sirsoft-board/rss/{$this->board->slug}.xml")->assertOk()->getContent());
    }

    /**
     * 통합 RSS 도 비회원의 목록·읽기를 나눠 본다 — 목록만이면 제목만, 목록이 없으면 글이 없다.
     *
     * @scenario actor=guest, list=granted, list=denied, read=denied, read=granted, access=denied
     *
     * @effects rss_body_needs_guest_read
     *
     * @return void 반환값 없음
     */
    public function test_combined_rss_splits_list_and_read(): void
    {
        $this->board->forceFill(['use_rss' => true, 'rss_include_content' => true])->save();
        $this->setGuestPermissions(['posts.list']);
        PermissionMiddleware::clearGuestRoleCache();
        $listOnly = (string) $this->get('/modules/sirsoft-board/rss.xml')->assertOk()->getContent();
        $this->assertStringContainsString('분리 제목', $listOnly);
        $this->assertStringNotContainsString('비밀 문장', $listOnly);

        $this->setGuestPermissions(['posts.read']);
        PermissionMiddleware::clearGuestRoleCache();
        $this->assertStringNotContainsString('분리 제목', (string) $this->get('/modules/sirsoft-board/rss.xml')->getContent(), '목록이 없으면 채널에 실리지 않는다(실을 게시판이 없으면 404)');
    }

    /**
     * 게시판별 RSS 는 비회원 목록이 없으면 글을 싣지 않고, 마이페이지 「댓글 단 글」은 목록 판정으로 행을 싣는다.
     *
     * @scenario actor=member, list=granted, list=denied, read=denied, read=granted, access=denied
     *
     * @effects rss_body_needs_guest_read, my_lists_rows_list_body_read
     *
     * @return void 반환값 없음
     */
    public function test_board_rss_and_commented_posts_need_list(): void
    {
        $this->board->forceFill(['use_rss' => true])->save();
        $this->setGuestPermissions(['posts.read']);
        PermissionMiddleware::clearGuestRoleCache();
        $this->assertStringNotContainsString('분리 제목', (string) $this->get("/modules/sirsoft-board/rss/{$this->board->slug}.xml")->getContent());

        $member = $this->freshMember();
        $this->createTestComment($this->postId, ['user_id' => $member->id, 'author_name' => '회원', 'content' => '내가 단 댓글']);
        $url = '/api/modules/sirsoft-board/me/board-activities?activity_type=commented';

        $this->setUserPermissions(['posts.list']);
        $body = (string) $this->actingAs($member->fresh(), 'sanctum')->getJson($url)->assertOk()->getContent();
        $this->assertStringContainsString('분리 제목', (string) json_encode(json_decode($body, true), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('비밀 문장', (string) json_encode(json_decode($body, true), JSON_UNESCAPED_UNICODE));

        $this->setUserPermissions(['posts.read']);
        $body = (string) $this->actingAs($member->fresh(), 'sanctum')->getJson($url)->assertOk()->getContent();
        $this->assertStringNotContainsString('분리 제목', (string) json_encode(json_decode($body, true), JSON_UNESCAPED_UNICODE));
    }
}
