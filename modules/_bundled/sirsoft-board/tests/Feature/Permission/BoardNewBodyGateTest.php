<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Permission;

require_once __DIR__.'/../../BoardTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardNewRepositoryInterface;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 새글 모음의 본문 미리보기 게이트
 *
 * 새글 모음(`GET /boards/new` → `BoardNewService::list`)의 행은 목록 보기(`posts.list`)로 실리지만,
 * - 글 행의 `content_preview` 는 글 읽기(`posts.read`)가 있어야 채워지고,
 * - 댓글 행의 `content_preview`(댓글 본문)는 글 읽기 **그리고** 댓글 조회(`comments.read`)가 있어야 채워진다.
 * 1.3.3 까지는 댓글 행 본문이 `comments.read` 를 보지 않아 댓글 조회 권한이 없는 사람에게 댓글 본문이 나갔다(결함 ③).
 *
 * 거부만 재면 목록이 통째로 비어도 초록이 되므로, 행 자체가 실리는지(대조군)를 함께 잰다.
 *
 * @scenario board-list-read-split
 */
class BoardNewBodyGateTest extends BoardTestCase
{
    /** 분리 자체를 시험한다 — 도우미가 posts.list 를 덧붙이지 않게 한다 */
    protected static bool $mirrorListWithRead = false;

    /** 글 본문에만 있는 문장 */
    private const POST_BODY = '새글모음글본문문장';

    /** 댓글 본문에만 있는 문장 */
    private const COMMENT_BODY = '새글모음댓글본문문장';

    private User $member;

    private int $postId;

    private int $commentId;

    /**
     * 댓글을 켠 게시판 속성을 반환합니다.
     *
     * @param  string  $slug  게시판 slug
     * @return array<string, mixed> 게시판 속성
     */
    protected function getDefaultBoardAttributes(string $slug): array
    {
        return parent::getDefaultBoardAttributes($slug) + ['use_comment' => true];
    }

    /**
     * 글 하나·댓글 하나를 만들고 새글 모음 집계 행을 넣습니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->updateBoardSettings(['use_comment' => true]);
        $this->member = $this->createUser();
        $author = $this->createUser();

        $this->postId = $this->createTestPost(['title' => '새글 게이트 제목', 'content' => self::POST_BODY, 'user_id' => $author->id, 'author_name' => null]);
        $this->commentId = $this->createTestComment($this->postId, ['content' => self::COMMENT_BODY, 'user_id' => $author->id, 'author_name' => null]);

        $repo = app(BoardNewRepositoryInterface::class);
        $repo->record(Post::class, $this->postId, (int) $this->board->id, (int) $author->id, now());
        $repo->record(Comment::class, $this->commentId, (int) $this->board->id, (int) $author->id, now());
    }

    /**
     * user 역할의 이 게시판 권한을 주어진 키로 바꿉니다.
     *
     * @param  array<int, string>  $keys  권한 키
     * @return void 반환값 없음
     */
    private function setUserPermissions(array $keys): void
    {
        $role = Role::where('identifier', 'user')->first();
        $ids = $role->permissions()->where('identifier', 'like', "sirsoft-board.{$this->board->slug}.%")->pluck('permissions.id');
        $role->permissions()->detach($ids);
        foreach ($keys as $key) {
            $perm = Permission::firstOrCreate(
                ['identifier' => "sirsoft-board.{$this->board->slug}.{$key}"],
                ['name' => ['ko' => $key, 'en' => $key], 'type' => 'user']
            );
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        $this->resetPermissionMiddlewareCache();
    }

    /**
     * 이 게시판으로 거른 새글 모음 행을 유형별로 돌려줍니다.
     *
     * @param  User|null  $viewer  열람자 (null 이면 비회원)
     * @return array{post: array<string, mixed>|null, comment: array<string, mixed>|null} 글 행·댓글 행
     */
    private function rows(?User $viewer): array
    {
        $request = $viewer !== null ? $this->actingAs($viewer, 'sanctum') : $this;
        $response = $request->getJson('/api/modules/sirsoft-board/boards/new?'.http_build_query(['board' => $this->board->slug]));
        $response->assertOk();
        $data = collect($response->json('data.data') ?? []);

        return [
            'post' => $data->first(fn ($row) => $row['type'] === 'post' && (int) $row['target_id'] === $this->postId),
            'comment' => $data->first(fn ($row) => $row['type'] === 'comment' && (int) $row['target_id'] === $this->commentId),
        ];
    }

    /**
     * 목록+읽기+댓글 조회: 글 행과 댓글 행 모두 본문 미리보기가 실린다(대조군).
     *
     * @scenario actor=member, list=granted, read=granted, access=allowed
     *
     * @effects board_new_comment_body_needs_comments_read
     *
     * @return void 반환값 없음
     */
    public function test_member_with_read_and_comments_read_sees_both_previews(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'comments.read']);

        $rows = $this->rows($this->member);

        $this->assertNotNull($rows['post'], '글 행이 실려야 한다');
        $this->assertNotNull($rows['comment'], '댓글 행이 실려야 한다');
        $this->assertStringContainsString(self::POST_BODY, (string) $rows['post']['content_preview']);
        $this->assertStringContainsString(self::COMMENT_BODY, (string) $rows['comment']['content_preview']);
    }

    /**
     * 목록+읽기, 댓글 조회 없음(비회원·회원): 댓글 행은 실리되 본문이 빈 값이고, 글 미리보기는 그대로다(결함 ③).
     *
     * @scenario actor=member, list=granted, read=granted, access=denied
     *
     * @effects board_new_comment_body_needs_comments_read
     *
     * @return void 반환값 없음
     */
    public function test_comment_row_body_is_empty_without_comments_read(): void
    {
        $this->setGuestPermissions(['posts.list', 'posts.read']);
        $this->setUserPermissions(['posts.list', 'posts.read']);

        foreach (['guest' => null, 'member' => $this->member] as $label => $viewer) {
            $rows = $this->rows($viewer);

            $this->assertNotNull($rows['comment'], "{$label}: 댓글 행은 목록 보기로 실린다");
            $this->assertSame('', $rows['comment']['content_preview'], "{$label}: 댓글 조회가 없으면 댓글 본문은 빈 값이다");
            $this->assertSame('새글 게이트 제목', $rows['comment']['title'], "{$label}: 댓글 행 제목(부모 글 제목)은 그대로다");
            $this->assertStringContainsString(self::POST_BODY, (string) $rows['post']['content_preview'], "{$label}: 글 미리보기는 글 읽기로 실린다");
        }
    }

    /**
     * 목록+댓글 조회, 글 읽기 없음: 두 행 모두 실리되 글 미리보기·댓글 본문이 모두 빈 값이다(글 미리보기는 글 읽기).
     *
     * @scenario actor=member, list=granted, read=denied, access=denied
     *
     * @effects board_new_comment_body_needs_comments_read
     *
     * @return void 반환값 없음
     */
    public function test_without_read_both_previews_are_empty(): void
    {
        $this->setGuestPermissions(['posts.list', 'comments.read']);
        $this->setUserPermissions(['posts.list', 'comments.read']);

        foreach (['guest' => null, 'member' => $this->member] as $label => $viewer) {
            $rows = $this->rows($viewer);

            $this->assertNotNull($rows['post'], "{$label}: 글 행은 목록 보기로 실린다");
            $this->assertNotNull($rows['comment'], "{$label}: 댓글 행은 목록 보기로 실린다");
            $this->assertSame('', $rows['post']['content_preview'], "{$label}: 글 읽기가 없으면 글 미리보기는 빈 값이다");
            $this->assertSame('', $rows['comment']['content_preview'], "{$label}: 글 읽기가 없으면 댓글 본문도 빈 값이다");
        }
    }
}
