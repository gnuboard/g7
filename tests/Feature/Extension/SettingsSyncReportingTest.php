<?php

namespace Tests\Feature\Extension;

use App\Console\Commands\Traits\RendersSettingsSyncResult;
use App\Extension\Layout\LayoutSyncSummary;
use App\Extension\Settings\DTO\SettingsMergeResult;
use App\Extension\Settings\SettingsSyncReport;
use App\Extension\Settings\SettingsSyncSummary;
use App\Extension\Settings\SettingsThreeWayMerger;
use App\Http\Resources\ActivityLogResource;
use App\Listeners\CoreActivityLogListener;
use App\Models\ActivityLog;
use App\Support\PhpBinaryResolver;
use Illuminate\Console\Command;
use Illuminate\Console\OutputStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * 설정 병합 결과가 운영자에게 닿는 네 자리 — 집계, 성공 문구 요약, 활동 로그, CLI 표.
 *
 * @scenario-manifest tests/scenarios/extension-settings-three-way-merge.yaml
 */
class SettingsSyncReportingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 항목 2건 반영·1건 겹침(헤더), 기준 없음(푸터), 검증 실패(홈), 변화 없음(브랜딩)이 섞인 보고.
     *
     * @return array<string, mixed> 보고 배열
     */
    private function report(): array
    {
        $report = new SettingsSyncReport;
        $report->add('header', new SettingsMergeResult(
            [],
            'merged',
            [['path' => 'menu[kind=new]', 'kind' => 'item'], ['path' => 'menu[kind=coupons]', 'kind' => 'item']],
            [['path' => 'menu[kind=shop].icon', 'reason' => 'both_changed']],
        ));
        $report->add('footer', SettingsMergeResult::keptNoBase([]));
        $report->add('home', new SettingsMergeResult([], 'kept_invalid', [], [['path' => 'slides', 'reason' => 'validation_failed']]));
        $report->add('branding', new SettingsMergeResult([], 'kept'));

        return $report->toArray();
    }

    /**
     * 집계는 반영·겹침 건수를 세고, 알릴 것이 없는 묶음은 목록에서 빼며, 경로 앞에 묶음 이름을 붙인다. 병합된 값은 싣지 않는다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects update_api_message_summarizes_settings_sync
     *
     * @return void 반환값 없음
     */
    public function test_report_counts_and_prefixes_paths(): void
    {
        $report = $this->report();

        $this->assertSame(2, $report['applied_count']);
        $this->assertSame(2, $report['conflict_count']);
        $this->assertSame(1, $report['kept_no_base_count']);
        $this->assertSame(1, $report['kept_invalid_count']);
        $this->assertSame(['header', 'footer', 'home'], array_column($report['entries'], 'category'), '변화 없는 묶음은 싣지 않는다');
        $this->assertSame('header.menu[kind=new]', $report['entries'][0]['applied'][0]['path']);
        $this->assertSame('header.menu[kind=shop].icon', $report['entries'][0]['conflicts'][0]['path']);
        $this->assertArrayNotHasKey('merged', $report['entries'][0]);
    }

    /**
     * 요약 문구는 반영·겹침, 기준 없음, 검증 실패를 차례로 잇고, 알릴 것이 없으면 붙이지 않는다. 레이아웃 요약 뒤에 이어 붙는다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects update_api_message_summarizes_settings_sync
     *
     * @return void 반환값 없음
     */
    public function test_summary_text_and_message_chaining(): void
    {
        $this->app->setLocale('ko');
        $report = $this->report();

        $this->assertSame(
            '설정: 새 버전 변경 2건 반영, 자동으로 합치지 않은 1건은 운영자 값 유지. (비교 기준이 없는 1개 설정 묶음은 통째로 유지) (병합 결과가 검증을 통과하지 못한 1개 설정 묶음은 통째로 유지)',
            SettingsSyncSummary::text($report)
        );
        $this->assertNull(SettingsSyncSummary::text(null));

        // 한쪽이 0건이면 그 절을 뺀다
        $counts = fn (int $applied, int $conflicts): array => ['applied_count' => $applied, 'conflict_count' => $conflicts, 'kept_no_base_count' => 0, 'kept_invalid_count' => 0];
        $this->assertSame('설정: 새 버전 변경 2건 반영.', SettingsSyncSummary::text($counts(2, 0)));
        $this->assertSame('설정: 자동으로 합치지 않은 3건은 운영자 값 유지.', SettingsSyncSummary::text($counts(0, 3)));
        $this->app->setLocale('en');
        $this->assertSame('Settings: applied 1 change from the new version.', SettingsSyncSummary::text($counts(1, 0)));
        $this->assertSame('Settings: kept the operator value at 2 places that could not be merged automatically.', SettingsSyncSummary::text($counts(0, 2)));
        $this->app->setLocale('ko');
        $this->assertNull(SettingsSyncSummary::text((new SettingsSyncReport)->toArray()));

        $result = ['success' => true, 'layout_sync' => null, 'settings_sync' => $report];
        [$key, $params] = LayoutSyncSummary::messageFor('templates.update_success', ['template' => 'x', 'version' => '2.0.0'], $result);
        [$key, $params] = SettingsSyncSummary::messageFor($key, $params, $result);

        $message = __($key, $params);
        $this->assertStringStartsWith(__('templates.update_success', ['template' => 'x', 'version' => '2.0.0']), $message);
        $this->assertStringEndsWith(SettingsSyncSummary::text($report), $message);

        // 업데이트할 것이 없었으면 붙이지 않는다
        $this->assertSame(['k', []], SettingsSyncSummary::messageFor('k', [], ['success' => false, 'settings_sync' => $report]));
    }

    /**
     * 충돌 사유 9개와 판정 6개는 한국어·영어 문구가 모두 있다(원문 키가 화면에 나오지 않는다).
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects update_api_message_summarizes_settings_sync
     *
     * @return void 반환값 없음
     */
    public function test_every_reason_and_verdict_is_translated(): void
    {
        foreach (['ko', 'en'] as $locale) {
            $this->app->setLocale($locale);

            foreach (SettingsThreeWayMerger::REASONS as $reason) {
                $this->assertNotSame('extensions.settings_sync.reason.'.$reason, __('extensions.settings_sync.reason.'.$reason), "{$locale}: {$reason}");
            }

            foreach (SettingsSyncReport::VERDICTS as $verdict) {
                $this->assertNotSame('extensions.settings_sync.verdict.'.$verdict, __('extensions.settings_sync.verdict.'.$verdict), "{$locale}: {$verdict}");
            }

            $this->assertIsArray(__('extensions.settings_sync.cli.columns'));
        }
    }

    /**
     * 확장 유형별 업데이트 완료 핸들러.
     *
     * @return array<string, array{0: string, 1: string}> 유형 => [핸들러 메서드, 기록 동작 이름]
     */
    public static function updateHandlers(): array
    {
        return [
            'template' => ['handleTemplateAfterVersionUpdate', 'template.version_update'],
            'module' => ['handleModuleAfterUpdate', 'module.update'],
            'plugin' => ['handlePluginAfterUpdate', 'plugin.update'],
        ];
    }

    /**
     * 활동 로그는 카운트와 겹친 자리(경로·사유)를 properties 에, 자리별 내역을 변경 내역 줄로 남기고, 그 줄은 번역돼 보인다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects activity_log_records_settings_sync
     *
     * @param  string  $handler  핸들러 메서드
     * @param  string  $action  기록 동작 이름
     * @return void 반환값 없음
     */
    #[DataProvider('updateHandlers')]
    public function test_activity_log_records_settings_sync(string $handler, string $action): void
    {
        $channel = Mockery::mock(LoggerInterface::class);
        Log::shouldReceive('channel')->with('activity')->andReturn($channel);
        Log::shouldReceive('error', 'warning', 'info', 'debug')->zeroOrMoreTimes();

        $captured = null;
        $channel->shouldReceive('info')->once()->withArgs(function (string $logged, array $context) use (&$captured, $action) {
            $captured = $context;

            return $logged === $action;
        });

        app(CoreActivityLogListener::class)->{$handler}('qa980-ext', ['success' => true, 'settings_sync' => $this->report()], ['version' => '2.0.0']);

        $this->assertSame(
            ['applied_count' => 2, 'conflict_count' => 2, 'kept_no_base_count' => 1, 'kept_invalid_count' => 1],
            $captured['properties']['settings_sync']
        );
        $this->assertSame([
            ['path' => 'header.menu[kind=shop].icon', 'reason' => 'both_changed'],
            ['path' => 'home.slides', 'reason' => 'validation_failed'],
        ], $captured['properties']['settings_sync_conflicts']);

        $this->assertSame(
            ['header.menu[kind=new]', 'header.menu[kind=coupons]', 'header.menu[kind=shop].icon', 'footer', 'home', 'home.slides'],
            array_column($captured['changes'], 'field')
        );
        $this->assertSame(['applied', 'applied', 'both_changed', 'kept_no_base', 'kept_invalid', 'validation_failed'], array_column($captured['changes'], 'new'));

        $translate = new \ReflectionMethod(ActivityLogResource::class, 'translateChangeGroup');
        $translate->setAccessible(true);

        foreach (['ko', 'en'] as $locale) {
            app()->setLocale($locale);

            foreach ($translate->invoke(new ActivityLogResource(new ActivityLog), $captured['changes']) as $row) {
                $this->assertSame(__('activity_log.settings_sync.operator_saved'), $row['old_label']);
                $this->assertStringNotContainsString('activity_log.', $row['old_label'], "{$locale}: 이전 라벨 번역 누락");
                $this->assertStringNotContainsString('settings_sync.', $row['new_label'], "{$locale}: 이후 라벨 번역 누락");
            }
        }
    }

    /**
     * 검수 서버가 병합을 미룬 업데이트는 활동 로그에 `deferred_to_live` 를 남기고, 성공 문구에 「운영 반영 때 병합」 안내가 붙는다(ko·en).
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects stage_update_defers_settings_merge_to_live
     *
     * @return void 반환값 없음
     */
    public function test_deferred_report_is_logged_and_announced(): void
    {
        $channel = Mockery::mock(LoggerInterface::class);
        Log::shouldReceive('channel')->with('activity')->andReturn($channel);
        Log::shouldReceive('error', 'warning', 'info', 'debug')->zeroOrMoreTimes();

        $captured = null;
        $channel->shouldReceive('info')->once()->withArgs(function (string $logged, array $context) use (&$captured) {
            $captured = $context;

            return $logged === 'template.version_update';
        });

        $deferred = SettingsSyncReport::deferredToLive();
        app(CoreActivityLogListener::class)->handleTemplateAfterVersionUpdate('qa980-ext', ['success' => true, 'settings_sync' => $deferred], ['version' => '2.0.0']);

        $this->assertTrue($captured['properties']['settings_sync']['deferred_to_live']);
        $this->assertSame(0, $captured['properties']['settings_sync']['applied_count']);

        foreach (['ko', 'en'] as $locale) {
            app()->setLocale($locale);
            $text = SettingsSyncSummary::text($deferred);

            $this->assertSame(__('extensions.settings_sync.deferred_to_live', ['command' => PhpBinaryResolver::artisanCommand('stage:apply-to-live')]), $text);
            $this->assertStringNotContainsString('settings_sync.', (string) $text, "{$locale}: 번역 누락");
            $this->assertStringContainsString('stage:apply-to-live', (string) $text);
        }
    }

    /**
     * 설정 병합 보고가 없는 업데이트는 활동 로그에 설정 병합 키를 남기지 않는다.
     *
     * @scenario source=module, path=update_snapshot_base
     *
     * @effects activity_log_records_settings_sync
     *
     * @return void 반환값 없음
     */
    public function test_activity_log_has_no_settings_keys_without_report(): void
    {
        $channel = Mockery::mock(LoggerInterface::class);
        Log::shouldReceive('channel')->with('activity')->andReturn($channel);
        Log::shouldReceive('error', 'warning', 'info', 'debug')->zeroOrMoreTimes();

        $channel->shouldReceive('info')->once()->withArgs(function (string $logged, array $context) {
            return $logged === 'module.update'
                && ! isset($context['properties']['settings_sync'])
                && ! isset($context['changes']);
        });

        app(CoreActivityLogListener::class)->handleModuleAfterUpdate('qa980-ext', ['success' => true], ['version' => '2.0.0']);
    }

    /**
     * CLI 는 묶음별 표, 겹친 자리의 사유, 요약 한 줄을 내고, 알릴 것이 없으면 아무것도 내지 않는다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects cli_renders_settings_sync
     *
     * @return void 반환값 없음
     */
    public function test_cli_renders_table_reasons_and_summary(): void
    {
        $this->app->setLocale('ko');

        $command = new class extends Command
        {
            use RendersSettingsSyncResult;

            protected $signature = 'probe:render-settings';

            /**
             * 보고를 출력합니다.
             *
             * @param  mixed  $sync  보고
             * @return void 반환값 없음
             */
            public function render(mixed $sync): void
            {
                $this->renderSettingsSyncResult($sync);
            }

            /**
             * 한 줄 요약을 출력합니다.
             *
             * @param  mixed  $result  업데이트 결과
             * @return void 반환값 없음
             */
            public function line1(mixed $result): void
            {
                $this->lineSettingsSyncSummary($result);
            }
        };

        $buffer = new BufferedOutput;
        $command->setLaravel($this->app);
        $command->setOutput(new OutputStyle(new ArrayInput([]), $buffer));

        $command->render(null);
        $command->render((new SettingsSyncReport)->toArray());
        $command->line1(['success' => true]);
        $this->assertSame('', $buffer->fetch(), '알릴 것이 없으면 출력도 없다');

        $command->render($this->report());
        $output = $buffer->fetch();

        $this->assertStringContainsString('설정 병합 결과', $output);
        $this->assertStringContainsString('header', $output);
        $this->assertStringContainsString('새 버전 변경 일부 반영', $output);
        $this->assertStringContainsString('header.menu[kind=shop].icon — 운영자와 새 버전이 같은 값을 서로 다르게 바꿨습니다', $output);
        $this->assertStringContainsString('설정: 새 버전 변경 2건 반영', $output);

        $command->line1(['settings_sync' => $this->report()]);
        $this->assertStringStartsWith('  설정: 새 버전 변경 2건 반영', $buffer->fetch());
    }
}
