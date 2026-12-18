<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Board;

require_once __DIR__.'/../../ModuleTestCase.php';

use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostRelocation;
use PHPUnit\Framework\Attributes\Group;

/**
 * 글 보기의 이동·복사 기록 — 설정을 켠 게시판에서만 방문자에게 보이고 관리 권한자에게는 늘 보인다
 */
#[Group('board')]
class PostRelocationHistoryTest extends BoardTestCase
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
        $this->grantGuestReadOn($this->target->slug);
    }

    /**
     * 글 보기 응답의 기록을 읽습니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  bool  $manager  관리 권한자로 볼지 여부 (아니면 비회원)
     * @return array<int, array<string, mixed>> 기록 목록
     */
    private function history(string $slug, int $id, bool $manager = false): array
    {
        $this->app['auth']->forgetGuards();
        if ($manager) {
            return $this->actingAs($this->mover)->getJson("/api/modules/sirsoft-board/admin/board/{$slug}/posts/{$id}")->assertOk()->json('data.relocation_history');
        }

        return $this->getJson("/api/modules/sirsoft-board/boards/{$slug}/posts/{$id}")->assertOk()->json('data.relocation_history');
    }

    /**
     * 이동한 글의 기록이 설정과 권한에 따라 보인다.
     *
     * @scenario case=history_visibility
     *
     * @effects relocation_history_follows_board_setting
     *
     * @return void 반환값 없음
     */
    public function test_moved_post_history_visibility(): void
    {
        $id = $this->createTestPost();
        $this->relocate('move', [$id])->assertOk();

        $this->assertSame([], $this->history($this->target->slug, $id), '기본은 꺼짐이라 방문자에게 보이지 않는다');
        $managerView = $this->history($this->target->slug, $id, true);
        $this->assertCount(1, $managerView);

        $this->target->update(['show_relocation_history' => true]);
        $row = $this->history($this->target->slug, $id)[0];
        $this->assertSame(['move', $this->board->getLocalizedName('ko'), $this->board->slug], [$row['action'], $row['from_board_name'], $row['from_board_slug']]);
        $this->assertNotSame('', $row['actor_name']);
        $this->assertNotEmpty($row['created_at']);
    }

    /**
     * 복사본에는 「복사됨」이 남고 원본에는 아무 표시도 생기지 않는다. 여러 번이면 최신이 앞이다.
     *
     * @scenario case=history_of_copy
     *
     * @effects relocation_history_marks_copies_only
     *
     * @return void 반환값 없음
     */
    public function test_copy_marks_only_the_copy_and_orders_latest_first(): void
    {
        $id = $this->createTestPost();
        $this->relocate('copy', [$id])->assertOk();
        $copyId = (int) DB::table('board_posts')->where('board_id', $this->target->id)->value('id');

        $this->assertSame(['copy'], array_column($this->history($this->target->slug, $copyId, true), 'action'));
        $this->assertSame([], $this->history($this->board->slug, $id, true));

        $this->actingAs($this->mover)->postJson("/api/modules/sirsoft-board/admin/board/{$this->target->slug}/posts/relocate", [
            'action' => 'move', 'ids' => [$copyId], 'targets' => [['board_id' => $this->board->id]],
        ])->assertOk();
        $this->assertSame(['move', 'copy'], array_column($this->history($this->board->slug, $copyId, true), 'action'));
    }
}
