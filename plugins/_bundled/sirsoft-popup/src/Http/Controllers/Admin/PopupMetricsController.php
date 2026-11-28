<?php

namespace Plugins\Sirsoft\Popup\Http\Controllers\Admin;

use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Plugins\Sirsoft\Popup\Http\Requests\Admin\PopupMetricsRequest;
use Plugins\Sirsoft\Popup\Models\Popup;
use Plugins\Sirsoft\Popup\Services\PopupMetricsService;

/**
 * 팝업 성과 카드 API — 팝업 수정 화면의 노출·클릭·클릭률과 일·월 추이.
 */
class PopupMetricsController extends AdminBaseController
{
    /**
     * PopupMetricsController 생성자
     *
     * @param  PopupMetricsService  $metrics  성과 조회 서비스
     */
    public function __construct(
        private PopupMetricsService $metrics,
    ) {
        parent::__construct();
    }

    /**
     * 팝업 하나의 성과를 조회합니다.
     *
     * @param  PopupMetricsRequest  $request  기간·단위
     * @param  Banner  $popup  팝업
     * @return JsonResponse 합계와 추이
     */
    public function show(PopupMetricsRequest $request, Popup $popup): JsonResponse
    {
        [$from, $to] = $this->metrics->resolveRange($request->validated('period'), $request->validated('from'), $request->validated('to'));

        return $this->success(
            'sirsoft-popup::messages.popup.metrics_fetched',
            $this->metrics->detail($popup, $from, $to, (string) ($request->validated('unit') ?? 'day'))
        );
    }
}