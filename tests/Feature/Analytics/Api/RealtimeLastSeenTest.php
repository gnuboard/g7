<?php

namespace Tests\Feature\Analytics\Api;

use App\Models\Analytics\AnalyticsVisit;
use Illuminate\Support\Carbon;

/**
 * 관리자 실시간 현황의 기준이 「마지막으로 화면을 본 시각」(last_seen_at)인지 확인한다.
 */
class RealtimeLastSeenTest extends AnalyticsApiTestCase
{
    /**
     * 지금을 고정합니다.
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
     * 액션은 20분 전이어도 1분 전에 화면을 본 방문은 실시간 수와 목록에 들고, 그 반대는 빠진다.
     *
     * @return void 없음
     *
     * @scenario case=realtime_basis
     *
     * @effects realtime_count_and_list_use_last_seen_at
     */
    public function test_realtime_count_and_list_use_last_seen_at(): void
    {
        $now = Carbon::now('UTC');
        $staying = $this->visit(['visitor_key' => str_repeat('a', 32), 'last_action_at' => $now->copy()->subMinutes(20), 'last_seen_at' => $now->copy()->subMinute()]);
        $this->visit(['visitor_key' => str_repeat('b', 32), 'last_action_at' => $now->copy()->subMinutes(20), 'last_seen_at' => $now->copy()->subMinutes(20)]);

        $response = $this->actingAs($this->readAdmin())->getJson('/api/admin/analytics/realtime')->assertOk();

        $this->assertSame(1, $response->json('data.count'));
        $this->assertSame([substr($staying->visitor_key, 0, 8)], array_column($response->json('data.visitors'), 'visitor_key'));
    }

    /**
     * last_seen_at 을 비운 채 만든 방문(가져오기·시드)도 마지막 액션 시각으로 채워져 빠지지 않는다.
     *
     * @return void 없음
     *
     * @scenario case=creating_fallback
     *
     * @effects visit_created_without_last_seen_falls_back_to_last_action
     */
    public function test_visit_created_without_last_seen_falls_back_to_last_action(): void
    {
        $visit = $this->visit(['last_action_at' => Carbon::now('UTC')->subMinute()]);

        $this->assertTrue($visit->fresh()->last_seen_at->equalTo($visit->last_action_at));
        $this->assertSame(1, AnalyticsVisit::query()->whereNotNull('last_seen_at')->count());
    }
}
