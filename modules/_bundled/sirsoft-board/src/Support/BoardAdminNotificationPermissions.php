<?php

namespace Modules\Sirsoft\Board\Support;

use App\Contracts\Repositories\PermissionRepositoryInterface;
use App\Contracts\Repositories\RoleRepositoryInterface;
use App\Models\Role;

/**
 * 게시판 관리자·그룹 관리자 역할에 사이트 알림 조회·읽음 처리 코어 권한을 붙입니다.
 *
 * 이 모듈은 두 역할에게 관리자 알림(새 글 관리자 알림 — 게시판 관리자는 기본 수신자, 그룹 관리자는 운영자가 고르면)을
 * 사이트 알림으로 보낸다. 알림 목록·읽지 않은 수 API 는 `core.notifications.read`, 읽음 처리는 `core.notifications.update` 를
 * 요구하므로, 없으면 알림이 쌓이기만 하고 종 아이콘에서 볼 수 없고 관리자 화면을 열 때마다 알림 요청 두 건이 403 으로 끝난다.
 * 이커머스 모듈이 「이커머스 관리자」 역할에 같은 권한을 붙이는 것과 같은 근거다(삭제 권한은 주지 않는다).
 *
 * 운영자가 역할 관리에서 이 권한을 직접 조정한 기록(`roles.user_overrides`)이 있으면 그 결정을 존중해 붙이지 않는다.
 * 이미 붙어 있으면 건드리지 않는다. 기존 사이트의 역할은 1.3.4 업그레이드 단계가 같은 일을 한다.
 */
class BoardAdminNotificationPermissions
{
    /** 붙일 코어 권한 — 알림 조회·읽음 처리 */
    public const PERMISSIONS = ['core.notifications.read', 'core.notifications.update'];

    /**
     * 역할에 알림 권한이 없으면 붙입니다.
     *
     * @param  Role  $role  게시판 관리자 또는 그룹 관리자 역할
     * @return void 반환값 없음
     */
    public static function grant(Role $role): void
    {
        $permissions = app(PermissionRepositoryInterface::class);
        $roles = app(RoleRepositoryInterface::class);
        $overridden = array_values(array_filter((array) ($role->user_overrides ?? []), fn ($value) => is_string($value)));

        foreach (self::PERMISSIONS as $identifier) {
            if (in_array($identifier, $overridden, true)) {
                continue;
            }

            $permission = $permissions->findByIdentifier($identifier);
            if ($permission === null || $role->permissions()->whereKey($permission->id)->exists()) {
                continue;
            }

            $roles->attachPermission($role, (int) $permission->id, [
                'scope_type' => null,
                'granted_at' => now(),
                'granted_by' => null,
            ]);
        }
    }
}
