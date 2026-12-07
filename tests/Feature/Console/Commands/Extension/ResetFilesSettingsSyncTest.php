<?php

namespace Tests\Feature\Console\Commands\Extension;

use App\Extension\Settings\SettingsBaseSnapshot;
use App\Extension\Support\LifecycleWarnings;
use App\Services\Extension\ExtensionFileSyncService;
use App\Services\ModuleSettingsService;
use App\Services\PluginSettingsService;
use App\Services\TemplateSettingsService;
use App\Support\ExtensionStoragePath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Helpers\CreatesTemplateSettingsFixtures;
use Tests\TestCase;

/**
 * `extension:reset-files-from-bundled`(운영 서버의 검수 반영 1단계)는 파일을 바꾼 뒤 새 판 기본값을 저장된 설정에 3자 병합한다.
 *
 * 검수 서버의 업데이트는 공유 설정 파일을 쓰지 않으므로 운영 서버가 새 파일을 받는 이 자리가 병합 자리다. 기준은 기준 사본이 1차, 없으면
 * 교체 직전 활성 폴더(이전 판)의 선언이다.
 *
 * @scenario-manifest tests/scenarios/extension-sync-files.yaml
 */
class ResetFilesSettingsSyncTest extends TestCase
{
    use CreatesTemplateSettingsFixtures;
    use DatabaseTransactions;

    private const TEMPLATE = 'qa980-rst';

    /**
     * 픽스처(활성·번들 템플릿, 저장 폴더)를 지웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->cleanUpTemplateSettingsFixtures();
        File::deleteDirectory(base_path('templates/_bundled/'.self::TEMPLATE));
        File::deleteDirectory(ExtensionStoragePath::template(self::TEMPLATE));

        parent::tearDown();
    }

    /**
     * 메뉴 칸 하나의 템플릿 선언.
     *
     * @param  list<string>  $kinds  기본 메뉴 자동 항목
     * @return array<string, mixed> 선언
     */
    private function declaration(array $kinds): array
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
     * 이전 판(a, b, c)이 활성이고 운영자가 메뉴를 고쳐 저장한 템플릿 + 같은 판 번호의 새 번들(a, b, n, c).
     *
     * @return void 반환값 없음
     */
    private function arrange(): void
    {
        $this->makeSettingsTemplate(self::TEMPLATE, 'user', 'active', $this->declaration(['a', 'b', 'c']), false);
        $this->assertTrue(app(TemplateSettingsService::class)->save(self::TEMPLATE, ['main' => ['menu' => [
            ['id' => 'c', 'kind' => 'c'],
            ['id' => 'a', 'kind' => 'a'],
        ]]]));

        $bundled = base_path('templates/_bundled/'.self::TEMPLATE);
        File::copyDirectory(base_path('templates/'.self::TEMPLATE), $bundled);
        File::put($bundled.'/config/settings/defaults.json', json_encode($this->declaration(['a', 'b', 'n', 'c']), JSON_PRETTY_PRINT));
    }

    /**
     * 명령을 실행하고 그 템플릿 행을 돌려줍니다.
     *
     * @return array<string, mixed> 결과 행
     */
    private function runReset(): array
    {
        $buffer = new BufferedOutput;
        $code = Artisan::call('extension:reset-files-from-bundled', ['identifier' => self::TEMPLATE, '--type' => 'template', '--json' => true], $buffer);
        $output = trim($buffer->fetch());
        $result = (array) json_decode(substr($output, (int) strpos($output, '{')), true);

        $this->assertSame(0, $code, $output);

        return $result['items'][0];
    }

    /**
     * 저장된 메뉴 항목 id.
     *
     * @param  string  $file  파일 이름 (기준 사본이면 `.base/main`)
     * @return list<string>|null id 목록
     */
    private function menuIds(string $file = 'main'): ?array
    {
        $path = ExtensionStoragePath::template(self::TEMPLATE, 'settings').'/'.$file.'.json';

        return File::exists($path) ? array_column(json_decode(File::get($path), true)['menu'], 'id') : null;
    }

    /**
     * 기준 사본이 없어도 교체 직전 선언을 기준으로 새 판 항목을 들이고, 기준 사본을 새 판으로 남긴다. 결과 행에 병합 요약이 실린다.
     *
     * @scenario case=settings_merge
     *
     * @effects reset_files_merges_settings_with_previous_defaults_as_base
     *
     * @return void 반환값 없음
     */
    public function test_reset_files_merges_new_defaults_into_saved_settings(): void
    {
        $this->arrange();
        $this->assertNull($this->menuIds(SettingsBaseSnapshot::DIRECTORY.'/main'), '기준 사본이 없는 사이트');

        $row = $this->runReset();

        $this->assertSame('synced', $row['status']);
        $this->assertSame(1, $row['settings_sync']['applied_count'] ?? null);
        $this->assertSame(['c', 'a', 'n'], $this->menuIds(), '앞 이웃 a 뒤에 새 항목, 운영자가 지운 b 는 돌아오지 않는다');
        $this->assertSame(['a', 'b', 'n', 'c'], $this->menuIds(SettingsBaseSnapshot::DIRECTORY.'/main'), '기준 사본은 새 판');
        $this->assertSame([], File::glob(storage_path('app/extension_backups/templates/'.self::TEMPLATE.'_settings_base_*')), '교체 전 선언 임시 사본은 지운다');
    }

    /**
     * 검수 서버에서 파일을 맞추면 설정은 병합하지 않는다 — 결과에 「운영 반영 때 병합」이 남는다.
     *
     * @scenario case=settings_merge
     *
     * @effects stage_update_defers_settings_merge_to_live
     *
     * @return void 반환값 없음
     */
    public function test_reset_files_on_stage_leaves_settings_to_live(): void
    {
        $this->arrange();
        config(['core.runtime_role' => 'stage']);

        $row = $this->runReset();

        $this->assertSame('synced', $row['status']);
        $this->assertTrue($row['settings_sync']['deferred_to_live'] ?? false);
        $this->assertSame(['c', 'a'], $this->menuIds());
        $this->assertNull($this->menuIds(SettingsBaseSnapshot::DIRECTORY.'/main'));
    }

    /**
     * 설정 병합이 실패해 경고를 남기면 파일 맞추기는 계속 성공하되, 그 경고가 결과 행(`warnings`)과 사람이 읽는 출력에 보인다.
     * 업데이트 결과 창이 경고를 보이는 것과 같다 — 빠지면 운영 서버의 검수 반영에서 병합 실패를 아무도 모른다.
     *
     * @scenario case=settings_merge
     *
     * @effects reset_files_reports_settings_merge_warnings
     *
     * @return void 반환값 없음
     */
    public function test_reset_files_reports_settings_merge_warnings(): void
    {
        $this->arrange();

        $mock = Mockery::mock(TemplateSettingsService::class)->makePartial();
        $mock->shouldReceive('refreshAfterPackageChange')->andReturnUsing(function (string $identifier) {
            LifecycleWarnings::current()->add('settings_refresh', $identifier, '설정 파일을 쓰지 못했습니다.');

            return ['applied_count' => 0, 'conflict_count' => 0, 'kept_no_base_count' => 0, 'kept_invalid_count' => 0, 'entries' => []];
        });
        $this->app->instance(TemplateSettingsService::class, $mock);

        $row = $this->runReset();

        $this->assertSame('synced', $row['status'], '설정 병합 실패는 파일 맞추기를 멈추지 않는다');
        $this->assertSame('settings_refresh', $row['warnings'][0]['step'] ?? null);
        $this->assertSame('설정 파일을 쓰지 못했습니다.', $row['warnings'][0]['message'] ?? null);

        // 사람이 읽는 출력 — 같은 파일을 다시 맞추도록 번들 선언을 한 번 더 바꾼다
        File::put(base_path('templates/_bundled/'.self::TEMPLATE).'/config/settings/defaults.json', json_encode($this->declaration(['a', 'n', 'c']), JSON_PRETTY_PRINT));
        $buffer = new BufferedOutput;
        $code = Artisan::call('extension:reset-files-from-bundled', ['identifier' => self::TEMPLATE, '--type' => 'template'], $buffer);
        $output = $buffer->fetch();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('설정 파일을 쓰지 못했습니다.', $output);
    }

    /**
     * 모듈·플러그인 종류.
     *
     * @return array<string, array{0: string, 1: class-string}> 종류 => [종류, 설정 서비스]
     */
    public static function extensionTypes(): array
    {
        return ['module' => ['module', ModuleSettingsService::class], 'plugin' => ['plugin', PluginSettingsService::class]];
    }

    /**
     * 모듈·플러그인도 같은 자리에서 그 설정 서비스의 병합을 부르고, 교체 직전 선언 사본을 기준 폴백으로 넘긴다.
     *
     * @scenario case=settings_merge
     *
     * @effects reset_files_merges_settings_with_previous_defaults_as_base
     *
     * @param  string  $type  종류
     * @param  class-string  $service  설정 서비스
     * @return void 반환값 없음
     */
    #[DataProvider('extensionTypes')]
    public function test_module_and_plugin_settings_are_merged_with_previous_defaults(string $type, string $service): void
    {
        $sync = app(ExtensionFileSyncService::class);
        $active = $sync->activePath($type, 'qa980-x');
        File::ensureDirectoryExists($active.'/config/settings');
        File::put($active.'/config/settings/defaults.json', '{"defaults": {"basic": {"ext": ["old"]}}}');

        try {
            $seen = null;
            $mock = Mockery::mock($service);
            $mock->shouldReceive('refreshAfterPackageChange')->once()->withArgs(function (string $identifier, ?string $basePath) use (&$seen) {
                $seen = $basePath === null ? null : File::get($basePath.'/config/settings/defaults.json');

                return $identifier === 'qa980-x';
            })->andReturn(['applied_count' => 1, 'conflict_count' => 0, 'kept_no_base_count' => 0, 'kept_invalid_count' => 0, 'entries' => []]);
            $this->app->instance($service, $mock);

            $stash = $sync->stashSettingsDefaults($type, 'qa980-x');
            File::put($active.'/config/settings/defaults.json', '{"defaults": {"basic": {"ext": ["new"]}}}');
            $report = $sync->syncSettings($type, 'qa980-x', $stash);

            $this->assertSame(1, $report['applied_count']);
            $this->assertSame('{"defaults": {"basic": {"ext": ["old"]}}}', $seen, '기준 폴백은 교체 전 선언');
            $this->assertFalse(File::isDirectory((string) $stash), '임시 사본은 지운다');
        } finally {
            File::deleteDirectory($active);
        }
    }
}
