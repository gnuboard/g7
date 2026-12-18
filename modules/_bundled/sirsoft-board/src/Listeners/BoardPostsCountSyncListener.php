<?php

namespace Modules\Sirsoft\Board\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;

/**
 * 게시글 생성/삭제/복원/블라인드 시 게시판의 posts_count를 재카운팅합니다.
 *
 * 블라인드 전환도 구독한다 — `posts_count` 가 「살아 있는 행」이 아니라 **공개 원글 수**를 세게
 * 바뀌었으므로(전수조사 ⑥) 블라인드가 걸리면 그 글은 숫자에서 빠져야 한다. 복원은 기존
 * `after_restore` 가 받는다(삭제 복원과 블라인드 해제가 같은 흐름이다).
 */
class BoardPostsCountSyncListener implements HookListenerInterface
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
            'sirsoft-board.post.after_create' => ['method' => 'syncPostsCount', 'priority' => 10, 'sync' => true],
            'sirsoft-board.post.after_delete' => ['method' => 'syncPostsCount', 'priority' => 10, 'sync' => true],
            'sirsoft-board.post.after_restore' => ['method' => 'syncPostsCount', 'priority' => 10, 'sync' => true],
            'sirsoft-board.post.after_blind' => ['method' => 'syncPostsCount', 'priority' => 10, 'sync' => true],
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
     * 게시판의 posts_count를 재카운팅합니다.
     *
     * @param  Post  $post  게시글 모델
     * @param  string  $slug  게시판 slug
     * @param  array  $options  옵션 (after_create/after_delete만 전달)
     * @return void
     */
    public function syncPostsCount(Post $post, string $slug, array $options = []): void
    {
        $this->boardRepository->recalculatePostsCount((int) $post->board_id);
    }

    /**
     * 글이 옮겨지면 원·대상 두 게시판의 posts_count 를 다시 셉니다.
     *
     * @param  Post  $post  옮겨진 원글
     * @param  string  $sourceSlug  원 게시판 slug
     * @param  string  $targetSlug  대상 게시판 slug
     * @param  array<string, mixed>  $context  이동 문맥 (source_board_id, target_board_id)
     * @return void 반환값 없음
     */
    public function syncOnMove(Post $post, string $sourceSlug, string $targetSlug, array $context = []): void
    {
        $this->boardRepository->recalculatePostsCount((int) $context['source_board_id']);
        $this->boardRepository->recalculatePostsCount((int) $context['target_board_id']);
    }

    /**
     * 글이 복사되면 대상 게시판의 posts_count 를 다시 셉니다.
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
        $this->boardRepository->recalculatePostsCount((int) $newPost->board_id);
    }
}
