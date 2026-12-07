<?php

namespace Modules\Sirsoft\Page\Http\Controllers\User;

use App\Http\Controllers\Api\Base\PublicBaseController;
use Illuminate\Http\JsonResponse;
use Modules\Sirsoft\Page\Http\Requests\PageAvailabilityRequest;
use Modules\Sirsoft\Page\Http\Requests\PublicPagePlacementRequest;
use Modules\Sirsoft\Page\Http\Resources\PublicPagePlacementResource;
use Modules\Sirsoft\Page\Services\PagePlacementService;

/**
 * 공개용 화면 노출 컨트롤러 — 운영자가 자리에 골라 올린 페이지만 돌려준다.
 *
 * 페이지를 두루 훑는 목록이 아니다. 자리 키를 받아 그 자리에 올라간, 켜져 있고 발행된 항목만 낸다.
 */
class PublicPagePlacementController extends PublicBaseController
{
    /**
     * PublicPagePlacementController 생성자
     *
     * @param  PagePlacementService  $placementService  화면 노출 서비스
     */
    public function __construct(
        private PagePlacementService $placementService,
    ) {
        parent::__construct();
    }

    /**
     * 자리에 올라온 항목(본문 포함)을 조회합니다.
     *
     * @param  PublicPagePlacementRequest  $request  조회 요청
     * @return JsonResponse 항목 목록 응답 (등록되지 않은 자리면 빈 목록)
     */
    public function index(PublicPagePlacementRequest $request): JsonResponse
    {
        try {
            $position = (string) $request->validated('position');

            return $this->successWithResource(
                'sirsoft-page::messages.placement.fetch_success',
                new PublicPagePlacementResource([
                    'position' => $position,
                    'items' => $this->placementService->publicItems($position, app()->getLocale()),
                ])
            );
        } catch (\Exception $e) {
            return $this->error('sirsoft-page::messages.placement.fetch_failed', 500, $e->getMessage());
        }
    }

    /**
     * 주소 목록이 지금 열람 가능한지 조회합니다 — 사이트 안 페이지 주소만 판정하고 그 밖의 주소는 늘 true 다.
     *
     * @param  PageAvailabilityRequest  $request  조회 요청
     * @return JsonResponse 주소별 열람 가능 여부 응답
     */
    public function availability(PageAvailabilityRequest $request): JsonResponse
    {
        try {
            return $this->success('sirsoft-page::messages.placement.availability_success', [
                'items' => $this->placementService->availability($request->paths()),
            ]);
        } catch (\Exception $e) {
            return $this->error('sirsoft-page::messages.placement.fetch_failed', 500, $e->getMessage());
        }
    }
}
