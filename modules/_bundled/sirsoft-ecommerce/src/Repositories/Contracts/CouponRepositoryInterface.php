<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueCondition;
use Modules\Sirsoft\Ecommerce\Models\Coupon;

/**
 * 쿠폰 Repository 인터페이스
 */
interface CouponRepositoryInterface
{
    /**
     * 쿠폰 목록 조회 (페이지네이션)
     *
     * @param  array  $filters  필터 조건
     * @param  int  $perPage  페이지당 항목 수
     * @param  array  $with  Eager loading 관계
     * @return LengthAwarePaginator
     */
    public function paginate(array $filters = [], int $perPage = 10, array $with = []): LengthAwarePaginator;

    /**
     * ID로 쿠폰 조회
     *
     * @param  int  $id  쿠폰 ID
     * @param  array  $with  Eager loading 관계
     * @return Coupon|null
     */
    public function findById(int $id, array $with = []): ?Coupon;

    /**
     * 쿠폰 생성
     *
     * @param  array  $data  쿠폰 데이터
     * @return Coupon
     */
    public function create(array $data): Coupon;

    /**
     * 쿠폰 수정
     *
     * @param  int  $id  쿠폰 ID
     * @param  array  $data  수정 데이터
     * @return Coupon
     */
    public function update(int $id, array $data): Coupon;

    /**
     * 쿠폰 삭제
     *
     * @param  int  $id  쿠폰 ID
     * @return bool
     */
    public function delete(int $id): bool;

    /**
     * 일괄 발급상태 변경
     *
     * @param  array  $ids  쿠폰 ID 배열
     * @param  string  $issueStatus  발급상태
     * @return int 변경된 레코드 수
     */
    public function bulkUpdateIssueStatus(array $ids, string $issueStatus): int;

    /**
     * 발급 내역 조회 (페이지네이션)
     *
     * @param  int  $couponId  쿠폰 ID
     * @param  array  $filters  필터 조건
     * @param  int  $perPage  페이지당 항목 수
     * @return LengthAwarePaginator
     */
    public function getIssues(int $couponId, array $filters = [], int $perPage = 10): LengthAwarePaginator;

    /**
     * 발급 수량 증가
     *
     * @param  int  $couponId  쿠폰 ID
     * @param  int  $count  증가 수량
     * @return void
     */
    public function incrementIssuedCount(int $couponId, int $count = 1): void;

    /**
     * 발급 수량 감소 (발급취소 시 복원)
     *
     * @param  int  $couponId  쿠폰 ID
     * @param  int  $count  감소 수량
     * @return void
     */
    public function decrementIssuedCount(int $couponId, int $count = 1): void;

    /**
     * 적용 상품 동기화
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  array  $products  상품 데이터 [['id' => 1, 'type' => 'include'], ...]
     * @return void
     */
    public function syncProducts(Coupon $coupon, array $products): void;

    /**
     * 적용 카테고리 동기화
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  array  $categories  카테고리 데이터 [['id' => 1, 'type' => 'include'], ...]
     * @return void
     */
    public function syncCategories(Coupon $coupon, array $categories): void;

    /**
     * 다운로드 가능한 쿠폰 목록 조회
     *
     * issue_method=download, issue_condition=manual, issue_status=issuing,
     * 발급기간 내, 수량 남음, valid_to 미만료 조건으로 필터링합니다.
     *
     * 대상 등급이 정해진 쿠폰은 보는 사람의 등급이 대상일 때만 들어간다(비회원·다른 등급에게는 숨긴다).
     *
     * @param  int|null  $perPage  페이지당 항목 수 (null이면 전체 조회)
     * @param  int|null  $viewerGradeId  보는 회원의 지금 등급 ID (비회원·등급 없음 null)
     * @return LengthAwarePaginator|Collection
     */
    public function getDownloadableCoupons(?int $perPage = null, ?int $viewerGradeId = null): LengthAwarePaginator|Collection;

    /**
     * 지정한 쿠폰 중 지금 받을 수 있는 다운로드 쿠폰만 보낸 순서로 조회합니다.
     *
     * 조건은 {@see self::getDownloadableCoupons()} 와 같다.
     *
     * @param  array<int, int>  $ids  쿠폰 ID (배열 순서가 진열 순서)
     * @param  int|null  $viewerGradeId  보는 회원의 지금 등급 ID (비회원·등급 없음 null)
     * @return Collection 쿠폰 컬렉션
     */
    public function getDownloadableCouponsByIds(array $ids, ?int $viewerGradeId = null): Collection;

    /**
     * 받을 수 있는 쿠폰 가운데 이 회원이 아직 한 장도 받지 않은 쿠폰 수를 셉니다.
     *
     * 조건은 {@see self::getDownloadableCoupons()} 와 같다.
     *
     * @param  int  $userId  회원 ID
     * @param  int|null  $viewerGradeId  보는 회원의 지금 등급 ID (등급 없음 null)
     * @return int 아직 받지 않은 쿠폰 수
     */
    public function countReceivableCoupons(int $userId, ?int $viewerGradeId = null): int;

    /**
     * 잠금과 함께 쿠폰 조회 (동시성 처리용)
     *
     * @param  int  $id  쿠폰 ID
     * @return Coupon|null
     */
    public function findByIdForUpdate(int $id): ?Coupon;

    /**
     * ID 목록으로 쿠폰을 조회하고 ID 키 맵으로 반환합니다 (bulk activity log lookup).
     *
     * @param  array<int, int>  $ids  쿠폰 ID 목록
     * @return Collection<int, Coupon>
     */
    public function findByIdsKeyed(array $ids): Collection;

    /**
     * 지워진 발급 건만큼 쿠폰별 발급 수량을 되돌립니다 (회원 삭제 정리용 — 0 밑으로 내려가지 않는다).
     *
     * @param  array<int, int>  $countsByCouponId  쿠폰 ID => 되돌릴 수량
     * @return void 반환값 없음
     */
    public function releaseIssuedCounts(array $countsByCouponId): void;

    /**
     * 모든 쿠폰의 적용·제외 상품 목록에서 한 상품을 뺍니다 (상품 삭제 정리용).
     *
     * @param  int  $productId  상품 ID
     * @return int 삭제된 연결 행 수
     */
    public function detachProductFromAll(int $productId): int;

    /**
     * 모든 쿠폰의 적용·제외 카테고리 목록에서 한 카테고리를 뺍니다 (카테고리 삭제 정리용).
     *
     * @param  int  $categoryId  카테고리 ID
     * @return int 삭제된 연결 행 수
     */
    public function detachCategoryFromAll(int $categoryId): int;

    /**
     * 지금 자동발급할 수 있는 쿠폰 ID 목록을 반환합니다.
     *
     * 발급방법 자동 + 그 조건 + 발급중 + 발급기간 안 + 수량 남음 + 기간형 유효기간(valid_to) 미경과. 오래된 순(ID 순)이다.
     *
     * @param  CouponIssueCondition  $condition  발급 조건 (signup·first_purchase·birthday)
     * @return array<int, int> 쿠폰 ID 목록
     */
    public function getAutoIssueCouponIds(CouponIssueCondition $condition): array;

    /**
     * 발급 알림을 켠(또는 알림 종류가 이미 만들어진) 삭제되지 않은 쿠폰을 반환합니다.
     *
     * 모듈의 알림 정의 선언(`getNotificationDefinitions()`)이 쿠폰별 알림 종류를 함께 선언할 때 쓴다.
     *
     * @param  array<int, int>  $alsoIncludeIds  알림을 꺼도 함께 돌려줄 쿠폰 ID (정의가 이미 있는 쿠폰)
     * @return Collection<int, Coupon> 쿠폰 목록
     */
    public function getNotificationCoupons(array $alsoIncludeIds = []): Collection;

    /**
     * 쿠폰 대상 등급 목록에서 그 등급을 뺍니다.
     *
     * 그 등급이 유일한 대상이던 쿠폰은 대상 제한이 풀려 모두에게 열리지 않도록 발급중단으로 바꿉니다.
     *
     * @param  int  $gradeId  등급 ID
     * @return int 고친 쿠폰 수
     */
    public function removeTargetGrade(int $gradeId): int;

    /**
     * 대상 등급이 하나뿐인 발급 중 쿠폰 수를 등급별로 셉니다 — 등급 삭제 확인 창의 경고 수.
     *
     * @return array<int, int> 등급 ID => 쿠폰 수
     */
    public function countSoleTargetIssuingByGrade(): array;

    /**
     * 지금 적용 기간 안이고 한도가 남은 자동 적용 쿠폰.
     *
     * @param  CarbonInterface  $now  기준 시각
     * @return \Illuminate\Support\Collection<int, Coupon> 쿠폰 (대상 상품·분류 로드)
     */
    public function findAutoApplyCandidates(CarbonInterface $now): \Illuminate\Support\Collection;

    /**
     * 자동 적용 한도를 다시 셀 수 있게 쿠폰 행을 잠급니다 (S21).
     *
     * @param  int  $couponId  쿠폰 ID
     * @return Coupon|null 쿠폰
     */
    public function lockForAutoApply(int $couponId): ?Coupon;

    /**
     * 진행 중 쿠폰 수를 셉니다 (쿠폰 조회 권한 범위 안).
     *
     * 진행 중 = 발급중이고, 발급 기간 안이고, 유효기간이 지나지 않았고, 발급 수량이 남은 쿠폰.
     *
     * @param  CarbonInterface  $now  기준 시각
     * @return int 쿠폰 수
     */
    public function countOngoing(CarbonInterface $now): int;

    /**
     * 소진 임박 쿠폰 수를 셉니다 (쿠폰 조회 권한 범위 안).
     *
     * 소진 임박 = 진행 중이고 남은 수량이 총 수량의 20% 이하인 쿠폰. 수량 제한이 없는 쿠폰은 해당하지 않는다.
     *
     * @param  CarbonInterface  $now  기준 시각
     * @return int 쿠폰 수
     */
    public function countRunningOut(CarbonInterface $now): int;

    /**
     * 소진 임박 쿠폰을 남은 비율이 적은 순으로 조회합니다 (기준은 `countRunningOut` 과 같다).
     *
     * @param  CarbonInterface  $now  기준 시각
     * @param  int  $limit  최대 개수
     * @return Collection<int, Coupon> 쿠폰 (id·name·total_quantity·issued_count 만)
     */
    public function getRunningOut(CarbonInterface $now, int $limit): Collection;

    /**
     * 쿠폰을 적용 상품·분류와 함께 ID 키 맵으로 조회합니다. 삭제한 쿠폰도 포함합니다.
     *
     * @param  array<int, int>  $ids  쿠폰 ID
     * @return Collection<int, Coupon> ID 를 키로 하는 쿠폰 컬렉션
     */
    public function findWithTargetsIncludingTrashed(array $ids): Collection;
}
