<?php

namespace Modules\Sirsoft\Board\Tests\Feature;

require_once __DIR__.'/../ModuleTestCase.php';

use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Repositories\PostRepository;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * 답글 부모 순환 회귀 테스트
 *
 * 글 상세는 연 글에서 시작해 「부모가 이 글들인 답글」을 반복문으로 다시 조회해 모은다. 저장된 parent_id 순환(A ↔ B —
 * 화면으로는 만들 수 없고 이전·직접 수정으로만 생긴다)이 있고 연 글이 그 순환 안이면, 방문 기록 없이는 같은 글을 끝없이
 * 다시 읽어 메모리를 고갈시킨다. 형제 댓글 트리(CommentRepository)는 같은 가드를 갖고 있었다.
 */
#[Group('board')]
class ReplyParentCycleTest extends BoardTestCase
{
    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'reply-parent-cycle';
    }

    /**
     * 순환 안의 글에서 시작해도 답글 수집이 끝나고, 시작 글을 자기 답글로 다시 붙이지 않는다.
     *
     * @scenario case=board_reply_parent_cycle_terminates
     *
     * @effects stored_parent_cycles_terminate
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function reply_collection_terminates_on_a_stored_parent_cycle(): void
    {
        $a = $this->createTestPost(['title' => 'i990 cycle a']);
        $b = $this->createTestPost(['title' => 'i990 cycle b', 'parent_id' => $a]);
        $c = $this->createTestPost(['title' => 'i990 cycle c', 'parent_id' => $b]);
        // 저장 검증을 거치지 않은 순환 (A → B → C → A) — 직접 기록한다
        DB::table('board_posts')->where('id', $a)->update(['parent_id' => $c]);

        $method = new \ReflectionMethod(PostRepository::class, 'loadAllDescendantReplies');
        $direct = $method->invoke(app(PostRepository::class), $a, $this->board);

        $this->assertSame([$b], $direct->pluck('id')->all());
        $this->assertSame([$c], $direct->first()->replies->pluck('id')->all());
        $this->assertSame([], $direct->first()->replies->first()->replies->pluck('id')->all(), '순환을 따라 시작 글을 다시 답글로 붙였다 — 저장된 순환이 끝없는 수집이 된다.');
    }

    /**
     * 순환이 없는 정상 답글 트리는 종전과 같이 모두 모은다.
     *
     * @scenario case=board_reply_tree_unchanged_without_cycle
     *
     * @effects stored_parent_cycles_terminate
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function reply_collection_keeps_an_ordinary_tree(): void
    {
        $root = $this->createTestPost(['title' => 'i990 root']);
        $r1 = $this->createTestPost(['title' => 'i990 r1', 'parent_id' => $root]);
        $r2 = $this->createTestPost(['title' => 'i990 r2', 'parent_id' => $root]);
        $r11 = $this->createTestPost(['title' => 'i990 r1-1', 'parent_id' => $r1]);

        $method = new \ReflectionMethod(PostRepository::class, 'loadAllDescendantReplies');
        $direct = $method->invoke(app(PostRepository::class), $root, $this->board);

        $this->assertEqualsCanonicalizing([$r1, $r2], $direct->pluck('id')->all());
        $this->assertSame([$r11], $direct->firstWhere('id', $r1)->replies->pluck('id')->all());
        $this->assertSame([], $direct->firstWhere('id', $r2)->replies->pluck('id')->all());
    }
}
