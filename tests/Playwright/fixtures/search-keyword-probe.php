<?php

/**
 * 검색어 집계 실측 시드·조회·정리 도구 (계획 9-2 C·D 전용)
 *
 * 저장소 루트에서 단독으로 실행한다 — 앱을 직접 부팅하므로 tinker 인용 문제가 없다.
 *
 * php tests/Playwright/fixtures/search-keyword-probe.php seed 표식 검색어를 심고 집계한다
 * php tests/Playwright/fixtures/search-keyword-probe.php rows 부록 A ④⑤⑥ 값을 낸다
 * php tests/Playwright/fixtures/search-keyword-probe.php cleanup 심은 것만 지운다
 *
 * **표식 데이터만 다룬다.** 방문자 키는 `e2e951` 접두, 검색어는 `[951실측]` 접두다. 단어 삭제는
 * 되돌릴 수 없으므로(계획 9-3) 실측이 지우는 것은 이 접두가 붙은 것뿐이고, 사이트의 실제 검색어
 * 집계는 건드리지 않는다. `cleanup` 은 이 접두로만 좁혀 지운다.
 *
 * 검색 횟수를 서로 다르게 심는다 — 순위 축이 「전부 1」로 가려지지 않게(구현 세션 결함 ③ 의 교훈).
 */

use App\Analytics\AnalyticsClock;
use App\Contracts\Repositories\Analytics\ActionNameRepositoryInterface;
use App\Enums\Analytics\ActionType;
use App\Enums\Analytics\DeviceType;
use App\Enums\Analytics\ReferrerType;
use App\Enums\Analytics\VisitorType;
use App\Enums\Analytics\VisitSource;
use App\Models\Analytics\AnalyticsAction;
use App\Models\Analytics\AnalyticsVisit;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../../vendor/autoload.php';

$app = require_once __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/** 실측 방문자 키 접두 — 정리할 때 이 접두로만 좁힌다. */
const PROBE_VISITOR_PREFIX = 'e2e951';

/** 실측 검색어 접두 — 삭제 실측의 대상이 이 접두뿐임을 보장한다. */
const PROBE_KEYWORD_PREFIX = '[951실측]';

/**
 * 심을 검색어와 검색 횟수. 횟수를 서로 다르게 둬야 순위·개수 축이 가려지지 않는다.
 *
 * @var array<string, int>
 */
const PROBE_KEYWORDS = [
    PROBE_KEYWORD_PREFIX.'그누보드7' => 5,
    PROBE_KEYWORD_PREFIX.'게시판설치' => 4,
    PROBE_KEYWORD_PREFIX.'전화번호 010-1234-5678' => 3,
    PROBE_KEYWORD_PREFIX.'스킨만들기' => 2,
    PROBE_KEYWORD_PREFIX.'없는검색어' => 1,
];

/**
 * 사전 행 id 를 얻는다.
 *
 * @param  string  $type  사전 유형
 * @param  string  $name  이름
 * @return int 사전 행 id
 */
function probe_name(string $type, string $name): int
{
    /** @var ActionNameRepositoryInterface $names */
    $names = app(ActionNameRepositoryInterface::class);

    return $names->firstOrCreateByHash($type, $name, $type === 'url' ? 2 : null)->id;
}

/**
 * 표식 검색어를 심는다 — 검색어마다 방문 하나와 그 횟수만큼의 검색 액션을 만든다.
 *
 * 같은 방문 안에서 같은 말을 거듭 치면 `visits` 는 1 이고 `hits` 만 오른다(코어 집계 규칙).
 * 그래서 순위가 `hits` 로 갈리는지 잴 수 있다.
 *
 * @return array<string, int> 검색어별 만든 액션 수
 */
function probe_seed(): array
{
    $today = Carbon::now();
    $created = [];

    foreach (PROBE_KEYWORDS as $keyword => $hits) {
        $visitorKey = PROBE_VISITOR_PREFIX.substr(md5($keyword), 0, 10);
        $at = $today->copy()->subMinutes(30);

        $visit = AnalyticsVisit::query()->create([
            'visitor_key' => $visitorKey,
            'visitor_key_type' => 'cookie',
            'visitor_type' => VisitorType::Guest,
            'user_id' => null,
            'user_hash' => null,
            'first_action_at' => $at->copy(),
            'last_action_at' => $at->copy()->addMinutes(2),
            'visit_date' => AnalyticsClock::dateOf($at),
            'actions_count' => $hits,
            'pageviews_count' => 0,
            'total_time_seconds' => 0,
            'is_bounce' => false,
            'entry_action_name_id' => null,
            'exit_action_name_id' => null,
            'source' => VisitSource::Beacon,
            'device_type' => DeviceType::Desktop,
            'referrer_type' => ReferrerType::Direct,
            'referrer_name' => null,
            'referrer_url' => null,
            'referrer_keyword' => null,
            'campaign_name' => null,
            'campaign_source' => null,
            'campaign_medium' => null,
            'country_code' => 'KR',
            'browser_name' => 'Chrome',
            'browser_version' => '140',
            'os_name' => 'Windows',
            'screen_resolution' => '1920x1080',
            'browser_language' => 'ko-KR',
            // IP 는 문서용 대역(RFC 5737)만 쓴다 — 실제 방문자 주소와 섞이지 않게.
            'ip' => '198.51.100.21',
            'ip_hash' => null,
            'region_code' => null,
            'city' => null,
            'os_version' => null,
            'custom_dimensions' => null,
            'locale' => 'ko',
        ]);

        for ($i = 0; $i < $hits; $i++) {
            AnalyticsAction::query()->create([
                'visit_id' => $visit->id,
                'visitor_key' => $visitorKey,
                'action_type' => ActionType::SiteSearch,
                'action_name_id' => probe_name('search', $keyword),
                'page_title_id' => null,
                'occurred_at' => $at->copy()->addSeconds($i * 10),
                'time_spent_seconds' => null,
                'search_result_count' => str_contains($keyword, '없는검색어') ? 0 : 7,
                'search_tab' => 'all',
                'custom_dimensions' => null,
                'created_at' => Carbon::now(),
            ]);
        }

        $created[$keyword] = $hits;
    }

    // 집계 표로 올린다 — 공개 API·관리자 표가 읽는 자리는 원장이 아니라 차원 집계다.
    //
    // 날짜는 **사이트 표준시**로 센다. `Carbon::now->toDateString` 은 앱 표준시(UTC)의 날짜라
    // 둘이 갈리는 시간대(사이트가 Asia/Seoul 이면 00:00~09:00)에는 **하루 어긋난 날**로 집계가
    // 올라간다 — 집계 표에는 5건이 보이는데 공개 주소의 「오늘」은 0건이라, 제품이 멀쩡한데도
    // 실측이 「기간 해석이 집계와 어긋난다」로 빨간불을 낸다(13차 검증, 01:30 KST 실측).
    // 제품은 조회·적재 양쪽을 사이트 표준시로 맞춰 두었으므로 픽스처만 맞추면 된다.
    $date = AnalyticsClock::dateOf($today);
    app(Kernel::class)->call('analytics:archive', [
        '--period' => 'day',
        '--from' => $date,
        '--to' => $date,
        '--force' => true,
    ]);

    return $created;
}

/**
 * 부록 A ④⑤⑥ 값을 낸다 — 화면·응답과 대조할 기준값이다.
 *
 * @return array<string, mixed> 집계·사전·원장 측정값
 */
function probe_rows(): array
{
    $like = PROBE_KEYWORD_PREFIX.'%';

    // raw 구절은 접두가 붙지 않는다 — 별칭에는 접두가 붙으므로(`g7_d`) 직접 끼워 쓴다.
    $p = DB::getTablePrefix();

    $stats = DB::table('analytics_dimension_stats as d')
        ->join('analytics_action_names as n', 'n.id', '=', 'd.action_name_id')
        ->where('d.dimension', 'site_search')
        ->whereIn('d.visitor_type', ['guest', 'member', 'admin'])
        ->where('n.name', 'like', $like)
        ->groupBy('n.name')
        ->selectRaw("{$p}n.name as keyword, SUM({$p}d.visits) as visits, SUM({$p}d.hits) as hits, COUNT(*) as rows_count")
        ->orderByRaw("SUM({$p}d.hits) DESC, {$p}n.name ASC")
        ->get()
        ->map(static fn ($row): array => [
            'keyword' => $row->keyword,
            'visits' => (int) $row->visits,
            'hits' => (int) $row->hits,
            'rows' => (int) $row->rows_count,
        ])
        ->all();

    $names = DB::table('analytics_action_names')
        ->where('type', 'search')
        ->where('name', 'like', $like)
        ->count();

    $actions = DB::table('analytics_actions as a')
        ->join('analytics_action_names as n2', 'n2.id', '=', 'a.action_name_id')
        ->where('n2.type', 'search')
        ->where('n2.name', 'like', $like)
        ->count();

    return ['stats' => $stats, 'name_rows' => $names, 'action_rows' => $actions];
}

/**
 * 심은 것만 지운다 — 표식 접두가 붙은 방문·액션·집계·사전만 대상이다.
 *
 * @return array<string, int> 지운 건수
 */
function probe_cleanup(): array
{
    $like = PROBE_KEYWORD_PREFIX.'%';

    $nameIds = DB::table('analytics_action_names')
        ->where('type', 'search')
        ->where('name', 'like', $like)
        ->pluck('id');

    $stats = DB::table('analytics_dimension_stats')->whereIn('action_name_id', $nameIds)->delete();
    $actions = DB::table('analytics_actions')->whereIn('action_name_id', $nameIds)->delete();
    $names = DB::table('analytics_action_names')->whereIn('id', $nameIds)->delete();
    $visits = DB::table('analytics_visits')->where('visitor_key', 'like', PROBE_VISITOR_PREFIX.'%')->delete();

    return ['stats' => $stats, 'actions' => $actions, 'names' => $names, 'visits' => $visits];
}

$mode = $argv[1] ?? null;

$result = match ($mode) {
    'seed' => ['mode' => 'seed', 'created' => probe_seed(), 'rows' => probe_rows()],
    'rows' => ['mode' => 'rows'] + probe_rows(),
    'cleanup' => ['mode' => 'cleanup', 'deleted' => probe_cleanup()],
    default => null,
};

if ($result === null) {
    fwrite(STDERR, "usage: search-keyword-probe.php seed|rows|cleanup\n");
    exit(2);
}

echo json_encode($result, JSON_UNESCAPED_UNICODE), PHP_EOL;
