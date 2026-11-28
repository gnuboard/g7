<?php

namespace Tests\Feature\Analytics\Api;

use App\Enums\Analytics\ActionType;
use App\Enums\Analytics\VisitorType;
use App\Models\Analytics\AnalyticsAction;
use App\Models\Analytics\AnalyticsActionName;
use App\Models\Analytics\AnalyticsStatsDaily;
use App\Models\Analytics\AnalyticsVisit;
use App\Services\Analytics\ArchiveService;
use Illuminate\Support\Carbon;

/**
 * 방문자 통계 월·연 단위 추이
 *
 * 월·연 칸은 일 집계 행을 그대로 더한다 — 그래서 월·연 합 = 일 합이 구조적으로 성립해야 한다.
 * 그 위에 단위별 기간 상한, 기간 일부만 합한 칸 표시(partial), 프리셋 12m·all, CSV 열을 잠근다.
 */
class SeriesMonthYearTest extends AnalyticsApiTestCase
{
    /**
     * 지금을 2026-03-10 12:00 UTC 로 고정합니다(사이트 표준시 UTC).
     *
     * @return void 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-03-10 12:00:00', 'UTC'));
    }

    /**
     * 고정한 지금을 풉니다.
     *
     * @return void 없음
     */
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * 달 경계와 연 경계를 걸친 일 집계 행을 심습니다.
     *
     * @return void 없음
     */
    private function seedDaily(): void
    {
        $this->daily('2025-12-15', ['visits' => 3, 'visitors' => 2, 'pageviews' => 7, 'bounces' => 1]);
        $this->daily('2025-12-31', ['visits' => 5, 'visitors' => 4, 'pageviews' => 11, 'bounces' => 2]);
        $this->daily('2026-01-01', ['visits' => 7, 'visitors' => 6, 'pageviews' => 13, 'bounces' => 3]);
        $this->daily('2026-01-31', ['visits' => 11, 'visitors' => 9, 'pageviews' => 17, 'bounces' => 4]);
        $this->daily('2026-01-31', ['visitor_type' => 'member', 'visits' => 2, 'visitors' => 2, 'pageviews' => 4, 'bounces' => 0]);
        $this->daily('2026-02-01', ['visits' => 13, 'visitors' => 10, 'pageviews' => 19, 'bounces' => 5]);
    }

    /**
     * 시계열을 받아 점 목록을 돌려줍니다.
     *
     * @param  string  $query  질의 문자열
     * @return array<int, array<string, mixed>> 점 목록
     */
    private function points(string $query): array
    {
        return $this->actingAs($this->readAdmin())
            ->getJson('/api/admin/analytics/series?'.$query)
            ->assertOk()
            ->json('data.points');
    }

    /**
     * 점 목록의 지표 합을 돌려줍니다.
     *
     * @param  array<int, array<string, mixed>>  $points  점 목록
     * @return array<string, int> 지표별 합
     */
    private function sums(array $points): array
    {
        $sum = ['visits' => 0, 'visitors' => 0, 'pageviews' => 0, 'bounces' => 0];

        foreach ($points as $point) {
            foreach (array_keys($sum) as $field) {
                $sum[$field] += (int) $point[$field];
            }
        }

        return $sum;
    }

    /**
     * 월·연·주 칸의 합이 같은 기간 일 칸의 합과 같다.
     *
     * @return void 없음
     *
     * @scenario case=sum_parity
     *
     * @effects month_year_totals_equal_daily_totals
     */
    public function test_month_and_year_totals_equal_daily_totals(): void
    {
        $this->seedDaily();
        $range = 'from=2025-12-01&to=2026-02-28';

        $day = $this->sums($this->points($range.'&unit=day'));

        $this->assertSame(['visits' => 41, 'visitors' => 33, 'pageviews' => 71, 'bounces' => 15], $day);
        $this->assertSame($day, $this->sums($this->points($range.'&unit=week')));
        $this->assertSame($day, $this->sums($this->points($range.'&unit=month')));
        $this->assertSame($day, $this->sums($this->points($range.'&unit=year')));

        $months = $this->points($range.'&unit=month');
        $this->assertSame(['2025-12-01', '2026-01-01', '2026-02-01'], array_column($months, 'ts'));
        $this->assertSame([8, 20, 13], array_column($months, 'visits'), '달 경계(12-31 / 01-01, 01-31 / 02-01)가 갈린다');
    }

    /**
     * 주어진 UTC 시각에 방문 하나(페이지뷰 하나)를 원장에 적고, 그 방문이 속한 사이트 표준시 날짜를 집계합니다.
     *
     * @param  string  $occurredAtUtc  발생 시각 (UTC, Y-m-d H:i:s)
     * @return string 사이트 표준시 날짜 (Y-m-d)
     */
    private function archivedVisitAt(string $occurredAtUtc): string
    {
        $moment = Carbon::parse($occurredAtUtc, 'UTC');
        $localDate = $moment->copy()->setTimezone((string) config('g7_settings.core.general.timezone'))->toDateString();

        $name = AnalyticsActionName::query()->firstOrCreate(
            ['type' => 'url', 'name_hash' => md5('url|example.test/')],
            ['name' => 'example.test/'],
        );
        $visit = AnalyticsVisit::factory()->create([
            'visit_date' => $localDate,
            'first_action_at' => $moment,
            'last_action_at' => $moment,
            'visitor_type' => VisitorType::Guest,
            'actions_count' => 1,
            'pageviews_count' => 1,
            'total_time_seconds' => 0,
            'is_bounce' => true,
            'entry_action_name_id' => $name->id,
            'exit_action_name_id' => $name->id,
        ]);
        AnalyticsAction::factory()->create([
            'visit_id' => $visit->id,
            'visitor_key' => $visit->visitor_key,
            'action_type' => ActionType::Pageview,
            'action_name_id' => $name->id,
            'occurred_at' => $moment,
            'time_spent_seconds' => 0,
        ]);

        app(ArchiveService::class)->archiveDay($localDate);

        return $localDate;
    }

    /**
     * 같은 UTC 순간이 서울과 뉴욕에서 다른 달·다른 해로 묶이고, 어느 표준시든 월·연 합 = 일 합이다.
     *
     * UTC 2025-12-31 20:00 = 서울 2026-01-01 05:00 / 뉴욕 2025-12-31 15:00,
     * UTC 2026-01-31 20:00 = 서울 2026-02-01 05:00 / 뉴욕 2026-01-31 15:00.
     *
     * @return void 없음
     *
     * @scenario case=timezone_boundary
     *
     * @effects month_year_buckets_follow_site_timezone
     */
    public function test_month_and_year_buckets_follow_site_timezone_boundary(): void
    {
        $expected = [
            'Asia/Seoul' => [
                'dates' => ['2026-01-01', '2026-02-01'],
                'months' => ['2026-01-01' => 1, '2026-02-01' => 1],
                'years' => ['2026-01-01' => 2],
            ],
            'America/New_York' => [
                'dates' => ['2025-12-31', '2026-01-31'],
                'months' => ['2025-12-01' => 1, '2026-01-01' => 1],
                'years' => ['2025-01-01' => 1, '2026-01-01' => 1],
            ],
        ];

        foreach ($expected as $timezone => $case) {
            AnalyticsStatsDaily::query()->delete();
            AnalyticsAction::query()->delete();
            AnalyticsVisit::query()->delete();
            config(['g7_settings.core.general.timezone' => $timezone]);

            $dates = [
                $this->archivedVisitAt('2025-12-31 20:00:00'),
                $this->archivedVisitAt('2026-01-31 20:00:00'),
            ];
            $this->assertSame($case['dates'], $dates, "{$timezone} 날짜");

            $range = 'from=2025-12-01&to=2026-02-28';
            $nonEmpty = fn (array $points) => array_column(array_values(array_filter($points, fn ($p) => (int) $p['visits'] > 0)), 'visits', 'ts');
            $day = $this->sums($this->points($range.'&unit=day'));
            $this->assertSame(2, $day['visits'], "{$timezone} 일 합");

            $months = $this->points($range.'&unit=month');
            $years = $this->points($range.'&unit=year');
            $this->assertSame($case['months'], $nonEmpty($months), "{$timezone} 월 칸");
            $this->assertSame($case['years'], $nonEmpty($years), "{$timezone} 연 칸");
            $this->assertSame($day, $this->sums($months), "{$timezone} 월 합 = 일 합");
            $this->assertSame($day, $this->sums($years), "{$timezone} 연 합 = 일 합");
        }
    }

    /**
     * 조회 기간 일부만 합한 주·월·연 칸에 partial 이 붙는다.
     *
     * @return void 없음
     *
     * @scenario case=partial_bucket
     *
     * @effects partial_marks_buckets_not_fully_covered
     */
    public function test_partial_marks_buckets_not_fully_covered_by_the_range(): void
    {
        $this->seedDaily();
        $range = 'from=2025-12-15&to=2026-02-10';

        $months = $this->points($range.'&unit=month');
        $this->assertSame([true, false, true], array_column($months, 'partial'), '12월은 15일부터, 2월은 10일까지');

        $years = $this->points($range.'&unit=year');
        $this->assertSame([true, true], array_column($years, 'partial'));

        $full = $this->points('from=2026-01-01&to=2026-01-31&unit=month');
        $this->assertSame([false], array_column($full, 'partial'), '한 달을 다 덮으면 온전한 칸');

        $days = $this->points($range.'&unit=day');
        $this->assertNotContains(true, array_column($days, 'partial'), '일 칸은 늘 온전하다');
    }

    /**
     * 기간 상한이 실제로 그릴 단위를 따른다.
     *
     * @return void 없음
     *
     * @scenario case=range_cap
     *
     * @effects range_cap_follows_effective_unit
     */
    public function test_range_cap_follows_the_effective_unit(): void
    {
        $this->seedDaily();
        $admin = $this->readAdmin();
        $long = 'from=2017-01-01&to=2026-03-10';   // 3356일

        $this->actingAs($admin)->getJson('/api/admin/analytics/series?'.$long.'&unit=day')
            ->assertStatus(422)
            ->assertJsonPath('errors.from.0', __('validation.analytics.range_too_long', ['days' => 366]));
        $this->actingAs($admin)->getJson('/api/admin/analytics/series?'.$long.'&unit=week')
            ->assertStatus(422)
            ->assertJsonPath('errors.from.0', __('validation.analytics.range_too_long', ['days' => 731]));
        $this->actingAs($admin)->getJson('/api/admin/analytics/series?'.$long.'&unit=month')->assertOk();
        $this->actingAs($admin)->getJson('/api/admin/analytics/series?'.$long.'&unit=year')->assertOk();
        // auto 는 이 길이를 월로 그리므로 월 상한으로 잰다 — 단위를 주지 않은 개요도 같다
        $this->actingAs($admin)->getJson('/api/admin/analytics/series?'.$long.'&unit=auto')
            ->assertOk()
            ->assertJsonPath('data.unit', 'month');
        $this->actingAs($admin)->getJson('/api/admin/analytics/overview?'.$long)
            ->assertOk()
            ->assertJsonPath('data.series.unit', 'month');

        $this->actingAs($admin)->getJson('/api/admin/analytics/series?from=2015-01-01&to=2026-03-10&unit=month')
            ->assertStatus(422)
            ->assertJsonPath('errors.from.0', __('validation.analytics.range_too_long', ['days' => 3660]));
    }

    /**
     * 표를 내는 리포트는 단위를 주지 않으면 일 단위 상한(366일)을 지킨다.
     *
     * @return void 없음
     *
     * @scenario case=report_cap
     *
     * @effects report_tables_keep_day_cap
     */
    public function test_report_tables_keep_the_day_cap(): void
    {
        $this->actingAs($this->readAdmin())
            ->getJson('/api/admin/analytics/reports/pages?from=2017-01-01&to=2026-03-10')
            ->assertStatus(422)
            ->assertJsonPath('errors.from.0', __('validation.analytics.range_too_long', ['days' => 366]));
    }

    /**
     * 프리셋 12m 은 11개월 전 1일부터, all 은 일 집계 첫날부터다.
     *
     * @return void 없음
     *
     * @scenario case=preset
     *
     * @effects preset_12m_and_all_resolve_ranges
     */
    public function test_presets_12m_and_all(): void
    {
        $this->seedDaily();
        $this->daily('2025-04-01', ['visits' => 1]);

        $twelve = $this->points('preset=12m&unit=month');
        $this->assertSame('2025-04-01', $twelve[0]['ts']);
        $this->assertCount(12, $twelve, '2025-04 ~ 2026-03 열두 칸');
        $this->assertTrue(end($twelve)['partial'], '이번 달은 오늘까지라 일부 기간');

        $all = $this->points('preset=all&unit=day');
        $this->assertSame('2025-04-01', $all[0]['ts'], '일 집계 첫날부터');
        $this->assertSame('2026-03-10', end($all)['ts'], '오늘까지');
    }

    /**
     * 사이트 표준시가 서울이면 프리셋 12m 의 오늘이 서울 날짜다.
     *
     * @return void 없음
     *
     * @scenario case=site_timezone
     *
     * @effects preset_uses_site_timezone_today
     */
    public function test_presets_use_site_timezone_today(): void
    {
        // UTC 2026-02-28 16:00 = 서울 2026-03-01 01:00
        Carbon::setTestNow(Carbon::parse('2026-02-28 16:00:00', 'UTC'));
        config(['g7_settings.core.general.timezone' => 'Asia/Seoul']);
        $this->daily('2025-04-02', ['visits' => 1]);
        $this->daily('2026-03-01', ['visits' => 1]);

        $twelve = $this->points('preset=12m&unit=month');

        $this->assertSame('2025-04-01', $twelve[0]['ts'], 'UTC 로 셌다면 2025-03-01');
        $this->assertSame('2026-03-01', end($twelve)['ts']);
    }

    /**
     * 빈 기간은 프리셋 all 이 오늘 하루가 된다.
     *
     * @return void 없음
     *
     * @scenario case=preset_empty
     *
     * @effects preset_all_without_archive_is_today
     */
    public function test_preset_all_without_archive_is_today(): void
    {
        $this->actingAs($this->readAdmin())
            ->getJson('/api/admin/analytics/series?preset=all&unit=day')
            ->assertOk()
            ->assertJsonPath('data.points', []);
    }

    /**
     * CSV 가 단위 칸과 partial 열을 낸다.
     *
     * @return void 없음
     *
     * @scenario case=csv
     *
     * @effects csv_carries_partial_column
     */
    public function test_csv_carries_unit_buckets_and_partial_column(): void
    {
        $this->seedDaily();

        $response = $this->actingAs($this->readAdmin())
            ->get('/api/admin/analytics/series?from=2025-12-15&to=2026-02-10&unit=month&format=csv');

        $response->assertOk();
        $lines = array_values(array_filter(preg_split('/\r?\n/', ltrim($response->streamedContent(), "\xEF\xBB\xBF"))));

        $this->assertStringEndsWith(',partial', $lines[0]);
        $this->assertCount(4, $lines, '머리 + 세 달');
        $this->assertStringStartsWith('2025-12-01,8,', $lines[1]);
        $this->assertStringEndsWith(',1', $lines[1]);
        $this->assertStringEndsWith(',0', $lines[2]);
    }
}
