<?php

namespace Tests\Feature\Analytics\Api;

use App\Analytics\AnalyticsConfig;
use App\Enums\Analytics\VisitorType;
use App\Models\ActivityLog;
use App\Models\Analytics\AnalyticsAction;
use App\Models\Analytics\AnalyticsActionName;
use App\Models\Analytics\AnalyticsDimensionStat;
use Illuminate\Support\Carbon;

/**
 * 검색어 한 건 삭제 — 라벨 단위 삭제가 집계·사전·설정에 닿는 자리.
 *
 * 검색창에 들어온 전화번호·실명은 운영자가 그 한 건만 지울 수 있어야 합니다. 전체 삭제밖에
 * 없으면 운영자는 「통계를 전부 버리든지 개인정보를 남기든지」를 고르게 됩니다.
 *
 * 되돌릴 수 없는 삭제라 권한·범위·감사 기록이 전부 계약입니다 — 기간을 지정한 삭제가 사전까지
 * 지워 버리면 남은 집계 행의 라벨이 끊기고, 그 어긋남은 화면에서 빈 칸으로만 보입니다.
 */
class ReportLabelDeleteTest extends AnalyticsApiTestCase
{
    /**
     * 검색어 집계 행을 하나 심습니다.
     *
     * @param  string  $label  검색어
     * @param  string  $date  일자 (Y-m-d)
     * @param  string  $dimension  차원 이름
     * @return AnalyticsDimensionStat 만들어진 행
     */
    private function searchRow(string $label, string $date, string $dimension = 'site_search'): AnalyticsDimensionStat
    {
        return AnalyticsDimensionStat::factory()->create([
            'date' => $date,
            'visitor_type' => VisitorType::Guest->value,
            'dimension' => $dimension,
            'label' => $label,
            'label_hash' => md5($label),
            'action_name_id' => $this->actionName('search', $label)->id,
            'visits' => 3,
            'hits' => 7,
        ]);
    }

    /**
     * 그 검색어의 원장(검색 액션) 행을 하나 심습니다.
     *
     * 집계만 심으면 「재집계가 되살린다」 축을 잴 수 없다 — 재집계의 원천은 원장이다.
     *
     * @param  string  $label  검색어
     * @param  Carbon  $at  검색 시각 (UTC)
     * @return AnalyticsAction 만들어진 원장 행
     */
    private function searchAction(string $label, Carbon $at): AnalyticsAction
    {
        $visit = $this->visit(['visit_date' => $at->toDateString(), 'first_action_at' => $at, 'last_action_at' => $at]);

        return AnalyticsAction::factory()
            ->forVisit($visit)
            ->siteSearch()
            ->create([
                'action_name_id' => $this->actionName('search', $label)->id,
                'occurred_at' => $at,
            ]);
    }

    /**
     * 전 기간 삭제는 집계뿐 아니라 **원장까지** 지운다.
     *
     * 집계만 지우면 같은 기간을 다시 집계할 때 그 검색어가 원장에서 되살아난다(2026-12-01 실측:
     * 지운 뒤 집계 4건 → 재집계 뒤 5건). 운영자가 지우는 이유는 검색창에 들어온 전화번호·실명을
     * 없애는 것이고 확인 창도 「되돌릴 수 없습니다」로 알리므로, 되살아날 원본까지 걷어 낸다
     * (제품 결정 2026-12-01).
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update, period=all
     *
     * @effects label_delete_removes_the_raw_actions_so_rearchive_cannot_restore
     */
    public function test_all_period_delete_removes_the_raw_actions(): void
    {
        $target = '010-1234-5678';
        $other = '그누보드';

        $this->searchRow($target, Carbon::now('UTC')->toDateString());
        $this->searchAction($target, Carbon::now('UTC')->subDays(10));
        $this->searchAction($target, Carbon::now('UTC'));
        $this->searchAction($other, Carbon::now('UTC'));

        $targetNameId = $this->actionName('search', $target)->id;
        $otherNameId = $this->actionName('search', $other)->id;

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', ['labels' => [$target]])
            ->assertOk()
            ->assertJsonPath('data.deleted.actions', 2);

        $this->assertSame(0,
            AnalyticsAction::query()->where('action_name_id', $targetNameId)->count(),
            '지운 검색어의 원장이 남으면 재집계가 그 검색어를 되살린다', );
        $this->assertSame(1,
            AnalyticsAction::query()->where('action_name_id', $otherNameId)->count(),
            '다른 검색어의 원장은 건드리지 않는다', );
    }

    /**
     * 기간을 지정한 삭제는 **그 기간의 원장만** 지운다.
     *
     * 범위를 넘겨 지우면 운영자가 「보던 기간만」을 골랐는데 전 기간 기록이 사라진다 —
     * 되돌릴 수 없으므로 집계와 원장의 범위가 같아야 한다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update, period=valid
     *
     * @effects period_scoped_label_delete_keeps_the_raw_actions_outside_the_range
     */
    public function test_period_scoped_delete_keeps_the_raw_actions_outside_the_range(): void
    {
        $target = '010-1234-5678';
        $today = Carbon::now('UTC');

        $this->searchAction($target, $today->copy()->subDays(10));
        $this->searchAction($target, $today);

        $nameId = $this->actionName('search', $target)->id;

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', [
                'labels' => [$target],
                'from' => $today->toDateString(),
                'to' => $today->toDateString(),
            ])
            ->assertOk()
            ->assertJsonPath('data.deleted.actions', 1);

        $this->assertSame(1,
            AnalyticsAction::query()->where('action_name_id', $nameId)->count(),
            '기간 밖 원장은 남아야 한다 — 범위를 넘겨 지우면 되돌릴 수 없다', );
    }

    /**
     * 설정 권한이 없으면 지울 수 없다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=read
     *
     * @effects label_delete_requires_the_update_permission
     */
    public function test_read_permission_cannot_delete_labels(): void
    {
        $this->searchRow('010-1234-5678', Carbon::now('UTC')->toDateString());

        $this->actingAs($this->readAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', ['labels' => ['010-1234-5678']])
            ->assertStatus(403);

        $this->assertSame(1, AnalyticsDimensionStat::query()->count(), '막힌 요청은 한 행도 지우지 않는다');
    }

    /**
     * 전 기간 삭제는 집계와 이름 사전을 함께 지운다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update
     *
     * @effects all_period_label_delete_removes_stats_and_dictionary
     */
    public function test_all_period_delete_removes_stats_and_dictionary(): void
    {
        $this->searchRow('010-1234-5678', Carbon::now('UTC')->subDays(10)->toDateString());
        $this->searchRow('010-1234-5678', Carbon::now('UTC')->toDateString());
        $this->searchRow('그누보드', Carbon::now('UTC')->toDateString());

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', ['labels' => ['010-1234-5678']])
            ->assertOk()
            ->assertJsonPath('data.deleted.rows', 2)
            ->assertJsonPath('data.deleted.names', 1);

        $this->assertSame(0,
            AnalyticsDimensionStat::query()->where('label', '010-1234-5678')->count(),
            '그 검색어의 집계는 전 기간에서 사라진다', );
        $this->assertSame(1,
            AnalyticsDimensionStat::query()->where('label', '그누보드')->count(),
            '다른 검색어는 건드리지 않는다', );
        $this->assertNull(AnalyticsActionName::query()->where('type', 'search')->where('name', '010-1234-5678')->first(),
            '가리키는 집계가 없어진 사전 행은 함께 지운다', );
        $this->assertNotNull(AnalyticsActionName::query()->where('type', 'search')->where('name', '그누보드')->first(),
            '다른 검색어의 사전은 남는다', );
    }

    /**
     * 기간을 지정한 삭제는 그 기간의 집계만 지우고 사전은 남긴다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update, period=valid
     *
     * @effects period_scoped_label_delete_keeps_the_dictionary
     */
    public function test_period_scoped_delete_keeps_the_dictionary(): void
    {
        $old = Carbon::now('UTC')->subDays(10)->toDateString();
        $today = Carbon::now('UTC')->toDateString();

        $this->searchRow('010-1234-5678', $old);
        $this->searchRow('010-1234-5678', $today);

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', [
                'labels' => ['010-1234-5678'],
                'from' => $today,
                'to' => $today,
            ])
            ->assertOk()
            ->assertJsonPath('data.deleted.rows', 1)
            ->assertJsonPath('data.deleted.names', 0);

        $this->assertSame(1,
            AnalyticsDimensionStat::query()->where('label', '010-1234-5678')->count(),
            '기간 밖의 집계는 남는다', );
        $this->assertNotNull(AnalyticsActionName::query()->where('type', 'search')->where('name', '010-1234-5678')->first(),
            '남은 집계 행이 가리키므로 사전은 지우지 않는다', );
    }

    /**
     * 기간을 한쪽만 보낸 삭제가 전 기간을 지우지 않는다.
     *
     * 두 끝을 `&&` 로 묶어 걸면 한쪽만 온 요청에서 날짜 조건이 통째로 빠져, 운영자가 「그날 이후만」을
     * 고른 삭제가 그 검색어의 **전 기간 파기**가 된다. 되돌릴 수 없으므로 끝마다 따로 건다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update, period=valid
     *
     * @effects period_scoped_label_delete_keeps_the_dictionary
     */
    public function test_one_sided_period_does_not_delete_the_whole_history(): void
    {
        $old = Carbon::now('UTC')->subDays(10)->toDateString();
        $today = Carbon::now('UTC')->toDateString();

        $this->searchRow('010-1234-5678', $old);
        $this->searchRow('010-1234-5678', $today);

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', [
                'labels' => ['010-1234-5678'],
                'from' => $today,
            ])
            ->assertOk()
            ->assertJsonPath('data.deleted.rows', 1);

        $this->assertSame(1,
            AnalyticsDimensionStat::query()->where('label', '010-1234-5678')->where('date', $old)->count(),
            '시작일만 보낸 요청은 그 앞의 집계를 건드리지 않는다', );
        $this->assertSame(0,
            AnalyticsDimensionStat::query()->where('label', '010-1234-5678')->where('date', $today)->count(),
            '시작일 이후는 지워진다', );
    }

    /**
     * 종료일만 보낸 삭제도 그 뒤의 집계를 남긴다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update, period=valid
     *
     * @effects period_scoped_label_delete_keeps_the_dictionary
     */
    public function test_end_only_period_keeps_the_newer_rows(): void
    {
        $old = Carbon::now('UTC')->subDays(10)->toDateString();
        $today = Carbon::now('UTC')->toDateString();

        $this->searchRow('010-1234-5678', $old);
        $this->searchRow('010-1234-5678', $today);

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', [
                'labels' => ['010-1234-5678'],
                'to' => $old,
            ])
            ->assertOk()
            ->assertJsonPath('data.deleted.rows', 1);

        $this->assertSame(1,
            AnalyticsDimensionStat::query()->where('label', '010-1234-5678')->where('date', $today)->count(),
            '종료일 뒤의 집계는 남는다', );
    }

    /**
     * 검색 탭 차원도 같은 요청으로 지워진다 — 검색어와 한 쌍이다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update
     *
     * @effects label_delete_covers_both_search_dimensions
     */
    public function test_delete_covers_the_search_tab_dimension(): void
    {
        $today = Carbon::now('UTC')->toDateString();

        $this->searchRow('board', $today);
        $this->searchRow('board', $today, 'search_tab');

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/search_tab/labels', ['labels' => ['board']])
            ->assertOk()
            ->assertJsonPath('data.deleted.rows', 2);

        $this->assertSame(0, AnalyticsDimensionStat::query()->count(), '검색어·검색 탭 두 차원을 함께 지운다');
    }

    /**
     * `also_block` 은 지운 단어를 노출 금지어 설정에 더한다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update
     *
     * @effects also_block_adds_the_word_to_the_blocked_list
     */
    public function test_also_block_writes_the_word_into_the_settings(): void
    {
        $this->searchRow('비속어', Carbon::now('UTC')->toDateString());

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', [
                'labels' => ['비속어'],
                'also_block' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.blocked', 1);

        $this->assertContains('비속어',
            AnalyticsConfig::fromSettings()->searchBlockedWords,
            '체크를 켜면 같은 요청이 금지어 목록에 그 단어를 더한다', );
    }

    /**
     * 끄고 지우면 금지어 목록은 그대로다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update
     *
     * @effects label_delete_without_also_block_leaves_settings_untouched
     */
    public function test_delete_without_also_block_leaves_the_settings(): void
    {
        $this->searchRow('비속어', Carbon::now('UTC')->toDateString());

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', ['labels' => ['비속어']])
            ->assertOk()
            ->assertJsonPath('data.blocked', 0);

        $this->assertSame([], AnalyticsConfig::fromSettings()->searchBlockedWords);
    }

    /**
     * 라우트가 `reports/{report}` 에 먹히지 않는다.
     *
     * 뒤에 등록하면 `{report}` 가 `labels` 를 먹어 「알 수 없는 리포트」 404 가 된다 — 그때도
     * 화면에는 실패 토스트만 뜨므로 순서를 테스트가 잠근다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update
     *
     * @effects label_delete_route_is_not_swallowed_by_the_report_route
     */
    public function test_route_is_not_swallowed_by_the_report_route(): void
    {
        $this->searchRow('그누보드', Carbon::now('UTC')->toDateString());

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', ['labels' => ['그누보드']])
            ->assertOk()
            ->assertJsonPath('data.report', 'site_search');
    }

    /**
     * 검색어가 아닌 리포트는 라벨 삭제를 받지 않는다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update
     *
     * @effects label_delete_is_refused_for_non_search_reports
     */
    public function test_non_search_report_refuses_label_delete(): void
    {
        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/page_url/labels', ['labels' => ['example.test/']])
            ->assertStatus(422);
    }

    /**
     * 모르는 리포트 이름은 404 다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update
     *
     * @effects label_delete_rejects_an_unknown_report
     */
    public function test_unknown_report_is_rejected(): void
    {
        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/nope/labels', ['labels' => ['x']])
            ->assertStatus(404);
    }

    /**
     * 한 번에 50개를 넘기면 422 다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update
     *
     * @effects label_delete_caps_the_batch_size
     */
    public function test_more_than_fifty_labels_is_rejected(): void
    {
        $labels = array_map(static fn (int $i): string => 'word'.$i, range(1, 51));

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', ['labels' => $labels])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['labels']);
    }

    /**
     * 빈 목록은 422 다 — 아무것도 지우지 않는 삭제 요청은 실수다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update
     *
     * @effects label_delete_requires_at_least_one_label
     */
    public function test_empty_label_list_is_rejected(): void
    {
        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', ['labels' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['labels']);
    }

    /**
     * 삭제는 활동 로그에 남고, 지운 검색어 자체는 로그에 싣지 않는다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update
     *
     * @effects label_delete_is_recorded_in_the_activity_log_without_the_term
     */
    public function test_delete_is_recorded_in_the_activity_log(): void
    {
        $this->searchRow('010-1234-5678', Carbon::now('UTC')->toDateString());

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', ['labels' => ['010-1234-5678']])
            ->assertOk();

        $log = ActivityLog::query()->where('action', 'analytics.labels_deleted')->first();

        $this->assertNotNull($log, '되돌릴 수 없는 삭제는 감사 기록에 남는다');
        $this->assertStringNotContainsString('010-1234-5678',
            json_encode($log->properties, JSON_UNESCAPED_UNICODE) ?: '',
            '지우려던 검색어를 감사 기록에 다시 적으면 지운 뜻이 없어진다', );
    }

    /**
     * 삭제 전 「지워질 집계 행 수」는 읽기 권한으로 셀 수 있고 아무것도 지우지 않는다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=read
     *
     * @effects label_delete_preview_counts_rows_without_deleting
     */
    public function test_count_endpoint_counts_without_deleting(): void
    {
        $this->searchRow('010-1234-5678', Carbon::now('UTC')->subDays(10)->toDateString());
        $this->searchRow('010-1234-5678', Carbon::now('UTC')->toDateString());

        $this->actingAs($this->readAdmin())
            ->getJson('/api/admin/analytics/reports/site_search/labels/count?labels[]=010-1234-5678')
            ->assertOk()
            ->assertJsonPath('data.rows', 2);

        $this->assertSame(2, AnalyticsDimensionStat::query()->count(), '세기만 하는 요청은 지우지 않는다');
    }

    /**
     * 건수 조회도 기간을 좁히면 그 기간만 센다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=read, period=valid
     *
     * @effects label_delete_preview_respects_the_period
     */
    public function test_count_endpoint_respects_the_period(): void
    {
        $today = Carbon::now('UTC')->toDateString();

        $this->searchRow('010-1234-5678', Carbon::now('UTC')->subDays(10)->toDateString());
        $this->searchRow('010-1234-5678', $today);

        $this->actingAs($this->readAdmin())
            ->getJson('/api/admin/analytics/reports/site_search/labels/count?labels[]=010-1234-5678&from='.$today.'&to='.$today)
            ->assertOk()
            ->assertJsonPath('data.rows', 1);
    }
}
