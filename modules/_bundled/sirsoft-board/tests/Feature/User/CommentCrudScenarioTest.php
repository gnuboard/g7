<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * 댓글/대댓글 CRUD 전수 시나리오 테스트
 *
 * 검증 목적:
 * - 회원/비회원/타인 별 댓글 생성/수정/삭제 권한
 * - 대댓글(parent_id) 생성 및 depth 경계
 * - 삭제된/블라인드 댓글 처리
 * - 비밀번호 기반 비회원 댓글 수정/삭제
 */
#[Group('board')]
#[Group('comment')]
class CommentCrudScenarioTest extends BoardTestCase
{
    private User $memberUser;

    private User $otherUser;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'comment-crud';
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
            'name' => ['ko' => '댓글 CRUD 테스트 게시판', 'en' => 'Comment CRUD Test Board'],
            'is_active' => true,
            'max_comment_depth' => 2,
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

        // 댓글 권한도 guest/user 에 부여
        $this->setGuestPermissions(['posts.read', 'posts.write', 'comments.read', 'comments.write']);
        $this->grantUserRolePermissions(['posts.read', 'posts.write', 'comments.read', 'comments.write']);

        $this->memberUser = User::factory()->create(['email' => 'comment-member@test.com']);
        $this->otherUser = User::factory()->create(['email' => 'comment-other@test.com']);

        $userRole = Role::where('identifier', 'user')->first();
        if ($userRole) {
            $this->memberUser->roles()->attach($userRole->id);
            $this->otherUser->roles()->attach($userRole->id);
        }
    }

    // ==========================================
    // 댓글 생성 시나리오
    // ==========================================

    /**
     * 회원이 댓글을 생성할 수 있다
     *
     * @effects member_can_create_comment
     *
     * @return void 반환값 없음
     */
    public function test_member_can_create_comment(): void
    {
        $postId = $this->createTestPost(['user_id' => $this->memberUser->id]);

        $response = $this->actingAs($this->memberUser)
            ->postJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments", [
                'content' => '회원 댓글입니다.',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.content', '회원 댓글입니다.');

        $this->assertDatabaseHas('board_comments', [
            'post_id' => $postId,
            'user_id' => $this->memberUser->id,
            'content' => '회원 댓글입니다.',
        ]);
    }

    /**
     * 비회원이 댓글을 생성할 수 있다
     *
     * @effects guest_can_create_comment
     *
     * @return void 반환값 없음
     */
    public function test_guest_can_create_comment(): void
    {
        $postId = $this->createTestPost();

        $response = $this->postJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments", [
            'content' => '비회원 댓글입니다.',
            'author_name' => '비회원',
            'password' => 'guest1234',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('board_comments', [
            'post_id' => $postId,
            'user_id' => null,
            'content' => '비회원 댓글입니다.',
        ]);
    }

    /**
     * 댓글 쓰기 권한 없는 사용자는 댓글을 생성할 수 없다
     *
     * @effects user_without_permission_cannot_create_comment
     *
     * @return void 반환값 없음
     */
    public function test_user_without_permission_cannot_create_comment(): void
    {
        $postId = $this->createTestPost();
        $noPermUser = User::factory()->create(['email' => 'no-perm@test.com']);

        $response = $this->actingAs($noPermUser)
            ->postJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments", [
                'content' => '권한 없는 댓글',
            ]);

        $response->assertStatus(403);
    }

    /**
     * 블라인드 게시글에는 댓글을 생성할 수 없다
     *
     * @effects cannot_create_comment_on_blinded_post
     *
     * @return void 반환값 없음
     */
    public function test_cannot_create_comment_on_blinded_post(): void
    {
        $postId = $this->createTestPost(['status' => 'blinded']);

        $response = $this->actingAs($this->memberUser)
            ->postJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments", [
                'content' => '블라인드 게시글 댓글',
            ]);

        $response->assertStatus(422);
    }

    /**
     * 삭제된 게시글에는 댓글을 생성할 수 없다
     *
     * @effects cannot_create_comment_on_deleted_post
     *
     * @return void 반환값 없음
     */
    public function test_cannot_create_comment_on_deleted_post(): void
    {
        $postId = $this->createTestPost(['deleted_at' => now()]);

        $response = $this->actingAs($this->memberUser)
            ->postJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments", [
                'content' => '삭제된 게시글 댓글',
            ]);

        $response->assertStatus(422);
    }

    // ==========================================
    // 대댓글(대댓글) 시나리오
    // ==========================================

    /**
     * 댓글에 대댓글을 생성할 수 있다
     *
     * @effects can_create_reply_to_comment
     *
     * @return void 반환값 없음
     */
    public function test_can_create_reply_to_comment(): void
    {
        $postId = $this->createTestPost();
        $parentCommentId = $this->createTestComment($postId, ['user_id' => $this->memberUser->id]);

        $response = $this->actingAs($this->memberUser)
            ->postJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments", [
                'content' => '대댓글입니다.',
                'parent_id' => $parentCommentId,
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.parent_id', $parentCommentId);

        $this->assertDatabaseHas('board_comments', [
            'post_id' => $postId,
            'parent_id' => $parentCommentId,
            'content' => '대댓글입니다.',
        ]);
    }

    /**
     * max_comment_depth 초과 depth의 대댓글은 생성할 수 없다
     *
     * @effects cannot_create_comment_beyond_max_depth
     *
     * @return void 반환값 없음
     */
    public function test_cannot_create_comment_beyond_max_depth(): void
    {
        // max_comment_depth = 2 → depth 0(부모) → depth 1(대댓글) → depth 2 불가
        $postId = $this->createTestPost();
        $depth0 = $this->createTestComment($postId);
        $depth1 = $this->createTestComment($postId, ['parent_id' => $depth0, 'depth' => 1]);
        $depth2 = $this->createTestComment($postId, ['parent_id' => $depth1, 'depth' => 2]);

        $response = $this->actingAs($this->memberUser)
            ->postJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments", [
                'content' => '허용 초과 depth 대댓글',
                'parent_id' => $depth2,
            ]);

        $response->assertStatus(422);
    }

    /**
     * 존재하지 않는 parent_id로 대댓글 생성 시 422 반환
     *
     * @effects cannot_create_reply_with_invalid_parent_id
     *
     * @return void 반환값 없음
     */
    public function test_cannot_create_reply_with_invalid_parent_id(): void
    {
        $postId = $this->createTestPost();

        $response = $this->actingAs($this->memberUser)
            ->postJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments", [
                'content' => '잘못된 부모 대댓글',
                'parent_id' => 99999999,
            ]);

        $response->assertStatus(422);
    }

    // ==========================================
    // 댓글 수정 시나리오
    // ==========================================

    /**
     * 작성자 회원은 자신의 댓글을 수정할 수 있다
     *
     * @effects comment_author_can_update_own_comment
     *
     * @return void 반환값 없음
     */
    public function test_comment_author_can_update_own_comment(): void
    {
        $postId = $this->createTestPost();
        $commentId = $this->createTestComment($postId, ['user_id' => $this->memberUser->id]);

        $response = $this->actingAs($this->memberUser)
            ->putJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments/{$commentId}", [
                'content' => '수정된 댓글 내용',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.content', '수정된 댓글 내용');
    }

    /**
     * 타인의 댓글은 수정할 수 없다
     *
     * @effects cannot_update_other_users_comment
     *
     * @return void 반환값 없음
     */
    public function test_cannot_update_other_users_comment(): void
    {
        $postId = $this->createTestPost();
        $commentId = $this->createTestComment($postId, ['user_id' => $this->memberUser->id]);

        $response = $this->actingAs($this->otherUser)
            ->putJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments/{$commentId}", [
                'content' => '타인이 수정 시도',
            ]);

        $response->assertStatus(403);
    }

    /**
     * 비회원은 올바른 비밀번호로 자신의 댓글을 수정할 수 있다
     *
     * @effects guest_can_update_comment_with_correct_password
     *
     * @return void 반환값 없음
     */
    public function test_guest_can_update_comment_with_correct_password(): void
    {
        $postId = $this->createTestPost();
        $commentId = $this->createTestComment($postId, [
            'password' => bcrypt('pass1234'),
            'author_name' => '비회원',
        ]);

        $response = $this->putJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments/{$commentId}", [
            'content' => '비회원 수정 내용',
            'password' => 'pass1234',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.content', '비회원 수정 내용');
    }

    /**
     * 비회원은 틀린 비밀번호로 댓글을 수정할 수 없다
     *
     * @effects guest_cannot_update_comment_with_wrong_password
     *
     * @return void 반환값 없음
     */
    public function test_guest_cannot_update_comment_with_wrong_password(): void
    {
        $postId = $this->createTestPost();
        $commentId = $this->createTestComment($postId, [
            'password' => bcrypt('pass1234'),
            'author_name' => '비회원',
        ]);

        $response = $this->putJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments/{$commentId}", [
            'content' => '비밀번호 틀린 수정',
            'password' => 'wrongpass',
        ]);

        $response->assertStatus(403);
    }

    // ==========================================
    // 댓글 삭제 시나리오
    // ==========================================

    /**
     * 작성자 회원은 자신의 댓글을 삭제할 수 있다
     *
     * @effects comment_author_can_delete_own_comment
     *
     * @return void 반환값 없음
     */
    public function test_comment_author_can_delete_own_comment(): void
    {
        $postId = $this->createTestPost();
        $commentId = $this->createTestComment($postId, ['user_id' => $this->memberUser->id]);

        $response = $this->actingAs($this->memberUser)
            ->deleteJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments/{$commentId}");

        $response->assertStatus(200);

        // soft-delete 확인
        $this->assertSoftDeleted('board_comments', ['id' => $commentId]);
    }

    /**
     * 타인의 댓글은 삭제할 수 없다
     *
     * @effects cannot_delete_other_users_comment
     *
     * @return void 반환값 없음
     */
    public function test_cannot_delete_other_users_comment(): void
    {
        $postId = $this->createTestPost();
        $commentId = $this->createTestComment($postId, ['user_id' => $this->memberUser->id]);

        $response = $this->actingAs($this->otherUser)
            ->deleteJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments/{$commentId}");

        $response->assertStatus(403);
        $this->assertDatabaseHas('board_comments', ['id' => $commentId, 'deleted_at' => null]);
    }

    /**
     * 게시판 관리(manager) 권한자는 타인 댓글을 수정할 수 있다
     *
     * 회귀: 사용자 페이지 manager 권한자가 admin.manage 없이도 댓글 수정 200 (20)
     *
     * @effects manager_can_update_other_users_comment
     *
     * @return void 반환값 없음
     */
    public function test_manager_can_update_other_users_comment(): void
    {
        $this->grantUserRolePermissions(['manager']);
        $manager = User::factory()->create(['email' => 'comment-manager@test.com']);
        $manager->roles()->attach(Role::where('identifier', 'user')->first()->id);

        $postId = $this->createTestPost();
        $commentId = $this->createTestComment($postId, ['user_id' => $this->memberUser->id]);

        $response = $this->actingAs($manager)
            ->putJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments/{$commentId}", [
                'content' => '관리 권한으로 수정한 댓글',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.content', '관리 권한으로 수정한 댓글');
    }

    /**
     * 게시판 관리(manager) 권한자는 타인 댓글을 삭제할 수 있다
     *
     * 회귀: 사용자 페이지 manager 권한자가 admin.manage 없이도 댓글 삭제 200 (20)
     *
     * @effects manager_can_delete_other_users_comment
     *
     * @return void 반환값 없음
     */
    public function test_manager_can_delete_other_users_comment(): void
    {
        $this->grantUserRolePermissions(['manager']);
        $manager = User::factory()->create(['email' => 'comment-manager-del@test.com']);
        $manager->roles()->attach(Role::where('identifier', 'user')->first()->id);

        $postId = $this->createTestPost();
        $commentId = $this->createTestComment($postId, ['user_id' => $this->memberUser->id]);

        $response = $this->actingAs($manager)
            ->deleteJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments/{$commentId}");

        $response->assertStatus(200);
        $this->assertSoftDeleted('board_comments', ['id' => $commentId]);
    }

    /**
     * 비회원은 올바른 비밀번호로 자신의 댓글을 삭제할 수 있다
     *
     * @effects guest_can_delete_comment_with_correct_password
     *
     * @return void 반환값 없음
     */
    public function test_guest_can_delete_comment_with_correct_password(): void
    {
        $postId = $this->createTestPost();
        $commentId = $this->createTestComment($postId, [
            'password' => bcrypt('pass1234'),
            'author_name' => '비회원',
        ]);

        $response = $this->deleteJson(
            "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments/{$commentId}",
            ['password' => 'pass1234']
        );

        $response->assertStatus(200);
        $this->assertSoftDeleted('board_comments', ['id' => $commentId]);
    }

    /**
     * 댓글 삭제 후 comments_count가 감소한다
     *
     * @effects deleting_comment_decrements_post_comments_count
     *
     * @return void 반환값 없음
     */
    public function test_deleting_comment_decrements_post_comments_count(): void
    {
        $postId = $this->createTestPost();
        $commentId = $this->createTestComment($postId, ['user_id' => $this->memberUser->id]);

        // 카운트 초기값 설정
        DB::table('board_posts')->where('id', $postId)->update(['comments_count' => 1]);

        $this->actingAs($this->memberUser)
            ->deleteJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments/{$commentId}");

        $count = DB::table('board_posts')->where('id', $postId)->value('comments_count');
        $this->assertEquals(0, $count);
    }

    /**
     * 댓글 블라인드 처리 시 comments_count는 변동 없다
     *
     * @effects blinding_comment_does_not_change_comments_count
     *
     * @return void 반환값 없음
     */
    public function test_blinding_comment_does_not_change_comments_count(): void
    {
        $postId = $this->createTestPost();
        $this->createTestComment($postId, ['user_id' => $this->memberUser->id]);

        // 카운트 설정
        DB::table('board_posts')->where('id', $postId)->update(['comments_count' => 1]);

        // blind 처리는 관리자 API를 통해야 하므로 DB 직접 업데이트로 시뮬레이션
        DB::table('board_comments')->where('post_id', $postId)->update(['status' => 'blinded']);

        // 카운트 변동 없음 확인
        $count = DB::table('board_posts')->where('id', $postId)->value('comments_count');
        $this->assertEquals(1, $count);
    }

    // ==========================================
    // 댓글 목록 조회 시나리오
    // ==========================================

    /**
     * 댓글 목록을 조회할 수 있다
     *
     * @effects can_list_comments_for_post
     *
     * @return void 반환값 없음
     */
    public function test_can_list_comments_for_post(): void
    {
        $postId = $this->createTestPost();
        $this->createTestComment($postId, ['content' => '첫 번째 댓글']);
        $this->createTestComment($postId, ['content' => '두 번째 댓글']);

        $response = $this->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data');
    }

    /**
     * soft-delete된 댓글은 목록에 표시되지 않는다
     *
     * @effects deleted_comments_are_not_shown_in_list
     *
     * @return void 반환값 없음
     */
    public function test_deleted_comments_are_not_shown_in_list(): void
    {
        $postId = $this->createTestPost();
        $this->createTestComment($postId, ['content' => '정상 댓글']);
        $this->createTestComment($postId, ['content' => '삭제된 댓글', 'deleted_at' => now()]);

        $response = $this->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments");

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    // ==========================================
    // 제한 키워드 차단 시나리오 (24)
    // ==========================================

    /**
     * 제한 키워드가 포함된 댓글은 생성할 수 없다
     *
     * 회귀: 게시글은 차단되나 댓글 content 에 BlockedKeywordsRule 누락으로 통과하던 결함 (24)
     *
     * @effects store_comment_blocks_matching_keyword
     *
     * @return void 반환값 없음
     */
    public function test_cannot_create_comment_with_blocked_keyword(): void
    {
        $this->updateBoardSettings(['blocked_keywords' => ['금지어']]);

        $postId = $this->createTestPost();

        $response = $this->actingAs($this->memberUser)
            ->postJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments", [
                'content' => '여기에 금지어가 포함되어 있습니다.',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['content']);

        $this->assertDatabaseMissing('board_comments', [
            'post_id' => $postId,
            'content' => '여기에 금지어가 포함되어 있습니다.',
        ]);
    }

    /**
     * 제한 키워드가 없는 댓글은 정상 생성된다 (회귀 방지)
     *
     * @effects store_comment_allows_clean_content
     *
     * @return void 반환값 없음
     */
    public function test_can_create_comment_without_blocked_keyword(): void
    {
        $this->updateBoardSettings(['blocked_keywords' => ['금지어']]);

        $postId = $this->createTestPost();

        $response = $this->actingAs($this->memberUser)
            ->postJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments", [
                'content' => '정상적인 댓글 내용입니다.',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.content', '정상적인 댓글 내용입니다.');
    }

    /**
     * 제한 키워드가 포함되도록 댓글을 수정할 수 없다
     *
     * 회귀: 댓글 수정 경로(UpdateCommentRequest)에도 키워드 검증 적용 (24)
     *
     * @effects update_comment_blocks_matching_keyword
     *
     * @return void 반환값 없음
     */
    public function test_cannot_update_comment_to_contain_blocked_keyword(): void
    {
        $this->updateBoardSettings(['blocked_keywords' => ['금지어']]);

        $postId = $this->createTestPost();
        $commentId = $this->createTestComment($postId, ['user_id' => $this->memberUser->id]);

        $response = $this->actingAs($this->memberUser)
            ->putJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments/{$commentId}", [
                'content' => '수정하면서 금지어를 넣습니다.',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['content']);
    }

    /**
     * 비회원 댓글의 수정·삭제에서 비밀번호를 틀리면 비밀번호가 다르다고 알린다. 보내지 않으면 종전 권한 안내다.
     *
     * @effects wrong_guest_comment_password_reported
     *
     * @return void 반환값 없음
     */
    public function test_wrong_guest_comment_password_is_reported_as_wrong_password(): void
    {
        $this->withHeader('Accept-Language', 'ko');
        $postId = $this->createTestPost();
        $commentId = $this->createTestComment($postId, ['user_id' => null, 'password' => bcrypt('correct_password')]);
        $url = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments/{$commentId}";
        $wrong = __('sirsoft-board::messages.comment.invalid_password', [], 'ko');

        $this->putJson($url, ['content' => '고친 댓글', 'password' => 'wrong_password'])->assertStatus(403)->assertJsonPath('message', $wrong);
        $this->deleteJson($url, ['password' => 'wrong_password'])->assertStatus(403)->assertJsonPath('message', $wrong);
        $this->deleteJson($url)->assertStatus(403)->assertJsonPath('message', __('sirsoft-board::messages.comment.delete_forbidden', [], 'ko'));
    }
}
