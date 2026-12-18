<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Upgrade;

use App\Extension\UpgradeContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use Modules\Sirsoft\Board\Upgrades\Upgrade_1_3_3;

/**
 * 게시판 1.3.3 업그레이드 — 지워진 글·댓글을 가리키는 주인 없는 반응 정리
 */
class Upgrade133Test extends ModuleTestCase
{
    /**
     * 주인 없는 반응만 지우고 살아 있거나 휴지통에 있는 글의 반응은 남긴다. 두 번 돌려도 같다.
     *
     * @scenario case=1_3_3_orphan_reactions
     *
     * @effects orphan_reactions_purged_once
     *
     * @return void 반환값 없음
     */
    public function test_purges_only_orphan_reactions_and_is_idempotent(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $boardId = DB::table('boards')->insertGetId(['slug' => 'up133', 'name' => json_encode(['ko' => '업그레이드']), 'type' => 'basic'] + $now);
        $post = fn (array $extra = []) => DB::table('board_posts')->insertGetId(['board_id' => $boardId, 'title' => '글', 'content' => '본문', 'ip_address' => '127.0.0.1', 'status' => 'published'] + $extra + $now);
        $alive = $post();
        $trashed = $post(['deleted_at' => now()]);
        $comment = DB::table('board_comments')->insertGetId(['board_id' => $boardId, 'post_id' => $alive, 'content' => '댓글', 'ip_address' => '127.0.0.1', 'status' => 'published'] + $now);
        $userId = User::factory()->create()->id;
        $typeId = DB::table('board_reaction_types')->value('id') ?? DB::table('board_reaction_types')->insertGetId(['code' => 'like', 'name' => json_encode(['ko' => '좋아요']), 'is_active' => true] + $now);
        $reaction = fn (string $type, int $target, ?int $board) => DB::table('board_reactions')->insertGetId(['user_id' => $userId, 'target_type' => $type, 'target_id' => $target, 'reaction_type_id' => $typeId, 'board_id' => $board] + $now);
        $kept = [$reaction('post', $alive, $boardId), $reaction('post', $trashed, $boardId), $reaction('comment', $comment, null)];
        $orphans = [$reaction('post', 99999998, null), $reaction('comment', 99999999, null)];

        foreach ([1, 2] as $round) {
            (new Upgrade_1_3_3)->run(new UpgradeContext('1.3.2', '1.3.3', '1.3.3', 'extension-upgrade'));

            $this->assertSame(0, DB::table('board_reactions')->whereIn('id', $orphans)->count(), "{$round}회차");
            $this->assertSame(3, DB::table('board_reactions')->whereIn('id', $kept)->count(), "{$round}회차");
        }
    }
}
