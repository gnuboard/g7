<?php

namespace Tests\Feature\Api\Public;

use App\Contracts\Repositories\FieldDefinitionRepositoryInterface;
use App\Enums\UserStatus;
use App\Fields\FieldContext;
use App\Fields\FieldSet;
use App\Fields\FieldValueService;
use App\Fields\Storage\FieldFileStorage;
use App\Models\Attachment;
use App\Models\FieldDefinition;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CoreFieldDefinitionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 공개 프로필 API 의 회원 공개 여부와 공개 회원 항목 (7.2.2).
 */
class PublicProfileVisibilityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 역할과 코어 회원 항목을 시딩한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(CoreFieldDefinitionSeeder::class);
    }

    /**
     * 운영자 추가 항목을 만듭니다.
     *
     * @param  string  $key  항목 키
     * @param  array<string, mixed>  $attributes  속성
     * @return FieldDefinition 항목
     */
    private function customField(string $key, array $attributes = []): FieldDefinition
    {
        $definition = FieldDefinition::create($attributes + [
            'field_set' => FieldSet::CORE_USER, 'key' => $key, 'type' => 'text', 'source_type' => 'custom', 'source_identifier' => 'custom',
            'storage' => 'value', 'name' => ['ko' => $key.' 라벨', 'en' => $key.' label'], 'enabled' => true, 'public_profile' => true,
            'edit_scope' => 'self', 'sort_order' => 900,
        ]);
        app(FieldDefinitionRepositoryInterface::class)->forgetMemo();

        return $definition;
    }

    /**
     * 공개 항목 셋(공개, 관리자 전용, 꺼진 노출)과 값을 가진 회원을 만듭니다.
     *
     * @param  bool  $public  회원의 공개 여부
     * @return User 회원
     */
    private function memberWithFields(bool $public): User
    {
        $this->customField('i960_homepage', ['sort_order' => 920]);
        $this->customField('i960_hobby', ['sort_order' => 910]);
        $this->customField('i960_empty', ['sort_order' => 930]);
        $this->customField('i960_secret', ['edit_scope' => FieldDefinition::SCOPE_ADMIN_ONLY, 'sort_order' => 940]);
        $this->customField('i960_hidden', ['public_profile' => false, 'sort_order' => 950]);

        $user = User::factory()->create(['status' => UserStatus::Active->value, 'bio' => '비밀 소개', 'profile_public' => $public]);
        app(FieldValueService::class)->write($user, FieldSet::CORE_USER, [
            'i960_homepage' => 'https://i960.example.test',
            'i960_hobby' => '등산',
            'i960_secret' => '운영 메모',
            'i960_hidden' => '숨김 값',
        ], FieldContext::for(FieldContext::SURFACE_ADMIN_UPDATE, $user));

        return $user->fresh();
    }

    /**
     * 공개 회원은 「공개 프로필 노출」이 켜진 항목만, 관리자 전용과 빈 값은 빼고, 정렬 순서대로 싣는다.
     *
     * @scenario case=public_fields
     *
     * @effects public_profile_fields_listed_in_order, admin_only_and_empty_fields_excluded
     *
     * @return void 반환값 없음
     */
    public function test_public_member_exposes_public_fields_in_order(): void
    {
        $user = $this->memberWithFields(true);

        $response = $this->getJson("/api/users/{$user->uuid}/profile")->assertOk()
            ->assertJsonPath('data.is_private', false)
            ->assertJsonPath('data.bio', '비밀 소개');

        $fields = $response->json('data.fields');
        $this->assertSame(['i960_hobby', 'i960_homepage'], array_column($fields, 'key'));
        $this->assertContains($fields[0]['label'], ['i960_hobby 라벨', 'i960_hobby label']);
        $this->assertSame('등산', $fields[0]['value_display']);
        $this->assertSame('text', $fields[0]['type']);
    }

    /**
     * 비공개 회원은 비로그인, 다른 회원, 관리자에게 이름·상태만 보이고 나머지는 비고 `is_private` 다. 본인은 전부 본다.
     *
     * @scenario case=private_profile
     *
     * @effects private_profile_hides_avatar_bio_fields, private_profile_same_for_admin, owner_sees_own_private_profile
     *
     * @return void 반환값 없음
     */
    public function test_private_member_profile_is_hidden_except_for_owner(): void
    {
        $user = $this->memberWithFields(false);
        $other = User::factory()->create();
        $admin = User::factory()->create(['is_super' => true]);
        $admin->roles()->attach(Role::where('identifier', 'admin')->value('id'), ['assigned_at' => now(), 'assigned_by' => null]);

        foreach ([null, $other, $admin] as $viewer) {
            $this->app['auth']->forgetGuards();
            $request = $viewer ? $this->withToken($viewer->createToken('t')->plainTextToken) : $this;
            $request->getJson("/api/users/{$user->uuid}/profile")->assertOk()
                ->assertJsonPath('data.is_private', true)
                ->assertJsonPath('data.uuid', $user->uuid)
                ->assertJsonPath('data.avatar', null)
                ->assertJsonPath('data.bio', null)
                ->assertJsonPath('data.created_at', null)
                ->assertJsonPath('data.fields', [])
                ->assertJsonPath('data.status', UserStatus::Active->value);
        }

        $this->app['auth']->forgetGuards();
        $this->withToken($user->createToken('t')->plainTextToken)
            ->getJson("/api/users/{$user->uuid}/profile")->assertOk()
            ->assertJsonPath('data.is_private', false)
            ->assertJsonPath('data.bio', '비밀 소개')
            ->assertJsonCount(2, 'data.fields');
    }

    /**
     * 회원 항목에 첨부 한 건을 답니다.
     *
     * @param  User  $owner  회원
     * @param  string  $key  항목 키
     * @param  string  $name  파일 이름
     * @param  string  $mime  MIME 유형
     * @return Attachment 첨부
     */
    private function attach(User $owner, string $key, string $name, string $mime): Attachment
    {
        return Attachment::create([
            'attachmentable_type' => User::class, 'attachmentable_id' => $owner->id, 'source_type' => 'core', 'source_identifier' => 'core',
            'hash' => substr(md5(uniqid($key, true)), 0, 12), 'original_filename' => $name, 'stored_filename' => $name, 'disk' => 'local', 'path' => 'x/'.$name,
            'mime_type' => $mime, 'size' => 10, 'collection' => FieldFileStorage::collectionFor($key), 'order' => 0, 'meta' => [],
        ]);
    }

    /**
     * 공개 노출 이미지 항목은 남이 열 수 있는 첨부 정보(`files`)를 함께 싣는다. 파일 항목은 남에게 내려받기가 열려 있지
     * 않아 이름 글자만 싣고, 노출을 끈 이미지 항목은 응답에 없다. 비공개 회원이면 남에게는 항목이 통째로 비고 본인만 본다.
     *
     * @scenario case=public_image_field
     *
     * @effects public_profile_image_field_carries_openable_files, public_profile_file_field_stays_name_only, private_profile_hides_avatar_bio_fields
     *
     * @return void 반환값 없음
     */
    public function test_public_image_field_carries_files_and_file_field_stays_name_only(): void
    {
        $this->customField('i960_photo', ['type' => 'image', 'sort_order' => 901]);
        $this->customField('i960_doc', ['type' => 'file', 'sort_order' => 902]);
        $this->customField('i960_hidden_photo', ['type' => 'image', 'public_profile' => false, 'sort_order' => 903]);

        $user = User::factory()->create(['status' => UserStatus::Active->value, 'bio' => '소개', 'profile_public' => true]);
        $photo = $this->attach($user, 'i960_photo', 'me.png', 'image/png');
        $this->attach($user, 'i960_doc', 'cv.pdf', 'application/pdf');
        $hidden = $this->attach($user, 'i960_hidden_photo', 'hidden.png', 'image/png');

        $response = $this->getJson("/api/users/{$user->uuid}/profile")->assertOk();
        $fields = $response->json('data.fields');

        $this->assertSame(['i960_photo', 'i960_doc'], array_column($fields, 'key'));
        $this->assertSame('image', $fields[0]['type']);
        $this->assertSame('me.png', $fields[0]['value_display']);
        $this->assertSame([[
            'name' => 'me.png',
            'url' => $photo->download_url,
            'mime_type' => 'image/png',
            'size' => 10,
            'is_image' => true,
        ]], $fields[0]['files']);

        $this->assertSame('cv.pdf', $fields[1]['value_display']);
        $this->assertArrayNotHasKey('files', $fields[1], '남이 내려받을 수 없는 파일 항목에 주소를 실었다');
        $this->assertStringNotContainsString($hidden->hash, $response->getContent(), '노출을 끈 항목의 첨부 주소가 응답에 실렸다');

        // 비공개로 바꾸면 남에게는 이미지 항목도 통째로 빠진다
        $user->forceFill(['profile_public' => false])->save();
        $private = $this->getJson("/api/users/{$user->uuid}/profile")->assertOk()
            ->assertJsonPath('data.is_private', true)
            ->assertJsonPath('data.fields', []);
        $this->assertStringNotContainsString($photo->hash, $private->getContent());
    }

    /**
     * 탈퇴 회원 응답은 종전과 같고 새 키는 비어 있다.
     *
     * @scenario case=withdrawn_profile
     *
     * @effects withdrawn_profile_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_withdrawn_member_response_is_unchanged(): void
    {
        $user = User::factory()->create(['status' => UserStatus::Withdrawn->value]);

        $this->getJson("/api/users/{$user->uuid}/profile")->assertOk()
            ->assertJsonPath('data.is_withdrawn', true)
            ->assertJsonPath('data.name', __('user.withdrawn_user'))
            ->assertJsonPath('data.is_private', false)
            ->assertJsonPath('data.fields', []);
    }
}
