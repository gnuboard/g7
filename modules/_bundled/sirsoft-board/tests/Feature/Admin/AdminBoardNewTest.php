<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Admin;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardNewRepositoryInterface;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 관리자 새글 모음 검증
 *
 * 관리자 화면은 사용자 화면과 **같은 서비스**를 쓴다 — 목록 모양과 삭제 동작이 갈리면 같은
 * 권한자가 화면에 따라 다른 결과를 본다. 그래서 이 시험의 중심은 **두 표면의 응답이 같은가**와
 * **권한 키 두 개가 각자의 일을 하는가**다(`new.view` 는 조회, `new.manage` 는 삭제).
 */
class AdminBoardNewTest extends ModuleTestCase
{
    /**
     * 관리자 목록 주소
     */
    private const INDEX = '/api/modules/sirsoft-board/admin/new';

    /**
     * 관리자 일괄 삭제 주소
     */
    private const BULK = '/api/modules/sirsoft-board/admin/new/bulk';

    /**
     * 사용자 화면 목록 주소 (표면 대조용)
     */
    private const USER_INDEX = '/api/modules/sirsoft-board/boards/new';

    /**
     * 대상 게시판
     */
    private Board $board;

    /**
     * 글·댓글 작성자
     */
    private User $author;

    /**
     * 조회·삭제 권한을 모두 가진 관리자
     */
    private User $adminWithManage;

    /**
     * 조회 권한만 가진 관리자 (삭제 거부 대조군)
     */
    private User $adminViewOnly;

    /**
     * 권한이 없는 관리자 (조회 거부 대조군)
     */
    private User $adminWithoutPermission;

    /**
     * 시험 환경 — 게시판 하나와 권한 조합 셋.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->board = Board::factory()->create([
            'is_active' => true,
            'use_comment' => true,
            'slug' => 'abn-'.uniqid(),
        ]);

        $this->grantUserRoleBoardPermissions($this->board, ['posts.read', 'comments.read']);
        $this->grantGuestRoleBoardPermissions($this->board);
        $this->grantAdminRoleBoardScopePermissions($this->board, ['posts.read', 'admin.posts.read']);

        $this->author = $this->createUser();

        $this->adminWithoutPermission = $this->createAdminUser();
        $this->adminViewOnly = $this->createAdminWith(['sirsoft-board.new.view']);
        $this->adminWithManage = $this->createAdminWith(['sirsoft-board.new.view', 'sirsoft-board.new.manage']);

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
     * 관리자 역할 사용자를 만들고, 전용 역할로 **그 사용자만** 가지는 권한을 붙입니다.
     *
     * `createAdminUser()` 는 권한을 공용 `admin` 역할에 붙이므로, 그것만 쓰면 같은 시험 안의
     * 다른 관리자도 그 권한을 함께 얻어 「없는 사람」 대조군이 성립하지 않는다.
     *
     * @param  array<int, string>  $identifiers  권한 식별자
     * @return User 관리자
     */
    private function createAdminWith(array $identifiers): User
    {
        $user = $this->createAdminUser();

        $role = Role::firstOrCreate(
            ['identifier' => 'abn-role-'.uniqid()],
            ['name' => ['ko' => '새글 모음 역할', 'en' => 'Board new role']]
        );

        foreach ($identifiers as $identifier) {
            $permission = Permission::firstOrCreate(
                ['identifier' => $identifier],
                ['name' => ['ko' => $identifier, 'en' => $identifier], 'type' => 'admin']
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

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
     * @return Comment 생성된 댓글
     */
    private function makeComment(Post $post, string $content): Comment
    {
        $comment = Comment::create([
            'board_id' => $this->board->id,
            'post_id' => $post->id,
            'content' => $content,
            'user_id' => $this->author->id,
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ]);

        app(BoardNewRepositoryInterface::class)
            ->record(Comment::class, $comment->id, $this->board->id, $comment->user_id, $comment->created_at);

        return $comment;
    }

    /**
     * 조회 권한이 없으면 403 이고, 있으면 목록이 돌아온다.
     *
     * @scenario surface=admin, actor=without_manage
     *
     * @effects board_new_admin_index_requires_view_permission
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function admin_index_requires_the_view_permission(): void
    {
        $this->makePost('[관리자] 글');

        $this->actingAs($this->adminWithoutPermission)
            ->getJson(self::INDEX)
            ->assertStatus(403);

        $allowed = $this->actingAs($this->adminViewOnly)->getJson(self::INDEX);

        $allowed->assertStatus(200);
        $this->assertContains('[관리자] 글', array_column($allowed->json('data.data'), 'title'), '조회 권한자에게는 목록이 보여야 한다(대조군).');
    }

    /**
     * 관리자 목록의 행 모양이 사용자 화면과 같다 (같은 서비스를 쓴다는 증거).
     *
     * @scenario surface=admin, actor=with_manage
     *
     * @effects board_new_admin_index_matches_user_surface
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function admin_index_rows_match_the_user_surface(): void
    {
        $post = $this->makePost('[표면] 글');
        $this->makeComment($post, '[표면] 댓글');

        $adminRows = $this->actingAs($this->adminWithManage)->getJson(self::INDEX)->json('data.data');
        $userRows = $this->getJson(self::USER_INDEX)->json('data.data');

        $this->assertSame(
            array_keys($userRows[0]),
            array_keys($adminRows[0]),
            '두 표면의 행 필드 집합이 같아야 한다 — 다르면 같은 권한자가 화면에 따라 다른 것을 본다.'
        );

        $pick = fn (array $rows) => array_map(
            fn (array $row) => $row['type'].':'.$row['target_id'],
            $rows
        );

        $this->assertSame($pick($userRows), $pick($adminRows), '같은 대상이 같은 순서로 나와야 한다.');
    }

    /**
     * 조회 권한만으로는 일괄 삭제가 막히고, 삭제 권한이 있으면 지워진다.
     *
     * @scenario surface=admin, actor=with_manage
     *
     * @effects board_new_delete_requires_manage_permission
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function admin_bulk_delete_requires_the_manage_permission(): void
    {
        $post = $this->makePost('[일괄] 글');
        $items = [['type' => 'post', 'board' => $this->board->slug, 'id' => $post->id]];

        $this->actingAs($this->adminViewOnly)
            ->deleteJson(self::BULK, ['items' => $items])
            ->assertStatus(403);

        $this->assertNull($post->fresh()->deleted_at, '조회 권한만으로는 지워지지 않아야 한다.');

        $this->actingAs($this->adminWithManage)
            ->deleteJson(self::BULK, ['items' => $items])
            ->assertStatus(200);

        $this->assertNotNull($post->fresh()->deleted_at, '삭제 권한자의 요청으로는 지워져야 한다(대조군).');
    }

    /**
     * 글과 댓글을 한 요청으로 섞어 지우고, 건너뜀 사유가 함께 돌아온다.
     *
     * @scenario surface=admin, actor=with_manage
     *
     * @effects board_new_delete_skips_missing_items_instead_of_422
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function admin_bulk_delete_mixes_posts_and_comments_and_reports_skips(): void
    {
        $post = $this->makePost('[혼합] 글');
        $other = $this->makePost('[혼합] 댓글의 부모');
        $comment = $this->makeComment($other, '[혼합] 댓글');

        $response = $this->actingAs($this->adminWithManage)->deleteJson(self::BULK, [
            'items' => [
                ['type' => 'post', 'board' => $this->board->slug, 'id' => $post->id],
                ['type' => 'comment', 'board' => $this->board->slug, 'id' => $comment->id],
                ['type' => 'comment', 'board' => $this->board->slug, 'id' => 99999999],
            ],
        ]);

        $response->assertStatus(200);
        $this->assertSame(2, $response->json('data.affected_count'), '글 1건 + 댓글 1건이 지워져야 한다.');
        $this->assertSame(['not_found'], array_column($response->json('data.skipped'), 'reason'));
        $this->assertNotNull($post->fresh()->deleted_at);
        $this->assertNotNull($comment->fresh()->deleted_at);
    }

    /**
     * 비로그인 요청은 인증 단계에서 끝난다 (권한 판정으로 넘어가지 않는다).
     *
     * @scenario surface=admin, actor=without_manage
     *
     * @effects board_new_admin_index_requires_view_permission
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function admin_endpoints_reject_guests(): void
    {
        $this->getJson(self::INDEX)->assertStatus(401);
        $this->deleteJson(self::BULK, ['items' => [
            ['type' => 'post', 'board' => $this->board->slug, 'id' => 1],
        ]])->assertStatus(401);
    }
}
