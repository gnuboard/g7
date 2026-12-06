<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Admin;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\User;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * 관리자 게시글 목록 — 회원 필터(user_uuid / user_id)
 *
 * 검증 목적: 목록의 작성자 이름 메뉴에서 「이 회원으로 검색」을 고르면 화면은 회원 **UUID** 를 보낸다
 * (표시 이름은 겹칠 수 있고 회원 번호는 목록 응답에 싣지 않는다). 서버는 UUID 를 회원 번호로 바꿔
 * 거르고, 그런 회원이 없으면 빈 결과를 돌린다 — 필터를 무시하고 전체를 보이면 「이 회원의 글」 을
 * 요청한 화면에 남의 글이 뜬다(반응·스크랩 목록과 같은 규칙).
 *
 * URL: GET /api/modules/sirsoft-board/admin/board/{slug}/posts
 *
 * @scenario case=member_filter_resolves_uuid
 *
 * @effects search_member_sets_user_uuid_query, unknown_uuid_returns_empty_list
 */
#[Group('board')]
#[Group('admin')]
class PostMemberFilterTest extends BoardTestCase
{
    private User $admin;

    private User $member;

    private User $other;

    private int $memberPostId;

    private int $otherPostId;

    private int $guestPostId;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'admin-post-member-filter';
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
            'name' => ['ko' => '회원 필터 테스트 게시판', 'en' => 'Member Filter Test Board'],
            'is_active' => true,
            'secret_mode' => 'disabled',
            'blocked_keywords' => [],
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

        $slug = $this->board->slug;

        $this->admin = $this->createAdminUser([
            "sirsoft-board.{$slug}.admin.posts.read",
            "sirsoft-board.{$slug}.admin.manage",
        ]);
        $this->member = $this->createUser();
        $this->other = $this->createUser();

        $this->memberPostId = $this->createTestPost([
            'user_id' => $this->member->id,
            'author_name' => '필터 대상',
            'title' => '대상 회원의 글',
        ]);
        $this->otherPostId = $this->createTestPost([
            'user_id' => $this->other->id,
            'author_name' => '다른 회원',
            'title' => '다른 회원의 글',
        ]);
        $this->guestPostId = $this->createTestPost([
            'user_id' => null,
            'author_name' => '비회원',
            'title' => '비회원의 글',
        ]);
    }

    /**
     * user_uuid 로 그 회원의 글만 남는다.
     *
     * @scenario case=member_filter_resolves_uuid
     *
     * @effects search_member_sets_user_uuid_query
     *
     * @return void 반환값 없음
     */
    public function test_admin_post_list_filters_by_user_uuid(): void
    {
        // 거르기 전에는 셋 다 보인다 — 이 단언이 없으면 「원래 하나뿐이었다」와 구분되지 않는다
        $this->assertEqualsCanonicalizing(
            [$this->memberPostId, $this->otherPostId, $this->guestPostId],
            $this->listIds([])
        );

        $this->assertSame([$this->memberPostId], $this->listIds(['user_uuid' => $this->member->uuid]));
    }

    /**
     * user_id 로도 거를 수 있다 (종전 경로 회귀).
     *
     * @scenario case=member_filter_resolves_uuid
     *
     * @effects search_member_sets_user_uuid_query
     *
     * @return void 반환값 없음
     */
    public function test_admin_post_list_still_filters_by_user_id(): void
    {
        $this->assertSame([$this->otherPostId], $this->listIds(['user_id' => $this->other->id]));
    }

    /**
     * 번호와 UUID 가 함께 오면 번호가 이긴다 (반응·스크랩 목록과 같은 우선순위).
     *
     * @scenario case=member_filter_resolves_uuid
     *
     * @effects search_member_sets_user_uuid_query
     *
     * @return void 반환값 없음
     */
    public function test_user_id_wins_over_user_uuid(): void
    {
        $ids = $this->listIds(['user_id' => $this->other->id, 'user_uuid' => $this->member->uuid]);

        $this->assertSame([$this->otherPostId], $ids);
    }

    /**
     * 없는 UUID 는 빈 결과다 — 필터를 무시하고 전체를 보이지 않는다.
     *
     * @scenario case=member_filter_resolves_uuid
     *
     * @effects unknown_uuid_returns_empty_list
     *
     * @return void 반환값 없음
     */
    public function test_unknown_user_uuid_returns_empty_list(): void
    {
        $this->assertSame([], $this->listIds(['user_uuid' => '00000000-0000-4000-8000-000000000000']));
    }

    /**
     * UUID 모양이 아니면 422 로 막는다.
     *
     * @scenario case=member_filter_resolves_uuid
     *
     * @effects unknown_uuid_returns_empty_list
     *
     * @return void 반환값 없음
     */
    public function test_malformed_user_uuid_is_rejected(): void
    {
        $slug = $this->board->slug;

        $this->actingAs($this->admin)
            ->getJson("/api/modules/sirsoft-board/admin/board/{$slug}/posts?user_uuid=not-a-uuid")
            ->assertStatus(422);
    }

    /**
     * 목록을 조회해 게시글 ID 를 돌려줍니다.
     *
     * @param  array<string, mixed>  $query  쿼리 파라미터
     * @return array<int, int> 게시글 ID 목록
     */
    private function listIds(array $query): array
    {
        $slug = $this->board->slug;
        $base = "/api/modules/sirsoft-board/admin/board/{$slug}/posts";
        $url = $query === [] ? $base : $base.'?'.http_build_query($query);

        $response = $this->actingAs($this->admin)->getJson($url);
        $response->assertStatus(200);

        return array_map('intval', array_column($response->json('data.data') ?? [], 'id'));
    }
}
