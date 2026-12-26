<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Upgrade;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Extension\UpgradeContext;
use App\Models\User;
use App\Upgrades\Data\Ext\Modules\SirsoftBoard\V1_3_3\Migrations\FillInquiryReplyAuthors;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;

/**
 * 1.3.3 보정 스텝 — 작성자 없이 저장된 상품문의 답변의 글쓴이를 활동 기록의 답변 등록 회원으로 채운다.
 */
class FillInquiryReplyAuthorsTest extends BoardTestCase
{
    /**
     * 보정 스텝(_bundled 원본)을 실행합니다.
     *
     * @return void 반환값 없음
     */
    private function runStep(): void
    {
        require_once __DIR__.'/../../../upgrades/data/1.3.3/migrations/07_FillInquiryReplyAuthors.php';
        (new FillInquiryReplyAuthors)->run(new UpgradeContext('1.3.2', '1.3.3', '1.3.3', 'extension-upgrade'));
    }

    /**
     * 문의 원글과 작성자가 빈 답변을 만듭니다.
     *
     * @param  bool  $inquiry  상품문의로 이을지
     * @param  array<string, mixed>  $reply  답변 칸
     * @return int 답변 글 번호
     */
    private function reply(bool $inquiry = true, array $reply = []): int
    {
        $parent = $this->createTestPost(['title' => '문의']);
        if ($inquiry) {
            DB::table('ecommerce_product_inquiries')->insert([
                'product_id' => (int) ProductFactory::new()->create()->id,
                'inquirable_type' => 'Modules\\Sirsoft\\Board\\Models\\Post',
                'inquirable_id' => $parent,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $this->createTestPost($reply + ['parent_id' => $parent, 'user_id' => null, 'author_name' => null, 'title' => 'Re: 문의']);
    }

    /**
     * 글 등록 활동 기록을 남깁니다.
     *
     * @param  int  $postId  글 번호
     * @param  int|null  $userId  등록한 회원
     * @param  string  $action  활동 종류
     * @return void 반환값 없음
     */
    private function log(int $postId, ?int $userId, string $action = 'post.create'): void
    {
        DB::table('activity_logs')->insert([
            'log_type' => 'admin', 'loggable_type' => 'Modules\\Sirsoft\\Board\\Models\\Post', 'loggable_id' => $postId,
            'user_id' => $userId, 'action' => $action, 'created_at' => now(),
        ]);
    }

    /**
     * 글의 작성자 번호를 읽습니다.
     *
     * @param  int  $postId  글 번호
     * @return int|null 작성자 번호
     */
    private function authorOf(int $postId): ?int
    {
        $value = DB::table('board_posts')->where('id', $postId)->value('user_id');

        return $value === null ? null : (int) $value;
    }

    /**
     * 등록 기록이 있는 답변(휴지통 포함)만 채우고 수정 시각은 바꾸지 않으며, 두 번 돌려도 같다.
     *
     * @scenario reply_state=logged
     *
     * @effects inquiry_reply_author_filled_from_activity_log, inquiry_reply_author_fill_is_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_fills_author_from_activity_log(): void
    {
        $staff = User::factory()->create();
        $editor = User::factory()->create();
        $live = $this->reply();
        $trashed = $this->reply(reply: ['deleted_at' => now()]);
        $this->log($live, $staff->id);
        $this->log($live, $editor->id, 'post.update');
        $this->log($trashed, $staff->id);
        DB::table('board_posts')->where('id', $live)->update(['updated_at' => '2026-01-02 03:04:05']);

        foreach ([1, 2] as $ignored) {
            $this->runStep();
        }

        $this->assertSame($staff->id, $this->authorOf($live));
        $this->assertSame($staff->id, $this->authorOf($trashed));
        $this->assertSame('2026-01-02 03:04:05', (string) DB::table('board_posts')->where('id', $live)->value('updated_at'));
    }

    /**
     * 기록이 없거나 회원이 사라졌거나 이름이 있는 글, 문의가 아닌 글, 이미 작성자가 있는 답변은 그대로 둔다.
     *
     * @scenario reply_state=unknown
     *
     * @effects unidentified_inquiry_reply_left_untouched
     *
     * @return void 반환값 없음
     */
    public function test_leaves_unidentified_replies(): void
    {
        $staff = User::factory()->create();
        $owner = User::factory()->create();
        $noLog = $this->reply();
        $gone = $this->reply();
        $named = $this->reply(reply: ['author_name' => '손님']);
        $plain = $this->reply(inquiry: false);
        $owned = $this->reply(reply: ['user_id' => $owner->id]);
        $this->log($gone, null); // 회원이 지워지면 기록의 회원 칸도 빈다
        foreach ([$named, $plain, $owned] as $id) {
            $this->log($id, $staff->id);
        }

        $this->runStep();

        foreach ([$noLog, $gone, $named, $plain] as $id) {
            $this->assertNull($this->authorOf($id));
        }
        $this->assertSame($owner->id, $this->authorOf($owned));
    }
}
