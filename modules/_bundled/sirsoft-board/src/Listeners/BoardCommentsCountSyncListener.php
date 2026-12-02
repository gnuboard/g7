<?php

namespace Modules\Sirsoft\Board\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;

/**
 * 댓글 생성/삭제/복원/블라인드 시 게시판의 comments_count를 재카운팅합니다.
 *
 * 블라인드 전환도 구독한다 — `comments_count` 가 「살아 있는 행」이 아니라 **공개 댓글 수**를 세게
 * 바뀌었으므로(전수조사 ⑥) 블라인드가 걸리면 그 댓글은 숫자에서 빠져야 한다. 복원은 기존
 * `after_restore` 가 받는다.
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
        ];
    }

    /**
     * @inheritDoc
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
}
