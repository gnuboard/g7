<?php

namespace Tests\Unit\Extension\Settings;

use App\Extension\Settings\BackupSettingsReader;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 업데이트 백업에서 이전 판 설정 기본값을 읽는다 — 읽지 못하면 경고만 남기고 null.
 *
 * @scenario-manifest tests/scenarios/extension-settings-three-way-merge.yaml
 */
class BackupSettingsReaderTest extends TestCase
{
    private string $backup;

    /**
     * 백업 디렉토리 자리를 정합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->backup = storage_path('app/extension_backups/modules/qa980-reader_'.uniqid());
    }

    /**
     * 시험이 만든 백업을 지웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        File::deleteDirectory($this->backup);

        parent::tearDown();
    }

    /**
     * 백업 안에 기본값 선언 파일을 둡니다.
     *
     * @param  string  $content  파일 내용
     * @return void 반환값 없음
     */
    private function putDefaults(string $content): void
    {
        File::ensureDirectoryExists($this->backup.'/config/settings');
        File::put($this->backup.'/config/settings/defaults.json', $content);
    }

    /**
     * 확장 유형.
     *
     * @return array<string, array{0: string}> 유형 이름 => [유형]
     */
    public static function types(): array
    {
        return ['templates' => ['templates'], 'modules' => ['modules'], 'plugins' => ['plugins']];
    }

    /**
     * 세 유형 모두 같은 상대 경로에서 `defaults` 블록을 읽는다.
     *
     * @scenario source=template, path=update_backup_base
     *
     * @effects backup_defaults_are_read_or_skipped_with_warning
     *
     * @param  string  $type  확장 유형
     * @return void 반환값 없음
     */
    #[DataProvider('types')]
    public function test_reads_defaults_block(string $type): void
    {
        $this->putDefaults(json_encode(['_meta' => ['version' => '1'], 'defaults' => ['basic' => ['ext' => ['a']]], 'schema' => []]));

        $this->assertSame(['basic' => ['ext' => ['a']]], (new BackupSettingsReader)->defaults($this->backup, $type, 'qa980-reader'));
    }

    /**
     * 읽지 못하는 경우 — 파일 없음·깨진 JSON·`defaults` 블록 없음.
     *
     * @return array<string, array{0: string|null}> 경우 이름 => [파일 내용 (null 이면 파일 없음)]
     */
    public static function unreadable(): array
    {
        return [
            '파일 없음' => [null],
            '깨진 JSON' => ['{"defaults": {"basic": '],
            'defaults 블록 없음' => ['{"_meta": {"version": "1"}}'],
            'defaults 가 배열이 아님' => ['{"defaults": "x"}'],
        ];
    }

    /**
     * 읽지 못하면 null 을 돌려주고 경고를 한 줄 남긴다 — 예외를 던지지 않는다.
     *
     * @scenario source=module, path=update_no_base
     *
     * @effects backup_defaults_are_read_or_skipped_with_warning
     *
     * @param  string|null  $content  파일 내용
     * @return void 반환값 없음
     */
    #[DataProvider('unreadable')]
    public function test_unreadable_backup_returns_null_with_warning(?string $content): void
    {
        if ($content !== null) {
            $this->putDefaults($content);
        }

        Log::spy();

        $this->assertNull((new BackupSettingsReader)->defaults($this->backup, 'modules', 'qa980-reader'));
        Log::shouldHaveReceived('warning')->once();
    }
}
