<?php

namespace Tests\Feature\CoreUpdate;

use App\Http\Resources\UserResource;
use App\Models\Permission;
use App\Models\Role;
use App\Services\CoreUpdateService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 코어 업데이트의 역할 동기화가 새 권한 「프로필 이미지 올리기」를 기존 사이트의 역할에 붙인다 (7.2.2).
 */
class AvatarPermissionSyncTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 권한이 생기기 전의 사이트(권한 행 없음)에서 동기화하면 user·manager 역할에 붙고, 운영자가 뗀 다른 권한은 다시 붙지 않는다.
     *
     * @scenario case=permission_sync
     *
     * @effects avatar_permission_added_to_default_roles_on_sync, user_overrides_preserved_on_sync
     *
     * @return void 반환값 없음
     */
    public function test_sync_adds_avatar_permission_and_keeps_overrides(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = Role::where('identifier', 'user')->firstOrFail();
        $manager = Role::where('identifier', 'manager')->firstOrFail();
        $upload = Permission::where('identifier', UserResource::AVATAR_UPLOAD_PERMISSION)->firstOrFail();
        $this->assertTrue($user->permissions()->whereKey($upload->id)->exists(), '새 설치의 user 역할에 권한이 없다');

        // 7.2.1 사이트: 권한 행이 없고, 운영자가 user 역할에서 「내 정보 수정」을 떼어 두었다.
        $user->permissions()->detach($upload->id);
        $manager->permissions()->detach($upload->id);
        $upload->delete();
        $profileUpdate = Permission::where('identifier', 'core.profile.update')->firstOrFail();
        $user->permissions()->detach($profileUpdate->id);
        $user->forceFill(['user_overrides' => ['core.profile.update']])->save();

        app(CoreUpdateService::class)->syncCoreRolesAndPermissions();

        $this->assertTrue($user->fresh()->permissions()->where('identifier', UserResource::AVATAR_UPLOAD_PERMISSION)->exists(), 'user 역할에 새 권한이 붙지 않았다');
        $this->assertTrue($manager->fresh()->permissions()->where('identifier', UserResource::AVATAR_UPLOAD_PERMISSION)->exists(), 'manager 역할에 새 권한이 붙지 않았다');
        $this->assertFalse($user->fresh()->permissions()->where('identifier', 'core.profile.update')->exists(), '운영자가 뗀 권한이 다시 붙었다');
    }
}
