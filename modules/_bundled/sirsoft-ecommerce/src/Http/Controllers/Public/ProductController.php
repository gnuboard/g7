<?php

namespace Modules\Sirsoft\Ecommerce\Http\Controllers\Public;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\PublicBaseController;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Concerns\EnsuresPublicProduct;
use Modules\Sirsoft\Ecommerce\Http\Requests\Public\PublicLabelProductsRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Public\PublicProductListRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Public\PublicProductNewRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Public\PublicProductPopularRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Public\PublicProductRecentRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Public\PublicProductRelatedRequest;
use Modules\Sirsoft\Ecommerce\Http\Resources\ProductCollection;
use Modules\Sirsoft\Ecommerce\Http\Resources\ProductListResource;
use Modules\Sirsoft\Ecommerce\Http\Resources\PublicProductResource;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Services\ProductService;
use Modules\Sirsoft\Ecommerce\Support\EcommerceScreenUrl;

/**
 * 공개 상품 컨트롤러
 *
 * 비로그인 사용자도 접근할 수 있는 상품 목록 및 상세 조회 API를 제공합니다.
 */
class ProductController extends PublicBaseController
{
    use EnsuresPublicProduct;

    /**
     * 공개 상품 조회 서비스를 주입받습니다.
     *
     * @param  ProductService  $productService  상품 서비스
     */
    public function __construct(
        private ProductService $productService
    ) {}

    /**
     * 공개 상품 목록을 조회합니다.
     *
     * 전시 중이고 판매중지가 아닌 상품만 반환합니다(품절·출시예정은 포함).
     * 정렬: latest(최신순), sales(판매순), price_asc(가격낮은순), price_desc(가격높은순), views(조회순)
     * 라벨(label): 주소 이름을 쉼표로 이으면 그 라벨이 모두 붙은 상품만 반환합니다.
     *
     * @param  Request  $request  요청 데이터
     * @return JsonResponse 상품 목록을 포함한 JSON 응답
     */
    public function index(PublicProductListRequest $request): JsonResponse
    {
        try {
            $this->logApiUsage('products.index');

            $validated = $request->validated();
            $filters = array_filter($validated, fn ($v, $k) => $k !== 'per_page', ARRAY_FILTER_USE_BOTH);

            $perPage = (int) ($validated['per_page'] ?? 20);
            $paginator = $this->productService->getPublicList($filters, $perPage);
            $this->productService->attachPublicListViewerContext($paginator);

            $collection = new ProductCollection($paginator);

            return ResponseHelper::moduleSuccess(
                'sirsoft-ecommerce',
                'messages.products.fetch_success',
                $collection->toArray($request)
            );
        } catch (Exception $e) {
            Log::error('products.index failed', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ]);

            return ResponseHelper::moduleError(
                'sirsoft-ecommerce',
                'messages.products.fetch_failed',
                500
            );
        }
    }

    /**
     * 라벨 정보와 그 라벨의 상품을 함께 조회합니다 (「라벨 상품 진열」 블록).
     *
     * 라벨을 비웠거나 꺼졌거나 없으면 오류가 아니라 `label: null, products: []` 입니다.
     *
     * @param  PublicLabelProductsRequest  $request  요청 데이터
     * @return JsonResponse 라벨과 상품 목록을 포함한 JSON 응답
     */
    public function byLabel(PublicLabelProductsRequest $request): JsonResponse
    {
        try {
            $this->logApiUsage('products.by-label');

            $result = $this->productService->getLabelProducts(
                $request->validated('label'),
                $request->validated('sort') ?? 'latest',
                $request->limit()
            );
            $this->productService->attachPublicListViewerContext($result['products']);
            $label = $result['label'];

            return ResponseHelper::moduleSuccess(
                'sirsoft-ecommerce',
                'messages.products.fetch_success',
                [
                    'label' => $label ? [
                        'slug' => $label->slug,
                        'name' => $label->getLocalizedName(),
                        'color' => $label->color,
                        'url' => EcommerceScreenUrl::label((string) $label->slug),
                    ] : null,
                    'products' => ProductListResource::collection($result['products'])->resolve($request),
                ]
            );
        } catch (Exception $e) {
            Log::error('products.by-label failed', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ]);

            return ResponseHelper::moduleError(
                'sirsoft-ecommerce',
                'messages.products.fetch_failed',
                500
            );
        }
    }

    /**
     * 인기 상품 목록을 조회합니다.
     *
     * 최근 30일 판매량 기준으로 정렬합니다.
     *
     * @param  Request  $request  요청 데이터
     * @return JsonResponse 인기 상품 목록을 포함한 JSON 응답
     */
    public function popular(PublicProductPopularRequest $request): JsonResponse
    {
        try {
            $this->logApiUsage('products.popular');

            $limit = (int) ($request->validated('limit') ?? 10);
            $products = $this->productService->getPopularProducts($limit);
            $this->productService->attachPublicListViewerContext($products);

            return ResponseHelper::moduleSuccess(
                'sirsoft-ecommerce',
                'messages.products.fetch_success',
                ProductListResource::collection($products)
            );
        } catch (Exception $e) {
            Log::error('products.popular failed', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ]);

            return ResponseHelper::moduleError(
                'sirsoft-ecommerce',
                'messages.products.fetch_failed',
                500
            );
        }
    }

    /**
     * 관련 상품 목록을 조회합니다 (상품 상세 「이 상품은 어떠세요?」).
     *
     * 대표 분류 → 상위 분류 단계로 채우고 단계 안 순서·캐시 만료는 이커머스 환경설정을 따릅니다.
     * 기준 상품이 공개 상태가 아니면 404 입니다.
     *
     * @param  PublicProductRelatedRequest  $request  요청 데이터
     * @param  Product  $product  기준 상품 (상품코드 또는 ID)
     * @return JsonResponse 관련 상품 목록을 포함한 JSON 응답
     */
    public function related(PublicProductRelatedRequest $request, Product $product): JsonResponse
    {
        $this->ensurePublicProduct($product);

        try {
            $this->logApiUsage('products.related', ['product_id' => $product->id]);

            $limit = (int) ($request->validated('limit') ?? 8);
            $products = $this->productService->getRelatedProducts($product, $limit);
            $this->productService->attachPublicListViewerContext($products);

            return ResponseHelper::moduleSuccess(
                'sirsoft-ecommerce',
                'messages.products.fetch_success',
                ProductListResource::collection($products)
            );
        } catch (Exception $e) {
            Log::error('products.related failed', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
                'product_id' => $product->id,
            ]);

            return ResponseHelper::moduleError(
                'sirsoft-ecommerce',
                'messages.products.fetch_failed',
                500
            );
        }
    }

    /**
     * 신상품 목록을 조회합니다.
     *
     * 최신 등록순으로 정렬합니다.
     *
     * @param  Request  $request  요청 데이터
     * @return JsonResponse 신상품 목록을 포함한 JSON 응답
     */
    public function new(PublicProductNewRequest $request): JsonResponse
    {
        try {
            $this->logApiUsage('products.new');

            $limit = (int) ($request->validated('limit') ?? 10);
            $products = $this->productService->getNewProducts($limit);
            $this->productService->attachPublicListViewerContext($products);

            return ResponseHelper::moduleSuccess(
                'sirsoft-ecommerce',
                'messages.products.fetch_success',
                ProductListResource::collection($products)
            );
        } catch (Exception $e) {
            Log::error('products.new failed', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ]);

            return ResponseHelper::moduleError(
                'sirsoft-ecommerce',
                'messages.products.fetch_failed',
                500
            );
        }
    }

    /**
     * 최근 본 상품 목록을 조회합니다.
     *
     * 클라이언트가 전달한 상품 ID 목록으로 조회합니다.
     *
     * @param  Request  $request  요청 데이터 (ids: 쉼표 구분 상품 ID)
     * @return JsonResponse 상품 목록을 포함한 JSON 응답
     */
    public function recent(PublicProductRecentRequest $request): JsonResponse
    {
        try {
            $this->logApiUsage('products.recent');

            $idsParam = $request->validated('ids') ?? '';
            $ids = array_filter(array_map('intval', explode(',', $idsParam)));

            if (empty($ids)) {
                return ResponseHelper::moduleSuccess(
                    'sirsoft-ecommerce',
                    'messages.products.fetch_success',
                    []
                );
            }

            $products = $this->productService->getRecentProducts($ids);
            $this->productService->attachPublicListViewerContext($products);

            return ResponseHelper::moduleSuccess(
                'sirsoft-ecommerce',
                'messages.products.fetch_success',
                ProductListResource::collection($products)
            );
        } catch (Exception $e) {
            Log::error('products.recent failed', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ]);

            return ResponseHelper::moduleError(
                'sirsoft-ecommerce',
                'messages.products.fetch_failed',
                500
            );
        }
    }

    /**
     * 공개 상품 상세 정보를 조회합니다.
     *
     * 전시상태가 visible인 상품만 조회할 수 있습니다.
     * 라우트 파라미터는 상품코드(product_code) 기준이며, 숫자 ID도 하위호환으로 허용됩니다
     * (Product::resolveRouteBinding 이 code/id 를 자동 해석).
     *
     * @param  Product  $product  라우트 바인딩된 상품 (product_code 또는 id)
     * @return JsonResponse 상품 상세 정보를 포함한 JSON 응답
     */
    public function show(Product $product): JsonResponse
    {
        try {
            $this->logApiUsage('products.show', ['product_id' => $product->id]);

            // 바인딩된 상품의 id 로 상세(옵션/관계 포함)를 재조회
            $product = $this->productService->getDetail($product->id);

            if (! self::isPublicProduct($product)) {
                return ResponseHelper::notFound(
                    'messages.products.not_found',
                    [],
                    'sirsoft-ecommerce'
                );
            }

            // 조회수 — 검색봇 제외, 같은 방문자는 24시간에 한 번 (응답의 조회수는 이번 조회를 더한 값)
            $this->productService->recordView($product, request());

            // 공개 상세 페이지용 추가 관계 로드
            $product->loadMissing([
                'shippingPolicy',
                'notice',
                'commonInfo',
                'brand',
                'activeLabelAssignments.label',
                'additionalOptions',
                'additionalOptions.activeValues',
                'currentUserWishlist',
            ]);

            // 판매가 할인 견적·등급 제한
            $this->productService->attachPriceQuotes(collect([$product]), withVariants: true);
            $this->productService->attachUpcomingTimeSale($product);

            return ResponseHelper::moduleSuccess(
                'sirsoft-ecommerce',
                'messages.products.fetch_success',
                new PublicProductResource($product)
            );
        } catch (Exception $e) {
            Log::error('products.show failed', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
                'product_id' => $product?->id,
            ]);

            return ResponseHelper::moduleError(
                'sirsoft-ecommerce',
                'messages.products.fetch_failed',
                500
            );
        }
    }
}
