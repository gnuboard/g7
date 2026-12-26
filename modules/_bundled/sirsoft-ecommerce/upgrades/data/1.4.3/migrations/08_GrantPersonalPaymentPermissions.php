<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_4_3\Migrations;

use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 개인결제 권한을 기존 역할에 붙입니다. (주문 권한과 같은 범위)
 *
 * 관리자·매니저·이커머스 관리자: 조회·등록/수정·환불. 삭제는 관리자만(주문 삭제와 같다).
 * 권한 행 자체는 모듈 갱신의 선언 동기화가 만든다 — 이 스텝은 그 뒤 역할 부여를 한 번 더 확인한다(동기화가 운영자가 바꾼
 * 역할에는 붙이지 않는 경우가 있다). 운영자가 그 역할의 그 권한을 직접 조정한 기록(`roles.user_overrides`)이 있으면 존중한다.
 * idempotent: 이미 붙어 있으면 아무것도 하지 않는다. V-1 안전: Illuminate Facade 만 쓴다.
 */
class GrantPersonalPaymentPermissions implements DataMigration
{
    /** 1.4.3 시점 부여 동결본 — 역할 => 권한 */
    private const GRANTS = [
        'admin' => [
            'sirsoft-ecommerce.personal-payments.read',
            'sirsoft-ecommerce.personal-payments.update',
            'sirsoft-ecommerce.personal-payments.delete',
            'sirsoft-ecommerce.personal-payments.refund',
        ],
        'manager' => [
            'sirsoft-ecommerce.personal-payments.read',
            'sirsoft-ecommerce.personal-payments.update',
            'sirsoft-ecommerce.personal-payments.refund',
        ],
        'sirsoft-ecommerce.manager' => [
            'sirsoft-ecommerce.personal-payments.read',
            'sirsoft-ecommerce.personal-payments.update',
            'sirsoft-ecommerce.personal-payments.refund',
        ],
    ];

    /**
     * 마이그레이션 이름
     *
     * @return string 이름
     */
    public function name(): string
    {
        return 'GrantPersonalPaymentPermissions';
    }

    /**
     * 실행
     *
     * @param  UpgradeContext  $context  컨텍스트
     * @return void
     */
    public function run(UpgradeContext $context): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles') || ! Schema::hasTable('role_permissions')) {
            $context->logger->warning('[ecommerce:1.4.3] 권한 테이블 미존재 — 개인결제 권한 부여 스킵');

            return;
        }

        foreach (self::GRANTS as $roleIdentifier => $permissions) {
            $role = DB::table('roles')->where('identifier', $roleIdentifier)->first(['id', 'user_overrides']);

            if ($role === null) {
                $context->logger->info("[ecommerce:1.4.3] {$roleIdentifier} 역할 미존재 — 스킵");

                continue;
            }

            $overridden = $this->overriddenIdentifiers($role->user_overrides);

            foreach ($permissions as $identifier) {
                if (in_array($identifier, $overridden, true)) {
                    $context->logger->info("[ecommerce:1.4.3] 운영자가 {$roleIdentifier} 역할의 {$identifier} 를 조정함 — 존중하고 스킵");

                    continue;
                }

                $permissionId = DB::table('permissions')->where('identifier', $identifier)->value('id');

                if ($permissionId === null) {
                    $context->logger->warning("[ecommerce:1.4.3] {$identifier} 권한 행이 없다 — 모듈 권한 동기화를 확인하세요");

                    continue;
                }

                if (DB::table('role_permissions')->where('role_id', $role->id)->where('permission_id', $permissionId)->exists()) {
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

                $context->logger->info("[ecommerce:1.4.3] {$roleIdentifier} 역할에 {$identifier} 부여 완료");
            }
        }
    }

    /**
     * 역할의 운영자 조정 기록에서 권한 식별자만 뽑습니다.
     *
     * @param  mixed  $overrides  `roles.user_overrides` 원값
     * @return array<int, string> 권한 식별자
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
