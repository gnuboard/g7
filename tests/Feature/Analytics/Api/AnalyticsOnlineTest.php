<?php

namespace Tests\Feature\Analytics\Api;

use Illuminate\Support\Carbon;

/**
 * 공개 현재 접속자 수 API
 *
 * 사용자 화면 방문자 카운터의 「현재」 칸. 숫자 하나만 나가고, 관리자 실시간 화면과 같은 정의(사람 방문자 유형,
 * 창 `realtime_window_minutes`, 기준 `last_seen_at`)로 센다. 운영자가 켜야 열린다(기본 꺼짐).
 */
class AnalyticsOnlineTest extends AnalyticsApiTestCase
{
    /**
     * 지금을 고정하고 캐시를 비웁니다.
     *
     * @return void 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-27 12:00:00', 'UTC'));
        cache()->flush();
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
     * 표시를 켭니다.
     *
     * @return void 없음
     */
    private function enable(): void
    {
        config(['g7_settings.core.analytics.public_online_enabled' => true]);
    }

    /**
     * 몇 분 전에 화면을 본 방문을 심습니다.
     *
     * @param  int  $minutesAgo  마지막으로 본 시각 (분 전)
     * @param  string  $type  방문자 유형
     * @return void 없음
     */
    private function seen(int $minutesAgo, string $type = 'guest'): void
    {
        $at = Carbon::now('UTC')->subMinutes($minutesAgo);
        $this->visit(['visitor_key' => bin2hex(random_bytes(16)), 'visitor_type' => $type, 'last_action_at' => $at, 'last_seen_at' => $at]);
    }

    /**
     * 기본은 꺼져 있어 404 다(0 이 아니라 없는 것).
     *
     * @return void 없음
     *
     * @scenario case=disabled
     *
     * @effects online_disabled_by_default_returns_404
     */
    public function test_disabled_by_default_returns_404(): void
    {
        $this->assertFalse((bool) config('g7_settings.core.analytics.public_online_enabled'));
        $this->getJson('/api/analytics/online')->assertNotFound();
    }

    /**
     * 켜면 사람 방문자 세 유형을 창 안에서 세고, 숫자 하나만 낸다.
     *
     * @return void 없음
     *
     * @scenario case=enabled_count
     *
     * @effects online_counts_human_types_within_window_only_count_field
     */
    public function test_counts_human_types_within_window_and_exposes_only_count(): void
    {
        $this->enable();
        $this->seen(1, 'guest');
        $this->seen(2, 'member');
        $this->seen(3, 'admin');
        $this->seen(1, 'bot');
        $this->seen(6, 'guest');   // 창(5분) 밖

        $response = $this->getJson('/api/analytics/online')->assertOk();

        $this->assertSame(['count' => 3], $response->json('data'), '방문자 키·IP·페이지 같은 개인 정보 필드는 싣지 않는다');
    }

    /**
     * 창은 설정 realtime_window_minutes 를 따른다.
     *
     * @return void 없음
     *
     * @scenario case=window_setting
     *
     * @effects online_window_follows_setting
     */
    public function test_window_follows_setting(): void
    {
        $this->enable();
        config(['g7_settings.core.analytics.realtime_window_minutes' => 10]);
        $this->seen(1);
        $this->seen(8);

        $this->assertSame(2, $this->getJson('/api/analytics/online')->json('data.count'));
    }

    /**
     * 15초 캐시 — 그 안의 새 방문은 다음 계산에 반영된다.
     *
     * @return void 없음
     *
     * @scenario case=cache
     *
     * @effects online_cached_fifteen_seconds
     */
    public function test_cached_for_fifteen_seconds(): void
    {
        $this->enable();
        $this->seen(1);
        $this->assertSame(1, $this->getJson('/api/analytics/online')->json('data.count'));

        $this->seen(0);
        $this->assertSame(1, $this->getJson('/api/analytics/online')->json('data.count'), '캐시 안');

        Carbon::setTestNow(Carbon::now()->addSeconds(16));
        $this->assertSame(2, $this->getJson('/api/analytics/online')->json('data.count'));
    }

    /**
     * 로그인 여부와 무관하게 같은 수다(공개 값).
     *
     * @return void 없음
     *
     * @scenario case=viewer_roles
     *
     * @effects online_same_for_every_viewer
     */
    public function test_same_count_for_guest_member_and_admin_viewers(): void
    {
        $this->enable();
        $this->seen(1);
        $this->seen(2);

        $this->assertSame(2, $this->getJson('/api/analytics/online')->json('data.count'));
        $this->assertSame(2, $this->actingAs($this->readAdmin())->getJson('/api/analytics/online')->json('data.count'));
    }

    /**
     * 공개 경로는 자기 이름의 스로틀(분당 60회)을 쓴다.
     *
     * @return void 없음
     *
     * @scenario case=throttle
     *
     * @effects online_throttle_has_own_prefix
     */
    public function test_online_has_its_own_throttle(): void
    {
        $route = app('router')->getRoutes()->getByName('api.public.analytics.online');

        $this->assertNotNull($route);
        $this->assertContains('throttle:60,1,analytics_online', $route->gatherMiddleware());
    }
}
