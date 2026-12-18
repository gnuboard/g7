<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Models\ProductReview;

/**
 * 상품 리뷰 Repository 인터페이스
 */
interface ProductReviewRepositoryInterface
{
    /**
     * ID로 리뷰 조회
     *
     * @param  int  $id  리뷰 ID
     * @return ProductReview|null 리뷰 모델 (없으면 null)
     */
    public function findById(int $id): ?ProductReview;

    /**
     * 관리자용 필터링된 리뷰 목록 조회 (페이지네이션)
     *
     * @param  array  $filters  필터 조건
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator 페이지네이션된 리뷰 목록
     */
    public function getListWithFilters(array $filters, int $perPage = 20): LengthAwarePaginator;

    /**
     * 상품별 리뷰 목록 조회 (공개용, 페이지네이션)
     *
     * @param  int  $productId  상품 ID
     * @param  array  $filters  필터 조건 (sort, photo_only)
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator 페이지네이션된 상품 리뷰 목록
     */
    public function findByProduct(int $productId, array $filters = [], int $perPage = 10): LengthAwarePaginator;

    /**
     * 전체 공개 후기 목록 조회 (리뷰 모아보기, 페이지네이션)
     *
     * 노출 상태 후기 중 전시 중이고 삭제되지 않은 상품의 것만 돌려준다.
     *
     * @param  array  $filters  필터 조건 (sort, photo_only, rating, per_page)
     * @return LengthAwarePaginator 페이지네이션된 후기 목록
     */
    public function paginatePublicFeed(array $filters = []): LengthAwarePaginator;

    /**
     * 상품별 별점 통계 조회
     *
     * @param  int  $productId  상품 ID
     * @return array 별점별 개수 및 비율
     */
    public function getRatingStats(int $productId): array;

    /**
     * 상품별 전체 리뷰 수 조회 (필터 무관)
     *
     * @param  int  $productId  상품 ID
     * @return int 전체 리뷰 수
     */
    public function getTotalCount(int $productId): int;

    /**
     * 상품 옵션 전체 기준 옵션 필터 목록 조회 (키별 고유값 + 리뷰 건수)
     *
     * product_options에서 모든 옵션값을 집계하고, 각 값에 해당하는 리뷰 건수를 포함합니다.
     *
     * @param  int  $productId  상품 ID
     * @return array [['key' => '색상', 'values' => [['value' => '블랙', 'count' => 12], ...]], ...]
     */
    public function getOptionFilters(int $productId): array;

    /**
     * 주문 옵션 ID로 리뷰 조회 (중복 작성 방지)
     *
     * @param  int  $orderOptionId  주문 옵션 ID
     * @return ProductReview|null 리뷰 모델 (없으면 null)
     */
    public function findByOrderOptionId(int $orderOptionId): ?ProductReview;

    /**
     * 리뷰 생성
     *
     * @param  array  $data  리뷰 데이터
     * @return ProductReview 생성된 리뷰 모델
     */
    public function create(array $data): ProductReview;

    /**
     * 리뷰 수정
     *
     * @param  ProductReview  $review  리뷰 모델
     * @param  array  $data  수정 데이터
     * @return ProductReview 수정된 리뷰 모델
     */
    public function update(ProductReview $review, array $data): ProductReview;

    /**
     * 리뷰 삭제 (소프트 삭제)
     *
     * @param  ProductReview  $review  리뷰 모델
     * @return bool 삭제 성공 여부
     */
    public function delete(ProductReview $review): bool;

    /**
     * 리뷰 일괄 상태 변경
     *
     * @param  array  $ids  리뷰 ID 배열
     * @param  array<string, mixed>  $attributes  저장할 값 (status, reject_reason, moderated_at)
     * @return int 변경된 건수
     */
    public function bulkUpdateStatus(array $ids, array $attributes): int;

    /**
     * 지금 상태가 `$from` 일 때만 `$to` 로 바꿉니다 (조건부 한 문장 — 동시에 온 다른 변경과 겹쳐도 한 번만 바뀐다).
     *
     * @param  int  $id  리뷰 ID
     * @param  string  $from  기대하는 지금 상태 값
     * @param  string  $to  바꿀 상태 값
     * @return ProductReview|null 바꿨으면 새로 읽은 리뷰, 지금 상태가 `$from` 이 아니어서 안 바꿨으면 null
     */
    public function transitionStatus(int $id, string $from, string $to): ?ProductReview;

    /**
     * 승인 대기 리뷰 수 조회 (지금 관리자의 리뷰 조회 권한 범위 안)
     *
     * @return int 승인 대기 건수
     */
    public function countPending(): int;

    /**
     * 리뷰 이미지를 포함한 일괄 조회 (일괄 삭제용)
     *
     * @param  array  $ids  리뷰 ID 배열
     * @return Collection 이미지를 포함한 리뷰 컬렉션
     */
    public function getByIdsWithImages(array $ids): Collection;

    /**
     * 리뷰 ID 배열로 리뷰를 일괄 삭제합니다 (소프트 삭제).
     *
     * @param  array  $ids  리뷰 ID 배열
     * @return int 삭제된 건수
     */
    public function bulkSoftDeleteByIds(array $ids): int;

    /**
     * 주문 옵션 ID에 연결된 리뷰의 소유권을 이전합니다 (옵션 병합 시).
     *
     * @param  int  $fromOrderOptionId  기존 주문 옵션 ID
     * @param  int  $toOrderOptionId  이전 대상 주문 옵션 ID
     * @return int 업데이트된 레코드 수
     */
    public function transferByOrderOptionId(int $fromOrderOptionId, int $toOrderOptionId): int;

    /**
     * 전체 상품의 최신 노출 리뷰를 조회합니다 (대시보드 최신 리뷰).
     *
     * 노출 상태(visible) 리뷰를 작성일 최신순으로 상위 N건 조회하며,
     * 상품/작성자를 eager load 합니다.
     *
     * @param  int  $limit  조회 건수
     * @return Collection 최신 리뷰 컬렉션
     */
    public function getRecentAcrossProducts(int $limit): Collection;

    /**
     * 주문 옵션들에 연결된 리뷰를 삭제 여부와 무관하게 이미지와 함께 조회합니다 (개인정보 보유기간 삭제용).
     *
     * @param  array<int, int>  $orderOptionIds  주문 옵션 ID 목록
     * @return Collection 리뷰 컬렉션 (images 관계 로드됨, 휴지통 포함)
     */
    public function getWithTrashedByOrderOptionIds(array $orderOptionIds): Collection;

    /**
     * 리뷰와 그 이미지 레코드를 영구 삭제합니다 (개인정보 보유기간 삭제용).
     *
     * @param  ProductReview  $review  리뷰 모델
     * @return bool 삭제 성공 여부
     */
    public function forceDeleteWithImages(ProductReview $review): bool;

    /**
     * 회원 없이 등록한 후기를 상품·작성자 이름·작성일로 찾습니다 (이관 멱등 판정, 지운 후기 포함).
     *
     * @param  int  $productId  상품 ID
     * @param  string  $authorName  작성자 표시 이름
     * @param  Carbon  $createdAt  작성일 (앱 시간대)
     * @return ProductReview|null 후기 모델 (없으면 null)
     */
    public function findImported(int $productId, string $authorName, Carbon $createdAt): ?ProductReview;

    /**
     * 회원 없이 등록하는 후기를 작성일·수정일을 받은 값 그대로 두고 저장합니다.
     *
     * 새 모델이면 만들고(`wasRecentlyCreated` 참), 기존 모델이면 받은 값만 덮어쓴다. 자동 시각 기록을 끄므로
     * `created_at`·`updated_at` 은 `$attributes` 에 준 값이 그대로 남는다.
     *
     * @param  ProductReview  $review  저장할 후기 (새 모델 또는 기존 모델)
     * @param  array<string, mixed>  $attributes  저장할 컬럼 값
     * @return ProductReview 저장된 후기 모델
     */
    public function saveImported(ProductReview $review, array $attributes): ProductReview;

    /**
     * 회원이 쓴 리뷰를 삭제 여부와 무관하게 이미지와 함께 조회합니다 (회원 삭제 정리용).
     *
     * @param  int  $userId  회원 ID
     * @return Collection 리뷰 컬렉션 (images 관계 로드됨, 휴지통 포함)
     */
    public function getWithTrashedByUserId(int $userId): Collection;

    /**
     * 상품에 달린 리뷰를 삭제 여부와 무관하게 이미지와 함께 조회합니다 (상품 삭제 정리용).
     *
     * @param  int  $productId  상품 ID
     * @return Collection 리뷰 컬렉션 (images 관계 로드됨, 휴지통 포함)
     */
    public function getWithTrashedByProductId(int $productId): Collection;

    /**
     * 회원이 쓴 리뷰를 최신순으로 페이지 조회합니다. (마이페이지 내 리뷰)
     *
     * 삭제된 리뷰는 빠진다(소프트 삭제 기본 범위). 상품·이미지·사용 주문 옵션을 함께 읽는다.
     *
     * @param  int  $userId  회원 ID
     * @param  int  $perPage  페이지당 항목 수
     * @return LengthAwarePaginator 리뷰 페이지네이터
     */
    public function paginateByUser(int $userId, int $perPage = 10): LengthAwarePaginator;
}
