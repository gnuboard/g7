<?php

namespace Tests\Feature\Fields;

use App\Contracts\Repositories\FieldDefinitionRepositoryInterface;
use App\Fields\FieldSet;
use App\Fields\Storage\FieldFileStorage;
use App\Listeners\Fields\FieldAttachmentAccessListener;
use App\Models\Attachment;
use App\Models\FieldDefinition;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 공개 프로필 노출 이미지 항목의 첨부 내려받기가 회원의 프로필 공개 여부를 따른다 (7.2.2).
 */
class FieldAttachmentAccessPrivateTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 역할을 시딩한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * 공개 노출 이미지 항목과 그 첨부를 가진 회원을 만듭니다.
     *
     * @param  bool  $public  회원의 공개 여부
     * @return array{0: User, 1: Attachment} 회원과 첨부
     */
    private function ownerWithPhoto(bool $public): array
    {
        FieldDefinition::create([
            'field_set' => FieldSet::CORE_USER, 'key' => 'i960_photo', 'type' => 'image', 'source_type' => 'custom', 'source_identifier' => 'custom',
            'storage' => 'value', 'name' => ['ko' => '사진', 'en' => 'Photo'], 'enabled' => true, 'public_profile' => true, 'edit_scope' => 'self', 'sort_order' => 900,
        ]);
        app(FieldDefinitionRepositoryInterface::class)->forgetMemo();

        $owner = User::factory()->create(['profile_public' => $public]);
        $attachment = Attachment::create([
            'attachmentable_type' => User::class, 'attachmentable_id' => $owner->id, 'source_type' => 'core', 'source_identifier' => 'core',
            'hash' => substr(md5(uniqid('', true)), 0, 12), 'original_filename' => 'p.png', 'stored_filename' => 'p.png', 'disk' => 'local', 'path' => 'x/p.png',
            'mime_type' => 'image/png', 'size' => 10, 'collection' => FieldFileStorage::collectionFor('i960_photo'), 'order' => 0, 'meta' => [],
        ]);

        return [$owner, $attachment];
    }

    /**
     * 판정을 부릅니다.
     *
     * @param  Attachment  $attachment  첨부
     * @param  User|null  $viewer  보는 사람
     * @return mixed 판정
     */
    private function verdict(Attachment $attachment, ?User $viewer): mixed
    {
        return app(FieldAttachmentAccessListener::class)->canDownload(true, $attachment, $viewer);
    }

    /**
     * 비공개 회원의 공개 항목 이미지는 비로그인과 다른 회원에게 막히고, 본인과 회원 조회 권한 관리자는 연다.
     *
     * @scenario case=private_attachment
     *
     * @effects private_owner_field_image_denied, owner_and_admin_can_download
     *
     * @return void 반환값 없음
     */
    public function test_private_owner_image_is_denied_to_others(): void
    {
        [$owner, $attachment] = $this->ownerWithPhoto(false);
        $other = User::factory()->create();
        $admin = User::factory()->create(['is_super' => true]);
        $admin->roles()->attach(Role::where('identifier', 'admin')->value('id'), ['assigned_at' => now(), 'assigned_by' => null]);

        $this->assertFalse($this->verdict($attachment, null));
        $this->assertFalse($this->verdict($attachment, $other));
        $this->assertTrue($this->verdict($attachment, $owner));
        $this->assertTrue($this->verdict($attachment, $admin->fresh()));
    }

    /**
     * 공개 회원의 공개 항목 이미지는 지금처럼 누구나 연다.
     *
     * @scenario case=public_attachment
     *
     * @effects public_owner_field_image_allowed
     *
     * @return void 반환값 없음
     */
    public function test_public_owner_image_is_allowed(): void
    {
        [, $attachment] = $this->ownerWithPhoto(true);

        $this->assertTrue($this->verdict($attachment, null));
        $this->assertTrue($this->verdict($attachment, User::factory()->create()));
    }
}
