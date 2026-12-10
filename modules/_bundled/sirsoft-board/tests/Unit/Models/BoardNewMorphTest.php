<?php

namespace Modules\Sirsoft\Board\Tests\Unit\Models;

use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardNew;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardNewRepositoryInterface;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 집계 행의 다형성 관계 시험
 *
 * 집계 행 하나는 「글 또는 댓글 하나」를 가리킨다 — 라라벨 다형성(`morphTo`)의 교과서적 용례다.
 * 유형 문자열이 어긋나면 `newable` 이 null 이 되고, 그러면 목록 조립이 그 행을 조용히 버린다
 * (예외도 로그도 없다). 그래서 **두 유형 모두** 실제로 해석되는지 잰다 — 한쪽만 재면 다른 쪽의
 * 유형 문자열이 틀려도 초록이 된다.
 *
 * 집계 행에는 타임스탬프를 쓰지 않는다(`$timestamps = false`) — `created_at` 은 원본 작성 시각을
 * 베낀 값이고, 모델이 그 자리를 「행을 만든 시각」으로 덮으면 시간순 정렬이 원본과 어긋난다.
 */
class BoardNewMorphTest extends ModuleTestCase
{
    /**
     * 대상 게시판
     */
    private Board $board;

    /**
     * 시험 환경 — 게시판 하나.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->board = Board::factory()->create([
            'is_active' => true,
            'use_comment' => true,
            'slug' => 'bnm-'.uniqid(),
        ]);
    }

    /**
     * 글을 만들고 집계 행까지 넣습니다.
     *
     * @return Post 생성된 글
     */
    private function makePost(): Post
    {
        $post = Post::create([
            'board_id' => $this->board->id,
            'title' => '다형성 대상 글',
            'content' => '본문',
            'content_mode' => 'text',
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ]);

        app(BoardNewRepositoryInterface::class)
            ->record(Post::class, $post->id, $this->board->id, null, $post->created_at);

        return $post;
    }

    /**
     * 글 집계 행의 `newable` 이 그 글로, `board` 가 그 게시판으로 해석된다.
     *
     * @scenario event=create, target=post
     *
     * @effects board_new_morph_resolves_target_and_board
     *
     * @return void 반환값 없음
     */
    public function test_post_row_resolves_to_the_post_and_its_board(): void
    {
        $post = $this->makePost();

        $row = BoardNew::query()
            ->where('newable_type', Post::class)
            ->where('newable_id', $post->id)
            ->firstOrFail();

        $this->assertInstanceOf(Post::class, $row->newable, '글 집계 행은 글로 해석되어야 한다.');
        $this->assertSame($post->id, $row->newable->id);
        $this->assertSame($this->board->id, $row->board->id, '게시판 관계도 함께 해석되어야 한다.');
    }

    /**
     * 댓글 집계 행의 `newable` 이 그 댓글로 해석된다 (유형 문자열이 글과 다르다).
     *
     * @scenario event=create, target=comment
     *
     * @effects board_new_morph_resolves_target_and_board
     *
     * @return void 반환값 없음
     */
    public function test_comment_row_resolves_to_the_comment(): void
    {
        $post = $this->makePost();

        $comment = Comment::create([
            'board_id' => $this->board->id,
            'post_id' => $post->id,
            'content' => '다형성 대상 댓글',
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ]);

        app(BoardNewRepositoryInterface::class)
            ->record(Comment::class, $comment->id, $this->board->id, null, $comment->created_at);

        $row = BoardNew::query()
            ->where('newable_type', Comment::class)
            ->where('newable_id', $comment->id)
            ->firstOrFail();

        $this->assertInstanceOf(Comment::class, $row->newable, '댓글 집계 행은 댓글로 해석되어야 한다.');
        $this->assertSame($comment->id, $row->newable->id);
    }

    /**
     * `created_at` 은 원본 작성 시각이고, 모델이 그 자리를 덮지 않는다.
     *
     * @scenario event=create, target=post
     *
     * @effects board_new_morph_resolves_target_and_board
     *
     * @return void 반환값 없음
     */
    public function test_created_at_keeps_the_source_timestamp(): void
    {
        $past = now()->subDays(10)->startOfSecond();

        $post = Post::create([
            'board_id' => $this->board->id,
            'title' => '지난 글',
            'content' => '본문',
            'content_mode' => 'text',
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
            'created_at' => $past,
        ]);

        app(BoardNewRepositoryInterface::class)
            ->record(Post::class, $post->id, $this->board->id, null, $past);

        $row = BoardNew::query()->where('newable_id', $post->id)->firstOrFail();

        $this->assertSame(
            $past->toDateTimeString(),
            $row->created_at->toDateTimeString(),
            '집계 행의 시각은 원본 작성 시각이어야 한다 — 행을 만든 시각으로 덮이면 정렬이 어긋난다.'
        );
    }
}
