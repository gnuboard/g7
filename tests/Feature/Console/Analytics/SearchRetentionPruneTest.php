<?php

namespace Tests\Feature\Console\Analytics;

use App\Enums\Analytics\StatsDimension;
use App\Enums\Analytics\VisitorType;
use App\Models\Analytics\AnalyticsActionName;
use App\Models\Analytics\AnalyticsDimensionStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 검색어 집계 보존일 — 집계 표를 지우는 유일한 예외.
 *
 * 정리 배치는 「집계 표는 지우지 않는다」가 설계입니다. 원장이 사라져도 과거 숫자는 남아야
 * 하기 때문입니다. 검색어 차원만 예외를 두는 까닭은 그 라벨이 방문자가 직접 쳐 넣은 글이어서
 * 전화번호·실명이 그대로 쌓이기 때문입니다.
 *
 * 예외는 기본으로 꺼져 있어야 합니다(0 = 영구) — 업그레이드한 사이트의 과거 통계를 설정
 * 하나로 조용히 날리면 운영자는 사라진 줄도 모릅니다.
 */
class SearchRetentionPruneTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 테스트 준비 — 표준시를 UTC 로 고정.
     *
     * @return void 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'UTC', 'g7_settings.core.general.timezone' => 'UTC']);
    }

    /**
     * 차원 집계 행을 하나 심습니다.
     *
     * @param  string  $dimension  차원 이름
     * @param  string  $label  라벨
     * @param  int  $daysAgo  며칠 전 집계로 만들지
     * @param  bool  $withName  이름 사전 행을 함께 만들지
     * @return AnalyticsDimensionStat 만들어진 행
     */
    private function row(string $dimension, string $label, int $daysAgo, bool $withName = true): AnalyticsDimensionStat
    {
        $nameId = null;

        if ($withName) {
            $nameId = AnalyticsActionName::query()->firstOrCreate(
                ['type' => 'search', 'name_hash' => md5('search|'.$label)],
                ['name' => $label],
            )->id;
        }

        return AnalyticsDimensionStat::factory()->create([
            'date' => Carbon::now('UTC')->subDays($daysAgo)->toDateString(),
            'visitor_type' => VisitorType::Guest->value,
            'dimension' => $dimension,
            'label' => $label,
            'label_hash' => md5($label),
            'action_name_id' => $nameId,
            'visits' => 3,
            'hits' => 7,
        ]);
    }

    /**
     * 검색어 차원 목록이 한 곳에만 있다 — 세 기능이 같은 SSoT 를 읽는다.
     *
     * 노출 금지어·한 건 삭제·집계 보존일이 각자 목록을 들면 차원이 늘 때 한 곳만 고쳐진다.
     * `StatsDimension::searchDimensions()` 가 그 유일한 출처다.
     *
     * @return void 없음
     *
     * @scenario target=stats_hourly, row_age=within, dry_run=false, retention_source=setting
     *
     * @effects search_dimension_list_has_one_source
     */
    public function test_search_dimension_list_has_a_single_source(): void
    {
        $this->assertSame(
            ['site_search', 'search_tab'],
            StatsDimension::searchDimensions(),
            '검색어 차원 목록이 바뀌면 보존일 정리가 함께 따라와야 한다.',
        );

        // 사본이 되살아나면 이 단언이 깨진다 — 서비스가 자기 목록을 들지 않아야 한다.
        foreach ([
            app_path('Services/Analytics/ReportService.php'),
            app_path('Services/Analytics/PruneService.php'),
        ] as $file) {
            $this->assertStringNotContainsString(
                "'site_search', 'search_tab'",
                (string) file_get_contents($file),
                basename($file).' 가 검색어 차원 목록 사본을 들고 있다 — enum 의 searchDimensions() 를 쓸 것.',
            );
        }

        // 한 건 삭제는 검색어 한 차원만 지우므로 이 목록을 읽지 않는다(검색 탭의 라벨은 탭 이름이다).
        $this->assertStringContainsString(
            'StatsDimension::searchDimensions()',
            (string) file_get_contents(app_path('Services/Analytics/PruneService.php')),
            'PruneService.php 가 공통 SSoT 를 읽지 않는다.',
        );
    }

    /**
     * 기본값(0)은 아무것도 지우지 않는다 — 지금까지의 동작 그대로다.
     *
     * @return void 없음
     *
     * @scenario target=stats_hourly, row_age=beyond, dry_run=false, retention_source=setting
     *
     * @effects search_retention_zero_keeps_every_aggregate
     */
    public function test_zero_retention_keeps_every_search_aggregate(): void
    {
        config(['g7_settings.core.analytics.search_retention_days' => 0]);

        $this->row('site_search', '오래된검색어', 400);
        $this->row('search_tab', 'board', 400);

        $this->artisan('analytics:prune')->assertSuccessful();

        $this->assertSame(
            2,
            AnalyticsDimensionStat::query()->count(),
            '보존일이 0 이면 영구 보존이다 — 400일 전 검색어도 남는다',
        );
    }

    /**
     * 보존일을 두면 그 기간 이전의 검색어 집계만 사라진다.
     *
     * @return void 없음
     *
     * @scenario target=stats_hourly, row_age=beyond, dry_run=false, retention_source=setting
     *
     * @effects search_aggregates_beyond_the_search_retention_are_deleted
     */
    public function test_retention_deletes_only_the_old_search_rows(): void
    {
        config(['g7_settings.core.analytics.search_retention_days' => 30]);

        $old = $this->row('site_search', '오래된검색어', 60);
        $fresh = $this->row('site_search', '최근검색어', 5);
        $oldTab = $this->row('search_tab', 'board', 60);

        $this->artisan('analytics:prune')->assertSuccessful();

        $this->assertDatabaseMissing('analytics_dimension_stats', ['id' => $old->id]);
        $this->assertDatabaseMissing('analytics_dimension_stats', ['id' => $oldTab->id]);
        $this->assertDatabaseHas('analytics_dimension_stats', ['id' => $fresh->id]);
    }

    /**
     * 검색어가 아닌 차원은 보존일과 무관하게 남는다.
     *
     * @return void 없음
     *
     * @scenario target=stats_hourly, row_age=beyond, dry_run=false, retention_source=setting
     *
     * @effects search_retention_never_touches_other_dimensions
     */
    public function test_other_dimensions_are_untouched(): void
    {
        config(['g7_settings.core.analytics.search_retention_days' => 30]);

        $page = $this->row('page_url', 'example.test/', 400, withName: false);
        $referrer = $this->row('referrer_host', 'google.com', 400, withName: false);

        $this->artisan('analytics:prune')->assertSuccessful();

        $this->assertDatabaseHas('analytics_dimension_stats', ['id' => $page->id]);
        $this->assertDatabaseHas('analytics_dimension_stats', ['id' => $referrer->id]);
    }

    /**
     * 고아가 된 검색어 사전만 걷히고, 아직 쓰이는 사전은 남는다.
     *
     * @return void 없음
     *
     * @scenario target=stats_hourly, row_age=beyond, dry_run=false, retention_source=setting
     *
     * @effects orphaned_search_dictionary_rows_are_cleaned_up
     */
    public function test_only_orphaned_search_dictionary_rows_are_deleted(): void
    {
        config(['g7_settings.core.analytics.search_retention_days' => 30]);

        $this->row('site_search', '오래된검색어', 60);
        // 같은 검색어가 보존 안쪽에도 있으면 사전은 아직 쓰인다.
        $this->row('site_search', '계속쓰이는검색어', 60);
        $this->row('site_search', '계속쓰이는검색어', 5);

        $this->artisan('analytics:prune')->assertSuccessful();

        $this->assertNull(
            AnalyticsActionName::query()->where('type', 'search')->where('name', '오래된검색어')->first(),
            '가리키는 집계가 모두 사라진 사전은 걷는다',
        );
        $this->assertNotNull(
            AnalyticsActionName::query()->where('type', 'search')->where('name', '계속쓰이는검색어')->first(),
            '보존 안쪽 집계가 가리키는 사전은 남겨야 라벨이 끊기지 않는다',
        );
    }

    /**
     * 검색어가 아닌 종류의 사전은 건드리지 않는다.
     *
     * @return void 없음
     *
     * @scenario target=stats_hourly, row_age=beyond, dry_run=false, retention_source=setting
     *
     * @effects orphaned_search_dictionary_rows_are_cleaned_up
     */
    public function test_non_search_dictionary_types_are_untouched(): void
    {
        config(['g7_settings.core.analytics.search_retention_days' => 30]);

        AnalyticsActionName::query()->create([
            'type' => 'url',
            'name' => 'example.test/orphan',
            'name_hash' => md5('url|example.test/orphan'),
            'created_at' => now(),
        ]);

        $this->artisan('analytics:prune')->assertSuccessful();

        $this->assertNotNull(
            AnalyticsActionName::query()->where('type', 'url')->where('name', 'example.test/orphan')->first(),
            '검색어 보존일은 다른 종류의 사전을 걷지 않는다 — 과거 리포트의 라벨이 끊긴다',
        );
    }

    /**
     * `--dry-run` 은 건수만 세고 지우지 않는다.
     *
     * @return void 없음
     *
     * @scenario target=stats_hourly, row_age=beyond, dry_run=true, retention_source=setting
     *
     * @effects search_retention_dry_run_counts_without_deleting
     */
    public function test_dry_run_counts_without_deleting(): void
    {
        config(['g7_settings.core.analytics.search_retention_days' => 30]);

        $this->row('site_search', '오래된검색어', 60);
        $this->row('search_tab', 'board', 60);
        $this->row('site_search', '최근검색어', 5);

        $this->artisan('analytics:prune', ['--dry-run' => true])
            ->assertSuccessful()
            ->expectsOutputToContain('stats_site_search');

        $this->assertSame(3, AnalyticsDimensionStat::query()->count(), '세기만 하는 실행은 한 행도 지우지 않는다');
    }

    /**
     * `--dry-run` 이 지워질 사전 행 수까지 보인다.
     *
     * 실행은 집계와 고아 사전 두 칸을 보고하는데 미리보기가 집계 한 칸만 보이면, 운영자는 검색어
     * 사전까지 지워지는 것을 모르고 두 출력의 칸이 달라 대조도 못 한다.
     *
     * @return void 없음
     *
     * @scenario target=stats_hourly, row_age=beyond, dry_run=true, retention_source=setting
     *
     * @effects search_retention_dry_run_counts_without_deleting
     */
    public function test_dry_run_also_counts_the_dictionary_rows_it_would_orphan(): void
    {
        config(['g7_settings.core.analytics.search_retention_days' => 30]);

        $this->row('site_search', '오래된검색어', 60);
        $this->row('site_search', '최근검색어', 5);

        $this->artisan('analytics:prune', ['--dry-run' => true])
            ->assertSuccessful()
            ->expectsOutputToContain('search_action_names');

        $this->assertSame(2, AnalyticsActionName::query()->where('type', 'search')->count(), '미리보기는 지우지 않는다');

        // 미리보기가 센 수(1)와 실제 삭제가 같은지 — 실행 뒤 남는 사전은 살아남은 집계가 가리키는 1건뿐이다.
        $this->artisan('analytics:prune')->assertSuccessful();

        $this->assertSame(
            ['최근검색어'],
            AnalyticsActionName::query()->where('type', 'search')->pluck('name')->all(),
            '지워질 집계만 가리키던 사전이 실제로 그 1건이었다',
        );
    }

    /**
     * 보존일이 0 이면 `--dry-run` 출력에 검색어 행이 아예 없다.
     *
     * 늘 「0건」 줄을 보이면 운영자가 설정을 켠 것으로 읽는다.
     *
     * @return void 없음
     *
     * @scenario target=stats_hourly, row_age=within, dry_run=true, retention_source=setting
     *
     * @effects search_retention_dry_run_counts_without_deleting
     */
    public function test_dry_run_omits_search_target_when_retention_is_off(): void
    {
        config(['g7_settings.core.analytics.search_retention_days' => 0]);

        $this->row('site_search', '오래된검색어', 400);

        $this->artisan('analytics:prune', ['--dry-run' => true])
            ->assertSuccessful()
            ->doesntExpectOutputToContain('stats_site_search');
    }
}
