<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Ecommerce;

require_once __DIR__.'/../../BoardTestCase.php';

use App\Helpers\PermissionHelper;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Listeners\EcommerceInquiryHookListener;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 상품 문의 목록의 게시판 목록·읽기 판정
 *
 * 이커머스 상품 상세 문의 탭은 게시판 쪽 리스너 `EcommerceInquiryHookListener::getByIds` 로 문의 글을 받는다. 1.3.2 까지는
 * 게시판 권한과 무관하게 제목·본문·답변·첨부가 나갔다. 1.3.3 에서:
 * - 목록 보기(posts.list)가 없으면 `list_denied: true`, 제목 null, 본문·답변 null, 첨부 [].
 * - 목록은 있고 글 읽기(posts.read, 범위 포함)가 없으면 `content_hidden: true`, 제목은 남고 본문·답변 null, 첨부 [].
 * - 본인 문의는 권한과 무관하게 항상 보인다.
 * - 기본 권한(목록+읽기)에서는 전과 같은 값(표식은 false).
 * 게시판 설정 훅(getBoardSettings)도 같은 판정으로 `list_denied`·`content_hidden` 을 싣는다. 관리자 화면 요청(라우트 이름에
 * `.admin.`)은 문의 관리 권한으로 열리므로 게시판 권한을 곱하지 않는다.
 *
 * @scenario board-list-read-split
 */
class InquiryListGateTest extends BoardTestCase
{
    /** 분리 자체를 잰다 — posts.read 를 줄 때 posts.list 를 함께 주는 비추기를 끈다 */
    protected static bool $mirrorListWithRead = false;

    private User $author;

    private User $viewer;

    private int $inquiryId;

    private int $replyId;

    /**
     * 남의 문의 1건과 그 답변 1건을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->author = $this->createUser();
        $this->viewer = $this->createUser();

        $this->inquiryId = $this->createTestPost([
            'user_id' => $this->author->id,
            'title' => '배송 문의 제목',
            'content' => '언제 도착하나요? 본문입니다.',
        ]);
        $this->replyId = $this->createTestPost([
            'user_id' => null,
            'parent_id' => $this->inquiryId,
            'depth' => 1,
            'title' => 'Re: 배송 문의 제목',
            'content' => '내일 도착합니다. 답변 본문입니다.',
        ]);
        DB::table('board_attachments')->insert([
            'board_id' => $this->board->id,
            'post_id' => $this->inquiryId,
            'hash' => 'inqgate00001',
            'original_filename' => 'receipt.png',
            'stored_filename' => 'receipt-stored.png',
            'disk' => 'local',
            'path' => 'inquiry-gate/receipt-stored.png',
            'mime_type' => 'image/png',
            'size' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * user·guest 역할의 이 게시판 권한을 주어진 키로 바꿉니다.
     *
     * @param  string  $roleIdentifier  역할 (user|guest)
     * @param  array<int, string>  $keys  권한 키
     * @return void 반환값 없음
     */
    private function setRolePermissions(string $roleIdentifier, array $keys): void
    {
        $role = Role::where('identifier', $roleIdentifier)->first();
        $role->permissions()->detach($role->permissions()->where('identifier', 'like', "sirsoft-board.{$this->board->slug}.%")->pluck('permissions.id'));
        foreach ($keys as $key) {
            $perm = Permission::firstOrCreate(['identifier' => "sirsoft-board.{$this->board->slug}.{$key}"], ['name' => ['ko' => $key, 'en' => $key], 'type' => 'user']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        $this->resetPermissionMiddlewareCache();
    }

    /**
     * 리스너 getByIds 의 문의 한 건 응답을 돌려줍니다.
     *
     * @return array<string, mixed> 문의 한 건
     */
    private function inquiry(): array
    {
        $rows = app(EcommerceInquiryHookListener::class)->getByIds([], ['ids' => [$this->inquiryId]]);
        $this->assertCount(1, $rows);

        return $rows[0];
    }

    /**
     * 게시판 설정 훅 응답을 돌려줍니다.
     *
     * @return array<string, mixed> 게시판 설정
     */
    private function settings(): array
    {
        return app(EcommerceInquiryHookListener::class)->getBoardSettings([], $this->board->slug);
    }

    /**
     * 목록 보기가 없으면 list_denied 표식과 함께 제목까지 비운다(회원·비회원).
     *
     * @scenario actor=member, list=denied, read=granted, access=denied
     *
     * @effects inquiry_list_denied_hides_title
     *
     * @return void 반환값 없음
     */
    public function test_list_denied_hides_title_body_reply_and_attachments(): void
    {
        $this->setRolePermissions('user', ['posts.read']);
        $this->actingAs($this->viewer);

        $row = $this->inquiry();
        $this->assertTrue($row['list_denied']);
        $this->assertTrue($row['content_hidden']);
        $this->assertNull($row['title']);
        $this->assertNull($row['content']);
        $this->assertNull($row['reply']);
        $this->assertSame([], $row['attachments']);
        // 목록에 보이는 나머지 값도 응답에 남지 않는다(D14 — 목록 보기 = 제목·작성자·날짜)
        foreach (['user_id', 'author_name', 'category', 'view_count', 'created_at', 'updated_at'] as $field) {
            $this->assertNull($row[$field], "목록 거부 행에 {$field} 가 남았다");
        }

        $settings = $this->settings();
        $this->assertTrue($settings['list_denied']);
        $this->assertFalse($settings['content_hidden']);

        // 비회원도 같다
        Auth::forgetUser();
        $this->setRolePermissions('guest', ['posts.read']);
        $guestRow = $this->inquiry();
        $this->assertTrue($guestRow['list_denied']);
        $this->assertNull($guestRow['title']);
        $this->assertNull($guestRow['content']);
    }

    /**
     * 목록은 있고 글 읽기가 없으면 제목은 남고 content_hidden 표식과 함께 본문·답변·첨부를 비운다.
     *
     * @scenario actor=member, list=granted, read=denied, access=denied
     *
     * @effects inquiry_read_denied_hides_body
     *
     * @return void 반환값 없음
     */
    public function test_read_denied_keeps_title_and_hides_body(): void
    {
        $this->setRolePermissions('user', ['posts.list']);
        $this->actingAs($this->viewer);

        $row = $this->inquiry();
        $this->assertFalse($row['list_denied']);
        $this->assertNotNull($row['user_id'], '목록 보기가 있으면 작성자는 남는다(대조군)');
        $this->assertNotNull($row['created_at']);
        $this->assertTrue($row['content_hidden']);
        $this->assertSame('배송 문의 제목', $row['title']);
        $this->assertNull($row['content']);
        $this->assertNull($row['reply']);
        $this->assertSame([], $row['attachments']);

        $settings = $this->settings();
        $this->assertFalse($settings['list_denied']);
        $this->assertTrue($settings['content_hidden']);
    }

    /**
     * 비회원이 목록만 있으면 같은 content_hidden 처리를 받는다.
     *
     * @scenario actor=guest, list=granted, read=denied, access=denied
     *
     * @effects inquiry_read_denied_hides_body
     *
     * @return void 반환값 없음
     */
    public function test_guest_list_only_hides_body(): void
    {
        $this->setRolePermissions('guest', ['posts.list']);

        $row = $this->inquiry();
        $this->assertFalse($row['list_denied']);
        $this->assertTrue($row['content_hidden']);
        $this->assertSame('배송 문의 제목', $row['title']);
        $this->assertNull($row['content']);
    }

    /**
     * 글 읽기 범위가 「본인 글만」이면 남의 문의 본문은 가린다(목록은 있으므로 제목은 남는다).
     *
     * @scenario actor=member, list=granted, read=granted, access=denied
     *
     * @effects inquiry_read_denied_hides_body
     *
     * @return void 반환값 없음
     */
    public function test_self_read_scope_hides_others_inquiry_body(): void
    {
        $this->setRolePermissions('user', ['posts.list', 'posts.read']);
        Permission::where('identifier', "sirsoft-board.{$this->board->slug}.posts.read")
            ->update(['resource_route_key' => 'post', 'owner_key' => 'user_id']);
        $readId = Permission::where('identifier', "sirsoft-board.{$this->board->slug}.posts.read")->value('id');
        DB::table('role_permissions')->where('permission_id', $readId)
            ->where('role_id', Role::where('identifier', 'user')->value('id'))
            ->update(['scope_type' => 'self']);
        PermissionHelper::clearPermissionScopeCache();

        $this->actingAs($this->viewer);

        $row = $this->inquiry();
        $this->assertFalse($row['list_denied']);
        $this->assertTrue($row['content_hidden']);
        $this->assertSame('배송 문의 제목', $row['title']);
        $this->assertNull($row['content']);
    }

    /**
     * 본인 문의는 목록·읽기 권한이 없어도 항상 보인다.
     *
     * @scenario actor=member, list=denied, read=denied, access=allowed
     *
     * @effects inquiry_own_always_visible
     *
     * @return void 반환값 없음
     */
    public function test_own_inquiry_is_always_visible(): void
    {
        $this->setRolePermissions('user', []);
        $this->actingAs($this->author);

        $row = $this->inquiry();
        $this->assertFalse($row['list_denied']);
        $this->assertFalse($row['content_hidden']);
        $this->assertSame('배송 문의 제목', $row['title']);
        $this->assertSame('언제 도착하나요? 본문입니다.', $row['content']);
        $this->assertSame($this->replyId, $row['reply']['id'] ?? null);
        $this->assertCount(1, $row['attachments']);
    }

    /**
     * 기본 권한(목록+읽기)에서는 1.3.2 과 같은 값이 나간다 — 표식은 false.
     *
     * @scenario actor=member, list=granted, read=granted, access=allowed
     *
     * @effects inquiry_default_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_default_permissions_keep_previous_shape(): void
    {
        $this->setRolePermissions('user', ['posts.list', 'posts.read']);
        $this->actingAs($this->viewer);

        $row = $this->inquiry();
        $this->assertFalse($row['list_denied']);
        $this->assertFalse($row['content_hidden']);
        $this->assertSame('배송 문의 제목', $row['title']);
        $this->assertSame('언제 도착하나요? 본문입니다.', $row['content']);
        $this->assertSame($this->replyId, $row['reply']['id'] ?? null);
        $this->assertSame('내일 도착합니다. 답변 본문입니다.', $row['reply']['content'] ?? null);
        $this->assertCount(1, $row['attachments']);
        $this->assertSame('receipt.png', $row['attachments'][0]['original_filename'] ?? null);

        $settings = $this->settings();
        $this->assertFalse($settings['list_denied']);
        $this->assertFalse($settings['content_hidden']);
    }

    /**
     * 관리자 화면 요청(라우트 이름에 `.admin.`)은 게시판 목록·읽기 권한을 곱하지 않는다.
     *
     * @scenario actor=member, list=denied, read=denied, access=allowed
     *
     * @effects inquiry_default_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_admin_route_request_is_not_gated(): void
    {
        $this->setRolePermissions('user', []);
        $this->actingAs($this->viewer);

        $request = Request::create('/api/modules/sirsoft-ecommerce/admin/inquiries', 'GET');
        $route = new RoutingRoute(['GET'], 'api/modules/sirsoft-ecommerce/admin/inquiries', fn () => null);
        $route->name('api.modules.sirsoft-ecommerce.admin.inquiries.index');
        $request->setRouteResolver(fn () => $route);
        $this->app->instance('request', $request);

        $row = $this->inquiry();
        $this->assertFalse($row['list_denied']);
        $this->assertFalse($row['content_hidden']);
        $this->assertSame('언제 도착하나요? 본문입니다.', $row['content']);
        $this->assertFalse($this->settings()['list_denied']);
    }

    /**
     * 목록 보기 범위가 「본인 글만」이면 남의 문의는 제목도 비고, 본인 문의는 그대로 보인다.
     *
     * @scenario actor=member, list=denied, read=granted, access=denied
     *
     * @effects inquiry_list_denied_hides_title, inquiry_own_always_visible
     *
     * @return void 반환값 없음
     */
    public function test_self_list_scope_hides_others_inquiry_title(): void
    {
        $this->setRolePermissions('user', ['posts.list', 'posts.read']);
        $list = Permission::where('identifier', "sirsoft-board.{$this->board->slug}.posts.list");
        $list->update(['resource_route_key' => 'post', 'owner_key' => 'user_id']);
        DB::table('role_permissions')->where('permission_id', $list->value('id'))
            ->where('role_id', Role::where('identifier', 'user')->value('id'))
            ->update(['scope_type' => 'self']);
        PermissionHelper::clearPermissionScopeCache();

        $this->actingAs($this->viewer);
        $row = $this->inquiry();
        $this->assertTrue($row['list_denied']);
        $this->assertNull($row['title']);
        $this->assertNull($row['content']);

        $this->actingAs($this->author);
        $this->assertSame('배송 문의 제목', $this->inquiry()['title']);

        // 비밀 문의도 같다 — 비밀글 표시가 남으면 이커머스가 자리표시 제목을 채워 남의 행이 다시 보인다
        DB::table('board_posts')->where('id', $this->inquiryId)->update(['is_secret' => true]);
        $this->actingAs($this->viewer);
        $secret = $this->inquiry();
        $this->assertTrue($secret['list_denied']);
        $this->assertFalse($secret['is_secret']);
        $this->assertNull($secret['title']);
        $this->assertNull($secret['content']);

        $this->actingAs($this->author);
        $own = $this->inquiry();
        $this->assertTrue($own['is_secret'], '본인 비밀 문의는 비밀글 표시가 남는다(대조군)');
        $this->assertSame('배송 문의 제목', $own['title']);
    }

    /**
     * 블라인드한 문의는 남에게 본문·답변·첨부를 비우고, 답변만 블라인드면 답변만 비운다. 작성자 본인은 자기 문의를 본다.
     *
     * @scenario actor=member, list=granted, read=granted, access=denied
     *
     * @effects inquiry_blinded_hides_body
     *
     * @return void 반환값 없음
     */
    public function test_blinded_inquiry_and_reply_are_hidden_from_others(): void
    {
        $this->setRolePermissions('user', ['posts.list', 'posts.read']);
        $this->actingAs($this->viewer);

        DB::table('board_posts')->where('id', $this->replyId)->update(['status' => 'blinded']);
        $row = $this->inquiry();
        $this->assertSame('언제 도착하나요? 본문입니다.', $row['content']);
        $this->assertStringNotContainsString('답변 본문입니다', json_encode($row, JSON_UNESCAPED_UNICODE));

        DB::table('board_posts')->where('id', $this->inquiryId)->update(['status' => 'blinded']);
        $row = $this->inquiry();
        $this->assertTrue($row['content_hidden']);
        $this->assertNull($row['content']);
        $this->assertSame([], $row['attachments']);

        $this->actingAs($this->author);
        $this->assertSame('언제 도착하나요? 본문입니다.', $this->inquiry()['content']);
    }
}
