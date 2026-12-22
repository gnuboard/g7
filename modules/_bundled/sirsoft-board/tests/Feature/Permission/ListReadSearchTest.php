<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Permission;

require_once __DIR__.'/../../BoardTestCase.php';

use App\Enums\ScopeType;
use App\Helpers\PermissionHelper;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 목록 보기·글 읽기 분리와 검색
 *
 * 통합 검색(`GET /api/search` → `SearchPostsListener`)과 게시판 안 검색(`boards.posts.index?search=` →
 * `PostService::withBodySearchScope`)은 행을 목록 보기로 싣고, 본문으로 걸리는지·미리보기는 글 읽기로 판정한다.
 * - 목록만 있는 게시판은 제목으로만 걸리고 본문만 맞는 글은 0건, 결과 `content_preview` 는 빈 값이다.
 * - 목록=전체·읽기=본인 글만(scope self) 회원은 남의 글을 본문어로 찾지 못하고(0건), 자기 글은 본문어로,
 *   남의 글은 제목어로 찾는다 — 본문으로 걸리면 읽을 수 없는 글의 본문을 한 글자씩 맞혀 볼 수 있다.
 *
 * 검색 엔진은 LIKE 폴백으로 돌린다(`scout.driver=null`) — InnoDB FULLTEXT 는 시험 트랜잭션 안의 커밋 전 행을 보지 못한다
 * (BodySearchVisibilityTest·PostReadScopeSidePathTest 와 같은 방식).
 *
 * @scenario board-list-read-split
 */
class ListReadSearchTest extends BoardTestCase
{
    /** 분리 자체를 시험한다 — 도우미가 posts.list 를 덧붙이지 않게 한다 */
    protected static bool $mirrorListWithRead = false;

    /** 제목에만 있는 낱말 */
    private const TITLE_WORD = '분리검색제목낱말';

    /** 본문에만 있는 낱말 */
    private const BODY_WORD = '분리검색본문낱말';

    private User $member;

    private int $postId;

    /**
     * 검색 엔진을 LIKE 폴백으로 두고, 비회원 권한을 비운 뒤 제목·본문 낱말이 갈린 글 하나를 만듭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['scout.driver' => 'null']);
        PermissionHelper::clearPermissionScopeCache();
        Cache::flush();

        $this->setGuestPermissions([]);
        $this->member = $this->createUser();
        $this->postId = $this->createTestPost(['title' => '제목 '.self::TITLE_WORD, 'content' => '<p>본문 '.self::BODY_WORD.'</p>', 'content_mode' => 'html']);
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
     * 통합 검색(게시글 탭)에서 이 게시판 글만 골라 돌려줍니다.
     *
     * @param  string  $keyword  검색어
     * @param  User|null  $viewer  열람자 (null 이면 비회원)
     * @return array<int, array<string, mixed>> id 를 키로 한 결과 항목
     */
    private function searchAll(string $keyword, ?User $viewer): array
    {
        $request = $viewer !== null ? $this->actingAs($viewer, 'sanctum') : $this;
        $response = $request->getJson('/api/search?'.http_build_query(['q' => $keyword, 'type' => 'posts', 'per_page' => 50]));
        $response->assertOk();

        return collect($response->json('data.posts.items') ?? [])
            ->filter(fn ($item) => ($item['board_slug'] ?? null) === $this->board->slug)
            ->keyBy(fn ($item) => (int) $item['id'])
            ->all();
    }

    /**
     * 게시판 안 검색 결과를 id 를 키로 돌려줍니다.
     *
     * @param  string  $keyword  검색어
     * @param  string  $field  검색 대상 (title·content·title_content·all)
     * @param  User|null  $viewer  열람자 (null 이면 비회원)
     * @return array<int, array<string, mixed>> id 를 키로 한 목록 행
     */
    private function searchBoard(string $keyword, string $field, ?User $viewer): array
    {
        $request = $viewer !== null ? $this->actingAs($viewer, 'sanctum') : $this;
        $response = $request->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts?".http_build_query(['search' => $keyword, 'search_field' => $field]));
        $response->assertOk();

        return collect($response->json('data.data') ?? [])->keyBy(fn ($row) => (int) $row['id'])->all();
    }

    /**
     * 목록만(비회원·회원): 통합 검색과 게시판 안 검색 모두 본문어 0건, 제목어로는 걸리되 미리보기는 빈 값이다.
     *
     * @scenario actor=member, list=granted, read=denied, access=denied
     *
     * @effects list_only_search_title_only
     *
     * @return void 반환값 없음
     */
    public function test_list_only_board_matches_title_only_and_hides_preview(): void
    {
        $this->setGuestPermissions(['posts.list']);
        $this->setUserPermissions(['posts.list']);

        foreach (['guest' => null, 'member' => $this->member] as $label => $viewer) {
            $this->assertSame([], $this->searchAll(self::BODY_WORD, $viewer), "{$label}: 통합 검색 본문어는 0건이어야 한다");

            $byTitle = $this->searchAll(self::TITLE_WORD, $viewer);
            $this->assertArrayHasKey($this->postId, $byTitle, "{$label}: 통합 검색 제목어로는 걸린다");
            $this->assertSame('', $byTitle[$this->postId]['content_preview'], "{$label}: 통합 검색 결과 미리보기는 빈 값이다");
            $this->assertStringNotContainsString(self::BODY_WORD, json_encode($byTitle, JSON_UNESCAPED_UNICODE));

            foreach (['content', 'title_content', 'all'] as $field) {
                $this->assertSame([], $this->searchBoard(self::BODY_WORD, $field, $viewer), "{$label}: 게시판 안 {$field} 본문어는 0건이어야 한다");
            }
            $inBoard = $this->searchBoard(self::TITLE_WORD, 'title_content', $viewer);
            $this->assertArrayHasKey($this->postId, $inBoard, "{$label}: 게시판 안 제목어로는 걸린다");
            $this->assertSame('', $inBoard[$this->postId]['content_preview'] ?? '', "{$label}: 게시판 안 결과 미리보기는 빈 값이다");
        }
    }

    /**
     * 목록+읽기 회원(대조군): 같은 본문어로 통합 검색·게시판 안 검색 모두 걸리고 미리보기가 실린다 — 0건 단언이 헛돌지 않음을 보인다.
     *
     * @scenario actor=member, list=granted, read=granted, access=allowed
     *
     * @effects list_only_search_title_only
     *
     * @return void 반환값 없음
     */
    public function test_member_with_read_matches_body(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read']);

        $byBody = $this->searchAll(self::BODY_WORD, $this->member);
        $this->assertArrayHasKey($this->postId, $byBody);
        $this->assertStringContainsString(self::BODY_WORD, (string) $byBody[$this->postId]['content_preview']);

        $this->assertArrayHasKey($this->postId, $this->searchBoard(self::BODY_WORD, 'content', $this->member));
    }

    /**
     * 목록=전체·읽기=본인 글만(scope self) 회원 픽스처 — user 역할은 이 게시판 권한이 없고, 열람자는 user 역할 없이 본인 범위 역할만 가진다.
     *
     * @return array{0: User, 1: int, 2: int} 열람자, 자기 글 ID, 남의 글 ID
     */
    private function selfScopeFixture(): array
    {
        $this->setUserPermissions([]);

        $role = Role::create(['identifier' => 'list-read-search-self-'.uniqid(), 'name' => ['ko' => '본인 글만 읽기', 'en' => 'Read own'], 'is_active' => true]);
        foreach (['posts.list' => null, 'posts.read' => ScopeType::Self->value] as $key => $scope) {
            $permission = Permission::updateOrCreate(
                ['identifier' => "sirsoft-board.{$this->board->slug}.{$key}"],
                ['name' => ['ko' => $key, 'en' => $key], 'type' => 'user', 'resource_route_key' => 'post', 'owner_key' => 'user_id']
            );
            $role->permissions()->syncWithoutDetaching([$permission->id => ['scope_type' => $scope]]);
        }
        PermissionHelper::clearPermissionScopeCache();
        $this->resetPermissionMiddlewareCache();

        $reader = User::factory()->create();
        $reader->roles()->attach($role->id);
        $other = $this->createUser();

        $ownId = $this->createTestPost(['title' => '자기글 제목', 'content' => '자기글본문낱말S', 'user_id' => $reader->id, 'author_name' => null]);
        $otherId = $this->createTestPost(['title' => '남의글제목낱말S', 'content' => '남의글본문낱말S', 'user_id' => $other->id, 'author_name' => null]);

        return [$reader, $ownId, $otherId];
    }

    /**
     * 통합 검색 — 목록=전체·읽기=본인 글만 회원: 남의 글 본문어 0건, 자기 글 본문어는 걸림, 남의 글 제목어는 걸림(미리보기 빈 값).
     * (`SearchPostsListener::searchScope` 의 `body_read` → `PostRepository::buildPublicSearchQueryByIds`)
     *
     * @scenario actor=self_scope, list=granted, read=granted, access=denied
     *
     * @effects self_read_scope_body_search_own_only
     *
     * @return void 반환값 없음
     */
    public function test_self_read_scope_integrated_search_matches_only_own_body(): void
    {
        [$reader, $ownId, $otherId] = $this->selfScopeFixture();

        $this->assertSame([], $this->searchAll('남의글본문낱말S', $reader), '통합 검색: 남의 글 본문어는 0건이어야 한다');
        $this->assertArrayHasKey($ownId, $this->searchAll('자기글본문낱말S', $reader), '통합 검색: 자기 글 본문어로는 걸린다');
        $byTitle = $this->searchAll('남의글제목낱말S', $reader);
        $this->assertArrayHasKey($otherId, $byTitle, '통합 검색: 남의 글 제목어로는 걸린다');
        $this->assertSame('', $byTitle[$otherId]['content_preview'], '통합 검색: 읽을 수 없는 남의 글 미리보기는 빈 값이다');
    }

    /**
     * 게시판 안 검색(내용) — 목록=전체·읽기=본인 글만 회원: 남의 글 본문어 0건, 자기 글 본문어는 걸림, 남의 글 제목어는 걸림.
     * (`PostService::withBodySearchScope` 의 `readScope` → `PostBodySearchScope::whereReadable`)
     *
     * @scenario actor=self_scope, list=granted, read=granted, access=denied
     *
     * @effects self_read_scope_body_search_own_only
     *
     * @return void 반환값 없음
     */
    public function test_self_read_scope_board_content_search_matches_only_own_body(): void
    {
        [$reader, $ownId, $otherId] = $this->selfScopeFixture();

        $this->assertArrayNotHasKey($otherId, $this->searchBoard('남의글본문낱말S', 'content', $reader), '게시판 안 content: 남의 글 본문어는 0건이어야 한다');
        $this->assertArrayHasKey($ownId, $this->searchBoard('자기글본문낱말S', 'content', $reader), '게시판 안 content: 자기 글 본문어로는 걸린다');
        $this->assertArrayHasKey($otherId, $this->searchBoard('남의글제목낱말S', 'title', $reader), '게시판 안 title: 남의 글 제목어로는 걸린다');
    }

    /**
     * 게시판 안 검색(제목+내용·전체 — 사용자 화면 기본값) — 목록=전체·읽기=본인 글만 회원: 남의 글 본문어 0건, 자기 글 본문어는 걸림,
     * 남의 글 제목어는 걸림.
     *
     * @scenario actor=self_scope, list=granted, read=granted, access=denied
     *
     * @effects self_read_scope_body_search_own_only
     *
     * @return void 반환값 없음
     */
    public function test_self_read_scope_board_title_content_search_matches_only_own_body(): void
    {
        [$reader, $ownId, $otherId] = $this->selfScopeFixture();

        foreach (['title_content', 'all'] as $field) {
            $this->assertArrayHasKey($ownId, $this->searchBoard('자기글본문낱말S', $field, $reader), "게시판 안 {$field}: 자기 글 본문어로는 걸린다");
            $this->assertArrayHasKey($otherId, $this->searchBoard('남의글제목낱말S', $field, $reader), "게시판 안 {$field}: 남의 글 제목어로는 걸린다");
            $this->assertArrayNotHasKey($otherId, $this->searchBoard('남의글본문낱말S', $field, $reader), "게시판 안 {$field}: 남의 글 본문어는 0건이어야 한다");
        }
    }
}
