<?php

// audit:allow api-doc-coverage reason: 요청·응답 계약 불변 — 컨트롤러가 저장소 대신 서비스를 부르도록 계층만 정리(경로·파라미터·응답 모양·상태 코드 무변경, api:docgen --check drift 없음)

namespace Modules\Sirsoft\Ecommerce\Http\Controllers\Admin;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\AdminWishlistBulkDeleteRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\AdminWishlistListRequest;
use Modules\Sirsoft\Ecommerce\Http\Resources\AdminWishlistCollection;
use Modules\Sirsoft\Ecommerce\Services\ProductWishlistService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 관리자 찜 관리 컨트롤러
 *
 * 전 회원의 찜을 한 화면에서 조회하고 개별·일괄 삭제합니다.
 * 회원 소유 데이터라 회원 상세에서 `user_uuid` 를 달고 넘어오는 경로가 있다 —
 * 없는 uuid 는 빈 결과로 답한다(필터를 무시하고 전체를 보여주면 남의 데이터가 뜬다). 그 해석은
 * 서비스(`ProductWishlistService::paginateForAdminWithMemberFilter()`)가 맡는다.
 */
class AdminWishlistController extends AdminBaseController
{
    /**
     * @param  ProductWishlistService  $wishlistService  도메인 서비스
     */
    public function __construct(
        private ProductWishlistService $wishlistService,
    ) {
        parent::__construct();
    }

    /**
     * 목록을 조회합니다.
     *
     * @param  AdminWishlistListRequest  $request  목록 조회 요청
     * @return JsonResponse 목록 응답
     */
    public function index(AdminWishlistListRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $perPage = (int) ($filters['per_page'] ?? 20);

        $rows = $this->wishlistService->paginateForAdminWithMemberFilter($filters, $perPage);

        return ResponseHelper::moduleSuccess(
            'sirsoft-ecommerce',
            'messages.wishlist.admin_list_retrieved',
            (new AdminWishlistCollection($rows))->toArray($request)
        );
    }

    /**
     * 한 건을 삭제합니다 (소유자 무관).
     *
     * @param  int  $id  행 ID
     * @return JsonResponse 삭제 결과
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $deleted = $this->wishlistService->deleteByAdmin($id);
        } catch (AccessDeniedHttpException $e) {
            return ResponseHelper::forbidden('auth.scope_denied');
        }

        if (! $deleted) {
            return ResponseHelper::notFound('common.not_found');
        }

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.wishlist.admin_deleted');
    }

    /**
     * 선택한 행을 일괄 삭제합니다 (소유자 무관).
     *
     * @param  AdminWishlistBulkDeleteRequest  $request  ID 목록 검증 요청
     * @return JsonResponse 삭제 결과 (deleted_count)
     */
    public function bulkDestroy(AdminWishlistBulkDeleteRequest $request): JsonResponse
    {
        $ids = array_map('intval', $request->validated()['ids']);
        try {
            $count = $this->wishlistService->bulkDeleteByAdmin($ids);
        } catch (AccessDeniedHttpException $e) {
            return ResponseHelper::forbidden('auth.scope_denied');
        }

        return ResponseHelper::moduleSuccess(
            'sirsoft-ecommerce',
            'messages.wishlist.admin_bulk_deleted',
            ['deleted_count' => $count],
            200,
            // :count 자리표시자는 messageParams 로만 채워진다 — 빼면 토스트에
            // 「:count개를 삭제했습니다」 가 그대로 뜬다(2026-09-15 브라우저 실측).
            ['count' => $count]
        );
    }
}
