<?php

namespace Modules\Sirsoft\Board\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardNewRepositoryInterface;

/**
 * 글·댓글이 쓰이면 새글 모음 집계 행(board_new)을 적재하고, 게시판이 지워지면 그 게시판 행을 지웁니다.
 *
 * **동기화 지점이 생성과 게시판 삭제뿐인 이유** — 집계 행은 상태를 복제하지 않는다. 조회가
 * `whereHasMorph()` 로 원본의 `status`·`deleted_at`·`is_secret` 을 보기 때문에, 블라인드 전환·비밀글
 * 전환·소프트 삭제·복구는 집계 행을 **건드릴 필요가 없다**. 상태를 베껴 두면 동기화 지점이 그 전부로
 * 늘고 한 곳만 빠지면 지운 글이 목록에 남으면서 예외도 로그도 남지 않는다.
 *
 * 소프트 삭제에서 행을 지우지 않는 것은 계약이다 — 복구(`restore`)되면 다시 보여야 하고, 조회가 이미
 * `deleted_at` 을 보므로 삭제 상태에서는 저절로 빠진다.
 *
 * **영구 삭제는 훅이 없다.** 이 모듈에는 글·댓글의 영구 삭제 훅이 없어(발행 훅 목록에
 * `after_force_delete` 류가 없다) 리스너가 그 시점을 잡을 수 없다. 남은 집계 행은 `whereHasMorph` 의
 * EXISTS 가 실패해 **목록에 보이지 않으므로 노출 결함이 되지 않고**, 쌓인 고아 행은 보존 정리 명령
 * (`sirsoft-board:new-prune`)이 함께 지운다. 영구 삭제 훅이 생기면 그때 이 리스너에 지점을 더한다.
 *
 * 카운트 동기화 리스너(`BoardPostsCountSyncListener`·`BoardCommentsCountSyncListener`)와 같은 자리에
 * 둔 이유도 같다 — 저장소는 Eloquent Observer 대신 훅 리스너로 파생 데이터를 맞추는 관례를 쓴다
 * (모델 이벤트를 우회하는 대량 갱신 경로가 있기 때문).
 */
class BoardNewSyncListener implements HookListenerInterface
{
    /**
     * @param  BoardNewRepositoryInterface  $boardNewRepository  새글 모음 집계 Repository
     */
    public function __construct(
        protected BoardNewRepositoryInterface $boardNewRepository,
    ) {}

    /**
     * 구독할 훅 목록을 반환합니다.
     *
     * @return array<string, array<string, mixed>> 훅 구독 설정
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'sirsoft-board.post.after_create' => ['method' => 'recordPost', 'priority' => 10, 'sync' => true],
            'sirsoft-board.comment.after_create' => ['method' => 'recordComment', 'priority' => 10, 'sync' => true],
            // 복사본은 새 글이 아니므로 after_copy 는 구독하지 않는다(원본 작성일을 그대로 쓴다)
            'sirsoft-board.post.after_move' => ['method' => 'followMove', 'priority' => 10, 'sync' => true],
            'sirsoft-board.board.after_delete' => ['method' => 'forgetBoard', 'priority' => 10, 'sync' => true],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function handle(...$args): void {}

    /**
     * 새 글을 집계 테이블에 싣습니다.
     *
     * 작성 시 상태가 `published` 가 아니어도 싣는다 — 상태는 조회 시 판정하므로, 나중에 공개로 바뀌면
     * 적재 없이 바로 보여야 한다.
     *
     * @param  Post  $post  생성된 게시글
     * @param  string  $slug  게시판 슬러그
     * @param  array<string, mixed>  $options  생성 옵션 (쓰지 않는다)
     * @return void 반환값 없음
     */
    public function recordPost(Post $post, string $slug, array $options = []): void
    {
        $this->boardNewRepository->record(
            Post::class,
            (int) $post->id,
            (int) $post->board_id,
            $post->user_id !== null ? (int) $post->user_id : null,
            $post->created_at,
        );
    }

    /**
     * 새 댓글을 집계 테이블에 싣습니다.
     *
     * @param  Comment  $comment  생성된 댓글
     * @param  string  $slug  게시판 슬러그
     * @return void 반환값 없음
     */
    public function recordComment(Comment $comment, string $slug): void
    {
        $this->boardNewRepository->record(
            Comment::class,
            (int) $comment->id,
            (int) $comment->board_id,
            $comment->user_id !== null ? (int) $comment->user_id : null,
            $comment->created_at,
        );
    }

    /**
     * 옮겨진 글과 그 댓글의 집계 행을 대상 게시판으로 맞춥니다.
     *
     * @param  Post  $post  옮겨진 원글
     * @param  string  $sourceSlug  원 게시판 슬러그
     * @param  string  $targetSlug  대상 게시판 슬러그
     * @param  array<string, mixed>  $context  이동 문맥 (post_ids, comment_ids, target_board_id)
     * @return void 반환값 없음
     */
    public function followMove(Post $post, string $sourceSlug, string $targetSlug, array $context = []): void
    {
        $this->boardNewRepository->updateBoardIdFor(Post::class, $context['post_ids'] ?? [], (int) $context['target_board_id']);
        $this->boardNewRepository->updateBoardIdFor(Comment::class, $context['comment_ids'] ?? [], (int) $context['target_board_id']);
    }

    /**
     * 지워진 게시판의 집계 행을 지웁니다.
     *
     * `board_new` 에는 외래키가 없다(대상이 다형성이라 FK 를 걸 수 없다) — 게시판 삭제는 DB CASCADE 가
     * 아니라 이 리스너가 처리한다.
     *
     * @param  Board  $board  지워진 게시판
     * @return void 반환값 없음
     */
    public function forgetBoard(Board $board): void
    {
        $this->boardNewRepository->deleteByBoard((int) $board->id);
    }
}
