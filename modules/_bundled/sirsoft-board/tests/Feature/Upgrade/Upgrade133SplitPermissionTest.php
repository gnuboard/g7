<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Upgrade;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../../upgrades/data/1.3.3/migrations/03_BackfillSplitPermissionDefaults.php';
require_once __DIR__.'/../../../upgrades/data/1.3.3/migrations/04_SeedSplitBoardPermissions.php';

use App\Extension\Cache\CacheDriverFactory;
use App\Extension\HookManager;
use App\Extension\UpgradeContext;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\ExtensionStoragePath;
use App\Upgrades\Data\Ext\Modules\SirsoftBoard\V1_3_3\Migrations\BackfillSplitPermissionDefaults;
use App\Upgrades\Data\Ext\Modules\SirsoftBoard\V1_3_3\Migrations\SeedSplitBoardPermissions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Services\BoardGroupRoleService;
use Modules\Sirsoft\Board\Services\BoardPermissionService;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 1.3.3 업그레이드 — 권한 분리 시드와 저장 기본값 백필
 *
 * - 03: 게시판마다 posts.list·write-reply·use-html 행을 만들고 원본 키(read·write·write)의 역할·범위를 그대로 옮긴다.
 *   행 없음·빈 행·이미 채워진 행 3상태를 다르게 다룬다(채워진 행은 건드리지 않는다). 두 번째 실행은 0건.
 * - 02: 저장된 basic_defaults.default_board_permissions 에 새 키를 원본 키의 역할로 넣는다(posts.list 는 posts.read 앞).
 *
 * @scenario board-list-read-split
 */
class Upgrade133SplitPermissionTest extends ModuleTestCase
{
    /** 업그레이드 자체를 시험한다 — 시험 기반 클래스의 업그레이드 비추기를 끈다 */
    protected static bool $mirrorListWithRead = false;

    private Board $board;

    private string $settingsBackup = '';

    /**
     * 권한 체계(카테고리·posts.read·posts.write)만 있는 1.3.2 게시판을 만든다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->board = Board::factory()->create(['slug' => 'upg133-'.uniqid()]);
        $slug = $this->board->slug;

        $category = Permission::create(['identifier' => "sirsoft-board.{$slug}", 'name' => ['ko' => '게시판', 'en' => 'Board'], 'type' => 'admin']);
        $read = Permission::create(['identifier' => "sirsoft-board.{$slug}.posts.read", 'name' => ['ko' => '게시글 조회', 'en' => 'Read'], 'type' => 'user', 'parent_id' => $category->id]);
        $write = Permission::create(['identifier' => "sirsoft-board.{$slug}.posts.write", 'name' => ['ko' => '글 작성', 'en' => 'Write'], 'type' => 'user', 'parent_id' => $category->id]);

        $user = Role::where('identifier', 'user')->firstOrFail();
        $guest = Role::where('identifier', 'guest')->firstOrFail();
        $self = Role::create(['identifier' => 'upg133-self-'.uniqid(), 'name' => ['ko' => '본인만', 'en' => 'Self']]);

        $read->roles()->attach($user->id, ['scope_type' => null, 'granted_at' => now()]);
        $read->roles()->attach($guest->id, ['scope_type' => null, 'granted_at' => now()]);
        $read->roles()->attach($self->id, ['scope_type' => 'self', 'granted_at' => now()]);
        $write->roles()->attach($user->id, ['scope_type' => null, 'granted_at' => now()]);

        $path = $this->settingsPath();
        $this->settingsBackup = File::exists($path) ? (string) File::get($path) : '';
    }

    /**
     * 저장 설정 파일을 시험 전 상태로 돌린다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $path = $this->settingsPath();
        if ($this->settingsBackup !== '') {
            File::put($path, $this->settingsBackup);
        } else {
            // 시험 전에 없던 파일이다 — 남기면 다음 시험이 저장된 기본값으로 읽는다
            File::delete($path);
        }

        parent::tearDown();
    }

    /**
     * 게시판 기본 설정 파일 경로를 돌려줍니다.
     *
     * @return string 설정 파일 경로
     */
    private function settingsPath(): string
    {
        return ExtensionStoragePath::module('sirsoft-board', 'settings').'/basic_defaults.json';
    }

    /**
     * 1.3.2 → 1.3.3 업그레이드 컨텍스트를 만듭니다.
     *
     * @return UpgradeContext 업그레이드 컨텍스트
     */
    private function context(): UpgradeContext
    {
        return new UpgradeContext('1.3.2', '1.3.3', 'test', 'single');
    }

    /**
     * 이 게시판의 한 권한 키에 붙은 역할·범위 목록을 읽습니다.
     *
     * @param  string  $key  권한 키
     * @return array<int, array{role: string, scope: ?string}> 그 권한의 역할·범위
     */
    private function rolesOf(string $key): array
    {
        return DB::table('role_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->join('roles as r', 'r.id', '=', 'rp.role_id')
            ->where('p.identifier', "sirsoft-board.{$this->board->slug}.{$key}")
            ->orderBy('r.identifier')
            ->get(['r.identifier as role', 'rp.scope_type as scope'])
            ->map(fn ($row) => ['role' => (string) $row->role, 'scope' => $row->scope])
            ->all();
    }

    /**
     * 행이 없으면 만들고 원본 키의 역할·범위를 그대로 옮긴다. 두 번째 실행은 아무것도 바꾸지 않는다.
     *
     * @scenario actor=member, list=granted, read=granted, access=allowed
     *
     * @effects upgrade_copies_roles_and_scope
     *
     * @return void 반환값 없음
     */
    public function test_missing_rows_are_created_with_source_roles_and_scope(): void
    {
        (new SeedSplitBoardPermissions)->run($this->context());

        $this->assertSame($this->rolesOf('posts.read'), $this->rolesOf('posts.list'));
        $this->assertSame($this->rolesOf('posts.write'), $this->rolesOf('posts.write-reply'));
        $this->assertSame($this->rolesOf('posts.write'), $this->rolesOf('posts.use-html'));
        $this->assertContains(['role' => collect($this->rolesOf('posts.read'))->firstWhere('scope', 'self')['role'], 'scope' => 'self'], $this->rolesOf('posts.list'));

        $list = Permission::where('identifier', "sirsoft-board.{$this->board->slug}.posts.list")->firstOrFail();
        $this->assertSame('post', $list->resource_route_key);
        $this->assertSame('목록 보기', $list->name['ko'] ?? null);
        $this->assertSame('글 읽기', Permission::where('identifier', "sirsoft-board.{$this->board->slug}.posts.read")->firstOrFail()->name['ko'] ?? null);

        $before = DB::table('role_permissions')->count();
        (new SeedSplitBoardPermissions)->run($this->context());
        $this->assertSame($before, DB::table('role_permissions')->count());
    }

    /**
     * 빈 행(역할 0)은 채우고, 이미 역할이 있는 행은 운영자 설정으로 보고 건드리지 않는다.
     *
     * @scenario actor=member, list=denied, read=granted, access=denied
     *
     * @effects upgrade_keeps_customized_rows
     *
     * @return void 반환값 없음
     */
    public function test_empty_row_is_filled_and_customized_row_is_kept(): void
    {
        $slug = $this->board->slug;
        $categoryId = Permission::where('identifier', "sirsoft-board.{$slug}")->value('id');
        Permission::create(['identifier' => "sirsoft-board.{$slug}.posts.list", 'name' => ['ko' => 'x', 'en' => 'x'], 'type' => 'user', 'parent_id' => $categoryId]);
        $reply = Permission::create(['identifier' => "sirsoft-board.{$slug}.posts.write-reply", 'name' => ['ko' => 'x', 'en' => 'x'], 'type' => 'user', 'parent_id' => $categoryId]);
        $admin = Role::where('identifier', 'admin')->firstOrFail();
        $reply->roles()->attach($admin->id, ['scope_type' => null, 'granted_at' => now()]);

        (new SeedSplitBoardPermissions)->run($this->context());

        $this->assertSame($this->rolesOf('posts.read'), $this->rolesOf('posts.list'));
        $this->assertSame([['role' => 'admin', 'scope' => null]], $this->rolesOf('posts.write-reply'));
    }

    /**
     * 저장 기본값 백필: 새 키를 원본 키의 역할로 넣고 posts.list 는 posts.read 앞에 둔다. 두 번째 실행은 파일을 바꾸지 않는다.
     *
     * @scenario actor=guest, list=granted, read=granted, access=allowed
     *
     * @effects upgrade_backfills_saved_defaults
     *
     * @return void 반환값 없음
     */
    public function test_saved_defaults_are_backfilled_in_place(): void
    {
        $path = $this->settingsPath();
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode(['default_board_permissions' => [
            'admin.manage' => ['admin'],
            'posts.read' => ['admin', 'user'],
            'posts.write' => ['admin', 'custom-writer'],
            'posts.write-link' => ['admin'],
        ]], JSON_PRETTY_PRINT));

        (new BackfillSplitPermissionDefaults)->run($this->context());

        $saved = json_decode((string) File::get($path), true)['default_board_permissions'];
        $this->assertSame(['admin.manage', 'posts.list', 'posts.read', 'posts.write', 'posts.write-reply', 'posts.write-link', 'posts.use-html'], array_keys($saved));
        $this->assertSame(['admin', 'user'], $saved['posts.list']);
        $this->assertSame(['admin', 'custom-writer'], $saved['posts.write-reply']);
        $this->assertSame(['admin', 'custom-writer'], $saved['posts.use-html']);

        $first = (string) File::get($path);
        (new BackfillSplitPermissionDefaults)->run($this->context());
        $this->assertSame($first, (string) File::get($path));
    }

    /**
     * 한 게시판 권한 키에 붙은 역할·범위를 돌려줍니다 (게시판 slug 지정판).
     *
     * @param  string  $slug  게시판 slug
     * @param  string  $key  권한 키
     * @param  callable|null  $roleName  역할 식별자를 비교용 이름으로 바꾸는 함수 (게시판마다 다른 manager·step 이름을 맞춘다)
     * @return array<int, array{role: string, scope: ?string}> 역할·범위
     */
    private function rolesOfBoard(string $slug, string $key, ?callable $roleName = null): array
    {
        return DB::table('role_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->join('roles as r', 'r.id', '=', 'rp.role_id')
            ->where('p.identifier', "sirsoft-board.{$slug}.{$key}")
            ->get(['r.identifier as role', 'rp.scope_type as scope'])
            ->map(fn ($row) => ['role' => $roleName ? $roleName((string) $row->role) : (string) $row->role, 'scope' => $row->scope])
            ->sortBy('role')
            ->values()
            ->all();
    }

    /**
     * 1.3.2 상태의 게시판을 만듭니다 — 카테고리·posts.read·posts.write 만 있고, 회원·비회원·본인 범위 역할과
     * 게시판 관리자(manager)·스텝(step)·그룹 관리자 역할이 붙어 있다.
     *
     * @param  string  $groupSlug  그룹 관리자 역할을 만들 그룹 slug
     * @return Board 만든 게시판
     */
    private function make132Board(string $groupSlug): Board
    {
        $board = Board::factory()->create(['slug' => 'upg133o-'.uniqid()]);
        $slug = $board->slug;

        $category = Permission::create(['identifier' => "sirsoft-board.{$slug}", 'name' => ['ko' => '게시판', 'en' => 'Board'], 'type' => 'admin']);
        $read = Permission::create(['identifier' => "sirsoft-board.{$slug}.posts.read", 'name' => ['ko' => '게시글 조회', 'en' => 'Read'], 'type' => 'user', 'parent_id' => $category->id]);
        $write = Permission::create(['identifier' => "sirsoft-board.{$slug}.posts.write", 'name' => ['ko' => '글 작성', 'en' => 'Write'], 'type' => 'user', 'parent_id' => $category->id]);

        $manager = Role::create(['identifier' => "sirsoft-board.{$slug}.manager", 'name' => ['ko' => '관리자', 'en' => 'Manager']]);
        $step = Role::create(['identifier' => "sirsoft-board.{$slug}.step", 'name' => ['ko' => '스텝', 'en' => 'Step']]);
        $group = Role::firstOrCreate(['identifier' => BoardGroup::roleIdentifierFor($groupSlug)], ['name' => ['ko' => '그룹 관리자', 'en' => 'Group admin']]);
        $user = Role::where('identifier', 'user')->firstOrFail();
        $guest = Role::where('identifier', 'guest')->firstOrFail();

        foreach ([$user, $guest, $manager, $step, $group] as $role) {
            $read->roles()->attach($role->id, ['scope_type' => null, 'granted_at' => now()]);
        }
        foreach ([$user, $manager, $step, $group] as $role) {
            $write->roles()->attach($role->id, ['scope_type' => null, 'granted_at' => now()]);
        }

        return $board;
    }

    /**
     * 게시판 관리자·스텝·그룹 관리자 역할도 원본 키에서 새 키 3종으로 옮겨진다(범위 포함).
     *
     * @scenario actor=member, list=granted, read=granted, access=allowed
     *
     * @effects upgrade_copies_board_manager_step_group_roles
     *
     * @return void 반환값 없음
     */
    public function test_board_manager_step_and_group_roles_are_copied(): void
    {
        $board = $this->make132Board('upg133grp');
        $slug = $board->slug;

        (new SeedSplitBoardPermissions)->run($this->context());

        $this->assertSame($this->rolesOfBoard($slug, 'posts.read'), $this->rolesOfBoard($slug, 'posts.list'));
        $this->assertSame($this->rolesOfBoard($slug, 'posts.write'), $this->rolesOfBoard($slug, 'posts.write-reply'));
        $this->assertSame($this->rolesOfBoard($slug, 'posts.write'), $this->rolesOfBoard($slug, 'posts.use-html'));

        $groupRole = BoardGroup::roleIdentifierFor('upg133grp');
        foreach (['posts.list', 'posts.write-reply', 'posts.use-html'] as $key) {
            $roles = array_column($this->rolesOfBoard($slug, $key), 'role');
            $this->assertContains("sirsoft-board.{$slug}.manager", $roles, $key);
            $this->assertContains("sirsoft-board.{$slug}.step", $roles, $key);
            $this->assertContains($groupRole, $roles, $key);
        }
    }

    /**
     * 그룹에 넣은 게시판(attachBoard 직후)은 그룹 관리자 역할이 게시판 권한 21키 전부에 붙는다. 1.3.2 상태(새 3키 없음)로
     * 되돌린 뒤 스텝을 돌리면 다시 21키다.
     *
     * @scenario actor=member, list=granted, read=granted, access=allowed
     *
     * @effects group_role_attach_covers_21_keys
     *
     * @return void 반환값 없음
     */
    public function test_group_admin_role_covers_all_21_keys_after_attach_and_after_step(): void
    {
        $this->useShippedDefaultPermissions();
        $board = Board::factory()->create(['slug' => 'upg133g-'.uniqid()]);
        app(BoardPermissionService::class)->ensureBoardPermissions($board);
        $group = BoardGroup::factory()->create();

        app(BoardGroupRoleService::class)->attachBoard($board, $group);
        $this->assertSame(21, $this->groupRoleBoardKeyCount($board, $group));

        // 1.3.2 상태 — 새 3키 행(과 연결)을 걷는다
        $newIds = Permission::whereIn('identifier', array_map(fn ($k) => "sirsoft-board.{$board->slug}.{$k}", ['posts.list', 'posts.write-reply', 'posts.use-html']))->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $newIds)->delete();
        Permission::whereIn('id', $newIds)->delete();
        $this->assertSame(18, $this->groupRoleBoardKeyCount($board, $group));

        (new SeedSplitBoardPermissions)->run($this->context());
        $this->assertSame(21, $this->groupRoleBoardKeyCount($board, $group));
    }

    /**
     * 정리 순서 — 게시판 저장(일괄 적용 경로 `ensureBoardPermissions($board, [], [])`)이 스텝보다 먼저 돌아 새 3키를 빈 행으로
     * 만들어도, 스텝 결과는 바로 스텝을 돌린 게시판과 같다.
     *
     * @scenario actor=member, list=granted, read=granted, access=allowed
     *
     * @effects upgrade_order_independent_of_sync
     *
     * @return void 반환값 없음
     */
    public function test_sync_before_step_gives_same_result(): void
    {
        $this->useShippedDefaultPermissions();
        $direct = $this->make132Board('upg133ord');
        $synced = $this->make132Board('upg133ord');

        app(BoardPermissionService::class)->ensureBoardPermissions($synced, [], []);
        foreach (['posts.list', 'posts.write-reply', 'posts.use-html'] as $key) {
            $this->assertNotNull(Permission::where('identifier', "sirsoft-board.{$synced->slug}.{$key}")->first(), "동기화가 {$key} 행을 만들어야 한다");
            $this->assertSame([], $this->rolesOfBoard($synced->slug, $key), "동기화가 만든 {$key} 행은 비어 있어야 한다");
        }

        (new SeedSplitBoardPermissions)->run($this->context());

        foreach (['posts.list', 'posts.write-reply', 'posts.use-html'] as $key) {
            $this->assertSame(
                $this->rolesOfBoard($direct->slug, $key, $this->normalizer($direct->slug)),
                $this->rolesOfBoard($synced->slug, $key, $this->normalizer($synced->slug)),
                $key
            );
        }
    }

    /**
     * 정리 순서 — 그룹에 든 게시판에서 저장(동기화)이 먼저 돌아도 결과가 같다. 동기화가 빈 새 행에 그룹 관리자 역할만 붙이면
     * 스텝이 「운영자가 조정한 행」으로 보고 건너뛰어 회원·비회원의 목록 보기가 빠질 수 있다 — 그 순서 위험을 잠근다.
     *
     * @scenario actor=member, list=granted, read=granted, access=allowed
     *
     * @effects upgrade_order_independent_of_sync
     *
     * @return void 반환값 없음
     */
    public function test_sync_before_step_on_grouped_board_gives_same_result(): void
    {
        $this->useShippedDefaultPermissions();
        $group = BoardGroup::factory()->create();
        $direct = $this->make132Board($group->slug);
        $synced = $this->make132Board($group->slug);
        foreach ([$direct, $synced] as $board) {
            $board->forceFill(['board_group_id' => $group->id])->save();
        }

        app(BoardPermissionService::class)->ensureBoardPermissions($synced->refresh(), [], []);

        (new SeedSplitBoardPermissions)->run($this->context());

        foreach (['posts.list', 'posts.write-reply', 'posts.use-html'] as $key) {
            $this->assertSame(
                $this->rolesOfBoard($direct->slug, $key, $this->normalizer($direct->slug)),
                $this->rolesOfBoard($synced->slug, $key, $this->normalizer($synced->slug)),
                $key
            );
        }
    }

    /**
     * 새 게시판을 만들면 권한 21행이 생기고, 새 키는 기본값대로 원본 키와 같은 역할을 받는다
     * (목록 보기 = 글 읽기, 답변글 작성·HTML 사용 = 글 작성 — 게시판 관리자·스텝 포함).
     *
     * @scenario actor=guest, list=granted, read=granted, access=allowed
     *
     * @effects new_board_has_21_permissions_with_defaults
     *
     * @return void 반환값 없음
     */
    public function test_new_board_gets_21_permissions_with_default_roles(): void
    {
        $this->useShippedDefaultPermissions();
        $this->actingAs(User::factory()->create());

        $board = app(BoardService::class)->createBoard([
            'slug' => 'upg133n-'.substr(uniqid(), -6),
            'name' => ['ko' => '새 게시판', 'en' => 'New board'],
            'type' => 'default',
        ]);
        $slug = $board->slug;

        $this->assertSame(21, Permission::where('identifier', 'like', "sirsoft-board.{$slug}.%")->count());

        $this->assertSame($this->rolesOfBoard($slug, 'posts.read'), $this->rolesOfBoard($slug, 'posts.list'));
        $this->assertSame($this->rolesOfBoard($slug, 'posts.write'), $this->rolesOfBoard($slug, 'posts.write-reply'));
        $this->assertSame($this->rolesOfBoard($slug, 'posts.write'), $this->rolesOfBoard($slug, 'posts.use-html'));

        $list = array_column($this->rolesOfBoard($slug, 'posts.list'), 'role');
        foreach (['admin', 'user', 'guest', "sirsoft-board.{$slug}.manager", "sirsoft-board.{$slug}.step"] as $role) {
            $this->assertContains($role, $list);
        }
        $reply = array_column($this->rolesOfBoard($slug, 'posts.write-reply'), 'role');
        foreach (['admin', 'user', "sirsoft-board.{$slug}.manager", "sirsoft-board.{$slug}.step"] as $role) {
            $this->assertContains($role, $reply);
        }
        $this->assertNotContains('guest', $reply);
    }

    /**
     * 설정 미러의 게시판 기본 권한을 배포 기본값(config/settings/defaults.json)으로 둡니다 — 개발 환경 저장 파일에 좌우되지 않게.
     *
     * @return void 반환값 없음
     */
    private function useShippedDefaultPermissions(): void
    {
        $defaults = json_decode((string) File::get(dirname(__DIR__, 3).'/config/settings/defaults.json'), true);
        Config::set('g7_settings.modules.sirsoft-board.basic_defaults.default_board_permissions', $defaults['defaults']['basic_defaults']['default_board_permissions']);
    }

    /**
     * 게시판마다 다른 manager·step 역할 이름을 비교용 이름으로 바꾸는 함수를 돌려줍니다.
     *
     * @param  string  $slug  게시판 slug
     * @return callable(string): string 바꾸는 함수
     */
    private function normalizer(string $slug): callable
    {
        return fn (string $role) => str_replace("sirsoft-board.{$slug}.", 'sirsoft-board.{slug}.', $role);
    }

    /**
     * 그룹 관리자 역할이 붙은 이 게시판 권한 키 수를 셉니다.
     *
     * @param  Board  $board  게시판
     * @param  BoardGroup  $group  그룹
     * @return int 키 수
     */
    private function groupRoleBoardKeyCount(Board $board, BoardGroup $group): int
    {
        return DB::table('role_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->join('roles as r', 'r.id', '=', 'rp.role_id')
            ->where('r.identifier', $group->adminRoleIdentifier())
            ->where('p.identifier', 'like', "sirsoft-board.{$board->slug}.%")
            ->count();
    }

    /**
     * 글쓰기 권한에 범위가 있으면 답변글 작성·HTML 사용에도 같은 범위로 옮긴다.
     *
     * @scenario actor=self_scope, list=granted, read=granted, access=allowed
     *
     * @effects upgrade_copies_roles_and_scope
     *
     * @return void 반환값 없음
     */
    public function test_write_scope_is_copied_to_reply_and_html(): void
    {
        $writeId = Permission::where('identifier', "sirsoft-board.{$this->board->slug}.posts.write")->value('id');
        DB::table('role_permissions')->where('permission_id', $writeId)->update(['scope_type' => 'role']);
        $this->assertNotEmpty($this->rolesOf('posts.write'), '전제 — 글쓰기 역할이 있다');

        (new SeedSplitBoardPermissions)->run($this->context());

        foreach (['posts.write-reply', 'posts.use-html'] as $key) {
            $this->assertSame($this->rolesOf('posts.write'), $this->rolesOf($key), $key);
            $this->assertSame(['role'], collect($this->rolesOf($key))->pluck('scope')->unique()->values()->all(), $key);
        }
    }

    /**
     * 권한 시드 스텝은 게시판 응답 캐시를 비우고 권한 변경 훅은 내지 않는다. 기본값 백필은 파일 소유자를 폴더와 같게 둔다.
     *
     * @scenario actor=member, list=granted, read=granted, access=allowed
     *
     * @effects upgrade_steps_flush_cache_without_hooks
     *
     * @return void 반환값 없음
     */
    public function test_steps_flush_board_cache_fire_no_hooks_and_keep_file_owner(): void
    {
        $tags = (new \ReflectionClassConstant(SeedSplitBoardPermissions::class, 'CACHE_TAGS'))->getValue();
        $cache = CacheDriverFactory::extension('module', 'sirsoft-board');
        $cache->remember('upg133-probe', fn () => 'old', 600, $tags);
        $this->assertSame('old', $cache->get('upg133-probe'), '전제 — 캐시가 저장된다');
        $fired = [];
        foreach (['sirsoft-board.permissions.after_create', 'sirsoft-board.permissions.after_update', 'sirsoft-board.permissions.read_roles_changed', 'sirsoft-board.board.after_update'] as $hook) {
            HookManager::addAction($hook, function () use (&$fired, $hook): void {
                $fired[] = $hook;
            });
        }

        (new SeedSplitBoardPermissions)->run($this->context());

        $this->assertNull($cache->get('upg133-probe'), '옛 권한으로 만든 응답이 남으면 업그레이드 뒤에도 옛 화면이 나간다');
        $this->assertSame([], $fired);
        $this->assertSame(0, DB::table('role_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('p.identifier', 'like', "sirsoft-board.{$this->board->slug}.posts.%")->whereNull('rp.granted_at')->count(), '부여 시각이 빈 연결이 남았다');

        $path = $this->settingsPath();
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode(['default_board_permissions' => ['posts.read' => ['admin'], 'posts.write' => ['admin']]]));
        (new BackfillSplitPermissionDefaults)->run($this->context());
        clearstatcache();
        $this->assertArrayHasKey('posts.list', json_decode((string) File::get($path), true)['default_board_permissions']);
        $this->assertSame(fileowner(dirname($path)), fileowner($path));
    }
}
