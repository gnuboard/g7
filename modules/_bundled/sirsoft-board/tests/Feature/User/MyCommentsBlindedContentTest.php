<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\CommentRepositoryInterface;
use Modules\Sirsoft\Board\Support\PostContentGate;
use PHPUnit\Framework\Attributes\Test;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 「내가 쓴 댓글」 목록이 블라인드 상태를 보는지 검증합니다 (전수조사 ③).
 *
 * 수정 전 결함: `CommentRepository::getUserComments()` 가 `board_comments.status` 를 **읽지도 않고**
 * 응답에 싣지도 않아, 블라인드 댓글이 일반 댓글과 구별되지 않은 채 원문째 목록에 나갔다 — 열람
 * 판정(`Support\PostContentGate`)을 아예 거치지 않는 경로였다.
 *
 * 수정 후 계약 (상세 화면과 **같은 규칙** — 게이트의 판정 규칙 자체는 바꾸지 않는다)
 * - 행에 `status`·`is_blinded` 가 실려 화면이 블라인드 댓글을 표시할 수 있다.
 * - 원문은 게이트가 허용할 때만 실린다. 작성자 본인은 허용되므로(상세 화면과 같다) 원문이 남고,
 *   허용되지 않는 열람자에게는 빈 문자열이다 — 이 축이 **대조군**이다.
 */
class MyCommentsBlindedContentTest extends ModuleTestCase
{
    /**
     * 대상 게시판
     */
    private Board $board;

    /**
     * 댓글 작성자
     */
    private User $author;

    /**
     * 블라인드 처리된 댓글
     */
    private Comment $blindedComment;

    /**
     * 일반 댓글
     */
    private Comment $normalComment;

    /**
     * 시험 환경 — 게시판 1개, 글 1건, 작성자의 일반 댓글과 블라인드 댓글.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->board = Board::factory()->create(['is_active' => true, 'use_comment' => true, 'slug' => 'mycmt-'.uniqid()]);

        Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$this->board->slug}.manager"],
            ['name' => ['ko' => '게시판 관리', 'en' => 'Manage board'], 'type' => 'user']
        );

        $this->author = $this->createUser();

        $post = Post::create([
            'board_id' => $this->board->id,
            'title' => '원글',
            'content' => '본문',
            'content_mode' => 'text',
            'user_id' => $this->createUser()->id,
            'author_name' => '다른 회원',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ]);

        $this->normalComment = Comment::create([
            'board_id' => $this->board->id,
            'post_id' => $post->id,
            'user_id' => $this->author->id,
            'author_name' => '작성자',
            'content' => '[보통] 일반 댓글 원문',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ]);

        $this->blindedComment = Comment::create([
            'board_id' => $this->board->id,
            'post_id' => $post->id,
            'user_id' => $this->author->id,
            'author_name' => '작성자',
            'content' => '[블라인드] 숨겨야 하는 원문',
            'status' => PostStatus::Blinded->value,
            'depth' => 0,
        ]);
    }

    /**
     * 저장소를 특정 열람자 시점으로 불러 행 배열을 돌려줍니다.
     *
     * @param  User|null  $viewer  열람자 (null 이면 비로그인)
     * @return array<int, array<string, mixed>> 「내가 쓴 댓글」 행
     */
    private function rowsAs(?User $viewer): array
    {
        if ($viewer !== null) {
            $this->actingAs($viewer);
        }

        request()->setUserResolver(fn () => $viewer);
        \App\Http\Middleware\PermissionMiddleware::clearGuestRoleCache();
        PostContentGate::clearPermissionCache();

        return app(CommentRepositoryInterface::class)
            ->getUserComments($this->author->id, [], 20)
            ->items();
    }

    /**
     * 한 댓글의 행을 찾습니다.
     *
     * @param  array<int, array<string, mixed>>  $rows  행 배열
     * @param  int  $commentId  댓글 ID
     * @return array<string, mixed> 그 댓글의 행
     */
    private function rowOf(array $rows, int $commentId): array
    {
        foreach ($rows as $row) {
            if ((int) $row['id'] === $commentId) {
                return $row;
            }
        }

        $this->fail("댓글 {$commentId} 의 행이 목록에 없습니다.");
    }

    /**
     * 목록 행이 블라인드 상태를 싣는다 — 화면이 일반 댓글과 구별할 수 있다.
     *
     * @scenario surface=my_comments, access=allowed
     *
     * @effects my_comments_marks_blinded_rows
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function my_comments_row_carries_blinded_status(): void
    {
        $rows = $this->rowsAs($this->author);

        $blinded = $this->rowOf($rows, $this->blindedComment->id);
        $normal = $this->rowOf($rows, $this->normalComment->id);

        $this->assertArrayHasKey('status', $blinded, '행에 댓글 상태가 실려야 한다.');
        $this->assertSame(PostStatus::Blinded->value, $blinded['status'], '블라인드 댓글의 상태는 blinded 여야 한다.');
        $this->assertTrue($blinded['is_blinded'], '블라인드 댓글은 is_blinded 가 참이어야 한다.');
        $this->assertFalse($normal['is_blinded'], '일반 댓글은 is_blinded 가 거짓이어야 한다(대조군).');
    }

    /**
     * 원문은 게이트가 허용할 때만 실린다 — 작성자 본인은 상세 화면과 같이 원문을 본다.
     *
     * @scenario surface=my_comments, access=allowed
     *
     * @effects my_comments_content_follows_blinded_gate
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function my_comments_keeps_content_for_the_author(): void
    {
        $rows = $this->rowsAs($this->author);

        $this->assertSame(
            '[블라인드] 숨겨야 하는 원문',
            $this->rowOf($rows, $this->blindedComment->id)['content'],
            '작성자 본인은 블라인드 댓글 원문을 본다 — 상세 화면(CommentResource)과 같은 판정이다.',
        );
    }

    /**
     * 게이트가 허용하지 않는 열람자에게는 블라인드 댓글 원문이 빈 문자열이다 (대조군).
     *
     * 이 목록은 평소 본인 것만 열리지만, 저장소 계약이 열람자와 무관하게 원문을 실어 버리면
     * 같은 메서드를 재사용하는 다음 경로(관리 화면·확장 훅)에서 그대로 새어나간다.
     *
     * @scenario surface=my_comments, access=denied
     *
     * @effects my_comments_content_follows_blinded_gate
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function my_comments_masks_content_for_a_viewer_without_permission(): void
    {
        $rows = $this->rowsAs($this->createUser());

        $this->assertSame(
            '',
            $this->rowOf($rows, $this->blindedComment->id)['content'],
            '열람 권한이 없는 사람에게는 블라인드 댓글 원문이 실리지 않아야 한다.',
        );
        $this->assertSame(
            '[보통] 일반 댓글 원문',
            $this->rowOf($rows, $this->normalComment->id)['content'],
            '일반 댓글 원문은 그대로여야 한다(대조군).',
        );
    }

    /**
     * 게시판 관리자는 블라인드 댓글 원문을 본다 (게이트 경유 증거).
     *
     * @scenario surface=my_comments, access=allowed
     *
     * @effects my_comments_content_follows_blinded_gate
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function my_comments_keeps_content_for_a_board_manager(): void
    {
        $permission = Permission::where('identifier', "sirsoft-board.{$this->board->slug}.manager")->firstOrFail();
        $permission->forceFill(['resource_route_key' => 'board', 'owner_key' => 'created_by'])->save();

        $role = Role::create([
            'identifier' => 'mycmt-mgr-'.uniqid(),
            'name' => ['ko' => '게시판 관리', 'en' => 'Board manager'],
        ]);
        $role->permissions()->attach($permission->id, ['scope_type' => null, 'granted_at' => now()]);

        $manager = User::factory()->create();
        $manager->roles()->attach($role->id);

        $rows = $this->rowsAs($manager);

        $this->assertSame(
            '[블라인드] 숨겨야 하는 원문',
            $this->rowOf($rows, $this->blindedComment->id)['content'],
            '게시판 관리자는 블라인드 댓글 원문을 본다.',
        );
    }

    /**
     * 블라인드 처리된 **원글의 제목**도 게이트를 거친다 — 남의 블라인드 글 제목이 내 댓글 목록으로
     * 새지 않는다.
     *
     * 2026-12-01 라이브 실측으로 발견: 댓글 본문은 게이트를 거치는데 `post_title` 은 원문을 그대로
     * 실어, 제3자가 쓴 블라인드 글의 제목이 그 글에 댓글을 단 사람 모두에게 보였다(관리자 대시보드
     * 최신글의 결함과 **같은 종류**다 — 한 경로만 막으면 형제 경로로 샌다).
     *
     * @scenario surface=my_comments, access=denied
     *
     * @effects my_comments_parent_title_follows_blinded_gate
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function blinded_parent_post_title_is_masked_for_other_viewers(): void
    {
        $blindedPost = Post::create([
            'board_id' => $this->board->id,
            'title' => '[블라인드 원글] 숨겨야 하는 제목',
            'content' => '본문',
            'content_mode' => 'text',
            'user_id' => $this->createUser()->id,
            'author_name' => '다른 회원',
            'status' => PostStatus::Blinded->value,
            'is_blinded' => true,
            'depth' => 0,
        ]);

        $comment = Comment::create([
            'board_id' => $this->board->id,
            'post_id' => $blindedPost->id,
            'user_id' => $this->author->id,
            'author_name' => '작성자',
            'content' => '[보통] 블라인드 글에 단 댓글',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ]);

        // 댓글 작성자는 그 글의 작성자가 아니다 — 블라인드 글의 제목을 받을 자격이 없다
        $row = $this->rowOf($this->rowsAs($this->author), (int) $comment->id);

        $this->assertSame('', $row['post_title'], '남의 블라인드 글 제목은 비어야 한다.');
        $this->assertSame('[보통] 블라인드 글에 단 댓글', $row['content'], '내 댓글 본문은 그대로여야 한다(대조군).');

        // 대조군 — 게시판 관리자에게는 보인다(게이트의 규칙 그대로)
        $manager = $this->createUser();
        $managerRole = Role::firstOrCreate(
            ['identifier' => 'mycmt-mgr-'.uniqid()],
            ['name' => ['ko' => '게시판 관리자', 'en' => 'Board manager']]
        );
        $managerRole->permissions()->syncWithoutDetaching([
            Permission::where('identifier', "sirsoft-board.{$this->board->slug}.manager")->firstOrFail()->id,
        ]);
        $manager->roles()->syncWithoutDetaching([$managerRole->id]);

        $managerRow = $this->rowOf($this->rowsAs($manager->fresh()), (int) $comment->id);

        $this->assertSame(
            '[블라인드 원글] 숨겨야 하는 제목',
            $managerRow['post_title'],
            '게시판 관리자에게는 제목이 보여야 한다 — 게이트 규칙을 좁히지 않는다.'
        );
    }
}
