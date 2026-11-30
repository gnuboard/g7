<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 사용자 목록 검색의 비밀글 본문 매칭 테스트
 *
 * 종전에는 비회원도 본문 검색(search_field=content·all·title_content)으로 남의 비밀글을 찾아, 비밀글 존재와 본문 낱말을
 * 맞혀 볼 수 있었다. 이제 비밀글은 제목으로만 걸리고, 본문으로는 내 비밀글만 걸린다. 게시판 전체 범위의 비밀글 열람
 * 권한자·게시판 관리자는 지금처럼 본문으로도 걸린다(S22). 관리자 목록은 바뀌지 않는다. 목록과 총 건수가 같은 조건을 쓴다.
 *
 * 검색은 코어 LIKE 폴백으로 돌린다 — InnoDB FULLTEXT 는 시험 트랜잭션 안의 커밋 전 행을 보지 못한다.
 */
class PostSearchSecretContentTest extends BoardTestCase
{
    /** 남의 비밀글 작성자 */
    private User $otherAuthor;

    /** 내 비밀글 작성자(검색하는 회원) */
    private User $me;

    /**
     * 테스트 게시판 슬러그를 반환합니다.
     *
     * @return string 게시판 슬러그
     */
    protected function getTestBoardSlug(): string
    {
        return 'post-search-secret-content';
    }

    /**
     * 비밀글을 켠 게시판 속성을 반환합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return array<string, mixed> 게시판 속성
     */
    protected function getDefaultBoardAttributes(string $slug): array
    {
        return [
            'slug' => $slug,
            'name' => ['ko' => '비밀글 검색 게시판', 'en' => 'Secret Search Board'],
            'is_active' => true,
            'secret_mode' => 'enabled',
            'blocked_keywords' => [],
        ];
    }

    /**
     * LIKE 검색으로 돌리고 글 세 개(공개·남의 비밀·내 비밀)를 만듭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['scout.driver' => 'null']);
        $this->grantUserRolePermissions(['posts.read']);

        $this->otherAuthor = $this->createUser();
        $this->me = $this->createUser();

        $this->createTestPost(['title' => '공개 안내 글', 'content' => '숨은낱말 없는 공개 본문입니다.']);
        $this->createTestPost([
            'title' => '남의 비밀 제목',
            'content' => '숨은낱말 이 들어간 남의 비밀 본문입니다.',
            'is_secret' => true,
            'user_id' => $this->otherAuthor->id,
            'author_name' => null,
        ]);
        $this->createTestPost([
            'title' => '내 비밀 제목',
            'content' => '숨은낱말 이 들어간 내 비밀 본문입니다.',
            'is_secret' => true,
            'user_id' => $this->me->id,
            'author_name' => null,
        ]);
    }

    /**
     * 비회원 본문 검색에 남의 비밀글이 걸리지 않는다 (content·all·title_content 모두). 총 건수도 같다.
     *
     * @scenario case=guest_body_search_does_not_match_secret_posts
     *
     * @effects secret_body_not_matched_for_outsider, list_total_matches_rows
     *
     * @return void 반환값 없음
     */
    public function test_guest_body_search_does_not_match_secret_posts(): void
    {
        foreach (['content', 'all', 'title_content'] as $field) {
            $response = $this->search('숨은낱말', $field);
            $this->assertSame(['공개 안내 글'], $this->titles($response), "{$field} 검색에 비밀글이 걸렸다");
            $this->assertTotalMatchesRows($response);
        }
    }

    /**
     * 비밀글도 제목으로는 걸린다(제목 공개 정책) — 제목 검색·통합 검색 모두.
     *
     * @scenario case=secret_post_is_matched_by_title
     *
     * @effects secret_title_still_matched, list_total_matches_rows
     *
     * @return void 반환값 없음
     */
    public function test_secret_post_is_matched_by_title(): void
    {
        foreach (['title', 'all'] as $field) {
            $response = $this->search('남의 비밀', $field);
            $this->assertSame(['남의 비밀 제목'], $this->titles($response), "{$field} 검색에 비밀글 제목이 걸리지 않았다");
            $this->assertTotalMatchesRows($response);
        }

        $response = $this->search('남의 비밀', 'title');
        $this->assertNull($response->json('data.data.0.content'), '목록 응답에 비밀글 본문이 실리면 안 된다');
    }

    /**
     * 내 비밀글은 본문으로 걸리고 남의 비밀글은 걸리지 않는다.
     *
     * @scenario case=member_body_search_matches_only_own_secret_post
     *
     * @effects own_secret_body_matched, secret_body_not_matched_for_outsider, list_total_matches_rows
     *
     * @return void 반환값 없음
     */
    public function test_member_body_search_matches_only_own_secret_post(): void
    {
        $this->actingAs($this->me);

        foreach (['content', 'all'] as $field) {
            $response = $this->search('숨은낱말', $field);
            $titles = $this->titles($response);
            sort($titles);
            $this->assertSame(['공개 안내 글', '내 비밀 제목'], $titles, "{$field} 검색 결과가 다르다");
            $this->assertTotalMatchesRows($response);
        }
    }

    /**
     * 게시판 전체 범위의 비밀글 열람 권한자는 모든 비밀글 본문으로 걸린다.
     *
     * @scenario case=board_wide_secret_reader_matches_all_secret_bodies
     *
     * @effects board_wide_secret_reader_matches_all_bodies, list_total_matches_rows
     *
     * @return void 반환값 없음
     */
    public function test_board_wide_secret_reader_matches_all_secret_bodies(): void
    {
        $reader = $this->createUser();
        $role = Role::create(['identifier' => 'secret-reader-'.uniqid(), 'name' => ['ko' => '비밀글 열람', 'en' => 'Secret Reader']]);
        $permission = Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$this->board->slug}.posts.read-secret"],
            ['name' => ['ko' => '비밀글 열람', 'en' => 'Read Secret'], 'type' => 'user']
        );
        $role->permissions()->attach($permission->id, ['scope_type' => null, 'granted_at' => now()]);
        $reader->roles()->attach($role->id);

        $response = $this->actingAs($reader)->search('숨은낱말', 'content');

        $this->assertCount(3, $this->titles($response));
        $this->assertTotalMatchesRows($response);
    }

    /**
     * 관리자 목록 검색은 바뀌지 않는다 — 비밀글 본문으로도 걸린다.
     *
     * @scenario case=admin_list_search_is_unchanged
     *
     * @effects admin_list_search_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_admin_list_search_is_unchanged(): void
    {
        $role = Role::create(['identifier' => 'secret-search-admin-'.uniqid(), 'name' => ['ko' => '관리자', 'en' => 'Admin'], 'is_active' => true]);
        $permission = Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$this->board->slug}.admin.posts.read"],
            ['name' => ['ko' => '글 조회', 'en' => 'Read'], 'type' => 'admin']
        );
        $role->permissions()->attach($permission->id, ['scope_type' => null, 'granted_at' => now()]);
        $admin = User::factory()->create(['status' => 'active']);
        $admin->roles()->attach($role->id);
        $this->resetPermissionMiddlewareCache();

        $response = $this->actingAs($admin)
            ->getJson("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts?search=".urlencode('숨은낱말').'&search_field=content')
            ->assertOk();

        $this->assertCount(3, $this->titles($response));
    }

    // =========================================================================
    // 도우미
    // =========================================================================

    /**
     * 사용자 목록을 검색합니다.
     *
     * @param  string  $keyword  검색어
     * @param  string  $field  검색 대상
     * @return TestResponse 응답
     */
    private function search(string $keyword, string $field): TestResponse
    {
        return $this->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts?search=".urlencode($keyword)."&search_field={$field}")
            ->assertOk();
    }

    /**
     * 목록 응답의 글 제목을 돌려줍니다.
     *
     * @param  TestResponse  $response  목록 응답
     * @return array<int, string> 제목 목록
     */
    private function titles(TestResponse $response): array
    {
        return array_values(array_map(fn ($row) => (string) $row['title'], $response->json('data.data') ?? []));
    }

    /**
     * 목록 건수와 총 건수가 같은지 단언합니다 (한 페이지 안).
     *
     * @param  TestResponse  $response  목록 응답
     * @return void 반환값 없음
     */
    private function assertTotalMatchesRows(TestResponse $response): void
    {
        $this->assertSame(count($response->json('data.data') ?? []), (int) $response->json('data.pagination.total'), '목록 건수와 총 건수가 다르다');
    }
}
