<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Security;

require_once __DIR__.'/../../BoardTestCase.php';

use App\Contracts\Extension\ExtensionMiddlewareRegistryInterface;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\Sirsoft\Board\Http\Middleware\EnsureBoardActive;
use Modules\Sirsoft\Board\Listeners\EcommerceInquiryHookListener;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 비활성 게시판의 사용자 쓰기 차단 원장.
 *
 * `{slug}` 를 가진 사용자 쓰기 라우트는 모두 `EnsureBoardActive` 를 받거나, 받지 않는 사유가 아래 목록에 있어야 한다. 새 쓰기
 * 라우트를 더하는 사람이 차단을 빠뜨리면 이 시험이 실패한다.
 *
 * 시나리오 축·효과는 매니페스트 tests/scenarios/inactive-board-write.yaml 참조.
 */
class InactiveBoardWriteLedgerTest extends BoardTestCase
{
    private const PREFIX = 'api.modules.sirsoft-board.boards.';

    /**
     * 차단 대상이 아닌 `{slug}` 쓰기 라우트 — 이름과 사유
     *
     * @var array<string, string>
     */
    private const ALLOWED = [
        'posts.verify-password' => '컨트롤러가 활성 여부를 이미 확인한다',
        'posts.verify-thread-password' => '컨트롤러가 활성 여부를 이미 확인한다',
        'posts.verify-password-for-modify' => '컨트롤러가 활성 여부를 이미 확인한다',
        'posts.links.click' => '컨트롤러가 활성 여부를 이미 확인한다',
        'posts.relocate-preflight' => '게시판 관리 권한자 전용 — 비활성 게시판의 글도 정리한다',
        'posts.relocate' => '게시판 관리 권한자 전용 — 비활성 게시판의 글도 정리한다',
    ];

    /**
     * 사용자 `{slug}` 쓰기 라우트를 이름으로 모읍니다.
     *
     * @return array<string, RoutingRoute> 짧은 이름 => 라우트
     */
    private function writeRoutes(): array
    {
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (str_starts_with($name, self::PREFIX) && str_contains($route->uri(), '{slug}') && ! in_array('GET', $route->methods(), true)) {
                $routes[substr($name, strlen(self::PREFIX))] = $route;
            }
        }

        return $routes;
    }

    /**
     * 라우트 주소의 자리를 채웁니다.
     *
     * @param  RoutingRoute  $route  라우트
     * @param  int  $postId  글 ID
     * @param  int  $commentId  댓글 ID
     * @return string 주소
     */
    private function urlOf(RoutingRoute $route, int $postId, int $commentId): string
    {
        return '/'.strtr($route->uri(), ['{slug}' => $this->board->slug, '{postId}' => $postId, '{commentId}' => $commentId, '{linkId}' => 1, '{id}' => $postId]);
    }

    /**
     * 사용자 쓰기 라우트는 모두 차단 대상이거나 사유가 적힌 예외다.
     *
     * @scenario case=inactive_ledger_complete
     *
     * @effects inactive_ledger_complete
     *
     * @return void 반환값 없음
     */
    public function test_every_user_write_route_is_gated_or_excused(): void
    {
        $registry = app(ExtensionMiddlewareRegistryInterface::class);
        $routes = $this->writeRoutes();
        $wrong = [];

        foreach ($routes as $name => $route) {
            $gated = in_array(EnsureBoardActive::class, $registry->resolveForRoute(self::PREFIX.$name, $route->uri(), 'api', 'after_core'), true);
            if ($gated === array_key_exists($name, self::ALLOWED)) {
                $wrong[] = $name;
            }
        }

        $this->assertGreaterThan(15, count($routes));
        $this->assertSame([], $wrong, '차단도 예외도 아니거나, 예외인데 차단된 라우트');
        $this->assertSame([], array_diff(array_keys(self::ALLOWED), array_keys($routes)), '없는 라우트를 가리키는 예외');
    }

    /**
     * 비활성 게시판에 보내는 회원의 쓰기 요청은 모두 404 이고 저장되는 것이 없다.
     *
     * @scenario case=inactive_write_404
     *
     * @effects inactive_write_404, rows_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_inactive_board_rejects_every_member_write(): void
    {
        $member = $this->createUser();
        $this->grantUserRolePermissions(['posts.read', 'posts.write', 'posts.write-reply', 'comments.read', 'comments.write', 'attachments.upload']);
        $postId = $this->createTestPost(['user_id' => $member->id]);
        $commentId = $this->createTestComment($postId, ['user_id' => $member->id]);
        $this->updateBoardSettings(['is_active' => false]);

        $tables = ['board_posts', 'board_comments', 'board_reactions', 'boards_reports', 'board_post_scraps', 'board_attachments'];
        $tables = array_values(array_filter($tables, fn ($table) => DB::getSchemaBuilder()->hasTable($table)));
        $snapshot = fn () => array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->toJson(), $tables);
        $before = $snapshot();

        $this->actingAs($member, 'sanctum');
        foreach (array_diff_key($this->writeRoutes(), ['posts.relocate' => 1, 'posts.relocate-preflight' => 1]) as $name => $route) {
            $response = $this->json($route->methods()[0], $this->urlOf($route, $postId, $commentId), ['title' => '새 글 제목', 'content' => '새 글 본문입니다', 'password' => 'x', 'type' => 'like', 'reason' => 'spam']);

            $this->assertSame(404, $response->status(), $name);
            if (! array_key_exists($name, self::ALLOWED)) {
                $this->assertSame(__('sirsoft-board::messages.boards.not_found'), $response->json('message'), $name);
            }
        }

        $this->assertSame($before, $snapshot());
    }

    /**
     * 로그인이 필요한 쓰기에서 비회원은 비활성 게시판이어도 401 이다.
     *
     * @scenario case=guest_401_first
     *
     * @effects guest_401_first
     *
     * @return void 반환값 없음
     */
    public function test_guest_gets_401_on_login_only_writes(): void
    {
        $postId = $this->createTestPost();
        $commentId = $this->createTestComment($postId);
        $this->updateBoardSettings(['is_active' => false]);
        $routes = $this->writeRoutes();

        foreach (['posts.react', 'comments.react', 'posts.reports.store', 'comments.reports.store', 'posts.scrap.toggle'] as $name) {
            $this->assertSame(401, $this->postJson($this->urlOf($routes[$name], $postId, $commentId))->status(), $name);
        }
    }

    /**
     * 활성 게시판의 글쓰기와 비활성 게시판의 상품 문의 작성은 지금처럼 된다.
     *
     * @scenario case=active_write_kept
     *
     * @effects active_write_kept, inquiry_create_kept
     *
     * @return void 반환값 없음
     */
    public function test_active_board_and_inquiry_creation_still_work(): void
    {
        $this->grantUserRolePermissions(['posts.read', 'posts.write']);
        $this->actingAs($this->createUser(), 'sanctum');
        $this->postJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts", ['title' => '활성 게시판 글', 'content' => '본문은 열 글자를 넘깁니다'])->assertCreated();

        $this->updateBoardSettings(['is_active' => false]);
        $this->assertNotNull(app(EcommerceInquiryHookListener::class)->createAndReturn(null, $this->board->slug, ['content' => '비활성 게시판 문의']));
    }

    /**
     * 관리자 화면에서는 비활성 게시판에도 지금처럼 글을 쓴다.
     *
     * @scenario case=active_write_kept
     *
     * @effects admin_write_on_inactive_board_kept
     *
     * @return void 반환값 없음
     */
    public function test_admin_can_still_write_on_inactive_board(): void
    {
        $slug = $this->board->slug;
        $this->updateBoardSettings(['is_active' => false]);
        $this->actingAs($this->createAdminUser(["sirsoft-board.{$slug}.admin.posts.read", "sirsoft-board.{$slug}.admin.posts.write"]), 'sanctum');

        $this->postJson("/api/modules/sirsoft-board/admin/board/{$slug}/posts", ['title' => '관리자 글 제목', 'content' => '본문은 열 글자를 넘깁니다'])->assertCreated();
        $this->assertDatabaseHas('board_posts', ['board_id' => $this->board->id, 'title' => '관리자 글 제목']);
    }
}
