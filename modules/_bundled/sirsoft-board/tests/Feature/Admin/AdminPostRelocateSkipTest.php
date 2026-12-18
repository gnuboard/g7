<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Admin;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Extension\HookManager;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostRelocation;
use PHPUnit\Framework\Attributes\Group;

/**
 * 글 이동·복사에서 건너뛰는 글과 사유
 */
#[Group('board')]
class AdminPostRelocateSkipTest extends BoardTestCase
{
    use BuildsPostRelocation;

    /**
     * 비밀글을 쓰지 않는 대상 게시판을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareRelocation(['secret_mode' => 'disabled']);
    }

    /**
     * 없는 글·답변글만·비밀글·막힌 글을 사유와 함께 건너뛰고, 처리한 글과 합치면 고른 글 수가 된다.
     *
     * @scenario case=skip_reasons
     *
     * @effects relocate_skips_with_reason, relocate_counts_add_up
     *
     * @return void 반환값 없음
     */
    public function test_skips_carry_reason_and_counts_add_up(): void
    {
        $parent = $this->createTestPost(['title' => '고르지 않은 원글']);
        $reply = $this->createTestPost(['title' => '답변만', 'parent_id' => $parent, 'depth' => 1]);
        $secret = $this->createTestPost(['title' => '비밀', 'is_secret' => true]);
        $blocked = $this->createTestPost(['title' => '막힌 글']);
        $fine = $this->createTestPost(['title' => '정상']);
        HookManager::addFilter('sirsoft-board.post.filter_relocate_block_reason',
            fn ($reason, $post, $action, $source, $target) => $post->id === $blocked ? ['code' => 'x', 'label' => "막음 {$action} {$source->slug} {$target->slug}"] : $reason, 10);

        $ids = [99999999, $reply, $secret, $blocked, $fine];
        $result = $this->relocate('move', $ids)->assertOk()->json('data.targets.0');

        $this->assertSame([$fine], $result['affected_ids']);
        $this->assertSame([
            [99999999, 'not_found', null], [$reply, 'reply_only', '답변만'], [$secret, 'secret_not_allowed', '비밀'], [$blocked, 'blocked', '막힌 글'],
        ], array_map(fn ($skip) => [$skip['id'], $skip['reason'], $skip['title']], $result['skipped']));
        $this->assertSame("막음 move {$this->board->slug} {$this->target->slug}", $result['skipped'][3]['reason_label']);
        $this->assertSame('대상 게시판이 비밀글을 쓰지 않음', $result['skipped'][2]['reason_label']);
        $this->assertSame(count($ids), $result['affected_count'] + count($result['bundled_ids']) + count($result['skipped']));
        $this->assertSame($this->board->id, (int) DB::table('board_posts')->where('id', $secret)->value('board_id'));
    }

    /**
     * 공개 원글에 비밀 답변이 달려 있으면 묶음 전체를 건너뛴다 (비밀 답변만 새지 않게).
     *
     * @scenario case=secret_reply_in_bundle
     *
     * @effects relocate_skips_with_reason
     *
     * @return void 반환값 없음
     */
    public function test_secret_reply_blocks_the_whole_bundle(): void
    {
        $root = $this->createTestPost();
        $this->createTestPost(['parent_id' => $root, 'depth' => 1, 'is_secret' => true]);

        $this->relocate('move', [$root])->assertOk()->assertJsonPath('data.targets.0.skipped.0.reason', 'secret_not_allowed');
    }

    /**
     * 원글과 그 답변글을 함께 고르면 한 번만 처리하고 답변글은 묶음에 들어간다.
     *
     * @scenario case=root_and_reply_selected
     *
     * @effects relocate_counts_add_up
     *
     * @return void 반환값 없음
     */
    public function test_selecting_root_and_reply_processes_once(): void
    {
        $root = $this->createTestPost();
        $reply = $this->createTestPost(['parent_id' => $root, 'depth' => 1]);

        $this->relocate('copy', [$reply, $root])->assertOk()
            ->assertJsonPath('data.targets.0.affected_ids', [$root])
            ->assertJsonPath('data.targets.0.bundled_ids', [$reply])
            ->assertJsonPath('data.targets.0.skipped', []);
        $this->assertSame(2, DB::table('board_posts')->where('board_id', $this->target->id)->count());
    }

    /**
     * 삭제된 글은 복사에서 건너뛰고, 이동은 삭제 상태 그대로 옮긴다.
     *
     * @scenario case=deleted_post
     *
     * @effects relocate_skips_with_reason
     *
     * @return void 반환값 없음
     */
    public function test_deleted_post_is_skipped_on_copy_but_moved_as_deleted(): void
    {
        $id = $this->createTestPost(['status' => 'deleted', 'deleted_at' => now()]);

        $this->relocate('copy', [$id])->assertOk()->assertJsonPath('data.targets.0.skipped.0.reason', 'deleted');
        $this->assertSame(0, DB::table('board_posts')->where('board_id', $this->target->id)->count());

        $this->relocate('move', [$id])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);
        $row = DB::table('board_posts')->where('id', $id)->first();
        $this->assertSame([$this->target->id, 'deleted'], [(int) $row->board_id, $row->status]);
        $this->assertNotNull($row->deleted_at);
    }
}
