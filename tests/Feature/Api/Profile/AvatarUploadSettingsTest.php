<?php

namespace Tests\Feature\Api\Profile;

use App\Http\Requests\User\UploadAvatarRequest;
use App\Http\Resources\UserResource;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 프로필 이미지 — 올리기 권한, 용량 설정, 가로·세로 자동 축소, 오류 문구, `can_upload_avatar` (7.2.2).
 */
class AvatarUploadSettingsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 역할을 시딩하고 첨부 디스크를 가짜로 바꾼다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('attachments');
        Storage::fake('local');
    }

    /**
     * 기본 user 역할 회원을 만듭니다.
     *
     * @return User 회원
     */
    private function member(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('identifier', 'user')->value('id'), ['assigned_at' => now(), 'assigned_by' => null]);

        return $user->fresh();
    }

    /**
     * 회원 토큰으로 요청할 준비를 합니다.
     *
     * @param  User  $user  회원
     * @return static 요청
     */
    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('t')->plainTextToken);
    }

    /**
     * user 역할에서 권한을 떼면 올리기는 403, 지우기는 권한 없이 된다. 본인 응답의 `can_upload_avatar` 도 따른다.
     *
     * @scenario case=avatar_permission
     *
     * @effects avatar_upload_forbidden_without_permission, avatar_delete_allowed_without_permission, can_upload_avatar_reflects_permission
     *
     * @return void 반환값 없음
     */
    public function test_upload_requires_permission_but_delete_does_not(): void
    {
        $user = $this->member();
        $this->as($user)->getJson('/api/me')->assertOk()->assertJsonPath('data.can_upload_avatar', true);
        $this->as($user)->postJson('/api/me/avatar', ['avatar' => UploadedFile::fake()->image('a.png', 50, 50)])->assertOk();

        $permission = Permission::where('identifier', UserResource::AVATAR_UPLOAD_PERMISSION)->firstOrFail();
        Role::where('identifier', 'user')->firstOrFail()->permissions()->detach($permission->id);
        $user = $user->fresh();
        $user->flushPermissionCaches();

        $this->as($user)->getJson('/api/me')->assertOk()->assertJsonPath('data.can_upload_avatar', false);
        $this->as($user)->postJson('/api/me/avatar', ['avatar' => UploadedFile::fake()->image('b.png', 50, 50)])->assertForbidden();
        $this->as($user)->deleteJson('/api/me/avatar')->assertOk();
    }

    /**
     * 최대 용량 설정이 서버 검증에 쓰이고 오류 문구가 그 값을 사람 단위로 알린다.
     *
     * @scenario case=avatar_size_setting
     *
     * @effects avatar_max_size_follows_setting, avatar_error_message_shows_setting
     *
     * @return void 반환값 없음
     */
    public function test_max_size_follows_setting(): void
    {
        config(['g7_settings.core.member.avatar_max_size_kb' => 512]);
        $user = $this->member();

        $response = $this->as($user)->postJson('/api/me/avatar', ['avatar' => UploadedFile::fake()->image('big.png', 10, 10)->size(600)]);
        $response->assertStatus(422)->assertJsonValidationErrors(['avatar']);
        $this->assertStringContainsString('512KB', $response->json('errors.avatar.0'));

        $this->as($user)->postJson('/api/me/avatar', ['avatar' => UploadedFile::fake()->image('ok.png', 10, 10)->size(400)])->assertOk();

        config(['g7_settings.core.member.avatar_max_size_kb' => 2048]);
        $this->assertStringContainsString('2MB', __('user.validation.avatar_max', ['size' => UploadAvatarRequest::humanSize(2048)]));
    }

    /**
     * 최대 가로·세로가 있으면 거부하지 않고 비율을 지켜 줄인다. 0 이면 업로드 설정의 전역 상한을 따른다.
     *
     * @scenario case=avatar_resize
     *
     * @effects avatar_resized_within_bounds_keeping_ratio, zero_bounds_use_global_limit
     *
     * @return void 반환값 없음
     */
    public function test_large_image_is_resized_within_bounds(): void
    {
        config([
            'g7_settings.core.member.avatar_max_width' => 200,
            'g7_settings.core.member.avatar_max_height' => 200,
            'attachment.image_max_width' => 2000,
            'attachment.image_max_height' => 2000,
        ]);
        $user = $this->member();

        $this->as($user)->postJson('/api/me/avatar', ['avatar' => UploadedFile::fake()->image('wide.png', 1200, 800)])->assertOk();

        $attachment = $user->fresh()->avatarAttachment;
        $this->assertNotNull($attachment);
        $path = Storage::disk($attachment->disk)->path($attachment->path);
        [$width, $height] = getimagesize($path);
        $this->assertLessThanOrEqual(200, $width);
        $this->assertLessThanOrEqual(200, $height);
        $this->assertEqualsWithDelta(1200 / 800, $width / $height, 0.02);

        // 0 이면 전역 상한(2000)을 따른다 — 1200×800 은 그대로다.
        config(['g7_settings.core.member.avatar_max_width' => 0, 'g7_settings.core.member.avatar_max_height' => 0]);
        $this->assertNull(UploadAvatarRequest::resizeBounds());
        $this->as($user)->postJson('/api/me/avatar', ['avatar' => UploadedFile::fake()->image('wide2.png', 1200, 800)])->assertOk();
        $attachment = $user->fresh()->avatarAttachment;
        [$width] = getimagesize(Storage::disk($attachment->disk)->path($attachment->path));
        $this->assertSame(1200, $width);
    }
}
