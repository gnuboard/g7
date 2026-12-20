<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Notification;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Enums\PermissionType;
use App\Extension\ModuleManager;
use App\Extension\UpgradeContext;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use Modules\Sirsoft\Board\Upgrades\Upgrade_1_3_4;

/**
 * 게시판 관리자·그룹 관리자 역할의 사이트 알림 권한(관리자 화면 알림 API 403 회귀).
 *
 * 두 역할은 관리자 알림(새 글 관리자 알림 등)을 받는데, 알림 목록·읽지 않은 수 API 가 요구하는 `core.notifications.read`
 * (읽음 처리 `core.notifications.update`)가 없어 종 아이콘에서 볼 수 없었고 관리자 화면마다 알림 요청 두 건이 403 이었다.
 * 새 역할은 역할을 만드는 서비스가, 기존 역할은 1.3.4 업그레이드 단계가 붙인다. 운영자가 직접 조정한 기록은 존중한다.
 */
class BoardAdminNotificationPermissionTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    /** 알림을 보고 읽음 처리하는 코어 권한 */
    private const PERMISSIONS = ['core.notifications.read', 'core.notifications.update'];

    /**
     * 테스트 환경 설정 — 코어 알림 권한 행을 준비한다(시험 DB 에는 설치 때 생기는 코어 권한 행이 없을 수 있다)
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->createDefaultRoles();

        foreach (self::PERMISSIONS as $identifier) {
            Permission::firstOrCreate(
                ['identifier' => $identifier],
                ['name' => ['ko' => $identifier, 'en' => $identifier], 'type' => PermissionType::Admin],
            );
        }
    }

    /**
     * 역할이 가진 코어 알림 권한 식별자(정렬)
     *
     * @param  string  $identifier  역할 식별자
     * @return array<int, string> 권한 식별자
     */
    private function notificationPermissionsOf(string $identifier): array
    {
        return Role::where('identifier', $identifier)->firstOrFail()
            ->permissions()->whereIn('identifier', self::PERMISSIONS)->orderBy('identifier')->pluck('identifier')->all();
    }

    /**
     * 새 게시판의 관리자 역할과 새 그룹의 그룹 관리자 역할은 만들어질 때 알림 조회·읽음 권한을 갖는다(삭제 권한은 없다).
     *
     * @scenario surface=notification
     *
     * @effects board_admin_roles_can_view_site_notifications
     *
     * @return void 반환값 없음
     */
    public function test_new_manager_and_group_admin_roles_get_notification_permissions(): void
    {
        $this->actingAs($this->superAdminForGroups ??= $this->makeSuperAdmin());
        app(BoardService::class)->createBoard([
            'slug' => 'gr941-ntf-new',
            'name' => ['ko' => '알림 권한', 'en' => 'Notification permission'],
            'type' => 'basic',
            'board_manager_ids' => [$this->superAdminForGroups->uuid],
        ]);
        $group = $this->makeGroup('gr941-ntf');

        $this->assertSame(self::PERMISSIONS, $this->notificationPermissionsOf('sirsoft-board.gr941-ntf-new.manager'));
        $this->assertSame(self::PERMISSIONS, $this->notificationPermissionsOf($group->adminRoleIdentifier()));
        $this->assertSame([], $this->notificationPermissionsOf('sirsoft-board.gr941-ntf-new.step'), '스텝은 관리자 알림 수신자가 아니다');
    }

    /**
     * 그룹 관리자는 관리자 알림 API 를 403 없이 부른다(관리자 화면 콘솔 오류의 원인).
     *
     * @scenario surface=notification
     *
     * @effects board_admin_roles_can_view_site_notifications
     *
     * @return void 반환값 없음
     */
    public function test_group_admin_can_call_admin_notification_apis(): void
    {
        $group = $this->makeGroup('gr941-ntf-api');
        $groupAdmin = $this->makeMember();
        $this->actingAs($this->superAdminForGroups);
        app(BoardGroupService::class)->saveAdmins($group, [$groupAdmin->uuid]);
        $this->app['auth']->forgetGuards();

        $this->actingAs($groupAdmin->fresh())->getJson('/api/admin/notifications/unread-count')->assertOk();
        $this->actingAs($groupAdmin->fresh())->getJson('/api/admin/notifications')->assertOk();
    }

    /**
     * 기존 사이트 — 1.3.4 업그레이드 단계가 예전 게시판 관리자·그룹 관리자 역할에 붙이고, 두 번 돌려도 한 번만 붙는다.
     * 운영자가 역할 관리에서 직접 조정한 권한은 다시 붙이지 않는다.
     *
     * @scenario surface=upgrade
     *
     * @effects board_admin_roles_can_view_site_notifications
     *
     * @return void 반환값 없음
     */
    public function test_upgrade_grants_to_existing_roles_once_and_respects_overrides(): void
    {
        $this->assertArrayHasKey('1.3.4', app(ModuleManager::class)->getModule('sirsoft-board')->upgrades());

        $legacy = Role::create(['identifier' => 'sirsoft-board.gr941-legacy.manager', 'name' => ['ko' => '예전 관리자', 'en' => 'Legacy'], 'is_active' => true]);
        $tuned = Role::create(['identifier' => 'sirsoft-board.gr941-tuned.manager', 'name' => ['ko' => '조정한 관리자', 'en' => 'Tuned'], 'is_active' => true]);
        $tuned->forceFill(['user_overrides' => ['core.notifications.update']])->save();
        $group = $this->makeGroup('gr941-ntf-upg');
        $groupRole = Role::where('identifier', $group->adminRoleIdentifier())->firstOrFail();
        $groupRole->permissions()->detach(Permission::whereIn('identifier', self::PERMISSIONS)->pluck('id'));
        $unrelated = Role::create(['identifier' => 'gr941-unrelated', 'name' => ['ko' => '무관', 'en' => 'Unrelated'], 'is_active' => true]);

        foreach ([1, 2] as $round) {
            (new Upgrade_1_3_4)->run(new UpgradeContext('1.3.3', '1.3.4', '1.3.4', 'extension-upgrade'));

            $this->assertSame(self::PERMISSIONS, $this->notificationPermissionsOf('sirsoft-board.gr941-legacy.manager'), "{$round}회차");
            $this->assertSame(self::PERMISSIONS, $this->notificationPermissionsOf($group->adminRoleIdentifier()), "{$round}회차");
            $this->assertSame(['core.notifications.read'], $this->notificationPermissionsOf('sirsoft-board.gr941-tuned.manager'), "{$round}회차 — 운영자 조정 무시");
            $this->assertSame([], $this->notificationPermissionsOf('gr941-unrelated'), "{$round}회차 — 다른 역할에 붙였다");
        }

        $readId = Permission::where('identifier', 'core.notifications.read')->value('id');
        $this->assertSame(1, DB::table('role_permissions')->where('role_id', $legacy->id)->where('permission_id', $readId)->count(), '두 번 돌려 중복 행이 생겼다');
        unset($tuned, $unrelated);
    }
}
