<?php

namespace Modules\Sirsoft\Board\Tests\Feature;

require_once __DIR__.'/../ModuleTestCase.php';

use App\Models\User;
use Modules\Sirsoft\Board\Enums\ReplyOrder;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * 답변글 정렬 방향(reply_order) 테스트
 *
 * 검증 목적:
 * - 기본값은 등록순(oldest) — 업데이트한 사이트의 목록 순서가 달라지지 않는다
 * - 등록순: 원글 바로 아래에 오래된 답변 먼저 (p1, r1, r2)
 * - 최신순: 원글 바로 아래에 최근 답변 먼저 (p1, r2, r1)
 * - 두 경우 모두 답변은 **원글에 붙어 있다**(다른 원글 사이로 끼어들지 않는다)
 * - 깊이 2 답변 트리에서도 형제끼리만 방향이 바뀐다
 * - 원글 정렬 설정(order_by·order_direction)과 조합해도 원글 순서는 그 설정을 따른다
 */
#[Group('board')]
class ReplyOrderTest extends BoardTestCase
{
    private User $member;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'reply-order';
    }

    /**
     * 이 테스트에 맞춘 게시판 속성을 반환합니다.
     *
     * @param  string  $slug  게시판 slug
     * @return array 게시판 속성
     */
    protected function getDefaultBoardAttributes(string $slug): array
    {
        return [
            'slug' => $slug,
            'name' => ['ko' => '답변 순서 테스트 게시판', 'en' => 'Reply Order Board'],
            'is_active' => true,
            'secret_mode' => 'disabled',
            'use_reply' => true,
            'max_reply_depth' => 5,
            'blocked_keywords' => [],
            'order_by' => 'created_at',
            'order_direction' => 'DESC',
            // 이전 테스트가 바꾼 값이 잔류하지 않도록 매 테스트 기본값으로 리셋
            'reply_order' => 'oldest',
        ];
    }

    /**
     * 테스트 환경을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->member = $this->createUser();
        $this->grantUserRolePermissions(['posts.read', 'posts.write']);
    }

    /**
     * 목록 응답의 제목 순서를 반환합니다.
     *
     * @return array<int, string> 제목 목록
     */
    private function listedTitles(): array
    {
        $response = $this->actingAs($this->member)
            ->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts?per_page=50");

        $response->assertOk();

        // 목록 응답은 쪽 나눔 묶음이라 항목이 `data.data` 에 있다(`data` 직속에는 meta·board 가 있다)
        $items = $response->json('data.data') ?? $response->json('data') ?? [];

        return collect($items)->pluck('title')->all();
    }

    /**
     * 원글 하나와 답변 둘을 만듭니다.
     *
     * @return array{0: int, 1: int, 2: int} 원글·첫 답변·둘째 답변 ID
     */
    private function postWithTwoReplies(): array
    {
        $parent = $this->createTestPost([
            'user_id' => $this->member->id,
            'author_name' => null,
            'title' => 'p1',
            'created_at' => now()->subMinutes(30),
        ]);

        $first = $this->createTestPost([
            'user_id' => $this->member->id,
            'author_name' => null,
            'title' => 'r1',
            'parent_id' => $parent,
            'depth' => 1,
            'created_at' => now()->subMinutes(20),
        ]);

        $second = $this->createTestPost([
            'user_id' => $this->member->id,
            'author_name' => null,
            'title' => 'r2',
            'parent_id' => $parent,
            'depth' => 1,
            'created_at' => now()->subMinutes(10),
        ]);

        return [$parent, $first, $second];
    }

    /**
     * 기본값은 등록순이다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=reply_order_01
     *
     * @effects reply_order_01
     */
    #[Test]
    public function 기본값은_등록순이다(): void
    {
        $this->assertSame(ReplyOrder::Oldest, $this->board->reply_order);
        $this->assertSame('asc', ReplyOrder::Oldest->direction());
        $this->assertSame('desc', ReplyOrder::Newest->direction());
    }

    /**
     * 등록순은 오래된 답변이 먼저다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=reply_order_02
     *
     * @effects reply_order_02
     */
    #[Test]
    public function 등록순은_오래된_답변이_먼저다(): void
    {
        $this->updateBoardSettings(['reply_order' => 'oldest']);
        $this->postWithTwoReplies();

        $this->assertSame(['p1', 'r1', 'r2'], $this->listedTitles());
    }

    /**
     * 최신순은 최근 답변이 먼저다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=reply_order_03
     *
     * @effects reply_order_03
     */
    #[Test]
    public function 최신순은_최근_답변이_먼저다(): void
    {
        $this->updateBoardSettings(['reply_order' => 'newest']);
        $this->postWithTwoReplies();

        $this->assertSame(['p1', 'r2', 'r1'], $this->listedTitles());
    }

    /**
     * 두 경우 모두 답변은 원글에 붙어 있다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=reply_order_04
     *
     * @effects reply_order_04
     */
    #[Test]
    public function 두_경우_모두_답변은_원글에_붙어_있다(): void
    {
        // 원글 2개 × 답변 2개 — 답변이 다른 원글 사이로 끼어들지 않는지 본다
        $older = $this->createTestPost([
            'user_id' => $this->member->id, 'author_name' => null,
            'title' => 'A', 'created_at' => now()->subHours(2),
        ]);
        $this->createTestPost([
            'user_id' => $this->member->id, 'author_name' => null,
            'title' => 'A-r1', 'parent_id' => $older, 'depth' => 1, 'created_at' => now()->subMinutes(100),
        ]);
        $this->createTestPost([
            'user_id' => $this->member->id, 'author_name' => null,
            'title' => 'A-r2', 'parent_id' => $older, 'depth' => 1, 'created_at' => now()->subMinutes(90),
        ]);

        $newer = $this->createTestPost([
            'user_id' => $this->member->id, 'author_name' => null,
            'title' => 'B', 'created_at' => now()->subHour(),
        ]);
        $this->createTestPost([
            'user_id' => $this->member->id, 'author_name' => null,
            'title' => 'B-r1', 'parent_id' => $newer, 'depth' => 1, 'created_at' => now()->subMinutes(50),
        ]);

        // 원글은 created_at DESC (B 먼저), 답변은 각 원글 바로 아래
        $this->updateBoardSettings(['reply_order' => 'oldest']);
        $this->assertSame(['B', 'B-r1', 'A', 'A-r1', 'A-r2'], $this->listedTitles());

        $this->updateBoardSettings(['reply_order' => 'newest']);
        $this->assertSame(['B', 'B-r1', 'A', 'A-r2', 'A-r1'], $this->listedTitles());
    }

    /**
     * 깊이 2 답변 트리에서도 형제끼리만 방향이 바뀐다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=reply_order_05
     *
     * @effects reply_order_05
     */
    #[Test]
    public function 깊이_2_답변_트리에서도_형제끼리만_방향이_바뀐다(): void
    {
        $parent = $this->createTestPost([
            'user_id' => $this->member->id, 'author_name' => null,
            'title' => 'p1', 'created_at' => now()->subMinutes(60),
        ]);
        $r1 = $this->createTestPost([
            'user_id' => $this->member->id, 'author_name' => null,
            'title' => 'r1', 'parent_id' => $parent, 'depth' => 1, 'created_at' => now()->subMinutes(50),
        ]);
        $this->createTestPost([
            'user_id' => $this->member->id, 'author_name' => null,
            'title' => 'r1-1', 'parent_id' => $r1, 'depth' => 2, 'created_at' => now()->subMinutes(40),
        ]);
        $this->createTestPost([
            'user_id' => $this->member->id, 'author_name' => null,
            'title' => 'r1-2', 'parent_id' => $r1, 'depth' => 2, 'created_at' => now()->subMinutes(30),
        ]);
        $this->createTestPost([
            'user_id' => $this->member->id, 'author_name' => null,
            'title' => 'r2', 'parent_id' => $parent, 'depth' => 1, 'created_at' => now()->subMinutes(20),
        ]);

        $this->updateBoardSettings(['reply_order' => 'oldest']);
        $this->assertSame(['p1', 'r1', 'r1-1', 'r1-2', 'r2'], $this->listedTitles());

        // 최신순: 깊이 1 형제(r2, r1)와 깊이 2 형제(r1-2, r1-1) 모두 뒤집히고,
        // 손자는 여전히 자기 부모 아래에 붙어 있다
        $this->updateBoardSettings(['reply_order' => 'newest']);
        $this->assertSame(['p1', 'r2', 'r1', 'r1-2', 'r1-1'], $this->listedTitles());
    }

    /**
     * 글 보기의 답변글 모음도 게시판의 답변 순서를 따른다 — 를 단정합니다.
     *
     * 목록은 최신순인데 같은 글을 열면 답변이 등록순으로 나오면 설정 설명(「최근 답변 먼저」)과 어긋난다.
     * 깊이 2 형제도 같은 방향이다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=reply_order_08
     *
     * @effects reply_order_08
     */
    #[Test]
    public function 글_보기의_답변글_모음도_답변_순서를_따른다(): void
    {
        $parent = $this->createTestPost([
            'user_id' => $this->member->id, 'author_name' => null,
            'title' => 'p1', 'created_at' => now()->subMinutes(60),
        ]);
        $r1 = $this->createTestPost([
            'user_id' => $this->member->id, 'author_name' => null,
            'title' => 'r1', 'parent_id' => $parent, 'depth' => 1, 'created_at' => now()->subMinutes(50),
        ]);
        $this->createTestPost([
            'user_id' => $this->member->id, 'author_name' => null,
            'title' => 'r1-1', 'parent_id' => $r1, 'depth' => 2, 'created_at' => now()->subMinutes(40),
        ]);
        $this->createTestPost([
            'user_id' => $this->member->id, 'author_name' => null,
            'title' => 'r1-2', 'parent_id' => $r1, 'depth' => 2, 'created_at' => now()->subMinutes(30),
        ]);
        $this->createTestPost([
            'user_id' => $this->member->id, 'author_name' => null,
            'title' => 'r2', 'parent_id' => $parent, 'depth' => 1, 'created_at' => now()->subMinutes(20),
        ]);

        $detail = function () use ($parent): array {
            $replies = $this->actingAs($this->member)
                ->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$parent}")
                ->assertOk()
                ->json('data.replies') ?? [];

            $nested = collect($replies)->firstWhere('title', 'r1')['replies'] ?? [];

            return [array_column($replies, 'title'), array_column($nested, 'title')];
        };

        $this->updateBoardSettings(['reply_order' => 'oldest']);
        $this->assertSame([['r1', 'r2'], ['r1-1', 'r1-2']], $detail());

        $this->updateBoardSettings(['reply_order' => 'newest']);
        $this->assertSame([['r2', 'r1'], ['r1-2', 'r1-1']], $detail());
    }

    /**
     * 원글 정렬이 오름차순이어도 답변 방향은 따로다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=reply_order_06
     *
     * @effects reply_order_06
     */
    #[Test]
    public function 원글_정렬이_오름차순이어도_답변_방향은_따로다(): void
    {
        $this->updateBoardSettings([
            'order_by' => 'created_at',
            'order_direction' => 'ASC',
            'reply_order' => 'newest',
        ]);

        $this->postWithTwoReplies();

        // 원글이 하나뿐이라 원글 정렬과 무관하게 답변만 뒤집힌다
        $this->assertSame(['p1', 'r2', 'r1'], $this->listedTitles());
    }

    /**
     * 화이트리스트 밖 값은 저장 단계에서 막힌다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=reply_order_07
     *
     * @effects reply_order_07
     */
    #[Test]
    public function 화이트리스트_밖_값은_저장_단계에서_막힌다(): void
    {
        // 설정값은 쓰기에서 막는다 — Enum 캐스트가 걸린 컬럼이라 DB 에 들어가면 조회가 깨지기
        // 때문이다(이 모델의 다른 Enum 컬럼과 같은 계약). 그래서 방어선은 저장 단계다.
        $admin = $this->createAdminUser(['sirsoft-board.boards.read', 'sirsoft-board.boards.update']);

        $this->actingAs($admin)
            ->putJson("/api/modules/sirsoft-board/admin/boards/{$this->board->id}", [
                'reply_order' => 'bogus',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reply_order']);

        $this->board->refresh();
        $this->assertSame(ReplyOrder::Oldest, $this->board->reply_order);
    }
}
