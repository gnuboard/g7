<?php

namespace Modules\Sirsoft\Ecommerce\Http\Controllers\Public;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\PublicBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Http\Requests\Public\PublicExhibitionListRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Public\PublicExhibitionSectionProductsRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Public\PublicExhibitionShowRequest;
use Modules\Sirsoft\Ecommerce\Http\Resources\ExhibitionCategoryResource;
use Modules\Sirsoft\Ecommerce\Http\Resources\ProductListResource;
use Modules\Sirsoft\Ecommerce\Http\Resources\PublicExhibitionResource;
use Modules\Sirsoft\Ecommerce\Services\ExhibitionCategoryService;
use Modules\Sirsoft\Ecommerce\Services\ExhibitionService;

/**
 * 사용자 기획전 컨트롤러
 *
 * 목록·상세·탭 구역·더보기·스타일 파일을 낸다. 보이지 않는 기획전(예정·노출 끔·종료 후 숨김)은 404 다.
 */
class ExhibitionController extends PublicBaseController
{
    /**
     * 서비스를 주입받습니다.
     *
     * @param  ExhibitionService  $exhibitionService  기획전 서비스
     * @param  ExhibitionCategoryService  $categoryService  기획전 분류 서비스
     */
    public function __construct(
        private ExhibitionService $exhibitionService,
        private ExhibitionCategoryService $categoryService,
    ) {}

    /**
     * 사용 중인 기획전 분류 (사용자 목록 탭)
     *
     * @return JsonResponse 분류 응답
     */
    public function categories(): JsonResponse
    {
        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibition_categories.fetched', ExhibitionCategoryResource::collection($this->categoryService->list(onlyActive: true)));
    }

    /**
     * 기획전 목록 — 진행 중 먼저, 그 뒤 종료(표시로 남긴 것)
     *
     * @param  PublicExhibitionListRequest  $request  요청
     * @return JsonResponse 목록 응답
     */
    public function index(PublicExhibitionListRequest $request): JsonResponse
    {
        try {
            $categoryId = $request->validated('category_id');
            $page = $this->exhibitionService->getPublicList($categoryId !== null ? (int) $categoryId : null, (int) ($request->validated('per_page') ?? 12));

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibitions.fetched', [
                'data' => PublicExhibitionResource::collection($page->getCollection())->resolve($request),
                'pagination' => [
                    'current_page' => $page->currentPage(),
                    'last_page' => $page->lastPage(),
                    'per_page' => $page->perPage(),
                    'total' => $page->total(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('exhibitions.index failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.exhibitions.fetch_failed', 500);
        }
    }

    /**
     * 기획전 상세 — 공통 구역과 고른 탭(없으면 첫 탭)의 구역. 조회수를 올린다.
     *
     * @param  PublicExhibitionShowRequest  $request  요청 (`tab`)
     * @param  string  $slug  주소 식별자
     * @return JsonResponse 상세 응답
     */
    public function show(PublicExhibitionShowRequest $request, string $slug): JsonResponse
    {
        $exhibition = $this->exhibitionService->findPublicBySlug($slug);
        if ($exhibition === null) {
            return ResponseHelper::notFound('messages.exhibitions.not_found', [], 'sirsoft-ecommerce');
        }

        $this->exhibitionService->recordView($exhibition, $request);
        $tab = $request->validated('tab');

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibitions.fetched', [
            ...(new PublicExhibitionResource($exhibition))->resolve($request),
            ...$this->exhibitionService->getPublicDetail($exhibition, $tab !== null ? (int) $tab : null, $request),
        ]);
    }

    /**
     * 다른 탭의 구역 (조회수를 올리지 않는다)
     *
     * @param  Request  $request  요청
     * @param  string  $slug  주소 식별자
     * @param  int  $tab  탭 ID
     * @return JsonResponse 탭 구역 응답
     */
    // audit:allow controller-base-request-injection reason: 검증할 입력이 없다(경로 인자만) — 보는 회원·로케일을 읽으려고 요청을 받는다
    public function tabSections(Request $request, string $slug, int $tab): JsonResponse
    {
        $exhibition = $this->exhibitionService->findPublicBySlug($slug);
        $payload = $exhibition !== null ? $this->exhibitionService->getPublicTabSections($exhibition, $tab, $request) : null;
        if ($payload === null) {
            return ResponseHelper::notFound('messages.exhibitions.not_found', [], 'sirsoft-ecommerce');
        }

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibitions.fetched', $payload);
    }

    /**
     * 상품 묶음 「더보기」
     *
     * @param  PublicExhibitionSectionProductsRequest  $request  요청 (`offset`·`limit`)
     * @param  string  $slug  주소 식별자
     * @param  int  $section  구역 ID
     * @return JsonResponse 상품 응답
     */
    public function sectionProducts(PublicExhibitionSectionProductsRequest $request, string $slug, int $section): JsonResponse
    {
        $exhibition = $this->exhibitionService->findPublicBySlug($slug);
        $result = $exhibition !== null
            ? $this->exhibitionService->getPublicSectionProducts($exhibition, $section, (int) ($request->validated('offset') ?? 0), (int) ($request->validated('limit') ?? 20))
            : null;
        if ($result === null) {
            return ResponseHelper::notFound('messages.exhibitions.not_found', [], 'sirsoft-ecommerce');
        }

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibitions.fetched', [
            'products' => ProductListResource::collection($result['products'])->resolve($request),
            'has_more' => $result['has_more'],
            'products_count' => $result['products_count'],
        ]);
    }

    /**
     * 본문 스타일 파일 — 보이는 기획전의 가둔 스타일을 그 로케일로 이어 붙인다 (조회수를 올리지 않는다)
     *
     * 페이지 안 `<style>` 요소는 코어 CSP 가 막으므로 같은 출처의 스타일 파일로 낸다. 주소의 `v` 가 바뀌면 새로 받는다.
     *
     * @param  PublicExhibitionShowRequest  $request  요청 (`locale`·`v`)
     * @param  string  $slug  주소 식별자
     * @return Response|JsonResponse CSS 또는 404
     */
    public function stylesheet(PublicExhibitionShowRequest $request, string $slug): Response|JsonResponse
    {
        $exhibition = $this->exhibitionService->findPublicBySlug($slug);
        if ($exhibition === null) {
            return ResponseHelper::notFound('messages.exhibitions.not_found', [], 'sirsoft-ecommerce');
        }

        $css = $this->exhibitionService->getPublicStylesheet($exhibition, $request->validated('locale'));

        // 유형 선언·nosniff 는 코어 헬퍼가 붙인다. 캐시 키(?v=)는 이 통로가 소유하므로 캐싱 헤더만 여기서 단다.
        $response = $this->inlineContentResponse($css, 'text/css; charset=utf-8');
        $response->headers->set('Cache-Control', $request->validated('v') !== null ? 'public, max-age=31536000, immutable' : 'public, max-age=300');

        return $response;
    }
}
