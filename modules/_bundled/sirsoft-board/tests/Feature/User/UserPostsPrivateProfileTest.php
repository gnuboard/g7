<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * 비공개 회원의 작성 글 모아보기와 통계 API (코어 7.2.2 프로필 공개 선택)
 *
 * 회원이 프로필을 비공개로 골랐으면 `/users/{uuid}/posts` 와 `/posts/stats` 는 본인이 아닌 모든 사람(비로그인,
 * 다른 회원, 관리자)에게 403 과 코드 `profile_private` 를 돌려준다. 404 는 「회원 없음」과 섞이므로 쓰지 않는다.
 * 본인은 그대로 200 이고, 공개 회원은 지금과 같다.
 */
#[Group('board')]
#[Group('user-public-posts')]
class UserPostsPrivateProfileTest extends BoardTestCase
{
    /**
     * 작성 글의 주인 (테스트마다 공개 여부를 정한다)
     */
    private User $owner;

    /**
     * 테스트 게시판 slug
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'user-posts-private-profile';
    }

    /**
     * 기본 게시판 속성
     *
     * @param  string  $slug  게시판 slug
     * @return array<string, mixed> 게시판 속성
     */
    protected function getDefaultBoardAttributes(string $slug): array
    {
        return [
            'slug' => $slug,
            'name' => ['ko' => '비공개 프로필 테스트 게시판', 'en' => 'Private Profile Test Board'],
            'is_active' => true,
            'blocked_keywords' => [],
        ];
    }

    /**
     * 글 주인과 그가 쓴 글·댓글을 만들고, 비회원과 회원에게 읽기 권한을 줍니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        // 회원 id 기반 API 라 다른 테스트가 남긴 글이 섞이지 않게 비운다(UserPublicPostsApiTest 와 같은 이유).
        DB::table('board_posts')->delete();
        DB::table('board_comments')->delete();

        $this->setGuestPermissions(['posts.read', 'comments.read']);
        $this->grantUserRolePermissions(['posts.read', 'comments.read']);

        $this->owner = $this->createUser();

        $post = Post::create([
            'board_id' => $this->board->id,
            'title' => '주인의 글',
            'content' => '주인의 글 본문',
            'user_id' => $this->owner->id,
            'ip_address' => '127.0.0.1',
            'is_notice' => false,
            'is_secret' => false,
            'status' => PostStatus::Published->value,
        ]);

        Comment::create([
            'board_id' => $this->board->id,
            'post_id' => $post->id,
            'content' => '주인의 댓글',
            'user_id' => $this->owner->id,
            'status' => PostStatus::Published->value,
        ]);
    }

    /**
     * 글 주인의 프로필 공개 여부를 바꿉니다.
     *
     * @param  bool  $public  공개면 true
     * @return void 반환값 없음
     */
    private function setOwnerProfilePublic(bool $public): void
    {
        $this->owner->forceFill(['profile_public' => $public])->save();
        $this->owner->refresh();
    }

    /**
     * 토큰 헤더를 만듭니다 (한 테스트 안에서 보는 사람을 바꾸므로 가드를 비운다).
     *
     * @param  User|null  $viewer  보는 사람 (null 이면 비로그인)
     * @return array<string, string> 요청 헤더
     */
    private function headersFor(?User $viewer): array
    {
        $this->app['auth']->forgetGuards();

        $headers = ['Accept' => 'application/json'];
        if ($viewer !== null) {
            $headers['Authorization'] = 'Bearer '.$viewer->createToken('test')->plainTextToken;
        }

        return $headers;
    }

    /**
     * 작성 글 모아보기 API 를 부릅니다.
     *
     * @param  User|null  $viewer  보는 사람 (null 이면 비로그인)
     * @return TestResponse 응답
     */
    private function fetchPosts(?User $viewer): TestResponse
    {
        return $this->getJson("/api/modules/sirsoft-board/users/{$this->owner->uuid}/posts", $this->headersFor($viewer));
    }

    /**
     * 작성 글 통계 API 를 부릅니다.
     *
     * @param  User|null  $viewer  보는 사람 (null 이면 비로그인)
     * @return TestResponse 응답
     */
    private function fetchStats(?User $viewer): TestResponse
    {
        return $this->getJson("/api/modules/sirsoft-board/users/{$this->owner->uuid}/posts/stats", $this->headersFor($viewer));
    }

    /**
     * 최고관리자를 만듭니다 (관리자 역할 + is_super).
     *
     * @return User 최고관리자
     */
    private function superAdmin(): User
    {
        $admin = $this->createAdminUser();
        $admin->forceFill(['is_super' => true])->save();

        return $admin->refresh();
    }

    /**
     * 403 응답이 비공개 코드를 싣고 글·통계 데이터를 싣지 않는지 확인합니다.
     *
     * @param  TestResponse  $response  응답
     * @param  string  $who  보는 사람 설명 (실패 메시지용)
     * @return void 반환값 없음
     */
    private function assertPrivateDenied(TestResponse $response, string $who): void
    {
        $response->assertStatus(403);
        $this->assertSame('profile_private', $response->json('errors.code'), "{$who}에게 비공개 코드가 실리지 않았다");
        $this->assertNull($response->json('data'), "{$who}에게 비공개 회원의 글 데이터가 실렸다");
        $this->assertStringNotContainsString('주인의 글', json_encode($response->json(), JSON_UNESCAPED_UNICODE));
    }

    /**
     * 비공개 회원의 작성 글 모아보기는 비로그인, 다른 회원, 관리자 토큰 모두 403 `profile_private` 이다.
     *
     * @scenario case=private_posts_denied_to_others
     *
     * @effects private_posts_denied_to_guest, private_posts_denied_to_other_member, private_posts_denied_to_admin, private_denial_uses_profile_private_code
     *
     * @return void 반환값 없음
     */
    public function test_private_member_posts_are_denied_to_everyone_but_the_owner(): void
    {
        $this->setOwnerProfilePublic(false);
        $otherMember = $this->createUser();
        $admin = $this->superAdmin();

        $this->assertPrivateDenied($this->fetchPosts(null), '비로그인');
        $this->assertPrivateDenied($this->fetchPosts($otherMember), '다른 회원');
        $this->assertPrivateDenied($this->fetchPosts($admin), '관리자');
    }

    /**
     * 비공개 회원의 작성 글 통계도 비로그인, 다른 회원, 관리자 토큰 모두 403 `profile_private` 이다.
     *
     * @scenario case=private_stats_denied_to_others
     *
     * @effects private_stats_denied_to_guest, private_stats_denied_to_other_member, private_stats_denied_to_admin, private_denial_uses_profile_private_code
     *
     * @return void 반환값 없음
     */
    public function test_private_member_stats_are_denied_to_everyone_but_the_owner(): void
    {
        $this->setOwnerProfilePublic(false);
        $otherMember = $this->createUser();
        $admin = $this->superAdmin();

        $this->assertPrivateDenied($this->fetchStats(null), '비로그인');
        $this->assertPrivateDenied($this->fetchStats($otherMember), '다른 회원');
        $this->assertPrivateDenied($this->fetchStats($admin), '관리자');
    }

    /**
     * 비공개 회원 본인은 자기 작성 글 모아보기와 통계를 그대로 200 으로 본다.
     *
     * @scenario case=private_owner_sees_own
     *
     * @effects private_owner_gets_posts, private_owner_gets_stats
     *
     * @return void 반환값 없음
     */
    public function test_private_member_owner_still_sees_own_posts_and_stats(): void
    {
        $this->setOwnerProfilePublic(false);

        $posts = $this->fetchPosts($this->owner)->assertOk();
        $this->assertSame(['주인의 글'], array_column($posts->json('data.data'), 'title'));

        $stats = $this->fetchStats($this->owner)->assertOk();
        $this->assertSame(1, (int) $stats->json('data.posts_count'));
        $this->assertSame(1, (int) $stats->json('data.comments_count'));
    }

    /**
     * 공개 회원(기본값)의 작성 글 모아보기와 통계는 지금처럼 비로그인, 다른 회원 모두 200 이다.
     *
     * @scenario case=public_profile_unchanged
     *
     * @effects public_posts_open_to_guest, public_posts_open_to_other_member, public_stats_open_to_guest
     *
     * @return void 반환값 없음
     */
    public function test_public_member_posts_and_stats_stay_open(): void
    {
        // 마이그레이션 기본값(true)을 그대로 쓴다 — 아무것도 바꾸지 않은 회원
        $this->assertTrue((bool) $this->owner->fresh()->profile_public, '새 회원의 기본 공개 여부가 공개가 아니다');

        $guest = $this->fetchPosts(null)->assertOk();
        $this->assertSame(['주인의 글'], array_column($guest->json('data.data'), 'title'));

        $member = $this->fetchPosts($this->createUser())->assertOk();
        $this->assertSame(['주인의 글'], array_column($member->json('data.data'), 'title'));

        $stats = $this->fetchStats(null)->assertOk();
        $this->assertSame(1, (int) $stats->json('data.posts_count'));
        $this->assertSame(1, (int) $stats->json('data.comments_count'));
    }
}
