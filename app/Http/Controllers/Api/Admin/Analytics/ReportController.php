<?php

namespace App\Http\Controllers\Api\Admin\Analytics;

use App\Analytics\AnalyticsConfig;
use App\Enums\Analytics\StatsDimension;
use App\Enums\Analytics\VisitorType;
use App\Extension\HookManager;
use App\Http\Controllers\Api\Base\AdminBaseController;
use App\Http\Requests\Admin\Analytics\DeleteReportLabelsRequest;
use App\Http\Requests\Admin\Analytics\PeriodRequest;
use App\Http\Requests\Admin\Analytics\ReferrerUrlsRequest;
use App\Http\Requests\Admin\Analytics\ReportRequest;
use App\Http\Requests\Admin\Analytics\RowSeriesRequest;
use App\Services\Analytics\CsvExporter;
use App\Services\Analytics\PatternService;
use App\Services\Analytics\ReportService;
use App\Services\Analytics\SeriesService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 방문자 통계 리포트 API
 *
 * 인기 페이지·유입처·브라우저·국가 — 화면은 여럿이지만 서버에서는 차원 이름 하나만
 * 다른 같은 요청입니다. 추이와 패턴도 같은 기간 규약을 씁니다.
 */
class ReportController extends AdminBaseController
{
    /**
     * 차원별 CSV 부가 열 — 헤더 이름 => `extra` 안의 키.
     *
     * 집계가 `extra` 에 담아 두고 화면이 읽는 값이다. 여기 없는 차원은 공통 9열만 낸다.
     *
     * @var array<string, array<string, string>>
     */
    private const EXTRA_CSV_COLUMNS = [
        'site_search' => ['no_result_count' => 'no_result'],
        'goal' => ['revenue_sum' => 'revenue_cents'],
    ];

    /**
     * 센트로 담아 둔 뒤 되돌려 써야 하는 부가 열 — 헤더 이름 기준.
     *
     * 집계의 `extra` 는 정수 칸이라 금액을 센트로 담는다. 내보낼 때 100 으로 나눠
     * 사람이 쓰는 단위로 돌린다.
     *
     * @var array<int, string>
     */
    private const CENT_CSV_COLUMNS = ['revenue_sum'];

    /**
     * 차원 리포트 CSV 공통 열 (부록 D)
     *
     * @var array<int, string>
     */
    private const CORE_CSV_HEADERS = ['label', 'label_display', 'visits', 'hits', 'entries', 'exits', 'bounce_rate', 'avg_time_seconds', 'pages_per_visit'];

    /**
     * 리포트 컨트롤러를 생성합니다.
     *
     * @param  ReportService  $reports  상위 목록 서비스
     * @param  SeriesService  $series  시계열 서비스
     * @param  PatternService  $patterns  이용 패턴 서비스
     * @param  CsvExporter  $csv  CSV 내보내기
     * @param  SettingsService  $settings  설정 서비스 (노출 금지어 추가)
     */
    public function __construct(
        private readonly ReportService $reports,
        private readonly SeriesService $series,
        private readonly PatternService $patterns,
        private readonly CsvExporter $csv,
        private readonly SettingsService $settings,
    ) {
        parent::__construct();
    }

    /**
     * 상위 목록을 조회합니다.
     *
     * @param  ReportRequest  $request  리포트 요청
     * @param  string  $report  리포트 이름
     * @return JsonResponse|StreamedResponse 목록 응답 또는 CSV 내려받기
     */
    public function show(ReportRequest $request, string $report): JsonResponse|StreamedResponse
    {
        if (! $this->reports->isValidReport($report)) {
            return $this->error('validation.analytics.report_unknown', 404);
        }

        [$from, $to] = $request->resolvedRange();

        // 한 쪽에 몇 행을 보일지는 운영자가 설정에서 정한다 — 여기에 숫자를 박아 두면
        // 설정 화면에서 바꿔도 목록이 그대로여서, 저장은 됐는데 안 먹는 설정이 된다.
        $options = [
            'page' => (int) $request->input('page', 1),
            'per_page' => (int) $request->input('per_page', AnalyticsConfig::fromSettings()->topNDetail),
            'sort' => $request->input('sort'),
            'search' => $request->input('q'),
        ];

        // 봇 차원은 봇 유형 행에만 있다 — 사람 유형 목록을 넘기면 언제나 비어 있으므로,
        // 운영자가 제외 토글을 직접 건드렸을 때만 그 뜻을 따른다. 제외 토글은 「관리자·회원
        // 방문을 빼라」는 뜻이라 봇 목록에는 뺄 것이 없다 — 통계 화면에서 켠 토글이 기간
        // 쿼리와 함께 봇 화면으로 따라와도 목록이 비면 안 된다.
        if ($request->has('exclude') && ! $this->isBotDimension($report)) {
            $options['visitor_types'] = $request->visitorTypes();
        }

        if ($request->wantsCsv()) {
            // 내려받기는 쪽을 나누지 않는다 — 운영자가 받으려는 것은 화면에 보이던
            // 25행이 아니라 그 기간 전체다. `unpaged` 를 주면 노출 금지어가 있는 검색어
            // 리포트에서도 집계 순서를 **한 번만** 훑어 거른다. 주지 않으면 쪽마다 쪽 번호만큼을
            // 다시 모으느라 같은 파일을 만드는 데 읽는 양이 쪽 수의 제곱으로 늘어난다.
            return $this->exportCsv($report, $from, $to, array_merge($options, [
                'page' => 1,
                'per_page' => 100,
                'unpaged' => true,
            ]));
        }

        $result = $this->reports->report($report, $from, $to, $options);

        return $this->success('analytics.report.fetch_success', [
            'report' => $report,
            'from' => $from,
            'to' => $to,
            'data' => $result['rows'],
            'pagination' => [
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'has_more' => $result['has_more'],
            ],
        ]);
    }

    /**
     * 등록된 확장 차원·전환 목록을 조회합니다.
     *
     * 행동 화면의 차원·전환 탭이 선택지로 씁니다. 등록부는 활성 확장만 모으므로, 확장이
     * 꺼지면 그 차원은 목록에서 빠지고 이미 쌓인 집계는 남습니다.
     *
     * @return JsonResponse 등록 목록 응답
     */
    public function registered(): JsonResponse
    {
        return $this->success('analytics.report.fetch_success', $this->reports->registered());
    }

    /**
     * 한 유입처의 전체 유입 주소를 조회합니다.
     *
     * 유입 사이트 목록은 집계표를 읽어 호스트까지만 말한다 — 「google.com 에서 340」은
     * 알아도 어느 검색 결과에서 왔는지는 모른다. 이 한 갈래만 원장(`analytics_visits`)의
     * `referrer_url` 을 직접 세어 그 아래를 펼친다.
     *
     * @param  ReferrerUrlsRequest  $request  유입처 주소 요청
     * @return JsonResponse 주소 목록 응답
     */
    public function referrerUrls(ReferrerUrlsRequest $request): JsonResponse
    {
        [$from, $to] = $request->resolvedRange();
        $host = (string) $request->input('host');

        $options = [
            'page' => (int) $request->input('page', 1),
            'per_page' => (int) $request->input('per_page', AnalyticsConfig::fromSettings()->topNDetail),
        ];

        // 제외 토글은 운영자가 직접 건드렸을 때만 따른다 — 리포트 목록과 같은 규약이다.
        if ($request->has('exclude')) {
            $options['visitor_types'] = $request->visitorTypes();
        }

        $result = $this->reports->referrerUrls($host, $from, $to, $options);

        return $this->success('analytics.report.fetch_success', [
            'host' => $host,
            'from' => $from,
            'to' => $to,
            'data' => $result['rows'],
            'pagination' => [
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'has_more' => $result['has_more'],
            ],
        ]);
    }

    /**
     * 추이 시계열을 조회합니다.
     *
     * @param  PeriodRequest  $request  기간 요청
     * @return JsonResponse|StreamedResponse 시계열 응답 또는 CSV 내려받기
     */
    public function series(PeriodRequest $request): JsonResponse|StreamedResponse
    {
        [$from, $to] = $request->resolvedRange();

        $series = $this->series->series(
            $from,
            $to,
            AnalyticsConfig::fromSettings(),
            [
                'unit' => $request->input('unit', 'auto'),
                'visitor_types' => $request->visitorTypes(),
            ],
        );

        if ($request->wantsCsv()) {
            return $this->exportSeriesCsv($series, $from, $to);
        }

        return $this->success('analytics.series.fetch_success', $series);
    }

    /**
     * 추이 시계열을 CSV 로 내보냅니다.
     *
     * 화면의 그래프를 표로 받는 길입니다 — 운영자가 스프레드시트에서 자기 방식대로
     * 다시 그릴 수 있어야 합니다(부록 D).
     *
     * @param  array{unit: string, unit_downgraded: bool, points: array<int, array<string, mixed>>}  $series  시계열
     * @param  string  $from  시작일 (Y-m-d)
     * @param  string  $to  종료일 (Y-m-d)
     * @return StreamedResponse 내려받기 응답
     */
    private function exportSeriesCsv(array $series, string $from, string $to): StreamedResponse
    {
        // file-serving:allow 파일이 아니라 이 자리에서 집계해 만든 CSV 내보내기를 돌려준다 — 저장된 파일을
        // 내주는 통로가 아니라 서빙 계약(nosniff·ETag·304)의 대상이 아니다(매 요청 새로 만들고 no-store).
        $rows = function () use ($series): iterable {
            foreach ($series['points'] as $point) {
                yield [
                    $point['ts'],
                    $point['visits'] ?? 0,
                    $point['visitors'] ?? 0,
                    $point['pageviews'] ?? 0,
                    $point['bounce_rate'] ?? 0,
                    $point['avg_time'] ?? 0,
                    $point['pages_per_visit'] ?? 0,
                    // 익명 모드 칸은 신규·재방문을 알 수 없다 — 0 이 아니라 빈 칸으로 낸다.
                    $point['new_visitors'] ?? '',
                    $point['returning_visitors'] ?? '',
                    // 주·월·연 칸이 조회 기간 일부만 합한 칸이면 1 — 화면의 「*」 표시와 같은 값
                    ! empty($point['partial']) ? 1 : 0,
                ];
            }
        };

        return $this->csv->stream(
            sprintf('analytics-series-%s_%s.csv', $from, $to),
            ['ts', 'visits', 'visitors', 'pageviews', 'bounce_rate', 'avg_time_seconds', 'pages_per_visit', 'new_visitors', 'returning_visitors', 'partial'],
            $rows(),
        );
    }

    /**
     * 리포트 한 항목의 날짜별 추이를 조회합니다.
     *
     * 목록은 기간 합계만 보여 준다 — 「이 페이지가 언제부터 늘었나」는 줄마다 추이를 그려야 보인다.
     * 차원 집계를 라벨 하나로 좁혀 날짜별로 더한다.
     *
     * @param  RowSeriesRequest  $request  한 항목 추이 요청
     * @param  string  $report  리포트 이름
     * @return JsonResponse 추이 응답
     */
    public function rowSeries(RowSeriesRequest $request, string $report): JsonResponse
    {
        if (! $this->reports->isValidReport($report)) {
            return $this->error('validation.analytics.report_unknown', 404);
        }

        [$from, $to] = $request->resolvedRange();
        $dimension = $this->reports->dimensionFor($report);
        $label = (string) $request->input('label');

        $options = ['unit' => $request->input('unit', 'auto')];

        // 봇 차원은 봇 유형 행에만 있다 — 목록(show)과 같은 규약으로 제외 토글을 적용하지 않는다.
        // 통계 화면에서 켠 토글이 기간 쿼리와 함께 봇 화면으로 따라와도 추이가 비면 안 된다.
        if ($this->isBotDimension($report)) {
            $options['visitor_types'] = [VisitorType::Bot->value];
        } else {
            $options['visitor_types'] = $request->visitorTypes();
        }

        $series = $this->series->dimensionSeries($dimension, $label, $from, $to, $options);

        return $this->success('analytics.series.fetch_success', array_merge([
            'report' => $report,
            'label' => $label,
            'label_display' => $this->reports->displayLabelFor($report, $label),
            'from' => $from,
            'to' => $to,
        ], $series));
    }

    /**
     * 요일·시간대 이용 패턴을 조회합니다.
     *
     * @param  PeriodRequest  $request  기간 요청
     * @return JsonResponse 패턴 응답
     */
    public function patterns(PeriodRequest $request): JsonResponse
    {
        [$from, $to] = $request->resolvedRange();

        // 조회한 구간을 함께 돌려준다 — 기간 바의 달력 두 칸은 프리셋이 뜻하는 날짜를 서버가
        // 푼 값으로 보여 준다(화면이 따로 계산하면 두 규칙이 어긋난다). 다른 리포트는 이미 싣는다.
        return $this->success('analytics.patterns.fetch_success', array_merge(
            [
                'from' => $from,
                'to' => $to,
            ],
            $this->patterns->patterns(
                $from,
                $to,
                AnalyticsConfig::fromSettings(),
                ['visitor_types' => $request->visitorTypes()],
            ),
        ));
    }

    /**
     * 지워질 라벨(검색어) 집계 행 수를 셉니다.
     *
     * 삭제 확인 창이 「무엇을 얼마나 지우는가」를 보이는 데 씁니다 — 되돌릴 수 없는 삭제라
     * 운영자가 범위를 눈으로 확인하지 못하면 확인 창이 형식입니다. 아무것도 지우지 않으므로
     * 읽기 권한으로 엽니다.
     *
     * @param  DeleteReportLabelsRequest  $request  라벨 삭제 요청(범위만 쓴다)
     * @param  string  $report  리포트 이름
     * @return JsonResponse 건수 응답
     */
    public function countLabels(DeleteReportLabelsRequest $request, string $report): JsonResponse
    {
        if (! $this->reports->isValidReport($report)) {
            return $this->error('validation.analytics.report_unknown', 404);
        }

        if (! $this->reports->supportsLabelDeletion($report)) {
            return $this->error('validation.analytics.labels_not_deletable', 422);
        }

        return $this->success('analytics.report.fetch_success', [
            'report' => $report,
            'labels' => count($request->labels()),
            'rows' => $this->reports->countLabelRows($request->labels(), $request->fromDate(), $request->toDate()),
        ]);
    }

    /**
     * 리포트의 라벨(검색어) 집계를 지웁니다.
     *
     * 검색어 리포트(`site_search`)만 받습니다 — 검색 탭을 비롯한 다른 차원은 라벨을 지울 대상이 아닙니다
     * ({@see ReportService::supportsLabelDeletion}).
     *
     * 검색어를 질의 값으로 실은 주소(검색 결과 화면의 페이지 기록)도 같은 범위로 함께 지웁니다 —
     * 남기면 지운 검색어가 「페이지」 리포트와 방문자 상세에 그대로 보입니다.
     *
     * 되돌릴 수 없는 삭제라 활동 로그에 남깁니다(지운 것이 하나도 없으면 남기지 않습니다). 로그에는 지운 **건수**만 싣고 검색어
     * 자체는 싣지 않습니다 — 개인정보가 섞여 들어오는 칸이라 지우려는 값을 감사 기록에
     * 다시 적으면 지운 뜻이 없어집니다.
     *
     * @param  DeleteReportLabelsRequest  $request  라벨 삭제 요청
     * @param  string  $report  리포트 이름
     * @return JsonResponse 삭제 응답
     */
    public function destroyLabels(DeleteReportLabelsRequest $request, string $report): JsonResponse
    {
        if (! $this->reports->isValidReport($report)) {
            return $this->error('validation.analytics.report_unknown', 404);
        }

        if (! $this->reports->supportsLabelDeletion($report)) {
            return $this->error('validation.analytics.labels_not_deletable', 422);
        }

        $labels = $request->labels();
        $from = $request->fromDate();
        $to = $request->toDate();

        $result = $this->reports->deleteLabels($labels, $from, $to);

        $blocked = $request->alsoBlock() ? $this->appendBlockedWords($labels) : 0;

        // 한 행도 지우지 못했고 금지어도 더하지 않았으면 남길 변경이 없다 — 확인 창의 삭제를 연달아
        // 누른 두 번째 요청까지 적으면 한 번 지운 것이 감사 기록에는 두 번 지운 것으로 남는다
        // (정보주체 삭제도 맞는 방문이 없으면 적지 않는다 — `DataSubjectService::delete`).
        $removed = $result['rows'] + $result['actions'] + $result['names']
            + $result['url_rows'] + $result['url_actions'] + $result['url_names'];

        if ($removed > 0 || $blocked > 0) {
            HookManager::doAction('core.analytics.labels_deleted', [
                'report' => $report,
                'count' => $result['labels'],
                'rows' => $result['rows'],
                // 원장 행까지 함께 지운다 — 집계만 지우면 재집계가 되살린다(제품 결정 2026-12-01).
                'actions' => $result['actions'],
                'names' => $result['names'],
                // 그 검색어를 질의 값으로 실은 주소(검색 결과 화면의 페이지뷰)도 같은 범위로 지운다.
                'url_rows' => $result['url_rows'],
                'url_actions' => $result['url_actions'],
                'url_names' => $result['url_names'],
                'blocked' => $blocked,
                'from' => $from,
                'to' => $to,
            ]);
        }

        return $this->success('analytics.report.labels_delete_success', [
            'report' => $report,
            'deleted' => $result,
            'blocked' => $blocked,
        ], 200, ['count' => $result['labels']]);
    }

    /**
     * 지운 단어를 노출 금지어 설정에 더합니다.
     *
     * 이미 든 단어는 건너뛰고, 설정 규칙과 같은 상한(500)에서 멈춥니다 — 삭제는 이미
     * 끝났으므로 금지어가 꽉 찼다고 요청을 되돌리지 않습니다.
     *
     * @param  array<int, string>  $labels  지운 검색어 목록
     * @return int 금지어에 새로 더한 수
     */
    private function appendBlockedWords(array $labels): int
    {
        $current = AnalyticsConfig::fromSettings()->searchBlockedWords;
        $before = count($current);

        foreach ($labels as $label) {
            $word = trim($label);

            // 금지어 칸의 규칙(50자)을 넘는 검색어는 저장해도 다음 설정 저장에서 막힌다.
            if ($word === '' || mb_strlen($word) > 50 || in_array($word, $current, true)) {
                continue;
            }

            if (count($current) >= 500) {
                break;
            }

            $current[] = $word;
        }

        $added = count($current) - $before;

        if ($added > 0) {
            // 설정 저장 경로를 그대로 쓴다 — 파일에 직접 쓰면 설정 캐시·훅이 갈린다.
            $this->settings->saveSettings(['_tab' => 'analytics', 'analytics' => ['search_blocked_words' => $current]]);
        }

        return $added;
    }

    /**
     * 봇 유형 행만 가진 차원인지 판정합니다.
     *
     * @param  string  $report  리포트 이름(별칭 포함)
     * @return bool 봇 차원이면 true
     */
    private function isBotDimension(string $report): bool
    {
        return in_array(
            $this->reports->dimensionFor($report),
            [StatsDimension::BotName->value, StatsDimension::BotPage->value],
            true,
        );
    }

    /**
     * 봇 방문 리포트를 조회합니다.
     *
     * @param  ReportRequest  $request  리포트 요청
     * @return JsonResponse|StreamedResponse 목록 응답
     */
    public function bots(ReportRequest $request): JsonResponse|StreamedResponse
    {
        // file-serving:allow 내려받기 갈래는 show() → exportCsv() 가 만든 CSV 내보내기를 그대로 돌려준다 —
        // 저장된 파일을 내주는 통로가 아니다.
        $response = $this->show($request, StatsDimension::BotName->value);

        // CSV 는 집계 표를 받으러 오는 길이라 원장 목록을 끼워 넣지 않는다.
        if (! $response instanceof JsonResponse) {
            return $response;
        }

        // 객체로 푼다 — 연관 배열로 풀었다 다시 싸면 봇 행의 빈 맵 `extra: {}` 가 `[]` 로 바뀐다(7.1.1 출시 전).
        $payload = $response->getData();

        if (! ($payload->data ?? null) instanceof \stdClass) {
            return $response;
        }

        [$from, $to] = $request->resolvedRange();

        // 「어느 봇이 얼마나」 옆에 「무엇을 언제」를 붙인다 — 집계만으로는 어떤 주소를
        // 긁어 갔는지 알 수 없어 운영자가 차단 여부를 판단할 근거가 없다. 같은 화면의 다른
        // 숫자처럼 고른 기간 안에서 고른다(7.1.0 실측).
        $payload->data->recent_hits = $this->reports->recentBotHits($from, $to);

        // 「봇 요청」·「봇 종류」 KPI 는 기간 전체를 말해야 한다 — 쪽으로 잘린 목록을 더하면
        // 봇 종류가 한 쪽보다 많은 기간에 첫 쪽의 합만 보인다.
        $payload->data->totals = $this->reports->totals(StatsDimension::BotName->value, $from, $to);

        return $response->setData($payload);
    }

    /**
     * 상위 목록을 CSV 로 흘려보냅니다.
     *
     * @param  string  $report  리포트 이름
     * @param  string  $from  시작일 (Y-m-d)
     * @param  string  $to  종료일 (Y-m-d)
     * @param  array<string, mixed>  $options  조회 옵션
     * @return StreamedResponse 내려받기 응답
     */
    private function exportCsv(string $report, string $from, string $to, array $options): StreamedResponse
    {
        // file-serving:allow 파일이 아니라 이 자리에서 집계해 만든 CSV 내보내기를 돌려준다 — 저장된 파일을
        // 내주는 통로가 아니라 서빙 계약(nosniff·ETag·304)의 대상이 아니다(매 요청 새로 만들고 no-store).
        // 차원마다 화면에서 보이던 부가 열이 있다. 그 열이 CSV 에서 빠지면 운영자는
        // 내려받은 파일이 틀린 것인지 화면이 틀린 것인지 판단할 근거가 없다.
        // 별칭(`goals` → `goal`)을 먼저 풀어야 별칭 주소로 받은 파일에서만 열이 빠지지 않는다.
        $dimension = $this->reports->dimensionFor($report);
        $extraColumns = self::EXTRA_CSV_COLUMNS[$dimension] ?? [];

        // 확장 차원은 자기 집계 행의 `extra` 에 담은 값을 열로 더할 수 있다(헤더 → extra 키).
        // 코어 열은 빼거나 바꾸지 못하게, 확장이 돌려준 것 중 새 헤더만 붙인다.
        $contributed = HookManager::applyFilters('core.analytics.csv_columns', [], $dimension, $report);
        foreach (is_array($contributed) ? $contributed : [] as $header => $extraKey) {
            if (is_string($header) && is_string($extraKey)
                && ! isset($extraColumns[$header])
                && ! in_array($header, self::CORE_CSV_HEADERS, true)
            ) {
                $extraColumns[$header] = $extraKey;
            }
        }

        $rows = function () use ($report, $dimension, $from, $to, $options, $extraColumns): iterable {
            $page = 1;

            do {
                $result = $this->reports->report($report, $from, $to, array_merge($options, ['page' => $page]));

                foreach ($result['rows'] as $row) {
                    $line = [
                        $row['label'],
                        $row['label_display'],
                        $row['visits'],
                        $row['hits'],
                        $row['entries'],
                        $row['exits'],
                        $row['bounce_rate'],
                        $row['avg_time'],
                        $row['pages_per_visit'],
                    ];

                    foreach ($extraColumns as $header => $extraKey) {
                        // 부가 값이 없는 행의 `extra` 는 빈 맵(stdClass)이다
                        $value = (int) (((array) $row['extra'])[$extraKey] ?? 0);

                        $line[] = in_array($header, self::CENT_CSV_COLUMNS, true)
                            ? number_format($value / 100, 2, '.', '')
                            : $value;
                    }

                    // 확장이 값을 사람이 읽는 단위로 바꿀 수 있게 한 번 더 건넨다. 열 수가
                    // 바뀌면 헤더와 어긋나므로 같은 길이일 때만 받는다.
                    // 공개 훅 인자 모양은 그대로 둔다 — `extra` 는 응답(JSON)에서만 빈 맵(stdClass)이고 리스너에는 배열로 건넨다
                    $hookRow = ['extra' => (array) $row['extra']] + $row;
                    $filtered = HookManager::applyFilters('core.analytics.csv_row', $line, $hookRow, $dimension);
                    if (is_array($filtered) && count($filtered) === count($line)) {
                        $line = array_values($filtered);
                    }

                    yield $line;
                }

                $page++;
            } while ($result['has_more']);
        };

        return $this->csv->stream(
            // 확장 차원 이름의 `:` 는 윈도 파일명에 쓸 수 없다.
            sprintf('analytics-%s-%s_%s.csv', str_replace(':', '-', $report), $from, $to),
            array_merge(self::CORE_CSV_HEADERS, array_keys($extraColumns)),
            $rows(),
        );
    }
}
