<?php

namespace Modules\Sirsoft\Board\Tests\Unit\Repositories;

// ModuleTestCase 수동 로드 (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Models\PostLink;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRepositoryInterface;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * deprecated 호환 경로 `PostRepositoryInterface::forceDeleteWithRepliesByIds()` 시험.
 *
 * 1.3.1 까지의 공개 계약을 외부 확장용으로 남겼다(1.4.0 제거) — 번들 코드는 PostService::purgePostsWithReplies 를 쓴다.
 * 호환 경로가 원글·답글과 그 하위 데이터(댓글·1.3.2 에서 생긴 링크 행)를 함께 지우고, 고르지 않은 글은 건드리지 않는지 본다.
 */
#[Group('board')]
#[Group('unit')]
#[Group('repository')]
class PostRepositoryDeprecatedPurgeTest extends BoardTestCase
{
    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'post-repository-deprecated-purge';
    }

    /**
     * 원글과 답글, 그 댓글·링크 행이 함께 영구 삭제되고 고르지 않은 글은 남는다.
     *
     * @scenario contract=deprecated_force_delete_with_replies
     *
     * @effects deprecated_purge_removes_post_and_replies, deprecated_purge_removes_child_rows, deprecated_purge_keeps_unselected
     *
     * @return void 반환값 없음
     */
    public function test_deprecated_force_delete_with_replies_purges_thread_and_children(): void
    {
        $rootId = $this->createTestPost(['title' => '지울 원글']);
        $replyId = $this->createTestPost(['title' => '지울 답글', 'parent_id' => $rootId, 'depth' => 1]);
        $keepId = $this->createTestPost(['title' => '남길 글']);

        $this->createTestComment($rootId);
        $this->createTestComment($replyId);
        $this->createTestComment($keepId);

        foreach ([$rootId, $replyId, $keepId] as $postId) {
            PostLink::query()->create([
                'board_id' => $this->board->id,
                'post_id' => $postId,
                'sort_order' => 0,
                'url' => 'https://example.com/'.$postId,
                'title' => null,
            ]);
        }

        $deleted = app(PostRepositoryInterface::class)->forceDeleteWithRepliesByIds($this->board->id, [$rootId]);

        $this->assertSame(2, $deleted, '원글과 답글 두 건');
        $this->assertSame(0, Post::withTrashed()->whereIn('id', [$rootId, $replyId])->count());
        $this->assertSame(0, Comment::withTrashed()->whereIn('post_id', [$rootId, $replyId])->count());
        $this->assertSame(0, PostLink::query()->whereIn('post_id', [$rootId, $replyId])->count(), '링크 행도 DB CASCADE 에 기대지 않고 지운다');

        $this->assertSame(1, Post::query()->whereKey($keepId)->count());
        $this->assertSame(1, Comment::query()->where('post_id', $keepId)->count());
        $this->assertSame(1, PostLink::query()->where('post_id', $keepId)->count());
    }

    /**
     * 다른 게시판 ID 로 부르면 아무것도 지우지 않는다.
     *
     * @scenario contract=deprecated_force_delete_with_replies
     *
     * @effects deprecated_purge_board_scoped
     *
     * @return void 반환값 없음
     */
    public function test_deprecated_force_delete_with_replies_is_board_scoped(): void
    {
        $postId = $this->createTestPost(['title' => '다른 게시판 ID 로는 못 지우는 글']);

        $deleted = app(PostRepositoryInterface::class)->forceDeleteWithRepliesByIds($this->board->id + 100000, [$postId]);

        $this->assertSame(0, $deleted);
        $this->assertSame(1, Post::query()->whereKey($postId)->count());
    }
}
