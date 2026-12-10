<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Board;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Attachment;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardNewRepositoryInterface;
use Modules\Sirsoft\Board\Services\BoardNewService;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 새글 모음 「골라 지우기」(사용자 화면) 검증
 *
 * 이 경로는 **기존 삭제 경로를 재사용한다** — 글 삭제는 댓글·첨부·자손 답글까지 한 트랜잭션으로
 * 연쇄 소프트 삭제한다. 새 경로가 그것을 다시 쓰지 않으면 연쇄 정리가 빠지므로, 연쇄가 실제로
 * 도는지를 자손 행의 `deleted_at` 으로 잰다(「지워졌다」는 응답만 보면 빠진 것을 못 본다).
 *
 * 권한은 게시판별이 아니라 모듈 권한(`sirsoft-board.new.manage`)이다. 교차 게시판 자원이라
 * 게시판별 권한으로는 「어느 게시판의 권한으로 지우는가」가 정해지지 않는다.
 */
class BoardNewDeleteTest extends ModuleTestCase
{
    /**
     * 삭제 주소
     */
    private const ENDPOINT = '/api/modules/sirsoft-board/boards/new';

    /**
     * 목록 주소 (지운 뒤 목록에서 빠지는지 확인용)
     */
    private const LIST_ENDPOINT = '/api/modules/sirsoft-board/boards/new';

    /**
     * 대상 게시판
     */
    private Board $board;

    /**
     * 글·댓글 작성자
     */
    private User $author;

    /**
     * `sirsoft-board.new.manage` 를 가진 사용자
     */
    private User $manager;

    /**
     * 권한이 없는 일반 회원 (대조군)
     */
    private User $member;

    /**
     * 시험 환경 — 게시판 하나, 권한자/비권한자, 작성자.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->board = Board::factory()->create([
            'is_active' => true,
            'use_comment' => true,
            'slug' => 'bnd-'.uniqid(),
        ]);

        $this->grantUserRoleBoardPermissions($this->board, ['posts.read', 'comments.read']);
        $this->grantGuestRoleBoardPermissions($this->board);

        $this->author = $this->createUser();
        $this->member = $this->createUser();
        $this->manager = $this->createUserWithManagePermission();

        PermissionMiddleware::clearGuestRoleCache();
    }

    /**
     * `guest` 역할에 글·댓글 읽기 권한을 줍니다.
     *
     * @param  Board  $board  대상 게시판
     * @return void 반환값 없음
     */
    private function grantGuestRoleBoardPermissions(Board $board): void
    {
        $guestRole = Role::where('identifier', 'guest')->firstOrFail();

        foreach (['posts.read', 'comments.read'] as $key) {
            $permission = Permission::firstOrCreate(
                ['identifier' => "sirsoft-board.{$board->slug}.{$key}"],
                ['name' => ['ko' => $key, 'en' => $key], 'type' => 'user']
            );
            $guestRole->permissions()->syncWithoutDetaching([$permission->id]);
        }
    }

    /**
     * `sirsoft-board.new.manage` 만 가진 사용자를 만듭니다.
     *
     * 관리자 역할을 주지 않는다 — 이 경로는 사용자 화면에서 나가므로 관리자 영역 진입 게이트를
     * 걸지 않는다는 설계를 그대로 재는 것이 목적이다.
     *
     * @return User 권한자
     */
    private function createUserWithManagePermission(): User
    {
        $user = $this->createUser();

        $role = Role::firstOrCreate(
            ['identifier' => 'bn-manage-'.uniqid()],
            ['name' => ['ko' => '새글 모음 삭제', 'en' => 'New manage']]
        );

        $permission = Permission::firstOrCreate(
            ['identifier' => 'sirsoft-board.new.manage'],
            ['name' => ['ko' => '새글 모음 삭제', 'en' => 'New manage'], 'type' => 'admin']
        );

        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user->fresh();
    }

    /**
     * 글을 만들고 집계 행까지 넣습니다.
     *
     * @param  string  $title  제목
     * @param  array<string, mixed>  $attributes  추가 속성
     * @return Post 생성된 글
     */
    private function makePost(string $title, array $attributes = []): Post
    {
        $post = Post::create(array_merge([
            'board_id' => $this->board->id,
            'title' => $title,
            'content' => '본문 '.$title,
            'content_mode' => 'text',
            'user_id' => $this->author->id,
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ], $attributes));

        app(BoardNewRepositoryInterface::class)
            ->record(Post::class, $post->id, $this->board->id, $post->user_id, $post->created_at);

        return $post;
    }

    /**
     * 댓글을 만들고 집계 행까지 넣습니다.
     *
     * @param  Post  $post  부모 글
     * @param  string  $content  본문
     * @param  array<string, mixed>  $attributes  추가 속성
     * @return Comment 생성된 댓글
     */
    private function makeComment(Post $post, string $content, array $attributes = []): Comment
    {
        $comment = Comment::create(array_merge([
            'board_id' => $this->board->id,
            'post_id' => $post->id,
            'content' => $content,
            'user_id' => $this->author->id,
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ], $attributes));

        app(BoardNewRepositoryInterface::class)
            ->record(Comment::class, $comment->id, $this->board->id, $comment->user_id, $comment->created_at);

        return $comment;
    }

    /**
     * 삭제를 요청합니다.
     *
     * @param  User  $actor  실행자
     * @param  array<int, array<string, mixed>>  $items  대상 목록
     * @return \Illuminate\Testing\TestResponse 응답
     */
    private function destroy(User $actor, array $items)
    {
        return $this->actingAs($actor)->deleteJson(self::ENDPOINT, ['items' => $items]);
    }

    /**
     * 권한이 없으면 403 이고, 있으면 지워진다 (거부와 대조군을 같은 시험에서 잰다).
     *
     * @scenario surface=user, actor=without_manage
     *
     * @effects board_new_delete_requires_manage_permission
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function delete_requires_the_new_manage_permission(): void
    {
        $post = $this->makePost('[권한] 글');

        $denied = $this->destroy($this->member, [
            ['type' => 'post', 'board' => $this->board->slug, 'id' => $post->id],
        ]);

        $denied->assertStatus(403);
        $this->assertNull($post->fresh()->deleted_at, '권한 없는 회원의 요청으로는 글이 지워지지 않아야 한다.');

        $allowed = $this->destroy($this->manager, [
            ['type' => 'post', 'board' => $this->board->slug, 'id' => $post->id],
        ]);

        $allowed->assertStatus(200);
        $this->assertNotNull($post->fresh()->deleted_at, '권한자의 요청으로는 지워져야 한다(대조군).');
    }

    /**
     * 글을 지우면 그 글의 댓글·첨부·답글까지 함께 지워진다 (기존 삭제 경로 재사용의 증거).
     *
     * @scenario surface=user, actor=with_manage
     *
     * @effects board_new_delete_post_cascades_children
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function deleting_a_post_cascades_to_its_children(): void
    {
        $post = $this->makePost('[연쇄] 원글');
        $comment = $this->makeComment($post, '[연쇄] 댓글');
        $reply = $this->makePost('[연쇄] 답글', ['parent_id' => $post->id, 'depth' => 1]);

        $attachment = Attachment::create([
            'board_id' => $this->board->id,
            'post_id' => $post->id,
            'original_filename' => 'cascade.txt',
            'stored_filename' => 'cascade.txt',
            'disk' => 'local',
            'path' => $this->board->slug.'/cascade.txt',
            'mime_type' => 'text/plain',
            'size' => 10,
            'collection' => 'attachments',
            'order' => 1,
        ]);

        $this->destroy($this->manager, [
            ['type' => 'post', 'board' => $this->board->slug, 'id' => $post->id],
        ])->assertStatus(200);

        $this->assertNotNull($post->fresh()->deleted_at, '원글이 지워져야 한다.');
        $this->assertNotNull($comment->fresh()->deleted_at, '그 글의 댓글도 함께 지워져야 한다.');
        $this->assertNotNull($reply->fresh()->deleted_at, '자손 답글도 함께 지워져야 한다.');
        $this->assertNotNull($attachment->fresh()->deleted_at, '첨부도 함께 지워져야 한다.');
    }

    /**
     * 댓글만 골라 지우면 그 댓글만 소프트 삭제되고 부모 글은 남는다.
     *
     * @scenario surface=user, actor=with_manage
     *
     * @effects board_new_delete_comment_is_soft_deleted
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function deleting_a_comment_leaves_the_parent_post(): void
    {
        $post = $this->makePost('[댓글] 원글');
        $comment = $this->makeComment($post, '[댓글] 지울 댓글');

        $response = $this->destroy($this->manager, [
            ['type' => 'comment', 'board' => $this->board->slug, 'id' => $comment->id],
        ]);

        $response->assertStatus(200);
        $this->assertSame(1, $response->json('data.affected_count'));
        $this->assertNotNull($comment->fresh()->deleted_at, '고른 댓글은 지워져야 한다.');
        $this->assertNull($post->fresh()->deleted_at, '부모 글은 남아야 한다.');
    }

    /**
     * 댓글 삭제도 글과 **같은 게시판 단위 스코프 검사**를 받는다.
     *
     * 글은 `PostService::bulkAction()` 안에서 스코프 검사가 돌지만 댓글 삭제 경로에는 그 가드가
     * 없었다 — 「본인이 만든 게시판만」으로 위임받은 관리자가 남의 게시판 댓글을 지울 수 있고,
     * 같은 요청의 글은 막히는데 댓글만 통과하는 비대칭이 생긴다.
     *
     * @scenario surface=user, actor=with_manage
     *
     * @effects board_new_delete_comment_requires_board_scope
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function deleting_a_comment_is_rejected_outside_the_board_scope(): void
    {
        $post = $this->makePost('[스코프] 원글');
        $comment = $this->makeComment($post, '[스코프] 댓글');

        // 이 게시판의 관리 권한을 「본인이 만든 게시판만」 스코프로 준다 — 게시판 생성자가 아닌
        // 권한자는 스코프 밖이 된다.
        $permission = Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$this->board->slug}.admin.manage"],
            ['name' => ['ko' => '게시판 관리', 'en' => 'Manage board'], 'type' => 'admin']
        );
        $permission->forceFill(['resource_route_key' => 'board', 'owner_key' => 'created_by'])->save();

        $role = Role::firstOrCreate(
            ['identifier' => 'bn-scope-'.uniqid()],
            ['name' => ['ko' => '위임 관리자', 'en' => 'Delegated']]
        );
        $role->permissions()->syncWithoutDetaching([
            $permission->id => ['scope_type' => 'self', 'granted_at' => now()],
        ]);
        $this->manager->roles()->syncWithoutDetaching([$role->id]);

        $response = $this->destroy($this->manager->fresh(), [
            ['type' => 'comment', 'board' => $this->board->slug, 'id' => $comment->id],
        ]);

        $response->assertStatus(403);
        $this->assertNull($comment->fresh()->deleted_at, '스코프 밖이면 아무것도 지워지지 않아야 한다.');
    }

    /**
     * 없는 ID·이미 지운 항목은 422 가 아니라 건너뜀 사유로 돌아오고, 정상 항목은 지워진다.
     *
     * @scenario surface=user, actor=with_manage
     *
     * @effects board_new_delete_skips_missing_items_instead_of_422
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function missing_items_are_skipped_instead_of_failing_validation(): void
    {
        $alive = $this->makePost('[건너뜀] 살아 있는 글');

        $response = $this->destroy($this->manager, [
            ['type' => 'post', 'board' => $this->board->slug, 'id' => $alive->id],
            ['type' => 'post', 'board' => $this->board->slug, 'id' => 99999999],
        ]);

        $response->assertStatus(200);
        $this->assertSame(1, $response->json('data.affected_count'), '정상 항목은 지워져야 한다.');
        $this->assertSame(
            ['not_found'],
            array_column($response->json('data.skipped'), 'reason'),
            '없는 번호는 건너뜀 사유로 돌아와야 한다.'
        );
        $this->assertNotNull($alive->fresh()->deleted_at);
    }

    /**
     * 한 번에 지울 수 있는 상한(100건)을 넘으면 422 다.
     *
     * @scenario surface=user, actor=with_manage
     *
     * @effects board_new_delete_rejects_over_limit_request
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function requests_over_the_item_limit_are_rejected(): void
    {
        $items = [];

        for ($i = 1; $i <= BoardNewService::DELETE_MAX + 1; $i++) {
            $items[] = ['type' => 'post', 'board' => $this->board->slug, 'id' => $i];
        }

        $this->destroy($this->manager, $items)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items']);
    }

    /**
     * 지운 항목은 그 뒤 목록에서 빠진다 (집계 행이 남아도 EXISTS 판정이 걸러낸다).
     *
     * @scenario surface=user, actor=with_manage
     *
     * @effects board_new_delete_removes_row_from_list
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function deleted_items_disappear_from_the_list(): void
    {
        $post = $this->makePost('[목록] 지울 글');

        $before = $this->getJson(self::LIST_ENDPOINT)->json('data');
        $this->assertContains('[목록] 지울 글', array_column($before['data'], 'title'));

        $this->destroy($this->manager, [
            ['type' => 'post', 'board' => $this->board->slug, 'id' => $post->id],
        ])->assertStatus(200);

        $after = $this->getJson(self::LIST_ENDPOINT)->json('data');

        $this->assertNotContains('[목록] 지울 글', array_column($after['data'], 'title'), '지운 글은 목록에서 빠져야 한다.');
        $this->assertSame(
            $before['pagination']['total'] - 1,
            $after['pagination']['total'],
            '총 건수도 함께 줄어야 한다 — 목록과 건수가 같은 조건을 쓴다.'
        );
    }
}
