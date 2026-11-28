<?php

namespace Plugins\Sirsoft\Popup\Http\Controllers\Public;

use App\Http\Controllers\Api\Base\PublicBaseController;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Plugins\Sirsoft\Popup\Http\Requests\Public\PopupTrackRequest;
use Plugins\Sirsoft\Popup\Services\PopupTrackingService;

/**
 * 팝업 노출·클릭 보고 API — **응답은 언제나 204** (실패도 방문자 화면에 드러내지 않는다).
 */
class PopupTrackController extends PublicBaseController
{
    /**
     * PopupTrackController 생성자
     *
     * @param  PopupTrackingService  $tracking  보고 적재 서비스
     */
    public function __construct(
        private PopupTrackingService $tracking,
    ) {
        parent::__construct();
    }

    /**
     * 브라우저가 보낸 노출·클릭 이벤트를 적재합니다.
     *
     * @param  PopupTrackRequest  $request  검증된 보고 요청
     * @return Response 본문 없는 204 응답
     */
    public function store(PopupTrackRequest $request): Response
    {
        try {
            $this->tracking->record($request, array_values((array) $request->validated('events')));
        } catch (\Throwable $e) {
            Log::warning('히어로섹션 팝업 노출·클릭 보고 적재 실패', ['error' => $e->getMessage()]);
        }

        return response()->noContent();
    }
}