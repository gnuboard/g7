<?php

namespace Plugins\Sirsoft\HeroSection\Tests\Feature\Public;

use App\Seo\SeoRenderRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Plugins\Sirsoft\HeroSection\Models\Banner;
use Plugins\Sirsoft\HeroSection\Tests\PluginTestCase;

/**
 * 배너 노출·클릭 보고 API
 *
 * 응답은 언제나 204 다. 봇·SEO 렌더러·검수 서버·노출 중 아닌 배너는 세지 않고, 한 요청 안의 같은 배너는 한 번,
 * 같은 사람(IP + 브라우저)의 같은 배너 반복 클릭은 설정 시간(기본 30분) 안에서 한 번으로 센다.
 */
class BannerTrackTest extends PluginTestCase
{
    /**
     * 캐시를 비우고 지금을 고정합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['app.default_user_timezone' => 'Asia/Seoul']);
        Carbon::setTestNow(Carbon::parse('2026-11-27 15:30:00', 'UTC'));   // 서울 11-28 00:30
    }

    /**
     * 고정한 지금을 풉니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * 보고를 보냅니다.
     *
     * @param  list<array<string, mixed>>  $events  이벤트
     * @param  array<string, string>  $headers  헤더
     * @return void 반환값 없음
     */
    private function track(array $events, array $headers = []): void
    {
        $this->withHeaders(array_merge(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0'], $headers))
            ->postJson($this->api('/track'), ['events' => $events])
            ->assertNoContent();
    }

    /**
     * 배너의 성과 행(날짜 → [노출, 클릭]).
     *
     * @param  Banner  $banner  배너
     * @return array<string, array{0: int, 1: int}> 날짜별 값
     */
    private function rows(Banner $banner): array
    {
        return DB::table('hero_section_banner_metrics_daily')->where('banner_id', $banner->id)->get()
            ->mapWithKeys(fn ($r) => [(string) $r->date => [(int) $r->impressions, (int) $r->clicks]])->all();
    }

    /**
     * 노출·클릭을 사이트 표준시 오늘로 센다 — 한 요청 안의 같은 배너는 한 번.
     *
     * @return void 반환값 없음
     *
     * @scenario case=count_today
     *
     * @effects track_counts_on_site_date_once_per_request
     */
    public function test_counts_on_site_date_once_per_request(): void
    {
        $banner = Banner::factory()->withImages()->create();

        $this->track([
            ['banner_id' => $banner->id, 'type' => 'impression'],
            ['banner_id' => $banner->id, 'type' => 'impression'],
            ['banner_id' => $banner->id, 'type' => 'click'],
        ]);

        $this->assertSame(['2026-11-28' => [1, 1]], $this->rows($banner), '서울 날짜, 같은 요청의 중복 노출은 1회');
    }

    /**
     * 같은 사람의 반복 클릭은 30분 안에서 한 번, 설정을 1분으로 바꾸면 1분 뒤 다시 센다. 다른 배너는 따로 센다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=click_dedupe
     *
     * @effects click_dedupe_window_per_banner
     */
    public function test_click_dedupe_window_per_banner(): void
    {
        $a = Banner::factory()->withImages()->create();
        $b = Banner::factory()->withImages()->create(['sort_order' => 1]);

        // 저장 파일에 키가 없는 기존 설치(업데이트)도 설정 화면·읽는 곳이 기본 30 분을 본다
        $this->assertSame(30, plugin_setting('sirsoft-hero_section', 'click_dedupe_minutes'));

        foreach ([0, 5, 29] as $minute) {
            Carbon::setTestNow(Carbon::parse('2026-11-27 15:30:00', 'UTC')->addMinutes($minute));
            $this->track([['banner_id' => $a->id, 'type' => 'click']]);
        }
        $this->track([['banner_id' => $b->id, 'type' => 'click']]);

        $this->assertSame(1, array_sum(array_column($this->rows($a), 1)), '30분 안 반복 클릭은 1회');
        $this->assertSame(1, array_sum(array_column($this->rows($b), 1)), '다른 배너는 따로');

        // 다른 브라우저(같은 IP)는 다른 사람
        $this->track([['banner_id' => $a->id, 'type' => 'click']], ['User-Agent' => 'Mozilla/5.0 Firefox/120.0']);
        $this->assertSame(2, array_sum(array_column($this->rows($a), 1)));

        $this->setPluginSettings(['click_dedupe_minutes' => 1]);
        Cache::flush();
        $this->track([['banner_id' => $a->id, 'type' => 'click']]);
        Carbon::setTestNow(Carbon::now()->addSeconds(30));
        $this->track([['banner_id' => $a->id, 'type' => 'click']]);
        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->track([['banner_id' => $a->id, 'type' => 'click']]);
        $this->assertSame(4, array_sum(array_column($this->rows($a), 1)), '1분 창 — 30초 뒤는 같은 클릭, 1분 뒤는 새 클릭');
    }

    /**
     * 봇·SEO 렌더러·검수 서버·노출 중 아닌 배너는 세지 않는다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=exclusions
     *
     * @effects excluded_requests_and_unexposed_banners_not_counted
     */
    public function test_exclusions_are_not_counted(): void
    {
        $banner = Banner::factory()->withImages()->create();
        $hidden = Banner::factory()->withImages()->create(['is_active' => false, 'sort_order' => 1]);
        $event = [['banner_id' => $banner->id, 'type' => 'impression']];

        $this->track($event, ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)']);
        $this->track($event, [SeoRenderRequest::HEADER => SeoRenderRequest::signature()]);
        config(['core.runtime_role' => 'stage']);
        $this->track($event);
        config(['core.runtime_role' => 'live']);
        $this->track([['banner_id' => $hidden->id, 'type' => 'impression'], ['banner_id' => 999999, 'type' => 'click']]);

        $this->assertSame([], $this->rows($banner));
        $this->assertSame([], $this->rows($hidden));
    }

    /**
     * 형식이 틀리거나 21개 이상이어도 204 이고 아무것도 세지 않는다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=invalid
     *
     * @effects invalid_or_oversized_report_is_silent_204
     */
    public function test_invalid_or_oversized_report_is_silent_204(): void
    {
        $banner = Banner::factory()->withImages()->create();

        $this->track([['banner_id' => $banner->id, 'type' => 'foo']]);
        $this->track(array_fill(0, 21, ['banner_id' => $banner->id, 'type' => 'impression']));
        $this->postJson($this->api('/track'), [])->assertNoContent();

        $this->assertSame([], $this->rows($banner));
    }

    /**
     * 보고 경로는 자기 이름의 스로틀(분당 120회)을 쓴다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=throttle
     *
     * @effects track_throttle_has_own_prefix
     */
    public function test_track_has_its_own_throttle(): void
    {
        $route = app('router')->getRoutes()->getByName('api.plugins.sirsoft-hero_section.track.store');

        $this->assertNotNull($route);
        $this->assertContains('throttle:120,1,sirsoft-hero_section.track', $route->gatherMiddleware());
    }
}