<?php

namespace Tests\Feature\Extension;

use App\Contracts\Extension\ModuleInterface;
use App\Extension\ModuleManager;
use App\Extension\Settings\ExtensionSettingsSynchronizer;
use App\Extension\Settings\SettingsBaseSnapshot;
use App\Extension\Settings\SettingsSyncSummary;
use App\Extension\TemplateManager;
use App\Models\Template;
use App\Services\TemplateSettingsService;
use App\Support\ExtensionStoragePath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Helpers\CreatesTemplateSettingsFixtures;
use Tests\TestCase;

/**
 * 설정 3자 병합의 경로 전수 — 확장 종류(템플릿·모듈·플러그인) × 기준을 얻는 경로(설치·스냅샷·백업·없음·재실행).
 *
 * 세 종류가 같은 시나리오를 돈다: 이전 판 기본 목록 `a, b, c` → 운영자가 `b` 를 지우고 `mine` 을 더해 `c, a, mine`
 * 으로 저장 → 새 판 기본 목록 `a, b, n, c`. 기대 결과는 `c, a, n, mine` — 새 항목 `n` 은 앞 이웃(`b` 는 운영자가
 * 지웠으므로 그 앞의 `a`) 뒤에 들어오고, 지운 `b` 는 돌아오지 않고, 운영자가 더한 `mine` 과 순서는 남는다.
 *
 * 템플릿은 설정 서비스(선언 스키마의 메뉴 칸), 모듈은 카테고리 파일, 플러그인은 단일 파일로 잰다.
 *
 * @scenario-manifest tests/scenarios/extension-settings-three-way-merge.yaml
 */
class SettingsSyncPathMatrixTest extends TestCase
{
    use CreatesTemplateSettingsFixtures;
    use RefreshDatabase;

    private const TEMPLATE = 'qa980-tpl';

    private const MODULE = 'qa980-mod';

    private const PLUGIN = 'qa980-plg';

    private const V1 = ['a', 'b', 'c'];

    private const OURS = ['c', 'a', 'mine'];

    private const V2 = ['a', 'b', 'n', 'c'];

    private const MERGED = ['c', 'a', 'n', 'mine'];

    /** @var list<string> 시험이 만든 백업 디렉토리 */
    private array $backups = [];

    /**
     * 시험이 만든 픽스처(템플릿·저장 디렉토리·백업)를 정리합니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->cleanUpTemplateSettingsFixtures();
        File::deleteDirectory(ExtensionStoragePath::module(self::MODULE));
        File::deleteDirectory(ExtensionStoragePath::plugin(self::PLUGIN));

        foreach ($this->backups as $backup) {
            File::deleteDirectory($backup);
        }

        parent::tearDown();
    }

    /**
     * 확장 종류 × 경로 조합.
     *
     * @return array<string, array{0: string, 1: string}> 조합 이름 => [종류, 경로]
     */
    public static function combinations(): array
    {
        $rows = [];

        foreach (['templates', 'modules', 'plugins'] as $type) {
            foreach (['install', 'update_snapshot_base', 'update_backup_base', 'update_no_base', 'rerun'] as $path) {
                $rows["{$type} × {$path}"] = [$type, $path];
            }
        }

        return $rows;
    }

    // 이 DataProvider 가 함께 검증하는 15조합 (docblock 은 @scenario 를 1건만 인식하므로 라인 주석으로 병기).
    // @scenario source=template, path=update_snapshot_base
    // @scenario source=template, path=update_backup_base
    // @scenario source=template, path=update_no_base
    // @scenario source=template, path=rerun
    // @scenario source=module, path=install
    // @scenario source=module, path=update_snapshot_base
    // @scenario source=module, path=update_backup_base
    // @scenario source=module, path=update_no_base
    // @scenario source=module, path=rerun
    // @scenario source=plugin, path=install
    // @scenario source=plugin, path=update_snapshot_base
    // @scenario source=plugin, path=update_backup_base
    // @scenario source=plugin, path=update_no_base
    // @scenario source=plugin, path=rerun

    /**
     * 조합마다 저장 파일·스냅샷·판정이 기대대로다.
     *
     * @scenario source=template, path=install
     *
     * @effects install_writes_base_snapshot, update_merges_new_defaults_into_stored_settings, missing_base_keeps_operator_settings_untouched, rerun_changes_nothing, base_resolves_snapshot_first_then_backup
     *
     * @param  string  $type  확장 종류 (`templates`·`modules`·`plugins`)
     * @param  string  $path  경로
     * @return void 반환값 없음
     */
    #[DataProvider('combinations')]
    public function test_path_matrix(string $type, string $path): void
    {
        $this->publish($type, self::V1);

        if ($path === 'install') {
            $this->install($type);

            $this->assertSame(self::V1, $this->snapshotList($type), '설치 직후 스냅샷은 그 판 기본값이다');
            $this->assertNull($this->storedList($type), '스냅샷을 남기는 것만으로 저장 파일이 생기지 않는다');

            return;
        }

        // 스냅샷이 기준인 경로만 설치 스냅샷을 갖는다 — 나머지는 스냅샷 도입 전에 설치된 사이트다
        if (in_array($path, ['update_snapshot_base', 'rerun'], true)) {
            $this->install($type);
        }

        $this->store($type, self::OURS);
        $backup = $path === 'update_backup_base' ? $this->backup($type, self::V1) : null;
        $this->publish($type, self::V2);

        $report = $this->update($type, $backup);

        if ($path === 'update_no_base') {
            $this->assertSame(self::OURS, $this->storedList($type), '기준이 없으면 운영자 값을 통째로 둔다');
            $this->assertSame(1, $report['kept_no_base_count']);
            $this->assertSame(0, $report['applied_count']);
            $this->assertSame('kept_no_base', $report['entries'][0]['verdict']);
            $this->assertSame(self::V2, $this->snapshotList($type), '다음 업데이트를 위해 스냅샷은 새 판으로 채운다');

            return;
        }

        $this->assertSame(self::MERGED, $this->storedList($type));
        $this->assertSame(1, $report['applied_count']);
        $this->assertSame(0, $report['kept_no_base_count']);
        $this->assertSame('merged', $report['entries'][0]['verdict']);
        $this->assertStringContainsString('n', $report['entries'][0]['applied'][0]['path']);
        $this->assertSame(self::V2, $this->snapshotList($type), '병합 뒤 스냅샷은 새 판 기본값이다');

        if ($path !== 'rerun') {
            return;
        }

        $again = $this->update($type, null);

        $this->assertSame(0, $again['applied_count'], '같은 업데이트를 다시 돌리면 반영할 것이 없다');
        $this->assertSame([], $again['entries']);
        $this->assertSame(self::MERGED, $this->storedList($type));
        $this->assertSame(array_values(array_unique(self::MERGED)), $this->storedList($type), '항목이 겹치지 않는다');
    }

    /**
     * 확장 종류.
     *
     * @return array<string, array{0: string}> 종류 이름 => [종류]
     */
    public static function types(): array
    {
        return ['templates' => ['templates'], 'modules' => ['modules'], 'plugins' => ['plugins']];
    }

    /**
     * 검수 서버(stage)의 업데이트는 공유 설정 파일과 기준 사본을 쓰지 않고 「운영 반영 때 병합」을 결과에 남긴다.
     * 같은 상태에서 운영 서버(live)가 돌리면 옛 기준으로 병합한다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects stage_update_defers_settings_merge_to_live
     *
     * @param  string  $type  확장 종류
     * @return void 반환값 없음
     */
    #[DataProvider('types')]
    public function test_stage_server_defers_settings_merge_to_live(string $type): void
    {
        $this->publish($type, self::V1);
        $this->install($type);
        $this->store($type, self::OURS);
        $this->publish($type, self::V2);

        config(['core.runtime_role' => 'stage']);
        $report = $this->update($type, $type === 'templates' ? null : $this->backup($type, self::V1));

        $this->assertSame(self::OURS, $this->storedList($type), '검수 서버는 공유 설정 파일을 쓰지 않는다');
        $this->assertSame(self::V1, $this->snapshotList($type), '기준 사본도 옛 판에 머문다 — 운영 서버 병합의 기준');
        $this->assertTrue($report['deferred_to_live'] ?? false);
        $this->assertSame(0, $report['applied_count']);
        $this->assertSame([], $report['entries']);
        $this->assertStringContainsString('stage:apply-to-live', (string) SettingsSyncSummary::text($report));

        config(['core.runtime_role' => 'live']);
        $live = $this->update($type, null);

        $this->assertSame(self::MERGED, $this->storedList($type), '운영 서버가 옛 기준으로 병합한다');
        $this->assertSame(self::V2, $this->snapshotList($type));
        $this->assertSame(1, $live['applied_count']);
        $this->assertArrayNotHasKey('deferred_to_live', $live);
    }

    /**
     * 템플릿을 매니저로 설치하면 설치가 끝난 자리에서 그 판 기본값의 기준 사본이 생긴다 — 위 행렬의 템플릿 설치 조합은
     * 설정 서비스를 직접 부르므로, 설치 경로가 그 호출에 닿는지는 이 시험이 잰다.
     *
     * @scenario source=template, path=install
     *
     * @effects install_writes_base_snapshot
     *
     * @return void 반환값 없음
     */
    public function test_template_install_through_manager_writes_base_snapshot(): void
    {
        $this->publish('templates', self::V1);
        $root = base_path('templates/'.self::TEMPLATE);
        // 설치 검증이 요구하는 에러 레이아웃 3종 — 설치 전 상태라 DB 행은 지운다
        File::put($root.'/template.json', json_encode([
            'identifier' => self::TEMPLATE, 'vendor' => 'qa434', 'name' => ['ko' => self::TEMPLATE, 'en' => self::TEMPLATE],
            'version' => '1.0.0', 'type' => 'user', 'description' => ['ko' => '', 'en' => ''],
            'error_config' => ['layouts' => ['404' => 'errors/404', '403' => 'errors/403', '500' => 'errors/500']],
        ]));
        File::ensureDirectoryExists($root.'/layouts/errors');
        foreach (['404', '403', '500'] as $code) {
            File::put($root."/layouts/errors/{$code}.json", json_encode(['version' => '1.0.0', 'layout_name' => "errors/{$code}", 'components' => []]));
        }
        Template::where('identifier', self::TEMPLATE)->delete();

        $manager = app(TemplateManager::class);
        $manager->loadTemplates();
        $this->assertTrue($manager->installTemplate(self::TEMPLATE));

        $this->assertSame(self::V1, $this->snapshotList('templates'), '설치 직후 기준 사본은 그 판 기본값이다');
        $this->assertNull($this->storedList('templates'), '설치만으로 저장 파일이 생기지 않는다');
    }

    /**
     * 기준 스냅샷이 있어도 실제 설정 코드의 읽기·저장·선언 밖 키 정리·모듈 설치 초기값 넣기는 그대로다.
     * 스냅샷을 일부러 선언과 다른 값으로 써 두므로, 어느 쪽이든 스냅샷을 저장값으로 읽으면 값이 달라져 실패한다.
     *
     * @scenario source=template, path=install
     *
     * @effects snapshot_does_not_interfere_with_settings_files
     *
     * @return void 반환값 없음
     */
    public function test_base_snapshot_does_not_interfere_with_real_settings_code(): void
    {
        $snapshot = app(SettingsBaseSnapshot::class);
        $foreign = ['main' => ['menu' => [['id' => 'a', 'kind' => 'a']], 'ghost' => 1], 'ghost' => ['x' => 1]];

        // ① 읽기 — 저장값이 없으면 선언 기본값이 나온다 (스냅샷 값이 아니다)
        $this->publish('templates', self::V1);
        $snapshot->writeAll('templates', self::TEMPLATE, $foreign);
        $service = app()->make(TemplateSettingsService::class);

        $this->assertSame(self::V1, array_column($service->get(self::TEMPLATE, 'main.menu'), 'id'));
        $this->assertArrayNotHasKey('ghost', $service->get(self::TEMPLATE));
        $this->assertArrayNotHasKey('ghost', $service->get(self::TEMPLATE, 'main'));

        // ② 저장 — 저장 파일만 생기고 스냅샷은 그대로다
        $this->store('templates', self::OURS);

        $this->assertSame(self::OURS, $this->storedList('templates'));
        $this->assertSame($foreign['main'], $snapshot->read('templates', self::TEMPLATE, 'main'));
        $this->assertSame(self::OURS, array_column(app()->make(TemplateSettingsService::class)->get(self::TEMPLATE, 'main.menu'), 'id'));

        // ③ 선언 밖 키 정리 — 선언에 없는 키·섹션은 저장 파일에 남지 않고, 그 정리가 스냅샷을 건드리지 않는다
        $menu = json_decode(File::get($this->settingsDirectory('templates').'/main.json'), true)['menu'];
        $this->assertTrue(app()->make(TemplateSettingsService::class)->save(self::TEMPLATE, [
            'main' => ['menu' => $menu, 'undeclared' => 1],
            SettingsBaseSnapshot::DIRECTORY => ['x' => 1],
        ]));

        $this->assertSame(['menu'], array_keys(json_decode(File::get($this->settingsDirectory('templates').'/main.json'), true)));
        $this->assertSame(['main.json'], array_map(fn ($file) => $file->getFilename(), File::files($this->settingsDirectory('templates'))));
        $this->assertSame($foreign['main'], $snapshot->read('templates', self::TEMPLATE, 'main'));
        $this->assertSame($foreign['ghost'], $snapshot->read('templates', self::TEMPLATE, 'ghost'));

        // ④ 모듈 설치 초기값 — 스냅샷만 있고 카테고리 파일이 없으면 실제 설치 코드가 초기값을 넣는다
        $declaration = storage_path('app/extension_backups/modules/'.self::MODULE.'_qa980_seed/defaults.json');
        $this->backups[] = dirname($declaration);
        File::ensureDirectoryExists(dirname($declaration));
        File::put($declaration, json_encode(['_meta' => ['categories' => ['basic']], 'defaults' => $this->defaults('modules', self::V1)]));
        $snapshot->writeAll('modules', self::MODULE, ['basic' => ['ext' => ['other']]]);

        $module = \Mockery::mock(ModuleInterface::class);
        $module->shouldReceive('getIdentifier')->andReturn(self::MODULE);
        $module->shouldReceive('getSettingsDefaultsPath')->andReturn($declaration);
        $module->shouldReceive('getComputedSettingKeys')->andReturn([]);

        $seed = new \ReflectionMethod(ModuleManager::class, 'initializeModuleSettings');
        $seed->invoke(app(ModuleManager::class), $module);

        $this->assertSame(self::V1, $this->storedList('modules'), '스냅샷 폴더가 있어도 초기값 넣기를 건너뛰지 않는다');
        $this->assertSame(['ext' => ['other']], $snapshot->read('modules', self::MODULE, 'basic'), '초기값 넣기가 스냅샷을 덮어쓰지 않는다');
    }

    /**
     * 그 판의 기본값 선언을 확장 디렉토리에 둡니다 (템플릿은 처음 한 번 DB 행도 만든다).
     *
     * @param  string  $type  확장 종류
     * @param  list<string>  $items  기본 목록
     * @return void 반환값 없음
     */
    private function publish(string $type, array $items): void
    {
        if ($type !== 'templates') {
            return;   // 모듈·플러그인은 병합기에 기본값을 직접 넘긴다
        }

        $path = base_path('templates/'.self::TEMPLATE.'/config/settings/defaults.json');

        if (! File::exists($path)) {
            $this->makeSettingsTemplate(self::TEMPLATE, 'user', 'active', $this->templateDeclaration($items));
        } else {
            File::put($path, json_encode($this->templateDeclaration($items), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        app(TemplateSettingsService::class)->clearCache();
    }

    /**
     * 템플릿 선언 — 섹션 하나에 메뉴 칸 하나.
     *
     * @param  list<string>  $kinds  기본 메뉴의 자동 항목 순서
     * @return array<string, mixed> 선언
     */
    private function templateDeclaration(array $kinds): array
    {
        return [
            '_meta' => ['version' => '2.0.0', 'categories' => ['main']],
            'sections' => ['main' => ['label' => '메인']],
            'defaults' => ['main' => ['menu' => array_map(fn (string $kind) => ['id' => $kind, 'kind' => $kind], $kinds)]],
            'schema' => ['main' => ['menu' => [
                'type' => 'menu',
                'label' => '메뉴',
                'auto_items' => array_fill_keys(['a', 'b', 'c', 'n'], ['label' => '자동']),
            ]]],
            'frontend_schema' => ['main' => ['expose' => true]],
        ];
    }

    /**
     * 모듈·플러그인의 기본값 — 모듈은 카테고리 하나, 플러그인은 평탄.
     *
     * @param  string  $type  확장 종류
     * @param  list<string>  $items  기본 목록
     * @return array<string, mixed> `defaults` 블록
     */
    private function defaults(string $type, array $items): array
    {
        return $type === 'modules' ? ['basic' => ['ext' => $items, 'per_page' => 10]] : ['ext' => $items, 'per_page' => 10];
    }

    /**
     * 설치 직후 스냅샷을 남깁니다.
     *
     * @param  string  $type  확장 종류
     * @return void 반환값 없음
     */
    private function install(string $type): void
    {
        if ($type === 'templates') {
            app(TemplateSettingsService::class)->snapshotDefaults(self::TEMPLATE);

            return;
        }

        app(ExtensionSettingsSynchronizer::class)->snapshotOnInstall($type, $this->identifier($type), $this->defaults($type, self::V1));
    }

    /**
     * 운영자 저장값을 씁니다.
     *
     * @param  string  $type  확장 종류
     * @param  list<string>  $items  운영자 목록
     * @return void 반환값 없음
     */
    private function store(string $type, array $items): void
    {
        if ($type === 'templates') {
            $menu = array_map(fn (string $id) => $id === 'mine'
                ? ['id' => 'mine', 'kind' => 'link', 'label' => ['ko' => '내 링크'], 'url' => '/mine']
                : ['id' => $id, 'kind' => $id], $items);

            $this->assertTrue(app(TemplateSettingsService::class)->save(self::TEMPLATE, ['main' => ['menu' => $menu]]));

            return;
        }

        $directory = $this->settingsDirectory($type);
        File::ensureDirectoryExists($directory);
        File::put(
            $directory.'/'.($type === 'modules' ? 'basic' : SettingsBaseSnapshot::SINGLE).'.json',
            json_encode(['ext' => $items, 'per_page' => 10], JSON_PRETTY_PRINT)
        );
    }

    /**
     * 이전 판 기본값이 든 업데이트 백업 디렉토리를 만듭니다.
     *
     * @param  string  $type  확장 종류
     * @param  list<string>  $items  이전 판 기본 목록
     * @return string 백업 경로
     */
    private function backup(string $type, array $items): string
    {
        $backup = storage_path('app/extension_backups/'.$type.'/'.$this->identifier($type).'_qa980_'.uniqid());
        $this->backups[] = $backup;
        File::ensureDirectoryExists($backup.'/config/settings');
        File::put($backup.'/config/settings/defaults.json', json_encode(
            $type === 'templates' ? $this->templateDeclaration($items) : ['defaults' => $this->defaults($type, $items)]
        ));

        return $backup;
    }

    /**
     * 업데이트 뒤 설정 병합을 실행합니다.
     *
     * @param  string  $type  확장 종류
     * @param  string|null  $backup  백업 경로
     * @return array<string, mixed> 병합 요약
     */
    private function update(string $type, ?string $backup): array
    {
        if ($type === 'templates') {
            return app()->make(TemplateSettingsService::class)->refreshAfterPackageChange(self::TEMPLATE, $backup);
        }

        return app(ExtensionSettingsSynchronizer::class)->sync($type, $this->identifier($type), $this->defaults($type, self::V2), [], $backup);
    }

    /**
     * 저장 파일의 목록을 읽습니다 (템플릿은 메뉴 항목 id).
     *
     * @param  string  $type  확장 종류
     * @return list<string>|null 목록 (저장 파일이 없으면 null)
     */
    private function storedList(string $type): ?array
    {
        $file = match ($type) {
            'templates' => 'main',
            'modules' => 'basic',
            default => SettingsBaseSnapshot::SINGLE,
        };

        return $this->listIn($this->settingsDirectory($type).'/'.$file.'.json', $type);
    }

    /**
     * 스냅샷의 목록을 읽습니다.
     *
     * @param  string  $type  확장 종류
     * @return list<string>|null 목록 (스냅샷이 없으면 null)
     */
    private function snapshotList(string $type): ?array
    {
        $file = match ($type) {
            'templates' => 'main',
            'modules' => 'basic',
            default => SettingsBaseSnapshot::SINGLE,
        };

        return $this->listIn($this->settingsDirectory($type).'/'.SettingsBaseSnapshot::DIRECTORY.'/'.$file.'.json', $type);
    }

    /**
     * 설정 파일에서 목록을 꺼냅니다.
     *
     * @param  string  $path  파일 경로
     * @param  string  $type  확장 종류
     * @return list<string>|null 목록 (파일이 없으면 null)
     */
    private function listIn(string $path, string $type): ?array
    {
        if (! File::exists($path)) {
            return null;
        }

        $data = json_decode(File::get($path), true);

        return $type === 'templates' ? array_column($data['menu'], 'id') : $data['ext'];
    }

    /**
     * 설정 저장 디렉토리.
     *
     * @param  string  $type  확장 종류
     * @return string 절대 경로
     */
    private function settingsDirectory(string $type): string
    {
        return match ($type) {
            'templates' => ExtensionStoragePath::template(self::TEMPLATE, 'settings'),
            'modules' => ExtensionStoragePath::module(self::MODULE, 'settings'),
            default => ExtensionStoragePath::plugin(self::PLUGIN, 'settings'),
        };
    }

    /**
     * 종류별 픽스처 식별자.
     *
     * @param  string  $type  확장 종류
     * @return string 식별자
     */
    private function identifier(string $type): string
    {
        return match ($type) {
            'templates' => self::TEMPLATE,
            'modules' => self::MODULE,
            default => self::PLUGIN,
        };
    }
}
