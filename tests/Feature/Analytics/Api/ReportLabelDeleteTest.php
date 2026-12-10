<?php

namespace Tests\Feature\Analytics\Api;

use App\Analytics\AnalyticsConfig;
use App\Analytics\UrlNormalizer;
use App\Contracts\Repositories\Analytics\ActionNameRepositoryInterface;
use App\Enums\Analytics\VisitorType;
use App\Models\ActivityLog;
use App\Models\Analytics\AnalyticsAction;
use App\Models\Analytics\AnalyticsActionName;
use App\Models\Analytics\AnalyticsDimensionStat;
use App\Models\Analytics\AnalyticsVisit;
use App\Repositories\Analytics\ActionNameRepository;
use App\Services\Analytics\ReportService;
use Illuminate\Support\Carbon;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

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
     * 검색어를 지워도 같은 글자의 검색 탭 집계는 남는다.
     *
     * 검색 탭 리포트의 라벨은 방문자가 적은 글이 아니라 탭 이름(`all`·`posts`)이다. 두 차원을 라벨
     * 해시로 함께 지우면, 탭 이름과 같은 글자를 검색어로 지울 때 그 탭의 사용 통계까지 사라진다 —
     * 확정된 과거 일자는 다시 만들어지지 않는다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update
     *
     * @effects label_delete_leaves_the_search_tab_dimension
     */
    public function test_delete_leaves_the_search_tab_dimension(): void
    {
        $today = Carbon::now('UTC')->toDateString();

        $this->searchRow('posts', $today);
        $this->searchRow('posts', $today, 'search_tab');

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', ['labels' => ['posts']])
            ->assertOk()
            ->assertJsonPath('data.deleted.rows', 1);

        $this->assertSame(0, AnalyticsDimensionStat::query()->where('dimension', 'site_search')->count());
        $this->assertSame(1,
            AnalyticsDimensionStat::query()->where('dimension', 'search_tab')->where('label', 'posts')->count(),
            '탭 이름과 같은 글자의 검색어를 지웠는데 검색 탭 집계가 함께 지워졌다', );

        $this->actingAs($this->readAdmin())
            ->getJson('/api/admin/analytics/reports/site_search/labels/count?labels[]=posts')
            ->assertOk()
            ->assertJsonPath('data.rows', 0);
    }

    /**
     * 검색 탭 리포트는 라벨 삭제도 건수 조회도 받지 않는다.
     *
     * 그 표의 행은 검색어가 아니라 탭 이름이라 지워도 개인정보는 하나도 사라지지 않고, 탭별 검색
     * 이력만 되돌릴 수 없이 없어진다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update
     *
     * @effects label_delete_is_refused_for_the_search_tab_report
     */
    public function test_search_tab_report_refuses_label_delete(): void
    {
        $this->searchRow('all', Carbon::now('UTC')->toDateString(), 'search_tab');

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/search_tab/labels', ['labels' => ['all']])
            ->assertStatus(422);

        $this->actingAs($this->readAdmin())
            ->getJson('/api/admin/analytics/reports/search_tab/labels/count?labels[]=all')
            ->assertStatus(422);

        $this->assertSame(1, AnalyticsDimensionStat::query()->count(), '거절한 요청은 한 행도 지우지 않는다');
        $this->assertSame(0, ActivityLog::query()->where('action', 'analytics.labels_deleted')->count());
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

    /**
     * 검색 결과 화면 주소의 집계·원장·방문 진입/이탈을 한 벌 심습니다.
     *
     * 검색은 두 길로 쌓인다 — 서버가 남기는 검색 액션과, 검색 결과 화면의 페이지뷰(주소에 검색어가
     * 질의 값으로 실린다). 뒤쪽은 이름 사전의 주소 행과 주소 차원 집계 세 갈래로 남는다.
     *
     * @param  string  $rawUrl  방문자가 연 주소(정규화 전)
     * @param  Carbon  $at  페이지뷰 시각 (UTC)
     * @return array{name: AnalyticsActionName, visit: AnalyticsVisit} 주소 사전 행과 그 방문
     */
    private function searchPageview(string $rawUrl, Carbon $at): array
    {
        $stored = UrlNormalizer::normalize($rawUrl)['name'];
        $name = $this->actionName('url', $stored);
        $date = $at->toDateString();

        foreach (['page_url', 'entry_page', 'exit_page'] as $dimension) {
            AnalyticsDimensionStat::factory()->create([
                'date' => $date,
                'visitor_type' => VisitorType::Guest->value,
                'dimension' => $dimension,
                'label' => $stored,
                'label_hash' => md5($stored),
                'action_name_id' => $name->id,
            ]);
        }

        // 첫 화면(example.test/)을 본 뒤 검색 결과 화면으로 옮겨 거기서 떠난 방문
        $visit = $this->visit(['visit_date' => $date, 'first_action_at' => $at, 'last_action_at' => $at]);
        AnalyticsAction::query()->where('visit_id', $visit->id)->update(['occurred_at' => $at->copy()->subMinute()]);
        AnalyticsAction::factory()->forVisit($visit)->create(['action_name_id' => $name->id, 'occurred_at' => $at]);
        $visit->update(['exit_action_name_id' => $name->id]);

        return ['name' => $name, 'visit' => $visit];
    }

    /**
     * 검색어를 지우면 그 검색어를 질의 값으로 가진 검색 화면 주소도 함께 사라진다.
     *
     * 검색어 집계만 지우면 같은 전화번호·실명이 「페이지」 리포트의 주소와 방문자 상세의 페이지뷰에
     * 그대로 남는다 — 운영자는 지웠다고 믿는데 통계 조회 권한만 있으면 계속 보인다. 주소 차원 집계,
     * 원본 페이지뷰, 방문의 진입·이탈 주소, (전 기간이면) 주소 사전까지 같은 범위로 걷어 낸다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update, period=all
     *
     * @effects label_delete_removes_the_search_result_addresses_carrying_the_term
     */
    public function test_all_period_delete_removes_the_search_result_addresses(): void
    {
        $target = '홍길동 010-1234-5678';
        $now = Carbon::now('UTC');

        $this->searchRow($target, $now->toDateString());
        $hit = $this->searchPageview('https://example.test/search?q='.rawurlencode($target).'&type=posts', $now);
        $old = $this->searchPageview('https://example.test/search?q='.rawurlencode($target), $now->copy()->subDays(10));
        $other = $this->searchPageview('https://example.test/search?q='.rawurlencode('그누보드'), $now);
        $homeId = $this->actionName('url', 'example.test/')->id;

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', ['labels' => [$target]])
            ->assertOk()
            ->assertJsonPath('data.deleted.url_rows', 6)
            ->assertJsonPath('data.deleted.url_actions', 2)
            ->assertJsonPath('data.deleted.url_names', 2);

        foreach ([$hit, $old] as $gone) {
            $this->assertSame(0,
                AnalyticsDimensionStat::query()->where('label', $gone['name']->name)->count(),
                '검색어를 실은 주소가 페이지·진입·이탈 집계에 남았다', );
            $this->assertSame(0,
                AnalyticsAction::query()->where('action_name_id', $gone['name']->id)->count(),
                '검색어를 실은 주소의 페이지뷰가 원장에 남으면 방문자 상세에 보이고 재집계가 되살린다', );
            $this->assertNull(AnalyticsActionName::query()->find($gone['name']->id),
                '전 기간 삭제는 그 주소의 사전 행까지 지운다', );
            $this->assertSame($homeId, (int) $gone['visit']->fresh()->exit_action_name_id,
                '이탈 주소는 남은 페이지뷰 중 마지막으로 옮긴다 — 남기면 재집계가 이탈 페이지 집계를 되살린다', );
        }

        $this->assertSame(3,
            AnalyticsDimensionStat::query()->where('label', $other['name']->name)->count(),
            '다른 검색어의 주소는 건드리지 않는다', );
        $this->assertSame(1, AnalyticsAction::query()->where('action_name_id', $other['name']->id)->count());
        $this->assertSame($other['name']->id, (int) $other['visit']->fresh()->exit_action_name_id);
        $this->assertSame(3,
            AnalyticsAction::query()->where('action_name_id', $homeId)->count(),
            '같은 방문의 다른 페이지뷰는 남는다', );
    }

    /**
     * 기간을 지정한 삭제는 그 기간의 주소 집계·페이지뷰만 지우고 주소 사전은 남긴다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update, period=valid
     *
     * @effects period_scoped_label_delete_keeps_the_addresses_outside_the_range
     */
    public function test_period_scoped_delete_keeps_the_addresses_outside_the_range(): void
    {
        $target = '010-1234-5678';
        $now = Carbon::now('UTC');
        $url = 'https://example.test/search?q='.$target;

        $this->searchRow($target, $now->toDateString());
        $today = $this->searchPageview($url, $now);
        $before = $this->searchPageview($url, $now->copy()->subDays(10));

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', [
                'labels' => [$target],
                'from' => $now->toDateString(),
                'to' => $now->toDateString(),
            ])
            ->assertOk()
            ->assertJsonPath('data.deleted.url_rows', 3)
            ->assertJsonPath('data.deleted.url_actions', 1)
            ->assertJsonPath('data.deleted.url_names', 0);

        $name = $today['name'];
        $this->assertSame(3,
            AnalyticsDimensionStat::query()->where('label', $name->name)->count(),
            '기간 밖의 주소 집계는 남는다', );
        $this->assertSame(0,
            AnalyticsDimensionStat::query()->where('label', $name->name)->where('date', $now->toDateString())->count(),
            '고른 기간의 주소 집계는 지워진다', );
        $this->assertSame(1, AnalyticsAction::query()->where('action_name_id', $name->id)->count(), '기간 밖 페이지뷰는 남는다');
        $this->assertNotNull(AnalyticsActionName::query()->find($name->id), '남은 행이 가리키므로 사전은 지우지 않는다');
        $this->assertSame($name->id, (int) $before['visit']->fresh()->exit_action_name_id, '기간 밖 방문의 이탈 주소는 그대로다');
        $this->assertNotSame($name->id, (int) $today['visit']->fresh()->exit_action_name_id);
    }

    /**
     * 주소에 적힌 모양이 달라도(빈칸의 `+`·`%20`, 16진수 대소문자, 한글 그대로) 같은 검색어면 지운다.
     *
     * @param  string  $rawUrl  방문자가 연 주소
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update, period=all
     *
     * @effects label_delete_matches_the_address_whatever_its_encoding
     */
    #[DataProvider('encodedSearchAddresses')]
    public function test_delete_matches_the_address_whatever_its_encoding(string $rawUrl): void
    {
        $target = '홍 길동';
        $now = Carbon::now('UTC');

        $this->searchRow($target, $now->toDateString());
        $page = $this->searchPageview($rawUrl, $now);

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', ['labels' => [$target]])
            ->assertOk()
            ->assertJsonPath('data.deleted.url_names', 1);

        $this->assertSame(0, AnalyticsDimensionStat::query()->where('action_name_id', $page['name']->id)->count());
        $this->assertSame(0, AnalyticsAction::query()->where('action_name_id', $page['name']->id)->count());
    }

    /**
     * 같은 검색어를 주소에 싣는 여러 모양.
     *
     * @return array<string, array{0: string}> 주소 목록
     */
    public static function encodedSearchAddresses(): array
    {
        return [
            '빈칸이 +' => ['https://example.test/search?q=%ED%99%8D+%EA%B8%B8%EB%8F%99'],
            '빈칸이 %20' => ['https://example.test/search?q=%ED%99%8D%20%EA%B8%B8%EB%8F%99'],
            '16진수 소문자' => ['https://example.test/search?q=%ed%99%8d%20%ea%b8%b8%eb%8f%99'],
            '한글 그대로' => ['https://example.test/search?q=홍 길동'],
            '앞뒤 빈칸' => ['https://example.test/search?q=+%ED%99%8D+%EA%B8%B8%EB%8F%99+'],
            '다른 질의와 함께' => ['https://www.example.test/search?type=posts&q=%ED%99%8D+%EA%B8%B8%EB%8F%99&page=2'],
            '호스트 없는 경로' => ['/search?q=%ED%99%8D+%EA%B8%B8%EB%8F%99'],
        ];
    }

    /**
     * 값이 **통째로 같은** 검색 질의만 지운다 — 부분이 겹치는 남의 검색어와, 검색어가 아닌 질의는 남긴다.
     *
     * 부분 일치로 지우면 「길동」을 지울 때 「홍길동」을 찾은 주소까지 사라지고, 질의 이름을 가리지 않으면
     * 「2」를 지울 때 모든 목록의 2쪽 주소(`?page=2`)가 사라진다. 되돌릴 수 없다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update, period=all
     *
     * @effects label_delete_leaves_addresses_that_only_partly_match
     */
    public function test_delete_leaves_addresses_that_only_partly_match(): void
    {
        $now = Carbon::now('UTC');

        foreach (['길동', '2', 'posts'] as $term) {
            $this->searchRow($term, $now->toDateString());
        }

        $kept = [
            $this->searchPageview('https://example.test/search?q='.rawurlencode('홍길동'), $now),
            $this->searchPageview('https://example.test/search?q='.rawurlencode('길동이'), $now),
            $this->searchPageview('https://example.test/search?q='.rawurlencode('길동 010'), $now),
            $this->searchPageview('https://example.test/board/free?page=2', $now),
            $this->searchPageview('https://example.test/search?q=22&type=posts', $now),
            $this->searchPageview('https://example.test/search/2', $now),
        ];
        $gone = $this->searchPageview('https://example.test/search?q='.rawurlencode('길동').'&page=2', $now);

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', ['labels' => ['길동', '2', 'posts']])
            ->assertOk()
            ->assertJsonPath('data.deleted.url_names', 1);

        $this->assertNull(AnalyticsActionName::query()->find($gone['name']->id));

        foreach ($kept as $page) {
            $this->assertNotNull(AnalyticsActionName::query()->find($page['name']->id), $page['name']->name.' 의 사전 행이 지워졌다');
            $this->assertSame(3,
                AnalyticsDimensionStat::query()->where('label', $page['name']->name)->count(),
                $page['name']->name.' 의 집계가 지워졌다', );
            $this->assertSame(1,
                AnalyticsAction::query()->where('action_name_id', $page['name']->id)->count(),
                $page['name']->name.' 의 페이지뷰가 지워졌다', );
        }
    }

    /**
     * 아무것도 지우지 못한 요청은 활동 로그에 남기지 않는다.
     *
     * 확인 창의 삭제를 연달아 누르면 두 번째 요청은 이미 지워진 검색어를 다시 지우려 한다. 그 요청까지
     * 적으면 감사 기록에 「검색어 삭제」가 한 줄 더 남아, 실제로는 한 번 지운 것이 두 번 지운 것으로 읽힌다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update
     *
     * @effects label_delete_that_removed_nothing_is_not_logged
     */
    public function test_delete_that_removed_nothing_is_not_logged(): void
    {
        $this->searchRow('010-1234-5678', Carbon::now('UTC')->toDateString());
        $admin = $this->updateAdmin();

        foreach ([1, 2] as $attempt) {
            $this->actingAs($admin)
                ->deleteJson('/api/admin/analytics/reports/site_search/labels', ['labels' => ['010-1234-5678']])
                ->assertOk();
        }

        $this->assertSame(1,
            ActivityLog::query()->where('action', 'analytics.labels_deleted')->count(),
            '이미 지워져 한 행도 지우지 못한 두 번째 요청이 감사 기록에 남았다', );
    }

    /**
     * 지운 것이 없어도 금지어를 새로 더했으면 그 변경은 남긴다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update
     *
     * @effects label_delete_that_removed_nothing_is_not_logged
     */
    public function test_delete_that_only_blocked_a_word_is_logged(): void
    {
        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', ['labels' => ['비속어'], 'also_block' => true])
            ->assertOk()
            ->assertJsonPath('data.blocked', 1);

        $this->assertSame(1, ActivityLog::query()->where('action', 'analytics.labels_deleted')->count());
    }

    /**
     * 삭제가 도중에 실패하면 아무것도 지워지지 않는다.
     *
     * 집계 → 원장 → 방문의 진입·이탈 주소 → 사전 순으로 지우는데, 원장까지 지운 뒤 실패하면 다시 눌러도
     * 복구되지 않는다 — 옮길 방문을 찾을 단서(원장)가 이미 없어 진입·이탈 주소가 남고, 재집계가 그 주소를 되살린다.
     * 한 덩어리로 묶여 있어야 실패한 삭제를 그대로 다시 실행할 수 있다.
     *
     * @return void 없음
     *
     * @scenario endpoint=reports, role=update, period=all
     *
     * @effects label_delete_is_all_or_nothing
     */
    public function test_delete_that_fails_midway_removes_nothing(): void
    {
        $target = '010-1234-5678';
        $now = Carbon::now('UTC');

        $this->searchRow($target, $now->toDateString());
        $this->searchAction($target, $now);
        $page = $this->searchPageview('https://example.test/search?q='.$target, $now);

        // 마지막 걸음(주소 사전 정리)에서 저장소가 실패한다
        $this->app->bind(ActionNameRepositoryInterface::class, function () {
            $mock = Mockery::mock(ActionNameRepository::class)->makePartial();
            $mock->shouldReceive('deleteUnreferencedByIds')->andThrow(new RuntimeException('저장소 실패'));

            return $mock;
        });
        $this->app->forgetInstance(ReportService::class);

        $this->actingAs($this->updateAdmin())
            ->deleteJson('/api/admin/analytics/reports/site_search/labels', ['labels' => [$target]])
            ->assertStatus(500);

        $this->assertSame(1, AnalyticsDimensionStat::query()->where('dimension', 'site_search')->count(), '검색어 집계가 지워진 채 남았다');
        $this->assertSame(3, AnalyticsDimensionStat::query()->where('label', $page['name']->name)->count(), '주소 집계가 지워진 채 남았다');
        $this->assertSame(1,
            AnalyticsAction::query()->where('action_name_id', $page['name']->id)->count(),
            '원장이 지워진 채 남았다 — 다시 실행해도 옮길 방문을 찾지 못한다', );
        $this->assertSame(1, AnalyticsAction::query()->where('action_name_id', $this->actionName('search', $target)->id)->count());
        $this->assertSame($page['name']->id, (int) $page['visit']->fresh()->exit_action_name_id);
        $this->assertSame(0, ActivityLog::query()->where('action', 'analytics.labels_deleted')->count());
    }
}
