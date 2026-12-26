<?php

namespace Modules\Sirsoft\Ecommerce\Http\Controllers\Admin;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\ReorderExhibitionCategoriesRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\StoreExhibitionCategoryRequest;
use Modules\Sirsoft\Ecommerce\Http\Resources\ExhibitionCategoryResource;
use Modules\Sirsoft\Ecommerce\Services\ExhibitionCategoryService;

/**
 * 관리자 기획전 분류 컨트롤러 — 기획전 목록의 [분류 관리] 창
 */
class ExhibitionCategoryController extends AdminBaseController
{
    /**
     * 서비스를 주입받습니다.
     *
     * @param  ExhibitionCategoryService  $categoryService  기획전 분류 서비스
     */
    public function __construct(
        private ExhibitionCategoryService $categoryService,
    ) {
        parent::__construct();
    }

    /**
     * 분류 목록 (순서대로, 사용 끔 포함)
     *
     * @return JsonResponse 목록 응답
     */
    public function index(): JsonResponse
    {
        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibition_categories.fetched', ExhibitionCategoryResource::collection($this->categoryService->list()));
    }

    /**
     * 분류 추가
     *
     * @param  StoreExhibitionCategoryRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function store(StoreExhibitionCategoryRequest $request): JsonResponse
    {
        $category = $this->categoryService->create($request->validated());

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibition_categories.created', new ExhibitionCategoryResource($category), 201);
    }

    /**
     * 분류 수정 (이름·사용 여부)
     *
     * @param  StoreExhibitionCategoryRequest  $request  요청
     * @param  int  $category  분류 ID
     * @return JsonResponse 응답
     */
    public function update(StoreExhibitionCategoryRequest $request, int $category): JsonResponse
    {
        $model = $this->categoryService->find($category);
        if ($model === null) {
            return ResponseHelper::notFound('messages.exhibition_categories.not_found', [], 'sirsoft-ecommerce');
        }

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibition_categories.updated', new ExhibitionCategoryResource($this->categoryService->update($model, $request->validated())));
    }

    /**
     * 분류 삭제 — 그 분류의 기획전은 분류 없음이 된다
     *
     * @param  int  $category  분류 ID
     * @return JsonResponse 응답
     */
    public function destroy(int $category): JsonResponse
    {
        $model = $this->categoryService->find($category);
        if ($model === null) {
            return ResponseHelper::notFound('messages.exhibition_categories.not_found', [], 'sirsoft-ecommerce');
        }

        $this->categoryService->delete($model);

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibition_categories.deleted', ['id' => $category]);
    }

    /**
     * 분류 순서 저장
     *
     * @param  ReorderExhibitionCategoriesRequest  $request  요청
     * @return JsonResponse 응답 (저장 뒤 목록)
     */
    public function reorder(ReorderExhibitionCategoriesRequest $request): JsonResponse
    {
        $list = $this->categoryService->reorder(array_map('intval', (array) $request->validated('ids')));

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibition_categories.reordered', ExhibitionCategoryResource::collection($list));
    }
}
