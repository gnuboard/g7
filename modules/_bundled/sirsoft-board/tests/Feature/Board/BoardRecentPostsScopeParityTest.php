<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Board;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 게시판 최근글 쌍둥이 메서드가 같은 읽기 스코프를 거는지 검증합니다 (전수조사 ⑤).
 *
 * 수정 전 결함: `BoardRepository::getBoardRecentPosts($slug, …)` 에는 읽기 스코프 적용이 빠져 있고
 * 짝인 `getBoardRecentPostsById($boardId, …)` 에만 있었다. 지금은 현장 호출부가 slug 판본을 쓰지
 * 않아 사용자에게 보이는 결함이 없지만, 다음 코드가 그 쪽을 집으면 스코프가 **조용히** 빠진다 —
 * 같은 일을 하는 메서드가 서로 다른 판정을 들고 있는 것 자체가 결함이다.
 *
 * 「본인만」(self) 범위로 준 읽기 권한에서는 두 판본 모두 **내 글만** 돌려주어야 한다.
 */
class BoardRecentPostsScopeParityTest extends ModuleTestCase
{
    /**
     * 대상 게시판
     */
    private Board $board;

    /**
     * 「본인만」 범위로 읽기 권한을 받은 열람자
     */
    private User $selfScopedViewer;

    /**
     * 열람자가 쓴 글 ID
     */
    private int $ownPostId;

    /**
     * 남이 쓴 글 ID (스코프 밖)
     */
    private int $otherPostId;

    /**
     * 시험 환경 — 게시판 1개, 내 글 1건과 남의 글 1건, 「본인만」 범위 읽기 권한.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->board = Board::factory()->create(['is_active' => true, 'slug' => 'parity-'.uniqid()]);

        $permission = Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$this->board->slug}.posts.read"],
            ['name' => ['ko' => '글 조회', 'en' => 'Read posts'], 'type' => 'user']
        );
        // 스코프는 권한 메타(`owner_key`)로 「무엇이 본인 것인가」를 정한다 — 글은 `user_id` 다.
        $permission->forceFill(['resource_route_key' => 'post', 'owner_key' => 'user_id'])->save();

        $role = Role::create([
            'identifier' => 'parity-self-'.uniqid(),
            'name' => ['ko' => '본인만 읽기', 'en' => 'Self read'],
        ]);
        $role->permissions()->attach($permission->id, ['scope_type' => 'self', 'granted_at' => now()]);

        $this->selfScopedViewer = User::factory()->create();
        $this->selfScopedViewer->roles()->attach($role->id);

        $this->ownPostId = $this->makePost('[스코프] 내 글', $this->selfScopedViewer->id);
        $this->otherPostId = $this->makePost('[스코프] 남의 글', $this->createUser()->id);
    }

    /**
     * 글을 만듭니다.
     *
     * @param  string  $title  제목
     * @param  int  $authorId  작성자 회원 ID
     * @return int 생성된 글 ID
     */
    private function makePost(string $title, int $authorId): int
    {
        return Post::create([
            'board_id' => $this->board->id,
            'title' => $title,
            'content' => '본문',
            'content_mode' => 'text',
            'user_id' => $authorId,
            'author_name' => '회원',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ])->id;
    }

    /**
     * 두 판본이 같은 글 ID 집합을 돌려줍니다.
     *
     * @scenario surface=board_recent_posts, access=allowed
     *
     * @effects board_recent_posts_slug_and_id_variants_match
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function slug_and_id_variants_return_the_same_posts(): void
    {
        $this->actingAs($this->selfScopedViewer);
        request()->setUserResolver(fn () => $this->selfScopedViewer);

        $repository = app(BoardRepositoryInterface::class);

        $bySlug = array_column($repository->getBoardRecentPosts($this->board->slug, 20), 'id');
        $byId = array_column($repository->getBoardRecentPostsById($this->board->id, 20), 'id');

        sort($bySlug);
        sort($byId);

        $this->assertSame($byId, $bySlug, 'slug 판본과 id 판본은 같은 결과를 돌려주어야 한다.');
    }

    /**
     * 「본인만」 범위에서는 두 판본 모두 남의 글을 빼야 합니다.
     *
     * @scenario surface=board_recent_posts, access=denied
     *
     * @effects board_recent_posts_slug_and_id_variants_match
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function both_variants_apply_the_self_read_scope(): void
    {
        $this->actingAs($this->selfScopedViewer);
        request()->setUserResolver(fn () => $this->selfScopedViewer);

        $repository = app(BoardRepositoryInterface::class);

        $bySlug = array_column($repository->getBoardRecentPosts($this->board->slug, 20), 'id');
        $byId = array_column($repository->getBoardRecentPostsById($this->board->id, 20), 'id');

        $this->assertContains($this->ownPostId, $bySlug, '내 글은 slug 판본에 있어야 한다(대조군).');
        $this->assertContains($this->ownPostId, $byId, '내 글은 id 판본에 있어야 한다(대조군).');
        $this->assertNotContains($this->otherPostId, $bySlug, '「본인만」 범위에서 남의 글이 slug 판본에 섞이면 안 된다.');
        $this->assertNotContains($this->otherPostId, $byId, '「본인만」 범위에서 남의 글이 id 판본에 섞이면 안 된다.');
    }
}
