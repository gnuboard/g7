<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature;

use App\Extension\HookListenerRegistrar;
use App\Extension\HookManager;
use Illuminate\Support\Str;
use Modules\Sirsoft\Board\Listeners\EcommerceInquiryHookListener;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Services\PostService;
use Modules\Sirsoft\Ecommerce\Listeners\ProductInquiryBoardListener;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductInquiry;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\ProductInquiryService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 상품 문의의 비밀 여부를 바꾸면 답변이 함께 바뀌는지 — 상품 문의 화면과 게시판 글 수정 화면 두 경로.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/inquiry-secret-sync.yaml
 */
class ProductInquirySecretSyncTest extends ModuleTestCase
{
    /**
     * 게시판 모듈을 함께 띄운다 — 문의 글은 게시판이 가진다.
     *
     * @var array<int, string>
     */
    protected array $requiredExtensions = [
        'modules/sirsoft-board',
    ];

    private Board $board;

    private ProductInquiry $inquiry;

    private Post $reply;

    /**
     * 공개 문의와 답변을 만들고 두 모듈의 리스너를 실제 등록 경로로 붙입니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $slug = 'inq-sync-'.Str::lower(Str::random(4));
        $this->board = Board::create(['slug' => $slug, 'name' => ['ko' => '문의', 'en' => 'Inquiry'], 'is_active' => true, 'secret_mode' => 'enabled']);
        app(EcommerceSettingsService::class)->setSetting('inquiry.board_slug', $slug);

        HookListenerRegistrar::register(EcommerceInquiryHookListener::class, 'sirsoft-board');
        HookListenerRegistrar::register(ProductInquiryBoardListener::class, 'sirsoft-ecommerce');

        $question = $this->makePost(['title' => '문의 내용입니다', 'content' => '문의 내용입니다']);
        $this->reply = $this->makePost(['title' => 'Re: 문의 내용입니다', 'content' => '답변', 'parent_id' => $question->id, 'depth' => 1]);
        $this->inquiry = ProductInquiry::factory()->create([
            'product_id' => Product::factory()->create()->id, 'inquirable_type' => Post::class, 'inquirable_id' => $question->id,
        ]);
    }

    /**
     * 시험 게시판에 글을 만듭니다.
     *
     * @param  array<string, mixed>  $attributes  글 속성
     * @return Post 글
     */
    private function makePost(array $attributes): Post
    {
        return Post::create($attributes + ['board_id' => $this->board->id, 'content_mode' => 'text', 'status' => 'published', 'is_secret' => false]);
    }

    /**
     * 상품 문의 화면과 게시판 글 수정 화면 어느 쪽에서 바꿔도 답변이 문의를 따라간다.
     *
     * @scenario case=reply_follows_inquiry_both_paths
     *
     * @effects reply_follows_inquiry_both_paths
     *
     * @return void 반환값 없음
     */
    public function test_reply_follows_inquiry_on_both_paths(): void
    {
        $id = (int) $this->inquiry->inquirable_id;
        $paths = [
            fn (bool $secret) => app(ProductInquiryService::class)->updateInquiry($this->inquiry->id, ['content' => '문의 내용입니다', 'is_secret' => $secret]),
            fn (bool $secret) => app(PostService::class)->updatePost($this->board->slug, $id, ['content' => '문의 내용입니다', 'is_secret' => $secret]),
        ];

        foreach ($paths as $update) {
            Post::whereKey($id)->update(['title' => '문의 내용입니다']);
            Post::whereKey($this->reply->id)->update(['title' => 'Re: 문의 내용입니다']);

            $update(true);
            $this->assertTrue($this->reply->fresh()->is_secret);
            $this->assertStringNotContainsString('문의 내용입니다', Post::find($id)->title);
            $this->assertStringNotContainsString('문의 내용입니다', $this->reply->fresh()->title);

            $update(false);
            $this->assertFalse($this->reply->fresh()->is_secret);
        }
    }

    /**
     * 「항상 비밀글」 게시판의 비밀 문의는 관리자 글 수정으로 공개를 보내도 문의와 답변이 모두 비밀로 남는다.
     *
     * @scenario case=always_secret_board_stays_secret
     *
     * @effects always_secret_board_stays_secret
     *
     * @return void 반환값 없음
     */
    public function test_always_secret_board_keeps_inquiry_and_reply_secret(): void
    {
        $id = (int) $this->inquiry->inquirable_id;
        $this->board->update(['secret_mode' => 'always']);
        Post::whereKey([$id, $this->reply->id])->update(['is_secret' => true]);

        app(PostService::class)->updatePost($this->board->slug, $id, ['content' => '고친 내용', 'is_secret' => false]);

        $this->assertSame('고친 내용', Post::find($id)->content);
        $this->assertTrue(Post::find($id)->is_secret);
        $this->assertTrue($this->reply->fresh()->is_secret);
    }

    /**
     * 답변을 맞추지 못하면 문의 수정도 되돌아간다.
     *
     * @scenario case=inquiry_update_rolled_back
     *
     * @effects inquiry_update_rolled_back
     *
     * @return void 반환값 없음
     */
    public function test_inquiry_update_is_rolled_back_when_sync_fails(): void
    {
        HookManager::addFilter('sirsoft-ecommerce.inquiry.sync_secret', fn () => throw new \RuntimeException('sync failed'), 99);

        try {
            app(ProductInquiryService::class)->updateInquiry($this->inquiry->id, ['content' => '바꾼 내용', 'is_secret' => true]);
            $this->fail('실패가 올라와야 한다');
        } catch (\RuntimeException) {
            $question = Post::find($this->inquiry->inquirable_id);
            $this->assertFalse($question->is_secret);
            $this->assertSame('문의 내용입니다', $question->content);
            $this->assertFalse($this->reply->fresh()->is_secret);
        }
    }
}
