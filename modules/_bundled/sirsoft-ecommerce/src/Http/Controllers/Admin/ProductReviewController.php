<?php

namespace Modules\Sirsoft\Ecommerce\Http\Controllers\Admin;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\AdminReviewListRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\BulkReviewRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\StoreReviewReplyRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\UpdateReviewStatusRequest;
use Modules\Sirsoft\Ecommerce\Http\Resources\ProductReviewResource;
use Modules\Sirsoft\Ecommerce\Models\ProductReview;
use Modules\Sirsoft\Ecommerce\Services\ProductReviewService;
use Modules\Sirsoft\Ecommerce\Support\MemberDisplayName;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 상품 리뷰 관리 컨트롤러 (관리자)
 *
 * 관리자가 상품 리뷰를 관리할 수 있는 기능을 제공합니다.
 */
class ProductReviewController extends AdminBaseController
{
    /**
     * @param  ProductReviewService  $reviewService  상품 리뷰 서비스
     */
    public function __construct(
        private ProductReviewService $reviewService
    ) {}

    /**
     * 리뷰 목록 조회
     *
     * @param  AdminReviewListRequest  $request  목록 조회 요청
     * @return JsonResponse 리뷰 목록 JSON 응답
     */
    public function index(AdminReviewListRequest $request): JsonResponse
    {
        try {
            $filters = $request->validated();
            $perPage = (int) ($filters['per_page'] ?? 20);
            $reviews = $this->reviewService->getAdminList($filters, $perPage);

            // 행마다 작성자와 답변 관리자의 표시 이름을 계산하기 전에 필요한 값을 한 번에 읽어 둔다.
            MemberDisplayName::preloadRelations($reviews, ['user', 'replyAdmin'], MemberDisplayName::AREA_ADMIN, $request);

            // 목록 수준 능력 키 — 일괄 상태 변경·행 선택을 잠그는 근거다(행이 0 건이어도 정해야 한다).
            // 식별자는 행 Resource 의 abilityMap 과 같다(일괄 상태 변경 = reviews.update, 삭제 = reviews.delete).
            return ResponseHelper::moduleSuccess(
                'sirsoft-ecommerce',
                'messages.reviews.fetch_success',
                ProductReviewResource::collection($reviews)
                    ->additional([
                        'abilities' => ProductReviewResource::collectionAbilities($request->user()),
                        // 「승인 대기 N건」 빠른 필터 — 지금 건 필터와 관계없는 전체 건수다
                        'meta' => ['pending_count' => $this->reviewService->countPending()],
                    ])
                    ->response()->getData(true)
            );
        } catch (AccessDeniedHttpException $e) {
            return ResponseHelper::forbidden('auth.scope_denied');
        } catch (Exception $e) {
            return ResponseHelper::moduleError(
                'sirsoft-ecommerce',
                'messages.reviews.fetch_failed',
                500
            );
        }
    }

    /**
     * 리뷰 상세 조회
     *
     * @param  ProductReview  $review  조회할 리뷰 모델
     * @return JsonResponse 리뷰 상세 JSON 응답
     */
    public function show(ProductReview $review): JsonResponse
    {
        try {
            $review->load(['user', 'product', 'images', 'replyAdmin', 'orderOption.order']);

            return ResponseHelper::moduleSuccess(
                'sirsoft-ecommerce',
                'messages.reviews.fetch_success',
                new ProductReviewResource($review)
            );
        } catch (AccessDeniedHttpException $e) {
            return ResponseHelper::forbidden('auth.scope_denied');
        } catch (Exception $e) {
            return ResponseHelper::moduleError(
                'sirsoft-ecommerce',
                'messages.reviews.fetch_failed',
                500
            );
        }
    }

    /**
     * 리뷰 상태 변경
     *
     * @param  UpdateReviewStatusRequest  $request  상태 변경 요청
     * @param  ProductReview  $review  대상 리뷰 모델
     * @return JsonResponse 상태 변경 결과 JSON 응답
     */
    public function updateStatus(UpdateReviewStatusRequest $request, ProductReview $review): JsonResponse
    {
        try {
            $updated = $this->reviewService->updateStatus($review, $request->validated('status'), $request->validated('reject_reason'));

            return ResponseHelper::moduleSuccess(
                'sirsoft-ecommerce',
                'messages.reviews.updated',
                new ProductReviewResource($updated)
            );
        } catch (AccessDeniedHttpException $e) {
            return ResponseHelper::forbidden('auth.scope_denied');
        } catch (Exception $e) {
            return ResponseHelper::moduleError(
                'sirsoft-ecommerce',
                'messages.reviews.update_failed',
                500
            );
        }
    }

    /**
     * 판매자 답변 등록/수정
     *
     * @param  StoreReviewReplyRequest  $request  답변 작성 요청
     * @param  ProductReview  $review  대상 리뷰 모델
     * @return JsonResponse 답변 저장 결과 JSON 응답
     */
    public function storeReply(StoreReviewReplyRequest $request, ProductReview $review): JsonResponse
    {
        try {
            $adminId = Auth::id();
            $updated = $this->reviewService->saveReply($review, $adminId, $request->validated());

            return ResponseHelper::moduleSuccess(
                'sirsoft-ecommerce',
                'messages.reviews.reply_saved',
                new ProductReviewResource($updated)
            );
        } catch (AccessDeniedHttpException $e) {
            return ResponseHelper::forbidden('auth.scope_denied');
        } catch (Exception $e) {
            return ResponseHelper::moduleError(
                'sirsoft-ecommerce',
                'messages.reviews.reply_save_failed',
                500
            );
        }
    }

    /**
     * 판매자 답변 삭제
     *
     * @param  ProductReview  $review  대상 리뷰 모델
     * @return JsonResponse 답변 삭제 결과 JSON 응답
     */
    public function destroyReply(ProductReview $review): JsonResponse
    {
        try {
            $updated = $this->reviewService->deleteReply($review);

            return ResponseHelper::moduleSuccess(
                'sirsoft-ecommerce',
                'messages.reviews.reply_deleted',
                new ProductReviewResource($updated)
            );
        } catch (AccessDeniedHttpException $e) {
            return ResponseHelper::forbidden('auth.scope_denied');
        } catch (Exception $e) {
            return ResponseHelper::moduleError(
                'sirsoft-ecommerce',
                'messages.reviews.reply_delete_failed',
                500
            );
        }
    }

    /**
     * 리뷰 삭제
     *
     * @param  ProductReview  $review  삭제할 리뷰 모델
     * @return JsonResponse 삭제 결과 JSON 응답
     */
    public function destroy(ProductReview $review): JsonResponse
    {
        try {
            $reviewId = $review->id;
            $review->load('images');
            $this->reviewService->deleteReview($review);

            return ResponseHelper::moduleSuccess(
                'sirsoft-ecommerce',
                'messages.reviews.deleted',
                ['deleted' => true]
            );
        } catch (AccessDeniedHttpException $e) {
            return ResponseHelper::forbidden('auth.scope_denied');
        } catch (Exception $e) {
            return ResponseHelper::moduleError(
                'sirsoft-ecommerce',
                'messages.reviews.delete_failed',
                500
            );
        }
    }

    /**
     * 리뷰 일괄 처리 (삭제/상태변경)
     *
     * @param  BulkReviewRequest  $request  일괄 처리 요청
     * @return JsonResponse 일괄 처리 결과 JSON 응답
     */
    public function bulk(BulkReviewRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $ids = $validated['ids'];
            $action = $validated['action'];

            if ($action === 'delete') {
                $count = $this->reviewService->bulkDelete($ids);

                return ResponseHelper::moduleSuccess(
                    'sirsoft-ecommerce',
                    'messages.reviews.bulk_deleted',
                    ['deleted_count' => $count]
                );
            }

            // change_status
            $count = $this->reviewService->bulkUpdateStatus($ids, $validated['status'], $validated['reject_reason'] ?? null);

            return ResponseHelper::moduleSuccess(
                'sirsoft-ecommerce',
                'messages.reviews.bulk_updated',
                ['updated_count' => $count]
            );
        } catch (AccessDeniedHttpException $e) {
            return ResponseHelper::forbidden('auth.scope_denied');
        } catch (Exception $e) {
            return ResponseHelper::moduleError(
                'sirsoft-ecommerce',
                'messages.reviews.bulk_failed',
                500
            );
        }
    }
}
