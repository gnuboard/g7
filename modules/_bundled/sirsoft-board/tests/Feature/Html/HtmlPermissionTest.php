<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Html;

require_once __DIR__.'/../../BoardTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * HTML 사용 권한(posts.use-html)과 저장 정화
 *
 * 권한 없는 회원의 html 저장은 422(content_mode), 수정은 저장된 글의 모드가 실효 모드다. 폼 데이터는 html 글을 글자로
 * 내리고 `html_downgraded` 를 싣는다. 권한이 있으면 저장하되 위험 태그·속성은 정화로 빠진다.
 *
 * @scenario board-reply-html-permission
 */
class HtmlPermissionTest extends BoardTestCase
{
    protected static bool $mirrorListWithRead = false;

    private User $member;

    /**
     * 시험에 쓸 회원을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->member = $this->createUser();
    }

    /**
     * user 역할의 이 게시판 권한을 주어진 키들로 다시 맞춥니다.
     *
     * @param  array<int, string>  $keys  권한 키
     * @return void 반환값 없음
     */
    private function setUserPermissions(array $keys): void
    {
        $role = Role::where('identifier', 'user')->first();
        $role->permissions()->detach($role->permissions()->where('identifier', 'like', "sirsoft-board.{$this->board->slug}.%")->pluck('permissions.id'));
        foreach ($keys as $key) {
            $perm = Permission::firstOrCreate(['identifier' => "sirsoft-board.{$this->board->slug}.{$key}"], ['name' => ['ko' => $key, 'en' => $key], 'type' => 'user']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        $this->resetPermissionMiddlewareCache();
        // 한 시험 안에서 권한을 바꿔 다시 요청할 때 모델에 남은 권한 캐시가 이전 판정을 돌려주지 않게 비운다
        $this->member->flushPermissionCaches();
        $this->member->unsetRelation('roles');
    }

    /**
     * 이 게시판 사용자 글 API 주소를 만듭니다.
     *
     * @param  string  $tail  경로 뒤에 붙일 조각
     * @return string 요청 주소
     */
    private function url(string $tail = ''): string
    {
        return "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts{$tail}";
    }

    /**
     * 권한 없는 회원의 html 저장은 422, 글자 저장은 성공.
     *
     * @scenario surface=store, access=denied
     *
     * @effects html_store_requires_use_html
     *
     * @return void 반환값 없음
     */
    public function test_html_store_without_permission_is_rejected(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write']);

        $res = $this->actingAs($this->member, 'sanctum')->postJson($this->url(), ['title' => 'html 저장', 'content' => '<b>열 글자를 넘기는 본문입니다</b>', 'content_mode' => 'html']);
        $res->assertStatus(422)->assertJsonValidationErrors(['content_mode']);
        $this->assertStringContainsString(__('sirsoft-board::validation.post.content_mode.html_denied'), json_encode($res->json('errors.content_mode'), JSON_UNESCAPED_UNICODE));

        $this->actingAs($this->member, 'sanctum')->postJson($this->url(), ['title' => '글자 저장', 'content' => '열 글자를 넘기는 글자 본문입니다', 'content_mode' => 'text'])->assertSuccessful();
    }

    /**
     * 권한이 있으면 html 을 저장하되 script·on* 은 정화로 빠지고 서식은 남는다.
     *
     * @scenario surface=store, access=allowed
     *
     * @effects html_store_is_sanitized
     *
     * @return void 반환값 없음
     */
    public function test_html_store_with_permission_is_sanitized(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write', 'posts.use-html']);

        $res = $this->actingAs($this->member, 'sanctum')->postJson($this->url(), [
            'title' => '정화 시험',
            'content' => '<p><strong>굵게</strong><script>alert(1)</script><img src="x" onerror="alert(2)"></p>',
            'content_mode' => 'html',
        ]);
        $res->assertSuccessful();
        $saved = (string) DB::table('board_posts')->where('board_id', $this->board->id)->where('title', '정화 시험')->value('content');
        $this->assertStringContainsString('<strong>굵게</strong>', $saved);
        $this->assertStringNotContainsString('<script', $saved);
        $this->assertStringNotContainsString('onerror', $saved);
    }

    /**
     * 수정: 저장된 글이 html 이면 content_mode 를 안 보내도 실효 모드가 html 이라 422 다.
     *
     * @scenario surface=store, access=denied
     *
     * @effects update_uses_stored_mode
     *
     * @return void 반환값 없음
     */
    public function test_update_uses_stored_mode_as_effective_mode(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write']);
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'content' => '<p>a</p>', 'content_mode' => 'html']);

        $this->actingAs($this->member, 'sanctum')->putJson($this->url("/{$postId}"), ['title' => '제목만 수정', 'content' => '<p>열 글자를 넘기는 본문입니다</p>'])
            ->assertStatus(422)->assertJsonValidationErrors(['content_mode']);
        $this->actingAs($this->member, 'sanctum')->putJson($this->url("/{$postId}"), ['title' => '글자로', 'content' => '열 글자를 넘기는 글자 본문입니다', 'content_mode' => 'text'])
            ->assertSuccessful();
    }

    /**
     * 폼 데이터: 권한 없는 작성자가 html 글을 고치려 하면 본문을 글자로 내리고 html_downgraded 를 싣는다.
     *
     * @scenario surface=form_data, access=denied
     *
     * @effects form_data_downgrades_html_post
     *
     * @return void 반환값 없음
     */
    public function test_form_data_downgrades_html_post(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write']);
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'content' => '<p>첫 줄</p><p>둘째 <b>줄</b></p>', 'content_mode' => 'html']);

        $res = $this->actingAs($this->member, 'sanctum')->getJson($this->url("/form-data?post_id={$postId}"));
        $res->assertOk();
        $this->assertSame('text', $res->json('data.content_mode'));
        $this->assertTrue((bool) $res->json('data.html_downgraded'));
        $this->assertStringNotContainsString('<p>', (string) $res->json('data.content'));
        $this->assertStringContainsString("첫 줄\n", (string) $res->json('data.content'));
    }

    /**
     * 관리자 화면 저장 — HTML 사용 권한·게시판 관리 권한이 없는 관리자의 html 저장은 422(content_mode), 게시판 관리(admin.manage)가
     * 있으면 통과한다(S10). 사용자 HTML 권한(posts.use-html)을 받은 관리자도 통과한다.
     *
     * @scenario surface=admin_post_form, access=denied
     *
     * @effects admin_html_store_requires_use_html_or_manage
     *
     * @return void 반환값 없음
     */
    public function test_admin_html_store_requires_use_html_or_admin_manage(): void
    {
        $slug = $this->board->slug;
        $url = "/api/modules/sirsoft-board/admin/board/{$slug}/posts";
        $payload = ['title' => '관리자 html', 'content' => '<p><strong>열 글자를 넘기는 관리자 본문</strong></p>', 'content_mode' => 'html'];

        $writer = $this->createAdminUser(["sirsoft-board.{$slug}.admin.posts.read", "sirsoft-board.{$slug}.admin.posts.write"]);
        $writer->forceFill(['language' => 'ko'])->save();
        $res = $this->actingAs($writer)->postJson($url, $payload);
        $res->assertStatus(422)->assertJsonValidationErrors(['content_mode']);
        $this->assertContains(__('sirsoft-board::validation.post.content_mode.html_denied', [], 'ko'), (array) $res->json('errors.content_mode'));
        $this->assertSame(0, DB::table('board_posts')->where('board_id', $this->board->id)->where('title', '관리자 html')->count());

        // admin 역할에 게시판 관리를 더하면 같은 요청이 저장된다
        $this->createAdminUser(["sirsoft-board.{$slug}.admin.manage"]);
        $this->actingAs($writer->fresh())->postJson($url, $payload)->assertStatus(201);
        $saved = DB::table('board_posts')->where('board_id', $this->board->id)->where('title', '관리자 html')->first(['content', 'content_mode']);
        $this->assertSame('html', $saved->content_mode);
        $this->assertStringContainsString('<strong>', (string) $saved->content);
    }

    /**
     * 관리자가 사용자 HTML 권한(posts.use-html, admin 역할)만 받아도 관리자 화면 html 저장이 통과한다(판정은 「사용 권한 또는 관리」).
     *
     * @scenario surface=admin_post_form, access=allowed
     *
     * @effects admin_html_store_requires_use_html_or_manage
     *
     * @return void 반환값 없음
     */
    public function test_admin_html_store_with_use_html_permission_passes(): void
    {
        $slug = $this->board->slug;
        $writer = $this->createAdminUser(["sirsoft-board.{$slug}.admin.posts.read", "sirsoft-board.{$slug}.admin.posts.write"]);
        $adminRole = Role::where('identifier', 'admin')->first();
        $useHtml = Permission::firstOrCreate(['identifier' => "sirsoft-board.{$slug}.posts.use-html"], ['name' => ['ko' => 'html', 'en' => 'html'], 'type' => 'user']);
        $adminRole->permissions()->syncWithoutDetaching([$useHtml->id]);

        $this->actingAs($writer)->postJson("/api/modules/sirsoft-board/admin/board/{$slug}/posts", [
            'title' => '사용 권한 html', 'content' => '<p>열 글자를 넘기는 관리자 본문입니다</p>', 'content_mode' => 'html',
        ])->assertStatus(201);
    }

    /**
     * 비회원 — HTML 사용 권한이 없으면 html 저장이 422(content_mode), 글자 저장은 성공한다.
     *
     * @scenario surface=store, access=denied
     *
     * @effects html_store_requires_use_html
     *
     * @return void 반환값 없음
     */
    public function test_guest_html_store_without_permission_is_rejected(): void
    {
        $this->setGuestPermissions(['posts.list', 'posts.read', 'posts.write']);
        $guest = ['author_name' => '지나가던손님', 'password' => 'guest-1234'];

        $this->postJson($this->url(), $guest + ['title' => '비회원 html', 'content' => '<b>열 글자를 넘기는 비회원 본문</b>', 'content_mode' => 'html'])
            ->assertStatus(422)->assertJsonValidationErrors(['content_mode']);
        $this->postJson($this->url(), $guest + ['title' => '비회원 글자', 'content' => '열 글자를 넘기는 비회원 글자 본문', 'content_mode' => 'text'])
            ->assertSuccessful();
    }

    /**
     * HTML 양식 강등 — 권한 없는 회원의 새 글 폼 데이터는 html 기본 양식(글쓰기 기본 내용)을 태그를 뗀 글자로 깔고(content_mode=text,
     * 새 글이라 경고 띠 없음), 양식 목록(post_templates)의 html 양식도 글자로 내린다. 글자 양식은 그대로다. 권한이 있으면 html 그대로다.
     *
     * @scenario surface=form_data, access=denied
     *
     * @effects html_template_downgraded_without_permission
     *
     * @return void 반환값 없음
     */
    public function test_html_post_templates_are_downgraded_without_permission(): void
    {
        $this->updateBoardSettings(['allow_post_template_choice' => true]);
        $htmlTemplate = $this->template(['is_default' => true, 'content' => '<p>상품명:</p><p>주문 <b>번호</b>:</p>', 'content_mode' => 'html', 'sort_order' => 0]);
        $textTemplate = $this->template(['content' => "글자 양식\n둘째 줄", 'content_mode' => 'text', 'sort_order' => 1]);

        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write']);
        $res = $this->actingAs($this->member, 'sanctum')->getJson($this->url('/form-data'))->assertOk();
        $this->assertSame('text', $res->json('data.content_mode'));
        $this->assertSame("상품명:\n주문 번호:", $res->json('data.content'));
        $this->assertFalse((bool) $res->json('data.html_downgraded'));
        $templates = collect($res->json('data.post_templates'))->keyBy('id');
        $this->assertSame('text', $templates[$htmlTemplate]['content_mode']);
        $this->assertSame("상품명:\n주문 번호:", $templates[$htmlTemplate]['content']);
        $this->assertSame('text', $templates[$textTemplate]['content_mode']);
        $this->assertSame("글자 양식\n둘째 줄", $templates[$textTemplate]['content']);

        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write', 'posts.use-html']);
        $allowed = $this->actingAs($this->member, 'sanctum')->getJson($this->url('/form-data'))->assertOk();
        $this->assertSame('html', $allowed->json('data.content_mode'));
        $this->assertStringContainsString('<b>번호</b>', (string) $allowed->json('data.content'));
        $this->assertSame('html', collect($allowed->json('data.post_templates'))->keyBy('id')[$htmlTemplate]['content_mode']);
    }

    /**
     * 관리자 폼 데이터도 같다 — 사용 권한·관리 권한이 없으면 html 양식을 글자로 내리고, 게시판 관리가 있으면 html 그대로다.
     *
     * @scenario surface=admin_post_form, access=denied
     *
     * @effects html_template_downgraded_without_permission
     *
     * @return void 반환값 없음
     */
    public function test_admin_form_data_downgrades_html_template_without_permission(): void
    {
        $slug = $this->board->slug;
        $htmlTemplate = $this->template(['is_default' => true, 'content' => '<p>관리자 <i>양식</i></p>', 'content_mode' => 'html']);
        $writer = $this->createAdminUser(["sirsoft-board.{$slug}.admin.posts.read", "sirsoft-board.{$slug}.admin.posts.write"]);
        $url = "/api/modules/sirsoft-board/admin/board/{$slug}/posts/form-data";

        $res = $this->actingAs($writer)->getJson($url)->assertOk();
        $this->assertSame('text', $res->json('data.content_mode'));
        $this->assertSame('관리자 양식', $res->json('data.content'));
        $this->assertSame('text', collect($res->json('data.post_templates'))->keyBy('id')[$htmlTemplate]['content_mode']);

        $this->createAdminUser(["sirsoft-board.{$slug}.admin.manage"]);
        $managed = $this->actingAs($writer->fresh())->getJson($url)->assertOk();
        $this->assertSame('html', $managed->json('data.content_mode'));
        $this->assertStringContainsString('<i>양식</i>', (string) $managed->json('data.content'));
    }

    /**
     * 양식 행을 직접 만듭니다.
     *
     * @param  array<string, mixed>  $attributes  덮어쓸 속성
     * @return int 양식 ID
     */
    private function template(array $attributes = []): int
    {
        return DB::table('board_post_templates')->insertGetId(array_merge([
            'board_id' => $this->board->id,
            'name' => json_encode(['ko' => '양식', 'en' => 'Template'], JSON_UNESCAPED_UNICODE),
            'content' => '',
            'content_mode' => 'text',
            'is_default' => false,
            'is_active' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    /**
     * 글자 글을 HTML 로 바꾸는 수정은 HTML 사용 권한이 있어야 한다.
     *
     * @scenario surface=update, access=denied
     *
     * @effects update_checks_effective_mode
     *
     * @return void 반환값 없음
     */
    public function test_switching_text_post_to_html_requires_permission(): void
    {
        $payload = ['title' => 'HTML 로 바꾸기', 'content' => '<p>열 글자를 넘기는 본문입니다</p>', 'content_mode' => 'html'];
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'content' => '글자 본문', 'content_mode' => 'text']);

        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write']);
        $this->actingAs($this->member, 'sanctum')->putJson($this->url("/{$postId}"), $payload)->assertStatus(422)->assertJsonValidationErrors(['content_mode']);
        $this->assertSame('text', DB::table('board_posts')->where('id', $postId)->value('content_mode'));

        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write', 'posts.use-html']);
        $this->actingAs($this->member, 'sanctum')->putJson($this->url("/{$postId}"), $payload)->assertSuccessful();
        $this->assertSame('html', DB::table('board_posts')->where('id', $postId)->value('content_mode'));
    }

    /**
     * 관리자 수정 화면도 권한이 없으면 HTML 글을 글자로 내려 싣고, HTML 로 저장하면 422 다.
     *
     * @scenario surface=admin_post_form, access=denied
     *
     * @effects admin_html_store_requires_use_html_or_manage, form_data_downgrades_html_post
     *
     * @return void 반환값 없음
     */
    public function test_admin_edit_downgrades_html_post_without_permission(): void
    {
        $slug = $this->board->slug;
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'content' => '<p>첫 줄</p><p>둘째 <b>줄</b></p>', 'content_mode' => 'html']);
        $writer = $this->createAdminUser(["sirsoft-board.{$slug}.admin.posts.read", "sirsoft-board.{$slug}.admin.posts.write"]);
        $base = "/api/modules/sirsoft-board/admin/board/{$slug}/posts";
        $payload = ['title' => '관리자 수정', 'content' => '<p>열 글자를 넘기는 본문입니다</p>', 'content_mode' => 'html'];

        $form = $this->actingAs($writer)->getJson("{$base}/form-data?post_id={$postId}")->assertOk();
        $this->assertSame('text', $form->json('data.content_mode'));
        $this->assertTrue((bool) $form->json('data.html_downgraded'));
        $this->assertStringNotContainsString('<p>', (string) $form->json('data.content'));
        $this->actingAs($writer)->putJson("{$base}/{$postId}", $payload)->assertStatus(422)->assertJsonValidationErrors(['content_mode']);

        $this->createAdminUser(["sirsoft-board.{$slug}.admin.manage"]);
        $managed = $this->actingAs($writer->fresh())->getJson("{$base}/form-data?post_id={$postId}")->assertOk();
        $this->assertSame('html', $managed->json('data.content_mode'));
        $this->actingAs($writer->fresh())->putJson("{$base}/{$postId}", $payload)->assertSuccessful();
    }
}
