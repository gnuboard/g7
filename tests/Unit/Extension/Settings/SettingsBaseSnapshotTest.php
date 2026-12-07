<?php

namespace Tests\Unit\Extension\Settings;

use App\Extension\Settings\SettingsBaseSnapshot;
use App\Support\ExtensionStoragePath;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * 설정 3자 병합의 기준 스냅샷 — 쓰기·읽기·갈아끼우기와, 설정 파일을 다루는 기존 판정에 끼어들지 않는지.
 *
 * @scenario-manifest tests/scenarios/extension-settings-three-way-merge.yaml
 */
class SettingsBaseSnapshotTest extends TestCase
{
    private const ID = 'qa980-snap';

    /**
     * 시험이 만든 저장 디렉토리를 정리합니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        File::deleteDirectory(ExtensionStoragePath::module(self::ID));
        File::deleteDirectory(ExtensionStoragePath::plugin(self::ID));
        File::deleteDirectory(ExtensionStoragePath::template(self::ID));
        File::deleteDirectory(storage_path('app/extension_backups/modules/'.self::ID.'_qa980'));

        parent::tearDown();
    }

    /**
     * 스냅샷 보관소.
     *
     * @return SettingsBaseSnapshot 보관소
     */
    private function snapshot(): SettingsBaseSnapshot
    {
        return app(SettingsBaseSnapshot::class);
    }

    /**
     * 쓴 것을 그대로 읽고, 없는 카테고리는 null, 다시 쓰면 새 판으로 바뀌고, 지우면 없어진다. 세 확장 유형이 같다.
     *
     * @scenario source=module, path=install
     *
     * @effects snapshot_round_trips_and_is_replaced_by_new_version
     *
     * @return void 반환값 없음
     */
    public function test_writes_reads_replaces_and_drops(): void
    {
        foreach (['templates', 'modules', 'plugins'] as $type) {
            $this->assertNull($this->snapshot()->read($type, self::ID, 'basic'));

            $this->snapshot()->writeAll($type, self::ID, ['basic' => ['ext' => ['a'], '이름' => '한글/경로'], 'seo' => ['x' => 1]]);
            $this->assertSame(['ext' => ['a'], '이름' => '한글/경로'], $this->snapshot()->read($type, self::ID, 'basic'));
            $this->assertNull($this->snapshot()->read($type, self::ID, 'missing'));

            // 주어진 카테고리만 갈아끼운다 — 나머지는 그대로
            $this->snapshot()->writeAll($type, self::ID, ['basic' => ['ext' => ['a', 'n']]]);
            $this->assertSame(['ext' => ['a', 'n']], $this->snapshot()->read($type, self::ID, 'basic'));
            $this->assertSame(['x' => 1], $this->snapshot()->read($type, self::ID, 'seo'));

            $this->snapshot()->drop($type, self::ID);
            $this->assertNull($this->snapshot()->read($type, self::ID, 'basic'));
            $this->assertDirectoryDoesNotExist($this->snapshot()->directory($type, self::ID));
        }
    }

    /**
     * 스냅샷은 설정 디렉토리의 하위 디렉토리라, 카테고리 파일을 세는 설치 시드 판정과 파일 목록에 잡히지 않고,
     * 설정 디렉토리를 지우면 함께 지워진다. 파일 이름으로 쓸 수 없는 카테고리는 쓰지 않는다.
     *
     * @scenario source=module, path=install
     *
     * @effects snapshot_does_not_interfere_with_settings_files
     *
     * @return void 반환값 없음
     */
    public function test_snapshot_does_not_interfere_with_settings_files(): void
    {
        $settings = ExtensionStoragePath::module(self::ID, 'settings');
        $this->snapshot()->writeAll('modules', self::ID, ['basic' => ['ext' => ['a']], '../evil' => ['x' => 1]]);

        // 모듈 설치 시드의 건너뛰기 판정(`count(File::files($settingsDir)) > 0`) — 스냅샷만 있으면 0 이라 시드가 돈다
        $this->assertDirectoryExists($settings.'/'.SettingsBaseSnapshot::DIRECTORY);
        $this->assertCount(0, File::files($settings));
        $this->assertSame([], glob($settings.'/*.json'));
        $this->assertFileDoesNotExist(dirname($settings).'/evil.json');
        $this->assertCount(1, File::files($settings.'/'.SettingsBaseSnapshot::DIRECTORY));

        // 카테고리 파일을 쓰고 읽는 쪽은 스냅샷과 섞이지 않는다
        File::put($settings.'/basic.json', json_encode(['ext' => ['mine']]));
        $this->assertCount(1, File::files($settings));
        $this->assertSame(['ext' => ['a']], $this->snapshot()->read('modules', self::ID, 'basic'));

        // 설정 디렉토리를 지우면(확장 삭제의 「데이터도 삭제」) 스냅샷도 사라진다
        File::deleteDirectory($settings);
        $this->assertNull($this->snapshot()->read('modules', self::ID, 'basic'));
    }

    /**
     * 기준은 스냅샷이 1차, 없는 카테고리만 백업에서 뜨고 그 자리에서 스냅샷으로 채운다. 어디에도 없으면 결과에 없다.
     *
     * @scenario source=module, path=update_backup_base
     *
     * @effects base_resolves_snapshot_first_then_backup
     *
     * @return void 반환값 없음
     */
    public function test_resolve_prefers_snapshot_then_backup_and_fills_snapshot(): void
    {
        $backup = storage_path('app/extension_backups/modules/'.self::ID.'_qa980');
        File::ensureDirectoryExists($backup.'/config/settings');
        File::put($backup.'/config/settings/defaults.json', json_encode(['defaults' => [
            'basic' => ['ext' => ['from-backup']],
            'seo' => ['bots' => ['from-backup']],
        ]]));

        $this->snapshot()->writeAll('modules', self::ID, ['basic' => ['ext' => ['from-snapshot']]]);

        $bases = $this->snapshot()->resolve('modules', self::ID, ['basic', 'seo', 'gone'], $backup);

        $this->assertSame(['ext' => ['from-snapshot']], $bases['basic'], '스냅샷이 있으면 백업을 보지 않는다');
        $this->assertSame(['bots' => ['from-backup']], $bases['seo']);
        $this->assertArrayNotHasKey('gone', $bases);
        $this->assertSame(['bots' => ['from-backup']], $this->snapshot()->read('modules', self::ID, 'seo'), '백업에서 뜬 기준은 스냅샷으로도 남는다');

        // 백업이 없으면 스냅샷만 본다
        $this->assertSame(['basic', 'seo'], array_keys($this->snapshot()->resolve('modules', self::ID, ['basic', 'seo', 'gone'], null)));
    }

    /**
     * 깨진 스냅샷 파일은 없는 것으로 본다.
     *
     * @scenario source=module, path=update_no_base
     *
     * @effects snapshot_round_trips_and_is_replaced_by_new_version
     *
     * @return void 반환값 없음
     */
    public function test_broken_snapshot_reads_as_missing(): void
    {
        $this->snapshot()->writeAll('modules', self::ID, ['basic' => ['ext' => ['a']]]);
        File::put($this->snapshot()->directory('modules', self::ID).'/basic.json', '{"ext": [');

        $this->assertNull($this->snapshot()->read('modules', self::ID, 'basic'));
    }
}
