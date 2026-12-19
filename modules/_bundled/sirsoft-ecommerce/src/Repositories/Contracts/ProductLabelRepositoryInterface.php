<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;

/**
 * 상품 라벨 Repository 인터페이스
 */
interface ProductLabelRepositoryInterface
{
    /**
     * 라벨 목록 조회
     *
     * @param  array  $filters  필터 조건
     * @param  array  $with  Eager loading 관계
     * @return Collection
     */
    public function getAll(array $filters = [], array $with = []): Collection;

    /**
     * ID로 라벨 조회
     *
     * @param  int  $id  라벨 ID
     * @param  array  $with  Eager loading 관계
     * @return ProductLabel|null
     */
    public function findById(int $id, array $with = []): ?ProductLabel;

    /**
     * 라벨 생성
     *
     * @param  array  $data  라벨 데이터
     * @return ProductLabel
     */
    public function create(array $data): ProductLabel;

    /**
     * 라벨 수정
     *
     * @param  int  $id  라벨 ID
     * @param  array  $data  수정 데이터
     * @return ProductLabel
     */
    public function update(int $id, array $data): ProductLabel;

    /**
     * 라벨 삭제
     *
     * @param  int  $id  라벨 ID
     * @return bool
     */
    public function delete(int $id): bool;

    /**
     * 연결된 상품 수 조회
     *
     * @param  int  $id  라벨 ID
     * @return int
     */
    public function getProductCount(int $id): int;

    /**
     * 활성 라벨 목록 조회
     *
     * @return Collection
     */
    public function getActiveLabels(): Collection;

    /**
     * 주소 이름으로 사용 중인 라벨을 조회합니다.
     *
     * @param  string  $slug  주소 이름
     * @return ProductLabel|null 라벨 (꺼졌거나 없으면 null)
     */
    public function findActiveBySlug(string $slug): ?ProductLabel;

    /**
     * 사용자 목록에 보이는 상품에 지금 유효하게 붙어 있는 사용 중인 라벨을 라벨 순서대로 조회합니다.
     *
     * @return Collection
     */
    public function getPublicInUse(): Collection;

    /**
     * 사이트맵에 실을 켜진 라벨을 나눠 읽는다 (주소 이름이 있는 것만)
     *
     * @param  int  $chunkSize  한 번에 읽을 개수
     * @return iterable<ProductLabel> 켜진 라벨
     */
    public function streamActiveForSitemap(int $chunkSize = 200): iterable;

    /**
     * 라벨 순서를 0부터 다시 매깁니다 (목록에 없는 라벨은 지금 순서대로 뒤에 잇습니다).
     *
     * @param  array<int, int>  $ids  라벨 ID (배열 순서가 라벨 순서)
     * @return void
     */
    public function reorder(array $ids): void;

    /**
     * 주소 이름을 쓰는 라벨이 있는지 확인합니다.
     *
     * @param  string  $slug  주소 이름
     * @return bool
     */
    public function slugExists(string $slug): bool;

    /**
     * 여러 상품에 여러 라벨을 붙입니다 — 이미 붙은 (상품, 라벨)은 기간만 바꿉니다.
     *
     * 고르지 않은 라벨의 연결은 건드리지 않고, 같은 쌍이 여러 줄이면 한 줄만 남깁니다.
     *
     * @param  array<int, int>  $productIds  상품 ID
     * @param  array<int, int>  $labelIds  라벨 ID
     * @param  string|null  $startDate  시작일 (Y-m-d, null 이면 제한 없음)
     * @param  string|null  $endDate  종료일 (Y-m-d, null 이면 제한 없음)
     * @return array{attached: int, updated: int} 새로 붙인 쌍·기간을 바꾼 쌍의 수
     */
    public function attachToProducts(array $productIds, array $labelIds, ?string $startDate, ?string $endDate): array;

    /**
     * 여러 상품에서 고른 라벨만 뗍니다.
     *
     * @param  array<int, int>  $productIds  상품 ID
     * @param  array<int, int>  $labelIds  라벨 ID
     * @return int 뗀 (상품, 라벨) 쌍의 수
     */
    public function detachFromProducts(array $productIds, array $labelIds): int;

    /**
     * 라벨 존재 여부 확인
     *
     * @param  int  $id  라벨 ID
     * @return bool
     */
    public function exists(int $id): bool;
}
