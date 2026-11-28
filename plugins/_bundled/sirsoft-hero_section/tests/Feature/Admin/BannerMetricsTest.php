<?php

namespace Plugins\Sirsoft\HeroSection\Tests\Feature\Admin;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Plugins\Sirsoft\HeroSection\Models\Banner;
use Plugins\Sirsoft\HeroSection\Plugin;
use Plugins\Sirsoft\HeroSection\Repositories\Contracts\BannerMetricRepositoryInterface;
use Plugins\Sirsoft\HeroSection\Tests\PluginTestCase;

/**
 * 배너 성과 — 관리자 목록 열과 수정 화면 성과 카드
 */
class BannerMetricsTest extends PluginTestCase
{
    /**
     * 지금을 고정합니다(사이트 표준시 서울).
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.default_user_timezone' => 'Asia/Seoul']);
        Carbon::setTestNow(Carbon::parse('2026-11-27 03:00:00', 'UTC'));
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
     * 일별 성과를 심습니다.
     *
     * @param  Banner  $banner  배너
     * @param  array<string, array{0: int, 1: int}>  $days  날짜 → [노출, 클릭]
     * @return void 반환값 없음
     */
    private function seedMetrics(Banner $banner, array $days): void
    {
        $repository = app(BannerMetricRepositoryInterface::class);

        foreach ($days as $date => [$impressions, $clicks]) {
            $repository->increment((int) $banner->id, $date, $impressions, $clicks);
        }
    }

    /**
     * 목록 행에 기간 성과(노출·클릭·클릭률)가 실리고 노출 0 이면 클릭률 null, 기존 statistics 는 그대로.
     *
     * @return void 반환값 없음
     *
     * @scenario case=list_metrics
     *
     * @effects list_rows_carry_metrics_and_ctr
     */
    public function test_list_rows_carry_metrics_and_ctr(): void
    {
        $busy = Banner::factory()->withImages()->create();
        $quiet = Banner::factory()->withImages()->create(['sort_order' => 1]);
        $this->seedMetrics($busy, ['2026-11-27' => [1000, 31], '2026-11-01' => [200, 6], '2026-09-01' => [999, 99]]);

        $rows = collect($this->actingAs($this->adminWith(['sirsoft-hero_section.banners.read']))
            ->getJson($this->api('/admin/banners?position=home_hero'))
            ->assertOk()
            ->assertJsonStructure(['data' => ['statistics']])
            ->json('data.data'))->keyBy('id');

        $this->assertSame(['impressions' => 1200, 'clicks' => 37, 'ctr' => 3.1], $rows[$busy->id]['metrics'], '기본 30일 — 9월 행은 빠진다');
        $this->assertSame(['impressions' => 0, 'clicks' => 0, 'ctr' => null], $rows[$quiet->id]['metrics']);

        $all = collect($this->actingAs($this->adminWith(['sirsoft-hero_section.banners.read']))
            ->getJson($this->api('/admin/banners?position=home_hero&metrics_period=all'))
            ->json('data.data'))->keyBy('id');
        $this->assertSame(2199, $all[$busy->id]['metrics']['impressions']);

        $range = collect($this->actingAs($this->adminWith(['sirsoft-hero_section.banners.read']))
            ->getJson($this->api('/admin/banners?position=home_hero&metrics_from=2026-11-01&metrics_to=2026-11-01'))
            ->json('data.data'))->keyBy('id');
        $this->assertSame(200, $range[$busy->id]['metrics']['impressions']);

        // 직접 지정 기간도 성과 상한(3,660일)을 넘으면 422 — 수정 화면 성과 API 와 같은 규칙
        $this->actingAs($this->adminWith(['sirsoft-hero_section.banners.read']))
            ->getJson($this->api('/admin/banners?position=home_hero&metrics_from=2010-01-01&metrics_to=2026-11-27'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['metrics_from']);
    }

    /**
     * 성과 카드 — 일 단위, 12개월 월 단위(첫·마지막 달 partial), 합계와 클릭률.
     *
     * @return void 반환값 없음
     *
     * @scenario case=detail
     *
     * @effects metrics_endpoint_day_and_month_with_partial
     */
    public function test_metrics_endpoint_day_and_month(): void
    {
        $banner = Banner::factory()->withImages()->create();
        $this->seedMetrics($banner, ['2026-11-27' => [100, 3], '2026-11-01' => [50, 1], '2026-01-15' => [10, 0]]);
        $admin = $this->adminWith(['sirsoft-hero_section.banners.read']);

        $day = $this->actingAs($admin)->getJson($this->api("/admin/banners/{$banner->id}/metrics?period=30d"))->assertOk()->json('data');
        $this->assertSame(['impressions' => 150, 'clicks' => 4, 'ctr' => 2.7], $day['totals']);
        $this->assertCount(30, $day['points'], '기록 없는 날도 0 으로 채운다');
        $this->assertSame(['ts' => '2026-11-27', 'impressions' => 100, 'clicks' => 3, 'partial' => false], end($day['points']));

        $month = $this->actingAs($admin)->getJson($this->api("/admin/banners/{$banner->id}/metrics?period=12m&unit=month"))->assertOk()->json('data');
        $this->assertSame('month', $month['unit']);
        $this->assertCount(12, $month['points']);
        $this->assertSame('2025-12-01', $month['points'][0]['ts']);
        $this->assertTrue(end($month['points'])['partial'], '이번 달은 오늘까지');
        $this->assertSame(160, $month['totals']['impressions']);

        $this->actingAs($admin)->getJson($this->api("/admin/banners/{$banner->id}/metrics?from=2010-01-01&to=2026-11-27"))->assertStatus(422);
    }

    /**
     * 권한 없는 관리자는 403, 배너를 지우면 성과 행도 함께 지운다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=permission_and_delete
     *
     * @effects metrics_requires_read_and_rows_deleted_with_banner
     */
    public function test_permission_and_rows_deleted_with_banner(): void
    {
        $banner = Banner::factory()->withImages()->create();
        $other = Banner::factory()->withImages()->create(['sort_order' => 1]);
        $this->seedMetrics($banner, ['2026-11-27' => [5, 1]]);
        $this->seedMetrics($other, ['2026-11-27' => [5, 1]]);

        $this->actingAs($this->adminWith([]))->getJson($this->api("/admin/banners/{$banner->id}/metrics"))->assertForbidden();

        $this->actingAs($this->fullAdmin())->deleteJson($this->api("/admin/banners/{$banner->id}"))->assertOk();
        $this->assertSame(0, DB::table('hero_section_banner_metrics_daily')->where('banner_id', $banner->id)->count());

        $this->actingAs($this->fullAdmin())->deleteJson($this->api('/admin/banners/bulk'), ['ids' => [$other->id]])->assertOk();
        $this->assertSame(0, DB::table('hero_section_banner_metrics_daily')->where('banner_id', $other->id)->count());
    }

    /**
     * 데이터까지 지우는 제거는 성과 테이블도 지운다 — 배너를 가리키는 자식이라 배너 테이블보다 먼저.
     *
     * @scenario case=uninstall_tables
     *
     * @effects metrics_table_dropped_before_banners_on_uninstall
     *
     * @return void 반환값 없음
     */
    public function test_metrics_table_is_dropped_before_banners_on_uninstall(): void
    {
        $tables = (new Plugin(['identifier' => 'sirsoft-hero_section', 'vendor' => 'sirsoft', 'version' => '1.0.2']))->getDynamicTables();

        $this->assertContains('hero_section_banner_metrics_daily', $tables);
        $this->assertLessThan(
            array_search('hero_section_banners', $tables, true),
            array_search('hero_section_banner_metrics_daily', $tables, true)
        );
    }
}