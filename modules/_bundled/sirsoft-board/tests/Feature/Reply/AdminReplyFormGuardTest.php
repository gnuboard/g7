<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Reply;

require_once __DIR__.'/../../BoardTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 답변 폼 진입 검사
 *
 * 관리자 글쓰기 폼(form-data·form-meta)의 답변 분기는 저장 검증(`ParentPostValidationRule`)과 같은 판정으로 막혀야 한다 —
 * 답변 사용 꺼짐·소프트 삭제 부모·블라인드 부모·비밀글 답변 불가(`SecretContentGate::canWriteReply`)·공지 부모·깊이 초과.
 * 이전에는 관리자 폼 진입이 이 검사를 빠뜨려 막혀야 할 답변 폼이 열렸다. 사용자 폼 데이터·메타도 공지·깊이를 폼 진입에서 막는다.
 *
 * 관리자는 게시판 관리(`admin.manage`)·비밀글 열람(`admin.posts.read-secret`) 없이 글 작성 권한만 가진다 — 그래야 비밀글
 * 답변 불가 판정이 실제로 갈린다.
 *
 * @scenario board-reply-html-permission
 */
class AdminReplyFormGuardTest extends BoardTestCase
{
    /** 분리 권한을 직접 준다 — 업그레이드 비추기가 답변 권한을 글쓰기에 맞춰 되돌리지 않게 끈다 */
    protected static bool $mirrorListWithRead = false;

    private User $admin;

    private User $member;

    private User $otherAuthor;

    /**
     * 답변을 켠 게시판(최대 깊이 2)과 관리자·회원을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->updateBoardSettings(['use_reply' => true, 'max_reply_depth' => 2]);

        $slug = $this->board->slug;
        $this->admin = $this->createAdminUser([
            "sirsoft-board.{$slug}.admin.posts.read",
            "sirsoft-board.{$slug}.admin.posts.write",
        ]);
        $this->member = $this->createUser();
        $this->otherAuthor = $this->createUser();

        // 거부 응답 문구는 요청자 언어(users.language)로 나온다 — 단언이 비교하는 문구와 같은 한국어로 맞춘다
        foreach ([$this->admin, $this->member] as $user) {
            $user->forceFill(['language' => 'ko'])->save();
        }
    }

    /**
     * user 역할의 이 게시판 권한을 주어진 키로 바꿉니다.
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
    }

    /**
     * 관리자 답변 폼 데이터를 요청합니다.
     *
     * @param  int  $parentId  부모 글 ID
     * @return TestResponse 응답
     */
    private function adminFormData(int $parentId): TestResponse
    {
        return $this->actingAs($this->admin)->getJson("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts/form-data?parent_id={$parentId}");
    }

    /**
     * 관리자 답변 폼 메타를 요청합니다.
     *
     * @param  int  $parentId  부모 글 ID
     * @return TestResponse 응답
     */
    private function adminFormMeta(int $parentId): TestResponse
    {
        return $this->actingAs($this->admin)->getJson("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts/form-meta?parent_id={$parentId}");
    }

    /**
     * 사용자 답변 폼 데이터·메타를 요청합니다.
     *
     * @param  string  $kind  요청 종류 (form-data | form-meta)
     * @param  int  $parentId  부모 글 ID
     * @return TestResponse 응답
     */
    private function userForm(string $kind, int $parentId): TestResponse
    {
        return $this->actingAs($this->member, 'sanctum')->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$kind}?parent_id={$parentId}");
    }

    /**
     * 관리자 폼 데이터·메타 두 경로가 같은 코드와 같은 이유 문구로 거부하는지 단언합니다.
     *
     * @param  int  $parentId  부모 글 ID
     * @param  int  $status  기대 응답 코드
     * @param  string  $message  기대 이유 문구
     * @return void 반환값 없음
     */
    private function assertAdminFormsDenied(int $parentId, int $status, string $message): void
    {
        foreach (['form-data' => $this->adminFormData($parentId), 'form-meta' => $this->adminFormMeta($parentId)] as $kind => $response) {
            $response->assertStatus($status);
            $this->assertSame($message, $response->json('message'), "관리자 {$kind} 거부 이유");
            $this->assertNull($response->json('data.parent_post'), "관리자 {$kind} 가 부모 글을 싣지 않는다");
        }
    }

    /**
     * 대조군 — 정상 부모 글이면 관리자 폼 데이터·메타가 열린다(검사가 무조건 막는 것이 아님을 고정).
     *
     * @scenario surface=admin_post_form, access=allowed
     *
     * @effects admin_reply_form_guard_blocks_unreplyable_parent
     *
     * @return void 반환값 없음
     */
    public function test_admin_reply_forms_open_for_normal_parent(): void
    {
        $parentId = $this->createTestPost(['user_id' => $this->otherAuthor->id, 'title' => '정상 원글']);

        $this->adminFormData($parentId)->assertOk()->assertJsonPath('data.parent_id', $parentId)->assertJsonPath('data.title', 'Re: 정상 원글');
        $this->adminFormMeta($parentId)->assertOk()->assertJsonPath('data.parent_post.id', $parentId);
    }

    /**
     * 답변 사용이 꺼진 게시판이면 관리자 답변 폼 데이터·메타가 404(reply_not_allowed)다.
     *
     * @scenario surface=admin_post_form, access=denied
     *
     * @effects admin_reply_form_guard_blocks_unreplyable_parent
     *
     * @return void 반환값 없음
     */
    public function test_admin_reply_forms_blocked_when_reply_disabled(): void
    {
        $parentId = $this->createTestPost(['user_id' => $this->otherAuthor->id]);
        $this->updateBoardSettings(['use_reply' => false]);

        $this->assertAdminFormsDenied($parentId, 404, __('sirsoft-board::validation.post.reply_not_allowed'));
    }

    /**
     * 소프트 삭제된 부모 글이면 관리자 답변 폼 데이터·메타가 403(parent_id.deleted)이다.
     *
     * @scenario surface=admin_post_form, access=denied
     *
     * @effects admin_reply_form_guard_blocks_unreplyable_parent
     *
     * @return void 반환값 없음
     */
    public function test_admin_reply_forms_blocked_for_soft_deleted_parent(): void
    {
        $parentId = $this->createTestPost(['user_id' => $this->otherAuthor->id, 'deleted_at' => now()]);

        $this->assertAdminFormsDenied($parentId, 403, __('sirsoft-board::validation.post.parent_id.deleted'));
    }

    /**
     * 블라인드된 부모 글이면 관리자 답변 폼 데이터·메타가 403(parent_id.blinded)이다.
     *
     * @scenario surface=admin_post_form, access=denied
     *
     * @effects admin_reply_form_guard_blocks_unreplyable_parent
     *
     * @return void 반환값 없음
     */
    public function test_admin_reply_forms_blocked_for_blinded_parent(): void
    {
        $parentId = $this->createTestPost(['user_id' => $this->otherAuthor->id, 'status' => 'blinded']);

        $this->assertAdminFormsDenied($parentId, 403, __('sirsoft-board::validation.post.parent_id.blinded'));
    }

    /**
     * 남의 비밀글에, 비밀글을 열 수 없는 관리자(관리·비밀글 열람 권한 없음)는 답변 폼을 열 수 없다(canWriteReply) — 403(parent_id.secret).
     * 게시판 관리(admin.manage)를 받으면 같은 글에 폼이 열린다(판정이 권한으로 갈린다는 대조).
     *
     * @scenario surface=admin_post_form, access=denied
     *
     * @effects admin_reply_form_guard_blocks_unreplyable_parent
     *
     * @return void 반환값 없음
     */
    public function test_admin_reply_forms_blocked_for_unreadable_secret_parent(): void
    {
        $parentId = $this->createTestPost(['user_id' => $this->otherAuthor->id, 'is_secret' => true, 'title' => '남의 비밀글']);

        $this->assertAdminFormsDenied($parentId, 403, __('sirsoft-board::validation.post.parent_id.secret'));

        $manager = $this->createAdminUser([
            "sirsoft-board.{$this->board->slug}.admin.posts.read",
            "sirsoft-board.{$this->board->slug}.admin.posts.write",
            "sirsoft-board.{$this->board->slug}.admin.manage",
        ]);
        $manager->forceFill(['language' => 'ko'])->save();
        $this->actingAs($manager)->getJson("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts/form-data?parent_id={$parentId}")->assertOk();
    }

    /**
     * 공지 부모 글이면 관리자 답변 폼 데이터·메타가 403(parent_id.notice_not_allowed)이다.
     *
     * @scenario surface=admin_post_form, access=denied
     *
     * @effects admin_reply_form_guard_blocks_unreplyable_parent
     *
     * @return void 반환값 없음
     */
    public function test_admin_reply_forms_blocked_for_notice_parent(): void
    {
        $parentId = $this->createTestPost(['user_id' => $this->otherAuthor->id, 'is_notice' => true]);

        $this->assertAdminFormsDenied($parentId, 403, __('sirsoft-board::validation.post.parent_id.notice_not_allowed'));
    }

    /**
     * 깊이 한도(2)에 닿은 부모 글이면 관리자 답변 폼 데이터·메타가 403(parent_id.depth_exceeded)이다. 한도 바로 아래(깊이 1)는 열린다.
     *
     * @scenario surface=admin_post_form, access=denied
     *
     * @effects admin_reply_form_guard_blocks_unreplyable_parent
     *
     * @return void 반환값 없음
     */
    public function test_admin_reply_forms_blocked_when_depth_exceeded(): void
    {
        $rootId = $this->createTestPost(['user_id' => $this->otherAuthor->id, 'depth' => 0]);
        $depth1 = $this->createTestPost(['user_id' => $this->otherAuthor->id, 'parent_id' => $rootId, 'depth' => 1]);
        $depth2 = $this->createTestPost(['user_id' => $this->otherAuthor->id, 'parent_id' => $depth1, 'depth' => 2]);

        $this->adminFormData($depth1)->assertOk();
        $this->assertAdminFormsDenied($depth2, 403, trans_choice('sirsoft-board::validation.post.parent_id.depth_exceeded', 2, ['max' => 2]));
    }

    /**
     * 사용자 폼 데이터·메타도 공지 부모 글이면 답변 권한이 있어도 403(parent_id.notice_not_allowed)이다.
     *
     * @scenario surface=form_data, access=denied
     *
     * @effects notice_cannot_be_replied
     *
     * @return void 반환값 없음
     */
    public function test_user_reply_forms_blocked_for_notice_parent(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write-reply']);
        $noticeId = $this->createTestPost(['user_id' => $this->otherAuthor->id, 'is_notice' => true]);

        foreach (['form-data', 'form-meta'] as $kind) {
            $response = $this->userForm($kind, $noticeId)->assertStatus(403);
            $this->assertSame(__('sirsoft-board::validation.post.parent_id.notice_not_allowed'), $response->json('message'), "사용자 {$kind}");
        }
    }

    /**
     * 사용자 폼 데이터·메타도 깊이 한도에 닿은 부모 글이면 403(parent_id.depth_exceeded)이고, 한도 아래는 열린다.
     *
     * @scenario surface=form_data, access=denied
     *
     * @effects user_reply_form_blocks_depth_exceeded
     *
     * @return void 반환값 없음
     */
    public function test_user_reply_forms_blocked_when_depth_exceeded(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write-reply']);
        $rootId = $this->createTestPost(['user_id' => $this->otherAuthor->id, 'depth' => 0]);
        $depth1 = $this->createTestPost(['user_id' => $this->otherAuthor->id, 'parent_id' => $rootId, 'depth' => 1]);
        $depth2 = $this->createTestPost(['user_id' => $this->otherAuthor->id, 'parent_id' => $depth1, 'depth' => 2]);

        foreach (['form-data', 'form-meta'] as $kind) {
            $this->userForm($kind, $depth1)->assertOk();
            $response = $this->userForm($kind, $depth2)->assertStatus(403);
            $this->assertSame(trans_choice('sirsoft-board::validation.post.parent_id.depth_exceeded', 2, ['max' => 2]), $response->json('message'), "사용자 {$kind}");
        }
    }
}
