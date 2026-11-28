<?php

namespace App\Http\Controllers\Api\Public;

use App\Analytics\AnalyticsConfig;
use App\Analytics\TrackingRequestFactory;
use App\Http\Controllers\Api\Base\PublicBaseController;
use App\Http\Requests\Public\Analytics\PingRequest;
use App\Services\Analytics\VisitService;
use App\Support\RuntimeRole;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * 방문자 통계 살아 있음 신호 API
 *
 * 한 페이지에 오래 머무는 방문자는 액션이 없어 현재 접속자에서 빠졌다. 브라우저가 탭이 보이는 동안
 * 1분마다 이 경로를 부르고, 서버는 그 방문자의 열린 방문 하나의 「마지막으로 화면을 본 시각」만 당긴다.
 * 방문을 새로 열거나 페이지뷰·액션·체류 시간·일 집계를 건드리지 않는다.
 *
 * **응답은 언제나 204 입니다** — 수집 비콘과 같은 이유(브라우저 콘솔 오류 금지).
 */
class AnalyticsPingController extends PublicBaseController
{
    /**
     * 신호 컨트롤러를 생성합니다.
     *
     * @param  VisitService  $visits  방문 적재 서비스
     */
    public function __construct(
        private readonly VisitService $visits,
    ) {
        parent::__construct();
    }

    /**
     * 살아 있음 신호를 받아 열린 방문의 마지막으로 본 시각을 갱신합니다.
     *
     * @param  PingRequest  $request  검증된 신호 요청
     * @return Response 본문 없는 204 응답
     */
    public function store(PingRequest $request): Response
    {
        $response = response()->noContent();

        // 검수 서버의 방문은 운영 통계에 넣지 않는다 — 수집 경로와 같다
        if (RuntimeRole::isStage()) {
            return $response;
        }

        try {
            $config = AnalyticsConfig::fromSettings();

            if (! $config->enabled) {
                return $response;
            }

            $this->visits->touch(TrackingRequestFactory::fromHttp($request, $request->validated()), $config);
        } catch (\Throwable $e) {
            // 신호를 못 남긴 것은 현재 접속자 수가 잠깐 덜 세어지는 정도다 — 응답은 그대로 204
            Log::warning('방문자 통계 살아 있음 신호 실패', ['error' => $e->getMessage()]);
        }

        return $response;
    }
}
