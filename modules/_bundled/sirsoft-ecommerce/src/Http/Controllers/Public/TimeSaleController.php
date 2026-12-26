<?php

namespace Modules\Sirsoft\Ecommerce\Http\Controllers\Public;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\PublicBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Ecommerce\Exceptions\TimeSaleException;
use Modules\Sirsoft\Ecommerce\Http\Requests\Public\TimeSaleListRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Public\TimeSaleShowRequest;
use Modules\Sirsoft\Ecommerce\Http\Resources\TimeSaleResource;
use Modules\Sirsoft\Ecommerce\Services\TimeSaleService;

/**
 * 공개 타임세일 API — 전용 페이지(진행 중·예정 탭)와 상세.
 */
class TimeSaleController extends PublicBaseController
{
    /**
     * @param  TimeSaleService  $service  타임세일 서비스
     */
    public function __construct(private readonly TimeSaleService $service) {}

    /**
     * 목록.
     *
     * @param  TimeSaleListRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function index(TimeSaleListRequest $request): JsonResponse
    {
        $sales = $this->service->publicList((string) ($request->validated()['status'] ?? 'ongoing'), $this->viewerId());
        $this->service->preparePublic($sales);
        $sales = $this->service->withoutEmptyOngoing($sales);

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.time_sale.fetched', [
            'data' => TimeSaleResource::collection($sales)->resolve($request),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * 상세.
     *
     * @param  TimeSaleShowRequest  $request  요청
     * @param  int  $id  ID
     * @return JsonResponse 응답
     */
    public function show(TimeSaleShowRequest $request, int $id): JsonResponse
    {
        try {
            $sale = $this->service->publicFind($id, $this->viewerId());
        } catch (TimeSaleException $e) {
            return ResponseHelper::moduleError('sirsoft-ecommerce', 'exceptions.'.$e->getReason(), $e->getStatus());
        }
        $this->service->preparePublic(collect([$sale]));

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.time_sale.fetched', [
            ...(new TimeSaleResource($sale))->resolve($request),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * 보는 회원 ID.
     *
     * @return int|null 회원 ID
     */
    private function viewerId(): ?int
    {
        return Auth::id() !== null ? (int) Auth::id() : null;
    }
}
