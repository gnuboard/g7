<?php

namespace Tests\Feature\Analytics\Api;

use App\Enums\Analytics\StatsDimension;
use App\Enums\Analytics\VisitorType;
use App\Extension\HookManager;
use App\Models\Analytics\AnalyticsDimensionStat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Analytics\SearchBlockedWordsTest;

/**
 * 검색어 노출 금지어 — 관리자 표에서 거르는 쪽.
 *
 * 수집 차단만으로는 반쪽입니다. 운영자가 금지어를 넣는 까닭이 바로 설정을 켠 시점 **이전에**
 * 쌓인 그 검색어이므로, 이미 있는 집계가 관리자 표에서 빠져야 합니다.
 *
 * 거른 뒤 자르는 보정이 없으면 쪽나누기가 흔들립니다 — 한 쪽 분량을 읽어 그중 금지어를 빼면
 * 쪽이 모자라게 되고, 운영자에게는 「2쪽이 비었다」로 보입니다.
 *
 * 수집 차단과 판정식 자체는 {@see SearchBlockedWordsTest} 가 잠급니다.
 */
class SearchBlockedWordsReportTest extends AnalyticsApiTestCase
{
    /**
     * 검색어 집계 행을 하나 심습니다.
     *
     * @param  string  $label  검색어
     * @param  int  $hits  조회 수 (정렬 순서를 정한다)
     * @return AnalyticsDimensionStat 만들어진 행
     */
    private function searchRow(string $label, int $hits): AnalyticsDimensionStat
    {
        return AnalyticsDimensionStat::factory()->create([
            'date' => Carbon::now('UTC')->toDateString(),
            'visitor_type' => VisitorType::Guest->value,
            'dimension' => 'site_search',
            'label' => $label,
            'label_hash' => md5($label),
            'action_name_id' => $this->actionName('search', $label)->id,
            'visits' => $hits,
            'hits' => $hits,
        ]);
    }

    /**
     * 깊은 쪽을 재려고 검색어 집계를 한꺼번에 심습니다.
     *
     * 천장·창 이어 읽기 축은 수천 행이 있어야 드러납니다. 행마다 팩토리를 돌리면 개발 PC 가
     * 느려지므로 한 번의 적재로 넣고, 사전 행은 만들지 않습니다(`action_name_id` 는 nullable
     * 이고 검색어 리포트는 라벨 원값으로 그립니다).
     *
     * @param  int  $count  심을 행 수
     * @param  int  $blockedEvery  이 간격마다 금지어가 든 라벨을 섞는다 (0 이면 섞지 않는다)
     * @return array{allowed: list<string>, blocked: list<string>} 심은 라벨 (조회 순서와 같다)
     */
    private function seedSearchRows(int $count, int $blockedEvery = 0): array
    {
        $date = Carbon::now('UTC')->toDateString();
        $now = Carbon::now('UTC')->toDateTimeString();

        $rows = [];
        $allowed = [];
        $blocked = [];

        for ($i = 1; $i <= $count; $i++) {
            $isBlocked = $blockedEvery > 0 && $i % $blockedEvery === 0;
            // 조회 순서를 결정적으로 만든다 — `hits` 내림차순이고 같으면 `label_hash` 순이다.
            $label = ($isBlocked ? '차단' : '허용').str_pad((string) $i, 5, '0', STR_PAD_LEFT);

            $isBlocked ? $blocked[] = $label : $allowed[] = $label;

            $rows[] = [
                'date' => $date,
                'visitor_type' => VisitorType::Guest->value,
                'dimension' => 'site_search',
                'label' => $label,
                'label_hash' => md5($label),
                'action_name_id' => null,
                'visits' => $count - $i + 1,
                'hits' => $count - $i + 1,
                'entries' => 0,
                'exits' => 0,
                'bounces' => 0,
                'total_time_seconds' => 0,
                'extra' => null,
                'archived_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table((new AnalyticsDimensionStat)->getTable())->insert($chunk);
        }

        return ['allowed' => $allowed, 'blocked' => $blocked];
    }

    /**
     * 금지어를 쓰는 사이트에서 깊은 쪽이 비지 않고 「끝」을 거짓으로 말하지 않는다.
     *
     * 운영자가 환경설정 › 방문자 통계 › 수집에 노출 금지어를 넣은 사이트에서는, 관리자
     * 「사이트 검색어」 표가 쪽 번호를 **거른 뒤** 순서로 세려고 집계 순서를 앞에서부터 읽는다.
     * 종전에는 그 읽기에 천장(3000행)이 있어서, 천장보다 깊은 쪽은 거른 행이 쪽을 채울 만큼
     * 모이지 않아 **빈 쪽**이 되고 `has_more` 마저 false 로 뒤집혔다 — 집계에 더 있는데도
     * 운영자에게는 「여기서 끝」으로 보였고, 오류도 경고도 남지 않았다.
     *
     * 창 이어 읽기로 바꾼 뒤를 잰다. 천장을 되살리면 이 쪽은 빈 쪽이 되어 red 가 된다.
     *
     * @scenario endpoint=reports, role=read
     *
     * @effects blocked_term_listing_reaches_pages_past_the_old_cap
     *
     * @return void 없음
     */
    public function test_blocked_term_listing_reaches_pages_past_the_old_cap(): void
    {
        config(['g7_settings.core.analytics.search_blocked_words' => ['차단']]);

        // 옛 천장은 3000행이었다. 그보다 깊은 쪽을 보려면 거른 뒤 행이 3000 을 넘어야 한다.
        $seeded = $this->seedSearchRows(3400, 50);
        $allowed = $seeded['allowed'];

        $perPage = 25;
        // 옛 천장이 읽던 3000행 **뒤**의 쪽이어야 결함이 드러난다.
        $page = 122;
        $offset = ($page - 1) * $perPage;

        // 모집단이 얕으면 이 시험은 아무것도 재지 않는다.
        $this->assertGreaterThan(3000,
            count($allowed),
            '거른 뒤 행이 옛 천장을 넘어야 그 뒤 쪽을 볼 수 있다', );
        $this->assertGreaterThan($offset + $perPage, count($allowed), '그 쪽이 모집단 안이어야 한다');

        $response = $this->actingAs($this->readAdmin())
            ->getJson("/api/admin/analytics/reports/site_search?preset=today&page={$page}&per_page={$perPage}");

        $response->assertOk();

        $labels = $response->json('data.data.*.label');

        $this->assertSame(array_slice($allowed, $offset, $perPage),
            $labels,
            '옛 천장보다 깊은 쪽이 빈 쪽이 되거나 다른 행을 보인다', );
        $this->assertTrue($response->json('data.pagination.has_more'),
            '뒤에 행이 더 있는데 「여기서 끝」이라고 답했다', );

        // 금지어는 그 깊이에서도 빠진다.
        foreach ($labels as $label) {
            $this->assertStringStartsNotWith('차단', $label);
        }
    }

    /**
     * 창 이어 읽기가 여러 창을 돈다 — 창 하나로 끝나는 픽스처는 산술을 재지 않는다.
     *
     * 끊어 읽기는 `offset` 을 창 크기만큼 더하며 돈다. 픽스처가 한 창(1000행)에 들어가면
     * `do/while` 이 한 바퀴만 돌아 그 더하기와 종료 조건이 한 번도 쓰이지 않는다 — 창을 넘길
     * 때 행이 빠지거나 두 번 실리는 결함이 초록으로 지나간다. 내려받기로 여러 창을 돌게 해
     * 전량이 중복 없이 한 번씩 실리는지 본다.
     *
     * @scenario endpoint=reports, role=read, format=csv
     *
     * @effects blocked_term_download_crosses_multiple_read_windows
     *
     * @return void 없음
     */
    public function test_blocked_term_download_crosses_multiple_read_windows(): void
    {
        config(['g7_settings.core.analytics.search_blocked_words' => ['차단']]);

        $seeded = $this->seedSearchRows(3400, 50);

        // 모집단이 한 창에 들어가면 이 시험은 아무것도 재지 않는다.
        $this->assertGreaterThan(1000,
            count($seeded['allowed']) + count($seeded['blocked']),
            '한 창을 넘어야 창을 이어 읽는다', );

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($this->readAdmin())
            ->get('/api/admin/analytics/reports/site_search?preset=today&format=csv');

        $response->assertOk();
        $body = $response->streamedContent();

        $windows = array_values(array_filter(DB::getQueryLog(),
            fn (array $entry): bool => str_contains(strtolower((string) $entry['query']), 'sum(visits)'), ));

        DB::disableQueryLog();

        // 3400행이면 창(1000)으로 네 바퀴 + 마지막 짧은 창이다.
        $this->assertGreaterThan(1,
            count($windows),
            '창이 한 번만 열렸다 — offset 더하기와 종료 조건을 재지 못한다', );

        // 전량이 중복 없이 한 번씩 실린다 — 창 경계에서 빠지거나 겹치면 수가 어긋난다.
        $lines = preg_split('~\r\n|\r|\n~', trim($body)) ?: [];
        $this->assertCount(count($seeded['allowed']) + 1,
            $lines,
            '머리줄 + 허용 라벨 전건이어야 한다 (창 경계에서 빠지거나 겹쳤다)', );

        foreach ([0, 1, 999, 1000, 1001, count($seeded['allowed']) - 1] as $index) {
            $this->assertStringContainsString($seeded['allowed'][$index],
                $body,
                '창 경계 앞뒤 라벨이 파일에 없다', );
        }
    }

    /**
     * 금지어를 쓰지 않는 사이트의 내려받기도 집계 순서를 한 번만 훑는다.
     *
     * 내려받기는 금지어 유무와 무관하게 기간 전체를 담는다. 종전에는 금지어가 **없는** 사이트만
     * 쪽 갈래로 떨어져, 같은 파일을 만들려고 한 쪽(100행)씩 끝까지 다시 읽었다 — 왕복 수가 쪽
     * 수만큼 늘고 뒤쪽은 깊은 `OFFSET` 이라 읽는 양이 쪽 수의 제곱으로 커졌다. 검색어 3만 건에서
     * 금지어를 쓰지 않는 사이트가 57.0초, 쓰는 사이트가 10.2초로 거꾸로였다.
     *
     * 창 크기(1000)보다 많고 쪽 크기(100)보다 훨씬 많은 행을 심어, 질의 수가 쪽 수가 아니라
     * 창 수에 맞는지로 잰다. 쪽 갈래로 되돌리면 질의가 창 수보다 여러 배가 되어 red 가 된다.
     *
     * @scenario endpoint=reports, role=read, format=csv
     *
     * @effects download_reads_once_even_without_blocked_terms
     *
     * @return void 없음
     */
    public function test_download_reads_the_stats_table_once_without_blocked_terms(): void
    {
        config(['g7_settings.core.analytics.search_blocked_words' => []]);

        $total = 2500;
        $this->seedSearchRows($total);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($this->readAdmin())
            ->get('/api/admin/analytics/reports/site_search?preset=today&format=csv');

        $response->assertOk();
        $body = $response->streamedContent();

        $listQueries = array_values(array_filter(DB::getQueryLog(),
            fn (array $entry): bool => str_contains(strtolower((string) $entry['query']), 'sum(visits)'), ));

        DB::disableQueryLog();

        $this->assertNotSame([], $listQueries, '목록 질의가 한 번도 돌지 않았다 — 재는 대상이 사라졌다');

        // 창(1000)으로 2500행이면 세 바퀴 + 마지막 짧은 창이다. 쪽(100)으로 돌면 25회를 넘는다.
        $windows = (int) ceil($total / 1000) + 1;

        $this->assertLessThanOrEqual($windows,
            count($listQueries),
            '목록 질의가 '.count($listQueries).'회 돌았다 — 창 수('.$windows.')를 넘으면 쪽마다 '
            .'다시 읽는 갈래로 떨어진 것이고, 뒤쪽은 깊은 OFFSET 이라 읽는 양이 쪽 수의 제곱으로 커진다', );

        // 전량이 한 번씩 실린다 — 한 번만 훑어도 빠지지 않는다.
        $lines = preg_split('~\r\n|\r|\n~', trim($body)) ?: [];
        $this->assertCount($total + 1, $lines, '머리줄 + 전건이어야 한다');
    }

    /**
     * 검색어 걸러내기 판정은 금지어가 적용되는 자리에서만 돈다.
     *
     * 내려받기 갈래는 내부 검색어만이 아니라 내려받기를 쓰는 리포트 **6종 전부**가 탑니다. 그
     * 갈래에서 행마다 판정을 부르면 판정 안의 필터 훅(`core.analytics.filter_search_keyword`)이
     * 함께 발화해, 검색어용으로 그 훅을 구독한 확장이 다운로드·외부링크·전환 리포트의 내려받기
     * 행까지 조용히 걷어냅니다. 운영자에게는 받은 파일에서 행이 빠진 것으로만 보이고 오류는
     * 남지 않습니다. 공개 문서도 이 훅을 「수집·관리자 표·공개 인기검색어」 세 곳으로 적습니다.
     *
     * 모집단은 손으로 적지 않습니다 — {@see StatsDimension} 의 차원 전량을 열거에서 파생해, 금지어
     * 목록이 **빈 채로** 그 각각을 내려받습니다. 종전에는 두 차원만 배열 리터럴로 적어 두어, 나머지
     * 스물여덟 차원 중 어느 갈래가 행마다 판정을 부르게 되돌려도 초록으로 지나갔습니다 — 주석은
     * 「손으로 적지 않습니다」라고 적었는데 코드가 그 반대였습니다.
     *
     * 양성 대조를 함께 두어, 훅이 애초에 붙지 않아 0 이 나오는 경우에는 이 시험이 먼저 red 가
     * 되게 합니다.
     *
     * @scenario endpoint=reports, role=read, format=csv
     *
     * @effects search_keyword_hook_fires_only_where_blocked_words_apply
     *
     * @return void 없음
     */
    public function test_search_keyword_hook_fires_only_where_blocked_words_apply(): void
    {
        $date = Carbon::now('UTC')->toDateString();
        $now = Carbon::now('UTC')->toDateTimeString();

        // **모든 차원에** 행을 둔다 — 행이 없으면 훅이 0 회인 것이 당연해져 그 차원의 단언이 빈다.
        // 종전에는 `download` 한 차원만 손으로 심어, 아래 반복이 서른 차원을 돌면서도 실제로
        // 재는 것은 두 차원뿐이었다(이 파일 자신이 그 처방을 적고도 한 자리에만
        // 적용했다). 모집단은 차원 열거에서 파생하므로 차원이 하나 늘면 그 행도 함께 생긴다.
        $seeded = [];

        // `searchDimensions` 는 **문자열 배열**을 돌려준다 — 케이스로 비교하면 아무것도 걸러지지
        // 않아 검색어 차원까지 심는다(앞선 검증에서 그 자리를 red 로 잡았다).
        foreach (StatsDimension::cases() as $dimension) {
            if ($dimension === StatsDimension::SiteSearch) {
                continue; // 내부 검색어 차원만 아래 `seedSearchRows` 가 심는다(허용·차단 섞어서).
            }

            $label = $dimension->value.'-sample';

            // 방문자 유형을 **두 벌** 심는다 — 리포트는 차원에 따라 읽는 유형이 다르고
            // (`ReportService::defaultTypes`: 봇 차원은 `bot`, 나머지는 guest·member·admin)
            // 일반 유형만 심으면 `bot_name`·`bot_page` 의 CSV 가 머리줄만 돌아와 그 두 차원이
            // 아래 판정에서 조용히 빠진다. 어느 유형을 읽는 리포트든 행을 보게
            // 두 벌을 심으면 유형 분기를 이 시험이 알 필요가 없다.
            foreach ([VisitorType::Guest, VisitorType::Bot] as $visitorType) {
                $seeded[] = [
                    'date' => $date,
                    'visitor_type' => $visitorType->value,
                    'dimension' => $dimension->value,
                    'label' => $label,
                    'label_hash' => md5($label),
                    'action_name_id' => null,
                    'visits' => 3,
                    'hits' => 3,
                    'entries' => 0,
                    'exits' => 0,
                    'bounces' => 0,
                    'total_time_seconds' => 0,
                    'extra' => null,
                    'archived_at' => $now,
                ];
            }
        }

        DB::table((new AnalyticsDimensionStat)->getTable())->insert($seeded);

        $this->assertGreaterThanOrEqual(25,
            count($seeded),
            '검색어가 아닌 차원에 행을 하나도 심지 못했다 — 아래 단언이 차원마다 빈 채로 통과한다', );

        $this->seedSearchRows(4, 2);

        $fired = 0;

        HookManager::addFilter('core.analytics.filter_search_keyword',
            static function (bool $allowed) use (&$fired): bool {
                $fired++;

                return $allowed;
            },
            20, );

        // 금지어 목록이 빈 채로 도는 갈래 **전량** — 모집단은 차원 열거에서 파생한다.
        $dimensions = StatsDimension::cases();

        $this->assertNotSame([], $dimensions, '차원 모집단이 비었다 — 아래 반복이 조용히 통과한다');

        $served = 0;
        $unserved = [];

        foreach ($dimensions as $dimension) {
            config(['g7_settings.core.analytics.search_blocked_words' => []]);
            $fired = 0;

            $response = $this->actingAs($this->readAdmin())
                ->get("/api/admin/analytics/reports/{$dimension->value}?preset=today&format=csv");

            // 응답 코드는 차원마다 갈린다(리포트로 내려받을 수 없는 차원도 열거에 든다). 재는 것은
            // 「금지어가 없는데 판정이 돌았는가」이므로 코드와 무관하게 센다. 200 인 차원에서만
            // 「빈 파일이 아니다」를 덧붙여, 응답이 비어 0 이 나오는 경우를 가린다.
            // 그 차원에 행이 **실제로 있어야** 「판정이 0회 돌았다」가 뜻을 갖는다. 행이 없으면
            // 어떤 구현이든 0회이므로 아래 단언이 빈다.
            $this->assertGreaterThan(0,
                DB::table((new AnalyticsDimensionStat)->getTable())
                    ->where('dimension', $dimension->value)
                    ->count(),
                $dimension->value.' 차원에 집계 행이 없다 — 아래 「판정 0회」가 구현과 무관하게 통과한다', );

            if ($response->getStatusCode() === 200) {
                $served++;

                $this->assertNotSame('',
                    trim($response->streamedContent()),
                    $dimension->value.' 내려받기가 빈 파일이다 — 재는 대상이 사라졌다', );
            } else {
                $unserved[$dimension->value] = $response->getStatusCode();
            }

            $this->assertSame(0,
                $fired,
                $dimension->value.' 의 내려받기에서 검색어 판정이 '.$fired.'회 돌았다 — 그 안의 '
                .'필터 훅이 함께 발화해, 검색어용으로 구독한 확장이 다른 리포트의 내려받기 '
                .'행까지 걷어낸다', );
        }

        // 「하나라도 답했다」로는 모자란다 — 답하지 않은 차원에서는 어떤 구현이든 판정이 0회라
        // 위 `assertSame(0, $fired)` 가 그 차원에서 빈 채로 통과한다. 전 차원이
        // 유효한 리포트 이름이므로({@see \App\Services\Analytics\ReportService::isValidReport}
        // 가 `StatsDimension::isValid` 를 그대로 받는다) 모집단 전량이 200 으로 답해야 하고,
        // 하나라도 답하지 않으면 그 차원의 축이 측정되지 않았다는 뜻이다.
        $this->assertSame([],
            $unserved,
            '내려받기로 답하지 않은 차원이 있다 — 그 차원의 「판정 0회」는 구현과 무관하게 통과한다: '
            .json_encode($unserved, JSON_UNESCAPED_UNICODE), );

        $this->assertSame(count($dimensions),
            $served,
            '내려받기로 답한 차원 수가 모집단과 다르다 — 위 반복이 일부 차원을 측정하지 못했다', );

        // 양성 대조 — 금지어를 둔 검색어 차원에서는 발화해야 한다.
        config(['g7_settings.core.analytics.search_blocked_words' => ['차단']]);
        $fired = 0;

        $this->actingAs($this->readAdmin())
            ->get('/api/admin/analytics/reports/site_search?preset=today&format=csv')
            ->assertOk()
            ->streamedContent();

        $this->assertGreaterThan(0,
            $fired,
            '금지어를 둔 검색어 내려받기에서도 판정이 돌지 않았다 — 위 두 단언이 「훅이 붙지 '
            .'않았다」는 이유로 조용히 통과한다', );

        // **금지어가 있을 때**의 차원 범위 — 위 반복은 목록이 빈 갈래만 재므로, 목록을 채운 뒤
        // 검색어가 아닌 차원에서 발화가 0 인지를 따로 잰다. 범위를 지키는 자리는 금지어 목록을
        // 검색어 차원에서만 채우는 한 줄(`ReportService::dimensionReport`)이고, 그 조건이
        // 느슨해지면 검색어용으로 그 훅을 구독한 확장이 내려받기를 쓰는 리포트 6종의 행까지
        // 걷어낸다(종전에는 이 축을 재는 단언이 없었다).
        $checkedWithWords = 0;
        $unservedWithWords = [];
        $expectedWithWords = 0;

        foreach ($dimensions as $dimension) {
            if (in_array($dimension->value, StatsDimension::searchDimensions(), true)) {
                continue;
            }

            $expectedWithWords++;

            $fired = 0;

            $response = $this->actingAs($this->readAdmin())
                ->get("/api/admin/analytics/reports/{$dimension->value}?preset=today&format=csv");

            // **행을 실제로 읽은 차원만** 센다 — 응답이 비면 어떤 구현이든 판정이 0회여서
            // 아래 단언이 빈다. 머리줄만 있는 CSV 도 데이터 줄이 없으므로 제외한다.
            $lines = $response->getStatusCode() === 200
            ? array_values(array_filter(explode("\n", trim($response->streamedContent()))))
            : [];

            // 행을 읽지 못한 차원을 `continue` 로 빼고 리터럴 하한으로 닫으면, 실모집단 28 에 대해
            // 하한 20 이라 최대 8차원이 조용히 탈락해도 초록이 된다 — 그 차원들의 「판정 0회」는
            // 구현과 무관하게 통과한다. 앞선 검증이 위 첫 루프에서 닫은 공허와 같은
            // 형태였다. 빼는 대신 모아서 전량을 판정한다.
            if (count($lines) < 2) {
                $unservedWithWords[] = $dimension->value;

                continue;
            }

            $checkedWithWords++;

            $this->assertSame(0,
                $fired,
                $dimension->value.' 는 검색어 차원이 아닌데 금지어를 둔 상태에서 판정이 '.$fired
                .'회 돌았다 — 그 안의 필터 훅이 함께 발화해 다른 리포트의 행이 걷힌다', );
        }

        $this->assertSame([],
            $unservedWithWords,
            '금지어를 둔 상태에서 행을 읽지 못한 비검색어 차원이 있다 — 그 차원의 「판정 0회」는 '
            .'구현과 무관하게 통과하므로 모집단에서 빠진 것과 같다. 픽스처가 그 차원의 행을 '
            .'만들게 고친다: '.json_encode($unservedWithWords, JSON_UNESCAPED_UNICODE), );

        $this->assertSame($expectedWithWords,
            $checkedWithWords,
            '비검색어 차원 전량을 재지 못했다 — 모집단 '.$expectedWithWords.' 중 '
            .$checkedWithWords.' 만 판정했다', );

        $this->assertGreaterThan(0,
            $expectedWithWords,
            '비검색어 차원이 하나도 파생되지 않았다 — 모집단 파생이 깨졌다', );
    }

    /**
     * 이미 쌓인 금지어는 관리자 표에서 빠진다.
     *
     * 수집만 막으면 설정을 켠 시점 이전의 검색어가 그대로 보인다 — 운영자가 금지어를 넣는 까닭이
     * 바로 그 과거 행이다.
     *
     * @scenario endpoint=reports, role=read
     *
     * @effects blocked_terms_are_filtered_out_of_listings
     *
     * @return void 없음
     */
    public function test_admin_report_excludes_already_collected_blocked_terms(): void
    {
        config(['g7_settings.core.analytics.search_blocked_words' => ['비속어']]);

        $this->searchRow('그누보드', 50);
        $this->searchRow('비속어', 40);
        $this->searchRow('라라벨', 30);

        $labels = $this->actingAs($this->readAdmin())
            ->getJson('/api/admin/analytics/reports/site_search?preset=today')
            ->assertOk()
            ->json('data.data.*.label');

        $this->assertSame(['그누보드', '라라벨'], $labels, '금지어 행만 빠지고 나머지는 순서를 지킨다');
    }

    /**
     * 금지어가 섞인 쪽이 빈 쪽이 되지 않는다 — 더 읽어 거른 뒤 자른다.
     *
     * 걸러 낸 뒤 자르는 보정이 없으면, 한 쪽 분량을 읽어 그중 금지어를 빼면서 쪽이 모자라게 되어
     * 운영자에게는 「2쪽이 비었다」로 보인다.
     *
     * @scenario endpoint=reports, role=read
     *
     * @effects blocked_term_filtering_keeps_the_page_full
     *
     * @return void 없음
     */
    public function test_blocked_terms_do_not_leave_a_short_page(): void
    {
        config(['g7_settings.core.analytics.search_blocked_words' => ['차단']]);

        // 한 쪽(3행)을 채우는 데 필요한 허용 검색어 사이사이에 금지어를 끼운다.
        $hits = 100;
        foreach (['허용1', '차단1', '허용2', '차단2', '허용3', '차단3', '허용4'] as $label) {
            $this->searchRow($label, $hits--);
        }

        $labels = $this->actingAs($this->readAdmin())
            ->getJson('/api/admin/analytics/reports/site_search?preset=today&per_page=3')
            ->assertOk()
            ->json('data.data.*.label');

        $this->assertSame(['허용1', '허용2', '허용3'], $labels, '금지어를 뺀 만큼 더 읽어 쪽을 채운다');
    }

    /**
     * 2쪽은 1쪽에서 본 검색어를 다시 보이지 않는다 — 쪽 번호를 거른 뒤 순서로 센다.
     *
     * 더 읽기만 하고 `offset` 을 집계 순서로 주면, 앞 쪽들에서 걸러진 수만큼 어긋나 1쪽 끝의
     * 검색어가 2쪽 머리에 다시 나오고 그만큼 뒤쪽 검색어는 어느 쪽에도 나오지 않는다. 운영자가
     * 검색어 전체를 훑을 수 없게 되는 자리다.
     *
     * @scenario endpoint=reports, role=read
     *
     * @effects blocked_term_filtering_keeps_the_page_full
     *
     * @return void 없음
     */
    public function test_blocked_terms_do_not_repeat_rows_across_pages(): void
    {
        config(['g7_settings.core.analytics.search_blocked_words' => ['차단']]);

        $hits = 100;
        foreach (['허용1', '차단1', '허용2', '차단2', '허용3', '차단3', '허용4'] as $label) {
            $this->searchRow($label, $hits--);
        }

        $first = $this->actingAs($this->readAdmin())
            ->getJson('/api/admin/analytics/reports/site_search?preset=today&per_page=3')
            ->assertOk();

        $second = $this->actingAs($this->readAdmin())
            ->getJson('/api/admin/analytics/reports/site_search?preset=today&per_page=3&page=2')
            ->assertOk();

        $firstLabels = $first->json('data.data.*.label');
        $secondLabels = $second->json('data.data.*.label');

        $this->assertSame(['허용1', '허용2', '허용3'], $firstLabels, '1쪽은 거른 순서의 앞 세 건이다');
        $this->assertSame(['허용4'], $secondLabels, '2쪽은 1쪽 다음 건부터 — 겹치지도 빠지지도 않는다');
        $this->assertSame([],
            array_intersect($firstLabels, $secondLabels),
            '두 쪽에 같은 검색어가 함께 나오지 않는다');
        $this->assertTrue($first->json('data.pagination.has_more'), '1쪽에는 다음 쪽이 있다');
        $this->assertFalse($second->json('data.pagination.has_more'), '2쪽이 마지막이다');
    }

    /**
     * 내려받기는 집계 표를 한 번만 훑어 거른다 — 쪽마다 첫 쪽부터 다시 읽지 않는다.
     *
     * 화면 표는 거른 뒤 순서로 쪽을 세려고 쪽마다 첫 쪽부터 다시 읽는다(위 시험). 그 갈래를
     * 내려받기에 그대로 쓰면 두 가지가 함께 깨진다 — ① 읽는 양이 쪽 번호에 비례해 늘고
     * ② 보정 천장(3000행)에 걸린 쪽에서 `has_more` 가 false 가 되어 **파일이 아무 경고 없이
     * 끝난다**. 금지어를 한 건이라도 쓰고 검색어가 그 천장을 넘는 사이트에서는 운영자가
     * 받은 파일에 뒷부분이 빠져 있는데 그 사실을 알 길이 없다.
     *
     * 그래서 이 시험은 「집계 표를 몇 번 읽는가」를 잰다 — 쪽을 나누는 갈래로 되돌리면
     * 읽기가 두 번이 되어 red 다. 내용 쪽(허용 전건 실림·금지어 0건)도 함께 단언해
     * 읽기 횟수만 맞고 파일이 비는 상태를 통과로 삼지 않는다.
     *
     * @scenario endpoint=reports, role=read, format=csv
     *
     * @effects blocked_term_filtering_keeps_the_download_whole
     *
     * @return void 없음
     */
    public function test_csv_download_reads_the_stats_table_once_when_terms_are_blocked(): void
    {
        config(['g7_settings.core.analytics.search_blocked_words' => ['차단']]);

        // 내려받기는 한 쪽을 100행으로 센다. 쪽을 나누는 갈래가 두 쪽 이상을 돌게 하려면
        // **거른 뒤** 행이 100을 넘어야 한다 — 그래야 되돌림이 읽기 횟수로 드러난다.
        $allowed = [];
        $blocked = [];
        $hits = 2000;

        for ($i = 1; $i <= 143; $i++) {
            $label = $i % 11 === 0 ? "차단{$i}" : "허용{$i}";
            $this->searchRow($label, $hits--);

            if ($i % 11 === 0) {
                $blocked[] = $label;
            } else {
                $allowed[] = $label;
            }
        }

        // 모집단이 비거나 한 쪽에 들어가 버리면 이 시험은 아무것도 재지 않는다.
        $this->assertGreaterThan(100, count($allowed), '거른 뒤 행이 한 쪽을 넘어야 읽기 횟수 차이가 난다');
        $this->assertNotSame([], $blocked, '금지어에 걸리는 행이 있어야 거르는 갈래를 탄다');

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($this->readAdmin())
            ->get('/api/admin/analytics/reports/site_search?preset=today&format=csv');

        $response->assertOk();
        $body = $response->streamedContent();

        // 상위 목록 질의만 `SUM(visits)` 를 고른다 — 같은 표를 읽는 부가값 질의(`label_hash`,
        // `extra`)와 이것으로 가른다.
        $listingQueries = array_values(array_filter(DB::getQueryLog(),
            fn (array $entry): bool => str_contains(strtolower((string) $entry['query']), 'sum(visits)'), ));

        DB::disableQueryLog();

        $this->assertCount(1,
            $listingQueries,
            '내려받기는 집계 표를 한 번만 읽는다 — 쪽마다 다시 읽으면 천장에서 파일이 조용히 끊긴다', );

        foreach ($allowed as $label) {
            $this->assertStringContainsString($label, $body, "허용 검색어 {$label} 가 내려받은 파일에 없다");
        }

        foreach ($blocked as $label) {
            $this->assertStringNotContainsString($label, $body, "금지어 {$label} 가 내려받은 파일에 실렸다");
        }
    }

    /**
     * 내려받기의 부가 값 합산이 한 쪽 크기로 끊어 읽는다.
     *
     * 내려받기는 쪽을 나누지 않으므로 부가 값 합산에 거른 라벨 **전량**이 넘어간다. 그 전량을
     * 한 `IN` 에 실으면 바인딩이 라벨 수만큼 늘고, MySQL 은 범위 최적화 메모리 상한
     * (`range_optimizer_max_mem_size`, 기본 8MB)을 넘기는 순간 인덱스를 포기해 집계 표를 전체
     * 스캔한다. 오류가 아니라 **느려지는 쪽**으로 나타나 운영자는 원인을 알 수 없다.
     *
     * 질의 하나에 실린 묶음 키 수로 잰다 — 끊어 읽기를 되돌리면 한 질의에 전량이 실려 red 가
     * 된다. 묶음 키는 32자 16진수라 다른 바인딩(차원 이름·날짜·방문자 유형)과 구분된다.
     *
     * @scenario endpoint=reports, role=read, format=csv
     *
     * @effects blocked_term_download_reads_extra_values_in_pages
     *
     * @return void 없음
     */
    public function test_csv_download_reads_extra_values_in_pages_when_terms_are_blocked(): void
    {
        config(['g7_settings.core.analytics.search_blocked_words' => ['차단']]);

        $allowed = [];
        $hits = 2000;

        for ($i = 1; $i <= 143; $i++) {
            $label = $i % 11 === 0 ? "차단{$i}" : "허용{$i}";
            $this->searchRow($label, $hits--);

            if ($i % 11 !== 0) {
                $allowed[] = $label;
            }
        }

        // 모집단이 한 쪽에 들어가 버리면 이 시험은 아무것도 재지 않는다.
        $this->assertGreaterThan(100,
            count($allowed),
            '거른 뒤 라벨이 한 쪽을 넘어야 끊어 읽기가 일어난다', );

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($this->readAdmin())
            ->get('/api/admin/analytics/reports/site_search?preset=today&format=csv');

        $response->assertOk();
        $response->streamedContent();

        // 부가 값 질의만 `extra` 를 고른다 — 상위 목록 질의(`SUM(visits)`)와 이것으로 가른다.
        $extraQueries = array_values(array_filter(DB::getQueryLog(),
            fn (array $entry): bool => str_contains(strtolower((string) $entry['query']), 'extra')
            && ! str_contains(strtolower((string) $entry['query']), 'sum(visits)'), ));

        DB::disableQueryLog();

        $this->assertNotSame([],
            $extraQueries,
            '부가 값 질의가 한 번도 돌지 않았다 — 이 시험이 재는 대상이 사라졌다', );

        foreach ($extraQueries as $index => $entry) {
            $hashBindings = array_filter((array) $entry['bindings'],
                fn ($binding): bool => is_string($binding) && preg_match('/^[0-9a-f]{32}$/', $binding) === 1, );

            $this->assertLessThanOrEqual(100,
                count($hashBindings),
                "부가 값 질의 {$index} 번에 묶음 키가 ".count($hashBindings).'개 실렸다 — 한 쪽 '
                .'크기를 넘기면 MySQL 이 범위 최적화를 포기해 집계 표를 전체 스캔한다', );
        }
    }
}
