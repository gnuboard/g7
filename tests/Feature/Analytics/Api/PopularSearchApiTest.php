<?php

namespace Tests\Feature\Analytics\Api;

use App\Analytics\AnalyticsClock;
use App\Enums\Analytics\VisitorType;
use App\Models\Analytics\AnalyticsDimensionStat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * 공개 인기검색어 API — 사용자 화면 위젯이 읽는 목록.
 *
 * 로그인 없이 누구나 부릅니다. 그래서 **무엇이 나가지 않는지**가 계약입니다 — 라벨 해시·방문자
 * 유형·결과 없음 건수는 사이트 운영에 쓰는 값이고 바깥에 보낼 이유가 없습니다.
 *
 * 금지어를 적용한 뒤 상위 N 을 자르므로, 금지어가 1위일 때도 위젯이 요청한 개수만큼 채워져야
 * 합니다 — 거르고 자르면 개수가 모자라고, 자르고 거르면 금지어가 보입니다.
 */
class PopularSearchApiTest extends AnalyticsApiTestCase
{
    /**
     * 검색어 집계 행을 하나 심습니다.
     *
     * @param  string  $label  검색어
     * @param  int  $visits  방문 수 (정렬 순서를 정한다)
     * @param  int  $daysAgo  며칠 전 집계로 만들지
     * @param  string  $visitorType  방문자 유형
     * @return AnalyticsDimensionStat 만들어진 행
     */
    private function searchRow(string $label,
        int $visits,
        int $daysAgo = 0,
        string $visitorType = VisitorType::Guest->value, ): AnalyticsDimensionStat
    {
        return AnalyticsDimensionStat::factory()->create([
            'date' => Carbon::parse(AnalyticsClock::today())->subDays($daysAgo)->toDateString(),
            'visitor_type' => $visitorType,
            'dimension' => 'site_search',
            'label' => $label,
            'label_hash' => md5($label),
            'action_name_id' => $this->actionName('search', $label)->id,
            // 방문 수와 검색 횟수를 다른 값으로 심는다 — 둘이 같으면 어느 축으로 세는지 가릴 수 없다.
            'visits' => 1,
            'hits' => $visits,
            'extra' => ['no_result' => 1],
        ]);
    }

    /**
     * 표시를 켭니다 — 기본값이 켜짐이어도 시험은 전제를 명시한다(기본값에 기대는 것은 `test_open_by_default` 하나다).
     *
     * @return void 없음
     */
    private function enablePublicWidget(): void
    {
        config([
            'g7_settings.core.analytics.enabled' => true,
            'g7_settings.core.analytics.site_search_enabled' => true,
            'g7_settings.core.analytics.public_popular_search_enabled' => true,
        ]);
    }

    /**
     * 설치 기본값에서 공개 목록이 열려 있다.
     *
     * 「사용자 화면 인기검색어 표시」의 기본값이 2026-12-05 제품 결정으로 켜짐이 됐다 — 새 사이트와
     * 업데이트를 받는 사이트 모두 설정을 손대지 않아도 홈 상자와 검색창 탭이 보인다. 이 시험이
     * 없으면 기본값이 조용히 꺼짐으로 되돌아가도 아무 검사가 red 가 되지 않는다. 닫히는 조건은
     * 아래 두 시험(수집 끔·통계 끔)이 잰다.
     *
     * @return void 없음
     *
     * @scenario aspect=gate
     *
     * @effects popular_search_is_open_by_default
     */
    public function test_open_by_default(): void
    {
        $this->searchRow('그누보드', 10);

        $this->getJson('/api/analytics/popular-searches')->assertOk();
    }

    /**
     * 운영자가 「사용자 화면 인기검색어 표시」를 끄면 수집이 켜져 있어도 404 다.
     *
     * 기본값이 켜짐이 된 뒤로 「끈 사이트에서 닫히는가」를 재는 시험이 없었다 — 이 게이트가 빠지면
     * 표시를 끈 운영자의 사이트에서도 방문자가 찾은 말이 인증 없이 나간다.
     *
     * @return void 없음
     *
     * @scenario aspect=gate
     *
     * @effects popular_search_closes_when_display_toggle_is_off
     */
    public function test_closed_when_display_toggle_is_off(): void
    {
        $this->enablePublicWidget();
        config(['g7_settings.core.analytics.public_popular_search_enabled' => false]);

        $this->searchRow('그누보드', 10);

        $this->getJson('/api/analytics/popular-searches')->assertStatus(404);
    }

    /**
     * 수집을 끄면 표시를 켜도 404 다.
     *
     * @return void 없음
     *
     * @scenario aspect=gate
     *
     * @effects popular_search_closes_when_collection_or_analytics_is_off
     */
    public function test_closed_when_search_collection_is_off(): void
    {
        $this->enablePublicWidget();
        config(['g7_settings.core.analytics.site_search_enabled' => false]);

        $this->searchRow('그누보드', 10);

        $this->getJson('/api/analytics/popular-searches')->assertStatus(404);
    }

    /**
     * 통계 수집 전체를 끄면 404 다.
     *
     * @return void 없음
     *
     * @scenario aspect=gate
     *
     * @effects popular_search_closes_when_collection_or_analytics_is_off
     */
    public function test_closed_when_analytics_is_off(): void
    {
        $this->enablePublicWidget();
        config(['g7_settings.core.analytics.enabled' => false]);

        $this->getJson('/api/analytics/popular-searches')->assertStatus(404);
    }

    /**
     * 켜면 검색어와 횟수 두 칸만 나간다.
     *
     * @return void 없음
     *
     * @scenario aspect=exposure
     *
     * @effects popular_search_exposes_only_keyword_and_count
     */
    public function test_only_keyword_and_count_are_exposed(): void
    {
        $this->enablePublicWidget();

        $this->searchRow('그누보드', 10);

        $data = $this->getJson('/api/analytics/popular-searches')->assertOk()->json('data');

        $this->assertCount(1, $data);
        $this->assertSame(['keyword', 'count'], array_keys($data[0]), '해시·방문자 유형·결과 없음은 나가지 않는다');
        $this->assertSame('그누보드', $data[0]['keyword']);
        $this->assertSame(10, $data[0]['count']);
    }

    /**
     * 로그인 없이 열린다.
     *
     * @return void 없음
     *
     * @scenario aspect=exposure
     *
     * @effects popular_search_exposes_only_keyword_and_count
     */
    public function test_open_without_authentication(): void
    {
        $this->enablePublicWidget();

        $this->getJson('/api/analytics/popular-searches')->assertOk()->assertJsonPath('data', []);
    }

    /**
     * 많이 찾은 순으로 나간다.
     *
     * @return void 없음
     *
     * @scenario aspect=exposure
     *
     * @effects popular_search_orders_by_search_count
     */
    public function test_ordered_by_search_count(): void
    {
        $this->enablePublicWidget();

        // 세 행의 방문 수는 모두 1 이고 검색 횟수만 다르다. 방문 수로 세면 순위가 갈리지 않는다.
        $this->searchRow('둘째', 20);
        $this->searchRow('첫째', 30);
        $this->searchRow('셋째', 10);

        $data = $this->getJson('/api/analytics/popular-searches')->assertOk()->json('data');

        $this->assertSame(['첫째', '둘째', '셋째'], array_column($data, 'keyword'));
        $this->assertSame([30, 20, 10],
            array_column($data, 'count'),
            'count 는 검색 횟수(hits)다 — 방문 수로 세면 한 사람이 같은 말을 여러 번 쳐도 1 이라 「많이 찾은 말」이 되지 않는다.', );
    }

    /**
     * 기간 셋이 각자의 집계를 읽는다.
     *
     * @return void 없음
     *
     * @scenario aspect=period
     *
     * @effects popular_search_period_presets_read_their_own_range
     */
    public function test_each_period_reads_its_own_range(): void
    {
        $this->enablePublicWidget();

        $this->searchRow('오늘검색어', 5);
        $this->searchRow('지난주검색어', 50, daysAgo: 3);
        $this->searchRow('지난달검색어', 500, daysAgo: 20);

        $this->assertSame(['오늘검색어'],
            $this->getJson('/api/analytics/popular-searches?period=today')->assertOk()->json('data.*.keyword'), );
        $this->assertSame(['지난주검색어', '오늘검색어'],
            $this->getJson('/api/analytics/popular-searches?period=7d')->assertOk()->json('data.*.keyword'), );
        $this->assertSame(['지난달검색어', '지난주검색어', '오늘검색어'],
            $this->getJson('/api/analytics/popular-searches?period=30d')->assertOk()->json('data.*.keyword'), );
    }

    /**
     * 모르는 기간 이름은 422 다 — 공개 경로라 받는 값을 좁게 둔다.
     *
     * @return void 없음
     *
     * @scenario aspect=period
     *
     * @effects popular_search_rejects_an_unsupported_period
     */
    public function test_unsupported_period_is_rejected(): void
    {
        $this->enablePublicWidget();

        $this->getJson('/api/analytics/popular-searches?period=90d')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['period']);
    }

    /**
     * 봇 유형 집계는 세지 않는다.
     *
     * @return void 없음
     *
     * @scenario aspect=visitor_scope
     *
     * @effects popular_search_excludes_bot_rows
     */
    public function test_bot_rows_are_excluded(): void
    {
        $this->enablePublicWidget();

        $this->searchRow('봇검색어', 100, visitorType: VisitorType::Bot->value);
        $this->searchRow('사람검색어', 5);

        $this->assertSame(['사람검색어'],
            $this->getJson('/api/analytics/popular-searches')->assertOk()->json('data.*.keyword'), );
    }

    /**
     * 회원·관리자 유형 집계는 함께 센다.
     *
     * @return void 없음
     *
     * @scenario aspect=visitor_scope
     *
     * @effects popular_search_excludes_bot_rows
     */
    public function test_member_and_admin_rows_are_counted(): void
    {
        $this->enablePublicWidget();

        $this->searchRow('회원검색어', 7, visitorType: VisitorType::Member->value);
        $this->searchRow('관리자검색어', 6, visitorType: VisitorType::Admin->value);

        $this->assertSame(['회원검색어', '관리자검색어'],
            $this->getJson('/api/analytics/popular-searches')->assertOk()->json('data.*.keyword'), );
    }

    /**
     * 개수를 주지 않으면 설정 「대시보드 TOP N」을 쓴다.
     *
     * @return void 없음
     *
     * @scenario aspect=limit
     *
     * @effects popular_search_limit_defaults_to_the_dashboard_top_n
     */
    public function test_limit_defaults_to_the_dashboard_top_n(): void
    {
        $this->enablePublicWidget();
        config(['g7_settings.core.analytics.top_n_dashboard' => 3]);

        foreach (range(1, 6) as $i) {
            $this->searchRow('검색어'.$i, 100 - $i);
        }

        $this->getJson('/api/analytics/popular-searches')->assertOk()->assertJsonCount(3, 'data');
    }

    /**
     * 개수를 직접 줄 수 있고 범위를 벗어나면 422 다.
     *
     * @return void 없음
     *
     * @scenario aspect=limit
     *
     * @effects popular_search_limit_is_bounded
     */
    public function test_limit_is_bounded(): void
    {
        $this->enablePublicWidget();

        foreach (range(1, 4) as $i) {
            $this->searchRow('검색어'.$i, 100 - $i);
        }

        $this->getJson('/api/analytics/popular-searches?limit=2')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/analytics/popular-searches?limit=0')->assertStatus(422);
        $this->getJson('/api/analytics/popular-searches?limit=51')->assertStatus(422);
    }

    /**
     * 노출 금지어가 든 검색어는 빠지고, 빠진 만큼 아래에서 채워진다.
     *
     * @return void 없음
     *
     * @scenario aspect=blocked_words
     *
     * @effects popular_search_fills_the_list_after_removing_blocked_terms
     */
    public function test_blocked_terms_are_removed_and_the_list_is_refilled(): void
    {
        $this->enablePublicWidget();
        config(['g7_settings.core.analytics.search_blocked_words' => ['차단']]);

        // 금지어가 1·2위다 — 거르고 자르면 2개만 남는다.
        $this->searchRow('차단1', 100);
        $this->searchRow('차단2', 90);
        $this->searchRow('허용1', 80);
        $this->searchRow('허용2', 70);
        $this->searchRow('허용3', 60);

        $keywords = $this->getJson('/api/analytics/popular-searches?limit=3')->assertOk()->json('data.*.keyword');

        $this->assertSame(['허용1', '허용2', '허용3'], $keywords, '금지어를 뺀 만큼 더 읽어 요청한 개수를 채운다');
    }

    /**
     * 응답을 캐시한다 — 같은 기간·개수의 두 번째 요청은 집계를 다시 읽지 않는다.
     *
     * @return void 없음
     *
     * @scenario aspect=cache
     *
     * @effects popular_search_response_is_cached_briefly
     */
    public function test_response_is_cached(): void
    {
        $this->enablePublicWidget();

        $this->searchRow('첫검색어', 10);

        $this->getJson('/api/analytics/popular-searches?limit=5')->assertOk()->assertJsonCount(1, 'data');

        // 캐시가 없으면 이 행이 곧바로 보인다.
        $this->searchRow('나중검색어', 100);

        $this->assertSame(['첫검색어'],
            $this->getJson('/api/analytics/popular-searches?limit=5')->assertOk()->json('data.*.keyword'),
            '같은 키의 요청은 캐시된 목록을 그대로 돌려준다', );
    }

    /**
     * 캐시가 60초만 유지되는지 확인합니다.
     *
     * 적중만 재면 TTL 을 하루로 바꿔도 초록으로 남는다 — 공개 위젯이 하루 묵은 목록을 보이게
     * 된다. 그래서 「59초에는 옛 값, 61초에는 새 값」 두 쪽을 함께 잠근다. 59초 쪽이 없으면
     * 새 값이 만료 때문인지 캐시 키의 날짜가 바뀐 탓인지 가릴 수 없다.
     *
     * @scenario aspect=cache
     *
     * @effects popular_search_cache_expires_after_a_minute
     *
     * @return void 없음
     */
    public function test_cache_expires_after_sixty_seconds(): void
    {
        // 자정을 넘기면 캐시 키의 날짜가 바뀌어 축이 흐려진다 — 정오로 고정한다.
        Carbon::setTestNow(Carbon::parse(AnalyticsClock::today())->setTime(12, 0));

        $this->enablePublicWidget();
        $this->searchRow('첫검색어', 10);

        $this->getJson('/api/analytics/popular-searches?limit=5')->assertOk();

        $this->searchRow('나중검색어', 100);

        $this->travel(59)->seconds();
        $this->assertSame(['첫검색어'],
            $this->getJson('/api/analytics/popular-searches?limit=5')->assertOk()->json('data.*.keyword'),
            '59초까지는 캐시된 목록이 그대로 나와야 한다', );

        $this->travel(2)->seconds();
        $this->assertSame(['나중검색어', '첫검색어'],
            $this->getJson('/api/analytics/popular-searches?limit=5')->assertOk()->json('data.*.keyword'),
            '61초가 지나면 캐시가 만료돼 새 집계가 보여야 한다', );

        Carbon::setTestNow();
    }

    /**
     * 분당 60회를 넘긴 요청이 막히는지 확인합니다.
     *
     * 미들웨어 문자열만 단언하면 그 미들웨어가 라우트에서 실제로 동작하는지는 재지 못한다 —
     * 접두사만 맞고 한도가 풀려 있어도 초록이다. 그래서 61번째 요청의 상태를 직접 잰다.
     *
     * @scenario aspect=throttle
     *
     * @effects popular_search_route_throttles_past_sixty_per_minute
     *
     * @return void 없음
     */
    public function test_the_sixty_first_request_in_a_minute_is_rejected(): void
    {
        $this->enablePublicWidget();
        $this->searchRow('첫검색어', 10);

        // 앞선 요청이 남겨 둔 횟수에 걸려 60회 전에 막히지 않게 리미터 저장소를 비운다.
        Cache::flush();

        for ($i = 1; $i <= 60; $i++) {
            $this->getJson('/api/analytics/popular-searches?limit=5')
                ->assertOk();
        }

        $this->getJson('/api/analytics/popular-searches?limit=5')->assertStatus(429);
    }

    /**
     * 요청 수 제한을 자기 접두사로 건다.
     *
     * 공개 경로라 제한이 빠지면 집계 질의가 그대로 열린다. 접두사를 공유하면 다른 공개 API 의
     * 호출이 이 위젯의 몫을 먹는다.
     *
     * @return void 없음
     *
     * @scenario aspect=throttle
     *
     * @effects popular_search_has_its_own_throttle_prefix
     */
    public function test_route_has_its_own_throttle_prefix(): void
    {
        $route = collect(app('router')->getRoutes())
            ->first(fn ($candidate): bool => $candidate->getName() === 'api.public.analytics.popular-searches');

        $this->assertNotNull($route, '라우트가 등록돼 있어야 한다');
        $this->assertContains('throttle:60,1,analytics_popular_search', $route->gatherMiddleware());
    }
}
