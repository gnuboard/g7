<?php

namespace Modules\Sirsoft\Ecommerce\Http\Controllers\Public;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\PublicBaseController;
use Illuminate\Http\JsonResponse;
use Modules\Sirsoft\Ecommerce\Http\Resources\PublicProductLabelResource;
use Modules\Sirsoft\Ecommerce\Services\ProductLabelService;

/**
 * 공개 상품 라벨 컨트롤러
 *
 * 목록 화면의 라벨 칩 줄과 라벨 상품 목록 화면의 머리 줄이 쓰는 라벨 정보를 내보냅니다.
 */
class ProductLabelController extends PublicBaseController
{
    /**
     * 라벨 서비스를 주입받습니다.
     *
     * @param  ProductLabelService  $labelService  라벨 서비스
     */
    public function __construct(
        private ProductLabelService $labelService
    ) {}

    /**
     * 사용자 목록에 걸 수 있는 라벨을 라벨 순서대로 조회합니다.
     *
     * 사용 중이고, 지금 유효한 연결이 사용자 목록에 보이는 상품에 1개 이상 있는 라벨만 싣습니다.
     *
     * @return JsonResponse 라벨 목록
     */
    public function index(): JsonResponse
    {
        $this->logApiUsage('product-labels.index');

        return ResponseHelper::moduleSuccess(
            'sirsoft-ecommerce',
            'messages.labels.fetch_success',
            PublicProductLabelResource::collection($this->labelService->getPublicLabels())
        );
    }

    /**
     * 주소 이름으로 사용 중인 라벨 하나를 조회합니다 (꺼졌거나 없으면 404).
     *
     * @param  string  $slug  라벨 주소 이름
     * @return JsonResponse 라벨 정보
     */
    public function show(string $slug): JsonResponse
    {
        $this->logApiUsage('product-labels.show', ['slug' => $slug]);

        $label = $this->labelService->getPublicLabelBySlug($slug);

        if (! $label) {
            return ResponseHelper::notFound('messages.labels.not_found', [], 'sirsoft-ecommerce');
        }

        return ResponseHelper::moduleSuccess(
            'sirsoft-ecommerce',
            'messages.labels.retrieved',
            new PublicProductLabelResource($label)
        );
    }
}
