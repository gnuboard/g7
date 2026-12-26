<?php

namespace Tests\Feature\Role;

use App\Listeners\RoleUserOverridesListener;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 게시판이 많은 사이트는 권한이 수천 개다 — 「전체 권한」을 켜고 끈 기록도 잘리거나 실패하지 않고 남아야 한다.
 *
 * @scenario-manifest tests/scenarios/role-user-overrides-listener.yaml
 */
class RoleUserOverridesCapacityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 64KB 를 넘는 권한 식별자 목록도 모두 기록한다.
     *
     * @scenario case=permission_sync
     *
     * @effects large_permission_change_recorded
     *
     * @return void 반환값 없음
     */
    public function test_large_permission_change_is_recorded(): void
    {
        $role = Role::create(['identifier' => 'overrides-capacity', 'name' => ['ko' => '용량', 'en' => 'Capacity']]);
        $permissions = array_map(fn (int $i): string => "sirsoft-board.capacity-board-{$i}.admin.posts.read-secret", range(1, 3000));
        $this->assertGreaterThan(65535, strlen(json_encode($permissions)));

        app(RoleUserOverridesListener::class)->handleAfterSyncPermissions($role, [], $permissions);

        $this->assertSame([], array_values(array_diff($permissions, $role->fresh()->user_overrides ?? [])));
    }
}
