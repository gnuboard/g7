<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Board;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostRelocation;
use PHPUnit\Framework\Attributes\Group;

/**
 * 옮겨진 글의 옛 주소가 새 위치를 알려 준다
 */
#[Group('board')]
class PostRelocationRedirectTest extends BoardTestCase
{
    use BuildsPostRelocation;

    /**
     * 두 게시판을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareRelocation();
    }

    /**
     * 비회원으로 옛 주소의 글을 조회합니다.
     *
     * @param  int  $id  게시글 ID
     * @return TestResponse 응답
     */
    private function visitOld(int $id): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$id}");
    }

    /**
     * 옛 주소는 404 와 함께 새 주소를 주고, 답변글의 옛 주소도 같다. 관리자 화면은 관리자 글 주소를 준다.
     *
     * @scenario case=moved_once
     *
     * @effects old_address_points_to_current_board
     *
     * @return void 반환값 없음
     */
    public function test_old_address_returns_new_location(): void
    {
        $root = $this->createTestPost();
        $reply = $this->createTestPost(['parent_id' => $root, 'depth' => 1]);
        $this->grantGuestReadOn($this->target->slug);
        $this->relocate('move', [$root])->assertOk();

        foreach ([$root, $reply] as $id) {
            $this->visitOld($id)->assertNotFound()->assertJsonPath('errors.redirect_to', "/board/{$this->target->slug}/{$id}");
        }
        $this->actingAs($this->mover)->getJson("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts/{$root}")
            ->assertNotFound()->assertJsonPath('errors.redirect_to', "/admin/board/{$this->target->slug}/post/{$root}");
        $this->visitOld(99999999)->assertNotFound()->assertJsonMissingPath('errors.redirect_to');
    }

    /**
     * 두 번 옮긴 글은 첫 주소에서도 지금 게시판으로 바로 간다.
     *
     * @scenario case=moved_twice
     *
     * @effects old_address_points_to_current_board
     *
     * @return void 반환값 없음
     */
    public function test_twice_moved_post_goes_to_the_current_board(): void
    {
        $id = $this->createTestPost();
        $last = $this->relocationBoard($this->board->slug.'-last');
        $user = $this->createAdminUser(["sirsoft-board.{$last->slug}.admin.manage"]);
        $this->grantGuestReadOn($last->slug);
        $this->relocate('move', [$id])->assertOk();
        $this->actingAs($user)->postJson("/api/modules/sirsoft-board/admin/board/{$this->target->slug}/posts/relocate", [
            'action' => 'move', 'ids' => [$id], 'targets' => [['board_id' => $last->id]],
        ])->assertOk();

        $this->visitOld($id)->assertNotFound()->assertJsonPath('errors.redirect_to', "/board/{$last->slug}/{$id}");
    }

    /**
     * 새 게시판을 읽을 수 없으면 새 주소도 게시판 이름도 응답에 없다.
     *
     * @scenario case=unreadable_board
     *
     * @effects old_address_hides_unreadable_board
     *
     * @return void 반환값 없음
     */
    public function test_unreadable_board_is_not_revealed(): void
    {
        $id = $this->createTestPost();
        $this->relocate('move', [$id])->assertOk();

        $response = $this->visitOld($id)->assertNotFound();
        $this->assertStringNotContainsString($this->target->slug, $response->getContent());

        // 1.3.3 — 새 게시판의 목록 보기만 있는 비회원에게도 넘기지 않는다(「분리 뒤 = 읽기」)
        $guest = Role::where('identifier', 'guest')->firstOrFail();
        $list = Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$this->target->slug}.posts.list"],
            ['name' => ['ko' => 'posts.list', 'en' => 'posts.list'], 'type' => 'user']
        );
        $guest->permissions()->syncWithoutDetaching([$list->id]);
        $this->resetPermissionMiddlewareCache();

        $listOnly = $this->visitOld($id)->assertNotFound()->assertJsonMissingPath('errors.redirect_to');
        $this->assertStringNotContainsString($this->target->slug, $listOnly->getContent());

        // 대조 — 글 읽기까지 주면 넘긴다(위 단언이 권한 아닌 다른 이유로 통과하지 않음을 보인다)
        $this->grantGuestReadOn($this->target->slug);
        $this->visitOld($id)->assertNotFound()->assertJsonPath('errors.redirect_to', "/board/{$this->target->slug}/{$id}");
    }

    /**
     * 옮긴 뒤 삭제·블라인드된 글과 비활성 게시판의 글은 넘기지 않고, 복사도 넘김을 만들지 않는다.
     *
     * @scenario case=gone_or_copied
     *
     * @effects old_address_of_gone_post_stays_404
     *
     * @return void 반환값 없음
     */
    public function test_gone_or_copied_posts_do_not_redirect(): void
    {
        $this->grantGuestReadOn($this->target->slug);
        $id = $this->createTestPost();
        $copied = $this->createTestPost();
        $this->relocate('copy', [$copied])->assertOk();
        $this->relocate('move', [$id])->assertOk();
        DB::table('board_posts')->where('id', $copied)->update(['deleted_at' => now(), 'status' => 'deleted']);
        $this->visitOld($copied)->assertNotFound()->assertJsonMissingPath('errors.redirect_to');

        foreach ([['status' => 'blinded'], ['status' => 'deleted', 'deleted_at' => now()]] as $state) {
            DB::table('board_posts')->where('id', $id)->update($state);
            $this->visitOld($id)->assertNotFound()->assertJsonMissingPath('errors.redirect_to');
        }
        DB::table('board_posts')->where('id', $id)->update(['status' => 'published', 'deleted_at' => null]);
        $this->visitOld($id)->assertJsonPath('errors.redirect_to', "/board/{$this->target->slug}/{$id}");
        $this->target->update(['is_active' => false]);
        $this->visitOld($id)->assertNotFound()->assertJsonMissingPath('errors.redirect_to');
    }
}
