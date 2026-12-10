<?php

namespace Tests\Feature\Analytics;

use App\Analytics\AnalyticsConfig;
use App\Services\SettingsService;
use Tests\TestCase;

/**
 * 설정 스키마 — 49키 전수·기본값 범위·공개 노출 통제(인기검색어 공개·검색어 금지어·검색어 보존일 추가).
 *
 * `frontend_schema` 에서 `expose` 를 빠뜨리면 보존일·임계치·차단 목록까지 공개 페이지의
 * `G7Config.settings` 로 샌다. 새 키를 더할 때 가장 잊기 쉬운 자리라 목록을 고정한다.
 */
class SettingsSchemaTest extends TestCase
{
    /** 계획서 §4.1 이 ✅ 로 표시한 공개 키 11개 + 현재 접속자 표시 */
    private const EXPOSED = [
        'enabled', 'privacy_mode', 'respect_dnt', 'excluded_url_patterns', 'exclude_prefetch',
        'track_downloads', 'track_outlinks', 'download_extensions',
        'realtime_poll_seconds', 'realtime_window_minutes', 'public_summary_enabled', 'public_online_enabled',
        'public_popular_search_enabled',
    ];

    /**
     * 이번 작업이 신설한 검색어 설정 3키 — 계획서 §4 의 D-2·E-2·E-3 이 적은 이름 그대로다.
     *
     * 49키 시험은 비교 양변을 같은 파일에서 읽으므로 이름 축을 재지 못한다. 이 상수가 그
     * 파일 밖의 독립 앵커다.
     */
    private const NEW_SEARCH_KEYS = [
        'public_popular_search_enabled',
        'search_blocked_words',
        'search_retention_days',
    ];

    /** 계획서 §4.1 의 정수 범위 */
    private const RANGES = [
        'ip_mask_octets' => [0, 3],
        'visit_timeout_minutes' => [5, 120],
        'max_actions_per_visit' => [50, 10000],
        'retention_days' => [7, 3650],
        'hourly_retention_days' => [7, 3650],
        'bot_hits_retention_days' => [1, 365],
        'search_retention_days' => [0, 3650],
        'failure_log_retention_days' => [1, 365],
        'archive_chunk_size' => [500, 50000],
        'archive_on_view_max_visits' => [1000, 1000000],
        'realtime_poll_seconds' => [10, 300],
        'realtime_window_minutes' => [1, 60],
        'top_n_overview' => [3, 100],
        'top_n_dashboard' => [3, 100],
        'top_n_detail' => [3, 100],
        'visitor_cookie_days' => [1, 730],
    ];

    /**
     * 기본값 파일을 읽습니다.
     *
     * @return array<string, mixed> 기본값 파일 내용
     */
    private function defaultsFile(): array
    {
        return json_decode(file_get_contents(base_path('config/settings/defaults.json')), true);
    }

    /**
     * 기본값 49키가 스키마 49키와 정확히 같고 카테고리에 등록돼 있다.
     *
     * @scenario mode=full
     *
     * @effects settings_schema_exposes_only_public_keys
     *
     * @return void 없음
     */
    public function test_defaults_and_schema_cover_the_same_49_keys(): void
    {
        $file = $this->defaultsFile();
        $defaults = array_keys($file['defaults']['analytics']);
        $schema = array_keys($file['frontend_schema']['analytics']['fields']);

        $this->assertCount(49, $defaults);
        $this->assertEqualsCanonicalizing($defaults, $schema, '기본값과 스키마의 키 집합이 다르다');
        $this->assertContains('analytics', $file['_meta']['categories']);
        $this->assertArrayNotHasKey('merge_into', $file['frontend_schema']['analytics'], '자기 이름으로 실려야 한다');
    }

    /**
     * 정수 기본값이 계획서 범위 안에 있다.
     *
     * 저장 시점의 범위 검증은 S2 의 FormRequest 몫이지만 기본값이 범위 밖이면 그 검증이
     * 설치 직후의 값을 거부한다.
     *
     * @scenario mode=full
     *
     * @effects settings_schema_exposes_only_public_keys
     *
     * @return void 없음
     */
    public function test_integer_defaults_are_within_planned_ranges(): void
    {
        $defaults = $this->defaultsFile()['defaults']['analytics'];

        foreach (self::RANGES as $key => [$min, $max]) {
            $this->assertIsInt($defaults[$key], $key);
            $this->assertGreaterThanOrEqual($min, $defaults[$key], $key);
            $this->assertLessThanOrEqual($max, $defaults[$key], $key);
        }

        $this->assertContains($defaults['privacy_mode'], ['full', 'consent', 'anonymous']);

        // 구간 경계 기본값은 저장 규칙(순증가 정수)을 그대로 통과해야 한다 — 기본값이 규칙에 걸리면
        // 설치 직후 설정 화면에서 다른 칸을 저장해도 이 칸 때문에 422 가 난다.
        $this->assertSame([10, 30, 60, 180, 600, 1800], AnalyticsConfig::parseBounds($defaults['duration_bucket_bounds'], ''));
        $this->assertSame([1, 2, 3, 4, 5, 7, 10, 14, 20], AnalyticsConfig::parseBounds($defaults['pages_bucket_bounds'], ''));
        $this->assertTrue($defaults['archive_on_view_enabled']);
        // 적재 방식 설정은 없앴다 — 수집은 언제나 요청 안에서 끝난다.
        $this->assertArrayNotHasKey('dispatch_mode', $defaults);
    }

    /**
     * 공개 설정에는 ✅ 13키만 실리고 나머지 36키는 명시적으로 막혀 있다(모두 49키).
     *
     * @scenario mode=full
     *
     * @effects settings_schema_exposes_only_public_keys
     *
     * @return void 없음
     */
    public function test_frontend_exposes_exactly_the_public_keys(): void
    {
        $fields = $this->defaultsFile()['frontend_schema']['analytics']['fields'];

        foreach ($fields as $key => $schema) {
            if (in_array($key, self::EXPOSED, true)) {
                $this->assertNotSame(false, $schema['expose'] ?? null, $key.' 은 공개 키다');
            } else {
                $this->assertSame(false, $schema['expose'] ?? null, $key.' 은 expose:false 를 명시해야 한다(비워 두면 샌다)');
            }
        }

        $exposed = app(SettingsService::class)->getFrontendSettings()['analytics'] ?? [];

        $this->assertEqualsCanonicalizing(self::EXPOSED, array_keys($exposed), 'G7Config.settings.analytics 에 실리는 키');
        $this->assertArrayNotHasKey('retention_days', $exposed);
        $this->assertArrayNotHasKey('excluded_ips', $exposed);
        $this->assertArrayNotHasKey('ledger_warning_actions', $exposed);
    }

    /**
     * 이번 작업이 신설한 검색어 설정 3키가 **이름 그대로** 전 자리에 있다.
     *
     * 위 49키 시험은 비교 양변(`defaults`·`frontend_schema`)을 **같은 파일에서** 읽으므로, 키를
     * 양쪽에서 함께 고치면 개수도 집합도 그대로 통과한다. 그래서 「인기검색어 노출 금지어」처럼
     * 이름이 어느 단언에도 걸려 있지 않은 키는 조용히 다른 이름으로 바뀔 수 있고, 그러면 운영자가
     * 환경설정에서 저장한 값이 화면·공개 API·정리 배치 중 한쪽에서만 읽혀 **설정이 반쪽만 듣는다**.
     *
     * 그 축을 막으려면 파일 밖에 독립 앵커가 있어야 한다 — 계획서 §4 의 D-2·E-2·E-3 이 적은
     * 이름을 여기 리터럴로 박고, 그 값이 살아나는 경로 전부(기본값·공개 스키마·런타임 값 객체·
     * 저장 검증 규칙)에서 같은 이름을 쓰는지 본다. 한 자리에서만 이름이 바뀌어도 red 가 된다.
     *
     * @scenario mode=full
     *
     * @effects new_search_setting_keys_are_pinned_by_name
     *
     * @return void 없음
     */
    public function test_new_search_setting_keys_are_pinned_by_name(): void
    {
        $file = $this->defaultsFile();
        $defaults = $file['defaults']['analytics'];
        $schema = $file['frontend_schema']['analytics']['fields'];

        $runtime = file_get_contents(app_path('Analytics/AnalyticsConfig.php'));
        $rules = file_get_contents(
            app_path('Http/Requests/Admin/Analytics/Concerns/HasAnalyticsSettingsRules.php')
        );

        // 모집단이 비면 아래 단언이 조용히 통과한다.
        $this->assertNotSame('', $runtime);
        $this->assertNotSame('', $rules);

        foreach (self::NEW_SEARCH_KEYS as $key) {
            $this->assertArrayHasKey($key, $defaults, $key.' 가 기본값에 없다');
            $this->assertArrayHasKey($key, $schema, $key.' 가 공개 스키마에 없다');
            $this->assertStringContainsString(
                "'".$key."'",
                $runtime,
                $key.' 를 런타임 값 객체가 그 이름으로 읽지 않는다'
            );
            $this->assertStringContainsString(
                $key,
                $rules,
                $key.' 에 저장 검증 규칙이 그 이름으로 없다 — 운영자 입력이 검증 없이 지나간다'
            );
        }

        // 공개 여부까지 이름으로 못박는다 — 금지어 목록과 보존일이 공개 설정으로 새면
        // 방문자가 사이트의 차단 어휘와 개인정보 보유기간을 읽는다.
        $this->assertNotSame(false, $schema['public_popular_search_enabled']['expose'] ?? null);
        $this->assertSame(false, $schema['search_blocked_words']['expose'] ?? null);
        $this->assertSame(false, $schema['search_retention_days']['expose'] ?? null);
    }

    /**
     * 런타임 값 객체가 49키 중 표시 전용 1키를 뺀 전부를 읽는다.
     *
     * @scenario mode=full
     *
     * @effects settings_schema_exposes_only_public_keys
     *
     * @return void 없음
     */
    public function test_runtime_config_reads_every_operational_key(): void
    {
        $source = file_get_contents(app_path('Analytics/AnalyticsConfig.php'));
        $keys = array_keys($this->defaultsFile()['defaults']['analytics']);

        // 갱신 시각은 화면 표시용이라 런타임 값 객체가 읽지 않는다(계획서 §12 라운드 2 D4).
        $displayOnly = ['cloud_ip_ranges_updated_at'];

        foreach (array_diff($keys, $displayOnly) as $key) {
            $this->assertStringContainsString("'".$key."'", $source, $key.' 를 AnalyticsConfig 가 읽지 않는다');
        }

        $this->assertInstanceOf(AnalyticsConfig::class, AnalyticsConfig::fromSettings());
    }
}
