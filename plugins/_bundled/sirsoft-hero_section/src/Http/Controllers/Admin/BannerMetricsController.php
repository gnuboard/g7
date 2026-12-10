<?php

namespace Plugins\Sirsoft\HeroSection\Http\Controllers\Admin;

use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Plugins\Sirsoft\HeroSection\Http\Requests\Admin\BannerMetricsRequest;
use Plugins\Sirsoft\HeroSection\Models\Banner;
use Plugins\Sirsoft\HeroSection\Services\BannerMetricsService;

/**
 * 배너 성과 카드 API — 배너 수정 화면의 노출·클릭·클릭률과 일·월 추이.
 */
class BannerMetricsController extends AdminBaseController
{
    /**
     * BannerMetricsController 생성자
     *
     * @param  BannerMetricsService  $metrics  성과 조회 서비스
     */
    public function __construct(
        private BannerMetricsService $metrics,
    ) {
        parent::__construct();
    }

    /**
     * 배너 하나의 성과를 조회합니다.
     *
     * @param  BannerMetricsRequest  $request  기간·단위
     * @param  Banner  $banner  배너
     * @return JsonResponse 합계와 추이
     */
    public function show(BannerMetricsRequest $request, Banner $banner): JsonResponse
    {
        [$from, $to] = $this->metrics->resolveRange($request->validated('period'), $request->validated('from'), $request->validated('to'));

        return $this->success(
            'sirsoft-hero_section::messages.banner.metrics_fetched',
            $this->metrics->detail($banner, $from, $to, (string) ($request->validated('unit') ?? 'day'))
        );
    }
}