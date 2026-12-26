<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\FieldDefinition;
use App\Models\User;
use App\Services\FieldDefinitionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Models\Attachment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Services\PostService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostFields;
use PHPUnit\Framework\Attributes\Group;

/**
 * 글 추가 항목의 파일과 이미지
 *
 * 파일은 게시판 첨부 업로드로 올라가 글을 저장할 때 이어진다. 올리는 권한은 그 게시판의 첨부 권한, 받는 범위는 본문을 볼 수
 * 있는 사람이다. 일반 첨부 목록과 개수 상한에는 들지 않는다.
 *
 * @scenario-manifest tests/scenarios/board-post-field-files.yaml
 */
#[Group('board')]
#[Group('fields')]
#[Group('attachment')]
class PostFieldFileTest extends BoardTestCase
{
    use BuildsPostFields;

    private User $member;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'post-field-file';
    }

    /**
     * 첨부 권한이 있는 회원과 비회원으로 시작합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetPostFields();
        Storage::fake('modules');
        $this->updateBoardSettings(['use_file_upload' => true, 'max_file_count' => 1]);
        $this->setGuestPermissions(['posts.read', 'posts.write', 'attachments.upload', 'attachments.download']);
        $this->grantUserRolePermissions(['posts.read', 'posts.write', 'attachments.upload', 'attachments.download']);
        $this->member = $this->createUser();
    }

    /**
     * 파일 항목에 파일 하나를 올립니다.
     *
     * @param  string  $tempKey  임시 업로드 키
     * @param  UploadedFile  $file  파일
     * @param  string|null  $key  항목 키 (null 이면 일반 첨부)
     * @return TestResponse 응답
     */
    private function upload(string $tempKey, UploadedFile $file, ?string $key = 'photo'): TestResponse
    {
        return $this->post("/api/modules/sirsoft-board/boards/{$this->board->slug}/attachments", array_filter([
            'file' => $file,
            'temp_key' => $tempKey,
            'field_key' => $key,
        ]), ['Accept' => 'application/json']);
    }

    /**
     * 글 본문을 만듭니다.
     *
     * @param  string  $tempKey  임시 업로드 키
     * @param  array<string, mixed>  $extra  덧붙일 값
     * @return array<string, mixed> 요청 본문
     */
    private function body(string $tempKey, array $extra = []): array
    {
        return array_merge(['title' => '파일 항목 글', 'content' => '파일 항목을 시험하는 본문입니다.', 'temp_key' => $tempKey], $extra);
    }

    /**
     * 사진 항목을 만듭니다.
     *
     * @param  array<string, mixed>  $attributes  덮어쓸 속성
     * @return FieldDefinition 항목
     */
    private function photo(array $attributes = []): FieldDefinition
    {
        return $this->definePostField('photo', 'image', array_merge(['name' => ['ko' => '대표 사진'], 'constraints' => ['max_count' => 2]], $attributes));
    }

    /**
     * 회원이 올린 항목 파일이 글 보기와 수정 폼에 실리고, 일반 첨부와 섞이지 않는다.
     *
     * @scenario case=member_write
     *
     * @effects field_files_linked_to_post, field_files_kept_out_of_attachments
     *
     * @return void 반환값 없음
     */
    public function test_member_field_files_are_linked_and_separate_from_attachments(): void
    {
        $this->photo();
        $this->actingAs($this->member);
        $key = (string) Str::uuid();

        $this->upload($key, UploadedFile::fake()->image('a.jpg', 40, 30))->assertCreated();
        $this->upload($key, UploadedFile::fake()->image('b.png', 40, 30))->assertCreated();
        // 게시판 첨부 상한(1개)은 항목 파일을 세지 않는다
        $this->upload($key, UploadedFile::fake()->image('c.jpg'), null)->assertCreated();

        $id = $this->postJson($this->postsUrl(), $this->body($key))->assertCreated()->json('data.id');

        $show = $this->getJson($this->postsUrl("/{$id}"))->assertOk();
        $this->assertSame(['c.jpg'], array_column($show->json('data.attachments'), 'original_filename'));
        $field = $show->json('data.extra_fields.0');
        $this->assertSame(['photo', 'image', 'a.jpg, b.png'], [$field['key'], $field['type'], $field['display_value']]);
        $this->assertSame(['a.jpg', 'b.png'], array_column($field['value'], 'original_filename'));
        $this->assertSame(1, (int) Post::find($id)->attachments_count);

        $files = Attachment::where('post_id', $id)->where('field_key', 'photo')->get();
        $this->assertCount(2, $files);
        foreach ($files as $file) {
            $this->assertStringNotContainsString('/temp/', $file->path);
            Storage::disk('modules')->assertExists('sirsoft-board/attachments/'.$file->path);
        }

        $form = $this->getJson($this->postsUrl("/form-data?post_id={$id}"))->assertOk();
        $this->assertSame(['a.jpg', 'b.png'], array_column($form->json('data.post_field_values.photo'), 'original_filename'));
    }

    /**
     * 비회원도 첨부 권한이 있으면 올리고, 남의 임시 키로 올린 파일은 가져오지 못한다.
     *
     * @scenario case=guest_write
     *
     * @effects field_files_linked_to_post
     *
     * @return void 반환값 없음
     */
    public function test_guest_uploads_with_attachment_permission(): void
    {
        $this->photo(['required' => true]);
        $guest = ['author_name' => '손님', 'password' => 'pass1234'];

        $key = (string) Str::uuid();
        $this->upload($key, UploadedFile::fake()->image('guest.jpg'))->assertCreated();
        $this->postJson($this->postsUrl(), $this->body((string) Str::uuid(), $guest))
            ->assertStatus(422)->assertJsonValidationErrors(['post_fields.photo']);
        $id = $this->postJson($this->postsUrl(), $this->body($key, $guest))->assertCreated()->json('data.id');

        $this->assertSame('guest.jpg', $this->getJson($this->postsUrl("/{$id}"))->json('data.extra_fields.0.display_value'));
    }

    /**
     * 첨부 권한이 없으면 파일 칸이 계약에 없고, 필수 항목이어도 글을 쓸 수 있고, 올릴 수 없다.
     *
     * @scenario case=no_permission
     *
     * @effects field_files_follow_attachment_permission
     *
     * @return void 반환값 없음
     */
    public function test_field_is_hidden_without_upload_permission(): void
    {
        $this->photo(['required' => true]);
        $this->definePostField('memo', 'text');
        $this->setGuestPermissions(['posts.read', 'posts.write']);

        $this->assertSame(['memo'], array_column($this->getJson($this->postsUrl('/form-meta'))->assertOk()->json('data.board.post_fields'), 'key'));
        $this->upload((string) Str::uuid(), UploadedFile::fake()->image('x.jpg'))->assertStatus(401);
        $this->postJson($this->postsUrl(), $this->body((string) Str::uuid(), ['author_name' => '손님', 'password' => 'pass1234']))->assertCreated();
    }

    /**
     * 항목의 확장자, 개수 제한과 없는 항목을 거절하고, 게시판 첨부를 꺼도 파일 항목은 쓸 수 있다.
     *
     * @scenario case=limits
     *
     * @effects field_file_limits_enforced
     *
     * @return void 반환값 없음
     */
    public function test_upload_follows_field_limits(): void
    {
        $this->photo(['constraints' => ['max_count' => 1, 'max_size_mb' => 1]]);
        $this->definePostField('memo', 'text');
        $this->updateBoardSettings(['use_file_upload' => false]);
        $this->actingAs($this->member);
        $key = (string) Str::uuid();

        $this->upload($key, UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'))->assertStatus(422)->assertJsonValidationErrors(['file']);
        $this->upload($key, UploadedFile::fake()->image('big.jpg')->size(2048))->assertStatus(422)->assertJsonValidationErrors(['file']);
        $this->upload($key, UploadedFile::fake()->image('a.jpg'), 'memo')->assertStatus(422)->assertJsonValidationErrors(['field_key']);
        $this->upload($key, UploadedFile::fake()->image('a.jpg'), 'nothing')->assertStatus(422)->assertJsonValidationErrors(['field_key']);
        $this->upload($key, UploadedFile::fake()->image('a.jpg'))->assertCreated();
        $this->upload($key, UploadedFile::fake()->image('b.jpg'))->assertStatus(422)->assertJsonValidationErrors(['file']);
        // 일반 첨부는 게시판 설정대로 막힌다
        $this->upload($key, UploadedFile::fake()->image('c.jpg'), null)->assertForbidden();
    }

    /**
     * 수정에서 파일을 지우고 새로 올리면 그 결과가 값이 되고, 필수 항목의 파일을 모두 지우면 저장을 거절한다.
     *
     * @scenario case=member_edit
     *
     * @effects field_files_replaced_on_edit
     *
     * @return void 반환값 없음
     */
    public function test_edit_replaces_files_and_required_is_enforced(): void
    {
        $this->photo(['required' => true, 'constraints' => ['max_count' => 1]]);
        $this->actingAs($this->member);
        $key = (string) Str::uuid();
        $first = $this->upload($key, UploadedFile::fake()->image('a.jpg'))->assertCreated()->json('data.data.id');
        $id = $this->postJson($this->postsUrl(), $this->body($key))->assertCreated()->json('data.id');

        // 손대지 않은 수정은 파일을 그대로 둔다
        $this->putJson($this->postsUrl("/{$id}"), $this->body((string) Str::uuid(), ['title' => '제목만 고침']))->assertOk();
        $this->assertSame('a.jpg', $this->getJson($this->postsUrl("/{$id}"))->json('data.extra_fields.0.display_value'));

        // 이미 한 개가 있는 글에 또 올려 저장하면 개수 제한에 걸린다
        $extra = (string) Str::uuid();
        $this->upload($extra, UploadedFile::fake()->image('b.jpg'))->assertCreated();
        $this->putJson($this->postsUrl("/{$id}"), $this->body($extra))->assertStatus(422)->assertJsonValidationErrors(['post_fields.photo']);

        $this->deleteJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/attachments/{$first}")->assertOk();
        $this->putJson($this->postsUrl("/{$id}"), $this->body((string) Str::uuid()))->assertStatus(422)->assertJsonValidationErrors(['post_fields.photo']);
        $this->putJson($this->postsUrl("/{$id}"), $this->body($extra))->assertOk();
        $this->assertSame('b.jpg', $this->getJson($this->postsUrl("/{$id}"))->json('data.extra_fields.0.display_value'));
    }

    /**
     * 비회원도 비밀번호를 확인하고 자기 글의 파일을 바꾼다 — 확인하지 않으면 바뀌지 않는다.
     *
     * @scenario case=guest_edit
     *
     * @effects field_files_replaced_on_edit
     *
     * @return void 반환값 없음
     */
    public function test_guest_edits_own_files_after_password(): void
    {
        $this->photo();
        $guest = ['author_name' => '손님', 'password' => 'pass1234'];
        $key = (string) Str::uuid();
        $this->upload($key, UploadedFile::fake()->image('a.jpg'))->assertCreated();
        $id = $this->postJson($this->postsUrl(), $this->body($key, $guest))->assertCreated()->json('data.id');

        $next = (string) Str::uuid();
        $this->upload($next, UploadedFile::fake()->image('b.jpg'))->assertCreated();
        $denied = $this->putJson($this->postsUrl("/{$id}"), $this->body($next, ['author_name' => '손님', 'password' => 'wrong123']));
        $this->assertGreaterThanOrEqual(400, $denied->status());
        $this->assertSame('a.jpg', $this->getJson($this->postsUrl("/{$id}"))->json('data.extra_fields.0.display_value'));

        $token = $this->postJson($this->postsUrl("/{$id}/verify-password-for-modify"), ['password' => 'pass1234'])->assertOk()->json('data.verification_token');
        $this->putJson($this->postsUrl("/{$id}"), $this->body($next, ['author_name' => '손님', 'verification_token' => $token]))->assertOk();
        $this->assertSame('a.jpg, b.jpg', $this->getJson($this->postsUrl("/{$id}"))->json('data.extra_fields.0.display_value'));
    }

    /**
     * 비밀글의 항목 파일은 본문을 볼 수 있는 사람만 본다 — 응답에도 없고 주소를 알아도 받지 못한다.
     *
     * @scenario case=secret
     *
     * @effects field_files_follow_body_gate
     *
     * @return void 반환값 없음
     */
    public function test_secret_post_files_follow_body_gate(): void
    {
        $this->updateBoardSettings(['secret_mode' => 'enabled']);
        $this->photo();
        $this->actingAs($this->member);
        $key = (string) Str::uuid();
        $this->upload($key, UploadedFile::fake()->image('secret.jpg', 40, 30))->assertCreated();
        $id = $this->postJson($this->postsUrl(), $this->body($key, ['is_secret' => true]))->assertCreated()->json('data.id');
        $file = Attachment::where('post_id', $id)->where('field_key', 'photo')->firstOrFail();
        $url = "/api/modules/sirsoft-board/boards/{$this->board->slug}/attachment/{$file->hash}";

        $own = $this->getJson($this->postsUrl("/{$id}"))->assertOk()->json('data.extra_fields.0.value.0');
        $this->assertStringContainsString('signature=', $own['preview_url']);
        $this->get($url)->assertOk();

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->createUser());
        $this->assertSame([], $this->getJson($this->postsUrl("/{$id}"))->json('data.extra_fields') ?? []);
        $this->assertContains($this->get($url, ['Accept' => 'application/json'])->status(), [401, 403, 404]);
        $this->assertContains($this->get($url.'/preview', ['Accept' => 'application/json'])->status(), [401, 403, 404]);
    }

    /**
     * 항목을 지우면 사용 글 수를 알리고 파일도 지우며, 글을 영구히 지우면 파일이 남지 않는다.
     *
     * @scenario case=purge
     *
     * @effects field_files_purged
     *
     * @return void 반환값 없음
     */
    public function test_files_are_removed_with_field_and_post(): void
    {
        $photo = $this->photo();
        $this->definePostField('doc', 'file');
        $this->actingAs($this->member);
        $ids = [];
        foreach ([1, 2] as $n) {
            $key = (string) Str::uuid();
            $this->upload($key, UploadedFile::fake()->image("p{$n}.jpg"))->assertCreated();
            $this->upload($key, UploadedFile::fake()->create("d{$n}.pdf", 10, 'application/pdf'), 'doc');
            $ids[] = $this->postJson($this->postsUrl(), $this->body($key))->assertCreated()->json('data.id');
        }

        $service = app(FieldDefinitionService::class);
        $this->assertSame(2, $service->valuesCount($photo));
        $service->delete($photo);
        $this->assertSame(0, Attachment::withTrashed()->whereIn('post_id', $ids)->where('field_key', 'photo')->count());

        app(PostService::class)->purgePostsWithReplies($this->board->id, $ids);
        $this->assertSame(0, Attachment::withTrashed()->whereIn('post_id', $ids)->count());
    }

    /**
     * 파일 항목은 목록 표시, 검색, 정렬 대상이 되지 않는다.
     *
     * @scenario case=limits
     *
     * @effects field_files_not_listed_or_sorted
     *
     * @return void 반환값 없음
     */
    public function test_file_field_is_not_listed_searched_or_sorted(): void
    {
        $this->photo(['admin_list_column' => true, 'admin_searchable' => true]);
        $fields = app(PostFields::class);

        $this->assertSame(['post_field_list' => [], 'post_field_search' => []], $fields->boardSummary($this->board));
        $this->assertSame([], $fields->sortOptions($this->board));
    }

    /**
     * 비밀번호를 확인한 비회원은 자기 글의 항목 파일을 지우고 새 파일로 바꾼다. 확인하지 않았거나 다른 글의 확인 토큰이면 거절하고,
     * 일반 첨부는 종전대로 지우지 못한다.
     *
     * @scenario case=guest_edit
     *
     * @effects guest_replaces_field_file_after_password, guest_delete_needs_verification, guest_attachment_rule_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_verified_guest_replaces_the_only_file(): void
    {
        $this->photo(['constraints' => ['max_count' => 1]]);
        $guest = ['author_name' => '손님', 'password' => 'pass1234'];
        $write = function (string $name) use ($guest): array {
            $key = (string) Str::uuid();
            $file = $this->upload($key, UploadedFile::fake()->image($name))->assertCreated()->json('data.data.id');
            $attachment = $this->upload($key, UploadedFile::fake()->image("plain-{$name}"), null)->assertCreated()->json('data.data.id');
            $id = $this->postJson($this->postsUrl(), $this->body($key, $guest))->assertCreated()->json('data.id');

            return [$id, $file, $attachment];
        };
        [$id, $file, $attachment] = $write('a.jpg');
        [$otherId] = $write('x.jpg');
        $verify = fn (int $postId) => $this->postJson($this->postsUrl("/{$postId}/verify-password-for-modify"), ['password' => 'pass1234'])->assertOk()->json('data.verification_token');
        $delete = fn (int $attachmentId, ?string $token) => $this->deleteJson(
            "/api/modules/sirsoft-board/boards/{$this->board->slug}/attachments/{$attachmentId}",
            [],
            $token === null ? [] : [PostService::VERIFY_TOKEN_HEADER => $token],
        );

        $delete($file, null)->assertForbidden();
        $delete($file, $verify($otherId))->assertForbidden();
        // 비밀번호를 직접 실어 맞혀 보는 길은 열지 않는다(이 주소에는 시도 횟수 제한이 없다)
        $this->deleteJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/attachments/{$file}", ['password' => 'pass1234'])->assertForbidden();

        $token = $verify($id);
        $delete($attachment, $token)->assertForbidden();
        $delete($file, $token)->assertOk();

        $next = (string) Str::uuid();
        $this->upload($next, UploadedFile::fake()->image('b.jpg'))->assertCreated();
        // 지운 뒤에도 같은 토큰으로 저장한다
        $this->putJson($this->postsUrl("/{$id}"), $this->body($next, ['author_name' => '손님', 'verification_token' => $token]))->assertOk();
        $this->assertSame('b.jpg', $this->getJson($this->postsUrl("/{$id}"))->json('data.extra_fields.0.display_value'));
    }

    /**
     * 삭제된 글의 항목 파일은 본문을 볼 수 있는 관리자에게 다른 값과 함께 보이고, 글쓴이가 먼저 지운 파일은 나오지 않는다.
     * 항목 삭제 창의 글 수에도 들어간다 — 항목을 지우면 그 파일도 함께 파기되기 때문이다.
     *
     * @scenario case=deleted_post
     *
     * @effects deleted_post_files_shown_to_manager, deleted_posts_counted_before_purge
     *
     * @return void 반환값 없음
     */
    public function test_deleted_post_files_are_shown_and_counted(): void
    {
        $photo = $this->photo();
        $this->actingAs($this->member);
        $key = (string) Str::uuid();
        $removed = $this->upload($key, UploadedFile::fake()->image('old.jpg'))->assertCreated()->json('data.data.id');
        $this->upload($key, UploadedFile::fake()->image('a.jpg'))->assertCreated();
        $id = $this->postJson($this->postsUrl(), $this->body($key))->assertCreated()->json('data.id');
        $this->deleteJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/attachments/{$removed}")->assertOk();
        $this->deleteJson($this->postsUrl("/{$id}"))->assertOk();

        $slug = $this->board->slug;
        $manager = $this->createAdminUser(["sirsoft-board.{$slug}.admin.posts.read", "sirsoft-board.{$slug}.admin.manage"]);
        $this->resetPermissionMiddlewareCache();
        $fields = $this->actingAs($manager)->getJson("/api/modules/sirsoft-board/admin/board/{$slug}/posts/{$id}")->assertOk()->json('data.extra_fields');
        $this->assertSame(['a.jpg'], array_column($fields, 'display_value'));

        $this->assertSame(1, app(FieldDefinitionService::class)->valuesCount($photo));
    }
}
