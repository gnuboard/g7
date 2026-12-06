<?php

namespace App\Http\Controllers\Api\Public;

use App\Analytics\AnalyticsConfig;
use App\Contracts\Extension\CacheInterface;
use App\Http\Controllers\Api\Base\PublicBaseController;
use App\Http\Requests\Public\Analytics\PopularSearchRequest;
use App\Services\Analytics\ReportService;
use Illuminate\Http\JsonResponse;

/**
 * 공개 인기검색어 API
 *
 * 사용자 화면 인기검색어 위젯이 읽는 값입니다 — 검색어와 횟수 두 칸뿐이고, 누가 찾았는지(방문자
 * 유형·라벨 해시)나 결과가 없었는지는 싣지 않습니다. 사이트 바깥으로 나가는 값이라 꼭 필요한
 * 것만 내보냅니다.
 *
 * 목록을 만드는 일은 {@see ReportService::popularSearches()} 가 합니다 — 금지어 판정과 보정식을
 * 관리자 표와 한 곳에서 공유합니다(형제인 공개 요약·현재 접속자 컨트롤러도 서비스를 경유합니다).
 *
 * 로그인 없이 누구나 부르므로 짧게 캐시합니다. 운영자가 수집을 끄거나
 * 표시(`public_popular_search_enabled`)를 끄면 404 입니다.
 *
 * @since 7.2.2
 */
class AnalyticsPopularSearchController extends PublicBaseController
{
    /**
     * 목록을 다시 만들기까지 기다리는 시간 (초)
     */
    private const CACHE_SECONDS = 60;

    /**
     * 공개 인기검색어 컨트롤러를 생성합니다.
     *
     * @param  ReportService  $reports  상위 목록 서비스
     * @param  CacheInterface  $cache  캐시
     */
    public function __construct(
        private readonly ReportService $reports,
        private readonly CacheInterface $cache,
    ) {
        parent::__construct();
    }

    /**
     * 인기검색어를 조회합니다.
     *
     * @param  PopularSearchRequest  $request  인기검색어 요청
     * @return JsonResponse `{ data: [{keyword, count}] }` (꺼져 있으면 404)
     */
    public function index(PopularSearchRequest $request): JsonResponse
    {
        $config = AnalyticsConfig::fromSettings();

        // 수집이 꺼진 사이트에는 보일 것이 없고, 표시를 끈 사이트는 공개하지 않기로 한 것이다.
        // 둘 다 「0건」이 아니라 「없는 것」으로 답한다 — 빈 배열을 그리면 위젯이 「아무도 찾지
        // 않았다」로 읽힌다(공개 요약·현재 접속자와 같은 규약).
        if (! $config->enabled || ! $config->siteSearchEnabled || ! $config->publicPopularSearchEnabled) {
            return $this->error('analytics.popular_search.disabled', 404);
        }

        $period = $request->period();
        $limit = $request->limit($config);
        [$from, $to] = $request->resolvedRange();

        $terms = $this->cache->remember(
            // 날짜를 키에 넣는다 — 자정을 넘기면 「오늘」이 다른 날을 가리키므로 캐시가 어제의
            // 목록을 60초 더 들고 있어서는 안 된다.
            'analytics:popular-searches:'.$period.':'.$limit.':'.$to,
            fn (): array => $this->reports->popularSearches($config, $from, $to, $limit),
            self::CACHE_SECONDS,
        );

        return $this->success('analytics.popular_search.fetch_success', is_array($terms) ? $terms : []);
    }
}
