<?php

namespace Modules\Sirsoft\Board\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Board\Enums\RelocationAction;
use Modules\Sirsoft\Board\Models\PostRelocation;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRelocationRepositoryInterface;

/**
 * 게시글 이동·복사 기록 저장소
 *
 * @since 1.3.3
 */
class PostRelocationRepository implements PostRelocationRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function record(array $rows): void
    {
        foreach ($rows as $row) {
            PostRelocation::query()->create($row);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function historyOf(int $postId, int $limit = 20): Collection
    {
        return PostRelocation::query()->where('post_id', $postId)->orderByDesc('id')->limit($limit)->get();
    }

    /**
     * {@inheritDoc}
     */
    public function wasMovedFrom(int $boardId, int $postId): bool
    {
        return PostRelocation::query()
            ->where('from_board_id', $boardId)
            ->where('post_id', $postId)
            ->where('action', RelocationAction::Move->value)
            ->exists();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteByPostIds(array $postIds): int
    {
        return $postIds === [] ? 0 : PostRelocation::query()->whereIn('post_id', $postIds)->delete();
    }
}
