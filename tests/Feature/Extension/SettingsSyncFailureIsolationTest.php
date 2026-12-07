<?php

namespace Tests\Feature\Extension;

use App\Contracts\Extension\ModuleInterface;
use App\Contracts\Extension\PluginInterface;
use App\Contracts\Repositories\AttachmentRepositoryInterface;
use App\Contracts\Repositories\TemplateRepositoryInterface;
use App\Extension\ExtensionManager;
use App\Extension\Helpers\ExtensionPendingHelper;
use App\Extension\Helpers\FilePermissionHelper;
use App\Extension\ModuleManager;
use App\Extension\PluginManager;
use App\Extension\Settings\ExtensionSettingsDeclaration;
use App\Extension\Settings\ExtensionSettingsSynchronizer;
use App\Extension\Settings\SettingsBaseSnapshot;
use App\Extension\Support\LifecycleWarnings;
use App\Extension\Template\TemplateSettingsSchema;
use App\Extension\TemplateManager;
use App\Extension\Vendor\VendorMode;
use App\Models\Module;
use App\Models\Plugin;
use App\Services\LayoutService;
use App\Services\ModuleService;
use App\Services\ModuleSettingsService;
use App\Services\PluginSettingsService;
use App\Services\TemplateSettingsService;
use App\Support\ExtensionStoragePath;
use App\Support\RouteCacheHelper;
use App\Support\SettingsVersion;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Concerns\BuildsLayoutMergeFixtures;
use Tests\TestCase;

/**
 * 설정 병합이 실패해도 업데이트는 멈추지 않고, 한 묶음의 실패가 다른 묶음을 막지 않는다.
 *
 * 병합은 업데이트의 부가 단계다 — 기준을 못 읽거나, 저장 파일이 깨졌거나, 병합 결과가 검증에 걸려도 그 묶음의
 * 운영자 값을 그대로 두고 경고로 남긴다.
 *
 * @scenario-manifest tests/scenarios/extension-settings-three-way-merge.yaml
 */
class SettingsSyncFailureIsolationTest extends TestCase
{
    use BuildsLayoutMergeFixtures;
    use DatabaseTransactions;

    private const MODULE = 'qa980-iso';

    private const PLUGIN = 'qa980-iso-plugin';

    /** 이 시험이 라우트 캐시 재생성을 미뤘는지 — 정리 때 되돌린다 */
    private bool $deferRouteCache = false;

    /**
     * 경고 수집기를 비우고 시작합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        LifecycleWarnings::current()->clear();
    }

    /**
     * 픽스처 디스크 산출물을 정리합니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->cleanupLayoutMergeFixtures();
        File::deleteDirectory(ExtensionStoragePath::module(self::MODULE));
        File::deleteDirectory(ExtensionStoragePath::plugin(self::PLUGIN));
        LifecycleWarnings::current()->clear();
        if ($this->deferRouteCache) {
            $this->setRouteCacheDeferDepth(0);
        }

        parent::tearDown();
    }

    /**
     * 섹션 두 개(`header` 메뉴, `footer` 메뉴)를 가진 템플릿 선언.
     *
     * @param  list<string>  $headerKinds  헤더 기본 메뉴
     * @param  list<string>  $footerKinds  푸터 기본 메뉴
     * @param  list<string>  $autoKinds  선언된 자동 항목
     * @return array<string, mixed> 선언
     */
    private function declaration(array $headerKinds, array $footerKinds, array $autoKinds = ['a', 'b', 'n']): array
    {
        $items = fn (array $kinds): array => array_map(fn (string $kind) => ['id' => $kind, 'kind' => $kind], $kinds);
        $field = ['type' => 'menu', 'label' => '메뉴', 'auto_items' => array_fill_keys($autoKinds, ['label' => '자동'])];

        return [
            '_meta' => ['version' => '2.0.0', 'categories' => ['header', 'footer']],
            'sections' => ['header' => ['label' => '헤더'], 'footer' => ['label' => '푸터']],
            'defaults' => ['header' => ['menu' => $items($headerKinds)], 'footer' => ['menu' => $items($footerKinds)]],
            'schema' => ['header' => ['menu' => $field], 'footer' => ['menu' => $field]],
            'frontend_schema' => ['header' => ['expose' => true], 'footer' => ['expose' => true]],
        ];
    }

    /**
     * 픽스처 템플릿을 설치하고 두 섹션을 운영자 값으로 저장합니다(이전 판 기본 메뉴 `a, b` 에서 `b` 만 남김).
     *
     * @return TemplateSettingsService 설정 서비스
     */
    private function installTemplateWithStoredSections(): TemplateSettingsService
    {
        $this->makeFixtureTemplate(['home.json' => ['version' => '1.0.0', 'layout_name' => 'home', 'components' => []]]);
        $this->writeFixtureTemplateManifest();
        $this->fixturePaths[] = ExtensionStoragePath::template($this->fixtureTemplate);
        $this->writeDeclaration($this->declaration(['a', 'b'], ['a', 'b']));

        $service = app()->make(TemplateSettingsService::class);
        $service->snapshotDefaults($this->fixtureTemplate);
        $this->assertTrue($service->save($this->fixtureTemplate, [
            'header' => ['menu' => [['id' => 'b', 'kind' => 'b']]],
            'footer' => ['menu' => [['id' => 'b', 'kind' => 'b']]],
        ]));

        return $service;
    }

    /**
     * 설치된 템플릿의 설정 선언을 바꿉니다.
     *
     * @param  array<string, mixed>  $declaration  선언
     * @return void 반환값 없음
     */
    private function writeDeclaration(array $declaration): void
    {
        $directory = base_path("templates/{$this->fixtureTemplate}/config/settings");
        File::ensureDirectoryExists($directory);
        File::put($directory.'/defaults.json', json_encode($declaration, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * 저장된 섹션의 메뉴 항목 id 를 읽습니다.
     *
     * @param  string  $section  섹션
     * @return list<string> 항목 id
     */
    private function storedIds(string $section): array
    {
        $path = ExtensionStoragePath::template($this->fixtureTemplate, 'settings').'/'.$section.'.json';

        return array_column(json_decode(File::get($path), true)['menu'], 'id');
    }

    /**
     * 병합 결과가 검증에 걸린 섹션은 운영자 값을 두고, 다른 섹션은 정상으로 병합된다. 걸린 섹션의 스냅샷은 올리지 않는다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects invalid_merge_result_keeps_operator_value, one_category_failure_does_not_block_others
     *
     * @return void 반환값 없음
     */
    public function test_invalid_merge_result_keeps_operator_value_and_other_section_still_merges(): void
    {
        $service = $this->installTemplateWithStoredSections();

        // 운영자가 헤더에 id 가 `n` 인 링크를 넣어 뒀다 — 새 판이 더한 자동 항목 n(id 도 n)을 끼우면 id 가 겹쳐 검증에 걸린다
        $this->assertTrue($service->save($this->fixtureTemplate, ['header' => ['menu' => [
            ['id' => 'b', 'kind' => 'b'],
            ['id' => 'n', 'kind' => 'link', 'label' => ['ko' => '내 링크'], 'url' => '/mine'],
        ]]]));
        $this->writeDeclaration($this->declaration(['a', 'b', 'n'], ['a', 'b', 'n']));

        $report = app()->make(TemplateSettingsService::class)->refreshAfterPackageChange($this->fixtureTemplate);

        $this->assertSame(['b', 'n'], $this->storedIds('header'), '검증에 걸린 섹션은 운영자 값 그대로다');
        $this->assertSame(['b', 'link'], array_column(json_decode(File::get(ExtensionStoragePath::template($this->fixtureTemplate, 'settings').'/header.json'), true)['menu'], 'kind'));
        $this->assertSame(['b', 'n'], $this->storedIds('footer'), '다른 섹션은 병합된다');
        $this->assertSame(1, $report['kept_invalid_count']);
        $this->assertSame(1, $report['applied_count']);

        $entries = array_column($report['entries'], null, 'category');
        $this->assertSame('kept_invalid', $entries['header']['verdict']);
        $this->assertSame('validation_failed', $entries['header']['conflicts'][0]['reason']);
        $this->assertSame('merged', $entries['footer']['verdict']);

        $snapshot = app(SettingsBaseSnapshot::class);
        $this->assertSame(['a', 'b'], array_column($snapshot->read('templates', $this->fixtureTemplate, 'header')['menu'], 'id'), '걸린 섹션의 기준은 옛 판에 머문다');
        $this->assertSame(['a', 'b', 'n'], array_column($snapshot->read('templates', $this->fixtureTemplate, 'footer')['menu'], 'id'));
    }

    /**
     * 템플릿의 한 섹션 병합이 예외로 끝나도 다른 섹션은 병합되고, 실패한 섹션은 그 섹션 이름으로 경고에 남으며 기준이 옛 판에 머문다.
     *
     * 헤더만 검증 실패 경로를 타게 만든 뒤 그 경로의 로그 호출을 터뜨려, 섹션 처리 도중의 예외를 흉내 낸다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects one_category_failure_does_not_block_others, settings_merge_failure_does_not_stop_update
     *
     * @return void 반환값 없음
     */
    public function test_template_section_exception_does_not_block_other_sections(): void
    {
        $service = $this->installTemplateWithStoredSections();

        // 헤더에만 id 가 `n` 인 링크 — 새 판 자동 항목 n 을 끼우면 검증에 걸려 그 섹션만 경고 로그 경로를 탄다
        $this->assertTrue($service->save($this->fixtureTemplate, ['header' => ['menu' => [
            ['id' => 'b', 'kind' => 'b'],
            ['id' => 'n', 'kind' => 'link', 'label' => ['ko' => '내 링크'], 'url' => '/mine'],
        ]]]));
        $this->writeDeclaration($this->declaration(['a', 'b', 'n'], ['a', 'b', 'n']));

        Log::spy();
        Log::shouldReceive('warning')
            ->with('템플릿 설정 병합 결과가 검증을 통과하지 못했습니다 — 운영자 값을 그대로 둡니다', \Mockery::any())
            ->andThrow(new \RuntimeException('qa980 section boom'));
        Log::shouldReceive('warning')->withAnyArgs();

        $report = app()->make(TemplateSettingsService::class)->refreshAfterPackageChange($this->fixtureTemplate);

        $this->assertSame(['b', 'n'], $this->storedIds('footer'), '실패한 섹션 뒤의 섹션도 병합된다');
        $this->assertSame(['b', 'link'], array_column(json_decode(File::get(ExtensionStoragePath::template($this->fixtureTemplate, 'settings').'/header.json'), true)['menu'], 'kind'), '실패한 섹션은 운영자 값 그대로다');
        $this->assertSame(1, $report['applied_count']);
        $this->assertSame(['footer'], array_column($report['entries'], 'category'));

        $warnings = array_filter(LifecycleWarnings::current()->all(), fn (array $warning) => $warning['step'] === 'settings_refresh');
        $this->assertSame([$this->fixtureTemplate.':header'], array_values(array_column($warnings, 'target')), '실패한 섹션 이름으로 경고가 남는다');

        $snapshot = app(SettingsBaseSnapshot::class);
        $this->assertSame(['a', 'b'], array_column($snapshot->read('templates', $this->fixtureTemplate, 'header')['menu'], 'id'), '실패한 섹션의 기준은 옛 판에 머문다');
        $this->assertSame(['a', 'b', 'n'], array_column($snapshot->read('templates', $this->fixtureTemplate, 'footer')['menu'], 'id'));
    }

    /**
     * 백업의 기본값 선언이 깨져 있으면 기준 없음으로 운영자 값을 통째로 두고, 예외 없이 끝난다.
     *
     * @scenario source=template, path=update_no_base
     *
     * @effects settings_merge_failure_does_not_stop_update, missing_base_keeps_operator_settings_untouched
     *
     * @return void 반환값 없음
     */
    public function test_broken_backup_defaults_fall_back_to_no_base(): void
    {
        $this->installTemplateWithStoredSections();
        app(SettingsBaseSnapshot::class)->drop('templates', $this->fixtureTemplate);

        $backup = storage_path('app/extension_backups/templates/'.$this->fixtureTemplate.'_qa980_broken');
        $this->fixturePaths[] = $backup;
        File::ensureDirectoryExists($backup.'/config/settings');
        File::put($backup.'/config/settings/defaults.json', '{"defaults": {"header": ');

        $this->writeDeclaration($this->declaration(['a', 'b', 'n'], ['a', 'b', 'n']));
        $report = app()->make(TemplateSettingsService::class)->refreshAfterPackageChange($this->fixtureTemplate, $backup);

        $this->assertSame(2, $report['kept_no_base_count']);
        $this->assertSame(0, $report['applied_count']);
        $this->assertSame(['b'], $this->storedIds('header'));
        $this->assertSame(['b'], $this->storedIds('footer'));
    }

    /**
     * 설정 병합이 예외를 던져도 템플릿 업데이트는 성공으로 끝나고 경고에 남는다.
     *
     * @scenario source=template, path=update_backup_base
     *
     * @effects settings_merge_failure_does_not_stop_update
     *
     * @return void 반환값 없음
     */
    public function test_template_update_succeeds_when_settings_merge_throws(): void
    {
        $this->installTemplateWithStoredSections();

        $bundled = base_path("templates/_bundled/{$this->fixtureTemplate}");
        $this->fixturePaths[] = $bundled;
        File::copyDirectory(base_path("templates/{$this->fixtureTemplate}"), $bundled);
        $manifest = json_decode(File::get("{$bundled}/template.json"), true);
        $manifest['version'] = '1.1.0';
        File::put("{$bundled}/template.json", json_encode($manifest));

        // 설정 서비스가 병합에서 터지는 상황 — 매니저가 감싸 흡수해야 한다
        $this->app->bind(TemplateSettingsService::class, function ($app) {
            return new class($app->make(TemplateRepositoryInterface::class), $app->make(AttachmentRepositoryInterface::class), $app->make(LayoutService::class)) extends TemplateSettingsService
            {
                /**
                 * 병합 실패를 흉내 냅니다.
                 *
                 * @param  string  $identifier  템플릿 식별자
                 * @param  string|null  $backupPath  백업 경로
                 * @return array<string, mixed> 돌려주지 않는다
                 */
                public function refreshAfterPackageChange(string $identifier, ?string $backupPath = null): array
                {
                    throw new \RuntimeException('qa980 settings merge boom');
                }
            };
        });

        $manager = app(TemplateManager::class);
        $manager->loadTemplates();
        $result = $manager->updateTemplate($this->fixtureTemplate, true, null, 'keep', 'bundled');

        $this->assertTrue($result['success']);
        $this->assertSame('1.1.0', $result['to_version']);
        $this->assertNull($result['settings_sync']);
        $steps = array_column($result['warnings'], 'step');
        $this->assertContains('settings_refresh', $steps);
        $this->assertSame(['b'], $this->storedIds('header'));
    }

    /**
     * 모듈의 한 카테고리 파일이 깨져 있어도 다른 카테고리는 병합되고, 깨진 쪽은 경고에 남는다.
     *
     * @scenario source=module, path=update_snapshot_base
     *
     * @effects one_category_failure_does_not_block_others, settings_merge_failure_does_not_stop_update
     *
     * @return void 반환값 없음
     */
    public function test_broken_category_file_does_not_block_other_categories(): void
    {
        $synchronizer = app(ExtensionSettingsSynchronizer::class);
        $old = ['basic' => ['ext' => ['a']], 'seo' => ['bots' => ['x']]];
        $new = ['basic' => ['ext' => ['a', 'n']], 'seo' => ['bots' => ['x', 'y']]];
        $synchronizer->snapshotOnInstall('modules', self::MODULE, $old);

        $directory = ExtensionStoragePath::module(self::MODULE, 'settings');
        File::put($directory.'/basic.json', '{"ext": [');
        File::put($directory.'/seo.json', json_encode($old['seo']));

        $report = $synchronizer->sync('modules', self::MODULE, $new);

        $this->assertSame(['x', 'y'], json_decode(File::get($directory.'/seo.json'), true)['bots']);
        $this->assertSame('{"ext": [', File::get($directory.'/basic.json'), '깨진 파일은 건드리지 않는다');
        $this->assertSame(1, $report['applied_count']);
        $this->assertContains('settings_refresh', array_column(LifecycleWarnings::current()->all(), 'step'));

        $snapshot = app(SettingsBaseSnapshot::class);
        $this->assertSame(['a'], $snapshot->read('modules', self::MODULE, 'basic')['ext'], '실패한 카테고리의 기준은 옛 판에 머문다');
        $this->assertSame(['x', 'y'], $snapshot->read('modules', self::MODULE, 'seo')['bots']);
    }

    /**
     * 모듈 공용 저장(`setting.json` 한 파일에 카테고리 전부)에서 새 판이 카테고리를 하나 더해도, 기준이 있는 기존
     * 카테고리는 병합된다 — 새 카테고리에 기준이 없다는 이유로 파일 전체를 「기준 없음」으로 두지 않는다. 기준이 없는
     * 기존 카테고리는 운영자 값 그대로 두고, 카테고리 파일 저장과 같게 그 카테고리만 「기준 없음」으로 알린다.
     *
     * @scenario source=module, path=update_snapshot_base
     *
     * @effects update_merges_new_defaults_into_stored_settings, missing_base_keeps_operator_settings_untouched
     *
     * @return void 반환값 없음
     */
    public function test_shared_file_merges_known_categories_when_new_version_adds_a_category(): void
    {
        $synchronizer = app(ExtensionSettingsSynchronizer::class);
        $old = ['general' => ['ext' => ['jpg', 'png']], 'legacy' => ['bots' => ['x']]];
        $new = ['general' => ['ext' => ['jpg', 'png', 'gif']], 'legacy' => ['bots' => ['x', 'y']], 'extra' => ['on' => true]];
        // legacy 는 기준이 없는 기존 카테고리(스냅샷 도입 전 설치 + 백업 없음) — 운영자 값을 그대로 둬야 한다
        $synchronizer->snapshotOnInstall('modules', self::MODULE, ['general' => $old['general']]);

        $directory = ExtensionStoragePath::module(self::MODULE, 'settings');
        $single = $directory.'/'.SettingsBaseSnapshot::SINGLE.'.json';
        File::put($single, json_encode(['general' => ['ext' => ['jpg', 'webp']], 'legacy' => ['bots' => ['mine']]]));

        $report = $synchronizer->sync('modules', self::MODULE, $new);
        $stored = json_decode(File::get($single), true);

        $this->assertSame(['jpg', 'gif', 'webp'], $stored['general']['ext'], '기준이 있는 카테고리는 병합된다(지운 png 는 돌아오지 않는다)');
        $this->assertSame(['mine'], $stored['legacy']['bots'], '기준이 없는 기존 카테고리는 운영자 값 그대로다');
        $this->assertSame(['on' => true], $stored['extra'], '새 카테고리는 새 항목으로 들어온다');
        $this->assertSame(1, $report['kept_no_base_count'], '기준이 없는 기존 카테고리는 카테고리 파일 저장과 같게 「기준 없음」으로 알린다');
        $this->assertSame('kept_no_base', array_column($report['entries'], 'verdict', 'category')['legacy'] ?? null);
        $this->assertSame(0, $report['conflict_count'], '기준이 없는 카테고리를 겹침으로 보고하지 않는다');
        $this->assertSame(
            ['setting.general.ext[gif]', 'setting.extra'],
            array_column($report['entries'][0]['applied'], 'path')
        );

        // 기준이 하나도 없으면 종전대로 파일을 통째로 둔다
        app(SettingsBaseSnapshot::class)->drop('modules', self::MODULE);
        File::put($single, json_encode(['general' => ['ext' => ['jpg']]]));

        $report = $synchronizer->sync('modules', self::MODULE, $new);

        $this->assertSame(['general' => ['ext' => ['jpg']]], json_decode(File::get($single), true));
        $this->assertSame(1, $report['kept_no_base_count']);
    }

    /**
     * 칸의 병합 방식 선언은 `three_way`·`replace` 만 받는다 — 다른 값은 선언 오류다.
     *
     * @scenario source=template, path=install
     *
     * @effects declared_merge_mode_is_validated
     *
     * @return void 반환값 없음
     */
    public function test_declared_merge_mode_is_validated(): void
    {
        $declaration = $this->declaration(['a'], ['a']);
        $declaration['schema']['header']['menu']['merge'] = 'replace';
        $this->assertSame([], TemplateSettingsSchema::validate($declaration));

        $declaration['schema']['header']['menu']['merge'] = 'overwrite';
        $errors = TemplateSettingsSchema::validate($declaration);
        $this->assertCount(1, $errors);
        $this->assertStringContainsString('schema.header.menu.merge', $errors[0]);
    }

    /**
     * 통째 교체로 선언한 칸은 운영자가 고쳤으면 새 판 항목을 들이지 않는다(모듈 `_meta.merge` 선언).
     *
     * @scenario source=module, path=update_snapshot_base
     *
     * @effects replace_mode_compares_whole_value
     *
     * @return void 반환값 없음
     */
    public function test_module_meta_merge_replace_keeps_operator_list_whole(): void
    {
        $synchronizer = app(ExtensionSettingsSynchronizer::class);
        $old = ['order' => ['accounts' => [['id' => 1]], 'banks' => ['a']]];
        $new = ['order' => ['accounts' => [['id' => 1], ['id' => 2]], 'banks' => ['a', 'n']]];
        $synchronizer->snapshotOnInstall('modules', self::MODULE, $old);

        $directory = ExtensionStoragePath::module(self::MODULE, 'settings');
        File::put($directory.'/order.json', json_encode(['accounts' => [['id' => 9]], 'banks' => ['a']]));

        $report = $synchronizer->sync('modules', self::MODULE, $new, ['order.accounts' => 'replace']);
        $stored = json_decode(File::get($directory.'/order.json'), true);

        $this->assertSame([['id' => 9]], $stored['accounts']);
        $this->assertSame(['a', 'n'], $stored['banks']);
        $this->assertSame('both_changed', $report['entries'][0]['conflicts'][0]['reason']);
    }

    /**
     * 메뉴 칸의 최대 개수는 하위 메뉴까지 센다 — 하위 포함으로 꽉 찬 메뉴에는 새 항목을 끼우지 않고 「최대 개수」를 남긴다.
     *
     * 끼웠다면 저장 검사(하위 포함 개수)에 걸려 섹션 전체가 「검증 실패로 운영자 값 유지」가 된다 — 사유가 달라진다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects item_limit_stops_insertion
     *
     * @return void 반환값 없음
     */
    public function test_menu_full_counting_submenus_gets_no_new_items(): void
    {
        $this->makeFixtureTemplate(['home.json' => ['version' => '1.0.0', 'layout_name' => 'home', 'components' => []]]);
        $this->writeFixtureTemplateManifest();
        $this->fixturePaths[] = ExtensionStoragePath::template($this->fixtureTemplate);

        $limited = function (array $declaration): array {
            $declaration['schema']['header']['menu']['max_items'] = 4;

            return $declaration;
        };
        $this->writeDeclaration($limited($this->declaration(['a', 'b'], ['a', 'b'])));

        $service = app()->make(TemplateSettingsService::class);
        $service->snapshotDefaults($this->fixtureTemplate);
        $link = fn (string $id, array $children = []): array => ['id' => $id, 'kind' => 'link', 'label' => ['ko' => $id], 'url' => 'https://example.com/'.$id, 'children' => $children];
        // 최상위 2개 + 하위 2개 = 4개 (상한)
        $this->assertTrue($service->save($this->fixtureTemplate, ['header' => ['menu' => [
            ['id' => 'a', 'kind' => 'a'],
            $link('l1', [$link('c1'), $link('c2')]),
        ]]]));
        $before = File::get(ExtensionStoragePath::template($this->fixtureTemplate, 'settings').'/header.json');

        $this->writeDeclaration($limited($this->declaration(['a', 'b', 'n'], ['a', 'b'])));
        $report = $service->refreshAfterPackageChange($this->fixtureTemplate);
        $header = array_column($report['entries'], null, 'category')['header'];

        $this->assertSame([['path' => 'header.menu', 'reason' => 'item_limit_exceeded']], $header['conflicts'], '하위 포함 4개 = 상한이라 새 항목 n 을 끼우지 않는다');
        $this->assertSame('conflict', $header['verdict'], '검증 실패(kept_invalid)가 아니라 상한에서 멈춘다');
        $this->assertSame(0, $report['kept_invalid_count']);
        $this->assertSame($before, File::get(ExtensionStoragePath::template($this->fixtureTemplate, 'settings').'/header.json'));
    }

    /**
     * 목록(`list`) 칸의 `max_items` 도 업데이트 병합의 끼우기 상한이다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects item_limit_stops_insertion
     *
     * @return void 반환값 없음
     */
    public function test_list_field_max_items_stops_insertion(): void
    {
        $this->makeFixtureTemplate(['home.json' => ['version' => '1.0.0', 'layout_name' => 'home', 'components' => []]]);
        $this->writeFixtureTemplateManifest();
        $this->fixturePaths[] = ExtensionStoragePath::template($this->fixtureTemplate);

        $withLinks = function (array $declaration, array $rows): array {
            $declaration['schema']['header']['links'] = ['type' => 'list', 'max_items' => 2, 'label' => '바로가기', 'item_fields' => [
                'id' => ['type' => 'string', 'label' => 'ID'],
                'title' => ['type' => 'string', 'label' => '제목'],
            ]];
            $declaration['defaults']['header']['links'] = array_map(fn (string $id) => ['id' => $id, 'title' => strtoupper($id)], $rows);

            return $declaration;
        };
        $this->writeDeclaration($withLinks($this->declaration(['a'], ['a']), ['a']));

        $service = app()->make(TemplateSettingsService::class);
        $service->snapshotDefaults($this->fixtureTemplate);
        $this->assertTrue($service->save($this->fixtureTemplate, ['header' => ['links' => [
            ['id' => 'a', 'title' => 'A'],
            ['id' => 'm', 'title' => '내 것'],
        ]]]));

        $this->writeDeclaration($withLinks($this->declaration(['a'], ['a']), ['a', 'n']));
        $report = $service->refreshAfterPackageChange($this->fixtureTemplate);
        $header = array_column($report['entries'], null, 'category')['header'];
        $stored = json_decode(File::get(ExtensionStoragePath::template($this->fixtureTemplate, 'settings').'/header.json'), true);

        $this->assertSame(['a', 'm'], array_column($stored['links'], 'id'), '2개 = 상한이라 새 행 n 을 끼우지 않는다');
        $this->assertSame([['path' => 'header.links', 'reason' => 'item_limit_exceeded']], $header['conflicts']);
    }

    /**
     * 템플릿 칸 선언의 `"merge": "replace"` 가 업데이트 병합까지 전달된다 — 운영자가 고친 메뉴는 통째로 운영자 것이고,
     * 그 선언이 없는 섹션은 같은 업데이트에서 새 항목을 받는다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects replace_mode_compares_whole_value
     *
     * @return void 반환값 없음
     */
    public function test_template_field_merge_declaration_reaches_update_merge(): void
    {
        $this->installTemplateWithStoredSections();
        $declaration = $this->declaration(['a', 'b', 'n'], ['a', 'b', 'n']);
        $declaration['schema']['header']['menu']['merge'] = 'replace';
        $this->writeDeclaration($declaration);

        $report = app()->make(TemplateSettingsService::class)->refreshAfterPackageChange($this->fixtureTemplate);
        $entries = array_column($report['entries'], null, 'category');

        $this->assertSame(['b'], $this->storedIds('header'), '통째 교체로 선언한 칸은 운영자가 고친 값 그대로다');
        $this->assertSame(['b', 'n'], $this->storedIds('footer'), '선언이 없는 칸은 새 항목이 들어온다');
        $this->assertSame('both_changed', $entries['header']['conflicts'][0]['reason']);
    }

    /**
     * 모듈 선언 파일의 `_meta.merge`(`카테고리.키`)가 설정 서비스의 업데이트 병합까지 전달된다.
     *
     * @scenario source=module, path=update_snapshot_base
     *
     * @effects replace_mode_compares_whole_value
     *
     * @return void 반환값 없음
     */
    public function test_module_declaration_file_merge_mode_reaches_update_merge(): void
    {
        $directory = ExtensionStoragePath::module(self::MODULE, 'settings');
        $declaration = ExtensionStoragePath::module(self::MODULE).'/qa980-declaration/defaults.json';
        $old = ['order' => ['accounts' => [['id' => 1]], 'banks' => ['a']]];
        $new = ['order' => ['accounts' => [['id' => 1], ['id' => 2]], 'banks' => ['a', 'n']]];
        File::ensureDirectoryExists(dirname($declaration));
        File::put($declaration, json_encode(['_meta' => ['categories' => ['order'], 'merge' => ['order.accounts' => 'replace']], 'defaults' => $new]));

        app(ExtensionSettingsSynchronizer::class)->snapshotOnInstall('modules', self::MODULE, $old);
        File::put($directory.'/order.json', json_encode(['accounts' => [['id' => 9]], 'banks' => ['a']]));

        $module = \Mockery::mock(ModuleInterface::class);
        $module->shouldReceive('getIdentifier')->andReturn(self::MODULE);
        $module->shouldReceive('getSettingsDefaultsPath')->andReturn($declaration);
        $manager = \Mockery::mock(ModuleManager::class);
        $manager->shouldReceive('getModule')->with(self::MODULE)->andReturn($module);

        SettingsVersion::forget();
        $report = (new ModuleSettingsService($manager, app(TemplateManager::class), app(LayoutService::class)))
            ->refreshAfterPackageChange(self::MODULE);
        $this->assertNotNull(SettingsVersion::current(), '패키지가 바뀐 뒤 설정 버전을 올려 상주 프로세스가 다시 읽게 한다(설정 화면 저장과 같은 후처리)');
        $stored = json_decode(File::get($directory.'/order.json'), true);

        $this->assertSame([['id' => 9]], $stored['accounts'], '선언으로 통째 교체한 칸은 운영자가 고친 값 그대로다');
        $this->assertSame(['a', 'n'], $stored['banks'], '선언이 없는 칸은 새 항목이 들어온다');
        $this->assertSame('both_changed', $report['entries'][0]['conflicts'][0]['reason']);
    }

    /**
     * 플러그인 선언 파일의 `_meta.merge`(카테고리 없는 `키`)가 설정 서비스의 업데이트 병합까지 전달된다.
     *
     * @scenario source=plugin, path=update_snapshot_base
     *
     * @effects replace_mode_compares_whole_value
     *
     * @return void 반환값 없음
     */
    public function test_plugin_declaration_file_merge_mode_reaches_update_merge(): void
    {
        $directory = ExtensionStoragePath::plugin(self::PLUGIN, 'settings');
        $declaration = ExtensionStoragePath::plugin(self::PLUGIN).'/qa980-declaration/defaults.json';
        $old = ['accounts' => [['id' => 1]], 'banks' => ['a']];
        $new = ['accounts' => [['id' => 1], ['id' => 2]], 'banks' => ['a', 'n']];
        File::ensureDirectoryExists(dirname($declaration));
        File::put($declaration, json_encode(['_meta' => ['merge' => ['accounts' => 'replace']], 'defaults' => $new]));

        app(ExtensionSettingsSynchronizer::class)->snapshotOnInstall('plugins', self::PLUGIN, $old);
        File::put($directory.'/'.SettingsBaseSnapshot::SINGLE.'.json', json_encode(['accounts' => [['id' => 9]], 'banks' => ['a']]));

        $plugin = \Mockery::mock(PluginInterface::class);
        $plugin->shouldReceive('getIdentifier')->andReturn(self::PLUGIN);
        $plugin->shouldReceive('getSettingsDefaultsPath')->andReturn($declaration);
        $manager = \Mockery::mock(PluginManager::class);
        $manager->shouldReceive('getPlugin')->with(self::PLUGIN)->andReturn($plugin);

        SettingsVersion::forget();
        $report = (new PluginSettingsService($manager, app(TemplateManager::class), app(LayoutService::class)))
            ->refreshAfterPackageChange(self::PLUGIN);
        $this->assertNotNull(SettingsVersion::current(), '패키지가 바뀐 뒤 설정 버전을 올려 상주 프로세스가 다시 읽게 한다(설정 화면 저장과 같은 후처리)');
        $stored = json_decode(File::get($directory.'/'.SettingsBaseSnapshot::SINGLE.'.json'), true);

        $this->assertSame([['id' => 9]], $stored['accounts'], '선언으로 통째 교체한 칸은 운영자가 고친 값 그대로다');
        $this->assertSame(['a', 'n'], $stored['banks'], '선언이 없는 칸은 새 항목이 들어온다');
        $this->assertSame('both_changed', $report['entries'][0]['conflicts'][0]['reason']);
    }

    /**
     * 선언 파일에 기본값 블록이 없는 확장은 코드가 돌려주는 기본값을 쓴다 — 설정 스키마에 있는 키만, 계산값 키는 빼고.
     *
     * @scenario source=plugin, path=install
     *
     * @effects install_writes_base_snapshot
     *
     * @return void 반환값 없음
     */
    public function test_code_defaults_are_used_when_declaration_has_no_defaults_block(): void
    {
        $extension = new class
        {
            /**
             * 선언 파일이 없는 확장.
             *
             * @return string|null 선언 파일 경로
             */
            public function getSettingsDefaultsPath(): ?string
            {
                return null;
            }

            /**
             * 코드 기본값.
             *
             * @return array<string, mixed> 기본값
             */
            public function getConfigValues(): array
            {
                return ['domains' => ['a.test'], 'notice' => ['enabled' => false], 'runtime_only' => 1, 'computed' => 'now'];
            }

            /**
             * 설정 스키마.
             *
             * @return array<string, mixed> 스키마
             */
            public function getSettingsSchema(): array
            {
                return ['domains' => ['type' => 'array'], 'notice' => ['type' => 'object'], 'computed' => ['type' => 'string']];
            }

            /**
             * 계산값 키.
             *
             * @return list<string> 키
             */
            public function getComputedSettingKeys(): array
            {
                return ['computed'];
            }
        };

        $declaration = ExtensionSettingsDeclaration::read($extension);

        $this->assertSame(['domains' => ['a.test'], 'notice' => ['enabled' => false]], $declaration['defaults']);
        $this->assertSame([], $declaration['merge']);
    }

    /**
     * 확장 종류(모듈·플러그인).
     *
     * @return array<string, array{0: string}> 이름 => [종류 디렉토리]
     */
    public static function moduleAndPluginTypes(): array
    {
        return [
            'module' => ['modules'],
            'plugin' => ['plugins'],
        ];
    }

    /**
     * 확장 종류(템플릿·모듈·플러그인).
     *
     * @return array<string, array{0: string}> 이름 => [종류 디렉토리]
     */
    public static function extensionTypes(): array
    {
        return [
            'template' => ['templates'],
            ...self::moduleAndPluginTypes(),
        ];
    }

    /**
     * 모듈·플러그인 업데이트에서 설정 서비스가 병합 중 터져도 매니저가 흡수해 업데이트는 성공으로 끝나고,
     * 결과 경고에 `settings_refresh` 가 남는다 — 관리자 업데이트 결과 창이 그 경고를 그린다.
     *
     * @scenario source=module, path=update_snapshot_base
     *
     * @effects settings_merge_failure_does_not_stop_update
     *
     * @param  string  $type  확장 종류 디렉토리
     * @return void 반환값 없음
     */
    #[DataProvider('moduleAndPluginTypes')]
    public function test_module_and_plugin_update_succeed_when_settings_merge_throws(string $type): void
    {
        $identifier = $this->prepareBundledUpdate($type, ['ext' => ['a']], ['ext' => ['a', 'n']], ['ext' => ['a', 'mine']]);

        // 설정 서비스가 병합에서 터지는 상황 — 매니저가 감싸 흡수해야 한다
        $this->app->bind($type === 'modules' ? ModuleSettingsService::class : PluginSettingsService::class, function ($app) use ($type) {
            return $type === 'modules'
                ? new class($app->make(ModuleManager::class), $app->make(TemplateManager::class), $app->make(LayoutService::class)) extends ModuleSettingsService
                {
                    /**
                     * 병합 실패를 흉내 냅니다.
                     *
                     * @param  string  $identifier  모듈 식별자
                     * @param  string|null  $backupPath  백업 경로
                     * @return array<string, mixed> 돌려주지 않는다
                     */
                    public function refreshAfterPackageChange(string $identifier, ?string $backupPath = null): array
                    {
                        throw new \RuntimeException('qa980 settings merge boom');
                    }
                }
            : new class($app->make(PluginManager::class), $app->make(TemplateManager::class), $app->make(LayoutService::class)) extends PluginSettingsService
            {
                /**
                 * 병합 실패를 흉내 냅니다.
                 *
                 * @param  string  $identifier  플러그인 식별자
                 * @param  string|null  $backupPath  백업 경로
                 * @return array<string, mixed> 돌려주지 않는다
                 */
                public function refreshAfterPackageChange(string $identifier, ?string $backupPath = null): array
                {
                    throw new \RuntimeException('qa980 settings merge boom');
                }
            };
        });

        $result = $this->runBundledUpdate($type);

        $this->assertTrue($result['success']);
        $this->assertSame('1.1.0', $result['to_version']);
        $this->assertNull($result['settings_sync']);
        $warnings = array_values(array_filter($result['warnings'], fn (array $warning) => ($warning['step'] ?? null) === 'settings_refresh'));
        $this->assertCount(1, $warnings, '설정 병합 실패는 업데이트 결과 경고에 한 건 남는다: '.json_encode($result['warnings'], JSON_UNESCAPED_UNICODE));
        $this->assertSame($identifier, $warnings[0]['target']);
        $this->assertStringContainsString('qa980 settings merge boom', $warnings[0]['message']);
        $this->assertSame(['a', 'mine'], $this->storedExtensionSettings($type)['ext'], '병합이 터지면 운영자 값은 그대로다');
    }

    /**
     * 실제 업데이트(백업 → 파일 교체 → 설정 병합 → 백업 삭제)의 결과 배열에 설정 병합 요약(`settings_sync`)이 실린다 —
     * 관리자 업데이트 응답 `data.settings_sync`·성공 문구 요약·활동 로그·CLI 표가 모두 이 값을 읽는다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects update_merges_new_defaults_into_stored_settings, update_api_message_summarizes_settings_sync
     *
     * @param  string  $type  확장 종류 디렉토리
     * @return void 반환값 없음
     */
    #[DataProvider('extensionTypes')]
    public function test_real_update_result_carries_settings_sync(string $type): void
    {
        if ($type === 'templates') {
            $this->installTemplateWithStoredSections();
            $this->stageBundledVersion('templates', $this->fixtureTemplate, 'template.json', fn (string $bundled) => File::put(
                $bundled.'/config/settings/defaults.json',
                json_encode($this->declaration(['a', 'b', 'n'], ['a', 'b', 'n']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            ));

            $result = $this->runBundledUpdate('templates');

            $this->assertTrue($result['success']);
            $this->assertIsArray($result['settings_sync'], '업데이트 결과에 설정 병합 요약이 실려야 한다');
            $this->assertSame(2, $result['settings_sync']['applied_count']);
            $this->assertSame(['b', 'n'], $this->storedIds('header'));

            return;
        }

        $this->prepareBundledUpdate($type, ['ext' => ['a']], ['ext' => ['a', 'n']], ['ext' => ['a', 'mine']]);

        $result = $this->runBundledUpdate($type);

        $this->assertTrue($result['success']);
        $this->assertIsArray($result['settings_sync'], '업데이트 결과에 설정 병합 요약이 실려야 한다');
        $this->assertSame(1, $result['settings_sync']['applied_count']);
        $this->assertSame(0, $result['settings_sync']['conflict_count']);
        $this->assertSame(['a', 'n', 'mine'], $this->storedExtensionSettings($type)['ext']);
    }

    /**
     * 픽스처 모듈·플러그인을 설치하고 설정 선언·운영자 저장값을 둔 뒤, 새 판을 번들로 올려 둡니다.
     *
     * 모듈은 카테고리 파일(`basic.json`), 플러그인은 단일 파일(`setting.json`)에 저장한다. 기준 사본은 두지 않는다 —
     * 업데이트 백업에 든 이전 판 선언이 기준이 된다.
     *
     * @param  string  $type  확장 종류 디렉토리 (`modules`|`plugins`)
     * @param  array<string, mixed>  $oldDefaults  설치된 판 기본값 (모듈은 `basic` 카테고리 값)
     * @param  array<string, mixed>  $newDefaults  새 판 기본값
     * @param  array<string, mixed>  $stored  운영자 저장값
     * @return string 확장 식별자
     */
    private function prepareBundledUpdate(string $type, array $oldDefaults, array $newDefaults, array $stored): string
    {
        $this->makeFixtureTemplate();
        $wrap = fn (array $defaults): array => $type === 'modules'
            ? ['_meta' => ['version' => '1.0.0', 'categories' => ['basic']], 'defaults' => ['basic' => $defaults]]
            : ['_meta' => ['version' => '1.0.0'], 'defaults' => $defaults];

        if ($type === 'modules') {
            $this->makeFixtureModule(['index.json' => ['version' => '1.0.0', 'layout_name' => 'index', 'components' => []]]);
            $identifier = $this->fixtureModule;
            $settingsDir = ExtensionStoragePath::module($identifier, 'settings');
            $storedFile = 'basic.json';
            $this->fixturePaths[] = ExtensionStoragePath::module($identifier);
            Module::where('identifier', $identifier)->update(['latest_version' => '1.1.0', 'update_available' => true, 'update_source' => 'bundled']);
        } else {
            $this->makeFixturePlugin(['settings.json' => ['version' => '1.0.0', 'layout_name' => 'settings', 'components' => []]]);
            $identifier = $this->fixturePlugin;
            $settingsDir = ExtensionStoragePath::plugin($identifier, 'settings');
            $storedFile = SettingsBaseSnapshot::SINGLE.'.json';
            $this->fixturePaths[] = ExtensionStoragePath::plugin($identifier);
            Plugin::where('identifier', $identifier)->update(['latest_version' => '1.1.0', 'update_available' => true, 'update_source' => 'bundled']);
        }

        $declarationDir = base_path("{$type}/{$identifier}/config/settings");
        File::ensureDirectoryExists($declarationDir);
        File::put($declarationDir.'/defaults.json', json_encode($wrap($oldDefaults), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        File::ensureDirectoryExists($settingsDir);
        File::put($settingsDir.'/'.$storedFile, json_encode($stored, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $this->stageBundledVersion($type, $identifier, $type === 'modules' ? 'module.json' : 'plugin.json', fn (string $bundled) => File::put(
            $bundled.'/config/settings/defaults.json',
            json_encode($wrap($newDefaults), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        ));

        return $identifier;
    }

    /**
     * 활성 디렉토리를 번들 디렉토리로 복사하고 매니페스트를 1.1.0 판으로 올린 뒤 새 판 파일을 씁니다.
     *
     * @param  string  $type  확장 종류 디렉토리
     * @param  string  $identifier  확장 식별자
     * @param  string  $manifestFile  매니페스트 파일명
     * @param  \Closure(string): mixed  $writeNewVersion  번들 디렉토리를 받아 새 판 파일을 쓰는 함수
     * @return void 반환값 없음
     */
    private function stageBundledVersion(string $type, string $identifier, string $manifestFile, \Closure $writeNewVersion): void
    {
        $bundled = base_path("{$type}/_bundled/{$identifier}");
        $this->fixturePaths[] = $bundled;
        FilePermissionHelper::copyDirectory(base_path("{$type}/{$identifier}"), $bundled, null, ExtensionPendingHelper::EXCLUDED_DIRECTORIES);

        $manifest = json_decode(File::get("{$bundled}/{$manifestFile}"), true);
        $manifest['version'] = '1.1.0';
        File::put("{$bundled}/{$manifestFile}", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $writeNewVersion($bundled);
    }

    /**
     * 번들 새 판으로 실제 업데이트를 돌립니다. 모듈·플러그인은 오토로드·훅 캐시를 굽지 않게 확장 관리자를 목으로,
     * 라우트 캐시 재생성은 미뤄 둔다.
     *
     * @param  string  $type  확장 종류 디렉토리
     * @return array<string, mixed> 업데이트 결과
     */
    private function runBundledUpdate(string $type): array
    {
        if ($type === 'templates') {
            $manager = app(TemplateManager::class);
            $manager->loadTemplates();

            return $manager->updateTemplate($this->fixtureTemplate, true, null, 'keep', 'bundled');
        }

        $this->deferRouteCache = true;
        $this->setRouteCacheDeferDepth(1);
        $this->app->instance(ExtensionManager::class, \Mockery::mock(ExtensionManager::class, function (MockInterface $mock) {
            $mock->shouldIgnoreMissing();
            $mock->shouldReceive('hasComposerDependenciesAt')->andReturn(false);
        }));
        $this->app->forgetInstance(ModuleManager::class);
        $this->app->forgetInstance(PluginManager::class);
        $this->app->forgetInstance(ModuleService::class);

        if ($type === 'modules') {
            $manager = app(ModuleManager::class);
            $manager->loadModules();

            return $manager->updateModule($this->fixtureModule, true, null, VendorMode::Auto, 'overwrite', null, 'bundled');
        }

        $manager = app(PluginManager::class);
        $manager->loadPlugins();

        return $manager->updatePlugin($this->fixturePlugin, true, null, VendorMode::Auto, 'overwrite', null, 'bundled');
    }

    /**
     * 픽스처 모듈·플러그인의 운영자 저장값을 읽습니다.
     *
     * @param  string  $type  확장 종류 디렉토리 (`modules`|`plugins`)
     * @return array<string, mixed> 저장값
     */
    private function storedExtensionSettings(string $type): array
    {
        $path = $type === 'modules'
            ? ExtensionStoragePath::module($this->fixtureModule, 'settings').'/basic.json'
            : ExtensionStoragePath::plugin($this->fixturePlugin, 'settings').'/'.SettingsBaseSnapshot::SINGLE.'.json';

        return json_decode(File::get($path), true);
    }

    /**
     * 라우트 캐시 재생성 미룸 깊이를 정합니다 — 0 으로 되돌릴 때 쌓인 재생성 요청은 버린다.
     *
     * @param  int  $depth  미룸 깊이
     * @return void 반환값 없음
     */
    private function setRouteCacheDeferDepth(int $depth): void
    {
        $ref = new \ReflectionClass(RouteCacheHelper::class);
        $ref->setStaticPropertyValue('deferDepth', $depth);
        if ($depth === 0) {
            $ref->setStaticPropertyValue('rebuildPending', false);
        }
    }
}
