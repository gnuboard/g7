<?php

namespace Modules\Sirsoft\Ecommerce\Http\Controllers\Admin;

use App\Exceptions\ContentMediaLimitExceededException;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\BulkDeleteExhibitionsRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\BulkUpdateExhibitionVisibilityRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\ExhibitionListRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\StoreExhibitionRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\UpdateExhibitionRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\UploadExhibitionImageRequest;
use Modules\Sirsoft\Ecommerce\Http\Resources\ExhibitionCollection;
use Modules\Sirsoft\Ecommerce\Http\Resources\ExhibitionResource;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Services\ExhibitionImageService;
use Modules\Sirsoft\Ecommerce\Services\ExhibitionService;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\ZeroPriceDiscountChecker;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 관리자 기획전 컨트롤러
 */
class ExhibitionController extends AdminBaseController
{
    /**
     * 서비스를 주입받습니다.
     *
     * @param  ExhibitionService  $exhibitionService  기획전 서비스
     * @param  ExhibitionImageService  $imageService  기획전 이미지 서비스
     * @param  ZeroPriceDiscountChecker  $zeroPriceChecker  0원 할인 판정
     */
    public function __construct(
        private ExhibitionService $exhibitionService,
        private ExhibitionImageService $imageService,
        private ZeroPriceDiscountChecker $zeroPriceChecker,
    ) {
        parent::__construct();
    }

    /**
     * 기획전 목록
     *
     * @param  ExhibitionListRequest  $request  목록 요청
     * @return JsonResponse 목록 응답
     */
    public function index(ExhibitionListRequest $request): JsonResponse
    {
        try {
            $page = $this->exhibitionService->getList($request->validated());

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibitions.fetched', (new ExhibitionCollection($page))->toArray($request));
        } catch (\Exception $e) {
            Log::error('admin.exhibitions.index failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.exhibitions.fetch_failed', 500);
        }
    }

    /**
     * 기획전 상세 (수정 폼)
     *
     * @param  int  $exhibition  기획전 ID
     * @return JsonResponse 상세 응답
     */
    public function show(int $exhibition): JsonResponse
    {
        try {
            $model = $this->exhibitionService->find($exhibition);
            if ($model === null) {
                return ResponseHelper::notFound('messages.exhibitions.not_found', [], 'sirsoft-ecommerce');
            }

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibitions.fetched', new ExhibitionResource($model));
        } catch (AccessDeniedHttpException $e) {
            return ResponseHelper::forbidden('auth.scope_denied');
        }
    }

    /**
     * 기획전 등록
     *
     * @param  StoreExhibitionRequest  $request  등록 요청
     * @return JsonResponse 등록 응답 (warnings.dropped_styles 포함)
     */
    public function store(StoreExhibitionRequest $request): JsonResponse
    {
        try {
            if (($warning = $this->zeroPriceWarning($request)) !== null) {
                return $warning;
            }

            $result = $this->exhibitionService->create($request->toServiceData());

            return $this->saved($result, 'messages.exhibitions.created', 201);
        } catch (ContentMediaLimitExceededException $e) {
            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.exhibitions.create_failed', 422, ['content' => [$e->getMessage()]]);
        } catch (\Exception $e) {
            Log::error('admin.exhibitions.store failed', ['exception' => $e::class, 'message' => $e->getMessage(), 'file' => $e->getFile().':'.$e->getLine()]);

            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.exhibitions.create_failed', 500);
        }
    }

    /**
     * 기획전 수정
     *
     * @param  UpdateExhibitionRequest  $request  수정 요청
     * @param  int  $exhibition  기획전 ID
     * @return JsonResponse 수정 응답 (warnings.dropped_styles 포함)
     */
    public function update(UpdateExhibitionRequest $request, int $exhibition): JsonResponse
    {
        try {
            $model = $this->exhibitionService->findForAdmin($exhibition);
            if ($model === null) {
                return ResponseHelper::notFound('messages.exhibitions.not_found', [], 'sirsoft-ecommerce');
            }

            if (($warning = $this->zeroPriceWarning($request)) !== null) {
                return $warning;
            }

            $result = $this->exhibitionService->update($model, $request->toServiceData());

            return $this->saved($result, 'messages.exhibitions.updated', 200);
        } catch (AccessDeniedHttpException $e) {
            return ResponseHelper::forbidden('auth.scope_denied');
        } catch (ContentMediaLimitExceededException $e) {
            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.exhibitions.update_failed', 422, ['content' => [$e->getMessage()]]);
        } catch (\Exception $e) {
            Log::error('admin.exhibitions.update failed', ['exception' => $e::class, 'message' => $e->getMessage(), 'file' => $e->getFile().':'.$e->getLine()]);

            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.exhibitions.update_failed', 500);
        }
    }

    /**
     * 기획전 삭제
     *
     * @param  int  $exhibition  기획전 ID
     * @return JsonResponse 삭제 응답
     */
    public function destroy(int $exhibition): JsonResponse
    {
        try {
            $model = $this->exhibitionService->findForAdmin($exhibition);
            if ($model === null) {
                return ResponseHelper::notFound('messages.exhibitions.not_found', [], 'sirsoft-ecommerce');
            }

            $this->exhibitionService->delete($model);

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibitions.deleted', ['id' => $exhibition]);
        } catch (AccessDeniedHttpException $e) {
            return ResponseHelper::forbidden('auth.scope_denied');
        } catch (\Exception $e) {
            Log::error('admin.exhibitions.destroy failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.exhibitions.delete_failed', 500);
        }
    }

    /**
     * 기획전 일괄 노출 켬/끔 (목록에서 체크한 기획전)
     *
     * @param  BulkUpdateExhibitionVisibilityRequest  $request  일괄 노출 요청
     * @return JsonResponse 응답 (`updated` = 실제로 바뀐 기획전 수)
     */
    public function bulkUpdateVisibility(BulkUpdateExhibitionVisibilityRequest $request): JsonResponse
    {
        try {
            $count = $this->exhibitionService->bulkUpdateVisibility(
                array_map('intval', $request->validated('ids')),
                (bool) $request->validated('is_visible'),
            );

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibitions.bulk_visibility_updated', ['updated' => $count], 200, ['count' => $count]);
        } catch (AccessDeniedHttpException $e) {
            return ResponseHelper::forbidden('auth.scope_denied');
        } catch (\Exception $e) {
            Log::error('admin.exhibitions.bulk_visibility failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.exhibitions.bulk_visibility_failed', 500);
        }
    }

    /**
     * 기획전 일괄 삭제 (목록에서 체크한 기획전 — 하나라도 실패하면 모두 되돌린다)
     *
     * @param  BulkDeleteExhibitionsRequest  $request  일괄 삭제 요청
     * @return JsonResponse 응답 (`deleted` = 지운 기획전 수)
     */
    public function bulkDestroy(BulkDeleteExhibitionsRequest $request): JsonResponse
    {
        try {
            $count = $this->exhibitionService->bulkDelete(array_map('intval', $request->validated('ids')));

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibitions.bulk_deleted', ['deleted' => $count], 200, ['count' => $count]);
        } catch (AccessDeniedHttpException $e) {
            return ResponseHelper::forbidden('auth.scope_denied');
        } catch (\Exception $e) {
            Log::error('admin.exhibitions.bulk_delete failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.exhibitions.bulk_delete_failed', 500);
        }
    }

    /**
     * 기획전 이미지 업로드 (자리마다 1장 — 같은 자리의 앞 이미지는 지운다)
     *
     * @param  UploadExhibitionImageRequest  $request  업로드 요청
     * @return JsonResponse 이미지 응답
     */
    public function uploadImage(UploadExhibitionImageRequest $request): JsonResponse
    {
        try {
            $exhibitionId = $request->validated('exhibition_id');
            $image = $this->imageService->upload(
                $request->file('file'),
                (string) $request->validated('collection'),
                $exhibitionId !== null ? (int) $exhibitionId : null,
                $request->validated('temp_key'),
                $request->validated('section_key'),
            );

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibitions.image_uploaded', [
                'id' => (int) $image->id,
                'hash' => $image->hash,
                'collection' => $image->collection,
                'original_filename' => $image->original_filename,
                'mime_type' => $image->mime_type,
                'size' => (int) $image->file_size,
                'download_url' => $image->download_url,
                'preview_url' => $image->preview_url,
                'is_image' => true,
                'temp_key' => $image->temp_key,
                'section_key' => $image->section_key,
            ], 201);
        } catch (\Exception $e) {
            Log::error('admin.exhibitions.images.upload failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.exhibitions.image_upload_failed', 500);
        }
    }

    /**
     * 기획전 이미지 삭제
     *
     * @param  int  $id  이미지 ID
     * @return JsonResponse 삭제 응답
     */
    public function deleteImage(int $id): JsonResponse
    {
        if (! $this->imageService->delete($id)) {
            return ResponseHelper::notFound('messages.exhibitions.image_not_found', [], 'sirsoft-ecommerce');
        }

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.exhibitions.image_deleted', ['id' => $id]);
    }

    /**
     * 저장 응답 — 정책으로 빠진 스타일 수를 warnings 에 싣는다.
     *
     * @param  array{exhibition: Exhibition, dropped_styles: int}  $result  저장 결과
     * @param  string  $messageKey  성공 메시지 키
     * @param  int  $status  상태 코드
     * @return JsonResponse 응답
     */
    private function saved(array $result, string $messageKey, int $status): JsonResponse
    {
        $exhibition = $this->exhibitionService->find((int) $result['exhibition']->id);
        $data = (new ExhibitionResource($exhibition))->resolve(request());
        $data['warnings'] = $result['dropped_styles'] > 0
            ? ['dropped_styles' => $result['dropped_styles'], 'message' => __('sirsoft-ecommerce::messages.exhibitions.styles_dropped', ['count' => $result['dropped_styles']])]
            : null;

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', $messageKey, $data, $status);
    }

    /**
     * 할인으로 0원이 되는 상품이 있으면 저장하지 않고 알리는 응답을 만듭니다.
     *
     * 요청이 `zero_price_check` 를 켰을 때만 본다 — 켜지 않은 요청(기존 API 호출, 확인 창에서 다시 보낸 저장)은 그대로 저장한다.
     *
     * @param  StoreExhibitionRequest  $request  저장 요청
     * @return JsonResponse|null 409 응답 (`errors.zero_price`), 저장해도 되면 null
     */
    private function zeroPriceWarning(StoreExhibitionRequest $request): ?JsonResponse
    {
        if (! $request->boolean('zero_price_check')) {
            return null;
        }
        $result = $this->zeroPriceChecker->forExhibition($request->validated('discount'), (array) $request->validated('sections', []));

        return $result['count'] > 0
            ? ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.zero_price_discount_found', 409, ['zero_price' => $result])
            : null;
    }
}
