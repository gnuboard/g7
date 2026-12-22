<?php

namespace Modules\Sirsoft\Board\Support;

use Illuminate\Support\Collection;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Enums\RelocationAction;
use Modules\Sirsoft\Board\Models\Attachment;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;

/**
 * 함께 옮기거나 복사하는 글 한 묶음 — 원글, 답변글 전부, 그 댓글과 첨부.
 *
 * 이동은 삭제된 답변글·댓글·첨부까지 데려간다(남겨 두면 복원할 때 옛 게시판에 주인 없는 글이 생긴다). 복사는 살아 있는 것만
 * 다룬다 — {@see self::forAction()} 이 처리 종류에 맞는 묶음을 돌려준다.
 *
 * @since 1.3.3
 */
final class PostRelocationBundle
{
    /**
     * @param  Post  $root  원글
     * @param  Collection<int, Post>  $posts  원글과 답변글 (번호순 — 부모가 늘 앞이다)
     * @param  Collection<int, Comment>  $comments  묶음 전체의 댓글 (번호순)
     * @param  Collection<int, Attachment>  $attachments  묶음 전체의 첨부 (본문 미디어와 항목 파일 포함)
     */
    public function __construct(
        public readonly Post $root,
        public readonly Collection $posts,
        public readonly Collection $comments,
        public readonly Collection $attachments,
    ) {}

    /**
     * 처리 종류에 맞는 묶음을 반환합니다 (복사면 삭제된 것을 뺀다).
     *
     * @param  RelocationAction  $action  처리 종류
     * @return self 묶음
     */
    public function forAction(RelocationAction $action): self
    {
        if ($action === RelocationAction::Move) {
            return $this;
        }

        $posts = $this->posts->reject(fn (Post $post) => self::isDeleted($post))->values();
        $ids = $posts->mapWithKeys(fn (Post $post) => [(int) $post->id => true])->all();

        return new self(
            $this->root,
            $posts,
            $this->comments->filter(fn (Comment $comment) => isset($ids[(int) $comment->post_id]) && ! $comment->trashed() && $comment->status !== PostStatus::Deleted)->values(),
            $this->attachments->filter(fn (Attachment $attachment) => isset($ids[(int) $attachment->post_id]) && ! $attachment->trashed())->values(),
        );
    }

    /**
     * 글 번호가 기준 이하인 글과 그 댓글·첨부만 남긴 묶음을 반환합니다 (게시판 글 포함 복사 — 시작 시점까지의 글만, D8).
     *
     * 답변글은 부모보다 번호가 늘 크므로 부모만 빠지고 답변이 남는 일은 없다.
     *
     * @param  int  $maxPostId  남길 글의 최대 번호
     * @return self 묶음
     */
    public function upTo(int $maxPostId): self
    {
        $posts = $this->posts->filter(fn (Post $post) => (int) $post->id <= $maxPostId)->values();
        $ids = $posts->mapWithKeys(fn (Post $post) => [(int) $post->id => true])->all();

        return new self(
            $this->root,
            $posts,
            $this->comments->filter(fn (Comment $comment) => isset($ids[(int) $comment->post_id]))->values(),
            $this->attachments->filter(fn (Attachment $attachment) => isset($ids[(int) $attachment->post_id]))->values(),
        );
    }

    /**
     * 묶음의 글 번호를 반환합니다.
     *
     * @return array<int, int> 글 ID 목록
     */
    public function postIds(): array
    {
        return $this->posts->map(fn (Post $post) => (int) $post->id)->values()->all();
    }

    /**
     * 묶음의 댓글 번호를 반환합니다.
     *
     * @return array<int, int> 댓글 ID 목록
     */
    public function commentIds(): array
    {
        return $this->comments->map(fn (Comment $comment) => (int) $comment->id)->values()->all();
    }

    /**
     * 삭제된 글인지 확인합니다.
     *
     * @param  Post  $post  게시글
     * @return bool 삭제된 글이면 true
     */
    public static function isDeleted(Post $post): bool
    {
        return $post->trashed() || $post->status === PostStatus::Deleted;
    }
}
