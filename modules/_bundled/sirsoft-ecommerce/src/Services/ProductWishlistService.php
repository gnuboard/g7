<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Contracts\Repositories\UserRepositoryInterface;
use App\Extension\HookManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductWishlistRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Support\MemberDisplayName;
use Modules\Sirsoft\Ecommerce\Traits\ReappliesPermissionScope;

/**
 * 상품 찜 서비스
 */
class ProductWishlistService
{
    use ReappliesPermissionScope;

    /**
     * ProductWishlistService 생성자
     *
     * @param  ProductWishlistRepositoryInterface  $repository  찜 리포지토리
     * @param  UserRepositoryInterface  $userRepository  코어 사용자 리포지토리 (관리자 목록 회원 필터 uuid 해석)
     */
    public function __construct(
        protected ProductWishlistRepositoryInterface $repository,
        protected UserRepositoryInterface $userRepository,
    ) {}

    /**
     * 찜 토글 (추가/제거)
     *
     * @param  int  $userId  사용자 ID
     * @param  int  $productId  상품 ID
     * @return array{added: bool}
     */
    public function toggle(int $userId, int $productId): array
    {
        HookManager::doAction('sirsoft-ecommerce.wishlist.before_toggle', $userId, $productId);

        $result = $this->repository->toggle($userId, $productId);

        HookManager::doAction('sirsoft-ecommerce.wishlist.after_toggle', $userId, $productId, $result['added']);

        return $result;
    }

    /**
     * 사용자의 찜 목록 조회
     *
     * @param  int  $userId  사용자 ID
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator
     */
    public function getByUser(int $userId, int $perPage = 20): LengthAwarePaginator
    {
        $page = $this->repository->getByUser($userId, $perPage);

        // 찜 카드도 목록 카드처럼 판매가 할인 후 가격·등급 제한을 싣는다 (찜은 본인 기준)
        $products = collect($page->items())->map(fn ($wishlist) => $wishlist->product)->filter()->values();
        if ($products->isNotEmpty()) {
            app(PriceQuoteService::class)->attach($products, $userId);
        }

        return $page;
    }

    /**
     * 찜 삭제
     *
     * @param  int  $id  찜 ID
     * @param  int  $userId  사용자 ID (소유권 확인)
     * @return bool
     */
    public function destroy(int $id, int $userId): bool
    {
        return $this->repository->deleteByIdAndUser($id, $userId);
    }

    /**
     * 찜 여부 확인
     *
     * @param  int  $userId  사용자 ID
     * @param  int  $productId  상품 ID
     * @return bool
     */
    public function isWishlisted(int $userId, int $productId): bool
    {
        return $this->repository->isWishlisted($userId, $productId);
    }

    /**
     * 사용자가 찜한 상품 ID 목록 조회
     *
     * @param  int  $userId  사용자 ID
     * @param  array  $productIds  확인할 상품 ID 배열
     * @return array 찜한 상품 ID 배열
     */
    public function getWishlistedProductIds(int $userId, array $productIds): array
    {
        return $this->repository->getWishlistedProductIds($userId, $productIds);
    }

    /**
     * 관리자용 전 회원 찜 목록을 조회합니다.
     *
     * @param  array<string, mixed>  $filters  필터 (검색 대상·검색어·회원·기간·정렬)
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator 페이지네이션된 목록
     */
    public function paginateForAdmin(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        return $this->repository->paginateForAdmin($filters, $perPage);
    }

    /**
     * 관리자 목록의 회원 필터(`user_id` / `user_uuid`)를 회원 ID 로 해석해 전 회원 찜 목록을 조회합니다.
     *
     * 회원 소유 데이터라 회원 상세에서 `user_uuid` 를 달고 넘어오는 경로가 있다. 해석 규칙은 예전에
     * 컨트롤러에 있었다(컨트롤러는 저장소를 직접 주입받지 않는다).
     *
     * @param  array<string, mixed>  $filters  검증된 필터
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator 페이지네이션된 목록
     */
    public function paginateForAdminWithMemberFilter(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $filters['user_id'] = $this->resolveAdminFilterUserId($filters);

        return $this->paginateForAdmin($filters, $perPage);
    }

    /**
     * 회원 필터를 user_id 로 해석합니다.
     *
     * user_uuid 가 왔는데 그런 회원이 없으면 -1 을 돌려 빈 결과를 만든다 — 필터를 무시하고
     * 전체를 보여주면 "이 회원의 데이터" 를 요청한 화면에 남의 데이터가 뜬다.
     *
     * @param  array<string, mixed>  $filters  검증된 필터
     * @return int|null 회원 ID (필터 없으면 null)
     */
    private function resolveAdminFilterUserId(array $filters): ?int
    {
        if (! empty($filters['user_id'])) {
            return (int) $filters['user_id'];
        }

        if (empty($filters['user_uuid'])) {
            return null;
        }

        return (int) ($this->userRepository->findByUuid((string) $filters['user_uuid'])?->id ?? -1);
    }

    /**
     * 관리자가 찜 한 건을 삭제합니다 (소유자 무관).
     *
     * @param  int  $id  행 ID
     * @return bool 삭제 성공 여부
     */
    public function deleteByAdmin(int $id): bool
    {
        $row = $this->repository->findByIds([$id])->first();
        if ($row === null) {
            return false;
        }

        // 라우트가 `{id}` 라 미들웨어 스코프 검사가 돌지 않는다 — `wishlists.manage` 범위를 재적용
        $this->assertWithinScope($row, 'sirsoft-ecommerce.wishlists.manage');

        return $this->repository->deleteById($id);
    }

    /**
     * 관리자가 찜를 일괄 삭제합니다 (소유자 무관).
     *
     * 훅을 루프 앞뒤로 한 번씩만 발화한다 — 항목마다 발화하면 활동 로그가 폭주하고,
     * IDV 같은 before 훅 소비자가 루프 중간에 끼어들어 앞부분만 지워진 상태가 된다.
     *
     * @param  array<int, int>  $ids  행 ID 목록
     * @return int 실제로 삭제된 건수
     */
    public function bulkDeleteByAdmin(array $ids): int
    {
        // 스냅샷은 삭제 «전» 에 뜬다 — 찜은 소프트 삭제가 아니라 지우고 나면 행이 사라져
        // 활동 로그에 남은 id 로는 「누구의 무엇」을 되짚을 수 없다(배송정책 선례와 동형).
        $rows = $this->repository->findByIds($ids);

        // 정적 경로라 미들웨어 스코프 검사가 돌지 않는다 — 대상 전량이 `wishlists.manage` 범위 안이어야 한다(전량 거부)
        $this->assertAllWithinScope($rows, 'sirsoft-ecommerce.wishlists.manage');

        $snapshots = $rows
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'user_id' => $row->user_id !== null ? (int) $row->user_id : null,
                'user_uuid' => $row->user?->uuid,
                // 활동 로그에 남는 이름은 삭제 시점의 이커머스 관리자 영역 표시 이름이다(기록물 — 이미 남은 기록은 바꾸지 않는다)
                'user_name' => MemberDisplayName::name($row->user),
                'product_id' => $row->product_id !== null ? (int) $row->product_id : null,
                'product_name' => $row->product?->getLocalizedName(),
            ])
            ->all();

        HookManager::doAction('sirsoft-ecommerce.wishlist.before_bulk_delete', $ids);

        $count = $this->repository->bulkDelete($ids);

        HookManager::doAction('sirsoft-ecommerce.wishlist.after_bulk_delete', $ids, $count, $snapshots);

        return $count;
    }

    /**
     * 회원의 찜 건수를 조회합니다 (회원 상세 요약용).
     *
     * @param  int  $userId  회원 ID
     * @return int 건수
     */
    public function countByUserForAdmin(int $userId): int
    {
        return $this->repository->countByUser($userId);
    }
}
