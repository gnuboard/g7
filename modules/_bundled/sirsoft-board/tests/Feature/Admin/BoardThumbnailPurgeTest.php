<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Admin;

use App\Enums\ScopeType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Modules\Sirsoft\Board\Support\AttachmentThumbnailSourceProvider;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 게시판 수정 화면 「이 게시판 썸네일 삭제」
 *
 * 게시판 권한(`sirsoft-board.boards.update`)으로 그 게시판의 첨부 썸네일만 지운다 — 다른 게시판과 다른 원천은 보존한다.
 */
class BoardThumbnailPurgeTest extends BoardTestCase
{
    /**
     * 시험 게시판 slug.
     *
     * @return string 이 시험이 만드는 게시판의 슬러그
     */
    protected function getTestBoardSlug(): string
    {
        return 'thumbpurge';
    }

    /**
     * 가짜 디스크를 둡니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('modules');
        Storage::fake('thumbnails');
        Config::set('core.thumbnail.enabled', true);
        Config::set('core.thumbnail.disk_gated', 'thumbnails');
        Config::set('core.thumbnail.disk_public', 'thumbnails');
        cache()->flush();
    }

    /**
     * 이 게시판·다른 게시판·다른 원천의 파생본을 심습니다.
     *
     * @return void 반환값 없음
     */
    private function plant(): void
    {
        $disk = Storage::disk('thumbnails');
        foreach (['sm', 'md'] as $preset) {
            $disk->put("thumbnails/modules/sirsoft-board/attachments/{$this->board->slug}/2026/11/05/a.jpg/{$preset}_0123abcd.jpg", 'xxxxx');
            $disk->put("thumbnails/modules/sirsoft-board/attachments/other/2026/11/05/b.jpg/{$preset}_0123abcd.jpg", 'xxxxx');
        }
        $disk->put('thumbnails/attachments/template-layout-attachments/sirsoft-basic/hero.png/sm_0123abcd.png', 'xxxxx');
    }

    /**
     * 남은 파생본 수.
     *
     * @param  string  $directory  파생본 디렉터리 (thumbnails/ 아래)
     * @return int 파일 수
     */
    private function left(string $directory): int
    {
        return count(Storage::disk('thumbnails')->allFiles('thumbnails/'.$directory));
    }

    /**
     * 범위 판정 — slug 접두와 제공자 판정(임시 첨부 제외)이 함께 맞아야 한다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=provider_scope
     *
     * @effects board_provider_matches_scope_by_slug
     */
    public function test_provider_matches_scope_by_slug(): void
    {
        $provider = app(AttachmentThumbnailSourceProvider::class);

        $this->assertTrue($provider->matchesScope('modules', 'sirsoft-board/attachments/notice/2026/11/05/a.jpg', 'notice'));
        $this->assertFalse($provider->matchesScope('modules', 'sirsoft-board/attachments/notice2/2026/11/05/a.jpg', 'notice'), '접두가 비슷한 다른 게시판');
        $this->assertFalse($provider->matchesScope('modules', 'sirsoft-board/attachments/notice/temp/key/a.jpg', 'notice'), '임시 첨부');
        $this->assertFalse($provider->matchesScope('modules', 'sirsoft-board/attachments/notice/2026/a.jpg', 'a/b'));

        $scopes = $provider->scopes($this->board->slug, 50);
        $this->assertContains($this->board->slug, array_column($scopes, 'key'));
    }

    /**
     * 게시판 수정 권한으로 그 게시판 썸네일만 지운다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=purge_own_board
     *
     * @effects board_purge_deletes_only_that_board
     */
    public function test_purge_deletes_only_that_board(): void
    {
        $this->plant();
        $admin = $this->createAdminUser(['sirsoft-board.boards.read', 'sirsoft-board.boards.update']);
        $base = "/api/modules/sirsoft-board/admin/boards/{$this->board->slug}/thumbnails";

        $this->actingAs($admin)->getJson("{$base}/estimate")
            ->assertOk()->assertJsonPath('data.count', 2)->assertJsonPath('data.bytes', 10)->assertJsonPath('data.remote', false);

        $cursor = null;
        $deleted = 0;
        do {
            $response = $this->actingAs($admin)->postJson("{$base}/purge", array_filter(['cursor' => $cursor]))->assertOk();
            $deleted += $response->json('data.deleted');
            $cursor = $response->json('data.next_cursor');
        } while ($cursor !== null);

        $this->assertSame(2, $deleted);
        $this->assertSame(0, $this->left("modules/sirsoft-board/attachments/{$this->board->slug}"));
        $this->assertSame(2, $this->left('modules/sirsoft-board/attachments/other'), '다른 게시판은 보존');
        $this->assertSame(1, $this->left('attachments/template-layout-attachments'), '다른 원천은 보존');
    }

    /**
     * 권한 — 읽기만 있으면 예상은 되고 비우기는 403, 없는 게시판은 404.
     *
     * @return void 반환값 없음
     *
     * @scenario case=permissions
     *
     * @effects board_purge_requires_boards_update
     */
    public function test_purge_requires_boards_update(): void
    {
        $this->plant();
        $reader = $this->createAdminUser(['sirsoft-board.boards.read']);
        $base = "/api/modules/sirsoft-board/admin/boards/{$this->board->slug}/thumbnails";

        $this->actingAs($reader)->getJson("{$base}/estimate")->assertOk();
        $this->actingAs($reader)->postJson("{$base}/purge")->assertForbidden();
        $this->assertSame(2, $this->left("modules/sirsoft-board/attachments/{$this->board->slug}"));

        $editor = $this->createAdminUser(['sirsoft-board.boards.read', 'sirsoft-board.boards.update']);
        $response = $this->actingAs($editor)->postJson('/api/modules/sirsoft-board/admin/boards/no-such-board/thumbnails/purge')->assertNotFound();
        // 404 문구에 찾은 슬러그가 들어가고 자리표시(:slug)가 그대로 나가지 않는다
        $this->assertStringContainsString('no-such-board', (string) $response->json('message'));
        $this->assertStringNotContainsString(':slug', (string) $response->json('message'));
        $this->assertStringNotContainsString(':slug', (string) $this->actingAs($editor)->getJson('/api/modules/sirsoft-board/admin/boards/no-such-board/thumbnails/estimate')->assertNotFound()->json('message'));
    }

    /**
     * 스코프 위임 관리자 — 관리자 화면 진입(admin 역할, 권한 없음) + 게시판 읽기·수정 권한을 스코프와 함께 가진 역할.
     *
     * @param  ScopeType|null  $readScope  읽기 권한 스코프 (null = 전체)
     * @param  ScopeType|null  $updateScope  수정 권한 스코프 (null = 전체, false 면 수정 권한 없음)
     * @return User 위임 관리자
     */
    private function scopedDelegate(?ScopeType $readScope, ?ScopeType $updateScope): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('identifier', 'admin')->first()->id);

        $role = Role::create([
            'identifier' => 'thumb-purge-delegate-'.uniqid(),
            'name' => ['ko' => '썸네일 위임', 'en' => 'Thumbnail Delegate'],
            'is_active' => true,
        ]);
        $user->roles()->attach($role->id);

        foreach (['sirsoft-board.boards.read' => $readScope, 'sirsoft-board.boards.update' => $updateScope] as $identifier => $scope) {
            $permission = Permission::updateOrCreate(
                ['identifier' => $identifier],
                ['name' => ['ko' => $identifier, 'en' => $identifier], 'type' => 'admin', 'resource_route_key' => 'board', 'owner_key' => 'created_by']
            );
            $role->permissions()->syncWithoutDetaching([$permission->id => ['scope_type' => $scope?->value]]);
        }

        $this->resetPermissionMiddlewareCache();

        return $user;
    }

    /**
     * 수정 범위가 「본인 게시판」인 관리자는 남의 게시판 썸네일을 비울 수 없다(403, 파일 보존) — 읽기는 전체라 예상 개수는 본다.
     * 자기 게시판이면 비운다(대조군).
     *
     * @return void 반환값 없음
     *
     * @scenario case=update_scope
     *
     * @effects board_purge_respects_update_scope
     */
    public function test_purge_respects_update_scope(): void
    {
        $this->plant();
        $delegate = $this->scopedDelegate(null, ScopeType::Self);
        $this->board->forceFill(['created_by' => User::factory()->create()->id])->save();
        $base = "/api/modules/sirsoft-board/admin/boards/{$this->board->slug}/thumbnails";

        $this->actingAs($delegate)->getJson("{$base}/estimate")->assertOk()->assertJsonPath('data.count', 2);
        $this->actingAs($delegate)->postJson("{$base}/purge")->assertForbidden();
        $this->assertSame(2, $this->left("modules/sirsoft-board/attachments/{$this->board->slug}"), '남의 게시판 썸네일은 그대로');

        $this->board->forceFill(['created_by' => $delegate->id])->save();
        $this->actingAs($delegate)->postJson("{$base}/purge")->assertOk();
        $this->assertSame(0, $this->left("modules/sirsoft-board/attachments/{$this->board->slug}"), '자기 게시판은 비운다');
    }

    /**
     * 읽기 범위 밖 게시판의 예상 개수·비우기는 500 이 아니라 403 이다(스코프 거부 예외를 일반 오류로 바꾸지 않는다).
     *
     * @return void 반환값 없음
     *
     * @scenario case=read_scope
     *
     * @effects board_thumbnail_read_scope_denied_is_403
     */
    public function test_out_of_read_scope_is_forbidden_not_server_error(): void
    {
        $this->plant();
        $delegate = $this->scopedDelegate(ScopeType::Self, ScopeType::Self);
        $this->board->forceFill(['created_by' => User::factory()->create()->id])->save();
        $base = "/api/modules/sirsoft-board/admin/boards/{$this->board->slug}/thumbnails";

        $this->actingAs($delegate)->getJson("{$base}/estimate")->assertForbidden();
        $this->actingAs($delegate)->postJson("{$base}/purge")->assertForbidden();
        $this->assertSame(2, $this->left("modules/sirsoft-board/attachments/{$this->board->slug}"));
    }
}
