<?php

namespace Modules\Sirsoft\Board\Tests\Feature\LanguagePack;

require_once __DIR__.'/../../../upgrades/data/1.3.3/migrations/04_SeedSplitBoardPermissions.php';
require_once __DIR__.'/../../../upgrades/data/1.3.3/migrations/05_FillBoardPermissionTranslations.php';

use App\Enums\LanguagePackScope;
use App\Enums\LanguagePackSourceType;
use App\Enums\LanguagePackStatus;
use App\Extension\HookManager;
use App\Extension\UpgradeContext;
use App\Models\LanguagePack;
use App\Models\Permission;
use App\Providers\LanguagePackServiceProvider;
use App\Services\LanguagePack\LanguagePackRegistry;
use App\Services\LanguagePack\LanguagePackSeedInjector;
use App\Upgrades\Data\Ext\Modules\SirsoftBoard\V1_3_3\Migrations\FillBoardPermissionTranslations;
use App\Upgrades\Data\Ext\Modules\SirsoftBoard\V1_3_3\Migrations\SeedSplitBoardPermissions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Services\BoardPermissionService;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 언어팩 활성/비활성 시 board_types entity 시더 자동 재실행 회귀 테스트.
 *
 * 검증 시나리오:
 *   1. ja 모듈 언어팩 활성 → board_types.name 에 ja 키 자동 주입
 *   2. user_overrides=['name.ko'] 인 row 는 ko 보존, ja 자동 추가
 *
 * 실제 훅 체인 (HookManager::doAction → RunSeedersOnLanguagePackLifecycle 리스너 → Artisan::call)
 * 으로 검증하며 mock 미사용.
 */
class BoardLanguagePackSeederTriggerTest extends ModuleTestCase
{
    /**
     * 이전 실행이 남긴 언어팩·게시판 유형 행을 비우고 번역 레지스트리 캐시를 무효화합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        // module:seed 가 outer transaction 외부에서 commit 한 데이터 정리
        DB::table('language_packs')
            ->where('target_identifier', 'sirsoft-board')
            ->where('locale', 'ja')
            ->delete();
        DB::table('board_types')->where('id', '>', 0)->delete();

        // 캐시된 LanguagePackRegistry 정리 — 싱글톤을 갈아 끼우지 않고 캐시만 비운다. 부팅 때 등록된 번역 필터·주입기가
        // 그 인스턴스를 쥐고 있어, 교체하면 옛 인스턴스가 캐시를 이미 채운 실행에서만 새 활성 팩이 안 보여 흔들렸다(규칙).
        app(LanguagePackRegistry::class)->invalidate();
    }

    /**
     * ja 모듈 언어팩을 켜면 게시판 유형 이름에 ja 가 채워지는지 검증합니다.
     *
     * @scenario entity=board_types,override=none
     *
     * @effects lang_pack_activation_injects_ja_into_seeded_rows
     *
     * @return void 반환값 없음
     */
    public function test_module_lang_pack_activation_triggers_board_types_seeder(): void
    {
        // ja lang pack 비활성/없는 상태에서 시더 실행 — 환경에 따라 ja 키가 이미 있을 수 있으나
        // 본 테스트의 핵심은 "활성화 후 ja 키가 모든 row 에 보장됨" 검증.
        $this->ensureBoardTypesSeeded();

        $pack = $this->createBoardJaLanguagePack(LanguagePackStatus::Inactive);
        $pack->update([
            'status' => LanguagePackStatus::Active->value,
            'activated_at' => now(),
        ]);
        $this->refreshLanguagePackRegistry();
        HookManager::doAction('core.language_packs.activated', $pack->fresh());

        $this->assertJaKeyPresentInAllBoardTypes();
    }

    /**
     * 운영자가 고친 ko 이름은 지키고 ja 만 채우는지 검증합니다.
     *
     * @scenario entity=board_types,override=name_ko
     *
     * @effects operator_ko_edit_survives_ja_sync
     *
     * @return void 반환값 없음
     */
    public function test_user_overridden_ko_is_preserved_while_ja_auto_synced(): void
    {
        $this->ensureBoardTypesSeeded();

        DB::table('board_types')
            ->where('slug', 'basic')
            ->update([
                'name' => json_encode(['ko' => '사용자 수정 ko', 'en' => 'Basic List']),
                'user_overrides' => json_encode(['name.ko']),
            ]);

        $pack = $this->createBoardJaLanguagePack(LanguagePackStatus::Inactive);
        $pack->update([
            'status' => LanguagePackStatus::Active->value,
            'activated_at' => now(),
        ]);
        $this->refreshLanguagePackRegistry();
        HookManager::doAction('core.language_packs.activated', $pack->fresh());

        $row = DB::table('board_types')->where('slug', 'basic')->first(['name']);
        $name = json_decode($row->name, true);

        $this->assertEquals('사용자 수정 ko', $name['ko'] ?? null, 'ko 사용자 수정 보존');
        $this->assertEquals('基本形', $name['ja'] ?? null, 'ja 자동 동기화 (lang pack seed/board_types.json SSoT)');
    }

    /**
     * 게시판 유형 시더를 실행합니다.
     *
     * @return void 반환값 없음
     */
    private function ensureBoardTypesSeeded(): void
    {
        if (DB::table('board_types')->count() === 0) {
            // module:seed 가 Seeder->command 를 정상 주입하므로 Seeder 직접 호출 대신 Artisan 경유
            Artisan::call('module:seed', ['identifier' => 'sirsoft-board', '--force' => true]);
        }
    }

    /**
     * 모든 게시판 유형 이름에 ja 키가 있는지 단언합니다.
     *
     * @return void 반환값 없음
     */
    private function assertJaKeyPresentInAllBoardTypes(): void
    {
        $rows = DB::table('board_types')->get(['slug', 'name']);
        $this->assertNotEmpty($rows, 'board_types 시더가 기본 row 를 생성해야 함');
        foreach ($rows as $row) {
            $name = json_decode($row->name, true) ?: [];
            $this->assertArrayHasKey('ja', $name, "board_type '{$row->slug}' 에 ja 키 누락");
        }
    }

    /**
     * 게시판 ja 모듈 언어팩 행을 만듭니다.
     *
     * @param  LanguagePackStatus  $status  초기 상태
     * @return LanguagePack 생성된 언어팩
     */
    private function createBoardJaLanguagePack(LanguagePackStatus $status): LanguagePack
    {
        return LanguagePack::create([
            'identifier' => 'g7-module-sirsoft-board-ja',
            'vendor' => 'g7',
            'name' => 'Board JA Language Pack',
            'version' => '1.0.0-beta.1',
            'scope' => LanguagePackScope::Module->value,
            'target_identifier' => 'sirsoft-board',
            'locale' => 'ja',
            'locale_name' => 'Japanese',
            'locale_native_name' => '日本語',
            'text_direction' => 'ltr',
            'is_protected' => false,
            'manifest' => [
                'identifier' => 'g7-module-sirsoft-board-ja',
                'scope' => 'module',
                'target_identifier' => 'sirsoft-board',
                'locale' => 'ja',
            ],
            'status' => $status->value,
            'source_type' => LanguagePackSourceType::Bundled->value,
            'installed_at' => now(),
            'activated_at' => $status === LanguagePackStatus::Active ? now() : null,
        ]);
    }

    /**
     * 번역 레지스트리 캐시를 비우고 지원 로케일 설정을 다시 맞춥니다.
     *
     * @return void 반환값 없음
     */
    private function refreshLanguagePackRegistry(): void
    {
        $registry = app(LanguagePackRegistry::class);
        $registry->invalidate();
        config([
            'app.supported_locales' => $registry->getActiveCoreLocales(),
            'app.locale_names' => $registry->getLocaleNames(),
            'app.translatable_locales' => $registry->getActiveCoreLocales(),
        ]);
    }

    /**
     * ja 언어팩을 켜면 이미 있는 게시판의 권한 이름에도 ja 가 채워진다 (역할 관리 화면).
     *
     * @scenario entity=board_permissions,override=none
     *
     * @effects lang_pack_activation_injects_ja_into_board_permission_names
     *
     * @return void 반환값 없음
     */
    public function test_lang_pack_activation_translates_board_permission_names(): void
    {
        $board = Board::factory()->create(['slug' => 'ja-perm-'.uniqid(), 'name' => ['ko' => '자유', 'en' => 'Free']]);
        app(BoardPermissionService::class)->ensureBoardPermissions($board);
        $name = fn (string $suffix) => Permission::where('identifier', "sirsoft-board.{$board->slug}{$suffix}")->firstOrFail()->name;
        $this->assertArrayNotHasKey('ja', $name('.posts.read'));

        $this->createBoardJaLanguagePack(LanguagePackStatus::Active);
        $this->refreshLanguagePackRegistry();
        HookManager::doAction('core.language_packs.activated', LanguagePack::where('identifier', 'g7-module-sirsoft-board-ja')->firstOrFail());

        $this->assertSame('投稿を読む', $name('.posts.read')['ja'] ?? null);
        $this->assertSame('글 읽기', $name('.posts.read')['ko']);
        $this->assertSame(['ko' => '자유 게시판', 'en' => 'Free board'], array_intersect_key($name(''), ['ko' => 1, 'en' => 1]));
        $this->assertStringEndsWith('掲示板', $name('')['ja'] ?? '');
    }

    /**
     * 언어팩을 이미 켜 둔 사이트가 모듈을 업데이트하면 권한 이름에 번역이 채워지는지 검증합니다.
     *
     * 모듈 업데이트는 시더를 다시 돌리지 않고 04 스텝이 「글 읽기」를 한국어·영어로 다시 쓴다. 05 스텝이 그 뒤에 번역을 더한다.
     *
     * @scenario entity=board_permissions,override=none
     *
     * @effects module_upgrade_keeps_ja_board_permission_names
     *
     * @return void 반환값 없음
     */
    public function test_module_upgrade_fills_board_permission_translations(): void
    {
        $board = Board::factory()->create(['slug' => 'ja-upg-'.uniqid(), 'name' => ['ko' => '자유', 'en' => 'Free']]);
        app(BoardPermissionService::class)->ensureBoardPermissions($board);
        $texts = fn (): array => Permission::where('identifier', "sirsoft-board.{$board->slug}")
            ->orWhere('identifier', 'like', "sirsoft-board.{$board->slug}.%")
            ->orderBy('identifier')->get()
            ->mapWithKeys(fn (Permission $p) => [substr($p->identifier, strlen("sirsoft-board.{$board->slug}")) => ['name' => $p->name, 'description' => $p->description]])
            ->all();
        $upgrade = function (): void {
            $context = new UpgradeContext('1.3.2', '1.3.3', 'test', 'single');
            (new SeedSplitBoardPermissions)->run($context);
            (new FillBoardPermissionTranslations)->run($context);
        };

        $before = $texts();
        $upgrade();
        $this->assertSame($before, $texts(), '켜진 언어팩이 없으면 아무것도 바꾸지 않는다');

        $this->createBoardJaLanguagePack(LanguagePackStatus::Active);
        $this->refreshLanguagePackRegistry();
        app()->getProvider(LanguagePackServiceProvider::class)->registerExtensionSeedFilters(app(LanguagePackSeedInjector::class));
        $upgrade();

        $after = $texts();
        $this->assertCount(count((array) config('sirsoft-board.board_permission_definitions')) + 1, $after);
        foreach ($after as $key => $text) {
            foreach (['name', 'description'] as $field) {
                $this->assertNotSame('', (string) ($text[$field]['ja'] ?? ''), "{$key} {$field}");
                $this->assertEquals($before[$key][$field], array_diff_key($text[$field], ['ja' => 1]), "{$key} {$field}: 한국어·영어는 그대로");
            }
        }
        $this->assertSame('投稿を読む', $after['.posts.read']['name']['ja']);
        $this->assertSame('자유 掲示板', $after['']['name']['ja']);

        $upgrade();
        $this->assertSame($after, $texts(), '다시 돌려도 같다');
    }

    /**
     * 시더가 콘솔에 쓰는 문구 키가 ko·en 과 일본어 언어팩에 모두 있는지 검증합니다 (없으면 키 이름이 그대로 찍힌다).
     *
     * @scenario entity=board_permissions,override=none
     *
     * @effects seeder_console_messages_exist_in_every_locale
     *
     * @return void 반환값 없음
     */
    public function test_seeder_console_message_keys_exist_in_every_locale(): void
    {
        $module = dirname(__DIR__, 3);
        $keys = [];
        foreach (File::allFiles($module.'/database/seeders') as $file) {
            preg_match_all("/__\\('sirsoft-board::messages\\.([a-z0-9_.]+)'/", $file->getContents(), $matches);
            $keys = [...$keys, ...$matches[1]];
        }
        $this->assertContains('seeders.board_permission_name.synced', $keys);

        $files = [
            'ko' => $module.'/src/lang/ko/messages.php',
            'en' => $module.'/src/lang/en/messages.php',
            'ja' => base_path('lang-packs/_bundled/g7-module-sirsoft-board-ja/backend/ja/messages.php'),
        ];
        foreach ($files as $locale => $path) {
            $messages = require $path;
            $missing = array_values(array_filter(array_unique($keys), fn (string $key) => data_get($messages, $key) === null));
            $this->assertSame([], $missing, $locale);
        }
    }
}
