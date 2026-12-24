<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Upgrade;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Extension\Cache\CacheDriverFactory;
use App\Extension\UpgradeContext;
use App\Upgrades\Data\Ext\Modules\SirsoftBoard\V1_3_4\Migrations\AlignSecretInquiryReplies;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;

/**
 * 1.3.4 보정 스텝 — 비밀 상품문의의 공개 답변을 비밀로, 자동 제목이 샌 답변 제목을 기본 제목으로 맞춘다(결함 D3·D4, U11).
 *
 * 대상: 상품문의로 이어진 비밀 원글. 공개 하위 글(휴지통 포함)을 비밀로, 자동 생성 제목이면 원글·답변 제목을 기본값으로.
 * 제외: 상품문의가 아닌 글, 사용자가 직접 쓴 제목. 두 번 돌려도 같다(멱등).
 */
class AlignSecretInquiryRepliesTest extends BoardTestCase
{
    /**
     * 보정 스텝(_bundled 원본)을 실행합니다.
     *
     * @return void 반환값 없음
     */
    private function runStep(): void
    {
        require_once __DIR__.'/../../../upgrades/data/1.3.4/migrations/05_AlignSecretInquiryReplies.php';
        (new AlignSecretInquiryReplies)->run(new UpgradeContext('1.3.3', '1.3.4', '1.3.4', 'extension-upgrade'));
    }

    /**
     * 게시글을 상품문의로 잇습니다.
     *
     * @param  int  $postId  원글 ID
     * @return void 반환값 없음
     */
    private function linkInquiry(int $postId): void
    {
        DB::table('ecommerce_product_inquiries')->insert([
            'product_id' => (int) ProductFactory::new()->create()->id,
            'inquirable_type' => 'Modules\\Sirsoft\\Board\\Models\\Post',
            'inquirable_id' => $postId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * 비밀 문의의 기본 제목을 돌려줍니다.
     *
     * @return string 기본 제목
     */
    private function defaultTitle(): string
    {
        return (string) __('sirsoft-board::messages.inquiry.default_title');
    }

    /**
     * 자동 생성 제목의 비밀 문의 — 원글·답변 제목이 기본값으로 맞춰지고, 공개 답변(휴지통 포함)이 비밀로 바뀐다.
     *
     * @scenario inquiry_state=auto_title_secret
     *
     * @effects secret_inquiry_replies_are_secured_including_trashed, auto_generated_parent_title_reset_to_default, reply_re_titles_realigned_to_default
     *
     * @return void 반환값 없음
     */
    public function test_secret_inquiry_replies_are_secured_and_retitled(): void
    {
        $content = '비밀로 묻고 싶은 민감한 질문 내용입니다 가나다라마바사';
        $autoTitle = mb_substr(strip_tags($content), 0, 50);
        $parent = $this->createTestPost(['is_secret' => true, 'title' => $autoTitle, 'content' => $content]);
        $this->linkInquiry($parent);

        $liveReply = $this->createTestPost(['parent_id' => $parent, 'is_secret' => false, 'title' => 'Re: '.$autoTitle]);
        $trashedReply = $this->createTestPost(['parent_id' => $parent, 'is_secret' => false, 'title' => 'Re: Re: '.$autoTitle, 'deleted_at' => now()]);

        $this->runStep();

        $default = $this->defaultTitle();
        $this->assertSame($default, DB::table('board_posts')->where('id', $parent)->value('title'));
        $this->assertSame('Re: '.$default, DB::table('board_posts')->where('id', $liveReply)->value('title'));
        $this->assertSame('Re: Re: '.$default, DB::table('board_posts')->where('id', $trashedReply)->value('title'));
        $this->assertSame(1, (int) DB::table('board_posts')->where('id', $liveReply)->value('is_secret'));
        $this->assertSame(1, (int) DB::table('board_posts')->where('id', $trashedReply)->value('is_secret'));
    }

    /**
     * 사용자가 직접 쓴 제목은 건드리지 않는다(답변만 비밀로).
     *
     * @scenario inquiry_state=custom_title
     *
     * @effects custom_parent_title_left_untouched, custom_title_inquiry_replies_still_secured
     *
     * @return void 반환값 없음
     */
    public function test_custom_title_is_left_untouched(): void
    {
        $parent = $this->createTestPost(['is_secret' => true, 'title' => '사이즈 문의드립니다', 'content' => '완전히 다른 본문 내용']);
        $this->linkInquiry($parent);
        $reply = $this->createTestPost(['parent_id' => $parent, 'is_secret' => false, 'title' => 'Re: 사이즈 문의드립니다']);

        $this->runStep();

        $this->assertSame('사이즈 문의드립니다', DB::table('board_posts')->where('id', $parent)->value('title'));
        $this->assertSame('Re: 사이즈 문의드립니다', DB::table('board_posts')->where('id', $reply)->value('title'));
        $this->assertSame(1, (int) DB::table('board_posts')->where('id', $reply)->value('is_secret')); // 답변은 비밀로
    }

    /**
     * 상품문의가 아닌 일반 비밀 글은 건드리지 않고, 두 번 돌려도 결과가 같다(멱등).
     *
     * @scenario inquiry_state=non_inquiry
     *
     * @effects non_inquiry_secret_post_untouched, backfill_is_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_non_inquiry_untouched_and_idempotent(): void
    {
        $content = '일반 게시판의 비밀 글 본문입니다 가나다';
        $autoTitle = mb_substr(strip_tags($content), 0, 50);
        $plain = $this->createTestPost(['is_secret' => true, 'title' => $autoTitle, 'content' => $content]);
        $plainReply = $this->createTestPost(['parent_id' => $plain, 'is_secret' => false, 'title' => 'Re: '.$autoTitle]);

        $inquiry = $this->createTestPost(['is_secret' => true, 'title' => $autoTitle, 'content' => $content]);
        $this->linkInquiry($inquiry);
        $inquiryReply = $this->createTestPost(['parent_id' => $inquiry, 'is_secret' => false, 'title' => 'Re: '.$autoTitle]);

        $this->runStep();
        $this->runStep(); // 두 번째

        // 일반 글은 그대로
        $this->assertSame($autoTitle, DB::table('board_posts')->where('id', $plain)->value('title'));
        $this->assertSame(0, (int) DB::table('board_posts')->where('id', $plainReply)->value('is_secret'));
        // 문의는 한 번 보정된 결과가 두 번째에도 유지(멱등)
        $this->assertSame($this->defaultTitle(), DB::table('board_posts')->where('id', $inquiry)->value('title'));
        $this->assertSame('Re: '.$this->defaultTitle(), DB::table('board_posts')->where('id', $inquiryReply)->value('title'));
        $this->assertSame(1, (int) DB::table('board_posts')->where('id', $inquiryReply)->value('is_secret'));
    }

    /**
     * 답변의 답변(손자 글)까지 비밀이 되고 옛 제목도 바뀐다. 정정은 수정 시각을 바꾸지 않고, 끝에 게시판 캐시를 비운다.
     *
     * @scenario inquiry_state=auto_title_secret
     *
     * @effects nested_replies_are_secured_and_retitled, backfill_keeps_updated_at, backfill_flushes_board_cache
     *
     * @return void 반환값 없음
     */
    public function test_nested_replies_are_fixed_and_cache_is_flushed(): void
    {
        $content = '손자 답변까지 숨겨야 하는 민감한 질문입니다';
        $at = '2026-01-02 03:04:05';
        $parent = $this->createTestPost(['is_secret' => true, 'title' => $content, 'content' => $content, 'updated_at' => $at]);
        $this->linkInquiry($parent);
        $child = $this->createTestPost(['parent_id' => $parent, 'is_secret' => true, 'title' => 'Re: '.$content, 'updated_at' => $at]);
        $grand = $this->createTestPost(['parent_id' => $child, 'is_secret' => false, 'title' => 'Re: Re: '.$content, 'updated_at' => $at]);
        $cache = CacheDriverFactory::extension('module', 'sirsoft-board');
        $cache->remember('issue1042-align', fn () => 'old', 600, ['board-posts']);

        $this->runStep();

        $rows = DB::table('board_posts')->whereIn('id', [$parent, $child, $grand])->orderBy('id')->get(['title', 'is_secret', 'updated_at']);
        $default = $this->defaultTitle();
        $this->assertSame([$default, 'Re: '.$default, 'Re: Re: '.$default], $rows->pluck('title')->all());
        $this->assertSame([1, 1, 1], $rows->pluck('is_secret')->map(fn ($v): int => (int) $v)->all());
        $this->assertSame([$at, $at, $at], $rows->pluck('updated_at')->map(fn ($v): string => (string) $v)->all());
        $this->assertNull($cache->get('issue1042-align'));
    }

    /**
     * 공개 문의는 제목과 답변이 모두 그대로다.
     *
     * @scenario inquiry_state=public_inquiry
     *
     * @effects public_inquiry_untouched
     *
     * @return void 반환값 없음
     */
    public function test_public_inquiry_is_untouched(): void
    {
        $content = '공개로 묻는 배송 질문입니다';
        $parent = $this->createTestPost(['is_secret' => false, 'title' => $content, 'content' => $content]);
        $this->linkInquiry($parent);
        $reply = $this->createTestPost(['parent_id' => $parent, 'is_secret' => false, 'title' => 'Re: '.$content]);

        $this->runStep();

        $rows = DB::table('board_posts')->whereIn('id', [$parent, $reply])->orderBy('id')->get(['title', 'is_secret']);
        $this->assertSame([$content, 'Re: '.$content], $rows->pluck('title')->all());
        $this->assertSame([0, 0], $rows->pluck('is_secret')->map(fn ($v): int => (int) $v)->all());
    }

    /**
     * 이커머스 모듈이 없는(문의 표가 없는) 사이트에서는 아무것도 하지 않고 끝난다.
     *
     * @scenario inquiry_state=no_inquiry_table
     *
     * @effects skipped_without_inquiry_table
     *
     * @return void 반환값 없음
     */
    public function test_step_is_skipped_without_inquiry_table(): void
    {
        $parent = $this->createTestPost(['is_secret' => true, 'title' => '문의 표 없음', 'content' => '문의 표 없음']);
        $reply = $this->createTestPost(['parent_id' => $parent, 'is_secret' => false, 'title' => 'Re: 문의 표 없음']);
        Schema::shouldReceive('hasTable')->andReturnUsing(fn (string $table): bool => $table !== 'ecommerce_product_inquiries');

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $this->runStep();

        $this->assertSame(0, $queries);
        $this->assertSame(0, (int) DB::table('board_posts')->where('id', $reply)->value('is_secret'));
    }
}
