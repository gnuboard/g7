<?php

namespace Modules\Sirsoft\Board\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Models\PostLink;
use Modules\Sirsoft\Board\Repositories\Contracts\PostLinkRepositoryInterface;

/**
 * 게시글 링크 Repository 구현체
 */
class PostLinkRepository implements PostLinkRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function getByPost(int $postId): Collection
    {
        return PostLink::query()
            ->where('post_id', $postId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function findForPost(int $postId, int $linkId): ?PostLink
    {
        return PostLink::query()
            ->where('post_id', $postId)
            ->where('id', $linkId)
            ->first();
    }

    /**
     * {@inheritDoc}
     */
    public function countByPost(int $postId): int
    {
        return PostLink::query()->where('post_id', $postId)->count();
    }

    /**
     * {@inheritDoc}
     */
    public function syncForPost(Post $post, array $links): void
    {
        $existing = $this->getByPost($post->id)->keyBy('id');
        $keptIds = [];

        foreach (array_values($links) as $index => $link) {
            $url = (string) ($link['url'] ?? '');
            $title = isset($link['title']) && trim((string) $link['title']) !== '' ? trim((string) $link['title']) : null;
            $id = isset($link['id']) && $link['id'] !== null ? (int) $link['id'] : null;

            if ($id !== null && $existing->has($id)) {
                /** @var PostLink $row */
                $row = $existing->get($id);
                $urlChanged = $row->url !== $url;
                $row->fill(['sort_order' => $index, 'url' => $url, 'title' => $title]);
                if ($urlChanged) {
                    // 주소가 바뀌면 다른 링크다 — 클릭 수를 처음부터 센다
                    $row->click_count = 0;
                }
                if ($row->isDirty()) {
                    $row->save();
                }
                $keptIds[] = $id;

                continue;
            }

            // id 가 없거나 이 글의 링크가 아니면(남의 글 링크 id) 새 행으로 만든다
            $created = PostLink::create([
                'board_id' => $post->board_id,
                'post_id' => $post->id,
                'sort_order' => $index,
                'url' => $url,
                'title' => $title,
            ]);
            $keptIds[] = $created->id;
        }

        $removeIds = $existing->keys()->diff($keptIds)->values()->all();
        if ($removeIds !== []) {
            PostLink::query()->where('post_id', $post->id)->whereIn('id', $removeIds)->delete();
        }
    }

    /**
     * {@inheritDoc}
     */
    public function incrementClick(int $linkId): int
    {
        // 클릭 집계가 링크 행의 수정 시각을 바꾸지 않게 toBase() 로 올린다
        PostLink::query()->where('id', $linkId)->toBase()->increment('click_count');

        return (int) PostLink::query()->where('id', $linkId)->value('click_count');
    }

    /**
     * {@inheritDoc}
     */
    public function deleteByPostIds(array $postIds): int
    {
        if ($postIds === []) {
            return 0;
        }

        return PostLink::query()->whereIn('post_id', $postIds)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteByBoardId(int $boardId): int
    {
        return PostLink::query()->where('board_id', $boardId)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function moveToBoardByPostIds(array $postIds, int $boardId): int
    {
        return $postIds === [] ? 0 : PostLink::query()->whereIn('post_id', $postIds)->toBase()->update(['board_id' => $boardId]);
    }

    /**
     * {@inheritDoc}
     */
    public function copyForPost(int $sourcePostId, Post $target): int
    {
        $links = $this->getByPost($sourcePostId);
        foreach ($links as $link) {
            PostLink::query()->create([
                'board_id' => (int) $target->board_id,
                'post_id' => (int) $target->id,
                'sort_order' => $link->sort_order,
                'url' => $link->url,
                'title' => $link->title,
            ]);
        }

        return $links->count();
    }

    /**
     * {@inheritDoc}
     */
    public function postIdsHavingLinks(array $postIds): array
    {
        return $postIds === []
            ? []
            : PostLink::query()->whereIn('post_id', $postIds)->distinct()->pluck('post_id')->map(fn ($id) => (int) $id)->all();
    }
}
