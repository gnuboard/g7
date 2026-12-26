<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Upgrade;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Extension\Helpers\NotificationSyncHelper;
use App\Extension\ModuleManager;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use Modules\Sirsoft\Board\Upgrades\Upgrade_1_3_3;

/**
 * 1.3.3 업그레이드(게시판 그룹) — 스키마는 일반 마이그레이션, 권한·알림 정의는 코어 동기화가 넣는지 고정한다.
 * 1.3.3 업그레이드 스텝(`Upgrade_1_3_3`) 가운데 이 파일은 기존 게시판·그룹 관리자 역할에 알림 권한을 붙이는 02 만 다룬다(03·04 는
 * Upgrade133SplitPermissionTest, 05 는 BoardLanguagePackSeederTriggerTest) — 실제 스텝을 두 번 돌리는 시험은
 * BoardAdminNotificationPermissionTest 와 아래 `test_upgrade_step_runs_twice_without_side_effects` 가 맡는다.
 *
 * - 새 테이블·컬럼이 있고 기존 게시판은 `board_group_id = NULL`(그룹 없음)이다 — 수용 기준 1
 * - 새 권한 카테고리 `board_groups` 가 기본 역할 선언과 함께 선언된다(코어 권한 동기화가 역할에 붙인다)
 * - 새 글 알림 정의의 `relations` 에 `board_group_managers` 가 들어가고, 정의 동기화가 기존 행의 그 열을 덮는다(두 번 돌려도 같다)
 * - 그룹 관리자 역할은 모듈 동적 역할로 선언돼 모듈 정리가 지우지 않는다(⑤)
 */
class Upgrade133BoardGroupTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    /**
     * 새 스키마가 있고 기존 게시판은 그룹 없음이다.
     *
     * @scenario surface=upgrade
     *
     * @effects upgrade_133_safe
     *
     * @return void 반환값 없음
     */
    public function test_schema_and_existing_boards_have_no_group(): void
    {
        $this->createDefaultRoles();
        $board = $this->makeBoard('gr941-upg-existing');

        $this->assertTrue(Schema::hasTable('board_groups'));
        $this->assertTrue(Schema::hasTable('board_group_access'));
        $this->assertTrue(Schema::hasColumn('boards', 'board_group_id'));
        $this->assertNull($board->fresh()->board_group_id);
    }

    /**
     * 권한 카테고리 `board_groups` 와 기본 역할 선언.
     *
     * @scenario surface=upgrade
     *
     * @effects upgrade_133_safe
     *
     * @return void 반환값 없음
     */
    public function test_board_groups_permission_category_declares_default_roles(): void
    {
        $module = app(ModuleManager::class)->getModule('sirsoft-board');
        $category = collect($module->getPermissions()['categories'] ?? [])->firstWhere('identifier', 'board_groups');

        $this->assertNotNull($category, 'board_groups 권한 카테고리가 없다');
        $actions = collect($category['permissions'])->keyBy('action');
        $this->assertEqualsCanonicalizing(['read', 'create', 'update', 'delete'], $actions->keys()->all());
        $this->assertContains('admin', $actions['read']['roles']);
    }

    /**
     * 알림 정의 동기화가 기존 행의 `relations` 를 덮고, 두 번 돌려도 같다.
     *
     * @scenario surface=upgrade
     *
     * @effects upgrade_133_safe
     *
     * @return void 반환값 없음
     */
    public function test_notification_relations_sync_is_idempotent(): void
    {
        $module = app(ModuleManager::class)->getModule('sirsoft-board');
        $definition = collect($module->getNotificationDefinitions())->firstWhere('type', 'new_post_admin');
        $this->assertContains('board_group_managers', $definition['relations']);

        $payload = $definition + ['extension_type' => 'module', 'extension_identifier' => 'sirsoft-board'];
        $helper = app(NotificationSyncHelper::class);

        // 1.3.2 사이트처럼 relations 가 board_managers 하나인 행에서 시작한다
        $row = $helper->syncDefinition($payload);
        DB::table('notification_definitions')->where('id', $row->id)->update(['relations' => json_encode(['board_managers'])]);

        $helper->syncDefinition($payload);
        $helper->syncDefinition($payload);

        $relations = json_decode((string) DB::table('notification_definitions')->where('id', $row->id)->value('relations'), true);
        $this->assertSame(['board_managers', 'board_group_managers'], $relations);
    }

    /**
     * 그룹 관리자 역할은 모듈의 동적 역할로 선언된다.
     *
     * @scenario surface=upgrade
     *
     * @effects upgrade_133_safe
     *
     * @return void 반환값 없음
     */
    public function test_group_admin_roles_are_declared_dynamic(): void
    {
        $this->createDefaultRoles();
        $this->makeGroup('gr941-upg');

        $module = app(ModuleManager::class)->getModule('sirsoft-board');
        $this->assertContains('sirsoft-board.groups.gr941-upg.admin', $module->getDynamicRoleIdentifiers());
    }

    /**
     * 실제 1.3.3 업그레이드 스텝을 두 번 돌려도(같은 번호 강제 업데이트) 게시판·그룹 소속과 역할 권한 행 수가 첫 회와 같다.
     *
     * @scenario surface=upgrade
     *
     * @effects upgrade_133_safe
     *
     * @return void 반환값 없음
     */
    public function test_upgrade_step_runs_twice_without_side_effects(): void
    {
        $this->createDefaultRoles();
        $group = $this->makeGroup('gr941-upg-twice');
        $board = $this->putBoardInGroup($this->makeBoard('gr941-upg-twice-board'), $group);

        $snapshot = fn () => [
            DB::table('role_permissions')->count(),
            DB::table('boards')->where('id', $board->id)->value('board_group_id'),
            DB::table('board_groups')->count(),
        ];

        (new Upgrade_1_3_3)->run(new UpgradeContext('1.3.2', '1.3.3', '1.3.3', 'extension-upgrade'));
        $first = $snapshot();
        (new Upgrade_1_3_3)->run(new UpgradeContext('1.3.3', '1.3.3', '1.3.3', 'extension-upgrade'));

        $this->assertSame($first, $snapshot(), '두 번째 실행이 상태를 바꿨다');
        $this->assertSame($group->id, $first[1]);
    }
}
