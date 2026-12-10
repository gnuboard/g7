<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Sirsoft\Board\Enums\TriggerType;
use Modules\Sirsoft\Board\Http\Resources\PostResource;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 첨부 파일 설명 테스트
 *
 * 저장은 글 저장 본문의 attachment_descriptions(첨부 ID → 설명)로 한다(S11).
 *
 * 검증 목적:
 * - 새 글·기존 글 모두 같은 경로로 설명을 저장하고, 빈 값은 null 로 지운다
 * - 그 글에 묶이지 않은 첨부(남의 임시 첨부·다른 글 첨부) ID 는 조용히 건너뛴다
 * - 255자 상한(256자 422)
 * - 게시판 파일 설명 사용이 꺼졌으면 보낸 설명은 무시하고 사용자 응답 description 은 null(관리자 응답은 저장값)
 * - 첨부 업로드 권한이 없는 사람은 설명도 바꿀 수 없다
 * - 비밀글 게이트: 잠긴 비밀글은 첨부(설명 포함)를 싣지 않는다
 */
class AttachmentDescriptionTest extends BoardTestCase
{
    /** 작성자 회원 */
    private User $member;

    /**
     * 테스트 게시판 슬러그를 반환합니다.
     *
     * @return string 게시판 슬러그
     */
    protected function getTestBoardSlug(): string
    {
        return 'attachment-description';
    }

    /**
     * 첨부와 파일 설명을 켠 게시판 속성을 반환합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return array<string, mixed> 게시판 속성
     */
    protected function getDefaultBoardAttributes(string $slug): array
    {
        return [
            'slug' => $slug,
            'name' => ['ko' => '파일 설명 게시판', 'en' => 'File Description Board'],
            'is_active' => true,
            'secret_mode' => 'enabled',
            'blocked_keywords' => [],
            'use_file_upload' => true,
            'max_file_count' => 5,
            'use_file_description' => true,
        ];
    }

    /**
     * 공개 디스크를 가짜로 바꾸고 회원 권한과 작성자를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->grantUserRolePermissions(['posts.read', 'posts.write', 'attachments.upload']);
        $this->member = $this->createUser();
    }

    /**
     * 새 글 저장 본문으로 설명을 저장하고, 남이 올린 임시 첨부의 설명은 건너뛴다.
     *
     * @scenario case=store_saves_descriptions_and_skips_foreign_attachment
     *
     * @effects description_saved_from_post_body, foreign_attachment_description_ignored
     *
     * @return void 반환값 없음
     */
    public function test_store_saves_descriptions_and_skips_foreign_attachment(): void
    {
        $other = $this->createUser();
        $mine = $this->uploadTemp($this->member, 'mine.txt');
        $foreign = $this->uploadTemp($other, 'foreign.txt');

        $postId = (int) $this->actingAs($this->member)->postJson($this->postsUrl(), $this->payload([
            'attachment_ids' => [$mine],
            'attachment_descriptions' => [$mine => '  내 파일 설명  ', $foreign => '남의 파일 설명'],
        ]))->assertStatus(201)->json('data.id');

        $this->assertSame('내 파일 설명', $this->description($mine));
        $this->assertSame($postId, (int) DB::table('board_attachments')->where('id', $mine)->value('post_id'));
        $this->assertNull($this->description($foreign), '그 글에 묶이지 않은 첨부의 설명은 바꾸지 않는다');
    }

    /**
     * 기존 글 수정 본문으로 설명을 바꾸고 빈 값은 null 로 지운다. 다른 글의 첨부 ID 는 건너뛴다.
     *
     * @scenario case=update_changes_and_clears_descriptions
     *
     * @effects description_saved_from_post_body, blank_description_cleared, foreign_attachment_description_ignored
     *
     * @return void 반환값 없음
     */
    public function test_update_changes_and_clears_descriptions(): void
    {
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null]);
        $first = $this->attachToPost($postId, 'a.txt', '처음 설명');
        $second = $this->attachToPost($postId, 'b.txt', '지울 설명');
        $otherPostId = $this->createTestPost(['title' => '다른 글']);
        $otherAttachment = $this->attachToPost($otherPostId, 'c.txt', '다른 글 설명');

        $this->actingAs($this->member)->putJson($this->postsUrl($postId), $this->payload([
            'attachment_descriptions' => [$first => '고친 설명', $second => '   ', $otherAttachment => '가로채기'],
        ]))->assertOk();

        $this->assertSame('고친 설명', $this->description($first));
        $this->assertNull($this->description($second));
        $this->assertSame('다른 글 설명', $this->description($otherAttachment));
    }

    /**
     * 설명은 255자까지 — 256자는 422 이고 저장값은 그대로다.
     *
     * @scenario case=description_length_limit_is_255
     *
     * @effects description_over_255_rejected
     *
     * @return void 반환값 없음
     */
    public function test_description_length_limit_is_255(): void
    {
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null]);
        $id = $this->attachToPost($postId, 'a.txt', '원래 설명');

        $this->actingAs($this->member)->putJson($this->postsUrl($postId), $this->payload([
            'attachment_descriptions' => [$id => str_repeat('가', 256)],
        ]))->assertStatus(422)->assertJsonValidationErrors(["attachment_descriptions.{$id}"]);
        $this->assertSame('원래 설명', $this->description($id));

        $this->actingAs($this->member)->putJson($this->postsUrl($postId), $this->payload([
            'attachment_descriptions' => [$id => str_repeat('가', 255)],
        ]))->assertOk();
        $this->assertSame(str_repeat('가', 255), $this->description($id));
    }

    /**
     * 파일 설명 사용이 꺼졌으면 보낸 설명은 무시하고 사용자 응답은 null, 관리자 응답은 저장값을 싣는다.
     *
     * @scenario case=disabled_board_ignores_input_and_nulls_user_response
     *
     * @effects description_ignored_when_disabled, user_response_description_null_when_disabled, admin_response_description_kept
     *
     * @return void 반환값 없음
     */
    public function test_disabled_board_ignores_input_and_nulls_user_response(): void
    {
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null]);
        $id = $this->attachToPost($postId, 'a.txt', '저장된 설명');
        $this->updateBoardSettings(['use_file_description' => false]);

        $this->actingAs($this->member)->putJson($this->postsUrl($postId), $this->payload([
            'attachment_descriptions' => [$id => '꺼진 뒤 보낸 설명'],
        ]))->assertOk();
        $this->assertSame('저장된 설명', $this->description($id));

        $this->actingAs($this->member)->getJson($this->postsUrl($postId))
            ->assertOk()
            ->assertJsonPath('data.attachments.0.id', $id)
            ->assertJsonPath('data.attachments.0.description', null);

        $admin = $this->boardAdminWith(['admin.posts.read']);
        $this->actingAs($admin)
            ->getJson("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts/{$postId}")
            ->assertOk()
            ->assertJsonPath('data.attachments.0.description', '저장된 설명');

        $this->updateBoardSettings(['use_file_description' => true]);
        $this->actingAs($this->member)->getJson($this->postsUrl($postId))
            ->assertOk()
            ->assertJsonPath('data.attachments.0.description', '저장된 설명');
    }

    /**
     * 첨부 업로드 권한이 없는 사람은 설명을 바꿀 수 없다 (글 수정은 통과).
     *
     * @scenario case=member_without_upload_permission_cannot_change_description
     *
     * @effects description_ignored_without_upload_permission
     *
     * @return void 반환값 없음
     */
    public function test_member_without_upload_permission_cannot_change_description(): void
    {
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null]);
        $id = $this->attachToPost($postId, 'a.txt', '운영자 설명');

        $permissionId = Permission::where('identifier', "sirsoft-board.{$this->board->slug}.attachments.upload")->value('id');
        Role::where('identifier', 'user')->first()->permissions()->detach($permissionId);

        $this->actingAs($this->member)->putJson($this->postsUrl($postId), $this->payload([
            'title' => '제목만 바뀐다',
            'attachment_descriptions' => [$id => '권한 없이 바꾼 설명'],
        ]))->assertOk();

        $this->assertSame('운영자 설명', $this->description($id));
        $this->assertSame('제목만 바뀐다', DB::table('board_posts')->where('id', $postId)->value('title'));
    }

    /**
     * 잠긴 비밀글은 첨부를 싣지 않아 설명도 새지 않는다. 작성자 본인은 설명을 받는다.
     *
     * @scenario case=secret_post_hides_descriptions
     *
     * @effects description_hidden_behind_secret_gate
     *
     * @return void 반환값 없음
     */
    public function test_secret_post_hides_descriptions(): void
    {
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null, 'is_secret' => true]);
        $this->attachToPost($postId, 'a.txt', '비밀 설명 문구');

        $locked = $this->getJson($this->postsUrl($postId))->assertOk();
        $this->assertSame([], $locked->json('data.attachments') ?? []);
        $this->assertStringNotContainsString('비밀 설명 문구', $locked->getContent());

        $this->actingAs($this->member)->getJson($this->postsUrl($postId))
            ->assertOk()
            ->assertJsonPath('data.attachments.0.description', '비밀 설명 문구');
    }

    /**
     * 관리자 글 수정 본문으로도 설명을 저장한다.
     *
     * @scenario case=admin_update_saves_description
     *
     * @effects description_saved_from_post_body
     *
     * @return void 반환값 없음
     */
    public function test_admin_update_saves_description(): void
    {
        $postId = $this->createTestPost();
        $id = $this->attachToPost($postId, 'a.txt', null);
        $admin = $this->boardAdminWith(['admin.posts.read', 'admin.posts.write', 'admin.manage', 'admin.attachments.upload']);

        $this->actingAs($admin)
            ->putJson("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts/{$postId}", $this->payload([
                'attachment_descriptions' => [$id => '관리자 설명'],
            ]))
            ->assertOk();

        $this->assertSame('관리자 설명', $this->description($id));
    }

    /**
     * 관리자 첨부 업로드 권한이 없는 관리자는 글 수정 본문으로 설명을 바꿀 수 없다 (글 수정은 통과, 저장된 설명 보존).
     *
     * @scenario case=admin_without_upload_permission_cannot_change_description
     *
     * @effects description_ignored_without_upload_permission
     *
     * @return void 반환값 없음
     */
    public function test_admin_without_upload_permission_cannot_change_description(): void
    {
        // 관리자 본인 글 — 남의 글 수정은 게시판 관리 권한이 따로 필요하다
        $admin = $this->boardAdminWith(['admin.posts.read', 'admin.posts.write']);
        $postId = $this->createTestPost(['user_id' => $admin->id, 'author_name' => null]);
        $id = $this->attachToPost($postId, 'a.txt', '저장된 설명');

        $this->actingAs($admin)
            ->putJson("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts/{$postId}", $this->payload([
                'title' => '관리자가 제목만 바꾼다',
                'attachment_descriptions' => [$id => '업로드 권한 없이 바꾼 설명'],
            ]))
            ->assertOk();

        $this->assertSame('저장된 설명', $this->description($id));
        $this->assertSame('관리자가 제목만 바꾼다', DB::table('board_posts')->where('id', $postId)->value('title'));
    }

    /**
     * 삭제된 글의 첨부 설명 — 글 삭제로 함께 숨겨진(cascade) 첨부만 실리고 설명은 게시판 설정을 따른다.
     * 사용자가 직접 지운 첨부는 설명과 함께 빠진다 (리소스 직렬화 — 목록·답글에 실리는 경로와 같은 판정).
     *
     * @scenario case=deleted_post_cascade_attachment_description
     *
     * @effects deleted_post_description_follows_attachment_gate
     *
     * @return void 반환값 없음
     */
    public function test_deleted_post_cascade_attachment_description(): void
    {
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null, 'deleted_at' => now()]);
        $cascadeId = $this->attachToPost($postId, 'cascade.txt', '함께 숨겨진 첨부 설명');
        $userDeletedId = $this->attachToPost($postId, 'removed.txt', '직접 지운 첨부 설명');
        DB::table('board_attachments')->where('id', $cascadeId)
            ->update(['deleted_at' => now(), 'trigger_type' => TriggerType::Cascade->value]);
        DB::table('board_attachments')->where('id', $userDeletedId)
            ->update(['deleted_at' => now(), 'trigger_type' => TriggerType::User->value]);

        $on = $this->serializeDeletedPostAttachments($postId);
        $this->assertStringContainsString('함께 숨겨진 첨부 설명', $on, '글 삭제로 숨겨진 첨부는 설명과 함께 실린다');
        $this->assertStringNotContainsString('직접 지운 첨부 설명', $on, '직접 지운 첨부는 설명도 실리지 않는다');

        $this->updateBoardSettings(['use_file_description' => false]);
        $off = $this->serializeDeletedPostAttachments($postId);
        $this->assertStringContainsString('cascade.txt', $off, '설정을 꺼도 첨부 자체는 실린다');
        $this->assertStringNotContainsString('함께 숨겨진 첨부 설명', $off, '설명 사용이 꺼지면 삭제 글의 첨부 설명도 실리지 않는다');
    }

    /**
     * 삭제된 글을 작성자 시점으로 직렬화해 첨부 부분을 JSON 문자열로 돌려줍니다.
     *
     * @param  int  $postId  글 ID
     * @return string 첨부 목록 JSON
     */
    private function serializeDeletedPostAttachments(int $postId): string
    {
        $post = Post::withTrashed()
            ->with(['board', 'attachments' => fn ($query) => $query->withTrashed()])
            ->findOrFail($postId);
        $this->actingAs($this->member);
        $request = Request::create("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}");
        $array = (new PostResource($post))->toArray($request);

        // 첨부 리소스를 이 요청으로 직접 푼다 — json_encode 에 맡기면 컨테이너의 요청(시험 내내 같은 객체)에 남은
        // 게시판 설정 메모를 다시 읽어, 설정을 바꾼 뒤의 두 번째 직렬화가 앞의 값을 본다
        $attachments = array_map(fn ($resource) => $resource->toArray($request), $array['attachments']);

        return (string) json_encode($attachments, JSON_UNESCAPED_UNICODE);
    }

    // =========================================================================
    // 도우미
    // =========================================================================

    /**
     * 회원이 글 없이 첨부를 올리고(임시) 그 ID 를 돌려줍니다.
     *
     * @param  User  $user  올리는 회원
     * @param  string  $name  파일 이름
     * @return int 첨부 ID
     */
    private function uploadTemp(User $user, string $name): int
    {
        return (int) $this->actingAs($user)->postJson(
            "/api/modules/sirsoft-board/boards/{$this->board->slug}/attachments",
            ['file' => UploadedFile::fake()->image(str_replace('.txt', '.png', $name))]
        )->assertStatus(201)->json('data.data.id');
    }

    /**
     * 글에 묶인 첨부 행을 직접 넣습니다.
     *
     * @param  int  $postId  글 ID
     * @param  string  $name  파일 이름
     * @param  string|null  $description  설명
     * @return int 첨부 ID
     */
    private function attachToPost(int $postId, string $name, ?string $description): int
    {
        static $sequence = 0;
        $sequence++;

        return (int) DB::table('board_attachments')->insertGetId([
            'board_id' => $this->board->id,
            'post_id' => $postId,
            'hash' => substr(md5($postId.'-'.$name.'-'.$sequence.'-'.uniqid('', true)), 0, 12),
            'original_filename' => $name,
            'stored_filename' => $sequence.'-'.$name,
            'disk' => 'public',
            'path' => "attachments/{$sequence}-{$name}",
            'mime_type' => 'text/plain',
            'size' => 10,
            'collection' => 'attachments',
            'order' => $sequence,
            'description' => $description,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * DB 의 첨부 설명을 읽습니다.
     *
     * @param  int  $id  첨부 ID
     * @return string|null 설명
     */
    private function description(int $id): ?string
    {
        return DB::table('board_attachments')->where('id', $id)->value('description');
    }

    /**
     * 글 저장 본문을 만듭니다.
     *
     * @param  array<string, mixed>  $overrides  덮어쓸 필드
     * @return array<string, mixed> 요청 본문
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => '파일 설명 시험 글',
            'content' => '파일 설명 시험 본문은 열 글자 이상이어야 합니다.',
        ], $overrides);
    }

    /**
     * 사용자 게시글 API URL 을 만듭니다.
     *
     * @param  int|null  $postId  게시글 ID
     * @return string API 주소
     */
    private function postsUrl(?int $postId = null): string
    {
        $base = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts";

        return $postId === null ? $base : "{$base}/{$postId}";
    }

    /**
     * 이 게시판의 관리자 권한을 가진 관리자를 만듭니다.
     *
     * @param  array<int, string>  $actions  게시판 권한 키 목록
     * @return User 관리자
     */
    private function boardAdminWith(array $actions): User
    {
        $role = Role::create([
            'identifier' => 'description_admin_'.uniqid(),
            'name' => ['ko' => '설명 관리자', 'en' => 'Description Admin'],
            'is_active' => true,
        ]);

        foreach ($actions as $action) {
            $identifier = "sirsoft-board.{$this->board->slug}.{$action}";
            $permission = Permission::firstOrCreate(
                ['identifier' => $identifier],
                ['name' => ['ko' => $identifier, 'en' => $identifier], 'type' => 'admin']
            );
            $role->permissions()->attach($permission->id, ['scope_type' => null, 'granted_at' => now()]);
        }

        $user = User::factory()->create(['status' => 'active']);
        $user->roles()->attach($role->id);
        $this->resetPermissionMiddlewareCache();

        return $user->fresh();
    }
}
