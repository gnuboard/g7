<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Board;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 게시판 집계 컬럼이 「공개 글 수」를 세는지 검증합니다 (전수조사 ⑥).
 *
 * 수정 전 결함: `posts_count`·`comments_count` 재계산이 `deleted_at IS NULL` 만 보아 블라인드 글과
 * 답글까지 셌다. 그래서 게시판 목록의 글 수와 인기 게시판 순위가 「그 게시판 목록 화면에서 셀 수 있는
 * 수」와 달랐다.
 *
 * 수정 후 기준
 * - `posts_count` = `status = published` AND `deleted_at IS NULL` AND `parent_id IS NULL` (원글만).
 * - `comments_count` = `status = published` AND `deleted_at IS NULL` (대댓글은 센다 — 댓글 영역에 보인다).
 * - **비밀글은 센다** — 제목이 보이는 정책이라 목록 건수와 맞아야 한다.
 *
 * 보이는 숫자가 줄어드는 변경이므로 루트 CHANGELOG `### Changed` 에 그 사실을 적는다.
 */
class BoardCountsPublishedOnlyTest extends ModuleTestCase
{
    /**
     * 대상 게시판
     */
    private Board $board;

    /**
     * 시험 환경 — 게시판 1개와 상태별 글·댓글 픽스처.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->board = Board::factory()->create(['is_active' => true, 'slug' => 'counts-'.uniqid()]);
    }

    /**
     * 글을 만듭니다.
     *
     * @param  string  $title  제목
     * @param  array<string, mixed>  $attributes  추가 속성
     * @param  bool  $deleted  만든 뒤 소프트 삭제할지 여부
     * @return Post 생성된 글
     */
    private function makePost(string $title, array $attributes = [], bool $deleted = false): Post
    {
        $post = Post::create(array_merge([
            'board_id' => $this->board->id,
            'title' => $title,
            'content' => '본문',
            'content_mode' => 'text',
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ], $attributes));

        if ($deleted) {
            $post->delete();
        }

        return $post;
    }

    /**
     * 댓글을 만듭니다.
     *
     * @param  int  $postId  글 ID
     * @param  array<string, mixed>  $attributes  추가 속성
     * @param  bool  $deleted  만든 뒤 소프트 삭제할지 여부
     * @return Comment 생성된 댓글
     */
    private function makeComment(int $postId, array $attributes = [], bool $deleted = false): Comment
    {
        $comment = Comment::create(array_merge([
            'board_id' => $this->board->id,
            'post_id' => $postId,
            'author_name' => '작성자',
            'content' => '댓글',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ], $attributes));

        if ($deleted) {
            $comment->delete();
        }

        return $comment;
    }

    /**
     * `posts_count` 가 공개 원글만 세고 블라인드·삭제·답글을 빼며 비밀글은 센다.
     *
     * @scenario surface=board_counts
     *
     * @effects board_counts_count_published_root_posts_only
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function posts_count_counts_published_root_posts_only(): void
    {
        $root = $this->makePost('공개 원글');
        $this->makePost('비밀 원글', ['is_secret' => true]);
        $this->makePost('블라인드 원글', ['status' => PostStatus::Blinded->value]);
        $this->makePost('삭제 원글', [], deleted: true);
        $this->makePost('답글', ['parent_id' => $root->id, 'depth' => 1]);

        $count = app(BoardRepositoryInterface::class)->recalculatePostsCount($this->board->id);

        $this->assertSame(2, $count, '공개 원글 1건 + 비밀 원글 1건 = 2 여야 한다(블라인드·삭제·답글 제외).');
        $this->assertSame(2, (int) $this->board->fresh()->posts_count, '컬럼에도 같은 값이 저장되어야 한다.');
    }

    /**
     * `comments_count` 가 공개 댓글만 세고 블라인드·삭제를 빼며 비밀 댓글과 대댓글은 센다.
     *
     * @scenario surface=board_counts
     *
     * @effects board_counts_count_published_root_posts_only
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function comments_count_counts_published_comments_only(): void
    {
        $post = $this->makePost('원글');

        $parent = $this->makeComment($post->id);
        $this->makeComment($post->id, ['is_secret' => true]);
        $this->makeComment($post->id, ['parent_id' => $parent->id, 'depth' => 1]);
        $this->makeComment($post->id, ['status' => PostStatus::Blinded->value]);
        $this->makeComment($post->id, [], deleted: true);

        $count = app(BoardRepositoryInterface::class)->recalculateCommentsCount($this->board->id);

        $this->assertSame(3, $count, '공개 1 + 비밀 1 + 대댓글 1 = 3 여야 한다(블라인드·삭제 제외).');
        $this->assertSame(3, (int) $this->board->fresh()->comments_count, '컬럼에도 같은 값이 저장되어야 한다.');
    }

    /**
     * 집계 동기화 리스너가 **블라인드 전환**도 구독합니다.
     *
     * 세는 기준이 「살아 있는 행」에서 「공개 글」로 바뀌면 블라인드가 걸릴 때도 숫자가 변해야 한다 —
     * 생성·삭제·복원만 구독하면 블라인드를 건 글이 숫자에 그대로 남아 목록과 어긋난다. 그래서 세는
     * 기준을 바꾼 이번 변경의 부수의무로 두 리스너에 `after_blind` 를 더했다.
     *
     * @scenario surface=board_counts
     *
     * @effects board_counts_count_published_root_posts_only
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function count_sync_listeners_subscribe_to_blind_hooks(): void
    {
        $this->assertArrayHasKey(
            'sirsoft-board.post.after_blind',
            \Modules\Sirsoft\Board\Listeners\BoardPostsCountSyncListener::getSubscribedHooks(),
            '글 수 동기화 리스너가 블라인드 훅을 구독해야 한다.',
        );
        $this->assertArrayHasKey(
            'sirsoft-board.comment.after_blind',
            \Modules\Sirsoft\Board\Listeners\BoardCommentsCountSyncListener::getSubscribedHooks(),
            '댓글 수 동기화 리스너가 블라인드 훅을 구독해야 한다.',
        );
    }

    /**
     * 블라인드 훅이 발화하면 글 수가 다시 세어집니다 (리스너 연결 실측).
     *
     * @scenario surface=board_counts
     *
     * @effects board_counts_count_published_root_posts_only
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function blinding_a_post_recounts_the_board(): void
    {
        $post = $this->makePost('공개 원글');
        app(BoardRepositoryInterface::class)->recalculatePostsCount($this->board->id);
        $this->assertSame(1, (int) $this->board->fresh()->posts_count, '처음에는 공개 원글 1건이다.');

        $post->forceFill(['status' => PostStatus::Blinded->value])->saveQuietly();
        \App\Extension\HookManager::doAction('sirsoft-board.post.after_blind', $post, $this->board->slug);

        $this->assertSame(0, (int) $this->board->fresh()->posts_count, '블라인드를 걸면 공개 글 수가 0 이 되어야 한다.');
    }
}
