<?php

namespace Modules\Sirsoft\Board\Tests\Feature;

require_once __DIR__.'/../ModuleTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * 통합검색 제외(use_search) 테스트
 *
 * 검증 목적:
 * - 기본값은 켜짐(true) — 업데이트 즉시 전 사이트 통합검색이 비지 않는다
 * - 끄면 **검색 대상 게시판 집합**에서 빠진다(통합검색 결과는 이 집합에서만 나온다)
 * - 끄면 검색 화면의 **게시판 선택 목록**(available_boards)에서도 빠진다
 *   (결과에서만 빼면 운영자가 고를 수는 있는데 결과가 늘 0건인 항목이 된다)
 * - `board_slug` 로 그 게시판을 직접 지목해도 집합이 빈다
 * - 범위 밖 경로(게시판 안 검색·게시판 목록·저장소 메서드)는 그대로 동작한다 — P4 의 범위를 지킨다
 *
 * 키워드 일치까지 끝에서 끝으로 재지 않는 이유: 통합검색은 MySQL FULLTEXT(ngram) 엔진을 쓰고
 * InnoDB FULLTEXT 인덱스는 **트랜잭션이 커밋된 뒤에** 갱신된다. 시험은 트랜잭션 안에서 돌아
 * 시험이 만든 글이 인덱스에 없으므로 어떤 키워드로도 0건이다(같은 글이 LIKE 로는 잡힌다 — 실측).
 * 그래서 이 묶음이 바꾸는 계층(대상 게시판 선택)과 응답에 드러나는 값(available_boards)을 잰다.
 * 키워드가 실제로 걸리는 화면 확인은 브라우저 실측(§14 T4)이 맡는다.
 */
#[Group('board')]
class BoardSearchExclusionTest extends BoardTestCase
{
    private User $member;

    private Board $otherBoard;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'search-excluded';
    }

    /**
     * 이 테스트에 맞춘 게시판 속성을 반환합니다.
     *
     * @param  string  $slug  게시판 slug
     * @return array 게시판 속성
     */
    protected function getDefaultBoardAttributes(string $slug): array
    {
        return [
            'slug' => $slug,
            'name' => ['ko' => '검색 제외 테스트 게시판', 'en' => 'Search Excluded Board'],
            'is_active' => true,
            'secret_mode' => 'disabled',
            'blocked_keywords' => [],
            // 기본은 포함(true)
            'use_search' => true,
        ];
    }

    /**
     * 테스트 환경을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->member = $this->createUser();
        $this->grantUserRolePermissions(['posts.read', 'posts.write']);

        // 둘째 게시판 — 「다른 게시판은 함께 빠지지 않는다」를 재기 위한 대조군
        $this->otherBoard = Board::factory()->create([
            'slug' => 'search-included',
            'name' => ['ko' => '검색 포함 게시판', 'en' => 'Search Included Board'],
            'is_active' => true,
            'use_search' => true,
        ]);

        $this->grantBoardReadToRoles($this->otherBoard->slug);

        $this->createTestPost([
            'user_id' => $this->member->id,
            'author_name' => null,
            'title' => 'i948kw 제외 대상 게시판 글',
        ]);

        DB::table('board_posts')->insert([
            'board_id' => $this->otherBoard->id,
            'title' => 'i948kw 포함 대상 게시판 글',
            'content' => '본문',
            'user_id' => $this->member->id,
            'author_name' => null,
            'status' => 'published',
            'trigger_type' => 'admin',
            'is_notice' => false,
            'is_secret' => false,
            'view_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * 둘째 게시판의 읽기 권한을 user·guest 역할에 줍니다.
     *
     * 검색 대상 선택 뒤에 읽기 권한 필터가 걸리므로, 권한이 없으면 설정과 무관하게 빠진다 —
     * 이 시험이 재려는 것(설정에 따른 제외)과 섞이지 않게 권한을 먼저 맞춘다.
     *
     * @param  string  $slug  게시판 slug
     * @return void 반환값 없음
     */
    private function grantBoardReadToRoles(string $slug): void
    {
        $permission = Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$slug}.posts.read"],
            ['name' => ['ko' => '게시글 조회', 'en' => 'View Posts'], 'type' => 'user']
        );

        foreach (['user', 'guest'] as $identifier) {
            $role = Role::where('identifier', $identifier)->first();

            if ($role) {
                $role->permissions()->syncWithoutDetaching([$permission->id]);
            }
        }

        $this->resetPermissionMiddlewareCache();
    }

    /**
     * 통합검색 응답을 받습니다.
     *
     * @param  string  $query  질의 문자열
     * @return TestResponse 응답
     */
    private function search(string $query = '?q=i948kw'): TestResponse
    {
        return $this->actingAs($this->member)->getJson("/api/search{$query}");
    }

    /**
     * 검색 대상 게시판 집합의 slug 목록을 반환합니다.
     *
     * @param  string|null  $slug  특정 게시판 지목 (null 이면 전체)
     * @return array<int, string> slug 목록
     */
    private function searchableSlugs(?string $slug = null): array
    {
        return app(BoardService::class)->getActiveBoardsForSearch($slug)->pluck('slug')->all();
    }

    /**
     * 기본값은 포함이다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=search_01
     *
     * @effects search_01
     */
    #[Test]
    public function 기본값은_포함이다(): void
    {
        $this->assertTrue((bool) $this->board->use_search);
        $this->assertTrue((bool) $this->otherBoard->use_search);
    }

    /**
     * 기본 상태에서는 두 게시판이 모두 검색 대상이다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=search_02
     *
     * @effects search_02
     */
    #[Test]
    public function 기본_상태에서는_두_게시판이_모두_검색_대상이다(): void
    {
        $slugs = $this->searchableSlugs();

        $this->assertContains($this->board->slug, $slugs);
        $this->assertContains($this->otherBoard->slug, $slugs);
    }

    /**
     * 끄면 검색 대상 집합에서 빠진다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=search_03
     *
     * @effects search_03
     */
    #[Test]
    public function 끄면_검색_대상_집합에서_빠진다(): void
    {
        $this->updateBoardSettings(['use_search' => false]);

        $slugs = $this->searchableSlugs();

        $this->assertNotContains($this->board->slug, $slugs);
        $this->assertContains($this->otherBoard->slug, $slugs, '다른 게시판이 함께 빠졌다');
    }

    /**
     * 끈 게시판을 직접 지목해도 집합이 빈다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=search_04
     *
     * @effects search_04
     */
    #[Test]
    public function 끈_게시판을_직접_지목해도_집합이_빈다(): void
    {
        $this->updateBoardSettings(['use_search' => false]);

        $this->assertCount(0, $this->searchableSlugs($this->board->slug));
        // 켜 둔 게시판을 지목하면 그 게시판만 남는다
        $this->assertSame([$this->otherBoard->slug], $this->searchableSlugs($this->otherBoard->slug));
    }

    /**
     * 끄면 게시판 선택 목록에서도 빠진다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=search_05
     *
     * @effects search_05
     */
    #[Test]
    public function 끄면_게시판_선택_목록에서도_빠진다(): void
    {
        $before = collect($this->search()->json('data.posts.available_boards') ?? [])->pluck('slug')->all();
        $this->assertContains($this->board->slug, $before);

        $this->updateBoardSettings(['use_search' => false]);

        $after = collect($this->search()->json('data.posts.available_boards') ?? [])->pluck('slug')->all();

        $this->assertNotContains($this->board->slug, $after);
        $this->assertContains($this->otherBoard->slug, $after);
    }

    /**
     * 끈 게시판의 게시판 안 검색은 그대로 동작한다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=search_06
     *
     * @effects search_06
     */
    #[Test]
    public function 끈_게시판의_게시판_안_검색은_그대로_동작한다(): void
    {
        // P4 범위: 통합검색 결과와 그 필터 드롭다운만 바뀐다.
        // 게시판 안 검색은 LIKE 경로라 트랜잭션 안에서도 걸린다.
        $this->updateBoardSettings(['use_search' => false]);

        $response = $this->actingAs($this->member)->getJson(
            "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts?search=i948kw&search_field=title"
        );

        $response->assertOk();

        $items = $response->json('data.data') ?? $response->json('data') ?? [];

        $this->assertContains('i948kw 제외 대상 게시판 글', collect($items)->pluck('title')->all());
    }

    /**
     * 끈 게시판의 목록 조회는 그대로 동작한다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=search_07
     *
     * @effects search_07
     */
    #[Test]
    public function 끈_게시판의_목록_조회는_그대로_동작한다(): void
    {
        $this->updateBoardSettings(['use_search' => false]);

        $response = $this->actingAs($this->member)
            ->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts");

        $response->assertOk();

        $items = $response->json('data.data') ?? $response->json('data') ?? [];
        $this->assertNotEmpty($items, '검색 제외가 게시판 목록까지 비웠다');
    }

    /**
     * 저장소 메서드는 건드리지 않는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=search_08
     *
     * @effects search_08
     */
    #[Test]
    public function 저장소_메서드는_건드리지_않는다(): void
    {
        // 저장소 getActiveBoardsList() 는 공개 프로필의 작성글 목록과 공유된다 —
        // 거기에 조건을 넣으면 통합검색과 무관한 화면이 조용히 바뀐다.
        $this->updateBoardSettings(['use_search' => false]);

        $slugs = app(BoardRepositoryInterface::class)
            ->getActiveBoardsList()
            ->pluck('slug')
            ->all();

        $this->assertContains($this->board->slug, $slugs, '저장소 목록에서까지 빠졌다 — 범위를 넘었다');
    }
}
