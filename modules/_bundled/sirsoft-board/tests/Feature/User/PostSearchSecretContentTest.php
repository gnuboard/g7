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
 * 권한자·게시판 관리자는 지금처럼 본문으로도 걸린다(S22). 관리자 목록도 그 관리자가 볼 수 있는 본문으로만 걸린다
 * (KVE-2026-3719). 목록과 총 건수가 같은 조건을 쓴다.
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
     * 관리자 목록 검색도 그 관리자가 상세에서 볼 수 있는 본문으로만 걸리고, 제목으로는 모두 걸린다.
     *
     * 글 조회 권한만 = 공개 글 / 비밀글 열람 권한(전체 범위) = 비밀글까지 / 게시판 관리 권한 = 블라인드·삭제된 글까지.
     *
     * @scenario case=admin_list_search_follows_admin_body_permission
     *
     * @effects admin_unreadable_body_not_matched, admin_secret_reader_matches_secret_body_only, admin_manager_matches_all_bodies, admin_titles_still_matched, admin_list_total_matches_rows
     *
     * @return void 반환값 없음
     */
    public function test_admin_list_search_follows_admin_body_permission(): void
    {
        $base = ['content' => '숨은낱말 이 들어간 본문입니다.', 'user_id' => $this->otherAuthor->id, 'author_name' => null];
        $this->createTestPost(['title' => '블라인드 제목', 'status' => 'blinded'] + $base);
        $this->createTestPost(['title' => '삭제된 제목', 'deleted_at' => now()] + $base);

        $reader = $this->adminWith(['admin.posts.read']);
        $secretReader = $this->adminWith(['admin.posts.read', 'admin.posts.read-secret']);
        $manager = $this->adminWith(['admin.posts.read', 'admin.manage']);

        foreach (['content', 'title_content', 'all'] as $field) {
            $this->assertSame(['공개 안내 글'], $this->adminTitles($reader, '숨은낱말', $field), "{$field}: 글 조회 권한만");
            $this->assertSame(['공개 안내 글', '남의 비밀 제목', '내 비밀 제목'], $this->adminTitles($secretReader, '숨은낱말', $field), "{$field}: 비밀글 열람 권한");
            $this->assertSame(
                ['공개 안내 글', '남의 비밀 제목', '내 비밀 제목', '블라인드 제목', '삭제된 제목'],
                $this->adminTitles($manager, '숨은낱말', $field),
                "{$field}: 게시판 관리 권한"
            );
        }

        foreach (['title', 'title_content', 'all'] as $field) {
            foreach (['남의 비밀 제목', '블라인드 제목'] as $title) {
                $this->assertSame([$title], $this->adminTitles($reader, $title, $field), "{$field}: 제목 검색");
            }
        }
    }

    /**
     * 비밀글을 볼 수 없는 관리자가 비밀 답글 본문으로 검색해도 그 원글이 결과에 나오지 않는다.
     *
     * @scenario case=admin_reply_match_follows_admin_body_permission
     *
     * @effects admin_secret_reply_body_does_not_surface_parent, admin_manager_reply_body_surfaces_parent, admin_list_total_matches_rows
     *
     * @return void 반환값 없음
     */
    public function test_admin_reply_match_follows_admin_body_permission(): void
    {
        $parent = $this->createTestPost(['title' => '답글 달린 원글', 'content' => '원글 본문']);
        $reply = ['content' => '답글낱말 본문', 'parent_id' => $parent, 'depth' => 1, 'user_id' => $this->otherAuthor->id, 'author_name' => null];
        $this->createTestPost(['title' => '비밀 답글', 'is_secret' => true] + $reply);

        $reader = $this->adminWith(['admin.posts.read']);
        $manager = $this->adminWith(['admin.posts.read', 'admin.manage']);

        foreach (['content', 'title_content', 'all'] as $field) {
            $this->assertSame([], $this->adminTitles($reader, '답글낱말', $field), "{$field}: 글 조회 권한만");
            $this->assertSame(['답글 달린 원글'], $this->adminTitles($manager, '답글낱말', $field), "{$field}: 게시판 관리 권한");
        }
        $this->assertSame(['답글 달린 원글'], $this->adminTitles($reader, '비밀 답글', 'title'), '답글 제목으로는 원글이 걸린다');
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
     * 이 게시판의 지정한 관리자 권한만 가진 관리자를 만듭니다.
     *
     * @param  array<int, string>  $actions  권한 액션
     * @return User 관리자
     */
    private function adminWith(array $actions): User
    {
        $role = Role::create(['identifier' => 'secret-search-admin-'.uniqid(), 'name' => ['ko' => '관리자', 'en' => 'Admin'], 'is_active' => true]);
        foreach ($actions as $action) {
            $permission = Permission::firstOrCreate(
                ['identifier' => "sirsoft-board.{$this->board->slug}.{$action}"],
                ['name' => ['ko' => $action, 'en' => $action], 'type' => 'admin']
            );
            $role->permissions()->attach($permission->id, ['scope_type' => null, 'granted_at' => now()]);
        }
        $admin = User::factory()->create(['status' => 'active']);
        $admin->roles()->attach($role->id);
        $this->resetPermissionMiddlewareCache();

        return $admin;
    }

    /**
     * 관리자 목록은 `search` 가 아니라 `filters[0][field|value]` 로 검색어를 받는다 — `search` 로 부르면 검색 없는 목록을 잰다.
     *
     * 관리자 목록을 검색해 원글 제목을 정렬해 돌려주고 총 건수가 같은지 확인합니다 (원글 아래 답글 줄은 뺀다).
     *
     * @param  User  $admin  검색하는 관리자
     * @param  string  $keyword  검색어
     * @param  string  $field  검색 대상
     * @return array<int, string> 원글 제목
     */
    private function adminTitles(User $admin, string $keyword, string $field): array
    {
        $response = $this->actingAs($admin)
            ->getJson("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts?".http_build_query(['filters' => [['field' => $field, 'value' => $keyword]]]))
            ->assertOk();
        $roots = array_filter($response->json('data.data') ?? [], fn ($row) => empty($row['parent_id']));
        $titles = array_values(array_map(fn ($row) => (string) $row['title'], $roots));
        sort($titles);
        $this->assertSame(count($titles), (int) $response->json('data.pagination.total'), "{$field} 목록 건수와 총 건수가 다르다");

        return $titles;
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
