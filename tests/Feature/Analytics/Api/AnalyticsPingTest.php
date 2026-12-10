<?php

namespace Tests\Feature\Analytics\Api;

use App\Models\Analytics\AnalyticsAction;
use App\Models\Analytics\AnalyticsStatsDaily;
use App\Models\Analytics\AnalyticsStatsHourly;
use App\Models\Analytics\AnalyticsVisit;
use App\Repositories\Analytics\VisitRepository;
use App\Services\Analytics\ArchiveService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 살아 있음 신호 API
 *
 * 한 페이지에 오래 머문 방문자가 액션이 없어 현재 접속자에서 빠지던 문제를 고친다. 신호는 열린 방문 하나의
 * `last_seen_at` 만 당기고, 방문 이어짐(`last_action_at`)·액션·페이지뷰·체류 시간·일 집계는 건드리지 않는다.
 */
class AnalyticsPingTest extends AnalyticsApiTestCase
{
    /** 방문자 쿠키 값 */
    private const VID = 'aaaabbbbccccdddd1111222233334444';

    /**
     * 지금을 2026-11-27 12:00 UTC 로 고정합니다.
     *
     * @return void 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-27 12:00:00', 'UTC'));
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
     * 같은 방문자 쿠키로 페이지뷰 비콘을 보냅니다.
     *
     * @param  string  $url  방문 주소
     * @return void 없음
     */
    private function pageview(string $url = 'https://example.test/'): void
    {
        // JSON 요청은 withCredentials() 가 있어야 쿠키를 싣는다 — 브라우저처럼 같은 방문자 쿠키로 보낸다
        $this->withCredentials()->withUnencryptedCookie(config('analytics.cookies.visitor', 'g7_vid'), self::VID)
            ->postJson('/api/analytics/collect', ['t' => 'pageview', 'url' => $url, 'res' => '1920x1080', 'init' => true])
            ->assertNoContent();
    }

    /**
     * 같은 방문자 쿠키로 살아 있음 신호를 보냅니다.
     *
     * @param  array<string, mixed>  $payload  신호 본문
     * @return void 없음
     */
    private function ping(array $payload = []): void
    {
        // JSON 요청은 withCredentials() 가 있어야 쿠키를 싣는다 — 브라우저처럼 같은 방문자 쿠키로 보낸다
        $this->withCredentials()->withUnencryptedCookie(config('analytics.cookies.visitor', 'g7_vid'), self::VID)
            ->postJson('/api/analytics/ping', array_merge(['url' => 'https://example.test/', 'res' => '1920x1080'], $payload))
            ->assertNoContent();
    }

    /**
     * 분 단위로 지금을 옮깁니다.
     *
     * @param  int  $minutes  옮길 분
     * @return void 없음
     */
    private function travelMinutes(int $minutes): void
    {
        Carbon::setTestNow(Carbon::now()->addMinutes($minutes));
    }

    /**
     * 신호는 열린 방문의 last_seen_at 만 당기고 나머지는 그대로 둔다.
     *
     * @return void 없음
     *
     * @scenario case=touch_only_last_seen
     *
     * @effects ping_updates_only_last_seen_at
     */
    public function test_ping_updates_only_last_seen_at(): void
    {
        $this->pageview();
        $before = AnalyticsVisit::query()->sole();
        $actions = AnalyticsAction::query()->count();

        $this->travelMinutes(3);
        $this->ping();

        $after = $before->fresh();
        $this->assertSame('2026-11-27 12:03:00', $after->last_seen_at->format('Y-m-d H:i:s'));
        $this->assertTrue($after->last_action_at->equalTo($before->last_action_at), '방문 이어짐 기준은 그대로');
        $this->assertSame($before->actions_count, $after->actions_count);
        $this->assertSame($before->pageviews_count, $after->pageviews_count);
        $this->assertSame($before->total_time_seconds, $after->total_time_seconds);
        $this->assertSame($actions, AnalyticsAction::query()->count(), '신호는 액션을 남기지 않는다');
        $this->assertSame(1, AnalyticsVisit::query()->count());
    }

    /**
     * 열린 방문이 없으면 신호는 아무것도 만들지 않는다.
     *
     * @return void 없음
     *
     * @scenario case=no_open_visit
     *
     * @effects ping_without_open_visit_creates_nothing
     */
    public function test_ping_without_open_visit_creates_nothing(): void
    {
        $this->ping();

        $this->assertSame(0, AnalyticsVisit::query()->count());
        $this->assertSame(0, AnalyticsAction::query()->count());
    }

    /**
     * 신호가 방문을 이어 주지 않는다 — 마지막 액션 뒤 30분이 지나면 새 방문이다.
     *
     * @return void 없음
     *
     * @scenario case=continuation_unchanged
     *
     * @effects ping_does_not_extend_visit_continuation
     */
    public function test_ping_does_not_extend_visit_continuation(): void
    {
        $this->pageview();
        $this->travelMinutes(20);
        $this->ping();
        $this->travelMinutes(11);   // 마지막 액션 뒤 31분
        $this->ping();              // 이미 닫힌 방문 — 갱신하지 않는다

        $visit = AnalyticsVisit::query()->sole();
        $this->assertSame('2026-11-27 12:20:00', $visit->last_seen_at->format('Y-m-d H:i:s'));

        $this->pageview('https://example.test/board');
        $this->assertSame(2, AnalyticsVisit::query()->count(), '30분 뒤 비콘은 새 방문');
    }

    /**
     * 한 페이지에 오래 머물러도 신호가 있으면 현재 접속자에 남는다 — 신호가 없으면 빠진다(고치기 전 동작).
     *
     * @return void 없음
     *
     * @scenario case=long_stay
     *
     * @effects long_stay_visitor_stays_in_realtime_count
     */
    public function test_long_stay_visitor_stays_in_realtime_count(): void
    {
        $repository = app(VisitRepository::class);
        $this->pageview();

        for ($minute = 1; $minute <= 10; $minute++) {
            $this->travelMinutes(1);
            $this->ping();
        }

        $this->assertSame(1, $repository->realtimeCount(5), '10분째에도 접속 중');
        $this->assertSame(1, $this->actingAs($this->readAdmin())->getJson('/api/admin/analytics/realtime')->json('data.count'));

        // 탭을 숨겨 신호가 멈추면 창(5분)이 지난 뒤 빠진다
        $this->travelMinutes(6);
        $this->assertSame(0, $repository->realtimeCount(5));
    }

    /**
     * 형식이 어긋난 신호도 204 이고 아무것도 바꾸지 않는다.
     *
     * @return void 없음
     *
     * @scenario case=invalid_payload
     *
     * @effects invalid_ping_is_silent_204
     */
    public function test_invalid_ping_is_silent_204(): void
    {
        $this->pageview();
        $this->travelMinutes(2);
        $this->ping(['res' => 'not-a-resolution', 'ch' => 'oops']);

        $this->assertSame('2026-11-27 12:00:00', AnalyticsVisit::query()->sole()->last_seen_at->format('Y-m-d H:i'.':00'));
    }

    /**
     * 수집이 꺼지면 신호도 아무것도 하지 않는다.
     *
     * @return void 없음
     *
     * @scenario case=collection_off
     *
     * @effects ping_ignored_when_collection_disabled
     */
    public function test_ping_ignored_when_collection_disabled(): void
    {
        $this->pageview();
        config(['g7_settings.core.analytics.enabled' => false]);
        $this->travelMinutes(2);
        $this->ping();

        $this->assertSame('2026-11-27 12:00:00', AnalyticsVisit::query()->sole()->last_seen_at->format('Y-m-d H:i:s'));
    }

    /**
     * 검수 서버(스테이지)에서는 신호가 아무것도 바꾸지 않는다 — 수집 경로와 같은 제외.
     *
     * @return void 없음
     *
     * @scenario case=stage_runtime
     *
     * @effects ping_ignored_on_stage
     */
    public function test_ping_ignored_on_stage_runtime(): void
    {
        $this->pageview();
        config(['core.runtime_role' => 'stage']);
        $this->travelMinutes(2);
        $this->ping();

        $this->assertSame('2026-11-27 12:00:00', AnalyticsVisit::query()->sole()->last_seen_at->format('Y-m-d H:i:s'));
    }

    /**
     * 신호 뒤에 다시 집계해도 일·시간 집계 숫자가 같다 — 신호는 방문 수·페이지뷰·체류·이탈 어느 것도 바꾸지 않는다.
     *
     * @return void 없음
     *
     * @scenario case=touch_only_last_seen
     *
     * @effects ping_keeps_daily_and_hourly_stats
     */
    public function test_ping_keeps_daily_and_hourly_stats(): void
    {
        $archive = app(ArchiveService::class);
        $this->pageview();
        $archive->archiveHour();
        $daily = $this->statsSnapshot(AnalyticsStatsDaily::class);
        $hourly = $this->statsSnapshot(AnalyticsStatsHourly::class);
        $this->assertNotSame([], $daily, '집계 행이 있어야 비교가 의미 있다');
        $this->assertNotSame([], $hourly, '집계 행이 있어야 비교가 의미 있다');

        for ($minute = 1; $minute <= 3; $minute++) {
            $this->travelMinutes(1);
            $this->ping();
        }
        $archive->archiveHour();

        $this->assertSame($daily, $this->statsSnapshot(AnalyticsStatsDaily::class), '일 집계 불변');
        $this->assertSame($hourly, $this->statsSnapshot(AnalyticsStatsHourly::class), '시간 집계 불변');
        $this->assertSame('2026-11-27 12:03:00', AnalyticsVisit::query()->sole()->last_seen_at->format('Y-m-d H:i:s'), '신호 자체는 들어갔다');
    }

    /**
     * 집계 표의 숫자 열만 모읍니다 (행 식별자·생성·갱신·집계 시각 제외 — 다시 집계하면 그 시각들은 바뀐다).
     *
     * @param  class-string<Model>  $model  집계 모델
     * @return list<array<string, mixed>> 행별 숫자 열
     */
    private function statsSnapshot(string $model): array
    {
        return $model::query()->get()
            ->map(fn ($row) => array_diff_key($row->getAttributes(), array_flip(['id', 'created_at', 'updated_at', 'archived_at'])))
            ->sortBy(fn (array $row) => json_encode($row))
            ->values()
            ->all();
    }

    /**
     * 업데이트 마이그레이션은 기존 방문의 last_seen_at 을 last_action_at 으로 채우고, 이미 값이 있는 행은 두며, 다시 돌아도 안전하다.
     *
     * @return void 없음
     *
     * @scenario case=migration_backfill
     *
     * @effects migration_backfills_last_seen_at
     */
    public function test_migration_backfills_last_seen_at_from_last_action_at(): void
    {
        $this->pageview();
        $this->travelMinutes(40);
        $this->pageview('https://example.test/board');   // 30분 뒤 — 두 번째 방문

        [$old, $kept] = AnalyticsVisit::query()->orderBy('id')->get()->all();
        DB::table('analytics_visits')->where('id', $old->id)->update(['last_seen_at' => null]);
        DB::table('analytics_visits')->where('id', $kept->id)->update(['last_seen_at' => '2026-11-27 12:45:00']);

        $migration = require database_path('migrations/2026_11_28_000001_add_last_seen_at_to_analytics_visits_table.php');
        $migration->up();
        $migration->up();

        $this->assertSame(
            $old->last_action_at->format('Y-m-d H:i:s'),
            $old->fresh()->last_seen_at?->format('Y-m-d H:i:s'),
            '빈 행은 마지막 활동 시각으로 채운다',
        );
        $this->assertSame('2026-11-27 12:45:00', $kept->fresh()->last_seen_at->format('Y-m-d H:i:s'), '값이 있는 행은 그대로');
        $this->assertSame(0, AnalyticsVisit::query()->whereNull('last_seen_at')->count());
    }

    /**
     * 신호 경로는 자기 이름의 스로틀(분당 30회)을 쓴다.
     *
     * @return void 없음
     *
     * @scenario case=throttle
     *
     * @effects ping_throttle_has_own_prefix
     */
    public function test_ping_has_its_own_throttle(): void
    {
        $route = app('router')->getRoutes()->getByName('api.public.analytics.ping');

        $this->assertNotNull($route);
        $this->assertContains('throttle:30,1,analytics_ping', $route->gatherMiddleware());
    }
}
