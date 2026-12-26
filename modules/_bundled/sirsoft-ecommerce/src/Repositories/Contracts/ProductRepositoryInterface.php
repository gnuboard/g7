<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use App\Models\User;
use App\Support\Query\BoundedCount;
use App\Support\Query\BoundedPage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Enums\RelatedProductOrder;
use Modules\Sirsoft\Ecommerce\Models\Product;

/**
 * 상품 Repository 인터페이스
 */
interface ProductRepositoryInterface
{
    /**
     * ID로 상품 조회 (옵션 포함)
     *
     * @param  int  $id  상품 ID
     * @param  bool  $includeInactive  비활성 옵션 포함 여부
     * @return Product|null 상품 모델 또는 null
     */
    public function findWithOptions(int $id, bool $includeInactive = false): ?Product;

    /**
     * 상품이 1건이라도 존재하는지 확인합니다. (A2 base 통화 변경 가드)
     *
     * 소프트삭제된 상품도 과거 base 로 생성된 이력이므로 포함(withTrashed)해 판정한다.
     *
     * @return bool 1건이라도 존재하면 true
     */
    public function existsAny(): bool;

    /**
     * Sitemap 용으로 전시 중인 상품을 스트리밍 조회합니다.
     *
     * 전체 적재를 피하기 위해 id 기준으로 청크 단위 지연 조회합니다.
     *
     * @param  int  $chunkSize  청크 크기
     * @return iterable<Product> 전시 중인 상품 순회자 (id, updated_at 만 조회)
     */
    public function streamVisibleForSitemap(int $chunkSize = 500): iterable;

    /**
     * 필터링된 상품 목록 조회 (페이지네이션)
     *
     * @param  array  $filters  필터 조건
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator 페이지네이션된 상품 목록
     */
    public function getListWithFilters(array $filters, int $perPage = 20): LengthAwarePaginator;

    /**
     * 내보내기 원천 쿼리 — 상품 목록과 같은 조건·같은 권한 범위로 고른 상품 쿼리를 돌려줍니다.
     *
     * 목록과 같은 필터 경로를 지나야 화면 건수와 파일 행 수가 어긋나지 않는다. 권한 범위(`sirsoft-ecommerce.products.read` 의 본인·역할 범위)는
     * **요청자를 인자로** 판정한다 — 파일은 큐 작업에서 만들어 로그인 사용자가 없으므로, 현재 사용자 기준으로 걸면 범위가 빠진다.
     *
     * @param  array  $filters  검증된 상품 목록 필터
     * @param  array<int, int>|null  $ids  「선택한 행」 상품 ID (지정하면 목록 필터 대신 이 ID 만)
     * @param  User  $requester  권한 범위를 판정할 요청자
     * @return Builder 상품 쿼리 (관계·정렬 없음)
     */
    public function newExportQuery(array $filters, ?array $ids, User $requester): Builder;

    /**
     * 여러 상품의 옵션을 상품 ID 로 묶어 한 번에 조회합니다 (비활성 옵션 포함).
     *
     * 목록에서 펼친 행들의 옵션을 가져오기 위한 배치 조회입니다. 권한 스코프를 통과하지 못했거나
     * 존재하지 않는 상품 ID 는 결과에서 빠지며, 반환된 `product_ids` 를 요청 배열과 대조하면
     * 어떤 ID 가 제외됐는지 알 수 있습니다.
     *
     * @param  array<int, int|string>  $productIds  조회할 상품 ID 목록
     * @return array{product_ids: array<int, int>, options: \Illuminate\Support\Collection|array<int, mixed>}
     *                                                                                                        스코프를 통과한 상품 ID(요청 순서 유지) 와 상품 ID 로 그룹핑된 옵션
     */
    public function getOptionsGroupedByProductIds(array $productIds): array;

    /**
     * 상품 생성
     *
     * @param  array  $data  상품 데이터
     * @return Product 생성된 상품 모델
     */
    public function create(array $data): Product;

    /**
     * 상품 수정
     *
     * @param  Product  $product  상품 모델
     * @param  array  $data  수정 데이터
     * @return Product 수정된 상품 모델
     */
    public function update(Product $product, array $data): Product;

    /**
     * 상품 삭제 (소프트 삭제)
     *
     * @param  Product  $product  상품 모델
     * @return bool 삭제 성공 여부
     */
    public function delete(Product $product): bool;

    /**
     * 상품 완전 삭제 (SoftDeletes 무시, 물리 삭제)
     *
     * @param  Product  $product  상품 모델
     * @return bool 삭제 성공 여부
     */
    public function forceDelete(Product $product): bool;

    /**
     * 상품 ID 배열로 활동 로그용 스냅샷(toArray)을 일괄 조회합니다.
     *
     * @param  array  $ids  상품 ID 배열
     * @return array<int, array<string, mixed>> ID를 키로 하는 상품 스냅샷 맵
     */
    public function getSnapshotsByIds(array $ids): array;

    /**
     * 상품 일괄 상태 변경
     *
     * @param  array  $ids  상품 ID 배열
     * @param  string  $field  필드명 (sales_status, display_status)
     * @param  string  $value  변경 값
     * @return int 변경된 개수
     */
    public function bulkUpdateStatus(array $ids, string $field, string $value): int;

    /**
     * 상품 일괄 가격 변경
     *
     * @param  array  $ids  상품 ID 배열
     * @param  string  $method  변경 방식 (increase, decrease, set)
     * @param  float  $value  변경 값 (소수 통화 대응)
     * @param  string  $unit  단위 (won, percent)
     * @return int 변경된 개수
     */
    public function bulkUpdatePrice(array $ids, string $method, float $value, string $unit): int;

    /**
     * 상품 일괄 재고 변경
     *
     * @param  array  $ids  상품 ID 배열
     * @param  string  $method  변경 방식 (increase, decrease, set)
     * @param  int  $value  변경 값
     * @return int 변경된 개수
     */
    public function bulkUpdateStock(array $ids, string $method, int $value): int;

    /**
     * 상품 코드 중복 확인
     *
     * @param  string  $productCode  상품 코드
     * @param  int|null  $excludeId  제외할 상품 ID
     * @return bool 중복이면 true
     */
    public function existsByProductCode(string $productCode, ?int $excludeId = null): bool;

    /**
     * 상품 통계 조회
     *
     * @return array 상품 통계 데이터
     */
    public function getStatistics(): array;

    /**
     * 상품 통계 캐시를 무효화합니다.
     *
     * 상품이 바뀌면 통계도 곧바로 달라져야 합니다.
     *
     * @return void 반환값 없음
     */
    public function forgetStatisticsCache(): void;

    /**
     * 상품 코드로 상품 조회
     *
     * @param  string  $productCode  상품 코드
     * @return Product|null 상품 모델 또는 null
     */
    public function findByProductCode(string $productCode): ?Product;

    /**
     * 상품 코드 목록으로 상품을 한 번에 조회하고 상품 코드 키 맵으로 반환합니다(관계 적재 없음).
     *
     * @param  array<int, string>  $productCodes  상품 코드 목록
     * @return Collection<string, Product> 상품 코드 => 상품
     */
    public function findByProductCodesKeyed(array $productCodes): Collection;

    /**
     * 모든 관계를 포함하여 상품 조회 (폼 상세용)
     *
     * @param  int  $id  상품 ID
     * @return Product|null 상품 모델 또는 null
     */
    public function findWithAllRelations(int $id): ?Product;

    /**
     * ID로 상품 조회
     *
     * @param  int  $id  상품 ID
     * @return Product|null 상품 모델 또는 null
     */
    public function find(int $id): ?Product;

    /**
     * ID로 상품 조회 — 휴지통에 든(소프트 삭제된) 상품 포함
     *
     * @param  int  $id  상품 ID
     * @return Product|null 상품 모델 또는 null
     */
    public function findWithTrashed(int $id): ?Product;

    /**
     * 상품 다중 필드 일괄 업데이트
     *
     * @param  array  $ids  상품 ID 배열
     * @param  array  $fields  업데이트할 필드와 값
     * @return int 업데이트된 개수
     */
    public function bulkUpdateFields(array $ids, array $fields): int;

    /**
     * 공개 상품 목록 조회 (판매순 정렬 포함)
     *
     * 전시 중이고 판매중지가 아닌 상품(`Product::scopeListable()`)만 대상으로 하고,
     * sales 정렬 시 OrderOption 판매량 집계 파생 테이블을 사용합니다. 정렬 `default`(기본순)는
     * 분류 필터가 있고 그 분류에 수동 순서가 있을 때만 순서를 앞세우고, 그 밖에는 `latest` 와 같습니다.
     * `label`(주소 이름 배열 또는 쉼표로 이은 글자)은 사용 중인 라벨이 오늘 유효하게 모두 붙은 상품만 남깁니다.
     *
     * @param  array  $filters  필터 조건
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator 페이지네이션된 공개 상품 목록
     */
    public function getPublicList(array $filters, int $perPage = 20): LengthAwarePaginator;

    /**
     * 라벨 하나가 붙은 상품을 정해진 개수만 조회합니다 (「라벨 상품 진열」 블록).
     *
     * 대상·정렬 기준은 공개 상품 목록과 같습니다.
     *
     * @param  string  $slug  라벨 주소 이름
     * @param  string  $sort  정렬 (공개 목록과 같은 값)
     * @param  int  $limit  최대 개수
     * @return Collection<int, Product> 상품 컬렉션 (꺼졌거나 없는 라벨이면 빈 컬렉션)
     */
    public function getLabelProducts(string $slug, string $sort, int $limit): Collection;

    /**
     * 기획전 상품 묶음의 목록 대상 상품을 진열 순서로 조회합니다.
     *
     * @param  int  $sectionId  상품 묶음 구역 ID
     * @param  int  $offset  건너뛸 수
     * @param  int  $limit  최대 개수
     * @return Collection 상품 컬렉션 (공개 목록과 같은 관계·리뷰 집계)
     */
    public function getExhibitionSectionProducts(int $sectionId, int $offset, int $limit): Collection;

    /**
     * 기획전 상품 묶음별로 보이는(목록 대상) 상품 수를 셉니다.
     *
     * @param  array<int, int>  $sectionIds  구역 ID
     * @return array<int, int> 구역 ID => 상품 수
     */
    public function countExhibitionSectionProducts(array $sectionIds): array;

    /**
     * 구역 순서대로 훑어 보이는 상품 앞 N 개를 고릅니다 — 기획전 목록 카드의 대표 상품.
     *
     * @param  array<int, int>  $sectionIds  구역 ID (훑을 순서)
     * @param  int  $limit  개수
     * @return Collection 상품 컬렉션 (중복 없음)
     */
    public function firstListableInSections(array $sectionIds, int $limit): Collection;

    /**
     * 인기 상품 조회 (최근 30일 판매량 기준)
     *
     * @param  int  $limit  조회 개수
     * @return Collection 인기 상품 컬렉션
     */
    public function getPopularProducts(int $limit = 10): Collection;

    /**
     * 관련 상품 ID 조회 — 대표 분류(하위 포함) → 그 상위 분류 → … 단계로 채운다
     *
     * 지금 상품은 빼고, 앞 단계에서 고른 상품은 다시 고르지 않는다. 대표 분류가 없으면 첫 분류를 쓰고,
     * 분류가 없으면 빈 배열이다.
     *
     * @param  Product  $product  기준 상품
     * @param  RelatedProductOrder  $order  단계 안 순서
     * @param  int  $limit  최대 개수
     * @param  array<int, int>  $excludeIds  고르지 않을 상품 ID (관리자가 직접 지정해 이미 앞에 실린 상품)
     * @return array<int, int> 단계·순서대로 정렬된 상품 ID
     */
    public function getRelatedProductIds(Product $product, RelatedProductOrder $order, int $limit, array $excludeIds = []): array;

    /**
     * 신상품 조회 (최신 등록순)
     *
     * @param  int  $limit  조회 개수
     * @return Collection 신상품 컬렉션
     */
    public function getNewProducts(int $limit = 10): Collection;

    /**
     * ID 목록으로 상품 조회
     *
     * @param  array  $ids  상품 ID 배열
     * @return Collection 상품 컬렉션
     */
    public function findByIds(array $ids): Collection;

    /**
     * ID 목록으로 상품을 관계와 함께 조회해 ID 키 맵으로 반환합니다.
     *
     * 항목마다 `find()` 를 부르는 루프를 없애기 위한 일괄 진입점입니다.
     *
     * @param  array<int, int>  $ids  상품 ID 배열
     * @param  array<int, string>  $relations  함께 적재할 관계
     * @return Collection<int, Product> 상품 ID 키 맵
     */
    public function findByIdsWithRelationsKeyed(array $ids, array $relations = []): Collection;

    /**
     * ID 목록으로 상품을 조회하고 ID 키 맵으로 반환합니다 (bulk activity log lookup).
     *
     * @param  array<int, int>  $ids  상품 ID 목록
     * @return Collection<int, Product> id => Product 매핑
     */
    public function findByIdsKeyed(array $ids): Collection;

    /**
     * 상품의 stock_quantity 컬럼만 갱신합니다 (옵션 재고 합계 동기화 전용).
     *
     * @param  int  $productId  상품 ID
     * @param  int  $stock  새 재고 수량
     * @return int 업데이트된 행 수 (0 또는 1)
     */
    public function updateStockQuantity(int $productId, int $stock): int;

    /**
     * 키워드로 공개 상품을 검색합니다.
     *
     * @param  string  $keyword  검색 키워드
     * @param  string  $orderBy  정렬 컬럼
     * @param  string  $direction  정렬 방향 (asc, desc)
     * @param  int|null  $categoryId  카테고리 필터 (null이면 전체)
     * @param  int  $offset  오프셋
     * @param  int  $limit  조회할 최대 항목 수
     * @param  array  $filters  추가 필터 (exclude_sold_out)
     * @param  bool  $includeSuspended  판매중지 상품도 포함할지 (기본 false — 사용자 목록 기준. 관리자 성격의 대상 고르기만 true)
     * @return BoundedPage 페이지 결과 (총 건수 정확도 포함)
     */
    public function searchByKeyword(string $keyword, string $orderBy = 'created_at', string $direction = 'desc', ?int $categoryId = null, int $offset = 0, int $limit = 10, array $filters = [], bool $includeSuspended = false): BoundedPage;

    /**
     * 키워드와 일치하는 공개 상품 수를 조회합니다.
     *
     * @param  string  $keyword  검색 키워드
     * @param  int|null  $categoryId  카테고리 필터 (null이면 전체)
     * @param  array  $filters  추가 필터 (exclude_sold_out)
     * @param  bool  $includeSuspended  판매중지 상품도 셀지 (기본 false — 검색 결과와 같은 기준)
     * @return BoundedCount 일치하는 상품 수 (정확도 포함)
     */
    public function countByKeyword(string $keyword, ?int $categoryId = null, array $filters = [], bool $includeSuspended = false): BoundedCount;

    /**
     * 상품 재고를 옵션 재고 합계와 동기화
     *
     * Product.stock_quantity = SUM(ProductOption.stock_quantity) 규칙 적용
     *
     * @param  int  $productId  상품 ID
     * @return bool 성공 여부
     */
    public function syncStockFromOptions(int $productId): bool;

    /**
     * 상품과 그 옵션의 활동 로그를 합쳐 페이지네이션으로 조회
     *
     * @param  Product  $product  대상 상품
     * @param  array  $filters  조회 필터 (per_page, sort_order + 확장이 훅으로 추가한 필드)
     * @return LengthAwarePaginator 활동 로그 페이지네이터
     */
    public function getActivityLogsForProduct(Product $product, array $filters = []): LengthAwarePaginator;

    /**
     * 상품 조회수를 하나 올립니다 (수정 시각은 바꾸지 않는다).
     *
     * @param  int  $id  상품 ID
     * @return void 반환값 없음
     */
    public function incrementViewCount(int $id): void;

    /**
     * 지울 배송정책을 쓰는 상품에서 정책 지정을 비웁니다 (지운 상품 포함).
     *
     * 번호가 남으면 그 상품은 다른 칸만 고쳐도 저장이 거절되고, 비어 있을 때만 쓰는 기본 배송정책도 쓰지 못한다.
     *
     * @param  array<int, int>  $ids  배송정책 ID 목록
     * @return int 비운 상품 수
     */
    public function clearShippingPolicies(array $ids): int;
}
