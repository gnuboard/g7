<?php

namespace Modules\Sirsoft\Ecommerce\Http\Controllers\Admin;

use App\Helpers\PermissionHelper;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Modules\Sirsoft\Ecommerce\Exceptions\TimeSaleException;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\BulkDeleteTimeSaleRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\BulkTimeSaleVisibilityRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\StoreTimeSaleRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\TimeSaleListRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\TimeSaleOverlapRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\TimeSaleVisibilityRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\UpdateTimeSaleRequest;
use Modules\Sirsoft\Ecommerce\Http\Resources\TimeSaleResource;
use Modules\Sirsoft\Ecommerce\Services\TimeSaleService;

/**
 * 관리자 타임세일 API
 */
class TimeSaleController extends AdminBaseController
{
    /**
     * @param  TimeSaleService  $service  타임세일 서비스
     */
    public function __construct(private readonly TimeSaleService $service)
    {
        parent::__construct();
    }

    /**
     * 목록.
     *
     * @param  TimeSaleListRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function index(TimeSaleListRequest $request): JsonResponse
    {
        $page = $this->service->list($request->validated());
        $user = $this->getCurrentUser();

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.time_sale.fetched', [
            'data' => TimeSaleResource::collection($page->getCollection())->resolve($request),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
            'abilities' => [
                'can_create' => PermissionHelper::check('sirsoft-ecommerce.time-sales.create', $user),
                'can_update' => PermissionHelper::check('sirsoft-ecommerce.time-sales.update', $user),
                'can_delete' => PermissionHelper::check('sirsoft-ecommerce.time-sales.delete', $user),
            ],
        ]);
    }

    /**
     * 한 건.
     *
     * @param  int  $id  ID
     * @return JsonResponse 응답
     */
    public function show(int $id): JsonResponse
    {
        return $this->guard(fn () => ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.time_sale.fetched', new TimeSaleResource($this->service->find($id))));
    }

    /**
     * 생성.
     *
     * @param  StoreTimeSaleRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function store(StoreTimeSaleRequest $request): JsonResponse
    {
        return $this->guard(fn () => ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.time_sale.created', new TimeSaleResource($this->service->create($request->toServiceData())), 201));
    }

    /**
     * 수정.
     *
     * @param  UpdateTimeSaleRequest  $request  요청
     * @param  int  $id  ID
     * @return JsonResponse 응답
     */
    public function update(UpdateTimeSaleRequest $request, int $id): JsonResponse
    {
        return $this->guard(fn () => ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.time_sale.updated', new TimeSaleResource($this->service->update($id, $request->toServiceData()))));
    }

    /**
     * 삭제.
     *
     * @param  int  $id  ID
     * @return JsonResponse 응답
     */
    public function destroy(int $id): JsonResponse
    {
        return $this->guard(function () use ($id) {
            $this->service->delete($id);

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.time_sale.deleted');
        });
    }

    /**
     * 노출 스위치 한 건 (V1).
     *
     * @param  TimeSaleVisibilityRequest  $request  요청
     * @param  int  $id  ID
     * @return JsonResponse 응답
     */
    public function updateVisibility(TimeSaleVisibilityRequest $request, int $id): JsonResponse
    {
        return $this->guard(function () use ($request, $id) {
            $this->service->setVisibility([$id], (bool) $request->validated()['is_visible']);

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.time_sale.visibility_updated', new TimeSaleResource($this->service->find($id)));
        });
    }

    /**
     * 일괄 노출 켜기·끄기 (V1).
     *
     * @param  BulkTimeSaleVisibilityRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function bulkVisibility(BulkTimeSaleVisibilityRequest $request): JsonResponse
    {
        $data = $request->validated();

        return $this->guard(function () use ($data) {
            $count = $this->service->setVisibility($data['ids'], (bool) $data['is_visible']);

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.time_sale.bulk_visibility_updated', ['count' => $count], 200, ['count' => $count]);
        });
    }

    /**
     * 일괄 삭제 (V1).
     *
     * @param  BulkDeleteTimeSaleRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function bulkDestroy(BulkDeleteTimeSaleRequest $request): JsonResponse
    {
        $ids = $request->validated()['ids'];

        return $this->guard(function () use ($ids) {
            $count = $this->service->deleteMany($ids);

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.time_sale.bulk_deleted', ['count' => $count], 200, ['count' => $count]);
        });
    }

    /**
     * 기간이 겹치는 다른 세일에 든 상품 (V2) — 상품 ID → 세일 이름.
     *
     * @param  TimeSaleOverlapRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function overlaps(TimeSaleOverlapRequest $request): JsonResponse
    {
        $data = $request->toServiceData();
        $map = $this->service->overlappingProducts(CarbonImmutable::parse($data['starts_at']), CarbonImmutable::parse($data['ends_at']), $data['except_id']);

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.time_sale.fetched', [
            'products' => array_map(fn ($pid, $name) => ['product_id' => $pid, 'time_sale_name' => $name], array_keys($map), array_values($map)),
        ]);
    }

    /**
     * 타임세일 예외를 응답으로 바꿉니다.
     *
     * @param  callable  $action  동작
     * @return JsonResponse 응답
     */
    private function guard(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (TimeSaleException $e) {
            return ResponseHelper::moduleError('sirsoft-ecommerce', 'exceptions.'.$e->getReason(), $e->getStatus(), null, $e->getParams());
        }
    }
}
