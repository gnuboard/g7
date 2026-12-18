<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Board;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Listeners\BoardNewSyncListener;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardNew;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 새글 모음 집계 적재 리스너 시험
 *
 * 동기화 지점이 **생성과 게시판 삭제뿐**이라는 것이 이 리스너의 설계다. 상태를 집계 행에 베껴 두면
 * 지점이 블라인드 전환·비밀글 전환·소프트 삭제·복구·이동·일괄 처리로 늘고, 한 곳만 빠지면 지운 글이
 * 목록에 남으면서 예외도 로그도 남지 않는다.
 *
 * 그래서 이 시험은 **구독 목록 자체를 잠근다** — 지점이 늘면 그것이 의도된 변경인지 사람이 다시
 * 보게 한다. 더불어 소프트 삭제가 집계 행을 지우지 **않는다**는 계약도 잰다(복구되면 다시 보여야
 * 하고, 조회가 이미 `deleted_at` 을 본다).
 */
class BoardNewSyncListenerTest extends ModuleTestCase
{
    /**
     * 대상 게시판
     */
    private Board $board;

    /**
     * 적재 리스너
     */
    private BoardNewSyncListener $listener;

    /**
     * 시험 환경 — 게시판 하나와 리스너.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->board = Board::factory()->create([
            'is_active' => true,
            'use_comment' => true,
            'slug' => 'bns-'.uniqid(),
        ]);

        $this->listener = app(BoardNewSyncListener::class);
    }

    /**
     * 글을 만듭니다 (집계 적재는 하지 않는다 — 리스너가 할 일이다).
     *
     * @param  array<string, mixed>  $attributes  추가 속성
     * @return Post 생성된 글
     */
    private function makePost(array $attributes = []): Post
    {
        return Post::create(array_merge([
            'board_id' => $this->board->id,
            'title' => '적재 대상 글',
            'content' => '본문',
            'content_mode' => 'text',
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ], $attributes));
    }

    /**
     * 집계 행 수를 셉니다.
     *
     * @param  string  $type  대상 유형
     * @param  int  $id  대상 ID
     * @return int 행 수
     */
    private function rowCount(string $type, int $id): int
    {
        return BoardNew::query()->where('newable_type', $type)->where('newable_id', $id)->count();
    }

    /**
     * 동기화 지점은 생성 둘·글 이동·게시판 삭제 네 곳뿐이고, 모두 `sync: true` 다.
     *
     * 글 이동은 행이 가리키는 게시판 번호만 따라 옮긴다(상태 복제가 아니다).
     *
     * @scenario event=create, target=post
     *
     * @effects board_new_records_row_on_create
     *
     * @return void 반환값 없음
     */
    public function test_subscribed_hooks_are_locked_to_four_points(): void
    {
        $hooks = BoardNewSyncListener::getSubscribedHooks();

        $this->assertSame([
            'sirsoft-board.post.after_create',
            'sirsoft-board.comment.after_create',
            'sirsoft-board.post.after_move',
            'sirsoft-board.board.after_delete',
        ], array_keys($hooks), '동기화 지점이 늘었다면 상태 복제가 끼어든 것인지 다시 볼 것.');

        foreach ($hooks as $name => $config) {
            $this->assertTrue(($config['sync'] ?? false) === true, "{$name} 은 sync:true 여야 한다 — 큐 워커가 꺼진 환경에서도 즉시 적재되어야 한다.");
        }
    }

    /**
     * 글이 쓰이면 집계 행이 한 줄 생기고, 같은 훅이 두 번 와도 한 줄이다 (멱등).
     *
     * @scenario event=create, target=post
     *
     * @effects board_new_records_row_on_create
     *
     * @return void 반환값 없음
     */
    public function test_creating_a_post_records_one_row_idempotently(): void
    {
        $post = $this->makePost();

        $this->listener->recordPost($post, $this->board->slug);
        $this->listener->recordPost($post, $this->board->slug);

        $this->assertSame(1, $this->rowCount(Post::class, (int) $post->id), '중복 발화로도 행이 늘지 않아야 한다.');
    }

    /**
     * 공개 상태가 아닌 글(블라인드)도 싣는다 — 상태는 조회 시 판정하므로 공개로 바뀌면 적재 없이 보여야 한다.
     *
     * @scenario event=create, target=post
     *
     * @effects board_new_records_row_on_create
     *
     * @return void 반환값 없음
     */
    public function test_unpublished_posts_are_still_recorded(): void
    {
        $post = $this->makePost(['status' => PostStatus::Blinded->value, 'is_blinded' => true]);

        $this->listener->recordPost($post, $this->board->slug);

        $this->assertSame(1, $this->rowCount(Post::class, (int) $post->id));
    }

    /**
     * 댓글이 쓰이면 집계 행이 생기고 작성자 회원 ID 가 함께 실린다.
     *
     * @scenario event=create, target=comment
     *
     * @effects board_new_records_row_on_create
     *
     * @return void 반환값 없음
     */
    public function test_creating_a_comment_records_the_row_with_its_author(): void
    {
        $author = $this->createUser();
        $post = $this->makePost();

        $comment = Comment::create([
            'board_id' => $this->board->id,
            'post_id' => $post->id,
            'content' => '적재 대상 댓글',
            'user_id' => $author->id,
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ]);

        $this->listener->recordComment($comment, $this->board->slug);

        $row = BoardNew::query()
            ->where('newable_type', Comment::class)
            ->where('newable_id', $comment->id)
            ->firstOrFail();

        $this->assertSame((int) $author->id, (int) $row->user_id, '회원 필터가 쓰는 작성자 ID 가 실려야 한다.');
        $this->assertSame((int) $this->board->id, (int) $row->board_id);
    }

    /**
     * 비회원 글은 작성자 ID 를 비운다 (회원 필터 대상이 아니다).
     *
     * @scenario event=create, target=comment
     *
     * @effects board_new_records_row_on_create
     *
     * @return void 반환값 없음
     */
    public function test_guest_authored_rows_keep_a_null_user_id(): void
    {
        $post = $this->makePost(['user_id' => null]);

        $this->listener->recordPost($post, $this->board->slug);

        $row = BoardNew::query()->where('newable_id', $post->id)->firstOrFail();

        $this->assertNull($row->user_id);
    }

    /**
     * 소프트 삭제는 집계 행을 지우지 않는다 — 복구되면 다시 보여야 한다.
     *
     * @scenario event=board_delete, target=post
     *
     * @effects board_new_keeps_row_on_soft_delete
     *
     * @return void 반환값 없음
     */
    public function test_soft_deleting_a_post_keeps_the_aggregate_row(): void
    {
        $post = $this->makePost();
        $this->listener->recordPost($post, $this->board->slug);

        $post->delete();

        $this->assertSame(1, $this->rowCount(Post::class, (int) $post->id), '소프트 삭제에서 행을 지우면 복구된 글이 목록에 돌아오지 못한다.');
    }

    /**
     * 게시판이 지워지면 그 게시판의 집계 행이 전부 지워지고, 다른 게시판 행은 남는다.
     *
     * @scenario event=board_delete, target=comment
     *
     * @effects board_new_removes_rows_when_board_is_deleted
     *
     * @return void 반환값 없음
     */
    public function test_deleting_a_board_removes_only_its_rows(): void
    {
        $post = $this->makePost();
        $this->listener->recordPost($post, $this->board->slug);

        $comment = Comment::create([
            'board_id' => $this->board->id,
            'post_id' => $post->id,
            'content' => '같이 지워질 댓글',
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ]);
        $this->listener->recordComment($comment, $this->board->slug);

        $otherBoard = Board::factory()->create([
            'is_active' => true,
            'slug' => 'bns-other-'.uniqid(),
        ]);
        $otherPost = Post::create([
            'board_id' => $otherBoard->id,
            'title' => '남아야 하는 글',
            'content' => '본문',
            'content_mode' => 'text',
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ]);
        $this->listener->recordPost($otherPost, $otherBoard->slug);

        $this->listener->forgetBoard($this->board);

        $this->assertSame(0, BoardNew::query()->where('board_id', $this->board->id)->count(), '지운 게시판의 행은 남지 않아야 한다 — 외래키가 없으므로 리스너가 지운다.');
        $this->assertSame(1, BoardNew::query()->where('board_id', $otherBoard->id)->count(), '다른 게시판 행은 그대로여야 한다(대조군).');
    }
}
