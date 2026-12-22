<?php

namespace Modules\Sirsoft\Ecommerce\Http\Controllers\User;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AuthBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Ecommerce\Exceptions\TimeSaleException;
use Modules\Sirsoft\Ecommerce\Services\TimeSaleService;

/**
 * 타임세일 시작 알림 신청·취소 API
 */
class TimeSaleSubscriptionController extends AuthBaseController
{
    /**
     * @param  TimeSaleService  $service  타임세일 서비스
     */
    public function __construct(private readonly TimeSaleService $service)
    {
        parent::__construct();
    }

    /**
     * 신청.
     *
     * @param  int  $id  세일 ID
     * @return JsonResponse 응답
     */
    public function store(int $id): JsonResponse
    {
        return $this->set($id, true);
    }

    /**
     * 취소.
     *
     * @param  int  $id  세일 ID
     * @return JsonResponse 응답
     */
    public function destroy(int $id): JsonResponse
    {
        return $this->set($id, false);
    }

    /**
     * 신청 상태를 바꿉니다.
     *
     * @param  int  $id  세일 ID
     * @param  bool  $subscribe  신청 여부
     * @return JsonResponse 응답
     */
    private function set(int $id, bool $subscribe): JsonResponse
    {
        try {
            $this->service->setSubscription($id, (int) Auth::id(), $subscribe);
        } catch (TimeSaleException $e) {
            return ResponseHelper::moduleError('sirsoft-ecommerce', 'exceptions.'.$e->getReason(), $e->getStatus());
        }

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', $subscribe ? 'messages.time_sale.subscribed' : 'messages.time_sale.unsubscribed', ['subscribed' => $subscribe]);
    }
}
