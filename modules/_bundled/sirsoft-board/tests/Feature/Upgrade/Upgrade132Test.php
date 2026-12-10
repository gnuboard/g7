<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Upgrade;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Extension\UpgradeContext;
use App\Models\Permission;
use App\Models\Role;
use App\Support\ExtensionStoragePath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Modules\Sirsoft\Board\Services\BoardSettingsService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Upgrades\Upgrade_1_3_2;

/**
 * 게시판 1.3.2 업그레이드 — 링크 입력 권한(posts.write-link) 소급과 새 기본값 병합
 *
 * 검증 목적:
 * - 스텝 01: 저장된 기본 권한 설정에 posts.write-link=[admin,user] 가 posts.write-notice 바로 뒤에 들어가고, 재실행·운영자 조정값은 그대로
 * - 스텝 02: 기존 게시판마다 권한 행이 생기고 admin·user·게시판 관리자·스텝 역할이 붙는다, 재실행해도 건수가 같다(멱등)
 * - 새 스칼라 기본값(use_link·link_count·show_download_count·use_file_description, link_download_dedupe_minutes)은
 *   스텝 없이 카테고리 1단계 병합으로 저장본 위에 채워진다
 *
 * 설정 파일은 기반 클래스(RestoresBoardSettingsStorage)가 시험 전 상태로 되돌린다.
 */
class Upgrade132Test extends BoardTestCase
{
    /**
     * 테스트 게시판 슬러그를 반환합니다.
     *
     * @return string 게시판 슬러그
     */
    protected function getTestBoardSlug(): string
    {
        return 'upgrade-132';
    }

    /**
     * 저장된 기본 권한 설정에 링크 입력 권한이 기준 키 뒤로 들어가고, 재실행해도 같으며 운영자가 바꾼 값은 그대로다.
     *
     * @scenario case=step01_backfills_saved_default_permissions_idempotently
     *
     * @effects saved_default_permissions_gain_write_link, upgrade_step_idempotent, operator_adjusted_default_left_untouched
     *
     * @return void 반환값 없음
     */
    public function test_step01_backfills_saved_default_permissions_idempotently(): void
    {
        $this->writeSettings('basic_defaults', [
            'per_page' => 33,
            'default_board_permissions' => [
                'posts.read' => ['admin', 'user', 'guest'],
                'posts.write-notice' => ['admin'],
                'comments.read' => ['admin', 'user', 'guest'],
            ],
        ]);

        $this->runUpgrade();
        $this->runUpgrade();

        $saved = $this->readSettings('basic_defaults');
        $this->assertSame(['admin', 'user'], $saved['default_board_permissions']['posts.write-link']);
        $this->assertSame(
            ['posts.read', 'posts.write-notice', 'posts.write-link', 'comments.read'],
            array_keys($saved['default_board_permissions']),
            '권한 화면 순서대로 posts.write-notice 바로 뒤에 들어가야 한다'
        );
        $this->assertSame(33, $saved['per_page']);

        $saved['default_board_permissions']['posts.write-link'] = ['admin'];
        $this->writeSettings('basic_defaults', $saved);

        $this->runUpgrade();

        $this->assertSame(['admin'], $this->readSettings('basic_defaults')['default_board_permissions']['posts.write-link']);
    }

    /**
     * 저장된 기본 설정 파일이 없으면 스텝 01 은 아무것도 만들지 않는다.
     *
     * @scenario case=step01_skips_when_settings_file_missing
     *
     * @effects missing_settings_file_skipped
     *
     * @return void 반환값 없음
     */
    public function test_step01_skips_when_settings_file_missing(): void
    {
        File::delete($this->settingsPath('basic_defaults'));

        $this->runUpgrade();

        $this->assertFileDoesNotExist($this->settingsPath('basic_defaults'));
    }

    /**
     * 기존 게시판에 권한 행과 기본 역할(admin·user·관리자·스텝)이 붙고, 재실행해도 건수가 같다.
     * 권한 체계가 아직 없는 게시판(카테고리 권한 없음)은 건너뛴다.
     *
     * @scenario case=step02_seeds_existing_board_permission_idempotently
     *
     * @effects existing_board_gets_write_link_permission_with_default_roles, upgrade_step_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_step02_seeds_existing_board_permission_idempotently(): void
    {
        $slug = $this->board->slug;
        $category = Permission::create([
            'identifier' => "sirsoft-board.{$slug}",
            'name' => ['ko' => '게시판', 'en' => 'Board'],
            'type' => 'admin',
        ]);
        foreach (['manager', 'step'] as $kind) {
            Role::create(['identifier' => "sirsoft-board.{$slug}.{$kind}", 'name' => ['ko' => $kind, 'en' => $kind]]);
        }

        $this->runUpgrade();

        $permission = DB::table('permissions')->where('identifier', "sirsoft-board.{$slug}.posts.write-link")->first();
        $this->assertNotNull($permission, '기존 게시판에 링크 입력 권한 행이 생겨야 한다');
        $this->assertSame($category->id, (int) $permission->parent_id);
        $this->assertSame('user', $permission->type);
        $this->assertSame('링크 입력', json_decode($permission->name, true)['ko']);

        $this->assertSame(
            ['admin', "sirsoft-board.{$slug}.manager", "sirsoft-board.{$slug}.step", 'user'],
            $this->roleIdentifiersOf((int) $permission->id)
        );

        $this->runUpgrade();

        $this->assertSame(1, DB::table('permissions')->where('identifier', "sirsoft-board.{$slug}.posts.write-link")->count());
        $this->assertSame(4, DB::table('role_permissions')->where('permission_id', $permission->id)->count(), '재실행해도 역할 연결이 늘면 안 된다');
    }

    /**
     * 권한 체계가 없는 게시판(카테고리 권한 없음)은 부분 생성하지 않는다.
     *
     * @scenario case=step02_skips_board_without_permission_tree
     *
     * @effects board_without_permission_tree_skipped
     *
     * @return void 반환값 없음
     */
    public function test_step02_skips_board_without_permission_tree(): void
    {
        $this->runUpgrade();

        $this->assertFalse(DB::table('permissions')->where('identifier', "sirsoft-board.{$this->board->slug}.posts.write-link")->exists());
    }

    /**
     * 새 스칼라 기본값은 스텝 없이 저장본 위에 병합된다 — 저장된 다른 값은 그대로다.
     *
     * @scenario case=new_scalar_defaults_merge_over_saved_settings
     *
     * @effects new_scalar_defaults_merged_over_saved_settings
     *
     * @return void 반환값 없음
     */
    public function test_new_scalar_defaults_merge_over_saved_settings(): void
    {
        $this->writeSettings('basic_defaults', ['per_page' => 33]);
        $this->writeSettings('spam_security', ['view_count_cache_ttl' => 3600]);

        $service = app(BoardSettingsService::class);
        $service->clearCache();

        $basic = $service->getSettings('basic_defaults');
        $this->assertSame(33, (int) $basic['per_page']);
        $this->assertFalse($basic['use_link']);
        $this->assertSame(2, (int) $basic['link_count']);
        $this->assertFalse($basic['show_download_count']);
        $this->assertFalse($basic['use_file_description']);

        $spam = $service->getSettings('spam_security');
        $this->assertSame(3600, (int) $spam['view_count_cache_ttl']);
        $this->assertSame(30, (int) $spam['link_download_dedupe_minutes']);
    }

    /**
     * 배포 기본값 파일(_bundled defaults.json)에 새 스칼라 기본값이 꺼짐·2개·30분으로 들어 있다 — 업그레이드가 이 파일을
     * 활성 사본으로 복사하면 위 병합이 기존 설치에 새 키를 채운다.
     *
     * @scenario case=bundled_defaults_declare_new_scalar_keys
     *
     * @effects new_scalar_defaults_merged_over_saved_settings
     *
     * @return void 반환값 없음
     */
    public function test_bundled_defaults_declare_new_scalar_keys(): void
    {
        $defaults = json_decode((string) File::get(dirname(__DIR__, 3).'/config/settings/defaults.json'), true);

        $this->assertFalse($defaults['defaults']['basic_defaults']['use_link']);
        $this->assertSame(2, $defaults['defaults']['basic_defaults']['link_count']);
        $this->assertFalse($defaults['defaults']['basic_defaults']['show_download_count']);
        $this->assertFalse($defaults['defaults']['basic_defaults']['use_file_description']);
        $this->assertSame(['admin', 'user'], $defaults['defaults']['basic_defaults']['default_board_permissions']['posts.write-link']);
        $this->assertSame(30, $defaults['defaults']['spam_security']['link_download_dedupe_minutes']);
    }

    // =========================================================================
    // 도우미
    // =========================================================================

    /**
     * 1.3.2 업그레이드 스텝을 실행합니다.
     *
     * @return void 반환값 없음
     */
    private function runUpgrade(): void
    {
        (new Upgrade_1_3_2)->run(new UpgradeContext('1.3.1', '1.3.2', '1.3.2', 'extension-upgrade'));
    }

    /**
     * 권한에 붙은 역할 식별자를 정렬해 돌려줍니다.
     *
     * @param  int  $permissionId  권한 ID
     * @return array<int, string> 역할 식별자
     */
    private function roleIdentifiersOf(int $permissionId): array
    {
        return DB::table('role_permissions')
            ->join('roles', 'roles.id', '=', 'role_permissions.role_id')
            ->where('role_permissions.permission_id', $permissionId)
            ->orderBy('roles.identifier')
            ->pluck('roles.identifier')
            ->all();
    }

    /**
     * 설정 카테고리 파일 경로를 반환합니다.
     *
     * @param  string  $category  카테고리
     * @return string 경로
     */
    private function settingsPath(string $category): string
    {
        return ExtensionStoragePath::module('sirsoft-board', 'settings')."/{$category}.json";
    }

    /**
     * 설정 카테고리 파일을 씁니다.
     *
     * @param  string  $category  카테고리
     * @param  array<string, mixed>  $settings  설정
     * @return void 반환값 없음
     */
    private function writeSettings(string $category, array $settings): void
    {
        File::ensureDirectoryExists(dirname($this->settingsPath($category)));
        File::put($this->settingsPath($category), json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * 설정 카테고리 파일을 읽습니다.
     *
     * @param  string  $category  카테고리
     * @return array<string, mixed> 설정
     */
    private function readSettings(string $category): array
    {
        return json_decode((string) File::get($this->settingsPath($category)), true);
    }
}
