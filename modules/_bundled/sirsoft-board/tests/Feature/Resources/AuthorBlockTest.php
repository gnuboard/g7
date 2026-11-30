<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Resources;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\DisplayName\DisplayNameTruncator;
use App\DisplayName\NicknameRequirement;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Modules\Sirsoft\Board\DisplayName\BoardDisplayNames;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * 글·댓글 응답의 작성자 블록 (코어 7.2.2)
 *
 * - `author.profile_public`: 회원이 프로필을 공개했는지. 거짓이면 이름 메뉴가 [프로필 보기]·[작성 글]을 숨긴다.
 *   비회원은 늘 false 다.
 * - 비회원 이름도 표시 이름 계산기를 거친다. 그래서 「최대 글자 수」가 회원 이름과 같게 걸린다.
 *   관리자 화면 요청은 관리자 영역(audience admin)이라 자르지 않는다.
 */
#[Group('board')]
class AuthorBlockTest extends BoardTestCase
{
    /** 최대 글자 수 8 에서 잘리는 비회원 이름 (11자) */
    private const LONG_GUEST_NAME = '비회원가나다라마바사아';

    /** 위 이름을 8자로 자른 값 */
    private const TRUNCATED_GUEST_NAME = '비회원가나다라마'.DisplayNameTruncator::ELLIPSIS;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'author-block-profile-public';
    }

    /**
     * 표시 이름 설정을 기본값으로 되돌리고(최대 글자 수 0) 비회원·회원에게 읽기 권한을 줍니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->memberSettings([
            'display_name_areas' => null,
            'display_name_selectable_kinds' => ['name'],
            'display_name_member_default_kind' => 'name',
            'display_name_max_length' => 0,
        ]);
        $this->updateBoardSettings([
            'use_comment' => true,
            'secret_mode' => 'disabled',
            'display_name_setting' => null,
            'order_by' => 'created_at',
            'order_direction' => 'DESC',
        ]);
        $this->setGuestPermissions(['posts.read', 'comments.read']);
        $this->grantUserRolePermissions(['posts.read', 'comments.read']);
    }

    /**
     * 회원 탭의 표시 이름 설정을 바꿉니다.
     *
     * @param  array<string, mixed>  $member  설정 키 => 값
     * @return void 반환값 없음
     */
    private function memberSettings(array $member): void
    {
        foreach ($member as $key => $value) {
            config(["g7_settings.core.member.{$key}" => $value]);
        }
        app(NicknameRequirement::class)->flush();
        app(BoardDisplayNames::class)->flush();
    }

    /**
     * 이름과 공개 여부를 정한 회원을 만듭니다.
     *
     * @param  string  $name  이름
     * @param  bool  $public  프로필 공개 여부
     * @return User 회원
     */
    private function member(string $name, bool $public): User
    {
        $user = $this->createUser();
        $user->forceFill(['name' => $name, 'profile_public' => $public])->save();

        return $user->refresh();
    }

    /**
     * 사용자 화면의 글 목록 주소를 만듭니다.
     *
     * @return string 주소
     */
    private function listUrl(): string
    {
        return "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts";
    }

    /**
     * 관리자 화면의 글 목록 주소를 만듭니다.
     *
     * @return string 주소
     */
    private function adminListUrl(): string
    {
        return "/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts";
    }

    /**
     * 게시글 관리 권한을 가진 관리자를 만듭니다.
     *
     * @return User 관리자
     */
    private function boardAdmin(): User
    {
        $admin = $this->createAdminUser([
            "sirsoft-board.{$this->board->slug}.admin.posts.read",
            "sirsoft-board.{$this->board->slug}.admin.manage",
            'core.users.read',
        ]);
        $this->resetPermissionMiddlewareCache();

        return $admin;
    }

    /**
     * 목록 행에서 글 ID => 작성자 블록을 뽑습니다.
     *
     * @param  array<int, array<string, mixed>>  $rows  목록 행
     * @return array<int, array<string, mixed>> 글 ID => 작성자 블록
     */
    private function authorsById(array $rows): array
    {
        $authors = [];
        foreach ($rows as $row) {
            $authors[(int) $row['id']] = $row['author'] ?? [];
        }

        return $authors;
    }

    /**
     * 댓글 목록에서 댓글 ID => 작성자 블록을 뽑습니다.
     *
     * @param  array<int, array<string, mixed>>  $comments  댓글 행
     * @return array<int, array<string, mixed>> 댓글 ID => 작성자 블록
     */
    private function commentAuthorsById(array $comments): array
    {
        $authors = [];
        foreach ($comments as $comment) {
            $authors[(int) $comment['id']] = $comment['author'] ?? [];
        }

        return $authors;
    }

    // ==========================================
    // profile_public
    // ==========================================

    /**
     * 글 목록과 글 상세의 작성자 블록은 공개 회원 true, 비공개 회원 false, 비회원 false 를 싣는다.
     *
     * @scenario case=post_author_profile_public
     *
     * @effects post_author_public_member_true, post_author_private_member_false, post_author_guest_false
     *
     * @return void 반환값 없음
     */
    public function test_post_author_block_carries_profile_public(): void
    {
        $public = $this->member('공개회원', true);
        $private = $this->member('비공개회원', false);
        $publicPostId = $this->createTestPost(['user_id' => $public->id, 'author_name' => null, 'title' => '공개 회원 글']);
        $privatePostId = $this->createTestPost(['user_id' => $private->id, 'author_name' => null, 'title' => '비공개 회원 글']);
        $guestPostId = $this->createTestPost(['user_id' => null, 'author_name' => '지나가던손님', 'title' => '비회원 글']);

        $authors = $this->authorsById($this->getJson($this->listUrl())->assertOk()->json('data.data'));
        $this->assertCount(3, array_intersect_key($authors, array_flip([$publicPostId, $privatePostId, $guestPostId])), '목록에 세 글이 모두 나와야 한다');

        $this->assertTrue($authors[$publicPostId]['profile_public'], '공개 회원 글의 작성자 블록이 공개가 아니다');
        $this->assertFalse($authors[$privatePostId]['profile_public'], '비공개 회원 글의 작성자 블록이 공개로 나갔다');
        $this->assertFalse($authors[$guestPostId]['profile_public'], '비회원 글의 작성자 블록이 공개로 나갔다');

        // 상세도 같은 블록이다
        $this->assertTrue($this->getJson($this->listUrl()."/{$publicPostId}")->assertOk()->json('data.author.profile_public'));
        $this->assertFalse($this->getJson($this->listUrl()."/{$privatePostId}")->assertOk()->json('data.author.profile_public'));
        $this->assertFalse($this->getJson($this->listUrl()."/{$guestPostId}")->assertOk()->json('data.author.profile_public'));
    }

    /**
     * 댓글의 작성자 블록도 공개 회원 true, 비공개 회원 false, 비회원 false 를 싣는다.
     *
     * @scenario case=comment_author_profile_public
     *
     * @effects comment_author_public_member_true, comment_author_private_member_false, comment_author_guest_false
     *
     * @return void 반환값 없음
     */
    public function test_comment_author_block_carries_profile_public(): void
    {
        $public = $this->member('공개회원', true);
        $private = $this->member('비공개회원', false);
        $postId = $this->createTestPost(['user_id' => $public->id, 'author_name' => null]);
        $publicCommentId = $this->createTestComment($postId, ['user_id' => $public->id, 'author_name' => null]);
        $privateCommentId = $this->createTestComment($postId, ['user_id' => $private->id, 'author_name' => null]);
        $guestCommentId = $this->createTestComment($postId, ['user_id' => null, 'author_name' => '댓글손님']);

        $comments = $this->getJson($this->listUrl()."/{$postId}")->assertOk()->json('data.comments') ?? [];
        $authors = $this->commentAuthorsById($comments);
        $this->assertCount(3, array_intersect_key($authors, array_flip([$publicCommentId, $privateCommentId, $guestCommentId])), '상세에 세 댓글이 모두 나와야 한다');

        $this->assertTrue($authors[$publicCommentId]['profile_public'], '공개 회원 댓글의 작성자 블록이 공개가 아니다');
        $this->assertFalse($authors[$privateCommentId]['profile_public'], '비공개 회원 댓글의 작성자 블록이 공개로 나갔다');
        $this->assertFalse($authors[$guestCommentId]['profile_public'], '비회원 댓글의 작성자 블록이 공개로 나갔다');
    }

    // ==========================================
    // 비회원 이름의 최대 글자 수
    // ==========================================

    /**
     * 최대 글자 수 8 이면 사용자 화면의 비회원 글·댓글 이름이 「비회원가나다라마…」로 잘린다.
     *
     * @scenario case=guest_name_truncated_on_user_screen
     *
     * @effects guest_post_name_truncated_in_list, guest_post_name_truncated_in_detail, guest_comment_name_truncated
     *
     * @return void 반환값 없음
     */
    public function test_guest_names_are_truncated_on_the_user_screen(): void
    {
        $postId = $this->createTestPost(['user_id' => null, 'author_name' => self::LONG_GUEST_NAME]);
        $commentId = $this->createTestComment($postId, ['user_id' => null, 'author_name' => self::LONG_GUEST_NAME]);

        $this->memberSettings(['display_name_max_length' => 8]);

        $authors = $this->authorsById($this->getJson($this->listUrl())->assertOk()->json('data.data'));
        $this->assertSame(self::TRUNCATED_GUEST_NAME, $authors[$postId]['name'] ?? null);

        $detail = $this->getJson($this->listUrl()."/{$postId}")->assertOk();
        $this->assertSame(self::TRUNCATED_GUEST_NAME, $detail->json('data.author.name'));

        $commentAuthors = $this->commentAuthorsById($detail->json('data.comments') ?? []);
        $this->assertSame(self::TRUNCATED_GUEST_NAME, $commentAuthors[$commentId]['name'] ?? null);
    }

    /**
     * 최대 글자 수가 0(기본값)이면 비회원 이름은 자르지 않는다 — 설정을 바꾸지 않은 사이트는 지금과 같다.
     *
     * @scenario case=guest_name_untouched_by_default
     *
     * @effects guest_name_full_when_max_length_zero
     *
     * @return void 반환값 없음
     */
    public function test_guest_names_are_not_truncated_by_default(): void
    {
        $postId = $this->createTestPost(['user_id' => null, 'author_name' => self::LONG_GUEST_NAME]);

        $detail = $this->getJson($this->listUrl()."/{$postId}")->assertOk();
        $this->assertSame(self::LONG_GUEST_NAME, $detail->json('data.author.name'));
    }

    /**
     * 관리자 화면 요청은 최대 글자 수 8 이어도 비회원 이름을 자르지 않는다.
     *
     * @scenario case=guest_name_untouched_on_admin_screen
     *
     * @effects admin_list_guest_name_not_truncated
     *
     * @return void 반환값 없음
     */
    public function test_admin_screen_does_not_truncate_guest_names(): void
    {
        $postId = $this->createTestPost(['user_id' => null, 'author_name' => self::LONG_GUEST_NAME]);
        $admin = $this->boardAdmin();

        $this->memberSettings(['display_name_max_length' => 8]);

        $rows = $this->actingAs($admin)->getJson($this->adminListUrl())->assertOk()->json('data.data');
        $authors = $this->authorsById($rows);
        $this->assertArrayHasKey($postId, $authors, '관리자 목록에 비회원 글이 나와야 한다');
        $this->assertSame(self::LONG_GUEST_NAME, $authors[$postId]['name'] ?? null, '관리자 화면에서 비회원 이름이 잘렸다');
    }

    /**
     * 인기글 응답의 회원 작성자에도 uuid 와 공개 여부가 실린다. uuid 가 없으면 화면이 「계정이 지워진 회원」으로 보고
     * 모든 인기글 작성자를 「탈퇴한 사용자」로 그렸다(7.2.1 까지의 결함). 비회원 글은 uuid 가 없고 비회원으로 남는다.
     *
     * @scenario case=popular_author_identity
     *
     * @effects popular_member_author_has_uuid, popular_author_profile_public, popular_guest_author_has_no_uuid
     *
     * @return void 반환값 없음
     */
    public function test_popular_posts_author_carries_uuid_and_profile_public(): void
    {
        $public = $this->createUser();
        $private = $this->createUser();
        $private->forceFill(['profile_public' => false])->save();

        $this->createTestPost(['user_id' => $public->id, 'author_name' => null, 'title' => 'i960 인기 공개', 'view_count' => 900]);
        $this->createTestPost(['user_id' => $private->id, 'author_name' => null, 'title' => 'i960 인기 비공개', 'view_count' => 800]);
        $this->createTestPost(['user_id' => null, 'author_name' => '비회원', 'title' => 'i960 인기 비회원', 'view_count' => 700]);
        Cache::flush();

        $items = collect($this->getJson('/api/modules/sirsoft-board/boards/popular?period=week&limit=50')->assertOk()->json('data'));

        $pub = $items->firstWhere('title', 'i960 인기 공개');
        $this->assertSame($public->uuid, $pub['author']['uuid'] ?? null);
        $this->assertTrue($pub['author']['profile_public'] ?? null);
        $this->assertFalse($pub['author']['is_guest']);

        $priv = $items->firstWhere('title', 'i960 인기 비공개');
        $this->assertSame($private->uuid, $priv['author']['uuid'] ?? null);
        $this->assertFalse($priv['author']['profile_public'] ?? null);

        $guest = $items->firstWhere('title', 'i960 인기 비회원');
        $this->assertNull($guest['author']['uuid'] ?? null);
        $this->assertTrue($guest['author']['is_guest']);
    }
}
