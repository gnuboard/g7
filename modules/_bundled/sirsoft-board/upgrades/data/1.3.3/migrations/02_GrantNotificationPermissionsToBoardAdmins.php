<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftBoard\V1_3_3\Migrations;

use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 기존 게시판 관리자·그룹 관리자 역할에 사이트 알림 조회·읽음 처리 코어 권한을 붙입니다.
 *
 * 게시판 관리자는 새 글·신고 관리자 알림의 기본 수신자이고, 1.3.3 부터 그룹 관리자도 새 글 관리자 알림을 받을 수 있다. 그런데 두
 * 역할에는 알림 목록·읽지 않은 수 API 가 요구하는 `core.notifications.read`(읽음 처리는 `core.notifications.update`)가 없어 종
 * 아이콘에서 볼 수 없었고, 관리자 화면을 열 때마다 알림 요청 두 건이 403 으로 끝났다. 새로 만드는 역할은 역할을 만드는 서비스가 붙인다.
 *
 * 운영자가 그 역할의 그 권한을 직접 조정한 기록(`roles.user_overrides`)이 있으면 그 결정을 존중해 붙이지 않는다.
 * idempotent: 이미 붙어 있으면 아무것도 하지 않는다. 권한 행이 없으면 건너뛴다.
 * V-1 안전: Illuminate\Support\Facades\* 만 사용 — 모듈 클래스를 참조하지 않는다.
 */
class GrantNotificationPermissionsToBoardAdmins implements DataMigration
{
    /** 1.3.3 시점 대상 역할 식별자 패턴(LIKE) — 게시판 관리자·그룹 관리자 동결본 */
    private const ROLE_PATTERNS = ['sirsoft-board.%.manager', 'sirsoft-board.groups.%.admin'];

    /** 1.3.3 시점 부여 권한 동결본 */
    private const PERMISSIONS = ['core.notifications.read', 'core.notifications.update'];

    /**
     * 마이그레이션 이름을 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'GrantNotificationPermissionsToBoardAdmins';
    }

    /**
     * 게시판 관리자·그룹 관리자 역할에 알림 권한이 없으면 붙입니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles') || ! Schema::hasTable('role_permissions')) {
            $context->logger->warning('[board:1.3.3] 권한 테이블 미존재 — 알림 권한 부여 스킵');

            return;
        }

        $permissionIds = DB::table('permissions')->whereIn('identifier', self::PERMISSIONS)->pluck('id', 'identifier')->all();
        if ($permissionIds === []) {
            $context->logger->warning('[board:1.3.3] 알림 권한 행이 없다 — 코어 권한 동기화를 확인하세요');

            return;
        }

        $granted = 0;

        DB::table('roles')
            ->where(function ($q) {
                foreach (self::ROLE_PATTERNS as $pattern) {
                    $q->orWhere('identifier', 'like', $pattern);
                }
            })
            ->orderBy('id')
            ->select(['id', 'identifier', 'user_overrides'])
            ->chunk(200, function ($roles) use ($permissionIds, &$granted) {
                foreach ($roles as $role) {
                    $overridden = $this->overriddenIdentifiers($role->user_overrides);

                    foreach ($permissionIds as $identifier => $permissionId) {
                        if (in_array($identifier, $overridden, true)) {
                            continue;
                        }

                        $exists = DB::table('role_permissions')
                            ->where('role_id', $role->id)
                            ->where('permission_id', $permissionId)
                            ->exists();

                        if ($exists) {
                            continue;
                        }

                        DB::table('role_permissions')->insert([
                            'role_id' => $role->id,
                            'permission_id' => $permissionId,
                            'scope_type' => null,
                            'granted_at' => now(),
                            'granted_by' => null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $granted++;
                    }
                }
            });

        $context->logger->info("[board:1.3.3] 게시판·그룹 관리자 역할 알림 권한 부여 {$granted}건");
    }

    /**
     * 역할의 운영자 조정 기록에서 권한 식별자만 뽑습니다.
     *
     * @param  mixed  $overrides  `roles.user_overrides` 원값 (JSON 문자열 또는 null)
     * @return array<int, string> 조정된 권한 식별자 목록
     */
    private function overriddenIdentifiers(mixed $overrides): array
    {
        $decoded = is_string($overrides) ? json_decode($overrides, true) : $overrides;

        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_filter($decoded, fn ($value) => is_string($value)));
    }
}
