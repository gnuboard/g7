<?php

namespace Modules\Sirsoft\Board\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;

/**
 * 댓글 생성/삭제/복원/블라인드 시 게시판의 comments_count를 재카운팅합니다.
 *
 * 블라인드 전환도 구독한다 — `comments_count` 가 「살아 있는 행」이 아니라 **공개 댓글 수**를 세게
 * 바뀌었으므로(전수조사 ⑥) 블라인드가 걸리면 그 댓글은 숫자에서 빠져야 한다. 복원은 기존
 * `after_restore` 가 받는다.
 *
 * 게시글 삭제·복원도 구독한다(1.3.2) — 글을 지우면 그 글의 댓글도 함께 지워지고(복원하면 함께 돌아오고), 그때 댓글마다
 * comment 훅을 내면 활동 로그·SEO 캐시가 댓글 수만큼 돈다. 그래서 글 훅 한 번에 게시판 댓글 수를 다시 센다(글 수 리스너와 같은 패턴).
 */
class BoardCommentsCountSyncListener implements HookListenerInterface
{
    /**
     * @param  BoardRepositoryInterface  $boardRepository  게시판 Repository
     */
    public function __construct(
        protected BoardRepositoryInterface $boardRepository,
    ) {}

    /**
     * 구독할 훅 목록을 반환합니다.
     *
     * @return array 훅 구독 설정
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'sirsoft-board.comment.after_create' => ['method' => 'syncCommentsCount', 'priority' => 10, 'sync' => true],
            'sirsoft-board.comment.after_delete' => ['method' => 'syncCommentsCount', 'priority' => 10, 'sync' => true],
            'sirsoft-board.comment.after_restore' => ['method' => 'syncCommentsCount', 'priority' => 10, 'sync' => true],
            'sirsoft-board.comment.after_blind' => ['method' => 'syncCommentsCount', 'priority' => 10, 'sync' => true],
            // 게시글 삭제·복원 — 딸린 댓글이 함께 사라지고 돌아온다
            'sirsoft-board.post.after_delete' => ['method' => 'syncCommentsCountForPost', 'priority' => 10, 'sync' => true],
            'sirsoft-board.post.after_restore' => ['method' => 'syncCommentsCountForPost', 'priority' => 10, 'sync' => true],
            // 글 이동은 두 게시판, 복사는 대상 게시판의 수가 바뀐다
            'sirsoft-board.post.after_move' => ['method' => 'syncOnMove', 'priority' => 10, 'sync' => true],
            'sirsoft-board.post.after_copy' => ['method' => 'syncOnCopy', 'priority' => 10, 'sync' => true],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function handle(...$args): void {}

    /**
     * 게시판의 comments_count를 재카운팅합니다.
     *
     * @param  Comment  $comment  댓글 모델
     * @param  string  $slug  게시판 slug
     * @return void
     */
    public function syncCommentsCount(Comment $comment, string $slug): void
    {
        $this->boardRepository->recalculateCommentsCount((int) $comment->board_id);
    }

    /**
     * 게시글 삭제·복원 뒤 그 게시판의 comments_count 를 다시 셉니다.
     *
     * @param  Post  $post  게시글 모델
     * @param  string  $slug  게시판 slug
     * @param  array  $options  옵션 (after_delete 만 전달)
     * @return void 반환값 없음
     */
    public function syncCommentsCountForPost(Post $post, string $slug, array $options = []): void
    {
        $this->boardRepository->recalculateCommentsCount((int) $post->board_id);
    }

    /**
     * 글이 옮겨지면 원·대상 두 게시판의 comments_count 를 다시 셉니다.
     *
     * @param  Post  $post  옮겨진 원글
     * @param  string  $sourceSlug  원 게시판 slug
     * @param  string  $targetSlug  대상 게시판 slug
     * @param  array<string, mixed>  $context  이동 문맥 (source_board_id, target_board_id)
     * @return void 반환값 없음
     */
    public function syncOnMove(Post $post, string $sourceSlug, string $targetSlug, array $context = []): void
    {
        $this->boardRepository->recalculateCommentsCount((int) $context['source_board_id']);
        $this->boardRepository->recalculateCommentsCount((int) $context['target_board_id']);
    }

    /**
     * 글이 복사되면 대상 게시판의 comments_count 를 다시 셉니다.
     *
     * @param  Post  $newPost  복사본 원글
     * @param  Post  $sourcePost  원본 원글
     * @param  string  $sourceSlug  원 게시판 slug
     * @param  string  $targetSlug  대상 게시판 slug
     * @param  array<string, mixed>  $context  복사 문맥
     * @return void 반환값 없음
     */
    public function syncOnCopy(Post $newPost, Post $sourcePost, string $sourceSlug, string $targetSlug, array $context = []): void
    {
        $this->boardRepository->recalculateCommentsCount((int) $newPost->board_id);
    }
}
