<?php

namespace App\Services\Analytics;

use App\Analytics\ActionNameHasher;
use App\Analytics\AnalyticsClock;
use App\Analytics\AnalyticsConfig;
use App\Analytics\AnalyticsTables;
use App\Analytics\BucketLabeler;
use App\Analytics\GeoLabelTranslator;
use App\Analytics\SearchKeywordGate;
use App\Analytics\UrlNormalizer;
use App\Contracts\Analytics\DimensionRegistryInterface;
use App\Contracts\Analytics\GoalRegistryInterface;
use App\Contracts\Repositories\Analytics\ActionNameRepositoryInterface;
use App\Contracts\Repositories\Analytics\ActionRepositoryInterface;
use App\Contracts\Repositories\Analytics\BotHitRepositoryInterface;
use App\Contracts\Repositories\Analytics\StatsRepositoryInterface;
use App\Contracts\Repositories\Analytics\VisitRepositoryInterface;
use App\Enums\Analytics\ActionType;
use App\Enums\Analytics\StatsDimension;
use App\Enums\Analytics\VisitorType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 상위 목록 리포트
 *
 * 차원 하나를 골라 그 라벨들을 방문 수 순으로 보여 줍니다. 인기 페이지·유입처·
 * 브라우저·국가가 모두 이 한 갈래를 탑니다 — 차원 이름만 다릅니다.
 *
 * 저장된 라벨은 기계가 읽기 좋은 값입니다(국가 코드, 접두를 뗀 URL). 화면에 그대로
 * 내면 운영자가 못 읽으므로 보여 줄 문자열을 함께 만듭니다.
 */
class ReportService
{
    /**
     * 검색어 사전의 이름 종류 — 수집(`VisitService::nameTypeFor`)이 쓰는 값과 같아야 합니다.
     */
    /**
     * 노출 금지어로 빠지는 만큼 더 읽는 배수
     *
     * 걸러낸 뒤 자르지 않으면 금지어가 섞인 쪽이 모자란 쪽이 되어, 운영자에게는 「2쪽이 비었다」로
     * 보인다. 한 쪽 분량의 세 배를 읽어 그중에서 채운다.
     */
    private const BLOCKED_WORD_FETCH_FACTOR = 3;

    /**
     * 공개 인기검색어의 금지어 보정 상한 (행)
     *
     * 로그인 없이 부를 수 있는 경로라 보정에도 천장을 둔다 — 50개 요청의 3배가 상한이다.
     */
    private const PUBLIC_SEARCH_FETCH_CAP = 150;

    /**
     * 금지어를 거르며 읽을 때 한 번에 읽는 양 (행)
     *
     * 금지어가 있으면 쪽 번호를 거른 뒤 순서로 세야 하므로 집계 순서를 앞에서부터 읽어야 한다.
     * 종전에는 그 읽기에 천장(3000행)을 두었는데, 천장에 걸린 쪽에서는 거른 행이 쪽을 채울
     * 만큼 모이지 않아 **화면의 깊은 쪽이 빈 쪽이 되고 내려받은 파일이 아무 경고 없이
     * 끝났다**. 그래서 두 경로 모두 이 크기로 창을 끊어 이어 읽는다 —
     * 질의 하나하나는 이 크기로 묶이고, 읽는 양은 천장이 아니라 실제로 필요한 만큼에 비례한다.
     * 정렬이 `label_hash` 로 완전히 결정되므로(`StatsRepository::dimension`) 창을 이어 읽어도
     * 어떤 라벨이 두 번 실리거나 빠지지 않는다.
     */
    private const UNPAGED_CHUNK = 1000;

    private const SEARCH_NAME_TYPE = 'search';

    /**
     * 라벨 한 건 삭제를 받는 차원 — 방문자가 적은 글이 그대로 라벨이 되는 검색어뿐이다.
     *
     * 보존일 정리(`StatsDimension::searchDimensions()`)와 달리 검색 탭은 넣지 않는다 — 탭 이름은
     * 지워도 개인정보가 사라지지 않고 탭별 검색 이력만 되돌릴 수 없이 없어진다.
     */
    private const LABEL_DELETE_DIMENSIONS = [StatsDimension::SiteSearch->value];

    /**
     * 주소 사전의 이름 종류 — 수집(`VisitService::nameTypeFor`)이 쓰는 값과 같아야 합니다.
     */
    private const URL_NAME_TYPE = 'url';

    /**
     * 검색어 삭제가 함께 걷어 내는 주소 차원 — 검색 결과 화면의 페이지뷰가 쌓이는 세 갈래.
     */
    private const SEARCH_ADDRESS_DIMENSIONS = [
        StatsDimension::PageUrl->value,
        StatsDimension::EntryPage->value,
        StatsDimension::ExitPage->value,
    ];

    /**
     * 검색어로 저장되는 최대 길이 — 수집(`TrackingRequestFactory`)이 자르는 길이와 같아야 합니다.
     */
    private const SEARCH_TERM_MAX_LENGTH = 255;

    /**
     * 진입·이탈 주소를 고칠 방문을 한 번에 읽는 수
     */
    private const VISIT_REPOINT_CHUNK = 500;

    /**
     * 화면에 낼 수 있는 리포트 이름 목록
     *
     * 차원 이름 그대로인 것과, 차원에 별칭을 붙인 것이 함께 있습니다.
     *
     * @var array<string, string>
     */
    private const ALIASES = [
        'entry_pages' => StatsDimension::EntryPage->value,
        'exit_pages' => StatsDimension::ExitPage->value,
        'bot_pages' => StatsDimension::BotPage->value,
        'goals' => StatsDimension::Goal->value,
    ];

    /**
     * 구간 리포트 — 방문 수 순이 아니라 구간 순서로 전부 보인다(분포를 읽는 표).
     */
    private const BUCKET_DIMENSIONS = [
        StatsDimension::VisitDuration->value,
        StatsDimension::VisitPages->value,
    ];

    /**
     * 구간 리포트가 한 번에 읽는 최대 라벨 수
     *
     * 경계는 최대 15개(구간 16개)지만 운영자가 경계를 바꾸면 옛 라벨이 한 기간에 섞인다.
     */
    private const BUCKET_ROW_LIMIT = 200;

    /**
     * 봇 화면이 함께 보여 주는 최근 요청 건수
     */
    private const RECENT_BOT_HITS = 50;

    /**
     * 라벨이 주소인 차원 — 화면에서 풀어 보여 주므로 검색도 인코딩된 저장 형태를 함께 찾는다.
     */
    private const URL_DIMENSIONS = [
        StatsDimension::PageUrl->value,
        StatsDimension::EntryPage->value,
        StatsDimension::ExitPage->value,
        StatsDimension::BotPage->value,
    ];

    /**
     * 리포트 조회기를 생성합니다.
     *
     * @param  StatsRepositoryInterface  $stats  집계 저장소
     * @param  BotHitRepositoryInterface  $botHits  봇 요청 원장 저장소
     * @param  VisitRepositoryInterface  $visits  방문 원장 저장소 — 집계에 없는 전체 유입 주소를 읽는다
     * @param  GoalRegistryInterface  $goals  전환(목표) 등록부 — 목표 키를 이름으로 푼다
     * @param  DimensionRegistryInterface  $extensionDimensions  확장 차원 등록부
     * @param  ActionNameRepositoryInterface  $actionNames  이름 사전 저장소 — 검색어 삭제가 고아 사전을 걷는다
     * @param  ActionRepositoryInterface  $actions  액션 원장 저장소 — 검색어 삭제가 되살아날 원본을 걷는다
     */
    public function __construct(
        private readonly StatsRepositoryInterface $stats,
        private readonly BotHitRepositoryInterface $botHits,
        private readonly VisitRepositoryInterface $visits,
        private readonly GoalRegistryInterface $goals,
        private readonly DimensionRegistryInterface $extensionDimensions,
        private readonly ActionNameRepositoryInterface $actionNames,
        private readonly ActionRepositoryInterface $actions,
    ) {}

    /**
     * 내부 검색어 집계에서 라벨 몇 건을 영구 삭제합니다.
     *
     * **되돌릴 수 없다.** 검색창에 들어온 전화번호·실명을 지우는 자리이므로, 호출측(컨트롤러)이
     * 확인 절차와 활동 로그를 맡고 이 메서드는 지울 범위만 판정한다.
     *
     * 지우는 차원은 검색어(`site_search`) 하나다. 검색 탭(`search_tab`)의 라벨은 방문자가 적은 글이
     * 아니라 탭 이름이라, 라벨 해시로 함께 지우면 탭 이름과 같은 글자를 검색어로 지울 때 그 탭의
     * 사용 통계가 사라진다 — 확정된 과거 일자는 다시 만들어지지 않는다.
     *
     * 원장(`analytics_actions`)도 함께 지운다 — 남겨 두면 다음 아카이브가 그 원장에서 집계를
     * 다시 만들어 운영자가 지운 단어가 돌아온다(제품 결정 2026-12-01). 순서는 집계 → 원장 → 사전이다.
     *
     * 사전 행(`analytics_action_names`)은 **전 기간 삭제일 때만** 지운다. 기간을 지정해 지우면
     * 남은 집계 행이 그 사전을 가리키므로, 지우면 남은 행의 이름이 끊긴다. 지울 때도 원장이
     * 아직 가리키는 이름은 건너뛴다 — 그 원장은 기간 밖이라 이번 삭제 범위에 들지 않은 행이다.
     *
     * 검색어는 한 길로만 쌓이지 않는다. 검색 결과 화면의 페이지뷰는 주소에 검색어를 질의 값으로 싣고
     * (`/search?q=…`) 주소 차원 집계와 원장에 따로 남는다. 그쪽을 남기면 지운 전화번호·실명이 「페이지」
     * 리포트와 방문자 상세에 그대로 보이므로, 같은 범위에서 그 주소도 함께 지운다
     * ({@see self::deleteSearchAddresses()}).
     *
     * @param  array<int, string>  $labels  지울 검색어 목록
     * @param  string|null  $from  시작일 (Y-m-d, 생략 시 전 기간)
     * @param  string|null  $to  종료일 (Y-m-d, 생략 시 전 기간)
     * @return array{labels: int, rows: int, actions: int, names: int, url_rows: int, url_actions: int, url_names: int}
     *                                                                                                                  지운 검색어 수·집계 행 수·원장 행 수·사전 행 수와, 그 검색어를 실은 주소의 집계 행 수·원장 행 수·사전 행 수
     */
    public function deleteLabels(array $labels, ?string $from = null, ?string $to = null): array
    {
        $labels = array_values(array_filter(array_unique($labels),
            static fn ($label): bool => is_string($label) && $label !== '', ));

        if ($labels === []) {
            return ['labels' => 0, 'rows' => 0, 'actions' => 0, 'names' => 0, 'url_rows' => 0, 'url_actions' => 0, 'url_names' => 0];
        }

        // 집계 → 원장 → 방문의 진입·이탈 주소 → 사전을 한 덩어리로 지운다. 원장까지 지운 뒤 실패하면 다시 실행해도
        // 복구되지 않는다 — 옮길 방문을 찾을 단서(원장)가 없어 진입·이탈 주소가 남고 재집계가 그 주소를 되살린다.
        // 활동 로그 훅은 호출측(컨트롤러)이 이 묶음 밖에서 낸다.
        return DB::transaction(fn (): array => $this->deleteLabelsInScope($labels, $from, $to));
    }

    /**
     * {@see deleteLabels()} 의 본체 — 호출측이 트랜잭션으로 감싼다.
     *
     * @param  array<int, string>  $labels  지울 검색어 목록 (빈 값·중복을 걸러 낸 것)
     * @param  string|null  $from  시작일 (Y-m-d, 생략 시 전 기간)
     * @param  string|null  $to  종료일 (Y-m-d, 생략 시 전 기간)
     * @return array{labels: int, rows: int, actions: int, names: int, url_rows: int, url_actions: int, url_names: int} 지운 수
     */
    private function deleteLabelsInScope(array $labels, ?string $from, ?string $to): array
    {
        $dimensions = self::LABEL_DELETE_DIMENSIONS;
        $hashes = array_map(static fn (string $label): string => ActionNameHasher::labelHash($label), $labels);

        $rows = $this->stats->deleteDimensionLabels($dimensions, $hashes, $from, $to);

        // 집계만 지우면 같은 기간을 다시 집계할 때 원장에서 되살아난다 — 운영자가 지우는 이유는
        // 검색창에 들어온 전화번호·실명을 없애는 것이므로 원본까지 함께 걷어 낸다(제품 결정 2026-12-01).
        // 지우는 범위는 집계와 같다: 기간을 지정하면 그 기간의 검색 액션만 지운다.
        $actionNameIds = $this->actionNames->findIdsByNames(self::SEARCH_NAME_TYPE, $labels);
        $actions = $this->actions->deleteSearchActionsByNameIds($actionNameIds, $from, $to);

        // 기간을 지정한 삭제는 사전을 건드리지 않는다(남은 집계 행이 가리킨다).
        $names = 0;
        if ($from === null && $to === null) {
            $names = $this->actionNames->deleteUnreferencedByNames(self::SEARCH_NAME_TYPE, $labels);
        }

        return array_merge(
            ['labels' => count($labels), 'rows' => $rows, 'actions' => $actions, 'names' => $names],
            $this->deleteSearchAddresses($labels, $from, $to),
        );
    }

    /**
     * 그 검색어들을 질의 값으로 실은 주소의 집계·원장·사전을 지웁니다.
     *
     * 짜임은 검색어 쪽과 같다 — 집계 → 원장 → (전 기간일 때만) 사전. 주소는 한 가지가 더 있다:
     * 방문이 진입·이탈 주소를 사전 ID 로 들고 있고 재집계가 진입·이탈 페이지 집계를 거기서 다시
     * 만들므로, 지운 주소를 가리키던 방문은 남은 페이지뷰의 처음·마지막 주소로 옮긴다.
     *
     * 방문의 페이지뷰 수·액션 수와 일별 합계는 건드리지 않는다 — 그 방문이 화면을 몇 번 보았는지는
     * 검색어가 아니고, 고치면 이미 확정된 일별 합계와 어긋난다.
     *
     * @param  array<int, string>  $labels  지울 검색어 목록 (빈 값·중복을 걸러 낸 것)
     * @param  string|null  $from  시작일 (Y-m-d, 생략 시 전 기간)
     * @param  string|null  $to  종료일 (Y-m-d, 생략 시 전 기간)
     * @return array{url_rows: int, url_actions: int, url_names: int} 지운 주소 집계 행 수·원장 행 수·사전 행 수
     */
    private function deleteSearchAddresses(array $labels, ?string $from, ?string $to): array
    {
        $addresses = $this->searchAddressNames($labels);

        if ($addresses === []) {
            return ['url_rows' => 0, 'url_actions' => 0, 'url_names' => 0];
        }

        $nameIds = array_keys($addresses);

        // 집계 라벨은 512자에서 잘려 들어간다(`DailyAccumulator::addDimension`) — 같은 길이로 맞춰 해시한다.
        $hashes = array_values(array_unique(array_map(
            static fn (string $name): string => ActionNameHasher::labelHash(mb_substr($name, 0, 512)),
            $addresses,
        )));

        $rows = $this->stats->deleteDimensionLabels(self::SEARCH_ADDRESS_DIMENSIONS, $hashes, $from, $to);

        // 어느 방문을 고칠지는 원장을 지우기 전에만 알 수 있다.
        $visitIds = $this->actions->findVisitIdsByNameIds($nameIds, $from, $to);
        $actions = $this->actions->deleteByNameIds($nameIds, $from, $to);

        $this->repointVisitPages($visitIds, $nameIds);

        // 기간을 지정한 삭제는 사전을 건드리지 않는다(남은 집계·원장 행이 가리킨다).
        $names = 0;
        if ($from === null && $to === null) {
            $names = $this->actionNames->deleteUnreferencedByIds(self::URL_NAME_TYPE, $nameIds);
        }

        return ['url_rows' => $rows, 'url_actions' => $actions, 'url_names' => $names];
    }

    /**
     * 그 검색어들을 검색 질의 값으로 실은 주소 사전 행을 찾습니다.
     *
     * 사전의 주소는 정규화된 한 가지 모양으로 저장된다(`UrlNormalizer` — 빈칸은 `+`, 16진수는 대문자).
     * 그 모양으로 인코딩한 검색어가 든 주소를 나눠 읽으면서, 질의를 풀어 **값이 통째로 같은** 것만 남긴다.
     * 부분이 겹치는 다른 검색어(「길동」 ↔ 「홍길동」)와, 검색어가 아닌 질의(`page=2`)는 남는다 —
     * 검색어를 싣는 질의 이름만 본다({@see AnalyticsTables::searchQueryParams()}).
     *
     * @param  array<int, string>  $labels  검색어 목록
     * @return array<int, string> 사전 행 ID => 저장된 주소
     */
    private function searchAddressNames(array $labels): array
    {
        $params = AnalyticsTables::searchQueryParams();

        if ($params === []) {
            return [];
        }

        // 질의 이름(`q=`)이 든 주소만 읽고, 읽는 자리에서 값을 견줘 맞는 주소만 남긴다 — 짧은 검색어는
        // 인코딩한 조각이 거의 모든 주소에 들어 있어 후보를 다 모으면 주소 사전 전체가 메모리에 오른다.
        return $this->actionNames->findUrlNamesContaining(
            array_map('urlencode', $labels),
            array_map(static fn (string $param): string => $param.'=', $params),
            function (string $name) use ($params, $labels): bool {
                $queryAt = strpos($name, '?');

                if ($queryAt === false) {
                    return false;
                }

                parse_str(substr($name, $queryAt + 1), $query);

                foreach ($params as $param) {
                    $value = $query[$param] ?? null;

                    if (is_string($value) && in_array($this->asSearchTerm($value), $labels, true)) {
                        return true;
                    }
                }

                return false;
            },
        );
    }

    /**
     * 주소의 질의 값을 검색어가 저장되는 모양으로 다듬습니다.
     *
     * 검색어는 앞뒤 빈칸을 떼고 길이를 잘라 저장된다(요청 다듬기 → `TrackingRequestFactory`). 주소의
     * 값은 방문자가 친 그대로라, 같은 규칙을 거쳐야 같은 검색어로 맞는다.
     *
     * @param  string  $value  주소에서 푼 질의 값
     * @return string 검색어 모양으로 다듬은 값
     */
    private function asSearchTerm(string $value): string
    {
        return mb_substr(trim(Str::trim($value)), 0, self::SEARCH_TERM_MAX_LENGTH);
    }

    /**
     * 지운 주소를 진입·이탈로 들고 있는 방문을 남은 페이지뷰의 주소로 옮깁니다.
     *
     * 남은 페이지뷰가 없으면 비운다 — 진입·이탈은 페이지이고, 그 방문에는 이제 남은 페이지가 없다.
     * 기간 밖의 페이지뷰가 같은 주소로 남아 있으면(자정을 넘긴 방문) 그 주소가 그대로 다시 잡힌다.
     *
     * @param  array<int, int>  $visitIds  주소의 원장 행이 지워진 방문 ID 목록
     * @param  array<int, int>  $nameIds  지운 주소의 사전 행 ID 목록
     * @return void
     */
    private function repointVisitPages(array $visitIds, array $nameIds): void
    {
        foreach (array_chunk($visitIds, self::VISIT_REPOINT_CHUNK) as $chunk) {
            $visits = $this->visits->findPointingToPageNames($chunk, $nameIds);

            if ($visits->isEmpty()) {
                continue;
            }

            // 방문별 남은 페이지뷰의 처음·마지막 주소 (원장은 방문·시각 순으로 온다)
            $bounds = [];
            foreach ($this->actions->findForVisits($visits->pluck('id')->all()) as $action) {
                $type = $action->action_type instanceof ActionType ? $action->action_type->value : (string) $action->action_type;

                if ($type !== ActionType::Pageview->value) {
                    continue;
                }

                $bounds[$action->visit_id]['entry'] ??= (int) $action->action_name_id;
                $bounds[$action->visit_id]['exit'] = (int) $action->action_name_id;
            }

            foreach ($visits as $visit) {
                $attributes = [];

                if (in_array((int) $visit->entry_action_name_id, $nameIds, true)) {
                    $attributes['entry_action_name_id'] = $bounds[$visit->id]['entry'] ?? null;
                }

                if (in_array((int) $visit->exit_action_name_id, $nameIds, true)) {
                    $attributes['exit_action_name_id'] = $bounds[$visit->id]['exit'] ?? null;
                }

                $this->visits->update($visit, $attributes);
            }
        }
    }

    /**
     * 그 검색어들이 지금 차지하고 있는 집계 행 수를 셉니다.
     *
     * 삭제 확인 창이 「지워질 행 수」를 먼저 보이는 데 쓴다 — 되돌릴 수 없는 삭제라 범위를
     * 숫자로 확인시킨다.
     *
     * @param  array<int, string>  $labels  검색어 목록
     * @param  string|null  $from  시작일 (Y-m-d, 생략 시 전 기간)
     * @param  string|null  $to  종료일 (Y-m-d, 생략 시 전 기간)
     * @return int 집계 행 수
     */
    public function countLabelRows(array $labels, ?string $from = null, ?string $to = null): int
    {
        $hashes = [];

        foreach (array_unique($labels) as $label) {
            if (is_string($label) && $label !== '') {
                $hashes[] = ActionNameHasher::labelHash($label);
            }
        }

        return $this->stats->countDimensionLabelRows(self::LABEL_DELETE_DIMENSIONS, $hashes, $from, $to);
    }

    /**
     * 한 유입처의 전체 유입 주소를 조회합니다.
     *
     * 유입 사이트 목록은 호스트(`referrer_name`)만 쌓인 집계를 읽어 「google.com 에서 340」까지만
     * 말한다. 어느 검색 결과·어느 글에서 왔는지는 원장의 `referrer_url` 에만 있으므로 이 한 갈래만
     * 집계가 아니라 원장을 직접 읽는다. 익명화(`referrer_anonymization`)를 켠 구간은 저장 시점에
     * 이미 도메인까지만 남아 그 기간에는 호스트와 같은 한 줄만 나온다.
     *
     * @param  string  $host  유입처 호스트
     * @param  string  $from  시작일 (Y-m-d)
     * @param  string  $to  종료일 (Y-m-d)
     * @param  array<string, mixed>  $options  page·per_page·visitor_types
     * @return array{rows: array<int, array{url: string, visits: int, hits: int}>, page: int, per_page: int, has_more: bool} 주소 목록과 쪽 정보
     */
    public function referrerUrls(string $host, string $from, string $to, array $options = []): array
    {
        return $this->visits->referrerUrls($host, $from, $to, $options);
    }

    /**
     * 최근 봇 요청을 조회합니다.
     *
     * 집계는 「어느 봇이 얼마나」까지만 답한다. 어떤 주소를 언제 긁어 갔는지는
     * 원장에만 있어, 봇 화면이 집계 표 아래에 이 목록을 함께 깐다. 화면의 다른 숫자(봇 요청·봇 종류·
     * 봇별 집계)처럼 고른 기간을 따른다 — 기간과 무관한 최신 50건이면 어제 하루를 골라도 오늘 요청이
     * 섞여 「그 기간에 무엇을 긁어 갔는지」를 답하지 못한다(7.1.0 실측).
     *
     * @param  string|null  $from  시작일 (Y-m-d, 사이트 표준시)
     * @param  string|null  $to  종료일 (Y-m-d, 사이트 표준시)
     * @return array<int, array<string, mixed>> 그 기간의 최근 봇 요청 목록 (최신순)
     */
    public function recentBotHits(?string $from = null, ?string $to = null): array
    {
        return $this->botHits->recent(self::RECENT_BOT_HITS, $from, $to)
            ->map(fn ($hit): array => [
                // 화면 표의 행 식별자 — 같은 초에 들어온 요청은 시각이 겹친다.
                'id' => (int) $hit->id,
                'bot_name' => $hit->bot_name,
                'url' => $hit->url,
                'ip' => $hit->ip !== null ? (string) $hit->ip : null,
                'cache_status' => $hit->cache_status instanceof \BackedEnum
                    ? (string) $hit->cache_status->value
                    : $hit->cache_status,
                'occurred_at' => AnalyticsClock::toSiteDateTimeString($hit->occurred_at),
            ])
            ->all();
    }

    /**
     * 리포트 이름이 유효한지 확인합니다.
     *
     * 확장 차원(`ext:{식별자}:{키}`)은 지금 등록된 것과, 확장을 끄거나 데이터를 보존하고 지운 뒤
     * **집계 행이 남아 있는 것**을 받습니다 — 쌓인 수치는 확장이 사라져도 원값 라벨로 읽혀야 합니다.
     * 등록도 집계도 없는 임의 이름은 받지 않습니다.
     *
     * @param  string  $report  리포트 이름
     * @return bool 유효하면 true
     */
    public function isValidReport(string $report): bool
    {
        return isset(self::ALIASES[$report])
            || StatsDimension::isValid($report)
            || $this->extensionDimensions->findByStatsDimension($report) !== null
            || (str_starts_with($report, 'ext:') && in_array($report, $this->stats->extensionDimensionNames(), true));
    }

    /**
     * 등록된 확장 차원·목표 목록을 반환합니다.
     *
     * 행동 화면이 차원·전환 탭의 선택지로 씁니다. 원장 이름 대신 선언한 이름을 보여 주려면
     * 등록부를 거쳐야 합니다.
     *
     * @return array{dimensions: array<int, array<string, mixed>>, goals: array<int, array<string, mixed>>} 등록 목록
     */
    public function registered(): array
    {
        $dimensions = array_values(array_map(fn ($definition) => $definition->toArray(), $this->extensionDimensions->all()));
        $active = array_column($dimensions, 'dimension');

        // 꺼졌거나 데이터를 보존하고 지운 확장의 차원도 집계가 남아 있으면 고를 수 있어야 한다 —
        // 선언이 없으니 이름은 원값으로, 꺼진 확장이라는 표시를 붙여 보낸다.
        foreach ($this->stats->extensionDimensionNames() as $name) {
            if (in_array($name, $active, true)) {
                continue;
            }

            $key = substr($name, strlen('ext:'));
            $separator = strpos($key, ':');

            $dimensions[] = [
                'key' => $key,
                'dimension' => $name,
                'owner_type' => null,
                'owner_identifier' => $separator === false ? $key : substr($key, 0, $separator),
                'scope' => null,
                'label' => __('analytics.report.inactive_dimension', ['key' => $separator === false ? $key : substr($key, $separator + 1)]),
                'value_type' => null,
                'values' => [],
                'max_cardinality' => null,
                'pii' => false,
                'inactive' => true,
            ];
        }

        return [
            'dimensions' => $dimensions,
            'goals' => array_values(array_map(fn ($definition) => $definition->toArray(), $this->goals->all())),
        ];
    }

    /**
     * 리포트 이름을 차원 이름으로 바꿉니다.
     *
     * @param  string  $report  리포트 이름
     * @return string 차원 이름
     */
    public function dimensionFor(string $report): string
    {
        return self::ALIASES[$report] ?? $report;
    }

    /**
     * 사용자 화면 인기검색어 목록을 만듭니다.
     *
     * 공개 API 가 읽는 값이라 검색어와 횟수 두 칸만 돌려줍니다 — 라벨 해시·방문자 유형·결과 없음
     * 건수는 사이트 운영에 쓰는 값이고 바깥에 보낼 이유가 없습니다.
     *
     * 횟수는 **검색 횟수**(`hits`)입니다. 방문 수로 세면 한 사람이 같은 말을 다섯 번 쳐도 1 이라
     * 한 방문 안에서 일어난 검색들의 순위가 갈리지 않습니다.
     *
     * 노출 금지어를 적용한 **뒤** 상위 N 을 자릅니다. 금지어로 빠지는 만큼 더 읽어 보정하지 않으면
     * 금지어가 1위일 때 위젯이 요청한 개수보다 적게 보입니다 — 관리자 표와 같은 보정식입니다.
     *
     * @param  AnalyticsConfig  $config  설정 (금지어 목록)
     * @param  string  $from  시작일 (Y-m-d)
     * @param  string  $to  종료일 (Y-m-d)
     * @param  int  $limit  돌려줄 개수
     * @return array<int, array{keyword: string, count: int}> 검색어 목록 (많이 찾은 순)
     *
     * @since 7.2.2
     */
    public function popularSearches(AnalyticsConfig $config, string $from, string $to, int $limit): array
    {
        $rows = $this->stats->dimension(StatsDimension::SiteSearch->value,
            $from,
            $to,
            [
                // 봇은 검색창을 쓰지 않는다 — 사람 유형만 센다(관리자 리포트와 같은 규약).
                'visitor_types' => [VisitorType::Guest->value, VisitorType::Member->value, VisitorType::Admin->value],
                'sort' => 'hits',
                'limit' => min(self::PUBLIC_SEARCH_FETCH_CAP, max(1, $limit) * self::BLOCKED_WORD_FETCH_FACTOR),
            ], );

        $terms = [];

        foreach ($rows as $row) {
            $keyword = (string) ($row->label ?? '');

            if ($keyword === '' || ! SearchKeywordGate::allows($keyword, $config->searchBlockedWords)) {
                continue;
            }

            $terms[] = ['keyword' => $keyword, 'count' => (int) ($row->hits ?? 0)];

            if (count($terms) >= $limit) {
                break;
            }
        }

        return $terms;
    }

    /**
     * 그 리포트에서 라벨 단위 삭제를 받는지 판정합니다.
     *
     * 검색어 리포트만 받습니다 — 다른 차원(인기 페이지·유입처·브라우저·검색 탭)의 라벨은 운영자가
     * 지울 대상이 아니고, 지우면 방문·이탈 합계가 집계와 어긋난다. 검색어만 예외인 이유는
     * 방문자가 적어 넣은 글이 그대로 라벨이 되어 개인정보·비속어가 남기 때문이다.
     *
     * @param  string  $report  리포트 이름(별칭 포함)
     * @return bool 삭제를 받으면 true
     */
    public function supportsLabelDeletion(string $report): bool
    {
        return in_array($this->dimensionFor($report), self::LABEL_DELETE_DIMENSIONS, true);
    }

    /**
     * 리포트의 기간 합계(요청 수·라벨 수)를 만듭니다.
     *
     * 목록은 쪽으로 잘려 오므로, 화면이 그 행을 더해 KPI 를 그리면 라벨이 한 쪽보다 많은
     * 기간에는 첫 쪽의 합만 보이고 쪽을 넘기면 KPI 가 그 쪽의 합으로 바뀐다.
     *
     * @param  string  $report  리포트 이름
     * @param  string  $from  시작일 (Y-m-d)
     * @param  string  $to  종료일 (Y-m-d)
     * @param  array<string, mixed>  $options  조회 옵션 (visitor_types)
     * @return array{hits: int, labels: int} 기간 합계
     */
    public function totals(string $report, string $from, string $to, array $options = []): array
    {
        $dimension = $this->dimensionFor($report);

        return $this->stats->dimensionTotals(
            $dimension,
            $from,
            $to,
            $options['visitor_types'] ?? $this->defaultTypes($dimension),
        );
    }

    /**
     * 상위 목록을 만듭니다.
     *
     * @param  string  $report  리포트 이름
     * @param  string  $from  시작일 (Y-m-d)
     * @param  string  $to  종료일 (Y-m-d)
     * @param  array<string, mixed>  $options  조회 옵션 (visitor_types, page, per_page, sort, search, locale, unpaged)
     * @return array{rows: array<int, array<string, mixed>>, page: int, per_page: int, has_more: bool} 상위 목록
     */
    public function report(string $report, string $from, string $to, array $options = []): array
    {
        $dimension = $this->dimensionFor($report);
        $types = $options['visitor_types'] ?? $this->defaultTypes($dimension);

        if (in_array($dimension, self::BUCKET_DIMENSIONS, true)) {
            return $this->bucketReport($dimension, $from, $to, $types, $options);
        }

        $page = max(1, (int) ($options['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($options['per_page'] ?? 25)));

        // 내부 검색어는 노출 금지어에 걸린 라벨을 응답에서 뺀다.
        // 노출 필터도 삭제(deleteLabels)도 `site_search` **한 차원**만 본다. `search_tab` 의 라벨은
        // 방문자가 쓴 말이 아니라 탭 이름(게시글·상품 …)이라 금지어 판정 대상도 지울 대상도 아니다.
        $blockedWords = $dimension === StatsDimension::SiteSearch->value
        ? AnalyticsConfig::fromSettings()->searchBlockedWords
        : [];

        $sort = $this->sortColumn($options['sort'] ?? null);
        $search = $this->searchTerms($options['search'] ?? null, $dimension, $options['locale'] ?? null);

        if ($options['unpaged'] ?? false) {
            // 내려받기는 쪽을 나누지 않는다 — 금지어가 있든 없든 집계 순서를 **한 번만** 훑으며
            // 끊어 읽고 거른다. 운영자가 받으려는 것은 화면의 한 쪽이 아니라 기간 전체다.
            //
            // 종전에는 금지어가 없는 사이트의 내려받기가 아래 쪽 갈래로 떨어져, 같은 파일을
            // 만들려고 한 쪽(100행)씩 끝까지 다시 읽었다 — 왕복 수가 쪽 수만큼 늘고 뒤쪽은
            // 깊은 `OFFSET` 이라 읽는 양이 쪽 수의 제곱으로 커진다. 검색어 3만 건에서 금지어를
            // **쓰지 않는** 사이트가 57.0초, 쓰는 사이트가 10.2초로 거꾸로였다(12차 검증
            // 실측 — 질의 300여 회 대 30여 회). 정렬이 `label_hash` 로 완전히 결정되므로
            // 창을 이어 읽어도 어떤 라벨이 두 번 실리거나 빠지지 않는다.
            // 거를 것이 없으면 판정을 아예 부르지 않는다 — 이 갈래는 내부 검색어뿐 아니라
            // 내려받기를 쓰는 리포트 6종 전부가 탄다. 금지어가 빈 차원에서도 행마다 판정을
            // 부르면 그 안의 필터 훅(`core.analytics.filter_search_keyword`)이 함께 발화해,
            // 검색어용으로 그 훅을 구독한 확장이 다운로드·외부링크·전환 리포트의 내려받기
            // 행까지 조용히 걷어낸다. 공개 문서도 이 훅을 「수집·관리자 표·공개 인기검색어」
            // 세 곳으로 적는다. 아래 쪽 갈래와 같은 기준이다.
            $filtered = $blockedWords !== [];

            $rows = collect();
            $offset = 0;

            do {
                $window = $this->stats->dimension($dimension, $from, $to, [
                    'visitor_types' => $types,
                    'limit' => self::UNPAGED_CHUNK,
                    'offset' => $offset,
                    'sort' => $sort,
                    'search' => $search,
                ]);

                $rows = $rows->concat($filtered ? $window->reject(fn ($row): bool => ! SearchKeywordGate::allows((string) $row->label, $blockedWords)) : $window);

                $offset += self::UNPAGED_CHUNK;
            } while ($window->count() === self::UNPAGED_CHUNK);

            $rows = $rows->values();
            $hasMore = false;
        } elseif ($blockedWords === []) {
            // 화면 목록에서 거를 것이 없으면 쪽 번호가 집계 순서 그대로다 — 그 쪽만 바로 읽는다.
            // 다음 쪽이 있는지 알려면 한 건 더 읽어 보는 수밖에 없다(합산 질의에 COUNT 를
            // 한 번 더 거는 것보다 싸다).
            $rows = $this->stats->dimension($dimension, $from, $to, [
                'visitor_types' => $types,
                'limit' => $perPage + 1,
                'offset' => ($page - 1) * $perPage,
                'sort' => $sort,
                'search' => $search,
            ]);

            $hasMore = $rows->count() > $perPage;
            $rows = $rows->take($perPage)->values();
        } else {
            // 금지어가 있으면 **거른 뒤** 순서로 쪽을 센다. `offset` 을 집계 순서로 주면
            // 앞 쪽들에서 걸러진 수만큼 어긋나, 1쪽에 보인 검색어가 2쪽에 다시 나오고 일부는
            // 어느 쪽에도 나오지 않는다. 그래서 첫 쪽부터 읽어 거르고,
            // 그 결과에서 이 쪽의 몫을 잘라 낸다 — 쪽 번호가 운영자가 보는 목록과 같아진다.
            // 읽기는 위 내려받기 갈래와 같은 **창 이어 읽기**다. 종전에는 한 질의에
            // `min(천장 3000, 필요분 × 3 + 1)` 을 실었는데, 그 천장에 걸린 쪽에서는 거른 행이
            // 쪽을 채울 만큼 모이지 않아 **깊은 쪽이 빈 쪽이 되고** `has_more` 마저 false 로
            // 뒤집혀, 집계에 더 있는데도 운영자에게는 「여기서 끝」으로 보였다(// 금지어를 쓰는 사이트에서 기본 25행 기준 약 120쪽부터, 금지어가 많이 걸리면 그보다
            // 얕은 쪽부터). 창으로 끊어 읽으면 질의 하나하나는 한 창 크기로 묶이면서도 이 쪽을
            // 채울 만큼만 더 읽는다 — 얕은 쪽은 한 창에서 끝나고 깊은 쪽만 그만큼 더 읽는다.
            // 정렬이 `label_hash` 로 완전히 결정되므로 창을 이어 읽어도 어떤 라벨이 두 번
            // 실리거나 빠지지 않는다(`StatsRepository::dimension`).
            $need = $page * $perPage;

            $rows = collect();
            $offset = 0;

            do {
                $window = $this->stats->dimension($dimension, $from, $to, [
                    'visitor_types' => $types,
                    'limit' => self::UNPAGED_CHUNK,
                    'offset' => $offset,
                    'sort' => $sort,
                    'search' => $search,
                ]);

                $rows = $rows->concat($window->reject(fn ($row): bool => ! SearchKeywordGate::allows((string) $row->label, $blockedWords)));

                $offset += self::UNPAGED_CHUNK;
            } while ($window->count() === self::UNPAGED_CHUNK && $rows->count() <= $need);

            $rows = $rows->values();

            $hasMore = $rows->count() > $need;
            $rows = $rows->slice(($page - 1) * $perPage, $perPage)->values();
        }

        // 차원에 따라 라벨마다 부가 값이 붙는다(내부 검색어의 「결과 없음」 건수 등).
        // 집계 행에 있는 값을 응답에서 버리면 화면이 그 열을 채울 길이 없다.
        $extra = $this->stats->dimensionExtra(
            $dimension,
            $from,
            $to,
            $rows->pluck('label_hash')->map(fn ($hash): string => (string) $hash)->all(),
            $types,
        );

        // 확장 차원의 원값(게시판 번호 등)은 그 확장이 선언한 풀이 함수로 이름을 얻는다.
        // 확장이 비활성이면 등록부에 없어 원값 그대로 보인다.
        $options['extension_labels'] = $this->extensionDimensions
            ->findByStatsDimension($dimension)
            ?->resolveLabels($rows->pluck('label')->map(fn ($label): string => (string) $label)->all()) ?? [];

        return [
            'rows' => $rows->map(fn ($row): array => $this->presentRow($row, $dimension, $options, $extra))->all(),
            'page' => $page,
            'per_page' => $perPage,
            'has_more' => $hasMore,
        ];
    }

    /**
     * 리포트 라벨 하나를 화면용 문자열로 바꿉니다.
     *
     * 한 항목 추이 창의 제목에 쓴다 — 목록과 같은 풀이(국가 이름·풀어 쓴 주소·구간 문장)를 거친다.
     *
     * @param  string  $report  리포트 이름
     * @param  string  $label  저장 라벨
     * @return string 화면용 문자열
     */
    public function displayLabelFor(string $report, string $label): string
    {
        $dimension = $this->dimensionFor($report);

        return $this->displayLabel($label, $dimension, [
            'extension_labels' => $this->extensionDimensions
                ->findByStatsDimension($dimension)
                ?->resolveLabels([$label]) ?? [],
        ]);
    }

    /**
     * 구간 리포트를 만듭니다.
     *
     * 정렬·쪽 나누기를 받지 않는다 — 「방문의 몇 %가 10초 안에 떠나는가」를 읽으려면 구간이 작은
     * 것부터 빠짐없이 이어져야 한다. 한 번에 전부 돌려주고 다음 쪽은 없다.
     *
     * @param  string  $dimension  구간 차원 이름
     * @param  string  $from  시작일 (Y-m-d)
     * @param  string  $to  종료일 (Y-m-d)
     * @param  array<int, string>  $types  포함할 방문자 유형
     * @param  array<string, mixed>  $options  조회 옵션 (search, locale)
     * @return array{rows: array<int, array<string, mixed>>, page: int, per_page: int, has_more: bool} 구간 목록
     */
    private function bucketReport(string $dimension, string $from, string $to, array $types, array $options): array
    {
        $rows = $this->stats->dimension($dimension, $from, $to, [
            'visitor_types' => $types,
            'limit' => self::BUCKET_ROW_LIMIT,
            'offset' => 0,
            'sort' => 'visits',
            'search' => $this->searchTerms($options['search'] ?? null, $dimension, $options['locale'] ?? null),
        ])->sort(function ($a, $b): int {
            return [BucketLabeler::lowerBound((string) $a->label), (string) $a->label]
                <=> [BucketLabeler::lowerBound((string) $b->label), (string) $b->label];
        })->values();

        return [
            'rows' => $rows->map(fn ($row): array => $this->presentRow($row, $dimension, $options))->all(),
            'page' => 1,
            'per_page' => max(1, $rows->count()),
            'has_more' => false,
        ];
    }

    /**
     * 합산 행 하나를 화면이 읽을 모양으로 바꿉니다.
     *
     * @param  object  $row  합산 행
     * @param  string  $dimension  차원 이름
     * @param  array<string, mixed>  $options  조회 옵션
     * @param  array<string, array<string, int>>  $extra  라벨 묶음 키별 부가 값
     * @return array<string, mixed> 화면용 행
     */
    private function presentRow(object $row, string $dimension, array $options, array $extra = []): array
    {
        $visits = (int) $row->visits;
        $label = (string) $row->label;

        return [
            'label' => $label,
            'label_display' => $this->displayLabel($label, $dimension, $options),
            'visits' => $visits,
            'hits' => (int) $row->hits,
            'entries' => (int) $row->entries,
            'exits' => (int) $row->exits,
            'bounce_rate' => $visits > 0 ? round((int) $row->bounces / $visits * 100, 1) : 0.0,
            'avg_time' => $visits > 0 ? (int) round((int) $row->total_time_seconds / $visits) : 0,
            'pages_per_visit' => $visits > 0 ? round((int) $row->hits / $visits, 2) : 0.0,
            // 부가 값이 없는 차원이 대부분이다 — 그 자리는 빈 객체로 두어 화면이
            // 언제나 같은 모양을 읽게 한다.
            'extra' => $extra[(string) $row->label_hash] ?? new \stdClass,
        ];
    }

    /**
     * 저장된 라벨을 사람이 읽을 문자열로 바꿉니다.
     *
     * @param  string  $label  저장된 라벨
     * @param  string  $dimension  차원 이름
     * @param  array<string, mixed>  $options  조회 옵션
     * @return string 화면용 문자열
     */
    private function displayLabel(string $label, string $dimension, array $options): string
    {
        $locale = (string) ($options['locale'] ?? app()->getLocale());

        return match ($dimension) {
            StatsDimension::Country->value => GeoLabelTranslator::country($label, $locale),
            StatsDimension::Region->value => GeoLabelTranslator::region($label, $locale),
            StatsDimension::City->value => GeoLabelTranslator::city($label, $locale),
            StatsDimension::PageUrl->value,
            StatsDimension::EntryPage->value,
            StatsDimension::ExitPage->value,
            StatsDimension::BotPage->value => UrlNormalizer::forDisplay($label),
            // 목표 키(`core.user_registered`)는 선언한 이름으로 — 확장이 사라졌으면 키 그대로.
            StatsDimension::Goal->value => $this->goals->find($label)?->localizedLabel($locale) ?? $label,
            StatsDimension::VisitDuration->value => $this->durationBucketLabel($label, $locale),
            StatsDimension::VisitPages->value => $this->pagesBucketLabel($label, $locale),
            // 알려진 탭(전체·게시글·상품·페이지)만 풀고, 확장이 더한 탭은 원값 그대로.
            StatsDimension::SearchTab->value => __('analytics.search_tab.'.$label, [], $locale) !== 'analytics.search_tab.'.$label
                ? __('analytics.search_tab.'.$label, [], $locale)
                : $label,
            // 유입 종류·기기 종류는 저장 코드(`direct`·`desktop`) — 방문자 목록과 같은 이름으로 풀고, 모르는 코드는 원값.
            StatsDimension::ReferrerType->value,
            StatsDimension::DeviceType->value => __('analytics.'.$dimension.'.'.$label, [], $locale) !== 'analytics.'.$dimension.'.'.$label
                ? __('analytics.'.$dimension.'.'.$label, [], $locale)
                : $label,
            default => $options['extension_labels'][$label] ?? $label,
        };
    }

    /**
     * 체류시간 구간 라벨(`60-180`, `1800+`)을 사람이 읽을 문장으로 바꿉니다.
     *
     * @param  string  $label  저장 라벨
     * @param  string  $locale  로케일
     * @return string 화면용 문자열 (해석할 수 없으면 원값)
     */
    private function durationBucketLabel(string $label, string $locale): string
    {
        $range = BucketLabeler::parse($label);

        if ($range === null) {
            return $label;
        }

        [$lower, $upper] = $range;

        if ($upper === null) {
            return __('analytics.bucket.duration_over', ['from' => $this->secondsText($lower, $locale)], $locale);
        }

        return __('analytics.bucket.duration_range', [
            'from' => $this->secondsText($lower, $locale),
            'to' => $this->secondsText($upper, $locale),
        ], $locale);
    }

    /**
     * 본 페이지 수 구간 라벨(`1`, `6-7`, `21+`)을 사람이 읽을 문장으로 바꿉니다.
     *
     * @param  string  $label  저장 라벨
     * @param  string  $locale  로케일
     * @return string 화면용 문자열 (해석할 수 없으면 원값)
     */
    private function pagesBucketLabel(string $label, string $locale): string
    {
        $range = BucketLabeler::parse($label);

        if ($range === null) {
            return $label;
        }

        [$lower, $upper] = $range;

        return match (true) {
            $upper === null => __('analytics.bucket.pages_over', ['from' => $lower], $locale),
            $lower === $upper => trans_choice('analytics.bucket.pages_one', $lower, ['n' => $lower], $locale),
            default => __('analytics.bucket.pages_range', ['from' => $lower, 'to' => $upper], $locale),
        };
    }

    /**
     * 초를 가장 큰 단위로 읽는 문자열로 바꿉니다 (`45초`, `3분`, `1분 30초`, `1시간`).
     *
     * @param  int  $seconds  초
     * @param  string  $locale  로케일
     * @return string 화면용 문자열
     */
    private function secondsText(int $seconds, string $locale): string
    {
        return match (true) {
            $seconds < 60 => __('analytics.bucket.seconds', ['n' => $seconds], $locale),
            $seconds % 3600 === 0 => __('analytics.bucket.hours', ['n' => intdiv($seconds, 3600)], $locale),
            $seconds % 60 === 0 => __('analytics.bucket.minutes', ['n' => intdiv($seconds, 60)], $locale),
            default => __('analytics.bucket.minutes_seconds', ['m' => intdiv($seconds, 60), 's' => $seconds % 60], $locale),
        };
    }

    /**
     * 검색어를 저장 라벨과 맞춰 볼 형태들로 바꿉니다.
     *
     * 주소 차원의 라벨은 브라우저가 인코딩한 채 저장되는데 화면은 풀어서 보여 줍니다
     * (`UrlNormalizer::forDisplay`). 화면에 보이는 「테스트」로 찾으면 저장값 「%ED%85%8C…」와 맞지
     * 않으므로, 공백·비ASCII 글자를 브라우저와 같게 인코딩한 형태도 함께 찾습니다.
     *
     * 유입 종류·기기 종류는 저장값이 코드(`direct`)이고 화면은 이름(「직접 유입」)을 보여 주므로, 검색어가 들어
     * 있는 이름의 코드도 함께 찾습니다.
     *
     * @param  string|null  $search  입력한 검색어
     * @param  string  $dimension  차원 이름
     * @param  string|null  $locale  화면 이름을 맞춰 볼 로케일 (없으면 앱 로케일)
     * @return array<int, string> 찾을 형태 목록 (비었으면 검색 안 함)
     */
    private function searchTerms(?string $search, string $dimension, ?string $locale = null): array
    {
        if ($search === null || trim($search) === '') {
            return [];
        }

        $terms = [$search];

        if (in_array($dimension, self::URL_DIMENSIONS, true)) {
            $encoded = preg_replace_callback('/[^\x21-\x7E]/u', fn (array $m): string => rawurlencode($m[0]), $search);

            if (is_string($encoded) && $encoded !== $search) {
                $terms[] = $encoded;
            }
        }

        if (in_array($dimension, [StatsDimension::ReferrerType->value, StatsDimension::DeviceType->value], true)) {
            $names = __('analytics.'.$dimension, [], $locale ?? app()->getLocale());

            foreach (is_array($names) ? $names : [] as $code => $name) {
                if (is_string($name) && mb_stripos($name, trim($search)) !== false) {
                    $terms[] = (string) $code;
                }
            }
        }

        return array_values(array_unique($terms));
    }

    /**
     * 정렬 기준 이름을 집계 열로 바꿉니다.
     *
     * @param  string|null  $sort  요청한 정렬 기준
     * @return string 집계 열 이름
     */
    private function sortColumn(?string $sort): string
    {
        return in_array($sort, ['visits', 'hits', 'entries', 'exits'], true) ? $sort : 'visits';
    }

    /**
     * 차원에 맞는 기본 방문자 유형을 돌려줍니다.
     *
     * 봇 차원은 봇 행에만 있으므로 사람 유형으로 물으면 언제나 비어 있습니다.
     *
     * @param  string  $dimension  차원 이름
     * @return array<int, string> 유형 목록
     */
    private function defaultTypes(string $dimension): array
    {
        if (in_array($dimension, [StatsDimension::BotName->value, StatsDimension::BotPage->value], true)) {
            return [VisitorType::Bot->value];
        }

        return [VisitorType::Guest->value, VisitorType::Member->value, VisitorType::Admin->value];
    }
}
