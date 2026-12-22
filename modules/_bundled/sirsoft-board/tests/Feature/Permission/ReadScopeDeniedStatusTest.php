<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Permission;

require_once __DIR__.'/../../BoardTestCase.php';

use App\Helpers\PermissionHelper;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 글 읽기 범위 밖 응답 코드
 *
 * 글 읽기 범위가 「본인 글만」인 회원이 남의 글로 답변 폼·수정 폼·비밀번호 확인을 부르면 서버 오류(500)가 아니라 403 이다.
 * 자기 글과 범위 전체인 회원은 그대로 열린다.
 *
 * @scenario board-list-read-split
 */
class ReadScopeDeniedStatusTest extends BoardTestCase
{
    protected static bool $mirrorListWithRead = false;

    private User $member;

    private int $ownPostId;

    private int $memberPostId;

    private int $guestPostId;

    /**
     * 답변을 켠 게시판에 본인 글·다른 회원 글·비회원 글을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->updateBoardSettings(['use_reply' => true, 'max_reply_depth' => 3]);
        $this->member = $this->createUser();
        $this->ownPostId = $this->createTestPost(['user_id' => $this->member->id, 'title' => '본인 글']);
        $this->memberPostId = $this->createTestPost(['user_id' => $this->createUser()->id, 'title' => '다른 회원 글']);
        $this->guestPostId = $this->createTestPost([
            'user_id' => null, 'author_name' => '손님', 'title' => '비회원 글', 'password' => Hash::make('guest-1234'),
        ]);
    }

    /**
     * user 역할에 목록·읽기·글쓰기·답변 권한을 주고 글 읽기의 범위를 정합니다.
     *
     * @param  string|null  $readScope  글 읽기 범위 (null = 전체, self = 본인 글만)
     * @return void 반환값 없음
     */
    private function grantWithReadScope(?string $readScope): void
    {
        $role = Role::where('identifier', 'user')->firstOrFail();
        $prefix = "sirsoft-board.{$this->board->slug}.";
        $role->permissions()->detach($role->permissions()->where('identifier', 'like', $prefix.'%')->pluck('permissions.id'));
        foreach (['posts.list', 'posts.read', 'posts.write', 'posts.write-reply', 'comments.read'] as $key) {
            $permission = Permission::firstOrCreate(['identifier' => $prefix.$key], ['name' => ['ko' => $key, 'en' => $key], 'type' => 'user']);
            if ($key === 'posts.read') {
                $permission->forceFill(['resource_route_key' => 'post', 'owner_key' => 'user_id'])->save();
            }
            $role->permissions()->syncWithoutDetaching([$permission->id => ['scope_type' => $key === 'posts.read' ? $readScope : null, 'granted_at' => now()]]);
        }
        $this->resetPermissionMiddlewareCache();
        PermissionHelper::clearPermissionScopeCache();
        $this->member->flushPermissionCaches();
        $this->member->unsetRelation('roles');
    }

    /**
     * 범위 판정을 지나는 폼·비밀번호 확인 경로의 응답 코드를 모읍니다.
     *
     * @return array<string, int> 경로 => 응답 코드
     */
    private function statuses(): array
    {
        $base = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts";
        $this->actingAs($this->member, 'sanctum');

        return [
            'reply_form_data' => $this->getJson("{$base}/form-data?parent_id={$this->memberPostId}")->getStatusCode(),
            'reply_form_meta' => $this->getJson("{$base}/form-meta?parent_id={$this->memberPostId}")->getStatusCode(),
            'edit_form_data' => $this->getJson("{$base}/form-data?post_id={$this->guestPostId}")->getStatusCode(),
            'edit_form_meta' => $this->getJson("{$base}/form-meta?post_id={$this->guestPostId}")->getStatusCode(),
            'verify_password' => $this->postJson("{$base}/{$this->guestPostId}/verify-password", ['password' => 'guest-1234'])->getStatusCode(),
            'verify_password_for_modify' => $this->postJson("{$base}/{$this->guestPostId}/verify-password-for-modify", ['password' => 'guest-1234'])->getStatusCode(),
        ];
    }

    /**
     * 읽기 범위가 「본인 글만」이면 남의 글의 답변 폼·수정 폼·비밀번호 확인이 모두 403 이다.
     *
     * @scenario actor=self_scope, list=granted, read=granted, access=denied
     *
     * @effects read_scope_denied_is_403
     *
     * @return void 반환값 없음
     */
    public function test_out_of_read_scope_forms_and_password_checks_are_403(): void
    {
        $this->grantWithReadScope('self');

        $this->assertSame(array_fill_keys([
            'reply_form_data', 'reply_form_meta', 'edit_form_data', 'edit_form_meta', 'verify_password', 'verify_password_for_modify',
        ], 403), $this->statuses());

        // 자기 글은 그대로 열린다
        $base = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts";
        $this->getJson("{$base}/form-data?parent_id={$this->ownPostId}")->assertOk();
        $this->getJson("{$base}/form-data?post_id={$this->ownPostId}")->assertOk();
    }

    /**
     * 대조군 — 읽기 범위가 전체인 회원은 같은 경로가 모두 200 이다.
     *
     * @scenario actor=member, list=granted, read=granted, access=allowed
     *
     * @effects read_scope_denied_is_403
     *
     * @return void 반환값 없음
     */
    public function test_full_read_scope_opens_the_same_paths(): void
    {
        $this->grantWithReadScope(null);

        $this->assertSame([200], array_values(array_unique($this->statuses())));
    }

    /**
     * 읽기 범위가 「본인 글만」인 회원의 상세 403 에는 「목록만 볼 수 있습니다」 표식이 없다 — 자기 글은 읽을 수 있다(D18).
     *
     * 글 읽기 권한이 아예 없는 회원에게는 그대로 싣는다.
     *
     * @scenario actor=self_scope, list=granted, read=granted, access=denied
     *
     * @effects list_only_line_needs_no_read_permission
     *
     * @return void 반환값 없음
     */
    public function test_list_only_line_is_not_shown_to_own_post_readers(): void
    {
        $url = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts";
        $this->grantWithReadScope('self');
        $this->actingAs($this->member, 'sanctum');

        $denied = $this->getJson("{$url}/{$this->memberPostId}")->assertStatus(403)
            ->assertJsonPath('message', __('sirsoft-board::messages.permission.posts_read_denied'));
        $this->assertNull($denied->json('errors.list_only'));
        $this->getJson("{$url}/{$this->ownPostId}")->assertOk();

        $role = Role::where('identifier', 'user')->firstOrFail();
        $role->permissions()->detach(Permission::where('identifier', "sirsoft-board.{$this->board->slug}.posts.read")->value('id'));
        $this->resetPermissionMiddlewareCache();
        PermissionHelper::clearPermissionScopeCache();
        $this->member->flushPermissionCaches();
        $this->member->unsetRelation('roles');
        $this->getJson("{$url}/{$this->memberPostId}")->assertStatus(403)->assertJsonPath('errors.list_only', true);
    }

    /**
     * 읽기 범위가 「본인 글만」이면 남의 글에 답변을 저장하지도 못한다 — 폼과 같은 403 이고 글이 늘지 않는다(부채 결정 2).
     *
     * @scenario actor=self_scope, list=granted, read=granted, access=denied
     *
     * @effects reply_store_follows_read_scope
     *
     * @return void 반환값 없음
     */
    public function test_reply_store_outside_read_scope_is_403(): void
    {
        $url = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts";
        $body = ['title' => '답변 시험', 'content' => '답변 본문입니다. 열 글자를 넘깁니다.', 'parent_id' => $this->memberPostId];
        $this->grantWithReadScope('self');
        $this->actingAs($this->member, 'sanctum');

        $this->postJson($url, $body)->assertStatus(403)->assertJsonPath('message', __('auth.scope_denied'));
        $this->assertDatabaseMissing('board_posts', ['parent_id' => $this->memberPostId]);

        $this->grantWithReadScope(null);
        $this->postJson($url, $body)->assertSuccessful();
    }

    /**
     * 원글 작성자는 읽기 범위가 「본인 글만」이어도 자기 묶음 안 운영자 답변에 다시 답한다 — 폼·저장이 모두 열린다(부채 결정 3).
     *
     * 원글 상세의 답변 목록은 그 답변을 「상세를 열 수 없음」(can_open=false)으로 알려 화면이 [답변] 을 그 자리에 둔다.
     *
     * @scenario actor=self_scope, list=granted, read=granted, access=allowed
     *
     * @effects own_thread_reply_ignores_read_scope
     *
     * @return void 반환값 없음
     */
    public function test_root_author_replies_to_staff_answer_in_own_thread(): void
    {
        $url = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts";
        $answerId = $this->createTestPost([
            'user_id' => $this->createUser()->id, 'parent_id' => $this->ownPostId, 'depth' => 1, 'title' => '운영자 답변', 'content' => '운영자 답변 본문입니다.',
        ]);
        $this->grantWithReadScope('self');
        $this->actingAs($this->member, 'sanctum');

        $detail = $this->getJson("{$url}/{$this->ownPostId}")->assertOk();
        $this->assertTrue($detail->json('data.abilities.can_open'));
        $this->assertFalse($detail->json('data.replies.0.abilities.can_open'));
        $this->assertTrue($detail->json('data.replies.0.abilities.can_write_reply'));

        $this->getJson("{$url}/form-data?parent_id={$answerId}")->assertOk()->assertJsonPath('data.parent_id', $answerId);
        $meta = $this->getJson("{$url}/form-meta?parent_id={$answerId}")->assertOk();
        $this->assertStringContainsString('운영자 답변 본문', (string) $meta->json('data.parent_post.content'));
        $this->postJson($url, ['title' => '재문의', 'content' => '재문의 본문입니다. 열 글자를 넘깁니다.', 'parent_id' => $answerId])->assertSuccessful();
        $this->assertDatabaseHas('board_posts', ['parent_id' => $answerId, 'user_id' => $this->member->id, 'depth' => 2]);
    }
}
