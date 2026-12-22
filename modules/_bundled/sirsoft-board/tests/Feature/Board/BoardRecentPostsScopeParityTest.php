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
 * 게시판 최근글이 읽기 범위를 거는지 검증합니다 (전수조사 ⑤).
 *
 * 예전에는 슬러그로 부르는 판본과 ID 로 부르는 판본이 따로 있었고 슬러그 쪽에만 범위가 빠져 있었다. 슬러그 판본은 부르는
 * 곳이 없어 1.3.4 에서 지웠고, 남은 ID 판본이 「본인만」(self) 범위에서 **내 글만** 돌려주는지 본다.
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

        $role = Role::create([
            'identifier' => 'parity-self-'.uniqid(),
            'name' => ['ko' => '본인만 읽기', 'en' => 'Self read'],
        ]);

        // 1.3.4 — 최근글은 제목만 싣는 행이라 목록 보기(posts.list) 범위를 따른다. 업그레이드는 posts.read 의 범위를
        // posts.list 로 그대로 옮기므로, 픽스처도 같은 「본인만」 범위를 두 키에 준다.
        foreach (['posts.list' => '목록 보기', 'posts.read' => '글 읽기'] as $key => $label) {
            $permission = Permission::firstOrCreate(
                ['identifier' => "sirsoft-board.{$this->board->slug}.{$key}"],
                ['name' => ['ko' => $label, 'en' => $key], 'type' => 'user']
            );
            // 스코프는 권한 메타(`owner_key`)로 「무엇이 본인 것인가」를 정한다 — 글은 `user_id` 다.
            $permission->forceFill(['resource_route_key' => 'post', 'owner_key' => 'user_id'])->save();
            $role->permissions()->attach($permission->id, ['scope_type' => 'self', 'granted_at' => now()]);
        }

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

    // @scenario surface=board_recent_posts, access=allowed
    /**
     * 「본인만」 범위에서는 게시판 최근글이 내 글만 싣는다.
     *
     * @scenario surface=board_recent_posts, access=denied
     *
     * @effects board_recent_posts_follow_self_scope
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function recent_posts_apply_the_self_scope(): void
    {
        $this->actingAs($this->selfScopedViewer);
        request()->setUserResolver(fn () => $this->selfScopedViewer);

        $ids = array_column(app(BoardRepositoryInterface::class)->getBoardRecentPostsById($this->board->id, 20), 'id');

        $this->assertContains($this->ownPostId, $ids, '내 글은 있어야 한다(대조군).');
        $this->assertNotContains($this->otherPostId, $ids, '「본인만」 범위에서 남의 글이 섞이면 안 된다.');
    }
}
