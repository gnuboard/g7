<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Ecommerce;

use App\Extension\HookManager;
use App\Models\Permission;
use App\Models\User;
use Mockery;
use Modules\Sirsoft\Board\Database\Seeders\Sample\BoardSampleSeeder;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Support\ProductInquiryBoardDefinition;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 이커머스가 상품 문의 게시판을 요청하는 필터 훅(sirsoft-ecommerce.inquiry.ensure_board)의 응답
 *
 * @scenario-manifest tests/scenarios/ecommerce-inquiry-board.yaml
 */
class EnsureInquiryBoardHookTest extends ModuleTestCase
{
    private const HOOK = 'sirsoft-ecommerce.inquiry.ensure_board';

    /**
     * 테스트용 주소 이름의 게시판이 없는 상태에서 시작합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertNull(Board::where('slug', 'product-inquiry')->first(), '이 테스트는 상품 문의 게시판이 없는 DB 를 전제한다');
    }

    /**
     * 없으면 정의대로 만들고, 다시 물으면 새로 만들지 않고 같은 주소 이름으로 답한다.
     *
     * @scenario case=missing
     *
     * @effects inquiry_board_created_from_definition, inquiry_board_not_duplicated
     *
     * @return void 반환값 없음
     */
    public function test_creates_board_once_from_definition(): void
    {
        $super = User::factory()->create(['is_super' => true]);
        $this->assertSame('product-inquiry', HookManager::applyFilters(self::HOOK, null, ['slug' => 'product-inquiry']));
        $this->assertSame('product-inquiry', HookManager::applyFilters(self::HOOK, null, ['slug' => 'product-inquiry']));

        $board = Board::where('slug', 'product-inquiry')->sole();
        $this->assertSame('상품 문의', $board->name['ko']);
        $this->assertSame('always', $board->secret_mode->value);
        $this->assertSame(1, (int) $board->max_reply_depth);
        foreach (['use_comment', 'use_report', 'use_scrap', 'use_reaction', 'use_file_upload', 'show_view_count'] as $off) {
            $this->assertFalse((bool) $board->{$off}, $off);
        }
        $this->assertTrue((bool) $board->use_reply);

        // 최고 관리자가 게시판 관리자로 지정된다
        $managers = Permission::where('identifier', 'sirsoft-board.product-inquiry.manager')->sole()->roles()->with('users')->get()->pluck('users')->flatten()->pluck('id');
        $this->assertContains($super->id, $managers);

        $writers = Permission::where('identifier', 'sirsoft-board.product-inquiry.posts.write')->sole()->roles()->pluck('identifier')->all();
        foreach (['admin', 'user', 'guest'] as $role) {
            $this->assertContains($role, $writers);
        }
    }

    /**
     * 이미 있는 게시판은 운영자 설정을 바꾸지 않고 그대로 쓴다. 앞선 응답자가 정한 값도 바꾸지 않는다.
     *
     * @scenario case=exists
     *
     * @effects existing_inquiry_board_kept
     *
     * @return void 반환값 없음
     */
    public function test_existing_board_is_kept(): void
    {
        $this->assertSame('picked-by-other', HookManager::applyFilters(self::HOOK, 'picked-by-other', ['slug' => 'product-inquiry']));
        $this->assertSame(0, Board::where('slug', 'product-inquiry')->count());

        app(BoardService::class)->createBoard(['name' => ['ko' => '우리 문의'], 'slug' => 'product-inquiry', 'type' => 'basic', 'secret_mode' => 'disabled']);
        $this->assertSame('product-inquiry', HookManager::applyFilters(self::HOOK, null, ['slug' => 'product-inquiry']));
        $this->assertSame('우리 문의', Board::where('slug', 'product-inquiry')->sole()->name['ko']);
    }

    /**
     * 만들지 못하면 예외 없이 null 로 답한다.
     *
     * @scenario case=failure
     *
     * @effects inquiry_board_failure_returns_null
     *
     * @return void 반환값 없음
     */
    public function test_failure_returns_null(): void
    {
        $service = Mockery::mock(BoardService::class);
        $service->shouldReceive('createBoard')->once()->andThrow(new \RuntimeException('권한 상한'));
        $this->app->instance(BoardService::class, $service);

        $this->assertNull(HookManager::applyFilters(self::HOOK, null, ['slug' => 'product-inquiry']));
    }

    /**
     * 샘플 시더도 같은 정의를 쓴다.
     *
     * @scenario case=sample
     *
     * @effects sample_seeder_shares_inquiry_board_definition
     *
     * @return void 반환값 없음
     */
    public function test_sample_seeder_shares_definition(): void
    {
        $this->assertContains(ProductInquiryBoardDefinition::ATTRIBUTES, (new BoardSampleSeeder)->getDefaults());
    }

    /**
     * 상품 문의 게시판의 답변글 작성·HTML 사용 역할은 글쓰기와 같다 (1.3.2 에서 하던 답변·HTML 저장이 막히지 않게).
     *
     * @scenario case=missing
     *
     * @effects inquiry_board_reply_html_roles_match_write
     *
     * @return void 반환값 없음
     */
    public function test_reply_and_html_roles_match_write_roles(): void
    {
        User::factory()->create(['is_super' => true]);
        HookManager::applyFilters(self::HOOK, null, ['slug' => 'product-inquiry']);
        $roles = fn (string $key) => Permission::where('identifier', "sirsoft-board.product-inquiry.{$key}")->sole()->roles()
            ->whereIn('identifier', ['admin', 'user', 'guest'])->pluck('identifier')->sort()->values()->all();

        $this->assertSame(['admin', 'guest', 'user'], $roles('posts.write'));
        foreach (['posts.write-reply', 'posts.use-html'] as $key) {
            $this->assertSame($roles('posts.write'), $roles($key), $key);
        }
    }
}
